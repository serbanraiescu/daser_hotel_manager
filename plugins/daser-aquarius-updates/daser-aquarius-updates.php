<?php
/**
 * Plugin Name: Daser Aquarius — Actualizări
 * Description: Actualizări manuale pentru tema și modulele Aquarius din release-uri GitHub versionate.
 * Version: 1.10.0
 * Requires at least: 6.4
 * Requires PHP: 8.3
 * Author: Daser
 * Update URI: false
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;

function dau_components(): array {
    return [
        'daser-aquarius-hotel' => ['theme' => true, 'name' => 'Daser Aquarius Hotel'],
        'aquarius-hotel/aquarius-hotel.php' => ['theme' => false, 'name' => 'Aquarius Hotel'],
        'aquarius-coming-soon/aquarius-coming-soon.php' => ['theme' => false, 'name' => 'Aquarius — Website în pregătire'],
        'daser-aquarius-updates/daser-aquarius-updates.php' => ['theme' => false, 'name' => 'Daser Aquarius — Actualizări'],
    ];
}
add_action('admin_init', static function (): void {
    global $pagenow;
    if ($pagenow === 'update-core.php' && ($_GET['force-check'] ?? '') === '1' && (current_user_can('update_plugins') || current_user_can('update_themes'))) {
        delete_transient('dau_release');
    }
});
function dau_repo(): string {
    $repo = (string) get_option('dau_repository', 'serbanraiescu/daser_hotel_manager');
    return preg_match('~^[A-Za-z0-9][A-Za-z0-9-]*/[A-Za-z0-9][A-Za-z0-9_.-]*$~D', $repo) ? $repo : '';
}
function dau_headers(string $accept = 'application/vnd.github+json'): array {
    $headers = ['Accept' => $accept, 'X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'Daser-Aquarius-Updates'];
    $token = defined('DASER_AQUARIUS_GITHUB_TOKEN') ? DASER_AQUARIUS_GITHUB_TOKEN : get_option('dau_token', '');
    if (is_string($token) && preg_match('/^[A-Za-z0-9_]+$/D', $token)) {
        $headers['Authorization'] = 'Bearer ' . $token;
    }
    return $headers;
}
function dau_release(): array {
    $repo = dau_repo();
    if (!$repo) return [];
    $cache = get_transient('dau_release');
    if (is_array($cache) && ($cache['repo'] ?? '') === $repo) return $cache;
    $response = wp_safe_remote_get('https://api.github.com/repos/' . $repo . '/releases/latest', [
        'headers' => dau_headers(), 'timeout' => 15, 'redirection' => 0, 'limit_response_size' => 1048576,
    ]);
    $release = ['repo' => $repo, 'version' => '', 'assets' => []];
    if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (is_array($data) && empty($data['draft']) && empty($data['prerelease']) && preg_match('/^v(\d+\.\d+\.\d+)$/D', $data['tag_name'] ?? '', $match)) {
            $release['version'] = $match[1];
            foreach (($data['assets'] ?? []) as $asset) {
                if (($asset['state'] ?? '') !== 'uploaded' || !is_int($asset['id'] ?? null) || $asset['id'] < 1) continue;
                $release['assets'][$asset['name']] = 'https://api.github.com/repos/' . $repo . '/releases/assets/' . $asset['id'];
            }
        }
    }
    set_transient('dau_release', $release, $release['version'] ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
    return $release;
}
function dau_updates($transient, bool $themes) {
    if (!is_object($transient)) return $transient;
    $release = dau_release();
    if (empty($release['version'])) return $transient;
    foreach (dau_components() as $key => $component) {
        if ($component['theme'] !== $themes) continue;
        $slug = $themes ? $key : dirname($key);
        $package = $release['assets'][$slug . '.zip'] ?? '';
        if (!$package) continue;
        if ($themes) {
            $theme = wp_get_theme($key);
            if (!$theme->exists()) continue;
            $installed = $theme->get('Version');
        } else {
            $file = WP_PLUGIN_DIR . '/' . $key;
            if (!is_file($file)) continue;
            $installed = get_file_data($file, ['Version' => 'Version'])['Version'];
        }
        $info = ['slug' => $slug, 'new_version' => $release['version'], 'url' => 'https://github.com/' . $release['repo'], 'package' => $package, 'requires' => '6.4', 'requires_php' => '8.3'];
        if ($themes) $info['theme'] = $key;
        else $info['plugin'] = $key;
        $info = $themes ? $info : (object) $info;
        if (version_compare($release['version'], $installed, '>')) {
            $transient->response[$key] = $info;
            unset($transient->no_update[$key]);
        } else {
            unset($transient->response[$key]);
            $transient->no_update[$key] = $info;
        }
    }
    return $transient;
}
add_filter('pre_set_site_transient_update_plugins', static fn($value) => dau_updates($value, false));
add_filter('pre_set_site_transient_update_themes', static fn($value) => dau_updates($value, true));

function dau_asset_url(string $url): bool {
    $repo = dau_repo();
    return $repo !== '' && preg_match('~^https://api\.github\.com/repos/' . preg_quote($repo, '~') . '/releases/assets/[1-9][0-9]*$~D', $url) === 1;
}
function dau_download($reply, $package, $upgrader = null, $extra = []) {
    if ($reply !== false || !is_string($package) || !dau_asset_url($package)) return $reply;
    $release = dau_release();
    $allowed = [];
    foreach (dau_components() as $key => $component) {
        $slug = $component['theme'] ? $key : dirname($key);
        if (isset($release['assets'][$slug . '.zip'])) $allowed[] = $release['assets'][$slug . '.zip'];
    }
    if (!in_array($package, $allowed, true)) return new WP_Error('dau_asset', 'Pachetul nu aparține release-ului Aquarius curent.');
    require_once ABSPATH . 'wp-admin/includes/file.php';
    $file = wp_tempnam('aquarius-update.zip');
    if (!$file) return new WP_Error('dau_temp', 'Fișierul temporar nu poate fi creat.');
    // Never forward the GitHub token to a redirect or another host.
    $response = wp_safe_remote_get($package, ['headers' => dau_headers('application/octet-stream'), 'timeout' => 60, 'redirection' => 0, 'stream' => true, 'filename' => $file]);
    if (is_wp_error($response)) { wp_delete_file($file); return new WP_Error('dau_download', 'Descărcarea GitHub a eșuat. Verifică accesul repository-ului.'); }
    $code = wp_remote_retrieve_response_code($response);
    if ($code === 302) {
        $location = wp_remote_retrieve_header($response, 'location');
        wp_delete_file($file);
        $url = wp_parse_url($location);
        if (!is_array($url) || ($url['scheme'] ?? '') !== 'https' || !in_array($url['host'] ?? '', ['release-assets.githubusercontent.com', 'objects.githubusercontent.com'], true) || isset($url['user']) || isset($url['pass']) || (isset($url['port']) && $url['port'] !== 443)) {
            return new WP_Error('dau_redirect', 'Destinația descărcării nu este permisă.');
        }
        return download_url($location, 120); // No Authorization header on this request.
    }
    if ($code !== 200 || !is_file($file) || filesize($file) < 4) {
        wp_delete_file($file);
        return new WP_Error('dau_download', 'GitHub nu a furnizat un pachet valid. Verifică permisiunea Contents: read.');
    }
    return $file;
}
add_filter('upgrader_pre_download', 'dau_download', 10, 4);
foreach (['auto_update_plugin', 'auto_update_theme'] as $hook) {
    add_filter($hook, static function ($update, $item) {
        $key = $item->plugin ?? $item->theme ?? '';
        return array_key_exists($key, dau_components()) ? false : $update;
    }, 99, 2);
}

add_action('admin_menu', static function () {
    add_options_page('Actualizări Aquarius', 'Actualizări Aquarius', 'manage_options', 'daser-aquarius-updates', 'dau_settings');
});
function dau_settings(): void {
    if (!current_user_can('manage_options')) return;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_admin_referer('dau_settings');
        $repo = trim((string) wp_unslash($_POST['repository'] ?? ''));
        $token = trim((string) wp_unslash($_POST['token'] ?? ''));
        if (!preg_match('~^[A-Za-z0-9][A-Za-z0-9-]*/[A-Za-z0-9][A-Za-z0-9_.-]*$~D', $repo) || ($token !== '' && !preg_match('/^[A-Za-z0-9_]+$/D', $token))) {
            echo '<div class="notice notice-error"><p>Repository sau token invalid.</p></div>';
        } else {
            update_option('dau_repository', $repo, false);
            if (!defined('DASER_AQUARIUS_GITHUB_TOKEN')) {
                if (!empty($_POST['remove_token'])) delete_option('dau_token');
                elseif ($token !== '') update_option('dau_token', $token, false);
            }
            delete_transient('dau_release');
            delete_site_transient('update_plugins');
            delete_site_transient('update_themes');
            echo '<div class="notice notice-success"><p>Configurație salvată. Verifică apoi Panou → Actualizări.</p></div>';
        }
    }
    echo '<div class="wrap"><h1>Actualizări Aquarius</h1><p>Numai release-uri stabile vMAJOR.MINOR.PATCH, fără instalare automată la push. În GitHub, tokenul pentru repository privat necesită doar Contents: read pentru repository-ul Aquarius.</p><form method="post">';
    wp_nonce_field('dau_settings');
    echo '<p><label>Repository GitHub (proprietar/repository)<br><input class="regular-text" name="repository" required value="' . esc_attr(dau_repo()) . '"></label></p>';
    if (defined('DASER_AQUARIUS_GITHUB_TOKEN')) {
        echo '<p>Token configurat pe server. Nu este afișat sau modificat în panou.</p>';
    } else {
        $saved = (bool) get_option('dau_token', '');
        echo '<p><label>Token GitHub — opțional pentru repository public<br><input type="password" class="regular-text" name="token" autocomplete="new-password" value=""></label></p><p>' . ($saved ? 'Token salvat. Lasă câmpul gol pentru a-l păstra.' : 'Nu există token salvat.') . '</p><p><label><input type="checkbox" name="remove_token" value="1"> Șterge tokenul salvat</label></p><p>Tokenul este stocat în baza WordPress, fără autoload. Pentru stocare în configurația privată a serverului se poate defini DASER_AQUARIUS_GITHUB_TOKEN.</p>';
    }
    submit_button('Salvează și reîncarcă verificarea');
    echo '</form><p>Instalează manual primul ZIP al fiecărei componente. Actualizările ulterioare apar în panoul WordPress. Nu încărcăm sau modificăm conținutul camerelor, rezervările ori tarifele.</p></div>';
}
