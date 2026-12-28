<?php
/**
 * Control de actualizaciones (v2.16): qué se actualiza solo, qué no y qué queda congelado, en general y uno por uno.
 * También encuentra quién bloquea las actualizaciones de WordPress en este sitio.
 *
 * Las automáticas de plugins y temas las hace OPRO_Safeup (con copia, revisión y vuelta atrás). Las de WordPress y
 * las traducciones las hace WordPress, con lo que se elija acá.
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reglas y diagnóstico.
 */
class OPRO_Updates {

	const OPTION = 'opro_updates';

	/**
	 * Leer lo que informa WordPress sin esconder lo congelado.
	 *
	 * @var bool
	 */
	private static $raw = false;

	/**
	 * ¿Puede manejar las actualizaciones? No alcanza con current_user_can( 'update_plugins' ): si el sitio las tiene
	 * bloqueadas, WordPress se lo niega a todos y justamente hace falta entrar para ver quién las bloquea.
	 *
	 * @return bool
	 */
	public static function can() {
		if ( is_multisite() ) {
			return current_user_can( 'manage_network_options' );
		}
		$u = wp_get_current_user();
		return current_user_can( 'manage_options' ) && ! empty( $u->allcaps['install_plugins'] );
	}

	/**
	 * Ajustes. Sin configurar, se respeta lo que ya estaba: WordPress decide, o las automáticas con red si estaban encendidas.
	 *
	 * @return array
	 */
	public static function config() {
		$c  = get_option( self::OPTION, null );
		$su = get_option( 'opro_safeup' );
		$g  = is_array( $su ) && ! empty( $su['auto'] ) ? 'on' : 'wp';
		$c  = array_merge(
			array(
				'plugins' => $g,   // Valores: wp, on, off.
				'themes'  => $g,
				'items'   => array(), // Excepciones: "plugin:archivo" o "theme:carpeta" => on|off|freeze.
				'core'    => 'wp', // Valores: wp, all, minor, off.
				'lang'    => 'wp', // Valores: wp, on, off.
				'hour'    => 3,
				'days'    => array( 1, 2, 3, 4, 5, 6, 7 ),
				'force'   => 0,
			),
			is_array( $c ) ? $c : array()
		);
		if ( ! is_array( get_option( self::OPTION, null ) ) ) {
			$c['plugins'] = $g;
			$c['themes']  = $g;
		}
		return $c;
	}

	/**
	 * ¿Hay algo elegido? (si no, no se engancha nada).
	 *
	 * @param array $c Ajustes.
	 * @return bool
	 */
	public static function managed( $c = null ) {
		$c = $c ? $c : self::config();
		return 'wp' !== $c['plugins'] || 'wp' !== $c['themes'] || 'wp' !== $c['core'] || 'wp' !== $c['lang'] || $c['items'] || $c['force'];
	}

	/**
	 * Guarda los ajustes.
	 *
	 * @param array $in Datos.
	 */
	public static function save( $in ) {
		$c    = self::config();
		$pick = function ( $k, $ok ) use ( $in, &$c ) {
			if ( isset( $in[ $k ] ) && in_array( $in[ $k ], $ok, true ) ) {
				$c[ $k ] = $in[ $k ];
			}
		};
		$pick( 'plugins', array( 'wp', 'on', 'off' ) );
		$pick( 'themes', array( 'wp', 'on', 'off' ) );
		$pick( 'core', array( 'wp', 'all', 'minor', 'off' ) );
		$pick( 'lang', array( 'wp', 'on', 'off' ) );
		if ( isset( $in['hour'] ) ) {
			$c['hour'] = max( 0, min( 23, absint( $in['hour'] ) ) );
		}
		if ( isset( $in['days'] ) ) {
			$d         = array_values( array_unique( array_filter( array_map( 'absint', (array) $in['days'] ), function ( $x ) { return $x >= 1 && $x <= 7; } ) ) );
			$c['days'] = $d ? $d : array( 1, 2, 3, 4, 5, 6, 7 );
		}
		if ( isset( $in['force'] ) ) {
			$c['force'] = $in['force'] ? 1 : 0;
		}
		if ( isset( $in['items'] ) && is_array( $in['items'] ) ) {
			$old = $c['items'];
			foreach ( $in['items'] as $k => $v ) {
				$k = (string) $k;
				if ( ! preg_match( '#^(plugin|theme):[^<>"\']{1,190}$#', $k ) ) {
					continue;
				}
				unset( $c['items'][ $k ] );
				if ( in_array( $v, array( 'on', 'off', 'freeze' ), true ) ) {
					$c['items'][ $k ] = $v;
				}
			}
			if ( $old !== $c['items'] ) {
				self::refresh_soon();
			}
		}
		update_option( self::OPTION, $c, true );
		// OPRO_Safeup trabaja de noche solo si hay algo para que actualice.
		$auto = 'on' === $c['plugins'] || 'on' === $c['themes'] || in_array( 'on', $c['items'], true );
		$su   = array( 'auto' => $auto );
		if ( isset( $in['wait'] ) ) {
			$su['wait'] = $in['wait'];
		}
		OPRO_Safeup::save( $su );
		wp_clear_scheduled_hook( 'opro_safeup_next' );
		OPRO_Safeup::daily();
	}

