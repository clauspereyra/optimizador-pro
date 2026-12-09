<?php
/**
 * Oportunidades para crecer en buscadores (v2.3): búsquedas casi ganadas en Search Console,
 * enlaces internos, contenido para actualizar y Perfil de Empresa de Google con reseñas.
 * Todo propone; lo que cambia algo se puede deshacer.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Oportunidades.
 */
class OPRO_Growth {

	const LOCAL = 'opro_local';
	const OPPS  = 'opro_growth_opps';
	const LINKS = 'opro_growth_links';

	/* ---------------------------------------------------------------------
	 * Búsquedas casi ganadas (Search Console).
	 * ------------------------------------------------------------------- */

	/**
	 * ¿Search Console está listo?
	 *
	 * @return bool
	 */
	public static function gsc_ready() {
		if ( ! class_exists( 'OPRO_Google' ) || ! OPRO_Google::connected() ) {
			return false;
		}
		$c = OPRO_Google::config();
		return '' !== $c['gsc_site'];
	}

	/**
	 * Oportunidades: búsquedas en el puesto 4 a 20 con impresiones, y búsquedas bien ubicadas con pocos clics.
	 *
	 * @param bool $fresh Volver a pedir.
	 * @return array|WP_Error [ time, near => [], ctr => [], total ]
	 */
	public static function opportunities( $fresh = false ) {
		$c = get_transient( self::OPPS );
		if ( ! $fresh && is_array( $c ) ) {
			return $c;
		}
		if ( ! self::gsc_ready() ) {
			return new WP_Error( 'opro', __( 'Falta conectar Search Console (pestaña Medición → Estadísticas de Google).', 'optimizador-pro' ) );
		}
		$cfg = OPRO_Google::config();
		$url = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $cfg['gsc_site'] ) . '/searchAnalytics/query';
		$r   = OPRO_Google::api(
			'POST',
			$url,
			array(
				'startDate'  => gmdate( 'Y-m-d', time() - 31 * DAY_IN_SECONDS ),
				'endDate'    => gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ),
				'dimensions' => array( 'query', 'page' ),
				'rowLimit'   => 1000,
			),
			'gsc'
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$out = self::classify( isset( $r['rows'] ) && is_array( $r['rows'] ) ? $r['rows'] : array() );
		set_transient( self::OPPS, $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Clasifica las filas de Search Console.
	 *
	 * @param array $rows Filas { keys: [ query, page ], clicks, impressions, ctr, position }.
	 * @return array
	 */
	public static function classify( $rows ) {
		$total = 0;
		foreach ( $rows as $row ) {
			$total += (float) ( $row['impressions'] ?? 0 );
		}
		// Con poco tráfico se baja la vara para que igual aparezca algo.
		$min_near = $total > 20000 ? 50 : ( $total > 3000 ? 20 : 5 );
		$min_ctr  = $total > 20000 ? 300 : ( $total > 3000 ? 100 : 30 );
		$near     = array();
		$ctr      = array();
		$brand    = self::brand_words();
		foreach ( $rows as $row ) {
			if ( empty( $row['keys'][0] ) || empty( $row['keys'][1] ) ) {
				continue;
			}
			$q    = (string) $row['keys'][0];
			$page = (string) $row['keys'][1];
			$imp  = (float) ( $row['impressions'] ?? 0 );
			$pos  = (float) ( $row['position'] ?? 0 );
			$rate = (float) ( $row['ctr'] ?? 0 );
			if ( false !== strpos( $page, '#' ) || self::is_brand( $q, $brand ) ) {
				continue; // Fragmentos y búsquedas por el nombre de la empresa: no son oportunidades.
			}
			$item = array(
				'q'      => $q,
				'page'   => $page,
				'id'     => (int) url_to_postid( $page ),
				'imp'    => (int) $imp,
				'clicks' => (int) ( $row['clicks'] ?? 0 ),
				'pos'    => round( $pos, 1 ),
				'ctr'    => $rate,
			);
			if ( $pos >= 4 && $pos <= 20 && $imp >= $min_near ) {
				// Clics que se ganarían en el puesto 3 (alrededor de 10 % de CTR).
				$item['gain'] = (int) max( 0, round( $imp * ( 0.10 - $rate ) ) );
				$item['tips'] = self::tips( $item );
				$near[]       = $item;
			} elseif ( $pos < 4 && $imp >= $min_ctr && $rate < 0.02 ) {
				$item['gain'] = (int) max( 0, round( $imp * ( 0.06 - $rate ) ) );
				$item['tips'] = array( __( 'Ya estás arriba pero casi nadie entra: reescribí el título y la descripción de esta página para que respondan esta búsqueda y den un motivo para hacer clic.', 'optimizador-pro' ) );
				$ctr[]        = $item;
			}
		}
		$by = function ( $a, $b ) {
			return $b['gain'] <=> $a['gain'];
		};
		usort( $near, $by );
		usort( $ctr, $by );
		return array(
			'time'  => time(),
			'near'  => array_slice( $near, 0, 25 ),
			'ctr'   => array_slice( $ctr, 0, 10 ),
			'total' => (int) $total,
		);
	}

	/**
	 * Palabras del nombre de la empresa.
	 *
	 * @return array
	 */
	private static function brand_words() {
		$s    = OPRO_Settings::get( 'schema' );
		$name = is_array( $s ) && ! empty( $s['name'] ) ? $s['name'] : get_bloginfo( 'name' );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host = preg_replace( '/^www\./', '', $host );
		$out  = array();
		foreach ( array_merge( preg_split( '/[\s|\-–,.]+/u', self::norm( $name ) ), array( strtok( $host, '.' ) ) ) as $w ) {
			if ( mb_strlen( $w ) >= 4 ) {
				$out[] = $w;
			}
		}
		return array_unique( $out );
	}

	/**
	 * ¿Es una búsqueda por la marca?
	 *
	 * @param string $q     Búsqueda.
	 * @param array  $brand Palabras.
	 * @return bool
	 */
	private static function is_brand( $q, $brand ) {
		$q = self::norm( $q );
		foreach ( $brand as $w ) {
			if ( false !== strpos( $q, $w ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Qué hacer con una búsqueda casi ganada, mirando la página.
	 *
	 * @param array $it Oportunidad.
	 * @return array
	 */
	private static function tips( $it ) {
		$tips = array();
		$p    = $it['id'] ? get_post( $it['id'] ) : null;
		$q    = self::norm( $it['q'] );
		if ( ! $p ) {
			return array( __( 'Google muestra una dirección que no es una página de WordPress (archivo, categoría o filtro). Si la búsqueda es importante, creá o elegí una página para ese tema y enlazala.', 'optimizador-pro' ) );
		}
		$d     = OPRO_AEO::parse( $p );
		$heads = self::norm( implode( ' ', wp_list_pluck( $d['heads'], 1 ) ) );
		$title = self::norm( get_the_title( $p ) . ' ' . (string) get_post_meta( $p->ID, 'rank_math_title', true ) . ' ' . (string) get_post_meta( $p->ID, '_yoast_wpseo_title', true ) );
		$desc  = self::norm( (string) get_post_meta( $p->ID, '_opro_desc', true ) . ' ' . (string) get_post_meta( $p->ID, 'rank_math_description', true ) . ' ' . (string) get_post_meta( $p->ID, '_yoast_wpseo_metadesc', true ) );
		$text  = self::norm( $d['text'] );
		if ( ! self::covers( $title, $q ) && ! self::covers( $heads, $q ) ) {
			/* translators: %s: query */
			$tips[] = sprintf( __( 'Poné "%s" (o algo muy parecido) en el título principal de la página.', 'optimizador-pro' ), $it['q'] );
		}
		if ( ! self::covers( $desc, $q ) ) {
			$tips[] = __( 'Incluí la búsqueda en la descripción de la página.', 'optimizador-pro' );
		}
		if ( ! self::covers( $text, $q ) ) {
			$tips[] = __( 'El texto casi no habla de esto: agregá una sección que lo explique.', 'optimizador-pro' );
		}
		$faq = self::norm( implode( ' ', wp_list_pluck( OPRO_AEO::faq( $p->ID ), 'q' ) ) );
		if ( ! self::covers( $faq, $q ) ) {
			$tips[] = __( 'Sumá una pregunta frecuente con esta búsqueda (pestaña Respuestas).', 'optimizador-pro' );
		}
		$tips[] = __( 'Enlazá esta página desde otras del sitio usando esas palabras.', 'optimizador-pro' );
		return $tips;
	}

	/**
	 * ¿El texto contiene la mayoría de las palabras de la búsqueda?
	 *
	 * @param string $hay Texto normalizado.
	 * @param string $q   Búsqueda normalizada.
	 * @return bool
	 */
	private static function covers( $hay, $q ) {
		if ( '' === $hay ) {
			return false;
		}
		if ( false !== strpos( $hay, $q ) ) {
			return true;
		}
		$words = array_filter(
			preg_split( '/\s+/', $q ),
			function ( $w ) {
				return mb_strlen( $w ) > 3;
			}
		);
		if ( ! $words ) {
			return false;
		}
		$hit = 0;
		foreach ( $words as $w ) {
			// Raíz simple: "condimentos" encuentra "condimento".
			if ( false !== strpos( $hay, mb_substr( $w, 0, max( 4, mb_strlen( $w ) - 2 ) ) ) ) {
				$hit++;
			}
		}
		return $hit / count( $words ) >= 0.75;
	}

	/**
	 * Texto normalizado: minúsculas, sin acentos ni signos.
	 *
	 * @param string $t Texto.
	 * @return string
	 */
	public static function norm( $t ) {
		$t = mb_strtolower( remove_accents( wp_strip_all_tags( (string) $t ) ) );
		return trim( preg_replace( '/[^a-z0-9ñ]+/u', ' ', $t ) );
	}

	/* ---------------------------------------------------------------------
	 * Enlaces internos.
	 * ------------------------------------------------------------------- */

	/**
	 * Direcciones enlazadas desde una página (contenido y Elementor).
	 *
	 * @param WP_Post $p Página.
	 * @return array Rutas normalizadas.
	 */
	private static function outlinks( $p ) {
		$raw = $p->post_content . ' ' . str_replace( '\\/', '/', (string) get_post_meta( $p->ID, '_elementor_data', true ) );
		$out = array();
		if ( preg_match_all( '#(?:href=\\\\?["\']|"url":")([^"\'\s<>]+)#i', $raw, $m ) ) {
			foreach ( $m[1] as $u ) {
				$path = self::path( $u );
				if ( null !== $path ) {
					$out[ $path ] = 1;
				}
			}
		}
		return $out;
	}

	/**
	 * Ruta interna de una dirección (null si es externa).
	 *
	 * @param string $u Dirección.
	 * @return string|null
	 */
	private static function path( $u ) {
		$u    = html_entity_decode( trim( $u ), ENT_QUOTES );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$h    = wp_parse_url( $u, PHP_URL_HOST );
		if ( $h && preg_replace( '/^www\./', '', strtolower( $h ) ) !== preg_replace( '/^www\./', '', strtolower( $host ) ) ) {
			return null;
		}
		if ( ! $h && ( '' === $u || '/' !== $u[0] ) ) {
			return null; // Anclas, mailto:, tel:, javascript:, etc.
		}
		$path = (string) wp_parse_url( $u, PHP_URL_PATH );
		return '/' . trim( $path, '/' );
	}

	/**
	 * Revisa los enlaces internos: páginas huérfanas y frases que podrían enlazarse.
	 *
	 * @return array [ time, orphans => [ id ], suggest => [ [ from, to, phrase ] ], incoming => [ id => n ] ]
	 */
	public static function links() {
		$targets = OPRO_AEO::targets();
		$front   = (int) get_option( 'page_on_front' );
		$paths   = array();
		foreach ( $targets as $p ) {
			$paths[ $p->ID ] = self::path( get_permalink( $p ) );
		}
		// Enlaces de los menús.
		$menu = array();
		foreach ( wp_get_nav_menus() as $m ) {
			foreach ( (array) wp_get_nav_menu_items( $m->term_id ) as $it ) {
				if ( ! empty( $it->object_id ) && 'post_type' === $it->type ) {
					$menu[ (int) $it->object_id ] = 1;
				} elseif ( ! empty( $it->url ) ) {
					$pp = self::path( $it->url );
					if ( null !== $pp ) {
						$menu[ 'p:' . $pp ] = 1;
					}
				}
			}
		}
		$out_of   = array();
		$incoming = array_fill_keys( array_keys( $paths ), 0 );
		$texts    = array();
		foreach ( $targets as $p ) {
			$out_of[ $p->ID ] = self::outlinks( $p );
			$texts[ $p->ID ]  = self::norm( OPRO_AEO::parse( $p )['text'] );
			foreach ( $paths as $tid => $tp ) {
				if ( $tid !== $p->ID && isset( $out_of[ $p->ID ][ $tp ] ) ) {
					$incoming[ $tid ]++;
				}
			}
		}
		$orphans = array();
		foreach ( $targets as $p ) {
			if ( $p->ID === $front || isset( $menu[ $p->ID ] ) || isset( $menu[ 'p:' . $paths[ $p->ID ] ] ) ) {
				continue;
			}
			if ( 0 === $incoming[ $p->ID ] && 'page' === $p->post_type ) {
				$orphans[] = $p->ID;
			}
		}
		// Frases: el título de cada página (2 a 6 palabras) que aparece en el texto de otra que no la enlaza.
		$suggest = array();
		foreach ( $targets as $t ) {
			if ( $t->ID === $front ) {
				continue;
			}
			$phrase = self::norm( preg_replace( '/\s*[|\-–:].*$/u', '', get_the_title( $t ) ) );
			$n      = count( preg_split( '/\s+/', $phrase ) );
			if ( mb_strlen( $phrase ) < 8 || $n < 2 || $n > 6 ) {
				continue;
			}
			foreach ( $targets as $s ) {
				if ( $s->ID === $t->ID || isset( $out_of[ $s->ID ][ $paths[ $t->ID ] ] ) ) {
					continue;
				}
				if ( false !== strpos( ' ' . $texts[ $s->ID ] . ' ', ' ' . $phrase . ' ' ) ) {
					$suggest[] = array(
						'from'   => $s->ID,
						'to'     => $t->ID,
						'phrase' => get_the_title( $t ),
					);
				}
			}
		}
		$rep = array(
			'time'     => time(),
			'orphans'  => $orphans,
			'suggest'  => array_slice( $suggest, 0, 30 ),
			'incoming' => $incoming,
		);
		update_option( self::LINKS, $rep, false );
		return $rep;
	}

	/**
	 * Informe de enlaces (guardado o nuevo).
	 *
	 * @param bool $fresh Rehacer.
	 * @return array
	 */
	public static function links_report( $fresh = false ) {
		$r = get_option( self::LINKS );
		if ( $fresh || ! is_array( $r ) || empty( $r['time'] ) || time() - (int) $r['time'] > WEEK_IN_SECONDS ) {
			$r = self::links();
		}
		return $r;
	}

	/* ---------------------------------------------------------------------
	 * Contenido para actualizar.
	 * ------------------------------------------------------------------- */

	/**
	 * Páginas importantes que hace más de un año no se tocan.
	 *
	 * @return array [ [ id, age_days, clicks ] ]
	 */
	public static function stale() {
		$clicks = array();
		$opps   = get_transient( self::OPPS );
		$rep    = class_exists( 'OPRO_Google' ) ? get_transient( 'opro_g_report_28' ) : false;
		if ( is_array( $rep ) && ! empty( $rep['gsc']['pages'] ) ) {
			foreach ( $rep['gsc']['pages'] as $row ) {
				$id = (int) url_to_postid( $row[0] );
				if ( $id ) {
					$clicks[ $id ] = (int) $row[1];
				}
			}
		}
		if ( is_array( $opps ) ) {
			foreach ( array_merge( $opps['near'], $opps['ctr'] ) as $o ) {
				if ( $o['id'] && ! isset( $clicks[ $o['id'] ] ) ) {
					$clicks[ $o['id'] ] = 0;
				}
			}
		}
		$out = array();
		foreach ( OPRO_AEO::targets() as $p ) {
			$age = (int) floor( ( time() - (int) get_post_modified_time( 'U', true, $p ) ) / DAY_IN_SECONDS );
			if ( $age < 365 ) {
				continue;
			}
			$out[] = array(
				'id'     => $p->ID,
				'age'    => $age,
				'clicks' => isset( $clicks[ $p->ID ] ) ? $clicks[ $p->ID ] : -1,
				'type'   => $p->post_type,
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return array( $b['clicks'], ( 'page' === $b['type'] ), $b['age'] ) <=> array( $a['clicks'], ( 'page' === $a['type'] ), $a['age'] );
			}
		);
		return array_slice( $out, 0, 20 );
	}

	/* ---------------------------------------------------------------------
	 * Perfil de Empresa de Google y reseñas.
	 * ------------------------------------------------------------------- */

	/**
	 * Configuración local.
	 *
	 * @return array [ review (enlace o Place ID), gbp (enlace al perfil) ]
	 */
	public static function local() {
		$c = get_option( self::LOCAL, array() );
		return array_merge(
			array(
				'review' => '',
				'gbp'    => '',
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * Enlace para pedir reseñas.
	 *
	 * @return string
	 */
	public static function review_link() {
		$r = self::local()['review'];
		if ( '' === $r ) {
			return '';
		}
		return 0 === strpos( $r, 'http' ) ? $r : 'https://search.google.com/local/writereview?placeid=' . rawurlencode( $r );
	}

	/**
	 * ¿Es una dirección de Google (Maps, Perfil o enlace corto)?
	 *
	 * @param string $u Dirección.
	 * @return bool
	 */
	private static function google_url( $u ) {
		$h = strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) );
		return (bool) preg_match( '/(^|\.)(google\.[a-z.]+|g\.page|goo\.gl|maps\.app\.goo\.gl|business\.site)$/', $h );
	}

	/**
	 * Guarda el enlace de reseñas y el del perfil (con registro para deshacer). El perfil se suma a "sameAs".
	 *
	 * @param string $review Enlace de reseñas o Place ID.
	 * @param string $gbp    Enlace del perfil.
	 * @return array|WP_Error Mensajes.
	 */
	public static function save_local( $review, $gbp ) {
		$review = trim( (string) $review );
		$gbp    = trim( (string) $gbp );
		if ( '' !== $review ) {
			if ( 0 === strpos( $review, 'http' ) ) {
				$review = esc_url_raw( $review );
				if ( ! self::google_url( $review ) ) {
					return new WP_Error( 'opro', __( 'El enlace de reseñas tiene que ser de Google (el que da el botón "Pedir reseñas" del perfil, tipo g.page/r/…/review).', 'optimizador-pro' ) );
				}
			} elseif ( ! preg_match( '/^[A-Za-z0-9_-]{20,}$/', $review ) ) {
				return new WP_Error( 'opro', __( 'Eso no parece un Place ID ni un enlace de reseñas de Google.', 'optimizador-pro' ) );
			}
		}
		if ( '' !== $gbp ) {
			$gbp = esc_url_raw( $gbp );
			if ( ! self::google_url( $gbp ) ) {
				return new WP_Error( 'opro', __( 'El enlace del perfil tiene que ser de Google Maps o del Perfil de Empresa.', 'optimizador-pro' ) );
			}
		}
		$rows = array(
			array(
				'option' => self::LOCAL,
				'old'    => OPRO_Changes::snapshot_option( self::LOCAL ),
			),
		);
		update_option(
			self::LOCAL,
			array(
				'review' => $review,
				'gbp'    => $gbp,
			),
			false
		);
		$rows[0]['new'] = OPRO_Changes::snapshot_option( self::LOCAL );
		$msg            = array( __( 'Guardado.', 'optimizador-pro' ) );
		// El perfil en "sameAs" ayuda a Google y a las IA a unir la web con la ficha de Maps.
		$all = get_option( OPRO_Settings::OPTION );
		if ( '' !== $gbp && is_array( $all ) && isset( $all['schema'] ) && is_array( $all['schema'] ) ) {
			$same = (string) ( $all['schema']['same_as'] ?? '' );
			if ( false === strpos( $same, $gbp ) ) {
				$old                         = OPRO_Changes::snapshot_option( OPRO_Settings::OPTION );
				$all['schema']['same_as']    = trim( $same . "\n" . $gbp );
				update_option( OPRO_Settings::OPTION, $all );
				$rows[] = array(
					'option' => OPRO_Settings::OPTION,
					'old'    => $old,
					'new'    => OPRO_Changes::snapshot_option( OPRO_Settings::OPTION ),
				);
				$msg[]  = __( 'El perfil se sumó a los datos estructurados de la empresa (sameAs).', 'optimizador-pro' );
			}
		}
		OPRO_Changes::record( __( 'Perfil de Empresa de Google y enlace de reseñas', 'optimizador-pro' ), 'options', $rows );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return array( 'changed' => $msg );
	}

	/**
	 * Lista de control local: lo que se puede verificar desde acá y lo que se hace en Google.
	 *
	 * @param string|null $html HTML de la home (null = pedirla).
	 * @return array [ [ ok(bool|null), title, how ] ]
	 */
	public static function local_checks( $html = null ) {
		$s = OPRO_Settings::get( 'schema' );
		$s = is_array( $s ) ? $s : array();
		if ( null === $html ) {
			$cached = get_transient( 'opro_growth_home' );
			if ( false === $cached ) {
				$h      = OPRO_Assist::fetch_home();
				$cached = $h['ok'] ? $h['html'] : '';
				set_transient( 'opro_growth_home', $cached, HOUR_IN_SECONDS );
			}
			$html = (string) $cached;
		}
		$visible = self::norm( preg_replace( '#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', $html ) );
		$digits  = preg_replace( '/\D/', '', $html );
		$phone   = preg_replace( '/\D/', '', (string) ( $s['phone'] ?? '' ) );
		$loc     = self::local();
		$same    = (string) ( $s['same_as'] ?? '' );
		$data_ok = ! empty( $s['name'] ) && ! empty( $s['phone'] ) && ( ! empty( $s['street'] ) || ! empty( $s['area_served'] ) );
		$out     = array(
			array(
				$data_ok,
				__( 'Datos de la empresa completos en el plugin (nombre, teléfono y dirección o zona que atiende)', 'optimizador-pro' ),
				__( 'SEO y GEO → Datos de la empresa. Tienen que ser idénticos a los del Perfil de Empresa de Google.', 'optimizador-pro' ),
			),
			array(
				'' === $html || '' === $phone ? null : false !== strpos( $digits, substr( $phone, -8 ) ),
				__( 'El teléfono se ve en la página de inicio', 'optimizador-pro' ),
				__( 'Ponelo en el encabezado o el pie, escrito igual que en Google.', 'optimizador-pro' ),
			),
			array(
				'' === $html || empty( $s['locality'] ) ? null : false !== strpos( $visible, self::norm( $s['locality'] ) ),
				__( 'La ciudad o barrio se ve en la página de inicio', 'optimizador-pro' ),
				__( 'Mencioná dónde estás y qué zona atendés en el texto, no solo en una imagen o un mapa.', 'optimizador-pro' ),
			),
			array(
				'' !== $loc['gbp'] && false !== strpos( $same, $loc['gbp'] ),
				__( 'El Perfil de Empresa está enlazado en los datos estructurados', 'optimizador-pro' ),
				__( 'Pegá abajo el enlace de tu ficha en Google Maps.', 'optimizador-pro' ),
			),
			array(
				'' !== $loc['review'],
				__( 'Tenés un enlace para pedir reseñas', 'optimizador-pro' ),
				__( 'En el Perfil de Empresa: "Pedir reseñas" → copiá el enlace y pegalo abajo.', 'optimizador-pro' ),
			),
		);
		return $out;
	}

	/**
	 * Tareas que se hacen en el Perfil de Empresa de Google (no se pueden verificar desde acá).
	 *
	 * @return array
	 */
	public static function gbp_tasks() {
		return array(
			__( 'Categoría principal exacta (la que mejor describe lo que hacés) y 2 o 3 secundarias. Es lo que más pesa en Maps.', 'optimizador-pro' ),
			__( 'Nombre real del negocio, sin agregarle palabras clave (Google suspende fichas por eso).', 'optimizador-pro' ),
			__( 'Horarios (también los feriados), servicios o productos con descripción, zona de cobertura y el enlace a tu web.', 'optimizador-pro' ),
			__( 'Fotos reales: fachada, equipo, trabajos. Sumá algunas cada mes.', 'optimizador-pro' ),
			__( 'Pedí reseñas a todos los clientes contentos, de a poco y siempre. Respondé todas, también las malas, con calma.', 'optimizador-pro' ),
			__( 'No ofrezcas descuentos ni regalos a cambio de reseñas, y no se las pidas solo a los que quedaron contentos filtrando antes: Google lo prohíbe y puede borrarlas.', 'optimizador-pro' ),
			__( 'Mismos nombre, dirección y teléfono en Facebook, Instagram, Apple Maps (Business Connect), Bing Places y los directorios de tu rubro.', 'optimizador-pro' ),
			__( 'Una publicación por mes en el perfil (novedad, oferta o trabajo terminado).', 'optimizador-pro' ),
		);
	}
}
