<?php
/**
 * Pantalla de ingreso (v2.16): diseño a medida, ingreso con Google y duración de la sesión.
 *
 * El límite de intentos, los dos pasos y la dirección propia siguen en OPRO_Login; el ingreso con Google pasa por ahí.
 *
 * @package Optimizador_Pro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Diseño del ingreso e ingreso con Google.
 */
class OPRO_Access {

	const OPTION = 'opro_access';
	const SUB    = '_opro_google_sub';
	const COOKIE = 'opro_g';

	/**
	 * Ajustes.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'design'    => 0,
				'layout'    => 'center', // Valores: center, left, right.
				'logo'      => '',
				'logo_w'    => 180,
				'bg'        => '#eef0f6',
				'bg_img'    => '',
				'card'      => '#ffffff',
				'accent'    => '#2f4bdb',
				'radius'    => 12,
				'title'     => '',
				'text'      => '',
				'foot'      => '',
				'hide_back' => 0,
				'hide_lang' => 0,
				'css'       => '',
				'google'    => 0,
				'g_id'      => '',
				'g_secret'  => '',
				'g_first'   => 0, // Google adelante; usuario y contraseña detrás de un enlace.
				'days'      => 0, // Duración de la sesión con "Recuérdame".
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * Limpia el diseño que llega del formulario. También lo usa la vista previa.
	 *
	 * @param array $in Datos sin barras.
	 * @param array $c  Ajustes de partida.
	 * @return array
	 */
	public static function clean( $in, $c ) {
		$g           = function ( $k ) use ( $in ) {
			return isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? $in[ $k ] : '';
		};
		$c['design'] = '' !== $g( 'design' ) ? 1 : 0;
		$c['layout'] = in_array( $g( 'layout' ), array( 'center', 'left', 'right' ), true ) ? $g( 'layout' ) : 'center';
		foreach ( array( 'bg', 'card', 'accent' ) as $k ) {
			$h       = sanitize_hex_color( $g( $k ) );
			$c[ $k ] = $h ? $h : $c[ $k ];
		}
		foreach ( array( 'logo', 'bg_img' ) as $k ) {
			$c[ $k ] = esc_url_raw( trim( $g( $k ) ), array( 'http', 'https' ) );
		}
		$c['logo_w'] = max( 40, min( 400, absint( $g( 'logo_w' ) ) ) );
		$c['radius'] = max( 0, min( 32, absint( $g( 'radius' ) ) ) );
		$c['title']  = sanitize_text_field( $g( 'title' ) );
		$c['text']   = sanitize_textarea_field( $g( 'text' ) );
		$c['foot']   = sanitize_text_field( $g( 'foot' ) );
		foreach ( array( 'hide_back', 'hide_lang' ) as $k ) {
			$c[ $k ] = '' !== $g( $k ) ? 1 : 0;
		}
		if ( current_user_can( 'edit_css' ) ) {
			$c['css'] = trim( wp_strip_all_tags( $g( 'css' ) ) );
		}
		return $c;
	}

	/**
	 * Guarda el ingreso con Google.
	 *
	 * @param array $in Datos sin barras.
	 * @return true|WP_Error
	 */
	public static function save_google( $in ) {
		$c             = self::config();
		$c['g_id']     = isset( $in['g_id'] ) ? trim( sanitize_text_field( $in['g_id'] ) ) : '';
		$sec           = isset( $in['g_secret'] ) ? trim( sanitize_text_field( $in['g_secret'] ) ) : '';
		$c['g_secret'] = '' !== $sec ? OPRO_Tracking::encrypt( $sec ) : $c['g_secret'];
		$c['g_first']  = ! empty( $in['g_first'] ) ? 1 : 0;
		$c['google']   = ! empty( $in['google'] ) ? 1 : 0;
		$err           = null;
		if ( $c['google'] ) {
			if ( ! preg_match( '/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/', $c['g_id'] ) ) {
				$err = new WP_Error( 'opro_ac', __( 'El ID de cliente no parece correcto: termina en .apps.googleusercontent.com.', 'optimizador-pro' ) );
			} elseif ( '' === OPRO_Tracking::decrypt( $c['g_secret'] ) ) {
				$err = new WP_Error( 'opro_ac', __( 'Falta el secreto del cliente.', 'optimizador-pro' ) );
			} elseif ( '' !== self::blocked_by() ) {
				/* translators: %s: plugin */
				$err = new WP_Error( 'opro_ac', sprintf( __( '%s maneja los dos pasos de este sitio y el ingreso con Google los saltearía. Usá los dos pasos de Optimizador Pro o dejá Google apagado.', 'optimizador-pro' ), self::blocked_by() ) );
			}
		}
		if ( $err ) {
			$c['google'] = 0; // Se guardan los datos, pero no se enciende algo que no va a andar.
		}
		update_option( self::OPTION, $c, true );
		return $err ? $err : true;
	}

