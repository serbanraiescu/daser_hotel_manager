<?php
defined('ABSPATH') || exit;

function aq_pricing_tabs(): array { return ['rates' => 'Tarife camere', 'occupancy' => 'Copii și adulți', 'payment' => 'Single și avans', 'taxes' => 'Taxe și beneficii', 'stay' => 'Check-in / Check-out']; }
function aq_pricing_url(string $tab = 'rates'): string { return add_query_arg(['page' => 'aquarius-pricing', 'tab' => $tab], admin_url('admin.php')); }
function aq_pricing_fields(): array {
    return ['starts_on', 'ends_on', 'single_mode', 'single_percent', 'single_amount', 'deposit_mode', 'deposit_percent', 'deposit_amount', 'resort_tax_cents', 'resort_tax_mode', 'resort_tax_children', 'resort_tax_included', 'loyalty_percent', 'cot_inventory', 'cot_amount', 'cot_unit', 'adult_amount', 'adult_unit', 'checkin_time', 'checkout_time'];
}
function aq_pricing_cents($input) {
    if ($input === '' || $input === null) return null;
    if ((!is_string($input) && !is_int($input)) || !preg_match('/^(0|[1-9][0-9]{0,8})(?:[.,]([0-9]{1,2}))?$/D', trim((string) $input), $m)) return new WP_Error('aq_pricing_money', 'Introdu o sumă pozitivă sau zero, cu cel mult două zecimale, fără separatori de mii.');
    return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
}
function aq_pricing_decimal(int $cents): string { return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT); }
function aq_pricing_integer($input, int $max) {
    if ($input === '' || $input === null) return null;
    if ((!is_string($input) && !is_int($input)) || !preg_match('/^(0|[1-9][0-9]{0,8})$/D', (string) $input) || (int) $input > $max) return new WP_Error('aq_pricing_integer', 'Introdu un număr întreg între 0 și ' . $max . '.');
    return (int) $input;
}
function aq_pricing_cot_inventory(array $pricing): int {
    $value = $pricing['cot_inventory'] ?? null;
    if ($value === null || $value === '') return 2;
    $inventory = aq_pricing_integer($value, 20);
    return is_int($inventory) ? $inventory : 0;
}
function aq_pricing_types() {
    $result = [];
    foreach (get_posts(['post_type' => 'aq_room_type', 'post_status' => ['publish', 'draft', 'pending', 'private', 'future'], 'numberposts' => -1, 'orderby' => ['menu_order' => 'ASC', 'ID' => 'ASC']]) as $post) {
        $stable = get_post_meta($post->ID, '_aq_stable_id', true);
        if (!is_string($stable) || !preg_match('/^aq-room-0[1-6]$/D', $stable)) continue;
        if (isset($result[$stable])) return new WP_Error('aq_pricing_inventory', 'Două categorii folosesc același ID Aquarius. Corectează inventarul înainte de salvarea tarifelor.');
        $numbers = [];
        foreach (get_posts(['post_type' => 'aq_physical_room', 'post_status' => ['publish', 'draft', 'pending', 'private', 'future'], 'meta_key' => '_aq_type_id', 'meta_value' => $post->ID, 'numberposts' => -1]) as $room) {
            $number = get_post_meta($room->ID, '_aq_number', true); if (is_scalar($number) && $number !== '') $numbers[] = (string) $number;
        }
        natsort($numbers);
        $result[$stable] = ['id' => $post->ID, 'name' => $post->post_title, 'numbers' => array_values($numbers)];
    }
    return $result;
}
function aq_pricing_revision(): string { return hash('sha256', wp_json_encode([get_option('aq_pricing', []), aq_pricing_types()])); }
function aq_pricing_validate(array $request) {
    if (!current_user_can('manage_options')) return new WP_Error('aq_pricing_access', 'Acces interzis.');
    if (!is_string($request['aq_pricing_revision'] ?? null) || !hash_equals(aq_pricing_revision(), $request['aq_pricing_revision'])) return new WP_Error('aq_pricing_conflict', 'Prețurile sau categoriile au fost modificate între timp. Reîncarcă pagina înainte de salvare.');
    foreach (['aq_pricing_present', 'aq_children_present', 'aq_rates_present'] as $marker) if (($request[$marker] ?? '') !== '1') return new WP_Error('aq_pricing_form', 'Formular incomplet. Reîncarcă pagina.');
    if (!is_array($request['pricing'] ?? null)) return new WP_Error('aq_pricing_form', 'Formular invalid.');
    $current = get_option('aq_pricing', []);
    if (!is_array($current)) return new WP_Error('aq_pricing_data', 'Configurația importată necesită verificare înainte de editare.');
    foreach (['children', 'room_rates'] as $key) if (isset($current[$key]) && !is_array($current[$key])) return new WP_Error('aq_pricing_data', 'Regulile importate necesită verificarea formatului înainte de editare.');
    foreach ($current['children'] ?? [] as $row) if (!is_array($row)) return new WP_Error('aq_pricing_data', 'Un interval importat necesită verificare înainte de editare.');
    $input = $request['pricing']; $data = $current;
    $hasCotPrice = array_key_exists('cot_amount', $input) || array_key_exists('cot_unit', $input);
    foreach (aq_pricing_fields() as $key) {
        // A form opened before the update does not carry the new cot price fields.
        if (!$hasCotPrice && in_array($key, ['cot_amount', 'cot_unit'], true)) continue;
        if (!array_key_exists($key, $input) || (!is_string($input[$key]) && !is_int($input[$key]) && $input[$key] !== null)) {
            return new WP_Error('aq_pricing_form', 'Formular incomplet sau invalid. Reîncarcă pagina.');
        }
    }
    foreach (['single_amount', 'deposit_amount', 'adult_amount', 'resort_tax_cents'] as $key) {
        $value = aq_pricing_cents($input[$key]); if (is_wp_error($value)) return $value;
        $data[$key] = $value === null ? null : ($key === 'resort_tax_cents' ? $value : aq_pricing_decimal($value));
    }
    if ($hasCotPrice) {
        $amount = aq_pricing_cents($input['cot_amount']);
        if (is_wp_error($amount)) return $amount;
        $unit = $input['cot_unit'] === '' ? null : $input['cot_unit'];
        if ($unit !== null && !in_array($unit, ['night', 'stay'], true)) {
            return new WP_Error('aq_pricing_choice', 'Alege o unitate validă pentru tariful pătuțului.');
        }
        if ($amount !== null && $unit === null) {
            return new WP_Error('aq_pricing_required', 'Alege dacă tariful pătuțului se aplică pe noapte sau pe sejur.');
        }
        $data['cot_amount'] = $amount === null ? null : aq_pricing_decimal($amount);
        $data['cot_unit'] = $unit;
    }
    foreach (['single_percent' => 100, 'deposit_percent' => 100, 'loyalty_percent' => 100, 'cot_inventory' => 20] as $key => $max) {
        $value = aq_pricing_integer($input[$key], $max); if (is_wp_error($value)) return $value; $data[$key] = $value;
    }
    foreach (['single_mode' => ['discount', 'fixed_price'], 'deposit_mode' => ['first_night', 'percent', 'fixed', 'none'], 'resort_tax_mode' => ['person_night', 'person_stay', 'stay'], 'adult_unit' => ['night', 'stay']] as $key => $allowed) {
        $value = $input[$key];
        if ($value !== '' && $value !== null && (!is_string($value) || !in_array($value, $allowed, true))) return new WP_Error('aq_pricing_choice', 'Alege una dintre opțiunile afișate pentru calculul regulilor.');
        $data[$key] = $value === '' ? null : $value;
    }
    foreach (['resort_tax_children', 'resort_tax_included'] as $key) {
        if (!in_array($input[$key], ['', null, '0', '1', 0, 1], true)) return new WP_Error('aq_pricing_choice', 'Alege Da, Nu sau Neconfigurat pentru taxă.');
        $data[$key] = $input[$key] === '' || $input[$key] === null ? null : (bool) (int) $input[$key];
    }
    foreach (['starts_on', 'ends_on'] as $key) {
        $value = $input[$key];
        if ($value !== '' && $value !== null) {
            $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if (!$date || $date->format('Y-m-d') !== $value) return new WP_Error('aq_pricing_date', 'Introdu o dată calendaristică validă.');
        }
        $data[$key] = $value === '' ? null : $value;
    }
    if (($data['starts_on'] === null) !== ($data['ends_on'] === null) || ($data['starts_on'] !== null && $data['ends_on'] < $data['starts_on'])) return new WP_Error('aq_pricing_date', 'Completează ambele date, cu sfârșitul perioadei după început sau în aceeași zi.');
    foreach (['checkin_time', 'checkout_time'] as $key) {
        $value = $input[$key];
        if ($value !== '' && $value !== null && (!is_string($value) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $value))) return new WP_Error('aq_pricing_time', 'Ora trebuie să aibă formatul HH:MM, între 00:00 și 23:59.');
        $data[$key] = $value === '' ? null : $value;
    }
    foreach ([['single_mode', 'discount', 'single_percent'], ['single_mode', 'fixed_price', 'single_amount'], ['deposit_mode', 'percent', 'deposit_percent'], ['deposit_mode', 'fixed', 'deposit_amount']] as [$mode, $choice, $field]) if ($data[$mode] === $choice && $data[$field] === null) return new WP_Error('aq_pricing_required', 'Completează valoarea pentru regula single sau de avans selectată.');
    if ($data['adult_amount'] !== null && $data['adult_unit'] === null) return new WP_Error('aq_pricing_required', 'Alege dacă suplimentul pentru adult se aplică pe noapte sau pe sejur.');
    if ($data['resort_tax_cents'] !== null && $data['resort_tax_mode'] === null) return new WP_Error('aq_pricing_required', 'Alege modul de calcul al taxei de stațiune.');
    $types = aq_pricing_types(); if (is_wp_error($types)) return $types;
    $rates = $request['rates'] ?? []; if (!is_array($rates) || count($rates) !== count($types) || array_diff(array_keys($rates), array_keys($types))) return new WP_Error('aq_pricing_rates', 'Lista categoriilor este incompletă sau conține categorii necunoscute.');
    $data['room_rates'] = is_array($current['room_rates'] ?? null) ? $current['room_rates'] : [];
    foreach ($types as $stable => $type) {
        if (!is_array($rates[$stable]) || !array_key_exists('amount', $rates[$stable])) return new WP_Error('aq_pricing_rates', 'Tarif incomplet pentru ' . $type['name'] . '.');
        $value = aq_pricing_cents($rates[$stable]['amount']); if (is_wp_error($value)) return $value;
        if ($value !== null && ($data['starts_on'] === null || $data['ends_on'] === null)) return new WP_Error('aq_pricing_date', 'Completează perioada de valabilitate pentru tarifele camerelor.');
        $row = $data['room_rates'][$stable] ?? [];
        if (!is_array($row) || (isset($row['currency']) && $row['currency'] !== 'RON')) return new WP_Error('aq_pricing_rates', 'Tariful importat necesită verificarea formatului sau a monedei: ' . $type['name']);
        $data['room_rates'][$stable] = array_replace($row, ['amount' => $value === null ? null : aq_pricing_decimal($value), 'currency' => 'RON']);
    }
    $children = $request['children'] ?? [];
    if (!is_array($children) || count($children) > 20) return new WP_Error('aq_pricing_children', 'Sunt permise maximum 20 de intervale de vârstă.');
    $data['children'] = []; $ages = [];
    $oldChildren = is_array($current['children'] ?? null) ? array_values($current['children']) : [];
    foreach ($children as $index => $row) {
        if (!preg_match('/^[0-9]{1,6}$/D', (string) $index) || !is_array($row) || !array_key_exists('amount', $row)) return new WP_Error('aq_pricing_children', 'Interval de vârstă invalid.');
        $min = aq_pricing_integer($row['min'] ?? '', 17); $max = aq_pricing_integer($row['max'] ?? '', 17); $amount = aq_pricing_cents($row['amount']);
        if (is_wp_error($min) || is_wp_error($max) || is_wp_error($amount) || $min === null || $max === null || $amount === null || $min > $max || !in_array($row['unit'] ?? '', ['night', 'stay'], true)) return new WP_Error('aq_pricing_children', 'Completează corect vârstele 0–17 ani, suma și modul de aplicare pentru fiecare interval.');
        for ($age = $min; $age <= $max; $age++) { if (isset($ages[$age])) return new WP_Error('aq_pricing_children', 'Intervalele de vârstă pentru copii nu se pot suprapune.'); $ages[$age] = true; }
        $old = is_array($oldChildren[(int) $index] ?? null) ? $oldChildren[(int) $index] : [];
        $data['children'][] = array_replace($old, ['min' => $min, 'max' => $max, 'amount' => aq_pricing_decimal($amount), 'unit' => $row['unit']]);
    }
    return $data;
}
function aq_pricing_save(array $request) {
    $data = aq_pricing_validate($request); if (is_wp_error($data)) return $data;
    global $wpdb;
    $lock = 'aqpricing_' . substr(hash('sha256', DB_NAME . $wpdb->prefix), 0, 36);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) return new WP_Error('aq_pricing_busy', 'O altă salvare este în curs. Încearcă din nou.');
    $wpdb->query('START TRANSACTION');
    try {
        foreach (['aq_pricing', 'alloptions', 'notoptions'] as $key) wp_cache_delete($key, 'options');
        if (!hash_equals(aq_pricing_revision(), $request['aq_pricing_revision'])) throw new RuntimeException('Conflict');
        $backup = get_option('aq_pricing_editor_original', null);
        if ($backup === null) {
            $backup = ['version' => 1, 'pricing' => get_option('aq_pricing', [])];
            update_option('aq_pricing_editor_original', $backup, false);
            if (get_option('aq_pricing_editor_original') !== $backup) throw new RuntimeException('Backup failed');
        }
        update_option('aq_pricing', $data, false);
        if (get_option('aq_pricing') !== $data || $wpdb->last_error) throw new RuntimeException('Storage failed');
        $wpdb->query('COMMIT');
    } catch (Throwable $error) {
        $wpdb->query('ROLLBACK'); wp_cache_flush();
        if ($error->getMessage() === 'Conflict') return new WP_Error('aq_pricing_conflict', 'Prețurile au fost modificate între timp. Reîncarcă pagina înainte de salvare.');
        return new WP_Error('aq_pricing_save', 'Prețurile și regulile nu au fost salvate. Datele anterioare sunt păstrate; reîncarcă pagina și încearcă din nou.');
    } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    aq_cache_invalidate();
    return true;
}
function aq_pricing_recover(array $request): array {
    $clean = ['pricing' => [], 'rates' => [], 'children' => []];
    foreach (aq_pricing_fields() as $key) if (is_string($request['pricing'][$key] ?? null) || is_int($request['pricing'][$key] ?? null)) $clean['pricing'][$key] = sanitize_text_field((string) $request['pricing'][$key]);
    foreach (is_array($request['rates'] ?? null) ? array_slice($request['rates'], 0, 6, true) : [] as $key => $row) if (is_string($key) && preg_match('/^aq-room-0[1-6]$/D', $key) && is_array($row) && (is_string($row['amount'] ?? null) || is_int($row['amount'] ?? null))) $clean['rates'][$key] = ['amount' => sanitize_text_field((string) $row['amount'])];
    foreach (is_array($request['children'] ?? null) ? array_slice($request['children'], 0, 20, true) : [] as $index => $row) {
        if (!preg_match('/^[0-9]{1,6}$/D', (string) $index) || !is_array($row)) continue;
        foreach (['min', 'max', 'amount', 'unit'] as $key) $clean['children'][$index][$key] = is_string($row[$key] ?? null) || is_int($row[$key] ?? null) ? sanitize_text_field((string) $row[$key]) : '';
    }
    return $clean;
}
add_action('admin_post_aq_pricing_save', static function (): void {
    if (!current_user_can('manage_options')) wp_die('Acces interzis.', '', ['response' => 403]);
    check_admin_referer('aq_pricing_save', 'aq_pricing_nonce');
    $request = wp_unslash($_POST); $result = aq_pricing_save($request);
    $tab = is_string($request['active_tab'] ?? null) && isset(aq_pricing_tabs()[$request['active_tab']]) ? $request['active_tab'] : 'rates';
    if (is_wp_error($result)) {
        set_transient('aq_pricing_error_' . get_current_user_id(), ['message' => $result->get_error_message(), 'input' => $result->get_error_code() === 'aq_pricing_conflict' ? [] : aq_pricing_recover($request)], 600);
        wp_safe_redirect(aq_pricing_url($tab)); exit;
    }
    wp_safe_redirect(add_query_arg('saved', '1', aq_pricing_url($tab))); exit;
});
add_action('admin_enqueue_scripts', static function (): void {
    if (($_GET['page'] ?? '') !== 'aquarius-pricing') return;
    wp_enqueue_style('aq-hotel-info', plugins_url('hotel-info.css', __FILE__), [], filemtime(__DIR__ . '/hotel-info.css'));
    wp_enqueue_style('aq-pricing', plugins_url('pricing.css', __FILE__), ['aq-hotel-info'], filemtime(__DIR__ . '/pricing.css'));
    wp_enqueue_script('aq-pricing', plugins_url('pricing.js', __FILE__), [], filemtime(__DIR__ . '/pricing.js'), true);
});
require_once __DIR__ . '/pricing-view.php';
