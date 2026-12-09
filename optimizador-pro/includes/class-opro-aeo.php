<?php
/**
 * AEO (Answer Engine Optimization, v2.2): que Google (fragmentos y AI Overviews), ChatGPT, Perplexity
 * y los asistentes de voz puedan tomar las respuestas del sitio y citarlo.
 * Revisa cada página, guarda preguntas frecuentes por página (visibles + FAQPage) y propone textos con IA.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AEO.
 */
class OPRO_AEO {

	const META   = '_opro_faq';
	const REPORT = 'opro_aeo_report';
	const MAX_Q  = 10;

	/**
	 * Ganchos del sitio público.
	 */
	public static function init() {
		add_shortcode( 'opro_faq', array( __CLASS__, 'shortcode' ) );
		// v2.8.1: las preguntas ya no se agregan solas al final de la página. Quedan en el schema FAQPage
		// y se muestran solo donde se ponga el atajo [opro_faq]. Para volver a mostrarlas al final:
		// add_filter( 'opro_faq_auto_append', '__return_true' );
		if ( apply_filters( 'opro_faq_auto_append', false ) ) {
			add_filter( 'the_content', array( __CLASS__, 'append_faq' ), 20 );
		}
		if ( ! OPRO_Settings::on( 'schema' ) ) {
			// Sin el schema del plugin igual se publica el FAQPage de las preguntas cargadas acá.
			add_action( 'wp_head', array( __CLASS__, 'print_faq_alone' ), 6 );
		}
	}

	/* ---------------------------------------------------------------------
	 * Preguntas frecuentes por página.
	 * ------------------------------------------------------------------- */

	/**
	 * Preguntas guardadas.
	 *
	 * @param int $id Página.
	 * @return array [ [ q, a ], ... ]
	 */
	public static function faq( $id ) {
		$f   = get_post_meta( (int) $id, self::META, true );
		$out = array();
		foreach ( is_array( $f ) ? $f : array() as $r ) {
			if ( is_array( $r ) && ! empty( $r['q'] ) && ! empty( $r['a'] ) ) {
				$out[] = array(
					'q' => (string) $r['q'],
					'a' => (string) $r['a'],
				);
			}
		}
		return $out;
	}

