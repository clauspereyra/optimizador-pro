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
		// v2.9.1: solo el dominio del sitio (otro Host o puerto creaba copias nuevas sin límite).
		if ( ! empty( $c['host'] ) && $host !== $c['host'] ) {
			return '';
		}
		$host = str_replace( ':', '_', $host );
		// v2.9.1: el esquema sale del servidor (lo mismo que usa WordPress con is_ssl()), no de X-Forwarded-Proto,
		// que lo puede mandar cualquier visitante y guardaba páginas http en la copia https.
		$ssl  = ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== strtolower( (string) $_SERVER['HTTPS'] ) ) || ( isset( $_SERVER['SERVER_PORT'] ) && 443 === (int) $_SERVER['SERVER_PORT'] );
		$dec  = rawurldecode( $path );
		// v2.9.1: una dirección con bytes que no son UTF-8 válido caía en la copia de la portada.
		if ( function_exists( 'mb_check_encoding' ) ? ! mb_check_encoding( $dec, 'UTF-8' ) : ! preg_match( '//u', $dec ) ) {
			return '';
		}
		$p    = trim( preg_replace( '#/+#', '/', $dec ), '/' );
		if ( preg_match( '#(^|/)\.\.?(/|$)#', $p ) ) {
			return ''; // v2.5: "%2e%2e" decodificado no puede salir de la carpeta de caché.
		}
		$p    = preg_replace( '#[^\p{L}\p{N}/._\-]#u', '_', $p );
		if ( null === $p ) {
			return '';
		}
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
		// v2.9.1: si alguna de las IP del pedido está bloqueada, no se entrega la copia: sigue a WordPress y el firewall decide.
		if ( ! empty( $c['bans'] ) && is_file( $c['bans'] ) ) {
			$bans = include $c['bans'];
			if ( is_array( $bans ) && $bans ) {
				$cands = array( isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '' );
				foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP' ) as $h ) {
					if ( isset( $_SERVER[ $h ] ) ) {
						$cands[] = trim( (string) $_SERVER[ $h ] );
					}
				}
				if ( isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
					foreach ( explode( ',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'] ) as $x ) {
						$cands[] = trim( $x );
					}
				}
				foreach ( $cands as $ip ) {
					if ( '' === $ip ) {
						continue;
					}
					if ( isset( $bans[ $ip ] ) && (int) $bans[ $ip ] > time() ) {
						return;
					}
					// v2.13: en IPv6 se bloquea la red /64.
					$bin = false !== strpos( $ip, ':' ) ? @inet_pton( $ip ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( false !== $bin && 16 === strlen( $bin ) ) {
						$net = (string) inet_ntop( substr( $bin, 0, 8 ) . str_repeat( "\0", 8 ) );
						if ( isset( $bans[ $net ] ) && (int) $bans[ $net ] > time() ) {
							return;
						}
					}
				}
			}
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
			if ( ! empty( $c['headers'] ) && is_array( $c['headers'] ) ) {
				foreach ( $c['headers'] as $k => $v ) {
					header( $k . ': ' . $v );
				}
			}
		}
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}
