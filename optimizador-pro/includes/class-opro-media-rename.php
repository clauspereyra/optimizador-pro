<?php
/**
 * Nombres y metadatos de las imágenes (v2.8).
 *
 * Renombra los archivos de la biblioteca (original, tamaños, copias WebP/AVIF), actualiza todas
 * las direcciones en la base (contenido, Elementor, opciones del tema), redirige las direcciones
 * viejas con 301 y completa título, texto alternativo, leyenda y descripción. Todo se puede deshacer.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renombrado de imágenes.
 */
class OPRO_Media_Rename {

	const OPTION  = 'opro_media_rename'; // Configuración.
	const PLAN    = 'opro_mr_plan';      // Propuestas por imagen.
	const STATE   = 'opro_mr_state';     // Estado de la tarea en curso.
	const MAP     = 'opro_mr_map';       // Temporal: archivo → adjunto.
	const USAGE   = 'opro_mr_usage';     // Temporal: adjunto → páginas donde se usa.
	const BATCHES = 'opro_mr_batches';   // Índice de tandas aplicadas (para deshacer).
	const MOVES   = 'opro_mr_moves';     // Nombre viejo → nuevo (para las redirecciones 301).
	const FLAG    = 'opro_mr_moves_on';  // Autocargada: ¿hay nombres viejos que redirigir?
	const KEEP    = 10;                  // Tandas que se pueden deshacer.

	/**
	 * Nombres que esperan su título en add_attachment (misma petición de subida).
	 *
	 * @var array
	 */
	private static $pending = array();

	/**
	 * Evita renombrar dos veces en la misma petición.
	 *
	 * @var bool
	 */
	private static $busy = false;

	/* =====================================================================
	 * Configuración
	 * ================================================================== */

