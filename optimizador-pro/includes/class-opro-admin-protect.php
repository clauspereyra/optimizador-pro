<?php
/**
 * Pestaña Protección: firewall, encabezados, vulnerabilidades, phishing, correo y DNS, copias de seguridad.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pantalla y acciones de la pestaña Protección.
 */
class OPRO_Admin_Protect {

	/**
	 * Botón de acción (lo maneja el JS genérico del Asistente).
	 *
	 * @param string $op      Acción.
	 * @param string $label   Texto.
	 * @param string $id      Dato.
	 * @param string $confirm Confirmación.
	 * @param bool   $primary Principal.
	 * @return string
	 */
	private static function btn( $op, $label, $id = '', $confirm = '', $primary = false ) {
		return '<button type="button" class="button button-small ' . ( $primary ? 'button-primary ' : '' ) . 'opro-as-op" data-op="' . esc_attr( $op ) . '" data-id="' . esc_attr( $id ) . '"' . ( $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * Fecha legible.
	 *
	 * @param int $t Tiempo.
	 * @return string
	 */
	private static function dt( $t ) {
		return wp_date( 'd/m/Y H:i', (int) $t );
	}

	/**
	 * Estado en forma de punto de color.
	 *
	 * @param string $st ok|warn|fail|info.
	 * @return string
	 */
	private static function dot( $st ) {
		$c = array(
			'ok'   => 'badge-ok',
			'warn' => 'badge-warn',
			'fail' => 'badge-fail',
			'info' => 'badge-info',
		);
		$t = array(
			'ok'   => '✓',
			'warn' => '!',
			'fail' => '✕',
			'info' => 'i',
		);
		return '<span class="opro-badge ' . esc_attr( isset( $c[ $st ] ) ? $c[ $st ] : 'badge-info' ) . '">' . esc_html( isset( $t[ $st ] ) ? $t[ $st ] : 'i' ) . '</span>';
	}

	/* =====================================================================
	 * Pantalla
	 * ================================================================== */

	/**
	 * Pestaña completa.
	 */
	public static function render() {
		$fw   = OPRO_Firewall::config();
		$as   = OPRO_Antispam::config();
		$ast  = OPRO_Antispam::totals( 30 );
		$asf  = OPRO_Antispam::form_plugins();
		$mgt  = OPRO_Mailguard::totals( 30 );
		$bk   = OPRO_Backup::config();
		$vu   = OPRO_Guard::vulns();
		$hs   = OPRO_Hardening::status();
		$hdr  = isset( $hs['headers'] ) && in_array( $hs['headers']['status'], array( 'plugin', 'existing' ), true ) || $fw['headers_php'];
		$last = get_option( 'opro_backup_last' );
		$dom  = get_option( 'opro_domain_check' );
		$nv   = 0;
		foreach ( (array) ( $vu['items'] ?? array() ) as $it ) {
			$nv += count( $it['vulns'] );
		}

		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Protección', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Firewall contra inyección SQL y XSS, límite de pedidos contra bots y ataques chicos, antispam para formularios y comentarios, encabezados de seguridad, avisos de vulnerabilidades, detección de phishing, vigilancia del correo y del DNS, y copias de seguridad.', 'optimizador-pro' ) . '</p></div></div>';
		echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';

		// Resumen.
		$modes = array(
			'off'   => __( 'apagado', 'optimizador-pro' ),
			'log'   => __( 'solo registra', 'optimizador-pro' ),
			'block' => __( 'bloqueando', 'optimizador-pro' ),
		);
		$rows  = array(
			array( 'block' === $fw['mode'] ? 'ok' : ( 'log' === $fw['mode'] ? 'warn' : 'fail' ), __( 'Firewall', 'optimizador-pro' ), $modes[ $fw['mode'] ], '#opro-pr-fw' ),
			array( $fw['rate'] ? 'ok' : 'warn', __( 'Límite de pedidos', 'optimizador-pro' ), $fw['rate'] ? __( 'activo', 'optimizador-pro' ) : __( 'apagado', 'optimizador-pro' ), '#opro-pr-fw' ),
			array( 'block' === $as['mode'] ? 'ok' : ( 'log' === $as['mode'] ? 'warn' : ( $asf ? 'fail' : 'info' ) ), __( 'Antispam', 'optimizador-pro' ), $modes[ $as['mode'] ] . ( $ast['spam'] ? ' · ' . sprintf( /* translators: %d: n */ __( '%d envíos frenados en 30 días', 'optimizador-pro' ), $ast['spam'] ) : '' ), '#opro-pr-spam' ),
			array( OPRO_Mailguard::active() ? 'ok' : 'warn', __( 'Guardián de correos', 'optimizador-pro' ), OPRO_Mailguard::active() ? sprintf( /* translators: 1: sent, 2: held */ __( '%1$d enviados · %2$d retenidos por spam (30 días)', 'optimizador-pro' ), $mgt['sent'], $mgt['held'] ) : __( 'apagado', 'optimizador-pro' ), '#opro-pr-mail' ),
			array( $hdr ? 'ok' : 'warn', __( 'Encabezados de seguridad', 'optimizador-pro' ), $hdr ? __( 'activos', 'optimizador-pro' ) : __( 'faltan', 'optimizador-pro' ), '#opro-pr-headers' ),
			array( ! $vu || ( ! $nv && $vu['errors'] >= $vu['total'] ) ? 'info' : ( $nv ? 'fail' : 'ok' ), __( 'Vulnerabilidades conocidas', 'optimizador-pro' ), ! $vu ? __( 'sin revisar', 'optimizador-pro' ) : ( $nv ? (string) $nv : ( $vu['errors'] >= $vu['total'] ? __( 'no se pudo consultar', 'optimizador-pro' ) : __( 'ninguna', 'optimizador-pro' ) ) ), '#opro-pr-vuln' ),
			array( is_array( $dom ) && isset( $dom['items']['dmarc'] ) ? $dom['items']['dmarc'][0] : 'info', __( 'Correo (SPF, DKIM, DMARC)', 'optimizador-pro' ), is_array( $dom ) ? __( 'revisado', 'optimizador-pro' ) : __( 'sin revisar', 'optimizador-pro' ), '#opro-pr-domain' ),
			array( is_array( $last ) && $last['ok'] ? 'ok' : ( is_array( $last ) ? 'fail' : 'warn' ), __( 'Copias de seguridad', 'optimizador-pro' ), is_array( $last ) ? self::dt( $last['time'] ) . ( $last['ok'] ? '' : ' (' . __( 'falló', 'optimizador-pro' ) . ')' ) : __( 'ninguna todavía', 'optimizador-pro' ), '#opro-pr-backup' ),
		);
		echo '<div class="opro-card"><table class="opro-suggest"><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td style="width:32px">' . self::dot( $r[0] ) . '</td><td><a href="' . esc_attr( $r[3] ) . '">' . esc_html( $r[1] ) . '</a></td><td>' . esc_html( $r[2] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table>';
		echo '<p class="opro-muted">' . esc_html__( 'Lo que un plugin no puede frenar: los ataques DDoS grandes (saturan el servidor antes de que arranque WordPress) se frenan con Cloudflare (alcanza el plan gratis) o con la protección del hosting. El DNS se protege en el registrador del dominio activando DNSSEC y el bloqueo de transferencia, con una contraseña fuerte y 2 pasos en esa cuenta.', 'optimizador-pro' ) . '</p></div>';

		self::render_watch( $fw, $as );
		self::render_firewall( $fw );
		self::render_spam( $as, $ast, $asf );
		self::render_mail();
		self::render_headers( $hs, $fw );
		self::render_vulns( $vu );
		self::render_updates();
		self::render_phishing();
		self::render_domain();
		self::render_remote();
		self::render_backups( $bk );
	}

	/**
	 * Vigilancia: qué está activo, de un vistazo.
	 *
	 * @param array $fw Firewall.
	 * @param array $as Antispam.
	 */
	private static function render_watch( $fw, $as ) {
		$mon   = OPRO_Monitor::config();
		$lg    = OPRO_Login::config();
		$lof   = OPRO_Login::conflicts();
		$lg_on = $lg['limit'] || ! empty( $lof['limit'] ); // v2.13: viene encendido por defecto y acá figuraba apagado.
		$su    = OPRO_Safeup::config();
		$rows  = array(
			array( 'block' === $fw['mode'], __( 'Firewall bloqueando ataques', 'optimizador-pro' ), __( 'Frena inyección SQL, XSS, escáneres y bots.', 'optimizador-pro' ), '#opro-pr-fw', '' ),
			array( OPRO_Monitor::config()['enabled'], __( 'Monitor de archivos', 'optimizador-pro' ), $mon['enabled'] ? sprintf( /* translators: 1: hours, 2: files */ __( 'Revisa cada %1$d horas %2$d archivos y avisa si aparece o cambia código.', 'optimizador-pro' ), (int) $mon['interval'], (int) $mon['files'] ) : __( 'Avisa si aparecen archivos nuevos o se modifica código (lo primero que pasa en un hackeo).', 'optimizador-pro' ), '', 'vg_monitor' ),
			array( OPRO_Alerts::on(), __( 'Avisos inmediatos', 'optimizador-pro' ), __( 'Correo en el momento si se crea un administrador, se instala un plugin o tema, cambia el correo o la dirección del sitio o se edita código desde el panel.', 'optimizador-pro' ), '', OPRO_Alerts::on() ? 'vg_alerts_off' : 'vg_alerts' ),
			array( OPRO_Settings::on( 'watchdog' ), __( 'Vigilante semanal', 'optimizador-pro' ), __( 'Vulnerabilidades de plugins, cambios en el DNS, aviso de Google por sitio peligroso, phishing y problemas nuevos. Escribe solo si encuentra algo.', 'optimizador-pro' ), '', 'vg_watchdog' ),
			array( 'off' !== $as['mode'], __( 'Antispam', 'optimizador-pro' ), __( 'Formularios, comentarios y registros.', 'optimizador-pro' ), '#opro-pr-spam', '' ),
			array( OPRO_Mailguard::active(), __( 'Guardián de correos', 'optimizador-pro' ), __( 'Registra lo que envía el sitio y retiene el spam.', 'optimizador-pro' ), '#opro-pr-mail', '' ),
			array( OPRO_Shield::bl_on(), __( 'Listas negras públicas', 'optimizador-pro' ), __( 'Redes de spammers y delincuentes bloqueadas de entrada.', 'optimizador-pro' ), '', 'sh_bl_on' ),
			array( OPRO_Settings::on( 'self_heal' ), __( 'Autorreparación del diseño', 'optimizador-pro' ), __( 'Cada hora revisa que no falten estilos por la caché y lo arregla solo.', 'optimizador-pro' ), '', 'vg_selfheal' ),
			array( $lg_on, __( 'Protección del ingreso', 'optimizador-pro' ), __( 'Límite de intentos de contraseña.', 'optimizador-pro' ), add_query_arg( array( 'page' => OPRO_Admin::SLUG, 'tab' => 'seguridad' ), admin_url( 'admin.php' ) ), '' ),
			array( $su['auto'], __( 'Actualizaciones automáticas con red', 'optimizador-pro' ), __( 'De noche actualiza plugins y temas de a uno, revisa el sitio y vuelve atrás si algo se rompe.', 'optimizador-pro' ), '', 'su_auto_on' ),
			array( $lg['force_2fa'] || ! empty( $lof['2fa'] ), __( 'Dos pasos obligatorios para administradores', 'optimizador-pro' ), __( 'Con la contraseña sola no alcanza para entrar. Cada administrador tiene 7 días para activarla.', 'optimizador-pro' ), '', 'vg_2fa' ),
			array( $lg['pwned'], __( 'Contraseñas filtradas', 'optimizador-pro' ), __( 'Avisa si alguien del equipo usa una contraseña robada en otro sitio. La contraseña nunca sale del servidor.', 'optimizador-pro' ), '', 'vg_pwned' ),
		);
		$off = 0;
		echo '<div class="opro-card" id="opro-pr-watch"><h2>' . esc_html__( 'Vigilancia', 'optimizador-pro' ) . ' <a class="button button-small" style="float:right" href="' . esc_url( add_query_arg( array( 'page' => OPRO_Admin::SLUG, 'tab' => 'registros' ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Ver todos los registros', 'optimizador-pro' ) . '</a></h2><table class="opro-suggest"><tbody>';
		foreach ( $rows as $r ) {
			$off += $r[0] ? 0 : 1;
			$act  = '';
			if ( $r[4] && ( ! $r[0] || 'vg_alerts_off' === $r[4] ) ) {
				$act = '<button type="button" class="' . ( 'vg_alerts_off' === $r[4] ? 'button-link' : 'button button-small button-primary' ) . ' opro-as-op" data-op="' . esc_attr( $r[4] ) . '">' . esc_html( 'vg_alerts_off' === $r[4] ? __( 'Apagar', 'optimizador-pro' ) : __( 'Activar', 'optimizador-pro' ) ) . '</button>';
			} elseif ( ! $r[0] && $r[3] ) {
				$act = '<a class="button button-small" href="' . esc_url( $r[3] ) . '">' . esc_html__( 'Configurar', 'optimizador-pro' ) . '</a>';
			}
			echo '<tr><td style="width:32px">' . self::dot( $r[0] ? 'ok' : 'warn' ) . '</td><td><strong>' . esc_html( $r[1] ) . '</strong><br><span class="opro-muted">' . esc_html( $r[2] ) . '</span></td><td class="opro-actions">' . $act . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table>';
		if ( $off ) {
			/* translators: %d: n */
			echo '<p>' . esc_html( sprintf( _n( 'Hay %d protección apagada.', 'Hay %d protecciones apagadas.', $off, 'optimizador-pro' ), $off ) ) . ' ' . esc_html__( 'Las que tienen botón se activan con un clic; el resto se configura en su tarjeta.', 'optimizador-pro' ) . '</p>';
		}
		$al = OPRO_Alerts::entries();
		if ( $al ) {
			echo '<details><summary><strong>' . esc_html__( 'Últimos avisos enviados', 'optimizador-pro' ) . '</strong></summary><table class="opro-suggest"><tbody>';
			foreach ( array_slice( $al, 0, 15 ) as $a ) {
				echo '<tr><td class="opro-muted" style="white-space:nowrap">' . esc_html( self::dt( $a['time'] ) ) . '</td><td><strong>' . esc_html( $a['title'] ) . '</strong><br><span class="opro-muted">' . esc_html( $a['body'] . ' · IP ' . $a['ip'] ) . '</span></td></tr>';
			}
			echo '</tbody></table></details>';
		}
		echo '</div>';
	}

	/**
	 * Firewall y límite de pedidos.
	 *
	 * @param array $fw Config.
	 */
	private static function render_firewall( $fw ) {
		$ip = OPRO_Activity::ip();
		echo '<div class="opro-card" id="opro-pr-fw"><h2>' . esc_html__( 'Firewall', 'optimizador-pro' ) . '</h2>';
		if ( ! OPRO_Activity::ip_header_ok() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'El ajuste "IP del visitante" usa un encabezado de proxy, pero este pedido no llegó desde Cloudflare ni desde un proxy del hosting. Por seguridad se está usando la IP de conexión (así nadie puede inventar su IP). Si el sitio no usa Cloudflare, dejá "IP del visitante" en REMOTE_ADDR en Seguridad → Ingreso.', 'optimizador-pro' ) . '</p></div>';
		}
		echo '<p class="opro-muted">' . esc_html__( 'Revisa cada pedido que llega al sitio (direcciones, formularios, búsquedas) y frena los intentos de inyección SQL, XSS, lectura de archivos del servidor, ejecución de código, las rutas que solo buscan los escáneres y las herramientas de ataque. Los usuarios con sesión que pueden editar no se revisan (Elementor guarda HTML y scripts).', 'optimizador-pro' ) . '</p>';
		echo '<div data-form="fw">';
		echo '<fieldset class="opro-modes"><legend class="screen-reader-text">' . esc_html__( 'Modo', 'optimizador-pro' ) . '</legend>';
		$modes = array(
			'off'   => array( __( 'Apagado', 'optimizador-pro' ), '' ),
			'log'   => array( __( 'Solo registrar', 'optimizador-pro' ), __( 'Anota los ataques sin bloquear. Usalo unos días para ver que no frene formularios legítimos.', 'optimizador-pro' ) ),
			'block' => array( __( 'Bloquear', 'optimizador-pro' ), __( 'Corta el pedido con un error 403. Cinco ataques seguidos de la misma IP la bloquean un rato (cada vez más largo si reincide).', 'optimizador-pro' ) ),
		);
		foreach ( $modes as $k => $m ) {
			echo '<label style="display:block;margin:4px 0"><input type="radio" name="mode" value="' . esc_attr( $k ) . '"' . checked( $fw['mode'], $k, false ) . '> <strong>' . esc_html( $m[0] ) . '</strong>' . ( $m[1] ? ' <span class="opro-muted">— ' . esc_html( $m[1] ) . '</span>' : '' ) . '</label>';
		}
		echo '</fieldset>';
		echo '<h3>' . esc_html__( 'Límite de pedidos (bots y ataques de fuerza)', 'optimizador-pro' ) . '</h3>';
		echo '<label><input type="checkbox" name="rate" value="1"' . checked( $fw['rate'], 1, false ) . '> ' . esc_html__( 'Bloquear por un rato las IP que hacen demasiados pedidos', 'optimizador-pro' ) . '</label>';
		echo '<p>' . esc_html__( 'Más de', 'optimizador-pro' ) . ' <input type="number" name="rate_limit" min="30" max="2000" value="' . esc_attr( $fw['rate_limit'] ) . '" class="small-text"> ' . esc_html__( 'páginas por minuto (sin contar las que salen de la caché), o más de', 'optimizador-pro' ) . ' <input type="number" name="limit_404" min="10" max="500" value="' . esc_attr( $fw['limit_404'] ) . '" class="small-text"> ' . esc_html__( 'páginas inexistentes por minuto (escaneos). Bloqueo inicial:', 'optimizador-pro' ) . ' <input type="number" name="ban_minutes" min="5" max="1440" value="' . esc_attr( $fw['ban_minutes'] ) . '" class="small-text"> ' . esc_html__( 'minutos.', 'optimizador-pro' ) . '</p>';
		echo '<label><input type="checkbox" name="bots_strict" value="1"' . checked( $fw['bots_strict'], 1, false ) . '> ' . esc_html__( 'Bloquear también clientes automáticos genéricos (python-requests, curl, Go, pedidos sin navegador)', 'optimizador-pro' ) . '</label><p class="opro-muted">' . esc_html__( 'Ojo: algunos servicios de monitoreo o integraciones usan estos clientes. Si usás alguno, agregá su IP a la lista de permitidas.', 'optimizador-pro' ) . '</p>';
		echo '<h3>' . esc_html__( 'Excepciones', 'optimizador-pro' ) . '</h3>';
		/* translators: %s: ip */
		echo '<p><label>' . esc_html__( 'IPs que nunca se bloquean (una por línea; acepta 190.12. o rangos 190.12.0.0/16)', 'optimizador-pro' ) . '<br><textarea name="allow_ips" id="opro-fw-ips" rows="3" class="large-text code">' . esc_textarea( $fw['allow_ips'] ) . '</textarea></label> <button type="button" class="button button-small" id="opro-fw-myip" data-ip="' . esc_attr( $ip ) . '">' . esc_html( sprintf( __( 'Agregar mi IP (%s)', 'optimizador-pro' ), $ip ) ) . '</button></p>';
		echo '<p><label>' . esc_html__( 'Direcciones que no se revisan (una por línea: el comienzo de la ruta, como /wc-api/, o un tramo de la ruta, como mercadopago; la parte después de ? no cuenta)', 'optimizador-pro' ) . '<br><textarea name="skip_urls" rows="2" class="large-text code">' . esc_textarea( $fw['skip_urls'] ) . '</textarea></label></p>';
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="fw_save">' . esc_html__( 'Guardar el firewall', 'optimizador-pro' ) . '</button> ';
		if ( 'off' !== $fw['mode'] ) {
			echo self::btn( 'fw_test', __( 'Probar con un ataque de ejemplo', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</p></div>';
		if ( 'HTTP_CF_CONNECTING_IP' !== ( get_option( 'opro_login' )['ip_header'] ?? '' ) && isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Tu sitio pasa por Cloudflare, pero el plugin está leyendo la IP de Cloudflare en lugar de la del visitante: bloquearías a Cloudflare entero. Cambiá "IP del visitante" a CF-Connecting-IP en Seguridad → Ingreso antes de activar el límite de pedidos.', 'optimizador-pro' ) . '</p></div>';
		}

		// Bloqueos activos.
		$bans = array_filter(
			OPRO_Firewall::bans(),
			function ( $b ) {
				return $b['until'] > time();
			}
		);
		if ( $bans ) {
			echo '<h3>' . esc_html__( 'IPs bloqueadas ahora', 'optimizador-pro' ) . '</h3><table class="opro-suggest"><thead><tr><th>IP</th><th>' . esc_html__( 'Motivo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Hasta', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $bans as $bip => $b ) {
				echo '<tr><td><code>' . esc_html( $bip ) . '</code></td><td>' . esc_html( $b['reason'] ) . '</td><td>' . esc_html( self::dt( $b['until'] ) ) . '</td><td>' . self::btn( 'fw_unban', __( 'Desbloquear', 'optimizador-pro' ), $bip ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table>';
		}

		// Registro.
		$sum = OPRO_Firewall::summary();
		$log = OPRO_Firewall::entries();
		echo '<h3>' . esc_html__( 'Últimos ataques', 'optimizador-pro' ) . '</h3>';
		if ( ! $log ) {
			echo '<p class="opro-muted">' . esc_html__( 'Todavía no se registró nada.', 'optimizador-pro' ) . '</p>';
		} else {
			$parts = array();
			foreach ( array_slice( $sum['by_rule'], 0, 5, true ) as $lbl => $n ) {
				$parts[] = $lbl . ': ' . $n;
			}
			/* translators: 1: total, 2: blocked */
			echo '<p>' . esc_html( sprintf( __( 'Últimos 7 días: %1$d intentos (%2$d bloqueados).', 'optimizador-pro' ), $sum['total'], $sum['blocked'] ) ) . ' <span class="opro-muted">' . esc_html( implode( ' · ', $parts ) ) . '</span></p>';
			echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Cuándo', 'optimizador-pro' ) . '</th><th>IP</th><th>' . esc_html__( 'Qué', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Veces', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $log, 0, 40 ) as $e ) {
				echo '<tr><td>' . esc_html( self::dt( $e['last'] ) ) . '</td><td><code>' . esc_html( $e['ip'] ) . '</code></td><td><strong>' . esc_html( $e['label'] ) . '</strong>' . ( $e['blocked'] ? '' : ' <span class="opro-badge badge-info">' . esc_html__( 'solo registrado', 'optimizador-pro' ) . '</span>' ) . '<br><span class="opro-muted" style="word-break:break-all">' . esc_html( trim( $e['where'] . ' ' . $e['sample'] ) ) . ( $e['uri'] ? ' · ' . esc_html( $e['uri'] ) : '' ) . '</span></td><td>' . (int) $e['count'] . '</td></tr>';
			}
			echo '</tbody></table><p>' . self::btn( 'fw_clear', __( 'Borrar el registro', 'optimizador-pro' ), '', __( '¿Borrar el registro del firewall?', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<p class="opro-muted">' . esc_html__( 'Si ves algo legítimo marcado (por ejemplo, un formulario tuyo), agregá esa dirección a "Direcciones que no se revisan".', 'optimizador-pro' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Antispam.
	 *
	 * @param array $c   Config.
	 * @param array $tot Totales.
	 * @param array $fp  Formularios del sitio.
	 */
	private static function render_spam( $c, $tot, $fp ) {
		echo '<div class="opro-card" id="opro-pr-spam"><h2>' . esc_html__( 'Antispam (formularios, comentarios y registros)', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Frena el spam sin captchas para las personas: trampas invisibles que solo completan los bots, filtros de contenido, límite de envíos por IP y reputación en StopForumSpam. Funciona con Contact Form 7 (y Ultra Addons), formularios de Elementor, WPForms, Fluent Forms, Gravity Forms, comentarios, registro y "olvidé mi contraseña".', 'optimizador-pro' ) . '</p>';
		/* translators: %s: list */
		echo '<p>' . ( $fp ? esc_html( sprintf( __( 'En este sitio: %s.', 'optimizador-pro' ), implode( ', ', $fp ) ) ) : esc_html__( 'No se detectaron formularios conocidos ni comentarios abiertos.', 'optimizador-pro' ) ) . '</p>';
		if ( $tot['spam'] || $tot['ok'] ) {
			/* translators: 1: spam, 2: ok */
			echo '<p><strong>' . esc_html( sprintf( __( 'Últimos 30 días: %1$d envíos marcados como spam · %2$d envíos normales.', 'optimizador-pro' ), $tot['spam'], $tot['ok'] ) ) . '</strong></p>';
		}
		echo '<div data-form="spam">';
		$modes = array(
			'off'   => array( __( 'Apagado', 'optimizador-pro' ), '' ),
			'log'   => array( __( 'Solo registrar', 'optimizador-pro' ), __( 'Anota lo que habría frenado y deja pasar todo. Recomendado los primeros días: revisá el registro y marcá "No era spam" si hace falta.', 'optimizador-pro' ) ),
			'block' => array( __( 'Bloquear', 'optimizador-pro' ), __( 'El envío no llega y el visitante ve un aviso para reintentar o llamar. Tres envíos de spam en una hora bloquean la IP con el firewall.', 'optimizador-pro' ) ),
		);
		echo '<fieldset class="opro-modes">';
		foreach ( $modes as $k => $m ) {
			echo '<label style="display:block;margin:4px 0"><input type="radio" name="mode" value="' . esc_attr( $k ) . '"' . checked( $c['mode'], $k, false ) . '> <strong>' . esc_html( $m[0] ) . '</strong>' . ( $m[1] ? ' <span class="opro-muted">— ' . esc_html( $m[1] ) . '</span>' : '' ) . '</label>';
		}
		echo '</fieldset>';
		$chk = function ( $k, $label ) use ( $c ) {
			return '<p><label><input type="checkbox" name="' . esc_attr( $k ) . '" value="1"' . checked( $c[ $k ], 1, false ) . '> ' . esc_html( $label ) . '</label></p>';
		};
		echo '<h3>' . esc_html__( 'Capas', 'optimizador-pro' ) . '</h3>';
		echo $chk( 'trap', __( 'Trampas invisibles: ficha por JavaScript, campo trampa y tiempo mínimo', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p style="margin-left:24px"><label>' . esc_html__( 'Segundos mínimos para completar un formulario', 'optimizador-pro' ) . ' <input type="number" name="min_secs" min="0" max="30" value="' . esc_attr( $c['min_secs'] ) . '" class="small-text"></label></p>';
		echo '<p><label>' . esc_html__( 'Máximo de enlaces en un mensaje', 'optimizador-pro' ) . ' <input type="number" name="max_links" min="0" max="20" value="' . esc_attr( $c['max_links'] ) . '" class="small-text"></label> <span class="opro-muted">' . esc_html__( '(los enlaces en el nombre se rechazan siempre)', 'optimizador-pro' ) . '</span></p>';
		echo $chk( 'words_on', __( 'Rechazar mensajes con estas palabras (una por línea):', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p style="margin-left:24px"><textarea name="words" rows="5" class="large-text code">' . esc_textarea( $c['words'] ) . '</textarea></p>';
		echo $chk( 'scripts', __( 'Rechazar textos en cirílico, chino, japonés, coreano, árabe o tailandés', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $chk( 'disposable', __( 'Rechazar correos descartables (más de 10.000 dominios: mailinator, temp-mail, yopmail…)', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $chk( 'mx_check', __( 'Rechazar correos cuyo dominio no existe o no puede recibir mails (ej.: gismail.online)', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $chk( 'dup', __( 'Rechazar el mismo mensaje enviado 3 veces o más en un día', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $chk( 'bbcode', __( 'Rechazar códigos de foro ([url=…], [b], [center]…): solo los usan los programas de spam', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $chk( 'gmail_dots', __( 'Rechazar Gmail disfrazado con 3 o más puntos (ej.: t.h.u.g.hr@gmail.com)', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $chk( 'field_email', __( 'Rechazar cuando la empresa o el nombre son el mismo correo', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $chk( 'phone_geo', __( 'Rechazar teléfonos de otros países (usa la lista de Países; con +código solo acepta esos países, y frena el formato ruso de 11 dígitos que empieza con 8)', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p><label>' . esc_html__( 'Envíos por hora desde la misma IP', 'optimizador-pro' ) . ' <input type="number" name="rate" min="0" max="100" value="' . esc_attr( $c['rate'] ) . '" class="small-text"></label> <span class="opro-muted">' . esc_html__( '(0 = sin límite)', 'optimizador-pro' ) . '</span></p>';
		echo $chk( 'ban', __( 'Bloquear con el firewall la IP que manda 3 envíos de spam en una hora', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $chk( 'sfs', __( 'Consultar StopForumSpam (base pública de spammers; se manda la IP y el correo cifrado, nunca el mensaje)', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<h3>' . esc_html__( 'Países', 'optimizador-pro' ) . '</h3>';
		echo $chk( 'geo_on', __( 'Aceptar formularios, comentarios, registros y correos solo desde estos países', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$mycc = OPRO_Antispam::country( OPRO_Activity::ip() );
		echo '<p style="margin-left:24px"><input type="text" name="geo" class="regular-text code" value="' . esc_attr( $c['geo'] ) . '" placeholder="AR, UY, CL"> <span class="opro-muted">' . esc_html__( 'Códigos de 2 letras separados por coma: AR Argentina, UY Uruguay, CL Chile, PE Perú, BO Bolivia, PY Paraguay, BR Brasil, MX México, CO Colombia, ES España, US Estados Unidos.', 'optimizador-pro' ) . ( $mycc ? ' ' . esc_html( sprintf( /* translators: %s: code */ __( 'Vos estás entrando desde: %s.', 'optimizador-pro' ), $mycc ) ) : '' ) . '</span></p>';
		echo '<p style="margin-left:24px"><label><input type="checkbox" name="geo_post" value="1"' . checked( $c['geo_post'], 1, false ) . '> ' . esc_html__( 'Bloquear también cualquier otro envío desde esos países (formularios de plugins que el antispam no conoce, newsletters, carritos…). No afecta el ingreso al panel ni los avisos de pagos.', 'optimizador-pro' ) . '</label></p>';
		echo '<p class="opro-muted" style="margin-left:24px">' . esc_html__( 'El sitio se sigue viendo desde cualquier país (Google incluido): solo se frenan los envíos. Si el país no se puede averiguar, el envío pasa.', 'optimizador-pro' ) . '</p>';
		$ccs = array();
		foreach ( OPRO_Antispam::entries() as $e ) {
			if ( ! empty( $e['cc'] ) ) {
				$ccs[ $e['cc'] ] = ( $ccs[ $e['cc'] ] ?? 0 ) + 1;
			}
		}
		if ( $ccs ) {
			arsort( $ccs );
			$parts = array();
			foreach ( array_slice( $ccs, 0, 8, true ) as $k => $n ) {
				$parts[] = $k . ' (' . $n . ')';
			}
			echo '<p style="margin-left:24px">' . esc_html__( 'Países de donde vino el spam registrado:', 'optimizador-pro' ) . ' <strong>' . esc_html( implode( ' · ', $parts ) ) . '</strong></p>';
		}
		echo $chk( 'comments', __( 'Proteger los comentarios', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $chk( 'register', __( 'Proteger el registro de usuarios y "olvidé mi contraseña"', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<details' . ( $c['ts_on'] ? ' open' : '' ) . '><summary><strong>' . esc_html__( 'Opcional: Cloudflare Turnstile (verificación invisible)', 'optimizador-pro' ) . '</strong></summary>';
		echo '<p class="opro-muted">' . esc_html__( 'Para bots más avanzados. Es gratis y casi siempre invisible. Creá un widget en dash.cloudflare.com → Turnstile → "Add widget" con tu dominio y pegá las dos claves. Si Cloudflare no responde, no se bloquea a nadie.', 'optimizador-pro' ) . '</p>'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- texto de ayuda, no carga nada
		echo $chk( 'ts_on', __( 'Usar Turnstile en todos los formularios', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p><label>' . esc_html__( 'Clave del sitio', 'optimizador-pro' ) . '<br><input type="text" name="ts_site" class="regular-text code" value="' . esc_attr( $c['ts_site'] ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Clave secreta', 'optimizador-pro' ) . '<br><input type="password" name="ts_secret" class="regular-text code" autocomplete="new-password" value="' . ( $c['ts_secret'] ? '••••••••' : '' ) . '"></label></p></details>';
		echo '<h3>' . esc_html__( 'Marcados como spam (siempre se bloquean)', 'optimizador-pro' ) . '</h3><p><textarea name="deny" rows="3" class="large-text code" placeholder="spammer@mail.ru&#10;@dominio-spam.com&#10;45.12.0.9">' . esc_textarea( $c['deny'] ) . '</textarea></p>';
		echo '<p class="opro-muted">' . esc_html__( 'Se completa solo con el botón "Es spam" del Guardián de correos. También podés escribir correos, dominios (con @ adelante) o IPs.', 'optimizador-pro' ) . '</p>';
		echo $chk( 'weekly', __( 'Mandarme los lunes un resumen de lo que se frenó (cuántos, de qué países y por dónde)', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<h3>' . esc_html__( 'Nunca bloquear', 'optimizador-pro' ) . '</h3><p><textarea name="allow" rows="3" class="large-text code" placeholder="cliente@empresa.com&#10;190.0.0.1">' . esc_textarea( $c['allow'] ) . '</textarea></p>';
		echo '<p class="opro-muted">' . esc_html__( 'Los usuarios con sesión que pueden editar no se revisan: para probar, usá una ventana de incógnito.', 'optimizador-pro' ) . '</p>';
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="spam_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button> <button type="button" class="button opro-as-op" data-op="sh_weekly_test">' . esc_html__( 'Mandarme el resumen ahora', 'optimizador-pro' ) . '</button></p></div>';
		// v1.9: listas negras y contactos ocultos.
		$bl = OPRO_Shield::bl_state();
		$st = OPRO_Shield::totals( 30 );
		echo '<h3>' . esc_html__( 'Listas negras públicas', 'optimizador-pro' ) . '</h3>';
		echo '<p class="opro-muted">' . esc_html__( 'Bloquea de entrada (en todo el sitio) las redes que Spamhaus y StopForumSpam tienen identificadas como de spammers y delincuentes. Se actualiza sola todos los días.', 'optimizador-pro' ) . '</p>';
		if ( OPRO_Shield::bl_on() ) {
			/* translators: 1: networks, 2: when, 3: blocked */
			echo '<p>✓ ' . esc_html( sprintf( __( 'Activas: %1$d redes, actualizadas hace %2$s. Pedidos bloqueados en 30 días: %3$d.', 'optimizador-pro' ), $bl['n'], $bl['time'] ? human_time_diff( $bl['time'] ) : '—', $st['bl'] ) ) . ( $bl['err'] ? ' <span class="opro-warn">' . esc_html( $bl['err'] ) . '</span>' : '' ) . '</p>';
			echo '<p><button type="button" class="button button-small opro-as-op" data-op="sh_bl_refresh">' . esc_html__( 'Actualizar ahora', 'optimizador-pro' ) . '</button> <button type="button" class="button-link opro-as-op" data-op="sh_bl_off">' . esc_html__( 'Apagar', 'optimizador-pro' ) . '</button></p>';
		} else {
			echo '<p><button type="button" class="button opro-as-op" data-op="sh_bl_on">' . esc_html__( 'Activar listas negras', 'optimizador-pro' ) . '</button></p>';
		}
		echo '<h3>' . esc_html__( 'Correos y teléfonos ocultos a los bots', 'optimizador-pro' ) . '</h3>';
		if ( OPRO_Settings::on( 'hide_contacts' ) ) {
			echo '<p>✓ ' . esc_html__( 'Activo: los correos y enlaces de teléfono y WhatsApp de la página están cifrados para los bots (las personas los ven igual).', 'optimizador-pro' ) . '</p>';
		} else {
			echo '<p class="opro-muted">' . esc_html__( 'Si el spam te llega directo a la casilla (no aparece en el Guardián de correos), es porque los bots sacaron tu correo de la página. Esto lo esconde: las personas lo siguen viendo y tocando igual.', 'optimizador-pro' ) . '</p>';
			echo '<p><button type="button" class="button opro-as-op" data-op="sh_hide_on">' . esc_html__( 'Ocultar correos y teléfonos a los bots', 'optimizador-pro' ) . '</button></p>';
		}
		/* translators: %d: n */
		echo $st['geo'] ? '<p class="opro-muted">' . esc_html( sprintf( __( 'Envíos frenados por país en 30 días (todo el sitio): %d.', 'optimizador-pro' ), $st['geo'] ) ) . '</p>' : '';

		$log = OPRO_Antispam::entries();
		if ( $log ) {
			$ctx = array(
				'cf7'         => 'Contact Form 7',
				'elementor'   => 'Elementor',
				'wpforms'     => 'WPForms',
				'fluentforms' => 'Fluent Forms',
				'gravity'     => 'Gravity Forms',
				'comentario'  => __( 'Comentario', 'optimizador-pro' ),
				'registro'    => __( 'Registro', 'optimizador-pro' ),
				'contraseña'  => __( 'Contraseña', 'optimizador-pro' ),
			);
			echo '<details open><summary><strong>' . esc_html__( 'Últimos envíos marcados', 'optimizador-pro' ) . '</strong></summary><table class="opro-suggest"><tbody>';
			foreach ( array_slice( $log, 0, 40 ) as $i => $e ) {
				$btn = ! empty( $e['allowed'] ) ? '<span class="opro-muted">' . esc_html__( 'permitido', 'optimizador-pro' ) . '</span>' : '<button type="button" class="button button-small opro-as-op" data-op="spam_allow" data-id="' . (int) $i . '">' . esc_html__( 'No era spam', 'optimizador-pro' ) . '</button>';
				echo '<tr><td class="opro-muted" style="white-space:nowrap">' . esc_html( self::dt( $e['time'] ) ) . '<br>' . esc_html( 'log' === $e['mode'] ? __( 'solo registrado', 'optimizador-pro' ) : __( 'bloqueado', 'optimizador-pro' ) ) . '</td><td><strong>' . esc_html( $e['reason'] ) . '</strong><br><span class="opro-muted">' . esc_html( ( $ctx[ $e['ctx'] ] ?? $e['ctx'] ) . ( $e['form'] ? ' · ' . $e['form'] : '' ) . ' · ' . $e['ip'] . ( ! empty( $e['cc'] ) ? ' (' . $e['cc'] . ')' : '' ) . ( $e['email'] ? ' · ' . $e['email'] : '' ) ) . '</span><br><small>' . esc_html( $e['text'] ) . '</small></td><td class="opro-actions">' . $btn . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table><p>' . '<button type="button" class="button button-small opro-as-op" data-op="spam_clear" data-confirm="' . esc_attr__( '¿Borrar el registro de spam?', 'optimizador-pro' ) . '">' . esc_html__( 'Borrar registro', 'optimizador-pro' ) . '</button></p></details>';
		}
		echo '</div>';
	}

	/**
	 * Guardián de correos.
	 */
	private static function render_mail() {
		$c = OPRO_Mailguard::config();
		echo '<div class="opro-card" id="opro-pr-mail"><h2>' . esc_html__( 'Guardián de correos', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Anota cada correo que envía el sitio y quién lo disparó (qué formulario, plugin o parte de WordPress). Si un correo lo provoca un visitante y es spam (un bot que no pasó por la página, contenido de spam o una IP reportada), no se envía: queda retenido acá con "Enviar igual". Los correos del sistema, de pedidos y los que disparás desde el panel nunca se retienen.', 'optimizador-pro' ) . '</p>';
		echo '<div data-form="mail"><p><label><input type="checkbox" name="on" value="1"' . checked( $c['on'], 1, false ) . '> ' . esc_html__( 'Registrar los correos que envía el sitio', 'optimizador-pro' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="hold" value="1"' . checked( $c['hold'], 1, false ) . '> ' . esc_html__( 'Retener automáticamente los que son spam', 'optimizador-pro' ) . '</label></p>';
		echo '<p><button type="button" class="button opro-pr-save" data-op="mg_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div>';

		$doors = OPRO_Mailguard::open_doors();
		if ( $doors ) {
			echo '<h3>' . esc_html__( 'Puertas por donde entra spam', 'optimizador-pro' ) . '</h3><table class="opro-suggest"><tbody>';
			foreach ( $doors as $d ) {
				echo '<tr><td><strong>' . esc_html( $d['title'] ) . '</strong><br><span class="opro-muted">' . esc_html( $d['detail'] ) . '</span></td><td class="opro-actions"><button type="button" class="button button-small opro-as-op" data-op="' . esc_attr( $d['op'] ) . '">' . esc_html( $d['btn'] ) . '</button></td></tr>';
			}
			echo '</tbody></table>';
		}

		$src = OPRO_Mailguard::by_source( 30 );
		if ( $src ) {
			echo '<h3>' . esc_html__( '¿De dónde salen los correos? (30 días)', 'optimizador-pro' ) . '</h3><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Origen', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Enviados', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Retenidos', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Desde', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( $src as $label => $v ) {
				echo '<tr><td><strong>' . esc_html( $label ) . '</strong>' . ( in_array( $label, (array) $c['trust'], true ) ? ' <span class="opro-tag">' . esc_html__( 'de confianza', 'optimizador-pro' ) . '</span>' : '' ) . '</td><td>' . (int) $v['sent'] . '</td><td>' . ( $v['held'] ? '<strong style="color:var(--opro-bad)">' . (int) $v['held'] . '</strong>' : '0' ) . '</td><td class="opro-muted"><code>' . implode( '</code> <code>', array_map( 'esc_html', $v['where'] ) ) . '</code></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table>';
		} elseif ( $c['on'] ) {
			echo '<p class="opro-muted">' . esc_html__( 'Todavía no se envió ningún correo desde que está activo.', 'optimizador-pro' ) . '</p>';
		}

		$log = OPRO_Mailguard::entries();
		if ( $log ) {
			$st = array(
				'sent'     => __( 'enviado', 'optimizador-pro' ),
				'failed'   => __( 'falló', 'optimizador-pro' ),
				'held'     => __( 'retenido', 'optimizador-pro' ),
				'held_old' => __( 'retenido (viejo)', 'optimizador-pro' ),
				'released' => __( 'enviado igual', 'optimizador-pro' ),
				'reported' => __( 'marcado como spam', 'optimizador-pro' ),
			);
			$held = array_filter(
				$log,
				function ( $e ) {
					return 'held' === $e['status'];
				}
			);
			echo '<details' . ( $held ? ' open' : '' ) . '><summary><strong>' . esc_html( sprintf( /* translators: %d: n */ __( 'Últimos correos (%d retenidos esperando)', 'optimizador-pro' ), count( $held ) ) ) . '</strong></summary><table class="opro-suggest"><tbody>';
			foreach ( array_slice( $log, 0, 60 ) as $e ) {
				$btn = '';
				if ( 'held' === $e['status'] ) {
					$btn = '<button type="button" class="button button-small opro-as-op" data-op="mg_send" data-id="' . esc_attr( $e['id'] ) . '">' . esc_html__( 'Enviar igual', 'optimizador-pro' ) . '</button> <button type="button" class="button-link opro-as-op" data-op="mg_trust" data-id="' . esc_attr( $e['id'] ) . '" data-confirm="' . esc_attr( sprintf( /* translators: %s: source */ __( '¿Confiar en "%s"? Sus correos no se van a retener más y se envían los retenidos.', 'optimizador-pro' ), $e['source'] ) ) . '">' . esc_html__( 'Confiar en este origen', 'optimizador-pro' ) . '</button>';
				}
				if ( ! empty( $e['visitor'] ) && in_array( $e['status'], array( 'sent', 'failed', 'held', 'released' ), true ) && ( $e['ip'] || ! empty( $e['email'] ) ) ) {
					$btn .= ' <button type="button" class="button button-small opro-as-op" data-op="mg_report" data-id="' . esc_attr( $e['id'] ) . '" data-confirm="' . esc_attr__( '¿Marcar como spam? Se bloquean para siempre esa IP y ese correo.', 'optimizador-pro' ) . '">' . esc_html__( 'Es spam', 'optimizador-pro' ) . '</button>';
				}
				$cls = in_array( $e['status'], array( 'held', 'held_old', 'reported' ), true ) ? 'opro-bad' : ( 'failed' === $e['status'] ? 'opro-warn' : 'opro-muted' );
				echo '<tr><td class="opro-muted" style="white-space:nowrap">' . esc_html( self::dt( $e['time'] ) ) . '<br><span class="' . esc_attr( $cls ) . '">' . esc_html( $st[ $e['status'] ] ?? $e['status'] ) . '</span></td><td><strong>' . esc_html( $e['subject'] ) . '</strong> <span class="opro-muted">→ ' . esc_html( $e['to'] ) . '</span><br><span class="opro-muted">' . esc_html( $e['source'] . ' · ' . $e['where'] . ( $e['ip'] ? ' · ' . $e['ip'] : '' ) . ( ! empty( $e['email'] ) ? ' · ' . $e['email'] : '' ) ) . '</span>' . ( $e['reason'] ? '<br><strong>' . esc_html( $e['reason'] ) . '</strong>' : '' ) . '<br><small>' . esc_html( $e['excerpt'] ) . '</small></td><td class="opro-actions">' . $btn . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table><p><button type="button" class="button button-small opro-as-op" data-op="mg_clear" data-confirm="' . esc_attr__( '¿Borrar el registro de correos? Los retenidos se pierden.', 'optimizador-pro' ) . '">' . esc_html__( 'Borrar registro', 'optimizador-pro' ) . '</button></p></details>';
		}
		$dom = get_option( 'opro_domain_check' );
		$dm  = is_array( $dom ) && isset( $dom['items']['dmarc'] ) ? $dom['items']['dmarc'][0] : '';
		echo '<p class="opro-muted"><strong>' . esc_html__( '¿Te llega spam que no aparece en esta lista?', 'optimizador-pro' ) . '</strong> ' . esc_html__( 'Entonces no salió del sitio: alguien manda correos haciéndose pasar por tu dominio. Eso se frena con DMARC en el DNS del dominio (registro _dmarc con p=quarantine o p=reject).', 'optimizador-pro' ) . ' ' . ( 'ok' === $dm ? esc_html__( 'Tu DMARC ya está bien configurado.', 'optimizador-pro' ) : '<a href="#opro-pr-domain">' . esc_html__( 'Revisalo en "Correo y dominio".', 'optimizador-pro' ) . '</a>' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Encabezados de seguridad.
	 *
	 * @param array $hs Estado del blindaje.
	 * @param array $fw Config.
	 */
	private static function render_headers( $hs, $fw ) {
		echo '<div class="opro-card" id="opro-pr-headers"><h2>' . esc_html__( 'Encabezados de seguridad', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Instrucciones que el sitio le da al navegador: no dejar que otro sitio lo meta en un marco invisible para robar clics (clickjacking, muy usado en phishing), no adivinar tipos de archivo (XSS), usar siempre HTTPS, no filtrar direcciones a otros sitios y no dar acceso a cámara ni micrófono.', 'optimizador-pro' ) . '</p>';
		$cur = get_transient( 'opro_hdr_check' );
		if ( is_array( $cur ) ) {
			echo '<table class="opro-suggest"><tbody>';
			foreach ( OPRO_Firewall::header_list() as $k => $v ) {
				$have = isset( $cur[ $k ] ) ? $cur[ $k ] : null;
				echo '<tr><td style="width:32px">' . self::dot( $have ? 'ok' : 'warn' ) . '</td><td><code>' . esc_html( $k ) . '</code></td><td class="opro-muted" style="word-break:break-all">' . esc_html( $have ? $have : __( 'falta', 'optimizador-pro' ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table>';
		}
		$st = isset( $hs['headers'] ) ? $hs['headers']['status'] : 'pending';
		echo '<p>';
		if ( OPRO_Hardening::supported() ) {
			if ( 'plugin' === $st ) {
				echo self::dot( 'ok' ) . ' ' . esc_html__( 'Activos (en el .htaccess, también para las páginas en caché).', 'optimizador-pro' ) . ' ' . self::btn( 'headers_off', __( 'Quitar', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} elseif ( 'existing' === $st ) {
				echo self::dot( 'ok' ) . ' ' . esc_html__( 'Ya hay encabezados de seguridad puestos por el hosting u otra herramienta.', 'optimizador-pro' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo self::btn( 'headers_on', __( 'Activar encabezados de seguridad', 'optimizador-pro' ), '', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		} elseif ( $fw['headers_php'] ) {
			echo self::dot( 'ok' ) . ' ' . esc_html__( 'Activos por PHP (tu servidor no lee .htaccess; las páginas que salen de la caché propia no los llevan: pedile al hosting que los agregue en el servidor).', 'optimizador-pro' ) . ' ' . self::btn( 'headers_php_off', __( 'Quitar', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo self::btn( 'headers_php_on', __( 'Activar encabezados de seguridad', 'optimizador-pro' ), '', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo ' ' . self::btn( 'headers_check', __( 'Revisar qué envía el sitio', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p class="opro-muted">' . esc_html__( 'Si después de activarlos algo deja de verse dentro de otro sitio (por ejemplo, tu página embebida en un iframe de otro dominio), quitalos y avisame.', 'optimizador-pro' ) . '</p></div>';
		self::render_csp();
	}

	/**
	 * Dominios externos (CSP en modo reporte, v2.11).
	 */
	private static function render_csp() {
		$c = OPRO_CSP::config();
		echo '<div class="opro-card" id="opro-pr-csp"><h2>' . esc_html__( 'Dominios externos que carga el sitio (CSP)', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Anota de qué dominios carga código, ventanas incrustadas y tipografías tu sitio, y a dónde manda datos, visto desde los navegadores reales. No bloquea nada. Sirve para descubrir un código ajeno: un script o un envío de datos a un dominio que no conocés es la señal típica de un sitio infectado o de un robo de tarjetas.', 'optimizador-pro' ) . '</p>';
		if ( ! $c['on'] ) {
			echo '<p>' . self::btn( 'csp_on', __( 'Empezar a vigilar (solo reporta)', 'optimizador-pro' ), '', '', true ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		$dirs = OPRO_CSP::directives();
		$log  = OPRO_CSP::log();
		/* translators: %s: date */
		echo '<p>' . self::dot( 'ok' ) . ' ' . esc_html( sprintf( __( 'Vigilando desde el %s. Se revisa 1 de cada 10 visitas, y siempre las tuyas con la sesión iniciada.', 'optimizador-pro' ), self::dt( $c['since'] ) ) ) . ' ' . self::btn( 'csp_off', __( 'Apagar', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( ! $log ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Por ahora no apareció ningún dominio fuera de los conocidos (Google, Meta, YouTube, Vimeo y tu propio sitio).', 'optimizador-pro' ) . '</p>';
		} else {
			uasort(
				$log,
				function ( $a, $b ) {
					return $b['first'] - $a['first'];
				}
			);
			echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Dominio', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Qué carga', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Visto por primera vez', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Página', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $log as $k => $e ) {
				list( $d, $h ) = explode( ' ', $k, 2 );
				echo '<tr><td>' . self::dot( in_array( $d, array( 'script-src', 'connect-src', 'form-action', 'frame-src' ), true ) ? 'warn' : 'info' ) . ' <code>' . esc_html( $h ) . '</code></td><td>' . esc_html( $dirs[ $d ] ?? $d ) . '</td><td class="opro-muted">' . esc_html( self::dt( $e['first'] ) . ' · ' . (int) $e['count'] ) . '</td><td class="opro-muted">' . esc_html( $e['page'] ) . '</td><td>' . self::btn( 'csp_allow', __( 'Lo conozco', 'optimizador-pro' ), $k ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table><p class="opro-muted">' . esc_html__( 'Si no reconocés un dominio, buscalo en Asistente → "¿De dónde sale esto?" y pasá el escáner de Seguridad. Una extensión de tu navegador también puede aparecer acá: probá en una ventana de incógnito.', 'optimizador-pro' ) . '</p><p>' . self::btn( 'csp_clear', __( 'Vaciar la lista', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';
	}

	/**
	 * Vulnerabilidades.
	 *
	 * @param array|null $vu Resultado.
	 */
	private static function render_vulns( $vu ) {
		echo '<div class="opro-card" id="opro-pr-vuln"><h2>' . esc_html__( 'Vulnerabilidades conocidas', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Un plugin desactualizado con una falla conocida es la puerta de entrada número uno del malware. Se compara cada plugin, tema y la versión de WordPress (activos o no: los archivos de un plugin desactivado también se pueden atacar) con la base pública WPVulnerability. El vigilante semanal lo repite y te avisa por email si aparece algo nuevo.', 'optimizador-pro' ) . '</p>';
		if ( $vu ) {
			/* translators: 1: date, 2: count */
			echo '<p>' . esc_html( sprintf( __( 'Última revisión: %1$s (%2$d componentes).', 'optimizador-pro' ), self::dt( $vu['time'] ), $vu['total'] ) ) . ( $vu['errors'] ? ' <span class="opro-warning-text">' . esc_html( sprintf( /* translators: 1: n, 2: error */ __( '%1$d no se pudieron consultar (%2$s).', 'optimizador-pro' ), $vu['errors'], $vu['error'] ) ) . '</span>' : '' ) . '</p>';
			if ( ! $vu['items'] && $vu['errors'] >= $vu['total'] ) {
				echo '<p class="opro-warning-text">' . esc_html__( 'No se pudo consultar la base de vulnerabilidades (el servidor no llegó a wpvulnerability.net). Probá de nuevo más tarde; si sigue, pedile al hosting que permita conexiones salientes a ese sitio.', 'optimizador-pro' ) . '</p>';
			} elseif ( ! $vu['items'] ) {
				echo '<p class="opro-good">✓ ' . esc_html__( 'Ninguna vulnerabilidad conocida afecta a las versiones instaladas.', 'optimizador-pro' ) . '</p>';
			} else {
				echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Componente', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Falla', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Qué hacer', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
				foreach ( $vu['items'] as $it ) {
					foreach ( $it['vulns'] as $i => $v ) {
						$lbl = OPRO_Guard::sev_label( $v['sev'] );
						echo '<tr>';
						if ( 0 === $i ) {
							echo '<td rowspan="' . count( $it['vulns'] ) . '"><strong>' . esc_html( $it['name'] ) . '</strong> ' . esc_html( $it['version'] ) . '<br><span class="opro-muted">' . esc_html( 'plugin' === $it['type'] ? __( 'Plugin', 'optimizador-pro' ) : ( 'theme' === $it['type'] ? __( 'Tema', 'optimizador-pro' ) : 'WordPress' ) ) . ' · ' . esc_html( $it['active'] ? __( 'activo', 'optimizador-pro' ) : __( 'desactivado', 'optimizador-pro' ) ) . '</span></td>';
						}
						echo '<td><span class="opro-badge ' . esc_attr( $lbl[1] ) . '">' . esc_html( $lbl[0] ) . '</span> ' . ( $v['link'] ? '<a href="' . esc_url( $v['link'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $v['title'] ) . '</a>' : esc_html( $v['title'] ) ) . '</td><td>';
						if ( $v['unfixed'] ) {
							echo esc_html( $it['active'] ? __( 'Sin arreglo todavía: desactivalo y reemplazalo si podés.', 'optimizador-pro' ) : __( 'Sin arreglo: borralo (está desactivado).', 'optimizador-pro' ) );
						} elseif ( $v['fixed'] ) {
							/* translators: %s: version */
							echo esc_html( sprintf( __( 'Actualizá a %s o superior.', 'optimizador-pro' ), $v['fixed'] ) );
						} else {
							echo esc_html__( 'Actualizalo a la última versión.', 'optimizador-pro' );
						}
						if ( ! $it['active'] && 'core' !== $it['type'] && ! $v['unfixed'] ) {
							echo ' <span class="opro-muted">' . esc_html__( 'O borralo si no lo usás.', 'optimizador-pro' ) . '</span>';
						}
						echo '</td></tr>';
					}
				}
				echo '</tbody></table>';
				echo '<p><a class="button button-small" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">' . esc_html__( 'Ir a Actualizaciones', 'optimizador-pro' ) . '</a></p>';
			}
		}
		echo '<p><button type="button" class="button' . ( $vu ? '' : ' button-primary' ) . '" id="opro-vuln-run">' . esc_html( $vu ? __( 'Revisar de nuevo', 'optimizador-pro' ) : __( 'Revisar ahora', 'optimizador-pro' ) ) . '</button></p></div>';
	}

	/**
	 * Actualizaciones con red de seguridad (v2.13).
	 */
	private static function render_updates() {
		$c   = OPRO_Safeup::config();
		$av  = OPRO_Safeup::available();
		$can = OPRO_Safeup::can_run();
		echo '<div class="opro-card" id="opro-pr-updates"><h2>' . esc_html__( 'Actualizar con red de seguridad', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Copia la base, guarda la versión anterior, actualiza de a uno y mira la portada, el ingreso, la tienda, las últimas páginas y el panel. Si algo dejó de andar, repone la versión anterior sola. No detecta todo: un botón que dejó de responder o un detalle de diseño hay que mirarlo.', 'optimizador-pro' ) . '</p>';
		if ( is_wp_error( $can ) ) {
			echo '<p class="opro-warning-text">' . esc_html( $can->get_error_message() ) . '</p></div>';
			return;
		}
		if ( ! $av ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Plugins y temas al día.', 'optimizador-pro' ) . '</p>';
		} else {
			echo '<table class="opro-suggest"><tbody>';
			foreach ( $av as $k => $it ) {
				echo '<tr><td><strong>' . esc_html( $it['name'] ) . '</strong> <span class="opro-muted">' . esc_html( ( 'theme' === $it['type'] ? __( 'tema', 'optimizador-pro' ) : __( 'plugin', 'optimizador-pro' ) ) . ' · ' . $it['from'] . ' → ' . $it['to'] ) . '</span>' . ( $it['vuln'] ? ' <span class="opro-badge badge-fail">' . esc_html__( 'corrige una falla de seguridad', 'optimizador-pro' ) . '</span>' : '' ) . ( $it['bad'] ? ' <span class="opro-badge badge-warn">' . esc_html__( 'esta versión rompió el sitio', 'optimizador-pro' ) . '</span>' : '' ) . '</td><td class="opro-actions"><button type="button" class="button button-small opro-loop" data-start="su_start" data-op="su_step" data-id="' . esc_attr( $k ) . '">' . esc_html( $it['bad'] ? __( 'Probar de nuevo', 'optimizador-pro' ) : __( 'Actualizar', 'optimizador-pro' ) ) . '</button></td></tr>';
			}
			echo '</tbody></table>';
			if ( count( $av ) > 1 ) {
				echo '<p><button type="button" class="button button-primary opro-loop" data-start="su_start" data-op="su_step" data-id="">' . esc_html__( 'Actualizar todo con red', 'optimizador-pro' ) . '</button></p>';
			}
		}
		echo '<div data-form="su"><p><label><input type="checkbox" name="su_auto" value="1" ' . checked( $c['auto'], 1, false ) . '> ' . esc_html__( 'Hacerlo solo, de madrugada', 'optimizador-pro' ) . '</label></p><p>' . esc_html__( 'Esperar', 'optimizador-pro' ) . ' <input type="number" class="small-text" min="0" max="14" name="su_wait" value="' . esc_attr( $c['wait'] ) . '"> ' . esc_html__( 'días desde que sale cada versión, por si trae errores. Las que corrigen una falla de seguridad no esperan.', 'optimizador-pro' ) . '</p><p><button type="button" class="button opro-pr-save" data-op="su_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div>';
		$l = OPRO_Safeup::entries();
		if ( $l ) {
			$st = array(
				'ok'     => array( 'badge-ok', __( 'Actualizado', 'optimizador-pro' ) ),
				'warn'   => array( 'badge-warn', __( 'Actualizado sin poder revisar', 'optimizador-pro' ) ),
				'rolled' => array( 'badge-warn', __( 'Volvió atrás solo', 'optimizador-pro' ) ),
				'back'   => array( 'badge-info', __( 'Vuelto atrás a mano', 'optimizador-pro' ) ),
				'error'  => array( 'badge-fail', __( 'Falló', 'optimizador-pro' ) ),
			);
			echo '<details><summary><strong>' . esc_html__( 'Últimas actualizaciones', 'optimizador-pro' ) . '</strong></summary><table class="opro-suggest"><tbody>';
			foreach ( array_slice( $l, 0, 20 ) as $e ) {
				echo '<tr><td class="opro-muted" style="white-space:nowrap">' . esc_html( self::dt( $e['time'] ) ) . '</td><td><strong>' . esc_html( $e['name'] ) . '</strong> ' . esc_html( $e['from'] === $e['to'] ? $e['from'] : $e['from'] . ' → ' . $e['to'] ) . ' <span class="opro-badge ' . esc_attr( $st[ $e['status'] ][0] ) . '">' . esc_html( $st[ $e['status'] ][1] ) . '</span>' . ( $e['p'] ? '<br><span class="opro-muted">' . esc_html( implode( ' ', $e['p'] ) ) . '</span>' : '' ) . '</td><td class="opro-actions">';
				if ( in_array( $e['status'], array( 'ok', 'warn' ), true ) && OPRO_Safeup::kept( $e ) ) {
					echo self::btn( 'su_back', __( 'Volver a la anterior', 'optimizador-pro' ), $e['id'], __( 'Se reponen los archivos de la versión anterior. La base de datos no se toca. ¿Continuar?', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></details>';
		}
		echo '</div>';
	}

	/**
	 * Phishing y lista negra de Google.
	 */
	private static function render_phishing() {
		$ph  = get_option( 'opro_phishing' );
		$gsb = get_option( 'opro_gsb' );
		echo '<div class="opro-card" id="opro-pr-phish"><h2>' . esc_html__( 'Phishing', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Cuando hackean un WordPress, muchas veces suben páginas falsas de bancos, Mercado Pago o Microsoft para robar contraseñas. Google lo detecta y marca todo tu dominio como peligroso (pantalla roja). Esto busca esas páginas en uploads y en carpetas de la raíz que no son de WordPress.', 'optimizador-pro' ) . '</p>';
		if ( is_array( $ph ) ) {
			/* translators: 1: date, 2: n */
			echo '<p>' . esc_html( sprintf( __( 'Última búsqueda: %1$s (%2$d archivos revisados).', 'optimizador-pro' ), self::dt( $ph['time'] ), $ph['checked'] ) ) . ( $ph['cut'] ? ' <span class="opro-warning-text">' . esc_html__( 'El hosting es lento y la búsqueda se cortó antes de terminar.', 'optimizador-pro' ) . '</span>' : '' ) . '</p>';
			if ( ! $ph['files'] ) {
				echo '<p class="opro-good">✓ ' . esc_html__( 'No se encontraron páginas de phishing.', 'optimizador-pro' ) . '</p>';
			} else {
				echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Archivo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Por qué', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
				foreach ( $ph['files'] as $f ) {
					echo '<tr><td><code style="word-break:break-all">' . esc_html( $f['rel'] ) . '</code><br><span class="opro-muted">' . esc_html( size_format( $f['size'] ) . ' · ' . self::dt( $f['mtime'] ) ) . '</span></td><td>' . esc_html( implode( ', ', $f['reasons'] ) ) . '</td><td>' . self::btn( 'phish_quar', __( 'Cuarentena', 'optimizador-pro' ), $f['rel'], __( 'Se mueve el archivo a la cuarentena (se puede restaurar desde Seguridad). ¿Continuar?', 'optimizador-pro' ), true ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '</tbody></table><p class="opro-muted">' . esc_html__( 'Si hay páginas de phishing, el sitio fue hackeado: además de sacarlas, corré el escáner completo en Seguridad, cambiá las contraseñas (panel, FTP, hosting y base de datos) y actualizá todo.', 'optimizador-pro' ) . '</p>';
			}
		}
		echo '<p>' . self::btn( 'phish_scan', is_array( $ph ) ? __( 'Buscar de nuevo', 'optimizador-pro' ) : __( 'Buscar páginas de phishing', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		echo '<h3>' . esc_html__( '¿Google marcó el sitio como peligroso?', 'optimizador-pro' ) . '</h3>';
		if ( is_array( $gsb ) ) {
			if ( $gsb['listed'] ) {
				/* translators: %s: threats */
				echo '<div class="notice notice-error inline"><p><strong>' . esc_html( sprintf( __( 'Sí: Google lo tiene en su lista de sitios peligrosos (%s).', 'optimizador-pro' ), implode( ', ', $gsb['threats'] ) ) ) . '</strong> ' . esc_html__( 'Limpiá el sitio (escáner de Seguridad y esta tarjeta) y después pedí la revisión en Google Search Console → Seguridad y acciones manuales → Problemas de seguridad.', 'optimizador-pro' ) . '</p></div>';
			} else {
				/* translators: %s: date */
				echo '<p class="opro-good">✓ ' . esc_html( sprintf( __( 'No, el sitio está limpio para Google (revisado el %s).', 'optimizador-pro' ), self::dt( $gsb['time'] ) ) ) . '</p>';
			}
		}
		if ( OPRO_Settings::get( 'psi_key' ) ) {
			echo '<p>' . self::btn( 'gsb', __( 'Consultar a Google', 'optimizador-pro' ) ) . ' <span class="opro-muted">' . esc_html__( 'El vigilante semanal también lo consulta.', 'optimizador-pro' ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo '<p class="opro-muted">' . esc_html__( 'Usa la misma clave de Google que PageSpeed (Ajustes), con la "Safe Browsing API" habilitada en ese proyecto de Google Cloud.', 'optimizador-pro' ) . ' ' . esc_html__( 'Ojo: Google permite la API gratuita de Safe Browsing solo para uso no comercial. Para sitios de empresas lo correcto es la versión comercial (Google Web Risk, paga) o revisar a mano en transparencyreport.google.com/safe-browsing.', 'optimizador-pro' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Correo, DNSSEC y vigilancia del DNS.
	 */
	private static function render_domain() {
		$dc   = get_option( 'opro_domain_check' );
		$base = get_option( OPRO_Guard::DNS );
		echo '<div class="opro-card" id="opro-pr-domain"><h2>' . esc_html__( 'Correo y dominio', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Sin SPF, DKIM y DMARC cualquiera puede mandar emails "de" tu dominio (phishing a tus clientes) y tus emails reales terminan en spam. Se revisan en el DNS público; los cambios se hacen donde administrás el DNS (hosting, Cloudflare o registrador).', 'optimizador-pro' ) . '</p>';
		if ( is_array( $dc ) ) {
			/* translators: 1: domain, 2: provider, 3: date */
			echo '<p>' . esc_html( sprintf( __( 'Dominio %1$s · correo en %2$s · revisado el %3$s', 'optimizador-pro' ), $dc['domain'], $dc['provider'] ? $dc['provider'] : __( 'ningún proveedor (sin MX)', 'optimizador-pro' ), self::dt( $dc['time'] ) ) ) . '</p>';
			echo '<table class="opro-suggest"><tbody>';
			foreach ( $dc['items'] as $it ) {
				echo '<tr><td style="width:32px">' . self::dot( $it[0] ) . '</td><td>' . esc_html( $it[1] ) . ( $it[2] ? '<br><code style="word-break:break-all;user-select:all">' . esc_html( $it[2] ) . '</code>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table>';
		}
		echo '<p>' . self::btn( 'domain', is_array( $dc ) ? __( 'Revisar de nuevo', 'optimizador-pro' ) : __( 'Revisar correo y dominio', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		echo '<h3>' . esc_html__( 'Vigilancia del DNS', 'optimizador-pro' ) . '</h3>';
		echo '<p class="opro-muted">' . esc_html__( 'Si alguien entra a la cuenta del dominio y cambia el DNS, tus visitantes y tus emails van a otro servidor sin que lo notes. El plugin guarda los registros actuales (IP del sitio, correo y servidores de nombres) y el vigilante semanal te avisa si cambian.', 'optimizador-pro' ) . '</p>';
		if ( is_array( $base ) ) {
			echo '<table class="opro-suggest"><tbody>';
			foreach ( $base['records'] as $k => $v ) {
				echo '<tr><td><code>' . esc_html( $k ) . '</code></td><td class="opro-muted" style="word-break:break-all">' . esc_html( $v ? implode( ', ', $v ) : '—' ) . '</td></tr>';
			}
			/* translators: %s: date */
			echo '</tbody></table><p class="opro-muted">' . esc_html( sprintf( __( 'Referencia guardada el %s.', 'optimizador-pro' ), self::dt( $base['time'] ) ) ) . '</p>';
		}
		$cmp = get_transient( 'opro_dns_cmp' );
		if ( is_array( $cmp ) && $cmp['changes'] ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'El DNS cambió respecto de la referencia:', 'optimizador-pro' ) . '</strong></p><ul style="list-style:disc;margin-left:20px">';
			foreach ( $cmp['changes'] as $ch ) {
				echo '<li><code>' . esc_html( $ch['record'] ) . '</code>: ' . esc_html( ( $ch['old'] ? implode( ', ', $ch['old'] ) : '—' ) . ' → ' . ( $ch['new'] ? implode( ', ', $ch['new'] ) : '—' ) ) . '</li>';
			}
			echo '</ul><p>' . esc_html__( 'Si lo cambiaste vos (mudanza de hosting, Cloudflare, nuevo correo), aceptalo como nueva referencia. Si no, entrá ya a la cuenta del registrador y del DNS, cambiá la contraseña y activá 2 pasos.', 'optimizador-pro' ) . ' ' . self::btn( 'dns_accept', __( 'Es correcto: guardar como referencia', 'optimizador-pro' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} elseif ( is_array( $cmp ) ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Sin cambios desde la referencia.', 'optimizador-pro' ) . '</p>';
		}
		echo '<p>' . self::btn( 'dns_check', is_array( $base ) ? __( 'Comparar ahora', 'optimizador-pro' ) : __( 'Guardar la referencia', 'optimizador-pro' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Copias de seguridad.
	 *
	 * @param array $bk Config.
	 */
	private static function render_backups( $bk ) {
		$job  = OPRO_Backup::job();
		$list = OPRO_Backup::all();
		$last = get_option( 'opro_backup_last' );
		echo '<div class="opro-card" id="opro-pr-backup"><h2>' . esc_html__( 'Copias de seguridad', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'La única defensa real contra el ransomware, un hackeo grave o un error humano es tener copias recientes. Se hacen por partes de pocos segundos (no frenan el sitio) y se guardan en una carpeta privada del hosting. Importante: descargá una copia de vez en cuando y guardala fuera del hosting (Drive, Dropbox o tu computadora); si el hosting falla, las copias que están ahí también se pierden.', 'optimizador-pro' ) . '</p>';
		if ( true === OPRO_Security::storage_exposed() ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Tu servidor no respeta la protección de la carpeta privada (suele pasar con Nginx): las copias podrían descargarse desde la web adivinando el nombre. Pedile al hosting que bloquee el acceso a wp-content/uploads/opro-private-* antes de activar las copias.', 'optimizador-pro' ) . '</p></div>';
		}
		if ( is_array( $last ) && ! $last['ok'] ) {
			/* translators: 1: date, 2: error */
			echo '<div class="notice notice-error inline"><p>' . esc_html( sprintf( __( 'La última copia (%1$s) falló: %2$s', 'optimizador-pro' ), self::dt( $last['time'] ), $last['error'] ) ) . '</p></div>';
		}
		$days = array( __( 'domingo', 'optimizador-pro' ), __( 'lunes', 'optimizador-pro' ), __( 'martes', 'optimizador-pro' ), __( 'miércoles', 'optimizador-pro' ), __( 'jueves', 'optimizador-pro' ), __( 'viernes', 'optimizador-pro' ), __( 'sábado', 'optimizador-pro' ) );
		echo '<div data-form="bk">';
		echo '<p><label><input type="checkbox" name="db_daily" value="1"' . checked( $bk['db_daily'], 1, false ) . '> ' . esc_html__( 'Copia de la base de datos todos los días (de madrugada). Guardar las últimas', 'optimizador-pro' ) . '</label> <input type="number" name="keep_db" min="1" max="30" value="' . esc_attr( $bk['keep_db'] ) . '" class="small-text"></p>';
		echo '<p><label><input type="checkbox" name="files_weekly" value="1"' . checked( $bk['files_weekly'], 1, false ) . '> ' . esc_html__( 'Copia completa (base de datos + archivos) una vez por semana, el', 'optimizador-pro' ) . '</label> <select name="weekday">';
		foreach ( $days as $i => $d ) {
			echo '<option value="' . (int) $i . '"' . selected( $bk['weekday'], $i, false ) . '>' . esc_html( $d ) . '</option>';
		}
		echo '</select>. ' . esc_html__( 'Guardar las últimas', 'optimizador-pro' ) . ' <input type="number" name="keep_files" min="1" max="5" value="' . esc_attr( $bk['keep_files'] ) . '" class="small-text"></p>';
		echo '<p><label><input type="checkbox" name="include_plugins" value="1"' . checked( $bk['include_plugins'], 1, false ) . '> ' . esc_html__( 'Incluir los plugins en la copia completa (recomendado si tenés plugins pagos, que no se pueden volver a bajar de wordpress.org)', 'optimizador-pro' ) . '</label></p>';
		/* translators: %s: email */
		echo '<p><label><input type="checkbox" name="email_db" value="1"' . checked( $bk['email_db'], 1, false ) . '> ' . esc_html( sprintf( __( 'Mandarme la base de datos por email a %s si pesa menos de 8 MB, en un zip con contraseña (copia fuera del hosting, sin configurar nada)', 'optimizador-pro' ), get_option( 'admin_email' ) ) ) . '</label></p>';
		if ( $bk['email_db'] ) {
			if ( OPRO_Backup::can_encrypt_zip() && OPRO_Admin::can_security() ) {
				echo '<p class="description">' . esc_html__( 'Contraseña de los zip que llegan por email (guardala en tu gestor de contraseñas):', 'optimizador-pro' ) . ' <code>' . esc_html( OPRO_Backup::email_password() ) . '</code></p>';
			} elseif ( ! OPRO_Backup::can_encrypt_zip() ) {
				echo '<p class="description" style="color:#b32d2e">' . esc_html__( 'Este hosting no permite armar zip con contraseña: por seguridad la base no se manda por email.', 'optimizador-pro' ) . '</p>';
			}
		}
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="bk_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div>';

		echo '<p>';
		if ( $job ) {
			$p = OPRO_Backup::progress( $job );
			/* translators: 1: progress, 2: percent */
			echo '<strong>' . esc_html( sprintf( __( 'Copia en curso: %1$s (%2$d%%).', 'optimizador-pro' ), $p['text'], $p['pct'] ) ) . '</strong> <button type="button" class="button button-small opro-bk-run" data-kind="continue">' . esc_html__( 'Seguir desde acá', 'optimizador-pro' ) . '</button> ' . self::btn( 'bk_cancel', __( 'Cancelar', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo '<button type="button" class="button opro-bk-run" data-kind="full">' . esc_html__( 'Hacer una copia completa ahora', 'optimizador-pro' ) . '</button> <button type="button" class="button opro-bk-run" data-kind="db">' . esc_html__( 'Solo la base de datos', 'optimizador-pro' ) . '</button>';
		}
		echo '</p>';

		if ( $list ) {
			echo '<table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Fecha', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Tipo', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Tamaño', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Descargar', 'optimizador-pro' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $list as $b ) {
				echo '<tr><td>' . esc_html( self::dt( $b['time'] ) ) . '<br><span class="opro-muted">' . esc_html( 'auto' === $b['by'] ? __( 'automática', 'optimizador-pro' ) : ( 'pilot' === $b['by'] ? __( 'antes de un arreglo', 'optimizador-pro' ) : __( 'manual', 'optimizador-pro' ) ) ) . '</span></td><td>' . esc_html( 'full' === $b['kind'] ? sprintf( /* translators: %d: files */ __( 'Completa (%d archivos)', 'optimizador-pro' ), $b['nfiles'] ) : __( 'Base de datos', 'optimizador-pro' ) ) . '</td><td>' . esc_html( size_format( $b['size'] ) ) . '</td><td>';
				foreach ( $b['files'] as $i => $f ) {
					$lbl = 0 === $i ? __( 'Base de datos', 'optimizador-pro' ) : sprintf( /* translators: %d: part */ __( 'Archivos %d', 'optimizador-pro' ), $i );
					echo '<a class="button button-small" style="margin:0 4px 4px 0" href="' . esc_url( OPRO_Backup::download_url( $b['id'], $f ) ) . '">' . esc_html( $lbl ) . '</a>';
				}
				echo '</td><td>' . self::btn( 'bk_delete', __( 'Borrar', 'optimizador-pro' ), $b['id'], __( '¿Borrar esta copia?', 'optimizador-pro' ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table>';
		}
		echo '<details><summary><strong>' . esc_html__( 'Cómo restaurar una copia', 'optimizador-pro' ) . '</strong></summary><ol>';
		echo '<li>' . esc_html__( 'Base de datos: en el panel del hosting abrí phpMyAdmin → elegí la base del sitio → Importar → subí el archivo "base.sql.gz". Reemplaza las tablas del sitio por las de la copia.', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'Archivos: con el administrador de archivos del hosting (o FTP), subí cada "archivos-NNN.zip" a la carpeta del sitio y descomprimilo ahí: recrea wp-content, wp-config.php y .htaccess.', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'Si el sitio fue hackeado, restaurá una copia anterior al hackeo, cambiá todas las contraseñas y actualizá todo antes de volver a publicarlo.', 'optimizador-pro' ) . '</li>';
		echo '</ol></details></div>';
	}

	/* =====================================================================
	 * Acciones (las llama ajax_assist)
	 * ================================================================== */

	/**
	 * Copias fuera del servidor (v2.12).
	 */
	private static function render_remote() {
		if ( ! OPRO_Admin::can_security() ) {
			return;
		}
		$c    = OPRO_Remote::config();
		$last = get_option( OPRO_Remote::LAST );
		$job  = OPRO_Remote::job();
		echo '<div class="opro-card" id="opro-pr-remote"><h2>' . esc_html__( 'Copias fuera del servidor', 'optimizador-pro' ) . '</h2>';
		echo '<p class="opro-muted">' . esc_html__( 'Si atacan el sitio o se cae el hosting, las copias que están adentro se pierden con él. Acá cada copia sale cifrada hacia un repositorio privado de GitHub o un almacenamiento propio, y con el archivo restaurar.php se rehace el sitio aunque WordPress ya no exista.', 'optimizador-pro' ) . '</p>';
		$miss = OPRO_Vault::missing();
		if ( '' !== $miss ) {
			/* translators: %s: extensions */
			echo '<p class="opro-warning">' . esc_html( sprintf( __( 'Al hosting le falta %s: pedile al soporte que lo active.', 'optimizador-pro' ), $miss ) ) . '</p></div>';
			return;
		}
		if ( $c['on'] && '' === OPRO_Remote::pass() ) {
			echo '<p class="opro-warning">' . esc_html__( 'Las claves guardadas ya no se pueden leer (pasa al restaurar el sitio cerrando las sesiones, o al cambiar las claves de wp-config.php). Volvé a cargar abajo el token: se crea una clave de recuperación nueva. Las copias anteriores se siguen abriendo con la clave anterior.', 'optimizador-pro' ) . '</p>';
			$c['on']     = 0;
			$c['tested'] = 0;
		}
		if ( $c['on'] ) {
			$when = is_array( $last ) ? ( $last['ok'] ? self::dot( 'ok' ) . ' ' . esc_html( sprintf( /* translators: 1: date, 2: size */ __( 'Activas. Última copia afuera: %1$s (%2$s).', 'optimizador-pro' ), self::dt( $last['time'] ), size_format( $last['size'] ) ) ) : self::dot( 'fail' ) . ' ' . esc_html( sprintf( /* translators: 1: date, 2: error */ __( 'La última falló (%1$s): %2$s', 'optimizador-pro' ), self::dt( $last['time'] ), $last['error'] ) ) ) : self::dot( 'warn' ) . ' ' . esc_html__( 'Activas, pero todavía no salió ninguna.', 'optimizador-pro' );
			$l = OPRO_Remote::listing();
			if ( ! is_array( $last ) && is_array( $l ) && $l ) { // Sitio recién restaurado: el registro local no lo sabe, el destino sí.
				$when = self::dot( 'ok' ) . ' ' . esc_html( sprintf( /* translators: %s: date */ __( 'Activas. Última copia afuera: %s.', 'optimizador-pro' ), self::dt( strtotime( substr( $l[0]['id'], 0, 8 ) . ' ' . substr( $l[0]['id'], 9, 6 ) . ' UTC' ) ) ) );
			}
			echo '<p>' . $when . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Partes escapadas arriba.
			if ( is_array( $last ) && empty( $last['full'] ) ) {
				echo '<p class="opro-warning">' . esc_html__( 'Falta la primera copia completa: con la base sola no se puede rehacer el sitio.', 'optimizador-pro' ) . '</p>';
			}
			if ( $job ) {
				$p = OPRO_Remote::progress( $job );
				echo '<p><strong>' . esc_html( $p['text'] . ' · ' . $p['pct'] . '%' ) . '</strong> <button type="button" class="button button-small opro-bk-run" data-kind="remote">' . esc_html__( 'Seguir desde acá', 'optimizador-pro' ) . '</button> ' . self::btn( 'rm_cancel', __( 'Cancelar', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( is_wp_error( $l ) ) {
				echo '<p class="opro-warning">' . esc_html( $l->get_error_message() ) . '</p>';
			} elseif ( $l ) {
				$n = count( array_filter( $l, function ( $b ) { return (bool) strpos( $b['id'], '-full-' ); } ) );
				/* translators: 1: full, 2: database */
				echo '<p>' . esc_html( sprintf( __( 'Afuera hay %1$d completas y %2$d de la base de datos.', 'optimizador-pro' ), $n, count( $l ) - $n ) ) . ' ' . self::btn( 'rm_verify', __( 'Comprobar que se puede abrir', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '<p class="opro-actions">';
			if ( ! $job && ! OPRO_Backup::job() ) {
				echo '<button type="button" class="button button-primary opro-bk-run" data-kind="full">' . esc_html__( 'Hacer y mandar una copia completa ahora', 'optimizador-pro' ) . '</button> ';
			}
			echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=opro_restorer' ), 'opro_restorer' ) ) . '">' . esc_html__( 'Descargar restaurar.php', 'optimizador-pro' ) . '</a> ' . self::btn( 'rm_off', __( 'Apagar', 'optimizador-pro' ), '', __( '¿Dejar de mandar copias afuera? Las que ya están quedan.', 'optimizador-pro' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<details><summary>' . esc_html__( 'Ver la clave de recuperación', 'optimizador-pro' ) . '</summary><p><code>' . esc_html( OPRO_Remote::pass() ) . '</code></p></details>';
		} elseif ( ! empty( $c['tested'] ) && '' !== OPRO_Remote::pass() ) {
			echo '<div class="opro-warning" data-form="rm2"><p><strong>' . esc_html__( 'Guardá esta clave de recuperación fuera del sitio:', 'optimizador-pro' ) . '</strong></p><p><code style="font-size:16px">' . esc_html( OPRO_Remote::pass() ) . '</code></p><p>' . esc_html__( 'Sin ella las copias no se pueden abrir: ni vos, ni GitHub, ni nosotros. Ponela en tu gestor de contraseñas y también en papel. Si solo queda acá, se pierde junto con el sitio.', 'optimizador-pro' ) . '</p>';
			echo '<p><label>' . esc_html__( 'Escribí el último grupo de 5 para confirmar que la guardaste:', 'optimizador-pro' ) . ' <input type="text" name="rm_end" size="8" autocomplete="off"></label> <button type="button" class="button button-primary opro-pr-save" data-op="rm_confirm">' . esc_html__( 'Ya la guardé: activar', 'optimizador-pro' ) . '</button></p></div>';
		}
		$row = function ( $k, $label, $val, $hint = '', $pass = false ) {
			echo '<p><label><strong>' . esc_html( $label ) . '</strong><br><input type="' . ( $pass ? 'password' : 'text' ) . '" class="regular-text" name="rm_' . esc_attr( $k ) . '" value="' . esc_attr( $val ) . '" autocomplete="' . ( $pass ? 'new-password' : 'off' ) . '"></label>' . ( '' !== $hint ? '<br><span class="opro-muted">' . esc_html( $hint ) . '</span>' : '' ) . '</p>';
		};
		$kept = __( 'Guardado. Dejalo vacío para no cambiarlo.', 'optimizador-pro' );
		echo '<details' . ( $c['on'] || ! empty( $c['tested'] ) ? '' : ' open' ) . '><summary><strong>' . esc_html__( 'Dónde se guardan', 'optimizador-pro' ) . '</strong></summary><div data-form="rm">';
		echo '<p><label><input type="radio" name="rm_type" value="github"' . checked( $c['type'], 'github', false ) . '> ' . esc_html__( 'GitHub (repositorio privado): gratis y simple', 'optimizador-pro' ) . '</label><br><label><input type="radio" name="rm_type" value="s3"' . checked( $c['type'], 's3', false ) . '> ' . esc_html__( 'Almacenamiento S3 (Backblaze B2, Cloudflare R2, Amazon): mejor para sitios grandes, y puede bloquear el borrado', 'optimizador-pro' ) . '</label></p>';
		echo '<div class="opro-rm-github"><ol><li>' . esc_html__( 'En GitHub creá un repositorio Private, por ejemplo copias-misitio. Uno por sitio.', 'optimizador-pro' ) . '</li><li>' . esc_html__( 'Settings → Developer settings → Fine-grained tokens → Generate. En Repository access elegí solo ese repositorio y en Permissions → Contents, Read and write.', 'optimizador-pro' ) . '</li><li>' . esc_html__( 'Anotá cuándo vence el token: ese día las copias dejan de salir (te avisamos por correo).', 'optimizador-pro' ) . '</li></ol>';
		$row( 'repo', __( 'Repositorio (usuario/nombre)', 'optimizador-pro' ), $c['repo'] );
		$row( 'token', __( 'Token', 'optimizador-pro' ), '', '' !== $c['token'] ? $kept : '', true );
		echo '<p class="opro-muted">' . esc_html__( 'Quien controle el sitio podría usar este token para borrar las copias. Para que eso no sea posible, usá S3 con el bloqueo de borrado (Object Lock) encendido en el bucket, o bajá una copia a tu computadora cada tanto.', 'optimizador-pro' ) . '</p></div>';
		echo '<div class="opro-rm-s3">';
		$row( 'endpoint', __( 'Dirección del servicio (endpoint)', 'optimizador-pro' ), $c['endpoint'], 'https://s3.us-west-004.backblazeb2.com · https://CUENTA.r2.cloudflarestorage.com' );
		$row( 'region', __( 'Región', 'optimizador-pro' ), $c['region'], __( 'En Cloudflare R2: auto. En Backblaze, la parte del medio de la dirección (us-west-004).', 'optimizador-pro' ) );
		$row( 'bucket', 'Bucket', $c['bucket'] );
		$row( 'key', __( 'Identificador de la clave', 'optimizador-pro' ), $c['key'] );
		$row( 'secret', __( 'Clave secreta', 'optimizador-pro' ), '', '' !== $c['secret'] ? $kept : '', true );
		echo '</div>';
		echo '<p>' . esc_html__( 'Guardar afuera las últimas', 'optimizador-pro' ) . ' <input type="number" class="small-text" min="2" max="60" name="rm_keep_db" value="' . (int) $c['keep_db'] . '"> ' . esc_html__( 'bases y', 'optimizador-pro' ) . ' <input type="number" class="small-text" min="2" max="12" name="rm_keep_full" value="' . (int) $c['keep_full'] . '"> ' . esc_html__( 'completas. Además queda una completa de cada uno de los últimos 3 meses, por si un ataque se descubre tarde.', 'optimizador-pro' ) . '</p>';
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="rm_save">' . esc_html__( 'Guardar y probar la conexión', 'optimizador-pro' ) . '</button></p></div></details></div>';
	}

	/**
	 * Ejecuta una acción de la pestaña.
	 *
	 * @param string $op Acción.
	 * @param string $id Dato.
	 * @return array|WP_Error|null null si no es de esta pestaña.
	 */
	public static function op( $op, $id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- El nonce lo verifica ajax_assist.
		if ( ! OPRO_Admin::can_security() ) {
			$mine = array( 'vg_monitor', 'vg_alerts', 'vg_alerts_off', 'vg_watchdog', 'vg_selfheal', 'mg_report', 'sh_bl_on', 'sh_bl_refresh', 'sh_bl_off', 'sh_hide_on', 'sh_weekly_test', 'mg_save', 'mg_send', 'mg_trust', 'mg_clear', 'mg_reg_off', 'mg_comments_off', 'mg_antispam_on', 'spam_save', 'spam_allow', 'spam_clear', 'fw_save', 'fw_test', 'fw_unban', 'fw_clear', 'headers_on', 'headers_off', 'headers_php_on', 'headers_php_off', 'headers_check', 'vuln_batch', 'phish_scan', 'phish_quar', 'gsb', 'domain', 'dns_check', 'dns_accept', 'bk_save', 'bk_start', 'bk_step', 'bk_cancel', 'bk_delete', 'csp_on', 'csp_off', 'csp_allow', 'csp_clear', 'rm_save', 'rm_confirm', 'rm_off', 'rm_step', 'rm_cancel', 'rm_verify', 'su_start', 'su_step', 'su_save', 'su_back', 'su_auto_on', 'vg_2fa', 'vg_pwned', 'it_fix', 'it_ok' );
			return in_array( $op, $mine, true ) ? new WP_Error( 'opro', __( 'Hace falta poder instalar plugins para usar la protección.', 'optimizador-pro' ) ) : null;
		}
		$post = function ( $k ) {
			return isset( $_POST[ $k ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) : null;
		};
		switch ( $op ) {
			case 'vg_monitor':
				OPRO_Monitor::save_config( array( 'enabled' => true ) );
				$b = OPRO_Monitor::baseline();
				/* translators: %d: files */
				return array( 'changed' => array( sprintf( __( 'Monitor encendido: foto de %d archivos guardada. Revisa cada 6 horas y te avisa por correo.', 'optimizador-pro' ), (int) $b['files'] ) ) );
			case 'vg_alerts':
			case 'vg_alerts_off':
				OPRO_Alerts::set( 'vg_alerts' === $op );
				return array( 'changed' => array( 'vg_alerts' === $op ? __( 'Avisos inmediatos encendidos.', 'optimizador-pro' ) : __( 'Avisos inmediatos apagados.', 'optimizador-pro' ) ) );
			case 'vg_2fa':
			case 'vg_pwned':
				$c = OPRO_Login::config();
				if ( 'vg_2fa' === $op ) {
					$c['force_2fa']   = true;
					$c['force_since'] = time();
				} else {
					$c['pwned'] = true;
				}
				update_option( OPRO_Login::OPTION, $c, true );
				return array( 'changed' => array( 'vg_2fa' === $op ? __( 'Listo: cada administrador tiene 7 días para activar los dos pasos. Empezá por tu cuenta, desde tu perfil.', 'optimizador-pro' ) : __( 'Listo: se revisa la contraseña la próxima vez que cada uno ingrese.', 'optimizador-pro' ) ) );
			case 'su_start':
				if ( ! current_user_can( 'update_plugins' ) || ! current_user_can( 'update_themes' ) ) {
					return new WP_Error( 'opro', __( 'Tu usuario no puede actualizar plugins y temas.', 'optimizador-pro' ) );
				}
				return OPRO_Safeup::start( $id );
			case 'su_step':
				return current_user_can( 'update_plugins' ) ? OPRO_Safeup::step() : new WP_Error( 'opro', __( 'Sin permisos.', 'optimizador-pro' ) );
			case 'su_save':
				OPRO_Safeup::save( array( 'auto' => (bool) $post( 'su_auto' ), 'wait' => (int) $post( 'su_wait' ) ) );
				return array( 'changed' => array( __( 'Guardado.', 'optimizador-pro' ) ) );
			case 'su_auto_on':
				$r = OPRO_Safeup::can_run();
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				OPRO_Safeup::save( array( 'auto' => 1 ) );
				return array( 'changed' => array( __( 'Encendidas: empiezan esta madrugada. Te llega un correo solo si alguna vuelve atrás.', 'optimizador-pro' ) ) );
			case 'su_back':
			case 'it_fix':
				if ( ! current_user_can( 'update_plugins' ) ) {
					return new WP_Error( 'opro', __( 'Sin permisos.', 'optimizador-pro' ) );
				}
				$r = 'su_back' === $op ? OPRO_Safeup::back( $id ) : OPRO_Integrity::repair( $id );
				return is_wp_error( $r ) ? $r : array( 'changed' => array( $r ) );
			case 'it_ok':
				$r = OPRO_Integrity::mark_ok( $id );
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'Listo: no se vuelve a avisar por esos archivos mientras sigan iguales.', 'optimizador-pro' ) ) );
			case 'vg_watchdog':
			case 'vg_selfheal':
				$r = OPRO_Admin::enable_fix( 'vg_watchdog' === $op ? 'watchdog' : 'self_heal' );
				if ( 'vg_watchdog' === $op ) {
					OPRO_Assist::schedule();
				} elseif ( class_exists( 'OPRO_Selfheal' ) ) {
					OPRO_Selfheal::schedule();
				}
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'Activado.', 'optimizador-pro' ) ) );
			case 'mg_report':
				$r = OPRO_Mailguard::report( $id );
				/* translators: %s: list */
				return is_wp_error( $r ) ? $r : array( 'changed' => array( sprintf( __( 'Bloqueados para siempre: %s.', 'optimizador-pro' ), implode( ', ', $r ) ) ) );
			case 'sh_bl_on':
			case 'sh_bl_refresh':
				$r = 'sh_bl_on' === $op ? OPRO_Shield::bl_set( true ) : OPRO_Shield::refresh();
				/* translators: %d: n */
				return is_wp_error( $r ) ? $r : array( 'changed' => array( sprintf( __( 'Listas negras activas: %d redes bloqueadas.', 'optimizador-pro' ), $r['n'] ) ) );
			case 'sh_bl_off':
				OPRO_Shield::bl_set( false );
				return array( 'changed' => array( __( 'Listas negras apagadas.', 'optimizador-pro' ) ) );
			case 'sh_hide_on':
				$r = OPRO_Admin::enable_fix( 'hide_contacts' );
				if ( class_exists( 'OPRO_Cache' ) ) {
					OPRO_Cache::purge_all();
				}
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'Listo: correos y teléfonos ocultos a los bots. Se vació la caché.', 'optimizador-pro' ) ) );
			case 'sh_weekly_test':
				return OPRO_Shield::weekly_send() ? array( 'changed' => array( sprintf( /* translators: %s: email */ __( 'Resumen enviado a %s.', 'optimizador-pro' ), get_option( 'admin_email' ) ) ) ) : new WP_Error( 'opro', __( 'WordPress no pudo enviar el correo (revisá la configuración de correo del sitio).', 'optimizador-pro' ) );
			case 'mg_save':
				$c         = OPRO_Mailguard::config();
				$c['on']   = $post( 'on' ) ? 1 : 0;
				$c['hold'] = $post( 'hold' ) ? 1 : 0;
				update_option( OPRO_Mailguard::OPTION, $c, true );
				return array( 'changed' => array( $c['on'] ? ( $c['hold'] ? __( 'Guardián activo: registra los correos y retiene el spam.', 'optimizador-pro' ) : __( 'Guardián activo: solo registra (no retiene).', 'optimizador-pro' ) ) : __( 'Guardián apagado.', 'optimizador-pro' ) ) );
			case 'mg_send':
				$r = OPRO_Mailguard::release( $id );
				/* translators: %s: subject */
				return is_wp_error( $r ) ? $r : array( 'changed' => array( sprintf( __( 'Enviado: %s', 'optimizador-pro' ), $r ) ) );
			case 'mg_trust':
				$r = OPRO_Mailguard::trust( $id );
				/* translators: %s: source */
				return is_wp_error( $r ) ? $r : array( 'changed' => array( sprintf( __( '"%s" quedó como origen de confianza.', 'optimizador-pro' ), $r ) ) );
			case 'mg_clear':
				delete_option( OPRO_Mailguard::LOG );
				return array( 'changed' => array( __( 'Registro borrado.', 'optimizador-pro' ) ) );
			case 'mg_reg_off':
			case 'mg_comments_off':
			case 'mg_antispam_on':
				return OPRO_Mailguard::close_door( $op );
			case 'spam_save':
				$prev = OPRO_Changes::snapshot_option( OPRO_Antispam::OPTION );
				$in   = array();
				foreach ( array( 'mode', 'trap', 'min_secs', 'max_links', 'words_on', 'words', 'scripts', 'disposable', 'dup', 'rate', 'ban', 'sfs', 'comments', 'register', 'ts_on', 'ts_site', 'ts_secret', 'allow', 'geo_on', 'geo', 'geo_post', 'deny', 'weekly', 'bbcode', 'gmail_dots', 'field_email', 'phone_geo', 'mx_check' ) as $k ) {
					$v = $post( $k );
					if ( null !== $v ) {
						$in[ $k ] = $v;
					}
				}
				$c = OPRO_Antispam::save( $in );
				OPRO_Changes::record(
					__( 'Antispam: ajustes guardados', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => OPRO_Antispam::OPTION,
							'old'    => $prev,
							'new'    => get_option( OPRO_Antispam::OPTION ),
						),
					)
				);
				if ( class_exists( 'OPRO_Cache' ) ) {
					OPRO_Cache::purge_all(); // Las páginas en caché necesitan el script nuevo.
				}
				$m = array(
					'off'   => __( 'Antispam apagado.', 'optimizador-pro' ),
					'log'   => __( 'Antispam en "solo registrar": anota lo que frenaría sin bloquear. Se vació la caché.', 'optimizador-pro' ),
					'block' => __( 'Antispam bloqueando. Se vació la caché.', 'optimizador-pro' ),
				);
				$extra = ( ! empty( $in['ts_on'] ) && ! $c['ts_on'] ) ? ' ' . __( 'Turnstile quedó apagado: faltan las dos claves.', 'optimizador-pro' ) : '';
				return array( 'changed' => array( $m[ $c['mode'] ] . $extra ) );
			case 'spam_allow':
				$r = OPRO_Antispam::allow_entry( absint( $id ) );
				/* translators: %s: email or ip */
				return is_wp_error( $r ) ? $r : array( 'changed' => array( sprintf( __( '%s agregado a "Nunca bloquear".', 'optimizador-pro' ), $r ) ) );
			case 'spam_clear':
				delete_option( OPRO_Antispam::LOG );
				return array( 'changed' => array( __( 'Registro borrado.', 'optimizador-pro' ) ) );
			case 'fw_save':
				$in = array();
				foreach ( array( 'mode', 'rate', 'rate_limit', 'limit_404', 'ban_minutes', 'bots_strict', 'allow_ips', 'skip_urls' ) as $k ) {
					$v = $post( $k );
					if ( null !== $v ) {
						$in[ $k ] = $v;
					}
				}
				foreach ( array( 'rate', 'bots_strict' ) as $k ) {
					$in[ $k ] = ! empty( $in[ $k ] );
				}
				$before = OPRO_Firewall::config();
				$c      = OPRO_Firewall::save( $in );
				OPRO_Changes::record(
					__( 'Firewall: ajustes guardados', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => OPRO_Firewall::OPTION,
							'old'    => $before,
							'new'    => $c,
						),
					)
				);
				$msg = 'block' === $c['mode'] ? __( 'Firewall bloqueando. Probalo con el botón "Probar con un ataque de ejemplo".', 'optimizador-pro' ) : ( 'log' === $c['mode'] ? __( 'Firewall en modo registrar: en unos días revisá el registro y pasalo a Bloquear.', 'optimizador-pro' ) : __( 'Guardado.', 'optimizador-pro' ) );
				return array( 'changed' => array( $msg ) );
			case 'fw_test':
				$t = OPRO_Firewall::self_test();
				$c = OPRO_Firewall::config();
				if ( $t['ok'] ) {
					return array( 'changed' => array( __( 'Funciona: el ataque de ejemplo fue bloqueado (error 403).', 'optimizador-pro' ) ) );
				}
				if ( 'log' === $c['mode'] ) {
					return array( 'changed' => array( __( 'Modo registrar: el ataque de ejemplo pasó, pero quedó anotado en el registro.', 'optimizador-pro' ) ) );
				}
				/* translators: %d: code */
				return new WP_Error( 'opro', sprintf( __( 'El ataque de ejemplo no se bloqueó (respuesta %d). Puede que una caché del hosting responda antes que WordPress, o que el firewall esté en modo "solo registrar".', 'optimizador-pro' ), $t['code'] ) );
			case 'fw_unban':
				OPRO_Firewall::unban( $id );
				return array( 'changed' => array( __( 'IP desbloqueada.', 'optimizador-pro' ) ) );
			case 'fw_clear':
				delete_option( OPRO_Firewall::LOG );
				return array( 'changed' => array( __( 'Registro borrado.', 'optimizador-pro' ) ) );
			case 'headers_on':
			case 'headers_off':
				if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
					return new WP_Error( 'opro', __( 'DISALLOW_FILE_MODS está activo en wp-config.php: el plugin no modifica archivos.', 'optimizador-pro' ) );
				}
				$r = OPRO_Hardening::set( 'headers', 'headers_on' === $op );
				delete_transient( 'opro_hdr_check' );
				return is_wp_error( $r ) ? $r : self::op( 'headers_check', '' );
			case 'headers_php_on':
			case 'headers_php_off':
				OPRO_Firewall::save( array( 'headers_php' => 'headers_php_on' === $op ) );
				OPRO_Cache::purge_all();
				return array( 'changed' => array( __( 'Listo.', 'optimizador-pro' ) ) );
			case 'csp_on':
			case 'csp_off':
				OPRO_CSP::set( 'csp_on' === $op );
				return array( 'changed' => array( 'csp_on' === $op ? __( 'Vigilancia encendida. Recorré tu sitio con la sesión iniciada y volvé en unos minutos.', 'optimizador-pro' ) : __( 'Vigilancia apagada.', 'optimizador-pro' ) ) );
			case 'csp_allow':
				$r = OPRO_CSP::allow( $id );
				/* translators: %s: domain */
				return is_wp_error( $r ) ? $r : array( 'changed' => array( sprintf( __( '%s quedó como conocido.', 'optimizador-pro' ), $r ) ) );
			case 'csp_clear':
				delete_option( OPRO_CSP::LOG );
				return array( 'changed' => array( __( 'Lista vacía.', 'optimizador-pro' ) ) );
			case 'headers_check':
				$h = OPRO_Firewall::check_headers();
				if ( is_wp_error( $h ) ) {
					return $h;
				}
				set_transient( 'opro_hdr_check', $h, DAY_IN_SECONDS );
				$miss = array_keys( array_filter( $h, 'is_null' ) );
				/* translators: %s: list */
				return array( 'changed' => array( $miss ? sprintf( __( 'Faltan: %s', 'optimizador-pro' ), implode( ', ', $miss ) ) : __( 'El sitio envía todos los encabezados de seguridad.', 'optimizador-pro' ) ) );
			case 'vuln_batch':
				return OPRO_Guard::vuln_batch( absint( $id ) );
			case 'phish_scan':
				$r = OPRO_Guard::phishing_scan();
				/* translators: %d: n */
				return array( 'changed' => array( $r['files'] ? sprintf( __( 'Atención: %d posibles páginas de phishing.', 'optimizador-pro' ), count( $r['files'] ) ) : __( 'No se encontraron páginas de phishing.', 'optimizador-pro' ) ) );
			case 'phish_quar':
				$r = OPRO_Security::quarantine( $id );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				$ph = get_option( 'opro_phishing' );
				if ( is_array( $ph ) ) {
					$ph['files'] = array_values(
						array_filter(
							$ph['files'],
							function ( $f ) use ( $id ) {
								return $f['rel'] !== $id;
							}
						)
					);
					update_option( 'opro_phishing', $ph, false );
				}
				return array( 'changed' => array( __( 'Archivo en cuarentena.', 'optimizador-pro' ) ) );
			case 'gsb':
				$r = OPRO_Guard::safe_browsing();
				return is_wp_error( $r ) ? $r : array( 'changed' => array( $r['listed'] ? __( 'Google marcó el sitio como peligroso.', 'optimizador-pro' ) : __( 'Google no tiene el sitio en su lista de peligrosos.', 'optimizador-pro' ) ) );
			case 'domain':
				$r = OPRO_Guard::domain_check();
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				// De paso se guarda la referencia del DNS si no había.
				$cmp = OPRO_Guard::dns_compare();
				if ( ! is_wp_error( $cmp ) ) {
					set_transient( 'opro_dns_cmp', $cmp, DAY_IN_SECONDS );
				}
				return array( 'changed' => array( __( 'Dominio revisado.', 'optimizador-pro' ) ) );
			case 'dns_check':
				$r = OPRO_Guard::dns_compare();
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				set_transient( 'opro_dns_cmp', $r, DAY_IN_SECONDS );
				return array( 'changed' => array( $r['changes'] ? __( 'El DNS cambió: revisá la tarjeta.', 'optimizador-pro' ) : __( 'Sin cambios en el DNS.', 'optimizador-pro' ) ) );
			case 'dns_accept':
				$r = OPRO_Guard::dns_accept();
				delete_transient( 'opro_dns_cmp' );
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'Referencia actualizada.', 'optimizador-pro' ) ) );
			case 'rm_save':
				$in = array();
				foreach ( array( 'type', 'repo', 'token', 'endpoint', 'region', 'bucket', 'key', 'secret', 'keep_db', 'keep_full' ) as $k ) {
					$v = $post( 'rm_' . $k );
					if ( null !== $v ) {
						$in[ $k ] = $v;
					}
				}
				return OPRO_Remote::save( $in );
			case 'rm_confirm':
				return OPRO_Remote::confirm( (string) $post( 'rm_end' ) );
			case 'rm_off':
				OPRO_Remote::off();
				return array( 'changed' => array( __( 'Copias externas apagadas. Las que ya están afuera quedan.', 'optimizador-pro' ) ) );
			case 'rm_step':
				return OPRO_Remote::step();
			case 'rm_cancel':
				OPRO_Remote::cancel();
				return array( 'changed' => array( __( 'Envío cancelado.', 'optimizador-pro' ) ) );
			case 'rm_verify':
				return OPRO_Remote::verify();
			case 'bk_save':
				$in = array();
				foreach ( array( 'db_daily', 'files_weekly', 'weekday', 'keep_db', 'keep_files', 'include_plugins', 'email_db' ) as $k ) {
					$v = $post( $k );
					if ( null !== $v ) {
						$in[ $k ] = $v;
					}
				}
				foreach ( array( 'db_daily', 'files_weekly', 'include_plugins', 'email_db' ) as $k ) {
					$in[ $k ] = ! empty( $in[ $k ] );
				}
				OPRO_Backup::save_config( $in );
				return array( 'changed' => array( __( 'Guardado.', 'optimizador-pro' ) ) );
			case 'bk_start':
				return OPRO_Backup::start( 'full' === $id ? 'full' : 'db', 'manual' );
			case 'bk_step':
				return OPRO_Backup::step();
			case 'bk_cancel':
				OPRO_Backup::cancel();
				return array( 'changed' => array( __( 'Copia cancelada.', 'optimizador-pro' ) ) );
			case 'bk_delete':
				$r = OPRO_Backup::delete( $id );
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'Copia borrada.', 'optimizador-pro' ) ) );
		}
		// phpcs:enable
		return null;
	}
}
