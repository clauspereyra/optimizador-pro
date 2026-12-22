<?php
/**
 * Imagen principal (LCP) automática: la aprende de visitas reales y le da prioridad.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * El navegador sabe cuál es el elemento más grande de cada página (Largest Contentful Paint).
 * Las primeras visitas lo informan; cuando dos visitantes distintos (o un editor con sesión) coinciden,
 * esa imagen se precarga y deja de tener carga diferida. Celular y computadora se aprenden por separado.
 */
class OPRO_LCP {

	const META  = '_opro_lcp_auto';
	const VOTES = '_opro_lcp_votes';
	const HOME  = 'opro_lcp_auto_home'; // Portada que lista entradas (no tiene página propia).
	const DAYS  = 30;

	/**
	 * Página actual (null = no se mide ni se toca).
	 *
	 * @var int|null
	 */
	private static $id = null;

	/**
	 * Hooks del sitio público.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'detect_page' ), 2 );
		add_action( 'wp_head', array( __CLASS__, 'script' ), 1 );
	}

	/**
	 * Anota qué página es.
	 */
	public static function detect_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_feed() || is_preview() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || is_404() ) {
			return;
		}
		if ( is_front_page() && is_home() ) {
			self::$id = is_paged() ? null : 0;
		} elseif ( is_singular() || is_front_page() ) {
			self::$id = (int) get_queried_object_id();
		}
		if ( null !== self::$id && self::manual( self::$id ) ) {
			self::$id = null; // La dirección puesta a mano manda.
		}
	}

	/**
	 * ¿Esta página tiene la imagen principal cargada a mano?
	 *
	 * @param int $id Página.
	 * @return bool
	 */
	private static function manual( $id ) {
		if ( ! OPRO_Settings::on( 'lcp_preload' ) ) {
			return false;
		}
		return ( is_front_page() && OPRO_Settings::get( 'lcp_home_url' ) ) || ( $id && get_post_meta( $id, '_opro_lcp_url', true ) );
	}

	/**
	 * Lo aprendido de una página.
	 *
	 * @param int $id Página (0 = portada de entradas).
	 * @return array [ m => [ u, t ], d => [ u, t ] ]
	 */
	public static function learned( $id ) {
		$v = $id ? get_post_meta( $id, self::META, true ) : get_option( self::HOME, array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * ¿Lo aprendido sigue vigente?
	 *
	 * @param array  $l Aprendido.
	 * @param string $d m|d.
	 * @return bool
	 */
	private static function fresh( $l, $d ) {
		return isset( $l[ $d ]['t'] ) && time() - (int) $l[ $d ]['t'] < self::DAYS * DAY_IN_SECONDS;
	}

	/**
	 * Firma de la página: solo se aceptan avisos de páginas reales. No cambia con la caché.
	 *
	 * @param int $id Página.
	 * @return string
	 */
	private static function sig( $id ) {
		return substr( hash_hmac( 'sha256', 'opro-lcp|' . (int) $id, wp_salt( 'nonce' ) ), 0, 16 );
	}

	/**
	 * Script que informa la imagen principal (solo mientras falta aprenderla).
	 */
	public static function script() {
		if ( null === self::$id ) {
			return;
		}
		$l = self::learned( self::$id );
		if ( self::fresh( $l, 'm' ) && self::fresh( $l, 'd' ) ) {
			return;
		}
		$cfg = array(
			'a' => admin_url( 'admin-ajax.php?action=opro_lcp' ),
			'i' => self::$id,
			's' => self::sig( self::$id ),
			'm' => ! self::fresh( $l, 'm' ),
			'd' => ! self::fresh( $l, 'd' ),
		);
		echo '<script id="opro-lcp" data-no-delay data-no-optimize="1" data-opro-keep>(function(){var C=' . wp_json_encode( $cfg ) . ',v=matchMedia("(max-width:767px)").matches?"m":"d";if(!C[v]||!window.PerformanceObserver||!navigator.sendBeacon)return;var u=null,s=0;try{new PerformanceObserver(function(l){var e=l.getEntries();if(e.length){u=e[e.length-1].url||""}}).observe({type:"largest-contentful-paint",buffered:true})}catch(x){return}function send(){if(s||u===null)return;s=1;navigator.sendBeacon(C.a,new Blob([JSON.stringify({i:C.i,s:C.s,v:v,u:u.slice(0,600)})],{type:"text/plain"}))}addEventListener("load",function(){setTimeout(send,3000)});document.addEventListener("visibilitychange",function(){if(document.visibilityState==="hidden")send()})})();</script>' . "\n";
	}

	/**
	 * Recibe un aviso (pedido anónimo: firmado, validado y con tope de escrituras).
	 */
	public static function receive() {
		$end = function () {
			wp_die( '', '', array( 'response' => 204 ) );
		};
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! OPRO_Settings::on( 'lcp_auto' ) || preg_match( '/bot|crawl|spider|lighthouse|pagespeed/i', $ua ) ) {
			$end();
		}
		$in = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 2048 ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$id = is_array( $in ) && isset( $in['i'] ) && is_int( $in['i'] ) ? $in['i'] : -1;
		$d  = is_array( $in ) && isset( $in['v'] ) && 'm' === $in['v'] ? 'm' : 'd';
		if ( $id < 0 || ! is_string( $in['s'] ?? null ) || ! hash_equals( self::sig( $id ), $in['s'] ) || ! is_string( $in['u'] ?? null ) ) {
			$end();
		}
		if ( self::fresh( self::learned( $id ), $d ) || ! OPRO_Activity::allow_write( 'lcp', 20 ) ) {
			$end();
		}
		self::vote( $id, $d, self::clean( $in['u'] ), OPRO_Activity::ip(), current_user_can( 'edit_posts' ) );
		$end();
	}

	/**
	 * Suma un aviso; con dos visitantes que coinciden (o un editor) queda aprendido.
	 *
	 * @param int    $id   Página.
	 * @param string $d    m|d.
	 * @param string $url  Imagen propia, o '' si lo principal es un texto o una imagen externa.
	 * @param string $ip   IP (se guarda solo una huella corta mientras se vota).
	 * @param bool   $sure Aviso de un editor.
	 * @return bool Quedó aprendido.
	 */
	public static function vote( $id, $d, $url, $ip, $sure = false ) {
		$opt   = self::HOME . '_votes';
		$votes = $id ? get_post_meta( $id, self::VOTES, true ) : get_option( $opt, array() );
		$votes = is_array( $votes ) ? $votes : array();
		$key   = '' === $url ? '-' : $url;
		$who   = substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 10 );
		$list  = isset( $votes[ $d ][ $key ] ) ? (array) $votes[ $d ][ $key ] : array();
		if ( ! $sure && in_array( $who, $list, true ) ) {
			return false; // La misma persona no cuenta dos veces.
		}
		$list[] = $who;
		if ( ! $sure && count( $list ) < 2 ) {
			$votes[ $d ][ $key ] = $list;
			$votes[ $d ]         = array_slice( $votes[ $d ], -6, null, true );
			$id ? update_post_meta( $id, self::VOTES, wp_slash( $votes ) ) : update_option( $opt, $votes, false );
			return false;
		}
		unset( $votes[ $d ] );
		if ( $id ) {
			$votes ? update_post_meta( $id, self::VOTES, wp_slash( $votes ) ) : delete_post_meta( $id, self::VOTES );
		} else {
			$votes ? update_option( $opt, $votes, false ) : delete_option( $opt );
		}
		$l       = self::learned( $id );
		$changed = ! isset( $l[ $d ] ) || $l[ $d ]['u'] !== $url;
		$l[ $d ] = array(
			'u' => $url,
			't' => time(),
		);
		$id ? update_post_meta( $id, self::META, wp_slash( $l ) ) : update_option( self::HOME, $l, false );
		if ( $changed ) {
			self::purge( $id );
		}
		return true;
	}

	/**
	 * Vacía la caché de esa página sola.
	 *
	 * @param int $id Página.
	 */
	private static function purge( $id ) {
		$url = $id ? get_permalink( $id ) : home_url( '/' );
		if ( OPRO_Cache::own_enabled() ) {
			OPRO_PageCache::purge_url( $url );
		}
		do_action( 'litespeed_purge_url', $url ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Acción de LiteSpeed Cache.
	}

	/**
	 * Deja solo imágenes propias que existen en wp-content.
	 *
	 * @param string $url Dirección.
	 * @return string URL sin parámetros, o ''.
	 */
	public static function clean( $url ) {
		$url = (string) strtok( trim( $url ), '?#' );
		if ( ! preg_match( '#^https?://[^\s"\'<>\\\\]+\.(?:jpe?g|png|gif|webp|avif|svg)$#i', $url ) || false !== strpos( $url, '..' ) ) {
			return '';
		}
		return self::file_of( $url ) ? esc_url_raw( $url ) : '';
	}

	/**
	 * Archivo de una imagen de wp-content.
	 *
	 * @param string $url Dirección.
	 * @return string Ruta o ''.
	 */
	private static function file_of( $url ) {
		$base = preg_replace( '#^https?:#', '', untrailingslashit( content_url() ) ) . '/';
		$bare = preg_replace( '#^https?:#', '', $url );
		if ( 0 !== strpos( $bare, $base ) ) {
			return '';
		}
		$f = trailingslashit( WP_CONTENT_DIR ) . rawurldecode( substr( $bare, strlen( $base ) ) );
		return false === strpos( $f, '..' ) && is_file( $f ) ? $f : '';
	}

	/**
	 * Forma comparable de una dirección: sin dominio, parámetros ni la copia .webp/.avif.
	 *
	 * @param string $url Dirección.
	 * @return string
	 */
	private static function norm( $url ) {
		$url = (string) strtok( html_entity_decode( trim( $url ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ), '?#' );
		$url = preg_replace( '#^(?:https?:)?//[^/]+#i', '', $url );
		return rawurldecode( preg_replace( '#(\.(?:jpe?g|png))\.(?:webp|avif)$#i', '$1', $url ) );
	}

	/**
	 * Da prioridad a la imagen aprendida (paso del procesado del HTML).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function apply( $html ) {
		if ( null === self::$id ) {
			return $html;
		}
		$l = self::learned( self::$id );
		$w = array();
		foreach ( array( 'm', 'd' ) as $d ) {
			if ( ! empty( $l[ $d ]['u'] ) && self::file_of( $l[ $d ]['u'] ) ) {
				$w[ $d ] = $l[ $d ]['u'];
			}
		}
		if ( ! $w ) {
			return $html;
		}
		if ( ! preg_match_all( '#<img\b[^>]*>#i', $html, $tags, PREG_OFFSET_CAPTURE ) ) {
			$tags = array( array() );
		}
		$hit = array(); // Dispositivo => índice de la etiqueta.
		foreach ( $w as $d => $u ) {
			$n = self::norm( $u );
			foreach ( $tags[0] as $i => $t ) {
				if ( in_array( $n, self::urls_of( $t[0] ), true ) ) {
					$hit[ $d ] = $i;
					break;
				}
			}
		}
		// Precarga: una por imagen distinta; si celular y computadora usan la misma, sin "media".
		$links = array();
		foreach ( $w as $d => $u ) {
			$tag = isset( $hit[ $d ] ) ? self::preload_img( $html, $tags[0][ $hit[ $d ] ] ) : self::preload_url( $u );
			if ( '' !== $tag ) {
				$links[ $tag ][] = $d;
			}
		}
		$out = '';
		foreach ( $links as $tag => $ds ) {
			$media = count( $ds ) > 1 ? '' : ( 'm' === $ds[0] ? ' media="(max-width: 767px)"' : ' media="(min-width: 768px)"' );
			$out  .= '<link rel="preload" as="image" fetchpriority="high"' . $media . $tag . ' data-opro-lcp>' . "\n";
		}
		// Las etiquetas se cambian de atrás para adelante, así las posiciones siguen valiendo.
		if ( $hit ) {
			for ( $i = count( $tags[0] ) - 1; $i >= 0; $i-- ) {
				list( $t, $pos ) = $tags[0][ $i ];
				$new             = $t;
				if ( in_array( $i, $hit, true ) ) {
					$new = preg_replace( '#\s(?:loading|fetchpriority|decoding|data-no-lazy)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $t );
					$new = preg_replace( '#(\ssizes\s*=\s*["\'])auto,\s*#i', '$1', $new ); // "auto" solo vale con carga diferida.
					$new = preg_replace( '#^<img\b#i', '<img fetchpriority="high" data-no-lazy="1"', $new );
				} elseif ( false !== stripos( $t, 'fetchpriority' ) ) {
					$new = preg_replace( '#\sfetchpriority\s*=\s*["\']?high["\']?#i', '', $t ); // Una sola con prioridad alta.
				}
				if ( is_string( $new ) && $new !== $t ) {
					$html = substr_replace( $html, $new, $pos, strlen( $t ) );
				}
			}
		}
		if ( '' !== $out ) {
			$at = preg_match( '#<head\b[^>]*>(?:\s*<meta\s+charset[^>]*>)?#i', $html, $m, PREG_OFFSET_CAPTURE ) ? $m[0][1] + strlen( $m[0][0] ) : false;
			if ( false !== $at ) {
				$html = substr_replace( $html, "\n" . $out, $at, 0 );
			}
		}
		return $html;
	}

	/**
	 * Direcciones comparables de una etiqueta img.
	 *
	 * @param string $tag Etiqueta.
	 * @return string[]
	 */
	private static function urls_of( $tag ) {
		$out = array();
		if ( preg_match_all( '#\s(?:data-(?:lazy-)?)?(src|srcset)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#i', $tag, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				$v = '' !== $x[2] ? $x[2] : ( isset( $x[3] ) ? $x[3] : '' );
				foreach ( 'srcset' === strtolower( $x[1] ) ? preg_split( '#,\s+#', $v ) : array( $v ) as $one ) {
					$out[] = self::norm( preg_replace( '#\s+[\d.]+[wx]\s*,?$#', '', trim( $one ) ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Atributos de precarga a partir de la etiqueta (con sus tamaños).
	 *
	 * @param string $html HTML.
	 * @param array  $t    [ etiqueta, posición ].
	 * @return string
	 */
	private static function preload_img( $html, $t ) {
		// Dentro de <picture> el navegador puede elegir otro archivo: alcanza con la prioridad de la etiqueta.
		$before = substr( $html, max( 0, $t[1] - 3000 ), min( 3000, $t[1] ) );
		$open   = strripos( $before, '<picture' );
		if ( false !== $open && false === stripos( $before, '</picture', $open ) ) {
			return '';
		}
		$get = function ( $a ) use ( $t ) {
			return preg_match( '#\s' . $a . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#i', $t[0], $m ) ? ( '' !== $m[1] ? $m[1] : ( isset( $m[2] ) ? $m[2] : '' ) ) : '';
		};
		$src = $get( 'src' );
		if ( '' === $src || 0 === stripos( $src, 'data:' ) ) {
			$src = $get( 'data-src' );
		}
		if ( '' === $src ) {
			return '';
		}
		$q   = function ( $v ) {
			return esc_attr( html_entity_decode( $v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) );
		};
		$out = ' href="' . $q( $src ) . '"';
		$set = $get( 'srcset' );
		$set = '' === $set ? $get( 'data-srcset' ) : $set;
		if ( '' !== $set ) {
			$sizes = preg_replace( '#^auto,\s*#i', '', $get( 'sizes' ) );
			$out  .= ' imagesrcset="' . $q( $set ) . '" imagesizes="' . $q( '' !== $sizes && 'auto' !== strtolower( $sizes ) ? $sizes : '100vw' ) . '"';
		}
		return $out;
	}

	/**
	 * Atributos de precarga de un fondo (imagen que está en el CSS).
	 *
	 * @param string $u Dirección.
	 * @return string
	 */
	private static function preload_url( $u ) {
		return ' href="' . esc_url( $u ) . '"';
	}

	/**
	 * Al guardar una página puede cambiar la imagen de arriba: se vuelve a aprender.
	 *
	 * @param int $id Página.
	 */
	public static function forget( $id ) {
		if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
			return;
		}
		delete_post_meta( $id, self::META );
		delete_post_meta( $id, self::VOTES );
	}

	/**
	 * Resumen para el panel.
	 *
	 * @return array [ páginas aprendidas, con imagen ]
	 */
	public static function stats() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = (array) $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 2000", self::META ) );
		$home = get_option( self::HOME );
		$n    = count( $rows ) + ( $home ? 1 : 0 );
		$img  = $home && preg_match( '#https?://#', maybe_serialize( $home ) ) ? 1 : 0;
		foreach ( $rows as $r ) {
			$img += preg_match( '#https?://#', $r ) ? 1 : 0;
		}
		return array( $n, $img );
	}
}
