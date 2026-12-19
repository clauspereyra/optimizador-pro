<?php
/**
 * Escudo antispam (v1.9): listas negras públicas, bloqueo por país de cualquier
 * envío, botón "Es spam" y resumen semanal.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Escudo.
 */
class OPRO_Shield {

	const LIST_OPTION = 'opro_blocklist';
	const ON_OPTION   = 'opro_bl_on';
	const STATS       = 'opro_shield_stats';

	/**
	 * Rangos en memoria (por pedido).
	 *
	 * @var array|null
	 */
	private static $ranges = null;

	/**
	 * Enganches.
	 */
	public static function init() {
		add_action( 'opro_daily', array( __CLASS__, 'daily' ), 30 );
		self::post_guard();
	}

	/* =====================================================================
	 * Listas negras públicas
	 * ================================================================== */

	/**
	 * ¿Están activas?
	 *
	 * @return bool
	 */
	public static function bl_on() {
		return (bool) get_option( self::ON_OPTION );
	}

	/**
	 * Estado de la lista descargada.
	 *
	 * @return array
	 */
	public static function bl_state() {
		$s = get_option( self::LIST_OPTION, array() );
		return array_merge(
			array(
				'time'   => 0,
				'n'      => 0,
				'ranges' => array(),
				'src'    => array(),
				'err'    => '',
			),
			is_array( $s ) ? $s : array()
		);
	}

	/**
	 * Enciende o apaga (al encender, descarga).
	 *
	 * @param bool $on Encender.
	 * @return array|WP_Error Estado.
	 */
	public static function bl_set( $on ) {
		update_option( self::ON_OPTION, $on ? 1 : 0, true );
		if ( ! $on ) {
			return self::bl_state();
		}
		return self::refresh();
	}

	/**
	 * Descarga y une las listas (Spamhaus DROP y StopForumSpam "toxic").
	 *
	 * @return array|WP_Error Estado.
	 */
	public static function refresh() {
		$sources = array(
			'Spamhaus DROP'          => array( 'https://www.spamhaus.org/drop/drop_v4.json', 'https://www.spamhaus.org/drop/drop.txt' ),
			'StopForumSpam (tóxicas)' => array( 'https://www.stopforumspam.com/downloads/toxic_ip_cidr.txt' ),
		);
		$ranges = array();
		$ok     = array();
		$errs   = array();
		foreach ( $sources as $name => $urls ) {
			$got = false;
			foreach ( $urls as $u ) {
				$r = wp_remote_get( $u, array( 'timeout' => 20 ) );
				if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
					continue;
				}
				$n = self::parse( (string) wp_remote_retrieve_body( $r ), $ranges );
				if ( $n > 0 ) {
					$ok[ $name ] = $n;
					$got         = true;
					break;
				}
			}
			if ( ! $got ) {
				$errs[] = $name;
			}
		}
		$prev = self::bl_state();
		if ( ! $ranges ) {
			$prev['err'] = __( 'No se pudieron descargar las listas (el hosting puede bloquear la conexión). Se vuelve a intentar mañana.', 'optimizador-pro' );
			update_option( self::LIST_OPTION, $prev, false );
			return new WP_Error( 'opro_bl', $prev['err'] );
		}
		usort(
			$ranges,
			function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		// Une rangos que se pisan.
		$merged = array();
		foreach ( $ranges as $r ) {
			$last = count( $merged ) - 1;
			if ( $last >= 0 && $r[0] <= $merged[ $last ][1] + 1 ) {
				$merged[ $last ][1] = max( $merged[ $last ][1], $r[1] );
			} else {
				$merged[] = $r;
			}
		}
		$state = array(
			'time'   => time(),
			'n'      => count( $merged ),
			'ranges' => array_slice( $merged, 0, 30000 ),
			'src'    => $ok,
			'err'    => $errs ? sprintf( /* translators: %s: list */ __( 'No se pudo descargar: %s.', 'optimizador-pro' ), implode( ', ', $errs ) ) : '',
		);
		update_option( self::LIST_OPTION, $state, false );
		self::$ranges = null;
		return $state;
	}