	/**
	 * Vuelve a preguntar por versiones nuevas en la próxima carga.
	 */
	private static function refresh_soon() {
		foreach ( array( 'update_plugins', 'update_themes' ) as $t ) {
			$v = self::raw( $t );
			if ( is_object( $v ) ) {
				$v->last_checked = 0;
				set_site_transient( $t, $v );
			}
		}
	}

	/**
	 * Regla que corre para un componente.
	 *
	 * @param string $key "plugin:archivo" o "theme:carpeta".
	 * @return string wp|on|off|freeze
	 */
	public static function rule( $key ) {
		$c = self::config();
		if ( isset( $c['items'][ $key ] ) ) {
			return $c['items'][ $key ];
		}
		return 0 === strpos( $key, 'theme:' ) ? $c['themes'] : $c['plugins'];
	}

	/* =====================================================================
	 * Enganches con WordPress
	 * ================================================================== */

	/**
	 * Hooks (solo si hay algo elegido).
	 */
	public static function init() {
		$c = self::config();
		add_filter( 'auto_update_plugin', array( __CLASS__, 'decide' ), 999, 2 );
		add_filter( 'auto_update_theme', array( __CLASS__, 'decide' ), 999, 2 );
		add_filter( 'plugin_auto_update_setting_html', array( __CLASS__, 'plugins_column' ), 999, 2 );
		if ( 'wp' !== $c['core'] ) {
			$minor = 'off' !== $c['core'];
			$major = 'all' === $c['core'];
			add_filter( 'allow_minor_auto_core_updates', $minor ? '__return_true' : '__return_false', 999 );
			add_filter( 'allow_major_auto_core_updates', $major ? '__return_true' : '__return_false', 999 );
			add_filter( 'allow_dev_auto_core_updates', '__return_false', 999 );
			if ( $minor ) {
				add_filter( 'automatic_updater_disabled', '__return_false', 999 );
			}
		}
		if ( 'wp' !== $c['lang'] ) {
			add_filter( 'auto_update_translation', 'on' === $c['lang'] ? '__return_true' : '__return_false', 999 );
		} elseif ( self::constant_on( 'AUTOMATIC_UPDATER_DISABLED' ) && 'wp' !== $c['core'] ) {
			add_filter( 'auto_update_translation', '__return_false', 999 ); // Lo destrabado es solo WordPress.
		}
		if ( in_array( 'freeze', $c['items'], true ) ) {
			add_filter( 'site_transient_update_plugins', array( __CLASS__, 'hide_frozen' ), 999 );
			add_filter( 'site_transient_update_themes', array( __CLASS__, 'hide_frozen' ), 999 );
		}
		if ( $c['force'] ) {
			add_action( 'init', array( __CLASS__, 'force' ), PHP_INT_MAX );
			add_action( 'admin_init', array( __CLASS__, 'force' ), 0 );
		}
	}

	/**
	 * Clave de un ítem de WordPress.
	 *
	 * @param object $item Ítem.
	 * @return string
	 */
	private static function key_of( $item ) {
		if ( ! empty( $item->plugin ) ) {
			return 'plugin:' . $item->plugin;
		}
		return ! empty( $item->theme ) ? 'theme:' . $item->theme : '';
	}

	/**
	 * ¿Lo actualiza WordPress por su cuenta? Lo que está en automático lo hace OPRO_Safeup, con red.
	 *
	 * @param bool|null $update Lo que decidió WordPress.
	 * @param object    $item   Plugin o tema.
	 * @return bool|null
	 */
	public static function decide( $update, $item ) {
		$k = is_object( $item ) ? self::key_of( $item ) : '';
		if ( '' === $k ) {
			return $update;
		}
		$r = self::rule( $k );
		if ( 'wp' === $r ) {
			return self::constant_on( 'AUTOMATIC_UPDATER_DISABLED' ) ? false : $update;
		}
		if ( 'on' !== $r ) {
			return false;
		}
		if ( 'plugin:' . plugin_basename( OPRO_FILE ) === $k ) {
			return true; // Este plugin se actualiza por la vía de WordPress, con la firma revisada.
		}
		// En la pantalla de Plugins se informa lo que va a pasar; cuando WordPress actualiza de verdad, se le saca.
		return is_admin() && ! wp_doing_cron() && ! doing_action( 'wp_maybe_auto_update' );
	}

