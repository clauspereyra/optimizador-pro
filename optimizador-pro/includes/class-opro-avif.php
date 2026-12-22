<?php
/**
 * Imágenes en AVIF, con la WebP como respaldo.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Crea "foto.jpg.avif" al lado de cada imagen. Solo la entrega el servidor (.htaccess), que mira qué acepta
 * cada navegador: AVIF, si no WebP, si no el original. Los originales no se tocan.
 */
class OPRO_AVIF {

	const OPTION  = 'opro_avif';
	const SECONDS = 10;
	const QUALITY = 50;       // Medido: misma similitud (SSIM) que una WebP de calidad 82, con la mitad de peso.
	const MAX_PX  = 6500000;  // Más grande tarda demasiado en un hosting compartido.

	/**
	 * Estado.
	 *
	 * @return array
	 */
	public static function state() {
		$s = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'on'       => 0,
				'last_id'  => 0,
				'total'    => 0,
				'done'     => 0,
				'files'    => 0,
				'skipped'  => 0,
				'errors'   => 0,
				'base'     => 0, // Lo que pesaban antes (WebP u original).
				'avif'     => 0,
				'finished' => 0,
				'current'  => '',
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
		update_option( self::OPTION, $s, false );
	}

	/**
	 * ¿El servidor puede generar AVIF?
	 *
	 * @return bool
	 */
	public static function supported() {
		if ( ! function_exists( 'wp_image_editor_supports' ) || ! wp_image_editor_supports( array( 'mime_type' => 'image/avif' ) ) ) {
			return false;
		}
		// Muchos hostings anuncian AVIF pero solo saben leerla: se prueba crear una de verdad (una vez por semana).
		$ok = get_transient( 'opro_avif_ok' );
		if ( false === $ok ) {
			$ok = self::try_encode() ? 'si' : 'no';
			set_transient( 'opro_avif_ok', $ok, 'si' === $ok ? WEEK_IN_SECONDS : HOUR_IN_SECONDS );
		}
		return 'si' === $ok;
	}

	/**
	 * Crea una AVIF chica de prueba.
	 *
	 * @return bool
	 */
	private static function try_encode() {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagepng' ) ) {
			return false;
		}
		$png = trailingslashit( get_temp_dir() ) . 'opro-avif-' . wp_generate_password( 12, false ) . '.png';
		$img = imagecreatetruecolor( 64, 64 );
		imagefilledrectangle( $img, 8, 8, 40, 40, 0xCC5522 );
		$made = imagepng( $img, $png );
		imagedestroy( $img );
		if ( ! $made ) {
			return false;
		}
		$ed  = wp_get_image_editor( $png );
		$r   = is_wp_error( $ed ) ? $ed : $ed->save( $png . '.avif', 'image/avif' );
		$out = is_wp_error( $r ) || empty( $r['path'] ) ? '' : $r['path'];
		$ok  = '' !== $out && is_file( $out ) && 'ftyp' === substr( (string) file_get_contents( $out, false, null, 0, 12 ), 4, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		foreach ( array_filter( array( $png, $png . '.avif', $out ) ) as $f ) {
			if ( is_file( $f ) ) {
				wp_delete_file( $f );
			}
		}
		return $ok;
	}

	/**
	 * Por qué no se puede usar acá ('' = se puede).
	 *
	 * @return string
	 */
	public static function why_not() {
		if ( ! self::supported() ) {
			return __( 'Tu servidor no puede generar AVIF (hace falta WordPress 6.5 y soporte de AVIF en GD o Imagick). Las WebP siguen funcionando igual.', 'optimizador-pro' );
		}
		$w = OPRO_WebP::state();
		if ( 'server' !== $w['mode'] ) {
			return 'html' === $w['mode']
				? __( 'Tu servidor no acepta reglas .htaccess, así que no puede elegir el formato según el navegador. Se sigue usando WebP.', 'optimizador-pro' )
				: __( 'Primero activá las WebP (arriba): son el respaldo para los navegadores que no leen AVIF.', 'optimizador-pro' );
		}
		if ( isset( $_SERVER['HTTP_CF_RAY'] ) || OPRO_Antispam::via_cloudflare() ) {
			return __( 'El sitio pasa por Cloudflare, que guarda una sola versión de cada imagen: WhatsApp o un navegador viejo podrían recibir una AVIF que no saben mostrar. Se sigue usando WebP.', 'optimizador-pro' );
		}
		return '';
	}

	/**
	 * Empieza o retoma la conversión.
	 *
	 * @param bool $restart De cero.
	 * @return array|WP_Error
	 */
	public static function start( $restart = false ) {
		$no = self::why_not();
		if ( '' !== $no ) {
			return new WP_Error( 'opro_avif', $no );
		}
		$s = self::state();
		if ( $restart || $s['finished'] ) {
			$s = array_merge( $s, array_fill_keys( array( 'last_id', 'done', 'files', 'skipped', 'errors', 'base', 'avif', 'finished' ), 0 ), array( 'current' => '' ) );
		}
		$s['total'] = OPRO_WebP::count();
		self::save( $s );
		return array(
			'done' => false,
			'msg'  => __( 'Creando las AVIF (tarda más que las WebP; podés seguir después)…', 'optimizador-pro' ),
		);
	}

