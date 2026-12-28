<?php
/**
 * Primeros pasos: asistente guiado y recorridos del panel.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asistente de configuración paso a paso.
 *
 * El estado de cada paso se calcula con lo que el sitio ya tiene (análisis,
 * PageSpeed, LiteSpeed, blindaje, monitor…). Solo el backup y algunas
 * revisiones se marcan a mano.
 */
class OPRO_Onboarding {

	const OPTION     = 'opro_onboarding';
	const TOURS_META = 'opro_tours_seen';

	/**
	 * Estado guardado.
	 *
	 * @return array
	 */
	public static function state() {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return array_merge(
			array(
				'manual'    => array(),
				'skipped'   => array(),
				'psi_base'  => null,
				'dismissed' => false,
			),
			$s
		);
	}

	/**
	 * Guarda claves del estado.
	 *
	 * @param array $values Valores.
	 */
	private static function save( $values ) {
		update_option( self::OPTION, array_merge( self::state(), $values ), false );
	}

	/**
	 * Marca o desmarca un paso como hecho a mano / salteado.
	 *
	 * @param string $id     Paso.
	 * @param string $action done|undone|skip|unskip.
	 * @return true|WP_Error
	 */
	public static function mark( $id, $action ) {
		$steps = self::definitions();
		if ( ! isset( $steps[ $id ] ) ) {
			return new WP_Error( 'opro', __( 'Paso desconocido.', 'optimizador-pro' ) );
		}
		$s = self::state();
		switch ( $action ) {
			case 'done':
				if ( empty( $steps[ $id ]['manual'] ) ) {
					return new WP_Error( 'opro', __( 'Este paso se completa solo cuando el plugin detecta el cambio.', 'optimizador-pro' ) );
				}
				$s['manual'][ $id ] = time();
				unset( $s['skipped'][ $id ] );
				break;
			case 'undone':
				unset( $s['manual'][ $id ] );
				break;
			case 'skip':
				if ( 'backup' === $id ) {
					return new WP_Error( 'opro', __( 'El backup no se puede saltear: es lo que permite volver atrás si algo sale mal.', 'optimizador-pro' ) );
				}
				$s['skipped'][ $id ] = time();
				break;
			case 'unskip':
				unset( $s['skipped'][ $id ] );
				break;
			default:
				return new WP_Error( 'opro', __( 'Acción desconocida.', 'optimizador-pro' ) );
		}
		self::save(
			array(
				'manual'  => $s['manual'],
				'skipped' => $s['skipped'],
			)
		);
		return true;
	}

	/**
	 * Oculta o muestra el aviso de primeros pasos en la Auditoría.
	 *
	 * @param bool $dismissed Ocultar.
	 */
	public static function dismiss( $dismissed ) {
		self::save( array( 'dismissed' => (bool) $dismissed ) );
	}