	/**
	 * Plugin de dos pasos que mira solo el formulario de contraseña.
	 *
	 * @return string
	 */
	public static function blocked_by() {
		$off = OPRO_Login::conflicts();
		return isset( $off['2fa'] ) ? $off['2fa'] : '';
	}

	/**
	 * Duración de la sesión.
	 *
	 * @param int  $len      Segundos.
	 * @param int  $user_id  Usuario.
	 * @param bool $remember Marcó "Recuérdame".
	 * @return int
	 */
	public static function session( $len, $user_id, $remember ) {
		$d = (int) self::config()['days'];
		return $remember && $d ? $d * DAY_IN_SECONDS : $len;
	}

	/* =====================================================================
	 * Diseño
	 * ================================================================== */

	/**
	 * Engancha el diseño y el botón de Google en la pantalla de ingreso.
	 */
	public static function login_init() {
		$c = self::config();
		if ( $c['design'] ) {
			add_action( 'login_enqueue_scripts', array( __CLASS__, 'styles' ), 99 );
			add_filter( 'login_headerurl', 'home_url' );
			add_filter(
				'login_headertext',
				function () {
					return get_bloginfo( 'name' );
				}
			);
			add_filter(
				'login_body_class',
				function ( $k ) {
					$k[] = 'opro-in';
					$k[] = 'opro-in-' . OPRO_Access::config()['layout'];
					return $k;
				}
			);
			add_filter(
				'login_message',
				function ( $m ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo elige si va el saludo.
					$a = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login';
					return ( 'login' === $a ? OPRO_Access::welcome( OPRO_Access::config() ) : '' ) . $m;
				}
			);
			add_action(
				'login_footer',
				function () {
					$f = OPRO_Access::config()['foot'];
					if ( '' !== $f ) {
						echo '<p class="opro-in-foot">' . esc_html( $f ) . '</p>';
					}
				}
			);
			if ( $c['hide_lang'] ) {
				add_filter( 'login_display_language_dropdown', '__return_false' );
			}
		}
		if ( $c['google'] && '' === self::blocked_by() ) {
			add_action( 'login_form', array( __CLASS__, 'button' ), 99 );
			add_action( 'login_enqueue_scripts', array( __CLASS__, 'google_styles' ), 99 );
			add_filter( 'wp_login_errors', array( __CLASS__, 'messages' ) );
		}
	}

	/**
	 * Saludo de arriba del formulario.
	 *
	 * @param array $c Ajustes.
	 * @return string HTML seguro.
	 */
	public static function welcome( $c ) {
		$h  = '' !== $c['title'] ? '<h2 class="opro-in-title">' . esc_html( $c['title'] ) . '</h2>' : '';
		$h .= '' !== $c['text'] ? '<p class="opro-in-text">' . nl2br( esc_html( $c['text'] ) ) . '</p>' : '';
		return $h;
	}

