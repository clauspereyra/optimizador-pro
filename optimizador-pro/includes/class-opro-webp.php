<?php
/**
 * Imágenes en WebP: conversión masiva de la biblioteca (sin borrar originales) y entrega automática.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Crea "foto.jpg.webp" al lado de cada imagen y hace que el servidor (o el HTML) entregue la WebP.
 */
class OPRO_WebP {

	const OPTION  = 'opro_webp';
	const MARKER  = 'Optimizador Pro - WebP';
	const SECONDS = 8;
	const RULES_V = 3;

	/**
	 * Estado guardado.
	 *
	 * @return array
	 */
	public static function state() {
		$s = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'mode'     => '',   // '' = apagado, 'server' = .htaccess verificado, 'html' = reescritura del HTML.
				'last_id'  => 0,
				'total'    => 0,
				'done'     => 0,
				'files'    => 0,
				'skipped'  => 0,
				'errors'   => 0,
				'orig'     => 0,
				'webp'     => 0,
				'finished' => 0,
				'quality'  => 0,
				'msg'      => '',
			),
			is_array( $s ) ? $s : array()
		);
	}

	/**
	 * Guarda el estado.
	 *
	 * @param array $s Estado.
	 */
	private static function save( $s ) {
		// Autocargada: init() la lee en cada visita y así no suma consultas.
		update_option( self::OPTION, $s, true );
	}

	/**
	 * ¿El servidor puede generar WebP?
	 *
	 * @return bool
	 */
	public static function supported() {
		return function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	/**
	 * Calidad (la de "Calidad JPEG/WebP" en Optimizaciones, 80 por defecto).
	 *
	 * @return int
	 */
	public static function quality() {
		$q = (int) OPRO_Settings::get( 'jpeg_quality' );
		return ( $q >= 50 && $q <= 100 ) ? $q : 80;
	}

	/**
	 * Carpeta de uploads normalizada.
	 *
	 * @return array [ basedir, baseurl ]
	 */
	public static function uploads() {
		$u = wp_upload_dir( null, false );
		return array( trailingslashit( wp_normalize_path( $u['basedir'] ) ), trailingslashit( $u['baseurl'] ) );
	}

	/**
	 * Archivos JPG/PNG de un adjunto (original, escalado y todos los tamaños).
	 *
	 * @param int $id Adjunto.
	 * @return string[]
	 */
	public static function files_of( $id ) {
		$file = get_attached_file( $id, true );
		if ( ! $file ) {
			return array();
		}
		$file  = wp_normalize_path( $file );
		$dir   = trailingslashit( dirname( $file ) );
		$files = array( $file );
		$meta  = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) ) {
			if ( ! empty( $meta['original_image'] ) ) {
				$files[] = $dir . $meta['original_image'];
			}
			foreach ( (array) ( isset( $meta['sizes'] ) ? $meta['sizes'] : array() ) as $sz ) {
				if ( ! empty( $sz['file'] ) ) {
					$files[] = $dir . $sz['file'];
				}
			}
		}
		$out = array();
		foreach ( array_unique( $files ) as $f ) {
			if ( preg_match( '/\.(jpe?g|png)$/i', $f ) && is_file( $f ) ) {
				$out[] = $f;
			}
		}
		return $out;
	}

	/**
	 * Convierte un archivo. Si la WebP pesa igual o más que el original, se descarta.
	 *
	 * @param string $file Archivo.
	 * @return string ok|exists|bigger|error
	 */
	public static function convert_file( $file ) {
		$dest = $file . '.webp';
		if ( is_file( $dest ) && filemtime( $dest ) >= filemtime( $file ) ) {
			return 'exists';
		}
		$ed = wp_get_image_editor( $file );
		if ( is_wp_error( $ed ) ) {
			return 'error';
		}
		$r = self::save_as( $ed, $dest, 'image/webp', self::quality() );
		if ( is_wp_error( $r ) || ! is_file( $dest ) ) {
			return 'error';
		}
		// Algunos editores agregan la extensión: "foto.jpg.webp" puede quedar como "foto.jpg.webp" o "foto.jpg.webp.webp".
		if ( ! empty( $r['path'] ) && wp_normalize_path( $r['path'] ) !== wp_normalize_path( $dest ) && is_file( $r['path'] ) ) {
			@rename( $r['path'], $dest ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
		}
		clearstatcache( true, $dest );
		$o = (int) filesize( $file );
		$w = (int) filesize( $dest );
		if ( ! $w || $w >= $o ) {
			@unlink( $dest ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			// Logos e íconos PNG de pocos colores: WebP sin pérdida suele ganarle al PNG.
			if ( preg_match( '/\.png$/i', $file ) && self::lossless( $file, $dest ) ) {
				clearstatcache( true, $dest );
				$w = (int) filesize( $dest );
				if ( $w && $w < $o ) {
					return 'ok';
				}
				@unlink( $dest ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			return 'bigger';
		}
		return 'ok';
	}

	/**
	 * Guarda en otro formato con la calidad pedida (v2.11). Al cambiar de formato WordPress vuelve a su calidad de
	 * fábrica e ignora set_quality(); solo respeta el filtro.
	 *
	 * @param WP_Image_Editor $ed   Editor.
	 * @param string          $dest Destino.
	 * @param string          $mime Formato.
	 * @param int             $q    Calidad.
	 * @return array|WP_Error
	 */
	public static function save_as( $ed, $dest, $mime, $q ) {
		$f = function () use ( $q ) {
			return (int) $q;
		};
		add_filter( 'wp_editor_set_quality', $f, 99999 );
		$ed->set_quality( $q );
		$r = $ed->save( $dest, $mime );
		remove_filter( 'wp_editor_set_quality', $f, 99999 );
		return $r;
	}

	/**
	 * WebP sin pérdida (Imagick o GD con PHP 8.1+).
	 *
	 * @param string $file PNG.
	 * @param string $dest Destino.
	 * @return bool
	 */
	public static function lossless( $file, $dest ) {
		try {
			if ( class_exists( 'Imagick' ) && in_array( 'WEBP', \Imagick::queryFormats( 'WEBP' ), true ) ) {
				$im = new \Imagick( $file );
				$im->setImageFormat( 'webp' );
				$im->setOption( 'webp:lossless', 'true' );
				$im->setOption( 'webp:method', '6' );
				$ok = $im->writeImage( $dest );
				$im->clear();
				return (bool) $ok && is_file( $dest );
			}
			if ( function_exists( 'imagewebp' ) && defined( 'IMG_WEBP_LOSSLESS' ) && function_exists( 'imagecreatefrompng' ) ) {
				$img = @imagecreatefrompng( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( ! $img ) {
					return false;
				}
				if ( ! imageistruecolor( $img ) ) {
					imagepalettetotruecolor( $img );
				}
				imagealphablending( $img, false );
				imagesavealpha( $img, true );
				$ok = imagewebp( $img, $dest, IMG_WEBP_LOSSLESS ); // phpcs:ignore PHPCompatibility.Constants.NewConstants.img_webp_losslessFound -- Arriba se comprueba que exista (PHP 8.1).
				imagedestroy( $img );
				return (bool) $ok && is_file( $dest );
			}
		} catch ( \Throwable $e ) {
			return false;
		}
		return false;
	}

	/**
	 * IDs de imágenes JPG/PNG a partir de un ID.
	 *
	 * @param int $after Último ID procesado.
	 * @param int $limit Cantidad.
	 * @return int[]
	 */
	public static function ids( $after, $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ('image/jpeg','image/png') AND ID > %d ORDER BY ID ASC LIMIT %d", $after, $limit ) ) );
	}

	/**
	 * Cantidad total de imágenes.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ('image/jpeg','image/png')" );
	}

	/**
	 * Empieza (o retoma) la conversión.
	 *
	 * @param bool $restart Empezar de cero.
	 * @return array|WP_Error
	 */
	public static function start( $restart = false ) {
		if ( ! self::supported() ) {
			return new WP_Error( 'opro_webp', __( 'Tu servidor no puede generar WebP (falta soporte en GD o Imagick). Pedile al hosting que lo active.', 'optimizador-pro' ) );
		}
		$s = self::state();
		if ( $restart || $s['finished'] || (int) $s['quality'] !== self::quality() ) {
			$s = array_merge(
				$s,
				array(
					'last_id'  => 0,
					'done'     => 0,
					'files'    => 0,
					'skipped'  => 0,
					'errors'   => 0,
					'orig'     => 0,
					'webp'     => 0,
					'finished' => 0,
					'quality'  => self::quality(),
				)
			);
		}
		$s['total'] = self::count();
		self::save( $s );
		return array(
			'total' => $s['total'],
			'done'  => $s['done'],
		);
	}

	/**
	 * Procesa imágenes durante unos segundos.
	 *
	 * @return array
	 */
	public static function batch() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$s     = self::state();
		$until = microtime( true ) + self::SECONDS;
		if ( ! empty( $s['current'] ) ) {
			// El pedido anterior se cortó con esta imagen (memoria o tiempo): se saltea.
			$s['last_id'] = (int) $s['current'];
			$s['errors']++;
			$s['done']++;
			$s['current'] = 0;
		}
		$ids = self::ids( (int) $s['last_id'], 30 );
		foreach ( $ids as $id ) {
			$s['current'] = $id;
			self::save( $s );
			foreach ( self::files_of( $id ) as $f ) {
				$dim = @getimagesize( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( $dim && $dim[0] * $dim[1] > 30000000 ) {
					$s['skipped']++; // Más de 30 megapíxeles: el hosting se quedaría sin memoria.
					continue;
				}
				$r = self::convert_file( $f );
				if ( 'ok' === $r || 'exists' === $r ) {
					$s['files']++;
					$s['orig'] += (int) filesize( $f );
					$s['webp'] += (int) filesize( $f . '.webp' );
				} elseif ( 'bigger' === $r ) {
					$s['skipped']++;
				} else {
					$s['errors']++;
				}
			}
			$s['last_id'] = $id;
			$s['current'] = 0;
			$s['done']++;
			if ( microtime( true ) > $until ) {
				break;
			}
		}
		if ( ! $ids || count( $ids ) < 30 && end( $ids ) === (int) $s['last_id'] ) {
			$more = (bool) self::ids( (int) $s['last_id'], 1 );
			if ( ! $more ) {
				$s['finished'] = time();
			}
		}
		self::save( $s );
		return array(
			'done'     => (int) $s['done'],
			'total'    => (int) $s['total'],
			'finished' => (bool) $s['finished'],
		);
	}

	/**
	 * Reglas de .htaccess en la carpeta uploads.
	 *
	 * @return string[]
	 */
	public static function rules() {
		$avif = ! empty( OPRO_AVIF::state()['on'] );
		return array_merge(
			array( '<IfModule mod_rewrite.c>', 'RewriteEngine On' ),
			// v2.11: primero AVIF (si el navegador la acepta y la copia existe).
			$avif ? array(
				'RewriteCond %{HTTP_ACCEPT} image/avif',
				'RewriteCond %{REQUEST_FILENAME}.avif -f',
				'RewriteRule \.(jpe?g|png)$ %{REQUEST_URI}.avif [NC,T=image/avif,E=opro_webp:1,L]',
			) : array(),
			array(
			'RewriteCond %{HTTP_ACCEPT} image/webp',
			'RewriteCond %{REQUEST_FILENAME}.webp -f',
			'RewriteRule \.(jpe?g|png)$ %{REQUEST_URI}.webp [NC,T=image/webp,E=opro_webp:1,L]',
			'</IfModule>',
			'<IfModule mod_headers.c>',
			'<FilesMatch "\.(jpe?g|png|webp|avif)$">',
			'Header append Vary Accept',
			'</FilesMatch>',
			'</IfModule>',
			'<IfModule mod_mime.c>',
			'AddType image/webp .webp',
			'AddType image/avif .avif',
			'</IfModule>',
			)
		);
	}

	/**
	 * Escribe o quita las reglas.
	 *
	 * @param bool $on Activar.
	 * @return bool
	 */
	private static function set_rules( $on ) {
		list( $dir ) = self::uploads();
		$file = $dir . '.htaccess';
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		if ( ! $on ) {
			if ( ! file_exists( $file ) ) {
				return true;
			}
			$c = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$n = preg_replace( '/(\r?\n)?# BEGIN ' . preg_quote( self::MARKER, '/' ) . '\r?\n[\s\S]*?# END ' . preg_quote( self::MARKER, '/' ) . '(\r?\n)?/', "\n", $c );
			if ( null !== $n && $n !== $c ) {
				return false !== file_put_contents( $file, ltrim( $n ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
			return true;
		}
		return (bool) insert_with_markers( $file, self::MARKER, self::rules() );
	}

	/**
	 * Vuelve a escribir las reglas (cambió lo que se entrega).
	 *
	 * @return bool
	 */
	public static function refresh_rules() {
		return 'server' === self::state()['mode'] ? self::set_rules( true ) : true;
	}

	/**
	 * Una imagen ya convertida, para probar la entrega.
	 *
	 * @param string $ext Copia que tiene que existir (.webp o .avif).
	 * @return string URL o ''.
	 */
	public static function sample_url( $ext = '.webp' ) {
		list( $dir, $url ) = self::uploads();
		foreach ( self::ids( 0, 200 ) as $id ) {
			foreach ( self::files_of( $id ) as $f ) {
				if ( is_file( $f . $ext ) ) {
					return $url . ltrim( substr( $f, strlen( $dir ) ), '/' );
				}
			}
		}
		return '';
	}

	/**
	 * Activa la entrega: prueba las reglas del servidor y, si no funcionan, usa la reescritura del HTML.
	 *
	 * @return array|WP_Error
	 */
	public static function enable() {
		$sample = self::sample_url();
		if ( ! $sample ) {
			return new WP_Error( 'opro_webp', __( 'Todavía no hay imágenes convertidas: primero convertí la biblioteca.', 'optimizador-pro' ) );
		}
		$mode = 'html';
		if ( self::set_rules( true ) ) {
			$res = wp_remote_get(
				add_query_arg( 'opro_webp_test', time(), $sample ),
				array(
					'timeout'   => 10,
					'sslverify' => false,
					'headers'   => array( 'Accept' => 'image/webp,image/*,*/*;q=0.8' ),
				)
			);
			$type = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_header( $res, 'content-type' );
			if ( false !== stripos( $type, 'image/webp' ) ) {
				$mode = 'server';
			} else {
				self::set_rules( false );
			}
		}
		$s            = self::state();
		$s['mode']    = $mode;
		$s['rules_v'] = self::RULES_V;
		self::save( $s );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return array( 'mode' => $mode );
	}

	/**
	 * Deja de entregar WebP (las copias quedan, por si se vuelve a activar).
	 *
	 * @return array
	 */
	public static function disable() {
		self::set_rules( false );
		$s         = self::state();
		$s['mode'] = '';
		self::save( $s );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return array( 'mode' => '' );
	}

	/**
	 * Borra copias WebP durante unos segundos (para "Volver a los originales").
	 *
	 * @param int $after Último ID.
	 * @return array
	 */
	public static function purge_batch( $after ) {
		if ( 0 === (int) $after ) {
			self::disable();
		}
		$until = microtime( true ) + self::SECONDS;
		$last  = (int) $after;
		$ids   = self::ids( $last, 50 );
		foreach ( $ids as $id ) {
			foreach ( self::files_of( $id ) as $f ) {
				if ( is_file( $f . '.webp' ) ) {
					@unlink( $f . '.webp' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
				}
			}
			$last = $id;
			if ( microtime( true ) > $until ) {
				break;
			}
		}
		$more = (bool) self::ids( $last, 1 );
		if ( ! $more ) {
			delete_option( self::OPTION );
		}
		return array(
			'after'    => $last,
			'finished' => ! $more,
		);
	}

	/* =====================================================================
	 * En funcionamiento
	 * ================================================================== */

	/**
	 * Hooks (solo si la entrega está activa).
	 */
	public static function init() {
		$s = self::state();
		if ( ! $s['mode'] ) {
			return;
		}
		// Actualiza las reglas del servidor cuando cambian en una versión nueva del plugin.
		if ( 'server' === $s['mode'] && is_admin() && (int) ( isset( $s['rules_v'] ) ? $s['rules_v'] : 1 ) < self::RULES_V ) {
			add_action( 'admin_init', array( __CLASS__, 'upgrade_rules' ) );
		}
		// Las imágenes nuevas se convierten al subirlas.
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'on_upload' ), 99, 2 );
		add_action( 'delete_attachment', array( __CLASS__, 'on_delete' ) );
	}

	/**
	 * ¿Reescribir el HTML? (cuando el servidor no permite las reglas, por ejemplo Nginx).
	 *
	 * @return bool
	 */
	public static function html_mode() {
		$s = self::state();
		return 'html' === $s['mode'];
	}

	/**
	 * Convierte una imagen recién subida.
	 *
	 * @param array $meta Metadatos.
	 * @param int   $id   Adjunto.
	 * @return array
	 */
	public static function on_upload( $meta, $id ) {
		if ( self::supported() && in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) ) {
			// Los tamaños todavía no están en la base: se leen de los metadatos recibidos.
			$file  = wp_normalize_path( (string) get_attached_file( $id, true ) );
			$dir   = trailingslashit( dirname( $file ) );
			$files = array( $file );
			foreach ( (array) ( isset( $meta['sizes'] ) ? $meta['sizes'] : array() ) as $sz ) {
				if ( ! empty( $sz['file'] ) ) {
					$files[] = $dir . $sz['file'];
				}
			}
			if ( ! empty( $meta['original_image'] ) ) {
				$files[] = $dir . $meta['original_image'];
			}
			foreach ( array_unique( $files ) as $f ) {
				if ( preg_match( '/\.(jpe?g|png)$/i', $f ) && is_file( $f ) ) {
					self::convert_file( $f );
				}
			}
			OPRO_AVIF::queue( $id ); // v2.11.
		}
		return $meta;
	}

	/**
	 * Borra las copias WebP al borrar la imagen.
	 *
	 * @param int $id Adjunto.
	 */
	public static function on_delete( $id ) {
		OPRO_AVIF::delete_copies( $id );
		foreach ( self::files_of( $id ) as $f ) {
			if ( is_file( $f . '.webp' ) ) {
				@unlink( $f . '.webp' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
	}

	/**
	 * Reescribe las URLs de imágenes de uploads que tienen copia WebP (modo HTML).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function rewrite( $html ) {
		list( $dir, $url ) = self::uploads();
		$base = preg_replace( '#^https?:#', '', untrailingslashit( $url ) );
		$re   = '#((?:https?:)?' . preg_quote( $base, '#' ) . ')(/[^"\'\s<>()?]+?\.(?:jpe?g|png))(?=[\s"\'<>)?,])#i';
		$seen = array();
		return preg_replace_callback(
			$re,
			function ( $m ) use ( $dir, &$seen ) {
				$rel = $m[2];
				if ( ! isset( $seen[ $rel ] ) ) {
					$path         = $dir . ltrim( rawurldecode( $rel ), '/' );
					$seen[ $rel ] = false === strpos( $rel, '..' ) && is_file( $path . '.webp' );
				}
				return $seen[ $rel ] ? $m[1] . $rel . '.webp' : $m[0];
			},
			$html
		);
	}

	/**
	 * Reescribe las reglas con la versión actual.
	 */
	public static function upgrade_rules() {
		if ( self::set_rules( true ) ) {
			$s            = self::state();
			$s['rules_v'] = self::RULES_V;
			self::save( $s );
		}
	}

	/**
	 * Quita las reglas al desinstalar.
	 */
	public static function uninstall() {
		self::set_rules( false );
	}
}
