<?php
/**
 * Pestaña Espacio (v2.17).
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pantalla y acciones.
 */
class OPRO_Admin_Space {

	/**
	 * Botón que avanza por pasos.
	 *
	 * @param string $id      Qué borrar.
	 * @param string $label   Texto.
	 * @param string $confirm Pregunta.
	 * @param bool   $main    Principal.
	 */
	private static function btn( $id, $label, $confirm = '', $main = false ) {
		echo '<button type="button" class="button ' . ( $main ? 'button-primary ' : 'button-small ' ) . 'opro-loop" data-start="sp_clean" data-op="sp_more" data-id="' . esc_attr( $id ) . '"' . ( $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * Tamaño legible.
	 *
	 * @param int $b Bytes.
	 * @return string
	 */
	private static function sz( $b ) {
		return $b > 0 ? (string) size_format( $b, $b >= GB_IN_BYTES ? 1 : 0 ) : '0 B';
	}

	/**
	 * Pantalla.
	 */
	public static function render() {
		$l     = OPRO_Space::last();
		$c     = OPRO_Space::config();
		$p     = OPRO_Space::percent();
		$items = OPRO_Space::items();
		$room  = OPRO_Space::room( 10 );
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Espacio en el hosting', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Qué ocupa lugar en la cuenta, cuántos archivos hay (los inodos que cuenta el hosting) y qué se puede borrar.', 'optimizador-pro' ) . '</p>';
		if ( $l ) {
			/* translators: %s: time */
			echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Medido hace %s.', 'optimizador-pro' ), human_time_diff( $l['time'] ) ) ) . '</p>';
		}
		echo '</div><div class="opro-hero-actions"><button type="button" class="button button-primary button-hero opro-loop" data-start="sp_start" data-op="sp_step">' . esc_html( $l ? __( 'Medir de nuevo', 'optimizador-pro' ) : __( 'Medir la cuenta', 'optimizador-pro' ) ) . '</button></div></div>';
		echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';
		if ( is_wp_error( $room ) ) {
			echo '<div class="opro-callout opro-warning-box"><p><strong>' . esc_html__( 'Ahora mismo no se pueden guardar 10 MB.', 'optimizador-pro' ) . '</strong> ' . esc_html__( 'No actualices nada hasta liberar lugar: una actualización a medias puede romper el sitio.', 'optimizador-pro' ) . '</p></div>';
		}
		if ( $l ) {
			echo '<div class="opro-stats">';
			$box = function ( $t, $v, $s = '' ) {
				echo '<div class="opro-stat"><span>' . esc_html( $t ) . '</span><strong>' . esc_html( $v ) . '</strong>' . ( $s ? '<small class="opro-muted">' . esc_html( $s ) . '</small>' : '' ) . '</div>';
			};
			/* translators: 1: percent, 2: limit */
			$of = __( '%1$s%% de %2$s', 'optimizador-pro' );
			$box( __( 'Espacio usado', 'optimizador-pro' ), self::sz( $l['bytes'] ), $p[0] >= 0 ? sprintf( $of, $p[0], $c['gb'] . ' GB' ) : '' );
			$box( __( 'Archivos y carpetas (inodos)', 'optimizador-pro' ), number_format_i18n( $l['files'] ), $p[1] >= 0 ? sprintf( $of, $p[1], number_format_i18n( $c['inodes'] ) ) : '' );
			/* translators: %s: size */
			$box( __( 'Miniaturas de imágenes', 'optimizador-pro' ), number_format_i18n( $l['kind']['thumb'][1] ), self::sz( $l['kind']['thumb'][0] ) );
			$box( __( 'Copias WebP y AVIF', 'optimizador-pro' ), number_format_i18n( $l['kind']['webp'][1] + $l['kind']['avif'][1] ), self::sz( $l['kind']['webp'][0] + $l['kind']['avif'][0] ) );
			if ( ! empty( $l['was'] ) ) {
				$d = $l['bytes'] - $l['was'][1];
				/* translators: %s: time */
				$box( __( 'Cambio desde la medición anterior', 'optimizador-pro' ), ( $d < 0 ? '−' : '+' ) . self::sz( abs( $d ) ), sprintf( __( 'de hace %s', 'optimizador-pro' ), human_time_diff( $l['was'][0] ) ) );
			}
			echo '</div>';
			if ( $l['cut'] ) {
				/* translators: %s: n */
				echo '<p class="opro-muted">' . esc_html( sprintf( __( '%s carpetas no se pudieron leer: el total real es algo mayor.', 'optimizador-pro' ), number_format_i18n( $l['cut'] ) ) ) . '</p>';
			}
		}
		self::render_items( $items, $l );
		if ( $l ) {
			self::render_big( $l );
			self::render_dirs( $l );
		}
		self::render_limits( $c );
	}

	/**
	 * Qué se puede borrar.
	 *
	 * @param array      $items Lista.
	 * @param array|null $l     Medición.
	 */
	private static function render_items( $items, $l ) {
		$safe = array_filter( $items, function ( $i ) { return $i[4]; } );
		$rest = array_diff_key( $items, $safe );
		echo '<div class="opro-card" id="opro-sp-safe"><h2>' . esc_html__( 'Se puede borrar sin riesgo', 'optimizador-pro' );
		if ( $safe ) {
			/* translators: 1: size, 2: files */
			self::btn( 'safe', sprintf( __( 'Liberar todo esto (%1$s, %2$s archivos)', 'optimizador-pro' ), self::sz( array_sum( array_column( $safe, 2 ) ) ), number_format_i18n( array_sum( array_column( $safe, 3 ) ) ) ), '', true );
		}
		echo '</h2>';
		if ( ! $safe ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'No hay nada de esto para borrar.', 'optimizador-pro' ) . '</p>';
		} else {
			self::table( $safe, false );
		}
		if ( ! $l ) {
			echo '<p class="opro-muted">' . esc_html__( 'Los registros de errores y los archivos grandes aparecen después de medir la cuenta.', 'optimizador-pro' ) . '</p>';
		}
		echo '</div>';
		if ( $rest ) {
			echo '<div class="opro-card" id="opro-sp-copies"><h2>' . esc_html__( 'Copias: borrá solo las que no necesites', 'optimizador-pro' ) . '</h2><p class="opro-muted">' . esc_html__( 'Suelen ser lo que más ocupa. Una copia que está en el mismo servidor tampoco salva el sitio si se cae el hosting: lo mejor es guardarlas afuera, desde Protección → Copias fuera del servidor.', 'optimizador-pro' ) . '</p>';
			self::table( $rest, true );
			echo '</div>';
		}
		if ( $l && $l['kind']['avif'][1] + $l['kind']['webp'][1] > 2000 ) {
			echo '<div class="opro-card"><h2>' . esc_html__( 'Si el problema es la cantidad de archivos', 'optimizador-pro' ) . '</h2><p>' . esc_html( sprintf( /* translators: 1: avif, 2: webp */ __( 'Hay %1$s copias AVIF y %2$s WebP. Hacen más rápido el sitio, pero cada una gasta un inodo.', 'optimizador-pro' ), number_format_i18n( $l['kind']['avif'][1] ), number_format_i18n( $l['kind']['webp'][1] ) ) . ' ' . ( $l['kind']['webp'][1] && $l['kind']['avif'][1] ? __( 'Si hay que elegir, borrá primero las AVIF: quedan las WebP, que ya dan casi toda la mejora.', 'optimizador-pro' ) : __( 'Si las borrás, el sitio vuelve a mostrar las imágenes originales, que pesan más.', 'optimizador-pro' ) ) ) . '</p><p><a class="button" href="' . esc_url( OPRO_Onboarding::tab_url( 'optimizaciones' ) ) . '">' . esc_html__( 'Manejar WebP y AVIF', 'optimizador-pro' ) . '</a></p></div>';
		}
	}

