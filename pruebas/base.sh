#!/bin/bash
# Limpieza de la base de datos (v2.18).
. "$(dirname "$0")/lib.sh"; servir
w eval 'OPRO_Backup::cancel(); foreach(OPRO_Backup::all() as $b) OPRO_Backup::delete($b["id"]); foreach(array("opro_db","opro_db_job","opro_db_last","opro_db_auto","opro_db_err") as $o) delete_option($o); wp_clear_scheduled_hook("opro_db_step");'
limpiar() { w eval 'wp_set_current_user(1); OPRO_DB::scan(); $r=OPRO_DB::start("'"$1"'"); while(!is_wp_error($r)&&empty($r["done"])) $r=OPRO_DB::step(); echo is_wp_error($r)?"nada":"si";'; }
cuantos() { w eval 'OPRO_DB::scan(); echo (int)OPRO_DB::last()["n"]["'"$1"'"];'; }
w eval '
global $wpdb; wp_set_current_user(1);
$v=gmdate("Y-m-d H:i:s",time()-60*86400);
$p=wp_insert_post(array("post_title"=>"Con historia","post_status"=>"publish","post_content"=>"actual"));
for($i=1;$i<=9;$i++) $wpdb->insert($wpdb->posts,array("post_type"=>"revision","post_status"=>"inherit","post_parent"=>$p,"post_name"=>"$p-revision-v1","post_content"=>"r$i","post_date"=>gmdate("Y-m-d H:i:s",time()-(70-$i)*86400),"post_modified_gmt"=>gmdate("Y-m-d H:i:s",time()-(70-$i)*86400)));
$wpdb->insert($wpdb->posts,array("post_type"=>"revision","post_status"=>"inherit","post_parent"=>999999,"post_name"=>"x","post_modified_gmt"=>$v));
$n=wp_insert_post(array("post_title"=>"Nueva","post_status"=>"publish")); for($i=0;$i<8;$i++) $wpdb->insert($wpdb->posts,array("post_type"=>"revision","post_status"=>"inherit","post_parent"=>$n,"post_name"=>"$n-revision-v1","post_modified_gmt"=>gmdate("Y-m-d H:i:s",time()-$i*3600)));
$wpdb->insert($wpdb->posts,array("post_type"=>"post","post_status"=>"auto-draft","post_title"=>"viejo","post_date"=>$v,"post_modified_gmt"=>$v));
$wpdb->insert($wpdb->posts,array("post_type"=>"post","post_status"=>"auto-draft","post_title"=>"recien","post_date"=>current_time("mysql"),"post_modified_gmt"=>gmdate("Y-m-d H:i:s")));
$t=wp_insert_post(array("post_title"=>"Tirada","post_status"=>"publish")); update_post_meta($t,"suyo",1); wp_trash_post($t);
$wpdb->insert($wpdb->posts,array("post_type"=>"shop_order","post_status"=>"trash","post_title"=>"pedido","post_date"=>$v));
$c=wp_insert_comment(array("comment_post_ID"=>$p,"comment_content"=>"spam","comment_approved"=>"spam")); add_comment_meta($c,"k","v");
wp_insert_comment(array("comment_post_ID"=>$p,"comment_content"=>"bueno","comment_approved"=>1));
wp_insert_comment(array("comment_post_ID"=>$p,"comment_type"=>"pingback","comment_approved"=>1));
$wpdb->insert($wpdb->postmeta,array("post_id"=>888888,"meta_key"=>"huerfano","meta_value"=>"x")); $wpdb->insert($wpdb->usermeta,array("user_id"=>777777,"meta_key"=>"huerfano","meta_value"=>"x")); $wpdb->insert($wpdb->commentmeta,array("comment_id"=>666666,"meta_key"=>"huerfano","meta_value"=>"x"));
update_post_meta($p,"_oembed_abc","<iframe>"); update_post_meta($p,"importante","si");
$wpdb->insert($wpdb->options,array("option_name"=>"_transient_viejo","option_value"=>"x","autoload"=>"no")); $wpdb->insert($wpdb->options,array("option_name"=>"_transient_timeout_viejo","option_value"=>time()-99,"autoload"=>"no")); set_transient("vivo","si",3600);
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}vieja"); $wpdb->query("CREATE TABLE {$wpdb->prefix}vieja (id INT) ENGINE=MyISAM");
update_option("prueba_id",$p); update_option("prueba_n",$n);'
revs() { w eval 'global $wpdb; echo implode(",",$wpdb->get_col("SELECT '"$2"' FROM $wpdb->posts WHERE post_type=\"revision\" AND post_parent=".(int)get_option("'"$1"'")." ORDER BY post_modified_gmt DESC"));'; }
echo "Limpiar lo seguro"
ok "cuenta las revisiones que sobran" "$(w eval 'OPRO_DB::scan(); echo OPRO_DB::last()["n"]["revisions"]>=5?"si":"no";')" si
ok "revisar no borra nada" "$(w eval 'echo count(OPRO_Backup::all());') $(revs prueba_id post_content)" "0 r9,r8,r7,r6,r5,r4,r3,r2,r1"
ok "limpia" "$(limpiar safe)" si
ok "antes guardó una copia de la base" "$(w eval 'echo count(OPRO_Backup::all());')" 1
ok "quedan las 5 últimas revisiones" "$(revs prueba_id post_content)" "r9,r8,r7,r6,r5"
ok "y todas las de esta semana" "$(revs prueba_n 1)" "1,1,1,1,1,1,1,1"
ok "borradores: el viejo se va y el de recién queda" "$(w eval 'global $wpdb; echo implode(",",$wpdb->get_col("SELECT DISTINCT post_title FROM $wpdb->posts WHERE post_status=\"auto-draft\" AND post_title IN (\"viejo\",\"recien\")"));')" recien
ok "no quedan huérfanos, spam, vistas previas ni vencidos" "$(w eval '$n=OPRO_DB::scan()["n"]; echo $n["postmeta"],$n["usermeta"],$n["cmeta"],$n["spam"],$n["oembed"],$n["revisions"],$n["drafts"];')" 0000000
ok "lo que sirve sigue" "$(w eval '$p=get_option("prueba_id"); echo get_post($p)->post_content, get_post_meta($p,"importante",true), get_transient("vivo"), count(get_comments(array("post_id"=>$p,"search"=>"bueno"))), user_can(1,"manage_options")?1:0;')" actualsisi11
ok "la papelera y los pingbacks no entran en lo seguro" "$(w eval '$n=OPRO_DB::scan()["n"]; echo $n["trash"]>0&&$n["pings"]>0?"si":"no";')" si
echo "Lo que se pregunta"
ok "vacía la papelera" "$(limpiar trash) $(cuantos trash)" "si 0"
ok "pero no los pedidos" "$(w eval 'global $wpdb; echo $wpdb->get_var("SELECT COUNT(*)>0 FROM $wpdb->posts WHERE post_type=\"shop_order\" AND post_status=\"trash\" AND post_title=\"pedido\"");')" 1
ok "borra pingbacks y no comentarios" "$(limpiar pings) $(cuantos pings) $(w eval 'echo count(get_comments(array("post_id"=>get_option("prueba_id"),"search"=>"bueno")));')" "si 0 1"
ok "datos temporales" "$(limpiar transient) $(w eval 'echo get_transient("vivo")?"queda":"no";')" "si no"
ok "una clave inventada no hace nada" "$(limpiar 'optimize:wp_users')" nada
echo "Tablas"
ok "pasa las MyISAM a InnoDB" "$(limpiar innodb) $(w eval 'global $wpdb; echo $wpdb->get_var("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\"{$wpdb->prefix}vieja\"");')" "si InnoDB"
w eval 'global $wpdb; $wpdb->query("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}hueca (id INT AUTO_INCREMENT PRIMARY KEY, t LONGTEXT) ENGINE=InnoDB"); for($i=0;$i<120;$i++) $wpdb->insert($wpdb->prefix."hueca",array("t"=>str_repeat(md5($i),3000))); $wpdb->query("DELETE FROM {$wpdb->prefix}hueca WHERE id > 5"); sleep(3); $wpdb->query("ANALYZE TABLE {$wpdb->prefix}hueca");'
estado() { w eval 'OPRO_DB::scan(); foreach(OPRO_DB::last()["tables"] as $t) if(strpos($t["name"],"hueca")) echo OPRO_DB::loose($t)?"suelta":"justa";'; }
ok "compacta las que tienen lugar vacío" "$(estado) $(limpiar optimize) $(estado) $(w eval 'global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}hueca");')" "suelta si justa 5"
echo "Automática y seguridad"
w eval 'foreach(OPRO_Backup::all() as $b) OPRO_Backup::delete($b["id"]); wp_insert_comment(array("comment_post_ID"=>1,"comment_content"=>"s","comment_approved"=>"spam"));'
ok "si no se puede copiar, no se limpia" "$(w eval 'wp_set_current_user(1); OPRO_DB::scan(); add_filter("pre_option_opro_backup_job",function(){return array("id"=>"x","touched"=>time(),"files"=>array());}); echo is_wp_error(OPRO_DB::start("spam"))?"no":"si";') $(cuantos spam)" "no 1"
expuesta() { w eval 'OPRO_Security::set_state(array("exposed"=>'"$1"',"exposed_checked"=>time()));'; }
expuesta true
ok "la automática que no puede copiar avisa y reintenta" "$(w eval 'OPRO_DB::save(array("keep"=>5,"copy"=>1,"auto"=>"week")); OPRO_DB::daily(); echo get_option("opro_db_job")?"si":"no", get_option("opro_db_auto")?"si":"no"; ob_start(); OPRO_Admin_DB::render(); echo substr_count(ob_get_clean(),"no se hizo");') $(cuantos spam)" "nono1 1"
expuesta false
w eval 'OPRO_DB::save(array("keep"=>5,"copy"=>1,"auto"=>"week")); OPRO_DB::daily(); $i=0; do{OPRO_DB::cron();}while(get_option("opro_db_job")&&++$i<200);'
ok "la semanal corre sola y con copia" "$(cuantos spam) $(w eval 'echo count(OPRO_Backup::all());')" "0 1"
ok "y no repite al otro día" "$(w eval 'OPRO_DB::daily(); echo get_option("opro_db_job")?"si":"no";')" no
ok "sin permiso, nada" "$(curl -s -d 'action=opro_assist&op=db_start&id=safe' $B/wp-admin/admin-ajax.php | grep -c 'success.:true')" 0
ok "abre la pestaña" "$(w eval 'wp_set_current_user(1); ob_start(); OPRO_Admin_DB::render(); echo substr_count(ob_get_clean(),"id=\"opro-db-tables\"");')" 1
ok "el sitio sigue andando" "$(cod $B/)" 200
w eval 'wp_clear_scheduled_hook("opro_db_step"); foreach(array("opro_db","opro_db_auto","prueba_id","prueba_n") as $o) delete_option($o);'
echo "Errores de PHP"
ok "ningún aviso del plugin en el registro" "$(grep -E 'PHP (Warning|Notice|Deprecated|Fatal)|WordPress database error' "$SITIO/wp-content/debug.log" 2>/dev/null | grep -iE 'optimizador-pro|OPRO_DB' | grep -v '_load_textdomain_just_in_time' | grep -vc 'prueba-red' )" 0
fin
