<?php
/**
 * Blindaje del servidor mediante reglas en .htaccess (entre marcas propias, reversibles).
 * Después de cada cambio en el .htaccess principal se verifica que el sitio siga respondiendo;
 * si devuelve error 500, el cambio se revierte solo.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Hardening {

	/**
	 * Medidas disponibles.
	 *
	 * @return array
	 */
	public static function measures() {
		$deny = array( '<IfModule mod_authz_core.c>', '	Require all denied', '</IfModule>', '<IfModule !mod_authz_core.c>', '	Order allow,deny', '	Deny from all', '</IfModule>' );
		$wrap = function ( $open, $close ) use ( $deny ) {
			return array_merge( array( $open ), array_map( function ( $l ) { return '	' . $l; }, $deny ), array( $close ) ); // phpcs:ignore
		};
		$base = self::rewrite_base();
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$prefix = ltrim( (string) substr( wp_normalize_path( ABSPATH ), strlen( trailingslashit( wp_normalize_path( get_home_path() ) ) ) ), '/' );
		$inc    = array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteBase ' . $base,
			'RewriteRule ^' . $prefix . 'wp-admin/includes/ - [F,L]',
			'RewriteRule !^' . $prefix . 'wp-includes/ - [S=3]',
			'RewriteRule ^' . $prefix . 'wp-includes/[^/]+\.php$ - [F,L]',
			'RewriteRule ^' . $prefix . 'wp-includes/js/tinymce/langs/.+\.php - [F,L]',
			'RewriteRule ^' . $prefix . 'wp-includes/theme-compat/ - [F,L]',
			'</IfModule>',
		);
		if ( is_multisite() ) {
			// En redes, ms-files.php debe seguir accesible.
			unset( $inc[5] );
			$inc    = array_values( $inc );
			$inc[4] = 'RewriteRule !^' . $prefix . 'wp-includes/ - [S=2]';
		}

		$hdr = array( '<IfModule mod_headers.c>' );
		foreach ( OPRO_Firewall::header_list() as $hk => $hv ) {
			$hdr[] = '	Header always set ' . $hk . ' "' . $hv . '"';
		}
		$hdr[] = '</IfModule>';
		return array(
			'uploads_php'   => array(
				'label' => __( 'Bloquear la ejecución de PHP en uploads', 'optimizador-pro' ),
				'desc'  => __( 'Aunque alguien logre subir un archivo .php a uploads, no se va a poder ejecutar. Es la medida más importante contra reinfecciones.', 'optimizador-pro' ),
				'file'  => 'uploads',
				'lines' => $wrap( '<FilesMatch "\.(?i:php[0-9]?|phtml|phar|pht|phps)(?:\.|$)">', '</FilesMatch>' ),
				'probe' => '/^[ \t]*<Files(?:Match)?\s[^\n]*php[^\n]*>[ \t]*\r?\n(?:[^\n]*\n){0,4}?[^\n#]*(deny from all|denied)/im',
			),
			'wpincludes_php' => array(
				'label' => __( 'Bloquear el acceso directo a PHP en wp-includes', 'optimizador-pro' ),
				'desc'  => __( 'Reglas oficiales del manual de seguridad de WordPress: nadie puede llamar directamente a los archivos internos.', 'optimizador-pro' ),
				'file'  => 'root',
				'lines' => $inc,
				'probe' => '/^\s*RewriteRule\s+\^(?:[\w\/-]*\/)?wp-includes\/\[\^\/\]\+\\\\\.php\$/im',
			),
			'wpconfig'      => array(
				'label' => __( 'Bloquear el acceso a wp-config.php', 'optimizador-pro' ),
				'desc'  => __( 'El archivo con las claves de la base de datos no se puede pedir desde el navegador.', 'optimizador-pro' ),
				'file'  => 'root',
				'lines' => $wrap( '<Files wp-config.php>', '</Files>' ),
				'probe' => '/^\s*<Files\s+"?wp-config\.php"?>/im',
			),
			'sensitive'     => array(
				'label' => __( 'Bloquear archivos sensibles', 'optimizador-pro' ),
				'desc'  => __( 'readme.html, license.txt, wp-config-sample.php, .user.ini, php.ini, registros de errores y copias (.sql, .bak, .log, .old, .zip de backups).', 'optimizador-pro' ),
				'file'  => 'root',
				'lines' => $wrap( '<FilesMatch "^(readme\.html|license\.txt|wp-config-sample\.php|\.user\.ini|php\.ini|error_log|debug\.log)$|\.(?i:sql|bak|old|orig|swp|log|dist)$">', '</FilesMatch>' ),
				'probe' => '/^\s*<Files(?:Match)?\s[^\n]*readme\\\\?\.html/im',
			),
			'htaccess_files' => array(
				'label' => __( 'Bloquear .htaccess y .htpasswd', 'optimizador-pro' ),
				'desc'  => __( 'Impide leer la configuración del servidor desde el navegador.', 'optimizador-pro' ),
				'file'  => 'root',
				'lines' => $wrap( '<FilesMatch "^\.ht">', '</FilesMatch>' ),
				'probe' => '/^\s*<FilesMatch\s+"?\^\\\\\.ht/im',
			),
			'headers'       => array(
				'label' => __( 'Encabezados de seguridad', 'optimizador-pro' ),
				'desc'  => __( 'El navegador no deja que otro sitio meta el tuyo en un marco invisible (clickjacking), no adivina tipos de archivo, no filtra direcciones a otros sitios, fuerza HTTPS y no da acceso a cámara ni micrófono.', 'optimizador-pro' ),
				'file'  => 'root',
				'lines' => $hdr,
				'probe' => '/^\s*Header\s+(?:always\s+)?set\s+X-Content-Type-Options/im',
			),
			'indexes'       => array(
				'label' => __( 'Desactivar el listado de carpetas', 'optimizador-pro' ),
				'desc'  => __( 'Si una carpeta no tiene index, el servidor no muestra la lista de archivos.', 'optimizador-pro' ),
				'file'  => 'root',
				'lines' => array( 'Options -Indexes' ),
				'probe' => '/^\s*Options\s+[^\n#]*-Indexes/im',
			),
		);
	}

	/**
	 * RewriteBase según la ruta de la home.
	 *
	 * @return string
	 */
	private static function rewrite_base() {
		$path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return $path ? trailingslashit( $path ) : '/';
	}

	/**
	 * ¿El servidor lee .htaccess? (Apache o LiteSpeed)
	 *
	 * @return bool
	 */
	public static function supported() {
		$sw = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		return '' !== $sw && ( false !== strpos( $sw, 'apache' ) || false !== strpos( $sw, 'litespeed' ) );
	}

	/**
	 * Ruta del .htaccess de destino.
	 *
	 * @param string $which root|uploads.
	 * @return string
	 */
	public static function file_for( $which ) {
		if ( 'uploads' === $which ) {
			$up = wp_upload_dir( null, false );
			return trailingslashit( wp_normalize_path( $up['basedir'] ) ) . '.htaccess';
		}
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return trailingslashit( wp_normalize_path( get_home_path() ) ) . '.htaccess';
	}

	/**
	 * Marca propia de cada medida.
	 *
	 * @param string $key Medida.
	 * @return string
	 */
	private static function marker( $key ) {
		return 'Optimizador Pro - ' . $key;
	}

	/**
	 * Estado de cada medida.
	 *
	 * @return array clave => [ label, desc, status: plugin|existing|pending, writable ]
	 */
	public static function status() {
		$out = array();
		foreach ( self::measures() as $key => $m ) {
			$file    = self::file_for( $m['file'] );
			$content = file_exists( $file ) ? (string) @file_get_contents( $file ) : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$mine    = false !== strpos( $content, '# BEGIN ' . self::marker( $key ) );
			$status  = $mine ? 'plugin' : ( preg_match( $m['probe'], $content ) ? 'existing' : 'pending' );
			$out[ $key ] = array(
				'label'    => $m['label'],
				'desc'     => $m['desc'],
				'status'   => $status,
				'file'     => $m['file'],
				'writable' => file_exists( $file ) ? wp_is_writable( $file ) : wp_is_writable( dirname( $file ) ),
			);
		}
		return $out;
	}

	/**
	 * Aplica o quita una medida.
	 *
	 * @param string $key    Medida.
	 * @param bool   $enable Aplicar (true) o quitar (false).
	 * @param bool   $record Registrar en el historial.
	 * @return true|WP_Error
	 */
	public static function set( $key, $enable, $record = true ) {
		$measures = self::measures();
		if ( ! isset( $measures[ $key ] ) ) {
			return new WP_Error( 'opro_hard', __( 'Medida desconocida.', 'optimizador-pro' ) );
		}
		if ( ! self::supported() ) {
			return new WP_Error( 'opro_hard', __( 'El servidor no es Apache ni LiteSpeed (no lee .htaccess): pedile al hosting que aplique estas reglas.', 'optimizador-pro' ) );
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		$m    = $measures[ $key ];
		$file = self::file_for( $m['file'] );
		if ( ! file_exists( $file ) ) {
			if ( ! $enable ) {
				return true;
			}
			if ( ! wp_is_writable( dirname( $file ) ) ) {
				return new WP_Error( 'opro_hard', __( 'No se puede crear el archivo .htaccess (permisos).', 'optimizador-pro' ) );
			}
		} elseif ( ! wp_is_writable( $file ) ) {
			return new WP_Error( 'opro_hard', __( 'El archivo .htaccess no se puede modificar (permisos).', 'optimizador-pro' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		if ( $enable && true !== self::site_ok( array(), true ) ) {
			return new WP_Error( 'opro_hard', __( 'No se puede verificar el sitio desde el servidor (las peticiones loopback están bloqueadas): no se aplica para no arriesgar un error 500. Pedile al hosting que la aplique o que habilite el loopback.', 'optimizador-pro' ) );
		}
		$extra = array();
		$probe = array();
		if ( $enable && 'uploads' === $m['file'] ) {
			$probe = self::make_upload_probes();
			$extra = isset( $probe['img_url'] ) ? array( $probe['img_url'] ) : array();
		}
		$backup = file_exists( $file ) ? (string) file_get_contents( $file ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( $enable ) {
			if ( ! insert_with_markers( $file, self::marker( $key ), $m['lines'] ) ) {
				return new WP_Error( 'opro_hard', __( 'No se pudo escribir el .htaccess.', 'optimizador-pro' ) );
			}
		} elseif ( null !== $backup ) {
			// Quitar el bloque completo (marcas incluidas).
			$clean = preg_replace( '/(\r?\n)*# BEGIN ' . preg_quote( self::marker( $key ), '/' ) . '\r?\n[\s\S]*?# END ' . preg_quote( self::marker( $key ), '/' ) . '(\r?\n)?/', "\n", $backup );
			if ( null === $clean || false === file_put_contents( $file, $clean ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				return new WP_Error( 'opro_hard', __( 'No se pudo escribir el .htaccess.', 'optimizador-pro' ) );
			}
		}

		// Verificación: si el sitio deja de responder (o la regla no tiene efecto), se revierte.
		$fail = '';
		if ( $enable ) {
			if ( true !== self::site_ok( $extra ) ) {
				$fail = __( 'El servidor no aceptó la regla (el sitio o las imágenes devolvieron error) y se revirtió automáticamente. Tu hosting probablemente no permite esa directiva.', 'optimizador-pro' );
			} elseif ( ! empty( $probe['php_url'] ) && self::php_still_runs( $probe['php_url'] ) ) {
				$fail = __( 'Tu servidor ignora esta regla (el PHP de prueba en uploads se siguió ejecutando), así que no protege: se revirtió. Pedile al hosting que bloquee PHP en uploads.', 'optimizador-pro' );
			}
		}
		self::remove_upload_probes( $probe );
		if ( $fail ) {
			if ( null === $backup ) {
				@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			} else {
				file_put_contents( $file, $backup ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
			return new WP_Error( 'opro_hard', $fail );
		}

		if ( $record ) {
			$label = ( $enable ? __( 'Blindaje aplicado: ', 'optimizador-pro' ) : __( 'Blindaje quitado: ', 'optimizador-pro' ) ) . $m['label'];
			OPRO_Changes::record(
				$label,
				'hardening',
				array(
					'key'    => $key,
					'enable' => ! $enable,
				),
				array( $m['label'] )
			);
		}
		OPRO_Cache::purge_all();
		return true;
	}

	/**
	 * Reescribe una medida que ya está puesta con sus reglas de ahora (v2.13). Si el sitio deja de responder, la deja como estaba.
	 *
	 * @param string $key Medida.
	 * @return bool
	 */
	public static function rewrite( $key ) {
		$m    = self::measures()[ $key ];
		$file = self::file_for( $m['file'] );
		$old  = is_file( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === strpos( $old, '# BEGIN ' . self::marker( $key ) ) || ! wp_is_writable( $file ) || true !== self::site_ok( array(), true ) ) {
			return false;
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		$ok = insert_with_markers( $file, self::marker( $key ), $m['lines'] );
		if ( $ok && true !== self::site_ok() ) {
			file_put_contents( $file, $old ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return false;
		}
		return $ok;
	}

	/**
	 * ¿La home y el panel siguen respondiendo sin error 500?
	 *
	 * @return bool
	 */
	public static function site_ok( $extra = array(), $static_only = false, $fresh = false ) {
		// Pedidos livianos: un archivo estático y la home (servida desde la caché). Un .htaccess inválido
		// da error 500 en cualquier pedido, así que alcanza; no se fuerza a WordPress a generar páginas
		// (en hosting compartido eso ocupa los procesos de PHP y termina en error 504).
		$home = $fresh ? home_url( '/?opro_check=' . time() ) : home_url( '/' ); // Sin caché solo cuando hay que probar PHP (cuarentena).
		$urls = $static_only ? array( includes_url( 'css/dashicons.min.css' ) ) : array_merge( array( includes_url( 'css/dashicons.min.css' ), $home ), (array) $extra );
		foreach ( $urls as $url ) {
			$res = wp_remote_get(
				$url,
				array(
					'timeout'     => 8,
					'redirection' => 0,
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				)
			);
			if ( is_wp_error( $res ) ) {
				return null; // No se pudo verificar.
			}
			if ( (int) wp_remote_retrieve_response_code( $res ) >= 500 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Crea archivos de prueba en uploads: una imagen (debe seguir viéndose) y un PHP (debe dejar de ejecutarse).
	 *
	 * @return array
	 */
	private static function make_upload_probes() {
		$up   = wp_upload_dir( null, false );
		$rand = strtolower( wp_generate_password( 10, false, false ) );
		$out  = array();
		$img  = trailingslashit( $up['basedir'] ) . 'opro-t-' . $rand . '.txt';
		$php  = trailingslashit( $up['basedir'] ) . 'opro-t-' . $rand . '.php';
		if ( false !== @file_put_contents( $img, 'ok' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$out['img']     = $img;
			$out['img_url'] = trailingslashit( $up['baseurl'] ) . basename( $img );
		}
		if ( false !== @file_put_contents( $php, '<?php echo "OPRO-" . "EXEC";' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$out['php']     = $php;
			$out['php_url'] = trailingslashit( $up['baseurl'] ) . basename( $php );
		}
		return $out;
	}

	/**
	 * ¿El PHP de prueba se sigue ejecutando?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function php_still_runs( $url ) {
		$res = wp_remote_get(
			$url,
			array(
				'timeout'   => 8,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
		return ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) && false !== strpos( (string) wp_remote_retrieve_body( $res ), 'OPRO-EXEC' );
	}

	/**
	 * Borra los archivos de prueba.
	 *
	 * @param array $probe Archivos.
	 */
	private static function remove_upload_probes( $probe ) {
		foreach ( array( 'img', 'php' ) as $k ) {
			if ( ! empty( $probe[ $k ] ) ) {
				@unlink( $probe[ $k ] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
	}
}
