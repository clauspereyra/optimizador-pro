<?php
/**
 * Estadísticas de Google dentro del panel: Analytics 4 (Data API) y Search Console,
 * con una cuenta de servicio (sin depender de una app de terceros ni de un servidor intermedio).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Google.
 */
class OPRO_Google {

	const OPTION = 'opro_google';
	const SCOPES = 'https://www.googleapis.com/auth/analytics.readonly https://www.googleapis.com/auth/webmasters.readonly';

	/**
	 * Configuración.
	 *
	 * @return array [ sa (cifrado), email, property, gsc_site ]
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'sa'       => '',
				'email'    => '',
				'project'  => '',
				'property' => '',
				'gsc_site' => '',
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * ¿Está conectado?
	 *
	 * @return bool
	 */
	public static function connected() {
		$c = self::config();
		return '' !== $c['sa'] && '' !== $c['email'];
	}

	/**
	 * Guarda la clave JSON de la cuenta de servicio (cifrada) y los datos de las propiedades.
	 *
	 * @param array $in Datos.
	 * @return array|WP_Error
	 */
	public static function save( $in ) {
		$c = self::config();
		if ( ! empty( $in['disconnect'] ) ) {
			delete_option( self::OPTION );
			delete_transient( 'opro_g_token' );
			self::flush();
			return self::config();
		}
		if ( isset( $in['json'] ) && '' !== trim( (string) $in['json'] ) ) {
			$j = json_decode( trim( (string) $in['json'] ), true );
			if ( ! is_array( $j ) || 'service_account' !== ( $j['type'] ?? '' ) || empty( $j['client_email'] ) || empty( $j['private_key'] ) ) {
				return new WP_Error( 'opro_g', __( 'Eso no parece la clave de una cuenta de servicio. Tiene que ser el archivo .json que descargaste de Google Cloud (Cuentas de servicio → Claves → Agregar clave → JSON), pegado completo.', 'optimizador-pro' ) );
			}
			if ( ! function_exists( 'openssl_sign' ) || ! openssl_pkey_get_private( $j['private_key'] ) ) {
				return new WP_Error( 'opro_g', __( 'La clave privada del archivo no es válida o el hosting no tiene OpenSSL.', 'optimizador-pro' ) );
			}
			$c['sa']      = OPRO_Tracking::encrypt(
				wp_json_encode(
					array(
						'client_email' => $j['client_email'],
						'private_key'  => $j['private_key'],
						'token_uri'    => 'https://oauth2.googleapis.com/token', // v2.7: fijo; no se usa el del JSON pegado.
					)
				)
			);
			$c['email']   = sanitize_email( $j['client_email'] );
			$c['project'] = sanitize_text_field( (string) ( $j['project_id'] ?? '' ) );
			delete_transient( 'opro_g_token' );
		}
		if ( isset( $in['property'] ) ) {
			$p = preg_replace( '/\D/', '', (string) $in['property'] );
			$c['property'] = $p;
		}
		if ( isset( $in['gsc_site'] ) ) {
			$s = trim( (string) $in['gsc_site'] );
			$c['gsc_site'] = ( '' === $s || preg_match( '#^(sc-domain:[a-z0-9.\-]+|https?://[^\s]+)$#i', $s ) ) ? $s : $c['gsc_site'];
		}
		update_option( self::OPTION, $c, false );
		self::flush();
		return $c;
	}

	/**
	 * Borra los informes guardados.
	 */
	public static function flush() {
		foreach ( array( 7, 28, 90 ) as $d ) {
			delete_transient( 'opro_g_report_' . $d );
		}
	}

	/* =====================================================================
	 * Acceso (JWT firmado con la clave de la cuenta de servicio)
	 * ================================================================== */

