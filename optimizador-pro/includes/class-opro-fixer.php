<?php
/**
 * Arreglos automáticos de lo que antes quedaba "a mano" (v2.0), y mensajes
 * listos para pedirle al hosting lo que el plugin no puede hacer por permisos.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Arreglos.
 */
class OPRO_Fixer {

	/* =====================================================================
	 * H1
	 * ================================================================== */

	/**
	 * Página de inicio (0 si la portada son las entradas).
	 *
	 * @return int
	 */
	public static function front_id() {
		return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	}

	/**
	 * ¿Se puede poner el H1 solo? Devuelve el texto que va a quedar como H1, o ''.
	 *
	 * @return string
	 */
	public static function h1_candidate() {
		$id = self::front_id();
		if ( ! $id ) {
			return '';
		}
		$raw = (string) get_post_meta( $id, '_elementor_data', true );
		if ( '' !== $raw && 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
			$data = json_decode( $raw, true );
			$w    = is_array( $data ) ? self::first_heading( $data ) : null;
			return $w ? wp_strip_all_tags( (string) $w['settings']['title'] ) : '';
		}
		$c = (string) get_post_field( 'post_content', $id );
		if ( preg_match( '#<h2\b[^>]*>(.*?)</h2>#is', $c, $m ) ) {
			return wp_strip_all_tags( $m[1] );
		}
		return '';
	}

	/**
	 * Primer widget "Título" de Elementor (en el orden de la página).
	 *
	 * @param array $els Elementos.
	 * @return array|null Referencia al widget (por copia).
	 */
	private static function first_heading( $els ) {
		foreach ( $els as $el ) {
			if ( isset( $el['widgetType'] ) && 'heading' === $el['widgetType'] && ! empty( $el['settings']['title'] ) ) {
				return $el;
			}
			if ( ! empty( $el['elements'] ) ) {
				$r = self::first_heading( $el['elements'] );
				if ( $r ) {
					return $r;
				}
			}
		}
		return null;
	}

	/**
	 * Cambia el tamaño HTML del widget con ese id.
	 *
	 * @param array  $els Elementos.
	 * @param string $id  Id del widget.
	 * @return array
	 */
	private static function set_h1( $els, $id ) {
		foreach ( $els as $i => $el ) {
			if ( isset( $el['id'] ) && $el['id'] === $id ) {
				$els[ $i ]['settings']['header_size'] = 'h1';
				return $els;
			}
			if ( ! empty( $el['elements'] ) ) {
				$els[ $i ]['elements'] = self::set_h1( $el['elements'], $id );
			}
		}
		return $els;
	}

