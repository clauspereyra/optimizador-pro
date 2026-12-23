<?php exit; // Plantilla: el plugin la completa y la entrega como "restaurar.php". Esta línea se quita al generarla.
/**
 * Restaurador de Optimizador Pro. No necesita WordPress.
 *
 * Reconstruye el sitio desde una copia externa: baja las partes, las descifra, comprueba que nada haya sido alterado,
 * instala un WordPress limpio de la misma versión, repone los archivos y la base de datos, y se borra solo.
 *
 * @package OptimizadorPro
 */

// phpcs:disable -- Programa independiente: no puede usar las funciones de WordPress. Toda salida pasa por e().

define( 'OPRO_RESTAURADOR', 1 );
error_reporting( E_ALL );
ini_set( 'display_errors', '0' );

/*{{VAULT}}*/

/**
 * Copias subidas a mano a la carpeta "copias" (al lado de este archivo).
 */
class Opro_Carpeta {
	private $d;
	public function __construct( $d ) {
		$this->d = $d;
	}
	public function test() {
		if ( ! is_dir( $this->d ) ) {
			throw new Exception( 'No existe la carpeta "copias" al lado de restaurar.php.' );
		}
	}
	public function backups() {
		$o = array();
		foreach ( (array) glob( $this->d . '/*/indice.json' ) as $f ) {
			$id = basename( dirname( $f ) );
			if ( preg_match( '/(\d{8}-\d{6}-(?:db|full)-[a-z0-9]+)$/', $id, $m ) ) {
				$o[ $m[1] ] = array( 'id' => $m[1], 'ref' => $id );
			}
		}
		krsort( $o, SORT_STRING );
		return array_values( $o );
	}
	public function download( $ref, $name, $dest ) {
		if ( ! @copy( $this->d . '/' . basename( $ref ) . '/' . basename( $name ), $dest ) ) {
			throw new Exception( 'Falta una parte de la copia: ' . $name );
		}
	}
}

/**
 * Restauración por pasos.
 */
class Opro_Restaurar {

	const SEG = 12;

	public $s    = array(); // Estado.
	public $dir  = '';      // Carpeta de trabajo.
	public $root;
	public $cfg;
	private $hash;

	public function __construct( $cfg, $hash ) {
		$this->cfg  = $cfg;
		$this->hash = $hash;
		$this->root = str_replace( '\\', '/', __DIR__ ) . '/';
		$d          = glob( $this->root . 'opro-restaurar-*', GLOB_ONLYDIR );
		if ( $d ) {
			$this->dir = $d[0] . '/';
			$t         = @file_get_contents( $this->dir . 'estado.php' );
			$this->s   = (array) json_decode( (string) substr( (string) $t, 15 ), true );
		}
	}

	public function save() {
		$t = $this->dir . 'estado.tmp.php';
		if ( false === file_put_contents( $t, "<?php exit; ?>\n" . json_encode( $this->s ) ) || ! rename( $t, $this->dir . 'estado.php' ) ) {
			throw new Exception( 'No se puede escribir en esta carpeta del hosting.' );
		}
	}

	/** ¿La clave de recuperación es la correcta? Abre la sesión. */
	public function login( $pass ) {
		$pass = OPRO_Vault::tidy( $pass );
		if ( ! password_verify( $pass, $this->hash ) ) {
			sleep( 2 );
			throw new Exception( 'Esa no es la clave de recuperación de este sitio.' );
		}
		if ( '' === $this->dir ) {
			$this->dir = $this->root . 'opro-restaurar-' . bin2hex( random_bytes( 8 ) ) . '/';
			if ( ! @mkdir( $this->dir, 0700 ) ) {
				throw new Exception( 'No se puede escribir en esta carpeta del hosting.' );
			}
			file_put_contents( $this->dir . '.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			file_put_contents( $this->dir . 'index.php', '<?php' );
		}
		$tok             = bin2hex( random_bytes( 24 ) );
		$this->s['tok']  = hash( 'sha256', $tok );
		$this->s['pass'] = $pass;
		$this->save();
		setcookie( 'opro_r', $tok, array( 'expires' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] ) );
	}

	public function logged() {
		return ! empty( $this->s['tok'] ) && isset( $_COOKIE['opro_r'] ) && is_string( $_COOKIE['opro_r'] ) && hash_equals( $this->s['tok'], hash( 'sha256', $_COOKIE['opro_r'] ) );
	}

	private function source() {
		$c = $this->s['src'];
		return 'carpeta' === $c['type'] ? new Opro_Carpeta( $this->root . 'copias' ) : new OPRO_Vault( $c );
	}

