<?php
/**
 * Entrega de páginas en caché (Optimizador Pro).
 *
 * Este código es autónomo: no usa funciones de WordPress porque también se copia a
 * wp-content/advanced-cache.php, que WordPress carga antes que los plugins y el tema.
 *
 * @package OptimizadorPro
 */

// Corre antes de WordPress: no existen wp_unslash(), wp_parse_url() ni las funciones de saneamiento.
// Las entradas se validan con expresiones regulares y solo se usan para armar el nombre del archivo en caché.
// phpcs:disable WordPress.Security.ValidatedSanitizedInput, WordPress.WP.AlternativeFunctions.parse_url_parse_url

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'opro_cache_key' ) ) {
	/**
	 * Ruta del archivo de caché para la petición actual, o '' si esta petición no se cachea.
	 *
	 * @param array $c Configuración.
	 * @return string
	 */
	function opro_cache_key( $c ) {
		if ( empty( $c['enabled'] ) || empty( $c['dir'] ) ) {
			return '';
		}
		// Sin método, dirección o host (WP-CLI, tareas del servidor) no hay nada que cachear.
		if ( ! isset( $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_SERVER['HTTP_HOST'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return '';
		}
		// Cookies de sesión, comentarios o carrito: nunca se entrega ni se guarda la copia.
		foreach ( array_keys( $_COOKIE ) as $name ) {
			if ( preg_match( '/^(wordpress_logged_in|wordpress_sec|wp-postpass|comment_author|woocommerce_items_in_cart|woocommerce_cart_hash|wp_woocommerce_session|edd_items_in_cart|wordpress_no_cache)/i', $name ) ) {
				return '';
			}
			if ( ! empty( $c['cookies'] ) && preg_match( '/^(' . $c['cookies'] . ')/i', $name ) ) {
				return '';
			}
		}
		$uri  = (string) $_SERVER['REQUEST_URI'];
		$path = (string) parse_url( $uri, PHP_URL_PATH );
		$qs   = (string) parse_url( $uri, PHP_URL_QUERY );
		if ( '' === $path || false !== strpos( $path, '..' ) || preg_match( '#/(wp-admin|wp-login\.php|wp-cron\.php|xmlrpc\.php|wp-json|feed|wp-content|wp-includes)(/|$)|\.(php|xml|txt|json|ico|map)$#i', $path ) ) {
			return '';
		}
		// Parámetros de campañas (utm, fbclid, gclid…) no cambian la página: se ignoran. Cualquier otro, no se cachea.
		if ( '' !== $qs ) {
			parse_str( $qs, $params );
			foreach ( array_keys( (array) $params ) as $p ) {
				if ( ! preg_match( '/^(utm_[a-z_]+|fbclid|gclid|gbraid|wbraid|msclkid|dclid|mc_cid|mc_eid|_ga|_gl|ref|srsltid|igshid|ttclid|yclid)$/i', (string) $p ) ) {
					return '';
				}
			}
		}
		if ( ! empty( $c['exclude'] ) ) {
			foreach ( (array) $c['exclude'] as $ex ) {
				if ( '' !== $ex && false !== stripos( $path, $ex ) ) {
					return '';
				}
			}
		}
		$host = strtolower( preg_replace( '/[^A-Za-z0-9.\-:]/', '', (string) $_SERVER['HTTP_HOST'] ) );
		$host = str_replace( ':', '_', $host );
		$ssl  = ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== strtolower( (string) $_SERVER['HTTPS'] ) ) || ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( (string) $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) || ( isset( $_SERVER['SERVER_PORT'] ) && 443 === (int) $_SERVER['SERVER_PORT'] );
		$p    = trim( preg_replace( '#/+#', '/', rawurldecode( $path ) ), '/' );
		if ( preg_match( '#(^|/)\.\.?(/|$)#', $p ) ) {
			return ''; // v2.5: "%2e%2e" decodificado no puede salir de la carpeta de caché.
		}
		$p    = preg_replace( '#[^\p{L}\p{N}/._\-]#u', '_', $p );
		$p    = null === $p ? '' : $p;
		return rtrim( $c['dir'], '/' ) . '/' . ( $ssl ? 'https' : 'http' ) . '/' . $host . '/' . ( '' === $p ? '' : $p . '/' ) . 'index.html';
	}
}

if ( ! function_exists( 'opro_cache_serve' ) ) {
	/**
	 * Si hay una copia vigente para esta petición, la entrega y termina.
	 *
	 * @param string $config_file Archivo de configuración.
	 */
	function opro_cache_serve( $config_file ) {
		if ( ! is_file( $config_file ) ) {
			return;
		}
		$c = include $config_file;
		if ( ! is_array( $c ) ) {
			return;
		}
		$file = opro_cache_key( $c );
		if ( '' === $file || ! is_file( $file ) ) {
			return;
		}
		$age = time() - (int) @filemtime( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $age > (int) $c['ttl'] ) {
			return; // Vencida: WordPress genera una nueva.
		}
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/html; charset=UTF-8' );
			header( 'X-OPRO-Cache: HIT' );
			header( 'Cache-Control: no-cache, must-revalidate, max-age=0' );
			header( 'Vary: Accept-Encoding' );
		}
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}
