<?php
/**
 * Pestaña "Respuestas (AEO)" (v2.2).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pantalla AEO.
 */
class OPRO_Admin_AEO {

	/**
	 * Pantalla.
	 */
	public static function render() {
		$rep = OPRO_AEO::report();
		$ai  = OPRO_AI::ready();
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Respuestas (AEO)', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'AEO es preparar el sitio para que Google (los fragmentos destacados y las respuestas con IA), ChatGPT, Perplexity y los asistentes de voz puedan tomar tus respuestas y citarte. Se logra con tres cosas: una respuesta clara al principio de cada página, preguntas frecuentes reales y datos estructurados. Acá ves cómo está cada página y podés cargar las preguntas: se muestran al final de la página (con el estilo de tu tema) y se publican con el marcado FAQPage.', 'optimizador-pro' ) . '</p></div></div>';
		echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';

		$avg   = (int) $rep['avg'];
		$class = $avg >= 75 ? 'opro-good' : ( $avg >= 50 ? 'opro-warn' : 'opro-bad' );
		echo '<div class="opro-card" id="opro-aeo-sum"><div class="opro-pilot-head"><div>';
		/* translators: %d: score */
		echo '<p style="font-size:1.4em;margin:0"><strong class="' . esc_attr( $class ) . '">' . esc_html( sprintf( __( 'Preparación para respuestas: %d/100', 'optimizador-pro' ), $avg ) ) . '</strong></p>';
		/* translators: 1: n pages, 2: time ago */
		echo '<p class="opro-muted">' . esc_html( sprintf( __( '%1$d páginas revisadas hace %2$s.', 'optimizador-pro' ), count( $rep['rows'] ), human_time_diff( (int) $rep['time'] ) ) ) . '</p>';
		echo '</div><p class="opro-actions"><button type="button" class="button opro-as-op" data-op="aeo_scan">' . esc_html__( 'Revisar de nuevo', 'optimizador-pro' ) . '</button></p></div>';
		echo '<ul class="opro-muted" style="list-style:disc;margin-left:1.5em">';
		echo '<li>' . esc_html__( 'Ya está activo: "speakable" en la home y en las páginas (le indica a los asistentes de voz qué leer), fecha de actualización en los datos estructurados y las preguntas en llms.txt.', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'Google ya no muestra resultados especiales de "Cómo hacer" (HowTo) y desde 2023 muestra las preguntas frecuentes destacadas casi solo en sitios de salud y gobierno. Igual conviene tenerlas: los buscadores con IA las leen y las citan, y responden lo que la gente pregunta.', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'Nadie puede garantizar que una IA te cite. Esto aumenta las chances; el contenido útil y actualizado sigue siendo lo principal.', 'optimizador-pro' ) . '</li>';
		echo '</ul>';
		if ( ! $ai ) {
			$url = add_query_arg( array( 'page' => OPRO_Admin::SLUG, 'tab' => 'ajustes' ), admin_url( 'admin.php' ) ) . '#opro-ai';
			echo '<p class="opro-muted">' . esc_html__( 'Tres formas de que te propongan las preguntas, siempre para revisar antes de publicar: "Proponer gratis" (sin IA: usa tus búsquedas reales de Search Console, los datos de la empresa y frases de la página), "Copiar pedido para mi Claude" (lo pegás en tu chat de Claude, sin gastar crédito de la API) o, si cargás una clave, con la API (menos de 1 centavo de dólar por página).', 'optimizador-pro' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Configurar la API', 'optimizador-pro' ) . '</a></p>';
		}
		echo '</div>';

		echo '<div class="opro-card" id="opro-aeo-pages"><h3>' . esc_html__( 'Páginas', 'optimizador-pro' ) . '</h3>';
		if ( ! $rep['rows'] ) {
			echo '<p>' . esc_html__( 'No encontré páginas publicadas para revisar.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped opro-aeo-table"><thead><tr><th>' . esc_html__( 'Página', 'optimizador-pro' ) . '</th><th style="width:70px">' . esc_html__( 'Puntaje', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Qué falta', 'optimizador-pro' ) . '</th><th style="width:90px">' . esc_html__( 'Preguntas', 'optimizador-pro' ) . '</th><th style="width:150px"></th></tr></thead><tbody>';
		foreach ( $rep['rows'] as $r ) {
			$id  = (int) $r['id'];
			$cls = $r['score'] >= 75 ? 'opro-good' : ( $r['score'] >= 50 ? 'opro-warn' : 'opro-bad' );
			echo '<tr data-id="' . esc_attr( (string) $id ) . '"><td><a href="' . esc_url( get_permalink( $id ) ) . '" target="_blank" rel="noopener">' . esc_html( $r['title'] ? $r['title'] : '#' . $id ) . '</a>' . ( ! empty( $r['front'] ) ? ' <span class="opro-muted">(' . esc_html__( 'inicio', 'optimizador-pro' ) . ')</span>' : '' ) . ( 'post' === $r['type'] ? ' <span class="opro-muted">(' . esc_html__( 'entrada', 'optimizador-pro' ) . ')</span>' : '' ) . '</td>';
			echo '<td><strong class="' . esc_attr( $cls ) . '">' . (int) $r['score'] . '</strong></td><td>';
			if ( $r['issues'] ) {
				echo '<ul style="margin:0;list-style:disc;margin-left:1.2em">';
				foreach ( $r['issues'] as $is ) {
					echo '<li>' . esc_html( $is ) . '</li>';
				}
				echo '</ul>';
			} else {
				echo '<span class="opro-good">✓ ' . esc_html__( 'Bien preparada', 'optimizador-pro' ) . '</span>';
			}
			echo '</td><td>' . (int) $r['own'] . ( $r['faq'] > $r['own'] ? ' <span class="opro-muted" title="' . esc_attr__( 'Acordeones o bloques de preguntas que ya tenía la página', 'optimizador-pro' ) . '">+' . (int) ( $r['faq'] - $r['own'] ) . '</span>' : '' ) . '</td>';
			echo '<td><button type="button" class="button opro-aeo-open">' . esc_html__( 'Preguntas y respuesta', 'optimizador-pro' ) . '</button></td></tr>';
			// Editor (oculto hasta que se abre).
			echo '<tr class="opro-aeo-ed" data-id="' . esc_attr( (string) $id ) . '" hidden><td colspan="5"><div class="opro-aeo-box">';
			echo '<h4 style="margin-top:0">' . esc_html__( 'Preguntas frecuentes de esta página', 'optimizador-pro' ) . '</h4>';
			echo '<p class="opro-muted">' . esc_html__( 'Escribí preguntas que hacen tus clientes de verdad, con respuestas cortas (2 a 4 frases) que empiecen respondiendo. No se muestran en la página: se publican solo en los datos estructurados (FAQPage) para Google y las IAs. Si querés que se vean en algún lugar, poné el atajo [opro_faq] (en Elementor, con un widget "Shortcode").', 'optimizador-pro' ) . '</p>';
			echo '<div class="opro-aeo-list">';
			$faq = OPRO_AEO::faq( $id );
			foreach ( $faq ? $faq : array( array( 'q' => '', 'a' => '' ) ) as $f ) {
				self::qa_row( $f['q'], $f['a'] );
			}
			echo '</div>';
			echo '<p><button type="button" class="button-link opro-aeo-add">+ ' . esc_html__( 'Agregar pregunta', 'optimizador-pro' ) . '</button></p>';
			$post = get_post( $id );
			$cost = ( $ai && $post ) ? OPRO_AEO::cost( OPRO_AEO::summary_prompt( $post ), 1200 ) : 0;
			/* translators: %s: cost in USD */
			$cost_txt = sprintf( __( '≈ US$ %s', 'optimizador-pro' ), number_format_i18n( max( 0.001, $cost ), 3 ) );
			echo '<p class="opro-actions" style="text-align:left">';
			echo '<button type="button" class="button opro-aeo-free" data-op="aeo_faq_free">' . esc_html__( 'Proponer gratis (sin IA)', 'optimizador-pro' ) . '</button> ';
			echo '<button type="button" class="button opro-aeo-prompt" data-kind="faq">' . esc_html__( 'Copiar pedido para mi Claude', 'optimizador-pro' ) . '</button> ';
			if ( $ai ) {
				echo '<button type="button" class="button opro-aeo-ai" data-op="aeo_faq_ai" data-cost="' . esc_attr( $cost_txt ) . '">' . esc_html__( 'Con la API de Claude', 'optimizador-pro' ) . ' <span class="opro-muted">(' . esc_html( $cost_txt ) . ')</span></button> ';
			}
			echo '<button type="button" class="button button-primary opro-aeo-save" style="float:right">' . esc_html__( 'Guardar y publicar', 'optimizador-pro' ) . '</button></p>';
			// Ida y vuelta con el chat de Claude (no usa crédito de la API).
			echo '<div class="opro-ticket opro-aeo-pastebox" data-kind="faq" hidden><p><strong>' . esc_html__( 'El pedido ya está copiado.', 'optimizador-pro' ) . '</strong> ' . esc_html__( 'Abrí Claude, pegalo en un chat nuevo, copiá toda la respuesta y pegala acá abajo.', 'optimizador-pro' ) . ' <a href="https://claude.ai/new" target="_blank" rel="noopener">' . esc_html__( 'Abrir Claude', 'optimizador-pro' ) . '</a></p>';
			echo '<textarea class="large-text opro-aeo-paste" rows="5" placeholder="' . esc_attr__( 'Pegá acá la respuesta de Claude…', 'optimizador-pro' ) . '"></textarea>';
			echo '<p><button type="button" class="button opro-aeo-load">' . esc_html__( 'Cargar las preguntas', 'optimizador-pro' ) . '</button> <button type="button" class="button-link opro-aeo-recopy">' . esc_html__( 'Copiar el pedido otra vez', 'optimizador-pro' ) . '</button></p></div>';

			echo '<hr><h4>' . esc_html__( 'Párrafo de respuesta directa', 'optimizador-pro' ) . '</h4><p class="opro-muted">' . esc_html__( 'Es el primer párrafo de la página: 2 o 3 frases que dicen qué ofrecés, para quién y dónde. Te lo proponemos y vos lo pegás al principio de la página en Elementor (el plugin no toca tu diseño).', 'optimizador-pro' ) . '</p>';
			echo '<p><button type="button" class="button opro-aeo-sum" data-op="aeo_sum_free">' . esc_html__( 'Proponer gratis (sin IA)', 'optimizador-pro' ) . '</button> ';
			echo '<button type="button" class="button opro-aeo-prompt" data-kind="sum">' . esc_html__( 'Copiar pedido para mi Claude', 'optimizador-pro' ) . '</button> ';
			if ( $ai ) {
				echo '<button type="button" class="button opro-aeo-sum" data-op="aeo_sum_ai" data-cost="' . esc_attr( $cost_txt ) . '">' . esc_html__( 'Con la API de Claude', 'optimizador-pro' ) . '</button>';
			}
			echo '</p>';
			echo '<div class="opro-ticket opro-aeo-sumbox" hidden><p class="opro-muted opro-aeo-sumhint" hidden>' . esc_html__( 'El pedido ya está copiado: pegalo en Claude y pegá la respuesta acá (o editala directamente).', 'optimizador-pro' ) . ' <a href="https://claude.ai/new" target="_blank" rel="noopener">' . esc_html__( 'Abrir Claude', 'optimizador-pro' ) . '</a></p><textarea class="large-text" rows="4"></textarea><p><button type="button" class="button opro-copy">' . esc_html__( 'Copiar', 'optimizador-pro' ) . '</button></p></div>';
			echo '</div></td></tr>';
		}
		echo '</tbody></table>';
		echo '<template id="opro-aeo-tpl">';
		self::qa_row( '', '' );
		echo '</template>';
		echo '</div>';
	}

	/**
	 * Fila de pregunta y respuesta.
	 *
	 * @param string $q Pregunta.
	 * @param string $a Respuesta.
	 */
	private static function qa_row( $q, $a ) {
		echo '<div class="opro-aeo-qa" style="margin-bottom:10px;padding:8px;border:1px solid #dcdcde;border-radius:4px">';
		echo '<input type="text" class="large-text opro-aeo-q" style="display:block;width:100%;font-weight:600;margin-bottom:6px" placeholder="' . esc_attr__( '¿Pregunta?', 'optimizador-pro' ) . '" value="' . esc_attr( $q ) . '">';
		echo '<textarea class="large-text opro-aeo-a" rows="3" style="display:block;width:100%" placeholder="' . esc_attr__( 'Respuesta', 'optimizador-pro' ) . '">' . esc_textarea( $a ) . '</textarea>';
		echo '<button type="button" class="button-link opro-aeo-del" style="color:#b32d2e">' . esc_html__( 'Quitar', 'optimizador-pro' ) . '</button></div>';
	}

	/**
	 * Acciones.
	 *
	 * @param string $op Acción.
	 * @param string $id Dato.
	 * @return array|WP_Error|null
	 */
	public static function op( $op, $id ) {
		switch ( $op ) {
			case 'aeo_scan':
				$rep = OPRO_AEO::audit();
				/* translators: 1: n, 2: score */
				return array( 'changed' => array( sprintf( __( 'Revisadas %1$d páginas. Puntaje promedio: %2$d/100.', 'optimizador-pro' ), count( $rep['rows'] ), $rep['avg'] ) ) );
			case 'aeo_faq_free':
				$r = OPRO_AEO::rule_faq( (int) $id );
				return is_wp_error( $r ) ? $r : array( 'items' => $r );
			case 'aeo_sum_free':
				$r = OPRO_AEO::rule_summary( (int) $id );
				return is_wp_error( $r ) ? $r : array( 'text' => $r );
			case 'aeo_prompt':
				$p = get_post( (int) $id );
				if ( ! $p || ! current_user_can( 'edit_post', $p->ID ) ) {
					return new WP_Error( 'opro', __( 'No se encontró la página.', 'optimizador-pro' ) );
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verificado en el manejador AJAX.
				$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'faq';
				return array( 'text' => 'sum' === $kind ? OPRO_AEO::summary_prompt( $p ) : OPRO_AEO::faq_prompt( $p ) );
			case 'aeo_faq_ai':
				$r = OPRO_AEO::ai_faq( (int) $id );
				return is_wp_error( $r ) ? $r : array( 'items' => $r );
			case 'aeo_sum_ai':
				$r = OPRO_AEO::ai_summary( (int) $id );
				return is_wp_error( $r ) ? $r : array( 'text' => $r );
			case 'aeo_faq_save':
				$raw   = isset( $_POST['items'] ) ? json_decode( wp_unslash( $_POST['items'] ), true ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verificado en el manejador AJAX; se limpia en OPRO_AEO::clean().
				$saved = OPRO_AEO::save_faq( (int) $id, is_array( $raw ) ? $raw : array() );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				/* translators: %d: n */
				return array( 'changed' => array( $saved ? sprintf( _n( 'Publicada %d pregunta. Se puede deshacer en Arreglos automáticos → Historial (o con "Deshacer todo lo de hoy").', 'Publicadas %d preguntas. Se puede deshacer en Arreglos automáticos → Historial (o con "Deshacer todo lo de hoy").', $saved, 'optimizador-pro' ), $saved ) : __( 'Se quitaron las preguntas de esta página.', 'optimizador-pro' ) ) );
		}
		return null;
	}
}
