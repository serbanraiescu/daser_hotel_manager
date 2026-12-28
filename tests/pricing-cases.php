<?php
if (DB_NAME !== 'aquarius_laravel_test' || DB_USER !== 'aquarius_test' || $wpdb->prefix !== 'aq_editor_test_') throw new RuntimeException('Invalid pricing test fixture');
function aq_pricing_request(): array {
    $current = get_option('aq_pricing', []); $fields = [];
    foreach (aq_pricing_fields() as $key) $fields[$key] = is_bool($current[$key] ?? null) ? ($current[$key] ? '1' : '0') : aq_pricing_scalar($current[$key] ?? '');
    $fields['resort_tax_cents'] = isset($current['resort_tax_cents']) ? aq_pricing_decimal((int) $current['resort_tax_cents']) : '';
    $rates = []; foreach (aq_pricing_types() as $stable => $type) $rates[$stable] = ['amount' => $current['room_rates'][$stable]['amount'] ?? ''];
    return ['aq_pricing_revision' => aq_pricing_revision(), 'aq_pricing_present' => '1', 'aq_children_present' => '1', 'aq_rates_present' => '1', 'pricing' => $fields, 'rates' => $rates, 'children' => $current['children'] ?? []];
}
foreach (['0' => 0, '0.01' => 1, '12,30' => 1230, '12.3' => 1230, '999999999.99' => 99999999999] as $input => $cents) aeq(aq_pricing_cents((string) $input) === $cents, 'Exact decimal conversion: ' . $input);
aeq(aq_pricing_cents('') === null && aq_pricing_cents('0') === 0, 'Unset money is distinct from explicit zero');
foreach (['-1', '1e3', '1.234', '1,234.56', '1000000000', 'NaN', '001', [], true, 0.1] as $input) aeq(is_wp_error(aq_pricing_cents($input)), 'Invalid money input rejected');
aeq(aq_pricing_decimal(12345678901) === '123456789.01', 'Money formatting uses integer operations');
for ($i = 2; $i <= 6; $i++) {
    $id = wp_insert_post(['post_type' => 'aq_room_type', 'post_status' => 'draft', 'post_title' => 'TEST categorie ' . $i, 'menu_order' => $i]);
    update_post_meta($id, '_aq_stable_id', 'aq-room-0' . $i);
}
aeq(count(aq_pricing_types()) === 6, 'Price form reads the six immutable category IDs');
update_option('aq_pricing', []);
$empty = aq_pricing_validate(aq_pricing_request());
aeq(!is_wp_error($empty) && $empty['single_mode'] === null && $empty['deposit_mode'] === null && $empty['resort_tax_cents'] === null && $empty['room_rates']['aq-room-01']['amount'] === null, 'Empty configuration invents no rates, deposit, discount or tax');
aeq($empty['cot_inventory'] === null && $empty['cot_amount'] === null && $empty['cot_unit'] === null &&
    aq_pricing_cot_inventory($empty) === 2 && aq_pricing_cot_inventory(['cot_inventory' => '0']) === 0, 'Unconfigured cot inventory uses the hotel default, distinct from an explicit disable');
