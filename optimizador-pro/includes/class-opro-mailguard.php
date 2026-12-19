<?php
/**
 * Guardián de correos (v1.7): registra todo lo que envía el sitio y retiene el spam.
 *
 * Revisa cada correo en el momento del envío (filtro pre_wp_mail), venga del
 * formulario o del plugin que sea. Si lo provocó un visitante y parece spam
 * (bot sin pasar por la página, contenido de spam o IP reportada), no se envía:
 * queda retenido en el panel con "Enviar igual".
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guardián de correos.
 */
class OPRO_Mailguard {

	const OPTION = 'opro_mailguard';
	const LOG    = 'opro_mail_log';

	/**
	 * Saltear la revisión (al liberar un retenido).
	 *
	 * @var bool
	 */
	private static $bypass = false;

	/**
	 * Configuración.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'on'   => 1, // Registrar los correos.
				'hold' => 1, // Retener el spam.
				'trust' => array(), // Orígenes que nunca se retienen.
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * ¿Está activo?
	 *
	 * @return bool
	 */
	public static function active() {
		$c = self::config();
		return ! empty( $c['on'] );
	}

	/**
	 * Enganches.
	 */
	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		add_filter( 'pre_wp_mail', array( __CLASS__, 'pre_mail' ), 999, 2 );
		add_action( 'wp_mail_failed', array( __CLASS__, 'failed' ) );
	}

	/* =====================================================================
	 * Revisión de cada correo
	 * ================================================================== */

	/**
	 * Antes de enviar.
	 *
	 * @param null|bool $short Resultado de otros filtros.
	 * @param array     $atts  to, subject, message, headers, attachments.
	 * @return null|bool null = se envía; true = se retiene (el que envía cree que salió).
	 */
	public static function pre_mail( $short, $atts ) {
		if ( null !== $short ) {
			return $short; // Otro plugin ya lo manejó.
		}
		if ( self::$bypass ) {
			return null;
		}
		try {
			$src     = self::source();
			$visitor = self::visitor_request();
			if ( in_array( $src['label'], (array) self::config()['trust'], true ) ) {
				$src['system'] = true;
			}
			// v2.9.1: los correos con enlaces para entrar o cambiar la contraseña nunca se retienen
			// (un robot podía pedir "olvidé mi contraseña" y el enlace quedaba guardado en la base).
			if ( self::has_secret( $atts ) ) {
				$src['system'] = true;
			}
			$verdict = '';
			if ( $visitor && ! $src['system'] ) {
				$verdict = self::judge( $atts );
			}
			$c    = self::config();
			$hold = $verdict && $c['hold'];
			self::log( $atts, $src, $visitor, $verdict, $hold ? 'held' : 'sent' );
			return $hold ? true : null;
		} catch ( \Throwable $e ) {
			return null; // Ante cualquier error el correo sale normal.
		}
	}

	/**
	 * Falló el envío: se marca el último registro.
	 *
	 * @param WP_Error $err Error.
	 */
	public static function failed( $err ) {
		$log = self::entries();
		if ( $log && 'sent' === $log[0]['status'] && time() - $log[0]['time'] < 60 ) {
			$log[0]['status'] = 'failed';
			$log[0]['error']  = is_wp_error( $err ) ? mb_substr( $err->get_error_message(), 0, 200 ) : '';
			update_option( self::LOG, $log, false );
		}
	}

	/**
	 * ¿El correo trae un enlace con clave (cambiar contraseña, activar cuenta, confirmar un pedido de datos)? (v2.9.1)
	 *
	 * @param array $atts Correo.
	 * @return bool
	 */
	public static function has_secret( $atts ) {
		$msg = is_array( $atts['message'] ) ? implode( "\n", $atts['message'] ) : (string) $atts['message'];
		return (bool) preg_match( '/action=(rp|resetpass|confirmaction)|[?&](key|confirm_key|token|reset_key|activation_key)=[A-Za-z0-9%._\-]{8,}/i', $msg );
	}

	/**
	 * Borra del texto las claves de los enlaces antes de guardarlo en el registro (v2.9.1).
	 *
	 * @param string $text Texto.
	 * @return string
	 */
	public static function redact( $text ) {
		$out = preg_replace( '/([?&](?:key|confirm_key|token|reset_key|activation_key|pass(?:word)?)=)[^&\s"\'<>]+/i', '$1[oculto]', (string) $text );
		return null === $out ? '' : $out;
	}

	/**
	 * ¿El correo lo provoca un visitante (y no el sistema, una tarea programada o un editor)?
	 *
	 * @return bool
	 */
	public static function visitor_request() {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}
		if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * ¿Es spam? Devuelve el motivo o ''.
	 *
	 * @param array $atts Correo.
	 * @return string
	 */
	public static function judge( $atts ) {
		$labels = OPRO_Antispam::reasons();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! empty( $_POST['opro_hp'] ) ) {
			return $labels['trap'];
		}
		if ( ! OPRO_Antispam::human() ) {
			return $labels['js'];
		}
		$dn = OPRO_Antispam::denied( OPRO_Activity::ip(), self::reply_to( $atts ) );
		if ( $dn ) {
			return $dn;
		}
		$gr = OPRO_Antispam::geo_reason( OPRO_Activity::ip() );
		if ( $gr ) {
			return $gr;
		}
		$msg   = wp_strip_all_tags( (string) $atts['subject'] . "\n" . ( is_array( $atts['message'] ) ? implode( "\n", $atts['message'] ) : (string) $atts['message'] ) );
		$email = self::reply_to( $atts );
		$r     = OPRO_Antispam::content_reason( '', $msg, $email, true );
		$r     = $r ? $r : OPRO_Antispam::text_field_reason( $msg, $email );
		if ( $r ) {
			return $r;
		}
		$c = OPRO_Antispam::config();
		if ( $c['sfs'] && OPRO_Antispam::sfs_listed( OPRO_Activity::ip(), $email ) ) {
			return $labels['sfs'];
		}
		return '';
	}

	/**
	 * Correo del visitante (Reply-To del formulario o el primero que aparece en el texto).
	 *
	 * @param array $atts Correo.
	 * @return string
	 */
	public static function reply_to( $atts ) {
		$h = is_array( $atts['headers'] ) ? implode( "\n", $atts['headers'] ) : (string) $atts['headers'];
		if ( preg_match( '/^reply-to:.*?([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/im', $h, $m ) ) {
			return strtolower( $m[1] );
		}
		$own = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( preg_match_all( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', (string) ( is_array( $atts['message'] ) ? implode( ' ', $atts['message'] ) : $atts['message'] ), $mm ) ) {
			foreach ( $mm[0] as $e ) {
				if ( false === stripos( $e, '@' . $own ) && strtolower( $e ) !== strtolower( (string) get_option( 'admin_email' ) ) ) {
					return strtolower( $e );
				}
			}
		}
		return '';
	}

	/**
	 * Quién disparó el correo: plugin, función de WordPress y dirección pedida.
	 *
	 * @return array [ label, plugin, system, where ]
	 */
	public static function source() {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		$bt     = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 40 );
		$plugin = '';
		$core   = '';
		$system = false;
		$coremap = array(
			'wp_notify_moderator'             => __( 'Comentarios (aviso de moderación)', 'optimizador-pro' ),
			'wp_notify_postauthor'            => __( 'Comentarios (aviso al autor)', 'optimizador-pro' ),
			'wp_new_user_notification'        => __( 'Registro de usuarios', 'optimizador-pro' ),
			'retrieve_password'               => __( 'Olvidé mi contraseña', 'optimizador-pro' ),
			'wp_password_change_notification' => __( 'Cambio de contraseña', 'optimizador-pro' ),
			'wp_send_user_request'            => __( 'Pedido de datos personales', 'optimizador-pro' ),
			'wp_site_admin_email_change_notification' => __( 'Cambio de correo del sitio', 'optimizador-pro' ),
		);
		$pdir = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		$tdir = wp_normalize_path( get_theme_root() ) . '/';
		$mdir = defined( 'WPMU_PLUGIN_DIR' ) ? wp_normalize_path( WPMU_PLUGIN_DIR ) . '/' : '';
		foreach ( $bt as $f ) {
			if ( isset( $f['function'] ) && isset( $coremap[ $f['function'] ] ) && '' === $core ) {
				$core = $coremap[ $f['function'] ];
			}
			if ( '' !== $plugin || empty( $f['file'] ) ) {
				continue;
			}
			$file = wp_normalize_path( $f['file'] );
			if ( 0 === strpos( $file, $pdir ) ) {
				$slug = strtok( substr( $file, strlen( $pdir ) ), '/' );
				if ( 'optimizador-pro' === $slug ) {
					if ( false !== strpos( $file, 'class-opro-mailguard.php' ) ) {
						continue;
					}
					$system = true; // Avisos y copias del propio plugin.
				}
				$plugin = self::plugin_name( $slug );
			} elseif ( 0 === strpos( $file, $tdir ) ) {
				/* translators: %s: theme */
				$plugin = sprintf( __( 'Tema %s', 'optimizador-pro' ), strtok( substr( $file, strlen( $tdir ) ), '/' ) );
			} elseif ( $mdir && 0 === strpos( $file, $mdir ) ) {
				/* translators: %s: file */
				$plugin = sprintf( __( 'mu-plugin %s', 'optimizador-pro' ), basename( $file ) );
			}
		}
		if ( preg_match( '/woocommerce|wc-|easy-digital|memberpress|learndash|wp-mail-smtp|fluent-smtp|post-smtp/i', $plugin ) ) {
			$system = true; // Pedidos, cursos y pruebas de SMTP: nunca se retienen.
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// phpcs:enable
		$where = wp_doing_cron() ? __( 'tarea programada', 'optimizador-pro' ) : strtoupper( $method ) . ' ' . strtok( $uri, '?' ) . ( $action ? ' (action=' . $action . ')' : '' );
		$parts = array_filter( array( $plugin, $core ) );
		return array(
			'label'  => $parts ? implode( ' · ', $parts ) : 'WordPress',
			'plugin' => $plugin,
			'system' => $system,
			'where'  => mb_substr( $where, 0, 160 ),
		);
	}

	/**
	 * Nombre legible de un plugin.
	 *
	 * @param string $slug Carpeta.
	 * @return string
	 */
	private static function plugin_name( $slug ) {
		static $names = null;
		if ( null === $names ) {
			$names = array();
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			foreach ( get_plugins() as $f => $p ) {
				$names[ dirname( $f ) ] = wp_strip_all_tags( $p['Name'] );
			}
		}
		return isset( $names[ $slug ] ) ? $names[ $slug ] : $slug;
	}

	/* =====================================================================
	 * Registro
	 * ================================================================== */

	/**
	 * Guarda un correo en el registro.
	 *
	 * @param array  $atts    Correo.
	 * @param array  $src     Origen.
	 * @param bool   $visitor Lo provocó un visitante.
	 * @param string $verdict Motivo de spam.
	 * @param string $status  sent|held.
	 */
	private static function log( $atts, $src, $visitor, $verdict, $status ) {
		$log = self::entries();
		$msg = is_array( $atts['message'] ) ? implode( "\n", $atts['message'] ) : (string) $atts['message'];
		$to  = is_array( $atts['to'] ) ? implode( ', ', $atts['to'] ) : (string) $atts['to'];
		$msg = self::redact( $msg );
		$row = array(
			'id'      => substr( md5( uniqid( '', true ) ), 0, 10 ),
			'time'    => time(),
			'to'      => mb_substr( $to, 0, 200 ),
			'subject' => mb_substr( wp_strip_all_tags( (string) $atts['subject'] ), 0, 160 ),
			'excerpt' => mb_substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $msg ) ) ), 0, 200 ),
			'source'  => $src['label'],
			'where'   => $src['where'],
			'ip'      => $visitor ? OPRO_Activity::ip() : '',
			'email'   => $visitor ? self::reply_to( $atts ) : '',
			'visitor' => $visitor && ! $src['system'],
			'reason'  => $verdict,
			'status'  => $status,
		);
		if ( 'held' === $status ) {
			// Se guarda completo para poder enviarlo igual (los adjuntos temporales pueden ya no existir).
			$row['mail'] = array(
				'to'          => $atts['to'],
				'subject'     => (string) $atts['subject'],
				'message'     => mb_substr( $msg, 0, 30000 ),
				'headers'     => $atts['headers'],
				'attachments' => $atts['attachments'],
			);
		}
		array_unshift( $log, $row );
		// Se conservan 300 entradas; los retenidos pesan más, así que se limitan a 100.
		$held = 0;
		$out  = array();
		foreach ( $log as $e ) {
			if ( 'held' === $e['status'] && ++$held > 20 ) { // v2.9.1: 20 (antes 100): cada uno pesa hasta 30 KB y se reescribía todo en cada correo.
				unset( $e['mail'] );
				$e['status'] = 'held_old';
			}
			$out[] = $e;
			if ( count( $out ) >= 300 ) {
				break;
			}
		}
		update_option( self::LOG, $out, false );
	}

	/**
	 * Registro (más nuevo primero).
	 *
	 * @return array
	 */
	public static function entries() {
		$l = get_option( self::LOG, array() );
		return is_array( $l ) ? $l : array();
	}

	/**
	 * Resumen por origen (últimos días).
	 *
	 * @param int $days Días.
	 * @return array label => [ sent, held, visitor, where[] ]
	 */
	public static function by_source( $days = 30 ) {
		$out = array();
		$min = time() - $days * DAY_IN_SECONDS;
		foreach ( self::entries() as $e ) {
			if ( $e['time'] < $min ) {
				continue;
			}
			$k = $e['source'];
			if ( ! isset( $out[ $k ] ) ) {
				$out[ $k ] = array(
					'sent'    => 0,
					'held'    => 0,
					'visitor' => 0,
					'where'   => array(),
				);
			}
			$out[ $k ][ in_array( $e['status'], array( 'held', 'held_old' ), true ) ? 'held' : 'sent' ]++;
			$out[ $k ]['visitor'] += $e['visitor'] ? 1 : 0;
			$w = preg_replace( '/^(GET|POST|PUT) /', '', $e['where'] );
			if ( count( $out[ $k ]['where'] ) < 3 && ! in_array( $w, $out[ $k ]['where'], true ) ) {
				$out[ $k ]['where'][] = $w;
			}
		}
		uasort(
			$out,
			function ( $a, $b ) {
				return ( $b['held'] + $b['sent'] ) - ( $a['held'] + $a['sent'] );
			}
		);
		return $out;
	}

	/**
	 * Envía un correo retenido.
	 *
	 * @param string $id Id.
	 * @return string|WP_Error Asunto.
	 */
	public static function release( $id ) {
		$log = self::entries();
		foreach ( $log as $i => $e ) {
			if ( $e['id'] !== $id ) {
				continue;
			}
			if ( 'held' !== $e['status'] || empty( $e['mail'] ) ) {
				return new WP_Error( 'opro_mg', __( 'Ese correo ya no se puede enviar (se envió o es muy viejo).', 'optimizador-pro' ) );
			}
			$m            = $e['mail'];
			$att          = array_filter(
				(array) $m['attachments'],
				function ( $f ) {
					return is_string( $f ) && file_exists( $f );
				}
			);
			self::$bypass = true;
			$ok           = wp_mail( $m['to'], $m['subject'], $m['message'], $m['headers'], $att );
			self::$bypass = false;
			if ( ! $ok ) {
				return new WP_Error( 'opro_mg', __( 'WordPress no pudo enviarlo (revisá la configuración de correo del sitio).', 'optimizador-pro' ) );
			}
			$log = self::entries(); // wp_mail pudo agregar una entrada.
			foreach ( $log as $j => $x ) {
				if ( $x['id'] === $id ) {
					$log[ $j ]['status'] = 'released';
					unset( $log[ $j ]['mail'] );
				}
			}
			update_option( self::LOG, $log, false );
			return $e['subject'];
		}
		return new WP_Error( 'opro_mg', __( 'Correo no encontrado.', 'optimizador-pro' ) );
	}

	/**
	 * "Es spam": bloquea la IP y el correo del envío, y descarta el retenido.
	 *
	 * @param string $id Id.
	 * @return array|WP_Error Lo bloqueado.
	 */
	public static function report( $id ) {
		$log = self::entries();
		foreach ( $log as $i => $e ) {
			if ( $e['id'] !== $id ) {
				continue;
			}
			$done = OPRO_Shield::report( $e['ip'], $e['email'] ?? '' );
			if ( ! $done ) {
				return new WP_Error( 'opro_mg', __( 'Ese correo no tiene una IP ni un correo de visitante para bloquear (lo envió el sistema).', 'optimizador-pro' ) );
			}
			$log[ $i ]['status'] = 'reported';
			unset( $log[ $i ]['mail'] );
			update_option( self::LOG, $log, false );
			return $done;
		}
		return new WP_Error( 'opro_mg', __( 'Correo no encontrado.', 'optimizador-pro' ) );
	}

	/**
	 * Confía en un origen (nunca retener sus correos) y envía sus retenidos.
	 *
	 * @param string $id Id de un correo de ese origen.
	 * @return string|WP_Error Origen.
	 */
	public static function trust( $id ) {
		foreach ( self::entries() as $e ) {
			if ( $e['id'] === $id ) {
				$c          = self::config();
				$c['trust'] = array_values( array_unique( array_merge( (array) $c['trust'], array( $e['source'] ) ) ) );
				update_option( self::OPTION, $c, true );
				foreach ( self::entries() as $x ) {
					if ( $x['source'] === $e['source'] && 'held' === $x['status'] ) {
						self::release( $x['id'] );
					}
				}
				return $e['source'];
			}
		}
		return new WP_Error( 'opro_mg', __( 'Correo no encontrado.', 'optimizador-pro' ) );
	}

	/**
	 * Totales de los últimos días.
	 *
	 * @param int $days Días.
	 * @return array [ sent, held ]
	 */
	public static function totals( $days = 30 ) {
		$t   = array(
			'sent' => 0,
			'held' => 0,
		);
		$min = time() - $days * DAY_IN_SECONDS;
		foreach ( self::entries() as $e ) {
			if ( $e['time'] >= $min ) {
				$t[ in_array( $e['status'], array( 'held', 'held_old' ), true ) ? 'held' : 'sent' ]++;
			}
		}
		return $t;
	}

	/* =====================================================================
	 * Puertas abiertas
	 * ================================================================== */

	/**
	 * Lo que suele dejar entrar spam y se puede cerrar.
	 *
	 * @return array [ key, title, detail, op ]
	 */
	public static function open_doors() {
		$out = array();
		if ( get_option( 'users_can_register' ) && ! opro_is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
			$out[] = array(
				'key'    => 'register',
				'title'  => __( 'Cualquiera puede registrarse como usuario', 'optimizador-pro' ),
				'detail' => __( 'Los bots crean cuentas y cada una manda un correo de aviso. Si el sitio no necesita usuarios registrados, cerralo.', 'optimizador-pro' ),
				'op'     => 'mg_reg_off',
				'btn'    => __( 'Cerrar el registro', 'optimizador-pro' ),
			);
		}
		if ( 'open' === get_option( 'default_comment_status' ) && ! OPRO_Settings::on( 'disable_comments' ) ) {
			global $wpdb;
			$recent = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = '1' AND comment_type IN ('comment','') AND comment_date_gmt > %s", gmdate( 'Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $recent < 3 ) {
				$out[] = array(
					'key'    => 'comments',
					'title'  => __( 'Los comentarios están abiertos y casi no se usan', 'optimizador-pro' ),
					'detail' => __( 'En los últimos 6 meses no hubo comentarios reales, pero los bots los usan para mandar spam (y cada uno genera un correo de moderación).', 'optimizador-pro' ),
					'op'     => 'mg_comments_off',
					'btn'    => __( 'Cerrar los comentarios', 'optimizador-pro' ),
				);
			}
		}
		if ( 'off' === OPRO_Antispam::config()['mode'] && OPRO_Antispam::form_plugins() ) {
			$out[] = array(
				'key'    => 'antispam',
				'title'  => __( 'El antispam de los formularios está apagado', 'optimizador-pro' ),
				'detail' => __( 'El Guardián frena el correo, pero el antispam corta el envío antes (y frena también lo que se guarda en la base, como entradas de Flamingo o de WPForms).', 'optimizador-pro' ),
				'op'     => 'mg_antispam_on',
				'btn'    => __( 'Encender el antispam (bloquear)', 'optimizador-pro' ),
			);
		}
		return $out;
	}

	/**
	 * Cierra una puerta (con registro en el historial para deshacer).
	 *
	 * @param string $op mg_reg_off|mg_comments_off|mg_antispam_on.
	 * @return array|WP_Error
	 */
	public static function close_door( $op ) {
		switch ( $op ) {
			case 'mg_reg_off':
				$old = get_option( 'users_can_register' );
				update_option( 'users_can_register', 0 );
				OPRO_Changes::record(
					__( 'Registro de usuarios cerrado', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => 'users_can_register',
							'old'    => $old,
							'new'    => 0,
						),
					)
				);
				return array( 'changed' => array( __( 'Registro de usuarios cerrado (Ajustes → Generales → Membresía).', 'optimizador-pro' ) ) );
			case 'mg_comments_off':
				$r = OPRO_Admin::enable_fix( 'disable_comments' );
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'Comentarios cerrados en todo el sitio.', 'optimizador-pro' ) ) );
			case 'mg_antispam_on':
				$old = OPRO_Changes::snapshot_option( OPRO_Antispam::OPTION );
				OPRO_Antispam::save( array( 'mode' => 'block' ) );
				OPRO_Changes::record(
					__( 'Antispam encendido (bloquear)', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => OPRO_Antispam::OPTION,
							'old'    => $old,
							'new'    => get_option( OPRO_Antispam::OPTION ),
						),
					)
				);
				if ( class_exists( 'OPRO_Cache' ) ) {
					OPRO_Cache::purge_all();
				}
				return array( 'changed' => array( __( 'Antispam bloqueando en todos los formularios. Se vació la caché.', 'optimizador-pro' ) ) );
		}
		return new WP_Error( 'opro_mg', __( 'Acción desconocida.', 'optimizador-pro' ) );
	}
}
