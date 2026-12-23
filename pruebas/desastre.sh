#!/bin/bash
# Simulacro: se copia el sitio, se destruye (archivos y base) y se recupera solo con restaurar.php y la clave.
. "$(dirname "$0")/lib.sh"; servir
tablas() { for t in $(sql -N -e "SHOW TABLES FROM $DB_NAME"); do case $t in *_options|*sessions|*actionscheduler*) ;; *) echo "$t $(sql -N "$DB_NAME" -e "SELECT * FROM $t" | md5sum)";; esac; done; }
archivos() { (cd "$SITIO" && find wp-content -type f -not -path '*/opro-private-*' -not -path '*/cache/*' -not -path '*/upgrade*' -not -name '*.log' | sort | xargs -d '\n' md5sum | md5sum); }
rm -rf /tmp/opro-afuera /tmp/r.jar; mkdir -p /tmp/opro-afuera
cat > /tmp/copiar.php <<'P'
<?php
wp_set_current_user(1); $p=OPRO_Vault::new_pass(); $s=random_bytes(16); $k=OPRO_Vault::key($p,$s);
update_option("opro_remote",array("type"=>"github","repo"=>"a/b","pass"=>OPRO_Tracking::encrypt($p),"hash"=>password_hash(OPRO_Vault::tidy($p),PASSWORD_BCRYPT),"salt"=>bin2hex($s)));
$r=OPRO_Backup::start("full"); if(is_wp_error($r)) exit($r->get_error_message()); do{$r=OPRO_Backup::step();}while(!is_wp_error($r)&&empty($r["finished"])); if(is_wp_error($r)) exit($r->get_error_message());
$b=OPRO_Backup::all()[0]; $id=substr($b["id"],0,15)."-full-".substr($b["id"],16); $d="/tmp/opro-afuera/$id"; mkdir($d); $fs=array();
foreach($b["files"] as $f){ $x=OPRO_Backup::dir().$f; $n=max(1,(int)ceil(filesize($x)/OPRO_Vault::PIECE)); for($i=0;$i<$n;$i++) OPRO_Vault::seal($x,$i,"$d/$f.".str_pad($i+1,3,"0",STR_PAD_LEFT),$k,$s); $fs[]=array("name"=>$f,"size"=>filesize($x),"pieces"=>$n,"sha"=>hash_file("sha256",$x)); }
file_put_contents("$d/indice.json",OPRO_Vault::manifest(array("id"=>$id,"kind"=>"full","time"=>time(),"url"=>home_url("/"),"wp"=>get_bloginfo("version"),"files"=>$fs),$k,$s));
file_put_contents("/tmp/restaurar.php",OPRO_Remote::restorer()); file_put_contents("/tmp/clave",$p); file_put_contents("/tmp/copia-id",$id);
P
w eval-file /tmp/copiar.php
ok "la copia salió" "$(ls /tmp/opro-afuera/*/indice.json 2>/dev/null | wc -l | tr -d ' ')" 1
ok "el restaurador no lleva la clave" "$(grep -c "$(cat /tmp/clave)" /tmp/restaurar.php)" 0
V="$(w core version)"; tablas > /tmp/t1; A1="$(archivos)"
rm -rf /tmp/wz; mkdir -p /tmp/wz/wordpress; (cd "$SITIO" && cp -r wp-admin wp-includes *.php /tmp/wz/wordpress/ && rm /tmp/wz/wordpress/wp-config.php); (cd /tmp/wz && zip -qr wordpress.zip wordpress)
echo '<?php echo "HACKEADO";' > "$SITIO/index.php"; echo '<?php' > "$SITIO/wp-includes/puerta.php"; echo '<?php' > "$SITIO/x.php"; rm -rf "$SITIO/wp-content"
sql -e "DROP DATABASE $DB_NAME; CREATE DATABASE $DB_NAME"
cp /tmp/restaurar.php "$SITIO/"; mkdir "$SITIO/copias"; cp -r /tmp/opro-afuera/. "$SITIO/copias/"; cp /tmp/wz/wordpress.zip "$SITIO/copias/"
U="$B/restaurar.php"; C="curl -s -b /tmp/r.jar -c /tmp/r.jar"
ok "sin la clave no se entra" "$(curl -s -d 'do=step' $U | grep -c error)" 1
$C -o /dev/null --data-urlencode "pass=$(cat /tmp/clave)" -d do=login $U
$C -o /dev/null -d 'do=connect&type=carpeta' $U
$C -o /tmp/r.html --data-urlencode "DB_NAME=$DB_NAME" --data-urlencode "DB_USER=$DB_USER" --data-urlencode "DB_PASSWORD=$DB_PASS" --data-urlencode "DB_HOST=$DB_HOST" -d "do=begin&full=$(cat /tmp/copia-id)&ok=1&salts=1" $U
for i in $(seq 1 200); do R="$($C -d do=step $U)"; case "$R" in *'"error"'*|*'"fin":true'*) break;; esac; done
ok "termina" "$(echo "$R" | grep -c '"fin":true')" 1; [ -n "${R##*fin\":true*}" ] && echo "$R"
ok "archivos idénticos" "$(archivos)" "$A1"
tablas > /tmp/t2; ok "base idéntica" "$(diff /tmp/t1 /tmp/t2 | head -3)" ""
ok "el sitio responde" "$(cod $B/)" 200
ok "nada del ataque quedó activo" "$(ls "$SITIO/x.php" "$SITIO/wp-includes/puerta.php" 2>/dev/null | wc -l | tr -d ' ')" 0
ok "el restaurador se borró solo" "$(ls -d "$SITIO"/restaurar.php "$SITIO"/opro-restaurar-* 2>/dev/null | wc -l | tr -d ' ')" 0
fin
