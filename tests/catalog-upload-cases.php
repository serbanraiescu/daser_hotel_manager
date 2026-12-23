<?php
// Called while the main isolated fixture is alive; server is always terminated before cleanup.
if (PHP_SAPI !== 'cli' || DB_NAME !== 'aquarius_laravel_test' || DB_USER !== 'aquarius_test' || $wpdb->prefix !== 'aq_editor_test_') throw new RuntimeException('Invalid upload fixture');
if (!function_exists('proc_open')) throw new RuntimeException('proc_open is required for the upload smoke test');
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (!$socket) throw new RuntimeException('Cannot reserve a loopback fixture port');
$address = stream_socket_get_name($socket, false); fclose($socket);
$base = 'http://' . $address;
$secret = bin2hex(random_bytes(24)); putenv('AQ_TEST_ICON_HTTP_SECRET=' . $secret);
$logs = tempnam(sys_get_temp_dir(), 'aq-svg-test-');
$process = proc_open([PHP_BINARY, '-d', 'extension=mysqli', '-S', $address, __DIR__ . '/catalog-upload-router.php'], [0 => ['pipe', 'r'], 1 => ['file', $logs, 'a'], 2 => ['file', $logs, 'a']], $pipes, __DIR__, null, ['bypass_shell' => true]);
if (!is_resource($process)) throw new RuntimeException('Cannot start the upload HTTP fixture');
fclose($pipes[0]);
try {
    $healthContext = stream_context_create(['http' => ['timeout' => 1, 'header' => 'X-AQ-Fixture: ' . $secret]]);
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        if (@file_get_contents($base . '/health', false, $healthContext) === 'ready') { $ready = true; break; }
        usleep(100000);
    }
    if (!$ready) throw new RuntimeException('Upload fixture did not start');
    $send = static function (string $svg, array $request, bool $authenticated = true) use ($base, $secret): array {
        $boundary = 'aqfixture' . bin2hex(random_bytes(12));
        $body = '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"payload\"\r\n\r\n" . wp_json_encode($request) . "\r\n";
        $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"custom_svg\"; filename=\"fixture.svg\"\r\nContent-Type: image/svg+xml\r\n\r\n" . $svg . "\r\n--" . $boundary . "--\r\n";
        $headers = 'Content-Type: multipart/form-data; boundary=' . $boundary . "\r\n";
        if ($authenticated) $headers .= 'X-AQ-Fixture: ' . $secret . "\r\n";
        $context = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 15, 'ignore_errors' => true, 'header' => $headers, 'content' => $body]]);
        $response = file_get_contents($base . '/upload', false, $context);
        wp_cache_flush();
        return ['status' => $http_response_header[0] ?? '', 'data' => json_decode($response, true)];
    };
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><script>alert(1)</script><path onclick="bad()" stroke="currentColor" d="M1 1L12 12"/></svg>';
    $request = aq_info_request(); $request['custom_icon_name'] = 'TEST SVG propriu';
    $response = $send($svg, $request, false);
    aeq(str_contains($response['status'], '403'), 'HTTP upload fixture rejects unauthenticated access');
    $response = $send($svg, $request);
    $custom = get_option('aq_custom_icons', []); $customId = array_key_last($custom);
    aeq(($response['data']['saved'] ?? false) && count($custom) === 1 && str_starts_with($customId, 'custom-'), 'Real multipart SVG upload saves a stable custom icon');
    aeq(!preg_match('/script|onclick|alert/i', $custom[$customId]['svg']) && str_contains(aq_icon_svg($customId), '<path'), 'Uploaded icon is sanitized before storage and renders');
    $request = aq_info_request(); $request['item_uid'] = $balconyUid; $request['catalog_item'] = aq_catalog_records()[$balconyUid]; $request['catalog_item']['icon'] = $customId; $request['icon_favorites'] = wp_json_encode([$customId]);
    aeq(aq_info_save($request) === $balconyUid && aq_catalog_records()[$balconyUid]['icon'] === $customId && aq_info_favorites() === [$customId], 'Uploaded custom icon can be selected and favorited');
    $request = aq_info_request(); $request['custom_icon_name'] = 'MUST NOT BE SAVED';
    $before = serialize([get_option('aq_custom_icons'), get_option('aq_general'), get_option('aq_hotel_info')]);
    $response = $send('<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///not-a-file">]><svg>&x;</svg>', $request);
    aeq(str_contains($response['status'], '422') && ($response['data']['error'] ?? '') === 'aq_svg', 'Real upload rejects XML entities');
    aeq(serialize([get_option('aq_custom_icons'), get_option('aq_general'), get_option('aq_hotel_info')]) === $before, 'Rejected upload leaves all saved hotel data unchanged');
    $response = $send(str_repeat('x', 131073), $request);
    aeq(str_contains($response['status'], '422') && count(get_option('aq_custom_icons')) === 1, 'Real upload enforces the 128 KB limit');
    $request['custom_icon_name'] = '<script></script>';
    $response = $send($svg, $request);
    aeq(str_contains($response['status'], '422') && count(get_option('aq_custom_icons')) === 1, 'Real upload rejects names that sanitize to an empty value');
} finally {
    proc_terminate($process); proc_close($process); putenv('AQ_TEST_ICON_HTTP_SECRET');
    if (is_file($logs)) unlink($logs);
}
