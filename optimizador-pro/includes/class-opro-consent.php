<?php
/**
 * Consent Mode v2 de Google (v2.7): Analytics, Tag Manager y el píxel de Meta respetan el consentimiento de cookies.
 * El plugin no trae un banner propio: se conecta con el que ya tenga el sitio (CookieYes, Cookiebot, Complianz,
 * Real Cookie Banner o cualquiera compatible con la WP Consent API).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Consentimiento.
 */
class OPRO_Consent {

	const OPTION = 'opro_consent';

	/**
	 * Países donde rige el consentimiento previo (EEE, Reino Unido y Suiza).
	 *
	 * @return array
	 */
	public static function eea() {
		return array( 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'IS', 'LI', 'NO', 'GB', 'CH' );
	}

	/**
	 * Configuración.
	 *
	 * @return array [ mode: off|eea|all ]
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge( array( 'mode' => 'off' ), is_array( $c ) ? $c : array() );
	}

	/**
	 * Gestor de cookies detectado.
	 *
	 * @return string Nombre o ''.
	 */
	public static function cmp() {
		if ( defined( 'CLI_VERSION' ) || defined( 'CKY_APP_VERSION' ) || class_exists( 'CookieYes\\Lite\\Includes\\Plugin' ) ) {
			return 'CookieYes';
		}
		if ( defined( 'COOKIEBOT_PLUGIN_VERSION' ) || class_exists( 'cybot\\cookiebot\\Cookiebot_WP' ) || defined( 'CYBOT_COOKIEBOT_VERSION' ) ) {
			return 'Cookiebot';
		}
		if ( defined( 'cmplz_version' ) || defined( 'CMPLZ_VERSION' ) ) {
			return 'Complianz';
		}
		if ( defined( 'RCB_VERSION' ) ) {
			return 'Real Cookie Banner';
		}
		if ( function_exists( 'wp_has_consent' ) ) {
			return 'WP Consent API';
		}
		return '';
	}

	/**
	 * ¿El gestor ya emite Consent Mode por su cuenta? (Complianz, Cookiebot y Real Cookie Banner lo hacen).
	 *
	 * @return bool
	 */
	public static function cmp_handles_it() {
		return in_array( self::cmp(), array( 'Complianz', 'Cookiebot', 'Real Cookie Banner' ), true );
	}

