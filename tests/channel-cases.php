<?php
if (DB_NAME !== 'aquarius_laravel_test' || DB_USER !== 'aquarius_test' || $wpdb->prefix !== 'aq_editor_test_') throw new RuntimeException('Invalid channel fixture');
$exact = aq_channel_exact_json('{"price":1234.56,"id":12345678901234567890,"name":"literal 12.34"}');
aeq($exact['price'] === '1234.56' && $exact['id'] === '12345678901234567890' && $exact['name'] === 'literal 12.34', 'PMS JSON preserves decimal money, large IDs and quoted strings exactly');
aeq(is_wp_error(aq_channel_exact_json('{"price":01}')) && is_wp_error(aq_channel_exact_json(str_repeat('x', 2097153))), 'Malformed or oversized PMS JSON rejected');
foreach (['2026-11-01' => '2026-11-01', '01 Nov 2026' => '2026-11-01', '1 Nov 2026' => '2026-11-01', '23 Dec 2026' => '2026-12-23', '29 Feb 2028' => '2028-02-29', '01 JAN 2027' => '2027-01-01'] as $raw => $iso) aeq(aq_channel_calendar_date($raw) === $iso, 'Documented PMS calendar date normalizes: ' . $raw);
foreach (['29 Feb 2027', '31 Apr 2026', 'tomorrow', '01 Foo 2026', '23/12/2026', [], '0000-01-01'] as $raw) aeq(is_wp_error(aq_channel_calendar_date($raw)), 'Invalid or ambiguous calendar date stays rejected');
$calendarStay = ['checkin' => '2026-11-01', 'checkout' => '2026-11-03'];
$calendarData = ['disp' => ['TEST' => ['01 Nov 2026' => '2', '02 Nov 2026' => '0', '03 Nov 2026' => '1']], 'pret_minim' => ['TEST' => ['01 Nov 2026' => '123.45', '2026-11-02' => '0']], 'moneda' => 'RON'];
$parsedCalendar = aq_channel_calendar($calendarData, $calendarStay);
aeq(!is_wp_error($parsedCalendar) && count($parsedCalendar['days']) === 2 && $parsedCalendar['days'][0]['date'] === '2026-11-01' && $parsedCalendar['days'][0]['from_cents'] === 12345 && $parsedCalendar['days'][1]['from_cents'] === 0, 'Provider-formatted calendar and price keys normalize together without losing prices or including checkout');
$withoutPrice = $calendarData; $withoutPrice['pret_minim'] = [];
aeq(aq_channel_calendar($withoutPrice, $calendarStay)['days'][0]['from_cents'] === null, 'Missing provider price stays unknown instead of zero');
$duplicateDate = $calendarData; $duplicateDate['disp']['TEST']['2026-11-01'] = '2';
aeq(is_wp_error(aq_channel_calendar($duplicateDate, $calendarStay)), 'Duplicate normalized availability dates cannot double-count stock');
$duplicatePrice = $calendarData; $duplicatePrice['pret_minim']['TEST']['2026-11-01'] = '999.99';
aeq(is_wp_error(aq_channel_calendar($duplicatePrice, $calendarStay)), 'Ambiguous normalized price dates are rejected rather than silently replaced');
$numericName = ['disp' => [101 => ['01 Nov 2026' => '1']], 'pret_minim' => [], 'moneda' => 'RON'];
aeq(aq_channel_calendar($numericName, $calendarStay)['names'] === ['101'], 'Numeric JSON object names remain literal calendar names, not guessed category IDs');
$defaults = aq_channel_defaults(); aeq(count($defaults) === 13 && count(array_unique(array_column($defaults, 'external_id'))) === 13, 'Thirteen explicit owner-confirmed physical IDs load without guessing');
$types = aq_pricing_types();
foreach ($defaults as $number => $source) {
    $found = get_posts(['post_type' => 'aq_physical_room', 'post_status' => ['publish', 'draft', 'private'], 'meta_key' => '_aq_number', 'meta_value' => (string) $number, 'numberposts' => 1]);
    if (!$found) {
        $id = wp_insert_post(['post_type' => 'aq_physical_room', 'post_status' => 'draft', 'post_title' => 'TEST Camera ' . $number]);
        update_post_meta($id, '_aq_number', (string) $number); update_post_meta($id, '_aq_type_id', (string) $types[$source['type']]['id']);
    }
}
function aq_channel_physical_request(): array {
    return [
        'revision' => aq_channel_mapping_revision(), 'mapping_present' => '1',
        'mapping_scope' => 'physical', 'confirm_mapping' => '1',
        'units' => aq_channel_proposed_units(aq_channel_inventory()),
    ];
}
$request = aq_channel_physical_request(); $units = $request['units'];
aeq(count(array_filter($units, static fn($u) => $u['external_id'] !== '')) === 13 && get_post_meta($room, '_aq_external_id', true) === '', 'Confirmed physical associations are proposals, not automatic metadata writes');
$snapshotGallery = get_post_meta($category, '_aq_gallery', true); $snapshotPricing = get_option('aq_pricing'); $snapshotGeneral = get_option('aq_general'); $snapshotText = get_post($room)->post_content;
$noConfirm = $request; unset($noConfirm['confirm_mapping']);
aeq(is_wp_error(aq_channel_save_mapping($noConfirm)), 'Physical mapping requires explicit administrative confirmation');
$bad = $request; $unitIds = array_keys($bad['units']); $bad['units'][$unitIds[1]]['external_id'] = $bad['units'][$unitIds[0]]['external_id'];
aeq(is_wp_error(aq_channel_save_mapping($bad)), 'Duplicate physical PMS IDs rejected atomically');
$bad = $request; unset($bad['units'][$unitIds[0]]['external_id']);
aeq(is_wp_error(aq_channel_save_mapping($bad)), 'Missing field cannot silently erase a PMS ID');
$block = static fn($value, $object, $key) => $key === '_aq_external_id' ? false : $value;
add_filter('update_post_metadata', $block, 10, 3);
aeq(is_wp_error(aq_channel_save_mapping($request)) && get_post_meta($room, '_aq_external_id', true) === '' && get_option('aq_channel_mapping_original', null) === null, 'Failed mapping write rolls back all associations and snapshot');
remove_filter('update_post_metadata', $block, 10);
aeq(aq_channel_save_mapping($request) === true, 'Confirmed physical mappings save without touching gallery data');
aeq(get_post_meta($room, '_aq_external_id', true) === '12380' && get_post_meta($other, '_aq_external_id', true) === '12379', 'Existing physical room numbers receive the exact confirmed external IDs');
// Reproduce a category association saved by the old combined form before upgrading.
$legacyMappings = ['aq-room-01' => ['representative_id' => '12379', 'rate_id' => '20001', 'calendar_name' => 'TEST calendar deluxe', 'confirmed' => true, 'association_kind' => 'physical']];
update_option('aq_channel_mappings', $legacyMappings, false);
update_post_meta($types['aq-room-01']['id'], '_aq_external_id', '12379');
aeq(aq_channel_effective_mappings()['aq-room-01']['effective_confirmed'] === true && !isset(aq_channel_effective_mappings()['aq-room-02']), 'Earlier confirmed representatives remain readable after simplifying mapping saves');
update_post_meta($room, '_aq_external_id', '12379');
aeq(!aq_channel_effective_mappings()['aq-room-01']['effective_confirmed'], 'Duplicate IDs introduced outside this page invalidate effective mapping');
update_post_meta($room, '_aq_external_id', '12380');
aeq(get_post_meta($category, '_aq_gallery', true) === $snapshotGallery && get_post($room)->post_content === $snapshotText && get_option('aq_pricing') === $snapshotPricing && get_option('aq_general') === $snapshotGeneral, 'Mappings preserve photos, room content, financial settings and general details');
$oldForm = aq_channel_physical_request();
$oldForm['mapping_scope'] = 'legacy';
$oldForm['types'] = ['aq-room-01' => ['representative_id' => '12375']];
aeq(is_wp_error(aq_channel_save_mapping($oldForm)) && get_option('aq_channel_mappings') === $legacyMappings, 'Old combined save cannot modify retained historical associations');
$stale = aq_channel_physical_request(); update_post_meta($room, '_aq_external_id', '999998');
aeq(is_wp_error(aq_channel_save_mapping($stale)), 'Concurrent room edits invalidate an old mapping form');
update_post_meta($room, '_aq_external_id', '12380');
$originalParent = get_post_meta($other, '_aq_type_id', true); update_post_meta($other, '_aq_type_id', (string) $types['aq-room-02']['id']);
aeq(!aq_channel_effective_mappings()['aq-room-01']['effective_confirmed'], 'Moving a physical representative invalidates its effective category mapping');
update_post_meta($other, '_aq_type_id', $originalParent);
$cached = aq_channel_physical_request();
$wpdb->update($wpdb->postmeta, ['meta_value' => '999997'], ['post_id' => $room, 'meta_key' => '_aq_external_id']);
aeq(is_wp_error(aq_channel_save_mapping($cached)) && get_post_meta($room, '_aq_external_id', true) === '999997', 'Locked mapping save refreshes metadata and detects changes outside its request cache');
update_post_meta($room, '_aq_external_id', '12380');
$photoRequest = aq_channel_physical_request(); $newGallery = get_post_meta($room, '_aq_gallery', true); $newGallery[0]['caption'] = 'TEST galerie editată în paralel'; update_post_meta($room, '_aq_gallery', $newGallery);
aeq(aq_channel_save_mapping($photoRequest) === true && get_post_meta($room, '_aq_gallery', true) === $newGallery, 'Parallel gallery edits do not conflict with mapping and cannot be overwritten by it');
$channelConnection = ['revision' => aq_channel_connection_revision(), 'connection_present' => '1', 'read_enabled' => '1', 't' => 'fixture-read-key', 't1' => 'fixture-read-token'];
aeq(aq_channel_save_connection($channelConnection) === true && aq_channel_keys() === ['t' => 'fixture-read-key', 't1' => 'fixture-read-token'], 'Credential setup round trips through the established OpenSSL implementation');
$encrypted = get_option('aq_channel_credentials');
aeq(!str_contains(serialize($encrypted), 'fixture-read-key') && !str_contains(serialize($encrypted), 'fixture-read-token'), 'Credentials are not stored as plaintext options');
$keep = ['revision' => aq_channel_connection_revision(), 'connection_present' => '1', 'read_enabled' => '1', 't' => '', 't1' => ''];
aeq(aq_channel_save_connection($keep) === true && get_option('aq_channel_credentials') === $encrypted, 'Blank password fields retain credentials unchanged');
$corrupt = $encrypted; $corrupt['tag'] = base64_encode(str_repeat('x', 16)); update_option('aq_channel_credentials', $corrupt);
aeq(is_wp_error(aq_channel_keys()), 'Unreadable credential storage fails closed'); update_option('aq_channel_credentials', $encrypted);
$oldConnection = $channelConnection; $oldConnection['t'] = 'different-fixture';
aeq(is_wp_error(aq_channel_save_connection($oldConnection)), 'Stale connection form cannot overwrite saved credentials');
$zone = new DateTimeZone('Europe/Bucharest'); $today = new DateTimeImmutable('today', $zone);
$stay = ['checkin' => $today->format('Y-m-d'), 'checkout' => $today->modify('+1 day')->format('Y-m-d'), 'adults' => '2', 'ages' => '5, 9'];
aeq(aq_channel_stay($stay)['ages'] === [5, 9], 'Diagnostic occupancy is explicit and validated');
$invalidStay = $stay; $invalidStay['checkin'] = $today->modify('-1 day')->format('Y-m-d'); aeq(is_wp_error(aq_channel_stay($invalidStay)), 'Past diagnostic dates are blocked');
$invalidStay = $stay; $invalidStay['checkout'] = $today->modify('+300 days')->format('Y-m-d'); aeq(is_wp_error(aq_channel_stay($invalidStay)), 'Provider calendar horizon is respected');
$invalidStay = $stay; $invalidStay['ages'] = '18'; aeq(is_wp_error(aq_channel_stay($invalidStay)), 'Invalid child ages are blocked before transport');
$httpMode = 'success'; $calls = [];
$mock = static function ($pre, $args, $url) use (&$httpMode, &$calls, $stay) {
    if ($url !== 'https://www.5stardesk.com/apih.php') throw new RuntimeException('Unexpected outbound URL');
    $body = json_decode($args['body'], true); $calls[] = ['url' => $url, 'method' => $body['actiune'], 'body' => $body, 'args' => $args];
    if ($httpMode === 'network') return new WP_Error('timeout', 'fixture-read-token must never enter a report');
    if ($httpMode === 'redirect') return ['response' => ['code' => 302], 'headers' => ['location' => 'https://example.invalid/blocked'], 'body' => 'fixture-read-token'];
    if ($httpMode === 'reject') return ['response' => ['code' => 200], 'body' => '{"ok":"false","mesaj":"fixture-read-key fixture-read-token"}'];
    if ($body['actiune'] === 'get_avail' && str_starts_with($httpMode, 'refusal_')) {
        $reason = match ($httpMode) {
            'refusal_minimum' => 'Sejurul minim este de 2 nopti. fixture-read-token',
            'refusal_auth' => 'Token invalid sau permisiune insuficienta pentru get_avail.',
            'refusal_parameters' => 'Parametrul checkin are format invalid.',
            'refusal_unavailable' => 'Nu exista camere disponibile pentru perioada ceruta.',
            default => 'Solicitarea nu poate fi procesata acum.'
        };
        return ['response' => ['code' => 200], 'body' => wp_json_encode(['ok' => false, 'mesaj' => $reason])];
    }
    if ($body['actiune'] === 'get_avail' && $httpMode === 'invalid_flag') return ['response' => ['code' => 200], 'body' => '{"ok":1,"camere":[]}'];
    $calendarDate = $httpMode === 'provider_dates' ? (new DateTimeImmutable($stay['checkin']))->format('d M Y') : ($httpMode === 'bad_calendar' ? 'invalid-date' : $stay['checkin']);
    if ($body['actiune'] === 'get_calendar') {
        $raw = '{"ok":true,"moneda":"RON","disp":{"TEST calendar deluxe":{' . wp_json_encode($calendarDate) . ':2}}';
        if ($httpMode !== 'calendar_no_prices') $raw .= ',"pret_minim":{"TEST calendar deluxe":{' . wp_json_encode($calendarDate) . ':159.75}}';
        $raw .= ',"secret_echo":"fixture-read-token"}';
    }
    else $raw = '{"camere":[{"id_camera":12379,"id_rateplan":20001,"nume_camera":"TEST fixture-read-token deluxe","nume_rateplan":"TEST plan","pret_camera":1234.56,"numar_camere":2,"ocupare_min":4,"ocupare_max":4,"ocupare_max_total":4,"ocupare_standard":2}],"customer_email":"must-not-be-saved@example.invalid"}';
    return ['response' => ['code' => 200], 'body' => $raw];
};
add_filter('pre_http_request', $mock, 10, 3);
try {
    $report = aq_channel_diagnose($stay);
    aeq(count($calls) === 2 && array_column($calls, 'method') === ['get_calendar', 'get_avail'], 'Diagnostics perform only the two documented read actions');
    aeq($report['offers'][0]['price_cents'] === 123456 && $report['calendar']['days'][0]['from_cents'] === 15975, 'Provider money remains exact through the full transport and normalization path');
    aeq($report['offers'][0]['grouped'] && $report['offers'][0]['limits']['ocupare_min'] === 4 && $report['offers_status'] === 'success', 'Grouped and occupancy-incompatible offers remain observations, not eligible booking offers');
    aeq(!str_contains(serialize(get_option('aq_channel_report')), 'fixture-read-token') && !str_contains(serialize(get_option('aq_channel_report')), 'customer_email') && !str_contains(serialize(get_option('aq_channel_log')), 'fixture-read-key'), 'Reports whitelist fields and redact credential echoes; logs contain no keys or customer data');
    aeq($calls[0]['args']['redirection'] === 0 && $calls[0]['args']['sslverify'] === true && $calls[0]['args']['limit_response_size'] === 2097153 && $calls[0]['args']['timeout'] === 12, 'Transport uses TLS verification, bounded responses, no redirects and finite timeout');
    aeq($calls[1]['body']['copii'] === '2' && $calls[1]['body']['varste_copii'] === '5,9' && $calls[1]['body']['t'] === 'fixture-read-key', 'Only validated scenario and saved credentials are sent');
    $twoAdults = $stay; $twoAdults['ages'] = '';
    $twoAdultReport = aq_channel_diagnose($twoAdults); $lastCall = end($calls);
    aeq($twoAdultReport['offers_status'] === 'success' && $lastCall['body']['adulti'] === '2' && $lastCall['body']['copii'] === '0' && $lastCall['body']['varste_copii'] === '', 'Two-adult no-child scenario sends an explicit zero child count and empty age list');
    foreach (['minimum' => 'minimum_stay', 'auth' => 'authentication', 'parameters' => 'parameters', 'unavailable' => 'unavailable', 'unknown' => 'rejected'] as $mode => $reason) {
        $httpMode = 'refusal_' . $mode; $refusalReport = aq_channel_diagnose($twoAdults);
        aeq($refusalReport['calendar_status'] === 'success' && $refusalReport['offers_status'] === 'aq_channel_pms_' . $reason && $refusalReport['offers'] === [], 'Provider denial stays a denial and is classified without changing the request: ' . $mode);
        aeq(!str_contains(serialize($refusalReport), 'fixture-read-token'), 'Provider denial details never expose the configured token');
    }
    $httpMode = 'refusal_minimum'; $rejectedReport = aq_channel_diagnose($stay);
    aeq(str_contains($rejectedReport['offers_detail'], '2 nopti') && !str_contains($rejectedReport['offers_detail'], 'fixture'), 'Business explanation is bounded and redacted while retaining the useful restriction');
    $_GET = ['page' => 'aq-channel', 'tab' => 'check']; ob_start(); aq_channel_page(); $rejectedHtml = ob_get_clean();
    aeq(str_contains($rejectedHtml, 'Explicație 5starDesk (redactată)') && str_contains($rejectedHtml, 'Scenariu transmis: 2 adulți, 2 copii') && str_contains($rejectedHtml, 'value="5,9"') && !str_contains($rejectedHtml, 'fixture-read'), 'Admin displays the actual requested scenario, retains inputs and explains provider refusal without credential leakage');
    $httpMode = 'invalid_flag'; $flagReport = aq_channel_diagnose($twoAdults);
    aeq($flagReport['offers_status'] === 'aq_channel_status_flag' && $flagReport['offers'] === [], 'Unexpected numeric status flag is distinguished from refusal and never accepted as success');
    $keysForDetail = ['t' => 'fixture-read-key', 't1' => 'fixture-read-token'];
    $detail = aq_channel_provider_detail('<b>Parametru invalid</b> fixture-read-key ' . base64_encode('fixture-read-token') . ' guest@example.invalid https://example.invalid/path?secret=1', $keysForDetail);
    aeq(str_contains($detail, 'Parametru invalid') && !str_contains($detail, 'fixture') && !str_contains($detail, '@') && !str_contains($detail, 'https://') && !str_contains($detail, '<b>'), 'Provider excerpt strips markup and masks known keys, encoded keys, URLs and email addresses');
    aeq(aq_channel_provider_detail('SQLSTATE SELECT confidential FROM private_table', $keysForDetail) === '' && aq_channel_provider_detail('{"t1":"hidden"}', $keysForDetail) === '' && aq_channel_provider_detail(str_repeat('x', 2049), $keysForDetail) === '', 'SQL, raw JSON and oversized provider messages are omitted entirely');
    $httpMode = 'success';
    $beforeCalls = count($calls);
    aeq(is_wp_error(aq_channel_request('send_booking', [])) && is_wp_error(aq_channel_request('platit', [])) && count($calls) === $beforeCalls, 'Booking and payment methods are unconditionally blocked before HTTP');
    $httpMode = 'network'; $error = aq_channel_request('get_calendar', $stay);
    aeq(is_wp_error($error) && !str_contains($error->get_error_message(), 'fixture') && count($calls) === $beforeCalls + 1, 'Timeout is reported safely without automatic retry');
    $httpMode = 'reject'; $error = aq_channel_request('get_calendar', $stay);
    aeq(is_wp_error($error) && !str_contains(serialize($error), 'fixture-read'), 'Provider rejection cannot expose returned credentials');
    $httpMode = 'redirect'; $beforeCalls = count($calls); aeq(is_wp_error(aq_channel_request('get_calendar', $stay)) && count($calls) === $beforeCalls + 1, 'Redirect is refused without forwarding credentials');
    $httpMode = 'success'; $beforeCalls = count($calls); $channelConnectionOnly = aq_channel_diagnose($stay, false);
    aeq(count($calls) === $beforeCalls + 1 && $channelConnectionOnly['offers_status'] === 'not_requested', 'Connection test uses only get_calendar');
    $httpMode = 'provider_dates'; $providerReport = aq_channel_diagnose($stay, false);
    aeq($providerReport['calendar_status'] === 'success' && $providerReport['calendar']['days'][0]['date'] === $stay['checkin'] && $providerReport['calendar']['days'][0]['from_cents'] === 15975, 'Full HTTP regression accepts the provider day-month-name-year calendar format');
    $httpMode = 'bad_calendar'; $badReport = aq_channel_diagnose($stay, false);
    aeq($badReport['calendar_status'] === 'aq_channel_calendar_date' && str_contains($badReport['calendar_error'], 'dată') && $badReport['offers_status'] === 'not_requested', 'Normalization failure exposes a safe, specific reason separately from HTTP success');
    $log = get_option('aq_channel_log'); $lastLog = end($log);
    aeq($lastLog['phase'] === 'validation' && $lastLog['code'] === 'aq_channel_calendar_date', 'Journal explicitly identifies the interpretation phase after successful HTTP');
    $_GET = ['page' => 'aq-channel', 'tab' => 'check']; ob_start(); aq_channel_page(); $failedHtml = ob_get_clean();
    aeq(str_contains($failedHtml, 'o dată din calendar') && str_contains($failedHtml, 'Interpretare') && !str_contains($failedHtml, 'fixture-read-token'), 'Admin shows the useful failure reason without exposing raw provider responses or keys');
    aeq(str_contains($failedHtml, 'Ai verificat doar conexiunea') && !str_contains($failedHtml, 'Nicio ofertă observată'), 'Connection-only test does not misleadingly present an empty offers table');
    $httpMode = 'success';
    $admin = get_current_user_id(); wp_set_current_user($author); $beforeCalls = count($calls);
    aeq(is_wp_error(aq_channel_diagnose($stay)) && is_wp_error(aq_channel_save_mapping(aq_channel_physical_request())) && is_wp_error(aq_channel_save_connection($keep)) && count($calls) === $beforeCalls, 'Non-administrators cannot configure or query the provider'); wp_set_current_user($admin);
    update_option('aq_channel_connection', ['read_enabled' => false]); $beforeCalls = count($calls);
    aeq(is_wp_error(aq_channel_request('get_calendar', $stay)) && count($calls) === $beforeCalls, 'Disabled read mode performs no external calls');
    update_option('aq_channel_connection', ['read_enabled' => true]); $report = aq_channel_diagnose($stay);
    $discovered = aq_channel_discovery();
    aeq($discovered['names'] === ['TEST calendar deluxe'], 'Discovery returns only the exact names from the calendar');
    $beforeMappings = get_option('aq_channel_mappings', []);
    $beforeInventory = aq_channel_inventory();
    $unchecked = $beforeMappings;
    $unchecked['aq-room-01']['confirmed'] = false;
    update_option('aq_channel_mappings', $unchecked, false);
    $legacyCategory = aq_channel_booking_categories()['aq-room-01'];
    aeq($legacyCategory['calendar_name'] === 'TEST calendar deluxe' && in_array('12379', $legacyCategory['offer_ids'], true), 'Saved legacy calendar mappings work without the former confirmation checkbox or requiring a saved rate');
    $httpMode = 'calendar_no_prices';
    $beforeCalls = count($calls);
    $calendarOnly = aq_channel_diagnose($stay, false, false);
    $httpMode = 'success';
    $calendarChoices = aq_channel_discovery();
    aeq($calendarChoices['names'] === ['TEST calendar deluxe'] && $calendarOnly['offers_status'] === 'not_requested' && $calendarOnly['calendar']['days'][0]['from_cents'] === null && count($calls) === $beforeCalls + 1, 'Simple mapping choices come from one calendar read without requiring offers or price fields');
    $selectRequest = [
        'revision' => aq_channel_mapping_revision(), 'discovery_revision' => $calendarChoices['revision'],
        'mapping_present' => '1', 'mapping_scope' => 'categories',
        'types' => array_fill_keys(array_keys($beforeInventory['types']), ['calendar_name' => '']),
    ];
    $selectRequest['types']['aq-room-02']['calendar_name'] = 'TEST calendar deluxe';
    $forged = $selectRequest; $forged['discovery_revision'] = str_repeat('0', 64);
    aeq(is_wp_error(aq_channel_save_mapping($forged)), 'Replaced calendar list invalidates a stale selection');
    $forged = $selectRequest; $forged['types']['aq-room-02']['calendar_name'] = 'Guessed calendar';
    aeq(is_wp_error(aq_channel_save_mapping($forged)), 'New category associations require an exact observed calendar name');
    $forged = $selectRequest; $forged['types']['aq-room-01']['calendar_name'] = 'TEST calendar deluxe';
    aeq(is_wp_error(aq_channel_save_mapping($forged)), 'One calendar category cannot be associated to two WordPress categories');
    aeq(aq_channel_save_mapping($selectRequest) === true, 'Category naming saves with no confirmation, offer ID, rate, or physical-room payload');
    $saved = get_option('aq_channel_mappings');
    aeq($saved['aq-room-01']['calendar_name'] === 'TEST calendar deluxe' && $saved['aq-room-01']['booking_calendar_name'] === '' && $saved['aq-room-01']['rate_id'] === $beforeMappings['aq-room-01']['rate_id'], 'Removing a category association preserves historical metadata and does not restore it as the effective category');
    $active = aq_channel_booking_categories();
    aeq(!isset($active['aq-room-01']) && $active['aq-room-02']['calendar_name'] === 'TEST calendar deluxe' && in_array('12381', $active['aq-room-02']['offer_ids'], true) && !in_array('12379', $active['aq-room-02']['offer_ids'], true), 'Booking uses the simple association with matching saved physical references only');
    aeq(aq_channel_inventory() === $beforeInventory, 'Simple category saves cannot overwrite physical or category post metadata');
    $physicalRequest = aq_channel_physical_request();
    aeq(aq_channel_save_mapping($physicalRequest) === true && get_option('aq_channel_mappings') === $saved, 'Physical save is independent of category form and preserves saved category mappings');
    $keepRequest = $selectRequest; $keepRequest['revision'] = aq_channel_mapping_revision();
    $failedRead = $report; $failedRead['calendar_status'] = 'aq_channel_network'; update_option('aq_channel_report', $failedRead, false);
    aeq(aq_channel_discovery()['names'] === [] && aq_channel_save_mapping($keepRequest) === true && aq_channel_booking_categories()['aq-room-02']['calendar_name'] === 'TEST calendar deluxe', 'Failed calendar refresh preserves an existing category association');
    update_option('aq_channel_report', $report, false);
    $oldSettings = get_option('aq_channel_connection'); update_option('aq_channel_connection', ['read_enabled' => false]);
    aeq(aq_channel_discovery()['names'] === [] && !isset(aq_channel_booking_categories()['aq-room-02']) && is_wp_error(aq_channel_save_mapping($keepRequest)), 'Changed connection invalidates old calendar choices before remapping');
    update_option('aq_channel_connection', $oldSettings);
    update_option('aq_channel_mappings', $beforeMappings, false);
    update_option('aq_channel_report', $report, false);
    $legacyReport = $report; unset($legacyReport['connection_revision']); update_option('aq_channel_report', $legacyReport, false);
    aeq(aq_channel_discovery()['names'] === ['TEST calendar deluxe'], 'Existing 1.6.2 successful report can populate choices when the full configuration still matches');
    $legacyReport['revision'] = str_repeat('0', 64); update_option('aq_channel_report', $legacyReport, false);
    aeq(aq_channel_discovery()['names'] === [], 'Legacy report from a different configuration is never reused as current choices');
    update_option('aq_channel_report', $report, false);
} finally { remove_filter('pre_http_request', $mock, 10); }
aeq(get_option('aq_pricing') === $snapshotPricing && get_post_meta($category, '_aq_gallery', true) === $snapshotGallery, 'Provider diagnostics never import local prices or change photos');
$_GET = ['page' => 'aq-channel']; ob_start(); aq_channel_page(); $channelHtml = ob_get_clean();
aeq(substr_count($channelHtml, 'data-channel-tab=') === 4 && str_contains($channelHtml, 'name="aq_channel_connection_nonce"') && str_contains($channelHtml, 'name="aq_channel_mapping_nonce"') && str_contains($channelHtml, 'name="aq_channel_categories_nonce"'), 'Four admin tabs and separate nonce-protected operations render');
aeq(!str_contains($channelHtml, 'fixture-read-key') && !str_contains($channelHtml, 'fixture-read-token') && str_contains($channelHtml, 'value="" autocomplete="new-password"'), 'Saved credentials never rehydrate into form HTML or reports');
$recovery = aq_channel_recover_mapping(['t' => 'fixture-read-key', 'aq_channel_mapping_nonce' => 'DO-NOT-STORE', 'units' => [$room => ['type' => 'aq-room-01', 'external_id' => ['bad']]], 'types' => ['aq-room-01' => ['representative_id' => '12379', 'rate_id' => '20001', 'calendar_name' => 'TEST fixture-read-token']]]);
aeq(!isset($recovery['t'], $recovery['aq_channel_mapping_nonce'], $recovery['units'][$room]['external_id']) && !str_contains(serialize($recovery), 'fixture-read-token'), 'Mapping recovery excludes credentials, nonce and malformed IDs, and redacts echoed secrets');
$public = aq_channel_public_notice(new WP_Error('aq_channel_pms_minimum_stay', 'secret private error', ['provider_detail' => 'Sejurul minim este de 3 nopti.']));
aeq($public['code'] === 'minimum_stay' && $public['minimum_nights'] === 3 && !str_contains(serialize($public), 'secret'), 'Public minimum stay notice includes only an explicit nights value and fixed customer copy');
foreach (['Durata minima neconfirmata', 'Minimum stay is 2 nights or minimum stay is 3 nights', 'Sejur minim 3 zile', 'Nu se aplica sejur minim 3 nopti'] as $detail) {
    $public = aq_channel_public_notice(new WP_Error('aq_channel_pms_minimum_stay', '', ['provider_detail' => $detail]));
    aeq(!isset($public['minimum_nights']), 'Ambiguous, missing, day-based or negated minimum cannot invent a night count');
}
foreach (['aq_channel_pms_occupancy' => 'occupancy', 'aq_channel_pms_unavailable' => 'unavailable', 'aq_channel_pms_restrictions' => 'unavailable', 'aq_channel_pms_authentication' => 'temporarily_unavailable', 'aq_channel_status_flag' => 'temporarily_unavailable', 'aq_channel_people' => 'invalid_selection'] as $reason => $publicCode) {
    $public = aq_channel_public_notice(new WP_Error($reason, 'private fixture-read-token', ['provider_detail' => '<script>private arbitrary text</script> fixture-read-key']));
    aeq($public['code'] === $publicCode && !str_contains(serialize($public), 'fixture') && !str_contains(serialize($public), 'private'), 'Customer notice never forwards provider or private error text: ' . $reason);
}
aeq(str_contains($rejectedHtml, 'Mesaj pentru client (previzualizare)'), 'Administrator can preview the public-safe explanation beside the private redacted detail');
$pagenow = 'admin.php'; $plugin_page = 'aq-channel'; $typenow = ''; $parent_file = '';
$hook = get_plugin_page_hook($plugin_page, $pagenow);
aeq($hook && has_action($hook, 'aq_channel_page') !== false && user_can_access_admin_page(), 'Channel manager route is registered after its WordPress parent menu');
unset($plugin_page); $pagenow = 'index.php';
