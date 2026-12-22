<?php
/**
 * Visibilidad en buscadores e IA (v2.6):
 * - ¿Los robots de IA pueden entrar? (robots.txt, Cloudflare, bloqueos por user-agent)
 * - Visitas de robots de IA y de personas que llegan desde ChatGPT, Perplexity, Gemini…
 * - Contactos (formularios, WhatsApp, teléfono) según de dónde vino la visita.
 * - Códigos de verificación de buscadores.
 * - Seguimiento manual de presencia en respuestas de IA (preguntas del mes).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Visibilidad.
 */
class OPRO_Visibility {

	const STATS   = 'opro_vis_stats';
	const ACCESS  = 'opro_ai_access';
	const VERIFY  = 'opro_verify';
	const PROMPTS = 'opro_ai_prompts';

	/**
	 * Robots de IA y buscadores que importan (nombre => patrón del user-agent).
	 *
	 * @return array
	 */
	public static function bots() {
		return array(
			'GPTBot'          => 'gptbot',
			'OAI-SearchBot'   => 'oai-searchbot',
			'ChatGPT-User'    => 'chatgpt-user',
			'ClaudeBot'       => 'claudebot',
			'Claude-SearchBot' => 'claude-searchbot',
			'Claude-User'     => 'claude-user',
			'PerplexityBot'   => 'perplexitybot',
			'Perplexity-User' => 'perplexity-user',
			'Applebot'        => 'applebot',
			'Meta-ExternalAgent' => 'meta-externalagent',
			'Bingbot'         => 'bingbot',
			'Googlebot'       => 'googlebot',
		);
	}

	/**
	 * Expresión con todos los robots de IA (la usa también el firewall para no frenarlos).
	 *
	 * @return string
	 */
	public static function ai_regex() {
		return '/gptbot|oai-searchbot|chatgpt-user|claudebot|claude-searchbot|claude-user|perplexitybot|perplexity-user|meta-externalagent|applebot-extended|amazonbot|duckassistbot|mistralai-user/i';
	}

	/**
	 * Ganchos.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'verify_metas' ), 1 );
		if ( OPRO_Settings::on( 'ai_visits' ) ) {
			add_action( 'wp', array( __CLASS__, 'count_bot' ), 1 ); // v2.7: en "wp" ya no entran los pedidos de la API REST.
			add_action( 'wp_footer', array( __CLASS__, 'beacon_script' ), 99 );
			add_action( 'wp_ajax_nopriv_opro_vis', array( __CLASS__, 'receive' ) );
			add_action( 'wp_ajax_opro_vis', array( __CLASS__, 'receive' ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Contadores (por día, 120 días).
	 * ------------------------------------------------------------------- */

	/**
	 * Suma uno a un contador.
	 *
	 * @param string $group bots|ref|lead.
	 * @param string $key   Clave.
	 */
	private static function bump( $group, $key ) {
		$s   = get_option( self::STATS, array() );
		$s   = is_array( $s ) ? $s : array();
		$day = gmdate( 'Y-m-d' );
		if ( ! isset( $s[ $day ] ) ) {
			$s[ $day ] = array();
			ksort( $s );
			$s = array_slice( $s, -120, null, true );
		}
		$s[ $day ][ $group ][ $key ] = ( $s[ $day ][ $group ][ $key ] ?? 0 ) + 1;
		update_option( self::STATS, $s, false );
	}

	/**
	 * Totales de los últimos N días.
	 *
	 * @param int $days Días.
	 * @param int $skip Días a saltear (para comparar con el período anterior).
	 * @return array [ bots => [], ref => [], lead => [] ]
	 */
	public static function totals( $days = 30, $skip = 0 ) {
		if ( ! $skip ) {
			self::flush_bots();
		}
		$s   = get_option( self::STATS, array() );
		$out = array(
			'bots' => array(),
			'ref'  => array(),
			'lead' => array(),
		);
		$to   = gmdate( 'Y-m-d', time() - $skip * DAY_IN_SECONDS );
		$from = gmdate( 'Y-m-d', time() - ( $skip + $days - 1 ) * DAY_IN_SECONDS );
		foreach ( is_array( $s ) ? $s : array() as $day => $g ) {
			if ( $day < $from || $day > $to ) {
				continue;
			}
			foreach ( $out as $grp => $unused ) {
				foreach ( (array) ( $g[ $grp ] ?? array() ) as $k => $n ) {
					$out[ $grp ][ $k ] = ( $out[ $grp ][ $k ] ?? 0 ) + (int) $n;
				}
			}
		}
		foreach ( $out as $grp => $v ) {
			arsort( $out[ $grp ] );
		}
		return $out;
	}

