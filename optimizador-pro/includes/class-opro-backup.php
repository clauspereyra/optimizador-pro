<?php
/**
 * Copias de seguridad por lotes (pensadas para hosting compartido): base de datos diaria y archivos semanales.
 *
 * Cada paso dura unos segundos y se encadena por WP-Cron o desde el panel, para no llegar al límite de tiempo.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Copias de seguridad.
 */
class OPRO_Backup {

	const CFG  = 'opro_backup_cfg';
	const LIST = 'opro_backups';
	const JOB  = 'opro_backup_job';
	const STEP = 'opro_backup_step';

	/**
	 * Configuración.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::CFG, array() );
		return array_merge(
			array(
				'db_daily'        => 0,
				'files_weekly'    => 0,
				'weekday'         => 0, // Domingo.
				'keep_db'         => 7,
				'keep_files'      => 2,
				'include_plugins' => 1,
				'email_db'        => 0,
				'lean'            => 0, // v2.17: con la copia completa ya afuera, no guardar la de acá.
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * Guarda la configuración.
	 *
	 * @param array $in Datos.
	 * @return array
	 */
	public static function save_config( $in ) {
		$c = self::config();
		foreach ( array( 'db_daily', 'files_weekly', 'include_plugins', 'email_db', 'lean' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$c[ $k ] = $in[ $k ] ? 1 : 0;
			}
		}
		if ( isset( $in['weekday'] ) ) {
			$c['weekday'] = min( 6, absint( $in['weekday'] ) );
		}
		if ( isset( $in['keep_db'] ) ) {
			$c['keep_db'] = max( 1, min( 30, absint( $in['keep_db'] ) ) );
		}
		if ( isset( $in['keep_files'] ) ) {
			$c['keep_files'] = max( 1, min( 5, absint( $in['keep_files'] ) ) );
		}
		update_option( self::CFG, $c, false );
		self::schedule();
		return $c;
	}

	/**
	 * Tarea diaria (también limpia contadores del firewall).
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'opro_daily' ) ) {
			wp_schedule_event( strtotime( 'tomorrow 03:17' ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ), 'daily', 'opro_daily' );
		}
	}

	/**
	 * Tarea diaria.
	 */
	public static function daily() {
		if ( class_exists( 'OPRO_Firewall' ) ) {
			OPRO_Firewall::gc();
		}
		if ( class_exists( 'OPRO_Tracking' ) ) {
			OPRO_Tracking::refresh_guard();
		}
		$c = self::config();
		if ( self::job() ) {
			return; // Hay una copia en curso.
		}
		$files = $c['files_weekly'] && (int) wp_date( 'w' ) === (int) $c['weekday'];
		if ( $files ) {
			self::start( 'full', 'auto' );
		} elseif ( $c['db_daily'] ) {
			self::start( 'db', 'auto' );
		}
	}

	/* =====================================================================
	 * Carpeta y lista de copias
	 * ================================================================== */

