<?php
/**
 * Gestor de código: HTML, CSS y JavaScript en el header, el body o el footer.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Snippets propios (reemplazo de WPCode sin PHP).
 */
class OPRO_Snippets {

	const OPTION     = 'opro_snippets';
	const REV_OPTION = 'opro_snippets_rev';
	const MAX_REV    = 8;
	const MAX_CODE   = 200000;

	/**
	 * ¿Hay snippets retrasados en esta página?
	 *
	 * @var bool
	 */
	private static $needs_loader = false;

	/**
	 * Hooks del frontend.
	 */
	public static function init() {
		add_shortcode( 'opro_snippet', array( __CLASS__, 'shortcode' ) );
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'out_head' ), 20 );
		add_action( 'wp_body_open', array( __CLASS__, 'out_body' ), 5 );
		add_action( 'wp_footer', array( __CLASS__, 'out_footer' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'loader' ), 999 );
		add_filter( 'the_content', array( __CLASS__, 'out_content' ), 20 );
	}

	/* =====================================================================
	 * Datos
	 * ================================================================== */

	/**
	 * Ubicaciones.
	 *
	 * @return array
	 */
	public static function locations() {
		return array(
			'head'           => __( 'Header (dentro de <head>)', 'optimizador-pro' ),
			'body'           => __( 'Inicio del body (después de <body>)', 'optimizador-pro' ),
			'footer'         => __( 'Footer (antes de </body>)', 'optimizador-pro' ),
			'before_content' => __( 'Antes del contenido de páginas y entradas', 'optimizador-pro' ),
			'after_content'  => __( 'Después del contenido de páginas y entradas', 'optimizador-pro' ),
			'shortcode'      => __( 'Solo con shortcode (lo pegás donde quieras, por ejemplo en Elementor)', 'optimizador-pro' ),
		);
	}

	/**
	 * Tipos.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'html' => 'HTML',
			'css'  => 'CSS',
			'js'   => 'JavaScript',
		);
	}

	/**
	 * Alcances.
	 *
	 * @return array
	 */
	public static function scopes() {
		return array(
			'all'      => __( 'Todo el sitio', 'optimizador-pro' ),
			'front'    => __( 'Solo la página de inicio', 'optimizador-pro' ),
			'singular' => __( 'Todas las páginas y entradas', 'optimizador-pro' ),
			'pages'    => __( 'Solo páginas', 'optimizador-pro' ),
			'posts'    => __( 'Solo entradas del blog', 'optimizador-pro' ),
			'include'  => __( 'Solo en las páginas que elija', 'optimizador-pro' ),
			'exclude'  => __( 'En todo el sitio menos las páginas que elija', 'optimizador-pro' ),
		);
	}

	/**
	 * Valores por defecto de un snippet.
	 *
	 * @return array
	 */
	public static function blank() {
		return array(
			'id'       => '',
			'title'    => '',
			'type'     => 'html',
			'code'     => '',
			'location' => 'head',
			'scope'    => 'all',
			'ids'      => array(),
			'device'   => 'all',
			'users'    => 'all',
			'delay'    => false,
			'active'   => false,
			'priority' => 10,
			'source'   => '',
			'note'     => '',
			'created'  => 0,
			'modified' => 0,
		);
	}

	/**
	 * Todos los snippets.
	 *
	 * @return array id => snippet.
	 */
	public static function all() {
		$v = get_option( self::OPTION, array() );
		if ( ! is_array( $v ) ) {
			return array();
		}
		$out = array();
		foreach ( $v as $id => $s ) {
			if ( is_array( $s ) && is_string( $id ) && '' !== $id ) {
				$out[ $id ] = array_merge( self::blank(), $s, array( 'id' => $id ) );
			}
		}
		return $out;
	}

	/**
	 * Un snippet.
	 *
	 * @param string $id Id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Guarda la lista completa.
	 *
	 * @param array $all Snippets.
	 */
	private static function store( $all ) {
		$clean = array();
		foreach ( $all as $id => $s ) {
			unset( $s['id'] );
			$clean[ $id ] = $s;
		}
		update_option( self::OPTION, $clean, true );
		if ( class_exists( 'OPRO_Autofix' ) ) {
			OPRO_Autofix::after_change();
		}
	}

	/**
	 * Valida y normaliza los datos de un formulario.
	 *
	 * @param array $in Datos.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$s           = self::blank();
		$s['title']  = isset( $in['title'] ) ? mb_substr( sanitize_text_field( (string) $in['title'] ), 0, 120 ) : '';
		$s['type']   = ( isset( $in['type'] ) && isset( self::types()[ $in['type'] ] ) ) ? $in['type'] : 'html';
		$s['code']   = isset( $in['code'] ) ? substr( str_replace( "\r\n", "\n", (string) $in['code'] ), 0, self::MAX_CODE ) : '';
		$s['location'] = ( isset( $in['location'] ) && isset( self::locations()[ $in['location'] ] ) ) ? $in['location'] : 'head';
		$s['scope']  = ( isset( $in['scope'] ) && isset( self::scopes()[ $in['scope'] ] ) ) ? $in['scope'] : 'all';
		$ids         = isset( $in['ids'] ) ? $in['ids'] : array();
		if ( is_string( $ids ) ) {
			$ids = preg_split( '/[\s,]+/', $ids );
		}
		$s['ids']    = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
		$s['device'] = ( isset( $in['device'] ) && in_array( $in['device'], array( 'all', 'mobile', 'desktop' ), true ) ) ? $in['device'] : 'all';
		$s['users']  = ( isset( $in['users'] ) && in_array( $in['users'], array( 'all', 'guests', 'logged' ), true ) ) ? $in['users'] : 'all';
		$s['delay']  = ! empty( $in['delay'] ) && 'css' !== $s['type'];
		$s['active'] = ! empty( $in['active'] );
		$s['priority'] = isset( $in['priority'] ) ? max( 1, min( 99, (int) $in['priority'] ) ) : 10;
		if ( '' === $s['title'] ) {
			$s['title'] = __( 'Snippet sin título', 'optimizador-pro' );
		}
		return $s;
	}

	/**
	 * Guarda un snippet (nuevo o existente) y lo registra en el historial.
	 *
	 * @param array  $data  Datos ya validados con sanitize().
	 * @param string $id    Id existente o vacío para crear.
	 * @param string $label Etiqueta para el historial (opcional).
	 * @return string|WP_Error Id.
	 */
	public static function save( $data, $id = '', $label = '' ) {
		if ( ! self::can_edit() ) {
			return new WP_Error( 'opro_snip', __( 'Tu usuario no puede guardar código HTML o JavaScript (requiere el permiso unfiltered_html).', 'optimizador-pro' ) );
		}
		if ( isset( $data['code'] ) && self::has_php( $data['code'] ) ) {
			return new WP_Error( 'opro_snip', __( 'El código contiene PHP. Por seguridad, el gestor solo acepta HTML, CSS y JavaScript.', 'optimizador-pro' ) );
		}
		$all = self::all();
		$old = ( $id && isset( $all[ $id ] ) ) ? $all[ $id ] : null;
		if ( $id && ! $old ) {
			return new WP_Error( 'opro_snip', __( 'Snippet no encontrado.', 'optimizador-pro' ) );
		}
		if ( ! $id ) {
			$id = self::new_id( $all );
		}
		$new             = array_merge( self::blank(), $old ? $old : array(), $data );
		$new['id']       = $id;
		$new['created']  = $old ? $old['created'] : time();
		$new['modified'] = time();
		if ( $old && $old['code'] !== $new['code'] ) {
			self::add_revision( $id, $old );
		}
		$all[ $id ] = $new;
		self::store( $all );
		if ( ! $label ) {
			/* translators: %s: title */
			$label = sprintf( $old ? __( 'Código editado: %s', 'optimizador-pro' ) : __( 'Código creado: %s', 'optimizador-pro' ), $new['title'] );
		}
		OPRO_Changes::record( $label, 'snippets', array( 'rows' => array( array( 'id' => $id, 'old' => $old, 'new' => $new ) ) ), array( $new['title'] ) );
		if ( ! empty( $new['active'] ) || ! empty( $old['active'] ) ) {
			// La próxima pantalla del panel revisa que la home siga bien.
			set_transient( 'opro_postcheck_' . get_current_user_id(), 1, 10 * MINUTE_IN_SECONDS );
		}
		return $id;
	}

	/**
	 * Activa o desactiva.
	 *
	 * @param string $id     Id.
	 * @param bool   $active Estado.
	 * @return true|WP_Error
	 */
	public static function set_active( $id, $active ) {
		$s = self::get( $id );
		if ( ! $s ) {
			return new WP_Error( 'opro_snip', __( 'Snippet no encontrado.', 'optimizador-pro' ) );
		}
		/* translators: %s: title */
		$label = sprintf( $active ? __( 'Código activado: %s', 'optimizador-pro' ) : __( 'Código desactivado: %s', 'optimizador-pro' ), $s['title'] );
		$r     = self::save( array( 'active' => (bool) $active ), $id, $label );
		return is_wp_error( $r ) ? $r : true;
	}

	/**
	 * Elimina un snippet (se puede deshacer desde el historial).
	 *
	 * @param string $id Id.
	 * @return true|WP_Error
	 */
	public static function delete( $id ) {
		if ( ! self::can_edit() ) {
			return new WP_Error( 'opro_snip', __( 'Sin permisos.', 'optimizador-pro' ) );
		}
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return new WP_Error( 'opro_snip', __( 'Snippet no encontrado.', 'optimizador-pro' ) );
		}
		$old = $all[ $id ];
		unset( $all[ $id ] );
		self::store( $all );
		/* translators: %s: title */
		OPRO_Changes::record( sprintf( __( 'Código eliminado: %s', 'optimizador-pro' ), $old['title'] ), 'snippets', array( 'rows' => array( array( 'id' => $id, 'old' => $old, 'new' => null ) ) ), array( $old['title'] ) );
		return true;
	}

	/**
	 * Restaura filas del historial (usado por OPRO_Changes). Solo si nadie lo modificó después.
	 *
	 * @param array $rows Filas [ id, old, new ].
	 * @return int Filas salteadas.
	 */
	public static function restore_rows( $rows ) {
		$all     = self::all();
		$skipped = 0;
		foreach ( (array) $rows as $row ) {
			$id  = isset( $row['id'] ) ? (string) $row['id'] : '';
			$cur = isset( $all[ $id ] ) ? $all[ $id ] : null;
			if ( ! self::same_snippet( $cur, isset( $row['new'] ) ? $row['new'] : null ) ) {
				$skipped++;
				continue;
			}
			if ( empty( $row['old'] ) ) {
				unset( $all[ $id ] );
			} else {
				$all[ $id ] = array_merge( self::blank(), $row['old'], array( 'id' => $id ) );
			}
		}
		self::store( $all );
		return $skipped;
	}

	/**
	 * Compara dos versiones ignorando la fecha de modificación.
	 *
	 * @param array|null $a Versión A.
	 * @param array|null $b Versión B.
	 * @return bool
	 */
	private static function same_snippet( $a, $b ) {
		if ( null === $a || null === $b ) {
			return null === $a && null === $b;
		}
		foreach ( array( 'title', 'type', 'code', 'location', 'scope', 'ids', 'device', 'users', 'delay', 'active', 'priority' ) as $k ) {
			$va = isset( $a[ $k ] ) ? $a[ $k ] : null;
			$vb = isset( $b[ $k ] ) ? $b[ $k ] : null;
			if ( is_bool( $va ) || is_bool( $vb ) ) {
				$va = (bool) $va;
				$vb = (bool) $vb;
			}
			if ( 'priority' === $k ) {
				$va = (int) $va;
				$vb = (int) $vb;
			}
			if ( $va !== $vb ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Id nuevo.
	 *
	 * @param array $all Existentes.
	 * @return string
	 */
	private static function new_id( $all ) {
		do {
			// Siempre empieza con una letra: un ID de solo números se volvería clave numérica y PHP lo renumeraría.
			$id = 's' . substr( md5( uniqid( '', true ) . wp_rand() ), 0, 7 );
		} while ( isset( $all[ $id ] ) );
		return $id;
	}

	/**
	 * Revisiones guardadas.
	 *
	 * @param string $id Id.
	 * @return array
	 */
	public static function revisions( $id ) {
		$all = get_option( self::REV_OPTION, array() );
		return ( is_array( $all ) && isset( $all[ $id ] ) && is_array( $all[ $id ] ) ) ? $all[ $id ] : array();
	}

	/**
	 * Agrega una revisión del código anterior.
	 *
	 * @param string $id  Id.
	 * @param array  $old Versión anterior.
	 */
	private static function add_revision( $id, $old ) {
		$all = get_option( self::REV_OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		$rev = isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : array();
		array_unshift(
			$rev,
			array(
				'time' => (int) ( $old['modified'] ? $old['modified'] : time() ),
				'code' => $old['code'],
			)
		);
		$all[ $id ] = array_slice( $rev, 0, self::MAX_REV );
		update_option( self::REV_OPTION, $all, false );
	}

	/**
	 * ¿El usuario actual puede crear o editar código?
	 *
	 * @return bool
	 */
	public static function can_edit() {
		return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
	}

	/**
	 * ¿El código tiene PHP?
	 *
	 * @param string $code Código.
	 * @return bool
	 */
	public static function has_php( $code ) {
		return (bool) preg_match( '/<\?(php|=)|<\?\s/i', (string) $code );
	}

	/* =====================================================================
	 * Salida
	 * ================================================================== */

	/**
	 * ¿Se cumple la condición de páginas y usuarios?
	 *
	 * @param array $s Snippet.
	 * @return bool
	 */
	public static function matches( $s ) {
		if ( 'guests' === $s['users'] && is_user_logged_in() ) {
			return false;
		}
		if ( 'logged' === $s['users'] && ! is_user_logged_in() ) {
			return false;
		}
		$qid     = (int) get_queried_object_id();
		$is_post = is_singular() || is_front_page() || is_home();
		switch ( $s['scope'] ) {
			case 'front':
				return is_front_page();
			case 'singular':
				return is_singular();
			case 'pages':
				return is_page();
			case 'posts':
				return is_singular( 'post' );
			case 'include':
				return $is_post && $qid && in_array( $qid, $s['ids'], true );
			case 'exclude':
				return ! ( $is_post && $qid && in_array( $qid, $s['ids'], true ) );
		}
		return true;
	}

	/**
	 * Snippets activos de una ubicación que aplican a esta página.
	 *
	 * @param string $location Ubicación.
	 * @return array
	 */
	private static function for_location( $location ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['elementor-preview'] ) || is_feed() || is_embed() ) {
			return array();
		}
		$list = array();
		foreach ( self::all() as $s ) {
			if ( $s['active'] && $s['location'] === $location && '' !== trim( $s['code'] ) && self::matches( $s ) ) {
				$list[] = $s;
			}
		}
		usort(
			$list,
			function ( $a, $b ) {
				return (int) $a['priority'] <=> (int) $b['priority'];
			}
		);
		return $list;
	}

	/**
	 * HTML final de un snippet.
	 *
	 * @param array $s Snippet.
	 * @return string
	 */
	public static function render( $s ) {
		$code  = trim( $s['code'] );
		$id    = 'opro-snippet-' . preg_replace( '/[^a-z0-9]/', '', $s['id'] );
		$media = '';
		if ( 'mobile' === $s['device'] ) {
			$media = '(max-width: 767px)';
		} elseif ( 'desktop' === $s['device'] ) {
			$media = '(min-width: 768px)';
		}
		if ( 'css' === $s['type'] && ! preg_match( '/<style[\s>]/i', $code ) ) {
			return '<style id="' . esc_attr( $id ) . '"' . ( $media ? ' media="' . esc_attr( $media ) . '"' : '' ) . '>' . "\n" . str_ireplace( '</style', '<\/style', $code ) . "\n</style>\n";
		}
		if ( 'js' === $s['type'] && ! preg_match( '/<script[\s>]/i', $code ) ) {
			$code = '<script id="' . esc_attr( $id ) . '">' . "\n" . str_ireplace( '</script', '<\/script', $code ) . "\n</script>";
		}
		if ( ! $s['delay'] && ! $media ) {
			return "<!-- Optimizador Pro: {$s['id']} -->\n" . $code . "\n";
		}
		// Retrasado o por dispositivo: se guarda en un <template> y se inserta desde el navegador
		// (funciona con la caché de página, que es la misma para móvil y escritorio).
		$attrs = ' data-opro-snippet="' . esc_attr( $s['id'] ) . '"';
		if ( $media ) {
			$attrs .= ' data-opro-media="' . esc_attr( $media ) . '"';
		}
		if ( $s['delay'] ) {
			self::$needs_loader = true;
			return '<template data-opro-delay' . $attrs . '>' . $code . "</template>\n";
		}
		return '<template' . $attrs . '>' . $code . '</template><script>' . self::inject_js() . '(document.currentScript.previousElementSibling);</script>' . "\n";
	}

	/**
	 * Función JS que inserta el contenido de un <template> ejecutando sus scripts en orden.
	 *
	 * @return string
	 */
	private static function inject_js() {
		return '(function(t){if(!t||t.getAttribute("data-done"))return;t.setAttribute("data-done","1");var m=t.getAttribute("data-opro-media");if(m&&window.matchMedia&&!window.matchMedia(m).matches)return;var n=Array.prototype.slice.call(t.content.cloneNode(true).childNodes),p=t.parentNode,r=t.nextSibling;(function next(){if(!n.length)return;var e=n.shift();if(e.nodeName==="SCRIPT"){var s=document.createElement("script");for(var i=0;i<e.attributes.length;i++)s.setAttribute(e.attributes[i].name,e.attributes[i].value);s.text=e.text;if(e.src&&!e.async&&!e.defer){s.onload=s.onerror=next;p.insertBefore(s,r);return;}p.insertBefore(s,r);}else{p.insertBefore(e,r);}next();})();})';
	}

	/**
	 * Imprime una ubicación.
	 *
	 * @param string $location Ubicación.
	 */
	private static function output( $location ) {
		foreach ( self::for_location( $location ) as $s ) {
			echo self::render( $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Código cargado por un administrador con unfiltered_html.
		}
	}

	/** Header. */
	public static function out_head() {
		self::output( 'head' );
	}

	/** Inicio del body. */
	public static function out_body() {
		self::output( 'body' );
	}

	/** Footer. */
	public static function out_footer() {
		self::output( 'footer' );
	}

	/**
	 * Antes y después del contenido.
	 *
	 * @param string $content Contenido.
	 * @return string
	 */
	public static function out_content( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$before = '';
		$after  = '';
		foreach ( self::for_location( 'before_content' ) as $s ) {
			$before .= self::render( $s );
		}
		foreach ( self::for_location( 'after_content' ) as $s ) {
			$after .= self::render( $s );
		}
		return $before . $content . $after;
	}

	/**
	 * Shortcode [opro_snippet id="..."].
	 *
	 * @param array $atts Atributos.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => '' ), $atts, 'opro_snippet' );
		$s    = self::get( preg_replace( '/[^a-z0-9]/', '', (string) $atts['id'] ) );
		if ( ! $s || ! $s['active'] || is_admin() ) {
			return '';
		}
		return self::render( $s );
	}

	/**
	 * Cargador de los snippets retrasados: primera interacción o 4 s después de cargar.
	 */
	public static function loader() {
		if ( ! self::$needs_loader ) {
			return;
		}
		$js = '(function(){var go=false,ev=["keydown","mousedown","mousemove","touchstart","scroll","wheel"],inj=' . self::inject_js() . ';function run(){if(go)return;go=true;ev.forEach(function(e){window.removeEventListener(e,run,{passive:true});});document.querySelectorAll("template[data-opro-delay]").forEach(function(t){inj(t);});}ev.forEach(function(e){window.addEventListener(e,run,{passive:true});});window.addEventListener("load",function(){setTimeout(run,4000);});})();';
		echo '<script id="opro-delay-loader">' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/* =====================================================================
	 * Duplicados de seguimiento
	 * ================================================================== */

	/**
	 * IDs de seguimiento que aparecen en un código.
	 *
	 * @param string $code Código.
	 * @return array Lista de IDs ("GA4 G-XXXX", "GTM-XXXX", "Meta Pixel 123", …).
	 */
	public static function tracking_ids( $code ) {
		$ids = array();
		if ( preg_match_all( '/\b(G-[A-Z0-9]{6,12}|GTM-[A-Z0-9]{4,12}|AW-\d{6,12}|UA-\d{4,10}-\d{1,4})\b/', (string) $code, $m ) ) {
			foreach ( $m[1] as $v ) {
				$ids[] = $v;
			}
		}
		if ( preg_match_all( '/fbq\(\s*[\'"]init[\'"]\s*,\s*[\'"]?(\d{8,20})/', (string) $code, $m ) ) {
			foreach ( $m[1] as $v ) {
				$ids[] = 'Meta Pixel ' . $v;
			}
		}
		if ( preg_match_all( '/clarity\.ms\/tag\/["\']?\s*\+?\s*["\']?([a-z0-9]{8,12})|\(window,\s*document,\s*["\']clarity["\']\s*,\s*["\']script["\']\s*,\s*["\']([a-z0-9]{8,12})["\']/i', (string) $code, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $row ) {
				$ids[] = 'Clarity ' . ( ! empty( $row[2] ) ? $row[2] : $row[1] );
			}
		}
		if ( self::has_org_schema( $code ) ) {
			$ids[] = 'Schema Organization';
		}
		if ( preg_match( '/<meta[^>]+(property|name)\s*=\s*["\'](og:title|og:description|twitter:title|twitter:description|description)["\']/i', (string) $code ) ) {
			$ids[] = 'Meta SEO';
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * ¿El código publica un schema de empresa? (también con "@type": [ "ProfessionalService", "LocalBusiness" ]).
	 *
	 * @param string $code Código.
	 * @return bool
	 */
	public static function has_org_schema( $code ) {
		$code = (string) $code;
		if ( ! preg_match( '/application\/ld\+json/i', $code ) ) {
			return false;
		}
		$org = '(Organization|LocalBusiness|Corporation|ProfessionalService|[A-Z][A-Za-z]*(Business|Agency|Service|Store|Office))';
		return (bool) preg_match( '/"@type"\s*:\s*(\[[^\]]*"' . $org . '"|"' . $org . '")/', $code );
	}

	/**
	 * Explicación y solución de cada tipo de duplicado.
	 *
	 * @param string $id ID.
	 * @return string
	 */
	public static function duplicate_hint( $id ) {
		if ( 'Schema Organization' === $id ) {
			return __( 'Google y las IA ven varias versiones de tu empresa (a veces con datos viejos o logos rotos). Pasá los datos buenos a SEO y GEO → Datos de la empresa y desactivá el código.', 'optimizador-pro' );
		}
		if ( 'Meta SEO' === $id ) {
			return __( 'La página queda con dos títulos y descripciones para Google y las redes. Desactivá el código: el SEO del sitio ya los genera (cargá tu texto en la caja SEO de cada página).', 'optimizador-pro' );
		}
		return __( 'Cada visita se cuenta dos veces y el sitio carga el mismo script de más. Dejá uno solo (lo ideal: todo dentro de GTM).', 'optimizador-pro' );
	}

	/**
	 * IDs repetidos entre los snippets activos, GTM del plugin, el schema del plugin y WPCode / Elementor.
	 *
	 * @return array ID => lista de fuentes (solo los que aparecen en 2 o más lugares).
	 */
	public static function duplicates() {
		$map = array();
		$add = function ( $id, $src ) use ( &$map ) {
			$map[ $id ][] = $src;
		};
		foreach ( self::all() as $s ) {
			if ( ! $s['active'] ) {
				continue;
			}
			foreach ( self::tracking_ids( $s['code'] ) as $id ) {
				/* translators: %s: title */
				$add( $id, sprintf( __( 'Código: %s', 'optimizador-pro' ), $s['title'] ) );
			}
		}
		$all = OPRO_Settings::all();
		if ( OPRO_Settings::on( 'gtm' ) && $all['gtm_id'] ) {
			$add( strtoupper( $all['gtm_id'] ), __( 'GTM de Optimizador Pro', 'optimizador-pro' ) );
		}
		if ( OPRO_Settings::on( 'schema' ) ) {
			$add( 'Schema Organization', __( 'Schema de Optimizador Pro', 'optimizador-pro' ) );
		}
		if ( class_exists( 'OPRO_SEO_Meta' ) && OPRO_SEO_Meta::active() ) {
			$add( 'Meta SEO', __( 'SEO de Optimizador Pro', 'optimizador-pro' ) );
		} elseif ( class_exists( 'OPRO_SEO_GEO' ) && OPRO_SEO_GEO::seo_plugin_active() ) {
			$add( 'Meta SEO', __( 'Plugin de SEO', 'optimizador-pro' ) );
		}
		if ( function_exists( 'post_type_exists' ) && class_exists( 'OPRO_Autofix' ) ) {
			foreach ( OPRO_Autofix::tracking_snippets() as $sn ) {
				if ( ! $sn['active'] ) {
					continue;
				}
				$p = get_post( $sn['id'] );
				if ( ! $p ) {
					continue;
				}
				foreach ( self::tracking_ids( $p->post_content ) as $id ) {
					$add( $id, $sn['source'] . ': ' . $sn['title'] );
				}
			}
		}
		return array_filter(
			$map,
			function ( $srcs ) {
				return count( $srcs ) > 1;
			}
		);
	}

	/* =====================================================================
	 * Importar desde WPCode
	 * ================================================================== */

	/**
	 * Snippets de WPCode con su equivalencia.
	 *
	 * @return array
	 */
	public static function wpcode_list() {
		if ( ! function_exists( 'get_posts' ) || ! self::wpcode_has_posts() ) {
			return array();
		}
		$posts    = get_posts(
			array(
				'post_type'        => 'wpcode',
				'post_status'      => array( 'publish', 'draft', 'private', 'pending' ),
				'numberposts'      => 300,
				'suppress_filters' => true,
				'orderby'          => 'ID',
				'order'            => 'ASC',
			)
		);
		$imported = array();
		foreach ( self::all() as $s ) {
			if ( 0 === strpos( $s['source'], 'wpcode:' ) ) {
				$imported[ (int) substr( $s['source'], 7 ) ] = $s['id'];
			}
		}
		$locmap = array(
			'site_wide_header' => 'head',
			'site_wide_body'   => 'body',
			'site_wide_footer' => 'footer',
			'before_content'   => 'before_content',
			'after_content'    => 'after_content',
		);
		$out = array();
		foreach ( $posts as $p ) {
			$type  = self::term_slug( $p->ID, 'wpcode_type' );
			$loc   = self::term_slug( $p->ID, 'wpcode_location' );
			$auto  = get_post_meta( $p->ID, '_wpcode_auto_insert', true );
			$code  = (string) $p->post_content;
			$item  = array(
				'id'       => (int) $p->ID,
				'title'    => $p->post_title ? $p->post_title : __( '(sin título)', 'optimizador-pro' ),
				'active'   => 'publish' === $p->post_status,
				'wtype'    => $type ? $type : 'html',
				'wloc'     => $loc,
				'code'     => $code,
				'ok'       => true,
				'reason'   => '',
				'imported' => isset( $imported[ $p->ID ] ) ? $imported[ $p->ID ] : '',
				'map'      => array(),
			);
			$otype = 'html';
			if ( 'css' === $type ) {
				$otype = 'css';
			} elseif ( 'js' === $type ) {
				$otype = 'js';
			} elseif ( in_array( $type, array( 'php' ), true ) || ( 'universal' === $type && self::has_php( $code ) ) ) {
				$item['ok']     = false;
				$item['reason'] = __( 'PHP: se pasa desde "Snippets PHP" (abajo).', 'optimizador-pro' );
			} elseif ( in_array( $type, array( 'scss', 'blocks' ), true ) ) {
				$item['ok']     = false;
				$item['reason'] = __( 'Tipo no compatible (SCSS o bloques): pasalo a CSS o HTML a mano.', 'optimizador-pro' );
			}
			if ( $item['ok'] && self::has_php( $code ) ) {
				$item['ok']     = false;
				$item['reason'] = __( 'Contiene PHP: se pasa desde "Snippets PHP" (abajo).', 'optimizador-pro' );
			}
			$location = ( '0' === (string) $auto || '' === $loc ) ? 'shortcode' : ( isset( $locmap[ $loc ] ) ? $locmap[ $loc ] : '' );
			if ( $item['ok'] && '' === $location ) {
				$location     = 'footer';
				/* translators: %s: WPCode location */
				$item['note'] = sprintf( __( 'Ubicación de WPCode "%s" sin equivalente exacto: se importa en el footer, revisala.', 'optimizador-pro' ), $loc );
			}
			$device = (string) get_post_meta( $p->ID, '_wpcode_device_type', true );
			$prio   = (int) get_post_meta( $p->ID, '_wpcode_priority', true );
			$cond   = get_post_meta( $p->ID, '_wpcode_conditional_logic_enabled', true );
			if ( $item['ok'] && $cond && '0' !== (string) $cond ) {
				$item['note'] = trim( ( isset( $item['note'] ) ? $item['note'] . ' ' : '' ) . __( 'Tenía condiciones de WPCode: se importa para todo el sitio, ajustá dónde se carga.', 'optimizador-pro' ) );
			}
			$item['map'] = array(
				'title'    => $item['title'],
				'type'     => $otype,
				'code'     => $code,
				'location' => $location ? $location : 'footer',
				'scope'    => 'all',
				'device'   => in_array( $device, array( 'mobile', 'desktop' ), true ) ? $device : 'all',
				'priority' => $prio ? max( 1, min( 99, $prio ) ) : 10,
			);
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * ¿Hay snippets de WPCode en la base (aunque WPCode esté desactivado)?
	 *
	 * @return bool
	 */
	public static function wpcode_has_posts() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'wpcode' AND post_status IN ('publish','draft','private','pending')" ) > 0;
	}

	/**
	 * ¿WPCode está activo (sus snippets se ejecutan)?
	 *
	 * @return bool
	 */
	public static function wpcode_running() {
		return function_exists( 'post_type_exists' ) && post_type_exists( 'wpcode' );
	}

	/**
	 * Primer término de una taxonomía.
	 *
	 * @param int    $post_id  ID.
	 * @param string $taxonomy Taxonomía.
	 * @return string
	 */
	private static function term_slug( $post_id, $taxonomy ) {
		if ( function_exists( 'taxonomy_exists' ) && ! taxonomy_exists( $taxonomy ) ) {
			// WPCode desactivado: sus taxonomías no están registradas, pero los datos siguen en la base.
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$slug = $wpdb->get_var( $wpdb->prepare( "SELECT t.slug FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy = %s AND tr.object_id = %d LIMIT 1", $taxonomy, $post_id ) );
			return $slug ? (string) $slug : '';
		}
		if ( ! function_exists( 'wp_get_post_terms' ) ) {
			return '';
		}
		$terms = wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'slugs' ) );
		return ( ! is_wp_error( $terms ) && $terms ) ? (string) $terms[0] : '';
	}

	/**
	 * Importa los snippets compatibles de WPCode como inactivos (no se duplica nada).
	 *
	 * @return array|WP_Error [ imported, skipped ].
	 */
	public static function import_wpcode() {
		if ( ! self::can_edit() ) {
			return new WP_Error( 'opro_snip', __( 'Sin permisos.', 'optimizador-pro' ) );
		}
		$all      = self::all();
		$rows     = array();
		$imported = array();
		$skipped  = array();
		foreach ( self::wpcode_list() as $w ) {
			if ( ! $w['ok'] ) {
				$skipped[] = $w['title'] . ': ' . $w['reason'];
				continue;
			}
			if ( $w['imported'] ) {
				continue;
			}
			// Los ejemplos de fábrica de WPCode ("Thank you for reading this post…") no se importan.
			if ( class_exists( 'OPRO_Assist' ) && OPRO_Assist::is_wpcode_sample( $w['code'], $w['title'] ) ) {
				$skipped[] = $w['title'] . ': ' . __( 'ejemplo de fábrica de WPCode', 'optimizador-pro' );
				continue;
			}
			$id               = self::new_id( $all );
			$s                = array_merge( self::blank(), $w['map'] );
			$s['id']          = $id;
			$s['source']      = 'wpcode:' . $w['id'];
			$s['note']        = isset( $w['note'] ) ? $w['note'] : '';
			$s['active']      = false;
			$s['wpcode_was']  = $w['active'];
			$s['created']     = time();
			$s['modified']    = time();
			$all[ $id ]       = $s;
			$rows[]           = array(
				'id'  => $id,
				'old' => null,
				'new' => $s,
			);
			$imported[] = $w['title'];
		}
		if ( ! $rows ) {
			return $skipped ? new WP_Error( 'opro_snip', __( 'No hay snippets compatibles para importar.', 'optimizador-pro' ) . ' ' . implode( ' · ', $skipped ) ) : new WP_Error( 'opro_snip', __( 'Ya estaban todos importados.', 'optimizador-pro' ) );
		}
		self::store( $all );
		/* translators: %d: count */
		OPRO_Changes::record( sprintf( __( 'Importados %d snippets de WPCode (inactivos)', 'optimizador-pro' ), count( $rows ) ), 'snippets', array( 'rows' => $rows ), $imported );
		return array(
			'changed' => $imported,
			'skipped' => $skipped,
		);
	}

	/**
	 * Activa los importados que estaban activos en WPCode y desactiva los originales, en un solo paso deshacible.
	 *
	 * @return array|WP_Error
	 */
	public static function swap_wpcode() {
		if ( ! self::can_edit() ) {
			return new WP_Error( 'opro_snip', __( 'Sin permisos.', 'optimizador-pro' ) );
		}
		$all   = self::all();
		$rows  = array();
		$posts = array();
		$names = array();
		foreach ( $all as $id => $s ) {
			if ( 0 !== strpos( $s['source'], 'wpcode:' ) ) {
				continue;
			}
			$pid = (int) substr( $s['source'], 7 );
			$p   = get_post( $pid );
			if ( ! $p || 'wpcode' !== $p->post_type || 'publish' !== $p->post_status ) {
				continue; // Solo se reemplazan los que siguen activos en WPCode.
			}
			$old = $s;
			if ( ! $s['active'] ) {
				$s['active']   = true;
				$s['modified'] = time();
				$all[ $id ]    = $s;
				$rows[]        = array(
					'id'  => $id,
					'old' => $old,
					'new' => $s,
				);
			}
			$posts[] = array(
				'post_id' => $pid,
				'old'     => 'publish',
				'new'     => 'draft',
			);
			$names[] = $s['title'];
		}
		if ( ! $posts ) {
			return new WP_Error( 'opro_snip', __( 'No hay snippets activos en WPCode que ya estén importados.', 'optimizador-pro' ) );
		}
		self::store( $all );
		foreach ( $posts as $row ) {
			wp_update_post(
				array(
					'ID'          => $row['post_id'],
					'post_status' => 'draft',
				)
			);
		}
		OPRO_Autofix::refresh_snippet_caches();
		/* translators: %d: count */
		OPRO_Changes::record( sprintf( __( '%d snippets pasados de WPCode a Optimizador Pro', 'optimizador-pro' ), count( $posts ) ), 'snippets', array( 'rows' => $rows, 'posts' => $posts ), $names );
		OPRO_Autofix::after_change();
		return array( 'changed' => $names );
	}

	/**
	 * PHP de WPCode listo para pegar en el functions.php del tema hijo.
	 *
	 * @return string
	 */
	public static function wpcode_php_export() {
		$out = '';
		foreach ( self::wpcode_list() as $w ) {
			if ( 'php' !== $w['wtype'] && ! ( 'universal' === $w['wtype'] && self::has_php( $w['code'] ) ) ) {
				continue;
			}
			$code = trim( preg_replace( '/^\s*<\?php/i', '', $w['code'] ) );
			$out .= "\n// ===== WPCode #{$w['id']}: " . str_replace( array( "\r", "\n" ), ' ', $w['title'] ) . ( $w['active'] ? '' : ' (estaba INACTIVO)' ) . " =====\n";
			$out .= ( $w['active'] ? '' : "/*\n" ) . $code . "\n" . ( $w['active'] ? '' : "*/\n" );
		}
		return $out;
	}

	/**
	 * Peso en bytes del código de un snippet.
	 *
	 * @param array $s Snippet.
	 * @return int
	 */
	public static function weight( $s ) {
		return strlen( (string) $s['code'] );
	}
}
