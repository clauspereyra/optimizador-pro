<?php
/**
 * Plugin Name:       Optimizador Pro
 * Description:       Sistema unificado de velocidad, SEO, GEO, analítica y seguridad para WordPress (Elementor + Astra + LiteSpeed): auditoría, plan de acción, arreglos automáticos con deshacer, gestor de código (HTML/CSS/JS), SEO propio, peso de plugins, escáner de malware, integridad, blindaje y monitor de cambios.
 * Version:           2.10.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Condimo
 * Author URI:        https://condimo.com/
 * Plugin URI:        https://condimo.com/optimizador-pro/
 * Update URI:        https://condimo.com/optimizador-pro/
 * License:           GPL-2.0-or-later
 * Text Domain:       optimizador-pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OPRO_VERSION', '2.10.0' );
define( 'OPRO_FILE', __FILE__ );
define( 'OPRO_DIR', plugin_dir_path( __FILE__ ) );
define( 'OPRO_URL', plugin_dir_url( __FILE__ ) );

/**
 * Carga cada clase recién cuando se usa (OPRO_Seo_Meta → includes/class-opro-seo-meta.php).
 * En una visita normal se leen solo los archivos del frontend; los del panel, la auditoría
 * y la seguridad se cargan únicamente cuando hacen falta.
 *
 * @param string $class Clase.
 */
function opro_autoload( $class ) {
	if ( 0 !== strpos( $class, 'OPRO_' ) ) {
		return;
	}
	$file = OPRO_DIR . 'includes/class-' . str_replace( '_', '-', strtolower( $class ) ) . '.php';
	if ( is_readable( $file ) ) {
		require_once $file;
	}
}
spl_autoload_register( 'opro_autoload' );

// v2.10: las opciones que se leen en cada visita y pueden no existir (módulos nunca configurados) se piden juntas:
// una consulta en vez de unas 16 (sin caché de objetos, WordPress buscaba cada opción inexistente por separado).
if ( function_exists( 'wp_prime_option_caches' ) ) {
	wp_prime_option_caches(
		array( 'opro_fw', 'opro_bl_on', 'opro_fw_bans', 'opro_schema_extra', 'opro_consent', 'opro_login', 'opro_pagecache', 'opro_webp', 'opro_mr_moves_on', 'opro_tracking', 'opro_antispam', 'opro_mailguard', 'opro_force_https', 'opro_redirects', 'opro_verify', 'opro_snippets', 'opro_db_version', 'opro_ts_broken', 'opro_seo_home', 'opro_gfonts', 'opro_gfonts_queue', 'opro_gfonts_failed' )
	);
}

// Firewall: solo se carga si está activo (o hay IPs bloqueadas). Corre antes que el resto de los plugins.
if ( OPRO_Firewall::needed() ) {
	add_action( 'plugins_loaded', array( 'OPRO_Firewall', 'run' ), -9999 );
}

/**
 * Arranque.
 */