	/**
	 * Columna "Actualizaciones automáticas" de la pantalla Plugins.
	 *
	 * @param string $html Texto de WordPress.
	 * @param string $file Plugin.
	 * @return string
	 */
	public static function plugins_column( $html, $file ) {
		$r = self::rule( 'plugin:' . $file );
		if ( 'wp' === $r ) {
			return $html;
		}
		$t = array(
			'on'     => __( 'Automática', 'optimizador-pro' ),
			'off'    => __( 'Solo a mano', 'optimizador-pro' ),
			'freeze' => __( 'Congelado', 'optimizador-pro' ),
		);
		return esc_html( $t[ $r ] ) . '<br><a href="' . esc_url( admin_url( 'admin.php?page=optimizador-pro&tab=actualizaciones' ) ) . '">' . esc_html__( 'Cambiar en Optimizador Pro', 'optimizador-pro' ) . '</a>';
	}

	/**
	 * WordPress no ofrece actualizar lo congelado.
	 *
	 * @param object|false $v Datos guardados.
	 * @return object|false
	 */
	public static function hide_frozen( $v ) {
		if ( self::$raw || ! is_object( $v ) || empty( $v->response ) || ! is_array( $v->response ) ) {
			return $v;
		}
		$type = 'site_transient_update_themes' === current_filter() ? 'theme:' : 'plugin:';
		$out  = clone $v;
		foreach ( self::config()['items'] as $k => $r ) {
			if ( 'freeze' === $r && 0 === strpos( $k, $type ) ) {
				unset( $out->response[ substr( $k, strlen( $type ) ) ] );
			}
		}
		return $out;
	}

	/**
	 * Lo que WordPress tiene guardado, con lo congelado incluido.
	 *
	 * @param string $name update_plugins|update_themes|update_core.
	 * @return mixed
	 */
	public static function raw( $name ) {
		self::$raw = true;
		$v         = get_site_transient( $name );
		self::$raw = false;
		return $v;
	}

	/* =====================================================================
	 * Quién bloquea
	 * ================================================================== */

	/**
	 * Filtros con los que un plugin o el tema apagan las actualizaciones.
	 */
	const HOOKS = array( 'pre_site_transient_update_core', 'pre_site_transient_update_plugins', 'pre_site_transient_update_themes', 'automatic_updater_disabled', 'file_mod_allowed', 'auto_update_core', 'allow_minor_auto_core_updates', 'allow_major_auto_core_updates', 'auto_update_plugin', 'auto_update_theme', 'auto_update_translation' );

	/**
	 * Búsquedas de versiones nuevas que hace WordPress y que algunos plugins quitan.
	 */
	const CHECKS = array(
		array( 'admin_init', '_maybe_update_core' ),
		array( 'admin_init', '_maybe_update_plugins' ),
		array( 'admin_init', '_maybe_update_themes' ),
		array( 'wp_version_check', 'wp_version_check' ),
		array( 'wp_update_plugins', 'wp_update_plugins' ),
		array( 'wp_update_themes', 'wp_update_themes' ),
		array( 'wp_maybe_auto_update', 'wp_maybe_auto_update' ),
		array( 'load-update-core.php', 'wp_update_plugins' ),
		array( 'load-update-core.php', 'wp_update_themes' ),
		array( 'load-plugins.php', 'wp_update_plugins' ),
		array( 'load-themes.php', 'wp_update_themes' ),
	);

	/**
	 * ¿La constante está definida y encendida?
	 *
	 * @param string $name Constante.
	 * @return bool
	 */
	public static function constant_on( $name ) {
		return defined( $name ) && constant( $name );
	}

	/**
	 * Archivo donde está definida una función enganchada.
	 *
	 * @param mixed $cb Función.
	 * @return string
	 */
	private static function file_of( $cb ) {
		try {
			if ( is_string( $cb ) && false !== strpos( $cb, '::' ) ) {
				$cb = explode( '::', $cb, 2 );
			}
			if ( is_array( $cb ) ) {
				$r = new ReflectionMethod( $cb[0], $cb[1] );
			} elseif ( $cb instanceof Closure || is_string( $cb ) ) {
				$r = new ReflectionFunction( $cb );
			} else {
				$r = new ReflectionMethod( $cb, '__invoke' );
			}
			return wp_normalize_path( (string) $r->getFileName() );
		} catch ( ReflectionException $e ) {
			return '';
		}
	}