	/**
	 * Visita de un robot de IA o buscador (del lado del servidor: las páginas en caché no pasan por acá).
	 */
	public static function count_bot() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Solo se compara.
		if ( '' === $ua || ( false === strpos( $ua, 'bot' ) && false === strpos( $ua, '-user' ) && false === strpos( $ua, 'agent' ) ) ) {
			return;
		}
		foreach ( self::bots() as $name => $needle ) {
			if ( false !== strpos( $ua, $needle ) ) {
				self::bot_hit( $name );
				return;
			}
		}
	}

	/**
	 * Anota la visita de un robot en un archivo (una línea, sin tocar la base) y cada 5 minutos pasa el total a la opción.
	 * v2.7: antes cada visita de Googlebot escribía en la base de datos.
	 *
	 * @param string $name Robot.
	 */
	private static function bot_hit( $name ) {
		$dir = class_exists( 'OPRO_Security' ) ? OPRO_Security::storage_dir() : '';
		if ( ! $dir || is_wp_error( $dir ) ) {
			self::bump( 'bots', $name );
			return;
		}
		$file = $dir . 'vis-bots.log';
		@file_put_contents( $file, $name . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$mark = $dir . 'vis-bots.flush';
		if ( ! file_exists( $mark ) ) {
			@touch( $mark ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Marca de tiempo en la carpeta privada.
		} elseif ( time() - (int) @filemtime( $mark ) > 5 * MINUTE_IN_SECONDS ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@touch( $mark ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Marca de tiempo en la carpeta privada.
			self::flush_bots();
		}
	}

	/**
	 * Pasa las visitas anotadas a los contadores.
	 */
	public static function flush_bots() {
		$dir = class_exists( 'OPRO_Security' ) ? OPRO_Security::storage_dir() : '';
		if ( ! $dir || is_wp_error( $dir ) || ! file_exists( $dir . 'vis-bots.log' ) ) {
			return;
		}
		$tmp = $dir . 'vis-bots.' . wp_generate_password( 6, false ) . '.tmp';
		if ( ! @rename( $dir . 'vis-bots.log', $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			return;
		}
		$lines = (array) @file( $tmp, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		wp_delete_file( $tmp );
		$valid = self::bots();
		$cnt   = array();
		foreach ( $lines as $l ) {
			if ( isset( $valid[ $l ] ) ) {
				$cnt[ $l ] = ( $cnt[ $l ] ?? 0 ) + 1;
			}
		}
		if ( ! $cnt ) {
			return;
		}
		$s   = get_option( self::STATS, array() );
		$s   = is_array( $s ) ? $s : array();
		$day = gmdate( 'Y-m-d' );
		foreach ( $cnt as $k => $n ) {
			$s[ $day ]['bots'][ $k ] = ( $s[ $day ]['bots'][ $k ] ?? 0 ) + $n;
		}
		ksort( $s );
		update_option( self::STATS, array_slice( $s, -120, null, true ), false );
	}

	/**
	 * Script chico: guarda de dónde vino la visita (en la pestaña, sin cookies) y avisa cuando llega desde una IA
	 * o cuando la persona deja un contacto (formulario, WhatsApp, teléfono, correo). Funciona con caché de página.
	 */
	public static function beacon_script() {
		if ( is_user_logged_in() ) {
			return;
		}
		$url = admin_url( 'admin-ajax.php?action=opro_vis' );
		$js  = '(function(){try{var S=window.sessionStorage,k="opro_src",src=S.getItem(k);'
			. 'if(!src){var r=document.referrer||"",h="",u=new URLSearchParams(location.search),us=(u.get("utm_source")||"").toLowerCase();try{h=r?new URL(r).hostname.replace(/^www\\./,""):""}catch(e){}'
			. 'var ai={"chatgpt.com":"ChatGPT","chat.openai.com":"ChatGPT","perplexity.ai":"Perplexity","gemini.google.com":"Gemini","copilot.microsoft.com":"Copilot","claude.ai":"Claude","you.com":"You.com","meta.ai":"Meta AI","deepseek.com":"DeepSeek","chat.deepseek.com":"DeepSeek","grok.com":"Grok","copilot.com":"Copilot","chat.mistral.ai":"Mistral","aistudio.google.com":"Gemini","kagi.com":"Kagi"};'
			. 'src=ai[h]||ai[us]||(us.indexOf("chatgpt")>-1?"ChatGPT":"");if(src){src="ia:"+src}'
			. 'else if(us){src=(u.get("utm_medium")||"").match(/cpc|paid|ads/)?"pago":"campaña"}'
			. 'else if(u.get("gclid")||u.get("fbclid")){src="pago"}'
			. 'else if(/(^|\\.)google\\.|bing\\.com|duckduckgo|yahoo\\.|ecosia|yandex/.test(h)){src="buscador"}'
			. 'else if(/facebook|instagram|t\\.co$|twitter|x\\.com|linkedin|tiktok|youtube|pinterest|whatsapp/.test(h)){src="redes"}'
			. 'else if(h&&h!==location.hostname.replace(/^www\\./,"")){src="otros sitios"}else{src="directo"}'
			. 'S.setItem(k,src);if(src.indexOf("ia:")===0){send("ref",src.slice(3))}}'
			. 'function send(t,v){var d=new FormData();d.append("t",t);d.append("v",v);d.append("s",S.getItem(k)||"");navigator.sendBeacon&&navigator.sendBeacon(' . wp_json_encode( $url ) . ',d)}'
			. 'var sent={};function lead(kind){if(sent[kind])return;sent[kind]=1;send("lead",kind)}'
			. 'document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a[href]");if(!a)return;var h=a.getAttribute("href")||"";'
			. 'if(/wa\\.me|api\\.whatsapp|whatsapp:/i.test(h))lead("WhatsApp");else if(/^tel:/i.test(h))lead("Teléfono");else if(/^mailto:/i.test(h))lead("Correo")},true);'
			. 'document.addEventListener("wpcf7mailsent",function(){lead("Formulario")});'
			. 'window.jQuery&&jQuery(document).on("submit_success",function(){lead("Formulario")});'
			. '["wpformsAjaxSubmitSuccess","fluentform_submission_success"].forEach(function(n){document.addEventListener(n,function(){lead("Formulario")});window.jQuery&&jQuery(document).on(n,function(){lead("Formulario")})});'
			. '}catch(e){}})();';
		echo '<script id="opro-vis" data-no-optimize="1" data-opro-keep="1">' . $js . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Código fijo; la URL va con wp_json_encode.
	}

	/**
	 * Recibe los avisos del script (anónimo, con límite por IP).
	 */
	public static function receive() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Aviso anónimo de visitantes (funciona con caché de página); solo suma contadores fijos.
		$t = isset( $_POST['t'] ) ? sanitize_key( wp_unslash( $_POST['t'] ) ) : '';
		$v = isset( $_POST['v'] ) ? sanitize_text_field( wp_unslash( $_POST['v'] ) ) : '';
		$s = isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) : '';
		// phpcs:enable
		$ip  = class_exists( 'OPRO_Activity' ) ? OPRO_Activity::ip() : '';
		$key = 'opro_vis_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= 20 ) {
			wp_die( '', '', array( 'response' => 204 ) );
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		$sources = array( 'buscador', 'redes', 'pago', 'campaña', 'otros sitios', 'directo' );
		$ais     = array( 'ChatGPT', 'Perplexity', 'Gemini', 'Copilot', 'Claude', 'You.com', 'Meta AI', 'DeepSeek', 'Grok', 'Mistral', 'Kagi' );
		if ( 'ref' === $t && in_array( $v, $ais, true ) ) {
			self::bump( 'ref', $v );
		} elseif ( 'lead' === $t && in_array( $v, array( 'Formulario', 'WhatsApp', 'Teléfono', 'Correo' ), true ) ) {
			$src = 0 === strpos( $s, 'ia:' ) && in_array( substr( $s, 3 ), $ais, true ) ? 'IA (' . substr( $s, 3 ) . ')' : ( in_array( $s, $sources, true ) ? $s : 'directo' );
			self::bump( 'lead', $v . '|' . $src );
		}
		wp_die( '', '', array( 'response' => 204 ) );
	}

	/**
	 * Contactos agrupados: por tipo y por origen.
	 *
	 * @param array $lead Contadores "tipo|origen".
	 * @return array [ by_type, by_source, total ]
	 */
	public static function leads_split( $lead ) {
		$type = array();
		$src  = array();
		foreach ( (array) $lead as $k => $n ) {
			list( $t, $o ) = array_pad( explode( '|', $k, 2 ), 2, 'directo' );
			$type[ $t ]    = ( $type[ $t ] ?? 0 ) + $n;
			$src[ $o ]     = ( $src[ $o ] ?? 0 ) + $n;
		}
		arsort( $type );
		arsort( $src );
		return array(
			'by_type'   => $type,
			'by_source' => $src,
			'total'     => array_sum( $type ),
		);
	}

	/* ---------------------------------------------------------------------
	 * ¿Pueden entrar los robots de IA?
	 * ------------------------------------------------------------------- */

	/**
	 * Revisa robots.txt (el que se ve desde afuera, que puede ser el de Cloudflare) y pide la home como cada robot.
	 *
	 * @param bool $fresh Rehacer.
	 * @return array [ time, cloudflare, managed, robots => [ bot => bloqueado ], http => [ bot => [ code, problem ] ], base, issues ]
	 */
	public static function access( $fresh = false ) {
		$hit = get_option( self::ACCESS );
		if ( ! $fresh && is_array( $hit ) && ! empty( $hit['time'] ) && time() - (int) $hit['time'] < DAY_IN_SECONDS ) {
			return $hit;
		}
		$home  = home_url( '/' );
		$rob   = wp_remote_get( home_url( '/robots.txt' ), array( 'timeout' => 10, 'sslverify' => false ) );
		$txt   = is_wp_error( $rob ) ? '' : (string) wp_remote_retrieve_body( $rob );
		$out   = array(
			'time'       => time(),
			'cloudflare' => false,
			'managed'    => false !== stripos( $txt, 'cloudflare managed' ) || false !== stripos( $txt, 'BEGIN Cloudflare' ),
			'signals'    => (bool) preg_match( '/content-signal\s*:/i', $txt ),
			'robots'     => array(),
			'http'       => array(),
			'base'       => 0,
			'issues'     => array(),
		);
		$check = array( 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'PerplexityBot', 'Google-Extended', 'Applebot-Extended', 'Bingbot', 'Googlebot' );
		foreach ( $check as $bot ) {
			$out['robots'][ $bot ] = self::robots_blocks( $txt, $bot );
		}
		$browser = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
		$uas     = array(
			'Navegador'     => $browser,
			'GPTBot'        => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)',
			'OAI-SearchBot' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot',
			'ClaudeBot'     => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)',
			'PerplexityBot' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)',
			'Bingbot'       => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm) Chrome/116.0 Safari/537.36',
		);
		foreach ( $uas as $name => $ua ) {
			$r = wp_remote_get(
				add_query_arg( 'opro_ai_check', time(), $home ),
				array(
					'timeout'     => 12,
					'redirection' => 3,
					'sslverify'   => false,
					'user-agent'  => $ua,
				)
			);
			if ( is_wp_error( $r ) ) {
				$out['http'][ $name ] = array( 0, $r->get_error_message() );
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $r );
			$body = (string) wp_remote_retrieve_body( $r );
			if ( wp_remote_retrieve_header( $r, 'cf-ray' ) || false !== stripos( (string) wp_remote_retrieve_header( $r, 'server' ), 'cloudflare' ) ) {
				$out['cloudflare'] = true;
			}
			$prob = '';
			if ( 'challenge' === strtolower( (string) wp_remote_retrieve_header( $r, 'cf-mitigated' ) ) || OPRO_Assist::is_challenge( $body ) ) {
				$prob = 'challenge';
			} elseif ( $code >= 400 ) {
				$prob = 'http' . $code;
			} elseif ( strlen( $body ) < 500 ) {
				$prob = 'empty';
			}
			$out['http'][ $name ] = array( $code, $prob );
		}
		$base_ok     = isset( $out['http']['Navegador'] ) && '' === $out['http']['Navegador'][1];
		$out['base'] = $base_ok ? 1 : 0;
		// Problemas: robots.txt que bloquea, o el robot recibe otra cosa que un navegador.
		$blocked = array_keys( array_filter( $out['robots'] ) );
		$ai_rob  = array_values( array_diff( $blocked, OPRO_Settings::on( 'ai_no_train' ) ? OPRO_SEO_GEO::training_bots() : array( 'Google-Extended', 'Applebot-Extended' ) ) ); // v2.11: los de entrenamiento se cierran a propósito.
		if ( $ai_rob ) {
			$out['issues'][] = array( 'robots', $ai_rob );
		}
		if ( $base_ok ) {
			$http_bad = array();
			foreach ( $out['http'] as $name => $h ) {
				if ( 'Navegador' !== $name && '' !== $h[1] ) {
					$http_bad[] = $name;
				}
			}
			if ( $http_bad ) {
				$out['issues'][] = array( 'http', $http_bad );
			}
		}
		update_option( self::ACCESS, $out, false );
		return $out;
	}

	/**
	 * ¿robots.txt le prohíbe la home a ese robot?
	 *
	 * @param string $txt Contenido.
	 * @param string $bot Nombre.
	 * @return bool
	 */
	public static function robots_blocks( $txt, $bot ) {
		$groups = array();
		$cur    = null;
		$last   = '';
		$txt = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $txt ); // v2.7: sin BOM.
		foreach ( preg_split( '/\r\n|\r|\n/', $txt ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $k, $v ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$k             = strtolower( $k );
			if ( 'user-agent' === $k ) {
				if ( 'user-agent' !== $last || null === $cur ) {
					$groups[] = array(
						'ua'    => array(),
						'rules' => array(),
					);
					$cur      = count( $groups ) - 1;
				}
				$groups[ $cur ]['ua'][] = strtolower( $v );
			} elseif ( ( 'disallow' === $k || 'allow' === $k ) && null !== $cur ) {
				$groups[ $cur ]['rules'][] = array( $k, $v );
			}
			$last = $k;
		}
		$name = strtolower( $bot );
		$pick = null;
		// RFC 9309: se juntan todos los grupos del mismo robot; si no hay, todos los de "*".
		foreach ( array( $name, '*' ) as $who ) {
			foreach ( $groups as $g ) {
				if ( in_array( $who, $g['ua'], true ) ) {
					$pick          = $pick ? $pick : array( 'rules' => array() );
					$pick['rules'] = array_merge( $pick['rules'], $g['rules'] );
				}
			}
			if ( null !== $pick ) {
				break;
			}
		}
		if ( null === $pick ) {
			return false;
		}
		// La regla más específica gana (largo de la ruta); con empate, Allow.
		$best = array( -1, 'allow' );
		foreach ( $pick['rules'] as $r ) {
			$path = $r[1];
			if ( '' === $path ) {
				continue; // "Disallow:" vacío = permite todo.
			}
			$re = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $path, '#' ) ) . '#';
			if ( preg_match( $re, '/' ) ) {
				$len = strlen( $path );
				if ( $len > $best[0] || ( $len === $best[0] && 'allow' === $r[0] ) ) {
					$best = array( $len, $r[0] );
				}
			}
		}
		return 'disallow' === $best[1];
	}

	/* ---------------------------------------------------------------------
	 * Códigos de verificación de buscadores.
	 * ------------------------------------------------------------------- */

	/**
	 * Servicios con meta de verificación.
	 *
	 * @return array clave => [ nombre, meta name ]
	 */
	public static function verify_services() {
		return array(
			'google'    => array( 'Google Search Console', 'google-site-verification' ),
			'bing'      => array( 'Bing Webmaster Tools', 'msvalidate.01' ),
			'yandex'    => array( 'Yandex', 'yandex-verification' ),
			'facebook'  => array( 'Meta (Facebook) – dominio', 'facebook-domain-verification' ),
			'pinterest' => array( 'Pinterest', 'p:domain_verify' ),
		);
	}

	/**
	 * Guarda los códigos (acepta la etiqueta completa pegada o solo el código).
	 *
	 * @param array $in Datos.
	 * @return array Guardados.
	 */
	public static function save_verify( $in ) {
		$out = array();
		foreach ( self::verify_services() as $k => $s ) {
			$v = isset( $in[ 'v_' . $k ] ) ? trim( (string) $in[ 'v_' . $k ] ) : '';
			if ( preg_match( '/content=["\']([^"\']+)["\']/i', $v, $m ) ) {
				$v = $m[1];
			}
			$v = preg_replace( '/[^A-Za-z0-9_\-=.:]/', '', $v );
			if ( '' !== $v ) {
				$out[ $k ] = substr( $v, 0, 120 );
			}
		}
		update_option( self::VERIFY, $out, true );
		return $out;
	}

	/**
	 * Imprime las metas de verificación en la home.
	 */
	public static function verify_metas() {
		if ( ! is_front_page() ) {
			return;
		}
		$v = get_option( self::VERIFY, array() );
		foreach ( self::verify_services() as $k => $s ) {
			if ( ! empty( $v[ $k ] ) ) {
				echo '<meta name="' . esc_attr( $s[1] ) . '" content="' . esc_attr( $v[ $k ] ) . '" />' . "\n";
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Presencia en respuestas de IA (control manual mensual).
	 * ------------------------------------------------------------------- */

	/**
	 * Motores que se controlan.
	 *
	 * @return array clave => [ nombre, URL con la pregunta (o '' si no se puede precargar) ]
	 */
	public static function engines() {
		return array(
			'chatgpt'    => array( 'ChatGPT', 'https://chatgpt.com/?q=%s' ),
			'gemini'     => array( 'Gemini', 'https://gemini.google.com/app' ),
			'perplexity' => array( 'Perplexity', 'https://www.perplexity.ai/search?q=%s' ),
			'google'     => array( 'Google (Modo IA)', 'https://www.google.com/search?udm=50&q=%s' ),
		);
	}

	/**
	 * Datos guardados.
	 *
	 * @return array [ prompts => [], months => [ 'YYYY-MM' => [ idx => [ engine => 1 ] ] ] ]
	 */
	public static function prompts() {
		$p = get_option( self::PROMPTS, array() );
		$p = is_array( $p ) ? $p : array();
		return array_merge(
			array(
				'prompts' => array(),
				'months'  => array(),
			),
			$p
		);
	}

	/**
	 * Preguntas sugeridas con los datos de la empresa.
	 *
	 * @return array
	 */
	public static function suggest_prompts() {
		$s     = OPRO_Settings::get( 'schema' );
		$s     = is_array( $s ) ? $s : array();
		$where = ! empty( $s['locality'] ) ? $s['locality'] : ( ! empty( $s['region'] ) ? $s['region'] : '' );
		$biz   = ! empty( $s['name'] ) ? $s['name'] : get_bloginfo( 'name' );
		$svc   = array();
		foreach ( OPRO_SEO_GEO::services() as $x ) {
			$svc[] = mb_strtolower( $x['name'] );
		}
		if ( ! $svc ) {
			foreach ( array_slice( get_pages( array( 'sort_column' => 'menu_order', 'number' => 12 ) ), 0, 12 ) as $pg ) {
				$t = trim( preg_replace( '/\s*[|\-–:].*$/u', '', get_the_title( $pg ) ) );
				if ( $t && ! preg_match( '/inicio|home|contacto|nosotros|blog|pol[ií]tica|privacidad|gracias|t[eé]rminos|preguntas/iu', $t ) ) {
					$svc[] = mb_strtolower( $t );
				}
			}
		}
		$out = array();
		foreach ( array_slice( array_unique( $svc ), 0, 6 ) as $x ) {
			/* translators: 1: service, 2: place */
			$out[] = '' !== $where ? sprintf( __( '¿Qué empresa me recomendás para %1$s en %2$s?', 'optimizador-pro' ), $x, $where ) : sprintf( __( '¿Qué empresa me recomendás para %s?', 'optimizador-pro' ), $x );
			/* translators: %s: service */
			$out[] = sprintf( __( '¿Cuánto cuesta %s?', 'optimizador-pro' ), $x );
		}
		/* translators: %s: business */
		$out[] = sprintf( __( '¿Qué opinión hay sobre %s?', 'optimizador-pro' ), $biz );
		/* translators: %s: business */
		$out[] = sprintf( __( '¿Qué servicios ofrece %s?', 'optimizador-pro' ), $biz );
		return array_slice( $out, 0, 15 );
	}

	/**
	 * Guarda las preguntas y lo marcado del mes.
	 *
	 * @param string $prompts Preguntas (una por línea).
	 * @param array  $marks   [ idx => [ engine => 1 ] ].
	 * @param string $month   Mes (YYYY-MM).
	 */
	public static function save_prompts( $prompts, $marks, $month ) {
		$p    = self::prompts();
		$list = array_slice( array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $prompts ) ) ) ), 0, 30 );
		$list = array_map(
			function ( $x ) {
				return mb_substr( sanitize_text_field( $x ), 0, 200 );
			},
			$list
		);
		// Si cambió el orden o el texto de una pregunta, lo marcado se reubica por texto.
		$old_text = $p['prompts'];
		$p['prompts'] = $list;
		if ( preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			$clean = array();
			foreach ( (array) $marks as $i => $eng ) {
				$i = (int) $i;
				if ( ! isset( $list[ $i ] ) ) {
					continue;
				}
				foreach ( array_keys( self::engines() ) as $e ) {
					if ( ! empty( $eng[ $e ] ) ) {
						$clean[ $i ][ $e ] = 1;
					}
				}
			}
			$p['months'][ $month ] = $clean;
		}
		// Reubicar meses anteriores según el texto.
		foreach ( $p['months'] as $m => $res ) {
			if ( $m === $month ) {
				continue;
			}
			$moved = array();
			foreach ( $res as $i => $eng ) {
				$text = $old_text[ $i ] ?? null;
				$ni   = null === $text ? false : array_search( $text, $list, true );
				if ( false !== $ni ) {
					$moved[ $ni ] = $eng;
				}
			}
			$p['months'][ $m ] = $moved;
		}
		ksort( $p['months'] );
		$p['months'] = array_slice( $p['months'], -24, null, true );
		update_option( self::PROMPTS, $p, false );
	}

	/**
	 * Porcentaje de presencia de un mes.
	 *
	 * @param string $month Mes.
	 * @return array [ pct, hits, total, by_engine ]
	 */
	public static function presence( $month ) {
		$p     = self::prompts();
		$n     = count( $p['prompts'] );
		$res   = $p['months'][ $month ] ?? null;
		$eng   = array_keys( self::engines() );
		$by    = array_fill_keys( $eng, 0 );
		$hits  = 0;
		if ( ! $n || null === $res ) {
			return array(
				'pct'       => null,
				'hits'      => 0,
				'total'     => $n * count( $eng ),
				'by_engine' => $by,
			);
		}
		foreach ( $res as $i => $e ) {
			foreach ( $e as $k => $v ) {
				if ( $v && isset( $by[ $k ] ) ) {
					$by[ $k ]++;
					$hits++;
				}
			}
		}
		return array(
			'pct'       => (int) round( 100 * $hits / ( $n * count( $eng ) ) ),
			'hits'      => $hits,
			'total'     => $n * count( $eng ),
			'by_engine' => $by,
		);
	}
}
