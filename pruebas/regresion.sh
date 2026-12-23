#!/bin/bash
# Lo que no se puede romper: ingreso, firewall, caché, redirecciones, SEO e imagen principal.
. "$(dirname "$0")/lib.sh"; servir
echo "Sitio"
ok "portada" "$(cod $B/)" 200
ok "panel sin sesión manda a ingresar" "$(cod $B/wp-admin/)" 302
w eval 'wp_set_current_user(1); OPRO_Redirects::add("/vieja","/sample-page/",301); update_option("opro_login",array());' 
ok "redirección" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' $B/vieja/)" "301 $B/sample-page/"
ok "404" "$(cod $B/no-existe-x/)" 404
echo "Ingreso"
for i in 1 2 3 4 5 6; do curl -s -o /tmp/l.html -b 'wordpress_test_cookie=WP+Cookie+check' -d 'log=admin&pwd=mala&testcookie=1' $B/wp-login.php; done
ok "se traba después de varios intentos" "$(cod -b 'wordpress_test_cookie=WP+Cookie+check' -d 'log=admin&pwd=admin123x&testcookie=1' $B/wp-login.php)" 200
w eval 'global $wpdb; $wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE \"%opro_ll%\" OR option_name LIKE \"%opro_login_%\" OR option_name LIKE \"%transient_opro%\""); delete_option("opro_login_locked");'
ok "vuelve a dejar entrar" "$(cod -b 'wordpress_test_cookie=WP+Cookie+check' -d 'log=admin&pwd=admin123x&testcookie=1' $B/wp-login.php)" 302
mkdir -p "$SITIO/wp-content/mu-plugins"
echo '<?php add_action("template_redirect",function(){ if(isset($_GET["magic"])){ wp_authenticate("admin","mala"); header("X-R: ".(has_filter("authenticate",array("OPRO_Login","twofa_gate"))?"protegido":"no")); exit; } if(isset($_GET["cls"])){header("X-R: ".(class_exists("OPRO_Login",false)?"cargada":"no"));exit;}});' > "$SITIO/wp-content/mu-plugins/mg.php"
ok "ingreso desde una visita, protegido" "$(curl -s -D - "$B/?magic=1" | grep -i x-r: | tr -d '\r' | cut -d' ' -f2)" protegido
ok "una visita común no carga el módulo" "$(curl -s -D - "$B/?cls=1" | grep -i x-r: | tr -d '\r' | cut -d' ' -f2)" no
rm "$SITIO/wp-content/mu-plugins/mg.php"
w eval 'update_option("opro_login",array("slug"=>"mi-acceso")+OPRO_Login::config());'
ok "dirección propia" "$(cod $B/mi-acceso/)" 200
ok "wp-login.php escondido" "$(cod $B/wp-login.php)" 404
w eval 'update_option("opro_login",array());'
echo "Firewall"
w eval 'OPRO_Firewall::save(array("mode"=>"block"));'
F="-H X-Forwarded-For:8.8.8.8"
ok "inyección SQL" "$(cod $F "$B/?id=1%20UNION%20SELECT%20user_pass%20FROM%20wp_users")" 403
ok "XSS" "$(cod $F "$B/?q=%3Cscript%3Ealert(1)%3C/script%3E")" 403
ok "búsqueda normal" "$(cod "$B/?s=union+de+cooperativas")" 200
w eval 'OPRO_Firewall::save(array("mode"=>"off")); update_option("opro_fw_bans",array());'
echo "Caché"
w eval 'wp_set_current_user(1); $r=OPRO_PageCache::enable(); if(is_wp_error($r)) echo $r->get_error_message();'
curl -s $B/sample-page/ -o /tmp/a.html; curl -s $B/sample-page/ -o /tmp/b.html -D /tmp/b.h
ok "la segunda visita sale de la copia" "$(grep -ci 'x-opro-cache: hit' /tmp/b.h)" 1
ok "con sesión no se usa la copia" "$(curl -s -D - -o /dev/null -b 'wordpress_logged_in_x=1' $B/sample-page/ | grep -ci 'x-opro-cache: hit')" 0
w eval 'wp_set_current_user(1); OPRO_PageCache::disable();'
echo "SEO e IA"
w eval 'wp_set_current_user(1); foreach(array("robots_txt","ai_no_train","llms_txt","schema","seo_meta","lcp_auto") as $k) OPRO_Settings::set_toggle($k,true);'
curl -s $B/robots.txt > /tmp/r.txt
ok "robots: entrenamiento cerrado, búsqueda abierta" "$(w eval '$t=file_get_contents("/tmp/r.txt"); foreach(array("GPTBot","ClaudeBot","OAI-SearchBot","Googlebot") as $b) echo OPRO_Visibility::robots_blocks($t,$b)?"x":"o";')" xxoo
ok "llms.txt" "$(cod $B/llms.txt)" 200
curl -s $B/sample-page/ > /tmp/p.html
ok "una sola descripción" "$(( $(grep -c 'name="description"' /tmp/p.html) <= 1 ))" 1
ok "JSON-LD válido" "$(php -r 'preg_match_all("#<script type=\"application/ld\+json\"[^>]*>(.*?)</script>#s",file_get_contents("/tmp/p.html"),$m); $o=count($m[1])>0; foreach($m[1] as $j) $o=$o&&is_array(json_decode($j,true)); echo $o?"si":"no";')" si
echo "Todo encendido"
w eval 'wp_set_current_user(1); foreach(array_keys(OPRO_Settings::toggles()) as $k) if(!in_array($k,array("disable_comments","gtm"),true)) OPRO_Settings::set_toggle($k,true);'
ok "la portada termina bien" "$(curl -s $B/ | grep -c '</html>')" 1
touch "$SITIO/wp-content/debug.log"; ok "sin errores de PHP del plugin" "$(grep -c "optimizador-pro/" "$SITIO/wp-content/debug.log")" 0
grep 'optimizador-pro/' "$SITIO/wp-content/debug.log" 2>/dev/null | sort | uniq -c | head -5
fin