	/**
	 * Color que se lee sobre otro.
	 *
	 * @param string $hex Fondo.
	 * @return string
	 */
	private static function ink( $hex ) {
		$h = ltrim( $hex, '#' );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		$l = 0;
		foreach ( array( array( 0, .2126 ), array( 2, .7152 ), array( 4, .0722 ) ) as $x ) {
			$v  = hexdec( substr( $h, $x[0], 2 ) ) / 255;
			$l += $x[1] * ( $v <= .03928 ? $v / 12.92 : pow( ( $v + .055 ) / 1.055, 2.4 ) );
		}
		return $l > .36 ? '#171c34' : '#ffffff';
	}

	/**
	 * Variables y CSS propio.
	 *
	 * @param array $c Ajustes.
	 * @return string CSS.
	 */
	public static function css( $c ) {
		$u    = function ( $url ) {
			return 'url("' . str_replace( array( '"', '\\', "\n", ')' ), array( '%22', '', '', '%29' ), esc_url_raw( $url ) ) . '")';
		};
		$css  = 'body.opro-in{--in-bg:' . $c['bg'] . ';--in-bg-ink:' . self::ink( $c['bg'] ) . ';--in-card:' . $c['card'] . ';--in-card-ink:' . self::ink( $c['card'] ) . ';--in-accent:' . $c['accent'] . ';--in-accent-ink:' . self::ink( $c['accent'] ) . ';--in-radius:' . (int) $c['radius'] . 'px;--in-logo-w:' . (int) $c['logo_w'] . 'px;';
		$css .= '--in-img:' . ( '' !== $c['bg_img'] ? $u( $c['bg_img'] ) : 'none' ) . '}';
		if ( '' !== $c['logo'] ) {
			$css .= 'body.opro-in #login h1 a{background-image:' . $u( $c['logo'] ) . '}';
		} else {
			$css .= 'body.opro-in #login h1 a{background:none;width:auto;max-width:none;height:auto;max-height:none;text-indent:0;font-size:26px;font-weight:700;line-height:1.25;color:inherit}';
		}
		if ( $c['hide_back'] ) {
			$css .= 'body.opro-in #backtoblog{display:none}';
		}
		return $css . "\n" . str_replace( '</', '<\\/', $c['css'] );
	}

	/**
	 * Estilos en la pantalla de ingreso.
	 */
	public static function styles() {
		wp_enqueue_style( 'opro-ingreso', OPRO_URL . 'assets/ingreso.css', array( 'login' ), OPRO_VERSION );
		wp_add_inline_style( 'opro-ingreso', self::css( self::config() ) );
	}

