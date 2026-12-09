<?php
/**
 * SEO propio: title, meta description, canonical, noindex y Open Graph.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reemplazo liviano de un plugin de SEO. Se apaga solo si hay uno activo.
 */
class OPRO_SEO_Meta {

	const HOME_OPTION = 'opro_seo_home';

	/**
	 * Descripción calculada para la página actual.
	 *
	 * @var string|null
	 */
	private static $desc = null;

	/**
	 * ¿Está funcionando?
	 *
	 * @return bool
	 */
	public static function active() {
		return OPRO_Settings::on( 'seo_meta' ) && ! OPRO_SEO_GEO::seo_plugin_active();
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 20 );
		add_filter( 'document_title', array( __CLASS__, 'dedupe_title' ), 99 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_filter( 'get_canonical_url', array( __CLASS__, 'canonical' ), 10, 2 );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 2 );
		add_filter( 'jetpack_enable_open_graph', '__return_false' ); // v2.7: Open Graph una sola vez.
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap_exclude' ) );
	}

	/**
	 * Opción de la página de inicio de entradas.
	 *
	 * @return array [ title, desc ].
	 */
	public static function home() {
		$h = get_option( self::HOME_OPTION, array() );
		$h = is_array( $h ) ? $h : array();
		return array_merge(
			array(
				'title' => '',
				'desc'  => '',
			),
			$h
		);
	}

	/**
	 * Post de la página actual cuyas metas se usan (0 si no hay).
	 *
	 * @return int
	 */
	private static function current_post() {
		if ( is_front_page() && 'page' === get_option( 'show_on_front' ) ) {
			return (int) get_option( 'page_on_front' );
		}
		if ( is_home() && ! is_front_page() ) {
			return (int) get_option( 'page_for_posts' );
		}
		if ( is_singular() ) {
			return (int) get_queried_object_id();
		}
		return 0;
	}

	/**
	 * ¿Es la portada de entradas (sin página estática)?
	 *
	 * @return bool
	 */
	private static function is_posts_front() {
		return is_front_page() && 'page' !== get_option( 'show_on_front' );
	}

	/**
	 * Title personalizado.
	 *
	 * @param string $title Title actual.
	 * @return string
	 */
	public static function title( $title ) {
		$custom = '';
		if ( self::is_posts_front() ) {
			$custom = self::home()['title'];
		} else {
			$id = self::current_post();
			if ( $id ) {
				$custom = (string) get_post_meta( $id, '_opro_title', true );
			}
		}
		return '' !== trim( $custom ) ? $custom : $title;
	}

	/**
	 * Quita partes repetidas del title ("Marca | Servicio | Marca | Serv" → "Marca | Servicio").
	 *
	 * @param string $title Title final.
	 * @return string
	 */
	public static function dedupe_title( $title ) {
		$orig  = (string) $title;
		$title = html_entity_decode( $orig, ENT_QUOTES, 'UTF-8' );
		if ( ! preg_match_all( '/\s([|\-–—·])\s/u', $title, $seps ) ) {
			return $orig;
		}
		$parts = array_map( 'trim', preg_split( '/\s[|\-–—·]\s/u', $title ) );
		$keep  = array();
		foreach ( $parts as $p ) {
			if ( '' === $p ) {
				continue;
			}
			$k   = mb_strtolower( $p );
			$dup = false;
			foreach ( $keep as $kp ) {
				$kk = mb_strtolower( $kp );
				if ( $k === $kk || ( mb_strlen( $k ) >= 4 && 0 === mb_strpos( $kk, $k ) ) ) {
					$dup = true;
					break;
				}
			}
			if ( ! $dup ) {
				$keep[] = $p;
			}
		}
		if ( count( $keep ) === count( $parts ) ) {
			return $orig;
		}
		return esc_html( implode( ' ' . $seps[1][0] . ' ', $keep ) );
	}

	/**
	 * Texto plano recortado.
	 *
	 * @param string $text Texto.
	 * @param int    $max  Largo máximo.
	 * @return string
	 */
	public static function excerpt_text( $text, $max = 155 ) {
		$text = strip_shortcodes( (string) $text );
		$text = preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', ' ', $text );
		$text = wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max );
		$space = mb_strrpos( $cut, ' ' );
		if ( $space && $space > $max * 0.6 ) {
			$cut = mb_substr( $cut, 0, $space );
		}
		return rtrim( $cut, " ,;:-–—" ) . '…';
	}

	/**
	 * Meta description de la página actual.
	 *
	 * @return string
	 */
	public static function description() {
		if ( null !== self::$desc ) {
			return self::$desc;
		}
		$d = '';
		if ( self::is_posts_front() ) {
			$d = self::home()['desc'];
			if ( '' === $d ) {
				$sch = OPRO_Settings::get( 'schema' );
				$d   = ( is_array( $sch ) && ! empty( $sch['description'] ) ) ? self::excerpt_text( (string) $sch['description'], 160 ) : get_bloginfo( 'description' );
			}
		} elseif ( ( $id = self::current_post() ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found, Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure
			$d = (string) get_post_meta( $id, '_opro_desc', true );
			if ( '' === trim( $d ) && is_front_page() ) {
				// Inicio sin descripción propia: la descripción de la empresa es mejor que un recorte al azar del contenido.
				$sch = OPRO_Settings::get( 'schema' );
				$d   = ( is_array( $sch ) && ! empty( $sch['description'] ) ) ? (string) $sch['description'] : (string) get_bloginfo( 'description' );
				$d   = mb_strlen( $d ) >= 50 ? self::excerpt_text( $d, 160 ) : '';
			}
			if ( '' === trim( $d ) ) {
				$p = get_post( $id );
				if ( $p ) {
					$d = self::excerpt_text( '' !== trim( $p->post_excerpt ) ? $p->post_excerpt : $p->post_content );
				}
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$d = self::excerpt_text( term_description() );
		} elseif ( is_author() ) {
			$d = self::excerpt_text( get_the_author_meta( 'description', (int) get_queried_object_id() ) );
		}
		self::$desc = trim( (string) $d );
		return self::$desc;
	}

	/**
	 * Noindex por página.
	 *
	 * @param array $robots Directivas.
	 * @return array
	 */
	public static function robots( $robots ) {
		$id = self::current_post();
		if ( $id && get_post_meta( $id, '_opro_noindex', true ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['max-image-preview'] );
		}
		return $robots;
	}

	/**
	 * Canonical personalizado.
	 *
	 * @param string  $url  URL.
	 * @param WP_Post $post Entrada.
	 * @return string
	 */
	public static function canonical( $url, $post ) {
		$c = $post ? (string) get_post_meta( $post->ID, '_opro_canonical', true ) : '';
		return $c ? $c : $url;
	}

	/**
	 * URL de la página actual para Open Graph.
	 *
	 * @return string
	 */
	private static function current_url() {
		if ( is_front_page() ) {
			return home_url( '/' );
		}
		if ( is_singular() ) {
			$c = wp_get_canonical_url();
			return $c ? $c : get_permalink();
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$l = get_term_link( get_queried_object() );
			return is_wp_error( $l ) ? '' : $l;
		}
		if ( is_home() ) {
			return get_permalink( (int) get_option( 'page_for_posts' ) );
		}
		return '';
	}

	/**
	 * Imagen para compartir.
	 *
	 * @return string
	 */
	private static function image() {
		$id = self::current_post();
		if ( $id && has_post_thumbnail( $id ) ) {
			$src = wp_get_attachment_image_src( get_post_thumbnail_id( $id ), 'large' );
			if ( $src ) {
				return $src[0];
			}
		}
		$schema = OPRO_Settings::get( 'schema', array() );
		foreach ( array( 'image', 'logo' ) as $k ) {
			if ( ! empty( $schema[ $k ] ) ) {
				return $schema[ $k ];
			}
		}
		$logo = get_theme_mod( 'custom_logo' );
		if ( $logo ) {
			$src = wp_get_attachment_image_src( $logo, 'full' );
			if ( $src ) {
				return $src[0];
			}
		}
		return '';
	}

	/**
	 * Description y Open Graph en el head.
	 */
	public static function head() {
		if ( is_404() || is_search() || is_feed() ) {
			return;
		}
		$desc  = self::description();
		$title = wp_get_document_title();
		$url   = self::current_url();
		$img   = self::image();
		$out   = "<!-- Optimizador Pro SEO -->\n";
		if ( '' !== $desc ) {
			$out .= '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
		}
		$out .= '<meta property="og:locale" content="' . esc_attr( str_replace( '-', '_', get_locale() ) ) . '" />' . "\n";
		$out .= '<meta property="og:type" content="' . ( is_singular( 'post' ) ? 'article' : 'website' ) . '" />' . "\n";
		$out .= '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
		if ( '' !== $desc ) {
			$out .= '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . "\n";
		}
		if ( $url ) {
			$out .= '<meta property="og:url" content="' . esc_url( $url ) . '" />' . "\n";
		}
		$out .= '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";
		if ( $img ) {
			$out .= '<meta property="og:image" content="' . esc_url( $img ) . '" />' . "\n";
		}
		if ( is_singular( 'post' ) ) {
			$pid  = (int) get_queried_object_id();
			$out .= '<meta property="article:published_time" content="' . esc_attr( get_post_time( 'c', true, $pid ) ) . '" />' . "\n";
			$out .= '<meta property="article:modified_time" content="' . esc_attr( get_post_modified_time( 'c', true, $pid ) ) . '" />' . "\n";
		}
		$out .= '<meta name="twitter:card" content="' . ( $img ? 'summary_large_image' : 'summary' ) . '" />' . "\n";
		if ( is_front_page() && ! is_singular() ) {
			// Portada de entradas: WordPress no imprime canonical.
			$out .= '<link rel="canonical" href="' . esc_url( home_url( '/' ) ) . '" />' . "\n";
		}
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado arriba.
	}

	/**
	 * Saca del sitemap nativo lo marcado como noindex.
	 *
	 * @param array $args Argumentos.
	 * @return array
	 */
	public static function sitemap_exclude( $args ) {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'relation' => 'OR',
			array(
				'key'     => '_opro_noindex',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'   => '_opro_noindex',
				'value' => '',
			),
		);
		return $args;
	}
}
