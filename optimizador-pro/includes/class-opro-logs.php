<?php
/**
 * Registros (v2.0.2): ataques, spam, correos, avisos, actividad, archivos y
 * cambios del plugin en una sola lista, con filtros y descarga CSV.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registros.
 */
class OPRO_Logs {

	/**
	 * Categorías.
	 *
	 * @return array clave => [ nombre, color ]
	 */
	public static function cats() {
		return array(
			'ataque'    => array( __( 'Ataques', 'optimizador-pro' ), 'fail' ),
			'spam'      => array( __( 'Spam', 'optimizador-pro' ), 'warn' ),
			'correo'    => array( __( 'Correos', 'optimizador-pro' ), 'info' ),
			'ingreso'   => array( __( 'Ingresos', 'optimizador-pro' ), 'info' ),
			'aviso'     => array( __( 'Avisos', 'optimizador-pro' ), 'fail' ),
			'actividad' => array( __( 'Actividad', 'optimizador-pro' ), 'info' ),
			'archivos'  => array( __( 'Archivos', 'optimizador-pro' ), 'warn' ),
			'cambio'    => array( __( 'Cambios del plugin', 'optimizador-pro' ), 'ok' ),
		);
	}

	/**
	 * Todos los eventos, del más nuevo al más viejo.
	 *
	 * @return array [ time, cat, level, title, detail, ip, cc, extra ]
	 */
	public static function all() {
		$out = array();
		$add = function ( $time, $cat, $level, $title, $detail = '', $ip = '', $cc = '', $count = 1 ) use ( &$out ) {
			$out[] = array(
				'time'   => (int) $time,
				'cat'    => $cat,
				'level'  => $level,
				'title'  => (string) $title,
				'detail' => (string) $detail,
				'ip'     => (string) $ip,
				'cc'     => (string) $cc,
				'count'  => max( 1, (int) $count ),
			);
		};

		// Firewall: ataques e IPs bloqueadas.
		if ( class_exists( 'OPRO_Firewall' ) ) {
			foreach ( OPRO_Firewall::entries() as $e ) {
				$add(
					$e['last'],
					'ataque',
					in_array( $e['rule'], array( 'seo_bot', 'test' ), true ) ? 'info' : ( $e['blocked'] ? 'fail' : 'warn' ),
					$e['label'] . ( $e['blocked'] ? '' : ' (' . __( 'solo registrado', 'optimizador-pro' ) . ')' ),
					trim( $e['uri'] . ( '' !== (string) $e['sample'] ? ' · ' . $e['sample'] : '' ) . ( ! empty( $e['ua'] ) ? ' · ' . $e['ua'] : '' ) ),
					$e['ip'],
					'',
					$e['count']
				);
			}
			foreach ( OPRO_Firewall::bans() as $ip => $b ) {
				/* translators: %s: date */
				$add( $b['since'], 'ataque', 'fail', __( 'IP bloqueada', 'optimizador-pro' ), $b['reason'] . ' · ' . sprintf( __( 'hasta %s', 'optimizador-pro' ), wp_date( 'd/m H:i', $b['until'] ) ), $ip );
			}
		}
		// Antispam.
		foreach ( OPRO_Antispam::entries() as $e ) {
			$ctx = array(
				'cf7'        => 'Contact Form 7',
				'elementor'  => 'Elementor',
				'comentario' => __( 'comentario', 'optimizador-pro' ),
				'registro'   => __( 'registro', 'optimizador-pro' ),
			);
			$where = ( $ctx[ $e['ctx'] ] ?? $e['ctx'] ) . ( $e['form'] ? ' · ' . $e['form'] : '' );
			$add( $e['time'], 'spam', 'block' === ( $e['mode'] ?? 'block' ) ? 'warn' : 'info', $e['reason'] . ( 'log' === ( $e['mode'] ?? '' ) ? ' (' . __( 'solo registrado', 'optimizador-pro' ) . ')' : '' ), trim( $where . ( $e['email'] ? ' · ' . $e['email'] : '' ) . ( $e['text'] ? ' · ' . $e['text'] : '' ) ), $e['ip'], $e['cc'] ?? '' );
		}
		// Guardián de correos.
		$st = array(
			'sent'     => __( 'Correo enviado', 'optimizador-pro' ),
			'failed'   => __( 'Correo que no salió', 'optimizador-pro' ),
			'held'     => __( 'Correo de spam retenido', 'optimizador-pro' ),
			'held_old' => __( 'Correo de spam retenido', 'optimizador-pro' ),
			'released' => __( 'Correo retenido enviado igual', 'optimizador-pro' ),
			'reported' => __( 'Correo marcado como spam', 'optimizador-pro' ),
		);
		foreach ( OPRO_Mailguard::entries() as $e ) {
			$bad = in_array( $e['status'], array( 'held', 'held_old', 'reported' ), true );
			$add( $e['time'], $bad ? 'spam' : 'correo', $bad ? 'warn' : ( 'failed' === $e['status'] ? 'warn' : 'ok' ), ( $st[ $e['status'] ] ?? $e['status'] ) . ': ' . $e['subject'], trim( $e['source'] . ' · ' . $e['where'] . ( $e['reason'] ? ' · ' . $e['reason'] : '' ) . ( ! empty( $e['email'] ) ? ' · ' . $e['email'] : '' ) . ' → ' . $e['to'] ), $e['ip'] );
		}
		// Avisos inmediatos.
		foreach ( OPRO_Alerts::entries() as $a ) {
			$add( $a['time'], 'aviso', 'fail', ucfirst( $a['title'] ), $a['body'], $a['ip'] );
		}
		// Registro de actividad (ingresos, usuarios, plugins).
		if ( class_exists( 'OPRO_Activity' ) ) {
			$types = OPRO_Activity::types();
			foreach ( OPRO_Activity::all() as $e ) {
				$t     = isset( $types[ $e['type'] ] ) ? $types[ $e['type'] ] : array( $e['type'], 'info' );
				$login = in_array( $e['type'], array( 'login', 'login_fail', 'lockout', '2fa_fail', 'new_ip' ), true );
				$add( $e['time'], $login ? 'ingreso' : ( 'blocked' === $e['type'] ? 'ataque' : 'actividad' ), $t[1], $t[0], trim( ( $e['user'] ? $e['user'] : '' ) . ( $e['user'] && '' !== trim( (string) $e['msg'] ) ? ' · ' : '' ) . $e['msg'] ), $e['ip'], '', $e['count'] ?? 1 );
			}
		}
		// Monitor de archivos.
		if ( class_exists( 'OPRO_Monitor' ) ) {
			foreach ( OPRO_Monitor::log() as $e ) {
				$c = (array) $e['counts'];
				/* translators: 1: new, 2: modified, 3: deleted */
				$d = sprintf( __( '%1$d nuevos, %2$d modificados, %3$d borrados', 'optimizador-pro' ), $c[0] ?? 0, $c[1] ?? 0, $c[2] ?? 0 );
				$files = array_slice( array_merge( (array) $e['new'], (array) $e['modified'] ), 0, 5 );
				$names = array();
				foreach ( $files as $f ) {
					$names[] = is_array( $f ) ? (string) reset( $f ) : (string) $f;
				}
				$add( $e['time'], 'archivos', ! empty( $e['serious'] ) ? 'fail' : 'warn', ! empty( $e['by_update'] ) ? __( 'Archivos cambiados (actualización)', 'optimizador-pro' ) : __( 'Archivos cambiados', 'optimizador-pro' ), $d . ( $names ? ': ' . implode( ', ', $names ) : '' ) );
			}
		}
		// Cambios hechos por el plugin.
		foreach ( OPRO_Changes::all() as $c ) {
			$u = ! empty( $c['user'] ) ? get_userdata( (int) $c['user'] ) : null;
			$add( $c['time'], 'cambio', 'ok', $c['label'] . ( ! empty( $c['undone'] ) ? ' (' . __( 'deshecho', 'optimizador-pro' ) . ')' : '' ), ( $u ? $u->user_login : __( 'automático', 'optimizador-pro' ) ) . ( ! empty( $c['after'] ) ? ' · ' . implode( ', ', array_map( 'strval', array_slice( array_filter( (array) $c['after'], 'is_scalar' ), 0, 4 ) ) ) : '' ) );
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b['time'] <=> $a['time'];
			}
		);
		return $out;
	}

	/**
	 * Filtra.
	 *
	 * @param array  $all  Eventos.
	 * @param string $cat  Categoría ('' = todas).
	 * @param int    $days Días (0 = todo).
	 * @param string $q    Texto a buscar (IP, correo, palabra).
	 * @return array
	 */
	public static function filter( $all, $cat, $days, $q ) {
		$min = $days ? time() - $days * DAY_IN_SECONDS : 0;
		$q   = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $q ) ) : strtolower( trim( $q ) );
		return array_values(
			array_filter(
				$all,
				function ( $e ) use ( $cat, $min, $q ) {
					if ( $e['time'] < $min || ( '' !== $cat && $e['cat'] !== $cat ) ) {
						return false;
					}
					if ( '' === $q ) {
						return true;
					}
					$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( $e['title'] . ' ' . $e['detail'] . ' ' . $e['ip'] . ' ' . $e['cc'] ) : strtolower( $e['title'] . ' ' . $e['detail'] . ' ' . $e['ip'] . ' ' . $e['cc'] );
					return false !== strpos( $hay, $q );
				}
			)
		);
	}

	/**
	 * Parámetros de la pantalla.
	 *
	 * @return array [ cat, days, q ]
	 */
	public static function params() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Solo filtros de lectura.
		$cat  = isset( $_GET['lcat'] ) ? sanitize_key( wp_unslash( $_GET['lcat'] ) ) : '';
		$days = isset( $_GET['ldays'] ) ? absint( $_GET['ldays'] ) : 30;
		$q    = isset( $_GET['lq'] ) ? sanitize_text_field( wp_unslash( $_GET['lq'] ) ) : '';
		// phpcs:enable
		return array(
			array_key_exists( $cat, self::cats() ) ? $cat : '',
			in_array( $days, array( 1, 7, 30, 90, 0 ), true ) ? $days : 30,
			$q,
		);
	}

	/**
	 * Pestaña "Registros".
	 */
	public static function render() {
		list( $cat, $days, $q ) = self::params();
		$all   = self::all();
		$scope = self::filter( $all, '', $days, '' );
		$rows  = self::filter( $all, $cat, $days, $q );
		$cats  = self::cats();
		$base  = add_query_arg( array( 'page' => OPRO_Admin::SLUG, 'tab' => 'registros' ), admin_url( 'admin.php' ) );

		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Registros', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Todo lo que pasó en el sitio en una sola lista: ataques frenados, spam bloqueado, correos, avisos de seguridad, ingresos, cambios de archivos y lo que hizo el plugin. Se puede filtrar y descargar para Excel.', 'optimizador-pro' ) . '</p></div></div>';

		// Contadores por categoría.
		$count = array();
		foreach ( $scope as $e ) {
			$count[ $e['cat'] ] = ( $count[ $e['cat'] ] ?? 0 ) + $e['count'];
		}
		echo '<div class="opro-card"><div class="opro-logs-chips">';
		echo '<a class="opro-chip' . ( '' === $cat ? ' is-on' : '' ) . '" href="' . esc_url( add_query_arg( array( 'ldays' => $days ), $base ) ) . '">' . esc_html__( 'Todo', 'optimizador-pro' ) . ' <b>' . (int) array_sum( $count ) . '</b></a>';
		foreach ( $cats as $k => $c ) {
			echo '<a class="opro-chip opro-chip-' . esc_attr( $c[1] ) . ( $cat === $k ? ' is-on' : '' ) . '" href="' . esc_url( add_query_arg( array( 'lcat' => $k, 'ldays' => $days ), $base ) ) . '">' . esc_html( $c[0] ) . ' <b>' . (int) ( $count[ $k ] ?? 0 ) . '</b></a>';
		}
		echo '</div>';

		// Filtros.
		$periods = array(
			1  => __( 'Últimas 24 horas', 'optimizador-pro' ),
			7  => __( 'Últimos 7 días', 'optimizador-pro' ),
			30 => __( 'Últimos 30 días', 'optimizador-pro' ),
			90 => __( 'Últimos 90 días', 'optimizador-pro' ),
			0  => __( 'Todo lo guardado', 'optimizador-pro' ),
		);
		echo '<form method="get" class="opro-logs-filter"><input type="hidden" name="page" value="' . esc_attr( OPRO_Admin::SLUG ) . '"><input type="hidden" name="tab" value="registros">';
		echo '<select name="lcat"><option value="">' . esc_html__( 'Todas las categorías', 'optimizador-pro' ) . '</option>';
		foreach ( $cats as $k => $c ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $cat, $k, false ) . '>' . esc_html( $c[0] ) . '</option>';
		}
		echo '</select> <select name="ldays">';
		foreach ( $periods as $k => $l ) {
			echo '<option value="' . (int) $k . '"' . selected( $days, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select> <input type="search" name="lq" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Buscar IP, correo, país o palabra', 'optimizador-pro' ) . '" class="regular-text"> <button class="button">' . esc_html__( 'Filtrar', 'optimizador-pro' ) . '</button> ';
		$csv = add_query_arg(
			array(
				'action'   => 'opro_logs_csv',
				'lcat'     => $cat,
				'ldays'    => $days,
				'lq'       => $q,
				'_wpnonce' => wp_create_nonce( 'opro_logs_csv' ),
			),
			admin_url( 'admin-post.php' )
		);
		echo '<a class="button button-primary" href="' . esc_url( $csv ) . '">' . esc_html__( 'Descargar para Excel (CSV)', 'optimizador-pro' ) . '</a></form></div>';

		// Lista.
		$per   = 100;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page  = isset( $_GET['lp'] ) ? max( 1, absint( $_GET['lp'] ) ) : 1;
		$total = count( $rows );
		echo '<div class="opro-card" id="opro-logs">';
		if ( ! $rows ) {
			echo '<p class="opro-muted">' . esc_html__( 'No hay registros con esos filtros.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		/* translators: %d: n */
		echo '<p class="opro-muted">' . esc_html( sprintf( _n( '%d registro', '%d registros', $total, 'optimizador-pro' ), $total ) ) . '</p>';
		echo '<table class="widefat striped opro-logs"><thead><tr><th>' . esc_html__( 'Cuándo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Tipo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Qué pasó', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'IP / país', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $rows, ( $page - 1 ) * $per, $per ) as $e ) {
			$ipq = $e['ip'] ? '<a href="' . esc_url( add_query_arg( array( 'lq' => $e['ip'], 'ldays' => 0 ), $base ) ) . '" title="' . esc_attr__( 'Ver todo lo de esta IP', 'optimizador-pro' ) . '">' . esc_html( $e['ip'] ) . '</a>' : '—';
			echo '<tr><td style="white-space:nowrap">' . esc_html( wp_date( 'd/m/Y H:i', $e['time'] ) ) . '</td><td><span class="opro-chip opro-chip-' . esc_attr( $e['level'] ) . '">' . esc_html( $cats[ $e['cat'] ][0] ) . '</span></td><td><strong>' . esc_html( $e['title'] ) . '</strong>' . ( $e['count'] > 1 ? ' <span class="opro-muted">×' . (int) $e['count'] . '</span>' : '' ) . ( $e['detail'] ? '<br><span class="opro-muted">' . esc_html( mb_substr( $e['detail'], 0, 260 ) ) . '</span>' : '' ) . '</td><td style="white-space:nowrap">' . $ipq . ( $e['cc'] ? ' <span class="opro-muted">(' . esc_html( $e['cc'] ) . ')</span>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $total / $per );
		if ( $pages > 1 ) {
			echo '<p class="opro-logs-pages">';
			for ( $i = 1; $i <= $pages; $i++ ) {
				echo $i === $page ? '<strong>' . (int) $i . '</strong> ' : '<a href="' . esc_url( add_query_arg( array( 'lcat' => $cat, 'ldays' => $days, 'lq' => $q, 'lp' => $i ), $base ) ) . '">' . (int) $i . '</a> ';
			}
			echo '</p>';
		}
		echo '<p class="opro-muted">' . esc_html__( 'Cada registro guarda sus últimos eventos (por ejemplo, los últimos 200 envíos de spam o 300 correos): lo más viejo se va borrando solo.', 'optimizador-pro' ) . '</p></div>';
	}

	/**
	 * Descarga CSV (Excel en español: separador ";" y UTF-8 con BOM).
	 */
	public static function csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sin permisos.', 'optimizador-pro' ), 403 );
		}
		check_admin_referer( 'opro_logs_csv' );
		list( $cat, $days, $q ) = self::params();
		$rows = self::filter( self::all(), $cat, $days, $q );
		$cats = self::cats();
		$name = 'registros-' . preg_replace( '/[^a-z0-9.-]/', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) . '-' . wp_date( 'Y-m-d' ) . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$clean = function ( $v ) {
			$v = (string) $v;
			return preg_match( '/^[=+\-@\t\r|]/', $v ) ? "'" . $v : $v; // Evita fórmulas al abrir en Excel (v2.10: también tabulador, retorno y |).
		};
		fputcsv( $out, array( __( 'Fecha', 'optimizador-pro' ), __( 'Tipo', 'optimizador-pro' ), __( 'Qué pasó', 'optimizador-pro' ), __( 'Detalle', 'optimizador-pro' ), __( 'Veces', 'optimizador-pro' ), 'IP', __( 'País', 'optimizador-pro' ) ), ';', '"', '\\' );
		foreach ( $rows as $e ) {
			fputcsv( $out, array_map( $clean, array( wp_date( 'Y-m-d H:i', $e['time'] ), $cats[ $e['cat'] ][0], $e['title'], $e['detail'], $e['count'], $e['ip'], $e['cc'] ) ), ';', '"', '\\' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
