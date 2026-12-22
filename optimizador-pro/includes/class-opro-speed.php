<?php
/**
 * Funciones "Premium" de los plugins de caché, gratis: retrasar scripts de terceros,
 * diferir JavaScript y lazy load de iframes.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optimizaciones de carga de JavaScript e iframes.
 */
class OPRO_Speed {

	/**
	 * Hooks (solo en el frontend).
	 */
	public static function init() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		if ( OPRO_Settings::on( 'delay_third' ) || OPRO_Settings::on( 'local_gfonts' ) || OPRO_Settings::on( 'unused_icons' ) || OPRO_Settings::on( 'lazy_iframes' ) || OPRO_Settings::on( 'async_css' ) || ( get_option( 'opro_webp' ) && OPRO_WebP::html_mode() ) || OPRO_Settings::on( 'img_dimensions' ) || OPRO_Settings::on( 'link_phones' ) || OPRO_Settings::on( 'hide_contacts' ) || OPRO_Settings::on( 'hide_placeholders' ) || OPRO_Settings::on( 'lcp_auto' ) ) {
			// Tarde, para que el buffer quede "adentro" del de los plugins de caché y el resultado se guarde en caché.
			add_action( 'template_redirect', array( __CLASS__, 'start_buffer' ), 9999 );
		}
		if ( OPRO_Settings::on( 'defer_js' ) && function_exists( 'wp_script_add_data' ) && version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'defer_scripts' ), 9999 );
			add_action( 'wp_print_footer_scripts', array( __CLASS__, 'defer_scripts' ), 1 );
		}
		if ( OPRO_Settings::on( 'lazy_iframes' ) ) {
			add_filter( 'the_content', array( __CLASS__, 'lazy_iframes' ), 99 );
			add_filter( 'elementor/frontend/the_content', array( __CLASS__, 'lazy_iframes' ), 99 );
			add_filter( 'embed_oembed_html', array( __CLASS__, 'lazy_iframes' ), 99 );
		}
	}

	/**
	 * ¿Esta petición es una página normal que se puede modificar?
	 *
	 * @return bool
	 */
	private static function can_touch() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( is_feed() || is_embed() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || isset( $_GET['fl_builder'] ) || isset( $_GET['et_fb'] ) || isset( $_GET['ct_builder'] ) ) {
			return false;
		}
		// phpcs:enable
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		return true;
	}

	/* =====================================================================
	 * Retrasar scripts de terceros
	 * ================================================================== */

	/**
	 * Lista por defecto: chats, píxeles y widgets que no hacen falta para ver la página.
	 *
	 * @return string
	 */
	public static function default_delay_list() {
		return implode(
			"\n",
			array(
				'connect.facebook.net',
				'fbq(',
				'clarity.ms',
				'hotjar.com',
				'embed.tawk.to',
				'code.tidio.co',
				'client.crisp.chat',
				'widget.manychat.com',
				'snap.licdn.com',
				'analytics.tiktok.com',
				'js.hs-scripts.com',
				's.pinimg.com/ct',
				'static.ads-twitter.com',
				'cdn.onesignal.com',
				'widget.trustpilot.com',
				'static.zdassets.com',
				'js.driftt.com',
				'wchat.freshchat.com',
			)
		);
	}

	/**
	 * Patrones activos.
	 *
	 * @return array
	 */
	public static function delay_patterns() {
		$raw = (string) OPRO_Settings::get( 'delay_list', '' );
		if ( '' === trim( $raw ) ) {
			$raw = self::default_delay_list();
		}
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( strlen( $line ) >= 4 ) {
				$out[] = $line;
			}
		}
		return array_slice( array_unique( $out ), 0, 60 );
	}

	/**
	 * Empieza a capturar el HTML de la página.
	 */
	public static function start_buffer() {
		// ?opro_nodelay=1 muestra la página sin retrasar nada (para comparar si algo deja de funcionar).
		if ( ! self::can_touch() || isset( $_GET['opro_nodelay'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		ob_start( array( __CLASS__, 'process_html' ) );
	}

	/**
	 * Convierte los scripts de terceros en "dormidos" hasta la primera interacción.
	 *
	 * @param string $html HTML completo.
	 * @return string
	 */
	public static function process_html( $html ) {
		if ( ! is_string( $html ) || strlen( $html ) < 200 || false === stripos( $html, '</html>' ) || false !== stripos( $html, 'data-opro-processed' ) ) {
			return $html;
		}
		$orig = $html;
		try {
			// v2.10: cada paso se revisa; si una expresión regular falla (HTML enorme), queda anotado y el panel avisa.
			if ( OPRO_Settings::on( 'local_gfonts' ) && class_exists( 'OPRO_Fonts' ) ) {
				$html = self::step( 'local_gfonts', $html, array( 'OPRO_Fonts', 'rewrite' ) );
			}
			if ( OPRO_Settings::on( 'unused_icons' ) ) {
				$html = self::step( 'unused_icons', $html, array( __CLASS__, 'strip_unused_icons' ) );
			}
			if ( OPRO_Settings::on( 'lazy_iframes' ) ) {
				$html = self::step( 'lazy_iframes', $html, array( __CLASS__, 'lazy_iframes' ) );
				$html = self::step( 'lazy_iframes', $html, array( __CLASS__, 'lazy_videos' ) );
			}
			if ( OPRO_Settings::on( 'async_css' ) ) {
				$html = self::step( 'async_css', $html, array( __CLASS__, 'async_css' ) );
			}
			if ( OPRO_Settings::on( 'delay_third' ) ) {
				$html = self::step( 'delay_third', $html, array( __CLASS__, 'delay_scripts' ) );
			}
			if ( OPRO_Settings::on( 'img_dimensions' ) ) {
				$html = self::step( 'img_dimensions', $html, array( __CLASS__, 'img_dimensions' ) );
			}
			if ( get_option( 'opro_webp' ) && OPRO_WebP::html_mode() ) {
				$html = self::step( 'webp', $html, array( 'OPRO_WebP', 'rewrite' ) );
			}
			if ( OPRO_Settings::on( 'lcp_auto' ) ) {
				$html = self::step( 'lcp_auto', $html, array( 'OPRO_LCP', 'apply' ) ); // v2.11: después de WebP y de las medidas.
			}
			if ( OPRO_Settings::on( 'link_phones' ) ) {
				$html = self::step( 'link_phones', $html, array( __CLASS__, 'link_phones' ) );
			}
			if ( OPRO_Settings::on( 'hide_placeholders' ) ) {
				$html = self::step(
					'hide_placeholders',
					$html,
					function ( $h ) {
						return preg_replace( '#<img\b[^>]*\bsrc\s*=\s*["\'][^"\']*(?:placehold\.co|placehold\.it|via\.placeholder\.com|placeholder\.com|dummyimage\.com|picsum\.photos)[^"\']*["\'][^>]*>#i', '', $h );
					}
				);
			}
			if ( OPRO_Settings::on( 'hide_contacts' ) ) {
				$html = self::step( 'hide_contacts', $html, array( __CLASS__, 'hide_contacts' ) ); // Al final: después de crear los enlaces tel:.
			}
		} catch ( \Throwable $e ) {
			return $orig; // Ante cualquier error, la página sale tal cual.
		}
		if ( ! is_string( $html ) || '' === $html ) {
			return $orig;
		}
		$pos = strripos( $html, '</body>' );
		$tag = '<!-- data-opro-processed -->';
		return false === $pos ? $html : substr( $html, 0, $pos ) . $tag . substr( $html, $pos );
	}

	/**
	 * Corre un paso del procesado y anota si una expresión regular falló (v2.10).
	 * Antes, con scripts en línea muy grandes, algunos pasos devolvían la página sin cambios y nadie se enteraba
	 * (por ejemplo, los correos quedaban visibles para los bots).
	 *
	 * @param string   $name Paso.
	 * @param string   $html HTML.
	 * @param callable $fn   Función.
	 * @return string
	 */
	private static function step( $name, $html, $fn ) {
		preg_match( '/^/', '' ); // Deja preg_last_error() en cero.
		$out = call_user_func( $fn, $html );
		$err = preg_last_error();
		if ( is_string( $out ) && '' !== $out && PREG_NO_ERROR === $err ) {
			return $out;
		}
		// Segundo intento: se apartan los scripts y estilos en línea enormes (se buscan con strpos, sin expresiones
		// regulares) y el paso corre sobre el resto de la página. Es lo que suele hacer fallar a las expresiones.
		$parked = array();
		$light  = self::park_big_blocks( $html, $parked );
		if ( $parked ) {
			preg_match( '/^/', '' );
			$out2 = call_user_func( $fn, $light );
			if ( is_string( $out2 ) && '' !== $out2 && PREG_NO_ERROR === preg_last_error() ) {
				$back = strtr( $out2, $parked );
				if ( is_string( $back ) && '' !== $back ) {
					return $back;
				}
			}
		}
		self::note_fail( $name, $err );
		return ( is_string( $out ) && '' !== $out ) ? $out : $html;
	}

	/**
	 * Reemplaza el contenido de los <script> y <style> en línea de más de 50 KB por una marca (v2.10).
	 *
	 * @param string $html   HTML.
	 * @param array  $parked Marca => contenido original (se completa).
	 * @return string
	 */
	private static function park_big_blocks( $html, &$parked ) {
		$out = '';
		$pos = 0;
		$len = strlen( $html );
		while ( $pos < $len ) {
			$a = stripos( $html, '<script', $pos );
			$b = stripos( $html, '<style', $pos );
			if ( false === $a && false === $b ) {
				break;
			}
			$start = ( false === $a ) ? $b : ( ( false === $b ) ? $a : min( $a, $b ) );
			$tag   = ( $start === $a ) ? 'script' : 'style';
			$open  = strpos( $html, '>', $start );
			if ( false === $open ) {
				break;
			}
			$close = stripos( $html, '</' . $tag, $open );
			if ( false === $close ) {
				break;
			}
			$body = substr( $html, $open + 1, $close - $open - 1 );
			$out .= substr( $html, $pos, $open + 1 - $pos );
			if ( strlen( $body ) > 51200 ) {
				$mark            = '/*opro-big-' . count( $parked ) . '-' . wp_rand() . '*/';
				$parked[ $mark ] = $body;
				$out            .= $mark;
			} else {
				$out .= $body;
			}
			$pos = $close;
		}
		return $out . substr( $html, $pos );
	}

	/**
	 * Anota un paso que falló (como mucho una vez por hora por paso).
	 *
	 * @param string $name Paso.
	 * @param int    $err  preg_last_error().
	 */
	private static function note_fail( $name, $err ) {
		$log = get_option( 'opro_html_fail', array() );
		$log = is_array( $log ) ? $log : array();
		if ( isset( $log[ $name ] ) && time() - (int) $log[ $name ]['time'] < HOUR_IN_SECONDS ) {
			return;
		}
		$uri          = isset( $_SERVER['REQUEST_URI'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), 0, 200 ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$log[ $name ] = array(
			'time' => time(),
			'uri'  => $uri,
			'err'  => (int) $err,
		);
		update_option( 'opro_html_fail', $log, false );
	}

	/**
	 * Aviso en el panel si en la última semana algún paso no se pudo aplicar.
	 */
	public static function fail_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['page'] ) || 0 !== strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'optimizador' ) ) {
			return;
		}
		$log = get_option( 'opro_html_fail', array() );
		$bad = array();
		foreach ( (array) $log as $name => $e ) {
			if ( is_array( $e ) && time() - (int) $e['time'] < WEEK_IN_SECONDS ) {
				$bad[] = $name . ' (' . $e['uri'] . ')';
			}
		}
		if ( ! $bad ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>Optimizador Pro:</strong> ' . esc_html__( 'Algunas optimizaciones no se pudieron aplicar en ciertas páginas porque el HTML es demasiado grande (por ejemplo, un script en línea enorme). Esas páginas salen sin ese cambio:', 'optimizador-pro' ) . ' ' . esc_html( implode( ', ', $bad ) ) . '</p></div>';
	}

	/**
	 * Cifra los correos (texto y mailto:) y los enlaces tel:/WhatsApp para que los bots no los cosechen.
	 * Las personas los ven igual: un script chico los arma al cargar la página.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function hide_contacts( $html ) {
		$orig_html = $html;
		$enc       = function ( $v ) {
			$chars = preg_split( '//u', (string) $v, -1, PREG_SPLIT_NO_EMPTY );
			return base64_encode( implode( '', array_reverse( is_array( $chars ) ? $chars : array() ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Ocultar contactos a los bots, no es código.
		};
		$email = '/(?<![\w.%+\-@\/])([A-Z0-9._%+\-]{1,64})@([A-Z0-9.\-]{1,190}\.[A-Z]{2,24})(?![\w\-])/i';
		// Descripciones (meta, Open Graph y datos estructurados): el correo no aporta y los bots lo leen.
		$mask = function ( $t ) use ( $email ) {
			return preg_replace( $email, '$1 [arroba] …', $t );
		};
		$html = preg_replace_callback(
			'#<meta\b[^>]*(?:name|property)\s*=\s*["\'](?:description|og:description|twitter:description)["\'][^>]*>#i',
			function ( $m ) use ( $mask ) {
				return $mask( $m[0] );
			},
			$html
		);
		$html = preg_replace_callback(
			'#"description"\s*:\s*"(?:[^"\\\\]|\\\\.)*"#',
			function ( $m ) use ( $mask ) {
				return $mask( $m[0] );
			},
			(string) $html
		);
		// Scripts, estilos y similares se apartan enteros (su contenido puede tener "<" y ">" sueltos).
		$keep = array();
		$html = preg_replace_callback(
			'#<(script|style|textarea|template|noscript|svg)\b[^>]*>.*?</\1\s*>#is',
			function ( $m ) use ( &$keep ) {
				$keep[] = $m[0];
				return '<!--opro-keep-' . ( count( $keep ) - 1 ) . '-->';
			},
			$html
		);
		if ( ! is_string( $html ) ) {
			return $orig_html;
		}
		$parts = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $orig_html;
		}
		$restore = function ( $h ) use ( &$keep ) {
			return preg_replace_callback(
				'#<!--opro-keep-(\d+)-->#',
				function ( $m ) use ( &$keep ) {
					return $keep[ (int) $m[1] ];
				},
				$h
			);
		};
		$skip    = 0;      // Dentro de script, style, textarea, title, head, noscript o template.
		$in_body = false;
		$changed = 0;
		foreach ( $parts as $i => $p ) {
			if ( '' === $p ) {
				continue;
			}
			if ( '<' === $p[0] ) {
				if ( preg_match( '#^<body\b#i', $p ) ) {
					$in_body = true;
				}
				if ( preg_match( '#^<(title)\b#i', $p ) && ! preg_match( '#/>$#', $p ) ) {
					$skip++;
				} elseif ( preg_match( '#^</(title)\s*>#i', $p ) ) {
					$skip = max( 0, $skip - 1 );
				} elseif ( $in_body && ! $skip && preg_match( '#^<a\b#i', $p ) && preg_match( '#\bhref\s*=\s*(["\'])\s*((?:mailto|tel):[^"\']+|https?://(?:wa\.me|api\.whatsapp\.com|web\.whatsapp\.com)/[^"\']*)\1#i', $p, $m ) ) {
					$parts[ $i ] = str_replace( $m[0], 'href="#" data-opro-h="' . esc_attr( $enc( html_entity_decode( $m[2], ENT_QUOTES ) ) ) . '"', $p );
					$changed++;
				}
				continue;
			}
			if ( ! $in_body || $skip || false === strpos( $p, '@' ) ) {
				continue;
			}
			$new = preg_replace_callback(
				$email,
				function ( $mm ) use ( $enc ) {
					return '<span class="opro-c" data-opro-t="' . esc_attr( $enc( $mm[0] ) ) . '">' . esc_html( $mm[1] ) . ' [arroba] …</span>';
				},
				$p
			);
			if ( null !== $new && $new !== $p ) {
				$parts[ $i ] = $new;
				$changed++;
			}
		}
		$html = $restore( implode( '', $parts ) );
		if ( ! $changed ) {
			return is_string( $html ) ? $html : $orig_html; // Solo se taparon descripciones: no hace falta el script.
		}
		if ( ! is_string( $html ) ) {
			return $orig_html;
		}
		$js   = '<script data-opro-keep="1" data-no-optimize="1" data-no-defer="1" data-cfasync="false">(function(){function d(s){try{return decodeURIComponent(escape(atob(s))).split("").reverse().join("")}catch(e){return""}}function run(){document.querySelectorAll("[data-opro-h]").forEach(function(a){var v=d(a.getAttribute("data-opro-h"));if(v){a.setAttribute("href",v)}a.removeAttribute("data-opro-h")});document.querySelectorAll("[data-opro-t]").forEach(function(s){var v=d(s.getAttribute("data-opro-t"));if(v){s.textContent=v}s.removeAttribute("data-opro-t")})}if(document.readyState!=="loading"){run()}else{document.addEventListener("DOMContentLoaded",run)}})();</script>';
		$pos  = strripos( $html, '</body>' );
		return false === $pos ? $html . $js : substr( $html, 0, $pos ) . $js . substr( $html, $pos );
	}

	/**
	 * Convierte en enlaces tel: los teléfonos escritos como texto (solo en el contenido visible,
	 * nunca dentro de enlaces, botones, scripts, estilos, formularios ni atributos).
	 * Se enlazan los que empiezan con + (formato internacional) y los de Datos de la empresa.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function link_phones( $html ) {
		$pos = stripos( $html, '<body' );
		if ( false === $pos ) {
			return $html;
		}
		$known = array();
		$sch   = OPRO_Settings::get( 'schema', array() );
		if ( ! empty( $sch['telephone'] ) ) {
			$known[] = preg_replace( '/\D/', '', (string) $sch['telephone'] );
		}
		$head  = substr( $html, 0, $pos );
		$body  = substr( $html, $pos );
		$parts = preg_split( '#(<[^>]*>)#', $body, -1, PREG_SPLIT_DELIM_CAPTURE );
		$skip  = 0;
		$block = '/^<(\/?)(a|script|style|textarea|button|select|option|svg|noscript|template|code|pre|title|label|input)\b/i';
		$count = 0;
		foreach ( $parts as $i => $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( '<' === $part[0] ) {
				if ( preg_match( $block, $part, $m ) && '/>' !== substr( $part, -2 ) ) {
					$skip = max( 0, $skip + ( '/' === $m[1] ? -1 : 1 ) );
				}
				continue;
			}
			if ( $skip || $count > 30 || ! preg_match( '/\d{3}/', $part ) ) {
				continue;
			}
			$parts[ $i ] = preg_replace_callback(
				'/(?<![\w\/+=.\-])(\+\d{1,3}[\s.\-]?(?:\(?\d{1,4}\)?[\s.\-]?){2,5}\d{2,4}|\(?0?\d{2,4}\)?[\s.\-]\d{3,4}[\s.\-]\d{3,4})(?![\w\-\/])/',
				function ( $mm ) use ( $known, &$count ) {
					$digits = preg_replace( '/\D/', '', $mm[1] );
					$len    = strlen( $digits );
					if ( $len < 8 || $len > 15 ) {
						return $mm[0];
					}
					$intl = '+' === $mm[1][0];
					$ok   = $intl;
					foreach ( $known as $k ) {
						if ( $k && ( substr( $k, -8 ) === substr( $digits, -8 ) ) ) {
							$ok = true;
						}
					}
					if ( ! $ok ) {
						return $mm[0];
					}
					$count++;
					return '<a href="tel:' . ( $intl ? '+' : '' ) . $digits . '" class="opro-tel">' . $mm[1] . '</a>';
				},
				$part
			);
		}
		return $head . implode( '', $parts );
	}

	/**
	 * Agrega width y height a las imágenes propias que no los tienen (medidas reales del archivo).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function img_dimensions( $html ) {
		list( $udir, $uurl ) = OPRO_WebP::uploads();
		// Uploads y, además, el resto de wp-content (imágenes del tema y de plugins).
		$roots = array(
			array( $udir, preg_replace( '#^https?:#', '', untrailingslashit( $uurl ) ) ),
			array( trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ), preg_replace( '#^https?:#', '', untrailingslashit( content_url() ) ) ),
		);
		$cache = array();
		return preg_replace_callback(
			'#<img\b[^>]*>#i',
			function ( $m ) use ( $roots, &$cache ) {
				$tag = $m[0];
				$hw  = preg_match( '/\swidth\s*=\s*["\']?\d/i', $tag );
				$hh  = preg_match( '/\sheight\s*=\s*["\']?\d/i', $tag );
				if ( $hw && $hh ) {
					return $tag;
				}
				if ( ! preg_match( '/\s(?:data-src|src)\s*=\s*["\']([^"\']+)["\']/i', $tag, $sm ) ) {
					return $tag;
				}
				$src = html_entity_decode( $sm[1], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 );
				if ( preg_match( '/\.svg(\?|$)/i', $src ) ) {
					return $tag;
				}
				$dir = '';
				$rel = '';
				foreach ( $roots as $root ) {
					$pos = strpos( $src, $root[1] . '/' );
					if ( false !== $pos ) {
						$dir = $root[0];
						$rel = rawurldecode( (string) strtok( substr( $src, $pos + strlen( $root[1] ) + 1 ), '?' ) );
						break;
					}
				}
				if ( '' === $rel || ! preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $rel ) ) {
					return $tag;
				}
				if ( false !== strpos( $rel, '..' ) ) {
					return $tag;
				}
				$f = $dir . $rel;
				if ( ! isset( $cache[ $f ] ) ) {
					$cache[ $f ] = is_file( $f ) ? @getimagesize( $f ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				$dim = $cache[ $f ];
				if ( ! $dim || empty( $dim[0] ) || empty( $dim[1] ) ) {
					return $tag;
				}
				$w = (int) $dim[0];
				$h = (int) $dim[1];
				// Si ya tiene una de las dos, la otra se calcula con la proporción real.
				if ( $hw && preg_match( '/\swidth\s*=\s*["\']?(\d+)/i', $tag, $wm ) ) {
					return preg_replace( '/<img\b/i', '<img height="' . (int) round( (int) $wm[1] * $h / $w ) . '"', $tag, 1 );
				}
				if ( $hh && preg_match( '/\sheight\s*=\s*["\']?(\d+)/i', $tag, $hm ) ) {
					return preg_replace( '/<img\b/i', '<img width="' . (int) round( (int) $hm[1] * $w / $h ) . '"', $tag, 1 );
				}
				return preg_replace( '/<img\b/i', '<img width="' . $w . '" height="' . $h . '"', $tag, 1 );
			},
			$html
		);
	}

	/**
	 * Convierte los scripts de terceros en "dormidos" hasta la primera interacción.
	 *
	 * @param string $html HTML completo.
	 * @return string
	 */
	public static function delay_scripts( $html ) {
		if ( false !== stripos( $html, 'data-opro-delayed-loader' ) ) {
			return $html;
		}
		$patterns = self::delay_patterns();
		if ( ! $patterns ) {
			return $html;
		}
		$count = 0;
		$out   = preg_replace_callback(
			'#<script\b([^>]*)>(.*?)</script>#is',
			function ( $m ) use ( $patterns, &$count ) {
				$attrs = $m[1];
				$body  = $m[2];
				// No se tocan: JSON-LD, plantillas, scripts ya retrasados por otro plugin, ni los propios.
				if ( preg_match( '/\btype\s*=\s*["\']?(?!text\/javascript|application\/javascript|module)[^"\'\s>]+/i', $attrs ) ) {
					return $m[0];
				}
				if ( preg_match( '/data-no-delay|data-opro-keep|id\s*=\s*["\']?opro-/i', $attrs ) ) {
					return $m[0];
				}
				$src = '';
				if ( preg_match( '/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $attrs, $sm ) ) {
					$src = $sm[1];
				}
				$hay = $src ? $src : $body;
				$hit = false;
				foreach ( $patterns as $p ) {
					if ( false !== stripos( $hay, $p ) ) {
						$hit = true;
						break;
					}
				}
				if ( ! $hit ) {
					return $m[0];
				}
				$count++;
				$attrs = preg_replace( '/\btype\s*=\s*["\'][^"\']*["\']/i', '', $attrs );
				if ( $src ) {
					$attrs = preg_replace( '/\bsrc\s*=\s*(["\'])/i', 'data-opro-src=$1', $attrs );
				}
				return '<script type="opro/delay"' . $attrs . '>' . $body . '</script>';
			},
			$html
		);
		if ( ! $count || null === $out ) {
			return $html;
		}
		$loader = '<script data-opro-delayed-loader>(function(){var done=false,ev=["keydown","mousedown","mousemove","touchstart","scroll","wheel"];function load(){if(done)return;done=true;ev.forEach(function(e){window.removeEventListener(e,load,{passive:true});});var list=Array.prototype.slice.call(document.querySelectorAll(\'script[type="opro/delay"]\'));(function next(){var o=list.shift();if(!o)return;var s=document.createElement("script");for(var i=0;i<o.attributes.length;i++){var a=o.attributes[i];if(a.name==="type")continue;s.setAttribute(a.name==="data-opro-src"?"src":a.name,a.value);}if(!o.getAttribute("data-opro-src")){s.text=o.text;o.parentNode.replaceChild(s,o);next();return;}s.onload=s.onerror=next;o.parentNode.replaceChild(s,o);})();}ev.forEach(function(e){window.addEventListener(e,load,{passive:true});});window.addEventListener("load",function(){setTimeout(load,5000);});})();</script>';
		$pos    = strripos( $out, '</body>' );
		return false === $pos ? $out . $loader : substr( $out, 0, $pos ) . $loader . substr( $out, $pos );
	}

	/* =====================================================================
	 * Diferir JavaScript (con el sistema de WordPress 6.3+, que respeta dependencias)
	 * ================================================================== */

	/**
	 * Scripts que nunca se difieren.
	 *
	 * @return array
	 */
	public static function defer_exclusions() {
		$base  = array( 'jquery', 'jquery-core', 'jquery-migrate', 'wp-polyfill', 'regenerator-runtime' );
		$extra = preg_split( '/[\s,]+/', (string) OPRO_Settings::get( 'defer_exclude', '' ) );
		return array_values( array_filter( array_unique( array_merge( $base, array_map( 'sanitize_key', (array) $extra ) ) ) ) );
	}

	/**
	 * Marca los scripts encolados como "defer". WordPress decide si se puede: si otro script
	 * depende de él de forma bloqueante, lo deja como está.
	 */
	public static function defer_scripts() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- v2.7: ?opro_nodelay=1 también saca el diferido (para comparar).
		if ( ! self::can_touch() || isset( $_GET['opro_nodelay'] ) ) {
			return;
		}
		// Si LiteSpeed Cache ya difiere el JS, no se duplica.
		if ( defined( 'LSCWP_V' ) && (int) get_option( 'litespeed.conf.optm-js_defer', 0 ) > 0 ) {
			return;
		}
		$wp = wp_scripts();
		$ex = array_flip( self::defer_exclusions() );
		foreach ( (array) $wp->queue as $handle ) {
			self::mark_defer( $wp, $handle, $ex, 0 );
		}
	}

	/**
	 * Marca un script y sus dependencias.
	 *
	 * @param WP_Scripts $wp     Registro de scripts.
	 * @param string     $handle Script.
	 * @param array      $ex     Excluidos.
	 * @param int        $depth  Profundidad.
	 */
	private static function mark_defer( $wp, $handle, $ex, $depth ) {
		if ( $depth > 8 || isset( $ex[ $handle ] ) || empty( $wp->registered[ $handle ] ) ) {
			return;
		}
		$reg = $wp->registered[ $handle ];
		foreach ( (array) $reg->deps as $dep ) {
			self::mark_defer( $wp, $dep, $ex, $depth + 1 );
		}
		if ( empty( $reg->src ) || $wp->get_data( $handle, 'strategy' ) ) {
			return; // Grupos sin archivo o scripts que ya eligieron su estrategia.
		}
		wp_script_add_data( $handle, 'strategy', 'defer' );
	}

	/* =====================================================================
	 * Lazy load de iframes (YouTube, Vimeo, Google Maps…)
	 * ================================================================== */

	/**
	 * Agrega loading="lazy" a los iframes que no lo tienen.
	 *
	 * @param string $html Contenido.
	 * @return string
	 */
	public static function lazy_iframes( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<iframe' ) ) {
			return $html;
		}
		return preg_replace_callback(
			'#<iframe\b([^>]*)>#i',
			function ( $m ) {
				if ( preg_match( '/\bloading\s*=|data-no-lazy|data-src\s*=/i', $m[1] ) ) {
					return $m[0];
				}
				return '<iframe loading="lazy"' . $m[1] . '>';
			},
			$html
		);
	}

	/* =====================================================================
	 * Videos livianos
	 * ================================================================== */

	/**
	 * Videos que no se reproducen solos: que no descarguen nada hasta que el visitante los use.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function lazy_videos( $html ) {
		if ( false === stripos( $html, '<video' ) ) {
			return $html;
		}
		return preg_replace_callback(
			'#<video\b([^>]*)>#i',
			function ( $m ) {
				$a = $m[1];
				if ( preg_match( '/\bautoplay\b|data-no-lazy/i', $a ) ) {
					return $m[0];
				}
				if ( preg_match( '/\bpreload\s*=\s*["\']?(auto|metadata)/i', $a ) ) {
					$a = preg_replace( '/\bpreload\s*=\s*["\']?(auto|metadata)["\']?/i', 'preload="none"', $a );
				} elseif ( ! preg_match( '/\bpreload\s*=/i', $a ) ) {
					$a .= ' preload="none"';
				}
				return '<video' . $a . '>';
			},
			$html
		);
	}

	/* =====================================================================
	 * Fuentes de íconos que la página no usa
	 * ================================================================== */

	/**
	 * Reglas: hoja de estilos => rastro que indica que se usa (se busca en todo el HTML, incluidos los datos de los widgets).
	 *
	 * @return array
	 */
	public static function icon_rules() {
		return array(
			'happy-elementor-addons/assets/fonts/huge-icons/' => '/\bhgi[-\s"]/',
			'happy-elementor-addons/assets/fonts/style'       => '/\bhm[-\s"]hm-|\bhm-[a-z]/',
			'font-awesome/css/v4-shims'                        => '/\bfa\s+fa-|"fa fa-/',
			'font-awesome/css/font-awesome.min.css'            => '/\bfa\s+fa-|"fa fa-/',
			'font-awesome/css/all.min.css'                     => '/\bfa[srbl]?\s+fa-|\bfa-(solid|regular|brands|light)\b/',
			'font-awesome/css/fontawesome.min.css'             => '/\bfa[srbl]?\s+fa-|\bfa-(solid|regular|brands|light)\b/',
			'eicons/css/elementor-icons'                       => '/\beicon-/',
			'premium-addons-for-elementor/assets/frontend/min-css/premium-icons' => '/\bpa-[a-z]/',
			'elementskit-lite/modules/elementskit-icon-pack'   => '/\bicon\s+icon-|\bekit-icon/',
		);
	}

	/**
	 * Quita las hojas de íconos sin rastro de uso en la página.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function strip_unused_icons( $html ) {
		// Se busca el uso en el HTML sin las etiquetas <link> (que contienen el nombre de la hoja).
		$body = preg_replace( '#<link\b[^>]*>#i', '', $html );
		foreach ( self::icon_rules() as $needle => $usage ) {
			if ( false === strpos( $html, $needle ) || preg_match( $usage, $body ) ) {
				continue;
			}
			// v2.7: el lightbox y algunos controles de Elementor agregan sus íconos con JavaScript.
			if ( 'eicons/css/elementor-icons' === $needle && preg_match( '/elementor-lightbox|data-elementor-open-lightbox|swiper|elementor-widget-(image-carousel|media-carousel|gallery|testimonial-carousel|video)/i', $body ) ) {
				continue;
			}
			$html = preg_replace( '#<link\b[^>]*' . preg_quote( $needle, '#' ) . '[^>]*>\s*#i', '<!-- opro: ' . esc_html( basename( rtrim( $needle, '/' ) ) ) . ' sin uso -->', $html );
		}
		return $html;
	}

	/* =====================================================================
	 * CSS no crítico asíncrono
	 * ================================================================== */

	/**
	 * Hojas que no hacen falta para ver la parte de arriba de la página.
	 *
	 * @return string
	 */
	public static function default_async_list() {
		return implode(
			"\n",
			array(
				'font-awesome',
				'/eicons/',
				'happy-elementor-addons/assets/fonts',
				'premium-addons-for-elementor/assets/frontend/min-css/premium-icons',
				'elementskit-icon-pack',
				'dashicons.min.css',
				'contact-form-7/includes/css',
				'wpforms',
				'e-lightbox',
				'elementor/google-fonts/css/',
				'fonts.googleapis.com',
				'/opro-fonts/',
				'lib/animations/',
				'animations.min.css',
			)
		);
	}

	/**
	 * Patrones activos.
	 *
	 * @return array
	 */
	public static function async_patterns() {
		$raw = (string) OPRO_Settings::get( 'async_css_list', '' );
		if ( '' === trim( $raw ) ) {
			$raw = self::default_async_list();
		}
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( strlen( $line ) >= 3 ) {
				$out[] = $line;
			}
		}
		return array_slice( array_unique( $out ), 0, 60 );
	}

	/**
	 * Las hojas de la lista se cargan sin bloquear (media="print" + onload), con respaldo para navegadores sin JS.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function async_css( $html ) {
		$patterns = self::async_patterns();
		if ( ! $patterns ) {
			return $html;
		}
		return preg_replace_callback(
			'#<link\b[^>]*>#i',
			function ( $m ) use ( $patterns ) {
				$tag = $m[0];
				if ( ! preg_match( '/\brel\s*=\s*["\']?stylesheet/i', $tag ) || preg_match( '/\bonload\s*=|data-no-async|\bmedia\s*=\s*["\']?print/i', $tag ) ) {
					return $tag;
				}
				if ( ! preg_match( '/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $h ) ) {
					return $tag;
				}
				$hit = false;
				foreach ( $patterns as $p ) {
					if ( false !== stripos( $h[1], $p ) ) {
						$hit = true;
						break;
					}
				}
				if ( ! $hit ) {
					return $tag;
				}
				$orig_media = 'all';
				if ( preg_match( '/\bmedia\s*=\s*["\']([^"\']*)["\']/i', $tag, $mm ) && '' !== trim( $mm[1] ) ) {
					$orig_media = $mm[1];
				}
				$new = preg_replace( '/\s*\bmedia\s*=\s*["\'][^"\']*["\']/i', '', $tag );
				$new = preg_replace( '#\s*/?>$#', '', $new ) . ' media="print" onload="this.media=\'' . esc_attr( $orig_media ) . '\';this.onload=null;">';
				return $new . '<noscript>' . $tag . '</noscript>';
			},
			$html
		);
	}
}
