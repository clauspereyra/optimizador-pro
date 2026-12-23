<?php
/**
 * Velocidad de visitantes reales (v2.14): LCP, INP y CLS medidos en el navegador de cada persona.
 *
 * No usa cookies ni guarda IP, navegador ni dirección completa: solo suma cada valor en un histograma por semana,
 * página y tipo de pantalla. Con eso se calcula el percentil 75, el mismo que usa Google.
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Medición real.
 */
class OPRO_RUM {

	const OPTION = 'opro_rum';
	const WEEKS  = 5;
	const PAGES  = 60;

	/**
	 * Página actual.
	 *
	 * @var int|null
	 */
	private static $id = null;

	/**
	 * Límites de cada escalón. CLS va multiplicado por 1000.
	 *
	 * @return array
	 */
	private static function bins() {
		return array(
			'l' => array( 0, 500, 1000, 1500, 2000, 2500, 3000, 3500, 4000, 5000, 6000, 8000, 12000, 20000 ),
			'i' => array( 0, 50, 100, 150, 200, 250, 300, 400, 500, 750, 1000, 2000, 5000 ),
			'c' => array( 0, 10, 25, 50, 75, 100, 150, 200, 250, 350, 500, 1000, 3000 ),
		);
	}

	/**
	 * Hasta dónde es bueno y desde dónde es malo (umbrales de Google).
	 *
	 * @return array
	 */
	public static function limits() {
		return array( 'l' => array( 2500, 4000 ), 'i' => array( 200, 500 ), 'c' => array( 100, 250 ) );
	}

	/**
	 * Hooks del sitio público.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'script' ), 1 );
	}

	/**
	 * Firma de la página: solo se aceptan avisos de páginas reales.
	 *
	 * @param int $id Página.
	 * @return string
	 */
	private static function sig( $id ) {
		return substr( hash_hmac( 'sha256', 'opro-rum|' . (int) $id, wp_salt( 'nonce' ) ), 0, 16 );
	}

