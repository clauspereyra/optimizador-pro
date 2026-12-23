<?php
/**
 * Avisos inmediatos (v1.9.1): un correo en el momento ante lo que suele ser señal de hackeo.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Avisos.
 */
class OPRO_Alerts {

	const OPTION = 'opro_alerts';

	/**
	 * ¿Activos? (por defecto sí).
	 *
	 * @return bool
	 */
	public static function on() {
		$c = get_option( self::OPTION, array() );
		return ! is_array( $c ) || ! isset( $c['on'] ) || ! empty( $c['on'] );
	}

	/**
	 * Enciende o apaga.
	 *
	 * @param bool $on Encender.
	 */
	public static function set( $on ) {
		update_option( self::OPTION, array( 'on' => $on ? 1 : 0 ), true );
	}

	/**
	 * Enganches (livianos: la clase solo se carga cuando pasa algo).
	 */
	public static function hooks() {
		add_action( 'user_register', array( __CLASS__, 'user_new' ), 20 );
		add_action( 'set_user_role', array( __CLASS__, 'role' ), 20, 3 );
		add_action( 'add_user_role', array( __CLASS__, 'role_added' ), 20, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'installed' ), 20, 2 );
		add_action( 'activated_plugin', array( __CLASS__, 'plugin_on' ), 20, 1 );
		add_action( 'switch_theme', array( __CLASS__, 'theme' ), 20, 1 );
		add_action( 'update_option_admin_email', array( __CLASS__, 'opt_changed' ), 20, 3 );
		add_action( 'update_option_siteurl', array( __CLASS__, 'opt_changed' ), 20, 3 );
		add_action( 'update_option_home', array( __CLASS__, 'opt_changed' ), 20, 3 );
		add_action( 'update_option_users_can_register', array( __CLASS__, 'opt_changed' ), 20, 3 );
		add_action( 'update_option_default_role', array( __CLASS__, 'opt_changed' ), 20, 3 );
		add_action( 'wp_ajax_edit-theme-plugin-file', array( __CLASS__, 'file_editor' ), 0 );
	}

	/**
	 * Quién lo hizo y desde dónde.
	 *
	 * @return string
	 */
	private static function who() {
		$u = wp_get_current_user();
		if ( wp_doing_cron() ) {
			$by = __( 'una tarea programada', 'optimizador-pro' );
		} elseif ( $u && $u->ID ) {
			/* translators: 1: login, 2: email */
			$by = sprintf( __( 'el usuario %1$s (%2$s)', 'optimizador-pro' ), $u->user_login, $u->user_email );
		} else {
			$by = __( 'alguien sin sesión iniciada', 'optimizador-pro' );
		}
		/* translators: 1: who, 2: ip */
		return sprintf( __( 'Lo hizo %1$s desde la IP %2$s.', 'optimizador-pro' ), $by, OPRO_Activity::ip() );
	}

	/**
	 * Manda el aviso (el mismo aviso no se repite en 10 minutos).
	 *
	 * @param string $key   Clave para no repetir.
	 * @param string $title Asunto.
	 * @param string $body  Detalle.
	 * @param bool   $grave Es grave (pide revisar ya).
	 * @return bool
	 */
	public static function send( $key, $title, $body, $grave = true ) {
		if ( ! self::on() ) {
			return false;
		}
		$tk = 'opro_alert_' . md5( $key );
		if ( get_transient( $tk ) ) {
			return false;
		}
		set_transient( $tk, 1, 10 * MINUTE_IN_SECONDS );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$text = $body . "\n\n" . self::who() . "\n" . wp_date( 'd/m/Y H:i' ) . "\n\n";
		$text .= null === $grave ? '' : ( $grave // null: es un aviso técnico, no una acción de alguien (v2.12).
			? __( 'Si fuiste vos o alguien de tu equipo, no hace falta hacer nada. Si no lo reconocés, puede ser un hackeo: cambiá las contraseñas de los administradores, revisá Usuarios y Plugins, y corré el escáner en Optimizador Pro → Seguridad.', 'optimizador-pro' )
			: __( 'Si fuiste vos, ignorá este aviso.', 'optimizador-pro' ) );
		$text .= "\n\n" . add_query_arg( array( 'page' => 'optimizador-pro', 'tab' => 'proteccion' ), admin_url( 'admin.php' ) ) . "#opro-pr-watch\n";
		$log   = get_option( 'opro_alerts_log', array() );
		$log   = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'  => time(),
				'title' => $title,
				'body'  => mb_substr( $body, 0, 300 ),
				'ip'    => OPRO_Activity::ip(),
			)
		);
		update_option( 'opro_alerts_log', array_slice( $log, 0, 50 ), false );
		/* translators: 1: site, 2: title */
		return wp_mail( get_option( 'admin_email' ), sprintf( __( '[%1$s] Aviso de seguridad: %2$s', 'optimizador-pro' ), $host, $title ), $text );
	}

	/**
	 * Usuario nuevo con permisos altos.
	 *
	 * @param int $id Usuario.
	 */
	public static function user_new( $id ) {
		$u = get_userdata( $id );
		if ( $u && array_intersect( (array) $u->roles, array( 'administrator', 'editor', 'shop_manager' ) ) ) {
			/* translators: 1: login, 2: role, 3: email */
			self::send( 'new' . $id, __( 'se creó un usuario con permisos altos', 'optimizador-pro' ), sprintf( __( 'Se creó el usuario "%1$s" con el rol %2$s (correo: %3$s).', 'optimizador-pro' ), $u->user_login, implode( ', ', (array) $u->roles ), $u->user_email ) );
		}
	}

	/**
	 * Cambio de rol a administrador.
	 *
	 * @param int    $id   Usuario.
	 * @param string $role Rol.
	 * @param array  $old  Roles anteriores.
	 */
	public static function role( $id, $role, $old = array() ) {
		if ( 'administrator' === $role && ! in_array( 'administrator', (array) $old, true ) ) {
			self::role_added( $id, $role );
		}
	}

	/**
	 * Rol agregado.
	 *
	 * @param int    $id   Usuario.
	 * @param string $role Rol.
	 */
	public static function role_added( $id, $role ) {
		if ( 'administrator' !== $role ) {
			return;
		}
		$u = get_userdata( $id );
		if ( $u && ( time() - strtotime( (string) $u->user_registered . ' UTC' ) ) > 120 ) {
			/* translators: %s: login */
			self::send( 'role' . $id, __( 'un usuario pasó a administrador', 'optimizador-pro' ), sprintf( __( 'El usuario "%s" ahora es administrador.', 'optimizador-pro' ), $u->user_login ) );
		}
	}

	/**
	 * Plugin o tema instalado (subido o desde el directorio).
	 *
	 * @param object $upgrader Instalador.
	 * @param array  $o        Datos.
	 */
	public static function installed( $upgrader, $o ) {
		if ( empty( $o['action'] ) || 'install' !== $o['action'] || empty( $o['type'] ) ) {
			return;
		}
		$name = '';
		if ( 'plugin' === $o['type'] && ! empty( $upgrader->new_plugin_data['Name'] ) ) {
			$name = $upgrader->new_plugin_data['Name'];
		} elseif ( 'theme' === $o['type'] && ! empty( $upgrader->new_theme_data['Name'] ) ) {
			$name = $upgrader->new_theme_data['Name'];
		} elseif ( ! empty( $upgrader->result['destination_name'] ) ) {
			$name = $upgrader->result['destination_name'];
		}
		$what = 'theme' === $o['type'] ? __( 'tema', 'optimizador-pro' ) : __( 'plugin', 'optimizador-pro' );
		/* translators: 1: plugin/theme, 2: name */
		self::send( 'inst' . $name, sprintf( __( 'se instaló un %s', 'optimizador-pro' ), $what ), sprintf( __( 'Se instaló el %1$s "%2$s".', 'optimizador-pro' ), $what, $name ? $name : '?' ) );
	}

	/**
	 * Plugin activado.
	 *
	 * @param string $file Plugin.
	 */
	public static function plugin_on( $file ) {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$path = WP_PLUGIN_DIR . '/' . $file;
		$name = file_exists( $path ) ? get_plugin_data( $path, false, false )['Name'] : $file;
		/* translators: %s: plugin */
		self::send( 'act' . $file, __( 'se activó un plugin', 'optimizador-pro' ), sprintf( __( 'Se activó el plugin "%s".', 'optimizador-pro' ), $name ? $name : $file ), false );
	}

	/**
	 * Tema cambiado.
	 *
	 * @param string $name Tema.
	 */
	public static function theme( $name ) {
		/* translators: %s: theme */
		self::send( 'theme' . $name, __( 'se cambió el tema', 'optimizador-pro' ), sprintf( __( 'El sitio ahora usa el tema "%s".', 'optimizador-pro' ), $name ), false );
	}

	/**
	 * Cambio de opciones sensibles.
	 *
	 * @param mixed  $old  Antes.
	 * @param mixed  $new  Después.
	 * @param string $name Opción.
	 */
	public static function opt_changed( $old, $new, $name = '' ) {
		if ( (string) $old === (string) $new ) {
			return;
		}
		$labels = array(
			'admin_email'        => __( 'el correo de administración del sitio', 'optimizador-pro' ),
			'siteurl'            => __( 'la dirección de WordPress', 'optimizador-pro' ),
			'home'               => __( 'la dirección del sitio', 'optimizador-pro' ),
			'users_can_register' => __( 'el registro abierto de usuarios', 'optimizador-pro' ),
			'default_role'       => __( 'el rol que reciben los usuarios nuevos', 'optimizador-pro' ),
		);
		if ( 'users_can_register' === $name && ! $new ) {
			return; // Cerrar el registro no es riesgoso.
		}
		if ( 'default_role' === $name && 'subscriber' === $new ) {
			return;
		}
		$label = isset( $labels[ $name ] ) ? $labels[ $name ] : $name;
		/* translators: 1: setting, 2: old, 3: new */
		self::send( 'opt' . $name, sprintf( __( 'cambió %s', 'optimizador-pro' ), $label ), sprintf( __( 'Cambió %1$s: antes "%2$s", ahora "%3$s".', 'optimizador-pro' ), $label, is_scalar( $old ) ? (string) $old : '', is_scalar( $new ) ? (string) $new : '' ) );
	}

	/**
	 * Se guardó un archivo con el editor del panel.
	 */
	public static function file_editor() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Solo se avisa; WordPress verifica el pedido después.
		$file = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : '';
		$what = isset( $_POST['plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) : ( isset( $_POST['theme'] ) ? sanitize_text_field( wp_unslash( $_POST['theme'] ) ) : '' );
		// phpcs:enable
		if ( ! current_user_can( 'edit_plugins' ) && ! current_user_can( 'edit_themes' ) ) {
			return;
		}
		/* translators: 1: file, 2: plugin/theme */
		self::send( 'edit' . $file, __( 'se editó código desde el panel', 'optimizador-pro' ), sprintf( __( 'Se guardó el archivo "%1$s" (%2$s) con el editor de archivos del panel.', 'optimizador-pro' ), $file, $what ) );
	}

	/**
	 * Últimos avisos.
	 *
	 * @return array
	 */
	public static function entries() {
		$l = get_option( 'opro_alerts_log', array() );
		return is_array( $l ) ? $l : array();
	}
}
