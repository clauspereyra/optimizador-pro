<?php
/**
 * Pestaña "Piloto automático" (v1.5).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Panel del Piloto automático.
 */
class OPRO_Admin_Pilot {

	/**
	 * Nombre de cada grupo.
	 *
	 * @return array
	 */
	private static function groups() {
		return array(
			'seguridad'   => __( 'Seguridad', 'optimizador-pro' ),
			'medicion'    => __( 'Medición', 'optimizador-pro' ),
			'seo'         => __( 'SEO y textos', 'optimizador-pro' ),
			'rendimiento' => __( 'Velocidad y diseño', 'optimizador-pro' ),
			'limpieza'    => __( 'Limpieza', 'optimizador-pro' ),
		);
	}

	/**
	 * Pestaña.
	 */
	public static function render() {
		$s    = OPRO_Pilot::state();
		$base = add_query_arg( array( 'page' => OPRO_Admin::SLUG ), admin_url( 'admin.php' ) );
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Arreglar todo (Piloto automático)', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Todo lo que el plugin sabe arreglar, en una sola lista. Tocá "Arreglar todo" y listo: se aplica de a uno, revisando la home después de cada arreglo; si algo se rompe, ese arreglo se deshace solo. Lo que hay que hacer a mano viene con los pasos.', 'optimizador-pro' ) . '</p></div></div>';
		echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';

		$pend  = OPRO_Pilot::pending();
		$fixes = array_filter(
			$pend,
			function ( $i ) {
				return '' !== $i['fix'] && 'ai_alt' !== $i['fix']; // La IA tiene costo: se usa con su botón.
			}
		);
		echo '<div class="opro-card" id="opro-pilot"><div class="opro-pilot-head"><div>';
		if ( ! $s['time'] ) {
			echo '<p><strong>' . esc_html__( 'Todavía no hizo la primera revisión.', 'optimizador-pro' ) . '</strong></p>';
		} else {
			/* translators: %s: time ago */
			echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Última revisión: hace %s.', 'optimizador-pro' ), human_time_diff( $s['time'] ) ) ) . '</p>';
		}
		$today = OPRO_Fixer::today_count();
		echo '</div><p class="opro-actions">' . ( $today ? '<button type="button" class="button-link opro-as-op" data-op="pilot_undo_today" data-confirm="' . esc_attr( sprintf( /* translators: %d: n */ __( '¿Deshacer los %d cambios de las últimas 24 horas? Los que no se pueden deshacer (actualizaciones, reemplazos de direcciones) quedan como están.', 'optimizador-pro' ), $today ) ) . '">' . esc_html( sprintf( /* translators: %d: n */ __( 'Deshacer todo lo de hoy (%d)', 'optimizador-pro' ), $today ) ) . '</button> ' : '' ) . '<button type="button" class="button" id="opro-pilot-scan"' . ( $s['time'] ? '' : ' data-auto="1"' ) . '>' . esc_html__( 'Revisar ahora', 'optimizador-pro' ) . '</button>';
		echo '</p>';
		echo '</div>';
		$safe = array_filter(
			$fixes,
			function ( $i ) {
				return 'bajo' === $i['risk'] && $i['undo'];
			}
		);
		if ( $fixes ) {
			echo '<div class="opro-pilot-big">';
			if ( $safe ) {
				/* translators: %d: n */
				echo '<button type="button" class="button button-primary button-hero opro-pilot-all" data-risk="bajo" data-confirm="' . esc_attr( sprintf( __( '¿Aplicar los %d arreglos sin riesgo? Se aplican de a uno y cada uno se puede deshacer.', 'optimizador-pro' ), count( $safe ) ) ) . '">' . esc_html( sprintf( __( 'Arreglar todo lo seguro (%d)', 'optimizador-pro' ), count( $safe ) ) ) . '</button> ';
			}
			if ( count( $fixes ) > count( $safe ) ) {
				/* translators: %d: n */
				echo '<button type="button" class="button button-hero opro-pilot-all" data-risk="medio" data-confirm="' . esc_attr( sprintf( __( '¿Aplicar los %d arreglos, incluidos los de "revisá después"? Al terminar, mirá el sitio en una ventana de incógnito (menús, sliders, formularios).', 'optimizador-pro' ), count( $fixes ) ) ) . '">' . esc_html( sprintf( __( 'Arreglar todo, incluidos los de riesgo medio (%d)', 'optimizador-pro' ), count( $fixes ) ) ) . '</button>';
			}
			echo '<p class="opro-muted">' . esc_html__( '"Sin riesgo": no cambia cómo se ve ni cómo funciona el sitio y se puede deshacer. "Revisá después": suele andar bien, pero conviene mirar el sitio al terminar.', 'optimizador-pro' ) . '</p></div>';
		}

