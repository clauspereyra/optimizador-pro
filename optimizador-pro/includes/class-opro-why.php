<?php
/**
 * Qué frena el puntaje (v2.19): lee el informe completo de Google y dice cuántos puntos se pierden, por qué y quién los causa.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Why {

	const PAGES = 'opro_psi_pages';

	/**
	 * Métricas que hacen el puntaje.
	 *
	 * @return array id => [ sigla, nombre en criollo ]
	 */
	private static function metrics() {
		return array(
			'largest-contentful-paint' => array( 'LCP', __( 'Tarda en aparecer lo principal', 'optimizador-pro' ) ),
			'total-blocking-time'      => array( 'TBT', __( 'La página se traba mientras carga', 'optimizador-pro' ) ),
			'cumulative-layout-shift'  => array( 'CLS', __( 'El contenido salta', 'optimizador-pro' ) ),
			'first-contentful-paint'   => array( 'FCP', __( 'Tarda en verse algo', 'optimizador-pro' ) ),
			'speed-index'              => array( 'SI', __( 'Se completa de a poco', 'optimizador-pro' ) ),
		);
	}

	/**
	 * Número seguro.
	 *
	 * @param mixed $v Valor.
	 * @return float
	 */
	private static function num( $v ) {
		return is_numeric( $v ) ? (float) $v : 0.0;
	}

	/**
	 * Suma al dueño de una dirección.
	 *
	 * @param array  $list Lista (por referencia): dueño => [ n, bytes, ms, ejemplo ].
	 * @param string $url  Dirección.
	 * @param float  $b    Bytes.
	 * @param float  $ms   Milisegundos.
	 * @param string $page Página medida.
	 */
	private static function sum( &$list, $url, $b, $ms, $page ) {
		$url = (string) $url;
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return; // "Unattributable" o un bloque en línea.
		}
		$o = untrailingslashit( strtok( $url, '?#' ) ) === untrailingslashit( strtok( $page, '?#' ) ) ? 'inline' : OPRO_Weight::owner( $url )[0];
		if ( ! isset( $list[ $o ] ) ) {
			$list[ $o ] = array( 0, 0, 0, '', 0 );
		}
		$list[ $o ][0]++;
		$list[ $o ][1] += $b;
		$list[ $o ][2] += $ms;
		if ( '' === $list[ $o ][3] || $b + $ms > $list[ $o ][4] ) {
			$list[ $o ][3] = mb_substr( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ), 0, 80 );
			$list[ $o ][4] = $b + $ms;
		}
	}

	/**
	 * Los que más pesan primero.
	 *
	 * @param array $list Lista.
	 * @param int   $by   1 bytes, 2 ms.
	 * @param int   $max  Cuántos.
	 * @return array
	 */
	private static function top( $list, $by, $max = 6 ) {
		uasort(
			$list,
			function ( $a, $b ) use ( $by ) {
				return $b[ $by ] <=> $a[ $by ];
			}
		);
		return array_slice( $list, 0, $max, true );
	}

	/**
	 * Primer elemento de la página que nombra una auditoría.
	 *
	 * @param array $audit Auditoría.
	 * @return array|null [ html, texto ]
	 */
	private static function node( $audit ) {
		foreach ( (array) ( $audit['details']['items'] ?? array() ) as $i ) {
			foreach ( array( $i, $i['node'] ?? null, $i['items'][0]['node'] ?? null ) as $n ) {
				if ( is_array( $n ) && ! empty( $n['snippet'] ) ) {
					return array( mb_substr( (string) $n['snippet'], 0, 400 ), mb_substr( (string) ( $n['nodeLabel'] ?? '' ), 0, 80 ) );
				}
			}
		}
		return null;
	}

	/**
	 * Saca del informe de Google solo lo que hace falta (el informe completo pesa cientos de KB).
	 *
	 * @param array  $lh   Informe (lighthouseResult).
	 * @param string $page Página medida.
	 * @return array
	 */
	public static function facts( $lh, $page ) {
		$a     = isset( $lh['audits'] ) && is_array( $lh['audits'] ) ? $lh['audits'] : array();
		$page  = isset( $lh['finalDisplayedUrl'] ) ? (string) $lh['finalDisplayedUrl'] : $page;
		$items = function ( $id ) use ( $a ) {
			$i = $a[ $id ]['details']['items'] ?? array();
			return is_array( $i ) ? array_filter( $i, 'is_array' ) : array();
		};
		$save  = function ( $id, $m ) use ( $a ) {
			return self::num( $a[ $id ]['metricSavings'][ $m ] ?? 0 );
		};
		$f = array( 'm' => array(), 'score' => isset( $lh['categories']['performance']['score'] ) ? (int) round( 100 * $lh['categories']['performance']['score'] ) : null );
		foreach ( (array) ( $lh['categories']['performance']['auditRefs'] ?? array() ) as $r ) {
			$id = $r['id'] ?? '';
			if ( isset( self::metrics()[ $id ], $a[ $id ]['score'] ) && ! empty( $r['weight'] ) ) {
				$f['m'][ $id ] = array(
					'v'    => self::num( $a[ $id ]['numericValue'] ?? 0 ),
					's'    => (float) $a[ $id ]['score'],
					'w'    => (float) $r['weight'],
					'goal' => self::num( $a[ $id ]['scoringOptions']['p10'] ?? 0 ),
				);
			}
		}

		// CSS y JS que frenan el primer dibujo.
		$css = array();
		$js  = array();
		foreach ( $items( isset( $a['render-blocking-insight'] ) ? 'render-blocking-insight' : 'render-blocking-resources' ) as $i ) {
			$u = (string) ( $i['url'] ?? '' );
			if ( preg_match( '/\.js$/i', (string) wp_parse_url( $u, PHP_URL_PATH ) ) ) {
				self::sum( $js, $u, self::num( $i['totalBytes'] ?? 0 ), self::num( $i['wastedMs'] ?? 0 ), $page );
			} else {
				self::sum( $css, $u, self::num( $i['totalBytes'] ?? 0 ), self::num( $i['wastedMs'] ?? 0 ), $page );
			}
		}
		$f['css']   = self::top( $css, array_sum( array_column( $css, 2 ) ) > 0 ? 2 : 1 );
		$f['js']    = self::top( $js, array_sum( array_column( $js, 2 ) ) > 0 ? 2 : 1 );
		$f['block'] = max( $save( 'render-blocking-insight', 'FCP' ), $save( 'render-blocking-insight', 'LCP' ), $save( 'render-blocking-resources', 'FCP' ) );

		// Quién traba el navegador: lo que pasa de 50 ms en cada tarea es lo que cuenta Google.
		$cpu = array();
		foreach ( $items( 'long-tasks' ) as $i ) {
			self::sum( $cpu, $i['url'] ?? '', 0, max( 0, self::num( $i['duration'] ?? 0 ) - 50 ), $page );
		}
		if ( ! $cpu ) {
			foreach ( $items( 'bootup-time' ) as $i ) {
				self::sum( $cpu, $i['url'] ?? '', 0, self::num( $i['scripting'] ?? 0 ), $page );
			}
		}
		$f['cpu'] = self::top( $cpu, 2 );

		// Código que se baja y no se usa.
		$dead = array();
		foreach ( array( 'unused-javascript', 'unused-css-rules' ) as $id ) {
			foreach ( $items( $id ) as $i ) {
				self::sum( $dead, $i['url'] ?? '', self::num( $i['wastedBytes'] ?? 0 ), 0, $page );
			}
		}
		$f['dead'] = self::top( $dead, 1 );

		// La imagen (o el texto) principal y en qué se va el tiempo.
		$f['lcp'] = self::node( $a['lcp-breakdown-insight'] ?? array() );
		foreach ( array( 'lcp-discovery-insight', 'largest-contentful-paint-element' ) as $id ) {
			$f['lcp'] = $f['lcp'] ? $f['lcp'] : self::node( $a[ $id ] ?? array() );
		}
		$f['parts'] = array();
		foreach ( $items( 'lcp-breakdown-insight' ) as $t ) {
			foreach ( (array) ( $t['items'] ?? array() ) as $i ) {
				if ( isset( $i['subpart'], $i['duration'] ) ) {
					$f['parts'][ (string) $i['subpart'] ] = (int) round( self::num( $i['duration'] ) );
				}
			}
		}
		$f['lazy'] = false;
		foreach ( $items( 'lcp-discovery-insight' ) as $t ) {
			$f['lazy'] = $f['lazy'] || ( isset( $t['items']['eagerlyLoaded']['value'] ) && ! $t['items']['eagerlyLoaded']['value'] );
		}

		// Imágenes más pesadas de lo necesario.
		$f['img'] = array();
		foreach ( $items( 'image-delivery-insight' ) as $i ) {
			if ( ! empty( $i['url'] ) && self::num( $i['wastedBytes'] ?? 0 ) > 10000 ) {
				$f['img'][] = array( mb_substr( (string) $i['url'], 0, 400 ), (int) self::num( $i['totalBytes'] ?? 0 ), (int) self::num( $i['wastedBytes'] ) );
			}
		}
		$f['img'] = array_slice( $f['img'], 0, 5 );

		// Qué se mueve.
		$f['cls'] = array();
		foreach ( $items( 'cls-culprits-insight' ) as $t ) {
			foreach ( (array) ( $t['items'] ?? array() ) as $i ) {
				if ( empty( $i['node']['snippet'] ) || self::num( $i['score'] ?? 0 ) < 0.005 ) {
					continue;
				}
				$why = array();
				foreach ( (array) ( $i['subItems']['items'] ?? array() ) as $s ) {
					$x     = $s['extra'] ?? array();
					$why[] = ! empty( $x['snippet'] ) && 0 === stripos( $x['snippet'], '<img' ) ? 'img' : ( preg_match( '/\.(woff2?|ttf|otf)(\?|$)/i', (string) ( $x['value'] ?? '' ) ) ? 'font' : 'frame' );
				}
				$f['cls'][] = array( mb_substr( (string) $i['node']['snippet'], 0, 200 ), mb_substr( (string) ( $i['node']['nodeLabel'] ?? '' ), 0, 80 ), self::num( $i['score'] ), array_values( array_unique( $why ) ) );
			}
		}
		usort( $f['cls'], function ( $x, $y ) { return $y[2] <=> $x[2]; } );
		$f['cls'] = array_slice( $f['cls'], 0, 4 );

		// Servidor.
		$d         = $a['document-latency-insight']['details']['debugData'] ?? array();
		$f['ttfb'] = (int) self::num( $d['serverResponseTime'] ?? ( $a['server-response-time']['numericValue'] ?? 0 ) );
		$f['redir'] = (int) self::num( $d['redirectDuration'] ?? 0 );
		$f['gzip'] = ! isset( $a['document-latency-insight']['details']['items']['usesCompression']['value'] ) || $a['document-latency-insight']['details']['items']['usesCompression']['value'];

		// Descargas pesadas y Analytics cargado dos veces.
		$f['big'] = array();
		$f['dup'] = array();
		$ext      = array();
		$tags     = array();
		foreach ( $items( 'network-requests' ) as $i ) {
			$u = (string) ( $i['url'] ?? '' );
			$b = self::num( $i['transferSize'] ?? 0 );
			self::sum( $ext, $u, $b, 0, $page );
			if ( preg_match( '#googletagmanager\.com/(gtm|gtag/js)[^?]*\?(?:.*&)?id=([A-Z0-9-]+)#', $u, $m ) ) {
				$tags[ $m[2] ] = ( $tags[ $m[2] ] ?? 0 ) + 1;
			}
		}
		foreach ( $tags as $id => $n ) {
			if ( $n > 1 ) {
				$f['dup'][] = $id;
			}
		}
		foreach ( $items( 'total-byte-weight' ) as $i ) {
			if ( self::num( $i['totalBytes'] ?? 0 ) > 300 * KB_IN_BYTES ) {
				$f['big'][] = array( mb_substr( (string) ( $i['url'] ?? '' ), 0, 400 ), (int) $i['totalBytes'] );
			}
		}
		$f['big']   = array_slice( $f['big'], 0, 5 );
		$f['total'] = (int) self::num( $a['total-byte-weight']['numericValue'] ?? 0 );
		$f['ext']   = array_filter(
			self::top( $ext, 1, 8 ),
			function ( $x, $o ) {
				return 0 === strpos( $o, 'external:' ) && $x[1] > 500 * KB_IN_BYTES;
			},
			ARRAY_FILTER_USE_BOTH
		);

		$f['anim'] = count( $items( 'non-composited-animations' ) );
		$f['dom']  = (int) self::num( $a['dom-size-insight']['details']['debugData']['totalElements'] ?? ( $a['dom-size']['numericValue'] ?? 0 ) );
		return $f;
	}

	/**
	 * Resultados de otras páginas.
	 *
	 * @return array
	 */
	public static function pages() {
		$v = get_option( self::PAGES, array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Guarda la medición de una página que no es el inicio (las últimas 8).
	 *
	 * @param string $url      Página.
	 * @param string $strategy mobile|desktop.
	 * @param array  $result   Resultado.
	 */
	public static function keep( $url, $strategy, $result ) {
		$p   = self::pages();
		$k   = md5( untrailingslashit( $url ) );
		$old = isset( $p[ $k ] ) ? $p[ $k ] : array();
		unset( $p[ $k ] );
		$old[ $strategy ] = $result;
		$p[ $k ]          = $old;
		update_option( self::PAGES, array_slice( $p, -8, null, true ), false );
	}

	/**
	 * Página elegida en la pestaña (solo del propio sitio).
	 *
	 * @param string $raw Dirección pedida.
	 * @return string
	 */
	public static function page( $raw ) {
		$raw = esc_url_raw( trim( (string) $raw ) );
		$h   = function ( $u ) {
			return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
		};
		return $raw && $h( $raw ) === $h( home_url( '/' ) ) ? $raw : home_url( '/' );
	}

	/**
	 * ¿Es el inicio?
	 *
	 * @param string $url Dirección.
	 * @return bool
	 */
	public static function is_home( $url ) {
		return untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) );
	}

	/**
	 * Mediciones de una página.
	 *
	 * @param string $url Página.
	 * @return array estrategia => resultado
	 */
	public static function results( $url ) {
		return self::is_home( $url ) ? OPRO_PageSpeed::saved() : ( self::pages()[ md5( untrailingslashit( $url ) ) ] ?? array() );
	}

	/* =====================================================================
	 * De los datos a las causas
	 * ================================================================== */

	/**
	 * Tamaño.
	 *
	 * @param float $b Bytes.
	 * @return string
	 */
	private static function sz( $b ) {
		return (string) size_format( max( 1, (int) $b ), $b >= MB_IN_BYTES ? 1 : 0 );
	}

	/**
	 * Milisegundos o segundos.
	 *
	 * @param float $ms Milisegundos.
	 * @return string
	 */
	private static function ms( $ms ) {
		return $ms >= 1000 ? number_format_i18n( $ms / 1000, 1 ) . ' s' : number_format_i18n( round( $ms ) ) . ' ms';
	}

	/**
	 * Lista de culpables con nombre.
	 *
	 * @param array $list Dueños.
	 * @param int   $by   1 bytes, 2 ms, 3 los dos.
	 * @return array [ nombre, medida ]
	 */
	private static function who( $list, $by ) {
		static $names = null;
		$names = null === $names ? OPRO_Weight::plugin_names() : $names;
		$known = array(
			'external:googletagmanager.com' => 'Google Tag Manager / Analytics',
			'external:google-analytics.com' => 'Google Analytics',
			'external:connect.facebook.net' => __( 'Píxel de Meta', 'optimizador-pro' ),
			'external:clarity.ms'           => 'Microsoft Clarity',
			'inline'                        => __( 'La propia página (código en línea)', 'optimizador-pro' ),
		);
		$out   = array();
		foreach ( $list as $o => $x ) {
			if ( 2 === $by ? $x[2] < 10 : $x[1] <= 0 ) {
				continue;
			}
			$x[3] = 'js' === $x[3] ? '' : $x[3]; // gtag/js no dice nada.
			$size = 2 === $by ? self::ms( $x[2] ) : ( 3 === $by && $x[2] >= 10 ? self::ms( $x[2] ) . ' · ' : '' ) . self::sz( $x[1] );
			/* translators: %d: files */
			$n     = $x[0] > 1 ? ' · ' . sprintf( _n( '%d archivo', '%d archivos', $x[0], 'optimizador-pro' ), $x[0] ) : ( $x[3] && 'inline' !== $o ? ' · ' . $x[3] : '' );
			$out[] = array( isset( $known[ $o ] ) ? $known[ $o ] : OPRO_Weight::label( $o, $names ), $size . ( 2 === $by && 'inline' === $o ? '' : $n ) );
		}
		return array_slice( $out, 0, 5 );
	}

	/**
	 * Archivos sueltos con nombre.
	 *
	 * @param array $files [ url, bytes, sobra? ].
	 * @return array
	 */
	private static function files( $files ) {
		$out = array();
		foreach ( $files as $x ) {
			/* translators: 1: size, 2: wasted */
			$out[] = array( mb_substr( rawurldecode( basename( (string) wp_parse_url( $x[0], PHP_URL_PATH ) ) ), 0, 70 ), isset( $x[2] ) ? sprintf( __( '%1$s, sobran %2$s', 'optimizador-pro' ), self::sz( $x[1] ), self::sz( $x[2] ) ) : self::sz( $x[1] ) );
		}
		return $out;
	}

	/**
	 * Causas por métrica.
	 *
	 * @param array $f Datos de facts().
	 * @return array métrica => lista de [ título, explicación, culpables, interruptor, pestaña, texto del botón ]
	 */
	public static function causes( $f ) {
		$out  = array();
		$css  = array_sum( array_column( $f['css'], 1 ) );
		$js   = array_sum( array_column( $f['js'], 1 ) );
		$slow = array();
		if ( $f['ttfb'] > 600 ) {
			/* translators: %s: time */
			$slow[] = array( sprintf( __( 'El servidor tarda %s en responder', 'optimizador-pro' ), self::ms( $f['ttfb'] ) ), __( 'Todo lo demás espera a eso. Lo normal es que falte la caché de página, o que esta página no se esté guardando.', 'optimizador-pro' ), array(), '', 'cache', __( 'Revisar la caché', 'optimizador-pro' ) );
		}
		if ( $f['redir'] > 100 ) {
			/* translators: %s: time */
			$slow[] = array( sprintf( __( 'Una redirección gasta %s antes de empezar', 'optimizador-pro' ), self::ms( $f['redir'] ) ), __( 'La dirección medida manda a otra. Medí y enlazá siempre la dirección final.', 'optimizador-pro' ), array(), '', '', '' );
		}
		if ( ! $f['gzip'] ) {
			$slow[] = array( __( 'La página viaja sin comprimir', 'optimizador-pro' ), __( 'Pedile al hosting que active gzip o Brotli para HTML.', 'optimizador-pro' ), array(), '', '', '' );
		}
		$block = array();
		if ( $f['css'] && $css > 5 * KB_IN_BYTES ) {
			/* translators: %s: size */
			$block[] = array( sprintf( __( 'Hojas de estilo que frenan el dibujo (%s)', 'optimizador-pro' ), self::sz( $css ) ), __( 'El navegador no muestra nada hasta bajarlas todas.', 'optimizador-pro' ), self::who( $f['css'], 3 ), 'async_css', '', '' );
		}
		if ( $f['js'] ) {
			/* translators: %s: size */
			$block[] = array( sprintf( __( 'Scripts en el encabezado que frenan el dibujo (%s)', 'optimizador-pro' ), self::sz( $js ) ), __( 'Se bajan y ejecutan antes de mostrar la página. Uno que viene de otro dominio es el peor caso: primero hay que conectarse a ese servidor.', 'optimizador-pro' ), self::who( $f['js'], 3 ), 'defer_js', '', '' );
		}

		// LCP.
		$l = array();
		$p = $f['parts'];
		if ( $p && array_sum( $p ) > 0 ) {
			arsort( $p );
			$t   = array_sum( $p );
			$w   = (string) key( $p );
			$pc  = (int) round( 100 * current( $p ) / $t );
			$el  = $f['lcp'] ? array( array( $f['lcp'][1] ? $f['lcp'][1] : __( 'Elemento', 'optimizador-pro' ), $f['lcp'][0] ) ) : array();
			$bg  = $f['lcp'] && ! preg_match( '/^<(img|video)/i', $f['lcp'][0] );
			$say = array(
				/* translators: %d: percent */
				'resourceLoadDelay'    => array( sprintf( __( 'El navegador descubre tarde la imagen principal (%d%% de la espera)', 'optimizador-pro' ), $pc ), $bg ? __( 'Es un fondo puesto por CSS: no se ve en el HTML y recién se pide después de leer los estilos.', 'optimizador-pro' ) : ( $f['lazy'] ? __( 'Tiene carga diferida (lazy), que es para las imágenes de abajo, no para la principal.', 'optimizador-pro' ) : __( 'Se pide después de otros archivos que no son urgentes.', 'optimizador-pro' ) ), 'lcp_auto', '', '' ),
				/* translators: %d: percent */
				'resourceLoadDuration' => array( sprintf( __( 'La imagen principal tarda en bajar (%d%% de la espera)', 'optimizador-pro' ), $pc ), __( 'Pesa de más o compite con otras descargas.', 'optimizador-pro' ), '', 'imagenes', __( 'Convertir a WebP', 'optimizador-pro' ) ),
				/* translators: %d: percent */
				'elementRenderDelay'   => array( sprintf( __( 'Lo principal ya llegó pero no se dibuja (%d%% de la espera)', 'optimizador-pro' ), $pc ), __( 'Lo tapan los estilos y scripts de abajo, una animación de entrada o una fuente. Sacale la animación de entrada a la primera sección en Elementor.', 'optimizador-pro' ), '', '', '' ),
				/* translators: %d: percent */
				'timeToFirstByte'      => array( sprintf( __( 'La espera es sobre todo del servidor (%d%%)', 'optimizador-pro' ), $pc ), __( 'La página tarda en empezar a llegar. La caché de página es lo que más cambia esto.', 'optimizador-pro' ), '', 'cache', __( 'Revisar la caché', 'optimizador-pro' ) ),
			);
			if ( isset( $say[ $w ] ) ) {
				$s   = $say[ $w ];
				$l[] = array( $s[0], $s[1], $el, $s[2], $s[3], $s[4] );
			}
		}
		if ( $f['img'] ) {
			/* translators: %s: size */
			$l[] = array( sprintf( __( 'Imágenes más pesadas de lo necesario (sobran %s)', 'optimizador-pro' ), self::sz( array_sum( array_column( $f['img'], 2 ) ) ) ), __( 'Convertilas a WebP y subilas al tamaño en que se ven. Un GIF animado conviene pasarlo a video corto o dejarlo fijo.', 'optimizador-pro' ), self::files( $f['img'] ), '', 'imagenes', __( 'Ir a Imágenes', 'optimizador-pro' ) );
		}
		$out['largest-contentful-paint'] = array_merge( $slow, $l, $block );

		// TBT.
		$t = array();
		if ( $f['cpu'] ) {
			$third = array_filter( $f['cpu'], function ( $o ) { return 0 === strpos( $o, 'external:' ); }, ARRAY_FILTER_USE_KEY );
			$own   = array_diff_key( $f['cpu'], $third );
			if ( $third && array_sum( array_column( $third, 2 ) ) > 30 ) {
				$t[] = array( __( 'Servicios externos que traban la página', 'optimizador-pro' ), __( 'Medición, chats y píxeles. Retrasados, se cargan cuando la persona toca la pantalla o a los 5 segundos.', 'optimizador-pro' ), self::who( $third, 2 ), 'delay_third', '', '' );
			}
			if ( $own && array_sum( array_column( $own, 2 ) ) > 30 ) {
				$t[] = array( __( 'Plugins y tema que traban la página', 'optimizador-pro' ), __( 'Fijate si hacen falta en esta página. En "Peso" podés dejar de cargarlos donde no se usan.', 'optimizador-pro' ), self::who( $own, 2 ), '', 'peso', __( 'Complementos por página', 'optimizador-pro' ) );
			}
		}
		if ( $f['dup'] ) {
			$t[] = array( __( 'Google se carga dos veces', 'optimizador-pro' ), __( 'El mismo código entra directo y también desde Tag Manager. Además de frenar, cuenta doble las visitas.', 'optimizador-pro' ), array_map( function ( $x ) { return array( $x, '' ); }, $f['dup'] ), '', 'medicion', __( 'Ir a Medición', 'optimizador-pro' ) );
		}
		if ( $f['dead'] && array_sum( array_column( $f['dead'], 1 ) ) > 60 * KB_IN_BYTES ) {
			/* translators: %s: size */
			$t[] = array( sprintf( __( 'Código que se baja y no se usa (%s)', 'optimizador-pro' ), self::sz( array_sum( array_column( $f['dead'], 1 ) ) ) ), __( 'De los addons de Elementor, desactivá los widgets que no usás. Si un plugin entero no aporta en esta página, sacalo de ella.', 'optimizador-pro' ), self::who( $f['dead'], 1 ), '', 'peso', __( 'Ver peso por plugin', 'optimizador-pro' ) );
		}
		$out['total-blocking-time'] = $t;

		// CLS.
		$c = array();
		foreach ( $f['cls'] as $x ) {
			$fix = in_array( 'img', $x[3], true ) ? 'img_dimensions' : ( in_array( 'font', $x[3], true ) ? 'local_gfonts' : '' );
			$txt = 'img_dimensions' === $fix ? __( 'Una imagen sin medidas empuja el resto cuando carga.', 'optimizador-pro' ) : ( $fix ? __( 'La letra cambia de tamaño cuando llega la fuente.', 'optimizador-pro' ) : __( 'Suele ser un carrusel, un texto animado o un bloque que aparece tarde. Dale una altura mínima fija a ese contenedor en Elementor.', 'optimizador-pro' ) );
			/* translators: %s: value */
			$c[] = array( sprintf( __( 'Se mueve este bloque (%s)', 'optimizador-pro' ), number_format_i18n( $x[2], 2 ) ), $txt, array( array( $x[1] ? $x[1] : __( 'Elemento', 'optimizador-pro' ), $x[0] ) ), $fix, '', '' );
		}
		$out['cumulative-layout-shift'] = $c;

		$out['first-contentful-paint'] = array_merge( $slow, $block );

		// Speed Index.
		$s = array();
		if ( $f['anim'] >= 5 ) {
			/* translators: %d: elements */
			$s[] = array( sprintf( __( '%d elementos con animación', 'optimizador-pro' ), $f['anim'] ), __( 'Mientras se animan, para Google la página sigue incompleta. Sacá las animaciones de entrada de lo que se ve sin bajar, al menos en celular.', 'optimizador-pro' ), array(), '', '', '' );
		}
		if ( $f['big'] ) {
			/* translators: %s: size */
			$s[] = array( sprintf( __( 'Descargas muy pesadas (la página baja %s en total)', 'optimizador-pro' ), self::sz( $f['total'] ) ), __( 'Un video de fondo no debería cargarse en celular: dejá una imagen fija.', 'optimizador-pro' ), self::files( $f['big'] ), '', '', '' );
		}
		if ( $f['ext'] ) {
			$s[] = array( __( 'Contenido incrustado de otros sitios', 'optimizador-pro' ), __( 'Publicaciones de Instagram, mapas o videos incrustados bajan su propia página entera. Reemplazalos por una imagen con enlace, o cargalos al tocarlos.', 'optimizador-pro' ), self::who( $f['ext'], 1 ), 'lazy_iframes', '', '' );
		}
		if ( $f['dom'] > 1500 ) {
			/* translators: %s: elements */
			$s[] = array( sprintf( __( 'La página tiene %s elementos', 'optimizador-pro' ), number_format_i18n( $f['dom'] ) ), __( 'Demasiadas secciones y contenedores uno dentro de otro. Simplificá el diseño o dividí la página.', 'optimizador-pro' ), array(), '', '', '' );
		}
		$out['speed-index'] = $s ? $s : array_slice( $block, 0, 1 );
		return $out;
	}

	/* =====================================================================
	 * Pantalla
	 * ================================================================== */

	/**
	 * Botón de una causa: activa lo de riesgo bajo; lo demás lleva al interruptor, para probarlo antes.
	 *
	 * @param array $c Causa.
	 */
	private static function action( $c ) {
		$t = OPRO_Settings::toggles();
		if ( $c[3] && isset( $t[ $c[3] ] ) ) {
			$url = OPRO_Onboarding::tab_url( 'optimizaciones' ) . '#opro-t-' . $c[3];
			if ( OPRO_Settings::on( $c[3] ) ) {
				$tip = array(
					'async_css'    => __( 'Solo actúa sobre las hojas de su lista: agregá las de arriba en los ajustes avanzados, de a una, y mirá que el diseño no cambie.', 'optimizador-pro' ),
					'defer_js'     => __( 'jQuery queda afuera a propósito, y los scripts pegados a mano en la página no pasan por WordPress: esos hay que sacarlos o cargarlos desde Código.', 'optimizador-pro' ),
					'delay_third'  => __( 'Agregá estos servicios a la lista de scripts a retrasar, en los ajustes avanzados.', 'optimizador-pro' ),
					'lazy_iframes' => __( 'Lo que se inserta con un script (no con un iframe) no pasa por acá: reemplazalo por una imagen con enlace.', 'optimizador-pro' ),
				);
				/* translators: %s: option */
				echo '<p class="opro-muted">' . esc_html( sprintf( __( '"%s" ya está encendido. Si lo prendiste después de medir, medí de nuevo.', 'optimizador-pro' ), $t[ $c[3] ]['label'] ) . ' ' . ( $tip[ $c[3] ] ?? '' ) ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Ver ajustes', 'optimizador-pro' ) . '</a></p>';
			} elseif ( 'bajo' === $t[ $c[3] ]['risk'] ) {
				echo '<p><button type="button" class="button button-primary button-small opro-fix-btn" data-fix="' . esc_attr( $c[3] ) . '">' . esc_html__( 'Activar', 'optimizador-pro' ) . '</button> <span class="opro-muted">' . esc_html( $t[ $c[3] ]['label'] ) . '</span></p>';
			} else {
				/* translators: %s: option */
				echo '<p><a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( 'Probar: %s', 'optimizador-pro' ), $t[ $c[3] ]['label'] ) ) . '</a></p>';
			}
		} elseif ( $c[4] ) {
			echo '<p><a class="button button-small" href="' . esc_url( OPRO_Onboarding::tab_url( $c[4] ) ) . '">' . esc_html( $c[5] ) . '</a></p>';
		}
	}

	/**
	 * Valor de una métrica.
	 *
	 * @param string $id Métrica.
	 * @param float  $v  Valor.
	 * @return string
	 */
	private static function val( $id, $v ) {
		return 'cumulative-layout-shift' === $id ? number_format_i18n( $v, 2 ) : self::ms( $v );
	}

	/**
	 * Tarjeta de un dispositivo.
	 *
	 * @param array  $r     Medición.
	 * @param string $title Título.
	 * @param bool   $open  ¿Abierta?
	 */
	public static function card( $r, $title, $open ) {
		$f = isset( $r['why'] ) && is_array( $r['why'] ) ? $r['why'] : array();
		if ( empty( $f['m'] ) || null === $f['score'] ) {
			echo '<div class="opro-card"><h2>' . esc_html( $title ) . '</h2><p class="opro-muted">' . esc_html__( 'Esta medición es de una versión anterior. Medí de nuevo para ver qué frena el puntaje.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		$lost = array();
		foreach ( $f['m'] as $id => $m ) {
			$lost[ $id ] = $m['w'] * ( 1 - $m['s'] );
		}
		arsort( $lost );
		$green = $f['score'] >= 90;
		$cls   = $green ? 'good' : ( $f['score'] >= 50 ? 'mid' : 'bad' );
		echo '<details class="opro-card opro-why" ' . ( $open ? 'open' : '' ) . '><summary><span class="opro-why-num is-' . esc_attr( $cls ) . '">' . (int) $f['score'] . '</span><span><strong>' . esc_html( $title ) . '</strong><br><span class="opro-muted">';
		if ( $green ) {
			esc_html_e( 'En verde.', 'optimizador-pro' );
		} else {
			/* translators: %d: points */
			echo esc_html( sprintf( _n( 'Falta %d punto para el verde.', 'Faltan %d puntos para el verde.', 90 - $f['score'], 'optimizador-pro' ), 90 - $f['score'] ) );
		}
		if ( isset( $r['prev'] ) ) {
			$dif = $f['score'] - (int) $r['prev'];
			/* translators: 1: previous score, 2: difference */
			echo ' ' . esc_html( sprintf( __( 'La medición anterior dio %1$d (%2$s).', 'optimizador-pro' ), $r['prev'], ( $dif > 0 ? '+' : '' ) . $dif ) );
		}
		echo '</span></span></summary>';
		echo '<ul class="opro-why-bars">';
		foreach ( $lost as $id => $n ) {
			$m = $f['m'][ $id ];
			$q = self::metrics()[ $id ];
			/* translators: 1: points, 2: max */
			$pt = $n >= 0.5 ? sprintf( __( 'pierde %1$s de %2$s', 'optimizador-pro' ), number_format_i18n( round( $n ) ), number_format_i18n( $m['w'] ) ) : __( 'completo', 'optimizador-pro' );
			echo '<li><span>' . esc_html( $q[0] ) . '</span><span class="opro-why-bar"><i style="width:' . esc_attr( round( 100 * $m['s'] ) ) . '%"></i></span><span>' . esc_html( self::val( $id, $m['v'] ) ) . '</span><span class="opro-muted">' . esc_html( $pt ) . '</span></li>';
		}
		echo '</ul>';
		$causes = self::causes( $f );
		$seen   = array();
		foreach ( $lost as $id => $n ) {
			if ( $n < 1.5 || $f['m'][ $id ]['s'] >= 0.9 ) {
				continue;
			}
			$m = $f['m'][ $id ];
			$q = self::metrics()[ $id ];
			/* translators: 1: metric name, 2: acronym */
			echo '<section class="opro-why-m"><h3>' . esc_html( sprintf( __( '%1$s (%2$s)', 'optimizador-pro' ), $q[1], $q[0] ) ) . ' <span class="opro-badge ' . ( $n >= 8 ? 'badge-fail' : 'badge-warn' ) . '">−' . esc_html( number_format_i18n( round( $n ) ) ) . '</span></h3>';
			if ( $m['goal'] > 0 ) {
				/* translators: 1: current, 2: goal */
				echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Ahora %1$s; para el verde, %2$s o menos.', 'optimizador-pro' ), self::val( $id, $m['v'] ), self::val( $id, $m['goal'] ) ) ) . '</p>';
			}
			$new = array();
			$rep = array();
			foreach ( (array) ( $causes[ $id ] ?? array() ) as $c ) {
				if ( isset( $seen[ $c[0] ] ) ) {
					$rep[] = $c[0];
				} else {
					$new[]           = $c;
					$seen[ $c[0] ] = true;
				}
			}
			if ( $new ) {
				echo '<ol class="opro-why-list">';
				foreach ( $new as $c ) {
					echo '<li><strong>' . esc_html( $c[0] ) . '</strong><p>' . esc_html( $c[1] ) . '</p>';
					if ( $c[2] ) {
						echo '<ul class="opro-why-who">';
						foreach ( $c[2] as $w ) {
							echo '<li><span>' . esc_html( $w[0] ) . '</span>' . ( '' !== $w[1] ? ( 0 === strpos( $w[1], '<' ) ? '<code>' . esc_html( $w[1] ) . '</code>' : '<span class="opro-muted">' . esc_html( $w[1] ) . '</span>' ) : '' ) . '</li>';
						}
						echo '</ul>';
					}
					self::action( $c );
					echo '</li>';
				}
				echo '</ol>';
			}
			if ( $rep ) {
				/* translators: %s: causes */
				echo '<p>' . esc_html( sprintf( __( 'También lo frena lo de arriba: %s.', 'optimizador-pro' ), implode( '; ', $rep ) ) ) . '</p>';
			}
			if ( ! $new && ! $rep ) {
				echo '<p>' . esc_html__( 'Google no señala un culpable puntual. Medí 2 o 3 veces: esta métrica cambia bastante entre una y otra.', 'optimizador-pro' ) . '</p>';
			}
			echo '</section>';
		}
		if ( $f['dup'] && ! isset( $seen[ __( 'Google se carga dos veces', 'optimizador-pro' ) ] ) ) {
			echo '<section class="opro-why-m"><h3>' . esc_html__( 'Además', 'optimizador-pro' ) . '</h3><p>';
			/* translators: %s: ids */
			echo esc_html( sprintf( __( 'Google se carga dos veces (%s): cuenta doble las visitas.', 'optimizador-pro' ), implode( ', ', $f['dup'] ) ) ) . ' <a href="' . esc_url( OPRO_Onboarding::tab_url( 'medicion' ) ) . '">' . esc_html__( 'Ir a Medición', 'optimizador-pro' ) . '</a></p></section>';
		}
		echo '</details>';
	}
}
