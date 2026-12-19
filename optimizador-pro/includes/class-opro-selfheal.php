<?php
/**
 * Autorreparación del diseño: detecta páginas en caché que piden CSS o JS que ya no existen
 * (Elementor regeneró sus archivos, la caché borró sus combinados, una actualización automática)
 * y lo arregla solo: regenera los CSS de Elementor, vacía las cachés y vuelve a comprobar.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Autorreparación.
 */
class OPRO_Selfheal {

	const HOOK    = 'opro_selfheal';
	const LOG     = 'opro_selfheal_log';
	const UPDATES = 'opro_recent_updates';

	/**
	 * Programa el chequeo cada hora (o lo quita si está apagado).
	 */
	public static function schedule() {
		$on   = OPRO_Settings::on( 'self_heal' );
		$next = wp_next_scheduled( self::HOOK );
		if ( $on && ! $next ) {
			wp_schedule_event( time() + 600, 'hourly', self::HOOK );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Anota qué se actualizó (para explicar la causa) y revisa a los 3 minutos.
	 *
	 * @param WP_Upgrader $upgrader Actualizador.
	 * @param array       $extra    Datos.
	 */
	public static function on_upgrade( $upgrader, $extra = array() ) {
		$list = get_option( self::UPDATES, array() );
		$list = is_array( $list ) ? $list : array();
		$type = isset( $extra['type'] ) ? $extra['type'] : '';
		$names = array();
		if ( 'plugin' === $type ) {
			$files = isset( $extra['plugins'] ) ? (array) $extra['plugins'] : ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
			if ( ! function_exists( 'get_plugin_data' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			foreach ( $files as $f ) {
				$path    = WP_PLUGIN_DIR . '/' . $f;
				$d       = file_exists( $path ) ? get_plugin_data( $path, false, false ) : array();
				$names[] = ( ! empty( $d['Name'] ) ? $d['Name'] : dirname( $f ) ) . ( ! empty( $d['Version'] ) ? ' ' . $d['Version'] : '' );
			}
		} elseif ( 'theme' === $type ) {
			foreach ( isset( $extra['themes'] ) ? (array) $extra['themes'] : array() as $t ) {
				$th      = wp_get_theme( $t );
				$names[] = sprintf( /* translators: %s: theme */ __( 'Tema %s', 'optimizador-pro' ), $th->get( 'Name' ) . ' ' . $th->get( 'Version' ) );
			}
		} elseif ( 'core' === $type ) {
			$names[] = 'WordPress ' . get_bloginfo( 'version' );
		} elseif ( 'translation' === $type ) {
			return;
		}
		if ( $names ) {
			$list[] = array(
				'time'  => time(),
				'names' => $names,
				'auto'  => wp_doing_cron(),
			);
			update_option( self::UPDATES, array_slice( $list, -20 ), false );
		}
		if ( OPRO_Settings::on( 'self_heal' ) && ! wp_next_scheduled( 'opro_selfheal_once' ) ) {
			wp_schedule_single_event( time() + 180, 'opro_selfheal_once' );
		}
	}

	/**
	 * Páginas a revisar: inicio y las páginas más visitadas por el menú (hasta 3).
	 *
	 * @return string[]
	 */
	public static function pages() {
		$urls  = array( home_url( '/' ) );
		$items = array();
		foreach ( (array) get_nav_menu_locations() as $menu_id ) {
			$items = wp_get_nav_menu_items( $menu_id );
			if ( $items ) {
				break;
			}
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( (array) $items as $it ) {
			if ( ! empty( $it->url ) && wp_parse_url( $it->url, PHP_URL_HOST ) === $host && false === strpos( $it->url, '#' ) ) {
				$urls[] = $it->url;
			}
		}
		return array_slice( array_values( array_unique( array_map( 'trailingslashit', $urls ) ) ), 0, 3 );
	}

	/**
	 * Archivos CSS y JS propios que una página pide.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function assets( $html ) {
		$own = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$out = array();
		// Hojas de estilo (también las que la caché carga asíncronas con data-href o preload).
		if ( preg_match_all( '#<link\b[^>]*>#i', $html, $m ) ) {
			foreach ( $m[0] as $tag ) {
				if ( ! preg_match( '#rel=["\']?(?:stylesheet|preload)#i', $tag ) || ( preg_match( '#rel=["\']?preload#i', $tag ) && ! preg_match( '#as=["\']?style#i', $tag ) ) ) {
					continue;
				}
				if ( preg_match( '#\b(?:data-href|href)=["\']([^"\']+)#i', $tag, $h ) ) {
					$out[] = $h[1];
				}
			}
		}
		if ( preg_match_all( '#<script\b[^>]*\b(?:data-opro-src|data-src|src)=["\']([^"\']+)#i', $html, $m ) ) {
			$out = array_merge( $out, $m[1] );
		}
		$res = array();
		foreach ( $out as $u ) {
			$u = html_entity_decode( trim( $u ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 );
			if ( 0 === strpos( $u, '//' ) ) {
				$u = ( is_ssl() ? 'https:' : 'http:' ) . $u;
			} elseif ( 0 === strpos( $u, '/' ) ) {
				$u = untrailingslashit( home_url() ) . $u;
			}
			$h = preg_replace( '/^www\./', '', (string) wp_parse_url( $u, PHP_URL_HOST ) );
			if ( $h === $own && preg_match( '#\.(css|js)(\?|$)#i', $u ) ) {
				$res[] = $u;
			}
		}
		return array_slice( array_values( array_unique( $res ) ), 0, 40 );
	}

	/**
	 * ¿El archivo responde?
	 *
	 * @param string $url URL.
	 * @return int Código (0 si no se pudo pedir).
	 */
	private static function status( $url ) {
		$args = array(
			'timeout'     => 8,
			'redirection' => 2,
			'sslverify'   => false,
		);
		$r    = wp_remote_head( $url, $args );
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		if ( $code >= 400 || 0 === $code ) {
			$r    = wp_remote_get( $url, array_merge( $args, array( 'limit_response_size' => 4096 ) ) );
			$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		}
		return $code;
	}

	/**
	 * Revisa las páginas tal como las ve un visitante (con caché incluida).
	 *
	 * @return array [ ok, broken: [ page => [ urls ] ], error ]
	 */
	public static function scan() {
		$broken  = array();
		$fetched = 0;
		$ignore  = self::ignored();
		$dirty   = false;
		foreach ( self::pages() as $page ) {
			$r = wp_remote_get(
				$page,
				array(
					'timeout'     => 15,
					'redirection' => 3,
					'sslverify'   => false,
					'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 OptimizadorPro-Selfheal',
				)
			);
			if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) || OPRO_Assist::is_challenge( (string) wp_remote_retrieve_body( $r ) ) ) {
				continue;
			}
			$fetched++;
			$bad = array();
			foreach ( self::assets( (string) wp_remote_retrieve_body( $r ) ) as $u ) {
				$c = self::status( $u );
				$k = self::key( $u );
				if ( $c >= 400 ) {
					// Archivos que ya fallaron dos veces seguidas aun vaciando todo: faltan de verdad (no es la caché).
					if ( ! isset( $ignore[ $k ] ) || $ignore[ $k ]['n'] < 2 || $ignore[ $k ]['t'] < time() - WEEK_IN_SECONDS ) {
						$bad[] = $u;
					}
				} elseif ( $c > 0 && isset( $ignore[ $k ] ) ) {
					unset( $ignore[ $k ] );
					$dirty = true;
				}
			}
			if ( $bad ) {
				$broken[ $page ] = $bad;
			}
		}
		if ( $dirty ) {
			update_option( 'opro_selfheal_ignore', $ignore, false );
		}
		return array(
			'ok'     => ! $broken,
			'broken' => $broken,
			'error'  => $fetched ? '' : __( 'El servidor no pudo pedirse las páginas a sí mismo.', 'optimizador-pro' ),
		);
	}

	/**
	 * Regenera los CSS de Elementor y vacía todas las cachés.
	 *
	 * @return string[] Lo que se hizo.
	 */
	public static function heal() {
		$done = array();
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
			$done[] = __( 'CSS de Elementor regenerados', 'optimizador-pro' );
		}
		if ( defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_all' );
			$done[] = __( 'caché de LiteSpeed vaciada', 'optimizador-pro' );
		}
		OPRO_Cache::purge_all();
		$done[] = __( 'cachés de página vaciadas', 'optimizador-pro' );
		wp_cache_flush();
		return $done;
	}

	/**
	 * Causa probable.
	 *
	 * @param array $broken Archivos rotos.
	 * @return string
	 */
	public static function cause( $broken ) {
		$all  = implode( ' ', array_merge( ...array_values( $broken ) ) );
		$last = self::last_ok();
		$ups  = array();
		foreach ( (array) get_option( self::UPDATES, array() ) as $u ) {
			if ( $u['time'] >= $last - HOUR_IN_SECONDS ) {
				$ups[] = implode( ', ', $u['names'] ) . ( $u['auto'] ? ' (' . __( 'automática', 'optimizador-pro' ) . ')' : '' );
			}
		}
		if ( $ups ) {
			/* translators: %s: updates */
			return sprintf( __( 'Después de actualizar: %s. La caché seguía pidiendo los archivos de antes.', 'optimizador-pro' ), implode( '; ', $ups ) );
		}
		if ( false !== strpos( $all, '/litespeed/' ) ) {
			return __( 'LiteSpeed borró sus CSS/JS combinados pero seguía entregando páginas que los pedían. Conviene activar en LiteSpeed "Vaciar todo al actualizar" o desactivar "CSS Combine".', 'optimizador-pro' );
		}
		if ( false !== strpos( $all, '/elementor/css/' ) || false !== strpos( $all, '/elementor/google-fonts/' ) ) {
			return __( 'Elementor regeneró sus archivos de diseño y la caché seguía entregando páginas con los nombres viejos.', 'optimizador-pro' );
		}
		if ( preg_match( '#/(wp-rocket|cache|autoptimize|wpfc-minified|w3tc)/#', $all ) ) {
			return __( 'El plugin de caché borró sus archivos combinados pero seguía entregando páginas que los pedían.', 'optimizador-pro' );
		}
		return __( 'Un archivo de diseño o funcionamiento dejó de existir mientras la página seguía en caché.', 'optimizador-pro' );
	}

	/**
	 * Último chequeo bien.
	 *
	 * @return int
	 */
	private static function last_ok() {
		$t = (int) get_option( 'opro_selfheal_ok', 0 );
		return $t ? $t : time() - DAY_IN_SECONDS;
	}

	/**
	 * Chequeo (tarea programada o botón). Si encuentra archivos rotos, repara y vuelve a comprobar.
	 *
	 * @param bool $notify Mandar email.
	 * @return array Resultado.
	 */
	public static function run( $notify = true ) {
		if ( get_transient( 'opro_selfheal_lock' ) ) {
			return array( 'status' => 'busy' );
		}
		set_transient( 'opro_selfheal_lock', 1, 5 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$scan = self::scan();
		update_option( 'opro_selfheal_last', time(), false );
		if ( $scan['ok'] ) {
			if ( ! $scan['error'] ) {
				update_option( 'opro_selfheal_ok', time(), false );
			}
			delete_transient( 'opro_selfheal_lock' );
			return array(
				'status' => $scan['error'] ? 'error' : 'ok',
				'error'  => $scan['error'],
			);
		}
		$cause = self::cause( $scan['broken'] );
		$done  = self::heal();
		sleep( 3 );
		// Se piden de nuevo las páginas: eso además vuelve a llenar la caché con la versión buena.
		$again  = self::scan();
		$healed = $again['ok'] && ! $again['error'];
		// Lo que sigue roto después de vaciar todo no es un problema de caché (es un archivo que falta de verdad):
		// se anota para no vaciar la caché cada hora por eso; lo muestra "Recursos rotos" del Asistente.
		if ( ! $healed && $again['broken'] ) {
			$ign = self::ignored();
			foreach ( $again['broken'] as $urls ) {
				foreach ( $urls as $u ) {
					$k         = self::key( $u );
					$ign[ $k ] = array(
						'n' => isset( $ign[ $k ] ) ? $ign[ $k ]['n'] + 1 : 1,
						't' => time(),
					);
				}
			}
			update_option( 'opro_selfheal_ignore', array_slice( $ign, -200, null, true ), false );
		}
		$entry  = array(
			'time'   => time(),
			'broken' => $scan['broken'],
			'cause'  => $cause,
			'done'   => $done,
			'healed' => $healed,
			'still'  => $again['broken'],
		);
		$log    = get_option( self::LOG, array() );
		$log    = is_array( $log ) ? $log : array();
		$log[]  = $entry;
		update_option( self::LOG, array_slice( $log, -50 ), false );
		if ( $healed ) {
			update_option( 'opro_selfheal_ok', time(), false );
		}
		if ( $notify ) {
			self::email( $entry );
		}
		delete_transient( 'opro_selfheal_lock' );
		return array_merge( array( 'status' => $healed ? 'healed' : 'failed' ), $entry );
	}

	/**
	 * Aviso por email (como máximo uno cada 6 horas, salvo que no se haya podido reparar).
	 *
	 * @param array $e Evento.
	 */
	private static function email( $e ) {
		$last = (int) get_option( 'opro_selfheal_mailed', 0 );
		if ( $e['healed'] && time() - $last < 6 * HOUR_IN_SECONDS ) {
			return;
		}
		update_option( 'opro_selfheal_mailed', time(), false );
		$site = wp_parse_url( home_url(), PHP_URL_HOST );
		$subject = $e['healed']
			/* translators: %s: site */
			? sprintf( __( '[%s] El diseño se rompió y se reparó solo', 'optimizador-pro' ), $site )
			/* translators: %s: site */
			: sprintf( __( '[%s] El diseño está roto y no se pudo reparar solo', 'optimizador-pro' ), $site );
		$lines   = array();
		$lines[] = $e['healed'] ? __( 'Optimizador Pro detectó páginas que pedían archivos de diseño que ya no existían (el sitio se veía sin estilos) y lo reparó.', 'optimizador-pro' ) : __( 'Optimizador Pro detectó páginas que piden archivos de diseño que no existen. Intentó repararlo, pero sigue fallando: entrá al panel y revisalo.', 'optimizador-pro' );
		$lines[] = '';
		$lines[] = __( 'Causa probable:', 'optimizador-pro' ) . ' ' . $e['cause'];
		$lines[] = __( 'Qué se hizo:', 'optimizador-pro' ) . ' ' . implode( ', ', $e['done'] ) . '.';
		$lines[] = '';
		$lines[] = __( 'Archivos que faltaban:', 'optimizador-pro' );
		foreach ( $e['broken'] as $page => $urls ) {
			$lines[] = $page;
			foreach ( array_slice( $urls, 0, 8 ) as $u ) {
				$lines[] = '  - ' . $u;
			}
		}
		if ( ! $e['healed'] && $e['still'] ) {
			$lines[] = '';
			$lines[] = __( 'Siguen fallando:', 'optimizador-pro' );
			foreach ( $e['still'] as $page => $urls ) {
				foreach ( array_slice( $urls, 0, 8 ) as $u ) {
					$lines[] = '  - ' . $u;
				}
			}
		}
		$lines[] = '';
		$lines[] = admin_url( 'admin.php?page=optimizador-pro&tab=asistente#opro-as-heal' );
		wp_mail( get_option( 'admin_email' ), $subject, implode( "\n", $lines ) );
	}

	/**
	 * Archivos que fallan aunque se vacíe todo: clave => [ n veces, última ].
	 *
	 * @return array
	 */
	public static function ignored() {
		$i = get_option( 'opro_selfheal_ignore', array() );
		if ( ! is_array( $i ) ) {
			return array();
		}
		foreach ( $i as $k => $v ) {
			if ( ! is_array( $v ) ) {
				unset( $i[ $k ] ); // Formato viejo.
			}
		}
		return $i;
	}

	/**
	 * Archivo sin la versión (?ver=).
	 *
	 * @param string $u URL.
	 * @return string
	 */
	private static function key( $u ) {
		return preg_replace( '/\?.*$/', '', (string) $u );
	}

	/**
	 * Historial (lo más nuevo primero).
	 *
	 * @return array
	 */
	public static function log() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? array_reverse( $log ) : array();
	}
}
