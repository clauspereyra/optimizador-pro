<?php
/**
 * Pestaña "Salud y visibilidad" (v2.6).
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pantalla.
 */
class OPRO_Admin_Visibility {

	/**
	 * Enlace corto a una página (ruta), con enlace para editar si es de WordPress.
	 *
	 * @param string $u Dirección.
	 * @return string HTML.
	 */
	private static function ref( $u ) {
		$path = (string) wp_parse_url( $u, PHP_URL_PATH );
		$id   = (int) url_to_postid( $u );
		$edit = '';
		if ( $id ) {
			$e    = 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ? add_query_arg( array( 'post' => $id, 'action' => 'elementor' ), admin_url( 'post.php' ) ) : get_edit_post_link( $id, 'raw' );
			$edit = $e ? ' <a class="opro-muted" href="' . esc_url( $e ) . '">(' . esc_html__( 'editar', 'optimizador-pro' ) . ')</a>' : '';
		}
		return '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">' . esc_html( '' !== $path ? $path : '/' ) . '</a>' . $edit;
	}

	/**
	 * Lista de páginas.
	 *
	 * @param array $list Direcciones o [ dirección, dato ].
	 * @param string $fmt Formato del dato (sprintf).
	 */
	private static function urls( $list, $fmt = '' ) {
		echo '<ul style="margin:4px 0 0 1.4em;list-style:disc">';
		foreach ( array_slice( $list, 0, 25 ) as $x ) {
			$u = is_array( $x ) ? $x[0] : $x;
			echo '<li>' . self::ref( $u ) . ( is_array( $x ) && '' !== $fmt ? ' <span class="opro-muted">' . esc_html( sprintf( $fmt, $x[1] ) ) . '</span>' : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ref() escapa.
		}
		echo '</ul>';
		if ( count( $list ) > 25 ) {
			/* translators: %d: n */
			echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Y %d más.', 'optimizador-pro' ), count( $list ) - 25 ) ) . '</p>';
		}
	}

	/**
	 * Pantalla.
	 */
	public static function render() {
		echo '<div class="opro-hero"><div><h2>' . esc_html__( 'Salud y visibilidad', 'optimizador-pro' ) . '</h2><p>' . esc_html__( 'Lo que miran las auditorías profesionales (Semrush, GeoMetrics, PageSpeed), hecho desde tu sitio: la salud SEO de todas las páginas, si los robots de las IA pueden entrar, cuánta gente llega desde ChatGPT y otras IA, cuántos contactos deja cada canal y un informe mensual para mandar al cliente.', 'optimizador-pro' ) . '</p></div></div>';
		echo '<div id="opro-progress" class="opro-progress" role="status" aria-live="polite" hidden><span class="spinner is-active"></span><span class="opro-progress-text"></span></div>';
		self::card_health();
		self::card_access();
		self::card_visits();
		self::card_presence();
		self::card_verify();
		self::card_report();
	}

	/**
	 * Salud SEO.
	 */
	private static function card_health() {
		$r = OPRO_SiteHealth::result();
		echo '<div class="opro-card" id="opro-vi-health"><div class="opro-pilot-head"><h3>' . esc_html__( '1. Salud SEO de todo el sitio', 'optimizador-pro' ) . '</h3><p class="opro-actions"><button type="button" class="button button-primary opro-loop" data-start="sh_start" data-op="sh_step">' . esc_html( $r ? __( 'Revisar de nuevo', 'optimizador-pro' ) : __( 'Revisar todo el sitio', 'optimizador-pro' ) ) . '</button></p></div>';
		echo '<p class="opro-muted">' . esc_html__( 'Pide cada página como un visitante y revisa títulos, descripciones, H1, cantidad de texto, páginas casi iguales, enlaces internos con nofollow y enlaces internos rotos. Tarda uno o dos minutos; no cambia nada.', 'optimizador-pro' ) . '</p>';
		if ( ! $r ) {
			echo '</div>';
			return;
		}
		if ( null === $r['score'] ) {
			echo '<p class="opro-bad">' . esc_html__( 'No se pudo leer ninguna página: el servidor no logró pedirse sus propias páginas (suele ser la protección anti-bots del hosting o un bloqueo de "loopback"). Pedile al soporte que permita los pedidos del propio servidor al sitio y volvé a revisar.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		$cls = $r['score'] >= 90 ? 'opro-good' : ( $r['score'] >= 70 ? 'opro-warn' : 'opro-bad' );
		/* translators: 1: score, 2: pages, 3: links, 4: time ago */
		echo '<p style="font-size:1.3em;margin:6px 0"><strong class="' . esc_attr( $cls ) . '">' . esc_html( sprintf( __( 'Salud SEO: %d %%', 'optimizador-pro' ), $r['score'] ) ) . '</strong> <span class="opro-muted" style="font-size:.75em">' . esc_html( sprintf( __( '%1$d errores · %2$d advertencias · %3$d páginas y %4$d enlaces revisados hace %5$s', 'optimizador-pro' ), $r['errors'], $r['warns'], $r['pages'], $r['links'], human_time_diff( $r['time'] ) ) ) . '</span></p>';
		if ( $r['blocked'] ) {
			/* translators: %d: n */
			echo '<p class="opro-warn">' . esc_html( sprintf( __( '%d páginas no se pudieron revisar (el hosting respondió con su pantalla anti-bots o no respondió). Pedile al soporte que no desafíe los pedidos del propio servidor.', 'optimizador-pro' ), $r['blocked'] ) ) . '</p>';
		}
		$is = $r['issues'];
		if ( ! array_filter( $is ) ) {
			echo '<p class="opro-good">✓ ' . esc_html__( 'No encontré problemas.', 'optimizador-pro' ) . '</p></div>';
			return;
		}
		$sec = function ( $title, $why ) {
			echo '<h4 style="margin:18px 0 2px">' . esc_html( $title ) . '</h4><p class="opro-muted" style="margin:0">' . esc_html( $why ) . '</p>';
		};
		if ( $is['broken'] ) {
			/* translators: %d: n */
			$sec( sprintf( __( 'Enlaces internos rotos (%d)', 'optimizador-pro' ), count( $is['broken'] ) ), __( 'Llevan a páginas que no existen: Google pierde tiempo y el visitante se va. Lo mejor es corregir el enlace donde está; mientras tanto, una redirección lo resuelve al instante.', 'optimizador-pro' ) );
			echo '<table class="widefat striped" style="margin-top:6px"><thead><tr><th>' . esc_html__( 'Enlace roto', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Está en', 'optimizador-pro' ) . '</th><th style="width:42%">' . esc_html__( 'Redirigir a', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $is['broken'], 0, 40 ) as $b ) {
				echo '<tr><td><code>' . esc_html( (string) wp_parse_url( $b['url'], PHP_URL_PATH ) ) . '</code> <span class="opro-bad">' . esc_html( $b['code'] ? (string) $b['code'] : __( 'sin respuesta', 'optimizador-pro' ) ) . '</span></td><td>';
				foreach ( array_slice( $b['from'], 0, 3 ) as $f ) {
					echo self::ref( $f ) . '<br>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ref() escapa.
				}
				echo '</td><td>';
				if ( in_array( (int) $b['code'], array( 404, 410 ), true ) ) {
					echo '<div data-form style="display:flex;gap:6px"><input type="hidden" name="from" value="' . esc_attr( $b['url'] ) . '"><input type="url" name="to" class="regular-text" style="flex:1" placeholder="https://…" value="' . esc_attr( $b['suggest'] ) . '"><button type="button" class="button opro-pr-save" data-op="sh_redirect">' . esc_html__( 'Redirigir', 'optimizador-pro' ) . '</button></div>';
				} else {
					echo '<span class="opro-muted">' . esc_html__( 'Error del servidor o sin respuesta: revisá esa página.', 'optimizador-pro' ) . '</span>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( $is['page_error'] ) {
			$sec( __( 'Páginas que dan error', 'optimizador-pro' ), __( 'Están publicadas pero responden con un error.', 'optimizador-pro' ) );
			/* translators: %d: code */
			self::urls( $is['page_error'], __( 'código %d', 'optimizador-pro' ) );
		}
		if ( $is['dup_title'] ) {
			$sec( __( 'Títulos repetidos', 'optimizador-pro' ), __( 'Varias páginas tienen el mismo título: Google no sabe cuál mostrar y compiten entre sí. Cada página necesita su título propio.', 'optimizador-pro' ) );
			foreach ( $is['dup_title'] as $g ) {
				self::urls( $g );
			}
		}
		if ( $is['dup_desc'] ) {
			$sec( __( 'Descripciones repetidas', 'optimizador-pro' ), __( 'Varias páginas tienen la misma descripción de búsqueda.', 'optimizador-pro' ) );
			foreach ( $is['dup_desc'] as $g ) {
				self::urls( $g );
			}
		}
		if ( $is['near_dup'] ) {
			$sec( __( 'Páginas casi iguales', 'optimizador-pro' ), __( 'El texto es casi el mismo (por ejemplo, hogares y empresas). Diferencialas: a quién va dirigida cada una, ejemplos, preguntas y beneficios propios. Si una sobra, redirigila a la otra.', 'optimizador-pro' ) );
			echo '<ul style="margin:4px 0 0 1.4em;list-style:disc">';
			foreach ( array_slice( $is['near_dup'], 0, 20 ) as $d ) {
				/* translators: %d: pct */
				echo '<li>' . self::ref( $d[0] ) . ' ↔ ' . self::ref( $d[1] ) . ' <span class="opro-muted">' . esc_html( sprintf( __( '%d %% igual', 'optimizador-pro' ), $d[2] ) ) . '</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ref() escapa.
			}
			echo '</ul>';
		}
		if ( $is['no_desc'] ) {
			/* translators: %d: n */
			$sec( sprintf( __( 'Páginas sin descripción (%d)', 'optimizador-pro' ), count( $is['no_desc'] ) ), __( 'Sin descripción, Google arma una sola con cualquier parte del texto y bajan los clics.', 'optimizador-pro' ) );
			if ( '' !== OPRO_SiteHealth::desc_target() ) {
				/* translators: %d: n */
				echo '<p><button type="button" class="button opro-as-op" data-op="sh_desc" data-confirm="' . esc_attr__( '¿Escribir la descripción que falta en cada página con su primer párrafo? Se puede deshacer.', 'optimizador-pro' ) . '">' . esc_html( sprintf( __( 'Escribir las %d descripciones', 'optimizador-pro' ), count( $is['no_desc'] ) ) ) . '</button></p>';
			} else {
				echo '<p class="opro-muted">' . esc_html__( 'Para escribirlas desde acá, activá "SEO propio" en SEO y GEO (o usá Rank Math o Yoast).', 'optimizador-pro' ) . '</p>';
			}
			self::urls( $is['no_desc'] );
		}
		if ( $is['no_h1'] || $is['multi_h1'] ) {
			$sec( __( 'H1 (título principal de la página)', 'optimizador-pro' ), __( 'Cada página tiene que tener un solo H1 que diga de qué trata. En Elementor: el widget "Título" → HTML → H1 (y los demás en H2 o H3).', 'optimizador-pro' ) );
			if ( $is['no_h1'] ) {
				echo '<p style="margin:6px 0 0"><strong>' . esc_html__( 'Sin H1:', 'optimizador-pro' ) . '</strong></p>';
				self::urls( $is['no_h1'] );
			}
			if ( $is['multi_h1'] ) {
				echo '<p style="margin:6px 0 0"><strong>' . esc_html__( 'Con más de un H1:', 'optimizador-pro' ) . '</strong></p>';
				/* translators: %d: n */
				self::urls( $is['multi_h1'], __( '%d H1', 'optimizador-pro' ) );
			}
		}
		if ( $is['thin'] ) {
			$sec( __( 'Páginas con poco texto', 'optimizador-pro' ), __( 'Menos de 200 palabras: cuesta que posicionen y que una IA las cite. Sumá qué ofrecés, para quién, dónde, cómo funciona y preguntas frecuentes (pestaña Respuestas).', 'optimizador-pro' ) );
			/* translators: %d: words */
			self::urls( $is['thin'], __( '%d palabras', 'optimizador-pro' ) );
		}
		if ( $is['nofollow'] ) {
			$sec( __( 'Enlaces internos con nofollow', 'optimizador-pro' ), __( 'Le dicen a Google que no siga enlaces hacia tus propias páginas. Sacales el "nofollow" (en Elementor: el enlace → opciones → desmarcar "Añadir nofollow").', 'optimizador-pro' ) );
			/* translators: %d: n */
			self::urls( $is['nofollow'], __( '%d enlaces', 'optimizador-pro' ) );
		}
		if ( $is['long_title'] ) {
			$sec( __( 'Títulos muy largos', 'optimizador-pro' ), __( 'Más de 65 caracteres: Google los corta.', 'optimizador-pro' ) );
			/* translators: %d: n */
			self::urls( $is['long_title'], __( '%d caracteres', 'optimizador-pro' ) );
		}
		echo '</div>';
	}

	/**
	 * Acceso de los robots de IA.
	 */
	private static function card_access() {
		$a = get_option( OPRO_Visibility::ACCESS );
		echo '<div class="opro-card" id="opro-vi-access"><div class="opro-pilot-head"><h3>' . esc_html__( '2. ¿Los robots de las IA pueden entrar?', 'optimizador-pro' ) . '</h3><p class="opro-actions"><button type="button" class="button opro-as-op" data-op="ai_access">' . esc_html( $a ? __( 'Revisar de nuevo', 'optimizador-pro' ) : __( 'Revisar ahora', 'optimizador-pro' ) ) . '</button></p></div>';
		echo '<p class="opro-muted">' . esc_html__( 'Si ChatGPT, Claude o Perplexity no pueden leer el sitio, no te pueden citar. Es una de las causas más comunes de "0 citas en IA": Cloudflare las bloquea por defecto en muchos sitios desde 2025.', 'optimizador-pro' ) . '</p>';
		if ( ! is_array( $a ) ) {
			echo '</div>';
			return;
		}
		echo '<table class="widefat striped" style="max-width:760px"><thead><tr><th>' . esc_html__( 'Robot', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'robots.txt', 'optimizador-pro' ) . '</th><th>' . esc_html__( 'Al pedir la página', 'optimizador-pro' ) . '</th></tr></thead><tbody>';
		foreach ( $a['robots'] as $bot => $blocked ) {
			$h = $a['http'][ $bot ] ?? null;
			$t = '—';
			if ( $h ) {
				$t = '' === $h[1] ? '<span class="opro-good">✓ ' . (int) $h[0] . '</span>' : '<span class="opro-bad">✗ ' . esc_html( 'challenge' === $h[1] ? __( 'desafío anti-bots', 'optimizador-pro' ) : ( 'empty' === $h[1] ? __( 'página vacía', 'optimizador-pro' ) : ( $h[0] ? (string) $h[0] : __( 'sin respuesta', 'optimizador-pro' ) ) ) ) . '</span>';
			}
			echo '<tr><td>' . esc_html( $bot ) . '</td><td>' . ( $blocked && OPRO_Settings::on( 'ai_no_train' ) && in_array( $bot, OPRO_SEO_GEO::training_bots(), true ) ? '<span class="opro-muted">' . esc_html__( 'cerrado a propósito (entrenamiento)', 'optimizador-pro' ) . '</span>' : ( $blocked ? '<span class="opro-bad">✗ ' . esc_html__( 'bloqueado', 'optimizador-pro' ) . '</span>' : '<span class="opro-good">✓ ' . esc_html__( 'permitido', 'optimizador-pro' ) . '</span>' ) ) . '</td><td>' . $t . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Armado con valores escapados.
		}
		echo '</tbody></table>';
		/* translators: %s: time ago */
		echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Revisado hace %s.', 'optimizador-pro' ), human_time_diff( (int) $a['time'] ) ) ) . ( $a['cloudflare'] ? ' ' . esc_html__( 'El sitio pasa por Cloudflare.', 'optimizador-pro' ) : '' ) . ( $a['managed'] ? ' ' . esc_html__( 'El robots.txt lo escribe Cloudflare (robots.txt administrado), no WordPress.', 'optimizador-pro' ) : '' ) . '</p>';
		if ( ! $a['base'] ) {
			echo '<p class="opro-warn">' . esc_html__( 'Ni siquiera un navegador común pudo leer la home desde el servidor (puede ser la protección anti-bots del hosting). El resultado de los robots no es concluyente.', 'optimizador-pro' ) . '</p>';
		}
		if ( $a['issues'] ) {
			echo '<h4>' . esc_html__( 'Cómo destrabarlo', 'optimizador-pro' ) . '</h4><ol>';
			foreach ( self::access_steps( $a ) as $s ) {
				echo '<li>' . esc_html( $s ) . '</li>';
			}
			echo '</ol><p class="opro-muted">' . esc_html__( 'Nota: la prueba se hace desde tu servidor imitando a cada robot. Cloudflare a veces trata distinto a los robots verdaderos (los verifica por IP), así que un ✗ en "Al pedir la página" es una alerta para revisar, no una certeza. Un ✗ en robots.txt sí es seguro.', 'optimizador-pro' ) . '</p>';
		} else {
			echo '<p class="opro-good">✓ ' . esc_html__( 'Los robots de IA pueden leer el sitio.', 'optimizador-pro' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Pasos según lo encontrado.
	 *
	 * @param array $a Resultado.
	 * @return array
	 */
	public static function access_steps( $a ) {
		$s = array();
		foreach ( $a['issues'] as $is ) {
			if ( 'robots' === $is[0] ) {
				if ( $a['managed'] ) {
					/* translators: %s: bots */
					$s[] = sprintf( __( 'robots.txt bloquea a %s y lo está escribiendo Cloudflare: en Cloudflare → tu dominio → Seguridad → Configuración (o "AI Crawl Control") → desactivá "Instruir a los robots de IA mediante robots.txt administrado" o permití esos robots.', 'optimizador-pro' ), implode( ', ', $is[1] ) );
				} else {
					/* translators: %s: bots */
					$s[] = sprintf( __( 'robots.txt bloquea a %s: revisá el robots.txt en SEO y GEO (o en tu plugin de SEO) y sacá las líneas "Disallow: /" de esos robots.', 'optimizador-pro' ), implode( ', ', $is[1] ) );
				}
			}
			if ( 'http' === $is[0] ) {
				if ( $a['cloudflare'] ) {
					/* translators: %s: bots */
					$s[] = sprintf( __( 'A %s no le llega la página. En Cloudflare → Seguridad → Bots: apagá "Bloquear robots de IA" y revisá "Bot Fight Mode"; en "AI Crawl Control" poné en "Permitir" a GPTBot, OAI-SearchBot, ClaudeBot y PerplexityBot. Revisá también las reglas de WAF que filtren por user-agent.', 'optimizador-pro' ), implode( ', ', $is[1] ) );
				} else {
					/* translators: %s: bots */
					$s[] = sprintf( __( 'A %s no le llega la página. Si no usás Cloudflare, puede ser el firewall del hosting (en SiteGround: "Security → Bot protection") o un plugin de seguridad. Pedile al soporte que permita esos robots.', 'optimizador-pro' ), implode( ', ', $is[1] ) );
				}
			}
		}
		$s[] = __( 'Después de cambiarlo, tocá "Revisar de nuevo".', 'optimizador-pro' );
		return $s;
	}

	/**
	 * Visitas desde IA y contactos.
	 */
	private static function card_visits() {
		echo '<div class="opro-card" id="opro-vi-visits"><h3>' . esc_html__( '3. Visitas desde IA y contactos por canal', 'optimizador-pro' ) . '</h3>';
		if ( ! OPRO_Settings::on( 'ai_visits' ) ) {
			echo '<p>' . esc_html__( 'Cuenta, sin cookies ni servicios externos: las personas que llegan desde ChatGPT, Perplexity, Gemini, Copilot y otras IA; las visitas de los robots de IA; y los contactos (formularios, WhatsApp, teléfono, correo) según de dónde vino cada visita (Google, IA, redes, directo…).', 'optimizador-pro' ) . '</p>';
			echo '<p><button type="button" class="button button-primary opro-as-op" data-op="vis_on">' . esc_html__( 'Activar la medición', 'optimizador-pro' ) . '</button></p></div>';
			return;
		}
		$now = OPRO_Visibility::totals( 30 );
		$bef = OPRO_Visibility::totals( 30, 30 );
		$ln  = OPRO_Visibility::leads_split( $now['lead'] );
		$lb  = OPRO_Visibility::leads_split( $bef['lead'] );
		echo '<div class="opro-stats">';
		/* translators: %d: n */
		echo '<div class="opro-stat"><span>' . esc_html__( 'Personas desde IA (30 días)', 'optimizador-pro' ) . '</span><strong>' . (int) array_sum( $now['ref'] ) . '</strong><span class="opro-muted">' . esc_html( sprintf( __( 'mes anterior: %d', 'optimizador-pro' ), array_sum( $bef['ref'] ) ) ) . '</span></div>';
		/* translators: %d: n */
		echo '<div class="opro-stat"><span>' . esc_html__( 'Contactos (30 días)', 'optimizador-pro' ) . '</span><strong>' . (int) $ln['total'] . '</strong><span class="opro-muted">' . esc_html( sprintf( __( 'mes anterior: %d', 'optimizador-pro' ), $lb['total'] ) ) . '</span></div>';
		$ai_bots = array_diff_key( $now['bots'], array_flip( array( 'Googlebot', 'Bingbot' ) ) );
		echo '<div class="opro-stat"><span>' . esc_html__( 'Visitas de robots de IA', 'optimizador-pro' ) . '</span><strong>' . (int) array_sum( $ai_bots ) . '</strong><span class="opro-muted">' . esc_html__( 'mínimo (sin caché)', 'optimizador-pro' ) . '</span></div>';
		echo '</div>';
		$line = function ( $label, $arr ) {
			if ( ! $arr ) {
				return;
			}
			$p = array();
			foreach ( $arr as $k => $n ) {
				$p[] = esc_html( $k ) . ' <strong>' . (int) $n . '</strong>';
			}
			echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . implode( ' · ', $p ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado arriba.
		};
		$line( __( 'Desde qué IA llegaron', 'optimizador-pro' ), $now['ref'] );
		$line( __( 'Contactos por tipo', 'optimizador-pro' ), $ln['by_type'] );
		$line( __( 'Contactos según de dónde vino la visita', 'optimizador-pro' ), $ln['by_source'] );
		$line( __( 'Robots', 'optimizador-pro' ), $now['bots'] );
		if ( ! array_sum( $now['ref'] ) && ! $ln['total'] ) {
			echo '<p class="opro-muted">' . esc_html__( 'Todavía no hay datos: se empiezan a contar desde que activaste la medición.', 'optimizador-pro' ) . '</p>';
		}
		echo '<p class="opro-muted">' . esc_html__( 'Los contactos se cuentan cuando el formulario se envía bien (Contact Form 7, Elementor, WPForms, Fluent Forms) o cuando tocan WhatsApp, teléfono o correo. Las visitas de robots son un mínimo: las páginas que entrega la caché no pasan por WordPress.', 'optimizador-pro' ) . '</p></div>';
	}

	/**
	 * Presencia en respuestas de IA.
	 */
	private static function card_presence() {
		$p     = OPRO_Visibility::prompts();
		$month = wp_date( 'Y-m' );
		$eng   = OPRO_Visibility::engines();
		$list  = $p['prompts'] ? $p['prompts'] : OPRO_Visibility::suggest_prompts();
		$marks = $p['months'][ $month ] ?? array();
		echo '<div class="opro-card" id="opro-vi-presence"><h3>' . esc_html__( '4. ¿Te nombran las IA? (control del mes)', 'optimizador-pro' ) . '</h3>';
		echo '<p class="opro-muted">' . esc_html__( 'Las preguntas que haría un cliente. Una vez por mes, abrí cada una en cada IA (con sesión cerrada o en incógnito) y marcá si tu empresa aparece en la respuesta. Así ves la evolución del GEO sin pagar herramientas.', 'optimizador-pro' ) . '</p>';
		$hist = array();
		foreach ( array_slice( array_keys( $p['months'] ), -6 ) as $m ) {
			$pr = OPRO_Visibility::presence( $m );
			if ( null !== $pr['pct'] ) {
				$hist[] = esc_html( $m ) . ': <strong>' . (int) $pr['pct'] . '%</strong>';
			}
		}
		if ( $hist ) {
			echo '<p>' . esc_html__( 'Evolución:', 'optimizador-pro' ) . ' ' . implode( ' · ', $hist ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado arriba.
		}
		echo '<div data-form><input type="hidden" name="month" value="' . esc_attr( $month ) . '">';
		echo '<details' . ( $p['prompts'] ? '' : ' open' ) . '><summary><strong>' . esc_html__( 'Preguntas (una por línea, hasta 30)', 'optimizador-pro' ) . '</strong></summary><textarea name="prompts" rows="8" class="large-text">' . esc_textarea( implode( "\n", $list ) ) . '</textarea>';
		if ( ! $p['prompts'] ) {
			echo '<p class="opro-muted">' . esc_html__( 'Son sugerencias armadas con tus datos: ajustalas a cómo pregunta tu cliente y guardá.', 'optimizador-pro' ) . '</p>';
		}
		echo '</details>';
		if ( $p['prompts'] ) {
			/* translators: %s: month */
			echo '<table class="widefat striped" style="margin-top:8px"><thead><tr><th>' . esc_html( sprintf( __( 'Pregunta (%s)', 'optimizador-pro' ), $month ) ) . '</th>';
			foreach ( $eng as $e ) {
				echo '<th style="width:110px;text-align:center">' . esc_html( $e[0] ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $p['prompts'] as $i => $q ) {
				echo '<tr><td>' . esc_html( $q ) . '</td>';
				foreach ( $eng as $k => $e ) {
					$url = false !== strpos( $e[1], '%s' ) ? sprintf( $e[1], rawurlencode( $q ) ) : $e[1];
					echo '<td style="text-align:center"><label><input type="checkbox" name="m_' . (int) $i . '_' . esc_attr( $k ) . '" value="1" ' . checked( ! empty( $marks[ $i ][ $k ] ), true, false ) . '> ' . esc_html__( 'aparece', 'optimizador-pro' ) . '</label><br><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener" class="opro-muted">' . esc_html__( 'abrir', 'optimizador-pro' ) . '</a></td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="prompts_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div></div>';
	}

	/**
	 * Códigos de verificación.
	 */
	private static function card_verify() {
		$v = get_option( OPRO_Visibility::VERIFY, array() );
		echo '<div class="opro-card" id="opro-vi-verify"><h3>' . esc_html__( '5. Verificar el sitio en buscadores', 'optimizador-pro' ) . '</h3>';
		echo '<p class="opro-muted">' . esc_html__( 'Pegá el código (o la etiqueta meta completa) que te da cada servicio. Importante: Bing Webmaster Tools, porque ChatGPT y Copilot buscan en el índice de Bing (se puede importar todo desde Search Console en un paso).', 'optimizador-pro' ) . ' <a href="https://www.bing.com/webmasters" target="_blank" rel="noopener">Bing Webmaster Tools</a></p><div data-form class="opro-fields opro-fields-col" style="max-width:640px">';
		foreach ( OPRO_Visibility::verify_services() as $k => $s ) {
			echo '<label>' . esc_html( $s[0] ) . ' <code class="opro-muted">' . esc_html( $s[1] ) . '</code><input type="text" name="v_' . esc_attr( $k ) . '" class="large-text code" value="' . esc_attr( $v[ $k ] ?? '' ) . '"></label>';
		}
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="verify_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button></p></div></div>';
	}

	/**
	 * Informe mensual.
	 */
	private static function card_report() {
		$c       = OPRO_Report::config();
		$preview = wp_nonce_url( admin_url( 'admin-post.php?action=opro_report_preview' ), 'opro_report_preview' );
		echo '<div class="opro-card" id="opro-vi-report"><h3>' . esc_html__( '6. Informe mensual por correo', 'optimizador-pro' ) . '</h3>';
		echo '<p class="opro-muted">' . esc_html__( 'El primer día de cada mes: velocidad, clics de Google, visitas desde IA, contactos por canal, salud SEO, ataques y spam frenados, mejoras aplicadas y lo pendiente. Listo para mandárselo al cliente.', 'optimizador-pro' ) . '</p>';
		echo '<div data-form class="opro-fields opro-fields-col" style="max-width:640px"><label class="opro-inline"><input type="checkbox" name="on" value="1" ' . checked( $c['on'], true, false ) . '> ' . esc_html__( 'Enviar el informe todos los meses', 'optimizador-pro' ) . '</label>';
		echo '<label>' . esc_html__( 'Para (hasta 5 correos, separados por coma)', 'optimizador-pro' ) . '<input type="text" name="to" class="large-text" value="' . esc_attr( '' !== $c['to'] ? $c['to'] : get_option( 'admin_email' ) ) . '"></label>';
		echo '<p><button type="button" class="button button-primary opro-pr-save" data-op="rep_save">' . esc_html__( 'Guardar', 'optimizador-pro' ) . '</button> <button type="button" class="button opro-as-op" data-op="rep_send">' . esc_html__( 'Enviar uno ahora', 'optimizador-pro' ) . '</button> <a class="button-link" href="' . esc_url( $preview ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ver cómo queda', 'optimizador-pro' ) . '</a></p></div>';
		if ( $c['last'] ) {
			/* translators: %s: month */
			echo '<p class="opro-muted">' . esc_html( sprintf( __( 'Último envío automático: %s.', 'optimizador-pro' ), $c['last'] ) ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Vista previa del informe.
	 */
	public static function preview() {
		check_admin_referer( 'opro_report_preview' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sin permiso.', 'optimizador-pro' ) );
		}
		$r = OPRO_Report::build();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html><head><meta charset="utf-8"><title>' . esc_html( $r[0] ) . '</title></head><body style="background:#f0f0f1;padding:20px"><div style="background:#fff;padding:24px;max-width:700px;margin:0 auto">' . wp_kses_post( $r[1] ) . '</div></body></html>';
		exit;
	}

	/**
	 * Acciones.
	 *
	 * @param string $op Acción.
	 * @param string $id Dato.
	 * @return array|WP_Error|null
	 */
	public static function op( $op, $id ) {
		unset( $id );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verificado en el manejador AJAX.
		$post = function ( $k ) {
			return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
		};
		switch ( $op ) {
			case 'sh_start':
				OPRO_SiteHealth::start();
				return array( 'done' => false, 'msg' => __( 'Empezando…', 'optimizador-pro' ) );
			case 'sh_step':
				return OPRO_SiteHealth::step();
			case 'sh_redirect':
				return OPRO_SiteHealth::fix_broken( esc_url_raw( $post( 'from' ) ), esc_url_raw( $post( 'to' ) ) );
			case 'sh_desc':
				return OPRO_SiteHealth::fill_descriptions();
			case 'ai_access':
				$a = OPRO_Visibility::access( true );
				return array( 'changed' => array( $a['issues'] ? __( 'Hay robots de IA que no pueden entrar: mirá los pasos.', 'optimizador-pro' ) : __( 'Los robots de IA pueden leer el sitio.', 'optimizador-pro' ) ) );
			case 'vis_on':
				$r = OPRO_Admin::enable_fix( 'ai_visits' );
				return is_wp_error( $r ) ? $r : array( 'changed' => array( __( 'Medición activada: los datos se empiezan a contar desde ahora.', 'optimizador-pro' ) ) );
			case 'prompts_save':
				$marks = array();
				foreach ( array_keys( $_POST ) as $k ) {
					if ( preg_match( '/^m_(\d+)_([a-z]+)$/', (string) $k, $m ) && '1' === $post( $k ) ) {
						$marks[ (int) $m[1] ][ $m[2] ] = 1;
					}
				}
				$raw = isset( $_POST['prompts'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompts'] ) ) : '';
				OPRO_Visibility::save_prompts( $raw, $marks, $post( 'month' ) );
				return array( 'changed' => array( __( 'Guardado.', 'optimizador-pro' ) ) );
			case 'verify_save':
				$in = array();
				foreach ( array_keys( OPRO_Visibility::verify_services() ) as $k ) {
					$in[ 'v_' . $k ] = isset( $_POST[ 'v_' . $k ] ) ? wp_unslash( $_POST[ 'v_' . $k ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Se limpia en save_verify().
				}
				$saved = OPRO_Visibility::save_verify( $in );
				if ( class_exists( 'OPRO_Cache' ) ) {
					OPRO_Cache::purge_all();
				}
				/* translators: %d: n */
				return array( 'changed' => array( sprintf( __( 'Guardado: %d códigos en la home.', 'optimizador-pro' ), count( $saved ) ) ) );
			case 'rep_save':
				return OPRO_Report::save( '1' === $post( 'on' ), $post( 'to' ) );
			case 'rep_send':
				$c  = OPRO_Report::config();
				$to = '' !== $c['to'] ? $c['to'] : (string) get_option( 'admin_email' );
				/* translators: %s: emails */
				return OPRO_Report::send( $to ) ? array( 'changed' => array( sprintf( __( 'Enviado a %s.', 'optimizador-pro' ), $to ) ) ) : new WP_Error( 'opro', __( 'WordPress no pudo enviar el correo (revisá el envío de correos del sitio).', 'optimizador-pro' ) );
		}
		// phpcs:enable
		return null;
	}
}