		if ( $s['time'] && ! $pend ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'No hay nada pendiente. El sitio está en orden.', 'optimizador-pro' ) . '</p>';
		}
		$risk = array(
			'bajo'  => __( 'sin riesgo', 'optimizador-pro' ),
			'medio' => __( 'revisá después', 'optimizador-pro' ),
		);
		foreach ( self::groups() as $g => $glabel ) {
			$rows = '';
			foreach ( $pend as $k => $it ) {
				if ( $it['group'] !== $g ) {
					continue;
				}
				$meta = array();
				if ( '' !== $it['fix'] ) {
					$meta[] = '<span class="opro-tag opro-tag-' . esc_attr( $it['risk'] ) . '">' . esc_html( $risk[ $it['risk'] ] ?? $it['risk'] ) . '</span>';
					$meta[] = $it['undo'] ? esc_html__( 'se puede deshacer', 'optimizador-pro' ) : esc_html__( 'no se deshace desde el historial', 'optimizador-pro' );
				} else {
					$meta[] = '<span class="opro-tag">' . esc_html__( 'a mano', 'optimizador-pro' ) . '</span>';
				}
				$btn = '' !== $it['fix']
					? '<button type="button" class="button button-primary button-small opro-pilot-apply" data-key="' . esc_attr( $k ) . '">' . esc_html__( 'Aprobar', 'optimizador-pro' ) . '</button> '
					: ( $it['tab'] ? '<a class="button button-small" href="' . esc_url( $base . '&tab=' . $it['tab'] ) . '">' . esc_html__( 'Ver', 'optimizador-pro' ) . '</a> ' : '' );
				$tk = '';
				if ( 'ai_alt' === $k ) {
					$btn = '<button type="button" class="button button-primary button-small opro-ai-alt" data-key="' . esc_attr( $k ) . '">' . esc_html__( 'Escribir con IA', 'optimizador-pro' ) . '</button> ';
				}
				if ( ! empty( $it['ticket'] ) ) {
					$btn = '<button type="button" class="button button-primary button-small opro-ticket-btn">' . esc_html__( 'Pedírselo al hosting', 'optimizador-pro' ) . '</button> ';
					$tk  = self::ticket_box( $it['ticket'] );
				}
				$btn .= '<button type="button" class="button-link opro-pilot-ignore" data-key="' . esc_attr( $k ) . '">' . esc_html__( 'Ignorar', 'optimizador-pro' ) . '</button>';
				$steps = '';
				if ( ! empty( $it['steps'] ) ) {
					$steps = '<div class="opro-pilot-steps"><strong>' . esc_html__( 'Cómo hacerlo:', 'optimizador-pro' ) . '</strong><ol><li>' . implode( '</li><li>', array_map( 'esc_html', (array) $it['steps'] ) ) . '</li></ol></div>';
				}
				$rows .= '<tr data-key="' . esc_attr( $k ) . '" data-risk="' . esc_attr( '' === $it['fix'] ? 'manual' : $it['risk'] ) . '" data-undo="' . ( $it['undo'] ? '1' : '0' ) . '"><td><strong>' . esc_html( $it['title'] ) . '</strong><br><span class="opro-muted">' . esc_html( $it['detail'] ) . '</span>' . ( $it['how'] ? '<br><em>' . esc_html( $it['how'] ) . '</em>' : '' ) . $steps . '<br><small class="opro-muted">' . implode( ' · ', $meta ) . '</small>' . $tk . '<div class="opro-pilot-res" hidden></div></td><td class="opro-actions">' . $btn . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( $rows ) {
				echo '<h3>' . esc_html( $glabel ) . '</h3><table class="opro-suggest opro-pilot-list"><tbody>' . $rows . '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado al armar.
			}
		}
		echo '</div>';

		// Ignorados.
		$ign = array_intersect_key( $s['items'], $s['ignored'] );
		if ( $ign ) {
			/* translators: %d: n */
			echo '<div class="opro-card" id="opro-pilot-ign"><details><summary>' . esc_html( sprintf( __( 'Ignorados (%d)', 'optimizador-pro' ), count( $ign ) ) ) . '</summary><table class="opro-suggest"><tbody>';
			foreach ( $ign as $k => $it ) {
				echo '<tr><td>' . esc_html( $it['title'] ) . '</td><td class="opro-actions"><button type="button" class="button button-small opro-as-op" data-op="pilot_unignore" data-id="' . esc_attr( $k ) . '">' . esc_html__( 'Volver a mostrar', 'optimizador-pro' ) . '</button></td></tr>';
			}
			echo '</tbody></table></details></div>';
		}

		// Lo aprobado.
		if ( $s['done'] ) {
			echo '<div class="opro-card" id="opro-pilot-done"><h2>' . esc_html__( 'Lo que aprobaste', 'optimizador-pro' ) . '</h2><table class="opro-suggest"><tbody>';
			foreach ( array_slice( $s['done'], 0, 15 ) as $d ) {
				$u = get_userdata( $d['user'] );
				echo '<tr><td>' . ( $d['rolled'] ? '↺ ' : '✓ ' ) . '<strong>' . esc_html( $d['title'] ) . '</strong><br><span class="opro-muted">' . esc_html( $d['msg'] ) . '</span></td><td class="opro-muted">' . esc_html( wp_date( 'd/m H:i', $d['time'] ) ) . ( $u ? '<br>' . esc_html( $u->display_name ) : '' ) . '</td></tr>';
			}
			echo '</tbody></table><p class="opro-muted">' . esc_html__( 'Todo queda también en Arreglos automáticos → Historial, donde podés deshacerlo.', 'optimizador-pro' ) . '</p></div>';
		}

		// Ajustes.
		echo '<div class="opro-card" id="opro-pilot-cfg"><h2>' . esc_html__( 'Ajustes', 'optimizador-pro' ) . '</h2><div data-form="pilot">';
		/* translators: %s: email */
		echo '<p><label><input type="checkbox" name="email" value="1"' . checked( $s['email'], 1, false ) . '> ' . esc_html( sprintf( __( 'Avisarme por correo cuando haya algo nuevo (%s)', 'optimizador-pro' ), get_option( 'admin_email' ) ) ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="after_up" value="1"' . checked( $s['after_up'], 1, false ) . '> ' . esc_html__( 'Revisar también 10 minutos después de cada actualización de plugins, tema o WordPress', 'optimizador-pro' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="auto" value="1"' . checked( $s['auto'], 1, false ) . '> ' . esc_html__( 'Aplicar solos, cada noche, los arreglos sin riesgo (los que se pueden deshacer). Te llega un correo con lo que se hizo. Los de riesgo medio siempre esperan tu OK.', 'optimizador-pro' ) . '</label></p>';
		echo '<p class="opro-muted">' . esc_html__( 'La autorreparación del diseño (caché vieja sin CSS) es aparte: se maneja en Optimizaciones → "Autorreparar el diseño si se rompe".', 'optimizador-pro' ) . '</p>';
		echo '<p><button type="button" class="button opro-pr-save" data-op="pilot_cfg">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div></div>';
	}

	/**
	 * Cuadro con el mensaje para el hosting.
	 *
	 * @param string $text Mensaje.
	 * @return string
	 */
	public static function ticket_box( $text ) {
		return '<div class="opro-ticket" hidden><p class="opro-muted">' . esc_html__( 'Copiá este mensaje y pegalo en el chat o en un ticket de soporte de tu hosting. Ya tiene los datos que necesitan.', 'optimizador-pro' ) . '</p><textarea readonly rows="7" class="large-text">' . esc_textarea( $text ) . '</textarea><p><button type="button" class="button opro-copy">' . esc_html__( 'Copiar mensaje', 'optimizador-pro' ) . '</button></p></div>';
	}

	/**
	 * Acciones AJAX.
	 *
	 * @param string $op Acción.
	 * @param string $id Dato.
	 * @return mixed|null
	 */
	public static function op( $op, $id ) {
		switch ( $op ) {
			case 'pilot_scan':
				$s = OPRO_Pilot::scan( false );
				$n = count( array_diff_key( $s['items'], $s['ignored'] ) );
				/* translators: %d: n */
				return array( 'changed' => array( $n ? sprintf( _n( 'Hay %d propuesta para revisar.', 'Hay %d propuestas para revisar.', $n, 'optimizador-pro' ), $n ) : __( 'No encontré nada para arreglar.', 'optimizador-pro' ) ) );
			case 'pilot_apply':
				return OPRO_Pilot::apply( $id );
			case 'pilot_ignore':
			case 'pilot_unignore':
				$r = OPRO_Pilot::ignore( $id, 'pilot_ignore' === $op );
				return is_wp_error( $r ) ? $r : array( 'changed' => array( 'pilot_ignore' === $op ? __( 'Ignorado: no se vuelve a proponer mientras siga igual.', 'optimizador-pro' ) : __( 'Se vuelve a mostrar.', 'optimizador-pro' ) ) );
			case 'pilot_undo_today':
				$r = OPRO_Fixer::undo_today();
				/* translators: 1: undone, 2: skipped */
				return array( 'changed' => array( sprintf( __( 'Se deshicieron %1$d cambios. %2$d no se podían deshacer y quedaron como estaban.', 'optimizador-pro' ), $r['undone'], $r['skipped'] ) ) );
			case 'ai_alt_batch':
				return OPRO_AI::fill_alts( 40 ); // Tandas cortas: ningún hosting corta el pedido.
			case 'ai_save':
				// phpcs:disable WordPress.Security.NonceVerification.Missing
				OPRO_AI::save( isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '', isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '' );
				// phpcs:enable
				if ( ! OPRO_AI::ready() ) {
					return array( 'changed' => array( __( 'Sin clave: la IA queda apagada.', 'optimizador-pro' ) ) );
				}
				$t = OPRO_AI::test();
				return is_wp_error( $t ) ? new WP_Error( 'opro', __( 'Se guardó, pero la prueba falló:', 'optimizador-pro' ) . ' ' . $t->get_error_message() ) : array( 'changed' => array( __( 'Listo: la clave funciona. En "Arreglar todo" vas a ver el botón para escribir los textos alternativos.', 'optimizador-pro' ) ) );
			case 'upd_save':
				if ( ! OPRO_Admin::can_security() ) {
					return new WP_Error( 'opro', __( 'Solo quien puede instalar plugins (o el administrador de la red) puede cambiar de dónde se actualiza el plugin.', 'optimizador-pro' ) );
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$u = isset( $_POST['url'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['url'] ) ) ) : '';
				// v2.9: "usuario/repositorio" de GitHub o la dirección https://… de un update.json.
				$repo = '' !== $u ? OPRO_Updater::repo_of( $u ) : '';
				if ( '' !== $repo ) {
					$u = $repo;
				} elseif ( '' !== $u ) {
					$u = esc_url_raw( $u );
					if ( 0 !== strpos( $u, 'https://' ) ) {
						return new WP_Error( 'opro', __( 'Escribí usuario/repositorio de GitHub o una dirección que empiece con https://', 'optimizador-pro' ) );
					}
				}
				update_option( OPRO_Updater::OPTION, $u, false );
				delete_site_transient( 'update_plugins' );
				$m = OPRO_Updater::manifest( true );
				wp_update_plugins();
				/* translators: %s: version */
				return array( 'changed' => array( '' === $u ? __( 'No se van a buscar actualizaciones.', 'optimizador-pro' ) : ( $m ? sprintf( __( 'Encontrado: versión %s. Si es más nueva, aparece en Plugins.', 'optimizador-pro' ), $m['version'] ) : __( 'Guardado. Todavía no hay una versión publicada ahí (en GitHub: una Release con el zip adjunto).', 'optimizador-pro' ) ) ) );
			case 'pilot_cfg':
				$s = OPRO_Pilot::state();
				// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verificado en ajax_guard.
				$s['email']    = ! empty( $_POST['email'] ) ? 1 : 0;
				$s['after_up'] = ! empty( $_POST['after_up'] ) ? 1 : 0;
				$s['auto']     = ! empty( $_POST['auto'] ) ? 1 : 0;
				$s['auto_user'] = get_current_user_id(); // Para actuar como este administrador en la tarea nocturna.
				// phpcs:enable
				update_option( OPRO_Pilot::OPTION, $s, false );
				return array( 'changed' => array( __( 'Guardado.', 'optimizador-pro' ) ) );
		}
		return null;
	}
}
