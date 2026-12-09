<?php
/**
 * Informe mensual por correo (v2.6): velocidad, Google, IA, contactos, salud SEO, seguridad,
 * lo que se hizo y lo que queda. Pensado para mandárselo al cliente.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Informe.
 */
class OPRO_Report {

	const OPTION = 'opro_report';

	/**
	 * Configuración.
	 *
	 * @return array [ on, to, last ]
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'on'   => false,
				'to'   => '',
				'last' => '',
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * Guarda.
	 *
	 * @param bool   $on Activo.
	 * @param string $to Destinatarios (separados por coma).
	 * @return array|WP_Error
	 */
	public static function save( $on, $to ) {
		$list = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $to ) as $e ) {
			$e = sanitize_email( $e );
			if ( is_email( $e ) ) {
				$list[] = $e;
			}
		}
		if ( $on && ! $list ) {
			return new WP_Error( 'opro', __( 'Escribí al menos un correo válido.', 'optimizador-pro' ) );
		}
		$c       = self::config();
		$c['on'] = (bool) $on;
		$c['to'] = implode( ', ', array_slice( array_unique( $list ), 0, 5 ) );
		update_option( self::OPTION, $c, false );
		return array( 'changed' => array( $on ? __( 'Listo: el informe sale el primer día de cada mes.', 'optimizador-pro' ) : __( 'Informe mensual apagado.', 'optimizador-pro' ) ) );
	}

	/**
	 * Tarea diaria: el primer día del mes (o el primero que corra) manda el del mes anterior.
	 */
	public static function maybe_send() {
		$c = self::config();
		if ( ! $c['on'] || '' === $c['to'] ) {
			return;
		}
		$month = wp_date( 'Y-m' );
		if ( $c['last'] === $month ) {
			return;
		}
		if ( self::send( $c['to'] ) ) {
			$c['last'] = $month;
			update_option( self::OPTION, $c, false );
		}
	}

	/**
	 * Envía el informe.
	 *
	 * @param string $to Destinatarios.
	 * @return bool
	 */
	public static function send( $to ) {
		$r = self::build();
		return wp_mail( array_map( 'trim', explode( ',', $to ) ), $r[0], $r[1], array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Variación en texto.
	 *
	 * @param float $now  Actual.
	 * @param float $prev Anterior.
	 * @param bool  $less_better Menor es mejor (posición).
	 * @return string HTML.
	 */
	private static function delta( $now, $prev, $less_better = false ) {
		if ( ! $prev ) {
			return '';
		}
		$pct  = ( $now - $prev ) / $prev * 100;
		$good = $less_better ? $pct < 0 : $pct > 0;
		if ( abs( $pct ) < 1 ) {
			return ' <span style="color:#666">(=)</span>';
		}
		return ' <span style="color:' . ( $good ? '#0a7d32' : '#b32d2e' ) . '">(' . ( $pct > 0 ? '+' : '' ) . esc_html( number_format_i18n( $pct, 0 ) ) . '%)</span>';
	}

	/**
	 * Arma el informe (asunto y HTML).
	 *
	 * @return array [ subject, html ]
	 */
	public static function build() {
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$month = wp_date( 'F Y', strtotime( 'first day of last month' ) );
		$rows  = array();
		$h     = function ( $t ) {
			return '<h2 style="font-size:17px;margin:26px 0 8px;color:#1d2327;border-bottom:1px solid #ddd;padding-bottom:4px">' . esc_html( $t ) . '</h2>';
		};
		$li    = function ( $items ) {
			return $items ? '<ul style="margin:0;padding-left:20px">' . implode( '', array_map( function ( $x ) {
				return '<li style="margin:3px 0">' . $x . '</li>';
			}, $items ) ) . '</ul>' : '<p style="color:#666">—</p>';
		};

		// Velocidad.
		$psi = OPRO_Assist::psi_history();
		if ( $psi ) {
			$last = end( $psi );
			$prev = null;
			foreach ( $psi as $e ) {
				if ( $e['time'] <= $last['time'] - 25 * DAY_IN_SECONDS ) {
					$prev = $e;
				}
			}
			$items = array();
			if ( null !== $last['m'] ) {
				/* translators: %d: score */
				$items[] = sprintf( esc_html__( 'Celular: %d/100', 'optimizador-pro' ), (int) $last['m'] ) . ( $prev && null !== $prev['m'] ? self::delta( $last['m'], $prev['m'] ) : '' );
			}
			if ( null !== $last['d'] ) {
				/* translators: %d: score */
				$items[] = sprintf( esc_html__( 'Computadora: %d/100', 'optimizador-pro' ), (int) $last['d'] ) . ( $prev && null !== $prev['d'] ? self::delta( $last['d'], $prev['d'] ) : '' );
			}
			$rows[] = $h( __( 'Velocidad (PageSpeed)', 'optimizador-pro' ) ) . $li( $items );
		}

		// Google.
		if ( class_exists( 'OPRO_Google' ) && OPRO_Google::connected() ) {
			$g     = OPRO_Google::report( 28 );
			$items = array();
			if ( ! empty( $g['gsc']['totals'] ) ) {
				$a = $g['gsc']['totals']['actual'];
				$b = $g['gsc']['totals']['anterior'];
				/* translators: %s: n */
				$items[] = sprintf( esc_html__( 'Clics desde Google: %s', 'optimizador-pro' ), esc_html( number_format_i18n( $a['clicks'] ) ) ) . self::delta( $a['clicks'], $b['clicks'] );
				/* translators: %s: n */
				$items[] = sprintf( esc_html__( 'Veces que apareciste en Google: %s', 'optimizador-pro' ), esc_html( number_format_i18n( $a['impressions'] ) ) ) . self::delta( $a['impressions'], $b['impressions'] );
				/* translators: %s: position */
				$items[] = sprintf( esc_html__( 'Posición promedio: %s', 'optimizador-pro' ), esc_html( number_format_i18n( $a['position'], 1 ) ) ) . self::delta( $a['position'], $b['position'], true );
				foreach ( array_slice( (array) ( $g['gsc']['query'] ?? array() ), 0, 5 ) as $q ) {
					/* translators: 1: query, 2: clicks */
					$items[] = sprintf( esc_html__( 'Búsqueda: "%1$s" (%2$d clics)', 'optimizador-pro' ), esc_html( $q[0] ), (int) $q[1] );
				}
			}
			if ( $items ) {
				$rows[] = $h( __( 'Google (últimos 28 días)', 'optimizador-pro' ) ) . $li( $items );
			}
		}

		// IA y contactos.
		$now   = OPRO_Visibility::totals( 30 );
		$bef   = OPRO_Visibility::totals( 30, 30 );
		$items = array();
		foreach ( $now['ref'] as $k => $n ) {
			/* translators: 1: AI, 2: n */
			$items[] = sprintf( esc_html__( 'Personas que llegaron desde %1$s: %2$d', 'optimizador-pro' ), esc_html( $k ), (int) $n ) . self::delta( $n, $bef['ref'][ $k ] ?? 0 );
		}
		$ai_bots = array_diff_key( $now['bots'], array_flip( array( 'Googlebot', 'Bingbot' ) ) );
		if ( $ai_bots ) {
			$parts = array();
			foreach ( $ai_bots as $k => $n ) {
				$parts[] = esc_html( $k ) . ' ' . (int) $n;
			}
			/* translators: %s: list */
			$items[] = sprintf( esc_html__( 'Visitas de robots de IA (mínimo, sin contar las páginas en caché): %s', 'optimizador-pro' ), implode( ' · ', $parts ) );
		}
		$pm   = wp_date( 'Y-m', strtotime( 'first day of last month' ) );
		$pres = OPRO_Visibility::presence( $pm );
		if ( null === $pres['pct'] ) {
			$pres = OPRO_Visibility::presence( wp_date( 'Y-m' ) );
		}
		if ( null !== $pres['pct'] ) {
			/* translators: 1: pct, 2: hits, 3: total */
			$items[] = sprintf( esc_html__( 'Presencia en respuestas de IA (control manual): %1$d%% (%2$d de %3$d)', 'optimizador-pro' ), $pres['pct'], $pres['hits'], $pres['total'] );
		}
		if ( OPRO_Settings::on( 'ai_visits' ) || $items ) {
			$rows[] = $h( __( 'Inteligencia artificial (últimos 30 días)', 'optimizador-pro' ) ) . $li( $items ? $items : array( esc_html__( 'Todavía no hay visitas registradas desde IA.', 'optimizador-pro' ) ) );
		}
		$ln = OPRO_Visibility::leads_split( $now['lead'] );
		$lb = OPRO_Visibility::leads_split( $bef['lead'] );
		if ( $ln['total'] || $lb['total'] ) {
			/* translators: %d: n */
			$items = array( '<strong>' . sprintf( esc_html__( 'Total: %d', 'optimizador-pro' ), $ln['total'] ) . '</strong>' . self::delta( $ln['total'], $lb['total'] ) );
			foreach ( $ln['by_type'] as $k => $n ) {
				$items[] = esc_html( $k ) . ': ' . (int) $n;
			}
			$src = array();
			foreach ( $ln['by_source'] as $k => $n ) {
				$src[] = esc_html( $k ) . ' ' . (int) $n;
			}
			if ( $src ) {
				/* translators: %s: list */
				$items[] = sprintf( esc_html__( 'Según de dónde vinieron: %s', 'optimizador-pro' ), implode( ' · ', $src ) );
			}
			$rows[] = $h( __( 'Contactos desde la web (últimos 30 días)', 'optimizador-pro' ) ) . $li( $items );
		}

		// Salud SEO.
		$sh = OPRO_SiteHealth::result();
		if ( $sh && null !== $sh['score'] ) {
			/* translators: 1: score, 2: errors, 3: warnings, 4: date */
			$rows[] = $h( __( 'Salud SEO del sitio', 'optimizador-pro' ) ) . $li( array( sprintf( esc_html__( '%1$d%% · %2$d errores y %3$d advertencias (revisión del %4$s)', 'optimizador-pro' ), $sh['score'], $sh['errors'], $sh['warns'], esc_html( wp_date( 'd/m/Y', $sh['time'] ) ) ) ) );
		}

		// Seguridad.
		if ( class_exists( 'OPRO_Logs' ) ) {
			$cnt = array();
			foreach ( OPRO_Logs::filter( OPRO_Logs::all(), '', 30, '' ) as $e ) {
				$cnt[ $e['cat'] ] = ( $cnt[ $e['cat'] ] ?? 0 ) + (int) $e['count'];
			}
			$labels = array(
				'ataque'  => __( 'Ataques bloqueados', 'optimizador-pro' ),
				'spam'    => __( 'Spam frenado', 'optimizador-pro' ),
				'ingreso' => __( 'Eventos de ingreso (incluye intentos fallidos)', 'optimizador-pro' ),
			);
			$items  = array();
			foreach ( $labels as $k => $l ) {
				if ( ! empty( $cnt[ $k ] ) ) {
					$items[] = esc_html( $l ) . ': ' . (int) $cnt[ $k ];
				}
			}
			if ( $items ) {
				$rows[] = $h( __( 'Seguridad (últimos 30 días)', 'optimizador-pro' ) ) . $li( $items );
			}
		}

		// Trabajo hecho y pendiente.
		$done = array();
		foreach ( OPRO_Changes::all() as $c ) {
			if ( empty( $c['undone'] ) && (int) $c['time'] >= time() - 31 * DAY_IN_SECONDS ) {
				$done[] = esc_html( wp_date( 'd/m', $c['time'] ) . ' · ' . $c['label'] );
			}
		}
		$rows[] = $h( __( 'Mejoras aplicadas este mes', 'optimizador-pro' ) ) . $li( array_slice( $done, 0, 20 ) );
		$pend   = array();
		foreach ( array_slice( OPRO_Pilot::pending(), 0, 8 ) as $it ) {
			$pend[] = esc_html( $it['title'] );
		}
		$rows[] = $h( __( 'Pendiente', 'optimizador-pro' ) ) . $li( $pend );

		/* translators: 1: site, 2: month */
		$subject = sprintf( __( '[%1$s] Informe del sitio · %2$s', 'optimizador-pro' ), $site, $month );
		$html    = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:640px;margin:0 auto;color:#1d2327;font-size:14px;line-height:1.5">'
			. '<h1 style="font-size:21px;margin:0 0 4px">' . esc_html( $site ) . '</h1>'
			/* translators: %s: month */
			. '<p style="color:#666;margin:0 0 10px">' . esc_html( sprintf( __( 'Informe mensual · %s', 'optimizador-pro' ), $month ) ) . ' · <a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</a></p>'
			. implode( '', $rows )
			. '<p style="color:#888;font-size:12px;margin-top:28px">' . esc_html__( 'Generado por Optimizador Pro. Los números de IA y contactos se miden en el sitio (sin cookies); las visitas de robots son un mínimo porque las páginas en caché no pasan por WordPress.', 'optimizador-pro' ) . '</p></div>';
		return array( $subject, $html );
	}
}
