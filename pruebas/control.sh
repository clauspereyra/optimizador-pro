#!/bin/bash
# Control de actualizaciones, pantalla de ingreso e ingreso con Google (v2.16).
. "$(dirname "$0")/lib.sh"; servir
MU="$SITIO/wp-content/mu-plugins"; UP="$SITIO/wp-content/uploads"; mkdir -p "$MU" "$UP"; A="$B/wp-admin/admin.php?page=optimizador-pro"
w eval 'update_option("opro_login",array()); update_option("opro_updates",array()); delete_option("opro_updates"); delete_option("opro_access"); update_option("opro_safeup",array()); update_user_meta(1,"opro_expert","1");'
rm -f /tmp/cj; curl -s -o /dev/null -c /tmp/cj -b 'wordpress_test_cookie=WP+Cookie+check' -d 'log=admin&pwd=admin123x&testcookie=1' $B/wp-login.php
pag() { curl -s -b /tmp/cj "$A&tab=$1"; }
NONCE="$(pag ajustes | grep -oE 'var OPRO = \{[^;]*' | grep -oE '"nonce":"[a-z0-9]+"' | cut -d'"' -f4)"
aj() { curl -s -b /tmp/cj -d "action=opro_assist&nonce=$NONCE" "$@" $B/wp-admin/admin-ajax.php; }
bien() { grep -oE '"success":(true|false)' | cut -d: -f2; }