	/**
	 * Archivos que se entregan a los visitantes: el principal y sus tamaños (no la foto original gigante).
	 *
	 * @param int $id Adjunto.
	 * @return string[]
	 */
	private static function files_of( $id ) {
		$files = OPRO_WebP::files_of( $id );
		$orig  = wp_get_original_image_path( $id );
		$main  = get_attached_file( $id, true );
		if ( $orig && $main && wp_normalize_path( $orig ) !== wp_normalize_path( $main ) ) {
			$files = array_diff( $files, array( wp_normalize_path( $orig ) ) );
		}
		return array_values( $files );
	}

	/**
	 * Convierte un archivo. Se descarta si no le gana a la WebP (o al original).
	 *
	 * @param string $file Archivo.
	 * @return string ok|exists|skip|error
	 */
	public static function convert_file( $file ) {
		$dest = $file . '.avif';
		if ( is_file( $dest ) && filemtime( $dest ) >= filemtime( $file ) ) {
			return 'exists';
		}
		$dim = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $dim || $dim[0] * $dim[1] > self::MAX_PX ) {
			return 'skip';
		}
		$ed = wp_get_image_editor( $file );
		if ( is_wp_error( $ed ) ) {
			return 'error';
		}
		$r = OPRO_WebP::save_as( $ed, $dest, 'image/avif', self::QUALITY );
		if ( is_wp_error( $r ) ) {
			return 'error';
		}
		if ( ! empty( $r['path'] ) && wp_normalize_path( $r['path'] ) !== wp_normalize_path( $dest ) && is_file( $r['path'] ) ) {
			@rename( $r['path'], $dest ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
		}
		clearstatcache( true, $dest );
		$a = is_file( $dest ) ? (int) filesize( $dest ) : 0;
		if ( ! $a || $a >= self::served( $file ) ) {
			wp_delete_file( $dest );
			return $a ? 'skip' : 'error';
		}
		return 'ok';
	}

	/**
	 * Peso de lo que se entrega sin AVIF.
	 *
	 * @param string $file Archivo.
	 * @return int
	 */
	private static function served( $file ) {
		return (int) filesize( is_file( $file . '.webp' ) ? $file . '.webp' : $file );
	}

