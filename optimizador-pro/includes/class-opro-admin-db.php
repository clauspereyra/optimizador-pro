<?php
/**
 * Pestaña Base de datos (v2.18).
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pantalla y acciones.
 */
class OPRO_Admin_DB {

	/**
	 * Botón que avanza por pasos.
	 *
	 * @param string $id      Qué limpiar.
	 * @param string $label   Texto.
	 * @param string $confirm Pregunta.
	 * @param bool   $main    Principal.
	 */
	private static function btn( $id, $label, $confirm = '', $main = false ) {
		echo '<button type="button" class="button ' . ( $main ? 'button-primary ' : 'button-small ' ) . 'opro-loop" data-start="db_start" data-op="db_step" data-id="' . esc_attr( $id ) . '"' . ( $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * Tamaño legible.
	 *
	 * @param int $b Bytes.
	 * @return string
	 */
	private static function sz( $b ) {
		return $b > 0 ? (string) size_format( $b, $b >= MB_IN_BYTES ? 1 : 0 ) : '0 B';
	}

	/**
	 * Pantalla.
	 */
	public static function render() {
		$l = OPRO_DB::last();
		$c = OPRO_DB::config();
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Base de datos', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Saca lo que se fue acumulando y ya no se usa: revisiones, spam, datos sueltos y temporales. Antes se guarda una copia de la base.', 'optimizador-pro' ) . '</p>';
		if ( $l ) {
			/* translators: %s: time */
			echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Revisada hace %s.', 'optimizador-pro' ), human_time_diff( $l['time'] ) ) ) . '</p>';
		}
		echo '</div><div class="opro-hero-actions"><button type="button" class="button button-primary button-hero opro-as-op" data-op="db_scan">' . esc_html__( 'Revisar la base', 'optimizador-pro' ) . '</button></div></div>';
		echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';
		if ( ! $l ) {
			echo '<div class="opro-empty"><p>' . esc_html__( 'Tocá "Revisar la base" para ver qué se puede limpiar. Revisar no borra nada.', 'optimizador-pro' ) . '</p></div>';
			self::render_config( $c );
			return;
		}
		$size  = array_sum( array_column( $l['tables'], 'size' ) );
		$free  = array_sum( array_column( $l['tables'], 'free' ) );
		$items = OPRO_DB::items();
		echo '<div class="opro-stats">';
		foreach ( array(
			array( __( 'Tamaño', 'optimizador-pro' ), self::sz( $size ) ),
			array( __( 'Tablas', 'optimizador-pro' ), number_format_i18n( count( $l['tables'] ) ) ),
			array( __( 'Lugar vacío dentro de las tablas', 'optimizador-pro' ), self::sz( $free ) ),
			array( __( 'Se carga en cada visita (autoload)', 'optimizador-pro' ), self::sz( $l['auto'] ) ),
		) as $s ) {
			echo '<div class="opro-stat"><span>' . esc_html( $s[0] ) . '</span><strong>' . esc_html( $s[1] ) . '</strong></div>';
		}
		echo '</div>';

		$safe = array_filter( $items, function ( $i ) { return $i[2] && $i[3]; } );
		$ask  = array_filter( $items, function ( $i ) { return ! $i[2] && $i[3]; } );
		echo '<div class="opro-card" id="opro-db-safe"><h2>' . esc_html__( 'Se puede limpiar sin riesgo', 'optimizador-pro' );
		if ( $safe ) {
			/* translators: %s: n */
			self::btn( 'safe', sprintf( __( 'Limpiar todo esto (%s)', 'optimizador-pro' ), number_format_i18n( array_sum( array_column( $safe, 3 ) ) ) ), '', true );
		}
		echo '</h2>';
		if ( $safe ) {
			self::table( $safe, false );
		} else {
			echo '<p class="opro-good">✓ ' . esc_html__( 'No hay nada de esto para limpiar.', 'optimizador-pro' ) . '</p>';
		}
		echo '</div>';
		if ( $ask ) {
			echo '<div class="opro-card" id="opro-db-ask"><h2>' . esc_html__( 'Miralo antes de borrar', 'optimizador-pro' ) . '</h2>';
			self::table( $ask, true );
			echo '</div>';
		}
		self::render_tables( $l );
		self::render_autoload( $l );
		self::render_config( $c );
	}

	/**
	 * Lista de limpieza.
	 *
	 * @param array $rows Filas.
	 * @param bool  $ask  Preguntar.
	 */
	private static function table( $rows, $ask ) {
		uasort( $rows, function ( $a, $b ) { return $b[3] - $a[3]; } );
		echo '<table class="opro-suggest"><tbody>';
		foreach ( $rows as $k => $i ) {
			echo '<tr><td><strong>' . esc_html( $i[0] ) . '</strong>' . ( $i[1] ? '<br><span class="opro-muted">' . esc_html( $i[1] ) . '</span>' : '' ) . '</td><td style="white-space:nowrap;text-align:right">' . esc_html( number_format_i18n( $i[3] ) ) . '</td><td class="opro-actions">';
			/* translators: %s: name */
			self::btn( $k, __( 'Limpiar', 'optimizador-pro' ), $ask ? sprintf( __( '¿Borrar para siempre "%s"? Desde el panel no se puede deshacer.', 'optimizador-pro' ), $i[0] ) : '' );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Tablas.
	 *
	 * @param array $l Revisión.
	 */
	private static function render_tables( $l ) {
		$loose = array_filter( $l['tables'], array( 'OPRO_DB', 'loose' ) );
		$old   = array_filter( $l['tables'], function ( $t ) { return 'MyISAM' === $t['engine']; } );
		echo '<div class="opro-card" id="opro-db-tables"><h2>' . esc_html__( 'Tablas', 'optimizador-pro' );
		if ( $loose ) {
			/* translators: 1: n, 2: size */
			self::btn( 'optimize', sprintf( __( 'Compactar %1$d (recupera unos %2$s)', 'optimizador-pro' ), count( $loose ), self::sz( array_sum( array_column( $loose, 'free' ) ) ) ), '', true );
		}
		echo '</h2>';
		if ( $old ) {
			/* translators: %d: n */
			echo '<div class="opro-callout"><p>' . esc_html( sprintf( _n( '%d tabla usa MyISAM, un formato viejo que se traba cuando hay varias visitas a la vez.', '%d tablas usan MyISAM, un formato viejo que se traba cuando hay varias visitas a la vez.', count( $old ), 'optimizador-pro' ), count( $old ) ) ) . '</p>';
			self::btn( 'innodb', __( 'Pasar a InnoDB', 'optimizador-pro' ), __( 'Se reescriben esas tablas. En sitios grandes puede tardar y conviene hacerlo con poco tráfico. ¿Continuar?', 'optimizador-pro' ), true );
			echo '</div>';
		}
		echo '<p class="opro-muted">' . esc_html__( 'Si ves tablas de un plugin que ya no usás, anotá el nombre y consultalo antes de borrarla: desde acá no se borran tablas.', 'optimizador-pro' ) . '</p><table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Tabla', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Filas (aprox.)', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Tamaño', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Vacío', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $l['tables'], 0, 20 ) as $t ) {
			echo '<tr><td><code>' . esc_html( $t['name'] ) . '</code></td><td data-t="' . esc_attr__( 'Filas', 'optimizador-pro' ) . '">' . esc_html( number_format_i18n( $t['rows'] ) ) . '</td><td data-t="' . esc_attr__( 'Tamaño', 'optimizador-pro' ) . '">' . esc_html( self::sz( $t['size'] ) ) . '</td><td data-t="' . esc_attr__( 'Vacío', 'optimizador-pro' ) . '">' . esc_html( self::sz( $t['free'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Lo que se carga siempre.
	 *
	 * @param array $l Revisión.
	 */
	private static function render_autoload( $l ) {
		$bad = $l['auto'] > 800 * KB_IN_BYTES;
		echo '<div class="opro-card" id="opro-db-auto"><h2>' . esc_html__( 'Lo que se carga en cada visita', 'optimizador-pro' ) . ' <span class="opro-badge ' . ( $bad ? 'badge-warn' : 'badge-ok' ) . '">' . esc_html( self::sz( $l['auto'] ) ) . '</span></h2><p class="opro-muted">' . esc_html( $bad ? __( 'Es mucho: WordPress avisa desde los 800 KB. Fijate qué plugin guarda las opciones más pesadas; si ya no lo usás, desinstalalo desde Plugins para que las borre.', 'optimizador-pro' ) : __( 'Está bien: por debajo de los 800 KB desde los que avisa WordPress.', 'optimizador-pro' ) ) . '</p><details' . ( $bad ? ' open' : '' ) . '><summary><strong>' . esc_html__( 'Las opciones más pesadas', 'optimizador-pro' ) . '</strong></summary><table class="opro-suggest"><tbody>';
		foreach ( $l['top'] as $t ) {
			echo '<tr><td><code style="word-break:break-all">' . esc_html( $t['n'] ) . '</code></td><td style="white-space:nowrap;text-align:right">' . esc_html( self::sz( (int) $t['s'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></details></div>';
	}

	/**
	 * Ajustes.
	 *
	 * @param array $c Ajustes.
	 */
	private static function render_config( $c ) {
		echo '<div class="opro-card" id="opro-db-config"><h2>' . esc_html__( 'Cómo se limpia', 'optimizador-pro' ) . '</h2>';
		$err = get_option( 'opro_db_err' );
		if ( $c['auto'] && is_array( $err ) ) {
			/* translators: %s: reason */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'La última limpieza automática no se hizo; se vuelve a probar mañana. %s', 'optimizador-pro' ), $err['msg'] ) ) . '</p></div>';
		}
		echo '<div data-form="db"><div class="opro-fields"><label>' . esc_html__( 'Revisiones que quedan por página', 'optimizador-pro' ) . ' <input type="number" name="keep" min="0" max="50" value="' . esc_attr( $c['keep'] ) . '"></label><label>' . esc_html__( 'Limpiar solo lo que no tiene riesgo', 'optimizador-pro' ) . ' <select name="auto">';
		foreach ( array( '' => __( 'A mano', 'optimizador-pro' ), 'week' => __( 'Una vez por semana', 'optimizador-pro' ), 'month' => __( 'Una vez por mes', 'optimizador-pro' ) ) as $k => $t ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $c['auto'], $k, false ) . '>' . esc_html( $t ) . '</option>';
		}
		echo '</select></label></div><p><label><input type="checkbox" name="copy" value="1"' . checked( $c['copy'], 1, false ) . '> ' . esc_html__( 'Copiar la base antes de limpiar (recomendado)', 'optimizador-pro' ) . '</label></p><p><button type="button" class="button button-primary opro-pr-save" data-op="db_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div></div>';
	}

	/**
	 * Acciones (las llama ajax_assist, que ya revisó el nonce).
	 *
	 * @param string $op Acción.
	 * @param string $id Dato.
	 * @return array|WP_Error|null null si no es de esta pestaña.
	 */
	public static function op( $op, $id ) {
		if ( ! in_array( $op, array( 'db_scan', 'db_start', 'db_step', 'db_save' ), true ) ) {
			return null;
		}
		if ( ! OPRO_Updates::can() ) {
			return new WP_Error( 'opro', __( 'Sin permisos.', 'optimizador-pro' ) );
		}
		switch ( $op ) {
			case 'db_scan':
				$r = OPRO_DB::scan();
				/* translators: %s: size */
				return array( 'changed' => array( sprintf( __( 'Listo: la base pesa %s.', 'optimizador-pro' ), self::sz( array_sum( array_column( $r['tables'], 'size' ) ) ) ) ) );
			case 'db_start':
				return OPRO_DB::start( $id );
			case 'db_step':
				return OPRO_DB::step();
			case 'db_save':
				OPRO_DB::save( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Nonce en ajax_assist; se valida en save().
				if ( OPRO_DB::last() ) {
					OPRO_DB::scan(); // Cambia cuántas revisiones sobran.
				}
				return array( 'changed' => array( __( 'Guardado.', 'optimizador-pro' ) ) );
		}
		return null;
	}
}
