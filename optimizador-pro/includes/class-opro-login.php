<?php
/**
 * Protección del ingreso: límite de intentos, verificación en dos pasos, avisos y dirección propia.
 *
 * Salida de emergencia: define( 'OPRO_DISABLE_LOGIN_PROTECTION', true ); en wp-config.php,
 * o renombrar la carpeta del plugin desde el hosting.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Protección del login.
 */
class OPRO_Login {

	const OPTION = 'opro_login';
	const LOCKED = 'opro_login_locked';

	/**
	 * La petición actual es la dirección de ingreso propia.
	 *
	 * @var bool
	 */
	private static $is_slug = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( defined( 'OPRO_DISABLE_LOGIN_PROTECTION' ) && OPRO_DISABLE_LOGIN_PROTECTION ) {
			return;
		}
		$c   = self::config();
		$off = self::conflicts();
		if ( $c['limit'] && empty( $off['limit'] ) ) {
			// Al final de la cadena: WordPress revisa usuario y contraseña en la prioridad 20 y pisaría un error anterior.
			add_filter( 'authenticate', array( __CLASS__, 'block_locked' ), 99999, 2 );
			add_action( 'wp_login_failed', array( __CLASS__, 'on_fail' ), 10, 2 );
			add_action( 'application_password_failed_authentication', array( __CLASS__, 'on_app_fail' ) );
		}
		if ( $c['turnstile'] && class_exists( 'OPRO_Antispam' ) && OPRO_Antispam::turnstile_ready() ) {
			add_action( 'login_form', array( __CLASS__, 'turnstile_widget' ) );
			add_action( 'lostpassword_form', array( __CLASS__, 'turnstile_widget' ) );
			add_filter( 'authenticate', array( __CLASS__, 'turnstile_gate' ), 25, 1 );
			add_action( 'lostpassword_post', array( __CLASS__, 'turnstile_lost' ), 5, 1 );
		}
		if ( $c['generic'] ) {
			add_filter( 'authenticate', array( __CLASS__, 'generic_error' ), 99, 1 );
		}
		// 2 pasos: siempre disponible para quien lo activó en su perfil.
		if ( empty( $off['2fa'] ) ) {
			add_filter( 'authenticate', array( __CLASS__, 'twofa_gate' ), 100000, 1 );
			add_action( 'wp_login', array( __CLASS__, 'on_login' ), 1, 2 );
			add_action( 'login_form_opro_2fa', array( __CLASS__, 'twofa_screen' ) );
			add_filter( 'wp_login_errors', array( __CLASS__, 'twofa_message' ) );
			add_action( 'show_user_profile', array( __CLASS__, 'profile_section' ) );
			add_action( 'edit_user_profile', array( __CLASS__, 'profile_section' ) );
			add_action( 'personal_options_update', array( __CLASS__, 'profile_save' ) );
			add_action( 'edit_user_profile_update', array( __CLASS__, 'profile_save' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'profile_assets' ) );
		} else {
			add_action( 'wp_login', array( __CLASS__, 'after_login' ), 20, 2 );
		}
		// v2.13: contraseñas filtradas y dos pasos obligatorios.
		if ( $c['pwned'] || $c['force_2fa'] ) {
			OPRO_Accounts::init( $c, $off );
		}
		if ( '' !== $c['slug'] && empty( $off['slug'] ) ) {
			self::slug_init( $c['slug'] );
		}
	}

	/* =====================================================================
	 * Configuración
	 * ================================================================== */

	/**
	 * Ajustes.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'limit'     => true, // v2.9.1: encendido por defecto.
				'max'       => 5,
				'window'    => 15,
				'lockout'   => 30,
				'whitelist' => '',
				'generic'   => true,
				'alert'     => true,
				'ip_header' => 'REMOTE_ADDR',
				'slug'      => '',
				'per_user'  => true,  // v2.5: también por usuario (ataques desde muchas IP).
				'bad_users' => true,  // v2.5: bloqueo inmediato a quien prueba "admin", "test", etc. si no existen.
				'turnstile' => false, // v2.5: verificación de Cloudflare en el login.
				'pwned'     => false, // v2.13: avisar si la contraseña está en filtraciones conocidas.
				'force_2fa' => false, // v2.13: dos pasos obligatorios para administradores.
				'force_since' => 0,
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * Plugins que ya hacen lo mismo (para no duplicar).
	 *
	 * @return array función => nombre del plugin.
	 */
	public static function conflicts() {
		$out = array();
		if ( defined( 'WORDFENCE_VERSION' ) ) {
			$out['limit'] = 'Wordfence';
			$out['2fa']   = 'Wordfence';
		}
		if ( class_exists( 'LimitLoginAttempts' ) || defined( 'LLA_PLUGIN_URL' ) || class_exists( 'Limit_Login_Attempts' ) ) {
			$out['limit'] = 'Limit Login Attempts';
		}
		if ( class_exists( 'ITSEC_Core' ) ) {
			$out['limit'] = 'Solid Security';
			$out['slug']  = 'Solid Security';
		}
		if ( class_exists( 'Two_Factor_Core' ) || defined( 'WP_2FA_VERSION' ) ) {
			$out['2fa'] = 'Two-Factor';
		}
		if ( defined( 'WPS_HIDE_LOGIN_BASENAME' ) || class_exists( 'WPS\WPS_Hide_Login\Plugin' ) || class_exists( 'WPSHideLogin' ) ) {
			$out['slug'] = 'WPS Hide Login';
		}
		return $out;
	}

	/**
	 * Guarda ajustes desde el formulario.
	 *
	 * @param array $in Datos.
	 * @return string Mensaje para el usuario ('' si nada especial).
	 */
	public static function save( $in ) {
		$c              = self::config();
		$old_slug       = $c['slug'];
		$c['limit']     = ! empty( $in['limit'] );
		$c['max']       = isset( $in['max'] ) ? max( 3, min( 20, absint( $in['max'] ) ) ) : 5;
		$c['window']    = isset( $in['window'] ) ? max( 5, min( 120, absint( $in['window'] ) ) ) : 15;
		$c['lockout']   = isset( $in['lockout'] ) ? max( 5, min( 1440, absint( $in['lockout'] ) ) ) : 30;
		$c['whitelist'] = isset( $in['whitelist'] ) ? implode( "\n", array_slice( array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', sanitize_textarea_field( $in['whitelist'] ) ) ) ), 0, 50 ) ) : '';
		$c['generic']   = ! empty( $in['generic'] );
		$c['per_user']  = ! empty( $in['per_user'] );
		$c['bad_users'] = ! empty( $in['bad_users'] );
		$c['turnstile'] = ! empty( $in['turnstile'] );
		$c['alert']     = ! empty( $in['alert'] );
		$c['pwned']     = ! empty( $in['pwned'] );
		if ( ! empty( $in['force_2fa'] ) && ! $c['force_2fa'] ) {
			$c['force_since'] = time();
		}
		$c['force_2fa'] = ! empty( $in['force_2fa'] );
		$c['ip_header'] = ( isset( $in['ip_header'] ) && in_array( $in['ip_header'], array( 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ), true ) ) ? $in['ip_header'] : 'REMOTE_ADDR';
		$slug           = isset( $in['slug'] ) ? sanitize_title( $in['slug'] ) : '';
		$msg            = '';
		if ( '' !== $slug ) {
			$reserved = array( 'wp-admin', 'admin', 'login', 'wp-login', 'dashboard', 'wp-content', 'wp-includes', 'feed', 'wp-json' );
			if ( in_array( $slug, $reserved, true ) || strlen( $slug ) < 4 || get_page_by_path( $slug ) ) {
				$msg  = __( 'Esa dirección de ingreso no se puede usar (es muy corta, está reservada o ya existe una página con ese nombre). Se mantuvo la anterior.', 'optimizador-pro' );
				$slug = $old_slug;
			}
		}
		$c['slug'] = $slug;
		update_option( self::OPTION, $c, true );
		if ( $slug !== $old_slug && '' !== $slug ) {
			$url = home_url( '/' . $slug . '/' );
			/* translators: 1: site, 2: url */
			wp_mail( get_option( 'admin_email' ), sprintf( __( '[%s] Nueva dirección para ingresar', 'optimizador-pro' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ), sprintf( __( "Desde ahora se ingresa al panel en:\n%2\$s\n\nGuardala en favoritos. wp-login.php y wp-admin muestran \"página no encontrada\" a quien no inició sesión.\n\nSi la olvidás: renombrá la carpeta wp-content/plugins/optimizador-pro desde el hosting, ingresá por wp-login.php y volvé a ponerle el nombre.\n\n%1\$s", 'optimizador-pro' ), home_url(), $url ) );
			/* translators: %s: url */
			$msg = sprintf( __( 'Nueva dirección de ingreso: %s — guardala en favoritos. También te la enviamos por email.', 'optimizador-pro' ), $url );
		}
		if ( class_exists( 'OPRO_PageCache' ) && OPRO_Cache::own_enabled() ) {
			OPRO_PageCache::purge_all();
		}
		return $msg;
	}

	/* =====================================================================
	 * Límite de intentos
	 * ================================================================== */

	/**
	 * ¿La IP está en la lista blanca?
	 *
	 * @param string $ip IP.
	 * @return bool
	 */
	public static function whitelisted( $ip ) {
		foreach ( preg_split( '/[\r\n,]+/', (string) self::config()['whitelist'] ) as $w ) {
			$w = trim( $w );
			if ( '' !== $w && ( $w === $ip || ( '.' === substr( $w, -1 ) && 0 === strpos( $ip, $w ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Estado de una IP.
	 *
	 * @param string $ip IP.
	 * @return array
	 */
	private static function state( $ip ) {
		$s = get_transient( 'opro_lf_' . md5( OPRO_Activity::net( $ip ) ) );
		return is_array( $s ) ? $s : array(
			'n'        => 0,
			'first'    => 0,
			'until'    => 0,
			'lockouts' => 0,
		);
	}

	/**
	 * Si la IP está bloqueada, corta el ingreso antes de revisar la contraseña.
	 *
	 * @param WP_User|WP_Error|null $user Resultado.
	 * @return WP_User|WP_Error|null
	 */
	public static function block_locked( $user, $username = '' ) {
		$ip = OPRO_Activity::ip();
		if ( self::whitelisted( $ip ) ) {
			return $user;
		}
		$s     = self::state( $ip );
		$until = $s['until'];
		// Usuario bloqueado por intentos desde muchas IP: no aplica a las IP desde donde ese usuario ya ingresó.
		if ( self::config()['per_user'] && is_string( $username ) && '' !== $username ) {
			$u = self::user_state( $username );
			if ( $u['until'] > time() && ! self::known_ip( $username, $ip ) ) {
				$until = max( $until, $u['until'] );
			}
		}
		if ( $until > time() ) {
			$min = max( 1, (int) ceil( ( $until - time() ) / 60 ) );
			/* translators: %d: minutes */
			return new WP_Error( 'opro_locked', sprintf( _n( 'Demasiados intentos fallidos. Probá de nuevo en %d minuto.', 'Demasiados intentos fallidos. Probá de nuevo en %d minutos.', $min, 'optimizador-pro' ), $min ) );
		}
		return $user;
	}

	/**
	 * Estado de un usuario (intentos fallidos desde cualquier IP).
	 *
	 * @param string $username Usuario.
	 * @return array
	 */
	private static function user_state( $username ) {
		$s = get_transient( 'opro_lu_' . md5( strtolower( trim( $username ) ) ) );
		return is_array( $s ) ? $s : array(
			'n'     => 0,
			'first' => 0,
			'until' => 0,
			'ips'   => array(),
		);
	}

	/**
	 * ¿Esa IP ya ingresó antes con ese usuario?
	 *
	 * @param string $username Usuario o correo.
	 * @param string $ip       IP.
	 * @return bool
	 */
	private static function known_ip( $username, $ip ) {
		$u = get_user_by( 'login', $username );
		if ( ! $u && is_email( $username ) ) {
			$u = get_user_by( 'email', $username );
		}
		if ( ! $u ) {
			return false;
		}
		$known = get_user_meta( $u->ID, '_opro_known_ips', true );
		return is_array( $known ) && in_array( OPRO_Activity::net( $ip ), array_map( array( 'OPRO_Activity', 'net' ), $known ), true );
	}

	/**
	 * Nombres que solo prueban los robots (si no existen en el sitio).
	 *
	 * @return array
	 */
	public static function bot_names() {
		return array( 'admin', 'administrator', 'administrador', 'root', 'test', 'demo', 'user', 'usuario', 'wp', 'wordpress', 'adm', 'webmaster', 'support', 'guest', 'qwerty', 'manager', 'info' );
	}

	/**
	 * Falla de una contraseña de aplicación (API): cuenta igual que un intento.
	 *
	 * @param WP_Error $error Error.
	 */
	public static function on_app_fail( $error ) {
		unset( $error );
		$user = isset( $_SERVER['PHP_AUTH_USER'] ) ? sanitize_user( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		self::record_fail( $user );
	}

	/**
	 * Cuenta un intento fallido y bloquea al llegar al máximo.
	 *
	 * @param string        $username Usuario.
	 * @param WP_Error|null $error    Error.
	 */
	public static function on_fail( $username, $error = null ) {
		if ( is_wp_error( $error ) && in_array( 'opro_locked', $error->get_error_codes(), true ) ) {
			return;
		}
		self::record_fail( $username );
	}

	/**
	 * Registra un fallo para la IP actual.
	 *
	 * @param string $username Usuario.
	 */
	public static function record_fail( $username ) {
		$ip = OPRO_Activity::ip();
		OPRO_Activity::log( 'login_fail', '', $username );
		if ( self::whitelisted( $ip ) || ! self::config()['limit'] ) {
			return;
		}
		$c   = self::config();
		$s   = self::state( $ip );
		$now = time();
		if ( $now - $s['first'] > $c['window'] * MINUTE_IN_SECONDS ) {
			$s['n']     = 0;
			$s['first'] = $now;
		}
		$s['n']++;
		$name = strtolower( trim( (string) $username ) );
		// Nombres típicos de robots que no existen en el sitio: bloqueo inmediato de la IP.
		if ( $c['bad_users'] && '' !== $name && in_array( $name, self::bot_names(), true ) && ! username_exists( $name ) && ! get_user_by( 'email', $name ) ) {
			$s['n'] = max( $s['n'], (int) $c['max'] );
		}
		// Por usuario: muchos fallos desde IP distintas (red de robots) bloquean ese usuario un rato.
		if ( $c['per_user'] && '' !== $name ) {
			$u = self::user_state( $name );
			if ( $now - $u['first'] > HOUR_IN_SECONDS ) {
				$u = array(
					'n'     => 0,
					'first' => $now,
					'until' => $u['until'],
					'ips'   => array(),
				);
			}
			$u['n']++;
			$u['ips'][ md5( OPRO_Activity::net( $ip ) ) ] = 1;
			if ( $u['n'] >= 3 * (int) $c['max'] && count( $u['ips'] ) >= 3 && $u['until'] < $now ) {
				$u['until'] = $now + (int) $c['lockout'] * MINUTE_IN_SECONDS;
				$u['n']     = 0;
				$u['first'] = $now;
				$u['ips']   = array();
				/* translators: %d: minutes */
				OPRO_Activity::log( 'lockout', sprintf( __( 'Usuario atacado desde muchas IP: bloqueado %d minutos (salvo desde las IP donde ya ingresó)', 'optimizador-pro' ), (int) $c['lockout'] ), $name );
			}
			set_transient( 'opro_lu_' . md5( $name ), $u, DAY_IN_SECONDS );
		}
		if ( $s['n'] >= $c['max'] ) {
			$s['lockouts']++;
			// A partir del tercer bloqueo seguido, 24 horas.
			$minutes    = $s['lockouts'] >= 3 ? 1440 : (int) $c['lockout'];
			$s['until'] = $now + $minutes * MINUTE_IN_SECONDS;
			$s['n']     = 0;
			$s['first'] = $now;
			$locked        = get_option( self::LOCKED, array() );
			$locked        = is_array( $locked ) ? $locked : array();
			$locked[ OPRO_Activity::net( $ip ) ] = array(
				'until' => $s['until'],
				'user'  => substr( sanitize_user( $username ), 0, 60 ),
			);
			foreach ( $locked as $k => $v ) {
				if ( $v['until'] < $now ) {
					unset( $locked[ $k ] );
				}
			}
			update_option( self::LOCKED, array_slice( $locked, -200, null, true ), false );
			/* translators: %d: minutes */
			OPRO_Activity::log( 'lockout', sprintf( __( 'Bloqueada por %d minutos', 'optimizador-pro' ), $minutes ), $username );
		}
		set_transient( 'opro_lf_' . md5( OPRO_Activity::net( $ip ) ), $s, DAY_IN_SECONDS );
	}

	/**
	 * Desbloquea una IP.
	 *
	 * @param string $ip IP.
	 */
	public static function unlock( $ip ) {
		delete_transient( 'opro_lf_' . md5( OPRO_Activity::net( $ip ) ) );
		$locked = get_option( self::LOCKED, array() );
		if ( is_array( $locked ) && isset( $locked[ $ip ] ) ) {
			unset( $locked[ $ip ] );
			update_option( self::LOCKED, $locked, false );
		}
	}

	/**
	 * IPs bloqueadas ahora.
	 *
	 * @return array ip => [ until, user ]
	 */
	public static function locked() {
		$locked = get_option( self::LOCKED, array() );
		$locked = is_array( $locked ) ? $locked : array();
		return array_filter(
			$locked,
			function ( $v ) {
				return $v['until'] > time();
			}
		);
	}

	/**
	 * Widget de Cloudflare Turnstile en el formulario de ingreso y en "olvidé mi contraseña".
	 */
	public static function turnstile_widget() {
		$site = (string) OPRO_Antispam::config()['ts_site'];
		echo '<div class="cf-turnstile" data-sitekey="' . esc_attr( $site ) . '" data-response-field-name="opro_ts" style="margin:0 0 16px"></div>';
		echo '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript, PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Widget de Cloudflare Turnstile.
	}

	/**
	 * ¿Este pedido es el formulario de wp-login.php (no la API ni XML-RPC)?
	 *
	 * @return bool
	 */
	private static function is_login_form() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Solo se mira si vino el formulario.
		return isset( $_POST['log'], $_POST['pwd'] ) && ! ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	}

	/**
	 * Revisa Turnstile antes de la contraseña.
	 *
	 * @param WP_User|WP_Error|null $user Resultado.
	 * @return WP_User|WP_Error|null
	 */
	public static function turnstile_gate( $user ) {
		if ( ! self::is_login_form() || self::whitelisted( OPRO_Activity::ip() ) ) {
			return $user;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Lo valida Cloudflare.
		$token = isset( $_POST['opro_ts'] ) ? sanitize_text_field( wp_unslash( $_POST['opro_ts'] ) ) : ( isset( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : '' );
		if ( ! OPRO_Antispam::turnstile_check( $token ) ) {
			return new WP_Error( 'opro_turnstile', __( '<strong>Error:</strong> no se pudo verificar que seas una persona. Esperá a que aparezca la tilde de Cloudflare y volvé a intentar.', 'optimizador-pro' ) );
		}
		return $user;
	}

	/**
	 * Turnstile en "olvidé mi contraseña".
	 *
	 * @param WP_Error $errors Errores.
	 */
	public static function turnstile_lost( $errors ) {
		if ( self::whitelisted( OPRO_Activity::ip() ) || ! is_wp_error( $errors ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Lo valida Cloudflare.
		$token = isset( $_POST['opro_ts'] ) ? sanitize_text_field( wp_unslash( $_POST['opro_ts'] ) ) : '';
		if ( ! OPRO_Antispam::turnstile_check( $token ) ) {
			$errors->add( 'opro_turnstile', __( '<strong>Error:</strong> no se pudo verificar que seas una persona.', 'optimizador-pro' ) );
		}
	}

	/**
	 * Mensaje genérico: no revela si el usuario existe.
	 *
	 * @param WP_User|WP_Error|null $user Resultado.
	 * @return WP_User|WP_Error|null
	 */
	public static function generic_error( $user ) {
		if ( is_wp_error( $user ) && array_intersect( $user->get_error_codes(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
			return new WP_Error( 'opro_invalid', __( '<strong>Error:</strong> el usuario o la contraseña no son correctos.', 'optimizador-pro' ) );
		}
		return $user;
	}

	/* =====================================================================
	 * Después de ingresar: registro y aviso de IP nueva
	 * ================================================================== */

	/**
	 * Ingreso correcto (sin 2 pasos pendiente).
	 *
	 * @param string  $login Usuario.
	 * @param WP_User $user  Usuario.
	 */
	public static function after_login( $login, $user ) {
		$ip = OPRO_Activity::ip();
		delete_transient( 'opro_lf_' . md5( OPRO_Activity::net( $ip ) ) );
		OPRO_Activity::log( 'login', '', $login );
		if ( ! $user instanceof WP_User || ! user_can( $user, 'manage_options' ) ) {
			return;
		}
		$known = get_user_meta( $user->ID, '_opro_known_ips', true );
		$known = is_array( $known ) ? $known : array();
		$known = array_map( array( 'OPRO_Activity', 'net' ), $known );
		$net   = OPRO_Activity::net( $ip ); // v2.13: con IPv6 la dirección cambia todos los días dentro de la misma red.
		if ( ! in_array( $net, $known, true ) ) {
			if ( $known ) {
				OPRO_Activity::log( 'new_ip', $ip, $login );
				if ( self::config()['alert'] ) {
					/* translators: 1: site, 2: user */
					$subject = sprintf( __( '[%1$s] Ingreso de %2$s desde una IP nueva', 'optimizador-pro' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $login );
					$ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
					/* translators: 1: user, 2: ip, 3: date, 4: browser, 5: site */
					$body = sprintf( __( "El administrador %1\$s ingresó al panel desde una IP que no había usado antes.\n\nIP: %2\$s\nFecha: %3\$s\nNavegador: %4\$s\n\nSi fuiste vos, no hace falta hacer nada. Si no, cambiá la contraseña de inmediato y activá la verificación en dos pasos.\n\n%5\$s", 'optimizador-pro' ), $login, $ip, wp_date( 'd/m/Y H:i' ), $ua, admin_url() );
					wp_mail( array_unique( array( get_option( 'admin_email' ), $user->user_email ) ), $subject, $body );
				}
			}
			array_unshift( $known, $net );
			update_user_meta( $user->ID, '_opro_known_ips', array_slice( array_unique( $known ), 0, 15 ) );
		}
	}

	/* =====================================================================
	 * Verificación en dos pasos (TOTP, compatible con Google Authenticator, Authy, etc.)
	 * ================================================================== */

	/**
	 * Base32 (RFC 4648) para el secreto.
	 *
	 * @param string $bin Bytes.
	 * @return string
	 */
	public static function b32_encode( $bin ) {
		$alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$bits  = '';
		foreach ( str_split( $bin ) as $ch ) {
			$bits .= str_pad( decbin( ord( $ch ) ), 8, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 5 ) as $chunk ) {
			$out .= $alpha[ bindec( str_pad( $chunk, 5, '0', STR_PAD_RIGHT ) ) ];
		}
		return $out;
	}

	/**
	 * Decodifica Base32.
	 *
	 * @param string $b32 Texto.
	 * @return string
	 */
	public static function b32_decode( $b32 ) {
		$alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$b32   = strtoupper( preg_replace( '/[^A-Za-z2-7]/', '', $b32 ) );
		$bits  = '';
		foreach ( str_split( $b32 ) as $ch ) {
			$bits .= str_pad( decbin( strpos( $alpha, $ch ) ), 5, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 8 ) as $byte ) {
			if ( 8 === strlen( $byte ) ) {
				$out .= chr( bindec( $byte ) );
			}
		}
		return $out;
	}

	/**
	 * Código TOTP de 6 dígitos para un paso de tiempo.
	 *
	 * @param string $secret Secreto Base32.
	 * @param int    $step   Paso (tiempo / 30).
	 * @return string
	 */
	public static function totp( $secret, $step ) {
		$key  = self::b32_decode( $secret );
		$bin  = pack( 'N*', 0 ) . pack( 'N*', $step );
		$hash = hash_hmac( 'sha1', $bin, $key, true );
		$off  = ord( substr( $hash, -1 ) ) & 0x0F;
		$num  = ( ( ord( $hash[ $off ] ) & 0x7F ) << 24 ) | ( ( ord( $hash[ $off + 1 ] ) & 0xFF ) << 16 ) | ( ( ord( $hash[ $off + 2 ] ) & 0xFF ) << 8 ) | ( ord( $hash[ $off + 3 ] ) & 0xFF );
		return str_pad( (string) ( $num % 1000000 ), 6, '0', STR_PAD_LEFT );
	}

	/**
	 * Verifica un código (±30 segundos) y evita reutilizarlo.
	 *
	 * @param int    $user_id Usuario (0 = no guardar el último paso usado).
	 * @param string $secret  Secreto.
	 * @param string $code    Código.
	 * @return bool
	 */
	public static function verify_code( $user_id, $secret, $code ) {
		$code = preg_replace( '/\D/', '', (string) $code );
		if ( 6 !== strlen( $code ) || '' === $secret ) {
			return false;
		}
		$now  = (int) floor( time() / 30 );
		$last = $user_id ? (int) get_user_meta( $user_id, '_opro_2fa_last', true ) : 0;
		for ( $i = -1; $i <= 1; $i++ ) {
			$step = $now + $i;
			if ( $step <= $last ) {
				continue;
			}
			if ( hash_equals( self::totp( $secret, $step ), $code ) ) {
				if ( $user_id ) {
					update_user_meta( $user_id, '_opro_2fa_last', $step );
				}
				return true;
			}
		}
		return false;
	}

	/**
	 * ¿El usuario tiene 2 pasos activo?
	 *
	 * @param int $user_id Usuario.
	 * @return bool
	 */
	public static function has_2fa( $user_id ) {
		return (bool) get_user_meta( $user_id, '_opro_2fa_on', true ) && '' !== (string) get_user_meta( $user_id, '_opro_2fa_secret', true );
	}

	/**
	 * Genera 8 códigos de recuperación (se muestran una sola vez).
	 *
	 * @param int $user_id Usuario.
	 * @return array Códigos en texto.
	 */
	public static function new_recovery_codes( $user_id ) {
		$plain  = array();
		$hashes = array();
		for ( $i = 0; $i < 8; $i++ ) {
			$c        = strtolower( wp_generate_password( 4, false, false ) . '-' . wp_generate_password( 4, false, false ) );
			$plain[]  = $c;
			$hashes[] = wp_hash_password( $c );
		}
		update_user_meta( $user_id, '_opro_2fa_codes', $hashes );
		return $plain;
	}

	/**
	 * Usa un código de recuperación (se borra al usarlo).
	 *
	 * @param int    $user_id Usuario.
	 * @param string $code    Código.
	 * @return bool
	 */
	public static function use_recovery( $user_id, $code ) {
		$code   = strtolower( trim( (string) $code ) );
		$hashes = get_user_meta( $user_id, '_opro_2fa_codes', true );
		if ( '' === $code || ! is_array( $hashes ) ) {
			return false;
		}
		foreach ( $hashes as $i => $h ) {
			if ( wp_check_password( $code, $h ) ) {
				unset( $hashes[ $i ] );
				update_user_meta( $user_id, '_opro_2fa_codes', array_values( $hashes ) );
				return true;
			}
		}
		return false;
	}

	/**
	 * Tokens de sesión creados durante este ingreso (se destruyen si falta el segundo paso).
	 *
	 * @var array
	 */
	private static $pending_tokens = array();

	/**
	 * Intentos de código permitidos por cuenta en una hora (v2.9.1).
	 */
	const TWOFA_MAX = 10;

	/**
	 * Suma un intento de código a la cuenta y devuelve cuántos lleva en la hora.
	 * El incremento se hace en la base con UPDATE … + 1, así los pedidos en paralelo no se pisan.
	 *
	 * @param int $user_id Usuario.
	 * @return int
	 */
	public static function twofa_attempt( $user_id ) {
		global $wpdb;
		$user_id = (int) $user_id;
		$first   = (int) get_user_meta( $user_id, '_opro_2fa_tfirst', true );
		if ( ! $first || time() - $first > HOUR_IN_SECONDS ) {
			update_user_meta( $user_id, '_opro_2fa_tfirst', time() );
			update_user_meta( $user_id, '_opro_2fa_nfail', 0 );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- incremento atómico.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->usermeta} SET meta_value = meta_value + 1 WHERE user_id = %d AND meta_key = '_opro_2fa_nfail'", $user_id ) );
		wp_cache_delete( $user_id, 'user_meta' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lectura fresca después del incremento.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = '_opro_2fa_nfail' LIMIT 1", $user_id ) );
	}

	/**
	 * ¿La cuenta está trabada por demasiados códigos incorrectos?
	 *
	 * @param int $user_id Usuario.
	 * @return bool
	 */
	public static function twofa_locked( $user_id ) {
		$first = (int) get_user_meta( $user_id, '_opro_2fa_tfirst', true );
		return $first && time() - $first <= HOUR_IN_SECONDS && (int) get_user_meta( $user_id, '_opro_2fa_nfail', true ) >= self::TWOFA_MAX;
	}

	/**
	 * Vuelve a cero el contador (ingreso correcto o desbloqueo).
	 *
	 * @param int $user_id Usuario.
	 */
	public static function twofa_reset( $user_id ) {
		delete_user_meta( $user_id, '_opro_2fa_nfail' );
		delete_user_meta( $user_id, '_opro_2fa_tfirst' );
	}

	/**
	 * Avisa una vez por hora al usuario que alguien con su contraseña está probando códigos.
	 *
	 * @param WP_User|false $user Usuario.
	 */
	private static function twofa_notify( $user ) {
		if ( ! $user instanceof WP_User || get_transient( 'opro_2fa_warn_' . $user->ID ) ) {
			return;
		}
		set_transient( 'opro_2fa_warn_' . $user->ID, 1, HOUR_IN_SECONDS );
		OPRO_Activity::log( 'login_fail', __( 'Cuenta trabada una hora por códigos de 2 pasos incorrectos', 'optimizador-pro' ), $user->user_login );
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Alguien está probando entrar con tu contraseña', 'optimizador-pro' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		/* translators: 1: user, 2: IP, 3: site */
		$body = sprintf( __( "Se escribió la contraseña correcta de la cuenta %1\$s, pero fallaron muchos códigos de verificación en dos pasos (última IP: %2\$s).\n\nLa verificación en dos pasos frenó el ingreso y la cuenta quedó trabada una hora. Cambiá la contraseña cuanto antes.\n\n%3\$s", 'optimizador-pro' ), $user->user_login, OPRO_Activity::ip(), home_url() );
		wp_mail( $user->user_email, $subject, $body );
	}

	/**
	 * Contraseña correcta de un usuario con 2 pasos: todavía no se mandan las cookies de sesión.
	 * XML-RPC queda bloqueado para esas cuentas (no puede pedir el código); las contraseñas de aplicación siguen funcionando.
	 *
	 * @param WP_User|WP_Error|null $user Resultado.
	 * @return WP_User|WP_Error|null
	 */
	public static function twofa_gate( $user ) {
		if ( ! $user instanceof WP_User || ! self::has_2fa( $user->ID ) || did_action( 'application_password_did_authenticate' ) ) {
			return $user;
		}
		if ( self::twofa_locked( $user->ID ) ) {
			self::twofa_notify( $user );
			return new WP_Error( 'opro_2fa_locked', __( '<strong>Error:</strong> hubo demasiados códigos de verificación incorrectos para esta cuenta. Esperá una hora y volvé a intentar.', 'optimizador-pro' ) );
		}
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return new WP_Error( 'opro_2fa_xmlrpc', __( 'Esta cuenta usa verificación en dos pasos: el ingreso por XML-RPC no está permitido. Usá una contraseña de aplicación.', 'optimizador-pro' ) );
		}
		if ( self::is_api() ) {
			return new WP_Error( 'opro_2fa_api', __( 'Esta cuenta usa verificación en dos pasos: el ingreso por API con la contraseña no está permitido. Usá una contraseña de aplicación.', 'optimizador-pro' ), array( 'status' => 403 ) );
		}
		add_filter( 'send_auth_cookies', '__return_false', PHP_INT_MAX );
		add_action(
			'set_logged_in_cookie',
			function ( $cookie, $expire, $expiration, $user_id, $scheme, $token ) {
				OPRO_Login::remember_token( (int) $user_id, (string) $token );
			},
			10,
			6
		);
		return $user;
	}

	/**
	 * ¿El ingreso llega por una API (REST, JWT o GraphQL)? (v2.13) Ahí no hay pantalla para pedir el código:
	 * antes, con la contraseña alcanzaba para obtener una llave sin el segundo paso.
	 *
	 * @return bool
	 */
	private static function is_api() {
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'GRAPHQL_REQUEST' ) && GRAPHQL_REQUEST ) || ( defined( 'GRAPHQL_HTTP_REQUEST' ) && GRAPHQL_HTTP_REQUEST ) ) {
			return true;
		}
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo se mira si existe.
		return isset( $_GET['rest_route'] ) || false !== strpos( trailingslashit( $path ), '/' . rest_get_url_prefix() . '/' );
	}

	/**
	 * Mensaje en el formulario después de un código vencido o de la traba por intentos (v2.9.1).
	 *
	 * @param WP_Error $errors Errores.
	 * @return WP_Error
	 */
	public static function twofa_message( $errors ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo elige un mensaje.
		$k = isset( $_GET['opro2fa'] ) ? sanitize_key( wp_unslash( $_GET['opro2fa'] ) ) : '';
		if ( 'locked' === $k ) {
			$errors->add( 'opro_2fa_locked', __( '<strong>Error:</strong> demasiados códigos incorrectos. La cuenta quedó trabada una hora y le avisamos por email a su dueño.', 'optimizador-pro' ) );
		} elseif ( 'expired' === $k ) {
			$errors->add( 'opro_2fa_expired', __( 'La verificación en dos pasos venció o tuvo demasiados intentos. Volvé a ingresar.', 'optimizador-pro' ) );
		}
		return $errors;
	}

	/**
	 * Guarda un token de sesión pendiente.
	 *
	 * @param int    $user_id Usuario.
	 * @param string $token   Token.
	 */
	public static function remember_token( $user_id, $token ) {
		if ( '' !== $token ) {
			self::$pending_tokens[] = array( $user_id, $token );
		}
	}

	/**
	 * Ingreso con contraseña correcta: si tiene 2 pasos, se pide el código antes de abrir la sesión.
	 *
	 * @param string  $login Usuario.
	 * @param WP_User $user  Usuario.
	 */
	public static function on_login( $login, $user ) {
		if ( ! $user instanceof WP_User || ! self::has_2fa( $user->ID ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			self::after_login( $login, $user );
			return;
		}
		// La sesión todavía no se abre: no se enviaron cookies (twofa_gate) y el token creado se destruye.
		foreach ( self::$pending_tokens as $pt ) {
			WP_Session_Tokens::get_instance( $pt[0] )->destroy( $pt[1] );
		}
		self::$pending_tokens = array();
		$token = wp_generate_password( 40, false, false );
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		set_transient(
			'opro_2fa_' . hash( 'sha256', $token ),
			array(
				'u'        => (int) $user->ID,
				'remember' => ! empty( $_POST['rememberme'] ),
				'redirect' => isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'tries'    => 0,
				'ip'       => OPRO_Activity::ip(),
			),
			10 * MINUTE_IN_SECONDS
		);
		// phpcs:enable
		wp_safe_redirect( add_query_arg( array( 'action' => 'opro_2fa', 't' => $token ), wp_login_url() ) );
		exit;
	}

	/**
	 * Pantalla para escribir el código (wp-login.php?action=opro_2fa).
	 */
	public static function twofa_screen() {
		// phpcs:disable WordPress.Security.NonceVerification
		$token = isset( $_REQUEST['t'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_REQUEST['t'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$key   = 'opro_2fa_' . hash( 'sha256', $token );
		$data  = $token ? get_transient( $key ) : false;
		if ( ! is_array( $data ) || OPRO_Activity::net( $data['ip'] ) !== OPRO_Activity::net( OPRO_Activity::ip() ) ) {
			wp_safe_redirect( add_query_arg( 'opro2fa', 'expired', wp_login_url() ) );
			exit;
		}
		$error = '';
		if ( 'POST' === strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			check_admin_referer( 'opro_2fa_' . $token );
			$user_id = (int) $data['u'];
			$code    = isset( $_POST['opro_code'] ) ? sanitize_text_field( wp_unslash( $_POST['opro_code'] ) ) : '';
			$secret  = (string) get_user_meta( $user_id, '_opro_2fa_secret', true );
			// v2.9.1: cada intento suma primero (atómico) al contador de la cuenta; pasado el tope ni se revisa el código.
			$n       = self::twofa_attempt( $user_id );
			$ok      = $n <= self::TWOFA_MAX && self::verify_code( $user_id, $secret, $code );
			$used_rc = false;
			if ( ! $ok && $n <= self::TWOFA_MAX && strlen( $code ) > 6 ) {
				$ok      = self::use_recovery( $user_id, $code );
				$used_rc = $ok;
			}
			$user = get_userdata( $user_id );
			if ( $ok && $user ) {
				self::twofa_reset( $user_id );
				delete_transient( $key );
				wp_set_auth_cookie( $user_id, (bool) $data['remember'] );
				self::after_login( $user->user_login, $user );
				if ( $used_rc ) {
					OPRO_Activity::log( '2fa_off', __( 'Ingresó con un código de recuperación', 'optimizador-pro' ), $user->user_login );
				}
				$to = $data['redirect'] ? wp_validate_redirect( $data['redirect'], admin_url() ) : admin_url();
				wp_safe_redirect( $to );
				exit;
			}
			$data['tries']++;
			OPRO_Activity::log( '2fa_fail', '', $user ? $user->user_login : '' );
			if ( $n > self::TWOFA_MAX ) {
				delete_transient( $key );
				self::twofa_notify( $user );
				wp_safe_redirect( add_query_arg( 'opro2fa', 'locked', wp_login_url() ) );
				exit;
			}
			if ( $data['tries'] >= 5 ) {
				delete_transient( $key );
				self::record_fail( $user ? $user->user_login : '' );
				wp_safe_redirect( add_query_arg( 'opro2fa', 'expired', wp_login_url() ) );
				exit;
			}
			set_transient( $key, $data, 10 * MINUTE_IN_SECONDS );
			$error = __( 'El código no es correcto. Revisá que la hora del celular esté bien.', 'optimizador-pro' );
		}
		// phpcs:enable
		login_header( __( 'Verificación en dos pasos', 'optimizador-pro' ), '', $error ? new WP_Error( 'opro_2fa', $error ) : null );
		?>
		<form name="opro2fa" id="loginform" action="<?php echo esc_url( add_query_arg( array( 'action' => 'opro_2fa', 't' => $token ), wp_login_url() ) ); ?>" method="post" autocomplete="off">
			<p><?php esc_html_e( 'Abrí tu app de autenticación (Google Authenticator, Authy, Microsoft Authenticator…) y escribí el código de 6 dígitos de este sitio.', 'optimizador-pro' ); ?></p>
			<p>
				<label for="opro_code"><?php esc_html_e( 'Código', 'optimizador-pro' ); ?></label>
				<input type="text" name="opro_code" id="opro_code" class="input" inputmode="numeric" autocomplete="one-time-code" size="20" autofocus required />
			</p>
			<p class="description"><?php esc_html_e( '¿No tenés el celular? Escribí uno de tus códigos de recuperación.', 'optimizador-pro' ); ?></p>
			<?php wp_nonce_field( 'opro_2fa_' . $token ); ?>
			<p class="submit"><input type="submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Verificar', 'optimizador-pro' ); ?>" /></p>
		</form>
		<?php
		login_footer( 'opro_code' );
		exit;
	}

	/**
	 * Script del código QR en la pantalla de perfil.
	 *
	 * @param string $hook Pantalla.
	 */
	public static function profile_assets( $hook ) {
		if ( in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) ) {
			wp_enqueue_script( 'opro-qrcode', OPRO_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
		}
	}

	/**
	 * Sección en el perfil.
	 *
	 * @param WP_User $user Usuario.
	 */
	public static function profile_section( $user ) {
		$own = get_current_user_id() === (int) $user->ID;
		$on  = self::has_2fa( $user->ID );
		echo '<h2 id="opro-2fa">' . esc_html__( 'Verificación en dos pasos (Optimizador Pro)', 'optimizador-pro' ) . '</h2><table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Estado', 'optimizador-pro' ) . '</th><td>';
		wp_nonce_field( 'opro_2fa_profile', 'opro_2fa_nonce' );
		$codes = $own ? get_transient( 'opro_2fa_codes_' . $user->ID ) : false;
		if ( is_array( $codes ) ) {
			delete_transient( 'opro_2fa_codes_' . $user->ID );
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Guardá estos códigos de recuperación en un lugar seguro. Cada uno sirve una sola vez para ingresar si no tenés el celular. No se vuelven a mostrar.', 'optimizador-pro' ) . '</strong></p><p><code style="font-size:15px;line-height:2">' . esc_html( implode( '  ', $codes ) ) . '</code></p></div>';
		}
		if ( $on ) {
			$left = get_user_meta( $user->ID, '_opro_2fa_codes', true );
			echo '<p><strong style="color:#0a7c3e">✓ ' . esc_html__( 'Activa', 'optimizador-pro' ) . '</strong> — ';
			/* translators: %d: count */
			echo esc_html( sprintf( __( '%d códigos de recuperación sin usar.', 'optimizador-pro' ), is_array( $left ) ? count( $left ) : 0 ) ) . '</p>';
			echo '<p><label><input type="checkbox" name="opro_2fa_disable" value="1" /> ' . esc_html__( 'Desactivar la verificación en dos pasos', 'optimizador-pro' ) . '</label></p>';
			if ( $own ) {
				echo '<p><label><input type="checkbox" name="opro_2fa_regen" value="1" /> ' . esc_html__( 'Generar códigos de recuperación nuevos (los anteriores dejan de servir)', 'optimizador-pro' ) . '</label></p>';
				echo '<p><label for="opro_2fa_confirm">' . esc_html__( 'Para desactivarla o generar códigos nuevos, escribí el código actual de la app (o uno de recuperación):', 'optimizador-pro' ) . '</label><br><input type="text" id="opro_2fa_confirm" name="opro_2fa_confirm" inputmode="numeric" autocomplete="one-time-code" class="regular-text" style="max-width:200px" /></p>';
			}
		} elseif ( ! $own ) {
			echo '<p>' . esc_html__( 'No activada. Cada usuario la activa desde su propio perfil.', 'optimizador-pro' ) . '</p>';
		} else {
			$secret = (string) get_user_meta( $user->ID, '_opro_2fa_pending', true );
			if ( '' === $secret ) {
				$secret = self::b32_encode( random_bytes( 20 ) );
				update_user_meta( $user->ID, '_opro_2fa_pending', $secret );
			}
			$issuer = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$uri    = 'otpauth://totp/' . rawurlencode( $issuer . ':' . $user->user_login ) . '?secret=' . $secret . '&issuer=' . rawurlencode( $issuer );
			echo '<p>' . esc_html__( 'Protege tu cuenta aunque alguien consiga tu contraseña. 1) Instalá en el celular Google Authenticator, Authy o Microsoft Authenticator. 2) Escaneá el código. 3) Escribí abajo el código de 6 dígitos y guardá el perfil.', 'optimizador-pro' ) . '</p>';
			echo '<div id="opro-qr" data-uri="' . esc_attr( $uri ) . '" style="margin:12px 0;width:200px;height:200px;background:#fff"></div>';
			echo '<p class="description">' . esc_html__( 'Si no podés escanear, cargá esta clave a mano:', 'optimizador-pro' ) . ' <code>' . esc_html( trim( chunk_split( $secret, 4, ' ' ) ) ) . '</code></p>';
			echo '<p><label for="opro_2fa_code">' . esc_html__( 'Código de la app', 'optimizador-pro' ) . '</label><br><input type="text" id="opro_2fa_code" name="opro_2fa_code" inputmode="numeric" autocomplete="one-time-code" class="regular-text" style="max-width:160px" /></p>';
			echo "<script>document.addEventListener('DOMContentLoaded',function(){var el=document.getElementById('opro-qr');if(!el||typeof qrcode==='undefined')return;var q=qrcode(0,'M');q.addData(el.getAttribute('data-uri'));q.make();el.innerHTML=q.createSvgTag({cellSize:4,margin:2,scalable:true});var s=el.querySelector('svg');if(s){s.setAttribute('width','200');s.setAttribute('height','200');}});</script>";
		}
		echo '</td></tr></table>';
	}

	/**
	 * Guarda los cambios de la sección del perfil.
	 *
	 * @param int $user_id Usuario.
	 */
	public static function profile_save( $user_id ) {
		if ( ! isset( $_POST['opro_2fa_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opro_2fa_nonce'] ) ), 'opro_2fa_profile' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		$own  = get_current_user_id() === (int) $user_id;
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$wants = ( ! empty( $_POST['opro_2fa_disable'] ) || ( $own && ! empty( $_POST['opro_2fa_regen'] ) ) ) && self::has_2fa( $user_id );
		if ( $wants && $own ) {
			// v2.9.1: una sesión robada no alcanza para apagar los 2 pasos: hace falta un código válido.
			$confirm = isset( $_POST['opro_2fa_confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['opro_2fa_confirm'] ) ) : '';
			$n       = self::twofa_attempt( $user_id );
			$valid   = $n <= self::TWOFA_MAX && '' !== $confirm && ( self::verify_code( $user_id, (string) get_user_meta( $user_id, '_opro_2fa_secret', true ), $confirm ) || ( strlen( $confirm ) > 6 && self::use_recovery( $user_id, $confirm ) ) );
			if ( ! $valid ) {
				add_action(
					'user_profile_update_errors',
					function ( $errors ) {
						$errors->add( 'opro_2fa', __( 'Para desactivar la verificación en dos pasos o generar códigos nuevos hace falta escribir un código válido de la app. No se cambió nada.', 'optimizador-pro' ) );
					}
				);
				return;
			}
			self::twofa_reset( $user_id );
		}
		if ( ! empty( $_POST['opro_2fa_disable'] ) && self::has_2fa( $user_id ) ) {
			self::twofa_reset( $user_id );
			delete_user_meta( $user_id, '_opro_2fa_on' );
			delete_user_meta( $user_id, '_opro_2fa_secret' );
			delete_user_meta( $user_id, '_opro_2fa_codes' );
			delete_user_meta( $user_id, '_opro_2fa_pending' );
			OPRO_Activity::log( '2fa_off', $own ? '' : __( 'Desactivada por un administrador', 'optimizador-pro' ), $user->user_login );
			return;
		}
		if ( ! $own ) {
			return;
		}
		if ( ! empty( $_POST['opro_2fa_regen'] ) && self::has_2fa( $user_id ) ) {
			set_transient( 'opro_2fa_codes_' . $user_id, self::new_recovery_codes( $user_id ), 10 * MINUTE_IN_SECONDS );
			return;
		}
		$code = isset( $_POST['opro_2fa_code'] ) ? sanitize_text_field( wp_unslash( $_POST['opro_2fa_code'] ) ) : '';
		if ( '' === $code || self::has_2fa( $user_id ) ) {
			return;
		}
		$secret = (string) get_user_meta( $user_id, '_opro_2fa_pending', true );
		if ( self::verify_code( 0, $secret, $code ) ) {
			update_user_meta( $user_id, '_opro_2fa_secret', $secret );
			update_user_meta( $user_id, '_opro_2fa_on', 1 );
			delete_user_meta( $user_id, '_opro_2fa_pending' );
			update_user_meta( $user_id, '_opro_2fa_last', (int) floor( time() / 30 ) );
			set_transient( 'opro_2fa_codes_' . $user_id, self::new_recovery_codes( $user_id ), 10 * MINUTE_IN_SECONDS );
			OPRO_Activity::log( '2fa_on', '', $user->user_login );
		} else {
			add_action(
				'user_profile_update_errors',
				function ( $errors ) {
					$errors->add( 'opro_2fa', __( 'El código de verificación en dos pasos no es correcto: no se activó. Revisá que la hora del celular esté bien y probá de nuevo.', 'optimizador-pro' ) );
				}
			);
		}
	}

	/* =====================================================================
	 * Dirección de ingreso propia (oculta wp-login.php y wp-admin)
	 * ================================================================== */

	/**
	 * Hooks de la dirección propia.
	 *
	 * @param string $slug Dirección.
	 */
	private static function slug_init( $slug ) {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		$rel  = trim( substr( $path, strlen( $home ) ), '/' );
		if ( $rel === $slug ) {
			self::$is_slug = true;
			add_action( 'wp_loaded', array( __CLASS__, 'load_login' ), 1 );
		} elseif ( 'wp-login.php' === $rel || 'wp-login.php' === basename( $path ) ) {
			add_action( 'init', array( __CLASS__, 'hide_wp_login' ), 1 );
		} elseif ( ! is_multisite() && in_array( basename( $path ), array( 'wp-signup.php', 'wp-activate.php' ), true ) ) {
			// v2.9.1: en un sitio simple redirigen a la dirección de registro y la revelaban.
			add_action( 'init', array( __CLASS__, 'hide_wp_login' ), 1 );
		}
		// v2.9.1: /login, /admin y /dashboard redirigían a la dirección propia y la revelaban.
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
		add_action( 'wp_loaded', array( __CLASS__, 'hide_admin' ), 2 );
		foreach ( array( 'site_url', 'network_site_url', 'wp_redirect', 'login_url', 'logout_url', 'lostpassword_url', 'register_url' ) as $f ) {
			add_filter( $f, array( __CLASS__, 'filter_url' ), 100, 1 );
		}
	}

	/**
	 * Carga el formulario de WordPress en la dirección propia.
	 */
	public static function load_login() {
		global $pagenow, $error, $user_login, $interim_login, $action; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$pagenow = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		require_once ABSPATH . 'wp-login.php';
		exit;
	}

	/**
	 * wp-login.php directo: página no encontrada (salvo cerrar sesión, contraseña de entradas o si ya ingresó).
	 */
	public static function hide_wp_login() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( self::$is_slug || is_user_logged_in() ) {
			return;
		}
		// Contraseña de entradas protegidas: solo el envío del formulario. Cerrar sesión sin sesión mostraba un enlace con la dirección propia.
		$post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
		if ( 'postpass' === $action && $post ) {
			return;
		}
		// Se responde cuando ya cargó todo (tema y plugins), para mostrar la 404 real del sitio.
		add_action( 'wp_loaded', array( __CLASS__, 'not_found' ), PHP_INT_MAX );
	}

	/**
	 * wp-admin sin sesión: página no encontrada (no revela la dirección de ingreso).
	 */
	public static function hide_admin() {
		if ( ! is_admin() || is_user_logged_in() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		global $pagenow;
		if ( in_array( $pagenow, array( 'admin-post.php', 'admin-ajax.php', 'async-upload.php' ), true ) ) {
			return;
		}
		self::not_found();
	}

	/**
	 * Responde 404 con la plantilla del tema.
	 */
	public static function not_found() {
		status_header( 404 );
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		// v2.9.1: fuera del panel se muestra la página 404 del tema en la misma dirección (una redirección a /404/ delataba el cambio).
		if ( ! is_admin() && did_action( 'wp_loaded' ) ) {
			if ( ! defined( 'WP_USE_THEMES' ) ) {
				define( 'WP_USE_THEMES', true ); // wp-login.php no lo define y sin esto no se usa el tema.
			}
			wp( array( 'error' => '404' ) );
			status_header( 404 );
			require ABSPATH . WPINC . '/template-loader.php';
			exit;
		}
		wp_safe_redirect( home_url( '/404/' ) );
		exit;
	}

	/**
	 * Cambia wp-login.php por la dirección propia en los enlaces que genera WordPress.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function filter_url( $url ) {
		if ( ! is_string( $url ) || false === strpos( $url, 'wp-login.php' ) ) {
			return $url;
		}
		$slug = self::config()['slug'];
		if ( '' === $slug ) {
			return $url;
		}
		// Contraseña de entradas protegidas: puede seguir yendo a wp-login.php.
		if ( false !== strpos( $url, 'action=postpass' ) ) {
			return $url;
		}
		$parts = explode( '?', $url, 2 );
		$base  = preg_replace( '#wp-login\.php$#', $slug . '/', $parts[0] );
		return isset( $parts[1] ) ? $base . '?' . $parts[1] : $base;
	}
}
