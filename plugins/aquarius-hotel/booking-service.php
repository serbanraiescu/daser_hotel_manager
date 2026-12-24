<?php
defined('ABSPATH') || exit;

function aq_booking_live_enabled(): bool {
    if (get_option('aq_booking_schema') !== '1') return false;
    wp_cache_delete('aq_booking_settings', 'options');
    return get_option('aq_booking_settings', [])['allow_live_send'] ?? false;
}
function aq_booking_current_revision(): string {
    foreach (['aq_channel_connection', 'aq_channel_credentials', 'aq_channel_mappings'] as $option) wp_cache_delete($option, 'options');
    wp_cache_delete('last_changed', 'posts');
    $inventory = aq_channel_inventory();
    if (!is_wp_error($inventory)) foreach (array_merge(array_column($inventory['types'], 'id'), array_keys($inventory['units'])) as $id) clean_post_cache($id);
    return aq_channel_revision();
}
function aq_booking_fetch(array $stay) {
    if (!current_user_can('manage_options')) return aq_booking_error('access');
    $calendar = aq_channel_request('get_calendar', ['checkin' => $stay['checkin'], 'checkout' => $stay['checkout']]);
    if (is_wp_error($calendar)) return $calendar;
    $calendar = aq_channel_calendar($calendar, $stay); if (is_wp_error($calendar)) return $calendar;
    $raw = aq_channel_request('get_avail', ['checkin' => $stay['checkin'], 'checkout' => $stay['checkout'], 'adulti' => (string) $stay['adults'], 'varste_copii' => implode(',', $stay['ages'])]);
    if (is_wp_error($raw)) return $raw;
    $offers = aq_channel_offers($raw); if (is_wp_error($offers)) return $offers;
    $inventory = aq_channel_inventory(); if (is_wp_error($inventory)) return $inventory;
    $mappings = aq_channel_effective_mappings();
    $keys = aq_channel_keys();
    if (is_wp_error($keys)) return $keys;

    $configured = [];
    foreach ($mappings as $stable => $mapping) {
        if (empty($mapping['effective_confirmed']) || !isset($inventory['types'][$stable])) continue;
        $post = get_post($inventory['types'][$stable]['id']);
        if (!$post || !in_array($post->post_status, ['publish', 'draft', 'private'], true)) continue;
        $pair = $mapping['representative_id'] . ':' . $mapping['rate_id'];
        $configured[$pair] = ['category' => $stable, 'post' => $post];
    }

    $eligible = [];
    $excluded = [];
    $children = count($stay['ages']);
    $total = $stay['adults'] + $children;
    foreach ($offers as $offer) {
        $pair = $offer['id'] . ':' . $offer['rate_id'];
        $match = $configured[$pair] ?? null;
        $limits = $offer['limits'];
        $reason = '';
        if ($offer['count'] < 1) $reason = 'stock';
        elseif (!$match) $reason = 'mapping';
        elseif ($stay['adults'] < $limits['ocupare_min']) $reason = 'pms_min_adults';
        elseif ($stay['adults'] > $limits['ocupare_max']) $reason = 'pms_max_adults';
        elseif ($total > $limits['ocupare_max_total']) $reason = 'pms_max_total';
        else {
            foreach (['capacity' => $total, 'max_adults' => $stay['adults'], 'max_children' => $children] as $field => $people) {
                $value = get_post_meta($match['post']->ID, '_aq_' . $field, true);
                if ($value === '') continue;
                $ceiling = aq_pricing_integer($value, 100);
                if (is_wp_error($ceiling) || $ceiling === null || $people > $ceiling) {
                    $reason = 'local_' . $field;
                    break;
                }
            }
        }
        $rateName = aq_channel_provider_detail($offer['rate_name'], $keys) ?: 'Plan tarifar';
        if ($reason !== '') {
            $excluded[] = [
                'name' => aq_channel_provider_detail($offer['name'], $keys) ?: 'Ofertă 5starDesk',
                'rate_name' => $rateName,
                'pms_id' => $offer['id'],
                'rate_id' => $offer['rate_id'],
                'reason' => $reason,
                'limit' => match ($reason) {
                    'pms_min_adults' => $limits['ocupare_min'],
                    'pms_max_adults' => $limits['ocupare_max'],
                    'pms_max_total' => $limits['ocupare_max_total'],
                    default => null,
                },
            ];
            continue;
        }
        $post = $match['post'];
        $eligible[$match['category'] . ':' . $offer['rate_id']] = [
            'category' => $match['category'], 'name' => $post->post_title,
            'is_draft' => $post->post_status !== 'publish', 'pms_id' => $offer['id'],
            'rate_id' => $offer['rate_id'], 'rate_name' => $rateName,
            'price_cents' => $offer['price_cents'], 'count' => $offer['count'],
        ];
    }
    return ['currency' => $calendar['currency'], 'offers' => $eligible, 'observed_count' => count($offers), 'excluded' => $excluded];
}
function aq_booking_search(array $input) {
    if (!current_user_can('manage_options')) return aq_booking_error('access');
    if (get_option('aq_booking_schema') !== '1') return aq_booking_error('storage');
    $throttle = 'aq_booking_search_' . get_current_user_id();
    if (get_transient($throttle)) return aq_booking_error('busy');
    set_transient($throttle, 1, 3);
    $stay = aq_channel_stay($input);
    $revision = aq_booking_current_revision();
    $result = is_wp_error($stay) ? $stay : aq_booking_fetch($stay);
    if (is_wp_error($result)) {
        $public = aq_channel_public_notice($result);
        $event = aq_booking_event('search', 'failed', is_wp_error($stay) ? [] : $stay, '', '', ['public_code' => $public['code'], 'offer_count' => 0]);
        return is_wp_error($event) ? $event : $result;
    }
    // A settings/mapping change during either HTTP request invalidates the entire quote.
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
    $contact = [];
    foreach (['name' => 150, 'email' => 254, 'phone' => 25, 'city' => 150, 'street' => 250] as $field => $max) {
        $value = $input[$field] ?? '';
        if (!is_string($value) || mb_strlen($value) > $max) return aq_booking_error('contact');
        $contact[$field] = sanitize_text_field($value);
    }
    if (mb_strlen($contact['name']) < 3 || !is_email($contact['email']) || !preg_match('/^\+?[0-9 ()-]{7,25}$/D', $contact['phone'])) return aq_booking_error('contact');
    $selected = ['stay' => $quote['stay'], 'revision' => $quote['revision'], 'expires_at' => $quote['expires_at'], 'currency' => $quote['currency'], 'offer_key' => $key, 'offer' => $quote['offers'][$key]];
    $hash = hash_hmac('sha256', wp_json_encode([$ref, $selected, $contact]), wp_salt('auth'));
    $table = aq_booking_table('requests');
    $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE search_ref = %s OR idempotency_key = %s", $ref, $idem), ARRAY_A);
    if ($existing) return (int) $existing['actor_id'] === get_current_user_id() && hash_equals($existing['request_hash'], $hash) ? $existing['reference'] : aq_booking_error('conflict');
    $cipher = aq_booking_contact_cipher($contact); if (is_wp_error($cipher)) return $cipher;
    $reference = wp_generate_uuid4(); $now = gmdate('Y-m-d H:i:s');
    return aq_booking_atomic(static function () use ($wpdb, $table, $reference, $ref, $idem, $selected, $hash, $cipher, $now) {
        if ($wpdb->insert($table, ['reference' => $reference, 'search_ref' => $ref, 'idempotency_key' => $idem, 'actor_id' => get_current_user_id(), 'created_at' => $now, 'updated_at' => $now, 'status' => 'local_request', 'request_hash' => $hash, 'quote' => wp_json_encode($selected), 'contact_ciphertext' => $cipher]) !== 1) return aq_booking_error('storage');
        $event = aq_booking_event('local_request_created', 'local_request', $selected['stay'], $ref, $reference, ['category' => $selected['offer']['category'], 'price_cents' => $selected['offer']['price_cents'], 'currency' => $selected['currency']]);
        return is_wp_error($event) ? $event : $reference;
    });
}
function aq_booking_send(string $reference, bool $confirmed) {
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
        $validatedStay = aq_channel_stay(['checkin' => $quote['stay']['checkin'], 'checkout' => $quote['stay']['checkout'], 'adults' => (string) $quote['stay']['adults'], 'ages' => implode(',', $quote['stay']['ages'])]);
        if (is_wp_error($validatedStay)) return aq_booking_error('expired');
        $fresh = aq_booking_fetch($validatedStay);
        if (is_wp_error($fresh)) return $fresh;
        $offer = $fresh['offers'][$quote['offer_key']] ?? null;
        if (!$offer || $offer['pms_id'] !== $quote['offer']['pms_id'] || $offer['rate_id'] !== $quote['offer']['rate_id']) return aq_booking_error('unavailable');
        if ($offer['price_cents'] !== $quote['offer']['price_cents'] || $fresh['currency'] !== $quote['currency']) return aq_booking_error('price_changed');
        if (!aq_booking_live_enabled()) return aq_booking_error('disabled');
        if (!hash_equals(aq_booking_current_revision(), $quote['revision'])) return aq_booking_error('expired');
        $contact = aq_booking_contact_plain($row['contact_ciphertext']); if (is_wp_error($contact)) return $contact;
        $intent = aq_booking_atomic(static function () use ($wpdb, $table, $reference, $quote, $row) {
            if ($wpdb->update($table, ['attempted' => 1, 'status' => 'sending', 'updated_at' => gmdate('Y-m-d H:i:s')], ['reference' => $reference, 'attempted' => 0, 'status' => 'local_request']) !== 1) return aq_booking_error('storage');
            return aq_booking_event('send_started', 'sending', $quote['stay'], $row['search_ref'], $reference);
        });
        if (is_wp_error($intent)) return $intent;
        $response = aq_booking_transport($reference);
        $status = is_wp_error($response) ? ($response->get_error_code() === 'aq_booking_rejected' ? 'pms_rejected' : 'needs_reconciliation') : 'pms_confirmed';
        $pmsId = is_wp_error($response) ? '' : $response['pms_id'];
        $stored = aq_booking_atomic(static function () use ($wpdb, $table, $reference, $status, $pmsId, $quote, $row) {
            if ($wpdb->update($table, ['status' => $status, 'pms_id' => $pmsId, 'updated_at' => gmdate('Y-m-d H:i:s')], ['reference' => $reference, 'status' => 'sending', 'attempted' => 1]) !== 1) return aq_booking_error('storage');
            return aq_booking_event($status, $status, $quote['stay'], $row['search_ref'], $reference, ['category' => $quote['offer']['category'], 'price_cents' => $quote['offer']['price_cents'], 'currency' => $quote['currency'], 'pms_id' => $pmsId, 'payment_status' => 'unknown']);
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
    $reservation = $contact + ['id' => $reference, 'checkin' => $quote['stay']['checkin'], 'checkout' => $quote['stay']['checkout'], 'rooms' => [['id' => $offer['pms_id'], 'rate_id' => $offer['rate_id'], 'price' => aq_pricing_decimal($offer['price_cents']), 'adults' => (string) $quote['stay']['adults'], 'children' => (string) count($quote['stay']['ages']), 'child_ages' => implode(',', $quote['stay']['ages']), 'produse_extra' => []]]];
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
    return ['pms_id' => $data['id_rezervare']];
}
