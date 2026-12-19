<?php
/**
 * Analiza el HTML de una página y extrae los datos que usa la auditoría.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_HTML_Analyzer {

	/**
	 * Analiza un HTML.
	 *
	 * @param string $html     HTML completo.
	 * @param string $page_url URL de la página analizada.
	 * @return array
	 */
	public static function analyze( $html, $page_url ) {
		$site_host = wp_parse_url( $page_url, PHP_URL_HOST );
		$data      = array(
			'html_kb'          => round( strlen( $html ) / 1024 ),
			'dom_nodes'        => 0,
			'title'            => '',
			'meta_desc'        => null,
			'canonical'        => '',
			'meta_robots'      => '',
			'lang'             => '',
			'og_image'         => '',
			'h1'               => array(),
			'headings'         => array( 'h1' => 0, 'h2' => 0, 'h3' => 0 ),
			'empty_headings'   => 0,
			'jsonld'           => array(),
			'jsonld_dupes'     => 0,
			'jsonld_types'     => array(),
			'jsonld_urls'      => array(),
			'jsonld_invalid'   => 0,
			'org_nodes'        => 0,
			'meta_counts'      => array(),
			'title_repeats'    => false,
			'css'              => array(),
			'js'               => array(),
			'inline_css_kb'    => 0,
			'google_fonts'     => array(),
			'font_families'    => array(),
			'font_all_weights' => false,
			'icon_fonts'       => array(),
			'images'           => 0,
			'img_no_dims'      => 0,
			'img_no_alt'       => 0,
			'img_placeholders' => array(),
			'template_texts'   => array(),
			'fixed_breakers'   => array(),
			'dup_libs'         => array(),
			'resources'        => array(),
			'videos'           => array(),
			'first_img_lazy'   => false,
			'first_img_src'    => '',
			'has_fetchpriority'=> false,
			'preload_image'    => false,
			'video_no_poster'  => 0,
			'animations'       => 0,
			'external_hosts'   => array(),
			'ga4_ids'          => array(),
			'gtm_ids'          => array(),
			'gtm_loads'        => 0,
			'gtag_loads'       => 0,
			'ads_ids'          => array(),
			'clarity'          => false,
			'meta_pixel'       => false,
			'hotjar'           => false,
			'emoji'            => false,
			'dashicons'        => false,
			'generator'        => '',
			'elementor'        => false,
			'cdn_libs'         => array(),
		);

		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
			return $data;
		}

		$prev = libxml_use_internal_errors( true );
		$dom  = new DOMDocument();
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$xp = new DOMXPath( $dom );

		$data['dom_nodes'] = $xp->query( '//*' )->length;

		// Idioma y title.
		$htmls = $dom->getElementsByTagName( 'html' );
		if ( $htmls->length ) {
			$data['lang'] = (string) $htmls->item( 0 )->getAttribute( 'lang' );
		}
		$titles = $xp->query( '//head/title' );
		if ( $titles->length ) {
			$data['title'] = trim( preg_replace( '/\s+/u', ' ', $titles->item( 0 )->textContent ) );
			$data['title_repeats'] = self::title_repeats( $data['title'] );
		}

		// Metas.
		foreach ( $xp->query( '//meta' ) as $meta ) {
			$name     = strtolower( $meta->getAttribute( 'name' ) );
			$property = strtolower( $meta->getAttribute( 'property' ) );
			$content  = $meta->getAttribute( 'content' );
			foreach ( array( $name, $property ) as $mk ) {
				if ( in_array( $mk, array( 'description', 'og:title', 'og:description', 'og:image', 'twitter:title' ), true ) ) {
					$data['meta_counts'][ $mk ] = ( isset( $data['meta_counts'][ $mk ] ) ? $data['meta_counts'][ $mk ] : 0 ) + 1;
				}
			}
			if ( 'description' === $name && null === $data['meta_desc'] ) {
				$data['meta_desc'] = trim( $content );
			} elseif ( 'robots' === $name ) {
				$data['meta_robots'] = strtolower( $content );
			} elseif ( 'generator' === $name && '' === $data['generator'] ) {
				$data['generator'] = $content;
			} elseif ( 'og:image' === $property && '' === $data['og_image'] ) {
				$data['og_image'] = trim( $content );
			}
		}

		// Links (canonical, CSS, fuentes, preload).
		foreach ( $xp->query( '//link' ) as $link ) {
			$rel  = strtolower( $link->getAttribute( 'rel' ) );
			$href = $link->getAttribute( 'href' );
			$as   = strtolower( $link->getAttribute( 'as' ) );
			if ( 'canonical' === $rel ) {
				$data['canonical'] = $href;
			}
			if ( false !== strpos( $rel, 'stylesheet' ) && $href ) {
				$data['css'][] = $href;
			}
			if ( 'preload' === $rel && 'image' === $as ) {
				$data['preload_image'] = true;
			}
			if ( 'preload' === $rel && 'style' === $as && $href ) {
				// LiteSpeed y otros cargan CSS con preload + onload.
				$data['css'][] = $href;
			}
		}
		$data['css'] = array_values( array_unique( $data['css'] ) );

		// Estilos inline.
		$inline_css = 0;
		$css_text   = '';
		foreach ( $dom->getElementsByTagName( 'style' ) as $style ) {
			$inline_css += strlen( $style->textContent );
			if ( strlen( $css_text ) < 800000 ) {
				$css_text .= "\n" . $style->textContent;
			}
		}
		$data['fixed_breakers'] = self::fixed_breakers( $css_text );
		$data['inline_css_kb'] = round( $inline_css / 1024 );

		// Scripts.
		$inline_js = '';
		foreach ( $dom->getElementsByTagName( 'script' ) as $script ) {
			$src  = $script->getAttribute( 'src' );
			$type = strtolower( trim( $script->getAttribute( 'type' ) ) );
			if ( '' === $src ) {
				// LiteSpeed "Delayed" mueve el src a data-src.
				$src = $script->getAttribute( 'data-src' );
			}
			if ( 'application/ld+json' === $type ) {
				$data['jsonld'][] = trim( $script->textContent );
				continue;
			}
			// Solo scripts ejecutables (LiteSpeed usa type="litespeed/javascript" al retrasar).
			$exec = '' === $type || false !== strpos( $type, 'javascript' ) || 'module' === $type;
			if ( ! $exec ) {
				continue;
			}
			if ( 0 === strpos( $src, 'data:' ) ) {
				// JS en línea convertido a data: (LiteSpeed "JS en línea diferido").
				$comma = strpos( $src, ',' );
				if ( false !== $comma ) {
					$payload    = substr( $src, $comma + 1 );
					$is_b64     = false !== strpos( substr( $src, 0, $comma ), ';base64' );
					$inline_js .= "\n" . ( $is_b64 ? (string) base64_decode( $payload ) : rawurldecode( $payload ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
				}
				continue;
			}
			if ( $src ) {
				$data['js'][] = $src;
			} else {
				$inline_js .= "\n" . $script->textContent;
			}
		}
		$data['js'] = array_values( array_unique( $data['js'] ) );

		// Encabezados.
		foreach ( array( 'h1', 'h2', 'h3' ) as $tag ) {
			$nodes                    = $dom->getElementsByTagName( $tag );
			$data['headings'][ $tag ] = $nodes->length;
			foreach ( $nodes as $node ) {
				$text = trim( preg_replace( '/\s+/u', ' ', $node->textContent ) );
				if ( '' === $text && 0 === $node->getElementsByTagName( 'img' )->length ) {
					$data['empty_headings']++;
				}
				if ( 'h1' === $tag && '' !== $text ) {
					$data['h1'][] = mb_substr( $text, 0, 120 );
				}
			}
		}

		// JSON-LD.
		$hashes = array();
		foreach ( $data['jsonld'] as $raw ) {
			$hash = md5( preg_replace( '/\s+/', '', $raw ) );
			if ( isset( $hashes[ $hash ] ) ) {
				$data['jsonld_dupes']++;
			}
			$hashes[ $hash ] = true;
			$decoded         = json_decode( $raw, true );
			if ( null === $decoded ) {
				$data['jsonld_invalid']++;
				continue;
			}
			self::walk_jsonld( $decoded, $data['jsonld_types'], $data['jsonld_urls'] );
			$data['org_nodes'] += self::count_org_nodes( $decoded );
		}
		$data['jsonld_types'] = array_values( array_unique( $data['jsonld_types'] ) );
		$data['jsonld_urls']  = array_values( array_unique( $data['jsonld_urls'] ) );

		// Google Fonts.
		foreach ( $data['css'] as $href ) {
			if ( false !== strpos( $href, 'fonts.googleapis.com' ) ) {
				$data['google_fonts'][] = $href;
				foreach ( self::parse_google_families( $href ) as $family => $weights ) {
					$data['font_families'][ $family ] = $weights;
					if ( $weights >= 8 ) {
						$data['font_all_weights'] = true;
					}
				}
			}
			foreach ( array(
				'elementskit'    => 'ElementsKit',
				'font-awesome'   => 'Font Awesome',
				'fontawesome'    => 'Font Awesome',
				'eicons'         => 'eicons (Elementor)',
				'happy-icons'    => 'Happy Icons',
				'themify'        => 'Themify Icons',
				'icofont'        => 'IcoFont',
				'linearicons'    => 'Linearicons',
			) as $needle => $label ) {
				if ( false !== stripos( $href, $needle ) ) {
					$data['icon_fonts'][] = $label;
				}
			}
			if ( false !== strpos( $href, 'dashicons' ) ) {
				$data['dashicons'] = true;
			}
		}
		$data['icon_fonts'] = array_values( array_unique( $data['icon_fonts'] ) );

		// Imágenes (sin las copias dentro de <noscript>).
		$first = true;
		foreach ( $xp->query( '//img[not(ancestor::noscript)]' ) as $img ) {
			$raw_src = $img->getAttribute( 'src' );
			$src     = $raw_src;
			if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
				foreach ( array( 'data-src', 'data-lazy-src' ) as $attr ) {
					if ( $img->getAttribute( $attr ) ) {
						$src = $img->getAttribute( $attr );
						break;
					}
				}
			}
			if ( '' === $src ) {
				continue;
			}
			$data['images']++;
			if ( ! $img->hasAttribute( 'width' ) || ! $img->hasAttribute( 'height' ) ) {
				$data['img_no_dims']++;
			}
			if ( ! $img->hasAttribute( 'alt' ) ) {
				$data['img_no_alt']++;
			}
			if ( preg_match( '#placehold\.co|placehold\.it|via\.placeholder\.com|placeholder\.com|dummyimage\.com|picsum\.photos#i', $src ) ) {
				$data['img_placeholders'][] = $src;
			}
			if ( 'high' === strtolower( $img->getAttribute( 'fetchpriority' ) ) ) {
				$data['has_fetchpriority'] = true;
			}
			if ( $first ) {
				$w        = (int) $img->getAttribute( 'width' );
				$h        = (int) $img->getAttribute( 'height' );
				$is_logo  = (bool) preg_match( '/logo/i', $src . ' ' . $img->getAttribute( 'class' ) . ' ' . $img->getAttribute( 'alt' ) );
				$is_pixel = ( $w > 0 && $w <= 2 ) || ( $h > 0 && $h <= 2 ) || preg_match( '#facebook\.com/tr|doubleclick\.net|google-analytics\.com#i', $src );
				if ( ! $is_logo && ! $is_pixel ) {
					$first                  = false;
					$data['first_img_src']  = $src;
					$class                  = ' ' . strtolower( $img->getAttribute( 'class' ) ) . ' ';
					$data['first_img_lazy'] = 'lazy' === strtolower( $img->getAttribute( 'loading' ) )
						|| $img->hasAttribute( 'data-lazyloaded' )
						|| ( 0 === strpos( $raw_src, 'data:' ) && $src !== $raw_src )
						|| (bool) preg_match( '/\s(lazy|lazyload|lazyloaded|rocket-lazyload)\s/', $class );
				}
			}
		}
		$data['img_placeholders'] = array_values( array_unique( $data['img_placeholders'] ) );

		// Recursos propios con el elemento de Elementor donde están (para avisar de rotos).
		$seen = array();
		foreach ( $xp->query( '//iframe[@src or @data-src or @data-lazy-src] | //script[@src] | //img[@src][not(ancestor::noscript)] | //link[@rel="stylesheet"][@href] | //source[@src] | //video[@src]' ) as $el ) {
			$u = '';
			foreach ( array( 'data-src', 'data-lazy-src', 'src', 'href' ) as $at ) {
				$v = $el->getAttribute( $at );
				if ( '' !== $v && 'about:blank' !== $v && 0 !== strpos( $v, 'data:' ) ) {
					$u = $v;
					break;
				}
			}
			if ( '' === $u || 0 === strpos( $u, 'data:' ) || isset( $seen[ $u ] ) ) {
				continue;
			}
			$seen[ $u ] = true;
			$box        = $el;
			$eid        = '';
			for ( $i = 0; $i < 25 && $box && $box instanceof DOMElement; $i++ ) {
				if ( $box->hasAttribute( 'data-id' ) ) {
					$eid = $box->getAttribute( 'data-id' ) . ( $box->hasAttribute( 'data-widget_type' ) ? ' (' . $box->getAttribute( 'data-widget_type' ) . ')' : '' );
					break;
				}
				$box = $box->parentNode;
			}
			$data['resources'][] = array(
				'tag' => strtolower( $el->nodeName ),
				'url' => $u,
				'el'  => $eid,
			);
			if ( count( $data['resources'] ) >= 300 ) {
				break;
			}
		}
		// Videos propios (etiqueta video y fondos de video de Elementor).
		foreach ( $dom->getElementsByTagName( 'video' ) as $video ) {
			$src = $video->getAttribute( 'src' );
			if ( '' === $src ) {
				foreach ( $video->getElementsByTagName( 'source' ) as $so ) {
					$src = $so->getAttribute( 'src' );
					break;
				}
			}
			if ( $src ) {
				$data['videos'][ $src ] = array(
					'url'      => $src,
					'autoplay' => $video->hasAttribute( 'autoplay' ),
					'poster'   => '' !== $video->getAttribute( 'poster' ),
				);
			}
		}
		foreach ( $xp->query( '//*[@data-settings]' ) as $el ) {
			$st = json_decode( html_entity_decode( $el->getAttribute( 'data-settings' ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ), true );
			if ( is_array( $st ) && ! empty( $st['background_video_link'] ) && preg_match( '#\.(mp4|webm|mov)(\?|$)#i', $st['background_video_link'] ) ) {
				$src = $st['background_video_link'];
				$data['videos'][ $src ] = array(
					'url'      => $src,
					'autoplay' => true,
					'poster'   => ! empty( $st['background_video_fallback']['url'] ),
				);
			}
		}
		$data['videos'] = array_values( $data['videos'] );

		// Videos.
		foreach ( $dom->getElementsByTagName( 'video' ) as $video ) {
			if ( $video->hasAttribute( 'autoplay' ) && '' === $video->getAttribute( 'poster' ) ) {
				$data['video_no_poster']++;
			}
		}
		foreach ( $xp->query( '//*[@data-settings]' ) as $el ) {
			$settings = html_entity_decode( $el->getAttribute( 'data-settings' ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 );
			if ( false !== strpos( $settings, 'background_video_link' ) && false === strpos( $settings, 'background_video_fallback' ) ) {
				$data['video_no_poster']++;
			}
		}

		// Animaciones de Elementor.
		$data['animations'] = $xp->query( '//*[contains(concat(" ", normalize-space(@class), " "), " elementor-invisible ")]' )->length;
		if ( 0 === $data['animations'] ) {
			$data['animations'] = preg_match_all( '/&quot;_animation&quot;:&quot;(?!none)[a-zA-Z]|"_animation":"(?!none)[a-zA-Z]|&quot;animation&quot;:&quot;(?!none)[a-zA-Z]/', $html );
		}
		$data['elementor'] = false !== strpos( $html, 'elementor' );

		// Hosts externos.
		$urls = array_merge( $data['css'], $data['js'] );
		foreach ( $xp->query( '//img/@src | //iframe/@src | //video/@src | //source/@src' ) as $attr ) {
			$urls[] = $attr->value;
		}
		foreach ( $urls as $u ) {
			$host = wp_parse_url( $u, PHP_URL_HOST );
			if ( $host && $site_host && strtolower( $host ) !== strtolower( $site_host ) && ! self::same_site( $host, $site_host ) ) {
				$data['external_hosts'][ $host ] = isset( $data['external_hosts'][ $host ] ) ? $data['external_hosts'][ $host ] + 1 : 1;
			}
			if ( preg_match( '#//(unpkg\.com|cdn\.jsdelivr\.net|cdnjs\.cloudflare\.com)/#i', $u ) ) {
				$data['cdn_libs'][] = $u;
			}
		}
		arsort( $data['external_hosts'] );
		$data['cdn_libs'] = array_values( array_unique( $data['cdn_libs'] ) );

		// Analítica.
		$all_js = implode( "\n", $data['js'] ) . "\n" . $inline_js;
		if ( preg_match_all( '/\bG-[A-Z0-9]{6,12}\b/', $all_js, $m ) ) {
			$data['ga4_ids'] = array_values( array_unique( $m[0] ) );
		}
		if ( preg_match_all( '/\bGTM-[A-Z0-9]{4,12}\b/', $all_js, $m ) ) {
			$data['gtm_ids'] = array_values( array_unique( $m[0] ) );
		}
		if ( preg_match_all( '/\bAW-[0-9]{6,14}\b/', $all_js, $m ) ) {
			$data['ads_ids'] = array_values( array_unique( $m[0] ) );
		}
		foreach ( $data['js'] as $src ) {
			if ( false !== strpos( $src, 'googletagmanager.com/gtm.js' ) ) {
				$data['gtm_loads']++;
			}
			if ( false !== strpos( $src, 'googletagmanager.com/gtag/js' ) ) {
				$data['gtag_loads']++;
			}
		}
		$data['gtm_loads']  += preg_match_all( '/googletagmanager\.com\/gtm\.js|gtm\.js\?id=/', $inline_js );
		$data['gtag_loads'] += preg_match_all( '/googletagmanager\.com\/gtag\/js/', $inline_js );
		$data['clarity']     = (bool) preg_match( '/clarity\.ms/', $all_js );
		$data['meta_pixel']  = (bool) preg_match( '/connect\.facebook\.net\/[^"\']*fbevents\.js|fbq\(/', $all_js );
		$data['hotjar']      = (bool) preg_match( '/static\.hotjar\.com/', $all_js );
		$data['emoji']       = (bool) preg_match( '/wp-emoji-release|_wpemojiSettings/', $html );

		// Textos de plantilla olvidados (solo el texto visible del body).
		$body = $dom->getElementsByTagName( 'body' );
		if ( $body->length ) {
			$clone = $body->item( 0 )->cloneNode( true );
			foreach ( array( 'script', 'style', 'noscript', 'template' ) as $tag ) {
				$nodes = $clone->getElementsByTagName( $tag );
				for ( $i = $nodes->length - 1; $i >= 0; $i-- ) {
					$nodes->item( $i )->parentNode->removeChild( $nodes->item( $i ) );
				}
			}
			$data['template_texts'] = self::template_texts( (string) $clone->textContent );
		}
		$data['dup_libs'] = self::dup_libs( $data['js'], $data['css'] );

		return $data;
	}

	/**
	 * Recorre JSON-LD y junta tipos y URLs de imágenes/logos.
	 *
	 * @param mixed $node  Nodo.
	 * @param array $types Tipos (por referencia).
	 * @param array $urls  URLs (por referencia).
	 * @param int   $depth Profundidad.
	 */
	/**
	 * Frases típicas de plantillas y textos de ejemplo de Elementor, temas y addons.
	 *
	 * @param string $text Texto visible.
	 * @return array frase => cantidad.
	 */
	public static function template_texts( $text ) {
		$text     = preg_replace( '/\s+/u', ' ', (string) $text );
		$patterns = array(
			'Lorem ipsum'                         => '/lorem ipsum|dolor sit amet|consectetur adipiscing/iu',
			'Texto opcional en la cara frontal'   => '/texto opcional en la cara/iu',
			'Título del Dorso'                    => '/t[ií]tulo del dorso/iu',
			'Add Your Heading Text Here'          => '/add your heading text here/iu',
			'Agrega tu texto de encabezado aquí'  => '/agrega tu texto de encabezado|añade tu texto de encabezado/iu',
			'Click edit button to change this text' => '/click edit button to change this text/iu',
			'Haz clic en el botón Editar'         => '/haz clic en el bot[oó]n editar para cambiar este texto|haga clic en el bot[oó]n editar/iu',
			'Your title here / Tu título aquí'    => '/your title here|tu t[ií]tulo aqu[ií]|título aquí/iu',
			'This is the heading'                 => '/this is the heading|este es el encabezado/iu',
			'Sample text / Texto de ejemplo'      => '/sample text|texto de ejemplo|placeholder text/iu',
			'John Doe / Jane Doe'                 => '/\b(john|jane) doe\b/iu',
			'example@example.com'                 => '/\b(example|ejemplo|tuemail|your-?email)@(example|ejemplo|email|dominio)\.(com|org)\b/iu',
			'+1 234 567 890'                      => '/\+?1[ -]?\(?234\)?[ -]?567[ -]?8?90/',
			'Thank you for reading this post (ejemplo de WPCode)' => '/thank you for reading this post/iu',
		);
		$out = array();
		foreach ( $patterns as $label => $re ) {
			$n = preg_match_all( $re, $text );
			if ( $n ) {
				$out[ $label ] = $n;
			}
		}
		return $out;
	}

	/**
	 * Reglas CSS que aplican transform, filter o will-change a TODOS los widgets o bloques:
	 * convierten a cada widget en el "marco" de lo que tiene posición fija (menús laterales, popups, barras fijas).
	 *
	 * @param string $css CSS en línea.
	 * @return array Selectores problemáticos.
	 */
	public static function fixed_breakers( $css ) {
		$out = array();
		if ( '' === trim( (string) $css ) ) {
			return $out;
		}
		$css     = preg_replace( '#/\*.*?\*/#s', '', (string) $css );
		$generic = '/^(\*|div|section|body \*|\.elementor-widget|\.elementor-element|\.elementor-section|\.elementor-column|\.elementor-widget-wrap|\.elementor-widget-container|\.e-con|\.e-con-inner|\.e-child|\.e-parent|\.elementor \*|\.elementor-element \*|\.elementor-widget-container \*)$/i';
		if ( preg_match_all( '/([^{}@]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $rule ) {
				$decl = strtolower( $rule[2] );
				if ( ! preg_match( '/will-change\s*:\s*[^;]*(transform|filter|perspective)|(?<![-\w])transform\s*:\s*(?!none)[a-z]|(?<![-\w])filter\s*:\s*(?!none)[a-z]|backdrop-filter\s*:\s*(?!none)[a-z]|perspective\s*:\s*\d|contain\s*:\s*(paint|layout|strict|content)/', $decl ) ) {
					continue;
				}
				foreach ( explode( ',', $rule[1] ) as $sel ) {
					$sel = trim( preg_replace( '/\s+/', ' ', $sel ) );
					if ( preg_match( $generic, $sel ) ) {
						$out[] = $sel . ' { ' . trim( preg_replace( '/\s+/', ' ', $rule[2] ) ) . ' }';
						break;
					}
				}
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 5 );
	}

	/**
	 * Librerías cargadas más de una vez (misma librería desde direcciones distintas, por ejemplo dos versiones).
	 *
	 * @param array $js  Scripts.
	 * @param array $css Hojas de estilo.
	 * @return array nombre => direcciones.
	 */
	public static function dup_libs( $js, $css ) {
		$known = '/(jquery|jquery-migrate|lenis|gsap|scrolltrigger|swiper|slick|owl\.carousel|aos|lottie|font-?awesome|all|fontawesome|animate|bootstrap|isotope|imagesloaded|magnific-popup|fancybox|lightbox|three|anime|splide|glide|typed|vue|react|react-dom|lodash|moment|chart|select2|waypoints|jarallax|rellax|parallax|locomotive-scroll)$/i';
		$groups = array();
		foreach ( array_merge( (array) $js, (array) $css ) as $u ) {
			$path = (string) wp_parse_url( $u, PHP_URL_PATH );
			$base = strtolower( basename( $path ) );
			$ext  = pathinfo( $base, PATHINFO_EXTENSION );
			$name = preg_replace( '/(\.min)?\.(js|css)$/', '', $base );
			$name = preg_replace( '/[-.@]?v?\d+(\.\d+)+$/', '', $name );
			if ( 'all' === $name ) {
				// Font Awesome se llama "all.min.css": se identifica por la carpeta.
				$name = false !== stripos( $path, 'font-awesome' ) || false !== stripos( $path, 'fontawesome' ) ? 'font-awesome' : '';
			}
			if ( '' === $name || ! preg_match( $known, $name ) ) {
				continue;
			}
			$groups[ $name . '.' . $ext ][ strtok( $u, '?' ) ] = true;
		}
		$out = array();
		foreach ( $groups as $name => $urls ) {
			if ( count( $urls ) > 1 ) {
				$out[ $name ] = array_keys( $urls );
			}
		}
		return $out;
	}

	/**
	 * Cuántos nodos de empresa (Organization, LocalBusiness…) con nombre hay en un bloque.
	 *
	 * @param mixed $decoded JSON-LD decodificado.
	 * @return int
	 */
	public static function count_org_nodes( $decoded ) {
		$nodes = array();
		if ( isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ) {
			$nodes = $decoded['@graph'];
		} elseif ( isset( $decoded['@type'] ) ) {
			$nodes = array( $decoded );
		} elseif ( is_array( $decoded ) && isset( $decoded[0] ) ) {
			$nodes = $decoded;
		}
		$n = 0;
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) || empty( $node['@type'] ) || empty( $node['name'] ) ) {
				continue;
			}
			foreach ( (array) $node['@type'] as $t ) {
				if ( is_string( $t ) && preg_match( '/^(Organization|LocalBusiness|Corporation|ProfessionalService|[A-Z][A-Za-z]*(Business|Agency|Store|Office))$/', $t ) ) {
					$n++;
					break;
				}
			}
		}
		return $n;
	}

	/**
	 * ¿El title repite partes? ("Marca | Servicio | Marca | Serv…").
	 *
	 * @param string $title Title.
	 * @return bool
	 */
	public static function title_repeats( $title ) {
		$parts = array_values( array_filter( array_map( 'trim', preg_split( '/\s[|\-–—·:]\s/u', (string) $title ) ) ) );
		$seen  = array();
		foreach ( $parts as $p ) {
			$k = mb_strtolower( $p );
			foreach ( $seen as $s ) {
				if ( $k === $s || ( mb_strlen( $k ) >= 4 && 0 === mb_strpos( $s, $k ) ) ) {
					return true;
				}
			}
			$seen[] = $k;
		}
		return false;
	}

	/**
	 * Recorre el JSON-LD juntando tipos y URLs de imágenes.
	 *
	 * @param mixed $node  Nodo.
	 * @param array $types Tipos (por referencia).
	 * @param array $urls  URLs (por referencia).
	 * @param int   $depth Profundidad.
	 */
	private static function walk_jsonld( $node, &$types, &$urls, $depth = 0 ) {
		if ( $depth > 12 || ! is_array( $node ) ) {
			return;
		}
		foreach ( $node as $key => $value ) {
			if ( '@type' === $key ) {
				foreach ( (array) $value as $t ) {
					if ( is_string( $t ) ) {
						$types[] = $t;
					}
				}
			} elseif ( in_array( $key, array( 'logo', 'image', 'thumbnailUrl' ), true ) ) {
				foreach ( (array) $value as $v ) {
					if ( is_string( $v ) && preg_match( '#^https?://#', $v ) ) {
						$urls[] = $v;
					} elseif ( is_array( $v ) && isset( $v['url'] ) && is_string( $v['url'] ) ) {
						$urls[] = $v['url'];
					}
				}
				if ( is_array( $value ) && isset( $value['url'] ) && is_string( $value['url'] ) ) {
					$urls[] = $value['url'];
				}
			}
			if ( is_array( $value ) ) {
				self::walk_jsonld( $value, $types, $urls, $depth + 1 );
			}
		}
	}

	/**
	 * Familias y cantidad de pesos en una URL de Google Fonts.
	 *
	 * @param string $href URL.
	 * @return array familia => cantidad de variantes.
	 */
	public static function parse_google_families( $href ) {
		$out   = array();
		$href  = html_entity_decode( $href, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 );
		$query = wp_parse_url( $href, PHP_URL_QUERY );
		if ( ! $query ) {
			return $out;
		}
		// css2 usa varios "family=" en la misma query.
		foreach ( explode( '&', $query ) as $pair ) {
			if ( 0 !== strpos( $pair, 'family=' ) ) {
				continue;
			}
			$value = urldecode( substr( $pair, 7 ) );
			foreach ( explode( '|', $value ) as $fam ) {
				$parts = explode( ':', $fam, 2 );
				$name  = trim( str_replace( '+', ' ', $parts[0] ) );
				if ( '' === $name ) {
					continue;
				}
				$count = 1;
				if ( isset( $parts[1] ) ) {
					$spec = $parts[1];
					if ( false !== strpos( $spec, '@' ) ) {
						$spec = substr( $spec, strpos( $spec, '@' ) + 1 );
						// Cada tupla separada por ";" es un archivo (un rango variable "300..800" es uno solo).
						$count = count( explode( ';', $spec ) );
					} else {
						$count = count( explode( ',', $spec ) );
					}
				}
				$out[ $name ] = $count;
			}
		}
		return $out;
	}

	/**
	 * ¿Dos hosts son del mismo sitio (www / subdominio)?
	 *
	 * @param string $a Host A.
	 * @param string $b Host B.
	 * @return bool
	 */
	private static function same_site( $a, $b ) {
		$a = preg_replace( '/^www\./', '', strtolower( $a ) );
		$b = preg_replace( '/^www\./', '', strtolower( $b ) );
		return $a === $b;
	}
}