	/** Elige de dónde salen las copias y las lista. */
	public function connect( $in ) {
		$type = isset( $in['type'] ) ? $in['type'] : '';
		$c    = $this->cfg;
		if ( 'carpeta' === $type ) {
			$c = array( 'type' => 'carpeta' );
		} elseif ( 'github' === $type ) {
			$c['type']  = 'github';
			$c['token'] = trim( $in['token'] );
			$c['repo']  = trim( $in['repo'], " /\t" );
		} else {
			$c['type'] = 's3';
			foreach ( array( 'endpoint', 'region', 'bucket', 'key', 'secret' ) as $k ) {
				$c[ $k ] = trim( $in[ $k ] );
			}
		}
		$this->s['src'] = $c;
		$l              = $this->source()->backups();
		if ( ! $l ) {
			throw new Exception( 'La conexión anduvo, pero no hay copias completas de este sitio ahí.' );
		}
		$this->s['list'] = $l;
		$this->save();
	}

	/** Datos de la base que ya estén en el servidor. */
	public function db_guess() {
		$o = array( 'DB_NAME' => '', 'DB_USER' => '', 'DB_PASSWORD' => '', 'DB_HOST' => 'localhost' );
		$t = (string) @file_get_contents( $this->root . 'wp-config.php' );
		foreach ( $o as $k => $v ) {
			if ( preg_match( '/define\s*\(\s*[\'"]' . $k . '[\'"]\s*,\s*([\'"])((?:\\\\.|(?!\1).)*)\1/', $t, $m ) ) {
				$o[ $k ] = stripslashes( $m[2] );
			}
		}
		return $o;
	}

	private function db( $d ) {
		mysqli_report( MYSQLI_REPORT_OFF );
		$h    = $d['DB_HOST'];
		$port = 0;
		$sock = null;
		if ( preg_match( '#^(.*?):(/.+)$#', $h, $m ) ) {
			list( , $h, $sock ) = $m;
		} elseif ( preg_match( '#^([^:]+):(\d+)$#', $h, $m ) ) {
			$h    = $m[1];
			$port = (int) $m[2];
		}
		$c = mysqli_init();
		if ( ! @$c->real_connect( $h, $d['DB_USER'], $d['DB_PASSWORD'], $d['DB_NAME'], $port, $sock ) ) {
			throw new Exception( 'No se pudo entrar a la base de datos: ' . mysqli_connect_error() );
		}
		$c->set_charset( 'utf8mb4' );
		return $c;
	}

	/** Arranca. */
	public function begin( $in ) {
		$ids = array_column( $this->s['list'], 'ref', 'id' );
		$f   = isset( $in['full'] ) ? $in['full'] : '';
		$d   = ! empty( $in['db'] ) ? $in['db'] : $f;
		if ( empty( $ids[ $f ] ) || empty( $ids[ $d ] ) || false === strpos( $f, '-full-' ) ) {
			throw new Exception( 'Elegí una copia completa.' );
		}
		if ( empty( $in['ok'] ) ) {
			throw new Exception( 'Falta marcar que entendés que se reemplaza lo que hay ahora.' );
		}
		$db = array();
		foreach ( array( 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST' ) as $k ) {
			$db[ $k ] = isset( $in[ $k ] ) ? (string) $in[ $k ] : '';
		}
		$this->db( $db )->close();
		$this->s = array_merge(
			$this->s,
			array(
				'db'     => $db,
				'full'   => array( $f, $ids[ $f ] ),
				'dbk'    => array( $d, $ids[ $d ] ),
				'salts'  => ! empty( $in['salts'] ),
				'stage'  => 'indice',
				'i'      => 0,
				'p'      => 0,
				'pct'    => 0,
				'errors' => array(),
				'old'    => 'anterior-' . gmdate( 'Ymd-His' ) . '-' . bin2hex( random_bytes( 4 ) ),
			)
		);
		$this->save();
	}

	/** Avanza unos segundos. */
	public function step() {
		@set_time_limit( 150 );
		@ignore_user_abort( true );
		$lock = fopen( $this->dir . 'traba.txt', 'c' );
		if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
			return array( 'txt' => 'Trabajando…', 'pct' => $this->s['pct'], 'fin' => false );
		}
		// Otro pedido pudo avanzar mientras tanto.
		$this->s = (array) json_decode( (string) substr( (string) file_get_contents( $this->dir . 'estado.php' ), 15 ), true );
		$until   = microtime( true ) + self::SEG;
		do {
			$st = isset( $this->s['stage'] ) ? $this->s['stage'] : '';
			if ( '' === $st || ! method_exists( $this, 'st_' . $st ) ) {
				throw new Exception( 'Todavía no se eligió ninguna copia.' );
			}
			$txt = $this->{'st_' . $st}( $until );
			$this->save();
		} while ( 'fin' !== $this->s['stage'] && microtime( true ) < $until );
		if ( 'fin' === $this->s['stage'] ) {
			$r = array( 'txt' => 'Listo', 'pct' => 100, 'fin' => true, 'url' => $this->s['url'], 'old' => $this->s['old'], 'errors' => $this->s['errors'], 'extra' => isset( $this->s['extra'] ) ? $this->s['extra'] : array() );
			flock( $lock, LOCK_UN );
			fclose( $lock );
			$this->cleanup();
			return $r;
		}
		return array( 'txt' => $txt, 'pct' => $this->s['pct'], 'fin' => false );
	}

