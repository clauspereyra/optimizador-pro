<?php
/**
 * Copias fuera del servidor: manda cada copia cifrada a un repositorio privado de GitHub o a un almacenamiento S3.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trabaja por pasos cortos, después de que OPRO_Backup termina una copia. El cifrado y el transporte están en OPRO_Vault.
 */
class OPRO_Remote {

	const CFG  = 'opro_remote';
	const JOB  = 'opro_remote_job';
	const LAST = 'opro_remote_last';
	const STEP = 'opro_remote_step';

	/**
	 * Configuración.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::CFG, array() );
		return array_merge(
			array(
				'on'        => 0,
				'type'      => 'github',
				'repo'      => '',
				'token'     => '', // Cifrado.
				'endpoint'  => '',
				'region'    => 'auto',
				'bucket'    => '',
				'key'       => '',
				'secret'    => '', // Cifrado.
				'pass'      => '', // Clave de recuperación, cifrada.
				'hash'      => '',
				'salt'      => '',
				'keep_db'   => 14,
				'keep_full' => 4,
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * Nombre corto del sitio, para no mezclar copias de varios en el mismo lugar.
	 *
	 * @return string
	 */
	public static function slug() {
		$u = wp_parse_url( home_url() );
		$s = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( ( isset( $u['host'] ) ? $u['host'] : 'sitio' ) . ( isset( $u['path'] ) ? $u['path'] : '' ) ) ), '-' );
		return substr( $s, 0, 60 );
	}

	/**
	 * Datos del destino.
	 *
	 * @param bool $secrets Con las claves (false = para el restaurador, que las pide).
	 * @return array
	 */
	public static function target( $secrets = true ) {
		$c = self::config();
		$o = array(
			'type'       => $c['type'],
			'site'       => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'repo'       => $c['repo'],
			'api'        => defined( 'OPRO_GITHUB_API' ) ? OPRO_GITHUB_API : 'https://api.github.com',
			'uploads'    => defined( 'OPRO_GITHUB_API' ) ? OPRO_GITHUB_API : 'https://uploads.github.com',
			'prefix_tag' => self::slug() . '-',
			'endpoint'   => $c['endpoint'],
			'region'     => $c['region'],
			'bucket'     => $c['bucket'],
			'prefix'     => self::slug() . '/',
		);
		if ( $secrets ) {
			$o['token']  = OPRO_Tracking::decrypt( $c['token'] );
			$o['key']    = $c['key'];
			$o['secret'] = OPRO_Tracking::decrypt( $c['secret'] );
		}
		return $o;
	}

	/**
	 * Conexión.
	 *
	 * @return OPRO_Vault
	 */
	private static function vault() {
		$v     = new OPRO_Vault( self::target() );
		$v->ca = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
		return $v;
	}

	/**
	 * Clave de recuperación.
	 *
	 * @return string
	 */
	public static function pass() {
		return OPRO_Tracking::decrypt( self::config()['pass'] );
	}

	/**
	 * Guarda el destino y lo prueba. No empieza a mandar hasta que se confirme la clave de recuperación.
	 *
	 * @param array $in Datos.
	 * @return array|WP_Error
	 */
	public static function save( $in ) {
		$miss = OPRO_Vault::missing();
		if ( '' !== $miss ) {
			/* translators: %s: PHP extensions */
			return new WP_Error( 'opro_rm', sprintf( __( 'Al hosting le falta %s: pedile al soporte que lo active.', 'optimizador-pro' ), $miss ) );
		}
		$c         = self::config();
		$c['type'] = 's3' === ( $in['type'] ?? '' ) ? 's3' : 'github';
		if ( 'github' === $c['type'] ) {
			$repo = trim( preg_replace( '#^https?://github\.com/|\.git$#', '', trim( (string) ( $in['repo'] ?? '' ) ) ), '/' );
			if ( ! preg_match( '#^[A-Za-z0-9-]+/[A-Za-z0-9._-]+$#', $repo ) ) {
				return new WP_Error( 'opro_rm', __( 'Escribí el repositorio como usuario/nombre.', 'optimizador-pro' ) );
			}
			$c['repo'] = $repo;
			if ( ! empty( $in['token'] ) ) {
				$c['token'] = OPRO_Tracking::encrypt( trim( $in['token'] ) );
			}
		} else {
			$end = rtrim( trim( (string) ( $in['endpoint'] ?? '' ) ), '/' );
			if ( '' !== $end && ! preg_match( '#^https?://#i', $end ) ) {
				$end = 'https://' . $end;
			}
			if ( ! preg_match( '#^https://[A-Za-z0-9.-]+(:\d+)?$#', $end ) && ! ( defined( 'OPRO_GITHUB_API' ) && preg_match( '#^http://127\.0\.0\.1:\d+$#', $end ) ) ) {
				return new WP_Error( 'opro_rm', __( 'La dirección del servicio tiene que ser https y sin carpetas (por ejemplo https://s3.us-west-004.backblazeb2.com).', 'optimizador-pro' ) );
			}
			$c['endpoint'] = $end;
			foreach ( array( 'region', 'bucket', 'key' ) as $k ) {
				$c[ $k ] = preg_replace( '/[^A-Za-z0-9._\/+=-]/', '', (string) ( $in[ $k ] ?? '' ) );
			}
			$c['region'] = '' === $c['region'] ? 'auto' : $c['region'];
			if ( ! empty( $in['secret'] ) ) {
				$c['secret'] = OPRO_Tracking::encrypt( trim( $in['secret'] ) );
			}
		}
		foreach ( array( 'keep_db' => 60, 'keep_full' => 12 ) as $k => $max ) {
			if ( isset( $in[ $k ] ) ) {
				$c[ $k ] = max( 2, min( $max, absint( $in[ $k ] ) ) );
			}
		}
		if ( '' === self::pass() ) {
			$p         = OPRO_Vault::new_pass();
			$c['pass'] = OPRO_Tracking::encrypt( $p );
			$c['hash'] = password_hash( OPRO_Vault::tidy( $p ), PASSWORD_BCRYPT, array( 'cost' => 12 ) );
			$c['salt'] = bin2hex( random_bytes( 16 ) );
			$c['on']   = 0;
		}
		update_option( self::CFG, $c, false );
		try {
			self::vault()->test();
		} catch ( Exception $e ) {
			$c['on'] = 0;
			update_option( self::CFG, $c, false );
			return new WP_Error( 'opro_rm', $e->getMessage() );
		}
		delete_transient( 'opro_remote_list' );
		$c['tested'] = time();
		update_option( self::CFG, $c, false );
		return array( 'changed' => array( $c['on'] ? __( 'Destino guardado y probado.', 'optimizador-pro' ) : __( 'La conexión anduvo. Falta un paso: guardar la clave de recuperación.', 'optimizador-pro' ) ) );
	}

	/**
	 * El usuario confirma que guardó la clave: recién ahí se enciende.
	 *
	 * @param string $end Último grupo de la clave.
	 * @return array|WP_Error
	 */
	public static function confirm( $end ) {
		$c = self::config();
		$p = OPRO_Vault::tidy( self::pass() );
		if ( '' === $p || empty( $c['tested'] ) ) {
			return new WP_Error( 'opro_rm', __( 'Primero guardá y probá el destino.', 'optimizador-pro' ) );
		}
		if ( substr( $p, -5 ) !== OPRO_Vault::tidy( $end ) ) {
			return new WP_Error( 'opro_rm', __( 'Ese no es el último grupo de la clave. Copiala de donde la guardaste.', 'optimizador-pro' ) );
		}
		try {
			self::publish_help();
		} catch ( Exception $e ) {
			return new WP_Error( 'opro_rm', $e->getMessage() );
		}
		$c['on'] = 1;
		update_option( self::CFG, $c, false );
		$b = OPRO_Backup::config();
		if ( ! $b['db_daily'] || ! $b['files_weekly'] ) {
			OPRO_Backup::save_config(
				array(
					'db_daily'     => 1,
					'files_weekly' => 1,
				)
			);
		}
		return array( 'changed' => array( __( 'Copias externas activas: la base todos los días y el sitio completo una vez por semana. Hacé ahora la primera copia completa.', 'optimizador-pro' ) ) );
	}

	/**
	 * Deja en el destino las instrucciones y el restaurador: aunque el sitio desaparezca, están ahí.
	 *
	 * @throws Exception Si falla.
	 */
	private static function publish_help() {
		$v = self::vault();
		$d = self::slug();
		$v->put_text( $d . '/LEEME.md', self::readme() );
		$v->put_text( $d . '/restaurar.php', self::restorer() );
	}

	/**
	 * Instrucciones.
	 *
	 * @return string
	 */
	private static function readme() {
		$git = 'github' === self::config()['type'];
		return '# Copias de ' . wp_parse_url( home_url(), PHP_URL_HOST ) . "\n\n"
			. "Las hace Optimizador Pro. Están cifradas: sin la **clave de recuperación** no se pueden abrir, ni siquiera desde acá.\n\n"
			. "## Si el sitio se destruyó\n\n"
			. "1. Conseguí un hosting limpio (o vaciá el actual) con el dominio apuntando ahí, y creá una base de datos vacía.\n"
			. "2. Descargá el archivo `restaurar.php` de esta carpeta y subilo a la carpeta pública del sitio (`public_html`).\n"
			. "3. Abrí `https://tu-dominio/restaurar.php` y escribí la clave de recuperación.\n"
			. ( $git ? "4. Pegá un token de GitHub con permiso de lectura sobre este repositorio (GitHub → Settings → Developer settings → Fine-grained tokens → Contents: Read-only).\n" : "4. Escribí la clave del almacenamiento.\n" )
			. "5. Elegí la fecha. Si fue un ataque, una **anterior** al ataque.\n\n"
			. "El restaurador instala un WordPress limpio de la misma versión, repone los archivos y la base, y se borra solo.\n\n"
			. ( $git ? "Las copias están en la sección **Releases** de este repositorio.\n" : '' );
	}

	/**
	 * Arma el restaurador de este sitio. No lleva claves: solo la huella para comprobar la de recuperación.
	 *
	 * @return string PHP.
	 */
	public static function restorer() {
		$t = (string) file_get_contents( OPRO_DIR . 'includes/restaurador-plantilla.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$v = (string) file_get_contents( OPRO_DIR . 'includes/class-opro-vault.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$t = "<?php\n" . substr( $t, strpos( $t, "\n" ) + 1 );
		return strtr(
			$t,
			array(
				'/*{{VAULT}}*/' => substr( $v, strpos( $v, "\n" ) + 1 ),
				'{{HASH}}'      => self::config()['hash'],
				'{{CFG}}'       => base64_encode( (string) wp_json_encode( self::target( false ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			)
		);
	}

	/**
	 * Descarga del restaurador desde el panel.
	 */
	public static function download_restorer() {
		if ( ! OPRO_Admin::can_security() ) {
			wp_die( esc_html__( 'Sin permisos.', 'optimizador-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'opro_restorer' );
		if ( '' === self::config()['hash'] ) {
			wp_die( esc_html__( 'Primero configurá las copias externas.', 'optimizador-pro' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="restaurar.php"' );
		echo self::restorer(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Descarga de un archivo.
		exit;
	}

	/**
	 * Apaga las copias externas (las que ya están afuera quedan).
	 */
	public static function off() {
		$c       = self::config();
		$c['on'] = 0;
		update_option( self::CFG, $c, false );
		self::cancel();
	}

	/* =====================================================================
	 * Envío por pasos
	 * ================================================================== */

	/**
	 * Trabajo en curso.
	 *
	 * @return array|null
	 */
	public static function job() {
		$j = get_option( self::JOB );
		return is_array( $j ) ? $j : null;
	}

	/**
	 * Pone una copia terminada en la fila de envío.
	 *
	 * @param array $b Copia (como la guarda OPRO_Backup).
	 */
	public static function queue( $b ) {
		$c = self::config();
		if ( ! $c['on'] || 'pilot' === $b['by'] ) {
			return;
		}
		$old = self::job();
		if ( $old ) {
			self::drop( $old ); // La copia nueva reemplaza a la que no se terminó de mandar.
		}
		$dir   = OPRO_Backup::dir();
		$files = array();
		foreach ( $b['files'] as $f ) {
			$files[] = array(
				'name'   => $f,
				'size'   => is_wp_error( $dir ) ? 0 : (int) @filesize( $dir . $f ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				'pieces' => 0,
				'sha'    => '',
			);
		}
		$id = substr( $b['id'], 0, 15 ) . '-' . ( 'full' === $b['kind'] ? 'full' : 'db' ) . '-' . substr( $b['id'], 16 );
		update_option(
			self::JOB,
			array(
				'id'      => $id,
				'kind'    => $b['kind'],
				'time'    => $b['time'],
				'files'   => $files,
				'ref'     => '',
				'f'       => 0,
				'p'       => 0,
				'tries'   => 0,
				'touched' => time(),
			),
			false
		);
		self::chain( 10 );
	}

	/**
	 * Programa el próximo paso.
	 *
	 * @param int $in Segundos.
	 */
	private static function chain( $in ) {
		wp_clear_scheduled_hook( self::STEP );
		wp_schedule_single_event( time() + $in, self::STEP );
	}

	/**
	 * Paso desde WP-Cron.
	 */
	public static function cron_step() {
		$r = self::step();
		if ( ! is_wp_error( $r ) && empty( $r['finished'] ) ) {
			self::chain( 10 );
		}
	}

	/**
	 * Tarea diaria: retoma un envío que quedó colgado.
	 */
	public static function daily() {
		if ( self::config()['on'] && self::job() && ! wp_next_scheduled( self::STEP ) ) {
			self::chain( 60 );
		}
	}

	/**
	 * Avanza el envío unos segundos.
	 *
	 * @return array|WP_Error
	 */
	public static function step() {
		$j = self::job();
		if ( ! $j ) {
			return array( 'finished' => true );
		}
		$dir = OPRO_Backup::dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$lock = @fopen( $dir . 'envio.lock', 'c' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
			return self::progress( $j );
		}
		wp_cache_delete( self::JOB, 'options' );
		$j = self::job();
		if ( ! $j ) {
			return array( 'finished' => true );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 150 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$until = microtime( true ) + 15;
		if ( '' === self::pass() ) {
			self::fail( $j, __( 'No se puede leer la clave de recuperación: volvé a configurar las copias externas.', 'optimizador-pro' ) );
			return new WP_Error( 'opro_rm', __( 'No se puede leer la clave de recuperación: volvé a configurar las copias externas.', 'optimizador-pro' ) );
		}
		$tmp   = $dir . 'envio-' . substr( md5( $j['id'] ), 0, 12 ) . '.bin';
		try {
			$v    = self::vault();
			$c    = self::config();
			$salt = hex2bin( $c['salt'] );
			$key  = OPRO_Vault::key( self::pass(), $salt );
			if ( '' === $j['ref'] ) {
				$j['ref'] = $v->begin( $j['id'] );
				self::keep( $j );
			}
			while ( $j['f'] < count( $j['files'] ) && microtime( true ) < $until ) {
				$f    = $j['files'][ $j['f'] ];
				$path = $dir . $f['name'];
				if ( ! is_file( $path ) ) {
					throw new Exception( __( 'La copia local se borró antes de terminar de mandarla.', 'optimizador-pro' ) );
				}
				if ( 0 === $j['p'] ) {
					$j['files'][ $j['f'] ]['sha']    = hash_file( 'sha256', $path );
					$j['files'][ $j['f'] ]['pieces'] = max( 1, (int) ceil( $f['size'] / OPRO_Vault::PIECE ) );
				}
				OPRO_Vault::seal( $path, $j['p'], $tmp, $key, $salt );
				$v->upload( $j['ref'], $f['name'] . '.' . str_pad( (string) ( $j['p'] + 1 ), 3, '0', STR_PAD_LEFT ), $tmp );
				$j['p']++;
				if ( $j['p'] >= $j['files'][ $j['f'] ]['pieces'] ) {
					$j['f']++;
					$j['p'] = 0;
				}
				$j['tries'] = 0;
				self::keep( $j );
			}
			if ( $j['f'] >= count( $j['files'] ) ) {
				self::close( $v, $j, $key, $salt, $tmp );
				wp_delete_file( $tmp );
				return array(
					'finished' => true,
					'text'     => __( 'Copia guardada afuera.', 'optimizador-pro' ),
					'pct'      => 100,
				);
			}
		} catch ( Exception $e ) {
			wp_delete_file( $tmp );
			$j['tries']++;
			self::keep( $j );
			if ( $j['tries'] < 5 && is_file( $dir . $j['files'][0]['name'] ) ) {
				self::chain( 300 * $j['tries'] ); // Un corte pasajero: se reintenta con esperas cada vez más largas.
			} else {
				self::fail( $j, $e->getMessage() );
			}
			return new WP_Error( 'opro_rm', $e->getMessage() );
		}
		wp_delete_file( $tmp );
		return self::progress( $j );
	}

	/**
	 * Sube el índice, cierra la copia y borra las viejas.
	 *
	 * @param OPRO_Vault $v    Conexión.
	 * @param array      $j    Trabajo.
	 * @param string     $key  Clave.
	 * @param string     $salt Sal.
	 * @param string     $tmp  Archivo temporal.
	 * @throws Exception Si falla.
	 */
	private static function close( $v, $j, $key, $salt, $tmp ) {
		$m = array(
			'id'    => $j['id'],
			'kind'  => $j['kind'],
			'time'  => $j['time'],
			'url'   => home_url( '/' ),
			'wp'    => get_bloginfo( 'version' ),
			'php'   => PHP_VERSION,
			'files' => $j['files'],
		);
		file_put_contents( $tmp, OPRO_Vault::manifest( $m, $key, $salt ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$v->upload( $j['ref'], 'indice.json', $tmp );
		$size = array_sum( array_column( $j['files'], 'size' ) );
		$v->commit( $j['ref'], ( 'full' === $j['kind'] ? 'Sitio completo' : 'Base de datos' ) . ', ' . size_format( $size ) . '. Cifrada: se restaura con `restaurar.php` y la clave de recuperación.' );
		delete_option( self::JOB );
		wp_clear_scheduled_hook( self::STEP );
		delete_transient( 'opro_remote_list' );
		update_option(
			self::LAST,
			array(
				'time'  => time(),
				'ok'    => true,
				'kind'  => $j['kind'],
				'size'  => $size,
				'full'  => 'full' === $j['kind'] ? time() : (int) ( get_option( self::LAST )['full'] ?? 0 ),
				'error' => '',
			),
			false
		);
		if ( 'full' === $j['kind'] && OPRO_Backup::config()['lean'] ) {
			// v2.17: ya está afuera, completa y con su índice: la de acá solo ocupa lugar.
			foreach ( OPRO_Backup::all() as $b ) {
				if ( 'full' === $b['kind'] && (int) $b['time'] <= (int) $j['time'] ) {
					OPRO_Backup::delete( $b['id'] );
				}
			}
		}
		try {
			if ( 'full' === $j['kind'] ) {
				self::publish_help();
			}
			self::rotate( $v );
		} catch ( Exception $e ) {
			unset( $e ); // La copia ya está a salvo: la limpieza se repite la próxima vez.
		}
	}

	/**
	 * Deja las últimas N de cada tipo y, además, la primera completa de cada uno de los últimos 3 meses:
	 * un ataque puede tardar semanas en notarse.
	 *
	 * @param OPRO_Vault $v Conexión.
	 */
	private static function rotate( $v ) {
		$c = self::config();
		foreach ( self::expired( $v->backups(), $c['keep_db'], $c['keep_full'] ) as $b ) {
			$v->delete( $b['id'], $b['ref'] );
		}
	}

	/**
	 * Cuáles sobran.
	 *
	 * @param array[] $list Copias, la más nueva primero.
	 * @param int     $db   Bases a guardar.
	 * @param int     $full Completas a guardar.
	 * @return array[]
	 */
	public static function expired( $list, $db, $full ) {
		$month = array();
		foreach ( $list as $b ) { // De la más nueva a la más vieja: queda la primera de cada mes.
			if ( strpos( $b['id'], '-full-' ) ) {
				$month[ substr( $b['id'], 0, 6 ) ] = $b['id'];
			}
		}
		$month = array_slice( $month, 0, 3, true );
		$n     = array(
			'db'   => 0,
			'full' => 0,
		);
		$out   = array();
		foreach ( $list as $b ) {
			$k = strpos( $b['id'], '-full-' ) ? 'full' : 'db';
			$n[ $k ]++;
			if ( $n[ $k ] > ( 'full' === $k ? $full : $db ) && ! in_array( $b['id'], $month, true ) ) {
				$out[] = $b;
			}
		}
		return $out;
	}

	/**
	 * Guarda el avance.
	 *
	 * @param array $j Trabajo.
	 */
	private static function keep( $j ) {
		$j['touched'] = time();
		update_option( self::JOB, $j, false );
	}

	/**
	 * Error definitivo: se avisa por correo.
	 *
	 * @param array  $j   Trabajo.
	 * @param string $msg Motivo.
	 */
	private static function fail( $j, $msg ) {
		self::drop( $j );
		$l = get_option( self::LAST );
		update_option(
			self::LAST,
			array(
				'time'  => time(),
				'ok'    => false,
				'kind'  => $j['kind'],
				'size'  => 0,
				'full'  => is_array( $l ) ? (int) ( $l['full'] ?? 0 ) : 0,
				'error' => $msg,
			),
			false
		);
		OPRO_Alerts::send( 'remote_fail', __( 'La copia externa falló', 'optimizador-pro' ), $msg . "\n\n" . __( 'La copia local está hecha, pero no salió del hosting. Revisalo en Optimizador Pro → Protección → Copias fuera del servidor.', 'optimizador-pro' ), null );
	}

	/**
	 * Saca un envío a medias (también lo que haya quedado en GitHub).
	 *
	 * @param array $j Trabajo.
	 */
	private static function drop( $j ) {
		if ( '' !== $j['ref'] ) {
			try {
				self::vault()->delete( $j['id'], $j['ref'] );
			} catch ( Exception $e ) {
				unset( $e );
			}
		}
		delete_option( self::JOB );
		wp_clear_scheduled_hook( self::STEP );
	}

	/**
	 * Cancela el envío.
	 */
	public static function cancel() {
		$j = self::job();
		if ( $j ) {
			self::drop( $j );
		}
	}

	/**
	 * Progreso.
	 *
	 * @param array $j Trabajo.
	 * @return array
	 */
	public static function progress( $j ) {
		$all  = max( 1, array_sum( array_column( $j['files'], 'size' ) ) );
		$done = $j['p'] * OPRO_Vault::PIECE;
		for ( $i = 0; $i < $j['f']; $i++ ) {
			$done += $j['files'][ $i ]['size'];
		}
		return array(
			/* translators: %s: size */
			'text'     => sprintf( __( 'Mandando la copia cifrada (%s)', 'optimizador-pro' ), size_format( $all ) ),
			'pct'      => (int) min( 99, 100 * $done / $all ),
			'finished' => false,
		);
	}

	/**
	 * Copias que hay afuera (se recuerda 10 minutos).
	 *
	 * @return array|WP_Error
	 */
	public static function listing() {
		$l = get_transient( 'opro_remote_list' );
		if ( is_array( $l ) ) {
			return isset( $l['error'] ) ? new WP_Error( 'opro_rm', $l['error'] ) : $l;
		}
		try {
			$l = self::vault()->backups();
		} catch ( Exception $e ) {
			set_transient( 'opro_remote_list', array( 'error' => $e->getMessage() ), 2 * MINUTE_IN_SECONDS );
			return new WP_Error( 'opro_rm', $e->getMessage() );
		}
		set_transient( 'opro_remote_list', $l, 10 * MINUTE_IN_SECONDS );
		return $l;
	}

	/**
	 * Comprueba de verdad la última copia externa: la baja, la descifra y compara. Se usa la base, que es chica.
	 *
	 * @return array|WP_Error
	 */
	public static function verify() {
		$dir = OPRO_Backup::dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$a = $dir . 'verificar-' . wp_generate_password( 8, false ) . '.bin';
		$b = $a . '.out';
		try {
			$v = self::vault();
			$l = $v->backups();
			if ( ! $l ) {
				throw new Exception( __( 'Todavía no hay copias afuera.', 'optimizador-pro' ) );
			}
			$v->download( $l[0]['ref'], 'indice.json', $a );
			$m = OPRO_Vault::read_manifest( (string) file_get_contents( $a ), self::pass() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$f = $m['files'][0];
			for ( $p = 0; $p < $f['pieces']; $p++ ) {
				$v->download( $l[0]['ref'], $f['name'] . '.' . str_pad( (string) ( $p + 1 ), 3, '0', STR_PAD_LEFT ), $a );
				OPRO_Vault::open( $a, $f['name'], $p, $b, self::pass() );
			}
			if ( hash_file( 'sha256', $b ) !== $f['sha'] ) {
				throw new Exception( __( 'La copia bajó, pero no coincide con la original.', 'optimizador-pro' ) );
			}
			$r = array(
				/* translators: 1: date, 2: size */
				'changed' => array( sprintf( __( 'La base de la copia del %1$s se bajó, se descifró y coincide con la original (%2$s).', 'optimizador-pro' ), wp_date( 'd/m/Y H:i', $m['time'] ), size_format( $f['size'] ) ) ),
			);
		} catch ( Exception $e ) {
			$r = new WP_Error( 'opro_rm', $e->getMessage() );
		}
		foreach ( array( $a, $b ) as $x ) {
			if ( is_file( $x ) ) {
				wp_delete_file( $x );
			}
		}
		return $r;
	}

	/**
	 * Problemas para el vigilante.
	 *
	 * @return string[]
	 */
	public static function problems() {
		$c = self::config();
		if ( ! $c['on'] ) {
			return array();
		}
		$l = get_option( self::LAST );
		if ( is_array( $l ) && ! $l['ok'] ) {
			/* translators: %s: error */
			return array( sprintf( __( 'La última copia externa falló: %s', 'optimizador-pro' ), $l['error'] ) );
		}
		$since = is_array( $l ) ? (int) $l['time'] : (int) ( $c['tested'] ?? time() );
		if ( $since < time() - 4 * DAY_IN_SECONDS ) {
			return array( __( 'Hace más de 4 días que no sale una copia fuera del hosting.', 'optimizador-pro' ) );
		}
		return array();
	}
}
