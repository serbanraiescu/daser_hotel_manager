<?php
// Writes are restricted to a dedicated WordPress table prefix in the approved test database.
$root = getenv('AQ_WORDPRESS_ROOT');
$password = getenv('AQ_TEST_DB_PASSWORD');
if (!$root || !is_file($root . '/wp-settings.php') || !$password) throw new RuntimeException('WordPress runtime and test database password are required');
$repo = dirname(__DIR__);
$prefix = 'aq_editor_test_';
$connection = new mysqli('127.0.0.1', 'aquarius_test', $password, 'aquarius_laravel_test', 13326);
function aq_editor_drop_fixture(mysqli $connection): void {
    $database = $connection->query('SELECT DATABASE()')->fetch_row()[0];
    if ($database !== 'aquarius_laravel_test') throw new RuntimeException('Refusing non-test database');
    $tables = $connection->query('SHOW TABLES')->fetch_all(MYSQLI_NUM);
    foreach ($tables as [$table]) if (preg_match('/^aq_editor_test_[a-z0-9_]+$/D', $table)) $connection->query('DROP TABLE `' . $table . '`');
}
aq_editor_drop_fixture($connection);
define('ABSPATH', rtrim($root, '/\\') . '/');
define('DB_NAME', 'aquarius_laravel_test'); define('DB_USER', 'aquarius_test'); define('DB_PASSWORD', $password); define('DB_HOST', '127.0.0.1:13326');
define('DB_CHARSET', 'utf8mb4'); define('DB_COLLATE', '');
define('WP_INSTALLING', true); define('DISABLE_WP_CRON', true); define('WP_HTTP_BLOCK_EXTERNAL', true);
define('WP_HOME', 'http://127.0.0.1:4338'); define('WP_SITEURL', 'http://127.0.0.1:4338');
define('WP_DEBUG', false); define('WP_USE_THEMES', false);
$table_prefix = $prefix;
require_once ABSPATH . 'wp-includes/plugin.php';
add_filter('pre_wp_mail', '__return_true');
add_action('muplugins_loaded', static function () use ($repo) { require $repo . '/plugins/aquarius-hotel/aquarius-hotel.php'; });
require ABSPATH . 'wp-settings.php';
if (DB_NAME !== 'aquarius_laravel_test' || DB_USER !== 'aquarius_test' || $wpdb->prefix !== $prefix) throw new RuntimeException('Unexpected fixture connection');
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/post.php';
$_SERVER['HTTP_HOST'] = '127.0.0.1:4338'; $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = '/';
wp_install('TEST Aquarius editor', 'aq_editor_fixture', 'fixture@example.invalid', false, '', 'temporary-fixture-password');
wp_set_current_user(get_user_by('login', 'aq_editor_fixture')->ID);
$checks = 0;
function aeq($condition, string $label): void { if (!$condition) throw new RuntimeException($label); $GLOBALS['checks']++; }
function aq_request(int $id): array {
    $post = get_post($id); $fields = [];
    foreach (array_keys(aq_fields($post->post_type)) as $key) $fields[$key] = get_post_meta($id, '_aq_' . $key, true);
    return ['post_title' => $post->post_title, 'content' => $post->post_content, 'excerpt' => $post->post_excerpt, 'post_status' => $post->post_status === 'auto-draft' ? 'draft' : $post->post_status, 'aq_editor_revision' => aq_editor_revision($post), 'aq_gallery_present' => '1', 'aq' => $fields, 'aq_gallery' => get_post_meta($id, '_aq_gallery', true) ?: [], 'aq_cover' => get_post_thumbnail_id($id)];
}
function aq_snapshot(int $id): string { clean_post_cache($id); return serialize([get_post($id)->to_array(), get_post_meta($id)]); }
$uploads = getenv('AQ_TEST_UPLOAD_DIR');
if (!$uploads) throw new RuntimeException('Set AQ_TEST_UPLOAD_DIR to an isolated local fixture directory');
if (!is_dir($uploads)) mkdir($uploads, 0777, true);
add_filter('upload_dir', static fn($dir) => array_merge($dir, ['path' => $uploads, 'basedir' => $uploads, 'url' => 'http://127.0.0.1:4338/images', 'baseurl' => 'http://127.0.0.1:4338/images', 'subdir' => '', 'error' => false]));
try {
    require_once ABSPATH . 'wp-admin/includes/admin.php';
    $pagenow = 'admin.php'; $typenow = ''; $taxnow = ''; $parent_file = ''; $plugin_page = 'aq-room-editor';
    $_GET = ['page' => 'aq-room-editor']; $_REQUEST = $_GET;
    require ABSPATH . 'wp-admin/menu.php';
    foreach (['aq_room_type', 'aq_physical_room'] as $editorType) {
        foreach (['edit', 'new'] as $operation) {
            $url = aq_editor_url($operation === 'edit' ? 123 : 0, $editorType);
            parse_str(wp_parse_url($url, PHP_URL_QUERY), $query);
            aeq(!isset($query['post_type']), 'Editor URLs must not use reserved post_type query');
            if ($operation === 'new') aeq(($query['aq_type'] ?? '') === $editorType, 'Creation URL keeps the requested entity');
            $pagenow = 'admin.php'; $plugin_page = $query['page']; $typenow = ''; $parent_file = '';
            $hook = get_plugin_page_hook($plugin_page, $pagenow);
            aeq($hook === 'admin_page_aq-room-editor' && has_action($hook, 'aq_editor_page') !== false, 'Actual admin menu resolves editor callback');
            aeq(user_can_access_admin_page(), 'Admin can dispatch registered editor route');
        }
    }
    $adminForRoutes = get_current_user_id(); wp_set_current_user(0);
    aeq(!current_user_can('edit_posts'), 'Hidden route does not grant anonymous editing capability');
    wp_set_current_user($adminForRoutes);
    unset($plugin_page); $pagenow = 'index.php'; $parent_file = ''; $typenow = '';
    $category = wp_insert_post(['post_type' => 'aq_room_type', 'post_status' => 'draft', 'post_title' => 'TEST Dublă Deluxe', 'post_content' => '<p>Descriere <strong>existentă</strong>.</p>']);
    update_post_meta($category, '_aq_stable_id', 'aq-room-01'); update_post_meta($category, '_aq_capacity', '2'); update_post_meta($category, '_aq_max_children', '0');
    wp_update_post(['ID' => $category, 'post_status' => 'publish']);
    $room = wp_insert_post(['post_type' => 'aq_physical_room', 'post_status' => 'draft', 'post_title' => 'TEST Camera 102']);
    update_post_meta($room, '_aq_number', '102'); update_post_meta($room, '_aq_type_id', (string) $category);
    $other = wp_insert_post(['post_type' => 'aq_physical_room', 'post_status' => 'draft', 'post_title' => 'TEST Camera 101']);
    update_post_meta($other, '_aq_number', '101'); update_post_meta($other, '_aq_type_id', (string) $category);
    $ids = [];
    for ($i = 1; $i <= 2; $i++) {
        $source = getenv('AQ_TEST_IMAGE_' . $i);
        $name = $source && is_file($source) ? 'fixture-' . $i . '.jpg' : 'fixture-' . $i . '.png';
        $file = $uploads . '/' . $name;
        if ($source && is_file($source)) copy($source, $file);
        else file_put_contents($file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j0XQAAAAASUVORK5CYII='));
        $size = getimagesize($file);
        $image = wp_insert_attachment(['post_mime_type' => $size['mime'], 'post_title' => 'TEST fotografie ' . $i, 'post_status' => 'inherit'], $file);
        wp_update_attachment_metadata($image, ['width' => $size[0], 'height' => $size[1], 'file' => $name, 'sizes' => []]);
        $ids[] = $image;
    }
    $gallery = [['id' => $ids[0], 'alt' => 'TEST fotografie A', 'caption' => 'TEST', 'public' => true], ['id' => $ids[1], 'alt' => 'TEST fotografie B', 'caption' => 'TEST', 'public' => true]];
    update_post_meta($category, '_aq_gallery', $gallery); set_post_thumbnail($category, $ids[0]);
    update_post_meta($room, '_aq_gallery', [$gallery[1]]); set_post_thumbnail($room, $ids[1]);
    aeq(str_contains(get_edit_post_link($category), 'page=aq-room-editor'), 'Edit link opens dedicated page');
    aeq(wp_verify_nonce(wp_create_nonce('aq_room_editor_' . $category), 'aq_room_editor_' . $category), 'Record-specific nonce');
    aeq(!wp_verify_nonce(wp_create_nonce('aq_room_editor_' . $category), 'aq_room_editor_' . $room), 'Nonce cannot be reused for another record');
    $request = aq_request($category); $request['post_title'] = "TEST Dublă 'Deluxe'"; $request['content'] = '<p>Text <strong>formatat</strong> și apostrof: \'test\'.</p>'; $request['aq']['seo_description'] = "TEST C:\\folder și 'ghilimele'"; $request['aq_gallery'] = array_reverse($gallery); $request['aq_cover'] = $ids[1];
    $request['aq_gallery'][0]['caption'] = "TEST C:\\photo și 'caption'";
    aeq(aq_editor_save($category, $request) === $category, 'Category saved');
    aeq(get_post($category)->post_title === $request['post_title'], 'Title preserved exactly');
    aeq(get_post($category)->post_content === $request['content'], 'HTML content preserved');
    aeq(get_post_meta($category, '_aq_seo_description', true) === $request['aq']['seo_description'], 'Backslashes and quotes in metadata preserved');
    aeq(get_post_meta($category, '_aq_gallery', true) === $request['aq_gallery'], 'Gallery order and captions preserved');
    aeq(get_post_thumbnail_id($category) === $ids[1], 'Main photo selected');
    aeq(get_post_status($category) === 'publish', 'Published state preserved');
    aeq(get_post_meta($category, '_aq_max_adults', true) === '', 'Unknown adult limit remains blank');
    aeq(get_post_meta($category, '_aq_max_children', true) === '0', 'Confirmed zero remains zero');
    aeq(get_post_meta($room, '_aq_gallery', true) === [$gallery[1]], 'Category save cannot replace physical gallery');
    $before = aq_snapshot($category);
    $invalid = aq_request($category); $invalid['post_title'] = 'SHOULD NOT SAVE'; $invalid['aq']['capacity'] = '2.5';
    aeq(is_wp_error(aq_editor_save($category, $invalid)), 'Invalid capacity rejected');
    aeq(aq_snapshot($category) === $before, 'Invalid save changes no content, metadata or status');
    $invalid = aq_request($category); $invalid['aq_gallery'][0]['alt'] = '';
    aeq(is_wp_error(aq_editor_save($category, $invalid)), 'Missing public photo alt rejected');
    aeq(aq_snapshot($category) === $before, 'Gallery validation preserves published record');
    $invalid = aq_request($category); $invalid['aq']['stable_id'] = 'aq-room-02';
    aeq(is_wp_error(aq_editor_save($category, $invalid)), 'Permanent ID cannot change');
    $invalid = aq_request($room); $invalid['aq']['number'] = '101';
    aeq(is_wp_error(aq_editor_save($room, $invalid)), 'Duplicate room number rejected');
    $invalid = aq_request($room); $invalid['aq']['type_id'] = (string) $other;
    aeq(is_wp_error(aq_editor_save($room, $invalid)), 'Physical room cannot be assigned as category');
    $before = aq_snapshot($category);
    $block = static function ($check, $id, $key) use ($category) { return $id === $category && $key === '_aq_amenities' ? false : $check; };
    add_filter('update_post_metadata', $block, 10, 3);
    $invalid = aq_request($category); $invalid['post_title'] = 'ROLLBACK TEST'; $invalid['aq']['amenities'] = 'TEST new dotare';
    aeq(is_wp_error(aq_editor_save($category, $invalid)), 'Incomplete database save returns error');
    remove_filter('update_post_metadata', $block, 10);
    aeq(aq_snapshot($category) === $before, 'Transaction rolls back post and metadata');
    $stale = aq_request($category); update_post_meta($category, '_aq_amenities', 'TEST concurrent change');
    aeq(is_wp_error(aq_editor_save($category, $stale)), 'Stale editor cannot overwrite newer changes');
    $request = aq_request($room); $request['aq']['features'] = 'TEST detaliu cameră';
    aeq(aq_editor_save($room, $request) === $room, 'Physical room saved');
    aeq(get_post_meta($room, '_aq_type_id', true) === (string) $category, 'Parent association preserved');
    aeq(get_post_meta($other, '_aq_gallery', true) === '', 'Empty other-room gallery not borrowed');
    $invalid = aq_request($room); $invalid['aq_cover'] = $ids[0];
    aeq(is_wp_error(aq_editor_save($room, $invalid)), 'New cover cannot be borrowed from another gallery');
    $request = aq_request($room); $request['aq_cover'] = 0; $request['aq_gallery'] = [];
    aeq(aq_editor_save($room, $request) === $room && !get_post_thumbnail_id($room), 'Gallery and cover can be cleared deliberately');
    aeq(is_file(get_attached_file($ids[1])), 'Removing gallery does not delete media file');
    $request = aq_request($room); $request['aq_gallery'] = [$gallery[1]]; $request['aq_cover'] = $ids[1]; aq_editor_save($room, $request);
    $recovered = aq_editor_recover_input(get_post($room), ['post_title' => ['invalid'], 'aq' => ['number' => ['invalid']], 'aq_gallery' => [['id' => $ids[1], 'alt' => ['invalid'], 'caption' => '<script>alert(1)</script>', 'public' => 1]]]);
    aeq(!isset($recovered['post_title'], $recovered['aq']['number']) && $recovered['aq_gallery'][0]['alt'] === '', 'Invalid input is safe to redisplay');
    $recovered = aq_editor_recover_input(get_post($room), ['aq_gallery_present' => '1', 'post_title' => '']);
    aeq($recovered['aq_gallery'] === [], 'Intentionally cleared gallery remains empty after validation error');
    $request = aq_request($category); $admin = get_current_user_id(); wp_set_current_user(0);
    aeq(is_wp_error(aq_editor_save($category, $request)), 'Anonymous save rejected');
    wp_set_current_user($admin);
    $draft = get_default_post_to_edit('aq_physical_room', true); $request = aq_request($draft->ID); $request['post_title'] = 'TEST ciornă incompletă';
    aeq(aq_editor_save($draft->ID, $request) === $draft->ID, 'Incomplete new draft saved');
    aeq(get_post_meta($draft->ID, '_aq_number', true) === '' && get_post_meta($draft->ID, '_aq_type_id', true) === '', 'Draft does not invent number or association');
    foreach ([$category, $room] as $id) {
        ob_start(); aq_editor_render(get_post($id)); $html = ob_get_clean();
        aeq(str_contains($html, 'id="aq-room-editor-form"'), 'Dedicated editor rendered');
        aeq(str_contains($html, 'role="tablist"') && str_contains($html, 'name="aq_editor_nonce"'), 'Tabs and nonce present');
        aeq(str_contains($html, 'name="content"') && str_contains($html, 'name="excerpt"'), 'Descriptions editable');
        foreach (array_keys(aq_fields(get_post_type($id))) as $key) aeq(str_contains($html, 'name="aq[' . $key . ']"'), 'Metadata field present: ' . $key);
    }
    $author = wp_insert_user(['user_login' => 'aq_author_fixture', 'user_pass' => 'temporary-author-fixture', 'role' => 'author']);
    $ownCategory = wp_insert_post(['post_type' => 'aq_room_type', 'post_status' => 'draft', 'post_author' => $author, 'post_title' => 'TEST own category']);
    $privateRoom = wp_insert_post(['post_type' => 'aq_physical_room', 'post_status' => 'private', 'post_author' => $admin, 'post_title' => 'TEST private other-owner room']);
    update_post_meta($privateRoom, '_aq_type_id', (string) $ownCategory); update_post_meta($privateRoom, '_aq_number', '999');
    wp_set_current_user($author);
    ob_start(); aq_editor_render(get_post($ownCategory)); $restrictedHtml = ob_get_clean();
    aeq(!str_contains($restrictedHtml, 'TEST private other-owner room'), 'Associated list cannot expose another owner private room');
    aeq(!str_contains($restrictedHtml, 'Camera 999'), 'Preview cannot expose inaccessible private gallery');
    wp_set_current_user($admin);
    if (getenv('AQ_TEST_CATALOG') === '1') require __DIR__ . '/catalog-cases.php';
    if (getenv('AQ_TEST_CATALOG_UPLOAD') === '1') require __DIR__ . '/catalog-upload-cases.php';
    if (getenv('AQ_TEST_FACILITIES_SEED') === '1') require __DIR__ . '/catalog-seed-cases.php';
    if (getenv('AQ_TEST_PRICING') === '1') require __DIR__ . '/pricing-cases.php';
    if (getenv('AQ_TEST_CHANNEL') === '1') require __DIR__ . '/channel-cases.php';
    if (getenv('AQ_TEST_BOOKING') === '1') {
        require __DIR__ . '/booking-pricing-cases.php';
        require __DIR__ . '/booking-group-cases.php';
        require __DIR__ . '/booking-cases.php';
    }
    $output = getenv('AQ_EDITOR_PREVIEW_DIR');
    if ($output) {
        if (!is_dir($output)) mkdir($output, 0777, true);
        $styles = '';
        foreach (['wp-admin/css/common.min.css', 'wp-admin/css/forms.min.css', 'wp-includes/css/buttons.min.css', 'wp-includes/css/dashicons.min.css'] as $file) $styles .= file_get_contents(ABSPATH . $file);
        $styles .= file_get_contents($repo . '/plugins/aquarius-hotel/admin.css') . file_get_contents($repo . '/plugins/aquarius-hotel/room-editor.css');
        $styles .= file_get_contents($repo . '/plugins/aquarius-hotel/hotel-info.css');
        $styles .= file_get_contents($repo . '/plugins/aquarius-hotel/pricing.css');
        $styles .= file_get_contents($repo . '/plugins/aquarius-hotel/channel.css');
        $styles .= file_get_contents($repo . '/plugins/aquarius-hotel/booking.css');
        $styles .= '@font-face{font-family:dashicons;src:url(data:font/woff2;base64,' . base64_encode(file_get_contents(ABSPATH . 'wp-includes/fonts/dashicons.woff2')) . ') format("woff2")}body{background:#f0f0f1;margin:0;font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}.aq-editor{margin:24px;padding:0}.wrap h1{float:none}';
        $scripts = '';
        foreach (['wp-includes/js/jquery/jquery.min.js', 'wp-includes/js/jquery/ui/core.min.js', 'wp-includes/js/jquery/ui/mouse.min.js', 'wp-includes/js/jquery/ui/sortable.min.js'] as $file) $scripts .= '<script>' . file_get_contents(ABSPATH . $file) . '</script>';
        foreach (['admin.js', 'room-editor.js', 'hotel-info.js', 'pricing.js', 'channel.js'] as $file) $scripts .= '<script>' . file_get_contents($repo . '/plugins/aquarius-hotel/' . $file) . '</script>';
        if (getenv('AQ_TEST_BOOKING') === '1') {
            $plugin = $repo . '/plugins/aquarius-hotel/';
            $theme = $repo . '/themes/daser-aquarius-hotel/';
            $homeFixture = '<main><h1>Aquarius</h1><div class="container booking-wrap" style="margin-top:5rem">' . $themeBooking . '</div></main>';
            foreach (['booking' => $bookingHtml, 'booking-group' => $groupBookingHtml, 'booking-cribs' => $cribBookingHtml, 'booking-home' => $homeFixture, 'booking-admin' => $bookingAdminHtml] as $label => $html) {
                $bookingStyles = $styles;
                if ($label === 'booking-admin') {
                    $html = '<main>' . $html . '</main>';
                } else {
                    $bookingStyles = file_get_contents($theme . ($label === 'booking-home' ? 'home.css' : 'style.css'));
                    $bookingStyles .= file_get_contents($theme . 'mobile-booking.css');
                    if ($label !== 'booking-home') $bookingStyles .= file_get_contents($plugin . 'booking.css');
                    $bookingStyles .= file_get_contents($plugin . 'booking-search.css');
                    $html .= $testMobile . '<script>' . file_get_contents($plugin . 'booking-search.js') . '</script>';
                    if ($label !== 'booking-home') $html .= '<script>' . file_get_contents($plugin . 'booking-checkout.js') . '</script>';
                }
                file_put_contents($output . '/' . $label . '.html', '<!doctype html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TEST rezervări</title><style>' . $bookingStyles . '</style></head><body>' . $html . '</body></html>');
            }
        }
        if (getenv('AQ_TEST_CHANNEL') === '1') {
            $_GET = ['page' => 'aq-channel']; ob_start(); aq_channel_page(); $html = ob_get_clean();
            file_put_contents($output . '/channel.html', '<!doctype html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TEST Channel manager</title><style>' . $styles . '</style></head><body class="wp-admin wp-core-ui"><main>' . $html . '</main>' . $scripts . '</body></html>');
            file_put_contents($output . '/channel-error.html', '<!doctype html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TEST eroare calendar</title><style>' . $styles . '</style></head><body class="wp-admin wp-core-ui"><main>' . $failedHtml . '</main>' . $scripts . '</body></html>');
            file_put_contents($output . '/channel-rejected.html', '<!doctype html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TEST refuz provider</title><style>' . $styles . '</style></head><body class="wp-admin wp-core-ui"><main>' . $rejectedHtml . '</main>' . $scripts . '</body></html>');
        }
        if (getenv('AQ_TEST_PRICING') === '1') {
            $_GET = ['page' => 'aquarius-pricing']; ob_start(); aq_pricing_page(); $html = ob_get_clean();
            file_put_contents($output . '/pricing.html', '<!doctype html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TEST Prețuri și reguli</title><style>' . $styles . '</style></head><body class="wp-admin wp-core-ui"><main>' . $html . '</main>' . $scripts . '</body></html>');
        }
        if (getenv('AQ_TEST_CATALOG') === '1') {
            foreach (['hotel-info' => ['tab' => 'general'], 'hotel-item' => ['tab' => 'facilities', 'item' => $balconyUid]] as $label => $query) {
                $_GET = ['page' => 'aq-hotel-info'] + $query;
                ob_start(); aq_info_page(); $html = ob_get_clean();
                file_put_contents($output . '/' . $label . '.html', '<!doctype html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TEST Informații hotel</title><style>' . $styles . '</style></head><body class="wp-admin wp-core-ui"><main>' . $html . '</main>' . $scripts . '</body></html>');
            }
        }
        foreach (['category' => $category, 'room' => $room] as $label => $id) {
            ob_start(); aq_editor_render(get_post($id)); $html = ob_get_clean();
            foreach ($ids as $i => $imageId) {
                $file = get_attached_file($imageId); $name = basename($file); copy($file, $output . '/' . $name);
                $html = str_replace(wp_get_attachment_url($imageId), $name, $html);
                $html = str_replace(str_replace('/', '\\/', wp_get_attachment_url($imageId)), $name, $html);
            }
            $html = preg_replace('/\s(?:srcset|sizes)="[^"]*"/', '', $html);
            file_put_contents($output . '/' . $label . '.html', '<!doctype html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TEST editor Aquarius</title><style>' . $styles . '</style></head><body class="wp-admin wp-core-ui"><main>' . $html . '</main>' . $scripts . '</body></html>');
        }
    }
    echo $checks . " editor integration assertions passed in the isolated test database.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Editor fixture failure: ' . $error->getMessage() . ' (' . basename($error->getFile()) . ':' . $error->getLine() . ")\n");
    $testExitCode = 1;
} finally { aq_editor_drop_fixture($connection); $connection->close(); }
if (isset($testExitCode)) exit($testExitCode);
