<?php
/**
 * Registro de actividad: ingresos, intentos fallidos, bloqueos y cambios sensibles.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bitácora liviana (últimos 400 eventos, sin autoload).
 */
class OPRO_Activity {

	const OPTION = 'opro_activity';
	const MAX    = 400;

	/**
	 * Hooks de eventos sensibles (siempre activos, son baratos).
	 */
	public static function init() {
		add_action( 'user_register', array( __CLASS__, 'on_user_register' ) );
		add_action( 'set_user_role', array( __CLASS__, 'on_role' ), 10, 3 );
		add_action( 'activated_plugin', array( __CLASS__, 'on_plugin' ), 10, 1 );
		add_action( 'deactivated_plugin', array( __CLASS__, 'on_plugin_off' ), 10, 1 );
		add_action( 'deleted_plugin', array( __CLASS__, 'on_plugin_deleted' ), 10, 2 );
		add_action( 'switch_theme', array( __CLASS__, 'on_theme' ), 10, 1 );
		add_action( 'after_password_reset', array( __CLASS__, 'on_password_reset' ), 10, 1 );
		add_action( 'profile_update', array( __CLASS__, 'on_profile_update' ), 10, 3 );
	}

	/**
	 * Tipos de evento.
	 *
	 * @return array clave => [ etiqueta, gravedad ok|info|warn|fail ]
	 */
	public static function types() {
		return array(
			'login'        => array( __( 'Ingreso', 'optimizador-pro' ), 'ok' ),
			'login_fail'   => array( __( 'Intento fallido', 'optimizador-pro' ), 'warn' ),
			'lockout'      => array( __( 'IP bloqueada', 'optimizador-pro' ), 'fail' ),
			'2fa_fail'     => array( __( 'Código de 2 pasos incorrecto', 'optimizador-pro' ), 'warn' ),
			'google'       => array( __( 'Google vinculado', 'optimizador-pro' ), 'ok' ),
			'unlock'       => array( __( 'Se destrabó wp-config.php', 'optimizador-pro' ), 'warn' ),
			'2fa_on'       => array( __( '2 pasos activado', 'optimizador-pro' ), 'ok' ),
			'2fa_off'      => array( __( '2 pasos desactivado', 'optimizador-pro' ), 'warn' ),
			'new_ip'       => array( __( 'Administrador desde IP nueva', 'optimizador-pro' ), 'info' ),
			'user_new'     => array( __( 'Usuario creado', 'optimizador-pro' ), 'info' ),
			'role_admin'   => array( __( 'Nuevo administrador', 'optimizador-pro' ), 'fail' ),
			'role'         => array( __( 'Cambio de rol', 'optimizador-pro' ), 'info' ),
			'password'     => array( __( 'Contraseña cambiada', 'optimizador-pro' ), 'info' ),
			'plugin'       => array( __( 'Plugin activado', 'optimizador-pro' ), 'info' ),
			'plugin_off'   => array( __( 'Plugin desactivado', 'optimizador-pro' ), 'info' ),
			'plugin_del'   => array( __( 'Plugin borrado', 'optimizador-pro' ), 'warn' ),
			'theme'        => array( __( 'Tema cambiado', 'optimizador-pro' ), 'info' ),
			'pwned'        => array( __( 'Contraseña filtrada', 'optimizador-pro' ), 'warn' ),
			'blocked'      => array( __( 'Pedido bloqueado', 'optimizador-pro' ), 'warn' ),
		);
	}

	/**
	 * ¿Se puede creer en el encabezado de IP? Solo si quien se conecta es un proxy confiable.
	 *
	 * @param string $header Encabezado.
	 * @return bool
	 */
	public static function header_trusted( $header ) {
		$ra = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $ra ) {
			return false;
		}
		// Un proxy del propio hosting (red privada o el mismo servidor) sí es confiable.
		if ( ! filter_var( $ra, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return true;
		}
		// Desde internet, solo Cloudflare puede decir cuál es la IP real.
		return class_exists( 'OPRO_Antispam' ) && OPRO_Antispam::via_cloudflare();
	}

	/**
	 * ¿El encabezado configurado es confiable en este pedido? (para avisar en el panel).
	 *
	 * @return bool
	 */
	public static function ip_header_ok() {
		$c      = get_option( 'opro_login', array() );
		$header = ( is_array( $c ) && ! empty( $c['ip_header'] ) ) ? $c['ip_header'] : 'REMOTE_ADDR';
		return 'REMOTE_ADDR' === $header || ! isset( $_SERVER[ $header ] ) || self::header_trusted( $header );
	}