	/**
	 * Vista previa: la misma pantalla, con lo que hay en el formulario sin guardar.
	 */
	public static function preview() {
		if ( ! OPRO_Updates::can() ) {
			wp_die( esc_html__( 'Sin permisos.', 'optimizador-pro' ), 403 );
		}
		check_admin_referer( 'opro_login_preview' );
		$c           = self::clean( wp_unslash( $_POST ), self::config() );
		$c['design'] = 1;
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		wp_register_style( 'opro-ingreso', OPRO_URL . 'assets/ingreso.css', array( 'login' ), OPRO_VERSION );
		wp_add_inline_style( 'opro-ingreso', self::css( $c ) );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?php esc_html_e( 'Vista previa', 'optimizador-pro' ); ?></title>
		<?php
		wp_print_styles( array( 'opro-ingreso' ) );
		if ( $c['google'] ) {
			self::google_styles();
		}
		?>
</head><body class="login no-js login-action-login wp-core-ui opro-in opro-in-<?php echo esc_attr( $c['layout'] ); ?>">
<div id="login"><h1 class="wp-login-logo"><a href="#"><?php bloginfo( 'name' ); ?></a></h1>
		<?php echo self::welcome( $c ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado en welcome(). ?>
<form id="loginform" onsubmit="return false"><p><label for="user_login"><?php esc_html_e( 'Usuario o correo', 'optimizador-pro' ); ?></label><input type="text" id="user_login" class="input" size="20" autocomplete="off"></p>
<div class="user-pass-wrap"><label for="user_pass"><?php esc_html_e( 'Contraseña', 'optimizador-pro' ); ?></label><div class="wp-pwd"><input type="text" id="user_pass" class="input password-input" size="20" autocomplete="off"></div></div>
		<?php
		if ( $c['google'] ) {
			self::button();
		}
		?>
<p class="forgetmenot"><input type="checkbox" id="rememberme"> <label for="rememberme"><?php esc_html_e( 'Recuérdame', 'optimizador-pro' ); ?></label></p><p class="submit"><input type="button" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Acceder', 'optimizador-pro' ); ?>"></p></form>
<p id="nav"><a href="#"><?php esc_html_e( '¿Has olvidado tu contraseña?', 'optimizador-pro' ); ?></a></p><p id="backtoblog"><a href="#">&larr; <?php bloginfo( 'name' ); ?></a></p></div>
		<?php
		if ( '' !== $c['foot'] ) {
			echo '<p class="opro-in-foot">' . esc_html( $c['foot'] ) . '</p>';
		}
		echo '</body></html>';
		exit;
	}

	/* =====================================================================
	 * Google
	 * ================================================================== */

	/**
	 * Dirección que hay que cargar en Google Cloud.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return add_query_arg( 'opro_google', 'volver', home_url( '/' ) );
	}

	/**
	 * Botón en el formulario.
	 */
	public static function button() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo se conserva el destino; se valida al volver.
		$to  = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		$url = add_query_arg( array_filter( array( 'opro_google' => 'ir', 'a' => rawurlencode( $to ) ) ), home_url( '/' ) );
		echo '<div class="opro-g"><a class="opro-g-btn" href="' . esc_url( $url ) . '"><svg viewBox="0 0 48 48" width="20" height="20" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59a14.5 14.5 0 0 1 0-9.18l-7.98-6.19a24 24 0 0 0 0 21.56l7.98-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>' . esc_html__( 'Ingresar con Google', 'optimizador-pro' ) . '</a></div>';
		if ( self::config()['g_first'] ) {
			echo '<p class="opro-g-other"><button type="button" onclick="document.body.classList.add(\'opro-g-pass\');document.getElementById(\'user_login\').focus()">' . esc_html__( 'Ingresar con usuario y contraseña', 'optimizador-pro' ) . '</button></p>';
			// Sin JavaScript se ve todo el formulario, como siempre.
			echo '<script>document.body.classList.add("opro-g-first");</script>';
		}
	}

	/**
	 * Estilo del botón (también sin diseño a medida).
	 */
	public static function google_styles() {
		echo '<style>body.login .opro-g{clear:both;margin:4px 0 20px}.opro-g-btn{display:flex;align-items:center;justify-content:center;gap:10px;min-height:42px;border:1px solid #747775;border-radius:6px;background:#fff;color:#1f1f1f!important;font-size:14px;font-weight:600;text-decoration:none}.opro-g-btn:hover{background:#f5f7fb}.opro-g-btn:focus-visible{outline:2px solid #2f4bdb;outline-offset:2px}.opro-g-other{display:none;text-align:center;margin:0}.opro-g-other button{border:0;background:none;color:inherit;font:inherit;text-decoration:underline;cursor:pointer}body.opro-g-first:not(.opro-g-pass) #loginform>p:not(.opro-g-other),body.opro-g-first:not(.opro-g-pass) .user-pass-wrap,body.opro-g-first:not(.opro-g-pass) #nav{display:none}body.opro-g-first:not(.opro-g-pass) .opro-g-other{display:block}</style>';
	}

