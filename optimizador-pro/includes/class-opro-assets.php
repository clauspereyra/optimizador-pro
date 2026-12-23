<?php
/**
 * Complementos por página (v2.14): no cargar el CSS y JS de un plugin en las páginas donde no se usa.
 *
 * Primero se prueba (solo lo ven los administradores con sesión) y después se publica. Si alguien edita la página,
 * la regla se suspende sola: el contenido nuevo podría necesitar ese plugin.
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reglas por página.
 */
class OPRO_Assets {

	const OPTION = 'opro_assets';

	/**
	 * Plugins que se sacan en esta visita.
	 *
	 * @var array
	 */
	private static $off = array();

	/**
	 * Reglas.
	 *
	 * @return array [ live => [ id => [ slug => 1, _m => fecha ] ], test => igual ]
	 */
	public static function rules() {
		$r = get_option( self::OPTION );
		return array_merge( array( 'live' => array(), 'test' => array() ), is_array( $r ) ? $r : array() );
	}

	/**
	 * Plugins que nunca se ofrecen: sin ellos la página se cae, o los usa todo el sitio.
	 *
	 * @return array
	 */
	private static function never() {
		return array( 'elementor', 'elementor-pro', 'pro-elements', 'optimizador-pro', 'js_composer', 'bb-plugin', 'litespeed-cache', 'complianz-gdpr', 'cookie-law-info', 'cookieyes' );
	}

	/**
	 * Hook del sitio público.
	 */
	public static function init() {
		add_action( 'wp', array( __CLASS__, 'detect' ) );
	}

