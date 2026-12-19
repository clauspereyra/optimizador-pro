<?php
/**
 * Arreglos automáticos: configuración recomendada de LiteSpeed Cache, Elementor y Astra,
 * aplicación de titles/meta descriptions en el plugin de SEO y gestión de snippets duplicados.
 * Todo cambio queda registrado en OPRO_Changes y se puede deshacer.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Autofix {

	/**
	 * Después de un cambio: limpiar cachés de Elementor y purgar la caché de página.
	 */
	public static function after_change() {
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) && is_object( \Elementor\Plugin::$instance->files_manager ) && method_exists( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ) {
			try {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Sin efecto si Elementor no puede limpiar su caché.
			}
		}
		OPRO_Cache::purge_all();
	}

	/* ---------------------------------------------------------------------
	 * LiteSpeed Cache
	 * ------------------------------------------------------------------ */

	/**
	 * Configuración recomendada (segura con Elementor; no requiere QUIC.cloud).
	 *
	 * @return array clave => [ valor, etiqueta ].
	 */
	public static function lscache_preset() {
		return array(
			'cache'                   => array( true, __( 'Activar caché', 'optimizador-pro' ) ),
			'optm-css_min'            => array( true, __( 'Minificar CSS', 'optimizador-pro' ) ),
			'optm-js_min'             => array( true, __( 'Minificar JS', 'optimizador-pro' ) ),
			'optm-css_comb'           => array( false, __( 'Combinar CSS (apagado: rompe estilos con Elementor)', 'optimizador-pro' ) ),
			'optm-js_comb'            => array( false, __( 'Combinar JS (apagado)', 'optimizador-pro' ) ),
			'optm-js_defer'           => array( 1, __( 'Cargar JS diferido: "Diferido" (jQuery excluido)', 'optimizador-pro' ) ),
			'optm-emoji_rm'           => array( true, __( 'Eliminar WP Emoji', 'optimizador-pro' ) ),
			'media-lazy'              => array( true, __( 'Lazy load de imágenes', 'optimizador-pro' ) ),
			'media-add_missing_sizes' => array( true, __( 'Agregar tamaños faltantes a las imágenes', 'optimizador-pro' ) ),
			'crawler'                 => array( false, __( 'Crawler (apagado en hosting compartido)', 'optimizador-pro' ) ),
		);
	}

	/**
	 * ¿Está disponible la API de configuración de LiteSpeed Cache?
	 *
	 * @return bool
	 */
	public static function lscache_available() {
		return defined( 'LSCWP_V' ) && class_exists( '\LiteSpeed\Conf' ) && method_exists( '\LiteSpeed\Conf', 'cls' ) && method_exists( '\LiteSpeed\Conf', 'update_confs' );
	}

	/**
	 * Estado actual vs recomendado.
	 *
	 * @return array clave => [ actual, recomendado, etiqueta, ok ].
	 */
	public static function lscache_status() {
		$out = array();
		foreach ( self::lscache_preset() as $key => $def ) {
			$cur         = get_option( 'litespeed.conf.' . $key, null );
			if ( 'optm-js_defer' === $key ) {
				$ok = null !== $cur && (int) $cur >= 1; // "Retrasado" (2) también vale: no se baja.
			} else {
				$ok = null !== $cur && ( is_bool( $def[0] ) ? (bool) $cur === $def[0] : (int) $cur === (int) $def[0] );
			}
			if ( 'cache' === $key && self::other_page_cache() ) {
				$ok = true; // Hay otro plugin de caché de página: no se activa la de LiteSpeed para no duplicar.
			}
			$out[ $key ] = array(
				'current' => $cur,
				'target'  => $def[0],
				'label'   => $def[1],
				'ok'      => $ok,
				'exists'  => null !== $cur,
			);
		}
		return $out;
	}

	/**
	 * ¿Hay otro plugin de caché de página activo?
	 *
	 * @return bool
	 */
	public static function other_page_cache() {
		return OPRO_Cache::other_than_litespeed();
	}

	/**
	 * Actualiza opciones de LiteSpeed Cache usando su propia API (así regenera .htaccess).
	 *
	 * @param array $values clave => valor.
	 * @return true|WP_Error
	 */
	public static function lscache_update( $values ) {
		if ( ! self::lscache_available() ) {
			return new WP_Error( 'opro_ls', __( 'LiteSpeed Cache no está activo o su versión no permite cambios automáticos. Configuralo a mano desde su panel.', 'optimizador-pro' ) );
		}
		try {
			\LiteSpeed\Conf::cls()->update_confs( $values );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'opro_ls', __( 'LiteSpeed Cache rechazó el cambio: ', 'optimizador-pro' ) . $e->getMessage() );
		}
		return true;
	}

	/**
	 * Aplica la configuración recomendada de LiteSpeed Cache.
	 *
	 * @return array|WP_Error Resumen.
	 */
	public static function apply_lscache() {
		$status = self::lscache_status();
		$new    = array();
		$old    = array();
		$labels = array();
		foreach ( $status as $key => $s ) {
			if ( ! $s['exists'] || $s['ok'] ) {
				continue;
			}
			$new[ $key ] = $s['target'];
			$old[ $key ] = $s['current'];
			$labels[]    = $s['label'];
		}
		if ( ! $new ) {
			return new WP_Error( 'opro_ls', __( 'LiteSpeed Cache ya tiene la configuración recomendada.', 'optimizador-pro' ) );
		}
		// Exclusiones de seguridad: jQuery fuera del diferido y la imagen principal fuera del lazy load.
		if ( isset( $new['optm-js_defer'] ) ) {
			$exc = get_option( 'litespeed.conf.optm-js_defer_exc', array() );
			$exc = is_array( $exc ) ? $exc : array_filter( array_map( 'trim', explode( "\n", (string) $exc ) ) );
			if ( ! in_array( 'jquery.min.js', $exc, true ) ) {
				$old['optm-js_defer_exc'] = get_option( 'litespeed.conf.optm-js_defer_exc', array() );
				$exc[]                    = 'jquery.min.js';
				$new['optm-js_defer_exc'] = array_values( $exc );
			}
		}
		$lcp = (string) OPRO_Settings::get( 'lcp_home_url' );
		if ( isset( $new['media-lazy'] ) && $lcp ) {
			$file = wp_basename( (string) wp_parse_url( $lcp, PHP_URL_PATH ) );
			$exc  = get_option( 'litespeed.conf.media-lazy_exc', array() );
			$exc  = is_array( $exc ) ? $exc : array_filter( array_map( 'trim', explode( "\n", (string) $exc ) ) );
			if ( $file && ! in_array( $file, $exc, true ) ) {
				$old['media-lazy_exc'] = get_option( 'litespeed.conf.media-lazy_exc', array() );
				$exc[]                 = $file;
				$new['media-lazy_exc'] = array_values( $exc );
				/* translators: %s: file name */
				$labels[] = sprintf( __( 'Imagen principal excluida del lazy load (%s)', 'optimizador-pro' ), $file );
			}
		}
		$r = self::lscache_update( $new );
		if ( is_wp_error( $r ) ) {
			// Si falló a mitad de camino, devolver las opciones a como estaban.
			foreach ( $old as $k => $v ) {
				update_option( 'litespeed.conf.' . $k, $v );
			}
			return $r;
		}
		$id = OPRO_Changes::record(
			__( 'LiteSpeed Cache: configuración recomendada', 'optimizador-pro' ),
			'lscache',
			array(
				'old' => $old,
				'new' => $new,
			),
			$labels
		);
		self::after_change();
		return array(
			'change'  => $id,
			'changed' => $labels,
		);
	}

	/* ---------------------------------------------------------------------
	 * Elementor
	 * ------------------------------------------------------------------ */

	/**
	 * Cambios pendientes en Elementor.
	 *
	 * @return array opción => [ valor nuevo, etiqueta ].
	 */
	public static function elementor_pending() {
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			return array();
		}
		$out = array();
		if ( 'external' !== get_option( 'elementor_css_print_method', 'external' ) ) {
			$out['elementor_css_print_method'] = array( 'external', __( 'Método de impresión CSS: archivo externo', 'optimizador-pro' ) );
		}
		if ( 'swap' !== get_option( 'elementor_font_display', 'auto' ) ) {
			$out['elementor_font_display'] = array( 'swap', __( 'Font-display: swap', 'optimizador-pro' ) );
		}
		if ( version_compare( ELEMENTOR_VERSION, '3.17', '>=' ) && '0' !== (string) get_option( 'elementor_google_font', '1' ) && '1' !== (string) get_option( 'elementor_local_google_fonts', '' ) ) {
			$out['elementor_local_google_fonts'] = array( '1', __( 'Cargar Google Fonts localmente', 'optimizador-pro' ) );
		}
		foreach ( array(
			'elementor_optimized_image_loading'     => __( 'Carga de imágenes optimizada', 'optimizador-pro' ),
			'elementor_lazy_load_background_images' => __( 'Lazy load de imágenes de fondo', 'optimizador-pro' ),
		) as $opt => $label ) {
			$v = get_option( $opt, null );
			if ( null !== $v && '0' === (string) $v ) {
				$out[ $opt ] = array( '1', $label );
			}
		}
		return $out;
	}

	/**
	 * Aplica la configuración recomendada de Elementor.
	 *
	 * @return array|WP_Error
	 */
	public static function apply_elementor() {
		$pending = self::elementor_pending();
		if ( ! $pending ) {
			return new WP_Error( 'opro_el', __( 'Elementor ya tiene la configuración recomendada (o no está activo).', 'optimizador-pro' ) );
		}
		$old    = array();
		$labels = array();
		foreach ( $pending as $opt => $def ) {
			$old[] = array(
				'option' => $opt,
				'old'    => OPRO_Changes::snapshot_option( $opt ),
				'new'    => $def[0],
			);
			update_option( $opt, $def[0] );
			$labels[] = $def[1];
		}
		$id = OPRO_Changes::record( __( 'Elementor: ajustes de rendimiento', 'optimizador-pro' ), 'options', $old, $labels );
		self::after_change();
		return array(
			'change'  => $id,
			'changed' => $labels,
		);
	}

	/* ---------------------------------------------------------------------
	 * Astra
	 * ------------------------------------------------------------------ */

	/**
	 * Cambios pendientes en Astra.
	 *
	 * @return array clave => etiqueta.
	 */
	public static function astra_pending() {
		if ( 'astra' !== get_template() ) {
			return array();
		}
		$s   = get_option( 'astra-settings', array() );
		$s   = is_array( $s ) ? $s : array();
		$out = array();
		if ( empty( $s['load-google-fonts-locally'] ) ) {
			$out['load-google-fonts-locally'] = __( 'Cargar Google Fonts localmente', 'optimizador-pro' );
		}
		if ( empty( $s['preload-local-fonts'] ) ) {
			$out['preload-local-fonts'] = __( 'Precargar fuentes locales', 'optimizador-pro' );
		}
		return $out;
	}

	/**
	 * Aplica fuentes locales en Astra.
	 *
	 * @return array|WP_Error
	 */
	public static function apply_astra() {
		$pending = self::astra_pending();
		if ( ! $pending ) {
			return new WP_Error( 'opro_astra', __( 'Astra ya tiene las fuentes optimizadas (o el tema no es Astra).', 'optimizador-pro' ) );
		}
		$s   = get_option( 'astra-settings', array() );
		$s   = is_array( $s ) ? $s : array();
		$old = array();
		foreach ( array_keys( $pending ) as $k ) {
			$old[]   = array(
				'option' => 'astra-settings',
				'key'    => $k,
				'old'    => array_key_exists( $k, $s ) ? $s[ $k ] : OPRO_Changes::MISSING,
				'new'    => true,
			);
			$s[ $k ] = true;
		}
		update_option( 'astra-settings', $s );
		$id = OPRO_Changes::record( __( 'Astra: fuentes locales', 'optimizador-pro' ), 'optkeys', $old, array_values( $pending ) );
		self::after_change();
		return array(
			'change'  => $id,
			'changed' => array_values( $pending ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Title y meta description en el plugin de SEO
	 * ------------------------------------------------------------------ */

	/**
	 * Plugin de SEO compatible para escribir metas.
	 *
	 * @return string rankmath|yoast|seopress|''.
	 */
	public static function seo_writer() {
		if ( class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}
		if ( class_exists( 'OPRO_SEO_Meta' ) && OPRO_SEO_Meta::active() ) {
			return 'opro';
		}
		return '';
	}

	/**
	 * Nombre legible del plugin de SEO compatible.
	 *
	 * @return string
	 */
	public static function seo_writer_name() {
		$names = array(
			'rankmath' => 'Rank Math',
			'yoast'    => 'Yoast SEO',
			'seopress' => 'SEOPress',
			'opro'     => __( 'el SEO propio de Optimizador Pro', 'optimizador-pro' ),
		);
		$w     = self::seo_writer();
		return isset( $names[ $w ] ) ? $names[ $w ] : '';
	}

	/**
	 * Dónde se guarda cada campo.
	 *
	 * @param string $writer Plugin.
	 * @param string $field  title|desc.
	 * @param int    $post_id ID (0 = página de inicio de entradas).
	 * @return array [ 'type' => meta|option, 'key' => ..., 'option' => ... ]
	 */
	private static function meta_target( $writer, $field, $post_id ) {
		$meta = array(
			'rankmath' => array(
				'title' => 'rank_math_title',
				'desc'  => 'rank_math_description',
			),
			'yoast'    => array(
				'title' => '_yoast_wpseo_title',
				'desc'  => '_yoast_wpseo_metadesc',
			),
			'seopress' => array(
				'title' => '_seopress_titles_title',
				'desc'  => '_seopress_titles_desc',
			),
			'opro'     => array(
				'title' => '_opro_title',
				'desc'  => '_opro_desc',
			),
		);
		if ( $post_id ) {
			return array(
				'type' => 'meta',
				'key'  => $meta[ $writer ][ $field ],
			);
		}
		$home = array(
			'rankmath' => array(
				'option' => 'rank-math-options-titles',
				'title'  => 'homepage_title',
				'desc'   => 'homepage_description',
			),
			'yoast'    => array(
				'option' => 'wpseo_titles',
				'title'  => 'title-home-wpseo',
				'desc'   => 'metadesc-home-wpseo',
			),
			'seopress' => array(
				'option' => 'seopress_titles_option_name',
				'title'  => 'seopress_titles_home_site_title',
				'desc'   => 'seopress_titles_home_site_desc',
			),
			'opro'     => array(
				'option' => 'opro_seo_home',
				'title'  => 'title',
				'desc'   => 'desc',
			),
		);
		return array(
			'type'   => 'option',
			'option' => $home[ $writer ]['option'],
			'key'    => $home[ $writer ][ $field ],
		);
	}

	/**
	 * Escribe varios titles/descriptions y los registra como un solo cambio.
	 *
	 * @param array  $items Lista de [ post_id, field, value ].
	 * @param string $label Descripción del cambio.
	 * @return array|WP_Error
	 */
	public static function apply_meta( $items, $label, $only_empty = false ) {
		$writer = self::seo_writer();
		if ( '' === $writer ) {
			return new WP_Error( 'opro_meta', __( 'Para aplicar titles y descriptions activá el SEO propio (Optimizaciones → SEO) o usá Rank Math, Yoast SEO o SEOPress.', 'optimizador-pro' ) );
		}
		$old     = array();
		$applied = array();
		foreach ( $items as $it ) {
			$post_id = (int) $it['post_id'];
			$field   = ( 'desc' === $it['field'] ) ? 'desc' : 'title';
			$value   = trim( sanitize_text_field( (string) $it['value'] ) );
			$value   = mb_substr( $value, 0, 'title' === $field ? 120 : 320 );
			if ( '' === $value ) {
				continue;
			}
			if ( ! $post_id && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) ) {
				$post_id = (int) get_option( 'page_on_front' ); // Con portada estática, el plugin de SEO lee la meta de esa página.
			}
			if ( $post_id && ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) ) {
				continue;
			}
			$t = self::meta_target( $writer, $field, $post_id );
			if ( $only_empty ) {
				if ( 'meta' === $t['type'] ) {
					$cur = get_post_meta( $post_id, $t['key'], true );
				} else {
					$o   = get_option( $t['option'], array() );
					$cur = ( is_array( $o ) && isset( $o[ $t['key'] ] ) ) ? $o[ $t['key'] ] : '';
				}
				if ( '' !== trim( (string) $cur ) ) {
					continue; // Alguien la cargó a mano después del análisis: no se pisa.
				}
			}
			if ( 'meta' === $t['type'] ) {
				$exists = metadata_exists( 'post', $post_id, $t['key'] );
				$old[]  = array(
					'post_id' => $post_id,
					'key'     => $t['key'],
					'old'     => $exists ? get_post_meta( $post_id, $t['key'], true ) : OPRO_Changes::MISSING,
					'new'     => $value,
					'field'   => $field,
				);
				update_post_meta( $post_id, $t['key'], $value );
				clean_post_cache( $post_id );
				if ( 'yoast' === $writer ) {
					self::yoast_rebuild( $post_id );
				}
			} else {
				$opt   = get_option( $t['option'], array() );
				$opt   = is_array( $opt ) ? $opt : array();
				$old[] = array(
					'post_id' => 0,
					'option'  => $t['option'],
					'key'     => $t['key'],
					'old'     => array_key_exists( $t['key'], $opt ) ? $opt[ $t['key'] ] : OPRO_Changes::MISSING,
					'new'     => $value,
					'field'   => $field,
				);
				$opt[ $t['key'] ] = $value;
				update_option( $t['option'], $opt );
			}
			$applied[] = ( $post_id ? self::plain_title( $post_id ) : __( 'Inicio', 'optimizador-pro' ) ) . ' — ' . ( 'title' === $field ? 'title' : 'meta description' );
			OPRO_Pages::mark_applied( $post_id, $field, $value );
		}
		if ( ! $applied ) {
			return new WP_Error( 'opro_meta', __( 'No había nada para aplicar.', 'optimizador-pro' ) );
		}
		$id = OPRO_Changes::record( $label, 'postmeta', $old, $applied );
		self::after_change();
		return array(
			'change'  => $id,
			'changed' => $applied,
		);
	}

	/**
	 * Título en texto plano.
	 *
	 * @param int $post_id ID.
	 * @return string
	 */
	public static function plain_title( $post_id ) {
		return trim( wp_strip_all_tags( html_entity_decode( (string) get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * Pide a Yoast que reconstruya su índice para una entrada (si la API existe).
	 *
	 * @param int $post_id ID.
	 */
	private static function yoast_rebuild( $post_id ) {
		if ( ! function_exists( 'YoastSEO' ) || ! class_exists( '\Yoast\WP\SEO\Builders\Indexable_Builder' ) ) {
			return;
		}
		try {
			$builder = YoastSEO()->classes->get( \Yoast\WP\SEO\Builders\Indexable_Builder::class );
			if ( is_object( $builder ) && method_exists( $builder, 'build_for_id_and_type' ) ) {
				$builder->build_for_id_and_type( $post_id, 'post' );
			}
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Yoast lo reconstruye solo al guardar la página.
		}
	}

	/* ---------------------------------------------------------------------
	 * Snippets de seguimiento y schema (WPCode y Código personalizado de Elementor)
	 * ------------------------------------------------------------------ */

	/**
	 * Snippets que insertan seguimiento o schema.
	 *
	 * @return array
	 */
	public static function tracking_snippets() {
		$types = array();
		if ( post_type_exists( 'wpcode' ) ) {
			$types['wpcode'] = 'WPCode';
		}
		if ( post_type_exists( 'elementor_snippet' ) ) {
			$types['elementor_snippet'] = __( 'Elementor (código personalizado)', 'optimizador-pro' );
		}
		if ( ! $types ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'        => array_keys( $types ),
				'post_status'      => array( 'publish', 'draft', 'private' ),
				'numberposts'      => 200,
				'suppress_filters' => true,
			)
		);
		$patterns = array(
			'GA4 (gtag)'          => '/googletagmanager\.com\/gtag\/js|gtag\(\s*[\'"]config[\'"]/i',
			'Google Tag Manager'  => '/googletagmanager\.com\/gtm\.js|GTM-[A-Z0-9]{4,}/',
			'Schema JSON-LD'      => '/application\/ld\+json/i',
			'Meta Pixel'          => '/fbevents\.js|fbq\(/',
			'Microsoft Clarity'   => '/clarity\.ms/',
			'Hotjar'              => '/hotjar/i',
		);
		$out = array();
		foreach ( $posts as $p ) {
			$code  = (string) $p->post_content;
			$found = array();
			foreach ( $patterns as $label => $re ) {
				if ( preg_match( $re, $code ) ) {
					$found[] = $label;
				}
			}
			if ( ! $found ) {
				continue;
			}
			$ids = array();
			if ( preg_match_all( '/\b(?:G|GTM|AW)-[A-Z0-9]{4,12}\b/', $code, $m ) ) {
				$ids = array_values( array_unique( $m[0] ) );
			}
			$out[] = array(
				'id'     => (int) $p->ID,
				'php'    => 'wpcode' === $p->post_type && function_exists( 'has_term' ) && has_term( 'php', 'wpcode_type', $p ),
				'title'  => $p->post_title ? $p->post_title : __( '(sin título)', 'optimizador-pro' ),
				'source' => $types[ $p->post_type ],
				'active' => 'publish' === $p->post_status,
				'found'  => $found,
				'ids'    => $ids,
				'edit'   => get_edit_post_link( $p->ID, 'raw' ),
			);
		}
		return $out;
	}

	/**
	 * Activa o desactiva un snippet.
	 *
	 * @param int  $post_id ID.
	 * @param bool $active  Activo.
	 * @return array|WP_Error
	 */
	public static function set_snippet( $post_id, $active ) {
		$p = get_post( (int) $post_id );
		if ( ! $p || ! in_array( $p->post_type, array( 'wpcode', 'elementor_snippet' ), true ) ) {
			return new WP_Error( 'opro_snip', __( 'Snippet no encontrado.', 'optimizador-pro' ) );
		}
		if ( 'wpcode' === $p->post_type && function_exists( 'has_term' ) && has_term( 'php', 'wpcode_type', $p ) ) {
			return new WP_Error( 'opro_snip', __( 'Los snippets PHP se gestionan desde WPCode (puede haber funciones que el sitio necesita).', 'optimizador-pro' ) );
		}
		$new = $active ? 'publish' : 'draft';
		if ( $p->post_status === $new ) {
			return new WP_Error( 'opro_snip', __( 'El snippet ya estaba en ese estado.', 'optimizador-pro' ) );
		}
		$old = array(
			array(
				'post_id' => (int) $p->ID,
				'old'     => $p->post_status,
				'new'     => $new,
			),
		);
		$r   = wp_update_post(
			array(
				'ID'          => (int) $p->ID,
				'post_status' => $new,
			),
			true
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		self::refresh_snippet_caches();
		/* translators: %s: snippet title */
		$label = sprintf( $active ? __( 'Snippet activado: %s', 'optimizador-pro' ) : __( 'Snippet desactivado: %s', 'optimizador-pro' ), $p->post_title );
		$id    = OPRO_Changes::record( $label, 'poststatus', $old, array( $p->post_title ) );
		self::after_change();
		return array(
			'change'  => $id,
			'changed' => array( $p->post_title ),
		);
	}

	/**
	 * Regenera las cachés internas de WPCode y Elementor Custom Code.
	 */
	public static function refresh_snippet_caches() {
		if ( function_exists( 'wpcode' ) ) {
			try {
				$w = wpcode();
				if ( is_object( $w ) && isset( $w->cache ) && is_object( $w->cache ) && method_exists( $w->cache, 'cache_all_loaded_snippets' ) ) {
					$w->cache->cache_all_loaded_snippets();
				}
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// WPCode regenera su caché en el próximo guardado.
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Sitios migrados: fuentes de Elementor y URLs viejas
	 * ------------------------------------------------------------------ */

	/**
	 * Hojas de fuentes locales de Elementor que apuntan a una ruta distinta de la carpeta actual de uploads.
	 *
	 * @param string $html HTML de la página.
	 * @return array URLs rotas.
	 */
	public static function elementor_fonts_broken( $html ) {
		if ( ! preg_match_all( '#(https?:)?//[^"\'\s>]+/elementor/google-fonts/css/[^"\'\s>]+#i', (string) $html, $m ) ) {
			return array();
		}
		$up    = wp_upload_dir( null, false );
		$want  = preg_replace( '#^https?:#', '', trailingslashit( $up['baseurl'] ) . 'elementor/google-fonts/' );
		$out   = array();
		foreach ( array_unique( $m[0] ) as $u ) {
			$u = html_entity_decode( $u, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 );
			if ( 0 !== strpos( preg_replace( '#^https?:#', '', $u ), $want ) ) {
				$out[] = $u;
			}
		}
		return $out;
	}

	/**
	 * Hace que Elementor vuelva a generar sus fuentes locales con la dirección actual.
	 *
	 * @return array|WP_Error
	 */
	public static function fix_elementor_fonts() {
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			return new WP_Error( 'opro', __( 'Elementor no está activo.', 'optimizador-pro' ) );
		}
		$old = get_option( '_elementor_local_google_fonts', null );
		delete_option( '_elementor_local_google_fonts' );
		if ( class_exists( '\Elementor\Core\Files\Fonts\Google_Font' ) && method_exists( '\Elementor\Core\Files\Fonts\Google_Font', 'clear_cache' ) ) {
			try {
				\Elementor\Core\Files\Fonts\Google_Font::clear_cache();
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Se regenera igual al borrar la opción.
			}
		}
		if ( null !== $old ) {
			OPRO_Changes::record(
				__( 'Fuentes locales de Elementor regeneradas con la dirección actual', 'optimizador-pro' ),
				'options',
				array(
					array(
						'option' => '_elementor_local_google_fonts',
						'old'    => $old,
						'new'    => OPRO_Changes::MISSING,
					),
				),
				array( __( 'Fuentes de Elementor', 'optimizador-pro' ) )
			);
		}
		self::after_change();
		return array( 'changed' => array( __( 'Elementor vuelve a descargar las fuentes en la próxima visita', 'optimizador-pro' ) ) );
	}

	/**
	 * Direcciones viejas del sitio desde las que se cargan archivos de uploads.
	 *
	 * @param string $html HTML.
	 * @return array Lista de [ prefix, count, local ] (local = los archivos existen en este sitio).
	 */
	public static function old_url_prefixes( $html ) {
		$html    = str_replace( '\\/', '/', html_entity_decode( (string) $html, ENT_QUOTES, 'UTF-8' ) );
		$current = preg_replace( '#^https?:#', '', untrailingslashit( content_url() ) );
		if ( ! preg_match_all( '#(https?:)?//([a-z0-9.-]+(?::\d+)?(?:/[^\s"\'()<>]*?)?)/wp-content/uploads/([^\s"\'()<>?]+)#i', $html, $m, PREG_SET_ORDER ) ) {
			return array();
		}
		$up  = wp_upload_dir( null, false );
		$out = array();
		foreach ( $m as $row ) {
			$base = '//' . $row[2];
			if ( $base . '/wp-content' === $current ) {
				continue;
			}
			// Solo si la "base vieja" contiene el mismo host o es una instalación WordPress conocida por su ruta (evita CDNs de otros sitios).
			$key = $base;
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array(
					'prefix' => ( $row[1] ? $row[1] : 'https:' ) . $base,
					'count'  => 0,
					'local'  => 0,
				);
			}
			$out[ $key ]['count']++;
			if ( file_exists( trailingslashit( $up['basedir'] ) . rawurldecode( $row[3] ) ) ) {
				$out[ $key ]['local']++;
			}
		}
		// Se reportan solo las direcciones cuyos archivos existen acá (seguro que son del propio sitio).
		return array_values(
			array_filter(
				$out,
				function ( $o ) {
					return $o['local'] > 0;
				}
			)
		);
	}

	/**
	 * Reemplaza las direcciones viejas por la actual en los diseños de Elementor (herramienta oficial de Elementor).
	 *
	 * @return array|WP_Error
	 */
	public static function replace_old_urls() {
		if ( ! defined( 'ELEMENTOR_VERSION' ) || ! class_exists( '\Elementor\Utils' ) || ! method_exists( '\Elementor\Utils', 'replace_urls' ) ) {
			return new WP_Error( 'opro', __( 'Hace falta Elementor para reemplazar las direcciones automáticamente. Usá un plugin como Better Search Replace.', 'optimizador-pro' ) );
		}
		$report = OPRO_Audit::last_report();
		$html   = '';
		$res    = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'   => 15,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
		if ( ! is_wp_error( $res ) ) {
			$html = (string) wp_remote_retrieve_body( $res );
		}
		$old = self::old_url_prefixes( $html );
		if ( ! $old ) {
			return new WP_Error( 'opro', __( 'No se encontraron direcciones viejas con archivos en este sitio.', 'optimizador-pro' ) );
		}
		$to   = untrailingslashit( preg_replace( '#/wp-content$#', '', untrailingslashit( content_url() ) ) ) . '/';
		$done = array();
		foreach ( $old as $o ) {
			$base = preg_replace( '#^https?:#', '', $o['prefix'] );
			foreach ( array( 'https:', 'http:' ) as $scheme ) {
				$from = $scheme . $base . '/';
				if ( untrailingslashit( $from ) === untrailingslashit( $to ) ) {
					continue;
				}
				try {
					\Elementor\Utils::replace_urls( $from, $to );
					$done[] = $from . ' → ' . $to;
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					// Elementor avisa si no había nada para reemplazar: se sigue con la próxima.
				}
			}
		}
		unset( $report );
		self::after_change();
		if ( ! $done ) {
			return new WP_Error( 'opro', __( 'Elementor no encontró esas direcciones en los diseños (pueden estar en el contenido clásico o en el tema). Usá Better Search Replace.', 'optimizador-pro' ) );
		}
		return array( 'changed' => $done );
	}

	/**
	 * Arreglo automático disponible para un hallazgo de la auditoría.
	 *
	 * @param string $check_id Id del hallazgo.
	 * @return string lscache|elementor|astra|snippets|''.
	 */
	public static function preset_for( $check_id ) {
		$map = array(
			'ls_cache_off'       => 'lscache',
			'ls_optm'            => 'lscache',
			'ls_combine'         => 'lscache',
			'ls_crawler'         => 'lscache',
			'wpfc_settings'      => 'wpfc',
			'lcp_wrong'          => 'lcp',
			'el_fonts_broken'    => 'elfonts',
			'old_urls'           => 'oldurls',
			'elementor_settings' => 'elementor',
			'astra_fonts'        => 'astra',
			'ga_dupe'            => 'snippets',
			'gtm_dupe'           => 'snippets',
			'schema_dupe'        => 'snippets',
			'schema_org_dupe'    => 'snippets',
			'meta_dupe'          => 'snippets',
			'title_repeat'       => 'pages',
			'pixels'             => 'snippets',
			'meta_desc'          => 'pages',
			'sec_scan'           => 'security',
			'sec_integrity'      => 'security',
			'sec_monitor'        => 'security',
			'sec_harden'         => 'security',
			'title'              => 'pages',
		);
		if ( ! isset( $map[ $check_id ] ) ) {
			return '';
		}
		$p = $map[ $check_id ];
		if ( 'lscache' === $p && ! self::lscache_available() ) {
			return '';
		}
		return $p;
	}
}
