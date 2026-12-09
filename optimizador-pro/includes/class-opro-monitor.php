<?php
/**
 * Monitor de cambios en archivos: guarda una "foto" del sitio, revisa cada pocas horas
 * y avisa por email cuando aparecen carpetas o archivos nuevos o se modifica código.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Monitor {

	const OPTION   = 'opro_monitor';
	const LOG      = 'opro_monitor_log';
	const HOOK     = 'opro_monitor_check';
	const SCHEDULE = 'opro_every_6h';

	/**
	 * Hooks.
	 */
	public static function init() {
		// Los hooks de cron y actualizaciones se registran en opro_bootstrap() (sin cargar esta clase en el frontend).
		if ( ! is_admin() && ! wp_doing_cron() ) {
			return; // En el frontend no hace falta consultar nada.
		}
		$cfg = self::config();
		if ( $cfg['enabled'] && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, self::interval_key( $cfg['interval'] ), self::HOOK );
		}
	}

	/**
	 * Intervalos propios.
	 *
	 * @param array $s Intervalos.
	 * @return array
	 */
	public static function schedules( $s ) {
		$s['opro_every_3h']  = array(
			'interval' => 3 * HOUR_IN_SECONDS,
			'display'  => __( 'Cada 3 horas', 'optimizador-pro' ),
		);
		$s['opro_every_6h']  = array(
			'interval' => 6 * HOUR_IN_SECONDS,
			'display'  => __( 'Cada 6 horas', 'optimizador-pro' ),
		);
		$s['opro_every_12h'] = array(
			'interval' => 12 * HOUR_IN_SECONDS,
			'display'  => __( 'Cada 12 horas', 'optimizador-pro' ),
		);
		return $s;
	}

	/**
	 * Clave del intervalo.
	 *
	 * @param int $hours Horas.
	 * @return string
	 */
	private static function interval_key( $hours ) {
		$hours = (int) $hours;
		if ( 3 === $hours ) {
			return 'opro_every_3h';
		}
		if ( 12 === $hours ) {
			return 'opro_every_12h';
		}
		if ( 24 === $hours ) {
			return 'daily';
		}
		return self::SCHEDULE;
	}

	/**
	 * Configuración.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		$c = is_array( $c ) ? $c : array();
		return array_merge(
			array(
				'enabled'   => false,
				'email'     => get_option( 'admin_email' ),
				'interval'  => 6,
				'siblings'  => false,
				'last'      => 0,
				'base_time' => 0,
				'files'     => 0,
			),
			$c
		);
	}

	/**
	 * Guarda la configuración.
	 *
	 * @param array $values Valores.
	 */
	public static function save_config( $values ) {
		$cfg = array_merge( self::config(), $values );
		update_option( self::OPTION, $cfg, true );
		wp_clear_scheduled_hook( self::HOOK );
		if ( $cfg['enabled'] ) {
			wp_schedule_event( time() + 300, self::interval_key( $cfg['interval'] ), self::HOOK );
		}
	}

	/**
	 * Raíces vigiladas.
	 *
	 * @return array
	 */
	private static function roots() {
		$cfg   = self::config();
		$roots = array( OPRO_Security::root() );
		if ( $cfg['siblings'] ) {
			$roots = array_merge( $roots, OPRO_Security::sibling_roots() );
		}
		return $roots;
	}

	/**
	 * ¿Archivo de código (se compara por contenido)?
	 *
	 * @param string $name Nombre.
	 * @return bool
	 */
	private static function is_code( $name ) {
		return (bool) preg_match( '/\.(php\d?|phtml|phar|inc|js|html?|htaccess|ini|cgi|pl|py|sh|svg)$|^\.htaccess$|^\.user\.ini$/i', $name );
	}

	/**
	 * Foto actual del sitio.
	 *
	 * Liviano para hosting compartido: el contenido (md5) solo se lee cuando cambian el tamaño o la fecha
	 * de un archivo que ya estaba en la foto anterior; si no, se reutiliza el md5 guardado.
	 *
	 * @param array|null $prev Archivos de la foto anterior (ruta => "tamaño|mtime|md5").
	 * @return array [ files => [ ruta => "tamaño|mtime|md5" ], dirs => [ ruta => mtime ] ]
	 */
	public static function snapshot( $prev = null ) {
		$files = array();
		$dirs  = array();
		$noisy = OPRO_Security::noisy_pattern();
		foreach ( self::roots() as $root ) {
			$stack = array( $root );
			while ( $stack ) {
				$dir   = array_pop( $stack );
				$items = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( ! is_array( $items ) ) {
					continue;
				}
				$in_noisy = (bool) preg_match( $noisy, $dir );
				foreach ( $items as $item ) {
					if ( count( $files ) >= OPRO_Security::MAX_FILES ) {
						break 3;
					}
					if ( '.' === $item || '..' === $item ) {
						continue;
					}
					$path = $dir . $item;
					if ( @is_link( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						continue;
					}
					if ( @is_dir( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						$sub = $path . '/';
						if ( OPRO_Security::skip_dir( $sub, true ) ) {
							continue; // Solo la carpeta privada del plugin.
						}
						if ( ! $in_noisy && ! preg_match( $noisy, $sub ) ) {
							$dirs[ OPRO_Security::rel( $sub ) ] = (int) @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						}
						$stack[] = $sub;
						continue;
					}
					$is_exec = (bool) preg_match( '/\.(php\d?|phtml|phar|inc|cgi|pl|py|sh)$|^\.htaccess$|^\.user\.ini$|^php\.ini$/i', $item );
					if ( $in_noisy && ! $is_exec ) {
						continue; // En cachés solo importa el código ejecutable.
					}
					if ( $in_noisy && false !== strpos( $path, '/wp-content/wflogs/' ) ) {
						continue; // Wordfence reescribe estos archivos cada pocos minutos.
					}
					// En uploads solo interesan los archivos que no son medios.
					if ( false !== strpos( $path, '/wp-content/uploads/' ) && preg_match( '/\.(jpe?g|png|gif|webp|avif|mp4|mov|webm|mp3|pdf|docx?|xlsx?|pptx?|zip|woff2?|ttf|eot|otf|css|map|json|txt|csv)$/i', $item ) ) {
						continue;
					}
					$size  = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$mtime = (int) @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$rel   = OPRO_Security::rel( $path );
					$md5   = '';
					if ( is_array( $prev ) && isset( $prev[ $rel ] ) && self::is_code( $item ) ) {
						$old = explode( '|', (string) $prev[ $rel ] );
						if ( (int) $old[0] === $size && isset( $old[1] ) && (int) $old[1] === $mtime ) {
							$md5 = isset( $old[2] ) ? $old[2] : '';
						} elseif ( $size < 5242880 ) {
							$md5 = (string) @md5_file( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						}
					}
					$files[ $rel ] = $size . '|' . $mtime . '|' . $md5;
				}
			}
		}
		return array(
			'files' => $files,
			'dirs'  => $dirs,
		);
	}

	/**
	 * Crea (o reemplaza) la foto de referencia.
	 *
	 * @return array
	 */
	public static function baseline() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		wp_raise_memory_limit( 'admin' );
		OPRO_Security::put( 'monitor-alerted', array() );
		$snap = self::snapshot();
		OPRO_Security::put( 'monitor-baseline', $snap );
		$cfg              = self::config();
		$cfg['base_time'] = time();
		$cfg['files']     = count( $snap['files'] );
		update_option( self::OPTION, $cfg, false );
		return array(
			'files' => count( $snap['files'] ),
			'dirs'  => count( $snap['dirs'] ),
		);
	}

	/**
	 * Compara con la foto de referencia.
	 *
	 * @param bool $notify Enviar email si hay cambios relevantes.
	 * @return array|WP_Error
	 */
	public static function check( $notify = true ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		wp_raise_memory_limit( 'admin' );
		$base = OPRO_Security::get( 'monitor-baseline', null );
		if ( ! is_array( $base ) || ! isset( $base['files'] ) ) {
			self::baseline();
			return array(
				'baseline' => true,
				'changes'  => 0,
			);
		}
		$now      = self::snapshot( $base['files'] );
		$new      = array();
		$modified = array();
		$deleted  = array();
		$new_dirs = array();
		$parse = function ( $v ) {
			$p = is_array( $v ) ? $v : explode( '|', (string) $v );
			return array( (int) ( isset( $p[0] ) ? $p[0] : 0 ), (int) ( isset( $p[1] ) ? $p[1] : 0 ), (string) ( isset( $p[2] ) ? $p[2] : '' ) );
		};
		foreach ( $now['files'] as $rel => $raw ) {
			$f = $parse( $raw );
			if ( ! isset( $base['files'][ $rel ] ) ) {
				$new[] = array( $rel, $f[1], $f[0] );
				continue;
			}
			$b = $parse( $base['files'][ $rel ] );
			if ( ( $f[2] && $b[2] ) ? $f[2] !== $b[2] : ( $f[0] !== $b[0] || $f[1] !== $b[1] ) ) {
				$modified[] = array( $rel, $f[1], $f[0] );
			}
		}
		foreach ( $base['files'] as $rel => $b ) {
			if ( ! isset( $now['files'][ $rel ] ) ) {
				$deleted[] = array( $rel, 0, 0 );
			}
		}
		foreach ( $now['dirs'] as $rel => $mtime ) {
			if ( ! isset( $base['dirs'][ $rel ] ) ) {
				$new_dirs[] = array( $rel, $mtime, 0 );
			}
		}
		// Carpetas nuevas: mostrar solo la de nivel superior (no cada subcarpeta).
		$top = array();
		foreach ( $new_dirs as $d ) {
			$is_child = false;
			foreach ( $new_dirs as $o ) {
				if ( $o[0] !== $d[0] && 0 === strpos( $d[0], $o[0] ) ) {
					$is_child = true;
					break;
				}
			}
			if ( ! $is_child ) {
				$top[] = $d;
			}
		}

		$cfg        = self::config();
		$cfg['last'] = time();
		update_option( self::OPTION, $cfg, false );

		$total = count( $new ) + count( $modified ) + count( $deleted ) + count( $top );
		if ( 0 === $total ) {
			return array(
				'changes' => 0,
			);
		}

		$updated  = (int) get_option( 'opro_monitor_last_update', 0 );
		$by_update = $updated && ( time() - $updated ) < 12 * HOUR_IN_SECONDS;
		$serious  = array_filter(
			array_merge( $new, $modified ),
			function ( $f ) {
				return (bool) preg_match( '/\.(php\d?|phtml|phar|inc|cgi|pl|py|sh)$|(^|\/)\.htaccess$|(^|\/)\.user\.ini$|(^|\/)php\.ini$/i', $f[0] );
			}
		);
		$suspect_dirs = array_filter(
			$top,
			function ( $d ) use ( $by_update ) {
				if ( preg_match( '#(^|/)wp-content/uploads/#', $d[0] ) ) {
					return false; // Carpetas de meses y de plugins dentro de uploads: normales.
				}
				if ( $by_update && preg_match( '#(^|/)wp-content/(plugins|themes|languages|upgrade)/#', $d[0] ) ) {
					return false;
				}
				return true;
			}
		);

		$event = array(
			'time'      => time(),
			'new'       => array_slice( $new, 0, 200 ),
			'modified'  => array_slice( $modified, 0, 200 ),
			'deleted'   => array_slice( $deleted, 0, 100 ),
			'dirs'      => array_slice( $top, 0, 50 ),
			'counts'    => array( count( $new ), count( $modified ), count( $deleted ), count( $top ) ),
			'serious'   => count( $serious ) + count( $suspect_dirs ),
			'by_update' => $by_update,
		);
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, $event );
		update_option( self::LOG, array_slice( $log, 0, 20 ), false );

		// Avisar solo de lo que no se avisó antes (si no, el mismo email llegaría en cada revisión).
		$alerted = OPRO_Security::get( 'monitor-alerted', array() );
		$alerted = is_array( $alerted ) ? $alerted : array();
		$fresh   = 0;
		foreach ( $serious as $f ) {
			$sig = isset( $now['files'][ $f[0] ] ) ? ( is_array( $now['files'][ $f[0] ] ) ? implode( '|', $now['files'][ $f[0] ] ) : $now['files'][ $f[0] ] ) : '';
			if ( ! isset( $alerted[ $f[0] ] ) || $alerted[ $f[0] ] !== $sig ) {
				$fresh++;
			}
			$alerted[ $f[0] ] = $sig;
		}
		foreach ( $suspect_dirs as $d ) {
			if ( ! isset( $alerted[ $d[0] ] ) ) {
				$fresh++;
			}
			$alerted[ $d[0] ] = 'dir';
		}
		OPRO_Security::put( 'monitor-alerted', array_slice( $alerted, -2000, null, true ) );
		$event['fresh'] = $fresh;
		if ( $notify && $fresh > 0 && $cfg['email'] ) {
			self::send_alert( $event, $cfg['email'] );
		}
		return array(
			'changes' => $total,
			'serious' => $event['serious'],
		);
	}

	/**
	 * Ejecución programada.
	 */
	public static function cron_check() {
		OPRO_Diag::begin( 'monitor_automatico' );
		wp_raise_memory_limit( 'admin' );
		$cfg = self::config();
		if ( $cfg['enabled'] ) {
			self::check( true );
		}
	}

	/**
	 * Registra que hubo una actualización (para no alarmar por cambios legítimos).
	 */
	public static function note_update() {
		update_option( 'opro_monitor_last_update', time(), false );
	}

	/**
	 * Email de alerta.
	 *
	 * @param array  $e  Evento.
	 * @param string $to Destinatario.
	 */
	private static function send_alert( $e, $to ) {
		$site = wp_parse_url( home_url(), PHP_URL_HOST );
		/* translators: %s: site */
		$subject = sprintf( __( '[%s] Optimizador Pro: cambios sospechosos en archivos', 'optimizador-pro' ), $site );
		$fmt     = function ( $row ) {
			return '- ' . str_replace( array( "\r", "\n" ), '?', $row[0] ) . ( $row[1] ? '  (' . wp_date( 'd/m/Y H:i:s', $row[1] ) . ')' : '' );
		};
		$lines   = array();
		/* translators: %s: site */
		$lines[] = sprintf( __( 'El monitor detectó cambios en %s:', 'optimizador-pro' ), home_url( '/' ) );
		$lines[] = '';
		if ( $e['dirs'] ) {
			$lines[] = __( 'Carpetas nuevas:', 'optimizador-pro' );
			$lines   = array_merge( $lines, array_map( $fmt, array_slice( $e['dirs'], 0, 30 ) ) );
			$lines[] = '';
		}
		if ( $e['new'] ) {
			$lines[] = __( 'Archivos nuevos:', 'optimizador-pro' );
			$lines   = array_merge( $lines, array_map( $fmt, array_slice( $e['new'], 0, 40 ) ) );
			$lines[] = '';
		}
		if ( $e['modified'] ) {
			$lines[] = __( 'Archivos modificados:', 'optimizador-pro' );
			$lines   = array_merge( $lines, array_map( $fmt, array_slice( $e['modified'], 0, 40 ) ) );
			$lines[] = '';
		}
		if ( $e['by_update'] ) {
			$lines[] = __( 'Nota: hubo una actualización de WordPress, plugins o temas en las últimas 12 horas; parte de estos cambios puede ser normal.', 'optimizador-pro' );
			$lines[] = '';
		}
		$lines[] = __( 'Qué hacer: anotá la fecha y hora de creación y buscá en cPanel → "Registros de acceso sin procesar" qué petición hubo en ese minuto (suele ser un POST a un .php desconocido). Si no hubo ninguna, revisá "Trabajos de Cron" en cPanel.', 'optimizador-pro' );
		$lines[] = '';
		$lines[] = admin_url( 'admin.php?page=optimizador-pro&tab=seguridad' );
		wp_mail( $to, $subject, implode( "\n", $lines ) );
	}

	/**
	 * Registro de detecciones.
	 *
	 * @return array
	 */
	public static function log() {
		$l = get_option( self::LOG, array() );
		return is_array( $l ) ? $l : array();
	}
}
