<?php
/**
 * Asistente: arreglos con un clic y "¿de dónde sale esto?".
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Junta los problemas que se repiten en los sitios reales y los resuelve (o dice exactamente dónde están).
 */
class OPRO_Assist {

	/* =====================================================================
	 * 1. Pasar los datos de un código duplicado a "Datos de la empresa"
	 * ================================================================== */

	/**
	 * Lee un schema de empresa y metaetiquetas de un código HTML.
	 *
	 * @param string $code Código.
	 * @return array Campos del schema propio con valor.
	 */
	public static function extract_business( $code ) {
		$out  = array();
		$code = (string) $code;
		if ( preg_match_all( '#<script[^>]*application/ld\+json[^>]*>(.*?)</script>#is', $code, $m ) ) {
			foreach ( $m[1] as $raw ) {
				$j = json_decode( trim( $raw ), true );
				if ( ! is_array( $j ) ) {
					continue;
				}
				$nodes = isset( $j['@graph'] ) && is_array( $j['@graph'] ) ? $j['@graph'] : ( isset( $j[0] ) ? $j : array( $j ) );
				foreach ( $nodes as $n ) {
					if ( ! is_array( $n ) || empty( $n['@type'] ) ) {
						continue;
					}
					$types = (array) $n['@type'];
					$org   = false;
					foreach ( $types as $t ) {
						if ( is_string( $t ) && preg_match( '/^(Organization|LocalBusiness|Corporation|ProfessionalService|[A-Z][A-Za-z]*(Business|Agency|Store|Office))$/', $t ) ) {
							$org = true;
						}
					}
					if ( ! $org ) {
						continue;
					}
					if ( in_array( 'ProfessionalService', $types, true ) ) {
						$out['type'] = 'ProfessionalService';
					} elseif ( array_intersect( $types, array( 'LocalBusiness' ) ) ) {
						$out['type'] = 'LocalBusiness';
					}
					$map = array(
						'name'          => 'name',
						'alternateName' => 'alt_name',
						'description'   => 'description',
						'email'         => 'email',
						'telephone'     => 'phone',
						'priceRange'    => 'price_range',
					);
					foreach ( $map as $k => $f ) {
						if ( ! empty( $n[ $k ] ) && is_string( $n[ $k ] ) ) {
							$out[ $f ] = sanitize_text_field( $n[ $k ] );
						}
					}
					foreach ( array( 'logo' => 'logo', 'image' => 'image' ) as $k => $f ) {
						$v = isset( $n[ $k ] ) ? $n[ $k ] : '';
						$v = is_array( $v ) ? ( isset( $v['url'] ) ? $v['url'] : ( isset( $v[0] ) && is_string( $v[0] ) ? $v[0] : '' ) ) : $v;
						if ( is_string( $v ) && preg_match( '#^https?://#', $v ) ) {
							$out[ $f ] = esc_url_raw( $v );
						}
					}
					if ( ! empty( $n['address'] ) && is_array( $n['address'] ) ) {
						$a   = $n['address'];
						$adr = array(
							'streetAddress'   => 'street',
							'addressLocality' => 'locality',
							'addressRegion'   => 'region',
							'postalCode'      => 'postal',
							'addressCountry'  => 'country',
						);
						foreach ( $adr as $k => $f ) {
							$v = isset( $a[ $k ] ) ? $a[ $k ] : '';
							$v = is_array( $v ) ? ( isset( $v['name'] ) ? $v['name'] : '' ) : $v;
							if ( '' !== (string) $v ) {
								$out[ $f ] = sanitize_text_field( (string) $v );
							}
						}
					}
					if ( ! empty( $n['geo']['latitude'] ) && ! empty( $n['geo']['longitude'] ) ) {
						$out['lat'] = (string) (float) $n['geo']['latitude'];
						$out['lng'] = (string) (float) $n['geo']['longitude'];
					}
					if ( ! empty( $n['sameAs'] ) ) {
						$out['same_as'] = implode( "\n", array_filter( array_map( 'esc_url_raw', (array) $n['sameAs'] ) ) );
					}
					if ( ! empty( $n['areaServed'] ) ) {
						$areas = array();
						foreach ( (array) $n['areaServed'] as $ar ) {
							$areas[] = is_array( $ar ) ? ( isset( $ar['name'] ) ? $ar['name'] : '' ) : (string) $ar;
						}
						$out['area_served'] = implode( "\n", array_filter( array_map( 'sanitize_text_field', $areas ) ) );
					}
				}
			}
		}
		// Meta description y og:description: sirven para la descripción si el schema no tenía.
		if ( empty( $out['description'] ) && preg_match( '#<meta[^>]+(?:name|property)=["\'](?:og:)?description["\'][^>]+content=["\']([^"\']{40,})#i', $code, $md ) ) {
			$out['description'] = sanitize_text_field( html_entity_decode( $md[1], ENT_QUOTES, 'UTF-8' ) );
		}
		if ( empty( $out['image'] ) && preg_match( '#<meta[^>]+property=["\']og:image["\'][^>]+content=["\'](https?://[^"\']+)#i', $code, $mi ) ) {
			$out['image'] = esc_url_raw( $mi[1] );
		}
		return $out;
	}

	/**
	 * ¿Una URL existe? (logos e imágenes rotos no se copian).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function url_ok( $url ) {
		$r = wp_remote_head( $url, array( 'timeout' => 6, 'redirection' => 3, 'sslverify' => false ) );
		return ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) < 400;
	}

	/**
	 * Completa los campos vacíos de "Datos de la empresa" con los del código y lo desactiva.
	 *
	 * @param string $id Snippet.
	 * @return array|WP_Error [ filled, skipped ]
	 */
	public static function migrate_snippet( $id ) {
		$s = OPRO_Snippets::get( $id );
		if ( ! $s ) {
			return new WP_Error( 'opro_assist', __( 'Código no encontrado.', 'optimizador-pro' ) );
		}
		// Antes de apagar nada: ¿hay algo que el plugin no genera? Se conserva; y si hay código que no se puede pasar, no se toca.
		$an = OPRO_Schema_Extra::analyze( $s['code'] );
		if ( ! $an['ok'] ) {
			return new WP_Error( 'opro_assist', $an['other'] ? sprintf( /* translators: %s: code */ __( 'El código tiene además otras cosas que el plugin no puede pasar (%s…). Para no perder nada, no se desactivó.', 'optimizador-pro' ), $an['other'] ) : __( 'Los datos estructurados del código tienen un error y no se pudieron leer. Para no perder nada, no se desactivó.', 'optimizador-pro' ) );
		}
		$data   = self::extract_business( $s['code'] );
		$all    = OPRO_Settings::all();
		$schema = $all['schema'];
		$filled = array();
		$broken = array();
		foreach ( $data as $k => $v ) {
			if ( ! array_key_exists( $k, $schema ) || '' === (string) $v ) {
				continue;
			}
			// Solo se completa lo vacío (y el tipo, si sigue en "Organización").
			$empty = '' === (string) $schema[ $k ] || ( 'type' === $k && 'Organization' === $schema[ $k ] );
			if ( ! $empty ) {
				continue;
			}
			if ( in_array( $k, array( 'logo', 'image' ), true ) && ! self::url_ok( $v ) ) {
				$broken[] = $v;
				continue;
			}
			$schema[ $k ] = $v;
			$filled[]     = $k;
		}
		$all['schema'] = $schema;
		$extra_schema  = $an['org_extra'] || $an['nodes'];
		if ( $filled || $extra_schema ) {
			if ( empty( $all['opt']['schema'] ) ) {
				if ( '' === (string) $schema['name'] ) {
					$all['schema']['name'] = get_bloginfo( 'name' );
				}
				$all['opt']['schema'] = 1;
			}
			OPRO_Settings::save( $all );
		}
		$kept = OPRO_Schema_Extra::keep( $an, $s['title'] );
		$r    = OPRO_Snippets::set_active( $id, false );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		// Copias exactas del mismo código: también se apagan (si no, lo conservado saldría dos veces).
		$norm = md5( preg_replace( '/\s+/', '', (string) $s['code'] ) );
		foreach ( OPRO_Snippets::all() as $o ) {
			if ( $o['id'] !== $id && $o['active'] && md5( preg_replace( '/\s+/', '', (string) $o['code'] ) ) === $norm ) {
				OPRO_Snippets::set_active( $o['id'], false );
			}
		}
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return array(
			'filled' => $filled,
			'broken' => $broken,
			'kept'   => $kept,
		);
	}

	/* =====================================================================
	 * 2. Analítica
	 * ================================================================== */

