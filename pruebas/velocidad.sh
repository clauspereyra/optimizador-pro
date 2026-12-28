#!/bin/bash
# Velocidad de visitantes reales, complementos por página y menú (v2.14).
. "$(dirname "$0")/lib.sh"; servir
PL="$SITIO/wp-content/plugins"; mkdir -p "$PL/demo-assets"
cat > "$PL/demo-assets/demo-assets.php" <<'P'
<?php
/* Plugin Name: Demo Assets
 Version: 1.0 */
add_action('wp_enqueue_scripts',function(){ wp_enqueue_style('da-a',plugins_url('a.css',__FILE__)); wp_enqueue_script('da-dep',plugins_url('dep.js',__FILE__),array(),'1',true); wp_enqueue_script('da-b',plugins_url('b.js',__FILE__),array('da-dep'),'1',true); });
add_action('wp_footer',function(){ wp_enqueue_script('da-tarde',plugins_url('tarde.js',__FILE__),array(),'1',true); },5);
P
echo 'a{}' > "$PL/demo-assets/a.css"; for f in dep b tarde; do echo '1;' > "$PL/demo-assets/$f.js"; done
w plugin activate demo-assets >/dev/null
w eval 'OPRO_Settings::set_toggle("rum",false);'
echo "Visitantes reales"
ok "apagado no agrega nada" "$(curl -s $B/ | grep -c 'id="opro-rum"')" 0
w eval 'wp_set_current_user(1); OPRO_Settings::set_toggle("rum",true); delete_option("opro_rum");'
curl -s $B/sample-page/ > /tmp/v.html
ok "encendido, el script está una vez" "$(grep -o 'id="opro-rum"' /tmp/v.html | wc -l | tr -d ' ')" 1
I="$(grep -oE '"i":[0-9]+,"s":"[0-9a-f]+"' /tmp/v.html | tail -1)"; I="$(grep 'opro-rum' /tmp/v.html | grep -oE '"i":[0-9]+,"s":"[0-9a-f]+"' | head -1)"
UA='-A Mozilla/5.0(Android)Chrome/124'
curl -s -o /dev/null $UA -d "{$I,\"v\":\"m\",\"l\":3100,\"n\":240,\"c\":20,\"j\":\"$B/wp-content/plugins/demo-assets/b.js\"}" "$B/wp-admin/admin-ajax.php?action=opro_rum"
curl -s -o /dev/null $UA -d '{"i":2,"s":"0000000000000000","v":"m","l":9000}' "$B/wp-admin/admin-ajax.php?action=opro_rum"
curl -s -o /dev/null -A 'Googlebot' -d "{$I,\"v\":\"m\",\"l\":9000}" "$B/wp-admin/admin-ajax.php?action=opro_rum"
ok "cuenta el aviso real, no el falso ni el de un bot" "$(w eval '$s=OPRO_RUM::summary(); echo $s["site"]["m"]["n"]," ",key($s["js"]);')" "1 Demo Assets"
ok "percentil 75 correcto" "$(w eval 'delete_option("opro_rum"); foreach(range(1,100) as $i) OPRO_RUM::add(array("i"=>2,"v"=>"m","l"=>$i*40,"n"=>$i*4,"c"=>$i)); $s=OPRO_RUM::summary()["site"]["m"]; echo $s["n"],abs($s["l"]-3000)<=60?" si":" no".$s["l"],abs($s["i"]-300)<=15?" si":" no".$s["i"],abs($s["c"]-75)<=4?" si":" no".$s["c"];')" "100 si si si"
ok "guarda 5 semanas como mucho" "$(w eval 'foreach(range(0,9) as $i) OPRO_RUM::add(array("i"=>2,"v"=>"d","l"=>100),time()-(9-$i)*604800); echo count(get_option("opro_rum")["w"]);')" 5
ok "en sitios grandes mide una parte" "$(w eval 'echo OPRO_RUM::rate(100)," ",OPRO_RUM::rate(4000);')" "1 0.1"
echo "Complementos por página"
nm() { curl -s "$@" | grep -oE 'demo-assets/(a.css|dep.js|b.js|tarde.js)' | sort -u | wc -l | tr -d ' '; }
ID="$(w post list --post_type=page --name=sample-page --field=ID)"
ok "al principio carga los cuatro" "$(nm $B/sample-page/)" 4
w eval 'OPRO_Weight::start(); foreach(array_keys(OPRO_Weight::targets()) as $i) OPRO_Weight::analyze($i); OPRO_Weight::finish(); $o=get_option("opro_weight"); foreach($o["owners"] as &$x) if("plugin:demo-assets"===$x["owner"]&&!in_array(get_permalink('$ID'),$x["on"],true)) $x["on"][]=get_permalink('$ID'); update_option("opro_weight",$o);'
ok "el análisis lo ofrece" "$(w eval 'echo isset(OPRO_Assets::choices()['$ID']["plugins"]["demo-assets"])?"si":"no";')" si
rm -f /tmp/gv; curl -s -o /dev/null -c /tmp/gv -b 'wordpress_test_cookie=WP+Cookie+check' -d 'log=admin&pwd=admin123x&testcookie=1' $B/wp-login.php
w eval 'wp_set_current_user(1); echo OPRO_Assets::save_test("'$ID':demo-assets,'$ID':inventado,99999:demo-assets");' >/dev/null
ok "en prueba: el administrador sin ellos, la visita igual" "$(nm -b /tmp/gv $B/sample-page/) $(nm $B/sample-page/)" "0 4"
w eval 'wp_set_current_user(1); OPRO_Assets::publish();'
ok "publicado: nadie los carga en esa página" "$(nm $B/sample-page/)" 0
ok "en las demás siguen" "$(nm $B/)" 4
ok "se deshace desde el historial" "$(w eval 'wp_set_current_user(1); $c=OPRO_Changes::all()[0]; $r=OPRO_Changes::undo($c["id"]); echo is_wp_error($r)?$r->get_error_message():"bien";') $(nm $B/sample-page/)" "bien 4"
w eval 'wp_set_current_user(1); OPRO_Assets::save_test("'$ID':demo-assets"); OPRO_Assets::publish();'
sleep 1; w post update "$ID" --post_content='nuevo' >/dev/null
ok "si la página se edita, la regla se pausa" "$(nm $B/sample-page/)" 4
echo "Menú"
for i in 1 2 3; do curl -s -o /dev/null -b /tmp/gv "$B/wp-admin/admin.php?page=optimizador-pro"; done # Las redirecciones de bienvenida (este plugin y WooCommerce) van primero.
ok "cada pestaña está en una sección" "$(w eval 'wp_set_current_user(1); $r=function($m){$x=new ReflectionMethod("OPRO_Admin",$m); $x->setAccessible(true); return $x->invoke(null);}; $t=array_keys($r("tabs")); $s=array(); foreach($r("sections") as $x) $s=array_merge($s,$x[1]); echo count($t)," ",count(array_diff($t,$s)),count(array_diff($s,$t)),count($s)-count(array_unique($s));')" "27 000"
M=0; for t in piloto inicio panel plan asistente paginas peso cache aplicar codigo seguridad proteccion registros ingreso actualizaciones espacio base pagespeed optimizaciones seo aeo crecer visibilidad imagenes medicion redirecciones ajustes; do H="$(curl -s -b /tmp/gv "$B/wp-admin/admin.php?page=optimizador-pro&tab=$t")"; echo "$H" | grep -q 'id="wpfooter"' && ! echo "$H" | grep -q 'Fatal error\|<b>Warning' || { M=$((M+1)); echo "mal: $t"; echo "$H" | grep -oE '.{0,80}(Fatal error|<b>Warning).{0,120}' | head -3; echo "$H" | tail -c 300; }; done
ok "las 23 pantallas abren" "$M" 0
w plugin deactivate demo-assets >/dev/null; rm -rf "$PL/demo-assets"; w eval 'OPRO_Settings::set_toggle("rum",false); delete_option("opro_rum"); delete_option("opro_assets");'
ok "ningún aviso del plugin en el registro" "$(grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' "$SITIO/wp-content/debug.log" 2>/dev/null | grep 'optimizador-pro' | grep -vc '_load_textdomain_just_in_time')" 0
fin
