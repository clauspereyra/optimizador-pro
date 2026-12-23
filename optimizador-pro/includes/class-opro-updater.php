<?php
/**
 * Actualizaciones propias.
 *
 * v1.8: el plugin no está en wordpress.org, así que busca versiones nuevas por su cuenta.
 * v2.9: la fuente por defecto es GitHub (repositorio público). Cada "Release" del
 * repositorio con el zip adjunto es una versión nueva: todos los sitios la ven en
 * Plugins y se actualizan con el botón de siempre. Sigue aceptando un update.json
 * propio si en Ajustes se escribe una dirección https://….json.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Actualizador.
 */
class OPRO_Updater {

	/** Host del encabezado "Update URI" (define el nombre del filtro de WordPress). */
	const HOST = 'condimo.com';
	/** Repositorio de GitHub de donde salen las versiones (usuario/repositorio). */
	const DEFAULT = 'clauspereyra/optimizador-pro';
	/** Dirección de antes (hasta 2.8.x): se trata como "por defecto". */
	const LEGACY = 'https://condimo.com/optimizador-pro/update.json';
	const OPTION = 'opro_update_url';
	/**
	 * Clave pública Ed25519 de las versiones oficiales (v2.9.1). Cada zip trae firma.json (la lista de archivos
	 * con su SHA-256) y firma.sig (la firma de esa lista). La clave privada no está en GitHub: aunque alguien
	 * tomara la cuenta, no puede publicar una versión que los sitios acepten.
	 */
	const PUBKEY = 'rPk1YX28cG1e5hmewxAYjzQKC5WUZos87BqLTocJv64=';

	/**
	 * Enganches.
	 */
	public static function init() {
		add_filter( 'update_plugins_' . self::HOST, array( __CLASS__, 'check' ), 10, 4 );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_folder' ), 10, 4 );
	}

	/**
	 * Fuente configurada: "usuario/repo" de GitHub, una dirección https://….json, o vacío (no buscar).
	 *
	 * @return string
	 */
	public static function url() {
		$u = get_option( self::OPTION, self::DEFAULT );
		if ( ! is_string( $u ) || self::LEGACY === trim( $u ) ) {
			return self::DEFAULT;
		}
		$u = trim( $u );
		if ( '' === $u ) {
			return '';
		}
		$repo = self::repo_of( $u );
		if ( '' !== $repo ) {
			return $repo;
		}
		return 0 === strpos( $u, 'https://' ) ? $u : self::DEFAULT;
	}

	/**
	 * Si el texto es un repo de GitHub (usuario/repo o https://github.com/usuario/repo), lo devuelve normalizado.
	 *
	 * @param string $s Texto.
	 * @return string
	 */
	public static function repo_of( $s ) {
		$s = trim( (string) $s );
		$s = preg_replace( '#^https?://(www\.)?github\.com/#i', '', $s );
		$s = preg_replace( '#(\.git)?/*$#i', '', $s );
		return preg_match( '#^[A-Za-z0-9][A-Za-z0-9-]{0,38}/[A-Za-z0-9._-]{1,100}$#', $s ) ? $s : '';
	}

	/**
	 * Datos de la última versión publicada (se guardan 6 horas).
	 *
	 * @param bool $fresh Sin caché.
	 * @return array|null Claves: version, package, homepage, changelog, tested, requires, requires_php.
	 */
	public static function manifest( $fresh = false ) {
		$src = self::url();
		if ( '' === $src ) {
			return null;
		}
		$c = $fresh ? false : get_site_transient( 'opro_update_manifest' );
		if ( false !== $c ) {
			return is_array( $c ) ? $c : null;
		}
		$repo = self::repo_of( $src );
		$m    = '' !== $repo ? self::from_github( $repo ) : self::from_json( $src );
		// v2.10: entre 5 h 30 y 6 h 30 (así los sitios no consultan todos a la misma hora).
		$ttl = $m ? 6 * HOUR_IN_SECONDS + wp_rand( -1800, 1800 ) : ( self::$retry_after ? self::$retry_after : HOUR_IN_SECONDS );
		set_site_transient( 'opro_update_manifest', $m ? $m : 0, $ttl );
		return $m;
	}

