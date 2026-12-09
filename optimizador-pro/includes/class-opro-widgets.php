<?php
/**
 * Widgets de Elementor por plugin: qué addon se usa, cuánto y dónde.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lee _elementor_data de páginas, entradas y plantillas (por lotes) y atribuye cada widget a su plugin.
 */
class OPRO_Widgets {

	const OPTION = 'opro_widgets';
	const TMP    = 'opro_widgets_tmp';
	const BATCH  = 25;

	/**
	 * Resultado guardado.
	 *
	 * @return array|null
	 */
	public static function saved() {
		$w = get_option( self::OPTION, null );
		return is_array( $w ) ? $w : null;
	}

	/**
	 * ¿Elementor está activo?
	 *
	 * @return bool
	 */
	public static function available() {
		return defined( 'ELEMENTOR_VERSION' ) || class_exists( '\Elementor\Plugin' );
	}

	/**
	 * Slug del plugin al que pertenece un archivo.
	 *
	 * @param string $file Archivo.
	 * @return string
	 */
	public static function plugin_of_file( $file ) {
		$file = wp_normalize_path( (string) $file );
		$base = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		if ( 0 === strpos( $file, $base ) ) {
			$rest = substr( $file, strlen( $base ) );
			$slug = false !== strpos( $rest, '/' ) ? strstr( $rest, '/', true ) : basename( $rest, '.php' );
			return sanitize_key( $slug );
		}
		if ( defined( 'WPMU_PLUGIN_DIR' ) && 0 === strpos( $file, wp_normalize_path( WPMU_PLUGIN_DIR ) ) ) {
			return 'mu-plugins';
		}
		if ( 0 === strpos( $file, wp_normalize_path( get_theme_root() ) ) ) {
			return 'theme';
		}
		return '';
	}

