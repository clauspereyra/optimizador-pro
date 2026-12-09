<?php
/**
 * Plugins de caché: detección, vaciado y revisión de WP Fastest Cache.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trabaja con el plugin de caché que tenga el sitio (no reemplaza la caché de página).
 */
class OPRO_Cache {

	const WPFC_OPTION = 'WpFastestCache';

	/**
	 * Plugins de caché de página conocidos: clave => [ etiqueta, función que detecta si está activo ].
	 *
	 * @return array
	 */
	private static function known() {
		return array(
			'litespeed'   => array( 'LiteSpeed Cache', defined( 'LSCWP_V' ) ),
			'wpfc'        => array( 'WP Fastest Cache', class_exists( 'WpFastestCache' ) || defined( 'WPFC_WP_PLUGIN_DIR' ) ),
			'rocket'      => array( 'WP Rocket', defined( 'WP_ROCKET_VERSION' ) ),
			'w3tc'        => array( 'W3 Total Cache', defined( 'W3TC' ) ),
			'supercache'  => array( 'WP Super Cache', defined( 'WPCACHEHOME' ) ),
			'breeze'      => array( 'Breeze', defined( 'BREEZE_VERSION' ) ),
			'sg'          => array( 'SiteGround Optimizer', defined( 'SiteGround_Optimizer\VERSION' ) || function_exists( 'sg_cachepress_purge_cache' ) ),
			'enabler'     => array( 'Cache Enabler', defined( 'CACHE_ENABLER_VERSION' ) || class_exists( 'Cache_Enabler' ) ),
			'hummingbird' => array( 'Hummingbird', defined( 'WPHB_VERSION' ) ),
			'nitropack'   => array( 'NitroPack', defined( 'NITROPACK_VERSION' ) ),
			'flyingpress' => array( 'FlyingPress', defined( 'FLYING_PRESS_VERSION' ) ),
			'wpo'         => array( 'WP-Optimize', defined( 'WPO_VERSION' ) && class_exists( 'WPO_Page_Cache' ) ),
			'comet'       => array( 'Comet Cache', defined( 'COMET_CACHE_VERSION' ) || class_exists( 'WebSharks\CometCache\Plugin' ) ),
			'swift'       => array( 'Swift Performance', defined( 'SWIFT_PERFORMANCE_VER' ) ),
			'opro'        => array( __( 'Caché de Optimizador Pro', 'optimizador-pro' ), self::own_enabled() ),
		);
	}

	/**
	 * ¿Está activa la caché propia? (sin cargar su clase)
	 *
	 * @return bool
	 */
	public static function own_enabled() {
		$c = get_option( 'opro_pagecache', array() );
		return is_array( $c ) && ! empty( $c['enabled'] );
	}

	/**
	 * Tipo de servidor.
	 *
	 * @return string litespeed|apache|nginx|other
	 */
	public static function server() {
		$sw = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		if ( false !== strpos( $sw, 'litespeed' ) || isset( $_SERVER['LSWS_EDITION'] ) || ( function_exists( 'php_sapi_name' ) && 'litespeed' === php_sapi_name() ) ) {
			return 'litespeed';
		}
		if ( false !== strpos( $sw, 'nginx' ) ) {
			return 'nginx';
		}
		if ( false !== strpos( $sw, 'apache' ) ) {
			return 'apache';
		}
		return 'other';
	}

	/**
	 * Plugins de caché activos.
	 *
	 * @return array clave => etiqueta.
	 */
	public static function active() {
		$out = array();
		foreach ( self::known() as $k => $row ) {
			if ( $row[1] ) {
				$out[ $k ] = $row[0];
			}
		}
		return $out;
	}

	/**
	 * Plugin de caché principal ('' si no hay).
	 *
	 * @return string
	 */
	public static function main() {
		$a = self::active();
		return $a ? (string) key( $a ) : '';
	}

	/**
	 * ¿Hay un plugin de caché que no sea LiteSpeed?
	 *
	 * @return bool
	 */
	public static function other_than_litespeed() {
		$a = self::active();
		unset( $a['litespeed'] );
		return ! empty( $a );
	}

