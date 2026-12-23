<?php
/**
 * Cuentas (v2.13): contraseñas filtradas y verificación en dos pasos obligatoria para administradores.
 *
 * Contraseñas: se consulta Pwned Passwords (haveibeenpwned.com) con "k-anonymity": salen solo los primeros 5 caracteres
 * de la huella SHA-1. Ese servicio nunca recibe la contraseña, su huella completa ni el usuario.
 * Si no responde, no se bloquea a nadie.
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Contraseñas filtradas y 2FA obligatoria.
 */
class OPRO_Accounts {

	const META = '_opro_pwned';

	/**
	 * Hooks.
	 *
	 * @param array $c   Ajustes del ingreso.
	 * @param array $off Lo que ya resuelve otro plugin.
	 */
	public static function init( $c, $off ) {
		if ( ! empty( $c['pwned'] ) ) {
			add_filter( 'authenticate', array( __CLASS__, 'at_login' ), 99998, 3 );
			add_action( 'user_profile_update_errors', array( __CLASS__, 'at_profile' ), 20, 3 );
			add_action( 'validate_password_reset', array( __CLASS__, 'at_reset' ), 20, 2 );
			add_action( 'after_password_reset', array( __CLASS__, 'clear' ) );
			add_action( 'profile_update', array( __CLASS__, 'on_update' ), 20, 2 );
			add_action( 'admin_notices', array( __CLASS__, 'notice_pwned' ) );
		}
		if ( ! empty( $c['force_2fa'] ) && empty( $off['2fa'] ) ) {
			add_action( 'admin_init', array( __CLASS__, 'require_2fa' ), 1 );
			add_action( 'admin_notices', array( __CLASS__, 'notice_2fa' ) );
		}
	}

	/* =====================================================================
	 * Contraseñas filtradas
	 * ================================================================== */