	/**
	 * URL de una pestaña del panel.
	 *
	 * @param string $tab    Pestaña.
	 * @param string $anchor Ancla opcional.
	 * @return string
	 */
	public static function tab_url( $tab, $anchor = '' ) {
		$url = add_query_arg(
			array(
				'page' => 'optimizador-pro',
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
		return $anchor ? $url . '#' . $anchor : $url;
	}

	/**
	 * Textos fijos de cada paso.
	 *
	 * @return array
	 */
	public static function definitions() {
		return array(
			'backup'    => array(
				'title'  => __( 'Hacé un backup completo', 'optimizador-pro' ),
				'time'   => __( '10 min', 'optimizador-pro' ),
				'why'    => __( 'Todo lo que hace el plugin se puede deshacer, pero un backup del hosting te protege de cualquier imprevisto (también de cambios hechos a mano o por otros plugins).', 'optimizador-pro' ),
				'how'    => __( 'Desde el panel del hosting: cPanel → Backup / JetBackup, Plesk → WP Toolkit → Copias de seguridad, Hostinger → Copias de seguridad. Si no tenés esa opción, usá UpdraftPlus. Descargá archivos y base de datos, y guardalos fuera del servidor.', 'optimizador-pro' ),
				'manual' => true,
				'label'  => __( 'Ya hice el backup', 'optimizador-pro' ),
			),
			'audit'     => array(
				'title' => __( 'Analizá el sitio', 'optimizador-pro' ),
				'time'  => __( '1 min', 'optimizador-pro' ),
				'why'   => __( 'El análisis revisa servidor, caché, Elementor, fuentes, imágenes, SEO, GEO, analítica y seguridad. Con eso se arma todo lo demás.', 'optimizador-pro' ),
				'how'   => __( 'Hacé clic en "Analizar ahora". Tarda menos de un minuto.', 'optimizador-pro' ),
			),
			'psi'       => array(
				'title' => __( 'Medí el puntaje inicial de Google', 'optimizador-pro' ),
				'time'  => __( '1 min', 'optimizador-pro' ),
				'why'   => __( 'Guardamos el puntaje de PageSpeed móvil de hoy para compararlo al final y ver cuánto mejoró.', 'optimizador-pro' ),
				'how'   => __( 'Hacé clic en "Medir PageSpeed móvil" (30 a 60 segundos). Si da error por límite de consultas, esperá un minuto o cargá una clave gratuita en Ajustes.', 'optimizador-pro' ),
			),
			'security'  => array(
				'title'  => __( 'Revisá que el sitio no esté infectado', 'optimizador-pro' ),
				'time'   => __( '5–10 min', 'optimizador-pro' ),
				'why'    => __( 'Optimizar un sitio con malware es tiempo perdido: el código malicioso agrega scripts, redirecciones y archivos que vuelven a aparecer.', 'optimizador-pro' ),
				'how'    => __( 'En Seguridad: "Verificar integridad" y después "Escanear archivos". Si aparecen hallazgos, resolvelos antes de seguir (podés mandarlos a cuarentena).', 'optimizador-pro' ),
			),
			'cache'     => array(
				'title' => __( 'Activá la caché', 'optimizador-pro' ),
				'time'  => __( '2 min', 'optimizador-pro' ),
				'why'   => __( 'Es el cambio con más impacto: el servidor entrega las páginas ya armadas, sin ejecutar WordPress en cada visita.', 'optimizador-pro' ),
				'how'   => __( 'Aplicá la configuración recomendada de LiteSpeed Cache con un clic. Se guarda una copia de la configuración actual para deshacerla. Después revisá el sitio en una ventana de incógnito.', 'optimizador-pro' ),
			),
			'builder'   => array(
				'title' => __( 'Ajustá Elementor y Astra', 'optimizador-pro' ),
				'time'  => __( '2 min', 'optimizador-pro' ),
				'why'   => __( 'Elementor y Astra traen opciones de rendimiento apagadas: CSS en archivo externo, fuentes locales, carga optimizada de imágenes.', 'optimizador-pro' ),
				'how'   => __( 'Aplicá las configuraciones recomendadas. No cambian el diseño; si notás algo raro, deshacelo desde "Arreglos automáticos".', 'optimizador-pro' ),
			),
			'weight'    => array(
				'title'  => __( 'Encontrá los plugins que más pesan', 'optimizador-pro' ),
				'time'   => __( '5–20 min', 'optimizador-pro' ),
				'why'    => __( 'No importa cuántos plugins tengas sino cuánto CSS y JavaScript cargan en cada página. Unos pocos suelen explicar la mayor parte del peso.', 'optimizador-pro' ),
				'how'    => __( 'En Peso: "Analizar el peso". Revisá los primeros del ranking y los que se cargan donde no se usan; desactivá de a uno lo que no necesites y revisá el sitio.', 'optimizador-pro' ),
				'manual' => true,
				'label'  => __( 'Ya revisé el ranking', 'optimizador-pro' ),
			),
			'quickfix'  => array(
				'title' => __( 'Aplicá los arreglos rápidos', 'optimizador-pro' ),
				'time'  => __( '1 min', 'optimizador-pro' ),
				'why'   => __( 'Son optimizaciones de riesgo bajo que el análisis detectó como pendientes: emojis, oEmbed, versión de WordPress, enumeración de usuarios, etc.', 'optimizador-pro' ),
				'how'   => __( 'Se aplican todas juntas y cada una queda en el historial para deshacerla por separado.', 'optimizador-pro' ),
			),
			'seo'       => array(
				'title'  => __( 'Corregí el SEO crítico', 'optimizador-pro' ),
				'time'   => __( '30–60 min', 'optimizador-pro' ),
				'why'    => __( 'robots.txt, sitemap, indexación, title y meta description de la home: lo que impide que Google lea bien el sitio.', 'optimizador-pro' ),
				'how'    => __( 'Abrí la Auditoría filtrada por SEO y resolvé los problemas de arriba hacia abajo. Cada hallazgo explica cómo arreglarlo y algunos tienen botón "Arreglar".', 'optimizador-pro' ),
				'manual' => true,
				'label'  => __( 'Ya lo revisé', 'optimizador-pro' ),
			),
			'pages'     => array(
				'title'  => __( 'Revisá todas las páginas', 'optimizador-pro' ),
				'time'   => __( '15–30 min', 'optimizador-pro' ),
				'why'    => __( 'Cada página necesita su propio title, meta description y un solo H1. El plugin te sugiere los textos y los aplica en tu plugin de SEO.', 'optimizador-pro' ),
				'how'    => __( 'En Páginas: "Analizar páginas" y después aplicá las sugerencias (una por una o todas las descriptions juntas).', 'optimizador-pro' ),
				'manual' => true,
				'label'  => __( 'Ya las revisé', 'optimizador-pro' ),
			),
			'analytics' => array(
				'title'  => __( 'Ordená la analítica (GTM / GA4)', 'optimizador-pro' ),
				'time'   => __( '15–30 min', 'optimizador-pro' ),
				'why'    => __( 'Códigos duplicados de GA4, GTM o píxeles inflan las visitas y hacen más lento el sitio.', 'optimizador-pro' ),
				'how'    => __( 'Cargá GTM una sola vez desde "SEO y GEO" y desactivá los snippets duplicados en "Arreglos automáticos" → Snippets de seguimiento.', 'optimizador-pro' ),
				'manual' => true,
				'label'  => __( 'Ya está ordenada', 'optimizador-pro' ),
			),
			'geo'       => array(
				'title'  => __( 'Prepará el sitio para buscadores con IA (GEO)', 'optimizador-pro' ),
				'time'   => __( '10–15 min', 'optimizador-pro' ),
				'why'    => __( 'ChatGPT, Gemini, Perplexity y los AI Overviews citan mejor a los sitios que dicen claramente quiénes son, qué hacen y dónde.', 'optimizador-pro' ),
				'how'    => __( 'En "SEO y GEO" completá los datos de la empresa (nombre, logo, teléfono, dirección, redes) y activá el schema y llms.txt en Optimizaciones.', 'optimizador-pro' ),
				'manual' => true,
				'label'  => __( 'Ya completé los datos', 'optimizador-pro' ),
			),
			'harden'    => array(
				'title' => __( 'Blindá el servidor', 'optimizador-pro' ),
				'time'  => __( '3 min', 'optimizador-pro' ),
				'why'   => __( 'Impide que se ejecute PHP en uploads, protege wp-config.php y oculta archivos sensibles: corta la mayoría de las reinfecciones.', 'optimizador-pro' ),
				'how'   => __( 'En Seguridad → Blindaje del servidor, aplicá cada medida. Después de cada una se verifica que el sitio responda; si da error, se revierte sola.', 'optimizador-pro' ),
			),
			'login'     => array(
				'title' => __( 'Protegé el ingreso al panel', 'optimizador-pro' ),
				'time'  => __( '5 min', 'optimizador-pro' ),
				'why'   => __( 'Los robots prueban miles de contraseñas por día en wp-login.php. Con límite de intentos y verificación en dos pasos, aunque consigan tu contraseña no pueden entrar.', 'optimizador-pro' ),
				'how'   => __( 'En Seguridad → Protección del ingreso activá "Limitar los intentos de ingreso". Después, en tu perfil, activá la verificación en dos pasos con una app del celular y guardá los códigos de recuperación.', 'optimizador-pro' ),
			),
			'monitor'   => array(
				'title' => __( 'Activá el monitor de cambios', 'optimizador-pro' ),
				'time'  => __( '1 min', 'optimizador-pro' ),
				'why'   => __( 'Si aparece un archivo o una carpeta nueva (como los que vuelven cada pocos días), te llega un email con la ruta y la fecha.', 'optimizador-pro' ),
				'how'   => __( 'En Seguridad → Monitor de cambios: marcá "Activar el monitor", revisá el email y guardá. La primera foto se toma sola.', 'optimizador-pro' ),
			),
			'verify'    => array(
				'title' => __( 'Verificá el resultado', 'optimizador-pro' ),
				'time'  => __( '5 min', 'optimizador-pro' ),
				'why'   => __( 'Volvemos a medir para comparar con el puntaje inicial y confirmar que todo quedó aplicado.', 'optimizador-pro' ),
				'how'   => __( 'Volvé a analizar el sitio y a medir PageSpeed móvil. En 28 días, revisá Core Web Vitals en Google Search Console: es el dato que usa Google para posicionar.', 'optimizador-pro' ),
			),
		);
	}

	/**
	 * Hora del último cambio automático vigente.
	 *
	 * @return int
	 */
	private static function last_change_time() {
		foreach ( OPRO_Changes::all() as $c ) {
			if ( empty( $c['undone'] ) ) {
				return (int) $c['time'];
			}
		}
		return 0;
	}

	/**
	 * Arreglos rápidos pendientes según el último análisis.
	 *
	 * Solo interruptores de riesgo bajo que no piden datos (GTM e imagen LCP quedan afuera).
	 *
	 * @return array clave => etiqueta.
	 */
	public static function quick_fixes() {
		$report = OPRO_Audit::last_report();
		if ( ! $report ) {
			return array();
		}
		$toggles = OPRO_Settings::toggles();
		$out     = array();
		foreach ( $report['checks'] as $c ) {
			$k = isset( $c['fix'] ) ? $c['fix'] : '';
			if ( '' === $k || 'ok' === $c['status'] || ! isset( $toggles[ $k ] ) || in_array( $k, array( 'gtm', 'lcp_preload' ), true ) ) {
				continue;
			}
			if ( 'bajo' !== $toggles[ $k ]['risk'] || OPRO_Settings::on( $k ) ) {
				continue;
			}
			$out[ $k ] = $toggles[ $k ]['label'];
		}
		return $out;
	}

	/**
	 * Hallazgos importantes de una categoría del último análisis.
	 *
	 * @param array  $report Informe.
	 * @param string $cat    Categoría.
	 * @return array Títulos.
	 */
	private static function important( $report, $cat ) {
		$out = array();
		if ( ! $report ) {
			return $out;
		}
		foreach ( $report['checks'] as $c ) {
			if ( $c['cat'] !== $cat ) {
				continue;
			}
			if ( 'fail' === $c['status'] || ( 'warn' === $c['status'] && in_array( $c['sev'], array( 'critico', 'alto' ), true ) ) ) {
				$out[] = $c['title'];
			}
		}
		return $out;
	}

	/**
	 * Pasos con su estado actual.
	 *
	 * Estados: done (hecho), todo (pendiente), attention (hecho pero con algo para revisar),
	 * na (no aplica en este sitio), skipped (salteado por el usuario).
	 *
	 * @return array
	 */
	public static function steps() {
		$defs    = self::definitions();
		$st      = self::state();
		$report  = OPRO_Audit::last_report();
		$psi     = OPRO_PageSpeed::saved();
		$mobile  = isset( $psi['mobile']['scores']['performance'] ) ? $psi['mobile'] : null;
		$sec     = OPRO_Security::state();
		$can_sec = OPRO_Admin::can_security();
		$last_ch = self::last_change_time();

		// Puntaje inicial: el primero que se ve queda como base.
		if ( $mobile && empty( $st['psi_base'] ) ) {
			$st['psi_base'] = array(
				'score' => (int) $mobile['scores']['performance'],
				'time'  => (int) $mobile['time'],
			);
			self::save( array( 'psi_base' => $st['psi_base'] ) );
		}

		$steps = array();
		foreach ( $defs as $id => $d ) {
			$steps[ $id ] = array_merge(
				array(
					'id'      => $id,
					'status'  => 'todo',
					'detail'  => '',
					'actions' => array(),
					'manual'  => false,
					'label'   => '',
				),
				$d
			);
		}

		// 1. Backup.
		if ( ! empty( $st['manual']['backup'] ) ) {
			$steps['backup']['status'] = 'done';
			/* translators: %s: date */
			$steps['backup']['detail'] = sprintf( __( 'Marcado el %s. Antes de cambios grandes, hacé uno nuevo.', 'optimizador-pro' ), wp_date( 'd/m/Y H:i', $st['manual']['backup'] ) );
		}

		// 2. Análisis.
		$steps['audit']['actions'][] = array(
			'type'  => 'audit',
			'label' => $report ? __( 'Volver a analizar', 'optimizador-pro' ) : __( 'Analizar ahora', 'optimizador-pro' ),
		);
		if ( $report ) {
			$overall                   = (int) round( array_sum( $report['scores'] ) / max( 1, count( $report['scores'] ) ) );
			$steps['audit']['status'] = 'done';
			/* translators: 1: score, 2: date */
			$steps['audit']['detail'] = sprintf( __( 'Puntaje interno general: %1$d/100 (análisis del %2$s).', 'optimizador-pro' ), $overall, wp_date( 'd/m H:i', $report['time'] ) );
			$steps['audit']['actions'][] = array(
				'type'  => 'link',
				'label' => __( 'Ver el informe', 'optimizador-pro' ),
				'url'   => self::tab_url( 'panel' ),
			);
		}

		// 3. PageSpeed inicial.
		if ( $st['psi_base'] ) {
			$steps['psi']['status'] = 'done';
			/* translators: 1: score, 2: date */
			$steps['psi']['detail'] = sprintf( __( 'Puntaje inicial móvil: %1$d/100 (%2$s). Lo comparamos al final.', 'optimizador-pro' ), $st['psi_base']['score'], wp_date( 'd/m H:i', $st['psi_base']['time'] ) );
		} else {
			$steps['psi']['actions'][] = array(
				'type'  => 'psi',
				'label' => __( 'Medir PageSpeed móvil', 'optimizador-pro' ),
			);
		}

		// 4. Seguridad inicial.
		if ( ! $can_sec ) {
			$steps['security']['status'] = 'na';
			$steps['security']['detail'] = __( 'Tu usuario no tiene permiso para las herramientas de archivos (requiere instalar plugins).', 'optimizador-pro' );
		} else {
			$steps['security']['actions'][] = array(
				'type'  => 'link',
				'label' => __( 'Ir a Seguridad', 'optimizador-pro' ),
				'url'   => self::tab_url( 'seguridad' ),
			);
			$has_core = ! empty( $sec['core_time'] );
			$has_scan = ! empty( $sec['scan_time'] );
			if ( $has_core && $has_scan ) {
				$issues = (int) ( isset( $sec['core_issues'] ) ? $sec['core_issues'] : 0 ) + (int) ( isset( $sec['scan_findings'] ) ? $sec['scan_findings'] : 0 );
				if ( $issues > 0 ) {
					$steps['security']['status'] = 'attention';
					/* translators: %d: count */
					$steps['security']['detail'] = sprintf( _n( 'Hay %d hallazgo para revisar en Seguridad.', 'Hay %d hallazgos para revisar en Seguridad.', $issues, 'optimizador-pro' ), $issues );
				} else {
					$steps['security']['status'] = 'done';
					$steps['security']['detail'] = __( 'Núcleo verificado y escaneo sin hallazgos.', 'optimizador-pro' );
				}
			} else {
				$steps['security']['detail'] = $has_core ? __( 'Integridad verificada. Falta el escaneo de archivos.', 'optimizador-pro' ) : ( $has_scan ? __( 'Escaneo hecho. Falta verificar la integridad.', 'optimizador-pro' ) : '' );
			}
		}

		// 5. Caché: se trabaja con el plugin que haya; solo se recomienda LiteSpeed Cache en servidores LiteSpeed.
		$cache_active = OPRO_Cache::active();
		$wpfc         = OPRO_Cache::wpfc_review();
		if ( count( $cache_active ) > 1 ) {
			$steps['cache']['status'] = 'attention';
			/* translators: %s: plugins */
			$steps['cache']['detail'] = sprintf( __( 'Hay más de un plugin de caché activo (%s). Chocan entre sí: dejá uno solo.', 'optimizador-pro' ), implode( ', ', $cache_active ) );
			$steps['cache']['actions'][] = array(
				'type'  => 'link',
				'label' => __( 'Ir a Plugins', 'optimizador-pro' ),
				'url'   => admin_url( 'plugins.php' ),
			);
		} elseif ( isset( $cache_active['litespeed'] ) && OPRO_Autofix::lscache_available() ) {
			$pending = array_filter(
				OPRO_Autofix::lscache_status(),
				function ( $s ) {
					return ! $s['ok'];
				}
			);
			if ( $pending ) {
				/* translators: %d: count */
				$steps['cache']['detail']    = sprintf( _n( '%d ajuste de LiteSpeed Cache por aplicar.', '%d ajustes de LiteSpeed Cache por aplicar.', count( $pending ), 'optimizador-pro' ), count( $pending ) );
				$steps['cache']['actions'][] = array(
					'type'   => 'preset',
					'preset' => 'lscache',
					'label'  => __( 'Aplicar configuración de LiteSpeed', 'optimizador-pro' ),
				);
				$steps['cache']['actions'][] = array(
					'type'  => 'link',
					'label' => __( 'Ver qué cambia', 'optimizador-pro' ),
					'url'   => self::tab_url( 'aplicar' ),
				);
			} else {
				$steps['cache']['status'] = 'done';
				$steps['cache']['detail'] = __( 'LiteSpeed Cache con la configuración recomendada.', 'optimizador-pro' );
			}
		} elseif ( is_array( $wpfc ) ) {
			$auto   = array();
			$manual = array();
			foreach ( $wpfc as $r ) {
				if ( $r['ok'] ) {
					continue;
				}
				$txt = $r['label'] . ': ' . ( $r['target'] ? __( 'activar', 'optimizador-pro' ) : __( 'desactivar', 'optimizador-pro' ) );
				if ( $r['auto'] ) {
					$auto[] = $txt;
				} else {
					$manual[] = $txt;
				}
			}
			$steps['cache']['how'] = __( 'Tenés WP Fastest Cache: aplicá la configuración recomendada, o reemplazalo por la caché de Optimizador Pro desde la pestaña Caché (se puede volver atrás).', 'optimizador-pro' );
			if ( $auto ) {
				$steps['cache']['detail']    = implode( ' · ', array_merge( $auto, $manual ) );
				$steps['cache']['actions'][] = array(
					'type'   => 'preset',
					'preset' => 'wpfc',
					/* translators: %d: count */
					'label'  => sprintf( _n( 'Aplicar %d ajuste en WP Fastest Cache', 'Aplicar %d ajustes en WP Fastest Cache', count( $auto ), 'optimizador-pro' ), count( $auto ) ),
				);
				$steps['cache']['actions'][] = array(
					'type'  => 'link',
					'label' => __( 'Ver la tabla', 'optimizador-pro' ),
					'url'   => self::tab_url( 'aplicar', 'opro-wpfc' ),
				);
			} else {
				$steps['cache']['status'] = 'done';
				$steps['cache']['detail'] = $manual
					? __( 'WP Fastest Cache configurado. Revisá a mano en su pantalla:', 'optimizador-pro' ) . ' ' . implode( ' · ', $manual )
					: __( 'WP Fastest Cache con la configuración recomendada.', 'optimizador-pro' );
			}
		} elseif ( isset( $cache_active['opro'] ) ) {
			$steps['cache']['status'] = 'done';
			$steps['cache']['detail'] = __( 'Caché de Optimizador Pro activa. Revisá en la pestaña Caché la compresión y la caché del navegador.', 'optimizador-pro' );
			$steps['cache']['actions'][] = array(
				'type'  => 'link',
				'label' => __( 'Ver la caché', 'optimizador-pro' ),
				'url'   => self::tab_url( 'cache' ),
			);
		} elseif ( $cache_active ) {
			$steps['cache']['status'] = 'done';
			/* translators: %s: plugin */
			$steps['cache']['detail'] = sprintf( __( 'Caché de página con %s. No instales otro plugin de caché al lado.', 'optimizador-pro' ), implode( ', ', $cache_active ) );
		} elseif ( 'litespeed' === OPRO_Cache::server() ) {
			$steps['cache']['detail']    = __( 'Tu servidor es LiteSpeed: LiteSpeed Cache es la opción más rápida. Si preferís no instalar nada, activá la caché de Optimizador Pro.', 'optimizador-pro' );
			$steps['cache']['actions'][] = array(
				'type'  => 'link',
				'label' => __( 'Instalar LiteSpeed Cache', 'optimizador-pro' ),
				'url'   => admin_url( 'plugin-install.php?s=litespeed+cache&tab=search&type=term' ),
			);
			$steps['cache']['actions'][] = array(
				'type'  => 'link',
				'label' => __( 'Usar la caché de Optimizador Pro', 'optimizador-pro' ),
				'url'   => self::tab_url( 'cache' ),
			);
		} else {
			$steps['cache']['how']       = __( 'Activá la caché de Optimizador Pro en la pestaña Caché: no hace falta instalar otro plugin. Activá también la compresión y la caché del navegador.', 'optimizador-pro' );
			$steps['cache']['detail']    = __( 'No hay caché de página activa. Si tu hosting tiene una caché propia, usá una sola.', 'optimizador-pro' );
			$steps['cache']['actions'][] = array(
				'type'  => 'link',
				'label' => __( 'Activar la caché', 'optimizador-pro' ),
				'url'   => self::tab_url( 'cache' ),
			);
		}

		// 6. Elementor y Astra.
		$has_el = defined( 'ELEMENTOR_VERSION' );
		$has_as = 'astra' === get_template();
		if ( ! $has_el && ! $has_as ) {
			$steps['builder']['status'] = 'na';
			$steps['builder']['detail'] = __( 'Este sitio no usa Elementor ni Astra.', 'optimizador-pro' );
		} else {
			$el_p  = $has_el ? OPRO_Autofix::elementor_pending() : array();
			$as_p  = $has_as ? OPRO_Autofix::astra_pending() : array();
			if ( ! $el_p && ! $as_p ) {
				$steps['builder']['status'] = 'done';
				$steps['builder']['detail'] = __( 'Ajustes de rendimiento correctos.', 'optimizador-pro' );
			} else {
				if ( $el_p ) {
					$steps['builder']['actions'][] = array(
						'type'   => 'preset',
						'preset' => 'elementor',
						/* translators: %d: count */
						'label'  => sprintf( __( 'Aplicar en Elementor (%d)', 'optimizador-pro' ), count( $el_p ) ),
					);
				}
				if ( $as_p ) {
					$steps['builder']['actions'][] = array(
						'type'   => 'preset',
						'preset' => 'astra',
						/* translators: %d: count */
						'label'  => sprintf( __( 'Aplicar en Astra (%d)', 'optimizador-pro' ), count( $as_p ) ),
					);
				}
				$labels = array();
				foreach ( $el_p as $v ) {
					$labels[] = $v[1];
				}
				foreach ( $as_p as $v ) {
					$labels[] = $v;
				}
				$steps['builder']['detail'] = __( 'Pendiente:', 'optimizador-pro' ) . ' ' . implode( ' · ', $labels );
			}
		}

		// 6b. Peso de plugins (se marca a mano después de revisar el ranking).
		$wsaved = OPRO_Weight::saved();
		$steps['weight']['actions'][] = array(
			'type'  => 'link',
			'label' => $wsaved ? __( 'Ver el ranking', 'optimizador-pro' ) : __( 'Analizar el peso', 'optimizador-pro' ),
			'url'   => self::tab_url( 'peso' ),
		);
		if ( $wsaved && ! empty( $wsaved['owners'] ) ) {
			$top = array();
			foreach ( array_slice( $wsaved['owners'], 0, 3 ) as $o ) {
				$top[] = $o['label'];
			}
			/* translators: %s: list */
			$steps['weight']['detail'] = sprintf( __( 'Lo que más pesa: %s.', 'optimizador-pro' ), implode( ', ', $top ) );
		}

		// 7. Arreglos rápidos.
		if ( ! $report ) {
			$steps['quickfix']['detail'] = __( 'Primero analizá el sitio.', 'optimizador-pro' );
		} else {
			$qf = self::quick_fixes();
			if ( $qf ) {
				$steps['quickfix']['detail']    = implode( ' · ', $qf );
				$steps['quickfix']['actions'][] = array(
					'type'  => 'quickfix',
					/* translators: %d: count */
					'label' => sprintf( _n( 'Aplicar %d arreglo', 'Aplicar %d arreglos', count( $qf ), 'optimizador-pro' ), count( $qf ) ),
				);
			} else {
				$steps['quickfix']['status'] = 'done';
				$steps['quickfix']['detail'] = __( 'No quedan arreglos rápidos pendientes.', 'optimizador-pro' );
			}
		}

		// 8. SEO crítico.
		$steps['seo']['actions'][] = array(
			'type'  => 'link',
			'label' => __( 'Ver problemas de SEO', 'optimizador-pro' ),
			'url'   => self::tab_url( 'panel', 'seo' ),
		);
		if ( $report ) {
			$imp = self::important( $report, 'seo' );
			if ( ! $imp ) {
				$steps['seo']['status'] = 'done';
				$steps['seo']['detail'] = __( 'Sin problemas importantes de SEO en el último análisis.', 'optimizador-pro' );
			} else {
				$steps['seo']['detail'] = implode( ' · ', array_slice( $imp, 0, 4 ) );
			}
		}

		// 9. Páginas.
		$pages = OPRO_Pages::saved();
		$steps['pages']['actions'][] = array(
			'type'  => 'link',
			'label' => $pages['pages'] ? __( 'Ver páginas', 'optimizador-pro' ) : __( 'Analizar páginas', 'optimizador-pro' ),
			'url'   => self::tab_url( 'paginas' ),
		);
		if ( $pages['pages'] ) {
			$crit = 0;
			foreach ( $pages['pages'] as $p ) {
				foreach ( $p['issues'] as $i ) {
					if ( in_array( isset( $i['key'] ) ? $i['key'] : '', array( 'no_title', 'no_desc', 'noindex', 'no_h1', 'multi_h1' ), true ) ) {
						$crit++;
						break;
					}
				}
			}
			if ( 0 === $crit ) {
				$steps['pages']['status'] = 'done';
				/* translators: %d: count */
				$steps['pages']['detail'] = sprintf( __( '%d páginas analizadas sin problemas importantes.', 'optimizador-pro' ), count( $pages['pages'] ) );
			} else {
				/* translators: 1: pages with issues, 2: total */
				$steps['pages']['detail'] = sprintf( __( '%1$d de %2$d páginas tienen title, description, H1 o indexación para corregir.', 'optimizador-pro' ), $crit, count( $pages['pages'] ) );
			}
		}

		// 10. Analítica.
		$steps['analytics']['actions'][] = array(
			'type'  => 'link',
			'label' => __( 'Ver snippets', 'optimizador-pro' ),
			'url'   => self::tab_url( 'aplicar', 'opro-snippets' ),
		);
		$steps['analytics']['actions'][] = array(
			'type'  => 'link',
			'label' => __( 'Configurar GTM', 'optimizador-pro' ),
			'url'   => self::tab_url( 'seo' ),
		);
		if ( $report ) {
			$imp = self::important( $report, 'analitica' );
			if ( ! $imp ) {
				$steps['analytics']['status'] = 'done';
				$steps['analytics']['detail'] = __( 'Sin duplicados ni problemas de medición en el último análisis.', 'optimizador-pro' );
			} else {
				$steps['analytics']['detail'] = implode( ' · ', array_slice( $imp, 0, 3 ) );
			}
		}

		// 11. GEO.
		$all = OPRO_Settings::all();
		$steps['geo']['actions'][] = array(
			'type'  => 'link',
			'label' => __( 'Completar datos de la empresa', 'optimizador-pro' ),
			'url'   => self::tab_url( 'seo' ),
		);
		$missing = array();
		if ( '' === trim( $all['schema']['name'] ) ) {
			$missing[] = __( 'nombre', 'optimizador-pro' );
		}
		if ( '' === trim( $all['schema']['logo'] ) ) {
			$missing[] = __( 'logo', 'optimizador-pro' );
		}
		if ( '' === trim( $all['schema']['phone'] ) && '' === trim( $all['schema']['email'] ) ) {
			$missing[] = __( 'teléfono o email', 'optimizador-pro' );
		}
		if ( '' === trim( $all['schema']['same_as'] ) ) {
			$missing[] = __( 'redes sociales', 'optimizador-pro' );
		}
		$geo_on = OPRO_Settings::on( 'schema' ) || OPRO_SEO_GEO::seo_plugin_active();
		if ( ! $missing && $geo_on && ( OPRO_Settings::on( 'llms_txt' ) || OPRO_Settings::root_file_exists( 'llms.txt' ) ) ) {
			$steps['geo']['status'] = 'done';
			$steps['geo']['detail'] = __( 'Datos de la empresa completos, schema y llms.txt activos.', 'optimizador-pro' );
		} else {
			$parts = array();
			if ( $missing ) {
				$parts[] = __( 'Faltan:', 'optimizador-pro' ) . ' ' . implode( ', ', $missing );
			}
			if ( ! $geo_on ) {
				$parts[] = __( 'schema desactivado', 'optimizador-pro' );
			}
			if ( ! OPRO_Settings::on( 'llms_txt' ) && ! OPRO_Settings::root_file_exists( 'llms.txt' ) ) {
				$parts[] = __( 'llms.txt desactivado', 'optimizador-pro' );
			}
			$steps['geo']['detail'] = implode( ' · ', $parts );
		}

		// 12. Blindaje.
		if ( ! $can_sec ) {
			$steps['harden']['status'] = 'na';
		} elseif ( ! OPRO_Hardening::supported() ) {
			$steps['harden']['status'] = 'na';
			$steps['harden']['detail'] = __( 'El servidor no usa .htaccess (Nginx): pedile al hosting que aplique las reglas que figuran en Seguridad.', 'optimizador-pro' );
		} else {
			$hs      = OPRO_Hardening::status();
			$pending = 0;
			foreach ( $hs as $h ) {
				if ( 'pending' === $h['status'] && $h['writable'] ) {
					$pending++;
				}
			}
			if ( 0 === $pending ) {
				$steps['harden']['status'] = 'done';
				$steps['harden']['detail'] = __( 'Todas las medidas disponibles están aplicadas.', 'optimizador-pro' );
			} else {
				/* translators: 1: pending, 2: total */
				$steps['harden']['detail']    = sprintf( __( '%1$d de %2$d medidas por aplicar.', 'optimizador-pro' ), $pending, count( $hs ) );
				$steps['harden']['actions'][] = array(
					'type'  => 'link',
					'label' => __( 'Ir al blindaje', 'optimizador-pro' ),
					'url'   => self::tab_url( 'seguridad', 'opro-hardening' ),
				);
			}
		}

		// 12b. Protección del ingreso.
		$lc   = OPRO_Login::config();
		$loff = OPRO_Login::conflicts();
		$my2  = OPRO_Login::has_2fa( get_current_user_id() );
		if ( ! empty( $loff['limit'] ) && ! empty( $loff['2fa'] ) ) {
			$steps['login']['status'] = 'done';
			/* translators: %s: plugin */
			$steps['login']['detail'] = sprintf( __( '%s ya protege el ingreso.', 'optimizador-pro' ), $loff['limit'] );
		} else {
			$lim = $lc['limit'] || ! empty( $loff['limit'] );
			if ( $lim && $my2 ) {
				$steps['login']['status'] = 'done';
				$steps['login']['detail'] = __( 'Límite de intentos activo y tu cuenta con verificación en dos pasos.', 'optimizador-pro' );
			} else {
				$parts = array();
				if ( ! $lim ) {
					$parts[] = __( 'Falta activar el límite de intentos', 'optimizador-pro' );
					$steps['login']['actions'][] = array(
						'type'  => 'link',
						'label' => __( 'Activar el límite', 'optimizador-pro' ),
						'url'   => self::tab_url( 'ingreso', 'opro-login' ),
					);
				}
				if ( ! $my2 ) {
					$parts[] = __( 'tu cuenta no tiene verificación en dos pasos', 'optimizador-pro' );
					$steps['login']['actions'][] = array(
						'type'  => 'link',
						'label' => __( 'Activar 2 pasos en mi perfil', 'optimizador-pro' ),
						'url'   => admin_url( 'profile.php#opro-2fa' ),
					);
				}
				$steps['login']['detail'] = ucfirst( implode( ' · ', $parts ) ) . '.';
			}
		}

		// 13. Monitor.
		if ( ! $can_sec ) {
			$steps['monitor']['status'] = 'na';
		} else {
			$mon = OPRO_Monitor::config();
			if ( $mon['enabled'] && $mon['base_time'] ) {
				$steps['monitor']['status'] = 'done';
				/* translators: 1: hours, 2: email */
				$steps['monitor']['detail'] = sprintf( __( 'Revisa cada %1$d h y avisa a %2$s.', 'optimizador-pro' ), (int) $mon['interval'], $mon['email'] );
			} else {
				$steps['monitor']['actions'][] = array(
					'type'  => 'link',
					'label' => __( 'Configurar el monitor', 'optimizador-pro' ),
					'url'   => self::tab_url( 'seguridad', 'opro-monitor' ),
				);
				if ( $mon['enabled'] ) {
					$steps['monitor']['detail'] = __( 'Activado, pero falta la primera foto: hacé clic en "Aceptar el estado actual como normal".', 'optimizador-pro' );
				}
			}
		}

		// 14. Verificación.
		$base       = $st['psi_base'];
		$psi_fresh  = $mobile && $base && (int) $mobile['time'] > (int) $base['time'];
		$aud_fresh  = $report && (int) $report['time'] >= $last_ch;
		$steps['verify']['actions'][] = array(
			'type'  => 'audit',
			'label' => __( 'Volver a analizar', 'optimizador-pro' ),
		);
		$steps['verify']['actions'][] = array(
			'type'  => 'psi',
			'label' => __( 'Medir PageSpeed móvil', 'optimizador-pro' ),
		);
		$parts = array();
		if ( $psi_fresh ) {
			/* translators: 1: before, 2: after */
			$parts[] = sprintf( __( 'PageSpeed móvil: %1$d → %2$d', 'optimizador-pro' ), (int) $base['score'], (int) $mobile['scores']['performance'] );
		}
		if ( ! $aud_fresh && $report ) {
			$parts[] = __( 'Hubo cambios después del último análisis: volvé a analizar.', 'optimizador-pro' );
		}
		if ( $base && ! $psi_fresh ) {
			$parts[] = __( 'Falta medir PageSpeed después de los cambios.', 'optimizador-pro' );
		}
		$steps['verify']['detail'] = implode( ' · ', $parts );
		if ( $psi_fresh && $aud_fresh ) {
			$steps['verify']['status'] = 'done';
		}

		// Marcas manuales y salteados.
		foreach ( $steps as $id => &$s ) {
			if ( ! empty( $s['manual'] ) && 'done' !== $s['status'] && ! empty( $st['manual'][ $id ] ) ) {
				$s['status']    = 'done';
				$s['by_hand']   = true;
			}
			if ( in_array( $s['status'], array( 'todo', 'attention' ), true ) && ! empty( $st['skipped'][ $id ] ) ) {
				$s['status'] = 'skipped';
			}
		}
		unset( $s );

		return $steps;
	}

	/**
	 * Progreso: los pasos que no aplican no cuentan.
	 *
	 * @param array $steps Pasos.
	 * @return array [ done, total, percent, next ].
	 */
	public static function progress( $steps ) {
		$total = 0;
		$done  = 0;
		$next  = '';
		foreach ( $steps as $id => $s ) {
			if ( 'na' === $s['status'] ) {
				continue;
			}
			$total++;
			if ( in_array( $s['status'], array( 'done', 'skipped' ), true ) ) {
				$done++;
			} elseif ( '' === $next ) {
				$next = $id;
			}
		}
		return array(
			'done'    => $done,
			'total'   => $total,
			'percent' => $total ? (int) round( $done * 100 / $total ) : 0,
			'next'    => $next,
		);
	}

	/* =====================================================================
	 * Recorridos del panel
	 * ================================================================== */

	/**
	 * Recorridos ya vistos por el usuario actual.
	 *
	 * @return array
	 */
	public static function tours_seen() {
		$v = get_user_meta( get_current_user_id(), self::TOURS_META, true );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Marca un recorrido como visto (o todos con "all").
	 *
	 * @param string $tab Pestaña o "all".
	 */
	public static function set_tour_seen( $tab ) {
		$seen = self::tours_seen();
		if ( 'all' === $tab ) {
			$seen['all'] = 1;
		} elseif ( 'reset' === $tab ) {
			$seen = array();
		} elseif ( isset( self::tours()[ $tab ] ) ) {
			$seen[ $tab ] = 1;
		}
		update_user_meta( get_current_user_id(), self::TOURS_META, $seen );
	}

	/**
	 * Pasos de cada recorrido. "el" es un selector CSS dentro del panel;
	 * si no existe en la pantalla, el paso se saltea. Sin "el", se muestra centrado.
	 *
	 * @return array
	 */
	public static function tours() {
		return array(
			'inicio'         => array(
				array(
					'title' => __( '¡Bienvenido a Optimizador Pro!', 'optimizador-pro' ),
					'text'  => __( 'Este recorrido te muestra cómo funciona el panel. Podés cerrarlo cuando quieras y volver a verlo con el botón "Ver recorrido" de arriba.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-tabs',
					'title' => __( 'Las secciones', 'optimizador-pro' ),
					'text'  => __( 'El menú está ordenado por tema: Inicio, Velocidad, Google e IA, Seguridad, Medición y Herramientas. Debajo aparecen las pantallas de cada tema, y a la derecha hay un buscador de funciones. Cada pantalla tiene su propio recorrido la primera vez que la abrís.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-ob-progress',
					'title' => __( 'Tu progreso', 'optimizador-pro' ),
					'text'  => __( 'Primeros pasos te lleva por todo lo necesario para optimizar el sitio, en orden. La barra avanza sola a medida que el plugin detecta los cambios.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-ob-step.is-current',
					'title' => __( 'El paso actual', 'optimizador-pro' ),
					'text'  => __( 'Cada paso explica por qué importa y qué hacer. Los botones ejecutan la acción ahí mismo o te llevan a la pestaña correcta.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-ob-step.is-current .opro-ob-actions',
					'title' => __( 'Acciones', 'optimizador-pro' ),
					'text'  => __( 'Todo lo que se aplica automáticamente queda en el historial de "Arreglos automáticos" y se puede deshacer.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-ob-step.is-current .opro-ob-side',
					'title' => __( 'Marcar o saltear', 'optimizador-pro' ),
					'text'  => __( 'Algunos pasos (como el backup) los confirmás vos. Si un paso no te interesa, podés saltearlo y retomarlo después.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-tour-btn',
					'title' => __( 'Ayuda siempre a mano', 'optimizador-pro' ),
					'text'  => __( 'Con este botón volvés a ver el recorrido de la pestaña en la que estés.', 'optimizador-pro' ),
				),
			),
			'panel'          => array(
				array(
					'el'    => '#opro-run',
					'title' => __( 'Analizar el sitio', 'optimizador-pro' ),
					'text'  => __( 'Revisa la home: servidor, caché, CSS/JS, fuentes, imágenes, SEO, GEO, analítica y seguridad. Repetilo después de cada cambio para ver el efecto.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-scores',
					'title' => __( 'Puntajes por área', 'optimizador-pro' ),
					'text'  => __( 'Hacé clic en un puntaje para ver solo los hallazgos de esa área. Son puntajes internos; el de Google está en la pestaña PageSpeed.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-filters',
					'title' => __( 'Filtros', 'optimizador-pro' ),
					'text'  => __( 'Filtrá por categoría. Lo que ya está bien se oculta: marcá "Mostrar lo que está bien" para verlo.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-finding:not([hidden])',
					'title' => __( 'Cada hallazgo', 'optimizador-pro' ),
					'text'  => __( 'Están ordenados por impacto: empezá por arriba. "Cómo solucionarlo" explica el arreglo paso a paso.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-finding:not([hidden]) .opro-fix-btn, .opro-finding:not([hidden]) .opro-preset-btn',
					'title' => __( 'Arreglar con un clic', 'optimizador-pro' ),
					'text'  => __( 'Cuando el plugin puede resolverlo solo, aparece este botón. Todo es reversible.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-copy-btn',
					'title' => __( 'Copiar informe', 'optimizador-pro' ),
					'text'  => __( 'Copia el informe completo en texto para mandárselo a un cliente o a un desarrollador.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-callout .button',
					'title' => __( 'Plan de acción', 'optimizador-pro' ),
					'text'  => __( 'El plan ordena todos los hallazgos por etapas, con casillas para ir marcando.', 'optimizador-pro' ),
				),
			),
			'plan'           => array(
				array(
					'el'    => '.opro-progressbar',
					'title' => __( 'Progreso del plan', 'optimizador-pro' ),
					'text'  => __( 'Avanza a medida que se resuelven las tareas. Las que el plugin puede comprobar se marcan solas al volver a analizar.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-phase:not(.is-complete)',
					'title' => __( 'Etapas', 'optimizador-pro' ),
					'text'  => __( 'Hacelas en orden: de lo que más impacto tiene a lo más fino. Cada etapa indica cuánto tiempo lleva.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-task-check:not(:disabled)',
					'title' => __( 'Marcar tareas', 'optimizador-pro' ),
					'text'  => __( 'Las tareas manuales las marcás vos. Si el problema sigue en el próximo análisis, la casilla se desmarca para avisarte.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-hero-actions',
					'title' => __( 'Compartir el plan', 'optimizador-pro' ),
					'text'  => __( 'Copiá el plan en texto para compartirlo con tu equipo o con el cliente.', 'optimizador-pro' ),
				),
			),
			'paginas'        => array(
				array(
					'el'    => '#opro-pages-run',
					'title' => __( 'Analizar todas las páginas', 'optimizador-pro' ),
					'text'  => __( 'Revisa una por una: title, meta description, H1, imágenes, indexación y velocidad. No cierres la pestaña mientras analiza.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-meta-bulk',
					'title' => __( 'Descriptions en lote', 'optimizador-pro' ),
					'text'  => __( 'Aplica la meta description sugerida a todas las páginas que no tienen, en tu plugin de SEO. Se puede deshacer.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-page',
					'title' => __( 'Cada página', 'optimizador-pro' ),
					'text'  => __( 'Muestra los problemas y lo que está bien. Las páginas con más problemas aparecen primero.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-sg-input',
					'title' => __( 'Sugerencias editables', 'optimizador-pro' ),
					'text'  => __( 'El plugin propone el title y la description. Editalos si querés y hacé clic en "Aplicar": se guardan en tu plugin de SEO o en el SEO propio de Optimizador Pro.', 'optimizador-pro' ),
				),
			),
			'peso'           => array(
				array(
					'el'    => '#opro-weight-run',
					'title' => __( 'Analizar el peso', 'optimizador-pro' ),
					'text'  => __( 'Pide el inicio y las páginas principales sin optimizar y mide cada archivo CSS y JS. Tarda de 30 segundos a 2 minutos.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-weight-rank',
					'title' => __( 'El ranking', 'optimizador-pro' ),
					'text'  => __( 'Ordena plugins, tema y scripts externos por lo que descarga el visitante. Los de arriba son los que más frenan el sitio.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-warning-text',
					'title' => __( 'Cargado sin usarse', 'optimizador-pro' ),
					'text'  => __( 'Formularios, sliders o feeds que cargan sus archivos en páginas donde no aparecen. Son los primeros candidatos para limpiar.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-weight-pages',
					'title' => __( 'Por página', 'optimizador-pro' ),
					'text'  => __( 'Cuánto descarga cada página. Menos de 300 KB de CSS + JS comprimidos es un buen objetivo.', 'optimizador-pro' ),
				),
			),
			'codigo'         => array(
				array(
					'el'    => '#opro-snip-new',
					'title' => __( 'Agregar código', 'optimizador-pro' ),
					'text'  => __( 'HTML, CSS o JavaScript: píxeles, verificaciones de Google, chats, estilos propios. Igual que WPCode, sin instalar otro plugin.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-snip-list',
					'title' => __( 'Tus códigos', 'optimizador-pro' ),
					'text'  => __( 'Activá o desactivá cada uno con el interruptor. Se muestra dónde se carga, cuánto pesa y qué IDs de seguimiento tiene.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-wpcode',
					'title' => __( 'Pasar de WPCode', 'optimizador-pro' ),
					'text'  => __( 'Importá tus snippets de WPCode, revisalos y reemplazalos en un clic. Después podés desinstalar WPCode.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-snip-code',
					'title' => __( 'El editor', 'optimizador-pro' ),
					'text'  => __( 'Pegá el código tal cual te lo dan. Para HTML, con sus etiquetas; para CSS o JS, solo el código.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-snip-loc',
					'title' => __( 'Dónde se inserta', 'optimizador-pro' ),
					'text'  => __( 'Header, inicio del body, footer, antes o después del contenido, o con shortcode para pegarlo en Elementor.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-snip-delay',
					'title' => __( 'Cargar con retraso', 'optimizador-pro' ),
					'text'  => __( 'El truco para que los píxeles y chats no bajen el puntaje de PageSpeed: se cargan cuando el visitante interactúa.', 'optimizador-pro' ),
				),
			),
			'aplicar'        => array(
				array(
					'el'    => '.opro-card',
					'title' => __( 'LiteSpeed Cache', 'optimizador-pro' ),
					'text'  => __( 'La tabla compara tu configuración con la recomendada. Un clic aplica todo y guarda una copia para deshacer.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-snippets',
					'title' => __( 'Snippets de seguimiento', 'optimizador-pro' ),
					'text'  => __( 'Lista los códigos de WPCode y Elementor que insertan GA4, GTM, píxeles o schema. Si un ID aparece dos veces, desactivá uno.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-history',
					'title' => __( 'Historial y deshacer', 'optimizador-pro' ),
					'text'  => __( 'Cada cambio automático queda acá con su botón "Deshacer". Si después cambiaste lo mismo a mano, se respeta tu edición.', 'optimizador-pro' ),
				),
			),
			'actualizaciones' => array(
				array(
					'el'    => '#opro-up-blocks',
					'title' => __( 'Si no aparece nada para actualizar', 'optimizador-pro' ),
					'text'  => __( 'Acá figura qué lo bloquea y quién lo puso: el hosting, un plugin o el tema. Lo que se puede destrabar desde el panel tiene botón.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-up-rules',
					'title' => __( 'Regla general', 'optimizador-pro' ),
					'text'  => __( 'Todo automático, todo a mano o lo que diga WordPress, con la hora y los días que elijas.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-up-items',
					'title' => __( 'Uno por uno', 'optimizador-pro' ),
					'text'  => __( 'Las excepciones: un plugin que siempre se actualiza solo, otro que solo tocás vos y otro que queda congelado.', 'optimizador-pro' ),
				),
			),
			'ingreso'        => array(
				array(
					'el'    => '#opro-ac-design',
					'title' => __( 'Diseño', 'optimizador-pro' ),
					'text'  => __( 'Logo, colores, imagen y textos. La vista previa cambia mientras editás y nada se publica hasta guardar.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-ac-google',
					'title' => __( 'Google', 'optimizador-pro' ),
					'text'  => __( 'Para entrar con la cuenta de Google. Solo entran quienes ya tienen usuario en el sitio.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-login',
					'title' => __( 'Protección', 'optimizador-pro' ),
					'text'  => __( 'Límite de intentos, dos pasos y dirección de ingreso propia. Antes estaba en Seguridad.', 'optimizador-pro' ),
				),
			),
			'seguridad'      => array(
				array(
					'el'    => '.opro-stats',
					'title' => __( 'Estado de seguridad', 'optimizador-pro' ),
					'text'  => __( 'Resumen de la última verificación, el último escaneo, el monitor y el blindaje.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-integrity',
					'title' => __( 'Integridad', 'optimizador-pro' ),
					'text'  => __( 'Compara WordPress y los plugins con los originales y lista carpetas y archivos que no deberían estar. Es la forma más rápida de encontrar lo que reaparece.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-scanner',
					'title' => __( 'Escáner', 'optimizador-pro' ),
					'text'  => __( 'Busca puertas traseras, código ofuscado y PHP en uploads. Los hallazgos se pueden mandar a cuarentena (se pueden restaurar).', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-db',
					'title' => __( 'Base de datos y usuarios', 'optimizador-pro' ),
					'text'  => __( 'Detecta administradores desconocidos, código inyectado y tareas programadas sospechosas: lo que suele recrear los archivos.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-hardening',
					'title' => __( 'Blindaje', 'optimizador-pro' ),
					'text'  => __( 'Reglas de .htaccess que cortan la ejecución de código malicioso. Si algo falla, se revierten solas.', 'optimizador-pro' ),
				),
				array(
					'el'    => '#opro-monitor',
					'title' => __( 'Monitor', 'optimizador-pro' ),
					'text'  => __( 'Te avisa por email si aparece un archivo o carpeta nueva. Así sabés el día y la hora exactos para buscar el origen.', 'optimizador-pro' ),
				),
			),
			'pagespeed'      => array(
				array(
					'el'    => '.opro-psi',
					'title' => __( 'Medir con Google', 'optimizador-pro' ),
					'text'  => __( 'Consulta PageSpeed Insights. Medí primero en móvil: es el que usa Google para posicionar.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-psi-grid',
					'title' => __( 'Resultados', 'optimizador-pro' ),
					'text'  => __( 'Puntajes, métricas de laboratorio, datos de usuarios reales (si hay) y las oportunidades ordenadas por ahorro.', 'optimizador-pro' ),
				),
			),
			'optimizaciones' => array(
				array(
					'el'    => '.opro-toggle',
					'title' => __( 'Interruptores', 'optimizador-pro' ),
					'text'  => __( 'Cada optimización indica su riesgo. Activá de a pocas, guardá y revisá el sitio en incógnito.', 'optimizador-pro' ),
				),
				array(
					'el'    => '.opro-form .submit',
					'title' => __( 'Guardar', 'optimizador-pro' ),
					'text'  => __( 'Al guardar se purga la caché. Si algo se ve mal, desactivá lo último que cambiaste.', 'optimizador-pro' ),
				),
			),
			'seo'            => array(
				array(
					'el'    => 'input[name="gtm_id"]',
					'title' => __( 'Google Tag Manager', 'optimizador-pro' ),
					'text'  => __( 'Cargá el ID una sola vez acá y configurá GA4, Ads y píxeles dentro de GTM.', 'optimizador-pro' ),
				),
				array(
					'el'    => 'input[name="lcp_home_url"]',
					'title' => __( 'Imagen principal', 'optimizador-pro' ),
					'text'  => __( 'La imagen del hero de la home se precarga para que aparezca antes (mejora el LCP).', 'optimizador-pro' ),
				),
				array(
					'el'    => 'input[name="schema[name]"]',
					'title' => __( 'Datos de la empresa', 'optimizador-pro' ),
					'text'  => __( 'Nombre, logo, contacto, dirección y redes: se publican como schema para Google y los buscadores con IA.', 'optimizador-pro' ),
				),
			),
			'ajustes'        => array(
				array(
					'el'    => 'input[name="psi_key"]',
					'title' => __( 'Clave de PageSpeed', 'optimizador-pro' ),
					'text'  => __( 'Opcional y gratuita: evita el error de límite de consultas de Google.', 'optimizador-pro' ),
				),
			),
		);
	}
}
