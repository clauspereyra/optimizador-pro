<?php
/**
 * Pestaña Medición: estadísticas (Analytics y Search Console), códigos de Google, píxel de Meta y eventos.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pantalla y acciones de Medición.
 */
class OPRO_Admin_Measure {

	/**
	 * Botón (lo maneja el JS genérico del Asistente).
	 *
	 * @param string $op      Acción.
	 * @param string $label   Texto.
	 * @param string $id      Dato.
	 * @param bool   $primary Principal.
	 * @return string
	 */
	private static function btn( $op, $label, $id = '', $primary = false ) {
		return '<button type="button" class="button button-small ' . ( $primary ? 'button-primary ' : '' ) . 'opro-as-op" data-op="' . esc_attr( $op ) . '" data-id="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</button>';
	}

	/**
	 * Número abreviado.
	 *
	 * @param float $n   Número.
	 * @param int   $dec Decimales.
	 * @return string
	 */
	private static function num( $n, $dec = 0 ) {
		return number_format_i18n( $n, $dec );
	}

	/**
	 * Variación porcentual.
	 *
	 * @param float $now    Actual.
	 * @param float $before Anterior.
	 * @param bool  $lower  Menos es mejor (posición en Google).
	 * @return string HTML.
	 */
	private static function delta( $now, $before, $lower = false ) {
		if ( ! $before ) {
			return '';
		}
		$p  = ( $now - $before ) / $before * 100;
		$up = $lower ? $p < 0 : $p > 0;
		if ( abs( $p ) < 0.5 ) {
			return '<span class="opro-muted">=</span>';
		}
		return '<span class="' . ( $up ? 'opro-good' : 'opro-warning-text' ) . '">' . ( $p > 0 ? '▲' : '▼' ) . ' ' . esc_html( self::num( abs( $p ) ) ) . '%</span>';
	}

	/**
	 * Tarjeta de un número.
	 *
	 * @param string $label  Texto.
	 * @param string $value  Valor.
	 * @param string $delta  HTML de variación.
	 * @return string
	 */
	private static function stat( $label, $value, $delta = '' ) {
		return '<div class="opro-stat"><span>' . esc_html( $label ) . '</span><strong>' . esc_html( $value ) . '</strong>' . ( $delta ? '<small>' . $delta . '</small>' : '' ) . '</div>';
	}

	/**
	 * Gráfico de líneas mínimo.
	 *
	 * @param array  $points Valores.
	 * @param array  $labels Fechas (primera y última).
	 * @param string $color  Color.
	 * @return string
	 */
	private static function chart( $points, $labels, $color = '#2271b1' ) {
		$n = count( $points );
		if ( $n < 2 ) {
			return '';
		}
		$w   = 640;
		$h   = 140;
		$max = max( 1, max( $points ) );
		$pts = array();
		foreach ( array_values( $points ) as $i => $v ) {
			$pts[] = round( 8 + $i * ( $w - 16 ) / ( $n - 1 ) ) . ',' . round( 10 + ( 1 - $v / $max ) * ( $h - 34 ) );
		}
		$area = '8,' . ( $h - 24 ) . ' ' . implode( ' ', $pts ) . ' ' . ( $w - 8 ) . ',' . ( $h - 24 );
		return '<svg class="opro-psi-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-hidden="true"><polygon fill="' . esc_attr( $color ) . '" fill-opacity="0.08" points="' . esc_attr( $area ) . '"/><polyline fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="2.5" points="' . esc_attr( implode( ' ', $pts ) ) . '"/><text x="8" y="' . ( $h - 6 ) . '" font-size="11" fill="#646970">' . esc_html( $labels[0] ) . '</text><text x="' . ( $w - 8 ) . '" y="' . ( $h - 6 ) . '" font-size="11" fill="#646970" text-anchor="end">' . esc_html( $labels[1] ) . '</text><text x="' . ( $w - 8 ) . '" y="12" font-size="11" fill="#646970" text-anchor="end">' . esc_html( self::num( $max ) ) . '</text></svg>';
	}

	/**
	 * Fecha AAAAMMDD o AAAA-MM-DD → dd/mm.
	 *
	 * @param string $d Fecha.
	 * @return string
	 */
	private static function dm( $d ) {
		$d = str_replace( '-', '', (string) $d );
		return substr( $d, 6, 2 ) . '/' . substr( $d, 4, 2 );
	}

	/* =====================================================================
	 * Pantalla
	 * ================================================================== */