	/**
	 * Última Release de GitHub con el zip adjunto.
	 *
	 * @param string $repo usuario/repo.
	 * @return array|null
	 */
	private static function from_github( $repo ) {
		// v2.10: primero el update.json que publica cada Release. Se descarga como cualquier archivo, sin pasar por la API
		// de GitHub (que permite 60 consultas por hora por IP y en un hosting compartido se agota entre todos los sitios).
		$m = self::from_release_json( $repo );
		if ( $m ) {
			return $m;
		}
		$r = wp_remote_get(
			'https://api.github.com/repos/' . $repo . '/releases/latest',
			array(
				'timeout'    => 8,
				'user-agent' => 'OptimizadorPro/' . OPRO_VERSION . '; ' . home_url(),
				'headers'    => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		if ( in_array( $code, array( 403, 429 ), true ) ) {
			// Cupo agotado: se vuelve a probar cuando GitHub dice que se renueva (entre 5 min y 6 h).
			$reset             = (int) wp_remote_retrieve_header( $r, 'x-ratelimit-reset' );
			self::$retry_after = $reset > time() ? min( 6 * HOUR_IN_SECONDS, max( 5 * MINUTE_IN_SECONDS, $reset - time() + 60 ) ) : HOUR_IN_SECONDS;
			return null;
		}
		if ( 200 !== $code ) {
			return null;
		}
		$d = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $d ) || ! empty( $d['draft'] ) || ! empty( $d['prerelease'] ) || empty( $d['tag_name'] ) ) {
			return null;
		}
		$version = ltrim( (string) $d['tag_name'], 'vV' );
		if ( ! preg_match( '/^[0-9][0-9a-z.\-]*$/i', $version ) ) {
			return null;
		}
		// Solo se acepta un zip adjunto a una Release de ESTE repositorio (nada de descargas de terceros).
		$prefix  = 'https://github.com/' . $repo . '/releases/download/';
		$package = '';
		$assets  = isset( $d['assets'] ) && is_array( $d['assets'] ) ? $d['assets'] : array();
		foreach ( $assets as $a ) {
			$u    = isset( $a['browser_download_url'] ) ? (string) $a['browser_download_url'] : '';
			$name = isset( $a['name'] ) ? (string) $a['name'] : '';
			if ( 0 === stripos( $u, $prefix ) && preg_match( '/^optimizador-pro.*\.zip$/i', $name ) ) {
				$package = $u;
				break;
			}
		}
		if ( '' === $package ) {
			return null;
		}
		$body = isset( $d['body'] ) ? (string) $d['body'] : '';
		// Datos opcionales en el texto de la Release: "Requires PHP: 7.4", "Tested up to: 6.8", "Requires at least: 6.0".
		$meta = array();
		foreach ( array( 'requires_php' => 'Requires PHP', 'tested' => 'Tested up to', 'requires' => 'Requires at least' ) as $k => $label ) {
			if ( preg_match( '/^\s*' . preg_quote( $label, '/' ) . '\s*:\s*([0-9.]+)\s*$/mi', $body, $mm ) ) {
				$meta[ $k ] = $mm[1];
			}
		}
		return array_merge(
			array(
				'version'      => $version,
				'package'      => $package,
				'homepage'     => 'https://github.com/' . $repo,
				'changelog'    => '<h4>' . esc_html( $version ) . '</h4>' . self::md( $body ),
				'requires'     => '6.0',
				'requires_php' => '7.4',
				'tested'       => '',
			),
			$meta
		);
	}

	/**
	 * Segundos hasta reintentar cuando GitHub respondió "límite alcanzado" (0: lo de siempre).
	 *
	 * @var int
	 */
	private static $retry_after = 0;

