<?php
/**
 * IndexNow (v2.5): avisa a Bing, Yandex, Seznam y Naver cuando se publica o cambia una página.
 * El buscador de ChatGPT y Copilot usan el índice de Bing.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * IndexNow.
 */
class OPRO_IndexNow {

	const OPTION = 'opro_indexnow';
	const API    = 'https://api.indexnow.org/indexnow';

	/**
	 * Direcciones para avisar al final del pedido.
	 *
	 * @var array
	 */
	private static $queue = array();

	/**
	 * Dirección que tenía cada entrada antes de guardarla (para avisar bajas con la URL real).
	 *
	 * @var array
	 */
	private static $before = array();

	/**
	 * Ganchos.
	 */
	public static function init() {
		if ( self::other_plugin() ) {
			return; // Rank Math (Indexación instantánea) o el plugin oficial de IndexNow ya lo hacen.
		}
		add_action( 'parse_request', array( __CLASS__, 'serve_key' ), 0 );
		add_action( 'pre_post_update', array( __CLASS__, 'remember' ), 10, 1 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 20, 3 );
		add_action( 'shutdown', array( __CLASS__, 'flush' ) );
	}

	/**
	 * ¿Otro plugin ya avisa a IndexNow?
	 *
	 * @return string Nombre o ''.
	 */
	public static function other_plugin() {
		if ( class_exists( 'RankMath\\Helper' ) && method_exists( 'RankMath\\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'instant-indexing' ) ) {
			return 'Rank Math';
		}
		if ( defined( 'BWT_INDEXNOW_PLUGIN_VERSION' ) || class_exists( 'BWT_IndexNow' ) || defined( 'INDEXNOW_PLUGIN_VERSION' ) ) {
			return 'IndexNow';
		}
		return '';
	}

	/**
	 * Clave del sitio (se crea la primera vez).
	 *
	 * @return string
	 */
	public static function key() {
		$c = get_option( self::OPTION, array() );
		if ( is_array( $c ) && ! empty( $c['key'] ) && preg_match( '/^[a-f0-9]{32}$/', $c['key'] ) ) {
			return $c['key'];
		}
		$key = md5( wp_generate_password( 32, false ) . home_url() );
		update_option(
			self::OPTION,
			array(
				'key'  => $key,
				'sent' => array(),
				'log'  => array(),
			),
			false
		);
		return $key;
	}

	/**
	 * Entrega el archivo de verificación /<clave>.txt.
	 *
	 * @param WP $wp Petición.
	 */
	public static function serve_key( $wp ) {
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Solo se compara.
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		if ( ! preg_match( '/^([a-f0-9]{32})\.txt$/', $path, $m ) ) {
			return;
		}
		$c = get_option( self::OPTION, array() );
		if ( ! is_array( $c ) || empty( $c['key'] ) || ! hash_equals( (string) $c['key'], $m[1] ) ) {
			return;
		}
		unset( $wp );
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $c['key'] );
		exit;
	}

	/**
	 * Guarda la dirección publicada antes del cambio.
	 *
	 * @param int $id Entrada.
	 */
	public static function remember( $id ) {
		if ( 'publish' === get_post_status( $id ) ) {
			self::$before[ (int) $id ] = get_permalink( $id );
		}
	}

	/**
	 * Cambio de estado de una entrada o página.
	 *
	 * @param string  $new  Estado nuevo.
	 * @param string  $old  Estado anterior.
	 * @param WP_Post $post Entrada.
	 */
	public static function on_status( $new, $old, $post ) {
		if ( ( 'publish' !== $new && 'publish' !== $old ) || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		$pto = get_post_type_object( $post->post_type );
		if ( ! $pto || ! $pto->public || 'attachment' === $post->post_type || ! empty( $post->post_password ) ) {
			return;
		}
		if ( 'publish' === $new && OPRO_SEO_GEO::noindex( $post->ID ) ) {
			return;
		}
		// v2.7: al despublicar o mandar a la papelera, la dirección que importa es la que tenía (la de ahora es ?p= o __trashed).
		$url = 'publish' !== $new && ! empty( self::$before[ $post->ID ] ) ? self::$before[ $post->ID ] : get_permalink( $post );
		if ( 'publish' !== $new && false !== strpos( (string) $url, '__trashed' ) ) {
			$url = '';
		}
		if ( $url ) {
			self::$queue[ $url ] = 1; // Si se despublicó, también se avisa: Bing verá el 404 y la saca.
		}
	}

	/**
	 * Manda las direcciones juntas al terminar el pedido (sin hacer esperar al editor).
	 */
	public static function flush() {
		if ( ! self::$queue ) {
			return;
		}
		$c    = get_option( self::OPTION, array() );
		$c    = is_array( $c ) ? $c : array();
		$sent = isset( $c['sent'] ) && is_array( $c['sent'] ) ? $c['sent'] : array();
		$now  = time();
		$urls = array();
		foreach ( array_keys( self::$queue ) as $u ) {
			// La misma dirección como mucho una vez cada 10 minutos (Elementor guarda varias veces seguidas).
			if ( empty( $sent[ $u ] ) || $now - (int) $sent[ $u ] > 10 * MINUTE_IN_SECONDS ) {
				$urls[]     = $u;
				$sent[ $u ] = $now;
			}
		}
		self::$queue = array();
		if ( ! $urls ) {
			return;
		}
		$r = self::send( $urls );
		foreach ( $sent as $u => $t ) {
			if ( $now - (int) $t > DAY_IN_SECONDS ) {
				unset( $sent[ $u ] );
			}
		}
		$c          = get_option( self::OPTION, array() );
		$c          = is_array( $c ) ? $c : array();
		$c['sent']  = array_slice( $sent, -300, null, true );
		$log        = isset( $c['log'] ) && is_array( $c['log'] ) ? $c['log'] : array();
		$log[]      = array(
			'time' => $now,
			'urls' => $urls,
			'ok'   => true === $r,
			'msg'  => true === $r ? '' : (string) $r,
		);
		$c['log'] = array_slice( $log, -30 );
		update_option( self::OPTION, $c, false );
	}

	/**
	 * Envía direcciones a IndexNow.
	 *
	 * @param array $urls Direcciones del sitio.
	 * @return true|string
	 */
	public static function send( $urls ) {
		$key  = self::key();
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$r    = wp_remote_post(
			self::API,
			array(
				'timeout'  => 3,
				'blocking' => false, // v2.7: no hace esperar al editor.
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => $key,
						'keyLocation' => home_url( '/' . $key . '.txt' ),
						'urlList'     => array_values( $urls ),
					)
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		if ( 0 === $code ) {
			return true; // Envío sin esperar respuesta.
		}
		if ( in_array( $code, array( 200, 202 ), true ) ) {
			return true;
		}
		$why = array(
			400 => __( 'pedido inválido', 'optimizador-pro' ),
			403 => __( 'la clave no se pudo verificar (revisá que /clave.txt se abra)', 'optimizador-pro' ),
			422 => __( 'las direcciones no son de este dominio', 'optimizador-pro' ),
			429 => __( 'demasiados avisos seguidos', 'optimizador-pro' ),
		);
		return 'HTTP ' . $code . ( isset( $why[ $code ] ) ? ': ' . $why[ $code ] : '' );
	}

	/**
	 * Últimos avisos (para el panel).
	 *
	 * @return array
	 */
	public static function log() {
		$c = get_option( self::OPTION, array() );
		return is_array( $c ) && ! empty( $c['log'] ) ? array_reverse( (array) $c['log'] ) : array();
	}
}
