<?php
/**
 * Desinstalación: borra las opciones del plugin.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Limpia el sitio actual.
 */
function opro_uninstall_site() {
	foreach ( array( 'opro_settings', 'opro_last_report', 'opro_history', 'opro_psi', 'opro_pages_report', 'opro_plan_done', 'opro_plan_seen', 'opro_changes', 'opro_sec_state', 'opro_sec_ignore', 'opro_monitor', 'opro_monitor_log', 'opro_monitor_last_update', 'opro_onboarding', 'opro_snippets', 'opro_snippets_rev', 'opro_weight', 'opro_seo_home', 'opro_diag_log', 'opro_core_updated', 'opro_core_reinstall_started', 'opro_gfonts', 'opro_gfonts_queue', 'opro_pagecache', 'opro_login', 'opro_login_locked', 'opro_activity', 'opro_widgets', 'opro_webp', 'opro_fn_pending', 'opro_redirects', 'opro_404_log', 'opro_redirect_suggest', 'opro_watchdog_last', 'opro_jserr', 'opro_jserr_start', 'opro_postcheck_base', 'opro_psi_history', 'opro_fw', 'opro_fw_bans', 'opro_fw_log', 'opro_vulns', 'opro_dns_base', 'opro_phishing', 'opro_gsb', 'opro_domain_check', 'opro_backup_cfg', 'opro_backups', 'opro_backup_job', 'opro_backup_last', 'opro_selfheal_log', 'opro_recent_updates', 'opro_selfheal_ok', 'opro_selfheal_last', 'opro_selfheal_mailed', 'opro_selfheal_ignore', 'opro_weight_tmp', 'opro_widgets_tmp', 'opro_tracking', 'opro_capi_stats', 'opro_google', 'opro_trk_guard', 'opro_pilot', 'opro_antispam', 'opro_antispam_log', 'opro_antispam_stats', 'opro_mailguard', 'opro_mail_log', 'opro_blocklist', 'opro_bl_on', 'opro_shield_stats', 'opro_shield_weekly', 'opro_update_url', 'opro_alerts', 'opro_alerts_log', 'opro_force_https', 'opro_schema_extra', 'opro_ai', 'opro_ai_skip', 'opro_aeo_report', 'opro_local', 'opro_growth_links', 'opro_indexnow', 'opro_pc_preload', 'opro_vis_stats', 'opro_ai_access', 'opro_verify', 'opro_ai_prompts', 'opro_site_health', 'opro_report', 'opro_consent', 'opro_gfonts_failed', 'opro_db_version', 'opro_ts_broken', 'opro_html_fail', 'opro_lcp_auto_home', 'opro_lcp_auto_home_votes', 'opro_avif', 'opro_csp', 'opro_csp_log', 'opro_remote', 'opro_remote_job', 'opro_remote_last', 'opro_safeup', 'opro_safeup_job', 'opro_safeup_live', 'opro_safeup_log', 'opro_safeup_seen', 'opro_integrity_q', 'opro_integrity_ok', 'opro_integrity_told', 'opro_hsts_since', 'opro_hsts_age', 'opro_rum', 'opro_assets', 'opro_updates', 'opro_access', 'opro_space', 'opro_space_job', 'opro_space_last', 'opro_db', 'opro_db_job', 'opro_db_last', 'opro_db_auto', 'opro_db_err', 'opro_psi_pages' ) as $opro_option ) {
		delete_option( $opro_option );
	}
	delete_transient( 'opro_audit_lock' );
	delete_transient( 'opro_avif_ok' );
	delete_transient( 'opro_remote_list' );
	delete_transient( 'opro_fw_test_tok' );
	delete_site_transient( 'opro_update_manifest' );
	delete_transient( 'opro_heavy3p' );
	delete_transient( 'opro_sitemap_check' );
	delete_transient( 'opro_growth_opps' );
	delete_transient( 'opro_growth_home' );
	delete_transient( 'opro_vuln_tmp' );
	delete_transient( 'opro_backup_lock' );
	delete_transient( 'opro_weight_tmp' );
	delete_transient( 'opro_widgets_tmp' );
	delete_transient( 'opro_g_token' );
	delete_transient( 'opro_home_html' );
	delete_transient( 'opro_foreign_urls' );
	delete_transient( 'opro_trk_detect' );
	foreach ( array( 7, 28, 90 ) as $opro_d ) {
		delete_transient( 'opro_g_report_' . $opro_d );
	}
	wp_clear_scheduled_hook( 'opro_monitor_check' );
	wp_clear_scheduled_hook( 'opro_gfonts_fetch' );
	wp_clear_scheduled_hook( 'opro_pagecache_gc' );
	wp_clear_scheduled_hook( 'opro_watchdog' );
	wp_clear_scheduled_hook( 'opro_daily' );
	wp_clear_scheduled_hook( 'opro_fw_sweep' );
	wp_clear_scheduled_hook( 'opro_space_step' );
	wp_clear_scheduled_hook( 'opro_db_step' );
	wp_clear_scheduled_hook( 'opro_backup_step' );
	wp_clear_scheduled_hook( 'opro_selfheal' );
	wp_clear_scheduled_hook( 'opro_selfheal_once' );
	wp_clear_scheduled_hook( 'opro_pilot_scan' );
	wp_clear_scheduled_hook( 'opro_capi_flush' );
	// Copias locales de Google Fonts.
	$opro_fup = wp_upload_dir( null, false );
	if ( empty( $opro_fup['error'] ) && is_dir( trailingslashit( $opro_fup['basedir'] ) . 'opro-fonts' ) ) {
		foreach ( (array) glob( trailingslashit( $opro_fup['basedir'] ) . 'opro-fonts/*' ) as $opro_f ) {
			if ( is_file( $opro_f ) ) {
				@unlink( $opro_f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		@rmdir( trailingslashit( $opro_fup['basedir'] ) . 'opro-fonts' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	// Quitar las reglas de blindaje propias del .htaccess.
	if ( ! function_exists( 'insert_with_markers' ) ) {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
	}
	if ( ! function_exists( 'get_home_path' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	$opro_up    = wp_upload_dir( null, false );
	$opro_files = array( trailingslashit( get_home_path() ) . '.htaccess', trailingslashit( $opro_up['basedir'] ) . '.htaccess' );
	foreach ( $opro_files as $opro_file ) {
		if ( ! file_exists( $opro_file ) || ! wp_is_writable( $opro_file ) ) {
			continue;
		}
		$opro_content = (string) file_get_contents( $opro_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$opro_clean   = preg_replace( '/(\r?\n)?# BEGIN (Optimizador Pro - [A-Za-z_-]+)\r?\n[\s\S]*?# END \2(\r?\n)?/', "\n", $opro_content );
		if ( null !== $opro_clean && $opro_clean !== $opro_content ) {
			file_put_contents( $opro_file, $opro_clean ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	// Borrar la carpeta privada (informes, foto del monitor y cuarentena).
	$opro_suffix = get_option( 'opro_sec_dir' );
	if ( $opro_suffix ) {
		$opro_dir = trailingslashit( $opro_up['basedir'] ) . 'opro-private-' . preg_replace( '/[^A-Za-z0-9]/', '', $opro_suffix );
		if ( is_dir( $opro_dir ) ) {
			$opro_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $opro_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $opro_it as $opro_f ) {
				$opro_f->isDir() ? @rmdir( $opro_f->getPathname() ) : @unlink( $opro_f->getPathname() ); // phpcs:ignore
			}
			@rmdir( $opro_dir ); // phpcs:ignore
		}
	}
	delete_option( 'opro_sec_dir' );
	// v2.8: nombres de imágenes (los archivos quedan con su nombre nuevo; se borran solo los registros).
	foreach ( array( 'opro_media_rename', 'opro_mr_plan', 'opro_mr_state', 'opro_mr_map', 'opro_mr_usage', 'opro_mr_batches', 'opro_mr_moves', 'opro_mr_moves_on' ) as $opro_option ) {
		delete_option( $opro_option );
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'opro\\_mr\\_b\\_%'" );
	wp_clear_scheduled_hook( 'opro_mr_ai_one' );
	wp_unschedule_hook( 'opro_avif_one' );
	foreach ( array( '_opro_lcp_auto', '_opro_lcp_votes', '_opro_lcp_url', '_opro_title', '_opro_desc', '_opro_noindex', '_opro_canonical' ) as $opro_meta ) {
		delete_post_meta_by_key( $opro_meta );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $opro_blog_id ) {
		switch_to_blog( $opro_blog_id );
		opro_uninstall_site();
		restore_current_blog();
	}
} else {
	opro_uninstall_site();
}

// Recorridos vistos (meta de usuario, global en multisite).
delete_metadata( 'user', 0, 'opro_tours_seen', '', true );
delete_metadata( 'user', 0, 'opro_expert', '', true );
delete_metadata( 'post', 0, '_opro_faq', '', true );

// Caché de páginas: advanced-cache.php propio, WP_CACHE agregado por el plugin y las copias guardadas.
$opro_drop = trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php';
if ( is_file( $opro_drop ) && false !== strpos( (string) file_get_contents( $opro_drop, false, null, 0, 600 ), 'OPRO-ADVANCED-CACHE' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	@unlink( $opro_drop ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
}
foreach ( array( ABSPATH . 'wp-config.php', dirname( ABSPATH ) . '/wp-config.php' ) as $opro_cfg ) {
	if ( is_file( $opro_cfg ) && is_writable( $opro_cfg ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
		$opro_txt = (string) file_get_contents( $opro_cfg ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$opro_new = str_replace( array( "define( 'WP_CACHE', true ); // Optimizador Pro\n", "define( 'WP_CACHE', true ); // Optimizador Pro" ), '', $opro_txt );
		if ( $opro_new !== $opro_txt ) {
			file_put_contents( $opro_cfg, $opro_new ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		break;
	}
}
/**
 * Borra una carpeta recursivamente (solo la caché del plugin).
 *
 * @param string $dir Carpeta.
 */
function opro_uninstall_rmdir( $dir ) {
	foreach ( (array) @scandir( $dir ) as $opro_i ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( '' === $opro_i || '.' === $opro_i || '..' === $opro_i ) {
			continue;
		}
		$opro_p = $dir . '/' . $opro_i;
		if ( is_dir( $opro_p ) && ! is_link( $opro_p ) ) {
			opro_uninstall_rmdir( $opro_p );
		} else {
			@unlink( $opro_p ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
		}
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
// v2.10: lista negra binaria y cola de eventos.
if ( is_dir( trailingslashit( WP_CONTENT_DIR ) . 'opro-data' ) ) {
	opro_uninstall_rmdir( trailingslashit( WP_CONTENT_DIR ) . 'opro-data' );
}
if ( is_dir( trailingslashit( WP_CONTENT_DIR ) . 'cache/opro' ) ) {
	opro_uninstall_rmdir( trailingslashit( WP_CONTENT_DIR ) . 'cache/opro' );
}

// Verificación en dos pasos e IPs conocidas (metas de usuario).
foreach ( array( '_opro_2fa_on', '_opro_2fa_secret', '_opro_2fa_codes', '_opro_2fa_pending', '_opro_2fa_last', '_opro_known_ips', '_opro_2fa_nfail', '_opro_2fa_tfirst', '_opro_google_sub' ) as $opro_um ) {
	delete_metadata( 'user', 0, $opro_um, '', true );
}