	/**
	 * update.json adjunto a la última Release (v2.10).
	 *
	 * @param string $repo usuario/repo.
	 * @return array|null
	 */
	private static function from_release_json( $repo ) {
		$r = wp_remote_get(
			'https://github.com/' . $repo . '/releases/latest/download/update.json',
			array(
				'timeout'     => 8,
				'redirection' => 5,
				'user-agent'  => 'OptimizadorPro/' . OPRO_VERSION . '; ' . home_url(),
			)
		);
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return null;
		}
		$d = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $d ) || empty( $d['version'] ) || empty( $d['package'] ) ) {
			return null;
		}
		$version = ltrim( (string) $d['version'], 'vV' );
		$package = (string) $d['package'];
		// Solo un zip de una Release de ESTE repositorio.
		if ( ! preg_match( '/^[0-9][0-9a-z.\-]*$/i', $version ) || 0 !== stripos( $package, 'https://github.com/' . $repo . '/releases/download/' ) || ! preg_match( '#/optimizador-pro[^/]*\.zip$#i', $package ) ) {
			return null;
		}
		$m = array(
			'version'      => $version,
			'package'      => $package,
			'homepage'     => 'https://github.com/' . $repo,
			'changelog'    => '<h4>' . esc_html( $version ) . '</h4>' . self::md( isset( $d['changelog'] ) ? (string) $d['changelog'] : '' ),
			'description'  => isset( $d['description'] ) ? self::md( (string) $d['description'] ) : '',
			'requires'     => '6.0',
			'requires_php' => '7.4',
			'tested'       => '',
		);
		foreach ( array( 'requires', 'requires_php', 'tested' ) as $k ) {
			if ( isset( $d[ $k ] ) && preg_match( '/^[0-9.]+$/', (string) $d[ $k ] ) ) {
				$m[ $k ] = (string) $d[ $k ];
			}
		}
		if ( ! empty( $d['last_updated'] ) ) {
			$m['last_updated'] = sanitize_text_field( (string) $d['last_updated'] );
		}
		return $m;
	}

	/**
	 * update.json propio (modo de antes). El zip tiene que estar en el mismo dominio.
	 *
	 * @param string $url Dirección.
	 * @return array|null
	 */
	private static function from_json( $url ) {
		$r = wp_remote_get( $url, array( 'timeout' => 8 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return null;
		}
		$d    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		$same = is_array( $d ) && ! empty( $d['package'] ) && strtolower( (string) wp_parse_url( (string) $d['package'], PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( $same && ! empty( $d['version'] ) && 0 === strpos( (string) $d['package'], 'https://' ) && preg_match( '/^[0-9][0-9a-z.\-]*$/i', (string) $d['version'] ) ) {
			return $d;
		}
		return null;
	}

	/**
	 * Markdown mínimo a HTML para la ventana "Ver detalles".
	 *
	 * @param string $md Texto.
	 * @return string
	 */
	private static function md( $md ) {
		$out  = '';
		$list = false;
		foreach ( preg_split( '/\r\n|\r|\n/', $md ) as $line ) {
			$t = trim( $line );
			if ( preg_match( '/^(Requires PHP|Tested up to|Requires at least)\s*:/i', $t ) ) {
				continue;
			}
			$is_li = (bool) preg_match( '/^[-*]\s+(.*)$/', $t, $li );
			if ( $list && ! $is_li ) {
				$out .= '</ul>';
				$list = false;
			}
			if ( '' === $t ) {
				continue;
			}
			$is_h = '#' === $t[0] || (bool) preg_match( '/^=+\s*.+?\s*=+$/', $t );
			$raw  = $is_li ? $li[1] : trim( preg_replace( '/^#+\s*|^=+\s*|\s*=+$/', '', $t ) );
			$txt  = esc_html( $raw );
			$txt  = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $txt );
			$txt  = preg_replace( '/`(.+?)`/', '<code>$1</code>', $txt );
			if ( $is_li ) {
				$out .= ( $list ? '' : '<ul>' ) . '<li>' . $txt . '</li>';
				$list = true;
			} elseif ( $is_h ) {
				$out .= '<h4>' . $txt . '</h4>';
			} else {
				$out .= '<p>' . $txt . '</p>';
			}
		}
		return $out . ( $list ? '</ul>' : '' );
	}

	/**
	 * WordPress pregunta si hay versión nueva.
	 *
	 * @param array|false $update      Respuesta.
	 * @param array       $plugin_data Datos del plugin.
	 * @param string      $plugin_file Archivo.
	 * @param array       $locales     Idiomas.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file, $locales ) {
		if ( plugin_basename( OPRO_FILE ) !== $plugin_file ) {
			return $update;
		}
		$m = self::manifest();
		if ( ! $m ) {
			return $update;
		}
		return array(
			'id'           => 'optimizador-pro',
			'slug'         => 'optimizador-pro',
			'version'      => (string) $m['version'],
			'url'          => isset( $m['homepage'] ) ? (string) $m['homepage'] : 'https://condimo.com/',
			'package'      => (string) $m['package'],
			'tested'       => isset( $m['tested'] ) ? (string) $m['tested'] : '',
			'requires_php' => isset( $m['requires_php'] ) ? (string) $m['requires_php'] : '7.4',
			'requires'     => isset( $m['requires'] ) ? (string) $m['requires'] : '6.0',
			'autoupdate'   => false,
		);
	}

	/**
	 * Ventana "Ver detalles".
	 *
	 * @param false|object $res    Respuesta.
	 * @param string       $action Acción.
	 * @param object       $args   Argumentos.
	 * @return false|object
	 */
	public static function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'optimizador-pro' !== $args->slug ) {
			return $res;
		}
		$m = self::manifest();
		if ( ! $m ) {
			return $res;
		}
		return (object) array(
			'name'          => 'Optimizador Pro',
			'slug'          => 'optimizador-pro',
			'version'       => (string) $m['version'],
			'author'        => 'Condimo',
			'homepage'      => isset( $m['homepage'] ) ? (string) $m['homepage'] : 'https://condimo.com/',
			'requires'      => isset( $m['requires'] ) ? (string) $m['requires'] : '6.0',
			'tested'        => isset( $m['tested'] ) ? (string) $m['tested'] : '',
			'requires_php'  => isset( $m['requires_php'] ) ? (string) $m['requires_php'] : '7.4',
			'download_link' => (string) $m['package'],
			'last_updated'  => isset( $m['last_updated'] ) ? (string) $m['last_updated'] : '',
			'sections'      => array_filter(
				array(
					'description' => ! empty( $m['description'] ) ? wp_kses_post( (string) $m['description'] ) : wp_kses_post( __( 'Velocidad, SEO, visibilidad en buscadores con IA (GEO/AEO), medición y seguridad para WordPress, en un solo plugin.', 'optimizador-pro' ) ),
					'changelog'   => isset( $m['changelog'] ) ? wp_kses_post( (string) $m['changelog'] ) : '',
				)
			),
		);
	}

	/**
	 * Si el zip trae la carpeta con otro nombre (por ejemplo "optimizador-pro-main"),
	 * la renombra a la carpeta actual del plugin para que no quede instalado dos veces.
	 *
	 * @param string      $source        Carpeta descomprimida.
	 * @param string      $remote_source Carpeta temporal.
	 * @param WP_Upgrader $upgrader      Actualizador.
	 * @param array       $extra         Datos.
	 * @return string|WP_Error
	 */
	public static function fix_folder( $source, $remote_source, $upgrader, $extra = array() ) {
		if ( ! is_array( $extra ) || empty( $extra['plugin'] ) || plugin_basename( OPRO_FILE ) !== $extra['plugin'] ) {
			return $source;
		}
		global $wp_filesystem;
		if ( ! is_file( trailingslashit( $source ) . 'optimizador-pro.php' ) ) {
			return new WP_Error( 'opro_pkg', __( 'El zip de la actualización no parece ser de Optimizador Pro.', 'optimizador-pro' ) );
		}
		// v2.9.1: toda actualización de este plugin tiene que venir firmada (se revisa antes de reemplazar nada).
		$ok = self::verify_folder( $source );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$want = trailingslashit( $remote_source ) . dirname( plugin_basename( OPRO_FILE ) ) . '/';
		if ( ! $wp_filesystem || untrailingslashit( $source ) === untrailingslashit( $want ) ) {
			return $source;
		}
		return $wp_filesystem->move( $source, $want ) ? $want : $source;
	}

	/**
	 * ¿La lista de archivos tiene la firma oficial? (v2.13: también lo usa el escáner)
	 *
	 * @param string $json Contenido de firma.json.
	 * @param string $sig  Contenido de firma.sig.
	 * @return bool
	 */
	public static function signed( $json, $sig ) {
		$s = base64_decode( trim( $sig ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( '' === $json || false === $s || ! function_exists( 'sodium_crypto_sign_verify_detached' ) || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $s ) ) {
			return false;
		}
		try {
			return sodium_crypto_sign_verify_detached( $s, $json, base64_decode( self::PUBKEY, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Revisa la firma de una versión descomprimida (v2.9.1).
	 * Tiene que estar firma.json firmado con la clave oficial, y cada archivo tiene que coincidir con su SHA-256,
	 * sin archivos de más ni de menos.
	 *
	 * @param string $dir Carpeta del plugin descomprimida.
	 * @return true|WP_Error
	 */
	public static function verify_folder( $dir ) {
		if ( defined( 'OPRO_SKIP_UPDATE_SIGNATURE' ) && OPRO_SKIP_UPDATE_SIGNATURE ) {
			return true; // Solo para emergencias: se define a mano en wp-config.php.
		}
		$fail = function ( $why ) {
			if ( class_exists( 'OPRO_Activity' ) ) {
				OPRO_Activity::log( 'blocked', __( 'Actualización de Optimizador Pro rechazada: ', 'optimizador-pro' ) . $why, '' );
			}
			return new WP_Error( 'opro_sig', __( 'La actualización de Optimizador Pro no se instaló porque su firma no es válida', 'optimizador-pro' ) . ' (' . $why . '). ' . __( 'Puede ser un paquete alterado: no la instales a mano y avisale a Condimo.', 'optimizador-pro' ) );
		};
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return $fail( __( 'el servidor no tiene la extensión sodium de PHP', 'optimizador-pro' ) );
		}
		$dir  = trailingslashit( $dir );
		$json = is_file( $dir . 'firma.json' ) ? (string) file_get_contents( $dir . 'firma.json' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$sig  = is_file( $dir . 'firma.sig' ) ? base64_decode( trim( (string) file_get_contents( $dir . 'firma.sig' ) ), true ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( '' === $json || false === $sig || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $sig ) ) {
			return $fail( __( 'falta la firma', 'optimizador-pro' ) );
		}
		$pk = base64_decode( self::PUBKEY, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		try {
			$valid = sodium_crypto_sign_verify_detached( $sig, $json, $pk );
		} catch ( \Throwable $e ) {
			$valid = false;
		}
		if ( ! $valid ) {
			return $fail( __( 'la firma no corresponde a Condimo', 'optimizador-pro' ) );
		}
		$m = json_decode( $json, true );
		if ( ! is_array( $m ) || empty( $m['files'] ) || ! is_array( $m['files'] ) ) {
			return $fail( __( 'lista de archivos ilegible', 'optimizador-pro' ) );
		}
		// Una versión vieja firmada no puede volver a instalarse como "actualización" (bajaría a una versión con fallas ya corregidas).
		$ver = isset( $m['version'] ) ? (string) $m['version'] : '';
		if ( '' === $ver || version_compare( $ver, OPRO_VERSION, '<' ) ) {
			return $fail( __( 'es una versión anterior a la instalada', 'optimizador-pro' ) );
		}
		$found = array();
		$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( $f->isDir() ) {
				continue;
			}
			$rel = str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) ) );
			if ( 'firma.json' === $rel || 'firma.sig' === $rel ) {
				continue;
			}
			$found[ $rel ] = true;
			if ( ! isset( $m['files'][ $rel ] ) ) {
				return $fail( __( 'archivo de más: ', 'optimizador-pro' ) . $rel );
			}
			if ( ! hash_equals( (string) $m['files'][ $rel ], (string) hash_file( 'sha256', $f->getPathname() ) ) ) {
				return $fail( __( 'archivo modificado: ', 'optimizador-pro' ) . $rel );
			}
		}
		foreach ( array_keys( $m['files'] ) as $rel ) {
			if ( ! isset( $found[ $rel ] ) ) {
				return $fail( __( 'falta el archivo: ', 'optimizador-pro' ) . $rel );
			}
		}
		return true;
	}
}
