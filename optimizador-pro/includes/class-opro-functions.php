<?php
/**
 * Snippets PHP de WPCode: detecta los que ya hace Optimizador Pro y pasa el resto a un mini-plugin propio.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Funciones del sitio": un plugin chico, sin panel, con un archivo por snippet.
 */
class OPRO_Functions {

	const DIR     = 'opro-funciones';
	const PENDING = 'opro_fn_pending';

	/**
	 * Archivo principal del mini-plugin (relativo a la carpeta de plugins).
	 *
	 * @return string
	 */
	public static function plugin_file() {
		return self::DIR . '/' . self::DIR . '.php';
	}

	/**
	 * Carpeta absoluta.
	 *
	 * @return string
	 */
	public static function dir() {
		return trailingslashit( WP_PLUGIN_DIR ) . self::DIR . '/';
	}

	/**
	 * Equivalencias: qué hace el PHP y con qué opción de Optimizador Pro se reemplaza.
	 *
	 * @return array [ regex, opción, texto ]
	 */
	public static function rules() {
		return array(
			array( '/robots_txt|robots\.txt/i', 'robots_txt', __( 'robots.txt (SEO y GEO)', 'optimizador-pro' ) ),
			array( '/llms\.txt|llms_txt/i', 'llms_txt', __( 'llms.txt (SEO y GEO)', 'optimizador-pro' ) ),
			array( '/sitemap/i', 'sitemap_hide_users', __( 'sitemap de WordPress + limpieza del sitemap (SEO y GEO)', 'optimizador-pro' ) ),
			array( '/ld\+json/i', 'schema', __( 'schema de empresa (SEO y GEO → Datos de la empresa)', 'optimizador-pro' ) ),
			array( '/og:title|og:description|name=.?description|document_title|pre_get_document_title|wp_title/i', 'seo_meta', __( 'títulos y descripciones (SEO propio)', 'optimizador-pro' ) ),
			array( '/comments_open|edit-comments|comment_status|disable.?comments/i', 'disable_comments', __( 'Desactivar los comentarios', 'optimizador-pro' ) ),
			array( '/print_emoji|emoji/i', 'disable_emojis', __( 'Quitar emojis', 'optimizador-pro' ) ),
			array( '/xmlrpc/i', 'disable_xmlrpc', __( 'Bloquear XML-RPC', 'optimizador-pro' ) ),
			array( '/wp_generator|the_generator/i', 'remove_generator', __( 'Ocultar la versión de WordPress', 'optimizador-pro' ) ),
			array( '/dashicons/i', 'dashicons_frontend', __( 'No cargar Dashicons a visitantes', 'optimizador-pro' ) ),
			array( '/heartbeat/i', 'heartbeat', __( 'Heartbeat', 'optimizador-pro' ) ),
			array( '/wp_revisions_to_keep|WP_POST_REVISIONS/i', 'limit_revisions', __( 'Limitar revisiones', 'optimizador-pro' ) ),
			array( '/oembed|wp-embed|wp_oembed/i', 'disable_embeds', __( 'Desactivar oEmbed', 'optimizador-pro' ) ),
			array( '/author=|author_rewrite|rest_endpoints.*users|\/users/i', 'block_user_enum', __( 'Bloquear la enumeración de usuarios', 'optimizador-pro' ) ),
			array( '/GTM-[A-Z0-9]{4,}|googletagmanager/i', 'gtm', __( 'Google Tag Manager (Optimizaciones) o la pestaña Código', 'optimizador-pro' ) ),
			array( '/G-[A-Z0-9]{6,}|gtag\(/', '', __( 'la pestaña Código (es HTML/JS de seguimiento)', 'optimizador-pro' ) ),
			array( '/DISALLOW_FILE_EDIT/', 'disallow_file_edit', __( 'Desactivar el editor de archivos', 'optimizador-pro' ) ),
			array( '/jpeg_quality|wp_editor_set_quality/i', '', __( 'Calidad de imágenes (Optimizaciones)', 'optimizador-pro' ) ),
			array( '/login_url|wp-login|login_init/i', '', __( 'Protección del ingreso / dirección propia (Seguridad)', 'optimizador-pro' ) ),
		);
	}

