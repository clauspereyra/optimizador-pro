<?php
/**
 * Pestaña Ingreso (v2.16): protección, diseño e ingreso con Google.
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pantalla y acciones.
 */
class OPRO_Admin_Access {

	/**
	 * Pantalla.
	 */
	public static function render() {
		$c = OPRO_Access::config();
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Ingreso', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Cómo se ve la pantalla para entrar al panel, con qué se ingresa y cómo se protege.', 'optimizador-pro' ) . '</p></div><div class="opro-hero-actions"><a class="button" href="' . esc_url( wp_login_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Dirección de ingreso', 'optimizador-pro' ) . '</a></div></div>';
		self::render_design( $c );
		self::render_google( $c );
		OPRO_Admin::render_login_cards();
	}

	/**
	 * Diseño con vista previa.
	 *
	 * @param array $c Ajustes.
	 */
	private static function render_design( $c ) {
		$img   = function ( $k, $label, $val ) {
			echo '<div class="opro-img"><label for="opro-ac-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label><span><input type="url" id="opro-ac-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $val ) . '" placeholder="https://"> <button type="button" class="button opro-media" data-to="opro-ac-' . esc_attr( $k ) . '">' . esc_html__( 'Elegir', 'optimizador-pro' ) . '</button></span></div>';
		};
		$color = function ( $k, $label, $val ) {
			echo '<label>' . esc_html( $label ) . ' <input type="color" name="' . esc_attr( $k ) . '" value="' . esc_attr( $val ) . '"></label>';
		};
		echo '<div class="opro-card" id="opro-ac-design"><h2>' . esc_html__( 'Diseño de la pantalla de ingreso', 'optimizador-pro' ) . '</h2><div class="opro-ac">';
		echo '<form id="opro-ac-form" method="post" target="opro-ac-frame" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-form="design"><input type="hidden" name="action" value="opro_login_preview">';
		wp_nonce_field( 'opro_login_preview', '_wpnonce', false );
		echo '<p><label><input type="checkbox" name="design" value="1"' . checked( $c['design'], 1, false ) . '> <strong>' . esc_html__( 'Usar este diseño', 'optimizador-pro' ) . '</strong></label></p>';
		echo '<fieldset class="opro-seg-radio"><legend>' . esc_html__( 'Disposición', 'optimizador-pro' ) . '</legend>';
		foreach ( array( 'left' => __( 'Izquierda', 'optimizador-pro' ), 'center' => __( 'Centro', 'optimizador-pro' ), 'right' => __( 'Derecha', 'optimizador-pro' ) ) as $k => $t ) {
			echo '<label><input type="radio" name="layout" value="' . esc_attr( $k ) . '"' . checked( $c['layout'], $k, false ) . '> ' . esc_html( $t ) . '</label>';
		}
		echo '</fieldset>';
		$img( 'logo', __( 'Logo (vacío: el nombre del sitio)', 'optimizador-pro' ), $c['logo'] );
		$img( 'bg_img', __( 'Imagen de fondo', 'optimizador-pro' ), $c['bg_img'] );
		echo '<div class="opro-fields">';
		$color( 'bg', __( 'Fondo', 'optimizador-pro' ), $c['bg'] );
		$color( 'card', __( 'Formulario', 'optimizador-pro' ), $c['card'] );
		$color( 'accent', __( 'Botón', 'optimizador-pro' ), $c['accent'] );
		echo '</div><p class="opro-muted">' . esc_html__( 'El color de los textos se elige solo, para que siempre se lean.', 'optimizador-pro' ) . '</p><div class="opro-fields"><label>' . esc_html__( 'Ancho del logo', 'optimizador-pro' ) . ' <input type="range" name="logo_w" min="40" max="400" step="10" value="' . esc_attr( $c['logo_w'] ) . '"></label><label>' . esc_html__( 'Bordes redondeados', 'optimizador-pro' ) . ' <input type="range" name="radius" min="0" max="32" value="' . esc_attr( $c['radius'] ) . '"></label></div>';
		echo '<p><label>' . esc_html__( 'Título', 'optimizador-pro' ) . '<br><input type="text" name="title" class="large-text" value="' . esc_attr( $c['title'] ) . '" placeholder="' . esc_attr__( 'Bienvenido', 'optimizador-pro' ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Texto debajo del título', 'optimizador-pro' ) . '<br><textarea name="text" class="large-text" rows="2">' . esc_textarea( $c['text'] ) . '</textarea></label></p>';
		echo '<p><label>' . esc_html__( 'Pie (por ejemplo, un contacto de soporte)', 'optimizador-pro' ) . '<br><input type="text" name="foot" class="large-text" value="' . esc_attr( $c['foot'] ) . '"></label></p>';
		echo '<p><label><input type="checkbox" name="hide_back" value="1"' . checked( $c['hide_back'], 1, false ) . '> ' . esc_html__( 'Sacar el enlace para volver al sitio', 'optimizador-pro' ) . '</label></p><p><label><input type="checkbox" name="hide_lang" value="1"' . checked( $c['hide_lang'], 1, false ) . '> ' . esc_html__( 'Sacar el selector de idioma', 'optimizador-pro' ) . '</label></p>';
		if ( current_user_can( 'edit_css' ) ) {
			echo '<details class="opro-advanced"><summary>' . esc_html__( 'CSS propio', 'optimizador-pro' ) . '</summary><label class="screen-reader-text" for="opro-ac-css">CSS</label><textarea id="opro-ac-css" name="css" class="large-text code" rows="6" placeholder="body.opro-in #login { }">' . esc_textarea( $c['css'] ) . '</textarea></details>';
		}
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="ac_design">' . esc_html__( 'Guardar el diseño', 'optimizador-pro' ) . '</button></p></form>';
		echo '<div class="opro-ac-view"><p class="opro-muted">' . esc_html__( 'Vista previa: cambia mientras editás.', 'optimizador-pro' ) . '</p><iframe name="opro-ac-frame" id="opro-ac-frame" title="' . esc_attr__( 'Vista previa del ingreso', 'optimizador-pro' ) . '"></iframe></div></div></div>';
	}

	/**
	 * Google y sesión.
	 *
	 * @param array $c Ajustes.
	 */
	private static function render_google( $c ) {
		$by = OPRO_Access::blocked_by();
		$me = '' !== (string) get_user_meta( get_current_user_id(), OPRO_Access::SUB, true );
		echo '<div class="opro-card" id="opro-ac-google"><h2>' . esc_html__( 'Ingresar con Google', 'optimizador-pro' ) . ( $c['google'] && '' === $by ? ' <span class="opro-badge badge-ok">' . esc_html__( 'Encendido', 'optimizador-pro' ) . '</span>' : '' ) . '</h2><p class="opro-muted">' . esc_html__( 'Suma un botón de Google al ingreso. Solo entra quien ya tiene un usuario en el sitio con ese mismo correo: nunca crea cuentas. Los bloqueos por intentos y la verificación en dos pasos siguen valiendo.', 'optimizador-pro' ) . '</p>';
		if ( '' !== $by ) {
			/* translators: %s: plugin */
			echo '<p class="opro-warning">' . esc_html( sprintf( __( '%s maneja los dos pasos de este sitio y el ingreso con Google los saltearía, así que acá no se puede encender.', 'optimizador-pro' ), $by ) ) . '</p>';
		}
		echo '<div data-form="google"><p><label><input type="checkbox" name="google" value="1"' . checked( $c['google'], 1, false ) . disabled( '' !== $by, true, false ) . '> <strong>' . esc_html__( 'Mostrar el botón de Google', 'optimizador-pro' ) . '</strong></label></p>';
		echo '<details' . ( $c['g_id'] ? '' : ' open' ) . '><summary><strong>' . esc_html__( 'Cómo conseguir los datos de Google (una sola vez, gratis)', 'optimizador-pro' ) . '</strong></summary><ol><li>' . esc_html__( 'Entrá a console.cloud.google.com, creá un proyecto y abrí "Google Auth Platform". Completá el nombre y el correo; en Audiencia elegí "Externo" y publicá la app.', 'optimizador-pro' ) . '</li><li>' . esc_html__( 'En Clientes, creá uno de tipo "Aplicación web".', 'optimizador-pro' ) . '</li><li>' . esc_html__( 'En "URI de redireccionamiento autorizados" pegá esta dirección, tal cual:', 'optimizador-pro' ) . '<br><code class="opro-uri">' . esc_html( OPRO_Access::redirect_uri() ) . '</code></li><li>' . esc_html__( 'Copiá acá el ID y el secreto que te da.', 'optimizador-pro' ) . '</li></ol><p class="opro-muted">' . esc_html__( 'El mismo cliente sirve para varios sitios: agregale la dirección de cada uno y usá los mismos datos en todos.', 'optimizador-pro' ) . '</p></details>';
		echo '<p><label>' . esc_html__( 'ID de cliente', 'optimizador-pro' ) . '<br><input type="text" name="g_id" class="large-text code" value="' . esc_attr( $c['g_id'] ) . '" autocomplete="off" placeholder="000000000000-xxxx.apps.googleusercontent.com"></label></p>';
		echo '<p><label>' . esc_html__( 'Secreto del cliente', 'optimizador-pro' ) . '<br><input type="password" name="g_secret" class="regular-text" value="" autocomplete="new-password"></label>' . ( $c['g_secret'] ? '<br><span class="opro-muted">' . esc_html__( 'Guardado y cifrado. Dejalo vacío para no cambiarlo.', 'optimizador-pro' ) . '</span>' : '' ) . '</p>';
		echo '<p><label><input type="checkbox" name="g_first" value="1"' . checked( $c['g_first'], 1, false ) . '> ' . esc_html__( 'Mostrar primero Google y dejar usuario y contraseña detrás de un enlace', 'optimizador-pro' ) . '</label></p>';
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="ac_google">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div>';
		if ( $c['google'] && '' === $by ) {
			echo '<p>' . ( $me ? '<span class="opro-good">✓ ' . esc_html__( 'Tu cuenta ya está vinculada.', 'optimizador-pro' ) . '</span>' : '<a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( 'opro_google', 'vincular', home_url( '/' ) ), 'opro_google_link' ) ) . '">' . esc_html__( 'Probarlo ahora: vincular mi cuenta', 'optimizador-pro' ) . '</a>' ) . '</p>';
		}
		echo '</div><div class="opro-card" id="opro-ac-session"><h2>' . esc_html__( 'Duración de la sesión', 'optimizador-pro' ) . '</h2><div data-form="session" class="opro-fields"><label>' . esc_html__( 'Con "Recuérdame", seguir adentro (días; 0 = los 14 de WordPress)', 'optimizador-pro' ) . ' <input type="number" name="days" min="0" max="90" value="' . esc_attr( $c['days'] ) . '"></label><button type="button" class="button opro-pr-save" data-op="ac_session" style="align-self:flex-end">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></div></div>';
	}

	/**
	 * Acciones (las llama ajax_assist, que ya revisó el nonce).
	 *
	 * @param string $op Acción.
	 * @return array|WP_Error|null null si no es de esta pestaña.
	 */
	public static function op( $op ) {
		if ( 0 !== strpos( $op, 'ac_' ) ) {
			return null;
		}
		if ( ! OPRO_Updates::can() ) {
			return new WP_Error( 'opro', __( 'Sin permisos.', 'optimizador-pro' ) );
		}
		$p = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Nonce en ajax_assist; se limpia en clean() y save_google().
		switch ( $op ) {
			case 'ac_design':
				$c = OPRO_Access::clean( $p, OPRO_Access::config() );
				update_option( OPRO_Access::OPTION, $c, true );
				return array( 'changed' => array( $c['design'] ? __( 'Guardado. Abrilo en una ventana de incógnito para verlo.', 'optimizador-pro' ) : __( 'Guardado, pero el diseño está apagado: marcá "Usar este diseño".', 'optimizador-pro' ) ) );
			case 'ac_google':
				$r = OPRO_Access::save_google( $p );
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'Guardado.', 'optimizador-pro' ) ) );
			case 'ac_session':
				$c         = OPRO_Access::config();
				$c['days'] = isset( $p['days'] ) ? max( 0, min( 90, absint( $p['days'] ) ) ) : 0;
				update_option( OPRO_Access::OPTION, $c, true );
				return array( 'changed' => array( __( 'Guardado: vale desde el próximo ingreso.', 'optimizador-pro' ) ) );
		}
		return null;
	}
}
