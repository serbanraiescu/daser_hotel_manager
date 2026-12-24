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
    $empty = ['names' => [], 'revision' => ''];
    if (!is_array($report) || ($report['calendar_status'] ?? '') !== 'success') return $empty;
    $connection = $report['connection_revision'] ?? null;
    if (is_string($connection) ? !hash_equals(aq_channel_connection_revision(), $connection) : !hash_equals(aq_channel_revision(), (string) ($report['revision'] ?? ''))) return $empty;
    $calendarNames = $report['calendar']['names'] ?? [];
    $names = is_array($calendarNames) ? array_values(array_unique(array_filter($calendarNames, static fn($name) => is_string($name) && $name !== ''))) : [];
    return ['names' => $names, 'revision' => hash('sha256', wp_json_encode([$report['at'] ?? '', $connection, $names]))];
}
function aq_channel_normalize_category_name(string $name): string {
    $name = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
    return mb_strtolower(remove_accents(trim($name)), 'UTF-8');
}
function aq_channel_saved_calendar_name(array $row): string {
    $name = $row['booking_calendar_name'] ?? $row['calendar_name'] ?? '';
    return is_string($name) ? $name : '';
}
function aq_channel_saved_category_connection_matches(array $row, string $revision): bool {
    $savedRevision = array_key_exists('booking_calendar_name', $row)
        ? ($row['booking_connection_revision'] ?? '')
        : (($row['association_kind'] ?? '') === 'offer' ? ($row['connection_revision'] ?? '') : $revision);
    return is_string($savedRevision) && hash_equals($revision, $savedRevision);
}
function aq_channel_booking_categories(?array $inventory = null): array {
    if ($inventory === null) {
        $inventory = aq_channel_inventory();
        if (is_wp_error($inventory)) return [];
    }

    $mappings = (array) get_option('aq_channel_mappings', []);
    $connection = aq_channel_connection_revision();
    $categories = [];
    $names = [];
    foreach ($inventory['types'] as $stable => $type) {
        $row = $mappings[$stable] ?? [];
        if (!is_array($row) || !aq_channel_saved_category_connection_matches($row, $connection)) continue;
        $name = aq_channel_saved_calendar_name($row);
        $normalized = aq_channel_normalize_category_name($name);
        if ($normalized === '') continue;
        $categories[$stable] = ['calendar_name' => $name, 'offer_ids' => []];
        $names[$normalized][] = $stable;
    }
    foreach ($names as $matches) {
        if (count($matches) > 1) foreach ($matches as $stable) unset($categories[$stable]);
    }

    $owners = [];
    $physical = [];
    foreach ($inventory['units'] as $unit) {
        $id = $unit['external_id'];
        if (is_wp_error(aq_channel_id($id, false))) continue;
        $physical[$id][] = $unit['type'];
        $owners[$id][$unit['type']] = true;
    }
    foreach (aq_channel_effective_mappings() as $stable => $legacy) {
        if (empty($legacy['effective_confirmed']) || !isset($categories[$stable])) continue;
        if (aq_channel_normalize_category_name($legacy['calendar_name']) !== aq_channel_normalize_category_name($categories[$stable]['calendar_name'])) continue;
        $id = $legacy['representative_id'];
        if (is_wp_error(aq_channel_id($id, false))) continue;
        $owners[$id][$stable] = true;
    }
    foreach ($owners as $id => $matches) {
        if (count($matches) !== 1 || count($physical[$id] ?? []) > 1) continue;
        $stable = array_key_first($matches);
        if (isset($categories[$stable])) $categories[$stable]['offer_ids'][] = (string) $id;
    }
    return $categories;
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
function aq_channel_category_input(array $request, array $types) {
    $selections = $request['types'] ?? null;
    if (!is_array($selections) || count($selections) !== count($types) || array_diff_key($selections, $types)) {
        return new WP_Error('aq_channel_form', 'Lista de categorii este incompletă. Reîncarcă pagina înainte de salvare.');
    }

    $discovery = aq_channel_discovery();
    $revision = $request['discovery_revision'] ?? '';
    $currentList = is_string($revision) && $discovery['revision'] !== '' && hash_equals($discovery['revision'], $revision);
    $connection = aq_channel_connection_revision();
    $mapped = (array) get_option('aq_channel_mappings', []);
    $names = [];
    foreach ($types as $stable => $type) {
        $selection = $selections[$stable];
        $name = is_array($selection) ? $selection['calendar_name'] ?? null : null;
        if (!is_string($name) || strlen($name) > 512 || sanitize_text_field($name) !== $name) {
            return new WP_Error('aq_channel_name', 'Alege un nume valid din calendarul 5starDesk.');
        }
        $old = is_array($mapped[$stable] ?? null) ? $mapped[$stable] : [];
        $previousName = aq_channel_saved_calendar_name($old);
        $sameConnection = aq_channel_saved_category_connection_matches($old, $connection);
        if ($name !== '') {
            $normalized = aq_channel_normalize_category_name($name);
            if ($normalized === '' || isset($names[$normalized])) {
                return new WP_Error('aq_channel_duplicate', 'Alege o categorie 5starDesk diferită pentru fiecare categorie WordPress.');
            }
            $names[$normalized] = true;
            if ($name !== $previousName || !$sameConnection) {
                if (!$currentList || !in_array($name, $discovery['names'], true)) {
                    return new WP_Error('aq_channel_name', 'Citește din nou categoriile 5starDesk și alege numele din lista actuală.');
                }
            }
        }

        if ($name === '' && $previousName === '') continue;
        $mapped[$stable] = array_replace($old, [
            'booking_calendar_name' => $name,
            'booking_connection_revision' => $connection,
        ]);
    }
    return ['changes' => [], 'mappings' => $mapped];
}
function aq_channel_mapping_input(array $request) {
    if (!current_user_can('manage_options')) return new WP_Error('aq_channel_access', 'Acces interzis.');
    if (!is_string($request['revision'] ?? null) || !hash_equals(aq_channel_mapping_revision(), $request['revision'])) return new WP_Error('aq_channel_conflict', 'Asocierile au fost modificate între timp. Reîncarcă pagina.');
    $scope = $request['mapping_scope'] ?? null;
    if (!in_array($scope, ['categories', 'physical'], true)) return new WP_Error('aq_channel_form', 'Formular de asocieri invalid.');
    if (($request['mapping_present'] ?? '') !== '1') return new WP_Error('aq_channel_form', 'Formular de asocieri incomplet.');
    $inventory = aq_channel_inventory(); if (is_wp_error($inventory)) return $inventory;
    if ($scope === 'categories') return aq_channel_category_input($request, $inventory['types']);
    if (($request['confirm_mapping'] ?? '') !== '1') return new WP_Error('aq_channel_confirm', 'Verifică și confirmă asocierile camerelor fizice înainte de salvare.');
    $units = $request['units'] ?? null;
    if (!is_array($units) || count($units) !== count($inventory['units']) || array_diff_key($units, $inventory['units'])) return new WP_Error('aq_channel_form', 'Lista camerelor fizice este incompletă sau necunoscută.');
    $changes = []; $ids = [];
    foreach ($inventory['units'] as $id => $unit) {
        $row = $units[$id];
        if (!is_array($row) || !array_key_exists('external_id', $row) || !is_string($row['type'] ?? null) || ($row['type'] !== '' && !isset($inventory['types'][$row['type']]))) return new WP_Error('aq_channel_type', 'Alege o categorie Aquarius validă și păstrează câmpul de ID pentru fiecare cameră.');
        if ($unit['status'] === 'publish' && $row['type'] === '') return new WP_Error('aq_channel_type', 'O cameră publicată trebuie să rămână asociată unei categorii.');
        $external = aq_channel_id($row['external_id'] ?? null); if (is_wp_error($external)) return $external;
        if ($external !== '' && isset($ids[$external])) return new WP_Error('aq_channel_duplicate', 'Același ID fizic 5starDesk nu poate fi atribuit la două camere locale.');
        if ($external !== '') $ids[$external] = true;
        $parent = $row['type'] !== '' ? (string) $inventory['types'][$row['type']]['id'] : ($unit['type'] === '' ? $unit['parent_id'] : '');
        $changes[$id] = ['_aq_type_id' => $parent, '_aq_external_id' => $external];
    }
    return ['changes' => $changes, 'mappings' => (array) get_option('aq_channel_mappings', [])];
}
function aq_channel_save_mapping(array $request) {
    $data = aq_channel_mapping_input($request); if (is_wp_error($data)) return $data;
    $result = aq_channel_transaction('mapping', $request['revision'], static function () use ($request) {
        $data = aq_channel_mapping_input($request); if (is_wp_error($data)) return $data;
        if (get_option('aq_channel_mapping_original', null) === null) {
            $before = ['mappings' => get_option('aq_channel_mappings', []), 'meta' => []];
            $inventory = aq_channel_inventory();
            if (is_wp_error($inventory)) return $inventory;
            $fieldsByPost = [];
            foreach ($inventory['types'] as $type) $fieldsByPost[$type['id']] = ['_aq_external_id'];
            foreach ($inventory['units'] as $unit) $fieldsByPost[$unit['id']] = ['_aq_type_id', '_aq_external_id'];
            foreach ($fieldsByPost as $id => $fields) {
                foreach ($fields as $key) $before['meta'][$id][$key] = ['exists' => metadata_exists('post', $id, $key), 'value' => get_post_meta($id, $key, true)];
            }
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