	/**
	 * Qué opción de Optimizador Pro ya cubre este PHP.
	 *
	 * @param string $code Código.
	 * @return array|null [ key, label, on ]
	 */
	public static function covered( $code ) {
		$code = (string) $code;
		foreach ( self::rules() as $r ) {
			if ( preg_match( $r[0], $code ) ) {
				return array(
					'key'   => $r[1],
					'label' => $r[2],
					'on'    => $r[1] ? OPRO_Settings::on( $r[1] ) : false,
				);
			}
		}
		return null;
	}

	/**
	 * Cuerpo PHP limpio (sin la etiqueta de apertura ni la de cierre final).
	 *
	 * @param string $code Código.
	 * @return string
	 */
	public static function body( $code ) {
		$code = trim( (string) $code );
		$code = preg_replace( '/^<\?php\b/i', '', $code );
		$code = preg_replace( '/\?>\s*$/', '', $code );
		return trim( (string) $code );
	}

	/**
	 * Verifica la sintaxis sin ejecutar el código.
	 *
	 * @param string $body Cuerpo PHP.
	 * @return true|string Mensaje de error.
	 */
	public static function lint( $body ) {
		if ( ! defined( 'TOKEN_PARSE' ) ) {
			return true;
		}
		try {
			token_get_all( "<?php\n" . $body, TOKEN_PARSE );
		} catch ( \ParseError $e ) {
			/* translators: 1: message, 2: line */
			return sprintf( __( 'Error de sintaxis: %1$s (línea %2$d)', 'optimizador-pro' ), $e->getMessage(), max( 1, $e->getLine() - 1 ) );
		}
		return true;
	}

	/**
	 * Snippets PHP de WPCode con su análisis.
	 *
	 * @return array
	 */
	public static function wpcode_php() {
		$out      = array();
		$existing = self::installed_ids();
		foreach ( OPRO_Snippets::wpcode_list() as $w ) {
			if ( 'php' !== $w['wtype'] && ! ( 'universal' === $w['wtype'] && OPRO_Snippets::has_php( $w['code'] ) ) ) {
				continue;
			}
			$body = self::body( $w['code'] );
			$lint = self::lint( $body );
			$loc  = (string) $w['wloc'];
			$out[] = array(
				'id'        => $w['id'],
				'title'     => $w['title'],
				'active'    => $w['active'],
				'loc'       => $loc,
				'where'     => in_array( $loc, array( 'admin_only' ), true ) ? 'admin' : ( in_array( $loc, array( 'frontend_only', 'frontend_cl' ), true ) ? 'front' : ( in_array( $loc, array( '', 'everywhere' ), true ) ? 'all' : 'other' ) ),
				'covered'   => self::covered( $body ),
				'lint'      => true === $lint ? '' : $lint,
				'installed' => in_array( (int) $w['id'], $existing, true ),
				'body'      => $body,
				'lines'     => substr_count( $body, "\n" ) + 1,
			);
		}
		return $out;
	}

	/**
	 * IDs de WPCode ya pasados al mini-plugin.
	 *
	 * @return int[]
	 */
	public static function installed_ids() {
		$ids = array();
		foreach ( (array) glob( self::dir() . 'snippets/wpcode-*.php' ) as $f ) {
			if ( preg_match( '/wpcode-(\d+)\.php$/', (string) $f, $m ) ) {
				$ids[] = (int) $m[1];
			}
		}
		return $ids;
	}