	/**
	 * Saca los rangos IPv4 de un texto (CIDR por línea o JSON por línea).
	 *
	 * @param string $body   Texto.
	 * @param array  $ranges Rangos (se agregan).
	 * @return int Cantidad agregada.
	 */
	public static function parse( $body, &$ranges ) {
		$n = 0;
		if ( ! preg_match_all( '#\b(\d{1,3}(?:\.\d{1,3}){3})(?:/(\d{1,2}))?\b#', $body, $m, PREG_SET_ORDER ) ) {
			return 0;
		}
		foreach ( $m as $row ) {
			$start = ip2long( $row[1] );
			$bits  = isset( $row[2] ) && '' !== $row[2] ? (int) $row[2] : 32;
			if ( false === $start || $bits < 8 || $bits > 32 ) {
				continue; // Nunca redes gigantes (un error en la lista no puede bloquear medio internet).
			}
			$mask     = $bits ? ( ~0 << ( 32 - $bits ) ) & 0xFFFFFFFF : 0;
			$start    = $start & $mask;
			$end      = $start + ( 2 ** ( 32 - $bits ) ) - 1;
			$ranges[] = array( $start, $end );
			$n++;
		}
		return $n;
	}

	/**
	 * ¿La IP está en la lista? (búsqueda binaria).
	 *
	 * @param string $ip IP.
	 * @return bool
	 */
	public static function listed( $ip ) {
		$l = ip2long( (string) $ip );
		if ( false === $l ) {
			return false; // IPv6: las listas son de IPv4.
		}
		if ( null === self::$ranges ) {
			$s            = self::bl_state();
			self::$ranges = $s['ranges'];
		}
		$lo = 0;
		$hi = count( self::$ranges ) - 1;
		while ( $lo <= $hi ) {
			$mid = ( $lo + $hi ) >> 1;
			$r   = self::$ranges[ $mid ];
			if ( $l < $r[0] ) {
				$hi = $mid - 1;
			} elseif ( $l > $r[1] ) {
				$lo = $mid + 1;
			} else {
				return true;
			}
		}
		return false;
	}

	/* =====================================================================
	 * Bloqueo por país de cualquier envío
	 * ================================================================== */

	/**
	 * Corta cualquier envío (POST) desde un país no permitido, venga del plugin que venga.
	 */
	public static function post_guard() {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
			return;
		}
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		$c = OPRO_Antispam::config();
		if ( empty( $c['geo_on'] ) || empty( $c['geo_post'] ) ) {
			return;
		}
		if ( is_user_logged_in() ) {
			return; // Quien tiene sesión ya pasó por el ingreso.
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$act  = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		// El ingreso tiene su propia protección; los avisos de pagos y webhooks llegan de servidores de otros países.
		// v2.9.1: se mira solo la ruta (antes "?paypal=1" en la dirección salteaba el bloqueo).
		if ( ( 'wp-login.php' === basename( $path ) && ! in_array( $act, array( 'register', 'lostpassword' ), true ) ) || 'xmlrpc.php' === basename( $path ) ) {
			return;
		}
		$route = isset( $_GET['rest_route'] ) ? (string) wp_unslash( $_GET['rest_route'] ) : '';
		$pay   = '#/(?:wc-api|ipn|[^/]*(?:webhook|notification|callback|mercadopago|stripe|paypal)[^/]*)(?:/|$)#i';
		if ( isset( $_GET['wc-api'] ) || preg_match( $pay, $path ) || ( '' !== $route && preg_match( $pay, $route ) ) ) {
			return;
		}
		$fw = class_exists( 'OPRO_Firewall' ) ? OPRO_Firewall::config() : array( 'skip_urls' => '' );
		if ( OPRO_Firewall::uri_skipped( (string) $fw['skip_urls'] ) ) {
			return;
		}
		// phpcs:enable
		$ip = OPRO_Activity::ip();
		if ( OPRO_Firewall::is_loopback( $ip ) ) {
			return;
		}
		$why = OPRO_Antispam::geo_reason( $ip );
		if ( '' === $why ) {
			return;
		}
		self::count( 'geo' );
		OPRO_Antispam::log_external( 'envío', strtok( $uri, '?' ), $ip, '', $why );
		OPRO_Firewall::deny( 403, $ip, 'geo' );
	}