	/**
	 * Nombre de quien es dueño de un archivo.
	 *
	 * @param string $file Archivo.
	 * @return string '' si es de WordPress o de este plugin.
	 */
	private static function owner( $file ) {
		$pl = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		$mu = trailingslashit( wp_normalize_path( WPMU_PLUGIN_DIR ) );
		if ( '' === $file || 0 === strpos( $file, wp_normalize_path( OPRO_DIR ) ) ) {
			return '';
		}
		if ( 0 === strpos( $file, $mu ) ) {
			/* translators: %s: file */
			return sprintf( __( 'el archivo mu-plugins/%s (suele ponerlo el hosting)', 'optimizador-pro' ), substr( $file, strlen( $mu ) ) );
		}
		if ( 0 === strpos( $file, $pl ) ) {
			$dir = strtok( substr( $file, strlen( $pl ) ), '/' );
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			foreach ( get_plugins() as $f => $d ) {
				if ( strtok( $f, '/' ) === $dir ) {
					/* translators: %s: plugin */
					return sprintf( __( 'el plugin %s', 'optimizador-pro' ), wp_strip_all_tags( $d['Name'] ) );
				}
			}
			/* translators: %s: plugin */
			return sprintf( __( 'el plugin %s', 'optimizador-pro' ), $dir );
		}
		foreach ( array( get_stylesheet_directory(), get_template_directory() ) as $t ) {
			if ( 0 === strpos( $file, trailingslashit( wp_normalize_path( $t ) ) ) ) {
				/* translators: %s: file */
				return sprintf( __( 'el tema (%s)', 'optimizador-pro' ), basename( $t ) . '/' . substr( $file, strlen( trailingslashit( wp_normalize_path( $t ) ) ) ) );
			}
		}
		$root = wp_normalize_path( ABSPATH );
		if ( 0 === strpos( $file, $root . 'wp-includes/' ) || 0 === strpos( $file, $root . 'wp-admin/' ) ) {
			return '';
		}
		return 0 === strpos( $file, $root ) ? substr( $file, strlen( $root ) ) : basename( $file );
	}

	/**
	 * Funciones ajenas enganchadas a un filtro. Las de una línea de WordPress (__return_true…) no dicen quién las puso.
	 *
	 * @param string $hook Filtro.
	 * @return array [ prioridad, función, dueño ]
	 */
	private static function foreign( $hook ) {
		global $wp_filter;
		$out = array();
		if ( empty( $wp_filter[ $hook ] ) ) {
			return $out;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $p => $list ) {
			foreach ( $list as $x ) {
				$cb   = $x['function'];
				$name = is_string( $cb ) ? $cb : '';
				if ( 999 === $p && in_array( $name, array( '__return_true', '__return_false' ), true ) ) {
					continue; // Lo puso esta clase.
				}
				if ( 0 === strpos( $name, '__return_' ) ) {
					$out[] = array( $p, $cb, __( 'un plugin, el tema o un código agregado', 'optimizador-pro' ) );
					continue;
				}
				$o = self::owner( self::file_of( $cb ) );
				if ( '' !== $o ) {
					$out[] = array( $p, $cb, $o );
				}
			}
		}
		return $out;
	}

	/**
	 * Quita los bloqueos puestos por código y devuelve las búsquedas de WordPress que faltan.
	 */
	public static function force() {
		foreach ( self::HOOKS as $h ) {
			foreach ( self::foreign( $h ) as $f ) {
				remove_filter( $h, $f[1], $f[0] );
			}
		}
		foreach ( self::CHECKS as $x ) {
			if ( function_exists( $x[1] ) && false === has_action( $x[0], $x[1] ) ) {
				add_action( $x[0], $x[1] );
			}
		}
		if ( function_exists( 'wp_schedule_update_checks' ) ) {
			wp_schedule_update_checks();
		}
	}

