<?php
/**
 * Actualizaciones con red de seguridad (v2.13).
 *
 * Antes de actualizar guarda la base y la carpeta del plugin o tema, y mira cómo responden varias páginas.
 * Después las vuelve a mirar: si algo se rompió, repone la carpeta anterior. Todo pasa en el mismo pedido, porque
 * si el plugin nuevo rompe el sitio, un pedido posterior también fallaría.
 *
 * Si el proceso se corta en el medio, un archivo temporal en mu-plugins repone la carpeta en la visita siguiente,
 * antes de que cargue el plugin roto.
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Actualizar, revisar y volver atrás.
 */
class OPRO_Safeup {

	const OPTION = 'opro_safeup';
	const JOB    = 'opro_safeup_job';
	const LIVE   = 'opro_safeup_live';
	const LOG    = 'opro_safeup_log';
	const SEEN   = 'opro_safeup_seen';

	/**
	 * Días que se guarda la versión anterior.
	 */
	const KEEP_DAYS = 14;

	/**
	 * Ajustes.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'auto' => 0, // Actualizar solo, de noche.
				'wait' => 2, // Días de espera antes de instalar una versión nueva (menos si corrige una falla de seguridad).
				'by'   => 0,
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * Guarda los ajustes.
	 *
	 * @param array $in Datos.
	 */
	public static function save( $in ) {
		$c = self::config();
		if ( isset( $in['auto'] ) ) {
			$c['auto'] = $in['auto'] ? 1 : 0;
		}
		if ( isset( $in['wait'] ) ) {
			$c['wait'] = max( 0, min( 14, absint( $in['wait'] ) ) );
		}
		update_option( self::OPTION, $c, true );
	}

