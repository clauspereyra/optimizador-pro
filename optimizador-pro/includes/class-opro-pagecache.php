<?php
/**
 * Caché de páginas propia (reemplaza a un plugin de caché).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guarda una copia HTML de cada página para visitantes y la entrega sin ejecutar WordPress.
 */
class OPRO_PageCache {

	const OPTION    = 'opro_pagecache';
	const SIGNATURE = 'OPRO-ADVANCED-CACHE';
	const GC_HOOK   = 'opro_pagecache_gc';
	const MAX_FILES = 20000;

	/**
	 * Hooks.
	 */
	public static function init() {
		$cfg = self::config();
		if ( empty( $cfg['enabled'] ) ) {
			return;
		}
		if ( ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron() ) {
			// Respaldo si WP_CACHE no está activo: se entrega lo antes posible desde el plugin.
			if ( ! ( defined( 'WP_CACHE' ) && WP_CACHE && self::dropin_is_ours() ) ) {
				self::serve_now();
			}
			// Primero que nadie: el buffer de guardado queda "afuera" del de las optimizaciones.
			add_action( 'template_redirect', array( __CLASS__, 'start' ), 0 );
		}
		// Vaciado automático.
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_status' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'on_post_id' ) );
		add_action( 'comment_post', array( __CLASS__, 'on_comment' ), 10, 2 );
		add_action( 'wp_set_comment_status', array( __CLASS__, 'on_comment_status' ), 10, 2 );
		// v2.7: WooCommerce cambia stock y precio también con las ventas (sin guardar el producto).
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'on_wc_product' ) );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'on_wc_product' ) );
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'on_post_id' ) );
		foreach ( array( 'switch_theme', 'customize_save_after', 'wp_update_nav_menu', 'update_option_sidebars_widgets', 'activated_plugin', 'deactivated_plugin', 'upgrader_process_complete', 'elementor/core/files/clear_cache', 'update_option_permalink_structure', 'update_option_blogname', 'update_option_blogdescription' ) as $h ) {
			add_action( $h, array( __CLASS__, 'purge_all' ) );
		}
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 100 );
		add_action( 'admin_init', array( __CLASS__, 'refresh_dropin' ) );
		add_action( 'admin_post_opro_cache_purge', array( __CLASS__, 'purge_request' ) );
		if ( ! wp_next_scheduled( self::GC_HOOK ) ) {
			wp_schedule_event( time() + 600, 'hourly', self::GC_HOOK );
		}
	}

	/* =====================================================================
	 * Configuración
	 * ================================================================== */

	/**
	 * Configuración guardada.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'enabled' => false,
				'ttl'     => 10,
				'exclude' => '',
				'cookies' => '',
				'browser' => false,
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * Carpeta de las copias.
	 *
	 * @return string
	 */
	public static function dir() {
		return trailingslashit( WP_CONTENT_DIR ) . 'cache/opro/';
	}

	/**
	 * Archivo de configuración que lee advanced-cache.php.
	 *
	 * @return string
	 */
	public static function config_file() {
		return self::dir() . 'config.php';
	}

	/**
	 * Escribe el archivo de configuración para la entrega temprana.
	 *
	 * @return bool
	 */
	public static function write_config() {
		$c    = self::config();
		$dir  = self::dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . 'index.html' ) ) {
			@file_put_contents( $dir . 'index.html', '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		$exclude = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $c['exclude'] ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$exclude[] = '/' . ltrim( (string) wp_parse_url( $line, PHP_URL_PATH ), '/' );
			}
		}
		// WooCommerce: carrito, checkout y mi cuenta nunca se cachean.
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $p ) {
				$id = (int) wc_get_page_id( $p );
				if ( $id > 0 ) {
					$exclude[] = '/' . trim( (string) wp_parse_url( get_permalink( $id ), PHP_URL_PATH ), '/' ) . '/';
				}
			}
		}
		$cookies = array();
		foreach ( preg_split( '/[\s,]+/', (string) $c['cookies'] ) as $ck ) {
			$ck = preg_replace( '/[^A-Za-z0-9_\-]/', '', $ck );
			if ( '' !== $ck ) {
				$cookies[] = preg_quote( $ck, '/' );
			}
		}
		$data = array(
			'enabled' => (bool) $c['enabled'],
			'ttl'     => max( 1, min( 12, (int) $c['ttl'] ) ) * HOUR_IN_SECONDS, // v2.7: máximo 12 h (los nonces de WordPress vencen a las 12-24 h).
			'dir'     => untrailingslashit( $dir ),
			'exclude' => array_values( array_unique( $exclude ) ),
			'cookies' => implode( '|', $cookies ),
			// v2.9.1: IP bloqueadas por el firewall (no reciben copias) y encabezados de seguridad también desde la caché.
			'bans'    => $dir . 'bans.php',
			'headers' => self::security_headers(),
			'host'    => is_multisite() ? '' : strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ( wp_parse_url( home_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( home_url(), PHP_URL_PORT ) : '' ) ),
		);
		if ( class_exists( 'OPRO_Firewall' ) ) {
			OPRO_Firewall::write_bans_file();
		}
		$php = "<?php\n// Optimizador Pro: configuración de la caché (se regenera al guardar).\nif ( ! defined( 'ABSPATH' ) ) { exit; }\nreturn " . var_export( $data, true ) . ";\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		return false !== @file_put_contents( self::config_file(), $php, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Encabezados de seguridad que el firewall manda por PHP (si está activado), para repetirlos en la caché.
	 *
	 * @return array nombre => valor
	 */
	private static function security_headers() {
		$out = array();
		$csp = get_option( 'opro_csp' );
		if ( is_array( $csp ) && ! empty( $csp['on'] ) ) {
			$out[ OPRO_CSP::HEADER ] = str_replace( array( "\r", "\n" ), '', OPRO_CSP::policy() ); // v2.11.
		}
		$fw = OPRO_Firewall::config();
		if ( empty( $fw['headers_php'] ) ) {
			return $out;
		}
		foreach ( OPRO_Firewall::header_list() as $k => $v ) {
			if ( preg_match( '/^[A-Za-z\-]+$/', $k ) && false === strpbrk( (string) $v, "\r\n" ) ) {
				$out[ $k ] = (string) $v;
			}
		}
		return $out;
	}

	/**
	 * Guarda ajustes (sin activar ni desactivar).
	 *
	 * @param array $in Datos del formulario.
	 */
	public static function save_settings( $in ) {
		$c            = self::config();
		$c['ttl']     = isset( $in['ttl'] ) ? max( 1, min( 12, absint( $in['ttl'] ) ) ) : $c['ttl'];
		$c['exclude'] = isset( $in['exclude'] ) ? implode( "\n", array_slice( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( $in['exclude'] ) ) ) ), 0, 100 ) ) : $c['exclude'];
		$c['cookies'] = isset( $in['cookies'] ) ? sanitize_text_field( $in['cookies'] ) : $c['cookies'];
		update_option( self::OPTION, $c, true );
		self::write_config();
		self::purge_all();
	}

	/* =====================================================================
	 * Activar y desactivar (advanced-cache.php y WP_CACHE)
	 * ================================================================== */

	/**
	 * ¿advanced-cache.php es nuestro?
	 *
	 * @return bool
	 */
	public static function dropin_is_ours() {
		$f = trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php';
		return is_file( $f ) && false !== strpos( (string) @file_get_contents( $f, false, null, 0, 600 ), self::SIGNATURE ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Estado detallado.
	 *
	 * @return array
	 */
	public static function status() {
		$c      = self::config();
		$dropin = trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php';
		$others = OPRO_Cache::active();
		unset( $others['opro'] );
		return array(
			'enabled'     => (bool) $c['enabled'],
			'wp_cache'    => defined( 'WP_CACHE' ) && WP_CACHE,
			'dropin'      => self::dropin_is_ours() ? 'ours' : ( is_file( $dropin ) ? 'other' : 'none' ),
			'others'      => $others,
			'early'       => defined( 'WP_CACHE' ) && WP_CACHE && self::dropin_is_ours(),
			'config_ok'   => is_file( self::config_file() ),
			'writable'    => wp_is_writable( WP_CONTENT_DIR ),
			'litespeed'   => 'litespeed' === OPRO_Cache::server(),
		);
	}

	/**
	 * Activa la caché.
	 *
	 * @return array|WP_Error
	 */
	public static function enable() {
		$st = self::status();
		if ( $st['others'] ) {
			/* translators: %s: plugins */
			return new WP_Error( 'opro_pc', sprintf( __( 'Hay otro plugin de caché activo (%s). Desactivalo primero: dos cachés juntas chocan.', 'optimizador-pro' ), implode( ', ', $st['others'] ) ) );
		}
		$c            = self::config();
		$c['enabled'] = true;
		update_option( self::OPTION, $c, true );
		if ( ! self::write_config() ) {
			$c['enabled'] = false;
			update_option( self::OPTION, $c, true );
			return new WP_Error( 'opro_pc', __( 'No se pudo crear la carpeta wp-content/cache/opro (permisos del hosting).', 'optimizador-pro' ) );
		}
		$notes = array();
		// Entrega temprana: advanced-cache.php + WP_CACHE. Si no se puede, funciona igual desde el plugin (un poco menos rápido).
		$drop = self::install_dropin();
		if ( is_wp_error( $drop ) ) {
			$notes[] = $drop->get_error_message();
		} else {
			$wc = self::set_wp_cache( true );
			if ( is_wp_error( $wc ) ) {
				$notes[] = $wc->get_error_message();
			}
		}
		self::purge_all();
		return array(
			'changed' => array( __( 'Caché de páginas activada', 'optimizador-pro' ) ),
			'notes'   => $notes,
		);
	}

	/**
	 * Desactiva la caché y deja todo como estaba.
	 *
	 * @return array
	 */
	public static function disable() {
		$c            = self::config();
		$c['enabled'] = false;
		update_option( self::OPTION, $c, true );
		self::write_config();
		if ( self::dropin_is_ours() ) {
			@unlink( trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		self::set_wp_cache( false );
		self::purge_all();
		wp_clear_scheduled_hook( self::GC_HOOK );
		return array( 'changed' => array( __( 'Caché de páginas desactivada', 'optimizador-pro' ) ) );
	}

	/**
	 * Copia el código de entrega a wp-content/advanced-cache.php.
	 *
	 * @return true|WP_Error
	 */
	private static function install_dropin() {
		$f = trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php';
		if ( is_file( $f ) && ! self::dropin_is_ours() ) {
			if ( OPRO_Cache::active() ) {
				return new WP_Error( 'opro_pc', __( 'Ya existe un advanced-cache.php de otro plugin: la caché funciona desde Optimizador Pro, sin la entrega temprana.', 'optimizador-pro' ) );
			}
			// Restos de un plugin de caché desinstalado: se guarda una copia y se reemplaza.
			@copy( $f, $f . '.opro-bak' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite
		}
		$serve = (string) file_get_contents( OPRO_DIR . 'includes/cache-serve.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$serve = preg_replace( '/^<\?php\s*/', '', $serve );
		$code  = "<?php\n/**\n * " . self::SIGNATURE . " — creado por Optimizador Pro v" . OPRO_VERSION . ". Se borra solo al desactivar la caché.\n */\n" . $serve . "\nopro_cache_serve( " . var_export( self::config_file(), true ) . " );\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		if ( false === @file_put_contents( $f, $code, LOCK_EX ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite
			return new WP_Error( 'opro_pc', __( 'No se pudo escribir wp-content/advanced-cache.php: la caché funciona desde Optimizador Pro, sin la entrega temprana.', 'optimizador-pro' ) );
		}
		return true;
	}

	/**
	 * Agrega o quita define( 'WP_CACHE', true ) en wp-config.php, con verificación y vuelta atrás.
	 *
	 * @param bool $on Activar.
	 * @return true|WP_Error
	 */
	public static function set_wp_cache( $on ) {
		$file = ABSPATH . 'wp-config.php';
		if ( ! is_file( $file ) && is_file( dirname( ABSPATH ) . '/wp-config.php' ) && ! is_file( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
			$file = dirname( ABSPATH ) . '/wp-config.php';
		}
		if ( ! is_file( $file ) ) {
			return new WP_Error( 'opro_pc', __( 'No se encontró wp-config.php.', 'optimizador-pro' ) );
		}
		$orig = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$mine = "define( 'WP_CACHE', true ); // Optimizador Pro";
		if ( $on ) {
			if ( preg_match( "/^\s*define\(\s*['\"]WP_CACHE['\"]\s*,\s*true\s*\)/mi", $orig ) ) {
				return true; // Ya estaba (por ejemplo, de otro plugin de caché).
			}
			if ( preg_match( "/^\s*define\(\s*['\"]WP_CACHE['\"]/mi", $orig ) ) {
				return new WP_Error( 'opro_pc', __( 'wp-config.php define WP_CACHE como false: la caché funciona desde Optimizador Pro, sin la entrega temprana. Para activarla, cambialo a true.', 'optimizador-pro' ) );
			}
			if ( ! wp_is_writable( $file ) ) {
				return new WP_Error( 'opro_pc', __( 'wp-config.php no se puede modificar: la caché funciona desde Optimizador Pro, sin la entrega temprana.', 'optimizador-pro' ) );
			}
			$new = preg_replace( '/^<\?php\s*/', "<?php\n" . $mine . "\n", $orig, 1 );
		} else {
			if ( false === strpos( $orig, $mine ) ) {
				return true;
			}
			$new = str_replace( $mine . "\n", '', $orig );
			$new = str_replace( $mine, '', $new );
		}
		if ( null === $new || $new === $orig ) {
			return true;
		}
		if ( false === @file_put_contents( $file, $new, LOCK_EX ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, PluginCheck.CodeAnalysis.WriteFile.ABSPATHDetected
			return new WP_Error( 'opro_pc', __( 'No se pudo escribir wp-config.php.', 'optimizador-pro' ) );
		}
		if ( false === OPRO_Hardening::site_ok( array(), false, true ) ) {
			file_put_contents( $file, $orig, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, PluginCheck.CodeAnalysis.WriteFile.ABSPATHDetected
			return new WP_Error( 'opro_pc', __( 'El sitio dio error después de modificar wp-config.php y se revirtió. La caché funciona igual desde Optimizador Pro.', 'optimizador-pro' ) );
		}
		return true;
	}

	/* =====================================================================
	 * Guardado
	 * ================================================================== */

	/**
	 * Entrega temprana desde el plugin (cuando no hay advanced-cache.php).
	 */
	private static function serve_now() {
		require_once OPRO_DIR . 'includes/cache-serve.php';
		opro_cache_serve( self::config_file() );
	}

	/**
	 * ¿Esta página se puede guardar? (además de las reglas de la entrega)
	 *
	 * @return bool
	 */
	private static function cacheable() {
		if ( is_user_logged_in() || is_admin() || is_feed() || is_search() || is_404() || is_preview() || is_trackback() || is_robots() || is_customize_preview() ) {
			return false;
		}
		if ( is_singular() && post_password_required() ) {
			return false;
		}
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['elementor-preview'] ) || isset( $_GET['opro_nocache'] ) || isset( $_GET['opro_nodelay'] ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Empieza a capturar la página.
	 */
	public static function start() {
		if ( ! self::cacheable() ) {
			return;
		}
		if ( ! is_file( self::config_file() ) ) {
			return;
		}
		require_once OPRO_DIR . 'includes/cache-serve.php';
		$c = include self::config_file();
		if ( ! is_array( $c ) ) {
			return;
		}
		$file = opro_cache_key( $c );
		if ( '' === $file ) {
			return;
		}
		if ( ! headers_sent() ) {
			header( 'X-OPRO-Cache: MISS' );
		}
		ob_start(
			function ( $html ) use ( $file ) {
				return OPRO_PageCache::store( $html, $file );
			}
		);
	}

	/**
	 * Guarda la página si es una respuesta HTML completa y correcta.
	 *
	 * @param string $html HTML.
	 * @param string $file Archivo destino.
	 * @return string El mismo HTML (no se modifica la respuesta).
	 */
	public static function store( $html, $file ) {
		if ( ! is_string( $html ) || strlen( $html ) < 255 || false === stripos( $html, '</html>' ) ) {
			return $html;
		}
		if ( ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) || 200 !== (int) http_response_code() || is_user_logged_in() ) {
			return $html;
		}
		foreach ( headers_list() as $h ) {
			$l = strtolower( $h );
			if ( 0 === strpos( $l, 'content-type:' ) && false === strpos( $l, 'text/html' ) ) {
				return $html;
			}
			if ( 0 === strpos( $l, 'cache-control:' ) && preg_match( '/no-store|private/', $l ) ) {
				return $html; // v2.7: la página se marcó como personal (membresías, geolocalización…).
			}
			if ( 0 === strpos( $l, 'set-cookie:' ) && ! preg_match( '/^set-cookie:\s*(pll_language|wp-wpml_current_language|_lscache_vary)=/i', $h ) ) {
				return $html; // La página crea una sesión o cookie propia: no se comparte entre visitantes.
			}
		}
		$count = (int) get_transient( 'opro_pc_count' );
		if ( $count > self::MAX_FILES ) {
			return $html;
		}
		$dir = dirname( $file );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return $html;
		}
		$stamp = "\n<!-- Optimizador Pro: copia en caché generada el " . gmdate( 'Y-m-d H:i:s' ) . ' UTC -->';
		$tmp   = $file . '.' . getmypid() . '.tmp';
		if ( false !== @file_put_contents( $tmp, $html . $stamp, LOCK_EX ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			@rename( $tmp, $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			set_transient( 'opro_pc_count', $count + 1, DAY_IN_SECONDS );
		}
		return $html;
	}

	/* =====================================================================
	 * Vaciado
	 * ================================================================== */

	/**
	 * Borra una carpeta de caché (solo dentro de wp-content/cache/opro).
	 *
	 * @param string $path Carpeta.
	 * @param bool   $recursive Incluir subcarpetas.
	 */
	private static function rm( $path, $recursive = true ) {
		$base = wp_normalize_path( realpath( self::dir() ) ? realpath( self::dir() ) : self::dir() );
		$real = realpath( $path );
		if ( ! $real || 0 !== strpos( wp_normalize_path( $real ), trailingslashit( $base ) ) ) {
			return;
		}
		foreach ( (array) @scandir( $real ) as $item ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( '.' === $item || '..' === $item || '' === $item ) {
				continue;
			}
			$p = $real . '/' . $item;
			if ( is_dir( $p ) && ! is_link( $p ) ) {
				if ( $recursive ) {
					self::rm( $p, true );
					@rmdir( $p ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
				}
			} elseif ( preg_match( '/\.(html|tmp)$/', $item ) ) {
				@unlink( $p ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
	}

	/**
	 * Vacía toda la caché.
	 */
	public static function purge_all() {
		foreach ( array( 'http', 'https' ) as $s ) {
			if ( is_dir( self::dir() . $s ) ) {
				self::rm( self::dir() . $s, true );
			}
		}
		delete_transient( 'opro_pc_count' );
		self::queue_preload( array( 'all' ) );
	}

	/* =====================================================================
	 * Precarga (v2.5): después de vaciar, se vuelven a generar las páginas principales
	 * para que el primer visitante no espere.
	 * ================================================================== */

	/**
	 * Agrega direcciones a la cola de precarga y la programa.
	 *
	 * @param array $urls Direcciones ('all' = páginas principales).
	 */
	public static function queue_preload( $urls ) {
		if ( ! OPRO_Cache::own_enabled() ) {
			return;
		}
		$q = get_option( 'opro_pc_preload', array() );
		$q = is_array( $q ) ? $q : array();
		foreach ( (array) $urls as $u ) {
			$q[ $u ] = 1;
		}
		update_option( 'opro_pc_preload', array_slice( $q, -200, null, true ), false );
		if ( ! wp_next_scheduled( 'opro_cache_preload' ) ) {
			wp_schedule_single_event( time() + 90, 'opro_cache_preload' ); // Se espera a que terminen los cambios seguidos.
		}
	}

	/**
	 * Páginas principales: inicio, las del menú y las últimas entradas.
	 *
	 * @return array
	 */
	public static function main_urls() {
		$urls = array( home_url( '/' ) );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( wp_get_nav_menus() as $m ) {
			foreach ( (array) wp_get_nav_menu_items( $m->term_id ) as $it ) {
				if ( ! empty( $it->url ) && $host === (string) wp_parse_url( $it->url, PHP_URL_HOST ) && false === strpos( $it->url, '#' ) ) {
					$urls[] = $it->url;
				}
			}
		}
		foreach ( get_posts( array( 'numberposts' => 5, 'post_status' => 'publish', 'suppress_filters' => true ) ) as $p ) {
			$urls[] = get_permalink( $p );
		}
		return array_slice( array_values( array_unique( array_filter( $urls ) ) ), 0, 30 );
	}

	/**
	 * Tarea programada: pide las páginas como un visitante (de a una, con pausa) para que se guarden.
	 */
	public static function preload() {
		if ( ! OPRO_Cache::own_enabled() ) {
			delete_option( 'opro_pc_preload' );
			return;
		}
		$q = get_option( 'opro_pc_preload', array() );
		$q = is_array( $q ) ? array_keys( $q ) : array();
		if ( in_array( 'all', $q, true ) ) {
			$q = array_merge( array_diff( $q, array( 'all' ) ), self::main_urls() );
		}
		$q     = array_values( array_unique( $q ) );
		$until = microtime( true ) + 25;
		while ( $q && microtime( true ) < $until ) {
			$u = array_shift( $q );
			wp_remote_get(
				$u,
				array(
					'timeout'     => 15,
					'redirection' => 0,
					'sslverify'   => false,
					'user-agent'  => 'Mozilla/5.0 (compatible; OptimizadorPro-Preload; +' . home_url( '/' ) . ')',
					'headers'     => array( 'Accept' => 'text/html' ),
				)
			);
			usleep( 300000 ); // Sin apurar al servidor compartido.
		}
		if ( $q ) {
			update_option( 'opro_pc_preload', array_fill_keys( $q, 1 ), false );
			wp_schedule_single_event( time() + 60, 'opro_cache_preload' );
		} else {
			delete_option( 'opro_pc_preload' );
		}
	}

	/**
	 * Vacía la copia de una URL (solo esa página, no las de abajo).
	 *
	 * @param string $url URL.
	 */
	public static function purge_url( $url ) {
		$port = (int) wp_parse_url( $url, PHP_URL_PORT );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) . ( $port ? '_' . $port : '' );
		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		if ( '' === $host ) {
			return;
		}
		foreach ( array( 'http', 'https' ) as $s ) {
			$dir = self::dir() . $s . '/' . $host . '/' . ( '' === $path ? '' : rawurldecode( $path ) . '/' );
			if ( is_file( $dir . 'index.html' ) ) {
				@unlink( $dir . 'index.html' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			// Paginación de archivos: /page/2/…
			if ( is_dir( $dir . 'page' ) ) {
				self::rm( $dir . 'page', true );
			}
		}
	}

	/**
	 * Vacía una entrada y todo lo que la muestra (inicio, blog, categorías, etiquetas, autor).
	 *
	 * @param int $post_id Entrada.
	 */
	public static function purge_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		// Plantillas de Elementor (encabezado, pie, popups) y bloques reutilizables: aparecen en todo el sitio.
		if ( in_array( $post->post_type, array( 'elementor_library', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'ae_global_templates' ), true ) ) {
			self::purge_all();
			return;
		}
		$pto = get_post_type_object( $post->post_type );
		if ( ! $pto || ! $pto->public ) {
			return;
		}
		$urls   = array( home_url( '/' ), get_permalink( $post ) );
		$blog   = (int) get_option( 'page_for_posts' );
		if ( $blog ) {
			$urls[] = get_permalink( $blog );
		}
		$archive = get_post_type_archive_link( $post->post_type );
		if ( $archive ) {
			$urls[] = $archive;
		}
		foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
			$terms = get_the_terms( $post, $tax );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $t ) {
					$link = get_term_link( $t );
					if ( ! is_wp_error( $link ) ) {
						$urls[] = $link;
					}
				}
			}
		}
		$urls[] = get_author_posts_url( (int) $post->post_author );
		foreach ( array_unique( array_filter( $urls ) ) as $u ) {
			self::purge_url( $u );
		}
		if ( 'publish' === $post->post_status ) {
			self::queue_preload( array( home_url( '/' ), get_permalink( $post ) ) );
		}
	}

	/**
	 * Cambio de estado de una entrada.
	 *
	 * @param string  $new  Estado nuevo.
	 * @param string  $old  Estado anterior.
	 * @param WP_Post $post Entrada.
	 */
	public static function on_post_status( $new, $old, $post ) {
		if ( 'publish' === $new || 'publish' === $old ) {
			self::purge_post( $post->ID );
		}
	}

	/**
	 * Cambió el stock de un producto o variación.
	 *
	 * @param WC_Product $product Producto.
	 */
	public static function on_wc_product( $product ) {
		if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
			$id = method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
			self::purge_post( (int) $id );
		}
	}

	/**
	 * Entrada borrada.
	 *
	 * @param int $post_id ID.
	 */
	public static function on_post_id( $post_id ) {
		self::purge_post( $post_id );
	}

	/**
	 * Comentario nuevo aprobado.
	 *
	 * @param int        $id       Comentario.
	 * @param int|string $approved Estado.
	 */
	public static function on_comment( $id, $approved ) {
		if ( 1 === (int) $approved ) {
			$c = get_comment( $id );
			if ( $c ) {
				self::purge_post( (int) $c->comment_post_ID );
			}
		}
	}

	/**
	 * Cambio de estado de un comentario.
	 *
	 * @param int    $id     Comentario.
	 * @param string $status Estado.
	 */
	public static function on_comment_status( $id, $status ) {
		$c = get_comment( $id );
		if ( $c ) {
			self::purge_post( (int) $c->comment_post_ID );
		}
	}

	/**
	 * Borra las copias vencidas (cada hora).
	 */
	public static function gc() {
		$c   = self::config();
		$ttl = max( 1, (int) $c['ttl'] ) * HOUR_IN_SECONDS;
		$n   = 0;
		$stack = array();
		foreach ( array( 'http', 'https' ) as $s ) {
			if ( is_dir( self::dir() . $s ) ) {
				$stack[] = self::dir() . $s;
			}
		}
		$start = microtime( true );
		while ( $stack && ( microtime( true ) - $start ) < 15 ) {
			$d = array_pop( $stack );
			foreach ( (array) @scandir( $d ) as $item ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( '.' === $item || '..' === $item || '' === $item ) {
					continue;
				}
				$p = $d . '/' . $item;
				if ( is_dir( $p ) && ! is_link( $p ) ) {
					$stack[] = $p;
				} elseif ( preg_match( '/\.(html|tmp)$/', $item ) ) {
					$n++;
					if ( time() - (int) @filemtime( $p ) > $ttl ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						@unlink( $p ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
						$n--;
					}
				}
			}
		}
		set_transient( 'opro_pc_count', $n, DAY_IN_SECONDS );
	}

	/**
	 * Cantidad de copias y tamaño.
	 *
	 * @return array [ files, bytes ]
	 */
	public static function stats() {
		$files = 0;
		$bytes = 0;
		$stack = array();
		foreach ( array( 'http', 'https' ) as $s ) {
			if ( is_dir( self::dir() . $s ) ) {
				$stack[] = self::dir() . $s;
			}
		}
		$start = microtime( true );
		while ( $stack && ( microtime( true ) - $start ) < 3 ) {
			$d = array_pop( $stack );
			foreach ( (array) @scandir( $d ) as $item ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( '.' === $item || '..' === $item || '' === $item ) {
					continue;
				}
				$p = $d . '/' . $item;
				if ( is_dir( $p ) ) {
					$stack[] = $p;
				} elseif ( 'index.html' === $item ) {
					$files++;
					$bytes += (int) @filesize( $p ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
			}
		}
		return array(
			'files' => $files,
			'bytes' => $bytes,
		);
	}

	/* =====================================================================
	 * Barra de administración
	 * ================================================================== */

	/**
	 * Botón "Vaciar caché" en la barra superior.
	 *
	 * @param WP_Admin_Bar $bar Barra.
	 */
	public static function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'opro-cache-purge',
				'title' => __( 'Vaciar caché', 'optimizador-pro' ),
				'href'  => wp_nonce_url( admin_url( 'admin-post.php?action=opro_cache_purge' ), 'opro_cache_purge' ),
			)
		);
	}

	/**
	 * Acción del botón.
	 */
	public static function purge_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sin permisos.', 'optimizador-pro' ), 403 );
		}
		check_admin_referer( 'opro_cache_purge' );
		self::purge_all();
		set_transient( 'opro_success_' . get_current_user_id(), __( 'Caché vaciada.', 'optimizador-pro' ), 120 );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/* =====================================================================
	 * Gzip y caché del navegador (.htaccess)
	 * ================================================================== */

	/**
	 * Reglas de .htaccess.
	 *
	 * @return array
	 */
	public static function browser_rules() {
		return array(
			'<IfModule mod_deflate.c>',
			'AddOutputFilterByType DEFLATE text/html text/plain text/css text/xml application/xml application/xhtml+xml application/rss+xml application/javascript application/x-javascript application/json image/svg+xml font/ttf font/otf',
			'</IfModule>',
			'<IfModule mod_expires.c>',
			'ExpiresActive On',
			'ExpiresByType image/jpeg "access plus 1 year"',
			'ExpiresByType image/png "access plus 1 year"',
			'ExpiresByType image/gif "access plus 1 year"',
			'ExpiresByType image/webp "access plus 1 year"',
			'ExpiresByType image/avif "access plus 1 year"',
			'ExpiresByType image/svg+xml "access plus 1 year"',
			'ExpiresByType image/x-icon "access plus 1 year"',
			'ExpiresByType video/mp4 "access plus 1 year"',
			'ExpiresByType text/css "access plus 1 year"',
			'ExpiresByType application/javascript "access plus 1 year"',
			'ExpiresByType text/javascript "access plus 1 year"',
			'ExpiresByType font/woff2 "access plus 1 year"',
			'ExpiresByType font/woff "access plus 1 year"',
			'ExpiresByType application/font-woff2 "access plus 1 year"',
			'</IfModule>',
		);
	}

	/**
	 * Activa o quita las reglas de navegador (con verificación y vuelta atrás).
	 *
	 * @param bool $on Activar.
	 * @return true|WP_Error
	 */
	public static function set_browser( $on ) {
		if ( ! OPRO_Hardening::supported() ) {
			return new WP_Error( 'opro_pc', __( 'El servidor no usa .htaccess (Nginx): la compresión y la caché del navegador se configuran en el hosting.', 'optimizador-pro' ) );
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = trailingslashit( get_home_path() ) . '.htaccess';
		if ( file_exists( $file ) ? ! wp_is_writable( $file ) : ! wp_is_writable( dirname( $file ) ) ) {
			return new WP_Error( 'opro_pc', __( 'El .htaccess no se puede modificar (permisos).', 'optimizador-pro' ) );
		}
		$backup = file_exists( $file ) ? (string) file_get_contents( $file ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! insert_with_markers( $file, 'Optimizador Pro - cache', $on ? self::browser_rules() : array() ) ) {
			return new WP_Error( 'opro_pc', __( 'No se pudo escribir el .htaccess.', 'optimizador-pro' ) );
		}
		if ( $on && true !== OPRO_Hardening::site_ok() ) {
			if ( null === $backup ) {
				@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			} else {
				file_put_contents( $file, $backup ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
			return new WP_Error( 'opro_pc', __( 'El servidor no aceptó las reglas y se revirtieron automáticamente.', 'optimizador-pro' ) );
		}
		$c            = self::config();
		$c['browser'] = (bool) $on;
		update_option( self::OPTION, $c, true );
		return true;
	}

	/* =====================================================================
	 * Pasar de WP Fastest Cache
	 * ================================================================== */

	/**
	 * Desactiva WP Fastest Cache y activa la caché propia en un paso (se puede volver atrás).
	 *
	 * @return array|WP_Error
	 */
	public static function switch_from_wpfc() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return new WP_Error( 'opro_pc', __( 'Sin permisos para desactivar plugins.', 'optimizador-pro' ) );
		}
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$file = '';
		foreach ( (array) get_option( 'active_plugins', array() ) as $p ) {
			if ( 0 === strpos( $p, 'wp-fastest-cache/' ) ) {
				$file = $p;
			}
		}
		if ( ! $file ) {
			return new WP_Error( 'opro_pc', __( 'WP Fastest Cache no está activo.', 'optimizador-pro' ) );
		}
		$browser = false;
		$s       = OPRO_Cache::wpfc_settings();
		if ( is_array( $s ) && ( ! empty( $s['wpFastestCacheGzip'] ) || ! empty( $s['wpFastestCacheLBC'] ) ) ) {
			$browser = true;
		}
		deactivate_plugins( $file );
		// WP Fastest Cache sigue "activo" en este pedido: se habilita la caché propia sin chequear conflictos.
		$c            = self::config();
		$c['enabled'] = true;
		update_option( self::OPTION, $c, true );
		self::write_config();
		$drop  = self::install_dropin();
		$notes = array();
		if ( is_wp_error( $drop ) ) {
			$notes[] = $drop->get_error_message();
		} else {
			$wc = self::set_wp_cache( true );
			if ( is_wp_error( $wc ) ) {
				$notes[] = $wc->get_error_message();
			}
		}
		if ( $browser ) {
			$b = self::set_browser( true );
			if ( is_wp_error( $b ) ) {
				$notes[] = $b->get_error_message();
			}
		}
		self::purge_all();
		OPRO_Changes::record(
			__( 'Caché: WP Fastest Cache reemplazado por la caché de Optimizador Pro', 'optimizador-pro' ),
			'pagecache_switch',
			array( 'plugin' => $file ),
			array( __( 'WP Fastest Cache desactivado (no borrado)', 'optimizador-pro' ) )
		);
		return array(
			'changed' => array( __( 'WP Fastest Cache desactivado y caché de Optimizador Pro activada', 'optimizador-pro' ) ),
			'notes'   => $notes,
		);
	}

	/**
	 * Deshace el cambio: desactiva la caché propia y reactiva WP Fastest Cache.
	 *
	 * @param array $data Datos.
	 * @return true|WP_Error
	 */
	public static function undo_switch( $data ) {
		self::disable();
		if ( ! function_exists( 'activate_plugin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$r = activate_plugin( (string) $data['plugin'] );
		return is_wp_error( $r ) ? $r : true;
	}

	/**
	 * Después de actualizar el plugin, renueva wp-content/advanced-cache.php (es una copia del código de entrega).
	 */
	public static function refresh_dropin() {
		if ( ! self::dropin_is_ours() ) {
			return;
		}
		$f    = trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php';
		$head = (string) file_get_contents( $f, false, null, 0, 400 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === strpos( $head, 'Optimizador Pro v' . OPRO_VERSION . '.' ) ) {
			self::install_dropin();
		}
	}
}
