<?php
/**
 * Pasar códigos de SEO/GEO al plugin sin perder nada (v2.1.3).
 *
 * Lee los datos estructurados (JSON-LD) y las etiquetas meta de un código pegado,
 * separa lo que el plugin ya genera de lo que no, y guarda lo extra para
 * publicarlo junto con lo del plugin (un solo bloque, sin duplicados).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datos extra de SEO y GEO.
 */
class OPRO_Schema_Extra {

	const OPTION = 'opro_schema_extra';

	/**
	 * Propiedades de la empresa que el plugin ya genera.
	 *
	 * @return array
	 */
	private static function org_covered() {
		return array( '@context', '@type', '@id', 'name', 'alternateName', 'description', 'logo', 'image', 'url', 'email', 'telephone', 'address', 'geo', 'priceRange', 'sameAs', 'areaServed' );
	}

	/**
	 * Nombres legibles de propiedades frecuentes.
	 *
	 * @param string $k Propiedad.
	 * @return string
	 */
	public static function label( $k ) {
		$l = array(
			'openingHoursSpecification' => __( 'horarios de atención', 'optimizador-pro' ),
			'openingHours'              => __( 'horarios de atención', 'optimizador-pro' ),
			'hasOfferCatalog'           => __( 'catálogo de servicios', 'optimizador-pro' ),
			'makesOffer'                => __( 'servicios ofrecidos', 'optimizador-pro' ),
			'knowsAbout'                => __( 'temas de especialidad', 'optimizador-pro' ),
			'founder'                   => __( 'fundador', 'optimizador-pro' ),
			'foundingDate'              => __( 'fecha de fundación', 'optimizador-pro' ),
			'aggregateRating'           => __( 'calificación', 'optimizador-pro' ),
			'review'                    => __( 'reseñas', 'optimizador-pro' ),
			'contactPoint'              => __( 'contacto', 'optimizador-pro' ),
			'slogan'                    => __( 'eslogan', 'optimizador-pro' ),
			'award'                     => __( 'premios', 'optimizador-pro' ),
			'employee'                  => __( 'equipo', 'optimizador-pro' ),
			'numberOfEmployees'         => __( 'cantidad de empleados', 'optimizador-pro' ),
			'hasMap'                    => __( 'mapa', 'optimizador-pro' ),
			'paymentAccepted'           => __( 'medios de pago', 'optimizador-pro' ),
			'currenciesAccepted'        => __( 'monedas', 'optimizador-pro' ),
			'legalName'                 => __( 'razón social', 'optimizador-pro' ),
			'taxID'                     => __( 'CUIT', 'optimizador-pro' ),
			'FAQPage'                   => __( 'preguntas frecuentes', 'optimizador-pro' ),
			'Service'                   => __( 'servicio', 'optimizador-pro' ),
			'Person'                    => __( 'persona', 'optimizador-pro' ),
			'Product'                   => __( 'producto', 'optimizador-pro' ),
		);
		return isset( $l[ $k ] ) ? $l[ $k ] : $k;
	}

