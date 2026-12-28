<?php
// The fixture intercepts all HTTP. No reservation, payment link or transaction is created remotely.
if (DB_NAME !== 'aquarius_laravel_test' || DB_USER !== 'aquarius_test' || $wpdb->prefix !== 'aq_editor_test_' || !has_filter('pre_http_request', $bookingMock)) {
    throw new RuntimeException('Invalid booking payment test fixture');
}
$bookingMode = 'payment';
$priced = $bookingPricing;
$priced['children'][] = ['min' => 0, 'max' => 2, 'amount' => '0.00', 'unit' => 'night'];
$priced['cot_amount'] = '25.10';
$priced['cot_inventory'] = 2;
$priced['cot_unit'] = 'night';
update_option('aq_pricing', $priced, false);
try {
    aeq(aq_booking_payment_destination($requestRef) === '', 'An invalid payment domain never invalidates the reservation or allows checkout');
    $party = array_replace($bookingStay, ['adults' => '4', 'ages' => '0,1', 'preferred_rooms' => '2']);
    $makeRequest = static function (array $party): array {
        $quote = aq_booking_test_search($party);
        aeq(!is_wp_error($quote) && $quote['offer_count'] === 1, 'Baby crib fixture has a two-room option');
        return array_replace(aq_booking_test_request($quote), ['offer_key' => array_key_first($quote['offers']), 'cots' => '2', 'pay_full' => '1']);
    };
    $first = $makeRequest($party);
    $second = $makeRequest($party);
    ob_start();
    aq_booking_checkout_form($first['search_ref'], aq_booking_quote($first['search_ref']));
    $paymentForm = ob_get_clean();
    aeq(str_contains($paymentForm, 'name="pay_full"') && str_contains($paymentForm, 'value="2" data-cents="5020"'), 'Full amount checkbox and exact two-crib price appear on the booking page');
    aeq(is_wp_error(aq_booking_create(array_replace($first, ['pay_full' => 'yes']))) && is_wp_error(aq_booking_create(array_replace($first, ['cots' => '3']))), 'Forged payment mode or excessive quantity rejected');
    $payRef = aq_booking_create($first + ['price_cents' => '1']);
    $pendingRef = aq_booking_create($second);
    aeq(aq_booking_uuid($payRef) && aq_booking_uuid($pendingRef), 'Two local forms can review the same stock without holding it');
    $paymentRow = aq_booking_request_row($payRef);
    $previousGet = $_GET;
    $_GET = ['aq_search_ref' => $first['search_ref'], 'request' => $payRef];
    ob_start();
    aq_booking_page_html();
    $cribBookingHtml = ob_get_clean();
    $_GET = $previousGet;
    $paymentQuote = json_decode($paymentRow['quote'], true);
    aeq($paymentQuote['payment']['price_cents'] === 135070 && $paymentQuote['payment']['crib_cents'] === 5020 && (int) $paymentRow['crib_count'] === 2, 'Only server-calculated money enters the two-room quote');
    ob_start();
    aq_booking_payment_controls($paymentRow, $paymentQuote);
    $controls = ob_get_clean();
    aeq(str_contains($controls, 'name="confirm_full"') && str_contains($controls, 'name="confirm_crib"') && str_contains($controls, 'Rezervă acum'), 'Admin must approve amount test and outside-channel inventory separately');
    $approvals = ['confirm_full' => '1', 'confirm_crib' => '1'];
    $startCount = count($bookingCalls);
    aeq(is_wp_error(aq_booking_send($payRef, true, ['confirm_full' => '1'])) && is_wp_error(aq_booking_send($payRef, true, ['confirm_crib' => '1'])) &&
        is_wp_error(aq_booking_send($payRef, false, $approvals)) && count($bookingCalls) === $startCount, 'Missing confirmations prevent all network activity');
    aeq(aq_booking_send($payRef, true, $approvals) === $payRef, 'Mock confirms the group only after both extra checks');
    $reservation = end($bookingCalls)['reservation'];
    aeq(array_column($reservation['rooms'], 'price') === ['675.35', '675.35'] && array_column($reservation['rooms'], 'procent_plata') === ['675.35RON', '675.35RON'] &&
        array_column($reservation['rooms'], 'produse_extra') === [[], []] && str_contains($reservation['notes'], '1350.70 RON'), 'Crib cost included once per room and in the experimental exact full amount');
    $confirmed = aq_booking_request_row($payRef);
    $link = 'https://secure.euplatesc.ro/pay?ref=test-only';
    aeq($confirmed['status'] === 'pms_confirmed' && $confirmed['payment_ciphertext'] !== '' && !str_contains(wp_json_encode($confirmed), 'test-only') &&
        aq_booking_payment_destination($payRef) === $link, 'Only the reservation owner recovers the encrypted payment address');
    $startCount = count($bookingCalls);
    ob_start();
    aq_booking_payment_controls($confirmed, $paymentQuote);
    $receipt = ob_get_clean();
    aeq(str_contains($receipt, 'aq_booking_payment') && !str_contains($receipt, 'aq_booking_send') && !str_contains($receipt, 'test-only'), 'Receipt reopens a link without exposing it in HTML or sending again');
    aeq(aq_booking_create($first) === $payRef && is_wp_error(aq_booking_create(array_replace($first, ['pay_full' => '0']))), 'Exact form replay recovers the same receipt even when it holds all cribs');
    $capture = static function ($url, $code) { throw new RuntimeException($url, $code); };
    add_filter('wp_redirect', $capture, 10, 2);
    $savedGet = $_GET;
    $savedPath = $wp->request;
    try {
        try {
            aq_booking_redirect_payment($payRef);
            throw new RuntimeException('Missing checkout redirect');
        } catch (RuntimeException $redirect) {
            aeq($redirect->getCode() === 303 && $redirect->getMessage() === $link, 'Successful payment handoff uses a 303 to the untouched URL without transmitting POST data');
        }
        $wp->request = 'rezervare';
        $_GET = ['aq_payment_return' => '1', 'status' => 'paid', 'request' => $requestRef];
        try {
            aq_booking_route();
            throw new RuntimeException('Missing receipt redirect');
        } catch (RuntimeException $redirect) {
            aeq($redirect->getCode() === 303 && $redirect->getMessage() === aq_booking_url(['request' => $payRef]) &&
                aq_booking_request_row($payRef)['status'] === 'pms_confirmed', 'Return ignores forged payment status and reference, returning to the owned receipt only');
        }
    } finally {
        remove_filter('wp_redirect', $capture);
        $_GET = $savedGet;
        $wp->request = $savedPath;
    }
    aq_booking_remember_payment($payRef);
    aeq(aq_booking_payment_return_ref() === $payRef && aq_booking_request_row($payRef)['status'] === 'pms_confirmed', 'Return restores the receipt only');
    $otherAdmin = wp_insert_user(['user_login' => 'aq_other_payment_admin', 'user_pass' => wp_generate_password(), 'role' => 'administrator']);
    wp_set_current_user($otherAdmin);
    aeq(current_user_can('manage_options') && aq_booking_payment_destination($payRef) === '' && aq_booking_payment_return_ref() === '', 'Another administrator does not inherit the link or return pointer');
    wp_set_current_user($bookingAdmin);
    aq_booking_remember_payment($requestRef);
    aeq(aq_booking_payment_return_ref() === '', 'Multiple pending payment tabs do not restore an arbitrary booking');
    delete_transient(aq_booking_payment_return_key());
    aeq(is_wp_error(aq_booking_send($payRef, true, $approvals)) && count($bookingCalls) === $startCount, 'A payment retry cannot create a duplicate write');
    $blocked = aq_booking_send($pendingRef, true, $approvals);
    aeq(is_wp_error($blocked) && $blocked->get_error_code() === 'aq_booking_crib' && aq_booking_request_row($pendingRef)['attempted'] === '0' &&
        !in_array('send_booking', array_column(array_slice($bookingCalls, $startCount), 'actiune'), true), 'Loss of crib stock after review prevents a second submission');
    $exported = aq_booking_history(['limit' => '200'])['items'];
    $matches = array_filter($exported, static fn($row) => $row['reservation_ref'] === $payRef);
    $last = end($matches);
    aeq($last['price_cents'] === '135070' && $last['payment_choice'] === 'full' && $last['crib_count'] === 2 && $last['payment_status'] === 'unknown' &&
        !str_contains(wp_json_encode($exported), 'test-only'), 'Reports preserve exact intent without payment secrets or unverified settlement');
    update_option('aq_booking_schema', '1', false);
    aq_booking_install();
    aeq(get_option('aq_booking_schema') === '2' && aq_booking_payment_destination($payRef) === $link, 'Schema upgrade leaves confirmed reservations and links intact');
} finally {
    wp_set_current_user($bookingAdmin);
    $bookingMode = 'success';
    update_option('aq_pricing', $bookingPricing, false);
}
