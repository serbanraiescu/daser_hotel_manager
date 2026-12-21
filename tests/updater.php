<?php
// Isolated WordPress adapter fixtures. No database or outbound HTTP requests.
$root = dirname(__DIR__);
$tempRoot = sys_get_temp_dir() . '/aq-updater-' . bin2hex(random_bytes(6));
mkdir($tempRoot . '/wp-admin/includes', 0777, true);
file_put_contents($tempRoot . '/wp-admin/includes/file.php', '<?php');
define('ABSPATH', $tempRoot . '/');
define('WP_PLUGIN_DIR', $root . '/plugins');
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);
$options = ['dau_repository' => 'example/aquarius-wordpress', 'dau_token' => 'fixture_token'];
$transients = [];
$filters = [];
$actions = [];
$permissions = true;
$requests = [];
$downloaded = [];
$mode = 'release';
$tag = 'v2.0.0';
$checks = 0;
class WP_Error {
    public function __construct(public string $code, public string $message, public array $data = []) {}
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
function set_transient($key, $value, $ttl) { $GLOBALS['transients'][$key] = $value; }
function add_action($name, $callback, ...$args) { $GLOBALS['actions'][$name][] = $callback; }
function current_user_can($cap) { return $GLOBALS['permissions']; }
function delete_transient($key) { unset($GLOBALS['transients'][$key]); }
function add_filter($name, $callback, ...$args) { $GLOBALS['filters'][$name][] = $callback; }
function wp_remote_retrieve_response_code($r) { return $r['response']['code']; }
function wp_remote_retrieve_body($r) { return $r['body'] ?? ''; }
function wp_remote_retrieve_header($r, $key) { return $r['headers'][$key] ?? ''; }
function wp_parse_url($url) { return parse_url($url); }
function wp_tempnam($name) { return tempnam(sys_get_temp_dir(), 'aq-test-'); }
function wp_delete_file($file) { if (is_file($file)) unlink($file); }
function download_url($url, $timeout) { $GLOBALS['downloaded'][] = $url; return 'fixture-download.zip'; }
function wp_get_theme($key) { return new class {function exists(){return true;} function get($key){return '1.1.0';}}; }
function get_file_data($file, $headers) { preg_match('/Version:\s*(\S+)/', file_get_contents($file), $m); return ['Version' => $m[1]]; }
function wp_safe_remote_get($url, $args) {
    $GLOBALS['requests'][] = [$url, $args];
    if ($GLOBALS['mode'] === 'error') return new WP_Error('network', 'Unavailable');
    if ($GLOBALS['mode'] === 'redirect' || $GLOBALS['mode'] === 'evil_redirect') {
        return ['response' => ['code' => 302], 'headers' => ['location' => $GLOBALS['mode'] === 'redirect' ? 'https://release-assets.githubusercontent.com/fixture.zip?signature=fixture' : 'https://example.invalid/fixture.zip']];
    }
    if ($GLOBALS['mode'] === 'binary') {
        file_put_contents($args['filename'], "PK\x03\x04fixture");
        return ['response' => ['code' => 200]];
    }
    $assets = [];
    foreach (['daser-aquarius-hotel', 'aquarius-hotel', 'aquarius-coming-soon', 'daser-aquarius-updates'] as $i => $slug) {
        $assets[] = ['name' => $slug . '.zip', 'id' => $i + 1, 'state' => 'uploaded', 'url' => 'https://untrusted.invalid/ignored'];
    }
    return ['response' => ['code' => 200], 'body' => json_encode(['tag_name' => $GLOBALS['tag'], 'draft' => false, 'prerelease' => false, 'assets' => $assets])];
}
function check($value, $label) {
    if (!$value) throw new RuntimeException($label);
    $GLOBALS['checks']++;
}
require $root . '/plugins/daser-aquarius-updates/daser-aquarius-updates.php';
try {
    check(dau_repo() === 'example/aquarius-wordpress', 'Repository accepted');
    $options['dau_repository'] = 'example/repo?token=bad';
    check(dau_repo() === '', 'Repository query injection rejected');
    check(dau_release() === [], 'Missing configuration makes no HTTP request');
    check(count($requests) === 0, 'No HTTP without configuration');
    $options['dau_repository'] = 'example/aquarius-wordpress';
    $release = dau_release();
    check($release['version'] === '2.0.0', 'Stable release recognized');
    check(count($release['assets']) === 4, 'Four components');
    check(!str_contains(json_encode($release), 'fixture_token'), 'Cached metadata contains no token');
    check($requests[0][1]['redirection'] === 0, 'Authenticated metadata redirects disabled');
    check($requests[0][1]['headers']['Authorization'] === 'Bearer fixture_token', 'Token used only for GitHub API');
    check(dau_asset_url($release['assets']['aquarius-hotel.zip']), 'Canonical release asset accepted');
    check(!dau_asset_url('https://api.github.com/repos/other/repo/releases/assets/1'), 'Other repository rejected');
    check(!dau_asset_url('https://api.github.com.evil.invalid/repos/example/aquarius-wordpress/releases/assets/1'), 'Lookalike host rejected');
    check(!dau_asset_url($release['assets']['aquarius-hotel.zip'] . '?token=x'), 'Asset query string rejected');
    $pluginUpdates = dau_updates((object) ['response' => []], false);
    check(count($pluginUpdates->response) === 3, 'Only installed plugin updates offered');
    check($pluginUpdates->response['aquarius-coming-soon/aquarius-coming-soon.php']->new_version === '2.0.0', 'New plugin version');
    $themeUpdates = dau_updates((object) ['response' => []], true);
    check(count($themeUpdates->response) === 1 && isset($themeUpdates->response['daser-aquarius-hotel']), 'Unique theme slug');
    $transients['dau_release']['version'] = '1.0.0';
    $same = dau_updates($pluginUpdates, false);
    check(empty($same->response) && count($same->no_update) === 3, 'No downgrades and stale offers removed');
    $transients['dau_release'] = $release;
    check(dau_download(false, 'https://example.invalid/not-ours.zip') === false, 'Other downloads untouched');
    check(is_wp_error(dau_download(false, 'https://api.github.com/repos/example/aquarius-wordpress/releases/assets/999')), 'Unknown asset blocked');
    $asset = $release['assets']['aquarius-hotel.zip'];
    $mode = 'evil_redirect';
    check(is_wp_error(dau_download(false, $asset)), 'Unapproved redirect blocked');
    check(count($downloaded) === 0, 'No download from unapproved redirect');
    $mode = 'redirect';
    check(dau_download(false, $asset) === 'fixture-download.zip', 'GitHub signed asset redirect accepted');
    check(count($downloaded) === 1 && !str_contains($downloaded[0], 'fixture_token'), 'Token absent from redirected download');
    $last = end($requests);
    check($last[1]['redirection'] === 0 && $last[1]['headers']['Accept'] === 'application/octet-stream', 'API asset download headers');
    $mode = 'binary';
    $binary = dau_download(false, $asset);
    check(is_string($binary) && is_file($binary), 'Direct binary download supported');
    unlink($binary);
    $mode = 'error';
    check(is_wp_error(dau_download(false, $asset)), 'Network failure returns error');
    $manual = $filters['auto_update_plugin'][0];
    check($manual(true, (object) ['plugin' => 'aquarius-hotel/aquarius-hotel.php']) === false, 'Aquarius automatic installs disabled');
    check($manual(true, (object) ['plugin' => 'another/plugin.php']) === true, 'Other plugin auto-update policy preserved');
    $pagenow = 'update-core.php'; $_GET['force-check'] = '1'; $permissions = false;
    $actions['admin_init'][0]();
    check(isset($transients['dau_release']), 'Unprivileged requests cannot clear update cache');
    $permissions = true; $actions['admin_init'][0]();
    check(!isset($transients['dau_release']), 'WordPress Check again refreshes GitHub metadata');
    unset($_GET['force-check']);
    $transients = []; $mode = 'release'; $tag = 'v2.0.0-beta';
    check(dau_release()['version'] === '', 'Prerelease tag excluded');
    $transients = []; $mode = 'error';
    check(dau_release()['version'] === '', 'API failure offers no update');
    echo $checks . " updater assertions passed; no outbound HTTP or database writes.\n";
} finally {
    unlink($tempRoot . '/wp-admin/includes/file.php');
    rmdir($tempRoot . '/wp-admin/includes'); rmdir($tempRoot . '/wp-admin'); rmdir($tempRoot);
}
