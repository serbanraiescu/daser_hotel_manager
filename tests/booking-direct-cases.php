<?php
$bookingMode = 'payment';
$directSearch = aq_booking_test_search($bookingStay);
$directInput = aq_booking_test_request($directSearch) + ['terms_revision' => aq_booking_terms()['revision'], 'confirm_real' => '1'];
$before = count($bookingCalls);
aeq(is_wp_error(aq_booking_submit(array_replace($directInput, ['reviewed' => '0']))) &&
    is_wp_error(aq_booking_submit(array_replace($directInput, ['terms_revision' => 'old']))) &&
    is_wp_error(aq_booking_submit(array_replace($directInput, ['confirm_real' => '0']))) &&
    is_wp_error(aq_booking_submit($directInput + ['pay_full' => '1'])) && count($bookingCalls) === $before, 'Invalid consent and unsupported full payment cannot submit a reservation');
$directRef = aq_booking_submit($directInput);
aeq(aq_booking_uuid($directRef) && aq_booking_request_row($directRef)['status'] === 'pms_confirmed', 'One submission persists and sends a reservation');
aeq(aq_booking_payment_destination($directRef) === 'https://secure.euplatesc.ro/pay?ref=test-only', 'Direct booking makes the returned payment link available');
$before = count($bookingCalls);
aeq(aq_booking_submit($directInput) === $directRef && count($bookingCalls) === $before, 'Repeated final click cannot create another PMS booking');
$directQuote = json_decode(aq_booking_request_row($directRef)['quote'], true);
aeq($directQuote['terms']['revision'] === aq_booking_terms()['revision'] && $directQuote['terms']['draft'], 'Accepted draft revision stored with test booking');
aeq(get_post_status(aq_booking_terms()['id']) === 'draft', 'Terms are created unpublished');
$nightStay = ['checkin' => '2027-01-11', 'checkout' => '2027-01-13'];
aeq(str_contains(aq_booking_nightly(182000, $nightStay), '910.00 RON') && str_contains(aq_booking_nightly(172001, $nightStay), '860.01 RON'), 'Nightly averages use exact integer rounding');
$bookingMode = 'success';
