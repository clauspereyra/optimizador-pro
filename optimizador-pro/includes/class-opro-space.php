<?php
/**
 * Espacio en el hosting (v2.17): qué ocupa lugar y archivos (inodos), y qué se puede borrar sin riesgo.
 *
 * La medición recorre la cuenta por pasos y solo lee nombres y tamaños. Borrar, solo borra dentro de este sitio y en
 * carpetas conocidas: nunca imágenes de la biblioteca, plugins ni temas.
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Medir y liberar.
 */
class OPRO_Space {

	const CFG  = 'opro_space';
	const JOB  = 'opro_space_job';
	const LAST = 'opro_space_last';
	const HOOK = 'opro_space_step';

	/**
	 * Copias de otros plugins, dentro de wp-content.
	 */
	const OTHER_BACKUPS = array(
		'updraft'            => 'UpdraftPlus',
		'ai1wm-backups'      => 'All-in-One WP Migration',
		'wpvividbackups'     => 'WPvivid',
		'backups-dup-lite'   => 'Duplicator',
		'backups-dup-pro'    => 'Duplicator Pro',
		'backuply'           => 'Backuply',
		'backup-guard'       => 'JetBackup / Backup Guard',
		'uploads/backwpup'   => 'BackWPup',
		'uploads/backupbuddy_backups' => 'BackupBuddy',
	);

	/**
	 * Límites del plan (los escribe el usuario: PHP no puede leer la cuota del hosting).
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::CFG, array() );
		return array_merge( array( 'gb' => 0, 'inodes' => 0 ), is_array( $c ) ? $c : array() );
	}

	/**
	 * Guarda los límites.
	 *
	 * @param array $in Datos.
	 */
	public static function save( $in ) {
		$gb = isset( $in['gb'] ) ? (float) str_replace( ',', '.', (string) $in['gb'] ) : 0;
		update_option(
			self::CFG,
			array(
				'gb'     => max( 0, min( 10000, $gb ) ),
				'inodes' => isset( $in['inodes'] ) ? max( 0, min( 100000000, (int) preg_replace( '/\D/', '', (string) $in['inodes'] ) ) ) : 0,
			),
			false
		);
	}

	/* =====================================================================
	 * Medición
	 * ================================================================== */

	/**
	 * Carpeta de la cuenta: sube desde el sitio mientras las carpetas sean del mismo dueño.
	 *
	 * @return string Con barra final.
	 */
	public static function account_root() {
		$dir = untrailingslashit( wp_normalize_path( (string) realpath( ABSPATH ) ) );
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
		$own = @fileowner( $dir );
		for ( $i = 0; $i < 6; $i++ ) {
			$up = dirname( $dir );
			if ( $up === $dir || preg_match( '#^(/|/(home\d*|var|var/www|var/www/vhosts|srv|usr|opt|tmp|Users|mnt|data)|[A-Za-z]:/?)$#', $up ) || ! @is_readable( $up ) || false === $own || @fileowner( $up ) !== $own ) {
				break;
			}
			$dir = $up;
		}
		// phpcs:enable
		return $dir . '/';
	}

	/**
	 * Empieza a medir.
	 *
	 * @return array
	 */
	public static function start() {
		$root = self::account_root();
		$job  = array(
			'root'  => $root,
			'site'  => trailingslashit( wp_normalize_path( (string) realpath( ABSPATH ) ) ),
			'stack' => array( $root ),
			'time'  => time(),
			'bytes' => 0,
			'files' => 0,
			'dirs'  => array(), // Carpeta => [ bytes, archivos ].
			'big'   => array(), // Archivo => bytes.
			'kind'  => array( 'webp' => array( 0, 0 ), 'avif' => array( 0, 0 ), 'thumb' => array( 0, 0 ), 'log' => array( 0, 0 ) ),
			'logs'  => array(),
			'cut'   => 0,
		);
		update_option( self::JOB, $job, false );
		return array( 'msg' => __( 'Midiendo la cuenta…', 'optimizador-pro' ) );
	}

