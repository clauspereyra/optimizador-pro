<?php
/**
 * Pestaña "Imágenes": nombres de archivo y datos para SEO (v2.8).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pantalla.
 */
class OPRO_Admin_Media {

	const PER_PAGE = 50;

	/**
	 * Pantalla.
	 */
	public static function render() {
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Imágenes: nombres y datos para SEO', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Cambia el nombre de los archivos (IMG_1234.jpg → mezclas-a-medida-condimo.jpg) y completa título, texto alternativo, leyenda y descripción de toda la biblioteca, sin descargar ni volver a subir nada. Corrige solo todas las páginas que usan cada imagen, redirige las direcciones viejas y se puede deshacer.', 'optimizador-pro' ) . '</p></div></div>';
		echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';
		self::card_plan();
		self::card_config();
		self::card_log();
		self::card_info();
	}

	/**
	 * Configuración.
	 */
	private static function card_config() {
		$c   = OPRO_Media_Rename::config();
		$box = function ( $k, $label, $help = '' ) use ( $c ) {
			echo '<label style="display:block;margin:4px 0"><input type="checkbox" name="' . esc_attr( $k ) . '" value="1"' . checked( ! empty( $c[ $k ] ), true, false ) . '> ' . esc_html( $label ) . ( '' !== $help ? ' <span class="opro-muted">' . esc_html( $help ) . '</span>' : '' ) . '</label>';
		};
		echo '<div class="opro-card" id="opro-mr-cfg"><h3>' . esc_html__( '2. Cómo se arman los nombres', 'optimizador-pro' ) . '</h3><div data-form>';
		echo '<p><strong>' . esc_html__( 'Qué imágenes', 'optimizador-pro' ) . '</strong><br>';
		echo '<label><input type="radio" name="scope" value="all"' . checked( 'all', $c['scope'], false ) . '> ' . esc_html__( 'Todas (las que ya tienen un buen nombre solo se ordenan: minúsculas, sin tildes, con la empresa)', 'optimizador-pro' ) . '</label><br>';
		echo '<label><input type="radio" name="scope" value="bad"' . checked( 'bad', $c['scope'], false ) . '> ' . esc_html__( 'Solo las de nombre sin sentido (IMG_1234, WhatsApp-Image…, capturas, números)', 'optimizador-pro' ) . '</label></p>';
		echo '<p><strong>' . esc_html__( 'Qué agregar al nombre del archivo', 'optimizador-pro' ) . '</strong>';
		/* translators: %s: business */
		$box( 'brand', sprintf( __( 'El nombre de la empresa (%s)', 'optimizador-pro' ), OPRO_Media_Rename::biz() ) );
		$city = OPRO_Media_Rename::city();
		/* translators: %s: city */
		$box( 'city', '' !== $city ? sprintf( __( 'La ciudad (%s)', 'optimizador-pro' ), $city ) : __( 'La ciudad (cargala en SEO y GEO → Datos de la empresa)', 'optimizador-pro' ) );
		echo '</p><p><strong>' . esc_html__( 'Qué textos escribir', 'optimizador-pro' ) . '</strong>';
		$box( 'title', __( 'Título', 'optimizador-pro' ) );
		$box( 'alt', __( 'Texto alternativo (alt)', 'optimizador-pro' ), __( 'el que más pesa para Google y la accesibilidad', 'optimizador-pro' ) );
		$box( 'caption', __( 'Leyenda', 'optimizador-pro' ), __( 'ojo: algunas galerías y widgets la muestran debajo de la imagen', 'optimizador-pro' ) );
		$box( 'desc', __( 'Descripción', 'optimizador-pro' ) );
		echo '<label><input type="radio" name="meta" value="all"' . checked( 'all', $c['meta'], false ) . '> ' . esc_html__( 'Reescribir todo', 'optimizador-pro' ) . '</label> &nbsp; ';
		echo '<label><input type="radio" name="meta" value="empty"' . checked( 'empty', $c['meta'], false ) . '> ' . esc_html__( 'Solo completar lo vacío o lo que es el nombre del archivo', 'optimizador-pro' ) . '</label></p>';
		echo '<p><strong>' . esc_html__( 'Imágenes nuevas', 'optimizador-pro' ) . '</strong>';
		$box( 'upload', __( 'Renombrarlas y completar sus textos al subirlas', 'optimizador-pro' ) );
		/* translators: %s: cost */
		$box( 'ai_upload', sprintf( __( 'Y medio minuto después, mejorarlas con IA (≈ US$ %s por imagen)', 'optimizador-pro' ), number_format_i18n( OPRO_Media_Rename::ai_cost_each(), 4 ) ), OPRO_AI::ready() ? '' : __( '(falta la clave de la API en Ajustes)', 'optimizador-pro' ) );
		echo '</p><p><button type="button" class="button button-primary opro-pr-save" data-op="mr_cfg">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button> <span class="opro-muted">' . esc_html__( 'Si cambiás esto, volvé a analizar para rehacer la lista.', 'optimizador-pro' ) . '</span></p></div></div>';
	}

	/**
	 * Lista de cambios propuestos.
	 */
	private static function card_plan() {
		$plan = OPRO_Media_Rename::plan();
		echo '<div class="opro-card" id="opro-mr-plan"><div class="opro-pilot-head"><h3>' . esc_html__( '1. Revisar y aplicar', 'optimizador-pro' ) . '</h3><p class="opro-actions">';
		echo '<button type="button" class="button' . ( $plan ? '' : ' button-primary' ) . ' opro-loop" data-start="mr_scan_start" data-op="mr_scan_step">' . esc_html( $plan ? __( 'Analizar de nuevo', 'optimizador-pro' ) : __( 'Analizar la biblioteca', 'optimizador-pro' ) ) . '</button>';
		echo '</p></div>';
		echo '<p class="opro-muted">' . esc_html__( 'El análisis busca dónde se usa cada imagen y arma un nombre y textos nuevos. No cambia nada hasta que tocás "Aplicar". Las propuestas gratis salen del nombre actual (si describe algo), del título, de la página donde se usa la imagen y de los datos de la empresa; con IA, Claude mira cada imagen y describe lo que se ve.', 'optimizador-pro' ) . '</p>';
		if ( ! $plan ) {
			echo '</div>';
			return;
		}
		$items   = $plan['items'];
		$pending = array_filter(
			$items,
			function ( $it ) {
				return empty( $it['done'] ) && empty( $it['skip'] );
			}
		);
		$ai      = count(
			array_filter(
				$items,
				function ( $it ) {
					return 'ai' === $it['src'];
				}
			)
		);
		$done    = count(
			array_filter(
				$items,
				function ( $it ) {
					return ! empty( $it['done'] );
				}
			)
		);
		/* translators: 1: n, 2: time ago, 3: ai, 4: done */
		echo '<p><strong>' . esc_html( sprintf( __( '%1$d imágenes para mejorar', 'optimizador-pro' ), count( $items ) ) ) . '</strong> <span class="opro-muted">' . esc_html( sprintf( __( '· análisis de hace %2$s · %3$d con IA · %4$d ya aplicadas', 'optimizador-pro' ), count( $items ), human_time_diff( (int) $plan['time'] ), $ai, $done ) ) . '</span></p>';
		if ( ! $pending ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Todo lo de la lista ya está aplicado (o marcado como "no tocar").', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		$left_ai = count(
			array_filter(
				$pending,
				function ( $it ) {
					return ! in_array( $it['src'], array( 'ai', 'edit' ), true );
				}
			)
		);
		echo '<p class="opro-actions">';
		/* translators: %d: n */
		echo '<button type="button" class="button button-primary opro-loop" data-start="mr_apply_start" data-op="mr_apply_step" data-confirm="' . esc_attr( sprintf( __( 'Se van a renombrar y actualizar %d imágenes. Las páginas que las usan se corrigen solas y las direcciones viejas redirigen. Se puede deshacer desde el historial. ¿Seguir?', 'optimizador-pro' ), count( $pending ) ) ) . '">' . esc_html( sprintf( __( 'Aplicar a %d imágenes', 'optimizador-pro' ), count( $pending ) ) ) . '</button> ';
		if ( $left_ai ) {
			$cost = $left_ai * OPRO_Media_Rename::ai_cost_each();
			if ( OPRO_AI::ready() ) {
				/* translators: 1: n, 2: cost */
				echo '<button type="button" class="button opro-loop" data-start="mr_ai_start" data-op="mr_ai_step" data-confirm="' . esc_attr( sprintf( __( 'Claude va a mirar %1$d imágenes y proponer nombre y textos. Costo aproximado: US$ %2$s, que se descuenta de tu cuenta de Anthropic. No se aplica nada todavía. ¿Seguir?', 'optimizador-pro' ), $left_ai, number_format_i18n( $cost, 2 ) ) ) . '">' . esc_html( sprintf( __( 'Mejorar las propuestas con IA (≈ US$ %s)', 'optimizador-pro' ), number_format_i18n( $cost, 2 ) ) ) . '</button>';
			} else {
				$url = add_query_arg( array( 'page' => OPRO_Admin::SLUG, 'tab' => 'ajustes' ), admin_url( 'admin.php' ) ) . '#opro-ai';
				echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Para usar IA, cargá la clave de Anthropic', 'optimizador-pro' ) . '</a>';
			}
		}
		echo '</p>';
		// Tabla paginada, editable.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page  = isset( $_GET['mrp'] ) ? max( 1, absint( $_GET['mrp'] ) ) : 1;
		$ids   = array_keys( $pending );
		$pages = (int) ceil( count( $ids ) / self::PER_PAGE );
		$page  = min( $page, max( 1, $pages ) );
		$show  = array_slice( $ids, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$src   = array(
			'file'  => __( 'del nombre actual', 'optimizador-pro' ),
			'title' => __( 'del título', 'optimizador-pro' ),
			'page'  => __( 'de la página donde se usa', 'optimizador-pro' ),
			'biz'   => __( 'de la empresa (revisar)', 'optimizador-pro' ),
			'ai'    => __( 'IA', 'optimizador-pro' ),
			'edit'  => __( 'editado a mano', 'optimizador-pro' ),
		);
		echo '<div data-form><input type="hidden" name="ids" value="' . esc_attr( implode( ',', $show ) ) . '">';
		echo '<table class="widefat striped" style="margin-top:8px"><thead><tr><th style="width:64px"></th><th>' . esc_html__( 'Nombre actual → nuevo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Texto alternativo nuevo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Se usa en', 'optimizador-pro' ) . '</th><th style="width:70px">' . esc_html__( 'No tocar', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
		$usage = get_option( OPRO_Media_Rename::USAGE, array() );
		foreach ( $show as $id ) {
			$it  = $items[ $id ];
			$cur = OPRO_Media_Rename::current( $id );
			$ext = $cur ? '.' . $cur[2] : '';
			echo '<tr><td>' . wp_get_attachment_image( $id, array( 60, 60 ), true, array( 'style' => 'width:60px;height:60px;object-fit:cover' ) ) . '</td>';
			echo '<td><code style="font-size:11px">' . esc_html( $it['cur'] . $ext ) . '</code><br><input type="text" name="n_' . (int) $id . '" value="' . esc_attr( $it['n'] ) . '" class="regular-text" style="width:100%;max-width:340px">' . esc_html( $ext ) . '<br><span class="opro-muted">' . esc_html( isset( $src[ $it['src'] ] ) ? $src[ $it['src'] ] : '' ) . '</span></td>';
			$old_alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
			echo '<td><input type="text" name="a_' . (int) $id . '" value="' . esc_attr( $it['a'] ) . '" style="width:100%">' . ( '' !== $old_alt ? '<br><span class="opro-muted">' . esc_html__( 'Ahora:', 'optimizador-pro' ) . ' ' . esc_html( mb_substr( $old_alt, 0, 90 ) ) . '</span>' : '' ) . '</td><td>';
			$used = isset( $usage[ $id ] ) ? array_slice( (array) $usage[ $id ], 0, 2 ) : array();
			if ( ! $used ) {
				echo '<span class="opro-muted">' . esc_html__( 'en ninguna página (o solo por su id)', 'optimizador-pro' ) . '</span>';
			}
			foreach ( $used as $pid ) {
				echo '<a href="' . esc_url( get_permalink( $pid ) ) . '" target="_blank" rel="noopener">' . esc_html( wp_trim_words( get_the_title( $pid ), 6 ) ) . '</a><br>';
			}
			echo '</td><td style="text-align:center"><input type="checkbox" name="s_' . (int) $id . '" value="1"' . checked( ! empty( $it['skip'] ), true, false ) . '></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p><button type="button" class="button opro-pr-save" data-op="mr_plan_save">' . esc_html__( 'Guardar los cambios de esta página de la lista', 'optimizador-pro' ) . '</button></p></div>';
		if ( $pages > 1 ) {
			echo '<p class="opro-muted">';
			for ( $i = 1; $i <= $pages; $i++ ) {
				$u = add_query_arg( array( 'page' => OPRO_Admin::SLUG, 'tab' => 'imagenes', 'mrp' => $i ), admin_url( 'admin.php' ) ) . '#opro-mr-plan';
				echo $i === $page ? '<strong>' . (int) $i . '</strong> ' : '<a href="' . esc_url( $u ) . '">' . (int) $i . '</a> ';
			}
			echo '</p>';
		}
		echo '</div>';
	}

	/**
	 * Historial con deshacer.
	 */
	private static function card_log() {
		$b = OPRO_Media_Rename::batches();
		echo '<div class="opro-card" id="opro-mr-log"><h3>' . esc_html__( '3. Historial', 'optimizador-pro' ) . '</h3>';
		if ( ! $b ) {
			echo '<p class="opro-muted">' . esc_html__( 'Todavía no se renombró ninguna imagen.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Cuándo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Qué', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Imágenes', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $b as $id => $x ) {
			echo '<tr><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' H:i', (int) $x['time'] ) ) . '</td><td>' . esc_html( $x['label'] );
			if ( ! empty( $x['fail'] ) ) {
				echo '<details><summary class="opro-warn">' . esc_html( sprintf( /* translators: %d: n */ __( '%d no se pudieron cambiar', 'optimizador-pro' ), count( $x['fail'] ) ) ) . '</summary><ul style="margin-left:1.4em;list-style:disc">';
				foreach ( (array) $x['fail'] as $f ) {
					echo '<li>' . esc_html( $f ) . '</li>';
				}
				echo '</ul></details>';
			}
			echo '</td><td>' . (int) $x['count'] . '</td><td>';
			if ( ! empty( $x['undone'] ) ) {
				echo '<span class="opro-muted">' . esc_html__( 'Deshecho', 'optimizador-pro' ) . '</span>';
			} else {
				echo '<button type="button" class="button button-small opro-loop" data-start="mr_undo_start" data-op="mr_undo_step" data-id="' . esc_attr( $id ) . '" data-confirm="' . esc_attr__( 'Las imágenes vuelven a sus nombres y textos anteriores y las páginas se corrigen otra vez. ¿Deshacer?', 'optimizador-pro' ) . '">' . esc_html__( 'Deshacer', 'optimizador-pro' ) . '</button>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p class="opro-muted">' . esc_html__( 'Se pueden deshacer las últimas 10 tandas. También podés cambiar el nombre de una sola imagen desde Medios → abrir la imagen → "Nombre del archivo".', 'optimizador-pro' ) . '</p></div>';
	}

	/**
	 * Qué hace y qué no.
	 */
	private static function card_info() {
		$moves = get_option( OPRO_Media_Rename::MOVES, array() );
		echo '<div class="opro-card" id="opro-mr-info"><h3>' . esc_html__( 'Qué hace exactamente', 'optimizador-pro' ) . '</h3><ul style="margin-left:1.4em;list-style:disc">';
		echo '<li>' . esc_html__( 'Renombra el original, la versión reducida (-scaled), todos los tamaños, las copias editadas y las copias WebP/AVIF.', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'Corrige las direcciones en el contenido de todas las páginas y entradas, en Elementor (y su CSS), en WooCommerce, en widgets y en las opciones del tema.', 'optimizador-pro' ) . '</li>';
		/* translators: %d: n */
		echo '<li>' . esc_html( sprintf( __( 'Las direcciones viejas de las imágenes redirigen con 301 a las nuevas (Google Imágenes, enlaces desde otros sitios, correos ya enviados). Ahora hay %d imágenes con dirección vieja redirigida.', 'optimizador-pro' ), is_array( $moves ) ? count( $moves ) : 0 ) ) . '</li>';
		echo '<li>' . esc_html__( 'Vacía la caché del sitio y la de Elementor al terminar.', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'No toca: imágenes que usan otra entrada de la biblioteca con el mismo archivo (traducciones), ni archivos fuera de la biblioteca (CSS del tema, imágenes subidas por FTP).', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'Si el sitio usa un CDN que guarda copias de las imágenes (Cloudflare con "Cache Everything", BunnyCDN, QUIC.cloud), conviene vaciarlo después.', 'optimizador-pro' ) . '</li>';
		echo '</ul></div>';
	}

	/**
	 * Acciones.
	 *
	 * @param string $op Acción.
	 * @param string $id Dato.
	 * @return array|WP_Error|null
	 */
	public static function op( $op, $id ) {
		if ( 0 !== strpos( $op, 'mr_' ) ) {
			return null;
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'opro', __( 'No tenés permiso para cambiar la biblioteca de medios.', 'optimizador-pro' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verificado en el manejador AJAX.
		switch ( $op ) {
			case 'mr_cfg':
				$in = array();
				foreach ( array( 'upload', 'ai_upload', 'title', 'alt', 'caption', 'desc', 'brand', 'city', 'scope', 'meta' ) as $k ) {
					$in[ $k ] = isset( $_POST[ $k ] ) ? sanitize_key( wp_unslash( $_POST[ $k ] ) ) : '';
				}
				OPRO_Media_Rename::save_config( $in );
				return array( 'changed' => array( __( 'Guardado.', 'optimizador-pro' ) ) );
			case 'mr_scan_start':
				OPRO_Media_Rename::scan_start();
				return array(
					'done' => false,
					'msg'  => __( 'Empezando…', 'optimizador-pro' ),
				);
			case 'mr_scan_step':
				return OPRO_Media_Rename::scan_step();
			case 'mr_ai_start':
				return OPRO_Media_Rename::ai_start();
			case 'mr_ai_step':
				return OPRO_Media_Rename::ai_step();
			case 'mr_apply_start':
				return OPRO_Media_Rename::apply_start();
			case 'mr_apply_step':
				return OPRO_Media_Rename::apply_step();
			case 'mr_plan_save':
				$rows = array();
				$ids  = isset( $_POST['ids'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) : array();
				foreach ( $ids as $aid ) {
					if ( ! $aid ) {
						continue;
					}
					$rows[ $aid ] = array(
						'n'    => isset( $_POST[ 'n_' . $aid ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'n_' . $aid ] ) ) : '',
						'a'    => isset( $_POST[ 'a_' . $aid ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'a_' . $aid ] ) ) : '',
						'skip' => ! empty( $_POST[ 's_' . $aid ] ),
					);
				}
				$n = OPRO_Media_Rename::edit_plan( $rows );
				/* translators: %d: n */
				return array( 'changed' => array( sprintf( __( 'Guardado (%d filas cambiadas). Todavía no se aplicó nada.', 'optimizador-pro' ), $n ) ) );
			case 'mr_undo_start':
				return array(
					'done' => false,
					'msg'  => __( 'Deshaciendo…', 'optimizador-pro' ),
				);
			case 'mr_undo_step':
				return OPRO_Media_Rename::undo_step( sanitize_key( $id ) );
		}
		// phpcs:enable
		return null;
	}
}
