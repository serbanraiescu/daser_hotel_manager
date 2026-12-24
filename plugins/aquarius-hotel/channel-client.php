<?php
defined('ABSPATH') || exit;
function aq_channel_exact_json(string $raw) {
    if (strlen($raw) > 2097152 || !json_validate($raw, 64)) return new WP_Error('aq_channel_response', 'Răspuns 5starDesk invalid sau prea mare.');
    $exact = preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"(*SKIP)(*F)|-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?/', static fn($m) => '"' . $m[0] . '"', $raw);
    try { $data = json_decode($exact, true, 64, JSON_THROW_ON_ERROR); } catch (Throwable $e) { return new WP_Error('aq_channel_response', 'Răspuns 5starDesk invalid.'); }
    return is_array($data) ? $data : new WP_Error('aq_channel_response', 'Răspuns 5starDesk invalid.');
}
function aq_channel_stay(array $input) {
    $zone = new DateTimeZone('Europe/Bucharest'); $today = new DateTimeImmutable('today', $zone); $dates = [];
    foreach (['checkin', 'checkout'] as $key) {
        $value = $input[$key] ?? null; $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone) : false;
        if (!$date || $date->format('Y-m-d') !== $value) return new WP_Error('aq_channel_dates', 'Alege date calendaristice valide pentru verificare.');
        $dates[$key] = $date;
    }
    if ($dates['checkin'] < $today || $dates['checkout'] <= $dates['checkin'] || $dates['checkout'] > $today->modify('+299 days')) return new WP_Error('aq_channel_dates', 'Intervalul trebuie să fie în viitor, în limita celor 300 de zile ale calendarului.');
    $adults = aq_pricing_integer($input['adults'] ?? '2', 20); if (is_wp_error($adults) || $adults === null || $adults < 1) return new WP_Error('aq_channel_people', 'Alege între 1 și 20 de adulți pentru scenariul de verificare.');
    $ages = $input['ages'] ?? ''; if (!is_string($ages) || strlen($ages) > 100) return new WP_Error('aq_channel_people', 'Vârstele copiilor trebuie separate prin virgulă.');
    $children = [];
    foreach (trim($ages) === '' ? [] : explode(',', $ages) as $age) { $value = aq_pricing_integer(trim($age), 17); if (is_wp_error($value) || $value === null) return new WP_Error('aq_channel_people', 'Vârstele copiilor trebuie să fie între 0 și 17 ani.'); $children[] = $value; }
    if (count($children) > 20) return new WP_Error('aq_channel_people', 'Scenariul permite maximum 20 de copii.');
    return ['checkin' => $input['checkin'], 'checkout' => $input['checkout'], 'adults' => $adults, 'ages' => $children];
}
function aq_channel_log(string $method, string $code, int $duration, string $phase = 'http'): void {
    $rows = (array) get_option('aq_channel_log', []);
    $rows[] = ['method' => $method, 'code' => $code, 'duration_ms' => $duration, 'at' => gmdate('c'), 'phase' => $phase];
    update_option('aq_channel_log', array_slice($rows, -20), false);
}
function aq_channel_provider_detail($value, array $keys): string {
    if (!is_string($value) || strlen($value) > 2048) return '';
    $value = html_entity_decode(wp_strip_all_tags($value, true), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = rawurldecode(rawurldecode($value));
    // Error bodies and database/server diagnostics are never copied into the report.
    if (preg_match('/[{}]|SQLSTATE|PDOException|Stack trace|\b(?:SELECT|INSERT|UPDATE|DELETE|ALTER|DROP|TRUNCATE)\b|\b(?:password|authorization|bearer|token|t|t1|api[_ -]?key)\s*[:=]/is', $value)) return '';
    foreach ($keys as $secret) if (is_string($secret) && $secret !== '') foreach ([$secret, base64_encode($secret), rawurlencode($secret)] as $variant) $value = str_ireplace($variant, '[redactat]', $value);
    $value = preg_replace('~https?://\S+|www\.\S+|[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}|\b[A-Z0-9_+/=-]{24,}\b~i', '[redactat]', $value);
    $value = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);
    $value = trim(preg_replace('/\s+/', ' ', $value));
    if (!preg_match('/\p{L}/u', str_replace('[redactat]', '', $value))) return '';
    return mb_substr($value, 0, 320);
}
function aq_channel_provider_rejection(array $data, array $keys): WP_Error {
    $message = is_string($data['mesaj'] ?? null) ? $data['mesaj'] : '';
    $detail = aq_channel_provider_detail($message, $keys);
    $text = strtolower(remove_accents($detail));
    $kind = match (true) {
        (bool) preg_match('/suspend|account.{0,25}inactiv|cont.{0,25}inactiv/', $text) => 'account_suspended',
        (bool) preg_match('/token|autentific|credential|cheie|api.?key|unauthori[sz]|permission|permisiun|access denied|acces interzis/', $text) => 'authentication',
        (bool) preg_match('/minim.{0,40}(nopti|noapte|night|stay)|minimum.{0,30}(night|stay)|min.?stay|durata.{0,25}minim/', $text) => 'minimum_stay',
        (bool) preg_match('/closed.{0,20}(arrival|departure)|(?:sosir|plecar|check.?in|check.?out).{0,30}(inchis|blocat)|stop.?sale|restrict/', $text) => 'restrictions',
        (bool) preg_match('/nu (?:mai )?(?:exista|sunt|avem).{0,90}(?:camere|disponibil|oferte)|no.{0,20}avail|no rooms|indisponibil|fara.{0,25}disponibil/', $text) => 'unavailable',
        (bool) preg_match('/tarif|pret|rate.?plan|price/', $text) => 'rates',
        (bool) preg_match('/varst|adulti|copii|child|adult|ocupare|occupancy|persoane/', $text) => 'occupancy',
        (bool) preg_match('/parametr|format|invalid|lipseste|missing|required|camp|request|metod|actiune/', $text) => 'parameters',
        default => 'rejected'
    };
    $code = 'aq_channel_pms_' . $kind;
    return new WP_Error($code, aq_channel_error_summary($code), ['provider_detail' => $detail]);
}
function aq_channel_request(string $method, array $payload) {
    if (!current_user_can('manage_options')) return new WP_Error('aq_channel_access', 'Acces interzis.');
    if (!in_array($method, ['get_calendar', 'get_avail'], true)) return new WP_Error('aq_channel_readonly', 'Această integrare permite numai citirea calendarului și a ofertelor.');
    if (empty(get_option('aq_channel_connection', [])['read_enabled'])) return new WP_Error('aq_channel_disabled', 'Activează verificările de citire în fila Conexiune.');
    $stay = aq_channel_stay(['checkin' => $payload['checkin'] ?? '', 'checkout' => $payload['checkout'] ?? '', 'adults' => $payload['adulti'] ?? '2', 'ages' => $payload['varste_copii'] ?? '']);
    if (is_wp_error($stay)) return $stay;
    $keys = aq_channel_keys(); if (is_wp_error($keys)) return $keys;
    if (!is_string($keys['t'] ?? null) || !is_string($keys['t1'] ?? null) || !$keys['t'] || !$keys['t1']) return new WP_Error('aq_channel_keys', 'Configurează ambele chei în fila Conexiune.');
    $body = ['checkin' => $stay['checkin'], 'checkout' => $stay['checkout']];
    if ($method === 'get_avail') $body += ['adulti' => (string) $stay['adults'], 'copii' => (string) count($stay['ages']), 'varste_copii' => implode(',', $stay['ages'])];
    $body += ['t' => $keys['t'], 't1' => $keys['t1'], 'actiune' => $method];
    $endpoint = 'https://www.5stardesk.com/apih.php';
    $curl = static function ($handle, $args, $url) use ($endpoint): void { if ($url === $endpoint && function_exists('curl_setopt')) curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 3); };
    $started = hrtime(true); add_action('http_api_curl', $curl, 10, 3);
    try {
        $response = wp_safe_remote_post($endpoint, ['headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'], 'body' => wp_json_encode($body), 'data_format' => 'body', 'timeout' => 12, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 2097153]);
    } catch (Throwable $e) { $response = new WP_Error('aq_channel_network', 'Conexiune neconfirmată.'); }
    finally { remove_action('http_api_curl', $curl, 10); }
    $duration = intdiv(hrtime(true) - $started, 1000000); $code = 'success'; $phase = 'http';
    if (is_wp_error($response)) { $code = 'network_error'; $data = new WP_Error('aq_channel_network', 'Conexiunea cu 5starDesk nu a putut fi confirmată. Nu s-a retrimis cererea.'); }
    elseif (wp_remote_retrieve_response_code($response) < 200 || wp_remote_retrieve_response_code($response) >= 300) { $code = in_array(wp_remote_retrieve_response_code($response), [401, 403], true) ? 'authentication_error' : 'http_error'; $data = new WP_Error('aq_channel_http', '5starDesk nu a acceptat verificarea. Verifică accesul și configurația contului.'); }
    else {
        $data = aq_channel_exact_json(wp_remote_retrieve_body($response));
        if (is_wp_error($data)) $code = 'invalid_response';
        elseif (array_key_exists('ok', $data) && !in_array($data['ok'], [true, false, 'true', 'false'], true)) { $code = 'invalid_status_flag'; $phase = 'validation'; $data = new WP_Error('aq_channel_status_flag', 'Indicator de status 5starDesk neacceptat.'); }
        elseif (in_array($data['ok'] ?? null, [false, 'false'], true)) { $data = aq_channel_provider_rejection($data, $keys); $code = $data->get_error_code(); $phase = 'provider'; }
        elseif ($method === 'get_calendar' && !in_array($data['ok'] ?? null, [true, 'true'], true)) { $code = 'invalid_status_flag'; $phase = 'validation'; $data = new WP_Error('aq_channel_status_flag', 'Lipsește indicatorul de succes al calendarului.'); }
    }
    aq_channel_log($method, $code, $duration, $phase);
    return $data;
}
function aq_channel_count($value, int $max = 10000) {
    if (!is_string($value) || !preg_match('/^[0-9]{1,6}$/D', $value) || (int) $value > $max) return new WP_Error('aq_channel_response', 'Valoare numerică 5starDesk invalidă.');
    return (int) $value;
}
function aq_channel_calendar_date($value) {
    if (!is_string($value)) return new WP_Error('aq_channel_calendar_date', 'Format de dată neacceptat în calendar.');
    $value = trim($value);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m)) { $year = (int) $m[1]; $month = (int) $m[2]; $day = (int) $m[3]; }
    elseif (preg_match('/^(\d{1,2}) ([A-Za-z]{3}) (\d{4})$/D', $value, $m)) {
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
        $day = (int) $m[1]; $month = $months[strtolower($m[2])] ?? 0; $year = (int) $m[3];
    } else return new WP_Error('aq_channel_calendar_date', 'Format de dată neacceptat în calendar.');
    if (!checkdate($month, $day, $year)) return new WP_Error('aq_channel_calendar_date', 'Dată calendaristică invalidă în răspuns.');
    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}
