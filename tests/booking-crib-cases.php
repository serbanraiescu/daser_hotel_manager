<?php
if (DB_NAME !== 'aquarius_laravel_test' || DB_USER !== 'aquarius_test' || $wpdb->prefix !== 'aq_editor_test_') {
    throw new RuntimeException('Invalid booking crib test fixture');
}

(static function () use ($wpdb): void {
    $previousPricing = get_option('aq_pricing', null);
    $events = [];
    $requests = [];
    $reservation = aq_booking_table('requests');
    $history = aq_booking_table('events');
    $start = new DateTimeImmutable('+47 days', new DateTimeZone('UTC'));
    $date = static fn(int $offset): string => $start->modify('+' . $offset . ' days')->format('Y-m-d');
    $fixture = [
        'checkin' => $date(0),
        'checkout' => $date(2),
        'adults' => 6,
        'ages' => [0, 3, 2, 1],
        'rooms' => [
            ['adults' => 2, 'ages' => [0, 3]],
            ['adults' => 2, 'ages' => []],
            ['adults' => 2, 'ages' => [2, 1]],
        ],
    ];
    $insert = static function (string $status, int $count, ?int $from, ?int $to) use (
        $wpdb, $date, $reservation, &$requests, &$events
    ): string {
        $search = wp_generate_uuid4();
        if ($from !== null && $to !== null) {
            $search = aq_booking_event('search', 'available', [
                'checkin' => $date($from), 'checkout' => $date($to), 'adults' => 2, 'ages' => [0, 1],
            ]);
            if (!is_string($search)) throw new RuntimeException('Could not insert a test crib search');
            $events[] = $search;
        }
        $reference = wp_generate_uuid4();
        $now = gmdate('Y-m-d H:i:s');
        $saved = $wpdb->insert($reservation, [
            'reference' => $reference,
            'search_ref' => $search,
            'idempotency_key' => wp_generate_uuid4(),
            'actor_id' => get_current_user_id(),
            'created_at' => $now,
            'updated_at' => $now,
            'status' => $status,
            'request_hash' => str_repeat('0', 64),
            'quote' => '{}',
            'contact_ciphertext' => '{}',
            'crib_count' => $count,
        ]);
        if ($saved !== 1) throw new RuntimeException('Could not insert a test crib reservation');
        $requests[] = $reference;
        return $reference;
    };

    try {
        update_option('aq_pricing', ['cot_amount' => '28.77', 'cot_unit' => 'night']);
        $options = aq_booking_crib_options($fixture);
        aeq(array_keys($options) === [0, 1, 2], 'Default crib inventory allows only two selections even with three eligible infants');
        aeq($options[0]['amounts'] === [0, 0, 0] && $options[0]['counts'] === [0, 0, 0], 'No crib option keeps room-aligned zero counts and amounts');
        aeq($options[2]['counts'] === [1, 0, 1] && $options[2]['amounts'] === [5754, 0, 5754]
            && $options[2]['total_cents'] === 11508 && str_contains($options[2]['label'], '115.08 RON'),
            'Per-night crib charges allocate exact cents to eligible rooms only');
        $onlyOlder = ['checkin' => $date(0), 'checkout' => $date(2), 'adults' => 1, 'ages' => [3, 7]];
        aeq(array_keys(aq_booking_crib_options($onlyOlder)) === [0], 'Children aged three and older do not make a crib selectable');

        update_option('aq_pricing', ['cot_amount' => '28.77', 'cot_unit' => 'stay']);
        $options = aq_booking_crib_options($fixture);
        aeq($options[2]['total_cents'] === 5754 && $options[2]['amounts'] === [2877, 0, 2877]
            && str_contains($options[2]['label'], 'RON/sejur'), 'Per-stay crib charges apply once for each selected crib');
        update_option('aq_pricing', ['cot_amount' => '0.00', 'cot_unit' => 'night']);
        $options = aq_booking_crib_options($fixture);
        aeq($options[2]['total_cents'] === 0 && $options[2]['counts'] === [1, 0, 1], 'A configured free crib still consumes inventory');
        update_option('aq_pricing', ['cot_amount' => '0.00']);
        aeq(array_keys(aq_booking_crib_options($fixture)) === [0], 'Even a free crib requires its configured unit');
        update_option('aq_pricing', ['cot_amount' => null, 'cot_unit' => 'stay']);
        aeq(array_keys(aq_booking_crib_options($fixture)) === [0], 'Unconfigured crib price is distinct from a free price and is not sold online');
        update_option('aq_pricing', ['cot_inventory' => '0', 'cot_amount' => '28.77', 'cot_unit' => 'stay']);
        aeq(array_keys(aq_booking_crib_options($fixture)) === [0], 'An explicit zero crib stock disables crib selection');

        update_option('aq_pricing', ['cot_inventory' => '2', 'cot_amount' => '28.77', 'cot_unit' => 'stay']);
        $insert('local_request', 2, 0, 2);
        $insert('pms_rejected', 2, 0, 2);
        $insert('pms_confirmed', 2, 2, 3);
        aeq(array_keys(aq_booking_crib_options($fixture)) === [0, 1, 2], 'Unsent, rejected, and checkout-day-adjacent requests consume no crib nights of the quoted stay');

        $insert('pms_confirmed', 1, 0, 1);
        $insert('sending', 1, 1, 2);
        aeq(array_keys(aq_booking_crib_options($fixture)) === [0, 1], 'Adjacent active holds use one crib on each night rather than adding up to two concurrent holds');
        $hold = $insert('needs_reconciliation', 1, 1, 2);
        aeq(array_keys(aq_booking_crib_options($fixture)) === [0], 'The busiest overlapping night sets availability and a reconciliation hold counts until resolved');
        aeq(array_keys(aq_booking_crib_options($fixture, $hold)) === [0, 1], 'A server-side availability recheck can exclude its own request reference');

        $orphan = $insert('sending', 1, null, null);
        aeq(array_keys(aq_booking_crib_options($fixture, $hold)) === [0], 'An active crib hold without a search and stay dates fails closed');
        aeq(array_keys(aq_booking_crib_options($fixture, $orphan)) === [0], 'Excluding the orphan leaves the actual stock conflict intact');
    } finally {
        foreach ($requests as $reference) $wpdb->delete($reservation, ['reference' => $reference]);
        foreach ($events as $reference) $wpdb->delete($history, ['reference' => $reference]);
        if ($previousPricing === null) delete_option('aq_pricing');
        else update_option('aq_pricing', $previousPricing);
    }
})();
