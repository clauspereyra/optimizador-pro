<?php
/**
 * Medición: Google Analytics 4, píxel de Meta con API de conversiones y eventos automáticos
 * (formularios enviados, clics en WhatsApp, teléfono y email).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Medición.
 */
class OPRO_Tracking {

	const OPTION      = 'opro_tracking';
	const GRAPH       = 'v25.0';
	const STATS       = 'opro_capi_stats';

	/**
	 * Valores por defecto.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'ga4_on'      => 0,
			'ga4_id'      => '',
			'px_on'       => 0,
			'px_id'       => '',
			'capi_on'     => 0,
			'capi_token'  => '', // Cifrado.
			'capi_test'   => '',
			'capi_pv'     => 0,  // También PageView por el servidor.
			'delay'       => 1,  // Cargar las librerías con la primera interacción.
			'skip_admins' => 1,
			'ev_forms'    => 1,
			'ev_whatsapp' => 1,
			'ev_tel'      => 1,
			'ev_wc'       => 0,  // v2.11: compras de WooCommerce (se enciende a mano: otro plugin puede estar mandándolas).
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
	 * Guarda (saneado).
	 *
	 * @param array $in Datos.
	 * @return array|WP_Error
	 */
	public static function save( $in ) {
		$c = self::config();
		foreach ( array( 'ga4_on', 'px_on', 'capi_on', 'capi_pv', 'delay', 'skip_admins', 'ev_forms', 'ev_whatsapp', 'ev_tel', 'ev_wc' ) as $k ) {
			if ( array_key_exists( $k, $in ) ) {
				$c[ $k ] = $in[ $k ] ? 1 : 0;
			}
		}
		// Se puede pegar el código completo que da Google o Meta: se saca el ID solo.
		if ( isset( $in['ga4_id'] ) && strlen( (string) $in['ga4_id'] ) > 20 ) {
			$ids          = self::ids_in( $in['ga4_id'] );
			$in['ga4_id'] = $ids['ga4'] ? $ids['ga4'][0] : $in['ga4_id'];
		}
		if ( isset( $in['px_id'] ) && strlen( (string) $in['px_id'] ) > 20 ) {
			$ids         = self::ids_in( $in['px_id'] );
			$in['px_id'] = $ids['pixel'] ? $ids['pixel'][0] : $in['px_id'];
		}
		if ( isset( $in['ga4_id'] ) ) {
			$v = strtoupper( trim( (string) $in['ga4_id'] ) );
			if ( '' !== $v && ! preg_match( '/^G-[A-Z0-9]{6,12}$/', $v ) ) {
				return new WP_Error( 'opro_trk', __( 'El ID de Google Analytics tiene que ser como G-ABC123XYZ (lo ves en Analytics → Administrar → Flujos de datos).', 'optimizador-pro' ) );
			}
			$c['ga4_id'] = $v;
		}
		if ( isset( $in['px_id'] ) ) {
			$v = preg_replace( '/\D/', '', (string) $in['px_id'] );
			if ( '' !== $v && ! preg_match( '/^\d{10,20}$/', $v ) ) {
				return new WP_Error( 'opro_trk', __( 'El ID del píxel son 15 o 16 números (Administrador de eventos de Meta → tu píxel → Configuración).', 'optimizador-pro' ) );
			}
			$c['px_id'] = $v;
		}
		if ( isset( $in['capi_token'] ) && '' !== trim( (string) $in['capi_token'] ) ) {
			$t = trim( (string) $in['capi_token'] );
			if ( ! preg_match( '/^[A-Za-z0-9_\-]{60,400}$/', $t ) ) {
				return new WP_Error( 'opro_trk', __( 'El token de la API de conversiones no tiene el formato esperado (una cadena larga de letras y números).', 'optimizador-pro' ) );
			}
			$c['capi_token'] = self::encrypt( $t );
		}
		if ( ! empty( $in['capi_token_delete'] ) ) {
			$c['capi_token'] = '';
		}
		if ( isset( $in['capi_test'] ) ) {
			$c['capi_test'] = preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) $in['capi_test'] ) );
		}
		$c['ga4_on'] = $c['ga4_on'] && $c['ga4_id'] ? 1 : 0;
		$c['px_on']  = $c['px_on'] && $c['px_id'] ? 1 : 0;
		update_option( self::OPTION, $c, true );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return $c;
	}

	/* =====================================================================
	 * Cifrado de credenciales (las claves no quedan legibles en una copia de la base)
	 * ================================================================== */

	/**
	 * Clave derivada de las sales de wp-config.
	 *
	 * @return string
	 */
	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|opro-secret', true );
	}

	/**
	 * Cifra.
	 *
	 * @param string $plain Texto.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		if ( '' === (string) $plain ) {
			return '';
		}
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return 'b64:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		$iv  = random_bytes( 16 );
		$enc = openssl_encrypt( $plain, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
		return 'enc:' . base64_encode( $iv . $enc ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Descifra.
	 *
	 * @param string $stored Guardado.
	 * @return string
	 */
	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 === strpos( $stored, 'b64:' ) ) {
			return (string) base64_decode( substr( $stored, 4 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		}
		if ( 0 !== strpos( $stored, 'enc:' ) || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 4 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( strlen( $raw ) < 17 ) {
			return '';
		}
		$out = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
		return false === $out ? '' : $out;
	}

	/* =====================================================================
	 * Frontend
	 * ================================================================== */

	/**
	 * Hooks (solo si hay algo para medir).
	 */
	public static function init() {
		add_action( 'wp_ajax_opro_capi', array( __CLASS__, 'capi_receive' ) );
		add_action( 'wp_ajax_nopriv_opro_capi', array( __CLASS__, 'capi_receive' ) );
		add_action( 'opro_capi_flush', array( __CLASS__, 'flush_queue' ) );
		$c = self::config();
		if ( ( $c['ga4_on'] || $c['px_on'] || OPRO_Settings::on( 'gtm' ) ) && ! is_admin() ) {
			add_action( 'wp_head', array( __CLASS__, 'head' ), 3 );
			add_action( 'wp_body_open', array( __CLASS__, 'noscript' ), 2 );
		}
	}

	/**
	 * ¿Esta visita no se mide? (vista previa, Elementor o un administrador con sesión).
	 *
	 * @return bool
	 */
	public static function skip() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_customize_preview() || isset( $_GET['elementor-preview'] ) || is_preview() ) {
			return true;
		}
		return self::skip_user();
	}

	/**
	 * ¿El usuario actual no se mide? (sirve también en pedidos sin página, como agregar al carrito).
	 *
	 * @return bool
	 */
	public static function skip_user() {
		$c = self::config();
		return $c['skip_admins'] && is_user_logged_in() && current_user_can( 'edit_posts' );
	}

	/**
	 * Código en el head.
	 */
	public static function head() {
		if ( self::skip() ) {
			return;
		}
		$c     = self::config();
		$guard = get_option( 'opro_trk_guard' );
		// Si ese Analytics ya lo carga Tag Manager, no se carga de nuevo (se contaría todo doble).
		$in_gtm = $c['ga4_on'] && is_array( $guard ) && in_array( $c['ga4_id'], (array) $guard['ga_in_gtm'], true );
		$cfg    = array(
			'ga'    => ( $c['ga4_on'] && ! $in_gtm ) ? $c['ga4_id'] : '',
			'gaev'  => $in_gtm,
			'px'    => $c['px_on'] ? $c['px_id'] : '',
			'delay' => (bool) $c['delay'],
			'ev'    => array(
				'f' => (bool) $c['ev_forms'],
				'w' => (bool) $c['ev_whatsapp'],
				't' => (bool) $c['ev_tel'],
			),
			'capi'  => ( $c['px_on'] && $c['capi_on'] && $c['capi_token'] ) ? admin_url( 'admin-ajax.php?action=opro_capi' ) : '',
			'cpv'   => (bool) $c['capi_pv'],
			'wc'    => $c['ev_wc'] && class_exists( 'WooCommerce' ),
		);
		echo "<!-- Medición: Optimizador Pro -->\n";
		echo '<script id="opro-track" data-no-delay data-opro-keep>' . self::js( $cfg ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Configuración con wp_json_encode y código propio.
	}

	/**
	 * Píxel sin JavaScript.
	 */
	public static function noscript() {
		$c = self::config();
		if ( ! $c['px_on'] || self::skip() ) {
			return;
		}
		echo '<noscript><img height="1" width="1" style="display:none" alt="" src="' . esc_url( 'https://www.facebook.com/tr?id=' . $c['px_id'] . '&ev=PageView&noscript=1' ) . '"></noscript>' . "\n";
	}

	/**
	 * Script de medición.
	 *
	 * @param array $cfg Configuración.
	 * @return string
	 */
	public static function js( $cfg ) {
		return '(function(){var C=' . wp_json_encode( $cfg ) . ',w=window,d=document;'
			// Identificador de evento (el mismo para el píxel y la API de conversiones: Meta descarta el duplicado).
			. 'function eid(){return Date.now().toString(36)+Math.random().toString(36).slice(2,10);}'
			. 'w.dataLayer=w.dataLayer||[];'
			. 'if(C.ga){w.gtag=w.gtag||function(){w.dataLayer.push(arguments);};w.gtag("js",new Date());w.gtag("config",C.ga);}'
			// Analytics dentro de Tag Manager: solo se mandan los eventos (los toma la etiqueta de Google de GTM).
			. 'if(!C.ga&&C.gaev){w.gtag=w.gtag||function(){w.dataLayer.push(arguments);};}'
			. 'if(C.px&&!w.fbq){var n=w.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments);};if(!w._fbq)w._fbq=n;n.push=n;n.loaded=!0;n.version="2.0";n.queue=[];}'
			. 'if(C.px&&w.oproCM&&w.oproCM.ad===false){w.fbq("consent","revoke");}' // v2.7: Consent Mode.
			. 'if(C.px){w.fbq("init",C.px);var pv=eid();w.fbq("track","PageView",{},{eventID:pv});if(C.capi&&C.cpv)beacon("PageView",pv,"");}'
			// Librerías: con la primera interacción (o 3,5 s después de cargar) para no frenar la página.
			. 'var loaded=false,evs=["scroll","mousemove","touchstart","keydown","click"];'
			. 'function add(src){var s=d.createElement("script");s.async=true;s.src=src;d.head.appendChild(s);}'
			. 'function load(){if(loaded)return;loaded=true;evs.forEach(function(e){w.removeEventListener(e,load,{passive:true});});if(C.ga)add("https://www.googletagmanager.com/gtag/js?id="+encodeURIComponent(C.ga));if(C.px)add("https://connect.facebook.net/en_US/fbevents.js");}'
			. 'if(C.delay){evs.forEach(function(e){w.addEventListener(e,load,{passive:true});});w.addEventListener("load",function(){setTimeout(load,3500);});}else{load();}'
			. 'function beacon(e,id,l){if(w.oproCM&&w.oproCM.ad===false)return;try{var b=JSON.stringify({e:e,id:id,u:location.href,l:l||""});navigator.sendBeacon?navigator.sendBeacon(C.capi,new Blob([b],{type:"text/plain"})):fetch(C.capi,{method:"POST",body:b,keepalive:true});}catch(x){}}'
			// Un evento: Analytics, Meta (navegador + servidor) y dataLayer (para quien use Tag Manager).
			. 'var last={};function send(type,label){var k=type+label;if(last[k]&&Date.now()-last[k]<2000)return;last[k]=Date.now();load();'
			. 'var ga={form:"generate_lead",whatsapp:"click_whatsapp",phone:"click_phone",email:"click_email"}[type],meta=type==="form"?"Lead":"Contact",id=eid();'
			. 'w.dataLayer.push({event:"opro_"+type,opro_label:label,opro_event_id:id});'
			. 'if((C.ga||C.gaev)&&w.gtag)w.gtag("event",ga,{event_label:label,method:type});'
			. 'if(C.px&&w.fbq)w.fbq("track",meta,{content_name:label||type},{eventID:id});'
			. 'if(C.capi)beacon(meta,id,label||type);}'
			// v2.11: compras de WooCommerce. Con Analytics directo (o dentro de GTM) el evento va por gtag y a Tag Manager le
			// llega con el prefijo opro_, para no contarlo dos veces; si solo hay Tag Manager, va con el nombre estándar.
			. 'if(C.wc)w.oproWC=function(n,x,id,ref){id=id||eid();var g=C.ga||C.gaev,t=x.total,y={};for(var k in x)if(k!=="total")y[k]=x[k];'
			. 'w.dataLayer.push({ecommerce:null});w.dataLayer.push({event:(g?"opro_":"")+n,ecommerce:y,opro_event_id:id});if(g)w.gtag("event",n,y);'
			. 'if(C.px&&w.fbq){var m={view_item:"ViewContent",add_to_cart:"AddToCart",begin_checkout:"InitiateCheckout",purchase:"Purchase"}[n],s=x.items.map(function(i){return{id:i.item_id,quantity:i.quantity,item_price:i.price}});'
			. 'if(m)w.fbq("track",m,{content_type:"product",content_ids:s.map(function(i){return i.id}),contents:s,value:t===undefined?x.value:t,currency:x.currency},{eventID:id});}'
			. 'if(n==="purchase"&&C.capi)beacon("Purchase",id,ref);if(n==="purchase"||n==="add_to_cart")load();};'
			// Clics en WhatsApp, teléfono y email.
			. 'd.addEventListener("click",function(e){var a=e.target&&e.target.closest?e.target.closest("a[href]"):null;if(!a)return;var h=a.getAttribute("href")||"";'
			. 'if(C.ev.w&&/^(https?:)?\/\/(wa\.me|api\.whatsapp\.com|web\.whatsapp\.com|chat\.whatsapp\.com)|^whatsapp:/i.test(h))send("whatsapp",(a.textContent||"").trim().slice(0,60)||"WhatsApp");'
			. 'else if(C.ev.t&&/^tel:/i.test(h))send("phone",h.slice(4));'
			. 'else if(C.ev.t&&/^mailto:/i.test(h))send("email",h.slice(7).split("?")[0]);},true);'
			// Formularios enviados con éxito: Elementor, Contact Form 7, WPForms, Fluent Forms y Gravity Forms.
			. 'if(C.ev.f){d.addEventListener("wpcf7mailsent",function(e){send("form","CF7 "+(e.detail&&e.detail.contactFormId||""));});'
			. 'var jq=function(){var $=w.jQuery;if(!$)return false;$(d).on("submit_success",function(e){var f=e.target&&e.target.getAttribute?(e.target.getAttribute("name")||e.target.id||""):"";send("form",f||"Elementor");});'
			. '$(d).on("wpformsAjaxSubmitSuccess",function(){send("form","WPForms");});$(d).on("fluentform_submission_success",function(){send("form","Fluent Forms");});$(d).on("gform_confirmation_loaded",function(e,id){send("form","Gravity "+id);});return true;};'
			. 'if(!jq())d.addEventListener("DOMContentLoaded",jq);}'
			. '})();';
	}

	/* =====================================================================
	 * API de conversiones (Meta) desde el servidor
	 * ================================================================== */

	/**
	 * Recibe un evento del navegador y lo reenvía a Meta (sin esperar la respuesta).
	 */
	public static function capi_receive() {
		$c = self::config();
		if ( ! $c['px_on'] || ! $c['capi_on'] || ! $c['capi_token'] ) {
			wp_die( '', '', array( 'response' => 204 ) );
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ), 0, 400 ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' === $ua || preg_match( '/bot|crawl|spider|lighthouse|headless|pagespeed/i', $ua ) ) {
			wp_die( '', '', array( 'response' => 204 ) );
		}
		$ip = class_exists( 'OPRO_Activity' ) ? OPRO_Activity::ip() : '';
		$in = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 2048 ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $in ) || ! in_array( $in['e'] ?? '', array( 'Lead', 'Contact', 'PageView', 'Purchase' ), true ) || ! preg_match( '/^[a-z0-9]{8,40}$/', (string) ( $in['id'] ?? '' ) ) ) {
			wp_die( '', '', array( 'response' => 204 ) );
		}
		$url = esc_url_raw( (string) ( $in['u'] ?? '' ) );
		if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			wp_die( '', '', array( 'response' => 204 ) );
		}
		if ( 'Purchase' === $in['e'] ) {
			// v2.11: el navegador solo dice qué pedido es (con su clave); los datos salen del pedido.
			if ( $c['ev_wc'] && class_exists( 'WooCommerce' ) ) {
				OPRO_Woo::from_browser( sanitize_text_field( (string) ( $in['l'] ?? '' ) ) );
			}
			wp_die( '', '', array( 'response' => 204 ) );
		}
		$event = self::event( $in['e'], $in['id'], $url, sanitize_text_field( (string) ( $in['l'] ?? '' ) ), $ip, $ua );
		if ( 'PageView' === $in['e'] ) {
			// v2.10: las visitas no se mandan una por una (cada vista hacía otro pedido a Meta y 3 escrituras en la base):
			// van a una cola en un archivo y salen juntas cada 5 minutos.
			self::enqueue( $event );
			wp_die( '', '', array( 'response' => 204 ) );
		}
		$key = 'opro_capi_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= 30 ) {
			wp_die( '', '', array( 'response' => 204 ) );
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		self::send( array( $event ), false );
		self::count( $in['e'] );
		wp_die( '', '', array( 'response' => 204 ) );
	}

	/**
	 * Archivo de la cola de visitas para Meta (v2.10).
	 *
	 * @return string
	 */
	public static function queue_file() {
		return trailingslashit( WP_CONTENT_DIR ) . 'opro-data/capi-queue.jsonl';
	}

	/**
	 * Agrega un evento a la cola (una línea JSON; sin tocar la base de datos).
	 *
	 * @param array $event Evento.
	 */
	private static function enqueue( $event ) {
		$file = self::queue_file();
		$dir  = dirname( $file );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return;
		}
		if ( ! is_file( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( is_file( $file ) && filesize( $file ) > 2 * MB_IN_BYTES ) {
			return; // Tope: si el envío está trabado (o alguien manda basura), no crece sin fin.
		}
		@file_put_contents( $file, wp_json_encode( $event ) . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( ! wp_next_scheduled( 'opro_capi_flush' ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'opro_capi_flush' );
		}
	}

	/**
	 * Manda la cola a Meta en lotes de hasta 500 eventos (cron).
	 */
	public static function flush_queue() {
		$file = self::queue_file();
		if ( ! is_file( $file ) ) {
			return;
		}
		$work = $file . '.sending';
		if ( ! is_file( $work ) && ! @rename( $file, $work ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			return;
		}
		$lines  = (array) @file( $work, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$events = array();
		$old    = time() - 6 * DAY_IN_SECONDS; // Meta no acepta eventos de más de 7 días.
		foreach ( $lines as $l ) {
			$e = json_decode( (string) $l, true );
			if ( is_array( $e ) && isset( $e['event_name'], $e['event_time'] ) && (int) $e['event_time'] > $old ) {
				$events[] = $e;
			}
		}
		$sent = 0;
		foreach ( array_chunk( $events, 500 ) as $batch ) {
			$r = self::send( $batch, true );
			if ( is_wp_error( $r ) ) {
				break; // Lo que no salió se pierde (las visitas no son críticas); la prueba de conexión muestra el error.
			}
			$sent += count( $batch );
		}
		@unlink( $work ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
		if ( $sent ) {
			self::count( 'PageView', $sent );
		}
		if ( is_file( $file ) && ! wp_next_scheduled( 'opro_capi_flush' ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'opro_capi_flush' );
		}
	}

	/**
	 * Arma un evento para la API de conversiones.
	 *
	 * @param string $name  Evento.
	 * @param string $id    Id (deduplicación con el píxel).
	 * @param string $url   Página.
	 * @param string $label Detalle.
	 * @param string $ip    IP.
	 * @param string $ua    Navegador.
	 * @return array
	 */
	public static function event( $name, $id, $url, $label, $ip, $ua ) {
		$user = array_merge(
			array(
				'client_ip_address' => $ip,
				'client_user_agent' => $ua,
			),
			self::meta_cookies( $url )
		);
		$e = array(
			'event_name'       => $name,
			'event_time'       => time(),
			'event_id'         => $id,
			'event_source_url' => $url,
			'action_source'    => 'website',
			'user_data'        => $user,
		);
		if ( $label ) {
			$e['custom_data'] = array( 'content_name' => substr( $label, 0, 100 ) );
		}
		return $e;
	}

	/**
	 * Cookies con las que Meta reconoce la visita.
	 *
	 * @param string $url Página (por si trae fbclid).
	 * @return array fbp y fbc.
	 */
	public static function meta_cookies( $url ) {
		$user = array();
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput
		if ( ! empty( $_COOKIE['_fbp'] ) && preg_match( '/^fb\.\d\.\d+\.\d+$/', (string) $_COOKIE['_fbp'] ) ) {
			$user['fbp'] = (string) $_COOKIE['_fbp'];
		}
		if ( ! empty( $_COOKIE['_fbc'] ) && preg_match( '/^fb\.\d\.\d+\.[\w\-]+$/', (string) $_COOKIE['_fbc'] ) ) {
			$user['fbc'] = (string) $_COOKIE['_fbc'];
		} elseif ( preg_match( '/[?&]fbclid=([\w\-]+)/', $url, $m ) ) {
			$user['fbc'] = 'fb.1.' . ( time() * 1000 ) . '.' . $m[1];
		}
		// phpcs:enable
		return $user;
	}

	/**
	 * Envía eventos a Meta.
	 *
	 * @param array $events   Eventos.
	 * @param bool  $blocking Esperar la respuesta (prueba).
	 * @return array|WP_Error
	 */
	public static function send( $events, $blocking ) {
		$c     = self::config();
		$token = self::decrypt( $c['capi_token'] );
		if ( ! $token || ! $c['px_id'] ) {
			return new WP_Error( 'opro_trk', __( 'Faltan el ID del píxel o el token.', 'optimizador-pro' ) );
		}
		$body = array( 'data' => wp_json_encode( $events ) );
		if ( $c['capi_test'] ) {
			$body['test_event_code'] = $c['capi_test'];
		}
		$r = wp_remote_post(
			'https://graph.facebook.com/' . self::GRAPH . '/' . rawurlencode( $c['px_id'] ) . '/events?access_token=' . rawurlencode( $token ),
			array(
				'timeout'  => $blocking ? 15 : 2,
				'blocking' => $blocking,
				'body'     => $body,
			)
		);
		if ( ! $blocking ) {
			return array();
		}
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		$code = (int) wp_remote_retrieve_response_code( $r );
		if ( 200 !== $code ) {
			$msg = isset( $json['error']['message'] ) ? (string) $json['error']['message'] : 'HTTP ' . $code;
			if ( false !== stripos( $msg, 'access token' ) || false !== stripos( $msg, 'OAuth' ) ) {
				$msg = __( 'Meta rechazó el token: generalo de nuevo en Administrador de eventos → tu píxel → Configuración → API de conversiones → Generar token de acceso.', 'optimizador-pro' ) . ' (' . $msg . ')';
			}
			return new WP_Error( 'opro_trk', $msg );
		}
		return is_array( $json ) ? $json : array();
	}

	/**
	 * Prueba de conexión: manda un PageView de prueba y espera la respuesta.
	 *
	 * @return array|WP_Error
	 */
	public static function capi_test() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ), 0, 400 ) : 'OptimizadorPro'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$e  = self::event( 'PageView', 'oprotest' . wp_generate_password( 8, false, false ), home_url( '/' ), 'Prueba de Optimizador Pro', OPRO_Activity::ip(), $ua );
		$e['event_id'] = strtolower( $e['event_id'] );
		return self::send( array( $e ), true );
	}

	/**
	 * Cuenta eventos enviados por día (últimos 30).
	 *
	 * @param string $name Evento.
	 */
	public static function count( $name, $n = 1 ) {
		$s   = get_option( self::STATS, array() );
		$s   = is_array( $s ) ? $s : array();
		$day = wp_date( 'Y-m-d' );
		$s[ $day ][ $name ] = ( isset( $s[ $day ][ $name ] ) ? $s[ $day ][ $name ] : 0 ) + (int) $n;
		ksort( $s );
		update_option( self::STATS, array_slice( $s, -30, null, true ), false );
	}

	/**
	 * Eventos enviados al servidor de Meta en los últimos días.
	 *
	 * @param int $days Días.
	 * @return array nombre => cantidad
	 */
	public static function capi_totals( $days = 28 ) {
		$s   = get_option( self::STATS, array() );
		$out = array();
		$min = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		foreach ( (array) $s as $day => $ev ) {
			if ( $day < $min ) {
				continue;
			}
			foreach ( $ev as $k => $v ) {
				$out[ $k ] = ( isset( $out[ $k ] ) ? $out[ $k ] : 0 ) + $v;
			}
		}
		return $out;
	}

	/**
	 * IDs que el plugin está midiendo (para avisar de duplicados).
	 *
	 * @return array
	 */
	public static function active_ids() {
		$c   = self::config();
		$ids = array();
		if ( $c['ga4_on'] ) {
			$ids[] = $c['ga4_id'];
		}
		if ( $c['px_on'] ) {
			$ids[] = 'Meta Pixel ' . $c['px_id'];
		}
		return $ids;
	}

	/**
	 * Duplicados: el mismo ID en un código activo de la pestaña Código o dentro de Tag Manager.
	 *
	 * @return string[]
	 */
	public static function duplicates() {
		$ld  = self::loader_dupes();
		$out = $ld['msgs'];
		$ids = self::active_ids();
		if ( ! $ids ) {
			return $out;
		}
		foreach ( OPRO_Snippets::all() as $s ) {
			if ( ! $s['active'] ) {
				continue;
			}
			$same = array_intersect( $ids, OPRO_Snippets::tracking_ids( $s['code'] ) );
			if ( $same ) {
				/* translators: 1: ids, 2: snippet */
				$out[] = sprintf( __( '%1$s también se carga desde el código "%2$s" (pestaña Código): desactivá ese código para no contar todo doble.', 'optimizador-pro' ), implode( ', ', $same ), $s['title'] );
			}
		}
		$all = OPRO_Settings::all();
		if ( OPRO_Settings::on( 'gtm' ) && $all['gtm_id'] && class_exists( 'OPRO_Assist' ) ) {
			$g = OPRO_Assist::gtm_contents( strtoupper( $all['gtm_id'] ) );
			if ( is_array( $g ) ) {
				$c = self::config();
				if ( $c['px_on'] && preg_grep( '/meta|facebook/i', (array) $g['other'] ) ) {
					/* translators: %s: GTM */
					$out[] = sprintf( __( 'Tag Manager %s parece tener un píxel de Meta: si es el mismo, apagá uno de los dos.', 'optimizador-pro' ), $all['gtm_id'] );
				}
			}
		}
		return $out;
	}
	/* =====================================================================
	 * v1.4.2 · Protección contra medición duplicada
	 * ================================================================== */

	/**
	 * Tag Manager activos: el del plugin y los de códigos activos de la pestaña Código.
	 *
	 * @return array id => [ fuentes ]
	 */
	public static function gtm_sources() {
		$out = array();
		$all = OPRO_Settings::all();
		if ( OPRO_Settings::on( 'gtm' ) && $all['gtm_id'] ) {
			$out[ strtoupper( $all['gtm_id'] ) ][] = array(
				'kind'  => 'plugin',
				'title' => __( 'Tag Manager de Optimizador Pro', 'optimizador-pro' ),
			);
		}
		foreach ( OPRO_Snippets::all() as $sn ) {
			if ( ! $sn['active'] ) {
				continue;
			}
			foreach ( OPRO_Snippets::tracking_ids( $sn['code'] ) as $tid ) {
				if ( 0 === strpos( $tid, 'GTM-' ) && preg_match( '/gtm\.js|googletagmanager\.com\/ns\.html/', $sn['code'] ) ) {
					$out[ $tid ][] = array(
						'kind'  => 'snippet',
						'id'    => $sn['id'],
						'title' => $sn['title'],
						'body'  => false !== strpos( $sn['code'], 'ns.html' ) && false === strpos( $sn['code'], 'gtm.js' ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * ¿El código está con "cargar con retraso"?
	 *
	 * @param string $id Código.
	 * @return bool
	 */
	private static function snippet_delayed( $id ) {
		$sn = OPRO_Snippets::get( $id );
		return $sn && ! empty( $sn['delay'] );
	}

	/**
	 * Recalcula qué Analytics ya están dentro de los Tag Manager activos (lo usa el frontend).
	 *
	 * @return array
	 */
	public static function refresh_guard() {
		$ga = array();
		$ok = true;
		if ( class_exists( 'OPRO_Assist' ) ) {
			foreach ( array_keys( self::gtm_sources() ) as $gtm ) {
				$g = OPRO_Assist::gtm_contents( $gtm );
				if ( is_array( $g ) ) {
					$ga = array_merge( $ga, (array) $g['ga4'] );
				} else {
					$ok = false;
				}
			}
		}
		$prev = get_option( 'opro_trk_guard' );
		// Si no se pudo leer el contenedor, se mantiene lo último conocido.
		if ( ! $ok && is_array( $prev ) ) {
			$ga = array_merge( $ga, (array) $prev['ga_in_gtm'] );
		}
		$res = array(
			'time'      => time(),
			'ga_in_gtm' => array_values( array_unique( $ga ) ),
		);
		update_option( 'opro_trk_guard', $res, true );
		return $res;
	}

	/**
	 * Cargadores repetidos de Tag Manager y de Analytics.
	 *
	 * @return array [ msgs[], fix[] (ids de códigos a desactivar) ]
	 */
	public static function loader_dupes() {
		$msgs = array();
		$fix  = array();
		foreach ( self::gtm_sources() as $gtm => $src ) {
			$heads = array_values(
				array_filter(
					$src,
					function ( $x ) {
						return empty( $x['body'] );
					}
				)
			);
			if ( count( $heads ) < 2 ) {
				continue;
			}
			// Se queda el del plugin (o el primero); los demás códigos se apagan, junto con su parte del body.
			$keep = $heads[0];
			foreach ( $src as $x ) {
				if ( 'snippet' === $x['kind'] && ( 'plugin' === $keep['kind'] || $x['id'] !== $keep['id'] ) ) {
					$fix[] = $x['id'];
				}
			}
			/* translators: 1: GTM, 2: list */
			$msgs[] = sprintf( __( 'Tag Manager %1$s se carga más de una vez (%2$s).', 'optimizador-pro' ), $gtm, implode( ', ', wp_list_pluck( $src, 'title' ) ) );
		}
		// Cargadores que no salen del plugin ni de la pestaña Código (tema, Elementor, otro plugin).
		$html = get_transient( 'opro_home_html' );
		if ( false === $html && class_exists( 'OPRO_Assist' ) ) {
			$h    = OPRO_Assist::fetch_home();
			$html = $h['ok'] ? $h['html'] : '';
			set_transient( 'opro_home_html', $html, 10 * MINUTE_IN_SECONDS );
		}
		if ( $html ) {
			$known = self::gtm_sources();
			if ( preg_match_all( '/[\'"](GTM-[A-Z0-9]{4,12})[\'"]\s*\)\s*;?\s*<\/script>|gtm\.js\?id=\'?\s*\+?\s*(?:encodeURIComponent\()?["\']?(GTM-[A-Z0-9]{4,12})/', preg_replace( '#<template\b[^>]*data-opro-delay.*?</template>#s', '', $html ), $mm, PREG_SET_ORDER ) ) {
				$cnt = array();
				foreach ( $mm as $row ) {
					$id         = ! empty( $row[1] ) ? $row[1] : $row[2];
					$cnt[ $id ] = ( $cnt[ $id ] ?? 0 ) + 1;
				}
				foreach ( $cnt as $id => $n ) {
					// Lo que se ve en el HTML: el del plugin y los códigos sin retraso (los retrasados van en plantilla).
					$visible = 0;
					foreach ( isset( $known[ $id ] ) ? $known[ $id ] : array() as $x ) {
						if ( 'plugin' === $x['kind'] || ( empty( $x['body'] ) && ! self::snippet_delayed( $x['id'] ) ) ) {
							$visible++;
						}
					}
					if ( $n > $visible && $n >= 2 ) {
						/* translators: %s: GTM */
						$msgs[] = sprintf( __( 'Tag Manager %s aparece más de una vez en la página, y uno no sale de Optimizador Pro ni de la pestaña Código (puede estar en el tema, en Elementor → Código personalizado o en otro plugin). Buscalo en Asistente → "¿De dónde sale esto?" escribiendo el ID.', 'optimizador-pro' ), $id );
					}
				}
			}
		}
		$c     = self::config();
		$guard = get_option( 'opro_trk_guard' );
		$ga_in = is_array( $guard ) ? (array) $guard['ga_in_gtm'] : array();
		foreach ( OPRO_Snippets::all() as $sn ) {
			if ( ! $sn['active'] || ! preg_match( '/gtag\/js\?id=G-|gtag\(\s*[\'"]config[\'"]/', $sn['code'] ) ) {
				continue;
			}
			$ids = array_filter(
				OPRO_Snippets::tracking_ids( $sn['code'] ),
				function ( $x ) {
					return 0 === strpos( $x, 'G-' );
				}
			);
			$dup = array_intersect( $ids, array_merge( $ga_in, $c['ga4_on'] ? array( $c['ga4_id'] ) : array() ) );
			if ( $dup ) {
				$fix[] = $sn['id'];
				/* translators: 1: GA, 2: snippet */
				$msgs[] = sprintf( __( 'El código "%2$s" vuelve a cargar %1$s, que ya se carga desde Medición o Tag Manager.', 'optimizador-pro' ), implode( ', ', $dup ), $sn['title'] );
			}
		}
		return array(
			'msgs' => array_values( array_unique( $msgs ) ),
			'fix'  => array_values( array_unique( $fix ) ),
		);
	}

	/**
	 * Apaga los códigos repetidos.
	 *
	 * @return array Mensajes.
	 */
	public static function fix_dupes() {
		$d    = self::loader_dupes();
		$done = array();
		foreach ( $d['fix'] as $id ) {
			$sn = OPRO_Snippets::get( $id );
			if ( $sn && $sn['active'] ) {
				OPRO_Snippets::set_active( $id, false );
				/* translators: %s: snippet */
				$done[] = sprintf( __( 'Código "%s" desactivado', 'optimizador-pro' ), $sn['title'] );
			}
		}
		self::refresh_guard();
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return $done;
	}

	/* =====================================================================
	 * v1.4.1 · Configuración fácil: encontrar los IDs que ya existen
	 * ================================================================== */

	/**
	 * Saca IDs de un texto o de un código pegado completo.
	 *
	 * @param string $text Texto.
	 * @return array [ ga4[], gtm[], pixel[] ]
	 */
	public static function ids_in( $text ) {
		$text = (string) $text;
		$out  = array(
			'ga4'   => array(),
			'gtm'   => array(),
			'pixel' => array(),
		);
		if ( preg_match_all( '/\bG-[A-Z0-9]{6,12}\b/', $text, $m ) ) {
			$out['ga4'] = array_values( array_unique( $m[0] ) );
		}
		if ( preg_match_all( '/\bGTM-[A-Z0-9]{4,12}\b/', $text, $m ) ) {
			$out['gtm'] = array_values( array_unique( $m[0] ) );
		}
		if ( preg_match_all( '/fbq\(\s*[\'"]init[\'"]\s*,\s*[\'"]?(\d{10,20})|facebook\.com\/tr\?id=(\d{10,20})|"?(?:pixel_?id|facebook_pixel_id|fb_pixel(?:_id)?)"?[\s:=;,\[\{"\']{1,12}(?:[as]:\d+:)?[\s"\'\{]*(\d{10,20})/i', $text, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $row ) {
				$id = ! empty( $row[1] ) ? $row[1] : ( ! empty( $row[2] ) ? $row[2] : ( $row[3] ?? '' ) );
				if ( $id ) {
					$out['pixel'][] = $id;
				}
			}
			$out['pixel'] = array_values( array_unique( $out['pixel'] ) );
		}
		return $out;
	}

	/**
	 * Busca los IDs de Analytics, Tag Manager y el píxel en el sitio, en la pestaña Código
	 * y en los plugins de medición más usados.
	 *
	 * @return array Lista de [ type, id, source, plugin ].
	 */
	public static function detect() {
		$found = array();
		$add   = function ( $ids, $source, $plugin = '' ) use ( &$found ) {
			foreach ( array( 'ga4', 'gtm', 'pixel' ) as $t ) {
				foreach ( $ids[ $t ] as $id ) {
					$k = $t . '|' . $id;
					if ( ! isset( $found[ $k ] ) ) {
						$found[ $k ] = array(
							'type'    => $t,
							'id'      => $id,
							'sources' => array(),
							'plugin'  => $plugin,
						);
					}
					$found[ $k ]['sources'][] = $source;
				}
			}
		};

		// 1) Plugins de medición (sus ajustes guardados).
		$plugins = array(
			'googlesitekit_analytics-4_settings'  => 'Site Kit',
			'googlesitekit_tagmanager_settings'   => 'Site Kit',
			'pys_core'                            => 'PixelYourSite',
			'pys_facebook'                        => 'PixelYourSite',
			'facebook_config'                     => 'Facebook for WordPress',
			'facebook_for_woocommerce_pixel_id'   => 'Facebook for WooCommerce',
			'wc_facebook_pixel_id'                => 'Facebook for WooCommerce',
			'monsterinsights_settings'            => 'MonsterInsights',
			'exactmetrics_settings'               => 'ExactMetrics',
			'gtm4wp-options'                      => 'GTM4WP',
			'gap_options'                         => 'GA Google Analytics',
			'rank_math_google_analytic_options'   => 'Rank Math',
			'woocommerce_google_analytics_settings' => 'WooCommerce Google Analytics',
			'ga4wp_settings'                      => 'GA4WP',
			'ihaf_insert_header'                  => 'Insert Headers and Footers',
			'ihaf_insert_body'                    => 'Insert Headers and Footers',
			'hfcm_scripts'                        => 'Header Footer Code Manager',
		);
		foreach ( $plugins as $opt => $name ) {
			$v = get_option( $opt, null );
			if ( null === $v || false === $v || '' === $v ) {
				continue;
			}
			$txt = is_scalar( $v ) ? (string) $v : wp_json_encode( $v );
			if ( is_scalar( $v ) && preg_match( '/^\d{10,20}$/', (string) $v ) && false !== strpos( $opt, 'pixel' ) ) {
				$txt = 'fbq("init","' . $v . '")';
			}
			$add( self::ids_in( $txt ), $name, $name );
		}

		// 2) Códigos de la pestaña Código (activos o no) y WPCode.
		foreach ( OPRO_Snippets::all() as $sn ) {
			/* translators: %s: snippet */
			$add( self::ids_in( $sn['code'] ), sprintf( __( 'código "%s"', 'optimizador-pro' ), $sn['title'] ) . ( $sn['active'] ? '' : ' (' . __( 'desactivado', 'optimizador-pro' ) . ')' ) );
		}
		// 3) Opciones del tema (scripts en el encabezado de Astra y otros).
		foreach ( array( 'astra-settings', 'theme_mods_' . get_stylesheet() ) as $opt ) {
			$v = get_option( $opt );
			if ( $v ) {
				$add( self::ids_in( wp_json_encode( $v ) ), __( 'ajustes del tema', 'optimizador-pro' ) );
			}
		}
		// 4) La página de inicio tal como la ve un visitante (cubre plugins y códigos que no conocemos).
		if ( class_exists( 'OPRO_Assist' ) ) {
			$h = OPRO_Assist::fetch_home();
			if ( $h['ok'] ) {
				// Lo que pone el propio plugin no cuenta como "encontrado".
				$html = preg_replace( '#<script id="opro-track".*?</script>#s', '', $h['html'] );
				$add( self::ids_in( $html ), __( 'página de inicio', 'optimizador-pro' ) );
			}
		}
		// 5) Dentro del Tag Manager (lo que tiene adentro el contenedor publicado).
		foreach ( $found as $f ) {
			if ( 'gtm' === $f['type'] && class_exists( 'OPRO_Assist' ) ) {
				$g = OPRO_Assist::gtm_contents( $f['id'] );
				if ( is_array( $g ) ) {
					/* translators: %s: GTM */
					$add( array( 'ga4' => $g['ga4'], 'gtm' => array(), 'pixel' => array() ), sprintf( __( 'dentro de Tag Manager %s', 'optimizador-pro' ), $f['id'] ) );
				}
			}
		}
		foreach ( $found as &$f ) {
			$f['sources'] = array_values( array_unique( $f['sources'] ) );
		}
		unset( $f );
		return array_values( $found );
	}

	/**
	 * Propuesta: qué ID usar de cada tipo (el que más aparece) y qué hay que apagar para no duplicar.
	 *
	 * @param array $found Encontrados.
	 * @return array [ ga4, pixel, gtm, in_gtm, conflicts[] ]
	 */
	public static function proposal( $found ) {
		$pick = array(
			'ga4'   => '',
			'pixel' => '',
			'gtm'   => '',
		);
		$best = array();
		$off = '(' . __( 'desactivado', 'optimizador-pro' ) . ')';
		foreach ( $found as $f ) {
			// Lo que solo aparece en códigos desactivados no se propone (puede ser viejo).
			$live = array_filter(
				$f['sources'],
				function ( $src ) use ( $off ) {
					return false === strpos( $src, $off );
				}
			);
			if ( ! $live ) {
				continue;
			}
			$score = count( $live ) + ( in_array( __( 'página de inicio', 'optimizador-pro' ), $f['sources'], true ) ? 5 : 0 );
			// El de Site Kit manda: es la propiedad cuyas estadísticas se ven en Site Kit.
			if ( in_array( 'Site Kit', $f['sources'], true ) ) {
				$score += 10;
			}
			if ( ! isset( $best[ $f['type'] ] ) || $score > $best[ $f['type'] ] ) {
				$best[ $f['type'] ]  = $score;
				$pick[ $f['type'] ] = $f['id'];
			}
		}
		// Si Analytics ya está dentro del Tag Manager, no se instala por separado.
		$in_gtm = false;
		foreach ( $found as $f ) {
			if ( 'ga4' === $f['type'] && $f['id'] === $pick['ga4'] ) {
				foreach ( $f['sources'] as $src ) {
					if ( 0 === strpos( $src, __( 'dentro de Tag Manager', 'optimizador-pro' ) ) ) {
						$in_gtm = true;
					}
				}
			}
		}
		return array_merge( $pick, array( 'in_gtm' => $in_gtm ) );
	}

	/**
	 * ¿Site Kit está poniendo su propio código de Analytics o Tag Manager?
	 *
	 * @return array Opciones de Site Kit que insertan código.
	 */
	public static function sitekit_snippets() {
		$out = array();
		if ( ! defined( 'GOOGLESITEKIT_VERSION' ) && ! opro_is_plugin_active( 'google-site-kit/google-site-kit.php' ) ) {
			return $out;
		}
		foreach ( array( 'googlesitekit_analytics-4_settings' => 'Analytics', 'googlesitekit_tagmanager_settings' => 'Tag Manager' ) as $opt => $lbl ) {
			$v = get_option( $opt );
			if ( is_array( $v ) && ! empty( $v['useSnippet'] ) && ( ! empty( $v['measurementID'] ) || ! empty( $v['containerID'] ) ) ) {
				$out[ $opt ] = $lbl;
			}
		}
		return $out;
	}

	/**
	 * Aplica la propuesta: completa los IDs, activa la medición y apaga lo que duplicaría.
	 *
	 * @return array|WP_Error Mensajes.
	 */
	public static function apply_detected() {
		$found = self::detect();
		$p     = self::proposal( $found );
		if ( ! $p['ga4'] && ! $p['pixel'] && ! $p['gtm'] ) {
			return new WP_Error( 'opro_trk', __( 'No encontramos códigos de Google ni de Facebook instalados en este sitio. Pegá los IDs a mano (el botón "¿Dónde lo encuentro?" te lleva).', 'optimizador-pro' ) );
		}
		$done   = array();
		$before = self::config();
		$in     = array();
		if ( $p['ga4'] && ! $p['in_gtm'] ) {
			$in['ga4_on'] = 1;
			$in['ga4_id'] = $p['ga4'];
			/* translators: %s: id */
			$done[] = sprintf( __( 'Google Analytics %s', 'optimizador-pro' ), $p['ga4'] );
		}
		if ( $p['pixel'] ) {
			$in['px_on'] = 1;
			$in['px_id'] = $p['pixel'];
			/* translators: %s: id */
			$done[] = sprintf( __( 'Píxel de Facebook %s', 'optimizador-pro' ), $p['pixel'] );
		}
		$r = self::save( $in );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$rows = array(
			array(
				'option' => self::OPTION,
				'old'    => $before,
				'new'    => $r,
			),
		);
		if ( $p['gtm'] ) {
			$all  = OPRO_Settings::all();
			$prev = get_option( OPRO_Settings::OPTION, array() );
			if ( ! OPRO_Settings::on( 'gtm' ) || $all['gtm_id'] !== $p['gtm'] ) {
				$all['gtm_id']     = $p['gtm'];
				$all['gtm_mode']   = $r['delay'] ? 'delay' : 'normal';
				$all['opt']['gtm'] = 1;
				OPRO_Settings::save( $all );
				$rows[] = array(
					'option' => OPRO_Settings::OPTION,
					'old'    => $prev,
					'new'    => get_option( OPRO_Settings::OPTION ),
				);
			}
			/* translators: %s: id */
			$done[] = sprintf( __( 'Tag Manager %s', 'optimizador-pro' ), $p['gtm'] ) . ( $p['in_gtm'] ? ' (' . __( 'Analytics ya está adentro', 'optimizador-pro' ) . ')' : '' );
		}
		// Lo que quedaría duplicado: códigos de la pestaña Código con esos mismos IDs y el código de Site Kit.
		$ids = array_filter( array( $p['ga4'], $p['gtm'], $p['pixel'] ? 'Meta Pixel ' . $p['pixel'] : '' ) );
		foreach ( OPRO_Snippets::all() as $sn ) {
			if ( $sn['active'] && array_intersect( $ids, OPRO_Snippets::tracking_ids( $sn['code'] ) ) ) {
				OPRO_Snippets::set_active( $sn['id'], false );
				/* translators: %s: snippet */
				$done[] = sprintf( __( 'código "%s" desactivado (ahora lo hace Medición)', 'optimizador-pro' ), $sn['title'] );
			}
		}
		$sk = self::sitekit_off();
		if ( $sk ) {
			$done[] = $sk;
		}
		self::refresh_guard();
		OPRO_Changes::record( __( 'Medición: configuración automática', 'optimizador-pro' ), 'options', $rows, $done );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		set_transient( 'opro_postcheck_' . get_current_user_id(), 1, 10 * MINUTE_IN_SECONDS );
		return array( 'changed' => $done );
	}

	/**
	 * Apaga el código que inserta Site Kit (Site Kit sigue mostrando las estadísticas).
	 *
	 * @return string Mensaje (vacío si no había nada).
	 */
	public static function sitekit_off() {
		$sk = self::sitekit_snippets();
		if ( ! $sk ) {
			return '';
		}
		$rows = array();
		foreach ( array_keys( $sk ) as $opt ) {
			$v      = get_option( $opt );
			$rows[] = array(
				'option' => $opt,
				'key'    => 'useSnippet',
				'old'    => $v['useSnippet'],
				'new'    => false,
			);
			$v['useSnippet'] = false;
			update_option( $opt, $v );
		}
		OPRO_Changes::record( __( 'Site Kit: deja de insertar el código (lo hace Medición)', 'optimizador-pro' ), 'optkeys', $rows, array_values( $sk ) );
		/* translators: %s: list */
		return sprintf( __( 'Site Kit ya no inserta el código de %s (las estadísticas se siguen viendo en Site Kit)', 'optimizador-pro' ), implode( ' y ', $sk ) );
	}
}

/**
 * is_plugin_active sin cargar wp-admin/includes/plugin.php en el frontend.
 *
 * @param string $file Plugin.
 * @return bool
 */
if ( ! function_exists( 'opro_is_plugin_active' ) ) {
	function opro_is_plugin_active( $file ) { // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
		return in_array( $file, (array) get_option( 'active_plugins', array() ), true );
	}
}
