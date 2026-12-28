<?php
/**
 * Pestaña Actualizaciones (v2.16).
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pantalla y acciones.
 */
class OPRO_Admin_Updates {

	/**
	 * Lista de opciones.
	 *
	 * @param string $name Campo.
	 * @param array  $opts valor => texto.
	 * @param string $val  Elegido.
	 * @param string $label Etiqueta para lectores de pantalla.
	 */
	private static function select( $name, $opts, $val, $label = '' ) {
		echo '<select name="' . esc_attr( $name ) . '"' . ( $label ? ' aria-label="' . esc_attr( $label ) . '"' : '' ) . '>';
		foreach ( $opts as $k => $t ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $val, $k, false ) . '>' . esc_html( $t ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Pantalla.
	 */
	public static function render() {
		$c     = OPRO_Updates::config();
		$probs = OPRO_Updates::problems();
		$av    = OPRO_Safeup::available();
		$can   = OPRO_Safeup::can_run();
		$run   = ! is_wp_error( $can ) && current_user_can( 'update_plugins' );
		$last  = OPRO_Updates::last_check();
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Actualizaciones', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Decidí qué se actualiza solo, qué se actualiza a mano y qué no se toca: WordPress, cada plugin y cada tema.', 'optimizador-pro' ) . '</p>';
		/* translators: %s: time */
		echo '<p class="opro-muted">' . esc_html( $last ? sprintf( __( 'Última búsqueda de versiones: hace %s.', 'optimizador-pro' ), human_time_diff( $last ) ) : __( 'Todavía no se buscaron versiones nuevas.', 'optimizador-pro' ) ) . '</p></div><div class="opro-hero-actions"><button type="button" class="button button-primary button-hero opro-as-op" data-op="cu_check">' . esc_html__( 'Buscar versiones nuevas', 'optimizador-pro' ) . '</button></div></div>';
		echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';

		self::render_blocks( $probs, $c );
		self::render_core( $c, $run );
		self::render_rules( $c );
		self::render_items( $c, $av, $run );
		self::render_log();
	}

	/**
	 * Quién bloquea.
	 *
	 * @param array $probs Problemas.
	 * @param array $c     Ajustes.
	 */
	private static function render_blocks( $probs, $c ) {
		$open  = OPRO_Updates::unlocked();
		$force = false;
		echo '<div class="opro-card" id="opro-up-blocks"><h2>' . esc_html__( '¿Algo bloquea las actualizaciones?', 'optimizador-pro' ) . '</h2>';
		if ( ! $probs ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'No: este sitio puede actualizar WordPress, plugins y temas.', 'optimizador-pro' ) . '</p>';
		} else {
			$b = array(
				'fail' => array( 'badge-fail', __( 'Bloquea', 'optimizador-pro' ) ),
				'warn' => array( 'badge-warn', __( 'Atención', 'optimizador-pro' ) ),
				'info' => array( 'badge-info', __( 'Dato', 'optimizador-pro' ) ),
			);
			echo '<table class="opro-suggest"><tbody>';
			foreach ( $probs as $p ) {
				$force = $force || $p[4];
				echo '<tr><td style="width:90px"><span class="opro-badge ' . esc_attr( $b[ $p[0] ][0] ) . '">' . esc_html( $b[ $p[0] ][1] ) . '</span></td><td><strong>' . esc_html( $p[1] ) . '</strong><br><span class="opro-muted">' . esc_html( $p[2] ) . '</span></td><td class="opro-actions">';
				if ( $p[3] ) {
					echo '<button type="button" class="button button-small button-primary opro-up-unlock" data-const="' . esc_attr( $p[3] ) . '">' . esc_html__( 'Destrabar', 'optimizador-pro' ) . '</button>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		// Pide la contraseña: con una sesión robada no tiene que alcanzar para habilitar la instalación de código.
		echo '<div class="opro-warning" id="opro-up-pass" data-form="unlock" hidden><p>' . esc_html__( 'Se comenta esa línea de wp-config.php y se prueba el sitio; si algo falla, queda como estaba. Si el bloqueo lo puso el hosting o quien mantiene el sitio, consultalo antes. Para confirmar, escribí tu contraseña del panel.', 'optimizador-pro' ) . '</p><p><input type="hidden" name="id" value=""><label class="screen-reader-text" for="opro-up-pwd">' . esc_html__( 'Tu contraseña', 'optimizador-pro' ) . '</label><input type="password" id="opro-up-pwd" name="pwd" autocomplete="current-password"> <button type="button" class="button button-primary opro-pr-save" data-op="cu_unlock">' . esc_html__( 'Destrabar', 'optimizador-pro' ) . '</button></p></div>';
		if ( $force || $c['force'] ) {
			echo '<div data-form="force"><p><label><input type="checkbox" name="force" value="1"' . checked( $c['force'], 1, false ) . '> ' . esc_html__( 'Ignorar los bloqueos que ponen otros plugins, el tema o códigos agregados', 'optimizador-pro' ) . '</label></p><p class="opro-muted">' . esc_html__( 'No los borra: se saltean mientras esto esté encendido. Si preferís sacarlos de raíz, desactivá el plugin o quitá el código que figura arriba.', 'optimizador-pro' ) . '</p><p><button type="button" class="button opro-pr-save" data-op="cu_force">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div>';
		}
		foreach ( $open as $k ) {
			echo '<p class="opro-muted">';
			/* translators: %s: constant */
			echo esc_html( sprintf( __( 'Destrabaste %s desde acá.', 'optimizador-pro' ), $k ) ) . ' <button type="button" class="button-link opro-as-op" data-op="cu_lock" data-id="' . esc_attr( $k ) . '" data-confirm="' . esc_attr__( '¿Volver a poner ese bloqueo en wp-config.php?', 'optimizador-pro' ) . '">' . esc_html__( 'Volver a bloquear', 'optimizador-pro' ) . '</button></p>';
		}
		echo '</div>';
	}

	/**
	 * WordPress.
	 *
	 * @param array $c   Ajustes.
	 * @param bool  $run ¿Se puede actualizar desde acá?
	 */
	private static function render_core( $c, $run ) {
		$o = OPRO_Updates::core_offer();
		$v = get_bloginfo( 'version' );
		echo '<div class="opro-card" id="opro-up-core"><h2>WordPress ' . esc_html( $v );
		if ( $o && $run && current_user_can( 'update_core' ) ) {
			/* translators: %s: version */
			echo '<button type="button" class="button button-primary opro-loop" data-start="su_start" data-op="su_step" data-id="core">' . esc_html( sprintf( __( 'Actualizar a %s con red', 'optimizador-pro' ), $o->current ) ) . '</button>';
		}
		echo '</h2>';
		if ( $o ) {
			$big = implode( '.', array_slice( explode( '.', $v ), 0, 2 ) ) !== implode( '.', array_slice( explode( '.', $o->current ), 0, 2 ) );
			/* translators: %s: version */
			echo '<p>' . esc_html( sprintf( __( 'Hay una versión nueva: %s.', 'optimizador-pro' ), $o->current ) ) . ' ' . esc_html( $big ? __( 'Es un cambio grande: conviene actualizar primero los plugins y hacer una copia completa.', 'optimizador-pro' ) : __( 'Es de mantenimiento y seguridad: conviene instalarla ya.', 'optimizador-pro' ) ) . '</p>';
		} else {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Al día, según la última búsqueda.', 'optimizador-pro' ) . '</p>';
		}
		echo '<div data-form="core" class="opro-fields"><label>' . esc_html__( 'Actualizar WordPress solo', 'optimizador-pro' ) . ' ';
		self::select(
			'core',
			array(
				'wp'    => __( 'Lo que decida WordPress', 'optimizador-pro' ),
				'minor' => __( 'Solo mantenimiento y seguridad (recomendado)', 'optimizador-pro' ),
				'all'   => __( 'Todas las versiones', 'optimizador-pro' ),
				'off'   => __( 'Nunca', 'optimizador-pro' ),
			),
			$c['core']
		);
		echo '</label><label>' . esc_html__( 'Traducciones', 'optimizador-pro' ) . ' ';
		self::select(
			'lang',
			array(
				'wp'  => __( 'Lo que decida WordPress', 'optimizador-pro' ),
				'on'  => __( 'Actualizar solas', 'optimizador-pro' ),
				'off' => __( 'Nunca', 'optimizador-pro' ),
			),
			$c['lang']
		);
		echo '</label><button type="button" class="button opro-pr-save" data-op="cu_save" style="align-self:flex-end">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></div><p class="opro-muted">' . esc_html__( 'Las automáticas de WordPress las instala WordPress mismo, sin la revisión posterior. El botón de arriba sí copia la base, revisa el sitio y, si algo se rompe, reinstala la versión anterior.', 'optimizador-pro' ) . '</p></div>';
	}

	/**
	 * Regla general y horario.
	 *
	 * @param array $c Ajustes.
	 */
	private static function render_rules( $c ) {
		$opts = array(
			'wp'  => __( 'Lo que diga la pantalla Plugins de WordPress', 'optimizador-pro' ),
			'on'  => __( 'Todos automáticos, con red de seguridad', 'optimizador-pro' ),
			'off' => __( 'Ninguno: solo a mano', 'optimizador-pro' ),
		);
		$days = array( 1 => __( 'Lun', 'optimizador-pro' ), 2 => __( 'Mar', 'optimizador-pro' ), 3 => __( 'Mié', 'optimizador-pro' ), 4 => __( 'Jue', 'optimizador-pro' ), 5 => __( 'Vie', 'optimizador-pro' ), 6 => __( 'Sáb', 'optimizador-pro' ), 7 => __( 'Dom', 'optimizador-pro' ) );
		$hh   = array();
		for ( $i = 0; $i < 24; $i++ ) {
			$hh[ $i ] = sprintf( '%02d:40', $i );
		}
		echo '<div class="opro-card" id="opro-up-rules"><h2>' . esc_html__( 'Regla general', 'optimizador-pro' ) . '</h2><p class="opro-muted">' . esc_html__( 'Vale para todos, salvo los que cambies en la lista de abajo. "Con red" quiere decir que se copia la base, se guarda la versión anterior, se actualiza de a uno y se revisa el sitio. Si algo se rompe, vuelve atrás solo.', 'optimizador-pro' ) . '</p><div data-form="rules"><div class="opro-fields"><label>' . esc_html__( 'Plugins', 'optimizador-pro' ) . ' ';
		self::select( 'plugins', $opts, $c['plugins'] );
		echo '</label><label>' . esc_html__( 'Temas', 'optimizador-pro' ) . ' ';
		$opts['wp'] = __( 'Lo que diga la pantalla Temas de WordPress', 'optimizador-pro' );
		self::select( 'themes', $opts, $c['themes'] );
		echo '</label></div><h3>' . esc_html__( 'Cuándo corren las automáticas', 'optimizador-pro' ) . '</h3><div class="opro-fields"><label>' . esc_html__( 'Hora', 'optimizador-pro' ) . ' ';
		self::select( 'hour', $hh, (int) $c['hour'] );
		echo '</label><label>' . esc_html__( 'Días de espera desde que sale una versión', 'optimizador-pro' ) . ' <input type="number" name="wait" min="0" max="14" value="' . esc_attr( OPRO_Safeup::config()['wait'] ) . '"></label></div><fieldset class="opro-days"><legend>' . esc_html__( 'Días permitidos', 'optimizador-pro' ) . '</legend>';
		foreach ( $days as $n => $t ) {
			echo '<label><input type="checkbox" class="opro-plain" name="day' . (int) $n . '" value="1"' . checked( in_array( $n, $c['days'], true ), true, false ) . '> ' . esc_html( $t ) . '</label>';
		}
		echo '</fieldset><p class="opro-muted">' . esc_html__( 'Una versión que corrige una falla de seguridad conocida no espera. Si algo vuelve atrás, te llega un correo.', 'optimizador-pro' );
		$n = wp_next_scheduled( 'opro_safeup_next' );
		if ( $n ) {
			/* translators: %s: date */
			echo ' ' . esc_html( sprintf( __( 'Próxima tanda: %s.', 'optimizador-pro' ), wp_date( 'd/m H:i', $n ) ) );
		}
		echo '</p><p><button type="button" class="button button-primary opro-pr-save" data-op="cu_save">' . esc_html__( 'Guardar la regla', 'optimizador-pro' ) . '</button></p></div></div>';
	}

	/**
	 * Plugins y temas, uno por uno.
	 *
	 * @param array $c   Ajustes.
	 * @param array $av  Versiones nuevas.
	 * @param bool  $run ¿Se puede actualizar desde acá?
	 */
	private static function render_items( $c, $av, $run ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$own  = plugin_basename( OPRO_FILE );
		$rows = array();
		$pl   = OPRO_Updates::raw( 'update_plugins' );
		$th   = OPRO_Updates::raw( 'update_themes' );
		foreach ( get_plugins() as $f => $d ) {
			$u      = is_object( $pl ) && isset( $pl->response[ $f ]->new_version ) ? (string) $pl->response[ $f ]->new_version : '';
			$rows[] = array( 'plugin:' . $f, wp_strip_all_tags( $d['Name'] ), $d['Version'], $u, is_plugin_active( $f ), 'plugin' );
		}
		foreach ( wp_get_themes() as $s => $t ) {
			$u      = is_object( $th ) && isset( $th->response[ $s ]['new_version'] ) ? (string) $th->response[ $s ]['new_version'] : '';
			$rows[] = array( 'theme:' . $s, wp_strip_all_tags( $t->get( 'Name' ) ), (string) $t->get( 'Version' ), $u, get_stylesheet() === $s || get_template() === $s, 'theme' );
		}
		$pend = array_filter( $av, function ( $x ) { return ! $x['bad'] && 'freeze' !== $x['rule']; } );
		$g    = array(
			'wp'  => __( 'WordPress decide', 'optimizador-pro' ),
			'on'  => __( 'automática', 'optimizador-pro' ),
			'off' => __( 'a mano', 'optimizador-pro' ),
		);
		echo '<div class="opro-card" id="opro-up-items"><h2>' . esc_html__( 'Uno por uno', 'optimizador-pro' );
		if ( $run && count( $pend ) > 1 ) {
			/* translators: %d: n */
			echo '<button type="button" class="button button-primary opro-loop" data-start="su_start" data-op="su_step" data-id="">' . esc_html( sprintf( __( 'Actualizar los %d pendientes con red', 'optimizador-pro' ), count( $pend ) ) ) . '</button>';
		}
		echo '</h2><p class="opro-muted">' . esc_html__( '"Congelado" deja esa versión fija y saca el aviso de WordPress. Sirve para algo hecho a medida o que se rompe con la versión nueva, pero también deja de recibir arreglos de seguridad: revisalo cada tanto.', 'optimizador-pro' ) . '</p>';
		echo '<div data-form="items"><table class="opro-suggest opro-up-table"><thead><tr><th>' . esc_html__( 'Nombre', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Versión', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Regla', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$a    = isset( $av[ $r[0] ] ) ? $av[ $r[0] ] : null;
			$rule = isset( $c['items'][ $r[0] ] ) ? $c['items'][ $r[0] ] : '';
			$opts = array(
				/* translators: %s: rule */
				''       => sprintf( __( 'Según la general (%s)', 'optimizador-pro' ), $g[ 'theme' === $r[5] ? $c['themes'] : $c['plugins'] ] ),
				'on'     => __( 'Siempre automática', 'optimizador-pro' ),
				'off'    => __( 'Solo a mano', 'optimizador-pro' ),
				'freeze' => __( 'Congelado', 'optimizador-pro' ),
			);
			echo '<tr><td><strong>' . esc_html( $r[1] ) . '</strong> <span class="opro-muted">' . esc_html( 'theme' === $r[5] ? __( 'tema', 'optimizador-pro' ) : __( 'plugin', 'optimizador-pro' ) ) . ( $r[4] ? '' : ', ' . esc_html__( 'inactivo', 'optimizador-pro' ) ) . '</span>';
			if ( $a && $a['vuln'] ) {
				echo ' <span class="opro-badge badge-fail">' . esc_html( 'freeze' === $rule ? __( 'congelado con una falla de seguridad conocida', 'optimizador-pro' ) : __( 'corrige una falla de seguridad', 'optimizador-pro' ) ) . '</span>';
			}
			if ( $a && $a['bad'] ) {
				echo ' <span class="opro-badge badge-warn">' . esc_html__( 'esa versión rompió el sitio', 'optimizador-pro' ) . '</span>';
			}
			echo '</td><td>' . esc_html( $r[2] ) . ( $r[3] ? ' → <strong>' . esc_html( $r[3] ) . '</strong>' : '' ) . '</td><td>';
			self::select( 'it[' . $r[0] . ']', $opts, $rule, $r[1] );
			echo '</td><td class="opro-actions">';
			if ( $r[3] && 'freeze' !== $rule ) {
				if ( 'plugin:' . $own === $r[0] ) {
					echo '<a class="button button-small" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Actualizar en Plugins', 'optimizador-pro' ) . '</a>';
				} elseif ( ! $a ) {
					echo '<span class="opro-muted">' . esc_html__( 'Sin paquete: suele faltar la licencia', 'optimizador-pro' ) . '</span>';
				} elseif ( $run ) {
					echo '<button type="button" class="button button-small opro-loop" data-start="su_start" data-op="su_step" data-id="' . esc_attr( $r[0] ) . '">' . esc_html( $a['bad'] ? __( 'Probar de nuevo', 'optimizador-pro' ) : __( 'Actualizar', 'optimizador-pro' ) ) . '</button>';
				}
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p><button type="button" class="button button-primary opro-pr-save" data-op="cu_items">' . esc_html__( 'Guardar la lista', 'optimizador-pro' ) . '</button></p></div></div>';
	}

	/**
	 * Historial.
	 */
	private static function render_log() {
		$l = OPRO_Safeup::entries();
		if ( ! $l ) {
			return;
		}
		$st = array(
			'ok'     => array( 'badge-ok', __( 'Actualizado', 'optimizador-pro' ) ),
			'warn'   => array( 'badge-warn', __( 'Actualizado sin poder revisar', 'optimizador-pro' ) ),
			'rolled' => array( 'badge-warn', __( 'Volvió atrás solo', 'optimizador-pro' ) ),
			'back'   => array( 'badge-info', __( 'Vuelto atrás a mano', 'optimizador-pro' ) ),
			'error'  => array( 'badge-fail', __( 'Falló', 'optimizador-pro' ) ),
		);
		echo '<div class="opro-card" id="opro-up-log"><h2>' . esc_html__( 'Últimas actualizaciones', 'optimizador-pro' ) . '</h2><table class="opro-suggest"><tbody>';
		foreach ( array_slice( $l, 0, 20 ) as $e ) {
			echo '<tr><td class="opro-muted" style="white-space:nowrap">' . esc_html( wp_date( 'd/m/Y H:i', $e['time'] ) ) . '</td><td><strong>' . esc_html( $e['name'] ) . '</strong> ' . esc_html( $e['from'] === $e['to'] ? $e['from'] : $e['from'] . ' → ' . $e['to'] ) . ' <span class="opro-badge ' . esc_attr( $st[ $e['status'] ][0] ) . '">' . esc_html( $st[ $e['status'] ][1] ) . '</span>' . ( $e['p'] ? '<br><span class="opro-muted">' . esc_html( implode( ' ', $e['p'] ) ) . '</span>' : '' ) . '</td><td class="opro-actions">';
			if ( in_array( $e['status'], array( 'ok', 'warn' ), true ) && OPRO_Safeup::kept( $e ) ) {
				echo '<button type="button" class="button button-small opro-as-op" data-op="su_back" data-id="' . esc_attr( $e['id'] ) . '" data-confirm="' . esc_attr__( 'Se reponen los archivos de la versión anterior. La base de datos no se toca. ¿Continuar?', 'optimizador-pro' ) . '">' . esc_html__( 'Volver a la anterior', 'optimizador-pro' ) . '</button>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Acciones (las llama ajax_assist, que ya revisó el nonce).
	 *
	 * @param string $op Acción.
	 * @param string $id Dato.
	 * @return array|WP_Error|null null si no es de esta pestaña.
	 */
	public static function op( $op, $id ) {
		if ( 0 !== strpos( $op, 'cu_' ) ) {
			return null;
		}
		if ( ! OPRO_Updates::can() ) {
			return new WP_Error( 'opro', __( 'Tu usuario no puede manejar las actualizaciones.', 'optimizador-pro' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- El nonce lo verifica ajax_assist.
		$p  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Se valida campo por campo en save().
		$ok = array( 'changed' => array( __( 'Guardado.', 'optimizador-pro' ) ) );
		switch ( $op ) {
			case 'cu_check':
				$r = OPRO_Updates::check_now();
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'Listo: la lista está al día.', 'optimizador-pro' ) ) );
			case 'cu_save':
				$in = array_intersect_key( $p, array_flip( array( 'plugins', 'themes', 'core', 'lang', 'hour', 'wait' ) ) );
				if ( isset( $p['hour'] ) ) {
					$in['days'] = array();
					for ( $i = 1; $i <= 7; $i++ ) {
						if ( ! empty( $p[ 'day' . $i ] ) ) {
							$in['days'][] = $i;
						}
					}
				}
				if ( in_array( 'on', array( $p['plugins'] ?? '', $p['themes'] ?? '' ), true ) && is_wp_error( OPRO_Safeup::can_run() ) ) {
					return OPRO_Safeup::can_run();
				}
				OPRO_Updates::save( $in );
				return $ok;
			case 'cu_items':
				$it = isset( $p['it'] ) && is_array( $p['it'] ) ? $p['it'] : array();
				if ( in_array( 'on', $it, true ) && is_wp_error( OPRO_Safeup::can_run() ) ) {
					return OPRO_Safeup::can_run();
				}
				OPRO_Updates::save( array( 'items' => $it ) );
				return $ok;
			case 'cu_force':
				OPRO_Updates::save( array( 'force' => ! empty( $p['force'] ) ) );
				return array( 'changed' => array( empty( $p['force'] ) ? __( 'Guardado: los bloqueos vuelven a valer.', 'optimizador-pro' ) : __( 'Guardado. Tocá "Buscar versiones nuevas" para ver qué había escondido.', 'optimizador-pro' ) ) );
			case 'cu_unlock':
				$u   = wp_get_current_user();
				$gate = OPRO_Login::block_locked( $u, $u->user_login );
				if ( is_wp_error( $gate ) ) {
					return $gate;
				}
				if ( ! isset( $p['pwd'] ) || ! is_string( $p['pwd'] ) || ! wp_check_password( $p['pwd'], $u->user_pass, $u->ID ) ) {
					OPRO_Login::record_fail( $u->user_login );
					return new WP_Error( 'opro', __( 'La contraseña no es correcta.', 'optimizador-pro' ) );
				}
				$r = OPRO_Updates::set_constant( $id, false );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				OPRO_Activity::log( 'unlock', $id, $u->user_login );
				return array( 'changed' => array( __( 'Destrabado. El sitio sigue respondiendo bien.', 'optimizador-pro' ) ) );
			case 'cu_lock':
				$r = OPRO_Updates::set_constant( $id, true );
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'Bloqueado de nuevo.', 'optimizador-pro' ) ) );
		}
		// phpcs:enable
		return null;
	}
}
