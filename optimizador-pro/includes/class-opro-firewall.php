<?php
/**
 * Firewall liviano: reglas contra inyección SQL, XSS, rutas y bots de ataque, y límite de pedidos por IP.
 *
 * Corre en plugins_loaded con prioridad -9999 (antes que los demás plugins hagan su trabajo).
 * Los usuarios con sesión que pueden editar contenido no se revisan (Elementor guarda HTML y scripts).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Firewall.
 */
class OPRO_Firewall {

	const OPTION = 'opro_fw';
	const BANS   = 'opro_fw_bans';
	const LOG    = 'opro_fw_log';

	/**
	 * Valores por defecto.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'mode'        => 'off',  // off|log|block.
			'rate'        => 0,      // Límite de pedidos por IP.
			'rate_limit'  => 180,    // Pedidos dinámicos por minuto.
			'limit_404'   => 30,     // Errores 404 por minuto.
			'ban_minutes' => 30,
			'bots_strict' => 0,      // También clientes automáticos genéricos (python-requests, Go, sin agente).
			'allow_ips'   => '',
			'skip_urls'   => '',
			'headers_php' => 0,      // Encabezados de seguridad por PHP (servidores sin .htaccess).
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
	 * Guarda la configuración (saneada).
	 *
	 * @param array $in Datos.
	 * @return array
	 */
	public static function save( $in ) {
		$c = self::config();
		if ( isset( $in['mode'] ) && in_array( $in['mode'], array( 'off', 'log', 'block' ), true ) ) {
			$c['mode'] = $in['mode'];
		}
		foreach ( array( 'rate', 'bots_strict', 'headers_php' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$c[ $k ] = $in[ $k ] ? 1 : 0;
			}
		}
		if ( isset( $in['rate_limit'] ) ) {
			$c['rate_limit'] = max( 30, min( 2000, absint( $in['rate_limit'] ) ) );
		}
		if ( isset( $in['limit_404'] ) ) {
			$c['limit_404'] = max( 10, min( 500, absint( $in['limit_404'] ) ) );
		}
		if ( isset( $in['ban_minutes'] ) ) {
			$c['ban_minutes'] = max( 5, min( 1440, absint( $in['ban_minutes'] ) ) );
		}
		if ( isset( $in['allow_ips'] ) ) {
			$ips = array();
			foreach ( preg_split( '/[\s,]+/', (string) $in['allow_ips'] ) as $ip ) {
				$ip = trim( $ip );
				if ( preg_match( '/^[0-9a-f:.\/]{3,49}$/i', $ip ) ) {
					$ips[] = $ip;
				}
			}
			$c['allow_ips'] = implode( "\n", array_slice( array_unique( $ips ), 0, 100 ) );
		}
		if ( isset( $in['skip_urls'] ) ) {
			$urls = array();
			foreach ( preg_split( '/\r\n|\r|\n/', (string) $in['skip_urls'] ) as $u ) {
				$u = trim( sanitize_text_field( $u ) );
				if ( strlen( $u ) >= 3 ) {
					$urls[] = $u;
				}
			}
			$c['skip_urls'] = implode( "\n", array_slice( array_unique( $urls ), 0, 50 ) );
		}
		update_option( self::OPTION, $c, true );
		if ( class_exists( 'OPRO_Cache' ) && OPRO_Cache::own_enabled() && class_exists( 'OPRO_PageCache' ) ) {
			OPRO_PageCache::write_config(); // v2.9.1: la caché repite los encabezados de seguridad.
		}
		return $c;
	}

	/**
	 * ¿Hace falta engancharse? (se consulta en cada pedido: solo opciones autocargadas).
	 *
	 * @return bool
	 */
	public static function needed() {
		$c = get_option( self::OPTION );
		if ( is_array( $c ) && ( ( ! empty( $c['mode'] ) && 'off' !== $c['mode'] ) || ! empty( $c['rate'] ) || ! empty( $c['headers_php'] ) ) ) {
			return true;
		}
		if ( get_option( 'opro_bl_on' ) ) {
			return true; // Listas negras públicas (v1.9).
		}
		$bans = get_option( self::BANS );
		return is_array( $bans ) && $bans;
	}

	/* =====================================================================
	 * Revisión de cada pedido
	 * ================================================================== */

