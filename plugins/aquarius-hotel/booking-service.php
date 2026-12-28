<?php
defined('ABSPATH') || exit;

function aq_booking_live_enabled(): bool {
    if (get_option('aq_booking_schema') !== '2') return false;
    wp_cache_delete('aq_booking_settings', 'options');
    return get_option('aq_booking_settings', [])['allow_live_send'] ?? false;
}
function aq_booking_current_revision(): string {
    foreach (['alloptions', 'notoptions', 'aq_channel_connection', 'aq_channel_credentials', 'aq_channel_mappings', 'aq_pricing'] as $option) wp_cache_delete($option, 'options');
    wp_cache_delete('last_changed', 'posts');
    $inventory = aq_channel_inventory();
    if (!is_wp_error($inventory)) foreach (array_merge(array_column($inventory['types'], 'id'), array_keys($inventory['units'])) as $id) clean_post_cache($id);
    return hash('sha256', 'wordpress-pricing-v2|' . aq_channel_revision() . '|' . aq_booking_pricing_revision());
}
function aq_booking_calendar(array $stay) {
    if (!current_user_can('manage_options')) return aq_booking_error('access');
    $calendar = aq_channel_request('get_calendar', ['checkin' => $stay['checkin'], 'checkout' => $stay['checkout']]);
    if (is_wp_error($calendar)) return $calendar;
    $calendar = aq_channel_calendar($calendar, $stay, false);
    if (is_wp_error($calendar)) return $calendar;
    if ($calendar['currency'] !== 'RON') return aq_booking_error('currency');
    return $calendar;
}