function opro_bootstrap() {
	OPRO_Optimizations::init();
	OPRO_SEO_GEO::init();
	OPRO_AEO::init(); // v2.2: preguntas frecuentes visibles y FAQPage.
	OPRO_Visibility::init(); // v2.6: verificación de buscadores y medición de visitas desde IA.
	OPRO_Consent::init(); // v2.7: Consent Mode v2.
	add_action( 'opro_daily', array( 'OPRO_Report', 'maybe_send' ), 40 ); // v2.6: informe mensual.
	add_action( 'admin_post_opro_report_preview', array( 'OPRO_Admin_Visibility', 'preview' ) );
	// Monitor y fuentes: solo se registran sus tareas programadas; el código se carga si la tarea corre.
	add_filter( 'cron_schedules', array( 'OPRO_Monitor', 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
	add_action( 'opro_monitor_check', array( 'OPRO_Monitor', 'cron_check' ) );
	add_action( 'opro_gfonts_fetch', array( 'OPRO_Fonts', 'process_queue' ) );
	add_action( 'opro_pagecache_gc', array( 'OPRO_PageCache', 'gc' ) );
	add_action( 'opro_cache_preload', array( 'OPRO_PageCache', 'preload' ) ); // v2.5: precarga después de vaciar.
	// Registro de actividad: los hooks se registran sin cargar la clase hasta que pasa algo.
	add_action( 'user_register', array( 'OPRO_Activity', 'on_user_register' ) );
	add_action( 'set_user_role', array( 'OPRO_Activity', 'on_role' ), 10, 3 );
	add_action( 'activated_plugin', array( 'OPRO_Activity', 'on_plugin' ), 10, 1 );
	add_action( 'deactivated_plugin', array( 'OPRO_Activity', 'on_plugin_off' ), 10, 1 );
	add_action( 'deleted_plugin', array( 'OPRO_Activity', 'on_plugin_deleted' ), 10, 2 );
	add_action( 'switch_theme', array( 'OPRO_Activity', 'on_theme' ), 10, 1 );
	add_action( 'after_password_reset', array( 'OPRO_Activity', 'on_password_reset' ), 10, 1 );
	add_action( 'profile_update', array( 'OPRO_Activity', 'on_profile_update' ), 10, 3 );
	// Protección del ingreso (límite de intentos, 2 pasos, dirección propia).
	OPRO_Login::init();
	if ( OPRO_Cache::own_enabled() ) {
		OPRO_PageCache::init(); // Entrega y guardado de la caché propia (solo si está activa).
	}
	add_action( 'upgrader_process_complete', array( 'OPRO_Monitor', 'note_update' ), 10, 0 );
	if ( is_admin() || wp_doing_cron() ) {
		OPRO_Monitor::init();
	}
	if ( is_admin() && false !== get_option( 'opro_fn_pending', false ) ) {
		// Una prueba de "Funciones del sitio" quedó cortada: se deshace.
		add_action( 'admin_init', array( 'OPRO_Functions', 'recover' ), 1 );
	}
	OPRO_Snippets::init();
	OPRO_WebP::init();
	// v2.8: nombres y datos de las imágenes (la clase se carga solo al subir una imagen o al pedir un nombre viejo).
	add_filter( 'wp_handle_upload_prefilter', array( 'OPRO_Media_Rename', 'prefilter' ) );
	add_filter( 'wp_handle_sideload_prefilter', array( 'OPRO_Media_Rename', 'prefilter' ) );
	add_action( 'add_attachment', array( 'OPRO_Media_Rename', 'on_add' ), 20 );
	add_action( 'opro_mr_ai_one', array( 'OPRO_Media_Rename', 'ai_one' ) );
	if ( get_option( 'opro_mr_moves_on' ) ) {
		add_action( 'parse_request', array( 'OPRO_Media_Rename', 'old_file_redirect' ), -5 );
	}
	if ( is_admin() ) {
		add_filter( 'attachment_fields_to_edit', array( 'OPRO_Media_Rename', 'field' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( 'OPRO_Media_Rename', 'field_save' ), 10, 2 );
	}
	OPRO_Redirects::init();
	add_action( 'opro_watchdog', array( 'OPRO_Assist', 'watchdog' ) );
	OPRO_JsErrors::init();
	// v1.3: copias de seguridad y tarea diaria.
	add_action( 'opro_daily', array( 'OPRO_Backup', 'daily' ) );
	add_action( 'opro_backup_step', array( 'OPRO_Backup', 'cron_step' ) );
	add_action( 'admin_post_opro_backup_dl', array( 'OPRO_Backup', 'download' ) );
	// v1.4: medición (Analytics, Meta, eventos) y estadísticas en el escritorio.
	OPRO_Tracking::init();
	add_action( 'wp_dashboard_setup', array( 'OPRO_Admin_Measure', 'dashboard_setup' ) );
	// v1.6: antispam de formularios, comentarios y registros (no hace nada si está apagado).
	OPRO_Antispam::init();
	// v1.7: guardián de correos (registra lo que envía el sitio y retiene el spam).
	OPRO_Mailguard::init();
	// v1.9: listas negras, bloqueo por país de cualquier envío, resumen semanal.
	OPRO_Shield::init();
	// v2.0: el sitio pasó a https desde "Arreglar todo".
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo se mira si existe.
	if ( get_option( 'opro_force_https' ) || isset( $_GET['opro_ssl_probe'] ) ) {
		OPRO_Fixer::early_https(); // v2.7: https detrás de Cloudflare o de un proxy, y prueba previa al cambio.
	}
	if ( get_option( 'opro_force_https' ) ) {
		add_action( 'template_redirect', array( 'OPRO_Fixer', 'force_https' ), 1 );
	}
	// v2.1.3: avisos inmediatos por correo (la clase se carga solo si pasa algo).
	add_action( 'user_register', array( 'OPRO_Alerts', 'user_new' ), 20 );
	add_action( 'set_user_role', array( 'OPRO_Alerts', 'role' ), 20, 3 );
	add_action( 'add_user_role', array( 'OPRO_Alerts', 'role_added' ), 20, 2 );
	add_action( 'upgrader_process_complete', array( 'OPRO_Alerts', 'installed' ), 20, 2 );
	add_action( 'activated_plugin', array( 'OPRO_Alerts', 'plugin_on' ), 20, 1 );
	add_action( 'switch_theme', array( 'OPRO_Alerts', 'theme' ), 20, 1 );
	foreach ( array( 'admin_email', 'siteurl', 'home', 'users_can_register', 'default_role' ) as $opro_opt ) {
		add_action( 'update_option_' . $opro_opt, array( 'OPRO_Alerts', 'opt_changed' ), 20, 3 );
	}
	add_action( 'wp_ajax_edit-theme-plugin-file', array( 'OPRO_Alerts', 'file_editor' ), 0 );
	// v1.8/v2.9: actualizaciones propias desde las Releases de GitHub (el plugin no está en wordpress.org).
	// v2.9.1: siempre (también WP-CLI y paneles como MainWP), así la firma se revisa en cualquier actualización.
	OPRO_Updater::init();
	// v1.5: Piloto automático (revisa y propone; aplica solo lo aprobado).
	OPRO_Pilot::hooks();
	// v1.3.1: autorreparación del diseño.
	add_action( 'opro_selfheal', array( 'OPRO_Selfheal', 'run' ) );
	add_action( 'opro_selfheal_once', array( 'OPRO_Selfheal', 'run' ) );
	add_action( 'upgrader_process_complete', array( 'OPRO_Selfheal', 'on_upgrade' ), 20, 2 );
	add_action(
		'admin_bar_menu',
		function ( $bar ) {
			if ( OPRO_Settings::test_mode() ) {
				OPRO_Assist::admin_bar( $bar );
			}
		},
		90
	);
	if ( is_admin() ) {
		add_action( 'admin_init', array( 'OPRO_Assist', 'schedule' ) );
		add_action( 'admin_init', array( 'OPRO_Backup', 'schedule' ) );
		add_action( 'admin_init', array( 'OPRO_Selfheal', 'schedule' ) );
	}
	OPRO_SEO_Meta::init();
	OPRO_Speed::init();
	if ( is_admin() ) {
		OPRO_Admin::init();
	}
}
add_action( 'plugins_loaded', 'opro_bootstrap' );

/**
 * v2.9.1: tareas de una sola vez al pasar a una versión nueva (el plugin se actualiza sin reactivarse).
 * Se compara la versión guardada con la actual; en una visita normal es una sola opción autocargada.
 */
function opro_maybe_upgrade() {
	$from = (string) get_option( 'opro_db_version', '' );
	if ( OPRO_VERSION === $from ) {
		return;
	}
	// Se marca primero: si algo falla, no se repite en cada visita.
	update_option( 'opro_db_version', OPRO_VERSION, true );
	try {
		if ( '' === $from || version_compare( $from, '2.9.1', '<' ) ) {
			// La caché propia: nueva configuración (IP bloqueadas, encabezados, dominio) y advanced-cache.php nuevo.
			if ( OPRO_Cache::own_enabled() ) {
				OPRO_PageCache::write_config();
				OPRO_PageCache::refresh_dropin();
			}
			// Registro de correos: se borran las claves de enlaces que quedaron guardadas.
			$log = get_option( 'opro_mail_log' );
			if ( is_array( $log ) ) {
				foreach ( $log as $i => $e ) {
					if ( isset( $e['excerpt'] ) ) {
						$log[ $i ]['excerpt'] = OPRO_Mailguard::redact( (string) $e['excerpt'] );
					}
					if ( isset( $e['mail']['message'] ) && OPRO_Mailguard::has_secret( array( 'message' => $e['mail']['message'] ) ) ) {
						unset( $log[ $i ]['mail'] );
						$log[ $i ]['status'] = 'held_old';
					}
				}
				update_option( 'opro_mail_log', $log, false );
			}
		}
		if ( '' === $from || version_compare( $from, '2.10.0', '<' ) ) {
			// La lista negra pasa de la base (1,4 MB) a un archivo binario.
			OPRO_Shield::migrate_bin();
		}
	} catch ( \Throwable $e ) {
		// Nunca romper el sitio por una tarea de actualización.
		unset( $e );
	}
}
add_action( 'plugins_loaded', 'opro_maybe_upgrade', 5 );

register_activation_hook( __FILE__, array( 'OPRO_Settings', 'activate' ) );
register_deactivation_hook( __FILE__, 'opro_deactivate' );

/**
 * Al desactivar: detener el monitor programado.
 */
function opro_deactivate() {
	wp_clear_scheduled_hook( 'opro_monitor_check' );
	wp_clear_scheduled_hook( 'opro_watchdog' );
	wp_clear_scheduled_hook( 'opro_daily' );
	wp_clear_scheduled_hook( 'opro_backup_step' );
	wp_clear_scheduled_hook( 'opro_cache_preload' );
	wp_clear_scheduled_hook( 'opro_gfonts_fetch' );
	wp_clear_scheduled_hook( 'opro_pagecache_gc' );
	wp_clear_scheduled_hook( 'opro_selfheal' );
	wp_clear_scheduled_hook( 'opro_selfheal_once' );
	wp_clear_scheduled_hook( 'opro_pilot_scan' );
	// Sin el plugin no habría quién vacíe la caché: se apaga y se quitan advanced-cache.php y WP_CACHE.
	if ( OPRO_Cache::own_enabled() ) {
		OPRO_PageCache::disable();
	}
}

/**
 * Enlace a ajustes en la lista de plugins.
 *
 * @param array $links Enlaces.
 * @return array
 */
function opro_action_links( $links ) {
	$url = admin_url( 'admin.php?page=optimizador-pro' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Abrir panel', 'optimizador-pro' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'opro_action_links' );
