#!/bin/bash
# Contadores del firewall: que no llenen los inodos (v2.18.1).
. "$(dirname "$0")/lib.sh"; servir
F="$(w eval 'OPRO_Firewall::count("9.9.9.9","req"); echo OPRO_Security::storage_dir();')fw"
case "$F" in *opro-private-*) ;; *) echo "::error::el sitio de prueba no responde"; exit 1 ;; esac
viejos() { find "$F" -name '*-????????????????????????????????.txt' | wc -l; }
fijos() { find "$F" -name '*.dat' | wc -l; }
sembrar() { w eval '$d=OPRO_Security::storage_dir()."fw/"; for($i=0;$i<3000;$i++) file_put_contents($d."req-".md5($i).".txt","1|1|0");'; }

echo "Los de versiones anteriores"
w eval "OPRO_Firewall::sweep();"
sembrar
ok "se ven en Espacio" "$(w eval 'echo OPRO_Space::items()["counters"][3];')" 3000
ok "se borran con el botón" "$(w eval 'wp_set_current_user(1); OPRO_Space::begin(); do{$r=OPRO_Space::clean("counters");}while(empty($r["done"])); echo "si";') $(viejos) $(ls "$F/index.php" | wc -l)" "si 0 1"
sembrar
ok "al actualizar se programa la limpieza" "$(w eval 'wp_clear_scheduled_hook("opro_fw_sweep"); update_option("opro_db_version","2.18.0"); opro_maybe_upgrade(); echo wp_next_scheduled("opro_fw_sweep")?"si":"no";')" si
w eval 'OPRO_Firewall::sweep_cron(); wp_clear_scheduled_hook("opro_fw_sweep");'
ok "y los borra" "$(viejos)" 0

echo "Los nuevos"; IP="41.$((RANDOM%250)).$((RANDOM%250)).1" # Otra en cada corrida.
w eval 'for($i=0;$i<3000;$i++) OPRO_Firewall::count("20.".($i>>8).".".($i&255).".7","req");'
ok "3000 visitantes no pasan de 64 archivos" "$([ "$(fijos)" -le 70 ] && [ "$(viejos)" = 0 ] && echo si)" si
ok "cada uno con su cuenta" "$(w eval 'if(time()%60>50) sleep(12); for($i=0;$i<5;$i++) $a=OPRO_Firewall::count("30.1.1.1","req"); $b=OPRO_Firewall::count("30.1.2.1","req"); echo "$a $b";')" "5 1"
for i in 1 2 3 4 5 6 7 8; do w eval 'for($i=0;$i<50;$i++) OPRO_Firewall::count("'"$IP"'","hit",36000);' & P="$P $!"; done; wait $P
ok "no pierde pedidos simultáneos" "$(w eval 'echo OPRO_Firewall::count("'"$IP"'","hit",36000);')" 401
w eval 'foreach(glob(OPRO_Security::storage_dir()."fw/c-req-*.dat") as $f) file_put_contents($f,str_repeat(md5("x")."|1|1|0\n",500)); for($i=0;$i<3000;$i++) OPRO_Firewall::count("20.".($i>>8).".".($i&255).".7","req");'
ok "los vencidos salen solos" "$(grep -l "|1|1|0" "$F"/c-req-*.dat | wc -l)" 0
w eval 'update_option("opro_fw",array("rate"=>1,"limit"=>5)+OPRO_Firewall::config());'
ok "el sitio sigue andando con el límite activo" "$(cod $B/)" 200
w eval 'delete_option("opro_fw");'
ok "ningún aviso del plugin en el registro" "$(grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' "$SITIO/wp-content/debug.log" 2>/dev/null | grep 'optimizador-pro' | grep -v '_load_textdomain_just_in_time' | grep -vc 'prueba-red' )" 0
fin
