<?php
/**
 * Análisis de páginas internas y sugerencias de title / meta description.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Pages {

	const OPTION = 'opro_pages_report';
	const LIMIT  = 20;

	/**
	 * Informe guardado.
	 *
	 * @return array
	 */
	public static function saved() {
		$v = get_option( self::OPTION, array() );
		return ( is_array( $v ) && isset( $v['pages'] ) ) ? $v : array(
			'time'  => 0,
			'pages' => array(),
		);
	}

	/**
	 * Páginas a analizar: home, páginas publicadas y entradas recientes.
	 *
	 * @return array Lista de [ id, url, title ].
	 */
	public static function targets() {
		$out   = array();
		$cached = get_transient( 'opro_pages_targets' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$front = ( 'page' === get_option( 'show_on_front' ) ) ? (int) get_option( 'page_on_front' ) : 0;
		$seen  = array();

		$out[]  = array(
			'id'    => $front ? $front : 0,
			'url'   => home_url( '/' ),
			'title' => __( 'Página de inicio', 'optimizador-pro' ),
		);
		$seen[] = $front;

		$pages = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'numberposts'      => self::LIMIT - 6,
				'orderby'          => 'menu_order title',
				'order'            => 'ASC',
				'has_password'     => false,
				'suppress_filters' => false,
			)
		);
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'numberposts'      => 5,
				'has_password'     => false,
				'suppress_filters' => false,
			)
		);
		foreach ( array_merge( $pages, $posts ) as $p ) {
			if ( in_array( (int) $p->ID, $seen, true ) || count( $out ) >= self::LIMIT ) {
				continue;
			}
			$seen[] = (int) $p->ID;
			$out[]  = array(
				'id'    => (int) $p->ID,
				'url'   => get_permalink( $p ),
				'title' => wp_strip_all_tags( get_the_title( $p ) ),
			);
		}
		set_transient( 'opro_pages_targets', $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Borra el informe anterior (al iniciar un nuevo análisis).
	 */
	public static function reset() {
		delete_transient( 'opro_pages_targets' );
		update_option(
			self::OPTION,
			array(
				'time'  => time(),
				'pages' => array(),
			),
			false
		);
	}

	/**
	 * Analiza una página y guarda el resultado.
	 *
	 * @param int $id ID de la página (0 = home sin página estática).
	 * @return array|WP_Error
	 */
	public static function analyze( $id ) {
		$id    = (int) $id;
		$url   = '';
		$label = '';
		foreach ( self::targets() as $t ) {
			if ( (int) $t['id'] === $id ) {
				$url   = $t['url'];
				$label = $t['title'];
				break;
			}
		}
		if ( ! $url ) {
			return new WP_Error( 'opro_page', __( 'Página no encontrada.', 'optimizador-pro' ) );
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( $host !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return new WP_Error( 'opro_page', __( 'Solo se analizan URLs del propio sitio.', 'optimizador-pro' ) );
		}
		$args  = array(
			'timeout'     => 20,
			'redirection' => 3,
			'user-agent'  => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36 OptimizadorPro/' . OPRO_VERSION,
			'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
		);
		$start = microtime( true );
		$res   = wp_safe_remote_get( $url, $args );
		$ms    = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( ! is_wp_error( $res ) && $ms > 1000 ) {
			// Posible caché fría (por ejemplo, recién purgada): medir de nuevo.
			$start = microtime( true );
			$res2  = wp_safe_remote_get( $url, $args );
			$ms2   = (int) round( ( microtime( true ) - $start ) * 1000 );
			if ( ! is_wp_error( $res2 ) ) {
				$res = $res2;
				$ms  = $ms2;
			}
		}

		$result = array(
			'id'          => $id,
			'url'         => $url,
			'label'       => $label,
			'code'        => 0,
			'ms'          => $ms,
			'issues'      => array(),
			'good'        => array(),
			'title'       => '',
			'meta_desc'   => '',
			'h1'          => array(),
			'suggest'     => array(
				'title' => '',
				'desc'  => '',
			),
			'edit'        => $id ? get_edit_post_link( $id, 'raw' ) : '',
			'is_home'     => untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) ),
		);

		if ( is_wp_error( $res ) ) {
			$result['issues'][] = array(
				'sev'  => 'alto',
				'text' => __( 'No se pudo cargar la página desde el servidor: ', 'optimizador-pro' ) . $res->get_error_message(),
				'key'  => 'fetch',
			);
			self::store( $result );
			return $result;
		}

		$result['code'] = (int) wp_remote_retrieve_response_code( $res );
		$html           = (string) wp_remote_retrieve_body( $res );
		if ( 200 !== $result['code'] ) {
			$result['issues'][] = array(
				'sev'  => 'critico',
				/* translators: %d: code */
				'text' => sprintf( __( 'La página responde con código %d.', 'optimizador-pro' ), $result['code'] ),
				'key'  => 'code',
			);
			self::store( $result );
			return $result;
		}

		$a                   = OPRO_HTML_Analyzer::analyze( $html, $url );
		$result['title']     = $a['title'];
		$result['meta_desc'] = (string) $a['meta_desc'];
		$result['h1']        = $a['h1'];

		self::evaluate( $a, $result );
		$result['suggest'] = self::suggest( $a, $html, $id, $url );
		self::store( $result );
		return $result;
	}

	/**
	 * Reglas por página.
	 *
	 * @param array $a      Análisis HTML.
	 * @param array $result Resultado (por referencia).
	 */
	private static function evaluate( $a, &$result ) {
		$add  = function ( $sev, $text, $key = '' ) use ( &$result ) {
			$result['issues'][] = array(
				'sev'  => $sev,
				'text' => $text,
				'key'  => $key,
			);
		};
		$good = function ( $text ) use ( &$result ) {
			$result['good'][] = $text;
		};

		if ( preg_match( '/noindex|\bnone\b/', $a['meta_robots'] ) ) {
			$add( 'alto', __( 'Tiene "noindex": Google no la va a indexar. Si es una página importante, quitalo en el plugin de SEO.', 'optimizador-pro' ), 'noindex' );
		}

		$tl = mb_strlen( $a['title'] );
		if ( 0 === $tl ) {
			$add( 'alto', __( 'No tiene title.', 'optimizador-pro' ), 'no_title' );
		} elseif ( $tl > 65 ) {
			/* translators: %d: length */
			$add( 'medio', sprintf( __( 'Title demasiado largo (%d caracteres; Google muestra unos 60).', 'optimizador-pro' ), $tl ), 'title_long' );
		} elseif ( $tl < 25 ) {
			/* translators: %d: length */
			$add( 'medio', sprintf( __( 'Title demasiado corto (%d caracteres): agregá el servicio o la ubicación.', 'optimizador-pro' ), $tl ), 'title_short' );
		} else {
			$good( __( 'Title con buen largo', 'optimizador-pro' ) );
		}

		if ( '' === (string) $a['meta_desc'] ) {
			$add( 'alto', __( 'No tiene meta description.', 'optimizador-pro' ), 'no_desc' );
		} else {
			$dl = mb_strlen( $a['meta_desc'] );
			if ( $dl < 70 || $dl > 165 ) {
				/* translators: %d: length */
				$add( 'bajo', sprintf( __( 'Meta description de %d caracteres (ideal: 140–155).', 'optimizador-pro' ), $dl ), 'desc_len' );
			} else {
				$good( __( 'Meta description correcta', 'optimizador-pro' ) );
			}
		}

		$h1 = $a['headings']['h1'];
		if ( 0 === $h1 ) {
			$add( 'alto', __( 'No tiene H1: en Elementor, cambiá el título principal a etiqueta H1.', 'optimizador-pro' ), 'no_h1' );
		} elseif ( $h1 > 1 ) {
			/* translators: %d: count */
			$add( 'medio', sprintf( __( 'Tiene %d H1: dejá uno solo.', 'optimizador-pro' ), $h1 ), 'multi_h1' );
		} else {
			$good( __( 'Un único H1', 'optimizador-pro' ) );
		}

		if ( $a['empty_headings'] > 0 ) {
			/* translators: %d: count */
			$add( 'bajo', sprintf( __( '%d encabezados vacíos.', 'optimizador-pro' ), $a['empty_headings'] ), 'empty_h' );
		}
		if ( '' === $a['canonical'] ) {
			$add( 'medio', __( 'Sin URL canónica.', 'optimizador-pro' ), 'canonical' );
		}
		if ( $a['jsonld_dupes'] > 0 ) {
			$add( 'medio', __( 'Schema (JSON-LD) duplicado.', 'optimizador-pro' ), 'schema_dupe' );
		}
		if ( $a['img_placeholders'] ) {
			/* translators: %d: count */
			$add( 'medio', sprintf( _n( '%d imagen de relleno (placeholder).', '%d imágenes de relleno (placeholder).', count( $a['img_placeholders'] ), 'optimizador-pro' ), count( $a['img_placeholders'] ) ), 'placeholders' );
		}
		if ( $a['img_no_alt'] > 3 ) {
			/* translators: %d: count */
			$add( 'bajo', sprintf( __( '%d imágenes sin texto alternativo.', 'optimizador-pro' ), $a['img_no_alt'] ), 'alt' );
		}
		if ( $a['img_no_dims'] > 5 ) {
			/* translators: %d: count */
			$add( 'bajo', sprintf( __( '%d imágenes sin ancho/alto (saltos de diseño).', 'optimizador-pro' ), $a['img_no_dims'] ), 'dims' );
		}
		if ( $a['first_img_lazy'] ) {
			$add( 'medio', __( 'La primera imagen tiene lazy load (si se ve sin hacer scroll, retrasa el LCP).', 'optimizador-pro' ), 'lazy' );
		}
		if ( $a['animations'] > 5 ) {
			/* translators: %d: count */
			$add( 'medio', sprintf( __( '%d animaciones de entrada.', 'optimizador-pro' ), $a['animations'] ), 'anim' );
		}
		if ( $a['html_kb'] > 400 ) {
			/* translators: %d: kb */
			$add( 'medio', sprintf( __( 'HTML de %d KB (muy pesado).', 'optimizador-pro' ), $a['html_kb'] ), 'html' );
		}
		if ( $a['dom_nodes'] > 1500 ) {
			/* translators: %d: nodes */
			$add( 'bajo', sprintf( __( '%d elementos DOM (recomendado < 1500).', 'optimizador-pro' ), $a['dom_nodes'] ), 'dom' );
		}
		if ( $result['ms'] > 1000 ) {
			/* translators: %d: ms */
			$add( 'alto', sprintf( __( 'Respuesta lenta del servidor: %d ms (¿la caché de página está activa?).', 'optimizador-pro' ), $result['ms'] ), 'slow' );
		}
	}

	/**
	 * Sugerencias de title y meta description.
	 *
	 * @param array  $a    Análisis.
	 * @param string $html HTML.
	 * @param int    $id   ID.
	 * @param string $url  URL.
	 * @return array
	 */
	public static function suggest( $a, $html, $id, $url ) {
		$schema  = OPRO_Settings::get( 'schema' );
		$brand   = self::clean( $schema['name'] ? $schema['name'] : get_bloginfo( 'name' ) );
		$tagline = self::clean( $schema['description'] ? $schema['description'] : get_bloginfo( 'description' ) );
		$generic = array( 'just another wordpress site', 'otro sitio realizado con wordpress', 'otro sitio de wordpress', mb_strtolower( __( 'Just another WordPress site' ) ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		if ( in_array( mb_strtolower( $tagline ), $generic, true ) ) {
			$tagline = '';
		}
		$is_home = untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) );
		$lang_es = '' === $a['lang'] || 0 === stripos( $a['lang'], 'es' );
		$is_post = $id && function_exists( 'get_post_type' ) && 'post' === get_post_type( $id );

		$h1   = isset( $a['h1'][0] ) ? self::clean( $a['h1'][0] ) : '';
		$name = $id ? self::clean( get_the_title( $id ) ) : '';
		$has  = function ( $hay, $needle ) {
			return '' !== $needle && false !== mb_stripos( $hay, $needle );
		};

		// Title.
		if ( $is_home ) {
			$core = $tagline ? self::first_clause( $tagline ) : $h1;
			if ( '' === $core || ( '' !== $brand && 0 === mb_stripos( $core, $brand ) ) ) {
				$core = ( $h1 && ! $has( $h1, $brand ) ) ? $h1 : $core;
			}
			$title = implode( ' | ', array_filter( array( $brand, $core ), 'strlen' ) );
			if ( $schema['locality'] && $lang_es && ! $has( $title, $schema['locality'] ) ) {
				/* translators: 1: title, 2: city */
				$with_loc = sprintf( __( '%1$s en %2$s', 'optimizador-pro' ), $title, self::clean( $schema['locality'] ) );
				if ( mb_strlen( $with_loc ) <= 60 ) {
					$title = $with_loc;
				}
			}
			$title = self::fit( $title, 60 );
		} else {
			$core  = ( $h1 && mb_strlen( $h1 ) >= 3 && mb_strlen( $h1 ) <= 70 ) ? $h1 : $name;
			$core  = self::first_clause( $core );
			$room  = '' !== $brand ? 60 - mb_strlen( ' | ' . $brand ) : 60;
			$title = self::fit( $core, max( 20, $room ) );
			if ( '' === $title ) {
				$title = $name ? self::fit( $name, 60 ) : $brand;
			}
			if ( '' !== $brand && $title !== $brand && mb_strlen( $title . ' | ' . $brand ) <= 62 && ! $has( $title, $brand ) ) {
				$title .= ' | ' . $brand;
			}
		}

		// Meta description: primer párrafo útil del contenido principal.
		$join = function ( $x, $y ) {
			$x = rtrim( (string) $x );
			if ( '' === $x ) {
				return $y;
			}
			return ( preg_match( '/[.!?…]$/u', $x ) ? $x : $x . '.' ) . ' ' . $y;
		};
		$desc = self::first_paragraph( $html );
		if ( '' === $desc ) {
			$parts = $is_home ? array_filter( array( $tagline ? $tagline : $h1 ) ) : array_filter( array( $h1 ? $h1 : $name, $tagline ) );
			$desc  = array_reduce( $parts, $join, '' );
		}
		$desc = self::fit_sentence( $desc, 155 );
		if ( mb_strlen( $desc ) < 110 && $lang_es && ! $is_post ) {
			$desc = self::fit_sentence( $join( $desc, __( 'Contactanos y conocé cómo podemos ayudarte.', 'optimizador-pro' ) ), 160 );
		}

		return array(
			'title' => $title,
			'desc'  => $desc,
		);
	}

	/**
	 * Primer párrafo con contenido (fuera de header, footer y nav).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function first_paragraph( $html ) {
		if ( '' === $html || ! class_exists( 'DOMDocument' ) ) {
			return '';
		}
		$prev = libxml_use_internal_errors( true );
		$dom  = new DOMDocument();
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$xp    = new DOMXPath( $dom );
		$excl    = 'not(ancestor::header) and not(ancestor::footer) and not(ancestor::nav) and not(ancestor::aside) and not(ancestor::form)'
			. ' and not(ancestor::*[contains(@class,"elementor-location-header") or contains(@class,"elementor-location-footer") or contains(@class,"elementor-location-popup") or @data-elementor-type="popup"])';
		$queries = array(
			'//*[self::main or self::article or contains(@class,"entry-content") or @data-elementor-type="wp-page" or @data-elementor-type="wp-post" or @data-elementor-type="single-post" or @data-elementor-type="single-page"]//p[' . $excl . ']',
			'//p[' . $excl . ']',
		);
		foreach ( $queries as $query ) {
			$nodes = $xp->query( $query );
			if ( ! $nodes ) {
				continue;
			}
			foreach ( $nodes as $p ) {
				$text = self::clean( $p->textContent );
				if ( mb_strlen( $text ) >= 70 && ! preg_match( '/cookie|©|copyright|todos los derechos|newsletter|suscrib/iu', $text ) ) {
					return $text;
				}
			}
		}
		return '';
	}

	/**
	 * Texto limpio de una línea.
	 *
	 * @param string $t Texto.
	 * @return string
	 */
	private static function clean( $t ) {
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( (string) $t, ENT_QUOTES, 'UTF-8' ) ) ) );
	}

	/**
	 * Primera cláusula (antes de un punto o dos puntos), si queda algo razonable.
	 *
	 * @param string $t Texto.
	 * @return string
	 */
	private static function first_clause( $t ) {
		$parts = preg_split( '/(?<=[\.\!\?:])\s/u', $t, 2 );
		$first = trim( $parts[0], " .:" );
		return mb_strlen( $first ) >= 10 ? $first : trim( $t, ' .' );
	}

	/**
	 * Recorta en un límite de palabra.
	 *
	 * @param string $t   Texto.
	 * @param int    $max Máximo.
	 * @return string
	 */
	private static function fit( $t, $max ) {
		if ( mb_strlen( $t ) <= $max ) {
			return $t;
		}
		$cut = mb_substr( $t, 0, $max );
		$sp  = mb_strrpos( $cut, ' ' );
		if ( false !== $sp && $sp > $max * 0.6 ) {
			$cut = mb_substr( $cut, 0, $sp );
		}
		return (string) preg_replace( '/[\s,;:|\-–—]+$/u', '', $cut );
	}

	/**
	 * Recorta preferentemente al final de una oración.
	 *
	 * @param string $t   Texto.
	 * @param int    $max Máximo.
	 * @return string
	 */
	private static function fit_sentence( $t, $max ) {
		if ( mb_strlen( $t ) <= $max ) {
			return $t;
		}
		$cut = mb_substr( $t, 0, $max );
		$end = max( (int) mb_strrpos( $cut, '. ' ), (int) mb_strrpos( $cut, '! ' ), (int) mb_strrpos( $cut, '? ' ) );
		if ( $end > $max * 0.55 ) {
			return mb_substr( $cut, 0, $end + 1 );
		}
		return self::fit( $t, $max - 1 ) . '…';
	}

	/**
	 * Refleja en el informe un title o una description aplicados.
	 *
	 * @param int    $post_id ID (0 = home).
	 * @param string $field   title|desc.
	 * @param string $value   Valor.
	 */
	public static function mark_applied( $post_id, $field, $value ) {
		$saved = self::saved();
		foreach ( $saved['pages'] as $k => $p ) {
			if ( (int) $p['id'] !== (int) $post_id ) {
				continue;
			}
			$saved['pages'][ $k ]['applied'][ $field ] = $value;
		}
		update_option( self::OPTION, $saved, false );
	}

	/**
	 * Quita la marca de "aplicado" (al deshacer).
	 *
	 * @param int    $post_id ID.
	 * @param string $field   title|desc.
	 */
	public static function unmark_applied( $post_id, $field ) {
		$saved = self::saved();
		foreach ( $saved['pages'] as $k => $p ) {
			if ( (int) $p['id'] === (int) $post_id ) {
				unset( $saved['pages'][ $k ]['applied'][ $field ] );
			}
		}
		update_option( self::OPTION, $saved, false );
	}

	/**
	 * Guarda el resultado de una página.
	 *
	 * @param array $result Resultado.
	 */
	private static function store( $result ) {
		$saved                              = self::saved();
		$saved['pages'][ (string) $result['id'] ] = $result;
		$saved['time']                      = time();
		update_option( self::OPTION, $saved, false );
	}

	/**
	 * Resumen de problemas repetidos entre páginas (para el plan de acción).
	 *
	 * @return array clave => [ 'count' => n, 'pages' => [ etiquetas ] ]
	 */
	public static function summary() {
		$saved = self::saved();
		$out   = array();
		foreach ( $saved['pages'] as $p ) {
			if ( ! empty( $p['is_home'] ) ) {
				continue; // La home ya está cubierta por la auditoría general.
			}
			foreach ( $p['issues'] as $i ) {
				$key = isset( $i['key'] ) ? $i['key'] : '';
				if ( '' === $key ) {
					continue;
				}
				if ( ! isset( $out[ $key ] ) ) {
					$out[ $key ] = array(
						'count' => 0,
						'pages' => array(),
						'sev'   => $i['sev'],
					);
				}
				$out[ $key ]['count']++;
				$out[ $key ]['pages'][] = $p['label'];
			}
		}
		return $out;
	}
}
