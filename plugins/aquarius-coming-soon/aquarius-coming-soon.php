<?php
/**
 * Plugin Name: Aquarius — Website în pregătire
 * Description: Landing Aquarius pentru vizitatori. Administratorii autentificați pot vedea și edita site-ul în lucru.
 * Version: 1.10.0
 * Update URI: false
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * Author: Aquarius
 * License: GPL-2.0-or-later
 */

defined('ABSPATH') || exit;

// Full-page caches must not mix the public landing and the administrator preview.
if (!defined('DONOTCACHEPAGE')) {
    define('DONOTCACHEPAGE', true);
}

function aqcs_bypass(): bool
{
    return current_user_can('manage_options');
}

function aqcs_html(): string
{
    $html = file_get_contents(__DIR__ . '/landing.html');
    if ($html === false) {
        return '<!doctype html><html lang="ro"><meta charset="utf-8"><title>Aquarius</title><h1>Noul website este în pregătire</h1><p>Recepție: <a href="tel:+40758026534">0758 026 534</a></p></html>';
    }
    return str_replace(
        ['{{AQ_ASSETS}}', '{{AQ_HOME}}', '{{AQ_YEAR}}'],
        [esc_url(plugins_url('assets/', __FILE__)), esc_url(home_url('/')), esc_html(wp_date('Y'))],
        $html
    );
}

function aqcs_landing(): void
{
    if (aqcs_bypass() || is_admin() || wp_doing_ajax() || wp_doing_cron()) {
        return;
    }
    nocache_headers();
    // Homepage is a useful holding page; other unfinished URLs are temporarily unavailable.
    $homepage = is_front_page() && !is_feed() && !is_search() && !is_paged() && !is_404();
    status_header($homepage ? 200 : 503);
    if (!$homepage) {
        header('Retry-After: 3600');
    }
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Robots-Tag: noindex, nofollow', true);
    header('Vary: Cookie', false);
    echo aqcs_html(); // Trusted bundled HTML; all runtime substitutions are escaped above.
    exit;
}
add_action('template_redirect', 'aqcs_landing', 0);

function aqcs_rest($result, $server = null, $request = null)
{
    if (aqcs_bypass() || is_wp_error($result)) {
        return $result;
    }
    // Machine reporting does not bypass the landing or expose other REST routes.
    if ($request instanceof WP_REST_Request && in_array($request->get_method(), ['GET', 'HEAD'], true)
        && preg_match('~^/aquarius/v1/booking-history/?$~D', $request->get_route())
        && function_exists('aq_booking_reports_allowed') && aq_booking_reports_allowed()) {
        return $result;
    }
    nocache_headers();
    header('X-Robots-Tag: noindex, nofollow', true);
    return new WP_Error('aqcs_coming_soon', 'Noul website este în pregătire.', ['status' => 503]);
}
// Runs after REST cookie/nonce authentication, preserving the block editor for admins.
add_filter('rest_pre_dispatch', 'aqcs_rest', 10, 3);
add_filter('wp_sitemaps_enabled', '__return_false');
add_filter('robots_txt', static function ($output, $public) {
    return "User-agent: *\nDisallow: /\n";
}, 99, 2);

function aqcs_admin_notice(): void
{
    if (!aqcs_bypass()) {
        return;
    }
    echo '<div class="notice notice-info"><p><strong>Aquarius: landingul provizoriu este activ.</strong> Vizitatorii văd pagina de prezentare; administratorii văd site-ul în lucru. Verifică într-o fereastră incognito. Pentru lansare, dezactivează pluginul „Aquarius — Website în pregătire” și golește cache-ul hostingului/CDN.</p></div>';
}
add_action('admin_notices', 'aqcs_admin_notice');
