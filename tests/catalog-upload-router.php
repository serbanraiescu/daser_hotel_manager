<?php
// Disposable loopback HTTP fixture. Never install this file in WordPress or a release ZIP.
$secret = getenv('AQ_TEST_ICON_HTTP_SECRET');
if (PHP_SAPI !== 'cli-server' || !$secret || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) || !hash_equals($secret, $_SERVER['HTTP_X_AQ_FIXTURE'] ?? '')) {
    http_response_code(403); exit;
}
if ($_SERVER['REQUEST_URI'] === '/health') { echo 'ready'; exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $_SERVER['REQUEST_URI'] !== '/upload') { http_response_code(404); exit; }
$root = getenv('AQ_WORDPRESS_ROOT'); $password = getenv('AQ_TEST_DB_PASSWORD');
if (!$root || !is_file($root . '/wp-settings.php') || !$password) { http_response_code(503); exit; }
define('ABSPATH', rtrim($root, '/\\') . '/');
define('DB_NAME', 'aquarius_laravel_test'); define('DB_USER', 'aquarius_test'); define('DB_PASSWORD', $password); define('DB_HOST', '127.0.0.1:13326');
define('DB_CHARSET', 'utf8mb4'); define('DB_COLLATE', '');
define('WP_INSTALLING', true); define('DISABLE_WP_CRON', true); define('WP_HTTP_BLOCK_EXTERNAL', true);
define('WP_HOME', 'http://127.0.0.1:4338'); define('WP_SITEURL', 'http://127.0.0.1:4338');
define('WP_DEBUG', false); define('WP_USE_THEMES', false);
$table_prefix = 'aq_editor_test_';
require_once ABSPATH . 'wp-includes/plugin.php';
add_filter('pre_wp_mail', '__return_true');
add_action('muplugins_loaded', static function (): void { require dirname(__DIR__) . '/plugins/aquarius-hotel/aquarius-hotel.php'; });
require ABSPATH . 'wp-settings.php';
if (DB_NAME !== 'aquarius_laravel_test' || DB_USER !== 'aquarius_test' || $wpdb->prefix !== 'aq_editor_test_') { http_response_code(503); exit; }
$admin = get_user_by('login', 'aq_editor_fixture');
if (!$admin) { http_response_code(503); exit; }
wp_set_current_user($admin->ID);
$request = json_decode(wp_unslash($_POST['payload'] ?? ''), true);
if (!is_array($request)) { http_response_code(400); exit; }
$result = aq_info_save($request, $_FILES['custom_svg'] ?? null);
header('Content-Type: application/json');
if (is_wp_error($result)) { http_response_code(422); echo wp_json_encode(['error' => $result->get_error_code()]); }
else echo wp_json_encode(['saved' => true]);
