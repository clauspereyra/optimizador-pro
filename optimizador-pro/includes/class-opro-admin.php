<?php
/**
 * Panel de administración.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Admin {

	const SLUG = 'optimizador-pro';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_opro_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_opro_core_reinstall', array( __CLASS__, 'core_reinstall' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'note_core_update' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'verify_after_reinstall' ) );
		add_action( 'admin_init', array( __CLASS__, 'mode_switch' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
		add_action( 'admin_post_opro_logs_csv', array( 'OPRO_Logs', 'csv' ) );
		add_action( 'admin_notices', array( __CLASS__, 'reinstall_notice' ) );
		add_action( 'admin_notices', array( 'OPRO_Antispam', 'broken_notice' ) );
		add_action( 'admin_notices', array( 'OPRO_Speed', 'fail_notice' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'reinstall_notice' ) );
		add_action( 'wp_ajax_opro_run_audit', array( __CLASS__, 'ajax_audit' ) );
		add_action( 'wp_ajax_opro_apply_fix', array( __CLASS__, 'ajax_fix' ) );
		add_action( 'wp_ajax_opro_pagespeed', array( __CLASS__, 'ajax_pagespeed' ) );
		add_action( 'wp_ajax_opro_plan_toggle', array( __CLASS__, 'ajax_plan_toggle' ) );
		add_action( 'wp_ajax_opro_pages_list', array( __CLASS__, 'ajax_pages_list' ) );
		add_action( 'wp_ajax_opro_page_analyze', array( __CLASS__, 'ajax_page_analyze' ) );
		add_action( 'wp_ajax_opro_apply_preset', array( __CLASS__, 'ajax_apply_preset' ) );
		add_action( 'wp_ajax_opro_undo', array( __CLASS__, 'ajax_undo' ) );
		add_action( 'wp_ajax_opro_apply_meta', array( __CLASS__, 'ajax_apply_meta' ) );
		add_action( 'wp_ajax_opro_apply_meta_bulk', array( __CLASS__, 'ajax_apply_meta_bulk' ) );
		add_action( 'wp_ajax_opro_snippet', array( __CLASS__, 'ajax_snippet' ) );
		add_action( 'wp_ajax_opro_onboard', array( __CLASS__, 'ajax_onboard' ) );
		add_action( 'wp_ajax_opro_snip', array( __CLASS__, 'ajax_snip' ) );
		add_action( 'wp_ajax_opro_weight', array( __CLASS__, 'ajax_weight' ) );
		add_action( 'wp_ajax_opro_widgets', array( __CLASS__, 'ajax_widgets' ) );
		add_action( 'wp_ajax_opro_webp', array( __CLASS__, 'ajax_webp' ) );
		add_action( 'wp_ajax_opro_assist', array( __CLASS__, 'ajax_assist' ) );
		foreach ( array( 'opro_red', 'opro_red_del', 'opro_404_ign', 'opro_sug_ign' ) as $opro_a ) {
			add_action( 'wp_ajax_' . $opro_a, array( __CLASS__, 'ajax_redirects' ) );
		}
		add_action( 'wp_ajax_opro_diag', array( __CLASS__, 'ajax_diag' ) );
		add_action( 'wp_ajax_opro_pc', array( __CLASS__, 'ajax_pagecache' ) );
		add_action( 'wp_ajax_opro_login_unlock', array( __CLASS__, 'ajax_login_unlock' ) );
		add_action( 'admin_post_opro_login_preview', array( 'OPRO_Access', 'preview' ) );
		add_action( 'admin_post_opro_login_save', array( __CLASS__, 'login_save' ) );
		add_action( 'admin_post_opro_pc_save', array( __CLASS__, 'pagecache_save' ) );
		add_action( 'admin_post_opro_snippet_save', array( __CLASS__, 'snippet_save' ) );
		add_action( 'admin_init', array( __CLASS__, 'activation_redirect' ) );
		foreach ( array( 'sec_core', 'sec_plugins_list', 'sec_plugin', 'sec_plugins_done', 'sec_scan_start', 'sec_scan_batch', 'sec_db', 'sec_quarantine', 'sec_restore', 'sec_purge', 'sec_ignore', 'hard_set', 'mon_baseline', 'mon_check', 'sec_cron_del', 'sec_core_repair', 'sec_dellog' ) as $opro_a ) {
			add_action( 'wp_ajax_opro_' . $opro_a, array( __CLASS__, 'ajax_security' ) );
		}
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta' ), 10, 2 );
		add_action( 'save_post', array( __CLASS__, 'save_seo_box' ), 10, 1 );
	}

	/**
	 * Menú.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Optimizador Pro', 'optimizador-pro' ),
			__( 'Optimizador', 'optimizador-pro' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-performance',
			81
		);
	}

	/**
	 * CSS y JS del panel.
	 *
	 * @param string $hook Pantalla.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'opro-admin', OPRO_URL . 'assets/admin.css', array(), OPRO_VERSION );
		wp_enqueue_style( 'opro-diseno', OPRO_URL . 'assets/diseno.css', array( 'opro-admin' ), OPRO_VERSION );
		wp_enqueue_script( 'opro-admin', OPRO_URL . 'assets/admin.js', array(), OPRO_VERSION, true );
		wp_enqueue_script( 'opro-tour', OPRO_URL . 'assets/tour.js', array(), OPRO_VERSION, true );
		$tab   = self::current_tab();
		if ( 'ingreso' === $tab ) {
			wp_enqueue_media();
		}
		$cm    = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'codigo' === $tab && isset( $_GET['edit'] ) && function_exists( 'wp_enqueue_code_editor' ) ) {
			$cm = wp_enqueue_code_editor( array( 'type' => 'text/html' ) );
		}
		$tours = OPRO_Onboarding::tours();
		$seen  = OPRO_Onboarding::tours_seen();
		wp_localize_script(
			'opro-tour',
			'OPRO_TOUR',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'opro_admin' ),
				'tab'   => $tab,
				'steps' => isset( $tours[ $tab ] ) ? $tours[ $tab ] : array(),
				'auto'  => isset( $tours[ $tab ] ) && empty( $seen[ $tab ] ) && empty( $seen['all'] ),
				'i18n'  => array(
					'next'    => __( 'Siguiente', 'optimizador-pro' ),
					'prev'    => __( 'Anterior', 'optimizador-pro' ),
					'done'    => __( 'Terminar', 'optimizador-pro' ),
					'close'   => __( 'Cerrar recorrido', 'optimizador-pro' ),
					/* translators: 1: current step, 2: total */
					'count'   => __( 'Paso %1$d de %2$d', 'optimizador-pro' ),
					'never'   => __( 'No mostrar más recorridos automáticos', 'optimizador-pro' ),
					'nothing' => __( 'Esta pestaña no tiene recorrido todavía.', 'optimizador-pro' ),
				),
			)
		);
		wp_localize_script(
			'opro-admin',
			'OPRO',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'opro_admin' ),
				'cm'    => $cm,
				'postcheck' => (bool) get_transient( 'opro_postcheck_' . get_current_user_id() ),
				'i18n'  => array(
					'weightStart'  => __( 'Preparando la lista de páginas…', 'optimizador-pro' ),
					/* translators: %d: done */
					'aiBusy'       => __( 'Claude está mirando las imágenes y escribiendo los textos… (%d listas)', 'optimizador-pro' ),
					/* translators: 1: done, 2: left */
					'aiDone'       => __( 'Textos alternativos escritos: %1$d. Quedan: %2$d. Ejemplos:', 'optimizador-pro' ),
					'tkCopy'       => __( 'Copiar mensaje', 'optimizador-pro' ),
					'tkCopied'     => __( 'Mensaje copiado: pegalo en el chat de soporte de tu hosting.', 'optimizador-pro' ),
					'plBusy'       => __( 'Aplicando y revisando la home antes y después (puede tardar hasta un minuto)…', 'optimizador-pro' ),
					'plScan'       => __( 'Revisando el sitio completo (puede tardar hasta un minuto)…', 'optimizador-pro' ),
					'aeoAi'        => __( 'Claude está leyendo la página y escribiendo las preguntas…', 'optimizador-pro' ),
					'aeoAiDone'    => __( 'Listo: revisá y corregí las preguntas (son un borrador), y después tocá "Guardar y publicar".', 'optimizador-pro' ),
					'aeoSum'       => __( 'Claude está escribiendo el párrafo…', 'optimizador-pro' ),
					/* translators: %s: cost */
					'aeoCost'      => __( 'Esto usa tu crédito de la API de Anthropic: %s aproximadamente. ¿Seguir?', 'optimizador-pro' ),
					'aeoFree'      => __( 'Armando la propuesta con tus datos…', 'optimizador-pro' ),
					'aeoCopied'    => __( 'Pedido copiado: pegalo en un chat nuevo de Claude.', 'optimizador-pro' ),
					'aeoBadPaste'  => __( 'No encontré las preguntas en lo que pegaste. Copiá la respuesta completa de Claude (la lista entre corchetes).', 'optimizador-pro' ),
					'aeoReplace'   => __( '¿Reemplazar las preguntas que hay ahora por la nueva propuesta?', 'optimizador-pro' ),
					/* translators: 1: actual, 2: total */
					'plAll'        => __( 'Aplicando %1$d de %2$d…', 'optimizador-pro' ),
					'plUndone'     => __( 'Se deshizo solo', 'optimizador-pro' ),
					'pcRunning'    => __( 'Revisando que la home siga bien después del cambio…', 'optimizador-pro' ),
					'pcOk'         => __( 'Revisión automática: la home sigue bien (medición, recursos y estilos sin cambios).', 'optimizador-pro' ),
					'pcBad'        => __( 'Revisión automática después del cambio:', 'optimizador-pro' ),
					'pcUndo'       => __( 'Ver el historial para deshacer', 'optimizador-pro' ),
					'pcUndoUrl'    => admin_url( 'admin.php?page=' . self::SLUG . '&tab=aplicar' ),
					'asPsi'        => __( 'Midiendo celular y computadora en PageSpeed (hasta 1 minuto)…', 'optimizador-pro' ),
					'as3p'         => __( 'Descargando los scripts externos de la home para medirlos…', 'optimizador-pro' ),
					/* translators: 1: done, 2: total */
					'vulnStep'     => __( 'Revisando vulnerabilidades: %1$d de %2$d componentes…', 'optimizador-pro' ),
					'prBusy'       => __( 'Trabajando…', 'optimizador-pro' ),
					'bkLeave'      => __( 'La copia sigue sola en segundo plano (más lento). ¿Salir igual?', 'optimizador-pro' ),
					'bkDone'       => __( 'Copia terminada.', 'optimizador-pro' ),
					/* translators: 1: current, 2: total, 3: page */
					'weightPage'   => __( 'Analizando peso: %1$d de %2$d — %3$s', 'optimizador-pro' ),
					'weightFinish' => __( 'Calculando el ranking…', 'optimizador-pro' ),
					/* translators: %d: count */
					'fnConfirm'    => __( 'Se crea el plugin "Funciones del sitio" con %d snippets, se activa y se apagan esos snippets en WPCode. Si un código da error, se vuelve atrás solo. ¿Continuar?', 'optimizador-pro' ),
					'fnDone'       => __( 'Listo, ya funcionan desde "Funciones del sitio":', 'optimizador-pro' ),
					'fnRolled'     => __( 'Se volvió atrás: los snippets siguen como estaban en WPCode y el sitio no se vio afectado.', 'optimizador-pro' ),
					/* translators: 1: done, 2: total */
					'webpBatch'    => __( 'Convirtiendo imágenes: %1$d de %2$d…', 'optimizador-pro' ),
					'webpEnable'   => __( 'Probando la entrega de WebP en tu servidor…', 'optimizador-pro' ),
					'webpPurge'    => __( 'Borrando las copias WebP…', 'optimizador-pro' ),
					'webpConfirm'  => __( 'Se dejan de usar las WebP y se borran las copias. Tus imágenes originales no se tocan. ¿Continuar?', 'optimizador-pro' ),
					/* translators: %s: fields */
					'asFilled'       => __( 'Datos copiados a "Datos de la empresa": %s. El código quedó desactivado.', 'optimizador-pro' ),
					'asNothingFilled' => __( 'Los datos de la empresa ya estaban completos; el código quedó desactivado.', 'optimizador-pro' ),
					'asBroken'       => __( 'Un logo o imagen del código daba error y no se copió.', 'optimizador-pro' ),
					/* translators: 1: done, 2: skipped */
					'asAlt'          => __( 'Textos alternativos completados: %1$d. Salteadas (nombre sin sentido): %2$d.', 'optimizador-pro' ),
					'asNothingNew'   => __( 'No hay nada nuevo para avisar.', 'optimizador-pro' ),
					'asWatch'        => __( 'Corriendo la revisión completa (hasta 1 minuto)…', 'optimizador-pro' ),
					'asSearching'    => __( 'Buscando…', 'optimizador-pro' ),
					'asNoResults'    => __( 'No aparece en la pestaña Código, Elementor, WPCode, las opciones del tema, los widgets ni los archivos del tema. Puede venir de un plugin: probá desactivándolos de a uno.', 'optimizador-pro' ),
					'asWhere'        => __( 'Dónde', 'optimizador-pro' ),
					'asItem'         => __( 'Qué', 'optimizador-pro' ),
					'asOpen'         => __( 'Abrir', 'optimizador-pro' ),
					'redDone'      => __( 'Redirección guardada. Probala abriendo la dirección vieja en una ventana de incógnito.', 'optimizador-pro' ),
					'redNeedTo'    => __( 'Escribí a qué dirección redirigir.', 'optimizador-pro' ),
					/* translators: 1: imported, 2: skipped */
					'redImported'  => __( 'Importadas: %1$d. Salteadas: %2$d (expresiones regulares o tipos no compatibles).', 'optimizador-pro' ),
					'widgetsStart' => __( 'Leyendo los widgets registrados…', 'optimizador-pro' ),
					/* translators: 1: batch, 2: total */
					'widgetsBatch' => __( 'Revisando páginas y plantillas: lote %1$d de %2$d…', 'optimizador-pro' ),
					'confirmRepair' => __( '¿Reparar los archivos del núcleo? Se guarda una copia de cada archivo reemplazado para poder deshacer.', 'optimizador-pro' ),
					/* translators: 1: done, 2: total */
					'repairing'    => __( 'Reparando el núcleo: %1$d de %2$d archivos…', 'optimizador-pro' ),
					/* translators: 1: static ms, 2: home ms */
					'diagOut'      => __( 'Archivo estático: %1$s ms · Página de inicio: %2$s ms', 'optimizador-pro' ),
					'pcDone'       => __( 'Listo.', 'optimizador-pro' ),
					'confirmCron'  => __( '¿Eliminar esta tarea programada? Se puede deshacer desde el historial de Arreglos automáticos.', 'optimizador-pro' ),
					'revLoaded'    => __( 'Versión cargada en el editor: guardá para aplicarla.', 'optimizador-pro' ),
					'confirmDel'   => __( '¿Eliminar este código? Se puede recuperar con "Deshacer" en el historial de Arreglos automáticos.', 'optimizador-pro' ),
					'confirmSwap'  => __( '¿Activar los códigos importados y desactivar los originales en WPCode? Se hace en un solo paso y se puede deshacer.', 'optimizador-pro' ),
					'running'   => __( 'Analizando el sitio… (puede tardar hasta un minuto)', 'optimizador-pro' ),
					'psi'       => __( 'Consultando PageSpeed Insights… (30–60 segundos)', 'optimizador-pro' ),
					'applying'  => __( 'Aplicando…', 'optimizador-pro' ),
					'applied'   => __( 'Activado ✓', 'optimizador-pro' ),
					'fix'       => __( 'Arreglar', 'optimizador-pro' ),
					'expired'   => __( 'La sesión expiró: recargá la página.', 'optimizador-pro' ),
					'copyfail'  => __( 'No se pudo copiar automáticamente.', 'optimizador-pro' ),
					/* translators: 1: actual, 2: total, 3: página */
					'pages'     => __( 'Analizando páginas: %1$d de %2$d — %3$s', 'optimizador-pro' ),
					'copiedOne' => __( 'Copiado', 'optimizador-pro' ),
					/* translators: %d: cantidad */
					'pagesFailed' => __( '%d páginas no se pudieron analizar:', 'optimizador-pro' ),
					'pagesSee'  => __( 'Ver resultados', 'optimizador-pro' ),
					'confirmPreset' => __( '¿Aplicar estos cambios? Se guarda una copia de la configuración actual y podés deshacerlo desde "Arreglos automáticos".', 'optimizador-pro' ),
					'confirmBulk'   => __( '¿Aplicar las meta descriptions sugeridas a todas las páginas que no tienen? Podés deshacerlo después.', 'optimizador-pro' ),
					'applyDone'     => __( 'Aplicado. Purgamos la caché; volvé a analizar para ver el resultado.', 'optimizador-pro' ),
					'undone'        => __( 'Cambio deshecho.', 'optimizador-pro' ),
					'apply'         => __( 'Aplicar', 'optimizador-pro' ),
					'secCore'       => __( 'Verificando el núcleo de WordPress…', 'optimizador-pro' ),
					/* translators: 1: actual, 2: total, 3: plugin */
					'secPlugins'    => __( 'Verificando plugins: %1$d de %2$d — %3$s', 'optimizador-pro' ),
					'secScanStart'  => __( 'Armando la lista de archivos…', 'optimizador-pro' ),
					/* translators: 1: actual, 2: total, 3: hallazgos */
					'secScan'       => __( 'Escaneando: %1$d de %2$d archivos (%3$d hallazgos)', 'optimizador-pro' ),
					'secDb'         => __( 'Revisando base de datos, usuarios y tareas programadas…', 'optimizador-pro' ),
					'secMon'        => __( 'Recorriendo los archivos del sitio…', 'optimizador-pro' ),
					'confirmQuar'   => __( '¿Mover este archivo a la cuarentena? Deja de ejecutarse pero se puede restaurar desde el historial o la lista de cuarentena.', 'optimizador-pro' ),
					'confirmPurge'  => __( '¿Eliminar definitivamente este archivo? No se puede deshacer.', 'optimizador-pro' ),
					'confirmDellog' => __( '¿Borrar este registro de errores? Es solo texto: no afecta al sitio.', 'optimizador-pro' ),
					'confirmUnlock' => '',
					'bulkSelectAll' => __( 'Seleccionar todo', 'optimizador-pro' ),
					'bulkAction'    => __( 'Acción en lote…', 'optimizador-pro' ),
					'bulkApply'     => __( 'Aplicar', 'optimizador-pro' ),
					/* translators: %d: count */
					'bulkSelected'  => __( '%d seleccionados', 'optimizador-pro' ),
					'bulkIrreversible' => __( 'No se puede deshacer.', 'optimizador-pro' ),
					'bulkNone'      => __( 'Seleccioná al menos un elemento.', 'optimizador-pro' ),
					/* translators: 1: action, 2: count */
					'bulkConfirm'   => __( '"%1$s" en %2$d elementos. ¿Continuar?', 'optimizador-pro' ),
					/* translators: 1: done, 2: total */
					'bulkProgress'  => __( 'Procesando %1$d de %2$d…', 'optimizador-pro' ),
					/* translators: 1: ok, 2: errors */
					'bulkDone'      => __( 'Listo: %1$d aplicados, %2$d con error.', 'optimizador-pro' ),
					'confirmHard'   => __( '¿Aplicar esta medida? Se verifica que el sitio siga funcionando y, si da error, se revierte sola.', 'optimizador-pro' ),
					'appliedMeta'   => __( 'Aplicado ✓', 'optimizador-pro' ),
					'confirmSnippet' => __( '¿Cambiar el estado de este snippet? Si inserta algo más que seguimiento, revisalo antes en "Ver código". Podés deshacerlo después.', 'optimizador-pro' ),
					/* translators: %d: cantidad */
					'skipped'       => __( 'Algunos valores no se restauraron porque se modificaron después del cambio: %d.', 'optimizador-pro' ),
					'saved'     => __( 'Guardado', 'optimizador-pro' ),
					'error'     => __( 'Error', 'optimizador-pro' ),
					'copied'    => __( 'Informe copiado al portapapeles', 'optimizador-pro' ),
					'rerun'     => __( 'Listo. Volvé a analizar para ver el resultado.', 'optimizador-pro' ),
					'confirmQuick' => __( '¿Aplicar estos arreglos de riesgo bajo? Cada uno queda en el historial para deshacerlo por separado.', 'optimizador-pro' ),
					'confirmSkip'  => __( '¿Saltear este paso? Podés retomarlo cuando quieras.', 'optimizador-pro' ),
				),
			)
		);
	}

	/**
	 * Verifica permisos y nonce de AJAX.
	 */
	private static function ajax_guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sin permisos.', 'optimizador-pro' ) ), 403 );
		}
		check_ajax_referer( 'opro_admin', 'nonce' );
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( ! in_array( $action, array( 'opro_plan_toggle', 'opro_onboard' ), true ) ) {
			$op = isset( $_POST['op'] ) ? '_' . sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
			OPRO_Diag::begin( preg_replace( '/^opro_/', '', $action ) . $op );
		}
	}

	/**
	 * AJAX: ejecutar auditoría.
	 */
	public static function ajax_audit() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		$audit  = new OPRO_Audit();
		$report = $audit->run();
		wp_send_json_success( array( 'scores' => $report['scores'] ) );
	}

	/**
	 * AJAX: activar un arreglo.
	 */
	public static function ajax_fix() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		$key = isset( $_POST['fix'] ) ? sanitize_key( wp_unslash( $_POST['fix'] ) ) : '';
		$r   = self::enable_fix( $key );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		self::purge_cache();
		wp_send_json_success( array( 'message' => $r ) );
	}

	/**
	 * Activa un interruptor desde un hallazgo y lo registra en el historial.
	 *
	 * @param string $key Interruptor.
	 * @return string|WP_Error Mensaje para el usuario.
	 */
	public static function enable_fix( $key ) {
		if ( ! array_key_exists( $key, OPRO_Settings::toggles() ) ) {
			return new WP_Error( 'opro', __( 'Arreglo desconocido.', 'optimizador-pro' ) );
		}

		$all     = OPRO_Settings::all();
		$prev    = $all;
		$message = '';
		if ( 'lcp_preload' === $key && '' === $all['lcp_home_url'] ) {
			$report = OPRO_Audit::last_report();
			$guess = ( $report && ! empty( $report['lcp_guess'] ) ) ? esc_url_raw( $report['lcp_guess'] ) : '';
			$gh    = $guess ? wp_parse_url( $guess, PHP_URL_HOST ) : '';
			$hh    = wp_parse_url( home_url(), PHP_URL_HOST );
			if ( $gh && $hh && preg_replace( '/^www\./', '', strtolower( $gh ) ) === preg_replace( '/^www\./', '', strtolower( $hh ) ) ) {
				$all['lcp_home_url'] = $guess;
				/* translators: %s: url */
				$message = sprintf( __( 'Se precargará: %s. Verificá que sea la imagen del hero; podés cambiarla en "SEO y GEO".', 'optimizador-pro' ), $guess );
			} else {
				$message = __( 'Activado. Indicá la URL de la imagen principal de la home en "SEO y GEO".', 'optimizador-pro' );
			}
		}
		if ( 'schema' === $key && '' === $all['schema']['name'] ) {
			$all['schema']['name'] = get_bloginfo( 'name' );
			$message               = __( 'Activado con el nombre del sitio. Completá dirección, logo y redes en "SEO y GEO".', 'optimizador-pro' );
		}
		if ( 'robots_txt' === $key && '' === trim( $all['robots_custom'] ) ) {
			$all['robots_custom'] = OPRO_Settings::default_robots();
		}
		if ( 'gtm' === $key && '' === $all['gtm_id'] ) {
			return new WP_Error( 'opro', __( 'Primero cargá el ID de GTM en "SEO y GEO".', 'optimizador-pro' ) );
		}
		$all['opt'][ $key ] = true;
		if ( isset( $all['test_opt'] ) && is_array( $all['test_opt'] ) ) {
			$all['test_opt'][ $key ] = true; // Que el modo prueba no lo pise al aplicar.
		}
		OPRO_Settings::save( $all );
		$toggles = OPRO_Settings::toggles();
		if ( empty( $prev['opt'][ $key ] ) ) {
			$data = array(
				'opt'    => array( $key => false ),
				'fields' => array(),
			);
			foreach ( array( 'lcp_home_url', 'robots_custom' ) as $f ) {
				if ( $prev[ $f ] !== $all[ $f ] ) {
					$data['fields'][ $f ] = array( $prev[ $f ], $all[ $f ] );
				}
			}
			/* translators: %s: optimization */
			OPRO_Changes::record( sprintf( __( 'Optimización activada: %s', 'optimizador-pro' ), $toggles[ $key ]['label'] ), 'opro_settings', $data, array( $toggles[ $key ]['label'] ) );
		}
		return $message;
	}

	/**
	 * AJAX: primeros pasos y recorridos.
	 */
	public static function ajax_onboard() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		switch ( $op ) {
			case 'done':
			case 'undone':
			case 'skip':
			case 'unskip':
				$r = OPRO_Onboarding::mark( $step, $op );
				if ( is_wp_error( $r ) ) {
					wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
				}
				wp_send_json_success();
				break;
			case 'dismiss':
			case 'undismiss':
				OPRO_Onboarding::dismiss( 'dismiss' === $op );
				wp_send_json_success();
				break;
			case 'quickfix':
				$done = array();
				$fail = array();
				foreach ( OPRO_Onboarding::quick_fixes() as $key => $label ) {
					$r = self::enable_fix( $key );
					if ( is_wp_error( $r ) ) {
						$fail[] = $label . ': ' . $r->get_error_message();
					} else {
						$done[] = $label;
					}
				}
				if ( $done ) {
					self::purge_cache();
				}
				if ( ! $done && $fail ) {
					wp_send_json_error( array( 'message' => implode( ' · ', $fail ) ), 400 );
				}
				wp_send_json_success(
					array(
						'changed' => $done,
						'failed'  => $fail,
					)
				);
				break;
			case 'tour_seen':
				OPRO_Onboarding::set_tour_seen( $step ? $step : ( isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '' ) );
				wp_send_json_success();
				break;
			default:
				wp_send_json_error( array( 'message' => __( 'Acción desconocida.', 'optimizador-pro' ) ), 400 );
		}
	}

	/**
	 * Después de activar el plugin, abrir Primeros pasos (una sola vez, sin activación masiva).
	 */
	public static function activation_redirect() {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_ajax() || wp_doing_cron() ) {
			return; // v2.12: por consola, la redirección cancelaba en silencio la primera orden después de activar.
		}
		if ( ! get_transient( 'opro_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'opro_activation_redirect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_safe_redirect( OPRO_Onboarding::tab_url( 'inicio' ) );
		exit;
	}

	/**
	 * AJAX: PageSpeed.
	 */
	public static function ajax_pagespeed() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 100 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$strategy = ( isset( $_POST['strategy'] ) && 'desktop' === $_POST['strategy'] ) ? 'desktop' : 'mobile';
		$page     = OPRO_Why::page( isset( $_POST['url'] ) ? sanitize_text_field( wp_unslash( $_POST['url'] ) ) : '' );
		$result   = OPRO_PageSpeed::run( $strategy, $page );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 500 );
		}
		wp_send_json_success( array( 'score' => $result['scores']['performance'] ) );
	}

	/**
	 * AJAX: aplicar una configuración recomendada.
	 */
	public static function ajax_apply_preset() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		$preset = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		switch ( $preset ) {
			case 'lscache':
				$r = OPRO_Autofix::apply_lscache();
				break;
			case 'elementor':
				$r = OPRO_Autofix::apply_elementor();
				break;
			case 'astra':
				$r = OPRO_Autofix::apply_astra();
				break;
			case 'wpfc':
				$r = OPRO_Cache::wpfc_apply();
				break;
			case 'elfonts':
				$r = OPRO_Autofix::fix_elementor_fonts();
				break;
			case 'oldurls':
				$r = OPRO_Autofix::replace_old_urls();
				break;
			case 'lcp':
				$report = OPRO_Audit::last_report();
				$guess  = ( $report && ! empty( $report['lcp_guess'] ) ) ? esc_url_raw( $report['lcp_guess'] ) : '';
				if ( ! $guess ) {
					$r = new WP_Error( 'opro', __( 'No se detectó la imagen principal: cargala a mano en SEO y GEO.', 'optimizador-pro' ) );
					break;
				}
				$all  = OPRO_Settings::all();
				$prev = $all['lcp_home_url'];
				$all['lcp_home_url'] = $guess;
				OPRO_Settings::save( $all );
				OPRO_Changes::record(
					__( 'Imagen principal (LCP) corregida', 'optimizador-pro' ),
					'opro_settings',
					array(
						'opt'    => array(),
						'fields' => array( 'lcp_home_url' => array( $prev, $guess ) ),
					),
					array( basename( (string) wp_parse_url( $guess, PHP_URL_PATH ) ) )
				);
				OPRO_Autofix::after_change();
				$r = array( 'changed' => array( basename( (string) wp_parse_url( $guess, PHP_URL_PATH ) ) ) );
				break;
			default:
				$r = new WP_Error( 'opro', __( 'Arreglo desconocido.', 'optimizador-pro' ) );
		}
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success( $r );
	}

	/**
	 * AJAX: deshacer un cambio.
	 */
	public static function ajax_undo() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		$id = isset( $_POST['change'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_POST['change'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$r  = OPRO_Changes::undo( $id );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'skipped' => OPRO_Changes::$skipped ) );
	}

	/**
	 * AJAX: aplicar un title o una meta description.
	 */
	public static function ajax_apply_meta() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$field   = ( isset( $_POST['field'] ) && 'desc' === $_POST['field'] ) ? 'desc' : 'title';
		$value   = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
		$label   = ( 'title' === $field ) ? __( 'Title aplicado', 'optimizador-pro' ) : __( 'Meta description aplicada', 'optimizador-pro' );
		$label  .= ': ' . ( $post_id ? OPRO_Autofix::plain_title( $post_id ) : __( 'Inicio', 'optimizador-pro' ) );
		$r       = OPRO_Autofix::apply_meta(
			array(
				array(
					'post_id' => $post_id,
					'field'   => $field,
					'value'   => $value,
				),
			),
			$label
		);
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success( $r );
	}

	/**
	 * AJAX: aplicar las descriptions sugeridas a las páginas que no tienen.
	 */
	public static function ajax_apply_meta_bulk() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		$items = array();
		foreach ( OPRO_Pages::saved()['pages'] as $p ) {
			if ( 200 === (int) $p['code'] && '' === (string) $p['meta_desc'] && empty( $p['applied']['desc'] ) && '' !== $p['suggest']['desc'] ) {
				$items[] = array(
					'post_id' => (int) $p['id'],
					'field'   => 'desc',
					'value'   => $p['suggest']['desc'],
				);
			}
		}
		$r = OPRO_Autofix::apply_meta( $items, __( 'Meta descriptions sugeridas aplicadas en lote', 'optimizador-pro' ), true );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success( $r );
	}

	/**
	 * AJAX: activar o desactivar un snippet.
	 */
	public static function ajax_snippet() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			wp_send_json_error( array( 'message' => __( 'Hace falta el permiso unfiltered_html (el mismo que pide WPCode) para cambiar snippets.', 'optimizador-pro' ) ), 403 );
		}
		$id     = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$active = ! empty( $_POST['active'] ) && '0' !== $_POST['active'];
		$r      = OPRO_Autofix::set_snippet( $id, $active );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success( $r );
	}

	/**
	 * ¿Se puede reinstalar el núcleo desde el plugin?
	 *
	 * @return true|string true o el motivo por el que no.
	 */
	public static function can_reinstall_core() {
		if ( ! current_user_can( 'update_core' ) ) {
			return __( 'Tu usuario no tiene permiso para actualizar WordPress.', 'optimizador-pro' );
		}
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			return __( 'DISALLOW_FILE_MODS está activo en wp-config.php: WordPress no permite reinstalarse desde el panel.', 'optimizador-pro' );
		}
		return true;
	}

	/**
	 * Prepara la reinstalación oficial de WordPress y envía al proceso nativo (update-core.php).
	 */
	public static function core_reinstall() {
		if ( ! self::can_security() || true !== self::can_reinstall_core() ) {
			wp_die( esc_html__( 'Sin permisos para reinstalar WordPress.', 'optimizador-pro' ), 403 );
		}
		check_admin_referer( 'opro_core_reinstall' );
		require_once ABSPATH . 'wp-admin/includes/update.php';

		$version = get_bloginfo( 'version' );
		$locale  = get_locale();
		$offer   = find_core_update( $version, $locale );
		if ( ! $offer ) {
			wp_version_check( array(), true ); // Refrescar las ofertas de WordPress.org.
			$offer = find_core_update( $version, $locale );
		}
		if ( ! $offer && 'en_US' !== $locale ) {
			$offer = find_core_update( $version, 'en_US' );
			if ( $offer ) {
				$locale = 'en_US';
			}
		}
		if ( ! $offer ) {
			wp_die(
				'<p>' . esc_html__( 'WordPress.org no ofrece reinstalar esta versión: probablemente hay una versión más nueva disponible. Actualizar también reemplaza todo el núcleo, con el mismo efecto.', 'optimizador-pro' ) . '</p><p><a class="button button-primary" href="' . esc_url( is_multisite() ? network_admin_url( 'update-core.php' ) : admin_url( 'update-core.php' ) ) . '">' . esc_html__( 'Ir a Actualizaciones', 'optimizador-pro' ) . '</a></p>',
				esc_html__( 'Reinstalar WordPress', 'optimizador-pro' ),
				array( 'response' => 200 )
			);
		}
		update_option( 'opro_core_reinstall_started', time(), false );

		// Formulario idéntico al de Escritorio → Actualizaciones → "Reinstalar la versión", enviado automáticamente.
		$action = is_multisite() ? network_admin_url( 'update-core.php?action=do-core-reinstall' ) : admin_url( 'update-core.php?action=do-core-reinstall' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo( 'charset' ); ?>"><title><?php esc_html_e( 'Reinstalando WordPress…', 'optimizador-pro' ); ?></title></head>
<body style="font-family:-apple-system,Segoe UI,Roboto,sans-serif;padding:40px;max-width:640px;margin:auto;">
	<h1><?php esc_html_e( 'Reinstalando WordPress…', 'optimizador-pro' ); ?></h1>
	<p><?php esc_html_e( 'Se usa el proceso oficial de WordPress. Puede pedirte datos de FTP si el hosting lo requiere. Al terminar, el plugin vuelve a verificar la integridad automáticamente.', 'optimizador-pro' ); ?></p>
	<form id="opro-reinstall" method="post" action="<?php echo esc_url( $action ); ?>">
		<?php wp_nonce_field( 'upgrade-core' ); ?>
		<input type="hidden" name="version" value="<?php echo esc_attr( $offer->current ); ?>" />
		<input type="hidden" name="locale" value="<?php echo esc_attr( $locale ); ?>" />
		<button type="submit" name="upgrade" value="1"><?php esc_html_e( 'Continuar', 'optimizador-pro' ); ?></button>
	</form>
	<script>document.getElementById('opro-reinstall').submit();</script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Registra que se actualizó o reinstaló el núcleo.
	 *
	 * @param object $upgrader Upgrader.
	 * @param array  $extra    Datos.
	 */
	public static function note_core_update( $upgrader = null, $extra = array() ) {
		if ( is_array( $extra ) && isset( $extra['type'] ) && 'core' === $extra['type'] ) {
			update_option( 'opro_core_updated', time(), false );
		}
	}

	/**
	 * Después de reinstalar o actualizar el núcleo: verificar la integridad una vez, automáticamente.
	 */
	public static function verify_after_reinstall() {
		$updated = (int) get_option( 'opro_core_updated', 0 );
		if ( ! $updated || wp_doing_ajax() || ! self::can_security() ) {
			return;
		}
		// Solo dentro del panel del plugin (nunca en cualquier pantalla del admin) y una sola vez:
		// la marca se borra ANTES de verificar, así un hosting lento que corta la petición no la repite en cada carga.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'] ) || self::SLUG !== $_GET['page'] ) {
			return;
		}
		delete_option( 'opro_core_updated' );
		OPRO_Diag::begin( 'verificacion_post_reinstalar' );
		$st = OPRO_Security::state();
		if ( ! empty( $st['core_time'] ) && (int) $st['core_time'] >= $updated ) {
			return;
		}
		$r = OPRO_Security::check_core();
		if ( is_wp_error( $r ) ) {
			return;
		}
		$code = 0;
		foreach ( $r['root_files'] as $f ) {
			$code += OPRO_Security::is_code_file( $f ) ? 1 : 0;
		}
		set_transient(
			'opro_reinstall_result_' . get_current_user_id(),
			array(
				'modified' => count( $r['modified'] ),
				'unknown'  => count( $r['unknown'] ) + $code,
				'dirs'     => count(
					array_filter(
						$r['root_dirs'],
						function ( $d ) {
							return empty( $d['is_wp'] );
						}
					)
				),
			),
			HOUR_IN_SECONDS
		);
	}

	/**
	 * Aviso con el resultado de la verificación posterior.
	 */
	public static function reinstall_notice() {
		$key = 'opro_reinstall_result_' . get_current_user_id();
		$r   = get_transient( $key );
		if ( ! is_array( $r ) ) {
			return;
		}
		delete_transient( $key );
		$url = add_query_arg( array( 'page' => self::SLUG, 'tab' => 'seguridad' ), admin_url( 'admin.php' ) ) . '#opro-integrity';
		if ( 0 === $r['modified'] && 0 === $r['unknown'] && 0 === $r['dirs'] ) {
			echo '<div class="notice notice-success is-dismissible"><p><strong>Optimizador Pro:</strong> ' . esc_html__( 'Núcleo de WordPress verificado: coincide con el original y no hay archivos extraños.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		/* translators: 1: modified, 2: unknown, 3: dirs */
		$msg = sprintf( __( 'Verificación después de actualizar/reinstalar WordPress: %1$d archivos del núcleo todavía modificados, %2$d archivos que no son de WordPress y %3$d carpetas desconocidas en la raíz. Reinstalar no borra archivos extra: revisalos y mandalos a cuarentena.', 'optimizador-pro' ), $r['modified'], $r['unknown'], $r['dirs'] );
		echo '<div class="notice notice-warning is-dismissible"><p><strong>Optimizador Pro:</strong> ' . esc_html( $msg ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Ver detalle', 'optimizador-pro' ) . '</a></p></div>';
	}

	/**
	 * AJAX: acciones del módulo de seguridad.
	 */
	/**
	 * ¿El usuario puede usar las herramientas de archivos de seguridad?
	 *
	 * @return bool
	 */
	public static function can_security() {
		return current_user_can( is_multisite() ? 'manage_network_options' : 'install_plugins' );
	}

	/**
	 * ¿Puede cambiar archivos del sitio (wp-config.php, advanced-cache.php, .htaccess)? (v2.9.1)
	 *
	 * @return bool
	 */
	public static function can_files() {
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			return false;
		}
		return current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' );
	}

	public static function ajax_security() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		if ( ! self::can_security() ) {
			wp_send_json_error( array( 'message' => __( 'Hace falta poder instalar plugins (o ser administrador de la red) para usar las herramientas de seguridad.', 'optimizador-pro' ) ), 403 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 90 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$action = isset( $_POST['action'] ) ? substr( sanitize_key( wp_unslash( $_POST['action'] ) ), 5 ) : '';
		$arg    = isset( $_POST['arg'] ) ? sanitize_text_field( wp_unslash( $_POST['arg'] ) ) : '';
		if ( in_array( $action, array( 'sec_quarantine', 'sec_restore', 'sec_purge', 'hard_set', 'sec_dellog' ), true ) && defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			wp_send_json_error( array( 'message' => __( 'DISALLOW_FILE_MODS está activo en wp-config.php: el plugin no modifica archivos.', 'optimizador-pro' ) ), 403 );
		}
		switch ( $action ) {
			case 'sec_core':
				$r = OPRO_Security::check_core();
				break;
			case 'sec_plugins_list':
				$r = array( 'plugins' => array_merge( OPRO_Security::plugin_list(), OPRO_Integrity::themes() ) ); // v2.13: también los temas.
				OPRO_Security::put( 'integrity-plugins', array() );
				break;
			case 'sec_plugin':
				$r = OPRO_Integrity::check( $arg );
				break;
			case 'sec_plugins_done':
				OPRO_Security::finish_plugins();
				$r = true;
				break;
			case 'sec_scan_start':
				$r = OPRO_Security::scan_start( '1' === $arg );
				break;
			case 'sec_scan_batch':
				$r = OPRO_Security::scan_batch( absint( $arg ) );
				break;
			case 'sec_db':
				$r = OPRO_Security::check_database();
				$r = is_array( $r ) ? array( 'ok' => true ) : $r;
				break;
			case 'sec_quarantine':
				$r = OPRO_Security::quarantine( wp_unslash( $_POST['arg'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validado con realpath dentro de las raíces permitidas.
				break;
			case 'sec_restore':
				$r = OPRO_Security::restore( $arg );
				break;
			case 'sec_purge':
				$r = OPRO_Security::purge( $arg );
				break;
			case 'sec_ignore':
				$r = OPRO_Security::ignore( wp_unslash( $_POST['arg'] ?? '' ) ) ? true : new WP_Error( 'opro', __( 'Hallazgo no encontrado.', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Solo se compara con la lista de hallazgos.
				break;
			case 'hard_set':
				$on = isset( $_POST['on'] ) && '1' === $_POST['on'];
				$r  = OPRO_Hardening::set( sanitize_key( $arg ), $on );
				break;
			case 'mon_baseline':
				$r = OPRO_Monitor::baseline();
				break;
			case 'mon_check':
				$r = OPRO_Monitor::check( false );
				break;
			case 'sec_cron_del':
				$r = OPRO_Security::delete_cron( isset( $_POST['hook'] ) ? sanitize_text_field( wp_unslash( $_POST['hook'] ) ) : '', $arg );
				break;
			case 'sec_dellog':
				$r = OPRO_Security::delete_log( wp_unslash( $_POST['arg'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validado con realpath y nombre de log.
				break;
			case 'sec_core_repair':
				$r = OPRO_Security::repair_core( absint( $arg ) );
				break;
			default:
				$r = new WP_Error( 'opro', __( 'Acción desconocida.', 'optimizador-pro' ) );
		}
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		if ( in_array( $action, array( 'sec_core' ), true ) ) {
			$r = array( 'ok' => true );
		}
		wp_send_json_success( $r );
	}

	/**
	 * AJAX: marcar/desmarcar una tarea del plan.
	 */
	public static function ajax_plan_toggle() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		$task = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$done = ! empty( $_POST['done'] ) && '0' !== $_POST['done'];
		OPRO_Plan::set_done( $task, $done );
		$phases = OPRO_Plan::build();
		$prog   = $phases ? OPRO_Plan::progress( $phases ) : null;
		if ( $prog ) {
			/* translators: 1: done, 2: total, 3: percent */
			$prog['label'] = sprintf( __( '%1$d de %2$d tareas completadas (%3$d%%)', 'optimizador-pro' ), $prog['done'], $prog['total'], $prog['percent'] );
		}
		wp_send_json_success( array( 'progress' => $prog ) );
	}

	/**
	 * AJAX: lista de páginas a analizar (y reinicia el informe).
	 */
	public static function ajax_pages_list() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		OPRO_Pages::reset();
		wp_send_json_success( array( 'targets' => OPRO_Pages::targets() ) );
	}

	/**
	 * AJAX: analizar una página.
	 */
	public static function ajax_page_analyze() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$id     = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$result = OPRO_Pages::analyze( $id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'issues' => count( $result['issues'] ) ) );
	}

	/**
	 * Purga la caché de página si hay un plugin compatible.
	 */
	private static function purge_cache() {
		OPRO_Cache::purge_all();
	}

	/**
	 * Guardado de formularios.
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sin permisos.', 'optimizador-pro' ), 403 );
		}
		check_admin_referer( 'opro_save' );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		if ( 'seguridad' === $tab ) {
			if ( ! self::can_security() ) {
				wp_die( esc_html__( 'Sin permisos.', 'optimizador-pro' ), 403 );
			}
			$email = isset( $_POST['mon_email'] ) ? sanitize_email( wp_unslash( $_POST['mon_email'] ) ) : '';
			$hours = isset( $_POST['mon_interval'] ) ? absint( $_POST['mon_interval'] ) : 6;
			OPRO_Monitor::save_config(
				array(
					'enabled'  => ! empty( $_POST['mon_enabled'] ),
					'email'    => is_email( $email ) ? $email : get_option( 'admin_email' ),
					'interval' => in_array( $hours, array( 3, 6, 12, 24 ), true ) ? $hours : 6,
					'siblings' => ! empty( $_POST['mon_siblings'] ),
				)
			);
			$cfg  = OPRO_Monitor::config();
			$base = OPRO_Security::get( 'monitor-baseline', null );
			if ( $cfg['enabled'] && ! is_array( $base ) ) {
				OPRO_Monitor::baseline();
			}
			wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'seguridad', 'updated' => 1 ), admin_url( 'admin.php' ) ) . '#opro-monitor' );
			exit;
		}
		if ( ! in_array( $tab, array( 'optimizaciones', 'seo', 'ajustes' ), true ) ) {
			wp_die( esc_html__( 'Pestaña inválida.', 'optimizador-pro' ), 400 );
		}
		if ( 'ajustes' === $tab && ! empty( $_POST['opro_reset'] ) ) {
			delete_option( OPRO_Settings::OPTION );
			delete_option( OPRO_Audit::REPORT_OPTION );
			delete_option( OPRO_Audit::HISTORY_OPTION );
			delete_option( OPRO_PageSpeed::OPTION );
			delete_option( OPRO_Pages::OPTION );
			delete_option( OPRO_Plan::DONE_OPTION );
			delete_option( OPRO_Plan::SEEN_OPTION );
			OPRO_Settings::activate();
		} else {
			$before = OPRO_Settings::all();
			$data   = OPRO_Settings::sanitize_tab( $tab, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Saneado en sanitize_tab.
			if ( 'optimizaciones' === $tab && OPRO_Settings::test_mode() ) {
				// Modo prueba: los interruptores van a la prueba; lo publicado no cambia.
				$data['test_opt'] = $data['opt'];
				$data['opt']      = $before['opt'];
			} elseif ( 'optimizaciones' === $tab || 'seo' === $tab ) {
				set_transient( 'opro_postcheck_' . get_current_user_id(), 1, 10 * MINUTE_IN_SECONDS );
			}
			OPRO_Settings::save( $data );
		}
		self::purge_cache();
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'tab' => $tab, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Caja "Imagen principal (LCP)" en el editor.
	 */
	public static function meta_box() {
		if ( OPRO_SEO_Meta::active() ) {
			foreach ( get_post_types( array( 'public' => true ) ) as $pt ) {
				if ( 'attachment' !== $pt ) {
					add_meta_box( 'opro_seo', __( 'SEO (Optimizador Pro)', 'optimizador-pro' ), array( __CLASS__, 'render_seo_box' ), $pt, 'normal', 'high' );
				}
			}
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		foreach ( get_post_types( array( 'public' => true ) ) as $pt ) {
			if ( 'attachment' === $pt ) {
				continue;
			}
			add_meta_box( 'opro_lcp', __( 'Optimizador: imagen principal (LCP)', 'optimizador-pro' ), array( __CLASS__, 'render_meta_box' ), $pt, 'side', 'low' );
		}
	}

	/**
	 * Caja de SEO propio en el editor.
	 *
	 * @param WP_Post $post Entrada.
	 */
	public static function render_seo_box( $post ) {
		wp_nonce_field( 'opro_seo_box', 'opro_seo_nonce' );
		$t  = get_post_meta( $post->ID, '_opro_title', true );
		$d  = get_post_meta( $post->ID, '_opro_desc', true );
		$ni = get_post_meta( $post->ID, '_opro_noindex', true );
		$c  = get_post_meta( $post->ID, '_opro_canonical', true );
		$auto = OPRO_SEO_Meta::excerpt_text( '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content );
		?>
		<p><label for="opro_seo_title"><strong><?php esc_html_e( 'Title', 'optimizador-pro' ); ?></strong> <span class="description"><?php esc_html_e( '(ideal 50–60 caracteres; vacío = el título de la página y el nombre del sitio)', 'optimizador-pro' ); ?></span></label>
		<input type="text" id="opro_seo_title" name="opro_seo_title" class="widefat" maxlength="120" value="<?php echo esc_attr( $t ); ?>" /></p>
		<p><label for="opro_seo_desc"><strong><?php esc_html_e( 'Meta description', 'optimizador-pro' ); ?></strong> <span class="description"><?php esc_html_e( '(ideal 140–155 caracteres)', 'optimizador-pro' ); ?></span></label>
		<textarea id="opro_seo_desc" name="opro_seo_desc" class="widefat" rows="3" maxlength="320" placeholder="<?php echo esc_attr( $auto ); ?>"><?php echo esc_textarea( $d ); ?></textarea>
		<span class="description"><?php esc_html_e( 'Si la dejás vacía se usa automáticamente el texto gris (extracto o comienzo del contenido).', 'optimizador-pro' ); ?></span></p>
		<p><label><input type="checkbox" name="opro_seo_noindex" value="1" <?php checked( (bool) $ni ); ?> /> <?php esc_html_e( 'No indexar esta página (noindex) y sacarla del sitemap', 'optimizador-pro' ); ?></label></p>
		<details><summary><?php esc_html_e( 'Avanzado: URL canónica', 'optimizador-pro' ); ?></summary>
		<p><input type="url" name="opro_seo_canonical" class="widefat" value="<?php echo esc_attr( $c ); ?>" placeholder="<?php echo esc_attr( get_permalink( $post ) ); ?>" /></p></details>
		<?php
	}

	/**
	 * Guarda la caja de SEO.
	 *
	 * @param int $post_id ID.
	 */
	public static function save_seo_box( $post_id ) {
		if ( ! isset( $_POST['opro_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opro_seo_nonce'] ) ), 'opro_seo_box' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$fields = array(
			'_opro_title'     => isset( $_POST['opro_seo_title'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['opro_seo_title'] ) ), 0, 120 ) : '',
			'_opro_desc'      => isset( $_POST['opro_seo_desc'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['opro_seo_desc'] ) ), 0, 320 ) : '',
			'_opro_noindex'   => empty( $_POST['opro_seo_noindex'] ) ? '' : '1',
			'_opro_canonical' => isset( $_POST['opro_seo_canonical'] ) ? esc_url_raw( trim( wp_unslash( $_POST['opro_seo_canonical'] ) ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		);
		foreach ( $fields as $k => $v ) {
			if ( '' === $v ) {
				delete_post_meta( $post_id, $k );
			} else {
				update_post_meta( $post_id, $k, $v );
			}
		}
	}

	/**
	 * Contenido de la caja.
	 *
	 * @param WP_Post $post Entrada.
	 */
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'opro_meta', 'opro_meta_nonce' );
		$val = get_post_meta( $post->ID, '_opro_lcp_url', true );
		echo '<p><label for="opro_lcp_url">' . esc_html__( 'URL de la imagen que se ve primero (hero). Se precarga con prioridad alta.', 'optimizador-pro' ) . '</label></p>';
		echo '<input type="url" id="opro_lcp_url" name="opro_lcp_url" class="widefat" value="' . esc_attr( $val ) . '" placeholder="https://…/hero.webp" />';
		if ( ! OPRO_Settings::on( 'lcp_preload' ) ) {
			echo '<p class="description">' . esc_html__( 'Activá "Precargar la imagen principal (LCP)" en Optimizador → Optimizaciones.', 'optimizador-pro' ) . '</p>';
		}
	}

	/**
	 * Guarda la caja.
	 *
	 * @param int     $post_id ID.
	 * @param WP_Post $post    Entrada.
	 */
	public static function save_meta( $post_id, $post ) {
		if ( ! isset( $_POST['opro_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opro_meta_nonce'] ) ), 'opro_meta' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$url = isset( $_POST['opro_lcp_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['opro_lcp_url'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( $url ) {
			update_post_meta( $post_id, '_opro_lcp_url', $url );
		} else {
			delete_post_meta( $post_id, '_opro_lcp_url' );
		}
	}

	/**
	 * Etiquetas.
	 *
	 * @return array
	 */
	private static function labels() {
		return array(
			'status' => array(
				'fail' => __( 'Problema', 'optimizador-pro' ),
				'warn' => __( 'Mejorable', 'optimizador-pro' ),
				'info' => __( 'Sugerencia', 'optimizador-pro' ),
				'ok'   => __( 'Correcto', 'optimizador-pro' ),
			),
			'sev'    => array(
				'critico' => __( 'Impacto crítico', 'optimizador-pro' ),
				'alto'    => __( 'Impacto alto', 'optimizador-pro' ),
				'medio'   => __( 'Impacto medio', 'optimizador-pro' ),
				'bajo'    => __( 'Impacto bajo', 'optimizador-pro' ),
			),
		);
	}

	/**
	 * Clase de color para un puntaje.
	 *
	 * @param int|null $score Puntaje.
	 * @return string
	 */
	private static function score_class( $score ) {
		if ( null === $score ) {
			return 'na';
		}
		if ( $score >= 90 ) {
			return 'good';
		}
		if ( $score >= 50 ) {
			return 'mid';
		}
		return 'bad';
	}

	/**
	 * Texto sugerido para la Política de privacidad (Ajustes → Privacidad → Guía de políticas).
	 */
	public static function privacy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$as = OPRO_Antispam::config();
		$p  = array();
		$p[] = __( 'Este sitio usa Optimizador Pro para protegerse de ataques y spam. Para eso guarda por un tiempo limitado la dirección IP y, en los formularios frenados, el correo y un extracto del mensaje, solo para seguridad.', 'optimizador-pro' );
		$p[] = __( 'Se usa una cookie técnica (opro_h) que se crea cuando interactuás con la página y sirve para distinguir personas de programas automáticos. No identifica a nadie, no se usa para publicidad y dura hasta 14 días.', 'optimizador-pro' );
		if ( ! empty( $as['sfs'] ) ) {
			$p[] = __( 'Al enviar un formulario, la IP y una huella cifrada (hash) del correo se consultan en StopForumSpam (stopforumspam.com), una base pública de spammers.', 'optimizador-pro' );
		}
		if ( ! empty( $as['geo_on'] ) ) {
			$p[] = __( 'Para saber desde qué país se envía un formulario, la IP se consulta en Cloudflare (si el sitio lo usa) o en servicios de geolocalización (api.country.is, ipapi.co).', 'optimizador-pro' );
		}
		if ( OPRO_AI::ready() ) {
			$p[] = __( 'Las imágenes del sitio a las que les falta descripción se envían a Anthropic (Claude) para escribir su texto alternativo. No se envían datos de visitantes.', 'optimizador-pro' );
		}
		if ( ! empty( $as['ts_on'] ) ) {
			$p[] = __( 'Los formularios usan Cloudflare Turnstile, un control antispam de Cloudflare que recibe datos técnicos del navegador.', 'optimizador-pro' );
		}
		wp_add_privacy_policy_content( 'Optimizador Pro', '<p>' . implode( '</p><p>', array_map( 'esc_html', $p ) ) . '</p>' );
	}

	/**
	 * ¿El usuario eligió ver todas las pestañas?
	 *
	 * @return bool
	 */
	public static function is_expert() {
		return '1' === (string) get_user_meta( get_current_user_id(), 'opro_expert', true );
	}

	/**
	 * Cambia entre modo simple y experto.
	 */
	public static function mode_switch() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Se verifica abajo.
		if ( ! isset( $_GET['opro_mode'], $_GET['page'] ) || self::SLUG !== $_GET['page'] ) {
			return;
		}
		check_admin_referer( 'opro_mode' );
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		update_user_meta( get_current_user_id(), 'opro_expert', 'expert' === sanitize_key( wp_unslash( $_GET['opro_mode'] ) ) ? '1' : '0' );
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'piloto';
		// phpcs:enable
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'tab' => $tab ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Pestañas visibles para el usuario actual.
	 *
	 * @return array
	 */
	private static function tabs() {
		$tabs = array(
			'piloto'         => __( 'Arreglar todo', 'optimizador-pro' ),
			'inicio'         => __( 'Primeros pasos', 'optimizador-pro' ),
			'panel'          => __( 'Auditoría', 'optimizador-pro' ),
			'plan'           => __( 'Plan de acción', 'optimizador-pro' ),
			'asistente'      => __( 'Asistente', 'optimizador-pro' ),
			'paginas'        => __( 'Páginas', 'optimizador-pro' ),
			'peso'           => __( 'Peso', 'optimizador-pro' ),
			'cache'          => __( 'Caché', 'optimizador-pro' ),
			'aplicar'        => __( 'Arreglos automáticos', 'optimizador-pro' ),
			'codigo'         => __( 'Código', 'optimizador-pro' ),
			'seguridad'      => __( 'Seguridad', 'optimizador-pro' ),
			'proteccion'     => __( 'Protección', 'optimizador-pro' ),
			'ingreso'        => __( 'Ingreso', 'optimizador-pro' ),
			'actualizaciones' => __( 'Actualizaciones', 'optimizador-pro' ),
			'registros'      => __( 'Registros', 'optimizador-pro' ),
			'pagespeed'      => __( 'PageSpeed', 'optimizador-pro' ),
			'optimizaciones' => __( 'Optimizaciones', 'optimizador-pro' ),
			'seo'            => __( 'SEO y GEO', 'optimizador-pro' ),
			'aeo'            => __( 'Respuestas (AEO)', 'optimizador-pro' ),
			'crecer'         => __( 'Oportunidades', 'optimizador-pro' ),
			'visibilidad'    => __( 'Salud y visibilidad', 'optimizador-pro' ),
			'imagenes'       => __( 'Imágenes', 'optimizador-pro' ),
			'medicion'       => __( 'Medición', 'optimizador-pro' ),
			'redirecciones'  => __( 'Redirecciones', 'optimizador-pro' ),
			'espacio'        => __( 'Espacio', 'optimizador-pro' ),
			'base'           => __( 'Base de datos', 'optimizador-pro' ),
			'ajustes'        => __( 'Ajustes', 'optimizador-pro' ),
		);
		if ( ! self::can_security() ) {
			unset( $tabs['seguridad'], $tabs['proteccion'], $tabs['registros'] );
		}
		// v2.16: con las actualizaciones bloqueadas por el hosting, can_security() es falso para todos y justo ahí hacen falta.
		if ( ! OPRO_Updates::can() ) {
			unset( $tabs['ingreso'], $tabs['actualizaciones'], $tabs['espacio'], $tabs['base'] );
		}
		return $tabs;
	}

	/**
	 * Secciones del menú (v2.14). Cada pestaña de siempre está en una, con la misma dirección.
	 *
	 * @return array clave => [ nombre, pestañas ]
	 */
	private static function sections() {
		return array(
			'inicio'    => array( __( 'Inicio', 'optimizador-pro' ), array( 'piloto', 'inicio', 'panel', 'plan', 'asistente' ) ),
			'velocidad' => array( __( 'Velocidad', 'optimizador-pro' ), array( 'optimizaciones', 'cache', 'imagenes', 'peso', 'pagespeed' ) ),
			'google'    => array( __( 'Google e IA', 'optimizador-pro' ), array( 'visibilidad', 'seo', 'paginas', 'aeo', 'crecer', 'redirecciones' ) ),
			'seguridad' => array( __( 'Seguridad', 'optimizador-pro' ), array( 'proteccion', 'ingreso', 'seguridad', 'registros' ) ),
			'actualiza' => array( __( 'Actualizaciones', 'optimizador-pro' ), array( 'actualizaciones' ) ),
			'medicion'  => array( __( 'Medición', 'optimizador-pro' ), array( 'medicion' ) ),
			'mas'       => array( __( 'Herramientas', 'optimizador-pro' ), array( 'espacio', 'base', 'aplicar', 'codigo', 'ajustes' ) ),
		);
	}

	/**
	 * Buscador: qué se puede hacer y dónde está (v2.14).
	 *
	 * @param array $tabs Pestañas permitidas.
	 * @return array [ texto, dirección ]
	 */
	private static function finder( $tabs ) {
		$x = array();
		foreach ( $tabs as $k => $l ) {
			$x[] = array( $l, $k, '' );
		}
		$x = array_merge(
			$x,
			array(
				array( __( 'Actualizar plugins y temas con red de seguridad', 'optimizador-pro' ), 'actualizaciones', 'opro-up-items' ),
				array( __( 'Actualizaciones automáticas: encender, apagar o congelar un plugin', 'optimizador-pro' ), 'actualizaciones', 'opro-up-rules' ),
				array( __( 'Actualizaciones bloqueadas o que no aparecen', 'optimizador-pro' ), 'actualizaciones', 'opro-up-blocks' ),
				array( __( 'Espacio lleno, inodos y archivos grandes', 'optimizador-pro' ), 'espacio', '' ),
				array( __( 'Limpiar la base de datos: revisiones, spam, transitorios y tablas', 'optimizador-pro' ), 'base', '' ),
				array( __( 'Actualizar WordPress', 'optimizador-pro' ), 'actualizaciones', 'opro-up-core' ),
				array( __( 'Diseño de la pantalla de ingreso (login)', 'optimizador-pro' ), 'ingreso', 'opro-ac-design' ),
				array( __( 'Ingresar con Google', 'optimizador-pro' ), 'ingreso', 'opro-ac-google' ),
				array( __( 'Copias de seguridad', 'optimizador-pro' ), 'proteccion', 'opro-pr-backup' ),
				array( __( 'Copias fuera del servidor (GitHub, S3) y restaurar', 'optimizador-pro' ), 'proteccion', 'opro-pr-remote' ),
				array( __( 'Firewall y límite de pedidos', 'optimizador-pro' ), 'proteccion', 'opro-pr-fw' ),
				array( __( 'Antispam de formularios y comentarios', 'optimizador-pro' ), 'proteccion', 'opro-pr-spam' ),
				array( __( 'Correos que envía el sitio', 'optimizador-pro' ), 'proteccion', 'opro-pr-mail' ),
				array( __( 'Encabezados de seguridad y HSTS', 'optimizador-pro' ), 'proteccion', 'opro-pr-headers' ),
				array( __( 'Vulnerabilidades de plugins', 'optimizador-pro' ), 'proteccion', 'opro-pr-vuln' ),
				array( __( 'Correo del dominio: SPF, DKIM y DMARC', 'optimizador-pro' ), 'proteccion', 'opro-pr-domain' ),
				array( __( 'Límite de intentos, dos pasos y dirección de ingreso', 'optimizador-pro' ), 'ingreso', 'opro-login' ),
				array( __( 'Escáner de virus y código malicioso', 'optimizador-pro' ), 'seguridad', 'opro-scanner' ),
				array( __( 'Comparar archivos con los originales', 'optimizador-pro' ), 'seguridad', 'opro-integrity' ),
				array( __( 'Quién ingresó: registro de actividad', 'optimizador-pro' ), 'ingreso', 'opro-activity' ),
				array( __( 'Complementos por página: no cargar un plugin donde no se usa', 'optimizador-pro' ), 'peso', 'opro-assets' ),
				array( __( 'Velocidad de visitantes reales', 'optimizador-pro' ), 'pagespeed', 'opro-rum-card' ),
				array( __( 'Imágenes WebP y AVIF', 'optimizador-pro' ), 'imagenes', '' ),
				array( __( 'Google Analytics, Meta y Tag Manager', 'optimizador-pro' ), 'medicion', '' ),
				array( __( 'Deshacer un cambio: historial', 'optimizador-pro' ), 'aplicar', '' ),
				array( __( 'Bots de IA: ChatGPT, Claude, Gemini', 'optimizador-pro' ), 'visibilidad', '' ),
			)
		);
		foreach ( OPRO_Settings::toggles() as $k => $t ) {
			$x[] = array( $t['label'], 'optimizaciones', 'opro-t-' . $k );
		}
		$out  = array();
		$base = admin_url( 'admin.php?page=' . self::SLUG . '&tab=' );
		foreach ( $x as $i ) {
			if ( isset( $tabs[ $i[1] ] ) ) {
				$out[] = array( wp_strip_all_tags( $i[0] ), $base . $i[1] . ( $i[2] ? '#' . $i[2] : '' ) );
			}
		}
		return $out;
	}

	/**
	 * Pasos de Primeros pasos (calculados una vez por carga).
	 *
	 * @return array
	 */
	private static function onboarding_steps() {
		static $steps = null;
		if ( null === $steps ) {
			$steps = OPRO_Onboarding::steps();
		}
		return $steps;
	}

	/**
	 * Pestaña actual. Sin pestaña: Primeros pasos mientras no esté terminado ni oculto.
	 *
	 * @return string
	 */
	private static function current_tab() {
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( '' === $tab ) {
			$st  = OPRO_Onboarding::state();
			$tab = 'piloto';
			if ( ! self::is_expert() ) {
				return 'piloto'; // Modo simple: siempre se empieza por "Arreglar todo".
			}
			if ( empty( $st['dismissed'] ) ) {
				$prog = OPRO_Onboarding::progress( self::onboarding_steps() );
				if ( $prog['percent'] < 100 ) {
					$tab = 'inicio';
				}
			}
		}
		return isset( $tabs[ $tab ] ) ? $tab : 'panel';
	}

	/**
	 * Página principal.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = self::tabs();
		$tab  = self::current_tab();
		echo '<div class="wrap opro-wrap">';
		$expert = self::is_expert();
		$mode   = function ( $to ) use ( $expert, $tab ) {
			return add_query_arg(
				array(
					'page'      => self::SLUG,
					'tab'       => $expert && 'simple' === $to ? 'piloto' : $tab,
					'opro_mode' => $to,
					'_wpnonce'  => wp_create_nonce( 'opro_mode' ),
				),
				admin_url( 'admin.php' )
			);
		};
		OPRO_UI::header( $expert, $mode( 'simple' ), $mode( 'expert' ), OPRO_Onboarding::tab_url( 'panel' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Cambios guardados. Si usás caché, ya se purgó. Volvé a analizar para ver el efecto.', 'optimizador-pro' ) . '</p></div>';
		}
		$ok_key = 'opro_success_' . get_current_user_id();
		$ok_msg = get_transient( $ok_key );
		if ( $ok_msg ) {
			delete_transient( $ok_key );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $ok_msg ) . '</p></div>';
		}
		$notice_key = 'opro_notice_' . get_current_user_id();
		$notice     = get_transient( $notice_key );
		if ( $notice ) {
			delete_transient( $notice_key );
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $notice ) . '</p></div>';
		}
		$simple = array( 'piloto', 'visibilidad', 'crecer', 'aeo', 'imagenes', 'proteccion', 'ingreso', 'registros', 'actualizaciones', 'medicion', 'espacio', 'base', 'ajustes' );
		$shown  = array();
		$here   = '';
		foreach ( self::sections() as $sk => $sec ) {
			foreach ( $sec[1] as $key ) {
				// Modo simple: solo lo esencial (la pestaña abierta por un enlace se muestra igual).
				if ( isset( $tabs[ $key ] ) && ( $expert || in_array( $key, $simple, true ) || $tab === $key ) ) {
					$shown[ $sk ][] = $key;
					$here           = $tab === $key ? $sk : $here;
				}
			}
		}
		$badge = OPRO_Pilot::count();
		$link  = function ( $key ) {
			return add_query_arg( array( 'page' => self::SLUG, 'tab' => $key ), admin_url( 'admin.php' ) );
		};
		echo '<nav class="opro-tabs" aria-label="' . esc_attr__( 'Secciones', 'optimizador-pro' ) . '">';
		foreach ( self::sections() as $sk => $sec ) {
			if ( ! empty( $shown[ $sk ] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- OPRO_UI::icon() devuelve SVG fijo.
				echo '<a href="' . esc_url( $link( $shown[ $sk ][0] ) ) . '"' . ( $here === $sk ? ' class="is-active" aria-current="true"' : '' ) . '>' . OPRO_UI::icon( OPRO_UI::section_icon( $sk ) ) . esc_html( $sec[0] ) . ( 'inicio' === $sk && $badge ? ' <span class="opro-count">' . (int) $badge . '</span>' : '' ) . '</a>';
			}
		}
		echo '</nav><div class="opro-subbar">';
		if ( $here && count( $shown[ $here ] ) > 1 ) {
			echo '<nav class="opro-subtabs" aria-label="' . esc_attr( self::sections()[ $here ][0] ) . '">';
			foreach ( $shown[ $here ] as $key ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- OPRO_UI::icon() devuelve SVG fijo.
				echo '<a href="' . esc_url( $link( $key ) ) . '"' . ( $tab === $key ? ' class="is-active" aria-current="page"' : '' ) . '>' . OPRO_UI::icon( $key ) . esc_html( $tabs[ $key ] ) . ( 'piloto' === $key && $badge ? ' <span class="opro-count">' . (int) $badge . '</span>' : '' ) . '</a>';
			}
			echo '</nav>';
		}
		echo '<div class="opro-finder"><label class="screen-reader-text" for="opro-find">' . esc_html__( 'Buscar una función', 'optimizador-pro' ) . '</label><input type="search" id="opro-find" placeholder="' . esc_attr__( 'Buscar una función…', 'optimizador-pro' ) . '" autocomplete="off" data-items="' . esc_attr( wp_json_encode( self::finder( $tabs ) ) ) . '" /><ul id="opro-find-list" hidden></ul></div></div>';
		echo '<div id="opro-toast" class="opro-toast" role="status" aria-live="polite"></div>';

		switch ( $tab ) {
			case 'inicio':
				self::render_onboarding();
				break;
			case 'codigo':
				self::render_code();
				break;
			case 'peso':
				self::render_weight();
				break;
			case 'cache':
				self::render_pagecache();
				break;
			case 'pagespeed':
				self::render_pagespeed();
				break;
			case 'plan':
				self::render_plan();
				break;
			case 'paginas':
				self::render_pages();
				break;
			case 'aplicar':
				self::render_autofix();
				break;
			case 'seguridad':
				self::render_inert( function () {
					self::render_security();
				} );
				break;
			case 'ingreso':
				OPRO_Admin_Access::render();
				break;
			case 'espacio':
				OPRO_Admin_Space::render();
				break;
			case 'base':
				OPRO_Admin_DB::render();
				break;
			case 'actualizaciones':
				OPRO_Admin_Updates::render();
				break;
			case 'medicion':
				OPRO_Admin_Measure::render();
				break;
			case 'piloto':
				OPRO_Admin_Pilot::render();
				break;
			case 'registros':
				OPRO_Logs::render();
				break;
			case 'proteccion':
				if ( self::can_security() ) {
					OPRO_Admin_Protect::render();
				}
				break;
			case 'optimizaciones':
				self::render_optimizations();
				break;
			case 'seo':
				self::render_seo();
				break;
			case 'aeo':
				OPRO_Admin_AEO::render();
				break;
			case 'visibilidad':
				OPRO_Admin_Visibility::render();
				break;
			case 'imagenes':
				OPRO_Admin_Media::render();
				break;
			case 'crecer':
				OPRO_Admin_Growth::render();
				break;
			case 'redirecciones':
				self::render_redirects();
				break;
			case 'asistente':
				self::render_assist();
				break;
			case 'ajustes':
				self::render_settings();
				break;
			default:
				self::render_panel();
		}
		echo '</div>';
	}

	/**
	 * Manda una pantalla codificada y el navegador la arma (v2.16). La pestaña Seguridad muestra fragmentos del código
	 * sospechoso que encontró el escáner, y el filtro de algunos hostings toma esa página por un ataque y la reemplaza
	 * por un error 404 propio.
	 *
	 * @param callable $render Función que imprime la pantalla.
	 */
	private static function render_inert( $render ) {
		ob_start();
		$render();
		echo '<noscript><p>' . esc_html__( 'Esta pantalla necesita JavaScript.', 'optimizador-pro' ) . '</p></noscript><div id="opro-inert" data-html="' . esc_attr( base64_encode( (string) ob_get_clean() ) ) . '"></div>'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/* =====================================================================
	 * v0.6: Código (gestor de snippets)
	 * ================================================================== */

	/**
	 * Guarda un snippet desde el formulario.
	 */
	public static function snippet_save() {
		if ( ! OPRO_Snippets::can_edit() ) {
			wp_die( esc_html__( 'Sin permisos: hace falta ser administrador con permiso para HTML sin filtrar.', 'optimizador-pro' ), 403 );
		}
		check_admin_referer( 'opro_snippet_save' );
		$id   = isset( $_POST['snippet_id'] ) ? preg_replace( '/[^a-z0-9]/', '', (string) wp_unslash( $_POST['snippet_id'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$in   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Saneado en OPRO_Snippets::sanitize (el código queda tal cual: requiere unfiltered_html).
		$data = OPRO_Snippets::sanitize( isset( $in['snippet'] ) && is_array( $in['snippet'] ) ? $in['snippet'] : array() );
		$r    = OPRO_Snippets::save( $data, $id );
		$base = array(
			'page' => self::SLUG,
			'tab'  => 'codigo',
		);
		if ( is_wp_error( $r ) ) {
			set_transient( 'opro_notice_' . get_current_user_id(), $r->get_error_message(), 120 );
			wp_safe_redirect( add_query_arg( array_merge( $base, array( 'edit' => $id ? $id : 'new' ) ), admin_url( 'admin.php' ) ) );
			exit;
		}
		$dups = array();
		foreach ( OPRO_Snippets::duplicates() as $tid => $srcs ) {
			$dups[] = $tid . ' (' . implode( ' + ', $srcs ) . ')';
		}
		if ( $dups ) {
			set_transient( 'opro_notice_' . get_current_user_id(), __( 'Guardado, pero hay cosas que se publican dos veces:', 'optimizador-pro' ) . ' ' . implode( ' · ', $dups ), 120 );
		}
		self::purge_cache();
		wp_safe_redirect( add_query_arg( array_merge( $base, array( 'edit' => $r, 'updated' => 1 ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * AJAX: acciones sobre snippets propios.
	 */
	public static function ajax_snip() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		if ( ! OPRO_Snippets::can_edit() ) {
			wp_send_json_error( array( 'message' => __( 'Hace falta el permiso unfiltered_html para cambiar código.', 'optimizador-pro' ) ), 403 );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? preg_replace( '/[^a-z0-9]/', '', (string) wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		switch ( $op ) {
			case 'toggle':
				$r = OPRO_Snippets::set_active( $id, ! empty( $_POST['active'] ) && '0' !== $_POST['active'] );
				break;
			case 'delete':
				$r = OPRO_Snippets::delete( $id );
				break;
			case 'import':
				$r = OPRO_Snippets::import_wpcode();
				break;
			case 'swap':
				$r = OPRO_Snippets::swap_wpcode();
				break;
			case 'fn_build':
				$ids = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) ) : array();
				$r   = OPRO_Functions::build( $ids );
				break;
			case 'fn_activate':
				$r = OPRO_Functions::activate();
				break;
			case 'fn_rollback':
				$r = array( 'rolled' => OPRO_Functions::rollback() );
				break;
			default:
				$r = new WP_Error( 'opro', __( 'Acción desconocida.', 'optimizador-pro' ) );
		}
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		self::purge_cache();
		wp_send_json_success( is_array( $r ) ? $r : array() );
	}

	/**
	 * Resumen legible de dónde se carga un snippet.
	 *
	 * @param array $s Snippet.
	 * @return string
	 */
	private static function snippet_where( $s ) {
		$scopes = OPRO_Snippets::scopes();
		$parts  = array( $scopes[ $s['scope'] ] );
		if ( in_array( $s['scope'], array( 'include', 'exclude' ), true ) && $s['ids'] ) {
			$titles = array();
			foreach ( array_slice( $s['ids'], 0, 4 ) as $pid ) {
				$titles[] = OPRO_Autofix::plain_title( $pid );
			}
			$parts[0] .= ': ' . implode( ', ', $titles ) . ( count( $s['ids'] ) > 4 ? '…' : '' );
		}
		if ( 'mobile' === $s['device'] ) {
			$parts[] = __( 'solo móvil', 'optimizador-pro' );
		} elseif ( 'desktop' === $s['device'] ) {
			$parts[] = __( 'solo escritorio', 'optimizador-pro' );
		}
		if ( 'guests' === $s['users'] ) {
			$parts[] = __( 'solo visitantes', 'optimizador-pro' );
		} elseif ( 'logged' === $s['users'] ) {
			$parts[] = __( 'solo usuarios logueados', 'optimizador-pro' );
		}
		if ( $s['delay'] ) {
			$parts[] = __( 'con retraso', 'optimizador-pro' );
		}
		return implode( ' · ', $parts );
	}

	/**
	 * Pestaña Código.
	 */
	private static function render_code() {
		$edit = isset( $_GET['edit'] ) ? preg_replace( '/[^a-z0-9]/', '', sanitize_key( wp_unslash( $_GET['edit'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo elige qué snippet mostrar.
		if ( '' !== $edit ) {
			self::render_code_edit( $edit );
			return;
		}
		$all     = OPRO_Snippets::all();
		$can     = OPRO_Snippets::can_edit();
		$types   = OPRO_Snippets::types();
		$locs    = OPRO_Snippets::locations();
		$dups    = OPRO_Snippets::duplicates();
		$wpcode  = OPRO_Snippets::wpcode_list();
		$new_url = add_query_arg( array( 'page' => self::SLUG, 'tab' => 'codigo', 'edit' => 'new' ), admin_url( 'admin.php' ) );
		?>
		<div class="opro-hero">
			<div>
				<h2><?php esc_html_e( 'Código', 'optimizador-pro' ); ?></h2>
				<p><?php esc_html_e( 'HTML, CSS y JavaScript en el header, el inicio del body, el footer o dentro del contenido, con condiciones de páginas, dispositivo y usuarios, carga con retraso y aviso de duplicados. Reemplaza a WPCode sin instalar nada.', 'optimizador-pro' ); ?></p>
				<p class="opro-muted"><?php esc_html_e( 'Por seguridad no ejecuta PHP. Cada cambio queda en el historial de "Arreglos automáticos" para deshacerlo.', 'optimizador-pro' ); ?></p>
			</div>
			<div class="opro-hero-actions">
				<?php if ( $can ) : ?>
					<a class="button button-primary button-hero" id="opro-snip-new" href="<?php echo esc_url( $new_url ); ?>"><?php esc_html_e( 'Agregar código', 'optimizador-pro' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
		if ( ! $can ) {
			echo '<p class="opro-warning">' . esc_html__( 'Tu usuario puede ver los códigos pero no editarlos (requiere el permiso unfiltered_html, que en multisite solo tienen los superadministradores).', 'optimizador-pro' ) . '</p>';
		}
		if ( $dups ) {
			echo '<div class="opro-callout opro-warning-box"><p><strong>' . esc_html__( 'Hay cosas que se publican dos veces:', 'optimizador-pro' ) . '</strong></p><ul class="opro-list">';
			foreach ( $dups as $tid => $srcs ) {
				echo '<li><code>' . esc_html( $tid ) . '</code> — ' . esc_html( implode( ' + ', $srcs ) ) . '<br><span class="opro-muted">' . esc_html( OPRO_Snippets::duplicate_hint( $tid ) ) . '</span></li>';
			}
			echo '</ul></div>';
		}
		echo '<div class="opro-card" id="opro-snip-list">';
		if ( ! $all ) {
			echo '<p class="opro-muted">' . esc_html__( 'Todavía no hay códigos. Agregá uno o importalos desde WPCode (abajo).', 'optimizador-pro' ) . '</p>';
		} else {
			echo '<table class="opro-suggest opro-snip-table"><thead><tr><th>' . esc_html__( 'Activo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Código', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Ubicación', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Dónde se carga', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Peso', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $all as $s ) {
				$edit_url = add_query_arg( array( 'page' => self::SLUG, 'tab' => 'codigo', 'edit' => $s['id'] ), admin_url( 'admin.php' ) );
				$ids      = OPRO_Snippets::tracking_ids( $s['code'] );
				echo '<tr><td><label class="opro-switch"><input type="checkbox" class="opro-snip-toggle" data-id="' . esc_attr( $s['id'] ) . '" ' . checked( $s['active'], true, false ) . disabled( ! $can, true, false ) . ' aria-label="' . esc_attr__( 'Activo', 'optimizador-pro' ) . '" /><span class="opro-slider" aria-hidden="true"></span></label></td>';
				echo '<td><a href="' . esc_url( $edit_url ) . '"><strong>' . esc_html( $s['title'] ) . '</strong></a> <span class="opro-badge badge-info">' . esc_html( $types[ $s['type'] ] ) . '</span>';
				if ( $ids ) {
					echo '<br><span class="opro-muted">' . esc_html( implode( ' · ', $ids ) ) . '</span>';
					if ( $s['active'] && array_intersect( $ids, array_keys( $dups ) ) ) {
						echo ' <span class="opro-badge badge-fail">' . esc_html__( 'Duplicado: desactivalo', 'optimizador-pro' ) . '</span>';
					}
				}
				if ( 0 === strpos( $s['source'], 'wpcode:' ) ) {
					echo '<br><span class="opro-muted">' . esc_html__( 'Importado de WPCode', 'optimizador-pro' ) . '</span>';
				}
				if ( $s['note'] ) {
					echo '<br><span class="opro-warning-text">' . esc_html( $s['note'] ) . '</span>';
				}
				echo '</td><td>' . esc_html( $locs[ $s['location'] ] );
				if ( 'shortcode' === $s['location'] ) {
					echo '<br><code>[opro_snippet id="' . esc_html( $s['id'] ) . '"]</code>';
				}
				echo '</td><td>' . esc_html( self::snippet_where( $s ) ) . '</td><td>' . esc_html( self::sz( OPRO_Snippets::weight( $s ) ) ) . '</td>';
				echo '<td class="opro-actions"><a class="button button-small" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Editar', 'optimizador-pro' ) . '</a>';
				if ( $can ) {
					echo ' <button type="button" class="button-link opro-snip-del" data-id="' . esc_attr( $s['id'] ) . '">' . esc_html__( 'Eliminar', 'optimizador-pro' ) . '</button>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';

		// Importar desde WPCode.
		echo '<div class="opro-card" id="opro-wpcode">';
		echo '<h2>' . esc_html__( 'Pasar de WPCode a Optimizador Pro', 'optimizador-pro' ) . '</h2>';
		if ( ! $wpcode ) {
			echo '<p class="opro-muted">' . esc_html__( 'No hay snippets de WPCode en la base de datos: no hay nada para pasar.', 'optimizador-pro' ) . '</p>';
		} else {
			if ( ! OPRO_Snippets::wpcode_running() ) {
				echo '<p class="opro-warning">' . esc_html__( 'WPCode está desactivado, así que sus snippets no se están ejecutando. Igual podés importarlos desde acá: importá los que necesites y activalos en la lista de arriba.', 'optimizador-pro' ) . '</p>';
			}
			$pending = 0;
			$swap    = 0;
			$php     = 0;
			echo '<ol class="opro-list"><li>' . esc_html__( 'Importar: copia los snippets compatibles como inactivos (no cambia nada en el sitio).', 'optimizador-pro' ) . '</li><li>' . esc_html__( 'Revisá cada uno (ubicación y condiciones).', 'optimizador-pro' ) . '</li><li>' . esc_html__( 'Reemplazar: activa los importados y desactiva los originales en WPCode, en un solo paso que se puede deshacer.', 'optimizador-pro' ) . '</li><li>' . esc_html__( 'Revisá el sitio en incógnito. Si todo está bien, desinstalá WPCode.', 'optimizador-pro' ) . '</li></ol>';
			echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Snippet de WPCode', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Tipo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Estado en WPCode', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Importación', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( $wpcode as $w ) {
				if ( ! $w['ok'] && ( 'php' === $w['wtype'] || 'universal' === $w['wtype'] ) ) {
					$php++;
				}
				if ( $w['ok'] && ! $w['imported'] ) {
					$pending++;
				}
				if ( $w['imported'] && $w['active'] ) {
					$swap++;
				}
				$status = $w['imported'] ? '<span class="opro-good">✓ ' . esc_html__( 'Importado', 'optimizador-pro' ) . '</span>' : ( $w['ok'] ? esc_html__( 'Listo para importar', 'optimizador-pro' ) . ( ! empty( $w['note'] ) ? '<br><span class="opro-muted">' . esc_html( $w['note'] ) . '</span>' : '' ) : '<span class="opro-muted">' . esc_html( $w['reason'] ) . '</span>' );
				echo '<tr><td><strong>' . esc_html( $w['title'] ) . '</strong></td><td>' . esc_html( strtoupper( $w['wtype'] ) ) . '</td><td>' . ( $w['active'] ? esc_html__( 'Activo', 'optimizador-pro' ) : esc_html__( 'Inactivo', 'optimizador-pro' ) ) . '</td><td>' . $status . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table><p class="opro-actions">';
			if ( $can && $pending ) {
				/* translators: %d: count */
				echo '<button type="button" class="button button-primary opro-snip-op" data-op="import">' . esc_html( sprintf( _n( 'Importar %d snippet', 'Importar %d snippets', $pending, 'optimizador-pro' ), $pending ) ) . '</button> ';
			}
			if ( $can && $swap ) {
				/* translators: %d: count */
				echo '<button type="button" class="button opro-snip-op" data-op="swap" data-confirm="1">' . esc_html( sprintf( _n( 'Reemplazar %d snippet de WPCode', 'Reemplazar %d snippets de WPCode', $swap, 'optimizador-pro' ), $swap ) ) . '</button>';
			}
			if ( ! $pending && ! $swap && ! $php ) {
				echo '<span class="opro-good">✓ ' . esc_html__( 'Todo lo de WPCode ya está en Optimizador Pro: podés desinstalar WPCode.', 'optimizador-pro' ) . '</span>';
			}
			echo '</p>';
			if ( $php ) {
				self::render_functions();
				echo '<details class="opro-how"><summary>' . esc_html__( 'Alternativa manual: copiar el PHP al functions.php del tema hijo', 'optimizador-pro' ) . '</summary>';
				echo '<p>' . esc_html__( 'Copiá este código al final del archivo functions.php de tu tema hijo (Astra Child), desde el administrador de archivos del hosting. Hacé un backup antes. Si no tenés tema hijo, dejá WPCode solo para estos snippets.', 'optimizador-pro' ) . '</p>';
				echo '<textarea readonly class="large-text code" rows="10" id="opro-php-export">' . esc_textarea( OPRO_Snippets::wpcode_php_export() ) . '</textarea>';
				echo '<p><button type="button" class="button opro-copy-btn" data-target="opro-php-export">' . esc_html__( 'Copiar', 'optimizador-pro' ) . '</button></p></details>';
			}
		}
		echo '</div>';
	}

	/**
	 * Snippets PHP de WPCode: equivalencias y mini-plugin "Funciones del sitio".
	 */
	private static function render_functions() {
		$list = OPRO_Functions::wpcode_php();
		if ( ! $list ) {
			return;
		}
		$st   = OPRO_Functions::status();
		$tabs = array(
			'robots_txt' => 'seo',
			'llms_txt'   => 'seo',
			'schema'     => 'seo',
			'seo_meta'   => 'seo',
		);
		echo '<h3 id="opro-functions">' . esc_html__( 'Snippets PHP', 'optimizador-pro' ) . '</h3>';
		echo '<p class="opro-muted">' . esc_html__( 'Los que ya hace Optimizador Pro no hace falta pasarlos: activá la opción equivalente y listo. El resto se convierte en un plugin chico y propio ("Funciones del sitio"): no depende del tema, no tiene panel ni consume recursos, y si un código tiene un error WordPress no lo activa y no se rompe nada.', 'optimizador-pro' ) . '</p>';
		if ( $st['exists'] ) {
			/* translators: %d: count */
			echo '<p class="' . ( $st['active'] ? 'opro-good' : 'opro-warning' ) . '">' . ( $st['active'] ? '✓ ' : '' ) . esc_html( sprintf( __( 'Plugin "Funciones del sitio": %1$s, con %2$d funciones.', 'optimizador-pro' ), $st['active'] ? __( 'activo', 'optimizador-pro' ) : __( 'desactivado', 'optimizador-pro' ), $st['count'] ) ) . '</p>';
		}
		echo '<table class="opro-suggest"><thead><tr><th></th><th>' . esc_html__( 'Snippet PHP', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Qué hacer', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
		$can_move = 0;
		foreach ( $list as $s ) {
			$c    = $s['covered'];
			$cell = '';
			$box  = '';
			if ( $s['installed'] ) {
				$cell = '<span class="opro-good">✓ ' . esc_html__( 'Ya está en "Funciones del sitio"', 'optimizador-pro' ) . '</span>';
			} elseif ( $c ) {
				$cell = '<strong>' . esc_html__( 'Ya lo hace Optimizador Pro:', 'optimizador-pro' ) . '</strong> ' . esc_html( $c['label'] );
				if ( $c['key'] ) {
					$cell .= $c['on'] ? ' <span class="opro-good">✓ ' . esc_html__( 'activo', 'optimizador-pro' ) . '</span>' : ' <a href="' . esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => isset( $tabs[ $c['key'] ] ) ? $tabs[ $c['key'] ] : 'optimizaciones' ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Activarlo', 'optimizador-pro' ) . '</a>';
				}
				$cell .= '<br><span class="opro-muted">' . esc_html__( 'Si hace algo más que eso, podés pasarlo igual al plugin.', 'optimizador-pro' ) . '</span>';
				$box   = '<input type="checkbox" class="opro-fn-cb" value="' . esc_attr( $s['id'] ) . '" />';
				$can_move++;
			} elseif ( $s['lint'] ) {
				$cell = '<span class="opro-warning-text">' . esc_html( $s['lint'] ) . '</span><br><span class="opro-muted">' . esc_html__( 'Con un error así no se puede pasar: corregilo en WPCode o descartalo.', 'optimizador-pro' ) . '</span>';
			} elseif ( 'other' === $s['where'] ) {
				$cell = '<span class="opro-muted">' . esc_html__( 'Se ejecuta en una ubicación especial de WPCode (shortcode o condiciones): pasalo a mano.', 'optimizador-pro' ) . '</span>';
			} else {
				$cell = esc_html__( 'Pasar al plugin "Funciones del sitio"', 'optimizador-pro' );
				if ( 'admin' === $s['where'] ) {
					$cell .= ' <span class="opro-muted">(' . esc_html__( 'solo en el panel', 'optimizador-pro' ) . ')</span>';
				} elseif ( 'front' === $s['where'] ) {
					$cell .= ' <span class="opro-muted">(' . esc_html__( 'solo en el sitio', 'optimizador-pro' ) . ')</span>';
				}
				$box = '<input type="checkbox" class="opro-fn-cb" value="' . esc_attr( $s['id'] ) . '"' . checked( $s['active'], true, false ) . ' />';
				$can_move++;
			}
			/* translators: %d: lines */
			echo '<tr><td>' . $box . '</td><td><strong>' . esc_html( $s['title'] ) . '</strong><br><span class="opro-muted">' . esc_html( ( $s['active'] ? __( 'Activo en WPCode', 'optimizador-pro' ) : __( 'Inactivo en WPCode', 'optimizador-pro' ) ) . ' · ' . sprintf( _n( '%d línea', '%d líneas', $s['lines'], 'optimizador-pro' ), $s['lines'] ) ) . '</span><details><summary class="opro-muted">' . esc_html__( 'Ver código', 'optimizador-pro' ) . '</summary><pre class="opro-pre">' . esc_html( mb_substr( $s['body'], 0, 4000 ) ) . '</pre></details></td><td>' . $cell . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado arriba.
		}
		echo '</tbody></table>';
		if ( $can_move && current_user_can( 'activate_plugins' ) ) {
			echo '<p><button type="button" class="button button-primary" id="opro-fn-build">' . esc_html__( 'Pasar los marcados a "Funciones del sitio"', 'optimizador-pro' ) . '</button> <span class="opro-muted">' . esc_html__( 'Crea y activa el plugin, y apaga esos snippets en WPCode. Si algo falla, vuelve atrás solo.', 'optimizador-pro' ) . '</span></p>';
		}
	}

	/**
	 * Formulario de un snippet.
	 *
	 * @param string $edit Id o "new".
	 */
	private static function render_code_edit( $edit ) {
		$s = 'new' === $edit ? null : OPRO_Snippets::get( $edit );
		if ( 'new' !== $edit && ! $s ) {
			echo '<div class="opro-empty"><p>' . esc_html__( 'Ese código no existe.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		$s    = $s ? $s : OPRO_Snippets::blank();
		$can  = OPRO_Snippets::can_edit();
		$back = add_query_arg( array( 'page' => self::SLUG, 'tab' => 'codigo' ), admin_url( 'admin.php' ) );
		$pages = get_posts(
			array(
				'post_type'        => array( 'page', 'post' ),
				'post_status'      => 'publish',
				'numberposts'      => 300,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		?>
		<p><a href="<?php echo esc_url( $back ); ?>">← <?php esc_html_e( 'Volver a la lista', 'optimizador-pro' ); ?></a></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="opro-form opro-snip-form">
			<input type="hidden" name="action" value="opro_snippet_save" />
			<input type="hidden" name="snippet_id" value="<?php echo esc_attr( $s['id'] ); ?>" />
			<?php wp_nonce_field( 'opro_snippet_save' ); ?>
			<div class="opro-card">
				<h2><?php echo $s['id'] ? esc_html__( 'Editar código', 'optimizador-pro' ) : esc_html__( 'Nuevo código', 'optimizador-pro' ); ?></h2>
				<div class="opro-fields">
					<label class="opro-grow"><?php esc_html_e( 'Nombre', 'optimizador-pro' ); ?> <input type="text" name="snippet[title]" class="regular-text" maxlength="120" required value="<?php echo esc_attr( $s['title'] ); ?>" placeholder="<?php esc_attr_e( 'Ej.: Píxel de Meta', 'optimizador-pro' ); ?>" /></label>
					<label><?php esc_html_e( 'Tipo', 'optimizador-pro' ); ?>
						<select name="snippet[type]" id="opro-snip-type">
							<?php foreach ( OPRO_Snippets::types() as $k => $l ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['type'], $k ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label class="opro-inline"><input type="checkbox" name="snippet[active]" value="1" <?php checked( $s['active'] ); ?> /> <?php esc_html_e( 'Activo', 'optimizador-pro' ); ?></label>
				</div>
				<p class="opro-muted" id="opro-snip-type-help"><?php esc_html_e( 'HTML: pegá el código tal cual te lo dan (con sus etiquetas <script>, <noscript>, <meta>…). CSS y JavaScript: solo el código, sin <style> ni <script>.', 'optimizador-pro' ); ?></p>
				<textarea name="snippet[code]" id="opro-snip-code" class="large-text code" rows="16" spellcheck="false"><?php echo esc_textarea( $s['code'] ); ?></textarea>
			</div>
			<div class="opro-card">
				<h2><?php esc_html_e( 'Dónde y cuándo se carga', 'optimizador-pro' ); ?></h2>
				<div class="opro-fields opro-fields-col">
					<label><?php esc_html_e( 'Ubicación', 'optimizador-pro' ); ?>
						<select name="snippet[location]" id="opro-snip-loc">
							<?php foreach ( OPRO_Snippets::locations() as $k => $l ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['location'], $k ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<?php if ( $s['id'] ) : ?>
						<p class="opro-muted opro-snip-sc"><?php esc_html_e( 'Shortcode:', 'optimizador-pro' ); ?> <code>[opro_snippet id="<?php echo esc_html( $s['id'] ); ?>"]</code></p>
					<?php endif; ?>
					<label><?php esc_html_e( 'Páginas', 'optimizador-pro' ); ?>
						<select name="snippet[scope]" id="opro-snip-scope">
							<?php foreach ( OPRO_Snippets::scopes() as $k => $l ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['scope'], $k ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label class="opro-snip-ids"><?php esc_html_e( 'Elegí las páginas (Ctrl o Cmd para varias)', 'optimizador-pro' ); ?>
						<select name="snippet[ids][]" multiple size="8">
							<?php foreach ( $pages as $p ) : ?>
								<option value="<?php echo esc_attr( $p->ID ); ?>" <?php selected( in_array( (int) $p->ID, $s['ids'], true ) ); ?>><?php echo esc_html( OPRO_Autofix::plain_title( $p->ID ) . ( 'post' === $p->post_type ? ' (' . __( 'entrada', 'optimizador-pro' ) . ')' : '' ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label><?php esc_html_e( 'Dispositivo', 'optimizador-pro' ); ?>
						<select name="snippet[device]">
							<option value="all" <?php selected( $s['device'], 'all' ); ?>><?php esc_html_e( 'Todos', 'optimizador-pro' ); ?></option>
							<option value="mobile" <?php selected( $s['device'], 'mobile' ); ?>><?php esc_html_e( 'Solo móvil (pantallas de hasta 767 px)', 'optimizador-pro' ); ?></option>
							<option value="desktop" <?php selected( $s['device'], 'desktop' ); ?>><?php esc_html_e( 'Solo escritorio y tablet', 'optimizador-pro' ); ?></option>
						</select>
					</label>
					<label><?php esc_html_e( 'Usuarios', 'optimizador-pro' ); ?>
						<select name="snippet[users]">
							<option value="all" <?php selected( $s['users'], 'all' ); ?>><?php esc_html_e( 'Todos', 'optimizador-pro' ); ?></option>
							<option value="guests" <?php selected( $s['users'], 'guests' ); ?>><?php esc_html_e( 'Solo visitantes (sin sesión): ideal para analítica', 'optimizador-pro' ); ?></option>
							<option value="logged" <?php selected( $s['users'], 'logged' ); ?>><?php esc_html_e( 'Solo usuarios con sesión', 'optimizador-pro' ); ?></option>
						</select>
					</label>
					<label class="opro-inline opro-snip-delay"><input type="checkbox" name="snippet[delay]" value="1" <?php checked( $s['delay'] ); ?> /> <?php esc_html_e( 'Cargar con retraso (con la primera interacción del visitante o 4 segundos después de cargar). Recomendado para píxeles, chats y widgets de terceros: mejora mucho PageSpeed.', 'optimizador-pro' ); ?></label>
					<label><?php esc_html_e( 'Prioridad (menor = antes)', 'optimizador-pro' ); ?> <input type="number" name="snippet[priority]" min="1" max="99" value="<?php echo esc_attr( $s['priority'] ); ?>" class="small-text" /></label>
				</div>
				<p class="opro-muted"><?php esc_html_e( 'Las condiciones de dispositivo y el retraso funcionan con la caché de página: se resuelven en el navegador.', 'optimizador-pro' ); ?></p>
			</div>
			<?php
			$rev = $s['id'] ? OPRO_Snippets::revisions( $s['id'] ) : array();
			if ( $rev ) :
				?>
				<div class="opro-card">
					<h2><?php esc_html_e( 'Versiones anteriores del código', 'optimizador-pro' ); ?></h2>
					<?php foreach ( $rev as $i => $r ) : ?>
						<details class="opro-event"><summary><?php echo esc_html( self::dt( $r['time'] ) ); ?></summary>
							<textarea readonly class="large-text code" rows="6" id="opro-rev-<?php echo esc_attr( $i ); ?>"><?php echo esc_textarea( $r['code'] ); ?></textarea>
							<p><button type="button" class="button opro-rev-use" data-src="opro-rev-<?php echo esc_attr( $i ); ?>"><?php esc_html_e( 'Usar esta versión (después guardá)', 'optimizador-pro' ); ?></button></p>
						</details>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php
			if ( $can ) {
				submit_button( __( 'Guardar código', 'optimizador-pro' ) );
			}
			?>
		</form>
		<?php
	}

	/* =====================================================================
	 * v0.6: Peso de plugins
	 * ================================================================== */

	/**
	 * AJAX: análisis de peso por lotes.
	 */
	public static function ajax_weight() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 90 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'start' === $op ) {
			wp_send_json_success( array( 'targets' => OPRO_Weight::start() ) );
		}
		if ( 'page' === $op ) {
			$r = OPRO_Weight::analyze( isset( $_POST['idx'] ) ? absint( $_POST['idx'] ) : 0 );
			if ( is_wp_error( $r ) ) {
				wp_send_json_error( array( 'message' => $r->get_error_message() ), 500 );
			}
			wp_send_json_success( $r );
		}
		if ( 'finish' === $op ) {
			$r = OPRO_Weight::finish();
			if ( is_wp_error( $r ) ) {
				wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
			}
			wp_send_json_success( array( 'owners' => count( $r['owners'] ) ) );
		}
		wp_send_json_error( array( 'message' => __( 'Acción desconocida.', 'optimizador-pro' ) ), 400 );
	}

	/**
	 * AJAX: widgets de Elementor por plugin (por lotes).
	 */
	public static function ajax_widgets() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'start' === $op ) {
			wp_send_json_success( OPRO_Widgets::start() );
		}
		if ( 'batch' === $op ) {
			$r = OPRO_Widgets::batch( isset( $_POST['n'] ) ? absint( $_POST['n'] ) : 0 );
		} elseif ( 'finish' === $op ) {
			$r = OPRO_Widgets::finish();
			$r = is_wp_error( $r ) ? $r : array( 'plugins' => count( $r['plugins'] ) );
		} else {
			$r = new WP_Error( 'opro', __( 'Acción desconocida.', 'optimizador-pro' ) );
		}
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success( $r );
	}

	/**
	 * AJAX: conversión y entrega de WebP.
	 */
	public static function ajax_webp() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sin permisos.', 'optimizador-pro' ) ), 403 );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		switch ( $op ) {
			case 'start':
				$r = OPRO_WebP::start( ! empty( $_POST['restart'] ) );
				break;
			case 'batch':
				$r = OPRO_WebP::batch();
				break;
			case 'enable':
				$r = OPRO_WebP::enable();
				break;
			case 'disable':
				$r = OPRO_WebP::disable();
				break;
			case 'purge':
				$r = OPRO_WebP::purge_batch( isset( $_POST['after'] ) ? absint( $_POST['after'] ) : 0 );
				break;
			default:
				$r = new WP_Error( 'opro', __( 'Acción desconocida.', 'optimizador-pro' ) );
		}
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success( $r );
	}

	/**
	 * AJAX: acciones del Asistente.
	 */
	public static function ajax_assist() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 90 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		switch ( $op ) {
			case 'migrate':
				$r = OPRO_Assist::migrate_snippet( $id );
				break;
			case 'off':
				$r = OPRO_Snippets::set_active( $id, false );
				$r = is_wp_error( $r ) ? $r : array( 'changed' => array( $id ) );
				self::purge_cache();
				break;
			case 'delay':
				$r = OPRO_Assist::delay_snippet( $id );
				break;
			case 'analytics_direct':
				$r = OPRO_Assist::analytics_direct();
				break;
			case 'fixcss':
				$r = OPRO_Assist::fix_css_snippet( $id );
				break;
			case 'noindex':
				$r = OPRO_Assist::noindex( absint( $id ) );
				break;
			case 'draft':
				$r = OPRO_Assist::to_draft( absint( $id ) );
				break;
			case 'alt':
				$r = OPRO_Assist::fill_alt();
				break;
			case 'find':
				$q = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
				$r = OPRO_Assist::find( $q );
				$r = is_wp_error( $r ) ? $r : array( 'results' => $r );
				break;
			case 'watchdog':
				$r = array( 'found' => OPRO_Assist::watchdog( false ) );
				break;
			case 'gtm_refresh':
				foreach ( OPRO_Assist::analytics_state()['gtms'] as $g ) {
					delete_transient( 'opro_gtm_' . strtolower( $g ) );
				}
				$r = array( 'changed' => array() );
				break;
			case 'test_start':
			case 'test_apply':
			case 'test_discard':
				$diff = OPRO_Settings::test_diff();
				$prev = get_option( OPRO_Settings::OPTION, array() );
				OPRO_Settings::test_op( substr( $op, 5 ) );
				self::purge_cache();
				$msgs = array(
					'test_start'   => __( 'Modo prueba activo: los cambios de Optimizaciones se ven solo con tu sesión iniciada.', 'optimizador-pro' ),
					'test_apply'   => __( 'Listo: los cambios de la prueba ya se aplican a todos los visitantes.', 'optimizador-pro' ),
					'test_discard' => __( 'Prueba descartada: todo quedó como lo ven los visitantes.', 'optimizador-pro' ),
				);
				if ( 'test_apply' === $op && $diff ) {
					OPRO_Changes::record(
						__( 'Modo prueba aplicado a todos', 'optimizador-pro' ),
						'options',
						array(
							array(
								'option' => OPRO_Settings::OPTION,
								'old'    => $prev,
								'new'    => get_option( OPRO_Settings::OPTION, array() ),
							),
						)
					);
				}
				$r = array( 'changed' => array( $msgs[ $op ] ) );
				break;
			case 'postcheck':
				$r = OPRO_Assist::postcheck();
				break;
			case 'heavy3p':
				$r = OPRO_Assist::heavy_third_party();
				/* translators: %d: count */
				$r = is_wp_error( $r ) ? $r : array( 'changed' => array( $r ? sprintf( __( '%d scripts externos pesan más de 50 KB.', 'optimizador-pro' ), count( $r ) ) : __( 'No hay scripts externos pesados cargando de entrada.', 'optimizador-pro' ) ) );
				break;
			case 'delay_script':
				$r = OPRO_Assist::delay_script( $id );
				break;
			case 'sitemap_fix':
				$parts = explode( ':', $id );
				$r     = OPRO_Assist::sitemap_fix( $parts[0], isset( $parts[1] ) ? absint( $parts[1] ) : 0 );
				break;
			case 'psi':
				$r = OPRO_Assist::psi_measure();
				/* translators: 1: mobile, 2: desktop */
				$r = is_wp_error( $r ) ? $r : array( 'changed' => array( sprintf( __( 'PageSpeed: celular %1$s · computadora %2$s', 'optimizador-pro' ), null === $r['m'] ? '—' : $r['m'], null === $r['d'] ? '—' : $r['d'] ) ) );
				break;
			case 'url_scan':
				$fu = OPRO_Assist::foreign_urls();
				/* translators: %d: n */
				$r = array( 'changed' => array( $fu ? sprintf( __( 'Se encontraron %d direcciones viejas.', 'optimizador-pro' ), count( $fu ) ) : __( 'Todo apunta al dominio actual.', 'optimizador-pro' ) ) );
				break;
			case 'url_fix':
				$r = OPRO_Assist::url_fix( $id );
				break;
			case 'heal_run':
				$hr = OPRO_Selfheal::run( false );
				$hm = array(
					'ok'     => __( 'Todo bien: las páginas en caché piden archivos que existen.', 'optimizador-pro' ),
					'healed' => __( 'Había archivos faltantes por la caché: se regeneró todo y quedó reparado.', 'optimizador-pro' ),
					'failed' => __( 'Hay archivos que faltan de verdad (no es la caché): mirá el detalle en la tarjeta.', 'optimizador-pro' ),
					'busy'   => __( 'Ya hay una revisión en curso.', 'optimizador-pro' ),
					'error'  => isset( $hr['error'] ) ? (string) $hr['error'] : '',
				);
				$r = 'error' === $hr['status'] ? new WP_Error( 'opro', $hm['error'] ) : array( 'changed' => array( $hm[ $hr['status'] ] ) );
				break;
			case 'heal_reset':
				delete_option( 'opro_selfheal_ignore' );
				$r = array( 'changed' => array( __( 'Se van a volver a revisar.', 'optimizador-pro' ) ) );
				break;
			case 'jserr_clear':
				OPRO_JsErrors::clear();
				$r = array( 'changed' => array( __( 'Registro borrado.', 'optimizador-pro' ) ) );
				break;
			case 'rum_on': // v2.14.
			case 'rum_off':
				if ( 'rum_on' === $op ) {
					$r = self::enable_fix( 'rum' );
				} else {
					$r = OPRO_Settings::set_toggle( 'rum', false );
				}
				OPRO_Cache::purge_all();
				$r = is_wp_error( $r ) ? $r : array( 'changed' => array( 'rum_on' === $op ? __( 'Midiendo desde ahora. En unos días vas a ver los primeros resultados.', 'optimizador-pro' ) : __( 'Se dejó de medir. Lo guardado no se borra.', 'optimizador-pro' ) ) );
				break;
			case 'rum_clear':
				delete_option( OPRO_RUM::OPTION );
				$r = array( 'changed' => array( __( 'Listo, se empieza de cero.', 'optimizador-pro' ) ) );
				break;
			case 'as_test':
				$r = OPRO_Assets::save_test( $id );
				/* translators: %d: rules */
				$r = is_wp_error( $r ) ? $r : array( 'changed' => array( sprintf( __( 'En prueba: %d. Abrí esas páginas con tu sesión iniciada y probá todo antes de publicar.', 'optimizador-pro' ), $r ) ) );
				break;
			case 'as_publish':
				$r = OPRO_Assets::publish();
				/* translators: %d: rules */
				$r = is_wp_error( $r ) ? $r : array( 'changed' => array( sprintf( __( 'Publicado: %d reglas. Se vació la caché.', 'optimizador-pro' ), $r ) ) );
				break;
			case 'as_discard':
				OPRO_Assets::discard();
				$r = array( 'changed' => array( __( 'Prueba descartada.', 'optimizador-pro' ) ) );
				break;
			default:
				if ( 0 === strpos( $op, 'avif_' ) ) {
					$r = self::op_avif( $op );
					break;
				}
				$r = OPRO_Admin_Protect::op( $op, $id );
				if ( null === $r ) {
					$r = OPRO_Admin_Measure::op( $op, $id );
				}
				if ( null === $r ) {
					$r = OPRO_Admin_Pilot::op( $op, $id );
				}
				if ( null === $r ) {
					$r = OPRO_Admin_Updates::op( $op, $id );
				}
				if ( null === $r ) {
					$r = OPRO_Admin_Access::op( $op );
				}
				if ( null === $r ) {
					$r = OPRO_Admin_Space::op( $op, $id );
				}
				if ( null === $r ) {
					$r = OPRO_Admin_DB::op( $op, $id );
				}
				if ( null === $r ) {
					$r = OPRO_Admin_AEO::op( $op, $id );
				}
				if ( null === $r ) {
					$r = OPRO_Admin_Growth::op( $op, $id );
				}
				if ( null === $r ) {
					$r = OPRO_Admin_Visibility::op( $op, $id );
				}
				if ( null === $r ) {
					$r = OPRO_Admin_Media::op( $op, $id );
				}
				if ( null === $r ) {
					$r = new WP_Error( 'opro', __( 'Acción desconocida.', 'optimizador-pro' ) );
				}
		}
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		// Después de un cambio, la próxima pantalla revisa la home sola.
		if ( in_array( $op, array( 'migrate', 'off', 'delay', 'analytics_direct', 'fixcss', 'test_apply', 'delay_script', 'sitemap_fix', 'fw_save', 'headers_on', 'headers_php_on', 'trk_save', 'trk_auto', 'sk_off', 'trk_dedupe', 'url_fix' ), true ) ) {
			set_transient( 'opro_postcheck_' . get_current_user_id(), 1, 10 * MINUTE_IN_SECONDS );
		}
		wp_send_json_success( $r );
	}

	/**
	 * Acciones de AVIF (v2.11).
	 *
	 * @param string $op Acción.
	 * @return array|WP_Error
	 */
	private static function op_avif( $op ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'opro', __( 'Sin permisos.', 'optimizador-pro' ) );
		}
		switch ( $op ) {
			case 'avif_start':
				return OPRO_AVIF::start();
			case 'avif_step':
				return OPRO_AVIF::step();
			case 'avif_purge':
				return OPRO_AVIF::purge_start();
			case 'avif_purge_step':
				return OPRO_AVIF::purge_step();
			case 'avif_on':
				$r = OPRO_AVIF::enable();
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'AVIF activo, con WebP de respaldo.', 'optimizador-pro' ) ) );
			case 'avif_off':
				OPRO_AVIF::disable();
				return array( 'changed' => array( __( 'AVIF en pausa: se usan las WebP.', 'optimizador-pro' ) ) );
		}
		return new WP_Error( 'opro', __( 'Acción desconocida.', 'optimizador-pro' ) );
	}

	/**
	 * Botón del Asistente.
	 *
	 * @param string $op      Acción.
	 * @param string $label   Texto.
	 * @param string $id      Dato.
	 * @param string $confirm Confirmación.
	 * @param bool   $primary Botón principal.
	 * @return string
	 */
	private static function as_btn( $op, $label, $id = '', $confirm = '', $primary = false ) {
		return '<button type="button" class="button button-small ' . ( $primary ? 'button-primary ' : '' ) . 'opro-as-op" data-op="' . esc_attr( $op ) . '" data-id="' . esc_attr( $id ) . '"' . ( $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * Pestaña Asistente.
	 */
	private static function render_assist() {
		$base = add_query_arg( array( 'page' => self::SLUG ), admin_url( 'admin.php' ) );
		$ok   = function ( $t ) {
			return '<p class="opro-good">✓ ' . esc_html( $t ) . '</p>';
		};
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Asistente', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Lo que más se repite en los sitios reales, resuelto con un clic (o con la ubicación exacta para arreglarlo). Todo lo que cambia queda en el historial de "Arreglos automáticos" para deshacerlo.', 'optimizador-pro' ) . '</p></div></div>';
		echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';

		// 7. Buscador.
		echo '<div class="opro-card" id="opro-as-find"><h2>' . esc_html__( '¿De dónde sale esto? (buscador de código)', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Escribí algo que ves en el sitio o en su código fuente (un ID como GTM-XXXX, el nombre de una librería, un texto) y te digo en qué lugar está pegado: pestaña Código, widgets HTML de Elementor, Código personalizado de Elementor, WPCode, opciones del tema, widgets o archivos del tema.', 'optimizador-pro' ) . '</p>';
		echo '<p class="opro-as-findrow"><input type="text" id="opro-as-q" class="regular-text" placeholder="GTM-PV2MBW8F · lenis · Thank you for reading" /> <button type="button" class="button button-primary" id="opro-as-go">' . esc_html__( 'Buscar', 'optimizador-pro' ) . '</button></p><div id="opro-as-results"></div></div>';

		// 1. Duplicados.
		$dups = OPRO_Snippets::duplicates();
		echo '<div class="opro-card" id="opro-as-dups"><h2>' . esc_html__( 'Códigos que repiten lo que ya hace el plugin', 'optimizador-pro' ) . '</h2>';
		$rows = '';
		foreach ( OPRO_Snippets::all() as $s ) {
			if ( ! $s['active'] ) {
				continue;
			}
			$ids = array_intersect( OPRO_Snippets::tracking_ids( $s['code'] ), array_keys( $dups ) );
			if ( ! $ids ) {
				continue;
			}
			$seo  = array_intersect( $ids, array( 'Schema Organization', 'Meta SEO' ) );
			$btn  = $seo ? self::as_btn( 'migrate', __( 'Pasar datos y desactivar', 'optimizador-pro' ), $s['id'], '', true ) : self::as_btn( 'off', __( 'Desactivar', 'optimizador-pro' ), $s['id'] );
			$hint = $seo ? __( 'Copia teléfono, dirección, ubicación, redes, zonas, descripción y logo a "Datos de la empresa" (solo los campos vacíos; los logos rotos no se copian) y desactiva el código.', 'optimizador-pro' ) : OPRO_Snippets::duplicate_hint( reset( $ids ) );
			$rows .= '<tr><td><a href="' . esc_url( $base . '&tab=codigo&edit=' . rawurlencode( $s['id'] ) ) . '"><strong>' . esc_html( $s['title'] ) . '</strong></a><br><span class="opro-muted">' . esc_html( implode( ' · ', $ids ) ) . '</span></td><td class="opro-muted">' . esc_html( $hint ) . '</td><td class="opro-actions">' . $btn . '</td></tr>';
		}
		echo $rows ? '<table class="opro-suggest"><tbody>' . $rows . '</tbody></table>' : $ok( __( 'No hay códigos duplicados.', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado al armar.
		$samples = OPRO_Assist::active_samples();
		foreach ( $samples as $s ) {
			echo '<p class="opro-warning">' . esc_html( sprintf( /* translators: %s: title */ __( '"%s" es un ejemplo de fábrica de WPCode y se muestra en el sitio.', 'optimizador-pro' ), $s['title'] ) ) . ' ' . self::as_btn( 'off', __( 'Desactivar', 'optimizador-pro' ), $s['id'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';

		// 2. Analítica.
		$issues = OPRO_Assist::analytics_issues();
		$st     = OPRO_Assist::analytics_state();
		$und    = OPRO_Assist::undelayed_tracking();
		echo '<div class="opro-card" id="opro-as-analytics"><h2>' . esc_html__( 'Analítica', 'optimizador-pro' ) . '</h2>';
		if ( $st['gtms'] || $st['ga_snip'] || $st['ga_direct'] ) {
			$parts = array();
			foreach ( $st['ga_direct'] as $ga => $src ) {
				if ( '' === $src['id'] ) {
					/* translators: %s: GA id */
					$parts[] = sprintf( __( '%s desde Medición', 'optimizador-pro' ), $ga );
				}
			}
			foreach ( $st['gtms'] as $g ) {
				$c       = isset( $st['inside'][ $g ] ) ? $st['inside'][ $g ] : null;
				$parts[] = $g . ': ' . ( null === $c ? __( 'no se pudo leer', 'optimizador-pro' ) : ( $c['ga4'] || $c['ads'] || $c['other'] ? implode( ', ', array_merge( $c['ga4'], $c['ads'], $c['other'] ) ) : __( 'vacío', 'optimizador-pro' ) ) );
			}
			foreach ( $st['ga_snip'] as $ga => $list ) {
				/* translators: 1: GA id, 2: state */
				$parts[] = sprintf( __( '%1$s directo (%2$s)', 'optimizador-pro' ), $ga, isset( $st['ga_direct'][ $ga ] ) ? __( 'activo', 'optimizador-pro' ) : __( 'desactivado', 'optimizador-pro' ) );
			}
			echo '<p class="opro-muted">' . esc_html__( 'Lo que hay hoy:', 'optimizador-pro' ) . ' ' . esc_html( implode( ' · ', $parts ) ) . ' ' . self::as_btn( 'gtm_refresh', __( 'Volver a leer GTM', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( $issues ) {
			foreach ( $issues as $i ) {
				echo '<p class="opro-warning">' . esc_html( $i['text'] ) . '</p>';
			}
			echo '<p><strong>' . esc_html__( 'Elegí cómo medir:', 'optimizador-pro' ) . '</strong></p><ul class="opro-list">';
			if ( $st['ga_snip'] ) {
				echo '<li>' . self::as_btn( 'analytics_direct', __( 'Analytics directo (recomendado si no usás GTM para otras etiquetas)', 'optimizador-pro' ), '', __( 'Se activa el código de Google Analytics con retraso, se apagan los códigos de Tag Manager y el Tag Manager del plugin. ¿Continuar?', 'optimizador-pro' ), true ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( class_exists( 'OPRO_Tracking' ) && OPRO_Tracking::loader_dupes()['fix'] ) {
				echo '<li>' . self::as_btn( 'trk_dedupe', __( 'Dejar un solo cargador (desactivar los códigos repetidos)', 'optimizador-pro' ), '', '', true ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			$ga = $st['ga_snip'] ? implode( ', ', array_keys( $st['ga_snip'] ) ) : 'G-XXXXXXX';
			/* translators: %s: GA id */
			echo '<li>' . esc_html( sprintf( __( 'Todo desde Tag Manager: en tagmanager.google.com agregá una "Etiqueta de Google" con el ID %s y el activador "Initialization - All Pages", publicá, y después tocá "Volver a leer GTM". Dejá desactivado el código directo de Analytics.', 'optimizador-pro' ), $ga ) ) . '</li></ul>';
		} elseif ( $st['gtms'] || $st['ga_snip'] || $st['ga_direct'] ) {
			echo $ok( __( 'La medición está bien armada (sin duplicados ni contenedores vacíos).', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo '<p class="opro-muted">' . esc_html__( 'No hay Google Analytics ni Tag Manager en la pestaña Código ni en el plugin.', 'optimizador-pro' ) . ' <a href="' . esc_url( add_query_arg( 'tab', 'medicion', $base ) ) . '">' . esc_html__( 'Configurarlos en Medición', 'optimizador-pro' ) . '</a></p>';
		}
		if ( $und ) {
			echo '<p><strong>' . esc_html__( 'Códigos de seguimiento que todavía cargan de entrada (retrasarlos mejora PageSpeed):', 'optimizador-pro' ) . '</strong></p><table class="opro-suggest"><tbody>';
			foreach ( $und as $u ) {
				echo '<tr><td><strong>' . esc_html( $u[0]['title'] ) . '</strong><br><span class="opro-muted">' . esc_html( implode( ' · ', $u[1] ) ) . '</span></td><td class="opro-actions">' . self::as_btn( 'delay', __( 'Retrasar', 'optimizador-pro' ), $u[0]['id'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table>';
		}
		echo '</div>';

		// 3. CSS que rompe menús.
		$br = OPRO_Assist::css_breakers();
		echo '<div class="opro-card" id="opro-as-css"><h2>' . esc_html__( 'CSS que rompe menús, popups y barras fijas', 'optimizador-pro' ) . '</h2>';
		if ( $br ) {
			echo '<table class="opro-suggest"><tbody>';
			foreach ( $br as $b ) {
				echo '<tr><td><strong>' . esc_html( $b[0]['title'] ) . '</strong><br><code>' . esc_html( implode( ' · ', $b[1] ) ) . '</code></td><td class="opro-muted">' . esc_html__( 'Se quita el selector genérico (.elementor-widget, *, .e-con…) de la regla y queda el resto. Se guarda una revisión del código.', 'optimizador-pro' ) . '</td><td class="opro-actions">' . self::as_btn( 'fixcss', __( 'Corregir', 'optimizador-pro' ), $b[0]['id'], '', true ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table>';
		} else {
			echo $ok( __( 'Ningún código de la pestaña Código aplica transform o will-change a todos los widgets.', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';

		// 4. Páginas.
		$junk = OPRO_Assist::junk_pages();
		echo '<div class="opro-card" id="opro-as-pages"><h2>' . esc_html__( 'Páginas que no deberían estar en Google', 'optimizador-pro' ) . '</h2>';
		if ( $junk ) {
			echo '<table class="opro-suggest"><tbody>';
			foreach ( $junk as $p ) {
				$btns = self::as_btn( 'noindex', __( 'No indexar', 'optimizador-pro' ), (string) $p->ID, '', ! empty( $p->opro_thanks ) );
				if ( empty( $p->opro_thanks ) ) {
					$btns .= ' ' . self::as_btn( 'draft', __( 'Pasar a borrador', 'optimizador-pro' ), (string) $p->ID, __( 'La página deja de estar publicada y su dirección aparece en Redirecciones para mandarla a otra. ¿Continuar?', 'optimizador-pro' ) );
				}
				echo '<tr><td><a href="' . esc_url( get_permalink( $p ) ) . '" target="_blank" rel="noopener"><strong>' . esc_html( $p->post_title ) . '</strong></a><br><code>' . esc_html( wp_parse_url( get_permalink( $p ), PHP_URL_PATH ) ) . '</code></td><td class="opro-muted">' . esc_html( ! empty( $p->opro_thanks ) ? __( 'Página de agradecimiento: tiene que existir, pero no en Google.', 'optimizador-pro' ) : __( 'Parece una copia o prueba: compite con la página real.', 'optimizador-pro' ) ) . '</td><td class="opro-actions">' . $btns . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table>';
		} else {
			echo $ok( __( 'No hay páginas de gracias, copias o pruebas indexables.', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';

		// 5 y 6. Imágenes.
		$miss = OPRO_Assist::missing_alt_count();
		echo '<div class="opro-card" id="opro-as-img"><h2>' . esc_html__( 'Imágenes', 'optimizador-pro' ) . '</h2>';
		if ( OPRO_Settings::on( 'img_dimensions' ) ) {
			echo $ok( __( 'Ancho y alto automáticos: activo (evita que el diseño salte al cargar).', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo '<p>' . esc_html__( 'Las imágenes sin ancho y alto hacen que el diseño salte al cargar (CLS).', 'optimizador-pro' ) . ' <button type="button" class="button button-small button-primary opro-fix-btn" data-fix="img_dimensions">' . esc_html__( 'Agregar ancho y alto automáticamente', 'optimizador-pro' ) . '</button></p>';
		}
		if ( $miss ) {
			/* translators: %d: count */
			echo '<p>' . esc_html( sprintf( _n( '%d imagen sin texto alternativo.', '%d imágenes sin texto alternativo.', $miss, 'optimizador-pro' ), $miss ) ) . ' ' . self::as_btn( 'alt', __( 'Completar con el título de cada imagen', 'optimizador-pro' ) ) . ' <span class="opro-muted">' . esc_html__( 'Se usa el título o el nombre del archivo (sin guiones ni números). Los nombres sin sentido como "IMG_2034" se saltean. Después podés mejorarlos en Medios.', 'optimizador-pro' ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo $ok( __( 'Todas las imágenes tienen texto alternativo.', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';

		// 8. Textos de plantilla.
		$tpl = OPRO_Assist::template_locations();
		echo '<div class="opro-card" id="opro-as-tpl"><h2>' . esc_html__( 'Textos de plantilla y relleno', 'optimizador-pro' ) . '</h2>';
		if ( $tpl ) {
			echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Texto', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Dónde', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $tpl as $t ) {
				echo '<tr><td>"' . esc_html( $t['phrase'] ) . '"</td><td><strong>' . esc_html( $t['title'] ) . '</strong><br><span class="opro-muted">' . esc_html( $t['where'] . ( $t['detail'] ? ' · ' . $t['detail'] : '' ) ) . '</span></td><td class="opro-actions">' . ( $t['url'] ? '<a class="button button-small" href="' . esc_url( $t['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Abrir', 'optimizador-pro' ) . '</a>' : '' ) . '</td></tr>';
			}
			echo '</tbody></table><p class="opro-muted">' . esc_html__( 'En Elementor, el ID del elemento se busca en el Navegador (Ctrl+I) o en Avanzado → ID CSS.', 'optimizador-pro' ) . '</p>';
		} else {
			echo $ok( __( 'No quedaron textos de ejemplo ni imágenes de relleno en Elementor ni en la pestaña Código.', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';

		// 9 y 10. Rotos y videos (de la última auditoría).
		$rep   = OPRO_Audit::last_report();
		$found = array();
		foreach ( (array) ( $rep['checks'] ?? array() ) as $c ) {
			if ( in_array( $c['id'], array( 'broken_resources', 'heavy_video', 'dup_libs', 'css_fixed_break' ), true ) ) {
				$found[] = $c;
			}
		}
		echo '<div class="opro-card" id="opro-as-res"><h2>' . esc_html__( 'Recursos rotos, videos pesados y librerías repetidas', 'optimizador-pro' ) . '</h2>';
		if ( ! $rep ) {
			echo '<p class="opro-muted">' . esc_html__( 'Corré la Auditoría para revisar la home.', 'optimizador-pro' ) . '</p>';
		} elseif ( $found ) {
			foreach ( $found as $c ) {
				echo '<p class="opro-warning"><strong>' . esc_html( $c['title'] ) . ':</strong> ' . esc_html( wp_strip_all_tags( $c['detail'] ) ) . '<br><span class="opro-muted">' . esc_html( wp_strip_all_tags( $c['how'] ) ) . '</span></p>';
			}
		} else {
			/* translators: %s: date */
			echo $ok( sprintf( __( 'Nada roto ni pesado en la última auditoría (%s).', 'optimizador-pro' ), self::dt( $rep['time'] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';

		// 13. Errores de JavaScript de los visitantes.
		echo '<div class="opro-card" id="opro-as-js"><h2>' . esc_html__( 'Errores de JavaScript de los visitantes', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Los errores que ven los navegadores reales (menús que no abren, sliders quietos, formularios que no envían) casi nunca aparecen en las pruebas. Esto los anota solos.', 'optimizador-pro' ) . '</p>';
		if ( ! OPRO_Settings::on( 'js_errors' ) ) {
			echo '<p><button type="button" class="button button-primary button-small opro-fix-btn" data-fix="js_errors">' . esc_html__( 'Empezar a registrar errores', 'optimizador-pro' ) . '</button></p>';
		} else {
			$errs = OPRO_JsErrors::all();
			if ( ! $errs ) {
				echo $ok( __( 'Activo. Todavía no se registró ningún error.', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Error', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'De quién es', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Veces', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
				foreach ( array_slice( $errs, 0, 20 ) as $e ) {
					echo '<tr><td><code>' . esc_html( $e['msg'] ) . '</code>';
					echo '<br><span class="opro-muted">' . esc_html( implode( ', ', array_filter( $e['pages'] ) ) ) . ' · ' . esc_html( implode( ', ', array_keys( (array) $e['dev'] ) ) ) . ' · ' . esc_html( self::dt( $e['last'] ) ) . '</span>';
					if ( $e['after'] ) {
						/* translators: %s: change */
						echo '<br><span class="opro-badge badge-warn">' . esc_html( sprintf( __( 'Empezó después de: %s', 'optimizador-pro' ), $e['after'] ) ) . '</span>';
					}
					if ( $e['hint'] ) {
						echo '<br>' . esc_html( $e['hint'] );
					}
					echo '</td><td>' . esc_html( $e['culprit'] ) . ( $e['src'] ? '<br><span class="opro-muted" style="word-break:break-all">' . esc_html( preg_replace( '#^https?://[^/]+#', '', $e['src'] ) ) . ( $e['line'] ? ':' . (int) $e['line'] : '' ) . '</span>' : '' ) . '</td><td>' . (int) $e['count'] . '</td></tr>';
				}
				echo '</tbody></table>';
				echo '<p>' . self::as_btn( 'jserr_clear', __( 'Borrar el registro', 'optimizador-pro' ), '', __( '¿Borrar todos los errores registrados?', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
		echo '</div>';

		// 14. Scripts externos pesados.
		$heavy = get_transient( 'opro_heavy3p' );
		echo '<div class="opro-card" id="opro-as-3p"><h2>' . esc_html__( 'Scripts externos pesados', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Chats, píxeles, mapas y widgets de otros sitios que cargan apenas se abre la página. Retrasarlos (hasta que el visitante toca o mueve el mouse) es lo que más sube PageSpeed en celular.', 'optimizador-pro' ) . '</p>';
		if ( is_array( $heavy ) ) {
			if ( ! $heavy ) {
				echo $ok( __( 'No hay scripts externos de más de 50 KB cargando de entrada.', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Script', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Peso', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
				foreach ( $heavy as $h ) {
					echo '<tr><td><strong>' . esc_html( $h['host'] ) . '</strong><br><span class="opro-muted" style="word-break:break-all">' . esc_html( $h['url'] ) . '</span></td><td>' . esc_html( size_format( $h['bytes'] ) ) . '</td><td>' . self::as_btn( 'delay_script', __( 'Retrasar', 'optimizador-pro' ), $h['pattern'], '', true ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '</tbody></table>';
				echo '<p class="opro-muted">' . esc_html__( 'Ojo: no retrases algo que se tiene que ver apenas abre la página (un slider o un mapa arriba de todo). Si después algo no aparece, sacá esa línea de la lista de retraso en Optimizaciones → ajustes avanzados.', 'optimizador-pro' ) . '</p>';
			}
		}
		echo '<p>' . self::as_btn( 'heavy3p', is_array( $heavy ) ? __( 'Volver a analizar', 'optimizador-pro' ) : __( 'Analizar scripts externos', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';

		// 15. Sitemap duplicado.
		$sm = OPRO_Assist::sitemap_check();
		if ( $sm ) {
			echo '<div class="opro-card" id="opro-as-sitemap"><h2>' . esc_html__( 'Dos sitemaps distintos', 'optimizador-pro' ) . '</h2>';
			/* translators: 1: urls, 2: official */
			echo '<p>' . esc_html( sprintf( __( '/sitemap.xml muestra otro sitemap (%1$d direcciones) distinto del oficial (%2$s). Google puede leer los dos y quedarse con páginas viejas.', 'optimizador-pro' ), $sm['urls'], $sm['official'] ) ) . '</p>';
			if ( ! $sm['sources'] ) {
				echo '<p class="opro-muted">' . esc_html__( 'No se encontró quién lo genera: puede venir del hosting o de un plugin. Buscá "sitemap" en el buscador de código de arriba.', 'optimizador-pro' ) . '</p>';
			}
			foreach ( $sm['sources'] as $src ) {
				echo '<p><strong>' . esc_html( $src['title'] ) . '</strong> <span class="opro-muted">(' . esc_html( $src['where'] ) . ')</span> ';
				if ( 'file' === $src['kind'] ) {
					echo self::as_btn( 'sitemap_fix', __( 'Dejar solo el oficial', 'optimizador-pro' ), 'file', __( 'Se renombra sitemap.xml a sitemap.xml.bak y /sitemap.xml pasa a llevar al sitemap oficial. ¿Continuar?', 'optimizador-pro' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} elseif ( 'fn' === $src['kind'] ) {
					echo self::as_btn( 'sitemap_fix', __( 'Dejar solo el oficial', 'optimizador-pro' ), 'fn:' . $src['id'], __( 'Se desactiva esa función (queda guardada como .off) y /sitemap.xml pasa a llevar al sitemap oficial. ¿Continuar?', 'optimizador-pro' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} elseif ( ! empty( $src['url'] ) ) {
					echo '<a class="button button-small" target="_blank" rel="noopener" href="' . esc_url( $src['url'] ) . '">' . esc_html__( 'Abrir', 'optimizador-pro' ) . '</a>';
				}
				echo '</p>';
			}
			echo '</div>';
		}

		// 16. PageSpeed con historial.
		$hist = OPRO_Assist::psi_history();
		echo '<div class="opro-card" id="opro-as-psi"><h2>' . esc_html__( 'PageSpeed a lo largo del tiempo', 'optimizador-pro' ) . '</h2>';
		if ( $hist ) {
			$lastp = end( $hist );
			/* translators: 1: mobile, 2: desktop, 3: date */
			echo '<p>' . esc_html( sprintf( __( 'Última medición: celular %1$s · computadora %2$s (%3$s).', 'optimizador-pro' ), null === $lastp['m'] ? '—' : $lastp['m'], null === $lastp['d'] ? '—' : $lastp['d'], self::dt( $lastp['time'] ) ) ) . '</p>';
			echo OPRO_Assist::psi_chart( $hist ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo '<p class="opro-muted">' . esc_html__( 'Todavía no hay mediciones guardadas.', 'optimizador-pro' ) . '</p>';
		}
		if ( OPRO_Settings::get( 'psi_key' ) ) {
			echo $ok( __( 'Con clave de API: el vigilante mide cada semana y te avisa si el puntaje baja 10 puntos o más, con la lista de lo que cambió en el medio.', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo '<p class="opro-muted">' . esc_html__( 'Para que se mida solo cada semana, cargá una clave gratuita de la API de PageSpeed en Ajustes (Google Cloud → APIs → "PageSpeed Insights API" → Credenciales → Crear clave). Sin clave, Google limita mucho las consultas.', 'optimizador-pro' ) . ' <a href="' . esc_url( add_query_arg( 'tab', 'ajustes', $base ) ) . '">' . esc_html__( 'Ir a Ajustes', 'optimizador-pro' ) . '</a></p>';
		}
		echo '<p>' . self::as_btn( 'psi', __( 'Medir ahora', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';

		// 18. Direcciones de otro dominio.
		$fu = get_transient( 'opro_foreign_urls' );
		echo '<div class="opro-card" id="opro-as-urls"><h2>' . esc_html__( 'Direcciones de otro dominio', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Cuando un sitio se arma en un dominio de pruebas y después se muda, muchas veces quedan imágenes, fuentes o CSS cargándose desde el dominio viejo (o por http). Es más lento, puede dar "contenido mixto" y si el dominio viejo se da de baja, se rompe el diseño.', 'optimizador-pro' ) . '</p>';
		if ( is_array( $fu ) ) {
			if ( ! $fu ) {
				echo $ok( __( 'Todo apunta al dominio actual.', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Dirección vieja', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Dónde', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
				foreach ( $fu as $from => $info ) {
					/* translators: %d: n */
					echo '<tr><td><code style="word-break:break-all">' . esc_html( $from ) . '</code><br><span class="opro-muted">' . esc_html( sprintf( _n( '%d vez', '%d veces', $info['count'], 'optimizador-pro' ), $info['count'] ) ) . ( $info['http'] ? ' · ' . esc_html__( 'tu dominio por http', 'optimizador-pro' ) : '' ) . '</span></td><td class="opro-muted">' . esc_html( implode( ', ', $info['where'] ) ) . '</td><td>' . self::as_btn( 'url_fix', __( 'Reemplazar por la actual', 'optimizador-pro' ), $from, __( 'Se reemplaza esta dirección por la del sitio en Elementor, en el contenido y en las fuentes locales, y se regenera el CSS. Hacé antes una copia de seguridad de la base de datos (Protección → Copias). ¿Continuar?', 'optimizador-pro' ), true ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '</tbody></table>';
			}
		}
		echo '<p>' . self::as_btn( 'url_scan', is_array( $fu ) ? __( 'Buscar de nuevo', 'optimizador-pro' ) : __( 'Buscar direcciones viejas', 'optimizador-pro' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		// 17. Autorreparación del diseño.
		echo '<div class="opro-card" id="opro-as-heal"><h2>' . esc_html__( 'Autorreparación del diseño', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Si el sitio "se rompe" solo cada tanto y vuelve a andar cuando entrás al panel, casi siempre es la caché: sigue entregando páginas que piden CSS de Elementor o archivos combinados que ya se borraron (por una actualización automática o una limpieza de la caché). Esto lo detecta y lo arregla solo.', 'optimizador-pro' ) . '</p>';
		if ( OPRO_Settings::on( 'self_heal' ) ) {
			$hl = (int) get_option( 'opro_selfheal_last', 0 );
			$ho = (int) get_option( 'opro_selfheal_ok', 0 );
			/* translators: 1: last check, 2: last ok */
			echo $ok( sprintf( __( 'Activa: revisa cada hora y después de cada actualización. Última revisión: %1$s. Último resultado bien: %2$s.', 'optimizador-pro' ), $hl ? self::dt( $hl ) : __( 'todavía no', 'optimizador-pro' ), $ho ? self::dt( $ho ) : '—' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo '<p><button type="button" class="button button-primary button-small opro-fix-btn" data-fix="self_heal">' . esc_html__( 'Activar la autorreparación', 'optimizador-pro' ) . '</button></p>';
		}
		echo '<p>' . self::as_btn( 'heal_run', __( 'Revisar ahora', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$hlog = OPRO_Selfheal::log();
		if ( $hlog ) {
			echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Cuándo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Qué pasó', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Resultado', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $hlog, 0, 15 ) as $e ) {
				$files = array();
				foreach ( $e['broken'] as $urls ) {
					foreach ( $urls as $u ) {
						$files[] = preg_replace( '#^https?://[^/]+#', '', preg_replace( '/\?.*$/', '', $u ) );
					}
				}
				$files = array_values( array_unique( $files ) );
				/* translators: %d: count */
				echo '<tr><td>' . esc_html( self::dt( $e['time'] ) ) . '</td><td>' . esc_html( $e['cause'] ) . '<br><span class="opro-muted" style="word-break:break-all">' . esc_html( sprintf( _n( '%d archivo faltante', '%d archivos faltantes', count( $files ), 'optimizador-pro' ), count( $files ) ) . ': ' . implode( ', ', array_slice( $files, 0, 4 ) ) . ( count( $files ) > 4 ? '…' : '' ) ) . '</span></td><td>' . ( $e['healed'] ? '<span class="opro-badge badge-ok">' . esc_html__( 'Reparado', 'optimizador-pro' ) . '</span>' : '<span class="opro-badge badge-fail">' . esc_html__( 'Sigue roto', 'optimizador-pro' ) . '</span>' ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( count( $hlog ) >= 3 ) {
				$recent = array_filter(
					$hlog,
					function ( $e ) {
						return $e['time'] > time() - 30 * DAY_IN_SECONDS;
					}
				);
				if ( count( $recent ) >= 3 ) {
					echo '<p class="opro-warning-text">' . esc_html__( 'Pasa seguido. Para evitarlo de raíz: en LiteSpeed Cache → Purgar, activá "Vaciar todo al actualizar"; en Optimización de página desactivá "CSS Combine"; y no uses dos cachés de página a la vez.', 'optimizador-pro' ) . '</p>';
				}
			}
		}
		$ign = array_keys(
			array_filter(
				OPRO_Selfheal::ignored(),
				function ( $v ) {
					return $v['n'] >= 2;
				}
			)
		);
		if ( $ign ) {
			echo '<p class="opro-muted">' . esc_html__( 'Archivos que faltan de verdad (no es la caché; no se vacía la caché por ellos). Buscalos en "¿De dónde sale esto?" y corregí o borrá la referencia:', 'optimizador-pro' ) . ' <code>' . esc_html( implode( ', ', array_map( function ( $u ) { return preg_replace( '#^https?://[^/]+#', '', $u ); }, array_slice( $ign, -5 ) ) ) ) . '</code> ' . self::as_btn( 'heal_reset', __( 'Volver a revisarlos', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';

		// 12. Vigilante.
		$last = get_option( 'opro_watchdog_last', array() );
		echo '<div class="opro-card" id="opro-as-watch"><h2>' . esc_html__( 'Vigilante semanal', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Una vez por semana corre la auditoría y te manda un email (a la dirección de administración del sitio) solo si aparece algo nuevo.', 'optimizador-pro' ) . '</p>';
		if ( OPRO_Settings::on( 'watchdog' ) ) {
			$next = wp_next_scheduled( 'opro_watchdog' );
			/* translators: %s: date */
			echo $ok( sprintf( __( 'Activo. Próxima revisión: %s.', 'optimizador-pro' ), $next ? self::dt( $next ) : __( 'en las próximas horas', 'optimizador-pro' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo '<p><button type="button" class="button button-primary button-small opro-fix-btn" data-fix="watchdog">' . esc_html__( 'Activar el vigilante', 'optimizador-pro' ) . '</button></p>';
		}
		echo '<p>' . self::as_btn( 'watchdog', __( 'Probar ahora (sin mandar email)', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( ! empty( $last['time'] ) ) {
			/* translators: %s: date */
			echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Última revisión: %s.', 'optimizador-pro' ), self::dt( $last['time'] ) ) ) . ' ' . ( $last['found'] ? esc_html( implode( ' · ', array_slice( $last['found'], 0, 5 ) ) ) : esc_html__( 'No había nada nuevo.', 'optimizador-pro' ) ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * AJAX: redirecciones.
	 */
	public static function ajax_redirects() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		$arg    = isset( $_POST['arg'] ) ? sanitize_text_field( wp_unslash( $_POST['arg'] ) ) : '';
		switch ( $action ) {
			case 'opro_red_del':
				$r = OPRO_Redirects::delete( $arg );
				break;
			case 'opro_404_ign':
				$r = OPRO_Redirects::forget_404( $arg );
				break;
			case 'opro_sug_ign':
				OPRO_Redirects::forget_suggest( $arg );
				$r = true;
				break;
			default:
				$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
				if ( 'import' === $op ) {
					$r = OPRO_Redirects::import_redirection();
				} else {
					$from = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
					$to   = isset( $_POST['to'] ) ? esc_url_raw( wp_unslash( $_POST['to'] ) ) : '';
					if ( isset( $_POST['to'] ) && '' === $to ) {
						// Ruta relativa ("/contactanos/").
						$to = '/' . ltrim( sanitize_text_field( wp_unslash( $_POST['to'] ) ), '/' );
						$to = '/' === $to ? '' : $to;
					}
					$code = isset( $_POST['code'] ) ? absint( $_POST['code'] ) : 301;
					$r    = OPRO_Redirects::add( $from, $to, $code );
					$r    = is_wp_error( $r ) ? $r : array( 'id' => $r );
				}
		}
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success( is_array( $r ) ? $r : array() );
	}

	/**
	 * Pestaña Redirecciones.
	 */
	private static function render_redirects() {
		$all  = OPRO_Redirects::all();
		$log  = OPRO_Redirects::log();
		$sug  = OPRO_Redirects::suggestions();
		$imp  = OPRO_Redirects::redirection_items();
		$home = untrailingslashit( home_url() );
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Redirecciones', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Cuando una página cambia de dirección o se borra, los enlaces viejos (en Google, en redes o guardados) llevan a un error 404. Una redirección 301 manda a la página nueva y conserva el posicionamiento. Reemplaza al plugin Redirection en lo básico.', 'optimizador-pro' ) . '</p>';
		echo '<p class="opro-muted">' . esc_html__( 'Automático: si cambiás la dirección de una página publicada, la redirección se crea sola. Si despublicás o borrás una página, aparece abajo como sugerencia.', 'optimizador-pro' ) . '</p></div></div>';

		if ( defined( 'REDIRECTION_VERSION' ) ) {
			echo '<p class="opro-warning">' . esc_html__( 'El plugin Redirection está activo. Importá sus redirecciones acá, comprobá que funcionen y después desactivalo: si quedan los dos, el que actúa primero es Redirection.', 'optimizador-pro' ) . '</p>';
		}
		if ( $imp ) {
			/* translators: %d: count */
			echo '<p><button type="button" class="button" id="opro-red-import">' . esc_html( sprintf( __( 'Importar %d redirecciones del plugin Redirection', 'optimizador-pro' ), count( $imp ) ) ) . '</button> <span class="opro-muted">' . esc_html__( 'Solo las simples (sin expresiones regulares).', 'optimizador-pro' ) . '</span></p>';
		}

		// Sugerencias.
		if ( $sug ) {
			echo '<div class="opro-card" id="opro-red-sug"><h2>' . esc_html__( 'Páginas que dejaron de estar publicadas', 'optimizador-pro' ) . '</h2><p class="opro-muted">' . esc_html__( 'Su dirección ahora da error 404. Elegí a qué página mandar a quien llegue por un enlace viejo.', 'optimizador-pro' ) . '</p>';
			echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Dirección vieja', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Redirigir a', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $sug as $path => $s ) {
				echo '<tr><td><code>' . esc_html( $path ) . '</code><br><span class="opro-muted">' . esc_html( $s['title'] ) . '</span></td><td><input type="text" class="regular-text opro-red-to" placeholder="/contactanos/" /></td><td class="opro-actions"><button type="button" class="button button-primary button-small opro-red-quick" data-from="' . esc_attr( $path ) . '">' . esc_html__( 'Redirigir', 'optimizador-pro' ) . '</button> <button type="button" class="button button-small opro-sug-ign" data-path="' . esc_attr( $path ) . '">' . esc_html__( 'Descartar', 'optimizador-pro' ) . '</button></td></tr>';
			}
			echo '</tbody></table></div>';
		}

		// Agregar.
		echo '<div class="opro-card" id="opro-red-add"><h2>' . esc_html__( 'Agregar una redirección', 'optimizador-pro' ) . '</h2>';
		echo '<div class="opro-red-form"><label>' . esc_html__( 'Desde (dirección vieja)', 'optimizador-pro' ) . '<br><input type="text" id="opro-red-from" class="regular-text" placeholder="/contacto/" /></label>';
		echo '<label>' . esc_html__( 'Hacia (dirección nueva)', 'optimizador-pro' ) . '<br><input type="text" id="opro-red-to" class="regular-text" placeholder="/contactanos/" /></label>';
		echo '<label>' . esc_html__( 'Tipo', 'optimizador-pro' ) . '<br><select id="opro-red-code"><option value="301">' . esc_html__( '301 – Permanente (recomendado)', 'optimizador-pro' ) . '</option><option value="302">' . esc_html__( '302 – Temporal', 'optimizador-pro' ) . '</option><option value="410">' . esc_html__( '410 – Eliminada (sin destino)', 'optimizador-pro' ) . '</option></select></label>';
		echo '<button type="button" class="button button-primary" id="opro-red-save">' . esc_html__( 'Agregar', 'optimizador-pro' ) . '</button></div>';
		/* translators: %s: site url */
		echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Podés pegar la dirección completa o solo la parte después de %s. Comodín: "/blog/*" → "/novedades/*" redirige todas las direcciones que empiezan con /blog/ conservando el resto.', 'optimizador-pro' ), $home ) ) . '</p></div>';

		// Lista.
		echo '<div class="opro-card" id="opro-red-list"><h2>' . esc_html__( 'Redirecciones activas', 'optimizador-pro' ) . '</h2>';
		if ( ! $all ) {
			echo '<p class="opro-muted">' . esc_html__( 'Todavía no hay redirecciones.', 'optimizador-pro' ) . '</p>';
		} else {
			echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Desde', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Hacia', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Tipo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Usos', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $all as $id => $r ) {
				$to = 410 === (int) $r['code'] ? '—' : $r['to'];
				echo '<tr><td><a href="' . esc_url( $home . strtok( $r['from'], '*' ) ) . '" target="_blank" rel="noopener"><code>' . esc_html( $r['from'] ) . '</code></a>' . ( $r['auto'] ? '<br><span class="opro-muted">' . esc_html( $r['auto'] ) . '</span>' : '' ) . '</td><td><code>' . esc_html( $to ) . '</code></td><td>' . esc_html( $r['code'] ) . '</td><td>' . esc_html( (int) $r['hits'] ) . ( $r['last'] ? '<br><span class="opro-muted">' . esc_html( self::dt( $r['last'] ) ) . '</span>' : '' ) . '</td><td class="opro-actions"><button type="button" class="button button-small opro-red-del" data-id="' . esc_attr( $id ) . '">' . esc_html__( 'Borrar', 'optimizador-pro' ) . '</button></td></tr>';
			}
			echo '</tbody></table><p class="opro-muted">' . esc_html__( '"Usos" se cuenta como máximo una vez por minuto, para no cargar la base de datos.', 'optimizador-pro' ) . '</p>';
		}
		echo '</div>';

		// 404.
		echo '<div class="opro-card" id="opro-404"><h2>' . esc_html__( 'Direcciones que dan error 404', 'optimizador-pro' ) . '</h2><p class="opro-muted">' . esc_html__( 'Lo que piden tus visitantes y no existe (sin contar los escaneos de bots a archivos .php y similares). Las más visitadas primero: redirigilas a la página que corresponda.', 'optimizador-pro' ) . '</p>';
		if ( ! $log ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Sin errores 404 registrados por ahora.', 'optimizador-pro' ) . '</p>';
		} else {
			echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Dirección', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Visitas', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Última', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Desde dónde llegaron', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( array_slice( $log, 0, 100, true ) as $path => $l ) {
				echo '<tr><td><code>' . esc_html( $path ) . '</code></td><td>' . esc_html( (int) $l['count'] ) . '</td><td>' . esc_html( self::dt( $l['last'] ) ) . '</td><td class="opro-muted">' . esc_html( $l['ref'] ? wp_parse_url( $l['ref'], PHP_URL_HOST ) . wp_parse_url( $l['ref'], PHP_URL_PATH ) : '—' ) . '</td><td class="opro-actions"><button type="button" class="button button-small opro-red-fill" data-from="' . esc_attr( $path ) . '">' . esc_html__( 'Redirigir…', 'optimizador-pro' ) . '</button> <button type="button" class="button button-small opro-404-ign" data-path="' . esc_attr( $path ) . '">' . esc_html__( 'Ignorar', 'optimizador-pro' ) . '</button></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/**
	 * Bloque "Imágenes en WebP" (dentro de Optimizaciones → Imágenes).
	 */
	private static function render_webp() {
		$s     = OPRO_WebP::state();
		$total = OPRO_WebP::count();
		echo '<div class="opro-webp" id="opro-webp"><h3>' . esc_html__( 'Pasar todas las imágenes a WebP', 'optimizador-pro' ) . '</h3>';
		if ( ! OPRO_WebP::supported() ) {
			echo '<p class="opro-warning">' . esc_html__( 'Tu servidor no puede generar WebP (falta soporte en GD o Imagick). Pedile al hosting que active WebP en PHP y volvé a esta pantalla.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		echo '<p class="opro-muted">' . esc_html__( 'Crea una copia WebP al lado de cada imagen de la biblioteca (todos los tamaños) sin borrar ni cambiar los originales, y hace que el sitio entregue la WebP. También funciona con los fondos de Elementor. Las imágenes que subas después se convierten solas. Se puede deshacer.', 'optimizador-pro' ) . '</p>';
		$saved = $s['orig'] > 0 ? round( 100 - ( $s['webp'] * 100 / $s['orig'] ) ) : 0;
		echo '<div class="opro-stats">';
		echo '<div class="opro-stat"><span>' . esc_html__( 'Imágenes en la biblioteca', 'optimizador-pro' ) . '</span><strong>' . esc_html( $total ) . '</strong></div>';
		/* translators: 1: done, 2: total */
		echo '<div class="opro-stat"><span>' . esc_html__( 'Revisadas', 'optimizador-pro' ) . '</span><strong>' . esc_html( sprintf( __( '%1$d de %2$d', 'optimizador-pro' ), min( $s['done'], $total ), $total ) ) . '</strong></div>';
		echo '<div class="opro-stat"><span>' . esc_html__( 'Archivos en WebP', 'optimizador-pro' ) . '</span><strong>' . esc_html( $s['files'] ) . '</strong></div>';
		/* translators: 1: percent, 2: size */
		echo '<div class="opro-stat"><span>' . esc_html__( 'Ahorro', 'optimizador-pro' ) . '</span><strong>' . ( $s['orig'] ? esc_html( sprintf( __( '%1$d%% (%2$s menos)', 'optimizador-pro' ), $saved, self::sz( $s['orig'] - $s['webp'] ) ) ) : '—' ) . '</strong></div>';
		echo '</div>';
		if ( $s['skipped'] || $s['errors'] ) {
			/* translators: 1: skipped, 2: errors */
			echo '<p class="opro-muted">' . esc_html( sprintf( __( '%1$d archivos quedaron en su formato original porque en WebP pesaban más o eran demasiado grandes; %2$d no se pudieron leer.', 'optimizador-pro' ), $s['skipped'], $s['errors'] ) ) . '</p>';
		}
		if ( 'server' === $s['mode'] ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Activo: el servidor entrega la WebP a los navegadores que la aceptan (todos los actuales). Las direcciones de las imágenes no cambian.', 'optimizador-pro' ) . '</p>';
		} elseif ( 'html' === $s['mode'] ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Activo: tu servidor no acepta reglas .htaccess (por ejemplo Nginx), así que las imágenes de las páginas se cambian a WebP en el HTML. Los fondos que están dentro de archivos CSS siguen en su formato original.', 'optimizador-pro' ) . '</p>';
		}
		echo '<p class="opro-actions">';
		$pending = $s['done'] < $total && ! $s['finished'];
		if ( $pending ) {
			echo '<button type="button" class="button button-primary" id="opro-webp-run">' . ( $s['done'] ? esc_html__( 'Continuar la conversión', 'optimizador-pro' ) : esc_html__( 'Convertir todas a WebP', 'optimizador-pro' ) ) . '</button> ';
		} else {
			echo '<button type="button" class="button" id="opro-webp-run" data-restart="1">' . esc_html__( 'Volver a revisar la biblioteca', 'optimizador-pro' ) . '</button> ';
		}
		if ( ! $s['mode'] && $s['files'] ) {
			echo '<button type="button" class="button button-primary" id="opro-webp-enable">' . esc_html__( 'Empezar a usar las WebP', 'optimizador-pro' ) . '</button> ';
		}
		if ( $s['mode'] ) {
			echo '<button type="button" class="button" id="opro-webp-disable">' . esc_html__( 'Pausar (usar los originales)', 'optimizador-pro' ) . '</button> ';
		}
		if ( $s['files'] ) {
			echo '<button type="button" class="button-link opro-danger-text" id="opro-webp-purge">' . esc_html__( 'Volver a los originales y borrar las WebP', 'optimizador-pro' ) . '</button>';
		}
		echo '</p>';
		if ( ! did_action( 'opro_progress_printed' ) ) {
			echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';
		}
		echo '</div>';
		self::render_avif();
	}

	/**
	 * Bloque "AVIF" (v2.11).
	 */
	private static function render_avif() {
		$s = OPRO_AVIF::state();
		echo '<div class="opro-webp" id="opro-avif"><h3>' . esc_html__( 'Sumar AVIF (más liviana que WebP)', 'optimizador-pro' ) . '</h3>';
		echo '<p class="opro-muted">' . esc_html__( 'Crea además una copia AVIF de cada imagen cuando pesa menos que la WebP. El servidor le da a cada navegador la mejor que entienda: AVIF, si no WebP, si no la original. Convertir tarda bastante más que en WebP: dejá la pestaña abierta o seguí otro día, retoma donde quedó.', 'optimizador-pro' ) . '</p>';
		$no = OPRO_AVIF::why_not();
		if ( '' !== $no && ! $s['on'] ) {
			echo '<p class="opro-warning">' . esc_html( $no ) . '</p></div>';
			return;
		}
		if ( $s['done'] ) {
			$pct = $s['base'] ? round( 100 - $s['avif'] * 100 / $s['base'] ) : 0;
			/* translators: 1: done, 2: total, 3: files, 4: percent */
			echo '<p>' . esc_html( sprintf( __( '%1$d de %2$d imágenes revisadas · %3$d archivos en AVIF · %4$d%% menos que en WebP', 'optimizador-pro' ), min( $s['done'], $s['total'] ), $s['total'], $s['files'], $pct ) ) . '</p>';
		}
		if ( $s['on'] ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Activo: el servidor entrega AVIF a los navegadores que la aceptan.', 'optimizador-pro' ) . '</p>';
		}
		echo '<p class="opro-actions"><button type="button" class="button' . ( $s['on'] ? '' : ' button-primary' ) . ' opro-loop" data-start="avif_start" data-op="avif_step">' . esc_html( $s['finished'] ? __( 'Volver a revisar la biblioteca', 'optimizador-pro' ) : ( $s['done'] ? __( 'Continuar la conversión', 'optimizador-pro' ) : __( 'Crear las AVIF', 'optimizador-pro' ) ) ) . '</button> ';
		if ( $s['on'] ) {
			echo '<button type="button" class="button opro-as-op" data-op="avif_off">' . esc_html__( 'Pausar (usar WebP)', 'optimizador-pro' ) . '</button> ';
		} elseif ( $s['finished'] && $s['files'] ) {
			echo '<button type="button" class="button button-primary opro-as-op" data-op="avif_on">' . esc_html__( 'Usar las AVIF', 'optimizador-pro' ) . '</button> ';
		}
		if ( $s['files'] ) {
			echo '<button type="button" class="button-link opro-danger-text opro-loop" data-start="avif_purge" data-op="avif_purge_step" data-confirm="' . esc_attr__( '¿Borrar todas las copias AVIF? Las originales y las WebP quedan.', 'optimizador-pro' ) . '">' . esc_html__( 'Borrar las AVIF', 'optimizador-pro' ) . '</button>';
		}
		echo '</p></div>';
	}

	/**
	 * Tarjeta: widgets de Elementor por plugin.
	 */
	private static function render_widgets() {
		if ( ! OPRO_Widgets::available() ) {
			return;
		}
		$w = OPRO_Widgets::saved();
		echo '<div class="opro-card" id="opro-widgets"><h2>' . esc_html__( 'Widgets de Elementor: qué addon usás de verdad', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Revisa todas las páginas, entradas y plantillas (encabezado, pie, popups) y cuenta qué widgets usás de cada plugin. Un addon del que usás pocos widgets se puede reemplazar por widgets de Elementor; uno del que no usás ninguno es candidato a desactivarse.', 'optimizador-pro' ) . '</p>';
		echo '<p><button type="button" class="button button-primary" id="opro-widgets-run">' . ( $w ? esc_html__( 'Volver a revisar los widgets', 'optimizador-pro' ) : esc_html__( 'Revisar los widgets', 'optimizador-pro' ) ) . '</button>';
		if ( $w ) {
			/* translators: 1: date, 2: count */
			echo ' <span class="opro-muted">' . esc_html( sprintf( __( 'Última revisión: %1$s · %2$d páginas y plantillas', 'optimizador-pro' ), self::dt( $w['time'] ), (int) $w['scanned'] ) ) . '</span>';
		}
		echo '</p>';
		if ( $w ) {
			echo '<table class="opro-suggest opro-widgets-table"><thead><tr><th>' . esc_html__( 'Plugin', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Widgets usados', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Dónde', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			$core = array( 'elementor', 'elementor-pro', 'pro-elements', 'theme', 'wordpress' );
			foreach ( $w['plugins'] as $p ) {
				if ( ! $p['uses'] && ! $p['active'] ) {
					continue;
				}
				$is_core = in_array( $p['slug'], $core, true );
				echo '<tr><td><strong>' . esc_html( $p['name'] ) . '</strong>';
				if ( ! $is_core ) {
					if ( ! $p['uses'] ) {
						echo '<br><span class="opro-badge badge-ok">' . esc_html__( 'No usás ningún widget', 'optimizador-pro' ) . '</span> <span class="opro-muted">' . esc_html__( 'Probá desactivarlo y revisá el sitio: si algo cambia, es porque aporta otra función (encabezado, efectos, formularios).', 'optimizador-pro' ) . '</span>';
					} elseif ( count( $p['widgets'] ) <= 3 && 'unknown' !== $p['slug'] ) {
						echo '<br><span class="opro-badge badge-warn">' . esc_html__( 'Pocos widgets', 'optimizador-pro' ) . '</span> <span class="opro-muted">' . esc_html__( 'Si reemplazás estos widgets por los de Elementor, podés quitar el plugin entero.', 'optimizador-pro' ) . '</span>';
					}
					if ( 'unknown' === $p['slug'] ) {
						echo '<br><span class="opro-muted">' . esc_html__( 'Están en tus páginas pero ningún plugin activo los dibuja: no se ven en el sitio. Borralos de esas páginas.', 'optimizador-pro' ) . '</span>';
					}
				}
				/* translators: %d: count */
				echo '<br><span class="opro-muted">' . esc_html( sprintf( _n( '%d widget registrado', '%d widgets registrados', (int) $p['registered'], 'optimizador-pro' ), (int) $p['registered'] ) ) . '</span></td><td>';
				if ( $p['widgets'] ) {
					$list = array();
					foreach ( array_slice( $p['widgets'], 0, 12, true ) as $wd ) {
						/* translators: 1: widget, 2: uses, 3: pages */
						$list[] = sprintf( __( '%1$s (%2$d en %3$d)', 'optimizador-pro' ), $wd['title'], $wd['count'], $wd['npages'] );
					}
					echo esc_html( implode( ' · ', $list ) );
				} else {
					echo '—';
				}
				echo '</td><td class="opro-muted">' . esc_html( $p['pages'] ? implode( ', ', array_slice( $p['pages'], 0, 6 ) ) . ( $p['npages'] > 6 ? ' …' : '' ) : '—' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/**
	 * Pestaña Peso.
	 */
	private static function render_weight() {
		$w = OPRO_Weight::saved();
		?>
		<div class="opro-hero">
			<div>
				<h2><?php esc_html_e( 'Peso de plugins, tema y códigos', 'optimizador-pro' ); ?></h2>
				<p><?php esc_html_e( 'Analiza el inicio y las páginas principales y muestra cuánto CSS y JavaScript carga cada plugin, en qué páginas, y si se carga donde no se usa. Así sabés cuál hace más lento el sitio.', 'optimizador-pro' ); ?></p>
				<?php if ( $w ) : ?>
					<p class="opro-muted">
						<?php
						/* translators: 1: date, 2: pages */
						printf( esc_html__( 'Último análisis: %1$s · %2$d páginas', 'optimizador-pro' ), esc_html( self::dt( $w['time'] ) ), (int) $w['analyzed'] );
						?>
					</p>
				<?php endif; ?>
			</div>
			<div class="opro-hero-actions">
				<button type="button" class="button button-primary button-hero" id="opro-weight-run"><?php echo $w ? esc_html__( 'Volver a analizar', 'optimizador-pro' ) : esc_html__( 'Analizar el peso', 'optimizador-pro' ); ?></button>
			</div>
		</div>
		<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>
		<?php
		if ( ! $w ) {
			echo '<div class="opro-empty"><p>' . esc_html__( 'Todavía no se analizó el peso. Tarda entre 30 segundos y 2 minutos.', 'optimizador-pro' ) . '</p></div>';
			self::render_widgets();
			return;
		}
		$max   = 1;
		foreach ( $w['owners'] as $o ) {
			$max = max( $max, $o['gz'] );
		}
		$total = max( 1, $w['total']['gz'] );
		echo '<div class="opro-stats">';
		echo '<div class="opro-stat"><span>' . esc_html__( 'Total transferido (aprox., comprimido)', 'optimizador-pro' ) . '</span><strong>' . esc_html( self::sz( $w['total']['gz'] ) ) . '</strong></div>';
		echo '<div class="opro-stat"><span>' . esc_html__( 'Total sin comprimir', 'optimizador-pro' ) . '</span><strong>' . esc_html( self::sz( $w['total']['bytes'] ) ) . '</strong></div>';
		echo '<div class="opro-stat"><span>' . esc_html__( 'Orígenes que cargan algo', 'optimizador-pro' ) . '</span><strong>' . esc_html( count( $w['owners'] ) ) . '</strong></div>';
		echo '<div class="opro-stat"><span>' . esc_html__( 'Plugins que no cargan nada', 'optimizador-pro' ) . '</span><strong>' . esc_html( count( $w['silent'] ) ) . '</strong></div>';
		echo '</div>';

		echo '<div class="opro-card" id="opro-weight-rank"><h2>' . esc_html__( 'Ranking: qué pesa más', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Ordenado por lo que descarga el visitante (comprimido). Los archivos se cuentan una vez aunque estén en varias páginas.', 'optimizador-pro' ) . '</p>';
		echo '<table class="opro-suggest opro-weight-table"><thead><tr><th>' . esc_html__( 'Origen', 'optimizador-pro' ) . '</th><th class="opro-wcol">' . esc_html__( 'Peso', 'optimizador-pro' ) . '</th><th>CSS</th><th>JS</th><th>' . esc_html__( 'En línea', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Páginas', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
		$n_pages = max( 1, (int) $w['analyzed'] );
		foreach ( $w['owners'] as $o ) {
			$pct  = round( $o['gz'] * 100 / $total );
			$bar  = max( 2, round( $o['gz'] * 100 / $max ) );
			$cls  = $pct >= 20 ? 'bad' : ( $pct >= 8 ? 'mid' : 'good' );
			$size = $o['gz'] ? self::sz( $o['gz'] ) : ( $o['nosize'] ? __( 'sin dato', 'optimizador-pro' ) : '—' );
			echo '<tr><td><strong>' . esc_html( $o['label'] ) . '</strong>';
			if ( $o['unused'] ) {
				/* translators: %s: pages */
				echo '<br><span class="opro-warning-text">' . esc_html( sprintf( __( 'Se carga sin usarse en: %s', 'optimizador-pro' ), implode( ', ', $o['unused'] ) ) ) . '</span>';
			}
			if ( $o['advice'] && ( $pct >= 5 || $o['unused'] ) ) {
				echo '<br><span class="opro-muted">' . esc_html( $o['advice'] ) . '</span>';
			}
			$wsum = 0 === strpos( $o['owner'] ?? '', 'plugin:' ) ? OPRO_Widgets::summary( sanitize_key( substr( $o['owner'], 7 ) ) ) : '';
			if ( $wsum ) {
				echo '<br><span class="opro-muted"><a href="#opro-widgets">' . esc_html( $wsum ) . '</a></span>';
			}
			echo '</td><td class="opro-wcol"><div class="opro-wbar"><span class="opro-wbar-fill ' . esc_attr( $cls ) . '" style="width:' . esc_attr( $bar ) . '%"></span></div><span>' . esc_html( $size ) . ' · ' . esc_html( $pct ) . '%</span></td>';
			echo '<td>' . esc_html( $o['css'] ? self::sz( $o['css'] ) : '—' ) . '</td><td>' . esc_html( $o['js'] ? self::sz( $o['js'] ) : '—' ) . '</td><td>' . esc_html( $o['inline'] ? self::sz( $o['inline'] ) : '—' ) . '</td>';
			$np = count( $o['pages'] );
			echo '<td>' . esc_html( $np >= $n_pages ? __( 'Todas', 'optimizador-pro' ) : $np . '/' . $n_pages ) . '</td></tr>';
		}
		echo '</tbody></table></div>';

		echo '<div class="opro-card" id="opro-weight-pages"><h2>' . esc_html__( 'Por página', 'optimizador-pro' ) . '</h2><table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Página', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Descarga aprox.', 'optimizador-pro' ) . '</th><th>CSS</th><th>JS</th></tr></thead><tbody>';
		foreach ( $w['pages'] as $p ) {
			echo '<tr><td><a href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $p['label'] ) . '</a></td><td>' . esc_html( self::sz( $p['gz'] ) ) . '</td><td>' . esc_html( self::sz( $p['css'] ) ) . '</td><td>' . esc_html( self::sz( $p['js'] ) ) . '</td></tr>';
		}
		echo '</tbody></table><p class="opro-muted">' . esc_html__( 'Referencia: una página bien optimizada descarga menos de 300 KB de CSS + JS comprimidos.', 'optimizador-pro' ) . '</p></div>';
		OPRO_Assets::render();
		self::render_widgets();

		if ( $w['snippets'] ) {
			echo '<div class="opro-card"><h2>' . esc_html__( 'Tus códigos (pestaña Código)', 'optimizador-pro' ) . '</h2><table class="opro-suggest"><tbody>';
			foreach ( $w['snippets'] as $sn ) {
				echo '<tr><td><strong>' . esc_html( $sn['title'] ) . '</strong>' . ( $sn['delay'] ? ' <span class="opro-badge badge-ok">' . esc_html__( 'con retraso', 'optimizador-pro' ) . '</span>' : '' ) . '</td><td>' . esc_html( self::sz( $sn['bytes'] ) ) . '</td><td>' . ( $sn['hosts'] ? esc_html__( 'Además carga de:', 'optimizador-pro' ) . ' ' . esc_html( implode( ', ', $sn['hosts'] ) ) : '' ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		if ( $w['silent'] ) {
			echo '<div class="opro-card"><h2>' . esc_html__( 'Plugins que no cargan nada en estas páginas', 'optimizador-pro' ) . '</h2><p class="opro-muted">' . esc_html__( 'No suman peso al visitante (trabajan en el panel o en otras páginas). Igual conviene desinstalar los que no uses: menos actualizaciones y menos riesgo.', 'optimizador-pro' ) . '</p><p>' . esc_html( implode( ' · ', $w['silent'] ) ) . '</p></div>';
		}
	}

	/* =====================================================================
	 * v0.9: Caché de páginas propia
	 * ================================================================== */

	/**
	 * AJAX: activar, desactivar, vaciar, reglas del navegador y pasar de WP Fastest Cache.
	 */
	public static function ajax_pagecache() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		// v2.9.1: prender, apagar o cambiar la caché escribe wp-config.php, advanced-cache.php y .htaccess (de toda la red en multisitio).
		if ( 'purge' !== $op && ! self::can_files() ) {
			wp_send_json_error( array( 'message' => __( 'Hace falta permiso para modificar archivos del sitio (en multisitio, de superadministrador; y que wp-config.php no tenga DISALLOW_FILE_MODS).', 'optimizador-pro' ) ), 403 );
		}
		switch ( $op ) {
			case 'enable':
				$r = OPRO_PageCache::enable();
				break;
			case 'disable':
				$r = OPRO_PageCache::disable();
				break;
			case 'purge':
				OPRO_PageCache::purge_all();
				$r = array( 'changed' => array( __( 'Caché vaciada', 'optimizador-pro' ) ) );
				break;
			case 'browser':
				$on = ! empty( $_POST['on'] ) && '0' !== $_POST['on'];
				$r  = OPRO_PageCache::set_browser( $on );
				$r  = is_wp_error( $r ) ? $r : array( 'changed' => array( $on ? __( 'Compresión y caché del navegador activadas', 'optimizador-pro' ) : __( 'Reglas del navegador quitadas', 'optimizador-pro' ) ) );
				break;
			case 'switch':
				$r = OPRO_PageCache::switch_from_wpfc();
				break;
			default:
				$r = new WP_Error( 'opro', __( 'Acción desconocida.', 'optimizador-pro' ) );
		}
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		if ( ! empty( $r['notes'] ) ) {
			set_transient( 'opro_notice_' . get_current_user_id(), implode( ' ', $r['notes'] ), 300 );
		}
		wp_send_json_success( $r );
	}

	/**
	 * Guarda los ajustes de la caché.
	 */
	public static function pagecache_save() {
		if ( ! current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' ) ) { // v2.7: en multisitio escribe archivos de toda la red.
			wp_die( esc_html__( 'Sin permisos.', 'optimizador-pro' ), 403 );
		}
		check_admin_referer( 'opro_pc_save' );
		OPRO_PageCache::save_settings( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Saneado en save_settings.
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'cache', 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Pestaña Caché.
	 */
	private static function render_pagecache() {
		$st    = OPRO_PageCache::status();
		$c     = OPRO_PageCache::config();
		$stats = $st['enabled'] ? OPRO_PageCache::stats() : array( 'files' => 0, 'bytes' => 0 );
		$wpfc  = isset( $st['others']['wpfc'] );
		?>
		<div class="opro-hero">
			<div>
				<h2><?php esc_html_e( 'Caché de páginas', 'optimizador-pro' ); ?></h2>
				<p><?php esc_html_e( 'Guarda una copia de cada página para los visitantes y la entrega sin ejecutar WordPress. Reemplaza a WP Fastest Cache y similares: nunca guarda páginas de usuarios logueados, carritos ni formularios enviados, se vacía sola cuando editás y cada copia vence a las pocas horas.', 'optimizador-pro' ); ?></p>
			</div>
			<div class="opro-hero-actions">
				<?php if ( $st['enabled'] ) : ?>
					<button type="button" class="button button-hero opro-pc-op" data-op="purge" id="opro-pc-purge"><?php esc_html_e( 'Vaciar caché', 'optimizador-pro' ); ?></button>
					<button type="button" class="button opro-pc-op" data-op="disable" data-confirm="<?php esc_attr_e( '¿Desactivar la caché de Optimizador Pro? El sitio queda sin caché hasta que actives otra.', 'optimizador-pro' ); ?>"><?php esc_html_e( 'Desactivar', 'optimizador-pro' ); ?></button>
				<?php elseif ( $wpfc ) : ?>
					<button type="button" class="button button-primary button-hero opro-pc-op" data-op="switch" id="opro-pc-enable" data-confirm="<?php esc_attr_e( '¿Desactivar WP Fastest Cache (no se borra) y activar la caché de Optimizador Pro? Se puede volver atrás desde el historial de Arreglos automáticos.', 'optimizador-pro' ); ?>"><?php esc_html_e( 'Reemplazar WP Fastest Cache', 'optimizador-pro' ); ?></button>
				<?php elseif ( ! $st['others'] ) : ?>
					<button type="button" class="button button-primary button-hero opro-pc-op" data-op="enable" id="opro-pc-enable"><?php esc_html_e( 'Activar la caché', 'optimizador-pro' ); ?></button>
				<?php endif; ?>
			</div>
		</div>
		<?php
		if ( $st['others'] && ! $wpfc ) {
			/* translators: %s: plugins */
			echo '<p class="opro-warning">' . esc_html( sprintf( __( 'Hay otro plugin de caché activo (%s). Para usar la caché de Optimizador Pro, primero desactivalo: dos cachés juntas chocan.', 'optimizador-pro' ), implode( ', ', $st['others'] ) ) ) . '</p>';
		}
		if ( $st['litespeed'] && ! $st['enabled'] ) {
			echo '<p class="opro-muted">' . esc_html__( 'Tu servidor es LiteSpeed: LiteSpeed Cache trabaja directamente desde el servidor y es algo más rápido. La caché de Optimizador Pro también funciona acá si preferís no instalarlo.', 'optimizador-pro' ) . '</p>';
		}
		echo '<div class="opro-stats">';
		echo '<div class="opro-stat"><span>' . esc_html__( 'Estado', 'optimizador-pro' ) . '</span><strong>' . ( $st['enabled'] ? esc_html__( 'Activa', 'optimizador-pro' ) : esc_html__( 'Apagada', 'optimizador-pro' ) ) . '</strong></div>';
		echo '<div class="opro-stat"><span>' . esc_html__( 'Entrega', 'optimizador-pro' ) . '</span><strong>' . ( $st['early'] ? esc_html__( 'Temprana (antes de cargar WordPress)', 'optimizador-pro' ) : esc_html__( 'Desde el plugin', 'optimizador-pro' ) ) . '</strong></div>';
		echo '<div class="opro-stat"><span>' . esc_html__( 'Páginas guardadas', 'optimizador-pro' ) . '</span><strong>' . esc_html( $stats['files'] ) . ' · ' . esc_html( self::sz( $stats['bytes'] ) ) . '</strong></div>';
		echo '<div class="opro-stat"><span>' . esc_html__( 'Compresión y caché del navegador', 'optimizador-pro' ) . '</span><strong>' . ( ! empty( $c['browser'] ) ? esc_html__( 'Activas', 'optimizador-pro' ) : esc_html__( 'Apagadas', 'optimizador-pro' ) ) . '</strong></div>';
		echo '</div>';
		if ( $st['enabled'] && ! $st['early'] ) {
			echo '<p class="opro-muted">' . esc_html__( 'La entrega temprana necesita escribir wp-content/advanced-cache.php y WP_CACHE en wp-config.php. Si el hosting no lo permite, la caché funciona igual desde el plugin (unos milisegundos más lenta).', 'optimizador-pro' ) . '</p>';
		}
		?>
		<div class="opro-card" id="opro-pc-browser">
			<h2><?php esc_html_e( 'Compresión Gzip y caché del navegador', 'optimizador-pro' ); ?></h2>
			<p class="opro-muted"><?php esc_html_e( 'Reglas en .htaccess: el servidor comprime lo que envía y los navegadores guardan imágenes, CSS, JS y fuentes por un año (cuando cambian, WordPress cambia su versión). Se verifica que el sitio responda; si da error, se revierte solo.', 'optimizador-pro' ); ?></p>
			<button type="button" class="button opro-pc-op" data-op="browser" data-on="<?php echo empty( $c['browser'] ) ? '1' : '0'; ?>"><?php echo empty( $c['browser'] ) ? esc_html__( 'Activar', 'optimizador-pro' ) : esc_html__( 'Quitar', 'optimizador-pro' ); ?></button>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="opro-form">
			<input type="hidden" name="action" value="opro_pc_save" />
			<?php wp_nonce_field( 'opro_pc_save' ); ?>
			<div class="opro-card" id="opro-pc-settings">
				<h2><?php esc_html_e( 'Ajustes', 'optimizador-pro' ); ?></h2>
				<div class="opro-fields opro-fields-col">
					<label><?php esc_html_e( 'Vencimiento de cada copia (horas)', 'optimizador-pro' ); ?> <input type="number" name="ttl" min="1" max="12" value="<?php echo esc_attr( $c['ttl'] ); ?>" class="small-text" />
						<span class="opro-muted"><?php esc_html_e( '10 horas es lo recomendado: los formularios (Contact Form 7, Elementor) usan códigos de seguridad que vencen a las 12–24 horas.', 'optimizador-pro' ); ?></span></label>
					<label><?php esc_html_e( 'No guardar estas direcciones (una por línea)', 'optimizador-pro' ); ?>
						<textarea name="exclude" rows="4" class="large-text code" placeholder="/contacto/&#10;/presupuesto/"><?php echo esc_textarea( $c['exclude'] ); ?></textarea></label>
					<label><?php esc_html_e( 'No usar la caché si existe alguna de estas cookies (separadas por coma)', 'optimizador-pro' ); ?>
						<input type="text" name="cookies" class="large-text code" value="<?php echo esc_attr( $c['cookies'] ); ?>" placeholder="mi_cookie_de_sesion" /></label>
				</div>
				<p class="opro-muted"><?php esc_html_e( 'Siempre excluidos: usuarios logueados, quien dejó un comentario, carrito/checkout/mi cuenta de WooCommerce, búsquedas, páginas con contraseña, errores 404, el panel, la API y las direcciones con parámetros (salvo los de campañas como utm o fbclid, que se ignoran).', 'optimizador-pro' ); ?></p>
				<?php submit_button( __( 'Guardar ajustes de caché', 'optimizador-pro' ) ); ?>
			</div>
		</form>
		<div class="opro-card">
			<h2><?php esc_html_e( 'Cómo comprobar que funciona', 'optimizador-pro' ); ?></h2>
			<p class="opro-muted"><?php esc_html_e( 'Abrí el sitio en una ventana de incógnito y mirá el código fuente (Ctrl+U): al final aparece "Optimizador Pro: copia en caché generada el…" desde la segunda visita. En F12 → Red, el documento trae la cabecera X-OPRO-Cache: HIT. Para ver una página sin caché, agregá ?opro_nocache=1 a la dirección.', 'optimizador-pro' ); ?></p>
		</div>
		<?php
	}

	/* =====================================================================
	 * v1.0: Protección del ingreso y registro de actividad
	 * ================================================================== */

	/**
	 * Guarda los ajustes de protección del ingreso.
	 */
	public static function login_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sin permisos.', 'optimizador-pro' ), 403 );
		}
		check_admin_referer( 'opro_login_save' );
		$msg = OPRO_Login::save( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Saneado en save().
		if ( $msg ) {
			set_transient( 'opro_success_' . get_current_user_id(), $msg, 300 );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'ingreso', 'updated' => 1 ), admin_url( 'admin.php' ) ) . '#opro-login' );
		exit;
	}

	/**
	 * AJAX: desbloquear una IP.
	 */
	public static function ajax_login_unlock() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		$ip = isset( $_POST['ip'] ) ? filter_var( wp_unslash( $_POST['ip'] ), FILTER_VALIDATE_IP ) : false; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $ip ) {
			wp_send_json_error( array( 'message' => __( 'IP no válida.', 'optimizador-pro' ) ), 400 );
		}
		OPRO_Login::unlock( $ip );
		wp_send_json_success( array( 'changed' => array( $ip ) ) );
	}

	/**
	 * Tarjetas de protección del ingreso y registro de actividad (pestaña Seguridad).
	 */
	public static function render_login_cards() {
		$c        = OPRO_Login::config();
		$off      = OPRO_Login::conflicts();
		$locked   = OPRO_Login::locked();
		$me       = wp_get_current_user();
		$my2fa    = OPRO_Login::has_2fa( $me->ID );
		$disabled = defined( 'OPRO_DISABLE_LOGIN_PROTECTION' ) && OPRO_DISABLE_LOGIN_PROTECTION;
		$ip       = OPRO_Activity::ip();
		$cf       = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] );
		?>
		<div class="opro-card" id="opro-login">
			<h2><?php esc_html_e( 'Protección del ingreso', 'optimizador-pro' ); ?></h2>
			<?php if ( $disabled ) : ?>
				<p class="opro-warning"><?php esc_html_e( 'Desactivada por OPRO_DISABLE_LOGIN_PROTECTION en wp-config.php (salida de emergencia). Quitá esa línea para volver a activarla.', 'optimizador-pro' ); ?></p>
			<?php endif; ?>
			<?php
			foreach ( $off as $what => $plugin ) {
				$names = array(
					'limit' => __( 'límite de intentos', 'optimizador-pro' ),
					'2fa'   => __( 'verificación en dos pasos', 'optimizador-pro' ),
					'slug'  => __( 'dirección de ingreso propia', 'optimizador-pro' ),
				);
				/* translators: 1: plugin, 2: feature */
				echo '<p class="opro-muted">' . esc_html( sprintf( __( '%1$s ya se encarga de: %2$s. Optimizador Pro no lo duplica.', 'optimizador-pro' ), $plugin, $names[ $what ] ) ) . '</p>';
			}
			?>
			<div class="opro-stats">
				<div class="opro-stat"><span><?php esc_html_e( 'Límite de intentos', 'optimizador-pro' ); ?></span><strong><?php echo $c['limit'] && empty( $off['limit'] ) ? esc_html__( 'Activo', 'optimizador-pro' ) : esc_html__( 'Apagado', 'optimizador-pro' ); ?></strong></div>
				<div class="opro-stat"><span><?php esc_html_e( 'Tus 2 pasos', 'optimizador-pro' ); ?></span><strong><?php echo $my2fa ? esc_html__( 'Activos', 'optimizador-pro' ) : '<a href="' . esc_url( admin_url( 'profile.php#opro-2fa' ) ) . '">' . esc_html__( 'Activar en tu perfil', 'optimizador-pro' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></strong></div>
				<div class="opro-stat"><span><?php esc_html_e( 'IPs bloqueadas ahora', 'optimizador-pro' ); ?></span><strong><?php echo esc_html( count( $locked ) ); ?></strong></div>
				<div class="opro-stat"><span><?php esc_html_e( 'Dirección de ingreso', 'optimizador-pro' ); ?></span><strong><?php echo '' !== $c['slug'] && empty( $off['slug'] ) ? '<a href="' . esc_url( home_url( '/' . $c['slug'] . '/' ) ) . '">/' . esc_html( $c['slug'] ) . '/</a>' : 'wp-login.php'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></strong></div>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="opro_login_save" />
				<?php wp_nonce_field( 'opro_login_save' ); ?>
				<div class="opro-fields opro-fields-col">
					<label class="opro-inline"><input type="checkbox" name="limit" value="1" <?php checked( $c['limit'] ); ?> /> <strong><?php esc_html_e( 'Limitar los intentos de ingreso', 'optimizador-pro' ); ?></strong></label>
					<p class="opro-muted" style="margin:0">
						<?php esc_html_e( 'Después de', 'optimizador-pro' ); ?> <input type="number" name="max" min="3" max="20" value="<?php echo esc_attr( $c['max'] ); ?>" class="small-text" />
						<?php esc_html_e( 'intentos fallidos en', 'optimizador-pro' ); ?> <input type="number" name="window" min="5" max="120" value="<?php echo esc_attr( $c['window'] ); ?>" class="small-text" />
						<?php esc_html_e( 'minutos, bloquear la IP por', 'optimizador-pro' ); ?> <input type="number" name="lockout" min="5" max="1440" value="<?php echo esc_attr( $c['lockout'] ); ?>" class="small-text" />
						<?php esc_html_e( 'minutos (24 horas a partir del tercer bloqueo). También protege XML-RPC.', 'optimizador-pro' ); ?>
					</p>
					<label><?php esc_html_e( 'IPs que nunca se bloquean (una por línea; terminá en punto para un rango, por ejemplo 190.2.)', 'optimizador-pro' ); ?>
						<textarea name="whitelist" rows="2" class="large-text code" placeholder="<?php echo esc_attr( $ip ); ?>"><?php echo esc_textarea( $c['whitelist'] ); ?></textarea>
						<span class="opro-muted">
							<?php
							/* translators: %s: ip */
							printf( esc_html__( 'Tu IP ahora: %s', 'optimizador-pro' ), '<code>' . esc_html( $ip ) . '</code>' );
							?>
						</span></label>
					<label class="opro-inline"><input type="checkbox" name="per_user" value="1" <?php checked( $c['per_user'] ); ?> /> <?php esc_html_e( 'Proteger también cada usuario: si lo atacan desde muchas IP distintas, se bloquea un rato (menos desde las IP donde ya ingresaste)', 'optimizador-pro' ); ?></label>
					<label class="opro-inline"><input type="checkbox" name="bad_users" value="1" <?php checked( $c['bad_users'] ); ?> /> <?php esc_html_e( 'Bloquear al instante a quien prueba nombres de robot como "admin" o "test" (si no existen en el sitio)', 'optimizador-pro' ); ?></label>
					<?php $ts_ok = class_exists( 'OPRO_Antispam' ) && OPRO_Antispam::turnstile_ready(); ?>
					<label class="opro-inline"><input type="checkbox" name="turnstile" value="1" <?php checked( $c['turnstile'] ); ?> <?php disabled( ! $ts_ok && ! $c['turnstile'] ); ?> /> <?php esc_html_e( 'Verificación de Cloudflare Turnstile en el ingreso y en "olvidé mi contraseña"', 'optimizador-pro' ); ?></label>
					<p class="opro-muted" style="margin:0 0 0 24px"><?php echo $ts_ok ? esc_html__( 'Usa las claves cargadas en Antispam. Probá el ingreso en una ventana de incógnito antes de cerrar la sesión.', 'optimizador-pro' ) : esc_html__( 'Primero cargá las claves de Turnstile en Protección → Antispam.', 'optimizador-pro' ); ?></p>
					<label class="opro-inline"><input type="checkbox" name="generic" value="1" <?php checked( $c['generic'] ); ?> /> <?php esc_html_e( 'Mensaje de error genérico (no revela si el usuario existe)', 'optimizador-pro' ); ?></label>
					<label class="opro-inline"><input type="checkbox" name="alert" value="1" <?php checked( $c['alert'] ); ?> /> <?php esc_html_e( 'Avisar por email cuando un administrador ingresa desde una IP nueva', 'optimizador-pro' ); ?></label>
					<label class="opro-inline"><input type="checkbox" name="pwned" value="1" <?php checked( $c['pwned'] ); ?> /> <?php esc_html_e( 'Avisar si la contraseña de alguien del equipo está en filtraciones conocidas, y no aceptar una filtrada al cambiarla', 'optimizador-pro' ); ?></label>
					<p class="opro-muted" style="margin:0 0 0 24px"><?php esc_html_e( 'Consulta el servicio Pwned Passwords. Salen solo 5 caracteres de una huella: nunca la contraseña, la huella completa ni el usuario. No impide ingresar.', 'optimizador-pro' ); ?></p>
					<label class="opro-inline"><input type="checkbox" name="force_2fa" value="1" <?php checked( $c['force_2fa'] ); ?> <?php disabled( ! empty( $off['2fa'] ) ); ?> /> <?php esc_html_e( 'Exigir verificación en dos pasos a todos los administradores', 'optimizador-pro' ); ?></label>
					<p class="opro-muted" style="margin:0 0 0 24px"><?php esc_html_e( 'Cada uno tiene 7 días para activarla. Después, el panel lo lleva a su perfil hasta que lo haga.', 'optimizador-pro' ); ?></p>
					<?php
					$adm = array();
					foreach ( OPRO_Accounts::admins() as $a ) {
						$adm[] = $a[0] . ': ' . ( $a[1] ? __( 'con dos pasos', 'optimizador-pro' ) : __( 'SIN dos pasos', 'optimizador-pro' ) ) . ( $a[2] ? ' · ' . __( 'contraseña filtrada', 'optimizador-pro' ) : '' );
					}
					?>
					<p style="margin:0 0 0 24px"><strong><?php esc_html_e( 'Administradores', 'optimizador-pro' ); ?>:</strong> <?php echo esc_html( implode( ' — ', $adm ) ); ?></p>
					<label><?php esc_html_e( 'Cómo detectar la IP del visitante', 'optimizador-pro' ); ?>
						<select name="ip_header">
							<option value="REMOTE_ADDR" <?php selected( $c['ip_header'], 'REMOTE_ADDR' ); ?>><?php esc_html_e( 'Conexión directa (recomendado)', 'optimizador-pro' ); ?></option>
							<option value="HTTP_CF_CONNECTING_IP" <?php selected( $c['ip_header'], 'HTTP_CF_CONNECTING_IP' ); ?>><?php esc_html_e( 'Cloudflare (CF-Connecting-IP)', 'optimizador-pro' ); ?></option>
							<option value="HTTP_X_FORWARDED_FOR" <?php selected( $c['ip_header'], 'HTTP_X_FORWARDED_FOR' ); ?>><?php esc_html_e( 'Proxy o CDN (X-Forwarded-For)', 'optimizador-pro' ); ?></option>
							<option value="HTTP_X_REAL_IP" <?php selected( $c['ip_header'], 'HTTP_X_REAL_IP' ); ?>><?php esc_html_e( 'Proxy (X-Real-IP)', 'optimizador-pro' ); ?></option>
						</select>
						<?php if ( $cf && 'HTTP_CF_CONNECTING_IP' !== $c['ip_header'] ) : ?>
							<span class="opro-warning-text"><?php esc_html_e( 'El sitio pasa por Cloudflare: elegí "Cloudflare", si no todos los visitantes parecen tener la misma IP.', 'optimizador-pro' ); ?></span>
						<?php endif; ?>
					</label>
					<label><?php esc_html_e( 'Dirección de ingreso propia (opcional)', 'optimizador-pro' ); ?>
						<span><?php echo esc_html( home_url( '/' ) ); ?><input type="text" name="slug" value="<?php echo esc_attr( $c['slug'] ); ?>" placeholder="acceso-equipo" class="regular-text" style="max-width:220px" />/</span>
						<span class="opro-muted"><?php esc_html_e( 'Con una dirección propia, wp-login.php y wp-admin muestran "no encontrada" a quien no inició sesión: frena a los robots que prueban contraseñas. Te la enviamos por email al guardarla. Dejala vacía para usar wp-login.php.', 'optimizador-pro' ); ?></span>
					</label>
				</div>
				<p class="opro-muted"><?php esc_html_e( 'Salida de emergencia si quedás afuera: agregá define( \'OPRO_DISABLE_LOGIN_PROTECTION\', true ); en wp-config.php, o renombrá la carpeta del plugin desde el administrador de archivos del hosting.', 'optimizador-pro' ); ?></p>
				<?php submit_button( __( 'Guardar protección del ingreso', 'optimizador-pro' ) ); ?>
			</form>
			<?php if ( $locked ) : ?>
				<h3><?php esc_html_e( 'IPs bloqueadas', 'optimizador-pro' ); ?></h3>
				<table class="opro-suggest"><thead><tr><th>IP</th><th><?php esc_html_e( 'Usuario probado', 'optimizador-pro' ); ?></th><th><?php esc_html_e( 'Hasta', 'optimizador-pro' ); ?></th><th></th></tr></thead><tbody>
				<?php foreach ( array_slice( $locked, 0, 50, true ) as $lip => $row ) : ?>
					<tr><td><code><?php echo esc_html( $lip ); ?></code></td><td><?php echo esc_html( $row['user'] ); ?></td><td><?php echo esc_html( self::dt( $row['until'] ) ); ?></td><td class="opro-actions"><button type="button" class="button button-small opro-unlock" data-ip="<?php echo esc_attr( $lip ); ?>"><?php esc_html_e( 'Desbloquear', 'optimizador-pro' ); ?></button></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
		</div>
		<?php
		$types = OPRO_Activity::types();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter = isset( $_GET['act'] ) && isset( $types[ sanitize_key( wp_unslash( $_GET['act'] ) ) ] ) ? sanitize_key( wp_unslash( $_GET['act'] ) ) : '';
		$events = array_slice( OPRO_Activity::all( $filter ), 0, 100 );
		$base   = add_query_arg( array( 'page' => self::SLUG, 'tab' => 'ingreso' ), admin_url( 'admin.php' ) );
		?>
		<div class="opro-card" id="opro-activity">
			<h2><?php esc_html_e( 'Registro de actividad', 'optimizador-pro' ); ?></h2>
			<p class="opro-filters" style="margin:0 0 8px">
				<a class="opro-chip<?php echo '' === $filter ? ' is-active' : ''; ?>" href="<?php echo esc_url( $base . '#opro-activity' ); ?>"><?php esc_html_e( 'Todo', 'optimizador-pro' ); ?></a>
				<?php foreach ( array( 'login', 'login_fail', 'lockout', 'new_ip', 'role_admin', 'plugin', 'password' ) as $t ) : ?>
					<a class="opro-chip<?php echo $filter === $t ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'act', $t, $base ) . '#opro-activity' ); ?>"><?php echo esc_html( $types[ $t ][0] ); ?></a>
				<?php endforeach; ?>
			</p>
			<?php if ( ! $events ) : ?>
				<p class="opro-muted"><?php esc_html_e( 'Todavía no hay eventos registrados.', 'optimizador-pro' ); ?></p>
			<?php else : ?>
				<table class="opro-suggest"><thead><tr><th><?php esc_html_e( 'Fecha', 'optimizador-pro' ); ?></th><th><?php esc_html_e( 'Evento', 'optimizador-pro' ); ?></th><th><?php esc_html_e( 'Usuario', 'optimizador-pro' ); ?></th><th>IP</th><th><?php esc_html_e( 'Detalle', 'optimizador-pro' ); ?></th></tr></thead><tbody>
				<?php
				foreach ( $events as $e ) {
					$t     = isset( $types[ $e['type'] ] ) ? $types[ $e['type'] ] : array( $e['type'], 'info' );
					$badge = array(
						'ok'   => 'badge-ok',
						'info' => 'badge-info',
						'warn' => 'badge-warn',
						'fail' => 'badge-fail',
					);
					echo '<tr><td>' . esc_html( self::dt( $e['time'] ) ) . '</td><td><span class="opro-badge ' . esc_attr( $badge[ $t[1] ] ) . '">' . esc_html( $t[0] ) . '</span>' . ( $e['count'] > 1 ? ' ×' . esc_html( $e['count'] ) : '' ) . '</td><td>' . esc_html( $e['user'] ) . '</td><td><code>' . esc_html( $e['ip'] ) . '</code></td><td class="opro-muted">' . esc_html( $e['msg'] ) . '</td></tr>';
				}
				?>
				</tbody></table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Pestaña Primeros pasos.
	 */
	private static function render_onboarding() {
		$steps  = self::onboarding_steps();
		$prog   = OPRO_Onboarding::progress( $steps );
		$st     = OPRO_Onboarding::state();
		$badges = array(
			'done'      => array( 'ok', __( 'Hecho', 'optimizador-pro' ) ),
			'todo'      => array( 'warn', __( 'Pendiente', 'optimizador-pro' ) ),
			'attention' => array( 'fail', __( 'Revisar', 'optimizador-pro' ) ),
			'skipped'   => array( 'info', __( 'Salteado', 'optimizador-pro' ) ),
			'na'        => array( 'info', __( 'No aplica', 'optimizador-pro' ) ),
		);
		?>
		<div class="opro-hero">
			<div>
				<h2><?php esc_html_e( 'Primeros pasos', 'optimizador-pro' ); ?></h2>
				<p><?php esc_html_e( 'Seguí estos pasos en orden para dejar el sitio rápido, bien posicionado y protegido. Cada paso se marca solo cuando el plugin detecta que está resuelto.', 'optimizador-pro' ); ?></p>
			</div>
		</div>
		<div class="opro-ob-progress">
			<div class="opro-progressbar" role="progressbar" aria-labelledby="opro-ob-label" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( $prog['percent'] ); ?>">
				<div class="opro-progressbar-fill" style="width:<?php echo esc_attr( $prog['percent'] ); ?>%"></div>
			</div>
			<p class="opro-progress-label" id="opro-ob-label">
				<?php
				/* translators: 1: done, 2: total, 3: percent */
				printf( esc_html__( '%1$d de %2$d pasos · %3$d%%', 'optimizador-pro' ), (int) $prog['done'], (int) $prog['total'], (int) $prog['percent'] );
				?>
			</p>
		</div>
		<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>
		<?php if ( 100 === $prog['percent'] ) : ?>
			<div class="opro-callout opro-ob-finished">
				<p><strong><?php esc_html_e( '¡Listo! Completaste los primeros pasos.', 'optimizador-pro' ); ?></strong> <?php esc_html_e( 'Para seguir afinando (fuentes, imágenes, addons, imagen principal), usá el Plan de acción. Volvé a analizar cada vez que cambies algo importante.', 'optimizador-pro' ); ?></p>
				<a class="button button-primary" href="<?php echo esc_url( OPRO_Onboarding::tab_url( 'plan' ) ); ?>"><?php esc_html_e( 'Ir al plan de acción', 'optimizador-pro' ); ?></a>
			</div>
		<?php endif; ?>
		<ol class="opro-ob-steps">
			<?php
			$n = 0;
			foreach ( $steps as $id => $s ) :
				$n++;
				$current = ( $id === $prog['next'] );
				$open    = $current || 'attention' === $s['status'];
				$badge   = $badges[ $s['status'] ];
				$is_done = in_array( $s['status'], array( 'done', 'na' ), true );
				?>
				<li class="opro-ob-step status-<?php echo esc_attr( $s['status'] ); ?><?php echo $current ? ' is-current' : ''; ?>" id="opro-step-<?php echo esc_attr( $id ); ?>">
					<span class="opro-ob-marker" aria-hidden="true"><?php echo $is_done ? '✓' : esc_html( $n ); ?></span>
					<details class="opro-ob-details" <?php echo $open ? 'open' : ''; ?>>
						<summary>
							<span class="opro-ob-title"><?php echo esc_html( $s['title'] ); ?></span>
							<span class="opro-badge badge-<?php echo esc_attr( $badge[0] ); ?>"><?php echo esc_html( $badge[1] ); ?></span>
							<span class="opro-muted opro-ob-time"><?php echo esc_html( $s['time'] ); ?></span>
							<?php if ( $current ) : ?>
								<span class="opro-ob-now"><?php esc_html_e( 'Siguiente paso', 'optimizador-pro' ); ?></span>
							<?php endif; ?>
						</summary>
						<div class="opro-ob-content">
							<div class="opro-ob-main">
								<p class="opro-ob-why"><strong><?php esc_html_e( 'Por qué:', 'optimizador-pro' ); ?></strong> <?php echo esc_html( $s['why'] ); ?></p>
								<?php if ( ! $is_done ) : ?>
									<p class="opro-ob-how"><strong><?php esc_html_e( 'Qué hacer:', 'optimizador-pro' ); ?></strong> <?php echo esc_html( $s['how'] ); ?></p>
								<?php endif; ?>
								<?php if ( $s['detail'] ) : ?>
									<p class="opro-ob-detail"><?php echo esc_html( $s['detail'] ); ?></p>
								<?php endif; ?>
								<?php if ( $s['actions'] && 'na' !== $s['status'] ) : ?>
									<div class="opro-ob-actions">
										<?php
										$first = ! $is_done;
										foreach ( $s['actions'] as $a ) {
											$cls = 'button' . ( $first ? ' button-primary' : '' );
											switch ( $a['type'] ) {
												case 'audit':
													echo '<button type="button" class="' . esc_attr( $cls ) . ' opro-ob-audit">' . esc_html( $a['label'] ) . '</button> ';
													break;
												case 'psi':
													echo '<button type="button" class="' . esc_attr( $cls ) . ' opro-psi" data-strategy="mobile">' . esc_html( $a['label'] ) . '</button> ';
													break;
												case 'preset':
													echo '<button type="button" class="' . esc_attr( $cls ) . ' opro-preset-btn" data-preset="' . esc_attr( $a['preset'] ) . '">' . esc_html( $a['label'] ) . '</button> ';
													break;
												case 'quickfix':
													echo '<button type="button" class="' . esc_attr( $cls ) . ' opro-ob-quick">' . esc_html( $a['label'] ) . '</button> ';
													break;
												default:
													echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $a['url'] ) . '">' . esc_html( $a['label'] ) . '</a> ';
											}
											$first = false;
										}
										?>
									</div>
								<?php endif; ?>
							</div>
							<?php if ( 'na' !== $s['status'] ) : ?>
								<div class="opro-ob-side">
									<?php
									if ( ! empty( $s['manual'] ) && 'done' !== $s['status'] ) {
										echo '<button type="button" class="button opro-ob-mark" data-step="' . esc_attr( $id ) . '" data-op="done">✓ ' . esc_html( $s['label'] ) . '</button>';
									}
									if ( ! empty( $s['by_hand'] ) ) {
										echo '<button type="button" class="button-link opro-ob-mark" data-step="' . esc_attr( $id ) . '" data-op="undone">' . esc_html__( 'Desmarcar', 'optimizador-pro' ) . '</button>';
									}
									if ( 'skipped' === $s['status'] ) {
										echo '<button type="button" class="button-link opro-ob-mark" data-step="' . esc_attr( $id ) . '" data-op="unskip">' . esc_html__( 'Retomar este paso', 'optimizador-pro' ) . '</button>';
									} elseif ( in_array( $s['status'], array( 'todo', 'attention' ), true ) && 'backup' !== $id ) {
										echo '<button type="button" class="button-link opro-ob-mark" data-step="' . esc_attr( $id ) . '" data-op="skip">' . esc_html__( 'Saltear por ahora', 'optimizador-pro' ) . '</button>';
									}
									?>
								</div>
							<?php endif; ?>
						</div>
					</details>
				</li>
			<?php endforeach; ?>
		</ol>
		<p class="opro-muted opro-ob-foot">
			<?php if ( empty( $st['dismissed'] ) ) : ?>
				<button type="button" class="button-link opro-ob-dismiss" data-op="dismiss"><?php esc_html_e( 'Ocultar Primeros pasos (abrir el panel en Auditoría)', 'optimizador-pro' ); ?></button>
			<?php else : ?>
				<button type="button" class="button-link opro-ob-dismiss" data-op="undismiss"><?php esc_html_e( 'Volver a mostrar Primeros pasos al abrir el panel', 'optimizador-pro' ); ?></button>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Aviso de Primeros pasos en la Auditoría.
	 */
	private static function render_onboarding_banner() {
		$st = OPRO_Onboarding::state();
		if ( ! empty( $st['dismissed'] ) ) {
			return;
		}
		$steps = self::onboarding_steps();
		$prog  = OPRO_Onboarding::progress( $steps );
		if ( 100 === $prog['percent'] || '' === $prog['next'] ) {
			return;
		}
		echo '<div class="opro-callout opro-ob-banner"><p><strong>' . esc_html__( 'Primeros pasos', 'optimizador-pro' ) . '</strong> · ';
		/* translators: 1: done, 2: total, 3: next step */
		echo esc_html( sprintf( __( '%1$d de %2$d completados. Siguiente: %3$s', 'optimizador-pro' ), $prog['done'], $prog['total'], $steps[ $prog['next'] ]['title'] ) );
		echo '</p><a class="button button-primary" href="' . esc_url( OPRO_Onboarding::tab_url( 'inicio', 'opro-step-' . $prog['next'] ) ) . '">' . esc_html__( 'Continuar', 'optimizador-pro' ) . '</a></div>';
	}

	/**
	 * Pestaña Auditoría.
	 */
	private static function render_panel() {
		self::render_onboarding_banner();
		$report = OPRO_Audit::last_report();
		$cats   = OPRO_Audit::categories();
		$labels = self::labels();
		?>
		<div class="opro-hero">
			<div>
				<h2><?php esc_html_e( 'Auditoría del sitio', 'optimizador-pro' ); ?></h2>
				<p><?php esc_html_e( 'Revisa servidor, caché, Elementor, fuentes, imágenes, SEO, GEO, analítica y seguridad. Los problemas se ordenan por impacto: empezá por arriba.', 'optimizador-pro' ); ?></p>
				<?php if ( $report ) : ?>
					<p class="opro-muted">
						<?php
						/* translators: %s: date */
						printf( esc_html__( 'Último análisis: %s', 'optimizador-pro' ), esc_html( wp_date( get_option( 'date_format' ) . ' H:i', $report['time'] ) ) );
						?>
					</p>
				<?php endif; ?>
			</div>
			<div class="opro-hero-actions">
				<button type="button" class="button button-primary button-hero" id="opro-run"><?php echo $report ? esc_html__( 'Volver a analizar', 'optimizador-pro' ) : esc_html__( 'Analizar el sitio', 'optimizador-pro' ); ?></button>
				<?php if ( $report ) : ?>
					<button type="button" class="button opro-copy-btn" data-target="opro-report-md"><?php esc_html_e( 'Copiar informe', 'optimizador-pro' ); ?></button>
				<?php endif; ?>
			</div>
		</div>
		<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>

		<?php
		if ( ! $report ) {
			echo '<div class="opro-empty"><p>' . esc_html__( 'Todavía no hay ningún análisis. Hacé clic en "Analizar el sitio".', 'optimizador-pro' ) . '</p></div>';
			return;
		}

		$overall = (int) round( array_sum( $report['scores'] ) / max( 1, count( $report['scores'] ) ) );
		echo '<div class="opro-scores">';
		echo '<div class="opro-score opro-score-main ' . esc_attr( self::score_class( $overall ) ) . '"><span class="opro-score-num">' . esc_html( $overall ) . '</span><span class="opro-score-label">' . esc_html__( 'General', 'optimizador-pro' ) . '</span></div>';
		foreach ( $report['scores'] as $cat => $score ) {
			echo '<button type="button" class="opro-score ' . esc_attr( self::score_class( $score ) ) . '" data-filter="' . esc_attr( $cat ) . '"><span class="opro-score-num">' . esc_html( $score ) . '</span><span class="opro-score-label">' . esc_html( isset( $cats[ $cat ] ) ? $cats[ $cat ] : $cat ) . '</span></button>';
		}
		echo '</div>';
		echo '<p class="opro-muted opro-note">' . esc_html__( 'Estos puntajes son del análisis interno (no son los de PageSpeed). Para el puntaje de Google, usá la pestaña PageSpeed.', 'optimizador-pro' ) . '</p>';

		$st  = $report['stats'];
		$env = $report['env'];
		echo '<div class="opro-stats">';
		$items = array(
			__( 'Respuesta servidor', 'optimizador-pro' ) => $report['fetch']['ok'] ? $report['fetch']['ms'] . ' ms' : '—',
			__( 'Caché de página', 'optimizador-pro' )    => ! empty( $report['fetch']['cache']['hit'] ) ? __( 'Sí', 'optimizador-pro' ) . ' (' . $report['fetch']['cache']['source'] . ')' : __( 'No', 'optimizador-pro' ),
			__( 'HTML', 'optimizador-pro' )               => $st['html_kb'] . ' KB',
			__( 'Elementos DOM', 'optimizador-pro' )      => $st['dom'],
			__( 'CSS / JS', 'optimizador-pro' )           => $st['css'] . ' / ' . $st['js'],
			__( 'Dominios externos', 'optimizador-pro' )  => $st['external'],
			__( 'Servidor', 'optimizador-pro' )           => ( $env['litespeed'] ? 'LiteSpeed' : ( $env['server'] ? $env['server'] : '—' ) ) . ' · PHP ' . $env['php'],
			__( 'Tema', 'optimizador-pro' )               => $env['theme'] . ( $env['elementor'] ? ' · Elementor ' . $env['elementor'] : '' ),
		);
		foreach ( $items as $k => $v ) {
			echo '<div class="opro-stat"><span>' . esc_html( $k ) . '</span><strong>' . esc_html( $v ) . '</strong></div>';
		}
		echo '</div>';

		$counts = array(
			'fail' => 0,
			'warn' => 0,
			'info' => 0,
			'ok'   => 0,
		);
		foreach ( $report['checks'] as $c ) {
			$counts[ $c['status'] ]++;
		}
		?>
		<div class="opro-filters" role="toolbar">
			<button type="button" class="opro-chip is-active" data-filter="all"><?php esc_html_e( 'Todo', 'optimizador-pro' ); ?></button>
			<?php foreach ( $cats as $k => $label ) : ?>
				<button type="button" class="opro-chip" data-filter="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></button>
			<?php endforeach; ?>
			<label class="opro-showok"><input type="checkbox" id="opro-showok" />
				<?php
				/* translators: %d: count */
				printf( esc_html__( 'Mostrar lo que está bien (%d)', 'optimizador-pro' ), (int) $counts['ok'] );
				?>
			</label>
		</div>
		<p class="opro-summary">
			<?php
			/* translators: 1: fails, 2: warnings, 3: suggestions */
			printf( esc_html__( '%1$d problemas · %2$d mejorables · %3$d sugerencias', 'optimizador-pro' ), (int) $counts['fail'], (int) $counts['warn'], (int) $counts['info'] );
			?>
		</p>
		<div class="opro-callout">
			<p><strong><?php esc_html_e( '¿Por dónde empiezo?', 'optimizador-pro' ); ?></strong> <?php esc_html_e( 'El Plan de acción ordena todo esto por etapas (backup, caché, SEO, addons, imagen principal…) con casillas para ir marcando.', 'optimizador-pro' ); ?></p>
			<a class="button button-primary" href="<?php echo esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'plan' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Ver el plan de acción', 'optimizador-pro' ); ?></a>
		</div>
		<div class="opro-findings">
			<?php
			$toggles = OPRO_Settings::toggles();
			foreach ( $report['checks'] as $c ) :
				?>
				<div class="opro-finding status-<?php echo esc_attr( $c['status'] ); ?>" data-cat="<?php echo esc_attr( $c['cat'] ); ?>" data-status="<?php echo esc_attr( $c['status'] ); ?>"<?php echo 'ok' === $c['status'] ? ' hidden' : ''; ?>>
					<div class="opro-finding-head">
						<span class="opro-badge badge-<?php echo esc_attr( $c['status'] ); ?>"><?php echo esc_html( $labels['status'][ $c['status'] ] ); ?></span>
						<?php if ( 'ok' !== $c['status'] ) : ?>
							<span class="opro-sev sev-<?php echo esc_attr( $c['sev'] ); ?>"><?php echo esc_html( $labels['sev'][ $c['sev'] ] ); ?></span>
						<?php endif; ?>
						<span class="opro-cat"><?php echo esc_html( isset( $cats[ $c['cat'] ] ) ? $cats[ $c['cat'] ] : $c['cat'] ); ?></span>
					</div>
					<h3><?php echo esc_html( $c['title'] ); ?></h3>
					<?php if ( $c['detail'] ) : ?>
						<p class="opro-detail"><?php echo esc_html( $c['detail'] ); ?></p>
					<?php endif; ?>
					<?php if ( $c['how'] && 'ok' !== $c['status'] ) : ?>
						<details class="opro-how"><summary><?php esc_html_e( 'Cómo solucionarlo', 'optimizador-pro' ); ?></summary><p><?php echo esc_html( $c['how'] ); ?></p></details>
					<?php endif; ?>
					<?php self::render_preset_button( $c['id'], $c['status'] ); ?>
					<?php if ( $c['fix'] && isset( $toggles[ $c['fix'] ] ) ) : ?>
						<div class="opro-fix">
							<button type="button" class="button button-primary opro-fix-btn" data-fix="<?php echo esc_attr( $c['fix'] ); ?>"><?php esc_html_e( 'Arreglar', 'optimizador-pro' ); ?></button>
							<span class="opro-muted">
								<?php
								/* translators: 1: toggle label, 2: risk */
								printf( esc_html__( 'Activa: %1$s · riesgo %2$s · reversible', 'optimizador-pro' ), esc_html( $toggles[ $c['fix'] ]['label'] ), esc_html( $toggles[ $c['fix'] ]['risk'] ) );
								?>
							</span>
						</div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<textarea id="opro-report-md" class="opro-hidden-md" readonly hidden aria-hidden="true" tabindex="-1"><?php echo esc_textarea( self::report_markdown( $report ) ); ?></textarea>
		<p id="opro-empty-filter" class="opro-muted" hidden><?php esc_html_e( 'No hay hallazgos pendientes en esta categoría. Marcá "Mostrar lo que está bien" para ver todo.', 'optimizador-pro' ); ?></p>
		<?php
		$history = get_option( OPRO_Audit::HISTORY_OPTION, array() );
		if ( is_array( $history ) && count( $history ) > 1 ) {
			echo '<h2 class="opro-h2">' . esc_html__( 'Historial', 'optimizador-pro' ) . '</h2><table class="widefat striped opro-history"><thead><tr><th>' . esc_html__( 'Fecha', 'optimizador-pro' ) . '</th>';
			foreach ( $cats as $label ) {
				echo '<th>' . esc_html( $label ) . '</th>';
			}
			echo '<th>' . esc_html__( 'Respuesta', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( array_reverse( array_slice( $history, -8 ) ) as $h ) {
				echo '<tr><td>' . esc_html( wp_date( 'd/m H:i', $h['time'] ) ) . '</td>';
				foreach ( array_keys( $cats ) as $k ) {
					echo '<td>' . esc_html( isset( $h['scores'][ $k ] ) ? $h['scores'][ $k ] : '—' ) . '</td>';
				}
				echo '<td>' . esc_html( $h['ms'] ) . ' ms</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Informe en Markdown.
	 *
	 * @param array $report Informe.
	 * @return string
	 */
	private static function report_markdown( $report ) {
		$cats   = OPRO_Audit::categories();
		$labels = self::labels();
		$out    = array();
		/* translators: 1: url, 2: date */
		$out[] = '# ' . sprintf( __( 'Auditoría de %1$s — %2$s', 'optimizador-pro' ), $report['url'], wp_date( 'd/m/Y H:i', $report['time'] ) );
		$out[] = '';
		foreach ( $report['scores'] as $k => $v ) {
			$out[] = '- ' . ( isset( $cats[ $k ] ) ? $cats[ $k ] : $k ) . ': ' . $v . '/100';
		}
		$out[] = '';
		foreach ( array( 'fail', 'warn', 'info' ) as $status ) {
			$items = array_filter(
				$report['checks'],
				function ( $c ) use ( $status ) {
					return $c['status'] === $status;
				}
			);
			if ( ! $items ) {
				continue;
			}
			$out[] = '## ' . $labels['status'][ $status ];
			$out[] = '';
			foreach ( $items as $c ) {
				$out[] = '### ' . $c['title'] . ' (' . ( isset( $cats[ $c['cat'] ] ) ? $cats[ $c['cat'] ] : $c['cat'] ) . ', ' . strtolower( $labels['sev'][ $c['sev'] ] ) . ')';
				if ( $c['detail'] ) {
					$out[] = $c['detail'];
				}
				if ( $c['how'] ) {
					$out[] = '**' . __( 'Cómo solucionarlo', 'optimizador-pro' ) . ':** ' . $c['how'];
				}
				$out[] = '';
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * Pestaña Plan de acción.
	 */
	private static function render_plan() {
		$phases = OPRO_Plan::build();
		if ( null === $phases ) {
			echo '<div class="opro-empty"><p>' . esc_html__( 'El plan se arma a partir de la auditoría. Primero analizá el sitio.', 'optimizador-pro' ) . '</p><p><a class="button button-primary" href="' . esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'panel' ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Ir a la auditoría', 'optimizador-pro' ) . '</a></p></div>';
			return;
		}
		$prog    = OPRO_Plan::progress( $phases );
		$labels  = self::labels();
		$toggles = OPRO_Settings::toggles();
		$report  = OPRO_Audit::last_report();
		?>
		<div class="opro-hero">
			<div>
				<h2><?php esc_html_e( 'Plan de acción', 'optimizador-pro' ); ?></h2>
				<p><?php esc_html_e( 'Seguí las etapas en orden y marcá cada tarea al terminarla. Después de cada etapa, abrí el sitio en incógnito y revisá que nada se haya roto. Cuando vuelvas a analizar, lo resuelto se marca solo.', 'optimizador-pro' ); ?></p>
				<p class="opro-muted">
					<?php
					/* translators: %s: date */
					printf( esc_html__( 'Basado en el análisis del %s.', 'optimizador-pro' ), esc_html( wp_date( get_option( 'date_format' ) . ' H:i', $report['time'] ) ) );
					?>
				</p>
			</div>
			<div class="opro-hero-actions">
				<button type="button" class="button opro-copy-btn" data-target="opro-plan-md"><?php esc_html_e( 'Copiar plan', 'optimizador-pro' ); ?></button>
			</div>
		</div>
		<div class="opro-progressbar" role="progressbar" aria-labelledby="opro-plan-progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( $prog['percent'] ); ?>">
			<div class="opro-progressbar-fill" style="width:<?php echo esc_attr( $prog['percent'] ); ?>%"></div>
		</div>
		<p class="opro-progress-label" id="opro-plan-progress" aria-live="polite">
			<?php
			/* translators: 1: done, 2: total, 3: percent */
			printf( esc_html__( '%1$d de %2$d tareas completadas (%3$d%%)', 'optimizador-pro' ), (int) $prog['done'], (int) $prog['total'], (int) $prog['percent'] );
			?>
		</p>
		<?php
		$n = 0;
		foreach ( $phases as $key => $p ) {
			$pd = 0;
			foreach ( $p['tasks'] as $t ) {
				$pd += $t['done'] ? 1 : 0;
			}
			$complete = count( $p['tasks'] ) === $pd;
			?>
			<details class="opro-phase<?php echo $complete ? ' is-complete' : ''; ?>" <?php echo $complete ? '' : 'open'; ?>>
				<summary>
					<span class="opro-phase-num"><?php echo esc_html( $n ); ?></span>
					<span class="opro-phase-title"><?php echo esc_html( $p['title'] ); ?></span>
					<span class="opro-muted"><?php echo esc_html( $p['time'] ); ?></span>
					<span class="opro-phase-count"><?php echo esc_html( $pd . '/' . count( $p['tasks'] ) ); ?></span>
				</summary>
				<p class="opro-phase-intro"><?php echo esc_html( $p['intro'] ); ?></p>
				<ul class="opro-tasks">
					<?php
					foreach ( $p['tasks'] as $t ) {
						$cid    = 'opro-task-' . $t['id'];
						$locked = ! empty( $t['resolved'] ) || ! empty( $t['auto'] );
						?>
						<li class="opro-task<?php echo $t['done'] ? ' is-done' : ''; ?>">
							<input type="checkbox" id="<?php echo esc_attr( $cid ); ?>" class="opro-task-check" data-task="<?php echo esc_attr( $t['id'] ); ?>" <?php checked( $t['done'] ); ?> <?php disabled( $locked ); ?> />
							<div class="opro-task-body">
								<label for="<?php echo esc_attr( $cid ); ?>"><strong><?php echo esc_html( $t['title'] ); ?></strong></label>
								<?php if ( ! $t['done'] ) : ?>
									<span class="opro-sev sev-<?php echo esc_attr( $t['sev'] ); ?>"><?php echo esc_html( $labels['sev'][ $t['sev'] ] ); ?></span>
								<?php endif; ?>
								<?php if ( ! empty( $t['resolved'] ) ) : ?>
									<span class="opro-badge badge-ok"><?php esc_html_e( 'Resuelto ✓', 'optimizador-pro' ); ?></span>
								<?php endif; ?>
								<?php if ( $t['detail'] && ! $t['done'] ) : ?>
									<p class="opro-muted"><?php echo esc_html( $t['detail'] ); ?></p>
								<?php endif; ?>
								<?php if ( $t['how'] && ! $t['done'] ) : ?>
									<p class="opro-task-how"><?php echo esc_html( $t['how'] ); ?></p>
								<?php endif; ?>
								<?php if ( $t['fix'] && isset( $toggles[ $t['fix'] ] ) && ! $t['done'] && ! OPRO_Settings::on( $t['fix'] ) ) : ?>
									<button type="button" class="button button-small opro-fix-btn" data-fix="<?php echo esc_attr( $t['fix'] ); ?>"><?php esc_html_e( 'Arreglar', 'optimizador-pro' ); ?></button>
								<?php endif; ?>
								<?php
								if ( 0 === strpos( $t['id'], 'chk_' ) && ! $t['done'] ) {
									self::render_preset_button( substr( $t['id'], 4 ), 'warn', true );
								}
								?>
								<?php if ( 'st_baseline' === $t['id'] && ! $t['done'] ) : ?>
									<a class="button button-small" href="<?php echo esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'pagespeed' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Ir a PageSpeed', 'optimizador-pro' ); ?></a>
								<?php endif; ?>
								<?php if ( 0 === strpos( $t['id'], 'pg_' ) || 'st_pages' === $t['id'] ) : ?>
									<a class="button button-small" href="<?php echo esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'paginas' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Ir a Páginas', 'optimizador-pro' ); ?></a>
								<?php endif; ?>
							</div>
						</li>
						<?php
					}
					?>
				</ul>
			</details>
			<?php
			$n++;
		}
		echo '<textarea id="opro-plan-md" class="opro-hidden-md" readonly hidden aria-hidden="true" tabindex="-1">' . esc_textarea( OPRO_Plan::markdown( $phases ) ) . '</textarea>';
	}

	/**
	 * Pestaña Páginas.
	 */
	private static function render_pages() {
		$saved  = OPRO_Pages::saved();
		$labels = self::labels();
		$count  = count( OPRO_Pages::targets() );
		$writer = OPRO_Autofix::seo_writer();
		?>
		<div class="opro-hero">
			<div>
				<h2><?php esc_html_e( 'Páginas', 'optimizador-pro' ); ?></h2>
				<p>
					<?php
					/* translators: %d: count */
					printf( esc_html__( 'Revisa la home, las páginas publicadas y las últimas entradas (%d en total): title, meta description, H1, noindex, imágenes y velocidad. Para cada una propone un title y una meta description: copialos al plugin de SEO y ajustalos a tu estilo.', 'optimizador-pro' ), (int) $count );
					?>
				</p>
				<?php if ( $saved['time'] ) : ?>
					<p class="opro-muted">
						<?php
						/* translators: %s: date */
						printf( esc_html__( 'Último análisis: %s', 'optimizador-pro' ), esc_html( wp_date( get_option( 'date_format' ) . ' H:i', $saved['time'] ) ) );
						?>
					</p>
				<?php endif; ?>
			</div>
			<div class="opro-hero-actions">
				<button type="button" class="button button-primary button-hero" id="opro-pages-run"><?php echo $saved['pages'] ? esc_html__( 'Volver a analizar', 'optimizador-pro' ) : esc_html__( 'Analizar páginas', 'optimizador-pro' ); ?></button>
			</div>
		</div>
		<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>
		<?php
		if ( empty( $saved['pages'] ) ) {
			echo '<div class="opro-empty"><p>' . esc_html__( 'Todavía no se analizaron las páginas.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		$missing = 0;
		foreach ( $saved['pages'] as $pp ) {
			if ( 200 === (int) $pp['code'] && '' === (string) $pp['meta_desc'] && empty( $pp['applied']['desc'] ) && '' !== $pp['suggest']['desc'] ) {
				$missing++;
			}
		}
		if ( $writer ) {
			echo '<div class="opro-callout"><p>';
			/* translators: %s: SEO plugin */
			printf( esc_html__( 'Podés editar cada sugerencia y aplicarla directamente en %s con el botón "Aplicar". Cada cambio se puede deshacer en "Arreglos automáticos".', 'optimizador-pro' ), esc_html( OPRO_Autofix::seo_writer_name() ) );
			echo '</p>';
			if ( $missing ) {
				/* translators: %d: count */
				echo '<button type="button" class="button button-primary" id="opro-meta-bulk">' . esc_html( sprintf( _n( 'Aplicar la description sugerida a %d página sin description', 'Aplicar las descriptions sugeridas a %d páginas sin description', $missing, 'optimizador-pro' ), $missing ) ) . '</button>';
			}
			echo '</div>';
		} else {
			echo '<p class="opro-warning">' . esc_html__( 'Para aplicar las sugerencias automáticamente, activá el SEO propio en Optimizaciones → SEO (no instala nada) o usá Rank Math, Yoast SEO o SEOPress. Mientras tanto, podés copiarlas.', 'optimizador-pro' ) . '</p>';
		}
		$rank  = array( 'critico' => 0, 'alto' => 1, 'medio' => 2, 'bajo' => 3 );
		$pages = array_values( $saved['pages'] );
		usort(
			$pages,
			function ( $a, $b ) {
				return count( $b['issues'] ) - count( $a['issues'] );
			}
		);
		foreach ( $pages as $p ) {
			usort(
				$p['issues'],
				function ( $a, $b ) use ( $rank ) {
					return $rank[ $a['sev'] ] - $rank[ $b['sev'] ];
				}
			);
			$n_issues = count( $p['issues'] );
			?>
			<div class="opro-card opro-page">
				<div class="opro-page-head">
					<h3><?php echo esc_html( $p['label'] ); ?></h3>
					<span class="opro-badge <?php echo $n_issues ? 'badge-warn' : 'badge-ok'; ?>">
						<?php
						/* translators: %d: count */
						echo $n_issues ? esc_html( sprintf( _n( '%d mejora', '%d mejoras', $n_issues, 'optimizador-pro' ), $n_issues ) ) : esc_html__( 'Todo bien', 'optimizador-pro' );
						?>
					</span>
					<a href="<?php echo esc_url( $p['url'] ); ?>" target="_blank" rel="noopener" class="opro-muted"><?php echo esc_html( $p['url'] ); ?></a>
					<?php if ( $p['edit'] ) : ?>
						<a href="<?php echo esc_url( $p['edit'] ); ?>" class="button button-small"><?php esc_html_e( 'Editar', 'optimizador-pro' ); ?></a>
					<?php endif; ?>
				</div>
				<?php if ( $p['issues'] ) : ?>
					<ul class="opro-page-issues">
						<?php foreach ( $p['issues'] as $i ) : ?>
							<li><span class="opro-sev sev-<?php echo esc_attr( $i['sev'] ); ?>"><?php echo esc_html( $labels['sev'][ $i['sev'] ] ); ?></span> <?php echo esc_html( $i['text'] ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( $p['good'] ) : ?>
					<p class="opro-good">✓ <?php echo esc_html( implode( ' · ', $p['good'] ) ); ?></p>
				<?php endif; ?>
				<?php if ( 200 === (int) $p['code'] ) : ?>
					<table class="opro-suggest opro-suggest-page">
						<thead><tr><th></th><th><?php esc_html_e( 'Actual', 'optimizador-pro' ); ?></th><th><?php esc_html_e( 'Sugerido (revisalo)', 'optimizador-pro' ); ?></th></tr></thead>
						<tbody>
							<tr>
								<th><?php esc_html_e( 'Title', 'optimizador-pro' ); ?></th>
								<td><?php echo $p['title'] ? esc_html( $p['title'] ) . ' <span class="opro-muted">(' . esc_html( mb_strlen( $p['title'] ) ) . ')</span>' : '<em>' . esc_html__( 'vacío', 'optimizador-pro' ) . '</em>'; ?></td>
								<td><?php self::render_suggest_field( $p, 'title', $writer ); ?></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Meta description', 'optimizador-pro' ); ?></th>
								<td><?php echo $p['meta_desc'] ? esc_html( $p['meta_desc'] ) . ' <span class="opro-muted">(' . esc_html( mb_strlen( $p['meta_desc'] ) ) . ')</span>' : '<em>' . esc_html__( 'vacía', 'optimizador-pro' ) . '</em>'; ?></td>
								<td><?php self::render_suggest_field( $p, 'desc', $writer ); ?></td>
							</tr>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	/**
	 * Botón "Aplicar automáticamente" para un hallazgo, si corresponde.
	 *
	 * @param string $check_id Id del hallazgo.
	 * @param string $status   Estado.
	 * @param bool   $small    Botón chico.
	 */
	private static function render_preset_button( $check_id, $status, $small = false ) {
		if ( 'ok' === $status ) {
			return;
		}
		$preset = OPRO_Autofix::preset_for( $check_id );
		if ( ! $preset ) {
			return;
		}
		$cls = 'button ' . ( $small ? 'button-small ' : '' );
		$tab = add_query_arg( array( 'page' => self::SLUG, 'tab' => 'aplicar' ), admin_url( 'admin.php' ) );
		echo '<div class="opro-fix">';
		if ( 'oldurls' === $preset ) {
			echo '<button type="button" class="' . esc_attr( $cls ) . 'button-primary opro-preset-btn" data-preset="oldurls" data-confirm="' . esc_attr__( '¿Reemplazar las direcciones viejas por la actual en todos los diseños de Elementor? Usa la herramienta oficial de Elementor y NO se puede deshacer: hacé un backup de la base de datos antes.', 'optimizador-pro' ) . '">' . esc_html__( 'Reemplazar URL vieja', 'optimizador-pro' ) . '</button>';
		} elseif ( in_array( $preset, array( 'lscache', 'elementor', 'astra', 'wpfc', 'elfonts', 'lcp' ), true ) ) {
			echo '<button type="button" class="' . esc_attr( $cls ) . 'button-primary opro-preset-btn" data-preset="' . esc_attr( $preset ) . '">' . esc_html__( 'Aplicar automáticamente', 'optimizador-pro' ) . '</button>';
			echo ' <a href="' . esc_url( $tab ) . '" class="opro-muted">' . esc_html__( 'Ver qué cambia', 'optimizador-pro' ) . '</a>';
		} elseif ( 'snippets' === $preset ) {
			echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $tab . '#opro-snippets' ) . '">' . esc_html__( 'Revisar snippets duplicados', 'optimizador-pro' ) . '</a>';
		} elseif ( 'security' === $preset ) {
			echo '<a class="' . esc_attr( $cls ) . 'button-primary" href="' . esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'seguridad' ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Ir a Seguridad', 'optimizador-pro' ) . '</a>';
		} elseif ( 'pages' === $preset ) {
			echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'paginas' ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Aplicar el texto sugerido', 'optimizador-pro' ) . '</a>';
		}
		echo '</div>';
	}

	/**
	 * Campo editable de sugerencia (title o description) con botones Copiar y Aplicar.
	 *
	 * @param array  $p      Página.
	 * @param string $field  title|desc.
	 * @param string $writer Plugin de SEO compatible.
	 */
	private static function render_suggest_field( $p, $field, $writer ) {
		$value   = isset( $p['applied'][ $field ] ) ? $p['applied'][ $field ] : $p['suggest'][ $field ];
		$applied = isset( $p['applied'][ $field ] );
		$fid     = 'opro-sg-' . $field . '-' . (int) $p['id'];
		$label   = 'title' === $field ? __( 'Title sugerido', 'optimizador-pro' ) : __( 'Meta description sugerida', 'optimizador-pro' );
		echo '<label class="screen-reader-text" for="' . esc_attr( $fid ) . '">' . esc_html( $label ) . '</label>';
		if ( 'title' === $field ) {
			echo '<input type="text" id="' . esc_attr( $fid ) . '" class="opro-sg-input" maxlength="120" value="' . esc_attr( $value ) . '" />';
		} else {
			echo '<textarea id="' . esc_attr( $fid ) . '" class="opro-sg-input" rows="3" maxlength="320">' . esc_textarea( $value ) . '</textarea>';
		}
		echo '<div class="opro-sg-actions"><span class="opro-muted opro-sg-count" data-for="' . esc_attr( $fid ) . '">' . esc_html( mb_strlen( $value ) ) . '</span> ';
		echo '<button type="button" class="button-link opro-copy-field" data-for="' . esc_attr( $fid ) . '">' . esc_html__( 'Copiar', 'optimizador-pro' ) . '</button>';
		if ( $writer ) {
			echo ' <button type="button" class="button button-small opro-apply-meta' . ( $applied ? ' is-done' : '' ) . '" data-for="' . esc_attr( $fid ) . '" data-post="' . esc_attr( (int) $p['id'] ) . '" data-field="' . esc_attr( $field ) . '">' . ( $applied ? esc_html__( 'Aplicado ✓', 'optimizador-pro' ) : esc_html__( 'Aplicar', 'optimizador-pro' ) ) . '</button>';
		}
		echo '</div>';
	}

	/**
	 * Pestaña Arreglos automáticos.
	 */
	private static function render_autofix() {
		$history = OPRO_Changes::all();
		?>
		<div class="opro-hero">
			<div>
				<h2><?php esc_html_e( 'Arreglos automáticos', 'optimizador-pro' ); ?></h2>
				<p><?php esc_html_e( 'Cambios que el plugin puede hacer por vos en LiteSpeed Cache, Elementor, Astra y los snippets de seguimiento. Antes de cada cambio se guarda la configuración anterior: si algo no te gusta, usá "Deshacer" en el historial de abajo.', 'optimizador-pro' ); ?></p>
				<p class="opro-muted"><?php esc_html_e( 'Recomendación: hacé un backup antes y revisá el sitio en incógnito después de cada cambio.', 'optimizador-pro' ); ?></p>
			</div>
		</div>

		<div class="opro-card">
			<h2>LiteSpeed Cache</h2>
			<?php
			if ( ! defined( 'LSCWP_V' ) ) {
				echo '<p class="opro-muted">' . esc_html__( 'LiteSpeed Cache no está activo.', 'optimizador-pro' ) . '</p>';
			} elseif ( ! OPRO_Autofix::lscache_available() ) {
				echo '<p class="opro-warning">' . esc_html__( 'Esta versión de LiteSpeed Cache no permite cambios automáticos. Configuralo a mano con la tabla de abajo.', 'optimizador-pro' ) . '</p>';
			}
			if ( defined( 'LSCWP_V' ) ) {
				$status  = OPRO_Autofix::lscache_status();
				$pending = 0;
				echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Opción', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Actual', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Recomendado', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
				foreach ( $status as $s ) {
					if ( ! $s['exists'] ) {
						continue;
					}
					$pending += $s['ok'] ? 0 : 1;
					echo '<tr><td>' . esc_html( $s['label'] ) . '</td><td>' . esc_html( self::fmt_value( $s['current'] ) ) . '</td><td>' . ( $s['ok'] ? '<span class="opro-good">✓</span>' : '<strong>' . esc_html( self::fmt_value( $s['target'] ) ) . '</strong>' ) . '</td></tr>';
				}
				echo '</tbody></table>';
				echo '<p class="opro-muted">' . esc_html__( 'No se activan CSS crítico, UCSS, VPI ni Modo invitado porque requieren la clave gratuita de QUIC.cloud: activalos a mano después, de a uno. Si después de aplicar algo deja de funcionar (menú, slider, formulario), deshacé el cambio o agregá ese script a las exclusiones de JS diferido.', 'optimizador-pro' ) . '</p>';
				if ( OPRO_Autofix::other_page_cache() ) {
					echo '<p class="opro-warning">' . esc_html__( 'Hay otro plugin de caché de página activo: no se activa la caché de LiteSpeed para no duplicar. Dejá uno solo.', 'optimizador-pro' ) . '</p>';
				}
				if ( $pending && OPRO_Autofix::lscache_available() ) {
					/* translators: %d: count */
					echo '<button type="button" class="button button-primary opro-preset-btn" data-preset="lscache">' . esc_html( sprintf( _n( 'Aplicar %d cambio', 'Aplicar %d cambios', $pending, 'optimizador-pro' ), $pending ) ) . '</button>';
				} elseif ( ! $pending ) {
					echo '<p class="opro-good">✓ ' . esc_html__( 'Configuración recomendada aplicada.', 'optimizador-pro' ) . '</p>';
				}
			}
			?>
		</div>

		<?php
		$wpfc = OPRO_Cache::wpfc_review();
		if ( is_array( $wpfc ) ) :
			$auto_pending = 0;
			?>
			<div class="opro-card" id="opro-wpfc">
				<h2>WP Fastest Cache</h2>
				<p class="opro-muted"><?php esc_html_e( 'Configuración recomendada para Elementor y Astra en hosting compartido.', 'optimizador-pro' ); ?></p>
				<table class="opro-suggest"><thead><tr><th><?php esc_html_e( 'Opción', 'optimizador-pro' ); ?></th><th><?php esc_html_e( 'Actual', 'optimizador-pro' ); ?></th><th><?php esc_html_e( 'Recomendado', 'optimizador-pro' ); ?></th><th><?php esc_html_e( 'Por qué', 'optimizador-pro' ); ?></th></tr></thead><tbody>
				<?php
				foreach ( $wpfc as $r ) {
					if ( ! $r['ok'] && $r['auto'] ) {
						$auto_pending++;
					}
					$yes = __( 'Sí', 'optimizador-pro' );
					$no  = __( 'No', 'optimizador-pro' );
					echo '<tr><td>' . esc_html( $r['label'] ) . '</td><td>' . esc_html( $r['current'] ? $yes : $no ) . '</td><td>' . ( $r['ok'] ? '<span class="opro-good">✓</span>' : '<strong>' . esc_html( $r['target'] ? $yes : $no ) . '</strong>' . ( $r['auto'] ? '' : ' <span class="opro-muted">(' . esc_html__( 'a mano', 'optimizador-pro' ) . ')</span>' ) ) . '</td><td class="opro-muted">' . esc_html( $r['why'] ) . '</td></tr>';
				}
				?>
				</tbody></table>
				<p>
					<?php if ( $auto_pending ) : ?>
						<button type="button" class="button button-primary opro-preset-btn" data-preset="wpfc">
							<?php
							/* translators: %d: count */
							echo esc_html( sprintf( _n( 'Aplicar %d ajuste', 'Aplicar %d ajustes', $auto_pending, 'optimizador-pro' ), $auto_pending ) );
							?>
						</button>
					<?php else : ?>
						<span class="opro-good">✓ <?php esc_html_e( 'Lo que se puede cambiar automáticamente ya está bien.', 'optimizador-pro' ); ?></span>
					<?php endif; ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wpfastestcacheoptions' ) ); ?>"><?php esc_html_e( 'Abrir WP Fastest Cache', 'optimizador-pro' ); ?></a>
				</p>
				<p class="opro-muted"><?php esc_html_e( 'Las opciones "a mano" (sistema de caché, precargar, Gzip, caché del navegador) se cambian en WP Fastest Cache porque escriben el .htaccess o una tarea programada. Las funciones Premium (lazy load, aplazar JS, fuentes de Google) las podés reemplazar gratis con Optimizador Pro → Optimizaciones → Rendimiento.', 'optimizador-pro' ); ?></p>
			</div>
		<?php endif; ?>
		<div class="opro-card">
			<h2>Elementor</h2>
			<?php
			if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
				echo '<p class="opro-muted">' . esc_html__( 'Elementor no está activo.', 'optimizador-pro' ) . '</p>';
			} else {
				$pending = OPRO_Autofix::elementor_pending();
				if ( $pending ) {
					echo '<ul class="opro-list">';
					foreach ( $pending as $def ) {
						echo '<li>' . esc_html( $def[1] ) . '</li>';
					}
					echo '</ul><button type="button" class="button button-primary opro-preset-btn" data-preset="elementor">' . esc_html__( 'Aplicar ajustes de Elementor', 'optimizador-pro' ) . '</button>';
				} else {
					echo '<p class="opro-good">✓ ' . esc_html__( 'Ajustes de rendimiento de Elementor correctos.', 'optimizador-pro' ) . '</p>';
				}
			}
			?>
		</div>

		<div class="opro-card">
			<h2>Astra</h2>
			<?php
			if ( 'astra' !== get_template() ) {
				echo '<p class="opro-muted">' . esc_html__( 'El tema activo no es Astra.', 'optimizador-pro' ) . '</p>';
			} else {
				$pending = OPRO_Autofix::astra_pending();
				if ( $pending ) {
					echo '<ul class="opro-list">';
					foreach ( $pending as $label ) {
						echo '<li>' . esc_html( $label ) . '</li>';
					}
					echo '</ul><button type="button" class="button button-primary opro-preset-btn" data-preset="astra">' . esc_html__( 'Aplicar fuentes locales en Astra', 'optimizador-pro' ) . '</button>';
				} else {
					echo '<p class="opro-good">✓ ' . esc_html__( 'Fuentes de Astra optimizadas.', 'optimizador-pro' ) . '</p>';
				}
			}
			?>
		</div>

		<div class="opro-card" id="opro-snippets">
			<h2><?php esc_html_e( 'Snippets de seguimiento y schema', 'optimizador-pro' ); ?></h2>
			<p class="opro-muted"><?php esc_html_e( 'Códigos de WPCode y de "Código personalizado" de Elementor que insertan analítica, píxeles o schema. Si un mismo ID aparece en dos lugares (o también lo carga GTM o este plugin), desactivá la copia sobrante.', 'optimizador-pro' ); ?></p>
			<?php
			$snips = OPRO_Autofix::tracking_snippets();
			if ( ! $snips ) {
				echo '<p class="opro-muted">' . esc_html__( 'No se encontraron snippets de seguimiento en WPCode ni en Elementor. Si el código está en el tema, en Site Kit o en otro plugin, hay que quitarlo desde ahí.', 'optimizador-pro' ) . '</p>';
			} else {
				$id_count = array();
				foreach ( $snips as $sn ) {
					if ( $sn['active'] ) {
						foreach ( $sn['ids'] as $tid ) {
							$id_count[ $tid ] = isset( $id_count[ $tid ] ) ? $id_count[ $tid ] + 1 : 1;
						}
					}
				}
				$own_gtm = OPRO_Settings::on( 'gtm' ) ? OPRO_Settings::get( 'gtm_id' ) : '';
				echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Snippet', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Inserta', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Estado', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
				foreach ( $snips as $sn ) {
					$dupe = false;
					foreach ( $sn['ids'] as $tid ) {
						if ( ( isset( $id_count[ $tid ] ) && $id_count[ $tid ] > 1 ) || ( $own_gtm && $own_gtm === $tid ) ) {
							$dupe = true;
						}
					}
					echo '<tr><td><strong>' . esc_html( $sn['title'] ) . '</strong><br><span class="opro-muted">' . esc_html( $sn['source'] ) . '</span>';
					if ( $sn['edit'] ) {
						echo ' · <a href="' . esc_url( $sn['edit'] ) . '">' . esc_html__( 'Ver código', 'optimizador-pro' ) . '</a>';
					}
					echo '</td><td>' . esc_html( implode( ', ', $sn['found'] ) ) . ( $sn['ids'] ? '<br><code>' . esc_html( implode( ' ', $sn['ids'] ) ) . '</code>' : '' ) . ( $dupe && $sn['active'] ? '<br><span class="opro-badge badge-warn">' . esc_html__( 'Posible duplicado', 'optimizador-pro' ) . '</span>' : '' ) . '</td>';
					echo '<td>' . ( $sn['active'] ? esc_html__( 'Activo', 'optimizador-pro' ) : esc_html__( 'Inactivo', 'optimizador-pro' ) ) . '</td>';
					if ( ! empty( $sn['php'] ) ) {
						echo '<td><span class="opro-muted">' . esc_html__( 'Snippet PHP: gestionalo desde WPCode', 'optimizador-pro' ) . '</span></td></tr>';
					} else {
						echo '<td><button type="button" class="button button-small opro-snippet-btn" data-id="' . esc_attr( $sn['id'] ) . '" data-active="' . ( $sn['active'] ? '0' : '1' ) . '">' . ( $sn['active'] ? esc_html__( 'Desactivar', 'optimizador-pro' ) : esc_html__( 'Activar', 'optimizador-pro' ) ) . '</button></td></tr>';
					}
				}
				echo '</tbody></table>';
			}
			?>
		</div>

		<div class="opro-card" id="opro-history">
			<h2><?php esc_html_e( 'Historial de cambios', 'optimizador-pro' ); ?></h2>
			<?php
			if ( ! $history ) {
				echo '<p class="opro-muted">' . esc_html__( 'Todavía no se hizo ningún cambio automático.', 'optimizador-pro' ) . '</p>';
			} else {
				echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Fecha', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Cambio', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
				foreach ( $history as $h ) {
					echo '<tr' . ( $h['undone'] ? ' class="is-undone"' : '' ) . '><td>' . esc_html( wp_date( 'd/m/Y H:i', $h['time'] ) ) . '</td><td><strong>' . esc_html( $h['label'] ) . '</strong>';
					if ( ! empty( $h['after'] ) ) {
						echo '<br><span class="opro-muted">' . esc_html( implode( ' · ', array_slice( (array) $h['after'], 0, 12 ) ) ) . '</span>';
					}
					echo '</td><td>';
					if ( $h['undone'] ) {
						echo '<span class="opro-muted">' . esc_html__( 'Deshecho', 'optimizador-pro' ) . '</span>';
					} elseif ( 'note' === ( $h['type'] ?? '' ) ) {
						echo '<span class="opro-muted">' . esc_html__( 'Para volver atrás, restaurá una copia de seguridad', 'optimizador-pro' ) . '</span>';
					} else {
						echo '<button type="button" class="button button-small opro-undo-btn" data-change="' . esc_attr( $h['id'] ) . '">' . esc_html__( 'Deshacer', 'optimizador-pro' ) . '</button>';
					}
					echo '</td></tr>';
				}
				echo '</tbody></table>';
				echo '<p class="opro-muted">' . esc_html__( 'Si después de un cambio automático modificaste lo mismo a mano, "Deshacer" respeta tu edición y no la pisa.', 'optimizador-pro' ) . '</p>';
			}
			?>
		</div>
		<?php
	}

	/**
	 * Fecha corta.
	 *
	 * @param int $t Timestamp.
	 * @return string
	 */
	private static function dt( $t ) {
		return $t ? wp_date( 'd/m/Y H:i', (int) $t ) : '—';
	}

	/**
	 * Tamaño legible.
	 *
	 * @param int $b Bytes.
	 * @return string
	 */
	private static function sz( $b ) {
		return size_format( (int) $b, 0 );
	}

	/**
	 * Tabla de archivos (ruta, fecha, tamaño) con botón de cuarentena opcional.
	 *
	 * @param array $files Lista de file_info.
	 * @param bool  $quar  Mostrar cuarentena.
	 * @param int   $max   Máximo de filas.
	 */
	private static function file_table( $files, $quar = true, $max = 60 ) {
		echo '<table class="opro-suggest opro-files"><thead><tr><th>' . esc_html__( 'Archivo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Modificado', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Tamaño', 'optimizador-pro' ) . '</th>' . ( $quar ? '<th></th>' : '' ) . '</tr></thead><tbody>';
		foreach ( array_slice( $files, 0, $max ) as $f ) {
			echo '<tr><td><code>' . esc_html( $f['path'] ) . '</code></td><td>' . esc_html( self::dt( $f['mtime'] ) ) . '</td><td>' . esc_html( self::sz( $f['size'] ) ) . '</td>';
			if ( 'log' === $quar ) {
				echo '<td><button type="button" class="button button-small opro-dellog-btn" data-path="' . esc_attr( $f['path'] ) . '">' . esc_html__( 'Borrar', 'optimizador-pro' ) . '</button></td>';
			} elseif ( $quar ) {
				echo '<td><button type="button" class="button button-small opro-quar-btn" data-path="' . esc_attr( $f['path'] ) . '">' . esc_html__( 'Cuarentena', 'optimizador-pro' ) . '</button></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		if ( count( $files ) > $max ) {
			/* translators: %d: count */
			echo '<p class="opro-muted">' . esc_html( sprintf( __( '… y %d más.', 'optimizador-pro' ), count( $files ) - $max ) ) . '</p>';
		}
	}

	/**
	 * Bloque "Reinstalar el núcleo de WordPress".
	 *
	 * @param array|null $core Último resultado de integridad.
	 */
	private static function render_core_reinstall( $core ) {
		$n = is_array( $core ) ? count( (array) $core['modified'] ) + count( (array) $core['missing'] ) : 0;
		echo '<div class="opro-reinstall">';
		echo '<h3>' . esc_html__( 'Recuperar los archivos originales de WordPress', 'optimizador-pro' ) . '</h3>';
		echo '<p class="opro-muted">' . esc_html__( 'No toca la base de datos (páginas, diseños de Elementor, ajustes, usuarios), ni wp-content (tema, plugins, imágenes), ni wp-config.php, ni .htaccess. Los archivos que sobran (puertas traseras agregadas) no se borran: mandalos a cuarentena.', 'optimizador-pro' ) . '</p>';
		if ( $n ) {
			/* translators: %d: count */
			echo '<p><button type="button" class="button button-primary" id="opro-core-repair">' . esc_html( sprintf( _n( 'Reparar %d archivo (recomendado)', 'Reparar %d archivos (recomendado)', $n, 'optimizador-pro' ), $n ) ) . '</button> ';
			echo '<span class="opro-muted">' . esc_html__( 'Descarga solo los archivos alterados o faltantes desde WordPress.org, los valida con la suma oficial y los reemplaza de a pocos. Liviano: funciona en hosting compartido. Se puede deshacer.', 'optimizador-pro' ) . '</span></p>';
		} else {
			echo '<p class="opro-good">✓ ' . esc_html__( 'No hay archivos del núcleo modificados ni faltantes para reparar.', 'optimizador-pro' ) . '</p>';
		}
		$can = self::can_reinstall_core();
		echo '<details class="opro-how"><summary>' . esc_html__( 'Reinstalación completa (proceso oficial de WordPress)', 'optimizador-pro' ) . '</summary>';
		echo '<p class="opro-warning">' . esc_html__( 'Descarga y descomprime todo WordPress (unos 30 MB). En hosting compartido con poco tiempo o memoria de PHP puede quedar la pantalla en blanco a mitad de camino. Usala solo si la reparación no alcanza, y con backup.', 'optimizador-pro' ) . '</p>';
		if ( true !== $can ) {
			echo '<p class="opro-muted">' . esc_html( $can ) . '</p></details></div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( '¿Reinstalar WordPress completo ahora? Tu contenido y diseño no se tocan. El sitio entra en mantenimiento unos segundos.', 'optimizador-pro' ) ) ) . ');">';
		echo '<input type="hidden" name="action" value="opro_core_reinstall" />';
		wp_nonce_field( 'opro_core_reinstall' );
		/* translators: %s: version */
		echo '<button type="submit" class="button">' . esc_html( sprintf( __( 'Reinstalar WordPress %s completo', 'optimizador-pro' ), get_bloginfo( 'version' ) ) ) . '</button>';
		echo '</form></details></div>';
	}

	/**
	 * Pestaña Seguridad.
	 */
	private static function render_security() {
		$st       = OPRO_Security::state();
		$mon      = OPRO_Monitor::config();
		$hard     = OPRO_Hardening::status();
		$siblings = OPRO_Security::sibling_roots();
		$labels   = self::labels();
		$h_done   = count(
			array_filter(
				$hard,
				function ( $h ) {
					return 'pending' !== $h['status'];
				}
			)
		);
		?>
		<div class="opro-hero">
			<div>
				<h2><?php esc_html_e( 'Seguridad', 'optimizador-pro' ); ?></h2>
				<p><?php esc_html_e( 'Integridad de WordPress y plugins, escáner de código malicioso, base de datos, blindaje del servidor y monitor de cambios. El plugin solo lee los archivos que analiza: nunca los ejecuta.', 'optimizador-pro' ); ?></p>
			</div>
		</div>
		<?php if ( true === OPRO_Security::storage_exposed() ) : ?>
			<p class="opro-warning"><?php esc_html_e( 'Tu servidor no respeta .htaccess en uploads (probablemente Nginx): la carpeta privada del plugin se puede pedir desde la web. Los datos están protegidos (se guardan como PHP que no muestra nada), pero conviene pedirle al hosting una regla "location ~ /opro-private- { deny all; }".', 'optimizador-pro' ); ?></p>
		<?php endif; ?>
		<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>

		<div class="opro-stats">
			<div class="opro-stat"><span><?php esc_html_e( 'Integridad', 'optimizador-pro' ); ?></span><strong><?php echo empty( $st['core_time'] ) ? esc_html__( 'Sin verificar', 'optimizador-pro' ) : esc_html( (int) $st['core_issues'] . ' ' . __( 'a revisar', 'optimizador-pro' ) ); ?></strong></div>
			<div class="opro-stat"><span><?php esc_html_e( 'Escáner', 'optimizador-pro' ); ?></span><strong><?php echo empty( $st['scan_time'] ) ? esc_html__( 'Nunca', 'optimizador-pro' ) : esc_html( (int) $st['scan_serious'] . ' ' . __( 'graves', 'optimizador-pro' ) . ' · ' . self::dt( $st['scan_time'] ) ); ?></strong></div>
			<div class="opro-stat"><span><?php esc_html_e( 'Monitor', 'optimizador-pro' ); ?></span><strong><?php echo $mon['enabled'] ? esc_html__( 'Activo', 'optimizador-pro' ) . ' · ' . esc_html( self::dt( $mon['last'] ) ) : esc_html__( 'Desactivado', 'optimizador-pro' ); ?></strong></div>
			<div class="opro-stat"><span><?php esc_html_e( 'Blindaje', 'optimizador-pro' ); ?></span><strong><?php echo esc_html( $h_done . ' / ' . count( $hard ) ); ?></strong></div>
		</div>

		<details class="opro-card opro-guide">
			<summary><strong><?php esc_html_e( 'Si aparecen carpetas o archivos que vuelven después de borrarlos', 'optimizador-pro' ); ?></strong></summary>
			<ol>
				<li><?php esc_html_e( 'Activá el monitor de cambios (abajo): te avisa por email la hora exacta en que aparece algo nuevo.', 'optimizador-pro' ); ?></li>
				<li><?php esc_html_e( 'Con esa hora, en cPanel → "Registros de acceso sin procesar", buscá qué petición hubo en ese minuto. Suele ser un POST a un .php desconocido: esa es la puerta trasera.', 'optimizador-pro' ); ?></li>
				<li><?php esc_html_e( 'Si no hubo ninguna petición, revisá cPanel → "Trabajos de Cron": un comando con wget, curl, php o texto en base64 que no creaste es el regenerador.', 'optimizador-pro' ); ?></li>
				<li><?php esc_html_e( 'Escaneá incluyendo los otros sitios de la cuenta: un sitio infectado reinfecta a todos los de la misma cuenta del hosting.', 'optimizador-pro' ); ?></li>
				<li><?php esc_html_e( 'Limpieza: cuarentena de lo sospechoso, reinstalar WordPress, plugins y temas desde fuentes oficiales (nada "nulled"), cambiar contraseñas de cPanel, FTP, base de datos y administradores, y cambiar las claves de wp-config.php. Todo en todos los sitios de la cuenta, el mismo día.', 'optimizador-pro' ); ?></li>
			</ol>
		</details>

		<div class="opro-card" id="opro-integrity">
			<h2><?php esc_html_e( 'Integridad de WordPress y plugins', 'optimizador-pro' ); ?></h2>
			<p class="opro-muted"><?php esc_html_e( 'Compara cada archivo con el original de WordPress.org y lista lo que sobra: archivos dentro de wp-admin y wp-includes que no son de WordPress, y carpetas o archivos desconocidos en la raíz.', 'optimizador-pro' ); ?></p>
			<button type="button" class="button button-primary" id="opro-sec-integrity"><?php esc_html_e( 'Verificar integridad', 'optimizador-pro' ); ?></button>
			<?php
			$core = OPRO_Security::get( 'integrity-core', null );
			if ( is_array( $core ) ) {
				/* translators: 1: date, 2: version */
				echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Última verificación: %1$s (WordPress %2$s).', 'optimizador-pro' ), self::dt( $core['time'] ), $core['version'] ) ) . '</p>';
				if ( $core['root_dirs'] ) {
					echo '<h3>' . esc_html__( 'Carpetas que no son de WordPress en la raíz', 'optimizador-pro' ) . '</h3><table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Carpeta', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Creada/modificada', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Contenido', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
					foreach ( $core['root_dirs'] as $d ) {
						echo '<tr><td><code>' . esc_html( $d['name'] ) . '/</code>' . ( $d['is_wp'] ? ' <span class="opro-badge badge-info">' . esc_html__( 'otro sitio WordPress', 'optimizador-pro' ) . '</span>' : ' <span class="opro-badge badge-warn">' . esc_html__( 'revisar', 'optimizador-pro' ) . '</span>' ) . '</td><td>' . esc_html( self::dt( $d['mtime'] ) ) . '</td><td class="opro-muted">' . esc_html( implode( ', ', $d['children'] ) . ( $d['count'] > count( $d['children'] ) ? ' …' : '' ) ) . '</td></tr>';
					}
					echo '</tbody></table><p class="opro-muted">' . esc_html__( 'Si una carpeta no es de un sitio tuyo ni de una herramienta que reconozcas, anotá su fecha: es la pista para buscar en los registros de acceso. Escaneala con el escáner antes de borrarla.', 'optimizador-pro' ) . '</p>';
				}
				if ( $core['root_files'] ) {
					echo '<h3>' . esc_html__( 'Archivos desconocidos en la raíz', 'optimizador-pro' ) . '</h3>';
					self::file_table( $core['root_files'] );
				}
				if ( $core['modified'] ) {
					echo '<h3 class="opro-danger-text">' . esc_html__( 'Archivos del núcleo modificados', 'optimizador-pro' ) . '</h3>';
					self::file_table( $core['modified'], false );
					echo '<p class="opro-muted">' . esc_html__( 'Solución: reinstalar el núcleo (botón de abajo).', 'optimizador-pro' ) . '</p>';
				}
				// Los registros de errores se separan (también en resultados guardados por versiones anteriores).
				$logs = isset( $core['logs'] ) ? (array) $core['logs'] : array();
				foreach ( array( 'unknown', 'root_files' ) as $lk ) {
					foreach ( $core[ $lk ] as $li => $lf ) {
						if ( OPRO_Security::is_log_info( $lf ) ) {
							$logs[] = $lf;
							unset( $core[ $lk ][ $li ] );
						}
					}
					$core[ $lk ] = array_values( $core[ $lk ] );
				}
				if ( $core['unknown'] ) {
					echo '<h3 class="opro-danger-text">' . esc_html__( 'Archivos que no son de WordPress dentro de wp-admin / wp-includes', 'optimizador-pro' ) . '</h3>';
					self::file_table( $core['unknown'], true, 300 );
				}
				if ( $logs ) {
					$lsize = array_sum( wp_list_pluck( $logs, 'size' ) );
					/* translators: 1: count, 2: size */
					echo '<h3>' . esc_html( sprintf( __( 'Registros de errores de PHP (%1$d, %2$s)', 'optimizador-pro' ), count( $logs ), self::sz( $lsize ) ) ) . '</h3>';
					echo '<p class="opro-muted">' . esc_html__( 'No son malware: el servidor los crea cuando hay errores o avisos de PHP. Se pueden borrar sin riesgo (seleccioná todos y "Borrar"). Si uno vuelve a crecer rápido, hay un plugin o tema generando errores: abrilo desde el administrador de archivos del hosting y mirá las últimas líneas.', 'optimizador-pro' ) . '</p>';
					self::file_table( $logs, 'log', 300 );
				}
				if ( $core['missing'] ) {
					/* translators: %d: count */
					echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Faltan %d archivos del núcleo (se recuperan reinstalando WordPress).', 'optimizador-pro' ), count( $core['missing'] ) ) ) . '</p>';
				}
				if ( ! $core['root_dirs'] && ! $core['root_files'] && ! $core['modified'] && ! $core['unknown'] ) {
					echo '<p class="opro-good">✓ ' . esc_html__( 'El núcleo coincide con el original y no hay archivos extraños en la raíz.', 'optimizador-pro' ) . '</p>';
				}
			}
			self::render_core_reinstall( is_array( $core ) ? $core : null );
			$plugins = OPRO_Security::get( 'integrity-plugins', array() );
			if ( $plugins ) {
				echo '<h3>' . esc_html__( 'Plugins y temas', 'optimizador-pro' ) . '</h3><p class="opro-muted">' . esc_html__( 'Con el Vigilante semanal encendido se comparan solos una vez por semana y llega un correo si aparece algo distinto.', 'optimizador-pro' ) . '</p><table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Componente', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Resultado', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
				foreach ( $plugins as $pl ) {
					$txt = array(
						'ok'           => '<span class="opro-good">✓ ' . esc_html__( 'Igual al original', 'optimizador-pro' ) . '</span>',
						'unverifiable' => '<span class="opro-muted">' . esc_html__( 'No verificable (no está en WordPress.org: premium o descargado de otro lado; si es "nulled", es un riesgo)', 'optimizador-pro' ) . '</span>',
						'error'        => '<span class="opro-muted">' . esc_html__( 'No se pudo consultar', 'optimizador-pro' ) . '</span>',
						'changed'      => '<span class="opro-badge badge-fail">' . esc_html__( 'Modificado', 'optimizador-pro' ) . '</span>',
					);
					echo '<tr><td><strong>' . esc_html( $pl['name'] ) . '</strong> <span class="opro-muted">' . esc_html( $pl['version'] ) . '</span></td><td>' . $txt[ $pl['status'] ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado arriba.
					if ( 'changed' === $pl['status'] ) {
						echo '<br>';
						foreach ( array_slice( array_merge( $pl['modified'], $pl['unknown'] ), 0, 8 ) as $f ) {
							echo '<code>' . esc_html( $f['path'] ) . '</code> <span class="opro-muted">' . esc_html( self::dt( $f['mtime'] ) ) . '</span><br>';
						}
						echo '<button type="button" class="button button-small button-primary opro-as-op" data-op="it_fix" data-id="' . esc_attr( $pl['slug'] ) . '" data-confirm="' . esc_attr__( 'Se reemplaza por el original de la misma versión. Se pierden los cambios hechos a mano en esos archivos (la versión de ahora se guarda 14 días). Si el sitio se rompe, vuelve atrás solo. ¿Continuar?', 'optimizador-pro' ) . '">' . esc_html__( 'Reponer el original', 'optimizador-pro' ) . '</button> <button type="button" class="button-link opro-as-op" data-op="it_ok" data-id="' . esc_attr( $pl['slug'] ) . '" data-confirm="' . esc_attr__( '¿Reconocés estos cambios? No se vuelve a avisar mientras esos archivos sigan iguales.', 'optimizador-pro' ) . '">' . esc_html__( 'Los cambios son nuestros', 'optimizador-pro' ) . '</button>';
					}
					echo '</td></tr>';
				}
				echo '</tbody></table>';
			}
			?>
		</div>

		<div class="opro-card" id="opro-scanner">
			<h2><?php esc_html_e( 'Escáner de código malicioso', 'optimizador-pro' ); ?></h2>
			<p class="opro-muted"><?php esc_html_e( 'Busca puertas traseras, web shells, código ofuscado, PHP en uploads, archivos ocultos, .user.ini / .htaccess manipulados y JavaScript inyectado. Escanea por partes para no superar los límites del hosting.', 'optimizador-pro' ); ?></p>
			<?php if ( $siblings ) : ?>
				<label class="opro-inline"><input type="checkbox" id="opro-scan-siblings" <?php checked( ! empty( $st['scan_siblings'] ) ); ?> />
					<?php
					/* translators: %d: count */
					printf( esc_html( _n( 'Incluir %d sitio WordPress más de la misma cuenta (recomendado si se reinfecta)', 'Incluir los otros %d sitios WordPress de la misma cuenta (recomendado si se reinfecta)', count( $siblings ), 'optimizador-pro' ) ), count( $siblings ) );
					?>
				</label>
			<?php endif; ?>
			<p><button type="button" class="button button-primary" id="opro-sec-scan"><?php esc_html_e( 'Escanear archivos', 'optimizador-pro' ); ?></button></p>
			<?php
			$res = OPRO_Security::get( 'scan-results', null );
			if ( is_array( $res ) ) {
				/* translators: 1: date, 2: files */
				echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Último escaneo: %1$s · %2$d archivos revisados.', 'optimizador-pro' ), self::dt( $res['time'] ), (int) $res['done'] ) ) . ( empty( $res['finished'] ) ? ' <strong>' . esc_html__( '(incompleto: volvé a escanear)', 'optimizador-pro' ) . '</strong>' : '' ) . '</p>';
				if ( empty( $res['findings'] ) ) {
					echo '<p class="opro-good">✓ ' . esc_html__( 'No se encontraron archivos sospechosos.', 'optimizador-pro' ) . '</p>';
				} else {
					echo '<table class="opro-suggest opro-findings-table"><thead><tr><th>' . esc_html__( 'Gravedad', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Archivo y motivo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Modificado', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
					foreach ( array_slice( $res['findings'], 0, 300 ) as $f ) {
						echo '<tr><td><span class="opro-sev sev-' . esc_attr( $f['sev'] ) . '">' . esc_html( $labels['sev'][ $f['sev'] ] ) . '</span></td><td><code>' . esc_html( $f['path'] ) . '</code> <span class="opro-muted">' . esc_html( self::sz( $f['size'] ) ) . '</span><ul class="opro-reasons">';
						foreach ( $f['reasons'] as $r ) {
							echo '<li>' . esc_html( $r ) . '</li>';
						}
						echo '</ul>';
						if ( $f['snippet'] ) {
							echo '<details><summary>' . esc_html__( 'Ver fragmento', 'optimizador-pro' ) . '</summary><pre class="opro-code">' . esc_html( $f['snippet'] ) . '</pre></details>';
						}
						echo '</td><td>' . esc_html( self::dt( $f['mtime'] ) ) . '</td><td class="opro-actions"><button type="button" class="button button-small opro-quar-btn" data-path="' . esc_attr( $f['path'] ) . '">' . esc_html__( 'Cuarentena', 'optimizador-pro' ) . '</button> <button type="button" class="button-link opro-ignore-btn" data-path="' . esc_attr( $f['path'] ) . '">' . esc_html__( 'Es legítimo', 'optimizador-pro' ) . '</button></td></tr>';
					}
					echo '</tbody></table>';
					echo '<p class="opro-muted">' . esc_html__( 'Puede haber falsos positivos (algunos plugins legítimos usan base64 o eval). Si reconocés el archivo, marcalo como legítimo: se vuelve a avisar si cambia. Ante la duda, cuarentena: se puede restaurar.', 'optimizador-pro' ) . '</p>';
				}
			}
			?>
		</div>

		<div class="opro-card" id="opro-db">
			<h2><?php esc_html_e( 'Base de datos, administradores y tareas programadas', 'optimizador-pro' ); ?></h2>
			<button type="button" class="button button-primary" id="opro-sec-db"><?php esc_html_e( 'Revisar', 'optimizador-pro' ); ?></button>
			<?php
			$db = OPRO_Security::get( 'database', null );
			if ( is_array( $db ) ) {
				echo '<p class="opro-muted">' . esc_html( sprintf( /* translators: %s: date */ __( 'Última revisión: %s', 'optimizador-pro' ), self::dt( $db['time'] ) ) ) . '</p>';
				echo '<h3>' . esc_html__( 'Administradores', 'optimizador-pro' ) . '</h3><table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Usuario', 'optimizador-pro' ) . '</th><th>Email</th><th>' . esc_html__( 'Alta', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
				foreach ( $db['admins'] as $a ) {
					echo '<tr><td><strong>' . esc_html( $a['login'] ) . '</strong>' . ( $a['suspect'] ? ' <span class="opro-badge badge-fail">' . esc_html__( 'nombre sospechoso', 'optimizador-pro' ) . '</span>' : '' ) . ( $a['recent'] ? ' <span class="opro-badge badge-warn">' . esc_html__( 'creado hace menos de 30 días', 'optimizador-pro' ) . '</span>' : '' ) . '</td><td>' . esc_html( $a['email'] ) . '</td><td>' . esc_html( self::dt( $a['reg'] ) ) . '</td></tr>';
				}
				echo '</tbody></table><p class="opro-muted">' . esc_html__( 'Si hay un administrador que no reconocés, eliminalo (Usuarios) y cambiá todas las contraseñas: alguien tuvo acceso.', 'optimizador-pro' ) . '</p>';

				$opts = array_filter(
					$db['options'],
					function ( $o ) {
						return ! $o['known'];
					}
				);
				if ( $opts || $db['posts'] ) {
					echo '<h3 class="opro-danger-text">' . esc_html__( 'Código sospechoso en la base de datos', 'optimizador-pro' ) . '</h3><ul>';
					foreach ( $opts as $o ) {
						echo '<li>' . esc_html__( 'Opción', 'optimizador-pro' ) . ' <code>' . esc_html( $o['name'] ) . '</code><details><summary>' . esc_html__( 'Ver fragmento', 'optimizador-pro' ) . '</summary><pre class="opro-code">' . esc_html( $o['snippet'] ) . '</pre></details></li>';
					}
					foreach ( $db['posts'] as $po ) {
						echo '<li>' . esc_html( $po['type'] ) . ' #' . esc_html( $po['id'] ) . ' — ' . esc_html( $po['title'] ) . ' <a href="' . esc_url( get_edit_post_link( $po['id'], 'raw' ) ) . '">' . esc_html__( 'Editar', 'optimizador-pro' ) . '</a><details><summary>' . esc_html__( 'Ver fragmento', 'optimizador-pro' ) . '</summary><pre class="opro-code">' . esc_html( $po['snippet'] ) . '</pre></details></li>';
					}
					echo '</ul><p class="opro-muted">' . esc_html__( 'Revisalos con cuidado (algunos widgets o constructores guardan JavaScript legítimo). Si es malicioso, borralo desde el editor correspondiente o pedí ayuda antes de tocar la base de datos.', 'optimizador-pro' ) . '</p>';
				} else {
					echo '<p class="opro-good">✓ ' . esc_html__( 'No se encontró código sospechoso en opciones ni contenidos.', 'optimizador-pro' ) . '</p>';
				}

				echo '<h3>' . esc_html__( 'Tareas programadas de WordPress (WP-Cron)', 'optimizador-pro' ) . '</h3><table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Tarea', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Frecuencia', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Próxima', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
				foreach ( array_slice( $db['cron'], 0, 80 ) as $c ) {
					$core_hook = (bool) preg_match( '/^(wp_|delete_expired_transients|recovery_mode_clean_expired_keys|opro_)/', $c['hook'] ) && ! $c['suspect'];
					$del       = ( ! $core_hook && ! empty( $c['sig'] ) ) ? '<button type="button" class="button button-small opro-cron-del' . ( $c['suspect'] ? ' button-primary' : '' ) . '" data-hook="' . esc_attr( $c['hook'] ) . '" data-sig="' . esc_attr( $c['sig'] ) . '">' . esc_html__( 'Eliminar', 'optimizador-pro' ) . '</button>' : '';
					$badge = $c['suspect'] ? ' <span class="opro-badge badge-fail">' . esc_html__( 'sospechosa', 'optimizador-pro' ) . '</span>' : ( ( $c['orphan'] && ! $c['known'] ) ? ' <span class="opro-badge badge-warn">' . esc_html__( 'sin dueño', 'optimizador-pro' ) . '</span>' : '' );
					echo '<tr><td><code>' . esc_html( $c['hook'] ) . '</code>' . $badge . ( $c['suspect'] && '[]' !== $c['args'] ? '<br><span class="opro-muted">' . esc_html( $c['args'] ) . '</span>' : '' ) . '</td><td>' . esc_html( $c['schedule'] ) . '</td><td>' . esc_html( self::dt( $c['next'] ) ) . '</td><td class="opro-actions">' . $del . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $badge se arma con esc_html.
				}
				echo '</tbody></table><p class="opro-muted">' . esc_html__( '"Sin dueño" suele ser de un plugin ya desinstalado: se puede eliminar sin problema. "Sospechosa" merece revisión: eliminala con el botón (queda en el historial de Arreglos automáticos para deshacerlo). Las tareas propias de WordPress no se pueden eliminar desde acá. Ojo: los crons del cPanel no aparecen acá; revisalos en cPanel → Trabajos de Cron.', 'optimizador-pro' ) . '</p>';
			}
			?>
		</div>

		<div class="opro-card" id="opro-hardening">
			<h2><?php esc_html_e( 'Blindaje del servidor', 'optimizador-pro' ); ?></h2>
			<?php if ( ! OPRO_Hardening::supported() ) : ?>
				<p class="opro-warning"><?php esc_html_e( 'El servidor es Nginx y no usa .htaccess: pedile al hosting que aplique estas reglas.', 'optimizador-pro' ); ?></p>
			<?php endif; ?>
			<p class="opro-muted"><?php esc_html_e( 'Reglas en .htaccess entre marcas propias. Después de aplicar cada una se verifica que el sitio responda; si da error, se revierte sola. Si tu panel (por ejemplo WP Toolkit) ya aplicó una medida equivalente, figura como "Ya aplicada".', 'optimizador-pro' ); ?></p>
			<table class="opro-suggest"><tbody>
				<?php
				foreach ( $hard as $key => $h ) {
					echo '<tr><td><strong>' . esc_html( $h['label'] ) . '</strong><br><span class="opro-muted">' . esc_html( $h['desc'] ) . '</span></td><td class="opro-actions">';
					if ( 'plugin' === $h['status'] ) {
						echo '<span class="opro-good">✓ ' . esc_html__( 'Aplicada', 'optimizador-pro' ) . '</span> <button type="button" class="button-link opro-hard-btn" data-key="' . esc_attr( $key ) . '" data-on="0">' . esc_html__( 'Quitar', 'optimizador-pro' ) . '</button>';
					} elseif ( 'existing' === $h['status'] ) {
						echo '<span class="opro-good">✓ ' . esc_html__( 'Ya aplicada', 'optimizador-pro' ) . '</span>';
					} elseif ( ! $h['writable'] ) {
						echo '<span class="opro-muted">' . esc_html__( '.htaccess sin permiso de escritura', 'optimizador-pro' ) . '</span>';
					} else {
						echo '<button type="button" class="button button-primary button-small opro-hard-btn" data-key="' . esc_attr( $key ) . '" data-on="1">' . esc_html__( 'Aplicar', 'optimizador-pro' ) . '</button>';
					}
					echo '</td></tr>';
				}
				?>
			</tbody></table>
			<p class="opro-muted"><?php esc_html_e( 'XML-RPC, enumeración de usuarios, versión de WordPress y editor de archivos se activan en la pestaña Optimizaciones.', 'optimizador-pro' ); ?></p>
		</div>

		<div class="opro-card" id="opro-monitor">
			<h2><?php esc_html_e( 'Monitor de cambios', 'optimizador-pro' ); ?></h2>
			<p class="opro-muted"><?php esc_html_e( 'Guarda una foto de todos los archivos y la compara cada pocas horas. Si aparece una carpeta o un archivo de código nuevo, o se modifica uno, te avisa por email con la hora exacta. Las imágenes de uploads y las cachés se ignoran.', 'optimizador-pro' ); ?></p>
			<?php self::form_open( 'seguridad' ); ?>
			<div class="opro-fields">
				<label class="opro-inline"><input type="checkbox" name="mon_enabled" value="1" <?php checked( $mon['enabled'] ); ?> /> <?php esc_html_e( 'Activar el monitor', 'optimizador-pro' ); ?></label>
				<label><?php esc_html_e( 'Email para alertas', 'optimizador-pro' ); ?> <input type="email" name="mon_email" value="<?php echo esc_attr( $mon['email'] ); ?>" /></label>
				<label><?php esc_html_e( 'Frecuencia', 'optimizador-pro' ); ?>
					<select name="mon_interval">
						<?php
						foreach ( array( 3, 6, 12, 24 ) as $hrs ) {
							/* translators: %d: hours */
							echo '<option value="' . esc_attr( $hrs ) . '" ' . selected( (int) $mon['interval'], $hrs, false ) . '>' . esc_html( sprintf( __( 'Cada %d horas', 'optimizador-pro' ), $hrs ) ) . '</option>';
						}
						?>
					</select>
				</label>
				<?php if ( $siblings ) : ?>
					<label class="opro-inline"><input type="checkbox" name="mon_siblings" value="1" <?php checked( $mon['siblings'] ); ?> /> <?php esc_html_e( 'Vigilar también los otros sitios de la cuenta', 'optimizador-pro' ); ?></label>
				<?php endif; ?>
			</div>
			<?php submit_button( __( 'Guardar monitor', 'optimizador-pro' ), 'secondary' ); ?>
			</form>
			<p>
				<button type="button" class="button" id="opro-mon-check"><?php esc_html_e( 'Revisar ahora', 'optimizador-pro' ); ?></button>
				<button type="button" class="button" id="opro-mon-baseline"><?php esc_html_e( 'Aceptar el estado actual como normal (nueva foto)', 'optimizador-pro' ); ?></button>
			</p>
			<p class="opro-muted">
				<?php
				/* translators: 1: date, 2: count */
				printf( esc_html__( 'Foto de referencia: %1$s (%2$d archivos). WP-Cron depende de las visitas: para que revise a horario, configurá un cron real en cPanel que llame a wp-cron.php.', 'optimizador-pro' ), esc_html( self::dt( $mon['base_time'] ) ), (int) $mon['files'] );
				?>
			</p>
			<?php
			$log = OPRO_Monitor::log();
			if ( $log ) {
				echo '<h3>' . esc_html__( 'Detecciones', 'optimizador-pro' ) . '</h3>';
				foreach ( array_slice( $log, 0, 10 ) as $ev ) {
					/* translators: 1: date, 2: new, 3: modified, 4: deleted, 5: dirs */
					$sum = sprintf( __( '%1$s — %2$d nuevos, %3$d modificados, %4$d borrados, %5$d carpetas nuevas', 'optimizador-pro' ), self::dt( $ev['time'] ), $ev['counts'][0], $ev['counts'][1], $ev['counts'][2], $ev['counts'][3] );
					echo '<details class="opro-event"><summary>' . esc_html( $sum ) . ( $ev['serious'] ? ' <span class="opro-badge badge-fail">' . esc_html__( 'revisar', 'optimizador-pro' ) . '</span>' : '' ) . ( $ev['by_update'] ? ' <span class="opro-badge badge-info">' . esc_html__( 'hubo una actualización', 'optimizador-pro' ) . '</span>' : '' ) . '</summary>';
					foreach ( array( 'dirs' => __( 'Carpetas nuevas', 'optimizador-pro' ), 'new' => __( 'Archivos nuevos', 'optimizador-pro' ), 'modified' => __( 'Modificados', 'optimizador-pro' ), 'deleted' => __( 'Borrados', 'optimizador-pro' ) ) as $k => $title ) {
						if ( empty( $ev[ $k ] ) ) {
							continue;
						}
						echo '<p><strong>' . esc_html( $title ) . '</strong></p><ul class="opro-reasons">';
						foreach ( array_slice( $ev[ $k ], 0, 40 ) as $row ) {
							echo '<li><code>' . esc_html( $row[0] ) . '</code>' . ( $row[1] ? ' <span class="opro-muted">' . esc_html( wp_date( 'd/m/Y H:i:s', $row[1] ) ) . '</span>' : '' ) . '</li>';
						}
						echo '</ul>';
					}
					echo '</details>';
				}
			}
			?>
		</div>

		<div class="opro-card" id="opro-quarantine">
			<h2><?php esc_html_e( 'Cuarentena', 'optimizador-pro' ); ?></h2>
			<?php
			$q = OPRO_Security::get( 'quarantine', array() );
			if ( ! $q ) {
				echo '<p class="opro-muted">' . esc_html__( 'No hay archivos en cuarentena.', 'optimizador-pro' ) . '</p>';
			} else {
				echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Archivo original', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Fecha', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
				foreach ( $q as $item ) {
					echo '<tr><td><code>' . esc_html( $item['rel'] ) . '</code> <span class="opro-muted">' . esc_html( self::sz( $item['size'] ) ) . '</span></td><td>' . esc_html( self::dt( $item['time'] ) ) . '</td><td class="opro-actions"><button type="button" class="button button-small opro-restore-btn" data-id="' . esc_attr( $item['id'] ) . '">' . esc_html__( 'Restaurar', 'optimizador-pro' ) . '</button> <button type="button" class="button-link opro-purge-btn" data-id="' . esc_attr( $item['id'] ) . '">' . esc_html__( 'Eliminar definitivamente', 'optimizador-pro' ) . '</button></td></tr>';
				}
				echo '</tbody></table><p class="opro-muted">' . esc_html__( 'Los archivos en cuarentena no se ejecutan. Esperá unos días con el sitio funcionando bien antes de eliminarlos.', 'optimizador-pro' ) . '</p>';
			}
			?>
		</div>
		<?php
	}

	/**
	 * Valor legible.
	 *
	 * @param mixed $v Valor.
	 * @return string
	 */
	private static function fmt_value( $v ) {
		if ( null === $v ) {
			return '—';
		}
		if ( is_bool( $v ) ) {
			return $v ? 'ON' : 'OFF';
		}
		if ( is_numeric( $v ) && in_array( (int) $v, array( 0, 1 ), true ) && (string) (int) $v === (string) $v ) {
			return (int) $v ? 'ON' : 'OFF';
		}
		return is_scalar( $v ) ? (string) $v : wp_json_encode( $v );
	}

	/**
	 * Pestaña PageSpeed.
	 */
	private static function render_pagespeed() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo elige qué medición mostrar.
		$page  = OPRO_Why::page( isset( $_GET['pagina'] ) ? sanitize_text_field( wp_unslash( $_GET['pagina'] ) ) : '' );
		$saved = OPRO_Why::results( $page );
		$names = array(
			'performance'    => __( 'Rendimiento', 'optimizador-pro' ),
			'accessibility'  => __( 'Accesibilidad', 'optimizador-pro' ),
			'best-practices' => __( 'Buenas prácticas', 'optimizador-pro' ),
			'seo'            => 'SEO',
		);
		?>
		<div class="opro-hero">
			<div>
				<h2><?php esc_html_e( 'Qué frena el puntaje', 'optimizador-pro' ); ?></h2>
				<p><?php esc_html_e( 'Mide con Google (lo mismo que pagespeed.web.dev) y te dice cuántos puntos perdés, por qué y qué plugin o archivo lo causa. El puntaje cambia entre mediciones: medí 2 o 3 veces antes de sacar conclusiones.', 'optimizador-pro' ); ?></p>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="opro-why-page"><input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>"><input type="hidden" name="tab" value="pagespeed"><label for="opro-why-url"><?php esc_html_e( 'Página', 'optimizador-pro' ); ?></label> <input type="url" id="opro-why-url" name="pagina" list="opro-why-urls" value="<?php echo esc_attr( $page ); ?>"><datalist id="opro-why-urls"><?php foreach ( OPRO_Weight::targets() as $t ) { echo '<option value="' . esc_attr( $t['url'] ) . '">' . esc_html( $t['label'] ) . '</option>'; } ?></datalist> <button class="button"><?php esc_html_e( 'Ver', 'optimizador-pro' ); ?></button></form>
				<?php if ( ! OPRO_Settings::get( 'psi_key' ) ) : ?>
					<p><strong><?php esc_html_e( 'Falta la clave gratuita de Google.', 'optimizador-pro' ); ?></strong> <?php esc_html_e( 'Sin ella, Google casi siempre rechaza la medición. La misma sirve para todos tus sitios.', 'optimizador-pro' ); ?> <a href="https://developers.google.com/speed/docs/insights/v5/get-started" target="_blank" rel="noopener"><?php esc_html_e( 'Pedirla a Google', 'optimizador-pro' ); ?></a> · <a href="<?php echo esc_url( OPRO_Onboarding::tab_url( 'ajustes' ) ); ?>"><?php esc_html_e( 'Cargarla en Ajustes', 'optimizador-pro' ); ?></a></p>
				<?php endif; ?>
			</div>
			<div class="opro-hero-actions">
				<button type="button" class="button button-primary button-hero opro-psi" data-strategy="mobile"><?php esc_html_e( 'Analizar móvil', 'optimizador-pro' ); ?></button>
				<button type="button" class="button button-hero opro-psi" data-strategy="desktop"><?php esc_html_e( 'Analizar escritorio', 'optimizador-pro' ); ?></button>
			</div>
		</div>
		<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>
		<?php
		$open = true;
		foreach ( array( 'mobile' => __( 'Móvil', 'optimizador-pro' ), 'desktop' => __( 'Escritorio', 'optimizador-pro' ) ) as $key => $title ) {
			if ( ! empty( $saved[ $key ] ) ) {
				OPRO_Why::card( $saved[ $key ], $title, $open );
				$open = false;
			}
		}
		OPRO_RUM::render();
		?>
		<div class="opro-psi-grid">
		<?php
		foreach ( array( 'mobile' => __( 'Móvil', 'optimizador-pro' ), 'desktop' => __( 'Escritorio', 'optimizador-pro' ) ) as $key => $title ) {
			echo '<div class="opro-card"><h2>' . esc_html( $title ) . '</h2>';
			if ( empty( $saved[ $key ] ) ) {
				echo '<p class="opro-muted">' . esc_html__( 'Sin datos todavía.', 'optimizador-pro' ) . '</p></div>';
				continue;
			}
			$r = $saved[ $key ];
			/* translators: %s: date */
			echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Medido: %s', 'optimizador-pro' ), wp_date( 'd/m/Y H:i', $r['time'] ) ) ) . '</p>';
			echo '<div class="opro-scores opro-scores-small">';
			foreach ( $names as $k => $label ) {
				$s = isset( $r['scores'][ $k ] ) ? $r['scores'][ $k ] : null;
				echo '<div class="opro-score ' . esc_attr( self::score_class( $s ) ) . '"><span class="opro-score-num">' . esc_html( null === $s ? '—' : $s ) . '</span><span class="opro-score-label">' . esc_html( $label ) . '</span></div>';
			}
			echo '</div>';
			if ( $r['field'] ) {
				echo '<h3>' . esc_html__( 'Usuarios reales (Core Web Vitals, 28 días)', 'optimizador-pro' ) . '</h3><ul class="opro-metrics">';
				foreach ( $r['field'] as $m ) {
					$cls = 'FAST' === $m['category'] ? 'good' : ( 'AVERAGE' === $m['category'] ? 'mid' : 'bad' );
					echo '<li class="' . esc_attr( $cls ) . '"><span>' . esc_html( $m['label'] ) . '</span><strong>' . esc_html( $m['value'] ) . '</strong></li>';
				}
				echo '</ul>';
			} else {
				echo '<p class="opro-muted">' . esc_html__( 'Google todavía no tiene datos de usuarios reales para este sitio (hace falta tráfico suficiente).', 'optimizador-pro' ) . '</p>';
			}
			echo '<h3>' . esc_html__( 'Laboratorio', 'optimizador-pro' ) . '</h3><ul class="opro-metrics">';
			foreach ( $r['lab'] as $m ) {
				$cls = null === $m['score'] ? 'na' : ( $m['score'] >= 0.9 ? 'good' : ( $m['score'] >= 0.5 ? 'mid' : 'bad' ) );
				echo '<li class="' . esc_attr( $cls ) . '"><span>' . esc_html( $m['label'] ) . '</span><strong>' . esc_html( $m['value'] ) . '</strong></li>';
			}
			echo '</ul>';
			if ( $r['lcp_el'] ) {
				echo '<h3>' . esc_html__( 'Elemento LCP', 'optimizador-pro' ) . '</h3><code class="opro-code">' . esc_html( $r['lcp_el'] ) . '</code>';
			}
			if ( $r['opps'] ) {
				echo '<h3>' . esc_html__( 'Qué mejorar (según Google)', 'optimizador-pro' ) . '</h3><ol class="opro-opps">';
				foreach ( $r['opps'] as $o ) {
					echo '<li>' . esc_html( $o['title'] ) . ( $o['display'] ? ' <span class="opro-muted">— ' . esc_html( $o['display'] ) . '</span>' : '' ) . '</li>';
				}
				echo '</ol>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Abre un formulario de guardado.
	 *
	 * @param string $tab Pestaña.
	 */
	private static function form_open( $tab ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="opro-form">';
		echo '<input type="hidden" name="action" value="opro_save" />';
		echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" />';
		wp_nonce_field( 'opro_save' );
	}

	/**
	 * Pestaña Optimizaciones.
	 */
	private static function render_optimizations() {
		$groups  = array(
			'rendimiento' => __( 'Rendimiento', 'optimizador-pro' ),
			'limpieza'    => __( 'Limpieza de WordPress', 'optimizador-pro' ),
			'imagenes'    => __( 'Imágenes', 'optimizador-pro' ),
			'seo'         => __( 'SEO', 'optimizador-pro' ),
			'geo'         => __( 'GEO', 'optimizador-pro' ),
			'seguridad'   => __( 'Seguridad', 'optimizador-pro' ),
		);
		$toggles = OPRO_Settings::toggles();
		$all     = OPRO_Settings::all();
		echo '<p class="opro-intro">' . esc_html__( 'Todas son reversibles: si algo se ve mal, desactivá la última que cambiaste. Estas optimizaciones complementan a LiteSpeed Cache (no minifican ni combinan CSS/JS, para no chocar con él).', 'optimizador-pro' ) . '</p>';
		$test = OPRO_Settings::test_mode();
		$optv = $test ? $all['test_opt'] : $all['opt'];
		echo '<div class="opro-card opro-test-card' . ( $test ? ' is-on' : '' ) . '" id="opro-test">';
		if ( $test ) {
			$diff = OPRO_Settings::test_diff();
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- OPRO_UI::icon() devuelve SVG fijo.
			echo '<h2>' . OPRO_UI::icon( 'prueba' ) . esc_html__( 'Modo prueba activo', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Los interruptores que cambies se aplican solo a vos (administradores con la sesión iniciada). Los visitantes siguen viendo lo publicado. Abrí el sitio en otra pestaña, revisá que todo funcione y después aplicalo a todos.', 'optimizador-pro' ) . '</p>';
			if ( $diff ) {
				echo '<ul class="opro-list">';
				foreach ( $diff as $k => $v ) {
					echo '<li>' . ( $v ? '<span class="opro-good">' . esc_html__( 'Activar', 'optimizador-pro' ) . '</span>' : '<span class="opro-warning-text">' . esc_html__( 'Desactivar', 'optimizador-pro' ) . '</span>' ) . ': ' . esc_html( $toggles[ $k ]['label'] ) . '</li>';
				}
				echo '</ul>';
			} else {
				echo '<p class="opro-muted">' . esc_html__( 'Todavía no cambiaste nada respecto de lo publicado.', 'optimizador-pro' ) . '</p>';
			}
			echo '<p class="opro-actions"><a class="button" href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ver el sitio en prueba', 'optimizador-pro' ) . '</a> <button type="button" class="button button-primary opro-as-op" data-op="test_apply"' . ( $diff ? '' : ' disabled' ) . '>' . esc_html__( 'Aplicar a todos', 'optimizador-pro' ) . '</button> <button type="button" class="button opro-as-op" data-op="test_discard">' . esc_html__( 'Descartar la prueba', 'optimizador-pro' ) . '</button></p>';
		} else {
			echo '<h2>' . esc_html__( 'Probar antes de activar', 'optimizador-pro' ) . '</h2><p class="opro-muted">' . esc_html__( 'Con el modo prueba, los cambios de esta pantalla se ven solo con tu sesión iniciada hasta que toques "Aplicar a todos". Ideal para "CSS asíncrono", "Retrasar scripts" o "Diferir JavaScript".', 'optimizador-pro' ) . '</p><p><button type="button" class="button opro-as-op" data-op="test_start">' . esc_html__( 'Empezar modo prueba', 'optimizador-pro' ) . '</button></p>';
		}
		echo '</div>';
		self::form_open( 'optimizaciones' );
		$on = count( array_filter( array_intersect_key( $optv, $toggles ) ) );
		echo '<div class="opro-tfilter" id="opro-tfilter" hidden><label class="screen-reader-text" for="opro-tfilter-q">' . esc_html__( 'Filtrar interruptores por nombre', 'optimizador-pro' ) . '</label><input type="search" id="opro-tfilter-q" placeholder="' . esc_attr__( 'Filtrar por nombre…', 'optimizador-pro' ) . '" autocomplete="off" />';
		echo '<div class="opro-seg" role="group" aria-label="' . esc_attr__( 'Mostrar', 'optimizador-pro' ) . '"><button type="button" data-show="all" aria-pressed="true">' . esc_html__( 'Todos', 'optimizador-pro' ) . ' <span>' . count( $toggles ) . '</span></button><button type="button" data-show="on" aria-pressed="false">' . esc_html__( 'Encendidos', 'optimizador-pro' ) . ' <span>' . (int) $on . '</span></button><button type="button" data-show="off" aria-pressed="false">' . esc_html__( 'Apagados', 'optimizador-pro' ) . ' <span>' . ( count( $toggles ) - (int) $on ) . '</span></button></div>';
		echo '<p class="opro-tfilter-none" role="status" hidden>' . esc_html__( 'Ningún interruptor coincide con el filtro.', 'optimizador-pro' ) . '</p></div>';
		foreach ( $groups as $g => $title ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- OPRO_UI::icon() devuelve SVG fijo.
			echo '<div class="opro-card opro-tgroup"><h2>' . OPRO_UI::icon( 'g_' . $g ) . esc_html( $title ) . '</h2><div class="opro-toggles">';
			foreach ( $toggles as $key => $t ) {
				if ( $t['group'] !== $g ) {
					continue;
				}
				$id = 'opro_opt_' . $key;
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- OPRO_UI::icon() devuelve SVG fijo.
				echo '<div class="opro-toggle" id="opro-t-' . esc_attr( $key ) . '"><span class="opro-toggle-ico">' . OPRO_UI::icon( $key ) . '</span>';
				echo '<div class="opro-toggle-body"><label for="' . esc_attr( $id ) . '"><strong>' . esc_html( $t['label'] ) . '</strong></label> <span class="opro-risk risk-' . esc_attr( $t['risk'] ) . '">' . esc_html__( 'riesgo', 'optimizador-pro' ) . ' ' . esc_html( $t['risk'] ) . '</span><p class="opro-muted">' . esc_html( $t['desc'] ) . '</p></div>';
				echo '<label class="opro-switch" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="opt[' . esc_attr( $key ) . ']" value="1"' . checked( ! empty( $optv[ $key ] ), true, false ) . ' /><span class="opro-slider" aria-hidden="true"></span></label>';
				echo '</div>';
			}
			echo '</div>';
			if ( 'imagenes' === $g ) {
				self::render_webp();
				echo '<div class="opro-fields">';
				echo '<label>' . esc_html__( 'Ancho máximo al subir (px)', 'optimizador-pro' ) . ' <input type="number" min="800" max="4000" step="100" name="img_max_width" value="' . esc_attr( $all['img_max_width'] ) . '" /></label>';
				echo '<label>' . esc_html__( 'Calidad JPEG/WebP (50–100)', 'optimizador-pro' ) . ' <input type="number" min="50" max="100" name="jpeg_quality" value="' . esc_attr( $all['jpeg_quality'] ) . '" /></label>';
				echo '</div>';
			}
			if ( 'rendimiento' === $g ) {
				echo '<details class="opro-how"><summary>' . esc_html__( 'Ajustes avanzados de retraso, diferido y CSS asíncrono', 'optimizador-pro' ) . '</summary>';
				echo '<p><label for="opro-delay-list"><strong>' . esc_html__( 'Scripts a retrasar', 'optimizador-pro' ) . '</strong> — ' . esc_html__( 'uno por línea: una parte de la URL o del código (vacío = lista recomendada).', 'optimizador-pro' ) . '</label></p>';
				echo '<textarea id="opro-delay-list" name="delay_list" rows="6" class="large-text code" placeholder="' . esc_attr( OPRO_Speed::default_delay_list() ) . '">' . esc_textarea( $all['delay_list'] ) . '</textarea>';
				echo '<p><label for="opro-async-list"><strong>' . esc_html__( 'Hojas de estilo asíncronas', 'optimizador-pro' ) . '</strong> — ' . esc_html__( 'una por línea: una parte de la dirección del CSS (vacío = lista recomendada).', 'optimizador-pro' ) . '</label></p>';
				echo '<textarea id="opro-async-list" name="async_css_list" rows="6" class="large-text code" placeholder="' . esc_attr( OPRO_Speed::default_async_list() ) . '">' . esc_textarea( $all['async_css_list'] ) . '</textarea>';
				echo '<p><label for="opro-defer-ex"><strong>' . esc_html__( 'No diferir estos scripts', 'optimizador-pro' ) . '</strong> — ' . esc_html__( 'identificadores separados por coma (los ves en el código fuente como id="nombre-js": poné solo "nombre").', 'optimizador-pro' ) . '</label></p>';
				echo '<input type="text" id="opro-defer-ex" name="defer_exclude" class="large-text code" value="' . esc_attr( $all['defer_exclude'] ) . '" placeholder="elementor-frontend, swiper" />';
				echo '</details>';
			}
			if ( 'limpieza' === $g ) {
				$dc = false;
				foreach ( (array) get_option( 'active_plugins', array() ) as $ap ) {
					if ( 0 === strpos( $ap, 'disable-comments/' ) ) {
						$dc = true;
					}
				}
				if ( $dc ) {
					echo '<p class="opro-warning">' . ( ! empty( $all['opt']['disable_comments'] ) ? esc_html__( 'Los comentarios ya están desactivados desde Optimizador Pro: podés desactivar y borrar el plugin Disable Comments.', 'optimizador-pro' ) : esc_html__( 'Tenés el plugin Disable Comments: activá "Desactivar los comentarios en todo el sitio", guardá y después desactivá y borrá ese plugin.', 'optimizador-pro' ) ) . '</p>';
				}
			}
			if ( 'rendimiento' === $g && OPRO_Settings::on( 'gtm' ) && ! $all['gtm_id'] ) {
				echo '<p class="opro-warning">' . esc_html__( 'GTM está activado pero falta el ID del contenedor (pestaña "SEO y GEO").', 'optimizador-pro' ) . '</p>';
			}
			echo '</div>';
		}
		echo '<div class="opro-savebar"><span class="opro-savebar-text" role="status" data-one="' . esc_attr__( '1 cambio sin guardar', 'optimizador-pro' ) . '" data-many="' . esc_attr__( '%d cambios sin guardar', 'optimizador-pro' ) . '"></span>';
		submit_button( __( 'Guardar optimizaciones', 'optimizador-pro' ) );
		echo '</div>';
		echo '</form>';
	}

	/**
	 * Pestaña SEO y GEO.
	 */
	private static function render_seo() {
		$all    = OPRO_Settings::all();
		$s      = $all['schema'];
		$report = OPRO_Audit::last_report();
		self::form_open( 'seo' );
		$home_seo = OPRO_SEO_Meta::home();
		?>
		<div class="opro-card" id="opro-seo-own">
			<h2><?php esc_html_e( 'SEO propio', 'optimizador-pro' ); ?></h2>
			<?php if ( OPRO_SEO_GEO::seo_plugin_active() ) : ?>
				<p class="opro-muted"><?php esc_html_e( 'Hay un plugin de SEO activo: el SEO propio queda apagado para no duplicar titles y metas.', 'optimizador-pro' ); ?></p>
			<?php elseif ( OPRO_SEO_Meta::active() ) : ?>
				<p class="opro-good">✓ <?php esc_html_e( 'Activo. Editá el title, la description y el noindex de cada página en su editor (caja "SEO") o aplicá las sugerencias desde la pestaña Páginas.', 'optimizador-pro' ); ?></p>
				<?php if ( 'page' !== get_option( 'show_on_front' ) ) : ?>
					<div class="opro-fields">
						<label><?php esc_html_e( 'Title de la portada', 'optimizador-pro' ); ?> <input type="text" name="seo_home_title" class="regular-text" maxlength="120" value="<?php echo esc_attr( $home_seo['title'] ); ?>" /></label>
						<label><?php esc_html_e( 'Description de la portada', 'optimizador-pro' ); ?> <textarea name="seo_home_desc" rows="2" class="large-text" maxlength="320"><?php echo esc_textarea( $home_seo['desc'] ); ?></textarea></label>
					</div>
				<?php else : ?>
					<p class="opro-muted"><?php esc_html_e( 'La portada es una página estática: su title y description se editan en esa página.', 'optimizador-pro' ); ?></p>
				<?php endif; ?>
			<?php else : ?>
				<p class="opro-muted"><?php esc_html_e( 'Sin instalar otro plugin: title y meta description por página (con descripción automática), canonical, noindex y Open Graph para compartir en redes. Activalo en Optimizaciones → SEO → "SEO propio".', 'optimizador-pro' ); ?></p>
			<?php endif; ?>
		</div>
		<div class="opro-card">
			<h2><?php esc_html_e( 'Google Tag Manager', 'optimizador-pro' ); ?></h2>
			<p class="opro-muted"><?php esc_html_e( 'Cargá GTM una sola vez desde acá y configurá GA4, Ads, Meta y Clarity dentro de GTM. Antes, eliminá cualquier otro código de GTM o gtag (WPCode, Site Kit, tema).', 'optimizador-pro' ); ?></p>
			<div class="opro-fields">
				<label><?php esc_html_e( 'ID del contenedor', 'optimizador-pro' ); ?> <input type="text" name="gtm_id" value="<?php echo esc_attr( $all['gtm_id'] ); ?>" placeholder="GTM-XXXXXXX" pattern="GTM-[A-Za-z0-9]{4,12}" /></label>
				<label><?php esc_html_e( 'Modo de carga', 'optimizador-pro' ); ?>
					<select name="gtm_mode">
						<option value="normal" <?php selected( $all['gtm_mode'], 'normal' ); ?>><?php esc_html_e( 'Normal (medición completa)', 'optimizador-pro' ); ?></option>
						<option value="delay" <?php selected( $all['gtm_mode'], 'delay' ); ?>><?php esc_html_e( 'Retrasado (más rápido; carga con la primera interacción o 3,5 s después de cargar)', 'optimizador-pro' ); ?></option>
					</select>
				</label>
			</div>
			<p class="opro-muted">
				<?php
				echo OPRO_Settings::on( 'gtm' ) ? esc_html__( 'Estado: activo.', 'optimizador-pro' ) : esc_html__( 'Estado: inactivo (activalo en Optimizaciones → "Cargar Google Tag Manager desde el plugin").', 'optimizador-pro' );
				?>
			</p>
		</div>

		<div class="opro-card">
			<h2><?php esc_html_e( 'Imagen principal (LCP) y conexiones', 'optimizador-pro' ); ?></h2>
			<div class="opro-fields opro-fields-wide">
				<label><?php esc_html_e( 'URL de la imagen principal de la home', 'optimizador-pro' ); ?>
					<input type="url" name="lcp_home_url" value="<?php echo esc_attr( $all['lcp_home_url'] ); ?>" placeholder="https://…/hero.webp" />
				</label>
				<?php if ( $report && ! empty( $report['lcp_guess'] ) && $report['lcp_guess'] !== $all['lcp_home_url'] ) : ?>
					<p class="opro-muted">
						<?php esc_html_e( 'Sugerida por la auditoría:', 'optimizador-pro' ); ?>
						<code><?php echo esc_html( $report['lcp_guess'] ); ?></code>
						<button type="button" class="button-link opro-use-guess" data-target="lcp_home_url" data-value="<?php echo esc_attr( $report['lcp_guess'] ); ?>"><?php esc_html_e( 'Usar esta', 'optimizador-pro' ); ?></button>
					</p>
				<?php endif; ?>
				<?php if ( OPRO_Settings::on( 'lcp_auto' ) ) : ?>
					<p class="opro-muted">
						<?php
						list( $lcp_n, $lcp_i ) = OPRO_LCP::stats();
						/* translators: 1: pages, 2: pages with image */
						echo esc_html( sprintf( __( 'Imagen principal automática activa: %1$d páginas aprendidas, %2$d con una imagen para cargar primero (en las demás lo principal es un texto). Lo que pongas acá a mano tiene prioridad.', 'optimizador-pro' ), $lcp_n, $lcp_i ) );
						?>
					</p>
				<?php endif; ?>
				<label class="opro-inline"><input type="checkbox" name="lcp_featured" value="1" <?php checked( $all['lcp_featured'] ); ?> /> <?php esc_html_e( 'En entradas del blog, precargar la imagen destacada si no se indicó otra (no se aplica a páginas hechas con Elementor)', 'optimizador-pro' ); ?></label>
				<label><?php esc_html_e( 'Dominios para preconectar (uno por línea)', 'optimizador-pro' ); ?>
					<textarea name="preconnect" rows="3" placeholder="https://www.googletagmanager.com"><?php echo esc_textarea( $all['preconnect'] ); ?></textarea>
				</label>
			</div>
		</div>

		<div class="opro-card">
			<h2>robots.txt</h2>
			<?php if ( OPRO_SEO_GEO::rank_math_custom_robots() ) : ?>
				<p class="opro-warning"><?php esc_html_e( 'Rank Math tiene un robots.txt personalizado. Si activás "Usar robots.txt recomendado", esta plantilla lo reemplaza.', 'optimizador-pro' ); ?></p>
			<?php endif; ?>
			<?php if ( OPRO_Settings::root_file_exists( 'robots.txt' ) ) : ?>
				<p class="opro-warning"><?php esc_html_e( 'Hay un archivo robots.txt físico en la raíz del sitio: tiene prioridad y esta plantilla no se va a usar. Pedile al hosting que lo borre o editalo por FTP.', 'optimizador-pro' ); ?></p>
			<?php endif; ?>
			<p class="opro-muted"><?php esc_html_e( '{sitemap} se reemplaza por la URL del sitemap del plugin de SEO. Se aplica cuando está activo "Usar robots.txt recomendado".', 'optimizador-pro' ); ?></p>
			<textarea name="robots_custom" rows="14" class="large-text code"><?php echo esc_textarea( '' !== trim( $all['robots_custom'] ) ? $all['robots_custom'] : OPRO_Settings::default_robots() ); ?></textarea>
			<p><a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ver robots.txt actual', 'optimizador-pro' ); ?></a></p>
		</div>

		<div class="opro-card">
			<h2><?php esc_html_e( 'Datos de la empresa (schema / GEO)', 'optimizador-pro' ); ?></h2>
			<p class="opro-muted"><?php esc_html_e( 'Se publica en la home como JSON-LD cuando está activo "Publicar schema de empresa". Si ya tenés un schema de empresa pegado (WPCode, Elementor), dejá uno solo. Los negocios locales necesitan dirección: sin ella se publica como Organización.', 'optimizador-pro' ); ?></p>
			<?php if ( OPRO_SEO_GEO::seo_plugin_active() ) : ?>
				<p class="opro-warning"><?php esc_html_e( 'Hay un plugin de SEO activo: el plugin publica solo el nodo de la empresa (con un @id propio). Para no duplicar, en Rank Math dejá el "Gráfico de conocimiento" con datos mínimos o desactivá el módulo Schema.', 'optimizador-pro' ); ?></p>
			<?php endif; ?>
			<div class="opro-fields opro-grid">
				<label><?php esc_html_e( 'Tipo', 'optimizador-pro' ); ?>
					<select name="schema[type]">
						<?php
						foreach ( array(
							'Organization'        => __( 'Organización (sin local físico)', 'optimizador-pro' ),
							'LocalBusiness'       => __( 'Negocio local', 'optimizador-pro' ),
							'ProfessionalService' => __( 'Servicio profesional / agencia', 'optimizador-pro' ),
							'Store'               => __( 'Tienda', 'optimizador-pro' ),
							'Restaurant'          => __( 'Restaurante', 'optimizador-pro' ),
							'MedicalBusiness'     => __( 'Salud', 'optimizador-pro' ),
							'LegalService'        => __( 'Servicios legales', 'optimizador-pro' ),
							'RealEstateAgent'     => __( 'Inmobiliaria', 'optimizador-pro' ),
						) as $v => $l ) {
							echo '<option value="' . esc_attr( $v ) . '" ' . selected( $s['type'], $v, false ) . '>' . esc_html( $l ) . '</option>';
						}
						?>
					</select>
				</label>
				<?php
				$fields = array(
					'name'        => __( 'Nombre', 'optimizador-pro' ),
					'alt_name'    => __( 'Nombre alternativo', 'optimizador-pro' ),
					'logo'        => __( 'URL del logo', 'optimizador-pro' ),
					'image'       => __( 'URL de imagen (1200×630)', 'optimizador-pro' ),
					'email'       => __( 'Email', 'optimizador-pro' ),
					'phone'       => __( 'Teléfono', 'optimizador-pro' ),
					'street'      => __( 'Calle y número', 'optimizador-pro' ),
					'locality'    => __( 'Ciudad / barrio', 'optimizador-pro' ),
					'region'      => __( 'Provincia / región', 'optimizador-pro' ),
					'postal'      => __( 'Código postal', 'optimizador-pro' ),
					'country'     => __( 'País (código, ej. AR)', 'optimizador-pro' ),
					'lat'         => __( 'Latitud', 'optimizador-pro' ),
					'lng'         => __( 'Longitud', 'optimizador-pro' ),
					'price_range' => __( 'Rango de precios (ej. $$)', 'optimizador-pro' ),
				);
				foreach ( $fields as $k => $label ) {
					echo '<label>' . esc_html( $label ) . ' <input type="text" name="schema[' . esc_attr( $k ) . ']" value="' . esc_attr( $s[ $k ] ) . '" /></label>';
				}
				?>
				<label class="opro-span2"><?php esc_html_e( 'Descripción (1–2 oraciones: qué hacés, para quién, dónde)', 'optimizador-pro' ); ?>
					<textarea name="schema[description]" rows="2"><?php echo esc_textarea( $s['description'] ); ?></textarea>
				</label>
				<label><?php esc_html_e( 'Perfiles en redes (sameAs, uno por línea)', 'optimizador-pro' ); ?>
					<textarea name="schema[same_as]" rows="4"><?php echo esc_textarea( $s['same_as'] ); ?></textarea>
				</label>
				<label><?php esc_html_e( 'Zonas/países donde trabajás (uno por línea)', 'optimizador-pro' ); ?>
					<textarea name="schema[area_served]" rows="4"><?php echo esc_textarea( $s['area_served'] ); ?></textarea>
				</label>
				<label class="opro-span2"><?php esc_html_e( 'Servicios o productos (uno por línea: nombre | dirección de su página | descripción corta)', 'optimizador-pro' ); ?>
					<textarea name="schema[services]" rows="4" placeholder="<?php echo esc_attr__( 'Alquiler de dispensers | https://tusitio.com/alquiler/ | Dispensers frío/calor conectados a la red, sin bidones', 'optimizador-pro' ); ?>"><?php echo esc_textarea( $s['services'] ?? '' ); ?></textarea>
					<span class="opro-muted"><?php esc_html_e( 'Google y las IA los leen como el catálogo de la empresa. En la página de cada servicio se publica además su ficha (Service).', 'optimizador-pro' ); ?></span>
				</label>
			</div>
			<?php
			$graph = OPRO_SEO_GEO::build_schema();
			if ( $graph ) {
				echo '<details><summary>' . esc_html__( 'Vista previa del JSON-LD', 'optimizador-pro' ) . '</summary><pre class="opro-code">' . esc_html( wp_json_encode( $graph, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>';
			}
			?>
		</div>

		<div class="opro-card">
			<h2>llms.txt</h2>
			<?php if ( OPRO_SEO_GEO::seo_plugin_llms() ) : ?>
				<p class="opro-warning"><?php esc_html_e( 'El módulo llms.txt de Rank Math está activo: se usa ese y el del plugin queda desactivado para no duplicar.', 'optimizador-pro' ); ?></p>
			<?php endif; ?>
			<?php if ( OPRO_Settings::root_file_exists( 'llms.txt' ) ) : ?>
				<p class="opro-warning"><?php esc_html_e( 'Ya existe un archivo llms.txt físico: tiene prioridad sobre el del plugin.', 'optimizador-pro' ); ?></p>
			<?php endif; ?>
			<p class="opro-muted"><?php esc_html_e( 'Dejalo vacío para generarlo automáticamente con los datos de la empresa y las páginas publicadas, o escribí tu propia versión (Markdown).', 'optimizador-pro' ); ?></p>
			<textarea name="llms_custom" rows="10" class="large-text code" placeholder="<?php esc_attr_e( '(automático)', 'optimizador-pro' ); ?>"><?php echo esc_textarea( $all['llms_custom'] ); ?></textarea>
			<details><summary><?php esc_html_e( 'Ver la versión automática', 'optimizador-pro' ); ?></summary><pre class="opro-code"><?php echo esc_html( OPRO_SEO_GEO::llms_auto() ); ?></pre></details>
		</div>
		<?php
		submit_button( __( 'Guardar SEO y GEO', 'optimizador-pro' ) );
		echo '</form>';
	}

	/**
	 * AJAX: prueba de velocidad del loopback.
	 */
	public static function ajax_diag() {
		self::ajax_guard();
		check_ajax_referer( 'opro_admin', 'nonce' ); // Ya verificado en ajax_guard(); se repite para que los revisores de código lo vean.
		wp_send_json_success( OPRO_Diag::loopback() );
	}

	/**
	 * Diagnóstico del servidor y registro de tareas.
	 */
	private static function render_diag() {
		$log = OPRO_Diag::log();
		echo '<div class="opro-card" id="opro-diag"><h2>' . esc_html__( 'Diagnóstico (errores 504 y lentitud)', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Si ves errores 504 o el sitio se pone lento, acá queda registrado cuánto tardó cada tarea del plugin y si el servidor la cortó. Mandale una captura de esta sección a quien te ayuda con el sitio.', 'optimizador-pro' ) . '</p>';
		echo '<table class="opro-suggest"><tbody>';
		foreach ( OPRO_Diag::limits() as $k => $v ) {
			echo '<tr><td>' . esc_html( $k ) . '</td><td><strong>' . esc_html( $v ) . '</strong></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p><button type="button" class="button" id="opro-diag-loop">' . esc_html__( 'Medir cuánto tarda el sitio en responderse', 'optimizador-pro' ) . '</button> <span id="opro-diag-out" class="opro-muted"></span></p>';
		if ( $log ) {
			$names = array(
				'running' => __( 'NO TERMINÓ (el servidor la cortó: posible 504)', 'optimizador-pro' ),
				'fatal'   => __( 'Error', 'optimizador-pro' ),
				'ok'      => __( 'OK', 'optimizador-pro' ),
			);
			echo '<h3>' . esc_html__( 'Últimas tareas', 'optimizador-pro' ) . '</h3><table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Fecha', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Tarea', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Duración', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Memoria', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Resultado', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $log, 0, 30 ) as $r ) {
				$st  = isset( $names[ $r['status'] ] ) ? $names[ $r['status'] ] : $r['status'];
				$cls = 'ok' === $r['status'] ? 'opro-good' : 'opro-danger-text';
				$dur = isset( $r['ms'] ) ? number_format_i18n( $r['ms'] / 1000, 1 ) . ' s' : '—';
				$slow = isset( $r['ms'], $r['limit'] ) && $r['limit'] > 0 && $r['ms'] > $r['limit'] * 800;
				echo '<tr><td>' . esc_html( self::dt( $r['time'] ) ) . '</td><td><code>' . esc_html( $r['op'] ) . '</code></td><td' . ( $slow ? ' class="opro-danger-text"' : '' ) . '>' . esc_html( $dur ) . '</td><td>' . esc_html( isset( $r['mem'] ) ? $r['mem'] . ' MB' : '—' ) . '</td><td class="' . esc_attr( $cls ) . '">' . esc_html( $st . ( ! empty( $r['msg'] ) ? ': ' . $r['msg'] : '' ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/**
	 * Pestaña Ajustes.
	 */
	private static function render_settings() {
		$all = OPRO_Settings::all();
		self::form_open( 'ajustes' );
		?>
		<div class="opro-card">
			<h2><?php esc_html_e( 'Clave de API de PageSpeed Insights', 'optimizador-pro' ); ?></h2>
			<p class="opro-muted"><?php esc_html_e( 'Opcional y gratuita. Se crea en Google Cloud Console → APIs y servicios → Credenciales → Crear clave de API, habilitando "PageSpeed Insights API".', 'optimizador-pro' ); ?></p>
			<input type="password" name="psi_key" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo $all['psi_key'] ? esc_attr__( '•••••• guardada (dejá vacío para conservarla)', 'optimizador-pro' ) : ''; ?>" />
			<?php if ( $all['psi_key'] ) : ?>
				<p><label><input type="checkbox" name="psi_key_delete" value="1" /> <?php esc_html_e( 'Borrar la clave guardada', 'optimizador-pro' ); ?></label></p>
			<?php endif; ?>
		</div>
		<?php
		submit_button( __( 'Guardar ajustes', 'optimizador-pro' ) );
		echo '</form>';

		// v2.1.3: inteligencia artificial (Claude de Anthropic).
		$ai = OPRO_AI::config();
		echo '<div class="opro-card" id="opro-ai"><h2>' . esc_html__( 'Inteligencia artificial (Claude de Anthropic)', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Opcional. Con tu propia clave de API, Claude escribe los textos alternativos de las imágenes mirando cada una (aparece como botón en "Arreglar todo"). Se paga por uso en tu cuenta de Anthropic: con el modelo Haiku son fracciones de centavo de dólar por imagen. La clave se guarda cifrada. Las imágenes que se describen se envían a Anthropic.', 'optimizador-pro' ) . '</p>';
		echo '<p class="opro-muted">' . esc_html__( 'Cómo sacar la clave: entrá a console.anthropic.com → Settings → API Keys → "Create Key", copiala y pegala acá. Cargá un poco de crédito en Billing (con 5 dólares alcanza para miles de imágenes).', 'optimizador-pro' ) . '</p>';
		echo '<div data-form="ai"><p><label>' . esc_html__( 'Clave de API', 'optimizador-pro' ) . '<br><input type="password" name="key" class="regular-text code" autocomplete="new-password" value="' . ( $ai['key'] ? '••••••••' : '' ) . '" placeholder="sk-ant-…"></label></p>';
		echo '<p><label>' . esc_html__( 'Modelo', 'optimizador-pro' ) . '<br><input type="text" name="model" class="regular-text code" value="' . esc_attr( $ai['model'] ) . '"></label> <span class="opro-muted">' . esc_html__( '(dejá el que viene salvo que sepas que querés otro)', 'optimizador-pro' ) . '</span></p>';
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="ai_save">' . esc_html__( 'Guardar y probar', 'optimizador-pro' ) . '</button>' . ( $ai['key'] ? ' <span class="opro-good">✓ ' . esc_html__( 'Clave cargada', 'optimizador-pro' ) . '</span>' : '' ) . '</p>';
		echo '<p class="opro-muted">' . esc_html__( 'Para borrar la clave, escribí "borrar" y guardá.', 'optimizador-pro' ) . '</p></div></div>';

		// v1.8: actualizaciones propias.
		$m = get_site_transient( 'opro_update_manifest' ); // Solo lo ya consultado: la pantalla no espera a internet.
		$m = is_array( $m ) ? $m : null;
		echo '<div class="opro-card" id="opro-upd"><h2>' . esc_html__( 'Actualizaciones del plugin', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'El plugin no está en wordpress.org, así que busca versiones nuevas en GitHub: cada versión publicada en el repositorio aparece sola en Plugins de todos los sitios y se actualiza con el botón de siempre. Podés poner otro repositorio (usuario/repositorio) o la dirección https://… de un update.json propio. Vacío = no buscar.', 'optimizador-pro' ) . '</p>';
		echo '<div data-form="upd"><p><input type="text" name="url" class="large-text code" value="' . esc_attr( OPRO_Updater::url() ) . '" placeholder="' . esc_attr( OPRO_Updater::DEFAULT ) . '"></p>';
		/* translators: 1: version found, 2: installed */
		echo '<p>' . ( $m ? esc_html( sprintf( __( 'Última versión publicada: %1$s (instalada: %2$s).', 'optimizador-pro' ), $m['version'], OPRO_VERSION ) ) : esc_html__( 'Todavía no se encontró una versión publicada (tocá "Guardar y buscar ahora").', 'optimizador-pro' ) ) . '</p>';
		echo '<p><button type="button" class="button opro-pr-save" data-op="upd_save">' . esc_html__( 'Guardar y buscar ahora', 'optimizador-pro' ) . '</button></p></div></div>';

		self::render_diag();

		self::form_open( 'ajustes' );
		?>
		<div class="opro-card opro-danger">
			<h2><?php esc_html_e( 'Restablecer', 'optimizador-pro' ); ?></h2>
			<p class="opro-muted"><?php esc_html_e( 'Desactiva todas las optimizaciones y borra informes y ajustes del plugin.', 'optimizador-pro' ); ?></p>
			<input type="hidden" name="opro_reset" value="1" />
			<?php submit_button( __( 'Restablecer todo', 'optimizador-pro' ), 'delete', 'submit', false, array( 'onclick' => "return confirm('" . esc_js( __( '¿Seguro? Se desactivan todas las optimizaciones.', 'optimizador-pro' ) ) . "');" ) ); ?>
		</div>
		<?php
		echo '</form>';
	}
}
