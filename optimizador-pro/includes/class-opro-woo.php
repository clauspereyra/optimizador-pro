<?php
/**
 * WooCommerce: eventos de compra (Analytics, Meta, Tag Manager) y ficha de producto completa para buscadores.
 *
 * @package OptimizadorPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Los eventos usan la medición del plugin (window.oproWC, en OPRO_Tracking). Cada compra lleva un identificador fijo:
 * si llega por el navegador y por el servidor, Meta cuenta una sola.
 */
class OPRO_Woo {

	const QUEUE = 'opro_wc_q'; // Sesión de WooCommerce: productos agregados sin JavaScript.

	/**
	 * Hooks de los eventos.
	 */
	public static function init_events() {
		add_filter( 'woocommerce_loop_add_to_cart_args', array( __CLASS__, 'loop_args' ), 20, 2 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'on_add' ), 20, 4 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 30 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'remember_visitor' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'remember_visitor' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'on_paid' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_paid' ) );
	}

	/**
	 * Hooks de la ficha de producto (solo sin plugin de SEO, que ya hace la suya).
	 */
	public static function init_schema() {
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'schema' ), 20, 2 );
		add_filter( 'woocommerce_structured_data_breadcrumblist', array( __CLASS__, 'no_double_crumbs' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'ensure_schema' ), 5 );
	}

	/**
	 * Otros plugins que ya mandan las compras.
	 *
	 * @return string[]
	 */
	public static function conflicts() {
		$out = array();
		foreach ( array(
			'google-listings-and-ads/google-listings-and-ads.php' => 'Google for WooCommerce',
			'woocommerce-google-analytics-integration/woocommerce-google-analytics-integration.php' => 'Google Analytics for WooCommerce',
			'duracelltomi-google-tag-manager/duracelltomi-google-tag-manager-for-wordpress.php' => 'GTM4WP',
			'pixelyoursite/facebook-pixel-master.php' => 'PixelYourSite',
			'pixelyoursite-pro/pixelyoursite-pro.php' => 'PixelYourSite Pro',
			'facebook-for-woocommerce/facebook-for-woocommerce.php' => 'Facebook for WooCommerce',
			'woocommerce-google-adwords-conversion-tracking-tag/wgact.php' => 'Pixel Manager for WooCommerce',
			'google-analytics-premium/googleanalytics-premium.php' => 'MonsterInsights Pro',
		) as $file => $name ) {
			if ( opro_is_plugin_active( $file ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/* =====================================================================
	 * Datos
	 * ================================================================== */

	/**
	 * Producto como lo espera Analytics.
	 *
	 * @param WC_Product $p     Producto.
	 * @param float      $qty   Cantidad.
	 * @param float|null $price Precio por unidad (null = el del catálogo).
	 * @return array
	 */
	private static function item( $p, $qty = 1, $price = null ) {
		$parent = $p->get_parent_id();
		$cats   = get_the_terms( $parent ? $parent : $p->get_id(), 'product_cat' );
		$name   = $parent ? get_the_title( $parent ) : $p->get_name();
		$out    = array(
			'item_id'   => (string) $p->get_id(),
			'item_name' => html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ),
			'price'     => round( (float) ( null === $price ? wc_get_price_to_display( $p ) : $price ), wc_get_price_decimals() ),
			'quantity'  => $qty + 0,
		);
		if ( $cats && ! is_wp_error( $cats ) ) {
			$out['item_category'] = html_entity_decode( $cats[0]->name, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' );
		}
		if ( $parent && $p->is_type( 'variation' ) ) {
			$out['item_variant'] = wp_strip_all_tags( wc_get_formatted_variation( $p, true, false ) );
		}
		$b = self::brand( $parent ? $parent : $p->get_id() );
		if ( '' !== $b ) {
			$out['item_brand'] = $b;
		}
		return $out;
	}

	/**
	 * Evento con su valor.
	 *
	 * @param array[] $items Productos.
	 * @return array
	 */
	private static function data( $items ) {
		$v = 0;
		foreach ( $items as $i ) {
			$v += $i['price'] * $i['quantity'];
		}
		return array(
			'currency' => get_woocommerce_currency(),
			'value'    => round( $v, wc_get_price_decimals() ),
			'items'    => $items,
		);
	}

	/**
	 * Marca del producto.
	 *
	 * @param int $id Producto.
	 * @return string
	 */
	private static function brand( $id ) {
		foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'pa_marca', 'pa_brand' ) as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				$t = get_the_terms( $id, $tax );
				if ( $t && ! is_wp_error( $t ) ) {
					return html_entity_decode( $t[0]->name, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' );
				}
			}
		}
		return '';
	}

	/* =====================================================================
	 * Eventos en el navegador
	 * ================================================================== */

	/**
	 * Botón "Agregar al carrito" de los listados: lleva los datos del producto para cuando se agrega sin recargar.
	 *
	 * @param array      $args Argumentos.
	 * @param WC_Product $p    Producto.
	 * @return array
	 */
	public static function loop_args( $args, $p ) {
		if ( $p instanceof WC_Product && $p->is_purchasable() && $p->is_type( 'simple' ) ) {
			$args['attributes']                = isset( $args['attributes'] ) ? (array) $args['attributes'] : array();
			$args['attributes']['data-opro-p'] = wp_json_encode( self::item( $p ) );
		}
		return $args;
	}

	/**
	 * Se agregó un producto con recarga de página (o por la API de la tienda): se avisa en la próxima página.
	 *
	 * @param string $key Clave.
	 * @param int    $pid Producto.
	 * @param float  $qty Cantidad.
	 * @param int    $vid Variación.
	 */
	public static function on_add( $key, $pid, $qty, $vid ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['wc-ajax'] ) && 'add_to_cart' === $_GET['wc-ajax'] ) {
			return; // Este lo avisa el navegador en el momento.
		}
		$p = wc_get_product( $vid ? $vid : $pid );
		if ( ! $p || ! function_exists( 'WC' ) || ! WC()->session || OPRO_Tracking::skip_user() ) {
			return;
		}
		$q   = (array) WC()->session->get( self::QUEUE, array() );
		$q[] = self::item( $p, $qty );
		WC()->session->set( self::QUEUE, array_slice( $q, -10 ) );
	}

	/**
	 * Eventos de la página actual.
	 */
	public static function footer() {
		if ( OPRO_Tracking::skip() ) {
			return;
		}
		$ev = array();
		$q  = WC()->session ? (array) WC()->session->get( self::QUEUE, array() ) : array();
		if ( $q ) {
			$ev[] = array( 'add_to_cart', self::data( $q ), '', '' );
			WC()->session->set( self::QUEUE, null );
		}
		if ( is_product() ) {
			$p = wc_get_product( get_queried_object_id() );
			if ( $p ) {
				$ev[] = array( 'view_item', self::data( array( self::item( $p ) ) ), '', '' );
			}
		} elseif ( is_order_received_page() ) {
			$o = self::order_here();
			if ( $o && ! $o->get_meta( '_opro_ev' ) ) {
				$ev[] = array( 'purchase', self::order_data( $o ), self::event_id( $o ), $o->get_id() . '|' . $o->get_order_key() );
				$o->update_meta_data( '_opro_ev', time() );
				$o->save_meta_data();
			}
		} elseif ( is_checkout() && WC()->cart && ! WC()->cart->is_empty() ) {
			$items = array();
			foreach ( WC()->cart->get_cart() as $line ) {
				if ( ! empty( $line['data'] ) && $line['data'] instanceof WC_Product ) {
					$items[] = self::item( $line['data'], $line['quantity'] );
				}
			}
			// Una vez por carrito: recargar el pago no suma otro.
			$ev[] = array( 'begin_checkout', self::data( $items ), '', 'once:' . md5( WC()->cart->get_cart_hash() ) );
		}
		$js = '(function(){if(!window.oproWC)return;';
		foreach ( $ev as $e ) {
			if ( 0 === strpos( $e[3], 'once:' ) ) {
				$js .= 'try{var k="opro_co";if(sessionStorage.getItem(k)!==' . wp_json_encode( $e[3] ) . '){sessionStorage.setItem(k,' . wp_json_encode( $e[3] ) . ');oproWC("' . $e[0] . '",' . self::json( $e[1] ) . ')}}catch(x){}';
			} else {
				$js .= 'oproWC("' . $e[0] . '",' . self::json( $e[1] ) . ',' . self::json( $e[2] ) . ',' . self::json( $e[3] ) . ');';
			}
		}
		// Listados: WooCommerce avisa por jQuery cuando terminó de agregar.
		$js .= 'function on(){var $=window.jQuery;if(!$)return;$(document.body).on("added_to_cart",function(e,f,h,b){try{var p=b&&b.attr?b.attr("data-opro-p"):"";if(!p)return;p=JSON.parse(p);p.quantity=parseFloat(b.attr("data-quantity"))||1;oproWC("add_to_cart",{currency:' . self::json( get_woocommerce_currency() ) . ',value:Math.round(p.price*p.quantity*100)/100,items:[p]})}catch(x){}})}'
			. 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",on);else on();})();';
		echo '<script id="opro-wc" data-no-delay data-no-optimize="1" data-opro-keep>' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Código propio y datos con wp_json_encode (JSON_HEX_TAG).
	}

	/**
	 * JSON seguro dentro de un script.
	 *
	 * @param mixed $v Valor.
	 * @return string
	 */
	private static function json( $v ) {
		return (string) wp_json_encode( $v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Pedido de la página de gracias (con su clave correcta).
	 *
	 * @return WC_Order|null
	 */
	private static function order_here() {
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return self::order_by_key( absint( get_query_var( 'order-received' ) ), $key );
	}

	/**
	 * Pedido válido para medir.
	 *
	 * @param int    $id  Pedido.
	 * @param string $key Clave.
	 * @return WC_Order|null
	 */
	private static function order_by_key( $id, $key ) {
		$o = $id && '' !== $key ? wc_get_order( $id ) : null;
		if ( ! $o instanceof WC_Order || ! hash_equals( $o->get_order_key(), $key ) || $o->has_status( array( 'failed', 'cancelled', 'refunded' ) ) ) {
			return null;
		}
		return $o;
	}

	/**
	 * Identificador fijo de la compra.
	 *
	 * @param WC_Order $o Pedido.
	 * @return string
	 */
	private static function event_id( $o ) {
		return 'opur' . $o->get_id() . substr( md5( $o->get_order_key() ), 0, 10 );
	}

	/**
	 * Datos de la compra. "value" son los productos con descuento, sin envío ni impuestos (así lo pide Google);
	 * "total" es lo que pagó el cliente (lo usa Meta).
	 *
	 * @param WC_Order $o Pedido.
	 * @return array
	 */
	private static function order_data( $o ) {
		$items = array();
		foreach ( $o->get_items() as $li ) {
			$p   = $li->get_product();
			$qty = max( 1, (float) $li->get_quantity() );
			$pr  = (float) $li->get_total() / $qty;
			$items[] = $p ? self::item( $p, $qty, $pr ) : array(
				'item_id'   => (string) $li->get_product_id(),
				'item_name' => wp_strip_all_tags( $li->get_name() ),
				'price'     => round( $pr, wc_get_price_decimals() ),
				'quantity'  => $qty,
			);
		}
		$d = array(
			'transaction_id' => (string) $o->get_order_number(),
			'currency'       => $o->get_currency(),
			'value'          => round( (float) $o->get_total() - (float) $o->get_total_tax() - (float) $o->get_shipping_total(), wc_get_price_decimals() ),
			'tax'            => (float) $o->get_total_tax(),
			'shipping'       => (float) $o->get_shipping_total(),
			'total'          => (float) $o->get_total(),
			'items'          => $items,
		);
		$c = $o->get_coupon_codes();
		if ( $c ) {
			$d['coupon'] = implode( ',', $c );
		}
		return $d;
	}

	/* =====================================================================
	 * Compra desde el servidor (API de conversiones de Meta)
	 * ================================================================== */

	/**
	 * Guarda en el pedido lo que Meta necesita para reconocer la visita (la confirmación del pago puede llegar
	 * después, desde los servidores de Mercado Pago o PayPal).
	 *
	 * @param WC_Order $o Pedido.
	 */
	public static function remember_visitor( $o ) {
		if ( ! $o instanceof WC_Order ) {
			return;
		}
		if ( OPRO_Tracking::skip_user() ) {
			$o->update_meta_data( '_opro_ev', time() ); // Compra de prueba de un administrador: no se mide.
			$o->update_meta_data( '_opro_capi', time() );
			$o->save_meta_data();
			return;
		}
		$u = OPRO_Tracking::meta_cookies( '' );
		if ( $u ) {
			$o->update_meta_data( '_opro_fb', $u );
			$o->save_meta_data();
		}
	}

	/**
	 * Pago confirmado.
	 *
	 * @param int $id Pedido.
	 */
	public static function on_paid( $id ) {
		if ( 'off' !== OPRO_Consent::config()['mode'] ) {
			return; // Con consentimiento de cookies solo avisa el navegador, que sabe qué aceptó el cliente.
		}
		$o = wc_get_order( $id );
		if ( $o instanceof WC_Order && in_array( $o->get_created_via(), array( 'checkout', 'store-api' ), true ) ) {
			self::send_purchase( $o );
		}
	}

	/**
	 * Aviso del navegador desde la página de gracias.
	 *
	 * @param string $ref "pedido|clave".
	 */
	public static function from_browser( $ref ) {
		$x = explode( '|', $ref, 2 );
		$o = count( $x ) === 2 ? self::order_by_key( absint( $x[0] ), $x[1] ) : null;
		if ( $o ) {
			self::send_purchase( $o );
		}
	}

	/**
	 * Manda la compra a Meta, una sola vez por pedido.
	 *
	 * @param WC_Order $o Pedido.
	 * @return bool Se mandó.
	 */
	private static function send_purchase( $o ) {
		$c    = OPRO_Tracking::config();
		$date = $o->get_date_created();
		if ( ! $c['px_on'] || ! $c['capi_on'] || ! $c['capi_token'] || $o->get_meta( '_opro_capi' ) || ! $date || time() - $date->getTimestamp() > 6 * DAY_IN_SECONDS ) {
			return false;
		}
		$o->update_meta_data( '_opro_capi', time() );
		$o->save_meta_data();
		$d    = self::order_data( $o );
		$fb   = $o->get_meta( '_opro_fb' );
		$user = array_filter(
			array_merge(
				array(
					'client_ip_address' => $o->get_customer_ip_address(),
					'client_user_agent' => $o->get_customer_user_agent(),
				),
				is_array( $fb ) ? $fb : array()
			)
		);
		$ids      = array();
		$contents = array();
		foreach ( $d['items'] as $i ) {
			$ids[]      = $i['item_id'];
			$contents[] = array(
				'id'         => $i['item_id'],
				'quantity'   => $i['quantity'],
				'item_price' => $i['price'],
			);
		}
		OPRO_Tracking::send(
			array(
				array(
					'event_name'       => 'Purchase',
					'event_time'       => $date->getTimestamp(),
					'event_id'         => self::event_id( $o ),
					'event_source_url' => wc_get_checkout_url(),
					'action_source'    => 'website',
					'user_data'        => $user,
					'custom_data'      => array(
						'currency'     => $d['currency'],
						'value'        => $d['total'],
						'content_type' => 'product',
						'content_ids'  => $ids,
						'contents'     => $contents,
						'order_id'     => $d['transaction_id'],
					),
				),
			),
			false
		);
		OPRO_Tracking::count( 'Purchase' );
		return true;
	}

	/* =====================================================================
	 * Ficha de producto (schema)
	 * ================================================================== */

	/**
	 * Completa la ficha que arma WooCommerce: marca y vendedor unido a la empresa.
	 *
	 * @param array      $m Datos.
	 * @param WC_Product $p Producto.
	 * @return array
	 */
	public static function schema( $m, $p ) {
		if ( ! is_array( $m ) || ! $p instanceof WC_Product ) {
			return $m;
		}
		if ( empty( $m['brand'] ) ) {
			$b = self::brand( $p->get_id() );
			if ( '' !== $b ) {
				$m['brand'] = array(
					'@type' => 'Brand',
					'name'  => $b,
				);
			}
		}
		if ( ! empty( $m['offers'] ) && is_array( $m['offers'] ) && OPRO_SEO_GEO::has_org() ) {
			foreach ( $m['offers'] as $k => $o ) {
				if ( is_array( $o ) ) {
					$m['offers'][ $k ]['seller'] = array( '@id' => home_url( '/' ) . '#opro-organization' );
				}
			}
		}
		if ( ! empty( $m['@id'] ) ) {
			$m['mainEntityOfPage'] = array( '@id' => get_permalink( $p->get_id() ) . '#webpage' );
		}
		return $m;
	}

	/**
	 * En la página de un producto las migas ya van en el schema del plugin.
	 *
	 * @param array $m Datos.
	 * @return array
	 */
	public static function no_double_crumbs( $m ) {
		return is_product() ? array() : $m;
	}

	/**
	 * Las plantillas de producto de Elementor y otros constructores no siempre llaman al hook de WooCommerce que
	 * arma la ficha: si falta, se genera.
	 */
	public static function ensure_schema() {
		if ( ! is_product() || empty( WC()->structured_data ) ) {
			return;
		}
		foreach ( (array) WC()->structured_data->get_data() as $d ) {
			if ( isset( $d['@type'] ) && 'Product' === $d['@type'] ) {
				return;
			}
		}
		$p = wc_get_product( get_queried_object_id() );
		if ( $p ) {
			WC()->structured_data->generate_product_data( $p );
		}
	}
}