	/**
	 * Errores del ingreso con Google, en palabras simples.
	 *
	 * @param WP_Error $e Errores.
	 * @return WP_Error
	 */
	public static function messages( $e ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo elige un mensaje.
		$k = isset( $_GET['opro_g'] ) ? sanitize_key( wp_unslash( $_GET['opro_g'] ) ) : '';
		$m = array(
			'cancel'  => __( 'Se canceló el ingreso con Google.', 'optimizador-pro' ),
			'expired' => __( 'El ingreso con Google venció. Probá de nuevo.', 'optimizador-pro' ),
			'google'  => __( 'Google no aceptó el pedido. Si se repite, revisá el ID y el secreto en Optimizador Pro → Ingreso.', 'optimizador-pro' ),
			'nouser'  => __( 'Ese correo de Google no puede ingresar a este sitio. Usá el mismo correo de tu cuenta del sitio o pedile acceso al administrador.', 'optimizador-pro' ),
			'link'    => __( 'Por seguridad, la primera vez ingresá con tu contraseña y vinculá Google desde tu perfil.', 'optimizador-pro' ),
			'locked'  => __( 'Demasiados intentos fallidos. Esperá unos minutos y probá de nuevo.', 'optimizador-pro' ),
		);
		if ( isset( $m[ $k ] ) ) {
			$e->add( 'opro_g_' . $k, $m[ $k ] );
		}
		return $e;
	}

	/**
	 * Vuelve al formulario con un mensaje.
	 *
	 * @param string $k Motivo.
	 */
	private static function fail( $k ) {
		wp_safe_redirect( add_query_arg( 'opro_g', $k, wp_login_url() ) );
		exit;
	}

	/**
	 * Ida y vuelta con Google (?opro_google=ir|vincular|volver).
	 */
	public static function google() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
		header( 'Referrer-Policy: no-referrer' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- El pedido se verifica con state, atado al navegador.
		$step = isset( $_GET['opro_google'] ) ? sanitize_key( wp_unslash( $_GET['opro_google'] ) ) : '';
		if ( '' !== self::blocked_by() ) {
			self::fail( 'google' );
		}
		if ( 'volver' === $step ) {
			self::come_back();
		}
		self::go( 'vincular' === $step );
	}