	/**
	 * Qué etiquetas tiene un contenedor de GTM (se lee el gtm.js público; caché de 12 horas).
	 *
	 * @param string $gtm ID.
	 * @return array|null [ ga4 => [], ads => [], other => [] ] o null si no se pudo leer.
	 */
	public static function gtm_contents( $gtm ) {
		$gtm = strtoupper( preg_replace( '/[^A-Za-z0-9-]/', '', (string) $gtm ) );
		if ( ! preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $gtm ) ) {
			return null;
		}
		$key = 'opro_gtm_' . strtolower( $gtm );
		$c   = get_transient( $key );
		if ( is_array( $c ) ) {
			return $c;
		}
		$r = wp_remote_get( 'https://www.googletagmanager.com/gtm.js?id=' . $gtm, array( 'timeout' => 10 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return null;
		}
		$js  = (string) wp_remote_retrieve_body( $r );
		$out = array(
			'ga4'   => array_values( array_unique( preg_match_all( '/\bG-[A-Z0-9]{6,12}\b/', $js, $m ) ? $m[0] : array() ) ),
			'ads'   => array_values( array_unique( preg_match_all( '/\bAW-\d{6,14}\b/', $js, $m2 ) ? $m2[0] : array() ) ),
			'other' => array_values(
				array_filter(
					array(
						false !== strpos( $js, 'fbq' ) || false !== strpos( $js, 'connect.facebook.net' ) ? 'Meta Pixel' : '',
						false !== strpos( $js, 'clarity.ms' ) ? 'Clarity' : '',
						false !== strpos( $js, 'hotjar' ) ? 'Hotjar' : '',
						false !== strpos( $js, 'tiktok' ) ? 'TikTok' : '',
						false !== strpos( $js, 'licdn' ) ? 'LinkedIn' : '',
					)
				)
			),
		);
		set_transient( $key, $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Diagnóstico de la medición: qué GTM y GA4 hay, desde dónde y si se duplica.
	 *
	 * @return array
	 */
	public static function analytics_state() {
		$all      = OPRO_Settings::all();
		$plugin   = OPRO_Settings::on( 'gtm' ) && $all['gtm_id'] ? strtoupper( $all['gtm_id'] ) : '';
		$snippets = array();
		$gtms     = $plugin ? array( $plugin ) : array();
		$ga_snip  = array();
		foreach ( OPRO_Snippets::all() as $s ) {
			$ids = OPRO_Snippets::tracking_ids( $s['code'] );
			if ( ! $ids ) {
				continue;
			}
			$snippets[] = $s;
			foreach ( $ids as $tid ) {
				if ( 0 === strpos( $tid, 'GTM-' ) && $s['active'] ) {
					$gtms[] = $tid;
				}
				if ( 0 === strpos( $tid, 'G-' ) ) {
					$ga_snip[ $tid ][] = $s;
				}
			}
		}
		$gtms   = array_values( array_unique( $gtms ) );
		$inside = array();
		$read   = true;
		foreach ( $gtms as $g ) {
			$c = self::gtm_contents( $g );
			if ( null === $c ) {
				$read = false;
				continue;
			}
			$inside[ $g ] = $c;
		}
		$ga_in_gtm = array();
		foreach ( $inside as $c ) {
			$ga_in_gtm = array_merge( $ga_in_gtm, $c['ga4'] );
		}
		$ga_direct_active = array();
		foreach ( $ga_snip as $ga => $list ) {
			foreach ( $list as $s ) {
				if ( $s['active'] ) {
					$ga_direct_active[ $ga ] = $s;
				}
			}
		}
		// Analytics instalado desde Medición cuenta como código directo activo.
		if ( class_exists( 'OPRO_Tracking' ) ) {
			$tc = OPRO_Tracking::config();
			$tg = get_option( 'opro_trk_guard' );
			$tg = is_array( $tg ) ? (array) $tg['ga_in_gtm'] : array();
			// Si está dentro de Tag Manager, Medición no lo carga: no cuenta como fuente directa.
			if ( $tc['ga4_on'] && $tc['ga4_id'] && ! in_array( $tc['ga4_id'], $tg, true ) ) {
				$pseudo = array(
					'id'     => '',
					'title'  => __( 'Medición de Optimizador Pro', 'optimizador-pro' ),
					'active' => true,
					'code'   => '',
				);
				$ga_direct_active[ $tc['ga4_id'] ] = $pseudo;
			}
		}
		return array(
			'plugin_gtm' => $plugin,
			'gtms'       => $gtms,
			'inside'     => $inside,
			'read'       => $read,
			'ga_in_gtm'  => array_values( array_unique( $ga_in_gtm ) ),
			'ga_direct'  => $ga_direct_active,
			'ga_snip'    => $ga_snip,
			'snippets'   => $snippets,
		);
	}

	/**
	 * Problemas de medición detectados.
	 *
	 * @return array Lista de [ id, text, actions ].
	 */
	public static function analytics_issues() {
		$st     = self::analytics_state();
		$issues = array();
		$ga_any = array_merge( array_keys( $st['ga_snip'] ), $st['ga_in_gtm'] );
		foreach ( $st['inside'] as $g => $c ) {
			if ( ! $c['ga4'] && ! $c['ads'] && ! $c['other'] ) {
				$issues[] = array(
					'id'   => 'gtm_empty',
					/* translators: %s: GTM id */
					'text' => sprintf( __( 'El contenedor %s no tiene etiquetas de Google Analytics, Ads ni píxeles: se carga pero no mide nada.', 'optimizador-pro' ), $g ),
				);
			} elseif ( ! $c['ga4'] && ! empty( $st['ga_snip'] ) && ! $st['ga_direct'] ) {
				$issues[] = array(
					'id'   => 'ga_off',
					/* translators: %s: GTM id */
					'text' => sprintf( __( 'Google Analytics no está midiendo: el código directo está desactivado y el contenedor %s no tiene la etiqueta de Analytics.', 'optimizador-pro' ), $g ),
				);
			}
		}
		if ( ! $st['gtms'] && ! empty( $st['ga_snip'] ) && ! $st['ga_direct'] ) {
			$issues[] = array(
				'id'   => 'ga_off',
				'text' => __( 'Google Analytics no está midiendo: su código está desactivado y no hay Tag Manager.', 'optimizador-pro' ),
			);
		}
		foreach ( $st['ga_direct'] as $ga => $s ) {
			if ( in_array( $ga, $st['ga_in_gtm'], true ) ) {
				$issues[] = array(
					'id'   => 'ga_double',
					/* translators: 1: GA id, 2: snippet */
					'text' => sprintf( __( '%1$s se carga dos veces: directo (código "%2$s") y dentro de Tag Manager. Cada visita se cuenta doble.', 'optimizador-pro' ), $ga, $s['title'] ),
				);
			}
		}
		if ( count( $st['ga_direct'] ) > 1 ) {
			$issues[] = array(
				'id'   => 'ga_many',
				/* translators: %s: list */
				'text' => sprintf( __( 'Se cargan dos o más Google Analytics distintos (%s): cada visita se manda a varias propiedades y los números no coinciden. Dejá uno solo (el de Medición o el de la pestaña Código).', 'optimizador-pro' ), implode( ', ', array_keys( $st['ga_direct'] ) ) ),
			);
		}
		if ( class_exists( 'OPRO_Tracking' ) ) {
			foreach ( OPRO_Tracking::loader_dupes()['msgs'] as $m ) {
				$issues[] = array(
					'id'   => 'loader_dupe',
					'text' => $m,
				);
			}
		}
		if ( count( $st['gtms'] ) > 1 ) {
			$issues[] = array(
				'id'   => 'gtm_many',
				/* translators: %s: list */
				'text' => sprintf( __( 'Hay más de un Tag Manager: %s.', 'optimizador-pro' ), implode( ', ', $st['gtms'] ) ),
			);
		}
		unset( $ga_any );
		return $issues;
	}

	/**
	 * Opción A: Analytics directo con retraso y sin Tag Manager.
	 *
	 * @return array|WP_Error
	 */
	public static function analytics_direct() {
		$st = self::analytics_state();
		if ( ! $st['ga_snip'] ) {
			return new WP_Error( 'opro_assist', __( 'No hay un código de Google Analytics (G-…) en la pestaña Código para usar.', 'optimizador-pro' ) );
		}
		$done = array();
		// El primer código con G- queda activo y con retraso.
		$ga  = array_keys( $st['ga_snip'] )[0];
		$use = $st['ga_snip'][ $ga ][0];
		OPRO_Snippets::save( array( 'active' => true, 'delay' => true ), $use['id'], __( 'Asistente: Analytics directo con retraso', 'optimizador-pro' ) );
		/* translators: %s: snippet */
		$done[] = sprintf( __( 'Activado con retraso: %s', 'optimizador-pro' ), $use['title'] );
		// Los códigos que solo cargan GTM se apagan.
		foreach ( $st['snippets'] as $s ) {
			$ids = OPRO_Snippets::tracking_ids( $s['code'] );
			$gtm_only = $ids && ! array_filter(
				$ids,
				function ( $x ) {
					return 0 !== strpos( $x, 'GTM-' );
				}
			);
			if ( $gtm_only && $s['active'] ) {
				OPRO_Snippets::set_active( $s['id'], false );
				/* translators: %s: snippet */
				$done[] = sprintf( __( 'Desactivado: %s', 'optimizador-pro' ), $s['title'] );
			}
		}
		if ( OPRO_Settings::on( 'gtm' ) ) {
			$all = OPRO_Settings::all();
			$all['opt']['gtm'] = 0;
			OPRO_Settings::save( $all );
			$done[] = __( 'Tag Manager del plugin desactivado', 'optimizador-pro' );
		}
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return array( 'changed' => $done );
	}

	/**
	 * Marca un código como "Cargar con retraso".
	 *
	 * @param string $id Snippet.
	 * @return array|WP_Error
	 */
	public static function delay_snippet( $id ) {
		$s = OPRO_Snippets::get( $id );
		if ( ! $s ) {
			return new WP_Error( 'opro_assist', __( 'Código no encontrado.', 'optimizador-pro' ) );
		}
		if ( 'css' === $s['type'] ) {
			return new WP_Error( 'opro_assist', __( 'Un CSS no se puede retrasar.', 'optimizador-pro' ) );
		}
		/* translators: %s: title */
		$r = OPRO_Snippets::save( array( 'delay' => true ), $id, sprintf( __( 'Asistente: con retraso %s', 'optimizador-pro' ), $s['title'] ) );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return is_wp_error( $r ) ? $r : array( 'changed' => array( $s['title'] ) );
	}

	/**
	 * Códigos activos de seguimiento que todavía no se cargan con retraso.
	 *
	 * @return array
	 */
	public static function undelayed_tracking() {
		$out = array();
		foreach ( OPRO_Snippets::all() as $s ) {
			if ( ! $s['active'] || $s['delay'] || 'css' === $s['type'] || false === stripos( $s['code'], '<script' ) ) {
				continue;
			}
			$ids = array_filter(
				OPRO_Snippets::tracking_ids( $s['code'] ),
				function ( $x ) {
					return ! in_array( $x, array( 'Schema Organization', 'Meta SEO' ), true );
				}
			);
			if ( $ids ) {
				$out[] = array( $s, $ids );
			}
		}
		return $out;
	}

	/* =====================================================================
	 * 3. CSS que rompe menús, dentro de la pestaña Código
	 * ================================================================== */

	/**
	 * Códigos con reglas que aplican transform / will-change a todos los widgets.
	 *
	 * @return array [ snippet, reglas ]
	 */
	public static function css_breakers() {
		$out = array();
		foreach ( OPRO_Snippets::all() as $s ) {
			if ( ! $s['active'] ) {
				continue;
			}
			$css = 'css' === $s['type'] ? $s['code'] : '';
			if ( preg_match_all( '#<style[^>]*>(.*?)</style>#is', $s['code'], $m ) ) {
				$css .= "\n" . implode( "\n", $m[1] );
			}
			$rules = OPRO_HTML_Analyzer::fixed_breakers( $css );
			if ( $rules ) {
				$out[] = array( $s, $rules );
			}
		}
		return $out;
	}

	/**
	 * Saca los selectores genéricos (.elementor-widget, *, .e-con…) de esas reglas.
	 *
	 * @param string $id Snippet.
	 * @return array|WP_Error
	 */
	public static function fix_css_snippet( $id ) {
		$s = OPRO_Snippets::get( $id );
		if ( ! $s ) {
			return new WP_Error( 'opro_assist', __( 'Código no encontrado.', 'optimizador-pro' ) );
		}
		$generic = '/^(\*|div|section|body \*|\.elementor-widget|\.elementor-element|\.elementor-section|\.elementor-column|\.elementor-widget-wrap|\.elementor-widget-container|\.e-con|\.e-con-inner|\.e-child|\.e-parent|\.elementor \*|\.elementor-element \*|\.elementor-widget-container \*)$/i';
		$changed = array();
		$fix     = function ( $css ) use ( $generic, &$changed ) {
			return preg_replace_callback(
				'/([^{}@]+)\{([^{}]*)\}/',
				function ( $r ) use ( $generic, &$changed ) {
					$decl = strtolower( $r[2] );
					if ( ! preg_match( '/will-change\s*:\s*[^;]*(transform|filter|perspective)|(?<![-\w])transform\s*:\s*(?!none)[a-z]|(?<![-\w])filter\s*:\s*(?!none)[a-z]|backdrop-filter\s*:\s*(?!none)[a-z]|perspective\s*:\s*\d|contain\s*:\s*(paint|layout|strict|content)/', $decl ) ) {
						return $r[0];
					}
					$sels = array_map( 'trim', explode( ',', $r[1] ) );
					$keep = array();
					foreach ( $sels as $sel ) {
						if ( preg_match( $generic, preg_replace( '/\s+/', ' ', $sel ) ) ) {
							$changed[] = $sel;
						} else {
							$keep[] = $sel;
						}
					}
					if ( count( $keep ) === count( $sels ) ) {
						return $r[0];
					}
					if ( ! $keep ) {
						return '/* Optimizador Pro: regla quitada (rompía menús y popups) */';
					}
					// Conserva la indentación original del primer selector.
					preg_match( '/^\s*/', $r[1], $ws );
					return $ws[0] . implode( ",\n" . trim( $ws[0], "\r\n" ), $keep ) . ' {' . $r[2] . '}';
				},
				$css
			);
		};
		if ( 'css' === $s['type'] ) {
			$code = $fix( $s['code'] );
		} else {
			$code = preg_replace_callback(
				'#(<style[^>]*>)(.*?)(</style>)#is',
				function ( $m ) use ( $fix ) {
					return $m[1] . $fix( $m[2] ) . $m[3];
				},
				$s['code']
			);
		}
		if ( ! $changed || $code === $s['code'] ) {
			return new WP_Error( 'opro_assist', __( 'No se encontró nada para corregir en ese código.', 'optimizador-pro' ) );
		}
		/* translators: %s: title */
		$r = OPRO_Snippets::save( array( 'code' => $code ), $id, sprintf( __( 'Asistente: CSS corregido en %s', 'optimizador-pro' ), $s['title'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return array( 'changed' => array_values( array_unique( $changed ) ) );
	}

	/* =====================================================================
	 * 4. Páginas que no deberían estar en Google
	 * ================================================================== */

	/**
	 * Páginas de gracias, copias y pruebas publicadas e indexables.
	 *
	 * @return WP_Post[]
	 */
	public static function junk_pages() {
		$pages = get_pages(
			array(
				'post_status' => 'publish',
				'number'      => 300,
			)
		);
		$bad   = array( 'gracias', 'thanks', 'thank', 'thankyou', 'confirmacion', 'confirmation', 'copia', 'copy', 'prueba', 'pruebas', 'test', 'testing', 'borrador', 'draft', 'old', 'viejo', 'vieja', 'new', 'nuevo', 'nueva', 'backup', 'demo', 'temp' );
		$front = (int) get_option( 'page_on_front' );
		$out   = array();
		foreach ( (array) $pages as $p ) {
			if ( (int) $p->ID === $front || get_post_meta( $p->ID, '_opro_noindex', true ) ) {
				continue;
			}
			$tokens = preg_split( '/[-_]+/', strtolower( (string) $p->post_name ) );
			if ( array_intersect( $tokens, $bad ) || preg_match( '/-[2-9]$/', (string) $p->post_name ) || in_array( $p->post_name, array( 'sample-page', 'pagina-ejemplo', 'pagina-de-ejemplo' ), true ) ) {
				$p->opro_thanks = (bool) array_intersect( $tokens, array( 'gracias', 'thanks', 'thank', 'thankyou', 'confirmacion', 'confirmation' ) );
				$out[]          = $p;
			}
		}
		return $out;
	}

	/**
	 * Marca "No indexar".
	 *
	 * @param int $id Página.
	 * @return array|WP_Error
	 */
	public static function noindex( $id ) {
		$p = get_post( $id );
		if ( ! $p || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'opro_assist', __( 'Página no encontrada o sin permisos.', 'optimizador-pro' ) );
		}
		update_post_meta( $id, '_opro_noindex', 1 );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		$note = OPRO_SEO_GEO::seo_plugin_active() ? __( 'Ojo: tenés un plugin de SEO activo; marcala también como "noindex" en su caja.', 'optimizador-pro' ) : '';
		return array(
			'changed' => array( $p->post_title ),
			'note'    => $note,
		);
	}

	/**
	 * Pasa a borrador (y queda como sugerencia de redirección).
	 *
	 * @param int $id Página.
	 * @return array|WP_Error
	 */
	public static function to_draft( $id ) {
		$p = get_post( $id );
		if ( ! $p || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'opro_assist', __( 'Página no encontrada o sin permisos.', 'optimizador-pro' ) );
		}
		$r = wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			),
			true
		);
		return is_wp_error( $r ) ? $r : array( 'changed' => array( $p->post_title ) );
	}

	/* =====================================================================
	 * 6. Textos alternativos
	 * ================================================================== */

	/**
	 * Imágenes sin texto alternativo.
	 *
	 * @return int
	 */
	public static function missing_alt_count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' AND ( m.meta_value IS NULL OR m.meta_value = '' )" );
	}

