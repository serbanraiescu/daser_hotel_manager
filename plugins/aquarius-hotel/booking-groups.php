<?php
defined('ABSPATH') || exit;

function aq_booking_stay(array $input) {
    $roomCount = aq_pricing_integer($input['preferred_rooms'] ?? '1', 13);
    if (!is_int($roomCount) || $roomCount < 1) {
        return new WP_Error('aq_booking_group_rooms', 'Alege între 1 și 13 camere.');
    }
    if ($roomCount === 1) {
        if (!empty($input['room_adults']) || !empty($input['child_room'])) {
            return new WP_Error('aq_booking_group_distribution', 'Verifică numărul de camere și repartizarea persoanelor.');
        }
        return aq_channel_stay($input);
    }

    // The channel validator accepts a single room's occupancy; reuse it for dates.
    $stay = aq_channel_stay(['checkin' => $input['checkin'] ?? null, 'checkout' => $input['checkout'] ?? null, 'adults' => 1, 'ages' => '']);
    if (is_wp_error($stay)) {
        return $stay;
    }

    $adults = aq_pricing_integer($input['adults'] ?? '2', 26);
    if (!is_int($adults) || $adults < $roomCount) {
        return new WP_Error('aq_booking_group_adults', 'Alege cel mult 26 de adulți și repartizează cel puțin un adult în fiecare cameră.');
    }
    $rawAges = $input['ages'] ?? '';
    if (!is_string($rawAges) || strlen($rawAges) > 160) {
        return new WP_Error('aq_booking_group_ages', 'Introdu vârstele copiilor separate prin virgulă.');
    }
    $ages = [];
    foreach (trim($rawAges) === '' ? [] : explode(',', $rawAges) as $rawAge) {
        $age = aq_pricing_integer(trim($rawAge), 17);
        if (!is_int($age) || count($ages) >= 26) {
            return new WP_Error('aq_booking_group_ages', 'Poți repartiza cel mult 26 de copii, cu vârste între 0 și 17 ani.');
        }
        $ages[] = $age;
    }

    $explicitAdults = $input['room_adults'] ?? [];
    $explicitChildren = $input['child_room'] ?? [];
    if (!is_array($explicitAdults) || !array_is_list($explicitAdults) ||
        ($explicitAdults && count($explicitAdults) !== $roomCount) ||
        !is_array($explicitChildren) || !array_is_list($explicitChildren) ||
        ($explicitChildren && count($explicitChildren) !== count($ages))) {
        return new WP_Error('aq_booking_group_distribution', 'Repartizarea trebuie să cuprindă toate camerele și copiii din selecție.');
    }
    $rooms = [];
    for ($i = 0; $i < $roomCount; $i++) {
        $roomAdults = $explicitAdults
            ? aq_pricing_integer($explicitAdults[$i], 20)
            : intdiv($adults, $roomCount) + (int) ($i < $adults % $roomCount);
        if (!is_int($roomAdults) || $roomAdults < 1) {
            return new WP_Error('aq_booking_group_adults', 'Fiecare cameră trebuie să aibă cel puțin un adult.');
        }
        $rooms[] = ['adults' => $roomAdults, 'ages' => []];
    }
    if (array_sum(array_column($rooms, 'adults')) !== $adults) {
        return new WP_Error('aq_booking_group_adults', 'Suma adulților din camere trebuie să coincidă cu numărul de adulți din grup.');
    }

    if ($explicitChildren) {
        foreach ($ages as $index => $age) {
            $room = aq_pricing_integer($explicitChildren[$index], $roomCount);
            if (!is_int($room) || $room < 1 || count($rooms[$room - 1]['ages']) >= 20) {
                return new WP_Error('aq_booking_group_distribution', 'Alege pentru fiecare copil o cameră validă din selecție.');
            }
            $rooms[$room - 1]['ages'][] = $age;
        }
    } else {
        $balancedAges = $ages;
        rsort($balancedAges, SORT_NUMERIC);
        foreach ($balancedAges as $age) {
            $leastOccupied = 0;
            foreach ($rooms as $index => $room) {
                if ($room['adults'] + count($room['ages']) < $rooms[$leastOccupied]['adults'] + count($rooms[$leastOccupied]['ages'])) {
                    $leastOccupied = $index;
                }
            }
            $rooms[$leastOccupied]['ages'][] = $age;
        }
    }
    foreach ($rooms as &$room) {
        sort($room['ages'], SORT_NUMERIC);
    }
    unset($room);

    return array_replace($stay, ['adults' => $adults, 'ages' => $ages, 'preferred_rooms' => $roomCount, 'rooms' => $rooms]);
}