	/** Índices de las copias: se verifican con la clave antes de tocar nada. */
	private function st_indice() {
		$src  = $this->source();
		$todo = array();
		foreach ( array( 'full', 'dbk' ) as $w ) {
			$src->download( $this->s[ $w ][1], 'indice.json', $this->dir . $w . '.json' );
			$m = OPRO_Vault::read_manifest( file_get_contents( $this->dir . $w . '.json' ), $this->s['pass'] );
			if ( $m['id'] !== $this->s[ $w ][0] ) {
				throw new Exception( 'El índice no corresponde a la copia elegida.' );
			}
			foreach ( $m['files'] as $f ) {
				$sql = '.sql.gz' === substr( $f['name'], -7 );
				if ( ! preg_match( '/^[A-Za-z0-9._-]+$/', $f['name'] ) || ( 'dbk' === $w ) !== $sql ) {
					continue; // De la completa, los archivos; de la otra, la base.
				}
				$f['ref'] = $this->s[ $w ][1];
				$todo[]   = $f;
			}
			if ( 'full' === $w ) {
				$this->s['wp']  = $m['wp'];
				$this->s['url'] = $m['url'];
			}
		}
		$need = array_sum( array_column( $todo, 'size' ) ) * 2.5 + 150 * 1048576;
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $this->root ) : false;
		if ( false !== $free && null !== $free && $free < $need ) {
			throw new Exception( 'No hay lugar en el hosting: hacen falta unos ' . ceil( $need / 1048576 ) . ' MB libres y quedan ' . floor( $free / 1048576 ) . ' MB.' );
		}
		$this->s['todo']  = $todo;
		$this->s['stage'] = 'bajar';
		return 'Copia encontrada y verificada…';
	}

	/** Baja, descifra y comprueba cada archivo. */
	private function st_bajar( $until ) {
		$src = $this->source();
		while ( $this->s['i'] < count( $this->s['todo'] ) && microtime( true ) < $until ) {
			$f   = $this->s['todo'][ $this->s['i'] ];
			$tmp = $this->dir . 'parte.bin';
			$out = $this->dir . $f['name'];
			if ( $this->s['p'] < $f['pieces'] ) {
				$src->download( $f['ref'], $f['name'] . '.' . str_pad( (string) ( $this->s['p'] + 1 ), 3, '0', STR_PAD_LEFT ), $tmp );
				OPRO_Vault::open( $tmp, $f['name'], $this->s['p'], $out, $this->s['pass'] );
				@unlink( $tmp );
				$this->s['p']++;
			}
			if ( $this->s['p'] >= $f['pieces'] ) {
				if ( hash_file( 'sha256', $out ) !== $f['sha'] ) {
					throw new Exception( 'La copia está dañada: ' . $f['name'] . ' no coincide con el original.' );
				}
				$this->s['i']++;
				$this->s['p'] = 0;
			}
			$this->save();
		}
		$n              = count( $this->s['todo'] );
		$this->s['pct'] = (int) ( 50 * $this->s['i'] / max( 1, $n ) );
		$txt            = 'Bajando y comprobando la copia: ' . $this->s['i'] . ' de ' . $n . ' archivos';
		if ( $this->s['i'] >= $n ) {
			$this->s['stage'] = 'nucleo';
			$this->s['i']     = 0;
		}
		return $txt;
	}

	/** WordPress limpio de la misma versión. */
	private function st_nucleo() {
		$z = $this->dir . 'wordpress.zip';
		if ( is_file( $this->root . 'copias/wordpress.zip' ) ) {
			copy( $this->root . 'copias/wordpress.zip', $z );
		} else {
			$v = $this->s['wp'];
			if ( ! preg_match( '/^\d+\.\d+(\.\d+)?$/', $v ) ) {
				throw new Exception( 'La copia es de una versión de prueba de WordPress (' . $v . '). Subí su zip a copias/wordpress.zip y seguí.' );
			}
			$h  = new OPRO_Vault( array( 'type' => 'web' ) );
			$ok = false;
			try {
				$r  = $h->http( 'GET', 'https://downloads.wordpress.org/release/wordpress-' . $v . '.zip', array(), null, '', $z );
				$ok = 200 === $r['code'];
			} catch ( Exception $e ) {
				$ok = false;
			}
			if ( ! $ok ) {
				throw new Exception( 'No se pudo bajar WordPress ' . $v . ' desde wordpress.org. Bajalo vos de wordpress.org/download/releases, subilo como copias/wordpress.zip y tocá "Seguir".' );
			}
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $z ) || false === $zip->getFromName( 'wordpress/wp-includes/version.php' ) ) {
			@unlink( $z );
			throw new Exception( 'El zip de WordPress no es válido.' );
		}
		preg_match( '/\$wp_version\s*=\s*\'([^\']+)\'/', $zip->getFromName( 'wordpress/wp-includes/version.php' ), $m );
		$zip->close();
		if ( empty( $m[1] ) || $m[1] !== $this->s['wp'] ) {
			throw new Exception( 'El zip de WordPress es de otra versión (hace falta la ' . $this->s['wp'] . ').' );
		}
		$this->s['stage'] = 'apartar';
		$this->s['pct']   = 55;
		return 'WordPress limpio listo…';
	}

	/** Aparta lo que hay ahora (no lo borra). */
	private function st_apartar() {
		$old = $this->root . $this->s['old'] . '/';
		if ( ! is_dir( $old ) && ! @mkdir( $old, 0700 ) ) {
			throw new Exception( 'No se pudo crear la carpeta para apartar el sitio actual.' );
		}
		file_put_contents( $old . '.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
		$self = basename( __FILE__ );
		foreach ( (array) scandir( $this->root ) as $n ) {
			$p = $this->root . $n;
			if ( '.' === $n || '..' === $n || $n === $self ) {
				continue;
			}
			// WordPress y cualquier PHP suelto (ahí suelen quedar las puertas traseras). Otras carpetas no se tocan.
			$is = is_dir( $p ) ? in_array( $n, array( 'wp-content', 'wp-admin', 'wp-includes' ), true ) : ( preg_match( '/\.(php\d?|phtml|phar)$/i', $n ) || in_array( $n, array( '.htaccess', '.user.ini' ), true ) );
			if ( $is && ! @rename( $p, $old . ( '.htaccess' === $n ? 'htaccess-anterior.txt' : $n ) ) ) {
				throw new Exception( 'No se pudo apartar ' . $n . ' (permisos). Apartalo con el administrador de archivos y tocá "Seguir".' );
			}
			if ( ! $is && is_dir( $p ) && 'copias' !== $n && 0 !== strpos( $n, 'opro-restaurar-' ) && 0 !== strpos( $n, 'anterior-' ) && '.well-known' !== $n && 'cgi-bin' !== $n ) {
				$this->s['extra'][] = $n;
			}
		}
		$this->s['stage'] = 'extraer';
		$this->s['i']     = 0;
		$this->s['p']     = 0;
		return 'Sitio actual apartado…';
	}

	/** Extrae WordPress y después los archivos del sitio. */
	private function st_extraer( $until ) {
		$list = array( 'wordpress.zip' );
		foreach ( $this->s['todo'] as $f ) {
			if ( '.zip' === substr( $f['name'], -4 ) ) {
				$list[] = $f['name'];
			}
		}
		file_put_contents( $this->root . '.maintenance', '<?php $upgrading = ' . time() . ';' );
		while ( $this->s['i'] < count( $list ) ) {
			$core = 0 === $this->s['i'];
			$zip  = new ZipArchive();
			if ( true !== $zip->open( $this->dir . $list[ $this->s['i'] ] ) ) {
				throw new Exception( 'No se pudo abrir ' . $list[ $this->s['i'] ] );
			}
			for ( ; $this->s['p'] < $zip->numFiles; $this->s['p']++ ) {
				if ( microtime( true ) > $until ) {
					$this->s['pct'] = 55 + (int) ( 25 * $this->s['i'] / count( $list ) );
					return 'Reponiendo archivos: paquete ' . ( $this->s['i'] + 1 ) . ' de ' . count( $list );
				}
				$n   = str_replace( '\\', '/', (string) $zip->getNameIndex( $this->s['p'] ) );
				$rel = $n;
				if ( $core ) {
					if ( 0 !== strpos( $n, 'wordpress/' ) || 0 === strpos( $n, 'wordpress/wp-content/' ) ) {
						continue;
					}
					$rel = substr( $n, 10 );
				} elseif ( 'wp-config.php' === basename( $n ) && 0 !== strpos( $n, 'wp-content/' ) ) {
					$rel = 'wp-config.php';
				}
				if ( '' === $rel || '/' === substr( $rel, -1 ) || '/' === $rel[0] || preg_match( '#(^|/)\.\.(/|$)|^[a-z]:#i', $rel ) || false !== strpos( $rel, "\0" ) ) {
					continue;
				}
				$to = $this->root . $rel;
				if ( ! is_dir( dirname( $to ) ) && ! @mkdir( dirname( $to ), 0755, true ) && ! is_dir( dirname( $to ) ) ) {
					throw new Exception( 'No se pudo crear la carpeta ' . dirname( $rel ) );
				}
				$a = $zip->getStream( $zip->getNameIndex( $this->s['p'] ) );
				$b = $a ? @fopen( $to, 'wb' ) : false;
				if ( ! $b || false === stream_copy_to_stream( $a, $b ) ) {
					throw new Exception( 'No se pudo escribir ' . $rel . ' (permisos o disco lleno).' );
				}
				fclose( $a );
				fclose( $b );
				@chmod( $to, 'wp-config.php' === $rel ? 0640 : 0644 );
			}
			$zip->close();
			$this->s['i']++;
			$this->s['p'] = 0;
		}
		$this->s['stage'] = 'config';
		return 'Archivos repuestos…';
	}

	/** wp-config.php con la base de este hosting y, si hubo un ataque, claves de sesión nuevas. */
	private function st_config() {
		$f = $this->root . 'wp-config.php';
		$t = (string) @file_get_contents( $f );
		if ( '' === $t ) {
			throw new Exception( 'La copia no trae wp-config.php.' );
		}
		$set = $this->s['db'];
		if ( $this->s['salts'] ) {
			foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $k ) {
				$set[ $k ] = bin2hex( random_bytes( 32 ) );
			}
		}
		foreach ( $set as $k => $v ) {
			$n = 0;
			$t = preg_replace_callback(
				'/define\s*\(\s*([\'"])' . $k . '\1\s*,\s*(?:([\'"])(?:\\\\.|(?!\2).)*\2|[^)]*\)?)\s*\)\s*;/s',
				function () use ( $k, $v ) {
					return "define( '" . $k . "', '" . addcslashes( $v, "'\\" ) . "' );";
				},
				$t,
				1,
				$n
			);
			if ( ! $n && 0 === strpos( $k, 'DB_' ) ) {
				$t = preg_replace_callback( '/^<\?php/', function () use ( $k, $v ) {
					return "<?php\ndefine( '" . $k . "', '" . addcslashes( $v, "'\\" ) . "' );";
				}, $t, 1 );
			}
		}
		file_put_contents( $f, $t );
		$this->s['stage'] = 'descomprimir';
		$this->s['pct']   = 82;
		return 'Configuración lista…';
	}

	/** Base de datos: primero se descomprime. */
	private function st_descomprimir() {
		foreach ( $this->s['todo'] as $f ) {
			if ( '.sql.gz' === substr( $f['name'], -7 ) ) {
				$a = gzopen( $this->dir . $f['name'], 'rb' );
				$b = fopen( $this->dir . 'base.sql', 'wb' );
				while ( $a && ! gzeof( $a ) ) {
					$x = gzread( $a, 1048576 );
					if ( false === $x || fwrite( $b, $x ) !== strlen( $x ) ) {
						throw new Exception( 'No se pudo descomprimir la base (¿disco lleno?).' );
					}
				}
				gzclose( $a );
				fclose( $b );
			}
		}
		if ( ! is_file( $this->dir . 'base.sql' ) ) {
			throw new Exception( 'La copia elegida no trae la base de datos.' );
		}
		$h = fopen( $this->dir . 'base.sql', 'rb' );
		fseek( $h, -200, SEEK_END );
		if ( false === strpos( (string) fread( $h, 200 ), '-- Fin' ) ) {
			throw new Exception( 'La base de datos de esta copia está incompleta. Elegí otra.' );
		}
		$this->s['stage'] = 'importar';
		$this->s['p']     = 0;
		return 'Base de datos lista para importar…';
	}

	/** Importa la base, línea por línea. */
	private function st_importar( $until ) {
		$c = $this->db( $this->s['db'] );
		$c->query( 'SET foreign_key_checks = 0' );
		$c->query( "SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO'" );
		$h    = fopen( $this->dir . 'base.sql', 'rb' );
		$size = filesize( $this->dir . 'base.sql' );
		fseek( $h, $this->s['p'] );
		while ( microtime( true ) < $until ) {
			$q = fgets( $h );
			if ( false === $q ) {
				$this->s['stage'] = 'cerrar';
				break;
			}
			$x = rtrim( $q );
			if ( '' !== $x && 0 !== strpos( $x, '--' ) && ! $c->query( $x ) ) {
				$cr = 0 === stripos( $x, 'CREATE TABLE' );
				// Cotejamiento de otra versión de MySQL o MariaDB.
				if ( $cr && in_array( $c->errno, array( 1273, 1253 ), true ) && $c->query( preg_replace( array( '/utf8mb4_(?:0900|uca1400)[a-z0-9_]*/i', '/utf8mb3/i' ), array( 'utf8mb4_unicode_ci', 'utf8' ), $x ) ) ) {
					$this->s['p'] = ftell( $h );
					continue;
				}
				if ( $cr || in_array( $c->errno, array( 2006, 2013, 1142, 1044, 1114, 1021 ), true ) ) {
					throw new Exception( 'La base de datos rechazó la importación: ' . $c->error );
				}
				if ( count( $this->s['errors'] ) < 20 ) {
					$this->s['errors'][] = substr( $x, 0, 60 ) . '… → ' . $c->error;
				}
			}
			$this->s['p'] = ftell( $h );
		}
		@file_put_contents( $this->root . '.maintenance', '<?php $upgrading = ' . time() . ';' );
		$this->s['pct'] = 82 + (int) ( 17 * $this->s['p'] / max( 1, $size ) );
		return 'Importando la base de datos: ' . (int) ( 100 * $this->s['p'] / max( 1, $size ) ) . '%';
	}

	/** Cierre. */
	private function st_cerrar() {
		@unlink( $this->root . '.maintenance' );
		$this->s['stage'] = 'fin';
		return 'Listo';
	}

	/** Borra lo temporal y este archivo. */
	public function cleanup() {
		foreach ( (array) scandir( $this->dir ) as $n ) {
			if ( is_file( $this->dir . $n ) ) {
				@unlink( $this->dir . $n );
			}
		}
		@rmdir( $this->dir );
		@unlink( __FILE__ );
	}
}