	/**
	 * Un paso de la medición.
	 *
	 * @param int $secs Segundos.
	 * @return array|WP_Error
	 */
	public static function step( $secs = 12 ) {
		$j = get_option( self::JOB );
		if ( ! is_array( $j ) || empty( $j['stack'] ) ) {
			return new WP_Error( 'opro_sp', __( 'No hay una medición en curso.', 'optimizador-pro' ) );
		}
		$end = microtime( true ) + $secs;
		while ( $j['stack'] && microtime( true ) < $end ) {
			$d  = array_pop( $j['stack'] );
			$dh = @opendir( $d ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $dh ) {
				$j['cut']++;
				continue;
			}
			$b = 0;
			$n = 1; // La carpeta también gasta un inodo.
			// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition, WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			while ( false !== ( $f = readdir( $dh ) ) ) {
				if ( '.' === $f || '..' === $f ) {
					continue;
				}
				$p = $d . $f;
				if ( is_link( $p ) ) {
					$n++;
					continue;
				}
				if ( is_dir( $p ) ) {
					$j['stack'][] = $p . '/';
					continue;
				}
				$s  = (int) @filesize( $p ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$b += $s;
				$n++;
				self::sort_file( $j, $p, $f, $s );
			}
			closedir( $dh );
			$j['bytes'] += $b;
			$j['files'] += $n;
			$k           = self::group( $d, $j );
			if ( ! isset( $j['dirs'][ $k ] ) ) {
				$j['dirs'][ $k ] = array( 0, 0 );
			}
			$j['dirs'][ $k ][0] += $b;
			$j['dirs'][ $k ][1] += $n;
			if ( count( $j['stack'] ) > 60000 ) {
				$j['cut'] += count( $j['stack'] ) - 60000; // Cuentas enormes: se informa que faltó una parte.
				$j['stack'] = array_slice( $j['stack'], -60000 );
			}
		}
		if ( $j['stack'] ) {
			update_option( self::JOB, $j, false );
			/* translators: 1: files, 2: size */
			return array( 'msg' => sprintf( __( 'Midiendo la cuenta: %1$s archivos, %2$s…', 'optimizador-pro' ), number_format_i18n( $j['files'] ), size_format( $j['bytes'], 1 ) ) );
		}
		delete_option( self::JOB );
		unset( $j['stack'] );
		uasort(
			$j['dirs'],
			function ( $a, $b ) {
				return $b[0] - $a[0];
			}
		);
		$by_n = $j['dirs'];
		uasort(
			$by_n,
			function ( $a, $b ) {
				return $b[1] - $a[1];
			}
		);
		$j['dirs'] = array_slice( $j['dirs'], 0, 60, true ) + array_slice( $by_n, 0, 40, true );
		arsort( $j['big'] );
		$j['big'] = array_slice( $j['big'], 0, 40, true );
		$prev     = self::last();
		$j['was'] = $prev ? array( $prev['time'], $prev['bytes'], $prev['files'] ) : null;
		update_option( self::LAST, $j, false );
		/* translators: 1: files, 2: size */
		return array( 'done' => true, 'msg' => sprintf( __( 'Listo: %1$s archivos y %2$s.', 'optimizador-pro' ), number_format_i18n( $j['files'] ), size_format( $j['bytes'], 1 ) ) );
	}