	/**
	 * Ganchos.
	 */
	public static function init() {
		$c = self::config();
		if ( 'off' === $c['mode'] ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'head' ), 0 ); // Antes de Tag Manager (2) y de la medición (3).
	}

	/**
	 * Estado por defecto y puentes con los gestores de cookies.
	 */
	public static function head() {
		if ( is_admin() ) {
			return;
		}
		$c       = self::config();
		$handled = self::cmp_handles_it();
		$def     = array(
			'ad_storage'            => 'denied',
			'ad_user_data'          => 'denied',
			'ad_personalization'    => 'denied',
			'analytics_storage'     => 'denied',
			'functionality_storage' => 'granted',
			'security_storage'      => 'granted',
			'wait_for_update'       => 500,
		);
		if ( 'eea' === $c['mode'] ) {
			$def['region'] = self::eea();
		}
		$js = 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}';
		if ( ! $handled ) {
			// El gestor de cookies no emite Consent Mode: el plugin pone el estado inicial.
			$js .= 'gtag("consent","default",' . wp_json_encode( $def ) . ');gtag("set","ads_data_redaction",true);';
		}
		// Para el píxel de Meta y la API de conversiones (los lee el script de medición).
		// "Solo Europa": el navegador no sabe el país; se usa la zona horaria (Google sí resuelve la región por su cuenta).
		$js .= 'all' === $c['mode'] ? 'window.oproCM={ad:false};' : 'var oproTz="";try{oproTz=Intl.DateTimeFormat().resolvedOptions().timeZone||""}catch(e){}window.oproCM={ad:/^(Europe\\/|Atlantic\\/(Reykjavik|Canary|Madeira|Azores|Faroe))/.test(oproTz)?false:null};';
		$js .= 'function oproUpd(an,ad){var g=function(v){return v?"granted":"denied"};'
			. ( $handled ? '' : 'gtag("consent","update",{analytics_storage:g(an),ad_storage:g(ad),ad_user_data:g(ad),ad_personalization:g(ad)});' )
			. 'window.oproCM.ad=!!ad;if(window.fbq){fbq("consent",ad?"grant":"revoke")}}';
		// WP Consent API (Complianz, CookieYes, Real Cookie Banner y otros la implementan).
		$js .= 'document.addEventListener("wp_listen_for_consent_change",function(){if(window.wp_has_consent){oproUpd(wp_has_consent("statistics"),wp_has_consent("marketing"))}});'
			. 'if(window.wp_has_consent&&window.consent_api_get_cookie){try{oproUpd(wp_has_consent("statistics"),wp_has_consent("marketing"))}catch(e){}}';
		// CookieYes.
		$js .= 'document.addEventListener("cookieyes_consent_update",function(e){var a=(e.detail&&e.detail.accepted)||[];oproUpd(a.indexOf("analytics")>-1,a.indexOf("advertisement")>-1)});';
		// Cookiebot.
		$js .= 'window.addEventListener("CookiebotOnConsentReady",function(){var c=window.Cookiebot&&Cookiebot.consent;if(c)oproUpd(!!c.statistics,!!c.marketing)});';
		echo '<script id="opro-consent" data-no-optimize="1" data-opro-keep="1">' . $js . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Código fijo con wp_json_encode.
	}

	/**
	 * Guarda.
	 *
	 * @param string $mode off|eea|all.
	 * @return array
	 */
	public static function save( $mode ) {
		$mode = in_array( $mode, array( 'off', 'eea', 'all' ), true ) ? $mode : 'off';
		$old  = OPRO_Changes::snapshot_option( self::OPTION );
		update_option( self::OPTION, array( 'mode' => $mode ), true );
		OPRO_Changes::record(
			__( 'Consent Mode de Google', 'optimizador-pro' ),
			'options',
			array(
				array(
					'option' => self::OPTION,
					'old'    => $old,
					'new'    => OPRO_Changes::snapshot_option( self::OPTION ),
				),
			)
		);
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		$msg = array( 'off' === $mode ? __( 'Consent Mode apagado.', 'optimizador-pro' ) : __( 'Listo: Analytics, Tag Manager y el píxel esperan el consentimiento.', 'optimizador-pro' ) );
		if ( 'off' !== $mode && '' === self::cmp() ) {
			$msg[] = __( 'Ojo: no detecté un banner de cookies. Sin banner, los visitantes alcanzados no pueden aceptar y Analytics solo recibe datos modelados. Instalá uno (CookieYes y Complianz tienen versión gratis).', 'optimizador-pro' );
		}
		return array( 'changed' => $msg );
	}

	/**
	 * Tarjeta para la pestaña Medición.
	 */
	public static function card() {
		$c   = self::config();
		$cmp = self::cmp();
		echo '<div class="opro-card" id="opro-consent"><h3>' . esc_html__( 'Consentimiento de cookies (Consent Mode v2 de Google)', 'optimizador-pro' ) . '</h3>';
		echo '<p class="opro-muted">' . esc_html__( 'En Europa (y en algunos otros países) Analytics, Google Ads y el píxel de Meta solo pueden usar cookies si el visitante acepta. Con Consent Mode, Google sigue midiendo de forma anónima a quien no acepta y Ads no pierde las conversiones de esos visitantes. Hace falta un banner de cookies; el plugin se conecta con el que tengas.', 'optimizador-pro' ) . '</p>';
		/* translators: %s: plugin */
		echo '<p>' . ( '' !== $cmp ? '<span class="opro-good">✓ ' . esc_html( sprintf( __( 'Banner detectado: %s', 'optimizador-pro' ), $cmp ) ) . '</span>' . ( self::cmp_handles_it() ? ' <span class="opro-muted">' . esc_html__( '(ya pone el estado inicial; el plugin solo ajusta el píxel de Meta)', 'optimizador-pro' ) . '</span>' : '' ) : '<span class="opro-warn">' . esc_html__( 'No detecté un banner de cookies (CookieYes, Cookiebot, Complianz, Real Cookie Banner o compatible con WP Consent API).', 'optimizador-pro' ) . '</span>' ) . '</p>';
		echo '<div data-form class="opro-fields opro-fields-col">';
		$opts = array(
			'off' => __( 'Apagado (no se pide consentimiento)', 'optimizador-pro' ),
			'eea' => __( 'Solo para visitantes de Europa, Reino Unido y Suiza (recomendado si no vendés allá)', 'optimizador-pro' ),
			'all' => __( 'Para todos los visitantes', 'optimizador-pro' ),
		);
		foreach ( $opts as $k => $l ) {
			echo '<label class="opro-inline"><input type="radio" name="mode" value="' . esc_attr( $k ) . '" ' . checked( $c['mode'], $k, false ) . '> ' . esc_html( $l ) . '</label>';
		}
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="consent_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div>';
		echo '<p class="opro-muted">' . esc_html__( 'En Argentina y Latinoamérica no es obligatorio el consentimiento previo, pero conviene si tenés visitas o clientes de Europa, o si usás Google Ads con remarketing.', 'optimizador-pro' ) . '</p></div>';
	}
}