	/**
	 * Estado del mini-plugin.
	 *
	 * @return array [ exists, active, count ]
	 */
	public static function status() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return array(
			'exists' => file_exists( trailingslashit( WP_PLUGIN_DIR ) . self::plugin_file() ),
			'active' => is_plugin_active( self::plugin_file() ),
			'count'  => count( self::installed_ids() ),
		);
	}

	/**
	 * Contenido del archivo principal.
	 *
	 * @return string
	 */
	private static function main_file() {
		$name = wp_strip_all_tags( get_bloginfo( 'name' ) );
		$name = $name ? $name : __( 'el sitio', 'optimizador-pro' );
		$name = str_replace( array( '*/', "\n", "\r" ), ' ', $name );
		return "<?php\n/**\n * Plugin Name: " . sprintf( /* translators: %s: site */ __( 'Funciones de %s', 'optimizador-pro' ), $name ) . "\n * Description: " . __( 'Código PHP propio del sitio (pasado desde WPCode por Optimizador Pro). Un archivo por función en la carpeta snippets/. Para quitar una, borrá su archivo; para quitar todas, desactivá este plugin.', 'optimizador-pro' ) . "\n * Version: 1.0\n * Requires PHP: 7.0\n */\n\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n\nforeach ( (array) glob( __DIR__ . '/snippets/*.php' ) as \$opro_fn_file ) {\n\trequire_once \$opro_fn_file;\n}\nunset( \$opro_fn_file );\n";
	}

	/**
	 * Archivo de un snippet.
	 *
	 * @param array $s Snippet analizado.
	 * @return string
	 */
	private static function snippet_file( $s ) {
		$title = str_replace( array( '*/', "\n", "\r" ), ' ', $s['title'] );
		$head  = "<?php\n/**\n * " . $title . "\n * " . sprintf( /* translators: 1: id, 2: date */ __( 'WPCode #%1$d · pasado el %2$s', 'optimizador-pro' ), $s['id'], wp_date( 'Y-m-d H:i' ) ) . "\n */\n\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n\n";
		$body  = $s['body'];
		if ( 'admin' === $s['where'] ) {
			return $head . "if ( is_admin() ) :\n\n" . $body . "\n\nendif;\n";
		}
		if ( 'front' === $s['where'] ) {
			return $head . "if ( ! is_admin() ) :\n\n" . $body . "\n\nendif;\n";
		}
		return $head . $body . "\n";
	}

	/**
	 * Crea o actualiza el mini-plugin con los snippets elegidos, lo activa y apaga los originales en WPCode.
	 *
	 * @param int[] $ids IDs de WPCode.
	 * @return array|WP_Error
	 */
	public static function build( $ids ) {
		if ( ! current_user_can( 'activate_plugins' ) || ! current_user_can( 'install_plugins' ) || ! current_user_can( 'unfiltered_html' ) ) {
			return new WP_Error( 'opro_fn', __( 'Hace falta ser administrador (instalar plugins y HTML sin filtrar).', 'optimizador-pro' ) );
		}
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			return new WP_Error( 'opro_fn', __( 'DISALLOW_FILE_MODS está activo en wp-config.php: no se pueden crear plugins.', 'optimizador-pro' ) );
		}
		$ids = array_map( 'intval', (array) $ids );
		$sel = array();
		foreach ( self::wpcode_php() as $s ) {
			if ( in_array( (int) $s['id'], $ids, true ) ) {
				if ( $s['lint'] ) {
					/* translators: 1: title, 2: error */
					return new WP_Error( 'opro_fn', sprintf( __( '"%1$s" tiene un error y no se pasó (el sitio se rompería): %2$s', 'optimizador-pro' ), $s['title'], $s['lint'] ) );
				}
				if ( $s['installed'] ) {
					continue;
				}
				if ( 'other' === $s['where'] ) {
					/* translators: %s: title */
					return new WP_Error( 'opro_fn', sprintf( __( '"%s" se ejecuta en una ubicación especial de WPCode (shortcode o condiciones): pasalo a mano.', 'optimizador-pro' ), $s['title'] ) );
				}
				$sel[] = $s;
			}
		}
		if ( ! $sel ) {
			return new WP_Error( 'opro_fn', __( 'Elegí al menos un snippet.', 'optimizador-pro' ) );
		}
		$dir = self::dir();
		if ( ! wp_mkdir_p( $dir . 'snippets' ) ) {
			return new WP_Error( 'opro_fn', __( 'No se pudo crear la carpeta del plugin (permisos del servidor).', 'optimizador-pro' ) );
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$ok = false !== file_put_contents( $dir . self::DIR . '.php', self::main_file() );
		@file_put_contents( $dir . 'snippets/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		// Se escriben como ".pending": el plugin solo carga *.php, así que el sitio no los ejecuta hasta probarlos.
		$written = array();
		foreach ( $sel as $s ) {
			$f  = $dir . 'snippets/wpcode-' . (int) $s['id'] . '.php.pending';
			$ok = $ok && false !== file_put_contents( $f, self::snippet_file( $s ) );
			$written[] = $f;
		}
		// phpcs:enable
		if ( ! $ok ) {
			foreach ( $written as $f ) {
				@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			return new WP_Error( 'opro_fn', __( 'No se pudieron escribir los archivos (permisos del servidor).', 'optimizador-pro' ) );
		}
		// Apaga los originales en WPCode (si no, una función declarada dos veces daría error).
		$turned_off = array();
		foreach ( $sel as $s ) {
			$p = get_post( $s['id'] );
			if ( $p && 'publish' === $p->post_status ) {
				wp_update_post(
					array(
						'ID'          => $p->ID,
						'post_status' => 'draft',
					)
				);
				$turned_off[] = $p->ID;
			}
		}
		update_option(
			self::PENDING,
			array(
				'written' => $written,
				'off'     => $turned_off,
				'titles'  => wp_list_pluck( $sel, 'title' ),
				'testing' => 0,
				'time'    => time(),
			),
			false
		);
		// La prueba va en un segundo pedido: en este, WPCode ya ejecutó esos snippets y cargarlos de nuevo duplicaría funciones.
		return array(
			'next'    => 'activate',
			'changed' => wp_list_pluck( $sel, 'title' ),
		);
	}

	/**
	 * Vuelve atrás un paso pendiente (borra los archivos sin probar y reactiva los originales en WPCode).
	 *
	 * @return bool Si había algo para deshacer.
	 */
	public static function rollback() {
		$pending = get_option( self::PENDING, null );
		if ( ! is_array( $pending ) ) {
			return false;
		}
		foreach ( (array) $pending['written'] as $f ) {
			if ( 0 === strpos( wp_normalize_path( $f ), wp_normalize_path( self::dir() ) ) && '.pending' === substr( $f, -8 ) ) {
				@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		foreach ( (array) $pending['off'] as $pid ) {
			wp_update_post(
				array(
					'ID'          => (int) $pid,
					'post_status' => 'publish',
				)
			);
		}
		delete_option( self::PENDING );
		return true;
	}

	/**
	 * Si una prueba quedó cortada (error fatal), la deshace. Se llama al cargar el panel.
	 */
	public static function recover() {
		$pending = get_option( self::PENDING, null );
		if ( is_array( $pending ) && ( ! empty( $pending['testing'] ) || time() - (int) $pending['time'] > 15 * MINUTE_IN_SECONDS ) ) {
			self::rollback();
			if ( ! empty( $pending['testing'] ) ) {
				set_transient( 'opro_notice_' . get_current_user_id(), __( 'Un snippet PHP dio error al probarlo, así que no se pasó a "Funciones del sitio" y quedó como estaba en WPCode. El sitio no se vio afectado.', 'optimizador-pro' ), 300 );
			}
		}
	}

	/**
	 * Segundo paso: prueba los archivos nuevos, los habilita y activa el mini-plugin.
	 *
	 * @return array|WP_Error
	 */
	public static function activate() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return new WP_Error( 'opro_fn', __( 'Sin permisos.', 'optimizador-pro' ) );
		}
		$pending = get_option( self::PENDING, null );
		if ( ! is_array( $pending ) ) {
			return new WP_Error( 'opro_fn', __( 'No hay nada pendiente: volvé a empezar.', 'optimizador-pro' ) );
		}
		if ( ! function_exists( 'activate_plugin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active( self::plugin_file() ) ) {
			// El archivo principal todavía no carga nada pendiente: activarlo es seguro.
			$r = activate_plugin( self::plugin_file(), '', false, true );
			if ( is_wp_error( $r ) ) {
				self::rollback();
				/* translators: %s: error */
				return new WP_Error( 'opro_fn', sprintf( __( 'WordPress no pudo activar el plugin: %s. No se cambió nada.', 'optimizador-pro' ), $r->get_error_message() ) );
			}
		}
		// Marca de prueba: si el pedido se corta por un error fatal, el próximo pedido del panel lo deshace.
		$pending['testing'] = time();
		update_option( self::PENDING, $pending, false );
		ob_start();
		foreach ( (array) $pending['written'] as $f ) {
			include_once $f;
		}
		ob_end_clean();
		// Pasó la prueba: se habilitan.
		foreach ( (array) $pending['written'] as $f ) {
			if ( '.pending' === substr( $f, -8 ) ) {
				@rename( $f, substr( $f, 0, -8 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			}
		}
		delete_option( self::PENDING );
		$titles = (array) $pending['titles'];
		if ( class_exists( 'OPRO_Activity' ) ) {
			/* translators: %s: list */
			OPRO_Activity::log( 'plugin', sprintf( __( 'Funciones del sitio: %s', 'optimizador-pro' ), implode( ', ', $titles ) ) );
		}
		return array(
			'changed' => $titles,
			'off'     => count( (array) $pending['off'] ),
		);
	}
}
