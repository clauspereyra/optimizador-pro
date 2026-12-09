<?php
/**
 * Registro de errores de JavaScript de los visitantes (muestreo, sin datos personales).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Anota los errores reales del navegador para verlos en el Asistente.
 */
class OPRO_JsErrors {

	const OPTION = 'opro_jserr';
	const MAX    = 100;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_opro_jserr', array( __CLASS__, 'receive' ) );
		add_action( 'wp_ajax_nopriv_opro_jserr', array( __CLASS__, 'receive' ) );
		if ( OPRO_Settings::on( 'js_errors' ) && ! is_admin() ) {
			add_action( 'wp_head', array( __CLASS__, 'script' ), 1 );
		}
	}

	/**
	 * Script mínimo: 10% de las visitas (todas si hay sesión), máximo 5 errores por página, envío al salir.
	 */
	public static function script() {
		if ( is_customize_preview() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$rate = is_user_logged_in() ? 1 : 0.1;
		$url  = admin_url( 'admin-ajax.php?action=opro_jserr' );
		echo '<script id="opro-jserr" data-no-delay data-opro-keep>(function(){if(Math.random()>' . esc_js( (string) $rate ) . ')return;var q=[],seen={},u=' . wp_json_encode( $url ) . ';function add(o){var k=o.m+"|"+o.s+"|"+o.l;if(seen[k]||q.length>4)return;seen[k]=1;o.p=location.pathname;q.push(o);}window.addEventListener("error",function(e){var t=e.target;if(t&&t!==window&&(t.src||t.href)){add({m:"404/bloqueado: "+t.tagName.toLowerCase(),s:String(t.src||t.href).slice(0,300),l:0});return;}add({m:String(e.message||"").slice(0,300),s:String(e.filename||"").slice(0,300),l:e.lineno||0});},true);window.addEventListener("unhandledrejection",function(e){var r=e.reason;add({m:"Promesa: "+String(r&&r.message?r.message:r).slice(0,280),s:String(r&&r.stack?(r.stack.match(/https?:\/\/[^\s)]+/)||[""])[0]:"").slice(0,300),l:0});});function send(){if(!q.length)return;var d=JSON.stringify(q);q=[];try{navigator.sendBeacon?navigator.sendBeacon(u,new Blob([d],{type:"text/plain"})):fetch(u,{method:"POST",body:d,keepalive:true});}catch(x){}}document.addEventListener("visibilitychange",function(){if(document.visibilityState==="hidden")send();});setTimeout(send,15000);})();</script>' . "\n";
	}

	/**
	 * Recibe los errores (pedido anónimo: validado, limitado por IP y recortado).
	 */
	public static function receive() {
		if ( ! OPRO_Settings::on( 'js_errors' ) ) {
			wp_die( '', '', array( 'response' => 204 ) );
		}
		$ip  = class_exists( 'OPRO_Activity' ) ? OPRO_Activity::ip() : '';
		$key = 'opro_jsr_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n > 10 ) {
			wp_die( '', '', array( 'response' => 204 ) );
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		$raw  = file_get_contents( 'php://input', false, null, 0, 8000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$list = json_decode( (string) $raw, true );
		if ( ! is_array( $list ) ) {
			wp_die( '', '', array( 'response' => 204 ) );
		}
		$log = get_option( self::OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( preg_match( '/bot|crawl|spider|lighthouse|headless|pagespeed/i', $ua ) ) {
			wp_die( '', '', array( 'response' => 204 ) );
		}
		$dev = preg_match( '/Mobi|Android|iPhone/i', $ua ) ? 'móvil' : 'computadora';
		foreach ( array_slice( $list, 0, 5 ) as $e ) {
			if ( ! is_array( $e ) ) {
				continue;
			}
			// Las extensiones del navegador no son errores del sitio.
			if ( preg_match( '#^(chrome|moz|safari|safari-web)-extension://#', (string) ( $e['s'] ?? '' ) ) ) {
				continue;
			}
			$m = substr( sanitize_text_field( (string) ( $e['m'] ?? '' ) ), 0, 300 );
			$s = substr( esc_url_raw( (string) ( $e['s'] ?? '' ) ), 0, 300 );
			$l = absint( $e['l'] ?? 0 );
			$p = substr( sanitize_text_field( (string) ( $e['p'] ?? '' ) ), 0, 150 );
			if ( '' === $m || preg_match( '/^(ResizeObserver loop|Script error\.?$)/i', $m ) && '' === $s ) {
				continue;
			}
			$k = md5( $m . '|' . preg_replace( '/\?.*$/', '', $s ) . '|' . $l );
			if ( isset( $log[ $k ] ) ) {
				$log[ $k ]['count']++;
				$log[ $k ]['last'] = time();
				$log[ $k ]['dev'][ $dev ] = 1;
				if ( count( $log[ $k ]['pages'] ) < 5 && ! in_array( $p, $log[ $k ]['pages'], true ) ) {
					$log[ $k ]['pages'][] = $p;
				}
			} else {
				$log[ $k ] = array(
					'msg'   => $m,
					'src'   => $s,
					'line'  => $l,
					'pages' => array( $p ),
					'count' => 1,
					'first' => time(),
					'last'  => time(),
					'dev'   => array( $dev => 1 ),
				);
			}
		}
		if ( count( $log ) > self::MAX ) {
			uasort(
				$log,
				function ( $a, $b ) {
					return $b['last'] - $a['last'];
				}
			);
			$log = array_slice( $log, 0, self::MAX, true );
		}
		update_option( self::OPTION, $log, false );
		if ( ! get_option( 'opro_jserr_start' ) ) {
			update_option( 'opro_jserr_start', time(), false );
		}
		wp_die( '', '', array( 'response' => 204 ) );
	}

	/**
	 * Errores registrados, con el culpable y qué hacer.
	 *
	 * @return array
	 */
	public static function all() {
		$log = get_option( self::OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		uasort(
			$log,
			function ( $a, $b ) {
				return $b['count'] - $a['count'];
			}
		);
		$names   = class_exists( 'OPRO_Weight' ) ? OPRO_Weight::plugin_names() : array();
		$changes = class_exists( 'OPRO_Changes' ) ? OPRO_Changes::all() : array();
		$start   = (int) get_option( 'opro_jserr_start', 0 );
		foreach ( $log as $k => $e ) {
			$log[ $k ]['culprit'] = self::culprit( $e['src'], $names );
			$log[ $k ]['hint']    = self::hint( $e );
			// ¿Empezó justo después de un cambio hecho con el plugin?
			$log[ $k ]['after'] = '';
			foreach ( $changes as $c ) {
				// Solo cuenta si el registro ya estaba andando antes del cambio.
				if ( empty( $c['undone'] ) && $start && $c['time'] > $start && $c['time'] <= $e['first'] && $e['first'] - $c['time'] < DAY_IN_SECONDS ) {
					$log[ $k ]['after'] = $c['label'];
					break;
				}
			}
		}
		return $log;
	}

	/**
	 * Quién es el dueño del archivo.
	 *
	 * @param string $src   URL.
	 * @param array  $names Plugins.
	 * @return string
	 */
	public static function culprit( $src, $names ) {
		if ( '' === $src ) {
			return __( 'Código en línea de la página (pestaña Código, widget HTML o un plugin)', 'optimizador-pro' );
		}
		if ( preg_match( '#/plugins/([^/]+)/#', $src, $m ) ) {
			$slug = sanitize_key( $m[1] );
			return isset( $names[ $slug ] ) ? $names[ $slug ] : $slug;
		}
		if ( preg_match( '#/themes/([^/]+)/#', $src, $m ) ) {
			/* translators: %s: theme */
			return sprintf( __( 'Tema: %s', 'optimizador-pro' ), $m[1] );
		}
		if ( false !== strpos( $src, '/wp-includes/' ) ) {
			return 'WordPress';
		}
		$host = wp_parse_url( $src, PHP_URL_HOST );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( $host && $home && preg_replace( '/^www\./', '', $host ) !== preg_replace( '/^www\./', '', $home ) ) {
			/* translators: %s: host */
			return sprintf( __( 'Externo: %s', 'optimizador-pro' ), $host );
		}
		if ( preg_match( '#/uploads/(elementor|premium-addons-elementor)/#', $src, $m ) ) {
			return 'elementor' === $m[1] ? 'Elementor' : 'Premium Addons';
		}
		return __( 'Archivo del sitio', 'optimizador-pro' );
	}

	/**
	 * Qué hacer en los casos conocidos.
	 *
	 * @param array $e Error.
	 * @return string
	 */
	public static function hint( $e ) {
		$m = $e['msg'];
		$s = $e['src'];
		if ( 0 === strpos( $m, '404/bloqueado' ) ) {
			return __( 'Un archivo que la página pide no existe o lo bloqueó el navegador. Buscá la dirección en Asistente → ¿De dónde sale esto? y corregila o borrala.', 'optimizador-pro' );
		}
		if ( preg_match( '/opacity|motion|scroll/i', $m ) && preg_match( '#/(pro-elements|elementor-pro)/#', $s ) ) {
			return __( 'Efectos de movimiento de Elementor mal configurados: en Elementor buscá elementos con Avanzado → Efectos de movimiento → Efectos de desplazamiento y revisá que cada efecto tenga sus valores (o desactivalo y volvé a activarlo).', 'optimizador-pro' );
		}
		if ( preg_match( '/(jQuery|\$) is not defined|jQuery is not a function/i', $m ) ) {
			return __( 'Un script necesita jQuery y se ejecutó antes que jQuery. Suele pasar al diferir o retrasar scripts: agregá ese script a "No diferir estos scripts" (Optimizaciones → ajustes avanzados) o sacalo de la lista de retraso.', 'optimizador-pro' );
		}
		if ( preg_match( '/is not defined|is not a function|Cannot read prop/i', $m ) && OPRO_Settings::on( 'delay_third' ) ) {
			return __( 'Si empezó al activar "Retrasar scripts" o "Diferir JavaScript", abrí esa página con ?opro_nodelay=1: si el error desaparece, agregá el script a las excepciones.', 'optimizador-pro' );
		}
		if ( preg_match( '/^Promesa:/i', $m ) ) {
			return __( 'Una operación en segundo plano falló (por ejemplo, una carga externa). Si no afecta lo que se ve, se puede ignorar.', 'optimizador-pro' );
		}
		return '';
	}

	/**
	 * Borra el registro.
	 */
	public static function clear() {
		delete_option( self::OPTION );
		delete_option( 'opro_jserr_start' );
	}
}