function aq_booking_room_party_key(array $room): string {
    $ages = $room['ages'];
    sort($ages, SORT_NUMERIC);
    return $room['adults'] . ':' . implode(',', $ages);
}

function aq_booking_group_room_key(array $room): string {
    return implode('|', [$room['category'], aq_booking_room_party_key($room), $room['pms_id'], $room['rate_id']]);
}

function aq_booking_group_key(array $rooms): string {
    $lines = array_map('aq_booking_group_room_key', $rooms);
    sort($lines, SORT_STRING);
    return 'group-' . hash('sha256', implode(';', $lines));
}

function aq_booking_group_fetch(array $stay, ?array $requiredRooms = null) {
    if (!current_user_can('manage_options')) return aq_booking_error('access');
    $rooms = $stay['rooms'] ?? [];
    if (count($rooms) < 2 || count($rooms) > 13 ||
        ($requiredRooms !== null && count($requiredRooms) !== count($rooms))) {
        return aq_booking_error('unavailable');
    }
    $calendar = aq_booking_calendar($stay);
    if (is_wp_error($calendar)) return $calendar;
    $inventory = aq_channel_inventory();
    if (is_wp_error($inventory)) return $inventory;

    $physical = [];
    foreach ($inventory['units'] as $unit) {
        if ($unit['type'] !== '' && in_array($unit['status'], ['publish', 'draft', 'private'], true)) {
            $physical[$unit['type']] = ($physical[$unit['type']] ?? 0) + 1;
        }
    }
    $required = $requiredRooms === null ? null : array_count_values(array_map('aq_booking_group_room_key', $requiredRooms));
    $result = ['currency' => $calendar['currency'], 'offers' => [], 'observed_count' => 0, 'excluded' => []];
    $compositions = [];
    $choices = [];
    $deadline = microtime(true) + 18;
    foreach ($rooms as $index => $room) {
        $partyKey = aq_booking_room_party_key($room);
        if (!isset($compositions[$partyKey])) {
            if (microtime(true) >= $deadline) {
                return new WP_Error('aq_booking_group_timeout', '5starDesk nu a răspuns în timp util pentru toate camerele. Repetă căutarea.');
            }
            $party = ['checkin' => $stay['checkin'], 'checkout' => $stay['checkout']] + $room;
            $response = aq_booking_fetch($party, $calendar);
            if (is_wp_error($response)) {
                return $response;
            }
            $compositions[$partyKey] = $response['offers'];
            $result['observed_count'] += $response['observed_count'];
            foreach ($response['excluded'] as $excluded) {
                $result['excluded'][] = $excluded;
            }
        }

        $choices[$index] = [];
        foreach ($compositions[$partyKey] as $offer) {
            $candidate = $offer + $room;
            if (!empty($physical[$offer['category']]) && ($required === null || isset($required[aq_booking_group_room_key($candidate)]))) {
                $choices[$index][] = $candidate;
            } elseif (empty($physical[$offer['category']])) {
                $result['excluded'][] = $offer + ['rate_name' => 'Plan intern', 'reason' => 'group_inventory', 'limit' => 0];
            }
        }
        usort($choices[$index], static fn ($a, $b) => $a['price_cents'] <=> $b['price_cents'] ?: strcmp(aq_booking_group_room_key($a), aq_booking_group_room_key($b)));
    }

    if (!in_array([], $choices, true)) {
        $result['offers'] = aq_booking_group_combine($choices, $physical, $required);
    }
    return $result;
}

