<?php
defined('ABSPATH') || exit;
add_action('after_setup_theme',function(){add_theme_support('title-tag');add_theme_support('post-thumbnails');add_theme_support('custom-logo');add_theme_support('html5',['search-form','gallery','caption','style','script']);});
add_action('wp_enqueue_scripts',function(){if(is_front_page()){wp_register_style('aquarius-home',false,[],filemtime(__DIR__.'/home.css'));wp_enqueue_style('aquarius-home');wp_add_inline_style('aquarius-home',str_replace('assets/',trailingslashit(get_theme_file_uri('assets')),file_get_contents(__DIR__.'/home.css')));}else{wp_enqueue_style('aquarius',get_stylesheet_uri(),[],filemtime(__DIR__.'/style.css'));}wp_enqueue_script('aquarius-ui',get_theme_file_uri('ui.js'),[],filemtime(__DIR__.'/ui.js'),true);});
remove_action('wp_head','wp_generator');remove_action('wp_head','print_emoji_detection_script',7);remove_action('wp_print_styles','print_emoji_styles');
add_action('wp_enqueue_scripts', static function (): void {
    wp_enqueue_style('aquarius-footer', get_theme_file_uri('footer.css'), [], filemtime(__DIR__ . '/footer.css'));
});
function aq_theme_html(string $html):string {
    foreach(['_astro','images','icons'] as $dir)$html=str_replace('/'.$dir.'/',get_theme_file_uri('assets/'.$dir.'/'),$html);
    $html=preg_replace_callback('/\b(href|action)="\/(?!\/)([^"]*)"/',fn($m)=>$m[1].'="'.esc_url(home_url('/'.$m[2])).'"',$html);
    if (current_user_can('manage_options') && function_exists('aq_booking_url')) {
        $html = str_replace('href="' . esc_url(home_url('/#rezervare-engine')) . '"', 'href="' . esc_url(aq_booking_url()) . '"', $html);
    }
    // Booking is intentionally not wired to the old Laravel client or localhost.
    $html=preg_replace_callback('/<div class="aq-booking"[^>]*>[\s\S]*?<\/form>\s*<\/div>/', static fn() => aq_theme_booking_entry(), $html);
    $html=aq_theme_replace_booking($html);
    $s=get_option('aq_general',[]);
    $logo=(int)get_theme_mod('custom_logo');
    if($logo)$html=preg_replace('/(<a class="brand"[^>]*>)[\s\S]*?<\/a>/', '$1'.wp_get_attachment_image($logo,'full',false,['alt'=>$s['name']??get_bloginfo('name')]).'</a>',$html);
    if(!empty($s['name']))$html=str_replace('Aquarius Boutique Hotel',esc_html($s['name']),$html);
    if(is_front_page())$html=preg_replace('/(<section\b[^>]*id="camere"[^>]*>)[\s\S]*?<\/section>/', '$1<div class="container"><span class="eyebrow">Cazare</span><h2>Camerele noastre</h2>'.aq_theme_room_cards().'</div></section>',$html);
    return $html;
}
function aq_theme_room_cards():string {
    $html='<div class="room-grid">';
    foreach(get_posts(['post_type'=>'aq_room_type','post_status'=>'publish','numberposts'=>6,'orderby'=>'menu_order','order'=>'ASC']) as $r){$image=get_the_post_thumbnail($r,'large',['loading'=>'lazy','sizes'=>'(max-width: 600px) calc(100vw - 48px), (max-width: 900px) calc((100vw - 72px) / 2), 400px']);if(!$image){$gallery=get_post_meta($r->ID,'_aq_gallery',true)?:[];foreach($gallery as $row)if(!empty($row['public'])){$image=wp_get_attachment_image($row['id'],'large',false,['alt'=>$row['alt'],'loading'=>'lazy']);break;}}$html.='<article class="room-card"><a href="'.esc_url(get_permalink($r)).'">'.$image.'<h3>'.esc_html($r->post_title).'</h3></a><p>'.esc_html($r->post_excerpt).'</p><a class="text-link" href="'.esc_url(get_permalink($r)).'">Vezi camera</a></article>';}
    return $html.'</div>';
}
function aq_theme_room():void {
    $p=get_post();$physical=$p->post_type==='aq_physical_room';$type=$physical?get_post((int)get_post_meta($p->ID,'_aq_type_id',true)):$p;
    echo '<main id="continut" class="section cream"><div class="container"><nav aria-label="Breadcrumb"><a href="'.esc_url(home_url('/')).'">Acasă</a> / <a href="'.esc_url(home_url('/camere/')).'">Camere</a></nav><h1>'.esc_html(get_the_title()).'</h1>';
    if($physical&&$type)echo '<p><a href="'.esc_url(get_permalink($type)).'">'.esc_html($type->post_title).'</a></p>';
    $gallery=get_post_meta($p->ID,'_aq_gallery',true)?:[];
    if(has_post_thumbnail())the_post_thumbnail('large',['fetchpriority'=>'high']);
    echo '<div class="aq-wp-gallery">';foreach($gallery as $row)if(!empty($row['public']))echo '<figure>'.wp_get_attachment_image($row['id'],'large',false,['alt'=>$row['alt'],'loading'=>'lazy']).(!empty($row['caption'])?'<figcaption>'.esc_html($row['caption']).'</figcaption>':'').'</figure>';echo '</div>';
    echo '<div class="aq-wp-editor">'.wpautop(wp_kses_post($p->post_content)).'</div>';
    if($type){$facts=[];foreach(['max_adults'=>'Max. adulți','max_children'=>'Max. copii','capacity'=>'Capacitate totală'] as $k=>$label){$v=get_post_meta($type->ID,'_aq_'.$k,true);if($v!==''&&$v!==null)$facts[]=$label.': '.$v;}if($facts)echo '<p>'.esc_html(implode(' · ',$facts)).'</p>';}
    $area=get_post_meta($p->ID,'_aq_area_m2',true);if($area!=='')echo '<p>Suprafață: '.esc_html($area).' m²</p>';
    if (function_exists('aq_catalog_room_html') && get_option('aq_catalog_version') === '1') { echo aq_catalog_room_html($p->ID); } else {
    $items=preg_split('/\R/',get_post_meta($p->ID,$physical?'_aq_features':'_aq_amenities',true));
    foreach(['equipment'=>'Dotări cameră','service'=>'Servicii incluse'] as $kind=>$label){$list=$kind==='equipment'?$items:[];foreach(get_posts(['post_type'=>$kind==='equipment'?'aq_equipment':'aq_service','post_status'=>'publish','numberposts'=>-1]) as $s){if(!get_post_meta($s->ID,'_aq_enabled',true)||($kind==='service'&&!get_post_meta($s->ID,'_aq_included',true)))continue;$ids=array_map('intval',explode(',',get_post_meta($s->ID,'_aq_type_ids',true)));if(get_post_meta($s->ID,'_aq_all_rooms',true)||in_array($type?->ID,$ids,true))$list[]=$s->post_title;}$list=array_filter(array_unique($list));if($list){echo '<h2>'.esc_html($label).'</h2><ul class="amenity-chips">';foreach($list as $item)echo '<li>'.esc_html($item).'</li>';echo '</ul>';}}
    }
    if(!$physical){$rooms=get_posts(['post_type'=>'aq_physical_room','post_status'=>'publish','meta_key'=>'_aq_type_id','meta_value'=>$p->ID,'numberposts'=>-1]);if($rooms){echo '<h2>Camere din această categorie</h2><ul>';foreach($rooms as $r)echo '<li><a href="'.esc_url(get_permalink($r)).'">'.esc_html($r->post_title).'</a></li>';echo '</ul>';}}
    echo '<p>' . aq_theme_booking_link('Rezervă') . '</p></div></main>';
}
function aq_theme_contact():void {
    $s=get_option('aq_general',[]);echo '<section class="section"><div class="container"><h2>Contact și operator</h2>';
    foreach(['name','address','locality','region','phone','email'] as $key)if(!empty($s[$key])){echo '<p>';if($key==='email')echo '<a href="mailto:'.esc_attr($s[$key]).'">'.esc_html($s[$key]).'</a>';elseif($key==='phone')echo '<a href="tel:'.esc_attr(preg_replace('/[^+0-9]/','',$s[$key])).'">'.esc_html($s[$key]).'</a>';else echo esc_html($s[$key]);echo '</p>';}
    if(function_exists('aq_hotel_legal'))aq_hotel_legal();echo '</div></section>';
}
add_action('wp_head',function(){if(is_singular()){$description=get_post_meta(get_queried_object_id(),'_aq_seo_description',true);if($description)echo '<meta name="description" content="'.esc_attr($description).'">';}});

