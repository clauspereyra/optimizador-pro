<?php
/**
 * Plugin Name:       Optimizador Pro
 * Description:       Sistema unificado de velocidad, SEO, GEO, analítica y seguridad para WordPress (Elementor + Astra + LiteSpeed): auditoría, plan de acción, arreglos automáticos con deshacer, gestor de código (HTML/CSS/JS), SEO propio, peso de plugins, escáner de malware, integridad, blindaje y monitor de cambios.
 * Version:           2.18.1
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

define( 'OPRO_VERSION', '2.18.1' );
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
		array( 'opro_fw', 'opro_bl_on', 'opro_fw_bans', 'opro_schema_extra', 'opro_consent', 'opro_login', 'opro_pagecache', 'opro_webp', 'opro_mr_moves_on', 'opro_tracking', 'opro_antispam', 'opro_mailguard', 'opro_force_https', 'opro_redirects', 'opro_verify', 'opro_snippets', 'opro_db_version', 'opro_ts_broken', 'opro_seo_home', 'opro_gfonts', 'opro_gfonts_queue', 'opro_gfonts_failed', 'opro_csp', 'opro_safeup', 'opro_hsts_since', 'opro_assets', 'opro_updates', 'opro_access' )
	);
}

// Firewall: solo se carga si está activo (o hay IPs bloqueadas). Corre antes que el resto de los plugins.
// v2.11: se decide con las opciones, sin leer el archivo de la clase (misma condición que OPRO_Firewall::needed()).
$opro_fw = get_option( 'opro_fw' );
if ( ( is_array( $opro_fw ) && ( ! in_array( $opro_fw['mode'] ?? '', array( '', 'off' ), true ) || ! empty( $opro_fw['rate'] ) || ! empty( $opro_fw['headers_php'] ) ) ) || get_option( 'opro_bl_on' ) || get_option( 'opro_fw_bans' ) ) {
	add_action( 'plugins_loaded', array( 'OPRO_Firewall', 'run' ), -9999 );
}

unset( $opro_fw );

/**
 * ¿Es una visita común al sitio? (v2.11) En esas visitas los módulos apagados no se cargan.
 * El panel, los formularios (POST), las tareas programadas, WP-CLI y wp-login.php cargan todo, como siempre.
 *
 * @return bool
 */