	/**
	 * Vacía la caché de página del plugin que haya (cualquiera de los conocidos).
	 */
	public static function purge_all() {
		if ( self::own_enabled() ) {
			OPRO_PageCache::purge_all();
		}
		if ( defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_all' );
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		do_action( 'breeze_clear_all_cache' );
		do_action( 'cache_enabler_clear_complete_cache' );
		if ( class_exists( 'WpFastestCache' ) ) {
			// WP Fastest Cache: acción documentada; si no existe, se usa el objeto global.
			if ( has_action( 'wpfc_clear_all_cache' ) ) {
				do_action( 'wpfc_clear_all_cache', true );
			} elseif ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
				$GLOBALS['wp_fastest_cache']->deleteCache( true );
			}
		}
	}

	/* =====================================================================
	 * WP Fastest Cache
	 * ================================================================== */

	/**
	 * Configuración guardada de WP Fastest Cache.
	 *
	 * @return array|null
	 */
	public static function wpfc_settings() {
		$raw = get_option( self::WPFC_OPTION, null );
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( is_string( $raw ) && '' !== $raw ) {
			$d = json_decode( $raw, true );
			return is_array( $d ) ? $d : null;
		}
		return null;
	}

	/**
	 * Recomendaciones para WP Fastest Cache con Elementor y Astra.
	 *
	 * "auto" = se puede cambiar sin pasar por la pantalla del plugin (solo opciones que WP Fastest Cache
	 * lee en cada visita; las que tocan el .htaccess, como Gzip o Caché del navegador, se cambian a mano).
	 *
	 * @return array clave => [ etiqueta, recomendado (bool), auto (bool), por qué ].
	 */
	public static function wpfc_recommended() {
		return array(
			'wpFastestCacheStatus'           => array( __( 'Sistema de caché', 'optimizador-pro' ), true, false, __( 'Es la función principal: sin esto no hay caché de página.', 'optimizador-pro' ) ),
			'wpFastestCacheLoggedInUser'     => array( __( 'Usuarios conectados: no mostrar la caché', 'optimizador-pro' ), true, true, __( 'Así vos ves los cambios al editar y no la versión guardada.', 'optimizador-pro' ) ),
			'wpFastestCacheNewPost'          => array( __( 'Vaciar la caché al publicar', 'optimizador-pro' ), true, true, __( 'Si no, lo nuevo no aparece hasta vaciar la caché a mano.', 'optimizador-pro' ) ),
			'wpFastestCacheUpdatePost'       => array( __( 'Vaciar la caché al actualizar', 'optimizador-pro' ), true, true, __( 'Los cambios en una página se ven enseguida.', 'optimizador-pro' ) ),
			'wpFastestCacheMinifyHtml'       => array( __( 'Minimizar HTML', 'optimizador-pro' ), true, true, __( 'Reduce el tamaño de la página sin riesgo.', 'optimizador-pro' ) ),
			'wpFastestCacheMinifyCss'        => array( __( 'Minimizar CSS', 'optimizador-pro' ), true, true, __( 'Archivos CSS más chicos.', 'optimizador-pro' ) ),
			'wpFastestCacheCombineCss'       => array( __( 'Combinar CSS', 'optimizador-pro' ), false, true, __( 'Con Elementor suele romper estilos, y en servidores con HTTP/2 no acelera.', 'optimizador-pro' ) ),
			'wpFastestCacheCombineJs'        => array( __( 'Combinar JS (header)', 'optimizador-pro' ), false, true, __( 'Rompe menús, sliders y widgets de Elementor que dependen de jQuery.', 'optimizador-pro' ) ),
			'wpFastestCacheCombineJsPowerFul' => array( __( 'Combinar JS Plus (footer)', 'optimizador-pro' ), false, true, __( 'Mismo riesgo que combinar JS.', 'optimizador-pro' ) ),
			'wpFastestCachePreload'          => array( __( 'Precargar', 'optimizador-pro' ), false, false, __( 'En hosting compartido recorre todo el sitio y consume muchos recursos (puede causar errores 504). Apagalo desde su pantalla: también detiene la tarea programada.', 'optimizador-pro' ) ),
			'wpFastestCacheGzip'             => array( __( 'Gzip', 'optimizador-pro' ), true, false, __( 'Comprime lo que envía el servidor. Se activa desde su pantalla porque escribe el .htaccess.', 'optimizador-pro' ) ),
			'wpFastestCacheLBC'              => array( __( 'Caché del navegador', 'optimizador-pro' ), true, false, __( 'Las visitas que vuelven no descargan todo de nuevo. Se activa desde su pantalla (escribe el .htaccess).', 'optimizador-pro' ) ),
			'wpFastestCacheMobile'           => array( __( 'Móvil: no mostrar la versión de escritorio', 'optimizador-pro' ), false, true, __( 'Astra es adaptable: la misma caché sirve para celulares y computadoras.', 'optimizador-pro' ) ),
		);
	}

