<?php
/**
 * Plugin Name: Aquarius Hotel
 * Description: Administrare hotel, camere, galerii și conținut Aquarius. Versiune de test separată de producție.
 * Version: 1.4.1
 * Update URI: false
 * Requires PHP: 8.3
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/admin-ui.php';
require_once __DIR__ . '/room-editor.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/catalog-seed.php';

function aq_types(): array { return ['aq_room_type'=>'Tipuri de camere','aq_physical_room'=>'Camere fizice','aq_equipment'=>'Dotări cameră','aq_service'=>'Servicii']; }
add_action('init', function () {
    foreach (aq_types() as $type=>$label) {
        register_post_type($type, ['labels'=>aq_admin_labels($type,$label), 'public'=>in_array($type,['aq_room_type','aq_physical_room'],true),'show_ui'=>true,'show_in_menu'=>'aquarius-hotel','show_in_rest'=>true,'supports'=>['title','editor','thumbnail','excerpt','page-attributes'],'rewrite'=>$type==='aq_room_type'?['slug'=>'camere','with_front'=>false]:false,'has_archive'=>false]);
    }
    add_rewrite_rule('^camere/([^/]+)/([0-9]+)/?$', 'index.php?aq_physical_room=$matches[2]', 'top');
});
register_activation_hook(__FILE__, function () { update_option('blog_public',0); update_option('aq_hotel_version','0.1.0'); update_option('aq_flush_rules',1); });
add_action('init',function(){if(get_option('aq_flush_rules')){flush_rewrite_rules(false);delete_option('aq_flush_rules');}},30);
add_filter('post_type_link',function($url,$post){if($post->post_type==='aq_physical_room'){$parent=get_post((int)get_post_meta($post->ID,'_aq_type_id',true));if($parent)return home_url('/camere/'.$parent->post_name.'/'.$post->post_name.'/');}return $url;},10,2);
add_action('template_redirect',function(){if(is_singular('aq_physical_room')){$p=get_queried_object();$parent=get_post((int)get_post_meta($p->ID,'_aq_type_id',true));if(!$parent||$parent->post_status!=='publish'){global $wp_query;$wp_query->set_404();status_header(404);nocache_headers();return;}if(trailingslashit(wp_parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH))!==trailingslashit(wp_parse_url(get_permalink($p),PHP_URL_PATH))){wp_safe_redirect(get_permalink($p),301);exit;}}});

function aq_fields(string $type): array {
    $common=['seo_title'=>'Titlu SEO','seo_description'=>'Descriere SEO'];
    if($type==='aq_room_type')return ['stable_id'=>'ID stabil Aquarius (permanent)','capacity'=>'Capacitate totală confirmată','max_adults'=>'Maximum adulți','max_children'=>'Maximum copii','area_m2'=>'Suprafață confirmată (m²)','amenities'=>'Dotări confirmate (câte una pe rând)','external_id'=>'ID extern 5starDesk (opțional)']+$common;
    if($type==='aq_physical_room')return ['number'=>'Număr cameră (unic)','type_id'=>'Categorie comercială','area_m2'=>'Suprafață confirmată (m²)','features'=>'Particularități confirmate (câte una pe rând)','external_id'=>'ID fizic 5starDesk (opțional)']+$common;
    return ['icon'=>'Identificator icon','kind'=>'Tip (equipment/service)','all_rooms'=>'Toate categoriile (1/0)','type_ids'=>'ID-uri WordPress categorii (separate prin virgulă)','included'=>'Inclus (1) / Extra (0)','price_cents'=>'Preț în bani (numai servicii extra)','unit'=>'Unitate: stay / night / person_night','show_label'=>'Afișează numele lângă icon (1/0)','enabled'=>'Activ (1/0)'];
}
add_action('add_meta_boxes',function(){foreach(aq_types() as $type=>$label){add_meta_box('aq-details','Configurare hotel','aq_meta_box',$type,'normal','high');if(in_array($type,['aq_room_type','aq_physical_room'],true))add_meta_box('aq-gallery','Galerie proprie — nu se amestecă între camere','aq_gallery_box',$type,'normal','default');}});
function aq_meta_box($post):void {
    if (in_array($post->post_type, ['aq_room_type', 'aq_physical_room'], true)) {
        aq_admin_room_form($post);
        return;
    }
    wp_nonce_field('aq_save_room','aq_nonce');
    echo '<p>Poți salva drafturi incomplete. Câmpurile comerciale neconfirmate se lasă goale. Fotografia principală se alege la Imagine reprezentativă.</p><table class="form-table">';
    foreach(aq_fields($post->post_type) as $key=>$label){$value=get_post_meta($post->ID,'_aq_'.$key,true);echo '<tr><th><label for="aq-'.$key.'">'.esc_html($label).'</label></th><td>';
        if($key==='type_id'){echo '<select id="aq-'.$key.'" name="aq['.$key.']"><option value="">Alege categoria</option>';foreach(get_posts(['post_type'=>'aq_room_type','post_status'=>['publish','draft','pending','private'],'numberposts'=>-1]) as $type)echo '<option value="'.esc_attr($type->ID).'" '.selected($value,$type->ID,false).'>'.esc_html($type->post_title).'</option>';echo '</select>';}
        elseif(in_array($key,['amenities','features'],true))echo '<textarea id="aq-'.$key.'" name="aq['.$key.']" rows="4" class="large-text">'.esc_textarea($value).'</textarea>';
        else echo '<input id="aq-'.$key.'" class="regular-text" name="aq['.$key.']" value="'.esc_attr($value).'" '.($key==='stable_id'&&$value?'readonly':'').'>';
        echo '</td></tr>';
    }
    if($post->post_type==='aq_physical_room')echo '<tr><th>SEO implicit</th><td>noindex, follow; exclusă din sitemap. Publicarea nu oferă confidențialitate.</td></tr>';
    echo '</table>';
    if($post->post_type==='aq_physical_room'&&$post->post_status==='publish')echo '<p><label>Link cameră <input readonly class="large-text" value="'.esc_url(get_permalink($post)).'" onclick="this.select()"></label></p>';
}
function aq_gallery_box($post):void {
    $rows=get_post_meta($post->ID,'_aq_gallery',true)?:[];
    echo '<p>Fotografiile private nu sunt afișate în galerie, dar fișierele din biblioteca media WordPress au URL public. Nu încărca documente confidențiale. Imaginea reprezentativă este publică.</p><div id="aq-gallery-rows">';
    foreach($rows as $i=>$row)aq_gallery_row($i,$row);
    echo '</div><button type="button" class="button" id="aq-add-photo">Adaugă fotografii</button><template id="aq-photo-template">';aq_gallery_row('__INDEX__',[]);echo '</template>';
}
function aq_gallery_row($i,$r,$editor=false):void {
    $name = 'aq_gallery[' . $i . ']';
    echo '<div class="aq-photo"><div class="aq-photo-preview">';
    if (!empty($r['id'])) echo wp_get_attachment_image($r['id'], $editor ? 'medium' : 'thumbnail');
    else echo '<span class="dashicons dashicons-format-image" aria-hidden="true"></span>';
    echo '</div><div class="aq-photo-fields"><input type="hidden" name="' . esc_attr($name . '[id]') . '" value="' . esc_attr($r['id'] ?? '') . '">';
    if ($editor) echo '<details class="aq-photo-details"><summary>Text alternativ și descriere</summary>';
    echo '<label>Text alternativ <span>(obligatoriu pentru afișare)</span><input name="' . esc_attr($name . '[alt]') . '" value="' . esc_attr($r['alt'] ?? '') . '"></label><label>Descriere afișată sub fotografie<input name="' . esc_attr($name . '[caption]') . '" value="' . esc_attr($r['caption'] ?? '') . '"></label>';
    if ($editor) echo '</details>';
    echo '<label class="aq-photo-visibility"><input type="checkbox" name="' . esc_attr($name . '[public]') . '" value="1" ' . checked(!empty($r['public']), true, false) . '> Afișează în galeria publică</label>';
    if ($editor) echo '<button type="button" class="button aq-set-cover">Alege ca principală</button>';
    echo '</div><div class="aq-photo-actions"><span class="dashicons dashicons-move" aria-hidden="true"></span><button type="button" class="button aq-photo-up" aria-label="Mută fotografia în sus">Sus</button><button type="button" class="button aq-photo-down" aria-label="Mută fotografia în jos">Jos</button><button type="button" class="button aq-remove-photo">Elimină</button></div></div>';
}
add_action('admin_enqueue_scripts',function(){ $screen=get_current_screen();if(!$screen||$screen->base!=='post'||!array_key_exists($screen->post_type,aq_types()))return;wp_enqueue_media();wp_enqueue_script('jquery-ui-sortable');wp_enqueue_script('aq-admin',plugins_url('admin.js',__FILE__),['jquery','jquery-ui-sortable'],filemtime(__DIR__.'/admin.js'),true); });
function aq_save_error(string $message):void {set_transient('aq_error_'.get_current_user_id(),$message,60);}
add_action('admin_notices',function(){$m=get_transient('aq_error_'.get_current_user_id());if($m){delete_transient('aq_error_'.get_current_user_id());echo '<div class="notice notice-error"><p>'.esc_html($m).'</p></div>';}});
add_action('save_post',function($id,$post){
    if (($GLOBALS['aq_editor_context']['id'] ?? 0) === $id) return;
    if(!array_key_exists($post->post_type,aq_types())||wp_is_post_revision($id)||wp_is_post_autosave($id)||!current_user_can('edit_post',$id)||!isset($_POST['aq_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['aq_nonce'])),'aq_save_room'))return;
    $data=isset($_POST['aq'])&&is_array($_POST['aq'])?wp_unslash($_POST['aq']):[];$clean=[];$error='';
    foreach(aq_fields($post->post_type) as $key=>$label){$value=$data[$key]??'';if(!is_scalar($value)){$error='Valoare invalidă.';break;}$value=in_array($key,['amenities','features'],true)?sanitize_textarea_field($value):sanitize_text_field($value);
        if(in_array($key,['capacity','max_adults','max_children','type_id','price_cents'],true)&&$value!==''&&!ctype_digit($value))$error='Număr întreg invalid: '.$label;
        if($key==='area_m2'&&$value!==''&&(!is_numeric($value)||(float)$value<=0))$error='Suprafață invalidă.';
        $clean[$key]=$value;
    }
    if($post->post_type==='aq_room_type'){
        $stable=$clean['stable_id']??'';$old=get_post_meta($id,'_aq_stable_id',true);
        if(($stable!==''&&!preg_match('/^aq-room-0[1-6]$/D',$stable))||($old&&$stable!==$old))$error='ID stabil invalid sau modificat.';
        if($stable&&get_posts(['post_type'=>'aq_room_type','post_status'=>'any','post__not_in'=>[$id],'meta_key'=>'_aq_stable_id','meta_value'=>$stable,'fields'=>'ids','numberposts'=>1]))$error='ID stabil deja utilizat.';
        if($post->post_status==='publish'&&!$stable)$error='Completează ID-ul stabil înainte de publicare.';
    }
    if($post->post_type==='aq_physical_room'){
        $number=$clean['number']??'';$type=get_post((int)($clean['type_id']??0));
        if($number!==''&&!preg_match('/^[0-9]{1,6}$/D',$number))$error='Număr de cameră invalid.';
        if($number&&get_posts(['post_type'=>'aq_physical_room','post_status'=>'any','post__not_in'=>[$id],'meta_key'=>'_aq_number','meta_value'=>$number,'fields'=>'ids','numberposts'=>1]))$error='Numărul camerei este deja utilizat.';
        if(($clean['type_id']??'')!==''&&(!$type||$type->post_type!=='aq_room_type'))$error='Categoria selectată nu este validă.';
        if($post->post_status==='publish'&&(!$number||!$type))$error='Completează numărul și categoria înainte de publicare.';
    }
    $rows=[];foreach(is_array($_POST['aq_gallery']??null)?wp_unslash($_POST['aq_gallery']):[] as $row){if(!is_array($row))continue;$attachment=get_post(absint($row['id']??0));if(!$attachment||$attachment->post_type!=='attachment'||!wp_attachment_is_image($attachment->ID)||!current_user_can('edit_post',$attachment->ID)){$error='Fotografie invalidă.';break;}$alt=sanitize_text_field($row['alt']??'');if(!empty($row['public'])&&$alt===''){$error='Fotografia publică necesită text alternativ.';break;}$rows[]=['id'=>$attachment->ID,'alt'=>$alt,'caption'=>sanitize_text_field($row['caption']??''),'public'=>!empty($row['public'])];}
    if($error){aq_save_error($error);if($post->post_status==='publish'){global $wpdb;$wpdb->update($wpdb->posts,['post_status'=>'draft'],['ID'=>$id]);clean_post_cache($id);}return;}
    foreach($clean as $key=>$value)update_post_meta($id,'_aq_'.$key,$value);
    if(isset($_POST['aq_gallery'])||in_array($post->post_type,['aq_room_type','aq_physical_room'],true))update_post_meta($id,'_aq_gallery',$rows);
    if($post->post_type==='aq_physical_room'&&!empty($clean['number'])&&$post->post_name!==$clean['number'])wp_update_post(['ID'=>$id,'post_name'=>$clean['number']]);
},10,2);

add_action('admin_menu',function(){add_menu_page('Aquarius Hotel','Aquarius Hotel','manage_options','aquarius-hotel','aq_dashboard','dashicons-building',25);add_submenu_page('aquarius-hotel','Informații hotel','Informații hotel','manage_options','aq-hotel-info','aq_info_page');add_submenu_page('aquarius-hotel','Prețuri și reguli','Prețuri și reguli','manage_options','aquarius-pricing','aq_pricing_page');add_submenu_page('aquarius-hotel','Import inițial','Import inițial','manage_options','aquarius-import','aq_import_page');});
function aq_dashboard():void {echo '<div class="wrap"><h1>Aquarius Hotel — test WordPress</h1><p>Website și conținut administrabil fără rebuild. Modulele Astro și Laravel originale sunt păstrate separat.</p><p><strong>Rezervarea online, plata și conturile Laravel nu sunt portate încă. Nu trimitem rezervări în PMS din această versiune.</strong></p><p>Camerele au galerii independente. Blogul folosește Articole și Categorii WordPress. Pentru automatizări n8n se pot folosi endpoint-urile native și parole de aplicație prin HTTPS, cu utilizator cu drepturi minime.</p></div>';}
function aq_setting_fields():array{return ['name'=>'Numele hotelului','phone'=>'Telefon','email'=>'Email public','address'=>'Adresa hotelului','locality'=>'Localitate','region'=>'Regiune','country'=>'Cod țară','postal_code'=>'Cod poștal','facebook'=>'Facebook HTTPS','instagram'=>'Instagram HTTPS','tiktok'=>'TikTok HTTPS','youtube'=>'YouTube HTTPS','company_name'=>'Societate','company_tax_id'=>'CUI','company_registration_number'=>'Registrul Comerțului','company_registered_office'=>'Sediu social','company_vat_registered'=>'TVA: yes / no / gol pentru neconfirmat'];}
function aq_settings_page():void {
    if(!current_user_can('manage_options'))return;
    $s=get_option('aq_general',[]);
    if(isset($_POST['aq_settings_nonce'])&&check_admin_referer('aq_settings','aq_settings_nonce')){$candidate=[];$error='';foreach(aq_setting_fields() as $key=>$label){$v=sanitize_text_field(wp_unslash($_POST['settings'][$key]??''));if($key==='email'&&$v&&!is_email($v))$error='Email invalid.';if(in_array($key,['facebook','instagram','tiktok','youtube'],true)&&$v&&(!wp_http_validate_url($v)||wp_parse_url($v,PHP_URL_SCHEME)!=='https'))$error='Link social invalid.';if($key==='company_vat_registered'&&!in_array($v,['','yes','no'],true))$error='Statut TVA invalid.';$candidate[$key]=$v;}if(!$error){update_option('aq_general',$candidate);$s=$candidate;echo '<div class="notice notice-success"><p>Salvat. Datele apar imediat în zonele conectate.</p></div>';}else echo '<div class="notice notice-error"><p>'.esc_html($error).'</p></div>';}
    echo '<div class="wrap"><h1>Setări generale și fiscale</h1><form method="post">';wp_nonce_field('aq_settings','aq_settings_nonce');echo '<table class="form-table">';foreach(aq_setting_fields() as $key=>$label)echo '<tr><th><label for="aq-'.$key.'">'.esc_html($label).'</label></th><td><input class="regular-text" id="aq-'.$key.'" name="settings['.$key.']" value="'.esc_attr($s[$key]??'').'"></td></tr>';echo '</table>';submit_button();echo '</form><p>Logo-ul și favicon-ul: Aspect → Personalizare → Identitatea site-ului.</p></div>';
}
function aq_pricing_page():void {
    if(!current_user_can('manage_options'))return;$p=get_option('aq_pricing',[]);
    $fields=['checkin_time'=>'Check-in după (HH:MM)','checkout_time'=>'Check-out până la (HH:MM)','resort_tax_cents'=>'Taxă stațiune (bani: 200 = 2 lei)','resort_tax_mode'=>'Taxă: person_night / person_stay / stay','resort_tax_children'=>'Taxă copii (1/0)','resort_tax_included'=>'Taxă deja inclusă (1/0)','loyalty_percent'=>'Reducere fidelitate (%)','single_mode'=>'Single: discount / fixed_price','single_percent'=>'Reducere single (%)','single_amount'=>'Preț fix single (lei)','deposit_mode'=>'Avans: first_night / percent / fixed / none','deposit_percent'=>'Avans (%)','deposit_amount'=>'Avans fix (lei)','cot_inventory'=>'Pătuțuri disponibile'];
    echo '<div class="wrap"><h1>Prețuri și reguli — configurație importată</h1><p>Vizualizare de verificare. Regulile nu sunt încă utilizate de un motor WordPress de ofertare. Nu activa rezervarea publică înainte de portarea și testarea acestuia.</p><table class="widefat striped">';foreach($fields as $key=>$label)echo '<tr><th>'.esc_html($label).'</th><td>'.esc_html(is_bool($p[$key]??null)?(int)$p[$key]:($p[$key]??'De completat')).'</td></tr>';echo '</table><h2>Reguli copii</h2><pre>'.esc_html(wp_json_encode($p['children']??[],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre></div>';
}
function aq_import_page():void {if(!current_user_can('manage_options'))return;echo '<div class="wrap"><h1>Import inițial Aquarius</h1><p>Adaugă numai conținut lipsă. Nu importă conturi, clienți, rezervări sau secrete. Nu suprascrie pagini deja editate.</p>';if(isset($_POST['aq_import_nonce'])&&check_admin_referer('aq_import','aq_import_nonce')){aq_import();echo '<div class="notice notice-success"><p>Import terminat.</p></div>';}echo '<form method="post">';wp_nonce_field('aq_import','aq_import_nonce');submit_button('Importă conținutul inițial');echo '</form></div>';}
function aq_import():void {
    if(!current_user_can('manage_options'))return;
    $data=json_decode(file_get_contents(__DIR__.'/data/hotel.json'),true);$pages=json_decode(file_get_contents(__DIR__.'/data/pages.json'),true);$types=[];
    foreach($data['types'] as $r){$found=get_posts(['post_type'=>'aq_room_type','post_status'=>'any','meta_key'=>'_aq_stable_id','meta_value'=>$r['id'],'fields'=>'ids','numberposts'=>1]);$id=$found[0]??wp_insert_post(['post_type'=>'aq_room_type','post_title'=>$r['name'],'post_name'=>$r['slug'],'post_status'=>'draft','post_content'=>$r['description']??'','post_excerpt'=>$r['short_description']??'','menu_order'=>$r['order']]);$types[$r['id']]=$id;if($found)continue;update_post_meta($id,'_aq_stable_id',$r['id']);foreach(['capacity','max_adults','max_children','area_m2','seo_title','seo_description'] as $k)update_post_meta($id,'_aq_'.$k,$r[$k]??'');update_post_meta($id,'_aq_amenities',implode("\n",$r['amenities']??[]));wp_update_post(['ID'=>$id,'post_status'=>'publish']);}
    foreach($data['rooms'] as $r){$found=get_posts(['post_type'=>'aq_physical_room','post_status'=>'any','meta_key'=>'_aq_number','meta_value'=>(string)$r['number'],'fields'=>'ids','numberposts'=>1]);if($found)continue;$id=wp_insert_post(['post_type'=>'aq_physical_room','post_title'=>'Camera '.$r['number'],'post_name'=>(string)$r['number'],'post_status'=>'draft','post_content'=>$r['description']??'']);update_post_meta($id,'_aq_type_id',$types[$r['type_id']]);update_post_meta($id,'_aq_number',(string)$r['number']);update_post_meta($id,'_aq_area_m2',$r['area_m2']??'');update_post_meta($id,'_aq_features',implode("\n",$r['features']??[]));}
    foreach($data['services'] as $r){$type=$r['kind']==='equipment'?'aq_equipment':'aq_service';$slug=sanitize_title($r['name']);if(get_page_by_path($slug,OBJECT,$type))continue;$id=wp_insert_post(['post_type'=>$type,'post_title'=>$r['name'],'post_name'=>$slug,'post_content'=>$r['description']??'','post_status'=>'publish']);foreach(['icon','included','price_cents','unit','enabled','all_rooms','show_label'] as $k)update_post_meta($id,'_aq_'.$k,$r[$k]??'');update_post_meta($id,'_aq_type_ids',implode(',',array_filter(array_map(fn($v)=>$types[$v]??null,$r['type_ids']??[]))));}
    foreach($pages as $r){$parts=explode('/',trim($r['path'],'/'));if($parts[0]==='camere'&&count($parts)>1)continue;if($parts[0]==='blog'&&count($parts)>1){$post_type='post';$slug=end($parts);}else{$post_type='page';$slug=$r['path']==='/'?'acasa':end($parts);}if(get_page_by_path($slug,OBJECT,$post_type))continue;$id=wp_insert_post(['post_type'=>$post_type,'post_name'=>$slug,'post_title'=>$r['title'],'post_status'=>'publish','post_content'=>$r['html']]);update_post_meta($id,'_aq_imported_layout',1);update_post_meta($id,'_aq_seo_description',$r['description']);if($r['path']==='/'){update_option('show_on_front','page');update_option('page_on_front',$id);}}
    if(get_option('aq_general',null)===null)update_option('aq_general',array_intersect_key($data['settings'],aq_setting_fields()));
    if(get_option('aq_pricing',null)===null)update_option('aq_pricing',$data['pricing']);
    foreach(['rezervare'=>'Rezervare','cont'=>'Cont client'] as $slug=>$title)if(!get_page_by_path($slug))wp_insert_post(['post_type'=>'page','post_name'=>$slug,'post_title'=>$title,'post_status'=>'publish','post_content'=>'<main id="continut" class="section"><div class="container"><h1>'.esc_html($title).'</h1><p>Funcția este în curs de migrare. Această versiune de test nu trimite rezervări și nu procesează plăți.</p><a class="button" href="'.esc_url(home_url('/contact/')).'">Contactează hotelul</a></div></main>']);
    $blog=get_page_by_path('blog');if($blog)update_option('page_for_posts',$blog->ID);
    if (get_option('aq_catalog_version') === '1') aq_catalog_migrate(true);
    aq_import_galleries();
    update_option('permalink_structure','/blog/%postname%/');flush_rewrite_rules(false);
}
function aq_hotel_legal():void {$s=get_option('aq_general',[]);echo '<div class="container aq-wp-legal">';$values=[];foreach(['company_name','company_tax_id','company_registration_number','company_registered_office'] as $k)if(!empty($s[$k]))$values[]=esc_html($s[$k]);echo implode(' · ',$values);echo '</div>';}
// Privacy defaults for physical rooms, independently of global staging protection.
add_filter('wp_robots',function($robots){if(is_singular('aq_physical_room')){$robots['noindex']=true;unset($robots['index']);if(get_option('blog_public'))$robots['follow']=true;}return $robots;});
add_filter('wp_sitemaps_post_types',function($types){unset($types['aq_physical_room']);return $types;});

function aq_import_galleries():void {
    if(!current_user_can('manage_options'))return;
    require_once ABSPATH.'wp-admin/includes/image.php';
    $map=json_decode(file_get_contents(__DIR__.'/data/galleries.json'),true);
    foreach($map as $stable=>$items){$ids=get_posts(['post_type'=>'aq_room_type','post_status'=>'any','meta_key'=>'_aq_stable_id','meta_value'=>$stable,'fields'=>'ids','numberposts'=>1]);if(!$ids)continue;$id=$ids[0];if(get_post_meta($id,'_aq_gallery',true))continue;$rows=[];
        foreach($items as $item){$relative=ltrim($item['file'],'/');if(!str_starts_with($relative,'_astro/')||str_contains($relative,'..'))continue;$source=get_template_directory().'/assets/'.$relative;if(!is_file($source))continue;$upload=wp_upload_bits(basename($source),null,file_get_contents($source));if($upload['error'])continue;$attachment=wp_insert_attachment(['post_mime_type'=>wp_check_filetype($upload['file'])['type'],'post_title'=>html_entity_decode($item['alt']),'post_status'=>'inherit'],$upload['file'],$id);if(is_wp_error($attachment))continue;wp_update_attachment_metadata($attachment,wp_generate_attachment_metadata($attachment,$upload['file']));update_post_meta($attachment,'_wp_attachment_image_alt',html_entity_decode($item['alt']));$rows[]=['id'=>$attachment,'alt'=>html_entity_decode($item['alt']),'caption'=>'Fotografie din arhiva Aquarius','public'=>true];}
        update_post_meta($id,'_aq_gallery',$rows);if($rows)set_post_thumbnail($id,$rows[0]['id']);
    }
}
add_filter('wp_robots',function($robots){if(!defined('AQ_ALLOW_INDEXING')||!AQ_ALLOW_INDEXING){unset($robots['index'],$robots['follow']);$robots['noindex']=true;$robots['nofollow']=true;}return $robots;},100);
add_filter('wp_sitemaps_enabled',fn($enabled)=>defined('AQ_ALLOW_INDEXING')&&AQ_ALLOW_INDEXING&&$enabled);
add_filter('use_block_editor_for_post',function($use,$post){return get_post_meta($post->ID,'_aq_imported_layout',true)?false:$use;},10,2);
add_action('admin_notices',function(){if(get_current_screen()?->base==='post'&&get_post_meta(get_the_ID(),'_aq_imported_layout',true))echo '<div class="notice notice-info"><p>Pagină importată: păstrează structura HTML în fila Text pentru a menține designul.</p></div>';});

// Short-lived HTML cache for anonymous informational pages only. WordPress still boots.
function aq_cache_invalidate():void {update_option('aq_cache_revision',wp_generate_uuid4(),false);}
add_action('save_post','aq_cache_invalidate',100);
add_action('deleted_post','aq_cache_invalidate');
add_action('updated_option',function($option){if(in_array($option,['aq_general','aq_pricing','show_on_front','page_on_front','blogname','permalink_structure'],true)||str_starts_with($option,'theme_mods_'))aq_cache_invalidate();});
add_action('template_redirect',function(){
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'||is_user_logged_in()||!empty($_GET)||!empty($_COOKIE)||is_404()||is_feed()||is_preview()||is_page(['rezervare','cont'])||!is_singular()&&!is_archive()&&!is_home())return;
    $key='aq_html_'.hash('sha256',home_url($_SERVER['REQUEST_URI']).'|'.get_option('aq_cache_revision','initial'));
    $cached=get_transient($key);
    if(is_string($cached)&&$cached!==''){header('X-Aquarius-Cache: HIT');header('Content-Type: text/html; charset='.get_bloginfo('charset'));echo $cached;exit;}
    header('X-Aquarius-Cache: MISS');ob_start(function($html)use($key){if(http_response_code()===200&&str_contains($html,'</html>')&&!str_contains($html,'Fatal error'))set_transient($key,$html,300);return $html;});
},99);

// Enforce publication constraints for REST, XML-RPC and programmatic saves too.
add_filter('wp_insert_post_data',function($data,$postarr){
    $kind=$data['post_type']??'';if(($data['post_status']??'')!=='publish'||!in_array($kind,['aq_room_type','aq_physical_room'],true))return $data;
    $id=(int)($postarr['ID']??0);$input=[];
    if (($GLOBALS['aq_editor_context']['id'] ?? 0) === $id) $input = $GLOBALS['aq_editor_context']['fields'];
    elseif(isset($_POST['aq_nonce'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['aq_nonce'])),'aq_save_room')&&is_array($_POST['aq']??null))$input=wp_unslash($_POST['aq']);
    $key=$kind==='aq_room_type'?'stable_id':'number';$value=$input[$key]??get_post_meta($id,'_aq_'.$key,true);$valid=is_scalar($value)&&preg_match($kind==='aq_room_type'?'/^aq-room-0[1-6]$/D':'/^[0-9]{1,6}$/D',(string)$value);
    if($valid&&get_posts(['post_type'=>$kind,'post_status'=>'any','post__not_in'=>$id?[$id]:[],'meta_key'=>'_aq_'.$key,'meta_value'=>$value,'fields'=>'ids','numberposts'=>1]))$valid=false;
    if($kind==='aq_physical_room'){$parent=get_post((int)($input['type_id']??get_post_meta($id,'_aq_type_id',true)));$valid=$valid&&$parent&&$parent->post_type==='aq_room_type';}
    if(!$valid){$data['post_status']='draft';aq_save_error('Publicarea necesită identificator unic valid și, pentru camere fizice, categoria asociată. Draftul a fost păstrat.');}
    return $data;
},10,2);
