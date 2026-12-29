<?php
if (DB_NAME !== 'aquarius_laravel_test' || DB_USER !== 'aquarius_test' || $wpdb->prefix !== 'aq_editor_test_') throw new RuntimeException('Invalid booking fixture');
aq_booking_install();
aq_booking_terms_install();
aeq(get_option('aq_booking_schema') === '2' && get_role('aq_booking_reporter')->has_cap('aq_read_booking_reports'), 'Booking tables and least-privilege reporting role installed without touching existing content');
require __DIR__ . '/booking-crib-cases.php';
require __DIR__ . '/booking-payment-link-cases.php';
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
$previousPricing = get_option('aq_pricing', []);
$bookingPricing = [
    'starts_on' => $bookingStay['checkin'],
    'ends_on' => $bookingStay['checkin'],
    'room_rates' => ['aq-room-01' => ['amount' => '650.25', 'currency' => 'RON']],
    'children' => [['min' => 12, 'max' => 13, 'amount' => '42.37', 'unit' => 'night']],
];
update_option('aq_pricing', $bookingPricing, false);
$bookingMode = 'success'; $bookingCalls = [];
$bookingMock = static function ($pre, $args, $url) use (&$bookingMode, &$bookingCalls, $bookingStay) {
    if ($url !== 'https://www.5stardesk.com/apih.php') throw new RuntimeException('Unexpected booking URL');
    $body = json_decode($args['body'], true); $bookingCalls[] = $body;
    if ($body['actiune'] === 'send_booking') {
        if ($bookingMode === 'timeout') return new WP_Error('timeout', 'private fixture-read-token customer@example.invalid');
        if ($bookingMode === 'reject') return ['response' => ['code' => 200], 'body' => '{"ok":false,"mesaj":"private fixture-read-token"}'];
        if ($bookingMode === 'ambiguous') return ['response' => ['code' => 200], 'body' => '{"ok":true}'];
        if ($bookingMode === 'payment') return ['response' => ['code' => 200], 'body' => '{"ok":true,"id_rezervare":594,"link_plata":"https://secure.euplatesc.ro/pay?ref=test-only"}'];
        return ['response' => ['code' => 200], 'body' => '{"ok":true,"id_rezervare":12345678901234567890,"link_plata":"https://example.invalid/private"}'];
    }
    if ($bookingMode === 'network') return new WP_Error('timeout', 'private fixture-read-token');
    if ($body['actiune'] === 'get_calendar') return ['response' => ['code' => 200], 'body' => wp_json_encode(['ok' => true, 'moneda' => $bookingMode === 'currency' ? 'EUR' : 'RON', 'disp' => ['TEST calendar deluxe' => [$bookingStay['checkin'] => 2]], 'pret_minim' => []])];
    if ($body['actiune'] !== 'get_avail') throw new RuntimeException('Unexpected PMS write');
    $offer = [
        'id_camera' => 12387, 'id_rateplan' => 20001, 'nume_camera' => 'TÉST calendar deluxe',
        'nume_rateplan' => 'TEST plan fixture-read-token',
        'pret_camera' => $bookingMode === 'changed' ? '9999.99' : '1234.56',
        'numar_camere' => $bookingMode === 'empty' ? 0 : ($bookingMode === 'last' ? 1 : 2),
        'ocupare_min' => 4, 'ocupare_max' => $bookingMode === 'occupancy' ? 1 : 2,
        'ocupare_max_total' => 4, 'ocupare_standard' => 2,
    ];
    if ($bookingMode === 'no_pms_price') unset($offer['pret_camera']);
    $offers = [$offer];
    if ($bookingMode === 'alternative' || $bookingMode === 'ambiguous_plan') {
        $offers[] = array_replace($offer, ['id_rateplan' => 777, 'nume_rateplan' => $bookingMode === 'alternative' ? 'Standard' : 'Flexibil']);
    }
    return ['response' => ['code' => 200], 'body' => wp_json_encode(['camere' => $offers])];
};
function aq_booking_test_search(array $stay) {
    delete_transient('aq_booking_search_' . get_current_user_id());
    return aq_booking_search($stay);
}
function aq_booking_test_request(array $search): array {
    return ['search_ref' => $search['reference'], 'offer_key' => 'aq-room-01', 'idempotency_key' => wp_generate_uuid4(), 'name' => 'TEST Guest', 'email' => 'customer@example.invalid', 'phone' => '0000000000', 'city' => 'TEST City', 'street' => 'TEST Address', 'country' => 'România', 'billing_type' => 'person', 'reviewed' => '1'];
}
add_filter('pre_http_request', $bookingMock, 10, 3);
try {
    wp_set_current_user($author); $beforeCalls = count($bookingCalls);
    aeq(is_wp_error(aq_booking_search($bookingStay)) && is_wp_error(aq_booking_create([])) && is_wp_error(aq_booking_send(wp_generate_uuid4(), true)) && is_wp_error(aq_booking_history()) && count($bookingCalls) === $beforeCalls, 'Non-admin cannot search, create, send or read history');
    wp_set_current_user($bookingAdmin);
    $search = aq_booking_test_search($bookingStay);
    aeq(!is_wp_error($search) && count($search['offers']) === 1 && $search['offers']['aq-room-01']['price_cents'] === 73499 && $search['currency'] === 'RON', 'A mapped calendar category uses the local rate despite a different PMS representative, price and misleading minimum');
    aeq(!str_contains(wp_json_encode($search), 'fixture-read-token'), 'Upstream rate labels cannot echo credentials into saved quotes or frontend');
    aeq(count($bookingCalls) === 2 && $bookingCalls[1]['copii'] === '2' && $bookingCalls[1]['varste_copii'] === '12,13', 'Website search calls calendar and availability using the actual party');
    aeq(is_wp_error(aq_booking_search($bookingStay)) && count($bookingCalls) === 2, 'Accidental rapid repeat searches throttled without network');
    $record = aq_booking_event_row($search['reference']); aeq($record['event_type'] === 'search' && $record['search_ref'] === $search['reference'] && $record['checkin'] === $bookingStay['checkin'], 'Search history has stable ID, period and actor ownership');
    wp_set_current_user($author); aeq(aq_booking_event_row($search['reference']) === null && is_wp_error(aq_booking_quote($search['reference'])), 'Search quotes cannot be accessed by another user'); wp_set_current_user($bookingAdmin);
    $form = aq_booking_test_request($search); $forged = $form; $forged['offer_key'] = 'aq-room-06:9999';
    aeq(is_wp_error(aq_booking_create($forged)), 'Unquoted offers cannot be selected');
    $forged = $form; $forged['email'] = 'invalid'; aeq(is_wp_error(aq_booking_create($forged)), 'Invalid contact cannot create a request');
    foreach ([['reviewed' => '0'], ['billing_type' => 'company'], ['country' => ''], ['street' => ' '], ['services' => ['unknown']], ['cots' => '1'], ['phone' => '---------']] as $invalid) {
        aeq(is_wp_error(aq_booking_create(array_replace($form, $invalid))), 'Invalid billing, requests, phone or missing review must prevent saving');
    }
    $company = aq_booking_details(array_replace($form, ['billing_type' => 'company', 'billing_name' => 'TEST Company', 'tax_id' => 'TEST123', 'notes' => 'TEST Notes']), $search['stay']);
    $pmsDetails = aq_booking_pms_contact($company);
    aeq(str_contains($pmsDetails['notes'], 'TEST Company') && str_contains($pmsDetails['notes'], 'TEST123') && str_contains($pmsDetails['notes'], 'TEST Notes') && !isset($pmsDetails['tax_id']), 'Company billing is sent only in the supported notes field');
    $extras = aq_booking_services();
    if ($extras) {
        $extra = aq_booking_details($form + ['services' => [array_key_first($extras)]], $search['stay']);
        aeq(str_contains(aq_booking_pms_contact($extra)['notes'], reset($extras)), 'Selected services are reception requests, unrelated to the accommodation price');
    }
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
    aeq(json_decode($row['quote'], true)['offer']['price_cents'] === 73499 && $row['status'] === 'local_request' && $row['attempted'] === '0', 'Request uses server quote and remains local');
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
    $editedPricing = $bookingPricing;
    $editedPricing['room_rates']['aq-room-01']['amount'] = '700.00';
    update_option('aq_pricing', $editedPricing, false);
    aeq(is_wp_error(aq_booking_send($requestRef, true)) && aq_booking_request_row($requestRef)['attempted'] === '0', 'Changed WordPress tariff invalidates old quote before sending');
    aeq(count(array_filter($bookingCalls, static fn($call) => $call['actiune'] === 'send_booking')) === 0, 'No send occurred with a stale local price');
    update_option('aq_pricing', $bookingPricing, false);
    $bookingMode = 'currency'; aeq(is_wp_error(aq_booking_send($requestRef, true)), 'Changed currency blocks PMS send');
    $bookingMode = 'empty'; aeq(is_wp_error(aq_booking_send($requestRef, true)), 'Disappearing stock blocks PMS send');
    $bookingMode = 'changed';
    aeq(aq_booking_send($requestRef, true) === $requestRef, 'A PMS price change does not prevent a verified WordPress-priced booking');
    $sendCalls = array_values(array_filter($bookingCalls, static fn($call) => $call['actiune'] === 'send_booking'));
    aeq(count($sendCalls) === 1 && $sendCalls[0]['reservation']['rooms'][0]['id'] === '12387' && $sendCalls[0]['reservation']['rooms'][0]['price'] === '734.99' && $sendCalls[0]['reservation']['rooms'][0]['child_ages'] === '12,13' && !isset($sendCalls[0]['reservation']['status']) && !isset($sendCalls[0]['reservation']['procent_plata']) && !isset($sendCalls[0]['reservation']['rooms'][0]['procent_plata']), 'Only exact revalidated room price and explicit party sent; no payment or experimental deposit');
    aeq(aq_booking_request_row($requestRef)['status'] === 'pms_confirmed' && aq_booking_request_row($requestRef)['pms_id'] === '12345678901234567890', 'PMS creation confirmation and large external ID stored without precision loss');
    $beforeCalls = count($bookingCalls);
    aeq(is_wp_error(aq_booking_send($requestRef, true)) && is_wp_error(aq_booking_transport($requestRef)) && count($bookingCalls) === $beforeCalls, 'Completed send and transport cannot be replayed');
    foreach (['timeout' => 'needs_reconciliation', 'ambiguous' => 'needs_reconciliation', 'reject' => 'pms_rejected'] as $mode => $expected) {
        $bookingMode = 'success'; $nextSearch = aq_booking_test_search($bookingStay); $nextRef = aq_booking_create(aq_booking_test_request($nextSearch)); $bookingMode = $mode;
        aeq(is_wp_error(aq_booking_send($nextRef, true)) && aq_booking_request_row($nextRef)['status'] === $expected, 'Unknown or rejected PMS result has explicit non-final state: ' . $mode);
        $beforeCalls = count($bookingCalls); aeq(is_wp_error(aq_booking_send($nextRef, true)) && count($bookingCalls) === $beforeCalls, 'No automatic/manual retry of an attempted request: ' . $mode);
    }
    require __DIR__ . '/booking-group-flow.php';
    require __DIR__ . '/booking-direct-cases.php';
    $bookingMode = 'network'; aeq(is_wp_error(aq_booking_test_search($bookingStay)), 'Failed search returns public-safe error and records failure');
    $bookingMode = 'empty'; $emptySearch = aq_booking_test_search($bookingStay); aeq($emptySearch['offers'] === [] && aq_booking_event_row($emptySearch['reference'])['status'] === 'no_offers', 'No-stock searches retained for demand reporting');
    $bookingMode = 'occupancy'; $emptySearch = aq_booking_test_search($bookingStay); aeq($emptySearch['offers'] === [], 'PMS adult occupancy limits are enforced rather than displaying all observed offers');
    aeq($emptySearch['excluded'][0]['reason'] === 'pms_max_adults' && $emptySearch['excluded'][0]['limit'] === 1, 'Search explains which returned offer failed the PMS capacity limit');
    set_transient('aq_booking_notice_' . get_current_user_id(), ['message' => 'TEST rezultat căutare', 'search_ref' => $emptySearch['reference']], 60);
    $_GET = ['aq_booking_preview' => '1'];
    ob_start(); aq_booking_page_html(); $excludedHtml = ob_get_clean();
    aeq(str_contains($excludedHtml, 'Oferte primite: 1') && str_contains($excludedHtml, 'Limita maximă de adulți din 5starDesk este 1.') && !str_contains($excludedHtml, 'fixture-read-token') && !str_contains($excludedHtml, 'name="offer_key"'), 'Result survives missing redirect query and explains the excluded offer without making it selectable');
    $bookingMode = 'success';
    $originalMappings = get_option('aq_channel_mappings');
    $unconfirmed = $originalMappings;
    unset($unconfirmed['aq-room-01']);
    update_option('aq_channel_mappings', $unconfirmed, false);
    $unmappedSearch = aq_booking_test_search($bookingStay);
    aeq($unmappedSearch['excluded'][0]['reason'] === 'mapping' && $unmappedSearch['offer_count'] === 0, 'Missing category associations are distinguished from sold-out offers');
    update_option('aq_channel_mappings', $originalMappings, false);
    $bookingMode = 'alternative'; $alternatives = aq_booking_test_search($bookingStay);
    aeq($alternatives['offer_count'] === 1 && $alternatives['offers']['aq-room-01']['rate_id'] === '777' && $alternatives['offers']['aq-room-01']['price_cents'] === 73499, 'Single Standard plan is resolved internally when multiple options exist');
    $bookingMode = 'ambiguous_plan'; $ambiguousPlans = aq_booking_test_search($bookingStay);
    aeq($ambiguousPlans['offer_count'] === 0 && $ambiguousPlans['excluded'][0]['reason'] === 'pms_ambiguous', 'Ambiguous provider alternatives do not yield an arbitrary reservation route');
    $bookingMode = 'no_pms_price'; $noPmsPrice = aq_booking_test_search($bookingStay);
    aeq($noPmsPrice['offers']['aq-room-01']['price_cents'] === 73499, 'Availability can produce a local quote even with no provider price');
    $noLocalPrice = $bookingPricing;
    $noLocalPrice['room_rates'] = [];
    update_option('aq_pricing', $noLocalPrice, false);
    $withoutRates = aq_booking_test_search($bookingStay);
    aeq($withoutRates['offer_count'] === 0 && $withoutRates['excluded'][0]['reason'] === 'aq_booking_rate_missing', 'Unconfigured periods or rates never fall back to PMS money');
    ob_start(); aq_booking_excluded_html($withoutRates['excluded'], true); $rateNotice = ob_get_clean();
    aeq(str_contains($rateNotice, 'Lipsește tariful acestei categorii'), 'Missing amount is distinct from a missing validity period');
    $outsidePeriod = $bookingPricing;
    $outsidePeriod['ends_on'] = $bookingToday->format('Y-m-d');
    update_option('aq_pricing', $outsidePeriod, false);
    $groupNoRates = aq_booking_test_search(array_replace($bookingStay, ['adults' => '4', 'preferred_rooms' => '2']));
    ob_start(); aq_booking_excluded_html($groupNoRates['excluded'], true); $periodNotice = ob_get_clean();
    aeq(!$groupNoRates['offers'] && str_contains($periodNotice, 'Perioada tarifului WordPress'), 'A group cannot be booked outside the rate period even with remaining stock');
    update_option('aq_pricing', $bookingPricing, false);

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
    ob_start(); aq_booking_page_html(); $bookingHtml = ob_get_clean();
    aeq(str_contains($bookingHtml, '734.99 RON') && str_contains($bookingHtml, 'Rezervă acum') && !str_contains($bookingHtml, 'fixture-read-token') && !str_contains($bookingHtml, 'customer@example.invalid'), 'Website preview shows real quote data but never keys or stored contacts');
    aeq(aq_booking_save_settings(['revision' => aq_booking_settings_revision(), 'enabled' => '0']) === true && !aq_booking_live_enabled(), 'Administrator can disable sends without enable acknowledgment');
    $pending = aq_booking_create(aq_booking_test_request($search));
    $_GET = ['aq_booking_preview' => '1', 'request' => $pending]; ob_start(); aq_booking_page_html(); $disabledHtml = ob_get_clean();
    aeq(str_contains($disabledHtml, '<button type="submit" disabled>Rezervă acum</button>') && str_contains($disabledHtml, 'name="confirm_real"'), 'Disabled send state rendered for pending local request with explicit per-booking confirmation');
    aeq(str_contains($disabledHtml, 'Cererea salvată') && str_contains($disabledHtml, $bookingStay['checkin'] . ' — ' . $bookingStay['checkout']) && str_contains($disabledHtml, '734.99 RON'), 'Review page includes stay, category and quoted price before confirming a real booking');
    aeq(str_contains($bookingHtml, 'Confirmată în 5starDesk') && str_contains($bookingHtml, '12345678901234567890'), 'Confirmed reservation exposes the PMS confirmation number in the themed flow');
    ob_start(); aq_booking_admin_page(); $bookingAdminHtml = ob_get_clean();
    aeq(str_contains($bookingAdminHtml, 'booking-history') && str_contains($bookingAdminHtml, 'DEZACTIVATĂ'), 'History and n8n configuration visible to administrator');
    aeq(!in_array('platit', array_column($bookingCalls, 'actiune'), true), 'No simulated or real payment write path invoked');
    require_once $repo . '/themes/daser-aquarius-hotel/functions.php';
    $aboutFixture = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'despre-hotel',
        'post_title' => 'Prezentarea test', 'post_content' => '<main id="continut"><h1>Prezentarea test</h1><p>Textul paginii despre hotel.</p></main>']);
    update_post_meta($aboutFixture, '_aq_imported_layout', 1);
    $contactFixture = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'contact',
        'post_title' => 'Contact test', 'post_content' => '<p>Textul personalizat de contact.</p>']);
    $originalQuery = $wp_query;
    $wp_query = new WP_Query(['page_id' => $contactFixture]);
    ob_start();
    require $repo . '/themes/daser-aquarius-hotel/about-contact.php';
    $combinedPage = ob_get_clean();
    $wp_query = $originalQuery;
    aeq(substr_count($combinedPage, '<main') === 1 && substr_count($combinedPage, '<h1>') === 1 &&
        str_contains($combinedPage, 'Textul paginii despre hotel.') && str_contains($combinedPage, 'Textul personalizat de contact.') &&
        str_contains($combinedPage, 'Contact și operator'), 'Unified contact renders both editable sources and hotel contact details');
    wp_delete_post($contactFixture, true);
    wp_delete_post($aboutFixture, true);
    $oldPermalink = get_option('permalink_structure');
    update_option('permalink_structure', '/%postname%/');
    $themeBar = '<div data-booking-bar><div>Old form</div></div><p>TAIL</p>';
    $themeBooking = aq_theme_replace_booking($themeBar);
    $fixtures = json_decode(file_get_contents($repo . '/plugins/aquarius-hotel/data/pages.json'), true);
    $homepage = array_values(array_filter($fixtures, static fn($page) => $page['path'] === '/'))[0]['html'];
    $homeSearch = aq_theme_html($homepage);
    aeq(substr_count($homeSearch, 'id="aq-stay-search"') === 1 && !str_contains($homeSearch, 'data-booking-bar') && str_contains($homeSearch, 'name="preferred_rooms"'), 'Actual imported homepage renders one live room search');
    aeq(str_contains($themeBooking, 'aq_booking_search') && str_contains($themeBooking, '<p>TAIL</p>') && str_contains(aq_theme_booking_link('Rezervă'), '/rezervare/'), 'Homepage posts the functional search and room buttons link to reservations');
    aeq(aq_booking_is_route('rezervare', []) && !aq_booking_is_route('rezervare/altceva', []) && !aq_booking_is_route('camere', []), 'Only the main reservations path uses the booking renderer');
    $themeHeader = aq_theme_html('<a href="/#rezervare-engine">Rezervă acum</a>');
    aeq(str_contains($themeHeader, '/rezervare/'), 'The theme header reservation button opens the native booking page');
    $wp->request = 'rezervare';
    ob_start(); require $repo . '/themes/daser-aquarius-hotel/footer.php'; $testFooter = ob_get_clean();
    aeq(str_contains($testFooter, 'href="#aq-stay-search"') && str_contains($testFooter, 'aq-mobile-booking'), 'Fixed reservation bar preserves the current search');
    preg_match('/<nav class="aq-mobile-booking".*?<\/nav>/s', $testFooter, $mobileMarkup);
    $testMobile = $mobileMarkup[0];
    $wp_query->is_404 = true;
    $_GET = [];
    aq_booking_route();
    aeq(!$wp_query->is_404 && basename(apply_filters('template_include', 'index.php')) === 'booking-template.php' && apply_filters('document_title_parts', ['title' => 'Inițial'])['title'] === 'Rezervare', 'Normal reservation request selects the WordPress template and title instead of serving a 404');
    $wp->request = '';

    aeq(str_contains(aq_booking_url(['request' => $pending]), '/rezervare/?request=') && aq_booking_preview_url() === aq_booking_url(), 'Form and legacy theme links return to the native page with the reservation reference');
    update_option('permalink_structure', '');
    aeq(str_contains(aq_booking_url(), '?aq_booking=1') && aq_booking_is_route('', ['aq_booking' => '1']), 'Plain permalinks get a functional fallback link');
    update_option('permalink_structure', $oldPermalink);
    wp_set_current_user(0);
    $anonymousLanding = aqcs_html();
    ob_start(); aq_booking_page_html(); $anonymousBooking = ob_get_clean();
    aeq($anonymousBooking === '' && !str_contains($anonymousLanding, 'aq_booking_nonce') && !str_contains($anonymousLanding, 'aq_booking_send'), 'Maintenance landing and anonymous users receive no booking controls');
    aeq(str_contains(aq_theme_booking_entry(), 'Contact pentru rezervări') && !str_contains(aq_theme_booking_entry(), '/rezervare/'), 'Anonymous theme entry leads to the existing contact page');
    wp_set_current_user($bookingAdmin);
} finally {
    remove_filter('pre_http_request', $bookingMock, 10); wp_set_current_user($bookingAdmin);
    foreach ($oldLimits as $field => $value) update_post_meta($bookingType, '_aq_' . $field, $value);
    update_option('aq_booking_settings', ['allow_live_send' => false], false);
    update_option('aq_pricing', $previousPricing, false);
}
