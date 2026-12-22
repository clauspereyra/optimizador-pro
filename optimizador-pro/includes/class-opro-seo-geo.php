<?php
/**
 * SEO y GEO: robots.txt, llms.txt, schema de empresa y limpieza del sitemap nativo.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_SEO_GEO {

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( OPRO_Settings::on( 'robots_txt' ) ) {
			add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 9999, 2 );
		}
		if ( OPRO_Settings::on( 'ai_no_train' ) ) {
			add_filter( 'robots_txt', array( __CLASS__, 'robots_no_train' ), 99999, 2 ); // v2.11: último, sobre el robots.txt que haya.
		}
		if ( OPRO_Settings::on( 'llms_txt' ) && ! self::seo_plugin_llms() ) {
			add_action( 'parse_request', array( __CLASS__, 'maybe_serve_llms' ), 1 );
		}
		if ( OPRO_Settings::on( 'schema' ) ) {
			add_action( 'wp_head', array( __CLASS__, 'print_schema' ), 5 );
		}
		$extra = get_option( 'opro_schema_extra' );
		if ( OPRO_Settings::on( 'schema' ) || ( is_array( $extra ) && ! empty( $extra['metas'] ) ) ) {
			add_action( 'wp_head', array( 'OPRO_Schema_Extra', 'print_metas' ), 3 ); // Geoposicionamiento y metas conservadas.
		}
		if ( OPRO_Settings::on( 'sitemap_hide_users' ) ) {
			add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'sitemap_provider' ), 10, 2 );
		}
		if ( OPRO_Settings::on( 'sitemap_hide_templates' ) ) {
			add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'sitemap_post_types' ) );
		}
	}

	/**
	 * Tipos de contenido internos de constructores y addons.
	 *
	 * @return array
	 */
	public static function template_post_types() {
		return apply_filters(
			'opro_template_post_types',
			array(
				'elementor_library',
				'elementskit_template',
				'elementskit_content',
				'ae_global_templates',
				'elementor-hf',
				'ha_library',
				'jet-theme-core',
				'jet-engine',
				'astra-advanced-hook',
				'astra_adv_header',
				'uael_templates',
				'pa_templates',
				'eael_templates',
				'wpcode',
			)
		);
	}

	/**
	 * ¿Hay un plugin de SEO activo?
	 *
	 * @return bool
	 */
	public static function seo_plugin_active() {
		return class_exists( 'RankMath' ) || defined( 'WPSEO_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'SLIM_SEO_VER' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' );
	}

	/**
	 * ¿Rank Math tiene activo un módulo?
	 *
	 * @param string $module ID del módulo.
	 * @return bool
	 */
	private static function rank_math_module( $module ) {
		if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) ) {
			return (bool) \RankMath\Helper::is_module_active( $module );
		}
		$modules = get_option( 'rank_math_modules', array() );
		return is_array( $modules ) && in_array( $module, $modules, true );
	}

	/**
	 * ¿El plugin de SEO ya genera su propio llms.txt?
	 *
	 * @return bool
	 */
	public static function seo_plugin_llms() {
		return class_exists( 'RankMath' ) && ( self::rank_math_module( 'llms-txt' ) || self::rank_math_module( 'llms_txt' ) );
	}

	/**
	 * ¿Rank Math tiene un robots.txt personalizado (que este plugin pisaría)?
	 *
	 * @return bool
	 */
	public static function rank_math_custom_robots() {
		if ( ! class_exists( 'RankMath' ) ) {
			return false;
		}
		$rm = get_option( 'rank-math-options-general', array() );
		return is_array( $rm ) && ! empty( $rm['robots_txt_content'] );
	}

	/**
	 * URL del sitemap según el plugin de SEO activo (y si su sitemap está encendido).
	 *
	 * @return string
	 */
	public static function sitemap_url() {
		if ( class_exists( 'RankMath' ) && self::rank_math_module( 'sitemap' ) ) {
			return home_url( '/sitemap_index.xml' );
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			$enabled = true;
			if ( class_exists( 'WPSEO_Options' ) && method_exists( 'WPSEO_Options', 'get' ) ) {
				$enabled = (bool) WPSEO_Options::get( 'enable_xml_sitemap', true );
			}
			if ( $enabled ) {
				return home_url( '/sitemap_index.xml' );
			}
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return home_url( '/sitemaps.xml' );
		}
		if ( defined( 'AIOSEO_VERSION' ) || defined( 'SLIM_SEO_VER' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			return home_url( '/sitemap.xml' );
		}
		return home_url( '/wp-sitemap.xml' );
	}

	/**
	 * robots.txt recomendado.
	 *
	 * @param string $output Salida actual.
	 * @param bool   $public Si el sitio es público.
	 * @return string
	 */
	public static function robots_txt( $output, $public ) {
		if ( ! $public ) {
			return $output; // Respetar "Disuadir a los motores de búsqueda".
		}
		$template = OPRO_Settings::get( 'robots_custom' );
		if ( '' === trim( (string) $template ) ) {
			$template = OPRO_Settings::default_robots();
		}
		return str_replace( '{sitemap}', self::sitemap_url(), $template ) . "\n";
	}

	/**
	 * Robots que leen el sitio para entrenar modelos (no para buscar ni citar).
	 *
	 * @return string[]
	 */
	public static function training_bots() {
		return array( 'GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'meta-externalagent', 'Bytespider', 'Amazonbot' );
	}

	/**
	 * Saca a los robots de entrenamiento de los grupos donde estén y les cierra el sitio en un grupo propio.
	 * Los de búsqueda y los que abren una página porque alguien preguntó quedan como estaban.
	 *
	 * @param string $txt    robots.txt.
	 * @param bool   $public Si el sitio es público.
	 * @return string
	 */
	public static function robots_no_train( $txt, $public = true ) {
		if ( ! $public ) {
			return $txt;
		}
		$ban    = array_map( 'strtolower', self::training_bots() );
		$out    = array();
		$agents = 0;     // Robots que quedan en el grupo actual.
		$drop   = false; // El grupo se quedó sin robots: sus reglas también se van.
		$in_ua  = false;
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $txt ) as $line ) {
			if ( preg_match( '/^\s*user-agent\s*:\s*([^#]*)/i', $line, $m ) ) {
				if ( ! $in_ua ) {
					$agents = 0;
					$drop   = false;
				}
				$in_ua = true;
				if ( in_array( strtolower( trim( $m[1] ) ), $ban, true ) ) {
					$drop = 0 === $agents;
					continue;
				}
				$agents++;
				$drop = false;
			} elseif ( preg_match( '/^\s*(?:allow|disallow|crawl-delay)\s*:/i', $line ) ) {
				$in_ua = false;
				if ( $drop ) {
					continue;
				}
			}
			$out[] = $line;
		}
		$add = array( '', '# IA: no usar este sitio para entrenar modelos (buscar y citar sí está permitido).' );
		foreach ( self::training_bots() as $b ) {
			$add[] = 'User-agent: ' . $b;
		}
		$add[] = 'Disallow: /';
		return rtrim( implode( "\n", $out ) ) . "\n" . implode( "\n", $add ) . "\n";
	}

	/**
	 * Sirve /llms.txt.
	 *
	 * @param WP $wp Objeto de la petición.
	 */
	public static function maybe_serve_llms( $wp ) {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Solo se compara.
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( $home . '/llms.txt' !== $path || ! get_option( 'blog_public' ) ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		echo self::llms_content(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Texto plano.
		exit;
	}

	/**
	 * Contenido de llms.txt (personalizado o automático).
	 *
	 * @return string
	 */
	public static function llms_content() {
		$custom = trim( (string) OPRO_Settings::get( 'llms_custom' ) );
		if ( '' !== $custom ) {
			return $custom . "\n";
		}
		return self::llms_auto();
	}

	/**
	 * llms.txt generado automáticamente.
	 *
	 * @return string
	 */
	public static function llms_auto() {
		$s     = OPRO_Settings::get( 'schema' );
		$name  = $s['name'] ? $s['name'] : get_bloginfo( 'name' );
		$desc  = $s['description'] ? $s['description'] : get_bloginfo( 'description' );
		$lines = array( '# ' . self::plain( $name ), '' );
		if ( $desc ) {
			$lines[] = '> ' . self::plain( $desc );
			$lines[] = '';
		}

		$contact = array();
		$address = trim( implode( ', ', array_filter( array( $s['street'], $s['locality'], $s['region'], $s['country'] ) ) ) );
		if ( $address ) {
			$contact[] = '- ' . __( 'Dirección', 'optimizador-pro' ) . ': ' . self::plain( $address );
		}
		if ( $s['email'] ) {
			$contact[] = '- Email: ' . self::plain( $s['email'] );
		}
		if ( $s['phone'] ) {
			$contact[] = '- ' . __( 'Teléfono', 'optimizador-pro' ) . ': ' . self::plain( $s['phone'] );
		}
		$contact[] = '- Web: ' . home_url( '/' );
		$lines[]   = '## ' . __( 'Contacto', 'optimizador-pro' );
		$lines     = array_merge( $lines, $contact, array( '' ) );

		$pages = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'numberposts'      => 30,
				'orderby'          => 'menu_order title',
				'order'            => 'ASC',
				'has_password'     => false,
				'suppress_filters' => false,
			)
		);
		if ( $pages ) {
			$lines[] = '## ' . __( 'Páginas principales', 'optimizador-pro' );
			foreach ( $pages as $p ) {
				if ( self::is_noindex( $p->ID ) ) {
					continue;
				}
				$line = '- [' . self::plain( get_the_title( $p ) ) . '](' . get_permalink( $p ) . ')';
				$ex   = self::excerpt( $p );
				if ( $ex ) {
					$line .= ': ' . $ex;
				}
				$lines[] = $line;
			}
			$lines[] = '';
		}

		$posts = get_posts(
			array(
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'numberposts'  => 10,
				'has_password' => false,
			)
		);
		$lines = array_merge( $lines, OPRO_AEO::llms_lines() ); // v2.2: preguntas frecuentes cargadas en AEO.
		if ( $posts ) {
			$lines[] = '## ' . __( 'Artículos recientes', 'optimizador-pro' );
			foreach ( $posts as $p ) {
				if ( self::is_noindex( $p->ID ) ) {
					continue;
				}
				$lines[] = '- [' . self::plain( get_the_title( $p ) ) . '](' . get_permalink( $p ) . ')';
			}
			$lines[] = '';
		}

		return implode( "\n", $lines );
	}

	/**
	 * ¿La página está marcada noindex? (público, lo usa AEO).
	 *
	 * @param int $post_id ID.
	 * @return bool
	 */
	public static function noindex( $post_id ) {
		return self::is_noindex( $post_id );
	}

	/**
	 * ¿La página está marcada noindex en Rank Math o Yoast?
	 *
	 * @param int $post_id ID.
	 * @return bool
	 */
	private static function is_noindex( $post_id ) {
		if ( get_post_meta( $post_id, '_opro_noindex', true ) ) {
			return true;
		}
		// Páginas de "gracias", pruebas, copias y la de ejemplo de WordPress: no aportan a las IA.
		$slug = strtolower( (string) get_post_field( 'post_name', $post_id ) );
		$tok  = preg_split( '/[-_]+/', $slug );
		// v2.7: menos falsos positivos ("servicios-24-7", "nuevo-leon", "test-de-embarazo" ya no cuentan).
		$copy = 'copia|copy|old|viejo|vieja|backup|borrador|draft|temp|test|testing|prueba|pruebas';
		$junk = array_intersect( $tok, array( 'gracias', 'thanks', 'thankyou', 'confirmacion', 'confirmation' ) )
			|| preg_match( '/^thank-you|^muchas-gracias/', $slug )
			|| preg_match( '/^(' . $copy . '|new|nuevo|nueva|demo)(-\d+)?$/', $slug )
			|| preg_match( '/-(' . $copy . ')(-\d+)?$/', $slug )
			|| in_array( $slug, array( 'sample-page', 'pagina-ejemplo', 'pagina-de-ejemplo' ), true );
		if ( ! $junk && preg_match( '/^(.+)-([2-9])$/', $slug, $m ) ) {
			// "contacto-2" solo es copia si existe "contacto".
			$type = (string) get_post_type( $post_id );
			$junk = (bool) get_page_by_path( $m[1], OBJECT, $type ? $type : 'page' );
		}
		if ( $junk ) {
			return true;
		}
		$rm = get_post_meta( $post_id, 'rank_math_robots', true );
		if ( is_array( $rm ) && in_array( 'noindex', $rm, true ) ) {
			return true;
		}
		return '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true );
	}

	/**
	 * Extracto corto en texto plano.
	 *
	 * @param WP_Post $p Entrada.
	 * @return string
	 */
	private static function excerpt( $p ) {
		$text = '';
		$rm   = get_post_meta( $p->ID, 'rank_math_description', true );
		$yo   = get_post_meta( $p->ID, '_yoast_wpseo_metadesc', true );
		if ( $rm && false === strpos( $rm, '%' ) ) {
			$text = $rm;
		} elseif ( $yo && false === strpos( $yo, '%%' ) ) {
			$text = $yo;
		} elseif ( has_excerpt( $p ) ) {
			$text = $p->post_excerpt;
		}
		return $text ? wp_trim_words( self::plain( $text ), 25, '…' ) : '';
	}

	/**
	 * Texto plano de una línea.
	 *
	 * @param string $text Texto.
	 * @return string
	 */
	private static function plain( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) ) );
	}

	/**
	 * Arma el grafo de schema de la empresa.
	 *
	 * @return array|null
	 */
	public static function build_schema() {
		$s    = OPRO_Settings::get( 'schema' );
		$name = $s['name'] ? $s['name'] : get_bloginfo( 'name' );
		if ( ! $name ) {
			return null;
		}
		$home       = home_url( '/' );
		$seo_active = self::seo_plugin_active();
		// IDs propios para no fusionarse con los nodos #organization / #website de Rank Math o Yoast.
		$org_id = $home . '#opro-organization';

		$org = array(
			'@type' => $s['type'],
			'@id'   => $org_id,
			'name'  => $name,
			'url'   => $home,
		);
		if ( $s['alt_name'] ) {
			$org['alternateName'] = $s['alt_name'];
		}
		if ( $s['description'] ) {
			$org['description'] = $s['description'];
		}
		if ( $s['logo'] ) {
			$org['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $s['logo'],
			);
		}
		if ( $s['image'] ) {
			$org['image'] = $s['image'];
		} elseif ( $s['logo'] ) {
			$org['image'] = $s['logo'];
		}
		if ( $s['email'] ) {
			$org['email'] = $s['email'];
		}
		if ( $s['phone'] ) {
			$org['telephone'] = $s['phone'];
		}
		if ( $s['street'] || $s['locality'] || $s['country'] ) {
			$org['address'] = array_filter(
				array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => $s['street'],
					'addressLocality' => $s['locality'],
					'addressRegion'   => $s['region'],
					'postalCode'      => $s['postal'],
					'addressCountry'  => $s['country'],
				)
			);
		}
		if ( 'Organization' !== $s['type'] ) {
			if ( '' !== $s['lat'] && '' !== $s['lng'] ) {
				$org['geo'] = array(
					'@type'     => 'GeoCoordinates',
					'latitude'  => (float) $s['lat'],
					'longitude' => (float) $s['lng'],
				);
			}
			if ( $s['price_range'] ) {
				$org['priceRange'] = $s['price_range'];
			}
		}
		if ( 'Organization' !== $s['type'] && empty( $org['address'] ) ) {
			// Google exige dirección para LocalBusiness: sin ella se publica como Organization.
			$org['@type'] = 'Organization';
			unset( $org['geo'], $org['priceRange'] );
		}
		$same = array_values( array_filter( array_map( 'trim', explode( "\n", (string) $s['same_as'] ) ) ) );
		if ( $same ) {
			$org['sameAs'] = $same;
		}
		$areas = array_values( array_filter( array_map( 'trim', explode( "\n", (string) $s['area_served'] ) ) ) );
		if ( $areas ) {
			$org['areaServed'] = array_map(
				function ( $a ) {
					return array(
						'@type' => 'Place',
						'name'  => $a,
					);
				},
				$areas
			);
		}

		$svc = self::services();
		if ( $svc ) {
			$items = array();
			foreach ( $svc as $x ) {
				$sn = self::service_node( $x, $org );
				unset( $sn['provider'] );
				$items[] = array(
					'@type'       => 'Offer',
					'itemOffered' => $sn,
				);
			}
			$org['hasOfferCatalog'] = array(
				'@type'           => 'OfferCatalog',
				'name'            => __( 'Servicios', 'optimizador-pro' ),
				'itemListElement' => $items,
			);
		}
		if ( $seo_active ) {
			return array(
				'@context' => 'https://schema.org',
				'@graph'   => array( $org ),
			);
		}

		$website = array(
			'@type'      => 'WebSite',
			'@id'        => $home . '#opro-website',
			'url'        => $home,
			'name'       => $name,
			'inLanguage' => get_bloginfo( 'language' ),
			'publisher'  => array( '@id' => $org_id ),
		);

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => array( $website, $org ),
		);
	}

	/**
	 * Servicios cargados en Datos de la empresa (v2.6).
	 *
	 * @return array [ [ name, url, desc ] ]
	 */
	public static function services() {
		$s   = OPRO_Settings::get( 'schema' );
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) ( is_array( $s ) ? ( $s['services'] ?? '' ) : '' ) ) as $line ) {
			$p = array_map( 'trim', explode( '|', $line ) );
			if ( '' !== $p[0] ) {
				$out[] = array(
					'name' => $p[0],
					'url'  => $p[1] ?? '',
					'desc' => $p[2] ?? '',
				);
			}
		}
		return $out;
	}

	/**
	 * Nodo Service.
	 *
	 * @param array $x   Servicio.
	 * @param array $org Nodo de la empresa (para la zona).
	 * @return array
	 */
	private static function service_node( $x, $org ) {
		$n = array(
			'@type'    => 'Service',
			'name'     => $x['name'],
			'provider' => array( '@id' => home_url( '/' ) . '#opro-organization' ),
		);
		if ( '' !== $x['desc'] ) {
			$n['description'] = $x['desc'];
		}
		if ( '' !== $x['url'] ) {
			$n['url'] = $x['url'];
		}
		if ( ! empty( $org['areaServed'] ) ) {
			$n['areaServed'] = $org['areaServed'];
		}
		return $n;
	}

	/**
	 * ¿Las páginas publican el nodo de la empresa?
	 *
	 * @return bool
	 */
	public static function has_org() {
		return (bool) self::build_schema();
	}

	/**
	 * Imprime el schema en la home.
	 */
	public static function print_schema() {
		if ( ! is_front_page() ) {
			// Páginas internas: página, migas y artículo (si no hay un plugin de SEO que ya lo haga).
			if ( is_singular() && ! self::seo_plugin_active() ) {
				$graph = self::page_schema();
				if ( $graph ) {
					echo "\n" . '<script type="application/ld+json" class="opro-schema">' . wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON con JSON_HEX_TAG.
				}
			} elseif ( is_singular() ) {
				OPRO_AEO::print_faq_alone(); // El plugin de SEO hace el resto; las preguntas de AEO van aparte.
			}
			return;
		}
		$graph = self::build_schema();
		if ( ! $graph ) {
			return;
		}
		$front = (int) get_option( 'page_on_front' );
		if ( ! self::seo_plugin_active() ) {
			// v2.2: la home como WebPage con "speakable" (lo que un asistente de voz lee) y fecha de actualización.
			$home  = home_url( '/' );
			$hp    = array(
				'@type'      => 'WebPage',
				'@id'        => $home . '#opro-webpage',
				'url'        => $home,
				'name'       => wp_get_document_title(),
				'inLanguage' => get_bloginfo( 'language' ),
				'isPartOf'   => array( '@id' => $home . '#opro-website' ),
				'about'      => array( '@id' => $home . '#opro-organization' ),
				'speakable'  => OPRO_AEO::speakable(),
			);
			$fp    = $front ? get_post( $front ) : null;
			if ( $fp ) {
				$hp['dateModified'] = get_post_modified_time( 'c', true, $fp );
			}
			$desc = OPRO_SEO_Meta::active() ? OPRO_SEO_Meta::description() : '';
			if ( $desc ) {
				$hp['description'] = $desc;
			}
			$graph['@graph'][] = $hp;
		}
		$graph = OPRO_Schema_Extra::merge( $graph ); // Lo extra que traían los códigos que se pasaron al plugin.
		$faq   = $front ? OPRO_AEO::faq_node( $front ) : null;
		if ( $faq && false === strpos( (string) wp_json_encode( $graph ), '"FAQPage"' ) ) {
			$graph['@graph'][] = $faq; // Un solo FAQPage por página (si un código conservado ya traía uno, queda ese).
		}
		echo "\n" . '<script type="application/ld+json" class="opro-schema">' . wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON con JSON_HEX_TAG.
	}

	/**
	 * Schema de una página interna: WebPage, BreadcrumbList y, en entradas, BlogPosting.
	 * Incluye el sitio y la empresa para que las referencias (@id) se resuelvan en la misma página.
	 *
	 * @return array|null
	 */
	public static function page_schema() {
		$id = get_queried_object_id();
		$p  = $id ? get_post( $id ) : null;
		if ( ! $p || 'publish' !== $p->post_status ) {
			return null;
		}
		$base  = self::build_schema();
		$graph = $base ? $base['@graph'] : array();
		$home  = home_url( '/' );
		$org   = $home . '#opro-organization';
		$url   = get_permalink( $p );
		$title = self::plain( get_the_title( $p ) );
		$img   = has_post_thumbnail( $p ) ? wp_get_attachment_image_src( get_post_thumbnail_id( $p ), 'large' ) : false;
		$lang  = get_bloginfo( 'language' );

		// Migas: inicio → páginas madre (o categoría principal en entradas) → página actual.
		$crumbs = array( array( __( 'Inicio', 'optimizador-pro' ), $home ) );
		if ( is_page( $p ) ) {
			foreach ( array_reverse( get_post_ancestors( $p ) ) as $anc ) {
				$crumbs[] = array( self::plain( get_the_title( $anc ) ), get_permalink( $anc ) );
			}
		} elseif ( 'post' === $p->post_type ) {
			$cats = get_the_category( $p->ID );
			if ( $cats && 'uncategorized' !== $cats[0]->slug ) {
				$crumbs[] = array( self::plain( $cats[0]->name ), get_category_link( $cats[0] ) );
			}
		}
		if ( 'product' === $p->post_type && taxonomy_exists( 'product_cat' ) ) {
			// v2.11: categoría del producto con sus madres.
			$cats = get_the_terms( $p, 'product_cat' );
			$cats = $cats && ! is_wp_error( $cats ) ? $cats : array();
			if ( $cats ) {
				foreach ( array_merge( array_reverse( get_ancestors( $cats[0]->term_id, 'product_cat', 'taxonomy' ) ), array( $cats[0]->term_id ) ) as $tid ) {
					$t = get_term( $tid, 'product_cat' );
					if ( $t && ! is_wp_error( $t ) && (int) get_option( 'default_product_cat' ) !== (int) $tid ) {
						$crumbs[] = array( self::plain( $t->name ), get_term_link( $t ) );
					}
				}
			}
		}
		$crumbs[] = array( $title, $url );
		$items    = array();
		foreach ( $crumbs as $i => $c ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $c[0],
				'item'     => $c[1],
			);
		}

		$page = array(
			'@type'         => 'WebPage',
			'@id'           => $url . '#webpage',
			'url'           => $url,
			'name'          => $title,
			'inLanguage'    => $lang,
			'datePublished' => get_post_time( 'c', true, $p ),
			'dateModified'  => get_post_modified_time( 'c', true, $p ),
			'breadcrumb'    => array( '@id' => $url . '#breadcrumb' ),
		);
		if ( $base ) {
			$page['isPartOf'] = array( '@id' => $home . '#opro-website' );
		}
		$desc = OPRO_SEO_Meta::active() ? OPRO_SEO_Meta::description() : '';
		if ( $desc ) {
			$page['description'] = $desc;
		}
		if ( $img ) {
			$page['primaryImageOfPage'] = array(
				'@type' => 'ImageObject',
				'url'   => $img[0],
			);
		}
		// v2.6: si la página es la de un servicio cargado en Datos de la empresa, se publica su ficha.
		foreach ( self::services() as $x ) {
			if ( '' !== $x['url'] && untrailingslashit( $x['url'] ) === untrailingslashit( $url ) ) {
				$org_node             = $base ? ( $base['@graph'][ count( $base['@graph'] ) - 1 ] ?? array() ) : array();
				$sn                   = self::service_node( $x, is_array( $org_node ) ? $org_node : array() );
				$sn['@id']            = $url . '#service';
				$sn['mainEntityOfPage'] = array( '@id' => $url . '#webpage' );
				$graph[]              = $sn;
				break;
			}
		}
		if ( 'product' === $p->post_type && class_exists( 'WooCommerce' ) ) {
			$page['mainEntity'] = array( '@id' => $url . '#product' ); // La ficha la publica WooCommerce (completada por OPRO_Woo).
		}
		$page['speakable'] = OPRO_AEO::speakable();
		$graph[]           = $page;
		$faq               = OPRO_AEO::faq_node( $p->ID );
		if ( $faq ) {
			$graph[] = $faq;
		}
		$graph[] = array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $url . '#breadcrumb',
			'itemListElement' => $items,
		);
		if ( 'post' === $p->post_type ) {
			$art = array(
				'@type'            => 'BlogPosting',
				'@id'              => $url . '#article',
				'headline'         => mb_substr( $title, 0, 110 ),
				'datePublished'    => $page['datePublished'],
				'dateModified'     => $page['dateModified'],
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				'inLanguage'       => $lang,
				'author'           => array(
					'@type' => 'Person',
					'name'  => get_the_author_meta( 'display_name', $p->post_author ),
				),
			);
			if ( $base ) {
				$art['publisher'] = array( '@id' => $org );
			}
			if ( $img ) {
				$art['image'] = $img[0];
			}
			if ( $desc ) {
				$art['description'] = $desc;
			}
			$graph[] = $art;
		}
		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}

	/**
	 * Quita el proveedor de usuarios del sitemap.
	 *
	 * @param WP_Sitemaps_Provider|false $provider Proveedor.
	 * @param string                     $name     Nombre.
	 * @return WP_Sitemaps_Provider|false
	 */
	public static function sitemap_provider( $provider, $name ) {
		return ( 'users' === $name ) ? false : $provider;
	}

	/**
	 * Quita plantillas del sitemap.
	 *
	 * @param array $post_types Tipos.
	 * @return array
	 */
	public static function sitemap_post_types( $post_types ) {
		foreach ( self::template_post_types() as $pt ) {
			unset( $post_types[ $pt ] );
		}
		return $post_types;
	}
}