$original = ['price_source' => 'pms', 'private_extra' => ['legacy' => 'TEST retained'], 'rooms' => [['room_type_id' => 991, 'rate_id' => 'TEST-opaque-plan', 'price' => '765.43']], 'resort_tax_cents' => 205, 'resort_tax_mode' => 'person_night', 'resort_tax_children' => false, 'resort_tax_included' => true, 'single_mode' => 'discount', 'single_percent' => 20, 'single_amount' => '299.50', 'deposit_mode' => 'first_night', 'deposit_percent' => 30, 'deposit_amount' => '100.00', 'loyalty_percent' => 5, 'cot_inventory' => 2, 'adult_amount' => '50.00', 'adult_unit' => 'night', 'checkin_time' => '15:00', 'checkout_time' => '11:00', 'children' => [['min' => 0, 'max' => 4, 'amount' => '0.00', 'unit' => 'night', 'legacy_id' => 'TEST-child-source'], ['min' => 5, 'max' => 13, 'amount' => '150.00', 'unit' => 'night']]];
update_option('aq_pricing', $original);
$beforeCategory = aq_snapshot($category); $beforePhysical = aq_snapshot($room); $beforeGeneral = get_option('aq_general');
$request = aq_pricing_request();
aeq($request['pricing']['resort_tax_cents'] === '2.05', 'Imported tax cents display in lei without multiplying the amount');
$request['pricing']['starts_on'] = '2027-01-01'; $request['pricing']['ends_on'] = '2027-01-31'; $request['pricing']['resort_tax_cents'] = '2,37'; $request['rates']['aq-room-01']['amount'] = '350,29'; $request['pricing']['price_source'] = 'laravel';
$request['pricing']['cot_amount'] = '35,27'; $request['pricing']['cot_unit'] = 'night';
$blockBackup = static fn($new, $old) => $old; add_filter('pre_update_option_aq_pricing_editor_original', $blockBackup, 10, 2);
aeq(is_wp_error(aq_pricing_save($request)) && get_option('aq_pricing') === $original && get_option('aq_pricing_editor_original', null) === null, 'Failure to retain original snapshot prevents any price changes');
remove_filter('pre_update_option_aq_pricing_editor_original', $blockBackup, 10);
aeq(aq_pricing_save($request) === true, 'Complete pricing form saves');
$saved = get_option('aq_pricing');
aeq($saved['resort_tax_cents'] === 237 && $saved['room_rates']['aq-room-01']['amount'] === '350.29' && $saved['room_rates']['aq-room-01']['currency'] === 'RON', 'Prices and resort tax persist exactly in their documented units');
aeq($saved['cot_inventory'] === 2 && $saved['cot_amount'] === '35.27' && $saved['cot_unit'] === 'night', 'The cot tariff round-trips exactly while keeping the existing inventory');
aeq($saved['price_source'] === 'pms' && $saved['rooms'] === $original['rooms'] && $saved['private_extra'] === $original['private_extra'], 'Opaque legacy fields and PMS source are preserved and cannot be changed through the form');
aeq($saved['children'][0]['legacy_id'] === 'TEST-child-source' && $saved['single_amount'] === '299.50' && $saved['deposit_amount'] === '100.00', 'Child metadata and inactive mode values are preserved');
aeq(get_option('aq_pricing_editor_original')['pricing'] === $original, 'Original imported pricing receives an exact private snapshot');
aeq(aq_snapshot($category) === $beforeCategory && aq_snapshot($room) === $beforePhysical && get_option('aq_general') === $beforeGeneral, 'Price save does not alter rooms, galleries or general details');
$request = aq_pricing_request(); $request['pricing']['deposit_mode'] = 'fixed'; $request['pricing']['deposit_amount'] = '0'; $request['pricing']['single_mode'] = 'fixed_price'; $request['pricing']['single_amount'] = '0';
aeq(aq_pricing_save($request) === true && get_option('aq_pricing')['deposit_amount'] === '0.00' && get_option('aq_pricing')['single_amount'] === '0.00', 'Explicit zero fixed amounts save correctly');
$olderPriceForm = aq_pricing_request();
unset($olderPriceForm['pricing']['cot_amount'], $olderPriceForm['pricing']['cot_unit']);
aeq(aq_pricing_save($olderPriceForm) === true && get_option('aq_pricing')['cot_amount'] === '35.27' &&
    get_option('aq_pricing')['cot_unit'] === 'night', 'Older pricing forms preserve both cot tariff settings');
$partialCotForm = aq_pricing_request();
unset($partialCotForm['pricing']['cot_unit']);
aeq(is_wp_error(aq_pricing_save($partialCotForm)) && get_option('aq_pricing')['cot_unit'] === 'night', 'An incomplete cot tariff pair is rejected without erasing its unit');
$cotForm = aq_pricing_request();
$cotForm['pricing']['cot_amount'] = '0';
$cotForm['pricing']['cot_unit'] = '';
aeq(is_wp_error(aq_pricing_save($cotForm)) && get_option('aq_pricing')['cot_amount'] === '35.27', 'Even a zero cot tariff requires its configured unit');
$cotForm['pricing']['cot_unit'] = 'stay'; $cotForm['pricing']['cot_inventory'] = '0';
aeq(aq_pricing_save($cotForm) === true && get_option('aq_pricing')['cot_amount'] === '0.00' &&
    get_option('aq_pricing')['cot_unit'] === 'stay' && aq_pricing_cot_inventory(get_option('aq_pricing')) === 0,
    'Cots can be disabled independently from an explicitly free tariff');