	/**
	 * Suma al contador del día.
	 *
	 * @param string $kind bl|geo.
	 */
	public static function count( $kind ) {
		$s   = get_option( self::STATS, array() );
		$s   = is_array( $s ) ? $s : array();
		$day = gmdate( 'Y-m-d' );
		$s[ $day ][ $kind ] = ( $s[ $day ][ $kind ] ?? 0 ) + 1;
		if ( $s[ $day ][ $kind ] > 100000 ) {
			return; // Bajo un ataque grande no se sigue escribiendo.
		}
		krsort( $s );
		update_option( self::STATS, array_slice( $s, 0, 30, true ), false );
	}

	/**
	 * Totales de los últimos días.
	 *
	 * @param int $days Días.
	 * @return array [ bl, geo ]
	 */
	public static function totals( $days = 7 ) {
		$t   = array(
			'bl'  => 0,
			'geo' => 0,
		);
		$min = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		$s   = get_option( self::STATS, array() );
		foreach ( is_array( $s ) ? $s : array() as $d => $v ) {
			if ( $d >= $min ) {
				$t['bl']  += (int) ( $v['bl'] ?? 0 );
				$t['geo'] += (int) ( $v['geo'] ?? 0 );
			}
		}
		return $t;
	}

	/* =====================================================================
	 * "Es spam"
	 * ================================================================== */

	/**
	 * Bloquea para siempre la IP y el correo de un envío que se coló.
	 *
	 * @param string $ip    IP.
	 * @param string $email Correo.
	 * @return array Lo bloqueado.
	 */
	public static function report( $ip, $email ) {
		$c    = OPRO_Antispam::config();
		$deny = array_filter( array_map( 'trim', explode( "\n", (string) $c['deny'] ) ) );
		$done = array();
		foreach ( array( $ip, $email ) as $v ) {
			$v = strtolower( trim( (string) $v ) );
			if ( '' === $v || '0.0.0.0' === $v || ( filter_var( $v, FILTER_VALIDATE_IP ) && OPRO_Firewall::is_self_ip( $v ) ) ) {
				continue;
			}
			if ( ! in_array( $v, $deny, true ) ) {
				$deny[] = $v;
			}
			$done[] = $v;
		}
		$c['deny'] = implode( "\n", array_slice( $deny, -500 ) );
		update_option( OPRO_Antispam::OPTION, $c, true );
		if ( $ip && filter_var( $ip, FILTER_VALIDATE_IP ) && ! OPRO_Firewall::is_self_ip( $ip ) ) {
			OPRO_Firewall::ban( $ip, __( 'Marcado como spam', 'optimizador-pro' ) );
		}
		return $done;
	}

	/* =====================================================================
	 * Tarea diaria y resumen semanal
	 * ================================================================== */

	/**
	 * Tarea diaria: actualiza las listas y, los lunes, manda el resumen.
	 */
	public static function daily() {
		if ( self::bl_on() ) {
			$s = self::bl_state();
			if ( time() - (int) $s['time'] > 20 * HOUR_IN_SECONDS ) {
				self::refresh();
			}
		}
		$c = OPRO_Antispam::config();
		if ( ! empty( $c['weekly'] ) && 1 === (int) wp_date( 'N' ) && time() - (int) get_option( 'opro_shield_weekly', 0 ) > 6 * DAY_IN_SECONDS ) {
			if ( self::weekly_send() ) {
				update_option( 'opro_shield_weekly', time(), false );
			}
		}
	}

