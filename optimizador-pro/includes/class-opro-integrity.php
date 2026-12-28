<?php
/**
 * Comparación automática de plugins y temas con los originales de WordPress.org (v2.13).
 *
 * Plugins: WordPress.org publica la suma de cada archivo. Temas: no las publica, así que se baja el zip original
 * de la misma versión y se compara. Corre una vez por semana, de a un componente, y avisa solo de lo nuevo.
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Integridad de plugins y temas.
 */
class OPRO_Integrity {

	const QUEUE = 'opro_integrity_q';
	const KNOWN = 'opro_integrity_ok';

	/**
	 * Temas instalados.
	 *
	 * @return array [ slug (theme:xxx), name, version ]
	 */
	public static function themes() {
		$out = array();
		foreach ( wp_get_themes() as $slug => $t ) {
			if ( preg_match( '/^[A-Za-z0-9._-]+$/', (string) $slug ) ) {
				$out[] = array(
					'slug'    => 'theme:' . $slug,
					'name'    => wp_strip_all_tags( $t->get( 'Name' ) ),
					'version' => (string) $t->get( 'Version' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Compara un tema con su zip original.
	 *
	 * @param string $slug Carpeta.
	 * @return array|WP_Error
	 */
	public static function check_theme( $slug ) {
		$t = wp_get_theme( $slug );
		if ( ! preg_match( '/^[A-Za-z0-9._-]+$/', $slug ) || ! $t->exists() ) {
			return new WP_Error( 'opro_sec', __( 'Tema no encontrado.', 'optimizador-pro' ) );
		}
		$out = array(
			'slug'     => 'theme:' . $slug,
			'name'     => wp_strip_all_tags( $t->get( 'Name' ) ),
			'version'  => (string) $t->get( 'Version' ),
			'status'   => 'ok',
			'modified' => array(),
			'unknown'  => array(),
		);
		$sums = self::theme_sums( $slug, $out['version'] );
		if ( is_wp_error( $sums ) ) {
			$out['status'] = 'opro_404' === $sums->get_error_code() ? 'unverifiable' : 'error';
			$out['note']   = $sums->get_error_message();
		} else {
			$dir = trailingslashit( wp_normalize_path( $t->get_stylesheet_directory() ) );
			foreach ( $sums as $rel => $md5 ) {
				if ( ! self::soft( $rel ) && is_file( $dir . $rel ) && md5_file( $dir . $rel ) !== $md5 ) {
					$out['modified'][] = OPRO_Security::file_info( $dir . $rel );
				}
			}
			$code = OPRO_Security::walk(
				$dir,
				function ( $p, $name ) {
					return (bool) preg_match( '/\.(php\d?|phtml|phar|inc)$/i', $name );
				},
				20000,
				true
			);
			foreach ( $code as $f ) {
				if ( ! isset( $sums[ substr( $f, strlen( $dir ) ) ] ) ) {
					$out['unknown'][] = OPRO_Security::file_info( $f );
				}
			}
			$out = self::accept( $out );
		}
		$all                  = OPRO_Security::get( 'integrity-plugins', array() );
		$all                  = is_array( $all ) ? $all : array();
		$all[ $out['slug'] ]  = $out;
		OPRO_Security::put( 'integrity-plugins', $all );
		return $out;
	}

	/**
	 * Sumas de un tema (se guardan: el zip de una versión no cambia).
	 *
	 * @param string $slug Tema.
	 * @param string $ver  Versión.
	 * @return array|WP_Error archivo => md5
	 */
	private static function theme_sums( $slug, $ver ) {
		$key = 'theme-sums-' . $slug;
		$c   = OPRO_Security::get( $key );
		if ( is_array( $c ) && isset( $c['v'], $c['f'] ) && $c['v'] === $ver ) {
			return $c['f'];
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'opro_sec', __( 'El servidor no tiene la extensión zip de PHP.', 'optimizador-pro' ) );
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$url = 'https://downloads.wordpress.org/theme/' . rawurlencode( $slug ) . '.' . rawurlencode( $ver ) . '.zip';
		$tmp = download_url( $url, 60 );
		if ( is_wp_error( $tmp ) ) {
			$d = $tmp->get_error_data();
			return 'http_404' === $tmp->get_error_code() || ( is_array( $d ) && isset( $d['code'] ) && 404 === (int) $d['code'] ) ? new WP_Error( 'opro_404', '404' ) : $tmp;
		}
		$z = new ZipArchive();
		$f = array();
		if ( true === $z->open( $tmp ) ) {
			for ( $i = 0; $i < $z->numFiles; $i++ ) {
				$n = (string) $z->getNameIndex( $i );
				if ( '/' !== substr( $n, -1 ) && 0 === strpos( $n, $slug . '/' ) ) {
					$f[ substr( $n, strlen( $slug ) + 1 ) ] = md5( (string) $z->getFromIndex( $i ) );
				}
			}
			$z->close();
		}
		wp_delete_file( $tmp );
		if ( ! $f ) {
			return new WP_Error( 'opro_sec', __( 'El zip original no se pudo leer.', 'optimizador-pro' ) );
		}
		OPRO_Security::put( $key, array( 'v' => $ver, 'f' => $f ) );
		return $f;
	}

	/**
	 * Archivos que cambian sin importar (los autores los tocan después de publicar).
	 *
	 * @param string $rel Archivo.
	 * @return bool
	 */
	public static function soft( $rel ) {
		return (bool) preg_match( '/(^|\/)(readme|changelog|license)(\.(txt|md))?$/i', $rel );
	}

	/**
	 * Saca lo que el dueño ya marcó como propio y decide el estado.
	 *
	 * @param array $r Resultado.
	 * @return array
	 */
	public static function accept( $r ) {
		$ok = get_option( self::KNOWN, array() );
		$ok = is_array( $ok ) ? $ok : array();
		foreach ( array( 'modified', 'unknown' ) as $k ) {
			$r[ $k ] = array_values(
				array_filter(
					$r[ $k ],
					function ( $f ) use ( $ok ) {
						return ! isset( $ok[ $f['path'] ] ) || md5_file( OPRO_Security::abs( $f['path'] ) ) !== $ok[ $f['path'] ];
					}
				)
			);
		}
		if ( $r['modified'] || $r['unknown'] ) {
			$r['status'] = 'changed';
		}
		$r['modified'] = array_slice( $r['modified'], 0, 50 );
		$r['unknown']  = array_slice( $r['unknown'], 0, 50 );
		return $r;
	}

	/**
	 * Un componente, sea plugin o tema.
	 *
	 * @param string $slug Carpeta, con "theme:" adelante si es un tema.
	 * @return array|WP_Error
	 */
	public static function check( $slug ) {
		return 0 === strpos( $slug, 'theme:' ) ? self::check_theme( substr( $slug, 6 ) ) : OPRO_Security::check_plugin( $slug );
	}

	/**
	 * "Lo cambié yo": no vuelve a avisar mientras esos archivos sigan igual.
	 *
	 * @param string $slug Componente.
	 * @return true|WP_Error
	 */
	public static function mark_ok( $slug ) {
		$all = OPRO_Security::get( 'integrity-plugins', array() );
		if ( ! isset( $all[ $slug ] ) ) {
			return new WP_Error( 'opro_sec', __( 'Volvé a verificar la integridad primero.', 'optimizador-pro' ) );
		}
		$ok = get_option( self::KNOWN, array() );
		$ok = is_array( $ok ) ? $ok : array();
		foreach ( array_merge( $all[ $slug ]['modified'], $all[ $slug ]['unknown'] ) as $f ) {
			$p = OPRO_Security::abs( $f['path'] );
			if ( is_string( $p ) && is_file( $p ) ) {
				$ok[ $f['path'] ] = md5_file( $p );
			}
		}
		update_option( self::KNOWN, array_slice( $ok, -500, null, true ), false );
		$r = self::check( $slug );
		OPRO_Security::finish_plugins();
		return is_wp_error( $r ) ? $r : true;
	}

	/**
	 * Reemplaza un plugin o tema por el original de la misma versión, con la red de seguridad.
	 *
	 * @param string $slug Componente.
	 * @return string|WP_Error
	 */
	public static function repair( $slug ) {
		$all = OPRO_Security::get( 'integrity-plugins', array() );
		if ( ! isset( $all[ $slug ] ) || 'changed' !== $all[ $slug ]['status'] ) {
			return new WP_Error( 'opro_sec', __( 'Volvé a verificar la integridad primero.', 'optimizador-pro' ) );
		}
		$theme = 0 === strpos( $slug, 'theme:' );
		$name  = $theme ? substr( $slug, 6 ) : $slug;
		$file  = $name;
		if ( ! $theme ) {
			foreach ( OPRO_Security::plugin_list() as $p ) {
				if ( $p['slug'] === $slug ) {
					$file = $p['file'];
				}
			}
		}
		$ver = $all[ $slug ]['version'];
		$r   = OPRO_Safeup::one(
			array(
				'type' => $theme ? 'theme' : 'plugin',
				'id'   => $file,
				'slug' => $name,
				'name' => $all[ $slug ]['name'],
				'from' => $ver,
				'to'   => $ver,
			),
			'https://downloads.wordpress.org/' . ( $theme ? 'theme/' : 'plugin/' ) . rawurlencode( $name ) . '.' . rawurlencode( $ver ) . '.zip'
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( 'rolled' === $r['status'] ) {
			return new WP_Error( 'opro_sec', __( 'Con el original el sitio se rompía y se dejó como estaba:', 'optimizador-pro' ) . ' ' . implode( ' ', $r['problems'] ) );
		}
		$c = self::check( $slug );
		OPRO_Security::finish_plugins();
		if ( is_wp_error( $c ) || 'ok' !== $c['status'] ) {
			return new WP_Error( 'opro_sec', __( 'Se reinstaló, pero sigue sin coincidir con el original. Puede haber algo que lo vuelve a modificar: corré el escáner.', 'optimizador-pro' ) );
		}
		/* translators: 1: name, 2: version */
		return sprintf( __( '%1$s %2$s quedó igual al original. La versión alterada se guarda 14 días para investigar.', 'optimizador-pro' ), $all[ $slug ]['name'], $ver );
	}

	/* =====================================================================
	 * Revisión semanal
	 * ================================================================== */

	/**
	 * Tarea diaria: empieza la revisión si pasó una semana (con el Vigilante semanal encendido).
	 */
	public static function daily() {
		$st = OPRO_Security::state();
		if ( ! OPRO_Settings::on( 'watchdog' ) || get_option( self::QUEUE ) || time() - (int) ( $st['integrity_auto'] ?? 0 ) < 6 * DAY_IN_SECONDS ) {
			if ( get_option( self::QUEUE ) && ! wp_next_scheduled( 'opro_integrity_step' ) ) {
				wp_schedule_single_event( time() + 60, 'opro_integrity_step' );
			}
			return;
		}
		OPRO_Security::set_state( array( 'integrity_auto' => time() ) );
		$q = wp_list_pluck( array_merge( OPRO_Security::plugin_list(), self::themes() ), 'slug' );
		// Lo desinstalado sale de la lista.
		$all = OPRO_Security::get( 'integrity-plugins', array() );
		OPRO_Security::put( 'integrity-plugins', array_intersect_key( is_array( $all ) ? $all : array(), array_flip( $q ) ) );
		update_option( self::QUEUE, $q, false );
		wp_schedule_single_event( time() + 60, 'opro_integrity_step' );
	}

	/**
	 * Avanza hasta 20 segundos.
	 */
	public static function step() {
		$q = get_option( self::QUEUE );
		if ( ! is_array( $q ) ) {
			return;
		}
		$end = microtime( true ) + 20;
		while ( $q && microtime( true ) < $end ) {
			$s = array_shift( $q );
			update_option( self::QUEUE, $q, false ); // Antes: si uno corta el proceso, la próxima sigue con el siguiente.
			self::check( $s );
		}
		if ( $q ) {
			wp_schedule_single_event( time() + 60, 'opro_integrity_step' );
			return;
		}
		delete_option( self::QUEUE );
		OPRO_Security::finish_plugins();
		self::report();
	}

	/**
	 * Avisa de lo que no se había avisado.
	 */
	private static function report() {
		$told = get_option( 'opro_integrity_told', array() );
		$told = is_array( $told ) ? $told : array();
		$new  = array();
		$now  = array();
		foreach ( (array) OPRO_Security::get( 'integrity-plugins', array() ) as $c ) {
			if ( 'changed' !== $c['status'] ) {
				continue;
			}
			$files = array_merge( $c['modified'], $c['unknown'] );
			$sig   = md5( (string) wp_json_encode( $files ) );
			$now[ $c['slug'] ] = $sig;
			if ( ! isset( $told[ $c['slug'] ] ) || $told[ $c['slug'] ] !== $sig ) {
				$new[] = '- ' . $c['name'] . ' ' . $c['version'] . ': ' . implode( ', ', array_slice( wp_list_pluck( $files, 'path' ), 0, 5 ) ) . ( count( $files ) > 5 ? '…' : '' );
			}
		}
		update_option( 'opro_integrity_told', $now, false );
		if ( $new ) {
			OPRO_Safeup::tell(
				__( 'hay archivos distintos a los originales', 'optimizador-pro' ),
				__( 'Estos plugins o temas no coinciden con los que publica WordPress.org:', 'optimizador-pro' ) . "\n\n" . implode( "\n", $new ) . "\n\n" . __( 'Si los modificó alguien de tu equipo, marcalos como propios en Seguridad → Integridad. Si no, puede ser código agregado en un ataque: desde ahí mismo podés reponer el original con un clic.', 'optimizador-pro' ),
				'seguridad'
			);
		}
	}

	/* =====================================================================
	 * Puntos ciegos del escáner
	 * ================================================================== */

	/**
	 * Lo que el escáner no lee con sus firmas: sus propios archivos (tienen las firmas como texto) y la carpeta privada.
	 *
	 * @return array Hallazgos con el formato del escáner.
	 */
	public static function blind_spots() {
		$out = array();
		$add = function ( $path, $sev, $why ) use ( &$out ) {
			$i     = OPRO_Security::file_info( $path );
			$out[] = array(
				'path'    => $i['path'],
				'abs'     => wp_normalize_path( $path ),
				'sev'     => $sev,
				'reasons' => array( $why ),
				'size'    => $i['size'],
				'mtime'   => $i['mtime'],
				'md5'     => md5_file( $path ),
				'snippet' => '',
			);
		};
		// 1) El propio plugin contra su lista firmada.
		$json = is_file( OPRO_DIR . 'firma.json' ) ? (string) file_get_contents( OPRO_DIR . 'firma.json' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$m    = json_decode( $json, true );
		if ( ! is_array( $m ) || empty( $m['files'] ) || OPRO_VERSION !== ( $m['version'] ?? '' ) ) {
			$add( OPRO_FILE, 'alto', __( 'Optimizador Pro no trae su lista firmada de archivos (o es de otra versión): reinstalalo desde la versión oficial', 'optimizador-pro' ) );
		} else {
			if ( ! OPRO_Updater::signed( $json, is_file( OPRO_DIR . 'firma.sig' ) ? (string) file_get_contents( OPRO_DIR . 'firma.sig' ) : '' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$add( OPRO_DIR . 'firma.json', 'critico', __( 'La lista de archivos de Optimizador Pro no tiene la firma original: el plugin pudo ser alterado', 'optimizador-pro' ) );
			}
			$base = wp_normalize_path( OPRO_DIR );
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
				$p   = wp_normalize_path( $f->getPathname() );
				$rel = substr( $p, strlen( $base ) );
				if ( ! $f->isFile() || in_array( $rel, array( 'firma.json', 'firma.sig' ), true ) || ! preg_match( '/\.(php\d?|phtml|phar|inc|js)$/i', $rel ) ) {
					continue;
				}
				if ( ! isset( $m['files'][ $rel ] ) ) {
					$add( $p, 'critico', __( 'Archivo agregado dentro de Optimizador Pro (no es del plugin)', 'optimizador-pro' ) );
				} elseif ( hash_file( 'sha256', $p ) !== $m['files'][ $rel ] ) {
					$add( $p, 'critico', __( 'Archivo de Optimizador Pro distinto al original firmado', 'optimizador-pro' ) );
				}
			}
		}
		// 2) La carpeta privada: todo lo ejecutable tiene que empezar cortando la ejecución.
		$dir = OPRO_Security::storage_dir();
		if ( ! is_wp_error( $dir ) ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
				if ( ! $f->isFile() || ! preg_match( '/\.(php\d?|phtml|phar|inc|pht|phps)$/i', $f->getFilename() ) ) {
					continue;
				}
				$head = (string) file_get_contents( $f->getPathname(), false, null, 0, 200 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( 0 === strpos( $head, '<?php exit; ?>' ) || ( 'index.php' === $f->getFilename() && $f->getSize() < 60 && preg_match( '#^<\?php\s*(// Silence is golden\.?)?\s*$#', $head ) ) ) {
					continue;
				}
				$add( $f->getPathname(), 'critico', __( 'Archivo PHP ajeno dentro de la carpeta privada del plugin', 'optimizador-pro' ) );
			}
		}
		return $out;
	}
}
