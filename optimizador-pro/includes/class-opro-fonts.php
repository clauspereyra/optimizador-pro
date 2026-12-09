<?php
/**
 * Google Fonts alojadas en el propio sitio (sin conexiones a fonts.googleapis.com).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Descarga las Google Fonts que pide la página y las sirve desde uploads/opro-fonts.
 */
class OPRO_Fonts {

	const MAP   = 'opro_gfonts';
	const QUEUE = 'opro_gfonts_queue';
	const HOOK  = 'opro_gfonts_fetch';
	const DIR   = 'opro-fonts';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'process_queue' ) );
	}

	/**
	 * Carpeta y URL locales.
	 *
	 * @return array|null [ dir, url ]
	 */
	public static function base() {
		$up = wp_upload_dir( null, false );
		if ( ! empty( $up['error'] ) ) {
			return null;
		}
		return array( trailingslashit( $up['basedir'] ) . self::DIR . '/', trailingslashit( $up['baseurl'] ) . self::DIR . '/' );
	}

	/**
	 * Fuentes ya alojadas.
	 *
	 * @return array clave => [ url, css, files, time ]
	 */
	public static function map() {
		$m = get_option( self::MAP, array() );
		return is_array( $m ) ? $m : array();
	}

	/**
	 * ¿Es una URL de CSS de Google Fonts?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_gfonts( $url ) {
		return (bool) preg_match( '#^(https?:)?//fonts\.googleapis\.com/css2?\?#i', $url );
	}

	/**
	 * Normaliza la URL (entidades HTML, protocolo).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function norm( $url ) {
		$url = html_entity_decode( trim( $url ), ENT_QUOTES, 'UTF-8' );
		return 0 === strpos( $url, '//' ) ? 'https:' . $url : preg_replace( '#^http:#i', 'https:', $url );
	}

	/**
	 * Reemplaza las Google Fonts del HTML por las copias locales; las que faltan se encolan.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function rewrite( $html ) {
		if ( false === stripos( $html, 'fonts.googleapis.com' ) ) {
			return $html;
		}
		$map     = self::map();
		$base    = self::base();
		$missing = array();
		$left    = 0;
		$html    = preg_replace_callback(
			'#<link\b[^>]*href=["\']([^"\']*fonts\.googleapis\.com/css[^"\']*)["\'][^>]*>#i',
			function ( $m ) use ( $map, $base, &$missing, &$left ) {
				if ( ! preg_match( '/rel=["\']?(stylesheet|preload)/i', $m[0] ) ) {
					return $m[0];
				}
				$url = self::norm( $m[1] );
				if ( ! self::is_gfonts( $url ) ) {
					return $m[0];
				}
				$key = md5( $url );
				if ( $base && isset( $map[ $key ]['css'] ) && file_exists( $base[0] . $map[ $key ]['css'] ) ) {
					return '<link rel="stylesheet" id="opro-gf-' . esc_attr( substr( $key, 0, 8 ) ) . '" href="' . esc_url( $base[1] . $map[ $key ]['css'] ) . '" media="all">';
				}
				$missing[ $key ] = $url;
				$left++;
				return $m[0];
			},
			$html
		);
		// @import dentro de <style>.
		$html = preg_replace_callback(
			'#@import\s+url\(\s*["\']?([^"\')]*fonts\.googleapis\.com/css[^"\')]*)["\']?\s*\)\s*;?#i',
			function ( $m ) use ( $map, $base, &$missing, &$left ) {
				$url = self::norm( $m[1] );
				$key = md5( $url );
				if ( $base && isset( $map[ $key ]['css'] ) && file_exists( $base[0] . $map[ $key ]['css'] ) ) {
					return '@import url("' . esc_url( $base[1] . $map[ $key ]['css'] ) . '");';
				}
				$missing[ $key ] = $url;
				$left++;
				return $m[0];
			},
			$html
		);
		if ( ! $left ) {
			// Ya no queda nada de Google: los preconnect sobran.
			$html = preg_replace( '#<link\b[^>]*rel=["\']?(preconnect|dns-prefetch)["\']?[^>]*fonts\.(googleapis|gstatic)\.com[^>]*>\s*#i', '', $html );
			$html = preg_replace( '#<link\b[^>]*fonts\.(googleapis|gstatic)\.com[^>]*rel=["\']?(preconnect|dns-prefetch)["\']?[^>]*>\s*#i', '', $html );
		}
		if ( $missing ) {
			self::enqueue( $missing );
		}
		return $html;
	}

	/**
	 * Encola URLs para descargar en segundo plano.
	 *
	 * @param array $urls clave => URL.
	 */
	private static function enqueue( $urls ) {
		$q = get_option( self::QUEUE, array() );
		$q = is_array( $q ) ? $q : array();
		$n    = count( $q );
		$fail = get_option( 'opro_gfonts_failed', array() );
		$fail = is_array( $fail ) ? $fail : array();
		foreach ( $urls as $k => $u ) {
			// v2.7: lo que falló no se vuelve a intentar por 24 horas (antes quedaba en un bucle de descargas y vaciados de caché).
			if ( isset( $fail[ $k ] ) && time() - (int) $fail[ $k ] < DAY_IN_SECONDS ) {
				continue;
			}
			if ( ! isset( $q[ $k ] ) && count( $q ) < 20 ) {
				$q[ $k ] = $u;
			}
		}
		if ( count( $q ) !== $n ) {
			update_option( self::QUEUE, $q, false );
		}
		if ( $q && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 15, self::HOOK );
		}
	}

	/**
	 * Procesa la cola (hasta 3 hojas por vez).
	 */
	public static function process_queue() {
		$q = get_option( self::QUEUE, array() );
		$q = is_array( $q ) ? $q : array();
		$i    = 0;
		$ok   = 0;
		$fail = get_option( 'opro_gfonts_failed', array() );
		$fail = is_array( $fail ) ? $fail : array();
		foreach ( $q as $k => $url ) {
			if ( $i++ >= 3 ) {
				break;
			}
			if ( true === self::fetch( $url ) ) {
				$ok++;
				unset( $fail[ $k ] );
			} else {
				$fail[ $k ] = time();
			}
			unset( $q[ $k ] );
		}
		update_option( self::QUEUE, $q, false );
		update_option( 'opro_gfonts_failed', array_slice( $fail, -50, null, true ), false );
		if ( $q ) {
			wp_schedule_single_event( time() + 30, self::HOOK );
		}
		if ( $ok ) {
			OPRO_Cache::purge_all(); // Para que las páginas en caché pasen a usar las copias locales.
		}
	}

	/**
	 * Descarga una hoja de Google Fonts y sus archivos.
	 *
	 * @param string $url URL de fonts.googleapis.com.
	 * @return true|WP_Error
	 */
	public static function fetch( $url ) {
		$url  = self::norm( $url );
		$base = self::base();
		if ( ! self::is_gfonts( $url ) || ! $base ) {
			return new WP_Error( 'opro_fonts', 'URL no válida' );
		}
		if ( ! is_dir( $base[0] ) && ! wp_mkdir_p( $base[0] ) ) {
			return new WP_Error( 'opro_fonts', __( 'No se pudo crear la carpeta de fuentes en uploads.', 'optimizador-pro' ) );
		}
		// Navegador moderno: Google devuelve WOFF2 (el formato más liviano).
		$res = wp_safe_remote_get(
			$url,
			array(
				'timeout'    => 15,
				'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return new WP_Error( 'opro_fonts', __( 'No se pudo descargar la hoja de Google Fonts.', 'optimizador-pro' ) );
		}
		$css = (string) wp_remote_retrieve_body( $res );
		if ( false === strpos( $css, '@font-face' ) ) {
			return new WP_Error( 'opro_fonts', 'Respuesta inesperada' );
		}
		$files = 0;
		$bytes = 0;
		$css   = preg_replace_callback(
			'#url\(\s*["\']?(https://fonts\.gstatic\.com/[^"\')\s]+)["\']?\s*\)#i',
			function ( $m ) use ( $base, &$files, &$bytes ) {
				$remote = $m[1];
				$path   = (string) wp_parse_url( $remote, PHP_URL_PATH );
				if ( ! preg_match( '/\.(woff2?|ttf|otf)$/i', $path ) || $files >= 150 || $bytes > 15 * MB_IN_BYTES ) {
					return $m[0];
				}
				$name = substr( md5( $remote ), 0, 10 ) . '-' . sanitize_file_name( basename( $path ) );
				if ( ! file_exists( $base[0] . $name ) ) {
					$r = wp_safe_remote_get(
						$remote,
						array(
							'timeout'             => 15,
							'limit_response_size' => MB_IN_BYTES,
						)
					);
					if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
						return $m[0]; // Se deja la remota.
					}
					$body = (string) wp_remote_retrieve_body( $r );
					if ( '' === $body || false === @file_put_contents( $base[0] . $name, $body ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
						return $m[0];
					}
					$bytes += strlen( $body );
				}
				$files++;
				return 'url(' . $base[1] . $name . ')';
			},
			$css
		);
		// font-display: swap en cada @font-face (texto visible mientras carga la fuente).
		$css = preg_replace_callback(
			'#@font-face\s*\{([^}]*)\}#i',
			function ( $m ) {
				return false === stripos( $m[1], 'font-display' ) ? '@font-face{' . rtrim( $m[1] ) . "\n  font-display: swap;\n}" : $m[0];
			},
			$css
		);
		$key  = md5( $url );
		$file = 'gf-' . substr( $key, 0, 12 ) . '.css';
		if ( false === @file_put_contents( $base[0] . $file, "/* Optimizador Pro: copia local de {$url} */\n" . $css ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'opro_fonts', __( 'No se pudo guardar la hoja local.', 'optimizador-pro' ) );
		}
		$map         = self::map();
		$map[ $key ] = array(
			'url'   => $url,
			'css'   => $file,
			'files' => $files,
			'time'  => time(),
		);
		update_option( self::MAP, $map, false );
		return true;
	}

	/**
	 * Borra las copias locales (al desactivar la opción o desinstalar).
	 */
	public static function clear() {
		$base = self::base();
		if ( $base && is_dir( $base[0] ) ) {
			foreach ( (array) glob( $base[0] . '*' ) as $f ) {
				if ( is_file( $f ) ) {
					@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
				}
			}
			@rmdir( $base[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		delete_option( self::MAP );
		delete_option( self::QUEUE );
	}
}
