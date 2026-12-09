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
		set_site_transient( 'opro_update_manifest', $m ? $m : 0, $m ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $m;
	}

	/**
	 * Última Release de GitHub con el zip adjunto.
	 *
	 * @param string $repo usuario/repo.
	 * @return array|null
	 */
	private static function from_github( $repo ) {
		$r = wp_remote_get(
			'https://api.github.com/repos/' . $repo . '/releases/latest',
			array(
				'timeout' => 8,
				'headers' => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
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
			'sections'      => array(
				'changelog' => isset( $m['changelog'] ) ? wp_kses_post( (string) $m['changelog'] ) : '',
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
		$want = trailingslashit( $remote_source ) . dirname( plugin_basename( OPRO_FILE ) ) . '/';
		if ( ! $wp_filesystem || untrailingslashit( $source ) === untrailingslashit( $want ) ) {
			return $source;
		}
		if ( ! $wp_filesystem->exists( trailingslashit( $source ) . 'optimizador-pro.php' ) ) {
			return new WP_Error( 'opro_pkg', __( 'El zip de la actualización no parece ser de Optimizador Pro.', 'optimizador-pro' ) );
		}
		return $wp_filesystem->move( $source, $want ) ? $want : $source;
	}
}