	/**
	 * Manda a Google.
	 *
	 * @param bool $link Vincular la cuenta que tiene la sesión abierta.
	 */
	private static function go( $link ) {
		$uid = 0;
		if ( $link ) {
			$uid = get_current_user_id();
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( ! $uid || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'opro_google_link' ) ) {
				self::fail( 'expired' );
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$to    = isset( $_GET['a'] ) ? esc_url_raw( wp_unslash( $_GET['a'] ) ) : '';
		$state = bin2hex( random_bytes( 24 ) );
		$bind  = bin2hex( random_bytes( 24 ) );
		$nonce = bin2hex( random_bytes( 16 ) );
		$ver   = bin2hex( random_bytes( 32 ) );
		set_transient( 'opro_g_' . hash( 'sha256', $state ), array( 'bind' => hash( 'sha256', $bind ), 'nonce' => $nonce, 'ver' => $ver, 'to' => $to, 'link' => $uid ), 10 * MINUTE_IN_SECONDS );
		self::cookie( $bind, time() + 10 * MINUTE_IN_SECONDS );
		$q = array(
			'client_id'             => self::config()['g_id'],
			'redirect_uri'          => self::redirect_uri(),
			'response_type'         => 'code',
			'scope'                 => 'openid email',
			'state'                 => $state,
			'nonce'                 => $nonce,
			'prompt'                => 'select_account',
			'code_challenge'        => rtrim( strtr( base64_encode( hash( 'sha256', $ver, true ) ), '+/', '-_' ), '=' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			'code_challenge_method' => 'S256',
		);
		wp_redirect( 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( $q, '', '&' ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Cookie que ata el pedido a este navegador.
	 *
	 * @param string $v     Valor.
	 * @param int    $until Vencimiento.
	 */
	private static function cookie( $v, $until ) {
		setcookie( self::COOKIE, $v, array( 'expires' => $until, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => (string) COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	}

	/**
	 * Vuelta de Google: comprueba todo y abre la sesión.
	 */
	private static function come_back() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$state = isset( $_GET['state'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:enable
		$bind = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		$key  = 'opro_g_' . hash( 'sha256', $state );
		$d    = '' !== $state ? get_transient( $key ) : false;
		delete_transient( $key );
		self::cookie( '', time() - DAY_IN_SECONDS );
		if ( ! is_array( $d ) || '' === $bind || ! hash_equals( $d['bind'], hash( 'sha256', $bind ) ) ) {
			self::fail( 'expired' );
		}
		if ( '' === $code ) {
			self::fail( 'cancel' );
		}
		$id = self::identity( $code, $d );
		if ( ! $id ) {
			self::fail( 'google' );
		}
		if ( $d['link'] ) {
			self::link( (int) $d['link'], $id );
		}
		$user = self::user_for( $id );
		if ( is_string( $user ) ) {
			OPRO_Activity::log( 'login_fail', __( 'Google', 'optimizador-pro' ), $id['email'] );
			self::fail( $user );
		}
		self::enter( $user, (string) $d['to'] );
	}

	/**
	 * Cambia el código por la identidad. La respuesta viene directo de Google por https, así que no hace falta revisar
	 * la firma del token (OpenID Connect Core 3.1.3.7); sí para quién es, quién lo dio, cuándo vence y el nonce.
	 *
	 * @param string $code Código.
	 * @param array  $d    Datos del pedido.
	 * @return array|null [ sub, email, own ]
	 */
	private static function identity( $code, $d ) {
		$c = self::config();
		$r = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'body'        => array(
					'code'          => $code,
					'client_id'     => $c['g_id'],
					'client_secret' => OPRO_Tracking::decrypt( $c['g_secret'] ),
					'redirect_uri'  => self::redirect_uri(),
					'grant_type'    => 'authorization_code',
					'code_verifier' => $d['ver'],
				),
			)
		);
		$j = is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		$p = is_array( $j ) && isset( $j['id_token'] ) ? explode( '.', (string) $j['id_token'] ) : array();
		$t = 3 === count( $p ) ? json_decode( (string) base64_decode( strtr( $p[1], '-_', '+/' ) ), true ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! is_array( $t )
			|| ! in_array( $t['iss'] ?? '', array( 'https://accounts.google.com', 'accounts.google.com' ), true )
			|| ( $t['aud'] ?? '' ) !== $c['g_id']
			|| (int) ( $t['exp'] ?? 0 ) < time()
			|| ! is_string( $t['nonce'] ?? null ) || ! hash_equals( $d['nonce'], $t['nonce'] )
			|| empty( $t['sub'] ) || ! is_string( $t['sub'] )
			|| ! in_array( $t['email_verified'] ?? false, array( true, 'true' ), true )
			|| ! is_email( $t['email'] ?? '' ) ) {
			return null;
		}
		$mail = strtolower( $t['email'] );
		return array(
			'sub'   => $t['sub'],
			'email' => $mail,
			// Google responde por el correo solo si es de Gmail o de una empresa con Google Workspace (hd).
			'own'   => (bool) preg_match( '/@(gmail|googlemail)\.com$/', $mail ) || ( ! empty( $t['hd'] ) && strtolower( (string) $t['hd'] ) === substr( strrchr( $mail, '@' ), 1 ) ),
		);
	}

	/**
	 * Usuario que corresponde a una identidad. Nunca crea cuentas.
	 *
	 * @param array $id Identidad.
	 * @return WP_User|string Usuario, o el motivo.
	 */
	private static function user_for( $id ) {
		$l = get_users( array( 'meta_key' => self::SUB, 'meta_value' => $id['sub'], 'number' => 1 ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( $l ) {
			return $l[0];
		}
		$u = get_user_by( 'email', $id['email'] );
		if ( ! $u ) {
			return 'nouser';
		}
		$had = (string) get_user_meta( $u->ID, self::SUB, true );
		if ( '' !== $had ) {
			return 'nouser'; // Esa cuenta ya está vinculada a otro Google.
		}
		if ( ! $id['own'] ) {
			return 'link'; // Pudo registrar en Google un correo que ya no es suyo: tiene que demostrar que es su cuenta.
		}
		update_user_meta( $u->ID, self::SUB, $id['sub'] );
		return $u;
	}

	/**
	 * Vincula Google con la cuenta que tenía la sesión abierta.
	 *
	 * @param int   $uid Usuario.
	 * @param array $id  Identidad.
	 */
	private static function link( $uid, $id ) {
		$back = admin_url( 'profile.php' );
		$l    = get_users( array( 'meta_key' => self::SUB, 'meta_value' => $id['sub'], 'number' => 1, 'exclude' => array( $uid ), 'fields' => 'ID' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( get_current_user_id() !== $uid || $l ) {
			wp_safe_redirect( add_query_arg( 'opro_g', 'no', $back ) . '#opro-google' );
			exit;
		}
		update_user_meta( $uid, self::SUB, $id['sub'] );
		OPRO_Activity::log( 'google', $id['email'], wp_get_current_user()->user_login );
		wp_safe_redirect( add_query_arg( 'opro_g', 'ok', $back ) . '#opro-google' );
		exit;
	}

	/**
	 * Abre la sesión, con los mismos frenos que la contraseña: bloqueos, dos pasos y lo que agreguen otros plugins.
	 *
	 * @param WP_User $user Usuario.
	 * @param string  $to   Destino.
	 */
	private static function enter( $user, $to ) {
		opro_login_late(); // En una visita común la protección todavía no está cargada.
		$c = OPRO_Login::config();
		$r = $c['limit'] ? OPRO_Login::block_locked( $user, $user->user_login ) : $user;
		$r = is_wp_error( $r ) ? $r : apply_filters( 'wp_authenticate_user', $user, '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Es de WordPress.
		$r = is_wp_error( $r ) ? $r : OPRO_Login::twofa_gate( $user );
		if ( ! $r instanceof WP_User ) {
			self::fail( 'locked' );
		}
		$_REQUEST['redirect_to'] = $to; // Lo lee la pantalla de dos pasos.
		$_POST['rememberme']     = 'forever';
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true );
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Es de WordPress.
		$def = $user->has_cap( 'read' ) ? admin_url() : home_url( '/' );
		$to  = $to ? wp_validate_redirect( $to, $def ) : $def;
		$to  = apply_filters( 'login_redirect', $to, $to, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Es de WordPress.
		wp_safe_redirect( $to );
		exit;
	}

	/**
	 * Vincular o desvincular desde el perfil propio.
	 *
	 * @param WP_User $user Usuario.
	 */
	public static function profile( $user ) {
		$on = '' !== (string) get_user_meta( $user->ID, self::SUB, true );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo elige un mensaje.
		$k = isset( $_GET['opro_g'] ) ? sanitize_key( wp_unslash( $_GET['opro_g'] ) ) : '';
		echo '<h2 id="opro-google">' . esc_html__( 'Ingreso con Google (Optimizador Pro)', 'optimizador-pro' ) . '</h2><table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Estado', 'optimizador-pro' ) . '</th><td>';
		wp_nonce_field( 'opro_google_profile', 'opro_google_nonce' );
		if ( 'no' === $k ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'No se pudo vincular: esa cuenta de Google ya la usa otro usuario del sitio.', 'optimizador-pro' ) . '</p></div>';
		}
		if ( $on ) {
			echo '<p><strong>' . esc_html__( 'Vinculada.', 'optimizador-pro' ) . '</strong></p><p><label><input type="checkbox" name="opro_google_off" value="1" /> ' . esc_html__( 'Desvincular al guardar el perfil', 'optimizador-pro' ) . '</label></p>';
		} else {
			echo '<p><a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( 'opro_google', 'vincular', home_url( '/' ) ), 'opro_google_link' ) ) . '">' . esc_html__( 'Vincular mi cuenta de Google', 'optimizador-pro' ) . '</a></p>';
		}
		echo '</td></tr></table>';
	}

	/**
	 * Desvincular.
	 *
	 * @param int $user_id Usuario.
	 */
	public static function profile_save( $user_id ) {
		if ( empty( $_POST['opro_google_off'] ) || ! isset( $_POST['opro_google_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['opro_google_nonce'] ) ), 'opro_google_profile' ) || get_current_user_id() !== (int) $user_id ) {
			return;
		}
		delete_user_meta( $user_id, self::SUB );
	}
}
