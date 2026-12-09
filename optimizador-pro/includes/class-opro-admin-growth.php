<?php
/**
 * Pestaña "Oportunidades" (v2.3).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pantalla de oportunidades.
 */
class OPRO_Admin_Growth {

	/**
	 * Enlace a una pestaña.
	 *
	 * @param string $tab    Pestaña.
	 * @param string $anchor Ancla.
	 * @return string
	 */
	private static function tab_url( $tab, $anchor = '' ) {
		return add_query_arg( array( 'page' => OPRO_Admin::SLUG, 'tab' => $tab ), admin_url( 'admin.php' ) ) . ( $anchor ? '#' . $anchor : '' );
	}

	/**
	 * Enlace para editar una página (Elementor si la usa).
	 *
	 * @param int $id Página.
	 * @return string
	 */
	private static function edit_url( $id ) {
		if ( 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
			return add_query_arg( array( 'post' => $id, 'action' => 'elementor' ), admin_url( 'post.php' ) );
		}
		return (string) get_edit_post_link( $id, 'raw' );
	}

	/**
	 * Nombre de una página con enlace para verla y para editarla.
	 *
	 * @param int $id Página.
	 * @return string HTML.
	 */
	private static function page_ref( $id ) {
		$t = get_the_title( $id );
		return '<a href="' . esc_url( get_permalink( $id ) ) . '" target="_blank" rel="noopener">' . esc_html( $t ? $t : '#' . $id ) . '</a> <a class="opro-muted" href="' . esc_url( self::edit_url( $id ) ) . '">(' . esc_html__( 'editar', 'optimizador-pro' ) . ')</a>';
	}

