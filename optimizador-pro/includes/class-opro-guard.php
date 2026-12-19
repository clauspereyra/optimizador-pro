<?php
/**
 * Vigilancia externa: vulnerabilidades conocidas, phishing, lista negra de Google, correo (SPF/DKIM/DMARC) y DNS.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vigilancia.
 */
class OPRO_Guard {

	const VULNS = 'opro_vulns';
	const DNS   = 'opro_dns_base';
	const API   = 'https://www.wpvulnerability.net/';

	/* =====================================================================
	 * Vulnerabilidades conocidas (WPVulnerability: base pública y gratuita)
	 * ================================================================== */

	/**
	 * Todo lo instalado: núcleo, plugins (activos o no: sus archivos igual se pueden atacar) y temas.
	 *
	 * @return array [ type, slug, name, version, active ]
	 */
	public static function components() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = array(
			array(
				'type'    => 'core',
				'slug'    => 'wordpress',
				'name'    => 'WordPress',
				'version' => get_bloginfo( 'version' ),
				'active'  => true,
			),
		);
		foreach ( get_plugins() as $file => $p ) {
			$slug = false !== strpos( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
			if ( 'optimizador-pro' === $slug || 'opro-funciones' === $slug ) {
				continue;
			}
			$out[] = array(
				'type'    => 'plugin',
				'slug'    => $slug,
				'name'    => wp_strip_all_tags( $p['Name'] ),
				'version' => (string) $p['Version'],
				'active'  => is_plugin_active( $file ),
			);
		}
		$current = get_stylesheet();
		$parent  = get_template();
		foreach ( wp_get_themes() as $slug => $t ) {
			$out[] = array(
				'type'    => 'theme',
				'slug'    => $slug,
				'name'    => wp_strip_all_tags( $t->get( 'Name' ) ),
				'version' => (string) $t->get( 'Version' ),
				'active'  => $slug === $current || $slug === $parent,
			);
		}
		return $out;
	}

