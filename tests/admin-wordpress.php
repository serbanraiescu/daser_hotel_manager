<?php
// Requires a separate local WordPress demo. Reads existing rooms; never saves them.
$wpRoot = getenv('AQ_WORDPRESS_ROOT');
if (!$wpRoot || !is_file($wpRoot . '/wp-load.php')) throw new RuntimeException('Set AQ_WORDPRESS_ROOT to the isolated demo');
$repo = dirname(__DIR__);
require_once $wpRoot . '/wp-includes/plugin.php';
add_filter('option_active_plugins', static fn($plugins) => array_values(array_diff($plugins, ['aquarius-hotel/aquarius-hotel.php'])));
add_action('muplugins_loaded', static function () use ($repo) { require $repo . '/plugins/aquarius-hotel/aquarius-hotel.php'; });
require $wpRoot . '/wp-load.php';
if (DB_NAME !== 'aquarius_wordpress_demo') throw new RuntimeException('Unexpected database');
require_once $wpRoot . '/wp-admin/includes/class-wp-screen.php';
require_once $wpRoot . '/wp-admin/includes/screen.php';
$admins = get_users(['role' => 'administrator', 'number' => 1]);
wp_set_current_user($admins[0]->ID);
$count = 0;
function aq_ui_check($condition, $label): void {
    if (!$condition) throw new RuntimeException($label);
    $GLOBALS['count']++;
}
function aq_ui_capture($callback): string { ob_start(); $callback(); return ob_get_clean(); }
$types = get_posts(['post_type' => 'aq_room_type', 'post_status' => 'any', 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC']);
aq_ui_check(count($types) === 6, 'Six categories in isolated fixture');
set_current_screen('edit-aq_room_type');
aq_ui_check(aq_admin_room_screen(), 'Category screen recognized');
$columns = apply_filters('manage_aq_room_type_posts_columns', ['cb' => 'Select', 'title' => 'Title', 'date' => 'Date']);
aq_ui_check(isset($columns['aq_photo'], $columns['aq_capacity'], $columns['aq_units'], $columns['aq_gallery'], $columns['aq_status']), 'Useful category columns');
aq_ui_check(!isset($columns['date']), 'Date replaced');
$output = getenv('AQ_ADMIN_PREVIEW_DIR');
if ($output && !is_dir($output)) mkdir($output, 0777, true);
$rowsHtml = '';
foreach ($types as $type) {
    $before = get_post_meta($type->ID);
    $form = aq_ui_capture(static fn() => aq_meta_box($type));
    foreach (array_keys(aq_fields('aq_room_type')) as $key) aq_ui_check(str_contains($form, 'name="aq[' . $key . ']"'), 'Preserved category field: ' . $key);
    aq_ui_check(str_contains($form, 'name="aq_nonce"'), 'Save nonce preserved');
    aq_ui_check(str_contains($form, '<details class="aq-advanced">'), 'Advanced details collapsed');
    $rowsHtml .= '<tr>';
    foreach ($columns as $key => $label) {
        if ($key === 'cb') continue;
        $cell = $key === 'title' ? '<a href="#"><strong>' . esc_html($type->post_title) . '</strong></a>' : aq_ui_capture(static fn() => aq_admin_room_column($key, $type->ID));
        $rowsHtml .= '<td class="column-' . esc_attr($key) . '">' . $cell . '</td>';
    }
    $rowsHtml .= '</tr>';
    aq_ui_check(get_post_meta($type->ID) === $before, 'Rendering does not change metadata');
}
$rooms = get_posts(['post_type' => 'aq_physical_room', 'post_status' => 'any', 'numberposts' => -1]);
aq_ui_check(count($rooms) === 13, 'Physical inventory preserved');
foreach ($rooms as $room) {
    $form = aq_ui_capture(static fn() => aq_meta_box($room));
    foreach (array_keys(aq_fields('aq_physical_room')) as $key) aq_ui_check(str_contains($form, 'name="aq[' . $key . ']"'), 'Preserved physical field: ' . $key);
}
set_current_screen('dashboard');
aq_ui_check(!aq_admin_room_screen(), 'Styles do not affect unrelated screens');
$type = $types[0];
$gallery = get_post_meta($type->ID, '_aq_gallery', true);
$summary = aq_admin_gallery_summary($type->ID);
aq_ui_check($summary['total'] > 0 && $summary['public'] <= $summary['total'], 'Gallery uses existing attachments');
$photo = aq_ui_capture(static fn() => aq_gallery_row(0, $gallery[0]));
aq_ui_check(str_contains($photo, 'type="hidden" name="aq_gallery[0][id]"'), 'Gallery ID remains submitted');
aq_ui_check(str_contains($photo, 'aq-photo-up') && str_contains($photo, 'aq-photo-down'), 'Keyboard ordering controls');
$fixturePost = new WP_Post((object) ['ID' => 0, 'post_type' => 'aq_room_type', 'post_status' => 'draft']);
$emptyForm = aq_ui_capture(static fn() => aq_meta_box($fixturePost));
aq_ui_check(!str_contains($emptyForm, 'value="0"'), 'Unknown capacities are not defaulted to zero');
if ($output) {
    $css = '';
    foreach (['wp-admin/css/common.min.css', 'wp-admin/css/list-tables.min.css', 'wp-admin/css/forms.min.css', 'wp-includes/css/buttons.min.css'] as $file) $css .= file_get_contents($wpRoot . '/' . $file);
    $css .= file_get_contents($repo . '/plugins/aquarius-hotel/admin.css');
    $css .= '@font-face{font-family:dashicons;src:url(data:font/woff2;base64,' . base64_encode(file_get_contents($wpRoot . '/wp-includes/fonts/dashicons.woff2')) . ') format("woff2")}';
    $css .= 'body{margin:0;background:#f0f0f1;font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#1d2327}.preview{float:none!important;width:auto!important;padding:32px;max-width:1600px;margin:auto}.preview h1{font-size:25px}a{color:#2271b1}table{width:100%;border-collapse:collapse;background:white}th{text-align:left;padding:14px 10px;border-bottom:1px solid #c3c4c7}.column-title{min-width:140px}tr:nth-child(even){background:#f8f9fa}.aq-admin-intro{margin-right:0}.postbox{background:#fff;border:1px solid #c3c4c7;padding:20px;margin-top:20px}.postbox h2{margin-top:0}.aq-admin-thumb img{max-width:100%}@media(max-width:782px){.preview{padding:16px}.list-scroll{overflow:auto}.list-scroll table{min-width:800px}}';
    $head = '<!doctype html><html lang="ro"><head><title>Administrare Aquarius — preview local</title><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>' . $css . '</style></head><body class="wp-admin wp-core-ui post-type-aq_room_type"><main class="preview">';
    // Rewrite thumbnail image tags using their canonical attachment IDs.
    $localImages = static function ($html) use ($output) {
        return preg_replace_callback('/<img\b[^>]*>/', static function ($m) use ($output) {
            if (!preg_match('/wp-image-(\d+)|attachment-thumbnail/', $m[0])) return $m[0];
            preg_match('/src="([^"]+)"/', $m[0], $url);
            if (!$url) return $m[0];
            $uploads = wp_upload_dir();
            $relative = str_replace($uploads['baseurl'] . '/', '', html_entity_decode($url[1]));
            $file = $uploads['basedir'] . '/' . $relative;
            if (!is_file($file) || !str_starts_with(realpath($file), realpath($uploads['basedir']) . DIRECTORY_SEPARATOR)) return $m[0];
            $name = 'photo-' . basename($file);
            copy($file, $output . '/' . $name);
            $tag = preg_replace('/\s(?:srcset|sizes)="[^"]*"/', '', $m[0]);
            return preg_replace('/src="[^"]*"/', 'src="' . esc_attr($name) . '"', $tag);
        }, $html);
    };
    set_current_screen('edit-aq_room_type');
    $intro = aq_ui_capture(static fn() => do_action('all_admin_notices'));
    $thead = '<tr>';
    foreach ($columns as $key => $label) if ($key !== 'cb') $thead .= '<th scope="col" class="column-' . esc_attr($key) . '">' . esc_html($label) . '</th>';
    $thead .= '</tr>';
    file_put_contents($output . '/index.html', $localImages($head . '<h1>Tipuri de camere</h1>' . $intro . '<div class="list-scroll"><table class="wp-list-table"><thead>' . $thead . '</thead><tbody>' . $rowsHtml . '</tbody></table></div></main></body></html>'));
    $form = aq_ui_capture(static fn() => aq_meta_box($type));
    $photos = aq_ui_capture(static fn() => aq_gallery_box($type));
    $js = '<script>' . file_get_contents($wpRoot . '/wp-includes/js/jquery/jquery.min.js') . '</script>';
    foreach (['core', 'mouse', 'sortable'] as $part) $js .= '<script>' . file_get_contents($wpRoot . '/wp-includes/js/jquery/ui/' . $part . '.min.js') . '</script>';
    $js .= '<script>' . file_get_contents($repo . '/plugins/aquarius-hotel/admin.js') . '</script>';
    file_put_contents($output . '/edit.html', $localImages($head . '<h1>' . esc_html($type->post_title) . '</h1><form id="room-editor"><section class="postbox"><h2>Configurare cameră</h2>' . $form . '</section><section class="postbox"><h2>Galerie</h2>' . $photos . '</section></form></main>' . $js . '</body></html>'));
}
echo $count . " WordPress admin assertions passed; no content saved.\n";