	/**
	 * ¿Hay reglas para esta página?
	 */
	public static function detect() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_singular() || is_preview() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || isset( $_GET['opro_w'] ) || self::shop_page() ) {
			return; // opro_w: el análisis de peso mira la página completa.
		}
		$id = (int) get_queried_object_id();
		$r  = self::rules();
		$x  = isset( $r['live'][ $id ] ) ? $r['live'][ $id ] : array();
		if ( isset( $r['test'][ $id ] ) && current_user_can( 'manage_options' ) ) {
			$x = $r['test'][ $id ];
		}
		if ( ! $x || (string) ( $x['_m'] ?? '' ) !== (string) get_post_field( 'post_modified_gmt', $id ) ) {
			return; // Cambió después de la regla: se carga todo hasta que alguien la confirme.
		}
		unset( $x['_m'] );
		self::$off = array_keys( $x );
		// En cada momento en que WordPress está por imprimir: los widgets agregan archivos mientras se arma la página.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'sweep' ), 99999 );
		add_action( 'wp_print_styles', array( __CLASS__, 'sweep' ), 0 );
		add_action( 'wp_print_scripts', array( __CLASS__, 'sweep' ), 0 );
		add_action( 'wp_footer', array( __CLASS__, 'sweep' ), 19 );
	}

	/**
	 * Carrito, pago y cuenta: nunca se tocan.
	 *
	 * @param int $id Página (0 = la actual).
	 * @return bool
	 */
	private static function shop_page( $id = 0 ) {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return false;
		}
		$id = $id ? $id : (int) get_queried_object_id();
		return in_array( $id, array( (int) wc_get_page_id( 'cart' ), (int) wc_get_page_id( 'checkout' ), (int) wc_get_page_id( 'myaccount' ) ), true );
	}

	/**
	 * Saca de la cola lo de esos plugins. Lo que otro archivo necesita como dependencia se sigue cargando.
	 */
	public static function sweep() {
		foreach ( array( wp_styles(), wp_scripts() ) as $deps ) {
			foreach ( (array) $deps->queue as $h ) {
				$src = isset( $deps->registered[ $h ] ) ? (string) $deps->registered[ $h ]->src : '';
				foreach ( self::$off as $slug ) {
					if ( false !== strpos( $src, '/plugins/' . $slug . '/' ) ) {
						$deps->dequeue( $h );
						break;
					}
				}
			}
		}
	}

	/**
	 * Lo que se puede elegir, a partir del último análisis de peso.
	 *
	 * @return array id => [ title, url, plugins => [ slug => [ label, gz, unused ] ] ]
	 */
	public static function choices() {
		$out = array();
		foreach ( (array) ( OPRO_Weight::saved()['owners'] ?? array() ) as $o ) {
			$slug = 0 === strpos( (string) ( $o['owner'] ?? '' ), 'plugin:' ) ? substr( $o['owner'], 7 ) : '';
			if ( '' === $slug || in_array( $slug, self::never(), true ) || empty( $o['on'] ) ) {
				continue;
			}
			foreach ( $o['on'] as $url ) {
				$id = self::page_id( $url );
				if ( ! $id || self::shop_page( $id ) ) {
					continue;
				}
				$out[ $id ]['title']            = get_the_title( $id );
				$out[ $id ]['url']              = $url;
				$out[ $id ]['plugins'][ $slug ] = array( $o['label'], (int) $o['gz'], in_array( $url, (array) ( $o['idle'] ?? array() ), true ) );
			}
		}
		return $out;
	}

	/**
	 * Página de una dirección.
	 *
	 * @param string $url URL.
	 * @return int
	 */
	private static function page_id( $url ) {
		if ( untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) ) ) {
			return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		}
		return (int) url_to_postid( $url );
	}

	/**
	 * Guarda lo elegido para probar.
	 *
	 * @param string $list Pares "id:slug" separados por coma.
	 * @return int|WP_Error Cantidad de reglas.
	 */
	public static function save_test( $list ) {
		$c = self::choices();
		$r = self::rules();
		$t = array();
		$n = 0;
		foreach ( array_filter( explode( ',', $list ) ) as $p ) {
			list( $id, $slug ) = array_pad( explode( ':', $p, 2 ), 2, '' );
			$id                = (int) $id;
			// Solo lo que salió del análisis, o lo que ya estaba.
			if ( isset( $c[ $id ]['plugins'][ $slug ] ) || isset( $r['live'][ $id ][ $slug ] ) ) {
				$t[ $id ][ $slug ] = 1;
				$t[ $id ]['_m']    = (string) get_post_field( 'post_modified_gmt', $id );
				$n++;
			}
		}
		if ( ! $n && ! $r['live'] ) {
			return new WP_Error( 'opro', __( 'Marcá al menos un plugin.', 'optimizador-pro' ) );
		}
		// Las páginas que se dejaron sin marcar también son parte de la prueba.
		foreach ( array_keys( $r['live'] ) as $id ) {
			if ( ! isset( $t[ $id ] ) ) {
				$t[ $id ] = array( '_m' => (string) get_post_field( 'post_modified_gmt', $id ) );
			}
		}
		$r['test'] = $t;
		update_option( self::OPTION, $r, true );
		return $n;
	}

	/**
	 * Publica la prueba para todos.
	 *
	 * @return int|WP_Error
	 */
	public static function publish() {
		$r = self::rules();
		if ( ! $r['test'] ) {
			return new WP_Error( 'opro', __( 'No hay nada en prueba.', 'optimizador-pro' ) );
		}
		$old  = OPRO_Changes::snapshot_option( self::OPTION );
		$live = array_filter( $r['test'], function ( $x ) { return count( $x ) > 1; } );
		$n    = array_sum( array_map( 'count', $live ) ) - count( $live );
		if ( is_array( $old ) ) {
			$old['test'] = array();
		}
		update_option( self::OPTION, array( 'live' => $live, 'test' => array() ), true );
		OPRO_Changes::record(
			__( 'Complementos por página', 'optimizador-pro' ),
			'options',
			array( array( 'option' => self::OPTION, 'old' => $old, 'new' => OPRO_Changes::snapshot_option( self::OPTION ) ) ),
			/* translators: %d: rules */
			array( sprintf( __( '%d reglas', 'optimizador-pro' ), $n ) )
		);
		OPRO_Cache::purge_all();
		return $n;
	}

	/**
	 * Descarta la prueba.
	 */
	public static function discard() {
		$r         = self::rules();
		$r['test'] = array();
		update_option( self::OPTION, $r, true );
	}

	/**
	 * Tarjeta en Peso.
	 */
	public static function render() {
		$c = self::choices();
		$r = self::rules();
		foreach ( $r['live'] as $id => $x ) { // Reglas de páginas que no entraron en el último análisis.
			foreach ( array_keys( $x ) as $slug ) {
				if ( '_m' !== $slug && ! isset( $c[ $id ]['plugins'][ $slug ] ) && get_permalink( $id ) ) {
					$c[ $id ]['title']            = get_the_title( $id );
					$c[ $id ]['url']              = get_permalink( $id );
					$c[ $id ]['plugins'][ $slug ] = array( $slug, 0, false );
				}
			}
		}
		echo '<div class="opro-card" id="opro-assets"><h2>' . esc_html__( 'Complementos por página', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Marcá en qué páginas no hace falta un plugin y deja de cargarse ahí. Primero queda en prueba: solo lo ves vos, con la sesión iniciada. Recorré esas páginas, probá menús, formularios y botones, y recién ahí publicalo. Carrito, pago y mi cuenta no se tocan nunca.', 'optimizador-pro' ) . '</p>';
		if ( ! $c ) {
			echo '<p>' . esc_html__( 'Volvé a analizar el peso para ver qué se puede sacar en cada página.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		$set = $r['test'] ? $r['test'] : $r['live'];
		echo '<div class="opro-assets-list">';
		foreach ( $c as $id => $p ) {
			$stale = isset( $r['live'][ $id ] ) && count( $r['live'][ $id ] ) > 1 && (string) $r['live'][ $id ]['_m'] !== (string) get_post_field( 'post_modified_gmt', $id );
			echo '<details' . ( ! empty( $set[ $id ] ) || $stale ? ' open' : '' ) . '><summary><strong>' . esc_html( $p['title'] ) . '</strong>' . ( $stale ? ' <span class="opro-badge badge-warn">' . esc_html__( 'en pausa: la página se editó, volvé a confirmarla', 'optimizador-pro' ) . '</span>' : '' ) . '</summary><p><a href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Abrir la página', 'optimizador-pro' ) . '</a></p>';
			foreach ( $p['plugins'] as $slug => $x ) {
				echo '<p style="margin:4px 0"><label><input type="checkbox" class="opro-asset" value="' . esc_attr( $id . ':' . $slug ) . '"' . checked( isset( $set[ $id ][ $slug ] ), true, false ) . '> ' . esc_html__( 'No cargar', 'optimizador-pro' ) . ' <strong>' . esc_html( $x[0] ) . '</strong>' . ( $x[1] ? ' <span class="opro-muted">' . esc_html( size_format( $x[1] ) ) . '</span>' : '' ) . ( $x[2] ? ' <span class="opro-badge badge-ok">' . esc_html__( 'no se encontró en uso', 'optimizador-pro' ) . '</span>' : '' ) . '</label></p>';
			}
			echo '</details>';
		}
		echo '</div><p>';
		if ( $r['test'] ) {
			echo '<span class="opro-badge badge-warn">' . esc_html__( 'Hay una prueba sin publicar', 'optimizador-pro' ) . '</span></p><p><button type="button" class="button button-primary opro-as-op" data-op="as_publish" data-confirm="' . esc_attr__( '¿Ya recorriste esas páginas y anda todo? Se aplica para todos los visitantes. Se puede deshacer desde el Historial.', 'optimizador-pro' ) . '">' . esc_html__( 'Publicar para todos', 'optimizador-pro' ) . '</button> <button type="button" class="button" id="opro-assets-save">' . esc_html__( 'Actualizar la prueba', 'optimizador-pro' ) . '</button> <button type="button" class="button-link opro-as-op" data-op="as_discard">' . esc_html__( 'Descartar', 'optimizador-pro' ) . '</button>';
		} else {
			echo '<button type="button" class="button button-primary" id="opro-assets-save">' . esc_html__( 'Probar (solo lo ves vos)', 'optimizador-pro' ) . '</button>';
		}
		echo '</p></div>';
	}
}
