<?php
/**
 * Salud SEO de todo el sitio (v2.6), al estilo del "Site Health" de Semrush:
 * pide cada página como un visitante y revisa títulos, descripciones, H1, texto, páginas casi iguales,
 * enlaces internos con nofollow y enlaces internos rotos. Trabaja por tandas cortas (hosting compartido).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Salud SEO.
 */
class OPRO_SiteHealth {

	const OPTION = 'opro_site_health';
	const MAX_LINKS = 400;

	/**
	 * Estado guardado.
	 *
	 * @return array
	 */
	public static function state() {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Resultado de la última revisión completa.
	 *
	 * @return array|null
	 */
	public static function result() {
		$s = self::state();
		return ! empty( $s['result'] ) ? $s['result'] : null;
	}

	/**
	 * Empieza una revisión.
	 */
	public static function start() {
		$ids = array();
		foreach ( OPRO_AEO::targets() as $p ) {
			$ids[] = (int) $p->ID;
		}
		$front = (int) get_option( 'page_on_front' );
		if ( ! $front ) {
			array_unshift( $ids, 0 ); // 0 = inicio con las últimas entradas.
		}
		$s = self::state();
		update_option(
			self::OPTION,
			array(
				'status' => 'pages',
				'ids'    => array_slice( array_values( array_unique( $ids ) ), 0, 70 ),
				'i'      => 0,
				'pages'  => array(),
				'links'  => array(),
				'li'     => 0,
				'result' => $s['result'] ?? null,
			),
			false
		);
	}

	/**
	 * Una tanda (unos 15 segundos).
	 *
	 * @return array [ done, msg ]
	 */
	public static function step() {
		$s = self::state();
		if ( empty( $s['status'] ) || 'done' === $s['status'] ) {
			self::start();
			$s = self::state();
		}
		$until = microtime( true ) + 15;
		if ( 'pages' === $s['status'] ) {
			while ( $s['i'] < count( $s['ids'] ) && microtime( true ) < $until ) {
				$id                 = (int) $s['ids'][ $s['i'] ];
				$url                = $id ? get_permalink( $id ) : home_url( '/' );
				$s['pages'][ $url ] = self::read_page( $url, $id );
				foreach ( $s['pages'][ $url ]['links'] as $l ) {
					if ( count( $s['links'] ) < self::MAX_LINKS || isset( $s['links'][ $l ] ) ) {
						$s['links'][ $l ]['from'][] = $url;
						$s['links'][ $l ]['code']   = $s['links'][ $l ]['code'] ?? null;
					}
				}
				unset( $s['pages'][ $url ]['links'] );
				$s['i']++;
			}
			if ( $s['i'] >= count( $s['ids'] ) ) {
				$s['status'] = 'links';
				// Las páginas revisadas ya tienen su código: no se vuelven a pedir.
				foreach ( $s['pages'] as $u => $pg ) {
					if ( isset( $s['links'][ $u ] ) ) {
						$s['links'][ $u ]['code'] = $pg['code'];
					}
				}
			}
			update_option( self::OPTION, $s, false );
			/* translators: 1: done, 2: total */
			return array( 'done' => false, 'msg' => sprintf( __( 'Revisando páginas: %1$d de %2$d…', 'optimizador-pro' ), $s['i'], count( $s['ids'] ) ) );
		}
		if ( 'links' === $s['status'] ) {
			$keys = array_keys( $s['links'] );
			while ( $s['li'] < count( $keys ) && microtime( true ) < $until ) {
				$u = $keys[ $s['li'] ];
				if ( null === $s['links'][ $u ]['code'] ) {
					$s['links'][ $u ]['code'] = self::status( $u );
				}
				$s['li']++;
			}
			if ( $s['li'] >= count( $keys ) ) {
				$s['result'] = self::analyze( $s['pages'], $s['links'] );
				$s['status'] = 'done';
				$s['pages']  = array();
				$s['links']  = array();
				update_option( self::OPTION, $s, false );
				if ( null === $s['result']['score'] ) {
					return array( 'done' => true, 'msg' => __( 'No se pudo leer ninguna página desde el servidor (protección anti-bots del hosting o bloqueo de pedidos al propio sitio). Mirá el detalle en la tarjeta.', 'optimizador-pro' ) );
				}
				/* translators: %d: score */
				return array( 'done' => true, 'msg' => sprintf( __( 'Listo. Salud SEO del sitio: %d %%.', 'optimizador-pro' ), $s['result']['score'] ) );
			}
			update_option( self::OPTION, $s, false );
			/* translators: 1: done, 2: total */
			return array( 'done' => false, 'msg' => sprintf( __( 'Probando enlaces internos: %1$d de %2$d…', 'optimizador-pro' ), $s['li'], count( $keys ) ) );
		}
		return array( 'done' => true, 'msg' => '' );
	}

	/**
	 * Código HTTP de una dirección interna (sin seguir redirecciones).
	 *
	 * @param string $u Dirección.
	 * @return int
	 */
	private static function status( $u ) {
		$args = array(
			'timeout'     => 8,
			'redirection' => 0,
			'sslverify'   => false,
			'user-agent'  => 'Mozilla/5.0 (compatible; OptimizadorPro-Check)',
		);
		$r    = wp_remote_head( $u, $args );
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		if ( in_array( $code, array( 0, 403, 405, 501 ), true ) ) {
			$r    = wp_remote_get( $u, $args + array( 'limit_response_size' => 20000 ) );
			$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		}
		return $code;
	}

	/**
	 * Lee una página como un visitante.
	 *
	 * @param string $url Dirección.
	 * @param int    $id  ID (0 = inicio).
	 * @return array
	 */
	public static function read_page( $url, $id ) {
		$r = wp_remote_get(
			add_query_arg( 'opro_check', '1', $url ),
			array(
				'timeout'     => 15,
				'redirection' => 2,
				'sslverify'   => false,
				'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36 OptimizadorPro-Check',
			)
		);
		$out = array(
			'id'       => $id,
			'code'     => 0,
			'title'    => '',
			'desc'     => '',
			'h1'       => array(),
			'words'    => 0,
			'nofollow' => 0,
			'noindex'  => false,
			'shingles' => array(),
			'links'    => array(),
			'blocked'  => false,
		);
		if ( is_wp_error( $r ) ) {
			return $out;
		}
		$out['code'] = (int) wp_remote_retrieve_response_code( $r );
		$html        = (string) wp_remote_retrieve_body( $r );
		if ( OPRO_Assist::is_challenge( $html ) ) {
			$out['blocked'] = true;
			return $out;
		}
		return array_merge( $out, self::parse_html( $html ) );
	}

	/**
	 * Extrae lo que importa del HTML (pública para poder probarla).
	 *
	 * @param string $html HTML.
	 * @return array
	 */
	public static function parse_html( $html ) {
		$out  = array();
		$text = function ( $t ) {
			return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $t ), ENT_QUOTES, 'UTF-8' ) ) );
		};
		$out['title'] = preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ? $text( $m[1] ) : '';
		$out['desc']  = '';
		if ( preg_match_all( '#<meta\s[^>]*>#i', $html, $mm ) ) {
			foreach ( $mm[0] as $tag ) {
				if ( preg_match( '#name=["\']description["\']#i', $tag ) && preg_match( '#content=["\']([^"\']*)["\']#i', $tag, $c ) ) {
					$out['desc'] = $text( $c[1] );
				}
				if ( preg_match( '#name=["\']robots["\']#i', $tag ) && preg_match( '#content=["\'][^"\']*noindex#i', $tag ) ) {
					$out['noindex'] = true;
				}
			}
		}
		$out['h1'] = array();
		if ( preg_match_all( '#<h1\b[^>]*>(.*?)</h1>#is', $html, $hm ) ) {
			foreach ( $hm[1] as $h ) {
				$out['h1'][] = mb_substr( $text( $h ), 0, 150 );
			}
		}
		// Cuerpo sin código, encabezado, pie ni menú (para contar palabras y comparar páginas).
		$body = preg_match( '#<body[^>]*>(.*)</body>#is', $html, $b ) ? $b[1] : $html;
		$body = preg_replace( '#<(script|style|noscript|svg|template|iframe|form)\b[^>]*>.*?</\1>#is', ' ', $body );
		$body = preg_replace( '#<(header|footer|nav)\b[^>]*>.*?</\1>#is', ' ', $body );
		$plain        = $text( preg_replace( '#<[^>]+>#', ' ', $body ) );
		$words        = $plain ? preg_split( '/\s+/u', mb_strtolower( $plain ) ) : array();
		$out['words'] = count( $words );
		$sh           = array();
		// Muestra de fragmentos de 3 palabras (1 de cada 4 por su hash): estima la similitud sin guardar todo.
		$nw = count( $words );
		for ( $i = 0; $i + 3 <= $nw && count( $sh ) < 600; $i++ ) {
			$h = crc32( implode( ' ', array_slice( $words, $i, 3 ) ) );
			if ( 0 === $h % 4 ) {
				$sh[ $h ] = 1;
			}
		}
		$out['shingles'] = array_keys( $sh );
		// Enlaces internos (y cuántos con nofollow).
		$host            = strtolower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$out['links']    = array();
		$out['nofollow'] = 0;
		if ( preg_match_all( '#<a\s[^>]*href=["\']([^"\'\#][^"\']*)["\'][^>]*>#i', $html, $am, PREG_SET_ORDER ) ) {
			foreach ( $am as $a ) {
				$u = html_entity_decode( $a[1], ENT_QUOTES );
				if ( preg_match( '#^(mailto|tel|javascript|whatsapp|data):#i', $u ) || preg_match( '/replytocom=|#respond$|comment-reply-link|cancel-comment-reply/i', $u . ' ' . $a[0] ) ) {
					continue; // Enlaces de los comentarios: WordPress los marca nofollow a propósito.
				}
				if ( 0 === strpos( $u, '//' ) ) {
					$u = 'https:' . $u;
				} elseif ( '/' === $u[0] ) {
					$u = home_url( $u );
				} elseif ( ! preg_match( '#^https?://#i', $u ) ) {
					continue;
				}
				$h = strtolower( preg_replace( '/^www\./', '', (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
				if ( $h !== $host ) {
					continue;
				}
				$path = (string) wp_parse_url( $u, PHP_URL_PATH );
				if ( preg_match( '#/(wp-admin|wp-login\.php|wp-json|feed|xmlrpc\.php|cdn-cgi)(/|$)|\.(jpe?g|png|gif|webp|avif|svg|pdf|zip|mp4|css|js)$#i', $path ) ) {
					continue;
				}
				if ( preg_match( '#\brel=["\'][^"\']*nofollow#i', $a[0] ) ) {
					$out['nofollow']++;
				}
				$q              = (string) wp_parse_url( $u, PHP_URL_QUERY );
				$clean          = strtok( $u, '#' );
				$out['links'][] = '' !== $q && preg_match( '/(^|&)(add-to-cart|replytocom|share|s)=/', $q ) ? strtok( $clean, '?' ) : $clean;
			}
		}
		$out['links'] = array_values( array_unique( $out['links'] ) );
		return $out;
	}

	/**
	 * Arma el informe.
	 *
	 * @param array $pages URL => datos.
	 * @param array $links URL => [ code, from ].
	 * @return array
	 */
	public static function analyze( $pages, $links ) {
		$ok      = array();
		$blocked = 0;
		foreach ( $pages as $u => $p ) {
			if ( ! empty( $p['blocked'] ) || 0 === (int) $p['code'] ) {
				$blocked++; // Anti-bots del hosting o el servidor no se pudo pedir a sí mismo: no se juzga la página.
			} elseif ( 200 === (int) $p['code'] && empty( $p['noindex'] ) ) {
				$ok[ $u ] = $p;
			}
		}
		$group = function ( $field ) use ( $ok ) {
			$g = array();
			foreach ( $ok as $u => $p ) {
				$v = mb_strtolower( trim( (string) $p[ $field ] ) );
				if ( '' !== $v ) {
					$g[ $v ][] = $u;
				}
			}
			return array_values(
				array_filter(
					$g,
					function ( $x ) {
						return count( $x ) > 1;
					}
				)
			);
		};
		$issues = array(
			'broken'     => array(),
			'page_error' => array(),
			'dup_title'  => $group( 'title' ),
			'dup_desc'   => $group( 'desc' ),
			'no_desc'    => array(),
			'no_h1'      => array(),
			'multi_h1'   => array(),
			'thin'       => array(),
			'near_dup'   => array(),
			'nofollow'   => array(),
			'long_title' => array(),
		);
		foreach ( $pages as $u => $p ) {
			if ( empty( $p['blocked'] ) && 0 !== (int) $p['code'] && 200 !== (int) $p['code'] ) {
				$issues['page_error'][] = array( $u, (int) $p['code'] );
			}
		}
		foreach ( $ok as $u => $p ) {
			if ( '' === $p['desc'] ) {
				$issues['no_desc'][] = $u;
			}
			if ( ! $p['h1'] ) {
				$issues['no_h1'][] = $u;
			} elseif ( count( $p['h1'] ) > 1 ) {
				$issues['multi_h1'][] = array( $u, count( $p['h1'] ) );
			}
			if ( $p['words'] < 200 ) {
				$issues['thin'][] = array( $u, (int) $p['words'] );
			}
			if ( $p['nofollow'] > 0 ) {
				$issues['nofollow'][] = array( $u, (int) $p['nofollow'] );
			}
			if ( mb_strlen( $p['title'] ) > 65 ) {
				$issues['long_title'][] = array( $u, mb_strlen( $p['title'] ) );
			}
		}
		// Páginas casi iguales: se descartan los fragmentos que se repiten en más de la mitad de las páginas (plantilla).
		$df = array();
		foreach ( $ok as $p ) {
			foreach ( $p['shingles'] as $h ) {
				$df[ $h ] = ( $df[ $h ] ?? 0 ) + 1;
			}
		}
		$lim  = max( 3, (int) ceil( count( $ok ) / 2 ) );
		$sets = array();
		foreach ( $ok as $u => $p ) {
			$set = array();
			foreach ( $p['shingles'] as $h ) {
				if ( $df[ $h ] < $lim ) {
					$set[ $h ] = 1;
				}
			}
			if ( count( $set ) >= 10 ) {
				$sets[ $u ] = $set;
			}
		}
		$urls = array_keys( $sets );
		$n    = count( $urls );
		for ( $i = 0; $i < $n; $i++ ) {
			for ( $j = $i + 1; $j < $n; $j++ ) {
				$a     = $sets[ $urls[ $i ] ];
				$b     = $sets[ $urls[ $j ] ];
				$inter = count( array_intersect_key( $a, $b ) );
				// Cuánto del texto de la página más corta está también en la otra.
				$sim = $inter / max( 1, min( count( $a ), count( $b ) ) );
				$jac = $inter / max( 1, count( $a ) + count( $b ) - $inter );
				if ( $sim >= 0.6 && $jac >= 0.4 ) { // v2.7: también parecidas en tamaño (una página que resume a otra no es un duplicado).
					$issues['near_dup'][] = array( $urls[ $i ], $urls[ $j ], (int) round( $sim * 100 ) );
				}
			}
		}
		foreach ( $links as $u => $l ) {
			$c = (int) $l['code'];
			if ( 0 === $c || 404 === $c || 410 === $c || $c >= 500 ) {
				$issues['broken'][] = array(
					'url'     => $u,
					'code'    => $c,
					'from'    => array_slice( array_values( array_unique( $l['from'] ) ), 0, 10 ),
					'suggest' => 404 === $c || 410 === $c ? self::suggest_target( $u ) : '',
				);
			}
		}
		// Puntaje: errores pesan más que advertencias (parecido a Semrush).
		$err  = count( $issues['broken'] ) + count( $issues['page_error'] ) + count( $issues['dup_title'] ) + count( $issues['dup_desc'] ) + count( $issues['near_dup'] );
		$warn = count( $issues['no_desc'] ) + count( $issues['no_h1'] ) + count( $issues['multi_h1'] ) + count( $issues['thin'] ) + count( $issues['nofollow'] ) + count( $issues['long_title'] );
		$np   = max( 1, count( $pages ) - $blocked );
		$score = (int) max( 0, min( 100, round( 100 - 100 * ( 2 * $err + 0.5 * $warn ) / ( $np * 3 ) ) ) );
		return array(
			'time'    => time(),
			'pages'   => count( $pages ),
			'ok'      => count( $ok ),
			'blocked' => $blocked,
			'links'   => count( $links ),
			'errors'  => $err,
			'warns'   => $warn,
			'score'   => $ok ? $score : null, // Sin páginas leídas no hay puntaje.
			'issues'  => $issues,
		);
	}

	/**
	 * Página publicada que probablemente reemplaza a una dirección rota (por el final de la ruta).
	 *
	 * @param string $url Dirección rota.
	 * @return string
	 */
	public static function suggest_target( $url ) {
		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		$last = sanitize_title( basename( $path ) );
		if ( strlen( $last ) < 3 ) {
			return '';
		}
		$q = get_posts(
			array(
				'name'             => $last,
				'post_type'        => 'any',
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'suppress_filters' => true,
			)
		);
		if ( $q ) {
			$to = get_permalink( $q[0] );
			return untrailingslashit( $to ) !== untrailingslashit( $url ) ? $to : '';
		}
		$words = array_filter( explode( '-', $last ), function ( $w ) {
			return strlen( $w ) > 3;
		} );
		if ( ! $words ) {
			return '';
		}
		$q = get_posts(
			array(
				's'                => implode( ' ', array_slice( $words, 0, 4 ) ),
				'post_type'        => array( 'page', 'post', 'product' ),
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'suppress_filters' => true,
			)
		);
		return $q ? get_permalink( $q[0] ) : '';
	}

	/**
	 * Redirige una dirección rota (con registro en Redirecciones, que se puede borrar).
	 *
	 * @param string $from Dirección rota.
	 * @param string $to   Destino.
	 * @return array|WP_Error
	 */
	public static function fix_broken( $from, $to ) {
		$r = OPRO_Redirects::add( $from, $to, 301, __( 'Enlace roto (Salud SEO)', 'optimizador-pro' ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		self::forget( 'broken', $from );
		/* translators: 1: from, 2: to */
		return array( 'changed' => array( sprintf( __( 'Listo: %1$s ahora lleva a %2$s (se puede borrar en Redirecciones).', 'optimizador-pro' ), $from, $to ) ) );
	}

	/**
	 * Saca un problema resuelto del informe.
	 *
	 * @param string $type Tipo.
	 * @param string $url  Dirección.
	 */
	private static function forget( $type, $url ) {
		$s = self::state();
		if ( empty( $s['result']['issues'][ $type ] ) ) {
			return;
		}
		$s['result']['issues'][ $type ] = array_values(
			array_filter(
				$s['result']['issues'][ $type ],
				function ( $x ) use ( $url ) {
					$u = is_array( $x ) ? ( $x['url'] ?? $x[0] ) : $x;
					return $u !== $url;
				}
			)
		);
		update_option( self::OPTION, $s, false );
	}

	/**
	 * ¿Se pueden escribir descripciones desde el plugin?
	 *
	 * @return string rank_math|yoast|opro|'' (no se puede: no hay plugin de SEO ni "SEO propio").
	 */
	public static function desc_target() {
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return 'rank_math';
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		return OPRO_SEO_Meta::active() ? 'opro' : '';
	}

	/**
	 * Escribe la descripción que falta en cada página (primer párrafo de la página, hasta 155 caracteres).
	 *
	 * @return array|WP_Error
	 */
	public static function fill_descriptions() {
		$target = self::desc_target();
		if ( '' === $target ) {
			return new WP_Error( 'opro', __( 'Para escribir descripciones hace falta un plugin de SEO (Rank Math o Yoast) o activar "SEO propio" en la pestaña SEO y GEO.', 'optimizador-pro' ) );
		}
		$res = self::result();
		$key = array(
			'rank_math' => 'rank_math_description',
			'yoast'     => '_yoast_wpseo_metadesc',
			'opro'      => '_opro_desc',
		)[ $target ];
		$rows = array();
		foreach ( $res ? $res['issues']['no_desc'] : array() as $u ) {
			$id = (int) url_to_postid( $u );
			if ( ! $id || '' !== trim( (string) get_post_meta( $id, $key, true ) ) ) {
				continue;
			}
			$text = self::desc_from( get_post( $id ) );
			if ( '' === $text ) {
				continue;
			}
			update_post_meta( $id, $key, $text );
			$rows[] = array(
				'post_id' => $id,
				'key'     => $key,
				'old'     => OPRO_Changes::MISSING,
				'new'     => $text,
			);
			self::forget( 'no_desc', $u );
		}
		if ( ! $rows ) {
			return new WP_Error( 'opro', __( 'No encontré texto suficiente en esas páginas para escribir la descripción: completalas a mano.', 'optimizador-pro' ) );
		}
		/* translators: %d: n */
		OPRO_Changes::record( sprintf( __( 'Descripciones escritas (Salud SEO): %d páginas', 'optimizador-pro' ), count( $rows ) ), 'postmeta', $rows, wp_list_pluck( array_slice( $rows, 0, 3 ), 'new' ) );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		/* translators: %d: n */
		return array( 'changed' => array( sprintf( __( 'Escribí %d descripciones con el primer párrafo de cada página. Revisalas cuando puedas: se pueden deshacer.', 'optimizador-pro' ), count( $rows ) ) ) );
	}

	/**
	 * Descripción a partir del contenido (frases completas, 70 a 155 caracteres).
	 *
	 * @param WP_Post|null $p Página.
	 * @return string
	 */
	public static function desc_from( $p ) {
		if ( ! $p ) {
			return '';
		}
		$d   = OPRO_AEO::parse( $p );
		$txt = '';
		foreach ( $d['paras'] as $para ) {
			if ( mb_strlen( $para ) >= 60 ) {
				$txt = $para;
				break;
			}
		}
		if ( '' === $txt ) {
			return '';
		}
		if ( mb_strlen( $txt ) <= 155 ) {
			return $txt;
		}
		$cut = '';
		foreach ( preg_split( '/(?<=[.!?])\s+/u', $txt ) as $s ) {
			if ( mb_strlen( trim( $cut . ' ' . $s ) ) > 155 ) {
				break;
			}
			$cut = trim( $cut . ' ' . $s );
		}
		if ( mb_strlen( $cut ) >= 70 ) {
			return $cut;
		}
		$cut = mb_substr( $txt, 0, 152 );
		return rtrim( mb_substr( $cut, 0, (int) mb_strrpos( $cut, ' ' ) ), ' ,;:' ) . '…';
	}
}