	/**
	 * Limpia una lista de preguntas.
	 *
	 * @param array $items Filas con q y a.
	 * @return array
	 */
	public static function clean( $items ) {
		$out = array();
		foreach ( (array) $items as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$q = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) ( $r['q'] ?? '' ) ) ) );
			$a = trim( wp_kses( (string) ( $r['a'] ?? '' ), array( 'a' => array( 'href' => true ), 'strong' => array(), 'em' => array(), 'br' => array() ) ) );
			if ( mb_strlen( $q ) < 5 || mb_strlen( wp_strip_all_tags( $a ) ) < 10 ) {
				continue;
			}
			$out[] = array(
				'q' => mb_substr( $q, 0, 200 ),
				'a' => mb_substr( $a, 0, 1200 ),
			);
			if ( count( $out ) >= self::MAX_Q ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Guarda las preguntas de una página (con registro para deshacer).
	 *
	 * @param int   $id    Página.
	 * @param array $items Preguntas.
	 * @return int|WP_Error Cantidad guardada.
	 */
	public static function save_faq( $id, $items ) {
		$p = get_post( (int) $id );
		if ( ! $p || ! current_user_can( 'edit_post', $p->ID ) ) {
			return new WP_Error( 'opro', __( 'No se encontró la página.', 'optimizador-pro' ) );
		}
		$items = self::clean( $items );
		$old   = metadata_exists( 'post', $p->ID, self::META ) ? get_post_meta( $p->ID, self::META, true ) : OPRO_Changes::MISSING;
		if ( $items ) {
			update_post_meta( $p->ID, self::META, $items );
		} else {
			delete_post_meta( $p->ID, self::META );
		}
		$row = array(
			'post_id' => $p->ID,
			'key'     => self::META,
			'old'     => $old,
		);
		if ( $items ) {
			$row['new'] = $items;
		}
		OPRO_Changes::record(
			/* translators: 1: n, 2: page */
			sprintf( __( 'Preguntas frecuentes: %1$d en "%2$s"', 'optimizador-pro' ), count( $items ), get_the_title( $p ) ),
			'postmeta',
			array( $row ),
			wp_list_pluck( $items, 'q' )
		);
		self::audit_one( $p->ID );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return count( $items );
	}

	/**
	 * ¿Las preguntas se muestran con el atajo [opro_faq] en vez de al final?
	 *
	 * @param WP_Post $p Página.
	 * @return bool
	 */
	private static function uses_shortcode( $p ) {
		if ( has_shortcode( $p->post_content, 'opro_faq' ) ) {
			return true;
		}
		$el = (string) get_post_meta( $p->ID, '_elementor_data', true );
		return '' !== $el && false !== strpos( $el, '[opro_faq' );
	}

	/**
	 * HTML visible de las preguntas (Google exige que lo marcado se vea en la página).
	 *
	 * @param array $faq Preguntas.
	 * @return string
	 */
	public static function faq_html( $faq ) {
		if ( ! $faq ) {
			return '';
		}
		$h = '<section class="opro-faq" aria-label="' . esc_attr__( 'Preguntas frecuentes', 'optimizador-pro' ) . '"><h2 class="opro-faq-title">' . esc_html__( 'Preguntas frecuentes', 'optimizador-pro' ) . '</h2>';
		foreach ( $faq as $r ) {
			$h .= '<details class="opro-faq-item"><summary class="opro-faq-q">' . esc_html( $r['q'] ) . '</summary><div class="opro-faq-a">' . wpautop( wp_kses_post( $r['a'] ) ) . '</div></details>';
		}
		$h .= '</section>';
		$h .= '<style>.opro-faq{margin:2em 0}.opro-faq-item{border-bottom:1px solid rgba(0,0,0,.12);padding:.8em 0}.opro-faq-q{cursor:pointer;font-weight:600}.opro-faq-a{margin-top:.5em}</style>';
		return $h;
	}

	/**
	 * Atajo [opro_faq] (para ubicarlas donde quieras, por ejemplo en un widget de Elementor).
	 *
	 * @return string
	 */
	public static function shortcode() {
		$id = get_the_ID() ? get_the_ID() : get_queried_object_id();
		return $id ? self::faq_html( self::faq( $id ) ) : '';
	}

	/**
	 * Agrega las preguntas al final del contenido de la página.
	 *
	 * @param string $content Contenido.
	 * @return string
	 */
	public static function append_faq( $content ) {
		static $done = false;
		// Sin exigir in_the_loop(): el widget "Contenido" de Elementor Pro llama al contenido fuera del bucle.
		// Sí se exige que ya haya empezado la página (no en el <head>, donde algunos plugins leen el contenido).
		if ( $done || is_admin() || is_feed() || ! is_singular() || ! did_action( 'wp_head' ) || doing_action( 'wp_head' ) ) {
			return $content;
		}
		$id = get_the_ID();
		if ( ! $id || (int) get_queried_object_id() !== (int) $id || false !== strpos( (string) $content, 'class="opro-faq"' ) ) {
			return $content;
		}
		$p = get_post( $id );
		if ( ! $p || self::uses_shortcode( $p ) || post_password_required( $p ) ) {
			return $content;
		}
		$html = self::faq_html( self::faq( $id ) );
		if ( '' !== $html ) {
			$done = true;
		}
		return $content . $html;
	}

	/**
	 * Nodo FAQPage para el grafo.
	 *
	 * @param int $id Página.
	 * @return array|null
	 */
	public static function faq_node( $id ) {
		$faq = self::faq( $id );
		$p   = get_post( (int) $id );
		if ( ! $faq || ! $p || '' !== $p->post_password || self::has_other_faq_schema( $p ) ) {
			return null;
		}
		$url  = get_permalink( $p );
		$main = array();
		foreach ( $faq as $r ) {
			$main[] = array(
				'@type'          => 'Question',
				'name'           => $r['q'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => trim( wp_strip_all_tags( $r['a'] ) ),
				),
			);
		}
		return array(
			'@type'      => 'FAQPage',
			'@id'        => $url . '#opro-faq',
			'url'        => $url,
			'mainEntity' => $main,
		);
	}

	/**
	 * ¿La página ya tiene un bloque FAQ de Rank Math o Yoast (que publica su propio FAQPage)?
	 *
	 * @param WP_Post $p Página.
	 * @return bool
	 */
	private static function has_other_faq_schema( $p ) {
		if ( false !== strpos( $p->post_content, 'wp:rank-math/faq-block' ) || false !== strpos( $p->post_content, 'wp:yoast/faq-block' ) ) {
			return true;
		}
		// v2.7: acordeón de Elementor con "FAQ Schema" activado, o FAQ del generador de schema de Rank Math.
		$el = (string) get_post_meta( $p->ID, '_elementor_data', true );
		if ( '' !== $el && preg_match( '/"faq_schema"\s*:\s*"yes"/', $el ) ) {
			return true;
		}
		foreach ( (array) get_post_meta( $p->ID ) as $k => $v ) {
			if ( 0 === strpos( (string) $k, 'rank_math_schema_' ) && false !== strpos( (string) ( $v[0] ?? '' ), 'FAQPage' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Especificación "speakable" (qué leer en voz alta: el título y la descripción).
	 *
	 * @return array
	 */
	public static function speakable() {
		return array(
			'@type' => 'SpeakableSpecification',
			'xpath' => array( '/html/head/title', "/html/head/meta[@name='description']/@content" ),
		);
	}

	/**
	 * FAQPage solo (cuando el schema del plugin está apagado o lo maneja un plugin de SEO).
	 */
	public static function print_faq_alone() {
		if ( ! is_singular() ) {
			return;
		}
		$node = self::faq_node( get_queried_object_id() );
		if ( ! $node ) {
			return;
		}
		$node = array( '@context' => 'https://schema.org' ) + $node;
		echo "\n" . '<script type="application/ld+json" class="opro-schema">' . wp_json_encode( $node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON con JSON_HEX_TAG.
	}

	/* ---------------------------------------------------------------------
	 * Lectura del contenido (WordPress clásico, bloques y Elementor).
	 * ------------------------------------------------------------------- */

	/**
	 * Estructura de una página: títulos, párrafos y acordeones.
	 *
	 * @param WP_Post $p Página.
	 * @return array [ heads => [ [ level, text ] ], paras => [ text ], faq => int, text => string ]
	 */
	public static function parse( $p ) {
		$out = array(
			'heads' => array(),
			'paras' => array(),
			'faq'   => 0,
			'text'  => '',
		);
		$el  = get_post_meta( $p->ID, '_elementor_data', true );
		$els = is_string( $el ) && '' !== $el ? json_decode( $el, true ) : ( is_array( $el ) ? $el : null );
		if ( is_array( $els ) && 'builder' === get_post_meta( $p->ID, '_elementor_edit_mode', true ) ) {
			self::walk( $els, $out );
		} else {
			self::html( strip_shortcodes( $p->post_content ), $out );
			if ( preg_match_all( '/wp:(?:rank-math|yoast)\/faq-block|<details/i', $p->post_content, $m ) ) {
				$out['faq'] += count( $m[0] );
			}
		}
		$out['text'] = trim( preg_replace( '/\s+/u', ' ', implode( ' ', $out['paras'] ) ) );
		return $out;
	}

	/**
	 * Recorre los elementos de Elementor.
	 *
	 * @param array $els Elementos.
	 * @param array $out Resultado.
	 */
	private static function walk( $els, &$out ) {
		foreach ( $els as $e ) {
			if ( ! is_array( $e ) ) {
				continue;
			}
			$w = isset( $e['widgetType'] ) ? (string) $e['widgetType'] : '';
			$s = isset( $e['settings'] ) && is_array( $e['settings'] ) ? $e['settings'] : array();
			if ( 'heading' === $w && ! empty( $s['title'] ) ) {
				$tag              = isset( $s['header_size'] ) ? (string) $s['header_size'] : 'h2';
				$out['heads'][]   = array( preg_match( '/^h([1-6])$/', $tag, $m ) ? (int) $m[1] : 0, self::plain( $s['title'] ) );
			} elseif ( in_array( $w, array( 'text-editor', 'theme-post-content' ), true ) && ! empty( $s['editor'] ) ) {
				self::html( (string) $s['editor'], $out );
			} elseif ( in_array( $w, array( 'accordion', 'toggle', 'nested-accordion' ), true ) ) {
				$tabs        = isset( $s['tabs'] ) && is_array( $s['tabs'] ) ? $s['tabs'] : ( isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array() );
				$out['faq'] += count( $tabs );
				foreach ( $tabs as $t ) {
					if ( ! empty( $t['tab_title'] ) ) {
						$out['heads'][] = array( 3, self::plain( $t['tab_title'] ) );
					}
					if ( ! empty( $t['tab_content'] ) ) {
						$out['paras'][] = self::plain( $t['tab_content'] );
					}
				}
			} elseif ( 'icon-box' === $w || 'image-box' === $w ) {
				if ( ! empty( $s['title_text'] ) ) {
					$out['heads'][] = array( 3, self::plain( $s['title_text'] ) );
				}
				if ( ! empty( $s['description_text'] ) ) {
					$out['paras'][] = self::plain( $s['description_text'] );
				}
			}
			if ( ! empty( $e['elements'] ) && is_array( $e['elements'] ) ) {
				self::walk( $e['elements'], $out );
			}
		}
	}

	/**
	 * Extrae títulos y párrafos de HTML.
	 *
	 * @param string $html HTML.
	 * @param array  $out  Resultado.
	 */
	private static function html( $html, &$out ) {
		if ( preg_match_all( '/<h([1-6])[^>]*>(.*?)<\/h\1>/is', $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $h ) {
				$out['heads'][] = array( (int) $h[1], self::plain( $h[2] ) );
			}
		}
		$body = preg_replace( '/<h([1-6])[^>]*>.*?<\/h\1>/is', "\n\n", $html );
		$body = preg_replace( '/<\/(p|div|li|ul|ol|section|blockquote|figure|table|tr)>/i', "\n\n", $body );
		foreach ( preg_split( '/\n\s*\n/', (string) $body ) as $chunk ) {
			$t = self::plain( $chunk );
			if ( mb_strlen( $t ) >= 3 ) {
				$out['paras'][] = $t;
			}
		}
	}

	/**
	 * Texto plano.
	 *
	 * @param string $t Texto.
	 * @return string
	 */
	private static function plain( $t ) {
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $t ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Revisión.
	 * ------------------------------------------------------------------- */

	/**
	 * ¿Es una pregunta?
	 *
	 * @param string $t Texto.
	 * @return bool
	 */
	public static function is_question( $t ) {
		return (bool) preg_match( '/\?\s*$|^¿|^(qu[eé]|c[oó]mo|cu[aá]nto|cu[aá]ndo|d[oó]nde|por qu[eé]|qui[eé]n|cu[aá]l|what|how|why|when|where|who|which)\b/iu', trim( $t ) );
	}

	/**
	 * Revisa una página.
	 *
	 * @param WP_Post $p Página.
	 * @return array [ score, issues, words, faq, qheads, answer ]
	 */
	public static function audit_page( $p ) {
		$d      = self::parse( $p );
		$own    = count( self::faq( $p->ID ) );
		$faq    = $own + $d['faq'];
		if ( (int) get_option( 'page_on_front' ) === (int) $p->ID ) {
			// Preguntas que venían en un código de SEO que se pasó al plugin (se siguen publicando en la home).
			$extra = get_option( 'opro_schema_extra' );
			foreach ( is_array( $extra ) && ! empty( $extra['nodes'] ) ? (array) $extra['nodes'] : array() as $n ) {
				if ( is_array( $n ) && isset( $n['@type'] ) && 'FAQPage' === $n['@type'] && ! empty( $n['mainEntity'] ) ) {
					$faq += count( (array) $n['mainEntity'] );
				}
			}
		}
		$words  = $d['text'] ? count( preg_split( '/\s+/u', $d['text'] ) ) : 0;
		$qheads = 0;
		foreach ( $d['heads'] as $h ) {
			if ( $h[0] >= 2 && self::is_question( $h[1] ) ) {
				$qheads++;
			}
		}
		// Respuesta directa: el primer párrafo de verdad (no un botón ni un "Leer más").
		$first = '';
		foreach ( $d['paras'] as $t ) {
			if ( mb_strlen( $t ) >= 25 ) {
				$first = $t;
				break;
			}
		}
		$len    = mb_strlen( $first );
		$desc   = trim( (string) get_post_meta( $p->ID, '_opro_desc', true ) . (string) get_post_meta( $p->ID, 'rank_math_description', true ) . (string) get_post_meta( $p->ID, '_yoast_wpseo_metadesc', true ) . $p->post_excerpt );
		$age    = time() - (int) get_post_modified_time( 'U', true, $p );
		$schema = OPRO_Settings::on( 'schema' ) || OPRO_SEO_GEO::seo_plugin_active();

		$score  = 0;
		$issues = array();
		$checks = array(
			array( 20, $len >= 40 && $len <= 320, __( 'Falta una respuesta directa al principio (2 o 3 frases que digan qué es, para quién y dónde).', 'optimizador-pro' ) ),
			array( 25, $faq >= 3, $faq ? __( 'Tiene pocas preguntas frecuentes (conviene 4 a 6).', 'optimizador-pro' ) : __( 'No tiene preguntas frecuentes.', 'optimizador-pro' ) ),
			array( 15, $qheads >= 1 || $faq >= 3, __( 'Ningún título está escrito como pregunta (por ejemplo "¿Cuánto cuesta…?").', 'optimizador-pro' ) ),
			array( 15, $words >= 300, __( 'Tiene poco texto: los buscadores con IA casi no citan páginas de menos de 300 palabras.', 'optimizador-pro' ) ),
			array( 10, '' !== $desc, __( 'No tiene descripción propia.', 'optimizador-pro' ) ),
			array( 10, $age < YEAR_IN_SECONDS, __( 'No se actualiza hace más de un año.', 'optimizador-pro' ) ),
			array( 5, $schema, __( 'Los datos estructurados están apagados.', 'optimizador-pro' ) ),
		);
		foreach ( $checks as $c ) {
			if ( $c[1] ) {
				$score += $c[0];
			} else {
				$issues[] = $c[2];
			}
		}
		return array(
			'score'  => $score,
			'issues' => $issues,
			'words'  => $words,
			'faq'    => $faq,
			'own'    => $own,
			'qheads' => $qheads,
			'answer' => $len >= 40 && $len <= 320,
		);
	}

	/**
	 * Páginas a revisar: las publicadas e indexables, más las últimas entradas.
	 *
	 * @return WP_Post[]
	 */
	public static function targets() {
		$skip  = array_map( 'intval', array( get_option( 'page_for_posts' ) ) );
		$pages = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'posts_per_page'   => 40,
				'orderby'          => 'menu_order title',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'posts_per_page'   => 20,
				'suppress_filters' => true,
			)
		);
		$junk = array();
		foreach ( OPRO_Assist::junk_pages() as $j ) {
			$junk[ $j->ID ] = 1;
		}
		$out = array();
		foreach ( array_merge( $pages, $posts ) as $p ) {
			if ( in_array( (int) $p->ID, $skip, true ) || isset( $junk[ $p->ID ] ) || ! empty( $p->post_password ) || OPRO_SEO_GEO::noindex( $p->ID ) ) {
				continue;
			}
			$out[] = $p;
		}
		return $out;
	}

	/**
	 * Revisa todo y guarda el informe.
	 *
	 * @return array
	 */
	public static function audit() {
		$rows  = array();
		$front = (int) get_option( 'page_on_front' );
		foreach ( self::targets() as $p ) {
			$r          = self::audit_page( $p );
			$r['id']    = $p->ID;
			$r['title'] = get_the_title( $p );
			$r['type']  = $p->post_type;
			$r['front'] = $front === (int) $p->ID;
			$rows[]     = $r;
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return ( $b['front'] <=> $a['front'] ) ?: ( ( 'page' === $b['type'] ) <=> ( 'page' === $a['type'] ) ) ?: ( $a['score'] <=> $b['score'] );
			}
		);
		$rep = array(
			'time' => time(),
			'avg'  => $rows ? (int) round( array_sum( wp_list_pluck( $rows, 'score' ) ) / count( $rows ) ) : 0,
			'rows' => $rows,
		);
		update_option( self::REPORT, $rep, false );
		return $rep;
	}

	/**
	 * Revisa una sola página y actualiza el informe.
	 *
	 * @param int $id Página.
	 */
	public static function audit_one( $id ) {
		$rep = get_option( self::REPORT );
		$p   = get_post( (int) $id );
		if ( ! is_array( $rep ) || empty( $rep['rows'] ) || ! $p ) {
			return;
		}
		foreach ( $rep['rows'] as $i => $r ) {
			if ( (int) $r['id'] === (int) $id ) {
				$rep['rows'][ $i ] = array_merge( $r, self::audit_page( $p ) );
			}
		}
		$rep['avg'] = (int) round( array_sum( wp_list_pluck( $rep['rows'], 'score' ) ) / count( $rep['rows'] ) );
		update_option( self::REPORT, $rep, false );
	}

	/**
	 * Informe guardado (o uno nuevo si no hay).
	 *
	 * @param bool $fresh Rehacer.
	 * @return array
	 */
	public static function report( $fresh = false ) {
		$rep = get_option( self::REPORT );
		if ( $fresh || ! is_array( $rep ) || empty( $rep['time'] ) ) {
			$rep = self::audit();
		}
		return $rep;
	}

	/* ---------------------------------------------------------------------
	 * IA: propone, nunca publica sola.
	 * ------------------------------------------------------------------- */

	/**
	 * Datos del negocio y texto de la página para darle a la IA.
	 *
	 * @param WP_Post $p Página.
	 * @return string
	 */
	private static function context( $p ) {
		$sch  = OPRO_Settings::get( 'schema' );
		$sch  = is_array( $sch ) ? $sch : array();
		$biz  = ! empty( $sch['name'] ) ? $sch['name'] : get_bloginfo( 'name' );
		$info = array_filter(
			array(
				__( 'Empresa', 'optimizador-pro' ) . ': ' . $biz,
				! empty( $sch['description'] ) ? __( 'Descripción', 'optimizador-pro' ) . ': ' . $sch['description'] : '',
				! empty( $sch['locality'] ) ? __( 'Ciudad', 'optimizador-pro' ) . ': ' . trim( $sch['locality'] . ', ' . ( $sch['region'] ?? '' ) . ' ' . ( $sch['country'] ?? '' ), ' ,' ) : '',
				! empty( $sch['area_served'] ) ? __( 'Zona que atiende', 'optimizador-pro' ) . ': ' . str_replace( "\n", ', ', trim( $sch['area_served'] ) ) : '',
				! empty( $sch['phone'] ) ? __( 'Teléfono', 'optimizador-pro' ) . ': ' . $sch['phone'] : '',
				__( 'Sitio', 'optimizador-pro' ) . ': ' . home_url( '/' ),
			)
		);
		$d     = self::parse( $p );
		$heads = implode( ' | ', wp_list_pluck( array_slice( $d['heads'], 0, 30 ), 1 ) );
		return implode( "\n", $info ) . "\n\n" . __( 'Página', 'optimizador-pro' ) . ': ' . get_the_title( $p ) . ' (' . get_permalink( $p ) . ")\n" . __( 'Títulos', 'optimizador-pro' ) . ': ' . $heads . "\n" . __( 'Texto', 'optimizador-pro' ) . ":\n" . mb_substr( $d['text'], 0, 7000 );
	}

	/**
	 * Pedido completo para preguntas frecuentes (se usa con la API o se copia al chat de Claude).
	 *
	 * @param WP_Post $p Página.
	 * @return string
	 */
	public static function faq_prompt( $p ) {
		$rules = __( 'Sos especialista en AEO (optimización para buscadores con IA y respuestas directas). Con la información de abajo, escribí entre 4 y 6 preguntas frecuentes que haría un cliente real antes de contratar o comprar lo que ofrece esta página, con su respuesta. Reglas: español rioplatense neutro (usá "vos" solo si la página ya lo usa); cada respuesta de 2 a 4 frases, que empiece respondiendo directo y que se entienda sola sin leer la página; usá SOLO datos que estén en el texto o en los datos de la empresa: no inventes precios, plazos, garantías, direcciones, coberturas ni nombres; si un dato no está, respondé de forma general e invitá a consultar; nada de exageraciones ni promesas. Respondé SOLO con un JSON válido, sin texto antes ni después, con este formato: [{"q":"¿…?","a":"…"}]', 'optimizador-pro' );
		$real  = self::search_questions( $p );
		if ( $real ) {
			$rules .= "\n" . __( 'Estas son búsquedas reales de Google que llevan a esta página: usalas como preguntas si tienen sentido.', 'optimizador-pro' ) . ' ' . implode( ' | ', array_slice( $real, 0, 10 ) );
		}
		return $rules . "\n\n---\n" . self::context( $p );
	}

	/**
	 * Pedido completo para el párrafo de respuesta directa.
	 *
	 * @param WP_Post $p Página.
	 * @return string
	 */
	public static function summary_prompt( $p ) {
		return __( 'Escribí el párrafo de "respuesta directa" para poner al principio de esta página, el que un buscador con IA (Google, ChatGPT, Perplexity) tomaría para responder qué es esto y por qué elegir a esta empresa. Reglas: 2 o 3 frases, entre 280 y 450 caracteres; que diga qué se ofrece, para quién y dónde; español rioplatense neutro; SOLO con datos del texto y de la empresa, sin inventar cifras, precios ni premios; sin frases de relleno como "somos líderes". Respondé solo con el párrafo, sin comillas.', 'optimizador-pro' ) . "\n\n---\n" . self::context( $p );
	}

	/**
	 * Costo aproximado de un pedido a la API, en dólares.
	 *
	 * @param string $prompt Pedido.
	 * @param int    $out    Tokens de salida esperados.
	 * @return float
	 */
	public static function cost( $prompt, $out ) {
		$model = OPRO_AI::config()['model'];
		// Precios de lista por millón de tokens (entrada, salida). Aproximados: pueden cambiar.
		$price = array( 1.0, 5.0 );
		if ( false !== strpos( $model, 'sonnet' ) ) {
			$price = array( 3.0, 15.0 );
		} elseif ( false !== strpos( $model, 'opus' ) ) {
			$price = array( 5.0, 25.0 );
		}
		$in = (int) ceil( mb_strlen( $prompt ) / 3.2 ); // En español, unos 3 caracteres por token.
		return ( $in * $price[0] + $out * $price[1] ) / 1000000;
	}

	/**
	 * Propone preguntas frecuentes con IA.
	 *
	 * @param int $id Página.
	 * @return array|WP_Error Preguntas.
	 */
	public static function ai_faq( $id ) {
		$p = get_post( (int) $id );
		if ( ! $p ) {
			return new WP_Error( 'opro', __( 'No se encontró la página.', 'optimizador-pro' ) );
		}
		$r = OPRO_AI::ask(
			array(
				array(
					'type' => 'text',
					'text' => self::faq_prompt( $p ),
				),
			),
			1500
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$list = self::parse_json_faq( $r );
		return $list ? $list : new WP_Error( 'opro', __( 'La IA no devolvió preguntas usables. Probá de nuevo.', 'optimizador-pro' ) );
	}

	/**
	 * Lee las preguntas de una respuesta de IA (JSON, aunque venga con texto alrededor).
	 *
	 * @param string $text Respuesta.
	 * @return array
	 */
	public static function parse_json_faq( $text ) {
		$text = preg_replace( '/^```(?:json)?|```$/m', '', (string) $text );
		$json = preg_match( '/\[[\s\S]*\]/', $text, $m ) ? json_decode( $m[0], true ) : null;
		return self::clean( is_array( $json ) ? $json : array() );
	}

	/**
	 * Propone el párrafo de respuesta directa (para copiar al principio de la página).
	 *
	 * @param int $id Página.
	 * @return string|WP_Error
	 */
	public static function ai_summary( $id ) {
		$p = get_post( (int) $id );
		if ( ! $p ) {
			return new WP_Error( 'opro', __( 'No se encontró la página.', 'optimizador-pro' ) );
		}
		$r = OPRO_AI::ask(
			array(
				array(
					'type' => 'text',
					'text' => self::summary_prompt( $p ),
				),
			),
			400
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$t = trim( wp_strip_all_tags( $r ), " \t\n\"«»" );
		return '' === $t ? new WP_Error( 'opro', __( 'Respuesta vacía.', 'optimizador-pro' ) ) : $t;
	}

	/* ---------------------------------------------------------------------
	 * Sin IA (gratis): búsquedas reales, datos de la empresa y frases de la página.
	 * ------------------------------------------------------------------- */

	/**
	 * Búsquedas de Search Console que son preguntas y llevan a esta página (se guardan un día).
	 *
	 * @param WP_Post $p Página.
	 * @return array Textos.
	 */
	public static function search_questions( $p ) {
		if ( ! class_exists( 'OPRO_Growth' ) || ! OPRO_Growth::gsc_ready() ) {
			return array();
		}
		$key = 'opro_aeo_sq_' . $p->ID;
		$hit = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$cfg = OPRO_Google::config();
		$r   = OPRO_Google::api(
			'POST',
			'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $cfg['gsc_site'] ) . '/searchAnalytics/query',
			array(
				'startDate'             => gmdate( 'Y-m-d', time() - 93 * DAY_IN_SECONDS ),
				'endDate'               => gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ),
				'dimensions'            => array( 'query' ),
				'dimensionFilterGroups' => array(
					array(
						'filters' => array(
							array(
								'dimension'  => 'page',
								'operator'   => 'equals',
								'expression' => get_permalink( $p ),
							),
						),
					),
				),
				'rowLimit'              => 250,
			),
			'gsc'
		);
		$out = array();
		foreach ( ( ! is_wp_error( $r ) && ! empty( $r['rows'] ) ) ? $r['rows'] : array() as $row ) {
			$q = (string) $row['keys'][0];
			if ( self::is_question( $q ) || preg_match( '/\b(precio|precios|costo|costos|cuesta|vale|tarifa|requisitos|horario|horarios|diferencia|mejor|sirve|funciona)\b/u', $q ) ) {
				$out[] = $q;
			}
		}
		set_transient( $key, $out, is_wp_error( $r ) ? HOUR_IN_SECONDS : DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * Convierte una búsqueda en pregunta escrita ("cuanto cuesta x" → "¿Cuánto cuesta x?").
	 *
	 * @param string $q Búsqueda.
	 * @return string
	 */
	public static function to_question( $q ) {
		$q   = trim( preg_replace( '/\s+/u', ' ', str_replace( array( '¿', '?' ), '', $q ) ) );
		$acc = array(
			'que'      => 'qué',
			'como'     => 'cómo',
			'cuanto'   => 'cuánto',
			'cuanta'   => 'cuánta',
			'cuantos'  => 'cuántos',
			'cuantas'  => 'cuántas',
			'cuando'   => 'cuándo',
			'donde'    => 'dónde',
			'cual'     => 'cuál',
			'cuales'   => 'cuáles',
			'quien'    => 'quién',
			'quienes'  => 'quiénes',
			'por que'  => 'por qué',
			'para que' => 'para qué',
		);
		$low = mb_strtolower( $q );
		foreach ( $acc as $from => $to ) {
			if ( 0 === strpos( $low, $from . ' ' ) ) {
				$q = $to . mb_substr( $q, mb_strlen( $from ) );
				break;
			}
		}
		if ( ! self::is_question( $q ) ) {
			$rest = trim( preg_replace( '/\b(precio|precios|costo|costos|tarifa|tarifas|valor)\b/iu', '', $q ) );
			if ( $rest !== $q && '' !== $rest ) {
				$q = __( '¿Cuál es el precio de', 'optimizador-pro' ) . ' ' . $rest;
			} else {
				$q = __( '¿Qué hay que saber sobre', 'optimizador-pro' ) . ' ' . $q;
			}
		}
		$q = ltrim( $q, '¿' );
		return '¿' . mb_strtoupper( mb_substr( $q, 0, 1 ) ) . mb_substr( $q, 1 ) . '?';
	}

	/**
	 * Frases de la página que mejor responden una pregunta.
	 *
	 * @param string $q     Pregunta.
	 * @param array  $sents Frases.
	 * @param array  $used  Frases ya usadas (no se repiten).
	 * @return string
	 */
	private static function answer_from( $q, $sents, &$used ) {
		$stop  = array( 'que', 'como', 'cuanto', 'cuanta', 'cuando', 'donde', 'cual', 'cuales', 'quien', 'para', 'por', 'los', 'las', 'del', 'con', 'una', 'uno', 'unos', 'unas', 'hay', 'saber', 'sobre', 'tiene', 'tienen', 'esta', 'este', 'esto', 'son', 'ser', 'mas', 'sus', 'nos', 'les' );
		$words = array();
		$nq    = OPRO_Growth::norm( $q );
		foreach ( explode( ' ', $nq ) as $w ) {
			if ( mb_strlen( $w ) > 2 && ! in_array( $w, $stop, true ) ) {
				$words[] = mb_substr( $w, 0, max( 4, mb_strlen( $w ) - 2 ) ); // Raíz simple.
			}
		}
		// Sinónimos de las preguntas más comunes.
		$syn = array(
			'/\b(cuanto|cuesta|cuestan|precio|precios|costo|costos|vale|valor|tarifa)\b/' => array( 'preci', 'cost', 'valor', 'presupuest', 'tarifa', 'pago' ),
			'/\b(cuando|demora|tarda|plazo|tiempo)\b/'                                    => array( 'plazo', 'dias', 'horas', 'semana', 'demor', 'tiemp' ),
			'/\b(donde|zona|zonas|ubicados|envios|envio)\b/'                               => array( 'zona', 'envi', 'ubicad', 'atend' ),
			'/\b(como|proceso|pasos|funciona)\b/'                                          => array( 'proceso', 'paso', 'primero', 'empieza', 'reunion' ),
		);
		foreach ( $syn as $re => $extra ) {
			if ( preg_match( $re, $nq ) ) {
				$words = array_merge( $words, $extra );
			}
		}
		$words = array_unique( $words );
		if ( ! $words ) {
			return '';
		}
		$best = array();
		foreach ( $sents as $i => $s ) {
			$n     = OPRO_Growth::norm( $s );
			$score = 0;
			foreach ( $words as $w ) {
				if ( false !== strpos( $n, $w ) ) {
					$score++;
				}
			}
			if ( $score ) {
				// Las frases ya usadas valen la mitad: se prefieren otras, pero se repiten si son las únicas.
				$best[ $i ] = ( $score + min( 1, mb_strlen( $s ) / 200 ) ) * ( isset( $used[ $i ] ) ? 0.5 : 1 );
			}
		}
		arsort( $best );
		$ans = '';
		$top = $best ? reset( $best ) : 0;
		foreach ( $best as $i => $sc ) {
			if ( '' !== $ans && $sc < $top * 0.75 ) {
				break; // Solo se suma otra frase si responde casi igual de bien.
			}
			if ( mb_strlen( $ans . ' ' . $sents[ $i ] ) > 380 ) {
				break;
			}
			$ans       = trim( $ans . ' ' . $sents[ $i ] );
			$used[ $i ] = 1;
			if ( mb_strlen( $ans ) > 160 ) {
				break;
			}
		}
		return $ans;
	}

	/**
	 * Preguntas frecuentes sin IA (borrador para revisar).
	 *
	 * @param int $id Página.
	 * @return array|WP_Error
	 */
	public static function rule_faq( $id ) {
		$p = get_post( (int) $id );
		if ( ! $p ) {
			return new WP_Error( 'opro', __( 'No se encontró la página.', 'optimizador-pro' ) );
		}
		$d     = self::parse( $p );
		$sents = array();
		foreach ( $d['paras'] as $para ) {
			foreach ( preg_split( '/(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÑ¿¡])/u', $para ) as $s ) {
				$s = trim( $s );
				if ( mb_strlen( $s ) >= 40 && mb_strlen( $s ) <= 400 && ! self::is_question( $s ) ) {
					$sents[] = $s;
				}
			}
		}
		$sents = array_values( array_unique( $sents ) );
		$used  = array();
		$out   = array();
		$seen  = array();
		$add   = function ( $q, $a ) use ( &$out, &$seen ) {
			$k = OPRO_Growth::norm( $q );
			if ( '' !== trim( $a ) && ! isset( $seen[ $k ] ) && count( $out ) < 6 ) {
				$seen[ $k ] = 1;
				$out[]      = array(
					'q' => $q,
					'a' => $a,
				);
			}
		};

		// 1. Lo que la gente busca de verdad (Search Console).
		// Las búsquedas vienen sin tildes: se toman las palabras como están escritas en la página.
		$dict = array();
		foreach ( preg_split( '/[^\p{L}]+/u', mb_strtolower( implode( ' ', $d['paras'] ) . ' ' . implode( ' ', wp_list_pluck( $d['heads'], 1 ) ) ) ) as $w ) {
			if ( mb_strlen( $w ) > 3 && remove_accents( $w ) !== $w ) {
				$dict[ remove_accents( $w ) ] = $w;
			}
		}
		foreach ( array_slice( self::search_questions( $p ), 0, 4 ) as $sq ) {
			$sq = implode(
				' ',
				array_map(
					function ( $w ) use ( $dict ) {
						return isset( $dict[ mb_strtolower( $w ) ] ) ? $dict[ mb_strtolower( $w ) ] : $w;
					},
					explode( ' ', $sq )
				)
			);
			$q  = self::to_question( $sq );
			$add( $q, self::answer_from( $q, $sents, $used ) );
		}

		// 2. Sobre el servicio de la página.
		$title = trim( preg_replace( '/\s*[|\-–:].*$/u', '', get_the_title( $p ) ) );
		$front = (int) get_option( 'page_on_front' ) === (int) $p->ID;
		$s     = OPRO_Settings::get( 'schema' );
		$s     = is_array( $s ) ? $s : array();
		$biz   = ! empty( $s['name'] ) ? $s['name'] : get_bloginfo( 'name' );
		$topic   = $front ? $biz : $title;
		$generic = (bool) preg_match( '/\b(nosotros|quienes|quiénes|contacto|clientes|blog|noticias|equipo|about|portfolio|portafolio|trabajos|casos|gracias|pol[ií]tica|privacidad|t[eé]rminos|preguntas|faq|inicio|home)\b/iu', $title );
		if ( '' !== $topic && ( $front || ! $generic ) ) {
			$first = '';
			foreach ( $sents as $i => $x ) {
				if ( ! isset( $used[ $i ] ) ) {
					$first      = $x;
					$used[ $i ] = 1;
					break;
				}
			}
			/* translators: %s: service or business */
			$add( $front ? sprintf( __( '¿Qué hace %s?', 'optimizador-pro' ), $topic ) : sprintf( /* translators: %s: service */ __( '¿Qué incluye el servicio de %s?', 'optimizador-pro' ), mb_strtolower( $topic ) ), $first );
			$q = $front ? __( '¿Con qué tipo de clientes trabajan?', 'optimizador-pro' ) : sprintf( /* translators: %s: service */ __( '¿A quién está dirigido el servicio de %s?', 'optimizador-pro' ), mb_strtolower( $topic ) );
			$add( $q, self::answer_from( $q . ' clientes empresas personas ideal', $sents, $used ) );
		}

		// 3. Datos de la empresa (respuestas exactas, sin inventar).
		$place = trim( implode( ', ', array_filter( array( $s['street'] ?? '', $s['locality'] ?? '', $s['region'] ?? '' ) ) ) );
		if ( '' !== $place ) {
			/* translators: 1: business, 2: address */
			$add( __( '¿Dónde están ubicados?', 'optimizador-pro' ), sprintf( __( '%1$s está en %2$s.', 'optimizador-pro' ), $biz, $place ) );
		}
		$areas = array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( $s['area_served'] ?? '' ) ) ) ) );
		if ( $areas ) {
			/* translators: %s: areas */
			$add( __( '¿En qué zonas trabajan?', 'optimizador-pro' ), sprintf( __( 'Atendemos en %s. Si estás en otra zona, consultanos.', 'optimizador-pro' ), implode( ', ', $areas ) ) );
		}
		$how = array();
		if ( ! empty( $s['phone'] ) ) {
			/* translators: %s: phone */
			$how[] = sprintf( __( 'por teléfono o WhatsApp al %s', 'optimizador-pro' ), $s['phone'] );
		}
		if ( ! empty( $s['email'] ) ) {
			/* translators: %s: email */
			$how[] = sprintf( __( 'por correo a %s', 'optimizador-pro' ), $s['email'] );
		}
		$how[] = __( 'desde el formulario de contacto de este sitio', 'optimizador-pro' );
		/* translators: %s: ways */
		$add( __( '¿Cómo pido un presupuesto?', 'optimizador-pro' ), sprintf( __( 'Podés escribirnos %s. Contanos qué necesitás y te respondemos con una propuesta.', 'optimizador-pro' ), implode( ', ', $how ) ) );

		return $out ? $out : new WP_Error( 'opro', __( 'La página tiene muy poco texto para armar respuestas. Escribilas a mano o usá Claude.', 'optimizador-pro' ) );
	}

	/**
	 * Párrafo de respuesta directa sin IA (plantilla con los datos de la empresa).
	 *
	 * @param int $id Página.
	 * @return string|WP_Error
	 */
	public static function rule_summary( $id ) {
		$p = get_post( (int) $id );
		if ( ! $p ) {
			return new WP_Error( 'opro', __( 'No se encontró la página.', 'optimizador-pro' ) );
		}
		$s     = OPRO_Settings::get( 'schema' );
		$s     = is_array( $s ) ? $s : array();
		$biz   = ! empty( $s['name'] ) ? $s['name'] : get_bloginfo( 'name' );
		$where = ! empty( $s['locality'] ) ? $s['locality'] : '';
		$areas = array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( $s['area_served'] ?? '' ) ) ) ) );
		$first = '';
		foreach ( self::parse( $p )['paras'] as $t ) {
			if ( mb_strlen( $t ) >= 40 ) {
				$first = preg_split( '/(?<=[.!?])\s+/u', $t )[0];
				break;
			}
		}
		$parts = array();
		if ( '' !== $first ) {
			$parts[] = $first;
		} elseif ( ! empty( $s['description'] ) ) {
			$parts[] = trim( $s['description'] );
		}
		if ( $areas ) {
			/* translators: 1: business, 2: areas */
			$parts[] = sprintf( __( '%1$s trabaja en %2$s.', 'optimizador-pro' ), $biz, implode( ', ', array_slice( $areas, 0, 4 ) ) );
		} elseif ( '' !== $where && false === mb_stripos( implode( ' ', $parts ), $where ) ) {
			/* translators: 1: business, 2: place */
			$parts[] = sprintf( __( '%1$s está en %2$s.', 'optimizador-pro' ), $biz, $where );
		}
		$txt = trim( implode( ' ', $parts ) );
		return '' === $txt ? new WP_Error( 'opro', __( 'Faltan datos: completá los Datos de la empresa en SEO y GEO.', 'optimizador-pro' ) ) : $txt;
	}

	/* ---------------------------------------------------------------------
	 * llms.txt.
	 * ------------------------------------------------------------------- */

	/**
	 * Sección de preguntas frecuentes para llms.txt.
	 *
	 * @return array Líneas.
	 */
	public static function llms_lines() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_status = 'publish' ORDER BY p.menu_order, p.ID LIMIT 40", self::META ) );
		$lines = array();
		$n     = 0;
		foreach ( (array) $ids as $id ) {
			if ( OPRO_SEO_GEO::noindex( (int) $id ) ) {
				continue;
			}
			foreach ( self::faq( (int) $id ) as $r ) {
				if ( $n >= 30 ) {
					break 2;
				}
				$lines[] = '- **' . $r['q'] . '** ' . trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $r['a'] ) ) ) . ' ([' . __( 'ver', 'optimizador-pro' ) . '](' . get_permalink( (int) $id ) . '))';
				$n++;
			}
		}
		if ( $lines ) {
			array_unshift( $lines, '## ' . __( 'Preguntas frecuentes', 'optimizador-pro' ) );
			$lines[] = '';
		}
		return $lines;
	}
}