function aq_booking_group_combine(array $choices, array $physical, ?array $required = null): array {
    // Start with the hardest placements. Identical occupants use the same choice order.
    uasort($choices, static fn ($a, $b) => count($a) <=> count($b) ?: strcmp(aq_booking_room_party_key($a[0]), aq_booking_room_party_key($b[0])));
    $indices = array_keys($choices);
    $optimistic = [count($indices) => 0];
    for ($i = count($indices) - 1; $i >= 0; $i--) {
        $optimistic[$i] = $optimistic[$i + 1] + $choices[$indices[$i]][0]['price_cents'];
    }
    $best = [];
    $budget = 12000;
    $visit = static function (int $depth, int $total, array $rooms, array $stock, array $partyOrder, array $reserved)
        use (&$visit, &$best, &$budget, $indices, $choices, $optimistic, $physical, $required): void {
        if (--$budget < 0 || (count($best) === 3 && $total + $optimistic[$depth] > end($best)['price_cents'])) {
            return;
        }
        if ($depth === count($indices)) {
            ksort($rooms, SORT_NUMERIC);
            $rooms = array_values($rooms);
            $key = aq_booking_group_key($rooms);
            $best[$key] = [
                'category' => 'group', 'name' => count($rooms) . ' camere', 'price_cents' => $total,
                'is_draft' => in_array(true, array_column($rooms, 'is_draft'), true),
                'count' => 1, 'rooms' => $rooms,
            ];
            uksort($best, static fn ($a, $b) => $best[$a]['price_cents'] <=> $best[$b]['price_cents'] ?: strcmp($a, $b));
            $best = array_slice($best, 0, 3, true);
            return;
        }

        $roomIndex = $indices[$depth];
        foreach ($choices[$roomIndex] as $choiceIndex => $room) {
            $party = aq_booking_room_party_key($room);
            if ($choiceIndex < ($partyOrder[$party] ?? 0)) {
                continue;
            }
            $identity = aq_booking_group_room_key($room);
            $roomUses = ($reserved[$identity] ?? 0) + 1;
            if ($required !== null && $roomUses > ($required[$identity] ?? 0)) {
                continue;
            }

            // Same PMS representative can appear under multiple plans or compositions.
            // Same category also shares the physical inventory if the representative changes.
            $categoryPool = 'category:' . $room['category'];
            $pmsPool = 'pms:' . $room['pms_id'];
            $categoryLimit = min($physical[$room['category']], $room['count'], $stock[$categoryPool]['limit'] ?? PHP_INT_MAX);
            $pmsLimit = min($room['count'], $stock[$pmsPool]['limit'] ?? PHP_INT_MAX);
            $categoryUses = ($stock[$categoryPool]['used'] ?? 0) + 1;
            $pmsUses = ($stock[$pmsPool]['used'] ?? 0) + 1;
            if ($categoryUses > $categoryLimit || $pmsUses > $pmsLimit) {
                continue;
            }

            $visit($depth + 1, $total + $room['price_cents'], $rooms + [$roomIndex => $room],
                array_replace($stock, [
                    $categoryPool => ['used' => $categoryUses, 'limit' => $categoryLimit],
                    $pmsPool => ['used' => $pmsUses, 'limit' => $pmsLimit],
                ]),
                array_replace($partyOrder, [$party => $choiceIndex]),
                array_replace($reserved, [$identity => $roomUses])
            );
            if ($budget < 0) {
                break;
            }
        }
    };
    $visit(0, 0, [], [], [], []);
    return $best;
}
