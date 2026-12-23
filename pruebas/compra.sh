#!/bin/bash
# Una compra de WooCommerce se mide una sola vez y con los datos correctos.
. "$(dirname "$0")/lib.sh"; servir
rm -f /tmp/capi.log; touch /tmp/capi.log; mkdir -p "$SITIO/wp-content/mu-plugins"
cat > "$SITIO/wp-content/mu-plugins/meta.php" <<'P'
<?php add_filter("pre_http_request",function($p,$a,$u){ if(strpos($u,"graph.facebook")===false) return $p; file_put_contents("/tmp/capi.log",$a["body"]["data"]."\n",FILE_APPEND); return array("response"=>array("code"=>200),"body"=>"{}","headers"=>array(),"cookies"=>array()); },10,3);
P
cat > /tmp/compra.php <<'P'
<?php
wp_set_current_user(1); update_option("woocommerce_coming_soon","no"); WC_Install::create_pages();
OPRO_Tracking::save(array("ga4_on"=>1,"ga4_id"=>"G-ABC1234567","px_on"=>1,"px_id"=>"1234567890123456","capi_on"=>1,"capi_token"=>str_repeat("Ab1",30),"ev_wc"=>1));
OPRO_Settings::set_toggle("schema",true);
$p=new WC_Product_Simple(); $p->set_name("Bombilla"); $p->set_slug("bombilla"); $p->set_regular_price("300"); $p->set_status("publish"); $p->save();
P
cat > /tmp/pagar.php <<'P'
<?php // En otro pedido, como en la vida real: los eventos se enganchan al cargar, con la medición ya encendida.
$p=wc_get_product(wc_get_products(array("slug"=>"bombilla","return"=>"ids"))[0]);
$o=wc_create_order(); $o->set_created_via("checkout"); $o->add_product($p,2); $o->calculate_totals(); $o->set_customer_ip_address("200.1.2.3"); $o->set_customer_user_agent("Moz"); $o->save();
file_put_contents("/tmp/pedido",$o->get_id()."|".$o->get_order_key()); $o->payment_complete(); $o->update_status("completed");
P
w eval-file /tmp/compra.php; w eval-file /tmp/pagar.php; w rewrite flush --quiet
ok "pago confirmado y completado: una sola venta" "$(wc -l < /tmp/capi.log | tr -d ' ')" 1
ok "total correcto" "$(php -r '$d=json_decode(trim(file_get_contents("/tmp/capi.log")),true)[0]; echo $d["event_name"]," ",$d["custom_data"]["value"]+0," ",count($d["custom_data"]["contents"]);')" "Purchase 600 1"
ok "clave de pedido falsa" "$(cod -A Mozilla/5.0 -d "{\"e\":\"Purchase\",\"id\":\"opurabcdefgh\",\"u\":\"$B/x\",\"l\":\"$(cut -d'|' -f1 /tmp/pedido)|wc_order_falsa\"}" "$B/wp-admin/admin-ajax.php?action=opro_capi") $(wc -l < /tmp/capi.log | tr -d ' ')" "204 1"
curl -s $B/product/bombilla/ > /tmp/prod.html
ok "evento de producto" "$(grep -c 'oproWC("view_item"' /tmp/prod.html)" 1
ok "una sola ficha y unas solas migas" "$(php -r 'preg_match_all("#<script type=\"application/ld\+json\"[^>]*>(.*?)</script>#s",file_get_contents("/tmp/prod.html"),$m); $t=array(); foreach($m[1] as $j){$j=json_decode($j,true); foreach(isset($j["@graph"])?$j["@graph"]:array($j) as $n) $t[]=is_array($n["@type"])?$n["@type"][0]:$n["@type"];} $c=array_count_values($t); echo $c["Product"]??0," ",$c["BreadcrumbList"]??0;')" "1 1"
fin