$cotForm = aq_pricing_request();
$cotForm['pricing']['cot_amount'] = ''; $cotForm['pricing']['cot_unit'] = ''; $cotForm['pricing']['cot_inventory'] = '';
aeq(aq_pricing_save($cotForm) === true && get_option('aq_pricing')['cot_amount'] === null &&
    get_option('aq_pricing')['cot_unit'] === null && aq_pricing_cot_inventory(get_option('aq_pricing')) === 2,
    'Removing an indicative tariff and restoring the default inventory persists missing values as null');
aeq(get_option('aq_pricing_editor_original')['pricing'] === $original, 'Later edits never overwrite the initial snapshot');
$withOrphan = get_option('aq_pricing'); $withOrphan['room_rates']['legacy-extra-category'] = ['amount' => '91.23', 'currency' => 'EUR', 'source' => 'TEST unmapped']; $withOrphan['room_rates']['aq-room-01']['legacy_id'] = 'TEST old-rate'; update_option('aq_pricing', $withOrphan);
aeq(aq_pricing_save(aq_pricing_request()) === true && get_option('aq_pricing')['room_rates']['legacy-extra-category'] === $withOrphan['room_rates']['legacy-extra-category'] && get_option('aq_pricing')['room_rates']['aq-room-01']['legacy_id'] === 'TEST old-rate', 'Unmapped rate entries and per-category metadata are preserved');
$invalidCases = [
    ['single_percent', '101'], ['deposit_percent', '-1'], ['loyalty_percent', '2.5'], ['cot_inventory', '21'], ['cot_amount', '1.001'], ['cot_unit', 'person'], ['checkin_time', '24:00'], ['checkout_time', '12:61'], ['single_mode', 'unknown'], ['resort_tax_children', 'yes'], ['ends_on', '2026-12-31'], ['starts_on', '2027-02-30'], ['deposit_amount', '1.001'], ['adult_amount', 1.5],
];
foreach ($invalidCases as [$field, $value]) {
    $request = aq_pricing_request(); $request['pricing'][$field] = $value; $before = get_option('aq_pricing');
    aeq(is_wp_error(aq_pricing_save($request)) && get_option('aq_pricing') === $before, 'Invalid field cannot partially save: ' . $field);
}
$request = aq_pricing_request(); $request['pricing']['deposit_amount'] = '';
aeq(is_wp_error(aq_pricing_save($request)), 'Selected fixed deposit requires an amount');
$request = aq_pricing_request(); $request['pricing']['single_amount'] = '';
aeq(is_wp_error(aq_pricing_save($request)), 'Selected fixed single price requires an amount');
$request = aq_pricing_request(); $request['children'][1]['min'] = 4;
aeq(is_wp_error(aq_pricing_save($request)), 'Inclusive age boundaries cannot overlap');
foreach ([['min' => 14, 'max' => 13], ['min' => 14, 'max' => 18], ['min' => '', 'max' => 16]] as $change) {
    $request = aq_pricing_request(); $request['children'][1] = array_replace($request['children'][1], $change);
    aeq(is_wp_error(aq_pricing_save($request)), 'Invalid age interval rejected');
}
$request = aq_pricing_request(); $request['children'] = array_fill(0, 21, ['min' => 0, 'max' => 1, 'amount' => '0', 'unit' => 'night']);
aeq(is_wp_error(aq_pricing_save($request)), 'More than 20 child rules rejected');
$request = aq_pricing_request(); $request['rates']['forged'] = ['amount' => '100'];
aeq(is_wp_error(aq_pricing_save($request)), 'Forged category rejected');
$request = aq_pricing_request(); unset($request['rates']['aq-room-06']);
aeq(is_wp_error(aq_pricing_save($request)), 'Missing category cannot silently erase its price');
$request = aq_pricing_request(); $request['pricing']['starts_on'] = ''; $request['pricing']['ends_on'] = '';
aeq(is_wp_error(aq_pricing_save($request)), 'Configured room prices require a validity period');
$request = aq_pricing_request(); unset($request['aq_children_present']);
aeq(is_wp_error(aq_pricing_save($request)), 'Incomplete form cannot clear child rules');
$admin = get_current_user_id(); wp_set_current_user($author);
aeq(is_wp_error(aq_pricing_save(aq_pricing_request())), 'Authors cannot change hotel prices');
wp_set_current_user(0); aeq(is_wp_error(aq_pricing_save([])), 'Anonymous price save rejected'); wp_set_current_user($admin);
$stale = aq_pricing_request(); $latest = get_option('aq_pricing'); $latest['loyalty_percent'] = 9; update_option('aq_pricing', $latest);
aeq(is_wp_error(aq_pricing_save($stale)) && get_option('aq_pricing')['loyalty_percent'] === 9, 'Stale form cannot overwrite another administrator');
$block = static fn($new, $old) => $old; add_filter('pre_update_option_aq_pricing', $block, 10, 2);
$request = aq_pricing_request(); $request['pricing']['loyalty_percent'] = '7'; $before = get_option('aq_pricing');
aeq(is_wp_error(aq_pricing_save($request)) && get_option('aq_pricing') === $before, 'Failed option storage rolls back the transaction');
remove_filter('pre_update_option_aq_pricing', $block, 10);
$request = aq_pricing_request(); unset($request['children']);
aeq(aq_pricing_save($request) === true && get_option('aq_pricing')['children'] === [], 'Deliberately removing every child interval is saved');
$request = aq_pricing_request(); $request['children'] = [0 => ['min' => 0, 'max' => 4, 'amount' => '0', 'unit' => 'night'], 2 => ['min' => 5, 'max' => 13, 'amount' => '125,55', 'unit' => 'stay']];
aeq(aq_pricing_save($request) === true && get_option('aq_pricing')['children'][1]['amount'] === '125.55' && get_option('aq_pricing')['children'][1]['unit'] === 'stay', 'New child rules save with gaps in form indexes and exact comma amounts');
$recovery = aq_pricing_recover(['aq_pricing_nonce' => 'DO-NOT-STORE', 'pricing' => ['deposit_amount' => ['invalid'], 'checkin_time' => '<script>unsafe</script>15:00'], 'children' => [['min' => ['bad'], 'amount' => '12,30', 'unit' => '<script>x</script>night']], 'rates' => ['forged' => ['amount' => '2']]]);
aeq(!isset($recovery['aq_pricing_nonce'], $recovery['pricing']['deposit_amount'], $recovery['rates']['forged']) && $recovery['children'][0]['min'] === '', 'Validation recovery is sanitized and excludes nonce and malformed values');
$_GET = ['page' => 'aquarius-pricing']; ob_start(); aq_pricing_page(); $pricingHtml = ob_get_clean();
aeq(substr_count($pricingHtml, 'data-pricing-tab=') === 5 && str_contains($pricingHtml, 'name="aq_pricing_nonce"') && str_contains($pricingHtml, 'name="pricing[resort_tax_cents]"'), 'Five editable tabs with protected centralized form');
aeq(str_contains($pricingHtml, 'Pătuț bebeluș') && str_contains($pricingHtml, 'name="pricing[cot_amount]"') &&
    str_contains($pricingHtml, 'name="pricing[cot_unit]"'), 'Baby cot inventory, price and unit are exposed together in the pricing form');
aeq(!str_contains($pricingHtml, '<pre>') && !str_contains($pricingHtml, 'TEST-opaque-plan') && !str_contains($pricingHtml, 'TEST retained'), 'Page displays editable fields without dumping private legacy configuration');
$pagenow = 'admin.php'; $plugin_page = 'aquarius-pricing'; $typenow = ''; $parent_file = '';
$hook = get_plugin_page_hook($plugin_page, $pagenow);
aeq($hook && has_action($hook, 'aq_pricing_page') !== false && user_can_access_admin_page(), 'Existing WordPress pricing menu still resolves');
unset($plugin_page); $pagenow = 'index.php';
