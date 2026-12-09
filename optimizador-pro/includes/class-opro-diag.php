<?php
/**
 * Diagnóstico: registro de tareas pesadas y límites del servidor.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registra cuánto tarda y cuánta memoria usa cada tarea del plugin, y si el servidor la cortó.
 */
class OPRO_Diag {

	const OPTION = 'opro_diag_log';
	const MAX    = 60;

	/**
	 * Tarea en curso.
	 *
	 * @var array|null
	 */
	private static $current = null;

	/**
	 * Empieza a registrar una tarea. Se cierra sola al terminar la petición.
	 *
	 * @param string $op Nombre de la tarea.
	 */
	public static function begin( $op ) {
		if ( null !== self::$current ) {
			return;
		}
		self::$current = array(
			'op'    => substr( sanitize_key( $op ), 0, 40 ),
			'start' => microtime( true ),
			'time'  => time(),
			'limit' => (int) ini_get( 'max_execution_time' ),
		);
		// Se guarda ya como "sin terminar": si el servidor mata el proceso, queda registrado así.
		self::write( array_merge( self::$current, array( 'status' => 'running' ) ) );
		register_shutdown_function( array( __CLASS__, 'shutdown' ) );
	}

	/**
	 * Cierra el registro al terminar la petición.
	 */
	public static function shutdown() {
		if ( null === self::$current ) {
			return;
		}
		$c      = self::$current;
		$err    = error_get_last();
		$fatal  = $err && in_array( $err['type'], array( E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true );
		$status = $fatal ? 'fatal' : 'ok';
		$msg    = '';
		if ( $fatal ) {
			$msg = false !== stripos( $err['message'], 'Maximum execution time' ) ? __( 'Tiempo máximo de PHP agotado', 'optimizador-pro' ) : ( false !== stripos( $err['message'], 'memory' ) ? __( 'Memoria de PHP agotada', 'optimizador-pro' ) : mb_substr( wp_strip_all_tags( $err['message'] ), 0, 160 ) );
		}
		self::write(
			array_merge(
				$c,
				array(
					'status' => $status,
					'ms'     => (int) round( ( microtime( true ) - $c['start'] ) * 1000 ),
					'mem'    => (int) round( memory_get_peak_usage( true ) / 1048576 ),
					'msg'    => $msg,
				)
			)
		);
		self::$current = null;
	}

	/**
	 * Guarda o actualiza la fila de la tarea actual.
	 *
	 * @param array $row Fila.
	 */
	private static function write( $row ) {
		$log = get_option( self::OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		$key = $row['op'] . '@' . sprintf( '%.4f', $row['start'] );
		unset( $row['start'] );
		$log[ $key ] = $row;
		if ( count( $log ) > self::MAX ) {
			$log = array_slice( $log, -self::MAX, null, true );
		}
		update_option( self::OPTION, $log, false );
	}

	/**
	 * Registro, de lo más nuevo a lo más viejo.
	 *
	 * @return array
	 */
	public static function log() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? array_reverse( array_values( $log ) ) : array();
	}

	/**
	 * Límites y datos del servidor.
	 *
	 * @return array etiqueta => valor.
	 */
	public static function limits() {
		global $wp_version;
		$sw = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		return array(
			__( 'Servidor', 'optimizador-pro' )              => $sw ? $sw : '—',
			'PHP'                                            => PHP_VERSION,
			'WordPress'                                      => $wp_version,
			__( 'Tiempo máximo de PHP', 'optimizador-pro' ) => ini_get( 'max_execution_time' ) . ' s',
			__( 'Memoria de PHP', 'optimizador-pro' )        => ini_get( 'memory_limit' ) . ' (WP: ' . ( defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '—' ) . ')',
			__( 'WP-Cron', 'optimizador-pro' )               => ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ? __( 'desactivado (lo ejecuta el servidor)', 'optimizador-pro' ) : __( 'con las visitas (normal)', 'optimizador-pro' ),
			__( 'Crawler de LiteSpeed', 'optimizador-pro' )  => get_option( 'litespeed.conf.crawler', null ) ? __( 'ACTIVO (consume mucho en hosting compartido)', 'optimizador-pro' ) : __( 'apagado', 'optimizador-pro' ),
		);
	}

	/**
	 * Mide cuánto tarda el sitio en responderse a sí mismo (dos pedidos livianos).
	 *
	 * @return array [ static_ms, home_ms, code ].
	 */
	public static function loopback() {
		$out = array();
		foreach ( array(
			'static' => includes_url( 'js/wp-emoji-release.min.js' ),
			'home'   => home_url( '/' ),
		) as $k => $url ) {
			$t   = microtime( true );
			$res = wp_remote_get(
				$url,
				array(
					'timeout'     => 10,
					'redirection' => 2,
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				)
			);
			$out[ $k ] = array(
				'ms'   => (int) round( ( microtime( true ) - $t ) * 1000 ),
				'code' => is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res ),
				'err'  => is_wp_error( $res ) ? $res->get_error_message() : '',
			);
		}
		return $out;
	}
}
