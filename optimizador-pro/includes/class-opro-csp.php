<?php
/**
 * Política de contenido (CSP) en modo reporte: muestra de qué dominios carga cosas el sitio, sin bloquear nada.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manda el encabezado Content-Security-Policy-Report-Only y anota lo que quedaría afuera.
 * Un dominio desconocido en la lista de scripts es la señal típica de un sitio infectado o de un robo de tarjetas.
 */
class OPRO_CSP {

	const OPTION = 'opro_csp';
	const LOG    = 'opro_csp_log';
	const HEADER = 'Content-Security-Policy-Report-Only';

	/**
	 * Configuración.
	 *
	 * @return array [ on, since, allow => [ directiva => [ dominios ] ] ]
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'on'    => 0,
				'since' => 0,
				'allow' => array(),
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * Hooks del sitio público.
	 */
	public static function init() {
		add_action( 'send_headers', array( __CLASS__, 'send' ) );
		add_action( 'wp_head', array( __CLASS__, 'script' ), 0 );
	}

	/**
	 * Directivas que se vigilan, con su nombre para el panel.
	 *
	 * @return array
	 */
	public static function directives() {
		return array(
			'script-src'  => __( 'Código (scripts)', 'optimizador-pro' ),
			'frame-src'   => __( 'Ventanas incrustadas', 'optimizador-pro' ),
			'connect-src' => __( 'Envío de datos', 'optimizador-pro' ),
			'form-action' => __( 'Destino de formularios', 'optimizador-pro' ),
			'style-src'   => __( 'Estilos', 'optimizador-pro' ),
			'font-src'    => __( 'Tipografías', 'optimizador-pro' ),
		);
	}

	/**
	 * Dominios de servicios muy comunes que no se reportan.
	 *
	 * @return array
	 */
	private static function known() {
		return array(
			'script-src'  => array( 'https://www.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.googleapis.com', 'https://*.gstatic.com', 'https://www.google.com', 'https://connect.facebook.net', 'https://challenges.cloudflare.com' ),
			'frame-src'   => array( 'https://www.googletagmanager.com', 'https://www.google.com', 'https://maps.google.com', 'https://www.youtube.com', 'https://www.youtube-nocookie.com', 'https://player.vimeo.com', 'https://challenges.cloudflare.com' ),
			'connect-src' => array( 'https://*.google-analytics.com', 'https://*.analytics.google.com', 'https://*.googletagmanager.com', 'https://*.googleapis.com', 'https://www.google.com', 'https://*.doubleclick.net', 'https://www.facebook.com', 'https://connect.facebook.net' ),
			'form-action' => array( 'https://www.facebook.com' ),
			'style-src'   => array( 'https://fonts.googleapis.com' ),
			'font-src'    => array( 'https://fonts.gstatic.com' ),
		);
	}

	/**
	 * La política completa.
	 *
	 * @return string
	 */
	public static function policy() {
		$c     = self::config();
		$known = self::known();
		$extra = array(
			'script-src'  => "'self' 'unsafe-inline' 'unsafe-eval' blob:",
			'frame-src'   => "'self' blob: data:",
			'connect-src' => "'self' blob: data:",
			'form-action' => "'self'",
			'style-src'   => "'self' 'unsafe-inline'",
			'font-src'    => "'self' data:",
		);
		$out   = array();
		foreach ( $extra as $d => $base ) {
			$hosts = array_unique( array_merge( $known[ $d ], (array) ( $c['allow'][ $d ] ?? array() ) ) );
			$out[] = $d . ' ' . $base . ' ' . implode( ' ', $hosts );
		}
		return implode( '; ', $out );
	}