function aq_theme_booking_link(string $label): string {
    $available = current_user_can('manage_options') && function_exists('aq_booking_url');
    $url = $available ? aq_booking_url() : home_url('/contact/');
    return '<a class="button" href="' . esc_url($url) . '">' . esc_html($available ? $label : 'Contact pentru rezervări') . '</a>';
}
add_action('template_redirect', static function (): void {
    if (is_preview() || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) return;
    $path = trim($GLOBALS['wp']->request ?? '', '/');
    if (!is_page('despre-hotel') && !in_array($path, ['despre-hotel', 'despre-noi'], true)) return;
    $contact = get_page_by_path('contact', OBJECT, ['page']);
    if (!$contact || $contact->post_status !== 'publish') return;
    wp_safe_redirect(get_permalink($contact), 301, 'Aquarius');
    exit;
}, 5);

add_filter('document_title_parts', static function (array $parts): array {
    if (is_page('contact')) $parts['title'] = 'Despre noi și contact';
    return $parts;
});
function aq_theme_booking_entry(): string {
    if (current_user_can('manage_options') && function_exists('aq_booking_search_form')) {
        ob_start();
        aq_booking_search_form([], true);
        return '<div id="rezervare-engine">' . ob_get_clean() . '</div>';
    }
    return '<div class="aq-wp-notice" id="rezervare-engine">' . aq_theme_booking_link('Verifică disponibilitatea') . '</div>';
}
function aq_theme_replace_booking(string $html):string {
    if(!preg_match('/<div\b[^>]*data-booking-bar[^>]*>/', $html,$found,PREG_OFFSET_CAPTURE))return $html;
    $start=$found[0][1];preg_match_all('/<\/?div\b[^>]*>/',substr($html,$start),$tags,PREG_OFFSET_CAPTURE);$depth=0;
    foreach($tags[0] as [$tag,$offset]){$depth+=str_starts_with($tag,'</')?-1:1;if($depth===0)return substr_replace($html,aq_theme_booking_entry(),$start,$offset+strlen($tag));}
    return $html;
}