	/**
	 * Token de acceso (dura 1 hora; se guarda 50 minutos).
	 *
	 * @return string|WP_Error
	 */
	public static function token() {
		$t = get_transient( 'opro_g_token' );
		if ( $t ) {
			return OPRO_Tracking::decrypt( $t );
		}
		$c  = self::config();
		$sa = json_decode( OPRO_Tracking::decrypt( $c['sa'] ), true );
		if ( ! is_array( $sa ) || empty( $sa['private_key'] ) ) {
			return new WP_Error( 'opro_g', __( 'Falta conectar la cuenta de Google.', 'optimizador-pro' ) );
		}
		$b64 = function ( $s ) {
			return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		};
		$now   = time();
		$head  = $b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claim = $b64(
			wp_json_encode(
				array(
					'iss'   => $sa['client_email'],
					'scope' => self::SCOPES,
					'aud'   => $sa['token_uri'],
					'iat'   => $now - 30,
					'exp'   => $now + 3000,
				)
			)
		);
		$sig = '';
		if ( ! openssl_sign( $head . '.' . $claim, $sig, $sa['private_key'], 'sha256WithRSAEncryption' ) ) {
			return new WP_Error( 'opro_g', __( 'No se pudo firmar el pedido con la clave.', 'optimizador-pro' ) );
		}
		$r = wp_remote_post(
			$sa['token_uri'],
			array(
				'timeout' => 15,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $head . '.' . $claim . '.' . $b64( $sig ),
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( empty( $j['access_token'] ) ) {
			/* translators: %s: error */
			return new WP_Error( 'opro_g', sprintf( __( 'Google no aceptó la clave (%s). Si la borraste o la regeneraste en Google Cloud, pegá la nueva.', 'optimizador-pro' ), isset( $j['error_description'] ) ? $j['error_description'] : ( $j['error'] ?? wp_remote_retrieve_response_code( $r ) ) ) );
		}
		set_transient( 'opro_g_token', OPRO_Tracking::encrypt( $j['access_token'] ), 50 * MINUTE_IN_SECONDS );
		return $j['access_token'];
	}

	/**
	 * Pedido a una API de Google.
	 *
	 * @param string     $method GET|POST.
	 * @param string     $url    URL.
	 * @param array|null $body   Cuerpo JSON.
	 * @param string     $api    analytics|gsc|admin (para explicar errores).
	 * @return array|WP_Error
	 */
	public static function api( $method, $url, $body = null, $api = 'analytics' ) {
		$t = self::token();
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $t,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$r = wp_remote_request( $url, $args );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$j    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( $code >= 400 ) {
			return new WP_Error( 'opro_g', self::explain( $code, isset( $j['error']['message'] ) ? (string) $j['error']['message'] : '', $api ) );
		}
		return is_array( $j ) ? $j : array();
	}

	/**
	 * Errores de Google, explicados.
	 *
	 * @param int    $code Código.
	 * @param string $msg  Mensaje.
	 * @param string $api  API.
	 * @return string
	 */
	private static function explain( $code, $msg, $api ) {
		$c     = self::config();
		$names = array(
			'analytics' => 'Google Analytics Data API',
			'gsc'       => 'Google Search Console API',
			'admin'     => 'Google Analytics Admin API',
		);
		if ( preg_match( '/has not been used|is disabled|SERVICE_DISABLED|not been enabled/i', $msg ) ) {
			/* translators: 1: API, 2: project */
			return sprintf( __( 'Falta habilitar la "%1$s" en Google Cloud (proyecto %2$s): APIs y servicios → Biblioteca → buscala → Habilitar. Puede tardar unos minutos en activarse.', 'optimizador-pro' ), $names[ $api ], $c['project'] );
		}
		if ( 403 === $code || preg_match( '/permission|sufficient/i', $msg ) ) {
			if ( 'gsc' === $api ) {
				/* translators: %s: email */
				return sprintf( __( 'La cuenta no tiene acceso a Search Console. En Search Console → Configuración → Usuarios y permisos → Agregar usuario, pegá %s con permiso "Restringido".', 'optimizador-pro' ), $c['email'] );
			}
			/* translators: %s: email */
			return sprintf( __( 'La cuenta no tiene acceso a esa propiedad de Analytics. En Analytics → Administrar → Gestión del acceso a la propiedad → +, agregá %s con el rol "Lector". Revisá también que el número de propiedad sea el correcto.', 'optimizador-pro' ), $c['email'] );
		}
		if ( 404 === $code ) {
			return __( 'Google no encontró esa propiedad. Revisá el número de propiedad (Analytics → Administrar → Detalles de la propiedad: son solo números, no el G-…).', 'optimizador-pro' );
		}
		/* translators: 1: code, 2: message */
		return sprintf( __( 'Google respondió %1$d: %2$s', 'optimizador-pro' ), $code, $msg );
	}

	/* =====================================================================
	 * Detección de propiedades
	 * ================================================================== */

	/**
	 * Propiedades de Analytics a las que la cuenta tiene acceso (necesita la Admin API habilitada).
	 *
	 * @return array|WP_Error [ id => nombre ]
	 */
	public static function ga_properties() {
		$r = self::api( 'GET', 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200', null, 'admin' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$out = array();
		foreach ( (array) ( $r['accountSummaries'] ?? array() ) as $acc ) {
			foreach ( (array) ( $acc['propertySummaries'] ?? array() ) as $p ) {
				$id         = preg_replace( '/\D/', '', (string) $p['property'] );
				$out[ $id ] = ( $acc['displayName'] ?? '' ) . ' → ' . ( $p['displayName'] ?? $id );
			}
		}
		return $out;
	}

	/**
	 * Propiedades de Search Console; elige la que corresponde al sitio.
	 *
	 * @return array|WP_Error [ sites, match ]
	 */
	public static function gsc_sites() {
		$r = self::api( 'GET', 'https://www.googleapis.com/webmasters/v3/sites', null, 'gsc' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$bare  = preg_replace( '/^www\./', '', $host );
		$sites = array();
		$match = '';
		foreach ( (array) ( $r['siteEntry'] ?? array() ) as $s ) {
			$u       = (string) $s['siteUrl'];
			$sites[] = $u;
			if ( 'sc-domain:' . $bare === $u ) {
				$match = $u; // La de dominio completo es la mejor.
			} elseif ( ! $match && strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) === $host ) {
				$match = $u;
			}
		}
		return array(
			'sites' => $sites,
			'match' => $match,
		);
	}

	/* =====================================================================
	 * Informes
	 * ================================================================== */

	/**
	 * Informe completo (Analytics + Search Console), guardado 6 horas.
	 *
	 * @param int  $days  7|28|90.
	 * @param bool $fresh Ignorar lo guardado.
	 * @return array
	 */
	public static function report( $days = 28, $fresh = false ) {
		$days = in_array( (int) $days, array( 7, 28, 90 ), true ) ? (int) $days : 28;
		$key  = 'opro_g_report_' . $days;
		$hit  = $fresh ? false : get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$c   = self::config();
		$out = array(
			'time' => time(),
			'days' => $days,
			'ga'   => $c['property'] ? self::ga_report( $c['property'], $days ) : null,
			'gsc'  => $c['gsc_site'] ? self::gsc_report( $c['gsc_site'], $days ) : null,
		);
		$ok  = ( ! $out['ga'] || ! is_wp_error( $out['ga'] ) ) && ( ! $out['gsc'] || ! is_wp_error( $out['gsc'] ) );
		foreach ( array( 'ga', 'gsc' ) as $k ) {
			if ( is_wp_error( $out[ $k ] ) ) {
				$out[ $k ] = array( 'error' => $out[ $k ]->get_error_message() );
			}
		}
		set_transient( $key, $out, $ok ? 6 * HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Analytics: totales con comparación, evolución diaria, páginas, canales y conversiones.
	 *
	 * @param string $property Número de propiedad.
	 * @param int    $days     Días.
	 * @return array|WP_Error
	 */
	public static function ga_report( $property, $days ) {
		$cur  = array(
			'startDate' => $days . 'daysAgo',
			'endDate'   => 'yesterday',
			'name'      => 'actual',
		);
		$prev = array(
			'startDate' => ( 2 * $days ) . 'daysAgo',
			'endDate'   => ( $days + 1 ) . 'daysAgo',
			'name'      => 'anterior',
		);
		$m    = function ( $names ) {
			return array_map(
				function ( $n ) {
					return array( 'name' => $n );
				},
				$names
			);
		};
		$reqs = array(
			array(
				'dateRanges' => array( $cur, $prev ),
				'metrics'    => $m( array( 'activeUsers', 'sessions', 'screenPageViews', 'engagementRate', 'keyEvents' ) ),
			),
			array(
				'dateRanges' => array( $cur ),
				'dimensions' => $m( array( 'date' ) ),
				'metrics'    => $m( array( 'activeUsers', 'sessions' ) ),
				'orderBys'   => array(
					array(
						'dimension' => array( 'dimensionName' => 'date' ),
					),
				),
			),
			array(
				'dateRanges' => array( $cur ),
				'dimensions' => $m( array( 'pagePath' ) ),
				'metrics'    => $m( array( 'screenPageViews', 'activeUsers' ) ),
				'orderBys'   => array(
					array(
						'metric' => array( 'metricName' => 'screenPageViews' ),
						'desc'   => true,
					),
				),
				'limit'      => 10,
			),
			array(
				'dateRanges' => array( $cur ),
				'dimensions' => $m( array( 'sessionDefaultChannelGroup' ) ),
				'metrics'    => $m( array( 'sessions', 'keyEvents' ) ),
				'orderBys'   => array(
					array(
						'metric' => array( 'metricName' => 'sessions' ),
						'desc'   => true,
					),
				),
				'limit'      => 8,
			),
			array(
				'dateRanges'      => array( $cur ),
				'dimensions'      => $m( array( 'eventName' ) ),
				'metrics'         => $m( array( 'eventCount' ) ),
				'dimensionFilter' => array(
					'filter' => array(
						'fieldName'    => 'eventName',
						'inListFilter' => array( 'values' => array( 'generate_lead', 'click_whatsapp', 'click_phone', 'click_email' ) ),
					),
				),
			),
		);
		$r = self::api( 'POST', 'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode( $property ) . ':batchRunReports', array( 'requests' => $reqs ), 'analytics' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$rep = isset( $r['reports'] ) ? $r['reports'] : array();
		$val = function ( $row, $i ) {
			return isset( $row['metricValues'][ $i ]['value'] ) ? (float) $row['metricValues'][ $i ]['value'] : 0;
		};
		// Totales: con dos rangos, la API agrega la dimensión dateRange.
		$tot   = array(
			'actual'   => array_fill( 0, 5, 0 ),
			'anterior' => array_fill( 0, 5, 0 ),
		);
		foreach ( (array) ( $rep[0]['rows'] ?? array() ) as $row ) {
			$rn = $row['dimensionValues'][0]['value'] ?? 'actual';
			for ( $i = 0; $i < 5; $i++ ) {
				$tot[ $rn ][ $i ] = $val( $row, $i );
			}
		}
		$series = array();
		foreach ( (array) ( $rep[1]['rows'] ?? array() ) as $row ) {
			$series[] = array( (string) $row['dimensionValues'][0]['value'], $val( $row, 0 ), $val( $row, 1 ) );
		}
		$pages = array();
		foreach ( (array) ( $rep[2]['rows'] ?? array() ) as $row ) {
			$pages[] = array( (string) $row['dimensionValues'][0]['value'], $val( $row, 0 ), $val( $row, 1 ) );
		}
		$chan = array();
		foreach ( (array) ( $rep[3]['rows'] ?? array() ) as $row ) {
			$chan[] = array( (string) $row['dimensionValues'][0]['value'], $val( $row, 0 ), $val( $row, 1 ) );
		}
		$ev = array();
		foreach ( (array) ( $rep[4]['rows'] ?? array() ) as $row ) {
			$ev[ (string) $row['dimensionValues'][0]['value'] ] = $val( $row, 0 );
		}
		return array(
			'totals' => $tot,
			'series' => $series,
			'pages'  => $pages,
			'chan'   => $chan,
			'events' => $ev,
		);
	}

	/**
	 * Search Console: totales con comparación, evolución, búsquedas y páginas.
	 * Los datos de Search Console llegan con 2-3 días de demora.
	 *
	 * @param string $site Propiedad.
	 * @param int    $days Días.
	 * @return array|WP_Error
	 */
	public static function gsc_report( $site, $days ) {
		$end   = gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS );
		$start = gmdate( 'Y-m-d', time() - ( 2 + $days ) * DAY_IN_SECONDS );
		$pend  = gmdate( 'Y-m-d', time() - ( 3 + $days ) * DAY_IN_SECONDS );
		$pst   = gmdate( 'Y-m-d', time() - ( 2 + 2 * $days ) * DAY_IN_SECONDS );
		$url   = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $site ) . '/searchAnalytics/query';
		$q     = function ( $body ) use ( $url ) {
			return self::api( 'POST', $url, $body, 'gsc' );
		};
		$now = $q(
			array(
				'startDate' => $start,
				'endDate'   => $end,
			)
		);
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		$before = $q(
			array(
				'startDate' => $pst,
				'endDate'   => $pend,
			)
		);
		$byday  = $q(
			array(
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => array( 'date' ),
				'rowLimit'   => 100,
			)
		);
		$query  = $q(
			array(
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => array( 'query' ),
				'rowLimit'   => 15,
			)
		);
		$pages  = $q(
			array(
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => array( 'page' ),
				'rowLimit'   => 10,
			)
		);
		$t      = function ( $r ) {
			$row = ( ! is_wp_error( $r ) && ! empty( $r['rows'][0] ) ) ? $r['rows'][0] : array();
			return array(
				'clicks'      => (float) ( $row['clicks'] ?? 0 ),
				'impressions' => (float) ( $row['impressions'] ?? 0 ),
				'ctr'         => (float) ( $row['ctr'] ?? 0 ),
				'position'    => (float) ( $row['position'] ?? 0 ),
			);
		};
		$rows   = function ( $r ) {
			$out = array();
			foreach ( ( ! is_wp_error( $r ) && ! empty( $r['rows'] ) ) ? $r['rows'] : array() as $row ) {
				$out[] = array( (string) $row['keys'][0], (float) $row['clicks'], (float) $row['impressions'], (float) $row['ctr'], (float) $row['position'] );
			}
			return $out;
		};
		return array(
			'totals' => array(
				'actual'   => $t( $now ),
				'anterior' => $t( $before ),
			),
			'series' => $rows( $byday ),
			'query'  => $rows( $query ),
			'pages'  => $rows( $pages ),
			'range'  => array( $start, $end ),
		);
	}
}
