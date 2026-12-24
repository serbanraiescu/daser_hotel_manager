<?php
$localBookingPricing = [
    'starts_on' => '2027-05-01', 'ends_on' => '2027-05-02',
    'room_rates' => ['aq-room-01' => ['amount' => '650,25', 'currency' => 'RON']],
    'children' => [
        ['min' => 0, 'max' => 4, 'amount' => '0.00', 'unit' => 'night'],
        ['min' => 5, 'max' => 11, 'amount' => '42.37', 'unit' => 'night'],
        ['min' => 12, 'max' => 13, 'amount' => '100.01', 'unit' => 'stay'],
    ],
    'adult_amount' => '25.09', 'adult_unit' => 'night',
    'single_mode' => 'discount', 'single_percent' => 10,
    'resort_tax_cents' => 200, 'deposit_mode' => 'first_night',
];
$localBookingStay = ['checkin' => '2027-05-01', 'checkout' => '2027-05-03', 'adults' => 2, 'ages' => [3, 10, 12]];
$localPrice = aq_booking_local_price('aq-room-01', $localBookingStay, $localBookingPricing);
aeq($localPrice === [
    'currency' => 'RON', 'total_cents' => 148525, 'base_cents' => 130050,
    'adult_cents' => 0, 'child_cents' => 18475, 'nights' => 2,
], 'WordPress nightly prices cover exact requested nights, charge nightly and per-stay child rules once as configured, and preserve explicit zero');

$oneAdultFamily = array_replace($localBookingStay, ['adults' => 1, 'ages' => [10, 12]]);
$oneAdultPrice = aq_booking_local_price('aq-room-01', $oneAdultFamily, $localBookingPricing);
aeq(!is_wp_error($oneAdultPrice) && $oneAdultPrice['total_cents'] === 138524, 'One adult with children pays the standard rate and includes the oldest child');

$localSingle = array_replace($localBookingStay, ['adults' => 1, 'ages' => []]);
aeq(aq_booking_local_price('aq-room-01', $localSingle, $localBookingPricing)['total_cents'] === 117046, 'Single percent discount rounds each night exactly half-up in cents');
$fixedSingle = array_replace($localBookingPricing, ['single_mode' => 'fixed_price', 'single_amount' => '243.50']);
aeq(aq_booking_local_price('aq-room-01', $localSingle, $fixedSingle)['total_cents'] === 48700, 'Explicit fixed single rate is nightly');

$adultStay = array_replace($localBookingStay, ['adults' => 4, 'ages' => []]);
aeq(aq_booking_local_price('aq-room-01', $adultStay, $localBookingPricing)['adult_cents'] === 10036, 'Nightly extra adult supplement applies per person above two adults');
$adultPerStay = array_replace($localBookingPricing, ['adult_unit' => 'stay']);
aeq(aq_booking_local_price('aq-room-01', $adultStay, $adultPerStay)['adult_cents'] === 5018, 'Per-stay extra adult supplement applies once per person');

foreach ([
    ['aq_booking_rate_missing', 'aq-room-02', $localBookingStay, $localBookingPricing],
    ['aq_booking_rate_period', 'aq-room-01', array_replace($localBookingStay, ['checkout' => '2027-05-04']), $localBookingPricing],
    ['aq_booking_rate_period', 'aq-room-01', $localBookingStay, array_replace($localBookingPricing, ['ends_on' => null])],
    ['aq_booking_rate_invalid', 'aq-room-01', $localBookingStay, array_replace($localBookingPricing, ['room_rates' => ['aq-room-01' => ['amount' => '650.25', 'currency' => 'EUR']]])],
    ['aq_booking_single_rule', 'aq-room-01', $localSingle, array_replace($localBookingPricing, ['single_mode' => null])],
    ['aq_booking_adult_rule', 'aq-room-01', $adultStay, array_replace($localBookingPricing, ['adult_amount' => null])],
    ['aq_booking_child_rule', 'aq-room-01', array_replace($localBookingStay, ['ages' => [14]]), $localBookingPricing],
    ['aq_booking_child_rule', 'aq-room-01', $localBookingStay, array_replace($localBookingPricing, ['children' => [...$localBookingPricing['children'], ['min' => 11, 'max' => 12, 'amount' => '1.00', 'unit' => 'stay']]])],
] as [$code, $stable, $Stay, $Pricing]) {
    $failure = aq_booking_local_price($stable, $Stay, $Pricing);
    aeq(is_wp_error($failure) && $failure->get_error_code() === $code, 'Local pricing refuses incomplete or ambiguous amounts: ' . $code);
}
aeq(aq_booking_pricing_revision($localBookingPricing) !== aq_booking_pricing_revision(array_replace($localBookingPricing, ['ends_on' => '2027-05-04'])), 'A WordPress tariff period edit invalidates the pricing revision');
