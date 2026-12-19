<?php
/**
 * Antispam (v1.6): formularios, comentarios y registros.
 *
 * Capas, de la más barata a la más cara:
 * 1. Trampas invisibles: ficha por JavaScript, campo trampa y tiempo mínimo.
 * 2. Contenido: enlaces, palabras, alfabetos ajenos, correos descartables, repetidos.
 * 3. Límite de envíos por IP (los insistentes se bloquean con el firewall).
 * 4. Reputación en StopForumSpam (IP y hash del correo).
 * 5. Opcional: Cloudflare Turnstile.
 *
 * Modo "solo registrar" para probar sin bloquear a nadie.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Antispam.
 */
class OPRO_Antispam {

	const OPTION = 'opro_antispam';
	const LOG    = 'opro_antispam_log';
	const STATS  = 'opro_antispam_stats';

	/**
	 * Resultado de la última revisión por pedido (para no revisar dos veces).
	 *
	 * @var array
	 */
	private static $memo = array();

	/**
	 * Valores por defecto.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'mode'       => 'off', // off|log|block.
			'trap'       => 1,     // Ficha JS + campo trampa + tiempo.
			'min_secs'   => 3,
			'max_links'  => 2,
			'words_on'   => 1,
			'words'      => implode(
				"\n",
				array( 'seo services', 'backlinks', 'guest post', 'link building', 'rank your website', 'first page of google', 'casino', 'crypto', 'bitcoin', 'forex', 'viagra', 'cialis', 'porn', 'escort', 'loan offer', 'web traffic', 'increase your traffic', 'whatsapp marketing', 'unsubscribe from future', 'dating', 'betting', 'slot gacor' )
			),
			'scripts'    => 1,     // Rechazar textos en cirílico, chino, japonés, coreano, árabe, tailandés.
			'disposable' => 1,
			'dup'        => 1,
			'rate'       => 5,     // Envíos por IP por hora (0 = sin límite).
			'ban'        => 1,     // 3 bloqueos en una hora → la IP se bloquea con el firewall.
			'sfs'        => 1,     // StopForumSpam.
			'ts_on'      => 0,
			'ts_site'    => '',
			'ts_secret'  => '',    // Cifrado.
			'comments'   => 1,
			'register'   => 1,
			'allow'      => '',    // IPs o correos que nunca se bloquean (uno por línea).
			'geo_on'     => 0,     // Solo aceptar envíos de estos países.
			'geo'        => 'AR',  // Códigos de país (ISO, separados por coma).
			'geo_post'   => 0,     // También cualquier otro envío (POST) del sitio.
			'deny'       => '',    // IPs, correos o @dominios marcados como spam (uno por línea).
			'weekly'     => 1,     // Resumen semanal por correo.
			'bbcode'     => 1,     // Códigos de foro ([url=], [b]…): los usan solo los programas de spam.
			'gmail_dots' => 1,     // Gmail con 3 o más puntos (el mismo correo disfrazado).
			'field_email' => 1,    // Empresa o nombre iguales al correo.
			'phone_geo'  => 0,     // Teléfono que no corresponde a los países permitidos.
			'mx_check'   => 1,     // El dominio del correo tiene que poder recibir mails.
		);
	}

	/**
	 * Configuración.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $c ) ? $c : array() );
	}

	/**
	 * Guarda la configuración.
	 *
	 * @param array $in Datos.
	 * @return array
	 */
	public static function save( $in ) {
		$c = self::config();
		if ( isset( $in['mode'] ) && in_array( $in['mode'], array( 'off', 'log', 'block' ), true ) ) {
			$c['mode'] = $in['mode'];
		}
		if ( isset( $in['geo'] ) ) {
			$codes    = array_unique( array_filter( array_map( 'strtoupper', preg_split( '/[\s,;]+/', (string) $in['geo'] ) ), function ( $x ) {
				return (bool) preg_match( '/^[A-Z]{2}$/', $x );
			} ) );
			$c['geo'] = implode( ', ', $codes );
		}
		foreach ( array( 'trap', 'words_on', 'scripts', 'disposable', 'dup', 'ban', 'sfs', 'ts_on', 'comments', 'register', 'geo_on', 'geo_post', 'weekly', 'bbcode', 'gmail_dots', 'field_email', 'phone_geo', 'mx_check' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$c[ $k ] = $in[ $k ] ? 1 : 0;
			}
		}
		if ( isset( $in['min_secs'] ) ) {
			$c['min_secs'] = max( 0, min( 30, absint( $in['min_secs'] ) ) );
		}
		if ( isset( $in['max_links'] ) ) {
			$c['max_links'] = max( 0, min( 20, absint( $in['max_links'] ) ) );
		}
		if ( isset( $in['rate'] ) ) {
			$c['rate'] = max( 0, min( 100, absint( $in['rate'] ) ) );
		}
		foreach ( array( 'words', 'allow', 'deny' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$c[ $k ] = implode( "\n", array_slice( array_filter( array_map( 'trim', explode( "\n", sanitize_textarea_field( $in[ $k ] ) ) ) ), 0, 300 ) );
			}
		}
		if ( isset( $in['ts_site'] ) ) {
			$c['ts_site'] = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $in['ts_site'] );
		}
		if ( isset( $in['ts_secret'] ) && '' !== trim( $in['ts_secret'] ) && false === strpos( $in['ts_secret'], '•' ) ) {
			$c['ts_secret'] = OPRO_Tracking::encrypt( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $in['ts_secret'] ) );
		}
		if ( $c['geo_on'] && '' === $c['geo'] ) {
			$c['geo_on'] = 0;
		}
		if ( $c['ts_on'] && ( '' === $c['ts_site'] || '' === $c['ts_secret'] ) ) {
			$c['ts_on'] = 0;
		}
		update_option( self::OPTION, $c, true );
		return $c;
	}

	/* =====================================================================
	 * Enganches
	 * ================================================================== */

	/**
	 * Registra los enganches si está activo.
	 */
	public static function init() {
		$c = self::config();
		if ( 'off' !== $c['mode'] || OPRO_Mailguard::active() ) {
			add_action( 'wp_footer', array( __CLASS__, 'script' ), 99 );
			add_action( 'login_footer', array( __CLASS__, 'script' ), 99 );
		}
		if ( 'off' === $c['mode'] ) {
			return;
		}
		// Contact Form 7 (incluye Ultra Addons).
		add_filter( 'wpcf7_spam', array( __CLASS__, 'cf7' ), 9, 2 );
		// Elementor Pro.
		add_action( 'elementor_pro/forms/validation', array( __CLASS__, 'elementor' ), 5, 2 );
		// WPForms.
		add_action( 'wpforms_process', array( __CLASS__, 'wpforms' ), 5, 3 );
		// Fluent Forms.
		add_filter( 'fluentform/validation_errors', array( __CLASS__, 'fluent' ), 5, 4 );
		add_filter( 'fluentform_validation_errors', array( __CLASS__, 'fluent' ), 5, 4 );
		// Gravity Forms.
		add_filter( 'gform_entry_is_spam', array( __CLASS__, 'gravity' ), 5, 3 );
		if ( $c['comments'] ) {
			add_filter( 'preprocess_comment', array( __CLASS__, 'comment' ), 1 );
		}
		if ( $c['register'] ) {
			add_filter( 'registration_errors', array( __CLASS__, 'register' ), 5, 3 );
			add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'register' ), 5, 3 );
			add_action( 'lostpassword_post', array( __CLASS__, 'lostpassword' ), 5, 1 );
		}
	}

	/**
	 * Clave de la ficha (no cambia con la caché de página).
	 *
	 * @return string
	 */
	public static function token( $ago = 0 ) {
		// Cambia cada semana: un bot que la copia una vez no la puede usar para siempre.
		// Se aceptan también las 2 semanas anteriores (páginas que quedaron en caché).
		$week = (int) floor( time() / WEEK_IN_SECONDS ) - (int) $ago;
		return substr( hash_hmac( 'sha256', 'opro-antispam-v2|' . $week, wp_salt( 'nonce' ) ), 0, 20 );
	}

	/**
	 * Script del frontend: agrega a cada formulario la ficha, el campo trampa y el tiempo.
	 */
	public static function script() {
		$c = self::config();
		if ( 'off' !== $c['mode'] && ! $c['trap'] && ! $c['ts_on'] && ! OPRO_Mailguard::active() ) {
			return;
		}
		if ( 'off' === $c['mode'] ) {
			$c['ts_on'] = 0; // Con el antispam apagado solo se pone la cookie para el Guardián de correos.
		}
		$t   = self::token();
		$a   = strrev( substr( $t, 0, 10 ) );
		$b   = strrev( substr( $t, 10 ) );
		$ts  = $c['ts_on'] ? $c['ts_site'] : '';
		$js  = '(function(){var t0=Date.now(),k=' . wp_json_encode( $a ) . '.split("").reverse().join("")+' . wp_json_encode( $b ) . '.split("").reverse().join(""),h=0,ts=' . wp_json_encode( $ts ) . ';';
		$js .= 'function on(){if(h)return;h=1;try{document.cookie="opro_h="+k+";path=/;max-age=1209600;SameSite=Lax"+(location.protocol==="https:"?";Secure":"")}catch(e){}}["keydown","pointerdown","touchstart","scroll","focusin"].forEach(function(e){document.addEventListener(e,on,{passive:true,capture:true,once:true})});';
		$js .= 'function add(f,n,v){var i=f.querySelector("input[name=\""+n+"\"]");if(!i){i=document.createElement("input");i.type="hidden";i.name=n;f.appendChild(i)}i.value=v;return i}';
		$js .= 'function prep(f){if(!f||f.tagName!=="FORM"||(f.method||"").toLowerCase()!=="post"||f.getAttribute("role")==="search")return;';
		$js .= 'if(!f.querySelector("input[name=opro_hp]")){var w=document.createElement("div");w.setAttribute("aria-hidden","true");w.style.cssText="position:absolute!important;left:-9999px!important;top:auto!important;width:1px;height:1px;overflow:hidden";w.innerHTML="<label>Website<input type=\"text\" name=\"opro_hp\" value=\"\" tabindex=\"-1\" autocomplete=\"off\"></label>";f.appendChild(w)}';
		$js .= 'add(f,"opro_el",String(Date.now()-t0));add(f,"opro_tk",h?k:"");';
		$js .= 'if(ts&&!f.getAttribute("data-opro-ts")&&!f.querySelector(".cf-turnstile")){f.setAttribute("data-opro-ts","1");var d=document.createElement("div");d.className="cf-turnstile";d.setAttribute("data-sitekey",ts);d.setAttribute("data-response-field-name","opro_ts");var s=f.querySelector("[type=submit],button:not([type]),button[type=submit]");(s&&s.parentNode?s.parentNode:f).insertBefore(d,s&&s.parentNode?s:null);if(window.turnstile&&window.turnstile.render){window.turnstile.render(d)}}}';
		$js .= 'function all(){document.querySelectorAll("form").forEach(prep)}';
		$js .= 'document.addEventListener("focusin",function(e){var f=e.target&&e.target.closest&&e.target.closest("form");if(f){on();prep(f)}},true);';
		$js .= 'document.addEventListener("submit",function(e){prep(e.target)},true);';
		$js .= 'document.addEventListener("click",function(e){var b=e.target&&e.target.closest&&e.target.closest("button,input[type=submit]");if(b&&b.form){prep(b.form)}},true);';
		$js .= 'if(document.readyState!=="loading"){all()}else{document.addEventListener("DOMContentLoaded",all)}setTimeout(all,1500);';
		$js .= '})();';
		echo '<script data-no-optimize="1" data-no-defer="1" data-cfasync="false" data-opro-keep="1">' . $js . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Valores escapados con wp_json_encode.
		if ( $ts ) {
			echo '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js?onload=oproTs" async defer data-no-optimize="1"></script><script data-no-optimize="1">window.oproTs=function(){document.querySelectorAll("form .cf-turnstile:empty").forEach(function(d){window.turnstile.render(d)})}</script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript, PluginCheck.CodeAnalysis.Offloading.OffloadedContent
		}
	}

	/* =====================================================================
	 * Revisión
	 * ================================================================== */

	/**
	 * Revisa un envío.
	 *
	 * @param string $ctx    Origen (cf7, elementor, comentario…).
	 * @param array  $fields Valores enviados.
	 * @param string $form   Nombre del formulario (para el registro).
	 * @return string '' si pasa, o el motivo.
	 */
	public static function check( $ctx, $fields, $form = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$memo_key = $ctx . md5( wp_json_encode( $fields ) . wp_json_encode( array_intersect_key( $_POST, array_flip( array( 'opro_tk', 'opro_hp', 'opro_el', 'opro_ts' ) ) ) ) );
		if ( isset( self::$memo[ $memo_key ] ) ) {
			return self::$memo[ $memo_key ];
		}
		$c = self::config();
		if ( 'off' === $c['mode'] || ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) ) {
			return '';
		}
		$ip    = OPRO_Activity::ip();
		$flat  = self::flatten( $fields );
		$email = '';
		$name  = '';
		$text  = array();
		foreach ( $flat as $k => $v ) {
			if ( preg_match( '/^(_|opro_|g-recaptcha|cf-turnstile|wpcf7|_wpcf7|form_id|post_id|referer|queried_id|action|nonce)/i', (string) $k ) ) {
				continue;
			}
			if ( '' === $email && is_email( trim( $v ) ) ) {
				$email = strtolower( trim( $v ) );
				continue;
			}
			if ( '' === $name && preg_match( '/name|nombre|author/i', (string) $k ) ) {
				$name = $v;
				continue;
			}
			$text[] = $v;
		}
		$msg = implode( "\n", $text );

		$allow = array_filter( array_map( 'strtolower', array_map( 'trim', explode( "\n", (string) $c['allow'] ) ) ) );
		if ( in_array( $ip, $allow, true ) || ( $email && in_array( $email, $allow, true ) ) ) {
			return self::$memo[ $memo_key ] = '';
		}
		$denied = self::denied( $ip, $email );
		if ( $denied ) {
			self::$memo[ $memo_key ] = $denied;
			self::count( 'spam' );
			self::log( $ctx, $form, $ip, $email, $denied, $name . ( $name ? ': ' : '' ) . $msg );
			return 'block' === $c['mode'] ? $denied : '';
		}

		$reason = self::field_reason( $flat, $email );
		$reason = $reason ? $reason : self::reason( $c, $ip, $email, $name, $msg );
		self::$memo[ $memo_key ] = $reason;
		self::count( $reason ? 'spam' : 'ok' );
		if ( $reason ) {
			self::log( $ctx, $form, $ip, $email, $reason, $name . ( $name ? ': ' : '' ) . $msg );
			if ( 'block' === $c['mode'] && $c['ban'] && self::strong( $reason ) ) {
				self::strike( $ip );
			}
		}
		return 'block' === $c['mode'] ? $reason : '';
	}

	/**
	 * Busca el motivo (de lo más barato a lo más caro).
	 *
	 * @param array  $c     Config.
	 * @param string $ip    IP.
	 * @param string $email Correo.
	 * @param string $name  Nombre.
	 * @param string $msg   Texto.
	 * @return string
	 */
	private static function reason( $c, $ip, $email, $name, $msg ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Formularios públicos.
		$labels = self::reasons();
		if ( $c['trap'] ) {
			if ( ! self::human() ) {
				return $labels['js'];
			}
			if ( ! empty( $_POST['opro_hp'] ) ) {
				return $labels['trap'];
			}
			// El tiempo viene en el formulario; los envíos por JSON solo traen la cookie.
			if ( isset( $_POST['opro_el'] ) && $c['min_secs'] && absint( $_POST['opro_el'] ) < $c['min_secs'] * 1000 ) {
				return $labels['fast'];
			}
		}
		if ( $c['ts_on'] ) {
			$ts = isset( $_POST['opro_ts'] ) ? sanitize_text_field( wp_unslash( $_POST['opro_ts'] ) ) : ( isset( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : '' );
			if ( ! self::turnstile_ok( $ts, $ip, $c ) ) {
				return $labels['turnstile'];
			}
		}
		// phpcs:enable
		$gr = self::geo_reason( $ip );
		if ( $gr ) {
			return $gr;
		}
		$cr = self::content_reason( $name, $msg, $email );
		if ( $cr ) {
			return $cr;
		}
		if ( $c['rate'] && self::rate_exceeded( $ip, (int) $c['rate'] ) ) {
			return $labels['rate'];
		}
		if ( $c['dup'] && strlen( $msg ) > 30 ) {
			$key = 'opro_as_d_' . md5( strtolower( preg_replace( '/\s+/', ' ', $msg ) ) );
			$n   = (int) get_transient( $key );
			set_transient( $key, $n + 1, DAY_IN_SECONDS );
			if ( $n >= 2 ) {
				return $labels['dup'];
			}
		}
		if ( $c['sfs'] && self::sfs_listed( $ip, $email ) ) {
			return $labels['sfs'];
		}
		return '';
	}

	/**
	 * País de una IP: encabezado de Cloudflare o consulta gratuita (se guarda 7 días).
	 *
	 * @param string $ip IP.
	 * @return string Código ISO o ''.
	 */
	public static function country( $ip ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$cf = isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ? strtoupper( substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ), 0, 2 ) ) : '';
		if ( preg_match( '/^[A-Z]{2}$/', $cf ) && 'XX' !== $cf && 'T1' !== $cf && $ip === OPRO_Activity::ip() && self::via_cloudflare() ) {
			return $cf;
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return '';
		}
		$key = 'opro_geo_' . md5( $ip );
		$v   = get_transient( $key );
		if ( false !== $v ) {
			return (string) $v;
		}
		$cc = '';
		// v2.10: como mucho 2,5 s en total entre los dos servicios (antes podían ser 6 s).
		$t0 = microtime( true );
		$r  = wp_remote_get( 'https://api.country.is/' . rawurlencode( $ip ), array( 'timeout' => 2 ) );
		if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
			$d  = json_decode( (string) wp_remote_retrieve_body( $r ), true );
			$cc = isset( $d['country'] ) ? strtoupper( (string) $d['country'] ) : '';
		}
		$left = 2.5 - ( microtime( true ) - $t0 );
		if ( '' === $cc && $left >= 0.5 ) {
			$r = wp_remote_get( 'https://ipapi.co/' . rawurlencode( $ip ) . '/country/', array( 'timeout' => $left ) );
			if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
				$cc = strtoupper( trim( (string) wp_remote_retrieve_body( $r ) ) );
			}
		}
		$cc = preg_match( '/^[A-Z]{2}$/', $cc ) ? $cc : '';
		set_transient( $key, $cc, $cc ? 7 * DAY_IN_SECONDS : HOUR_IN_SECONDS );
		return $cc;
	}

	/**
	 * ¿La IP o el correo fueron marcados como spam?
	 *
	 * @param string $ip    IP.
	 * @param string $email Correo.
	 * @return string Motivo o ''.
	 */
	public static function denied( $ip, $email ) {
		$c = self::config();
		if ( '' === trim( (string) $c['deny'] ) ) {
			return '';
		}
		$deny  = array_filter( array_map( 'strtolower', array_map( 'trim', explode( "\n", (string) $c['deny'] ) ) ) );
		$email = strtolower( (string) $email );
		$dom   = $email ? strstr( $email, '@' ) : '';
		if ( in_array( $ip, $deny, true ) || ( $email && in_array( $email, $deny, true ) ) || ( $dom && in_array( $dom, $deny, true ) ) ) {
			return __( 'Marcado antes como spam', 'optimizador-pro' );
		}
		return '';
	}

	/**
	 * Registro desde otras partes (bloqueo por país de cualquier envío).
	 *
	 * @param string $ctx    Origen.
	 * @param string $form   Dirección.
	 * @param string $ip     IP.
	 * @param string $email  Correo.
	 * @param string $reason Motivo.
	 */
	public static function log_external( $ctx, $form, $ip, $email, $reason ) {
		self::count( 'spam' );
		self::log( $ctx, $form, $ip, $email, $reason, '' );
	}

	/**
	 * ¿El pedido llegó de verdad a través de Cloudflare? (Si no, el encabezado de país se puede inventar.)
	 *
	 * @return bool
	 */
	public static function via_cloudflare() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ra = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		if ( ! filter_var( $ra, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return false !== strpos( $ra, ':' ) && preg_match( '/^(2400:cb00|2606:4700|2803:f800|2405:b500|2405:8100|2a06:98c0|2a06:98c1|2c0f:f248)/i', $ra );
		}
		$l = ip2long( $ra );
		foreach ( array( '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22' ) as $cidr ) {
			list( $net, $bits ) = explode( '/', $cidr );
			$mask               = ( ~0 << ( 32 - (int) $bits ) ) & 0xFFFFFFFF;
			if ( ( $l & $mask ) === ( ip2long( $net ) & $mask ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Filtro por país.
	 *
	 * @param string $ip IP.
	 * @return string Motivo o ''.
	 */
	public static function geo_reason( $ip ) {
		$c = self::config();
		if ( ! $c['geo_on'] || '' === $c['geo'] ) {
			return '';
		}
		$cc = self::country( $ip );
		if ( '' === $cc ) {
			return ''; // País desconocido: no se bloquea.
		}
		$ok = array_map( 'trim', explode( ',', $c['geo'] ) );
		/* translators: %s: country code */
		return in_array( $cc, $ok, true ) ? '' : sprintf( __( 'Enviado desde un país no permitido (%s)', 'optimizador-pro' ), $cc );
	}

	/**
	 * ¿El pedido viene de un navegador donde una persona interactuó con la página?
	 * (Ficha en el formulario o cookie que pone el script con la primera interacción.)
	 *
	 * @return bool
	 */
	public static function human() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$tk = isset( $_POST['opro_tk'] ) ? sanitize_text_field( wp_unslash( $_POST['opro_tk'] ) ) : '';
		$ck = isset( $_COOKIE['opro_h'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['opro_h'] ) ) : '';
		// phpcs:enable
		for ( $i = 0; $i <= 2; $i++ ) {
			$t = self::token( $i );
			if ( hash_equals( $t, $tk ) || hash_equals( $t, $ck ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Revisión del contenido (enlaces, palabras, alfabetos, correo descartable).
	 *
	 * @param string $name  Nombre.
	 * @param string $msg   Texto.
	 * @param string $email Correo.
	 * @param bool   $own   No contar enlaces al propio sitio (para correos con plantilla).
	 * @return string Motivo o ''.
	 */
	public static function content_reason( $name, $msg, $email = '', $own = false ) {
		$c      = self::config();
		$labels = self::reasons();
		if ( preg_match( '#https?://|www\.|\[url|<a\s#i', $name ) ) {
			return $labels['name_link'];
		}
		if ( ! empty( $c['bbcode'] ) && preg_match( '#\[(?:url|link|b|i|u|s|center|img|hr|size|color|quote|font|align|list)(?:=[^\]]*)?\]#i', $name . ' ' . $msg ) ) {
			return $labels['bbcode'];
		}
		if ( ! empty( $c['gmail_dots'] ) && $email && preg_match( '/^([^@]+)@(?:gmail|googlemail)\.com$/i', $email, $gm ) && substr_count( $gm[1], '.' ) >= 3 ) {
			return $labels['gmail_dots'];
		}
		if ( $own ) {
			$host = preg_quote( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), '#' );
			$msg2 = preg_replace( '#(https?://)?(www\.)?' . $host . '[^\s"\'<>]*#i', ' ', $msg );
		} else {
			$msg2 = $msg;
		}
		$links = preg_match_all( '#https?://|www\.[a-z0-9-]+\.|\[url|<a\s#i', $msg2 );
		if ( $links > $c['max_links'] ) {
			return $labels['links'];
		}
		if ( $c['words_on'] && '' !== trim( $c['words'] ) ) {
			$words = array_filter( array_map( 'trim', explode( "\n", strtolower( $c['words'] ) ) ) );
			$low   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name . ' ' . $msg ) : strtolower( $name . ' ' . $msg );
			foreach ( $words as $w ) {
				if ( preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $w, '/' ) . '(?![\p{L}\p{N}])/u', $low ) ) {
					return $labels['words'] . ' (' . $w . ')';
				}
			}
		}
		if ( $c['scripts'] && preg_match_all( '/[\p{Cyrillic}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Arabic}\p{Thai}]/u', $name . ' ' . $msg ) >= 4 ) {
			return $labels['script'];
		}
		if ( $c['disposable'] && $email && self::disposable( $email ) ) {
			return $labels['disposable'];
		}
		if ( ! empty( $c['mx_check'] ) && $email && ! self::mx_ok( $email ) ) {
			return $labels['mx'];
		}
		return '';
	}

	/**
	 * Señales de bots en los campos: correo repetido en empresa o nombre, y teléfono de otro país.
	 *
	 * @param array  $flat  Campos (clave => valor).
	 * @param string $email Correo del visitante.
	 * @return string Motivo o ''.
	 */
	public static function field_reason( $flat, $email ) {
		$c      = self::config();
		$labels = self::reasons();
		if ( ! empty( $c['field_email'] ) && $email ) {
			$n = 0;
			foreach ( $flat as $v ) {
				if ( strtolower( trim( (string) $v ) ) === $email ) {
					$n++;
				}
			}
			if ( $n >= 2 ) {
				return $labels['field_email'];
			}
		}
		if ( ! empty( $c['phone_geo'] ) ) {
			foreach ( $flat as $k => $v ) {
				if ( preg_match( '/tel|phone|fono|whats|celu|movil|móvil|mobile/i', (string) $k ) && '' !== trim( (string) $v ) ) {
					$r = self::phone_reason( (string) $v );
					if ( $r ) {
						return $r;
					}
				}
			}
		}
		return '';
	}

	/**
	 * Lo mismo, pero leyendo el texto de un correo de formulario ("Empresa: …", "Teléfono: …").
	 *
	 * @param string $text Texto del correo.
	 * @param string $email Correo del visitante.
	 * @return string Motivo o ''.
	 */
	public static function text_field_reason( $text, $email ) {
		$c      = self::config();
		$labels = self::reasons();
		if ( ! empty( $c['field_email'] ) && $email && preg_match( '/(?:empresa|compa[nñ][ií]a|company|nombre|name)[^:\n]{0,25}:\s*' . preg_quote( $email, '/' ) . '/iu', $text ) ) {
			return $labels['field_email'];
		}
		if ( ! empty( $c['phone_geo'] ) && preg_match_all( '/(?:tel[eé]fono|phone|whats\s?app|celular|m[oó]vil)[^:\n]{0,25}:\s*([+\d][\d\s().\-]{5,22})/iu', $text, $m ) ) {
			foreach ( $m[1] as $ph ) {
				$r = self::phone_reason( $ph );
				if ( $r ) {
					return $r;
				}
			}
		}
		return '';
	}

	/**
	 * ¿El teléfono es de un país no permitido? Conservador: solo marca lo claro.
	 *
	 * @param string $raw Teléfono escrito.
	 * @return string Motivo o ''.
	 */
	public static function phone_reason( $raw ) {
		$c   = self::config();
		$geo = array_filter( array_map( 'trim', explode( ',', strtoupper( (string) $c['geo'] ) ) ) );
		if ( ! $geo ) {
			return '';
		}
		$codes = array(
			'AR' => '54',
			'UY' => '598',
			'CL' => '56',
			'PE' => '51',
			'BO' => '591',
			'PY' => '595',
			'BR' => '55',
			'MX' => '52',
			'CO' => '57',
			'VE' => '58',
			'EC' => '593',
			'ES' => '34',
			'US' => '1',
			'CA' => '1',
			'IT' => '39',
			'FR' => '33',
			'DE' => '49',
			'GB' => '44',
			'PT' => '351',
			'CR' => '506',
			'PA' => '507',
			'GT' => '502',
			'DO' => '1',
			'RU' => '7',
			'KZ' => '7',
		);
		foreach ( $geo as $g ) {
			if ( ! isset( $codes[ $g ] ) ) {
				return ''; // Un país que no conocemos: mejor no juzgar.
			}
		}
		$raw    = trim( $raw );
		$digits = preg_replace( '/\D+/', '', $raw );
		if ( '' === $digits ) {
			return '';
		}
		$label = self::reasons()['phone'];
		if ( '+' === substr( $raw, 0, 1 ) || 0 === strpos( $digits, '00' ) ) {
			$d = ltrim( '+' === substr( $raw, 0, 1 ) ? $digits : substr( $digits, 2 ), '0' );
			foreach ( $geo as $g ) {
				if ( 0 === strpos( $d, $codes[ $g ] ) ) {
					return '';
				}
			}
			return $label;
		}
		// Sin prefijo: el formato ruso/kazajo (11 dígitos que empiezan con 7 u 8) no existe en Latinoamérica.
		if ( ! array_intersect( $geo, array( 'RU', 'KZ', 'US', 'CA', 'DO' ) ) && 11 === strlen( $digits ) && in_array( $digits[0], array( '7', '8' ), true ) ) {
			return $label;
		}
		return '';
	}

	/**
	 * ¿Es una señal clara de bot? Solo esas suman para bloquear la IP en todo el sitio.
	 * (Repetir un mensaje, mandar varios seguidos o escribir desde otro país puede hacerlo una persona.)
	 *
	 * @param string $reason Motivo.
	 * @return bool
	 */
	public static function strong( $reason ) {
		$l = self::reasons();
		foreach ( array( 'js', 'trap', 'bbcode', 'sfs', 'gmail_dots', 'field_email', 'disposable', 'mx', 'script', 'links', 'name_link', 'turnstile' ) as $k ) {
			if ( isset( $l[ $k ] ) && 0 === strpos( (string) $reason, $l[ $k ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Motivos legibles.
	 *
	 * @return array
	 */
	public static function reasons() {
		return array(
			'js'         => __( 'Envío sin pasar por la página (bot)', 'optimizador-pro' ),
			'trap'       => __( 'Completó el campo trampa invisible', 'optimizador-pro' ),
			'fast'       => __( 'Enviado demasiado rápido', 'optimizador-pro' ),
			'turnstile'  => __( 'No pasó la verificación de Cloudflare', 'optimizador-pro' ),
			'name_link'  => __( 'Enlace en el nombre', 'optimizador-pro' ),
			'links'      => __( 'Demasiados enlaces', 'optimizador-pro' ),
			'words'      => __( 'Palabras de spam', 'optimizador-pro' ),
			'script'     => __( 'Texto en un alfabeto ajeno al sitio', 'optimizador-pro' ),
			'disposable' => __( 'Correo descartable', 'optimizador-pro' ),
			'rate'       => __( 'Demasiados envíos desde la misma IP', 'optimizador-pro' ),
			'dup'        => __( 'Mismo mensaje enviado varias veces', 'optimizador-pro' ),
			'sfs'        => __( 'IP o correo reportados como spammers (StopForumSpam)', 'optimizador-pro' ),
			'bbcode'     => __( 'Códigos de foro ([url], [b]…) típicos de programas de spam', 'optimizador-pro' ),
			'gmail_dots' => __( 'Gmail disfrazado con muchos puntos', 'optimizador-pro' ),
			'field_email' => __( 'El correo repetido en otros campos (empresa o nombre)', 'optimizador-pro' ),
			'phone'      => __( 'Teléfono de un país no permitido', 'optimizador-pro' ),
			'mx'         => __( 'El dominio del correo no existe o no recibe mails', 'optimizador-pro' ),
		);
	}

	/**
	 * Aplana los campos (arrays anidados).
	 *
	 * @param array  $a      Campos.
	 * @param string $prefix Prefijo.
	 * @return array
	 */
	private static function flatten( $a, $prefix = '' ) {
		$out = array();
		foreach ( (array) $a as $k => $v ) {
			$key = '' === $prefix ? (string) $k : $prefix . '[' . $k . ']';
			if ( is_array( $v ) ) {
				$out = array_merge( $out, self::flatten( $v, $key ) );
			} elseif ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
				$out[ $key ] = substr( (string) $v, 0, 5000 );
			}
		}
		return $out;
	}

	/**
	 * Dominios de correo descartables más comunes.
	 *
	 * @param string $email Correo.
	 * @return bool
	 */
	public static function disposable( $email ) {
		static $list = null;
		$d = strtolower( (string) substr( (string) strrchr( (string) $email, '@' ), 1 ) );
		if ( '' === $d ) {
			return false;
		}
		if ( null === $list ) {
			$list = array();
			$file = OPRO_DIR . 'data/disposable-domains.txt';
			// Más de 10.000 dominios (lista pública CC0); se carga solo cuando llega un formulario.
			foreach ( is_readable( $file ) ? (array) file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array() as $l ) {
				if ( '#' !== $l[0] ) {
					$list[ $l ] = true;
				}
			}
			foreach ( array( 'mailinator.com', 'guerrillamail.com', 'yopmail.com', '10minutemail.com', 'temp-mail.org', 'tempmail.com', 'trashmail.com', 'maildrop.cc', 'getnada.com', 'mail.tm' ) as $l ) {
				$list[ $l ] = true; // Por si falta el archivo.
			}
		}
		// También los subdominios (x.mailinator.com).
		$parts = explode( '.', $d );
		for ( $i = 0; $i < count( $parts ) - 1; $i++ ) {
			if ( isset( $list[ implode( '.', array_slice( $parts, $i ) ) ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * ¿El dominio del correo puede recibir mails? (MX o A en el DNS; se guarda 7 días).
	 *
	 * @param string $email Correo.
	 * @return bool true si existe o no se pudo comprobar.
	 */
	public static function mx_ok( $email ) {
		$d = strtolower( (string) substr( (string) strrchr( (string) $email, '@' ), 1 ) );
		if ( '' === $d || ! function_exists( 'checkdnsrr' ) ) {
			return true;
		}
		if ( in_array( $d, array( 'gmail.com', 'hotmail.com', 'outlook.com', 'yahoo.com', 'icloud.com', 'live.com', 'yahoo.com.ar', 'hotmail.com.ar', 'outlook.es', 'proton.me', 'protonmail.com' ), true ) ) {
			return true;
		}
		$key = 'opro_mx_' . md5( $d );
		$c   = get_transient( $key );
		if ( false !== $c ) {
			return 'n' !== $c;
		}
		$ok = @checkdnsrr( $d . '.', 'MX' ) || @checkdnsrr( $d . '.', 'A' ) || @checkdnsrr( $d . '.', 'AAAA' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $ok ) {
			// ¿El servidor puede consultar el DNS? Si ni gmail.com responde, no se juzga a nadie.
			$dns = get_transient( 'opro_dns_works' );
			if ( false === $dns ) {
				$dns = @checkdnsrr( 'gmail.com.', 'MX' ) ? 'y' : 'n'; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				set_transient( 'opro_dns_works', $dns, HOUR_IN_SECONDS );
			}
			if ( 'y' !== $dns ) {
				return true;
			}
		}
		set_transient( $key, $ok ? 'y' : 'n', $ok ? WEEK_IN_SECONDS : DAY_IN_SECONDS );
		return $ok;
	}

	/**
	 * ¿La IP superó el límite de envíos por hora?
	 *
	 * @param string $ip  IP.
	 * @param int    $max Máximo.
	 * @return bool
	 */
	private static function rate_exceeded( $ip, $max ) {
		$key  = 'opro_as_r_' . md5( $ip );
		$hits = get_transient( $key );
		$hits = is_array( $hits ) ? $hits : array();
		$now  = time();
		$hits = array_values(
			array_filter(
				$hits,
				function ( $t ) use ( $now ) {
					return $t > $now - HOUR_IN_SECONDS;
				}
			)
		);
		$hits[] = $now;
		set_transient( $key, array_slice( $hits, -50 ), HOUR_IN_SECONDS );
		return count( $hits ) > $max;
	}

	/**
	 * Tres bloqueos en una hora: la IP queda bloqueada con el firewall.
	 *
	 * @param string $ip IP.
	 */
	private static function strike( $ip ) {
		if ( ! class_exists( 'OPRO_Firewall' ) || '0.0.0.0' === $ip || OPRO_Firewall::is_loopback( $ip ) ) {
			return;
		}
		$key = 'opro_as_s_' . md5( $ip );
		$n   = (int) get_transient( $key ) + 1;
		set_transient( $key, $n, HOUR_IN_SECONDS );
		if ( $n >= 3 ) {
			delete_transient( $key );
			OPRO_Firewall::ban( $ip, __( 'Antispam: 3 envíos de spam en una hora', 'optimizador-pro' ) );
		}
	}

	/**
	 * StopForumSpam (IP y hash del correo; se guarda un día).
	 *
	 * @param string $ip    IP.
	 * @param string $email Correo.
	 * @return bool
	 */
	public static function sfs_listed( $ip, $email ) {
		if ( '0.0.0.0' === $ip || ( class_exists( 'OPRO_Firewall' ) && OPRO_Firewall::is_loopback( $ip ) ) ) {
			$ip = '';
		}
		if ( '' === $ip && '' === $email ) {
			return false;
		}
		$key = 'opro_as_sfs_' . md5( $ip . '|' . $email );
		$hit = get_transient( $key );
		if ( false !== $hit ) {
			return 'y' === $hit;
		}
		$args = array( 'json' => '', 'confidence' => '' );
		if ( $ip ) {
			$args['ip'] = $ip;
		}
		if ( $email ) {
			$args['emailhash'] = md5( $email );
		}
		$r = wp_remote_get( add_query_arg( $args, 'https://api.stopforumspam.org/api' ), array( 'timeout' => 4 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return false; // Si la API no responde, no se bloquea a nadie.
		}
		$d  = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		$is = false;
		foreach ( array( 'ip', 'emailhash' ) as $k ) {
			if ( ! empty( $d[ $k ]['appears'] ) && ( (float) ( $d[ $k ]['confidence'] ?? 0 ) >= 40 || (int) ( $d[ $k ]['frequency'] ?? 0 ) >= 5 ) ) {
				$is = true;
			}
		}
		set_transient( $key, $is ? 'y' : 'n', DAY_IN_SECONDS );
		return $is;
	}

	/**
	 * Verifica Cloudflare Turnstile.
	 *
	 * @param string $token Respuesta del widget.
	 * @param string $ip    IP.
	 * @param array  $c     Config.
	 * @return bool
	 */
	/**
	 * ¿Hay claves de Cloudflare Turnstile cargadas?
	 *
	 * @return bool
	 */
	public static function turnstile_ready() {
		$c = self::config();
		if ( '' === (string) $c['ts_site'] || '' === (string) $c['ts_secret'] ) {
			return false;
		}
		// v2.9.1: si la clave secreta ya no se puede descifrar (por ejemplo, se cambiaron las claves de wp-config.php),
		// Turnstile dejaba pasar a todos sin avisar. Ahora se marca como roto y el panel lo avisa.
		if ( '' === OPRO_Tracking::decrypt( $c['ts_secret'] ) ) {
			if ( ! get_option( 'opro_ts_broken' ) ) {
				update_option( 'opro_ts_broken', time(), false );
			}
			return false;
		}
		if ( get_option( 'opro_ts_broken' ) ) {
			delete_option( 'opro_ts_broken' );
		}
		return true;
	}

	/**
	 * Aviso en el panel cuando la clave de Turnstile quedó ilegible (v2.9.1).
	 */
	public static function broken_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! get_option( 'opro_ts_broken' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>Optimizador Pro:</strong> ' . esc_html__( 'La verificación de Cloudflare Turnstile está apagada: la clave secreta guardada ya no se puede leer (pasa si se cambiaron las claves de seguridad de wp-config.php). Volvé a cargar la clave secreta en Protección → Antispam.', 'optimizador-pro' ) . '</p></div>';
	}

	/**
	 * Verifica Turnstile con las claves del antispam (lo usa también el login).
	 *
	 * @param string $token Respuesta del widget.
	 * @return bool
	 */
	public static function turnstile_check( $token ) {
		return self::turnstile_ok( (string) $token, OPRO_Activity::ip(), self::config() );
	}

	/**
	 * Verificación de Turnstile en el servidor de Cloudflare.
	 *
	 * @param string $token Respuesta del widget.
	 * @param string $ip    IP.
	 * @param array  $c     Config.
	 * @return bool
	 */
	private static function turnstile_ok( $token, $ip, $c ) {
		if ( '' === $token ) {
			return false;
		}
		$secret = OPRO_Tracking::decrypt( $c['ts_secret'] );
		if ( '' === $secret ) {
			// v2.9.1: clave ilegible. No se puede verificar; queda marcado y el panel avisa (turnstile_ready).
			self::turnstile_ready();
			return true;
		}
		$r = wp_remote_post(
			'https://challenges.cloudflare.com/turnstile/v0/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- verificación de Turnstile en el servidor de Cloudflare
			array(
				'timeout' => 5,
				'body'    => array(
					'secret'   => $secret,
					'response' => $token,
					'remoteip' => $ip,
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return true; // Cloudflare no responde: no se bloquea a nadie.
		}
		$d = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		return ! empty( $d['success'] );
	}

	/* =====================================================================
	 * Registro y contadores
	 * ================================================================== */

	/**
	 * Registra un envío marcado.
	 *
	 * @param string $ctx    Origen.
	 * @param string $form   Formulario.
	 * @param string $ip     IP.
	 * @param string $email  Correo.
	 * @param string $reason Motivo.
	 * @param string $text   Texto.
	 */
	private static function log( $ctx, $form, $ip, $email, $reason, $text ) {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'   => time(),
				'ctx'    => $ctx,
				'form'   => mb_substr( (string) $form, 0, 60 ),
				'ip'     => $ip,
				'cc'     => self::config()['geo_on'] ? self::country( $ip ) : (string) get_transient( 'opro_geo_' . md5( $ip ) ),
				'email'  => $email,
				'reason' => $reason,
				'text'   => mb_substr( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ), 0, 160 ),
				'mode'   => self::config()['mode'],
			)
		);
		update_option( self::LOG, array_slice( $log, 0, 200 ), false );
	}

	/**
	 * Registro.
	 *
	 * @return array
	 */
	public static function entries() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Suma al contador del día.
	 *
	 * @param string $kind spam|ok.
	 */
	private static function count( $kind ) {
		$s   = get_option( self::STATS, array() );
		$s   = is_array( $s ) ? $s : array();
		$day = gmdate( 'Y-m-d' );
		if ( ! isset( $s[ $day ] ) ) {
			$s[ $day ] = array(
				'spam' => 0,
				'ok'   => 0,
			);
		}
		$s[ $day ][ $kind ]++;
		krsort( $s );
		update_option( self::STATS, array_slice( $s, 0, 60, true ), false );
	}

	/**
	 * Totales de los últimos días.
	 *
	 * @param int $days Días.
	 * @return array [ spam, ok ]
	 */
	public static function totals( $days = 30 ) {
		$s   = get_option( self::STATS, array() );
		$out = array(
			'spam' => 0,
			'ok'   => 0,
		);
		$min = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		foreach ( is_array( $s ) ? $s : array() as $d => $v ) {
			if ( $d >= $min ) {
				$out['spam'] += (int) $v['spam'];
				$out['ok']   += (int) $v['ok'];
			}
		}
		return $out;
	}

	/**
	 * "No era spam": agrega el correo (o la IP) a la lista permitida.
	 *
	 * @param int $i Posición en el registro.
	 * @return string|WP_Error Lo agregado.
	 */
	public static function allow_entry( $i ) {
		$log = self::entries();
		if ( ! isset( $log[ $i ] ) ) {
			return new WP_Error( 'opro_as', __( 'Ese registro ya no está.', 'optimizador-pro' ) );
		}
		$add = $log[ $i ]['email'] ? $log[ $i ]['email'] : $log[ $i ]['ip'];
		$c   = self::config();
		$all = array_filter( array_map( 'trim', explode( "\n", (string) $c['allow'] ) ) );
		if ( ! in_array( $add, $all, true ) ) {
			$all[] = $add;
		}
		$c['allow'] = implode( "\n", $all );
		update_option( self::OPTION, $c, true );
		if ( class_exists( 'OPRO_Firewall' ) && ! $log[ $i ]['email'] ) {
			OPRO_Firewall::unban( $log[ $i ]['ip'] );
		}
		$log[ $i ]['allowed'] = 1;
		update_option( self::LOG, $log, false );
		return $add;
	}

	/**
	 * Mensaje que ve el visitante.
	 *
	 * @return string
	 */
	public static function message() {
		return __( 'No pudimos enviar tu mensaje porque parece automático. Si sos una persona, esperá unos segundos y volvé a intentar, o contactanos por teléfono o WhatsApp.', 'optimizador-pro' );
	}

	/* =====================================================================
	 * Integraciones
	 * ================================================================== */

	/**
	 * Contact Form 7.
	 *
	 * @param bool   $spam       Ya marcado.
	 * @param object $submission Envío.
	 * @return bool
	 */
	public static function cf7( $spam, $submission = null ) {
		if ( $spam ) {
			return $spam;
		}
		$data = $submission && method_exists( $submission, 'get_posted_data' ) ? $submission->get_posted_data() : array();
		$form = ( $submission && method_exists( $submission, 'get_contact_form' ) && $submission->get_contact_form() ) ? $submission->get_contact_form()->title() : '';
		$r    = self::check( 'cf7', $data, $form );
		if ( $r && $submission && method_exists( $submission, 'add_spam_log' ) ) {
			$submission->add_spam_log(
				array(
					'agent'  => 'optimizador-pro',
					'reason' => $r,
				)
			);
		}
		return (bool) $r;
	}

	/**
	 * Elementor Pro.
	 *
	 * @param object $record       Registro.
	 * @param object $ajax_handler Manejador.
	 */
	public static function elementor( $record, $ajax_handler ) {
		$fields = (array) $record->get( 'fields' );
		$vals   = array();
		foreach ( $fields as $id => $f ) {
			$vals[ ( isset( $f['title'] ) && $f['title'] ? $f['title'] : $id ) ] = isset( $f['value'] ) ? $f['value'] : '';
		}
		$r = self::check( 'elementor', $vals, (string) $record->get_form_settings( 'form_name' ) );
		if ( $r ) {
			$first = array_key_first( $fields );
			$ajax_handler->add_error( null !== $first ? $first : 'opro', self::message() );
			$ajax_handler->add_error_message( self::message() );
		}
	}

	/**
	 * WPForms.
	 *
	 * @param array $fields    Campos.
	 * @param array $entry     Entrada.
	 * @param array $form_data Formulario.
	 */
	public static function wpforms( $fields, $entry, $form_data ) {
		$vals = array();
		foreach ( (array) $fields as $f ) {
			$vals[ isset( $f['name'] ) ? $f['name'] : count( $vals ) ] = isset( $f['value'] ) ? $f['value'] : '';
		}
		$r = self::check( 'wpforms', $vals, isset( $form_data['settings']['form_title'] ) ? $form_data['settings']['form_title'] : '' );
		if ( $r && function_exists( 'wpforms' ) ) {
			wpforms()->process->errors[ $form_data['id'] ]['header'] = self::message();
		}
	}

	/**
	 * Fluent Forms.
	 *
	 * @param array $errors   Errores.
	 * @param array $data     Datos.
	 * @param mixed $form     Formulario.
	 * @param array $fields   Campos.
	 * @return array
	 */
	public static function fluent( $errors, $data = array(), $form = null, $fields = array() ) {
		$r = self::check( 'fluentforms', (array) $data, is_object( $form ) && isset( $form->title ) ? $form->title : '' );
		if ( $r ) {
			$errors['opro_spam'] = array( self::message() );
		}
		return $errors;
	}

	/**
	 * Gravity Forms.
	 *
	 * @param bool  $is_spam Ya marcado.
	 * @param array $form    Formulario.
	 * @param array $entry   Entrada.
	 * @return bool
	 */
	public static function gravity( $is_spam, $form = array(), $entry = array() ) {
		if ( $is_spam ) {
			return $is_spam;
		}
		$vals = array();
		foreach ( (array) $entry as $k => $v ) {
			if ( is_numeric( $k ) || false !== strpos( (string) $k, '.' ) ) {
				$vals[ 'input_' . $k ] = $v;
			}
		}
		return (bool) self::check( 'gravity', $vals, isset( $form['title'] ) ? $form['title'] : '' );
	}

	/**
	 * Comentarios.
	 *
	 * @param array $data Comentario.
	 * @return array
	 */
	public static function comment( $data ) {
		if ( ! empty( $data['comment_type'] ) && in_array( $data['comment_type'], array( 'pingback', 'trackback' ), true ) ) {
			return $data;
		}
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $data;
		}
		$r = self::check(
			'comentario',
			array(
				'author'  => $data['comment_author'] ?? '',
				'email'   => $data['comment_author_email'] ?? '',
				'comment' => $data['comment_content'] ?? '',
			),
			get_the_title( (int) ( $data['comment_post_ID'] ?? 0 ) )
		);
		if ( $r ) {
			wp_die( esc_html( self::message() ), esc_html__( 'Comentario no enviado', 'optimizador-pro' ), array( 'response' => 403, 'back_link' => true ) );
		}
		return $data;
	}

	/**
	 * Registro de usuarios (WordPress y WooCommerce).
	 *
	 * @param WP_Error $errors Errores.
	 * @param string   $login  Usuario.
	 * @param string   $email  Correo.
	 * @return WP_Error
	 */
	public static function register( $errors, $login = '', $email = '' ) {
		$r = self::check(
			'registro',
			array(
				'user_name' => $login,
				'email'     => $email,
			),
			__( 'Registro', 'optimizador-pro' )
		);
		if ( $r && is_wp_error( $errors ) ) {
			$errors->add( 'opro_spam', self::message() );
		}
		return $errors;
	}

	/**
	 * "Olvidé mi contraseña".
	 *
	 * @param WP_Error $errors Errores.
	 */
	public static function lostpassword( $errors ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$login = isset( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) : '';
		$r     = self::check( 'contraseña', array( 'user_name' => $login ), __( 'Olvidé mi contraseña', 'optimizador-pro' ) );
		if ( $r && is_wp_error( $errors ) ) {
			$errors->add( 'opro_spam', self::message() );
		}
	}

	/**
	 * Formularios que hay en el sitio.
	 *
	 * @return array Nombres.
	 */
	public static function form_plugins() {
		$out = array();
		$map = array(
			'contact-form-7/wp-contact-form-7.php' => 'Contact Form 7',
			'elementor-pro/elementor-pro.php'      => 'Elementor Pro',
			'pro-elements/pro-elements.php'        => 'Pro Elements',
			'wpforms-lite/wpforms.php'             => 'WPForms',
			'wpforms/wpforms.php'                  => 'WPForms',
			'fluentform/fluentform.php'            => 'Fluent Forms',
			'gravityforms/gravityforms.php'        => 'Gravity Forms',
		);
		foreach ( $map as $f => $n ) {
			if ( opro_is_plugin_active( $f ) ) {
				$out[ $n ] = $n;
			}
		}
		if ( get_option( 'users_can_register' ) ) {
			$out['registro'] = __( 'registro de usuarios', 'optimizador-pro' );
		}
		if ( 'open' === get_option( 'default_comment_status' ) && ! OPRO_Settings::on( 'disable_comments' ) ) {
			$out['comentarios'] = __( 'comentarios', 'optimizador-pro' );
		}
		return array_values( $out );
	}
}
