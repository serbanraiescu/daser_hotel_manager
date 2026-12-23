<?php
defined('ABSPATH') || exit;
function aq_catalog_room_input(WP_Post $post, array $request) {
    if (($request['aq_catalog_present'] ?? '') !== '1') return null; // Existing integrations preserve their current selections.
    $selected = aq_catalog_uid_list($request['aq_catalog_selected'] ?? []);
    $excluded = aq_catalog_uid_list($request['aq_catalog_excluded'] ?? []);
    if (is_wp_error($selected)) return $selected;
    if (is_wp_error($excluded)) return $excluded;
    $retained = aq_catalog_uid_list($request['aq_catalog_inherited_selected'] ?? []);
    if (is_wp_error($retained)) return $retained;
    $selected = array_values(array_unique(array_merge($selected, array_diff($retained, $excluded))));
    $previous = array_merge((array) get_post_meta($post->ID, '_aq_catalog_selected', true), (array) get_post_meta($post->ID, '_aq_catalog_excluded', true));
    $known = aq_catalog_records();
    $inherited = array_keys(aq_catalog_room_items($post->ID, true));
    foreach (array_merge($selected, $excluded) as $uid) if ((!$known[$uid]['room_selectable'] || !$known[$uid]['active']) && !in_array($uid, array_merge($previous, $inherited), true)) return new WP_Error('aq_catalog_selection', 'Elementul nu mai poate fi adăugat camerelor noi.');
    if (array_intersect($selected, $excluded)) return new WP_Error('aq_catalog_selection', 'Un element nu poate fi simultan suplimentar și exclus.');
    return ['selected' => $selected, 'excluded' => $excluded];
}
function aq_catalog_room_selector(WP_Post $post, array $request = []): void {
    $physical = $post->post_type === 'aq_physical_room';
    $selected = is_array($request['aq_catalog_selected'] ?? null) ? $request['aq_catalog_selected'] : (array) get_post_meta($post->ID, '_aq_catalog_selected', true);
    $excluded = is_array($request['aq_catalog_excluded'] ?? null) ? $request['aq_catalog_excluded'] : (array) get_post_meta($post->ID, '_aq_catalog_excluded', true);
    $all = aq_catalog_records();
    $inherited = [];
    if ($physical) {
        $parent = (int) get_post_meta($post->ID, '_aq_type_id', true);
        if ($parent) $inherited = array_keys(aq_catalog_room_items($parent, true));
    } else foreach ($all as $uid => $item) if ($item['all_rooms'] && $item['room_selectable']) $inherited[] = $uid;
    $items = array_filter($all, static fn($item, $uid) => $item['room_selectable'] || in_array($uid, array_merge($selected, $excluded, $inherited), true), ARRAY_FILTER_USE_BOTH);
    echo '<input type="hidden" name="aq_catalog_present" value="1"><p class="aq-editor-help">' . ($physical ? 'Dotările categoriei sunt moștenite automat. Bifează excepțiile și selectează separat elementele proprii acestei camere. După schimbarea categoriei, salvează pentru a actualiza lista moștenită.' : 'Selectează elemente reutilizabile. Elementele aplicate tuturor categoriilor pot fi excluse explicit aici.') . '</p><label class="aq-info-field"><span>Caută în catalog</span><input type="search" class="aq-room-catalog-search" placeholder="Denumire, subcategorie"></label><div class="aq-room-catalog">';
    if (!$items) echo '<p>Catalogul este gol. Adaugă mai întâi elementele confirmate în Informații hotel.</p>';
    foreach ($items as $uid => $item) {
        $base = in_array($uid, $inherited, true);
        $retained = in_array($uid, $selected, true) || in_array($uid, $excluded, true);
        if (!$item['active'] && !$base && !$retained) continue;
        echo '<div class="aq-room-catalog-row" data-catalog-search="' . esc_attr(remove_accents(mb_strtolower($item['name'] . ' ' . $item['subcategory']))) . '"><div class="aq-item-name">' . aq_icon_svg($item['icon']) . '<span><strong>' . esc_html($item['name']) . '</strong><small>' . esc_html(aq_catalog_categories()[$item['category']] . ($base ? ' · moștenit' : '') . (!$item['active'] ? ' · inactiv' : '')) . '</small></span></div>';
        if ($base) {
            echo '<label><input type="checkbox" name="aq_catalog_excluded[]" value="' . esc_attr($uid) . '" ' . checked(in_array($uid, $excluded, true), true, false) . '> Exclude din ' . ($physical ? 'această cameră' : 'această categorie') . '</label>';
            // Preserve explicit pre-migration choices without creating conflicting controls.
            if (in_array($uid, $selected, true) && !in_array($uid, $excluded, true)) echo '<input type="hidden" name="aq_catalog_inherited_selected[]" value="' . esc_attr($uid) . '">';
        } else {
            echo '<label><input type="checkbox" name="aq_catalog_selected[]" value="' . esc_attr($uid) . '" ' . checked(in_array($uid, $selected, true), true, false) . '> Include</label>';
            if (in_array($uid, $excluded, true)) echo '<label><input type="checkbox" name="aq_catalog_excluded[]" value="' . esc_attr($uid) . '" checked> Excludere păstrată</label>';
        }
        echo '</div>';
    }
    echo '</div><p><a class="button" href="' . esc_url(aq_info_url('facilities')) . '">Deschide catalogul hotelului</a></p>';
}
add_filter('get_edit_post_link', static function ($url, $id) {
    $post = get_post($id);
    if (!$post || !in_array($post->post_type, ['aq_equipment', 'aq_service'], true) || get_option('aq_catalog_version') !== '1') return $url;
    foreach (aq_catalog_records() as $item) if ((int) get_post_meta($item['post_id'], '_aqc_source_id', true) === (int) $id) return aq_info_url(aq_info_item_tab($item['category']), $item['uid']);
    return $url;
}, 20, 2);
add_action('admin_menu', static function (): void {
    if (get_option('aq_catalog_version') !== '1') return;
    remove_submenu_page('aquarius-hotel', 'edit.php?post_type=aq_equipment');
    remove_submenu_page('aquarius-hotel', 'edit.php?post_type=aq_service');
}, 99);
function aq_catalog_public_hotel(): array {
    $general = array_intersect_key((array) get_option('aq_general', []), array_flip(['name', 'phone', 'email', 'address', 'locality', 'region', 'country', 'postal_code', 'facebook', 'instagram', 'tiktok', 'youtube']));
    $catalog = aq_catalog_export(); $icons = [];
    foreach ($catalog as $item) if ($item['icon'] && !isset($icons[$item['icon']])) $icons[$item['icon']] = aq_icon_svg($item['icon']);
    return ['schema_version' => 1, 'general' => $general, 'sections' => array_filter((array) get_option('aq_hotel_info', []), static fn($section) => is_array($section) && !empty($section['active'])), 'catalog' => $catalog, 'icons' => $icons];
}
add_action('rest_api_init', static function (): void {
    register_rest_route('aquarius/v1', '/hotel-info', ['methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => 'aq_catalog_public_hotel']);
});
add_filter('aq_room_amenity_schema', static fn($current, $id) => get_option('aq_catalog_version') === '1' ? aq_catalog_amenity_schema((int) $id) : $current, 10, 2);
add_action('wp_head', static function (): void {
    if (get_option('aq_catalog_version') !== '1' || !is_singular(['aq_room_type', 'aq_physical_room'])) return;
    $post = get_queried_object();
    if (!$post instanceof WP_Post || $post->post_status !== 'publish') return;
    $schema = ['@context' => 'https://schema.org', '@type' => 'HotelRoom', '@id' => get_permalink($post) . '#room', 'name' => $post->post_title, 'url' => get_permalink($post), 'amenityFeature' => aq_catalog_amenity_schema($post->ID)];
    echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '</script>';
});
