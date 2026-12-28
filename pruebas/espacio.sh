#!/bin/bash
# Espacio en el hosting: medir, liberar y qué pasa con el disco lleno (v2.17).
. "$(dirname "$0")/lib.sh"; servir
C="$SITIO/wp-content"; U="$C/uploads"; R=""; [ "$(id -u)" = 0 ] || R=sudo
PV="$(w eval 'echo OPRO_Security::storage_dir();')"; BK="$(w eval 'echo OPRO_Backup::dir();')"
case "$PV$BK" in *opro-private-*) ;; *) echo "::error::el sitio de prueba no responde"; exit 1 ;; esac
w eval 'wp_clear_scheduled_hook("opro_space_step"); OPRO_Backup::cancel(); foreach(OPRO_Backup::all() as $b) OPRO_Backup::delete($b["id"]); delete_option("opro_remote_job"); delete_option("opro_safeup_live");'
rm -f "$BK"/*.gz "$BK"/*.zip "$BK"/*.txt # Restos de las pruebas anteriores.
medir() { w eval 'wp_set_current_user(1); OPRO_Space::start(); do{$r=OPRO_Space::step();}while(!is_wp_error($r)&&empty($r["done"]));'; }
borrar() { w eval 'wp_set_current_user(1); OPRO_Space::begin(); do{$r=OPRO_Space::clean("'"$1"'");}while(!is_wp_error($r)&&empty($r["done"])); echo is_wp_error($r)?"no":"si";'; }

echo "Medir"
mkdir -p "$C/cache/otro/a" "$C/litespeed/css" "$C/upgrade/viejo" /tmp/ajeno; echo importante > /tmp/ajeno/no-borrar.txt
for i in 1 2 3; do echo x > "$C/cache/otro/a/$i.html"; done; echo x > "$C/litespeed/css/a.css"; echo x > "$C/upgrade/viejo/z.php"; touch -d '3 hours ago' "$C/upgrade"
mkdir -p "$C/cache/opro"; [ -f "$C/cache/opro/config.php" ] || echo '<?php' > "$C/cache/opro/config.php"
ln -sfn /tmp/ajeno "$C/cache/otro/enlace"
echo err > "$SITIO/error_log"; echo x > "$U/foto.jpg.avif"; echo x > "$U/foto-150x150.jpg"
dd if=/dev/zero of="$SITIO/copia-vieja.zip" bs=1M count=21 status=none; dd if=/dev/zero of="$U/video.mp4" bs=1M count=21 status=none; dd if=/dev/zero of="$C/plugins/optimizador-pro/datos.zip" bs=1M count=21 status=none
medir
ok "cuenta los mismos archivos que el sistema" "$(w eval 'echo OPRO_Space::last()["files"];')" "$(find "$(w eval 'echo OPRO_Space::account_root();')" \! -path '*/opro-private-*/lugar-*' | wc -l)"
ok "y el mismo tamaño" "$(w eval 'echo OPRO_Space::last()["bytes"];')" "$(find "$(w eval 'echo OPRO_Space::account_root();')" -type f -printf '%s\n' | awk '{s+=$1} END {printf "%d", s}')"
ok "abre la pestaña" "$(w eval 'wp_set_current_user(1); ob_start(); OPRO_Admin_Space::render(); $h=ob_get_clean(); echo substr_count($h,"copia-vieja.zip")>0?1:0, substr_count($h,"data-id=\"file:")>=1?1:0;')" 11

