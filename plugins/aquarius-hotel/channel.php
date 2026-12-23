<?php
defined('ABSPATH') || exit;
function aq_channel_tabs(): array { return ['connection' => 'Conexiune', 'categories' => 'Categorii', 'physical' => 'Camere fizice', 'check' => 'Verificare']; }
function aq_channel_url(string $tab = 'connection'): string { return add_query_arg(['page' => 'aq-channel', 'tab' => $tab], admin_url('admin.php')); }
function aq_channel_defaults(): array {
    $data = json_decode((string) file_get_contents(__DIR__ . '/data/channel-mapping.json'), true); $map = [];
    foreach ($data['rooms'] ?? [] as $row) $map[(string) $row['number']] = $row;
    return $map;
}
function aq_channel_inventory() {
    $types = aq_pricing_types(); if (is_wp_error($types)) return $types;
    $byId = []; foreach ($types as $stable => $type) $byId[$type['id']] = $stable;
    $units = []; $numbers = [];
    foreach (get_posts(['post_type' => 'aq_physical_room', 'post_status' => ['publish', 'draft', 'pending', 'private', 'future'], 'numberposts' => -1]) as $post) {
        $number = (string) get_post_meta($post->ID, '_aq_number', true); if ($number === '') continue;
        if (isset($numbers[$number])) return new WP_Error('aq_channel_inventory', 'Există numere de cameră duplicate. Corectează inventarul înainte de asociere.');
        $numbers[$number] = true; $parent = (string) get_post_meta($post->ID, '_aq_type_id', true);
        $units[$post->ID] = ['id' => $post->ID, 'number' => $number, 'type' => $byId[(int) $parent] ?? '', 'parent_id' => $parent, 'external_id' => (string) get_post_meta($post->ID, '_aq_external_id', true), 'status' => $post->post_status];
    }
    uasort($units, static fn($a, $b) => strnatcmp($a['number'], $b['number']));
    foreach ($types as $stable => &$type) $type['external_id'] = (string) get_post_meta($type['id'], '_aq_external_id', true); unset($type);
    return ['types' => $types, 'units' => $units];
}
function aq_channel_connection_revision(): string { return hash('sha256', wp_json_encode([get_option('aq_channel_connection', []), get_option('aq_channel_credentials', [])])); }
function aq_channel_mapping_revision(): string { return hash('sha256', wp_json_encode([get_option('aq_channel_mappings', []), aq_channel_inventory()])); }
function aq_channel_revision(): string { return hash('sha256', aq_channel_connection_revision() . aq_channel_mapping_revision()); }
// Observations are configuration choices only, never cached availability for booking.
function aq_channel_discovery(): array {
    $report = get_option('aq_channel_report', []);
    $empty = ['offers' => [], 'names' => [], 'revision' => '', 'at' => '', 'stay' => []];
    if (!is_array($report) || ($report['offers_status'] ?? '') !== 'success' || ($report['calendar_status'] ?? '') !== 'success') return $empty;
    $connection = $report['connection_revision'] ?? null;
    if (is_string($connection) ? !hash_equals(aq_channel_connection_revision(), $connection) : !hash_equals(aq_channel_revision(), (string) ($report['revision'] ?? ''))) return $empty;
    $offers = []; $ambiguous = [];
    foreach (is_array($report['offers'] ?? null) ? $report['offers'] : [] as $offer) {
        if (!is_array($offer) || is_wp_error(aq_channel_id($offer['id'] ?? null, false)) || is_wp_error(aq_channel_id($offer['rate_id'] ?? null, false)) || !is_string($offer['name'] ?? null) || !is_string($offer['rate_name'] ?? null)) continue;
        $key = $offer['id'] . ':' . $offer['rate_id'];
        $choice = array_intersect_key($offer, array_flip(['id', 'rate_id', 'name', 'rate_name']));
        if (isset($offers[$key]) && $offers[$key] !== $choice) $ambiguous[$key] = true;
        $offers[$key] = $choice;
    }
    foreach ($ambiguous as $key => $_) unset($offers[$key]);
    $names = array_values(array_filter($report['calendar']['names'] ?? [], 'is_string'));
    return ['offers' => $offers, 'names' => $names, 'revision' => hash('sha256', wp_json_encode([$report['at'] ?? '', $connection, $offers, $names])), 'at' => $report['at'] ?? '', 'stay' => $report['stay'] ?? []];
}
function aq_channel_crypto_key(): string { return hash_hkdf('sha256', wp_salt('auth') . '|' . wp_salt('secure_auth'), 32, 'aquarius:5stardesk:v1:' . get_current_blog_id()); }
function aq_channel_encrypt(array $keys) {
    if (!function_exists('openssl_encrypt') || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) return new WP_Error('aq_channel_crypto', 'Serverul necesită OpenSSL AES-GCM pentru păstrarea cheilor în administrare.');
    $iv = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt(wp_json_encode($keys), 'aes-256-gcm', aq_channel_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'aquarius:5stardesk:v1', 16);
    if ($cipher === false) return new WP_Error('aq_channel_crypto', 'Cheile nu au putut fi păstrate în siguranță.');
    return ['v' => 1, 'iv' => base64_encode($iv), 'tag' => base64_encode($tag), 'data' => base64_encode($cipher)];
}
function aq_channel_keys() {
    if (defined('DASER_AQUARIUS_5STAR_T') && defined('DASER_AQUARIUS_5STAR_T1')) return ['t' => DASER_AQUARIUS_5STAR_T, 't1' => DASER_AQUARIUS_5STAR_T1];
    $keys = ['t' => '', 't1' => '']; $stored = get_option('aq_channel_credentials', []);
    if ($stored) {
        if (!is_array($stored) || ($stored['v'] ?? 0) !== 1 || !function_exists('openssl_decrypt')) return new WP_Error('aq_channel_keys', 'Cheile salvate nu pot fi citite. Reintrodu-le în administrare.');
        foreach (['iv', 'tag', 'data'] as $field) if (!is_string($stored[$field] ?? null) || strlen($stored[$field]) > 32768) return new WP_Error('aq_channel_keys', 'Cheile salvate necesită reconfigurare.');
        $iv = base64_decode($stored['iv'], true); $tag = base64_decode($stored['tag'], true); $cipher = base64_decode($stored['data'], true);
        if ($iv === false || strlen($iv) !== 12 || $tag === false || strlen($tag) !== 16 || $cipher === false) return new WP_Error('aq_channel_keys', 'Cheile salvate necesită reconfigurare.');
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', aq_channel_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'aquarius:5stardesk:v1');
        $data = $plain === false ? null : json_decode($plain, true);
        if (!is_array($data) || !is_string($data['t'] ?? null) || !is_string($data['t1'] ?? null)) return new WP_Error('aq_channel_keys', 'Cheile salvate necesită reconfigurare.');
        $keys = $data;
    }
    foreach (['t' => 'DASER_AQUARIUS_5STAR_T', 't1' => 'DASER_AQUARIUS_5STAR_T1'] as $key => $constant) if (defined($constant)) $keys[$key] = constant($constant);
    return $keys;
}
function aq_channel_id($value, bool $optional = true) {
    if ($optional && ($value === '' || $value === null)) return '';
    if (!is_string($value) || !preg_match('/^[0-9]{1,20}$/D', $value)) return new WP_Error('aq_channel_id', 'ID-urile 5starDesk trebuie să fie șiruri de maximum 20 de cifre.');
    return $value;
}
function aq_channel_transaction(string $kind, string $revision, callable $work) {
    global $wpdb;
    $lock = 'aqchannel_' . substr(hash('sha256', DB_NAME . $wpdb->prefix), 0, 36);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) return new WP_Error('aq_channel_busy', 'O altă salvare este în curs. Încearcă din nou.');
    $wpdb->query('START TRANSACTION');
    try {
        foreach (['alloptions', 'notoptions', 'aq_channel_connection', 'aq_channel_credentials', 'aq_channel_mappings', 'aq_channel_report'] as $key) wp_cache_delete($key, 'options');
        if ($kind === 'mapping') {
            $inventory = aq_channel_inventory();
            if (!is_wp_error($inventory)) foreach (array_merge(array_column($inventory['types'], 'id'), array_keys($inventory['units'])) as $id) clean_post_cache($id);
        }
        $current = $kind === 'connection' ? aq_channel_connection_revision() : aq_channel_mapping_revision();
        if (!hash_equals($current, $revision)) throw new RuntimeException('Conflict');
        $result = $work();
        if (is_wp_error($result) || $wpdb->last_error) throw new RuntimeException('Storage failed');
        $wpdb->query('COMMIT');
        return true;
    } catch (Throwable $e) {
        $wpdb->query('ROLLBACK'); wp_cache_flush();
        return new WP_Error($e->getMessage() === 'Conflict' ? 'aq_channel_conflict' : 'aq_channel_save', $e->getMessage() === 'Conflict' ? 'Configurația a fost modificată între timp. Reîncarcă pagina înainte de salvare.' : 'Modificările nu au fost salvate. Datele anterioare sunt păstrate.');
    } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
}
function aq_channel_save_connection(array $request) {
    if (!current_user_can('manage_options')) return new WP_Error('aq_channel_access', 'Acces interzis.');
    if (!is_string($request['revision'] ?? null) || !hash_equals(aq_channel_connection_revision(), $request['revision'])) return new WP_Error('aq_channel_conflict', 'Conexiunea a fost modificată între timp. Reîncarcă pagina.');
    if (($request['connection_present'] ?? '') !== '1' || !in_array($request['read_enabled'] ?? '', ['0', '1'], true)) return new WP_Error('aq_channel_form', 'Formular de conexiune incomplet.');
    $inputs = ['t' => $request['t'] ?? '', 't1' => $request['t1'] ?? ''];
    foreach ($inputs as $value) if (!is_string($value) || strlen($value) > 2048 || preg_match('/[\x00-\x1F\x7F]/', $value)) return new WP_Error('aq_channel_keys', 'Cheile introduse au un format invalid.');
    $new = null;
    if ($inputs['t'] !== '' || $inputs['t1'] !== '') {
        $keys = aq_channel_keys();
        if (is_wp_error($keys)) {
            $keys = ['t' => '', 't1' => ''];
            foreach (['t' => 'DASER_AQUARIUS_5STAR_T', 't1' => 'DASER_AQUARIUS_5STAR_T1'] as $key => $constant) if (defined($constant)) $keys[$key] = constant($constant);
        }
        foreach (['t' => 'DASER_AQUARIUS_5STAR_T', 't1' => 'DASER_AQUARIUS_5STAR_T1'] as $key => $constant) {
            if ($inputs[$key] !== '' && defined($constant)) return new WP_Error('aq_channel_keys', 'Cheile configurate pe server nu se înlocuiesc din această pagină.');
            if ($inputs[$key] !== '') $keys[$key] = $inputs[$key];
        }
        if (!is_string($keys['t']) || !is_string($keys['t1']) || !$keys['t'] || !$keys['t1']) return new WP_Error('aq_channel_keys', 'Completează ambele chei pentru prima configurare.');
        $new = aq_channel_encrypt($keys); if (is_wp_error($new)) return $new;
    }
    if ($request['read_enabled'] === '1') {
        $keys = $new ? $keys : aq_channel_keys();
        if (is_wp_error($keys) || !is_string($keys['t'] ?? null) || !is_string($keys['t1'] ?? null) || !$keys['t'] || !$keys['t1']) return new WP_Error('aq_channel_keys', 'Configurează cheile înainte de activarea verificărilor.');
    }
    $settings = array_replace((array) get_option('aq_channel_connection', []), ['read_enabled' => $request['read_enabled'] === '1']);
    return aq_channel_transaction('connection', $request['revision'], static function () use ($new, $settings) {
        if ($new) { update_option('aq_channel_credentials', $new, false); if (get_option('aq_channel_credentials') !== $new) return new WP_Error('aq_storage', 'Storage'); }
        update_option('aq_channel_connection', $settings, false);
        return get_option('aq_channel_connection') === $settings ? true : new WP_Error('aq_storage', 'Storage');
    });
}
function aq_channel_mapping_input(array $request) {
    if (!current_user_can('manage_options')) return new WP_Error('aq_channel_access', 'Acces interzis.');
    if (!is_string($request['revision'] ?? null) || !hash_equals(aq_channel_mapping_revision(), $request['revision'])) return new WP_Error('aq_channel_conflict', 'Asocierile au fost modificate între timp. Reîncarcă pagina.');
    if (($request['mapping_present'] ?? '') !== '1' || ($request['confirm_mapping'] ?? '') !== '1') return new WP_Error('aq_channel_confirm', 'Verifică și confirmă explicit asocierile înainte de salvare.');
    $inventory = aq_channel_inventory(); if (is_wp_error($inventory)) return $inventory;
    $units = $request['units'] ?? null; $types = $request['types'] ?? null;
    if (!is_array($units) || !is_array($types) || count($units) !== count($inventory['units']) || array_diff(array_keys($units), array_keys($inventory['units'])) || count($types) !== count($inventory['types']) || array_diff(array_keys($types), array_keys($inventory['types']))) return new WP_Error('aq_channel_form', 'Inventarul formularului este incomplet sau necunoscut.');
    $scope = $request['mapping_scope'] ?? 'legacy';
    if (!is_string($scope) || !in_array($scope, ['legacy', 'categories', 'physical'], true)) return new WP_Error('aq_channel_form', 'Formular de asocieri invalid.');
    $changes = []; $ids = []; $categoryIds = [];
    $physicalFrequency = array_count_values(array_filter(array_column($inventory['units'], 'external_id'), static fn($id) => $id !== ''));
    foreach ($inventory['units'] as $id => $unit) {
        if ($scope === 'categories') {
            if ($unit['external_id'] !== '' && ($physicalFrequency[$unit['external_id']] ?? 0) === 1) $categoryIds[$unit['type']][] = $unit['external_id'];
            continue; // Category selection must never apply physical proposals or parent changes.
        }
        $row = $units[$id];
        if (!is_array($row) || !array_key_exists('external_id', $row) || !is_string($row['type'] ?? null) || ($row['type'] !== '' && !isset($inventory['types'][$row['type']]))) return new WP_Error('aq_channel_type', 'Alege o categorie Aquarius validă și păstrează câmpul de ID pentru fiecare cameră.');
        if ($unit['status'] === 'publish' && $row['type'] === '') return new WP_Error('aq_channel_type', 'O cameră publicată trebuie să rămână asociată unei categorii.');
        $external = aq_channel_id($row['external_id'] ?? null); if (is_wp_error($external)) return $external;
        if ($external !== '' && isset($ids[$external])) return new WP_Error('aq_channel_duplicate', 'Același ID fizic 5starDesk nu poate fi atribuit la două camere locale.');
        if ($external !== '') { $ids[$external] = true; $categoryIds[$row['type']][] = $external; }
        $parent = $row['type'] !== '' ? (string) $inventory['types'][$row['type']]['id'] : ($unit['type'] === '' ? $unit['parent_id'] : '');
        $changes[$id] = ['_aq_type_id' => $parent, '_aq_external_id' => $external];
    }
    $mapped = (array) get_option('aq_channel_mappings', []); $representatives = []; $names = []; $discovery = aq_channel_discovery();
    foreach ($inventory['types'] as $stable => $type) {
        $row = $types[$stable]; if (!is_array($row)) return new WP_Error('aq_channel_form', 'Asociere de categorie invalidă.');
        foreach (['representative_id', 'rate_id', 'calendar_name'] as $field) if (!array_key_exists($field, $row)) return new WP_Error('aq_channel_form', 'Asociere de categorie incompletă.');
        $previous = is_array($mapped[$stable] ?? null) ? $mapped[$stable] : [];
        $selection = $row['offer_selection'] ?? '';
        if (!is_string($selection)) return new WP_Error('aq_channel_offer', 'Alege o ofertă validă din lista 5starDesk.');
        $observed = [];
        if ($selection !== '') {
            if (!is_string($request['discovery_revision'] ?? null) || $discovery['revision'] === '' || !hash_equals($discovery['revision'], $request['discovery_revision']) || !isset($discovery['offers'][$selection])) return new WP_Error('aq_channel_offer', 'Lista ofertelor s-a schimbat sau conexiunea nu mai corespunde. Reîncarcă pagina și repetă citirea din 5starDesk.');
            $observed = $discovery['offers'][$selection];
            $row['representative_id'] = $observed['id']; $row['rate_id'] = $observed['rate_id'];
        }
        $representative = aq_channel_id($row['representative_id'] ?? null); $rate = aq_channel_id($row['rate_id'] ?? null);
        if (is_wp_error($representative)) return $representative; if (is_wp_error($rate)) return $rate;
        $name = $row['calendar_name'] ?? '';
        if (!is_string($name) || strlen($name) > 512) return new WP_Error('aq_channel_name', 'Nume de calendar invalid.');
        $name = sanitize_text_field($name); $confirmed = !empty($row['confirmed']);
        $keepObserved = ($previous['association_kind'] ?? '') === 'offer' && ($previous['representative_id'] ?? '') === $representative && ($previous['rate_id'] ?? '') === $rate;
        $kind = $observed || $keepObserved ? 'offer' : 'physical';
        $connectionRevision = $observed ? aq_channel_connection_revision() : ($keepObserved ? ($previous['connection_revision'] ?? '') : '');
        if ($observed && !in_array($name, $discovery['names'], true)) return new WP_Error('aq_channel_name', 'Alege numele exact din calendarul citit, fără a-l deduce din numărul camerei.');
        if (!$observed && $keepObserved && $name !== ($previous['calendar_name'] ?? '') && (!is_string($request['discovery_revision'] ?? null) || $discovery['revision'] === '' || !hash_equals($discovery['revision'], $request['discovery_revision']) || !in_array($name, $discovery['names'], true))) return new WP_Error('aq_channel_name', 'Pentru schimbarea numelui de calendar, folosește o listă citită pentru conexiunea curentă.');
        if ($confirmed && ($representative === '' || $rate === '' || $name === '' || ($kind === 'physical' && !in_array($representative, $categoryIds[$stable] ?? [], true)) || ($kind === 'offer' && !hash_equals(aq_channel_connection_revision(), $connectionRevision)))) return new WP_Error('aq_channel_mapping', 'Pentru confirmare, selectează oferta și numele din calendar. O asociere manuală veche necesită un reprezentant fizic din categoria respectivă; după schimbarea conexiunii repetă citirea ofertelor.');
        if ($confirmed && (isset($representatives[$representative]) || isset($names[$name]))) return new WP_Error('aq_channel_duplicate', 'Categoriile confirmate trebuie să aibă reprezentanți și nume de calendar distincte.');
        if ($confirmed) { $representatives[$representative] = true; $names[$name] = true; }
        $mapped[$stable] = array_replace(is_array($mapped[$stable] ?? null) ? $mapped[$stable] : [], ['representative_id' => $representative, 'rate_id' => $rate, 'calendar_name' => $name, 'confirmed' => $confirmed, 'association_kind' => $kind, 'connection_revision' => $connectionRevision, 'offer_name' => $observed['name'] ?? ($keepObserved ? ($previous['offer_name'] ?? '') : ''), 'rate_name' => $observed['rate_name'] ?? ($keepObserved ? ($previous['rate_name'] ?? '') : '')]);
        $changes[$type['id']] = ['_aq_external_id' => $representative];
    }
    return ['changes' => $changes, 'mappings' => $mapped];
}
function aq_channel_save_mapping(array $request) {
    $data = aq_channel_mapping_input($request); if (is_wp_error($data)) return $data;
    $result = aq_channel_transaction('mapping', $request['revision'], static function () use ($request) {
        $data = aq_channel_mapping_input($request); if (is_wp_error($data)) return $data;
        if (get_option('aq_channel_mapping_original', null) === null) {
            $before = ['mappings' => get_option('aq_channel_mappings', []), 'meta' => []];
            foreach ($data['changes'] as $id => $fields) foreach ($fields as $key => $value) $before['meta'][$id][$key] = ['exists' => metadata_exists('post', $id, $key), 'value' => get_post_meta($id, $key, true)];
            update_option('aq_channel_mapping_original', $before, false); if (get_option('aq_channel_mapping_original') !== $before) return new WP_Error('aq_storage', 'Storage');
        }
        foreach ($data['changes'] as $id => $fields) foreach ($fields as $key => $value) {
            if (get_post_meta($id, $key, true) !== $value) update_post_meta($id, $key, wp_slash($value));
            if (get_post_meta($id, $key, true) !== $value) return new WP_Error('aq_storage', 'Storage');
        }
        update_option('aq_channel_mappings', $data['mappings'], false);
        return get_option('aq_channel_mappings') === $data['mappings'] ? true : new WP_Error('aq_storage', 'Storage');
    });
    if ($result === true) aq_cache_invalidate();
    return $result;
}
add_action('admin_menu', static function (): void { add_submenu_page('aquarius-hotel', 'Channel manager', 'Channel manager', 'manage_options', 'aq-channel', 'aq_channel_page'); }, 20);
require_once __DIR__ . '/channel-client.php';
require_once __DIR__ . '/channel-view.php';
