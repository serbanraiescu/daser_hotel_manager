<?php
defined('ABSPATH') || exit;

function aq_booking_pricing_snapshot(): array {
    $pricing = get_option('aq_pricing', []);
    return is_array($pricing) ? $pricing : [];
}

function aq_booking_pricing_revision(?array $pricing = null): string {
    return hash('sha256', wp_json_encode($pricing ?? aq_booking_pricing_snapshot()));
}

function aq_booking_local_price(string $stable, array $stay, ?array $pricing = null) {
    $pricing ??= aq_booking_pricing_snapshot();
    $rate = $pricing['room_rates'][$stable] ?? null;
    if ($rate === null || (is_array($rate) && in_array($rate['amount'] ?? null, [null, ''], true))) {
        return new WP_Error('aq_booking_rate_missing', 'Completează tariful categoriei în Prețuri și reguli.');
    }
    if (!is_array($rate) || ($rate['currency'] ?? 'RON') !== 'RON') {
        return new WP_Error('aq_booking_rate_invalid', 'Verifică tariful local și moneda categoriei în Prețuri și reguli.');
    }
    $nightly = aq_pricing_cents($rate['amount']);
    if (!is_int($nightly)) {
        return new WP_Error('aq_booking_rate_invalid', 'Verifică suma tarifului local în Prețuri și reguli.');
    }

    $dates = ['checkin' => $stay['checkin'] ?? null, 'checkout' => $stay['checkout'] ?? null,
        'starts_on' => $pricing['starts_on'] ?? null, 'ends_on' => $pricing['ends_on'] ?? null];
    foreach ($dates as $date) {
        if (!is_string($date) || aq_channel_calendar_date($date) !== $date) {
            return new WP_Error('aq_booking_rate_period', 'Completează o perioadă de valabilitate pentru tarifele locale.');
        }
    }
    $checkin = new DateTimeImmutable($dates['checkin'], new DateTimeZone('UTC'));
    $checkout = new DateTimeImmutable($dates['checkout'], new DateTimeZone('UTC'));
    $nights = (int) $checkin->diff($checkout)->format('%r%a');
    $lastNight = $checkout->modify('-1 day')->format('Y-m-d');
    if ($nights < 1 || $nights > 299 || $dates['checkin'] < $dates['starts_on'] || $lastNight > $dates['ends_on']) {
        return new WP_Error('aq_booking_rate_period', 'Tariful local trebuie să fie valabil în fiecare noapte a sejurului.');
    }

    $adults = $stay['adults'] ?? null;
    $ages = $stay['ages'] ?? [];
    if (!is_int($adults) || $adults < 1 || $adults > 20 || !is_array($ages) || count($ages) > 20) {
        return new WP_Error('aq_booking_adult_rule', 'Verifică numărul de persoane pentru calculul tarifului.');
    }
    foreach ($ages as $age) {
        if (!is_int($age) || $age < 0 || $age > 17) {
            return new WP_Error('aq_booking_child_rule', 'Verifică vârstele copiilor pentru calculul tarifului.');
        }
    }
    if ($adults === 1 && !$ages) {
        $single = $pricing['single_mode'] ?? null;
        if ($single === 'fixed_price') {
            $nightly = aq_pricing_cents($pricing['single_amount'] ?? null);
            if (!is_int($nightly)) {
                return new WP_Error('aq_booking_single_rule', 'Completează tariful fix single în Prețuri și reguli.');
            }
        } elseif ($single === 'discount') {
            $percent = aq_pricing_integer($pricing['single_percent'] ?? null, 100);
            if (!is_int($percent)) {
                return new WP_Error('aq_booking_single_rule', 'Completează reducerea single în Prețuri și reguli.');
            }
            $nightly = intdiv($nightly * (100 - $percent) + 50, 100);
        } else {
            return new WP_Error('aq_booking_single_rule', 'Configurează regula single în Prețuri și reguli.');
        }
    }

    $adultCents = 0;
    if ($adults > 2) {
        $amount = aq_pricing_cents($pricing['adult_amount'] ?? null);
        $unit = $pricing['adult_unit'] ?? null;
        if (!is_int($amount) || !in_array($unit, ['night', 'stay'], true)) {
            return new WP_Error('aq_booking_adult_rule', 'Configurează suplimentul pentru adult în Prețuri și reguli.');
        }
        $adultCents = $amount * ($adults - 2) * ($unit === 'night' ? $nights : 1);
    }

    // The standard room rate includes the eldest child when there is one adult.
    if ($adults === 1 && $ages) {
        rsort($ages, SORT_NUMERIC);
        array_shift($ages);
    }
    $childCents = aq_booking_child_price($ages, $pricing['children'] ?? [], $nights);
    if (is_wp_error($childCents)) {
        return $childCents;
    }
    $baseCents = $nightly * $nights;

    return [
        'currency' => 'RON',
        'total_cents' => $baseCents + $adultCents + $childCents,
        'base_cents' => $baseCents,
        'adult_cents' => $adultCents,
        'child_cents' => $childCents,
        'nights' => $nights,
    ];
}

function aq_booking_child_price(array $ages, $bands, int $nights) {
    if (!$ages) {
        return 0;
    }
    $invalid = new WP_Error('aq_booking_child_rule', 'Verifică intervalele de vârstă și suplimentele pentru copii în Prețuri și reguli.');
    if (!is_array($bands) || count($bands) > 20) {
        return $invalid;
    }
    $pricesByAge = [];
    foreach ($bands as $band) {
        if (!is_array($band)) {
            return $invalid;
        }
        $min = aq_pricing_integer($band['min'] ?? null, 17);
        $max = aq_pricing_integer($band['max'] ?? null, 17);
        $cents = aq_pricing_cents($band['amount'] ?? null);
        $unit = $band['unit'] ?? null;
        if (!is_int($min) || !is_int($max) || $min > $max || !is_int($cents) || !in_array($unit, ['night', 'stay'], true)) {
            return $invalid;
        }
        $supplement = $cents * ($unit === 'night' ? $nights : 1);
        for ($age = $min; $age <= $max; $age++) {
            if (isset($pricesByAge[$age])) {
                return $invalid;
            }
            $pricesByAge[$age] = $supplement;
        }
    }
    $total = 0;
    foreach ($ages as $age) {
        if (!isset($pricesByAge[$age])) {
            return new WP_Error('aq_booking_child_rule', 'Lipsește un tarif local pentru vârsta de ' . $age . ' ani.');
        }
        $total += $pricesByAge[$age];
    }
    return $total;
}
