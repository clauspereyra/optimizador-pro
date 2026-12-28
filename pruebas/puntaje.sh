#!/bin/bash
# Qué frena el puntaje: informes de Google (Lighthouse 13) convertidos en causas (v2.19).
. "$(dirname "$0")/lib.sh"; servir
[ "$(w eval 'echo OPRO_VERSION;')" ] || { echo "::error::el sitio de prueba no responde"; exit 1; }
M="$SITIO/wp-content/mu-plugins/falso-google.php"
cat > "$M" <<P
<?php add_filter('pre_http_request',function(\$p,\$a,\$u){ if(false===strpos(\$u,'runPagespeed'))return \$p; \$n=get_option('opro_informe','elementor'); if('cupo'===\$n) return array('response'=>array('code'=>429,'message'=>''),'headers'=>array(),'cookies'=>array(),'body'=>'{"error":{"message":"Quota"}}'); \$j='roto'===\$n?'{"audits":"x","categories":[]}':file_get_contents('$AQUI/datos/'.\$n.'.json'); return array('response'=>array('code'=>200,'message'=>''),'headers'=>array(),'cookies'=>array(),'body'=>'{"lighthouseResult":'.\$j.'}'); },10,3);
P
medir() { w eval 'wp_set_current_user(1); update_option("opro_informe","'"$1"'"); $r=OPRO_PageSpeed::run("'"${2:-mobile}"'","'"$3"'"); echo is_wp_error($r)?$r->get_error_message():$r["scores"]["performance"];'; }
ver() { w eval 'wp_set_current_user(1); $_GET["pagina"]="'"$1"'"; $r=OPRO_Why::results(OPRO_Why::page("'"$1"'")); ob_start(); foreach($r as $x) OPRO_Why::card($x,"Celular",true); echo ob_get_clean();'; }
tiene() { [ "$(echo "$H" | grep -c -- "$1")" -gt 0 ] && echo si || echo no; }
w eval 'delete_option("opro_psi"); delete_option("opro_psi_pages"); $a=OPRO_Settings::all(); foreach(array("lcp_auto","async_css","defer_js","delay_third") as $k) $a["opt"][$k]=false; OPRO_Settings::save($a);'

echo "Sitio con Elementor (números de un caso real)"
ok "lee el informe" "$(medir elementor)" 67
H="$(ver)"
ok "dice cuánto falta" "$(tiene 'Faltan 23 puntos')" si
ok "empieza por lo que más pesa" "$(echo "$H" | grep -o 'principal (LCP)\|completa de a poco (SI)\|verse algo (FCP)' | tr '\n' ' ')" "principal (LCP) completa de a poco (SI) verse algo (FCP) "
ok "descubre el fondo que se pide tarde" "$(tiene 'descubre tarde la imagen principal (55%')$(tiene 'fondo puesto por CSS')$(tiene 'elementor-element-3f8e143')" sisisi
ok "nombra a los culpables" "$(tiene 'pro-elements')$(tiene 'Externo: unpkg.com')$(tiene 'CDM_LOGO_WEB_v02.gif')$(tiene 'Video_Banner_web_v01.mp4')$(tiene '71 elementos con animación')" sisisisisi
ok "ofrece activar lo que no tiene riesgo" "$(echo "$H" | grep -c 'data-fix="lcp_auto"')$(echo "$H" | grep -c 'data-fix="async_css"')" 10
ok "guarda pocos datos" "$(w eval 'echo strlen(serialize(get_option("opro_psi")))<15000?"si":"no";')" si
ok "Analytics doble" "$(w eval '$c=OPRO_Why::causes(OPRO_PageSpeed::saved()["mobile"]["why"]); echo implode(",",array_column(array_merge(...array_column($c["total-blocking-time"],2)),0));' | grep -c 'G-R35SNVX1M7')" 1
ok "y el que más frena va primero" "$(echo "$H" | grep -o 'unpkg.com</span><span class="opro-muted">780 ms' | wc -l)" 1
ok "avisa el Analytics doble aunque TBT esté en verde" "$(tiene 'Google se carga dos veces (G-R35SNVX1M7)')" si
echo "Informe completo de Lighthouse 13"
ok "mide otra página sin pisar el inicio" "$(medir mobile mobile "$B/lenta/") $(w eval 'echo OPRO_PageSpeed::saved()["mobile"]["scores"]["performance"];')" "53 67"
H="$(ver "$B/lenta/")"
ok "señala el plugin que traba y el que frena" "$(tiene 'lento.js')$(tiene 'lento.css')$(tiene 'fondo.jpg')" sisisi
ok "elemento principal" "$(w eval 'echo OPRO_Why::results("'"$B/lenta/"'")["mobile"]["lcp_el"];' | grep -c '<img')" 1
ok "en computadora" "$([ "$(medir desktop desktop "$B/lenta/")" -gt 0 ] && echo si)" si
ok "compara con la anterior" "$(medir mobile mobile "$B/lenta/" >/dev/null; H="$(ver "$B/lenta/")"; tiene 'anterior dio 53')" si
echo "Casos feos"
ok "sin cupo explica la clave" "$(medir cupo | grep -c 'clave de API gratuita')" 1
ok "un informe raro no rompe" "$(medir roto >/dev/null; ver | grep -c 'Medí de nuevo')" 1
ok "una medición vieja tampoco" "$(w eval '$s=get_option("opro_psi"); unset($s["mobile"]["why"]); update_option("opro_psi",$s);'; ver | grep -c 'Medí de nuevo')" 1
ok "no mide otros dominios" "$(w eval 'echo OPRO_Why::page("https://otro.com/x")===home_url("/")?"si":"no";')" si
w eval 'foreach(array("opro_psi","opro_psi_pages","opro_informe") as $o) delete_option($o);'; rm -f "$M"
ok "ningún aviso del plugin en el registro" "$(grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' "$SITIO/wp-content/debug.log" 2>/dev/null | grep 'optimizador-pro' | grep -v '_load_textdomain_just_in_time' | grep -vc 'prueba-red' )" 0
fin