function aq_booking_fetch(array $stay, ?array $calendar = null) {
    if (!current_user_can('manage_options')) return aq_booking_error('access');
    $calendar ??= aq_booking_calendar($stay);
    if (is_wp_error($calendar)) return $calendar;

    $raw = aq_channel_request('get_avail', [
        'checkin' => $stay['checkin'], 'checkout' => $stay['checkout'],
        'adulti' => (string) $stay['adults'], 'varste_copii' => implode(',', $stay['ages']),
    ]);
    if (is_wp_error($raw)) return $raw;
    $offers = aq_channel_offers($raw, false);
    if (is_wp_error($offers)) return $offers;

    $inventory = aq_channel_inventory();
    if (is_wp_error($inventory)) return $inventory;
    $keys = aq_channel_keys();
    if (is_wp_error($keys)) return $keys;

    $calendarNames = [];
    foreach ($calendar['names'] as $name) {
        $calendarNames[aq_channel_normalize_category_name($name)][] = $name;
    }
    $byName = [];
    $byId = [];
    $posts = [];
    foreach (aq_channel_booking_categories($inventory) as $stable => $mapping) {
        $name = aq_channel_normalize_category_name($mapping['calendar_name']);
        if (count($calendarNames[$name] ?? []) !== 1) continue;

        $post = get_post($inventory['types'][$stable]['id']);
        if (!$post || !in_array($post->post_status, ['publish', 'draft', 'private'], true)) continue;
        $posts[$stable] = $post;
        $byName[$name][] = $stable;
        foreach ($mapping['offer_ids'] as $id) $byId[$id][] = $stable;
    }

    $pricing = aq_booking_pricing_snapshot();
    $prices = [];
    $candidates = [];
    $excluded = [];
    $children = count($stay['ages']);
    $total = $stay['adults'] + $children;
    foreach ($offers as $offer) {
        $name = aq_channel_normalize_category_name($offer['name']);
        // A live category label takes precedence over a physical ID or historical representative.
        $matches = isset($calendarNames[$name]) ? ($byName[$name] ?? []) : ($byId[$offer['id']] ?? []);
        $stable = count($matches) === 1 ? $matches[0] : null;
        $limits = $offer['limits'];
        $reason = '';
        $limit = null;
        if ($offer['count'] < 1) $reason = 'stock';
        elseif ($stable === null) $reason = 'mapping';
        // Aquarius supplies capacity in the PMS minimum field (see Laravel stage 3).
        elseif ($stay['adults'] > $limits['ocupare_max']) {
            $reason = 'pms_max_adults';
            $limit = $limits['ocupare_max'];
        } elseif ($total > $limits['ocupare_max_total']) {
            $reason = 'pms_max_total';
            $limit = $limits['ocupare_max_total'];
        } else {
            foreach (['capacity' => $total, 'max_adults' => $stay['adults'], 'max_children' => $children] as $field => $people) {
                $value = get_post_meta($posts[$stable]->ID, '_aq_' . $field, true);
                if ($value === '') continue;
                $ceiling = aq_pricing_integer($value, 100);
                if (is_wp_error($ceiling) || $ceiling === null || $people > $ceiling) {
                    $reason = 'local_' . $field;
                    break;
                }
            }
        }
        if ($reason === '') {
            $price = $prices[$stable] ??= aq_booking_local_price($stable, $stay, $pricing);
            if (is_wp_error($price)) $reason = $price->get_error_code();
        }

        $label = [
            'name' => aq_channel_provider_detail($offer['name'], $keys) ?: 'Ofertă 5starDesk',
            'rate_name' => aq_channel_provider_detail($offer['rate_name'], $keys) ?: 'Plan intern',
            'pms_id' => $offer['id'], 'rate_id' => $offer['rate_id'],
        ];
        if ($reason !== '') {
            $excluded[] = $label + ['reason' => $reason, 'limit' => $limit];
            continue;
        }

        $candidates[$stable][] = [
            'category' => $stable, 'name' => $posts[$stable]->post_title,
            'is_draft' => $posts[$stable]->post_status !== 'publish',
            'pms_id' => $offer['id'], 'rate_id' => $offer['rate_id'],
            'price_cents' => $price['total_cents'], 'count' => $offer['count'],
            'is_standard' => aq_channel_normalize_category_name($offer['rate_name']) === 'standard',
            'diagnostic' => $label,
        ];
    }

    $eligible = [];
    foreach ($candidates as $stable => $rows) {
        $standard = array_values(array_filter($rows, static fn(array $offer): bool => $offer['is_standard']));
        if (count($rows) === 1) $offer = $rows[0];
        elseif (count($standard) === 1) $offer = $standard[0];
        else {
            foreach ($rows as $candidate) $excluded[] = $candidate['diagnostic'] + ['reason' => 'pms_ambiguous', 'limit' => null];
            continue;
        }
        unset($offer['diagnostic'], $offer['is_standard']);
        $eligible[$stable] = $offer;
    }
    return ['currency' => 'RON', 'offers' => $eligible, 'observed_count' => count($offers), 'excluded' => $excluded];
}
function aq_booking_search(array $input) {
    if (!current_user_can('manage_options')) return aq_booking_error('access');
    if (get_option('aq_booking_schema') !== '2') return aq_booking_error('storage');
    $throttle = 'aq_booking_search_' . get_current_user_id();
    if (get_transient($throttle)) return aq_booking_error('busy');
    set_transient($throttle, 1, 3);
    $stay = aq_booking_stay($input);
    $revision = aq_booking_current_revision();
    $result = is_wp_error($stay) ? $stay : (isset($stay['rooms']) ? aq_booking_group_fetch($stay) : aq_booking_fetch($stay));
    if (is_wp_error($result)) {
        $public = aq_channel_public_notice($result);
        $event = aq_booking_event('search', 'failed', is_wp_error($stay) ? [] : $stay, '', '', ['public_code' => $public['code'], 'offer_count' => 0]);
        return is_wp_error($event) ? $event : $result;
    }
    // A mapping or local pricing change during either HTTP request invalidates the quote.
    if (!hash_equals($revision, aq_booking_current_revision())) {
        $event = aq_booking_event('search', 'failed', $stay, '', '', ['public_code' => 'expired', 'offer_count' => 0]);
        return is_wp_error($event) ? $event : aq_booking_error('expired');
    }
    $quote = ['stay' => $stay, 'revision' => $revision, 'expires_at' => time() + 900, 'currency' => $result['currency'], 'offers' => $result['offers'], 'observed_count' => $result['observed_count'], 'excluded' => $result['excluded'], 'offer_count' => count($result['offers'])];
    $ref = aq_booking_event('search', $result['offers'] ? 'available' : 'no_offers', $stay, '', '', $quote);
    return is_wp_error($ref) ? $ref : ['reference' => $ref] + $quote;
}
function aq_booking_quote(string $reference) {
    if (!current_user_can('manage_options')) return aq_booking_error('access');
    $row = aq_booking_event_row($reference);
    if (!$row || $row['event_type'] !== 'search' || $row['status'] !== 'available') return aq_booking_error('expired');
    $quote = json_decode($row['payload'], true);
    if (!is_array($quote) || ($quote['expires_at'] ?? 0) <= time() || !hash_equals(aq_booking_current_revision(), (string) ($quote['revision'] ?? ''))) return aq_booking_error('expired');
    return $quote;
}
function aq_booking_create(array $input) {
    if (!current_user_can('manage_options')) return aq_booking_error('access');
    global $wpdb;
    $ref = $input['search_ref'] ?? ''; $key = $input['offer_key'] ?? ''; $idem = $input['idempotency_key'] ?? '';
    if (!aq_booking_uuid($ref) || !aq_booking_uuid($idem) || !is_string($key)) return aq_booking_error('expired');
    $quote = aq_booking_quote($ref); if (is_wp_error($quote)) return $quote;
    if (!isset($quote['offers'][$key])) return aq_booking_error('unavailable');
    $contact = aq_booking_details($input, $quote['stay']);
    if (is_wp_error($contact)) return $contact;
    $selected = ['stay' => $quote['stay'], 'revision' => $quote['revision'], 'expires_at' => $quote['expires_at'], 'currency' => $quote['currency'], 'offer_key' => $key, 'offer' => $quote['offers'][$key]];
    $choice = $input['pay_full'] ?? '0';
    if (!in_array($choice, ['0','1'], true)) return aq_booking_error('confirm');
    $table = aq_booking_table('requests');
    $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE search_ref = %s OR idempotency_key = %s", $ref, $idem), ARRAY_A);
    if ($existing && ((int) $existing['actor_id'] !== get_current_user_id() || $existing['search_ref'] !== $ref)) return aq_booking_error('conflict');
    // An identical form replay must not compete with the stock held by its own reservation.
    $payment = aq_booking_payment_breakdown($quote['stay'], $selected['offer'], $choice === '1' ? 'full' : 'deposit', $contact['cots'], $existing['reference'] ?? '');
    if (is_wp_error($payment)) return $payment;
    $selected['payment'] = $payment;
    $hash = hash_hmac('sha256', wp_json_encode([$ref, $selected, $contact]), wp_salt('auth'));
    if ($existing) return hash_equals($existing['request_hash'], $hash) ? $existing['reference'] : aq_booking_error('conflict');
    $cipher = aq_booking_contact_cipher($contact); if (is_wp_error($cipher)) return $cipher;
    $reference = wp_generate_uuid4(); $now = gmdate('Y-m-d H:i:s');
    return aq_booking_atomic(static function () use ($wpdb, $table, $reference, $ref, $idem, $selected, $hash, $cipher, $now) {
        if ($wpdb->insert($table, ['reference' => $reference, 'search_ref' => $ref, 'idempotency_key' => $idem, 'actor_id' => get_current_user_id(), 'created_at' => $now, 'updated_at' => $now, 'status' => 'local_request', 'request_hash' => $hash, 'quote' => wp_json_encode($selected), 'contact_ciphertext' => $cipher, 'crib_count' => $selected['payment']['crib_count']]) !== 1) return aq_booking_error('storage');
        $event = aq_booking_event('local_request_created', 'local_request', $selected['stay'], $ref, $reference, aq_booking_payment_event($selected));
        return is_wp_error($event) ? $event : $reference;
    });
}
function aq_booking_send(string $reference, bool $confirmed, array $checks = []) {
    if (!current_user_can('manage_options')) return aq_booking_error('access');
    if (!$confirmed) return aq_booking_error('confirm');
    if (!aq_booking_live_enabled()) return aq_booking_error('disabled');
    global $wpdb;
    $table = aq_booking_table('requests');
    $lock = 'aqbooking_' . substr(hash('sha256', $wpdb->prefix . '|' . $reference), 0, 40);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) return aq_booking_error('busy');
    try {
        $row = aq_booking_request_row($reference);
        if (!$row) return aq_booking_error('expired');
        if ($row['attempted'] !== '0' || $row['status'] !== 'local_request') return aq_booking_error('attempted');
        $quote = json_decode($row['quote'], true);
        if (!is_array($quote) || ($quote['expires_at'] ?? 0) <= time() || !hash_equals(aq_booking_current_revision(), (string) ($quote['revision'] ?? ''))) return aq_booking_error('expired');
        $approval = aq_booking_payment_confirmations($quote, $checks);
        if (is_wp_error($approval)) return $approval;
        $validatedStay = aq_booking_stay(aq_booking_stay_fields($quote['stay']));
        if (is_wp_error($validatedStay) || isset($validatedStay['rooms']) !== isset($quote['offer']['rooms'])) return aq_booking_error('expired');
        $group = isset($validatedStay['rooms']);
        $fresh = $group ? aq_booking_group_fetch($validatedStay, $quote['offer']['rooms']) : aq_booking_fetch($validatedStay);
        if (is_wp_error($fresh)) return $fresh;
        $offer = $fresh['offers'][$quote['offer_key']] ?? null;
        if (!$offer) return aq_booking_error('unavailable');
        if ($group) {
            if (aq_booking_group_key($quote['offer']['rooms']) !== $quote['offer_key']) return aq_booking_error('unavailable');
            if (array_column($offer['rooms'], 'price_cents') !== array_column($quote['offer']['rooms'], 'price_cents')) return aq_booking_error('price_changed');
        } elseif ($offer['pms_id'] !== $quote['offer']['pms_id'] || $offer['rate_id'] !== $quote['offer']['rate_id']) return aq_booking_error('unavailable');
        if ($offer['price_cents'] !== $quote['offer']['price_cents'] || $fresh['currency'] !== $quote['currency']) return aq_booking_error('price_changed');
        if (!aq_booking_live_enabled()) return aq_booking_error('disabled');
        if (!hash_equals(aq_booking_current_revision(), $quote['revision'])) return aq_booking_error('expired');
        $contact = aq_booking_contact_plain($row['contact_ciphertext']); if (is_wp_error($contact)) return $contact;
        $intent = aq_booking_claim_inventory($reference, $quote, static function () use ($wpdb, $table, $reference, $quote, $row) {
            if ($wpdb->update($table, ['attempted' => 1, 'status' => 'sending', 'updated_at' => gmdate('Y-m-d H:i:s')], ['reference' => $reference, 'attempted' => 0, 'status' => 'local_request']) !== 1) return aq_booking_error('storage');
            return aq_booking_event('send_started', 'sending', $quote['stay'], $row['search_ref'], $reference);
        });
        if (is_wp_error($intent)) return $intent;
        $response = aq_booking_transport($reference);
        $status = is_wp_error($response) ? ($response->get_error_code() === 'aq_booking_rejected' ? 'pms_rejected' : 'needs_reconciliation') : 'pms_confirmed';
        $pmsId = is_wp_error($response) ? '' : $response['pms_id'];
        $sealed = is_wp_error($response) ? '' : aq_booking_seal_link($reference, $response['payment_url'] ?? '');
        $stored = aq_booking_atomic(static function () use ($wpdb, $table, $reference, $status, $pmsId, $quote, $row, $sealed) {
            if ($wpdb->update($table, ['status' => $status, 'pms_id' => $pmsId, 'payment_ciphertext' => $sealed, 'updated_at' => gmdate('Y-m-d H:i:s')], ['reference' => $reference, 'status' => 'sending', 'attempted' => 1]) !== 1) return aq_booking_error('storage');
            return aq_booking_event($status, $status, $quote['stay'], $row['search_ref'], $reference, aq_booking_payment_event($quote) + ['pms_id' => $pmsId, 'payment_status' => 'unknown']);
        });
        if (is_wp_error($stored) || is_wp_error($response)) return aq_booking_error($status === 'pms_rejected' ? 'rejected' : 'uncertain');
        return $reference;
    } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
}