	/**
	 * Vulnerabilidades que afectan a una versión concreta.
	 *
	 * @param array $c Componente.
	 * @return array|WP_Error
	 */
	public static function check_component( $c ) {
		$ver = 'core' === $c['type'] ? self::core_version( $c['version'] ) : $c['version'];
		$url = self::API . ( 'core' === $c['type'] ? 'core/' . rawurlencode( $ver ) : $c['type'] . '/' . rawurlencode( $c['slug'] ) ) . '/';
		$r   = wp_remote_get(
			$url,
			array(
				'timeout'    => 6,
				'user-agent' => 'OptimizadorPro/' . OPRO_VERSION . '; ' . home_url(),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$json = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( 200 !== $code || ! is_array( $json ) ) {
			/* translators: %d: code */
			return new WP_Error( 'opro_guard', sprintf( __( 'La base de vulnerabilidades respondió %d.', 'optimizador-pro' ), $code ) );
		}
		$list = isset( $json['data']['vulnerability'] ) && is_array( $json['data']['vulnerability'] ) ? $json['data']['vulnerability'] : array();
		$out  = array();
		foreach ( $list as $v ) {
			$op = isset( $v['operator'] ) && is_array( $v['operator'] ) ? $v['operator'] : array();
			if ( 'core' !== $c['type'] && ! self::affects( $c['version'], $op ) ) {
				continue;
			}
			$title = isset( $v['name'] ) ? wp_strip_all_tags( (string) $v['name'] ) : '';
			$link  = '';
			$desc  = '';
			foreach ( (array) ( $v['source'] ?? array() ) as $s ) {
				if ( ! $link && ! empty( $s['link'] ) ) {
					$link = esc_url_raw( $s['link'] );
				}
				if ( ! empty( $s['name'] ) && strlen( (string) $s['name'] ) > strlen( $title ) && ! preg_match( '/^CVE-/', (string) $s['name'] ) ) {
					$title = wp_strip_all_tags( html_entity_decode( (string) $s['name'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) );
				}
				if ( ! $desc && ! empty( $s['description'] ) ) {
					$desc = wp_strip_all_tags( preg_replace( '/^\[\w+\]\s*/', '', (string) $s['description'] ) );
				}
			}
			$sev   = '';
			$score = null;
			if ( ! empty( $v['impact']['cvss3']['severity'] ) ) {
				$sev   = strtolower( (string) $v['impact']['cvss3']['severity'] );
				$score = (float) $v['impact']['cvss3']['score'];
			} elseif ( ! empty( $v['impact']['cvss']['severity'] ) ) {
				$map   = array( 'c' => 'critical', 'h' => 'high', 'm' => 'medium', 'l' => 'low', 'n' => 'none' );
				$s     = strtolower( (string) $v['impact']['cvss']['severity'] );
				$sev   = isset( $map[ $s ] ) ? $map[ $s ] : $s;
				$score = isset( $v['impact']['cvss']['score'] ) ? (float) $v['impact']['cvss']['score'] : null;
			}
			$unfixed = ! empty( $op['unfixed'] ) && '0' !== (string) $op['unfixed'];
			$fixed   = '';
			if ( ! $unfixed && ! empty( $op['max_version'] ) ) {
				$fixed = 'lt' === ( $op['max_operator'] ?? '' ) ? (string) $op['max_version'] : '> ' . $op['max_version'];
			}
			$out[ md5( $title ) ] = array(
				'title'   => substr( $title, 0, 200 ),
				'desc'    => substr( $desc, 0, 300 ),
				'sev'     => $sev ? $sev : 'unknown',
				'score'   => $score,
				'fixed'   => $fixed,
				'unfixed' => $unfixed,
				'link'    => $link,
			);
		}
		return array_values( $out );
	}

	/**
	 * Versión de WordPress con tres números (6.5 → 6.5.0).
	 *
	 * @param string $v Versión.
	 * @return string
	 */
	private static function core_version( $v ) {
		$v = preg_replace( '/-.*$/', '', (string) $v );
		return 1 === substr_count( $v, '.' ) ? $v . '.0' : $v;
	}

	/**
	 * ¿La versión instalada está dentro del rango afectado?
	 *
	 * @param string $ver Versión.
	 * @param array  $op  Rango.
	 * @return bool
	 */
	public static function affects( $ver, $op ) {
		if ( '' === (string) $ver ) {
			return false;
		}
		$map = array(
			'lt' => '<',
			'le' => '<=',
			'gt' => '>',
			'ge' => '>=',
			'eq' => '==',
		);
		if ( ! empty( $op['min_version'] ) ) {
			$o = isset( $map[ $op['min_operator'] ?? '' ] ) ? $map[ $op['min_operator'] ] : '>=';
			if ( ! version_compare( $ver, (string) $op['min_version'], $o ) ) {
				return false;
			}
		}
		if ( ! empty( $op['max_version'] ) ) {
			$o = isset( $map[ $op['max_operator'] ?? '' ] ) ? $map[ $op['max_operator'] ] : '<=';
			return version_compare( $ver, (string) $op['max_version'], $o );
		}
		// Sin versión máxima: solo si no tiene arreglo.
		return ! empty( $op['unfixed'] ) && '0' !== (string) $op['unfixed'];
	}

	/**
	 * Revisa un lote (desde el panel) y guarda el resultado al terminar.
	 *
	 * @param int $offset Desde.
	 * @return array [ done, total, finished ]
	 */
	public static function vuln_batch( $offset ) {
		$all   = self::components();
		$state = 0 === $offset ? null : get_transient( 'opro_vuln_tmp' );
		$state = is_array( $state ) ? $state : array(
			'items'  => array(),
			'errors' => 0,
		);
		$end   = min( count( $all ), $offset + 8 );
		$limit = microtime( true ) + 12; // Corto para no llegar al límite de tiempo del hosting.
		for ( $i = $offset; $i < $end; $i++ ) {
			if ( $i > $offset && microtime( true ) > $limit ) {
				$end = $i;
				break;
			}
			$r = self::check_component( $all[ $i ] );
			if ( is_wp_error( $r ) ) {
				$state['errors']++;
				$state['last_error'] = $r->get_error_message();
				continue;
			}
			if ( $r ) {
				$state['items'][] = array_merge( $all[ $i ], array( 'vulns' => $r ) );
			}
		}
		$finished = $end >= count( $all );
		if ( $finished ) {
			self::save_vulns( $state, count( $all ) );
			delete_transient( 'opro_vuln_tmp' );
		} else {
			set_transient( 'opro_vuln_tmp', $state, HOUR_IN_SECONDS );
		}
		return array(
			'done'     => $end,
			'total'    => count( $all ),
			'finished' => $finished,
		);
	}

	/**
	 * Revisa todo de una vez (tarea programada).
	 *
	 * @return array Resultado guardado.
	 */
	public static function vuln_check_all() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$all   = self::components();
		$state = array(
			'items'  => array(),
			'errors' => 0,
		);
		foreach ( $all as $c ) {
			$r = self::check_component( $c );
			if ( is_wp_error( $r ) ) {
				$state['errors']++;
				$state['last_error'] = $r->get_error_message();
				if ( $state['errors'] >= 5 && ! $state['items'] ) {
					break; // La API no responde: no insistir.
				}
				continue;
			}
			if ( $r ) {
				$state['items'][] = array_merge( $c, array( 'vulns' => $r ) );
			}
		}
		return self::save_vulns( $state, count( $all ) );
	}

	/**
	 * Guarda el resultado (lo más grave primero).
	 *
	 * @param array $state Estado.
	 * @param int   $total Componentes revisados.
	 * @return array
	 */
	private static function save_vulns( $state, $total ) {
		$rank = array(
			'critical' => 4,
			'high'     => 3,
			'medium'   => 2,
			'low'      => 1,
		);
		foreach ( $state['items'] as &$it ) {
			$max = 0;
			foreach ( $it['vulns'] as $v ) {
				$max = max( $max, isset( $rank[ $v['sev'] ] ) ? $rank[ $v['sev'] ] : 1 );
			}
			$it['rank'] = $max + ( $it['active'] ? 0.5 : 0 );
		}
		unset( $it );
		usort(
			$state['items'],
			function ( $a, $b ) {
				return $b['rank'] <=> $a['rank'];
			}
		);
		$res = array(
			'time'   => time(),
			'total'  => $total,
			'errors' => $state['errors'],
			'error'  => isset( $state['last_error'] ) ? $state['last_error'] : '',
			'items'  => $state['items'],
		);
		update_option( self::VULNS, $res, false );
		return $res;
	}

	/**
	 * Último resultado.
	 *
	 * @return array|null
	 */
	public static function vulns() {
		$v = get_option( self::VULNS );
		return is_array( $v ) ? $v : null;
	}

	/**
	 * Texto de la gravedad.
	 *
	 * @param string $sev Gravedad.
	 * @return array [ texto, clase ]
	 */
	public static function sev_label( $sev ) {
		$m = array(
			'critical' => array( __( 'Crítica', 'optimizador-pro' ), 'badge-fail' ),
			'high'     => array( __( 'Alta', 'optimizador-pro' ), 'badge-fail' ),
			'medium'   => array( __( 'Media', 'optimizador-pro' ), 'badge-warn' ),
			'low'      => array( __( 'Baja', 'optimizador-pro' ), 'badge-info' ),
		);
		return isset( $m[ $sev ] ) ? $m[ $sev ] : array( __( 'Sin dato', 'optimizador-pro' ), 'badge-info' );
	}

	/* =====================================================================
	 * Phishing: páginas falsas subidas al hosting
	 * ================================================================== */

	/**
	 * Busca páginas con formularios de ingreso o tarjeta que imitan marcas (fuera de plugins y temas).
	 *
	 * @return array [ files, cut ]
	 */
	public static function phishing_scan() {
		$up    = wp_upload_dir( null, false );
		$roots = array( trailingslashit( wp_normalize_path( $up['basedir'] ) ) );
		// Carpetas de la raíz que no son de WordPress (los kits de phishing suelen subirse ahí).
		$abs = trailingslashit( wp_normalize_path( ABSPATH ) );
		foreach ( (array) @scandir( $abs ) as $d ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( '.' === $d || '..' === $d || in_array( $d, array( 'wp-admin', 'wp-includes', 'wp-content', 'cgi-bin', '.well-known' ), true ) ) {
				continue;
			}
			if ( is_dir( $abs . $d ) && ! is_link( $abs . $d ) ) {
				$roots[] = $abs . $d . '/';
			}
		}
		// Archivos sueltos en la raíz que no son de WordPress.
		$roots[] = 'root-files';
		OPRO_Security::$walk_deadline = microtime( true ) + 20;
		OPRO_Security::$walk_cut      = false;
		$filter = function ( $path, $name ) {
			return (bool) preg_match( '/\.(?:html?|php\d?|phtml|shtml)$/i', $name ) && @filesize( $path ) < 600 * KB_IN_BYTES; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		};
		$files = array();
		foreach ( $roots as $r ) {
			if ( 'root-files' === $r ) {
				foreach ( (array) @scandir( $abs ) as $f ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( preg_match( '/\.(html?|php)$/i', (string) $f ) && ! preg_match( '/^(index|wp-[a-z-]+|xmlrpc)\.php$/', $f ) && is_file( $abs . $f ) ) {
						$files[] = $abs . $f;
					}
				}
				continue;
			}
			$files = array_merge( $files, OPRO_Security::walk( $r, $filter, 8000, true ) );
		}
		$found = array();
		foreach ( array_unique( $files ) as $f ) {
			$score = self::phishing_score( (string) @file_get_contents( $f, false, null, 0, 300000 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( $score['score'] >= 4 ) {
				$found[] = array(
					'rel'     => OPRO_Security::rel( $f ),
					'score'   => $score['score'],
					'reasons' => $score['reasons'],
					'size'    => (int) @filesize( $f ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					'mtime'   => (int) @filemtime( $f ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				);
			}
		}
		$res = array(
			'time'    => time(),
			'checked' => count( $files ),
			'cut'     => OPRO_Security::$walk_cut,
			'files'   => $found,
		);
		OPRO_Security::$walk_deadline = 0;
		update_option( 'opro_phishing', $res, false );
		return $res;
	}

	/**
	 * Puntaje de una página.
	 *
	 * @param string $html Contenido.
	 * @return array [ score, reasons ]
	 */
	public static function phishing_score( $html ) {
		$s = 0;
		$r = array();
		if ( '' === $html ) {
			return array(
				'score'   => 0,
				'reasons' => $r,
			);
		}
		$pwd  = preg_match( '/type\s*=\s*["\']?password/i', $html );
		$card = preg_match( '/\b(cvv|cvc|card.?number|n[uú]mero de tarjeta|tarjeta de cr[eé]dito|fecha de vencimiento|expir(y|ation) date|ssn|clave token|coordenadas)\b/i', $html );
		if ( $pwd ) {
			$s += 2;
			$r[] = __( 'pide contraseña', 'optimizador-pro' );
		}
		if ( $card ) {
			$s += 2;
			$r[] = __( 'pide datos de tarjeta', 'optimizador-pro' );
		}
		if ( ! $pwd && ! $card ) {
			return array(
				'score'   => 0,
				'reasons' => $r,
			);
		}
		if ( preg_match( '/\b(paypal|apple ?id|icloud|microsoft|office ?365|outlook|hotmail|netflix|amazon|webmail|roundcube|docusign|dropbox|wells ?fargo|chase|bank of america|santander|galicia|bbva|macro|naci[oó]n|banco|homebanking|mercado ?pago|mercado ?libre|afip|correo argentino|dhl|fedex|binance|metamask|coinbase|facebook|instagram|whatsapp|gmail|google account|yahoo)\b/i', $html, $m ) ) {
			$s  += 2;
			$r[] = sprintf( /* translators: %s: brand */ __( 'imita a %s', 'optimizador-pro' ), $m[1] );
		}
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( preg_match_all( '#<form[^>]+action\s*=\s*["\']?(https?://[^"\'\s>]+)#i', $html, $mm ) ) {
			foreach ( $mm[1] as $a ) {
				if ( false === stripos( (string) wp_parse_url( $a, PHP_URL_HOST ), $host ) ) {
					$s  += 2;
					$r[] = __( 'envía los datos a otro sitio', 'optimizador-pro' );
					break;
				}
			}
		}
		if ( preg_match( '/api\.telegram\.org|discord(app)?\.com\/api\/webhooks|\bmail\s*\(\s*\$|\$_POST\s*\[\s*["\'](?:pass|password|pwd|cc|card)/i', $html ) ) {
			$s  += 3;
			$r[] = __( 'manda lo que se escribe por email o Telegram', 'optimizador-pro' );
		}
		if ( preg_match( '/eval\s*\(\s*(?:atob|unescape|base64_decode)|document\.write\s*\(\s*(?:atob|unescape)/i', $html ) ) {
			$s  += 2;
			$r[] = __( 'código ofuscado', 'optimizador-pro' );
		}
		if ( preg_match( '/name\s*=\s*["\']robots["\'][^>]*noindex|header\s*\(\s*["\']Location/i', $html ) ) {
			$s  += 1;
			$r[] = __( 'escondida de Google', 'optimizador-pro' );
		}
		return array(
			'score'   => $s,
			'reasons' => $r,
		);
	}

	/* =====================================================================
	 * Google Safe Browsing (¿Google marcó el sitio como peligroso?)
	 * ================================================================== */

	/**
	 * Consulta la lista negra de Google.
	 *
	 * @return array|WP_Error [ listed, threats ]
	 */
	public static function safe_browsing() {
		$key = OPRO_Settings::get( 'psi_key' );
		if ( ! $key ) {
			return new WP_Error( 'opro_guard', __( 'Falta la clave de API de Google (la misma de PageSpeed, en Ajustes).', 'optimizador-pro' ) );
		}
		$home    = home_url( '/' );
		$host    = (string) wp_parse_url( $home, PHP_URL_HOST );
		$entries = array( array( 'url' => $home ), array( 'url' => 'http://' . $host . '/' ) );
		$r       = wp_remote_post(
			'https://safebrowsing.googleapis.com/v4/threatMatches:find?key=' . rawurlencode( $key ),
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'client'     => array(
							'clientId'      => 'optimizador-pro',
							'clientVersion' => OPRO_VERSION,
						),
						'threatInfo' => array(
							'threatTypes'      => array( 'MALWARE', 'SOCIAL_ENGINEERING', 'UNWANTED_SOFTWARE', 'POTENTIALLY_HARMFUL_APPLICATION' ),
							'platformTypes'    => array( 'ANY_PLATFORM' ),
							'threatEntryTypes' => array( 'URL' ),
							'threatEntries'    => $entries,
						),
					)
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$json = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( 200 !== $code ) {
			$msg = isset( $json['error']['message'] ) ? (string) $json['error']['message'] : '';
			if ( 403 === $code || false !== stripos( $msg, 'not been used' ) || false !== stripos( $msg, 'disabled' ) ) {
				return new WP_Error( 'opro_guard', __( 'Tu clave todavía no tiene habilitada la "Safe Browsing API". Entrá a Google Cloud → APIs y servicios → Biblioteca → buscá "Safe Browsing API" → Habilitar (en el mismo proyecto de la clave de PageSpeed).', 'optimizador-pro' ) );
			}
			/* translators: 1: code, 2: message */
			return new WP_Error( 'opro_guard', sprintf( __( 'Google respondió %1$d: %2$s', 'optimizador-pro' ), $code, $msg ) );
		}
		$threats = array();
		foreach ( (array) ( $json['matches'] ?? array() ) as $m ) {
			$threats[] = (string) $m['threatType'];
		}
		$res = array(
			'time'    => time(),
			'listed'  => (bool) $threats,
			'threats' => array_values( array_unique( $threats ) ),
		);
		update_option( 'opro_gsb', $res, false );
		return $res;
	}

	/* =====================================================================
	 * DNS (por DNS sobre HTTPS: no depende de las funciones del hosting)
	 * ================================================================== */

	/**
	 * Dominio del sitio (sin www).
	 *
	 * @return string
	 */
	public static function domain() {
		return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	}

	/**
	 * Consulta DNS.
	 *
	 * @param string $name Nombre.
	 * @param string $type Tipo (A, AAAA, MX, NS, TXT, CAA, DS).
	 * @return array|WP_Error [ data[], ad ]
	 */
	public static function dns( $name, $type ) {
		$ck  = 'opro_dns_' . md5( $name . $type );
		$hit = wp_cache_get( $ck, 'opro' );
		if ( false !== $hit ) {
			return $hit;
		}
		$codes = array(
			'A'     => 1,
			'NS'    => 2,
			'CNAME' => 5,
			'MX'    => 15,
			'TXT'   => 16,
			'AAAA'  => 28,
			'DS'    => 43,
			'CAA'   => 257,
		);
		$tries = array(
			array( 'https://dns.google/resolve?name=' . rawurlencode( $name ) . '&type=' . $type, array() ),
			array( 'https://cloudflare-dns.com/dns-query?name=' . rawurlencode( $name ) . '&type=' . $type, array( 'Accept' => 'application/dns-json' ) ),
		);
		$json = null;
		foreach ( $tries as $t ) {
			$r = wp_remote_get(
				$t[0],
				array(
					'timeout' => 8,
					'headers' => $t[1],
				)
			);
			if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
				$json = json_decode( (string) wp_remote_retrieve_body( $r ), true );
				if ( is_array( $json ) ) {
					break;
				}
			}
		}
		if ( ! is_array( $json ) ) {
			// Último recurso: el resolvedor del hosting.
			$map = array(
				'A'    => DNS_A,
				'AAAA' => DNS_AAAA,
				'MX'   => DNS_MX,
				'NS'   => DNS_NS,
				'TXT'  => DNS_TXT,
			);
			if ( ! isset( $map[ $type ] ) || ! function_exists( 'dns_get_record' ) ) {
				return new WP_Error( 'opro_guard', __( 'No se pudo consultar el DNS.', 'optimizador-pro' ) );
			}
			$rec  = @dns_get_record( $name, $map[ $type ] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$data = array();
			foreach ( (array) $rec as $x ) {
				$data[] = isset( $x['ip'] ) ? $x['ip'] : ( isset( $x['ipv6'] ) ? $x['ipv6'] : ( isset( $x['target'] ) ? ( isset( $x['pri'] ) ? $x['pri'] . ' ' : '' ) . $x['target'] : ( isset( $x['txt'] ) ? $x['txt'] : '' ) ) );
			}
			$out = array(
				'data' => array_values( array_filter( $data ) ),
				'ad'   => null,
			);
			wp_cache_set( $ck, $out, 'opro', 300 );
			return $out;
		}
		$data = array();
		foreach ( (array) ( $json['Answer'] ?? array() ) as $a ) {
			if ( (int) $a['type'] === $codes[ $type ] ) {
				$d      = trim( (string) $a['data'] );
				$d      = 'TXT' === $type ? str_replace( '" "', '', trim( $d, '"' ) ) : rtrim( $d, '.' );
				$data[] = $d;
			}
		}
		sort( $data );
		$out = array(
			'data' => $data,
			'ad'   => ! empty( $json['AD'] ),
		);
		wp_cache_set( $ck, $out, 'opro', 300 );
		return $out;
	}

	/**
	 * Foto de los registros importantes.
	 *
	 * @return array|WP_Error
	 */
	public static function dns_snapshot() {
		$d   = self::domain();
		$out = array();
		foreach ( array( array( $d, 'A' ), array( $d, 'AAAA' ), array( 'www.' . $d, 'A' ), array( $d, 'MX' ), array( $d, 'NS' ) ) as $q ) {
			$r = self::dns( $q[0], $q[1] );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$out[ $q[1] . ' ' . $q[0] ] = $r['data'];
		}
		return $out;
	}

	/**
	 * Compara el DNS de hoy con la referencia guardada.
	 *
	 * @param bool $save_if_missing Guardar como referencia si no había.
	 * @return array|WP_Error [ changes[], base_time, now ]
	 */
	public static function dns_compare( $save_if_missing = true ) {
		$now = self::dns_snapshot();
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		$base = get_option( self::DNS );
		if ( ! is_array( $base ) || empty( $base['records'] ) ) {
			if ( $save_if_missing ) {
				update_option(
					self::DNS,
					array(
						'time'    => time(),
						'records' => $now,
					),
					false
				);
			}
			return array(
				'changes'   => array(),
				'base_time' => time(),
				'now'       => $now,
			);
		}
		$changes = array();
		foreach ( $now as $k => $v ) {
			$old = isset( $base['records'][ $k ] ) ? $base['records'][ $k ] : array();
			if ( $old !== $v ) {
				// Cloudflare y similares rotan IPs dentro de su red: si las nuevas siguen siendo del mismo /16 no se avisa.
				if ( 0 === strpos( $k, 'A ' ) && $old && $v && self::same_networks( $old, $v ) ) {
					continue;
				}
				$changes[] = array(
					'record' => $k,
					'old'    => $old,
					'new'    => $v,
				);
			}
		}
		return array(
			'changes'   => $changes,
			'base_time' => (int) $base['time'],
			'now'       => $now,
		);
	}

	/**
	 * ¿Todas las IPs nuevas están en las mismas redes /16 que las anteriores?
	 *
	 * @param array $old Antes.
	 * @param array $new Ahora.
	 * @return bool
	 */
	private static function same_networks( $old, $new ) {
		$net = function ( $ip ) {
			return implode( '.', array_slice( explode( '.', $ip ), 0, 2 ) );
		};
		$o = array_map( $net, $old );
		foreach ( $new as $ip ) {
			if ( ! in_array( $net( $ip ), $o, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Acepta el DNS actual como referencia.
	 *
	 * @return true|WP_Error
	 */
	public static function dns_accept() {
		$now = self::dns_snapshot();
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		update_option(
			self::DNS,
			array(
				'time'    => time(),
				'records' => $now,
			),
			false
		);
		return true;
	}

	/* =====================================================================
	 * Correo (que nadie mande emails haciéndose pasar por tu dominio) y DNSSEC
	 * ================================================================== */

	/**
	 * Revisa SPF, DKIM, DMARC, DNSSEC y CAA, con lo que hay que agregar.
	 *
	 * @return array|WP_Error
	 */
	public static function domain_check() {
		$d  = self::domain();
		$mx = self::dns( $d, 'MX' );
		if ( is_wp_error( $mx ) ) {
			return $mx;
		}
		$txt   = self::dns( $d, 'TXT' );
		$dmarc = self::dns( '_dmarc.' . $d, 'TXT' );
		$ds    = self::dns( $d, 'DS' );
		$caa   = self::dns( $d, 'CAA' );

		$mxs      = implode( ' ', $mx['data'] );
		$provider = '';
		$include  = '';
		$selectors = array( 'default', 'mail', 'dkim', 'selector1', 'selector2', 'k1', 's1', 's2' );
		if ( preg_match( '/google\.com|googlemail\.com/i', $mxs ) ) {
			$provider    = 'Google Workspace';
			$include     = 'include:_spf.google.com';
			$selectors   = array_merge( array( 'google' ), $selectors );
		} elseif ( preg_match( '/outlook\.com|protection\.outlook/i', $mxs ) ) {
			$provider    = 'Microsoft 365';
			$include     = 'include:spf.protection.outlook.com';
		} elseif ( preg_match( '/zoho/i', $mxs ) ) {
			$provider    = 'Zoho';
			$include     = 'include:zohomail.com';
			$selectors   = array_merge( array( 'zmail', 'zoho' ), $selectors );
		} elseif ( preg_match( '/hostinger/i', $mxs ) ) {
			$provider    = 'Hostinger';
			$include     = 'include:_spf.mail.hostinger.com';
			$selectors   = array_merge( array( 'hostingermail1', 'hostingermail-a' ), $selectors );
		} elseif ( $mx['data'] ) {
			$provider = __( 'el hosting', 'optimizador-pro' );
		}

		$out = array( 'domain' => $d, 'provider' => $provider, 'mx' => $mx['data'], 'items' => array() );

		// SPF.
		$spf = array_values(
			array_filter(
				is_wp_error( $txt ) ? array() : $txt['data'],
				function ( $t ) {
					return 0 === stripos( $t, 'v=spf1' );
				}
			)
		);
		$rec_spf = 'v=spf1 a mx' . ( $include ? ' ' . $include : '' ) . ' ~all';
		if ( ! $spf ) {
			$out['items']['spf'] = array( 'fail', __( 'SPF: no está. Cualquiera puede mandar emails como si fueran de tu dominio.', 'optimizador-pro' ), 'TXT @ "' . $rec_spf . '"' );
		} elseif ( count( $spf ) > 1 ) {
			$out['items']['spf'] = array( 'fail', __( 'SPF: hay dos registros y eso lo invalida. Uní todo en uno solo.', 'optimizador-pro' ), implode( ' | ', $spf ) );
		} elseif ( preg_match( '/[+?]all\b/i', $spf[0] ) || ! preg_match( '/[-~]all\b/i', $spf[0] ) ) {
			$out['items']['spf'] = array( 'warn', __( 'SPF: existe pero deja pasar a cualquiera (termina en +all, ?all o no tiene "all"). Cambialo para que termine en ~all.', 'optimizador-pro' ), $spf[0] );
		} else {
			$out['items']['spf'] = array( 'ok', __( 'SPF configurado.', 'optimizador-pro' ), $spf[0] );
		}

		// DMARC.
		$dm = array_values(
			array_filter(
				is_wp_error( $dmarc ) ? array() : $dmarc['data'],
				function ( $t ) {
					return 0 === stripos( $t, 'v=DMARC1' );
				}
			)
		);
		$rec_dm = 'TXT _dmarc "v=DMARC1; p=quarantine; rua=mailto:' . get_option( 'admin_email' ) . '"';
		if ( ! $dm ) {
			$out['items']['dmarc'] = array( 'fail', __( 'DMARC: no está. Es lo que les dice a Gmail y Outlook que rechacen los emails falsos con tu dominio.', 'optimizador-pro' ), $rec_dm );
		} elseif ( preg_match( '/p\s*=\s*none/i', $dm[0] ) ) {
			$out['items']['dmarc'] = array( 'warn', __( 'DMARC: está en modo "solo mirar" (p=none). Si los emails legítimos salen bien hace unas semanas, pasalo a p=quarantine.', 'optimizador-pro' ), $dm[0] );
		} else {
			$out['items']['dmarc'] = array( 'ok', __( 'DMARC configurado.', 'optimizador-pro' ), $dm[0] );
		}

		// DKIM (no se puede listar: se prueban los nombres más comunes).
		$found = '';
		foreach ( array_unique( $selectors ) as $sel ) {
			$k = self::dns( $sel . '._domainkey.' . $d, 'TXT' );
			if ( ! is_wp_error( $k ) && $k['data'] && preg_grep( '/v=DKIM1|k=rsa|p=/i', $k['data'] ) ) {
				$found = $sel;
				break;
			}
		}
		if ( $found ) {
			/* translators: %s: selector */
			$out['items']['dkim'] = array( 'ok', sprintf( __( 'DKIM configurado (selector "%s").', 'optimizador-pro' ), $found ), '' );
		} elseif ( $mx['data'] ) {
			/* translators: %s: provider */
			$out['items']['dkim'] = array( 'warn', sprintf( __( 'DKIM: no se encontró con los nombres más comunes. Activalo en el panel de correo de %s (te da un registro TXT para copiar en el DNS). Si ya lo tenés con otro nombre, ignorá este aviso.', 'optimizador-pro' ), $provider ), '' );
		}

		// Dominio sin correo: cerrarlo por completo.
		if ( ! $mx['data'] && ! $spf ) {
			$out['items']['spf'] = array( 'warn', __( 'Tu dominio no recibe correo. Igual conviene declarar que no manda ninguno, para que no lo usen en emails falsos.', 'optimizador-pro' ), 'TXT @ "v=spf1 -all"  +  TXT _dmarc "v=DMARC1; p=reject"' );
		}

		// DNSSEC.
		$has_ds = ! is_wp_error( $ds ) && $ds['data'];
		$out['items']['dnssec'] = $has_ds
			? array( 'ok', __( 'DNSSEC activo: las respuestas del DNS están firmadas y no se pueden falsificar.', 'optimizador-pro' ), '' )
			: array( 'warn', __( 'DNSSEC apagado: sin la firma, alguien podría falsificar las respuestas del DNS y mandar visitantes a otro servidor. Se activa en el registrador del dominio (NIC.ar, GoDaddy, etc.) o en Cloudflare con un clic.', 'optimizador-pro' ), '' );

		// CAA.
		$has_caa = ! is_wp_error( $caa ) && $caa['data'];
		$out['items']['caa'] = $has_caa
			? array( 'ok', __( 'CAA configurado: solo las autoridades indicadas pueden emitir certificados para tu dominio.', 'optimizador-pro' ), implode( ' | ', $caa['data'] ) )
			: array( 'info', __( 'CAA (opcional): limita quién puede emitir certificados SSL para tu dominio. Preguntale al hosting qué autoridad usa antes de agregarlo.', 'optimizador-pro' ), 'CAA @ 0 issue "letsencrypt.org"' );

		$out['time'] = time();
		update_option( 'opro_domain_check', $out, false );
		return $out;
	}

	/* =====================================================================
	 * Vigilante semanal
	 * ================================================================== */

	/**
	 * Hallazgos nuevos para el email semanal.
	 *
	 * @return string[]
	 */
	public static function weekly() {
		$new  = array();
		$prev = self::vulns();
		$seen = array();
		foreach ( (array) ( $prev['items'] ?? array() ) as $it ) {
			foreach ( $it['vulns'] as $v ) {
				$seen[ $it['slug'] . '|' . $v['title'] ] = true;
			}
		}
		$cur = self::vuln_check_all();
		foreach ( $cur['items'] as $it ) {
			foreach ( $it['vulns'] as $v ) {
				if ( ! isset( $seen[ $it['slug'] . '|' . $v['title'] ] ) ) {
					$lbl   = self::sev_label( $v['sev'] );
					$new[] = sprintf(
						/* translators: 1: component, 2: version, 3: severity, 4: title, 5: fix */
						__( 'Vulnerabilidad en %1$s %2$s (%3$s): %4$s. %5$s', 'optimizador-pro' ),
						$it['name'],
						$it['version'],
						$lbl[0],
						$v['title'],
						$v['unfixed'] ? __( 'Sin arreglo todavía: considerá desactivarlo.', 'optimizador-pro' ) : ( $v['fixed'] ? sprintf( /* translators: %s: version */ __( 'Actualizá a %s o superior.', 'optimizador-pro' ), $v['fixed'] ) : '' )
					);
				}
			}
		}
		$dns = self::dns_compare();
		if ( ! is_wp_error( $dns ) ) {
			foreach ( $dns['changes'] as $ch ) {
				/* translators: 1: record, 2: old, 3: new */
				$new[] = sprintf( __( 'Cambió el DNS %1$s: antes %2$s, ahora %3$s. Si no lo cambiaste vos o tu proveedor, revisá el acceso al registrador del dominio YA.', 'optimizador-pro' ), $ch['record'], $ch['old'] ? implode( ', ', $ch['old'] ) : '—', $ch['new'] ? implode( ', ', $ch['new'] ) : '—' );
			}
		}
		if ( OPRO_Settings::get( 'psi_key' ) ) {
			$gsb = self::safe_browsing();
			if ( ! is_wp_error( $gsb ) && $gsb['listed'] ) {
				/* translators: %s: threats */
				$new[] = sprintf( __( 'GOOGLE MARCÓ EL SITIO COMO PELIGROSO (%s). Los visitantes ven una pantalla roja. Corré el escáner de Seguridad y pedí la revisión en Search Console.', 'optimizador-pro' ), implode( ', ', $gsb['threats'] ) );
			}
		}
		$prev_ph = get_option( 'opro_phishing' );
		$known   = array();
		foreach ( (array) ( is_array( $prev_ph ) ? $prev_ph['files'] : array() ) as $f ) {
			$known[ $f['rel'] ] = true;
		}
		$ph = self::phishing_scan();
		foreach ( $ph['files'] as $f ) {
			if ( ! isset( $known[ $f['rel'] ] ) ) {
				/* translators: 1: file, 2: reasons */
				$new[] = sprintf( __( 'Posible página de phishing: %1$s (%2$s).', 'optimizador-pro' ), $f['rel'], implode( ', ', $f['reasons'] ) );
			}
		}
		return $new;
	}
}