	/**
	 * Estado de cada recomendación.
	 *
	 * @return array|null Filas [ key, label, current, target, auto, why, ok ], o null si no hay WP Fastest Cache.
	 */
	public static function wpfc_review() {
		if ( ! class_exists( 'WpFastestCache' ) && ! defined( 'WPFC_WP_PLUGIN_DIR' ) ) {
			return null;
		}
		$s    = self::wpfc_settings();
		$s    = is_array( $s ) ? $s : array();
		$rows = array();
		foreach ( self::wpfc_recommended() as $k => $r ) {
			$cur    = ! empty( $s[ $k ] ) && 'off' !== $s[ $k ];
			$rows[] = array(
				'key'     => $k,
				'label'   => $r[0],
				'current' => $cur,
				'target'  => $r[1],
				'auto'    => $r[2],
				'why'     => $r[3],
				'ok'      => $cur === $r[1],
			);
		}
		return $rows;
	}

	/**
	 * Aplica las recomendaciones que se pueden cambiar sin riesgo y guarda una copia para deshacer.
	 *
	 * @return array|WP_Error
	 */
	public static function wpfc_apply() {
		$review = self::wpfc_review();
		if ( null === $review ) {
			return new WP_Error( 'opro_cache', __( 'WP Fastest Cache no está activo.', 'optimizador-pro' ) );
		}
		$raw = get_option( self::WPFC_OPTION, null );
		$s   = self::wpfc_settings();
		if ( ! is_array( $s ) ) {
			return new WP_Error( 'opro_cache', __( 'Primero guardá una vez los ajustes de WP Fastest Cache desde su pantalla.', 'optimizador-pro' ) );
		}
		$changed = array();
		foreach ( $review as $r ) {
			if ( $r['ok'] || ! $r['auto'] ) {
				continue;
			}
			if ( $r['target'] ) {
				$s[ $r['key'] ] = 'on';
			} else {
				unset( $s[ $r['key'] ] );
			}
			$changed[] = $r['label'] . ': ' . ( $r['target'] ? __( 'sí', 'optimizador-pro' ) : __( 'no', 'optimizador-pro' ) );
		}
		if ( ! $changed ) {
			return new WP_Error( 'opro_cache', __( 'No hay nada para cambiar automáticamente: lo que falta se cambia desde la pantalla de WP Fastest Cache.', 'optimizador-pro' ) );
		}
		$new = is_string( $raw ) ? wp_json_encode( $s ) : $s;
		update_option( self::WPFC_OPTION, $new );
		OPRO_Changes::record(
			__( 'WP Fastest Cache: configuración recomendada', 'optimizador-pro' ),
			'options',
			array(
				array(
					'option' => self::WPFC_OPTION,
					'old'    => null === $raw ? OPRO_Changes::MISSING : $raw,
					'new'    => $new,
				),
			),
			$changed
		);
		self::purge_all();
		return array( 'changed' => $changed );
	}
}