	/**
	 * ¿Es un tipo de empresa?
	 *
	 * @param mixed $type @type.
	 * @return bool
	 */
	private static function is_org( $type ) {
		foreach ( (array) $type as $t ) {
			if ( preg_match( '/Organization|Business|Agency|Store|Shop|Restaurant|Clinic|Hospital|Dentist|Office|Physician|Corporation|ProfessionalService|LegalService|Attorney|Accounting|School|Hotel|Lodging|Gym|Salon|Contractor|Medical/i', (string) $t ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Analiza un código pegado.
	 *
	 * @param string $code Código.
	 * @return array [ ok, org_extra, nodes, metas, covered, kept, other ]
	 */
	public static function analyze( $code ) {
		$out = array(
			'ok'        => true,
			'org_extra' => array(),
			'nodes'     => array(),
			'metas'     => array(),
			'covered'   => array(),
			'kept'      => array(),
			'other'     => '',
		);
		$rest = (string) $code;
		if ( preg_match_all( '#<script\b[^>]*type\s*=\s*["\']?application/ld\+json["\']?[^>]*>(.*?)</script>#is', $code, $m ) ) {
			foreach ( $m[1] as $json ) {
				$d = json_decode( trim( html_entity_decode( $json, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), true );
				if ( null === $d ) {
					$d = json_decode( trim( $json ), true );
				}
				if ( ! is_array( $d ) ) {
					$out['ok'] = false; // JSON que no se puede leer: no se toca.
					continue;
				}
				$nodes = isset( $d['@graph'] ) ? (array) $d['@graph'] : ( isset( $d[0] ) ? $d : array( $d ) );
				foreach ( $nodes as $n ) {
					if ( ! is_array( $n ) || empty( $n['@type'] ) ) {
						continue;
					}
					$type = (array) $n['@type'];
					if ( self::is_org( $type ) ) {
						$out['covered'][] = __( 'datos de la empresa', 'optimizador-pro' );
						foreach ( $n as $k => $v ) {
							if ( ! in_array( $k, self::org_covered(), true ) ) {
								$out['org_extra'][ $k ] = $v;
								$out['kept'][]          = self::label( $k );
							}
						}
					} elseif ( array_intersect( $type, array( 'WebSite', 'WebPage', 'BreadcrumbList' ) ) ) {
						$out['covered'][] = __( 'datos del sitio y la página', 'optimizador-pro' );
					} else {
						unset( $n['@context'] );
						$out['nodes'][] = $n;
						$out['kept'][]  = self::label( (string) $type[0] );
					}
				}
			}
			$rest = preg_replace( '#<script\b[^>]*type\s*=\s*["\']?application/ld\+json["\']?[^>]*>.*?</script>#is', '', $rest );
		}
		$covered_meta = self::meta_covered();
		if ( preg_match_all( '#<meta\b[^>]*>#i', $code, $mm ) ) {
			foreach ( $mm[0] as $tag ) {
				if ( ! preg_match( '#\b(name|property|itemprop)\s*=\s*["\']([^"\']+)["\']#i', $tag, $k ) || ! preg_match( '#\bcontent\s*=\s*(["\'])(.*?)\1#is', $tag, $c ) ) {
					continue;
				}
				$key = strtolower( trim( $k[2] ) );
				if ( in_array( $key, $covered_meta, true ) ) {
					$out['covered'][] = $key;
					continue;
				}
				$out['metas'][ strtolower( $k[1] ) . '|' . trim( $k[2] ) ] = html_entity_decode( $c[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$out['kept'][] = $key;
			}
			$rest = preg_replace( '#<meta\b[^>]*>#i', '', $rest );
		}
		// ¿Queda algo más que no sea JSON-LD ni meta? (otros scripts, enlaces, HTML): eso no se puede pasar.
		$rest = trim( preg_replace( '#<!--.*?-->#s', '', (string) $rest ) );
		if ( '' !== $rest ) {
			$out['other'] = mb_substr( wp_strip_all_tags( $rest ) ? wp_strip_all_tags( $rest ) : $rest, 0, 120 );
			$out['ok']    = false;
		}
		$out['covered'] = array_values( array_unique( $out['covered'] ) );
		$out['kept']    = array_values( array_unique( $out['kept'] ) );
		return $out;
	}

	/**
	 * Etiquetas meta que ya imprime el plugin (o el plugin de SEO del sitio).
	 *
	 * @return array
	 */
	public static function meta_covered() {
		$c = array();
		if ( OPRO_Settings::on( 'seo_meta' ) || OPRO_SEO_GEO::seo_plugin_active() ) {
			$c = array( 'description', 'robots', 'og:locale', 'og:type', 'og:title', 'og:description', 'og:url', 'og:site_name', 'og:image', 'twitter:card', 'twitter:title', 'twitter:description', 'twitter:image' );
		}
		return $c;
	}

	/**
	 * Datos extra guardados.
	 *
	 * @return array
	 */
	public static function get() {
		$e = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'org'    => array(),
				'nodes'  => array(),
				'metas'  => array(),
				'source' => array(),
			),
			is_array( $e ) ? $e : array()
		);
	}

	/**
	 * Suma lo extra de un análisis a lo guardado (con registro para deshacer).
	 *
	 * @param array  $a     Análisis.
	 * @param string $title Código de origen.
	 * @return array Lo conservado.
	 */
	public static function keep( $a, $title ) {
		if ( ! $a['org_extra'] && ! $a['nodes'] && ! $a['metas'] ) {
			return array();
		}
		$old = OPRO_Changes::snapshot_option( self::OPTION );
		$e   = self::get();
		foreach ( $a['org_extra'] as $k => $v ) {
			if ( ! isset( $e['org'][ $k ] ) ) {
				$e['org'][ $k ] = $v;
			}
		}
		$seen = array();
		foreach ( $e['nodes'] as $n ) {
			$seen[ md5( wp_json_encode( $n ) ) ] = true;
		}
		foreach ( $a['nodes'] as $n ) {
			if ( empty( $seen[ md5( wp_json_encode( $n ) ) ] ) ) {
				$e['nodes'][] = $n;
			}
		}
		$e['metas']    = array_merge( $a['metas'], $e['metas'] );
		$e['source'][] = $title;
		$e['source']   = array_values( array_unique( $e['source'] ) );
		update_option( self::OPTION, $e, true );
		OPRO_Changes::record(
			/* translators: %s: snippet */
			sprintf( __( 'Datos extra de SEO/GEO conservados de "%s"', 'optimizador-pro' ), $title ),
			'options',
			array(
				array(
					'option' => self::OPTION,
					'old'    => $old,
					'new'    => get_option( self::OPTION ),
				),
			),
			$a['kept']
		);
		return $a['kept'];
	}

	/**
	 * Suma lo extra al nodo de la empresa y al grafo (lo del plugin tiene prioridad).
	 *
	 * @param array $graph Grafo.
	 * @return array
	 */
	public static function merge( $graph ) {
		$e = self::get();
		if ( ! is_array( $graph ) || empty( $graph['@graph'] ) ) {
			return $graph;
		}
		foreach ( $graph['@graph'] as $i => $n ) {
			if ( isset( $n['@id'] ) && false !== strpos( (string) $n['@id'], '#opro-organization' ) ) {
				$graph['@graph'][ $i ] = $n + $e['org'];
			}
		}
		foreach ( $e['nodes'] as $n ) {
			$graph['@graph'][] = $n;
		}
		return $graph;
	}

	/**
	 * Etiquetas meta guardadas y las de geoposicionamiento (en todo el sitio).
	 */
	public static function print_metas() {
		$e   = self::get();
		$out = '';
		$has = array();
		foreach ( $e['metas'] as $k => $v ) {
			list( $attr, $name ) = array_pad( explode( '|', $k, 2 ), 2, '' );
			if ( '' === $name ) {
				continue;
			}
			$has[ strtolower( $name ) ] = true;
			$out         .= '<meta ' . ( 'property' === $attr ? 'property' : ( 'itemprop' === $attr ? 'itemprop' : 'name' ) ) . '="' . esc_attr( $name ) . '" content="' . esc_attr( $v ) . '" />' . "\n";
		}
		// Geoposicionamiento con los Datos de la empresa (si no venía ya en un código).
		$s = OPRO_Settings::get( 'schema' );
		if ( OPRO_Settings::on( 'schema' ) && is_array( $s ) ) {
			if ( empty( $has['geo.position'] ) && '' !== (string) $s['lat'] && '' !== (string) $s['lng'] ) {
				$pos  = (float) $s['lat'] . ';' . (float) $s['lng'];
				$out .= '<meta name="geo.position" content="' . esc_attr( $pos ) . '" />' . "\n";
				$out .= empty( $has['icbm'] ) ? '<meta name="ICBM" content="' . esc_attr( (float) $s['lat'] . ', ' . (float) $s['lng'] ) . '" />' . "\n" : '';
			}
			if ( empty( $has['geo.placename'] ) && '' !== (string) $s['locality'] ) {
				$out .= '<meta name="geo.placename" content="' . esc_attr( $s['locality'] . ( $s['region'] && $s['region'] !== $s['locality'] ? ', ' . $s['region'] : '' ) ) . '" />' . "\n";
			}
			$cc = strtoupper( (string) $s['country'] );
			if ( empty( $has['geo.region'] ) && preg_match( '/^[A-Z]{2}$/', $cc ) ) {
				$out .= '<meta name="geo.region" content="' . esc_attr( $cc ) . '" />' . "\n";
			}
		}
		if ( '' !== $out ) {
			echo "<!-- Optimizador Pro GEO -->\n" . $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado arriba.
		}
	}
}
