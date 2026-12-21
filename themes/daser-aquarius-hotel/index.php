<?php defined('ABSPATH') || exit; get_header();
if(is_singular(['aq_room_type','aq_physical_room'])){aq_theme_room();}
elseif(is_page('contact')){echo '<main id="continut" class="section"><div class="container"><h1>Contact</h1></div>';aq_theme_contact();echo '</main>';}
elseif(is_page('camere')){echo '<main id="continut" class="section cream"><div class="container"><h1>Camere</h1>'.aq_theme_room_cards().'</div></main>';}
elseif(is_page('blog')||is_home()||is_archive()){echo '<main id="continut" class="section"><div class="container"><h1>Blog Aquarius</h1>'; $query=is_page('blog')?new WP_Query(['post_type'=>'post','post_status'=>'publish','paged'=>max(1,get_query_var('paged'))]):$wp_query;while($query->have_posts()){$query->the_post();echo '<article><h2><a href="'.esc_url(get_permalink()).'">'.esc_html(get_the_title()).'</a></h2>';the_post_thumbnail('medium',['loading'=>'lazy']);the_excerpt();echo '</article>';}echo paginate_links(['total'=>$query->max_num_pages]);wp_reset_postdata();echo '</div></main>';}
elseif(have_posts()){while(have_posts()){the_post();if(get_post_meta(get_the_ID(),'_aq_imported_layout',true)){echo aq_theme_html(get_the_content());}else{echo '<main id="continut" class="section"><article class="container aq-wp-editor"><h1>'.esc_html(get_the_title()).'</h1>';the_post_thumbnail('large');the_content();echo '</article></main>';}if(is_page('politici'))aq_theme_contact();}}
else {echo '<main id="continut" class="section"><div class="container"><h1>Pagina nu a fost găsită</h1><a href="'.esc_url(home_url('/')).'">Acasă</a></div></main>';}
get_footer();