// Dedicated controlled write path. The diagnostic client remains read-only; platit has no path.
function aq_booking_transport(string $reference) {
    if (!current_user_can('manage_options') || !aq_booking_live_enabled()) return aq_booking_error('disabled');
    // Transport is usable only for a persisted, owned intent, never for arbitrary caller payloads.
    $row = aq_booking_request_row($reference);
    if (!$row || $row['status'] !== 'sending' || $row['attempted'] !== '1') return aq_booking_error('attempted');
    $quote = json_decode($row['quote'], true);
    $contact = aq_booking_contact_plain($row['contact_ciphertext']);
    if (!is_array($quote) || is_wp_error($contact)) return aq_booking_error('uncertain');
    $keys = aq_channel_keys(); if (is_wp_error($keys) || empty($keys['t']) || empty($keys['t1'])) return aq_booking_error('uncertain');
    global $wpdb;
    if ($wpdb->update(aq_booking_table('requests'), ['dispatch_claimed' => 1], ['reference' => $reference, 'actor_id' => get_current_user_id(), 'status' => 'sending', 'attempted' => 1, 'dispatch_claimed' => 0]) !== 1) return aq_booking_error('attempted');
    $offer = $quote['offer'];
    $rooms = [];
    $cribNotes = [];
    foreach ($offer['rooms'] ?? [$offer + $quote['stay']] as $i => $room) {
        $line = $quote['payment']['lines'][$i];
        $price = aq_pricing_decimal($line['price_cents']);
        $item = ['id' => $room['pms_id'], 'rate_id' => $room['rate_id'], 'price' => $price,
            'adults' => (string) $room['adults'], 'children' => (string) count($room['ages']), 'child_ages' => implode(',', $room['ages']), 'produse_extra' => []];
        // The account's default advance is kept untouched. This optional fixed amount
        // is an administrator-confirmed experiment, not evidence of an issued invoice.
        if ($quote['payment']['payment_choice'] === 'full') $item['procent_plata'] = $price . 'RON';
        if ($line['crib_count']) $cribNotes[] = 'Camera ' . ($i + 1) . ' · pătuț bebeluș × ' . $line['crib_count'] . ' · ' . aq_pricing_decimal($line['crib_cents']) . ' RON inclus în prețul camerei';
        $rooms[] = $item;
    }
    $reservation = aq_booking_pms_contact($contact) + ['id' => $reference, 'checkin' => $quote['stay']['checkin'], 'checkout' => $quote['stay']['checkout'], 'rooms' => $rooms];
    if ($quote['payment']['payment_choice'] === 'full') $cribNotes[] = 'Solicitare plată integrală · ' . aq_pricing_decimal($quote['payment']['price_cents']) . ' RON';
    if ($cribNotes) $reservation['notes'] = trim(($reservation['notes'] ?? '') . "\n" . implode("\n", $cribNotes));
    $endpoint = 'https://www.5stardesk.com/apih.php';
    $curl = static function ($handle, $args, $url) use ($endpoint): void { if ($url === $endpoint && function_exists('curl_setopt')) curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 3); };
    add_action('http_api_curl', $curl, 10, 3);
    try {
        $response = wp_safe_remote_post($endpoint, ['headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'], 'body' => wp_json_encode(['actiune' => 'send_booking', 't' => $keys['t'], 't1' => $keys['t1'], 'reservation' => $reservation]), 'data_format' => 'body', 'timeout' => 12, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 2097153]);
    } catch (Throwable $e) { $response = aq_booking_error('uncertain'); }
    finally { remove_action('http_api_curl', $curl, 10); }
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) < 200 || wp_remote_retrieve_response_code($response) >= 300) return aq_booking_error('uncertain');
    $data = aq_channel_exact_json(wp_remote_retrieve_body($response));
    if (is_wp_error($data)) return aq_booking_error('uncertain');
    if (in_array($data['ok'] ?? null, [false, 'false'], true)) return new WP_Error('aq_booking_rejected', 'Refuz explicit PMS.');
    if (!in_array($data['ok'] ?? null, [true, 'true'], true) || is_wp_error(aq_channel_id($data['id_rezervare'] ?? null, false))) return aq_booking_error('uncertain');
    return ['pms_id' => $data['id_rezervare'], 'payment_url' => aq_booking_payment_url($data['link_plata'] ?? null)];
}