	/**
	 * Convierte el primer título de la home en H1.
	 *
	 * @return array|WP_Error
	 */
	public static function h1_fix() {
		$id = self::front_id();
		if ( ! $id ) {
			return new WP_Error( 'opro_fix', __( 'La portada muestra las últimas entradas: el H1 lo pone el tema.', 'optimizador-pro' ) );
		}
		$raw = (string) get_post_meta( $id, '_elementor_data', true );
		if ( '' !== $raw && 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
			$data = json_decode( $raw, true );
			$w    = is_array( $data ) ? self::first_heading( $data ) : null;
			if ( ! $w ) {
				return new WP_Error( 'opro_fix', __( 'La home no tiene ningún widget Título de Elementor para convertir.', 'optimizador-pro' ) );
			}
			$new = wp_json_encode( self::set_h1( $data, $w['id'] ) );
			update_post_meta( $id, '_elementor_data', wp_slash( $new ) );
			OPRO_Changes::record(
				__( 'H1 de la home puesto en el primer título', 'optimizador-pro' ),
				'postmeta',
				array(
					array(
						'post_id' => $id,
						'key'     => '_elementor_data',
						'old'     => wp_slash( $raw ), // WordPress quita las barras al guardar: así vuelve intacto.
						'new'     => $new,
					),
				),
				array( wp_strip_all_tags( (string) $w['settings']['title'] ) )
			);
			self::elementor_refresh( $id );
			/* translators: %s: heading */
			return array( 'changed' => array( sprintf( __( 'Ahora el H1 de la home es: "%s".', 'optimizador-pro' ), wp_strip_all_tags( (string) $w['settings']['title'] ) ) ) );
		}
		$p = get_post( $id );
		$c = $p ? (string) $p->post_content : '';
		if ( preg_match( '#<!-- wp:heading( \{[^}]*\})? -->\s*<h2\b#', $c ) ) {
			$c = preg_replace_callback(
				'#<!-- wp:heading( \{([^}]*)\})? -->(\s*)<h2\b(.*?)</h2>#s',
				function ( $m ) {
					$attrs = isset( $m[2] ) && '' !== $m[2] ? '{' . $m[2] . ',"level":1}' : '{"level":1}';
					return '<!-- wp:heading ' . $attrs . ' -->' . $m[3] . '<h1' . $m[4] . '</h1>';
				},
				$c,
				1
			);
		} elseif ( preg_match( '#<h2\b#i', $c ) ) {
			$c = preg_replace( '#<h2\b(.*?)</h2>#is', '<h1$1</h1>', $c, 1 );
		} else {
			return new WP_Error( 'opro_fix', __( 'La home no tiene un título para convertir en H1.', 'optimizador-pro' ) );
		}
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => $c,
			)
		);
		OPRO_Changes::record( __( 'H1 de la home puesto en el primer título (se puede volver atrás desde Revisiones de la página)', 'optimizador-pro' ), 'note', array(), array( get_the_title( $id ) ) );
		return array( 'changed' => array( __( 'Listo: el primer título de la home ahora es H1.', 'optimizador-pro' ) ) );
	}

	/**
	 * Regenera el CSS de Elementor de una página y vacía cachés.
	 *
	 * @param int $id Página.
	 */
	public static function elementor_refresh( $id ) {
		delete_post_meta( $id, '_elementor_css' );
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		clean_post_cache( $id );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
	}

	/* =====================================================================
	 * Meta descripción
	 * ================================================================== */

	/**
	 * Texto propuesto para la descripción de la home (140–155 caracteres).
	 *
	 * @return string
	 */
	public static function desc_candidate() {
		$sch  = OPRO_Settings::get( 'schema' );
		$base = is_array( $sch ) && ! empty( $sch['description'] ) ? (string) $sch['description'] : '';
		if ( mb_strlen( $base ) < 70 ) {
			$id   = self::front_id();
			$text = $id ? (string) get_post_field( 'post_content', $id ) : '';
			if ( $id && '' === trim( wp_strip_all_tags( $text ) ) ) {
				$text = implode( ' ', self::elementor_texts( (string) get_post_meta( $id, '_elementor_data', true ) ) );
			}
			$base = trim( $base . ' ' . wp_strip_all_tags( $text ) );
		}
		if ( mb_strlen( $base ) < 50 ) {
			$base = trim( get_bloginfo( 'name' ) . '. ' . get_bloginfo( 'description' ) . '. ' . $base );
		}
		$base = trim( preg_replace( '/\s+/', ' ', html_entity_decode( $base, ENT_QUOTES, 'UTF-8' ) ) );
		if ( mb_strlen( $base ) > 155 ) {
			$cut  = mb_substr( $base, 0, 152 );
			$sp   = mb_strrpos( $cut, ' ' );
			$base = rtrim( mb_substr( $cut, 0, $sp ? $sp : 152 ), ' ,;:-' ) . '…';
		}
		return mb_strlen( $base ) >= 50 ? $base : '';
	}

	/**
	 * Textos visibles de los datos de Elementor.
	 *
	 * @param string $json JSON.
	 * @return array
	 */
	private static function elementor_texts( $json ) {
		$out = array();
		if ( preg_match_all( '/"(?:title|editor|description_text|text)"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/', $json, $m ) ) {
			foreach ( $m[1] as $t ) {
				$t = trim( wp_strip_all_tags( (string) json_decode( '"' . $t . '"' ) ) );
				if ( mb_strlen( $t ) > 3 ) {
					$out[] = rtrim( $t, '.' ) . '.';
				}
				if ( mb_strlen( implode( ' ', $out ) ) > 300 ) {
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Escribe la descripción donde la usa el sitio (Yoast, Rank Math o Optimizador Pro).
	 *
	 * @param string $text Texto ('' = el propuesto).
	 * @return array|WP_Error
	 */
	public static function desc_fix( $text = '' ) {
		$text = '' !== $text ? $text : self::desc_candidate();
		if ( '' === $text ) {
			return new WP_Error( 'opro_fix', __( 'No hay texto suficiente para escribir la descripción: completá la descripción de la empresa en "SEO y GEO".', 'optimizador-pro' ) );
		}
		$id   = self::front_id();
		$rows = array();
		$set  = function ( $post_id, $key ) use ( $text, &$rows ) {
			$old    = metadata_exists( 'post', $post_id, $key ) ? get_post_meta( $post_id, $key, true ) : OPRO_Changes::MISSING;
			update_post_meta( $post_id, $key, $text );
			$rows[] = array(
				'post_id' => $post_id,
				'key'     => $key,
				'old'     => $old,
				'new'     => $text,
			);
		};
		$set_opt = function ( $option, $key ) use ( $text, &$rows ) {
			$o      = get_option( $option, array() );
			$o      = is_array( $o ) ? $o : array();
			$rows[] = array(
				'post_id' => 0,
				'option'  => $option,
				'key'     => $key,
				'old'     => array_key_exists( $key, $o ) ? $o[ $key ] : OPRO_Changes::MISSING,
				'new'     => $text,
			);
			$o[ $key ] = $text;
			update_option( $option, $o );
		};
		if ( defined( 'WPSEO_VERSION' ) ) {
			$id ? $set( $id, '_yoast_wpseo_metadesc' ) : $set_opt( 'wpseo_titles', 'metadesc-home-wpseo' );
			$where = 'Yoast SEO';
		} elseif ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			$id ? $set( $id, 'rank_math_description' ) : $set_opt( 'rank-math-options-titles', 'homepage_description' );
			$where = 'Rank Math';
		} elseif ( OPRO_SEO_GEO::seo_plugin_active() ) {
			return new WP_Error( 'opro_fix', __( 'El sitio usa otro plugin de SEO: escribí la descripción en ese plugin (te dejamos el texto propuesto en los pasos).', 'optimizador-pro' ) );
		} else {
			if ( ! OPRO_Settings::on( 'seo_meta' ) ) {
				OPRO_Admin::enable_fix( 'seo_meta' );
			}
			$id ? $set( $id, '_opro_desc' ) : $set_opt( OPRO_SEO_Meta::HOME_OPTION, 'desc' );
			$where = 'Optimizador Pro';
		}
		OPRO_Changes::record( __( 'Descripción de la home escrita', 'optimizador-pro' ), 'postmeta', $rows, array( $text ) );
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		/* translators: 1: text, 2: plugin */
		return array( 'changed' => array( sprintf( __( 'Descripción escrita en %2$s: "%1$s". La podés cambiar cuando quieras.', 'optimizador-pro' ), $text, $where ) ) );
	}

	/* =====================================================================
	 * HTTPS
	 * ================================================================== */

	/**
	 * ¿El certificado ya funciona? (para cambiar a https sin romper nada).
	 *
	 * @return bool
	 */
	public static function ssl_ready() {
		if ( 0 === strpos( home_url(), 'https://' ) ) {
			return true;
		}
		$c = get_transient( 'opro_ssl_ready' );
		if ( false !== $c ) {
			return 'y' === $c;
		}
		$r  = wp_remote_get(
			set_url_scheme( home_url( '/' ), 'https' ),
			array(
				'timeout'     => 10,
				'sslverify'   => true,
				'redirection' => 3,
			)
		);
		$ok = ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) < 500 && (int) wp_remote_retrieve_response_code( $r ) > 0;
		if ( $ok ) {
			// v2.7: WordPress tiene que "ver" el https (si no, con Cloudflare Flexible o un proxy sin encabezados, redirigir a https da un bucle infinito).
			$p  = wp_remote_get(
				add_query_arg( 'opro_ssl_probe', '1', set_url_scheme( home_url( '/' ), 'https' ) ),
				array(
					'timeout'     => 10,
					'sslverify'   => true,
					'redirection' => 0,
				)
			);
			$ok = ! is_wp_error( $p ) && false !== strpos( (string) wp_remote_retrieve_body( $p ), 'opro-ssl:1' );
		}
		set_transient( 'opro_ssl_ready', $ok ? 'y' : 'n', HOUR_IN_SECONDS );
		return $ok;
	}

	/**
	 * Pasa el sitio a https: direcciones, contenido y redirección.
	 *
	 * @return array|WP_Error
	 */
	public static function ssl_fix() {
		delete_transient( 'opro_ssl_ready' );
		if ( ! self::ssl_ready() ) {
			return new WP_Error( 'opro_fix', __( 'El certificado SSL todavía no está activo en el hosting. Pedíselo con el mensaje de "Pedírselo al hosting".', 'optimizador-pro' ) );
		}
		$rows = array();
		foreach ( array( 'home', 'siteurl' ) as $o ) {
			$old    = get_option( $o );
			$rows[] = array(
				'option' => $o,
				'old'    => $old,
				'new'    => set_url_scheme( $old, 'https' ),
			);
			update_option( $o, set_url_scheme( $old, 'https' ) );
		}
		update_option( 'opro_force_https', 1, true );
		$rows[] = array(
			'option' => 'opro_force_https',
			'old'    => OPRO_Changes::MISSING,
			'new'    => 1,
		);
		OPRO_Changes::record( __( 'Sitio pasado a https', 'optimizador-pro' ), 'options', $rows );
		// Contenido y Elementor: las direcciones http del propio sitio pasan a https.
		delete_transient( 'opro_foreign_urls' );
		$found = OPRO_Assist::foreign_urls();
		$done  = array();
		foreach ( (array) $found as $from => $f ) {
			if ( ! empty( $f['http'] ) ) {
				OPRO_Assist::foreign_urls(); // v2.7: url_fix() borra la lista al terminar; se vuelve a armar para la siguiente variante.
				$r = OPRO_Assist::url_fix( $from );
				if ( ! is_wp_error( $r ) ) {
					$done = array_merge( $done, (array) $r['changed'] );
				}
			}
		}
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return array( 'changed' => array_merge( array( __( 'El sitio ahora usa https y las visitas por http se redirigen. Vas a tener que volver a ingresar al panel.', 'optimizador-pro' ) ), $done ) );
	}

	/**
	 * ¿Un proxy (Cloudflare, balanceador del hosting) avisa que el visitante entró por https?
	 *
	 * @return bool
	 */
	public static function proxy_https() {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- Solo se compara con valores fijos.
		$xfp = isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ? strtolower( (string) $_SERVER['HTTP_X_FORWARDED_PROTO'] ) : '';
		$cfv = isset( $_SERVER['HTTP_CF_VISITOR'] ) ? strtolower( (string) $_SERVER['HTTP_CF_VISITOR'] ) : '';
		$xfs = isset( $_SERVER['HTTP_X_FORWARDED_SSL'] ) ? strtolower( (string) $_SERVER['HTTP_X_FORWARDED_SSL'] ) : '';
		// phpcs:enable
		return 0 === strpos( $xfp, 'https' ) || false !== strpos( $cfv, '"https"' ) || 'on' === $xfs;
	}

	/**
	 * Detrás de un proxy que avisa https, WordPress también lo tiene que saber (si no, sus propias redirecciones hacen un bucle).
	 * También responde la prueba de ssl_ready().
	 */
	public static function early_https() {
		if ( ! is_ssl() && self::proxy_https() && get_option( 'opro_force_https' ) ) {
			$_SERVER['HTTPS'] = 'on';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Prueba pública sin efectos.
		if ( isset( $_GET['opro_ssl_probe'] ) ) {
			header( 'Content-Type: text/plain' );
			echo 'opro-ssl:' . ( ( is_ssl() || self::proxy_https() ) ? '1' : '0' );
			exit;
		}
	}

	/**
	 * Redirige a https si así se pidió.
	 */
	public static function force_https() {
		if ( is_ssl() || self::proxy_https() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ! isset( $_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$uri  = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST ); // El host del sitio, nunca el que manda el visitante.
		wp_safe_redirect( 'https://' . $host . '/' . ltrim( (string) $uri, '/' ), 301 );
		exit;
	}

	/* =====================================================================
	 * Riesgo de desindexación por la protección anti-bots del hosting
	 * ================================================================== */

	/**
	 * ¿La home responde con un desafío anti-bots, un código 202 o "noindex" en el encabezado?
	 *
	 * @param bool $fresh Sin caché.
	 * @return array|null [ kind, detail ]
	 */
	public static function index_risk( $fresh = false ) {
		$c = $fresh ? false : get_transient( 'opro_index_risk' );
		if ( false !== $c ) {
			return $c ? $c : null;
		}
		$res = null;
		if ( get_option( 'blog_public' ) ) {
			$r = wp_remote_get(
				home_url( '/' ),
				array(
					'timeout'     => 15,
					'redirection' => 3,
					'sslverify'   => false,
					'user-agent'  => 'Mozilla/5.0 (compatible; OptimizadorPro-IndexCheck; +' . home_url( '/' ) . ')',
				)
			);
			if ( ! is_wp_error( $r ) ) {
				$code = (int) wp_remote_retrieve_response_code( $r );
				$xrt  = strtolower( (string) wp_remote_retrieve_header( $r, 'x-robots-tag' ) );
				$body = (string) wp_remote_retrieve_body( $r );
				if ( OPRO_Assist::is_challenge( $body ) ) {
					/* translators: %d: code */
					$res = array( 'challenge', sprintf( __( 'Un pedido automático a la home recibió la pantalla de verificación del hosting ("Un momento…", código %d) en lugar de la página.', 'optimizador-pro' ), $code ) . ( false !== strpos( $xrt, 'noindex' ) ? ' ' . __( 'Además llega con "noindex", que le dice a Google que no la guarde.', 'optimizador-pro' ) : '' ) );
				} elseif ( false !== strpos( $xrt, 'noindex' ) ) {
					$res = array( 'noindex', __( 'La home responde con el encabezado "X-Robots-Tag: noindex": Google la puede sacar del buscador.', 'optimizador-pro' ) );
				} elseif ( 202 === $code ) {
					$res = array( 'challenge', __( 'La home respondió con código 202 (típico de los desafíos anti-bots) en lugar de 200.', 'optimizador-pro' ) );
				}
			}
		}
		set_transient( 'opro_index_risk', $res ? $res : 0, 12 * HOUR_IN_SECONDS );
		return $res;
	}

	/* =====================================================================
	 * Núcleo de WordPress
	 * ================================================================== */

	/**
	 * Reemplaza todos los archivos del núcleo modificados por los originales.
	 *
	 * @return array|WP_Error
	 */
	public static function core_repair() {
		$off   = 0;
		$until = microtime( true ) + 90;
		do {
			$r = OPRO_Security::repair_core( $off );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$off = (int) $r['done'];
		} while ( empty( $r['finished'] ) && microtime( true ) < $until );
		if ( empty( $r['finished'] ) ) {
			return new WP_Error( 'opro_fix', __( 'Son muchos archivos: se repararon una parte. Volvé a aprobar para seguir.', 'optimizador-pro' ) );
		}
		/* translators: %d: files */
		return array( 'changed' => array( sprintf( __( 'Núcleo reparado: %d archivos reemplazados por los originales de WordPress (tu contenido no se tocó).', 'optimizador-pro' ), (int) $r['fixed'] ) ) );
	}

	/* =====================================================================
	 * "Pedírselo al hosting"
	 * ================================================================== */

	/**
	 * Nombre del hosting (lo mejor que se pueda adivinar).
	 *
	 * @return string
	 */
	public static function hosting() {
		$h   = strtolower( (string) gethostname() . ' ' . php_uname( 'n' ) . ' ' . ( isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '' ) . ' ' . ABSPATH );
		$map = array(
			'siteground' => 'SiteGround',
			'hostinger'  => 'Hostinger',
			'donweb'     => 'DonWeb',
			'ferozo'     => 'DonWeb (Ferozo)',
			'neolo'      => 'Neolo',
			'hostgator'  => 'HostGator',
			'bluehost'   => 'Bluehost',
			'godaddy'    => 'GoDaddy',
			'secureserver' => 'GoDaddy',
			'banahosting' => 'BanaHosting',
			'dreamhost'  => 'DreamHost',
			'a2hosting'  => 'A2 Hosting',
			'cloudways'  => 'Cloudways',
			'kinsta'     => 'Kinsta',
		);
		foreach ( $map as $k => $v ) {
			if ( false !== strpos( $h, $k ) ) {
				return $v;
			}
		}
		if ( defined( 'SG_OPTIMIZER_VERSION' ) || is_dir( WP_CONTENT_DIR . '/plugins/sg-cachepress' ) ) {
			return 'SiteGround';
		}
		if ( defined( 'HOSTINGER_PLUGIN_VERSION' ) || is_dir( WP_CONTENT_DIR . '/plugins/hostinger' ) ) {
			return 'Hostinger';
		}
		return '';
	}

	/**
	 * Mensaje listo para el soporte del hosting.
	 *
	 * @param string $id     Problema (id de la auditoría o 'perm').
	 * @param string $detail Detalle técnico.
	 * @return string '' si no es cosa del hosting.
	 */
	public static function ticket( $id, $detail = '' ) {
		$asks = array(
			'php'          => __( 'El sitio usa una versión de PHP vieja. ¿Pueden pasarlo a PHP 8.2 (o la más nueva estable que tengan)?', 'optimizador-pro' ),
			'ttfb'         => __( 'El servidor tarda mucho en responder la primera parte de cada página. ¿Pueden revisar si el plan tiene los recursos suficientes y activar la caché del servidor para este sitio?', 'optimizador-pro' ),
			'opcache'      => __( '¿Pueden activar OPcache de PHP para este sitio?', 'optimizador-pro' ),
			'object_cache' => __( '¿Pueden activar una caché de objetos (Memcached o Redis) para este sitio? Si se activa desde el panel del hosting, ¿me indican dónde?', 'optimizador-pro' ),
			'ssl'          => __( 'El dominio no tiene un certificado SSL activo. ¿Pueden instalar el certificado gratuito (Let\'s Encrypt) para el dominio con y sin www?', 'optimizador-pro' ),
			'wp_cron'      => __( '¿Pueden configurar un cron real del servidor que llame cada 5 minutos a wp-cron.php de este sitio? (Así las tareas programadas no dependen de las visitas.)', 'optimizador-pro' ),
			'loopback_skip' => __( 'El sitio no puede conectarse a sí mismo (pedido "loopback" a su propio dominio): WordPress lo necesita para tareas programadas y revisiones. ¿Pueden permitir que el servidor se conecte a su propio dominio, o revisar si un firewall o una verificación anti-bots lo bloquea?', 'optimizador-pro' ),
			'page_cache'   => __( '¿Pueden activar la caché de página del servidor (caché dinámica) para este sitio?', 'optimizador-pro' ),
			'debug'        => __( 'El sitio muestra errores de PHP a los visitantes. ¿Pueden revisar wp-config.php y dejar WP_DEBUG_DISPLAY en false (o desactivar display_errors)?', 'optimizador-pro' ),
			'bot_challenge' => __( 'La protección anti-bots del servidor le está mostrando una pantalla de verificación (o una respuesta con "noindex") a los pedidos automáticos en vez de la página. Necesito que los buscadores verificados (Googlebot, Bingbot) y los servicios de medición nunca reciban ese desafío ni el encabezado X-Robots-Tag: noindex, para no perder páginas indexadas en Google. ¿Pueden revisarlo o agregar una excepción para los bots verificados?', 'optimizador-pro' ),
			'perm'         => __( 'WordPress no tiene permiso para escribir algunos archivos del sitio. ¿Pueden corregir el propietario y los permisos (archivos 644, carpetas 755) de la instalación?', 'optimizador-pro' ),
		);
		if ( ! isset( $asks[ $id ] ) ) {
			return '';
		}
		$host = self::hosting();
		/* translators: %s: hosting */
		$text  = ( $host ? sprintf( __( 'Hola, equipo de soporte de %s:', 'optimizador-pro' ), $host ) : __( 'Hola, equipo de soporte:', 'optimizador-pro' ) ) . "\n\n";
		/* translators: %s: url */
		$text .= sprintf( __( 'Soy el administrador del sitio %s.', 'optimizador-pro' ), home_url( '/' ) ) . ' ' . $asks[ $id ] . "\n\n";
		if ( '' !== trim( (string) $detail ) ) {
			$text .= __( 'Detalle:', 'optimizador-pro' ) . ' ' . wp_strip_all_tags( (string) $detail ) . "\n";
		}
		/* translators: 1: php, 2: wp, 3: server */
		$text .= sprintf( __( 'Datos: PHP %1$s · WordPress %2$s · servidor %3$s.', 'optimizador-pro' ), PHP_VERSION, get_bloginfo( 'version' ), isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '?' ) . "\n\n";
		$text .= __( '¡Muchas gracias!', 'optimizador-pro' );
		return $text;
	}

	/**
	 * ¿El error es de permisos o del servidor? Devuelve el mensaje para el hosting.
	 *
	 * @param WP_Error $err Error.
	 * @return string
	 */
	public static function ticket_for_error( $err ) {
		$m = is_wp_error( $err ) ? $err->get_error_message() : '';
		if ( preg_match( '/permis|escribir|writable|no se pudo guardar|DISALLOW_FILE_MODS|\.htaccess|wp-config/i', $m ) ) {
			return self::ticket( 'perm', $m );
		}
		return '';
	}

	/* =====================================================================
	 * Deshacer todo lo de hoy
	 * ================================================================== */

	/**
	 * Deshace los cambios de las últimas 24 horas (del más nuevo al más viejo).
	 *
	 * @return array [ undone, skipped ]
	 */
	public static function undo_today() {
		$ok   = 0;
		$skip = 0;
		foreach ( OPRO_Changes::all() as $c ) {
			if ( $c['time'] < time() - DAY_IN_SECONDS ) {
				break;
			}
			if ( ! empty( $c['undone'] ) ) {
				continue;
			}
			// v2.9.1: lo de seguridad (cuarentena, núcleo reparado, tareas borradas, blindaje) no se deshace en bloque:
			// podía devolver malware sin que nadie lo notara. Se deshace de a uno desde el Historial.
			if ( 'note' === $c['type'] || in_array( $c['type'], OPRO_Changes::SECURITY_TYPES, true ) ) {
				$skip++;
				continue;
			}
			$r = OPRO_Changes::undo( $c['id'] );
			if ( is_wp_error( $r ) ) {
				$skip++;
			} else {
				$ok++;
			}
		}
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return array(
			'undone'  => $ok,
			'skipped' => $skip,
		);
	}

	/**
	 * Cambios de hoy que se pueden deshacer.
	 *
	 * @return int
	 */
	public static function today_count() {
		$n = 0;
		foreach ( OPRO_Changes::all() as $c ) {
			if ( $c['time'] < time() - DAY_IN_SECONDS ) {
				break;
			}
			if ( empty( $c['undone'] ) && 'note' !== $c['type'] ) {
				$n++;
			}
		}
		return $n;
	}
}
