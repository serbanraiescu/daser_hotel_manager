<?php
defined('ABSPATH') || exit;
require_once __DIR__ . '/catalog-icons.php';
require_once __DIR__ . '/hotel-info.php';
require_once __DIR__ . '/catalog-room.php';

function aq_catalog_categories(): array { return ['room' => 'Dotări camere', 'hotel' => 'Facilități hotel', 'services' => 'Servicii', 'spa' => 'SPA & Piscină', 'restaurant' => 'Restaurant', 'fitness' => 'Fitness', 'policies' => 'Politici']; }
function aq_catalog_modes(): array { return ['unconfirmed' => 'De confirmat', 'free' => 'Gratuit', 'paid' => 'Contra cost', 'on_request' => 'La cerere']; }
add_action('init', static function (): void {
    register_post_type('aq_catalog_item', ['public' => false, 'show_ui' => false, 'show_in_rest' => false, 'supports' => ['title', 'editor', 'page-attributes']]);
}, 15);
function aq_catalog_records(): array {
    $items = [];
    foreach (get_posts(['post_type' => 'aq_catalog_item', 'post_status' => ['publish', 'draft', 'private'], 'numberposts' => -1, 'orderby' => ['menu_order' => 'ASC', 'title' => 'ASC']]) as $post) {
        $data = get_post_meta($post->ID, '_aqc_data', true);
        if (!is_array($data) || empty($data['uid'])) continue;
        $items[$data['uid']] = $data + ['post_id' => $post->ID, 'name' => $post->post_title, 'slug' => $post->post_name, 'description' => $post->post_content, 'order' => $post->menu_order];
    }
    return $items;
}
function aq_catalog_validate_item(array $input, array $existing = []) {
    $data = [];
    foreach (['name', 'slug', 'subcategory', 'icon', 'mode', 'schedule', 'access', 'category'] as $key) {
        if (!is_scalar($input[$key] ?? '')) return new WP_Error('aq_catalog', 'Valoare invalidă: ' . $key);
        $data[$key] = in_array($key, ['schedule', 'access'], true) ? sanitize_textarea_field($input[$key] ?? '') : sanitize_text_field($input[$key] ?? '');
    }
    if ($data['name'] === '') return new WP_Error('aq_catalog', 'Completează denumirea elementului.');
    $data['slug'] = sanitize_title($data['slug'] ?: $data['name']);
    if (!$data['slug'] || !isset(aq_catalog_categories()[$data['category']]) || !isset(aq_catalog_modes()[$data['mode']])) return new WP_Error('aq_catalog', 'Alege categoria și regimul de acces.');
    if ($data['icon'] && !isset(aq_icon_library()[$data['icon']])) return new WP_Error('aq_catalog', 'Alege o iconiță din bibliotecă.');
    if (!is_string($input['description'] ?? '')) return new WP_Error('aq_catalog', 'Descriere invalidă.');
    $data['description'] = wp_kses_post($input['description'] ?? '');
    $order = $input['order'] ?? '0';
    if (!is_scalar($order) || !preg_match('/^\d{1,6}$/D', (string) $order)) return new WP_Error('aq_catalog', 'Ordinea trebuie să fie un număr întreg pozitiv sau zero.');
    $data['order'] = (int) $order;
    $data['active'] = !empty($input['active']);
    $data['all_rooms'] = !empty($input['all_rooms']);
    $data['room_selectable'] = !empty($input['room_selectable']);
    $data['uid'] = $existing['uid'] ?? 'aqc-' . wp_generate_uuid4();
    $data['kind'] = $input['kind'] ?? $existing['kind'] ?? ($data['category'] === 'services' ? 'service' : ($data['category'] === 'policies' ? 'policy' : 'facility'));
    if (!is_string($data['kind']) || !in_array($data['kind'], ['facility', 'service', 'policy'], true)) return new WP_Error('aq_catalog', 'Tip de element invalid.');
    foreach (aq_catalog_records() as $item) if ($item['uid'] !== $data['uid'] && $item['slug'] === $data['slug']) return new WP_Error('aq_catalog', 'Slugul este folosit de un alt element.');
    return $data;
}
function aq_catalog_store(array $data, int $id = 0) {
    $post = ['post_type' => 'aq_catalog_item', 'post_title' => $data['name'], 'post_name' => $data['slug'], 'post_content' => $data['description'], 'post_status' => 'publish', 'menu_order' => $data['order']];
    if ($id) $post['ID'] = $id;
    $result = wp_insert_post(wp_slash($post), true);
    if (is_wp_error($result)) return $result;
    $meta = array_diff_key($data, array_flip(['post_id', 'name', 'slug', 'description', 'order']));
    update_post_meta($result, '_aqc_data', wp_slash($meta));
    if (get_post_meta($result, '_aqc_data', true) !== $meta) return new WP_Error('aq_catalog_store', 'Elementul nu a putut fi salvat integral.');
    return $result;
}
function aq_catalog_uid_list($input, bool $preserveInactive = true) {
    if (!is_array($input) || count($input) > 500) return new WP_Error('aq_catalog_selection', 'Selecție de catalog invalidă.');
    $known = aq_catalog_records(); $result = [];
    foreach ($input as $uid) {
        if (!is_string($uid) || !isset($known[$uid])) return new WP_Error('aq_catalog_selection', 'Selecția conține un element indisponibil.');
        if (!$preserveInactive && !$known[$uid]['active']) return new WP_Error('aq_catalog_selection', 'Elementul selectat este inactiv.');
        $result[] = $uid;
    }
    return array_values(array_unique($result));
}
function aq_catalog_room_items(int $id, bool $includeInactive = false): array {
    $post = get_post($id);
    if (!$post || !aq_editor_type($post->post_type)) return [];
    $physical = $post->post_type === 'aq_physical_room';
    $category = $physical ? (int) get_post_meta($id, '_aq_type_id', true) : $id;
    $items = aq_catalog_records(); $ids = [];
    if ($category) {
        foreach ($items as $uid => $item) if ($item['all_rooms'] && $item['room_selectable']) $ids[] = $uid;
        $ids = array_merge($ids, (array) get_post_meta($category, '_aq_catalog_selected', true));
        $ids = array_diff($ids, (array) get_post_meta($category, '_aq_catalog_excluded', true));
    }
    if ($physical) {
        $ids = array_merge($ids, (array) get_post_meta($id, '_aq_catalog_selected', true));
        $ids = array_diff($ids, (array) get_post_meta($id, '_aq_catalog_excluded', true));
    }
    return array_filter($items, static fn($item, $uid) => in_array($uid, $ids, true) && ($includeInactive || $item['active']), ARRAY_FILTER_USE_BOTH);
}
function aq_catalog_public_item(array $item): array {
    return array_intersect_key($item, array_flip(['uid', 'name', 'slug', 'category', 'subcategory', 'icon', 'description', 'mode', 'schedule', 'access', 'order', 'active', 'kind']));
}
function aq_catalog_export(int $roomId = 0): array {
    $items = $roomId ? aq_catalog_room_items($roomId) : array_filter(aq_catalog_records(), static fn($item) => $item['active']);
    return array_values(array_map('aq_catalog_public_item', $items));
}
function aq_catalog_amenity_schema(int $id): array {
    return array_values(array_map(static fn($item) => ['@type' => 'LocationFeatureSpecification', 'name' => $item['name'], 'value' => true], array_filter(aq_catalog_room_items($id), static fn($item) => $item['kind'] === 'facility')));
}
function aq_catalog_room_html(int $id): string {
    $html = '';
    foreach (['facility' => 'Dotări cameră', 'service' => 'Servicii'] as $kind => $label) {
        $items = array_filter(aq_catalog_room_items($id), static fn($item) => $item['kind'] === $kind);
        if (!$items) continue;
        $html .= '<h2>' . esc_html($label) . '</h2><ul class="aq-catalog-features">';
        foreach ($items as $item) $html .= '<li>' . aq_icon_svg($item['icon']) . '<span>' . esc_html($item['name']) . ($item['mode'] !== 'unconfirmed' ? '<small>' . esc_html(aq_catalog_modes()[$item['mode']]) . '</small>' : '') . '</span></li>';
        $html .= '</ul>';
    }
    return $html;
}
add_action('wp_enqueue_scripts', static function (): void {
    if (is_singular(['aq_room_type', 'aq_physical_room'])) wp_enqueue_style('aq-catalog-features', plugins_url('catalog-public.css', __FILE__), [], filemtime(__DIR__ . '/catalog-public.css'));
});

