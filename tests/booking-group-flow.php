<?php
// Included by booking-cases.php while the isolated PMS request mock is active.
if (DB_NAME !== 'aquarius_laravel_test' || DB_USER !== 'aquarius_test' || $wpdb->prefix !== 'aq_editor_test_') {
    throw new RuntimeException('Invalid booking group test fixture');
}

$bookingMode = 'success';
$groupSearchInput = array_replace($bookingStay, ['preferred_rooms' => '2', 'adults' => '4']);
$callOffset = count($bookingCalls);
$autoGroupSearch = aq_booking_test_search($groupSearchInput);
aeq(!is_wp_error($autoGroupSearch) && $autoGroupSearch['offer_count'] === 1, 'An automatic group split produces one complete two-room package');
$autoGroupRooms = reset($autoGroupSearch['offers'])['rooms'];
aeq(array_column($autoGroupRooms, 'adults') === [2, 2] && array_column($autoGroupRooms, 'ages') === [[13], [12]] &&
    array_column($autoGroupRooms, 'price_cents') === [69262, 69262], 'Automatic group split sends the correct occupancy to pricing for each room');
aeq(array_column(array_slice($bookingCalls, $callOffset), 'actiune') === ['get_calendar', 'get_avail', 'get_avail'], 'Group search reads the calendar once and each distinct occupancy once');

$callOffset = count($bookingCalls);
$equalParties = aq_booking_test_search(array_replace($groupSearchInput, ['ages' => '12,12']));
aeq(!is_wp_error($equalParties) && $equalParties['offer_count'] === 1 &&
    array_column(array_slice($bookingCalls, $callOffset), 'actiune') === ['get_calendar', 'get_avail'], 'Identical room parties reuse the same PMS response without duplicating package recommendations');

$parentBeforeGroupTest = get_post_meta($other, '_aq_type_id', true);
$fixtureOtherType = aq_channel_inventory()['types']['aq-room-02']['id'];
update_post_meta($other, '_aq_type_id', (string) $fixtureOtherType);
try {
    $physicalGroupLimit = aq_booking_test_search($groupSearchInput);
    aeq(!is_wp_error($physicalGroupLimit) && !$physicalGroupLimit['offers'], 'Two rooms of available PMS stock do not override the single physical room associated with the category');
} finally {
    update_post_meta($other, '_aq_type_id', $parentBeforeGroupTest);
}

$bookingMode = 'last';
$lastRoom = aq_booking_test_search($groupSearchInput);
aeq(!is_wp_error($lastRoom) && !$lastRoom['offers'], 'A single room in a shared PMS pool cannot satisfy two parties');

$bookingMode = 'success';
$manualGroupSearch = aq_booking_test_search($groupSearchInput + ['room_adults' => ['2', '2'], 'child_room' => ['2', '2']]);
aeq(!is_wp_error($manualGroupSearch) && $manualGroupSearch['offer_count'] === 1, 'Manual room allocation with valid capacity yields a complete package');
$groupOfferKey = array_key_first($manualGroupSearch['offers']);
$manualGroupOffer = $manualGroupSearch['offers'][$groupOfferKey];
aeq($manualGroupOffer['price_cents'] === 138524 && array_column($manualGroupOffer['rooms'], 'price_cents') === [65025, 73499] &&
    array_column($manualGroupOffer['rooms'], 'ages') === [[], [12, 13]], 'Complete group pricing adds the exact WordPress quote for each assigned room');

$savedGroupGet = $_GET;
try {
    $_GET = ['aq_search_ref' => $manualGroupSearch['reference']];
    ob_start();
    aq_booking_page_html();
    $groupBookingHtml = ob_get_clean();
} finally {
    $_GET = $savedGroupGet;
}
aeq(str_contains($groupBookingHtml, 'aq-package') && str_contains($groupBookingHtml, '1385.24 RON') &&
    str_contains($groupBookingHtml, '734.99 RON') && str_contains($groupBookingHtml, '650.25 RON'), 'The grouped checkout shows both room allocations and the exact sum');

$groupForm = array_replace(aq_booking_test_request($manualGroupSearch), ['offer_key' => $groupOfferKey]);
$callOffset = count($bookingCalls);
$groupBookingRef = aq_booking_create($groupForm);
aeq(aq_booking_uuid($groupBookingRef) && count($bookingCalls) === $callOffset, 'Group checkout first records a local request without a PMS write');
$groupRequest = aq_booking_request_row($groupBookingRef);
$storedGroup = json_decode($groupRequest['quote'], true);
aeq($groupRequest['status'] === 'local_request' && $storedGroup['offer']['price_cents'] === 138524 &&
    count($storedGroup['offer']['rooms']) === 2, 'The same local request retains two quoted rooms and their sum');

$bookingMode = 'last';
$callOffset = count($bookingCalls);
$rejectedGroup = aq_booking_send($groupBookingRef, true);
aeq(is_wp_error($rejectedGroup) && $rejectedGroup->get_error_code() === 'aq_booking_unavailable' &&
    aq_booking_request_row($groupBookingRef)['attempted'] === '0' &&
    !in_array('send_booking', array_column(array_slice($bookingCalls, $callOffset), 'actiune'), true), 'Loss of one room between quote and confirmation prevents the entire group write');

$bookingMode = 'success';
$callOffset = count($bookingCalls);
aeq(aq_booking_send($groupBookingRef, true) === $groupBookingRef && aq_booking_request_row($groupBookingRef)['status'] === 'pms_confirmed', 'A confirmed group sends one successful simulated reservation');
$groupCalls = array_slice($bookingCalls, $callOffset);
aeq(array_column($groupCalls, 'actiune') === ['get_calendar', 'get_avail', 'get_avail', 'send_booking'], 'Group send revalidates the calendar and both occupancies before one PMS write');
$sentGroupRooms = end($groupCalls)['reservation']['rooms'];
aeq(count($sentGroupRooms) === 2 && array_column($sentGroupRooms, 'price') === ['650.25', '734.99'] &&
    array_column($sentGroupRooms, 'adults') === ['2', '2'] && array_column($sentGroupRooms, 'child_ages') === ['', '12,13'],
    'Simulated PMS payload has a room per allocation with exactly its matching price and children');

$groupHistory = aq_booking_history(['limit' => '200']);
$groupHistoryRows = array_values(array_filter($groupHistory['items'], static fn ($row) => $row['reservation_ref'] === $groupBookingRef));
$groupConfirmation = end($groupHistoryRows);
aeq($groupConfirmation['event_type'] === 'pms_confirmed' && $groupConfirmation['room_count'] === 2 &&
    $groupConfirmation['adults'] === 4 && $groupConfirmation['children'] === 2 && $groupConfirmation['price_cents'] === '138524',
    'Group confirmation preserves party totals, room count and exact amount in the history export');
