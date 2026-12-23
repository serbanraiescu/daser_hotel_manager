<?php
// Runs only inside the guarded catalog fixture, after migration and the core editor cases.
if (DB_NAME !== 'aquarius_laravel_test' || DB_USER !== 'aquarius_test' || $wpdb->prefix !== 'aq_editor_test_') throw new RuntimeException('Invalid seed fixture');
$manifest = aq_catalog_seed_manifest();
aeq(!is_wp_error($manifest) && count($manifest['items']) === 41, 'Documented Aquarius facility manifest loads');
foreach ($manifest['items'] as $entry) {
    aeq(!is_wp_error(aq_catalog_validate_item($entry)), 'Facility definition validates: ' . $entry['key']);
    if ($entry['key'] !== 'wifi' && $entry['key'] !== 'minibar') aeq($entry['mode'] === 'unconfirmed' && !$entry['all_rooms'], 'Facility seed invents no rates or room assignment: ' . $entry['key']);
}
$parking = aq_catalog_validate_item(['name' => 'Parcare auto', 'slug' => 'test-owner-parking', 'category' => 'hotel', 'mode' => 'on_request', 'icon' => '', 'description' => 'TEST text editat de proprietar', 'schedule' => 'TEST program propriu', 'order' => 999, 'room_selectable' => true]);
$parkingId = aq_catalog_store($parking); $parkingUid = $parking['uid'];
$minibar = aq_catalog_validate_item(['name' => 'Minibar', 'slug' => 'test-owner-minibar', 'category' => 'services', 'kind' => 'service', 'mode' => 'paid', 'icon' => 'lucide-refrigerator', 'description' => 'TEST minibar existent', 'order' => 1000, 'active' => true, 'all_rooms' => true, 'room_selectable' => true]);
$minibarId = aq_catalog_store($minibar); $minibarUid = $minibar['uid'];
$beforeParking = aq_snapshot($parkingId); $beforeWifi = aq_snapshot(aq_catalog_records()[$wifiUid]['post_id']); $beforeMinibar = aq_snapshot($minibarId);
$beforeGeneral = get_option('aq_general'); $beforeSections = get_option('aq_hotel_info'); $beforePricing = get_option('aq_pricing');
$beforeCategorySelected = get_post_meta($category, '_aq_catalog_selected', true); $beforeRoomExcluded = get_post_meta($room, '_aq_catalog_excluded', true); $beforeGallery = get_post_meta($category, '_aq_gallery', true);
$beforeSeedCount = count(aq_catalog_records());
$admin = get_current_user_id(); wp_set_current_user(0);
aeq(is_wp_error(aq_catalog_seed()) && count(aq_catalog_records()) === $beforeSeedCount, 'Anonymous caller cannot seed catalog');
wp_set_current_user($admin);
$blockSeed = static fn($value, $object, $key) => $key === '_aqc_data' ? false : $value;
add_filter('update_post_metadata', $blockSeed, 10, 3);
aeq(is_wp_error(aq_catalog_seed()) && count(aq_catalog_records()) === $beforeSeedCount && get_option('aq_facilities_seed_state', null) === null, 'Failed facility seed rolls back all records and completion marker');
remove_filter('update_post_metadata', $blockSeed, 10);
$report = aq_catalog_seed();
aeq(!is_wp_error($report) && count($report['map']) === 41 && $report['reused'] === 3 && $report['added'] === 38, 'Facility seed retries and reuses existing records without duplicates');
aeq($report['map']['wifi'] === $wifiUid && $report['map']['parcare'] === $parkingUid && $report['map']['minibar'] === $minibarUid, 'Aliases and legacy source preserve original catalog UUIDs, including renamed Wi-Fi');
aeq(aq_snapshot($parkingId) === $beforeParking && aq_snapshot(aq_catalog_records()[$wifiUid]['post_id']) === $beforeWifi && aq_snapshot($minibarId) === $beforeMinibar, 'Owner text, activation, regime, slug, order and all metadata remain byte-for-byte unchanged');
aeq(get_option('aq_general') === $beforeGeneral && get_option('aq_hotel_info') === $beforeSections && get_option('aq_pricing') === $beforePricing, 'Seeding does not change general details, sections or pricing');
aeq(get_post_meta($category, '_aq_catalog_selected', true) === $beforeCategorySelected && get_post_meta($room, '_aq_catalog_excluded', true) === $beforeRoomExcluded && get_post_meta($category, '_aq_gallery', true) === $beforeGallery, 'Seeding preserves category selections, physical exceptions and galleries');
$afterSeed = aq_catalog_records();
foreach (['piscina-interioara', 'piscina-exterioara', 'sauna-uscata', 'sauna-cu-sare', 'sauna-umeda', 'sauna-infrarosu', 'sala-fitness', 'terenuri-sport', 'restaurant-abistro'] as $key) {
    $item = $afterSeed[$report['map'][$key]];
    aeq($item['active'] && $item['mode'] === 'unconfirmed' && !$item['all_rooms'], 'Owner-confirmed facility active without a price promise: ' . $key);
}
$outside = $afterSeed[$report['map']['piscina-exterioara']];
aeq(str_contains($outside['schedule'], 'Doar în sezonul de vară') && str_contains($outside['description'], 'doar în sezonul de vară'), 'Outdoor pool summer-only restriction survives storage');
foreach (['smart-tv', 'mic-dejun', 'conferinte-abistro', 'gantere', 'bicicleta-eliptica'] as $key) aeq(!$afterSeed[$report['map'][$key]]['active'], 'Historical detail stays inactive: ' . $key);
aeq(!isset(aq_catalog_room_items($category)[$report['map']['piscina-interioara']]), 'Facility seed does not silently assign SPA access to every room');
$public = wp_json_encode(aq_catalog_public_hotel());
aeq(!str_contains($public, 'historical_review') && !str_contains($public, '_aqc_seed') && !str_contains($public, 'project:'), 'Private provenance is excluded from public exports');
$poolUid = $report['map']['piscina-interioara']; $item = $afterSeed[$poolUid]; $item['name'] = 'TEST bazin redenumit'; $item['slug'] = 'test-owner-pool'; $item['active'] = false;
aq_catalog_store($item, $item['post_id']); $beforeRepeat = aq_snapshot($item['post_id']);
aeq(aq_catalog_seed() === $report && count(aq_catalog_records()) === $beforeSeedCount + 38 && aq_snapshot($item['post_id']) === $beforeRepeat, 'Repeated admin access is idempotent and preserves later owner edits');
// Even after loss of the completion option, immutable provenance keys prevent renamed records duplicating.
delete_option('aq_facilities_seed_state');
$retry = aq_catalog_seed();
aeq(!is_wp_error($retry) && $retry['added'] === 0 && $retry['reused'] === 41 && $retry['map']['piscina-interioara'] === $poolUid && aq_snapshot($item['post_id']) === $beforeRepeat, 'Recovery scan preserves renamed/disabled records without duplicates');
aeq(has_action('admin_init', 'aq_catalog_seed_admin') === 20, 'Automatic facility completion runs after the existing migration');