function aq_catalog_migrate(bool $scanMissing = false) {
    if (!current_user_can('manage_options')) return new WP_Error('aq_catalog_access', 'Acces interzis.');
    if (!$scanMissing && get_option('aq_catalog_version') === '1') return true;
    global $wpdb;
    $lock = 'aqc_' . substr(hash('sha256', DB_NAME . $wpdb->prefix), 0, 40);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) return new WP_Error('aq_catalog_lock', 'Migrarea este deja în curs. Reîncarcă pagina.');
    $wpdb->query('START TRANSACTION');
    try {
        $items = aq_catalog_records(); $sourceMap = []; $nameMap = []; $newSources = [];
        foreach ($items as $uid => $item) {
            $source = get_post_meta($item['post_id'], '_aqc_source_id', true);
            if ($source) $sourceMap[(int) $source] = $uid;
            if ($item['kind'] === 'facility' && $item['active']) $nameMap[sanitize_title($item['name'])] = $uid;
        }
        foreach (get_posts(['post_type' => ['aq_equipment', 'aq_service'], 'post_status' => ['publish', 'draft', 'private', 'pending', 'future'], 'numberposts' => -1]) as $legacy) {
            if (isset($sourceMap[$legacy->ID])) continue;
            $meta = get_post_meta($legacy->ID); $uid = 'aqc-' . wp_generate_uuid4();
            $facility = $legacy->post_type === 'aq_equipment';
            $mode = $facility || !metadata_exists('post', $legacy->ID, '_aq_included') ? 'unconfirmed' : (get_post_meta($legacy->ID, '_aq_included', true) ? 'free' : 'paid');
            $data = ['uid' => $uid, 'name' => $legacy->post_title, 'slug' => sanitize_title($legacy->post_name ?: $legacy->post_title) . '-legacy-' . $legacy->ID, 'description' => $legacy->post_content, 'category' => $facility ? 'room' : 'services', 'subcategory' => '', 'icon' => aq_icon_legacy((string) get_post_meta($legacy->ID, '_aq_icon', true)), 'mode' => $mode, 'schedule' => '', 'access' => '', 'order' => (int) $legacy->menu_order, 'active' => $legacy->post_status === 'publish' && (bool) get_post_meta($legacy->ID, '_aq_enabled', true), 'all_rooms' => (bool) get_post_meta($legacy->ID, '_aq_all_rooms', true), 'room_selectable' => true, 'kind' => $facility ? 'facility' : 'service'];
            $new = aq_catalog_store($data);
            if (is_wp_error($new)) throw new RuntimeException('Catalog insert failed');
            update_post_meta($new, '_aqc_source_id', $legacy->ID);
            update_post_meta($new, '_aqc_legacy_snapshot', wp_slash(['post' => $legacy->to_array(), 'meta' => $meta]));
            if ((int) get_post_meta($new, '_aqc_source_id', true) !== $legacy->ID || get_post_meta($new, '_aqc_legacy_snapshot', true) !== ['post' => $legacy->to_array(), 'meta' => $meta]) throw new RuntimeException('Legacy snapshot failed');
            $sourceMap[$legacy->ID] = $uid; $items[$uid] = $data + ['post_id' => $new];
            $newSources[$legacy->ID] = $uid;
            if ($facility && $data['active']) $nameMap[sanitize_title($legacy->post_title)] ??= $uid;
        }
        foreach (get_posts(['post_type' => ['aq_room_type', 'aq_physical_room'], 'post_status' => ['publish', 'draft', 'private', 'pending', 'future'], 'numberposts' => -1]) as $room) {
            if (get_post_meta($room->ID, '_aq_catalog_migrated', true)) {
                if ($room->post_type === 'aq_room_type') {
                    $selected = (array) get_post_meta($room->ID, '_aq_catalog_selected', true);
                    foreach ($newSources as $source => $uid) if (in_array($room->ID, array_map('intval', explode(',', (string) get_post_meta($source, '_aq_type_ids', true))), true)) $selected[] = $uid;
                    $selected = array_values(array_unique($selected));
                    update_post_meta($room->ID, '_aq_catalog_selected', $selected);
                    if (get_post_meta($room->ID, '_aq_catalog_selected', true) !== $selected) throw new RuntimeException('Association update failed');
                }
                continue;
            }
            $textKey = $room->post_type === 'aq_room_type' ? 'amenities' : 'features';
            $original = (string) get_post_meta($room->ID, '_aq_' . $textKey, true);
            $selected = get_post_meta($room->ID, '_aq_catalog_selected', true);
            $excluded = get_post_meta($room->ID, '_aq_catalog_excluded', true);
            $selected = is_array($selected) ? $selected : [];
            $excluded = is_array($excluded) ? $excluded : [];
            foreach (preg_split('/\R/u', $original) ?: [] as $line) {
                $name = sanitize_text_field(trim($line)); if ($name === '') continue;
                $key = sanitize_title($name);
                if (!isset($nameMap[$key])) {
                    $uid = 'aqc-' . wp_generate_uuid4();
                    $data = ['uid' => $uid, 'name' => $name, 'slug' => ($key ?: 'element') . '-text-' . substr(hash('sha256', $name), 0, 8), 'description' => '', 'category' => 'room', 'subcategory' => $room->post_type === 'aq_physical_room' ? 'Particularități' : '', 'icon' => '', 'mode' => 'unconfirmed', 'schedule' => '', 'access' => '', 'order' => 0, 'active' => true, 'all_rooms' => false, 'room_selectable' => true, 'kind' => 'facility'];
                    $new = aq_catalog_store($data); if (is_wp_error($new)) throw new RuntimeException('Text migration failed');
                    $items[$uid] = $data + ['post_id' => $new]; $nameMap[$key] = $uid;
                }
                $selected[] = $nameMap[$key];
            }
            if ($room->post_type === 'aq_room_type') foreach ($sourceMap as $source => $uid) {
                $ids = array_map('intval', explode(',', (string) get_post_meta($source, '_aq_type_ids', true)));
                if (in_array($room->ID, $ids, true)) $selected[] = $uid;
            }
            update_post_meta($room->ID, '_aq_catalog_legacy_text', wp_slash(['key' => $textKey, 'value' => $original]));
            update_post_meta($room->ID, '_aq_catalog_selected', array_values(array_unique($selected)));
            update_post_meta($room->ID, '_aq_catalog_excluded', $excluded);
            update_post_meta($room->ID, '_aq_catalog_migrated', '1');
            if (get_post_meta($room->ID, '_aq_catalog_legacy_text', true) !== ['key' => $textKey, 'value' => $original] || get_post_meta($room->ID, '_aq_catalog_selected', true) !== array_values(array_unique($selected)) || get_post_meta($room->ID, '_aq_catalog_excluded', true) !== $excluded || get_post_meta($room->ID, '_aq_catalog_migrated', true) !== '1') throw new RuntimeException('Room migration failed');
        }
        if ($wpdb->last_error) throw new RuntimeException('Migration storage failed');
        update_option('aq_catalog_version', '1', false);
        if (get_option('aq_catalog_version') !== '1') throw new RuntimeException('Migration marker failed');
        $wpdb->query('COMMIT');
        return true;
    } catch (Throwable $error) {
        $wpdb->query('ROLLBACK'); wp_cache_flush();
        return new WP_Error('aq_catalog_migration', 'Migrarea nu a fost finalizată. Datele originale sunt păstrate; reîncarcă pagina pentru a reîncerca.');
    } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
}
add_action('admin_init', static function (): void {
    if (current_user_can('manage_options') && get_option('aq_catalog_version') !== '1') {
        $result = aq_catalog_migrate();
        if (is_wp_error($result)) add_action('admin_notices', static function () use ($result) { echo '<div class="notice notice-error"><p>' . esc_html($result->get_error_message()) . '</p></div>'; });
    }
});
