<?php
/**
 * Peso de plugins, tema y códigos: qué CSS y JS carga cada uno en el frontend.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Análisis de peso por origen.
 */
class OPRO_Weight {

	const OPTION    = 'opro_weight';
	const TMP       = 'opro_weight_tmp';
	const MAX_PAGES = 6;

	/**
	 * Último resultado.
	 *
	 * @return array
	 */
	public static function saved() {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Páginas a analizar: inicio + páginas principales.
	 *
	 * @return array Lista de [ url, label ].
	 */
	public static function targets() {
		$out  = array(
			array(
				'url'   => home_url( '/' ),
				'label' => __( 'Inicio', 'optimizador-pro' ),
			),
		);
		$seen = array( untrailingslashit( home_url( '/' ) ) => true );
		foreach ( OPRO_Pages::targets() as $t ) {
			$key = untrailingslashit( $t['url'] );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'url'   => $t['url'],
				'label' => $t['title'],
			);
			if ( count( $out ) >= self::MAX_PAGES ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Empieza un análisis.
	 *
	 * @return array
	 */
	public static function start() {
		delete_transient( self::TMP );
		return self::targets();
	}

	/**
	 * Rutas base del sitio (URL => carpeta) para atribuir archivos.
	 *
	 * @return array
	 */
	private static function bases() {
		static $b = null;
		if ( null !== $b ) {
			return $b;
		}
		$up = wp_upload_dir( null, false );
		$b  = array(
			'plugins'  => array( (string) wp_parse_url( plugins_url(), PHP_URL_PATH ), WP_PLUGIN_DIR ),
			'themes'   => array( (string) wp_parse_url( get_theme_root_uri(), PHP_URL_PATH ), get_theme_root() ),
			'uploads'  => array( (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ), $up['basedir'] ),
			'includes' => array( (string) wp_parse_url( includes_url(), PHP_URL_PATH ), ABSPATH . WPINC ),
			'content'  => array( (string) wp_parse_url( content_url(), PHP_URL_PATH ), WP_CONTENT_DIR ),
			'admin'    => array( (string) wp_parse_url( admin_url(), PHP_URL_PATH ), ABSPATH . 'wp-admin' ),
		);
		foreach ( $b as $k => $v ) {
			$b[ $k ][0] = trailingslashit( $v[0] );
			$b[ $k ][1] = trailingslashit( wp_normalize_path( $v[1] ) );
		}
		return $b;
	}

	/**
	 * Hosts considerados propios.
	 *
	 * @return array
	 */
	private static function own_hosts() {
		$h = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$s = strtolower( (string) wp_parse_url( site_url(), PHP_URL_HOST ) );
		$c = strtolower( (string) wp_parse_url( content_url(), PHP_URL_HOST ) );
		$out = array();
		foreach ( array( $h, $s, $c ) as $x ) {
			if ( $x ) {
				$out[ $x ]                                     = true;
				$out[ preg_replace( '/^www\./', '', $x ) ]     = true;
				$out[ 'www.' . preg_replace( '/^www\./', '', $x ) ] = true;
			}
		}
		return $out;
	}

	/**
	 * Dueño y archivo local de una URL.
	 *
	 * @param string $url URL absoluta o relativa.
	 * @return array [ owner, file ] — owner: plugin:slug | theme:slug | core | uploads | litespeed | external:host.
	 */
	public static function owner( $url ) {
		$url = html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( $host && ! isset( self::own_hosts()[ $host ] ) ) {
			return array( 'external:' . preg_replace( '/^www\./', '', $host ), '' );
		}
		$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		if ( '' === $path || false !== strpos( $path, '..' ) ) {
			return array( 'other', '' );
		}
		$b = self::bases();
		foreach ( array( 'plugins', 'themes' ) as $k ) {
			if ( 0 === strpos( $path, $b[ $k ][0] ) ) {
				$rest = substr( $path, strlen( $b[ $k ][0] ) );
				$slug = strtok( $rest, '/' );
				return array( ( 'plugins' === $k ? 'plugin:' : 'theme:' ) . sanitize_key( $slug ), $b[ $k ][1] . $rest );
			}
		}
		if ( 0 === strpos( $path, $b['uploads'][0] ) ) {
			$rest = substr( $path, strlen( $b['uploads'][0] ) );
			$dir  = strtolower( (string) strtok( $rest, '/' ) );
			$map  = array(
				'elementor'   => 'plugin:elementor',
				'astra-addon' => 'plugin:astra-addon',
				'uag-plugin'  => 'plugin:ultimate-addons-for-gutenberg',
				'essential-addons-elementor' => 'plugin:essential-addons-for-elementor-lite',
				'wpforms'     => 'plugin:wpforms-lite',
				'happyaddons' => 'plugin:happy-elementor-addons',
				'astra'       => 'theme:astra',
				'oxygen'      => 'plugin:oxygen',
				'bb-plugin'   => 'plugin:beaver-builder-lite-version',
			);
			return array( isset( $map[ $dir ] ) ? $map[ $dir ] : 'uploads', $b['uploads'][1] . $rest );
		}
		if ( 0 === strpos( $path, $b['includes'][0] ) ) {
			return array( 'core', $b['includes'][1] . substr( $path, strlen( $b['includes'][0] ) ) );
		}
		if ( 0 === strpos( $path, $b['admin'][0] ) ) {
			return array( 'core', $b['admin'][1] . substr( $path, strlen( $b['admin'][0] ) ) );
		}
		if ( 0 === strpos( $path, $b['content'][0] ) ) {
			$rest = substr( $path, strlen( $b['content'][0] ) );
			$dir  = strtolower( (string) strtok( $rest, '/' ) );
			if ( 'litespeed' === $dir || 'cache' === $dir ) {
				return array( 'litespeed', $b['content'][1] . $rest );
			}
			return array( 'other', $b['content'][1] . $rest );
		}
		return array( 'other', '' );
	}

	/**
	 * Tamaño real y comprimido de un archivo local.
	 *
	 * @param string $file Ruta.
	 * @return array [ bytes, gz ] o [ 0, 0 ].
	 */
	private static function file_size( $file ) {
		if ( '' === $file ) {
			return array( 0, 0 );
		}
		$real = realpath( $file );
		if ( ! $real || ! is_file( $real ) ) {
			return array( 0, 0 );
		}
		$real = wp_normalize_path( $real );
		$ok   = false;
		foreach ( array( ABSPATH, WP_CONTENT_DIR ) as $root ) {
			$root = trailingslashit( wp_normalize_path( (string) realpath( $root ) ) );
			if ( 0 === strpos( $real, $root ) ) {
				$ok = true;
			}
		}
		if ( ! $ok || ! preg_match( '/\.(css|js|mjs|woff2?|ttf|otf|eot|svg)$/i', $real ) ) {
			return array( 0, 0 );
		}
		$bytes = (int) filesize( $real );
		$gz    = $bytes;
		if ( preg_match( '/\.(css|js|mjs|svg)$/i', $real ) && $bytes > 0 && $bytes < 3 * MB_IN_BYTES && function_exists( 'gzencode' ) ) {
			$c  = (string) file_get_contents( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$gz = strlen( (string) gzencode( $c, 6 ) );
		}
		return array( $bytes, $gz );
	}

	/**
	 * Tamaño de un recurso externo (se descarga hasta 1 MB y se guarda un día).
	 *
	 * @param string $url URL.
	 * @return array [ bytes, gz ].
	 */
	private static function external_size( $url ) {
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return array( 0, 0 );
		}
		$key = 'opro_ext_' . md5( $url );
		$c   = get_transient( $key );
		if ( is_array( $c ) ) {
			return $c;
		}
		$res = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 6,
				'limit_response_size' => MB_IN_BYTES,
			)
		);
		$out = array( 0, 0 );
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$body = (string) wp_remote_retrieve_body( $res );
			$len  = strlen( $body );
			$out  = array( $len, ( function_exists( 'gzencode' ) && $len ) ? strlen( (string) gzencode( $body, 6 ) ) : $len );
		}
		set_transient( $key, $out, DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * Marcadores que indican que un plugin se usa realmente en una página.
	 *
	 * @return array slug => regex sobre el HTML.
	 */
	public static function markers() {
		return array(
			'contact-form-7'          => '/class="[^"]*wpcf7/',
			'wpforms-lite'            => '/class="[^"]*wpforms-(form|container)/',
			'wpforms'                 => '/class="[^"]*wpforms-(form|container)/',
			'ninja-forms'             => '/nf-form-cont|ninja-forms-form/',
			'gravityforms'            => '/class="[^"]*gform_wrapper/',
			'fluentform'              => '/class="[^"]*fluentform/',
			'revslider'               => '/<rs-module|rev_slider/',
			'LayerSlider'             => '/ls-wp-container|layerslider/i',
			'smart-slider-3'          => '/n2-section-smartslider|n2-ss-/',
			'metaslider'              => '/metaslider/',
			'instagram-feed'          => '/id="sb_instagram"|sbi_/',
			'custom-facebook-feed'    => '/cff-wrapper|id="cff"/',
			'click-to-chat-for-whatsapp' => '/ht-ctc|ht_ctc/',
			'popup-maker'             => '/pum-overlay/',
			'woocommerce'             => '/class="[^"]*(woocommerce|wc-block)/',
			'tablepress'              => '/class="[^"]*tablepress/',
			'complianz-gdpr'          => '/cmplz/',
			'cookie-law-info'         => '/cky-consent|cookie-law-info/',
		);
	}

	/**
	 * Analiza una página.
	 *
	 * @param int $idx Índice en targets().
	 * @return array|WP_Error
	 */
	public static function analyze( $idx ) {
		$targets = self::targets();
		if ( ! isset( $targets[ $idx ] ) ) {
			return new WP_Error( 'opro_w', __( 'Página no encontrada.', 'optimizador-pro' ) );
		}
		$t    = $targets[ $idx ];
		$url  = $t['url'];
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( $host !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return new WP_Error( 'opro_w', __( 'Solo se analizan URLs del propio sitio.', 'optimizador-pro' ) );
		}
		// Sin optimizaciones de LiteSpeed (archivos combinados) para poder atribuir cada archivo a su plugin.
		$fetch = add_query_arg(
			array(
				'LSCWP_CTRL' => 'before_optm',
				'opro_w'     => time(),
			),
			$url
		);
		$res   = wp_safe_remote_get(
			$fetch,
			array(
				'timeout'             => 25,
				'redirection'         => 3,
				'limit_response_size' => 4 * MB_IN_BYTES,
				'user-agent'          => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 OptimizadorPro/' . OPRO_VERSION,
				'sslverify'           => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$html = (string) wp_remote_retrieve_body( $res );
		if ( $code >= 400 || '' === $html ) {
			/* translators: %d: HTTP code */
			return new WP_Error( 'opro_w', sprintf( __( 'La página respondió con error %d.', 'optimizador-pro' ), $code ) );
		}
		$page = self::parse( $html, $url, $t['label'] );
		$tmp  = get_transient( self::TMP );
		$tmp  = is_array( $tmp ) ? $tmp : array();
		$tmp[ $idx ] = $page;
		set_transient( self::TMP, $tmp, HOUR_IN_SECONDS );
		return array(
			'label'  => $t['label'],
			'assets' => count( $page['assets'] ),
		);
	}

	/**
	 * Extrae los recursos de un HTML.
	 *
	 * @param string $html  HTML.
	 * @param string $url   URL.
	 * @param string $label Nombre.
	 * @return array
	 */
	public static function parse( $html, $url, $label ) {
		$assets = array();
		$dom    = new DOMDocument();
		$prev   = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$handles = array(); // handle => owner (a partir de los archivos externos).

		$ext  = 0;
		$push = function ( $kind, $src, $id ) use ( &$assets, &$handles, &$ext ) {
			list( $owner, $file ) = self::owner( $src );
			list( $bytes, $gz )   = self::file_size( $file );
			if ( 0 === strpos( $owner, 'external:' ) && $ext < 12 ) {
				$ext++;
				list( $bytes, $gz ) = self::external_size( $src );
			}
			$assets[]             = array(
				'kind'  => $kind,
				'url'   => mb_substr( $src, 0, 300 ),
				'owner' => $owner,
				'bytes' => $bytes,
				'gz'    => $gz,
			);
			if ( $id && preg_match( '/^(.+)-(css|js)$/', $id, $m ) ) {
				$handles[ $m[1] ] = $owner;
			}
		};

		foreach ( $dom->getElementsByTagName( 'link' ) as $l ) {
			$rel  = strtolower( $l->getAttribute( 'rel' ) );
			$as   = strtolower( $l->getAttribute( 'as' ) );
			$href = $l->getAttribute( 'href' );
			if ( '' === $href ) {
				continue;
			}
			if ( false !== strpos( $rel, 'stylesheet' ) || ( 'preload' === $rel && 'style' === $as ) ) {
				$push( 'css', $href, $l->getAttribute( 'id' ) );
			} elseif ( 'preload' === $rel && 'font' === $as ) {
				$push( 'font', $href, '' );
			}
		}
		$inline = array();
		foreach ( $dom->getElementsByTagName( 'script' ) as $s ) {
			$type = strtolower( trim( $s->getAttribute( 'type' ) ) );
			if ( 'application/ld+json' === $type || ( '' !== $type && false === strpos( $type, 'javascript' ) && 'module' !== $type ) ) {
				continue;
			}
			$src = $s->getAttribute( 'src' );
			if ( '' === $src ) {
				$src = $s->getAttribute( 'data-src' );
			}
			if ( $src && 0 !== strpos( $src, 'data:' ) ) {
				$push( 'js', $src, $s->getAttribute( 'id' ) );
			} elseif ( '' === $src ) {
				$inline[] = array( 'inline-js', $s->getAttribute( 'id' ), strlen( $s->textContent ) );
			}
		}
		foreach ( $dom->getElementsByTagName( 'style' ) as $st ) {
			$inline[] = array( 'inline-css', $st->getAttribute( 'id' ), strlen( $st->textContent ) );
		}
		// Bloques inline: se atribuyen por el id que pone WordPress ({handle}-inline-css, {handle}-js-extra…).
		foreach ( $inline as $in ) {
			list( $kind, $id, $len ) = $in;
			if ( $len < 1 ) {
				continue;
			}
			$owner = 'inline';
			if ( 0 === strpos( $id, 'opro-' ) ) {
				$owner = 'opro';
			} elseif ( preg_match( '/^(.+?)-(inline-css|css|js-extra|js-after|js-before|js|inline-js)$/', $id, $m ) ) {
				if ( isset( $handles[ $m[1] ] ) ) {
					$owner = $handles[ $m[1] ];
				} elseif ( 0 === strpos( $m[1], 'elementor' ) ) {
					$owner = 'plugin:elementor';
				} elseif ( 0 === strpos( $m[1], 'astra' ) ) {
					$owner = 'theme:astra';
				} elseif ( 0 === strpos( $m[1], 'wp-' ) || in_array( $m[1], array( 'global-styles', 'classic-theme-styles', 'core-block-supports', 'jquery-core', 'wp-emoji-styles' ), true ) ) {
					$owner = 'core';
				}
			}
			$assets[] = array(
				'kind'  => $kind,
				'url'   => $id ? '#' . $id : '',
				'owner' => $owner,
				'bytes' => $len,
				'gz'    => (int) round( $len * 0.3 ),
			);
		}
		// Plugins cargados sin uso visible en esta página.
		$unused = array();
		foreach ( self::markers() as $slug => $re ) {
			$owner = 'plugin:' . sanitize_key( $slug );
			$found = false;
			foreach ( $assets as $a ) {
				if ( $a['owner'] === $owner ) {
					$found = true;
					break;
				}
			}
			if ( $found && ! preg_match( $re, $html ) ) {
				$unused[] = $owner;
			}
		}
		return array(
			'url'    => $url,
			'label'  => $label,
			'assets' => $assets,
			'unused' => $unused,
			'html'   => strlen( $html ),
		);
	}

	/**
	 * Nombre legible de un origen.
	 *
	 * @param string $owner Origen.
	 * @param array  $names slug => nombre de plugin.
	 * @return string
	 */
	public static function label( $owner, $names = array() ) {
		if ( 0 === strpos( $owner, 'plugin:' ) ) {
			$slug = substr( $owner, 7 );
			return isset( $names[ $slug ] ) ? $names[ $slug ] : $slug;
		}
		if ( 0 === strpos( $owner, 'theme:' ) ) {
			/* translators: %s: theme */
			return sprintf( __( 'Tema: %s', 'optimizador-pro' ), ucfirst( substr( $owner, 6 ) ) );
		}
		if ( 0 === strpos( $owner, 'external:' ) ) {
			/* translators: %s: host */
			return sprintf( __( 'Externo: %s', 'optimizador-pro' ), substr( $owner, 9 ) );
		}
		$fixed = array(
			'core'      => __( 'WordPress (núcleo)', 'optimizador-pro' ),
			'uploads'   => __( 'Archivos en uploads', 'optimizador-pro' ),
			'litespeed' => __( 'LiteSpeed Cache (archivos combinados)', 'optimizador-pro' ),
			'inline'    => __( 'Código en línea sin identificar', 'optimizador-pro' ),
			'opro'      => __( 'Códigos de Optimizador Pro', 'optimizador-pro' ),
			'other'     => __( 'Otros', 'optimizador-pro' ),
		);
		return isset( $fixed[ $owner ] ) ? $fixed[ $owner ] : $owner;
	}

	/**
	 * Slug => nombre de los plugins activos.
	 *
	 * @return array
	 */
	public static function plugin_names() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$all   = get_plugins();
		$names = array();
		foreach ( $active as $file ) {
			$slug = sanitize_key( false !== strpos( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' ) );
			$names[ $slug ] = isset( $all[ $file ]['Name'] ) ? wp_strip_all_tags( $all[ $file ]['Name'] ) : $slug;
		}
		return $names;
	}

	/**
	 * Consejo según el tipo de plugin.
	 *
	 * @param string $owner Origen.
	 * @return string
	 */
	public static function advice( $owner ) {
		$slug   = 0 === strpos( $owner, 'plugin:' ) ? substr( $owner, 7 ) : '';
		$addons = array( 'essential-addons-for-elementor-lite', 'happy-elementor-addons', 'elementskit-lite', 'premium-addons-for-elementor', 'unlimited-elements-for-elementor', 'the-plus-addons-for-elementor-page-builder', 'jeg-elementor-kit', 'royal-elementor-addons', 'header-footer-elementor', 'powerpack-lite-for-elementor', 'exclusive-addons-for-elementor', 'livemesh-addons-for-elementor', 'sticky-header-effects-for-elementor', 'ultimate-elementor', 'elementor-addon-components' );
		if ( in_array( $slug, $addons, true ) ) {
			return __( 'Addon de Elementor: en sus ajustes desactivá los widgets que no usás (cargan CSS/JS aunque no estén en la página) o reemplazalos por widgets nativos y desinstalalo.', 'optimizador-pro' );
		}
		$forms = array( 'contact-form-7', 'wpforms-lite', 'wpforms', 'ninja-forms', 'gravityforms', 'fluentform' );
		if ( in_array( $slug, $forms, true ) ) {
			return __( 'Formularios: suelen cargar en todas las páginas aunque el formulario esté solo en Contacto. Si usás Elementor Pro, su widget de formulario no agrega peso extra.', 'optimizador-pro' );
		}
		$sliders = array( 'revslider', 'layerslider', 'smart-slider-3', 'metaslider' );
		if ( in_array( strtolower( $slug ), $sliders, true ) ) {
			return __( 'Slider: de lo más pesado que hay. Reemplazalo por una imagen fija o el carrusel nativo de Elementor, sobre todo en el hero.', 'optimizador-pro' );
		}
		if ( 'elementor' === $slug || 'elementor-pro' === $slug ) {
			return __( 'Elementor: activá "Carga mejorada de assets", "CSS externo" e íconos en SVG (Arreglos automáticos), y evitá widgets con animaciones.', 'optimizador-pro' );
		}
		if ( 0 === strpos( $owner, 'external:' ) ) {
			return __( 'Script de terceros: cargalo con retraso (GTM retrasado o "Cargar con retraso" en Código) o quitalo si no se usa.', 'optimizador-pro' );
		}
		if ( 'litespeed' === $owner ) {
			return __( 'Son los CSS/JS combinados por LiteSpeed: para ver qué plugin aporta cada parte, el análisis pide la página sin optimizar. Si aparece, la opción LSCWP_CTRL está bloqueada en tu servidor.', 'optimizador-pro' );
		}
		return '';
	}

	/**
	 * Junta los resultados y los guarda.
	 *
	 * @return array|WP_Error
	 */
	public static function finish() {
		$tmp = get_transient( self::TMP );
		if ( ! is_array( $tmp ) || ! $tmp ) {
			return new WP_Error( 'opro_w', __( 'No se pudo analizar ninguna página.', 'optimizador-pro' ) );
		}
		ksort( $tmp );
		$names  = self::plugin_names();
		$owners = array();
		$total  = array(
			'bytes' => 0,
			'gz'    => 0,
		);
		$pages  = array();
		foreach ( $tmp as $p ) {
			$pt   = array(
				'label' => $p['label'],
				'url'   => $p['url'],
				'gz'    => 0,
				'css'   => 0,
				'js'    => 0,
			);
			$here = array();
			foreach ( $p['assets'] as $a ) {
				$o = $a['owner'];
				if ( ! isset( $owners[ $o ] ) ) {
					$owners[ $o ] = array(
						'owner'  => $o,
						'label'  => self::label( $o, $names ),
						'css'    => 0,
						'js'     => 0,
						'inline' => 0,
						'font'   => 0,
						'gz'     => 0,
						'files'  => array(),
						'pages'  => array(),
						'unused' => array(),
						'on'     => array(), // v2.14: direcciones, para las reglas por página.
						'idle'   => array(),
						'nosize' => 0,
					);
				}
				$k = in_array( $a['kind'], array( 'inline-css', 'inline-js' ), true ) ? 'inline' : $a['kind'];
				// Los archivos se cuentan una vez (se cachean entre páginas); el inline, el máximo por página.
				$key = $a['kind'] . '|' . $a['url'];
				if ( 'inline' === $k ) {
					$owners[ $o ]['inline_pp'][ $p['url'] ] = ( isset( $owners[ $o ]['inline_pp'][ $p['url'] ] ) ? $owners[ $o ]['inline_pp'][ $p['url'] ] : 0 ) + $a['bytes'];
				} elseif ( ! isset( $owners[ $o ]['files'][ $key ] ) ) {
					$owners[ $o ]['files'][ $key ] = $a;
					$owners[ $o ][ $k ]          += $a['bytes'];
					$owners[ $o ]['gz']          += $a['gz'];
					if ( 0 === $a['bytes'] ) {
						$owners[ $o ]['nosize']++;
					}
				}
				$pt['gz'] += $a['gz'];
				if ( 'css' === $a['kind'] || 'inline-css' === $a['kind'] ) {
					$pt['css'] += $a['bytes'];
				} elseif ( 'js' === $a['kind'] || 'inline-js' === $a['kind'] ) {
					$pt['js'] += $a['bytes'];
				}
				$here[ $o ] = true;
			}
			foreach ( array_keys( $here ) as $o ) {
				$owners[ $o ]['pages'][] = $p['label'];
				$owners[ $o ]['on'][]    = $p['url'];
			}
			foreach ( $p['unused'] as $o ) {
				if ( isset( $owners[ $o ] ) ) {
					$owners[ $o ]['unused'][] = $p['label'];
					$owners[ $o ]['idle'][]   = $p['url'];
				}
			}
			$pages[] = $pt;
		}
		foreach ( $owners as $o => &$row ) {
			$inline        = isset( $row['inline_pp'] ) ? max( $row['inline_pp'] ) : 0;
			$row['inline'] = $inline;
			$row['gz']    += (int) round( $inline * 0.3 );
			$row['bytes']  = $row['css'] + $row['js'] + $row['font'] + $row['inline'];
			$row['count']  = count( $row['files'] );
			$row['advice'] = self::advice( $o );
			unset( $row['files'], $row['inline_pp'] );
			$total['bytes'] += $row['bytes'];
			$total['gz']    += $row['gz'];
		}
		unset( $row );
		usort(
			$owners,
			function ( $a, $b ) {
				return $b['gz'] <=> $a['gz'];
			}
		);
		// Plugins activos que no cargan nada en las páginas analizadas.
		$silent = array();
		foreach ( $names as $slug => $name ) {
			$hit = false;
			foreach ( $owners as $row ) {
				if ( 'plugin:' . $slug === $row['owner'] ) {
					$hit = true;
					break;
				}
			}
			if ( ! $hit ) {
				$silent[] = $name;
			}
		}
		// Códigos propios.
		$snips = array();
		foreach ( OPRO_Snippets::all() as $s ) {
			if ( ! $s['active'] ) {
				continue;
			}
			$hosts = array();
			if ( preg_match_all( '#(?:src|href)\s*=\s*["\']?(?:https?:)?//([^/"\'\s>]+)#i', $s['code'], $m ) ) {
				$hosts = array_values( array_unique( array_map( 'strtolower', $m[1] ) ) );
			}
			$snips[] = array(
				'title' => $s['title'],
				'bytes' => OPRO_Snippets::weight( $s ),
				'hosts' => $hosts,
				'delay' => (bool) $s['delay'],
			);
		}
		$result = array(
			'time'     => time(),
			'pages'    => $pages,
			'owners'   => array_values( $owners ),
			'silent'   => $silent,
			'snippets' => $snips,
			'total'    => $total,
			'analyzed' => count( $tmp ),
		);
		update_option( self::OPTION, $result, false );
		delete_transient( self::TMP );
		return $result;
	}
}
