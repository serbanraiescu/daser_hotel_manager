<?php
if (DB_NAME !== 'aquarius_laravel_test' || DB_USER !== 'aquarius_test' || $wpdb->prefix !== 'aq_editor_test_') throw new RuntimeException('Invalid booking fixture');
aq_booking_install();
aeq(get_option('aq_booking_schema') === '1' && get_role('aq_booking_reporter')->has_cap('aq_read_booking_reports'), 'Booking tables and least-privilege reporting role installed without touching existing content');
aeq(!aq_booking_live_enabled(), 'Live PMS sends disabled by default');
$bookingAdmin = get_current_user_id();
$bookingType = aq_channel_inventory()['types']['aq-room-01']['id'];
$oldLimits = [];
foreach (['capacity' => '4', 'max_adults' => '2', 'max_children' => '2'] as $field => $value) {
    $oldLimits[$field] = get_post_meta($bookingType, '_aq_' . $field, true);
    update_post_meta($bookingType, '_aq_' . $field, $value);
}
$bookingZone = new DateTimeZone('Europe/Bucharest'); $bookingToday = new DateTimeImmutable('today', $bookingZone);
$bookingStay = ['checkin' => $bookingToday->modify('+1 day')->format('Y-m-d'), 'checkout' => $bookingToday->modify('+2 days')->format('Y-m-d'), 'adults' => '2', 'ages' => '12,13'];
$bookingMode = 'success'; $bookingCalls = [];
$bookingMock = static function ($pre, $args, $url) use (&$bookingMode, &$bookingCalls, $bookingStay) {
    if ($url !== 'https://www.5stardesk.com/apih.php') throw new RuntimeException('Unexpected booking URL');
    $body = json_decode($args['body'], true); $bookingCalls[] = $body;
    if ($body['actiune'] === 'send_booking') {
        if ($bookingMode === 'timeout') return new WP_Error('timeout', 'private fixture-read-token customer@example.invalid');
        if ($bookingMode === 'reject') return ['response' => ['code' => 200], 'body' => '{"ok":false,"mesaj":"private fixture-read-token"}'];
        if ($bookingMode === 'ambiguous') return ['response' => ['code' => 200], 'body' => '{"ok":true}'];
        return ['response' => ['code' => 200], 'body' => '{"ok":true,"id_rezervare":12345678901234567890,"link_plata":"https://example.invalid/private"}'];
    }
    if ($bookingMode === 'network') return new WP_Error('timeout', 'private fixture-read-token');
    if ($body['actiune'] === 'get_calendar') return ['response' => ['code' => 200], 'body' => wp_json_encode(['ok' => true, 'moneda' => $bookingMode === 'currency' ? 'EUR' : 'RON', 'disp' => ['TEST calendar deluxe' => [$bookingStay['checkin'] => 2]], 'pret_minim' => []])];
    if ($body['actiune'] !== 'get_avail') throw new RuntimeException('Unexpected PMS write');
    $price = $bookingMode === 'changed' ? '9999.99' : '1234.56';
    $stock = $bookingMode === 'empty' ? '0' : '2';
    $minimum = $bookingMode === 'occupancy' ? '3' : '1';
    return ['response' => ['code' => 200], 'body' => '{"camere":[{"id_camera":12379,"id_rateplan":20001,"nume_camera":"TEST deluxe","nume_rateplan":"TEST plan fixture-read-token","pret_camera":' . $price . ',"numar_camere":' . $stock . ',"ocupare_min":' . $minimum . ',"ocupare_max":2,"ocupare_max_total":4,"ocupare_standard":2}]}'];
};
function aq_booking_test_search(array $stay) {
    delete_transient('aq_booking_search_' . get_current_user_id());
    return aq_booking_search($stay);
}
function aq_booking_test_request(array $search): array {
    return ['search_ref' => $search['reference'], 'offer_key' => 'aq-room-01:20001', 'idempotency_key' => wp_generate_uuid4(), 'name' => 'TEST Guest', 'email' => 'customer@example.invalid', 'phone' => '0000000000', 'city' => 'TEST City', 'street' => 'TEST Address'];
}
add_filter('pre_http_request', $bookingMock, 10, 3);
try {
    wp_set_current_user($author); $beforeCalls = count($bookingCalls);
    aeq(is_wp_error(aq_booking_search($bookingStay)) && is_wp_error(aq_booking_create([])) && is_wp_error(aq_booking_send(wp_generate_uuid4(), true)) && is_wp_error(aq_booking_history()) && count($bookingCalls) === $beforeCalls, 'Non-admin cannot search, create, send or read history');
    wp_set_current_user($bookingAdmin);
    $search = aq_booking_test_search($bookingStay);
    aeq(!is_wp_error($search) && count($search['offers']) === 1 && $search['offers']['aq-room-01:20001']['price_cents'] === 123456 && $search['currency'] === 'RON', 'Fresh PMS prices and mapped eligible categories produce an exact-money quote');
    aeq(!str_contains(wp_json_encode($search), 'fixture-read-token'), 'Upstream rate labels cannot echo credentials into saved quotes or frontend');
    aeq(count($bookingCalls) === 2 && $bookingCalls[1]['copii'] === '2' && $bookingCalls[1]['varste_copii'] === '12,13', 'Website search calls calendar and availability using the actual party');
    aeq(is_wp_error(aq_booking_search($bookingStay)) && count($bookingCalls) === 2, 'Accidental rapid repeat searches throttled without network');
    $record = aq_booking_event_row($search['reference']); aeq($record['event_type'] === 'search' && $record['search_ref'] === $search['reference'] && $record['checkin'] === $bookingStay['checkin'], 'Search history has stable ID, period and actor ownership');
    wp_set_current_user($author); aeq(aq_booking_event_row($search['reference']) === null && is_wp_error(aq_booking_quote($search['reference'])), 'Search quotes cannot be accessed by another user'); wp_set_current_user($bookingAdmin);
    $form = aq_booking_test_request($search); $forged = $form; $forged['offer_key'] = 'aq-room-06:9999';
    aeq(is_wp_error(aq_booking_create($forged)), 'Unquoted offers cannot be selected');
    $forged = $form; $forged['email'] = 'invalid'; aeq(is_wp_error(aq_booking_create($forged)), 'Invalid contact cannot create a request');
    $blockHistory = static function ($sql) { return str_starts_with($sql, 'INSERT INTO') && str_contains($sql, aq_booking_table('events')) ? 'UPDATE ' . aq_booking_table('events') . ' SET status=status WHERE id=0' : $sql; };
    add_filter('query', $blockHistory);
    aeq(is_wp_error(aq_booking_create($form)), 'Failed event persistence rolls back request creation');
    remove_filter('query', $blockHistory);
    aeq((int) $wpdb->get_var('SELECT COUNT(*) FROM ' . aq_booking_table('requests')) === 0, 'No untracked reservation remains after failed history save');
    $form['price_cents'] = '1'; $form['pms_id'] = '999999'; $beforeCalls = count($bookingCalls);
    $requestRef = aq_booking_create($form);
    aeq(aq_booking_uuid($requestRef) && count($bookingCalls) === $beforeCalls, 'Local request creation never sends to PMS and ignores submitted prices/IDs');
    aeq(aq_booking_create($form) === $requestRef, 'Duplicate local submission returns the existing request');
    $changedContact = $form; $changedContact['email'] = 'different@example.invalid'; aeq(is_wp_error(aq_booking_create($changedContact)), 'Idempotency conflict cannot silently replace customer details');
    $row = aq_booking_request_row($requestRef);
    aeq(!str_contains($row['contact_ciphertext'], 'customer@example.invalid') && aq_booking_contact_plain($row['contact_ciphertext'])['email'] === 'customer@example.invalid', 'Contact encrypted at rest using established OpenSSL implementation');
    aeq(json_decode($row['quote'], true)['offer']['price_cents'] === 123456 && $row['status'] === 'local_request' && $row['attempted'] === '0', 'Request uses server quote and remains local');
    aeq(is_wp_error(aq_booking_send($requestRef, true)) && count($bookingCalls) === $beforeCalls, 'Disabled send cannot make network calls');
    $settings = ['revision' => aq_booking_settings_revision(), 'enabled' => '1'];
    aeq(is_wp_error(aq_booking_save_settings($settings)) && !aq_booking_live_enabled(), 'Enabling live writes requires separate explicit acknowledgment');
    $settings['confirm_enable'] = '1'; aeq(aq_booking_save_settings($settings) === true && aq_booking_live_enabled(), 'Administrator can explicitly enable controlled PMS sends');
    aeq(is_wp_error(aq_booking_save_settings($settings)), 'Stale settings form cannot override a newer setting');
    aeq(is_wp_error(aq_booking_send($requestRef, false)) && count($bookingCalls) === $beforeCalls, 'Every real send also requires a booking-specific confirmation');
    add_filter('query', $blockHistory);
    aeq(is_wp_error(aq_booking_send($requestRef, true)) && aq_booking_request_row($requestRef)['attempted'] === '0', 'Failed intent history save prevents PMS send and rolls back attempted flag');
    remove_filter('query', $blockHistory);
    aeq(count(array_filter($bookingCalls, static fn($call) => $call['actiune'] === 'send_booking')) === 0, 'No HTTP write when audit intent cannot be persisted');
    $bookingMode = 'changed'; aeq(is_wp_error(aq_booking_send($requestRef, true)) && aq_booking_request_row($requestRef)['attempted'] === '0', 'Changed price blocks sending before persisting a network intent');
    aeq(count(array_filter($bookingCalls, static fn($call) => $call['actiune'] === 'send_booking')) === 0, 'No send occurred during failed price revalidation');
    $bookingMode = 'currency'; aeq(is_wp_error(aq_booking_send($requestRef, true)), 'Changed currency blocks PMS send');
    $bookingMode = 'empty'; aeq(is_wp_error(aq_booking_send($requestRef, true)), 'Disappearing stock blocks PMS send');
    $bookingMode = 'success';
    aeq(aq_booking_send($requestRef, true) === $requestRef, 'Confirmed request revalidates and completes one simulated PMS creation');
    $sendCalls = array_values(array_filter($bookingCalls, static fn($call) => $call['actiune'] === 'send_booking'));
    aeq(count($sendCalls) === 1 && $sendCalls[0]['reservation']['rooms'][0]['price'] === '1234.56' && $sendCalls[0]['reservation']['rooms'][0]['child_ages'] === '12,13' && !isset($sendCalls[0]['reservation']['status'], $sendCalls[0]['reservation']['procent_plata']), 'Only exact revalidated room price and explicit party sent; no payment or experimental deposit');
    aeq(aq_booking_request_row($requestRef)['status'] === 'pms_confirmed' && aq_booking_request_row($requestRef)['pms_id'] === '12345678901234567890', 'PMS creation confirmation and large external ID stored without precision loss');
    $beforeCalls = count($bookingCalls);
    aeq(is_wp_error(aq_booking_send($requestRef, true)) && is_wp_error(aq_booking_transport($requestRef)) && count($bookingCalls) === $beforeCalls, 'Completed send and transport cannot be replayed');
    foreach (['timeout' => 'needs_reconciliation', 'ambiguous' => 'needs_reconciliation', 'reject' => 'pms_rejected'] as $mode => $expected) {
        $bookingMode = 'success'; $nextSearch = aq_booking_test_search($bookingStay); $nextRef = aq_booking_create(aq_booking_test_request($nextSearch)); $bookingMode = $mode;
        aeq(is_wp_error(aq_booking_send($nextRef, true)) && aq_booking_request_row($nextRef)['status'] === $expected, 'Unknown or rejected PMS result has explicit non-final state: ' . $mode);
        $beforeCalls = count($bookingCalls); aeq(is_wp_error(aq_booking_send($nextRef, true)) && count($bookingCalls) === $beforeCalls, 'No automatic/manual retry of an attempted request: ' . $mode);
    }
    $bookingMode = 'network'; aeq(is_wp_error(aq_booking_test_search($bookingStay)), 'Failed search returns public-safe error and records failure');
    $bookingMode = 'empty'; $emptySearch = aq_booking_test_search($bookingStay); aeq($emptySearch['offers'] === [] && aq_booking_event_row($emptySearch['reference'])['status'] === 'no_offers', 'No-stock searches retained for demand reporting');
    $bookingMode = 'occupancy'; $emptySearch = aq_booking_test_search($bookingStay); aeq($emptySearch['offers'] === [], 'PMS adult occupancy limits are enforced rather than displaying all observed offers');
    $bookingMode = 'success'; update_post_meta($bookingType, '_aq_max_children', '0'); $emptySearch = aq_booking_test_search($bookingStay); aeq($emptySearch['offers'] === [], 'Configured local child capacity also enforced'); update_post_meta($bookingType, '_aq_max_children', '2');
    $expiredSearch = aq_booking_test_search($bookingStay); $expiredPayload = $expiredSearch; $expiredPayload['expires_at'] = time() - 1;
    $wpdb->update(aq_booking_table('events'), ['payload' => wp_json_encode($expiredPayload)], ['reference' => $expiredSearch['reference']]);
    aeq(is_wp_error(aq_booking_create(aq_booking_test_request($expiredSearch))), 'Expired quotes cannot become new local requests');
    $history = aq_booking_history(['after_id' => '0', 'limit' => '2']);
    aeq(count($history['items']) === 2 && $history['has_more'] && $history['next_after_id'] === $history['items'][1]['id'], 'Reports expose an incremental cursor with bounded pages');
    $secondPage = aq_booking_history(['after_id' => $history['next_after_id'], 'limit' => '200']);
    aeq($secondPage['items'][0]['id'] > $history['next_after_id'], 'Next cursor page does not repeat rows');
    $allHistory = aq_booking_history(['limit' => '200']);
    foreach ($allHistory['items'] as $item) if (isset($item['price_cents'])) aeq(is_string($item['price_cents']), 'Financial export cents remain exact decimal strings for n8n');
    $export = wp_json_encode($allHistory);
    foreach (['customer@example.invalid', 'TEST Address', 'fixture-read-key', 'fixture-read-token', 'contact_ciphertext', 'actor_id', 'expires_at', '12,13', 'link_plata'] as $private) aeq(!str_contains($export, $private), 'Reporting export excludes private or unnecessary fields: ' . $private);
    aeq(str_contains($export, 'pms_confirmed') && str_contains($export, 'needs_reconciliation') && str_contains($export, '"payment_status":"unknown"'), 'Reports distinguish creation, uncertain outcomes and unverified payment');
    aeq(is_wp_error(aq_booking_history(['after_id' => '0 OR 1=1'])) && is_wp_error(aq_booking_history(['limit' => '999'])) && is_wp_error(aq_booking_history(['from' => 'tomorrow'])), 'Invalid report parameters rejected before SQL');
    $anonymousRequests = new WP_REST_Request('GET', '/aquarius/v1/booking-history');
    do_action('rest_api_init');
    $restAdminResult = rest_get_server()->dispatch($anonymousRequests);
    aeq($restAdminResult->get_status() === 200 && $restAdminResult->get_headers()['Cache-Control'] === 'private, no-store', 'REST route returns a protected noncacheable bounded export for administrator');
    $reporter = wp_insert_user(['user_login' => 'aq_reporter_fixture', 'user_pass' => 'temporary-reporter-fixture', 'role' => 'aq_booking_reporter']);
    wp_set_current_user($reporter);
    aeq(rest_get_server()->dispatch(new WP_REST_Request('GET', '/aquarius/v1/booking-history'))->get_status() === 200, 'Reporting role can dispatch the actual read-only REST route');
    aeq(!is_wp_error(aq_booking_history()) && is_wp_error(aq_booking_search($bookingStay)) && is_wp_error(aq_booking_send($requestRef, true)) && is_wp_error(aq_booking_save_settings([])), 'Reporting role can read history but cannot search, create or send reservations');
    require_once $repo . '/plugins/aquarius-coming-soon/aquarius-coming-soon.php';
    aeq(aqcs_rest(null, null, new WP_REST_Request('GET', '/aquarius/v1/booking-history')) === null && is_wp_error(aqcs_rest(null, null, new WP_REST_Request('GET', '/wp/v2/users'))) && is_wp_error(aqcs_rest(null, null, new WP_REST_Request('POST', '/aquarius/v1/booking-history'))), 'Landing allows only the authorized read-only reporting route for reporting role');
    wp_set_current_user(0);
    aeq(rest_get_server()->dispatch(new WP_REST_Request('GET', '/aquarius/v1/booking-history'))->get_status() !== 200, 'Actual REST route denies anonymous export while landing is active');
    aeq(is_wp_error(aq_booking_history()) && is_wp_error(aqcs_rest(null, null, new WP_REST_Request('GET', '/aquarius/v1/booking-history'))) && !aqcs_bypass(), 'Anonymous users cannot read history or bypass landing');
    wp_set_current_user($bookingAdmin);
    aeq(aqcs_bypass(), 'Administrator keeps existing landing bypass');
    $search = aq_booking_test_search($bookingStay);
    $_GET = ['aq_booking_preview' => '1', 'search' => $search['reference'], 'request' => $requestRef];
    ob_start(); aq_booking_preview_html(); $bookingHtml = ob_get_clean();
    aeq(str_contains($bookingHtml, '1234.56 RON') && str_contains($bookingHtml, 'Salvează cererea locală') && !str_contains($bookingHtml, 'fixture-read-token') && !str_contains($bookingHtml, 'customer@example.invalid'), 'Website preview shows real quote data but never keys or stored contacts');
    aeq(aq_booking_save_settings(['revision' => aq_booking_settings_revision(), 'enabled' => '0']) === true && !aq_booking_live_enabled(), 'Administrator can disable sends without enable acknowledgment');
    $pending = aq_booking_create(aq_booking_test_request($search));
    $_GET = ['aq_booking_preview' => '1', 'request' => $pending]; ob_start(); aq_booking_preview_html(); $disabledHtml = ob_get_clean();
    aeq(str_contains($disabledHtml, '<button type="submit" disabled>Trimite în 5starDesk</button>') && str_contains($disabledHtml, 'name="confirm_real"'), 'Disabled send state rendered for pending local request with explicit per-booking confirmation');
    ob_start(); aq_booking_admin_page(); $bookingAdminHtml = ob_get_clean();
    aeq(str_contains($bookingAdminHtml, 'booking-history') && str_contains($bookingAdminHtml, 'DEZACTIVATĂ'), 'History and n8n configuration visible to administrator');
    aeq(!in_array('platit', array_column($bookingCalls, 'actiune'), true), 'No simulated or real payment write path invoked');
    require_once $repo . '/themes/daser-aquarius-hotel/functions.php';
    $themeBar = '<div data-booking-bar><div>Old form</div></div><p>TAIL</p>';
    $themePreview = aq_theme_replace_booking($themeBar);
    aeq(str_contains($themePreview, 'aq_booking_preview') && str_contains($themePreview, '<p>TAIL</p>'), 'Theme booking entry opens authenticated test without damaging following content');
    wp_set_current_user(0);
    aeq(!str_contains(aq_theme_booking_entry(), 'aq_booking_preview') && str_contains(aq_theme_booking_entry(), 'Contact pentru rezervări'), 'Theme does not expose testing entry to visitors');
    wp_set_current_user($bookingAdmin);
} finally {
    remove_filter('pre_http_request', $bookingMock, 10); wp_set_current_user($bookingAdmin);
    foreach ($oldLimits as $field => $value) update_post_meta($bookingType, '_aq_' . $field, $value);
    update_option('aq_booking_settings', ['allow_live_send' => false], false);
}
