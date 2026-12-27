<?php
$groupDay = new DateTimeImmutable('today', new DateTimeZone('Europe/Bucharest'));
$groupInput = [
    'checkin' => $groupDay->format('Y-m-d'),
    'checkout' => $groupDay->modify('+1 day')->format('Y-m-d'),
    'preferred_rooms' => '2', 'adults' => '3', 'ages' => '4, 12, 9',
];
$automatic = aq_booking_stay($groupInput);
aeq(!is_wp_error($automatic) && $automatic['rooms'] === [
    ['adults' => 2, 'ages' => [9]],
    ['adults' => 1, 'ages' => [4, 12]],
], 'An automatic group split balances room occupancy and retains every guest');
$manual = aq_booking_stay($groupInput + ['room_adults' => ['1', '2'], 'child_room' => ['2', '1', '1']]);
aeq(!is_wp_error($manual) && $manual['rooms'] === [
    ['adults' => 1, 'ages' => [9, 12]], ['adults' => 2, 'ages' => [4]],
], 'Manual split uses one-based room numbers and preserves all child age indices');
$largest = aq_booking_stay(array_replace($groupInput, ['preferred_rooms' => '13', 'adults' => '26', 'ages' => implode(',', array_fill(0, 26, '5'))]));
aeq(!is_wp_error($largest) && count($largest['rooms']) === 13 && count($largest['ages']) === 26, 'The hotel inventory bound still allows 26 adults and 26 children across 13 rooms');
foreach ([
    ['preferred_rooms' => '14'],
    ['preferred_rooms' => '1', 'room_adults' => ['2', '1']],
    ['adults' => '1'],
    ['adults' => '27'],
    ['ages' => implode(',', array_fill(0, 27, '5'))],
    ['room_adults' => ['0', '3']],
    ['room_adults' => ['2', '2']],
    ['child_room' => ['1', '3', '2']],
    ['child_room' => [1 => '1', 2 => '1', 3 => '2']],
] as $bad) {
    aeq(is_wp_error(aq_booking_stay(array_replace($groupInput, $bad))), 'Group split rejects missing, excessive or invalid room allocations');
}
$singleStay = aq_booking_stay(array_replace($groupInput, ['preferred_rooms' => '1']));
aeq(!is_wp_error($singleStay) && !isset($singleStay['rooms']) && $singleStay['ages'] === [4, 12, 9], 'Single-room stay retains the existing booking format');

$groupFirst = [
    'category' => 'aq-room-01', 'name' => 'Înregistrare 1', 'is_draft' => false,
    'pms_id' => '101', 'rate_id' => '201', 'price_cents' => 15011, 'count' => 3,
    'adults' => 2, 'ages' => [8, 10],
];
$groupSecond = array_replace($groupFirst, ['category' => 'aq-room-02', 'name' => 'Înregistrare 2', 'pms_id' => '102', 'price_cents' => 21001]);
$groupPhysical = ['aq-room-01' => 1, 'aq-room-02' => 1];
$recommended = aq_booking_group_combine([[$groupFirst, $groupSecond], [$groupFirst, $groupSecond]], $groupPhysical);
aeq(count($recommended) === 1 && reset($recommended)['price_cents'] === 36012 && count(reset($recommended)['rooms']) === 2, 'Equivalent assignments are deduplicated and the physical count prevents using the cheapest room twice');
$sameSharedPool = array_replace($groupSecond, ['pms_id' => '101', 'rate_id' => '202', 'count' => 1]);
aeq(aq_booking_group_combine([[$groupFirst], [$sameSharedPool]], $groupPhysical) === [], 'Different plans never reserve the same PMS pool beyond observed availability');
$sameTypeOtherRepresentative = array_replace($groupFirst, ['pms_id' => '103', 'count' => 1]);
aeq(aq_booking_group_combine([[$groupFirst], [$sameTypeOtherRepresentative]], ['aq-room-01' => 2]) === [], 'A changing PMS representative does not make grouped stock additive');
$repriced = array_replace($groupFirst, ['price_cents' => 40000, 'count' => 2, 'ages' => [10, 8]]);
aeq(aq_booking_group_key([$groupFirst, $groupSecond]) === aq_booking_group_key([$groupSecond, $repriced]), 'Group identity is independent of combination order, age order, prices and stock counts');
aeq(aq_booking_group_key([$groupFirst, $groupSecond]) !== aq_booking_group_key([$groupFirst, $sameSharedPool]), 'A new PMS representative or plan changes group identity');
$pinned = [aq_booking_group_room_key($groupSecond) => 2];
$reselected = aq_booking_group_combine([[$groupFirst, $groupSecond], [$groupFirst, $groupSecond]], ['aq-room-01' => 2, 'aq-room-02' => 2], $pinned);
aeq(count($reselected) === 1 && reset($reselected)['price_cents'] === 42002, 'Revalidation retains the exact chosen combination even when cheaper offers exist');