	/**
	 * Título legible a partir del título del adjunto o del nombre del archivo.
	 *
	 * @param WP_Post $p Adjunto.
	 * @return string
	 */
	public static function alt_from( $p ) {
		$t = trim( (string) $p->post_title );
		if ( '' === $t || preg_match( '/^(img|image|imagen|foto|photo|dsc|pxl|screenshot|captura|whatsapp)?[\s_-]*\d+([\s_-]+\d+)*$/i', $t ) ) {
			$t = pathinfo( (string) get_attached_file( $p->ID ), PATHINFO_FILENAME );
		}
		$t = preg_replace( '/-(\d+x\d+|scaled|rotated|e\d{10,})$/i', '', $t );
		$t = preg_replace( '/[_-]+/', ' ', $t );
		$t = preg_replace( '/\s+\d+$/', '', $t );
		$t = trim( preg_replace( '/\s+/', ' ', $t ) );
		if ( '' === $t || preg_match( '/^(img|image|imagen|foto|photo|dsc|pxl)?\s*\d*$/i', $t ) ) {
			return '';
		}
		return mb_strtoupper( mb_substr( $t, 0, 1 ) ) . mb_substr( $t, 1, 124 );
	}

	/**
	 * Completa los alt vacíos (hasta 300 por vez).
	 *
	 * @return array
	 */
	public static function fill_alt() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids     = $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' AND ( m.meta_value IS NULL OR m.meta_value = '' ) LIMIT 300" );
		$done    = 0;
		$skipped = 0;
		foreach ( (array) $ids as $id ) {
			$p   = get_post( (int) $id );
			$alt = $p ? self::alt_from( $p ) : '';
			if ( '' === $alt ) {
				$skipped++;
				continue;
			}
			update_post_meta( (int) $id, '_wp_attachment_image_alt', $alt );
			$done++;
		}
		if ( $done && class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return array(
			'done'    => $done,
			'skipped' => $skipped,
			'left'    => self::missing_alt_count(),
		);
	}