	/**
	 * Convierte durante unos segundos. Puede cortar en el medio de una imagen con muchos tamaños y seguir después.
	 *
	 * @return array|WP_Error
	 */
	public static function step() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$s     = self::state();
		$until = microtime( true ) + self::SECONDS;
		$bad   = $s['current']; // Archivo con el que se cortó el pedido anterior (memoria o tiempo): se saltea.
		$ids   = OPRO_WebP::ids( (int) $s['last_id'], 20 );
		foreach ( $ids as $id ) {
			foreach ( self::files_of( $id ) as $f ) {
				if ( '' !== $bad && $bad === $f ) {
					$bad          = '';
					$s['current'] = '';
					$s['errors']++;
					$s['bad'][] = md5( $f );
					self::save( $s );
					continue;
				}
				if ( is_file( $f . '.avif' ) || in_array( md5( $f ), (array) ( $s['bad'] ?? array() ), true ) ) {
					continue; // Se cuentan todas juntas al terminar la imagen.
				}
				if ( in_array( md5( $f ), (array) ( $s['skip'] ?? array() ), true ) ) {
					continue;
				}
				$s['current'] = $f;
				self::save( $s );
				$r            = self::convert_file( $f );
				$s['current'] = '';
				if ( 'skip' === $r ) {
					$s['skipped']++;
					$s['skip'][] = md5( $f );
				} elseif ( 'error' === $r ) {
					$s['errors']++;
					$s['bad'][] = md5( $f );
				}
				if ( microtime( true ) > $until ) {
					self::save( $s );
					return self::progress( $s );
				}
			}
			foreach ( self::files_of( $id ) as $f ) {
				if ( is_file( $f . '.avif' ) ) {
					$s['files']++;
					$s['base'] += self::served( $f );
					$s['avif'] += (int) filesize( $f . '.avif' );
				}
			}
			$s['last_id'] = $id;
			$s['skip']    = array();
			$s['bad']     = array();
			$s['done']++;
			if ( microtime( true ) > $until ) {
				break;
			}
		}
		if ( ! OPRO_WebP::ids( (int) $s['last_id'], 1 ) ) {
			$s['finished'] = time();
			self::save( $s );
			$r = self::enable();
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			return array(
				'done' => true,
				'msg'  => __( 'Listo: el sitio ya entrega AVIF, con WebP de respaldo.', 'optimizador-pro' ),
			);
		}
		self::save( $s );
		return self::progress( $s );
	}

	/**
	 * Avance.
	 *
	 * @param array $s Estado.
	 * @return array
	 */
	private static function progress( $s ) {
		return array(
			'done' => false,
			/* translators: 1: done, 2: total */
			'msg'  => sprintf( __( 'AVIF: %1$d de %2$d imágenes…', 'optimizador-pro' ), $s['done'], $s['total'] ),
		);
	}

	/**
	 * Empieza a entregarlas y comprueba que el servidor respete lo que acepta cada navegador.
	 *
	 * @return true|WP_Error
	 */
	public static function enable() {
		$no = self::why_not();
		if ( '' !== $no ) {
			return new WP_Error( 'opro_avif', $no );
		}
		$sample = OPRO_WebP::sample_url( '.avif' );
		if ( '' === $sample ) {
			return new WP_Error( 'opro_avif', __( 'Ninguna imagen quedó más liviana en AVIF que en WebP: se siguen usando las WebP.', 'optimizador-pro' ) );
		}
		self::set_on( 1 );
		if ( ! OPRO_WebP::refresh_rules() || 'image/avif' !== self::type_of( $sample, 'image/avif,image/webp,*/*;q=0.8' ) || 'image/avif' === self::type_of( $sample, 'image/webp,*/*;q=0.8' ) ) {
			self::disable();
			return new WP_Error( 'opro_avif', __( 'El servidor no entregó bien las AVIF en la prueba, así que quedaron apagadas y se siguen usando las WebP.', 'optimizador-pro' ) );
		}
		return true;
	}

	/**
	 * Deja de entregarlas (las copias quedan).
	 */
	public static function disable() {
		self::set_on( 0 );
		OPRO_WebP::refresh_rules();
	}

	/**
	 * Interruptor.
	 *
	 * @param int $on 1|0.
	 */
	private static function set_on( $on ) {
		$s       = self::state();
		$s['on'] = $on;
		self::save( $s );
	}

	/**
	 * Tipo que entrega el servidor para un "Accept".
	 *
	 * @param string $url    Imagen.
	 * @param string $accept Encabezado.
	 * @return string
	 */
	private static function type_of( $url, $accept ) {
		$r = wp_remote_get(
			add_query_arg( 'opro_avif_test', wp_rand(), $url ),
			array(
				'timeout'   => 10,
				'sslverify' => false,
				'headers'   => array( 'Accept' => $accept ),
			)
		);
		return is_wp_error( $r ) ? '' : strtolower( trim( (string) strtok( (string) wp_remote_retrieve_header( $r, 'content-type' ), ';' ) ) );
	}

	/**
	 * Borra las copias AVIF por tandas.
	 *
	 * @return array
	 */
	public static function purge_step() {
		$s     = self::state();
		$until = microtime( true ) + self::SECONDS;
		$ids   = OPRO_WebP::ids( (int) $s['last_id'], 100 );
		foreach ( $ids as $id ) {
			self::delete_copies( $id );
			$s['last_id'] = $id;
			if ( microtime( true ) > $until ) {
				break;
			}
		}
		if ( ! OPRO_WebP::ids( (int) $s['last_id'], 1 ) ) {
			delete_option( self::OPTION );
			return array(
				'done' => true,
				'msg'  => __( 'Copias AVIF borradas. El sitio usa las WebP.', 'optimizador-pro' ),
			);
		}
		self::save( $s );
		return array(
			'done' => false,
			'msg'  => __( 'Borrando las AVIF…', 'optimizador-pro' ),
		);
	}

	/**
	 * Prepara el borrado.
	 *
	 * @return array
	 */
	public static function purge_start() {
		self::disable();
		$s            = self::state();
		$s['last_id'] = 0;
		self::save( $s );
		return array(
			'done' => false,
			'msg'  => __( 'Borrando las AVIF…', 'optimizador-pro' ),
		);
	}

	/**
	 * Borra las copias de una imagen.
	 *
	 * @param int $id Adjunto.
	 */
	public static function delete_copies( $id ) {
		foreach ( OPRO_WebP::files_of( $id ) as $f ) {
			if ( is_file( $f . '.avif' ) ) {
				wp_delete_file( $f . '.avif' );
			}
		}
	}

	/**
	 * Imagen recién subida: se convierte en segundo plano para no demorar la subida.
	 *
	 * @param int $id Adjunto.
	 */
	public static function queue( $id ) {
		if ( ! empty( self::state()['on'] ) && ! wp_next_scheduled( 'opro_avif_one', array( (int) $id ) ) ) {
			wp_schedule_single_event( time() + 20, 'opro_avif_one', array( (int) $id ) );
		}
	}

	/**
	 * Convierte una imagen (tarea programada).
	 *
	 * @param int $id Adjunto.
	 */
	public static function one( $id ) {
		if ( empty( self::state()['on'] ) || ! self::supported() || ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) ) {
			return;
		}
		foreach ( self::files_of( $id ) as $f ) {
			self::convert_file( $f );
		}
	}
}
