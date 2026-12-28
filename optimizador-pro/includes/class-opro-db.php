<?php
/**
 * Limpieza de la base de datos (v2.18): revisiones, papelera, spam, datos huérfanos, transitorios y tablas.
 *
 * Nada de esto se puede deshacer desde el historial, así que antes de limpiar se guarda una copia de la base.
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB -- Mantenimiento de tablas: los nombres salen de $wpdb o de SHOW TABLES y los valores son números o van con prepare().

/**
 * Contar, limpiar y optimizar.
 */
class OPRO_DB {

	const CFG  = 'opro_db';
	const JOB  = 'opro_db_job';
	const LAST = 'opro_db_last';
	const HOOK = 'opro_db_step';

	/**
	 * Tipos de contenido que no se borran de la papelera: pedidos y suscripciones son registros contables.
	 */
	const KEEP_TYPES = array( 'shop_order', 'shop_order_refund', 'shop_subscription', 'shop_order_placehold', 'revision' );

	/**
	 * Ajustes.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::CFG, array() );
		return array_merge(
			array(
				'keep' => 5,  // Revisiones que quedan por página.
				'copy' => 1,  // Copiar la base antes.
				'auto' => '', // Valores: '', week, month.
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
		if ( isset( $in['keep'] ) ) {
			$c['keep'] = max( 0, min( 50, absint( $in['keep'] ) ) );
		}
		$c['copy'] = empty( $in['copy'] ) ? 0 : 1;
		$c['auto'] = isset( $in['auto'] ) && in_array( $in['auto'], array( 'week', 'month' ), true ) ? $in['auto'] : '';
		update_option( self::CFG, $c, false );
		delete_option( 'opro_db_err' );
	}

	/**
	 * ¿Existe la tabla? (sin el prefijo)
	 *
	 * @param string $t Tabla.
	 * @return string Nombre completo o ''.
	 */
	private static function table( $t ) {
		global $wpdb;
		$n = $wpdb->prefix . $t;
		return $n === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $n ) ) ) ? $n : '';
	}

	/**
	 * Lo que se puede limpiar: cómo se cuenta y cómo se elige cada tanda. La primera columna de "ids" es la clave.
	 *
	 * @return array clave => [ título, explicación, ¿seguro?, SQL desde FROM, columna, cómo se borra ]
	 */
	private static function map() {
		global $wpdb;
		$p    = $wpdb->posts;
		$c    = $wpdb->comments;
		$week = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
		$keep = "'" . implode( "','", self::KEEP_TYPES ) . "'";
		$m    = array(
			'drafts'    => array( __( 'Borradores automáticos', 'optimizador-pro' ), __( 'WordPress crea uno cada vez que abrís una entrada nueva y no la guardás. Solo los de hace más de una semana.', 'optimizador-pro' ), true, "FROM $p WHERE post_status='auto-draft' AND post_modified_gmt < '$week' AND post_date < '$week'", 'ID', 'post' ),
			'spam'      => array( __( 'Comentarios spam', 'optimizador-pro' ), __( 'Los que ya están marcados como spam.', 'optimizador-pro' ), true, "FROM $c WHERE comment_approved='spam'", 'comment_ID', 'comment' ),
			'postmeta'  => array( __( 'Datos de páginas que ya no existen', 'optimizador-pro' ), __( 'Quedan sueltos cuando un plugin borra contenido sin limpiar.', 'optimizador-pro' ), true, "FROM $wpdb->postmeta m LEFT JOIN $p p ON p.ID=m.post_id WHERE p.ID IS NULL AND m.post_id > 0", 'm.meta_id', array( $wpdb->postmeta, 'meta_id' ) ),
			'cmeta'     => array( __( 'Datos de comentarios que ya no existen', 'optimizador-pro' ), '', true, "FROM $wpdb->commentmeta m LEFT JOIN $c c ON c.comment_ID=m.comment_id WHERE c.comment_ID IS NULL", 'm.meta_id', array( $wpdb->commentmeta, 'meta_id' ) ),
			'oembed'    => array( __( 'Vistas previas de videos y enlaces', 'optimizador-pro' ), __( 'Código guardado de YouTube, X y similares. Se vuelve a pedir solo.', 'optimizador-pro' ), true, "FROM $wpdb->postmeta m WHERE m.meta_key LIKE '\\_oembed\\_%'", 'm.meta_id', array( $wpdb->postmeta, 'meta_id' ) ),
			'trash'     => array( __( 'Papelera de páginas, entradas y productos', 'optimizador-pro' ), __( 'Los pedidos de WooCommerce no se tocan, aunque estén en la papelera.', 'optimizador-pro' ), false, "FROM $p WHERE post_status='trash' AND post_type NOT IN ($keep)", 'ID', 'post' ),
			'ctrash'    => array( __( 'Papelera de comentarios', 'optimizador-pro' ), '', false, "FROM $c WHERE comment_approved='trash'", 'comment_ID', 'comment' ),
			'pings'     => array( __( 'Pingbacks y trackbacks', 'optimizador-pro' ), __( 'Avisos automáticos de otros sitios que te enlazan. Casi siempre son spam.', 'optimizador-pro' ), false, "FROM $c WHERE comment_type IN ('pingback','trackback')", 'comment_ID', 'comment' ),
			'transient' => array( __( 'Todos los datos temporales', 'optimizador-pro' ), __( 'También los que no vencieron. Los plugins los vuelven a crear; el sitio puede ir más lento unos minutos.', 'optimizador-pro' ), false, "FROM $wpdb->options WHERE (option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%') AND option_name NOT LIKE '%transient\\_opro\\_%' AND option_name NOT LIKE '%transient\\_timeout\\_opro\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_update\\_%'", 'option_id', array( $wpdb->options, 'option_id' ) ),
		);
		if ( ! is_multisite() || is_main_site() ) {
			$m['usermeta'] = array( __( 'Datos de usuarios que ya no existen', 'optimizador-pro' ), '', true, "FROM $wpdb->usermeta m LEFT JOIN $wpdb->users u ON u.ID=m.user_id WHERE u.ID IS NULL", 'm.umeta_id', array( $wpdb->usermeta, 'umeta_id' ) );
		}
		$as = self::table( 'actionscheduler_actions' );
		if ( $as ) {
			$old             = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
			$m['actions'] = array( __( 'Tareas viejas de WooCommerce y otros plugins', 'optimizador-pro' ), __( 'Las que ya terminaron o se cancelaron hace más de 30 días. Las pendientes y las que fallaron quedan.', 'optimizador-pro' ), true, "FROM $as WHERE status IN ('complete','canceled') AND last_attempt_gmt < '$old' AND scheduled_date_gmt < '$old'", 'action_id', 'action' );
		}
		$ws = self::table( 'woocommerce_sessions' );
		if ( $ws ) {
			$m['sessions'] = array( __( 'Carritos vencidos', 'optimizador-pro' ), __( 'Sesiones de compra que WooCommerce ya no usa.', 'optimizador-pro' ), true, "FROM $ws WHERE session_expiry < " . time(), 'session_id', array( $ws, 'session_id' ) );
		}
		return $m;
	}

	/* =====================================================================
	 * Contar
	 * ================================================================== */

	/**
	 * Cuenta todo y guarda el resultado.
	 *
	 * @return array
	 */
	public static function scan() {
		global $wpdb;
		$n = array( 'revisions' => self::extra_revisions(), 'expired' => self::expired() );
		foreach ( self::map() as $k => $x ) {
			$n[ $k ] = (int) $wpdb->get_var( "SELECT COUNT(*) {$x[3]}" );
		}
		$auto = "autoload IN ('yes','on','auto','auto-on')";
		$r    = array(
			'time'   => time(),
			'n'      => $n,
			'tables' => self::tables(),
			'auto'   => (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM $wpdb->options WHERE $auto" ),
			'top'    => (array) $wpdb->get_results( "SELECT option_name AS n, LENGTH(option_value) AS s FROM $wpdb->options WHERE $auto ORDER BY s DESC LIMIT 15", ARRAY_A ),
		);
		update_option( self::LAST, $r, false );
		return $r;
	}

	/**
	 * Última revisión.
	 *
	 * @return array|null
	 */
	public static function last() {
		$l = get_option( self::LAST );
		return is_array( $l ) && isset( $l['n'] ) ? $l : null;
	}

	/**
	 * Lista para mostrar.
	 *
	 * @return array clave => [ título, explicación, ¿seguro?, cantidad ]
	 */
	public static function items() {
		$l = self::last();
		if ( ! $l ) {
			return array();
		}
		$c   = self::config();
		$out = array(
			/* translators: %d: n */
			'revisions' => array( __( 'Revisiones viejas', 'optimizador-pro' ), sprintf( __( 'Versiones anteriores de cada página. Quedan las últimas %d de cada una y todas las de la última semana.', 'optimizador-pro' ), $c['keep'] ), true, (int) ( $l['n']['revisions'] ?? 0 ) ),
			'expired'   => array( __( 'Datos temporales vencidos', 'optimizador-pro' ), __( 'Ya no los usa nadie.', 'optimizador-pro' ), true, (int) ( $l['n']['expired'] ?? 0 ) ),
		);
		foreach ( self::map() as $k => $x ) {
			$out[ $k ] = array( $x[0], $x[1], $x[2], (int) ( $l['n'][ $k ] ?? 0 ) );
		}
		return $out;
	}

	/**
	 * Consulta de revisiones que sobran: más viejas que una semana y fuera de las últimas N de su página.
	 *
	 * @return int
	 */
	private static function extra_revisions() {
		global $wpdb;
		$n = 0;
		foreach ( self::parents( 0 ) as $r ) {
			$n += count( self::extra_of( (int) $r ) );
		}
		// Revisiones de páginas que ya no existen.
		return $n + (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts r LEFT JOIN $wpdb->posts p ON p.ID=r.post_parent WHERE r.post_type='revision' AND p.ID IS NULL" );
	}

	/**
	 * Páginas con más revisiones de las que se guardan.
	 *
	 * @param int $limit Tope (0: 20000).
	 * @return int[]
	 */
	private static function parents( $limit ) {
		global $wpdb;
		$week = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
		// Con al menos una revisión vieja: las que solo tienen recientes no aportan nada.
		return $wpdb->get_col( $wpdb->prepare( "SELECT post_parent FROM $wpdb->posts WHERE post_type='revision' AND post_parent > 0 GROUP BY post_parent HAVING COUNT(*) > %d AND MIN(post_modified_gmt) < %s LIMIT %d", self::config()['keep'], $week, $limit ? $limit : 20000 ) );
	}

	/**
	 * Revisiones de una página que sobran.
	 *
	 * @param int $id Página.
	 * @return int[]
	 */
	private static function extra_of( $id ) {
		global $wpdb;
		$week = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_modified_gmt AS t FROM $wpdb->posts WHERE post_type='revision' AND post_parent=%d ORDER BY post_modified_gmt DESC, ID DESC", $id ) );
		$out  = array();
		foreach ( array_slice( $rows, self::config()['keep'] ) as $r ) {
			if ( $r->t < $week ) {
				$out[] = (int) $r->ID;
			}
		}
		return $out;
	}

	/**
	 * Transitorios vencidos.
	 *
	 * @return int
	 */
	private static function expired() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->options WHERE (option_name LIKE '\\_transient\\_timeout\\_%' OR option_name LIKE '\\_site\\_transient\\_timeout\\_%') AND option_value < " . time() );
	}

	/**
	 * Tablas de este sitio, las más grandes primero.
	 *
	 * @return array [ [ name, size, free, engine, rows ] ]
	 */
	private static function tables() {
		global $wpdb;
		$per = '1' === (string) $wpdb->get_var( 'SELECT @@innodb_file_per_table' );
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ), ARRAY_A ) as $t ) {
			if ( empty( $t['Engine'] ) ) {
				continue; // Vistas.
			}
			// Con InnoDB en un solo archivo, Data_free es de todo el servidor.
			$free  = 'InnoDB' === $t['Engine'] && ! $per ? 0 : (int) $t['Data_free'];
			$out[] = array( 'name' => $t['Name'], 'size' => (int) $t['Data_length'] + (int) $t['Index_length'], 'free' => $free, 'engine' => $t['Engine'], 'rows' => (int) $t['Rows'] );
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b['size'] - $a['size'];
			}
		);
		return $out;
	}

	/**
	 * ¿Vale la pena compactar la tabla? Desde 1 MB libre y un 10% de su tamaño.
	 *
	 * @param array $t Tabla.
	 * @return bool
	 */
	public static function loose( $t ) {
		return $t['free'] >= MB_IN_BYTES && $t['free'] >= $t['size'] * .1;
	}

	/* =====================================================================
	 * Limpiar, por pasos
	 * ================================================================== */

	/**
	 * Empieza.
	 *
	 * @param string $what Clave de items(), "safe", "optimize" o "innodb".
	 * @param bool   $cron Desde la tarea programada.
	 * @return array|WP_Error
	 */
	public static function start( $what, $cron = false ) {
		$l     = self::last();
		$items = self::items();
		$todo  = array();
		if ( 'safe' === $what ) {
			foreach ( $items as $k => $i ) {
				if ( $i[2] && $i[3] ) {
					$todo[] = $k;
				}
			}
		} elseif ( isset( $items[ $what ] ) ) {
			$todo[] = $what;
		} elseif ( in_array( $what, array( 'optimize', 'innodb' ), true ) && $l ) {
			foreach ( $l['tables'] as $t ) {
				if ( 'optimize' === $what ? self::loose( $t ) : 'MyISAM' === $t['engine'] ) {
					$todo[] = $what . ':' . $t['name'];
				}
			}
			// Reescribir una tabla necesita lugar para una copia de la más grande.
			$room = OPRO_Space::room( 60 );
			if ( is_wp_error( $room ) ) {
				return $room;
			}
		}
		if ( ! $todo ) {
			return new WP_Error( 'opro_db', __( 'No hay nada para limpiar: tocá "Revisar la base" para contar de nuevo.', 'optimizador-pro' ) );
		}
		$j = get_option( self::JOB );
		if ( is_array( $j ) && time() - (int) $j['touched'] < 5 * MINUTE_IN_SECONDS ) {
			return new WP_Error( 'opro_db', __( 'Ya hay una limpieza en curso. Esperá unos minutos.', 'optimizador-pro' ) );
		}
		$copy = (bool) self::config()['copy'];
		foreach ( OPRO_Backup::all() as $b ) {
			if ( time() - (int) $b['time'] < HOUR_IN_SECONDS ) {
				$copy = false; // Ya hay una de recién.
			}
		}
		if ( $copy ) {
			$b = OPRO_Backup::start( 'db', $cron ? 'auto' : 'manual' );
			if ( is_wp_error( $b ) ) {
				return new WP_Error( 'opro_db', __( 'No se limpió nada, porque no se pudo copiar la base antes:', 'optimizador-pro' ) . ' ' . $b->get_error_message() );
			}
		}
		update_option( self::JOB, array( 'todo' => $todo, 'copy' => $copy, 'n' => 0, 'size' => self::size(), 'touched' => time() ), false );
		return array( 'msg' => $copy ? __( 'Copiando la base antes de limpiar…', 'optimizador-pro' ) : __( 'Limpiando…', 'optimizador-pro' ) );
	}

	/**
	 * Tamaño de la base.
	 *
	 * @return int
	 */
	private static function size() {
		return (int) array_sum( array_column( self::tables(), 'size' ) );
	}

	/**
	 * Avanza.
	 *
	 * @return array|WP_Error
	 */
	public static function step() {
		$j = get_option( self::JOB );
		if ( ! is_array( $j ) ) {
			return new WP_Error( 'opro_db', __( 'No hay una limpieza en curso.', 'optimizador-pro' ) );
		}
		$j['touched'] = time();
		if ( $j['copy'] ) {
			$r = OPRO_Backup::step();
			if ( is_wp_error( $r ) ) {
				delete_option( self::JOB );
				return new WP_Error( 'opro_db', __( 'No se limpió nada, porque no se pudo copiar la base antes:', 'optimizador-pro' ) . ' ' . $r->get_error_message() );
			}
			if ( empty( $r['finished'] ) ) {
				if ( get_transient( 'opro_backup_lock' ) ) {
					sleep( 1 );
				}
				update_option( self::JOB, $j, false );
				return array( 'msg' => __( 'Copiando la base antes de limpiar…', 'optimizador-pro' ) );
			}
			$last = get_option( 'opro_backup_last' );
			if ( ! is_array( $last ) || empty( $last['ok'] ) || $last['time'] < time() - HOUR_IN_SECONDS ) {
				delete_option( self::JOB );
				return new WP_Error( 'opro_db', __( 'No se limpió nada, porque la copia de la base no terminó bien.', 'optimizador-pro' ) );
			}
			$j['copy'] = false;
			update_option( self::JOB, $j, false );
		}
		$end = microtime( true ) + 10;
		while ( $j['todo'] && microtime( true ) < $end ) {
			$k = $j['todo'][0];
			if ( strpos( $k, ':' ) ) {
				list( $what, $table ) = explode( ':', $k, 2 );
				self::rewrite( $what, $table );
				$j['n']++;
				array_shift( $j['todo'] );
				update_option( self::JOB, $j, false );
				continue;
			}
			$d       = self::batch( $k );
			$j['n'] += $d;
			if ( ! $d ) {
				array_shift( $j['todo'] );
			}
		}
		if ( $j['todo'] ) {
			update_option( self::JOB, $j, false );
			/* translators: %s: n */
			return array( 'msg' => sprintf( __( 'Limpiando: %s hechos…', 'optimizador-pro' ), number_format_i18n( $j['n'] ) ) );
		}
		delete_option( self::JOB );
		wp_cache_flush();
		self::scan();
		$less = $j['size'] - self::size();
		/* translators: %s: n */
		$m = sprintf( __( 'Listo: %s limpiados.', 'optimizador-pro' ), number_format_i18n( $j['n'] ) );
		if ( $less > 100 * KB_IN_BYTES ) {
			/* translators: %s: size */
			$m .= ' ' . sprintf( __( 'La base pesa %s menos.', 'optimizador-pro' ), size_format( $less, 1 ) );
		}
		return array( 'done' => true, 'msg' => $m );
	}

	/**
	 * Borra una tanda.
	 *
	 * @param string $k Clave.
	 * @return int Cuántos; 0 si ya no queda nada.
	 */
	private static function batch( $k ) {
		global $wpdb;
		if ( 'expired' === $k ) {
			$n = self::expired();
			if ( $n ) {
				delete_expired_transients( true );
				$n = max( 0, $n - self::expired() );
			}
			return $n;
		}
		if ( 'revisions' === $k ) {
			$ids = $wpdb->get_col( "SELECT r.ID FROM $wpdb->posts r LEFT JOIN $wpdb->posts p ON p.ID=r.post_parent WHERE r.post_type='revision' AND p.ID IS NULL LIMIT 100" );
			if ( ! $ids ) {
				foreach ( self::parents( 200 ) as $p ) {
					$ids = array_merge( $ids, self::extra_of( (int) $p ) );
					if ( count( $ids ) >= 100 ) {
						break;
					}
				}
			}
			$n = 0;
			foreach ( array_slice( $ids, 0, 100 ) as $id ) {
				$n += wp_delete_post_revision( (int) $id ) ? 1 : 0;
			}
			return $n;
		}
		$map = self::map();
		if ( ! isset( $map[ $k ] ) ) {
			return 0;
		}
		$x   = $map[ $k ];
		$raw = is_array( $x[5] ) || 'action' === $x[5];
		$ids = array_map( 'intval', $wpdb->get_col( "SELECT {$x[4]} {$x[3]} LIMIT " . ( $raw ? 1000 : 50 ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$in = implode( ',', $ids );
		if ( is_array( $x[5] ) ) {
			return (int) $wpdb->query( "DELETE FROM {$x[5][0]} WHERE {$x[5][1]} IN ($in)" );
		}
		if ( 'action' === $x[5] ) {
			$log = self::table( 'actionscheduler_logs' );
			if ( $log ) {
				$wpdb->query( "DELETE FROM $log WHERE action_id IN ($in)" );
			}
			return (int) $wpdb->query( 'DELETE FROM ' . self::table( 'actionscheduler_actions' ) . " WHERE action_id IN ($in)" );
		}
		// Con las funciones de WordPress, para que cada plugin limpie lo suyo.
		$n = 0;
		foreach ( $ids as $id ) {
			$n += ( 'comment' === $x[5] ? wp_delete_comment( $id, true ) : wp_delete_post( $id, true ) ) ? 1 : 0;
		}
		return $n;
	}

	/**
	 * Compacta una tabla o la pasa a InnoDB.
	 *
	 * @param string $what  optimize|innodb.
	 * @param string $table Tabla.
	 */
	private static function rewrite( $what, $table ) {
		global $wpdb;
		if ( ! in_array( $table, array_column( self::tables(), 'name' ), true ) ) {
			return;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$t = '`' . str_replace( '`', '``', $table ) . '`';
		if ( 'innodb' === $what ) {
			$wpdb->query( "ALTER TABLE $t ENGINE=InnoDB" );
		} else {
			$wpdb->get_results( "OPTIMIZE TABLE $t" );
		}
	}

	/* =====================================================================
	 * Automática
	 * ================================================================== */

	/**
	 * Tarea diaria: limpia lo seguro una vez por semana o por mes.
	 */
	public static function daily() {
		$c = self::config();
		if ( ! $c['auto'] ) {
			return;
		}
		$last = (int) get_option( 'opro_db_auto', 0 );
		if ( time() - $last < ( 'week' === $c['auto'] ? 7 : 30 ) * DAY_IN_SECONDS - 6 * HOUR_IN_SECONDS || OPRO_Backup::job() ) {
			return;
		}
		update_option( 'opro_db_auto', time(), false );
		self::scan();
		$r = self::start( 'safe', true );
		if ( ! is_wp_error( $r ) ) {
			delete_option( 'opro_db_err' );
			wp_schedule_single_event( time() + 60, self::HOOK );
		} elseif ( self::pending() ) {
			self::failed( $r );
		}
	}

	/**
	 * ¿Queda algo sin riesgo para limpiar?
	 *
	 * @return bool
	 */
	private static function pending() {
		foreach ( self::items() as $i ) {
			if ( $i[2] && $i[3] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * La automática no se pudo hacer: se muestra en la pestaña y se reintenta mañana.
	 *
	 * @param WP_Error $e Motivo.
	 */
	private static function failed( $e ) {
		update_option( 'opro_db_err', array( 'time' => time(), 'msg' => $e->get_error_message() ), false );
		delete_option( 'opro_db_auto' );
	}

	/**
	 * Paso de la limpieza automática.
	 */
	public static function cron() {
		$r = self::step();
		if ( ! is_wp_error( $r ) && empty( $r['done'] ) ) {
			wp_schedule_single_event( time() + 60, self::HOOK );
		} elseif ( is_wp_error( $r ) ) {
			self::failed( $r );
		}
	}
}