	/* =====================================================================
	 * 7. Buscador de código: ¿de dónde sale esto?
	 * ================================================================== */

	/**
	 * Variantes de búsqueda (como se guarda en JSON de Elementor: í, \/…).
	 *
	 * @param string $q Texto.
	 * @return string[]
	 */
	private static function variants( $q ) {
		$v   = array( $q );
		$j   = substr( (string) wp_json_encode( $q ), 1, -1 );
		$v[] = $j;
		$v[] = str_replace( '/', '\/', $q );
		$v[] = htmlspecialchars( $q, ENT_QUOTES );
		return array_values( array_unique( array_filter( $v ) ) );
	}

	/**
	 * Busca un texto en todos los lugares donde se suele pegar código.
	 *
	 * @param string $q    Texto (mínimo 4 caracteres).
	 * @param bool   $deep También opciones y archivos del tema.
	 * @return array|WP_Error Lista de [ where, title, detail, url ].
	 */
	public static function find( $q, $deep = true ) {
		global $wpdb;
		$q = trim( (string) $q );
		if ( mb_strlen( $q ) < 4 ) {
			return new WP_Error( 'opro_assist', __( 'Escribí al menos 4 caracteres.', 'optimizador-pro' ) );
		}
		$out = array();
		$vs  = self::variants( $q );
		$has = function ( $text ) use ( $vs ) {
			foreach ( $vs as $v ) {
				if ( false !== stripos( (string) $text, $v ) ) {
					return true;
				}
			}
			return false;
		};
		$like = function ( $col ) use ( $vs, $wpdb ) {
			$parts = array();
			foreach ( $vs as $v ) {
				$parts[] = $wpdb->prepare( "{$col} LIKE %s", '%' . $wpdb->esc_like( $v ) . '%' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			return '(' . implode( ' OR ', $parts ) . ')';
		};
		$base = admin_url( 'admin.php?page=' . OPRO_Admin::SLUG );

		// a) Pestaña Código.
		foreach ( OPRO_Snippets::all() as $s ) {
			if ( $has( $s['code'] ) ) {
				$out[] = array(
					'where'  => __( 'Optimizador Pro → Código', 'optimizador-pro' ),
					'title'  => $s['title'],
					'detail' => ( $s['active'] ? __( 'Activo', 'optimizador-pro' ) : __( 'Inactivo', 'optimizador-pro' ) ) . ' · ID ' . $s['id'],
					'url'    => $base . '&tab=codigo&edit=' . rawurlencode( $s['id'] ),
				);
			}
		}

		// a2) Ajustes del propio plugin (Tag Manager).
		$all_s = OPRO_Settings::all();
		if ( ! empty( $all_s['gtm_id'] ) && $has( $all_s['gtm_id'] ) ) {
			$out[] = array(
				'where'  => __( 'Optimizador Pro → Tag Manager del plugin', 'optimizador-pro' ),
				'title'  => $all_s['gtm_id'],
				'detail' => OPRO_Settings::on( 'gtm' ) ? __( 'Activo (Optimizaciones → Rendimiento)', 'optimizador-pro' ) : __( 'Desactivado', 'optimizador-pro' ),
				'url'    => $base . '&tab=seo',
			);
		}

		// b) Contenido de Elementor (páginas, plantillas, popups).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( "SELECT p.ID, p.post_title, p.post_type, p.post_status FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_type NOT IN ('revision') AND p.post_status IN ('publish','private','draft','future') AND " . $like( 'm.meta_value' ) . ' LIMIT 30' );
		foreach ( (array) $rows as $r ) {
			$el     = self::element_with( (int) $r->ID, $vs );
			$detail = $r->post_type . ( 'publish' !== $r->post_status ? ' · ' . $r->post_status : '' );
			if ( $el ) {
				/* translators: 1: widget, 2: id */
				$detail .= ' · ' . sprintf( __( 'elemento %1$s (ID %2$s)', 'optimizador-pro' ), $el['type'], $el['id'] );
			}
			$out[] = array(
				'where'  => 'elementor_library' === $r->post_type ? __( 'Plantilla de Elementor', 'optimizador-pro' ) : __( 'Contenido de Elementor', 'optimizador-pro' ),
				'title'  => $r->post_title ? $r->post_title : '#' . $r->ID,
				'detail' => $detail,
				'url'    => admin_url( 'post.php?post=' . (int) $r->ID . '&action=elementor' ),
			);
		}

		// c) Elementor → Código personalizado, WPCode, CSS adicional y contenido clásico.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( "SELECT DISTINCT p.ID, p.post_title, p.post_type, p.post_status FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ('_elementor_code','_wpcode_code') WHERE p.post_type NOT IN ('revision','attachment','nav_menu_item') AND p.post_status IN ('publish','private','draft') AND ( " . $like( 'p.post_content' ) . ' OR ' . $like( 'm.meta_value' ) . ' ) LIMIT 30' );
		$names = array(
			'elementor_snippet' => __( 'Elementor → Código personalizado', 'optimizador-pro' ),
			'wpcode'            => __( 'WPCode', 'optimizador-pro' ),
			'custom_css'        => __( 'Apariencia → Personalizar → CSS adicional', 'optimizador-pro' ),
			'wp_block'          => __( 'Bloque reutilizable', 'optimizador-pro' ),
			'astra-advanced-hook' => __( 'Astra → Diseños personalizados', 'optimizador-pro' ),
		);
		foreach ( (array) $rows as $r ) {
			$url = 'custom_css' === $r->post_type ? admin_url( 'customize.php?autofocus[section]=custom_css' ) : admin_url( 'post.php?post=' . (int) $r->ID . '&action=edit' );
			$out[] = array(
				'where'  => isset( $names[ $r->post_type ] ) ? $names[ $r->post_type ] : sprintf( /* translators: %s: post type */ __( 'Contenido (%s)', 'optimizador-pro' ), $r->post_type ),
				'title'  => $r->post_title ? $r->post_title : '#' . $r->ID,
				'detail' => $r->post_status . ( 'wpcode' === $r->post_type && ! OPRO_Snippets::wpcode_running() ? ' · ' . __( 'WPCode desactivado: no se ejecuta', 'optimizador-pro' ) : '' ),
				'url'    => $url,
			);
		}

		if ( ! $deep ) {
			return $out;
		}
		// d) Opciones (tema, widgets, plugins de "headers y footers").
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( "SELECT option_name FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_%' AND option_name NOT LIKE 'opro\\_%' AND option_name NOT IN ('cron','rewrite_rules','active_plugins','recently_activated') AND " . $like( 'option_value' ) . ' LIMIT 20' );
		foreach ( (array) $rows as $r ) {
			$on    = $r->option_name;
			$where = __( 'Ajuste guardado en la base de datos', 'optimizador-pro' );
			$url   = '';
			if ( 0 === strpos( $on, 'theme_mods_' ) || 'astra-settings' === $on ) {
				$where = __( 'Opciones del tema (Apariencia → Personalizar)', 'optimizador-pro' );
				$url   = admin_url( 'customize.php' );
			} elseif ( 0 === strpos( $on, 'widget_' ) ) {
				$where = __( 'Widgets (Apariencia → Widgets)', 'optimizador-pro' );
				$url   = admin_url( 'widgets.php' );
			} elseif ( preg_match( '/^(ihaf|insert_headers|shfs|hfcm|header_footer|wpheaderandfooter|ihf)/i', $on ) ) {
				$where = __( 'Plugin de "headers y footers"', 'optimizador-pro' );
			} elseif ( 0 === strpos( $on, 'elementor_' ) ) {
				$where = __( 'Ajustes de Elementor', 'optimizador-pro' );
				$url   = admin_url( 'admin.php?page=elementor-settings' );
			}
			$out[] = array(
				'where'  => $where,
				'title'  => $on,
				'detail' => '',
				'url'    => $url,
			);
		}

		// e) Archivos del tema y de "Funciones del sitio".
		$dirs = array_unique( array( get_stylesheet_directory(), get_template_directory() ) );
		if ( class_exists( 'OPRO_Functions' ) && is_dir( OPRO_Functions::dir() ) ) {
			$dirs[] = untrailingslashit( OPRO_Functions::dir() );
		}
		foreach ( $dirs as $dir ) {
			$files = array_merge( (array) glob( $dir . '/*.php' ), (array) glob( $dir . '/*/*.php' ), (array) glob( $dir . '/*.css' ) );
			foreach ( array_slice( $files, 0, 400 ) as $f ) {
				if ( ! is_file( $f ) || filesize( $f ) > 800000 ) {
					continue;
				}
				$txt = (string) file_get_contents( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( $has( $txt ) ) {
					$rel   = str_replace( wp_normalize_path( WP_CONTENT_DIR ), 'wp-content', wp_normalize_path( $f ) );
					$out[] = array(
						'where'  => false !== strpos( $rel, 'opro-funciones' ) ? __( 'Funciones del sitio (PHP)', 'optimizador-pro' ) : __( 'Archivo del tema', 'optimizador-pro' ),
						'title'  => $rel,
						'detail' => __( 'Se edita desde el administrador de archivos del hosting (o Apariencia → Editor de archivos del tema).', 'optimizador-pro' ),
						'url'    => '',
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Elemento de Elementor que contiene el texto.
	 *
	 * @param int      $post_id Contenido.
	 * @param string[] $vs      Variantes.
	 * @return array|null [ id, type ]
	 */
	public static function element_with( $post_id, $vs ) {
		$data = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		$found = null;
		$walk  = function ( $els, $depth ) use ( &$walk, &$found, $vs ) {
			if ( $found || $depth > 40 || ! is_array( $els ) ) {
				return;
			}
			foreach ( $els as $el ) {
				if ( ! is_array( $el ) ) {
					continue;
				}
				if ( ! empty( $el['elements'] ) ) {
					$walk( $el['elements'], $depth + 1 );
					if ( $found ) {
						return;
					}
				}
				$set = isset( $el['settings'] ) ? (string) wp_json_encode( $el['settings'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '';
				foreach ( $vs as $v ) {
					if ( '' !== $set && false !== stripos( $set, stripslashes( $v ) ) ) {
						$found = array(
							'id'   => isset( $el['id'] ) ? $el['id'] : '',
							'type' => isset( $el['widgetType'] ) ? $el['widgetType'] : ( isset( $el['elType'] ) ? $el['elType'] : '' ),
						);
						return;
					}
				}
			}
		};
		$walk( $data, 0 );
		return $found;
	}

	/* =====================================================================
	 * 8. Textos de plantilla, con ubicación
	 * ================================================================== */

	/**
	 * Frases de ejemplo que quedaron en Elementor, con página y elemento.
	 *
	 * @return array
	 */
	public static function template_locations() {
		$phrases = array( 'Lorem ipsum', 'Texto opcional en la cara', 'Título del Dorso', 'Add Your Heading Text Here', 'Agrega tu texto de encabezado', 'Click edit button to change this text', 'Haz clic en el botón Editar', 'placehold.co', 'via.placeholder.com', "Thank you for reading this post" ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- textos de plantilla a buscar, no carga nada
		$out     = array();
		foreach ( $phrases as $ph ) {
			$r = self::find( $ph, false );
			if ( is_wp_error( $r ) ) {
				continue;
			}
			foreach ( $r as $hit ) {
				$hit['phrase'] = $ph;
				$out[]         = $hit;
			}
		}
		return $out;
	}

	/* =====================================================================
	 * 11. Ejemplos de fábrica de WPCode
	 * ================================================================== */

	/**
	 * ¿Es un ejemplo de fábrica de WPCode?
	 *
	 * @param string $code  Código.
	 * @param string $title Título.
	 * @return bool
	 */
	public static function is_wpcode_sample( $code, $title = '' ) {
		return (bool) preg_match( "/Thank you for reading this post, don.?t forget to subscribe|Display a message after the 1st paragraph|wpcode_sample|This is a sample snippet/i", (string) $code . ' ' . (string) $title );
	}

	/**
	 * Ejemplos de WPCode activos en la pestaña Código.
	 *
	 * @return array
	 */
	public static function active_samples() {
		$out = array();
		foreach ( OPRO_Snippets::all() as $s ) {
			if ( $s['active'] && self::is_wpcode_sample( $s['code'], $s['title'] ) ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	/* =====================================================================
	 * 12. Vigilante semanal
	 * ================================================================== */

	/**
	 * Programa o quita la revisión semanal.
	 */
	public static function schedule() {
		$on   = OPRO_Settings::on( 'watchdog' );
		$next = wp_next_scheduled( 'opro_watchdog' );
		if ( $on && ! $next ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', 'opro_watchdog' );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( 'opro_watchdog' );
		}
	}

	/**
	 * Revisión semanal: auditoría completa y email solo si aparece algo nuevo.
	 *
	 * @param bool $send Enviar el email (false = solo devolver el resumen, para probar).
	 * @return array
	 */
	public static function watchdog( $send = true ) {
		$prev     = OPRO_Audit::last_report();
		$prev_bad = array();
		foreach ( (array) ( $prev['checks'] ?? array() ) as $c ) {
			if ( in_array( $c['status'], array( 'fail', 'warn' ), true ) ) {
				$prev_bad[ $c['id'] ] = true;
			}
		}
		$audit  = new OPRO_Audit();
		$report = $audit->run();
		$new    = array();
		foreach ( (array) $report['checks'] as $c ) {
			if ( 'fail' === $c['status'] && ! isset( $prev_bad[ $c['id'] ] ) ) {
				$new[] = $c['title'] . ( $c['detail'] ? ' — ' . wp_strip_all_tags( $c['detail'] ) : '' );
			}
		}
		// Direcciones que empezaron a dar 404 muchas veces en la última semana.
		foreach ( OPRO_Redirects::log() as $path => $l ) {
			if ( (int) $l['count'] >= 10 && (int) $l['first'] > time() - 8 * DAY_IN_SECONDS ) {
				/* translators: 1: path, 2: count */
				$new[] = sprintf( __( 'Error 404 frecuente: %1$s (%2$d visitas). Redirigila en Optimizador Pro → Redirecciones.', 'optimizador-pro' ), $path, (int) $l['count'] );
			}
		}
		foreach ( self::analytics_issues() as $i ) {
			$new[] = $i['text'];
		}
		// PageSpeed semanal (con clave de API; sin clave Google limita mucho las consultas).
		if ( $send ) {
			// Vulnerabilidades nuevas, cambios de DNS, lista negra de Google y páginas de phishing.
			foreach ( OPRO_Guard::weekly() as $g ) {
				$new[] = $g;
			}
			if ( class_exists( 'OPRO_Backup' ) ) {
				foreach ( array_merge( OPRO_Backup::problems(), OPRO_Remote::problems() ) as $b ) {
					$new[] = $b;
				}
			}
		}
		if ( self::sitemap_check( true ) ) {
			$new[] = __( 'Hay un /sitemap.xml distinto del sitemap oficial (ver Asistente → Dos sitemaps distintos).', 'optimizador-pro' );
		}
		if ( $send && OPRO_Settings::get( 'psi_key' ) ) {
			$hist = self::psi_history();
			$prev = $hist ? end( $hist ) : null;
			$cur  = self::psi_measure();
			if ( ! is_wp_error( $cur ) && $prev ) {
				foreach ( array( 'm' => __( 'celular', 'optimizador-pro' ), 'd' => __( 'computadora', 'optimizador-pro' ) ) as $k => $lbl ) {
					if ( null !== $prev[ $k ] && null !== $cur[ $k ] && $prev[ $k ] - $cur[ $k ] >= 10 ) {
						$ch = self::changes_since( (int) $prev['time'] );
						/* translators: 1: device, 2: before, 3: now, 4: date, 5: changes */
						$new[] = sprintf( __( 'PageSpeed en %1$s bajó de %2$d a %3$d desde el %4$s. Cambios en ese período: %5$s', 'optimizador-pro' ), $lbl, $prev[ $k ], $cur[ $k ], wp_date( 'd/m', $prev['time'] ), $ch ? implode( '; ', $ch ) : __( 'ninguno registrado (puede ser contenido nuevo o un script externo)', 'optimizador-pro' ) );
					}
				}
			}
		}
		$new = array_values( array_unique( $new ) );
		if ( $send && $new ) {
			$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			/* translators: %s: site */
			$subject = sprintf( __( '[%s] Optimizador Pro encontró cosas nuevas para revisar', 'optimizador-pro' ), $site );
			$body    = __( 'La revisión semanal encontró esto (no estaba en la revisión anterior):', 'optimizador-pro' ) . "\n\n- " . implode( "\n- ", $new ) . "\n\n" . __( 'Detalles y arreglos con un clic:', 'optimizador-pro' ) . ' ' . admin_url( 'admin.php?page=' . OPRO_Admin::SLUG . '&tab=asistente' ) . "\n";
			wp_mail( get_option( 'admin_email' ), $subject, $body );
		}
		update_option(
			'opro_watchdog_last',
			array(
				'time'  => time(),
				'found' => $new,
			),
			false
		);
		return $new;
	}
	/* =====================================================================
	 * v1.4.2 · Direcciones de otro dominio (sitio de pruebas viejo, http)
	 * ================================================================== */

	/**
	 * Busca archivos y contenido que apuntan a wp-content de otro dominio o por http.
	 *
	 * @return array prefijo => [ count, where[] ]
	 */
	public static function foreign_urls() {
		global $wpdb;
		$own   = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$https = 0 === strpos( home_url(), 'https://' );
		$found = array();
		$scan  = function ( $text, $where ) use ( $own, $https, &$found ) {
			$text = str_replace( '\\/', '/', (string) $text );
			if ( ! preg_match_all( '#(https?)://([a-z0-9.\-]+)((?:/[a-z0-9._~\-]+)*?)/wp-content/#i', $text, $m, PREG_SET_ORDER ) ) {
				return;
			}
			foreach ( $m as $row ) {
				$host = preg_replace( '/^www\./', '', strtolower( $row[2] ) );
				$same = $host === $own;
				if ( $same && ( ! $https || 'https' === strtolower( $row[1] ) ) ) {
					continue; // Es el propio sitio, bien escrito.
				}
				if ( preg_match( '/(^|\.)(wordpress\.org|w\.org|gravatar\.com|wp\.com|googleapis\.com|gstatic\.com)$/', $host ) ) {
					continue;
				}
				$prefix = strtolower( $row[1] ) . '://' . $row[2] . $row[3];
				if ( ! isset( $found[ $prefix ] ) ) {
					$found[ $prefix ] = array(
						'count' => 0,
						'where' => array(),
						'http'  => $same,
					);
				}
				$found[ $prefix ]['count']++;
				if ( count( $found[ $prefix ]['where'] ) < 6 && ! in_array( $where, $found[ $prefix ]['where'], true ) ) {
					$found[ $prefix ]['where'][] = $where;
				}
			}
		};
		$up = wp_upload_dir( null, false );
		foreach ( array( 'elementor/css', 'elementor/google-fonts/css' ) as $sub ) {
			foreach ( (array) glob( trailingslashit( $up['basedir'] ) . $sub . '/*.css' ) as $i => $f ) {
				if ( $i > 400 ) {
					break;
				}
				$scan( (string) @file_get_contents( $f ), 'elementor/google-fonts/css' === $sub ? __( 'fuentes locales de Elementor', 'optimizador-pro' ) : __( 'CSS de Elementor', 'optimizador-pro' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			}
		}
		$scan( wp_json_encode( get_option( '_elementor_local_google_fonts' ) ), __( 'fuentes locales de Elementor', 'optimizador-pro' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( "SELECT p.post_title, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_status IN ('publish','private') AND m.meta_value LIKE '%wp-content%' LIMIT 300" );
		foreach ( (array) $rows as $r ) {
			$scan( $r->meta_value, sprintf( /* translators: %s: page */ __( 'Elementor: %s', 'optimizador-pro' ), $r->post_title ) );
		}
		$rows = $wpdb->get_results( "SELECT post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','private') AND post_type NOT IN ('revision','attachment') AND post_content LIKE '%wp-content%' LIMIT 300" );
		foreach ( (array) $rows as $r ) {
			$scan( $r->post_content, sprintf( /* translators: %s: page */ __( 'contenido: %s', 'optimizador-pro' ), $r->post_title ) );
		}
		// phpcs:enable
		uasort(
			$found,
			function ( $a, $b ) {
				return $b['count'] - $a['count'];
			}
		);
		set_transient( 'opro_foreign_urls', $found, DAY_IN_SECONDS );
		return $found;
	}

	/**
	 * Reemplaza una dirección vieja por la del sitio (Elementor, contenido y fuentes locales) y regenera.
	 *
	 * @param string $from Prefijo viejo (sin /wp-content).
	 * @return array|WP_Error
	 */
	public static function url_fix( $from ) {
		global $wpdb;
		$from = untrailingslashit( esc_url_raw( (string) $from ) );
		$to   = untrailingslashit( substr( content_url(), 0, -strlen( '/wp-content' ) ) );
		if ( ! $from || ! $to || $from === $to || ! preg_match( '#^https?://#', $from ) ) {
			return new WP_Error( 'opro_assist', __( 'Dirección inválida.', 'optimizador-pro' ) );
		}
		$known = get_transient( 'opro_foreign_urls' );
		if ( ! is_array( $known ) || ! isset( $known[ $from ] ) ) {
			return new WP_Error( 'opro_assist', __( 'Volvé a buscar antes de reemplazar (la lista cambió).', 'optimizador-pro' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$done = array();
		// 1) Contenido de Elementor (la herramienta oficial "Reemplazar URL", que respeta el formato JSON).
		if ( class_exists( '\Elementor\Utils' ) && method_exists( '\Elementor\Utils', 'replace_urls' ) ) {
			try {
				$msg    = \Elementor\Utils::replace_urls( $from . '/', $to . '/' );
				$done[] = __( 'Elementor: ', 'optimizador-pro' ) . wp_strip_all_tags( (string) $msg );
			} catch ( \Throwable $e ) {
				$done[] = __( 'Elementor no tenía nada para reemplazar', 'optimizador-pro' );
			}
		}
		// 2) Contenido clásico.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$n = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s", $from . '/', $to . '/', '%' . $wpdb->esc_like( $from . '/' ) . '%' ) );
		if ( $n ) {
			/* translators: %d: n */
			$done[] = sprintf( __( '%d entradas o páginas corregidas', 'optimizador-pro' ), $n );
		}
		// 3) Fuentes locales de Elementor (archivos CSS y su registro).
		$up    = wp_upload_dir( null, false );
		$files = 0;
		foreach ( (array) glob( trailingslashit( $up['basedir'] ) . 'elementor/google-fonts/css/*.css' ) as $f ) {
			$css = (string) file_get_contents( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false !== strpos( $css, $from . '/' ) ) {
				file_put_contents( $f, str_replace( $from . '/', $to . '/', $css ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				$files++;
			}
		}
		$opt = get_option( '_elementor_local_google_fonts' );
		if ( is_array( $opt ) ) {
			array_walk_recursive(
				$opt,
				function ( &$v ) use ( $from, $to ) {
					if ( is_string( $v ) ) {
						$v = str_replace( $from . '/', $to . '/', $v );
					}
				}
			);
			update_option( '_elementor_local_google_fonts', $opt );
		}
		if ( $files ) {
			/* translators: %d: n */
			$done[] = sprintf( __( '%d archivos de fuentes corregidos', 'optimizador-pro' ), $files );
		}
		// 4) Regenerar el CSS de Elementor y vaciar cachés.
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		delete_transient( 'opro_foreign_urls' );
		/* translators: 1: from, 2: to */
		OPRO_Changes::record( sprintf( __( 'Direcciones reemplazadas: %1$s → %2$s', 'optimizador-pro' ), $from, $to ), 'note', array(), $done );
		return array( 'changed' => $done );
	}

	/* =====================================================================
	 * v1.2 · Revisión automática después de cada cambio
	 * ================================================================== */

	/**
	 * Pide el inicio como un visitante (sin cookies ni caché).
	 *
	 * @return array [ ok, code, html, error ]
	 */
	public static function fetch_home() {
		$r = wp_remote_get(
			add_query_arg( 'opro_check', time(), home_url( '/' ) ),
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'sslverify'   => false,
				'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 OptimizadorPro-Check',
			)
		);
		if ( is_wp_error( $r ) ) {
			return array( 'ok' => false, 'code' => 0, 'html' => '', 'error' => $r->get_error_message() );
		}
		$body = (string) wp_remote_retrieve_body( $r );
		if ( self::is_challenge( $body ) ) {
			return array( 'ok' => false, 'code' => (int) wp_remote_retrieve_response_code( $r ), 'html' => '', 'error' => __( 'El hosting respondió con su pantalla de verificación anti-bots ("Un momento…") en lugar de la página, así que no se pudo revisar. No es un error del sitio.', 'optimizador-pro' ), 'challenge' => true );
		}
		return array( 'ok' => true, 'code' => (int) wp_remote_retrieve_response_code( $r ), 'html' => $body, 'error' => '' );
	}

	/**
	 * ¿Es la pantalla de verificación anti-bots del hosting o de Cloudflare en vez de la página?
	 *
	 * @param string $html HTML.
	 * @return bool
	 */
	public static function is_challenge( $html ) {
		$head = substr( (string) $html, 0, 20000 );
		return (bool) preg_match( '/wsidchk|sgcaptcha|<title>\s*(Un momento|Just a moment|One moment|Attention Required)|cf-chl-|challenge-platform|_Incapsula_Resource|captcha-delivery/i', $head ) && false === stripos( $head, 'wp-content' );
	}

	/**
	 * Huella de la home: medición, rotos, CSS peligroso y librerías repetidas.
	 *
	 * @param string $html HTML.
	 * @return array
	 */
	public static function fingerprint( $html ) {
		$uniq  = function ( $re ) use ( $html ) {
			return preg_match_all( $re, $html, $m ) ? array_values( array_unique( $m[0] ) ) : array();
		};
		$a     = OPRO_HTML_Analyzer::analyze( $html, home_url( '/' ) );
		$own   = wp_parse_url( home_url(), PHP_URL_HOST );
		$broke = array();
		$n     = 0;
		foreach ( (array) $a['resources'] as $r ) {
			if ( ! in_array( $r['tag'], array( 'iframe', 'script', 'link' ), true ) || $n >= 12 ) {
				continue;
			}
			$u = 0 === strpos( $r['url'], '//' ) ? 'https:' . $r['url'] : ( 0 === strpos( $r['url'], '/' ) ? untrailingslashit( home_url() ) . $r['url'] : $r['url'] );
			if ( wp_parse_url( $u, PHP_URL_HOST ) !== $own ) {
				continue;
			}
			$n++;
			$h = wp_remote_head( html_entity_decode( $u, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ), array( 'timeout' => 6, 'sslverify' => false ) );
			if ( ! is_wp_error( $h ) && (int) wp_remote_retrieve_response_code( $h ) >= 400 ) {
				// Algunos servidores no aceptan HEAD: se confirma con un GET corto.
				$h = wp_remote_get( html_entity_decode( $u, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ), array( 'timeout' => 6, 'sslverify' => false, 'limit_response_size' => 2048 ) );
			}
			if ( ! is_wp_error( $h ) && (int) wp_remote_retrieve_response_code( $h ) >= 400 ) {
				$broke[] = $r['tag'] . ' ' . preg_replace( '#^https?://[^/]+#', '', $u );
			}
		}
		return array(
			'ga4'     => $uniq( '/\bG-[A-Z0-9]{8,12}\b/' ),
			'gtm'     => $uniq( '/\bGTM-[A-Z0-9]{4,12}\b/' ),
			'gtm_x'   => preg_match_all( '/googletagmanager\.com\/gtm\.js/', $html ),
			'gtag_x'  => preg_match_all( '/googletagmanager\.com\/gtag\/js/', $html ),
			'broken'  => $broke,
			'css'     => $a['fixed_breakers'],
			'dup'     => array_keys( (array) $a['dup_libs'] ),
			'tpl'     => array_keys( (array) $a['template_texts'] ),
		);
	}

	/**
	 * Revisión después de un cambio: compara con la última revisión buena.
	 *
	 * @return array [ ok, problems, notes ]
	 */
	public static function postcheck() {
		delete_transient( 'opro_postcheck_' . get_current_user_id() );
		$h = self::fetch_home();
		if ( ! $h['ok'] ) {
			return array( 'ok' => false, 'problems' => array(), 'notes' => array( ! empty( $h['challenge'] ) ? $h['error'] . ' ' . __( 'Revisá el sitio en una ventana de incógnito.', 'optimizador-pro' ) : __( 'El servidor no pudo pedirse la home a sí mismo para revisarla (algunos hostings lo bloquean). Revisá el sitio en una ventana de incógnito.', 'optimizador-pro' ) ) );
		}
		$p = array();
		if ( $h['code'] >= 500 || false !== stripos( $h['html'], 'There has been a critical error' ) || false !== stripos( $h['html'], 'Ha habido un error crítico' ) || preg_match( '/<b>(Fatal|Parse) error<\/b>/i', $h['html'] ) ) {
			/* translators: %d: code */
			$p[] = sprintf( __( 'La home da error (%d) después del cambio. Deshacelo desde Arreglos automáticos → Historial o desactivá lo último que activaste.', 'optimizador-pro' ), $h['code'] );
			return array( 'ok' => false, 'problems' => $p, 'notes' => array() );
		}
		if ( false === stripos( $h['html'], '</html>' ) ) {
			$p[] = __( 'La home se corta antes de terminar (falta el cierre </html>): puede haber un error de PHP a mitad de página.', 'optimizador-pro' );
		}
		$now  = self::fingerprint( $h['html'] );
		$base = get_option( 'opro_postcheck_base', null );
		if ( is_array( $base ) ) {
			$guard  = get_option( 'opro_trk_guard' );
			$in_gtm = is_array( $guard ) ? (array) $guard['ga_in_gtm'] : array();
			foreach ( array_diff( $base['ga4'], $now['ga4'] ) as $id ) {
				if ( in_array( $id, $in_gtm, true ) && $now['gtm'] ) {
					continue; // Ya no está escrito en la página, pero se carga desde Tag Manager (falsa alarma).
				}
				/* translators: %s: id */
				$p[] = sprintf( __( 'Google Analytics %s dejó de cargar después del cambio.', 'optimizador-pro' ), $id );
			}
			foreach ( array_diff( $base['gtm'], $now['gtm'] ) as $id ) {
				/* translators: %s: id */
				$p[] = sprintf( __( 'Tag Manager %s dejó de cargar después del cambio.', 'optimizador-pro' ), $id );
			}
			foreach ( array_diff( $now['broken'], $base['broken'] ) as $b ) {
				/* translators: %s: resource */
				$p[] = sprintf( __( 'Recurso nuevo que da error: %s.', 'optimizador-pro' ), $b );
			}
			foreach ( array_diff( $now['css'], $base['css'] ) as $c ) {
				/* translators: %s: rule */
				$p[] = sprintf( __( 'CSS nuevo que puede romper menús y popups: %s.', 'optimizador-pro' ), $c );
			}
			foreach ( array_diff( $now['dup'], $base['dup'] ) as $d ) {
				/* translators: %s: library */
				$p[] = sprintf( __( 'Librería que ahora se carga dos veces: %s.', 'optimizador-pro' ), $d );
			}
			foreach ( array_diff( $now['tpl'], $base['tpl'] ) as $t ) {
				/* translators: %s: text */
				$p[] = sprintf( __( 'Texto de plantilla nuevo visible: "%s".', 'optimizador-pro' ), $t );
			}
		}
		if ( $now['gtm_x'] > 1 ) {
			$p[] = __( 'Tag Manager se carga más de una vez.', 'optimizador-pro' );
		}
		if ( $now['gtag_x'] > 1 ) {
			$p[] = __( 'Google Analytics (gtag.js) se carga más de una vez.', 'optimizador-pro' );
		}
		$p = array_values( array_unique( $p ) );
		if ( ! $p ) {
			update_option( 'opro_postcheck_base', $now, false );
		}
		return array( 'ok' => ! $p, 'problems' => $p, 'notes' => array() );
	}

	/* =====================================================================
	 * v1.2 · Scripts pesados de terceros
	 * ================================================================== */

	/**
	 * Scripts externos que cargan de entrada y pesan más de 50 KB.
	 *
	 * @return array|WP_Error
	 */
	public static function heavy_third_party() {
		$h = self::fetch_home();
		if ( ! $h['ok'] || 200 !== $h['code'] ) {
			return new WP_Error( 'opro_assist', __( 'No se pudo pedir la home para revisarla.', 'optimizador-pro' ) );
		}
		// Lo que ya está retrasado (plantillas y scripts dormidos) no cuenta.
		$html = preg_replace( '#<template\b[^>]*data-opro-delay[^>]*>.*?</template>#is', '', $h['html'] );
		$own  = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$out  = array();
		if ( preg_match_all( '#<script\b([^>]*)\bsrc=["\']([^"\']+)["\']([^>]*)>#i', $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $row ) {
				if ( preg_match( '/type=["\']opro\/delay/i', $row[1] . $row[3] ) ) {
					continue;
				}
				$u    = html_entity_decode( 0 === strpos( $row[2], '//' ) ? 'https:' . $row[2] : $row[2], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 );
				$host = preg_replace( '/^www\./', '', (string) wp_parse_url( $u, PHP_URL_HOST ) );
				if ( '' === $host || $host === $own || isset( $out[ $u ] ) ) {
					continue;
				}
				$r = wp_remote_get( $u, array( 'timeout' => 10, 'limit_response_size' => 3 * MB_IN_BYTES ) );
				if ( is_wp_error( $r ) ) {
					continue;
				}
				$len = strlen( (string) wp_remote_retrieve_body( $r ) );
				if ( $len > 50 * KB_IN_BYTES ) {
					$out[ $u ] = array(
						'url'     => $u,
						'host'    => $host,
						'bytes'   => $len,
						'pattern' => $host . (string) wp_parse_url( $u, PHP_URL_PATH ),
					);
				}
			}
		}
		uasort(
			$out,
			function ( $a, $b ) {
				return $b['bytes'] - $a['bytes'];
			}
		);
		set_transient( 'opro_heavy3p', array_values( $out ), DAY_IN_SECONDS );
		return array_values( $out );
	}

	/**
	 * Agrega un script a la lista de retraso (y activa "Retrasar scripts de terceros").
	 *
	 * @param string $pattern Parte de la URL.
	 * @return array|WP_Error
	 */
	public static function delay_script( $pattern ) {
		$pattern = trim( preg_replace( '#^https?://#', '', (string) $pattern ) );
		if ( strlen( $pattern ) < 5 ) {
			return new WP_Error( 'opro_assist', __( 'Dirección inválida.', 'optimizador-pro' ) );
		}
		$all  = OPRO_Settings::all();
		$list = trim( (string) $all['delay_list'] );
		if ( '' === $list ) {
			$list = OPRO_Speed::default_delay_list();
		}
		if ( false === stripos( $list, $pattern ) ) {
			$list .= "\n" . $pattern;
		}
		$all['delay_list']        = $list;
		$all['opt']['delay_third'] = 1;
		if ( ! empty( $all['test_opt'] ) ) {
			$all['test_opt']['delay_third'] = 1;
		}
		OPRO_Settings::save( $all );
		delete_transient( 'opro_heavy3p' );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		set_transient( 'opro_postcheck_' . get_current_user_id(), 1, 10 * MINUTE_IN_SECONDS );
		return array( 'changed' => array( $pattern ) );
	}

	/* =====================================================================
	 * v1.2 · Sitemaps duplicados
	 * ================================================================== */

	/**
	 * ¿Hay un /sitemap.xml aparte del sitemap oficial? ¿De dónde sale?
	 *
	 * @return array|null
	 */
	public static function sitemap_check( $fresh = false ) {
		if ( OPRO_SEO_GEO::seo_plugin_active() ) {
			return null;
		}
		$cached = $fresh ? false : get_transient( 'opro_sitemap_check' );
		if ( false !== $cached ) {
			return $cached ? $cached : null;
		}
		$res = self::sitemap_check_run();
		set_transient( 'opro_sitemap_check', $res ? $res : 0, 12 * HOUR_IN_SECONDS );
		return $res;
	}

	/**
	 * Revisión real (sin caché).
	 *
	 * @return array|null
	 */
	private static function sitemap_check_run() {
		$official = OPRO_SEO_GEO::sitemap_url();
		if ( false !== strpos( $official, '/sitemap.xml' ) ) {
			return null;
		}
		$r = wp_remote_get( home_url( '/sitemap.xml' ), array( 'timeout' => 10, 'redirection' => 0, 'sslverify' => false ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return null;
		}
		$body = (string) wp_remote_retrieve_body( $r );
		if ( ! preg_match( '/<(urlset|sitemapindex)\b/i', $body ) ) {
			return null;
		}
		$urls = preg_match_all( '#<loc>#i', $body );
		$file = ABSPATH . 'sitemap.xml';
		$src  = array();
		if ( file_exists( $file ) ) {
			$src[] = array(
				'kind'  => 'file',
				'title' => 'sitemap.xml',
				'where' => __( 'Archivo en la raíz del sitio', 'optimizador-pro' ),
			);
		} else {
			foreach ( self::functions_matching( '/sitemap\.xml|urlset/i' ) as $fn ) {
				$src[] = array(
					'kind'  => 'fn',
					'id'    => $fn['id'],
					'title' => $fn['title'],
					'where' => __( 'Funciones del sitio (PHP)', 'optimizador-pro' ),
				);
			}
			if ( ! $src ) {
				$found = self::find( 'sitemap.xml' );
				foreach ( is_wp_error( $found ) ? array() : $found as $f ) {
					$src[] = array(
						'kind'  => 'other',
						'title' => $f['title'],
						'where' => $f['where'],
						'url'   => $f['url'],
					);
				}
			}
		}
		return array(
			'official' => $official,
			'urls'     => $urls,
			'sources'  => $src,
		);
	}

	/**
	 * Funciones del sitio cuyo código coincide.
	 *
	 * @param string $re Expresión.
	 * @return array [ id, title, file ]
	 */
	public static function functions_matching( $re ) {
		$out = array();
		if ( ! class_exists( 'OPRO_Functions' ) ) {
			return $out;
		}
		foreach ( (array) glob( OPRO_Functions::dir() . 'snippets/wpcode-*.php' ) as $f ) {
			$txt = (string) file_get_contents( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( preg_match( $re, $txt ) && preg_match( '/wpcode-(\d+)\.php$/', $f, $m ) ) {
				$title = preg_match( '#/\*\*\s*\n\s*\*\s*([^\n]+)#', $txt, $t ) ? trim( $t[1] ) : 'WPCode #' . $m[1];
				$out[] = array(
					'id'    => (int) $m[1],
					'title' => $title,
					'file'  => $f,
				);
			}
		}
		return $out;
	}

	/**
	 * Deja solo el sitemap oficial: desactiva el generador viejo (archivo o función).
	 *
	 * @param string $kind file|fn.
	 * @param int    $id   Función (si es fn).
	 * @return array|WP_Error
	 */
	public static function sitemap_fix( $kind, $id = 0 ) {
		if ( 'file' === $kind ) {
			$f = ABSPATH . 'sitemap.xml';
			if ( ! file_exists( $f ) || ! @rename( $f, $f . '.bak' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename, PluginCheck.CodeAnalysis.WriteFile.ABSPATHDetected
				return new WP_Error( 'opro_assist', __( 'No se pudo renombrar el archivo (permisos).', 'optimizador-pro' ) );
			}
			$done = __( 'sitemap.xml renombrado a sitemap.xml.bak', 'optimizador-pro' );
		} else {
			$f = OPRO_Functions::dir() . 'snippets/wpcode-' . absint( $id ) . '.php';
			if ( ! file_exists( $f ) || ! @rename( $f, $f . '.off' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
				return new WP_Error( 'opro_assist', __( 'No se encontró esa función.', 'optimizador-pro' ) );
			}
			$done = __( 'Función desactivada (archivo .php.off: para volver, quitale el .off)', 'optimizador-pro' );
		}
		flush_rewrite_rules( false );
		delete_transient( 'opro_sitemap_check' );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return array( 'changed' => array( $done, __( '/sitemap.xml ahora redirige al sitemap oficial.', 'optimizador-pro' ) ) );
	}

	/* =====================================================================
	 * v1.2 · PageSpeed con historial
	 * ================================================================== */

	/**
	 * Historial guardado.
	 *
	 * @return array
	 */
	public static function psi_history() {
		$h = get_option( 'opro_psi_history', array() );
		return is_array( $h ) ? $h : array();
	}

	/**
	 * Mide celular y computadora y lo guarda.
	 *
	 * @return array|WP_Error Entrada.
	 */
	public static function psi_measure() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 150 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$m = OPRO_PageSpeed::run( 'mobile' );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		$d     = OPRO_PageSpeed::run( 'desktop' );
		$entry = array(
			'time' => time(),
			'm'    => isset( $m['scores']['performance'] ) ? (int) $m['scores']['performance'] : null,
			'd'    => ( ! is_wp_error( $d ) && isset( $d['scores']['performance'] ) ) ? (int) $d['scores']['performance'] : null,
		);
		$h   = self::psi_history();
		$h[] = $entry;
		update_option( 'opro_psi_history', array_slice( $h, -30 ), false );
		return $entry;
	}

	/**
	 * Qué cambió en el sitio desde una fecha (cambios del plugin, plugins y tema).
	 *
	 * @param int $since Fecha.
	 * @return string[]
	 */
	public static function changes_since( $since ) {
		$out = array();
		foreach ( OPRO_Changes::all() as $c ) {
			if ( $c['time'] > $since && empty( $c['undone'] ) ) {
				$out[] = $c['label'];
			}
		}
		if ( class_exists( 'OPRO_Activity' ) ) {
			foreach ( OPRO_Activity::all() as $e ) {
				if ( $e['time'] > $since && in_array( $e['type'], array( 'plugin', 'plugin_off', 'plugin_del', 'theme' ), true ) ) {
					$t     = OPRO_Activity::types();
					$out[] = ( isset( $t[ $e['type'] ] ) ? $t[ $e['type'] ][0] : $e['type'] ) . ': ' . $e['msg'];
				}
			}
		}
		$upd = get_option( 'opro_monitor_last_update', 0 );
		if ( is_numeric( $upd ) && (int) $upd > $since ) {
			$out[] = __( 'Actualizaciones de WordPress, plugins o temas', 'optimizador-pro' );
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 10 );
	}

	/**
	 * Gráfico SVG mínimo del historial.
	 *
	 * @param array $h Historial.
	 * @return string
	 */
	public static function psi_chart( $h ) {
		if ( count( $h ) < 2 ) {
			return '';
		}
		$w   = 560;
		$hh  = 140;
		$n   = count( $h );
		$pts = function ( $k ) use ( $h, $w, $hh, $n ) {
			$p = array();
			foreach ( array_values( $h ) as $i => $e ) {
				if ( null === $e[ $k ] ) {
					continue;
				}
				$p[] = round( 30 + $i * ( $w - 40 ) / max( 1, $n - 1 ) ) . ',' . round( 10 + ( 100 - $e[ $k ] ) * ( $hh - 30 ) / 100 );
			}
			return implode( ' ', $p );
		};
		$svg  = '<svg class="opro-psi-chart" viewBox="0 0 ' . $w . ' ' . $hh . '" role="img" aria-label="' . esc_attr__( 'Evolución de PageSpeed', 'optimizador-pro' ) . '">';
		foreach ( array( 90, 50 ) as $g ) {
			$y    = round( 10 + ( 100 - $g ) * ( $hh - 30 ) / 100 );
			$svg .= '<line x1="30" x2="' . ( $w - 10 ) . '" y1="' . $y . '" y2="' . $y . '" stroke="#dcdcde" stroke-dasharray="4 4"/><text x="2" y="' . ( $y + 4 ) . '" font-size="11" fill="#646970">' . $g . '</text>';
		}
		$svg .= '<polyline fill="none" stroke="#2271b1" stroke-width="2.5" points="' . esc_attr( $pts( 'm' ) ) . '"/>';
		$svg .= '<polyline fill="none" stroke="#00a32a" stroke-width="2.5" points="' . esc_attr( $pts( 'd' ) ) . '"/>';
		$first = reset( $h );
		$last  = end( $h );
		$svg  .= '<text x="30" y="' . ( $hh - 4 ) . '" font-size="11" fill="#646970">' . esc_html( wp_date( 'd/m', $first['time'] ) ) . '</text><text x="' . ( $w - 50 ) . '" y="' . ( $hh - 4 ) . '" font-size="11" fill="#646970">' . esc_html( wp_date( 'd/m', $last['time'] ) ) . '</text></svg>';
		return $svg . '<p class="opro-muted"><span style="color:#2271b1">■</span> ' . esc_html__( 'Celular', 'optimizador-pro' ) . ' &nbsp; <span style="color:#00a32a">■</span> ' . esc_html__( 'Computadora', 'optimizador-pro' ) . '</p>';
	}

	/**
	 * Indicador en la barra superior cuando el modo prueba está activo.
	 *
	 * @param WP_Admin_Bar $bar Barra.
	 */
	public static function admin_bar( $bar ) {
		if ( ! OPRO_Settings::test_mode() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'opro-test',
				'title' => '🧪 ' . __( 'Modo prueba', 'optimizador-pro' ),
				'href'  => admin_url( 'admin.php?page=' . OPRO_Admin::SLUG . '&tab=optimizaciones#opro-test' ),
				'meta'  => array( 'title' => __( 'Estás viendo optimizaciones en prueba (los visitantes no).', 'optimizador-pro' ) ),
			)
		);
	}
}