	/**
	 * Pantalla.
	 */
	public static function render() {
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Oportunidades para crecer', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Lo que más rinde por hora de trabajo, sacado de tus datos: búsquedas en las que ya casi estás arriba, páginas que nadie enlaza, contenido viejo y tu ficha de Google Maps. El plugin te dice qué y dónde; los textos los decidís vos.', 'optimizador-pro' ) . '</p></div></div>';
		echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';
		self::render_opps();
		self::render_links();
		self::render_stale();
		self::render_local();
	}

	/**
	 * Búsquedas casi ganadas.
	 */
	private static function render_opps() {
		echo '<div class="opro-card" id="opro-gr-opps"><div class="opro-pilot-head"><h3>' . esc_html__( '1. Búsquedas casi ganadas (Search Console)', 'optimizador-pro' ) . '</h3>';
		if ( ! OPRO_Growth::gsc_ready() ) {
			echo '</div><p>' . esc_html__( 'Para ver en qué búsquedas aparecés entre el puesto 4 y el 20 (las que con un empujón pasan a la primera mitad de la página) hace falta conectar Search Console.', 'optimizador-pro' ) . ' <a href="' . esc_url( self::tab_url( 'medicion' ) ) . '">' . esc_html__( 'Conectar en Medición', 'optimizador-pro' ) . '</a></p></div>';
			return;
		}
		$o = OPRO_Growth::opportunities();
		echo '<p class="opro-actions"><button type="button" class="button opro-as-op" data-op="gr_opps">' . esc_html__( 'Actualizar', 'optimizador-pro' ) . '</button></p></div>';
		if ( is_wp_error( $o ) ) {
			echo '<p class="opro-bad">' . esc_html( $o->get_error_message() ) . '</p></div>';
			return;
		}
		/* translators: %s: time ago */
		echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Últimos 28 días, sin las búsquedas por el nombre de tu empresa. Datos de hace %s.', 'optimizador-pro' ), human_time_diff( (int) $o['time'] ) ) ) . '</p>';
		if ( ! $o['near'] && ! $o['ctr'] ) {
			echo '<p>' . esc_html__( 'Todavía no hay suficientes datos (Google necesita impresiones para mostrar algo). Volvé a mirar en unas semanas.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		$table = function ( $rows ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Búsqueda', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Página', 'optimizador-pro' ) . '</th><th style="width:70px">' . esc_html__( 'Puesto', 'optimizador-pro' ) . '</th><th style="width:90px">' . esc_html__( 'Impresiones', 'optimizador-pro' ) . '</th><th style="width:80px">' . esc_html__( 'Clics', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Qué hacer', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				echo '<tr><td><strong>' . esc_html( $r['q'] ) . '</strong>';
				/* translators: %d: clicks */
				echo $r['gain'] ? '<br><span class="opro-good">' . esc_html( sprintf( __( '+%d clics/mes posibles', 'optimizador-pro' ), $r['gain'] ) ) . '</span>' : '';
				echo '</td><td>' . ( $r['id'] ? self::page_ref( $r['id'] ) : '<a href="' . esc_url( $r['page'] ) . '" target="_blank" rel="noopener">' . esc_html( (string) wp_parse_url( $r['page'], PHP_URL_PATH ) ) . '</a>' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page_ref() escapa.
				echo '<td>' . esc_html( number_format_i18n( $r['pos'], 1 ) ) . '</td><td>' . esc_html( number_format_i18n( $r['imp'] ) ) . '</td><td>' . esc_html( number_format_i18n( $r['clicks'] ) ) . '</td><td><ul style="margin:0;list-style:disc;margin-left:1.2em">';
				foreach ( $r['tips'] as $t ) {
					echo '<li>' . esc_html( $t ) . '</li>';
				}
				echo '</ul></td></tr>';
			}
			echo '</tbody></table>';
		};
		if ( $o['near'] ) {
			echo '<h4>' . esc_html__( 'Puesto 4 a 20: con un empujón pasan arriba', 'optimizador-pro' ) . '</h4>';
			$table( array_slice( $o['near'], 0, 15 ) );
		}
		if ( $o['ctr'] ) {
			echo '<h4>' . esc_html__( 'Bien ubicadas pero casi sin clics', 'optimizador-pro' ) . '</h4>';
			$table( $o['ctr'] );
		}
		echo '<p class="opro-muted">' . esc_html__( 'Empezá por las de más clics posibles. Después de cambiar una página, Google tarda de 2 a 6 semanas en reflejarlo.', 'optimizador-pro' ) . '</p></div>';
	}

	/**
	 * Enlaces internos.
	 */
	private static function render_links() {
		$l = OPRO_Growth::links_report();
		echo '<div class="opro-card" id="opro-gr-links"><div class="opro-pilot-head"><h3>' . esc_html__( '2. Enlaces internos', 'optimizador-pro' ) . '</h3><p class="opro-actions"><button type="button" class="button opro-as-op" data-op="gr_links">' . esc_html__( 'Revisar de nuevo', 'optimizador-pro' ) . '</button></p></div>';
		echo '<p class="opro-muted">' . esc_html__( 'Google y las IA entienden qué páginas son importantes por cuántas otras las enlazan, y de qué tratan por las palabras del enlace. El plugin no toca tus textos: te dice dónde poner cada enlace.', 'optimizador-pro' ) . '</p>';
		if ( $l['orphans'] ) {
			echo '<h4>' . esc_html__( 'Páginas que nadie enlaza (ni el menú ni otras páginas)', 'optimizador-pro' ) . '</h4><ul style="list-style:disc;margin-left:1.5em">';
			foreach ( $l['orphans'] as $id ) {
				echo '<li>' . self::page_ref( (int) $id ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page_ref() escapa.
			}
			echo '</ul><p class="opro-muted">' . esc_html__( 'Sumalas al menú o enlazalas desde 2 o 3 páginas relacionadas. Si no sirven, marcalas "No indexar".', 'optimizador-pro' ) . '</p>';
		} else {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Todas las páginas están enlazadas desde algún lado.', 'optimizador-pro' ) . '</p>';
		}
		if ( $l['suggest'] ) {
			echo '<h4>' . esc_html__( 'Enlaces que podés agregar', 'optimizador-pro' ) . '</h4><table class="widefat striped"><thead><tr><th>' . esc_html__( 'En la página', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Convertí en enlace la frase', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Hacia', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( $l['suggest'] as $s ) {
				echo '<tr><td>' . self::page_ref( (int) $s['from'] ) . '</td><td>"' . esc_html( $s['phrase'] ) . '"</td><td><a href="' . esc_url( get_permalink( (int) $s['to'] ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( (int) $s['to'] ) ) . '</a></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page_ref() escapa.
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/**
	 * Contenido para actualizar.
	 */
	private static function render_stale() {
		$s = OPRO_Growth::stale();
		echo '<div class="opro-card" id="opro-gr-stale"><h3>' . esc_html__( '3. Contenido para actualizar', 'optimizador-pro' ) . '</h3>';
		if ( ! $s ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Ninguna página importante lleva más de un año sin cambios.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		echo '<p class="opro-muted">' . esc_html__( 'Los buscadores con IA prefieren información reciente. Revisá precios, datos, fotos y ejemplos; agregá lo nuevo y sacá lo que ya no va. Cambiar solo la fecha no sirve.', 'optimizador-pro' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Página', 'optimizador-pro' ) . '</th><th style="width:160px">' . esc_html__( 'Sin cambios hace', 'optimizador-pro' ) . '</th><th style="width:130px">' . esc_html__( 'Clics (28 días)', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
		foreach ( $s as $r ) {
			/* translators: %d: months */
			echo '<tr><td>' . self::page_ref( (int) $r['id'] ) . '</td><td>' . esc_html( sprintf( _n( '%d mes', '%d meses', (int) floor( $r['age'] / 30 ), 'optimizador-pro' ), (int) floor( $r['age'] / 30 ) ) ) . '</td><td>' . ( $r['clicks'] >= 0 ? esc_html( number_format_i18n( $r['clicks'] ) ) : '—' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page_ref() escapa.
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Perfil de Empresa de Google y reseñas.
	 */
	private static function render_local() {
		$loc = OPRO_Growth::local();
		$rl  = OPRO_Growth::review_link();
		echo '<div class="opro-card" id="opro-gr-local"><h3>' . esc_html__( '4. Google Maps: Perfil de Empresa y reseñas', 'optimizador-pro' ) . '</h3>';
		echo '<p class="opro-muted">' . esc_html__( 'Para aparecer en Maps y en las búsquedas "cerca de mí", la ficha de Google pesa más que la web. Y las IA leen tus reseñas para recomendarte.', 'optimizador-pro' ) . '</p>';
		echo '<table class="widefat striped"><tbody>';
		foreach ( OPRO_Growth::local_checks() as $c ) {
			$icon = null === $c[0] ? '<span class="opro-muted">?</span>' : ( $c[0] ? '<span class="opro-good">✓</span>' : '<span class="opro-bad">✗</span>' );
			echo '<tr><td style="width:30px">' . $icon . '</td><td><strong>' . esc_html( $c[1] ) . '</strong>' . ( true !== $c[0] ? '<br><span class="opro-muted">' . esc_html( $c[2] ) . '</span>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Íconos fijos.
		}
		echo '</tbody></table>';

		echo '<div data-form style="margin-top:14px"><p><label><strong>' . esc_html__( 'Enlace de tu ficha en Google Maps', 'optimizador-pro' ) . '</strong><br><input type="url" name="gbp" class="large-text" placeholder="https://www.google.com/maps/place/…" value="' . esc_attr( $loc['gbp'] ) . '"></label><br><span class="opro-muted">' . esc_html__( 'Buscá tu negocio en Google Maps → Compartir → Copiar vínculo.', 'optimizador-pro' ) . '</span></p>';
		echo '<p><label><strong>' . esc_html__( 'Enlace para pedir reseñas (o Place ID)', 'optimizador-pro' ) . '</strong><br><input type="text" name="review" class="large-text" placeholder="https://g.page/r/…/review" value="' . esc_attr( $loc['review'] ) . '"></label><br><span class="opro-muted">' . esc_html__( 'En tu Perfil de Empresa (buscá tu negocio en Google con la sesión iniciada) → "Pedir reseñas" → copiá el enlace.', 'optimizador-pro' ) . '</span></p>';
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="gr_local">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div>';

		if ( $rl ) {
			$s    = OPRO_Settings::get( 'schema' );
			$name = is_array( $s ) && ! empty( $s['name'] ) ? $s['name'] : get_bloginfo( 'name' );
			/* translators: 1: business, 2: link */
			$msg = sprintf( __( '¡Hola! Gracias por elegir %1$s. ¿Nos ayudás con tu opinión en Google? Son 30 segundos y nos ayuda muchísimo: %2$s', 'optimizador-pro' ), $name, $rl );
			echo '<h4>' . esc_html__( 'Para pedir reseñas', 'optimizador-pro' ) . '</h4>';
			echo '<div class="opro-ticket"><textarea class="large-text" rows="3" readonly>' . esc_textarea( $msg ) . '</textarea><p><button type="button" class="button opro-copy">' . esc_html__( 'Copiar mensaje', 'optimizador-pro' ) . '</button> <a class="button" href="' . esc_url( 'https://wa.me/?text=' . rawurlencode( $msg ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Abrir en WhatsApp', 'optimizador-pro' ) . '</a> <a class="button-link" href="' . esc_url( $rl ) . '" target="_blank" rel="noopener">' . esc_html__( 'Probar el enlace', 'optimizador-pro' ) . '</a></p></div>';
			echo '<p class="opro-muted">' . esc_html__( 'Mandalo después de cada trabajo terminado, por WhatsApp o en el correo de cierre. El código QR para imprimir lo da el mismo Perfil de Empresa.', 'optimizador-pro' ) . '</p>';
		}

		echo '<h4>' . esc_html__( 'En tu Perfil de Empresa (se hace en Google)', 'optimizador-pro' ) . '</h4><ol>';
		foreach ( OPRO_Growth::gbp_tasks() as $t ) {
			echo '<li>' . esc_html( $t ) . '</li>';
		}
		echo '</ol></div>';
	}

	/**
	 * Acciones.
	 *
	 * @param string $op Acción.
	 * @param string $id Dato.
	 * @return array|WP_Error|null
	 */
	public static function op( $op, $id ) {
		unset( $id );
		switch ( $op ) {
			case 'gr_opps':
				$o = OPRO_Growth::opportunities( true );
				/* translators: %d: n */
				return is_wp_error( $o ) ? $o : array( 'changed' => array( sprintf( __( 'Encontré %d oportunidades.', 'optimizador-pro' ), count( $o['near'] ) + count( $o['ctr'] ) ) ) );
			case 'gr_links':
				$l = OPRO_Growth::links();
				/* translators: 1: orphans, 2: suggestions */
				return array( 'changed' => array( sprintf( __( '%1$d páginas sin enlaces y %2$d enlaces sugeridos.', 'optimizador-pro' ), count( $l['orphans'] ), count( $l['suggest'] ) ) ) );
			case 'gr_local':
				// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verificado en el manejador AJAX.
				$r = OPRO_Growth::save_local( isset( $_POST['review'] ) ? sanitize_text_field( wp_unslash( $_POST['review'] ) ) : '', isset( $_POST['gbp'] ) ? sanitize_text_field( wp_unslash( $_POST['gbp'] ) ) : '' );
				// phpcs:enable
				delete_transient( 'opro_growth_home' );
				return $r;
		}
		return null;
	}
}