	/**
	 * Punto de entrada (plugins_loaded, -9999).
	 */
	public static function run() {
		$c = self::config();
		if ( ! empty( $c['headers_php'] ) ) {
			add_action( 'send_headers', array( __CLASS__, 'send_headers' ) );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? (string) $_SERVER['SCRIPT_NAME'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( false !== strpos( $script, 'wp-cron.php' ) ) {
			return;
		}
		$ip = OPRO_Activity::ip();
		if ( self::allowed_ip( $ip, $c ) ) {
			return;
		}
		// v2.9.1: la prueba del panel lleva un token de un solo uso; antes cualquiera podía marcar sus ataques como "prueba".
		$test = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['opro_fw_test'], $_GET['opro_fw_tok'] ) ) {
			$want = (string) get_transient( 'opro_fw_test_tok' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$got  = hash( 'sha256', (string) wp_unslash( $_GET['opro_fw_tok'] ) );
			if ( '' !== $want && hash_equals( $want, $got ) ) {
				$test = true;
				delete_transient( 'opro_fw_test_tok' );
			}
		}
		// Los pedidos que el propio servidor se hace a sí mismo (revisiones del plugin, cron) no se limitan.
		if ( ! $test && self::is_loopback( $ip ) ) {
			return;
		}
		// Editores con sesión: no se revisan (guardan HTML, scripts y CSS a propósito).
		if ( ! $test && self::is_editor() ) {
			return;
		}
		// IP bloqueada.
		$ban = self::banned( $ip );
		if ( $ban ) {
			self::deny( 429 === $ban['code'] ? 429 : 403, $ip, $ban['reason'] );
		}
		// Redes de spam y delincuencia conocidas (Spamhaus DROP, StopForumSpam).
		if ( get_option( 'opro_bl_on' ) && class_exists( 'OPRO_Shield' ) && OPRO_Shield::listed( $ip ) ) {
			OPRO_Shield::count( 'bl' );
			self::deny( 403, $ip, 'blocklist' );
		}
		if ( self::uri_skipped( (string) $c['skip_urls'] ) ) {
			return;
		}
		// Límite de pedidos.
		if ( ! empty( $c['rate'] ) ) {
			$n = self::count( $ip, 'req' );
			if ( $n > (int) $c['rate_limit'] ) {
				self::ban( $ip, __( 'Demasiados pedidos por minuto', 'optimizador-pro' ), 429 );
				self::deny( 429, $ip, 'rate' );
			}
			add_action( 'template_redirect', array( __CLASS__, 'on_404' ), 1 );
		}
		// Reglas.
		if ( 'off' === $c['mode'] && ! $test ) {
			return;
		}
		$hit = self::inspect( $c );
		if ( ! $hit ) {
			return;
		}
		$block = 'block' === $c['mode'];
		if ( $test ) {
			// La prueba del botón "Probar el firewall": se anota como prueba, no como ataque, y no suma para bloquear la IP.
			$hit['rule']  = 'test';
			$hit['label'] = __( 'Prueba del firewall (la hiciste vos desde el panel)', 'optimizador-pro' );
			self::log( $ip, $hit, $block );
			if ( $block ) {
				self::deny( 403, $ip, 'test' );
			}
			return;
		}
		self::log( $ip, $hit, $block );
		if ( $block && 'seo_bot' === $hit['rule'] ) {
			self::deny( 403, $ip, $hit['rule'] ); // Sin bloqueo de IP: solo se le niega la página.
		}
		if ( $block ) {
			// Varios ataques seguidos de la misma IP: bloqueo temporal.
			if ( self::count( $ip, 'hit', 600 ) >= 5 ) {
				self::ban( $ip, __( 'Ataques repetidos', 'optimizador-pro' ) . ': ' . $hit['rule'], 403 );
			}
			self::deny( 403, $ip, $hit['rule'] );
		}
	}

	/**
	 * Cuenta los 404 (escaneos de rutas).
	 */
	public static function on_404() {
		if ( ! is_404() ) {
			return;
		}
		$c  = self::config();
		$ip = OPRO_Activity::ip();
		if ( self::count( $ip, '404' ) > (int) $c['limit_404'] ) {
			self::ban( $ip, __( 'Demasiadas páginas inexistentes (escaneo)', 'optimizador-pro' ), 429 );
			self::deny( 429, $ip, '404' );
		}
	}

	/**
	 * ¿Está en la lista de IPs permitidas? (acepta prefijos como 190.12. y rangos CIDR).
	 *
	 * @param string $ip IP.
	 * @param array  $c  Config.
	 * @return bool
	 */
	public static function allowed_ip( $ip, $c ) {
		foreach ( preg_split( '/\s+/', (string) $c['allow_ips'] ) as $rule ) {
			if ( '' === $rule ) {
				continue;
			}
			if ( $rule === $ip ) {
				return true;
			}
			if ( false !== strpos( $rule, '/' ) && self::in_cidr( $ip, $rule ) ) {
				return true;
			}
			if ( '.' === substr( $rule, -1 ) && 0 === strpos( $ip, $rule ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * IP dentro de un rango CIDR (IPv4 e IPv6).
	 *
	 * @param string $ip   IP.
	 * @param string $cidr Rango.
	 * @return bool
	 */
	public static function in_cidr( $ip, $cidr ) {
		list( $net, $bits ) = array_pad( explode( '/', $cidr, 2 ), 2, '' );
		$a = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$b = @inet_pton( $net ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $a || false === $b || strlen( $a ) !== strlen( $b ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $a, 0, $bytes ) !== substr( $b, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( ! $rest ) {
			return true;
		}
		$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
		return ( $a[ $bytes ] & $mask ) === ( $b[ $bytes ] & $mask );
	}

	/**
	 * ¿La dirección pedida está en "Direcciones que no se revisan"? (v2.9.1)
	 * Se compara el comienzo de la ruta, sin la query: antes alcanzaba con agregar "?x=/wc-api/" para saltear todo.
	 * Una línea con "?" (por ejemplo "/?wc-api=") se compara contra el comienzo de la dirección completa.
	 *
	 * @param string $list Una dirección por línea.
	 * @return bool
	 */
	public static function uri_skipped( $list ) {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' !== $home && 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
			$uri  = substr( $uri, strlen( $home ) );
		}
		$path = '/' . ltrim( $path, '/' );
		$uri  = '/' . ltrim( $uri, '/' );
		foreach ( preg_split( '/\r\n|\r|\n/', $list ) as $skip ) {
			$skip = trim( $skip );
			if ( '' === $skip ) {
				continue;
			}
			if ( false !== strpos( $skip, '?' ) ) {
				$skip = '/' . ltrim( (string) preg_replace( '#^https?://[^/]+#i', '', $skip ), '/' );
				if ( 0 === strpos( $uri, $skip ) ) {
					return true;
				}
				continue;
			}
			$abs  = '/' === $skip[0] || preg_match( '#^https?://#i', $skip );
			$skip = '/' . trim( (string) preg_replace( '#^https?://[^/]+#i', '', $skip ), '/' );
			if ( '/' === $skip ) {
				continue;
			}
			// Sin "/" adelante (por ejemplo "mercadopago"): vale como tramo entero de la ruta, en cualquier lugar.
			if ( ! $abs && ( false !== strpos( $path . '/', $skip . '/' ) ) ) {
				return true;
			}
			if ( $path === $skip || 0 === strpos( $path, $skip . '/' ) || ( false !== strpos( basename( $skip ), '.' ) && 0 === strpos( $path, $skip ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * ¿Es un pedido del propio servidor?
	 *
	 * @param string $ip IP.
	 * @return bool
	 */
	public static function is_self_ip( $ip ) {
		$server = isset( $_SERVER['SERVER_ADDR'] ) ? (string) $_SERVER['SERVER_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return in_array( $ip, array( '127.0.0.1', '::1' ), true ) || ( '' !== $server && $ip === $server );
	}

	/**
	 * ¿El pedido actual lo hace el propio servidor? (la IP y la conexión real).
	 *
	 * @param string $ip IP calculada del pedido actual.
	 * @return bool
	 */
		public static function is_loopback( $ip ) {
		$server = isset( $_SERVER['SERVER_ADDR'] ) ? (string) $_SERVER['SERVER_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$ra     = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$self   = array( '127.0.0.1', '::1' );
		if ( '' !== $server ) {
			$self[] = $server;
		}
		// v2.9.1: la conexión tiene que venir de verdad del propio servidor (REMOTE_ADDR), no solo la IP calculada.
		if ( ! in_array( $ip, $self, true ) || ! in_array( $ra, $self, true ) ) {
			return false;
		}
		// Un proxy local (nginx delante de Apache) también conecta desde 127.0.0.1, pero agrega estos encabezados:
		// ese pedido viene de afuera y se revisa.
		foreach ( array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP' ) as $h ) {
			if ( ! empty( $_SERVER[ $h ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * ¿Hay sesión de alguien que puede editar? (se valida la cookie de verdad, no solo que exista).
	 *
	 * @return bool
	 */
	public static function is_editor() {
		$has = false;
		foreach ( array_keys( $_COOKIE ) as $k ) {
			if ( 0 === strpos( $k, 'wordpress_logged_in_' ) ) {
				$has = true;
				break;
			}
		}
		if ( ! $has || ! function_exists( 'wp_validate_auth_cookie' ) ) {
			return false;
		}
		$uid = wp_validate_auth_cookie( '', 'logged_in' );
		return $uid && user_can( $uid, 'edit_posts' );
	}

	/**
	 * Reglas.
	 *
	 * @return array [ id => [ etiqueta, expresión ] ]
	 */
	public static function rules() {
		return array(
			'sqli'      => array(
				__( 'Inyección SQL', 'optimizador-pro' ),
				'/\bunion\b[\s(]+(?:all\s+|distinct\s+)?select\b|\bselect\b.{1,120}\bfrom\b.{0,40}\b(?:information_schema|mysql\.user|pg_catalog|wp_users)\b|\b(?:sleep|benchmark)\s*\(\s*\d|\bwaitfor\s+delay\s+\'|[\'"`]\s*(?:or|and|\|\||&&)\s+([\'"`]?)(\w+)\1\s*(?:=|like)\s*\1\2\b|[\'"`]\s*(?:or|and)\s+(?:true|false|not\s)\b.{0,12}(?:--|#|\/\*)|;\s*(?:drop|truncate|alter)\s+table\b|\bload_file\s*\(|\binto\s+(?:out|dump)file\b|\b(?:extractvalue|updatexml)\s*\(|\bconcat(?:_ws)?\s*\(.{0,60}0x[0-9a-f]{2,}|\binsert\s+into\s+\S+\s*\(.{0,200}\)\s*values\s*\(/is',
			),
			'xss'       => array(
				__( 'XSS (código JavaScript inyectado)', 'optimizador-pro' ),
				'/<\s*script\b|<\s*\/\s*script\s*>|javascript\s*:|vbscript\s*:|\bon(?:error|load|mouseover|mouseenter|focus|blur|click|animationstart|toggle|pointerover|begin)\s*=|<\s*(?:iframe|object|embed|svg|math|base|meta)\b[^>]*>|document\s*\.\s*(?:cookie|domain|write)|\balert\s*\(\s*(?:document|1|\'|")|\bsrcdoc\s*=|expression\s*\(/is',
			),
			'traversal' => array(
				__( 'Acceso a archivos del servidor', 'optimizador-pro' ),
				'#(?:\.\./){2,}|\.\.\\\\\.\.\\\\|/etc/(?:passwd|shadow|hosts)\b|(?:php|zip|phar|data|expect|glob|file)://|proc/self/environ|\x00|%00#i',
			),
			'rce'       => array(
				__( 'Ejecución de código', 'optimizador-pro' ),
				OPRO_Sig::x( '/<\?php|\b(?:~b6~|~gi~|~r1~|~se~|~pa~|~pr~|~po~|~as~|~cf~)\s*\(|\b(?:system|exec|~ev~)\s*\(\s*[\'"$]|\b(?:wget|curl)\s+-?\S*\s*https?:\/\/|\$\{jndi:|\{\{\s*7\s*\*\s*7\s*\}\}|(?:;|\||`|\$\()\s*(?:cat\s+\/|ls\s+-|uname\s+-a|whoami\b|id\s*(?:;|`|\)|$))/i' ),
			),
		);
	}

	/**
	 * Rutas que solo piden los escáneres.
	 *
	 * @return string
	 */
	public static function bad_paths() {
		return OPRO_Sig::x( '#/\.(?:env|git|svn|hg|DS_Store|aws|ssh)(?:/|$)|wp-config\.(?:php\.|bak|old|orig|save|txt|swp|zip)|/(?:phpmyadmin|pma|adminer|myadmin)(?:/|\.php|$)|/vendor/phpunit/|~es~\.php|/cgi-bin/|/(?:shell|~c0~|~r0~|~w0~|~a0~|~b3~)\.php|/\.well-known/[^/]+\.php|/wp-content/(?:uploads|plugins|themes)/[^?]*\.(?:sh|exe|pl|py|cgi)(?:\?|$)#i' );
	}

	/**
	 * Agentes de herramientas de ataque.
	 *
	 * @param bool $strict También clientes genéricos.
	 * @return string
	 */
	public static function good_agents() {
		// Buscadores y vistas previas de redes y mensajería: nunca se tratan como bots abusivos
		// (las reglas contra ataques les siguen aplicando igual).
		return '/googlebot|google-inspectiontool|adsbot-google|googleother|storebot-google|bingbot|bingpreview|applebot|duckduckbot|yandex(bot|images)|linkedinbot|facebookexternalhit|facebot|meta-externalagent|twitterbot|whatsapp|telegrambot|slackbot|slack-imgproxy|discordbot|pinterest(bot)?|skypeuripreview|redditbot|embedly|vkshare|iframely|uptimerobot|statuscake|pingdom|site24x7|betteruptime|wordpress\/[0-9.]+;|jetpack|lighthouse|chrome-lighthouse|pagespeed/i';
	}

	/**
	 * Rastreadores de SEO y buscadores secundarios que se frenan para ahorrar recursos.
	 *
	 * @return string
	 */
	public static function seo_agents() {
		return '/mj12bot|dotbot|blexbot|petalbot|megaindex|serpstatbot|barkrowler|bytespider/i';
	}

	/**
	 * Agentes de herramientas de ataque.
	 *
	 * @param bool $strict También clientes genéricos.
	 * @return string
	 */
	public static function bad_agents( $strict ) {
		$re = 'sqlmap|nikto|nmap|masscan|zgrab|wpscan|acunetix|nessus|openvas|dirbuster|gobuster|feroxbuster|nuclei|fimap|havij|w3af|jorgee|morfeus|zmeu|netsparker|appscan|hydra|libwww-perl|x00_';
		if ( $strict ) {
			$re .= '|python-requests|python-urllib|go-http-client|java\/|okhttp|scrapy|httpclient|^curl\/|^wget\/|^$';
		}
		return '/' . $re . '/i';
	}

	/**
	 * Revisa el pedido actual.
	 *
	 * @param array $c Config.
	 * @return array|null [ rule, label, where, sample ]
	 */
	public static function inspect( $c ) {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( preg_match( self::bad_paths(), rawurldecode( $path ), $m ) ) {
			return self::hit( 'path', __( 'Ruta que solo buscan los escáneres', 'optimizador-pro' ), 'URL', $m[0] );
		}
		if ( ! preg_match( self::good_agents(), $ua ) ) {
			if ( preg_match( self::seo_agents(), $ua ) ) {
				return self::hit( 'seo_bot', __( 'Rastreador de SEO o buscador secundario (se frena para ahorrar recursos, no es un ataque)', 'optimizador-pro' ), 'User-Agent', $ua );
			}
			if ( preg_match( self::bad_agents( ! empty( $c['bots_strict'] ) ), trim( $ua ), $m ) ) {
				return self::hit( 'bot', __( 'Herramienta de ataque o programa automático', 'optimizador-pro' ), 'User-Agent', $ua );
			}
		}
		$values = array( 'URL' => array( $uri ) );
		// phpcs:disable WordPress.Security.NonceVerification
		$values['GET']  = self::flatten( $_GET );
		$values['POST'] = self::flatten( $_POST, true );
		// phpcs:enable WordPress.Security.NonceVerification
		$ctype = isset( $_SERVER['CONTENT_TYPE'] ) ? strtolower( (string) $_SERVER['CONTENT_TYPE'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( false !== strpos( $ctype, 'json' ) ) {
			$raw = file_get_contents( 'php://input', false, null, 0, 102400 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$js  = json_decode( (string) $raw, true );
			if ( is_array( $js ) ) {
				$values['JSON'] = self::flatten( $js, true );
			}
		}
		$rules = self::rules();
		$hit   = self::inspect_quiet( $rules );
		if ( $hit ) {
			return $hit;
		}
		foreach ( $values as $where => $list ) {
			foreach ( $list as $v ) {
				foreach ( self::variants( $v ) as $s ) {
					foreach ( $rules as $id => $r ) {
						if ( preg_match( $r[1], $s, $m ) ) {
							return self::hit( $id, $r[0], $where, $m[0] );
						}
					}
				}
			}
		}
		return null;
	}

	/**
	 * Cookies y encabezados (v2.13). Solo las reglas que no aparecen en datos legítimos: las cookies de otros plugins
	 * guardan HTML y JSON, y una regla amplia dejaría afuera a un visitante hasta que las borre.
	 *
	 * @param array $rules Reglas.
	 * @return array|null
	 */
	private static function inspect_quiet( $rules ) {
		unset( $rules['xss'] );
		$rules['object'] = array( __( 'Objeto PHP inyectado', 'optimizador-pro' ), '/(?:^|[;{}])[OC]:\+?\d+:"[A-Za-z_\\\\][\w\\\\]*":\d+:\{/' );
		$v               = array( 'Cookie' => array() );
		foreach ( $_COOKIE as $k => $c ) {
			// Sesión de WordPress y medición: firmadas o de terceros, no las lee ningún plugin como datos.
			if ( ! preg_match( '/^(wordpress_|wp-settings|_ga|_gcl|_gid|_fb|_hj|_cl|sbjs_|PHPSESSID)/i', (string) $k ) ) {
				$v['Cookie'] = array_merge( $v['Cookie'], array( (string) $k ), self::flatten( array( $c ) ) );
			}
		}
		foreach ( array( 'HTTP_USER_AGENT' => 'User-Agent', 'HTTP_REFERER' => 'Referer', 'HTTP_X_FORWARDED_FOR' => 'X-Forwarded-For', 'HTTP_X_FORWARDED_HOST' => 'X-Forwarded-Host', 'HTTP_CLIENT_IP' => 'Client-IP', 'HTTP_X_REAL_IP' => 'X-Real-IP', 'HTTP_ACCEPT_LANGUAGE' => 'Accept-Language', 'HTTP_X_API_VERSION' => 'X-Api-Version' ) as $h => $name ) {
			if ( ! empty( $_SERVER[ $h ] ) && is_string( $_SERVER[ $h ] ) ) {
				$v[ $name ] = array( wp_unslash( $_SERVER[ $h ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			}
		}
		foreach ( $v as $where => $list ) {
			foreach ( array_slice( $list, 0, 120 ) as $val ) {
				foreach ( self::variants( substr( $val, 0, 4096 ) ) as $s ) {
					foreach ( $rules as $id => $r ) {
						if ( preg_match( $r[1], $s, $m ) ) {
							return self::hit( $id, $r[0], $where, $m[0] );
						}
					}
				}
			}
		}
		return null;
	}

	/**
	 * Formas del valor a revisar: tal cual, decodificado y sin comentarios SQL.
	 *
	 * @param string $v Valor.
	 * @return string[]
	 */
	public static function variants( $v ) {
		$v   = substr( (string) $v, 0, 20000 );
		$out = array( $v );
		$d   = rawurldecode( $v );
		if ( $d !== $v ) {
			$out[] = $d;
			$d2    = rawurldecode( $d );
			if ( $d2 !== $d ) {
				$out[] = $d2;
			}
		}
		$last = end( $out );
		$nc   = preg_replace( '#/\*.*?\*/#s', ' ', $last );
		if ( $nc !== $last ) {
			$out[] = $nc;
		}
		$ent = html_entity_decode( $last, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( $ent !== $last ) {
			$out[] = $ent;
		}
		return $out;
	}

	/**
	 * Valores (y claves) de un arreglo anidado; sin contraseñas.
	 *
	 * @param array $arr      Datos.
	 * @param bool  $skip_pwd Saltear contraseñas.
	 * @return string[]
	 */
	public static function flatten( $arr, $skip_pwd = false ) {
		$out   = array();
		$stack = array( $arr );
		$n     = 0;
		while ( $stack && $n < 500 ) {
			$cur = array_pop( $stack );
			foreach ( (array) $cur as $k => $v ) {
				$n++;
				if ( $skip_pwd && preg_match( '/pass|pwd|token|nonce|_wpnonce|g-recaptcha|cf-turnstile/i', (string) $k ) ) {
					continue;
				}
				if ( is_string( $k ) ) {
					$out[] = $k;
				}
				if ( is_array( $v ) ) {
					$stack[] = $v;
				} elseif ( is_scalar( $v ) ) {
					$out[] = (string) $v;
				}
			}
		}
		return $out;
	}

	/**
	 * Resultado de una regla.
	 *
	 * @param string $rule   Regla.
	 * @param string $label  Texto.
	 * @param string $where  Dónde.
	 * @param string $sample Muestra.
	 * @return array
	 */
	private static function hit( $rule, $label, $where, $sample ) {
		return array(
			'rule'   => $rule,
			'label'  => $label,
			'where'  => $where,
			'sample' => substr( preg_replace( '/[^\P{C}\t]/u', '', (string) $sample ), 0, 160 ),
		);
	}

	/* =====================================================================
	 * Contadores, bloqueos y registro
	 * ================================================================== */

	/**
	 * Carpeta de contadores.
	 *
	 * @return string|false
	 */
	private static function counter_dir() {
		$dir = OPRO_Security::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return false;
		}
		$dir .= 'fw/';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			@file_put_contents( $dir . 'index.php', "<?php\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}

	/**
	 * Suma un pedido al contador de la IP y devuelve el total de la ventana.
	 *
	 * @param string $ip     IP.
	 * @param string $kind   req|404|hit.
	 * @param int    $window Segundos.
	 * @return int
	 */
	public static function count( $ip, $kind, $window = 60 ) {
		$ip   = OPRO_Activity::net( $ip );
		$key  = 'opro_fw_' . $kind . '_' . md5( $ip );
		$now  = time();
		$slot = (int) floor( $now / $window );
		// Ventana deslizante: lo de esta ventana más la parte proporcional de la anterior.
		$frac = 1 - ( $now % $window ) / $window;
		if ( function_exists( 'apcu_inc' ) && function_exists( 'apcu_enabled' ) && apcu_enabled() ) {
			$n = apcu_inc( $key . '_' . $slot, 1, $ok, $window * 2 + 5 );
			if ( $ok ) {
				$prev = (int) apcu_fetch( $key . '_' . ( $slot - 1 ) );
				return (int) ceil( $n + $prev * $frac );
			}
		}
		$dir = self::counter_dir();
		if ( ! $dir ) {
			return 0;
		}
		// v2.18.1: 64 archivos fijos por tipo, compartidos entre las IP. Antes era un archivo por visitante y llenaba los inodos.
		$id = md5( $ip . wp_salt( 'nonce' ) );
		$fh = @fopen( $dir . 'c-' . $kind . '-' . ( hexdec( substr( $id, 0, 2 ) ) % 64 ) . '.dat', 'c+b' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return 0;
		}
		flock( $fh, LOCK_EX );
		$n    = 1;
		$prev = 0;
		$out  = '';
		foreach ( explode( "\n", (string) stream_get_contents( $fh ) ) as $line ) {
			$p = explode( '|', $line );
			if ( 4 !== count( $p ) || (int) $p[1] < $slot - 1 ) {
				continue; // Vencido: no se vuelve a escribir.
			}
			if ( $p[0] !== $id ) {
				$out .= $line . "\n";
			} elseif ( (int) $p[1] === $slot ) {
				$n    = (int) $p[2] + 1;
				$prev = (int) $p[3];
			} else {
				$prev = (int) $p[2];
			}
		}
		ftruncate( $fh, 0 );
		rewind( $fh );
		@fwrite( $fh, $out . $id . '|' . $slot . '|' . $n . '|' . $prev . "\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		flock( $fh, LOCK_UN );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return (int) ceil( $n + $prev * $frac );
	}

	/**
	 * Contadores de antes de la 2.18.1 (uno por visitante) que quedan en el servidor.
	 *
	 * @return string[]
	 */
	public static function stale() {
		$dir = self::counter_dir();
		$out = array();
		foreach ( $dir ? (array) @scandir( $dir ) : array() as $f ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( preg_match( '/^[a-z0-9]+-[a-f0-9]{32}\.txt$/', (string) $f ) ) {
				$out[] = $dir . $f;
			}
		}
		return $out;
	}

	/**
	 * Los borra, por tandas.
	 *
	 * @param int $secs Segundos como mucho.
	 * @return array [ ¿quedan?, bytes, archivos ]
	 */
	public static function sweep( $secs = 15 ) {
		$end = microtime( true ) + $secs;
		$out = array( false, 0, 0 );
		foreach ( self::stale() as $f ) {
			if ( microtime( true ) > $end ) {
				$out[0] = true;
				break;
			}
			$s = (int) @filesize( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( @unlink( $f ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
				$out[1] += $s;
				$out[2]++;
			}
		}
		return $out;
	}

	/**
	 * Lo mismo después de actualizar el plugin, encadenado hasta terminar.
	 */
	public static function sweep_cron() {
		$r = self::sweep( 20 );
		if ( $r[0] && $r[2] ) {
			wp_schedule_single_event( time() + 60, 'opro_fw_sweep' );
		}
	}

	/**
	 * Limpieza diaria.
	 */
	public static function gc() {
		self::sweep( 20 );
		$bans = self::bans();
		foreach ( $bans as $ip => $b ) {
			if ( $b['until'] < time() - DAY_IN_SECONDS ) {
				unset( $bans[ $ip ] );
			}
		}
		self::save_bans( $bans );
	}

	/**
	 * Lista de bloqueos.
	 *
	 * @return array ip => [ until, reason, code, times, since ]
	 */
	public static function bans() {
		$b = get_option( self::BANS, array() );
		return is_array( $b ) ? $b : array();
	}

	/**
	 * ¿La IP está bloqueada ahora?
	 *
	 * @param string $ip IP.
	 * @return array|null
	 */
	public static function banned( $ip ) {
		$bans = self::bans();
		$ip   = isset( $bans[ $ip ] ) ? $ip : OPRO_Activity::net( $ip ); // Bloqueos anteriores a la 2.13: por IP exacta.
		return ( isset( $bans[ $ip ] ) && $bans[ $ip ]['until'] > time() ) ? $bans[ $ip ] : null;
	}

	/**
	 * Bloquea una IP por un tiempo (más largo si reincide en 24 h).
	 *
	 * @param string $ip     IP.
	 * @param string $reason Motivo.
	 * @param int    $code   403|429.
	 */
	public static function ban( $ip, $reason, $code = 403 ) {
		if ( self::is_self_ip( $ip ) || '0.0.0.0' === $ip ) {
			return; // v2.9.1: nunca bloquear al propio servidor.
		}
		$c     = self::config();
		$bans  = self::bans();
		$ip    = OPRO_Activity::net( $ip );
		$prev  = isset( $bans[ $ip ] ) ? $bans[ $ip ] : null;
		$times = ( $prev && $prev['until'] > time() - DAY_IN_SECONDS ) ? (int) $prev['times'] + 1 : 1;
		$mins  = $times >= 3 ? 1440 : ( $times >= 2 ? 240 : (int) $c['ban_minutes'] );
		$bans[ $ip ] = array(
			'until'  => time() + $mins * MINUTE_IN_SECONDS,
			'reason' => $reason,
			'code'   => $code,
			'times'  => $times,
			'since'  => time(),
		);
		if ( count( $bans ) > 500 ) {
			uasort(
				$bans,
				function ( $a, $b ) {
					return $b['since'] - $a['since'];
				}
			);
			$bans = array_slice( $bans, 0, 500, true );
		}
		self::save_bans( $bans );
		self::log(
			$ip,
			array(
				'rule'   => 'ban',
				/* translators: %d: minutes */
				'label'  => sprintf( __( 'IP bloqueada %d minutos', 'optimizador-pro' ), $mins ),
				'where'  => '',
				'sample' => $reason,
			),
			true
		);
	}

	/**
	 * Guarda los bloqueos y su copia para la caché de páginas (v2.9.1).
	 * La caché responde antes que WordPress: con este archivo no le entrega páginas a una IP bloqueada
	 * (la deja pasar a WordPress, donde el firewall la frena).
	 *
	 * @param array $bans Bloqueos.
	 */
	public static function save_bans( $bans ) {
		update_option( self::BANS, $bans, true );
		self::write_bans_file( $bans );
	}

	/**
	 * Escribe wp-content/cache/opro/bans.php con las IP bloqueadas ahora.
	 *
	 * @param array|null $bans Bloqueos (null: los guardados).
	 */
	public static function write_bans_file( $bans = null ) {
		$dir = trailingslashit( WP_CONTENT_DIR ) . 'cache/opro/';
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$bans = null === $bans ? self::bans() : $bans;
		$out  = array();
		foreach ( (array) $bans as $ip => $b ) {
			if ( is_array( $b ) && (int) $b['until'] > time() && filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				$out[ (string) $ip ] = (int) $b['until'];
			}
		}
		$php = "<?php\n// Optimizador Pro: IP bloqueadas (las usa la caché de páginas).\nif ( ! defined( 'ABSPATH' ) ) { exit; }\nreturn " . var_export( $out, true ) . ";\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		@file_put_contents( $dir . 'bans.php', $php, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Quita un bloqueo.
	 *
	 * @param string $ip IP.
	 */
	public static function unban( $ip ) {
		$bans = self::bans();
		unset( $bans[ $ip ], $bans[ OPRO_Activity::net( $ip ) ] );
		self::save_bans( $bans );
	}

	/**
	 * Anota un evento (agrupa la misma IP y regla durante 10 minutos).
	 *
	 * @param string $ip      IP.
	 * @param array  $hit     Resultado.
	 * @param bool   $blocked Se bloqueó.
	 */
	public static function log( $ip, $hit, $blocked ) {
		// v2.10: como mucho 30 escrituras del registro por minuto (el bloqueo sigue funcionando igual).
		if ( 'test' !== $hit['rule'] && ! OPRO_Activity::allow_write( 'fw', 30 ) ) {
			return;
		}
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), 0, 200 ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$k   = md5( $ip . '|' . $hit['rule'] );
		if ( isset( $log[ $k ] ) && time() - $log[ $k ]['last'] < 600 ) {
			$log[ $k ]['count']++;
			$log[ $k ]['last'] = time();
		} else {
			unset( $log[ $k ] );
			$ua        = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 120 ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$log[ $k ] = array(
				'ip'      => $ip,
				'rule'    => $hit['rule'],
				'label'   => $hit['label'],
				'where'   => $hit['where'],
				'sample'  => (string) $hit['sample'],
				'uri'     => $uri,
				'ua'      => $ua,
				'blocked' => $blocked ? 1 : 0,
				'count'   => 1,
				'first'   => time(),
				'last'    => time(),
			);
		}
		if ( count( $log ) > 300 ) {
			$log = array_slice( $log, -300, null, true );
		}
		update_option( self::LOG, $log, false );
	}

	/**
	 * Registro, lo más reciente primero.
	 *
	 * @return array
	 */
	public static function entries() {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		uasort(
			$log,
			function ( $a, $b ) {
				return $b['last'] - $a['last'];
			}
		);
		return $log;
	}

	/**
	 * Resumen de los últimos 7 días.
	 *
	 * @return array [ total, blocked, by_rule ]
	 */
	public static function summary() {
		$out = array(
			'total'   => 0,
			'blocked' => 0,
			'by_rule' => array(),
		);
		foreach ( self::entries() as $e ) {
			if ( $e['last'] < time() - WEEK_IN_SECONDS || 'ban' === $e['rule'] ) {
				continue;
			}
			$out['total'] += $e['count'];
			if ( $e['blocked'] ) {
				$out['blocked'] += $e['count'];
			}
			$out['by_rule'][ $e['label'] ] = ( isset( $out['by_rule'][ $e['label'] ] ) ? $out['by_rule'][ $e['label'] ] : 0 ) + $e['count'];
		}
		arsort( $out['by_rule'] );
		return $out;
	}

	/**
	 * Corta el pedido.
	 *
	 * @param int    $code   403|429.
	 * @param string $ip     IP.
	 * @param string $reason Motivo (interno).
	 */
	public static function deny( $code, $ip, $reason ) {
		if ( ! headers_sent() ) {
			status_header( $code );
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'X-OPRO-Firewall: ' . sanitize_key( $reason ) );
			if ( 429 === $code ) {
				header( 'Retry-After: 600' );
			}
		}
		$title = 429 === $code ? 'Demasiados pedidos' : 'Acceso bloqueado';
		echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( $title ) . '</title><body style="font-family:system-ui,sans-serif;max-width:560px;margin:15vh auto;padding:0 20px;color:#1d2327"><h1 style="font-size:24px">' . esc_html( $title ) . '</h1><p>El sistema de seguridad del sitio frenó este pedido. Si fue un error, esperá unos minutos y volvé a intentar, o escribinos contando qué estabas haciendo.</p><p style="color:#646970;font-size:13px">IP: ' . esc_html( $ip ) . ' · ' . esc_html( gmdate( 'Y-m-d H:i' ) ) . ' UTC</p></body></html>';
		exit;
	}

	/* =====================================================================
	 * Encabezados de seguridad
	 * ================================================================== */

	/**
	 * Encabezados recomendados.
	 *
	 * @return array nombre => valor
	 */
	public static function header_list() {
		$https = 0 === strpos( home_url(), 'https://' );
		$h     = array(
			'X-Content-Type-Options'  => 'nosniff',
			'X-Frame-Options'         => 'SAMEORIGIN',
			'Referrer-Policy'         => 'strict-origin-when-cross-origin',
			'Permissions-Policy'      => 'camera=(), microphone=(), payment=(), usb=(), magnetometer=(), gyroscope=()',
			'Content-Security-Policy' => "frame-ancestors 'self'" . ( $https ? '; upgrade-insecure-requests' : '' ),
		);
		if ( $https ) {
			$h['Strict-Transport-Security'] = 'max-age=' . self::hsts_age();
		}
		return $h;
	}

	/**
	 * Duración de HSTS según hace cuánto está activo (v2.13). El navegador recuerda "solo https" ese tiempo: si el
	 * certificado falla el primer día, con un año el sitio quedaría inaccesible para quien ya entró.
	 *
	 * @return int Segundos.
	 */
	public static function hsts_age() {
		$s = (int) get_option( 'opro_hsts_since', 0 );
		$d = $s ? time() - $s : 0;
		if ( $d < DAY_IN_SECONDS ) {
			return 300;
		}
		return $d < WEEK_IN_SECONDS ? DAY_IN_SECONDS : ( $d < 30 * DAY_IN_SECONDS ? WEEK_IN_SECONDS : YEAR_IN_SECONDS );
	}

	/**
	 * Tarea diaria: alarga HSTS y lo reescribe donde esté puesto.
	 */
	public static function hsts_daily() {
		if ( 0 !== strpos( home_url(), 'https://' ) ) {
			return;
		}
		$hs  = OPRO_Hardening::status();
		$ht  = 'plugin' === ( $hs['headers']['status'] ?? '' );
		$php = ! empty( self::config()['headers_php'] );
		if ( ! $ht && ! $php ) {
			delete_option( 'opro_hsts_since' );
			return;
		}
		if ( ! get_option( 'opro_hsts_since' ) ) {
			update_option( 'opro_hsts_since', time(), true );
		}
		$age = self::hsts_age();
		if ( (int) get_option( 'opro_hsts_age' ) === $age ) {
			return;
		}
		update_option( 'opro_hsts_age', $age, false );
		if ( $ht ) {
			OPRO_Hardening::rewrite( 'headers' );
		}
		if ( $php && OPRO_Cache::own_enabled() ) {
			OPRO_PageCache::write_config();
		}
	}

	/**
	 * Envía los encabezados por PHP (servidores que no leen .htaccess).
	 */
	public static function send_headers() {
		if ( headers_sent() ) {
			return;
		}
		foreach ( self::header_list() as $k => $v ) {
			header( $k . ': ' . $v );
		}
	}

	/**
	 * Encabezados que la home envía hoy.
	 *
	 * @return array|WP_Error nombre => valor|null
	 */
	public static function check_headers() {
		$r = wp_remote_get(
			add_query_arg( 'opro_check', time(), home_url( '/' ) ),
			array(
				'timeout'     => 12,
				'redirection' => 2,
				'sslverify'   => false,
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$out = array();
		foreach ( array_keys( self::header_list() ) as $k ) {
			$v         = wp_remote_retrieve_header( $r, strtolower( $k ) );
			$out[ $k ] = '' === $v || array() === $v ? null : ( is_array( $v ) ? implode( ', ', $v ) : $v );
		}
		return $out;
	}

	/**
	 * Prueba real: un pedido con un ataque de ejemplo tiene que volver con 403.
	 *
	 * @return array [ code, ok ]
	 */
	public static function self_test() {
		$tok = wp_generate_password( 32, false, false );
		set_transient( 'opro_fw_test_tok', hash( 'sha256', $tok ), MINUTE_IN_SECONDS );
		$r = wp_remote_get(
			add_query_arg(
				array(
					'opro_fw_test' => rawurlencode( '<script>alert(1)</script>' ),
					'opro_fw_tok'  => $tok,
				),
				home_url( '/' )
			),
			array(
				'timeout'   => 12,
				'sslverify' => false,
				'cookies'   => array(),
			)
		);
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		return array(
			'code'   => $code,
			'ok'     => 403 === $code,
			'header' => is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_header( $r, 'x-opro-firewall' ),
		);
	}
}
