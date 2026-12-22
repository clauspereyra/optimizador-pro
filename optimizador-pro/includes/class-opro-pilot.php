<?php
/**
 * Piloto automático (v1.5): revisa el sitio solo y PROPONE arreglos.
 *
 * Nada se aplica sin la aprobación del administrador. Cada arreglo aprobado:
 * se aplica con las mismas funciones del Asistente, queda en el historial,
 * se revisa la home antes y después y, si aparece un problema nuevo, se
 * deshace solo.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Piloto automático.
 */
class OPRO_Pilot {

	const OPTION = 'opro_pilot';
	const HOOK   = 'opro_pilot_scan';

	/**
	 * Estado guardado.
	 *
	 * @return array
	 */
	public static function state() {
		$s = get_option( self::OPTION, array() );
		$s = array_merge(
			array(
				'time'     => 0,
				'items'    => array(),
				'ignored'  => array(),
				'notified' => array(),
				'done'     => array(),
				'email'    => 1,
				'after_up' => 1,
				'auto'     => 0, // Aplicar solos, cada noche, los arreglos sin riesgo que se pueden deshacer.
			),
			is_array( $s ) ? $s : array()
		);
		return $s;
	}

	/**
	 * Guarda el estado.
	 *
	 * @param array $s Estado.
	 */
	private static function save( $s ) {
		update_option( self::OPTION, $s, false );
	}

	/**
	 * Pendientes (sin los ignorados).
	 *
	 * @return array
	 */
	public static function pending() {
		$s = self::state();
		return array_diff_key( $s['items'], $s['ignored'] );
	}

	/**
	 * Cantidad de pendientes que se pueden aprobar o revisar.
	 *
	 * @return int
	 */
	public static function count() {
		return count( self::pending() );
	}