	/**
	 * Datos de la semana.
	 *
	 * @return array
	 */
	public static function weekly_data() {
		$min  = time() - 7 * DAY_IN_SECONDS;
		$data = array(
			'forms'   => 0,
			'reasons' => array(),
			'cc'      => array(),
			'held'    => 0,
			'sources' => array(),
			'sent'    => 0,
		);
		foreach ( OPRO_Antispam::entries() as $e ) {
			if ( $e['time'] < $min ) {
				continue;
			}
			$data['forms']++;
			$r                     = preg_replace( '/\s*\(.*$/', '', $e['reason'] );
			$data['reasons'][ $r ] = ( $data['reasons'][ $r ] ?? 0 ) + 1;
			if ( ! empty( $e['cc'] ) ) {
				$data['cc'][ $e['cc'] ] = ( $data['cc'][ $e['cc'] ] ?? 0 ) + 1;
			}
		}
		foreach ( OPRO_Mailguard::entries() as $e ) {
			if ( $e['time'] < $min ) {
				continue;
			}
			if ( in_array( $e['status'], array( 'held', 'held_old' ), true ) ) {
				$data['held']++;
				$data['sources'][ $e['source'] ] = ( $data['sources'][ $e['source'] ] ?? 0 ) + 1;
			} else {
				$data['sent']++;
			}
		}
		arsort( $data['reasons'] );
		arsort( $data['cc'] );
		arsort( $data['sources'] );
		$data += self::totals( 7 );
		return $data;
	}

	/**
	 * Manda el resumen semanal.
	 *
	 * @return bool
	 */
	public static function weekly_send() {
		$d     = self::weekly_data();
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$total = $d['forms'] + $d['held'] + $d['bl'];
		/* translators: 1: site, 2: n */
		$subject = sprintf( __( '[%1$s] Resumen semanal de spam: %2$d intentos frenados', 'optimizador-pro' ), $host, $total );
		$top     = function ( $arr ) {
			$out = array();
			foreach ( array_slice( $arr, 0, 5, true ) as $k => $n ) {
				$out[] = '  • ' . $k . ': ' . $n;
			}
			return $out ? implode( "\n", $out ) : '  —';
		};
		$b  = __( 'Resumen de los últimos 7 días de Optimizador Pro:', 'optimizador-pro' ) . "\n\n";
		/* translators: %d: n */
		$b .= sprintf( __( 'Envíos de formularios, comentarios y registros frenados: %d', 'optimizador-pro' ), $d['forms'] ) . "\n" . $top( $d['reasons'] ) . "\n\n";
		/* translators: 1: held, 2: sent */
		$b .= sprintf( __( 'Correos de spam retenidos por el Guardián: %1$d (salieron normal: %2$d)', 'optimizador-pro' ), $d['held'], $d['sent'] ) . "\n" . $top( $d['sources'] ) . "\n\n";
		/* translators: 1: blocklist, 2: country */
		$b .= sprintf( __( 'Pedidos bloqueados por listas negras: %1$d · envíos desde países no permitidos: %2$d', 'optimizador-pro' ), $d['bl'], $d['geo'] ) . "\n\n";
		$b .= __( 'Países de donde vino el spam:', 'optimizador-pro' ) . "\n" . $top( $d['cc'] ) . "\n\n";
		if ( ! $total ) {
			$b .= __( 'No hubo intentos de spam esta semana. Si igual te llegan correos de spam, no salen del sitio: revisá el filtro de spam del correo y el DMARC del dominio.', 'optimizador-pro' ) . "\n\n";
		}
		$b .= add_query_arg( array( 'page' => 'optimizador-pro', 'tab' => 'proteccion' ), admin_url( 'admin.php' ) ) . "#opro-pr-spam\n";
		return wp_mail( get_option( 'admin_email' ), $subject, $b );
	}
}