	/**
	 * Archivo wp-config.php.
	 *
	 * @return string '' si no se encuentra.
	 */
	private static function config_file() {
		$f = ABSPATH . 'wp-config.php';
		if ( ! is_file( $f ) && is_file( dirname( ABSPATH ) . '/wp-config.php' ) && ! is_file( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
			$f = dirname( ABSPATH ) . '/wp-config.php';
		}
		return is_file( $f ) ? $f : '';
	}

	/**
	 * Expresión para la línea de una constante. Solo líneas enteras: lo demás se cambia a mano.
	 *
	 * @param string $name Constante.
	 * @return string
	 */
	private static function line( $name ) {
		return '/^([ \t]*)(define\(\s*[\'"]' . preg_quote( $name, '/' ) . '[\'"]\s*,[^;\r\n]*\)\s*;[ \t]*(?:(?:\/\/|#)[^\r\n]*)?)(\r?)$/mi';
	}

	/**
	 * Constantes que se pueden destrabar desde el panel.
	 */
	const CONSTANTS = array( 'DISALLOW_FILE_MODS', 'AUTOMATIC_UPDATER_DISABLED', 'WP_AUTO_UPDATE_CORE', 'WP_HTTP_BLOCK_EXTERNAL' );

	/**
	 * ¿Dónde está definida una constante?
	 *
	 * @param string $name Constante.
	 * @return array [ texto, se puede cambiar desde acá ]
	 */
	private static function where( $name ) {
		$f = self::config_file();
		$c = $f && is_readable( $f ) ? (string) file_get_contents( $f ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( preg_match( self::line( $name ), $c ) ) {
			return array( 'wp-config.php', wp_is_writable( $f ) );
		}
		if ( preg_match( '/[\'"]' . preg_quote( $name, '/' ) . '[\'"]/', $c ) ) {
			return array( __( 'wp-config.php, dentro de una condición: hay que cambiarlo a mano', 'optimizador-pro' ), false );
		}
		foreach ( (array) glob( trailingslashit( WPMU_PLUGIN_DIR ) . '*.php' ) as $m ) {
			if ( is_readable( $m ) && filesize( $m ) < MB_IN_BYTES && false !== strpos( (string) file_get_contents( $m ), $name ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				return array( 'wp-content/mu-plugins/' . basename( $m ), false );
			}
		}
		return array( __( 'el hosting o un plugin (no está en wp-config.php)', 'optimizador-pro' ), false );
	}

	/**
	 * Saca o repone una constante de wp-config.php. Se comenta la línea, se prueba el sitio y, si falla, se deja como estaba.
	 *
	 * @param string $name Constante.
	 * @param bool   $lock Volver a poner el bloqueo.
	 * @return true|WP_Error
	 */
	public static function set_constant( $name, $lock ) {
		$f = self::config_file();
		if ( ! in_array( $name, self::CONSTANTS, true ) || '' === $f ) {
			return new WP_Error( 'opro_up', __( 'No se encontró wp-config.php.', 'optimizador-pro' ) );
		}
		$orig = (string) file_get_contents( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$mark = '// Optimizador Pro lo destrabó: ';
		$new  = $lock
			? preg_replace( '/^([ \t]*)' . preg_quote( $mark, '/' ) . '(define\(\s*[\'"]' . preg_quote( $name, '/' ) . '[\'"])/m', '$1$2', $orig )
			: preg_replace( self::line( $name ), '$1' . $mark . '$2$3', $orig );
		if ( ! is_string( $new ) || $new === $orig ) {
			return new WP_Error( 'opro_up', __( 'Esa línea no está en wp-config.php de una forma que se pueda cambiar sin riesgo: hay que hacerlo a mano.', 'optimizador-pro' ) );
		}
		if ( ! wp_is_writable( $f ) || false === @file_put_contents( $f, $new, LOCK_EX ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'opro_up', __( 'El hosting no deja escribir wp-config.php.', 'optimizador-pro' ) );
		}
		self::forget_file( $f );
		if ( false === OPRO_Hardening::site_ok( array(), false, true ) ) {
			file_put_contents( $f, $orig, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			self::forget_file( $f );
			return new WP_Error( 'opro_up', __( 'El sitio dio error después del cambio y se dejó wp-config.php como estaba.', 'optimizador-pro' ) );
		}
		return true;
	}

	/**
	 * Saca un archivo de OPcache.
	 *
	 * @param string $f Archivo.
	 */
	private static function forget_file( $f ) {
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $f, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}

	/**
	 * Constantes que se destrabaron desde acá.
	 *
	 * @return string[]
	 */
	public static function unlocked() {
		$f = self::config_file();
		$c = $f && is_readable( $f ) ? (string) file_get_contents( $f ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return preg_match_all( '/Optimizador Pro lo destrabó: define\(\s*[\'"]([A-Z_]+)[\'"]/', $c, $m ) ? array_values( array_intersect( array_unique( $m[1] ), self::CONSTANTS ) ) : array();
	}

	/**
	 * Todo lo que frena o puede frenar las actualizaciones.
	 *
	 * @return array [ nivel fail|warn|info, título, explicación, constante a destrabar, ¿se arregla con "ignorar bloqueos"? ]
	 */
	public static function problems() {
		global $submenu;
		$out = array();
		$c   = self::config();
		$add = function ( $lv, $t, $d, $const = '', $force = false ) use ( &$out ) {
			$out[] = array( $lv, $t, $d, $const, $force );
		};
		if ( self::constant_on( 'DISALLOW_FILE_MODS' ) ) {
			$w = self::where( 'DISALLOW_FILE_MODS' );
			/* translators: %s: place */
			$add( 'fail', __( 'Las actualizaciones están prohibidas en este sitio', 'optimizador-pro' ), sprintf( __( 'La orden DISALLOW_FILE_MODS esconde los botones de actualizar, instalar y borrar para todos. Está en: %s.', 'optimizador-pro' ), $w[0] ), $w[1] ? 'DISALLOW_FILE_MODS' : '' );
		}
		if ( self::constant_on( 'AUTOMATIC_UPDATER_DISABLED' ) ) {
			$w = self::where( 'AUTOMATIC_UPDATER_DISABLED' );
			/* translators: %s: place */
			$add( 'warn', __( 'Las automáticas de WordPress están apagadas', 'optimizador-pro' ), sprintf( __( 'Por la orden AUTOMATIC_UPDATER_DISABLED, en: %s. Las que elijas acá funcionan igual.', 'optimizador-pro' ), $w[0] ), $w[1] ? 'AUTOMATIC_UPDATER_DISABLED' : '' );
		}
		if ( defined( 'WP_AUTO_UPDATE_CORE' ) && in_array( WP_AUTO_UPDATE_CORE, array( false, 'false', 0 ), true ) && 'wp' === $c['core'] ) {
			$w = self::where( 'WP_AUTO_UPDATE_CORE' );
			/* translators: %s: place */
			$add( 'warn', __( 'WordPress no se actualiza solo', 'optimizador-pro' ), sprintf( __( 'Por la orden WP_AUTO_UPDATE_CORE, en: %s. Si elegís otra cosa en "WordPress", vale lo que elijas.', 'optimizador-pro' ), $w[0] ), $w[1] ? 'WP_AUTO_UPDATE_CORE' : '' );
		}
		if ( self::constant_on( 'WP_HTTP_BLOCK_EXTERNAL' ) && ! ( defined( 'WP_ACCESSIBLE_HOSTS' ) && false !== strpos( (string) WP_ACCESSIBLE_HOSTS, 'wordpress.org' ) ) ) {
			$w = self::where( 'WP_HTTP_BLOCK_EXTERNAL' );
			/* translators: %s: place */
			$add( 'fail', __( 'El sitio no puede salir a internet', 'optimizador-pro' ), sprintf( __( 'La orden WP_HTTP_BLOCK_EXTERNAL le impide preguntar a WordPress.org si hay versiones nuevas. Está en: %s.', 'optimizador-pro' ), $w[0] ), $w[1] ? 'WP_HTTP_BLOCK_EXTERNAL' : '' );
		}
		$who = array();
		foreach ( self::HOOKS as $h ) {
			foreach ( self::foreign( $h ) as $f ) {
				$hard          = 0 === strpos( $h, 'pre_' ) || 'file_mod_allowed' === $h;
				$who[ $f[2] ] = ! empty( $who[ $f[2] ] ) || $hard;
			}
		}
		foreach ( $who as $name => $hard ) {
			if ( $hard ) {
				/* translators: %s: plugin, theme or file */
				$add( 'fail', __( 'Un código esconde las versiones nuevas', 'optimizador-pro' ), sprintf( __( 'Lo hace %s: WordPress muestra "todo al día" aunque no sea cierto.', 'optimizador-pro' ), $name ), '', true );
			} else {
				/* translators: %s: plugin, theme or file */
				$add( 'info', __( 'Otro código decide sobre las automáticas', 'optimizador-pro' ), sprintf( __( 'Lo hace %s. Lo que elijas acá tiene prioridad, salvo que apague todo el sistema.', 'optimizador-pro' ), $name ), '', true );
			}
		}
		$miss = array();
		foreach ( self::CHECKS as $x ) {
			if ( ! $c['force'] && function_exists( $x[1] ) && false === has_action( $x[0], $x[1] ) ) {
				$miss[ $x[1] ] = 1;
			}
		}
		if ( $miss ) {
			$add( 'fail', __( 'WordPress no busca versiones nuevas', 'optimizador-pro' ), __( 'Un plugin o el tema quitó esa búsqueda, así que nunca aparece nada para actualizar.', 'optimizador-pro' ), '', true );
		}
		if ( ! self::constant_on( 'DISALLOW_FILE_MODS' ) && ! current_user_can( 'update_plugins' ) ) {
			$add( 'fail', __( 'Tu usuario no puede actualizar', 'optimizador-pro' ), is_multisite() ? __( 'En una red de sitios, solo el superadministrador actualiza.', 'optimizador-pro' ) : __( 'Un plugin de roles o de "marca blanca" le quitó el permiso a los administradores. Buscalo entre los plugins activos.', 'optimizador-pro' ) );
		}
		if ( ! is_multisite() && is_array( $submenu ) && current_user_can( 'update_core' ) && ! wp_list_filter( isset( $submenu['index.php'] ) ? $submenu['index.php'] : array(), array( 2 => 'update-core.php' ) ) ) {
			$add( 'warn', __( 'La pantalla Actualizaciones está sacada del menú', 'optimizador-pro' ), __( 'La esconde un plugin de "marca blanca" o de limpieza del panel. Desde acá podés actualizar igual.', 'optimizador-pro' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( 'direct' !== get_filesystem_method( array(), WP_PLUGIN_DIR ) ) {
			$add( 'fail', __( 'WordPress no puede escribir en sus carpetas', 'optimizador-pro' ), __( 'Los archivos son de otro usuario del servidor y pide datos de FTP. Pedile al hosting: "que PHP corra con el mismo usuario dueño de los archivos del sitio, o corrijan el dueño de public_html".', 'optimizador-pro' ) );
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			$add( 'fail', __( 'Falta la extensión zip de PHP', 'optimizador-pro' ), __( 'Hace falta para guardar la versión anterior antes de actualizar. Pedile al hosting que la active.', 'optimizador-pro' ) );
		}
		$last = self::last_check();
		if ( ! $miss && ! $who && ( ! $last || time() - $last > 3 * DAY_IN_SECONDS ) ) {
			$add( 'warn', __( 'Hace días que no se buscan versiones nuevas', 'optimizador-pro' ), __( 'Suele ser que las tareas programadas no corren o que el servidor no llega a WordPress.org. Tocá "Buscar versiones nuevas" para probarlo.', 'optimizador-pro' ) );
		}
		$next = wp_next_scheduled( 'opro_daily' );
		if ( $next && time() - $next > DAY_IN_SECONDS ) {
			$add( 'warn', __( 'Las tareas programadas no están corriendo', 'optimizador-pro' ), __( 'Sin ellas no hay actualizaciones automáticas. Si wp-config.php tiene DISABLE_WP_CRON, falta crear en el hosting un cron que abra wp-cron.php cada 15 minutos.', 'optimizador-pro' ) );
		}
		if ( 'wp' !== $c['core'] && 'off' !== $c['core'] && ( is_dir( ABSPATH . '.git' ) || is_dir( ABSPATH . '.svn' ) || is_dir( dirname( ABSPATH ) . '/.git' ) ) ) {
			$add( 'warn', __( 'WordPress no se va a actualizar solo', 'optimizador-pro' ), __( 'El sitio está dentro de un repositorio git o svn, y en ese caso WordPress nunca se actualiza solo. Los plugins y temas sí.', 'optimizador-pro' ) );
		}
		return $out;
	}

	/**
	 * Última vez que se buscaron versiones de plugins.
	 *
	 * @return int
	 */
	public static function last_check() {
		$v = self::raw( 'update_plugins' );
		return is_object( $v ) && isset( $v->last_checked ) ? (int) $v->last_checked : 0;
	}

	/**
	 * Pregunta ahora por versiones nuevas.
	 *
	 * @return true|WP_Error
	 */
	public static function check_now() {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		$r = wp_remote_get( 'https://api.wordpress.org/core/version-check/1.7/', array( 'timeout' => 12 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			/* translators: %s: error */
			return new WP_Error( 'opro_up', sprintf( __( 'El servidor no llega a WordPress.org (%s). Pedile al hosting que permita las conexiones salientes a api.wordpress.org y downloads.wordpress.org.', 'optimizador-pro' ), is_wp_error( $r ) ? $r->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $r ) ) );
		}
		self::refresh_soon();
		wp_version_check( array(), true );
		wp_update_plugins();
		wp_update_themes();
		return true;
	}

	/* =====================================================================
	 * WordPress
	 * ================================================================== */

	/**
	 * Versión nueva de WordPress.
	 *
	 * @return object|null
	 */
	public static function core_offer() {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		foreach ( (array) get_core_updates( array( 'dismissed' => true ) ) as $o ) {
			if ( is_object( $o ) && isset( $o->response ) && 'upgrade' === $o->response ) {
				return $o;
			}
		}
		return null;
	}

	/**
	 * Actualiza WordPress con red: mira el sitio antes y después, y si algo se rompe reinstala la versión anterior oficial.
	 *
	 * @return array|WP_Error [ status, problems, to ]
	 */
	public static function core() {
		$can = OPRO_Safeup::can_run();
		if ( is_wp_error( $can ) ) {
			return $can;
		}
		$o = self::core_offer();
		if ( ! $o ) {
			return new WP_Error( 'opro_up', __( 'WordPress ya está al día.', 'optimizador-pro' ) );
		}
		if ( version_compare( PHP_VERSION, (string) $o->php_version, '<' ) ) {
			/* translators: 1: WordPress version, 2: PHP version */
			return new WP_Error( 'opro_up', sprintf( __( 'WordPress %1$s necesita PHP %2$s o más nuevo: cambialo primero en el hosting.', 'optimizador-pro' ), $o->current, $o->php_version ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 420 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		ignore_user_abort( true );
		foreach ( array( 'file', 'misc', 'class-wp-upgrader', 'update' ) as $f ) {
			require_once ABSPATH . 'wp-admin/includes/' . $f . '.php';
		}
		$room = OPRO_Space::room( 60 );
		if ( is_wp_error( $room ) ) {
			return $room;
		}
		$from   = get_bloginfo( 'version' );
		$before = OPRO_Safeup::photo();
		$up     = new Core_Upgrader( new Automatic_Upgrader_Skin() );
		$r      = $up->upgrade( $o, array( 'attempt_rollback' => true ) );
		if ( is_wp_error( $r ) || ! $r ) {
			/* translators: %s: error */
			$p = array( sprintf( __( 'No se pudo instalar: %s', 'optimizador-pro' ), is_wp_error( $r ) ? $r->get_error_message() : __( 'WordPress no pudo escribir los archivos.', 'optimizador-pro' ) ) );
			OPRO_Safeup::note( 'WordPress', $from, $o->current, 'error', $p );
			return new WP_Error( 'opro_up', $p[0] );
		}
		self::upgrade_db();
		OPRO_Cache::purge_all();
		OPRO_Monitor::note_update();
		$bad = OPRO_Safeup::compare( $before );
		if ( ! $bad ) {
			OPRO_Safeup::note( 'WordPress', $from, $o->current, null === $bad ? 'warn' : 'ok', null === $bad ? array( __( 'El hosting no deja que el sitio se revise a sí mismo: mirá las páginas principales en una ventana de incógnito.', 'optimizador-pro' ) ) : array() );
			return array( 'status' => null === $bad ? 'warn' : 'ok', 'problems' => array(), 'to' => $o->current );
		}
		$loc                = get_locale();
		$back               = json_decode( wp_json_encode( $o ) );
		$back->packages->rollback = 'https://downloads.wordpress.org/release/' . ( 'en_US' !== $loc && ! empty( $o->locale ) && 'en_US' !== $o->locale ? $o->locale . '/' : '' ) . 'wordpress-' . $from . '.zip';
		$back->version      = $from;
		$back->current      = $from;
		$r                  = $up->upgrade( $back, array( 'do_rollback' => true ) );
		OPRO_Cache::purge_all();
		if ( is_wp_error( $r ) || ! $r ) {
			$bad[] = __( 'ATENCIÓN: no se pudo volver a la versión anterior de WordPress. Hay una copia de la base hecha justo antes.', 'optimizador-pro' );
			OPRO_Safeup::note( 'WordPress', $from, $o->current, 'error', $bad );
			return new WP_Error( 'opro_up', implode( ' ', $bad ) );
		}
		OPRO_Safeup::note( 'WordPress', $from, $o->current, 'rolled', $bad );
		return array( 'status' => 'rolled', 'problems' => $bad, 'to' => $from );
	}

	/**
	 * Pone al día las tablas después de una versión nueva.
	 */
	private static function upgrade_db() {
		wp_remote_post( site_url( 'wp-admin/upgrade.php?step=upgrade_db' ), array( 'timeout' => 60, 'sslverify' => false ) );
	}
}