echo "Liberar"
echo basura > "$BK/20200101-000000-abc-archivos-003.zip"; touch -d '3 hours ago' "$BK/20200101-000000-abc-archivos-003.zip"
w eval 'wp_set_current_user(1); for($i=0;$i<2;$i++){OPRO_Backup::start("db"); do{$r=OPRO_Backup::step();}while(!is_wp_error($r)&&empty($r["finished"])); sleep(1);}'
ok "libera lo seguro" "$(borrar safe)" si
ok "se fueron caché, restos, registros y pedazos" "$(ls -d "$C/cache/otro" "$C/litespeed/css" "$C/upgrade/viejo" "$SITIO/error_log" "$BK"/20200101* 2>/dev/null | wc -l)" 0
ok "quedaron la configuración de la caché y las copias buenas" "$(ls "$C/cache/opro/config.php" "$BK"/*-base.sql.gz | wc -l)" 3
ok "no sigue enlaces" "$(cat /tmp/ajeno/no-borrar.txt)" importante
ok "el sitio sigue andando" "$(cod $B/)" 200
ok "un paquete suelto se puede borrar" "$(borrar file:$(w eval 'echo substr(ABSPATH,strlen(OPRO_Space::account_root()));')copia-vieja.zip) $(ls "$SITIO/copia-vieja.zip" 2>/dev/null | wc -l)" "si 0"
PF="$(w eval 'echo substr(ABSPATH,strlen(OPRO_Space::account_root()));')"
ok "un video, un archivo de un plugin o algo de afuera, no" "$(borrar file:${PF}wp-content/uploads/video.mp4)$(borrar file:${PF}wp-content/plugins/optimizador-pro/datos.zip)$(borrar file:${PF}../../etc/passwd)$(borrar file:${PF}wp-config.php)" nononono
ok "una imagen de la biblioteca, tampoco" "$(ls "$U/video.mp4" "$C/plugins/optimizador-pro/datos.zip" "$U/foto-150x150.jpg" | wc -l)" 3
w eval 'wp_set_current_user(1); OPRO_Backup::start("db"); do{$r=OPRO_Backup::step();}while(!is_wp_error($r)&&empty($r["finished"]));'
borrar old >/dev/null
ok "copias viejas: deja las dos últimas de la base" "$(w eval 'echo count(OPRO_Backup::all());')" 2
ok "sin permiso, nada" "$(curl -s -d 'action=opro_assist&op=sp_clean&id=safe' $B/wp-admin/admin-ajax.php | grep -c 'success.:true')" 0
rm -f "$U/video.mp4" "$C/plugins/optimizador-pro/datos.zip" "$U/foto.jpg.avif" "$U/foto-150x150.jpg"; rm -rf /tmp/ajeno

echo "Límites y aviso"
mkdir -p "$C/mu-plugins"; cat > "$C/mu-plugins/correo.php" <<'P'
<?php add_filter('pre_wp_mail',function($n,$a){ file_put_contents(WP_CONTENT_DIR.'/correo.txt',$a['subject']."\n",FILE_APPEND); return true; },10,2);
P
rm -f "$C/correo.txt"
w eval 'OPRO_Space::save(array("gb"=>"0,001","inodes"=>"400.000")); $c=OPRO_Space::config(); $l=OPRO_Space::last(); $l["time"]=1; update_option("opro_space_last",$l); OPRO_Space::daily(); do{OPRO_Space::cron();}while(get_option("opro_space_job"));'
ok "avisa por correo al acercarse al límite" "$(grep -c 'se está llenando' "$C/correo.txt")" 1
ok "entiende 400.000" "$(w eval 'echo OPRO_Space::config()["inodes"];')" 400000
rm -f "$C/mu-plugins/correo.php" "$C/correo.txt"; w eval 'delete_option("opro_space"); delete_transient("opro_space_told");'

echo "Disco lleno de verdad"
w eval 'foreach(OPRO_Backup::all() as $b) OPRO_Backup::delete($b["id"]);'
dd if=/dev/urandom of="$U/relleno.bin" bs=1M count=90 status=none
$R mount -t tmpfs -o size=75m,mode=777 tmpfs "$PV"
ok "una copia completa que no entra da error" "$(w eval 'wp_set_current_user(1); $r=OPRO_Backup::start("full"); if(!is_wp_error($r)){do{$r=OPRO_Backup::step();}while(!is_wp_error($r)&&empty($r["finished"]));} echo is_wp_error($r)?"error":"bien";')" error
ok "no queda anotada como buena ni deja pedazos" "$(w eval 'echo count(OPRO_Backup::all());') $(ls "$PV/backups" | grep -cE 'zip|gz|list')" "0 0"
dd if=/dev/zero of="$PV/lleno" bs=1M count=74 status=none 2>/dev/null
ok "sin lugar, no se empieza una copia" "$(w eval 'wp_set_current_user(1); echo is_wp_error(OPRO_Backup::start("db"))?"no":"si";')" no
ok "ni una actualización" "$(w eval '$r=apply_filters("upgrader_pre_download",false,"http://x/x.zip",null); echo is_wp_error($r)?"no":"si";')" no
ok "y la prueba de lugar no deja restos" "$(ls "$PV" | grep -c lugar-)" 0
rm -f "$PV/lleno"
ok "con lugar, sí" "$(w eval 'echo true===OPRO_Space::room(20)?"si":"no";')" si
$R umount "$PV"; rm -f "$U/relleno.bin"
echo "Errores de PHP"
ok "ningún aviso del plugin en el registro" "$(grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' "$C/debug.log" 2>/dev/null | grep 'optimizador-pro' | grep -v '_load_textdomain_just_in_time' | grep -vc 'prueba-red' )" 0
fin