	/**
	 * Script de medición. Se manda una sola vez, cuando la persona sale de la página.
	 */
	public static function script() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_feed() || is_404() || is_preview() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || current_user_can( 'edit_posts' ) ) {
			return; // El equipo no cuenta: ve el sitio sin caché y con la barra del panel.
		}
		self::$id = is_singular() || ( is_front_page() && ! is_home() ) ? (int) get_queried_object_id() : ( is_front_page() ? 0 : -1 );
		$cfg      = array(
			'a' => admin_url( 'admin-ajax.php?action=opro_rum' ),
			'i' => self::$id,
			's' => self::sig( self::$id ),
			'r' => self::rate(),
		);
		echo '<script id="opro-rum" data-no-delay data-no-optimize="1" data-opro-keep>(function(){var C=' . wp_json_encode( $cfg ) . ',P=window.PerformanceObserver,L=null,K=0,S=0,A=0,Z=0,I={},M=0,N=0,J="",sent=0,T=[];if(!P||!navigator.sendBeacon||Math.random()>C.r||document.visibilityState!=="visible")return;function o(t,f,x){try{var c={type:t,buffered:true};for(var k in x||{})c[k]=x[k];new P(function(l){l.getEntries().forEach(f)}).observe(c);return 1}catch(e){return 0}}'
			. 'o("largest-contentful-paint",function(e){L=e.startTime});var hc=o("layout-shift",function(e){if(e.hadRecentInput)return;if(S&&e.startTime-Z<1000&&e.startTime-A<5000){S+=e.value}else{S=e.value;A=e.startTime}Z=e.startTime;if(S>K)K=S});var hi=o("event",function(e){if(!e.interactionId)return;N++;I[e.interactionId]=Math.max(I[e.interactionId]||0,e.duration);if(e.duration>M){M=e.duration;T.forEach(function(f){if(f[0]<e.startTime+e.duration&&f[1]>e.startTime)J=f[2]})}},{durationThreshold:40});'
			. 'o("long-animation-frame",function(e){var b=null;(e.scripts||[]).forEach(function(s){if(!b||s.duration>b.duration)b=s});if(b&&b.sourceURL){T.push([e.startTime,e.startTime+e.duration,b.sourceURL]);if(T.length>30)T.shift();if(e.startTime<=performance.now()&&M>200)J=J||b.sourceURL}});'
			. 'function send(){if(sent||L===null)return;sent=1;var v=Object.keys(I).map(function(k){return I[k]}).sort(function(a,b){return b-a}),d={i:C.i,s:C.s,v:matchMedia("(max-width:767px)").matches?"m":"d",l:Math.round(L)};if(hc&&"LayoutShift" in window)d.c=Math.round(K*1000);if(v.length)d.n=Math.round(v[Math.min(v.length-1,Math.floor(v.length/50))]);if(d.n>200&&J)d.j=J.split("?")[0].slice(0,300);navigator.sendBeacon(C.a,new Blob([JSON.stringify(d)],{type:"text/plain"}))}document.addEventListener("visibilitychange",function(){if(document.visibilityState==="hidden")send()});addEventListener("pagehide",send)})();</script>' . "\n";
	}

	/**
	 * Parte de las visitas que se mide: todas en sitios chicos, unas 400 por día en los grandes.
	 *
	 * @param int|null $n Visitas del último día completo (null: las guardadas).
	 * @return float
	 */
	public static function rate( $n = null ) {
		if ( null === $n ) {
			$d = get_option( self::OPTION );
			$n = is_array( $d ) && isset( $d['day'][1] ) ? (int) $d['day'][1] : 0;
		}
		return $n > 400 ? max( 0.01, round( 400 / $n, 2 ) ) : 1;
	}

	/**
	 * Recibe un aviso (pedido anónimo: firmado, validado y con tope de escrituras).
	 */
	public static function receive() {
		$end = function () {
			wp_die( '', '', array( 'response' => 204 ) );
		};
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! OPRO_Settings::on( 'rum' ) || preg_match( '/bot|crawl|spider|lighthouse|pagespeed|headless/i', $ua ) ) {
			$end();
		}
		$in = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 2048 ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $in ) || ! is_int( $in['i'] ?? null ) || ! is_string( $in['s'] ?? null ) || ! hash_equals( self::sig( $in['i'] ), $in['s'] ) || ! is_int( $in['l'] ?? null ) ) {
			$end();
		}
		if ( ! OPRO_Activity::allow_write( 'rum', 30 ) ) {
			$end();
		}
		self::add( $in );
		$end();
	}

	/**
	 * Suma un aviso.
	 *
	 * @param array $in Datos ya verificados.
	 * @param int   $t  Momento (para pruebas).
	 */
	public static function add( $in, $t = 0 ) {
		$t = $t ? $t : time();
		$d = get_option( self::OPTION );
		$d = is_array( $d ) && isset( $d['w'] ) ? $d : array( 'w' => array(), 'js' => array(), 'day' => array( '', 0, 0 ) );
		$w = gmdate( 'oW', $t );
		$v = 'm' === ( $in['v'] ?? '' ) ? 'm' : 'd';
		if ( ! isset( $d['w'][ $w ] ) ) {
			$d['w'][ $w ] = array();
			ksort( $d['w'] );
			$d['w']  = array_slice( $d['w'], -self::WEEKS, null, true );
			$d['js'] = array_filter( $d['js'], function ( $x ) use ( $t ) { return $t - $x[2] < 28 * DAY_IN_SECONDS; } );
			if ( ! isset( $d['w'][ $w ] ) ) {
				return;
			}
		}
		$keys = array( '*' );
		$id   = (int) $in['i'];
		if ( $id >= 0 && ( isset( $d['w'][ $w ][ $id ] ) || count( $d['w'][ $w ] ) <= self::PAGES ) ) {
			$keys[] = $id;
		}
		foreach ( $keys as $k ) {
			$d['w'][ $w ][ $k ][ $v ]['n'] = ( $d['w'][ $w ][ $k ][ $v ]['n'] ?? 0 ) + 1;
			foreach ( array( 'l' => 'l', 'i' => 'n', 'c' => 'c' ) as $m => $f ) {
				if ( isset( $in[ $f ] ) && is_int( $in[ $f ] ) && $in[ $f ] >= 0 && $in[ $f ] < 120000 ) {
					$b = self::bin( $m, $in[ $f ] );
					$d['w'][ $w ][ $k ][ $v ][ $m ][ $b ] = ( $d['w'][ $w ][ $k ][ $v ][ $m ][ $b ] ?? 0 ) + 1;
				}
			}
		}
		// Script que trabó la respuesta más lenta.
		if ( ! empty( $in['j'] ) && is_string( $in['j'] ) && preg_match( '#^https?://[^\s"\'<>]+$#', $in['j'] ) ) {
			$who = OPRO_JsErrors::culprit( esc_url_raw( $in['j'] ), OPRO_Weight::plugin_names() );
			if ( isset( $d['js'][ $who ] ) || count( $d['js'] ) < 25 ) {
				$x                 = $d['js'][ $who ] ?? array( 0, 0, 0 );
				$d['js'][ $who ]   = array( $x[0] + 1, $x[1] + (int) $in['n'], $t );
			}
		}
		// Visitas por día, para decidir qué parte medir.
		$day = gmdate( 'Ymd', $t );
		if ( ( $d['day'][0] ?? '' ) !== $day ) {
			$last     = (int) ( $d['day'][2] ?? 0 );
			$d['day'] = array( $day, $last, 0, self::rate( $last ) );
		}
		$d['day'][2] = (int) round( $d['day'][2] + 1 / max( 0.01, (float) ( $d['day'][3] ?? 1 ) ) );
		update_option( self::OPTION, $d, false );
	}

	/**
	 * Escalón de un valor.
	 *
	 * @param string $m l|i|c.
	 * @param int    $v Valor.
	 * @return int
	 */
	private static function bin( $m, $v ) {
		$b = 0;
		foreach ( self::bins()[ $m ] as $k => $from ) {
			if ( $v > $from || 0 === $k ) {
				$b = $k;
			}
		}
		return min( $b, count( self::bins()[ $m ] ) - 2 );
	}

	/**
	 * Percentil 75 de un histograma.
	 *
	 * @param string $m l|i|c.
	 * @param array  $h Histograma.
	 * @return int|null
	 */
	public static function p75( $m, $h ) {
		$n = array_sum( $h );
		if ( ! $n ) {
			return null;
		}
		$b    = self::bins()[ $m ];
		$need = $n * 0.75;
		$sum  = 0;
		ksort( $h );
		foreach ( $h as $k => $c ) {
			if ( $sum + $c >= $need ) {
				return (int) round( $b[ $k ] + ( $b[ $k + 1 ] - $b[ $k ] ) * ( $need - $sum ) / $c );
			}
			$sum += $c;
		}
		return null;
	}

	/**
	 * Suma semanas de una página.
	 *
	 * @param array  $weeks Semanas.
	 * @param string $k     '*' o página.
	 * @param string $v     m|d.
	 * @return array [ n, l, i, c ] con el percentil 75 de cada una, o null.
	 */
	private static function sum( $weeks, $k, $v ) {
		$h = array( 'l' => array(), 'i' => array(), 'c' => array() );
		$n = 0;
		foreach ( $weeks as $w ) {
			$x  = $w[ $k ][ $v ] ?? array();
			$n += (int) ( $x['n'] ?? 0 );
			foreach ( array_keys( $h ) as $m ) {
				foreach ( (array) ( $x[ $m ] ?? array() ) as $b => $c ) {
					$h[ $m ][ $b ] = ( $h[ $m ][ $b ] ?? 0 ) + $c;
				}
			}
		}
		$out = array( 'n' => $n );
		foreach ( $h as $m => $x ) {
			$out[ $m ] = self::p75( $m, $x );
		}
		return $out;
	}

	/**
	 * Resumen para el panel.
	 *
	 * @return array|null
	 */
	public static function summary() {
		$d = get_option( self::OPTION );
		if ( ! is_array( $d ) || empty( $d['w'] ) ) {
			return null;
		}
		$last = array_slice( $d['w'], -4, null, true );
		$cur  = array_slice( $d['w'], -1, null, true );
		$prev = array_slice( $d['w'], -2, 1, true );
		$out  = array( 'site' => array(), 'pages' => array(), 'js' => $d['js'] );
		foreach ( array( 'm', 'd' ) as $v ) {
			$out['site'][ $v ]         = self::sum( $last, '*', $v );
			$out['site'][ $v ]['cur']  = self::sum( $cur, '*', $v );
			$out['site'][ $v ]['prev'] = count( $d['w'] ) > 1 ? self::sum( $prev, '*', $v ) : null;
		}
		$ids = array();
		foreach ( $last as $w ) {
			$ids += array_flip( array_filter( array_keys( $w ), 'is_int' ) );
		}
		foreach ( array_keys( $ids ) as $id ) {
			$s = self::sum( $last, $id, 'm' );
			if ( $s['n'] >= 10 ) {
				$s['id']        = $id;
				$out['pages'][] = $s;
			}
		}
		// Primero las que más visitas lentas acumulan: arreglar esas mejora más.
		usort(
			$out['pages'],
			function ( $a, $b ) {
				return $b['n'] * max( 0, (int) $b['l'] - 2500 ) <=> $a['n'] * max( 0, (int) $a['l'] - 2500 ) ?: $b['n'] <=> $a['n'];
			}
		);
		uasort( $out['js'], function ( $a, $b ) { return $b[0] <=> $a[0]; } );
		return $out;
	}

	/**
	 * Valor legible con su color.
	 *
	 * @param string   $m l|i|c.
	 * @param int|null $v Valor.
	 * @return string HTML.
	 */
	public static function show( $m, $v ) {
		if ( null === $v ) {
			return '<span class="opro-muted">—</span>';
		}
		$l   = self::limits()[ $m ];
		$cls = $v <= $l[0] ? array( 'ok', __( 'bien', 'optimizador-pro' ) ) : ( $v <= $l[1] ? array( 'warn', __( 'a mejorar', 'optimizador-pro' ) ) : array( 'fail', __( 'mal', 'optimizador-pro' ) ) );
		$t   = 'l' === $m ? number_format_i18n( $v / 1000, 1 ) . ' s' : ( 'i' === $m ? $v . ' ms' : number_format_i18n( $v / 1000, 2 ) );
		return '<strong>' . esc_html( $t ) . '</strong> <span class="opro-badge badge-' . esc_attr( $cls[0] ) . '">' . esc_html( $cls[1] ) . '</span>';
	}

	/**
	 * Tarjeta del panel.
	 */
	public static function render() {
		echo '<div class="opro-card" id="opro-rum-card"><h2>' . esc_html__( 'Velocidad de tus visitantes reales', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Lo que tarda de verdad en el celular y la conexión de cada persona. Es lo que Google mira para posicionar, a diferencia del puntaje de PageSpeed, que es una prueba de laboratorio. Los datos se guardan en tu sitio, sin cookies ni datos personales.', 'optimizador-pro' ) . '</p>';
		if ( ! OPRO_Settings::on( 'rum' ) ) {
			echo '<p><button type="button" class="button button-primary opro-as-op" data-op="rum_on">' . esc_html__( 'Empezar a medir', 'optimizador-pro' ) . '</button></p></div>';
			return;
		}
		$s = self::summary();
		if ( ! $s ) {
			echo '<p>' . esc_html__( 'Todavía no hay visitas medidas. Volvé en unos días. Las tuyas no cuentan mientras tengas la sesión iniciada.', 'optimizador-pro' ) . '</p>';
		} else {
			$names = array( 'l' => __( 'Aparece lo principal (LCP)', 'optimizador-pro' ), 'i' => __( 'Responde al tocar (INP)', 'optimizador-pro' ), 'c' => __( 'Se mueve al cargar (CLS)', 'optimizador-pro' ) );
			echo '<table class="opro-suggest"><thead><tr><th></th>';
			foreach ( $names as $n ) {
				echo '<th>' . esc_html( $n ) . '</th>';
			}
			echo '<th>' . esc_html__( 'Visitas medidas', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( array( 'm' => __( 'Celular', 'optimizador-pro' ), 'd' => __( 'Computadora', 'optimizador-pro' ) ) as $v => $lbl ) {
				$x = $s['site'][ $v ];
				echo '<tr><td><strong>' . esc_html( $lbl ) . '</strong></td>';
				foreach ( array_keys( $names ) as $m ) {
					echo '<td>' . self::show( $m, $x[ $m ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado en show().
					$a = $x['prev'][ $m ] ?? null;
					$b = $x['cur'][ $m ];
					if ( null !== $a && null !== $b && $x['prev']['n'] >= 30 && $x['cur']['n'] >= 30 && abs( $b - $a ) > $a * 0.1 ) {
						echo '<br><span class="opro-muted">' . esc_html( $b < $a ? __( 'mejoró esta semana', 'optimizador-pro' ) : __( 'empeoró esta semana', 'optimizador-pro' ) ) . '</span>';
					}
					echo '</td>';
				}
				echo '<td>' . (int) $x['n'] . '</td></tr>';
			}
			echo '</tbody></table>';
			echo '<p class="opro-muted">' . esc_html__( 'Tres de cada cuatro visitas tardaron eso o menos, en las últimas 4 semanas. Con menos de 100 visitas el número se mueve mucho. iPhone y Safari no informan todas las medidas.', 'optimizador-pro' ) . '</p>';
			if ( $s['pages'] ) {
				echo '<h3>' . esc_html__( 'Por dónde empezar (celular)', 'optimizador-pro' ) . '</h3><table class="opro-suggest"><tbody>';
				foreach ( array_slice( $s['pages'], 0, 12 ) as $p ) {
					$t = $p['id'] ? get_the_title( $p['id'] ) : __( 'Inicio', 'optimizador-pro' );
					$u = $p['id'] ? get_permalink( $p['id'] ) : home_url( '/' );
					if ( ! $u ) {
						continue;
					}
					echo '<tr><td><a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">' . esc_html( $t ? $t : $u ) . '</a></td><td>' . self::show( 'l', $p['l'] ) . '</td><td>' . self::show( 'i', $p['i'] ) . '</td><td>' . self::show( 'c', $p['c'] ) . '</td><td class="opro-muted">' . (int) $p['n'] . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado en show().
				}
				echo '</tbody></table>';
			}
			if ( $s['js'] ) {
				echo '<h3>' . esc_html__( 'Qué trabó la página al tocar', 'optimizador-pro' ) . '</h3><table class="opro-suggest"><tbody>';
				foreach ( array_slice( $s['js'], 0, 6, true ) as $who => $x ) {
					/* translators: 1: times, 2: ms */
					echo '<tr><td>' . esc_html( $who ) . '</td><td class="opro-muted">' . esc_html( sprintf( __( '%1$d veces, %2$d ms en promedio', 'optimizador-pro' ), $x[0], round( $x[1] / max( 1, $x[0] ) ) ) ) . '</td></tr>';
				}
				echo '</tbody></table>';
			}
		}
		echo '<p><button type="button" class="button-link opro-as-op" data-op="rum_clear" data-confirm="' . esc_attr__( '¿Borrar lo medido y empezar de cero? Sirve después de un cambio grande.', 'optimizador-pro' ) . '">' . esc_html__( 'Empezar de cero', 'optimizador-pro' ) . '</button> · <button type="button" class="button-link opro-as-op" data-op="rum_off">' . esc_html__( 'Dejar de medir', 'optimizador-pro' ) . '</button></p></div>';
	}
}
