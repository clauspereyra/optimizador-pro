<?php
/**
 * Optimizaciones con un clic. Cada una se engancha solo si su interruptor está activo.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Optimizations {

	/**
	 * Registra los hooks de las optimizaciones activas.
	 */
	public static function init() {
		$on = array( 'OPRO_Settings', 'on' );

		if ( call_user_func( $on, 'disallow_file_edit' ) && ! defined( 'DISALLOW_FILE_EDIT' ) ) {
			define( 'DISALLOW_FILE_EDIT', true );
		}
		if ( call_user_func( $on, 'disable_emojis' ) ) {
			add_action( 'init', array( __CLASS__, 'disable_emojis' ) );
		}
		if ( call_user_func( $on, 'disable_comments' ) ) {
			self::disable_comments();
		}
		if ( call_user_func( $on, 'forms_where_used' ) && ! is_admin() ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'forms_hold' ), 9999 );
			add_filter( 'wpcf7_form_elements', array( __CLASS__, 'forms_release' ) );
			add_filter( 'do_shortcode_tag', array( __CLASS__, 'forms_shortcode' ), 10, 2 );
		}
		if ( call_user_func( $on, 'sitemap_no_xsl' ) ) {
			add_filter( 'wp_sitemaps_stylesheet_url', '__return_false' );
			add_filter( 'wp_sitemaps_stylesheet_index_url', '__return_false' );
		}
		if ( call_user_func( $on, 'disable_embeds' ) ) {
			add_action( 'init', array( __CLASS__, 'disable_embeds' ), 9999 );
		}
		if ( call_user_func( $on, 'dashicons_frontend' ) ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'dequeue_dashicons' ), 100 );
		}
		if ( call_user_func( $on, 'heartbeat' ) ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'heartbeat_frontend' ), 1 );
			add_filter( 'heartbeat_settings', array( __CLASS__, 'heartbeat_interval' ) );
		}
		if ( call_user_func( $on, 'limit_revisions' ) ) {
			add_filter( 'wp_revisions_to_keep', array( __CLASS__, 'limit_revisions' ), 10, 2 );
		}
		if ( call_user_func( $on, 'disable_self_pings' ) ) {
			add_action( 'pre_ping', array( __CLASS__, 'no_self_ping' ) );
		}
		if ( call_user_func( $on, 'remove_generator' ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}
		if ( call_user_func( $on, 'disable_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', '__return_empty_array' );
			add_filter( 'wp_headers', array( __CLASS__, 'remove_pingback_header' ) );
			remove_action( 'wp_head', 'rsd_link' );
		}
		if ( call_user_func( $on, 'block_user_enum' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'block_author_scan' ), 1 );
			add_filter( 'rest_endpoints', array( __CLASS__, 'restrict_user_endpoints' ) );
			add_filter( 'oembed_response_data', array( __CLASS__, 'strip_oembed_author' ) );
		}
		if ( call_user_func( $on, 'wc_fragments' ) ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'wc_fragments' ), 99 );
		}
		if ( call_user_func( $on, 'indexnow' ) ) {
			OPRO_IndexNow::init();
		}
		if ( call_user_func( $on, 'lcp_preload' ) ) {
			add_action( 'wp_head', array( __CLASS__, 'lcp_preload' ), 1 );
		}
		if ( call_user_func( $on, 'preconnect' ) ) {
			add_filter( 'wp_resource_hints', array( __CLASS__, 'preconnect' ), 10, 2 );
		}
		if ( call_user_func( $on, 'gtm' ) && OPRO_Settings::get( 'gtm_id' ) ) {
			add_action( 'wp_head', array( __CLASS__, 'gtm_head' ), 2 );
			add_action( 'wp_body_open', array( __CLASS__, 'gtm_body' ), 1 );
		}
		if ( call_user_func( $on, 'webp_upload' ) ) {
			add_filter( 'image_editor_output_format', array( __CLASS__, 'webp_output' ) );
		}
		if ( call_user_func( $on, 'resize_upload' ) ) {
			add_filter( 'big_image_size_threshold', array( __CLASS__, 'big_image_threshold' ), 20 );
			add_filter( 'wp_editor_set_quality', array( __CLASS__, 'jpeg_quality' ), 20 );
			add_filter( 'jpeg_quality', array( __CLASS__, 'jpeg_quality' ), 20 );
		}
	}

	/**
	 * Emojis.
	 */
	public static function disable_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter(
			'tiny_mce_plugins',
			function ( $plugins ) {
				return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : $plugins;
			}
		);
		add_filter(
			'wp_resource_hints',
			function ( $urls, $relation ) {
				if ( 'dns-prefetch' === $relation && is_array( $urls ) ) {
					foreach ( $urls as $k => $u ) {
						$href = is_array( $u ) ? ( isset( $u['href'] ) ? $u['href'] : '' ) : $u;
						if ( false !== strpos( (string) $href, 's.w.org' ) ) { // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- solo detecta el emoji de WordPress para quitarlo
							unset( $urls[ $k ] );
						}
					}
				}
				return $urls;
			},
			10,
			2
		);
	}

	/**
	 * oEmbed.
	 */
	public static function disable_embeds() {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		add_action(
			'wp_footer',
			function () {
				wp_dequeue_script( 'wp-embed' );
			},
			1
		);
	}

	/**
	 * Dashicons para visitantes.
	 */
	public static function dequeue_dashicons() {
		if ( ! is_user_logged_in() && ! is_admin_bar_showing() ) {
			wp_dequeue_style( 'dashicons' );
		}
	}

	/**
	 * Heartbeat fuera del panel.
	 */
	public static function heartbeat_frontend() {
		if ( ! is_admin() && ! is_user_logged_in() ) {
			wp_deregister_script( 'heartbeat' );
		}
	}

	/**
	 * Intervalo de Heartbeat.
	 *
	 * @param array $settings Ajustes.
	 * @return array
	 */
	public static function heartbeat_interval( $settings ) {
		$settings['interval'] = 120;
		return $settings;
	}

	/**
	 * Revisiones.
	 *
	 * @param int     $num  Cantidad.
	 * @param WP_Post $post Entrada.
	 * @return int
	 */
	public static function limit_revisions( $num, $post = null ) {
		if ( $num < 0 || $num > 5 ) {
			return 5;
		}
		return $num;
	}

	/**
	 * Sin auto-pingbacks.
	 *
	 * @param array $links Enlaces (por referencia).
	 */
	public static function no_self_ping( &$links ) {
		$home = home_url();
		foreach ( $links as $k => $link ) {
			if ( 0 === strpos( $link, $home ) ) {
				unset( $links[ $k ] );
			}
		}
	}

	/**
	 * Quita X-Pingback.
	 *
	 * @param array $headers Cabeceras.
	 * @return array
	 */
	public static function remove_pingback_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Bloquea /?author=N para visitantes.
	 */
	public static function block_author_scan() {
		if ( is_user_logged_in() || is_feed() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['author'] ) && is_author() ) {
			wp_safe_redirect( home_url( '/' ), 302 );
			exit;
		}
		// v2.13: /author/nombre/ responde 200 si el usuario existe aunque no haya publicado nada: sirve para adivinar
		// nombres de ingreso. Los autores con entradas publicadas siguen teniendo su página.
		if ( is_author() ) {
			$id = (int) get_queried_object_id();
			if ( ! have_posts() && ( ! $id || ! count_user_posts( $id, get_post_types( array( 'public' => true ) ), true ) ) ) {
				global $wp_query;
				$wp_query->set_404();
				status_header( 404 );
				nocache_headers();
			}
		}
	}

	/**
	 * Quita el autor de las respuestas oEmbed para visitantes.
	 *
	 * @param array $data Datos.
	 * @return array
	 */
	public static function strip_oembed_author( $data ) {
		if ( ! is_user_logged_in() && is_array( $data ) ) {
			unset( $data['author_name'], $data['author_url'] );
		}
		return $data;
	}

	/**
	 * Restringe los endpoints de usuarios de la API REST a usuarios con sesión.
	 *
	 * @param array $endpoints Endpoints.
	 * @return array
	 */
	public static function restrict_user_endpoints( $endpoints ) {
		if ( is_user_logged_in() ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/**
	 * Preload de la imagen LCP.
	 */
	public static function lcp_preload() {
		$url    = '';
		$srcset = '';
		$sizes  = '';

		if ( is_front_page() && OPRO_Settings::get( 'lcp_home_url' ) ) {
			$url = OPRO_Settings::get( 'lcp_home_url' );
		} elseif ( is_singular() ) {
			$post_id = get_queried_object_id();
			$meta    = get_post_meta( $post_id, '_opro_lcp_url', true );
			if ( $meta ) {
				$url = $meta;
			} elseif ( OPRO_Settings::get( 'lcp_featured' ) && has_post_thumbnail( $post_id ) && 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
				$thumb_id = get_post_thumbnail_id( $post_id );
				$img      = wp_get_attachment_image_src( $thumb_id, 'large' );
				if ( $img ) {
					$url    = $img[0];
					$srcset = (string) wp_get_attachment_image_srcset( $thumb_id, 'large' );
					$sizes  = (string) wp_get_attachment_image_sizes( $thumb_id, 'large' );
				}
			}
		}

		if ( ! $url ) {
			return;
		}

		$tag = '<link rel="preload" as="image" href="' . esc_url( $url ) . '" fetchpriority="high"';
		if ( $srcset ) {
			$tag .= ' imagesrcset="' . esc_attr( $srcset ) . '"';
			if ( $sizes ) {
				$tag .= ' imagesizes="' . esc_attr( $sizes ) . '"';
			}
		}
		$tag .= ' />' . "\n";
		echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Atributos escapados arriba.
	}

	/**
	 * Preconnect.
	 *
	 * @param array  $urls     URLs.
	 * @param string $relation Relación.
	 * @return array
	 */
	public static function preconnect( $urls, $relation ) {
		if ( 'preconnect' !== $relation ) {
			return $urls;
		}
		$list = array_filter( array_map( 'trim', explode( "\n", (string) OPRO_Settings::get( 'preconnect' ) ) ) );
		foreach ( $list as $origin ) {
			$item = array( 'href' => esc_url( $origin ) );
			if ( false !== strpos( $origin, 'fonts.gstatic.com' ) ) {
				$item['crossorigin'] = 'anonymous';
			}
			$urls[] = $item;
		}
		return $urls;
	}

	/**
	 * ¿Estamos en un contexto donde no hay que insertar seguimiento?
	 *
	 * @return bool
	 */
	private static function skip_tracking() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return is_customize_preview() || isset( $_GET['elementor-preview'] ) || is_preview();
	}

	/**
	 * GTM en el head.
	 */
	public static function gtm_head() {
		if ( self::skip_tracking() ) {
			return;
		}
		$id = OPRO_Settings::get( 'gtm_id' );
		if ( ! preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $id ) ) {
			return;
		}
		$id_js = wp_json_encode( $id );
		if ( 'delay' === OPRO_Settings::get( 'gtm_mode' ) ) {
			?>
<!-- Google Tag Manager (retrasado, Optimizador Pro) -->
<script>
window.dataLayer=window.dataLayer||[];window.dataLayer.push({'gtm.start':new Date().getTime(),event:'gtm.js'});
(function(){var done=false,ev=['scroll','mousemove','touchstart','keydown','click'];
function load(){if(done)return;done=true;ev.forEach(function(e){window.removeEventListener(e,load,{passive:true});});
var s=document.createElement('script');s.async=true;s.src='https://www.googletagmanager.com/gtm.js?id='+encodeURIComponent(<?php echo $id_js; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode de un ID validado. ?>);document.head.appendChild(s);}
ev.forEach(function(e){window.addEventListener(e,load,{passive:true});});
window.addEventListener('load',function(){setTimeout(load,3500);});})();
</script>
<!-- End Google Tag Manager -->
			<?php
			return;
		}
		?>
<!-- Google Tag Manager (Optimizador Pro) -->
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',<?php echo $id_js; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode de un ID validado. ?>);</script>
<!-- End Google Tag Manager -->
		<?php
	}

	/**
	 * GTM noscript.
	 */
	public static function gtm_body() {
		if ( self::skip_tracking() ) {
			return;
		}
		$id = OPRO_Settings::get( 'gtm_id' );
		if ( ! preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $id ) ) {
			return;
		}
		echo '<noscript><iframe src="' . esc_url( 'https://www.googletagmanager.com/ns.html?id=' . $id ) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
	}

	/**
	 * Miniaturas en WebP.
	 *
	 * @param array $formats Formatos.
	 * @return array
	 */
	public static function webp_output( $formats ) {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			return $formats;
		}
		$formats['image/jpeg'] = 'image/webp';
		$formats['image/png']  = 'image/webp';
		return $formats;
	}

	/**
	 * Umbral de imagen grande.
	 *
	 * @return int
	 */
	public static function big_image_threshold() {
		return (int) OPRO_Settings::get( 'img_max_width', 2000 );
	}

	/**
	 * Calidad JPEG/WebP.
	 *
	 * @return int
	 */
	public static function jpeg_quality() {
		return (int) OPRO_Settings::get( 'jpeg_quality', 82 );
	}

	/* =====================================================================
	 * Comentarios desactivados en todo el sitio
	 * ================================================================== */

	/**
	 * Engancha todo lo necesario (frontend, panel, API, XML-RPC y feeds).
	 */
	public static function disable_comments() {
		add_action( 'init', array( __CLASS__, 'comments_remove_support' ), 100 );
		add_filter( 'comments_open', '__return_false', 20 );
		add_filter( 'pings_open', '__return_false', 20 );
		add_filter( 'comments_array', '__return_empty_array', 20 );
		add_filter( 'get_comments_number', '__return_zero', 20 );
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
		add_action( 'pre_comment_on_post', array( __CLASS__, 'comments_block_post' ) );
		add_filter( 'rest_endpoints', array( __CLASS__, 'comments_rest' ) );
		add_filter( 'rest_pre_insert_comment', array( __CLASS__, 'comments_rest_insert' ), 10, 2 );
		add_filter( 'xmlrpc_methods', array( __CLASS__, 'comments_xmlrpc' ) );
		add_filter( 'wp_headers', array( __CLASS__, 'comments_headers' ) );
		add_action( 'template_redirect', array( __CLASS__, 'comments_feed_404' ), 9 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'comments_dequeue' ), 100 );
		add_action( 'admin_menu', array( __CLASS__, 'comments_admin_menu' ), 999 );
		add_action( 'admin_init', array( __CLASS__, 'comments_admin_redirect' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'comments_dashboard' ), 100 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'comments_admin_bar' ), 999 );
		add_filter( 'widgets_init', array( __CLASS__, 'comments_widget' ), 20 );
	}

	/**
	 * Quita el soporte de comentarios y trackbacks de todos los tipos de contenido.
	 */
	public static function comments_remove_support() {
		foreach ( get_post_types() as $pt ) {
			if ( post_type_supports( $pt, 'comments' ) ) {
				remove_post_type_support( $pt, 'comments' );
			}
			if ( post_type_supports( $pt, 'trackbacks' ) ) {
				remove_post_type_support( $pt, 'trackbacks' );
			}
		}
	}

	/**
	 * Bloquea los envíos directos a wp-comments-post.php.
	 */
	public static function comments_block_post() {
		wp_die( esc_html__( 'Los comentarios están desactivados en este sitio.', 'optimizador-pro' ), '', array( 'response' => 403 ) );
	}

	/**
	 * Saca los endpoints de comentarios de la API.
	 *
	 * @param array $endpoints Endpoints.
	 * @return array
	 */
	public static function comments_rest( $endpoints ) {
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/comments' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/**
	 * Por si otro plugin vuelve a registrar el endpoint.
	 *
	 * @param mixed $prepared Comentario.
	 * @param mixed $request  Pedido.
	 * @return WP_Error
	 */
	public static function comments_rest_insert( $prepared, $request ) {
		return new WP_Error( 'rest_comments_disabled', __( 'Los comentarios están desactivados.', 'optimizador-pro' ), array( 'status' => 403 ) );
	}

	/**
	 * Métodos XML-RPC de comentarios y pingbacks.
	 *
	 * @param array $methods Métodos.
	 * @return array
	 */
	public static function comments_xmlrpc( $methods ) {
		foreach ( array( 'wp.newComment', 'wp.editComment', 'wp.deleteComment', 'wp.getComment', 'wp.getComments', 'wp.getCommentCount', 'wp.getCommentStatusList', 'pingback.ping', 'pingback.extensions.getPingbacks' ) as $m ) {
			unset( $methods[ $m ] );
		}
		return $methods;
	}

	/**
	 * Quita la cabecera X-Pingback.
	 *
	 * @param array $headers Cabeceras.
	 * @return array
	 */
	public static function comments_headers( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Feeds de comentarios: no encontrado.
	 */
	public static function comments_feed_404() {
		if ( is_comment_feed() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/**
	 * Script de respuestas a comentarios.
	 */
	public static function comments_dequeue() {
		wp_dequeue_script( 'comment-reply' );
	}

	/**
	 * Menús del panel.
	 */
	public static function comments_admin_menu() {
		remove_menu_page( 'edit-comments.php' );
	}

	/**
	 * Pantallas de comentarios del panel: vuelven al escritorio.
	 */
	public static function comments_admin_redirect() {
		global $pagenow;
		if ( in_array( $pagenow, array( 'edit-comments.php', 'comment.php' ), true ) && ! wp_doing_ajax() ) {
			wp_safe_redirect( admin_url() );
			exit;
		}
	}

	/**
	 * Widget "Comentarios recientes" del escritorio.
	 */
	public static function comments_dashboard() {
		remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
	}

	/**
	 * Ícono de comentarios de la barra superior.
	 *
	 * @param WP_Admin_Bar $bar Barra.
	 */
	public static function comments_admin_bar( $bar ) {
		$bar->remove_node( 'comments' );
	}

	/**
	 * Widget clásico de comentarios recientes.
	 */
	public static function comments_widget() {
		unregister_widget( 'WP_Widget_Recent_Comments' );
	}

	/* =====================================================================
	 * v1.0.3: formularios solo donde se usan
	 * ================================================================== */

	/**
	 * Handles retenidos hasta que se dibuje un formulario.
	 *
	 * @var array
	 */
	private static $held = array( 'styles' => array(), 'scripts' => array() );

	/**
	 * ¿Ya se liberaron?
	 *
	 * @var bool
	 */
	private static $released = false;

	/**
	 * Carpetas de plugins de formularios cuyo CSS/JS se retiene.
	 *
	 * @return array
	 */
	public static function forms_dirs() {
		return (array) apply_filters(
			'opro_forms_plugin_dirs',
			array( 'contact-form-7', 'ultimate-addons-for-contact-form-7', 'wpcf7-redirect', 'cf7-redirection', 'redirection-for-contact-form7', 'contact-form-7-honeypot', 'cf7-conditional-fields', 'cf7-multi-step', 'contact-form-cfdb7', 'cf7-styler-for-elementor', 'cf7-google-sheets-connector', 'cf7-grid-layout' )
		);
	}

	/**
	 * ¿El handle pertenece a un plugin de formularios?
	 *
	 * @param string $handle Handle.
	 * @param string $src    URL.
	 * @return bool
	 */
	private static function is_form_asset( $handle, $src ) {
		if ( in_array( $handle, array( 'google-recaptcha', 'wpcf7-recaptcha', 'swv', 'contact-form-7' ), true ) ) {
			return true;
		}
		foreach ( self::forms_dirs() as $dir ) {
			if ( false !== strpos( (string) $src, '/plugins/' . $dir . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Saca de la cola el CSS/JS de formularios (se vuelve a encolar si la página dibuja uno).
	 */
	public static function forms_hold() {
		if ( self::$released || is_customize_preview() || ( isset( $_GET['elementor-preview'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		// Formulario en el contenido de esta página: se carga normal.
		if ( self::page_has_form() ) {
			return;
		}
		foreach ( array( 'styles' => wp_styles(), 'scripts' => wp_scripts() ) as $kind => $deps ) {
			foreach ( (array) $deps->queue as $handle ) {
				$obj = isset( $deps->registered[ $handle ] ) ? $deps->registered[ $handle ] : null;
				if ( $obj && self::is_form_asset( $handle, $obj->src ) ) {
					self::$held[ $kind ][] = $handle;
				}
			}
		}
		foreach ( self::$held['styles'] as $h ) {
			wp_dequeue_style( $h );
		}
		foreach ( self::$held['scripts'] as $h ) {
			wp_dequeue_script( $h );
		}
	}

	/**
	 * ¿El contenido de la página actual tiene un formulario?
	 *
	 * @return bool
	 */
	public static function page_has_form() {
		if ( ! is_singular() ) {
			return false;
		}
		$id      = (int) get_queried_object_id();
		$content = (string) get_post_field( 'post_content', $id ) . ' ' . (string) get_post_meta( $id, '_elementor_data', true );
		return (bool) preg_match( '/contact-form-7|\[contact-form|wpcf7|uacf7/i', $content );
	}

	/**
	 * Al dibujarse un formulario (shortcode, bloque, widget, plantilla o popup), vuelve a encolar todo.
	 *
	 * @param string $html HTML del formulario.
	 * @return string
	 */
	public static function forms_release( $html ) {
		if ( ! self::$released ) {
			self::$released = true;
			foreach ( self::$held['styles'] as $h ) {
				wp_enqueue_style( $h );
			}
			foreach ( self::$held['scripts'] as $h ) {
				wp_enqueue_script( $h );
			}
			if ( function_exists( 'wpcf7_enqueue_scripts' ) && ! wp_script_is( 'contact-form-7', 'enqueued' ) ) {
				wpcf7_enqueue_scripts();
			}
			if ( function_exists( 'wpcf7_enqueue_styles' ) && ! wp_style_is( 'contact-form-7', 'enqueued' ) ) {
				wpcf7_enqueue_styles();
			}
		}
		return $html;
	}

	/**
	 * Respaldo: shortcode de formulario dibujado.
	 *
	 * @param string $output Salida.
	 * @param string $tag    Shortcode.
	 * @return string
	 */
	public static function forms_shortcode( $output, $tag ) {
		if ( in_array( $tag, array( 'contact-form-7', 'contact-form' ), true ) || 0 === strpos( (string) $tag, 'uacf7' ) ) {
			self::forms_release( '' );
		}
		return $output;
	}

	/**
	 * WooCommerce: el script que actualiza el carrito solo donde hace falta (v2.5).
	 */
	public static function wc_fragments() {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'is_woocommerce' ) ) {
			return;
		}
		if ( is_woocommerce() || is_cart() || is_checkout() || ( function_exists( 'is_account_page' ) && is_account_page() ) || ! empty( $_COOKIE['woocommerce_items_in_cart'] ) ) {
			return; // Con productos en el carrito, el contador del encabezado se sigue actualizando.
		}
		wp_dequeue_script( 'wc-cart-fragments' );
	}
}
