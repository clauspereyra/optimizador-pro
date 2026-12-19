<?php
/**
 * Redirecciones 301/302, registro de 404 y sugerencias automáticas.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reemplaza al plugin Redirection en lo básico: lista de direcciones viejas → nuevas, sin tablas propias.
 */
class OPRO_Redirects {

	const OPTION  = 'opro_redirects';      // Autocargada: se consulta en cada visita.
	const LOG     = 'opro_404_log';        // No autocargada.
	const SUGGEST = 'opro_redirect_suggest';
	const MAX_LOG = 200;

	/**
	 * Hooks (siempre activos; muy baratos si la lista está vacía).
	 */
	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_redirect' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'log_404' ), 99999 );
		add_action( 'post_updated', array( __CLASS__, 'on_post_updated' ), 10, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );
	}

	/**
	 * Lista de redirecciones.
	 *
	 * @return array id => [ from, to, code, hits, last, created, auto ]
	 */
	public static function all() {
		$r = get_option( self::OPTION, array() );
		return is_array( $r ) ? $r : array();
	}

	/**
	 * Guarda la lista.
	 *
	 * @param array $all Lista.
	 */
	private static function store( $all ) {
		update_option( self::OPTION, $all, true );
	}

	/**
	 * Normaliza una dirección del sitio a ruta relativa ("/vieja/ruta", sin barra final, minúsculas).
	 *
	 * @param string $url Dirección o ruta.
	 * @return string
	 */
	public static function normalize( $url ) {
		$url  = trim( (string) $url );
		$home = wp_parse_url( home_url( '/' ) );
		$p    = wp_parse_url( $url );
		if ( ! empty( $p['host'] ) && isset( $home['host'] ) && strtolower( preg_replace( '/^www\./', '', $p['host'] ) ) !== strtolower( preg_replace( '/^www\./', '', $home['host'] ) ) ) {
			return ''; // Otro dominio: no se puede redirigir desde acá.
		}
		$path = isset( $p['path'] ) ? $p['path'] : '/';
		$base = isset( $home['path'] ) ? rtrim( $home['path'], '/' ) : '';
		if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		$path = '/' . ltrim( rawurldecode( $path ), '/' );
		$path = '/' === $path ? '/' : rtrim( $path, '/' );
		$path = function_exists( 'mb_strtolower' ) ? mb_strtolower( $path ) : strtolower( $path );
		if ( ! empty( $p['query'] ) ) {
			$path .= '?' . $p['query'];
		}
		return $path;
	}

	/**
	 * Destino absoluto.
	 *
	 * @param string $to Destino (ruta o URL).
	 * @return string
	 */
	public static function target( $to ) {
		$to = trim( (string) $to );
		if ( preg_match( '#^https?://#i', $to ) ) {
			return $to;
		}
		return home_url( '/' . ltrim( $to, '/' ) );
	}

	/**
	 * Agrega o actualiza una redirección.
	 *
	 * @param string $from Origen.
	 * @param string $to   Destino.
	 * @param int    $code 301|302|410.
	 * @param string $auto Motivo automático ('' = manual).
	 * @param bool   $purge Vaciar la caché.
	 * @return string|WP_Error ID.
	 */
	public static function add( $from, $to, $code = 301, $auto = '', $purge = true ) {
		$code = in_array( (int) $code, array( 301, 302, 307, 410 ), true ) ? (int) $code : 301;
		$f    = self::normalize( $from );
		if ( '' === $f || '/' === $f ) {
			return new WP_Error( 'opro_red', __( 'La dirección de origen tiene que ser una página de este sitio (no el inicio).', 'optimizador-pro' ) );
		}
		$to = trim( (string) $to );
		if ( 410 !== $code ) {
			if ( '' === $to ) {
				return new WP_Error( 'opro_red', __( 'Falta la dirección de destino.', 'optimizador-pro' ) );
			}
			$t = self::target( $to );
			if ( ! wp_http_validate_url( $t ) && ! preg_match( '#^https?://#', $t ) ) {
				return new WP_Error( 'opro_red', __( 'La dirección de destino no es válida.', 'optimizador-pro' ) );
			}
			$tn = self::normalize( $t );
			if ( '' !== $tn && rtrim( $tn, '*' ) === rtrim( $f, '*' ) ) {
				return new WP_Error( 'opro_red', __( 'El origen y el destino son la misma página: se formaría un bucle.', 'optimizador-pro' ) );
			}
			// Evita cadenas en bucle: si el destino ya redirige al origen.
			foreach ( self::all() as $r ) {
				if ( $r['from'] === $tn && self::normalize( self::target( $r['to'] ) ) === $f ) {
					return new WP_Error( 'opro_red', __( 'Ya existe una redirección en sentido contrario: se formaría un bucle.', 'optimizador-pro' ) );
				}
			}
		}
		$all = self::all();
		$id  = '';
		foreach ( $all as $k => $r ) {
			if ( $r['from'] === $f ) {
				$id = $k;
			}
		}
		if ( '' === $id ) {
			$id = 'r' . substr( md5( $f . microtime() ), 0, 7 );
		}
		$all[ $id ] = array(
			'from'    => $f,
			'to'      => 410 === $code ? '' : $to,
			'code'    => $code,
			'hits'    => isset( $all[ $id ]['hits'] ) ? (int) $all[ $id ]['hits'] : 0,
			'last'    => isset( $all[ $id ]['last'] ) ? (int) $all[ $id ]['last'] : 0,
			'created' => time(),
			'auto'    => sanitize_text_field( $auto ),
		);
		self::store( $all );
		self::forget_404( $f );
		self::forget_suggest( $f );
		if ( $purge && class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return $id;
	}

	/**
	 * Borra una redirección.
	 *
	 * @param string $id ID.
	 * @return bool|WP_Error
	 */
	public static function delete( $id ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return new WP_Error( 'opro_red', __( 'Redirección no encontrada.', 'optimizador-pro' ) );
		}
		unset( $all[ $id ] );
		self::store( $all );
		return true;
	}

	/**
	 * Busca la redirección para una ruta.
	 *
	 * @param string $path Ruta normalizada (con query si la hay).
	 * @return array|null [ id, rule, to ]
	 */
	public static function match( $path ) {
		$all = self::all();
		if ( ! $all ) {
			return null;
		}
		$plain = (string) strtok( $path, '?' );
		// 1. Exacta (con query y sin query).
		foreach ( array( $path, $plain ) as $try ) {
			foreach ( $all as $id => $r ) {
				if ( $r['from'] === $try ) {
					return array( $id, $r, $r['to'] );
				}
			}
		}
		// 2. Comodín: "/blog/*" → "/novedades/*" conserva el resto.
		foreach ( $all as $id => $r ) {
			if ( '*' === substr( $r['from'], -1 ) ) {
				$prefix = substr( $r['from'], 0, -1 );
				if ( '' !== $prefix && 0 === strpos( $plain, $prefix ) ) {
					$rest = substr( $plain, strlen( $prefix ) );
					$to   = '*' === substr( $r['to'], -1 ) ? substr( $r['to'], 0, -1 ) . ltrim( $rest, '/' ) : $r['to'];
					return array( $id, $r, $to );
				}
			}
		}
		return null;
	}

	/**
	 * Redirige si la dirección pedida está en la lista.
	 */
	public static function maybe_redirect() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$uri  = (string) wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$path = self::normalize( $uri );
		if ( '' === $path ) {
			return;
		}
		// /sitemap.xml → sitemap real (cuando no lo maneja un plugin de SEO ni existe el archivo).
		$plain = (string) strtok( $path, '?' );
		if ( in_array( $plain, array( '/sitemap.xml', '/sitemap_index.xml' ), true ) && class_exists( 'OPRO_SEO_GEO' ) ) {
			$real = OPRO_SEO_GEO::sitemap_url();
			if ( self::normalize( $real ) !== $plain && ! file_exists( ABSPATH . ltrim( $plain, '/' ) ) ) {
				wp_safe_redirect( $real, 301, 'Optimizador Pro' );
				exit;
			}
		}
		$m = self::match( $path );
		if ( ! $m ) {
			return;
		}
		list( $id, $r, $to ) = $m;
		// v2.7: una página publicada en esa dirección tiene prioridad (evita bucles con redirecciones viejas).
		if ( false === strpos( (string) $r['from'], '*' ) ) {
			$pid = url_to_postid( home_url( $plain ) );
			if ( $pid && 'publish' === get_post_status( $pid ) ) {
				return;
			}
		}
		// Contador liviano: se guarda como mucho una vez por minuto por redirección.
		if ( time() - (int) $r['last'] > 60 && OPRO_Activity::allow_write( 'rhits', 10 ) ) { // v2.10: y como mucho 10 por minuto en todo el sitio.
			$all = self::all();
			if ( isset( $all[ $id ] ) ) {
				$all[ $id ]['hits'] = (int) $all[ $id ]['hits'] + 1;
				$all[ $id ]['last'] = time();
				self::store( $all );
			}
		}
		if ( 410 === (int) $r['code'] ) {
			status_header( 410 );
			nocache_headers();
			echo '<!doctype html><meta charset="utf-8"><title>410</title><p>' . esc_html__( 'Esta página ya no existe.', 'optimizador-pro' ) . '</p>';
			exit;
		}
		$dest = self::target( $to );
		// Comodín: si la dirección pedida terminaba en "/", el destino también (evita un salto extra).
		if ( '*' === substr( $r['from'], -1 ) && '/' === substr( (string) strtok( $uri, '?' ), -1 ) && '/' !== substr( $dest, -1 ) && ! preg_match( '/\.[a-z0-9]{2,5}$/i', $dest ) ) {
			$dest .= '/';
		}
		// Conserva los parámetros de campañas (utm, gclid…) si el destino no tiene query.
		$qs = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		if ( '' !== $qs && false === strpos( $dest, '?' ) && false === strpos( $r['from'], '?' ) ) {
			$dest .= '?' . $qs;
		}
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- El destino puede ser otro dominio elegido por el administrador.
		wp_redirect( $dest, (int) $r['code'], 'Optimizador Pro' );
		exit;
	}

	/* =====================================================================
	 * Registro de 404
	 * ================================================================== */

	/**
	 * ¿Es un pedido de bots o escáneres que no vale la pena registrar?
	 *
	 * @param string $path Ruta.
	 * @return bool
	 */
	private static function is_noise( $path ) {
		if ( preg_match( '#\.(php\d?|env|ini|sql|bak|old|zip|gz|tar|log|asp|aspx|jsp|cgi|git|yml|yaml|xml\.gz|map)$|/(wp-admin|wp-includes|wp-content/plugins|wp-json|xmlrpc|\.git|\.well-known|cgi-bin|vendor|phpmyadmin|admin|wp-login)(/|\.|$)#i', $path ) ) {
			return true;
		}
		return (bool) preg_match( '#\.(js|css|png|jpe?g|gif|webp|svg|ico|woff2?|ttf)$#i', $path ) && false !== strpos( $path, 'wp-content' );
	}

	/**
	 * Registra los 404 (solo visitas, no administradores ni bots de escaneo).
	 */
	public static function log_404() {
		if ( ! is_404() || is_user_logged_in() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = (string) strtok( self::normalize( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ), '?' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $path || strlen( $path ) > 200 || self::is_noise( $path ) ) {
			return;
		}
		// v2.10: un escáner genera cientos de 404 por minuto; el registro se escribe como mucho 20 veces por minuto.
		if ( ! OPRO_Activity::allow_write( 'r404', 20 ) ) {
			return;
		}
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( isset( $log[ $path ] ) ) {
			// Una escritura por minuto por dirección como máximo.
			if ( time() - (int) $log[ $path ]['last'] < 60 ) {
				return;
			}
			$log[ $path ]['count']++;
			$log[ $path ]['last'] = time();
			if ( $ref ) {
				$log[ $path ]['ref'] = substr( $ref, 0, 200 );
			}
		} else {
			$log[ $path ] = array(
				'count' => 1,
				'first' => time(),
				'last'  => time(),
				'ref'   => substr( $ref, 0, 200 ),
			);
			if ( count( $log ) > self::MAX_LOG ) {
				uasort(
					$log,
					function ( $a, $b ) {
						return $b['last'] - $a['last'];
					}
				);
				$log = array_slice( $log, 0, self::MAX_LOG, true );
			}
		}
		update_option( self::LOG, $log, false );
	}

	/**
	 * 404 registrados, de más visitados a menos.
	 *
	 * @return array
	 */
	public static function log() {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		uasort(
			$log,
			function ( $a, $b ) {
				return $b['count'] === $a['count'] ? $b['last'] - $a['last'] : $b['count'] - $a['count'];
			}
		);
		return $log;
	}

	/**
	 * Quita una ruta del registro.
	 *
	 * @param string $path Ruta.
	 * @return bool
	 */
	public static function forget_404( $path ) {
		$log = get_option( self::LOG, array() );
		if ( is_array( $log ) && isset( $log[ $path ] ) ) {
			unset( $log[ $path ] );
			update_option( self::LOG, $log, false );
			return true;
		}
		return false;
	}

	/* =====================================================================
	 * Sugerencias automáticas
	 * ================================================================== */

	/**
	 * Ruta de un contenido publicado.
	 *
	 * @param WP_Post $post Contenido.
	 * @return string
	 */
	private static function path_of( $post ) {
		$url = get_permalink( $post );
		return $url ? self::normalize( $url ) : '';
	}

	/**
	 * Si cambia la dirección de una página o entrada publicada, se crea la redirección sola.
	 *
	 * @param int     $id     ID.
	 * @param WP_Post $after  Después.
	 * @param WP_Post $before Antes.
	 */
	public static function on_post_updated( $id, $after, $before ) {
		if ( 'publish' !== $before->post_status || 'publish' !== $after->post_status || $before->post_name === $after->post_name ) {
			return;
		}
		$pto = get_post_type_object( $after->post_type );
		if ( ! $pto || ! $pto->public || 'attachment' === $after->post_type ) {
			return;
		}
		$old = self::path_of( $before );
		$new = self::path_of( $after );
		if ( $old && $new && $old !== $new && '/' !== $old ) {
			// v2.7: si la dirección nueva tenía una redirección (por ejemplo, se volvió al nombre anterior), se borra:
			// si no, la página publicada redirigiría a la vieja y se formaría un bucle.
			foreach ( self::all() as $rid => $rr ) {
				if ( $rr['from'] === $new ) {
					self::delete( $rid );
				}
			}
			// El destino se guarda como dirección completa (con la barra final que use el sitio).
			self::add( $old, (string) get_permalink( $after ), 301, __( 'Cambió la dirección de la página', 'optimizador-pro' ) );
		}
	}

	/**
	 * Si una página publicada pasa a borrador, privada o papelera, se sugiere redirigir su dirección.
	 *
	 * @param string  $new  Estado nuevo.
	 * @param string  $old  Estado anterior.
	 * @param WP_Post $post Contenido.
	 */
	public static function on_status( $new, $old, $post ) {
		if ( 'publish' !== $old || 'publish' === $new || ! in_array( $new, array( 'draft', 'pending', 'private', 'trash' ), true ) ) {
			return;
		}
		$pto = get_post_type_object( $post->post_type );
		if ( ! $pto || ! $pto->public || 'attachment' === $post->post_type ) {
			return;
		}
		// En la papelera WordPress le agrega "__trashed" al slug: se calcula la dirección que tenía.
		$clone              = clone $post;
		$clone->post_status = 'publish';
		$clone->post_name   = preg_replace( '/__trashed(-\d+)?$/', '', $clone->post_name );
		$path               = self::path_of( $clone );
		if ( '' === $path || '/' === $path ) {
			return;
		}
		foreach ( self::all() as $r ) {
			if ( $r['from'] === $path ) {
				return;
			}
		}
		$s          = get_option( self::SUGGEST, array() );
		$s          = is_array( $s ) ? $s : array();
		$s[ $path ] = array(
			'title' => wp_strip_all_tags( $post->post_title ),
			'time'  => time(),
			'state' => $new,
		);
		update_option( self::SUGGEST, array_slice( $s, -50, null, true ), false );
	}

	/**
	 * Sugerencias pendientes (solo las que siguen dando 404).
	 *
	 * @return array
	 */
	public static function suggestions() {
		$s = get_option( self::SUGGEST, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Descarta una sugerencia.
	 *
	 * @param string $path Ruta.
	 */
	public static function forget_suggest( $path ) {
		$s = get_option( self::SUGGEST, array() );
		if ( is_array( $s ) && isset( $s[ $path ] ) ) {
			unset( $s[ $path ] );
			update_option( self::SUGGEST, $s, false );
		}
	}

	/* =====================================================================
	 * Importar desde el plugin Redirection
	 * ================================================================== */

	/**
	 * Redirecciones simples del plugin Redirection (sin expresiones regulares).
	 *
	 * @return array
	 */
	public static function redirection_items() {
		global $wpdb;
		$table = $wpdb->prefix . 'redirection_items';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( "SELECT url, action_data, action_code, regex, status, action_type FROM {$table} WHERE status = 'enabled' LIMIT 1000", ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Importa las redirecciones simples de Redirection.
	 *
	 * @return array
	 */
	public static function import_redirection() {
		$ok      = 0;
		$skipped = 0;
		foreach ( self::redirection_items() as $row ) {
			$data = maybe_unserialize( $row['action_data'] );
			$to   = is_array( $data ) && isset( $data['url'] ) ? $data['url'] : (string) $row['action_data'];
			$code = (int) $row['action_code'];
			if ( ! empty( $row['regex'] ) || ( 'url' !== $row['action_type'] && 'error' !== $row['action_type'] ) ) {
				$skipped++;
				continue;
			}
			if ( 'error' === $row['action_type'] ) {
				$code = 410;
				$to   = '';
			}
			$r = self::add( $row['url'], $to, $code ? $code : 301, __( 'Importada de Redirection', 'optimizador-pro' ), false );
			is_wp_error( $r ) ? $skipped++ : $ok++;
		}
		if ( $ok && class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		return array(
			'imported' => $ok,
			'skipped'  => $skipped,
		);
	}
}