echo "Pestaña Seguridad con hallazgos"
w eval 'OPRO_Security::put("scan-results",array("time"=>time(),"done"=>1,"finished"=>true,"findings"=>array(array("sev"=>"critico","path"=>"x.php","size"=>1,"mtime"=>1,"reasons"=>array("shell"),"snippet"=>"FRAGMENTO_MALO eval(base64_decode($_POST[1]))"))));'
ok "el fragmento no viaja como texto" "$(pag seguridad | grep -c FRAGMENTO_MALO)" 0
ok "pero la pantalla lo trae" "$(pag seguridad | grep -oE 'data-html="[^"]+"' | cut -d'"' -f2 | base64 -d | grep -c 'FRAGMENTO_MALO')" 1
for t in ingreso actualizaciones; do ok "abre $t" "$(pag $t | grep -c 'opro-hero')" 1; done

echo "Reglas de actualización"
P=optimizador-pro/optimizador-pro.php; H=akismet/akismet.php; mkdir -p "$SITIO/wp-content/plugins/akismet"
[ -f "$SITIO/wp-content/plugins/$H" ] || printf '<?php\n/* Plugin Name: Akismet de prueba\n Version: 1.0 */\n' > "$SITIO/wp-content/plugins/$H"
auto() { w eval 'echo var_export(apply_filters("auto_update_plugin",'"$2"',(object)array("plugin"=>"'"$1"'")),true);'; }
ok "sin elegir nada, WordPress decide" "$(auto $H true) $(auto $H false)" "true false"
aj -d 'op=cu_save&plugins=off&themes=off&core=minor&lang=off&hour=5&wait=4&day1=1&day2=1' >/dev/null
ok "todo a mano" "$(auto $H true)" false
ok "guarda hora, días y espera" "$(w eval '$c=OPRO_Updates::config(); echo $c["hour"],implode("",$c["days"]),OPRO_Safeup::config()["wait"];')" 5124
ok "WordPress: solo mantenimiento" "$(w eval 'echo (int)apply_filters("allow_minor_auto_core_updates",false),(int)apply_filters("allow_major_auto_core_updates",true),(int)apply_filters("auto_update_translation",true);')" 100
aj --data-urlencode "it[plugin:$H]=on" -d 'op=cu_items' >/dev/null
ok "una excepción automática la hace la red, no WordPress" "$(w eval 'echo OPRO_Updates::rule("plugin:'$H'"), (int)OPRO_Safeup::config()["auto"];') $(auto $H true)" "on1 false"
ofrece() { w eval '$t=(object)array("last_checked"=>time(),"checked"=>array(),"response"=>array("'$H'"=>(object)array("slug"=>"akismet","plugin"=>"'$H'","new_version"=>"99.0","package"=>"http://x/x.zip"))); set_site_transient("update_plugins",$t); update_option("opro_safeup_seen",array("plugin:'$H'@99.0"=>array("since"=>1,"bad"=>0)));'; }
ofrece; ok "le toca esta noche" "$(w eval 'echo count(OPRO_Safeup::due());')" 1
aj --data-urlencode "it[plugin:$H]=freeze" -d 'op=cu_items' >/dev/null; ofrece
ok "congelado: WordPress no lo ofrece" "$(w eval 'echo count((array)get_site_transient("update_plugins")->response), count(OPRO_Safeup::due());')" 00
ok "congelado: no entra en Actualizar todo" "$(w eval 'wp_set_current_user(1); $r=OPRO_Safeup::start(""); $j=get_option("opro_safeup_job"); echo is_array($j)&&in_array("plugin:'$H'",$j["q"],true)?"entra":"no entra"; delete_option("opro_safeup_job"); delete_option("opro_backup_job");')" "no entra"
ok "pero el panel lo muestra" "$(pag actualizaciones | grep -c '99.0')" 1
ok "hora y días" "$(w eval 'update_option("timezone_string","UTC"); $l=strtotime("2027-01-04 01:00 UTC"); echo gmdate("D H:i",OPRO_Safeup::next_time($l)), " ", OPRO_Safeup::next_time($l+3*86400);')" "Mon 05:40 0"
aj --data-urlencode "it[plugin:$H]=" -d 'op=cu_items' >/dev/null
ok "volver a la general" "$(w eval 'echo count(OPRO_Updates::config()["items"]), (int)OPRO_Safeup::config()["auto"];')" 00
ok "sin permiso no se cambia nada" "$(curl -s -d 'action=opro_assist&op=cu_save&plugins=on' $B/wp-admin/admin-ajax.php | grep -c success.:true)" 0

echo "Quién bloquea"
cat > "$MU/bloqueo-hosting.php" <<'P'
<?php
function hosting_sin_versiones() { return (object) array( 'last_checked' => time(), 'response' => array(), 'version_checked' => $GLOBALS['wp_version'] ); }
add_filter( 'pre_site_transient_update_plugins', 'hosting_sin_versiones' );
add_filter( 'pre_site_transient_update_core', 'hosting_sin_versiones' );
add_action( 'init', function () { remove_action( 'wp_update_plugins', 'wp_update_plugins' ); remove_action( 'load-update-core.php', 'wp_update_plugins' ); } );
P
ofrece
ok "nombra al culpable" "$(pag actualizaciones | grep -c 'mu-plugins/bloqueo-hosting.php')" 1
ok "y avisa que no se busca" "$(pag actualizaciones | grep -c 'WordPress no busca versiones nuevas')" 1
ok "WordPress no ve nada" "$(w eval 'echo count((array)get_site_transient("update_plugins")->response);')" 0
aj -d 'op=cu_force&force=1' >/dev/null
ok "ignorando el bloqueo, aparece" "$(w eval 'echo count((array)get_site_transient("update_plugins")->response), has_action("wp_update_plugins","wp_update_plugins")?1:0;')" 11
aj -d 'op=cu_force&force=' >/dev/null; rm "$MU/bloqueo-hosting.php"
cp "$SITIO/wp-config.php" /tmp/wpc.php
sed -i "s/^<?php/<?php\ndefine( 'DISALLOW_FILE_MODS', true ); \/\/ del hosting/" "$SITIO/wp-config.php"; sleep 1
ok "con DISALLOW_FILE_MODS la pestaña sigue estando" "$(pag actualizaciones | grep -c 'data-const="DISALLOW_FILE_MODS"')" 1
ok "contraseña equivocada: no" "$(aj -d 'op=cu_unlock&id=DISALLOW_FILE_MODS&pwd=mala' | bien) $(grep -c '^define.*DISALLOW_FILE_MODS' "$SITIO/wp-config.php")" "false 1"
ok "contraseña correcta: destraba" "$(aj -d 'op=cu_unlock&id=DISALLOW_FILE_MODS&pwd=admin123x' | bien) $(grep -c '^define.*DISALLOW_FILE_MODS' "$SITIO/wp-config.php") $(w eval 'echo defined("DISALLOW_FILE_MODS")?1:0;')" "true 0 0"
ok "solo las constantes previstas" "$(aj -d 'op=cu_unlock&id=DB_NAME&pwd=admin123x' | bien)" false
aj -d 'op=cu_lock&id=DISALLOW_FILE_MODS' >/dev/null
ok "volver a bloquear lo deja idéntico" "$(grep -c "^define( 'DISALLOW_FILE_MODS', true ); // del hosting$" "$SITIO/wp-config.php")" 1
cp /tmp/wpc.php "$SITIO/wp-config.php"; sleep 1
w eval 'update_option("opro_login_locked",array()); delete_option("opro_updates"); update_option("opro_safeup",array());'

echo "Diseño del ingreso"
aj -d 'op=ac_design&design=1&layout=left&bg=%23112233&card=%23101010&accent=%23ffcc00&logo_w=200&radius=8&hide_back=1' --data-urlencode 'title=Hola <b>equipo</b>' --data-urlencode 'logo=https://x.test/l.png' --data-urlencode 'bg_img=javascript:alert(1)' --data-urlencode 'css=</style><script>alert(1)</script>a{}' >/dev/null
L="$(curl -s $B/wp-login.php)"
ok "se aplica" "$(echo "$L" | grep -c 'opro-in-left')$(echo "$L" | grep -c 'x.test/l.png')$(echo "$L" | grep -c 'Hola equipo')" 111
ok "texto legible sobre fondo oscuro y botón claro" "$(echo "$L" | grep -oE 'in-card-ink:#[a-f0-9]+|in-accent-ink:#[a-f0-9]+' | tr '\n' ' ')" "in-card-ink:#ffffff in-accent-ink:#171c34 "
ok "no deja colar código" "$(echo "$L" | grep -cE 'javascript:alert|<script>alert')" 0
VN="$(pag ingreso | grep -oE 'name="_wpnonce" value="[a-z0-9]+"' | head -1 | cut -d'"' -f4)"
ok "vista previa sin guardar" "$(curl -s -b /tmp/cj -d "action=opro_login_preview&_wpnonce=$VN&layout=right&title=Otro" $B/wp-admin/admin-post.php | grep -c 'opro-in-right')$(curl -s $B/wp-login.php | grep -c 'opro-in-left')" 11
ok "vista previa solo con sesión" "$(curl -s -d "action=opro_login_preview&title=Otro" $B/wp-admin/admin-post.php | grep -c 'opro-in')" 0

echo "Ingreso con Google"
cat > "$MU/falso-google.php" <<'P'
<?php add_filter( 'pre_http_request', function ( $p, $a, $u ) {
	if ( 'https://oauth2.googleapis.com/token' !== $u ) { return $p; }
	list( $nonce, $sub, $mail, $hd, $aud ) = array_pad( explode( '|', $a['body']['code'] ), 5, '' );
	if ( 'secreto' !== $a['body']['client_secret'] ) { return array( 'response' => array( 'code' => 401, 'message' => '' ), 'body' => '{}', 'headers' => array(), 'cookies' => array() ); }
	$t = array( 'iss' => 'https://accounts.google.com', 'aud' => $aud ? $aud : $a['body']['client_id'], 'exp' => time() + 300, 'nonce' => $nonce, 'sub' => $sub, 'email' => $mail, 'email_verified' => true );
	if ( $hd ) { $t['hd'] = $hd; }
	return array( 'response' => array( 'code' => 200, 'message' => '' ), 'headers' => array(), 'cookies' => array(), 'body' => json_encode( array( 'id_token' => 'x.' . rtrim( strtr( base64_encode( json_encode( $t ) ), '+/', '-_' ), '=' ) . '.x' ) ) );
}, 10, 3 );
P
ok "no se enciende sin datos válidos" "$(aj -d 'op=ac_google&google=1&g_id=x&g_secret=y' | bien)" false
ok "se enciende" "$(aj -d 'op=ac_google&google=1&g_id=123-abc.apps.googleusercontent.com&g_secret=secreto' | bien) $(curl -s $B/wp-login.php | grep -c 'opro_google=ir')" "true 1"
ok "el secreto queda cifrado" "$(w option get opro_access --format=json | grep -c secreto)" 0
w eval 'wp_insert_user(array("user_login"=>"ana","user_pass"=>"zz9zz9zz9","user_email"=>"ana@gmail.com","role"=>"editor")); wp_insert_user(array("user_login"=>"beto","user_pass"=>"zz9zz9zz9","user_email"=>"beto@empresa.test","role"=>"editor"));'
# google SUB CORREO HD AUD [archivo de cookies]
google() { local J="${5:-/tmp/gj}"; [ -n "$5" ] || rm -f "$J"; local U; U="$(curl -s -o /dev/null -w '%{redirect_url}' -b "$J" -c "$J" "$B/?opro_google=${MODO:-ir}$EXTRA")"
  ST="$(echo "$U" | grep -oE 'state=[a-f0-9]+' | cut -d= -f2)"; NO="$(echo "$U" | grep -oE '[?&]nonce=[a-f0-9]+' | cut -d= -f2)"
  curl -s -o /dev/null -w '%{redirect_url}' -b "${ROBO:-$J}" -c "$J" -G --data-urlencode "opro_google=volver" --data-urlencode "state=$ST" --data-urlencode "code=${MALO:-$NO}|$1|$2|$3|$4" $B/; }
ok "quien tiene usuario entra" "$(google 111 ana@gmail.com '' '') $(cod -b /tmp/gj $B/wp-admin/edit.php)" "$B/wp-admin/ 200"
ok "quien no tiene usuario, no" "$(google 222 nadie@gmail.com '' '' | grep -oE 'opro_g=[a-z]+') $(w eval 'echo get_user_by("email","nadie@gmail.com")?1:0;')" "opro_g=nouser 0"
ok "otra cuenta de Google con el mismo correo, no" "$(google 999 ana@gmail.com '' '' | grep -oE 'opro_g=[a-z]+')" "opro_g=nouser"
ok "correo que Google no garantiza: pide vincular" "$(google 333 beto@empresa.test '' '' | grep -oE 'opro_g=[a-z]+')" "opro_g=link"
ok "con Google Workspace, entra" "$(google 333 beto@empresa.test empresa.test '')" "$B/wp-admin/"
ok "token hecho para otra aplicación" "$(google 111 ana@gmail.com '' otra | grep -oE 'opro_g=[a-z]+')" "opro_g=google"
ok "nonce cambiado" "$(MALO=abc google 111 ana@gmail.com '' '' | grep -oE 'opro_g=[a-z]+')" "opro_g=google"
ok "pedido iniciado en otro navegador" "$(ROBO=/dev/null google 111 ana@gmail.com '' '' | grep -oE 'opro_g=[a-z]+')" "opro_g=expired"
ok "la vuelta no se puede repetir" "$(google 111 ana@gmail.com '' '' >/dev/null; curl -s -o /dev/null -w '%{redirect_url}' -b /tmp/gj "$B/?opro_google=volver&state=$ST&code=x" | grep -oE 'opro_g=[a-z]+')" "opro_g=expired"
w eval '$u=get_user_by("login","ana")->ID; update_user_meta($u,"_opro_2fa_on",1); update_user_meta($u,"_opro_2fa_secret","JBSWY3DPEHPK3PXP");'
ok "con dos pasos, pide el código" "$(google 111 ana@gmail.com '' '' | grep -oE 'action=opro_2fa') $(cod -b /tmp/gj $B/wp-admin/edit.php)" "action=opro_2fa 302"
w eval '$u=get_user_by("login","ana")->ID; delete_user_meta($u,"_opro_2fa_on"); update_option("opro_login",array("slug"=>"acceso-equipo")+OPRO_Login::config());'
ok "con dirección propia también" "$(google 111 ana@gmail.com '' '')" "$B/wp-admin/"
w eval 'update_option("opro_login",array());'
cp /tmp/cj /tmp/cj2; EN="$(curl -s -b /tmp/cj $B/wp-admin/profile.php | grep -oE 'opro_google=vincular[^"]*' | grep -oE '_wpnonce=[a-z0-9]+' | cut -d= -f2)"
ok "vincular desde el perfil" "$(MODO=vincular EXTRA="&_wpnonce=$EN" google 777 otro@correo.test '' '' /tmp/cj2 | grep -oE 'opro_g=[a-z]+') $(google 777 otro@correo.test '' '')" "opro_g=ok $B/wp-admin/"
ok "vincular sin permiso del formulario, no" "$(MODO=vincular google 888 x@gmail.com '' '' /tmp/cj2 | grep -oE 'opro_g=[a-z]+')" "opro_g=expired"
rm -f "$MU/falso-google.php"
w eval 'delete_option("opro_access"); require_once ABSPATH."wp-admin/includes/user.php"; foreach(array("ana","beto") as $l) wp_delete_user(get_user_by("login",$l)->ID,1); delete_user_meta(1,"_opro_google_sub");'
echo "Errores de PHP"
ok "ningún aviso del plugin en el registro" "$(grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' "$SITIO/wp-content/debug.log" 2>/dev/null | grep 'optimizador-pro' | grep -v '_load_textdomain_just_in_time' | grep -vc 'prueba-red' )" 0
fin