	/**
	 * Configuración con valores por defecto.
	 *
	 * @return array
	 */
	public static function config() {
		$c = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'upload'    => 1,     // Renombrar al subir.
				'ai_upload' => 0,     // Al subir, mejorar con IA (tiene costo).
				'scope'     => 'all', // all | bad.
				'meta'      => 'all', // all | empty.
				'title'     => 1,
				'alt'       => 1,
				'caption'   => 1,
				'desc'      => 1,
				'brand'     => 1,     // Agregar el nombre de la empresa al archivo.
				'city'      => 1,     // Agregar la ciudad al archivo.
			),
			is_array( $c ) ? $c : array()
		);
	}

	/**
	 * Guarda la configuración.
	 *
	 * @param array $in Valores.
	 * @return array
	 */
	public static function save_config( $in ) {
		$c = self::config();
		foreach ( array( 'upload', 'ai_upload', 'title', 'alt', 'caption', 'desc', 'brand', 'city' ) as $k ) {
			$c[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		$c['scope'] = isset( $in['scope'] ) && 'bad' === $in['scope'] ? 'bad' : 'all';
		$c['meta']  = isset( $in['meta'] ) && 'empty' === $in['meta'] ? 'empty' : 'all';
		update_option( self::OPTION, $c, false );
		return $c;
	}

	/**
	 * Nombre de la empresa.
	 *
	 * @return string
	 */
	public static function biz() {
		$s = OPRO_Settings::get( 'schema' );
		$n = is_array( $s ) && ! empty( $s['name'] ) ? $s['name'] : get_bloginfo( 'name' );
		return trim( wp_strip_all_tags( (string) $n ) );
	}

	/**
	 * Ciudad de la empresa.
	 *
	 * @return string
	 */
	public static function city() {
		$s = OPRO_Settings::get( 'schema' );
		return is_array( $s ) && ! empty( $s['locality'] ) ? trim( wp_strip_all_tags( (string) $s['locality'] ) ) : '';
	}

	/* =====================================================================
	 * Nombres
	 * ================================================================== */

	/**
	 * Palabras que no describen nada (cámaras, capturas, bancos de imágenes, programas de diseño).
	 *
	 * @return string[]
	 */
	private static function junk() {
		return array( 'img', 'image', 'images', 'imagen', 'imagenes', 'dsc', 'dscn', 'dcim', 'pxl', 'mvimg', 'photo', 'photos', 'foto', 'fotos', 'pic', 'picture', 'screenshot', 'screen', 'shot', 'captura', 'pantalla', 'whatsapp', 'unnamed', 'untitled', 'sin', 'titulo', 'design', 'diseno', 'canva', 'copy', 'copia', 'final', 'edit', 'editado', 'edited', 'version', 'scaled', 'rotated', 'pexels', 'unsplash', 'pixabay', 'shutterstock', 'freepik', 'istock', 'istockphoto', 'adobe', 'adobestock', 'stock', 'depositphotos', 'gettyimages', 'frame', 'slide', 'file', 'archivo', 'download', 'descarga', 'new', 'nuevo', 'nueva', 'mockup', 'artboard', 'mesa', 'trabajo', 'layer', 'capa', 'group', 'grupo', 'rectangle', 'rectangulo', 'vector', 'banner', 'background', 'fondo', 'bg', 'thumb', 'thumbnail', 'web', 'wp', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'at', 'am', 'pm', 'de', 'del', 'la', 'el', 'and', 'the', 'for', 'por', 'con', 'snapchat', 'insta', 'instagram', 'facebook', 'fb', 'ig', 'vlcsnap', 'generated', 'dall', 'chatgpt', 'midjourney', 'gemini', 'ai', 'las', 'los', 'una', 'uno', 'unos', 'unas', 'que', 'sus', 'and', 'with', 'from', 'por', 'para', 'img', 'jpe', 'tiff', 'raw', 'cam', 'camera', 'iphone', 'android', 'samsung', 'xiaomi', 'motorola', 'huawei', 'pixel', 'burst', 'cover', 'portada', 'sin', 'nombre', 'name', 'test', 'prueba', 'ejemplo', 'sample', 'demo', 'placeholder', 'dummy' );
	}

	/**
	 * Limpia un nombre de archivo para leerlo como palabras.
	 *
	 * @param string $stem Nombre sin extensión.
	 * @return string
	 */
	private static function clean_stem( $stem ) {
		$s = strtolower( remove_accents( (string) $stem ) );
		$s = preg_replace( '/-(scaled|rotated)$|-e\d{10,13}$|-\d+x\d+$/', '', $s );
		$s = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $s ), '-' );
		// Colas que no describen: "(copia)", "final", "v2", "-1"…
		do {
			$prev = $s;
			$s    = trim( (string) preg_replace( '/(^|-)(copy|copia|final|edit|editado|edited|nuevo|nueva|new|ok|def|definitivo|v\d+|\d{1,2})$/', '', $s ), '-' );
		} while ( $s !== $prev && '' !== $s );
		return $s;
	}

	/**
	 * ¿El nombre no describe la imagen? (IMG_1234, WhatsApp-Image-…, números, códigos al azar).
	 *
	 * @param string $stem Nombre sin extensión.
	 * @return bool
	 */
	public static function is_bad( $stem ) {
		$s = self::clean_stem( $stem );
		if ( '' === $s || preg_match( '/^[a-f0-9]{12,}$/', str_replace( '-', '', $s ) ) ) {
			return true;
		}
		$junk  = array_flip( self::junk() );
		$good  = 0;
		$chars = 0;
		$digit = 0;
		foreach ( explode( '-', $s ) as $w ) {
			$chars += strlen( $w );
			$digit += preg_match_all( '/\d/', $w );
			if ( preg_match( '/^[a-z]{3,}$/', $w ) && ! isset( $junk[ $w ] ) ) {
				$good++;
			}
		}
		if ( 0 === $good ) {
			return true;
		}
		return $chars > 0 && $digit / $chars > 0.4 && $good < 2;
	}

	/**
	 * Frase legible a partir de un nombre de archivo ("mezclas-a-medida" → "Mezclas a medida").
	 *
	 * @param string $stem Nombre.
	 * @return string
	 */
	public static function humanize( $stem ) {
		$s = self::clean_stem( $stem );
		$s = trim( preg_replace( '/-+/', ' ', $s ) );
		return '' === $s ? '' : ucfirst( $s );
	}

	/**
	 * Frase prolija conservando tildes ("Café con Leche (copia)" → "Café con Leche").
	 *
	 * @param string $text Texto.
	 * @return string
	 */
	public static function nice( $text ) {
		$t = trim( (string) preg_replace( '/[-_]+|\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
		$t = trim( (string) preg_replace( '/\s*[\(\[]?\b(copia|copy|final|edit|editado|v\d+|\d{1,2})\b[\)\]]?\s*$/iu', '', $t ) );
		if ( '' === $t ) {
			return '';
		}
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $t, 0, 1 ) ) . mb_substr( $t, 1 ) : ucfirst( $t );
	}

	/**
	 * Convierte una frase en un nombre de archivo (minúsculas, sin tildes, guiones, hasta 70 caracteres).
	 *
	 * @param string $text Frase.
	 * @return string
	 */
	public static function slug( $text ) {
		$s = strtolower( remove_accents( wp_strip_all_tags( (string) $text ) ) );
		$s = preg_replace( '/[^a-z0-9]+/', '-', $s );
		$s = trim( (string) preg_replace( '/-+/', '-', $s ), '-' );
		// Sin palabras repetidas ("condimo-condimo").
		$out = array();
		foreach ( explode( '-', $s ) as $w ) {
			if ( '' !== $w && ( ! in_array( $w, $out, true ) || strlen( $w ) < 3 ) ) {
				$out[] = $w;
			}
		}
		$s = implode( '-', $out );
		if ( strlen( $s ) > 70 ) {
			$s = substr( $s, 0, 70 );
			$s = false !== strrpos( $s, '-' ) ? substr( $s, 0, strrpos( $s, '-' ) ) : $s;
		}
		return trim( $s, '-' );
	}

	/**
	 * Nombre de archivo con la empresa y la ciudad (según la configuración), sin repetir.
	 *
	 * @param string $phrase Frase principal.
	 * @return string
	 */
	public static function make_stem( $phrase ) {
		$c    = self::config();
		$s    = self::slug( $phrase );
		$biz  = self::slug( self::biz() );
		$city = self::slug( self::city() );
		if ( $c['brand'] && '' !== $biz && false === strpos( '-' . $s . '-', '-' . $biz . '-' ) ) {
			$s .= '-' . $biz;
		}
		if ( $c['city'] && '' !== $city && false === strpos( '-' . $s . '-', '-' . $city . '-' ) ) {
			$s .= '-' . $city;
		}
		$s = self::slug( $s );
		return '' !== $s ? $s : 'imagen';
	}

	/**
	 * ¿Título de página genérico, que no sirve para describir una imagen?
	 *
	 * @param int $pid Página.
	 * @return bool
	 */
	private static function generic_page( $pid ) {
		if ( (int) get_option( 'page_on_front' ) === (int) $pid ) {
			return true;
		}
		$t = strtolower( remove_accents( trim( (string) get_the_title( $pid ) ) ) );
		return '' === $t || in_array( $t, array( 'inicio', 'home', 'homepage', 'principal', 'portada', 'index', 'header', 'footer', 'menu', 'pie', 'cabecera', 'default kit', 'kit por defecto' ), true );
	}

	/* =====================================================================
	 * Propuestas
	 * ================================================================== */

	/**
	 * Nombre base del adjunto (sin -scaled ni extensión) y su carpeta relativa.
	 *
	 * @param int $id Adjunto.
	 * @return array|null [ base, reldir, ext ]
	 */
	public static function current( $id ) {
		$rel = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $rel ) {
			return null;
		}
		$meta = wp_get_attachment_metadata( $id );
		$name = basename( $rel );
		$base = ! empty( $meta['original_image'] ) ? pathinfo( $meta['original_image'], PATHINFO_FILENAME ) : preg_replace( '/-(scaled|rotated)$/', '', pathinfo( $name, PATHINFO_FILENAME ) );
		$dir  = dirname( $rel );
		return array( $base, ( '.' === $dir || '' === $dir ) ? '' : trailingslashit( $dir ), strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) );
	}

	/**
	 * Propuesta sin IA: sale del nombre actual (si describe algo), del título, de la página donde se usa o de la empresa.
	 *
	 * @param int   $id    Adjunto.
	 * @param int[] $pages Páginas donde se usa.
	 * @return array [ n, t, a, c, d, src, page ]
	 */
	public static function propose( $id, $pages = array() ) {
		$cur    = self::current( $id );
		$base   = $cur ? $cur[0] : '';
		$title  = trim( (string) get_the_title( $id ) );
		$page   = 0;
		$phrase = '';
		$from   = '';
		foreach ( (array) $pages as $p ) {
			if ( ! self::generic_page( (int) $p ) ) {
				$page = (int) $p;
				break;
			}
		}
		$parent    = (int) wp_get_post_parent_id( $id );
		$good_file = '' !== $base && ! self::is_bad( $base );
		$good_text = '' !== $title && ! self::is_bad( sanitize_title( $title ) );
		$name      = '';
		if ( $good_file ) {
			// El nombre sale del archivo, sin la empresa ni la ciudad (se vuelven a poner según los ajustes).
			$name = ' ' . str_replace( '-', ' ', self::clean_stem( $base ) ) . ' ';
			foreach ( array( self::slug( self::biz() ), self::slug( self::city() ) ) as $x ) {
				if ( '' !== $x ) {
					$name = str_replace( ' ' . str_replace( '-', ' ', $x ) . ' ', ' ', $name );
				}
			}
			$name = trim( $name );
		}
		if ( $good_text ) {
			$phrase = self::nice( $title ); // Conserva tildes y mayúsculas ("Café con leche").
			$from   = 'title';
		} elseif ( $good_file ) {
			$phrase = self::humanize( '' !== $name ? $name : $base );
			$from   = 'file';
		} elseif ( $page ) {
			$phrase = get_the_title( $page );
			$from   = 'page';
		} elseif ( $parent && ! self::generic_page( $parent ) ) {
			$phrase = get_the_title( $parent );
			$from   = 'page';
			$page   = $parent;
		} else {
			$phrase = self::biz();
			$from   = 'biz';
		}
		if ( $good_file && '' !== $name ) {
			$from = 'file';
		}
		$phrase = trim( wp_strip_all_tags( html_entity_decode( (string) $phrase, ENT_QUOTES, 'UTF-8' ) ) );
		$biz    = self::biz();
		$city   = self::city();
		// Una frase que es solo la empresa se completa con la página (si hay) para no repetir lo mismo en todas.
		if ( 'biz' === $from && $page ) {
			$phrase = get_the_title( $page ) . ' - ' . $biz;
		}
		$where = ( '' !== $city ) ? $biz . ', ' . $city : $biz;
		$desc  = $phrase . ( false === stripos( $phrase, $biz ) && '' !== $biz ? ' - ' . $where : '' ) . '.';
		return array(
			'n'    => self::make_stem( ( $good_file && '' !== $name ) ? $name : $phrase ),
			't'    => $phrase,
			'a'    => $phrase,
			'c'    => $phrase,
			'd'    => $desc,
			'src'  => $from,
			'page' => $page ? $page : ( isset( $pages[0] ) ? (int) $pages[0] : 0 ),
		);
	}

	/**
	 * Costo aproximado de proponer con IA (dólares por imagen).
	 *
	 * @return float
	 */
	public static function ai_cost_each() {
		$model = OPRO_AI::config()['model'];
		$price = array( 1.0, 5.0 );
		if ( false !== strpos( $model, 'sonnet' ) ) {
			$price = array( 3.0, 15.0 );
		} elseif ( false !== strpos( $model, 'opus' ) ) {
			$price = array( 5.0, 25.0 );
		}
		// Imagen mediana (~800 tokens) + instrucciones (~700) de entrada; ~220 de salida.
		return ( 1500 * $price[0] + 220 * $price[1] ) / 1000000;
	}

	/**
	 * Propuesta con IA: Claude mira la imagen y escribe nombre, título, alt, leyenda y descripción.
	 *
	 * @param int $id   Adjunto.
	 * @param int $page Página donde se usa.
	 * @return array|WP_Error
	 */
	public static function ai_propose( $id, $page = 0 ) {
		$f = OPRO_AI::image_file( $id );
		if ( ! $f ) {
			return new WP_Error( 'opro_ai', __( 'Formato o tamaño no compatible.', 'optimizador-pro' ) );
		}
		$cur  = self::current( $id );
		$biz  = self::biz();
		$city = self::city();
		$ctx  = array(
			'archivo actual' => $cur ? $cur[0] : '',
			'título actual'  => get_the_title( $id ),
			'alt actual'     => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'página'         => $page ? get_the_title( $page ) : '',
		);
		$lines = '';
		foreach ( $ctx as $k => $v ) {
			if ( '' !== trim( (string) $v ) ) {
				$lines .= '- ' . $k . ': ' . wp_strip_all_tags( (string) $v ) . "\n";
			}
		}
		$prompt = sprintf(
			/* translators: 1: business, 2: city, 3: context lines */
			__( "Sos especialista en SEO de imágenes. Esta imagen está en el sitio web de \"%1\$s\"%2\$s. Escribí sus datos en español rioplatense neutro, describiendo lo que se ve. No inventes marcas, nombres de personas, precios ni lugares que no se vean o que no estén en el contexto.\nContexto:\n%3\$s\nRespondé solo con este JSON:\n{\"archivo\":\"3 a 6 palabras clave en minúsculas, separadas por guiones, sin tildes ni ñ, sin extensión y sin el nombre de la empresa\",\"titulo\":\"título corto, hasta 60 caracteres\",\"alt\":\"una frase de hasta 120 caracteres que describa la imagen para quien no la ve, sin 'imagen de' ni 'foto de'\",\"leyenda\":\"frase breve para mostrar debajo de la imagen\",\"descripcion\":\"una o dos frases con más detalle\"}", 'optimizador-pro' ),
			$biz,
			'' !== $city ? ' (' . $city . ')' : '',
			'' !== $lines ? $lines : "- (sin datos)\n"
		);
		$data = base64_encode( (string) file_get_contents( $f[0] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Imagen para la API.
		$r    = OPRO_AI::ask(
			array(
				array(
					'type'   => 'image',
					'source' => array(
						'type'       => 'base64',
						'media_type' => $f[1],
						'data'       => $data,
					),
				),
				array(
					'type' => 'text',
					'text' => $prompt,
				),
			),
			400
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = null;
		if ( preg_match( '/\{.*\}/s', (string) $r, $m ) ) {
			$j = json_decode( $m[0], true );
		}
		if ( ! is_array( $j ) || empty( $j['archivo'] ) || empty( $j['alt'] ) ) {
			return new WP_Error( 'opro_ai', __( 'La IA no devolvió el formato esperado.', 'optimizador-pro' ) );
		}
		$clean = function ( $k, $max ) use ( $j ) {
			$v = isset( $j[ $k ] ) ? trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $j[ $k ] ) ), " \t\n\"'«»" ) : '';
			return mb_substr( $v, 0, $max );
		};
		$alt = rtrim( $clean( 'alt', 150 ), '.' );
		$t   = $clean( 'titulo', 80 );
		return array(
			'n'    => self::make_stem( str_replace( '-', ' ', (string) $j['archivo'] ) ),
			't'    => '' !== $t ? $t : $alt,
			'a'    => $alt,
			'c'    => $clean( 'leyenda', 160 ),
			'd'    => $clean( 'descripcion', 400 ),
			'src'  => 'ai',
			'page' => (int) $page,
		);
	}

	/* =====================================================================
	 * Análisis de la biblioteca (por tandas)
	 * ================================================================== */

	/**
	 * Estado de la tarea.
	 *
	 * @return array
	 */
	public static function state() {
		$s = get_option( self::STATE, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Propuestas guardadas.
	 *
	 * @return array [ time, items => id => propuesta ]
	 */
	public static function plan() {
		$p = get_option( self::PLAN, array() );
		return is_array( $p ) && isset( $p['items'] ) ? $p : array();
	}

	/**
	 * Guarda las propuestas.
	 *
	 * @param array $p Propuestas.
	 */
	private static function save_plan( $p ) {
		update_option( self::PLAN, $p, false );
	}

	/**
	 * Ids de todas las imágenes de la biblioteca.
	 *
	 * @return int[]
	 */
	public static function image_ids() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%' ORDER BY ID ASC" ) );
	}

	/**
	 * Empieza el análisis.
	 */
	public static function scan_start() {
		global $wpdb;
		$map = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_wp_attached_file' AND p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%'", ARRAY_N );
		foreach ( (array) $rows as $r ) {
			$k = strtolower( preg_replace( '/-(scaled|rotated)$/', '', preg_replace( '/\.[a-z0-9]+$/i', '', (string) $r[1] ) ) );
			if ( ! isset( $map[ $k ] ) ) {
				$map[ $k ] = (int) $r[0];
			}
		}
		update_option( self::MAP, $map, false );
		update_option( self::USAGE, array(), false );
		update_option(
			self::STATE,
			array(
				'task'  => 'scan',
				'phase' => 'index',
				'pos'   => 0,
				'total' => count( $map ),
				'time'  => time(),
			),
			false
		);
	}

	/**
	 * Busca en un texto las imágenes que usa (clases wp-image-N, Elementor y direcciones de uploads).
	 *
	 * @param string $text Texto.
	 * @param array  $map  Archivo → adjunto.
	 * @return int[]
	 */
	private static function ids_in( $text, $map ) {
		$ids  = array();
		$text = str_replace( '\/', '/', (string) $text );
		if ( preg_match_all( '/wp-image-(\d+)/', $text, $m ) ) {
			$ids = array_merge( $ids, $m[1] );
		}
		if ( preg_match_all( '/\{"url":"[^"]*","id":"?(\d+)/', $text, $m ) ) {
			$ids = array_merge( $ids, $m[1] );
		}
		$up = basename( untrailingslashit( OPRO_WebP::uploads()[1] ) );
		if ( preg_match_all( '#' . preg_quote( $up, '#' ) . '/((?:[^"\'\s?\#)<>,]+/)?[^"\'\s?\#)<>,/]+?)(?:-\d+x\d+)?\.(?:jpe?g|png|gif|webp|avif|svg)#i', $text, $m ) ) {
			foreach ( $m[1] as $rel ) {
				$k = strtolower( preg_replace( '/-(scaled|rotated)$/', '', $rel ) );
				if ( isset( $map[ $k ] ) ) {
					$ids[] = $map[ $k ];
				}
			}
		}
		return array_unique( array_map( 'intval', $ids ) );
	}

	/**
	 * Un paso del análisis (~12 segundos).
	 *
	 * @return array [ done, msg ]
	 */
	public static function scan_step() {
		global $wpdb;
		$st = self::state();
		if ( empty( $st['task'] ) || 'scan' !== $st['task'] ) {
			return new WP_Error( 'opro', __( 'No hay un análisis en curso: tocá el botón de nuevo.', 'optimizador-pro' ) );
		}
		$until = microtime( true ) + 12;
		if ( 'index' === $st['phase'] ) {
			$map   = get_option( self::MAP, array() );
			$usage = get_option( self::USAGE, array() );
			$usage = is_array( $usage ) ? $usage : array();
			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ('revision','attachment','nav_menu_item','customize_changeset','oembed_cache','wp_global_styles') AND post_status IN ('publish','private','draft','future','pending') ORDER BY ID ASC LIMIT 100", (int) $st['pos'] ) );
				if ( ! $posts ) {
					$st['phase'] = 'plan';
					$st['pos']   = 0;
					$st['ids']   = self::image_ids();
					break;
				}
				$pids = wp_list_pluck( $posts, 'ID' );
				$in   = implode( ',', array_map( 'intval', $pids ) );
				$meta = array();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Ids enteros.
				foreach ( (array) $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ($in) AND meta_key IN ('_elementor_data','_thumbnail_id','_product_image_gallery','_elementor_page_settings')", ARRAY_N ) as $r ) {
					$meta[ (int) $r[0] ][] = $r;
				}
				foreach ( $posts as $p ) {
					$found = self::ids_in( $p->post_content, $map );
					foreach ( isset( $meta[ (int) $p->ID ] ) ? $meta[ (int) $p->ID ] : array() as $r ) {
						if ( '_thumbnail_id' === $r[1] ) {
							$found[] = (int) $r[2];
						} elseif ( '_product_image_gallery' === $r[1] ) {
							$found = array_merge( $found, array_map( 'intval', explode( ',', (string) $r[2] ) ) );
						} else {
							$found = array_merge( $found, self::ids_in( $r[2], $map ) );
						}
					}
					foreach ( array_unique( $found ) as $aid ) {
						if ( $aid > 0 && ( ! isset( $usage[ $aid ] ) || count( $usage[ $aid ] ) < 4 ) ) {
							$usage[ $aid ][] = (int) $p->ID;
						}
					}
					$st['pos'] = (int) $p->ID;
				}
			} while ( microtime( true ) < $until );
			update_option( self::USAGE, $usage, false );
			update_option( self::STATE, $st, false );
			if ( 'index' === $st['phase'] ) {
				return array(
					'done' => false,
					/* translators: %d: post id */
					'msg'  => sprintf( __( 'Buscando dónde se usa cada imagen… (contenido hasta el n.º %d)', 'optimizador-pro' ), $st['pos'] ),
				);
			}
		}
		// Propuestas.
		$usage = get_option( self::USAGE, array() );
		$plan  = 0 === (int) $st['pos'] ? array( 'time' => time(), 'items' => array() ) : self::plan();
		if ( empty( $plan ) ) {
			$plan = array( 'time' => time(), 'items' => array() );
		}
		$ids = isset( $st['ids'] ) ? (array) $st['ids'] : array();
		$c   = self::config();
		while ( $st['pos'] < count( $ids ) && microtime( true ) < $until ) {
			$id = (int) $ids[ $st['pos'] ];
			$st['pos']++;
			$cur = self::current( $id );
			if ( ! $cur ) {
				continue;
			}
			if ( 'bad' === $c['scope'] && ! self::is_bad( $cur[0] ) ) {
				continue;
			}
			$p         = self::propose( $id, isset( $usage[ $id ] ) ? $usage[ $id ] : array() );
			$p['cur']  = $cur[0];
			$p['skip'] = 0;
			$p['done'] = 0;
			if ( $p['n'] === $cur[0] && ! self::meta_changes( $id, $p ) ) {
				continue; // Ya está bien: nada que hacer.
			}
			$plan['items'][ $id ] = $p;
		}
		self::save_plan( $plan );
		if ( $st['pos'] < count( $ids ) ) {
			update_option( self::STATE, $st, false );
			return array(
				'done' => false,
				/* translators: 1: n, 2: total */
				'msg'  => sprintf( __( 'Armando los nombres nuevos… %1$d de %2$d imágenes', 'optimizador-pro' ), $st['pos'], count( $ids ) ),
			);
		}
		delete_option( self::STATE );
		delete_option( self::MAP );
		update_option( self::USAGE, $usage, false ); // Se conserva para la IA y para mostrar dónde se usa.
		return array(
			'done' => true,
			/* translators: %d: n */
			'msg'  => sprintf( __( 'Listo: %d imágenes para mejorar. Revisá la lista antes de aplicar.', 'optimizador-pro' ), count( $plan['items'] ) ),
		);
	}

	/**
	 * Campos de texto que cambiarían.
	 *
	 * @param int   $id Adjunto.
	 * @param array $p  Propuesta.
	 * @return array campo → [ viejo, nuevo ]
	 */
	public static function meta_changes( $id, $p ) {
		$c    = self::config();
		$post = get_post( $id );
		if ( ! $post ) {
			return array();
		}
		$cur = array(
			'title'   => (string) $post->post_title,
			'alt'     => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'caption' => (string) $post->post_excerpt,
			'desc'    => (string) $post->post_content,
		);
		$new = array(
			'title'   => $p['t'],
			'alt'     => $p['a'],
			'caption' => $p['c'],
			'desc'    => $p['d'],
		);
		$out = array();
		foreach ( $cur as $k => $old ) {
			if ( empty( $c[ $k ] ) || '' === trim( (string) $new[ $k ] ) || $old === $new[ $k ] ) {
				continue;
			}
			// "Solo vacíos": se respeta lo escrito, salvo que sea el nombre del archivo o basura.
			if ( 'empty' === $c['meta'] && '' !== trim( $old ) && ! self::is_bad( sanitize_title( $old ) ) ) {
				continue;
			}
			$out[ $k ] = array( $old, $new[ $k ] );
		}
		return $out;
	}

	/**
	 * Guarda cambios hechos a mano en la lista (nombre, alt, no tocar).
	 *
	 * @param array $rows id → [ n, a, skip ].
	 * @return int Filas cambiadas.
	 */
	public static function edit_plan( $rows ) {
		$plan = self::plan();
		$n    = 0;
		foreach ( (array) $rows as $id => $r ) {
			$id = (int) $id;
			if ( ! isset( $plan['items'][ $id ] ) ) {
				continue;
			}
			$it = $plan['items'][ $id ];
			if ( isset( $r['n'] ) ) {
				$slug = self::slug( $r['n'] );
				if ( '' !== $slug && $slug !== $it['n'] ) {
					$it['n']   = $slug;
					$it['src'] = 'edit';
				}
			}
			if ( isset( $r['a'] ) ) {
				$a = trim( sanitize_text_field( $r['a'] ) );
				if ( '' !== $a && $a !== $it['a'] ) {
					$it['a']   = $a;
					$it['src'] = 'edit';
				}
			}
			$it['skip'] = empty( $r['skip'] ) ? 0 : 1;
			if ( $it !== $plan['items'][ $id ] ) {
				$plan['items'][ $id ] = $it;
				$n++;
			}
		}
		self::save_plan( $plan );
		return $n;
	}

	/**
	 * Empieza a proponer con IA.
	 *
	 * @return array|WP_Error
	 */
	public static function ai_start() {
		if ( ! OPRO_AI::ready() ) {
			return new WP_Error( 'opro', __( 'Falta la clave de la API de Anthropic (Ajustes → Inteligencia artificial).', 'optimizador-pro' ) );
		}
		if ( ! self::plan() ) {
			return new WP_Error( 'opro', __( 'Primero analizá la biblioteca.', 'optimizador-pro' ) );
		}
		update_option(
			self::STATE,
			array(
				'task' => 'ai',
				'ok'   => 0,
				'fail' => 0,
			),
			false
		);
		return array(
			'done' => false,
			'msg'  => __( 'Mandando las imágenes a la IA…', 'optimizador-pro' ),
		);
	}

	/**
	 * Un paso de la IA (~20 segundos).
	 *
	 * @return array|WP_Error
	 */
	public static function ai_step() {
		$st   = self::state();
		$plan = self::plan();
		if ( empty( $st['task'] ) || 'ai' !== $st['task'] || ! $plan ) {
			return new WP_Error( 'opro', __( 'No hay una tarea en curso: tocá el botón de nuevo.', 'optimizador-pro' ) );
		}
		$until = microtime( true ) + 20;
		$left  = 0;
		foreach ( $plan['items'] as $id => $it ) {
			if ( ! empty( $it['skip'] ) || ! empty( $it['done'] ) || in_array( $it['src'], array( 'ai', 'edit' ), true ) || ! empty( $it['aifail'] ) ) {
				continue;
			}
			if ( microtime( true ) > $until ) {
				$left++;
				continue;
			}
			$r = self::ai_propose( (int) $id, (int) $it['page'] );
			if ( is_wp_error( $r ) ) {
				if ( preg_match( '/clave|saldo|esperar|crédito/i', $r->get_error_message() ) ) {
					self::save_plan( $plan );
					delete_option( self::STATE );
					return $r; // Error de cuenta: no tiene sentido seguir.
				}
				$plan['items'][ $id ]['aifail'] = 1;
				$st['fail']++;
				continue;
			}
			$plan['items'][ $id ] = array_merge( $it, $r );
			$st['ok']++;
		}
		self::save_plan( $plan );
		if ( $left ) {
			update_option( self::STATE, $st, false );
			return array(
				'done' => false,
				/* translators: 1: done, 2: left */
				'msg'  => sprintf( __( 'IA: %1$d imágenes listas, quedan %2$d…', 'optimizador-pro' ), $st['ok'], $left ),
			);
		}
		delete_option( self::STATE );
		return array(
			'done' => true,
			/* translators: 1: done, 2: failed */
			'msg'  => sprintf( __( 'IA: %1$d propuestas nuevas (%2$d no se pudieron leer). Revisá la lista y aplicá.', 'optimizador-pro' ), $st['ok'], $st['fail'] ),
		);
	}

	/* =====================================================================
	 * Aplicar
	 * ================================================================== */

	/**
	 * Empieza a aplicar la lista.
	 *
	 * @return array|WP_Error
	 */
	public static function apply_start() {
		$plan = self::plan();
		if ( ! $plan || ! $plan['items'] ) {
			return new WP_Error( 'opro', __( 'No hay nada para aplicar: analizá la biblioteca primero.', 'optimizador-pro' ) );
		}
		update_option(
			self::STATE,
			array(
				'task'  => 'apply',
				'batch' => 'b' . gmdate( 'ymdHis' ),
				'ok'    => 0,
				'fail'  => array(),
				'refs'  => 0,
			),
			false
		);
		return array(
			'done' => false,
			'msg'  => __( 'Renombrando…', 'optimizador-pro' ),
		);
	}

	/**
	 * Un paso de aplicar (~12 segundos).
	 *
	 * @return array|WP_Error
	 */
	public static function apply_step() {
		$st = self::state();
		if ( empty( $st['task'] ) || 'apply' !== $st['task'] ) {
			return new WP_Error( 'opro', __( 'No hay una tarea en curso: tocá el botón de nuevo.', 'optimizador-pro' ) );
		}
		$plan  = self::plan();
		$until = microtime( true ) + 12;
		$left  = 0;
		$pairs = array();
		$items = array();
		foreach ( $plan['items'] as $id => $it ) {
			if ( ! empty( $it['skip'] ) || ! empty( $it['done'] ) ) {
				continue;
			}
			if ( microtime( true ) > $until || count( $items ) >= 40 ) {
				$left++;
				continue;
			}
			$r = self::apply_one( (int) $id, $it );
			$plan['items'][ $id ]['done'] = 1;
			if ( is_wp_error( $r ) ) {
				if ( count( $st['fail'] ) < 30 ) {
					$st['fail'][] = $it['cur'] . ': ' . $r->get_error_message();
				}
				continue;
			}
			$pairs   = array_merge( $pairs, $r['pairs'] );
			$items[] = $r;
			$st['ok']++;
		}
		if ( $pairs ) {
			$st['refs'] += self::replace_refs( $pairs );
		}
		if ( $items ) {
			self::log_items( $st['batch'], $items, __( 'Nombres y datos de imágenes', 'optimizador-pro' ) );
		}
		self::save_plan( $plan );
		if ( $left ) {
			update_option( self::STATE, $st, false );
			return array(
				'done' => false,
				/* translators: 1: done, 2: left */
				'msg'  => sprintf( __( 'Renombradas %1$d, quedan %2$d…', 'optimizador-pro' ), $st['ok'], $left ),
			);
		}
		delete_option( self::STATE );
		self::after_batch();
		/* translators: 1: renamed, 2: references */
		$msg = sprintf( __( 'Listo: %1$d imágenes actualizadas y %2$d lugares del sitio corregidos. Las direcciones viejas redirigen a las nuevas.', 'optimizador-pro' ), $st['ok'], $st['refs'] );
		if ( $st['fail'] ) {
			/* translators: %d: n */
			$msg .= ' ' . sprintf( __( '%d no se pudieron cambiar (mirá el historial).', 'optimizador-pro' ), count( $st['fail'] ) );
			$idx = self::batches();
			if ( isset( $idx[ $st['batch'] ] ) ) {
				$idx[ $st['batch'] ]['fail'] = $st['fail'];
				update_option( self::BATCHES, $idx, false );
			}
		}
		return array(
			'done' => true,
			'msg'  => $msg,
		);
	}

	/**
	 * Aplica la propuesta de una imagen: archivo y textos.
	 *
	 * @param int   $id Adjunto.
	 * @param array $p  Propuesta [ n, t, a, c, d ].
	 * @return array|WP_Error Registro [ id, dir, old, new, files, fields, pairs ].
	 */
	public static function apply_one( $id, $p ) {
		$item = array(
			'id'     => $id,
			'dir'    => '',
			'old'    => '',
			'new'    => '',
			'files'  => array(),
			'fields' => array(),
			'slug'   => array(),
			'pairs'  => array(),
		);
		$cur = self::current( $id );
		if ( ! $cur ) {
			return new WP_Error( 'opro', __( 'La imagen no tiene archivo.', 'optimizador-pro' ) );
		}
		if ( ! empty( $p['n'] ) && $p['n'] !== $cur[0] ) {
			$r = self::rename_files( $id, $p['n'] );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$item = array_merge( $item, $r );
		}
		// Textos.
		$fields = self::meta_changes( $id, $p );
		$post   = array( 'ID' => $id );
		foreach ( $fields as $k => $pair ) {
			if ( 'alt' === $k ) {
				update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $pair[1] ) );
			} else {
				$col          = array(
					'title'   => 'post_title',
					'caption' => 'post_excerpt',
					'desc'    => 'post_content',
				)[ $k ];
				$post[ $col ] = $pair[1];
			}
		}
		// La dirección de la página del adjunto sigue al nombre nuevo.
		if ( '' !== $item['new'] ) {
			$old_slug = (string) get_post_field( 'post_name', $id );
			$slug     = wp_unique_post_slug( sanitize_title( $item['new'] ), $id, 'inherit', 'attachment', (int) wp_get_post_parent_id( $id ) );
			if ( $slug !== $old_slug ) {
				$post['post_name'] = $slug;
				$item['slug']      = array( $old_slug, $slug );
			}
		}
		if ( count( $post ) > 1 ) {
			self::$busy = true;
			wp_update_post( wp_slash( $post ) );
			self::$busy = false;
		}
		$item['fields'] = $fields;
		clean_post_cache( $id );
		return $item;
	}

	/**
	 * Archivos de un adjunto (nombres, en su carpeta): original, escalado, tamaños, copias editadas y WebP/AVIF.
	 *
	 * @param int    $id   Adjunto.
	 * @param string $dir  Carpeta absoluta.
	 * @param string $base Nombre base.
	 * @return string[]
	 */
	private static function files( $id, $dir, $base ) {
		$names = array( basename( (string) get_attached_file( $id, true ) ) );
		$meta  = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) ) {
			if ( ! empty( $meta['original_image'] ) ) {
				$names[] = $meta['original_image'];
			}
			foreach ( (array) ( isset( $meta['sizes'] ) ? $meta['sizes'] : array() ) as $sz ) {
				if ( ! empty( $sz['file'] ) ) {
					$names[] = $sz['file'];
				}
				foreach ( (array) ( isset( $sz['sources'] ) ? $sz['sources'] : array() ) as $src ) {
					if ( ! empty( $src['file'] ) ) {
						$names[] = $src['file'];
					}
				}
			}
			foreach ( (array) ( isset( $meta['sources'] ) ? $meta['sources'] : array() ) as $src ) {
				if ( ! empty( $src['file'] ) ) {
					$names[] = $src['file'];
				}
			}
		}
		foreach ( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) as $b ) {
			if ( is_array( $b ) && ! empty( $b['file'] ) ) {
				$names[] = $b['file'];
			}
		}
		$out = array();
		foreach ( array_unique( $names ) as $n ) {
			$n = basename( (string) $n );
			// Copias de los conversores: "foto.jpg.webp" (este plugin, LiteSpeed) y "foto.webp" (otros).
			$stem = pathinfo( $n, PATHINFO_FILENAME );
			foreach ( array( $n, $n . '.webp', $n . '.avif', $stem . '.webp', $stem . '.avif' ) as $f ) {
				if ( 0 === strpos( $f, $base ) && is_file( $dir . $f ) ) {
					$out[ $f ] = true;
				}
			}
		}
		return array_keys( $out );
	}

	/**
	 * Renombra los archivos de un adjunto y actualiza sus datos en la base.
	 *
	 * @param int    $id       Adjunto.
	 * @param string $new_stem Nombre nuevo (sin extensión).
	 * @param bool   $exact    Usar el nombre tal cual (para deshacer): sin agregar -2 si está ocupado.
	 * @return array|WP_Error [ dir, old, new, files, pairs ]
	 */
	public static function rename_files( $id, $new_stem, $exact = false ) {
		$cur = self::current( $id );
		if ( ! $cur ) {
			return new WP_Error( 'opro', __( 'La imagen no tiene archivo.', 'optimizador-pro' ) );
		}
		list( $base, $reldir ) = $cur;
		list( $bdir )          = OPRO_WebP::uploads();
		$dir                   = $bdir . $reldir;
		$main                  = wp_normalize_path( (string) get_attached_file( $id, true ) );
		if ( ! is_file( $main ) ) {
			return new WP_Error( 'opro', __( 'El archivo no está en el servidor.', 'optimizador-pro' ) );
		}
		if ( ! wp_is_writable( $dir ) ) {
			return new WP_Error( 'opro', __( 'La carpeta de la imagen no permite escribir (permisos del hosting).', 'optimizador-pro' ) );
		}
		global $wpdb;
		// Dos adjuntos con el mismo archivo (traducciones, duplicados): no se toca.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$shared = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s AND post_id <> %d", get_post_meta( $id, '_wp_attached_file', true ), $id ) );
		if ( $shared ) {
			return new WP_Error( 'opro', __( 'Otra entrada de la biblioteca usa el mismo archivo (por ejemplo, una traducción): se dejó igual.', 'optimizador-pro' ) );
		}
		$files = self::files( $id, $dir, $base );
		$stem  = self::slug( $new_stem );
		if ( '' === $stem || $stem === $base ) {
			return new WP_Error( 'opro', __( 'El nombre nuevo es igual al actual.', 'optimizador-pro' ) );
		}
		// Nombre libre: ninguno de los archivos nuevos puede pisar uno que ya existe.
		$try = $stem;
		for ( $i = 2; $i < 200; $i++ ) {
			$free = true;
			foreach ( $files as $f ) {
				$target = $try . substr( $f, strlen( $base ) );
				if ( file_exists( $dir . $target ) && strtolower( $target ) !== strtolower( $f ) ) {
					$free = false;
					break;
				}
			}
			if ( $free ) {
				break;
			}
			if ( $exact ) {
				return new WP_Error( 'opro', __( 'Ya existe otro archivo con el nombre original.', 'optimizador-pro' ) );
			}
			$try = $stem . '-' . $i;
		}
		$map  = array();
		$done = array();
		foreach ( $files as $f ) {
			$to = $try . substr( $f, strlen( $base ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- Mover dentro de uploads; WP_Filesystem no garantiza un rename atómico.
			if ( ! @rename( $dir . $f, $dir . $to ) ) {
				foreach ( $done as $a => $b ) {
					@rename( $dir . $b, $dir . $a ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
				}
				/* translators: %s: file */
				return new WP_Error( 'opro', sprintf( __( 'No se pudo renombrar %s (permisos del hosting). No se cambió nada.', 'optimizador-pro' ), $f ) );
			}
			$done[ $f ] = $to;
			$map[ $f ]  = $to;
		}
		self::remap_meta( $id, $map, $reldir );
		$up    = basename( untrailingslashit( OPRO_WebP::uploads()[1] ) ) . '/';
		$pairs = array();
		foreach ( $map as $a => $b ) {
			$pairs[ $up . $reldir . $a ] = $up . $reldir . $b;
		}
		self::add_move( $reldir . $base, $reldir . $try );
		return array(
			'dir'   => $reldir,
			'old'   => $base,
			'new'   => $try,
			'files' => $map,
			'pairs' => $pairs,
		);
	}

	/**
	 * Cambia los nombres dentro de los datos del adjunto (_wp_attached_file, metadatos, copias de edición).
	 *
	 * @param int    $id     Adjunto.
	 * @param array  $map    Nombre viejo → nuevo.
	 * @param string $reldir Carpeta relativa.
	 */
	private static function remap_meta( $id, $map, $reldir ) {
		$full = array();
		foreach ( $map as $a => $b ) {
			$full[ $reldir . $a ] = $reldir . $b;
			$full[ $a ]           = $b;
		}
		$walk = function ( $v ) use ( &$walk, $full ) {
			if ( is_array( $v ) ) {
				foreach ( $v as $k => $x ) {
					$v[ $k ] = $walk( $x );
				}
				return $v;
			}
			return ( is_string( $v ) && isset( $full[ $v ] ) ) ? $full[ $v ] : $v;
		};
		$att = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( isset( $full[ $att ] ) ) {
			update_post_meta( $id, '_wp_attached_file', wp_slash( $full[ $att ] ) );
		}
		$meta = wp_get_attachment_metadata( $id, true );
		if ( is_array( $meta ) ) {
			wp_update_attachment_metadata( $id, $walk( $meta ) );
		}
		$bk = get_post_meta( $id, '_wp_attachment_backup_sizes', true );
		if ( is_array( $bk ) && $bk ) {
			update_post_meta( $id, '_wp_attachment_backup_sizes', $walk( $bk ) );
		}
		clean_post_cache( $id );
	}

	/**
	 * Reemplazo exacto en un valor (texto, array o serializado).
	 *
	 * @param mixed $v     Valor.
	 * @param array $pairs Viejo → nuevo.
	 * @return mixed
	 */
	private static function swap( $v, $pairs ) {
		if ( is_array( $v ) ) {
			foreach ( $v as $k => $x ) {
				$v[ $k ] = self::swap( $x, $pairs );
			}
			return $v;
		}
		if ( $v instanceof stdClass ) {
			foreach ( get_object_vars( $v ) as $k => $x ) {
				$v->$k = self::swap( $x, $pairs );
			}
			return $v;
		}
		return is_string( $v ) ? strtr( $v, $pairs ) : $v;
	}

	/**
	 * Valor de la base con los reemplazos (respeta los datos serializados y el JSON de Elementor).
	 *
	 * @param string $raw   Valor guardado.
	 * @param array  $pairs Viejo → nuevo.
	 * @return string
	 */
	private static function swap_raw( $raw, $pairs ) {
		if ( is_serialized( $raw ) ) {
			$v = @unserialize( trim( $raw ), array( 'allowed_classes' => array( 'stdClass' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- Igual que maybe_unserialize, sin objetos.
			if ( false === $v && 'b:0;' !== trim( $raw ) ) {
				return $raw; // No se pudo leer: mejor no tocar.
			}
			return serialize( self::swap( $v, $pairs ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		}
		return strtr( $raw, $pairs );
	}

	/**
	 * Actualiza las direcciones en toda la base: contenido, metadatos (Elementor, WooCommerce, constructores) y opciones.
	 *
	 * @param array $pairs "uploads/2024/05/viejo.jpg" → "uploads/2024/05/nuevo.jpg".
	 * @return int Registros cambiados.
	 */
	public static function replace_refs( $pairs ) {
		global $wpdb;
		if ( ! $pairs ) {
			return 0;
		}
		// También la forma escapada del JSON ("uploads\/2024\/05\/…") que usa Elementor y la codificada (%20).
		// Siempre con la carpeta: "foto.jpg" suelto podría ser otra imagen de otro mes.
		$all = array();
		foreach ( $pairs as $a => $b ) {
			$all[ $a ]                           = $b;
			$all[ str_replace( '/', '\/', $a ) ] = str_replace( '/', '\/', $b );
			$enc                                 = implode( '/', array_map( 'rawurlencode', explode( '/', $a ) ) );
			if ( $enc !== $a ) {
				$all[ $enc ] = $b;
			}
		}
		// Prefijos para buscar con LIKE (uno por imagen: la parte común de todos sus archivos).
		$likes = array();
		foreach ( array_keys( $pairs ) as $a ) {
			$p           = preg_replace( '/(-\d+x\d+|-scaled|-rotated|-e\d{10,13})*\.[a-z0-9.]+$/i', '', $a );
			$likes[ $p ] = true;
		}
		$conds = array();
		foreach ( array_keys( $likes ) as $p ) {
			$conds[] = '%' . $wpdb->esc_like( $p ) . '%';
			$conds[] = '%' . $wpdb->esc_like( str_replace( '/', '\/', $p ) ) . '%';
		}
		$n = 0;
		foreach ( array_chunk( $conds, 30 ) as $chunk ) {
			// Contenido de entradas, páginas y cualquier tipo de contenido.
			$w = implode( ' OR ', array_fill( 0, count( $chunk ), 'post_content LIKE %s' ) );
			$x = implode( ' OR ', array_fill( 0, count( $chunk ), 'post_excerpt LIKE %s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Condiciones armadas con marcadores.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE post_type <> 'revision' AND ( $w OR $x )", array_merge( $chunk, $chunk ) ) );
			foreach ( (array) $rows as $r ) {
				$c = strtr( $r->post_content, $all );
				$e = strtr( $r->post_excerpt, $all );
				if ( $c !== $r->post_content || $e !== $r->post_excerpt ) {
					$wpdb->update( $wpdb->posts, array( 'post_content' => $c, 'post_excerpt' => $e ), array( 'ID' => $r->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					clean_post_cache( (int) $r->ID );
					$n++;
				}
			}
			// Metadatos de entradas (Elementor, constructores, campos personalizados, WooCommerce).
			$w = implode( ' OR ', array_fill( 0, count( $chunk ), 'meta_value LIKE %s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Condiciones armadas con marcadores.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes') AND ( $w )", $chunk ) );
			foreach ( (array) $rows as $r ) {
				$v = self::swap_raw( $r->meta_value, $all );
				if ( $v !== $r->meta_value ) {
					$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $v ), array( 'meta_id' => $r->meta_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					wp_cache_delete( (int) $r->post_id, 'post_meta' );
					$n++;
				}
			}
			// Metadatos de categorías y términos.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Condiciones armadas con marcadores.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, term_id, meta_value FROM {$wpdb->termmeta} WHERE $w", $chunk ) );
			foreach ( (array) $rows as $r ) {
				$v = self::swap_raw( $r->meta_value, $all );
				if ( $v !== $r->meta_value ) {
					$wpdb->update( $wpdb->termmeta, array( 'meta_value' => $v ), array( 'meta_id' => $r->meta_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					wp_cache_delete( (int) $r->term_id, 'term_meta' );
					$n++;
				}
			}
			// Opciones (tema, widgets, Elementor, menús, constructores). Nunca transients ni datos propios.
			$w = implode( ' OR ', array_fill( 0, count( $chunk ), 'option_value LIKE %s' ) );
			$skip = array( $wpdb->esc_like( '_transient' ) . '%', $wpdb->esc_like( '_site_transient' ) . '%', $wpdb->esc_like( 'opro_mr_' ) . '%' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Condiciones armadas con marcadores (los valores van en array_merge).
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT IN ('opro_changes','opro_media_rename') AND ( $w )", array_merge( $skip, $chunk ) ) );
			foreach ( (array) $rows as $r ) {
				$v = self::swap_raw( $r->option_value, $all );
				if ( $v !== $r->option_value ) {
					$wpdb->update( $wpdb->options, array( 'option_value' => $v ), array( 'option_name' => $r->option_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					wp_cache_delete( $r->option_name, 'options' );
					$n++;
				}
			}
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return $n;
	}

	/**
	 * Vacía cachés y regenera el CSS de Elementor (que guarda direcciones de fondos).
	 */
	public static function after_batch() {
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		if ( class_exists( 'OPRO_Cache' ) ) {
			OPRO_Cache::purge_all();
		}
		wp_cache_flush();
	}

	/* =====================================================================
	 * Redirecciones de los nombres viejos
	 * ================================================================== */

	/**
	 * Anota un cambio de nombre para redirigir.
	 *
	 * @param string $old Carpeta relativa + nombre base viejo.
	 * @param string $new Carpeta relativa + nombre base nuevo.
	 */
	private static function add_move( $old, $new ) {
		$m = get_option( self::MOVES, array() );
		$m = is_array( $m ) ? $m : array();
		// Si un nombre ya renombrado vuelve a cambiar, todas las direcciones viejas apuntan al último (sin cadenas).
		foreach ( $m as $k => $v ) {
			if ( strtolower( $v ) === strtolower( $old ) ) {
				$m[ $k ] = $new;
			}
		}
		$m[ strtolower( $old ) ] = $new;
		unset( $m[ strtolower( $new ) ] );
		update_option( self::MOVES, $m, false );
		if ( ! get_option( self::FLAG ) ) {
			update_option( self::FLAG, 1, true );
		}
	}

	/**
	 * Quita un cambio de nombre (al deshacer).
	 *
	 * @param string $old Carpeta + nombre viejo.
	 */
	private static function drop_move( $old ) {
		$m = get_option( self::MOVES, array() );
		$m = is_array( $m ) ? $m : array();
		unset( $m[ strtolower( $old ) ] );
		update_option( self::MOVES, $m, false );
		if ( ! $m ) {
			delete_option( self::FLAG );
		}
	}

	/**
	 * Destino de una dirección vieja de uploads (o null).
	 *
	 * @param string $rel Ruta relativa a uploads ("2024/05/img_1234-300x200.jpg.webp").
	 * @return string|null Ruta relativa nueva.
	 */
	public static function resolve_old( $rel ) {
		$m = get_option( self::MOVES, array() );
		if ( ! is_array( $m ) || ! $m ) {
			return null;
		}
		$dir  = dirname( $rel );
		$dir  = ( '.' === $dir || '' === $dir ) ? '' : trailingslashit( $dir );
		$name = basename( $rel );
		// El nombre puede tener puntos adentro ("WhatsApp-Image-…-at-10.15.33.jpeg"): se prueba cada corte.
		$off = 0;
		while ( false !== ( $dot = strpos( $name, '.', $off ) ) ) {
			$off  = $dot + 1;
			$cand = substr( $name, 0, $dot );
			for ( $i = 0; $i < 4 && '' !== $cand; $i++ ) {
				$k = strtolower( $dir . $cand );
				if ( isset( $m[ $k ] ) ) {
					return $m[ $k ] . substr( $name, strlen( $cand ) );
				}
				$next = preg_replace( '/(-\d+x\d+|-scaled|-rotated|-e\d{10,13})$/', '', $cand );
				if ( $next === $cand ) {
					break;
				}
				$cand = $next;
			}
		}
		return null;
	}

	/**
	 * Redirige con 301 las direcciones de imágenes renombradas (Google Imágenes, enlaces de otros sitios, cachés).
	 */
	public static function old_file_redirect() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) || is_admin() ) {
			return;
		}
		$path         = (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		list( $dir, $url ) = OPRO_WebP::uploads();
		$base         = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( '' === $base || 0 !== strpos( $path, $base ) ) {
			return;
		}
		$rel = ltrim( rawurldecode( substr( $path, strlen( $base ) ) ), '/' );
		if ( '' === $rel || false !== strpos( $rel, '..' ) || is_file( $dir . $rel ) ) {
			return;
		}
		$new = self::resolve_old( $rel );
		if ( null === $new || ! is_file( $dir . $new ) ) {
			return;
		}
		wp_safe_redirect( $url . implode( '/', array_map( 'rawurlencode', explode( '/', $new ) ) ), 301, 'Optimizador Pro' );
		exit;
	}

	/* =====================================================================
	 * Historial y deshacer
	 * ================================================================== */

	/**
	 * Tandas aplicadas (más nueva primero).
	 *
	 * @return array id → [ time, label, count, undone, fail ]
	 */
	public static function batches() {
		$b = get_option( self::BATCHES, array() );
		return is_array( $b ) ? $b : array();
	}

	/**
	 * Agrega imágenes a una tanda (la crea, con su entrada en el historial general, la primera vez).
	 *
	 * @param string $bid   Tanda.
	 * @param array  $items Registros de apply_one().
	 * @param string $label Descripción.
	 */
	public static function log_items( $bid, $items, $label ) {
		$idx = self::batches();
		if ( ! isset( $idx[ $bid ] ) ) {
			$idx = array(
				$bid => array(
					'time'   => time(),
					'label'  => $label,
					'count'  => 0,
					'undone' => 0,
				),
			) + $idx;
			// Se conservan las últimas tandas; las más viejas ya no se pueden deshacer.
			foreach ( array_slice( array_keys( $idx ), self::KEEP ) as $old ) {
				delete_option( 'opro_mr_b_' . $old );
				unset( $idx[ $old ] );
			}
			OPRO_Changes::record( $label, 'media_rename', array( 'batch' => $bid ) );
		}
		$log = get_option( 'opro_mr_b_' . $bid, array() );
		$log = is_array( $log ) ? $log : array();
		foreach ( $items as $it ) {
			unset( $it['pairs'] );
			$log[] = $it;
		}
		update_option( 'opro_mr_b_' . $bid, $log, false );
		$idx[ $bid ]['count'] = count( $log );
		update_option( self::BATCHES, $idx, false );
	}

	/**
	 * Deshace una tanda por partes (si es grande, hay que repetir).
	 *
	 * @param string $bid    Tanda.
	 * @param int    $budget Segundos.
	 * @return array|WP_Error [ done, left, msg ]
	 */
	public static function undo_batch( $bid, $budget = 20 ) {
		$bid = sanitize_key( $bid );
		$log = get_option( 'opro_mr_b_' . $bid, null );
		if ( ! is_array( $log ) ) {
			return new WP_Error( 'opro_undo', __( 'Esa tanda de imágenes ya no se puede deshacer (pasaron más de 10 tandas).', 'optimizador-pro' ) );
		}
		$until = microtime( true ) + $budget;
		$pairs = array();
		$left  = 0;
		$skip  = 0;
		$up    = basename( untrailingslashit( OPRO_WebP::uploads()[1] ) ) . '/';
		for ( $i = count( $log ) - 1; $i >= 0; $i-- ) {
			$it = $log[ $i ];
			if ( ! empty( $it['undone'] ) ) {
				continue;
			}
			if ( microtime( true ) > $until ) {
				$left++;
				continue;
			}
			$id = (int) $it['id'];
			// Archivo.
			if ( '' !== $it['new'] ) {
				$cur = self::current( $id );
				if ( $cur && $cur[0] === $it['new'] ) {
					list( $bdir ) = OPRO_WebP::uploads();
					$dir          = $bdir . $it['dir'];
					$back         = array();
					$ok           = true;
					foreach ( (array) $it['files'] as $old => $new ) {
						if ( ! is_file( $dir . $new ) ) {
							continue;
						}
						if ( file_exists( $dir . $old ) ) {
							$ok = false;
							break;
						}
						// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
						if ( ! @rename( $dir . $new, $dir . $old ) ) {
							$ok = false;
							break;
						}
						$back[ $new ] = $old;
					}
					if ( ! $ok ) {
						foreach ( $back as $n => $o ) {
							@rename( $dir . $o, $dir . $n ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
						}
						$skip++;
						$log[ $i ]['undone'] = 1;
						continue;
					}
					self::remap_meta( $id, $back, $it['dir'] );
					foreach ( $back as $n => $o ) {
						$pairs[ $up . $it['dir'] . $n ] = $up . $it['dir'] . $o;
					}
					self::drop_move( $it['dir'] . $it['old'] );
				} else {
					$skip++; // Se volvió a renombrar después: no se toca.
				}
			}
			// Textos (solo si nadie los cambió después).
			$post = get_post( $id );
			if ( $post ) {
				$upd = array( 'ID' => $id );
				$col = array(
					'title'   => 'post_title',
					'caption' => 'post_excerpt',
					'desc'    => 'post_content',
				);
				foreach ( (array) $it['fields'] as $k => $pair ) {
					if ( 'alt' === $k ) {
						if ( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) === $pair[1] ) {
							update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $pair[0] ) );
						}
					} elseif ( isset( $col[ $k ] ) && (string) $post->{$col[ $k ]} === $pair[1] ) {
						$upd[ $col[ $k ] ] = $pair[0];
					}
				}
				if ( ! empty( $it['slug'] ) && $post->post_name === $it['slug'][1] ) {
					$upd['post_name'] = $it['slug'][0];
				}
				if ( count( $upd ) > 1 ) {
					self::$busy = true;
					wp_update_post( wp_slash( $upd ) );
					self::$busy = false;
				}
			}
			$log[ $i ]['undone'] = 1;
		}
		if ( $pairs ) {
			self::replace_refs( $pairs );
		}
		update_option( 'opro_mr_b_' . $bid, $log, false );
		if ( $left ) {
			/* translators: %d: n */
			return new WP_Error( 'opro_undo_more', sprintf( __( 'Se deshizo una parte; quedan %d imágenes. Tocá "Deshacer" otra vez para seguir.', 'optimizador-pro' ), $left ) );
		}
		$idx = self::batches();
		if ( isset( $idx[ $bid ] ) ) {
			$idx[ $bid ]['undone'] = time();
			update_option( self::BATCHES, $idx, false );
		}
		self::after_batch();
		/* translators: %d: n */
		return array( 'skipped' => $skip );
	}

	/**
	 * Deshacer desde la tarjeta (por tandas, con la barra de progreso).
	 *
	 * @param string $bid Tanda.
	 * @return array|WP_Error
	 */
	public static function undo_step( $bid ) {
		$r = self::undo_batch( $bid, 12 );
		if ( is_wp_error( $r ) && 'opro_undo_more' === $r->get_error_code() ) {
			return array(
				'done' => false,
				'msg'  => $r->get_error_message(),
			);
		}
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		// Marca también la entrada del historial general.
		$all = OPRO_Changes::all();
		foreach ( $all as $i => $c ) {
			if ( 'media_rename' === $c['type'] && isset( $c['data']['batch'] ) && $c['data']['batch'] === $bid && empty( $c['undone'] ) ) {
				$all[ $i ]['undone']    = true;
				$all[ $i ]['undone_at'] = time();
				update_option( OPRO_Changes::OPTION, $all, false );
			}
		}
		return array(
			'done' => true,
			'msg'  => $r['skipped']
				/* translators: %d: n */
				? sprintf( __( 'Deshecho. %d imágenes se dejaron como están porque cambiaron después.', 'optimizador-pro' ), $r['skipped'] )
				: __( 'Deshecho: las imágenes volvieron a sus nombres y textos anteriores.', 'optimizador-pro' ),
		);
	}

	/* =====================================================================
	 * Al subir
	 * ================================================================== */

	/**
	 * Antes de guardar un archivo subido: nombre limpio y descriptivo.
	 *
	 * @param array $file Archivo ($_FILES).
	 * @return array
	 */
	public static function prefilter( $file ) {
		$c = self::config();
		if ( empty( $c['upload'] ) || ! empty( $file['error'] ) || empty( $file['name'] ) ) {
			return $file;
		}
		$type = isset( $file['type'] ) ? (string) $file['type'] : '';
		$ext  = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		if ( 0 !== strpos( $type, 'image/' ) && ! in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic' ), true ) ) {
			return $file;
		}
		$stem = pathinfo( (string) $file['name'], PATHINFO_FILENAME );
		// phpcs:ignore WordPress.Security.NonceVerification -- Lo verifica WordPress en la subida; solo se lee el id de la página.
		$parent = isset( $_REQUEST['post_id'] ) ? absint( $_REQUEST['post_id'] ) : 0;
		if ( ! self::is_bad( $stem ) ) {
			$phrase = self::nice( $stem );
		} elseif ( $parent && get_post( $parent ) && ! self::generic_page( $parent ) && 'attachment' !== get_post_type( $parent ) ) {
			$phrase = get_the_title( $parent );
		} else {
			$phrase = self::biz();
		}
		$new                    = self::make_stem( $phrase );
		$file['name']           = $new . '.' . ( 'jpeg' === $ext ? 'jpg' : $ext );
		self::$pending[ $new ]  = array(
			'phrase' => wp_strip_all_tags( (string) $phrase ),
			'bad'    => self::is_bad( $stem ),
		);
		return $file;
	}

	/**
	 * Imagen recién creada: título, alt, leyenda y descripción; y, si está activo, la IA un rato después.
	 *
	 * @param int $id Adjunto.
	 */
	public static function on_add( $id ) {
		if ( self::$busy || ! wp_attachment_is_image( $id ) ) {
			return;
		}
		$c    = self::config();
		$cur  = self::current( $id );
		$info = null;
		if ( $cur ) {
			foreach ( self::$pending as $stem => $p ) {
				if ( 0 === strpos( $cur[0], $stem ) ) {
					$info = $p;
					unset( self::$pending[ $stem ] );
					break;
				}
			}
		}
		if ( ! $info ) {
			return; // No pasó por el renombrado (otro origen o desactivado).
		}
		$phrase = $info['phrase'];
		$post   = get_post( $id );
		$upd    = array( 'ID' => $id );
		if ( $c['title'] ) {
			$upd['post_title'] = $phrase;
		}
		if ( $c['caption'] && '' === (string) $post->post_excerpt ) {
			$upd['post_excerpt'] = $phrase;
		}
		if ( $c['desc'] && '' === (string) $post->post_content ) {
			$city               = self::city();
			$biz                = self::biz();
			$upd['post_content'] = $phrase . ( false === stripos( $phrase, $biz ) && '' !== $biz ? ' - ' . $biz . ( '' !== $city ? ', ' . $city : '' ) : '' ) . '.';
		}
		if ( count( $upd ) > 1 ) {
			self::$busy = true;
			wp_update_post( wp_slash( $upd ) );
			self::$busy = false;
		}
		if ( $c['alt'] && '' === (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $phrase ) );
		}
		if ( $c['ai_upload'] && OPRO_AI::ready() ) {
			wp_schedule_single_event( time() + 30, 'opro_mr_ai_one', array( (int) $id ) );
		}
	}

	/**
	 * Mejora con IA una imagen recién subida (tarea programada).
	 *
	 * @param int $id Adjunto.
	 */
	public static function ai_one( $id ) {
		$id = (int) $id;
		if ( ! get_post( $id ) || ! OPRO_AI::ready() ) {
			return;
		}
		$parent = (int) wp_get_post_parent_id( $id );
		$p      = self::ai_propose( $id, $parent );
		if ( is_wp_error( $p ) ) {
			return;
		}
		$r = self::apply_one( $id, $p );
		if ( is_wp_error( $r ) ) {
			return;
		}
		if ( $r['pairs'] ) {
			self::replace_refs( $r['pairs'] );
		}
		self::log_items( 'u' . gmdate( 'ymd' ), array( $r ), __( 'Imágenes nuevas mejoradas con IA al subirlas', 'optimizador-pro' ) );
	}

	/* =====================================================================
	 * Una sola imagen, desde la biblioteca de medios
	 * ================================================================== */

	/**
	 * Campo "Nombre del archivo" en la ficha de la imagen.
	 *
	 * @param array   $fields Campos.
	 * @param WP_Post $post   Adjunto.
	 * @return array
	 */
	public static function field( $fields, $post ) {
		if ( ! current_user_can( 'upload_files' ) || ! wp_attachment_is_image( $post->ID ) ) {
			return $fields;
		}
		$cur = self::current( $post->ID );
		if ( ! $cur ) {
			return $fields;
		}
		$fields['opro_mr_name'] = array(
			'label' => __( 'Nombre del archivo', 'optimizador-pro' ),
			'input' => 'text',
			'value' => $cur[0],
			'helps' => __( 'Optimizador Pro: al cambiarlo se renombran el archivo y sus tamaños, se corrigen todas las páginas que lo usan y la dirección vieja redirige a la nueva. Se puede deshacer.', 'optimizador-pro' ),
		);
		return $fields;
	}

	/**
	 * Guarda el nombre nuevo desde la ficha de la imagen.
	 *
	 * @param array $post       Datos del adjunto.
	 * @param array $attachment Campos enviados.
	 * @return array
	 */
	public static function field_save( $post, $attachment ) {
		if ( self::$busy || empty( $attachment['opro_mr_name'] ) || empty( $post['ID'] ) || ! current_user_can( 'edit_post', (int) $post['ID'] ) ) {
			return $post;
		}
		$id  = (int) $post['ID'];
		$cur = self::current( $id );
		$new = self::slug( (string) $attachment['opro_mr_name'] );
		if ( ! $cur || '' === $new || $new === $cur[0] ) {
			return $post;
		}
		$r = self::rename_files( $id, $new );
		if ( is_wp_error( $r ) ) {
			$post['errors']['opro_mr_name']['errors'][] = $r->get_error_message();
			return $post;
		}
		self::replace_refs( $r['pairs'] );
		$r['fields'] = array();
		$r['slug']   = array();
		self::log_items( 'm' . gmdate( 'ymd' ), array( $r ), __( 'Imágenes renombradas a mano', 'optimizador-pro' ) );
		self::after_batch();
		return $post;
	}

	/**
	 * Borra todos los datos (desinstalar).
	 */
	public static function uninstall() {
		foreach ( array_keys( self::batches() ) as $b ) {
			delete_option( 'opro_mr_b_' . $b );
		}
		foreach ( array( self::OPTION, self::PLAN, self::STATE, self::MAP, self::USAGE, self::BATCHES, self::MOVES, self::FLAG ) as $o ) {
			delete_option( $o );
		}
	}
}