	/**
	 * Suma un archivo a las listas especiales.
	 *
	 * @param array  $j Trabajo.
	 * @param string $p Ruta.
	 * @param string $f Nombre.
	 * @param int    $s Tamaño.
	 */
	private static function sort_file( &$j, $p, $f, $s ) {
		if ( $s >= 20 * MB_IN_BYTES ) {
			$j['big'][ $p ] = $s;
			if ( count( $j['big'] ) > 200 ) {
				arsort( $j['big'] );
				$j['big'] = array_slice( $j['big'], 0, 80, true );
			}
		}
		$k = '';
		if ( preg_match( '/\.(jpe?g|png|gif)\.webp$/i', $f ) ) {
			$k = 'webp';
		} elseif ( preg_match( '/\.(jpe?g|png|gif)\.avif$/i', $f ) ) {
			$k = 'avif';
		} elseif ( preg_match( '/-\d+x\d+\.(jpe?g|png|gif|webp)$/i', $f ) ) {
			$k = 'thumb';
		} elseif ( preg_match( '/^(error_log|debug\.log|php_errorlog|error\.log)$/i', $f ) ) {
			$k = 'log';
			if ( 0 === strpos( $p, $j['site'] ) && count( $j['logs'] ) < 300 ) {
				$j['logs'][] = $p;
			}
		}
		if ( $k ) {
			$j['kind'][ $k ][0] += $s;
			$j['kind'][ $k ][1]++;
		}
	}

	/**
	 * Carpeta con la que se agrupa: más detalle dentro de wp-content, menos en el resto.
	 *
	 * @param string $d Carpeta.
	 * @param array  $j Trabajo.
	 * @return string Relativa a la cuenta.
	 */
	private static function group( $d, $j ) {
		$rel   = trim( substr( $d, strlen( $j['root'] ) ), '/' );
		$parts = '' === $rel ? array() : explode( '/', $rel );
		$i     = array_search( 'wp-content', $parts, true );
		if ( false === $i ) {
			// Hasta la carpeta de cada sitio (domains/dominio/public_html/carpeta).
			return implode( '/', array_slice( $parts, 0, 4 ) );
		}
		$sub  = isset( $parts[ $i + 1 ] ) ? $parts[ $i + 1 ] : '';
		$more = in_array( $sub, array( 'uploads', 'plugins', 'themes', 'cache' ), true ) ? 3 : 2;
		return implode( '/', array_slice( $parts, 0, $i + $more ) );
	}

	/**
	 * Última medición.
	 *
	 * @return array|null
	 */
	public static function last() {
		$l = get_option( self::LAST );
		return is_array( $l ) && isset( $l['bytes'] ) ? $l : null;
	}

	/* =====================================================================
	 * Qué se puede borrar
	 * ================================================================== */

