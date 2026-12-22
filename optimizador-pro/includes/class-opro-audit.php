<?php
/**
 * Motor de auditoría: revisa servidor, caché, rendimiento, SEO, GEO, analítica y seguridad.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Audit {

	const REPORT_OPTION  = 'opro_last_report';
	const HISTORY_OPTION = 'opro_history';

	/**
	 * Hallazgos de la ejecución actual.
	 *
	 * @var array
	 */
	private $checks = array();

	/**
	 * Plugins activos (rutas).
	 *
	 * @var array
	 */
	private $active_plugins = array();

	/**
	 * Momento límite (microtime) para no superar el tiempo de los proxies.
	 *
	 * @var float
	 */
	private $deadline = 0;

	/**
	 * ¿Funcionan las peticiones loopback?
	 *
	 * @var bool
	 */
	private $loopback_ok = true;

	/**
	 * Categorías y sus nombres.
	 *
	 * @return array
	 */
	public static function categories() {
		return array(
			'rendimiento' => __( 'Rendimiento', 'optimizador-pro' ),
			'seo'         => __( 'SEO', 'optimizador-pro' ),
			'geo'         => __( 'GEO (buscadores con IA)', 'optimizador-pro' ),
			'analitica'   => __( 'Analítica', 'optimizador-pro' ),
			'seguridad'   => __( 'Seguridad', 'optimizador-pro' ),
		);
	}

	/**
	 * Último informe guardado.
	 *
	 * @return array|null
	 */
	public static function last_report() {
		$r = get_option( self::REPORT_OPTION, null );
		return is_array( $r ) ? $r : null;
	}

	/**
	 * Páginas que no deberían estar en Google: gracias, copias, pruebas y duplicadas.
	 */
	private function check_junk_pages() {
		if ( ! function_exists( 'get_pages' ) ) {
			return;
		}
		$pages = get_pages(
			array(
				'post_status' => 'publish',
				'number'      => 300,
			)
		);
		$junk  = array();
		$stems = array();
		$bad   = array( 'gracias', 'thanks', 'thank', 'thankyou', 'confirmacion', 'confirmation', 'copia', 'copy', 'prueba', 'pruebas', 'test', 'testing', 'borrador', 'draft', 'old', 'viejo', 'vieja', 'new', 'nuevo', 'nueva', 'backup', 'demo', 'temp' );
		$front = (int) get_option( 'page_on_front' );
		foreach ( (array) $pages as $p ) {
			if ( (int) $p->ID === $front || self::page_noindex( $p->ID ) ) {
				continue;
			}
			$tokens = preg_split( '/[-_]+/', strtolower( (string) $p->post_name ) );
			$title  = '' !== $p->post_title ? $p->post_title : $p->post_name;
			if ( array_intersect( $tokens, $bad ) || preg_match( '/-[2-9]$/', (string) $p->post_name ) || in_array( $p->post_name, array( 'sample-page', 'pagina-ejemplo', 'pagina-de-ejemplo' ), true ) ) {
				$junk[] = $title;
				continue;
			}
			$plain = strtolower( remove_accents( trim( wp_strip_all_tags( $title ) ) ) );
			if ( '' !== $plain && false === strpos( $plain, ' ' ) && strlen( $plain ) >= 6 ) {
				$stems[ substr( $plain, 0, 6 ) ][] = $title;
			}
		}
		$dupes = array();
		foreach ( $stems as $group ) {
			if ( count( $group ) > 1 ) {
				$dupes[] = implode( ' / ', $group );
			}
		}
		if ( $junk ) {
			$this->add( 'junk_pages', 'seo', 'warn', 'medio', __( 'Páginas que no deberían aparecer en Google', 'optimizador-pro' ),
				/* translators: %s: pages */
				sprintf( __( 'Publicadas e indexables: %s. Las de "gracias" no aportan nada en Google, y las copias o pruebas compiten con la página real (contenido duplicado).', 'optimizador-pro' ), implode( ', ', array_slice( $junk, 0, 10 ) ) ),
				__( 'Si es una copia o prueba, pasala a borrador. Si tiene que existir (como "Gracias"), editala y marcá "No indexar" en la caja SEO: sale del sitemap y de Google.', 'optimizador-pro' ) );
		}
		if ( $dupes ) {
			$this->add( 'dupe_pages', 'seo', 'info', 'bajo', __( 'Posibles páginas repetidas', 'optimizador-pro' ),
				/* translators: %s: groups */
				sprintf( __( 'Títulos muy parecidos: %s.', 'optimizador-pro' ), implode( ' · ', array_slice( $dupes, 0, 6 ) ) ),
				__( 'Si son la misma página, dejá una, pasá la otra a borrador y redirigí su dirección a la que queda (en Rank Math o con un plugin de redirecciones).', 'optimizador-pro' ) );
		}
	}

	/**
	 * Biblioteca de imágenes sin WebP.
	 */
	private function check_webp_library() {
		if ( ! class_exists( 'OPRO_WebP' ) || ! function_exists( 'wp_image_editor_supports' ) ) {
			return;
		}
		$n = OPRO_WebP::count();
		if ( $n < 1 ) {
			return;
		}
		$s = OPRO_WebP::state();
		if ( $s['mode'] ) {
			if ( $s['orig'] > 0 ) {
				/* translators: 1: files, 2: percent */
				$this->add( 'webp_library', 'rendimiento', 'ok', 'bajo', __( 'Imágenes entregadas en WebP', 'optimizador-pro' ), sprintf( __( '%1$d archivos en WebP, %2$d%% más livianos.', 'optimizador-pro' ), (int) $s['files'], (int) round( 100 - $s['webp'] * 100 / $s['orig'] ) ) );
			}
			return;
		}
		$this->add( 'webp_library', 'rendimiento', 'warn', 'medio', __( 'Las imágenes no están en WebP', 'optimizador-pro' ),
			/* translators: %d: count */
			sprintf( __( 'La biblioteca tiene %d imágenes JPG/PNG. En WebP pesan entre 25 y 80%% menos.', 'optimizador-pro' ), $n ),
			OPRO_WebP::supported() ? __( 'Optimizaciones → Imágenes → "Convertir todas a WebP". No borra los originales y se puede deshacer.', 'optimizador-pro' ) : __( 'Tu servidor no puede generar WebP: pedile al hosting que active WebP en PHP (GD o Imagick).', 'optimizador-pro' ) );
	}

	/**
	 * ¿La página está marcada como noindex (Optimizador Pro, Yoast o Rank Math)?
	 *
	 * @param int $id ID.
	 * @return bool
	 */
	private static function page_noindex( $id ) {
		if ( get_post_meta( $id, '_opro_noindex', true ) || '1' === (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}
		$rm = get_post_meta( $id, 'rank_math_robots', true );
		return is_array( $rm ) && in_array( 'noindex', $rm, true );
	}

	/**
	 * Agrega un hallazgo.
	 *
	 * @param string $id     Identificador.
	 * @param string $cat    Categoría.
	 * @param string $status fail|warn|ok|info.
	 * @param string $sev    critico|alto|medio|bajo.
	 * @param string $title  Título corto.
	 * @param string $detail Qué se encontró.
	 * @param string $how    Cómo solucionarlo.
	 * @param string $fix    Clave del toggle que lo arregla (opcional).
	 */
	private function add( $id, $cat, $status, $sev, $title, $detail = '', $how = '', $fix = '' ) {
		if ( $fix && OPRO_Settings::on( $fix ) && 'ok' !== $status ) {
			// El arreglo está activo pero el problema sigue (por caché o un archivo físico).
			$detail .= ' ' . __( '(La optimización correspondiente ya está activa: purgá la caché y volvé a analizar.)', 'optimizador-pro' );
			$fix     = '';
		}
		$this->checks[] = array(
			'id'     => $id,
			'cat'    => $cat,
			'status' => $status,
			'sev'    => $sev,
			'title'  => $title,
			'detail' => trim( $detail ),
			'how'    => $how,
			'fix'    => $fix,
		);
	}

	/**
	 * Petición HTTP al propio sitio (o a una URL externa segura) midiendo tiempo.
	 *
	 * @param string $url    URL.
	 * @param string $method GET|HEAD.
	 * @param bool   $safe   Usar wp_safe_remote_* (para URLs que no son del sitio).
	 * @return array
	 */
	private function http( $url, $method = 'GET', $safe = false ) {
		$args  = array(
			'timeout'     => 12,
			'redirection' => 3,
			'user-agent'  => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36 OptimizadorPro/' . OPRO_VERSION,
			'headers'     => array( 'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8' ),
			'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
		);
		if ( $safe ) {
			$args['sslverify'] = $this->is_own_url( $url ) ? $args['sslverify'] : true;
			if ( 'GET' === $method ) {
				$args['limit_response_size'] = MB_IN_BYTES;
			}
		}
		$left = $this->deadline ? $this->deadline - microtime( true ) : 20;
		if ( $left < 3 ) {
			return array(
				'ok'      => false,
				'error'   => __( 'Tiempo total de análisis agotado', 'optimizador-pro' ),
				'code'    => 0,
				'ms'      => 0,
				'body'    => '',
				'headers' => array(),
			);
		}
		$args['timeout'] = (int) max( 3, min( 'HEAD' === $method ? 8 : 20, $left ) );
		$start           = microtime( true );
		if ( 'HEAD' === $method ) {
			$res = $safe ? wp_safe_remote_head( $url, $args ) : wp_remote_head( $url, $args );
		} else {
			$res = $safe ? wp_safe_remote_get( $url, $args ) : wp_remote_get( $url, $args );
		}
		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $res ) ) {
			return array(
				'ok'      => false,
				'error'   => $res->get_error_message(),
				'code'    => 0,
				'ms'      => $ms,
				'body'    => '',
				'headers' => array(),
			);
		}
		if ( 'GET' === $method && class_exists( 'OPRO_Assist' ) && OPRO_Assist::is_challenge( (string) wp_remote_retrieve_body( $res ) ) ) {
			return array(
				'ok'        => false,
				'error'     => __( 'pantalla de verificación anti-bots del hosting', 'optimizador-pro' ),
				'code'      => (int) wp_remote_retrieve_response_code( $res ),
				'ms'        => $ms,
				'body'      => '',
				'headers'   => array(),
				'challenge' => true,
			);
		}
		$headers = wp_remote_retrieve_headers( $res );
		$flat    = array();
		foreach ( $headers as $k => $v ) {
			$flat[ strtolower( $k ) ] = is_array( $v ) ? implode( ', ', $v ) : (string) $v;
		}
		return array(
			'ok'      => true,
			'error'   => '',
			'code'    => (int) wp_remote_retrieve_response_code( $res ),
			'ms'      => $ms,
			'body'    => (string) wp_remote_retrieve_body( $res ),
			'headers' => $flat,
		);
	}

	/**
	 * ¿Hay un plugin activo cuya carpeta coincide?
	 *
	 * @param string $dir Carpeta del plugin.
	 * @return bool
	 */
	private function plugin_active( $dir ) {
		foreach ( $this->active_plugins as $p ) {
			if ( 0 === strpos( $p, $dir . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Ejecuta la auditoría completa.
	 *
	 * @return array Informe.
	 */
	public function run() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		if ( get_transient( 'opro_audit_lock' ) ) {
			$last = self::last_report();
			if ( $last ) {
				return $last;
			}
		}
		set_transient( 'opro_audit_lock', 1, 3 * MINUTE_IN_SECONDS );
		$this->deadline = microtime( true ) + 40; // Menos que el corte típico de 60 s de los proxies de hosting compartido (error 504).

		$this->active_plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$this->active_plugins = array_merge( $this->active_plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		$home = home_url( '/' );

		// Dos peticiones: la primera calienta la caché, la segunda mide.
		$first  = $this->http( $home );
		$second = $first['ok'] ? $this->http( $home ) : $first;
		$page   = ( $second['ok'] && 200 === $second['code'] ) ? $second : $first;
		$html   = $page['ok'] ? $page['body'] : '';
		$a      = OPRO_HTML_Analyzer::analyze( $html, $home );

		$fetch = array(
			'ok'      => $page['ok'] && 200 === $page['code'],
			'code'    => $page['code'],
			'error'   => $page['error'],
			'ms'      => $second['ms'],
			'ms_cold' => $first['ms'],
			'cache'   => $this->detect_cache_header( $page['headers'], $html ),
		);
		$this->loopback_ok = $fetch['ok'];

		if ( ! $fetch['ok'] ) {
			$this->add(
				'loopback',
				'rendimiento',
				'warn',
				'alto',
				__( 'No se pudo analizar el HTML de la home', 'optimizador-pro' ),
				/* translators: %s: error */
				sprintf( __( 'El servidor no pudo pedirse la home a sí mismo (código %1$s %2$s). Algunos hostings bloquean estas peticiones "loopback".', 'optimizador-pro' ), $page['code'], $page['error'] ),
				! empty( $page['challenge'] ) ? __( 'Es la protección anti-bots del hosting (en SiteGround: "Un momento… Espere mientras se verifica su solicitud"). Pedile al soporte que no la aplique a las peticiones del propio servidor ni a los buscadores con IA (GPTBot, ClaudeBot, PerplexityBot), y probá de nuevo.', 'optimizador-pro' ) : __( 'Usá la pestaña PageSpeed para el análisis externo, o pedile al hosting que permita las peticiones loopback.', 'optimizador-pro' )
			);
		}

		$this->check_server( $fetch );
		$this->check_cache( $fetch, $html );
		$this->check_builder( $a );
		if ( $fetch['ok'] ) {
			$this->check_frontend( $a, $html );
		}
		$this->check_database();
		$this->check_seo( $a, $fetch['ok'] );
		$this->check_geo( $a, $fetch['ok'] );
		if ( $fetch['ok'] ) {
			$this->check_analytics( $a );
		}
		$this->check_security();

		$lcp_guess = $fetch['ok'] ? $this->guess_lcp( $a, $html ) : '';
		if ( $fetch['ok'] ) {
			$this->check_lcp_setting( $lcp_guess );
			$this->check_broken_assets( $html );
			$this->check_resources( $a );
		}
		$this->check_measurement();
		$this->check_protection( $fetch );
		$this->check_foreign_urls();

		$report = array(
			'time'      => time(),
			'url'       => $home,
			'fetch'     => $fetch,
			'env'       => $this->environment(),
			'lcp_guess' => $lcp_guess,
			'checks'    => $this->sorted_checks(),
			'scores'    => $this->scores(),
			'stats'     => array(
				'html_kb'   => $a['html_kb'],
				'dom'       => $a['dom_nodes'],
				'css'       => count( $a['css'] ),
				'js'        => count( $a['js'] ),
				'images'    => $a['images'],
				'external'  => count( $a['external_hosts'] ),
				'fonts'     => count( $a['font_families'] ),
			),
		);

		update_option( self::REPORT_OPTION, $report, false );

		$history   = get_option( self::HISTORY_OPTION, array() );
		$history   = is_array( $history ) ? $history : array();
		$history[] = array(
			'time'   => $report['time'],
			'scores' => $report['scores'],
			'ms'     => $fetch['ms'],
		);
		update_option( self::HISTORY_OPTION, array_slice( $history, -20 ), false );
		delete_transient( 'opro_audit_lock' );

		return $report;
	}

	/**
	 * Detecta cabeceras o firmas de caché de página.
	 *
	 * @param array  $h    Cabeceras.
	 * @param string $html HTML.
	 * @return array
	 */
	private function detect_cache_header( $h, $html ) {
		$out = array(
			'hit'    => false,
			'source' => '',
			'value'  => '',
		);
		$map = array(
			'x-litespeed-cache' => 'LiteSpeed',
			'x-lsadc-cache'     => 'QUIC.cloud',
			'x-qc-cache'        => 'QUIC.cloud',
			'cf-cache-status'   => 'Cloudflare',
			'x-proxy-cache'     => 'Proxy del hosting',
			'x-cache'           => 'Caché del hosting/CDN',
			'x-sg-cache'        => 'SiteGround',
			'x-hcdn-cache-status' => 'Hostinger CDN',
			'x-nginx-cache'     => 'Nginx',
			'x-cache-status'    => 'Caché del servidor',
			'x-opro-cache'      => 'Optimizador Pro',
		);
		$header_seen = false;
		foreach ( $map as $header => $label ) {
			if ( isset( $h[ $header ] ) ) {
				$header_seen   = true;
				$value         = strtolower( $h[ $header ] );
				$out['source'] = $label;
				$out['value']  = $h[ $header ];
				if ( false !== strpos( $value, 'hit' ) ) {
					$out['hit'] = true;
					return $out;
				}
			}
		}
		// La firma HTML solo es un indicio (también aparece en respuestas MISS) y solo si no hubo cabeceras.
		$out['probable'] = false;
		if ( ! $header_seen && preg_match( '/<!--\s*(Page cached by LiteSpeed Cache|This website is like a Rocket|WP Fastest Cache file was created)/i', $html, $m ) ) {
			$out['probable'] = true;
			$out['source']   = __( 'Plugin de caché (firma HTML, sin confirmar)', 'optimizador-pro' );
			$out['value']    = $m[1];
		}
		return $out;
	}

	/**
	 * Entorno del servidor.
	 *
	 * @return array
	 */
	private function environment() {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$theme    = wp_get_theme();
		return array(
			'server'    => $software,
			'litespeed' => $this->is_litespeed(),
			'php'       => PHP_VERSION,
			'wp'        => get_bloginfo( 'version' ),
			'theme'     => $theme->get( 'Name' ) . ( $theme->parent() ? ' (hijo de ' . $theme->parent()->get( 'Name' ) . ')' : '' ),
			'template'  => get_template(),
			'plugins'   => count( $this->active_plugins ),
			'elementor' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '',
			'memory'    => WP_MEMORY_LIMIT,
		);
	}

	/**
	 * ¿El servidor es LiteSpeed?
	 *
	 * @return bool
	 */
	private function is_litespeed() {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		return false !== strpos( $software, 'litespeed' ) || isset( $_SERVER['LSWS_EDITION'] ) || ( function_exists( 'php_sapi_name' ) && 'litespeed' === php_sapi_name() );
	}

	/**
	 * Servidor y PHP.
	 *
	 * @param array $fetch Datos de la petición.
	 */
	private function check_server( $fetch ) {
		$php = PHP_VERSION;
		if ( version_compare( $php, '8.0', '<' ) ) {
			$this->add( 'php', 'rendimiento', 'fail', 'alto', __( 'Versión de PHP obsoleta', 'optimizador-pro' ),
				/* translators: %s: version */
				sprintf( __( 'PHP %s ya no recibe actualizaciones y es más lento.', 'optimizador-pro' ), $php ),
				__( 'Hacé un backup y pasá a PHP 8.3 desde el panel del hosting ("Select PHP Version") o pedíselo al soporte.', 'optimizador-pro' ) );
		} elseif ( version_compare( $php, '8.2', '<' ) ) {
			$this->add( 'php', 'rendimiento', 'warn', 'medio', __( 'PHP sin soporte de seguridad', 'optimizador-pro' ),
				/* translators: %s: version */
				sprintf( __( 'PHP %s ya no recibe parches de seguridad.', 'optimizador-pro' ), $php ),
				__( 'Hacé un backup y pasá a PHP 8.3 desde el panel del hosting o pedíselo al soporte.', 'optimizador-pro' ) );
		} else {
			/* translators: %s: version */
			$this->add( 'php', 'rendimiento', 'ok', 'bajo', sprintf( __( 'PHP %s actualizado', 'optimizador-pro' ), $php ) );
		}

		$opcache = function_exists( 'opcache_get_status' ) ? @opcache_get_status( false ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_array( $opcache ) && ! empty( $opcache['opcache_enabled'] ) ) {
			$this->add( 'opcache', 'rendimiento', 'ok', 'bajo', __( 'OPcache activo', 'optimizador-pro' ) );
		} elseif ( ini_get( 'opcache.enable' ) ) {
			$this->add( 'opcache', 'rendimiento', 'ok', 'bajo', __( 'OPcache activo', 'optimizador-pro' ) );
		} else {
			$this->add( 'opcache', 'rendimiento', 'warn', 'medio', __( 'OPcache no detectado', 'optimizador-pro' ),
				__( 'Sin OPcache, PHP recompila el código en cada visita.', 'optimizador-pro' ),
				__( 'Pedile al hosting que active OPcache (suele estar en "Select PHP Version" → Extensiones).', 'optimizador-pro' ) );
		}

		if ( wp_using_ext_object_cache() ) {
			$this->add( 'object_cache', 'rendimiento', 'ok', 'bajo', __( 'Caché de objetos activa', 'optimizador-pro' ) );
		} else {
			$this->add( 'object_cache', 'rendimiento', 'info', 'bajo', __( 'Sin caché de objetos (Redis/Memcached)', 'optimizador-pro' ),
				__( 'No es imprescindible, pero acelera el panel y las páginas no cacheadas (WooCommerce, usuarios logueados).', 'optimizador-pro' ),
				$this->tip(
					__( 'Si el hosting ofrece Redis o Memcached, activalo en LiteSpeed Cache → Caché → Objeto.', 'optimizador-pro' ),
					__( 'Si el hosting ofrece Redis o Memcached, pedí que lo activen y usá el plugin "Redis Object Cache".', 'optimizador-pro' )
				) );
		}

		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$this->add( 'wp_cron', 'rendimiento', 'ok', 'bajo', __( 'WP-Cron reemplazado por cron real', 'optimizador-pro' ) );
		} else {
			$this->add( 'wp_cron', 'rendimiento', 'info', 'bajo', __( 'WP-Cron se ejecuta con las visitas', 'optimizador-pro' ),
				__( 'En hosting compartido, WP-Cron corre durante las visitas y puede hacerlas más lentas.', 'optimizador-pro' ),
				__( 'Agregá define( \'DISABLE_WP_CRON\', true ); en wp-config.php y creá un cron en el panel del hosting cada 5 minutos: wget -q -O - https://TU-SITIO/wp-cron.php?doing_wp_cron >/dev/null 2>&1', 'optimizador-pro' ) );
		}

		if ( $fetch['ok'] ) {
			$ms = (int) $fetch['ms'];
			/* translators: 1: ms warm, 2: ms first */
			$detail = sprintf( __( 'La home tardó %1$d ms en generarse (primera petición: %2$d ms). Medido desde el propio servidor.', 'optimizador-pro' ), $ms, (int) $fetch['ms_cold'] );
			if ( $ms > 1000 ) {
				$this->add( 'ttfb', 'rendimiento', 'fail', 'critico', __( 'El servidor responde muy lento', 'optimizador-pro' ), $detail,
					__( 'Casi siempre se debe a que no hay caché de página. Revisá el hallazgo de caché; si la caché funciona y sigue lento, el hosting está sobrecargado.', 'optimizador-pro' ) );
			} elseif ( $ms > 600 ) {
				$this->add( 'ttfb', 'rendimiento', 'warn', 'alto', __( 'Respuesta del servidor mejorable', 'optimizador-pro' ), $detail,
					__( 'Objetivo: menos de 400 ms. Revisá que la caché de página esté activa.', 'optimizador-pro' ) );
			} else {
				$this->add( 'ttfb', 'rendimiento', 'ok', 'bajo', __( 'Respuesta del servidor rápida', 'optimizador-pro' ), $detail );
			}
		}
	}

	/**
	 * Caché de página y plugins de optimización.
	 *
	 * @param array  $fetch Datos de la petición.
	 * @param string $html  HTML.
	 */
	private function check_cache( $fetch, $html ) {
		$cache_plugins = array(
			'litespeed-cache'         => 'LiteSpeed Cache',
			'wp-rocket'               => 'WP Rocket',
			'w3-total-cache'          => 'W3 Total Cache',
			'wp-super-cache'          => 'WP Super Cache',
			'wp-fastest-cache'        => 'WP Fastest Cache',
			'sg-cachepress'           => 'SiteGround Optimizer',
			'breeze'                  => 'Breeze',
			'hummingbird-performance' => 'Hummingbird',
			'nitropack'               => 'NitroPack',
			'flying-press'            => 'FlyingPress',
			'swift-performance-lite'  => 'Swift Performance',
			'cache-enabler'           => 'Cache Enabler',
			'comet-cache'             => 'Comet Cache',
		);
		$optimizers    = array(
			'autoptimize'    => 'Autoptimize',
			'wp-optimize'    => 'WP-Optimize',
			'perfmatters'    => 'Perfmatters',
			'asset-cleanup'  => 'Asset CleanUp',
			'wp-asset-clean-up' => 'Asset CleanUp',
			'fast-velocity-minify' => 'Fast Velocity Minify',
			'hostinger'      => 'Hostinger Tools',
		);
		$found_cache   = array();
		$found_optm    = array();
		foreach ( $cache_plugins as $dir => $label ) {
			if ( $this->plugin_active( $dir ) ) {
				$found_cache[] = $label;
			}
		}
		foreach ( $optimizers as $dir => $label ) {
			if ( $this->plugin_active( $dir ) ) {
				$found_optm[] = $label;
			}
		}
		$found_optm = array_values( array_unique( $found_optm ) );
		if ( OPRO_Cache::own_enabled() ) {
			$found_cache[] = __( 'Caché de Optimizador Pro', 'optimizador-pro' );
		}

		$ls_server = $this->is_litespeed();
		$ls_active = in_array( 'LiteSpeed Cache', $found_cache, true );

		if ( count( $found_cache ) > 1 ) {
			$this->add( 'cache_conflict', 'rendimiento', 'fail', 'critico', __( 'Varios plugins de caché activos', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Activos: %s. Se pisan entre sí, duplican trabajo y pueden romper el diseño.', 'optimizador-pro' ), implode( ', ', $found_cache ) ),
				$ls_server ? __( 'El servidor es LiteSpeed: dejá solo LiteSpeed Cache y desactivá los demás.', 'optimizador-pro' ) : __( 'Dejá un solo plugin de caché.', 'optimizador-pro' ) );
		}
		if ( $found_cache && $found_optm ) {
			$this->add( 'optm_conflict', 'rendimiento', 'warn', 'alto', __( 'Plugin de caché + plugin de optimización', 'optimizador-pro' ),
				/* translators: 1: cache, 2: optimizers */
				sprintf( __( 'Caché: %1$s. Optimización: %2$s. Si los dos minifican o combinan CSS/JS, se rompen estilos y se pierde rendimiento.', 'optimizador-pro' ), implode( ', ', $found_cache ), implode( ', ', $found_optm ) ),
				__( 'Usá un solo plugin para minificar y combinar (el de caché) y dejá en Optimizador Pro lo que no hace el otro: diferir, retrasar terceros y CSS asíncrono. Desactivá en uno lo que ya hace el otro.', 'optimizador-pro' ) );
		}

		$others = array_values( array_diff( $found_cache, array( 'LiteSpeed Cache' ) ) );
		if ( $ls_server && ! $ls_active && $others ) {
			$this->add( 'lscache_missing', 'rendimiento', 'info', 'bajo', __( 'Servidor LiteSpeed con otro plugin de caché', 'optimizador-pro' ),
				/* translators: %s: plugin */
				sprintf( __( 'Tenés %s y está bien: no instales LiteSpeed Cache al lado (dos plugins de caché chocan).', 'optimizador-pro' ), implode( ', ', $others ) ),
				__( 'Opcional: LiteSpeed Cache aprovecha mejor este servidor. Si algún día querés cambiar, primero desactivá y borrá el plugin actual, y después instalá LiteSpeed Cache. Si no, dejalo como está.', 'optimizador-pro' ) );
		} elseif ( $ls_server && ! $ls_active ) {
			$this->add( 'lscache_missing', 'rendimiento', 'fail', 'critico', __( 'Servidor LiteSpeed sin LiteSpeed Cache', 'optimizador-pro' ),
				__( 'El servidor es LiteSpeed, pero el plugin LiteSpeed Cache no está activo. Es la mejora de velocidad más grande disponible y es gratis.', 'optimizador-pro' ),
				__( 'Plugins → Añadir nuevo → "LiteSpeed Cache" → instalar y activar. En LiteSpeed Cache → Caché, activá la caché (usuarios logueados y móvil en OFF).', 'optimizador-pro' ) );
		} elseif ( ! $ls_server && $ls_active && ! $fetch['cache']['hit'] ) {
			$this->add( 'lscache_wrong_server', 'rendimiento', 'warn', 'alto', __( 'LiteSpeed Cache en un servidor que no es LiteSpeed', 'optimizador-pro' ),
				__( 'En Apache o Nginx, LiteSpeed Cache no puede guardar las páginas en caché (solo optimiza CSS, JS e imágenes).', 'optimizador-pro' ),
				__( 'Opciones: activar QUIC.cloud CDN (requiere cambiar DNS), usar Cloudflare, o cambiar a un plugin de caché que funcione en cualquier servidor (WP Fastest Cache, WP Super Cache o WP Rocket).', 'optimizador-pro' ) );
		}

		if ( $ls_active ) {
			$this->check_lscache_settings();
		}
		$wpfc = OPRO_Cache::wpfc_review();
		if ( is_array( $wpfc ) ) {
			$bad = array();
			foreach ( $wpfc as $r ) {
				if ( ! $r['ok'] ) {
					$bad[] = $r['label'] . ': ' . ( $r['target'] ? __( 'activar', 'optimizador-pro' ) : __( 'desactivar', 'optimizador-pro' ) );
				}
			}
			if ( $bad ) {
				$this->add( 'wpfc_settings', 'rendimiento', 'warn', 'alto', __( 'WP Fastest Cache con ajustes para corregir', 'optimizador-pro' ),
					implode( ' · ', $bad ),
					__( 'En "Arreglos automáticos" se aplican solos los que no tocan el .htaccess; el resto se cambia en WP Fastest Cache → Ajustes. Después vaciá la caché y revisá el sitio en incógnito.', 'optimizador-pro' ) );
			} else {
				$this->add( 'wpfc_settings', 'rendimiento', 'ok', 'bajo', __( 'WP Fastest Cache bien configurado', 'optimizador-pro' ) );
			}
		}

		if ( ! $fetch['ok'] ) {
			return;
		}
		if ( $fetch['cache']['hit'] ) {
			/* translators: 1: source, 2: header value */
			$this->add( 'page_cache', 'rendimiento', 'ok', 'bajo', __( 'Caché de página funcionando', 'optimizador-pro' ), sprintf( __( 'Fuente: %1$s (%2$s).', 'optimizador-pro' ), $fetch['cache']['source'], $fetch['cache']['value'] ) );
		} elseif ( ! empty( $fetch['cache']['probable'] ) ) {
			$this->add( 'page_cache', 'rendimiento', 'info', 'medio', __( 'No se pudo confirmar la caché de página', 'optimizador-pro' ),
				__( 'El HTML trae la firma del plugin de caché, pero el servidor no envió una cabecera "HIT". Puede estar funcionando (algunos hostings ocultan las cabeceras) o no.', 'optimizador-pro' ),
				__( 'Abrí el sitio en incógnito, F12 → Red → recargá dos veces y mirá las cabeceras del documento (x-litespeed-cache: hit).', 'optimizador-pro' ) );
		} elseif ( empty( $found_cache ) ) {
			$this->add( 'page_cache', 'rendimiento', 'fail', 'critico', __( 'No hay caché de página', 'optimizador-pro' ),
				__( 'Cada visita obliga a WordPress a generar la página desde cero. Es la causa más común de un tiempo de respuesta alto.', 'optimizador-pro' ),
				$ls_server ? __( 'Instalá y activá LiteSpeed Cache (el servidor es LiteSpeed) o activá la caché de Optimizador Pro (pestaña Caché).', 'optimizador-pro' ) : __( 'Activá la caché de Optimizador Pro (pestaña Caché): no hace falta instalar otro plugin.', 'optimizador-pro' ) );
		} else {
			$this->add( 'page_cache', 'rendimiento', 'warn', 'alto', __( 'La caché de página no responde "HIT"', 'optimizador-pro' ),
				/* translators: %s: plugins */
				sprintf( __( 'Hay plugin de caché (%s), pero la home no se sirvió desde caché en la segunda petición.', 'optimizador-pro' ), implode( ', ', $found_cache ) ),
				__( 'Revisá que la caché esté activada en el plugin, que la home no esté excluida y que no haya cookies o parámetros que la salteen. Abrí el sitio en incógnito, F12 → Red → mirá las cabeceras del documento.', 'optimizador-pro' ) );
		}
	}

	/**
	 * Configuración de LiteSpeed Cache (solo opciones que existan).
	 */
	private function check_lscache_settings() {
		$get = function ( $key ) {
			$v = get_option( 'litespeed.conf.' . $key, null );
			return $v;
		};

		$cache = $get( 'cache' );
		if ( null !== $cache && ! $cache ) {
			$this->add( 'ls_cache_off', 'rendimiento', 'fail', 'critico', __( 'LiteSpeed Cache instalado pero con la caché apagada', 'optimizador-pro' ),
				__( 'El plugin está activo, pero la opción "Activar caché" está en OFF.', 'optimizador-pro' ),
				__( 'LiteSpeed Cache → Caché → Activar caché: ON. Usuarios con sesión: OFF. Caché móvil: OFF (salvo que tengas un diseño móvil aparte).', 'optimizador-pro' ) );
		}

		$elementor = defined( 'ELEMENTOR_VERSION' );
		$css_comb  = $get( 'optm-css_comb' );
		$js_comb   = $get( 'optm-js_comb' );
		if ( $elementor && ( $css_comb || $js_comb ) ) {
			$this->add( 'ls_combine', 'rendimiento', 'warn', 'medio', __( 'Combinar CSS/JS activo con Elementor', 'optimizador-pro' ),
				__( 'Con Elementor, combinar archivos suele romper estilos y genera archivos enormes por página.', 'optimizador-pro' ),
				__( 'LiteSpeed Cache → Optimización de página → CSS y JS: "Combinar" en OFF. Dejá "Minificar" en ON.', 'optimizador-pro' ) );
		}

		$pending = array();
		$map     = array(
			'optm-css_min'   => __( 'Minificar CSS', 'optimizador-pro' ),
			'optm-js_min'    => __( 'Minificar JS', 'optimizador-pro' ),
			'optm-css_async' => __( 'Cargar CSS asíncrono (CCSS)', 'optimizador-pro' ),
			'media-lazy'     => __( 'Lazy load de imágenes', 'optimizador-pro' ),
			'media-vpi'      => __( 'Imágenes en el viewport (VPI)', 'optimizador-pro' ),
			'optm-emoji_rm'  => __( 'Eliminar WP Emoji', 'optimizador-pro' ),
			'guest'          => __( 'Modo invitado', 'optimizador-pro' ),
		);
		if ( OPRO_Settings::on( 'disable_emojis' ) ) {
			unset( $map['optm-emoji_rm'] );
		}
		foreach ( $map as $key => $label ) {
			$v = $get( $key );
			if ( null !== $v && ! $v ) {
				$pending[] = $label;
			}
		}
		$defer = $get( 'optm-js_defer' );
		if ( null !== $defer && (int) $defer < 1 ) {
			$pending[] = $elementor ? __( 'Cargar JS diferido: "Diferido" (probá "Retrasado" solo si no usás animaciones de entrada)', 'optimizador-pro' ) : __( 'Cargar JS diferido: "Retrasado"', 'optimizador-pro' );
		}
		if ( $pending ) {
			$this->add( 'ls_optm', 'rendimiento', 'warn', 'medio', __( 'Optimizaciones de LiteSpeed Cache sin activar', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Pendientes: %s.', 'optimizador-pro' ), implode( ', ', $pending ) ),
				__( 'Activalas de a una en LiteSpeed Cache, purgá todo y revisá el sitio en incógnito después de cada cambio. Si algo se rompe, desactivá esa opción. (CCSS, VPI y Modo invitado requieren la clave gratuita de QUIC.cloud.)', 'optimizador-pro' ) );
		}

		if ( $get( 'crawler' ) ) {
			$this->add( 'ls_crawler', 'rendimiento', 'warn', 'bajo', __( 'Crawler de LiteSpeed activo', 'optimizador-pro' ),
				__( 'En hosting compartido, el crawler consume CPU y puede provocar suspensiones por uso de recursos.', 'optimizador-pro' ),
				__( 'LiteSpeed Cache → Crawler → General: OFF.', 'optimizador-pro' ) );
		}
	}

	/**
	 * Elementor, addons y Astra.
	 *
	 * @param array $a Análisis HTML.
	 */
	private function check_builder( $a ) {
		$addons = array(
			'pro-elements'                         => 'Pro Elements',
			'essential-addons-for-elementor-lite'  => 'Essential Addons',
			'essential-addons-elementor'           => 'Essential Addons Pro',
			'happy-elementor-addons'               => 'Happy Addons',
			'happy-elementor-addons-pro'           => 'Happy Addons Pro',
			'premium-addons-for-elementor'         => 'Premium Addons',
			'premium-addons-pro'                   => 'Premium Addons Pro',
			'elementskit-lite'                     => 'ElementsKit Lite',
			'elementskit'                          => 'ElementsKit',
			'ultimate-elementor'                   => 'Ultimate Addons for Elementor',
			'header-footer-elementor'              => 'Header Footer Elementor',
			'anywhere-elementor'                   => 'Anywhere Elementor',
			'anywhere-elementor-pro'               => 'Anywhere Elementor Pro',
			'the-plus-addons-for-elementor-page-builder' => 'The Plus Addons',
			'royal-elementor-addons'               => 'Royal Elementor Addons',
			'jeg-elementor-kit'                    => 'Jeg Elementor Kit',
			'bdthemes-element-pack-lite'           => 'Element Pack Lite',
			'bdthemes-element-pack'                => 'Element Pack',
			'exclusive-addons-for-elementor'       => 'Exclusive Addons',
			'powerpack-lite-for-elementor'         => 'PowerPack Lite',
			'powerpack-elements'                   => 'PowerPack',
			'unlimited-elements-for-elementor'     => 'Unlimited Elements',
			'livemesh-addons-for-elementor'        => 'Livemesh Addons',
			'sticky-header-effects-for-elementor'  => 'Sticky Header Effects',
			'animated-typing-effect'               => 'Animated Typing Effect',
		);
		$found  = array();
		foreach ( $addons as $dir => $label ) {
			if ( $this->plugin_active( $dir ) ) {
				$found[] = $label;
			}
		}

		if ( $this->plugin_active( 'pro-elements' ) && $this->plugin_active( 'elementor-pro' ) ) {
			$this->add( 'pro_elements_dupe', 'rendimiento', 'fail', 'alto', __( 'Elementor Pro y Pro Elements activos a la vez', 'optimizador-pro' ),
				__( 'Pro Elements es un clon de Elementor Pro: tenerlos juntos duplica funciones, scripts y estilos, y genera conflictos.', 'optimizador-pro' ),
				__( 'Hacé un backup y desactivá Pro Elements. Revisá que el header, el footer y las plantillas sigan funcionando.', 'optimizador-pro' ) );
		}

		$count = count( $found );
		if ( $count >= 4 ) {
			$this->add( 'addons', 'rendimiento', 'fail', 'alto', __( 'Demasiados addons de Elementor', 'optimizador-pro' ),
				/* translators: 1: count, 2: list */
				sprintf( __( '%1$d plugins de addons activos: %2$s. Cada uno carga CSS, JS y fuentes de íconos en todas las páginas, aunque no se usen.', 'optimizador-pro' ), $count, implode( ', ', $found ) ),
				__( '1) Elementor → Administrador de elementos → ordená por "Uso" para ver qué widgets de cada pack se usan. 2) Reemplazalos por widgets nativos de Elementor/Elementor Pro. 3) Desactivá un pack por vez, purgá la caché y revisá el sitio. Objetivo: 0–1 packs.', 'optimizador-pro' ) );
		} elseif ( $count >= 2 ) {
			$this->add( 'addons', 'rendimiento', 'warn', 'medio', __( 'Varios addons de Elementor', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Activos: %s.', 'optimizador-pro' ), implode( ', ', $found ) ),
				__( 'Desactivá los widgets que no uses dentro de cada pack o reemplazalos por widgets nativos.', 'optimizador-pro' ) );
		} elseif ( defined( 'ELEMENTOR_VERSION' ) ) {
			$this->add( 'addons', 'rendimiento', 'ok', 'bajo', __( 'Cantidad de addons de Elementor razonable', 'optimizador-pro' ) );
		}

		if ( $this->plugin_active( 'sassy-social-share' ) || $this->plugin_active( 'revslider' ) || $this->plugin_active( 'js_composer' ) ) {
			$heavy = array();
			if ( $this->plugin_active( 'sassy-social-share' ) ) {
				$heavy[] = 'Sassy Social Share';
			}
			if ( $this->plugin_active( 'revslider' ) ) {
				$heavy[] = 'Slider Revolution';
			}
			if ( $this->plugin_active( 'js_composer' ) ) {
				$heavy[] = 'WPBakery (junto a Elementor)';
			}
			$this->add( 'heavy_plugins', 'rendimiento', 'warn', 'medio', __( 'Plugins pesados en el frontend', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Cargan scripts en todas las páginas: %s.', 'optimizador-pro' ), implode( ', ', $heavy ) ),
				__( 'Evaluá si son necesarios. Los botones para compartir se pueden hacer con enlaces simples; los sliders, con una imagen fija.', 'optimizador-pro' ) );
		}

		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$todo = array();

			if ( 'internal' === get_option( 'elementor_css_print_method' ) ) {
				$todo[] = __( 'Ajustes → Rendimiento/Avanzado → Método de impresión CSS: "Archivo externo"', 'optimizador-pro' );
			}
			$gf = get_option( 'elementor_google_font', null );
			$lf = get_option( 'elementor_local_google_fonts', null );
			if ( '0' !== (string) $gf && null !== $lf && '1' !== (string) $lf ) {
				$todo[] = __( 'Ajustes → Avanzado → Cargar Google Fonts localmente (o desactivarlas si las carga el tema)', 'optimizador-pro' );
			}
			$fd = get_option( 'elementor_font_display', null );
			if ( null !== $fd && 'swap' !== $fd ) {
				$todo[] = __( 'Ajustes → Avanzado → Font-display: "Swap"', 'optimizador-pro' );
			}
			foreach ( array(
				'elementor_optimized_image_loading'      => __( 'Carga de imágenes optimizada', 'optimizador-pro' ),
				'elementor_lazy_load_background_images'  => __( 'Lazy load de imágenes de fondo', 'optimizador-pro' ),
				'elementor_optimized_gutenberg_loading'  => __( 'Carga optimizada de Gutenberg', 'optimizador-pro' ),
			) as $opt => $label ) {
				$v = get_option( $opt, null );
				if ( null !== $v && '0' === (string) $v ) {
					$todo[] = __( 'Ajustes → Rendimiento → ', 'optimizador-pro' ) . $label;
				}
			}
			$experiments = array(
				'e_font_icon_svg'  => __( 'Íconos de fuente en línea (SVG)', 'optimizador-pro' ),
				'e_lazyload'       => __( 'Lazy load de fondos', 'optimizador-pro' ),
				'e_element_cache'  => __( 'Caché de elementos', 'optimizador-pro' ),
				'container'        => __( 'Contenedores flexbox', 'optimizador-pro' ),
			);
			if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->experiments ) && is_object( \Elementor\Plugin::$instance->experiments ) ) {
				$em = \Elementor\Plugin::$instance->experiments;
				foreach ( $experiments as $exp => $label ) {
					if ( method_exists( $em, 'get_features' ) && method_exists( $em, 'is_feature_active' ) && $em->get_features( $exp ) && ! $em->is_feature_active( $exp ) ) {
						$todo[] = __( 'Ajustes → Funciones → ', 'optimizador-pro' ) . $label;
					}
				}
			}
			if ( $todo ) {
				$this->add( 'elementor_settings', 'rendimiento', 'warn', 'medio', __( 'Ajustes de rendimiento de Elementor sin activar', 'optimizador-pro' ),
					__( 'Elementor tiene opciones propias que reducen CSS, JS e íconos.', 'optimizador-pro' ),
					__( 'En Elementor: ', 'optimizador-pro' ) . implode( '; ', $todo ) . '.' );
			} else {
				$this->add( 'elementor_settings', 'rendimiento', 'ok', 'bajo', __( 'Ajustes de rendimiento de Elementor correctos', 'optimizador-pro' ) );
			}
		}

		if ( 'astra' === get_template() ) {
			$astra = get_option( 'astra-settings', array() );
			$astra = is_array( $astra ) ? $astra : array();
			$todo  = array();
			if ( empty( $astra['load-google-fonts-locally'] ) ) {
				$todo[] = __( 'Cargar Google Fonts localmente', 'optimizador-pro' );
			}
			if ( empty( $astra['preload-local-fonts'] ) ) {
				$todo[] = __( 'Precargar fuentes locales', 'optimizador-pro' );
			}
			if ( $todo ) {
				$this->add( 'astra_fonts', 'rendimiento', 'warn', 'bajo', __( 'Fuentes de Astra sin optimizar', 'optimizador-pro' ),
					/* translators: %s: list */
					sprintf( __( 'Pendiente: %s.', 'optimizador-pro' ), implode( ', ', $todo ) ),
					__( 'Apariencia → Personalizar → Rendimiento (en Astra): activá esas opciones.', 'optimizador-pro' ) );
			} else {
				$this->add( 'astra_fonts', 'rendimiento', 'ok', 'bajo', __( 'Fuentes de Astra optimizadas', 'optimizador-pro' ) );
			}
		}
	}

	/**
	 * Análisis del HTML de la home (rendimiento).
	 *
	 * @param array  $a    Análisis.
	 * @param string $html HTML.
	 */
	/**
	 * Consejo según el plugin de caché del sitio: el de LiteSpeed solo si LiteSpeed Cache está activo.
	 *
	 * @param string $ls      Texto para LiteSpeed Cache.
	 * @param string $generic Texto para cualquier otro caso (opciones de Optimizador Pro u otro plugin).
	 * @return string
	 */
	private function tip( $ls, $generic ) {
		return defined( 'LSCWP_V' ) ? $ls : $generic;
	}

	private function check_frontend( $a, $html ) {
		$css = count( $a['css'] );
		$js  = count( $a['js'] );

		if ( $css > 40 || $js > 40 ) {
			$this->add( 'assets', 'rendimiento', 'fail', 'alto', __( 'Demasiados archivos CSS y JS', 'optimizador-pro' ),
				/* translators: 1: css, 2: js */
				sprintf( __( 'La home carga %1$d hojas de estilo y %2$d scripts externos.', 'optimizador-pro' ), $css, $js ),
				$this->tip(
					__( 'Reducí plugins y addons (ver la pestaña Peso). Después activá en LiteSpeed Cache: Minificar CSS/JS, CSS asíncrono y JS "Diferido".', 'optimizador-pro' ),
					__( 'Reducí plugins y addons (ver la pestaña Peso). Después activá en Optimizaciones → Rendimiento: "CSS no crítico asíncrono", "Diferir JavaScript" y "Retrasar scripts de terceros".', 'optimizador-pro' )
				), 'async_css' );
		} elseif ( $css > 20 || $js > 25 ) {
			$this->add( 'assets', 'rendimiento', 'warn', 'medio', __( 'Muchos archivos CSS y JS', 'optimizador-pro' ),
				/* translators: 1: css, 2: js */
				sprintf( __( 'La home carga %1$d hojas de estilo y %2$d scripts externos.', 'optimizador-pro' ), $css, $js ),
				__( 'Revisá en la pestaña Peso qué plugins cargan archivos en todas las páginas, y activá "CSS no crítico asíncrono" y "Diferir JavaScript" (Optimizaciones → Rendimiento).', 'optimizador-pro' ), 'async_css' );
		} else {
			/* translators: 1: css, 2: js */
			$this->add( 'assets', 'rendimiento', 'ok', 'bajo', __( 'Cantidad de archivos CSS/JS razonable', 'optimizador-pro' ), sprintf( __( '%1$d CSS y %2$d JS.', 'optimizador-pro' ), $css, $js ) );
		}

		if ( $a['html_kb'] > 400 ) {
			$this->add( 'html_size', 'rendimiento', 'fail', 'medio', __( 'HTML muy pesado', 'optimizador-pro' ),
				/* translators: %d: kb */
				sprintf( __( 'El HTML de la home pesa %d KB (sin comprimir). Suele deberse a muchos widgets anidados, SVG en línea o CSS en línea.', 'optimizador-pro' ), $a['html_kb'] ),
				__( 'Simplificá la estructura de Elementor (containers en lugar de secciones y columnas anidadas) y evitá secciones duplicadas para móvil y escritorio.', 'optimizador-pro' ) );
		} elseif ( $a['html_kb'] > 200 ) {
			$this->add( 'html_size', 'rendimiento', 'warn', 'bajo', __( 'HTML pesado', 'optimizador-pro' ),
				/* translators: %d: kb */
				sprintf( __( 'El HTML de la home pesa %d KB sin comprimir.', 'optimizador-pro' ), $a['html_kb'] ),
				__( 'Revisá la cantidad de widgets y de CSS en línea.', 'optimizador-pro' ) );
		}

		if ( $a['dom_nodes'] > 1500 ) {
			$this->add( 'dom', 'rendimiento', 'warn', 'medio', __( 'DOM excesivo', 'optimizador-pro' ),
				/* translators: %d: nodes */
				sprintf( __( '%d elementos HTML (Google recomienda menos de 1500).', 'optimizador-pro' ), $a['dom_nodes'] ),
				__( 'Aplaná la estructura en Elementor: menos containers anidados y sin duplicar secciones para móvil y escritorio (ocultar con "responsive" no evita que se carguen).', 'optimizador-pro' ) );
		}

		$fams = count( $a['font_families'] );
		if ( $fams > 2 || $a['font_all_weights'] ) {
			$list = array();
			foreach ( $a['font_families'] as $f => $w ) {
				/* translators: 1: family, 2: variants */
				$list[] = sprintf( __( '%1$s (%2$d variantes)', 'optimizador-pro' ), $f, $w );
			}
			$this->add( 'fonts', 'rendimiento', $fams > 3 ? 'fail' : 'warn', 'alto', __( 'Demasiadas fuentes de Google', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Se cargan: %s. Cada familia y peso es una descarga más que bloquea el texto.', 'optimizador-pro' ), implode( ', ', $list ) ),
				__( 'Usá 1–2 familias con 2–3 pesos. En el Kit de Elementor cambiá las "Fuentes predeterminadas" (Roboto y Roboto Slab) por las del diseño, y activá la carga local de Google Fonts en Elementor y en Astra.', 'optimizador-pro' ) );
		} elseif ( $a['google_fonts'] ) {
			$this->add( 'fonts', 'rendimiento', 'warn', 'bajo', __( 'Google Fonts cargadas desde Google', 'optimizador-pro' ),
				__( 'Las fuentes se descargan desde fonts.googleapis.com (una conexión externa más).', 'optimizador-pro' ),
				__( 'Activá "Alojar Google Fonts en el sitio" (Optimizaciones → Rendimiento): descarga las fuentes y las sirve desde tu hosting, aunque las pida un snippet o un plugin.', 'optimizador-pro' ), 'local_gfonts' );
		} else {
			$this->add( 'fonts', 'rendimiento', 'ok', 'bajo', __( 'Fuentes sin conexiones externas', 'optimizador-pro' ) );
		}

		if ( count( $a['icon_fonts'] ) > 1 || in_array( 'ElementsKit', $a['icon_fonts'], true ) ) {
			$this->add( 'icon_fonts', 'rendimiento', 'warn', 'medio', __( 'Varias fuentes de íconos', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Se cargan: %s. Las fuentes de íconos completas pesan cientos de KB (la de ElementsKit, ~450 KB) aunque uses solo unos pocos íconos.', 'optimizador-pro' ), implode( ', ', $a['icon_fonts'] ) ),
				__( 'Activá "Quitar fuentes de íconos sin uso" (Optimizaciones → Rendimiento): saca de cada página los packs que no usa. Además, en Elementor activá los íconos en SVG.', 'optimizador-pro' ), 'unused_icons' );
		}

		if ( $a['first_img_lazy'] ) {
			$this->add( 'lcp_lazy', 'rendimiento', 'warn', 'alto', __( 'La primera imagen de la página tiene lazy load', 'optimizador-pro' ),
				/* translators: %s: image url */
				sprintf( __( 'Primera imagen (sin contar el logo): %s. Si se ve sin hacer scroll, el lazy load retrasa el LCP. Si está más abajo, ignorá este aviso.', 'optimizador-pro' ), $a['first_img_src'] ),
				$this->tip(
					__( 'En LiteSpeed Cache activá "Imágenes en el viewport (VPI)" o excluí esa imagen del lazy load. En Elementor, activá "Carga de imágenes optimizada".', 'optimizador-pro' ),
					__( 'En Elementor activá "Carga de imágenes optimizada" (saca el lazy load de la primera imagen) y desactivá el lazy load del plugin de caché para esa imagen, si lo tiene.', 'optimizador-pro' )
				), 'lcp_auto' );
		}

		if ( ! $a['preload_image'] && ! $a['has_fetchpriority'] ) {
			$this->add( 'lcp_priority', 'rendimiento', 'warn', 'alto', __( 'La imagen principal (LCP) no tiene prioridad', 'optimizador-pro' ),
				__( 'No hay ninguna imagen con preload ni fetchpriority="high". Si la imagen principal es un fondo de Elementor, el navegador la descubre recién al leer el CSS.', 'optimizador-pro' ),
				__( 'Activá "Imagen principal automática (LCP)": el plugin aprende cuál es en cada página y la carga primero. Mejor aún: en el hero, usá un widget Imagen en WebP en lugar de un fondo CSS.', 'optimizador-pro' ),
				'lcp_auto' );
		}

		if ( $a['animations'] > 5 ) {
			$this->add( 'animations', 'rendimiento', 'warn', 'medio', __( 'Muchas animaciones de entrada', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( '%d elementos con animación de entrada. El contenido animado queda invisible hasta que corre el JavaScript, y eso empeora el LCP.', 'optimizador-pro' ), $a['animations'] ),
				__( 'Quitá las animaciones de todo lo que se ve sin hacer scroll (sobre todo del hero) y dejá solo las imprescindibles en el resto.', 'optimizador-pro' ) );
		}

		if ( $a['video_no_poster'] > 0 ) {
			$this->add( 'video', 'rendimiento', 'warn', 'medio', __( 'Video en reproducción automática sin póster', 'optimizador-pro' ),
				__( 'Un video de fondo sin imagen de póster deja el área vacía hasta que carga, y consume datos en móvil.', 'optimizador-pro' ),
				__( 'Agregá una imagen de respaldo/póster, desactivá "Reproducir en móvil" y comprimí el video (≤ 2–3 MB, sin audio).', 'optimizador-pro' ) );
		}

		if ( $a['img_no_dims'] > 0 ) {
			$this->add( 'img_dims', 'rendimiento', $a['img_no_dims'] > 5 ? 'warn' : 'info', 'medio', __( 'Imágenes sin ancho y alto', 'optimizador-pro' ),
				/* translators: 1: count, 2: total */
				sprintf( __( '%1$d de %2$d imágenes no tienen width/height. Provocan saltos de diseño (CLS).', 'optimizador-pro' ), $a['img_no_dims'], $a['images'] ),
				$this->tip(
					__( 'En el widget Imagen de Elementor elegí un tamaño (no "personalizado" sin dimensiones). En LiteSpeed Cache activá "Agregar tamaños faltantes".', 'optimizador-pro' ),
					__( 'En el widget Imagen de Elementor elegí un tamaño (no "personalizado" sin dimensiones): así la imagen lleva ancho y alto y no mueve el diseño al cargar.', 'optimizador-pro' )
				) );
		}

		if ( $a['img_placeholders'] ) {
			$this->add( 'placeholders', 'rendimiento', 'fail', 'medio', __( 'Imágenes de relleno (placeholder) publicadas', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( '%d imágenes provienen de servicios de relleno (placehold.co u otros). Agregan conexiones externas y se ven poco profesionales.', 'optimizador-pro' ), count( $a['img_placeholders'] ) ),
				__( 'Buscalas en Elementor (suelen estar en carruseles de logos o casos) y reemplazalas por imágenes reales o eliminalas.', 'optimizador-pro' ) );
		}

		if ( ! empty( $a['template_texts'] ) ) {
			$list = array();
			foreach ( $a['template_texts'] as $label => $n ) {
				$list[] = '"' . $label . '"' . ( $n > 1 ? ' ×' . $n : '' );
			}
			$this->add( 'template_text', 'seo', 'fail', 'alto', __( 'Textos de plantilla publicados', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'En la home se ven textos de ejemplo que quedaron sin reemplazar: %s. Los ven los clientes, y Google y las IA los leen como contenido de la página.', 'optimizador-pro' ), implode( ', ', array_slice( $list, 0, 6 ) ) ),
				__( 'Buscalos en Elementor (Navegador → revisá tarjetas giratorias, cajas de íconos, testimonios y widgets HTML) y reemplazalos por tu texto o borrá el elemento.', 'optimizador-pro' ) );
		}
		if ( ! empty( $a['fixed_breakers'] ) ) {
			$this->add( 'css_fixed_break', 'rendimiento', 'fail', 'alto', __( 'CSS que rompe menús laterales, popups y barras fijas', 'optimizador-pro' ),
				/* translators: %s: rules */
				sprintf( __( 'Estas reglas aplican transform, filter o will-change a todos los widgets o bloques: %s. Cada widget pasa a ser el "marco" de lo que tiene posición fija, y un menú que debería ocupar toda la pantalla queda del tamaño del widget (por ejemplo, una barrita con solo la X). Además consume memoria de video en celulares.', 'optimizador-pro' ), implode( ' · ', $a['fixed_breakers'] ) ),
				__( 'Buscá la regla en la pestaña Código, en Apariencia → Personalizar → CSS adicional o en el CSS personalizado de Elementor, y aplicala solo a los elementos que se animan (con una clase propia) en lugar de a .elementor-widget o *.', 'optimizador-pro' ) );
		}
		if ( ! empty( $a['dup_libs'] ) ) {
			$list = array();
			foreach ( $a['dup_libs'] as $name => $urls ) {
				$hosts = array();
				foreach ( $urls as $u ) {
					$hosts[] = preg_replace( '#^https?://#', '', $u );
				}
				$list[] = $name . ' (' . implode( ' + ', array_map( 'esc_html', array_slice( $hosts, 0, 3 ) ) ) . ')';
			}
			$this->add( 'dup_libs', 'rendimiento', 'warn', 'medio', __( 'Librerías cargadas dos veces', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'La misma librería se carga desde dos lugares (a veces en versiones distintas): %s. Pesa el doble y las dos copias pueden pelearse (scroll que se traba, carruseles que no arrancan).', 'optimizador-pro' ), implode( ' · ', $list ) ),
				__( 'Dejá una sola copia: revisá la pestaña Código, Elementor → Código personalizado y el functions.php del tema hijo.', 'optimizador-pro' ) );
		}

		if ( $a['cdn_libs'] ) {
			$this->add( 'cdn_libs', 'rendimiento', 'warn', 'bajo', __( 'Librerías cargadas desde CDN públicos', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Archivos: %s.', 'optimizador-pro' ), implode( ', ', array_slice( $a['cdn_libs'], 0, 5 ) ) ),
				__( 'Cada dominio externo agrega una conexión. Subí esos archivos al sitio o eliminalos si no son esenciales.', 'optimizador-pro' ) );
		}

		$ext = count( $a['external_hosts'] );
		if ( $ext > 6 ) {
			$this->add( 'third_party', 'rendimiento', 'warn', 'medio', __( 'Muchos servicios de terceros', 'optimizador-pro' ),
				/* translators: 1: count, 2: list */
				sprintf( __( '%1$d dominios externos en la home: %2$s.', 'optimizador-pro' ), $ext, implode( ', ', array_slice( array_keys( $a['external_hosts'] ), 0, 10 ) ) ),
				__( 'Centralizá el seguimiento en Google Tag Manager y activá "Retrasar scripts de terceros" (Optimizaciones → Rendimiento): chats y píxeles se cargan con la primera interacción.', 'optimizador-pro' ), 'delay_third' );
		}

		if ( $a['emoji'] ) {
			$this->add( 'emoji', 'rendimiento', 'warn', 'bajo', __( 'Script de emojis de WordPress', 'optimizador-pro' ),
				__( 'WordPress carga un script y un CSS para emojis que casi ningún sitio necesita.', 'optimizador-pro' ),
				__( 'Activá "Desactivar emojis de WordPress".', 'optimizador-pro' ), 'disable_emojis' );
		}
		if ( $a['dashicons'] ) {
			$this->add( 'dashicons', 'rendimiento', 'warn', 'bajo', __( 'Dashicons cargados para visitantes', 'optimizador-pro' ),
				__( 'La fuente de íconos del panel de WordPress se carga en el frontend.', 'optimizador-pro' ),
				__( 'Activá "No cargar Dashicons a visitantes" y revisá que no falte ningún ícono.', 'optimizador-pro' ), 'dashicons_frontend' );
		}
	}

	/**
	 * Base de datos.
	 */
	private function check_database() {
		global $wpdb;

		$autoload = (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto-on','auto')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$kb       = (int) round( $autoload / 1024 );
		if ( $kb > 1500 ) {
			$this->add( 'autoload', 'rendimiento', 'fail', 'medio', __( 'Opciones autocargadas excesivas', 'optimizador-pro' ),
				/* translators: %d: kb */
				sprintf( __( 'WordPress carga %d KB de opciones en cada petición (recomendado: menos de 800 KB).', 'optimizador-pro' ), $kb ),
				$this->tip(
					__( 'Suele deberse a plugins desinstalados que dejaron datos. Usá LiteSpeed Cache → Base de datos para revisar y limpiar.', 'optimizador-pro' ),
					__( 'Suele deberse a plugins desinstalados que dejaron datos. Limpialos con la pestaña DB de WP Fastest Cache o con WP-Optimize (gratis), con backup antes.', 'optimizador-pro' )
				) );
		} elseif ( $kb > 800 ) {
			$this->add( 'autoload', 'rendimiento', 'warn', 'bajo', __( 'Opciones autocargadas altas', 'optimizador-pro' ),
				/* translators: %d: kb */
				sprintf( __( '%d KB autocargados en cada petición.', 'optimizador-pro' ), $kb ),
				__( 'Revisá y limpiá opciones de plugins que ya no usás.', 'optimizador-pro' ) );
		}

		$revisions = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $revisions > 500 ) {
			$this->add( 'revisions', 'rendimiento', 'warn', 'bajo', __( 'Muchas revisiones guardadas', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( '%d revisiones en la base de datos.', 'optimizador-pro' ), $revisions ),
				$this->tip(
					__( 'Activá "Limitar revisiones a 5" y limpiá las viejas desde LiteSpeed Cache → Base de datos.', 'optimizador-pro' ),
					__( 'Activá "Limitar revisiones a 5" y limpiá las viejas desde la pestaña DB de WP Fastest Cache o con WP-Optimize.', 'optimizador-pro' )
				), 'limit_revisions' );
		}

		$expired = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $expired > 200 ) {
			$this->add( 'transients', 'rendimiento', 'info', 'bajo', __( 'Transients vencidos acumulados', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( '%d transients vencidos.', 'optimizador-pro' ), $expired ),
				$this->tip(
					__( 'Limpialos desde LiteSpeed Cache → Base de datos → "Transients vencidos".', 'optimizador-pro' ),
					__( 'Limpialos desde la pestaña DB de WP Fastest Cache ("Transients") o con WP-Optimize.', 'optimizador-pro' )
				) );
		}
	}

	/**
	 * SEO.
	 *
	 * @param array $a        Análisis HTML.
	 * @param bool  $html_ok  Si hay HTML.
	 */
	private function check_seo( $a, $html_ok ) {
		if ( ! get_option( 'blog_public' ) ) {
			$this->add( 'blog_public', 'seo', 'fail', 'critico', __( 'El sitio les pide a los buscadores que no lo indexen', 'optimizador-pro' ),
				__( 'La opción "Disuadir a los motores de búsqueda" está activa. Google no va a indexar el sitio.', 'optimizador-pro' ),
				__( 'Ajustes → Lectura → desmarcá "Disuadir a los motores de búsqueda de indexar este sitio".', 'optimizador-pro' ) );
		}

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$this->add( 'permalinks', 'seo', 'fail', 'alto', __( 'Enlaces permanentes sin configurar', 'optimizador-pro' ),
				__( 'Las URLs son del tipo ?p=123.', 'optimizador-pro' ),
				__( 'Ajustes → Enlaces permanentes → "Nombre de la entrada".', 'optimizador-pro' ) );
		}

		$seo_plugins = array(
			'seo-by-rank-math'     => 'Rank Math',
			'wordpress-seo'        => 'Yoast SEO',
			'wordpress-seo-premium'=> 'Yoast SEO Premium',
			'wp-seopress'          => 'SEOPress',
			'all-in-one-seo-pack'  => 'All in One SEO',
			'slim-seo'             => 'Slim SEO',
			'autodescription'      => 'The SEO Framework',
		);
		$seo = array();
		foreach ( $seo_plugins as $dir => $label ) {
			if ( $this->plugin_active( $dir ) ) {
				$seo[] = $label;
			}
		}
		if ( empty( $seo ) && OPRO_SEO_Meta::active() ) {
			$this->add( 'seo_plugin', 'seo', 'ok', 'bajo', __( 'SEO gestionado por Optimizador Pro (sin plugins extra)', 'optimizador-pro' ) );
		} elseif ( empty( $seo ) ) {
			$this->add( 'seo_plugin', 'seo', 'fail', 'alto', __( 'Sin gestión de SEO', 'optimizador-pro' ),
				__( 'No hay plugin de SEO ni está activo el SEO propio: no se pueden gestionar titles, meta descriptions, canonicals ni noindex por página.', 'optimizador-pro' ),
				__( 'Activá "SEO propio" (no instala nada: title, description, Open Graph y noindex por página). Si el sitio necesita redirecciones o funciones avanzadas, usá Rank Math en su lugar.', 'optimizador-pro' ), 'seo_meta' );
		} elseif ( count( $seo ) > 1 ) {
			$this->add( 'seo_plugin', 'seo', 'fail', 'alto', __( 'Dos plugins de SEO activos', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Activos: %s. Duplican titles, metas y schema.', 'optimizador-pro' ), implode( ', ', $seo ) ),
				__( 'Dejá uno solo (recomendado: Rank Math).', 'optimizador-pro' ) );
		} else {
			/* translators: %s: plugin */
			$this->add( 'seo_plugin', 'seo', 'ok', 'bajo', sprintf( __( 'Plugin de SEO activo: %s', 'optimizador-pro' ), $seo[0] ) );
		}

		$this->check_robots_and_sitemap( $seo );

		if ( ! $html_ok ) {
			return;
		}

		if ( false !== strpos( $a['meta_robots'], 'noindex' ) ) {
			$this->add( 'noindex_home', 'seo', 'fail', 'critico', __( 'La home tiene "noindex"', 'optimizador-pro' ),
				__( 'La etiqueta meta robots de la home impide que Google la indexe.', 'optimizador-pro' ),
				__( 'Revisá la configuración de la página de inicio en el plugin de SEO.', 'optimizador-pro' ) );
		}

		$len = mb_strlen( $a['title'] );
		if ( 0 === $len ) {
			$this->add( 'title', 'seo', 'fail', 'alto', __( 'La home no tiene title', 'optimizador-pro' ), '', __( 'Definí el title de la home en el plugin de SEO.', 'optimizador-pro' ) );
		} elseif ( $len > 65 || $len < 25 ) {
			$this->add( 'title', 'seo', 'warn', 'medio', __( 'Title de la home con largo inadecuado', 'optimizador-pro' ),
				/* translators: 1: length, 2: title */
				sprintf( __( '%1$d caracteres: "%2$s". Google muestra unos 60.', 'optimizador-pro' ), $len, mb_substr( $a['title'], 0, 160 ) ),
				__( 'Usá 50–60 caracteres: marca + servicio principal + ubicación. Si el title repite una frase larga, revisá la "Descripción corta" en Ajustes → Generales.', 'optimizador-pro' ) );
		} else {
			/* translators: %d: length */
			$this->add( 'title', 'seo', 'ok', 'bajo', __( 'Title de la home correcto', 'optimizador-pro' ), sprintf( __( '%d caracteres.', 'optimizador-pro' ), $len ) );
		}

		if ( ! empty( $a['title_repeats'] ) ) {
			$this->add( 'title_repeat', 'seo', 'warn', 'medio', __( 'El title de la home repite palabras', 'optimizador-pro' ),
				/* translators: %s: title */
				sprintf( __( '"%s": el nombre de la página y el del sitio se superponen.', 'optimizador-pro' ), mb_substr( $a['title'], 0, 160 ) ),
				OPRO_SEO_Meta::active() ? __( 'Con el SEO de Optimizador Pro activo, la repetición se quita sola. Mejor aún: escribí el título en la caja SEO de la página de inicio.', 'optimizador-pro' ) : __( 'Escribí el título de la home en el plugin de SEO, o acortá el "Título del sitio" en Ajustes → Generales.', 'optimizador-pro' ) );
		}
		$mc   = isset( $a['meta_counts'] ) ? (array) $a['meta_counts'] : array();
		$mdup = array();
		foreach ( $mc as $mk => $mn ) {
			if ( $mn > 1 ) {
				$mdup[] = $mk . ' ×' . $mn;
			}
		}
		if ( $mdup ) {
			$this->add( 'meta_dupe', 'seo', 'warn', 'medio', __( 'Títulos y descripciones duplicados para Google y redes', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Etiquetas repetidas en la home: %s. Google y WhatsApp/Facebook toman una al azar.', 'optimizador-pro' ), implode( ', ', $mdup ) ),
				__( 'Suele venir de un código pegado (pestaña Código, WPCode, Astra → Hooks o un widget HTML) que repite lo que ya genera el SEO. Optimizador Pro → Código marca cuál es: desactivalo.', 'optimizador-pro' ) );
		}
		if ( null === $a['meta_desc'] || '' === $a['meta_desc'] ) {
			$this->add( 'meta_desc', 'seo', 'fail', 'alto', __( 'La home no tiene meta description', 'optimizador-pro' ),
				__( 'Google arma el fragmento con texto al azar de la página.', 'optimizador-pro' ),
				__( 'Escribí una meta description de 140–155 caracteres con el servicio principal y una llamada a la acción (en el plugin de SEO, editando la home).', 'optimizador-pro' ) );
		} else {
			$dl = mb_strlen( $a['meta_desc'] );
			if ( $dl < 70 || $dl > 165 ) {
				/* translators: %d: length */
				$this->add( 'meta_desc', 'seo', 'warn', 'bajo', __( 'Meta description con largo inadecuado', 'optimizador-pro' ), sprintf( __( '%d caracteres (ideal: 140–155).', 'optimizador-pro' ), $dl ), __( 'Ajustala en el plugin de SEO.', 'optimizador-pro' ) );
			} else {
				$this->add( 'meta_desc', 'seo', 'ok', 'bajo', __( 'Meta description correcta', 'optimizador-pro' ) );
			}
		}

		$this->check_junk_pages();
		$this->check_webp_library();

		$h1 = $a['headings']['h1'];
		if ( 0 === $h1 ) {
			$this->add( 'h1', 'seo', 'fail', 'alto', __( 'La home no tiene H1', 'optimizador-pro' ),
				__( 'El H1 le dice a Google (y a la IA) de qué trata la página.', 'optimizador-pro' ),
				__( 'En Elementor, seleccioná el título principal del hero → Etiqueta HTML: H1. Tiene que haber uno solo por página.', 'optimizador-pro' ) );
		} elseif ( $h1 > 1 ) {
			$this->add( 'h1', 'seo', 'warn', 'medio', __( 'Más de un H1 en la home', 'optimizador-pro' ),
				/* translators: 1: count, 2: list */
				sprintf( __( '%1$d H1: %2$s', 'optimizador-pro' ), $h1, implode( ' | ', $a['h1'] ) ),
				__( 'Dejá un solo H1 (el título principal) y pasá el resto a H2.', 'optimizador-pro' ) );
		} else {
			$this->add( 'h1', 'seo', 'ok', 'bajo', __( 'Un único H1', 'optimizador-pro' ), implode( '', $a['h1'] ) );
		}

		if ( $a['empty_headings'] > 0 ) {
			$this->add( 'empty_headings', 'seo', 'warn', 'bajo', __( 'Encabezados vacíos', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( '%d etiquetas H1–H3 sin texto.', 'optimizador-pro' ), $a['empty_headings'] ),
				__( 'En Elementor, buscá títulos vacíos (o usados solo como separadores) y cambialos a "div" o eliminalos.', 'optimizador-pro' ) );
		}

		if ( '' === $a['canonical'] ) {
			$this->add( 'canonical', 'seo', 'warn', 'medio', __( 'Sin URL canónica', 'optimizador-pro' ), '', __( 'Los plugins de SEO la agregan automáticamente.', 'optimizador-pro' ) );
		}

		if ( '' === $a['lang'] ) {
			$this->add( 'lang', 'seo', 'warn', 'bajo', __( 'Falta el atributo de idioma', 'optimizador-pro' ), '', __( 'Ajustes → Generales → Idioma del sitio.', 'optimizador-pro' ) );
		}

		if ( '' === $a['og_image'] ) {
			$this->add( 'og_image', 'seo', 'warn', 'bajo', __( 'Sin imagen para redes sociales (og:image)', 'optimizador-pro' ), '', __( 'Configurá una imagen de 1200×630 en el plugin de SEO.', 'optimizador-pro' ) );
		} else {
			$res = $this->http( $a['og_image'], 'HEAD', true );
			if ( $res['ok'] && 405 === $res['code'] ) {
				$res = $this->http( $a['og_image'], 'GET', true );
			}
			if ( ! $res['ok'] || $res['code'] >= 400 ) {
				$this->add( 'og_image', 'seo', 'fail', 'medio', __( 'La imagen para redes (og:image) no existe', 'optimizador-pro' ),
					/* translators: 1: url, 2: code */
					sprintf( __( '%1$s responde %2$s.', 'optimizador-pro' ), $a['og_image'], $res['code'] ? $res['code'] : $res['error'] ),
					__( 'Subí una imagen de 1200×630 y configurala en el plugin de SEO.', 'optimizador-pro' ) );
			}
		}

		if ( $a['img_no_alt'] > 0 ) {
			$this->add( 'img_alt', 'seo', $a['img_no_alt'] > 5 ? 'warn' : 'info', 'bajo', __( 'Imágenes sin texto alternativo', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( '%d imágenes sin atributo alt (accesibilidad y SEO de imágenes).', 'optimizador-pro' ), $a['img_no_alt'] ),
				__( 'Completá el "Texto alternativo" en la Biblioteca de medios.', 'optimizador-pro' ) );
		}

		// Schema: duplicados, inválidos y URLs rotas.
		if ( ! empty( $a['org_nodes'] ) && $a['org_nodes'] > 1 ) {
			$this->add( 'schema_org_dupe', 'geo', 'fail', 'medio', __( 'Tu empresa aparece varias veces en el schema', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( 'Hay %d bloques de empresa (Organization / LocalBusiness) en la home, con datos distintos. Google y las IA no saben cuál es el correcto.', 'optimizador-pro' ), (int) $a['org_nodes'] ),
				__( 'Dejá uno solo: cargá los datos en SEO y GEO → Datos de la empresa y desactivá los códigos con schema (Optimizador Pro → Código los marca como "Duplicado").', 'optimizador-pro' ) );
		}
		if ( $a['jsonld_dupes'] > 0 ) {
			$this->add( 'schema_dupe', 'seo', 'fail', 'medio', __( 'Schema (JSON-LD) duplicado', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( 'El mismo bloque JSON-LD aparece %d veces más. Google puede ignorarlo o marcar errores.', 'optimizador-pro' ), $a['jsonld_dupes'] ),
				__( 'Buscá dónde está pegado (WPCode, Astra → Hooks, widget HTML de Elementor) y dejá una sola copia.', 'optimizador-pro' ) );
		}
		if ( $a['jsonld_invalid'] > 0 ) {
			$this->add( 'schema_invalid', 'seo', 'fail', 'medio', __( 'Schema con errores de sintaxis', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( '%d bloques JSON-LD no son JSON válido.', 'optimizador-pro' ), $a['jsonld_invalid'] ),
				__( 'Validalo en validator.schema.org y corregí comas o comillas.', 'optimizador-pro' ) );
		}
		$broken = array();
		foreach ( array_slice( $a['jsonld_urls'], 0, 4 ) as $u ) {
			$res = $this->http( $u, 'HEAD', true );
			if ( $res['ok'] && 405 === $res['code'] ) {
				$res = $this->http( $u, 'GET', true );
			}
			if ( ! $res['ok'] || $res['code'] >= 400 ) {
				$broken[] = $u . ' (' . ( $res['code'] ? $res['code'] : __( 'error', 'optimizador-pro' ) ) . ')';
			}
		}
		if ( $broken ) {
			$this->add( 'schema_urls', 'seo', 'fail', 'medio', __( 'El schema apunta a imágenes que no existen', 'optimizador-pro' ),
				implode( ', ', $broken ),
				__( 'Corregí las URLs de "logo" e "image" en el schema (deben responder 200).', 'optimizador-pro' ) );
		}
	}

	/**
	 * ¿La URL es del propio sitio?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private function is_own_url( $url ) {
		$u = wp_parse_url( $url );
		$h = wp_parse_url( home_url() );
		if ( empty( $u['host'] ) || empty( $h['host'] ) ) {
			return false;
		}
		$scheme = isset( $u['scheme'] ) ? strtolower( $u['scheme'] ) : '';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}
		$norm = function ( $x ) {
			return preg_replace( '/^www\./', '', strtolower( $x ) );
		};
		$port = function ( $p ) {
			if ( isset( $p['port'] ) ) {
				return (int) $p['port'];
			}
			return ( isset( $p['scheme'] ) && 'http' === strtolower( $p['scheme'] ) ) ? 80 : 443;
		};
		$same_port = $port( $u ) === $port( $h ) || ( ! isset( $u['port'] ) && ! isset( $h['port'] ) );
		return $norm( $u['host'] ) === $norm( $h['host'] ) && $same_port;
	}

	/**
	 * robots.txt y sitemaps.
	 *
	 * @param array $seo Plugins de SEO activos.
	 */
	private function check_robots_and_sitemap( $seo ) {
		if ( ! $this->loopback_ok ) {
			$this->add( 'loopback_skip', 'seo', 'info', 'bajo', __( 'robots.txt, sitemap y llms.txt sin verificar', 'optimizador-pro' ),
				__( 'El servidor no puede pedirse páginas a sí mismo (loopback), así que no se pudieron revisar.', 'optimizador-pro' ),
				__( 'Revisalos a mano en el navegador: /robots.txt, el sitemap del plugin de SEO y /llms.txt.', 'optimizador-pro' ) );
			return;
		}
		$physical_robots = OPRO_Settings::root_file_exists( 'robots.txt' );
		$robots          = $this->http( home_url( '/robots.txt' ) );
		$body            = ( $robots['ok'] && 200 === $robots['code'] ) ? $robots['body'] : '';
		$fix             = $physical_robots ? '' : 'robots_txt';

		$this->robots_body = $body;

		if ( '' === $body ) {
			$this->add( 'robots', 'seo', 'warn', 'medio', __( 'No se pudo leer robots.txt', 'optimizador-pro' ), '', __( 'Activá "Usar robots.txt recomendado".', 'optimizador-pro' ), $fix );
		} else {
			$problems = array();
			$groups   = $this->robots_groups( $body );
			$star     = isset( $groups['*'] ) ? $groups['*'] : array();
			foreach ( $star as $rule ) {
				if ( 'disallow' !== $rule[0] ) {
					continue;
				}
				$path = trim( $rule[1] );
				if ( '/' === $path ) {
					$problems[] = __( '"Disallow: /" bloquea todo el sitio', 'optimizador-pro' );
				} elseif ( preg_match( '#^/wp-content/?$|^/wp-content/plugins/?|^/wp-content/themes/?|^/wp-includes/?$#', $path ) ) {
					/* translators: %s: path */
					$problems[] = sprintf( __( '"Disallow: %s" impide que Google cargue CSS/JS y vea la página como la ve el usuario', 'optimizador-pro' ), $path );
				}
			}
			$has_sitemap = (bool) preg_match( '/^\s*sitemap:/im', $body );
			if ( $problems ) {
				$crit = false !== strpos( implode( ' ', $problems ), '"Disallow: /"' );
				$this->add( 'robots', 'seo', 'fail', $crit ? 'critico' : 'alto', __( 'robots.txt bloquea recursos importantes', 'optimizador-pro' ),
					implode( '. ', $problems ) . '.' . ( OPRO_SEO_GEO::rank_math_custom_robots() ? ' ' . __( 'Nota: Rank Math tiene un robots.txt personalizado; el del plugin lo va a reemplazar.', 'optimizador-pro' ) : '' ),
					$physical_robots ? __( 'Hay un archivo robots.txt físico en la raíz: editalo (o pedile al hosting que lo borre) y usá la plantilla recomendada de este plugin.', 'optimizador-pro' ) : __( 'Activá "Usar robots.txt recomendado" (podés editar la plantilla en "SEO y GEO"). Si otro plugin o un snippet de WPCode genera el robots.txt, desactivalo.', 'optimizador-pro' ),
					$fix );
			} elseif ( ! $has_sitemap ) {
				$this->add( 'robots', 'seo', 'warn', 'bajo', __( 'robots.txt sin línea de Sitemap', 'optimizador-pro' ), '', __( 'Agregá "Sitemap: URL-del-sitemap" o activá el robots.txt recomendado.', 'optimizador-pro' ), $fix );
			} else {
				$this->add( 'robots', 'seo', 'ok', 'bajo', __( 'robots.txt correcto', 'optimizador-pro' ) );
			}
		}

		// Sitemap esperado según el plugin de SEO (y si su módulo de sitemap está activo).
		$expected = (string) wp_parse_url( OPRO_SEO_GEO::sitemap_url(), PHP_URL_PATH );
		$home_dir = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( $home_dir && 0 === strpos( $expected, $home_dir ) ) {
			$expected = substr( $expected, strlen( $home_dir ) );
		}
		$sm      = $this->http( home_url( $expected ) );
		$sm_ok   = $sm['ok'] && 200 === $sm['code'] && ( false !== stripos( $sm['body'], '<urlset' ) || false !== stripos( $sm['body'], '<sitemapindex' ) );
		if ( ! $sm_ok ) {
			$this->add( 'sitemap', 'seo', 'fail', 'alto', __( 'El sitemap no responde', 'optimizador-pro' ),
				/* translators: 1: url, 2: code */
				sprintf( __( '%1$s respondió %2$s.', 'optimizador-pro' ), home_url( $expected ), $sm['code'] ? $sm['code'] : $sm['error'] ),
				__( 'Activá el sitemap en el plugin de SEO. Después, Ajustes → Enlaces permanentes → Guardar (regenera las reglas).', 'optimizador-pro' ) );
		} else {
			/* translators: %s: url */
			$this->add( 'sitemap', 'seo', 'ok', 'bajo', __( 'Sitemap funcionando', 'optimizador-pro' ), sprintf( __( 'Enviá esta URL en Search Console: %s', 'optimizador-pro' ), home_url( $expected ) ) );
		}

		if ( '' !== $this->robots_body && preg_match_all( '/^\s*sitemap:\s*(\S+)/im', $this->robots_body, $m ) ) {
			$declared = array_map( 'untrailingslashit', $m[1] );
			$own      = array_filter( $declared, array( $this, 'is_own_url' ) );
			if ( $own && ! in_array( untrailingslashit( home_url( $expected ) ), $declared, true ) ) {
				$this->add( 'sitemap_mismatch', 'seo', 'warn', 'medio', __( 'robots.txt declara otro sitemap', 'optimizador-pro' ),
					/* translators: 1: declared, 2: expected */
					sprintf( __( 'robots.txt apunta a %1$s, pero el sitemap del plugin de SEO es %2$s.', 'optimizador-pro' ), implode( ', ', $own ), home_url( $expected ) ),
					__( 'Actualizá la línea Sitemap del robots.txt y en Search Console enviá solo el sitemap correcto.', 'optimizador-pro' ), $physical_robots ? '' : 'robots_txt' );
			}
		}

		if ( OPRO_Settings::root_file_exists( 'sitemap.xml' ) && '/sitemap.xml' !== $expected ) {
			$this->add( 'sitemap_static', 'seo', 'warn', 'medio', __( 'Hay un sitemap.xml estático en el servidor', 'optimizador-pro' ),
				__( 'Un archivo sitemap.xml armado a mano no se actualiza con las páginas nuevas y puede confundir a Search Console.', 'optimizador-pro' ),
				__( 'Pedile al hosting que lo borre (o borralo por FTP) y enviá en Search Console solo el sitemap del plugin de SEO.', 'optimizador-pro' ) );
		}

		// Sitemap nativo: usuarios y plantillas.
		$core_enabled = function_exists( 'wp_sitemaps_get_server' ) && wp_sitemaps_get_server()->sitemaps_enabled();
		if ( $core_enabled ) {
			$providers = wp_sitemaps_get_server()->registry->get_providers();
			if ( isset( $providers['users'] ) && ! OPRO_Settings::on( 'sitemap_hide_users' ) ) {
				$this->add( 'sitemap_users', 'seguridad', 'warn', 'medio', __( 'El sitemap publica los nombres de usuario', 'optimizador-pro' ),
					__( 'wp-sitemap-users-1.xml lista los autores, lo que facilita ataques de fuerza bruta.', 'optimizador-pro' ),
					__( 'Activá "Ocultar usuarios del sitemap de WordPress".', 'optimizador-pro' ), 'sitemap_hide_users' );
			}
			$internal = array_intersect( array_keys( get_post_types( array( 'public' => true ) ) ), OPRO_SEO_GEO::template_post_types() );
			if ( $internal && ! OPRO_Settings::on( 'sitemap_hide_templates' ) ) {
				$this->add( 'sitemap_templates', 'seo', 'warn', 'medio', __( 'Plantillas internas en el sitemap', 'optimizador-pro' ),
					/* translators: %s: list */
					sprintf( __( 'Tipos de contenido internos públicos: %s. Google puede indexar plantillas sueltas.', 'optimizador-pro' ), implode( ', ', $internal ) ),
					__( 'Activá "Quitar plantillas de Elementor y addons del sitemap".', 'optimizador-pro' ), 'sitemap_hide_templates' );
			}
		}
	}

	/**
	 * Cuerpo del robots.txt leído.
	 *
	 * @var string
	 */
	private $robots_body = '';

	/**
	 * Agrupa reglas de robots.txt por user-agent.
	 *
	 * @param string $body Contenido.
	 * @return array ua => [[directiva, valor], ...]
	 */
	private function robots_groups( $body ) {
		$groups  = array();
		$current = array();
		$last    = '';
		foreach ( preg_split( '/\r\n|\r|\n/', $body ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $k, $v ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$k             = strtolower( $k );
			if ( 'user-agent' === $k ) {
				if ( 'user-agent' !== $last ) {
					$current = array();
				}
				$current[] = strtolower( $v );
				foreach ( $current as $ua ) {
					if ( ! isset( $groups[ $ua ] ) ) {
						$groups[ $ua ] = array();
					}
				}
			} elseif ( in_array( $k, array( 'allow', 'disallow' ), true ) ) {
				foreach ( $current as $ua ) {
					$groups[ $ua ][] = array( $k, $v );
				}
			}
			$last = $k;
		}
		return $groups;
	}

	/**
	 * GEO.
	 *
	 * @param array $a       Análisis.
	 * @param bool  $html_ok Si hay HTML.
	 */
	private function check_geo( $a, $html_ok ) {
		if ( $this->loopback_ok ) {
			$llms = $this->http( home_url( '/llms.txt' ) );
			$ok   = $llms['ok'] && 200 === $llms['code'] && false === stripos( substr( $llms['body'], 0, 300 ), '<html' );
			if ( $ok ) {
				$this->add( 'llms', 'geo', 'ok', 'bajo', __( 'llms.txt publicado', 'optimizador-pro' ) );
			} elseif ( '' === (string) get_option( 'permalink_structure' ) ) {
				$this->add( 'llms', 'geo', 'warn', 'bajo', __( 'Sin llms.txt', 'optimizador-pro' ),
					__( 'Con enlaces permanentes "simples" el plugin no puede servir /llms.txt.', 'optimizador-pro' ),
					__( 'Ajustes → Enlaces permanentes → "Nombre de la entrada", y después activá "Publicar /llms.txt".', 'optimizador-pro' ) );
			} else {
				$this->add( 'llms', 'geo', 'warn', 'bajo', __( 'Sin llms.txt', 'optimizador-pro' ),
					__( 'llms.txt resume el sitio para los modelos de IA. No es un estándar oficial, pero es barato de implementar.', 'optimizador-pro' ),
					__( 'Activá "Publicar /llms.txt" (podés personalizar el contenido en "SEO y GEO"). Si el sitio está en un subdirectorio, se publica en esa carpeta.', 'optimizador-pro' ), ( OPRO_Settings::root_file_exists( 'llms.txt' ) || OPRO_SEO_GEO::seo_plugin_llms() ) ? '' : 'llms_txt' );
			}
		}

		if ( '' !== $this->robots_body ) {
			$groups  = $this->robots_groups( $this->robots_body );
			$blocked = array();
			foreach ( array( 'gptbot', 'oai-searchbot', 'chatgpt-user', 'claudebot', 'perplexitybot', 'google-extended', 'ccbot' ) as $bot ) {
				$rules = isset( $groups[ $bot ] ) ? $groups[ $bot ] : array();
				foreach ( $rules as $r ) {
					if ( 'disallow' === $r[0] && '/' === trim( $r[1] ) ) {
						$blocked[] = $bot;
					}
				}
			}
			if ( OPRO_Settings::on( 'ai_no_train' ) ) {
				$blocked = array_diff( $blocked, array_map( 'strtolower', OPRO_SEO_GEO::training_bots() ) ); // v2.11: cerrados a propósito.
			}
			if ( $blocked ) {
				$this->add( 'ai_bots', 'geo', 'warn', 'medio', __( 'robots.txt bloquea bots de IA', 'optimizador-pro' ),
					/* translators: %s: list */
					sprintf( __( 'Bloqueados: %s. El sitio no podrá aparecer citado en esas herramientas.', 'optimizador-pro' ), implode( ', ', $blocked ) ),
					__( 'Si querés visibilidad en ChatGPT, Claude o Perplexity, permití esos bots (la plantilla recomendada lo hace).', 'optimizador-pro' ), OPRO_Settings::root_file_exists( 'robots.txt' ) ? '' : 'robots_txt' );
			} else {
				$this->add( 'ai_bots', 'geo', 'ok', 'bajo', __( 'Los bots de IA pueden leer el sitio', 'optimizador-pro' ) );
			}
		}

		if ( ! $html_ok ) {
			return;
		}

		$types   = array_map( 'strtolower', $a['jsonld_types'] );
		$org     = array_intersect( $types, array( 'organization', 'localbusiness', 'professionalservice', 'corporation', 'store', 'restaurant', 'medicalbusiness', 'legalservice', 'realestateagent', 'onlinebusiness' ) );
		if ( empty( $a['jsonld'] ) ) {
			$this->add( 'schema_org', 'geo', 'fail', 'alto', __( 'Sin datos estructurados (schema)', 'optimizador-pro' ),
				__( 'Sin schema, Google y la IA tienen que adivinar quién es la empresa, qué hace y dónde está.', 'optimizador-pro' ),
				__( 'Completá los datos de la empresa en "SEO y GEO" y activá "Publicar schema de empresa".', 'optimizador-pro' ), 'schema' );
		} elseif ( empty( $org ) ) {
			$this->add( 'schema_org', 'geo', 'warn', 'medio', __( 'Falta el schema de la empresa', 'optimizador-pro' ),
				/* translators: %s: types */
				sprintf( __( 'Tipos encontrados: %s. Falta Organization o LocalBusiness.', 'optimizador-pro' ), implode( ', ', $a['jsonld_types'] ) ),
				__( 'Completá los datos de la empresa en "SEO y GEO" y activá "Publicar schema de empresa".', 'optimizador-pro' ), 'schema' );
		} else {
			/* translators: %s: types */
			$this->add( 'schema_org', 'geo', 'ok', 'bajo', __( 'Schema de empresa presente', 'optimizador-pro' ), sprintf( __( 'Tipos: %s.', 'optimizador-pro' ), implode( ', ', $a['jsonld_types'] ) ) );
		}

		if ( ! in_array( 'faqpage', $types, true ) ) {
			$this->add( 'faq', 'geo', 'info', 'bajo', __( 'Sin preguntas frecuentes estructuradas', 'optimizador-pro' ),
				__( 'Las preguntas frecuentes con respuestas cortas son el formato que más citan los buscadores con IA.', 'optimizador-pro' ),
				__( 'Agregá una sección de preguntas frecuentes en las páginas de servicio (Rank Math agrega el schema FAQPage con su bloque de FAQ).', 'optimizador-pro' ) );
		}
	}

	/**
	 * Analítica.
	 *
	 * @param array $a Análisis.
	 */
	private function check_analytics( $a ) {
		$gtm  = $a['gtm_ids'];
		$ga4  = $a['ga4_ids'];
		$kit  = $this->plugin_active( 'google-site-kit' );

		if ( empty( $gtm ) && empty( $ga4 ) ) {
			$this->add( 'analytics', 'analitica', 'warn', 'alto', __( 'No se detectó Google Analytics ni Tag Manager', 'optimizador-pro' ),
				__( 'Sin medición no se puede saber de dónde vienen las visitas ni qué convierte. (Si cargás la analítica con un banner de cookies, puede no detectarse.)', 'optimizador-pro' ),
				__( 'Creá un contenedor de GTM, cargalo desde la pestaña "SEO y GEO" y configurá GA4 dentro de GTM.', 'optimizador-pro' ) );
			return;
		}

		if ( $a['gtm_loads'] > 1 || count( $gtm ) > 1 ) {
			$this->add( 'gtm_dupe', 'analitica', 'fail', 'alto', __( 'Google Tag Manager cargado más de una vez', 'optimizador-pro' ),
				/* translators: 1: loads, 2: ids */
				sprintf( __( '%1$d cargas de gtm.js (IDs: %2$s). Duplica eventos y peso.', 'optimizador-pro' ), max( $a['gtm_loads'], count( $gtm ) ), implode( ', ', $gtm ) ),
				__( 'Dejá una sola inserción de GTM (revisá WPCode, Site Kit, el tema y otros plugins).', 'optimizador-pro' ) );
		}

		if ( $gtm && $a['gtag_loads'] > 0 ) {
			$this->add( 'ga_dupe', 'analitica', 'warn', 'alto', __( 'GA4 cargado directo y además GTM', 'optimizador-pro' ),
				/* translators: 1: ga4, 2: gtm */
				sprintf( __( 'gtag.js (%1$s) se carga directo y también hay GTM (%2$s). Si GTM también tiene GA4, las visitas se cuentan doble.', 'optimizador-pro' ), implode( ', ', $ga4 ), implode( ', ', $gtm ) ),
				__( 'Centralizá todo en GTM: creá (o verificá) la etiqueta de Google/GA4 en GTM y eliminá el gtag directo del sitio (WPCode, Site Kit o el header).', 'optimizador-pro' ) );
		} elseif ( $gtm ) {
			/* translators: %s: ids */
			$this->add( 'analytics', 'analitica', 'ok', 'bajo', __( 'Google Tag Manager detectado', 'optimizador-pro' ), sprintf( __( 'IDs: %s.', 'optimizador-pro' ), implode( ', ', $gtm ) ) );
		} else {
			$this->add( 'analytics', 'analitica', 'info', 'bajo', __( 'GA4 cargado sin Tag Manager', 'optimizador-pro' ),
				/* translators: %s: ids */
				sprintf( __( 'IDs: %s. Funciona, pero cada nuevo píxel o evento requiere tocar el código.', 'optimizador-pro' ), implode( ', ', $ga4 ) ),
				__( 'Recomendado: pasar a GTM para centralizar GA4, Ads, Meta y Clarity.', 'optimizador-pro' ) );
		}

		if ( $kit && $gtm ) {
			$this->add( 'sitekit', 'analitica', 'info', 'bajo', __( 'Site Kit activo junto a GTM', 'optimizador-pro' ),
				__( 'Revisá que Site Kit no inserte también el código de Analytics o de Tag Manager.', 'optimizador-pro' ),
				__( 'Site Kit → Ajustes → Analytics/Tag Manager: desactivá "Colocar código" si GTM ya está en el sitio.', 'optimizador-pro' ) );
		}

		$others = array();
		if ( $a['clarity'] ) {
			$others[] = 'Microsoft Clarity';
		}
		if ( $a['meta_pixel'] ) {
			$others[] = 'Meta Pixel';
		}
		if ( $a['hotjar'] ) {
			$others[] = 'Hotjar';
		}
		if ( $a['ads_ids'] ) {
			$others[] = 'Google Ads (' . implode( ', ', $a['ads_ids'] ) . ')';
		}
		if ( $others ) {
			$this->add( 'pixels', 'analitica', 'info', 'bajo', __( 'Otros píxeles de seguimiento', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Detectados: %s.', 'optimizador-pro' ), implode( ', ', $others ) ),
				__( 'Si no están dentro de GTM, pasalos a GTM para tener un solo punto de control y poder retrasarlos.', 'optimizador-pro' ) );
		}

		$this->add( 'events', 'analitica', 'info', 'bajo', __( 'Revisá los eventos de conversión', 'optimizador-pro' ),
			__( 'Este análisis no puede ver la configuración de GA4.', 'optimizador-pro' ),
			__( 'En GTM/GA4, configurá como eventos clave: envío de formulario, clic en WhatsApp, clic en teléfono y clic en email. Vinculá GA4 con Search Console.', 'optimizador-pro' ) );
	}

	/**
	 * Estado del módulo de seguridad (escaneo, integridad, monitor y blindaje).
	 */
	private function check_security_module() {
		$st  = OPRO_Security::state();
		$tab = __( 'Pestaña Seguridad del plugin.', 'optimizador-pro' );

		if ( empty( $st['scan_time'] ) ) {
			$this->add( 'sec_scan', 'seguridad', 'warn', 'alto', __( 'Nunca se escaneó el sitio en busca de malware', 'optimizador-pro' ),
				__( 'El escáner busca puertas traseras, PHP en uploads, código ofuscado y archivos que reinfectan el sitio.', 'optimizador-pro' ),
				__( 'Seguridad → Escanear archivos. Si tenés varios sitios en la misma cuenta del hosting, marcá "incluir los otros sitios de la cuenta".', 'optimizador-pro' ) );
		} elseif ( ! empty( $st['scan_serious'] ) ) {
			$this->add( 'sec_scan', 'seguridad', 'fail', 'critico', __( 'El escáner encontró archivos sospechosos', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( '%d archivos con señales graves de código malicioso en el último escaneo.', 'optimizador-pro' ), (int) $st['scan_serious'] ),
				__( 'Revisalos en Seguridad → Escáner. Poné en cuarentena los que no reconozcas, cambiá todas las contraseñas (cPanel, FTP, base de datos, administradores) y limpiá a la vez todos los sitios de la misma cuenta.', 'optimizador-pro' ) );
		} elseif ( time() - (int) $st['scan_time'] > 14 * DAY_IN_SECONDS ) {
			$this->add( 'sec_scan', 'seguridad', 'info', 'bajo', __( 'El último escaneo de malware tiene más de 14 días', 'optimizador-pro' ), '', $tab );
		} else {
			$this->add( 'sec_scan', 'seguridad', 'ok', 'bajo', __( 'Escaneo de malware reciente sin hallazgos graves', 'optimizador-pro' ) );
		}

		if ( empty( $st['core_time'] ) ) {
			$this->add( 'sec_integrity', 'seguridad', 'warn', 'medio', __( 'Integridad de WordPress sin verificar', 'optimizador-pro' ),
				__( 'Compara cada archivo del núcleo con el original de WordPress.org y lista archivos y carpetas desconocidos en la raíz.', 'optimizador-pro' ),
				__( 'Seguridad → Verificar integridad.', 'optimizador-pro' ) );
		} elseif ( ! empty( $st['core_issues'] ) ) {
			$this->add( 'sec_integrity', 'seguridad', 'fail', 'alto', __( 'Archivos del núcleo modificados o desconocidos', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( '%d archivos modificados o que no pertenecen a WordPress en las carpetas del núcleo o en la raíz.', 'optimizador-pro' ), (int) $st['core_issues'] ),
				__( 'Revisalos en Seguridad → Integridad. Para el núcleo: Escritorio → Actualizaciones → "Reinstalar la versión" (no toca tu contenido).', 'optimizador-pro' ) );
		}

		$mon = OPRO_Monitor::config();
		if ( empty( $mon['enabled'] ) ) {
			$this->add( 'sec_monitor', 'seguridad', 'warn', 'medio', __( 'Monitor de cambios desactivado', 'optimizador-pro' ),
				__( 'Sin monitor, si aparecen carpetas o archivos nuevos no te enterás hasta verlos a mano, y se pierde la hora exacta para encontrar al culpable.', 'optimizador-pro' ),
				__( 'Seguridad → Monitor de cambios → activar con tu email.', 'optimizador-pro' ) );
		}

		if ( OPRO_Hardening::supported() ) {
			$pending = array();
			foreach ( OPRO_Hardening::status() as $h ) {
				if ( 'pending' === $h['status'] ) {
					$pending[] = $h['label'];
				}
			}
			if ( $pending ) {
				$this->add( 'sec_harden', 'seguridad', 'warn', in_array( __( 'Bloquear la ejecución de PHP en uploads', 'optimizador-pro' ), $pending, true ) ? 'alto' : 'medio', __( 'Medidas de blindaje pendientes', 'optimizador-pro' ),
					/* translators: %s: list */
					sprintf( __( 'Pendientes: %s.', 'optimizador-pro' ), implode( ', ', $pending ) ),
					__( 'Seguridad → Blindaje: se aplican con un clic, se verifican solas y se pueden deshacer.', 'optimizador-pro' ) );
			}
		}
	}

	/**
	 * Seguridad básica.
	 */
	private function check_security() {
		$this->check_security_module();
		if ( 0 !== strpos( home_url(), 'https://' ) ) {
			$this->add( 'ssl', 'seguridad', 'fail', 'critico', __( 'El sitio no usa HTTPS', 'optimizador-pro' ), '', __( 'Activá el certificado SSL gratuito en el hosting y cambiá las URLs en Ajustes → Generales.', 'optimizador-pro' ) );
		} else {
			$this->add( 'ssl', 'seguridad', 'ok', 'bajo', __( 'HTTPS activo', 'optimizador-pro' ) );
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ) {
			$this->add( 'debug', 'seguridad', 'fail', 'alto', __( 'Los errores de PHP se muestran en pantalla', 'optimizador-pro' ),
				__( 'WP_DEBUG está activo y muestra errores a los visitantes (revela rutas y versiones).', 'optimizador-pro' ),
				__( 'En wp-config.php: define( \'WP_DEBUG\', false ); o define( \'WP_DEBUG_DISPLAY\', false );', 'optimizador-pro' ) );
		}

		if ( ! ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) ) {
			$this->add( 'file_edit', 'seguridad', 'warn', 'medio', __( 'Editor de archivos del panel habilitado', 'optimizador-pro' ),
				__( 'Si alguien obtiene una contraseña de administrador, puede inyectar código desde el panel.', 'optimizador-pro' ),
				__( 'Activá "Desactivar el editor de archivos del panel".', 'optimizador-pro' ), 'disallow_file_edit' );
		}

		if ( apply_filters( 'xmlrpc_enabled', true ) && ! OPRO_Settings::on( 'disable_xmlrpc' ) && ! $this->plugin_active( 'jetpack' ) ) {
			$this->add( 'xmlrpc', 'seguridad', 'warn', 'medio', __( 'XML-RPC habilitado', 'optimizador-pro' ),
				__( 'xmlrpc.php es un blanco frecuente de ataques de fuerza bruta.', 'optimizador-pro' ),
				__( 'Activá "Desactivar XML-RPC" (salvo que uses Jetpack o la app móvil antigua).', 'optimizador-pro' ), 'disable_xmlrpc' );
		}

		if ( username_exists( 'admin' ) ) {
			$this->add( 'admin_user', 'seguridad', 'warn', 'medio', __( 'Existe el usuario "admin"', 'optimizador-pro' ),
				__( 'Es el primer nombre que prueban los ataques automáticos.', 'optimizador-pro' ),
				__( 'Creá un administrador nuevo con otro nombre, iniciá sesión con él y eliminá "admin" (atribuyendo su contenido al nuevo usuario).', 'optimizador-pro' ) );
		}

		if ( ! OPRO_Settings::on( 'block_user_enum' ) ) {
			$this->add( 'user_enum', 'seguridad', 'warn', 'bajo', __( 'Se pueden descubrir los nombres de usuario', 'optimizador-pro' ),
				__( '/?author=1 y la API /wp-json/wp/v2/users revelan los nombres de usuario a cualquier visitante.', 'optimizador-pro' ),
				__( 'Activá "Bloquear la enumeración de usuarios".', 'optimizador-pro' ), 'block_user_enum' );
		}

		if ( ! OPRO_Settings::on( 'remove_generator' ) && has_action( 'wp_head', 'wp_generator' ) ) {
			$this->add( 'generator', 'seguridad', 'info', 'bajo', __( 'La versión de WordPress es visible', 'optimizador-pro' ),
				'', __( 'Activá "Ocultar la versión de WordPress".', 'optimizador-pro' ), 'remove_generator' );
		}

		$plugin_updates = get_site_transient( 'update_plugins' );
		$count          = ( is_object( $plugin_updates ) && ! empty( $plugin_updates->response ) ) ? count( $plugin_updates->response ) : 0;
		$core           = get_site_transient( 'update_core' );
		$core_pending   = false;
		if ( is_object( $core ) && ! empty( $core->updates ) ) {
			foreach ( $core->updates as $u ) {
				if ( isset( $u->response ) && 'upgrade' === $u->response ) {
					$core_pending = true;
				}
			}
		}
		if ( $count > 0 || $core_pending ) {
			$this->add( 'updates', 'seguridad', $count > 5 || $core_pending ? 'fail' : 'warn', 'alto', __( 'Actualizaciones pendientes', 'optimizador-pro' ),
				/* translators: %d: count */
				sprintf( __( '%d plugins por actualizar.', 'optimizador-pro' ), $count ) . ( $core_pending ? ' ' . __( 'También hay una versión nueva de WordPress.', 'optimizador-pro' ) : '' ),
				__( 'Hacé un backup y actualizá desde Escritorio → Actualizaciones. Probá el sitio después.', 'optimizador-pro' ) );
		} else {
			$this->add( 'updates', 'seguridad', 'ok', 'bajo', __( 'Todo actualizado', 'optimizador-pro' ) );
		}

		$security_plugins = array( 'wordfence', 'better-wp-security', 'sucuri-scanner', 'all-in-one-wp-security-and-firewall', 'limit-login-attempts-reloaded', 'loginizer', 'wps-hide-login', 'solid-security' );
		$has_sec          = false;
		foreach ( $security_plugins as $dir ) {
			if ( $this->plugin_active( $dir ) ) {
				$has_sec = true;
			}
		}
		if ( class_exists( 'OPRO_Login' ) && OPRO_Login::config()['limit'] ) {
			$has_sec = true; // La protección propia del plugin (v2.5: antes no se tenía en cuenta).
		}
		if ( ! $has_sec ) {
			$this->add( 'login_protection', 'seguridad', 'fail', 'alto', __( 'Sin límite de intentos en el ingreso', 'optimizador-pro' ),
				__( 'Cualquiera puede probar contraseñas sin parar en wp-login.php y XML-RPC.', 'optimizador-pro' ),
				__( 'Activá "Limitar los intentos de ingreso" en Seguridad → Protección del ingreso (o aprobalo en Arreglar todo). Usá contraseñas únicas y la verificación en dos pasos para los administradores.', 'optimizador-pro' ) );
		}
	}

	/**
	 * ¿La URL parece un logo o el ícono del sitio (nunca es la imagen principal)?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private function is_logo_like( $url ) {
		$icon = function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url() : '';
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( $icon && basename( (string) wp_parse_url( $icon, PHP_URL_PATH ) ) === basename( $path ) ) {
			return true;
		}
		return (bool) preg_match( '/logo|favicon|icon|cropped-|avatar|\.svg$/i', basename( $path ) );
	}

	/**
	 * Fondo (imagen o respaldo del video) del primer contenedor de Elementor que no sea el encabezado.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function elementor_hero_bg( $html ) {
		// Sacar encabezado (plantilla de Elementor Pro / Astra) para no tomar su fondo.
		$body = preg_replace( '#<header\b.*?</header>#is', '', $html );
		if ( ! preg_match_all( '#<(?:div|section)\b[^>]*class="[^"]*\belementor-element-([a-z0-9]{6,8})\b[^"]*\b(?:e-parent|elementor-top-section)\b[^"]*"[^>]*>#i', $body, $m ) ) {
			return '';
		}
		$css = '';
		if ( preg_match_all( '#<style[^>]*>(.*?)</style>#is', $html, $st ) ) {
			$css = implode( "\n", $st[1] );
		}
		// CSS de Elementor guardado en archivos (método de impresión "externo"): se lee del disco.
		$up = wp_upload_dir( null, false );
		if ( preg_match_all( '#/elementor/css/(post-\d+\.css)#', $html, $files ) ) {
			foreach ( array_slice( array_unique( $files[1] ), 0, 6 ) as $f ) {
				$path = trailingslashit( $up['basedir'] ) . 'elementor/css/' . $f;
				if ( is_readable( $path ) && filesize( $path ) < 2 * MB_IN_BYTES ) {
					$css .= "\n" . (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				}
			}
		}
		foreach ( array_slice( $m[1], 0, 3 ) as $id ) {
			if ( preg_match_all( '#\.elementor-element-' . preg_quote( $id, '#' ) . '(?![a-z0-9-])[^{]*\{[^}]*background-image:\s*url\(\s*["\']?([^"\')]+)#i', $css, $bg ) ) {
				foreach ( $bg[1] as $u ) {
					$u = html_entity_decode( trim( $u ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 );
					if ( preg_match( '#\.(jpe?g|png|webp|avif)(\?|$)#i', $u ) && ! $this->is_logo_like( $u ) ) {
						return esc_url_raw( 0 === strpos( $u, '//' ) ? 'https:' . $u : $u );
					}
				}
			}
		}
		return '';
	}

	/**
	 * La imagen precargada como principal ¿es la correcta?
	 *
	 * @param string $guess Imagen principal detectada.
	 */
	private function check_lcp_setting( $guess ) {
		$cur = (string) OPRO_Settings::get( 'lcp_home_url', '' );
		if ( ! OPRO_Settings::on( 'lcp_preload' ) || '' === $cur ) {
			return;
		}
		$bad   = $this->is_logo_like( $cur );
		$other = $guess && basename( (string) wp_parse_url( $guess, PHP_URL_PATH ) ) !== basename( (string) wp_parse_url( $cur, PHP_URL_PATH ) );
		if ( $bad || $other ) {
			$this->add( 'lcp_wrong', 'rendimiento', 'fail', 'alto', __( 'Se está precargando una imagen equivocada', 'optimizador-pro' ),
				/* translators: 1: current, 2: guess */
				sprintf( __( 'Se precarga %1$s, pero la imagen principal de la home parece ser %2$s. Precargar la equivocada le quita velocidad a la correcta.', 'optimizador-pro' ), basename( (string) wp_parse_url( $cur, PHP_URL_PATH ) ), $guess ? basename( (string) wp_parse_url( $guess, PHP_URL_PATH ) ) : __( '(no detectada)', 'optimizador-pro' ) ),
				$guess ? __( 'Con "Aplicar automáticamente" se cambia a la detectada. Revisá en SEO y GEO → Imagen principal que sea la del hero.', 'optimizador-pro' ) : __( 'Cargá la URL correcta en SEO y GEO → Imagen principal (LCP).', 'optimizador-pro' ) );
		}
	}

	/**
	 * Recursos rotos o que se cargan desde la dirección vieja del sitio (migraciones).
	 *
	 * @param string $html HTML.
	 */
	private function check_broken_assets( $html ) {
		$fonts = OPRO_Autofix::elementor_fonts_broken( $html );
		if ( $fonts ) {
			$this->add( 'el_fonts_broken', 'rendimiento', 'fail', 'alto', __( 'Fuentes de Elementor con la dirección vieja del sitio', 'optimizador-pro' ),
				/* translators: %s: example */
				sprintf( __( 'Elementor sirve sus fuentes locales desde una ruta que ya no existe (por ejemplo %s): el navegador recibe un error y muestra otra fuente hasta cargar la de Google. Pasa después de mover el sitio de carpeta o de dominio.', 'optimizador-pro' ), $fonts[0] ),
				__( 'Con "Aplicar automáticamente" Elementor vuelve a generar las fuentes con la dirección actual.', 'optimizador-pro' ) );
		}
		$old = OPRO_Autofix::old_url_prefixes( $html );
		if ( $old ) {
			$parts = array();
			foreach ( $old as $o ) {
				/* translators: 1: url, 2: count */
				$parts[] = sprintf( __( '%1$s (%2$d)', 'optimizador-pro' ), $o['prefix'], $o['count'] );
			}
			$this->add( 'old_urls', 'rendimiento', 'warn', 'alto', __( 'Imágenes y videos que se cargan desde la dirección vieja del sitio', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Se encontraron recursos de: %s. Si esa dirección se da de baja, se rompen; mientras tanto suman conexiones y redirecciones.', 'optimizador-pro' ), implode( ' · ', $parts ) ),
				__( 'Con "Reemplazar URL vieja" se usa la herramienta de Elementor para cambiarlas por la dirección actual (solo si los archivos existen en este sitio). Hacé un backup antes: no se puede deshacer.', 'optimizador-pro' ) );
		}
	}

	/**
	 * URL absoluta.
	 *
	 * @param string $u URL.
	 * @return string
	 */
	private function abs_url( $u ) {
		$u = html_entity_decode( trim( (string) $u ), ENT_QUOTES, 'UTF-8' );
		if ( 0 === strpos( $u, '//' ) ) {
			return ( is_ssl() ? 'https:' : 'http:' ) . $u;
		}
		if ( 0 === strpos( $u, '/' ) ) {
			return untrailingslashit( home_url() ) . $u;
		}
		return $u;
	}

	/**
	 * Recursos propios rotos (iframes, scripts, CSS, imágenes) y videos pesados.
	 *
	 * @param array $a Análisis.
	 */
	private function check_resources( $a ) {
		$order  = array( 'iframe' => 0, 'script' => 1, 'link' => 2, 'source' => 3, 'video' => 3, 'img' => 4 );
		$list   = (array) ( isset( $a['resources'] ) ? $a['resources'] : array() );
		usort(
			$list,
			function ( $x, $y ) use ( $order ) {
				return ( isset( $order[ $x['tag'] ] ) ? $order[ $x['tag'] ] : 9 ) - ( isset( $order[ $y['tag'] ] ) ? $order[ $y['tag'] ] : 9 );
			}
		);
		$broken = array();
		$n      = 0;
		foreach ( $list as $r ) {
			$u = $this->abs_url( $r['url'] );
			if ( ! $this->is_own_url( $u ) || $n >= 35 ) {
				continue;
			}
			$n++;
			$res = $this->http( $u, 'HEAD', true );
			if ( $res['ok'] && in_array( $res['code'], array( 403, 405, 501 ), true ) ) {
				$res = $this->http( $u, 'GET', true );
			}
			if ( $res['ok'] && $res['code'] >= 400 ) {
				$names    = array( 'iframe' => 'iframe', 'script' => 'script', 'link' => 'CSS', 'img' => __( 'imagen', 'optimizador-pro' ), 'source' => 'video', 'video' => 'video' );
				$broken[] = ( isset( $names[ $r['tag'] ] ) ? $names[ $r['tag'] ] : $r['tag'] ) . ' ' . preg_replace( '#^https?://[^/]+#', '', $u ) . ' (' . $res['code'] . ( $r['el'] ? ', ' . sprintf( /* translators: %s: element */ __( 'elemento %s', 'optimizador-pro' ), $r['el'] ) : '' ) . ')';
			}
		}
		if ( $broken ) {
			$iframe = (bool) preg_grep( '/^iframe /', $broken );
			$this->add( 'broken_resources', 'rendimiento', 'fail', $iframe ? 'alto' : 'medio', __( 'Recursos que dan error (rotos)', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'La home pide archivos que no existen: %s.', 'optimizador-pro' ), implode( ' · ', array_slice( $broken, 0, 6 ) ) ) . ( $iframe ? ' ' . __( 'Un iframe roto es lo peor: adentro se carga la página 404 completa del sitio, con todos sus scripts, en cada visita (aunque el widget esté oculto).', 'optimizador-pro' ) : '' ),
				__( 'En Elementor buscá el elemento con ese ID (Navegador, o Optimizador Pro → Asistente → Buscador de código) y corregí la dirección o borralo.', 'optimizador-pro' ) );
		}
		// Videos pesados.
		$heavy = array();
		foreach ( (array) ( isset( $a['videos'] ) ? $a['videos'] : array() ) as $v ) {
			$u = $this->abs_url( $v['url'] );
			if ( ! $this->is_own_url( $u ) ) {
				continue;
			}
			$res = $this->http( $u, 'HEAD', true );
			$len = $res['ok'] && isset( $res['headers']['content-length'] ) ? (int) $res['headers']['content-length'] : 0;
			if ( $len > 3 * MB_IN_BYTES || ( $v['autoplay'] && ! $v['poster'] && $len > MB_IN_BYTES ) ) {
				$heavy[] = basename( (string) wp_parse_url( $u, PHP_URL_PATH ) ) . ' (' . size_format( $len, 1 ) . ( $v['autoplay'] ? ', ' . __( 'se reproduce solo', 'optimizador-pro' ) : '' ) . ( $v['poster'] ? '' : ', ' . __( 'sin imagen de portada', 'optimizador-pro' ) ) . ')';
			}
		}
		if ( $heavy ) {
			$this->add( 'heavy_video', 'rendimiento', 'fail', 'alto', __( 'Video pesado en la home', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( '%s. Un video de fondo debería pesar menos de 2–3 MB: es casi siempre lo que más pesa de la página.', 'optimizador-pro' ), implode( ' · ', $heavy ) ),
				__( 'Comprimilo a 720p, sin audio y en H.264 (con HandBrake gratis: preset "Fast 720p30", calidad RF 28–30, sin pista de audio). En Elementor cargá una imagen de portada / respaldo y desactivá "Reproducir en móvil".', 'optimizador-pro' ) );
		}
	}

	/**
	 * Medición: Tag Manager vacío, Analytics apagado o duplicado.
	 */
	private function check_protection( $fetch ) {
		$tab = __( 'Optimizador Pro → Protección', 'optimizador-pro' );
		if ( class_exists( 'OPRO_Firewall' ) ) {
			$fw = OPRO_Firewall::config();
			if ( 'block' !== $fw['mode'] ) {
				$this->add( 'firewall', 'seguridad', 'warn', 'medio', __( 'Firewall sin bloquear ataques', 'optimizador-pro' ),
					__( 'Los intentos de inyección SQL, XSS y los escáneres llegan directo a WordPress y a los plugins.', 'optimizador-pro' ),
					$tab . ' → ' . __( 'Firewall: empezá en "Solo registrar" y después pasalo a "Bloquear".', 'optimizador-pro' ) );
			} else {
				$this->add( 'firewall', 'seguridad', 'ok', 'bajo', __( 'Firewall bloqueando ataques', 'optimizador-pro' ) );
			}
		}
		if ( ! empty( $fetch['ok'] ) && ! empty( $fetch['headers'] ) && is_array( $fetch['headers'] ) ) {
			$h = array_change_key_case( $fetch['headers'], CASE_LOWER );
			$miss = array();
			foreach ( array( 'x-content-type-options', 'x-frame-options', 'referrer-policy' ) as $k ) {
				if ( empty( $h[ $k ] ) && ! ( 'x-frame-options' === $k && ! empty( $h['content-security-policy'] ) && false !== stripos( (string) $h['content-security-policy'], 'frame-ancestors' ) ) ) {
					$miss[] = $k;
				}
			}
			if ( $miss ) {
				$this->add( 'sec_headers', 'seguridad', 'warn', 'medio', __( 'Faltan encabezados de seguridad', 'optimizador-pro' ),
					/* translators: %s: headers */
					sprintf( __( 'El sitio no envía: %s. Sin ellos es más fácil meterlo en un marco invisible (clickjacking) o explotar un XSS.', 'optimizador-pro' ), implode( ', ', $miss ) ),
					$tab . ' → ' . __( 'Encabezados de seguridad → Activar.', 'optimizador-pro' ) );
			} else {
				$this->add( 'sec_headers', 'seguridad', 'ok', 'bajo', __( 'Encabezados de seguridad presentes', 'optimizador-pro' ) );
			}
		}
		if ( class_exists( 'OPRO_Guard' ) ) {
			$vu = OPRO_Guard::vulns();
			if ( ! $vu ) {
				$this->add( 'vulns', 'seguridad', 'warn', 'alto', __( 'Nunca se revisaron vulnerabilidades conocidas', 'optimizador-pro' ),
					__( 'Un plugin con una falla conocida es la entrada número uno del malware.', 'optimizador-pro' ),
					$tab . ' → ' . __( 'Vulnerabilidades conocidas → Revisar ahora.', 'optimizador-pro' ) );
			} else {
				$n = 0;
				$names = array();
				foreach ( $vu['items'] as $it ) {
					$n      += count( $it['vulns'] );
					$names[] = $it['name'];
				}
				if ( $n ) {
					$this->add( 'vulns', 'seguridad', 'fail', 'critico', __( 'Hay plugins o temas con vulnerabilidades conocidas', 'optimizador-pro' ),
						/* translators: 1: n, 2: list */
						sprintf( __( '%1$d fallas en: %2$s.', 'optimizador-pro' ), $n, implode( ', ', array_slice( $names, 0, 6 ) ) ),
						$tab . ' → ' . __( 'Vulnerabilidades conocidas: actualizá o borrá lo que se indica.', 'optimizador-pro' ) );
				} elseif ( $vu['errors'] < $vu['total'] ) {
					$this->add( 'vulns', 'seguridad', 'ok', 'bajo', __( 'Sin vulnerabilidades conocidas', 'optimizador-pro' ) );
				}
			}
		}
		if ( class_exists( 'OPRO_Backup' ) ) {
			$c = OPRO_Backup::config();
			$l = OPRO_Backup::all();
			if ( ! $c['db_daily'] && ! $c['files_weekly'] && ( ! $l || $l[0]['time'] < time() - 30 * DAY_IN_SECONDS ) && ! $this->other_backup_plugin() ) {
				$this->add( 'backups', 'seguridad', 'warn', 'alto', __( 'Sin copias de seguridad automáticas', 'optimizador-pro' ),
					__( 'Ante un ransomware, un hackeo o un error, sin copia no hay forma de volver atrás.', 'optimizador-pro' ),
					$tab . ' → ' . __( 'Copias de seguridad: activá la diaria y la semanal.', 'optimizador-pro' ) );
			} elseif ( $c['db_daily'] || $c['files_weekly'] ) {
				$this->add( 'backups', 'seguridad', 'ok', 'bajo', __( 'Copias de seguridad automáticas activas', 'optimizador-pro' ) );
			}
		}
	}

	/**
	 * Direcciones de otro dominio o por http.
	 */
	private function check_foreign_urls() {
		if ( ! class_exists( 'OPRO_Assist' ) ) {
			return;
		}
		try {
			$fu = OPRO_Assist::foreign_urls();
		} catch ( \Throwable $e ) {
			return;
		}
		if ( $fu ) {
			$this->add( 'foreign_urls', 'rendimiento', 'fail', 'alto', __( 'Se cargan archivos desde otro dominio o por http', 'optimizador-pro' ),
				/* translators: %s: list */
				sprintf( __( 'Direcciones viejas: %s. Suele pasar después de mudar el sitio desde un dominio de pruebas: más lento, contenido mixto y riesgo de que se rompa el diseño.', 'optimizador-pro' ), implode( ', ', array_slice( array_keys( $fu ), 0, 3 ) ) ),
				__( 'Optimizador Pro → Asistente → Direcciones de otro dominio → "Reemplazar por la actual".', 'optimizador-pro' ) );
		}
	}

	/**
	 * ¿Hay otro plugin de copias activo?
	 *
	 * @return bool
	 */
	private function other_backup_plugin() {
		foreach ( (array) get_option( 'active_plugins', array() ) as $p ) {
			if ( preg_match( '#^(updraftplus|backwpup|duplicator|all-in-one-wp-migration|wpvivid|backup|jetpack|blogvault|backuply|xcloner)#i', $p ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Medición.
	 */
	private function check_measurement() {
		if ( ! class_exists( 'OPRO_Assist' ) ) {
			return;
		}
		$issues = OPRO_Assist::analytics_issues();
		if ( $issues ) {
			$this->add( 'measurement', 'analitica', 'fail', 'alto', __( 'La medición tiene un problema', 'optimizador-pro' ),
				implode( ' ', wp_list_pluck( $issues, 'text' ) ),
				__( 'Optimizador Pro → Asistente → Analítica: elegí "Analytics directo" o "Todo desde Tag Manager" y se acomoda solo.', 'optimizador-pro' ) );
		}
	}

	/**
	 * Intenta adivinar la imagen LCP de la home.
	 *
	 * @param array  $a    Análisis.
	 * @param string $html HTML.
	 * @return string URL o vacío.
	 */
	private function guess_lcp( $a, $html ) {
		// 0) Fondo del primer bloque grande (hero) de Elementor, salteando el encabezado.
		$hero = $this->elementor_hero_bg( $html );
		if ( $hero ) {
			return $hero;
		}
		// 1) Fondo de Elementor en el CSS de la página de inicio.
		if ( preg_match_all( '#(https?:)?//[^"\'\s>]+/elementor/css/post-(\d+)\.css[^"\'\s>]*#', $html, $m ) ) {
			$front = (int) get_option( 'page_on_front' );
			$cands = array();
			foreach ( $m[0] as $i => $url ) {
				$id = (int) $m[2][ $i ];
				if ( $front && $id === $front ) {
					array_unshift( $cands, $url );
				} else {
					$cands[] = $url;
				}
			}
			foreach ( array_slice( array_unique( $cands ), 0, 2 ) as $css_url ) {
				$css_url = html_entity_decode( 0 === strpos( $css_url, '//' ) ? 'https:' . $css_url : $css_url, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 );
				if ( ! $this->is_own_url( $css_url ) ) {
					continue;
				}
				$res = $this->http( $css_url, 'GET', true );
				if ( $res['ok'] && 200 === $res['code'] && preg_match( '#background-image:\s*url\(\s*["\']?([^"\')]+\.(?:jpe?g|png|webp|avif))#i', $res['body'], $bg ) ) {
					return esc_url_raw( $bg[1] );
				}
			}
		}
		// 2) Estilos inline con background-image.
		$html = html_entity_decode( $html, ENT_QUOTES, 'UTF-8' );
		if ( preg_match( '#background-image:\s*url\(\s*["\']?(https?://[^"\')]+\.(?:jpe?g|png|webp|avif))#i', $html, $bg ) ) {
			return esc_url_raw( html_entity_decode( $bg[1], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) );
		}
		// 3) Primera imagen grande que no sea logo.
		if ( preg_match_all( '#<img[^>]+src=["\'](https?://[^"\']+\.(?:jpe?g|png|webp|avif))["\'][^>]*>#i', $html, $imgs ) ) {
			foreach ( $imgs[0] as $i => $tag ) {
				if ( preg_match( '/logo|icon|arrow|avatar|cropped-/i', $tag ) ) {
					continue;
				}
				return esc_url_raw( $imgs[1][ $i ] );
			}
		}
		return '';
	}

	/**
	 * Hallazgos ordenados por gravedad.
	 *
	 * @return array
	 */
	private function sorted_checks() {
		$status_rank = array( 'fail' => 0, 'warn' => 1, 'info' => 2, 'ok' => 3 );
		$sev_rank    = array( 'critico' => 0, 'alto' => 1, 'medio' => 2, 'bajo' => 3 );
		$checks      = $this->checks;
		usort(
			$checks,
			function ( $x, $y ) use ( $status_rank, $sev_rank ) {
				$a = $status_rank[ $x['status'] ] * 10 + $sev_rank[ $x['sev'] ];
				$b = $status_rank[ $y['status'] ] * 10 + $sev_rank[ $y['sev'] ];
				return $a - $b;
			}
		);
		return $checks;
	}

	/**
	 * Puntaje 0–100 por categoría.
	 *
	 * @return array
	 */
	private function scores() {
		$weights   = array( 'critico' => 30, 'alto' => 15, 'medio' => 8, 'bajo' => 3 );
		$penalties = array_fill_keys( array_keys( self::categories() ), 0 );
		foreach ( $this->checks as $c ) {
			if ( ! isset( $penalties[ $c['cat'] ] ) ) {
				continue;
			}
			if ( 'fail' === $c['status'] ) {
				$penalties[ $c['cat'] ] += $weights[ $c['sev'] ];
			} elseif ( 'warn' === $c['status'] ) {
				$penalties[ $c['cat'] ] += (int) ceil( $weights[ $c['sev'] ] / 2 );
			}
		}
		// Curva decreciente: cada problema resta, pero el puntaje no se "pega" en 0 y sigue mostrando avances.
		$scores = array();
		foreach ( $penalties as $cat => $p ) {
			$scores[ $cat ] = (int) round( 100 * exp( -$p / 100 ) );
		}
		return $scores;
	}
}