add_action('wp_enqueue_scripts',function(){
    wp_enqueue_style('aq-mobile-booking', get_theme_file_uri('mobile-booking.css'), [], filemtime(__DIR__ . '/mobile-booking.css'));
    if (is_front_page() && current_user_can('manage_options') && function_exists('aq_booking_search_assets')) aq_booking_search_assets();
    // Block assets remain available on real block-editor content.
    if(is_front_page()||is_singular(['aq_room_type','aq_physical_room'])||(is_singular()&&get_post_meta(get_queried_object_id(),'_aq_imported_layout',true))){foreach(['wp-block-library','wp-block-library-theme','global-styles','classic-theme-styles'] as $handle)wp_dequeue_style($handle);}
},100);
add_action('wp_head',function(){
    if(!is_front_page())return;
    $hero=json_decode(file_get_contents(__DIR__.'/hero.json'),true);
    $asset=fn($value)=>str_replace('/_astro/',get_theme_file_uri('assets/_astro/'),$value);
    echo '<link rel="preload" as="image" type="image/avif" fetchpriority="high" href="'.esc_url($asset($hero['src'])).'" imagesrcset="'.esc_attr($asset($hero['srcset'])).'" imagesizes="100vw">';
    foreach(['inter-latin-400-normal','eb-garamond-latin-500-normal'] as $prefix){$files=glob(__DIR__.'/assets/_astro/'.$prefix.'.*.woff2');if($files)echo '<link rel="preload" as="font" type="font/woff2" crossorigin href="'.esc_url(get_theme_file_uri('assets/_astro/'.basename($files[0]))).'">';}
},1);