	/**
	 * ¿Se puede actualizar en este sitio?
	 *
	 * @return true|WP_Error
	 */
	public static function can_run() {
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			return new WP_Error( 'opro_su', __( 'DISALLOW_FILE_MODS está activo en wp-config.php: actualizalo desde el hosting.', 'optimizador-pro' ) );
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'opro_su', __( 'El servidor no tiene la extensión zip de PHP, que hace falta para guardar la versión anterior. Pedísela al hosting.', 'optimizador-pro' ) );
		}
		if ( ! function_exists( 'get_filesystem_method' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( 'direct' !== get_filesystem_method( array(), WP_PLUGIN_DIR ) ) {
			return new WP_Error( 'opro_su', __( 'WordPress no puede escribir directamente en la carpeta de plugins (pide datos de FTP): así no se puede volver atrás solo.', 'optimizador-pro' ) );
		}
		return true;
	}

	/* =====================================================================
	 * Qué hay para actualizar
	 * ================================================================== */

	/**
	 * Actualizaciones disponibles de plugins y temas (sin este plugin, que tiene su propio control por firma).
	 *
	 * @return array clave => [ type, id, slug, name, from, to, vuln, skip, since ]
	 */
	public static function available() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$vu = array();
		foreach ( (array) ( OPRO_Guard::vulns()['items'] ?? array() ) as $it ) {
			$vu[ $it['type'] . ':' . $it['slug'] ] = true;
		}
		$seen = get_option( self::SEEN, array() );
		$seen = is_array( $seen ) ? $seen : array();
		$now  = array();
		$out  = array();
		$pl   = OPRO_Updates::raw( 'update_plugins' );
		$all  = get_plugins();
		foreach ( (array) ( is_object( $pl ) && ! empty( $pl->response ) ? $pl->response : array() ) as $file => $u ) {
			$slug = dirname( $file );
			if ( ! isset( $all[ $file ] ) || '.' === $slug || plugin_basename( OPRO_FILE ) === $file || empty( $u->new_version ) || empty( $u->package ) ) {
				continue; // Sin paquete (premium sin licencia) WordPress tampoco puede.
			}
			$out[ 'plugin:' . $file ] = array(
				'type' => 'plugin',
				'id'   => $file,
				'slug' => $slug,
				'name' => wp_strip_all_tags( $all[ $file ]['Name'] ),
				'from' => $all[ $file ]['Version'],
				'to'   => (string) $u->new_version,
			);
		}
		$th = OPRO_Updates::raw( 'update_themes' );
		foreach ( (array) ( is_object( $th ) && ! empty( $th->response ) ? $th->response : array() ) as $slug => $u ) {
			$t = wp_get_theme( $slug );
			if ( ! $t->exists() || empty( $u['new_version'] ) || empty( $u['package'] ) ) {
				continue;
			}
			$out[ 'theme:' . $slug ] = array(
				'type' => 'theme',
				'id'   => (string) $slug,
				'slug' => (string) $slug,
				'name' => wp_strip_all_tags( $t->get( 'Name' ) ),
				'from' => (string) $t->get( 'Version' ),
				'to'   => (string) $u['new_version'],
			);
		}
		foreach ( $out as $k => $it ) {
			$sk                 = $k . '@' . $it['to'];
			$now[ $sk ]         = isset( $seen[ $sk ] ) ? $seen[ $sk ] : array( 'since' => time(), 'bad' => 0 );
			$out[ $k ]['since'] = (int) $now[ $sk ]['since'];
			$out[ $k ]['bad']   = ! empty( $now[ $sk ]['bad'] );
			$out[ $k ]['vuln']  = isset( $vu[ $it['type'] . ':' . $it['slug'] ] );
			$out[ $k ]['rule']  = OPRO_Updates::rule( $k );
		}
		foreach ( $seen as $sk => $v ) { // Las que rompieron el sitio se recuerdan aunque ya no se ofrezcan.
			if ( ! isset( $now[ $sk ] ) && ! empty( $v['bad'] ) && time() - (int) $v['since'] < 180 * DAY_IN_SECONDS ) {
				$now[ $sk ] = $v;
			}
		}
		if ( $now !== $seen ) {
			update_option( self::SEEN, $now, false );
		}
		return $out;
	}

	/* =====================================================================
	 * Revisión del sitio
	 * ================================================================== */

	/**
	 * Páginas que se miran antes y después.
	 *
	 * @return array nombre => dirección
	 */
	private static function urls() {
		$u = array(
			__( 'la portada', 'optimizador-pro' )              => home_url( '/' ),
			__( 'la pantalla de ingreso', 'optimizador-pro' )  => wp_login_url(),
			__( 'la API de WordPress', 'optimizador-pro' )     => rest_url( 'wp/v2/types' ),
		);
		$ids = array();
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout' ) as $p ) {
				$ids[] = (int) wc_get_page_id( $p );
			}
			$ids = array_merge( $ids, get_posts( array( 'post_type' => 'product', 'numberposts' => 1, 'fields' => 'ids' ) ) );
		}
		// Las últimas páginas tocadas y una entrada: suelen usar los complementos del constructor.
		$ids = array_merge( $ids, get_posts( array( 'post_type' => 'page', 'numberposts' => 5, 'orderby' => 'modified', 'exclude' => array_filter( $ids ), 'fields' => 'ids' ) ), get_posts( array( 'numberposts' => 1, 'fields' => 'ids' ) ) );
		foreach ( array_unique( array_filter( $ids, function ( $i ) { return $i > 0; } ) ) as $id ) {
			if ( count( $u ) >= 12 ) {
				break;
			}
			$l = get_permalink( $id );
			if ( $l && ! in_array( $l, $u, true ) ) {
				$u[ '"' . wp_strip_all_tags( get_the_title( $id ) ) . '"' ] = $l;
			}
		}
		if ( ! wp_doing_cron() && is_user_logged_in() ) {
			$u[ __( 'el panel', 'optimizador-pro' ) ] = admin_url( 'plugins.php' );
		}
		return $u;
	}

	/**
	 * Foto del sitio.
	 *
	 * @param array $urls Páginas.
	 * @return array nombre => [ code, fatal, end, len ]; 'fp' de la portada.
	 */
	private static function snapshot( $urls ) {
		$out = array( 'pages' => array(), 'fp' => null );
		foreach ( $urls as $name => $url ) {
			$args = array(
				'timeout'     => 20,
				'redirection' => 3,
				'sslverify'   => false,
				'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 OptimizadorPro-Check',
			);
			if ( 0 === strpos( $url, admin_url() ) ) {
				$args['cookies'] = array();
				foreach ( $_COOKIE as $k => $v ) { // Solo la sesión de quien está actualizando, contra su propio sitio.
					if ( is_string( $v ) && 0 === strpos( $k, 'wordpress' ) ) {
						$args['cookies'][] = new WP_Http_Cookie( array( 'name' => $k, 'value' => wp_unslash( $v ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
					}
				}
			}
			$u = add_query_arg( 'opro_check', time(), $url );
			$r = wp_remote_get( $u, $args );
			if ( is_wp_error( $r ) || 503 === (int) wp_remote_retrieve_response_code( $r ) ) {
				sleep( 3 ); // Un corte pasajero (o el modo mantenimiento) no alcanza para volver atrás.
				$r = wp_remote_get( $u, $args );
			}
			if ( is_wp_error( $r ) ) {
				$out['pages'][ $name ] = null;
				continue;
			}
			$b = (string) wp_remote_retrieve_body( $r );
			if ( OPRO_Assist::is_challenge( $b ) ) {
				$out['pages'][ $name ] = null;
				continue;
			}
			$code                  = (int) wp_remote_retrieve_response_code( $r );
			$out['pages'][ $name ] = array(
				'code'  => $code,
				'fatal' => $code >= 500 || (bool) preg_match( '/<b>(Fatal|Parse) error<\/b>|There has been a critical error|Ha habido un error crítico/i', $b ),
				'end'   => false !== stripos( $b, '</html>' ),
				'len'   => strlen( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $b ) ) ),
			);
			if ( home_url( '/' ) === $url && 200 === $code ) {
				$out['fp'] = OPRO_Assist::fingerprint( $b );
			}
		}
		return $out;
	}

	/**
	 * Foto del sitio para comparar después (v2.16, actualización de WordPress).
	 *
	 * @return array
	 */
	public static function photo() {
		$u = self::urls();
		return array( $u, self::snapshot( $u ) );
	}

	/**
	 * Qué se rompió desde una foto.
	 *
	 * @param array $p Foto de photo().
	 * @return string[]|null null si el sitio no se puede revisar a sí mismo.
	 */
	public static function compare( $p ) {
		if ( ini_get( 'opcache.enable' ) ) {
			sleep( 3 );
		}
		return self::seen( $p[1] ) ? self::broken( $p[1], self::snapshot( $p[0] ) ) : null;
	}

	/**
	 * Anota en el historial algo sin copia propia (WordPress).
	 *
	 * @param string $name Nombre.
	 * @param string $from Versión anterior.
	 * @param string $to   Versión nueva.
	 * @param string $st   Resultado.
	 * @param array  $p    Problemas.
	 */
	public static function note( $name, $from, $to, $st, $p ) {
		self::log( array( 'zip' => $name . time(), 'type' => 'core', 'id' => 'core', 'slug' => 'core', 'name' => $name, 'from' => $from, 'to' => $to ), $st, $p );
	}

	/**
	 * ¿Se pudo mirar al menos la portada?
	 *
	 * @param array $s Foto.
	 * @return bool
	 */
	private static function seen( $s ) {
		$p = reset( $s['pages'] );
		return is_array( $p );
	}

	/**
	 * Lo que se rompió entre dos fotos.
	 *
	 * @param array $a Antes.
	 * @param array $b Después.
	 * @return string[]
	 */
	public static function broken( $a, $b ) {
		$out = array();
		foreach ( $a['pages'] as $name => $x ) {
			$y = isset( $b['pages'][ $name ] ) ? $b['pages'][ $name ] : null;
			if ( ! $x || $x['fatal'] ) {
				continue; // Antes ya no andaba o no se pudo mirar: no es culpa de la actualización.
			}
			if ( ! $y ) {
				/* translators: %s: page */
				$out[] = sprintf( __( '%s dejó de responder.', 'optimizador-pro' ), $name );
			} elseif ( $y['fatal'] ) {
				/* translators: 1: page, 2: code */
				$out[] = sprintf( __( '%1$s da error (%2$d).', 'optimizador-pro' ), $name, $y['code'] );
			} elseif ( $x['code'] < 400 && $y['code'] >= 400 ) {
				/* translators: 1: page, 2: code */
				$out[] = sprintf( __( '%1$s antes abría y ahora responde %2$d.', 'optimizador-pro' ), $name, $y['code'] );
			} elseif ( $x['end'] && ! $y['end'] ) {
				/* translators: %s: page */
				$out[] = sprintf( __( '%s se corta antes de terminar.', 'optimizador-pro' ), $name );
			} elseif ( $x['len'] > 400 && $y['len'] < $x['len'] * 0.4 ) {
				/* translators: %s: page */
				$out[] = sprintf( __( '%s perdió más de la mitad del texto.', 'optimizador-pro' ), $name );
			}
		}
		if ( $a['fp'] && $b['fp'] ) {
			$guard  = get_option( 'opro_trk_guard' );
			$in_gtm = is_array( $guard ) ? (array) $guard['ga_in_gtm'] : array();
			foreach ( array( 'ga4', 'gtm' ) as $k ) {
				foreach ( array_diff( $a['fp'][ $k ], $b['fp'][ $k ] ) as $id ) {
					if ( 'ga4' === $k && $b['fp']['gtm'] && in_array( $id, $in_gtm, true ) ) {
						continue;
					}
					/* translators: %s: id */
					$out[] = sprintf( __( 'la medición %s dejó de cargar.', 'optimizador-pro' ), $id );
				}
			}
		}
		return $out;
	}

	/* =====================================================================
	 * Guardar y reponer la carpeta
	 * ================================================================== */

	/**
	 * Carpeta del plugin o tema.
	 *
	 * @param string $type plugin|theme.
	 * @param string $slug Carpeta.
	 * @return string Sin barra final.
	 */
	private static function folder( $type, $slug ) {
		return untrailingslashit( wp_normalize_path( 'theme' === $type ? get_theme_root( $slug ) : WP_PLUGIN_DIR ) ) . '/' . $slug;
	}

	/**
	 * Guarda una carpeta en un zip de la carpeta privada.
	 *
	 * @param string $src  Carpeta.
	 * @param string $slug Nombre.
	 * @return string|WP_Error Ruta del zip.
	 */
	private static function keep( $src, $slug ) {
		$dir = OPRO_Security::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$dir .= 'versiones/';
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'opro_su', __( 'No se pudo crear la carpeta para guardar la versión anterior.', 'optimizador-pro' ) );
		}
		if ( ! is_file( $dir . 'index.php' ) ) {
			@file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		foreach ( (array) glob( $dir . '*.zip' ) as $old ) {
			if ( filemtime( $old ) < time() - self::KEEP_DAYS * DAY_IN_SECONDS ) {
				wp_delete_file( $old );
			}
		}
		$path = $dir . sanitize_file_name( $slug ) . '-' . gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 12, false, false ) ) . '.zip';
		$zip  = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::EXCL ) ) {
			return new WP_Error( 'opro_su', __( 'No se pudo guardar la versión anterior (permisos o disco lleno).', 'optimizador-pro' ) );
		}
		$n  = 0;
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $src, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $it as $f ) {
			$rel = substr( wp_normalize_path( $f->getPathname() ), strlen( $src ) + 1 );
			if ( $f->isDir() ) {
				$zip->addEmptyDir( $slug . '/' . $rel );
			} elseif ( $zip->addFile( $f->getPathname(), $slug . '/' . $rel ) ) {
				$n++;
			} else {
				$n = -1;
				break;
			}
		}
		if ( ! $zip->close() || $n < 1 ) {
			wp_delete_file( $path );
			return new WP_Error( 'opro_su', __( 'No se pudo guardar la versión anterior completa: no se cambió nada.', 'optimizador-pro' ) );
		}
		// Se comprueba que se pueda leer: una copia que no abre no sirve de red.
		$t = new ZipArchive();
		if ( true !== $t->open( $path, ZipArchive::CHECKCONS ) || $t->numFiles < $n ) {
			wp_delete_file( $path );
			return new WP_Error( 'opro_su', __( 'La copia de la versión anterior no se pudo leer: no se cambió nada.', 'optimizador-pro' ) );
		}
		$t->close();
		return $path;
	}

	/**
	 * Repone una carpeta guardada. Solo usa PHP: también corre desde el rescate, antes de que cargue WordPress entero.
	 *
	 * @param string $zip  Copia.
	 * @param string $dest Carpeta destino.
	 * @return true|WP_Error
	 */
	private static function put_back( $zip, $dest ) {
		$slug = basename( $dest );
		$tmp  = dirname( $dest ) . '/.opro-' . $slug . '-' . substr( md5( uniqid( '', true ) ), 0, 8 );
		$z    = new ZipArchive();
		if ( true !== $z->open( $zip ) || ! $z->extractTo( $tmp ) || ! is_dir( $tmp . '/' . $slug ) ) {
			self::rrmdir( $tmp );
			return new WP_Error( 'opro_su', __( 'No se pudo abrir la versión guardada.', 'optimizador-pro' ) );
		}
		$z->close();
		// phpcs:disable WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_dir( $dest ) && ! @rename( $dest, $tmp . '/nueva' ) ) {
			self::rrmdir( $tmp );
			return new WP_Error( 'opro_su', __( 'No se pudo apartar la versión nueva (permisos).', 'optimizador-pro' ) );
		}
		if ( ! @rename( $tmp . '/' . $slug, $dest ) ) {
			@rename( $tmp . '/nueva', $dest );
			self::rrmdir( $tmp );
			return new WP_Error( 'opro_su', __( 'No se pudo reponer la versión anterior (permisos).', 'optimizador-pro' ) );
		}
		// phpcs:enable
		self::rrmdir( $tmp );
		self::fresh( $dest );
		return true;
	}

	/**
	 * Avisa a OPcache que los archivos cambiaron.
	 *
	 * @param string $dir Carpeta.
	 */
	private static function fresh( $dir ) {
		clearstatcache();
		if ( ! function_exists( 'opcache_invalidate' ) || ! ini_get( 'opcache.enable' ) || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
			if ( 'php' === strtolower( $f->getExtension() ) ) {
				@opcache_invalidate( $f->getPathname(), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
	}

	/**
	 * Borra una carpeta temporal propia.
	 *
	 * @param string $dir Carpeta.
	 */
	private static function rrmdir( $dir ) {
		if ( false === strpos( basename( $dir ), '.opro-' ) || ! is_dir( $dir ) ) {
			return;
		}
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $f ) {
			$f->isDir() && ! $f->isLink() ? @rmdir( $f->getPathname() ) : @unlink( $f->getPathname() );
		}
		@rmdir( $dir );
		// phpcs:enable
	}

	/* =====================================================================
	 * Rescate si el proceso se corta
	 * ================================================================== */

	/**
	 * Archivo temporal de rescate.
	 *
	 * @return string
	 */
	private static function mu_file() {
		return untrailingslashit( WPMU_PLUGIN_DIR ) . '/opro-rescate.php';
	}

	/**
	 * Marca que empieza una actualización y deja listo el rescate.
	 *
	 * @param array $live Datos.
	 */
	private static function arm( $live ) {
		update_option( self::LIVE, $live, true );
		if ( is_dir( WPMU_PLUGIN_DIR ) || wp_mkdir_p( WPMU_PLUGIN_DIR ) ) {
			$php = "<?php\n// Optimizador Pro: rescate temporal mientras se actualiza un plugin o tema. Se borra solo al terminar.\n"
				. "defined( 'ABSPATH' ) || exit;\n\$opro_f = " . var_export( wp_normalize_path( __FILE__ ), true ) . ";\n" // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
				. "if ( is_file( \$opro_f ) ) {\n\trequire_once \$opro_f;\n\tOPRO_Safeup::rescue();\n}\n";
			@file_put_contents( self::mu_file(), $php, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		static $hooked = false;
		if ( ! $hooked ) {
			$hooked = true;
			register_shutdown_function( array( __CLASS__, 'rescue' ), true );
		}
	}

	/**
	 * Termina la marca y borra el rescate.
	 */
	private static function disarm() {
		delete_option( self::LIVE );
		if ( is_file( self::mu_file() ) ) {
			@unlink( self::mu_file() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
		}
	}

	/**
	 * Repone la carpeta si una actualización quedó cortada.
	 *
	 * @param bool $now Sin esperar (el propio proceso está terminando).
	 */
	public static function rescue( $now = false ) {
		$l = get_option( self::LIVE );
		if ( ! is_array( $l ) || empty( $l['zip'] ) ) {
			if ( ! $now ) {
				self::disarm(); // Quedó el archivo sin trabajo pendiente.
			}
			return;
		}
		if ( true !== $now && time() - (int) $l['time'] < 8 * MINUTE_IN_SECONDS ) {
			return; // Todavía puede estar trabajando.
		}
		delete_option( self::LIVE ); // Primero, para que dos visitas juntas no repongan a la vez.
		$r = is_file( $l['zip'] ) ? self::put_back( $l['zip'], $l['dir'] ) : new WP_Error( 'opro_su', 'zip' );
		self::disarm();
		if ( ! empty( $l['active'] ) && ! is_wp_error( $r ) ) {
			// WordPress lo saca de la lista mientras lo actualiza: si se cortó ahí, queda desactivado.
			$ap = get_option( 'active_plugins', array() );
			if ( is_array( $ap ) && 'plugin' === $l['type'] && ! in_array( $l['id'], $ap, true ) && ! is_multisite() ) {
				$ap[] = $l['id'];
				sort( $ap );
				update_option( 'active_plugins', $ap );
			}
		}
		self::log(
			$l,
			is_wp_error( $r ) ? 'error' : 'rolled',
			array( is_wp_error( $r ) ? __( 'La actualización se cortó y no se pudo reponer la versión anterior. Revisá el sitio.', 'optimizador-pro' ) : __( 'La actualización se cortó antes de terminar y se repuso la versión anterior.', 'optimizador-pro' ) )
		);
	}

	/* =====================================================================
	 * Una actualización
	 * ================================================================== */

	/**
	 * Actualiza un plugin o tema con red.
	 *
	 * @param array  $it      Ítem de available().
	 * @param string $package Paquete propio (reinstalar el original); vacío: la versión nueva.
	 * @param bool   $strict  Si no se puede mirar el sitio, no actualizar (automáticas).
	 * @return array|WP_Error [ status: ok|rolled|warn, problems, to ]
	 */
	public static function one( $it, $package = '', $strict = false ) {
		$can = self::can_run();
		if ( is_wp_error( $can ) ) {
			return $can;
		}
		$live = get_option( self::LIVE );
		if ( is_array( $live ) && time() - (int) $live['time'] < 8 * MINUTE_IN_SECONDS ) {
			return new WP_Error( 'opro_su', __( 'Hay otra actualización en curso. Esperá unos minutos.', 'optimizador-pro' ) );
		}
		$dir = self::folder( $it['type'], $it['slug'] );
		if ( ! preg_match( '/^[A-Za-z0-9._-]+$/', $it['slug'] ) || ! is_dir( $dir ) || is_link( $dir ) || plugin_basename( OPRO_FILE ) === $it['id'] ) {
			return new WP_Error( 'opro_su', __( 'Ese componente no se puede actualizar con red.', 'optimizador-pro' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 420 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		ignore_user_abort( true );
		foreach ( array( 'plugin', 'file', 'misc', 'theme', 'class-wp-upgrader', 'update' ) as $f ) {
			require_once ABSPATH . 'wp-admin/includes/' . $f . '.php';
		}
		$room = OPRO_Space::room( 40 );
		if ( is_wp_error( $room ) ) {
			return $room; // v2.17: con el disco lleno, una actualización queda por la mitad.
		}
		$urls   = self::urls();
		$before = self::snapshot( $urls );
		$seen   = self::seen( $before );
		if ( $strict && ! $seen ) {
			return new WP_Error( 'opro_su', __( 'El hosting no deja que el sitio se revise a sí mismo: sin esa revisión no se actualiza solo.', 'optimizador-pro' ) );
		}
		$zip = self::keep( $dir, $it['slug'] );
		if ( is_wp_error( $zip ) ) {
			return $zip;
		}
		$active = 'plugin' === $it['type'] ? is_plugin_active( $it['id'] ) : ( get_stylesheet() === $it['slug'] || get_template() === $it['slug'] );
		$net    = 'plugin' === $it['type'] && is_multisite() && is_plugin_active_for_network( $it['id'] );
		$row    = array_merge( $it, array( 'zip' => $zip, 'dir' => $dir, 'active' => $active, 'time' => time() ) );
		self::arm( $row );

		$skin = new Automatic_Upgrader_Skin();
		if ( 'theme' === $it['type'] ) {
			$up  = new Theme_Upgrader( $skin );
			$res = $package ? $up->install( $package, array( 'overwrite_package' => true ) ) : $up->bulk_upgrade( array( $it['id'] ) );
		} else {
			$up  = new Plugin_Upgrader( $skin );
			$res = $package ? $up->install( $package, array( 'overwrite_package' => true ) ) : $up->bulk_upgrade( array( $it['id'] ) );
		}
		$one = is_array( $res ) && array_key_exists( $it['id'], $res ) ? $res[ $it['id'] ] : $res;
		if ( is_wp_error( $one ) || ! $one ) {
			$msgs = array_filter( array_map( 'wp_strip_all_tags', (array) $skin->get_upgrade_messages() ) );
			$err  = is_wp_error( $one ) ? $one->get_error_message() : ( $msgs ? end( $msgs ) : __( 'WordPress no pudo instalar el paquete.', 'optimizador-pro' ) );
			$back = self::put_back( $zip, $dir ); // Pudo quedar a medio copiar.
			self::after_change( $it, $active, $net );
			self::disarm();
			/* translators: %s: error */
			$p = array( sprintf( __( 'No se pudo instalar: %s', 'optimizador-pro' ), $err ) );
			if ( is_wp_error( $back ) ) {
				$p[] = $back->get_error_message();
			}
			self::log( $row, 'error', $p );
			return new WP_Error( 'opro_su', implode( ' ', $p ) );
		}
		self::after_change( $it, $active, $net );
		self::fresh( $dir );
		if ( ini_get( 'opcache.enable' ) ) {
			sleep( 3 ); // OPcache revisa los archivos cada 2 segundos.
		}
		$after = self::snapshot( $urls );
		$bad   = $seen ? self::broken( $before, $after ) : array();
		if ( $bad ) {
			$back = self::put_back( $zip, $dir );
			self::after_change( $it, $active, $net );
			self::disarm();
			if ( is_wp_error( $back ) ) {
				array_unshift( $bad, __( 'ATENCIÓN: no se pudo volver a la versión anterior.', 'optimizador-pro' ) . ' ' . $back->get_error_message() );
				self::log( $row, 'error', $bad );
				return new WP_Error( 'opro_su', implode( ' ', $bad ) );
			}
			if ( ini_get( 'opcache.enable' ) ) {
				sleep( 3 );
			}
			// ¿Volver atrás alcanzó? Si la versión nueva cambió la base, puede que no.
			$still = self::broken( $before, self::snapshot( $urls ) );
			if ( $still ) {
				$bad[] = __( 'Después de volver atrás sigue habiendo un problema: hay una copia de la base de datos hecha justo antes.', 'optimizador-pro' );
			}
			self::mark_bad( $it );
			self::log( $row, $still ? 'error' : 'rolled', $bad );
			return array( 'status' => 'rolled', 'problems' => $bad, 'to' => $it['from'] );
		}
		self::disarm();
		$st = $seen ? 'ok' : 'warn';
		self::log( $row, $st, $seen ? array() : array( __( 'El hosting no deja que el sitio se revise a sí mismo: mirá las páginas principales en una ventana de incógnito.', 'optimizador-pro' ) ) );
		if ( 'plugin' === $it['type'] || 'theme' === $it['type'] ) {
			self::clear_vuln( $it );
		}
		return array( 'status' => $st, 'problems' => array(), 'to' => $it['to'] );
	}

	/**
	 * Deja todo en orden después de cambiar los archivos.
	 *
	 * @param array $it     Ítem.
	 * @param bool  $active Estaba activo.
	 * @param bool  $net    Activo en toda la red.
	 */
	private static function after_change( $it, $active, $net ) {
		if ( 'theme' === $it['type'] ) {
			wp_clean_themes_cache();
		} else {
			wp_clean_plugins_cache();
			if ( $active && ! is_plugin_active( $it['id'] ) ) {
				activate_plugin( $it['id'], '', $net, true );
			}
		}
		OPRO_Monitor::note_update();
		OPRO_Cache::purge_all();
		delete_transient( 'opro_home_html' );
	}

	/**
	 * Recuerda que esa versión rompió el sitio: las automáticas no la vuelven a intentar.
	 *
	 * @param array $it Ítem.
	 */
	private static function mark_bad( $it ) {
		$s = get_option( self::SEEN, array() );
		$s = is_array( $s ) ? $s : array();
		$s[ $it['type'] . ':' . $it['id'] . '@' . $it['to'] ] = array( 'since' => time(), 'bad' => 1 );
		update_option( self::SEEN, $s, false );
	}

	/**
	 * Saca de la lista de vulnerabilidades lo que se acaba de actualizar (la próxima revisión lo confirma).
	 *
	 * @param array $it Ítem.
	 */
	private static function clear_vuln( $it ) {
		$v = OPRO_Guard::vulns();
		if ( ! $v || $it['from'] === $it['to'] ) {
			return;
		}
		$v['items'] = array_values(
			array_filter(
				$v['items'],
				function ( $x ) use ( $it ) {
					return $x['slug'] !== $it['slug'] || $x['type'] !== $it['type'];
				}
			)
		);
		update_option( OPRO_Guard::VULNS, $v, false );
	}

	/**
	 * Anota el resultado.
	 *
	 * @param array  $row Datos.
	 * @param string $st  ok|warn|rolled|error.
	 * @param array  $p   Problemas.
	 */
	private static function log( $row, $st, $p ) {
		$l = get_option( self::LOG, array() );
		$l = is_array( $l ) ? $l : array();
		array_unshift(
			$l,
			array(
				'id'     => substr( md5( $row['zip'] ), 0, 12 ),
				'time'   => time(),
				'type'   => $row['type'],
				'file'   => $row['id'],
				'slug'   => $row['slug'],
				'name'   => $row['name'],
				'from'   => $row['from'],
				'to'     => $row['to'],
				'status' => $st,
				'p'      => $p,
				'zip'    => basename( $row['zip'] ),
			)
		);
		update_option( self::LOG, array_slice( $l, 0, 40 ), false );
	}

	/**
	 * Historial.
	 *
	 * @return array
	 */
	public static function entries() {
		$l = get_option( self::LOG, array() );
		return is_array( $l ) ? $l : array();
	}

	/**
	 * Zip guardado de una entrada, o '' si ya no está.
	 *
	 * @param array $e Entrada.
	 * @return string
	 */
	public static function kept( $e ) {
		if ( 'core' === $e['type'] ) {
			return '';
		}
		// Solo si sigue instalada la versión que puso esa actualización.
		$dir = self::folder( $e['type'], $e['slug'] );
		$f   = $dir . '/' . ( 'theme' === $e['type'] ? 'style.css' : basename( $e['file'] ) );
		$v   = is_file( $f ) ? get_file_data( $f, array( 'v' => 'Version' ) ) : array( 'v' => '' );
		if ( '' === $v['v'] || $v['v'] !== $e['to'] ) {
			return '';
		}
		$dir = OPRO_Security::storage_dir();
		$f   = is_wp_error( $dir ) ? '' : $dir . 'versiones/' . basename( (string) $e['zip'] );
		return $f && is_file( $f ) ? $f : '';
	}

	/**
	 * Vuelve a mano a la versión guardada.
	 *
	 * @param string $id Entrada.
	 * @return string|WP_Error
	 */
	public static function back( $id ) {
		$can = self::can_run();
		if ( is_wp_error( $can ) ) {
			return $can;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$l = self::entries();
		foreach ( $l as $i => $e ) {
			if ( $e['id'] !== $id || ! in_array( $e['status'], array( 'ok', 'warn' ), true ) ) {
				continue;
			}
			$zip = self::kept( $e );
			if ( ! $zip ) {
				return new WP_Error( 'opro_su', __( 'No se puede volver: la versión guardada ya se borró (dura 14 días) o el componente cambió después.', 'optimizador-pro' ) );
			}
			$it     = array( 'type' => $e['type'], 'id' => $e['file'], 'slug' => $e['slug'], 'from' => $e['from'], 'to' => $e['to'] );
			$active = 'plugin' === $e['type'] && is_plugin_active( $e['file'] );
			$r      = self::put_back( $zip, self::folder( $e['type'], $e['slug'] ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			self::after_change( $it, $active, false );
			self::mark_bad( $it );
			$l[ $i ]['status'] = 'back';
			update_option( self::LOG, $l, false );
			/* translators: 1: name, 2: version */
			return sprintf( __( '%1$s volvió a la versión %2$s. La base de datos no se tocó.', 'optimizador-pro' ), $e['name'], $e['from'] );
		}
		return new WP_Error( 'opro_su', __( 'Esa entrada ya no está.', 'optimizador-pro' ) );
	}

	/* =====================================================================
	 * Varias seguidas, desde el panel
	 * ================================================================== */

	/**
	 * Empieza una tanda.
	 *
	 * @param string $key Clave, o vacío para todas.
	 * @return array|WP_Error
	 */
	public static function start( $key ) {
		$can = self::can_run();
		if ( is_wp_error( $can ) ) {
			return $can;
		}
		$av = self::available();
		$q  = '' === $key ? array_keys( array_filter( $av, function ( $x ) { return ! $x['bad'] && 'freeze' !== $x['rule']; } ) ) : ( isset( $av[ $key ] ) ? array( $key ) : array() );
		if ( 'core' === $key && OPRO_Updates::core_offer() ) {
			$q = array( 'core' );
		}
		if ( ! $q ) {
			return new WP_Error( 'opro_su', __( 'No hay nada para actualizar.', 'optimizador-pro' ) );
		}
		if ( OPRO_Backup::job() ) {
			return new WP_Error( 'opro_su', __( 'Hay una copia de seguridad en curso: esperá a que termine.', 'optimizador-pro' ) );
		}
		$b = OPRO_Backup::start( 'db', 'manual' );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		update_option( self::JOB, array( 'time' => time(), 'q' => $q, 'i' => 0, 'db' => 0, 'res' => array() ), false );
		return array( 'msg' => __( 'Guardando la base de datos…', 'optimizador-pro' ) );
	}

	/**
	 * Un paso: primero la copia de la base, después un componente por pedido.
	 *
	 * @return array|WP_Error
	 */
	public static function step() {
		$j = get_option( self::JOB );
		if ( ! is_array( $j ) ) {
			return new WP_Error( 'opro_su', __( 'No hay una actualización en curso.', 'optimizador-pro' ) );
		}
		if ( ! $j['db'] ) {
			$r = OPRO_Backup::step();
			if ( is_wp_error( $r ) ) {
				delete_option( self::JOB );
				return $r;
			}
			if ( empty( $r['finished'] ) ) {
				if ( get_transient( 'opro_backup_lock' ) ) {
					sleep( 1 );
				}
				return array( 'msg' => __( 'Guardando la base de datos…', 'optimizador-pro' ) );
			}
			$j['db'] = 1;
			update_option( self::JOB, $j, false );
		}
		$av = self::available();
		$n  = count( $j['q'] );
		if ( $j['i'] < $n ) {
			$k = $j['q'][ $j['i'] ];
			$j['i']++;
			update_option( self::JOB, $j, false ); // Antes de empezar: si este se corta, la tanda sigue con el próximo.
			if ( isset( $av[ $k ] ) || 'core' === $k ) {
				$r          = 'core' === $k ? OPRO_Updates::core() : self::one( $av[ $k ] );
				$j['res'][] = is_wp_error( $r ) ? 'error' : $r['status'];
				update_option( self::JOB, $j, false );
			}
			if ( $j['i'] < $n ) {
				$next = isset( $av[ $j['q'][ $j['i'] ] ] ) ? $av[ $j['q'][ $j['i'] ] ]['name'] : '';
				/* translators: 1: n, 2: total, 3: name */
				return array( 'msg' => sprintf( __( 'Actualizando y revisando el sitio: %1$d de %2$d (%3$s)…', 'optimizador-pro' ), $j['i'] + 1, $n, $next ) );
			}
		}
		delete_option( self::JOB );
		$c = array_count_values( $j['res'] );
		$g = ( $c['ok'] ?? 0 ) + ( $c['warn'] ?? 0 );
		/* translators: %d: n */
		$m = $g || ! $j['res'] ? array( sprintf( _n( '%d actualizado', '%d actualizados', $g, 'optimizador-pro' ), $g ) ) : array();
		if ( ! empty( $c['rolled'] ) ) {
			/* translators: %d: n */
			$m[] = sprintf( _n( '%d rompía el sitio y volvió atrás', '%d rompían el sitio y volvieron atrás', $c['rolled'], 'optimizador-pro' ), $c['rolled'] );
		}
		if ( ! empty( $c['error'] ) ) {
			/* translators: %d: n */
			$m[] = sprintf( _n( '%d no se pudo actualizar', '%d no se pudieron actualizar', $c['error'], 'optimizador-pro' ), $c['error'] );
		}
		return array( 'done' => true, 'msg' => implode( ' · ', $m ) . '.' );
	}

	/* =====================================================================
	 * Automáticas
	 * ================================================================== */

	/**
	 * Tarea diaria: programa la primera de la noche.
	 */
	public static function daily() {
		if ( self::config()['auto'] && ! wp_next_scheduled( 'opro_safeup_next' ) ) {
			$at = self::next_time();
			if ( $at ) {
				wp_schedule_single_event( $at, 'opro_safeup_next' );
			}
		}
	}

	/**
	 * Próxima tanda, según la hora y los días elegidos (v2.16). Solo mira las próximas 24 horas: la tarea es diaria.
	 *
	 * @param int $now Momento actual.
	 * @return int 0 si en las próximas 24 horas no toca.
	 */
	public static function next_time( $now = 0 ) {
		$c   = OPRO_Updates::config();
		$now = $now ? $now : time();
		$t   = new DateTime( '@' . $now );
		$t->setTimezone( wp_timezone() );
		$t->setTime( (int) $c['hour'], 40 );
		$at = $t->getTimestamp();
		if ( $at < $now - HOUR_IN_SECONDS ) {
			$t->modify( '+1 day' );
			$at = $t->getTimestamp();
		}
		return in_array( (int) $t->format( 'N' ), $c['days'], true ) ? max( $at, $now + MINUTE_IN_SECONDS ) : 0;
	}

	/**
	 * Lo que corresponde actualizar solo: pasó la espera, o corrige una falla conocida.
	 *
	 * @return array
	 */
	public static function due() {
		$w = (int) self::config()['wait'];
		return array_filter(
			self::available(),
			function ( $x ) use ( $w ) {
				return 'on' === $x['rule'] && ! $x['bad'] && ( $x['vuln'] || time() - $x['since'] >= $w * DAY_IN_SECONDS );
			}
		);
	}

	/**
	 * Actualiza uno y programa el siguiente.
	 */
	public static function cron_next() {
		if ( ! self::config()['auto'] ) {
			return;
		}
		wp_update_plugins();
		wp_update_themes();
		$tried = get_transient( 'opro_safeup_tried' );
		$tried = is_array( $tried ) ? $tried : array();
		$due   = array_diff_key( self::due(), $tried );
		if ( ! $due ) {
			self::mail_night( $tried );
			delete_transient( 'opro_safeup_tried' );
			return;
		}
		// Una copia de la base por noche, antes de la primera.
		if ( ! $tried ) {
			$b = OPRO_Pilot::quick_db_backup();
			if ( is_wp_error( $b ) ) {
				self::tell( __( 'las actualizaciones automáticas quedaron en pausa', 'optimizador-pro' ), __( 'No se pudo copiar la base antes de actualizar, así que esta noche no se actualizó nada:', 'optimizador-pro' ) . ' ' . $b->get_error_message() );
				return;
			}
		}
		$k          = (string) key( $due );
		$tried[ $k ] = array( $due[ $k ]['name'], $due[ $k ]['from'], $due[ $k ]['to'], 'error', '' );
		set_transient( 'opro_safeup_tried', $tried, 12 * HOUR_IN_SECONDS );
		wp_schedule_single_event( time() + 90, 'opro_safeup_next' );
		$r = self::one( $due[ $k ], '', true );
		$tried[ $k ][3] = is_wp_error( $r ) ? 'error' : $r['status'];
		$tried[ $k ][4] = is_wp_error( $r ) ? $r->get_error_message() : implode( ' ', $r['problems'] );
		set_transient( 'opro_safeup_tried', $tried, 12 * HOUR_IN_SECONDS );
	}

	/**
	 * Resumen de la noche: solo si algo falló o volvió atrás.
	 *
	 * @param array $t Intentos.
	 */
	private static function mail_night( $t ) {
		$bad = array();
		$ok  = array();
		foreach ( $t as $x ) {
			$line = $x[0] . ' ' . $x[1] . ' → ' . $x[2];
			if ( in_array( $x[3], array( 'ok', 'warn' ), true ) ) {
				$ok[] = $line;
			} else {
				$bad[] = '- ' . $line . ': ' . ( 'rolled' === $x[3] ? __( 'rompía el sitio, se volvió a la versión anterior.', 'optimizador-pro' ) : __( 'no se pudo actualizar.', 'optimizador-pro' ) ) . ' ' . $x[4];
			}
		}
		if ( ! $bad ) {
			return;
		}
		$b = __( 'Esto no se pudo actualizar anoche:', 'optimizador-pro' ) . "\n\n" . implode( "\n", $bad ) . "\n\n" . __( 'El sitio sigue con la versión anterior. Si te llegó un correo de WordPress diciendo que hubo un problema técnico, es de esa prueba.', 'optimizador-pro' );
		if ( $ok ) {
			$b .= "\n\n" . __( 'Sí se actualizaron:', 'optimizador-pro' ) . ' ' . implode( ', ', $ok ) . '.';
		}
		self::tell( __( 'una actualización volvió atrás', 'optimizador-pro' ), $b );
	}

	/**
	 * Correo al administrador.
	 *
	 * @param string $title Título.
	 * @param string $body  Texto.
	 * @param string $tab   Pantalla del enlace.
	 */
	public static function tell( $title, $body, $tab = 'actualizaciones' ) {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		wp_mail( get_option( 'admin_email' ), '[' . $host . '] Optimizador Pro: ' . $title, $body . "\n\n" . admin_url( 'admin.php?page=optimizador-pro&tab=' . $tab ) . "\n" );
	}
}