	/**
	 * ¿Se mide este pedido?
	 *
	 * @return bool
	 */
	private static function skip() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return is_admin() || isset( $_GET['elementor-preview'] ) || is_customize_preview();
	}

	/**
	 * Encabezado.
	 */
	public static function send() {
		if ( ! headers_sent() && ! self::skip() ) {
			header( self::HEADER . ': ' . self::policy() );
		}
	}

	/**
	 * Junta lo que quedaría afuera y lo manda en un solo pedido (1 de cada 10 visitas; siempre si hay sesión).
	 * Así una página con muchos dominios nuevos no le hace decenas de pedidos al hosting.
	 */
	public static function script() {
		if ( self::skip() ) {
			return;
		}
		$rate = is_user_logged_in() ? 1 : 0.1;
		echo '<script id="opro-csp" data-no-delay data-no-optimize="1" data-opro-keep>(function(){if(Math.random()>' . esc_js( (string) $rate ) . '||!navigator.sendBeacon)return;var q={},n=0,u=' . wp_json_encode( admin_url( 'admin-ajax.php?action=opro_csp' ) ) . ';document.addEventListener("securitypolicyviolation",function(e){if(e.disposition!=="report"||n>19)return;var d=(e.effectiveDirective||"").replace(/-(elem|attr)$/,""),m=/^(https?|wss?):\/\/[^\/?#]+/.exec(e.blockedURI||"");if(!m)return;var k=d+" "+m[0];if(!q[k]){q[k]=1;n++}});function send(){var k=Object.keys(q);if(!k.length)return;q={};navigator.sendBeacon(u,new Blob([JSON.stringify({p:location.pathname,v:k})],{type:"text/plain"}))}addEventListener("load",function(){setTimeout(send,8000)});document.addEventListener("visibilitychange",function(){if(document.visibilityState==="hidden")send()})})();</script>' . "\n";
	}

	/**
	 * Recibe un aviso (pedido anónimo: validado y con tope).
	 */
	public static function receive() {
		$c = self::config();
		if ( $c['on'] && OPRO_Activity::allow_write( 'csp', 10 ) ) {
			$in = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 6000 ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_array( $in ) && is_array( $in['v'] ?? null ) ) {
				self::add( $in['v'], is_string( $in['p'] ?? null ) ? $in['p'] : '' );
			}
		}
		wp_die( '', '', array( 'response' => 204 ) );
	}

	/**
	 * Suma avisos al registro.
	 *
	 * @param array  $list Textos "directiva https://dominio".
	 * @param string $page Ruta.
	 */
	public static function add( $list, $page ) {
		$log  = self::log();
		$dirs = self::directives();
		$own  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		foreach ( array_slice( $list, 0, 20 ) as $x ) {
			if ( ! is_string( $x ) || ! preg_match( '#^([a-z-]{6,20}) ((?:https?|wss?)://([a-z0-9.-]{3,120})(?::\d{1,5})?)$#i', $x, $m ) || ! isset( $dirs[ $m[1] ] ) || strtolower( $m[3] ) === $own ) {
				continue;
			}
			$k = $m[1] . ' ' . strtolower( $m[2] );
			if ( ! isset( $log[ $k ] ) ) {
				if ( count( $log ) >= 100 ) {
					continue; // Lleno: no se pisa lo ya visto con basura que alguien mande a propósito.
				}
				$log[ $k ] = array(
					'first' => time(),
					'count' => 0,
					'page'  => mb_substr( sanitize_text_field( $page ), 0, 120 ),
				);
			}
			$log[ $k ]['count']++;
			$log[ $k ]['last'] = time();
		}
		update_option( self::LOG, $log, false );
	}

	/**
	 * Registro.
	 *
	 * @return array "directiva dominio" => [ first, last, count, page ]
	 */
	public static function log() {
		$l = get_option( self::LOG, array() );
		return is_array( $l ) ? $l : array();
	}

	/**
	 * Enciende o apaga.
	 *
	 * @param bool $on Encender.
	 */
	public static function set( $on ) {
		$c   = self::config();
		$old = OPRO_Changes::snapshot_option( self::OPTION );
		if ( $on && ! $c['on'] ) {
			$c['since'] = time();
		}
		$c['on'] = $on ? 1 : 0;
		self::store( $c, $old, $on ? __( 'Vigilancia de dominios externos (CSP) encendida', 'optimizador-pro' ) : __( 'Vigilancia de dominios externos (CSP) apagada', 'optimizador-pro' ) );
	}

	/**
	 * Guarda, registra y vacía la caché (el encabezado viaja con las copias).
	 *
	 * @param array  $c     Configuración.
	 * @param mixed  $old   Valor anterior.
	 * @param string $label Texto del historial.
	 */
	private static function store( $c, $old, $label ) {
		update_option( self::OPTION, $c, true );
		OPRO_Changes::record(
			$label,
			'options',
			array(
				array(
					'option' => self::OPTION,
					'old'    => $old,
					'new'    => $c,
				),
			)
		);
		OPRO_Cache::purge_all();
	}

	/**
	 * Cambió la opción (también al deshacer): la caché propia repite el encabezado nuevo.
	 */
	public static function changed() {
		if ( OPRO_Cache::own_enabled() ) {
			OPRO_PageCache::write_config();
		}
	}

	/**
	 * Marca un dominio como conocido.
	 *
	 * @param string $key "directiva dominio".
	 * @return string|WP_Error Dominio.
	 */
	public static function allow( $key ) {
		$log = self::log();
		if ( ! isset( $log[ $key ] ) ) {
			return new WP_Error( 'opro', __( 'Ese dominio ya no está en la lista.', 'optimizador-pro' ) );
		}
		list( $d, $h ) = explode( ' ', $key, 2 );
		$c                  = self::config();
		$old                = OPRO_Changes::snapshot_option( self::OPTION );
		$c['allow'][ $d ]   = array_values( array_unique( array_merge( (array) ( $c['allow'][ $d ] ?? array() ), array( $h ) ) ) );
		unset( $log[ $key ] );
		update_option( self::LOG, $log, false );
		/* translators: %s: domain */
		self::store( $c, $old, sprintf( __( 'Dominio externo conocido: %s', 'optimizador-pro' ), $h ) );
		return $h;
	}
}