	/**
	 * Hooks (se registran desde el arranque).
	 */
	public static function hooks() {
		add_action( 'opro_daily', array( __CLASS__, 'cron_scan' ), 20 );
		add_action( self::HOOK, array( __CLASS__, 'cron_scan' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_update' ), 30, 0 );
	}

	/**
	 * Después de actualizar algo: una revisión a los 10 minutos.
	 */
	public static function after_update() {
		$s = self::state();
		if ( $s['after_up'] && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, self::HOOK );
		}
	}

	/**
	 * Revisión programada: escanea y avisa por correo si hay algo nuevo.
	 */
	public static function cron_scan() {
		$before = self::state();
		if ( ! $before['auto'] ) {
			self::scan( true );
			return;
		}
		$s = self::scan( false );
		// v2.7: en la tarea programada no hay usuario; se actúa como el administrador que activó la opción
		// (si no, los arreglos que piden permisos de edición fallaban todas las noches).
		$uid = (int) ( $before['auto_user'] ?? 0 );
		if ( ! $uid || ! user_can( $uid, 'manage_options' ) ) {
			$admins = get_users(
				array(
					'role'   => 'administrator',
					'number' => 1,
					'fields' => 'ID',
				)
			);
			$uid    = $admins ? (int) $admins[0] : 0;
		}
		if ( ! $uid ) {
			return;
		}
		wp_set_current_user( $uid );
		$done = self::apply_many( 'bajo' );
		$left = self::pending();
		$new  = array_diff_key( $left, array_flip( (array) $before['notified'] ) );
		if ( $s['email'] && ( $done || $new ) ) {
			self::email( $new, $done );
		}
	}

	/**
	 * Aplica todas las propuestas con arreglo hasta cierto riesgo.
	 *
	 * @param string $max bajo|medio.
	 * @return array [ key, title, ok, rolled, msg ]
	 */
	public static function apply_many( $max = 'bajo' ) {
		$out = array();
		foreach ( self::pending() as $k => $it ) {
			if ( '' === $it['fix'] || 'ai_alt' === $it['fix'] || ( 'bajo' === $max && ( 'bajo' !== $it['risk'] || ! $it['undo'] ) ) ) {
				continue;
			}
			$r     = self::apply( $k );
			$out[] = array(
				'key'    => $k,
				'title'  => $it['title'],
				'ok'     => ! is_wp_error( $r ) && $r['ok'],
				'rolled' => ! is_wp_error( $r ) && $r['rolled_back'],
				'msg'    => is_wp_error( $r ) ? $r->get_error_message() : $r['msg'],
			);
		}
		return $out;
	}

	/* =====================================================================
	 * Escaneo
	 * ================================================================== */

	/**
	 * Arma la lista de propuestas.
	 *
	 * @param bool $notify Mandar correo si hay pendientes nuevos.
	 * @return array Estado.
	 */
	public static function scan( $notify = false ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		// La lista incluye lo que propone la auditoría: si es vieja (o no hay), se vuelve a hacer.
		$rep = OPRO_Audit::last_report();
		if ( ! $rep || empty( $rep['time'] ) || time() - (int) $rep['time'] > 3 * DAY_IN_SECONDS ) {
			try {
				$audit = new OPRO_Audit();
				$audit->run();
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Sin auditoría la lista sale igual con los demás detectores.
			}
		}
		$items = array();
		foreach ( array( 'd_security', 'd_tracking', 'd_snippets', 'd_seo', 'd_speed', 'd_urls', 'd_clean', 'd_manual' ) as $fn ) {
			try {
				foreach ( (array) self::$fn() as $it ) {
					$items[ $it['key'] ] = self::item( $it );
				}
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Un detector que falla no frena al resto.
			}
		}
		// Un mismo problema de medición no aparece 3 o 4 veces: si está el arreglo de duplicados, se ocultan sus repeticiones.
		foreach ( $items as $k => $it ) {
			if ( 0 === strpos( $k, 'trk_dupes_' ) && 'trk_dupes_ext' !== $k ) {
				foreach ( array( 'man_gtm_dupe', 'man_ga_dupe', 'man_analytics', 'man_measurement', 'man_pixels' ) as $rel ) {
					unset( $items[ $rel ] );
				}
				foreach ( (array) ( $it['dupes'] ?? array() ) as $sid ) {
					unset( $items[ 'snip_' . $sid ] );
				}
			}
		}
		$s          = self::state();
		$s['time']  = time();
		$s['items'] = $items;
		// Lo ignorado se olvida si el problema desapareció (si vuelve, se vuelve a preguntar).
		$s['ignored'] = array_intersect_key( $s['ignored'], $items );
		$new          = array_diff( array_keys( array_diff_key( $items, $s['ignored'] ) ), $s['notified'] );
		$s['notified'] = array_values( array_intersect( array_merge( $s['notified'], $new ), array_keys( $items ) ) );
		self::save( $s );
		if ( $notify && $new && $s['email'] ) {
			self::email( array_intersect_key( $items, array_flip( $new ) ) );
		}
		return $s;
	}

	/**
	 * Completa un ítem con valores por defecto.
	 *
	 * @param array $it Ítem.
	 * @return array
	 */
	private static function item( $it ) {
		return array_merge(
			array(
				'group'  => 'seo',
				'risk'   => 'bajo',
				'title'  => '',
				'detail' => '',
				'fix'    => '',   // Acción que se aplica al aprobar ('' = solo se puede revisar a mano).
				'arg'    => '',
				'undo'   => true, // Se puede deshacer desde el historial.
				'backup' => false, // Copia de la base antes de aplicar.
				'tab'    => '',   // Pestaña para verlo o hacerlo a mano.
				'how'    => '',
				'steps'  => array(), // Pasos numerados para lo que se hace a mano.
				'ticket' => '',      // Mensaje listo para el soporte del hosting.
				'dupes'  => array(), // Códigos que apaga el arreglo de medición duplicada.
			),
			$it
		);
	}

	/**
	 * Seguridad: plugins con fallas y arreglo disponible, firewall, encabezados, copias.
	 *
	 * @return array
	 */
	private static function d_security() {
		$out = array();
		// v2.5: límite de intentos de ingreso (venía apagado y nadie lo proponía).
		$lc  = OPRO_Login::config();
		$lco = OPRO_Login::conflicts();
		if ( ! $lc['limit'] && empty( $lco['limit'] ) && ! ( defined( 'OPRO_DISABLE_LOGIN_PROTECTION' ) && OPRO_DISABLE_LOGIN_PROTECTION ) ) {
			$out[] = array(
				'key'    => 'login_limit',
				'group'  => 'seguridad',
				'risk'   => 'bajo',
				'title'  => __( 'Limitar los intentos de ingreso (hoy se pueden probar contraseñas sin límite)', 'optimizador-pro' ),
				/* translators: 1: attempts, 2: minutes */
				'detail' => sprintf( __( 'Después de %1$d intentos fallidos la IP queda bloqueada %2$d minutos (24 horas si insiste). También protege XML-RPC y la API, frena ataques desde muchas IP contra un mismo usuario y bloquea al instante a quien prueba "admin" o "test". Tu IP actual queda en la lista de las que nunca se bloquean.', 'optimizador-pro' ), (int) $lc['max'], (int) $lc['lockout'] ),
				'fix'    => 'login_on',
				'tab'    => 'seguridad',
			);
		}
		$v   = class_exists( 'OPRO_Guard' ) ? OPRO_Guard::vulns() : null;
		if ( $v && ! empty( $v['items'] ) ) {
			$upd = get_site_transient( 'update_plugins' );
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$files = array();
			foreach ( array_keys( get_plugins() ) as $f ) {
				$files[ false !== strpos( $f, '/' ) ? dirname( $f ) : basename( $f, '.php' ) ] = $f;
			}
			foreach ( $v['items'] as $it ) {
				if ( 'plugin' !== $it['type'] || empty( $files[ $it['slug'] ] ) ) {
					continue;
				}
				$file = $files[ $it['slug'] ];
				$new  = ( is_object( $upd ) && isset( $upd->response[ $file ]->new_version ) ) ? (string) $upd->response[ $file ]->new_version : '';
				if ( ! $new || version_compare( $new, $it['version'], '<=' ) ) {
					continue;
				}
				$out[] = array(
					'key'    => 'upd_' . $it['slug'],
					'group'  => 'seguridad',
					'risk'   => 'medio',
					/* translators: 1: plugin, 2: old, 3: new */
					'title'  => sprintf( __( 'Actualizar %1$s (%2$s → %3$s): tiene fallas de seguridad conocidas', 'optimizador-pro' ), $it['name'], $it['version'], $new ),
					'detail' => __( 'La versión instalada tiene vulnerabilidades publicadas y ya salió la versión corregida. Antes de actualizar se revisa la home; si después da error se te avisa (una actualización no se puede deshacer desde el historial: si algo falla, restaurá la copia).', 'optimizador-pro' ),
					'fix'    => 'plugin_update',
					'arg'    => $file,
					'undo'   => false,
					'tab'    => 'proteccion',
				);
			}
		}
		if ( class_exists( 'OPRO_Firewall' ) ) {
			$fw = OPRO_Firewall::config();
			if ( 'off' === $fw['mode'] ) {
				$out[] = array(
					'key'    => 'fw_log',
					'group'  => 'seguridad',
					'title'  => __( 'Encender el firewall en modo "solo registrar"', 'optimizador-pro' ),
					'detail' => __( 'Anota los intentos de ataque (inyección SQL, XSS, rutas peligrosas, bots maliciosos) sin bloquear a nadie. Después de unos días mirás el registro en Protección y, si no hay falsos positivos, lo pasás a bloquear.', 'optimizador-pro' ),
					'fix'    => 'fw_log',
					'tab'    => 'proteccion',
				);
			}
			$hs = class_exists( 'OPRO_Hardening' ) ? OPRO_Hardening::status() : array();
			if ( isset( $hs['headers'] ) && 'pending' === $hs['headers']['status'] && empty( $fw['headers_php'] ) ) {
				$sup   = OPRO_Hardening::supported() && $hs['headers']['writable'];
				$out[] = array(
					'key'    => 'headers',
					'group'  => 'seguridad',
					'risk'   => 'medio',
					'title'  => __( 'Agregar los encabezados de seguridad', 'optimizador-pro' ),
					'detail' => $hs['headers']['desc'] . ' ' . ( $sup ? __( 'Se escriben en el .htaccess.', 'optimizador-pro' ) : __( 'Se envían desde PHP (el servidor no usa .htaccess).', 'optimizador-pro' ) ),
					'fix'    => $sup ? 'headers_on' : 'headers_php_on',
					'tab'    => 'proteccion',
				);
			}
		}
		foreach ( OPRO_Mailguard::open_doors() as $d ) {
			if ( 'antispam' === $d['key'] ) {
				continue; // Se propone aparte (modo "solo registrar").
			}
			$out[] = array(
				'key'    => 'door_' . $d['key'],
				'group'  => 'seguridad',
				'risk'   => 'medio', // Cambia cómo funciona el sitio (comentarios o registro).
				'title'  => $d['title'],
				'detail' => $d['detail'],
				'fix'    => 'door',
				'arg'    => $d['op'],
				'tab'    => 'proteccion',
			);
		}
		if ( ! OPRO_Mailguard::active() ) {
			$out[] = array(
				'key'    => 'mailguard',
				'group'  => 'seguridad',
				'title'  => __( 'Encender el Guardián de correos', 'optimizador-pro' ),
				'detail' => __( 'Registra cada correo que envía el sitio con su origen y retiene el spam (con "Enviar igual" por si acaso).', 'optimizador-pro' ),
				'fix'    => 'mailguard',
				'tab'    => 'proteccion',
			);
		}
		if ( ! OPRO_Monitor::config()['enabled'] ) {
			$out[] = array(
				'key'    => 'monitor',
				'group'  => 'seguridad',
				'title'  => __( 'Encender el Monitor de archivos', 'optimizador-pro' ),
				'detail' => __( 'Saca una foto de los archivos del sitio y cada 6 horas revisa si aparecieron archivos nuevos o se modificó código de WordPress, plugins o tema (lo primero que pasa en un hackeo). Te avisa por correo. Las actualizaciones normales no cuentan como cambio.', 'optimizador-pro' ),
				'fix'    => 'monitor_on',
				'tab'    => 'seguridad',
			);
		}
		if ( ! OPRO_Settings::on( 'watchdog' ) ) {
			$out[] = array(
				'key'    => 'opt_watchdog',
				'group'  => 'seguridad',
				'title'  => __( 'Encender el Vigilante semanal', 'optimizador-pro' ),
				'detail' => __( 'Una vez por semana revisa vulnerabilidades conocidas de tus plugins, cambios en el DNS del dominio, si Google marca el sitio como peligroso, páginas de phishing escondidas y problemas nuevos. Solo te escribe si encuentra algo.', 'optimizador-pro' ),
				'fix'    => 'enable',
				'arg'    => 'watchdog',
				'tab'    => 'optimizaciones',
			);
		}
		if ( ! OPRO_Alerts::on() ) {
			$out[] = array(
				'key'    => 'alerts',
				'group'  => 'seguridad',
				'title'  => __( 'Encender los avisos inmediatos de seguridad', 'optimizador-pro' ),
				'detail' => __( 'Un correo en el momento si se crea un administrador, se instala un plugin o tema, cambia el correo o la dirección del sitio o se edita código desde el panel.', 'optimizador-pro' ),
				'fix'    => 'alerts_on',
				'tab'    => 'proteccion',
			);
		}
		if ( ! OPRO_Shield::bl_on() ) {
			$out[] = array(
				'key'    => 'blocklist',
				'group'  => 'seguridad',
				'title'  => __( 'Bloquear las redes de spammers conocidas', 'optimizador-pro' ),
				'detail' => __( 'Activa las listas negras públicas de Spamhaus y StopForumSpam: esas redes no pueden ni entrar al sitio. Se actualizan solas todos los días.', 'optimizador-pro' ),
				'fix'    => 'bl_on',
				'tab'    => 'proteccion',
			);
		}
		$asf = OPRO_Antispam::form_plugins();
		if ( $asf && 'off' === OPRO_Antispam::config()['mode'] ) {
			$out[] = array(
				'key'    => 'antispam',
				'group'  => 'seguridad',
				'title'  => __( 'Encender el antispam en modo "solo registrar"', 'optimizador-pro' ),
				/* translators: %s: list */
				'detail' => sprintf( __( 'El sitio tiene %s sin protección contra spam. Se activan las trampas invisibles y los filtros, pero los primeros días solo se anota lo que frenaría (no se bloquea a nadie). Después lo pasás a "Bloquear" en Protección → Antispam.', 'optimizador-pro' ), implode( ', ', $asf ) ),
				'fix'    => 'spam_log',
				'tab'    => 'proteccion',
			);
		}
		if ( class_exists( 'OPRO_Backup' ) ) {
			$bc = OPRO_Backup::config();
			if ( ! $bc['db_daily'] && ! $bc['files_weekly'] ) {
				$out[] = array(
					'key'    => 'backup_cfg',
					'group'  => 'seguridad',
					'title'  => __( 'No hay copias de seguridad automáticas', 'optimizador-pro' ),
					'detail' => __( 'Si el sitio se rompe o lo atacan, no hay de dónde volver. Elegí cada cuánto copiar (base de datos diaria y archivos semanal es lo recomendado) y dónde se guardan.', 'optimizador-pro' ),
					'tab'    => 'proteccion',
					'how'    => __( 'Protección → Copias de seguridad.', 'optimizador-pro' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Medición: cargadores repetidos y Site Kit duplicando.
	 *
	 * @return array
	 */
	private static function d_tracking() {
		$out = array();
		if ( ! class_exists( 'OPRO_Tracking' ) ) {
			return $out;
		}
		$d = OPRO_Tracking::loader_dupes();
		if ( ! empty( $d['fix'] ) ) {
			$titles = array();
			foreach ( $d['fix'] as $id ) {
				$sn = OPRO_Snippets::get( $id );
				if ( $sn ) {
					$titles[] = $sn['title'];
				}
			}
			$keep = array();
			$gtm  = (string) OPRO_Settings::get( 'gtm_id' );
			if ( OPRO_Settings::on( 'gtm' ) && $gtm ) {
				/* translators: %s: GTM id */
				$keep[] = sprintf( __( 'Tag Manager %s, cargado una sola vez por Optimizador Pro', 'optimizador-pro' ), $gtm );
			}
			$guard = get_option( 'opro_trk_guard' );
			$ga_in = is_array( $guard ) ? (array) $guard['ga_in_gtm'] : array();
			if ( $ga_in ) {
				/* translators: %s: GA ids */
				$keep[] = sprintf( __( 'Analytics %s, que ya está configurado dentro de Tag Manager', 'optimizador-pro' ), implode( ', ', $ga_in ) );
			}
			$out[] = array(
				'key'    => 'trk_dupes_' . substr( md5( implode( ',', $d['fix'] ) ), 0, 8 ),
				'group'  => 'medicion',
				/* translators: %s: list */
				'title'  => sprintf( __( 'Analytics o Tag Manager se cargan dos veces: desactivar %s', 'optimizador-pro' ), '"' . implode( '", "', $titles ) . '"' ),
				'detail' => implode( ' ', $d['msgs'] ) . ' ' . __( 'Con dos cargas cada visita se cuenta doble y el sitio carga más lento.', 'optimizador-pro' ) . ( $keep ? ' ' . __( 'Lo que queda funcionando:', 'optimizador-pro' ) . ' ' . implode( '; ', $keep ) . '.' : '' ) . ' ' . __( 'Los códigos se desactivan (no se borran). Antes y después se revisa la home: si Tag Manager o Analytics dejaran de cargar, se vuelve atrás solo.', 'optimizador-pro' ),
				'fix'    => 'trk_dedupe',
				'tab'    => 'medicion',
				'dupes'  => $d['fix'],
			);
		} elseif ( ! empty( $d['msgs'] ) ) {
			$out[] = array(
				'key'    => 'trk_dupes_ext',
				'group'  => 'medicion',
				'title'  => __( 'Tag Manager se carga dos veces desde fuera del plugin', 'optimizador-pro' ),
				'detail' => implode( ' ', $d['msgs'] ),
				'tab'    => 'asistente',
				'how'    => __( 'Buscá el ID en Asistente → "¿De dónde sale esto?" y quitalo de ahí.', 'optimizador-pro' ),
			);
		}
		$sk  = OPRO_Tracking::sitekit_snippets();
		$cfg = OPRO_Tracking::config();
		if ( $sk && ( $cfg['ga4_on'] || OPRO_Settings::on( 'gtm' ) ) ) {
			$out[] = array(
				'key'    => 'sitekit',
				'group'  => 'medicion',
				/* translators: %s: list */
				'title'  => sprintf( __( 'Site Kit vuelve a insertar %s (ya lo hace Medición)', 'optimizador-pro' ), implode( ' y ', $sk ) ),
				'detail' => __( 'Se apaga solo la inserción del código en Site Kit; las estadísticas se siguen viendo en Site Kit.', 'optimizador-pro' ),
				'fix'    => 'sk_off',
				'tab'    => 'medicion',
			);
		}
		return $out;
	}

	/**
	 * Pestaña Código: duplicados con el plugin, ejemplos de WPCode, CSS que rompe.
	 *
	 * @return array
	 */
	private static function d_snippets() {
		$out  = array();
		$dups = OPRO_Snippets::duplicates();
		// Códigos activos idénticos: se deja uno.
		$copies = array();
		$byhash = array();
		foreach ( OPRO_Snippets::all() as $s ) {
			if ( ! $s['active'] || '' === trim( (string) $s['code'] ) ) {
				continue;
			}
			$h = md5( preg_replace( '/\s+/', ' ', trim( (string) $s['code'] ) ) );
			if ( isset( $byhash[ $h ] ) ) {
				$copies[ $s['id'] ] = $byhash[ $h ];
				$out[]              = array(
					'key'    => 'snipcopy_' . $s['id'],
					'group'  => 'seo',
					/* translators: %s: snippet */
					'title'  => sprintf( __( 'El código "%s" está repetido: desactivar la copia', 'optimizador-pro' ), $s['title'] ),
					'detail' => __( 'Hay dos códigos con exactamente el mismo contenido, así que todo lo que tienen se publica dos veces. Se desactiva la copia (no se borra) y queda funcionando el otro.', 'optimizador-pro' ),
					'fix'    => 'off',
					'arg'    => $s['id'],
					'tab'    => 'codigo',
				);
			} else {
				$byhash[ $h ] = $s;
			}
		}
		foreach ( OPRO_Snippets::all() as $s ) {
			if ( ! $s['active'] || isset( $copies[ $s['id'] ] ) ) {
				continue;
			}
			$ids = array_intersect( OPRO_Snippets::tracking_ids( $s['code'] ), array_keys( $dups ) );
			if ( ! $ids ) {
				continue;
			}
			$seo = array_intersect( $ids, array( 'Schema Organization', 'Meta SEO' ) );
			if ( $seo ) {
				$an = OPRO_Schema_Extra::analyze( $s['code'] );
				if ( ! $an['ok'] ) {
					$out[] = array(
						'key'    => 'snip_' . $s['id'],
						'group'  => 'seo',
						/* translators: %s: snippet */
						'title'  => sprintf( __( 'El código "%s" repite parte de lo que hace el plugin', 'optimizador-pro' ), $s['title'] ),
						'detail' => ( $an['other'] ? sprintf( /* translators: %s: code */ __( 'Además tiene otras cosas que el plugin no puede pasar (%s…).', 'optimizador-pro' ), $an['other'] ) : __( 'Sus datos estructurados tienen un error de formato.', 'optimizador-pro' ) ) . ' ' . __( 'Para no perder nada, no se desactiva solo.', 'optimizador-pro' ),
						'steps'  => array( __( 'Abrí el código en la pestaña Código y sacá solo la parte de datos de la empresa o de etiquetas meta; dejá el resto.', 'optimizador-pro' ) ),
						'tab'    => 'codigo',
					);
					continue;
				}
				/* translators: %s: list */
				$cov  = $an['covered'] ? sprintf( __( 'Ya lo hace el plugin: %s.', 'optimizador-pro' ), implode( ', ', $an['covered'] ) ) : '';
				/* translators: %s: list */
				$kept = $an['kept'] ? sprintf( __( 'Lo que el plugin no genera se conserva y se sigue publicando: %s.', 'optimizador-pro' ), implode( ', ', array_slice( $an['kept'], 0, 12 ) ) ) : __( 'No tiene nada que el plugin no genere.', 'optimizador-pro' );
				$out[] = array(
					'key'    => 'snip_' . $s['id'],
					'group'  => 'seo',
					/* translators: %s: snippet */
					'title'  => sprintf( __( 'Pasar el código "%s" al plugin (sin perder nada)', 'optimizador-pro' ), $s['title'] ),
					'detail' => trim( $cov . ' ' . $kept . ' ' . __( 'Los datos de la empresa se copian a "Datos de la empresa" (solo campos vacíos) y el código se desactiva (no se borra): todo queda en un solo bloque, sin duplicados.', 'optimizador-pro' ) ),
					'fix'    => 'migrate',
					'arg'    => $s['id'],
					'tab'    => 'codigo',
				);
				continue;
			}
			$out[] = array(
				'key'    => 'snip_' . $s['id'],
				'group'  => 'seo',
				/* translators: %s: snippet */
				'title'  => sprintf( __( 'El código "%s" repite lo que ya hace el plugin', 'optimizador-pro' ), $s['title'] ),
				'detail' => implode( ' · ', $ids ) . '. ' . OPRO_Snippets::duplicate_hint( reset( $ids ) ),
				'fix'    => 'off',
				'arg'    => $s['id'],
				'tab'    => 'codigo',
			);
		}
		// Códigos de SEO/GEO desactivados antes de la 2.1.3 sin conservar lo extra: se ofrece recuperarlo.
		$extra = OPRO_Schema_Extra::get();
		foreach ( OPRO_Snippets::all() as $s ) {
			if ( $s['active'] || in_array( $s['title'], (array) $extra['source'], true ) || ! preg_match( '#application/ld\+json|<meta\b#i', (string) $s['code'] ) ) {
				continue;
			}
			if ( ! array_intersect( OPRO_Snippets::tracking_ids( $s['code'] ), array( 'Schema Organization', 'Meta SEO' ) ) ) {
				continue; // Solo los que el plugin apagó por repetir datos de SEO.
			}
			$an = OPRO_Schema_Extra::analyze( $s['code'] );
			if ( ! $an['org_extra'] && ! $an['nodes'] && ! $an['metas'] ) {
				continue;
			}
			$out[] = array(
				'key'    => 'keep_' . $s['id'],
				'group'  => 'seo',
				/* translators: %s: snippet */
				'title'  => sprintf( __( 'Recuperar lo que se dejó de publicar del código "%s"', 'optimizador-pro' ), $s['title'] ),
				/* translators: %s: list */
				'detail' => sprintf( __( 'Este código está desactivado y tenía cosas que el plugin no genera: %s. Se vuelven a publicar dentro de los datos del plugin (el código sigue desactivado, sin duplicados).', 'optimizador-pro' ), implode( ', ', array_slice( $an['kept'], 0, 12 ) ) ),
				'fix'    => 'keep_extra',
				'arg'    => $s['id'],
				'tab'    => 'codigo',
			);
		}
		foreach ( OPRO_Assist::active_samples() as $s ) {
			$out[] = array(
				'key'    => 'sample_' . $s['id'],
				'group'  => 'seo',
				/* translators: %s: snippet */
				'title'  => sprintf( __( 'Código de ejemplo activo: "%s"', 'optimizador-pro' ), $s['title'] ),
				'detail' => __( 'Es un ejemplo que trae WPCode y suele mostrar texto de plantilla en el sitio. Se desactiva (no se borra).', 'optimizador-pro' ),
				'fix'    => 'off',
				'arg'    => $s['id'],
				'tab'    => 'codigo',
			);
		}
		foreach ( OPRO_Assist::css_breakers() as $row ) {
			list( $s, $rules ) = $row;
			$out[] = array(
				'key'    => 'css_' . $s['id'],
				'group'  => 'rendimiento',
				'risk'   => 'medio',
				/* translators: %s: snippet */
				'title'  => sprintf( __( 'CSS que puede romper menús y popups en "%s"', 'optimizador-pro' ), $s['title'] ),
				'detail' => __( 'Reglas con selectores demasiado generales:', 'optimizador-pro' ) . ' ' . implode( ' · ', array_slice( (array) $rules, 0, 3 ) ) . '. ' . __( 'Se quitan esos selectores y se deja el resto.', 'optimizador-pro' ),
				'fix'    => 'fixcss',
				'arg'    => $s['id'],
				'tab'    => 'codigo',
			);
		}
		return $out;
	}

	/**
	 * SEO: páginas basura, textos alternativos, sitemap duplicado.
	 *
	 * @return array
	 */
	private static function d_seo() {
		$out = array();
		$ir  = OPRO_Fixer::index_risk( wp_doing_cron() );
		if ( $ir ) {
			$out[] = array(
				'key'    => 'index_risk',
				'group'  => 'seo',
				'title'  => 'noindex' === $ir[0] ? __( 'La home le dice a Google que no la indexe', 'optimizador-pro' ) : __( 'La protección anti-bots del hosting puede estar frenando a Google', 'optimizador-pro' ),
				'detail' => $ir[1] . ' ' . __( 'Hay sitios que perdieron la mayoría de sus páginas en Google por esto.', 'optimizador-pro' ),
				'steps'  => array(
					__( 'Entrá a Google Search Console → "Inspección de URL", pegá la dirección de la home y tocá "Probar URL publicada": tiene que decir que la página se puede indexar y mostrar tu diseño, no "Un momento…".', 'optimizador-pro' ),
					__( 'Si aparece el desafío o "noindex", tocá "Pedírselo al hosting" y mandales el mensaje.', 'optimizador-pro' ),
					__( 'Si usás Cloudflare, revisá que "Bot Fight Mode" no esté desafiando a los buscadores verificados.', 'optimizador-pro' ),
				),
				'ticket' => OPRO_Fixer::ticket( 'bot_challenge', $ir[1] ),
			);
		}
		foreach ( array_slice( OPRO_Assist::junk_pages(), 0, 15 ) as $p ) {
			$out[] = array(
				'key'    => 'junk_' . $p->ID,
				'group'  => 'seo',
				/* translators: %s: page */
				'title'  => sprintf( __( 'Sacar de Google la página "%s"', 'optimizador-pro' ), $p->post_title ? $p->post_title : $p->post_name ),
				'detail' => ( ! empty( $p->opro_thanks ) ? __( 'Es una página de agradecimiento o confirmación: no aporta en buscadores y ensucia las conversiones.', 'optimizador-pro' ) : __( 'Parece una copia, prueba o página de ejemplo.', 'optimizador-pro' ) ) . ' ' . __( 'Se marca "No indexar" (sigue publicada).', 'optimizador-pro' ),
				'fix'    => 'noindex',
				'arg'    => (string) $p->ID,
				'tab'    => 'asistente',
			);
		}
		$alt = OPRO_Assist::missing_alt_count();
		if ( $alt > 0 ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ids  = $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' AND ( m.meta_value IS NULL OR m.meta_value = '' ) LIMIT 300" );
			$can  = 0;
			foreach ( (array) $ids as $id ) {
				$p = get_post( (int) $id );
				if ( $p && '' !== OPRO_Assist::alt_from( $p ) ) {
					$can++;
				}
			}
			if ( $can && ! OPRO_AI::ready() ) {
				$out[] = array(
					'key'    => 'alt',
					'group'  => 'seo',
					/* translators: %d: n */
					'title'  => sprintf( _n( '%d imagen sin texto alternativo', '%d imágenes sin texto alternativo', $can, 'optimizador-pro' ), $can ),
					'detail' => __( 'Se completa con el título o el nombre del archivo, solo donde está vacío. Ayuda a Google Imágenes y a la accesibilidad.', 'optimizador-pro' ),
					'fix'    => 'alt',
					'undo'   => false, // v2.7: completa textos alternativos sin registro para deshacer.
					'tab'    => 'asistente',
				);
			} elseif ( OPRO_AI::ready() ) {
				$out[] = array(
					'key'    => 'ai_alt',
					'group'  => 'seo',
					/* translators: %d: n */
					'title'  => sprintf( _n( 'Escribir con IA el texto alternativo de %d imagen', 'Escribir con IA el texto alternativo de %d imágenes', $alt, 'optimizador-pro' ), $alt ),
					'detail' => __( 'Claude (de Anthropic) mira cada imagen y escribe en español qué muestra: ayuda a Google Imágenes, a los buscadores con IA y a la accesibilidad. Solo completa las que están vacías. Cuesta fracciones de centavo de dólar por imagen en tu cuenta de Anthropic. Se hacen de a tandas de unos 2 minutos.', 'optimizador-pro' ),
					'fix'    => 'ai_alt',
					'tab'    => 'ajustes',
				);
			} else {
				$out[] = array(
					'key'    => 'alt_manual',
					'group'  => 'seo',
					/* translators: %d: n */
					'title'  => sprintf( _n( '%d imagen sin texto alternativo', '%d imágenes sin texto alternativo', $alt, 'optimizador-pro' ), $alt ),
					'detail' => __( 'Sus nombres de archivo no dicen nada útil (IMG_1234, captura…), así que no se pueden completar solas con reglas.', 'optimizador-pro' ),
					'steps'  => array(
						__( 'Opción automática: cargá una clave de API de Anthropic en Ajustes → Inteligencia artificial y acá va a aparecer el botón para que Claude escriba los textos mirando cada imagen.', 'optimizador-pro' ),
						__( 'Opción manual: Medios → abrí cada imagen y escribí qué muestra en "Texto alternativo".', 'optimizador-pro' ),
					),
					'tab'    => 'ajustes',
				);
			}
		}
		$sm = OPRO_Assist::sitemap_check();
		if ( $sm && ! empty( $sm['sources'] ) ) {
			$src = $sm['sources'][0];
			$can = in_array( $src['kind'], array( 'file', 'fn' ), true );
			$out[] = array(
				'key'    => 'sitemap',
				'group'  => 'seo',
				/* translators: %s: url */
				'title'  => sprintf( __( 'Hay un sitemap.xml viejo además del oficial (%s)', 'optimizador-pro' ), $sm['official'] ),
				/* translators: 1: where, 2: title */
				'detail' => sprintf( __( 'Google puede leer el viejo y perder páginas. Está en: %1$s (%2$s).', 'optimizador-pro' ), $src['where'], $src['title'] ) . ( $can ? ' ' . __( 'Se redirige /sitemap.xml al oficial.', 'optimizador-pro' ) : '' ),
				'fix'    => $can ? 'sitemap_fix' : '',
				'undo'   => false, // v2.7: renombra archivos; se revierte a mano.
				'arg'    => $can ? $src['kind'] . ( isset( $src['id'] ) ? ':' . $src['id'] : '' ) : '',
				'tab'    => 'asistente',
			);
		}
		// v2.3: oportunidades (solo se avisa; el trabajo es de contenido).
		$opps = OPRO_Growth::gsc_ready() ? OPRO_Growth::opportunities() : null;
		if ( is_array( $opps ) && count( $opps['near'] ) + count( $opps['ctr'] ) >= 3 ) {
			$gain  = array_sum( wp_list_pluck( $opps['near'], 'gain' ) ) + array_sum( wp_list_pluck( $opps['ctr'], 'gain' ) );
			$top   = $opps['near'] ? $opps['near'][0] : $opps['ctr'][0];
			$out[] = array(
				'key'    => 'grow_opps',
				'group'  => 'seo',
				/* translators: %d: n */
				'title'  => sprintf( __( 'Hay %d búsquedas en las que casi estás arriba en Google', 'optimizador-pro' ), count( $opps['near'] ) + count( $opps['ctr'] ) ),
				/* translators: 1: clicks, 2: query */
				'detail' => sprintf( __( 'Mejorándolas podrías sumar unos %1$d clics por mes. La primera: "%2$s".', 'optimizador-pro' ), $gain, $top['q'] ),
				'tab'    => 'crecer',
				'steps'  => array(
					__( 'Abrí la pestaña "Oportunidades" → "Búsquedas casi ganadas".', 'optimizador-pro' ),
					__( 'Empezá por la primera: hacé en esa página lo que dice "Qué hacer" (título, descripción, una sección o pregunta frecuente).', 'optimizador-pro' ),
					__( 'Hacé 2 o 3 por semana y mirá el resultado en 4 semanas.', 'optimizador-pro' ),
				),
			);
		}
		$lk = OPRO_Growth::links_report();
		if ( ! empty( $lk['orphans'] ) ) {
			$out[] = array(
				'key'    => 'grow_orphans',
				'group'  => 'seo',
				/* translators: %d: n */
				'title'  => sprintf( _n( '%d página no está enlazada desde ningún lado', '%d páginas no están enlazadas desde ningún lado', count( $lk['orphans'] ), 'optimizador-pro' ), count( $lk['orphans'] ) ),
				'detail' => __( 'Ni el menú ni otras páginas llevan a ellas: Google las considera poco importantes.', 'optimizador-pro' ),
				'tab'    => 'crecer',
				'steps'  => array(
					__( 'Abrí "Oportunidades" → "Enlaces internos" para ver cuáles son.', 'optimizador-pro' ),
					__( 'Sumalas al menú (Apariencia → Menús o el menú de Elementor) o enlazalas desde 2 o 3 páginas relacionadas.', 'optimizador-pro' ),
				),
			);
		}
		$sch = OPRO_Settings::get( 'schema' );
		if ( is_array( $sch ) && ! empty( $sch['type'] ) && 'Organization' !== $sch['type'] && '' === OPRO_Growth::review_link() ) {
			$out[] = array(
				'key'    => 'grow_reviews',
				'group'  => 'seo',
				'title'  => __( 'Falta el enlace para pedir reseñas en Google', 'optimizador-pro' ),
				'detail' => __( 'Las reseñas pesan mucho en Google Maps y las IA las leen para recomendar negocios. Con el enlace, el plugin te arma el mensaje para mandar por WhatsApp.', 'optimizador-pro' ),
				'tab'    => 'crecer',
				'steps'  => array(
					__( 'Buscá tu negocio en Google con tu cuenta → "Pedir reseñas" → copiá el enlace.', 'optimizador-pro' ),
					__( 'Pegalo en "Oportunidades" → "Google Maps" y tocá Guardar.', 'optimizador-pro' ),
				),
			);
		}
		// v2.6: ¿los robots de IA pueden entrar? (se revisa una vez por día).
		if ( '0' !== (string) get_option( 'blog_public' ) ) {
			$acc = OPRO_Visibility::access();
			if ( ! empty( $acc['issues'] ) && ! empty( $acc['base'] ) ) {
				$who = array();
				foreach ( $acc['issues'] as $is ) {
					$who = array_merge( $who, (array) $is[1] );
				}
				$out[] = array(
					'key'    => 'ai_blocked',
					'group'  => 'seo',
					/* translators: %s: bots */
					'title'  => sprintf( __( 'Hay robots de IA que no pueden leer el sitio: %s', 'optimizador-pro' ), implode( ', ', array_unique( $who ) ) ),
					'detail' => __( 'Si ChatGPT, Claude o Perplexity no pueden leer tus páginas, no te pueden citar ni recomendar.', 'optimizador-pro' ) . ( $acc['cloudflare'] ? ' ' . __( 'El sitio pasa por Cloudflare, que bloquea a las IA por defecto en muchos sitios.', 'optimizador-pro' ) : '' ),
					'tab'    => 'visibilidad',
					'steps'  => OPRO_Admin_Visibility::access_steps( $acc ),
				);
			}
		}
		// v2.6: salud SEO de todo el sitio.
		$sh = OPRO_SiteHealth::result();
		if ( ! $sh ) {
			$out[] = array(
				'key'    => 'sh_run',
				'group'  => 'seo',
				'title'  => __( 'Revisar la salud SEO de todas las páginas', 'optimizador-pro' ),
				'detail' => __( 'Busca enlaces internos rotos, títulos y descripciones repetidos o faltantes, páginas sin H1, páginas casi iguales y con poco texto (lo mismo que miran Semrush y las auditorías profesionales). Tarda uno o dos minutos y no cambia nada.', 'optimizador-pro' ),
				'tab'    => 'visibilidad',
				'steps'  => array( __( 'Abrí "Salud y visibilidad" y tocá "Revisar todo el sitio".', 'optimizador-pro' ) ),
			);
		} elseif ( null !== $sh['score'] ) {
			$bk = count( $sh['issues']['broken'] );
			if ( $bk ) {
				$out[] = array(
					'key'    => 'sh_broken',
					'group'  => 'seo',
					/* translators: %d: n */
					'title'  => sprintf( _n( '%d enlace interno roto', '%d enlaces internos rotos', $bk, 'optimizador-pro' ), $bk ),
					'detail' => __( 'Llevan a páginas que no existen: Google pierde tiempo de rastreo y el visitante se va. Para cada uno, el plugin te propone a dónde redirigirlo.', 'optimizador-pro' ),
					'tab'    => 'visibilidad',
					'steps'  => array(
						__( 'Abrí "Salud y visibilidad" → "Enlaces internos rotos".', 'optimizador-pro' ),
						__( 'Revisá la página sugerida en "Redirigir a" (o escribí otra) y tocá "Redirigir".', 'optimizador-pro' ),
						__( 'Cuando puedas, corregí también el enlace en la página donde está (con "editar").', 'optimizador-pro' ),
					),
				);
			}
			$dup = count( $sh['issues']['dup_title'] ) + count( $sh['issues']['near_dup'] ) + count( $sh['issues']['no_desc'] ) + count( $sh['issues']['no_h1'] );
			if ( $dup ) {
				$out[] = array(
					'key'    => 'sh_issues',
					'group'  => 'seo',
					/* translators: %d: score */
					'title'  => sprintf( __( 'Salud SEO del sitio: %d %% (hay títulos, descripciones o páginas para mejorar)', 'optimizador-pro' ), (int) $sh['score'] ),
					'detail' => __( 'Títulos o descripciones repetidos o faltantes, páginas sin H1 o casi iguales entre sí. Las descripciones que faltan se pueden escribir con un botón.', 'optimizador-pro' ),
					'tab'    => 'visibilidad',
					'steps'  => array( __( 'Abrí "Salud y visibilidad" → "Salud SEO de todo el sitio" y seguí lo que dice cada sección.', 'optimizador-pro' ) ),
				);
			}
		}
		// v2.2: AEO (respuestas para Google con IA, ChatGPT y asistentes). Se revisa una vez por semana.
		$aeo = get_option( OPRO_AEO::REPORT );
		if ( ! is_array( $aeo ) || empty( $aeo['time'] ) || time() - (int) $aeo['time'] > WEEK_IN_SECONDS ) {
			$aeo = OPRO_AEO::audit();
		}
		if ( ! empty( $aeo['rows'] ) && (int) $aeo['avg'] < 60 ) {
			$nofaq = count(
				array_filter(
					$aeo['rows'],
					function ( $r ) {
						return 'page' === $r['type'] && $r['faq'] < 3;
					}
				)
			);
			$out[] = array(
				'key'    => 'aeo',
				'group'  => 'seo',
				/* translators: %d: score */
				'title'  => sprintf( __( 'Las páginas están poco preparadas para responder en buscadores con IA (AEO: %d/100)', 'optimizador-pro' ), (int) $aeo['avg'] ),
				/* translators: %d: n */
				'detail' => sprintf( _n( '%d página de servicio no tiene preguntas frecuentes.', '%d páginas de servicio no tienen preguntas frecuentes.', $nofaq, 'optimizador-pro' ), $nofaq ) . ' ' . __( 'El plugin te propone un borrador gratis (o con Claude) y vos lo revisás antes de publicar.', 'optimizador-pro' ),
				'tab'    => 'aeo',
				'steps'  => array(
					__( 'Abrí la pestaña "Respuestas (AEO)" y empezá por la home y las páginas de servicios.', 'optimizador-pro' ),
					__( 'Tocá "Preguntas y respuesta" → "Proponer gratis (sin IA)" o "Copiar pedido para mi Claude", corregí lo que haga falta y tocá "Guardar y publicar".', 'optimizador-pro' ),
					__( 'Si la página no empieza con un párrafo que diga qué ofrecés, para quién y dónde, agregalo en Elementor (la IA te lo puede proponer).', 'optimizador-pro' ),
				),
			);
		}
		return $out;
	}

	/**
	 * Rendimiento: optimizaciones sin riesgo apagadas.
	 *
	 * @return array
	 */
	private static function d_speed() {
		$out  = array();
		$tg   = OPRO_Settings::toggles();
		$keys = array();
		$why  = array(
			'img_dimensions' => __( 'Agrega ancho y alto a las imágenes que no los tienen: la página deja de "saltar" mientras carga (mejora CLS en PageSpeed).', 'optimizador-pro' ),
			'lcp_auto'       => __( 'Aprende cuál es la imagen grande de arriba de cada página y la carga primero. Es lo que más mejora el LCP, la medida de velocidad que más pesa en PageSpeed.', 'optimizador-pro' ),
			'link_phones'    => __( 'Convierte los teléfonos escritos como texto en enlaces para llamar con un toque desde el celular.', 'optimizador-pro' ),
			'hide_contacts'  => __( 'Cifra en el código los correos y los enlaces de teléfono y WhatsApp: las personas los ven igual, pero los bots que buscan direcciones para mandar spam ya no los encuentran.', 'optimizador-pro' ),
		);
		if ( class_exists( 'WooCommerce' ) ) {
			$why['wc_fragments'] = __( 'WooCommerce hace un pedido extra al servidor en cada página para actualizar el carrito. Con esto solo se hace donde hace falta: las páginas cargan más rápido y el contador del carrito sigue funcionando.', 'optimizador-pro' );
		}
		$why['ai_visits'] = __( 'Cuenta las personas que llegan desde ChatGPT, Perplexity y otras IA, y los contactos (formularios, WhatsApp) según de dónde vino cada visita. Sin cookies.', 'optimizador-pro' );
		if ( '' === OPRO_IndexNow::other_plugin() && '0' !== (string) get_option( 'blog_public' ) ) {
			$why['indexnow'] = __( 'Cada vez que publicás o cambiás una página se le avisa a Bing para que la lea enseguida. El buscador de ChatGPT y Copilot usan el índice de Bing.', 'optimizador-pro' );
		}
		foreach ( array_keys( $why ) as $k ) {
			$keys[ $k ] = '';
		}
		// Todo lo que la auditoría propone activar con su botón "Arreglar".
		$rep = OPRO_Audit::last_report();
		foreach ( ( $rep && ! empty( $rep['checks'] ) ) ? $rep['checks'] : array() as $c ) {
			if ( ! empty( $c['fix'] ) && 'ok' !== $c['status'] && ! isset( $keys[ $c['fix'] ] ) ) {
				$keys[ $c['fix'] ] = $c['title'];
			}
		}
		foreach ( $keys as $k => $problem ) {
			if ( ! isset( $tg[ $k ] ) || OPRO_Settings::on( $k ) ) {
				continue;
			}
			if ( 'link_phones' === $k ) {
				$sc = OPRO_Settings::get( 'schema' );
				if ( ! is_array( $sc ) || empty( $sc['phone'] ) ) {
					continue; // Sin teléfono cargado no aporta.
				}
			}
			if ( 'gtm' === $k && '' === (string) OPRO_Settings::get( 'gtm_id' ) ) {
				continue;
			}
			$detail = isset( $why[ $k ] ) ? $why[ $k ] : wp_strip_all_tags( (string) $tg[ $k ]['desc'] );
			if ( $problem ) {
				/* translators: %s: audit finding */
				$detail = sprintf( __( 'Resuelve: %s.', 'optimizador-pro' ), rtrim( $problem, '.' ) ) . ' ' . $detail;
			}
			$out[] = array(
				'key'    => 'opt_' . $k,
				'group'  => in_array( $tg[ $k ]['group'], array( 'seguridad', 'seo' ), true ) ? $tg[ $k ]['group'] : ( 'limpieza' === $tg[ $k ]['group'] ? 'limpieza' : 'rendimiento' ),
				'risk'   => self::toggle_risk( $k ),
				/* translators: %s: optimization */
				'title'  => sprintf( __( 'Activar "%s"', 'optimizador-pro' ), $tg[ $k ]['label'] ),
				'detail' => $detail,
				'fix'    => 'enable',
				'arg'    => $k,
				'tab'    => 'optimizaciones',
			);
		}
		return $out;
	}

	/**
	 * Riesgo de activar una optimización.
	 *
	 * @param string $k Interruptor.
	 * @return string bajo|medio
	 */
	private static function toggle_risk( $k ) {
		// Las que tocan cómo carga el JavaScript/CSS o cambian funciones visibles pueden afectar sliders, menús o integraciones.
		$medium = array( 'defer_js', 'delay_third', 'async_css', 'unused_icons', 'local_gfonts', 'lcp_preload', 'disable_comments', 'disable_xmlrpc', 'seo_meta', 'schema', 'gtm', 'forms_where_used', 'heartbeat', 'disable_embeds', 'robots_txt', 'ai_no_train' );
		return in_array( $k, $medium, true ) ? 'medio' : 'bajo';
	}

	/**
	 * Direcciones viejas (otro dominio o http) en Elementor y el contenido.
	 *
	 * @return array
	 */
	private static function d_urls() {
		$out = array();
		$fu  = get_transient( 'opro_foreign_urls' );
		if ( false === $fu || wp_doing_cron() ) {
			$fu = OPRO_Assist::foreign_urls();
		}
		foreach ( array_slice( (array) $fu, 0, 5, true ) as $from => $f ) {
			$out[] = array(
				'key'    => 'url_' . substr( md5( $from ), 0, 10 ),
				'group'  => 'rendimiento',
				'risk'   => 'medio',
				/* translators: 1: url, 2: n */
				'title'  => sprintf( __( 'Reemplazar la dirección vieja %1$s (%2$d veces)', 'optimizador-pro' ), $from, $f['count'] ),
				'detail' => ( $f['http'] ? __( 'Son archivos del propio sitio pedidos por http: el navegador los bloquea o los pide dos veces.', 'optimizador-pro' ) : __( 'Son fuentes o imágenes que se piden a otro dominio (uno viejo o de desarrollo): si ese dominio se cae, el diseño se rompe.', 'optimizador-pro' ) ) . ' ' . __( 'Dónde:', 'optimizador-pro' ) . ' ' . implode( ', ', $f['where'] ) . '. ' . __( 'Antes se hace una copia de la base de datos (este cambio no se deshace desde el historial).', 'optimizador-pro' ),
				'fix'    => 'url_fix',
				'arg'    => $from,
				'undo'   => false,
				'backup' => true,
				'tab'    => 'asistente',
			);
		}
		return $out;
	}

	/**
	 * Base de datos: transients vencidos y revisiones viejas.
	 *
	 * @return array
	 */
	private static function d_clean() {
		global $wpdb;
		$exp = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rev = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_modified_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $exp < 200 && $rev < 300 ) {
			return array();
		}
		return array(
			array(
				'key'    => 'dbclean',
				'group'  => 'limpieza',
				'title'  => __( 'Limpiar la base de datos', 'optimizador-pro' ),
				/* translators: 1: transients, 2: revisions */
				'detail' => sprintf( __( '%1$d datos temporales vencidos y %2$d revisiones de más de 90 días. Se borran (las 3 revisiones más nuevas de cada página se conservan). No se deshace desde el historial.', 'optimizador-pro' ), $exp, $rev ),
				'fix'    => 'dbclean',
				'undo'   => false,
				'tab'    => 'peso',
			),
		);
	}

	/**
	 * Lo que hay que hacer a mano (sale de la última auditoría).
	 *
	 * @return array
	 */
	private static function d_manual() {
		$out = array();
		$rep = OPRO_Audit::last_report();
		if ( ! $rep || empty( $rep['checks'] ) ) {
			return $out;
		}
		$map  = array(
			'h1'           => array(
				__( 'Abrí la página de inicio con "Editar con Elementor".', 'optimizador-pro' ),
				__( 'Hacé clic en el título principal (el texto más grande de arriba).', 'optimizador-pro' ),
				__( 'En el panel izquierdo, en "Etiqueta HTML", elegí H1. Si ya hay otro H1, cambialo a H2.', 'optimizador-pro' ),
				__( 'Que el texto diga qué hacés y dónde (por ejemplo "Agencia de marketing digital en Neuquén"). Actualizá.', 'optimizador-pro' ),
			),
			'placeholders' => array(
				__( 'Abrí la página con "Editar con Elementor".', 'optimizador-pro' ),
				__( 'Buscá las imágenes de muestra (logos grises, "Your logo", placehold).', 'optimizador-pro' ),
				__( 'Reemplazalas por las reales o borrá el bloque. Actualizá.', 'optimizador-pro' ),
			),
			'video'        => array(
				__( 'En Elementor, abrí el widget o fondo de video del inicio.', 'optimizador-pro' ),
				__( 'En "Imagen de reemplazo / póster" subí una captura del video.', 'optimizador-pro' ),
				__( 'Si pesa más de 2 MB, comprimilo (por ejemplo con HandBrake) y volvé a subirlo.', 'optimizador-pro' ),
			),
			'meta_desc'    => array(
				__( 'Andá a la pestaña "SEO y GEO".', 'optimizador-pro' ),
				__( 'Escribí la descripción de la home: 140 a 155 caracteres con lo que hacés, dónde y una invitación a contactar.', 'optimizador-pro' ),
				__( 'Guardá.', 'optimizador-pro' ),
			),
		);
		$tabs = array(
			'seguridad'   => 'seguridad',
			'seo'         => 'seo',
			'geo'         => 'seo',
			'analitica'   => 'medicion',
			'rendimiento' => 'panel',
		);
		$hosting = array( 'php', 'ttfb', 'opcache', 'object_cache', 'wp_cron', 'loopback_skip', 'debug', 'page_cache', 'ssl' );
		$n       = 0;
		foreach ( $rep['checks'] as $c ) {
			if ( ! in_array( $c['status'], array( 'fail', 'warn' ), true ) || ! empty( $c['fix'] ) ) {
				continue;
			}
			$auto = self::auto_for( $c );
			if ( $auto ) {
				$out[] = $auto;
				continue;
			}
			$known  = isset( $map[ $c['id'] ] );
			$big    = 'fail' === $c['status'] && in_array( $c['sev'], array( 'critico', 'alto' ), true );
			$ticket = in_array( $c['id'], $hosting, true ) && ! ( 'page_cache' === $c['id'] && ( OPRO_Cache::active() || OPRO_Cache::own_enabled() ) ) ? OPRO_Fixer::ticket( $c['id'], $c['detail'] ) : '';
			if ( ! $known && ! $big && ! $ticket ) {
				continue;
			}
			if ( ! $known && ! $ticket && ++$n > 10 ) {
				continue;
			}
			$how   = $known ? $map[ $c['id'] ] : array_values( array_filter( array_map( 'trim', preg_split( '/(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÑ"“])/u', wp_strip_all_tags( (string) $c['how'] ) ) ) ) );
			if ( $ticket ) {
				$how = array( __( 'Esto depende del servidor: el plugin no tiene permiso para cambiarlo.', 'optimizador-pro' ), __( 'Tocá "Pedírselo al hosting", copiá el mensaje y pegalo en el chat o en un ticket de soporte de tu hosting.', 'optimizador-pro' ) );
			}
			$out[] = array(
				'key'    => 'man_' . $c['id'],
				'group'  => 'seguridad' === $c['cat'] ? 'seguridad' : ( 'analitica' === $c['cat'] ? 'medicion' : ( 'rendimiento' === $c['cat'] ? 'rendimiento' : 'seo' ) ),
				'title'  => $c['title'],
				'detail' => $c['detail'],
				'tab'    => 'meta_desc' === $c['id'] ? 'seo' : ( $tabs[ $c['cat'] ] ?? 'panel' ),
				'how'    => '',
				'steps'  => $how,
				'ticket' => $ticket,
			);
		}
		return $out;
	}

	/**
	 * Arreglo automático para algo que antes se hacía a mano (v2.0).
	 *
	 * @param array $c Hallazgo de la auditoría.
	 * @return array|null Ítem.
	 */
	private static function auto_for( $c ) {
		switch ( $c['id'] ) {
			case 'h1':
				if ( 'fail' !== $c['status'] ) {
					return null;
				}
				$t = OPRO_Fixer::h1_candidate();
				if ( '' === $t ) {
					return null;
				}
				return array(
					'key'    => 'auto_h1',
					'group'  => 'seo',
					'title'  => __( 'Poner el título principal (H1) de la home', 'optimizador-pro' ),
					/* translators: %s: heading */
					'detail' => sprintf( __( 'Google usa el H1 para entender de qué trata la página. El primer título de la home, "%s", pasa a ser H1 (se ve igual).', 'optimizador-pro' ), mb_substr( $t, 0, 90 ) ),
					'fix'    => 'h1_fix',
					'undo'   => '' !== (string) get_post_meta( OPRO_Fixer::front_id(), '_elementor_data', true ),
					'tab'    => 'seo',
				);
			case 'meta_desc':
				$d = OPRO_Fixer::desc_candidate();
				if ( '' === $d ) {
					return null;
				}
				return array(
					'key'    => 'auto_desc',
					'group'  => 'seo',
					'risk'   => 'fail' === $c['status'] ? 'bajo' : 'medio',
					'title'  => 'fail' === $c['status'] ? __( 'Escribir la descripción de la home para Google', 'optimizador-pro' ) : __( 'Mejorar la descripción de la home para Google', 'optimizador-pro' ),
					/* translators: %s: text */
					'detail' => sprintf( __( 'Es el texto que aparece debajo del título en Google. Se escribe esta (la podés cambiar después): "%s"', 'optimizador-pro' ), $d ),
					'fix'    => 'desc_fix',
					'arg'    => $d,
					'tab'    => 'seo',
				);
			case 'placeholders':
				if ( OPRO_Settings::on( 'hide_placeholders' ) ) {
					return null;
				}
				return array(
					'key'    => 'opt_hide_placeholders',
					'group'  => 'rendimiento',
					'title'  => __( 'Ocultar las imágenes de relleno', 'optimizador-pro' ),
					'detail' => $c['detail'] . ' ' . __( 'Se ocultan de la página publicada hasta que cargues las reales (en Elementor siguen estando, para que las reemplaces).', 'optimizador-pro' ),
					'fix'    => 'enable',
					'arg'    => 'hide_placeholders',
					'tab'    => 'optimizaciones',
				);
			case 'ssl':
				if ( ! OPRO_Fixer::ssl_ready() ) {
					return null; // Sin certificado: va al hosting.
				}
				return array(
					'key'    => 'auto_ssl',
					'group'  => 'seguridad',
					'risk'   => 'medio',
					'title'  => __( 'Pasar el sitio a https (candado seguro)', 'optimizador-pro' ),
					'detail' => __( 'El certificado ya está activo en el hosting. Se cambian las direcciones del sitio a https, se corrigen los enlaces del contenido y las visitas por http se redirigen. Antes se hace una copia de la base de datos. Después vas a tener que volver a ingresar al panel.', 'optimizador-pro' ),
					'fix'    => 'ssl_fix',
					'undo'   => false,
					'backup' => true,
					'tab'    => 'seguridad',
				);
			case 'sec_integrity':
				$chk = OPRO_Security::get( 'integrity-core', null );
				if ( ! is_array( $chk ) || ( empty( $chk['modified'] ) && empty( $chk['missing'] ) ) ) {
					return null;
				}
				return array(
					'key'    => 'auto_core',
					'group'  => 'seguridad',
					'risk'   => 'medio',
					'title'  => __( 'Reparar los archivos de WordPress modificados', 'optimizador-pro' ),
					/* translators: %d: files */
					'detail' => sprintf( __( '%d archivos del núcleo no coinciden con los originales (puede ser un hackeo o una edición vieja). Se reemplazan por los originales de WordPress, con copia de cada uno. Tu contenido, plugins y tema no se tocan.', 'optimizador-pro' ), count( (array) $chk['modified'] ) + count( (array) $chk['missing'] ) ),
					'fix'    => 'core_repair',
					'tab'    => 'seguridad',
				);
			case 'page_cache':
				if ( 'fail' !== $c['status'] || OPRO_Cache::own_enabled() || OPRO_Cache::active() ) {
					return null;
				}
				return array(
					'key'    => 'auto_cache',
					'group'  => 'rendimiento',
					'risk'   => 'medio',
					'title'  => __( 'Activar la caché de página', 'optimizador-pro' ),
					'detail' => __( 'El sitio arma cada página desde cero en cada visita. La caché del plugin guarda las páginas listas y las entrega mucho más rápido. Se apaga cuando quieras en la pestaña Caché.', 'optimizador-pro' ),
					'fix'    => 'pagecache_on',
					'undo'   => false,
					'tab'    => 'cache',
				);
		}
		return null;
	}

	/* =====================================================================
	 * Aprobar / ignorar
	 * ================================================================== */

	/**
	 * Ignora (o deja de ignorar) una propuesta.
	 *
	 * @param string $key Clave.
	 * @param bool   $on  Ignorar.
	 * @return true|WP_Error
	 */
	public static function ignore( $key, $on = true ) {
		$s = self::state();
		if ( $on ) {
			if ( ! isset( $s['items'][ $key ] ) ) {
				return new WP_Error( 'opro_pilot', __( 'Esa propuesta ya no está.', 'optimizador-pro' ) );
			}
			$s['ignored'][ $key ] = time();
		} else {
			unset( $s['ignored'][ $key ] );
		}
		self::save( $s );
		return true;
	}

	/**
	 * Aplica una propuesta aprobada: revisa la home antes y después y deshace si se rompe algo.
	 *
	 * @param string $key Clave.
	 * @return array|WP_Error [ ok, msg, rolled_back, problems ]
	 */
	public static function apply( $key ) {
		$s = self::state();
		if ( ! isset( $s['items'][ $key ] ) ) {
			return new WP_Error( 'opro_pilot', __( 'Esa propuesta ya no está (puede que ya se haya resuelto). Volvé a revisar.', 'optimizador-pro' ) );
		}
		$it = $s['items'][ $key ];
		if ( '' === $it['fix'] ) {
			return new WP_Error( 'opro_pilot', __( 'Esto se hace a mano: seguí las indicaciones.', 'optimizador-pro' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$notes = array();
		if ( $it['backup'] ) {
			$b = self::quick_db_backup();
			if ( is_wp_error( $b ) ) {
				return $b;
			}
			$notes[] = __( 'Copia de la base de datos hecha antes del cambio.', 'optimizador-pro' );
		}
		$before = self::snapshot();
		$ids0   = wp_list_pluck( OPRO_Changes::all(), 'id' );
		$r      = self::run_fix( $it );
		if ( is_wp_error( $r ) ) {
			$t = OPRO_Fixer::ticket_for_error( $r );
			if ( $t ) {
				// No se pudo por permisos: el mensaje para el hosting queda listo.
				return array(
					'ok'          => false,
					'msg'         => $r->get_error_message() . ' ' . __( 'Esto lo tiene que resolver el hosting: abajo está el mensaje listo para mandarles.', 'optimizador-pro' ),
					'rolled_back' => false,
					'problems'    => array(),
					'ticket'      => $t,
				);
			}
			return $r;
		}
		$new_ids = array_values( array_diff( wp_list_pluck( OPRO_Changes::all(), 'id' ), $ids0 ) );
		self::purge();
		delete_transient( 'opro_home_html' );
		$after    = self::snapshot();
		$problems = self::compare( $before, $after );
		$rolled   = false;
		if ( ! $after ) {
			$notes[] = __( 'No se pudo revisar la home después del cambio (el hosting bloquea que el sitio se pida a sí mismo): mirala en una ventana de incógnito.', 'optimizador-pro' );
		}
		$undo_fail = false;
		if ( $problems && $it['undo'] && $new_ids ) {
			foreach ( $new_ids as $cid ) { // Del más nuevo al más viejo.
				$u = OPRO_Changes::undo( $cid );
				if ( is_wp_error( $u ) ) {
					$undo_fail = true; // v2.7: antes se decía "se deshizo solo" aunque no se hubiera podido.
				} else {
					$rolled = true;
				}
			}
			self::purge();
		}
		if ( $undo_fail ) {
			$notes[] = __( 'Atención: una parte del cambio no se pudo deshacer sola; revisalo en Arreglos automáticos → Historial.', 'optimizador-pro' );
		}
		$msg = is_array( $r ) && ! empty( $r['changed'] ) ? implode( ' · ', array_map( 'wp_strip_all_tags', (array) $r['changed'] ) ) : ( is_string( $r ) && '' !== $r ? $r : __( 'Aplicado.', 'optimizador-pro' ) );
		if ( $rolled ) {
			$msg = __( 'Se aplicó, pero la home mostró un problema nuevo y se deshizo solo:', 'optimizador-pro' ) . ' ' . implode( ' ', $problems );
		} elseif ( $problems ) {
			$msg .= ' ' . __( 'Atención: después del cambio la revisión de la home marcó:', 'optimizador-pro' ) . ' ' . implode( ' ', $problems );
		}
		if ( $notes ) {
			$msg = rtrim( $msg ) . ( preg_match( '/[.!?:]$/u', rtrim( $msg ) ) ? ' ' : '. ' ) . implode( ' ', $notes );
		}
		$s = self::state();
		unset( $s['items'][ $key ], $s['ignored'][ $key ] );
		array_unshift(
			$s['done'],
			array(
				'time'   => time(),
				'title'  => $it['title'],
				'msg'    => $msg,
				'rolled' => $rolled,
				'user'   => get_current_user_id(),
			)
		);
		$s['done'] = array_slice( $s['done'], 0, 30 );
		self::save( $s );
		return array(
			'ok'          => ! $rolled && ! $problems,
			'msg'         => $msg,
			'rolled_back' => $rolled,
			'problems'    => $problems,
		);
	}

	/**
	 * Foto de la home para comparar antes y después.
	 *
	 * @return array|null
	 */
	private static function snapshot() {
		$h = OPRO_Assist::fetch_home();
		if ( ! $h['ok'] ) {
			return null;
		}
		return array(
			'code'  => (int) $h['code'],
			'fatal' => $h['code'] >= 500 || false !== stripos( $h['html'], 'There has been a critical error' ) || false !== stripos( $h['html'], 'Ha habido un error crítico' ) || (bool) preg_match( '/<b>(Fatal|Parse) error<\/b>/i', $h['html'] ),
			'end'   => false !== stripos( $h['html'], '</html>' ),
			'fp'    => OPRO_Assist::fingerprint( $h['html'] ),
		);
	}

	/**
	 * Problemas nuevos entre dos fotos.
	 *
	 * @param array|null $a Antes.
	 * @param array|null $b Después.
	 * @return array
	 */
	private static function compare( $a, $b ) {
		if ( ! $b ) {
			return array();
		}
		$p = array();
		if ( $b['fatal'] && ( ! $a || ! $a['fatal'] ) ) {
			/* translators: %d: code */
			$p[] = sprintf( __( 'La home da error (%d).', 'optimizador-pro' ), $b['code'] );
			return $p;
		}
		if ( ! $a ) {
			return $p;
		}
		if ( $a['end'] && ! $b['end'] ) {
			$p[] = __( 'La home se corta antes de terminar.', 'optimizador-pro' );
		}
		$fa = $a['fp'];
		$fb = $b['fp'];
		$guard = get_option( 'opro_trk_guard' );
		$in_gtm = is_array( $guard ) ? (array) $guard['ga_in_gtm'] : array();
		foreach ( array_diff( $fa['ga4'], $fb['ga4'] ) as $id ) {
			if ( in_array( $id, $in_gtm, true ) && $fb['gtm'] ) {
				continue; // Ya no está escrito en la página, pero se sigue cargando desde Tag Manager.
			}
			/* translators: %s: id */
			$p[] = sprintf( __( 'Google Analytics %s dejó de cargar.', 'optimizador-pro' ), $id );
		}
		foreach ( array_diff( $fa['gtm'], $fb['gtm'] ) as $id ) {
			/* translators: %s: id */
			$p[] = sprintf( __( 'Tag Manager %s dejó de cargar.', 'optimizador-pro' ), $id );
		}
		foreach ( array_diff( $fb['broken'], $fa['broken'] ) as $x ) {
			/* translators: %s: resource */
			$p[] = sprintf( __( 'Recurso nuevo que da error: %s.', 'optimizador-pro' ), $x );
		}
		foreach ( array_diff( $fb['css'], $fa['css'] ) as $x ) {
			/* translators: %s: rule */
			$p[] = sprintf( __( 'CSS nuevo que puede romper menús y popups: %s.', 'optimizador-pro' ), $x );
		}
		foreach ( array_diff( $fb['dup'], $fa['dup'] ) as $x ) {
			/* translators: %s: library */
			$p[] = sprintf( __( 'Librería que ahora se carga dos veces: %s.', 'optimizador-pro' ), $x );
		}
		foreach ( array_diff( $fb['tpl'], $fa['tpl'] ) as $x ) {
			/* translators: %s: text */
			$p[] = sprintf( __( 'Texto de plantilla nuevo visible: "%s".', 'optimizador-pro' ), $x );
		}
		return array_values( array_unique( $p ) );
	}

	/**
	 * Ejecuta el arreglo con las funciones existentes.
	 *
	 * @param array $it Ítem.
	 * @return mixed
	 */
	private static function run_fix( $it ) {
		$a = $it['arg'];
		// v2.7: lo que toca archivos del núcleo, el firewall o la seguridad pide los mismos permisos que la pestaña Seguridad.
		if ( in_array( $it['fix'], array( 'core_repair', 'fw_log', 'plugin_update', 'monitor_on', 'bl_on' ), true ) && ! wp_doing_cron() && ! OPRO_Admin::can_security() ) {
			return new WP_Error( 'opro', __( 'Hace falta poder instalar plugins (o ser administrador de la red) para este arreglo.', 'optimizador-pro' ) );
		}
		switch ( $it['fix'] ) {
			case 'migrate':
				$r = OPRO_Assist::migrate_snippet( $a );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				/* translators: %s: list */
				$m = ! empty( $r['filled'] ) ? sprintf( __( 'Datos copiados a "Datos de la empresa": %s. Código desactivado.', 'optimizador-pro' ), implode( ', ', (array) $r['filled'] ) ) : __( 'Código desactivado (los datos de la empresa ya estaban completos).', 'optimizador-pro' );
				if ( ! empty( $r['kept'] ) ) {
					/* translators: %s: list */
					$m .= ' ' . sprintf( __( 'Se conservan y se siguen publicando: %s.', 'optimizador-pro' ), implode( ', ', (array) $r['kept'] ) );
				}
				return array( 'changed' => array( $m ) );
			case 'off':
				$sn = OPRO_Snippets::get( $a );
				if ( ! $sn || ! $sn['active'] ) {
					return new WP_Error( 'opro_pilot', __( 'Ese código ya estaba desactivado.', 'optimizador-pro' ) );
				}
				$r = OPRO_Snippets::set_active( $a, false );
				/* translators: %s: snippet */
				return is_wp_error( $r ) ? $r : array( 'changed' => array( sprintf( __( 'Código "%s" desactivado', 'optimizador-pro' ), $sn['title'] ) ) );
			case 'fixcss':
				return OPRO_Assist::fix_css_snippet( $a );
			case 'noindex':
				$r = OPRO_Assist::noindex( absint( $a ) );
				/* translators: %s: page */
				return is_wp_error( $r ) ? $r : array( 'changed' => array( sprintf( __( 'Marcada "No indexar": %s', 'optimizador-pro' ), get_the_title( absint( $a ) ) ) ) );
			case 'alt':
				$r = OPRO_Assist::fill_alt();
				/* translators: %d: n */
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				/* translators: %d: n */
				$m = sprintf( __( 'Textos alternativos completados: %d.', 'optimizador-pro' ), (int) $r['done'] );
				if ( ! empty( $r['skipped'] ) ) {
					/* translators: %d: n */
					$m .= ' ' . sprintf( __( 'Quedan %d con nombres de archivo que no dicen nada: completalos a mano en Medios.', 'optimizador-pro' ), (int) $r['skipped'] );
				}
				return array( 'changed' => array( $m ) );
			case 'sitemap_fix':
				$p = explode( ':', $a );
				return OPRO_Assist::sitemap_fix( $p[0], isset( $p[1] ) ? absint( $p[1] ) : 0 );
			case 'url_fix':
				delete_transient( 'opro_foreign_urls' );
				OPRO_Assist::foreign_urls();
				return OPRO_Assist::url_fix( $a );
			case 'login_on':
				$old = OPRO_Changes::snapshot_option( OPRO_Login::OPTION );
				$c   = OPRO_Login::config();
				$c['limit']     = true;
				$c['per_user']  = true;
				$c['bad_users'] = true;
				// Quien lo aprueba nunca queda afuera: su IP va a la lista blanca (si es pública).
				$me = OPRO_Activity::ip();
				if ( wp_doing_ajax() && filter_var( $me, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) && false === strpos( (string) $c['whitelist'], $me ) ) {
					$c['whitelist'] = trim( $c['whitelist'] . "\n" . $me );
				}
				update_option( OPRO_Login::OPTION, $c, true );
				OPRO_Changes::record(
					__( 'Límite de intentos de ingreso activado', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => OPRO_Login::OPTION,
							'old'    => $old,
							'new'    => OPRO_Changes::snapshot_option( OPRO_Login::OPTION ),
						),
					)
				);
				return array( 'changed' => array( __( 'Listo: el ingreso ya tiene límite de intentos. Lo podés ajustar en Seguridad → Protección del ingreso.', 'optimizador-pro' ) ) );
			case 'enable':
				$r = OPRO_Admin::enable_fix( $a );
				$tg = OPRO_Settings::toggles();
				/* translators: %s: optimization */
				return is_wp_error( $r ) ? $r : array( 'changed' => array( $r ? $r : sprintf( __( 'Activado: %s', 'optimizador-pro' ), $tg[ $a ]['label'] ) ) );
			case 'trk_dedupe':
				$r = OPRO_Admin_Measure::op( 'trk_dedupe', '' );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				$extra = array();
				if ( OPRO_Settings::on( 'gtm' ) && 'delay' === OPRO_Settings::get( 'gtm_mode' ) ) {
					// Retrasado, Google no "ve" la etiqueta al revisar el sitio y las visitas muy cortas no se cuentan.
					$all  = OPRO_Settings::all();
					$prev = $all;
					$all['gtm_mode'] = 'normal';
					OPRO_Settings::save( $all );
					OPRO_Changes::record(
						__( 'Tag Manager pasa a carga normal (medición completa)', 'optimizador-pro' ),
						'options',
						array(
							array(
								'option' => OPRO_Settings::OPTION,
								'old'    => $prev,
								'new'    => get_option( OPRO_Settings::OPTION ),
							),
						)
					);
					$extra[] = __( 'Tag Manager pasó a carga normal, así Google lo detecta al revisar el sitio y cuenta también las visitas cortas.', 'optimizador-pro' );
				}
				return array( 'changed' => array_merge( (array) $r['changed'], $extra, array( __( 'Para comprobarlo: abrí el sitio en una ventana de incógnito y mirá Analytics → Informes → Tiempo real (aparece en 1 o 2 minutos). El aviso "no se reciben datos" de Analytics puede tardar hasta 48 horas en irse.', 'optimizador-pro' ) ) ) );
			case 'sk_off':
				return OPRO_Admin_Measure::op( $it['fix'], '' );
			case 'headers_on':
			case 'headers_php_on':
				return OPRO_Admin_Protect::op( $it['fix'], '' );
			case 'fw_log':
				$old = OPRO_Changes::snapshot_option( OPRO_Firewall::OPTION );
				OPRO_Firewall::save( array( 'mode' => 'log' ) );
				OPRO_Changes::record(
					__( 'Firewall encendido en modo "solo registrar"', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => OPRO_Firewall::OPTION,
							'old'    => $old,
							'new'    => get_option( OPRO_Firewall::OPTION ),
						),
					)
				);
				return array( 'changed' => array( __( 'Firewall en modo "solo registrar": anota los ataques sin bloquear.', 'optimizador-pro' ) ) );
			case 'keep_extra':
				$sn = OPRO_Snippets::get( $a );
				if ( ! $sn ) {
					return new WP_Error( 'opro_pilot', __( 'Código no encontrado.', 'optimizador-pro' ) );
				}
				$an = OPRO_Schema_Extra::analyze( $sn['code'] );
				if ( $an['org_extra'] || $an['nodes'] ) {
					$all = OPRO_Settings::all();
					if ( empty( $all['opt']['schema'] ) ) {
						OPRO_Admin::enable_fix( 'schema' );
					}
				}
				$kept = OPRO_Schema_Extra::keep( $an, $sn['title'] );
				if ( class_exists( 'OPRO_Cache' ) ) {
					OPRO_Cache::purge_all();
				}
				/* translators: %s: list */
				return array( 'changed' => array( sprintf( __( 'Se vuelve a publicar: %s.', 'optimizador-pro' ), implode( ', ', $kept ) ) ) );
			case 'ai_alt':
				$r = OPRO_AI::fill_alts( 115 );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				/* translators: 1: done, 2: left */
				$m = sprintf( __( 'Textos alternativos escritos: %1$d. Quedan: %2$d.', 'optimizador-pro' ), $r['done'], $r['left'] );
				if ( $r['sample'] ) {
					/* translators: %s: examples */
					$m .= ' ' . sprintf( __( 'Ejemplos: %s.', 'optimizador-pro' ), '"' . implode( '", "', $r['sample'] ) . '"' );
				}
				if ( $r['left'] ) {
					$m .= ' ' . __( 'Tocá "Revisar ahora" y aprobá de nuevo para seguir con la próxima tanda.', 'optimizador-pro' );
				}
				return array( 'changed' => array( $m ) );
			case 'h1_fix':
				return OPRO_Fixer::h1_fix();
			case 'desc_fix':
				return OPRO_Fixer::desc_fix( (string) $a );
			case 'ssl_fix':
				return OPRO_Fixer::ssl_fix();
			case 'core_repair':
				return OPRO_Fixer::core_repair();
			case 'pagecache_on':
				if ( ! OPRO_Admin::can_files() ) {
					return new WP_Error( 'opro', __( 'Activar la caché modifica archivos del sitio: hace falta ese permiso (en multisitio, de superadministrador).', 'optimizador-pro' ) );
				}
				$r = OPRO_PageCache::enable();
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'Caché de página activada.', 'optimizador-pro' ) ) );
			case 'monitor_on':
				$old = OPRO_Changes::snapshot_option( OPRO_Monitor::OPTION );
				OPRO_Monitor::save_config( array( 'enabled' => true ) );
				$b = OPRO_Monitor::baseline();
				OPRO_Changes::record(
					__( 'Monitor de archivos encendido', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => OPRO_Monitor::OPTION,
							'old'    => $old,
							'new'    => get_option( OPRO_Monitor::OPTION ),
						),
					)
				);
				/* translators: %d: files */
				return array( 'changed' => array( sprintf( __( 'Monitor encendido: foto de %d archivos guardada. Revisa cada 6 horas.', 'optimizador-pro' ), (int) $b['files'] ) ) );
			case 'alerts_on':
				$old = OPRO_Changes::snapshot_option( OPRO_Alerts::OPTION );
				OPRO_Alerts::set( true );
				OPRO_Changes::record(
					__( 'Avisos inmediatos encendidos', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => OPRO_Alerts::OPTION,
							'old'    => $old,
							'new'    => get_option( OPRO_Alerts::OPTION ),
						),
					)
				);
				return array( 'changed' => array( __( 'Avisos inmediatos encendidos.', 'optimizador-pro' ) ) );
			case 'bl_on':
				$old = OPRO_Changes::snapshot_option( OPRO_Shield::ON_OPTION );
				$r   = OPRO_Shield::bl_set( true );
				OPRO_Changes::record(
					__( 'Listas negras públicas activadas', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => OPRO_Shield::ON_OPTION,
							'old'    => $old,
							'new'    => 1,
						),
					)
				);
				/* translators: %d: n */
				return is_wp_error( $r ) ? array( 'changed' => array( __( 'Activadas. La descarga falló ahora; se reintenta mañana.', 'optimizador-pro' ) ) ) : array( 'changed' => array( sprintf( __( 'Listas negras activas: %d redes bloqueadas.', 'optimizador-pro' ), $r['n'] ) ) );
			case 'door':
				return OPRO_Mailguard::close_door( $a );
			case 'mailguard':
				$old = OPRO_Changes::snapshot_option( OPRO_Mailguard::OPTION );
				update_option( OPRO_Mailguard::OPTION, array_merge( OPRO_Mailguard::config(), array( 'on' => 1, 'hold' => 1 ) ), true );
				OPRO_Changes::record(
					__( 'Guardián de correos encendido', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => OPRO_Mailguard::OPTION,
							'old'    => $old,
							'new'    => get_option( OPRO_Mailguard::OPTION ),
						),
					)
				);
				return array( 'changed' => array( __( 'Guardián de correos activo.', 'optimizador-pro' ) ) );
			case 'spam_log':
				$old = OPRO_Changes::snapshot_option( OPRO_Antispam::OPTION );
				OPRO_Antispam::save( array( 'mode' => 'log' ) );
				OPRO_Changes::record(
					__( 'Antispam encendido en modo "solo registrar"', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => OPRO_Antispam::OPTION,
							'old'    => $old,
							'new'    => get_option( OPRO_Antispam::OPTION ),
						),
					)
				);
				return array( 'changed' => array( __( 'Antispam en "solo registrar": anota lo que frenaría sin bloquear.', 'optimizador-pro' ) ) );
			case 'plugin_update':
				return self::update_plugin( $a );
			case 'dbclean':
				return self::db_clean();
		}
		return new WP_Error( 'opro_pilot', __( 'Arreglo desconocido.', 'optimizador-pro' ) );
	}

	/**
	 * Actualiza un plugin y lo deja activo si lo estaba.
	 *
	 * @param string $file Plugin.
	 * @return array|WP_Error
	 */
	private static function update_plugin( $file ) {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return new WP_Error( 'opro_pilot', __( 'Tu usuario no puede actualizar plugins.', 'optimizador-pro' ) );
		}
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			return new WP_Error( 'opro_pilot', __( 'DISALLOW_FILE_MODS está activo: actualizalo desde el hosting.', 'optimizador-pro' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		$was  = is_plugin_active( $file );
		$up   = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
		$res  = $up->bulk_upgrade( array( $file ) );
		$one  = is_array( $res ) && isset( $res[ $file ] ) ? $res[ $file ] : $res;
		if ( is_wp_error( $one ) ) {
			return $one;
		}
		if ( ! $one ) {
			return new WP_Error( 'opro_pilot', __( 'WordPress no pudo actualizarlo (permisos de archivos o el paquete no se descargó). Probá desde Plugins → Actualizar.', 'optimizador-pro' ) );
		}
		wp_clean_plugins_cache();
		if ( $was && ! is_plugin_active( $file ) ) {
			activate_plugin( $file, '', false, true );
		}
		$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );
		OPRO_Changes::record(
			/* translators: 1: plugin, 2: version */
			sprintf( __( 'Plugin actualizado: %1$s %2$s', 'optimizador-pro' ), $data['Name'], $data['Version'] ),
			'note',
			array(),
			array( $data['Name'] )
		);
		if ( class_exists( 'OPRO_Guard' ) ) {
			$v = OPRO_Guard::vulns();
			if ( $v ) {
				$slug       = dirname( $file );
				$v['items'] = array_values(
					array_filter(
						$v['items'],
						function ( $x ) use ( $slug ) {
							return $x['slug'] !== $slug;
						}
					)
				);
				update_option( OPRO_Guard::VULNS, $v, false );
			}
		}
		/* translators: 1: plugin, 2: version */
		return array( 'changed' => array( sprintf( __( '%1$s actualizado a %2$s', 'optimizador-pro' ), $data['Name'], $data['Version'] ) ) );
	}

	/**
	 * Limpia transients vencidos y revisiones viejas (deja las 3 más nuevas por entrada).
	 *
	 * @return array
	 */
	private static function db_clean() {
		global $wpdb;
		$t0 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( function_exists( 'delete_expired_transients' ) ) {
			delete_expired_transients( true );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_modified_gmt < %s ORDER BY post_parent, post_modified_gmt DESC LIMIT 2000", gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$n    = 0;
		foreach ( (array) $rows as $r ) {
			// Se conservan las 3 revisiones más nuevas de cada entrada (aunque sean viejas).
			$newer = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d AND ID > %d", $r->post_parent, $r->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $newer < 3 ) {
				continue;
			}
			if ( wp_delete_post_revision( (int) $r->ID ) ) {
				$n++;
			}
		}
		OPRO_Changes::record( __( 'Base de datos limpiada (transients vencidos y revisiones viejas)', 'optimizador-pro' ), 'note', array(), array() );
		/* translators: 1: transients, 2: revisions */
		return array( 'changed' => array( sprintf( __( 'Borrados %1$d datos temporales vencidos y %2$d revisiones viejas.', 'optimizador-pro' ), $t0, $n ) ) );
	}

	/**
	 * Copia rápida de la base de datos (hasta ~70 segundos).
	 *
	 * @return true|WP_Error
	 */
	public static function quick_db_backup() {
		if ( OPRO_Backup::job() ) {
			return new WP_Error( 'opro_pilot', __( 'Hay una copia de seguridad en curso: esperá a que termine y volvé a aprobar.', 'optimizador-pro' ) );
		}
		$r = OPRO_Backup::start( 'db', 'pilot' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$until = microtime( true ) + 70;
		while ( microtime( true ) < $until ) {
			$r = OPRO_Backup::step();
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			if ( ! empty( $r['finished'] ) ) {
				return true;
			}
			if ( get_transient( 'opro_backup_lock' ) ) {
				sleep( 2 ); // Otro proceso está avanzando la copia.
			}
		}
		return new WP_Error( 'opro_pilot', __( 'La copia de la base de datos sigue en curso (es grande). No se cambió nada: aprobá de nuevo en unos minutos.', 'optimizador-pro' ) );
	}

	/**
	 * Vacía cachés después de un cambio.
	 */
	private static function purge() {
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
	}

	/* =====================================================================
	 * Correo
	 * ================================================================== */

	/**
	 * Aviso por correo con lo nuevo.
	 *
	 * @param array $items Ítems nuevos.
	 * @return bool
	 */
	public static function email( $items, $done = array() ) {
		$url   = add_query_arg( array( 'page' => 'optimizador-pro', 'tab' => 'piloto' ), admin_url( 'admin.php' ) );
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$fix   = 0;
		$lines = array();
		foreach ( $items as $it ) {
			$fix    += '' !== $it['fix'] ? 1 : 0;
			$lines[] = '• ' . $it['title'] . ( '' !== $it['fix'] ? '' : ' ' . __( '(a mano)', 'optimizador-pro' ) );
		}
		/* translators: 1: n, 2: site */
		$subject = sprintf( _n( '[%2$s] El Piloto automático encontró %1$d cosa para revisar', '[%2$s] El Piloto automático encontró %1$d cosas para revisar', count( $items ), 'optimizador-pro' ), count( $items ), $host );
		$body    = '';
		if ( $done ) {
			$body .= __( 'Esta noche se aplicaron solos estos arreglos sin riesgo (podés deshacerlos en Arreglos automáticos → Historial):', 'optimizador-pro' ) . "\n";
			foreach ( $done as $d ) {
				$body .= ( $d['rolled'] ? '↺ ' : ( $d['ok'] ? '✓ ' : '! ' ) ) . $d['title'] . ( $d['ok'] ? '' : ' — ' . $d['msg'] ) . "\n";
			}
			$body .= "\n";
			if ( ! $items ) {
				/* translators: %s: site */
				$subject = sprintf( __( '[%s] El Piloto automático aplicó arreglos sin riesgo', 'optimizador-pro' ), $host );
			}
		}
		$body   .= $items ? __( 'Optimizador Pro revisó el sitio y encontró esto:', 'optimizador-pro' ) . "\n\n" . implode( "\n", $lines ) . "\n\n" : '';
		/* translators: %d: n */
		$body .= $fix ? sprintf( __( '%d se pueden arreglar con un clic: entrá y tocá "Arreglar todo" o aprobá de a una.', 'optimizador-pro' ), $fix ) . "\n\n" : '';
		$body .= $url . "\n";
		return wp_mail( get_option( 'admin_email' ), $subject, $body );
	}
}