	/**
	 * Carpeta de copias (dentro de la carpeta privada protegida).
	 *
	 * @return string|WP_Error
	 */
	public static function dir() {
		$base = OPRO_Security::storage_dir();
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		$dir = $base . 'backups/';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'opro_bk', __( 'No se pudo crear la carpeta de copias.', 'optimizador-pro' ) );
		}
		foreach ( array( 'index.php' => "<?php\n", '.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ) as $f => $txt ) {
			if ( ! file_exists( $dir . $f ) ) {
				@file_put_contents( $dir . $f, $txt ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		return $dir;
	}

	/**
	 * Copias guardadas (la más nueva primero).
	 *
	 * @return array
	 */
	public static function all() {
		$l = get_option( self::LIST, array() );
		$l = is_array( $l ) ? $l : array();
		$d = $l ? self::dir() : '';
		if ( $l && ! is_wp_error( $d ) ) {
			// v2.12: después de restaurar el sitio, la base nombra copias locales que ya no existen.
			$l = array_filter(
				$l,
				function ( $b ) use ( $d ) {
					return ! empty( $b['files'][0] ) && is_file( $d . $b['files'][0] );
				}
			);
		}
		usort(
			$l,
			function ( $a, $b ) {
				return $b['time'] - $a['time'];
			}
		);
		return $l;
	}

	/**
	 * Trabajo en curso.
	 *
	 * @return array|null
	 */
	public static function job() {
		$j = get_option( self::JOB );
		if ( ! is_array( $j ) ) {
			return null;
		}
		// Un trabajo trabado más de 6 horas se descarta.
		if ( time() - (int) $j['touched'] > 6 * HOUR_IN_SECONDS ) {
			self::fail( $j, __( 'La copia quedó trabada (el hosting cortó las tareas programadas).', 'optimizador-pro' ) );
			return null;
		}
		return $j;
	}

	/* =====================================================================
	 * Trabajo por pasos
	 * ================================================================== */

	/**
	 * Empieza una copia.
	 *
	 * @param string $kind db|full.
	 * @param string $by   auto|manual.
	 * @return array|WP_Error
	 */
	public static function start( $kind, $by = 'manual' ) {
		if ( self::job() ) {
			return new WP_Error( 'opro_bk', __( 'Ya hay una copia en curso.', 'optimizador-pro' ) );
		}
		$dir = self::dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		// v2.9.1: si la carpeta privada se puede leer desde la web (Nginx sin la regla), no se hacen copias automáticas.
		if ( 'manual' !== $by && true === OPRO_Security::storage_exposed() ) {
			return new WP_Error( 'opro_bk', __( 'La carpeta privada se puede leer desde internet (el servidor ignora .htaccess): las copias automáticas quedan en pausa hasta que el hosting la bloquee. Ver Protección → Copias.', 'optimizador-pro' ) );
		}
		if ( 'full' === $kind && ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'opro_bk', __( 'El hosting no tiene la extensión ZIP de PHP: solo se puede copiar la base de datos.', 'optimizador-pro' ) );
		}
		// v2.17: disk_free_space() ve el disco del servidor, no la cuota de la cuenta: se prueba escribiendo.
		$room = OPRO_Space::room( 'full' === $kind ? 60 : 20 );
		if ( is_wp_error( $room ) ) {
			return $room;
		}
		if ( 'full' === $kind ) {
			// Con 2 o más guardadas, la más vieja sale antes: si no, por un rato conviven una más de las pedidas.
			$fulls = array_values( array_filter( self::all(), function ( $b ) { return 'full' === $b['kind']; } ) );
			$keep  = (int) self::config()['keep_files'];
			if ( $keep >= 2 && count( $fulls ) >= $keep ) {
				foreach ( array_slice( $fulls, $keep - 1 ) as $b ) {
					self::delete( $b['id'] );
				}
			}
		}
		global $wpdb;
		$id     = gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 10, false, false ) );
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$job    = array(
			'id'      => $id,
			'kind'    => $kind,
			'by'      => $by,
			'stage'   => 'db',
			'tables'  => $tables,
			't'       => 0,
			'offset'  => 0,
			'files'   => array(),
			'started' => time(),
			'touched' => time(),
			'size'    => 0,
			'list_n'  => 0,
			'list_i'  => 0,
			'part'    => 0,
		);
		$db = $id . '-base.sql.gz';
		$gz = gzopen( $dir . $db, 'wb6' );
		if ( ! $gz ) {
			return new WP_Error( 'opro_bk', __( 'No se pudo escribir la copia (permisos o disco lleno).', 'optimizador-pro' ) );
		}
		gzwrite( $gz, '-- Optimizador Pro: copia de la base de datos de ' . home_url() . ' (' . gmdate( 'Y-m-d H:i' ) . " UTC)\n-- Para restaurar: importala en phpMyAdmin del hosting (pestaña Importar).\nSET NAMES utf8mb4;\nSET foreign_key_checks = 0;\nSET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\n" );
		gzclose( $gz );
		$job['files'][] = $db;
		update_option( self::JOB, $job, false );
		self::chain();
		return self::progress( $job );
	}

	/**
	 * Programa el próximo paso por WP-Cron (por si nadie tiene el panel abierto).
	 */
	private static function chain() {
		if ( ! wp_next_scheduled( self::STEP ) ) {
			wp_schedule_single_event( time() + 20, self::STEP );
		}
	}

	/**
	 * Paso desde WP-Cron.
	 */
	public static function cron_step() {
		$r = self::step();
		if ( ! is_wp_error( $r ) && empty( $r['finished'] ) ) {
			wp_schedule_single_event( time() + 15, self::STEP );
		}
	}

	/**
	 * Avanza la copia unos segundos.
	 *
	 * @return array|WP_Error Progreso.
	 */
	public static function step() {
		$job = self::job();
		if ( ! $job ) {
			return array( 'finished' => true );
		}
		if ( get_transient( 'opro_backup_lock' ) ) {
			return self::progress( $job );
		}
		set_transient( 'opro_backup_lock', 1, 90 );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$deadline = microtime( true ) + 15;
		$dir      = self::dir();
		if ( is_wp_error( $dir ) ) {
			delete_transient( 'opro_backup_lock' );
			return $dir;
		}
		$r = 'db' === $job['stage'] ? self::step_db( $job, $dir, $deadline ) : self::step_files( $job, $dir, $deadline );
		delete_transient( 'opro_backup_lock' );
		if ( is_wp_error( $r ) ) {
			self::fail( $job, $r->get_error_message() );
			return $r;
		}
		$job            = $r;
		$job['touched'] = time();
		if ( 'done' === $job['stage'] ) {
			self::finish( $job, $dir );
			return array_merge( self::progress( $job ), array( 'finished' => true ) );
		}
		update_option( self::JOB, $job, false );
		return self::progress( $job );
	}

	/**
	 * Base de datos: tablas en tandas de filas.
	 *
	 * @param array  $job      Trabajo.
	 * @param string $dir      Carpeta.
	 * @param float  $deadline Hasta.
	 * @return array|WP_Error
	 */
	private static function step_db( $job, $dir, $deadline ) {
		global $wpdb;
		$bad = false;
		$put = function ( $gz, $txt ) use ( &$bad ) {
			$bad = $bad || strlen( $txt ) !== @gzwrite( $gz, $txt ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		};
		$gz = gzopen( $dir . $job['files'][0], 'ab6' );
		if ( ! $gz ) {
			return new WP_Error( 'opro_bk', __( 'No se pudo escribir la copia (permisos o disco lleno).', 'optimizador-pro' ) );
		}
		while ( microtime( true ) < $deadline ) {
			if ( $job['t'] >= count( $job['tables'] ) ) {
				$put( $gz, "SET foreign_key_checks = 1;\n-- Fin\n" );
				$job['stage'] = 'full' === $job['kind'] ? 'list' : 'done';
				break;
			}
			$table = $job['tables'][ $job['t'] ];
			$qt    = '`' . str_replace( '`', '``', $table ) . '`';
			if ( 0 === $job['offset'] ) {
				$create = $wpdb->get_row( "SHOW CREATE TABLE $qt", ARRAY_N ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter
				if ( ! $create ) {
					$job['t']++;
					continue;
				}
				$put( $gz, "\nDROP TABLE IF EXISTS $qt;\n" . str_replace( "\n", ' ', $create[1] ) . ";\n" );
			}
			$where = '';
			if ( $table === $wpdb->options ) {
				$where = " WHERE option_name NOT LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_%' AND option_name NOT IN ('opro_backup_job','opro_remote_job')"; // Los trabajos en curso no van: al restaurar quedarían trabados.
			}
			$rows = $wpdb->get_results( "SELECT * FROM $qt$where LIMIT " . (int) $job['offset'] . ', 500', ARRAY_N ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter
			if ( ! $rows ) {
				$job['t']++;
				$job['offset'] = 0;
				continue;
			}
			$vals = array();
			$len  = 0;
			foreach ( $rows as $row ) {
				$cells = array();
				foreach ( $row as $v ) {
					$cells[] = null === $v ? 'NULL' : "'" . $wpdb->remove_placeholder_escape( $wpdb->_real_escape( $v ) ) . "'";
				}
				$vals[] = '(' . implode( ',', $cells ) . ')';
				$len   += strlen( end( $vals ) );
				// v2.12: también se corta por peso. Con páginas de Elementor, 100 filas pueden superar lo que MySQL acepta en una orden.
				if ( count( $vals ) >= 100 || $len > 524288 ) {
					$put( $gz, "INSERT INTO $qt VALUES " . implode( ',', $vals ) . ";\n" );
					$vals = array();
					$len  = 0;
				}
			}
			if ( $vals ) {
				$put( $gz, "INSERT INTO $qt VALUES " . implode( ',', $vals ) . ";\n" );
			}
			$job['offset'] += count( $rows );
			if ( count( $rows ) < 500 ) {
				$job['t']++;
				$job['offset'] = 0;
			}
		}
		$bad = ! @gzclose( $gz ) || $bad; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $bad ) {
			return new WP_Error( 'opro_bk', __( 'No se pudo guardar la copia de la base (lo más probable: el hosting se quedó sin espacio). Mirá Herramientas → Espacio.', 'optimizador-pro' ) );
		}
		return $job;
	}

	/**
	 * Archivos: primero arma la lista, después un .zip por paso.
	 *
	 * @param array  $job      Trabajo.
	 * @param string $dir      Carpeta.
	 * @param float  $deadline Hasta.
	 * @return array|WP_Error
	 */
	private static function step_files( $job, $dir, $deadline ) {
		$list = $dir . $job['id'] . '-list.txt';
		if ( 'list' === $job['stage'] ) {
			$files = self::file_list();
			$size  = 0;
			foreach ( $files as $f ) {
				$size += (int) @filesize( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false !== $free && $free < $size * 1.1 + 200 * MB_IN_BYTES ) {
				/* translators: 1: needed, 2: free */
				return new WP_Error( 'opro_bk', sprintf( __( 'No hay espacio en el hosting: la copia necesita unos %1$s y quedan %2$s libres. Borrá copias viejas o pedí más espacio.', 'optimizador-pro' ), size_format( $size ), size_format( $free ) ) );
			}
			file_put_contents( $list, implode( "\n", $files ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$job['list_n'] = count( $files );
			$job['list_i'] = 0;
			$job['stage']  = 'zip';
			return $job;
		}
		$files = file( $list, FILE_IGNORE_NEW_LINES );
		if ( ! is_array( $files ) ) {
			return new WP_Error( 'opro_bk', __( 'Se perdió la lista de archivos.', 'optimizador-pro' ) );
		}
		$root = trailingslashit( wp_normalize_path( ABSPATH ) );
		$job['part']++;
		$name = $job['id'] . '-archivos-' . str_pad( (string) $job['part'], 3, '0', STR_PAD_LEFT ) . '.zip';
		$zip  = new ZipArchive();
		if ( true !== $zip->open( $dir . $name, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'opro_bk', __( 'No se pudo crear el .zip.', 'optimizador-pro' ) );
		}
		$bytes = 0;
		$added = 0;
		while ( $job['list_i'] < count( $files ) && microtime( true ) < $deadline && $bytes < 150 * MB_IN_BYTES ) {
			$f = $files[ $job['list_i'] ];
			$job['list_i']++;
			if ( ! is_readable( $f ) ) {
				continue;
			}
			$local = 0 === strpos( $f, $root ) ? substr( $f, strlen( $root ) ) : ltrim( $f, '/' );
			if ( $zip->addFile( $f, $local ) ) {
				$added++;
				$bytes += (int) filesize( $f );
				// Lo que ya está comprimido se guarda tal cual (más rápido, mismo tamaño).
				if ( method_exists( $zip, 'setCompressionName' ) && preg_match( '/\.(jpe?g|png|gif|webp|avif|mp4|webm|mov|mp3|zip|gz|rar|7z|pdf|woff2?)$/i', $f ) ) {
					$zip->setCompressionName( $local, ZipArchive::CM_STORE );
				}
			}
		}
		// v2.17: con el disco lleno close() falla; antes no se miraba y la copia quedaba rota pero anotada como buena.
		if ( ! @$zip->close() && $added ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			foreach ( (array) glob( $dir . $name . '*' ) as $x ) {
				wp_delete_file( $x );
			}
			return new WP_Error( 'opro_bk', __( 'No se pudo guardar una parte de la copia (lo más probable: el hosting se quedó sin espacio). La copia incompleta se borró. Mirá Herramientas → Espacio.', 'optimizador-pro' ) );
		}
		if ( $added ) {
			$job['files'][] = $name;
		} else {
			@unlink( $dir . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			$job['part']--;
		}
		if ( $job['list_i'] >= count( $files ) ) {
			@unlink( $list ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			$job['stage'] = 'done';
		}
		return $job;
	}

	/**
	 * Archivos a copiar: wp-content (sin cachés ni otras copias), wp-config y .htaccess.
	 *
	 * @return string[]
	 */
	public static function file_list() {
		$c        = self::config();
		$content  = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		$skip_dir = '#/(cache|litespeed|et-cache|upgrade|upgrade-temp-backup|wflogs|updraft|ai1wm-backups|backups-dup-lite|backup-guard|wpvividbackups|backwpup[^/]*|node_modules|\.git|opro-private-[A-Za-z0-9]+|wp-rocket-config|w3tc-config|tmp|temp)/$#i';
		$out      = array();
		$stack    = array( $content );
		while ( $stack && count( $out ) < 200000 ) {
			$d     = array_pop( $stack );
			$items = @scandir( $d ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! is_array( $items ) ) {
				continue;
			}
			foreach ( $items as $it ) {
				if ( '.' === $it || '..' === $it ) {
					continue;
				}
				$p = $d . $it;
				if ( @is_link( $p ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					continue;
				}
				if ( is_dir( $p ) ) {
					$sub = $p . '/';
					if ( preg_match( $skip_dir, $sub ) || ( ! $c['include_plugins'] && $sub === $content . 'plugins/' ) ) {
						continue;
					}
					$stack[] = $sub;
				} elseif ( ! preg_match( '/\.(log|tmp)$|^(error_log|debug\.log|\.DS_Store)$/i', $it ) && @filesize( $p ) < 500 * MB_IN_BYTES ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$out[] = $p;
				}
			}
		}
		foreach ( array( 'wp-config.php', '.htaccess', '.user.ini', 'robots.txt' ) as $f ) {
			$p = trailingslashit( wp_normalize_path( ABSPATH ) ) . $f;
			if ( file_exists( $p ) ) {
				$out[] = $p;
			}
		}
		if ( ! file_exists( ABSPATH . 'wp-config.php' ) && file_exists( dirname( ABSPATH ) . '/wp-config.php' ) ) {
			$out[] = wp_normalize_path( dirname( ABSPATH ) . '/wp-config.php' );
		}
		return $out;
	}

	/**
	 * Cierra la copia, la anota y borra las viejas.
	 *
	 * @param array  $job Trabajo.
	 * @param string $dir Carpeta.
	 */
	private static function finish( $job, $dir ) {
		$size = 0;
		foreach ( $job['files'] as $f ) {
			$size += (int) @filesize( $dir . $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$list   = get_option( self::LIST, array() );
		$list   = is_array( $list ) ? $list : array();
		$new    = array(
			'id'       => $job['id'],
			'kind'     => $job['kind'],
			'by'       => $job['by'],
			'time'     => $job['started'],
			'duration' => time() - $job['started'],
			'files'    => $job['files'],
			'size'     => $size,
			'nfiles'   => (int) $job['list_n'],
		);
		$list[] = $new;
		update_option( self::LIST, $list, false );
		delete_option( self::JOB );
		update_option(
			'opro_backup_last',
			array(
				'time'  => time(),
				'ok'    => true,
				'kind'  => $job['kind'],
				'error' => '',
			),
			false
		);
		self::rotate();
		OPRO_Remote::queue( $new ); // v2.12: copia fuera del servidor.
		$c = self::config();
		if ( $c['email_db'] ) {
			self::email_db( $job, $dir );
		}
	}

	/**
	 * Anota un error y limpia.
	 *
	 * @param array  $job Trabajo.
	 * @param string $msg Mensaje.
	 */
	private static function fail( $job, $msg ) {
		$dir = self::dir();
		if ( ! is_wp_error( $dir ) ) {
			foreach ( (array) $job['files'] as $f ) {
				@unlink( $dir . basename( $f ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			// v2.17: también la parte que se estaba escribiendo cuando se cortó, que no llegó a anotarse.
			foreach ( (array) glob( $dir . $job['id'] . '-*' ) as $f ) {
				wp_delete_file( $f );
			}
		}
		delete_option( self::JOB );
		update_option(
			'opro_backup_last',
			array(
				'time'  => time(),
				'ok'    => false,
				'kind'  => $job['kind'],
				'error' => $msg,
			),
			false
		);
	}

	/**
	 * Cancela la copia en curso.
	 */
	public static function cancel() {
		$j = get_option( self::JOB );
		if ( is_array( $j ) ) {
			self::fail( $j, __( 'Cancelada.', 'optimizador-pro' ) );
		}
		wp_clear_scheduled_hook( self::STEP );
	}

	/**
	 * Deja solo las últimas N de cada tipo.
	 */
	public static function rotate() {
		$c    = self::config();
		$keep = array(
			'db'   => (int) $c['keep_db'],
			'full' => (int) $c['keep_files'],
		);
		$n    = array(
			'db'   => 0,
			'full' => 0,
		);
		foreach ( self::all() as $b ) {
			$k = 'full' === $b['kind'] ? 'full' : 'db';
			$n[ $k ]++;
			if ( $n[ $k ] > $keep[ $k ] ) {
				self::delete( $b['id'] );
			}
		}
	}

	/**
	 * Borra una copia.
	 *
	 * @param string $id Id.
	 * @return true|WP_Error
	 */
	public static function delete( $id ) {
		$dir  = self::dir();
		$list = get_option( self::LIST, array() );
		foreach ( (array) $list as $i => $b ) {
			if ( $b['id'] === $id ) {
				if ( ! is_wp_error( $dir ) ) {
					foreach ( $b['files'] as $f ) {
						@unlink( $dir . basename( $f ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
					}
				}
				unset( $list[ $i ] );
				update_option( self::LIST, array_values( $list ), false );
				return true;
			}
		}
		return new WP_Error( 'opro_bk', __( 'Copia no encontrada.', 'optimizador-pro' ) );
	}

	/**
	 * Manda la base de datos por email si es chica (copia fuera del hosting).
	 *
	 * @param array  $job Trabajo.
	 * @param string $dir Carpeta.
	 */
	private static function email_db( $job, $dir ) {
		$f = $dir . $job['files'][0];
		if ( ! file_exists( $f ) || filesize( $f ) > 8 * MB_IN_BYTES ) {
			return;
		}
		// v2.9.1: la base (con usuarios, contraseñas cifradas y claves de las integraciones) ya no viaja abierta por email:
		// va dentro de un zip con contraseña AES-256. La contraseña se ve solo en el panel.
		$pass = self::email_password();
		if ( '' === $pass || ! class_exists( 'ZipArchive' ) || ! method_exists( 'ZipArchive', 'setEncryptionName' ) ) {
			return; // El hosting no permite zip cifrado: no se manda.
		}
		$zip_file = $dir . 'email-' . $job['id'] . '.zip';
		$zip      = new ZipArchive();
		if ( true !== $zip->open( $zip_file, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return;
		}
		$name = basename( $f );
		$zip->addFile( $f, $name );
		$enc = $zip->setEncryptionName( $name, ZipArchive::EM_AES_256, $pass );
		$zip->close();
		if ( ! $enc || ! is_file( $zip_file ) ) {
			@unlink( $zip_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			return;
		}
		/* translators: 1: site, 2: date */
		$subject = sprintf( __( '[%1$s] Copia de la base de datos %2$s', 'optimizador-pro' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), wp_date( 'd/m/Y' ) );
		$body    = __( 'Adjunta va la copia de la base de datos de tu sitio, en un zip con contraseña. La contraseña está en el panel: Optimizador Pro → Protección → Copias de seguridad (no va en este correo). Guardá el zip en una carpeta fuera del hosting (Drive, Dropbox o tu computadora). Para restaurarla: abrí el zip con la contraseña (7-Zip o WinRAR) y en phpMyAdmin del hosting → tu base → Importar → elegí el archivo .sql.gz.', 'optimizador-pro' );
		wp_mail( get_option( 'admin_email' ), $subject, $body, array(), array( $zip_file ) );
		@unlink( $zip_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
	}

	/**
	 * Contraseña de los zip que se mandan por email (se crea una vez y se guarda cifrada).
	 *
	 * @return string
	 */
	public static function email_password() {
		$c = self::config();
		if ( ! empty( $c['email_pass'] ) ) {
			$p = OPRO_Tracking::decrypt( (string) $c['email_pass'] );
			if ( '' !== $p ) {
				return $p;
			}
		}
		$p               = wp_generate_password( 20, false, false );
		$c['email_pass'] = OPRO_Tracking::encrypt( $p );
		update_option( self::CFG, $c, false );
		return $p;
	}

	/**
	 * ¿El hosting puede hacer zip con contraseña?
	 *
	 * @return bool
	 */
	public static function can_encrypt_zip() {
		return class_exists( 'ZipArchive' ) && method_exists( 'ZipArchive', 'setEncryptionName' ) && defined( 'ZipArchive::EM_AES_256' );
	}

	/**
	 * Progreso para la pantalla.
	 *
	 * @param array $job Trabajo.
	 * @return array
	 */
	public static function progress( $job ) {
		if ( 'db' === $job['stage'] ) {
			/* translators: 1: table, 2: total */
			$text = sprintf( __( 'Base de datos: tabla %1$d de %2$d', 'optimizador-pro' ), min( $job['t'] + 1, count( $job['tables'] ) ), count( $job['tables'] ) );
			$pct  = 'full' === $job['kind'] ? 10 * $job['t'] / max( 1, count( $job['tables'] ) ) : 100 * $job['t'] / max( 1, count( $job['tables'] ) );
		} elseif ( 'list' === $job['stage'] ) {
			$text = __( 'Armando la lista de archivos…', 'optimizador-pro' );
			$pct  = 10;
		} else {
			/* translators: 1: done, 2: total */
			$text = sprintf( __( 'Archivos: %1$d de %2$d', 'optimizador-pro' ), $job['list_i'], $job['list_n'] );
			$pct  = 10 + 90 * $job['list_i'] / max( 1, $job['list_n'] );
		}
		return array(
			'text'     => $text,
			'pct'      => (int) round( $pct ),
			'finished' => false,
		);
	}

	/**
	 * Descarga de un archivo de copia (solo administradores, con nonce).
	 */
	public static function download() {
		if ( ! OPRO_Admin::can_security() ) { // v2.9.1: el mismo permiso que para crearlas (antes alcanzaba con ser administrador).
			wp_die( esc_html__( 'Sin permisos.', 'optimizador-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'opro_backup_dl' );
		$id   = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		$file = isset( $_GET['f'] ) ? basename( preg_replace( '/[^A-Za-z0-9._-]/', '', (string) wp_unslash( $_GET['f'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$dir  = self::dir();
		foreach ( self::all() as $b ) {
			if ( $b['id'] === $id && in_array( $file, $b['files'], true ) && ! is_wp_error( $dir ) && is_file( $dir . $file ) ) {
				while ( ob_get_level() ) {
					ob_end_clean();
				}
				nocache_headers();
				header( 'Content-Type: application/octet-stream' );
				header( 'Content-Disposition: attachment; filename="' . sanitize_title( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . $file . '"' );
				header( 'Content-Length: ' . filesize( $dir . $file ) );
				$h = fopen( $dir . $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
				while ( $h && ! feof( $h ) ) {
					echo fread( $h, 1048576 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_system_operations_fread
					flush();
				}
				if ( $h ) {
					fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				}
				exit;
			}
		}
		wp_die( esc_html__( 'Copia no encontrada.', 'optimizador-pro' ), '', array( 'response' => 404 ) );
	}

	/**
	 * Enlace de descarga.
	 *
	 * @param string $id   Copia.
	 * @param string $file Archivo.
	 * @return string
	 */
	public static function download_url( $id, $file ) {
		return add_query_arg(
			array(
				'action'   => 'opro_backup_dl',
				'id'       => $id,
				'f'        => $file,
				'_wpnonce' => wp_create_nonce( 'opro_backup_dl' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Problemas para el vigilante.
	 *
	 * @return string[]
	 */
	public static function problems() {
		$c   = self::config();
		$out = array();
		if ( ! $c['db_daily'] && ! $c['files_weekly'] ) {
			return $out;
		}
		$last = get_option( 'opro_backup_last' );
		if ( is_array( $last ) && ! $last['ok'] ) {
			/* translators: %s: error */
			$out[] = sprintf( __( 'La última copia de seguridad falló: %s', 'optimizador-pro' ), $last['error'] );
		}
		$newest = 0;
		foreach ( self::all() as $b ) {
			$newest = max( $newest, (int) $b['time'] );
		}
		if ( $c['db_daily'] && $newest < time() - 3 * DAY_IN_SECONDS ) {
			$out[] = __( 'Hace más de 3 días que no se hace una copia de seguridad (puede que el hosting no esté corriendo las tareas programadas: entrá al panel para que avancen).', 'optimizador-pro' );
		}
		return $out;
	}
}
