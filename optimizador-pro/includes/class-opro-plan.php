<?php
/**
 * Plan de acción por etapas, generado a partir de la auditoría y del análisis de páginas.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Plan {

	const DONE_OPTION = 'opro_plan_done';
	const SEEN_OPTION = 'opro_plan_seen';

	/**
	 * Etapas del plan, en el orden en que conviene hacerlas.
	 *
	 * @return array
	 */
	public static function phases() {
		return array(
			'preparacion' => array(
				'title' => __( 'Preparación', 'optimizador-pro' ),
				'time'  => __( '15 min', 'optimizador-pro' ),
				'intro' => __( 'Sin backup no se toca nada: si algo se rompe, se vuelve atrás en minutos.', 'optimizador-pro' ),
			),
			'cache'       => array(
				'title' => __( 'Caché y servidor', 'optimizador-pro' ),
				'time'  => __( '15–30 min', 'optimizador-pro' ),
				'intro' => __( 'Es el cambio con mejor relación esfuerzo/resultado: baja el tiempo de respuesta en todas las páginas.', 'optimizador-pro' ),
			),
			'seo'         => array(
				'title' => __( 'SEO crítico', 'optimizador-pro' ),
				'time'  => __( '1–2 h', 'optimizador-pro' ),
				'intro' => __( 'Lo que impide que Google lea e indexe bien el sitio.', 'optimizador-pro' ),
			),
			'addons'      => array(
				'title' => __( 'Limpieza de plugins y addons', 'optimizador-pro' ),
				'time'  => __( '2–4 h', 'optimizador-pro' ),
				'intro' => __( 'Menos plugins = menos CSS, JS y fuentes en cada página. Desactivá de a uno y revisá el sitio después de cada cambio.', 'optimizador-pro' ),
			),
			'lcp'         => array(
				'title' => __( 'Hero e imagen principal (LCP)', 'optimizador-pro' ),
				'time'  => __( '1–2 h', 'optimizador-pro' ),
				'intro' => __( 'Lo primero que se ve tiene que cargar primero: imagen liviana, con prioridad y sin animaciones.', 'optimizador-pro' ),
			),
			'fuentes'     => array(
				'title' => __( 'Fuentes e íconos', 'optimizador-pro' ),
				'time'  => __( '30–60 min', 'optimizador-pro' ),
				'intro' => __( '1–2 familias, pocos pesos, cargadas desde el propio sitio.', 'optimizador-pro' ),
			),
			'imagenes'    => array(
				'title' => __( 'Imágenes', 'optimizador-pro' ),
				'time'  => __( '1–2 h', 'optimizador-pro' ),
				'intro' => __( 'Formato WebP, tamaño real y dimensiones definidas.', 'optimizador-pro' ),
			),
			'analitica'   => array(
				'title' => __( 'Analítica y scripts de terceros', 'optimizador-pro' ),
				'time'  => __( '1 h', 'optimizador-pro' ),
				'intro' => __( 'Una sola fuente de seguimiento (GTM) y nada duplicado.', 'optimizador-pro' ),
			),
			'fino'        => array(
				'title' => __( 'Optimización fina', 'optimizador-pro' ),
				'time'  => __( '1–2 h', 'optimizador-pro' ),
				'intro' => __( 'Con el sitio limpio, se activan las optimizaciones de LiteSpeed Cache y Elementor de a una.', 'optimizador-pro' ),
			),
			'geo'         => array(
				'title' => __( 'GEO (buscadores con IA)', 'optimizador-pro' ),
				'time'  => __( '1–2 h', 'optimizador-pro' ),
				'intro' => __( 'Que ChatGPT, Perplexity, Gemini y los AI Overviews entiendan y citen el sitio.', 'optimizador-pro' ),
			),
			'seguridad'   => array(
				'title' => __( 'Seguridad', 'optimizador-pro' ),
				'time'  => __( '30 min', 'optimizador-pro' ),
				'intro' => __( 'Lo básico para no perder el trabajo hecho.', 'optimizador-pro' ),
			),
			'verificacion' => array(
				'title' => __( 'Verificación final y Search Console', 'optimizador-pro' ),
				'time'  => __( '30 min', 'optimizador-pro' ),
				'intro' => __( 'El objetivo real son los Core Web Vitals en verde en Search Console, no solo el número de PageSpeed.', 'optimizador-pro' ),
			),
		);
	}

	/**
	 * Etapa de cada hallazgo de la auditoría.
	 *
	 * @return array id => etapa.
	 */
	private static function map() {
		return array(
			'php'                  => 'preparacion',
			'loopback'             => 'cache',
			'lscache_missing'      => 'cache',
			'ls_cache_off'         => 'cache',
			'page_cache'           => 'cache',
			'cache_conflict'       => 'cache',
			'optm_conflict'        => 'cache',
			'lscache_wrong_server' => 'cache',
			'ttfb'                 => 'cache',
			'opcache'              => 'cache',
			'object_cache'         => 'cache',
			'wp_cron'              => 'cache',
			'blog_public'          => 'seo',
			'noindex_home'         => 'seo',
			'permalinks'           => 'seo',
			'robots'               => 'seo',
			'seo_plugin'           => 'seo',
			'sitemap'              => 'seo',
			'sitemap_mismatch'     => 'seo',
			'sitemap_static'       => 'seo',
			'sitemap_templates'    => 'seo',
			'loopback_skip'        => 'seo',
			'title'                => 'seo',
			'meta_desc'            => 'seo',
			'h1'                   => 'seo',
			'empty_headings'       => 'seo',
			'canonical'            => 'seo',
			'lang'                 => 'seo',
			'og_image'             => 'seo',
			'schema_dupe'          => 'seo',
			'schema_org_dupe'      => 'seo',
			'meta_dupe'            => 'seo',
			'title_repeat'         => 'seo',
			'junk_pages'           => 'seo',
			'dupe_pages'           => 'seo',
			'schema_invalid'       => 'seo',
			'schema_urls'          => 'seo',
			'img_alt'              => 'seo',
			'pro_elements_dupe'    => 'addons',
			'addons'               => 'addons',
			'heavy_plugins'        => 'addons',
			'assets'               => 'addons',
			'html_size'            => 'addons',
			'dom'                  => 'addons',
			'lcp_lazy'             => 'lcp',
			'lcp_priority'         => 'lcp',
			'animations'           => 'lcp',
			'video'                => 'lcp',
			'fonts'                => 'fuentes',
			'icon_fonts'           => 'fuentes',
			'astra_fonts'          => 'fuentes',
			'img_dims'             => 'imagenes',
			'webp_library'         => 'imagenes',
			'template_text'        => 'seo',
			'css_fixed_break'      => 'addons',
			'dup_libs'             => 'analitica',
			'broken_resources'     => 'fino',
			'heavy_video'          => 'lcp',
			'measurement'          => 'analitica',
			'placeholders'         => 'imagenes',
			'analytics'            => 'analitica',
			'gtm_dupe'             => 'analitica',
			'ga_dupe'              => 'analitica',
			'sitekit'              => 'analitica',
			'pixels'               => 'analitica',
			'events'               => 'analitica',
			'third_party'          => 'analitica',
			'cdn_libs'             => 'analitica',
			'ls_optm'              => 'fino',
			'ls_combine'           => 'fino',
			'ls_crawler'           => 'fino',
			'elementor_settings'   => 'fino',
			'emoji'                => 'fino',
			'dashicons'            => 'fino',
			'autoload'             => 'fino',
			'revisions'            => 'fino',
			'transients'           => 'fino',
			'llms'                 => 'geo',
			'ai_bots'              => 'geo',
			'schema_org'           => 'geo',
			'faq'                  => 'geo',
			'ssl'                  => 'seguridad',
			'debug'                => 'seguridad',
			'file_edit'            => 'seguridad',
			'xmlrpc'               => 'seguridad',
			'admin_user'           => 'seguridad',
			'user_enum'            => 'seguridad',
			'generator'            => 'seguridad',
			'updates'              => 'seguridad',
			'login_protection'     => 'seguridad',
			'sitemap_users'        => 'seguridad',
			'sec_scan'             => 'seguridad',
			'sec_integrity'        => 'seguridad',
			'sec_monitor'          => 'seguridad',
			'sec_harden'           => 'seguridad',
		);
	}

	/**
	 * Tareas marcadas como hechas por el usuario.
	 *
	 * @return array id => timestamp.
	 */
	public static function done() {
		$v = get_option( self::DONE_OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Marca o desmarca una tarea.
	 *
	 * @param string $task Id de la tarea.
	 * @param bool   $done Hecha.
	 */
	public static function set_done( $task, $done ) {
		$task = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $task ) );
		if ( '' === $task || strlen( $task ) > 64 ) {
			return;
		}
		$all = self::done();
		if ( $done ) {
			$all[ $task ] = time();
		} else {
			unset( $all[ $task ] );
		}
		update_option( self::DONE_OPTION, array_slice( $all, -300, null, true ), false );
	}

	/**
	 * Arma el plan completo.
	 *
	 * @return array|null Etapas con tareas, o null si todavía no hay auditoría.
	 */
	public static function build() {
		$report = OPRO_Audit::last_report();
		if ( ! $report ) {
			return null;
		}
		$phases = self::phases();
		foreach ( $phases as $k => $p ) {
			$phases[ $k ]['tasks'] = array();
		}
		$map  = self::map();
		$done = self::done();
		$seen = get_option( self::SEEN_OPTION, array() );
		$seen = is_array( $seen ) ? $seen : array();

		// Estado actual de cada hallazgo.
		$current = array();
		foreach ( $report['checks'] as $c ) {
			$current[ $c['id'] ] = $c;
		}

		// Tareas fijas de preparación.
		self::push( $phases, 'preparacion', 'st_backup', 'alto', __( 'Hacer un backup completo (archivos + base de datos)', 'optimizador-pro' ), __( 'Con UpdraftPlus o el backup del hosting. Descargalo a tu computadora.', 'optimizador-pro' ) );
		$psi = OPRO_PageSpeed::saved();
		self::push(
			$phases,
			'preparacion',
			'st_baseline',
			'medio',
			__( 'Anotar los puntajes de PageSpeed de hoy (móvil y escritorio)', 'optimizador-pro' ),
			__( 'Pestaña PageSpeed → Analizar móvil y escritorio. Sirve para comparar al final.', 'optimizador-pro' ),
			'',
			! empty( $psi['mobile'] ) && ! empty( $psi['desktop'] )
		);

		// Tareas a partir de la auditoría.
		$listed       = array();
		$plain_titles = array();
		foreach ( $report['checks'] as $c ) {
			if ( 'ok' === $c['status'] ) {
				continue;
			}
			$phase = isset( $map[ $c['id'] ] ) ? $map[ $c['id'] ] : 'fino';
			if ( 'fail' === $c['status'] && in_array( $c['id'], array( 'sec_scan', 'sec_integrity' ), true ) ) {
				$phase = 'preparacion'; // Con malware, limpiar es lo primero: optimizar un sitio infectado no sirve.
			}
			$tid   = 'chk_' . $c['id'];
			$title = $c['title'] . ( 'info' === $c['status'] ? ' ' . __( '(opcional)', 'optimizador-pro' ) : '' );
			self::push( $phases, $phase, $tid, $c['sev'], $title, $c['how'] ? $c['how'] : $c['detail'], $c['fix'], false, $c['detail'], false, 'info' === $c['status'] );
			$plain_titles[ $tid ] = $c['title'];
			$listed[] = $tid;
		}

		// Hallazgos que estaban en el plan y ya no aparecen: resueltos (se muestran solo en el análisis en que se resolvieron).
		$fetch_ok = ! empty( $report['fetch']['ok'] );
		foreach ( $seen as $tid => $info ) {
			if ( in_array( $tid, $listed, true ) || 0 !== strpos( $tid, 'chk_' ) ) {
				continue;
			}
			$id = substr( $tid, 4 );
			// Sin loopback faltan los chequeos del HTML: que no aparezcan no significa que estén resueltos.
			if ( ! isset( $current[ $id ] ) && ! $fetch_ok ) {
				continue;
			}
			if ( empty( $info['resolved_in'] ) ) {
				$seen[ $tid ]['resolved_in'] = (int) $report['time'];
			} elseif ( (int) $info['resolved_in'] !== (int) $report['time'] ) {
				unset( $seen[ $tid ] );
				continue;
			}
			$phase = isset( $map[ $id ] ) ? $map[ $id ] : 'fino';
			self::push( $phases, $phase, $tid, isset( $info['sev'] ) ? $info['sev'] : 'bajo', isset( $info['title'] ) ? $info['title'] : $id, __( 'Resuelto según el último análisis.', 'optimizador-pro' ), '', true, '', true );
		}

		// Problemas repetidos en páginas internas.
		$sum   = OPRO_Pages::summary();
		$pages = OPRO_Pages::saved();
		$texts = array(
			'no_desc'  => __( 'Escribir la meta description de las páginas que no la tienen', 'optimizador-pro' ),
			'no_h1'    => __( 'Agregar un H1 a las páginas que no lo tienen', 'optimizador-pro' ),
			'multi_h1' => __( 'Dejar un solo H1 por página', 'optimizador-pro' ),
			'noindex'  => __( 'Revisar páginas marcadas "noindex"', 'optimizador-pro' ),
			'title_long'  => __( 'Acortar titles demasiado largos', 'optimizador-pro' ),
			'title_short' => __( 'Completar titles demasiado cortos', 'optimizador-pro' ),
			'code'     => __( 'Corregir páginas que dan error', 'optimizador-pro' ),
			'fetch'    => __( 'Revisar páginas que el servidor no pudo cargar', 'optimizador-pro' ),
			'slow'     => __( 'Revisar páginas lentas (caché de página)', 'optimizador-pro' ),
			'placeholders' => __( 'Quitar imágenes de relleno en páginas internas', 'optimizador-pro' ),
		);
		$phase_of = array(
			'slow'         => 'cache',
			'placeholders' => 'imagenes',
		);
		foreach ( $texts as $key => $text ) {
			if ( empty( $sum[ $key ] ) ) {
				continue;
			}
			$list = array_unique( $sum[ $key ]['pages'] );
			/* translators: 1: count, 2: list */
			$detail = sprintf( _n( '%1$d página: %2$s.', '%1$d páginas: %2$s.', count( $list ), 'optimizador-pro' ), count( $list ), implode( ', ', array_slice( $list, 0, 8 ) ) . ( count( $list ) > 8 ? '…' : '' ) );
			$how    = in_array( $key, array( 'no_desc', 'title_long', 'title_short' ), true ) ? __( 'En la pestaña "Páginas" tenés un title y una meta description sugeridos para cada una: copialos al plugin de SEO y ajustalos.', 'optimizador-pro' ) : '';
			self::push( $phases, isset( $phase_of[ $key ] ) ? $phase_of[ $key ] : 'seo', 'pg_' . $key, $sum[ $key ]['sev'], $text, $how ? $how : $detail, '', false, $detail );
		}
		if ( empty( $pages['pages'] ) ) {
			self::push( $phases, 'seo', 'st_pages', 'medio', __( 'Analizar las páginas internas', 'optimizador-pro' ), __( 'Pestaña "Páginas" → Analizar páginas. Revisa title, meta description y H1 de cada una y te propone textos.', 'optimizador-pro' ) );
		}

		// Tareas fijas de GEO y verificación.
		self::push( $phases, 'geo', 'st_geo_content', 'bajo', __( 'Contenido citable en las páginas de servicio (opcional)', 'optimizador-pro' ), __( 'Una página por servicio con respuesta directa en el primer párrafo (qué es, para quién, qué resultado), casos con números y fecha de actualización visible.', 'optimizador-pro' ), '', false, '', false, true );
		self::push( $phases, 'verificacion', 'st_purge', 'medio', __( 'Purgar la caché y volver a analizar', 'optimizador-pro' ), __( 'LiteSpeed Cache → Purgar todo. Después, pestaña Auditoría → Volver a analizar: lo resuelto se marca solo en este plan.', 'optimizador-pro' ) );
		self::push( $phases, 'verificacion', 'st_psi3', 'medio', __( 'Medir PageSpeed 3 veces y comparar con el inicio', 'optimizador-pro' ), __( 'El puntaje varía entre mediciones: tomá el valor del medio.', 'optimizador-pro' ) );
		/* translators: %s: sitemap url */
		self::push( $phases, 'verificacion', 'st_gsc', 'alto', __( 'Enviar el sitemap correcto en Search Console', 'optimizador-pro' ), sprintf( __( 'Search Console → Sitemaps: eliminá los sitemaps viejos y enviá %s. Después, Inspección de URL de la home → "Probar URL publicada" y revisá que se vea completa.', 'optimizador-pro' ), OPRO_SEO_GEO::sitemap_url() ) );
		self::push( $phases, 'verificacion', 'st_cwv', 'bajo', __( 'Revisar Core Web Vitals en Search Console en 4 semanas', 'optimizador-pro' ), __( 'El informe usa datos reales de 28 días, así que tarda en reflejar las mejoras.', 'optimizador-pro' ), '', false, '', false, true );
		self::push( $phases, 'verificacion', 'st_backup_final', 'medio', __( 'Backup final con todo funcionando', 'optimizador-pro' ), '' );

		// Recordar lo listado para detectar resueltos en el próximo análisis.
		foreach ( $phases as $p ) {
			foreach ( $p['tasks'] as $t ) {
				if ( 0 === strpos( $t['id'], 'chk_' ) && empty( $t['resolved'] ) ) {
					$seen[ $t['id'] ] = array(
						'title' => isset( $plain_titles[ $t['id'] ] ) ? $plain_titles[ $t['id'] ] : $t['title'],
						'sev'   => $t['sev'],
					);
				}
			}
		}
		update_option( self::SEEN_OPTION, array_slice( $seen, -200, null, true ), false );

		// Estado y orden dentro de cada etapa.
		$rank = array( 'critico' => 0, 'alto' => 1, 'medio' => 2, 'bajo' => 3 );
		foreach ( $phases as $k => $p ) {
			foreach ( $p['tasks'] as $i => $t ) {
				$is_done = isset( $done[ $t['id'] ] );
				// Marcada a mano antes del último análisis, pero el problema sigue: se desmarca.
				if ( $is_done && 0 === strpos( $t['id'], 'chk_' ) && empty( $t['resolved'] ) ) {
					$cid = substr( $t['id'], 4 );
					if ( isset( $current[ $cid ] ) && in_array( $current[ $cid ]['status'], array( 'fail', 'warn' ), true ) && (int) $done[ $t['id'] ] < (int) $report['time'] ) {
						$is_done = false;
					}
				}
				if ( $is_done && 0 === strpos( $t['id'], 'pg_' ) && (int) $done[ $t['id'] ] < (int) $pages['time'] ) {
					$is_done = false;
				}
				$phases[ $k ]['tasks'][ $i ]['done'] = ! empty( $t['resolved'] ) || ! empty( $t['auto'] ) || $is_done;
				$phases[ $k ]['tasks'][ $i ]['_i']   = $i;
			}
			usort(
				$phases[ $k ]['tasks'],
				function ( $a, $b ) use ( $rank ) {
					if ( $a['done'] !== $b['done'] ) {
						return $a['done'] ? 1 : -1;
					}
					$d = $rank[ $a['sev'] ] - $rank[ $b['sev'] ];
					return $d ? $d : $a['_i'] - $b['_i'];
				}
			);
			if ( empty( $phases[ $k ]['tasks'] ) ) {
				unset( $phases[ $k ] );
			}
		}
		return $phases;
	}

	/**
	 * Agrega una tarea a una etapa.
	 *
	 * @param array  $phases   Etapas (por referencia).
	 * @param string $phase    Etapa.
	 * @param string $id       Id.
	 * @param string $sev      Gravedad.
	 * @param string $title    Título.
	 * @param string $how      Cómo hacerlo.
	 * @param string $fix      Toggle que lo arregla.
	 * @param bool   $auto     Ya cumplida automáticamente.
	 * @param string $detail   Qué se encontró.
	 * @param bool   $resolved Resuelta según la auditoría.
	 * @param bool   $optional Opcional (no cuenta para el progreso).
	 */
	private static function push( &$phases, $phase, $id, $sev, $title, $how, $fix = '', $auto = false, $detail = '', $resolved = false, $optional = false ) {
		if ( ! isset( $phases[ $phase ] ) ) {
			$phase = 'fino';
		}
		$phases[ $phase ]['tasks'][] = array(
			'id'       => $id,
			'sev'      => in_array( $sev, array( 'critico', 'alto', 'medio', 'bajo' ), true ) ? $sev : 'bajo',
			'title'    => $title,
			'how'      => $how,
			'detail'   => ( $detail !== $how ) ? $detail : '',
			'fix'      => $fix,
			'auto'     => $auto,
			'resolved' => $resolved,
			'optional' => $optional,
		);
	}

	/**
	 * Progreso global.
	 *
	 * @param array $phases Etapas.
	 * @return array [ done, total, percent ].
	 */
	public static function progress( $phases ) {
		$total = 0;
		$done  = 0;
		foreach ( $phases as $p ) {
			foreach ( $p['tasks'] as $t ) {
				if ( ! empty( $t['optional'] ) && ! $t['done'] ) {
					continue;
				}
				$total++;
				if ( $t['done'] ) {
					$done++;
				}
			}
		}
		return array(
			'done'    => $done,
			'total'   => $total,
			'percent' => $total ? (int) round( $done * 100 / $total ) : 0,
		);
	}

	/**
	 * Plan en Markdown (para copiar o enviar a un cliente).
	 *
	 * @param array $phases Etapas.
	 * @return string
	 */
	public static function markdown( $phases ) {
		$out   = array();
		/* translators: %s: site url */
		$out[] = '# ' . sprintf( __( 'Plan de optimización — %s', 'optimizador-pro' ), home_url( '/' ) );
		$prog  = self::progress( $phases );
		/* translators: 1: done, 2: total, 3: percent */
		$out[] = sprintf( __( 'Progreso: %1$d de %2$d tareas (%3$d%%)', 'optimizador-pro' ), $prog['done'], $prog['total'], $prog['percent'] );
		$out[] = '';
		$n     = 0;
		foreach ( $phases as $p ) {
			/* translators: 1: number, 2: title, 3: time */
			$out[] = '## ' . sprintf( __( 'Paso %1$d: %2$s (%3$s)', 'optimizador-pro' ), $n, $p['title'], $p['time'] );
			$out[] = $p['intro'];
			$out[] = '';
			foreach ( $p['tasks'] as $t ) {
				$out[] = '- [' . ( $t['done'] ? 'x' : ' ' ) . '] **' . $t['title'] . '**' . ( $t['how'] ? ' — ' . $t['how'] : '' );
			}
			$out[] = '';
			$n++;
		}
		return implode( "\n", $out );
	}
}