function opro_is_visit() {
	$m = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$s = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( (string) $_SERVER['SCRIPT_NAME'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	return ( 'GET' === $m || 'HEAD' === $m ) && 'index.php' === $s && ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI );
}

/**
 * ¿Algún interruptor de la lista está activo?
 *
 * @param array $keys Interruptores.
 * @return bool
 */
function opro_any_on( $keys ) {
	foreach ( $keys as $k ) {
		if ( OPRO_Settings::on( $k ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Protección del ingreso en una visita común: se carga recién si algo intenta iniciar sesión.
 *
 * @param mixed $v Valor del filtro.
 * @return mixed
 */
function opro_login_late( $v = null ) {
	static $done = false;
	if ( ! $done ) {
		$done = true;
		OPRO_Login::init();
	}
	return $v;
}

/**
 * Redirecciones: solo se carga la clase si hay alguna guardada o si piden el sitemap clásico.
 */
function opro_redirects_gate() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( get_option( 'opro_redirects' ) || false !== stripos( $uri, 'sitemap' ) ) {
		OPRO_Redirects::maybe_redirect();
	}
}

/**
 * Error 404: registro.
 */
function opro_404_gate() {
	if ( is_404() ) {
		OPRO_Redirects::log_404();
	}
}

/**
 * Tienda: se engancha cuando WooCommerce ya cargó.
 */
function opro_woo_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	$t = get_option( 'opro_tracking' );
	if ( is_array( $t ) && ! empty( $t['ev_wc'] ) && ( ! empty( $t['ga4_on'] ) || ! empty( $t['px_on'] ) || OPRO_Settings::on( 'gtm' ) ) ) {
		OPRO_Woo::init_events();
	}
	if ( ! is_admin() && OPRO_Settings::on( 'schema' ) && ! OPRO_SEO_GEO::seo_plugin_active() ) {
		OPRO_Woo::init_schema();
	}
}

/**
 * Arranque.
 */
function opro_bootstrap() {
	$visit = opro_is_visit(); // v2.11: en una visita común solo se leen los archivos de lo que está encendido.
	$has   = function ( $name, $key ) {
		$o = get_option( $name );
		return is_array( $o ) && ! empty( $o[ $key ] );
	};
	if ( ! $visit || opro_any_on( array( 'disallow_file_edit', 'disable_emojis', 'disable_comments', 'forms_where_used', 'sitemap_no_xsl', 'disable_embeds', 'dashicons_frontend', 'heartbeat', 'limit_revisions', 'disable_self_pings', 'remove_generator', 'disable_xmlrpc', 'block_user_enum', 'wc_fragments', 'indexnow', 'lcp_preload', 'preconnect', 'gtm', 'webp_upload', 'resize_upload' ) ) ) {
		OPRO_Optimizations::init();
	}
	if ( ! $visit || opro_any_on( array( 'robots_txt', 'ai_no_train', 'llms_txt', 'schema', 'sitemap_hide_users', 'sitemap_hide_templates' ) ) || $has( 'opro_schema_extra', 'metas' ) ) {
		OPRO_SEO_GEO::init();
	}
	// v2.2: preguntas frecuentes (FAQPage y atajo).
	if ( ! $visit || apply_filters( 'opro_faq_auto_append', false ) ) {
		OPRO_AEO::init();
	} else {
		add_shortcode( 'opro_faq', array( 'OPRO_AEO', 'shortcode' ) );
		if ( ! OPRO_Settings::on( 'schema' ) ) {
			add_action(
				'wp_head',
				function () {
					if ( is_singular() && metadata_exists( 'post', get_queried_object_id(), '_opro_faq' ) ) {
						OPRO_AEO::print_faq_alone();
					}
				},
				6
			);
		}
	}
	// v2.6: verificación de buscadores y medición de visitas desde IA.
	if ( ! $visit || OPRO_Settings::on( 'ai_visits' ) || array_filter( (array) get_option( 'opro_verify' ) ) ) {
		OPRO_Visibility::init();
	}
	// v2.7: Consent Mode v2.
	if ( ! $visit || $has( 'opro_consent', 'mode' ) ) {
		OPRO_Consent::init();
	}
	// v2.11: imagen principal automática. Los avisos llegan por admin-ajax.
	add_action( 'wp_ajax_opro_lcp', array( 'OPRO_LCP', 'receive' ) );
	add_action( 'wp_ajax_nopriv_opro_lcp', array( 'OPRO_LCP', 'receive' ) );
	if ( OPRO_Settings::on( 'lcp_auto' ) ) {
		if ( $visit ) {
			OPRO_LCP::init();
		}
		add_action( 'save_post', array( 'OPRO_LCP', 'forget' ) );
	}
	// v2.14: velocidad de visitantes reales y complementos por página.
	add_action( 'wp_ajax_opro_rum', array( 'OPRO_RUM', 'receive' ) );
	add_action( 'wp_ajax_nopriv_opro_rum', array( 'OPRO_RUM', 'receive' ) );
	if ( $visit && OPRO_Settings::on( 'rum' ) ) {
		OPRO_RUM::init();
	}
	if ( $visit && ( $has( 'opro_assets', 'live' ) || $has( 'opro_assets', 'test' ) ) ) {
		OPRO_Assets::init();
	}
	// v2.11: dominios externos (CSP en modo reporte).
	add_action( 'wp_ajax_opro_csp', array( 'OPRO_CSP', 'receive' ) );
	add_action( 'wp_ajax_nopriv_opro_csp', array( 'OPRO_CSP', 'receive' ) );
	add_action( 'update_option_opro_csp', array( 'OPRO_CSP', 'changed' ) );
	add_action( 'add_option_opro_csp', array( 'OPRO_CSP', 'changed' ) );
	add_action( 'delete_option_opro_csp', array( 'OPRO_CSP', 'changed' ) );
	if ( ! is_admin() && $has( 'opro_csp', 'on' ) ) {
		OPRO_CSP::init();
	}
	// v2.11: AVIF de las imágenes nuevas y tienda.
	add_action( 'opro_avif_one', array( 'OPRO_AVIF', 'one' ) );
	add_action( 'plugins_loaded', 'opro_woo_boot', 20 );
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
	$login = get_option( 'opro_login' );
	if ( $visit && ( ! is_array( $login ) || empty( $login['slug'] ) ) ) {
		foreach ( array( 'authenticate', 'wp_login', 'wp_login_failed', 'application_password_failed_authentication' ) as $opro_h ) {
			add_filter( $opro_h, 'opro_login_late', -99999 );
		}
	} else {
		OPRO_Login::init();
	}
	if ( $has( 'opro_pagecache', 'enabled' ) ) {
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
	if ( ! $visit || get_option( 'opro_snippets' ) ) {
		OPRO_Snippets::init();
	} else {
		add_shortcode( 'opro_snippet', array( 'OPRO_Snippets', 'shortcode' ) );
	}
	if ( ! $visit || $has( 'opro_webp', 'mode' ) ) {
		OPRO_WebP::init();
	}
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
	if ( $visit ) {
		add_action( 'parse_request', 'opro_redirects_gate', 0 );
		add_action( 'template_redirect', 'opro_404_gate', 99999 );
		add_action( 'post_updated', array( 'OPRO_Redirects', 'on_post_updated' ), 10, 3 );
		add_action( 'transition_post_status', array( 'OPRO_Redirects', 'on_status' ), 10, 3 );
	} else {
		OPRO_Redirects::init();
	}
	add_action( 'opro_watchdog', array( 'OPRO_Assist', 'watchdog' ) );
	if ( ! $visit || OPRO_Settings::on( 'js_errors' ) ) {
		OPRO_JsErrors::init();
	}
	// v1.3: copias de seguridad y tarea diaria.
	add_action( 'opro_daily', array( 'OPRO_Backup', 'daily' ) );
	add_action( 'opro_backup_step', array( 'OPRO_Backup', 'cron_step' ) );
	add_action( 'admin_post_opro_backup_dl', array( 'OPRO_Backup', 'download' ) );
	// v2.12: copias fuera del servidor.
	add_action( 'opro_remote_step', array( 'OPRO_Remote', 'cron_step' ) );
	add_action( 'opro_daily', array( 'OPRO_Remote', 'daily' ), 50 );
	// v2.13: actualizaciones con red, comparación con los originales y HSTS gradual.
	add_action( 'opro_daily', array( 'OPRO_Safeup', 'daily' ), 60 );
	add_action( 'opro_daily', array( 'OPRO_Space', 'daily' ), 70 ); // v2.17: espacio en el hosting.
	add_action( 'opro_fw_sweep', array( 'OPRO_Firewall', 'sweep_cron' ) ); // v2.18.1.
	add_action( 'opro_daily', array( 'OPRO_DB', 'daily' ), 80 ); // v2.18: limpieza de la base.
	add_action( 'opro_db_step', array( 'OPRO_DB', 'cron' ) );
	add_action( 'opro_space_step', array( 'OPRO_Space', 'cron' ) );
	if ( ! $visit ) {
		add_filter( 'upgrader_pre_download', array( 'OPRO_Space', 'before_download' ), 5 );
	}
	add_action( 'opro_safeup_next', array( 'OPRO_Safeup', 'cron_next' ) );
	add_action( 'opro_daily', array( 'OPRO_Integrity', 'daily' ), 60 );
	add_action(
		'opro_hard_refresh',
		function () {
			OPRO_Hardening::rewrite( 'uploads_php' );
		}
	);
	add_action( 'opro_integrity_step', array( 'OPRO_Integrity', 'step' ) );
	add_action( 'opro_daily', array( 'OPRO_Firewall', 'hsts_daily' ), 60 );
	// v2.16: control de actualizaciones, diseño del ingreso e ingreso con Google.
	if ( ! $visit && OPRO_Updates::managed() ) {
		OPRO_Updates::init();
	}
	if ( get_option( 'opro_access' ) ) {
		add_action( 'login_init', array( 'OPRO_Access', 'login_init' ) );
		if ( $has( 'opro_access', 'days' ) ) {
			add_filter( 'auth_cookie_expiration', array( 'OPRO_Access', 'session' ), 99, 3 );
		}
		if ( $has( 'opro_access', 'google' ) ) {
			if ( isset( $_GET['opro_google'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Se verifica adentro.
				add_action( 'init', array( 'OPRO_Access', 'google' ), 5 );
			}
			add_action( 'show_user_profile', array( 'OPRO_Access', 'profile' ) );
			add_action( 'personal_options_update', array( 'OPRO_Access', 'profile_save' ) );
		}
	}
	add_action( 'admin_post_opro_restorer', array( 'OPRO_Remote', 'download_restorer' ) );
	// v1.4: medición (Analytics, Meta, eventos) y estadísticas en el escritorio.
	if ( ! $visit || $has( 'opro_tracking', 'ga4_on' ) || $has( 'opro_tracking', 'px_on' ) || OPRO_Settings::on( 'gtm' ) ) {
		OPRO_Tracking::init();
	}
	add_action( 'wp_dashboard_setup', array( 'OPRO_Admin_Measure', 'dashboard_setup' ) );
	// v1.6: antispam de formularios, comentarios y registros (no hace nada si está apagado).
	$mg    = get_option( 'opro_mailguard' );
	$mg_on = ! is_array( $mg ) || ! isset( $mg['on'] ) || $mg['on']; // Encendido por defecto.
	$as    = get_option( 'opro_antispam' );
	if ( ! $visit || $mg_on || ( is_array( $as ) && 'off' !== ( $as['mode'] ?? 'off' ) ) ) {
		if ( $visit && ! ( is_array( $as ) && 'off' !== ( $as['mode'] ?? 'off' ) ) ) {
			add_action( 'wp_footer', array( 'OPRO_Antispam', 'script' ), 99 ); // Solo la cookie para el Guardián de correos.
		} else {
			OPRO_Antispam::init();
		}
	}
	// v1.7: guardián de correos (registra lo que envía el sitio y retiene el spam).
	if ( $mg_on ) {
		add_filter( 'pre_wp_mail', array( 'OPRO_Mailguard', 'pre_mail' ), 999, 2 );
		add_action( 'wp_mail_failed', array( 'OPRO_Mailguard', 'failed' ) );
	}
	// v1.9: listas negras, bloqueo por país de cualquier envío, resumen semanal.
	add_action( 'opro_daily', array( 'OPRO_Shield', 'daily' ), 30 );
	if ( ! $visit ) {
		OPRO_Shield::post_guard(); // Solo mira envíos (POST).
	}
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
	if ( ! $visit ) {
		OPRO_Updater::init();
	} else {
		// Si otra herramienta actualiza plugins desde una visita (por ejemplo por la API REST), la firma se revisa igual.
		add_filter( 'update_plugins_condimo.com', array( 'OPRO_Updater', 'check' ), 10, 4 );
		add_filter( 'plugins_api', array( 'OPRO_Updater', 'info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( 'OPRO_Updater', 'fix_folder' ), 10, 4 );
	}
	// v1.5: Piloto automático (revisa y propone; aplica solo lo aprobado).
	add_action( 'opro_daily', array( 'OPRO_Pilot', 'cron_scan' ), 20 );
	add_action( 'opro_pilot_scan', array( 'OPRO_Pilot', 'cron_scan' ) );
	add_action( 'upgrader_process_complete', array( 'OPRO_Pilot', 'after_update' ), 30, 0 );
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
	if ( ! $visit || OPRO_Settings::on( 'seo_meta' ) ) {
		OPRO_SEO_Meta::init();
	}
	if ( ! $visit || $has( 'opro_webp', 'mode' ) || opro_any_on( array( 'delay_third', 'defer_js', 'lazy_iframes', 'async_css', 'local_gfonts', 'unused_icons', 'img_dimensions', 'link_phones', 'hide_contacts', 'hide_placeholders', 'lcp_auto' ) ) ) {
		OPRO_Speed::init();
	}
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
		if ( '' !== $from && version_compare( $from, '2.18.1', '<' ) ) {
			// Los contadores del firewall, uno por visitante: se borran en una tarea programada.
			wp_schedule_single_event( time() + 30, 'opro_fw_sweep' );
		}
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
		if ( '' !== $from && version_compare( $from, '2.13.0', '<' ) ) {
			// Los sitios que ya mandaban HSTS de un año siguen igual; los nuevos empiezan con 5 minutos.
			$hs = OPRO_Hardening::status();
			if ( 'plugin' === ( $hs['headers']['status'] ?? '' ) || ! empty( OPRO_Firewall::config()['headers_php'] ) ) {
				update_option( 'opro_hsts_since', 1, true );
				update_option( 'opro_hsts_age', YEAR_IN_SECONDS, false );
			}
			// Regla de uploads: ahora también cubre foto.php.jpg. Se reescribe en la tarea programada, no en una visita.
			if ( 'plugin' === ( $hs['uploads_php']['status'] ?? '' ) ) {
				wp_schedule_single_event( time() + 120, 'opro_hard_refresh' );
			}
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
	wp_clear_scheduled_hook( 'opro_fw_sweep' );
	wp_clear_scheduled_hook( 'opro_backup_step' );
	wp_clear_scheduled_hook( 'opro_remote_step' );
	wp_clear_scheduled_hook( 'opro_safeup_next' );
	wp_clear_scheduled_hook( 'opro_integrity_step' );
	wp_clear_scheduled_hook( 'opro_cache_preload' );
	wp_clear_scheduled_hook( 'opro_gfonts_fetch' );
	wp_clear_scheduled_hook( 'opro_pagecache_gc' );
	wp_clear_scheduled_hook( 'opro_selfheal' );
	wp_clear_scheduled_hook( 'opro_selfheal_once' );
	wp_clear_scheduled_hook( 'opro_pilot_scan' );
	wp_unschedule_hook( 'opro_avif_one' );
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