	/**
	 * Tamaño y cantidad de archivos de una carpeta, con tope de tiempo.
	 *
	 * @param string   $dir  Carpeta.
	 * @param string[] $skip Nombres que no se cuentan en el primer nivel.
	 * @return array [ bytes, archivos ]
	 */
	private static function measure( $dir, $skip = array() ) {
		$t   = array( 0, 0 );
		$end = microtime( true ) + 2;
		$st  = array( array( trailingslashit( $dir ), $skip ) );
		while ( $st && microtime( true ) < $end ) {
			list( $d, $sk ) = array_pop( $st );
			foreach ( (array) @scandir( $d ) as $f ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( ! $f || '.' === $f || '..' === $f || in_array( $f, $sk, true ) ) {
					continue;
				}
				if ( is_dir( $d . $f ) && ! is_link( $d . $f ) ) {
					$st[] = array( $d . $f . '/', array() );
				} else {
					$t[0] += (int) @filesize( $d . $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				$t[1]++;
			}
		}
		return $t;
	}

	/**
	 * Archivos sueltos en la carpeta de copias que no pertenecen a ninguna copia (de una que se cortó).
	 *
	 * @return string[]
	 */
	public static function orphans() {
		$dir = OPRO_Backup::dir();
		if ( is_wp_error( $dir ) || OPRO_Backup::job() || get_option( 'opro_remote_job' ) ) {
			return array(); // Con una copia en curso no se toca nada.
		}
		$ok = array( 'index.php', '.htaccess', 'web.config' );
		foreach ( OPRO_Backup::all() as $b ) {
			$ok = array_merge( $ok, $b['files'] );
		}
		$out = array();
		foreach ( (array) @scandir( $dir ) as $f ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( $f && is_file( $dir . $f ) && ! in_array( $f, $ok, true ) && filemtime( $dir . $f ) < time() - HOUR_IN_SECONDS ) {
				$out[] = $dir . $f;
			}
		}
		// Carpetas privadas de una instalación anterior del plugin: solo sus copias; la cuarentena no se toca.
		$up = wp_upload_dir( null, false );
		foreach ( (array) glob( trailingslashit( $up['basedir'] ) . 'opro-private-*', GLOB_ONLYDIR ) as $d ) {
			if ( 0 === strpos( $dir, trailingslashit( wp_normalize_path( $d ) ) ) || 0 === strpos( $dir, trailingslashit( $d ) ) ) {
				continue;
			}
			foreach ( array( 'backups', 'versiones' ) as $s ) {
				foreach ( array( 'gz', 'zip', 'txt' ) as $x ) {
					$out = array_merge( $out, (array) glob( $d . '/' . $s . '/*.' . $x ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Carpetas de caché que se vuelven a crear solas.
	 *
	 * @return array ruta => nombres que se respetan
	 */
	private static function cache_dirs() {
		$c = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		return array_filter(
			array(
				$c . 'cache'     => array( 'opro', '.htaccess', 'index.php', 'index.html' ),
				$c . 'litespeed' => array( '.htaccess', 'index.php', 'index.html' ),
				$c . 'et-cache'  => array( '.htaccess', 'index.php', 'index.html' ),
			),
			'is_dir',
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Restos de actualizaciones de WordPress. Se respetan si hay una en curso.
	 *
	 * @return string[]
	 */
	private static function upgrade_dirs() {
		$out = array();
		if ( get_option( 'core_updater.lock' ) || get_option( 'auto_updater.lock' ) || get_option( 'opro_safeup_live' ) || file_exists( ABSPATH . '.maintenance' ) ) {
			return $out;
		}
		foreach ( array( 'upgrade', 'upgrade-temp-backup' ) as $d ) {
			$p = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ) . $d;
			if ( is_dir( $p ) && filemtime( $p ) < time() - HOUR_IN_SECONDS ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	/**
	 * Lista de lo que se puede liberar.
	 *
	 * @return array clave => [ título, explicación, bytes, archivos, ¿seguro? ]
	 */
	public static function items() {
		$out = array();
		$sum = function ( $files ) {
			return array( array_sum( array_map( function ( $f ) { return (int) @filesize( $f ); }, $files ) ), count( $files ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		};
		$add = function ( $k, $t, $d, $m, $safe ) use ( &$out ) {
			if ( $m[1] > 0 ) {
				$out[ $k ] = array( $t, $d, $m[0], $m[1], $safe );
			}
		};
		$add( 'orphans', __( 'Restos de copias que se cortaron', 'optimizador-pro' ), __( 'Pedazos que quedaron de copias de Optimizador Pro sin terminar. No sirven para restaurar.', 'optimizador-pro' ), $sum( self::orphans() ), true );
		$add( 'counters', __( 'Contadores viejos del firewall', 'optimizador-pro' ), __( 'Un archivo por visitante, de versiones de Optimizador Pro anteriores a la 2.18.1. Ya no se usan.', 'optimizador-pro' ), $sum( OPRO_Firewall::stale() ), true );
		$m = array( 0, 0 );
		foreach ( self::cache_dirs() as $d => $skip ) {
			$x    = self::measure( $d, $skip );
			$m[0] += $x[0];
			$m[1] += $x[1];
		}
		$add( 'cache', __( 'Archivos de caché', 'optimizador-pro' ), __( 'Se vuelven a crear con las visitas. Un rato después de borrarlos el sitio puede ir más lento.', 'optimizador-pro' ), $m, true );
		$m = array( 0, 0 );
		foreach ( self::upgrade_dirs() as $d ) {
			$x    = self::measure( $d, array( 'index.php', '.htaccess' ) );
			$m[0] += $x[0];
			$m[1] += $x[1];
		}
		$add( 'upgrade', __( 'Restos de actualizaciones', 'optimizador-pro' ), __( 'Archivos temporales que WordPress no terminó de borrar.', 'optimizador-pro' ), $m, true );
		$l = self::last();
		$add( 'logs', __( 'Registros de errores', 'optimizador-pro' ), __( 'Los error_log y debug.log de este sitio. Si uno vuelve a crecer rápido, hay un plugin fallando.', 'optimizador-pro' ), $sum( $l ? array_filter( $l['logs'], 'is_file' ) : array() ), true );

		$all  = OPRO_Backup::all();
		$full = array_values( array_filter( $all, function ( $b ) { return 'full' === $b['kind']; } ) );
		$db   = array_values( array_filter( $all, function ( $b ) { return 'full' !== $b['kind']; } ) );
		$old  = array_merge( array_slice( $full, 1 ), array_slice( $db, 2 ) );
		$add( 'old', __( 'Copias viejas de Optimizador Pro', 'optimizador-pro' ), __( 'Deja la última completa y las dos últimas de la base.', 'optimizador-pro' ), array( array_sum( array_column( $old, 'size' ) ), array_sum( array_map( function ( $b ) { return count( $b['files'] ); }, $old ) ) ), false );
		if ( $full ) {
			$away = self::is_away( $full[0]['time'] );
			$add( 'last', __( 'La última copia completa', 'optimizador-pro' ), $away ? __( 'Ya hay una completa fuera del servidor, igual o más nueva: esta se puede borrar.', 'optimizador-pro' ) : __( 'Es la única completa que hay en el servidor. Descargala antes desde Protección → Copias.', 'optimizador-pro' ), array( $full[0]['size'], count( $full[0]['files'] ) ), false );
		}
		$dir = OPRO_Security::storage_dir();
		$add( 'versions', __( 'Versiones anteriores de plugins y temas', 'optimizador-pro' ), __( 'Se guardan 14 días para poder volver atrás después de actualizar.', 'optimizador-pro' ), $sum( is_wp_error( $dir ) ? array() : (array) glob( $dir . 'versiones/*.zip' ) ), false );
		foreach ( self::OTHER_BACKUPS as $d => $name ) {
			$p = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ) . $d;
			if ( is_dir( $p ) ) {
				/* translators: %s: plugin */
				$add( 'other:' . $d, sprintf( __( 'Copias de %s', 'optimizador-pro' ), $name ), __( 'Copias hechas por otro plugin. Descargá la última desde ahí antes de borrarlas.', 'optimizador-pro' ), self::measure( $p, array( 'index.php', 'index.html', '.htaccess', 'web.config', 'robots.txt' ) ), false );
			}
		}
		return $out;
	}

	/**
	 * ¿Hay una copia completa fuera del servidor, igual o más nueva?
	 *
	 * @param int $time Fecha de la local.
	 * @return bool
	 */
	private static function is_away( $time ) {
		$r = get_option( 'opro_remote_last' );
		return ! empty( OPRO_Remote::config()['on'] ) && is_array( $r ) && ! empty( $r['full'] ) && (int) $r['full'] >= (int) $time;
	}

	/**
	 * Archivos grandes de este sitio que parecen copias o paquetes sueltos y se pueden borrar desde el panel.
	 *
	 * @param string $p Ruta.
	 * @return bool
	 */
	public static function loose( $p ) {
		$real = realpath( $p );
		$site = trailingslashit( wp_normalize_path( (string) realpath( ABSPATH ) ) );
		$real = $real ? wp_normalize_path( $real ) : '';
		if ( '' === $real || ! is_file( $real ) || is_link( $p ) || 0 !== strpos( $real, $site ) || ! preg_match( '/\.(zip|sql|gz|tgz|tar|bz2|xz|rar|7z|bak|wpress|daf|jpa|log)$|(^|\/)(error_log|core\.\d+)$/i', $real ) ) {
			return false;
		}
		// Los de plugins y temas pueden hacer falta; los de carpetas de copias tienen su propia fila.
		if ( preg_match( '#/wp-content/(plugins|themes|mu-plugins)/|/wp-(admin|includes)/|/opro-private-#', $real ) ) {
			return false;
		}
		$up = wp_upload_dir( null, false );
		$ub = trailingslashit( wp_normalize_path( (string) realpath( $up['basedir'] ) ) );
		return 0 !== strpos( $real, $ub ) || ! attachment_url_to_postid( trailingslashit( $up['baseurl'] ) . substr( $real, strlen( $ub ) ) );
	}

	/* =====================================================================
	 * Borrar
	 * ================================================================== */

	/**
	 * Vacía una carpeta conocida de wp-content, sin seguir enlaces y con tope de tiempo.
	 *
	 * @param string   $dir  Carpeta.
	 * @param string[] $skip Nombres que quedan en el primer nivel.
	 * @param float    $end  Hasta cuándo.
	 * @param array    $n    [ bytes, archivos ] borrados.
	 * @return bool Terminó.
	 */
	private static function wipe( $dir, $skip, $end, &$n ) {
		$base = trailingslashit( wp_normalize_path( (string) realpath( WP_CONTENT_DIR ) ) );
		$real = realpath( $dir );
		if ( ! $real || is_link( untrailingslashit( $dir ) ) || 0 !== strpos( trailingslashit( wp_normalize_path( $real ) ), $base ) || trailingslashit( wp_normalize_path( $real ) ) === $base ) {
			return true;
		}
		foreach ( (array) @scandir( $real ) as $f ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $f || '.' === $f || '..' === $f || in_array( $f, $skip, true ) ) {
				continue;
			}
			if ( microtime( true ) > $end ) {
				return false;
			}
			$p = $real . '/' . $f;
			// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
			if ( is_dir( $p ) && ! is_link( $p ) ) {
				if ( ! self::wipe( $p, array(), $end, $n ) ) {
					return false;
				}
				if ( @rmdir( $p ) ) {
					$n[1]++;
				}
			} else {
				$s = is_link( $p ) ? 0 : (int) @filesize( $p );
				if ( @unlink( $p ) ) {
					$n[0] += $s;
					$n[1]++;
				}
			}
			// phpcs:enable
		}
		return true;
	}

	/**
	 * Borra archivos sueltos.
	 *
	 * @param string[] $files Rutas.
	 * @param array    $n     [ bytes, archivos ] borrados.
	 */
	private static function drop( $files, &$n ) {
		foreach ( $files as $f ) {
			$s = (int) @filesize( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_file( $f ) && @unlink( $f ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
				$n[0] += $s;
				$n[1]++;
			}
		}
	}

	/**
	 * Empieza a liberar (la cuenta arranca de cero).
	 *
	 * @return array
	 */
	public static function begin() {
		delete_transient( 'opro_space_n_' . get_current_user_id() );
		return array( 'msg' => __( 'Borrando…', 'optimizador-pro' ) );
	}

	/**
	 * Libera algo de la lista, en pasos.
	 *
	 * @param string $key Clave de items(), "safe" o "file:ruta".
	 * @return array|WP_Error
	 */
	public static function clean( $key ) {
		$tk    = 'opro_space_n_' . get_current_user_id();
		$n     = get_transient( $tk );
		$first = ! is_array( $n );
		$n     = $first ? array( 0, 0 ) : $n;
		$end   = microtime( true ) + 12;
		$ok    = true;
		if ( 0 === strpos( $key, 'file:' ) ) {
			$l = self::last();
			$p = $l ? $l['root'] . substr( $key, 5 ) : '';
			if ( ! $l || ! isset( $l['big'][ $p ] ) || ! self::loose( $p ) ) {
				return new WP_Error( 'opro_sp', __( 'Ese archivo no se puede borrar desde acá.', 'optimizador-pro' ) );
			}
			self::drop( array( $p ), $n );
			if ( ! $n[1] ) {
				return new WP_Error( 'opro_sp', __( 'El hosting no dejó borrar ese archivo.', 'optimizador-pro' ) );
			}
		} else {
			$all  = 'safe' === $key;
			$last = self::last();
			$site = trailingslashit( wp_normalize_path( (string) realpath( ABSPATH ) ) );
			if ( $all || 'orphans' === $key ) {
				self::drop( self::orphans(), $n );
			}
			if ( $all || 'counters' === $key ) {
				$x     = OPRO_Firewall::sweep( 10 );
				$ok    = ! $x[0] || ! $x[2]; // Si no pudo borrar ninguno, no se insiste.
				$n[0] += $x[1];
				$n[1] += $x[2];
			}
			if ( ( $all || 'logs' === $key ) && $last ) {
				self::drop(
					array_filter(
						$last['logs'],
						function ( $f ) use ( $site ) {
							return 0 === strpos( $f, $site ) && ! is_link( $f ) && preg_match( '/^(error_log|debug\.log|php_errorlog|error\.log)$/i', basename( $f ) );
						}
					),
					$n
				);
			}
			if ( $all || 'upgrade' === $key ) {
				foreach ( self::upgrade_dirs() as $d ) {
					$ok = $ok && self::wipe( $d, array( 'index.php', '.htaccess' ), $end, $n );
				}
			}
			if ( $all || 'cache' === $key ) {
				if ( $first ) {
					OPRO_Cache::purge_all(); // Primero las páginas: si no, seguirían pidiendo un CSS que ya no está.
				}
				foreach ( self::cache_dirs() as $d => $skip ) {
					$ok = $ok && self::wipe( $d, $skip, $end, $n );
				}
			}
			if ( 'old' === $key || 'last' === $key ) {
				$c = array( 'full' => 0, 'db' => 0 );
				foreach ( OPRO_Backup::all() as $b ) {
					$t = 'full' === $b['kind'] ? 'full' : 'db';
					$c[ $t ]++;
					if ( 'old' === $key ? $c[ $t ] > ( 'full' === $t ? 1 : 2 ) : ( 'full' === $t && 1 === $c[ $t ] ) ) {
						if ( true === OPRO_Backup::delete( $b['id'] ) ) {
							$n[0] += (int) $b['size'];
							$n[1] += count( $b['files'] );
						}
					}
				}
			}
			if ( 'versions' === $key ) {
				$dir = OPRO_Security::storage_dir();
				self::drop( is_wp_error( $dir ) || get_option( 'opro_safeup_live' ) ? array() : (array) glob( $dir . 'versiones/*.zip' ), $n );
			}
			if ( 0 === strpos( $key, 'other:' ) && isset( self::OTHER_BACKUPS[ substr( $key, 6 ) ] ) ) {
				$ok = self::wipe( trailingslashit( WP_CONTENT_DIR ) . substr( $key, 6 ), array( 'index.php', 'index.html', '.htaccess', 'web.config', 'robots.txt' ), $end, $n );
			}
		}
		if ( ! $ok ) {
			set_transient( $tk, $n, HOUR_IN_SECONDS );
			/* translators: 1: files, 2: size */
			return array( 'msg' => sprintf( __( 'Borrando: %1$s archivos, %2$s…', 'optimizador-pro' ), number_format_i18n( $n[1] ), size_format( $n[0], 1 ) ) );
		}
		delete_transient( $tk );
		self::adjust( $n );
		clearstatcache();
		/* translators: 1: size, 2: files */
		return array( 'done' => true, 'msg' => sprintf( __( 'Se liberaron %1$s y %2$s archivos.', 'optimizador-pro' ), $n[0] ? size_format( $n[0], 1 ) : '0 B', number_format_i18n( $n[1] ) ) );
	}

	/**
	 * Descuenta lo borrado de la última medición, para no tener que medir de nuevo.
	 *
	 * @param array $n [ bytes, archivos ].
	 */
	private static function adjust( $n ) {
		$l = self::last();
		if ( $l && $n[1] ) {
			$l['bytes'] = max( 0, $l['bytes'] - $n[0] );
			$l['files'] = max( 0, $l['files'] - $n[1] );
			foreach ( array( 'big', 'logs' ) as $k ) {
				$l[ $k ] = 'big' === $k ? array_filter( $l[ $k ], 'is_file', ARRAY_FILTER_USE_KEY ) : array_values( array_filter( $l[ $k ], 'is_file' ) );
			}
			update_option( self::LAST, $l, false );
		}
	}

	/* =====================================================================
	 * Prevención
	 * ================================================================== */

	/**
	 * ¿Se pueden escribir estos megas? Se prueba de verdad: disk_free_space() muestra el disco del servidor, no la cuota.
	 *
	 * @param int $mb Megas (hasta 60).
	 * @return true|WP_Error
	 */
	public static function room( $mb = 20 ) {
		$dir = OPRO_Security::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return true; // Sin carpeta privada no se puede probar: no se frena por eso.
		}
		$mb = max( 1, min( 60, (int) $mb ) );
		$f  = $dir . 'lugar-' . strtolower( wp_generate_password( 8, false, false ) ) . '.tmp';
		$ok = true;
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
		$h = @fopen( $f, 'wb' );
		if ( ! $h ) {
			$ok = false;
		} else {
			$block = str_repeat( 'opro', 262144 );
			for ( $i = 0; $i < $mb && $ok; $i++ ) {
				$ok = strlen( $block ) === @fwrite( $h, $block );
			}
			$ok = @fclose( $h ) && $ok;
		}
		@unlink( $f );
		// phpcs:enable
		return $ok ? true : new WP_Error( 'opro_sp', __( 'El hosting se quedó sin espacio (o sin archivos disponibles). No se cambió nada: liberá lugar en Herramientas → Espacio y volvé a probar.', 'optimizador-pro' ) );
	}

	/**
	 * Antes de bajar cualquier actualización: si no hay lugar, no se empieza (a medias rompe el sitio).
	 *
	 * @param bool|WP_Error $reply Respuesta.
	 * @return bool|WP_Error
	 */
	public static function before_download( $reply ) {
		static $r = null;
		if ( false !== $reply ) {
			return $reply;
		}
		$r = null === $r ? self::room( 30 ) : $r;
		return is_wp_error( $r ) ? $r : $reply;
	}

	/**
	 * Uso contra los límites del plan.
	 *
	 * @return array [ % espacio, % archivos ], -1 si no se sabe.
	 */
	public static function percent() {
		$c = self::config();
		$l = self::last();
		return array(
			$l && $c['gb'] ? round( 100 * $l['bytes'] / ( $c['gb'] * GB_IN_BYTES ), 1 ) : -1,
			$l && $c['inodes'] ? round( 100 * $l['files'] / $c['inodes'], 1 ) : -1,
		);
	}

	/**
	 * Tarea diaria: con los límites cargados, mide una vez por semana y avisa.
	 */
	public static function daily() {
		$c = self::config();
		$l = self::last();
		if ( ( $c['gb'] || $c['inodes'] ) && ( ! $l || time() - $l['time'] > 6 * DAY_IN_SECONDS ) && ! wp_next_scheduled( self::HOOK ) ) {
			self::start();
			wp_schedule_single_event( time() + 60, self::HOOK );
		}
	}

	/**
	 * Paso de la medición semanal.
	 */
	public static function cron() {
		$r = self::step( 15 );
		if ( is_wp_error( $r ) ) {
			return;
		}
		if ( empty( $r['done'] ) ) {
			wp_schedule_single_event( time() + 60, self::HOOK );
			return;
		}
		wp_clear_scheduled_hook( self::HOOK );
		$p = max( self::percent() );
		if ( $p >= 85 && ! get_transient( 'opro_space_told' ) ) {
			set_transient( 'opro_space_told', 1, 6 * DAY_IN_SECONDS );
			/* translators: %s: percent */
			OPRO_Safeup::tell( __( 'el hosting se está llenando', 'optimizador-pro' ), sprintf( __( 'La cuenta va por el %s%% del límite de espacio o de archivos. Si se llena, el sitio puede dejar de guardar cambios y de recibir correos. En Herramientas → Espacio ves qué ocupa lugar y qué se puede borrar.', 'optimizador-pro' ), $p ), 'espacio' );
		}
	}
}