	/**
	 * Pestaña completa.
	 */
	public static function render() {
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 28; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$days = in_array( $days, array( 7, 28, 90 ), true ) ? $days : 28;
		$guard = get_option( 'opro_trk_guard' );
		if ( ! is_array( $guard ) || time() - (int) $guard['time'] > 12 * HOUR_IN_SECONDS ) {
			OPRO_Tracking::refresh_guard();
		}
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Medición', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Google Analytics y el píxel de Facebook bien instalados, sin frenar la página, y los contactos (formularios, WhatsApp, teléfono y email) medidos solos. Empezá por la configuración automática.', 'optimizador-pro' ) . '</p></div></div>';
		echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';
		self::render_quick();
		self::render_simple();
		OPRO_Consent::card(); // v2.7.
		if ( OPRO_Google::connected() ) {
			self::render_stats( $days );
		} else {
			self::render_sitekit_note();
		}
		echo '<details class="opro-card opro-advanced" id="opro-me-adv"' . ( isset( $_GET['adv'] ) ? ' open' : '' ) . '><summary><strong>' . esc_html__( 'Opciones avanzadas', 'optimizador-pro' ) . '</strong> <span class="opro-muted">' . esc_html__( 'Tag Manager, API de conversiones de Meta, qué se mide y ver estadísticas acá sin Site Kit', 'optimizador-pro' ) . '</span></summary>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		self::render_google();
		self::render_meta();
		self::render_events();
		self::render_connect();
		echo '</details>';
	}

	/**
	 * Configuración automática: lo que ya está instalado en el sitio.
	 */
	private static function render_quick() {
		$found = get_transient( 'opro_trk_detect' );
		if ( ! is_array( $found ) ) {
			$found = OPRO_Tracking::detect();
			set_transient( 'opro_trk_detect', $found, 10 * MINUTE_IN_SECONDS );
		}
		$c     = OPRO_Tracking::config();
		$mine  = array_filter( array( $c['ga4_on'] ? $c['ga4_id'] : '', $c['px_on'] ? $c['px_id'] : '', OPRO_Settings::on( 'gtm' ) ? OPRO_Settings::get( 'gtm_id' ) : '' ) );
		$names = array(
			'ga4'   => 'Google Analytics',
			'gtm'   => 'Google Tag Manager',
			'pixel' => __( 'Píxel de Facebook', 'optimizador-pro' ),
		);
		$new = array_filter(
			$found,
			function ( $f ) use ( $mine ) {
				return ! in_array( $f['id'], $mine, true );
			}
		);
		echo '<div class="opro-card" id="opro-me-quick"><h2>' . esc_html__( 'Configuración automática', 'optimizador-pro' ) . '</h2>';
		if ( ! $found ) {
			echo '<p>' . esc_html__( 'No encontramos códigos de Google ni de Facebook instalados en este sitio. Completá los casilleros de abajo: el botón "¿Dónde lo encuentro?" te lleva directo.', 'optimizador-pro' ) . '</p>';
		} elseif ( ! $new && $mine ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Todo lo que encontramos ya lo está midiendo Optimizador Pro.', 'optimizador-pro' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Encontramos esto ya instalado en tu sitio:', 'optimizador-pro' ) . '</p><table class="opro-suggest"><tbody>';
			foreach ( $found as $f ) {
				echo '<tr><td><strong>' . esc_html( $names[ $f['type'] ] ) . '</strong></td><td><code>' . esc_html( $f['id'] ) . '</code></td><td class="opro-muted">' . esc_html( implode( ', ', $f['sources'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
			$pp = OPRO_Tracking::proposal( $found );
			$use = array_filter( array( $pp['ga4'] && ! $pp['in_gtm'] ? 'Google Analytics ' . $pp['ga4'] : '', $pp['gtm'] ? 'Tag Manager ' . $pp['gtm'] : '', $pp['pixel'] ? __( 'píxel', 'optimizador-pro' ) . ' ' . $pp['pixel'] : '' ) );
			if ( $use ) {
				/* translators: %s: list */
				echo '<p><strong>' . esc_html( sprintf( __( 'Se va a usar: %s.', 'optimizador-pro' ), implode( ' · ', $use ) ) ) . '</strong></p>';
			}
			echo '<p>' . self::btn( 'trk_auto', __( 'Sí, usar estos', 'optimizador-pro' ), '', true ) . ' <span class="opro-muted">' . esc_html__( 'Optimizador Pro pasa a instalar los códigos (sin frenar el sitio), activa la medición de formularios, WhatsApp y teléfono, y apaga los códigos repetidos. Se puede deshacer desde el historial.', 'optimizador-pro' ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '<p>' . self::btn( 'trk_redetect', __( 'Buscar de nuevo', 'optimizador-pro' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Lo mínimo: dos casilleros.
	 */
	private static function render_simple() {
		$c = OPRO_Tracking::config();
		echo '<div class="opro-card" id="opro-me-simple"><h2>' . esc_html__( 'Google Analytics y píxel de Facebook', 'optimizador-pro' ) . '</h2><div data-form="trk"><input type="hidden" name="simple" value="1">';
		echo '<p class="opro-muted">' . esc_html__( 'Pegá el ID (o el código completo que te dan, el plugin saca el ID solo). Con eso ya se miden las visitas, los formularios enviados y los clics en WhatsApp, teléfono y email. Para dejar de medir, borralo y guardá.', 'optimizador-pro' ) . '</p>';
		echo '<p><label><strong>Google Analytics</strong><br><input type="text" name="ga4_id" value="' . esc_attr( $c['ga4_id'] ) . '" placeholder="G-XXXXXXXXXX" class="regular-text code"></label></p>';
		echo '<details class="opro-help"><summary>' . esc_html__( '¿Dónde lo encuentro?', 'optimizador-pro' ) . '</summary><ol>';
		echo '<li>' . wp_kses( __( 'Abrí <a href="https://analytics.google.com/analytics/web/" target="_blank" rel="noopener">Google Analytics</a> con el correo de la empresa.', 'optimizador-pro' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ) . '</li>';
		echo '<li>' . esc_html__( 'Abajo a la izquierda tocá el engranaje "Administrar" → "Flujos de datos" → tu sitio web.', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'Copiá el "ID de medición" (empieza con G-) y pegalo acá.', 'optimizador-pro' ) . '</li>';
		echo '</ol><p class="opro-muted">' . esc_html__( '¿No tenés Analytics? En la misma página tocá "Empezar a medir": te pide el nombre del sitio y al final te muestra el G-.', 'optimizador-pro' ) . '</p></details>';
		echo '<p><label><strong>' . esc_html__( 'Píxel de Facebook (Meta)', 'optimizador-pro' ) . '</strong><br><input type="text" name="px_id" value="' . esc_attr( $c['px_id'] ) . '" placeholder="123456789012345" class="regular-text code"></label></p>';
		echo '<details class="opro-help"><summary>' . esc_html__( '¿Dónde lo encuentro?', 'optimizador-pro' ) . '</summary><ol>';
		echo '<li>' . wp_kses( __( 'Abrí el <a href="https://business.facebook.com/events_manager2" target="_blank" rel="noopener">Administrador de eventos de Meta</a> con la cuenta que maneja los anuncios.', 'optimizador-pro' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ) . '</li>';
		echo '<li>' . esc_html__( 'A la izquierda, en "Orígenes de datos", elegí tu píxel (o "conjunto de datos").', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'Debajo del nombre aparece "ID" con unos 15 números: copialos y pegalos acá.', 'optimizador-pro' ) . '</li>';
		echo '</ol><p class="opro-muted">' . esc_html__( '¿No tenés píxel? Ahí mismo: "Conectar orígenes de datos" → Web → ponele un nombre → cuando te pregunte cómo instalarlo, cerrá esa ventana y copiá el ID.', 'optimizador-pro' ) . '</p></details>';
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="trk_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div>';
		$st = array();
		if ( $c['ga4_on'] ) {
			$st[] = 'Analytics ' . $c['ga4_id'];
		}
		if ( $c['px_on'] ) {
			$st[] = __( 'píxel', 'optimizador-pro' ) . ' ' . $c['px_id'];
		}
		if ( OPRO_Settings::on( 'gtm' ) ) {
			$st[] = 'Tag Manager ' . OPRO_Settings::get( 'gtm_id' );
		}
		if ( $st ) {
			/* translators: %s: list */
			echo '<p class="opro-good">✓ ' . esc_html( sprintf( __( 'Midiendo: %s.', 'optimizador-pro' ), implode( ' · ', $st ) ) ) . '</p>';
		}
		self::dup_notice();
		echo '</div>';
	}

	/**
	 * Estadísticas con Site Kit.
	 */
	private static function render_sitekit_note() {
		$active = opro_is_plugin_active( 'google-site-kit/google-site-kit.php' );
		echo '<div class="opro-card" id="opro-me-sk"><h2>' . esc_html__( 'Ver las estadísticas', 'optimizador-pro' ) . '</h2>';
		if ( $active ) {
			echo '<p>' . esc_html__( 'Usá Site Kit para ver los números (Escritorio → Site Kit). Optimizador Pro se encarga de instalar los códigos y medir los contactos.', 'optimizador-pro' ) . '</p>';
			$sk = OPRO_Tracking::sitekit_snippets();
			if ( $sk && OPRO_Tracking::active_ids() ) {
				/* translators: %s: list */
				echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'Site Kit también está poniendo el código de %s: se cuenta todo doble.', 'optimizador-pro' ), implode( ' y ', $sk ) ) ) . ' ' . self::btn( 'sk_off', __( 'Que lo ponga solo Optimizador Pro', 'optimizador-pro' ), '', true ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		} else {
			echo '<p>' . esc_html__( 'Lo más fácil es instalar el plugin gratuito Site Kit de Google: se conecta eligiendo tu correo y muestra visitas, búsquedas de Google y más dentro de WordPress. Cuando lo conectes, si te pregunta, decile que NO coloque el código de Analytics (ya lo pone Optimizador Pro); si se lo dejás, acá te aparece un botón para apagarlo.', 'optimizador-pro' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( admin_url( 'plugin-install.php?s=site+kit+by+google&tab=search&type=term' ) ) . '">' . esc_html__( 'Instalar Site Kit', 'optimizador-pro' ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * Estadísticas.
	 *
	 * @param int $days Días.
	 */
	private static function render_stats( $days ) {
		echo '<div class="opro-card" id="opro-me-stats"><h2>' . esc_html__( 'Estadísticas', 'optimizador-pro' ) . '</h2>';
		if ( ! OPRO_Google::connected() ) {
			echo '<p class="opro-muted">' . esc_html__( 'Para ver acá las visitas, de dónde vienen, las conversiones y las búsquedas de Google, conectá la cuenta de Google más abajo (una sola vez, unos 10 minutos).', 'optimizador-pro' ) . ' <a href="#opro-me-connect">' . esc_html__( 'Conectar', 'optimizador-pro' ) . '</a></p></div>';
			return;
		}
		$base = admin_url( 'admin.php?page=' . OPRO_Admin::SLUG . '&tab=medicion' );
		echo '<p class="opro-range">';
		foreach ( array( 7, 28, 90 ) as $d ) {
			/* translators: %d: days */
			echo $d === $days ? '<strong>' . esc_html( sprintf( __( 'Últimos %d días', 'optimizador-pro' ), $d ) ) . '</strong> ' : '<a href="' . esc_url( add_query_arg( 'days', $d, $base ) ) . '#opro-me-stats">' . esc_html( sprintf( __( 'Últimos %d días', 'optimizador-pro' ), $d ) ) . '</a> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '· ';
		}
		echo self::btn( 'g_refresh', __( 'Actualizar', 'optimizador-pro' ), (string) $days ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$r = OPRO_Google::report( $days );

		// Analytics.
		echo '<h3>Google Analytics</h3>';
		if ( null === $r['ga'] ) {
			echo '<p class="opro-muted">' . esc_html__( 'Falta el número de propiedad de Analytics (más abajo, en Conectar estadísticas).', 'optimizador-pro' ) . '</p>';
		} elseif ( isset( $r['ga']['error'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $r['ga']['error'] ) . '</p></div>';
		} else {
			$t = $r['ga']['totals'];
			$a = $t['actual'];
			$b = $t['anterior'];
			echo '<div class="opro-stats">';
			echo self::stat( __( 'Usuarios', 'optimizador-pro' ), self::num( $a[0] ), self::delta( $a[0], $b[0] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::stat( __( 'Visitas (sesiones)', 'optimizador-pro' ), self::num( $a[1] ), self::delta( $a[1], $b[1] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::stat( __( 'Páginas vistas', 'optimizador-pro' ), self::num( $a[2] ), self::delta( $a[2], $b[2] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::stat( __( 'Interacción', 'optimizador-pro' ), self::num( $a[3] * 100 ) . '%', self::delta( $a[3], $b[3] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::stat( __( 'Conversiones', 'optimizador-pro' ), self::num( $a[4] ), self::delta( $a[4], $b[4] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</div>';
			if ( $r['ga']['series'] ) {
				$s = $r['ga']['series'];
				echo '<p class="opro-muted">' . esc_html__( 'Usuarios por día', 'optimizador-pro' ) . '</p>';
				echo self::chart( array_column( $s, 1 ), array( self::dm( $s[0][0] ), self::dm( end( $s )[0] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			$ev = $r['ga']['events'];
			$names = array(
				'generate_lead'  => __( 'Formularios enviados', 'optimizador-pro' ),
				'click_whatsapp' => __( 'Clics en WhatsApp', 'optimizador-pro' ),
				'click_phone'    => __( 'Clics en teléfono', 'optimizador-pro' ),
				'click_email'    => __( 'Clics en email', 'optimizador-pro' ),
			);
			echo '<div class="opro-grid2"><div><h4>' . esc_html__( 'Contactos', 'optimizador-pro' ) . '</h4><table class="opro-suggest"><tbody>';
			foreach ( $names as $k => $lbl ) {
				echo '<tr><td>' . esc_html( $lbl ) . '</td><td style="text-align:right"><strong>' . esc_html( self::num( isset( $ev[ $k ] ) ? $ev[ $k ] : 0 ) ) . '</strong></td></tr>';
			}
			echo '</tbody></table>';
			if ( ! array_sum( $ev ) && $a[1] > 50 ) {
				echo '<p class="opro-muted">' . esc_html__( 'Si activaste los eventos hace poco, Analytics tarda hasta 48 horas en mostrarlos.', 'optimizador-pro' ) . '</p>';
			}
			echo '</div><div><h4>' . esc_html__( 'De dónde vienen', 'optimizador-pro' ) . '</h4><table class="opro-suggest"><tbody>';
			$tr = array(
				'Organic Search' => __( 'Google y buscadores', 'optimizador-pro' ),
				'Direct'         => __( 'Directo', 'optimizador-pro' ),
				'Organic Social' => __( 'Redes sociales', 'optimizador-pro' ),
				'Paid Social'    => __( 'Anuncios en redes', 'optimizador-pro' ),
				'Paid Search'    => __( 'Anuncios en Google', 'optimizador-pro' ),
				'Referral'       => __( 'Otros sitios', 'optimizador-pro' ),
				'Email'          => 'Email',
				'Unassigned'     => __( 'Sin asignar', 'optimizador-pro' ),
				'Organic Video'  => 'YouTube',
				'Cross-network'  => __( 'Campañas de Google', 'optimizador-pro' ),
			);
			foreach ( $r['ga']['chan'] as $row ) {
				echo '<tr><td>' . esc_html( isset( $tr[ $row[0] ] ) ? $tr[ $row[0] ] : $row[0] ) . '</td><td style="text-align:right">' . esc_html( self::num( $row[1] ) ) . '</td></tr>';
			}
			echo '</tbody></table></div></div>';
			if ( $r['ga']['pages'] ) {
				echo '<h4>' . esc_html__( 'Páginas más vistas', 'optimizador-pro' ) . '</h4><table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Página', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Vistas', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Usuarios', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
				foreach ( $r['ga']['pages'] as $row ) {
					echo '<tr><td><a href="' . esc_url( home_url( $row[0] ) ) . '" target="_blank" rel="noopener">' . esc_html( $row[0] ) . '</a></td><td>' . esc_html( self::num( $row[1] ) ) . '</td><td>' . esc_html( self::num( $row[2] ) ) . '</td></tr>';
				}
				echo '</tbody></table>';
			}
		}

		// Search Console.
		echo '<h3>' . esc_html__( 'Búsquedas en Google (Search Console)', 'optimizador-pro' ) . '</h3>';
		if ( null === $r['gsc'] ) {
			echo '<p class="opro-muted">' . esc_html__( 'Falta elegir la propiedad de Search Console (más abajo).', 'optimizador-pro' ) . '</p>';
		} elseif ( isset( $r['gsc']['error'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $r['gsc']['error'] ) . '</p></div>';
		} else {
			$a = $r['gsc']['totals']['actual'];
			$b = $r['gsc']['totals']['anterior'];
			echo '<div class="opro-stats">';
			echo self::stat( __( 'Clics desde Google', 'optimizador-pro' ), self::num( $a['clicks'] ), self::delta( $a['clicks'], $b['clicks'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::stat( __( 'Veces que apareciste', 'optimizador-pro' ), self::num( $a['impressions'] ), self::delta( $a['impressions'], $b['impressions'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::stat( __( 'CTR', 'optimizador-pro' ), self::num( $a['ctr'] * 100, 1 ) . '%', self::delta( $a['ctr'], $b['ctr'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::stat( __( 'Posición media', 'optimizador-pro' ), self::num( $a['position'], 1 ), self::delta( $a['position'], $b['position'], true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</div>';
			if ( $r['gsc']['series'] ) {
				$s = $r['gsc']['series'];
				echo '<p class="opro-muted">' . esc_html__( 'Clics por día (Search Console tiene 2-3 días de demora)', 'optimizador-pro' ) . '</p>';
				echo self::chart( array_column( $s, 1 ), array( self::dm( $s[0][0] ), self::dm( end( $s )[0] ) ), '#00a32a' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '<div class="opro-grid2"><div><h4>' . esc_html__( 'Qué buscan', 'optimizador-pro' ) . '</h4><table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Búsqueda', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Clics', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Posición', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( $r['gsc']['query'] as $row ) {
				echo '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . esc_html( self::num( $row[1] ) ) . '</td><td>' . esc_html( self::num( $row[4], 1 ) ) . '</td></tr>';
			}
			echo '</tbody></table></div><div><h4>' . esc_html__( 'Páginas que más entran desde Google', 'optimizador-pro' ) . '</h4><table class="opro-suggest"><thead><tr><th>' . esc_html__( 'Página', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Clics', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( $r['gsc']['pages'] as $row ) {
				echo '<tr><td><a href="' . esc_url( $row[0] ) . '" target="_blank" rel="noopener">' . esc_html( preg_replace( '#^https?://[^/]+#', '', $row[0] ) ) . '</a></td><td>' . esc_html( self::num( $row[1] ) ) . '</td></tr>';
			}
			echo '</tbody></table></div></div>';
			$opp = array_filter(
				$r['gsc']['query'],
				function ( $row ) {
					return $row[4] > 4 && $row[4] <= 15 && $row[2] >= 20;
				}
			);
			if ( $opp ) {
				echo '<p><strong>' . esc_html__( 'Oportunidades:', 'optimizador-pro' ) . '</strong> ' . esc_html__( 'estas búsquedas ya te muestran entre la posición 5 y 15; con un poco de contenido o un mejor título en esa página pueden subir a los primeros lugares:', 'optimizador-pro' ) . ' ' . esc_html( implode( ', ', array_slice( array_column( $opp, 0 ), 0, 6 ) ) ) . '</p>';
			}
		}
		$capi = OPRO_Tracking::capi_totals( $days );
		if ( $capi ) {
			$parts = array();
			foreach ( $capi as $k => $v ) {
				$parts[] = $k . ': ' . self::num( $v );
			}
			/* translators: %s: list */
			echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Eventos enviados a Meta por el servidor (API de conversiones): %s.', 'optimizador-pro' ), implode( ' · ', $parts ) ) ) . '</p>';
		}
		/* translators: %s: date */
		echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Datos del %s.', 'optimizador-pro' ), wp_date( 'd/m/Y H:i', $r['time'] ) ) ) . '</p></div>';
	}

	/**
	 * Google Analytics y Tag Manager.
	 */
	private static function render_google() {
		$c   = OPRO_Tracking::config();
		$all = OPRO_Settings::all();
		echo '<div class="opro-card" id="opro-me-google"><h2>' . esc_html__( 'Google Tag Manager y carga', 'optimizador-pro' ) . '</h2><div data-form="trk">';
		echo '<p class="opro-muted">' . esc_html__( 'Tag Manager solo si una agencia administra varias etiquetas desde ahí. Si Analytics ya está dentro de Tag Manager, dejá vacío el casillero de Analytics de arriba.', 'optimizador-pro' ) . '</p>';
		echo '<p><label><input type="checkbox" name="gtm_on" value="1"' . checked( OPRO_Settings::on( 'gtm' ), true, false ) . '> <strong>Google Tag Manager</strong></label> <input type="text" name="gtm_id" value="' . esc_attr( $all['gtm_id'] ) . '" placeholder="GTM-XXXXXXX" class="regular-text code"></p>';
		echo '<p><label><input type="checkbox" name="delay" value="1"' . checked( $c['delay'], 1, false ) . '> ' . esc_html__( 'Cargar Analytics, Tag Manager y el píxel con la primera interacción del visitante (o a los 3,5 segundos). Mejora mucho PageSpeed y no se pierden visitas reales.', 'optimizador-pro' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="skip_admins" value="1"' . checked( $c['skip_admins'], 1, false ) . '> ' . esc_html__( 'No medir mis propias visitas (usuarios con sesión que pueden editar)', 'optimizador-pro' ) . '</label></p>';
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="trk_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div>';
		self::dup_notice();
		echo '</div>';
	}

	/**
	 * Avisos de duplicados.
	 */
	private static function dup_notice() {
		$c     = OPRO_Tracking::config();
		$guard = get_option( 'opro_trk_guard' );
		if ( $c['ga4_on'] && is_array( $guard ) && in_array( $c['ga4_id'], (array) $guard['ga_in_gtm'], true ) ) {
			/* translators: %s: GA */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( '%s ya está dentro de tu Tag Manager: Optimizador Pro no lo vuelve a cargar (así no se cuenta doble) y los contactos se siguen mandando. Podés dejar vacío el casillero de Analytics.', 'optimizador-pro' ), $c['ga4_id'] ) ) . '</p></div>';
		}
		$d = array_values( array_unique( OPRO_Tracking::duplicates() ) );
		if ( $d ) {
			$fix = OPRO_Tracking::loader_dupes()['fix'];
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Medición duplicada:', 'optimizador-pro' ) . '</strong></p><ul style="list-style:disc;margin-left:20px">';
			foreach ( $d as $x ) {
				echo '<li>' . esc_html( $x ) . '</li>';
			}
			echo '</ul>';
			if ( $fix ) {
				echo '<p>' . self::btn( 'trk_dedupe', __( 'Arreglar: dejar un solo cargador', 'optimizador-pro' ), '', true ) . ' <span class="opro-muted">' . esc_html__( 'Se desactivan los códigos repetidos de la pestaña Código (se pueden volver a activar).', 'optimizador-pro' ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</div>';
		}
	}

	/**
	 * Meta.
	 */
	private static function render_meta() {
		$c = OPRO_Tracking::config();
		echo '<div class="opro-card" id="opro-me-meta"><h2>' . esc_html__( 'Facebook: API de conversiones', 'optimizador-pro' ) . '</h2><div data-form="trk">';
		echo '<h3>' . esc_html__( 'API de conversiones (desde el servidor)', 'optimizador-pro' ) . '</h3>';
		echo '<p class="opro-muted">' . esc_html__( 'Los bloqueadores de anuncios y el iPhone frenan parte del píxel. Con esto, los contactos (formularios, WhatsApp, teléfono, email) también se mandan desde tu servidor, y Meta descarta el duplicado solo. Mejora la atribución de las campañas.', 'optimizador-pro' ) . '</p>';
		echo '<p><label><input type="checkbox" name="capi_on" value="1"' . checked( $c['capi_on'], 1, false ) . '> ' . esc_html__( 'Activar la API de conversiones', 'optimizador-pro' ) . '</label></p>';
		echo '<p><label>' . esc_html__( 'Token de acceso', 'optimizador-pro' ) . '<br><input type="password" name="capi_token" value="" autocomplete="off" class="large-text code" placeholder="' . esc_attr( $c['capi_token'] ? __( 'Guardado (cifrado). Pegá uno nuevo solo para reemplazarlo.', 'optimizador-pro' ) : 'EAAB…' ) . '"></label><br><span class="opro-muted">' . esc_html__( 'Administrador de eventos → tu píxel → Configuración → API de conversiones → "Generar token de acceso".', 'optimizador-pro' ) . '</span></p>';
		echo '<p><label>' . esc_html__( 'Código de prueba (opcional, solo mientras probás)', 'optimizador-pro' ) . ' <input type="text" name="capi_test" value="' . esc_attr( $c['capi_test'] ) . '" placeholder="TEST12345" class="regular-text code"></label><br><span class="opro-muted">' . esc_html__( 'Administrador de eventos → Probar eventos → código. Borralo cuando termines: con el código puesto, Meta no usa los eventos para las campañas.', 'optimizador-pro' ) . '</span></p>';
		echo '<p><label><input type="checkbox" name="capi_pv" value="1"' . checked( $c['capi_pv'], 1, false ) . '> ' . esc_html__( 'Mandar también cada página vista por el servidor (más precisión, pero un pedido extra a tu hosting por visita: dejalo apagado en hosting compartido con mucho tráfico)', 'optimizador-pro' ) . '</label></p>';
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="trk_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button> ';
		if ( $c['px_on'] && $c['capi_token'] ) {
			echo self::btn( 'capi_test', __( 'Probar la conexión con Meta', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo ' <label style="margin-left:8px"><input type="checkbox" name="capi_token_delete" value="1"> ' . esc_html__( 'Borrar el token', 'optimizador-pro' ) . '</label>';
		}
		echo '</p></div></div>';
	}

	/**
	 * Eventos automáticos.
	 */
	private static function render_events() {
		$c = OPRO_Tracking::config();
		echo '<div class="opro-card" id="opro-me-events"><h2>' . esc_html__( 'Conversiones automáticas', 'optimizador-pro' ) . '</h2><div data-form="trk">';
		echo '<p class="opro-muted">' . esc_html__( 'Cada vez que pasa, se manda a Analytics, a Meta y a Tag Manager (como evento de dataLayer), sin configurar nada más.', 'optimizador-pro' ) . '</p>';
		echo '<table class="opro-suggest"><thead><tr><th></th><th>Analytics</th><th>Meta</th><th>Tag Manager</th></tr></thead><tbody>';
		$rows = array(
			'ev_forms'    => array( __( 'Formulario enviado (Elementor, Contact Form 7, WPForms, Fluent, Gravity)', 'optimizador-pro' ), 'generate_lead', 'Lead', 'opro_form' ),
			'ev_whatsapp' => array( __( 'Clic en WhatsApp', 'optimizador-pro' ), 'click_whatsapp', 'Contact', 'opro_whatsapp' ),
			'ev_tel'      => array( __( 'Clic en teléfono o email', 'optimizador-pro' ), 'click_phone / click_email', 'Contact', 'opro_phone / opro_email' ),
		);
		if ( class_exists( 'WooCommerce' ) ) {
			$rows['ev_wc'] = array( __( 'Tienda WooCommerce: ver producto, agregar al carrito, iniciar pago y comprar', 'optimizador-pro' ), 'view_item / add_to_cart / begin_checkout / purchase', 'ViewContent / AddToCart / InitiateCheckout / Purchase', $c['ga4_on'] ? 'opro_view_item … opro_purchase' : 'view_item … purchase' );
		}
		foreach ( $rows as $k => $r ) {
			echo '<tr><td><label><input type="checkbox" name="' . esc_attr( $k ) . '" value="1"' . checked( $c[ $k ], 1, false ) . '> ' . esc_html( $r[0] ) . '</label></td><td><code>' . esc_html( $r[1] ) . '</code></td><td><code>' . esc_html( $r[2] ) . '</code></td><td><code>' . esc_html( $r[3] ) . '</code></td></tr>';
		}
		echo '</tbody></table>';
		if ( isset( $rows['ev_wc'] ) ) {
			$wc_other = OPRO_Woo::conflicts();
			if ( $wc_other ) {
				/* translators: %s: plugins */
				echo '<p class="opro-warning">' . esc_html( sprintf( __( '%s puede estar mandando las compras. Si activás las de la tienda acá, apagalas ahí: si no, cada venta se cuenta dos veces.', 'optimizador-pro' ), implode( ', ', $wc_other ) ) ) . '</p>';
			}
			echo '<p class="opro-muted">' . esc_html__( 'En Analytics el valor de la compra es el de los productos, sin envío ni impuestos (así lo pide Google): por eso puede ser menor que el total del pedido. Meta recibe el total. Con la API de conversiones activa, la venta también sale desde el servidor cuando se confirma el pago, aunque el cliente no vuelva a la página de gracias.', 'optimizador-pro' ) . '</p>';
		}
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="trk_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div>';
		echo '<details><summary><strong>' . esc_html__( 'Para que cuenten como conversiones en Analytics', 'optimizador-pro' ) . '</strong></summary><ol>';
		echo '<li>' . esc_html__( 'Esperá a que pase cada acción una vez (podés probar vos desde una ventana de incógnito) y hasta 24 horas.', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'Analytics → Administrar → Eventos: al lado de generate_lead, click_whatsapp y click_phone, activá "Marcar como evento clave".', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'En Meta no hace falta nada: Lead y Contact son eventos estándar y ya se pueden usar para optimizar campañas.', 'optimizador-pro' ) . '</li>';
		echo '</ol></details></div>';
	}

	/**
	 * Conexión con Google para ver estadísticas.
	 */
	private static function render_connect() {
		$g = OPRO_Google::config();
		echo '<div class="opro-card" id="opro-me-connect"><h2>' . esc_html__( 'Conectar estadísticas (Analytics y Search Console)', 'optimizador-pro' ) . '</h2>';
		if ( OPRO_Google::connected() ) {
			/* translators: %s: email */
			echo '<p class="opro-good">✓ ' . esc_html( sprintf( __( 'Conectado con la cuenta de servicio %s.', 'optimizador-pro' ), $g['email'] ) ) . '</p>';
			echo '<p class="opro-muted">' . esc_html__( 'Si algún dato no aparece, revisá que ese email tenga acceso (paso 4).', 'optimizador-pro' ) . ' <code style="user-select:all">' . esc_html( $g['email'] ) . '</code></p>';
		}
		echo '<details' . ( OPRO_Google::connected() ? '' : ' open' ) . '><summary><strong>' . esc_html__( 'Paso a paso (una sola vez, sirve para todos tus sitios)', 'optimizador-pro' ) . '</strong></summary><ol>';
		echo '<li>' . wp_kses( __( 'Entrá a <a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener">Google Cloud</a> con tu cuenta de Google y creá un proyecto (por ejemplo "Estadísticas sitios"). Si ya tenés el de la clave de PageSpeed, usá ese.', 'optimizador-pro' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ) . '</li>';
		echo '<li>' . wp_kses( __( 'En <a href="https://console.cloud.google.com/apis/library" target="_blank" rel="noopener">APIs y servicios → Biblioteca</a> habilitá: <strong>Google Analytics Data API</strong>, <strong>Google Search Console API</strong> y (opcional, para detectar la propiedad sola) <strong>Google Analytics Admin API</strong>.', 'optimizador-pro' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ), 'strong' => array() ) ) . '</li>';
		echo '<li>' . wp_kses( __( 'En <a href="https://console.cloud.google.com/iam-admin/serviceaccounts" target="_blank" rel="noopener">IAM → Cuentas de servicio</a> → Crear cuenta de servicio (nombre: "estadisticas", sin roles) → entrá a la cuenta → Claves → Agregar clave → Crear clave nueva → <strong>JSON</strong>. Se descarga un archivo .json.', 'optimizador-pro' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ), 'strong' => array() ) ) . '</li>';
		echo '<li>' . esc_html__( 'Dale acceso a ese email (termina en .iam.gserviceaccount.com): en Analytics → Administrar → Gestión del acceso a la propiedad → + → Agregar usuarios → rol "Lector". En Search Console → Configuración → Usuarios y permisos → Agregar usuario → permiso "Restringido".', 'optimizador-pro' ) . '</li>';
		echo '<li>' . esc_html__( 'Abrí el .json con el Bloc de notas, copiá todo y pegalo acá abajo.', 'optimizador-pro' ) . '</li>';
		echo '</ol><p class="opro-muted">' . esc_html__( 'La clave solo permite leer estadísticas (no puede cambiar nada) y se guarda cifrada. Si la regenerás o borrás en Google Cloud, la conexión se corta.', 'optimizador-pro' ) . '</p></details>';
		echo '<div data-form="g">';
		echo '<p><label>' . esc_html__( 'Clave JSON de la cuenta de servicio', 'optimizador-pro' ) . '<br><textarea name="json" rows="4" class="large-text code" autocomplete="off" placeholder="' . esc_attr( OPRO_Google::connected() ? __( 'Ya hay una clave guardada (cifrada). Pegá una nueva solo para reemplazarla.', 'optimizador-pro' ) : '{ "type": "service_account", … }' ) . '"></textarea></label></p>';
		echo '<p><label>' . esc_html__( 'Número de propiedad de Analytics', 'optimizador-pro' ) . ' <input type="text" name="property" value="' . esc_attr( $g['property'] ) . '" placeholder="123456789" class="regular-text code"></label> ';
		if ( OPRO_Google::connected() ) {
			echo self::btn( 'g_props', __( 'Detectar', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '<br><span class="opro-muted">' . esc_html__( 'Analytics → Administrar → Detalles de la propiedad → "ID de la propiedad" (solo números; no es el G-…).', 'optimizador-pro' ) . '</span></p>';
		echo '<p><label>' . esc_html__( 'Propiedad de Search Console', 'optimizador-pro' ) . ' <input type="text" name="gsc_site" value="' . esc_attr( $g['gsc_site'] ) . '" placeholder="sc-domain:tusitio.com" class="regular-text code"></label> ';
		if ( OPRO_Google::connected() ) {
			echo self::btn( 'g_sites', __( 'Detectar', 'optimizador-pro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</p><p><button type="button" class="button button-primary opro-pr-save" data-op="g_save">' . esc_html__( 'Guardar y conectar', 'optimizador-pro' ) . '</button>';
		if ( OPRO_Google::connected() ) {
			echo ' <label style="margin-left:8px"><input type="checkbox" name="disconnect" value="1"> ' . esc_html__( 'Desconectar (borra la clave)', 'optimizador-pro' ) . '</label>';
		}
		echo '</p></div></div>';
	}

	/* =====================================================================
	 * Acciones
	 * ================================================================== */

	/**
	 * Acciones de la pestaña (las llama ajax_assist).
	 *
	 * @param string $op Acción.
	 * @param string $id Dato.
	 * @return array|WP_Error|null
	 */
	public static function op( $op, $id ) {
		if ( 'consent_save' === $op ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verificado en el manejador AJAX.
			return OPRO_Consent::save( isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'off' );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- El nonce lo verifica ajax_assist.
		$p = function ( $k ) {
			return isset( $_POST[ $k ] ) ? trim( (string) wp_unslash( $_POST[ $k ] ) ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Se valida campo por campo al guardar.
		};
		switch ( $op ) {
			case 'trk_save':
				$in = array();
				foreach ( array( 'ga4_on', 'ga4_id', 'px_on', 'px_id', 'capi_on', 'capi_token', 'capi_token_delete', 'capi_test', 'capi_pv', 'delay', 'skip_admins', 'ev_forms', 'ev_whatsapp', 'ev_tel', 'ev_wc' ) as $k ) {
					$v = $p( $k );
					if ( null !== $v ) {
						$in[ $k ] = $v;
					}
				}
				if ( $p( 'simple' ) ) {
					// Casillero lleno = activo; vacío = apagado.
					$in['ga4_on'] = '' !== (string) ( $in['ga4_id'] ?? '' );
					$in['px_on']  = '' !== (string) ( $in['px_id'] ?? '' );
				}
				$before = OPRO_Tracking::config();
				$r      = OPRO_Tracking::save( $in );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				// Tag Manager vive en los ajustes generales (lo usa también la pestaña SEO).
				$gtm = $p( 'gtm_id' );
				if ( null !== $gtm ) {
					$gtm = strtoupper( $gtm );
					if ( '' !== $gtm && ! preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $gtm ) ) {
						return new WP_Error( 'opro', __( 'El ID de Tag Manager tiene que ser como GTM-ABC1234.', 'optimizador-pro' ) );
					}
					$all             = OPRO_Settings::all();
					$all['gtm_id']   = $gtm;
					$all['gtm_mode'] = ! empty( $r['delay'] ) ? 'delay' : 'normal';
					$all['opt']['gtm'] = $p( 'gtm_on' ) && $gtm ? 1 : 0;
					OPRO_Settings::save( $all );
				}
				$safe = function ( $c ) {
					unset( $c['capi_token'] );
					return $c;
				};
				OPRO_Changes::record(
					__( 'Medición: ajustes guardados', 'optimizador-pro' ),
					'options',
					array(
						array(
							'option' => OPRO_Tracking::OPTION,
							'old'    => $before,
							'new'    => $r,
						),
					),
					array_keys( array_diff_assoc( $safe( $r ), $safe( $before ) ) )
				);
				delete_transient( 'opro_trk_detect' );
				delete_transient( 'opro_home_html' );
				OPRO_Tracking::refresh_guard();
				$dup = OPRO_Tracking::duplicates();
				return array( 'changed' => array_merge( array( __( 'Guardado. Los cambios ya se ven en el sitio.', 'optimizador-pro' ) ), $dup ) );
			case 'trk_dedupe':
				delete_transient( 'opro_home_html' );
				$done = OPRO_Tracking::fix_dupes();
				return $done ? array( 'changed' => $done ) : new WP_Error( 'opro', __( 'No quedan códigos repetidos en la pestaña Código. Si sigue apareciendo duplicado, está en el tema, en Elementor o en otro plugin: buscalo con el ID en Asistente → "¿De dónde sale esto?".', 'optimizador-pro' ) );
			case 'trk_auto':
				delete_transient( 'opro_trk_detect' );
				return OPRO_Tracking::apply_detected();
			case 'trk_redetect':
				delete_transient( 'opro_trk_detect' );
				$n = count( OPRO_Tracking::detect() );
				/* translators: %d: n */
				return array( 'changed' => array( $n ? sprintf( __( 'Encontramos %d códigos.', 'optimizador-pro' ), $n ) : __( 'No encontramos códigos instalados.', 'optimizador-pro' ) ) );
			case 'sk_off':
				$m = OPRO_Tracking::sitekit_off();
				if ( class_exists( 'OPRO_Cache' ) ) {
					OPRO_Cache::purge_all();
				}
				return array( 'changed' => array( $m ? $m : __( 'Site Kit ya no insertaba código.', 'optimizador-pro' ) ) );
			case 'capi_test':
				$r = OPRO_Tracking::capi_test();
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				$c = OPRO_Tracking::config();
				/* translators: %d: n */
				$msg = sprintf( __( 'Conexión con Meta OK: recibió %d evento de prueba.', 'optimizador-pro' ), (int) ( $r['events_received'] ?? 1 ) );
				$msg .= ' ' . ( $c['capi_test'] ? __( 'Miralo en Administrador de eventos → Probar eventos.', 'optimizador-pro' ) : __( 'Sin código de prueba, aparece en la Información general del píxel en unos minutos.', 'optimizador-pro' ) );
				return array( 'changed' => array( $msg ) );
			case 'g_save':
				$in = array();
				foreach ( array( 'json', 'property', 'gsc_site', 'disconnect' ) as $k ) {
					$v = $p( $k );
					if ( null !== $v ) {
						$in[ $k ] = $v;
					}
				}
				$r = OPRO_Google::save( $in );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				if ( ! OPRO_Google::connected() ) {
					return array( 'changed' => array( __( 'Desconectado.', 'optimizador-pro' ) ) );
				}
				$t = OPRO_Google::token();
				if ( is_wp_error( $t ) ) {
					return $t;
				}
				$msgs = array( __( 'Conectado con Google.', 'optimizador-pro' ) );
				// Si falta la propiedad de Search Console, se busca sola.
				if ( ! $r['gsc_site'] ) {
					$s = OPRO_Google::gsc_sites();
					if ( ! is_wp_error( $s ) && $s['match'] ) {
						OPRO_Google::save( array( 'gsc_site' => $s['match'] ) );
						/* translators: %s: site */
						$msgs[] = sprintf( __( 'Search Console: %s.', 'optimizador-pro' ), $s['match'] );
					}
				}
				if ( ! $r['property'] ) {
					$pr = OPRO_Google::ga_properties();
					if ( ! is_wp_error( $pr ) && 1 === count( $pr ) ) {
						OPRO_Google::save( array( 'property' => (string) array_keys( $pr )[0] ) );
						/* translators: %s: property */
						$msgs[] = sprintf( __( 'Analytics: %s.', 'optimizador-pro' ), reset( $pr ) );
					}
				}
				return array( 'changed' => $msgs );
			case 'g_props':
				$pr = OPRO_Google::ga_properties();
				if ( is_wp_error( $pr ) ) {
					return $pr;
				}
				if ( ! $pr ) {
					return new WP_Error( 'opro', __( 'La cuenta todavía no tiene acceso a ninguna propiedad de Analytics (paso 4).', 'optimizador-pro' ) );
				}
				if ( 1 === count( $pr ) ) {
					OPRO_Google::save( array( 'property' => (string) array_keys( $pr )[0] ) );
					/* translators: %s: property */
					return array( 'changed' => array( sprintf( __( 'Propiedad elegida: %s.', 'optimizador-pro' ), reset( $pr ) ) ) );
				}
				$list = array();
				foreach ( $pr as $k => $v ) {
					$list[] = $v . ' = ' . $k;
				}
				/* translators: %s: list */
				return array( 'changed' => array( sprintf( __( 'Tenés acceso a varias; copiá el número de la que corresponde a este sitio: %s', 'optimizador-pro' ), implode( ' · ', $list ) ) ) );
			case 'g_sites':
				$s = OPRO_Google::gsc_sites();
				if ( is_wp_error( $s ) ) {
					return $s;
				}
				if ( $s['match'] ) {
					OPRO_Google::save( array( 'gsc_site' => $s['match'] ) );
					/* translators: %s: site */
					return array( 'changed' => array( sprintf( __( 'Propiedad elegida: %s.', 'optimizador-pro' ), $s['match'] ) ) );
				}
				/* translators: %s: list */
				return new WP_Error( 'opro', $s['sites'] ? sprintf( __( 'Ninguna propiedad coincide con este sitio. Disponibles: %s', 'optimizador-pro' ), implode( ', ', $s['sites'] ) ) : __( 'La cuenta todavía no tiene acceso a Search Console (paso 4).', 'optimizador-pro' ) );
			case 'g_refresh':
				OPRO_Google::flush();
				OPRO_Google::report( absint( $id ) ? absint( $id ) : 28, true );
				return array( 'changed' => array( __( 'Estadísticas actualizadas.', 'optimizador-pro' ) ) );
		}
		// phpcs:enable
		return null;
	}

	/* =====================================================================
	 * Escritorio de WordPress
	 * ================================================================== */

	/**
	 * Registra el widget del escritorio.
	 */
	public static function dashboard_setup() {
		if ( current_user_can( 'manage_options' ) && OPRO_Google::connected() ) {
			wp_add_dashboard_widget( 'opro_stats', __( 'Estadísticas del sitio (últimos 28 días)', 'optimizador-pro' ), array( __CLASS__, 'dashboard_widget' ) );
		}
	}

	/**
	 * Widget (solo con datos ya guardados: no frena el escritorio).
	 */
	public static function dashboard_widget() {
		$r    = get_transient( 'opro_g_report_28' );
		$link = admin_url( 'admin.php?page=' . OPRO_Admin::SLUG . '&tab=medicion' );
		if ( ! is_array( $r ) ) {
			echo '<p>' . esc_html__( 'Todavía no hay datos guardados.', 'optimizador-pro' ) . ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Ver estadísticas', 'optimizador-pro' ) . '</a></p>';
			return;
		}
		echo '<div class="opro-stats" style="display:flex;gap:16px;flex-wrap:wrap">';
		if ( ! empty( $r['ga']['totals'] ) ) {
			$a = $r['ga']['totals']['actual'];
			$b = $r['ga']['totals']['anterior'];
			echo self::stat( __( 'Usuarios', 'optimizador-pro' ), self::num( $a[0] ), self::delta( $a[0], $b[0] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::stat( __( 'Conversiones', 'optimizador-pro' ), self::num( $a[4] ), self::delta( $a[4], $b[4] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! empty( $r['gsc']['totals'] ) ) {
			$a = $r['gsc']['totals']['actual'];
			$b = $r['gsc']['totals']['anterior'];
			echo self::stat( __( 'Clics desde Google', 'optimizador-pro' ), self::num( $a['clicks'] ), self::delta( $a['clicks'], $b['clicks'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::stat( __( 'Posición media', 'optimizador-pro' ), self::num( $a['position'], 1 ), self::delta( $a['position'], $b['position'], true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div><p><a href="' . esc_url( $link ) . '">' . esc_html__( 'Ver todo en Optimizador Pro → Medición', 'optimizador-pro' ) . '</a></p>';
	}
}
