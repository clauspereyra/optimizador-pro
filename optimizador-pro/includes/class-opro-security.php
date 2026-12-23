<?php
/**
 * Seguridad: integridad de núcleo y plugins, escáner de código malicioso, base de datos,
 * usuarios, WP-Cron y cuarentena. Nunca ejecuta los archivos que analiza: solo los lee.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Security {

	const STATE_OPTION  = 'opro_sec_state';
	const IGNORE_OPTION = 'opro_sec_ignore';
	const MAX_FILES     = 80000;
	const MAX_READ      = 2097152; // 2 MB por archivo.
	const BATCH_SECONDS = 6;       // Por petición: corto para no saturar hosting compartido.

	/**
	 * Límite de tiempo para recorrer carpetas (0 = sin límite).
	 *
	 * @var float
	 */
	public static $walk_deadline = 0;

	/**
	 * ¿El último recorrido se cortó por tiempo?
	 *
	 * @var bool
	 */
	public static $walk_cut = false;

	/* =====================================================================
	 * Almacenamiento privado (informes, listas, cuarentena, foto del monitor)
	 * ================================================================== */

	/**
	 * Carpeta privada protegida dentro de uploads.
	 *
	 * @return string|WP_Error Ruta absoluta con barra final.
	 */
	public static function storage_dir() {
		$suffix = get_option( 'opro_sec_dir' );
		if ( ! $suffix ) {
			$suffix = wp_generate_password( 16, false, false );
			update_option( 'opro_sec_dir', $suffix, false );
		}
		$up = wp_upload_dir( null, false );
		if ( ! empty( $up['error'] ) ) {
			return new WP_Error( 'opro_sec', $up['error'] );
		}
		$dir = trailingslashit( $up['basedir'] ) . 'opro-private-' . preg_replace( '/[^A-Za-z0-9]/', '', $suffix ) . '/';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'opro_sec', __( 'No se pudo crear la carpeta privada del plugin dentro de uploads.', 'optimizador-pro' ) );
		}
		$guards = array(
			'.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $guards as $file => $content ) {
			if ( ! file_exists( $dir . $file ) ) {
				@file_put_contents( $dir . $file, $content ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		if ( ! is_dir( $dir . 'quarantine' ) ) {
			wp_mkdir_p( $dir . 'quarantine' );
		}
		foreach ( array( 'index.php', '.htaccess' ) as $file ) {
			if ( ! file_exists( $dir . 'quarantine/' . $file ) ) {
				@file_put_contents( $dir . 'quarantine/' . $file, $guards[ $file ] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		return $dir;
	}

	/**
	 * ¿La carpeta privada se puede leer desde la web? (Nginx o servidores que ignoran .htaccess)
	 *
	 * @param bool $force Volver a comprobar.
	 * @return bool|null null = no se pudo comprobar.
	 */
	public static function storage_exposed( $force = false ) {
		$st = self::state();
		if ( ! $force && isset( $st['exposed_checked'] ) && ( time() - (int) $st['exposed_checked'] ) < WEEK_IN_SECONDS ) {
			return isset( $st['exposed'] ) ? $st['exposed'] : null;
		}
		$dir = self::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return null;
		}
		$token = wp_generate_password( 12, false, false );
		@file_put_contents( $dir . 'canary.txt', $token ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$up  = wp_upload_dir( null, false );
		$url = trailingslashit( $up['baseurl'] ) . basename( untrailingslashit( $dir ) ) . '/canary.txt';
		$res = wp_remote_get(
			$url,
			array(
				'timeout'   => 10,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
		@unlink( $dir . 'canary.txt' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
		$exposed = is_wp_error( $res ) ? null : ( 200 === (int) wp_remote_retrieve_response_code( $res ) && false !== strpos( (string) wp_remote_retrieve_body( $res ), $token ) );
		self::set_state(
			array(
				'exposed'         => $exposed,
				'exposed_checked' => time(),
			)
		);
		return $exposed;
	}

	/**
	 * Guarda datos JSON comprimidos en la carpeta privada.
	 *
	 * @param string $name Nombre lógico.
	 * @param mixed  $data Datos.
	 * @return bool
	 */
	public static function put( $name, $data ) {
		$dir = self::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return false;
		}
		$json = wp_json_encode( $data, JSON_INVALID_UTF8_SUBSTITUTE );
		$raw  = function_exists( 'gzencode' ) ? gzencode( $json, 6 ) : $json;
		// Se guarda como .php que termina al ejecutarse: aunque la carpeta quedara expuesta, no se puede leer.
		return false !== @file_put_contents( $dir . sanitize_file_name( $name ) . '.php', "<?php exit; ?>\n" . base64_encode( $raw ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Lee datos guardados con put().
	 *
	 * @param string $name    Nombre lógico.
	 * @param mixed  $default Valor por defecto.
	 * @return mixed
	 */
	public static function get( $name, $default = null ) {
		$dir = self::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return $default;
		}
		$file = $dir . sanitize_file_name( $name ) . '.php';
		if ( ! is_readable( $file ) ) {
			return $default;
		}
		$raw  = (string) @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$nl   = strpos( $raw, "\n" );
		$raw  = false === $nl ? '' : (string) base64_decode( substr( $raw, $nl + 1 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$json = ( function_exists( 'gzdecode' ) && 0 === strpos( $raw, "\x1f\x8b" ) ) ? @gzdecode( $raw ) : $raw; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$data = json_decode( (string) $json, true );
		return null === $data ? $default : $data;
	}

	/**
	 * Estado resumido (fechas y conteos de la última verificación, escaneo, etc.).
	 *
	 * @return array
	 */
	public static function state() {
		$s = get_option( self::STATE_OPTION, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Actualiza claves del estado.
	 *
	 * @param array $values Valores.
	 */
	public static function set_state( $values ) {
		update_option( self::STATE_OPTION, array_merge( self::state(), $values ), false );
	}

	/* =====================================================================
	 * Raíces y recorrido de archivos
	 * ================================================================== */

	/**
	 * Raíz de la instalación (ABSPATH normalizado).
	 *
	 * @return string
	 */
	public static function root() {
		return trailingslashit( wp_normalize_path( ABSPATH ) );
	}

	/**
	 * Otros sitios WordPress de la misma cuenta (carpetas hermanas con wp-config.php).
	 *
	 * @return array Rutas absolutas con barra final.
	 */
	public static function sibling_roots() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$parent = trailingslashit( wp_normalize_path( dirname( untrailingslashit( ABSPATH ) ) ) );
		$out    = array();
		$cache  = array();
		if ( '/' === $parent || preg_match( '#^/(home|home\d*|var/www|srv|usr|Users)/$#', $parent ) || preg_match( '#^[A-Za-z]:/$#', $parent ) ) {
			return $cache; // Nunca recorrer las cuentas de otros usuarios del servidor.
		}
		$self = trailingslashit( wp_normalize_path( (string) realpath( ABSPATH ) ) );
		$items  = @scandir( $parent ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $items ) ) {
			return $out;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $parent . $item . '/';
			$real = realpath( $path );
			if ( @is_link( $parent . $item ) || ! $real || trailingslashit( wp_normalize_path( $real ) ) === $self || ! @is_dir( $path ) || ! @is_readable( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				continue; // Enlaces como "www" → public_html apuntan al mismo sitio.
			}
			if ( @file_exists( $path . 'wp-config.php' ) || @file_exists( $path . 'wp-load.php' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$out[] = $path;
			}
			if ( count( $out ) >= 15 ) {
				break;
			}
		}
		$cache = $out;
		return $out;
	}

	/**
	 * Raíces permitidas para analizar y poner en cuarentena.
	 *
	 * @return array
	 */
	public static function allowed_roots() {
		$cands = array( self::root() );
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$cands[] = get_home_path();
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$cands[] = WP_CONTENT_DIR;
		}
		$up = wp_upload_dir( null, false );
		if ( ! empty( $up['basedir'] ) ) {
			$cands[] = $up['basedir'];
		}
		$s = self::state();
		if ( ! empty( $s['scan_siblings'] ) ) {
			$cands = array_merge( $cands, self::sibling_roots() );
		}
		// Normalizar con realpath y quitar las que están contenidas en otra.
		$real = array();
		foreach ( $cands as $c ) {
			$r = realpath( (string) $c );
			if ( $r ) {
				$real[] = trailingslashit( wp_normalize_path( $r ) );
			}
		}
		$real = array_values( array_unique( $real ) );
		$out  = array();
		foreach ( $real as $r ) {
			$inside = false;
			foreach ( $real as $o ) {
				if ( $o !== $r && 0 === strpos( $r, $o ) ) {
					$inside = true;
				}
			}
			if ( ! $inside ) {
				$out[] = $r;
			}
		}
		return $out;
	}

	/**
	 * ¿La ruta está dentro de alguna raíz permitida? (resuelve enlaces simbólicos y "..")
	 *
	 * @param string $path Ruta.
	 * @return string|false Ruta real normalizada, o false.
	 */
	public static function safe_path( $path ) {
		if ( false !== strpos( (string) $path, "\0" ) ) {
			return false;
		}
		$real = realpath( (string) $path );
		if ( false === $real ) {
			return false;
		}
		$real = wp_normalize_path( $real );
		foreach ( self::allowed_roots() as $root ) {
			$r = realpath( $root );
			if ( $r && 0 === strpos( $real, trailingslashit( wp_normalize_path( $r ) ) ) ) {
				return $real;
			}
		}
		return false;
	}

	/**
	 * Carpetas que se omiten (cachés, la propia carpeta privada, control de versiones).
	 *
	 * @param string $path Ruta de carpeta normalizada con barra final.
	 * @return bool
	 */
	public static function skip_dir( $path, $for_scan = false ) {
		static $priv = null;
		if ( null === $priv ) {
			$d    = self::storage_dir();
			$priv = is_wp_error( $d ) ? '' : wp_normalize_path( $d );
		}
		if ( $priv && 0 === strpos( $path, $priv ) ) {
			return true;
		}
		if ( $for_scan ) {
			return false; // El escáner revisa todo (las cachés son escondites clásicos).
		}
		return (bool) preg_match( self::noisy_pattern(), $path );
	}

	/**
	 * Carpetas que cambian solas todo el tiempo (el monitor solo vigila el PHP que haya adentro).
	 *
	 * @return string
	 */
	public static function noisy_pattern() {
		return '#/wp-content/(cache|litespeed|et-cache|updraft|ai1wm-backups|backups-dup-lite|wflogs|upgrade-temp-backup|uploads/elementor/css|uploads/cache|uploads/wc-logs)/#i';
	}

	/**
	 * Lista archivos de una raíz (recursivo), con filtro.
	 *
	 * @param string   $root   Raíz.
	 * @param callable $filter Recibe (ruta, nombre) y devuelve bool.
	 * @param int      $limit  Máximo de archivos.
	 * @return array Rutas normalizadas.
	 */
	public static function walk( $root, $filter, $limit = self::MAX_FILES, $for_scan = false ) {
		$out   = array();
		$stack = array( trailingslashit( wp_normalize_path( $root ) ) );
		while ( $stack && count( $out ) < $limit ) {
			if ( self::$walk_deadline && microtime( true ) > self::$walk_deadline ) {
				self::$walk_cut = true; // Hosting lento: se corta para no llegar al error 504.
				break;
			}
			$dir   = array_pop( $stack );
			$items = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! is_array( $items ) ) {
				continue;
			}
			foreach ( $items as $item ) {
				if ( '.' === $item || '..' === $item ) {
					continue;
				}
				$path = $dir . $item;
				if ( @is_link( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					continue; // No se siguen enlaces simbólicos.
				}
				if ( @is_dir( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$sub = $path . '/';
					if ( ! self::skip_dir( $sub, $for_scan ) ) {
						$stack[] = $sub;
					}
				} elseif ( call_user_func( $filter, $path, $item ) ) {
					$out[] = $path;
					if ( count( $out ) >= $limit ) {
						break;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Ruta relativa legible.
	 *
	 * @param string $path Ruta absoluta.
	 * @return string
	 */
	public static function rel( $path ) {
		$path   = wp_normalize_path( $path );
		$parent = trailingslashit( wp_normalize_path( dirname( untrailingslashit( ABSPATH ) ) ) );
		if ( 0 === strpos( $path, self::root() ) ) {
			return substr( $path, strlen( self::root() ) );
		}
		if ( 0 === strpos( $path, $parent ) ) {
			return '../' . substr( $path, strlen( $parent ) );
		}
		return $path;
	}

	/* =====================================================================
	 * Integridad del núcleo
	 * ================================================================== */

	/**
	 * Verifica el núcleo de WordPress contra las sumas oficiales.
	 *
	 * @return array|WP_Error
	 */
	public static function check_core() {
		if ( ! function_exists( 'get_core_checksums' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}
		$version = get_bloginfo( 'version' );
		$locale  = get_locale();
		$sums    = get_core_checksums( $version, $locale ? $locale : 'en_US' );
		if ( ! is_array( $sums ) && 'en_US' !== $locale ) {
			$sums = get_core_checksums( $version, 'en_US' );
		}
		if ( ! is_array( $sums ) || ! $sums ) {
			return new WP_Error( 'opro_sec', __( 'No se pudieron obtener las sumas oficiales de WordPress.org (el servidor no tiene salida a internet o la versión no existe).', 'optimizador-pro' ) );
		}

		self::put( 'core-sums', array_fill_keys( array_keys( $sums ), 1 ) );
		self::put(
			'core-sums-md5',
			array(
				'version' => $version,
				'sums'    => $sums,
			)
		);
		$root     = self::root();
		$modified = array();
		$missing  = array();
		// Caché de md5 por tamaño y fecha: en verificaciones siguientes solo se vuelven a leer los archivos que cambiaron.
		// Se descarta a los 3 días para releer todo (un archivo alterado con el mismo tamaño y fecha no pasa desapercibido mucho tiempo).
		$cached    = self::get( 'core-hash-cache', array() );
		$fresh     = is_array( $cached ) && isset( $cached['time'], $cached['files'] ) && ( time() - (int) $cached['time'] ) < 3 * DAY_IN_SECONDS;
		$cache     = $fresh ? $cached['files'] : array();
		$new_cache = array();
		foreach ( $sums as $file => $md5 ) {
			if ( 0 === strpos( $file, 'wp-content/' ) ) {
				continue; // Temas y plugins por defecto se pueden borrar o actualizar.
			}
			$path = $root . $file;
			if ( ! file_exists( $path ) ) {
				$missing[] = $file;
				continue;
			}
			$key = (int) @filesize( $path ) . '|' . (int) @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( isset( $cache[ $file ] ) && 0 === strpos( $cache[ $file ], $key . '|' ) ) {
				$real = substr( $cache[ $file ], strlen( $key ) + 1 );
			} else {
				$real = (string) @md5_file( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			$new_cache[ $file ] = $key . '|' . $real;
			if ( $real !== $md5 ) {
				$modified[] = self::file_info( $path );
			}
		}
		self::put(
			'core-hash-cache',
			array(
				'time'  => $fresh ? (int) $cached['time'] : time(),
				'files' => $new_cache,
			)
		);

		// Archivos que no son de WordPress dentro de wp-admin y wp-includes.
		$unknown = array();
		foreach ( array( 'wp-admin', 'wp-includes' ) as $dir ) {
			$files = self::walk(
				$root . $dir,
				function () {
					return true;
				},
				30000
			);
			foreach ( $files as $f ) {
				$rel = substr( $f, strlen( $root ) );
				if ( ! isset( $sums[ $rel ] ) ) {
					$unknown[] = self::file_info( $f );
				}
			}
		}

		// Raíz: archivos y carpetas que no son de WordPress.
		$known_root_files = array( 'wp-config.php', '.htaccess', 'robots.txt', 'favicon.ico', '.user.ini', 'php.ini', 'error_log', 'llms.txt', 'sitemap.xml', 'ads.txt', 'app-ads.txt', 'web.config', '.well-known', 'humans.txt', 'security.txt', 'apple-touch-icon.png', 'browserconfig.xml', 'site.webmanifest', 'manifest.json', 'wordfence-waf.php', '.htaccess.bk', 'default.php' );
		$known_root_dirs  = array( 'wp-admin', 'wp-content', 'wp-includes', 'cgi-bin', '.well-known', '.tmb', '.quarantine' );
		$root_files       = array();
		$root_dirs        = array();
		$items            = @scandir( $root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		foreach ( (array) $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $root . $item;
			if ( is_dir( $path ) ) {
				if ( in_array( $item, $known_root_dirs, true ) ) {
					continue;
				}
				$is_wp    = file_exists( $path . '/wp-config.php' ) || file_exists( $path . '/wp-load.php' );
				$children = @scandir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$children = is_array( $children ) ? array_values( array_diff( $children, array( '.', '..' ) ) ) : array();
				$root_dirs[] = array(
					'name'     => $item,
					'mtime'    => (int) @filemtime( $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					'is_wp'    => $is_wp,
					'children' => array_slice( $children, 0, 8 ),
					'count'    => count( $children ),
				);
			} else {
				if ( isset( $sums[ $item ] ) || in_array( $item, $known_root_files, true ) || preg_match( '/^google[a-z0-9]+\.html$|^BingSiteAuth\.xml$|^yandex_[a-z0-9]+\.html$/i', $item ) ) {
					continue;
				}
				$root_files[] = self::file_info( $path );
			}
		}

		$logs    = array_values( array_filter( $unknown, array( __CLASS__, 'is_log_info' ) ) );
		$unknown = array_values( array_filter( $unknown, function ( $i ) { return ! self::is_log_info( $i ); } ) );
		$result = array(
			'time'       => time(),
			'version'    => $version,
			'logs'       => array_slice( $logs, 0, 300 ),
			'modified'   => $modified,
			'missing'    => array_slice( $missing, 0, 200 ),
			'unknown'    => array_slice( $unknown, 0, 300 ),
			'root_files' => $root_files,
			'root_dirs'  => $root_dirs,
		);
		self::put( 'integrity-core', $result );
		self::set_state(
			array(
				'core_time'   => time(),
				'core_issues' => count( $modified ) + count( $unknown ) + count( array_filter( $root_files, array( __CLASS__, 'is_code_file' ) ) ),
			)
		);
		return $result;
	}

	/**
	 * Repara los archivos del núcleo modificados o faltantes, de a poco (liviano para hosting compartido).
	 *
	 * Descarga cada archivo original desde core.svn.wordpress.org, lo valida contra la suma md5 oficial
	 * y recién entonces lo reemplaza (guardando una copia del anterior para poder deshacer).
	 *
	 * @param int $offset Desde qué archivo.
	 * @return array|WP_Error
	 */
	public static function repair_core( $offset ) {
		$chk = self::get( 'integrity-core', null );
		$sm  = self::get( 'core-sums-md5', null );
		if ( ! is_array( $chk ) || ! is_array( $sm ) || empty( $sm['sums'] ) ) {
			return new WP_Error( 'opro_sec', __( 'Primero verificá la integridad.', 'optimizador-pro' ) );
		}
		if ( get_bloginfo( 'version' ) !== $sm['version'] ) {
			return new WP_Error( 'opro_sec', __( 'WordPress cambió de versión desde la última verificación: volvé a verificar la integridad.', 'optimizador-pro' ) );
		}
		$list = array();
		foreach ( (array) $chk['modified'] as $f ) {
			$list[] = $f['path'];
		}
		foreach ( (array) $chk['missing'] as $f ) {
			$list[] = $f;
		}
		$list   = array_values( array_unique( $list ) );
		$total  = count( $list );
		$offset = max( 0, (int) $offset );
		$state  = 0 === $offset ? array(
			'fixed'  => array(),
			'failed' => array(),
			'backup' => array(),
		) : self::get( 'core-repair', array() );
		$state  = is_array( $state ) ? $state : array(
			'fixed'  => array(),
			'failed' => array(),
			'backup' => array(),
		);
		$root   = self::root();
		$start  = microtime( true );
		$i      = $offset;
		while ( $i < $total && ( microtime( true ) - $start ) < self::BATCH_SECONDS ) {
			$rel = $list[ $i ];
			$i++;
			if ( ! isset( $sm['sums'][ $rel ] ) || 0 === strpos( $rel, 'wp-content/' ) || false !== strpos( $rel, '..' ) || ! preg_match( '#^[A-Za-z0-9_./-]+$#', $rel ) ) {
				$state['failed'][ $rel ] = __( 'No figura en la lista oficial.', 'optimizador-pro' );
				continue;
			}
			$res = wp_safe_remote_get( 'https://core.svn.wordpress.org/tags/' . rawurlencode( $sm['version'] ) . '/' . str_replace( '%2F', '/', rawurlencode( $rel ) ), array( 'timeout' => 10 ) );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				$state['failed'][ $rel ] = __( 'No se pudo descargar de WordPress.org.', 'optimizador-pro' );
				continue;
			}
			$body = (string) wp_remote_retrieve_body( $res );
			if ( md5( $body ) !== $sm['sums'][ $rel ] ) {
				$state['failed'][ $rel ] = __( 'El original no coincide con la suma oficial (archivo de la versión traducida): se deja como está.', 'optimizador-pro' );
				continue;
			}
			$path = $root . $rel;
			if ( ! is_dir( dirname( $path ) ) && ! wp_mkdir_p( dirname( $path ) ) ) {
				$state['failed'][ $rel ] = __( 'No se pudo crear la carpeta.', 'optimizador-pro' );
				continue;
			}
			if ( file_exists( $path ) ) {
				$bk = 'corebak-' . md5( $rel );
				self::put(
					$bk,
					array(
						'rel'  => $rel,
						'data' => base64_encode( (string) file_get_contents( $path ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					)
				);
				$state['backup'][ $rel ] = $bk;
			}
			$tmp = $path . '.opro-tmp';
			if ( false === @file_put_contents( $tmp, $body ) || ! @rename( $tmp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.WP.AlternativeFunctions.rename_rename
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
				$state['failed'][ $rel ] = __( 'Sin permiso de escritura.', 'optimizador-pro' );
				continue;
			}
			$state['fixed'][] = $rel;
		}
		$finished = $i >= $total;
		self::put( 'core-repair', $state );
		if ( $finished ) {
			if ( $state['fixed'] ) {
				$fixed = array_flip( $state['fixed'] );
				$chk['modified'] = array_values(
					array_filter(
						(array) $chk['modified'],
						function ( $f ) use ( $fixed ) {
							return ! isset( $fixed[ $f['path'] ] );
						}
					)
				);
				$chk['missing']  = array_values( array_diff( (array) $chk['missing'], $state['fixed'] ) );
				self::put( 'integrity-core', $chk );
				$st = self::state();
				self::set_state( array( 'core_issues' => max( 0, (int) ( isset( $st['core_issues'] ) ? $st['core_issues'] : 0 ) - count( $state['fixed'] ) ) ) );
				/* translators: %d: count */
				OPRO_Changes::record( sprintf( __( 'Núcleo reparado: %d archivos reemplazados por los originales', 'optimizador-pro' ), count( $state['fixed'] ) ), 'corerepair', array( 'backup' => $state['backup'], 'created' => array_values( array_diff( $state['fixed'], array_keys( $state['backup'] ) ) ) ), array_slice( $state['fixed'], 0, 12 ) );
			}
			/* translators: 1: fixed, 2: failed */
			$msg = sprintf( __( 'Reparación terminada: %1$d archivos del núcleo reemplazados por los originales, %2$d sin reparar.', 'optimizador-pro' ), count( $state['fixed'] ), count( $state['failed'] ) );
			if ( $state['failed'] ) {
				$parts = array();
				foreach ( array_slice( $state['failed'], 0, 5, true ) as $rel => $why ) {
					$parts[] = $rel . ' (' . $why . ')';
				}
				$msg .= ' ' . implode( ' · ', $parts );
			}
			set_transient( 'opro_success_' . get_current_user_id(), $msg, 300 );
		}
		return array(
			'done'     => $i,
			'total'    => $total,
			'fixed'    => count( $state['fixed'] ),
			'finished' => $finished,
		);
	}

	/**
	 * Deshace una reparación: vuelve a poner los archivos anteriores.
	 *
	 * @param array $data [ backup => rel => clave, created => [ rel ] ].
	 * @return true
	 */
	public static function undo_repair( $data ) {
		$root = self::root();
		foreach ( (array) ( isset( $data['backup'] ) ? $data['backup'] : array() ) as $rel => $key ) {
			$bk = self::get( $key, null );
			if ( is_array( $bk ) && isset( $bk['data'] ) && $bk['rel'] === $rel && false === strpos( $rel, '..' ) ) {
				@file_put_contents( $root . $rel, base64_decode( $bk['data'] ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			}
		}
		foreach ( (array) ( isset( $data['created'] ) ? $data['created'] : array() ) as $rel ) {
			if ( false === strpos( $rel, '..' ) && file_exists( $root . $rel ) ) {
				@unlink( $root . $rel ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		return true;
	}

	/**
	 * ¿Un registro de archivo es código ejecutable?
	 *
	 * @param array $info Datos del archivo.
	 * @return bool
	 */
	public static function is_code_file( $info ) {
		return (bool) preg_match( '/\.(php\d?|phtml|phar|inc|cgi|pl|py|sh)$|^\.user\.ini$|^php\.ini$/i', $info['name'] );
	}

	/**
	 * Datos básicos de un archivo.
	 *
	 * @param string $path Ruta.
	 * @return array
	 */
	public static function file_info( $path ) {
		return array(
			'path'  => self::rel( $path ),
			'name'  => basename( $path ),
			'size'  => (int) @filesize( $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			'mtime' => (int) @filemtime( $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		);
	}

	/* =====================================================================
	 * Integridad de plugins (los publicados en WordPress.org)
	 * ================================================================== */

	/**
	 * Lista de plugins instalados para verificar.
	 *
	 * @return array [ slug, name, version, file ]
	 */
	public static function plugin_list() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = array();
		foreach ( get_plugins() as $file => $data ) {
			$slug = dirname( $file );
			if ( '.' === $slug ) {
				continue; // Plugins de un solo archivo: no hay sumas publicadas.
			}
			$out[] = array(
				'slug'    => $slug,
				'name'    => wp_strip_all_tags( $data['Name'] ),
				'version' => $data['Version'],
				'file'    => $file,
			);
		}
		return $out;
	}

	/**
	 * Verifica un plugin contra las sumas de WordPress.org.
	 *
	 * @param string $slug Carpeta del plugin.
	 * @return array|WP_Error
	 */
	public static function check_plugin( $slug ) {
		$slug = preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $slug );
		$info = null;
		foreach ( self::plugin_list() as $p ) {
			if ( $p['slug'] === $slug ) {
				$info = $p;
				break;
			}
		}
		if ( ! $info ) {
			return new WP_Error( 'opro_sec', __( 'Plugin no encontrado.', 'optimizador-pro' ) );
		}
		$result = array(
			'slug'     => $slug,
			'name'     => $info['name'],
			'version'  => $info['version'],
			'status'   => 'ok',
			'modified' => array(),
			'unknown'  => array(),
		);
		$url = 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode( $slug ) . '/' . rawurlencode( $info['version'] ) . '.json';
		$res = wp_remote_get( $url, array( 'timeout' => 20 ) );
		if ( is_wp_error( $res ) ) {
			$result['status'] = 'error';
			$result['note']   = $res->get_error_message();
		} elseif ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			$result['status'] = 'unverifiable'; // No está en WordPress.org (premium o descargado de otro lado).
		} else {
			$body  = json_decode( wp_remote_retrieve_body( $res ), true );
			$files = isset( $body['files'] ) && is_array( $body['files'] ) ? $body['files'] : array();
			$dir   = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) ) . $slug . '/';
			foreach ( $files as $rel => $sums ) {
				$path = $dir . $rel;
				if ( ! file_exists( $path ) ) {
					continue;
				}
				$md5s = isset( $sums['md5'] ) ? (array) $sums['md5'] : array();
				if ( $md5s && ! OPRO_Integrity::soft( $rel ) && ! in_array( md5_file( $path ), $md5s, true ) ) {
					$result['modified'][] = self::file_info( $path );
				}
			}
			$code = self::walk(
				$dir,
				function ( $p, $name ) {
					return (bool) preg_match( '/\.(php\d?|phtml|phar|inc)$/i', $name );
				},
				20000,
				true // v2.13: sin saltear las carpetas de caché que haya dentro del plugin.
			);
			foreach ( $code as $f ) {
				$rel = substr( $f, strlen( $dir ) );
				if ( ! isset( $files[ $rel ] ) ) {
					$result['unknown'][] = self::file_info( $f );
				}
			}
			$result = OPRO_Integrity::accept( $result ); // v2.13: sin lo que el dueño ya marcó como propio.
		}
		$all          = self::get( 'integrity-plugins', array() );
		$all          = is_array( $all ) ? $all : array();
		$all[ $slug ] = $result;
		self::put( 'integrity-plugins', $all );
		return $result;
	}

	/**
	 * Marca el fin de la verificación de plugins.
	 */
	public static function finish_plugins() {
		$all     = self::get( 'integrity-plugins', array() );
		$changed = 0;
		foreach ( (array) $all as $p ) {
			if ( 'changed' === $p['status'] ) {
				$changed++;
			}
		}
		self::set_state(
			array(
				'plugins_time'    => time(),
				'plugins_changed' => $changed,
			)
		);
	}

	/* =====================================================================
	 * Escáner de código malicioso (por lotes)
	 * ================================================================== */

	/**
	 * Firmas: [ id, expresión, gravedad, descripción ].
	 *
	 * @return array
	 */
	public static function signatures() {
		return array(
			array( 'eval_decode', OPRO_Sig::x( '/\b(~ev~|~as~)\s*\(\s*(?:@\s*)?(~b6~|~gi~|~gu~|~gd~|~r1~|strrev|hex2bin|~cu~)\s*\(/i' ), 'critico', __( 'Ejecuta código ofuscado (eval + decodificación)', 'optimizador-pro' ) ),
			array( 'nested_decode', OPRO_Sig::x( '/(~gi~|~gu~|~gd~)\s*\(\s*(?:@\s*)?(~b6~|~r1~)\s*\(/i' ), 'alto', __( 'Código comprimido y codificado (típico de malware)', 'optimizador-pro' ) ),
			array( 'request_exec', OPRO_Sig::x( '/\b(~ev~|~as~|system|exec|~se~|~pa~|~po~|~pr~|~pe~)\s*\(\s*(?:@\s*)?(?:stripslashes\s*\(\s*)?\$_(GET|POST|REQUEST|COOKIE|SERVER|FILES)\b/i' ), 'critico', __( 'Ejecuta lo que llega en la petición (puerta trasera)', 'optimizador-pro' ) ),
			array( 'request_func', '/\$_(GET|POST|REQUEST|COOKIE)\s*\[\s*[\'"][^\'"]{1,40}[\'"]\s*\]\s*\(/', 'critico', __( 'Llama una función elegida por el visitante (puerta trasera)', 'optimizador-pro' ) ),
			array( 'preg_e', '/preg_replace\s*\(\s*([\'"])(.).{0,200}?\2[imsxuADSUXJ]*e[imsxuADSUXJ]*\1\s*,/', 'alto', __( 'preg_replace con modificador /e (ejecución de código)', 'optimizador-pro' ) ),
			array( 'shell_names', OPRO_Sig::x( '/(~fm~|~ws~|~wv~|~c9~|~cb~|~r5~|~b3~|~ix~|~af~|~al~(?:\s|-)?Shell|~ad~|~xl~|~ms~|Uname:\s*<|~mj~|~hx~|~ob~)/i' ), 'critico', __( 'Firma de una web shell conocida', 'optimizador-pro' ) ),
			array( 'upload_shell', '/move_uploaded_file\s*\([^;]{0,200}\$_FILES[^;]{0,300};[\s\S]{0,400}(?:echo|print)/i', 'medio', __( 'Formulario que sube archivos (revisar si es legítimo)', 'optimizador-pro' ) ),
			array( 'write_decoded', OPRO_Sig::x( '/(file_put_contents|fwrite|fputs)\s*\([^;]{0,300}(~b6~|~gi~|~r1~|hex2bin)\s*\(/i' ), 'alto', __( 'Escribe archivos con contenido decodificado (reinfección)', 'optimizador-pro' ) ),
			array( 'remote_write', '/(file_put_contents|fwrite)\s*\([^;]{0,200}(file_get_contents|curl_exec)\s*\(\s*[\'"]https?:\/\//i', 'alto', __( 'Descarga código de internet y lo guarda en el servidor', 'optimizador-pro' ) ),
			array( 'include_media', '/(include|require)(_once)?\s*\(?\s*[\'"][^\'"\n]{1,200}\.(ico|png|jpe?g|gif|txt|log|svg|css|zip|bak)[\'"]/i', 'alto', __( 'Incluye como PHP un archivo con extensión de imagen o texto', 'optimizador-pro' ) ),
			array( 'hex_obfuscation', '/(?:\\\\x[0-9a-fA-F]{2}){40,}/', 'alto', __( 'Cadena larga ofuscada en hexadecimal', 'optimizador-pro' ) ),
			array( 'chr_chain', '/(?:chr\s*\(\s*\d+\s*\)\s*\.\s*){20,}/i', 'alto', __( 'Cadena construida con chr() (ofuscación)', 'optimizador-pro' ) ),
			array( 'globals_obf', '/\$\{?\s*["\']\\\\x[0-9a-f]{2}/i', 'alto', __( 'Variables con nombres ofuscados', 'optimizador-pro' ) ),
			array( 'create_fn', OPRO_Sig::x( '/~cf~\s*\(\s*[\'"][\'"]\s*,\s*\$/i' ), 'medio', __( 'Función creada con código variable', 'optimizador-pro' ) ),
			array( 'long_b64', '/[\'"][A-Za-z0-9+\/]{2000,}={0,2}[\'"]/', 'medio', __( 'Bloque base64 muy largo dentro de PHP', 'optimizador-pro' ) ),
			array( 'spam_injection', '/(viagra|cialis|casino online|slot gacor|judi online|replica watches|payday loan)/i', 'medio', __( 'Texto de spam (posible inyección SEO)', 'optimizador-pro' ) ),
			array( 'auto_prepend', OPRO_Sig::x( '/~ap~\s*=?\s*\S+/i' ), 'critico', __( 'auto_prepend_file: inyecta un archivo en cada petición', 'optimizador-pro' ) ),
			array( 'js_injection', OPRO_Sig::x( '/(String\.~fc~\(\s*(?:\d+\s*,\s*){30,}|~ev~\(function\(p,a,c,k,e,|document\.write\(~un~\(|atob\(\s*[\'"][A-Za-z0-9+\/]{200,})/i' ), 'alto', __( 'JavaScript ofuscado inyectado', 'optimizador-pro' ) ),
		);
	}

	/**
	 * ¿Este archivo entra en el escaneo?
	 *
	 * @param string $path Ruta.
	 * @param string $name Nombre.
	 * @return bool
	 */
	public static function scan_filter( $path, $name ) {
		if ( preg_match( '/\.(php\d?|phtml|phar|inc|cgi|pl|py|sh|suspected)$/i', $name ) ) {
			return true;
		}
		if ( preg_match( '/^(\.htaccess|\.user\.ini|php\.ini)$/i', $name ) ) {
			return true;
		}
		// .ico en cualquier lado (escondite clásico de PHP) y dobles extensiones tipo foto.php.jpg.
		if ( preg_match( '/\.ico$|\.php\d?\./i', $name ) ) {
			return true;
		}
		// JS y HTML en la raíz o fuera de wp-content (inyecciones).
		if ( preg_match( '/\.(js|html?)$/i', $name ) && false === strpos( $path, '/wp-content/' ) && false === strpos( $path, '/wp-includes/' ) && false === strpos( $path, '/wp-admin/' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Inicia un escaneo: arma la lista de archivos.
	 *
	 * @param bool $siblings Incluir otros sitios de la cuenta.
	 * @return array
	 */
	public static function scan_start( $siblings ) {
		self::set_state( array( 'scan_siblings' => (bool) $siblings ) );
		$roots               = self::allowed_roots();
		self::$walk_deadline = microtime( true ) + 20;
		self::$walk_cut      = false;
		$self  = wp_normalize_path( __FILE__ );
		$files = array();
		foreach ( $roots as $root ) {
			$files = array_merge( $files, self::walk( $root, array( __CLASS__, 'scan_filter' ), self::MAX_FILES - count( $files ), true ) );
			if ( count( $files ) >= self::MAX_FILES ) {
				break;
			}
		}
		// Este archivo contiene las firmas como texto: es lo único que se excluye (se revisa aparte contra su firma).
		$files = array_values(
			array_filter(
				$files,
				function ( $f ) use ( $self ) {
					return $f !== $self;
				}
			)
		);
		$cut                 = self::$walk_cut;
		self::$walk_deadline = 0;
		if ( ! $files ) {
			return new WP_Error( 'opro_sec', __( 'No se encontró ningún archivo para escanear. Puede ser una restricción del hosting (open_basedir) para leer las carpetas del sitio.', 'optimizador-pro' ) );
		}
		// En base64 para no perder nombres de archivo que no son UTF-8 (un truco para esconderse).
		if ( ! self::put( 'scan-queue', array_map( 'base64_encode', $files ) ) ) {
			return new WP_Error( 'opro_sec', __( 'No se pudo guardar la lista de archivos en la carpeta privada del plugin (uploads sin permiso de escritura o sin espacio en el hosting).', 'optimizador-pro' ) );
		}
		self::put(
			'scan-results',
			array(
				'time'     => time(),
				'roots'    => array_map( array( __CLASS__, 'rel' ), $roots ),
				'total'    => count( $files ),
				'done'     => 0,
				'findings' => array(),
				'finished' => false,
				'partial'  => $cut,
			)
		);
		return array(
			'total'   => count( $files ),
			'roots'   => count( $roots ),
			'partial' => $cut,
		);
	}

	/**
	 * Procesa el siguiente lote.
	 *
	 * @param int $offset Desde qué archivo.
	 * @return array|WP_Error
	 */
	public static function scan_batch( $offset ) {
		$queue   = self::get( 'scan-queue', array() );
		$results = self::get( 'scan-results', null );
		if ( ! is_array( $queue ) || ! is_array( $results ) ) {
			return new WP_Error( 'opro_sec', __( 'No hay un escaneo en curso. Volvé a iniciarlo.', 'optimizador-pro' ) );
		}
		$offset  = max( 0, (int) $offset );
		$start   = microtime( true );
		$total   = count( $queue );
		$sigs    = self::signatures();
		$ignored = get_option( self::IGNORE_OPTION, array() );
		$ignored = is_array( $ignored ) ? $ignored : array();
		$i       = $offset;
		while ( $i < $total && ( microtime( true ) - $start ) < self::BATCH_SECONDS ) {
			$path = (string) base64_decode( $queue[ $i ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$i++;
			if ( ! @is_readable( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				continue;
			}
			$finding = self::scan_file( $path, $sigs );
			if ( $finding ) {
				if ( isset( $ignored[ $finding['path'] ] ) && $ignored[ $finding['path'] ] === $finding['md5'] ) {
					continue;
				}
				$results['findings'][] = $finding;
			}
		}
		$results['done'] = $i;
		if ( $i >= $total ) {
			$results['finished'] = true;
			// v2.13: lo que las firmas no pueden mirar (el propio plugin y la carpeta privada).
			foreach ( OPRO_Integrity::blind_spots() as $b ) {
				if ( ! isset( $ignored[ $b['path'] ] ) || $ignored[ $b['path'] ] !== $b['md5'] ) {
					$results['findings'][] = $b;
				}
			}
			$rank                = array( 'critico' => 0, 'alto' => 1, 'medio' => 2, 'bajo' => 3 );
			usort(
				$results['findings'],
				function ( $a, $b ) use ( $rank ) {
					return $rank[ $a['sev'] ] - $rank[ $b['sev'] ];
				}
			);
			$crit = 0;
			foreach ( $results['findings'] as $f ) {
				if ( in_array( $f['sev'], array( 'critico', 'alto' ), true ) ) {
					$crit++;
				}
			}
			/* translators: 1: files, 2: findings, 3: serious */
			$msg = sprintf( __( 'Escaneo terminado: %1$d archivos revisados, %2$d hallazgos (%3$d graves).', 'optimizador-pro' ), $total, count( $results['findings'] ), $crit );
			if ( ! empty( $results['partial'] ) ) {
				$msg .= ' ' . __( 'El hosting es lento y la lista de archivos se cortó a los 20 segundos: el escaneo es parcial. Desmarcá "otros sitios de la cuenta" o repetilo en otro horario.', 'optimizador-pro' );
			}
			set_transient( 'opro_success_' . get_current_user_id(), $msg, 300 );
			self::set_state(
				array(
					'scan_time'     => time(),
					'scan_findings' => count( $results['findings'] ),
					'scan_serious'  => $crit,
					'scan_files'    => $total,
				)
			);
		}
		self::put( 'scan-results', $results );
		return array(
			'done'     => $i,
			'total'    => $total,
			'found'    => count( $results['findings'] ),
			'finished' => $results['finished'],
		);
	}

	/**
	 * Analiza un archivo (solo lectura).
	 *
	 * @param string $path Ruta.
	 * @param array  $sigs Firmas.
	 * @return array|null Hallazgo o null.
	 */
	public static function scan_file( $path, $sigs ) {
		$name    = basename( $path );
		$rel     = self::rel( $path );
		$reasons = array();
		$sev     = '';
		$snippet = '';
		$rank    = array( 'critico' => 0, 'alto' => 1, 'medio' => 2, 'bajo' => 3, '' => 9 );
		$raise   = function ( $s ) use ( &$sev, $rank ) {
			if ( $rank[ $s ] < $rank[ $sev ] ) {
				$sev = $s;
			}
		};

		$size    = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$content = (string) @file_get_contents( $path, false, null, 0, self::MAX_READ ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$is_php  = (bool) preg_match( '/\.(php\d?|phtml|phar|inc)$/i', $name );
		// Registros de Wordfence: guardan ataques bloqueados detrás de exit + __halt_compiler.
		if ( false !== strpos( $rel, 'wp-content/wflogs/' ) && preg_match( '/^<\?php\s+exit\([^)]*\);\s*__halt_compiler\(\);/', $content ) ) {
			return null;
		}
		if ( $size > self::MAX_READ ) {
			$content .= "\n" . (string) @file_get_contents( $path, false, null, max( 0, $size - 262144 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( $is_php ) {
				$reasons[] = __( 'Archivo PHP de más de 2 MB (posible relleno para evadir escáneres)', 'optimizador-pro' );
				$sev       = 'medio';
			}
		}
		$has_php = false !== stripos( $content, '<?php' ) || ( false !== strpos( $content, '<?' ) && $is_php );

		// Reglas por ubicación.
		if ( $is_php && preg_match( '#(^|/)wp-content/uploads/#', $rel ) && ( $size > 200 || ! preg_match( '#^<\?php\s*(//\s*Silence is golden\.?)?\s*$#i', trim( $content ) ) ) ) {
			$reasons[] = __( 'Archivo PHP dentro de uploads (ahí solo debería haber imágenes y documentos)', 'optimizador-pro' );
			$raise( 'alto' );
		}
		if ( $is_php && 0 === strpos( $name, '.' ) ) {
			$reasons[] = __( 'Archivo PHP oculto (nombre que empieza con punto)', 'optimizador-pro' );
			$raise( 'alto' );
		}
		if ( ! $is_php && ( $has_php || false !== strpos( $content, '<?=' ) ) && preg_match( '/\.(ico|png|jpe?g|gif|webp|txt|js|css|html?)$/i', $name ) ) {
			$reasons[] = __( 'Contiene código PHP aunque su extensión no es .php', 'optimizador-pro' );
			$raise( 'critico' );
		}
		if ( preg_match( '#(^|/)wp-content/mu-plugins/#', $rel ) && $is_php ) {
			$reasons[] = __( 'Plugin "must-use": se ejecuta siempre y no aparece en la lista de plugins (verificá que lo reconozcas)', 'optimizador-pro' );
			$raise( 'bajo' );
		}

		foreach ( $sigs as $sig ) {
			if ( 'auto_prepend' === $sig[0] ) {
				if ( ! preg_match( '/^(\.htaccess|\.user\.ini|php\.ini)$/i', $name ) ) {
					continue;
				}
				if ( preg_match_all( '/^\s*(?:php_value\s+)?auto_(?:prepend|append)_file\s*=?\s*[\'"]?([^\s\'"]+)/im', $content, $mm ) ) {
					foreach ( $mm[1] as $target ) {
						$rt = realpath( $target );
						$rt = $rt ? wp_normalize_path( $rt ) : '';
						if ( 'none' === strtolower( $target ) || ( $rt && preg_match( '#/(wordfence-waf\.php|ninjafirewall/lib/firewall\.php)$#', $rt ) && 0 === strpos( $rt, self::root() ) ) ) {
							continue; // Firewall legítimo (Wordfence / NinjaFirewall).
						}
						/* translators: %s: file */
						$reasons[] = sprintf( __( 'auto_prepend_file: inyecta "%s" en cada petición', 'optimizador-pro' ), basename( $target ) );
						$raise( ( preg_match( '/\.php$/i', $target ) && false === strpos( $target, '/uploads/' ) ) ? 'alto' : 'critico' );
						break;
					}
				}
				continue;
			}
			if ( 'spam_injection' === $sig[0] && ! $is_php && ! preg_match( '/\.html?$/i', $name ) ) {
				continue;
			}
			if ( 'js_injection' !== $sig[0] && ! $is_php && ! $has_php && ! in_array( $sig[0], array( 'auto_prepend', 'spam_injection' ), true ) ) {
				continue;
			}
			if ( preg_match( $sig[1], $content, $m, PREG_OFFSET_CAPTURE ) ) {
				$reasons[] = $sig[3];
				$raise( $sig[2] );
				if ( '' === $snippet ) {
					$pos     = max( 0, $m[0][1] - 60 );
					$snippet = substr( $content, $pos, 260 );
				}
			}
		}

		// .htaccess con redirecciones a otros dominios condicionadas a buscadores o celulares (spam SEO).
		if ( '.htaccess' === $name && preg_match( '/RewriteCond[ \t]+%\{HTTP_(?:USER_AGENT|REFERER)\}[^\n]{0,300}?(?:google|bing|yahoo|android|iphone|mobile)[^\n]{0,300}\n(?:[ \t]*RewriteCond[^\n]*\n){0,5}[ \t]*RewriteRule[ \t][^\n]{0,500}https?:\/\//i', $content ) ) {
			$reasons[] = __( '.htaccess redirige a otro sitio según el buscador o el celular (spam SEO)', 'optimizador-pro' );
			$raise( 'critico' );
		}

		if ( ! $reasons ) {
			return null;
		}
		return array(
			'path'    => $rel,
			'abs'     => wp_normalize_path( $path ),
			'sev'     => $sev ? $sev : 'bajo',
			'reasons' => array_values( array_unique( $reasons ) ),
			'size'    => $size,
			'mtime'   => (int) @filemtime( $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			'md5'     => md5( $content ),
			'snippet' => self::clean_snippet( $snippet ),
		);
	}

	/**
	 * Fragmento legible (sin caracteres de control, acotado).
	 *
	 * @param string $s Texto.
	 * @return string
	 */
	private static function clean_snippet( $s ) {
		$s = preg_replace( '/[^\P{C}\n\t]/u', '?', (string) $s );
		if ( null === $s ) {
			$s = '';
		}
		return mb_substr( $s, 0, 260 );
	}

	/**
	 * ¿Es un registro de errores de PHP? (error_log, debug.log…, sin código PHP adentro).
	 *
	 * @param string $abs Ruta absoluta.
	 * @return bool
	 */
	public static function is_log_file( $abs ) {
		if ( ! preg_match( '/^(error_log|php_errorlog|php_error\.log|php_errors\.log|debug\.log)$/i', basename( (string) $abs ) ) ) {
			return false;
		}
		if ( ! is_file( $abs ) ) {
			return true;
		}
		$h = @fopen( $abs, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $h ) {
			return true;
		}
		$head = (string) fread( $h, 512 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		// Código disfrazado de log: empieza con <?php o no tiene ninguna línea con formato de log.
		return ! preg_match( '/^\s*<\?(php|=)?/i', $head );
	}

	/**
	 * Versión para file_info (usa la ruta relativa).
	 *
	 * @param array $info file_info.
	 * @return bool
	 */
	public static function is_log_info( $info ) {
		return is_array( $info ) && isset( $info['path'] ) && self::is_log_file( self::abs( $info['path'] ) );
	}

	/**
	 * Ruta absoluta a partir de la relativa que muestra el panel.
	 *
	 * @param string $rel Ruta relativa.
	 * @return string
	 */
	public static function abs( $rel ) {
		$rel = (string) $rel;
		if ( 0 === strpos( $rel, '../' ) ) {
			return trailingslashit( wp_normalize_path( dirname( untrailingslashit( ABSPATH ) ) ) ) . substr( $rel, 3 );
		}
		if ( preg_match( '#^(/|[A-Za-z]:/)#', $rel ) ) {
			return $rel;
		}
		return self::root() . $rel;
	}

	/**
	 * Borra un registro de errores de PHP (solo archivos con nombre de log y sin código).
	 *
	 * @param string $rel Ruta relativa.
	 * @return array|WP_Error
	 */
	public static function delete_log( $rel ) {
		$real = self::safe_path( self::abs( $rel ) );
		if ( ! $real || ! is_file( $real ) ) {
			self::forget_log( $rel );
			return array( 'size' => 0 );
		}
		if ( ! self::is_log_file( $real ) ) {
			return new WP_Error( 'opro_sec', __( 'Solo se pueden borrar así los registros de errores (error_log, debug.log). Para otros archivos usá la cuarentena.', 'optimizador-pro' ) );
		}
		$size = (int) filesize( $real );
		if ( ! @unlink( $real ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			return new WP_Error( 'opro_sec', __( 'No se pudo borrar (permisos del servidor).', 'optimizador-pro' ) );
		}
		self::forget_log( $rel );
		return array( 'size' => $size );
	}

	/**
	 * Quita un log ya borrado de los resultados guardados.
	 *
	 * @param string $rel Ruta relativa.
	 */
	private static function forget_log( $rel ) {
		$core = self::get( 'integrity-core', null );
		if ( ! is_array( $core ) ) {
			return;
		}
		$before = count( (array) $core['unknown'] );
		foreach ( array( 'logs', 'unknown', 'root_files' ) as $k ) {
			if ( ! empty( $core[ $k ] ) ) {
				$core[ $k ] = array_values(
					array_filter(
						$core[ $k ],
						function ( $i ) use ( $rel ) {
							return $i['path'] !== $rel;
						}
					)
				);
			}
		}
		self::put( 'integrity-core', $core );
		// Resultados de versiones anteriores contaban los logs como archivos desconocidos.
		if ( count( (array) $core['unknown'] ) < $before ) {
			$st = self::state();
			self::set_state( array( 'core_issues' => max( 0, (int) ( $st['core_issues'] ?? 0 ) - ( $before - count( (array) $core['unknown'] ) ) ) ) );
		}
	}

	/**
	 * Ignorar un hallazgo (mientras el archivo no cambie).
	 *
	 * @param string $rel Ruta relativa.
	 * @return bool
	 */
	public static function ignore( $rel ) {
		$results = self::get( 'scan-results', array() );
		foreach ( (array) ( $results['findings'] ?? array() ) as $k => $f ) {
			if ( $f['path'] === $rel ) {
				$list         = get_option( self::IGNORE_OPTION, array() );
				$list         = is_array( $list ) ? $list : array();
				$list[ $rel ] = $f['md5'];
				update_option( self::IGNORE_OPTION, array_slice( $list, -500, null, true ), false );
				unset( $results['findings'][ $k ] );
				$results['findings'] = array_values( $results['findings'] );
				self::put( 'scan-results', $results );
				return true;
			}
		}
		return false;
	}

	/* =====================================================================
	 * Base de datos, usuarios y WP-Cron
	 * ================================================================== */

	/**
	 * Revisa base de datos, administradores y tareas programadas.
	 *
	 * @return array
	 */
	public static function check_database() {
		global $wpdb;
		$out = array(
			'time'    => time(),
			'options' => array(),
			'posts'   => array(),
			'admins'  => array(),
			'cron'    => array(),
		);

		$patterns = array_map( array( 'OPRO_Sig', 'x' ), array( '%~ev~(%', '%~b6~(%', '%~gi~(%', '%String.~fc~(%', '%document.write(~un~%', '%<script%src=%http%', '%~aq~%' ) );
		$where    = implode( ' OR ', array_fill( 0, count( $patterns ), 'option_value LIKE %s' ) ); // Un %s por patrón: la cantidad de reemplazos coincide.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where trae un %s por patrón.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LEFT(option_value, 400) AS v FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND ( {$where} ) LIMIT 40", array_merge( array( $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%' ), $patterns ) ), ARRAY_A );
		$safe = array( 'opro_', 'rewrite_rules', 'wpcode_', 'litespeed', 'elementor_', 'rank_math', 'wpseo', 'wordfence', 'wf', 'itsec', 'cron', 'theme_mods_', 'widget_custom_html', 'astra-' );
		foreach ( (array) $rows as $r ) {
			$known = false;
			foreach ( $safe as $prefix ) {
				if ( 0 === strpos( $r['option_name'], $prefix ) ) {
					$known = true;
				}
			}
			$out['options'][] = array(
				'name'    => $r['option_name'],
				'snippet' => self::clean_snippet( $r['v'] ),
				'known'   => $known,
			);
		}

		$where = implode( ' OR ', array_fill( 0, 5, 'post_content LIKE %s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where trae los 5 %s.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_title, LEFT(post_content, 300) AS v FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','wpcode','elementor_snippet','customize_changeset') AND post_status <> 'trash' AND ( {$where} ) LIMIT 40", OPRO_Sig::x( '%~ev~(%' ), OPRO_Sig::x( '%String.~fc~(%' ), OPRO_Sig::x( '%document.write(~un~%' ), '%atob(%', '%<iframe%display:none%' ), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$out['posts'][] = array(
				'id'      => (int) $r['ID'],
				'type'    => $r['post_type'],
				'title'   => $r['post_title'],
				'snippet' => self::clean_snippet( $r['v'] ),
			);
		}

		$admins = get_users(
			array(
				'role__in' => array( 'administrator' ),
				'fields'   => array( 'ID', 'user_login', 'user_email', 'user_registered', 'display_name' ),
				'number'   => 100,
			)
		);
		if ( is_multisite() ) {
			foreach ( get_super_admins() as $login ) {
				$u = get_user_by( 'login', $login );
				if ( $u ) {
					$admins[] = $u;
				}
			}
		}
		$seen = array();
		foreach ( $admins as $u ) {
			if ( isset( $seen[ $u->ID ] ) ) {
				continue;
			}
			$seen[ $u->ID ] = true;
			$reg            = strtotime( $u->user_registered . ' UTC' );
			$out['admins'][] = array(
				'id'      => (int) $u->ID,
				'login'   => $u->user_login,
				'email'   => $u->user_email,
				'reg'     => $reg,
				'recent'  => $reg && ( time() - $reg ) < 30 * DAY_IN_SECONDS,
				'suspect' => (bool) preg_match( '/^(wp[-_]?(admin|update|core|support|config)|admin[0-9]+|support[0-9]*|system|root|backup|wordpress[0-9]*)$/i', $u->user_login ),
			);
		}

		$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$known = array( 'wp_', 'delete_expired_transients', 'recovery_mode_clean_expired_keys', 'wp_privacy', 'litespeed', 'elementor', 'rank_math', 'wpseo', 'action_scheduler', 'woocommerce', 'opro_', 'jetpack', 'updraft', 'wordfence', 'wf', 'astra', 'wpcode', 'akismet', 'wpforms', 'cf7' );
		foreach ( (array) $crons as $ts => $hooks ) {
			foreach ( (array) $hooks as $hook => $events ) {
				foreach ( (array) $events as $ev ) {
					$args_s = wp_json_encode( isset( $ev['args'] ) ? $ev['args'] : array() );
					$orphan = ! has_action( $hook );
					$famous = false;
					foreach ( $known as $k ) {
						if ( 0 === strpos( $hook, $k ) ) {
							$famous = true;
						}
					}
					$suspect = (bool) preg_match( '/^[a-f0-9]{12,}$|base64|eval|shell|wp_update_core_hook|wpcore_|_cron_job_[0-9a-f]{6,}/i', $hook ) || (bool) preg_match( '/https?:\/\/|base64|eval\(|<\?php/i', (string) $args_s );
					$out['cron'][] = array(
						'hook'     => $hook,
						'next'     => (int) $ts,
						'schedule' => isset( $ev['schedule'] ) && $ev['schedule'] ? $ev['schedule'] : __( 'una vez', 'optimizador-pro' ),
						'orphan'   => $orphan,
						'suspect'  => $suspect,
						'known'    => $famous,
						'args'     => mb_substr( (string) $args_s, 0, 200 ),
						'sig'      => md5( serialize( isset( $ev['args'] ) ? $ev['args'] : array() ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
					);
				}
			}
		}
		usort(
			$out['cron'],
			function ( $a, $b ) {
				return ( (int) $b['suspect'] * 2 + (int) $b['orphan'] ) - ( (int) $a['suspect'] * 2 + (int) $a['orphan'] );
			}
		);

		self::put( 'database', $out );
		$issues = count(
			array_filter(
				$out['options'],
				function ( $o ) {
					return ! $o['known'];
				}
			)
		) + count( $out['posts'] ) + count(
			array_filter(
				$out['admins'],
				function ( $a ) {
					return $a['suspect'];
				}
			)
		) + count(
			array_filter(
				$out['cron'],
				function ( $c ) {
					return $c['suspect'];
				}
			)
		);
		self::set_state(
			array(
				'db_time'   => time(),
				'db_issues' => $issues,
			)
		);
		return $out;
	}

	/* =====================================================================
	 * Cuarentena (reversible)
	 * ================================================================== */

	/**
	 * Elimina todas las ocurrencias de una tarea de WP-Cron (mismo nombre y argumentos).
	 *
	 * @param string $hook Nombre.
	 * @param string $sig  md5 de los argumentos.
	 * @return array|WP_Error
	 */
	public static function delete_cron( $hook, $sig ) {
		$hook = (string) $hook;
		if ( '' === $hook || 0 === strpos( $hook, 'opro_' ) ) {
			return new WP_Error( 'opro_sec', __( 'Esa tarea no se puede eliminar desde acá.', 'optimizador-pro' ) );
		}
		$crons   = _get_cron_array();
		$removed = array();
		foreach ( (array) $crons as $ts => $hooks ) {
			if ( empty( $hooks[ $hook ] ) ) {
				continue;
			}
			foreach ( $hooks[ $hook ] as $ev ) {
				$args = isset( $ev['args'] ) ? $ev['args'] : array();
				if ( md5( serialize( $args ) ) !== $sig ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
					continue;
				}
				wp_unschedule_event( $ts, $hook, $args );
				$removed[] = array(
					'ts'       => (int) $ts,
					'hook'     => $hook,
					'args'     => $args,
					'schedule' => isset( $ev['schedule'] ) ? $ev['schedule'] : false,
				);
			}
		}
		if ( ! $removed ) {
			return new WP_Error( 'opro_sec', __( 'La tarea ya no existe (puede que se haya ejecutado o borrado). Volvé a revisar.', 'optimizador-pro' ) );
		}
		// Sacarla también de la última revisión guardada.
		$db = self::get( 'database', null );
		if ( is_array( $db ) && isset( $db['cron'] ) ) {
			$db['cron'] = array_values(
				array_filter(
					$db['cron'],
					function ( $c ) use ( $hook, $sig ) {
						return ! ( $c['hook'] === $hook && isset( $c['sig'] ) && $c['sig'] === $sig );
					}
				)
			);
			self::put( 'database', $db );
		}
		/* translators: %s: hook */
		OPRO_Changes::record( sprintf( __( 'Tarea programada eliminada: %s', 'optimizador-pro' ), $hook ), 'cron', array( 'events' => $removed ), array( $hook ) );
		return array( 'changed' => array( $hook ) );
	}

	/**
	 * Vuelve a programar tareas eliminadas (deshacer).
	 *
	 * @param array $events Eventos.
	 * @return true
	 */
	public static function restore_cron( $events ) {
		foreach ( (array) $events as $e ) {
			$ts = max( time() + 60, (int) $e['ts'] );
			if ( ! empty( $e['schedule'] ) ) {
				wp_schedule_event( $ts, $e['schedule'], $e['hook'], (array) $e['args'] );
			} else {
				wp_schedule_single_event( $ts, $e['hook'], (array) $e['args'] );
			}
		}
		return true;
	}

	/**
	 * Archivos que nunca se ponen en cuarentena (romperían el sitio).
	 *
	 * @param string $real Ruta real.
	 * @return bool
	 */
	private static function protected_file( $real ) {
		$real = wp_normalize_path( $real );
		$name = basename( $real );
		$priv = self::storage_dir();
		if ( ! is_wp_error( $priv ) && 0 === strpos( $real, wp_normalize_path( $priv ) ) ) {
			return true;
		}
		$boot = array( 'wp-config.php', 'index.php', 'wp-load.php', 'wp-settings.php', 'wp-blog-header.php', '.htaccess', '.user.ini', 'php.ini', 'wordfence-waf.php' );
		$sums = (array) self::get( 'core-sums', array() );
		$roots = array_merge( self::allowed_roots(), self::sibling_roots() );
		foreach ( $roots as $root ) {
			$r = realpath( $root );
			if ( ! $r ) {
				continue;
			}
			$r = trailingslashit( wp_normalize_path( $r ) );
			if ( trailingslashit( dirname( $real ) ) === $r && in_array( $name, $boot, true ) ) {
				return true;
			}
		}
		if ( 0 === strpos( $real, self::root() ) && isset( $sums[ substr( $real, strlen( self::root() ) ) ] ) ) {
			return true; // Archivo del núcleo: se repara reinstalando WordPress, no se mueve.
		}
		// Archivos que PHP ejecuta en esta misma petición (wp-config y sus include, plugins y tema activos, mu-plugins, auto_prepend_file).
		if ( in_array( $real, array_map( 'wp_normalize_path', get_included_files() ), true ) ) {
			return true;
		}
		foreach ( array( ini_get( 'auto_prepend_file' ), ini_get( 'auto_append_file' ) ) as $p ) {
			if ( $p && wp_normalize_path( (string) realpath( $p ) ) === $real ) {
				return true;
			}
		}
		return 0 === strpos( $real, trailingslashit( wp_normalize_path( OPRO_DIR ) ) );
	}

	/**
	 * Mueve un archivo a la cuarentena.
	 *
	 * @param string $rel Ruta relativa (como la muestra el escáner).
	 * @return array|WP_Error
	 */
	public static function quarantine( $rel ) {
		$rel  = (string) $rel;
		if ( 0 === strpos( $rel, '../' ) ) {
			$abs = trailingslashit( wp_normalize_path( dirname( untrailingslashit( ABSPATH ) ) ) ) . substr( $rel, 3 );
		} elseif ( preg_match( '#^(/|[A-Za-z]:/)#', $rel ) ) {
			$abs = $rel; // Ruta absoluta (wp-content o uploads fuera de la instalación).
		} else {
			$abs = self::root() . $rel;
		}
		$real = self::safe_path( $abs );
		if ( ! $real || ! is_file( $real ) ) {
			return new WP_Error( 'opro_sec', __( 'Archivo no encontrado o fuera de las carpetas permitidas.', 'optimizador-pro' ) );
		}
		if ( self::protected_file( $real ) ) {
			return new WP_Error( 'opro_sec', __( 'Ese archivo es esencial o lo está usando el sitio en este momento (núcleo de WordPress, wp-config, .htaccess, .user.ini, un plugin o tema activo, o un auto_prepend_file). Moverlo rompería el sitio: limpialo a mano o reinstalá el componente. Si es un .user.ini o .htaccess infectado, primero quitá la línea maliciosa.', 'optimizador-pro' ) );
		}
		$dir = self::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$qdir = $dir . 'quarantine/';
		if ( ! is_dir( $qdir ) ) {
			wp_mkdir_p( $qdir );
		}
		$id   = substr( md5( $real . microtime() ), 0, 16 );
		$dest = $qdir . $id . '.bin';
		if ( ! @rename( $real, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			return new WP_Error( 'opro_sec', __( 'No se pudo mover el archivo (permisos del servidor).', 'optimizador-pro' ) );
		}
		if ( ! preg_match( '/^(error_log|php_errorlog|php_errors?\.log|debug\.log)$/i', basename( $real ) ) && false === OPRO_Hardening::site_ok( array(), false, true ) ) {
			@rename( $dest, $real ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			return new WP_Error( 'opro_sec', __( 'Al mover el archivo el sitio dejó de responder (otro archivo lo necesita). Se restauró automáticamente: limpialo a mano.', 'optimizador-pro' ) );
		}
		$list        = self::get( 'quarantine', array() );
		$list        = is_array( $list ) ? $list : array();
		$list[ $id ] = array(
			'id'    => $id,
			'orig'  => $real,
			'rel'   => self::rel( $real ),
			'time'  => time(),
			'size'  => (int) filesize( $dest ),
			'md5'   => md5_file( $dest ),
		);
		self::put( 'quarantine', $list );
		/* translators: %s: file */
		$change = OPRO_Changes::record( sprintf( __( 'Archivo en cuarentena: %s', 'optimizador-pro' ), self::rel( $real ) ), 'quarantine', array( 'id' => $id ), array( self::rel( $real ) ) );
		return array(
			'id'     => $id,
			'change' => $change,
		);
	}

	/**
	 * Restaura un archivo de la cuarentena.
	 *
	 * @param string $id Id.
	 * @return true|WP_Error
	 */
	public static function restore( $id ) {
		$id   = preg_replace( '/[^a-f0-9]/', '', (string) $id );
		$list = self::get( 'quarantine', array() );
		if ( ! isset( $list[ $id ] ) ) {
			return new WP_Error( 'opro_sec', __( 'No está en cuarentena.', 'optimizador-pro' ) );
		}
		$item = $list[ $id ];
		$dir  = self::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$src  = $dir . 'quarantine/' . $id . '.bin';
		$orig = wp_normalize_path( (string) ( isset( $item['orig'] ) ? $item['orig'] : '' ) );
		if ( '' === $orig || false !== strpos( $orig, "\0" ) || preg_match( '#(^|/)\.\.(/|$)#', $orig ) || ! is_file( $src ) || md5_file( $src ) !== ( isset( $item['md5'] ) ? $item['md5'] : '' ) ) {
			return new WP_Error( 'opro_sec', __( 'El registro de cuarentena no es válido.', 'optimizador-pro' ) );
		}
		$parent = realpath( dirname( $orig ) );
		$ok     = false;
		foreach ( array_merge( self::allowed_roots(), self::sibling_roots() ) as $root ) {
			$r = realpath( $root );
			if ( $parent && $r && 0 === strpos( trailingslashit( wp_normalize_path( $parent ) ), trailingslashit( wp_normalize_path( $r ) ) ) ) {
				$ok = true;
			}
		}
		if ( ! $ok ) {
			return new WP_Error( 'opro_sec', __( 'La carpeta original ya no existe o está fuera de las carpetas permitidas.', 'optimizador-pro' ) );
		}
		$target = trailingslashit( wp_normalize_path( $parent ) ) . basename( $orig );
		if ( file_exists( $target ) || is_link( $target ) ) {
			return new WP_Error( 'opro_sec', __( 'Ya existe un archivo en la ubicación original: no se sobrescribe.', 'optimizador-pro' ) );
		}
		if ( ! @link( $src, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( file_exists( $target ) || ! @copy( $src, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return new WP_Error( 'opro_sec', __( 'No se pudo restaurar el archivo (permisos del servidor).', 'optimizador-pro' ) );
			}
		}
		@unlink( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
		unset( $list[ $id ] );
		self::put( 'quarantine', $list );
		return true;
	}

	/**
	 * Elimina definitivamente un archivo en cuarentena.
	 *
	 * @param string $id Id.
	 * @return true|WP_Error
	 */
	public static function purge( $id ) {
		$id   = preg_replace( '/[^a-f0-9]/', '', (string) $id );
		$list = self::get( 'quarantine', array() );
		if ( ! isset( $list[ $id ] ) ) {
			return new WP_Error( 'opro_sec', __( 'No está en cuarentena.', 'optimizador-pro' ) );
		}
		$dir = self::storage_dir();
		@unlink( $dir . 'quarantine/' . $id . '.bin' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
		unset( $list[ $id ] );
		self::put( 'quarantine', $list );
		return true;
	}
}