	/**
	 * Widgets registrados: nombre => [ plugin, título ].
	 *
	 * @return array
	 */
	public static function registry() {
		$map = array();
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return $map;
		}
		$el = \Elementor\Plugin::instance();
		if ( ! isset( $el->widgets_manager ) || ! is_object( $el->widgets_manager ) ) {
			return $map;
		}
		try {
			$types = $el->widgets_manager->get_widget_types();
		} catch ( \Throwable $e ) {
			return $map;
		}
		foreach ( (array) $types as $name => $widget ) {
			if ( ! is_object( $widget ) ) {
				continue;
			}
			$slug = '';
			try {
				$ref  = new ReflectionClass( $widget );
				$slug = self::plugin_of_file( (string) $ref->getFileName() );
			} catch ( \Throwable $e ) {
				$slug = '';
			}
			$title = '';
			if ( method_exists( $widget, 'get_title' ) ) {
				try {
					$title = wp_strip_all_tags( (string) $widget->get_title() );
				} catch ( \Throwable $e ) {
					$title = '';
				}
			}
			// WordPress core widgets envueltos por Elementor ("wp-widget-…").
			if ( 0 === strpos( (string) $name, 'wp-widget-' ) && '' === $slug ) {
				$slug = 'wordpress';
			}
			$map[ (string) $name ] = array( $slug ? $slug : 'elementor', $title ? $title : (string) $name );
		}
		return $map;
	}

	/**
	 * Por prefijo, cuando el widget no está registrado (plugin desactivado o error al cargar).
	 *
	 * @param string $name Widget.
	 * @return string
	 */
	public static function guess( $name ) {
		$prefixes = array(
			'premium-'      => 'premium-addons-for-elementor',
			'eael-'         => 'essential-addons-for-elementor-lite',
			'ha-'           => 'happy-elementor-addons',
			'elementskit-'  => 'elementskit-lite',
			'ekit'          => 'elementskit-lite',
			'ucaddon_'      => 'unlimited-elements-for-elementor',
			'tp-'           => 'the-plus-addons-for-elementor-page-builder',
			'jkit_'         => 'jeg-elementor-kit',
			'wpr-'          => 'royal-elementor-addons',
			'hfe-'          => 'header-footer-elementor',
			'uael-'         => 'ultimate-elementor',
			'pp-'           => 'powerpack-lite-for-elementor',
			'exad-'         => 'exclusive-addons-for-elementor',
			'ae-'           => 'anywhere-elementor',
			'dce-'          => 'dynamic-content-for-elementor',
			'lottie'        => 'elementor-pro',
		);
		foreach ( $prefixes as $p => $slug ) {
			if ( 0 === strpos( $name, $p ) ) {
				return $slug;
			}
		}
		return '';
	}

	/**
	 * IDs de contenidos con datos de Elementor.
	 *
	 * @return int[]
	 */
	private static function ids() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data'
			WHERE p.post_status IN ('publish','private','future') AND p.post_type NOT IN ('revision','nav_menu_item','attachment') AND m.meta_value <> '' AND m.meta_value <> '[]'
			ORDER BY p.ID ASC LIMIT 3000"
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Comienza el análisis.
	 *
	 * @return array [ total ]
	 */
	public static function start() {
		$ids = self::ids();
		set_transient(
			self::TMP,
			array(
				'ids'  => $ids,
				'reg'  => self::registry(),
				'used' => array(),
			),
			HOUR_IN_SECONDS
		);
		return array(
			'total'   => count( $ids ),
			'batches' => (int) ceil( count( $ids ) / self::BATCH ),
		);
	}

	/**
	 * Junta los widgets de un árbol de Elementor.
	 *
	 * @param array $elements Elementos.
	 * @param array $found    nombre => cantidad (por referencia).
	 * @param int   $depth    Profundidad.
	 */
	public static function collect( $elements, &$found, $depth = 0 ) {
		if ( $depth > 40 || ! is_array( $elements ) ) {
			return;
		}
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( isset( $el['elType'] ) && 'widget' === $el['elType'] && ! empty( $el['widgetType'] ) ) {
				$n           = (string) $el['widgetType'];
				$found[ $n ] = ( isset( $found[ $n ] ) ? $found[ $n ] : 0 ) + 1;
			}
			if ( ! empty( $el['elements'] ) ) {
				self::collect( $el['elements'], $found, $depth + 1 );
			}
		}
	}

	/**
	 * Procesa un lote.
	 *
	 * @param int $batch Número de lote.
	 * @return array|WP_Error
	 */
	public static function batch( $batch ) {
		$tmp = get_transient( self::TMP );
		if ( ! is_array( $tmp ) ) {
			return new WP_Error( 'opro_widgets', __( 'El análisis venció: volvé a empezar.', 'optimizador-pro' ) );
		}
		$ids = array_slice( $tmp['ids'], $batch * self::BATCH, self::BATCH );
		foreach ( $ids as $id ) {
			$raw = get_post_meta( $id, '_elementor_data', true );
			if ( is_array( $raw ) ) {
				$data = $raw;
			} else {
				$data = json_decode( (string) $raw, true );
			}
			if ( ! is_array( $data ) ) {
				continue;
			}
			$found = array();
			self::collect( $data, $found );
			if ( ! $found ) {
				continue;
			}
			$p     = get_post( $id );
			$label = $p ? ( '' !== $p->post_title ? $p->post_title : '#' . $id ) : '#' . $id;
			if ( $p && 'elementor_library' === $p->post_type ) {
				/* translators: %s: template title */
				$label = sprintf( __( 'Plantilla: %s', 'optimizador-pro' ), $label );
			} elseif ( $p && ! in_array( $p->post_type, array( 'page', 'post' ), true ) ) {
				$label .= ' (' . $p->post_type . ')';
			}
			foreach ( $found as $name => $count ) {
				if ( ! isset( $tmp['used'][ $name ] ) ) {
					$tmp['used'][ $name ] = array(
						'count' => 0,
						'pages' => array(),
					);
				}
				$tmp['used'][ $name ]['count'] += $count;
				if ( count( $tmp['used'][ $name ]['pages'] ) < 12 ) {
					$tmp['used'][ $name ]['pages'][ $id ] = $label;
				}
				$tmp['used'][ $name ]['npages'] = ( isset( $tmp['used'][ $name ]['npages'] ) ? $tmp['used'][ $name ]['npages'] : 0 ) + 1;
			}
		}
		set_transient( self::TMP, $tmp, HOUR_IN_SECONDS );
		return array( 'done' => count( $ids ) );
	}

	/**
	 * Agrupa por plugin y guarda.
	 *
	 * @return array|WP_Error
	 */
	public static function finish() {
		$tmp = get_transient( self::TMP );
		if ( ! is_array( $tmp ) ) {
			return new WP_Error( 'opro_widgets', __( 'El análisis venció: volvé a empezar.', 'optimizador-pro' ) );
		}
		$names   = class_exists( 'OPRO_Weight' ) ? OPRO_Weight::plugin_names() : array();
		$reg     = (array) $tmp['reg'];
		$plugins = array();
		$ensure  = function ( $slug ) use ( &$plugins, $names ) {
			if ( ! isset( $plugins[ $slug ] ) ) {
				$label = isset( $names[ $slug ] ) ? $names[ $slug ] : ( 'elementor' === $slug ? 'Elementor' : ( 'theme' === $slug ? __( 'Tema', 'optimizador-pro' ) : ( 'wordpress' === $slug ? 'WordPress' : $slug ) ) );
				$plugins[ $slug ] = array(
					'slug'       => $slug,
					'name'       => $label,
					'registered' => 0,
					'active'     => isset( $names[ $slug ] ) || in_array( $slug, array( 'elementor', 'theme', 'wordpress' ), true ),
					'widgets'    => array(),
					'uses'       => 0,
					'pages'      => array(),
				);
			}
		};
		foreach ( $reg as $name => $info ) {
			$ensure( $info[0] );
			$plugins[ $info[0] ]['registered']++;
		}
		foreach ( (array) $tmp['used'] as $name => $u ) {
			if ( isset( $reg[ $name ] ) ) {
				$slug  = $reg[ $name ][0];
				$title = $reg[ $name ][1];
			} else {
				// No registrado: su plugin está desactivado o no existe, así que el widget no se dibuja.
				$guess = self::guess( $name );
				if ( $guess && isset( $names[ $guess ] ) ) {
					$slug  = $guess;
					$title = $name;
				} else {
					$slug  = 'unknown';
					$title = $guess ? $name . ' (' . $guess . ')' : $name;
				}
			}
			$ensure( $slug );
			if ( 'unknown' === $slug ) {
				$plugins[ $slug ]['name']   = __( 'Widgets sin plugin activo', 'optimizador-pro' );
				$plugins[ $slug ]['active'] = false;
			}
			$plugins[ $slug ]['widgets'][ $name ] = array(
				'title'  => $title,
				'count'  => (int) $u['count'],
				'npages' => isset( $u['npages'] ) ? (int) $u['npages'] : count( $u['pages'] ),
				'pages'  => array_values( $u['pages'] ),
			);
			$plugins[ $slug ]['uses'] += (int) $u['count'];
			foreach ( $u['pages'] as $pid => $pl ) {
				$plugins[ $slug ]['pages'][ $pid ] = $pl;
			}
		}
		foreach ( $plugins as &$pl ) {
			$pl['npages'] = count( $pl['pages'] );
			$pl['pages']  = array_slice( array_values( $pl['pages'] ), 0, 15 );
			uasort(
				$pl['widgets'],
				function ( $a, $b ) {
					return $b['count'] - $a['count'];
				}
			);
		}
		unset( $pl );
		// Addons primero (los que más interesa revisar), después Elementor, Pro, tema y WordPress.
		$core = array( 'elementor', 'elementor-pro', 'pro-elements', 'theme', 'wordpress' );
		uasort(
			$plugins,
			function ( $a, $b ) use ( $core ) {
				$ca = in_array( $a['slug'], $core, true ) ? 1 : 0;
				$cb = in_array( $b['slug'], $core, true ) ? 1 : 0;
				if ( $ca !== $cb ) {
					return $ca - $cb;
				}
				return $a['uses'] - $b['uses'];
			}
		);
		$result = array(
			'time'    => time(),
			'scanned' => count( $tmp['ids'] ),
			'plugins' => $plugins,
		);
		update_option( self::OPTION, $result, false );
		delete_transient( self::TMP );
		return $result;
	}

	/**
	 * Resumen corto para un plugin (para el ranking de peso).
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	public static function summary( $slug ) {
		$w = self::saved();
		if ( ! $w || ! isset( $w['plugins'][ $slug ] ) ) {
			return '';
		}
		$p = $w['plugins'][ $slug ];
		if ( ! $p['uses'] ) {
			return __( 'Widgets: no usás ninguno de sus widgets.', 'optimizador-pro' );
		}
		/* translators: 1: widgets, 2: uses, 3: pages */
		return sprintf( __( 'Widgets: usás %1$d tipos (%2$d veces) en %3$d páginas o plantillas.', 'optimizador-pro' ), count( $p['widgets'] ), $p['uses'], $p['npages'] );
	}
}