	/**
	 * Veces que apareció una contraseña en filtraciones.
	 *
	 * @param string $pwd Contraseña.
	 * @return int|null null si no se pudo consultar.
	 */
	public static function pwned( $pwd ) {
		if ( '' === (string) $pwd ) {
			return null;
		}
		$h = strtoupper( sha1( $pwd ) );
		$r = wp_remote_get(
			'https://api.pwnedpasswords.com/range/' . substr( $h, 0, 5 ),
			array(
				'timeout'    => 4,
				'headers'    => array( 'Add-Padding' => 'true' ), // Relleno: ni el tamaño de la respuesta da pistas.
				'user-agent' => 'OptimizadorPro',
			)
		);
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return null;
		}
		return preg_match( '/^' . substr( $h, 5 ) . ':(\d+)/mi', (string) wp_remote_retrieve_body( $r ), $m ) ? (int) $m[1] : 0;
	}

	/**
	 * ¿Es una cuenta que puede cambiar contenido? Los clientes de la tienda no pasan por acá: no se les traba la compra.
	 *
	 * @param WP_User|int $u Usuario.
	 * @return bool
	 */
	private static function staff( $u ) {
		return user_can( $u, 'edit_posts' );
	}

	/**
	 * Al ingresar: una vez cada 30 días por contraseña. Nunca impide entrar.
	 *
	 * @param WP_User|WP_Error|null $user Resultado.
	 * @param string                $name Usuario.
	 * @param string                $pwd  Contraseña.
	 * @return WP_User|WP_Error|null
	 */
	public static function at_login( $user, $name = '', $pwd = '' ) {
		if ( ! $user instanceof WP_User || '' === (string) $pwd || did_action( 'application_password_did_authenticate' ) || ! self::staff( $user ) ) {
			return $user;
		}
		$m   = get_user_meta( $user->ID, self::META, true );
		$sig = substr( md5( $user->user_pass ), 0, 12 ); // Marca de la contraseña guardada, para saber si cambió.
		if ( is_array( $m ) && $m['sig'] === $sig && time() - (int) $m['t'] < 30 * DAY_IN_SECONDS ) {
			return $user;
		}
		$n = self::pwned( $pwd );
		if ( null !== $n ) {
			update_user_meta( $user->ID, self::META, array( 'sig' => $sig, 't' => time(), 'n' => $n > 0 ? 1 : 0 ) );
			if ( $n > 0 ) {
				OPRO_Activity::log( 'pwned', '', $user->user_login );
			}
		}
		return $user;
	}

	/**
	 * Texto del rechazo.
	 *
	 * @return string
	 */
	private static function msg() {
		return __( '<strong>Error:</strong> esa contraseña figura en listas de contraseñas robadas a otros sitios, y es de las primeras que se prueban. Elegí otra (el botón "Generar contraseña" sirve).', 'optimizador-pro' );
	}

	/**
	 * Al cambiarla o crear un usuario desde el panel.
	 *
	 * @param WP_Error $errors Errores.
	 * @param bool     $update ¿Edición?
	 * @param object   $user   Datos.
	 */
	public static function at_profile( $errors, $update, $user ) {
		if ( empty( $user->user_pass ) || ( $update && ! self::staff( (int) $user->ID ) && ! in_array( $user->role ?? '', array( 'administrator', 'editor', 'author', 'contributor' ), true ) ) ) {
			return;
		}
		if ( self::pwned( $user->user_pass ) > 0 ) {
			$errors->add( 'opro_pwned', self::msg() );
		}
	}

	/**
	 * Al elegir una nueva desde "olvidé mi contraseña".
	 *
	 * @param WP_Error         $errors Errores.
	 * @param WP_User|WP_Error $user   Usuario.
	 */
	public static function at_reset( $errors, $user ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- WordPress valida la clave del enlace; una contraseña no se sanea.
		$p = isset( $_POST['pass1'] ) && is_string( $_POST['pass1'] ) ? wp_unslash( $_POST['pass1'] ) : '';
		if ( '' !== $p && $user instanceof WP_User && self::staff( $user ) && self::pwned( $p ) > 0 ) {
			$errors->add( 'opro_pwned', self::msg() );
		}
	}

	/**
	 * Contraseña nueva: se borra la marca.
	 *
	 * @param WP_User $user Usuario.
	 */
	public static function clear( $user ) {
		if ( $user instanceof WP_User ) {
			delete_user_meta( $user->ID, self::META );
		}
	}

	/**
	 * Igual, al cambiarla en el perfil.
	 *
	 * @param int     $id  Usuario.
	 * @param WP_User $old Datos anteriores.
	 */
	public static function on_update( $id, $old ) {
		$u = get_userdata( $id );
		if ( $u && $old && $u->user_pass !== $old->user_pass ) {
			delete_user_meta( $id, self::META );
		}
	}

	/**
	 * ¿La contraseña de esta cuenta está filtrada?
	 *
	 * @param int $id Usuario.
	 * @return bool
	 */
	public static function is_pwned( $id ) {
		$m = get_user_meta( $id, self::META, true );
		return is_array( $m ) && ! empty( $m['n'] );
	}

	/**
	 * Aviso en el panel, a la propia persona.
	 */
	public static function notice_pwned() {
		if ( self::is_pwned( get_current_user_id() ) ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Tu contraseña está en listas de contraseñas robadas.', 'optimizador-pro' ) . '</strong> ' . esc_html__( 'No significa que hayan entrado a este sitio: la misma contraseña se filtró en otro lado y es de las primeras que prueban los robots.', 'optimizador-pro' ) . ' <a href="' . esc_url( admin_url( 'profile.php#password' ) ) . '">' . esc_html__( 'Cambiarla ahora', 'optimizador-pro' ) . '</a></p></div>';
		}
	}

	/* =====================================================================
	 * Dos pasos obligatorios
	 * ================================================================== */

	/**
	 * Días de gracia.
	 */
	const GRACE = 7;

	/**
	 * Cuándo se vuelve obligatorio para una cuenta (los administradores nuevos tienen su propia semana).
	 *
	 * @param WP_User $u Usuario.
	 * @return int
	 */
	public static function deadline( $u ) {
		$c = OPRO_Login::config();
		return max( (int) $c['force_since'], (int) strtotime( $u->user_registered . ' UTC' ) ) + self::GRACE * DAY_IN_SECONDS;
	}

	/**
	 * ¿Le falta activarla?
	 *
	 * @return WP_User|null
	 */
	private static function missing() {
		$u = wp_get_current_user();
		return $u->ID && user_can( $u, 'manage_options' ) && ! OPRO_Login::has_2fa( $u->ID ) ? $u : null;
	}

	/**
	 * Pasada la gracia, el panel lleva al perfil hasta activarla.
	 */
	public static function require_2fa() {
		global $pagenow;
		if ( wp_doing_ajax() || in_array( $pagenow, array( 'profile.php', 'admin-post.php', 'async-upload.php' ), true ) ) {
			return;
		}
		$u = self::missing();
		if ( $u && time() > self::deadline( $u ) ) {
			wp_safe_redirect( admin_url( 'profile.php?opro_need_2fa=1#opro-2fa' ) );
			exit;
		}
	}

	/**
	 * Aviso.
	 */
	public static function notice_2fa() {
		$u = self::missing();
		if ( ! $u ) {
			return;
		}
		$left = (int) ceil( ( self::deadline( $u ) - time() ) / DAY_IN_SECONDS );
		echo '<div class="notice notice-' . ( $left > 0 ? 'warning' : 'error' ) . '"><p><strong>' . esc_html__( 'Este sitio pide verificación en dos pasos a los administradores.', 'optimizador-pro' ) . '</strong> ';
		if ( $left > 0 ) {
			/* translators: %d: days */
			echo esc_html( sprintf( _n( 'Te queda %d día para activarla.', 'Te quedan %d días para activarla.', $left, 'optimizador-pro' ), $left ) );
		} else {
			echo esc_html__( 'Activala para seguir usando el panel: lleva dos minutos.', 'optimizador-pro' );
		}
		echo ' <a href="' . esc_url( admin_url( 'profile.php#opro-2fa' ) ) . '">' . esc_html__( 'Activar', 'optimizador-pro' ) . '</a></p></div>';
	}

	/**
	 * Administradores y su estado, para el panel.
	 *
	 * @return array [ login, 2fa, pwned ]
	 */
	public static function admins() {
		$out = array();
		foreach ( get_users( array( 'role' => 'administrator', 'number' => 50 ) ) as $u ) {
			$out[] = array( $u->user_login, OPRO_Login::has_2fa( $u->ID ), self::is_pwned( $u->ID ) );
		}
		return $out;
	}
}