function e( $t ) {
	return htmlspecialchars( (string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

$cfg = json_decode( base64_decode( '{{CFG}}' ), true );
$R   = new Opro_Restaurar( $cfg, '{{HASH}}' );
$err = '';
$in  = array_map( function ( $v ) {
	return is_string( $v ) ? $v : '';
}, $_POST );

header( 'X-Robots-Tag: noindex' );
header( 'X-Frame-Options: DENY' );
header( 'Referrer-Policy: no-referrer' );
header( 'Cache-Control: no-store' );

if ( PHP_VERSION_ID < 70400 || '' !== OPRO_Vault::missing() || ! class_exists( 'ZipArchive' ) || ! class_exists( 'mysqli' ) ) {
	exit( 'Este hosting no alcanza para restaurar: hacen falta PHP 7.4 o superior, ZIP, mysqli, cURL y OpenSSL. Pedile al soporte que los active.' );
}

$do = isset( $in['do'] ) ? $in['do'] : '';
if ( '' !== $do ) {
	try {
		if ( 'login' === $do ) {
			$R->login( $in['pass'] ?? '' );
			header( 'Location: ' . basename( __FILE__ ) );
			exit;
		}
		if ( ! $R->logged() ) {
			throw new Exception( 'La sesión venció: volvé a escribir la clave de recuperación.' );
		}
		if ( 'connect' === $do ) {
			$R->connect( $in );
		} elseif ( 'otra' === $do && empty( $R->s['stage'] ) ) {
			unset( $R->s['list'], $R->s['src'] );
			$R->save();
		} elseif ( 'begin' === $do && ( empty( $R->s['stage'] ) || in_array( $R->s['stage'], array( 'indice', 'bajar', 'nucleo' ), true ) ) ) {
			$R->begin( $in );
		} elseif ( 'step' === $do ) {
			header( 'Content-Type: application/json' );
			exit( json_encode( $R->step() ) );
		}
		header( 'Location: ' . basename( __FILE__ ) );
		exit;
	} catch ( Throwable $x ) {
		$err = $x->getMessage();
		if ( 'step' === $do ) {
			header( 'Content-Type: application/json' );
			exit( json_encode( array( 'error' => $err ) ) );
		}
	}
}
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Restaurar <?php echo e( $cfg['site'] ); ?></title>
<style>body{font:16px/1.5 system-ui,sans-serif;background:#f0f0f1;color:#1d2327;margin:0}main{max-width:640px;margin:40px auto;background:#fff;padding:28px 32px;border:1px solid #dcdcde;border-radius:8px}h1{font-size:22px;margin:0 0 4px}p.s{color:#50575e;margin:0 0 20px}label{display:block;margin:14px 0 4px;font-weight:600}label.c{font-weight:400;display:flex;gap:8px;align-items:flex-start}input[type=text],input[type=password],select{width:100%;box-sizing:border-box;padding:9px;border:1px solid #8c8f94;border-radius:4px;font:inherit}button{margin-top:20px;padding:10px 20px;background:#2271b1;color:#fff;border:0;border-radius:4px;font:inherit;cursor:pointer}button.l{background:none;color:#2271b1;padding:10px 0;margin-left:14px}.e{background:#fcf0f1;border-left:4px solid #d63638;padding:10px 14px;margin:14px 0}.w{background:#fcf9e8;border-left:4px solid #dba617;padding:10px 14px;margin:14px 0}.g{background:#edfaef;border-left:4px solid #00a32a;padding:10px 14px}.b{height:14px;background:#dcdcde;border-radius:7px;overflow:hidden;margin:18px 0 8px}.b i{display:block;height:100%;width:0;background:#2271b1;transition:width .4s}fieldset{border:0;padding:0;margin:0}@media(max-width:700px){main{margin:0;border:0;border-radius:0;padding:20px}}</style></head><body><main>
<h1>Restaurar <?php echo e( $cfg['site'] ); ?></h1><p class="s">Reconstruye el sitio desde una copia externa de Optimizador Pro.</p>
<?php if ( '' !== $err ) : ?><div class="e"><?php echo e( $err ); ?></div><?php endif; ?>
<?php if ( ! $R->logged() ) : ?>
<form method="post"><input type="hidden" name="do" value="login"><label for="p">Clave de recuperación</label><input type="text" id="p" name="pass" autocomplete="off" autofocus placeholder="XXXXX-XXXXX-XXXXX-XXXXX-XXXXX-XXXXX"><p class="s" style="margin-top:8px">Es la que te mostró el plugin cuando activaste las copias externas.</p><button>Entrar</button></form>
<?php elseif ( ! empty( $R->s['stage'] ) ) : ?>
<div id="x"><p id="t">Preparando…</p><div class="b"><i id="i"></i></div><p class="s">No cierres esta ventana. Si se corta, volvé a abrir esta página: sigue donde quedó.</p></div>
<script>
(function(){var $=function(i){return document.getElementById(i)},f=0;
function err(m){$("t").textContent=m;$("t").className="e";var b=document.createElement("button");b.textContent="Seguir";b.onclick=function(){b.remove();$("t").className="";f=0;go()};$("x").appendChild(b)}
function li(t,a){var u=document.createElement("ul");a.forEach(function(s){var l=document.createElement("li");l.textContent=s;u.appendChild(l)});var p=document.createElement("p");p.textContent=t;$("x").appendChild(p);$("x").appendChild(u)}
function go(){fetch(location.pathname,{method:"POST",credentials:"same-origin",body:new URLSearchParams({"do":"step"})}).then(function(r){return r.json()}).then(function(r){f=0;if(r.error){err(r.error);return}$("t").textContent=r.txt;$("i").style.width=r.pct+"%";
if(!r.fin){setTimeout(go,300);return}
$("x").textContent="";var g=document.createElement("p");g.className="g";g.textContent="El sitio quedó restaurado. ";if(/^https?:\/\//.test(r.url)){var a=document.createElement("a");a.href=r.url;a.textContent="Abrir "+r.url;g.appendChild(a)}$("x").appendChild(g);
li("Qué hacer ahora:",["Entrá al panel y cambiá las contraseñas de los administradores, del hosting, del FTP y de la base de datos.","Actualizá WordPress, los plugins y el tema: el ataque pudo entrar por uno viejo.","Volvé a cargar los tokens de Optimizador Pro si elegiste cerrar todas las sesiones.","Lo que había antes quedó apartado en la carpeta "+r.old+". Borrala cuando confirmes que todo anda."]);
if(r.extra.length)li("Estas carpetas no son de WordPress y no se tocaron. Si no las conocés, revisalas:",r.extra);
if(r.errors.length)li("La base se importó con avisos:",r.errors)}).catch(function(){if(++f>6){err("El hosting no responde. Esperá un minuto y tocá Seguir.");return}setTimeout(go,4000)})}
go()})();
</script>
<?php elseif ( empty( $R->s['list'] ) ) : $t = $cfg['type']; ?>
<form method="post"><input type="hidden" name="do" value="connect"><label for="ty">¿Dónde está la copia?</label><select id="ty" name="type"><option value="github"<?php echo 'github' === $t ? ' selected' : ''; ?>>GitHub (repositorio privado)</option><option value="s3"<?php echo 's3' === $t ? ' selected' : ''; ?>>Almacenamiento S3 (Backblaze, Cloudflare R2, Amazon…)</option><option value="carpeta">Ya la subí a la carpeta "copias", al lado de este archivo</option></select>
<fieldset data-t="github"><label for="re">Repositorio</label><input type="text" id="re" name="repo" value="<?php echo e( $cfg['repo'] ?? '' ); ?>"><label for="to">Token de GitHub (alcanza con permiso de lectura)</label><input type="password" id="to" name="token" autocomplete="off"></fieldset>
<fieldset data-t="s3"><?php foreach ( array( 'endpoint' => 'Dirección del servicio', 'region' => 'Región', 'bucket' => 'Bucket', 'key' => 'Identificador de la clave' ) as $k => $l ) : ?><label for="<?php echo $k; ?>"><?php echo e( $l ); ?></label><input type="text" id="<?php echo $k; ?>" name="<?php echo $k; ?>" value="<?php echo e( $cfg[ $k ] ?? '' ); ?>"><?php endforeach; ?><label for="se">Clave secreta</label><input type="password" id="se" name="secret" autocomplete="off"></fieldset>
<button>Buscar las copias</button></form>
<script>(function(){var s=document.getElementById("ty");function v(){document.querySelectorAll("fieldset").forEach(function(f){f.hidden=f.getAttribute("data-t")!==s.value})}s.onchange=v;v()})();</script>
<?php else : $d = $R->db_guess(); $fu = array(); $dbs = array(); foreach ( $R->s['list'] as $b ) { $n = substr( $b['id'], 6, 2 ) . '/' . substr( $b['id'], 4, 2 ) . '/' . substr( $b['id'], 0, 4 ) . ' ' . substr( $b['id'], 9, 2 ) . ':' . substr( $b['id'], 11, 2 ) . ' (UTC)'; if ( strpos( $b['id'], '-full-' ) ) { $fu[ $b['id'] ] = $n; } else { $dbs[ $b['id'] ] = $n; } } ?>
<form method="post"><input type="hidden" name="do" value="begin">
<?php if ( ! $fu ) : ?><div class="e">Solo hay copias de la base de datos: falta una copia completa para rehacer el sitio.</div><?php endif; ?>
<label for="fu">Copia completa (archivos)</label><select id="fu" name="full"><?php foreach ( $fu as $i => $n ) : ?><option value="<?php echo e( $i ); ?>"><?php echo e( $n ); ?></option><?php endforeach; ?></select>
<label for="dk">Base de datos</label><select id="dk" name="db"><option value="">La misma fecha que los archivos</option><?php foreach ( $dbs as $i => $n ) : ?><option value="<?php echo e( $i ); ?>"><?php echo e( $n ); ?></option><?php endforeach; ?></select>
<div class="w">Si fue un ataque, elegí una fecha <strong>anterior</strong> a cuando empezó. Una copia hecha después puede traer el problema adentro.</div>
<?php foreach ( array( 'DB_NAME' => 'Nombre de la base de datos', 'DB_USER' => 'Usuario de la base', 'DB_PASSWORD' => 'Contraseña de la base', 'DB_HOST' => 'Servidor de la base (casi siempre localhost)' ) as $k => $l ) : ?><label for="<?php echo $k; ?>"><?php echo e( $l ); ?></label><input type="<?php echo 'DB_PASSWORD' === $k ? 'password' : 'text'; ?>" id="<?php echo $k; ?>" name="<?php echo $k; ?>" value="<?php echo e( $d[ $k ] ); ?>" autocomplete="off"><?php endforeach; ?>
<label class="c"><input type="checkbox" name="salts" value="1" checked> Fue un ataque: cerrar todas las sesiones abiertas (después hay que volver a cargar los tokens guardados en Optimizador Pro)</label>
<label class="c"><input type="checkbox" name="ok" value="1"> Entiendo que se reemplazan los archivos y la base de datos de este sitio. Los archivos actuales quedan apartados; la base actual no.</label>
<button>Restaurar el sitio</button></form><form method="post" style="display:inline"><input type="hidden" name="do" value="otra"><button class="l">Buscar en otro lugar</button></form>
<?php endif; ?>
</main></body></html>
