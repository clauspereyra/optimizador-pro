<?php
/**
 * Ajustes del plugin: valores por defecto, lectura, guardado y saneamiento.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OPRO_Settings {

	const OPTION = 'opro_settings';

	/**
	 * Caché en memoria.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Definición de las optimizaciones con un clic (todas reversibles).
	 *
	 * @return array
	 */
	public static function toggles() {
		return array(
			'delay_third'            => array(
				'group' => 'rendimiento',
				'label' => __( 'Retrasar scripts de terceros (chats, píxeles, widgets)', 'optimizador-pro' ),
				'desc'  => __( 'Chats, píxel de Meta, Clarity, Hotjar, TikTok, LinkedIn y similares se cargan con la primera interacción del visitante (o 5 segundos después). Es lo que más sube el puntaje de PageSpeed en móvil. Equivale a "Aplazar JS" de las versiones pagas. Para comparar, abrí cualquier página con ?opro_nodelay=1.', 'optimizador-pro' ),
				'risk'  => 'medio',
			),
			'defer_js'               => array(
				'group' => 'rendimiento',
				'label' => __( 'Diferir JavaScript (sin bloquear la carga)', 'optimizador-pro' ),
				'desc'  => __( 'Los scripts del tema y los plugins se ejecutan después de mostrar la página. Usa el sistema de WordPress 6.3+, que respeta las dependencias; jQuery queda excluido. No se aplica si LiteSpeed Cache ya difiere el JS. Si un widget deja de funcionar, agregá su script a las exclusiones.', 'optimizador-pro' ),
				'risk'  => 'medio',
			),
			'lazy_iframes'           => array(
				'group' => 'rendimiento',
				'label' => __( 'Lazy load de videos y mapas', 'optimizador-pro' ),
				'desc'  => __( 'YouTube, Vimeo y Google Maps se cargan recién cuando el visitante llega a esa parte de la página, y los videos propios que no se reproducen solos no descargan nada hasta que se tocan.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'async_css'              => array(
				'group' => 'rendimiento',
				'label' => __( 'CSS no crítico asíncrono', 'optimizador-pro' ),
				'desc'  => __( 'Las hojas de estilo que no hacen falta para ver la parte de arriba (íconos, formularios, sliders, videos, fuentes, animaciones) se cargan sin bloquear la página. La lista se puede editar en los ajustes avanzados. Si algo aparece sin estilo un instante, sacá esa hoja de la lista.', 'optimizador-pro' ),
				'risk'  => 'medio',
			),
			'local_gfonts'           => array(
				'group' => 'rendimiento',
				'label' => __( 'Alojar Google Fonts en el sitio', 'optimizador-pro' ),
				'desc'  => __( 'Descarga las Google Fonts que pida cualquier parte del sitio (tema, plugins o tus códigos) y las sirve desde tu hosting con font-display: swap. Evita dos conexiones externas que bloquean el texto. La primera visita después de activarlo todavía usa Google; las siguientes, la copia local.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'unused_icons'           => array(
				'group' => 'rendimiento',
				'label' => __( 'Quitar fuentes de íconos sin uso', 'optimizador-pro' ),
				'desc'  => __( 'En cada página saca los packs de íconos que no aparecen en ella (Font Awesome 4, íconos de Happy Addons, Premium Addons, ElementsKit…). Algunos pesan más de 500 KB. Si un ícono desaparece, desactivalo.', 'optimizador-pro' ),
				'risk'  => 'medio',
			),
			'disable_emojis'         => array(
				'group' => 'limpieza',
				'label' => __( 'Desactivar emojis de WordPress', 'optimizador-pro' ),
				'desc'  => __( 'Elimina el script y el CSS de emojis que WordPress carga en todas las páginas. Los emojis se siguen viendo con las fuentes del sistema.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'disable_comments'       => array(
				'group' => 'limpieza',
				'label' => __( 'Desactivar los comentarios en todo el sitio', 'optimizador-pro' ),
				'desc'  => __( 'Cierra los comentarios y pingbacks en todas las entradas y páginas, oculta los existentes, quita el menú Comentarios del panel, el feed de comentarios, su API y el script de respuestas. Frena el spam de comentarios. Reemplaza al plugin Disable Comments. Al desactivarlo, todo vuelve como estaba (los comentarios no se borran).', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'forms_where_used'       => array(
				'group' => 'limpieza',
				'label' => __( 'Cargar los formularios solo donde se usan', 'optimizador-pro' ),
				'desc'  => __( 'Contact Form 7 y sus complementos (Ultra Addons, Redirection, reCAPTCHA, Honeypot…) cargan su CSS y JavaScript en todas las páginas. Con esto se cargan solo en las páginas que muestran un formulario (también si está en el pie o en un popup). Ahorra entre 10 y 100 KB por página.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'disable_embeds'         => array(
				'group' => 'limpieza',
				'label' => __( 'Desactivar oEmbed de WordPress', 'optimizador-pro' ),
				'desc'  => __( 'Quita wp-embed y los enlaces de descubrimiento oEmbed. Los videos de YouTube incrustados con Elementor siguen funcionando.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'dashicons_frontend'     => array(
				'group' => 'limpieza',
				'label' => __( 'No cargar Dashicons a visitantes', 'optimizador-pro' ),
				'desc'  => __( 'Dashicons son los íconos del panel de WordPress. Los visitantes no los necesitan (salvo que el tema los use).', 'optimizador-pro' ),
				'risk'  => 'medio',
			),
			'heartbeat'              => array(
				'group' => 'limpieza',
				'label' => __( 'Controlar Heartbeat', 'optimizador-pro' ),
				'desc'  => __( 'Desactiva Heartbeat en el frontend para visitantes y lo reduce a 120 s en el panel. Baja el consumo de CPU en hosting compartido.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'limit_revisions'        => array(
				'group' => 'limpieza',
				'label' => __( 'Limitar revisiones a 5', 'optimizador-pro' ),
				'desc'  => __( 'Evita que la base de datos crezca con cientos de revisiones por página (Elementor genera muchas).', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'disable_self_pings'     => array(
				'group' => 'limpieza',
				'label' => __( 'Desactivar auto-pingbacks', 'optimizador-pro' ),
				'desc'  => __( 'Evita que el sitio se envíe pingbacks a sí mismo al enlazar sus propias entradas.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'lcp_preload'            => array(
				'group' => 'rendimiento',
				'label' => __( 'Precargar la imagen principal (LCP)', 'optimizador-pro' ),
				'desc'  => __( 'Agrega <link rel="preload" fetchpriority="high"> para la imagen principal de la home (configurable en "SEO y GEO") y para la URL indicada en cada página (caja "Optimizador" en el editor).', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'lcp_auto'               => array(
				'group' => 'rendimiento',
				'label' => __( 'Imagen principal automática (LCP)', 'optimizador-pro' ),
				'desc'  => __( 'El plugin aprende solo cuál es la imagen más grande de cada página (también los fondos de Elementor), por separado en celular y computadora, y la carga primero. Aprende con las primeras 2 visitas de cada página, o con una sola tuya con la sesión iniciada. Si cargaste una dirección a mano, se respeta la tuya.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'preconnect'             => array(
				'group' => 'rendimiento',
				'label' => __( 'Preconectar dominios externos', 'optimizador-pro' ),
				'desc'  => __( 'Agrega preconnect a los dominios externos que indiques (por ejemplo, el de Google Tag Manager).', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'gtm'                    => array(
				'group' => 'rendimiento',
				'label' => __( 'Cargar Google Tag Manager desde el plugin', 'optimizador-pro' ),
				'desc'  => __( 'Inserta GTM una sola vez (con opción de retrasarlo hasta la primera interacción). Antes de activarlo, eliminá cualquier otro código de GTM o gtag del sitio para no duplicar.', 'optimizador-pro' ),
				'risk'  => 'medio',
			),
			'img_dimensions'         => array(
				'group' => 'imagenes',
				'label' => __( 'Agregar ancho y alto a las imágenes que no los tienen', 'optimizador-pro' ),
				'desc'  => __( 'Las imágenes sin width/height hacen que el diseño "salte" mientras cargan (CLS en PageSpeed). Se agregan solas al HTML con las medidas reales del archivo, sin tocar Elementor. Si alguna imagen se ve estirada, desactivalo.', 'optimizador-pro' ),
				'risk'  => 'medio',
			),
			'webp_upload'            => array(
				'group' => 'imagenes',
				'label' => __( 'Generar miniaturas en WebP al subir', 'optimizador-pro' ),
				'desc'  => __( 'Las imágenes JPG y PNG que se suban generan sus tamaños intermedios en WebP (el original queda en JPG/PNG). Si usás "Pasar todas las imágenes a WebP" (abajo) no hace falta: esa opción convierte todo, también lo que subas después.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'resize_upload'          => array(
				'group' => 'imagenes',
				'label' => __( 'Redimensionar imágenes gigantes al subir', 'optimizador-pro' ),
				'desc'  => __( 'Si alguien sube una foto de 5000 px, WordPress usa una versión del ancho máximo configurado (por defecto 2000 px) y ajusta la calidad JPEG.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'robots_txt'             => array(
				'group' => 'seo',
				'label' => __( 'Usar robots.txt recomendado', 'optimizador-pro' ),
				'desc'  => __( 'Reemplaza el robots.txt virtual por la plantilla editable de la pestaña "SEO y GEO" (no bloquea CSS/JS, permite bots de IA e incluye el sitemap). No funciona si existe un archivo robots.txt físico.', 'optimizador-pro' ),
				'risk'  => 'medio',
			),
			'seo_meta'               => array(
				'group' => 'seo',
				'label' => __( 'SEO propio: title, description, Open Graph y noindex por página', 'optimizador-pro' ),
				'desc'  => __( 'Reemplaza a un plugin de SEO en sitios simples: title y meta description por página (con descripción automática si no cargás una), canonical, noindex y etiquetas para compartir en redes. Se apaga solo si hay Rank Math, Yoast u otro plugin de SEO activo.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'sitemap_hide_users'     => array(
				'group' => 'seo',
				'label' => __( 'Ocultar usuarios del sitemap de WordPress', 'optimizador-pro' ),
				'desc'  => __( 'El sitemap nativo publica los nombres de usuario. Ocultarlos mejora la seguridad y evita indexar páginas de autor vacías.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'sitemap_hide_templates' => array(
				'group' => 'seo',
				'label' => __( 'Quitar plantillas de Elementor y addons del sitemap', 'optimizador-pro' ),
				'desc'  => __( 'Excluye del sitemap nativo los tipos de contenido internos (plantillas de Elementor, ElementsKit, Anywhere Elementor, etc.).', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'sitemap_no_xsl'         => array(
				'group' => 'seo',
				'label' => __( 'Sitemap sin hoja de estilo (XSLT)', 'optimizador-pro' ),
				'desc'  => __( 'Chrome muestra un aviso rojo en wp-sitemap.xml porque WordPress le agrega una hoja XSLT para verlo lindo. Google no la usa. Sin ella, el sitemap se ve como XML plano y desaparece el aviso.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'schema'                 => array(
				'group' => 'geo',
				'label' => __( 'Publicar schema de empresa (JSON-LD)', 'optimizador-pro' ),
				'desc'  => __( 'Publica Organization / LocalBusiness con los datos de la pestaña "SEO y GEO". Desactivá cualquier otro schema de empresa para no duplicarlo.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'llms_txt'               => array(
				'group' => 'geo',
				'label' => __( 'Publicar /llms.txt', 'optimizador-pro' ),
				'desc'  => __( 'Genera un archivo llms.txt con la descripción del sitio y sus páginas principales, para buscadores con IA. No funciona si ya existe un archivo llms.txt físico.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'ai_no_train'            => array(
				'group' => 'geo',
				'label' => __( 'IA: permitir buscar y citar, no entrenar', 'optimizador-pro' ),
				'desc'  => __( 'Les pide en robots.txt a los robots que juntan textos para entrenar modelos (GPTBot, ClaudeBot, Google-Extended, CCBot, Meta, ByteDance, Amazon) que no lean el sitio. Los que buscan y citan (OAI-SearchBot, Claude-SearchBot, PerplexityBot, Googlebot, Bingbot) siguen entrando, así que podés aparecer en las respuestas. Es un pedido: los robots serios lo respetan. No funciona si existe un archivo robots.txt físico.', 'optimizador-pro' ),
				'risk'  => 'medio',
			),
			'remove_generator'       => array(
				'group' => 'seguridad',
				'label' => __( 'Ocultar la versión de WordPress', 'optimizador-pro' ),
				'desc'  => __( 'Quita la etiqueta meta "generator" del HTML y de los feeds.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'disable_xmlrpc'         => array(
				'group' => 'seguridad',
				'label' => __( 'Desactivar XML-RPC', 'optimizador-pro' ),
				'desc'  => __( 'XML-RPC es un blanco habitual de ataques de fuerza bruta. Solo lo usan la app móvil antigua de WordPress y Jetpack.', 'optimizador-pro' ),
				'risk'  => 'medio',
			),
			'block_user_enum'        => array(
				'group' => 'seguridad',
				'label' => __( 'Bloquear la enumeración de usuarios', 'optimizador-pro' ),
				'desc'  => __( 'Impide descubrir nombres de usuario con /?author=1 o con la API REST /wp/v2/users a visitantes sin sesión.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'indexnow'               => array(
				'group' => 'seo',
				'label' => __( 'Avisar a Bing al instante (IndexNow)', 'optimizador-pro' ),
				'desc'  => __( 'Cada vez que publicás o cambiás una página, se le avisa a Bing (y a Yandex, Seznam y Naver) para que la lea enseguida en lugar de esperar días. El buscador de ChatGPT y Copilot usan el índice de Bing, así que también ayuda a aparecer en las IA. Google no usa IndexNow.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'ai_visits'              => array(
				'group' => 'seo',
				'label' => __( 'Medir visitas desde IA y contactos por canal', 'optimizador-pro' ),
				'desc'  => __( 'Cuenta, sin cookies ni servicios externos, las personas que llegan desde ChatGPT, Perplexity, Gemini y otras IA, las visitas de los robots de IA y los contactos (formularios, WhatsApp, teléfono, correo) según de dónde vino cada visita. Se ve en "Salud y visibilidad" y en el informe mensual.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'wc_fragments'           => array(
				'group' => 'rendimiento',
				'label' => __( 'WooCommerce: no actualizar el carrito en páginas sin tienda', 'optimizador-pro' ),
				'desc'  => __( 'WooCommerce hace un pedido extra al servidor en cada página para actualizar el carrito (cart fragments), y eso frena la carga. Con esto solo se hace en la tienda, el carrito y el pago, o cuando el visitante ya tiene productos en el carrito.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'watchdog'               => array(
				'group' => 'seguridad',
				'label' => __( 'Vigilante semanal por email', 'optimizador-pro' ),
				'desc'  => __( 'Una vez por semana corre la auditoría y te manda un email solo si aparece algo nuevo: un código duplicado, un recurso roto, un texto de plantilla, una página con muchos errores 404 o un problema en la medición. Si no hay nada nuevo, no manda nada.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'self_heal'              => array(
				'group' => 'rendimiento',
				'label' => __( 'Autorreparar el diseño si se rompe', 'optimizador-pro' ),
				'desc'  => __( 'Cada hora (y 3 minutos después de cada actualización) pide algunas páginas como un visitante y revisa que todos sus CSS y JS existan. Si la caché quedó pidiendo archivos que ya no están (el sitio se ve sin diseño), regenera los CSS de Elementor, vacía las cachés, vuelve a comprobar y te avisa por email.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'link_phones'            => array(
				'group' => 'seo',
				'label' => __( 'Convertir en enlaces los teléfonos escritos como texto', 'optimizador-pro' ),
				'desc'  => __( 'Los números con formato internacional (+54 11 …) y el teléfono de Datos de la empresa pasan a ser enlaces "tel:": en el celular se tocan para llamar y Medición los cuenta como contacto. No toca números dentro de botones, enlaces ni formularios.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'hide_placeholders'      => array(
				'group' => 'rendimiento',
				'label' => __( 'Ocultar imágenes de relleno', 'optimizador-pro' ),
				'desc'  => __( 'Las imágenes de muestra (placehold.co, via.placeholder.com, dummyimage, picsum…) no se muestran en la página publicada hasta que las reemplaces por las reales en Elementor.', 'optimizador-pro' ), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Texto de ayuda, no carga nada.
				'risk'  => 'bajo',
			),
			'hide_contacts'          => array(
				'group' => 'seguridad',
				'label' => __( 'Ocultar correos y teléfonos a los bots', 'optimizador-pro' ),
				'desc'  => __( 'Los correos y los enlaces de teléfono y WhatsApp de la página quedan cifrados en el código: las personas los siguen viendo y tocando igual, pero los bots que recorren el sitio buscando direcciones ya no los encuentran. Es lo que más frena el spam que llega directo a la casilla.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'js_errors'              => array(
				'group' => 'seguridad',
				'label' => __( 'Registrar errores de JavaScript de los visitantes', 'optimizador-pro' ),
				'desc'  => __( 'Anota los errores reales que ven los navegadores (a 1 de cada 10 visitantes, sin datos personales) y los muestra en el Asistente con el plugin culpable y qué hacer. Avisa si un error empezó justo después de un cambio. Ocupa menos de 1 KB en la página.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'rum'                    => array(
				'group' => 'rendimiento',
				'label' => __( 'Medir la velocidad de los visitantes reales', 'optimizador-pro' ),
				'desc'  => __( 'Registra cuánto tarda la página en el celular de cada persona (LCP, INP y CLS), sin cookies ni datos personales. El resultado se ve en Velocidad → PageSpeed.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
			'disallow_file_edit'     => array(
				'group' => 'seguridad',
				'label' => __( 'Desactivar el editor de archivos del panel', 'optimizador-pro' ),
				'desc'  => __( 'Oculta el editor de temas y plugins del panel (Apariencia → Editor de archivos). Para que no se pueda revertir desde el panel, definí DISALLOW_FILE_EDIT en wp-config.php.', 'optimizador-pro' ),
				'risk'  => 'bajo',
			),
		);
	}

	/**
	 * Claves de los interruptores (sin traducciones, apto para plugins_loaded).
	 *
	 * @return array
	 */
	public static function toggle_keys() {
		return array( 'rum', 'lcp_auto', 'ai_no_train', 'wc_fragments', 'indexnow', 'ai_visits', 'disable_comments', 'forms_where_used', 'sitemap_no_xsl', 'img_dimensions', 'watchdog', 'js_errors', 'self_heal', 'link_phones', 'hide_contacts', 'hide_placeholders', 'delay_third', 'defer_js', 'lazy_iframes', 'async_css', 'local_gfonts', 'unused_icons', 'disable_emojis', 'disable_embeds', 'dashicons_frontend', 'heartbeat', 'limit_revisions', 'disable_self_pings', 'lcp_preload', 'preconnect', 'gtm', 'webp_upload', 'resize_upload', 'robots_txt', 'seo_meta', 'sitemap_hide_users', 'sitemap_hide_templates', 'schema', 'llms_txt', 'remove_generator', 'disable_xmlrpc', 'block_user_enum', 'disallow_file_edit' );
	}

	/**
	 * ¿Existe un archivo físico en la raíz pública del sitio?
	 *
	 * @param string $name Nombre del archivo.
	 * @return bool
	 */
	public static function root_file_exists( $name ) {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return file_exists( trailingslashit( get_home_path() ) . $name );
	}

	/**
	 * Valores por defecto.
	 *
	 * @return array
	 */
	public static function defaults() {
		$opt = array_fill_keys( self::toggle_keys(), false );

		return array(
			'opt'           => $opt,
			'gtm_id'        => '',
			'gtm_mode'      => 'normal',
			'lcp_home_url'  => '',
			'lcp_featured'  => false,
			'preconnect'    => '',
			'robots_custom' => '',
			'llms_custom'   => '',
			'img_max_width' => 2000,
			'jpeg_quality'  => 82,
			'psi_key'       => '',
			'delay_list'    => '',
			'defer_exclude' => '',
			'async_css_list' => '',
			'schema'        => array(
				'type'        => 'Organization',
				'name'        => '',
				'alt_name'    => '',
				'description' => '',
				'logo'        => '',
				'image'       => '',
				'email'       => '',
				'phone'       => '',
				'street'      => '',
				'locality'    => '',
				'region'      => '',
				'postal'      => '',
				'country'     => '',
				'lat'         => '',
				'lng'         => '',
				'price_range' => '',
				'same_as'     => '',
				'area_served' => '',
				'services'    => '', // v2.6: "Servicio | dirección de la página | descripción corta", uno por línea.
			),
		);
	}

	/**
	 * Al activar: crear la opción con valores por defecto si no existe.
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION, false ) ) {
			$defaults                     = self::defaults();
			$defaults['schema']['name']   = get_bloginfo( 'name' );
			$defaults['robots_custom']    = self::default_robots();
			add_option( self::OPTION, $defaults, '', true );
		}
		set_transient( 'opro_activation_redirect', 1, 60 );
	}

	/**
	 * Plantilla de robots.txt recomendada.
	 *
	 * @return string
	 */
	public static function default_robots() {
		$lines   = array();
		$lines[] = 'User-agent: *';
		$lines[] = 'Disallow: /wp-admin/';
		$lines[] = 'Allow: /wp-admin/admin-ajax.php';
		$lines[] = 'Disallow: /?s=';
		$lines[] = 'Disallow: /search/';
		$lines[] = '';
		$lines[] = '# Buscadores con IA: permitidos con las mismas reglas.';
		foreach ( array( 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended' ) as $bot ) {
			$lines[] = 'User-agent: ' . $bot;
		}
		$lines[] = 'Disallow: /wp-admin/';
		$lines[] = 'Allow: /wp-admin/admin-ajax.php';
		$lines[] = 'Allow: /';
		$lines[] = '';
		$lines[] = 'Sitemap: {sitemap}';
		return implode( "\n", $lines );
	}

	/**
	 * Todos los ajustes (fusionados con los valores por defecto).
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved = get_option( self::OPTION, array() );
			if ( ! is_array( $saved ) ) {
				$saved = array();
			}
			$defaults            = self::defaults();
			$merged              = array_merge( $defaults, $saved );
			$merged['opt']       = array_merge( $defaults['opt'], isset( $saved['opt'] ) && is_array( $saved['opt'] ) ? $saved['opt'] : array() );
			$merged['schema']    = array_merge( $defaults['schema'], isset( $saved['schema'] ) && is_array( $saved['schema'] ) ? $saved['schema'] : array() );
			self::$cache         = $merged;
		}
		return self::$cache;
	}

	/**
	 * Un ajuste.
	 *
	 * @param string $key     Clave.
	 * @param mixed  $default Valor por defecto.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * ¿Está activa una optimización?
	 *
	 * @param string $key Clave del toggle.
	 * @return bool
	 */
	public static function on( $key ) {
		$all = self::all();
		// Modo prueba: los administradores logueados ven los interruptores en prueba.
		if ( ! empty( $all['test_opt'] ) && is_array( $all['test_opt'] ) && self::is_tester() ) {
			return ! empty( $all['test_opt'][ $key ] );
		}
		return ! empty( $all['opt'][ $key ] );
	}

	/**
	 * ¿El modo prueba está activo?
	 *
	 * @return bool
	 */
	public static function test_mode() {
		$all = self::all();
		return ! empty( $all['test_opt'] ) && is_array( $all['test_opt'] );
	}

	/**
	 * ¿El visitante actual ve el modo prueba? (administrador logueado).
	 *
	 * @return bool
	 */
	public static function is_tester() {
		static $tester = null;
		if ( null !== $tester ) {
			return $tester;
		}
		// Sin cookie de sesión no hay que preguntar nada más (visitantes: cero costo).
		$has_cookie = false;
		foreach ( array_keys( $_COOKIE ) as $c ) {
			if ( 0 === strpos( $c, 'wordpress_logged_in_' ) ) {
				$has_cookie = true;
				break;
			}
		}
		if ( ! $has_cookie || ! function_exists( 'wp_get_current_user' ) || ! did_action( 'plugins_loaded' ) && ! did_action( 'set_current_user' ) ) {
			return false; // Todavía no se puede saber: no se guarda en caché.
		}
		$tester = current_user_can( 'manage_options' );
		return $tester;
	}

	/**
	 * Modo prueba: empezar, aplicar a todos o descartar.
	 *
	 * @param string $op start|apply|discard.
	 * @return array
	 */
	public static function test_op( $op ) {
		$all = self::all();
		if ( 'start' === $op ) {
			$all['test_opt'] = $all['opt'];
		} elseif ( 'apply' === $op && self::test_mode() ) {
			$all['opt'] = array_merge( $all['opt'], $all['test_opt'] );
			unset( $all['test_opt'] );
		} else {
			unset( $all['test_opt'] );
		}
		self::save( $all );
		return array( 'mode' => self::test_mode() );
	}

	/**
	 * Interruptores que en prueba son distintos de lo publicado.
	 *
	 * @return array clave => valor en prueba.
	 */
	public static function test_diff() {
		$all = self::all();
		if ( ! self::test_mode() ) {
			return array();
		}
		$out = array();
		foreach ( self::toggle_keys() as $k ) {
			$a = ! empty( $all['opt'][ $k ] );
			$b = ! empty( $all['test_opt'][ $k ] );
			if ( $a !== $b ) {
				$out[ $k ] = $b;
			}
		}
		return $out;
	}

	/**
	 * Activa o desactiva una optimización.
	 *
	 * @param string $key   Clave.
	 * @param bool   $value Valor.
	 * @return bool
	 */
	public static function set_toggle( $key, $value ) {
		if ( ! in_array( $key, self::toggle_keys(), true ) ) {
			return false;
		}
		$all               = self::all();
		$all['opt'][ $key ] = (bool) $value;
		if ( isset( $all['test_opt'] ) && is_array( $all['test_opt'] ) ) {
			$all['test_opt'][ $key ] = (bool) $value;
		}
		return self::save( $all );
	}

	/**
	 * Guarda todos los ajustes.
	 *
	 * @param array $data Ajustes completos.
	 * @return bool
	 */
	public static function save( $data ) {
		self::$cache = null;
		update_option( self::OPTION, $data, true );
		self::$cache = null;
		return true;
	}

	/**
	 * Sanea y fusiona los datos enviados desde una pestaña del panel.
	 *
	 * @param string $tab  Pestaña.
	 * @param array  $post Datos crudos (ya sin slashes).
	 * @return array Ajustes completos saneados.
	 */
	public static function sanitize_tab( $tab, $post ) {
		$all  = self::all();
		$post = self::scalarize( $post );

		if ( 'optimizaciones' === $tab ) {
			$sent = isset( $post['opt'] ) && is_array( $post['opt'] ) ? $post['opt'] : array();
			foreach ( array_keys( self::toggles() ) as $key ) {
				$all['opt'][ $key ] = ! empty( $sent[ $key ] );
			}
			$all['img_max_width'] = isset( $post['img_max_width'] ) ? max( 800, min( 4000, absint( $post['img_max_width'] ) ) ) : 2000;
			$all['jpeg_quality']  = isset( $post['jpeg_quality'] ) ? max( 50, min( 100, absint( $post['jpeg_quality'] ) ) ) : 82;
			if ( isset( $post['async_css_list'] ) ) {
				$all['async_css_list'] = self::sanitize_plain_text( $post['async_css_list'], 3000 );
			}
			if ( isset( $post['delay_list'] ) ) {
				$all['delay_list'] = self::sanitize_plain_text( $post['delay_list'], 3000 );
			}
			if ( isset( $post['defer_exclude'] ) ) {
				$all['defer_exclude'] = implode( ', ', array_filter( array_map( 'sanitize_key', preg_split( '/[\s,]+/', (string) $post['defer_exclude'] ) ) ) );
			}
		}

		if ( 'seo' === $tab ) {
			$gtm               = isset( $post['gtm_id'] ) ? strtoupper( trim( sanitize_text_field( $post['gtm_id'] ) ) ) : '';
			if ( '' === $gtm || preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $gtm ) ) {
				$all['gtm_id'] = $gtm;
			} else {
				set_transient( 'opro_notice_' . get_current_user_id(), __( 'El ID de GTM no es válido (formato GTM-XXXXXXX): se mantuvo el anterior.', 'optimizador-pro' ), 120 );
			}
			$all['gtm_mode']   = ( isset( $post['gtm_mode'] ) && 'delay' === $post['gtm_mode'] ) ? 'delay' : 'normal';
			if ( isset( $post['seo_home_title'] ) || isset( $post['seo_home_desc'] ) ) {
				// Se guarda aparte (opro_seo_home) para que "Aplicar" desde Páginas y "Deshacer" lo editen igual que una meta.
				$home          = get_option( 'opro_seo_home', array() );
				$home          = is_array( $home ) ? $home : array();
				$home['title'] = isset( $post['seo_home_title'] ) ? mb_substr( sanitize_text_field( $post['seo_home_title'] ), 0, 120 ) : ( isset( $home['title'] ) ? $home['title'] : '' );
				$home['desc']  = isset( $post['seo_home_desc'] ) ? mb_substr( sanitize_text_field( $post['seo_home_desc'] ), 0, 320 ) : ( isset( $home['desc'] ) ? $home['desc'] : '' );
				update_option( 'opro_seo_home', $home, false );
			}
			$all['lcp_home_url'] = isset( $post['lcp_home_url'] ) ? esc_url_raw( trim( $post['lcp_home_url'] ) ) : '';
			$all['lcp_featured'] = ! empty( $post['lcp_featured'] );

			$origins = array();
			if ( isset( $post['preconnect'] ) ) {
				foreach ( preg_split( '/\r\n|\r|\n/', (string) $post['preconnect'] ) as $line ) {
					$line = esc_url_raw( trim( $line ), array( 'https', 'http' ) );
					if ( $line ) {
						$parts = wp_parse_url( $line );
						if ( ! empty( $parts['host'] ) ) {
							$origins[] = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . $parts['host'];
						}
					}
				}
			}
			$all['preconnect'] = implode( "\n", array_slice( array_unique( $origins ), 0, 8 ) );

			$all['robots_custom'] = isset( $post['robots_custom'] ) ? self::sanitize_plain_text( $post['robots_custom'], 5000 ) : '';
			$all['llms_custom']   = isset( $post['llms_custom'] ) ? self::sanitize_plain_text( $post['llms_custom'], 20000 ) : '';

			$schema_in = isset( $post['schema'] ) && is_array( $post['schema'] ) ? $post['schema'] : array();
			$types     = array( 'Organization', 'LocalBusiness', 'ProfessionalService', 'Store', 'Restaurant', 'MedicalBusiness', 'LegalService', 'RealEstateAgent' );
			$s         = $all['schema'];
			$s['type'] = ( isset( $schema_in['type'] ) && in_array( $schema_in['type'], $types, true ) ) ? $schema_in['type'] : 'Organization';
			foreach ( array( 'name', 'alt_name', 'phone', 'street', 'locality', 'region', 'postal', 'country', 'price_range' ) as $f ) {
				$s[ $f ] = isset( $schema_in[ $f ] ) ? sanitize_text_field( $schema_in[ $f ] ) : '';
			}
			$s['description'] = isset( $schema_in['description'] ) ? sanitize_textarea_field( $schema_in['description'] ) : '';
			$s['email']       = isset( $schema_in['email'] ) ? sanitize_email( $schema_in['email'] ) : '';
			$s['logo']        = isset( $schema_in['logo'] ) ? esc_url_raw( trim( $schema_in['logo'] ) ) : '';
			$s['image']       = isset( $schema_in['image'] ) ? esc_url_raw( trim( $schema_in['image'] ) ) : '';
			foreach ( array( 'lat', 'lng' ) as $f ) {
				$v       = isset( $schema_in[ $f ] ) ? str_replace( ',', '.', trim( (string) $schema_in[ $f ] ) ) : '';
				$s[ $f ] = ( '' !== $v && is_numeric( $v ) ) ? (string) (float) $v : '';
			}
			$same = array();
			if ( isset( $schema_in['same_as'] ) ) {
				foreach ( preg_split( '/\r\n|\r|\n/', (string) $schema_in['same_as'] ) as $line ) {
					$u = esc_url_raw( trim( $line ), array( 'https', 'http' ) );
					if ( $u ) {
						$same[] = $u;
					}
				}
			}
			$s['same_as'] = implode( "\n", array_slice( $same, 0, 20 ) );
			$area         = array();
			if ( isset( $schema_in['area_served'] ) ) {
				foreach ( preg_split( '/\r\n|\r|\n/', (string) $schema_in['area_served'] ) as $line ) {
					$line = sanitize_text_field( $line );
					if ( '' !== $line ) {
						$area[] = $line;
					}
				}
			}
			$s['area_served'] = implode( "\n", array_slice( $area, 0, 30 ) );
			$svc              = array();
			if ( isset( $schema_in['services'] ) ) {
				foreach ( preg_split( '/\r\n|\r|\n/', (string) $schema_in['services'] ) as $line ) {
					$parts = array_map( 'trim', explode( '|', sanitize_text_field( $line ) ) );
					if ( '' === $parts[0] ) {
						continue;
					}
					$url   = isset( $parts[1] ) ? esc_url_raw( $parts[1], array( 'https', 'http' ) ) : '';
					$svc[] = mb_substr( $parts[0], 0, 100 ) . ' | ' . $url . ' | ' . ( isset( $parts[2] ) ? mb_substr( $parts[2], 0, 250 ) : '' );
				}
			}
			$s['services'] = implode( "\n", array_slice( $svc, 0, 30 ) );
			$all['schema']    = $s;
		}

		if ( 'ajustes' === $tab ) {
			$key = isset( $post['psi_key'] ) ? trim( sanitize_text_field( $post['psi_key'] ) ) : '';
			if ( ! empty( $post['psi_key_delete'] ) ) {
				$all['psi_key'] = '';
			} elseif ( '' !== $key ) {
				if ( preg_match( '/^[A-Za-z0-9_\-]{20,64}$/', $key ) ) {
					$all['psi_key'] = $key;
				} else {
					set_transient( 'opro_notice_' . get_current_user_id(), __( 'La clave de API no tiene un formato válido: se mantuvo la anterior.', 'optimizador-pro' ), 120 );
				}
			}
		}

		return $all;
	}

	/**
	 * Convierte cualquier valor no escalar inesperado en cadena vacía (salvo los grupos opt y schema).
	 *
	 * @param array $post Datos.
	 * @return array
	 */
	private static function scalarize( $post ) {
		$out = array();
		foreach ( (array) $post as $k => $v ) {
			if ( in_array( $k, array( 'opt', 'schema' ), true ) && is_array( $v ) ) {
				$sub = array();
				foreach ( $v as $sk => $sv ) {
					$sub[ $sk ] = is_scalar( $sv ) ? (string) $sv : '';
				}
				$out[ $k ] = $sub;
			} else {
				$out[ $k ] = is_scalar( $v ) ? (string) $v : '';
			}
		}
		return $out;
	}

	/**
	 * Texto plano multilínea: sin etiquetas, con saltos de línea normalizados.
	 *
	 * @param string $text Texto.
	 * @param int    $max  Longitud máxima.
	 * @return string
	 */
	public static function sanitize_plain_text( $text, $max ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = preg_replace( '/[^\P{C}\n\t]/u', '', $text );
		if ( null === $text ) {
			$text = '';
		}
		return mb_substr( $text, 0, $max );
	}
}