	/**
	 * Tabla de cosas para borrar.
	 *
	 * @param array $rows Filas.
	 * @param bool  $ask  Preguntar antes.
	 */
	private static function table( $rows, $ask ) {
		uasort( $rows, function ( $a, $b ) { return $b[2] - $a[2]; } );
		echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Qué', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Tamaño', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Archivos', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $k => $i ) {
			echo '<tr><td><strong>' . esc_html( $i[0] ) . '</strong><br><span class="opro-muted">' . esc_html( $i[1] ) . '</span></td><td style="white-space:nowrap">' . esc_html( self::sz( $i[2] ) ) . '</td><td>' . esc_html( number_format_i18n( $i[3] ) ) . '</td><td class="opro-actions">';
			/* translators: %s: name */
			self::btn( $k, __( 'Borrar', 'optimizador-pro' ), $ask ? sprintf( __( '¿Borrar para siempre "%s"? No se puede deshacer.', 'optimizador-pro' ), $i[0] ) : '' );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Archivos más grandes.
	 *
	 * @param array $l Medición.
	 */
	private static function render_big( $l ) {
		if ( ! $l['big'] ) {
			return;
		}
		echo '<div class="opro-card" id="opro-sp-big"><h2>' . esc_html__( 'Los archivos más grandes', 'optimizador-pro' ) . '</h2><p class="opro-muted">' . esc_html__( 'De toda la cuenta, desde 20 MB. Solo se pueden borrar desde acá los paquetes y copias sueltos de este sitio; el resto, desde el administrador de archivos del hosting.', 'optimizador-pro' ) . '</p><table class="opro-suggest"><tbody>';
		foreach ( array_slice( $l['big'], 0, 25, true ) as $p => $s ) {
			$rel = substr( $p, strlen( $l['root'] ) );
			echo '<tr><td><code style="word-break:break-all">' . esc_html( $rel ) . '</code></td><td style="white-space:nowrap">' . esc_html( self::sz( $s ) ) . '</td><td class="opro-actions">';
			if ( OPRO_Space::loose( $p ) ) {
				/* translators: %s: file */
				self::btn( 'file:' . $rel, __( 'Borrar', 'optimizador-pro' ), sprintf( __( '¿Borrar para siempre %s? No se puede deshacer.', 'optimizador-pro' ), $rel ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Carpetas.
	 *
	 * @param array $l Medición.
	 */
	private static function render_dirs( $l ) {
		$t = array(
			array( __( 'Carpetas que más ocupan', 'optimizador-pro' ), 0 ),
			array( __( 'Carpetas con más archivos', 'optimizador-pro' ), 1 ),
		);
		echo '<div class="opro-psi-grid" id="opro-sp-dirs">';
		foreach ( $t as $x ) {
			$d = $l['dirs'];
			uasort( $d, function ( $a, $b ) use ( $x ) { return $b[ $x[1] ] - $a[ $x[1] ]; } );
			$max = max( 1, (int) ( reset( $d )[ $x[1] ] ?? 1 ) );
			echo '<div class="opro-card"><h2>' . esc_html( $x[0] ) . '</h2><table class="opro-suggest"><tbody>';
			foreach ( array_slice( $d, 0, 15, true ) as $k => $v ) {
				echo '<tr><td><code style="word-break:break-all">' . esc_html( '' === $k ? '/' : $k ) . '</code><div class="opro-wbar" style="margin-top:6px"><span class="opro-wbar-fill opro-sp-fill" style="width:' . esc_attr( max( 1, round( 100 * $v[ $x[1] ] / $max ) ) ) . '%"></span></div></td><td style="white-space:nowrap;text-align:right">' . esc_html( $x[1] ? number_format_i18n( $v[1] ) : self::sz( $v[0] ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';
	}

	/**
	 * Límites y copias.
	 *
	 * @param array $c Ajustes.
	 */
	private static function render_limits( $c ) {
		$b = OPRO_Backup::config();
		echo '<div class="opro-card" id="opro-sp-limits"><h2>' . esc_html__( 'Que no vuelva a pasar', 'optimizador-pro' ) . '</h2><p class="opro-muted">' . esc_html__( 'Escribí los límites de tu plan (figuran en el panel del hosting). Con eso el plugin mide la cuenta una vez por semana y te manda un correo si pasa del 85%.', 'optimizador-pro' ) . '</p><div data-form="space"><div class="opro-fields"><label>' . esc_html__( 'Espacio del plan (GB)', 'optimizador-pro' ) . ' <input type="number" name="gb" min="0" step="0.1" value="' . esc_attr( $c['gb'] ? $c['gb'] : '' ) . '"></label><label>' . esc_html__( 'Archivos o inodos del plan', 'optimizador-pro' ) . ' <input type="text" inputmode="numeric" name="inodes" value="' . esc_attr( $c['inodes'] ? $c['inodes'] : '' ) . '" placeholder="400000"></label></div>';
		echo '<p><label><input type="checkbox" name="lean" value="1"' . checked( $b['lean'], 1, false ) . '> ' . esc_html__( 'Cuando una copia completa ya está fuera del servidor, borrar la de acá', 'optimizador-pro' ) . '</label></p>';
		if ( empty( OPRO_Remote::config()['on'] ) ) {
			echo '<p class="opro-muted">' . esc_html__( 'Necesita tener encendidas las copias fuera del servidor.', 'optimizador-pro' ) . '</p>';
		}
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="sp_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div></div>';
	}

	/**
	 * Acciones (las llama ajax_assist, que ya revisó el nonce).
	 *
	 * @param string $op Acción.
	 * @param string $id Dato.
	 * @return array|WP_Error|null null si no es de esta pestaña.
	 */
	public static function op( $op, $id ) {
		if ( 0 !== strpos( $op, 'sp_' ) ) {
			return null;
		}
		if ( ! OPRO_Updates::can() ) {
			return new WP_Error( 'opro', __( 'Sin permisos.', 'optimizador-pro' ) );
		}
		$p = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Nonce en ajax_assist; se valida al usar.
		switch ( $op ) {
			case 'sp_start':
				return OPRO_Space::start();
			case 'sp_step':
				return OPRO_Space::step();
			case 'sp_clean':
				return OPRO_Space::begin();
			case 'sp_more':
				return OPRO_Space::clean( $id );
			case 'sp_save':
				OPRO_Space::save( $p );
				OPRO_Backup::save_config( array( 'lean' => ! empty( $p['lean'] ) ) );
				return array( 'changed' => array( __( 'Guardado.', 'optimizador-pro' ) ) );
		}
		return null;
	}
}