	/**
	 * IP del visitante (solo se cree en un encabezado de proxy si el pedido viene de un proxy confiable).
	 *
	 * @return string
	 */
	public static function ip() {
		$c      = get_option( 'opro_login', array() );
		$header = ( is_array( $c ) && ! empty( $c['ip_header'] ) ) ? $c['ip_header'] : 'REMOTE_ADDR';
		$allow  = array( 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' );
		$header = in_array( $header, $allow, true ) ? $header : 'REMOTE_ADDR';
		if ( 'REMOTE_ADDR' !== $header && ! self::header_trusted( $header ) ) {
			$header = 'REMOTE_ADDR'; // El encabezado no viene de un proxy confiable: se podría inventar.
		}
		$raw    = isset( $_SERVER[ $header ] ) ? (string) wp_unslash( $_SERVER[ $header ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( 'HTTP_X_FORWARDED_FOR' === $header ) {
			// v2.5: la primera IP de la lista la puede inventar el visitante. Cada proxy agrega la que ve al final:
			// se toma la última que no sea de una red interna (la que agregó el proxy confiable).
			$list = array_reverse( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
			$raw  = $list ? $list[0] : '';
			foreach ( $list as $cand ) {
				if ( filter_var( $cand, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					$raw = $cand;
					break;
				}
			}
		}
		if ( 'REMOTE_ADDR' === $header ) {
			$ip = filter_var( trim( $raw ), FILTER_VALIDATE_IP );
		} else {
			// v2.9.1: desde un encabezado solo se acepta una IP pública. Antes "CF-Connecting-IP: 127.0.0.1"
			// hacía pasar al visitante por el propio servidor y se salteaba todo el firewall.
			$ip = filter_var( trim( $raw ), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		if ( ! $ip ) {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		return $ip ? (string) $ip : '0.0.0.0';
	}

	/**
	 * Red de una IP, para contar y bloquear (v2.13). En IPv6 cada conexión hogareña o servidor recibe una red /64
	 * entera: bloquear una sola dirección no sirve, porque el atacante cambia a otra. En IPv4 es la misma IP.
	 *
	 * @param string $ip IP.
	 * @return string IP, o la dirección base de su /64.
	 */
	public static function net( $ip ) {
		if ( false === strpos( (string) $ip, ':' ) ) {
			return (string) $ip;
		}
		$b = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $b || 16 !== strlen( $b ) || '::1' === $ip ) {
			return (string) $ip;
		}
		if ( str_repeat( "\0", 10 ) . "\xff\xff" === substr( $b, 0, 12 ) ) {
			return (string) inet_ntop( substr( $b, 12 ) ); // IPv4 escrita como IPv6.
		}
		return (string) inet_ntop( substr( $b, 0, 8 ) . str_repeat( "\0", 8 ) );
	}

	/**
	 * Agrega un evento.
	 *
	 * @param string $type Tipo.
	 * @param string $msg  Detalle.
	 * @param string $user Usuario (login).
	 */
	public static function log( $type, $msg = '', $user = '' ) {
		$log = get_option( self::OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 120 ) : '';
		// Varios intentos fallidos seguidos de la misma IP se agrupan para no inflar el registro.
		$ip   = self::ip();
		$last = end( $log );
		if ( $last && 'login_fail' === $type && $last['type'] === $type && $last['ip'] === $ip && time() - $last['time'] < 600 ) {
			$k                    = key( $log );
			$log[ $k ]['count']   = ( isset( $last['count'] ) ? (int) $last['count'] : 1 ) + 1;
			$log[ $k ]['time']    = time();
			$log[ $k ]['user']    = substr( sanitize_user( $user ), 0, 60 );
			update_option( self::OPTION, $log, false );
			return;
		}
		$log[] = array(
			'time'  => time(),
			'type'  => sanitize_key( $type ),
			'msg'   => substr( wp_strip_all_tags( (string) $msg ), 0, 300 ),
			'user'  => substr( sanitize_user( (string) $user ), 0, 60 ),
			'ip'    => $ip,
			'ua'    => $ua,
			'count' => 1,
		);
		if ( count( $log ) > self::MAX ) {
			$log = array_slice( $log, - self::MAX );
		}
		update_option( self::OPTION, $log, false );
	}

	/**
	 * Eventos, del más nuevo al más viejo.
	 *
	 * @param string $type Filtrar por tipo ('' = todos).
	 * @return array
	 */
	public static function all( $type = '' ) {
		$log = get_option( self::OPTION, array() );
		$log = is_array( $log ) ? array_reverse( $log ) : array();
		if ( '' !== $type ) {
			$log = array_values(
				array_filter(
					$log,
					function ( $e ) use ( $type ) {
						return $e['type'] === $type;
					}
				)
			);
		}
		return $log;
	}

	/** Usuario nuevo. @param int $id ID. */
	public static function on_user_register( $id ) {
		$u = get_userdata( $id );
		if ( $u ) {
			/* translators: 1: user, 2: roles */
			self::log( 'user_new', sprintf( __( '%1$s (%2$s)', 'optimizador-pro' ), $u->user_login, implode( ', ', (array) $u->roles ) ), $u->user_login );
		}
	}

	/**
	 * Cambio de rol.
	 *
	 * @param int    $id   ID.
	 * @param string $role Rol nuevo.
	 * @param array  $old  Roles anteriores.
	 */
	public static function on_role( $id, $role, $old ) {
		$u = get_userdata( $id );
		if ( ! $u ) {
			return;
		}
		/* translators: 1: old roles, 2: new role */
		self::log( 'administrator' === $role ? 'role_admin' : 'role', sprintf( __( '%1$s → %2$s', 'optimizador-pro' ), implode( ', ', (array) $old ), $role ), $u->user_login );
	}

	/** Plugin activado. @param string $p Archivo. */
	public static function on_plugin( $p ) {
		self::log( 'plugin', dirname( $p ) );
	}

	/** Plugin desactivado. @param string $p Archivo. */
	public static function on_plugin_off( $p ) {
		self::log( 'plugin_off', dirname( $p ) );
	}

	/**
	 * Plugin borrado.
	 *
	 * @param string $p  Archivo.
	 * @param bool   $ok Resultado.
	 */
	public static function on_plugin_deleted( $p, $ok ) {
		if ( $ok ) {
			self::log( 'plugin_del', dirname( $p ) );
		}
	}

	/** Tema. @param string $name Nombre. */
	public static function on_theme( $name ) {
		self::log( 'theme', $name );
	}

	/** Contraseña restablecida. @param WP_User $u Usuario. */
	public static function on_password_reset( $u ) {
		self::log( 'password', __( 'Restablecida por email', 'optimizador-pro' ), $u->user_login );
	}

	/**
	 * Cambio de contraseña desde el perfil.
	 *
	 * @param int     $id   ID.
	 * @param WP_User $old  Datos anteriores.
	 * @param array   $data Datos nuevos.
	 */
	public static function on_profile_update( $id, $old, $data = array() ) {
		$u = get_userdata( $id );
		if ( $u && $old && $u->user_pass !== $old->user_pass ) {
			self::log( 'password', __( 'Cambiada desde el perfil', 'optimizador-pro' ), $u->user_login );
		}
	}

	/**
	 * ¿Se puede escribir otra vez en este registro este minuto? (v2.10)
	 * Bajo ataque, cada pedido reescribía registros de cientos de KB en la base y la saturaba antes que el ataque.
	 * El contador vive en APCu si está, o en un archivo chico de wp-content/opro-data (nunca en la base).
	 *
	 * @param string $bucket  Registro (letras y números).
	 * @param int    $per_min Escrituras permitidas por minuto.
	 * @return bool
	 */
	public static function allow_write( $bucket, $per_min ) {
		$bucket = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $bucket ) );
		$minute = (int) floor( time() / 60 );
		if ( function_exists( 'apcu_inc' ) && function_exists( 'apcu_enabled' ) && apcu_enabled() ) {
			$k = 'opro_w_' . $bucket . '_' . $minute;
			$n = apcu_inc( $k, 1, $ok, 120 );
			return false === $n ? true : $n <= $per_min;
		}
		$dir = trailingslashit( WP_CONTENT_DIR ) . 'opro-data';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return true;
		}
		$fh = @fopen( $dir . '/w-' . $bucket . '.txt', 'c+' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return true;
		}
		flock( $fh, LOCK_EX );
		$raw = (string) stream_get_contents( $fh );
		list( $m, $n ) = array_map( 'intval', array_pad( explode( ':', $raw ), 2, 0 ) );
		$n = $m === $minute ? $n + 1 : 1;
		ftruncate( $fh, 0 );
		rewind( $fh );
		fwrite( $fh, $minute . ':' . $n ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		flock( $fh, LOCK_UN );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $n <= $per_min;
	}
}
