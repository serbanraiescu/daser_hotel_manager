<?php
defined('ABSPATH') || exit;

function aq_booking_crib_free(string $checkin, string $checkout, int $inventory, string $excludeRef): int {
    global $wpdb;
    $requests = aq_booking_table('requests');
    $events = aq_booking_table('events');
    // Missing or damaged dates make an active hold impossible to reconcile safely.
    $sql = "SELECT booking.crib_count, stay_event.checkin, stay_event.checkout, stay_event.event_type
        FROM $requests AS booking
        LEFT JOIN $events AS stay_event ON stay_event.reference = booking.search_ref
        WHERE booking.crib_count > 0
          AND booking.status IN ('sending', 'needs_reconciliation', 'pms_confirmed')
          AND (stay_event.reference IS NULL OR stay_event.event_type <> 'search'
            OR stay_event.checkin IS NULL OR stay_event.checkout IS NULL
            OR YEAR(stay_event.checkin) = 0 OR YEAR(stay_event.checkout) = 0 OR stay_event.checkin >= stay_event.checkout
            OR (stay_event.checkin < %s AND stay_event.checkout > %s))";
    $params = [$checkout, $checkin];
    if (aq_booking_uuid($excludeRef)) {
        $sql .= ' AND booking.reference <> %s';
        $params[] = $excludeRef;
    }
    $previous = $wpdb->suppress_errors(true);
    try {
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);
    } finally {
        $wpdb->suppress_errors($previous);
    }
    if (!is_array($rows) || $wpdb->last_error !== '') return 0;

    // Nights are half-open intervals. Departures and arrivals on the same day do not overlap.
    $changes = [];
    foreach ($rows as $row) {
        $start = $row['checkin'] ?? null;
        $end = $row['checkout'] ?? null;
        $count = aq_pricing_integer($row['crib_count'] ?? null, 65535);
        if (($row['event_type'] ?? '') !== 'search' || !is_string($start) || !is_string($end)
            || aq_channel_calendar_date($start) !== $start || aq_channel_calendar_date($end) !== $end
            || $start >= $end || !is_int($count) || $count < 1) {
            return 0;
        }
        $start = max($checkin, $start);
        $end = min($checkout, $end);
        if ($start >= $end) continue;
        $changes[$start] = ($changes[$start] ?? 0) + $count;
        $changes[$end] = ($changes[$end] ?? 0) - $count;
    }
    ksort($changes, SORT_STRING);
    $held = 0;
    $available = $inventory;
    foreach ($changes as $delta) {
        $held += $delta;
        $available = min($available, $inventory - $held);
    }
    return max(0, $available);
}

function aq_booking_crib_options(array $stay, string $excludeRef = ''): array {
    $rooms = is_array($stay['rooms'] ?? null) && $stay['rooms'] ? array_values($stay['rooms']) : [$stay];
    $zeroes = array_fill(0, count($rooms), 0);
    $options = [0 => ['label' => 'Fără pătuț', 'total_cents' => 0, 'amounts' => $zeroes, 'counts' => $zeroes]];
    if (get_option('aq_booking_schema') !== '2') return $options;

    $eligible = [];
    foreach ($rooms as $room) {
        $ages = is_array($room['ages'] ?? null) ? $room['ages'] : [];
        $eligible[] = count(array_filter($ages, static fn($age): bool => is_int($age) && $age >= 0 && $age <= 2));
    }
    $children = array_sum($eligible);
    if ($children === 0) return $options;

    $pricing = aq_booking_pricing_snapshot();
    $inventory = aq_pricing_cot_inventory($pricing);
    $rate = aq_pricing_cents($pricing['cot_amount'] ?? null);
    $unit = $pricing['cot_unit'] ?? null;
    if ($inventory === 0 || !is_int($rate) || !in_array($unit, ['night', 'stay'], true)) return $options;

    $checkin = $stay['checkin'] ?? null;
    $checkout = $stay['checkout'] ?? null;
    if (!is_string($checkin) || !is_string($checkout) || aq_channel_calendar_date($checkin) !== $checkin
        || aq_channel_calendar_date($checkout) !== $checkout || $checkin >= $checkout) {
        return $options;
    }
    $zone = new DateTimeZone('UTC');
    $nights = (new DateTimeImmutable($checkin, $zone))->diff(new DateTimeImmutable($checkout, $zone))->days;
    if ($nights < 1 || $nights > 299) return $options;

    $maximum = min($children, aq_booking_crib_free($checkin, $checkout, $inventory, $excludeRef));
    $perCot = $rate * ($unit === 'night' ? $nights : 1);
    if (!is_int($perCot) || !is_int($maximum * $perCot)) return $options;
    for ($quantity = 1; $quantity <= $maximum; $quantity++) {
        $remaining = $quantity;
        $counts = $zeroes;
        $amounts = $zeroes;
        foreach ($eligible as $index => $roomChildren) {
            $counts[$index] = min($roomChildren, $remaining);
            $amounts[$index] = $counts[$index] * $perCot;
            $remaining -= $counts[$index];
            if ($remaining === 0) break;
        }
        $total = $quantity * $perCot;
        $options[$quantity] = [
            'label' => sprintf('Pătuț bebeluș × %d · %s RON/%s per pătuț · total %s RON', $quantity,
                aq_pricing_decimal($rate), $unit === 'night' ? 'noapte' : 'sejur', aq_pricing_decimal($total)),
            'total_cents' => $total,
            'amounts' => $amounts,
            'counts' => $counts,
        ];
    }
    return $options;
}