function aq_channel_error_summary(string $code): string {
    return match ($code) {
        'aq_channel_calendar_date' => '5starDesk a răspuns, dar o dată din calendar nu a putut fi interpretată. Sunt acceptate YYYY-MM-DD și zi lună prescurtată an (de exemplu 23 Dec 2026).',
        'aq_channel_calendar_duplicate' => 'Răspunsul conține mai multe înregistrări pentru aceeași zi. Calendarul nu a fost cumulat.',
        'aq_channel_calendar', 'aq_channel_calendar_shape' => '5starDesk a răspuns, dar structura calendarului nu corespunde formatului așteptat.',
        'aq_channel_calendar_currency' => 'Răspunsul calendarului nu conține un cod de monedă valid.',
        'aq_channel_response' => 'Răspunsul este invalid, prea mare sau conține o disponibilitate numerică neacceptată.',
        'aq_pricing_money' => 'Un preț returnat nu poate fi interpretat exact cu maximum două zecimale. Nu a fost rotunjit sau înlocuit cu zero.',
        'aq_channel_offers', 'aq_channel_id' => 'Răspunsul ofertelor are o structură, un ID sau limite de ocupare neacceptate.',
        'aq_channel_disabled' => 'Verificările de citire sunt dezactivate. Activează-le în fila Conexiune și salvează.',
        'aq_channel_keys', 'aq_channel_crypto' => 'Cheile API lipsesc sau nu pot fi citite. Reconfigurează-le în fila Conexiune.',
        'aq_channel_network' => 'Conexiunea cu 5starDesk nu a putut fi confirmată. Nu s-a efectuat retry automat.',
        'aq_channel_status_flag' => 'Indicatorul de status returnat de 5starDesk are un format neacceptat. Rezultatul rămâne neconfirmat.',
        'aq_channel_pms_authentication' => '5starDesk a refuzat accesul pentru această acțiune. Verifică drepturile API ale contului și cheile configurate.',
        'aq_channel_pms_account_suspended' => '5starDesk indică o problemă de activare sau suspendare a contului. Verifică situația contului cu providerul.',
        'aq_channel_pms_minimum_stay' => '5starDesk indică o regulă privind durata minimă a sejurului. Verifică numărul de nopți permis în perioada aleasă.',
        'aq_channel_pms_restrictions' => '5starDesk indică restricții pentru perioada sau sosirea/plecarea aleasă.',
        'aq_channel_pms_unavailable' => '5starDesk nu a găsit oferte pentru perioada și componența cerută. Disponibilitatea din calendar nu garantează un plan eligibil pentru acest scenariu.',
        'aq_channel_pms_rates' => '5starDesk indică o problemă de tarif sau de plan tarifar pentru verificarea cerută.',
        'aq_channel_pms_occupancy' => '5starDesk indică o problemă legată de adulți, copii, vârste sau regulile de ocupare.',
        'aq_channel_pms_parameters' => '5starDesk indică o problemă cu parametrii sau cu metoda cererii. Verifică explicația redactată de mai jos.',
        'aq_channel_pms_rejected' => '5starDesk a refuzat cererea de oferte. Verifică explicația redactată de mai jos; cauza exactă nu este confirmată automat.',
        'aq_channel_http', 'aq_channel_rejected' => '5starDesk nu a acceptat verificarea. Verifică cheile, accesul contului și perioada aleasă.',
        default => 'Verificarea nu a putut fi finalizată. Verifică configurația și repetă citirea.'
    };
}
function aq_channel_calendar(array $data, array $stay, bool $includePrices = true) {
    if (!is_array($data['disp'] ?? null) || ($includePrices && !is_array($data['pret_minim'] ?? null)) || count($data['disp']) > 100) return new WP_Error('aq_channel_calendar_shape', 'Structura calendarului nu corespunde contractului cunoscut.');
    if (!is_string($data['moneda'] ?? null) || !preg_match('/^[A-Z]{3}$/D', $data['moneda'])) return new WP_Error('aq_channel_calendar_currency', 'Cod de monedă invalid.');
    $days = []; $names = [];
    foreach ($data['disp'] as $name => $dates) {
        if ((!is_string($name) && !is_int($name)) || strlen((string) $name) > 512 || !is_array($dates)) return new WP_Error('aq_channel_calendar', 'Calendar invalid.');
        $name = (string) $name;
        $names[] = sanitize_text_field($name); $prices = []; $seen = [];
        $sourcePrices = $includePrices ? ($data['pret_minim'][$name] ?? []) : [];
        if (!is_array($sourcePrices)) return new WP_Error('aq_channel_calendar_shape', 'Tabel de prețuri invalid.');
        foreach ($sourcePrices as $sourceDate => $raw) {
            $date = aq_channel_calendar_date($sourceDate); if (is_wp_error($date)) return $date;
            if (array_key_exists($date, $prices)) return new WP_Error('aq_channel_calendar_duplicate', 'Mai multe prețuri pentru aceeași zi.');
            $price = $raw === null ? null : aq_pricing_cents($raw); if (is_wp_error($price)) return $price;
            $prices[$date] = $price;
        }
        foreach ($dates as $sourceDate => $count) {
            $date = aq_channel_calendar_date($sourceDate); if (is_wp_error($date)) return $date;
            if (isset($seen[$date])) return new WP_Error('aq_channel_calendar_duplicate', 'Mai multe disponibilități pentru aceeași zi.'); $seen[$date] = true;
            if ($date < $stay['checkin'] || $date >= $stay['checkout']) continue;
            $available = aq_channel_count($count); if (is_wp_error($available)) return $available;
            $days[] = ['name' => sanitize_text_field($name), 'date' => $date, 'available' => $available, 'from_cents' => $prices[$date] ?? null];
            if (count($days) > 10000) return new WP_Error('aq_channel_calendar', 'Calendar prea mare pentru această verificare.');
        }
    }
    return ['currency' => $data['moneda'], 'names' => array_values(array_unique($names)), 'days' => $days];
}
function aq_channel_offers(array $data, bool $includePrices = true) {
    if (!is_array($data['camere'] ?? null) || count($data['camere']) > 500) return new WP_Error('aq_channel_offers', 'Structura ofertelor nu corespunde contractului cunoscut.');
    $rows = []; $seen = [];
    foreach ($data['camere'] as $row) {
        if (!is_array($row)) return new WP_Error('aq_channel_offers', 'Ofertă invalidă.');
        $id = aq_channel_id($row['id_camera'] ?? null, false); $rate = aq_channel_id($row['id_rateplan'] ?? null, false);
        $price = $includePrices ? aq_pricing_cents($row['pret_camera'] ?? null) : null; $count = aq_channel_count($row['numar_camere'] ?? null);
        if (is_wp_error($id) || is_wp_error($rate) || is_wp_error($price) || ($includePrices && $price === null) || is_wp_error($count) || !is_string($row['nume_camera'] ?? null) || !is_string($row['nume_rateplan'] ?? null) || strlen($row['nume_camera']) > 512 || strlen($row['nume_rateplan']) > 512) return new WP_Error('aq_channel_offers', 'Ofertă invalidă.');
        $key = $id . ':' . $rate; if (isset($seen[$key])) return new WP_Error('aq_channel_offers', 'Răspuns ambiguu: aceeași ofertă apare de mai multe ori.'); $seen[$key] = true;
        $limits = [];
        $fields = $includePrices ? ['ocupare_min', 'ocupare_max', 'ocupare_max_total', 'ocupare_standard'] : ['ocupare_max', 'ocupare_max_total'];
        foreach ($fields as $field) { $value = aq_channel_count($row[$field] ?? null, 100); if (is_wp_error($value) || ($field !== 'ocupare_min' && $value < 1)) return new WP_Error('aq_channel_offers', 'Limite de ocupare invalide în răspuns.'); $limits[$field] = $value; }
        $rows[] = ['id' => $id, 'rate_id' => $rate, 'name' => sanitize_text_field($row['nume_camera']), 'rate_name' => sanitize_text_field($row['nume_rateplan']), 'price_cents' => $price, 'count' => $count, 'grouped' => $count > 1, 'limits' => $limits];
    }
    return $rows;
}
// Public output is a fixed vocabulary. Never forward provider_detail or the private error message.
function aq_channel_public_notice(WP_Error $error): array {
    $reason = $error->get_error_code();
    $notice = ['code' => 'temporarily_unavailable', 'message' => 'Nu putem verifica disponibilitatea momentan. Încearcă din nou sau contactează recepția.'];
    if ($reason === 'aq_channel_pms_minimum_stay') {
        $notice = ['code' => 'minimum_stay', 'message' => 'Pentru perioada aleasă se aplică o durată minimă a sejurului. Încearcă un sejur mai lung sau contactează recepția.'];
        $data = $error->get_error_data(); $detail = is_array($data) && is_string($data['provider_detail'] ?? null) ? strtolower(remove_accents($data['provider_detail'])) : '';
        preg_match_all('/\b(?:sejur(?:ul)?\s+minim(?:um)?(?:\s+este)?(?:\s+de)?|minimum\s+stay(?:\s+is)?(?:\s+of)?|minim(?:um)?(?:\s+de)?)\s*[:=]?\s*([1-9][0-9]{0,2})\s*(?:nopti|noapte|nights?|zile|days?)\b/u', $detail, $matches);
        $nights = array_unique($matches[1]);
        // Days are intentionally excluded: nights are the booking unit and cannot be inferred.
        if (count($nights) === 1 && !preg_match('/\b(?:zile|days?)\b/u', $detail) && !preg_match('/\b(?:nu|not|fara|without|except|exceptie|exceptii|pana|until|maximum|maxim|sau|or|daca|if|cand|when)\b/u', $detail)) {
            $minimum = (int) reset($nights);
            if ($minimum >= 1 && $minimum <= 299) {
                $notice['minimum_nights'] = $minimum;
                $notice['message'] = 'Pentru perioada aleasă este necesar un sejur de minimum ' . $minimum . ($minimum === 1 ? ' noapte.' : ' nopți.');
            }
        }
    } elseif ($reason === 'aq_channel_pms_occupancy') {
        $notice = ['code' => 'occupancy', 'message' => 'Nu am găsit o cameră pentru această combinație de adulți și copii. Încearcă mai multe camere sau modifică selecția.'];
    } elseif (in_array($reason, ['aq_channel_pms_unavailable', 'aq_channel_pms_rates', 'aq_channel_pms_restrictions'], true)) {
        $notice = ['code' => 'unavailable', 'message' => 'Nu am găsit disponibilitate pentru selecția ta. Încearcă alte date.'];
    } elseif (in_array($reason, ['aq_channel_dates', 'aq_channel_people'], true)) {
        $notice = ['code' => 'invalid_selection', 'message' => 'Verifică datele sejurului și numărul de adulți și copii, apoi încearcă din nou.'];
    }
    return $notice;
}
function aq_channel_effective_mappings(): array {
    $inventory = aq_channel_inventory(); if (is_wp_error($inventory)) return [];
    $frequency = []; foreach ($inventory['units'] as $unit) if ($unit['external_id'] !== '') $frequency[$unit['external_id']] = ($frequency[$unit['external_id']] ?? 0) + 1;
    $result = (array) get_option('aq_channel_mappings', []);
    $representatives = []; foreach ($result as $row) if (is_array($row) && !empty($row['confirmed']) && is_string($row['representative_id'] ?? null)) $representatives[$row['representative_id']] = ($representatives[$row['representative_id']] ?? 0) + 1;
    foreach ($result as $stable => &$mapping) {
        if (!is_array($mapping)) { $mapping = ['effective_confirmed' => false]; continue; }
        $ids = []; foreach ($inventory['units'] as $unit) if ($unit['type'] === $stable && $unit['external_id'] !== '') $ids[] = $unit['external_id'];
        $sourceValid = ($mapping['association_kind'] ?? '') === 'offer'
            ? is_string($mapping['connection_revision'] ?? null) && hash_equals(aq_channel_connection_revision(), $mapping['connection_revision'])
            : ($frequency[$mapping['representative_id'] ?? ''] ?? 0) === 1 && in_array($mapping['representative_id'] ?? '', $ids, true);
        $mapping['effective_confirmed'] = !empty($mapping['confirmed']) && isset($inventory['types'][$stable]) && ($representatives[$mapping['representative_id'] ?? ''] ?? 0) === 1 && $sourceValid && $inventory['types'][$stable]['external_id'] === ($mapping['representative_id'] ?? '') && !empty($mapping['representative_id']) && !empty($mapping['calendar_name']) && !empty($mapping['rate_id']);
    } unset($mapping);
    return $result;
}
function aq_channel_diagnose(array $input, bool $offers = true, bool $includePrices = true) {
    if (!current_user_can('manage_options')) return new WP_Error('aq_channel_access', 'Acces interzis.');
    $stay = aq_channel_stay($input); if (is_wp_error($stay)) return $stay;
    $report = ['at' => gmdate('c'), 'revision' => aq_channel_revision(), 'connection_revision' => aq_channel_connection_revision(), 'stay' => $stay, 'read_only' => true, 'calendar' => null, 'offers' => [], 'calendar_status' => 'pending', 'offers_status' => $offers ? 'pending' : 'not_requested'];
    $calendar = aq_channel_request('get_calendar', ['checkin' => $stay['checkin'], 'checkout' => $stay['checkout']]);
    if (!is_wp_error($calendar)) {
        $calendar = aq_channel_calendar($calendar, $stay, $includePrices);
        if (is_wp_error($calendar)) aq_channel_log('get_calendar', $calendar->get_error_code(), 0, 'validation');
    }
    if (is_wp_error($calendar)) { $report['calendar_status'] = $calendar->get_error_code(); $report['calendar_error'] = aq_channel_error_summary($calendar->get_error_code()); $detail = $calendar->get_error_data(); if (is_array($detail) && !empty($detail['provider_detail'])) $report['calendar_detail'] = $detail['provider_detail']; }
    else { $report['calendar_status'] = 'success'; $report['calendar'] = $calendar; }
    if ($offers) {
        $data = aq_channel_request('get_avail', ['checkin' => $stay['checkin'], 'checkout' => $stay['checkout'], 'adulti' => (string) $stay['adults'], 'varste_copii' => implode(',', $stay['ages'])]);
        if (!is_wp_error($data)) {
            $data = aq_channel_offers($data);
            if (is_wp_error($data)) aq_channel_log('get_avail', $data->get_error_code(), 0, 'validation');
        }
        if (is_wp_error($data)) { $report['offers_status'] = $data->get_error_code(); $report['offers_error'] = aq_channel_error_summary($data->get_error_code()); $detail = $data->get_error_data(); if (is_array($detail) && !empty($detail['provider_detail'])) $report['offers_detail'] = $detail['provider_detail']; } else { $report['offers_status'] = 'success'; $report['offers'] = $data; }
    }
    $keys = aq_channel_keys();
    if (!is_wp_error($keys)) array_walk_recursive($report, static function (&$value) use ($keys): void { if (is_string($value)) foreach (array_filter($keys, 'is_string') as $secret) if ($secret !== '') $value = str_replace($secret, '[REDACTED]', $value); });
    // Store only the whitelist above: never raw responses, submitted credentials or provider error messages.
    update_option('aq_channel_report', $report, false);
    return $report;
}
