<?php
defined('ABSPATH') || exit;
function aq_pricing_scalar($value): string { return is_string($value) || is_int($value) ? (string) $value : ''; }
function aq_pricing_input(string $name, string $label, $value, string $type = 'text', string $extra = ''): void {
    echo '<label class="aq-info-field"><span>' . esc_html($label) . '</span><input type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr(aq_pricing_scalar($value)) . '" ' . $extra . '></label>';
}
function aq_pricing_select(string $name, string $label, $value, array $choices): void {
    $current = is_bool($value) ? ($value ? '1' : '0') : aq_pricing_scalar($value);
    echo '<label class="aq-info-field"><span>' . esc_html($label) . '</span><select name="' . esc_attr($name) . '"><option value="">Neconfigurat</option>';
    if ($current !== '' && !array_key_exists($current, $choices)) echo '<option value="' . esc_attr($current) . '" selected>Valoare importată — alege o opțiune validă</option>';
    foreach ($choices as $key => $text) echo '<option value="' . esc_attr($key) . '" ' . selected($current, (string) $key, false) . '>' . esc_html($text) . '</option>';
    echo '</select></label>';
}
function aq_pricing_money_input(string $name, string $label, $value): void {
    aq_pricing_input($name, $label, $value, 'text', 'inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,2})?" placeholder="Neconfigurat"');
}
function aq_pricing_child_row($index, array $row): void {
    echo '<div class="aq-child-rule"><div class="aq-child-fields">';
    aq_pricing_input('children[' . $index . '][min]', 'De la (ani)', $row['min'] ?? '', 'number', 'min="0" max="17" step="1" required');
    aq_pricing_input('children[' . $index . '][max]', 'Până la (ani)', $row['max'] ?? '', 'number', 'min="0" max="17" step="1" required');
    aq_pricing_money_input('children[' . $index . '][amount]', 'Lei / copil', $row['amount'] ?? '');
    aq_pricing_select('children[' . $index . '][unit]', 'Se aplică', $row['unit'] ?? '', ['night' => 'Pe noapte', 'stay' => 'O dată pe sejur']);
    echo '</div><button type="button" class="button-link aq-remove-child" aria-label="Elimină intervalul de vârstă">Elimină intervalul</button></div>';
}
function aq_pricing_render(): void {
    if (!current_user_can('manage_options')) wp_die('Acces interzis.', '', ['response' => 403]);
    $current = get_option('aq_pricing', []); $data = is_array($current) ? $current : [];
    $types = aq_pricing_types();
    if (is_wp_error($types)) { echo '<div class="wrap"><h1>Prețuri și reguli</h1><div class="notice notice-error"><p>' . esc_html($types->get_error_message()) . '</p></div></div>'; return; }
    $error = get_transient('aq_pricing_error_' . get_current_user_id()); delete_transient('aq_pricing_error_' . get_current_user_id());
    $recovery = is_array($error['input'] ?? null) ? $error['input'] : [];
    $values = [];
    foreach (aq_pricing_fields() as $key) $values[$key] = $data[$key] ?? '';
    $tax = $data['resort_tax_cents'] ?? null;
    if (is_int($tax) && $tax >= 0 && $tax <= 99999999999) $values['resort_tax_cents'] = aq_pricing_decimal($tax);
    elseif (is_string($tax) && preg_match('/^[0-9]{1,11}$/D', $tax)) $values['resort_tax_cents'] = aq_pricing_decimal((int) $tax);
    else $values['resort_tax_cents'] = '';
    if (is_array($recovery['pricing'] ?? null)) $values = array_replace($values, $recovery['pricing']);
    $children = is_array($recovery['children'] ?? null) ? $recovery['children'] : (is_array($data['children'] ?? null) ? array_values($data['children']) : []);
    $tab = is_string($_GET['tab'] ?? null) && isset(aq_pricing_tabs()[$_GET['tab']]) ? $_GET['tab'] : 'rates';
    echo '<div class="wrap aq-info aq-pricing"><header class="aq-info-heading"><div><p>Aquarius Hotel</p><h1>Prețuri și reguli</h1><p>Configurează tarifele și condițiile hotelului, cu o singură salvare.</p></div><button type="submit" form="aq-pricing-form" class="button button-primary">Salvează prețurile și regulile</button></header>';
    echo '<p class="aq-info-help">Sumele se introduc în lei. Gol = neconfigurat; 0 = gratuit. Configurația se salvează în WordPress. Rezervarea online, tarifele 5starDesk și plățile nu se activează prin această pagină.</p>';
    if (is_array($error)) echo '<div class="notice notice-error" role="alert"><p>' . esc_html($error['message'] ?? 'Verifică datele formularului.') . '</p></div>';
    if (isset($_GET['saved'])) echo '<div class="notice notice-success"><p>Prețurile și regulile au fost salvate.</p></div>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="aq-pricing-form">';
    wp_nonce_field('aq_pricing_save', 'aq_pricing_nonce');
    echo '<input type="hidden" name="action" value="aq_pricing_save"><input type="hidden" name="aq_pricing_revision" value="' . esc_attr(aq_pricing_revision()) . '"><input type="hidden" name="aq_pricing_present" value="1"><input type="hidden" name="aq_children_present" value="1"><input type="hidden" name="aq_rates_present" value="1"><input type="hidden" name="active_tab" value="' . esc_attr($tab) . '"><div class="aq-info-layout"><nav class="aq-info-tabs" role="tablist" aria-label="Prețuri și reguli" aria-orientation="vertical">';
    foreach (aq_pricing_tabs() as $key => $label) echo '<button type="button" role="tab" id="aq-pricing-tab-' . $key . '" aria-controls="aq-pricing-panel-' . $key . '" aria-selected="' . ($key === $tab ? 'true' : 'false') . '" tabindex="' . ($key === $tab ? '0' : '-1') . '" data-pricing-tab="' . $key . '">' . esc_html($label) . '</button>';
    echo '</nav><div class="aq-info-panels">';
    foreach (aq_pricing_tabs() as $key => $label) {
        echo '<section role="tabpanel" id="aq-pricing-panel-' . $key . '" aria-labelledby="aq-pricing-tab-' . $key . '"' . ($tab !== $key ? ' hidden' : '') . '><h2>' . esc_html($label) . '</h2>';
        if ($key === 'rates') {
            echo '<p class="aq-info-help">Tarife standard în lei / cameră / noapte. Perioada este inclusivă și se aplică tarifelor din tabel. Capacitățile și fotografiile se editează la categoria camerei.</p><div class="aq-info-fields">';
            aq_pricing_input('pricing[starts_on]', 'Valabil de la', $values['starts_on'], 'date');
            aq_pricing_input('pricing[ends_on]', 'Valabil până la, inclusiv', $values['ends_on'], 'date');
            echo '</div><div class="aq-info-table-wrap"><table class="widefat striped aq-pricing-rates"><caption class="screen-reader-text">Tarifele categoriilor de camere</caption><thead><tr><th scope="col">Categorie</th><th scope="col">Camere fizice</th><th scope="col">Lei / cameră / noapte</th></tr></thead><tbody>';
            foreach ($types as $stable => $type) {
                $amount = $recovery['rates'][$stable]['amount'] ?? $data['room_rates'][$stable]['amount'] ?? '';
                echo '<tr><th scope="row"><strong>' . esc_html($type['name']) . '</strong><small>' . esc_html($stable) . '</small></th><td>' . esc_html(implode(', ', $type['numbers']) ?: 'Nicio cameră asociată') . '</td><td>';
                aq_pricing_money_input('rates[' . $stable . '][amount]', 'Tarif ' . $type['name'], $amount); echo '</td></tr>';
            }
            if (!$types) echo '<tr><td colspan="3">Adaugă mai întâi categoriile cu ID-urile Aquarius confirmate.</td></tr>';
            echo '</tbody></table></div>';
        } elseif ($key === 'occupancy') {
            echo '<h3>Reguli pentru copii</h3><p class="aq-info-help">Vârste împlinite la check-in, cu limite incluse. Maximum 20 de intervale, fără suprapuneri. Nu se presupune un tarif pentru vârstele neconfigurate.</p><div id="aq-child-rules" data-next-index="' . esc_attr($children ? max(array_map('intval', array_keys($children))) + 1 : 0) . '">';
            foreach ($children as $index => $row) if (is_array($row)) aq_pricing_child_row($index, $row);
            echo '</div><button type="button" class="button" id="aq-add-child">Adaugă interval de vârstă</button><template id="aq-child-template">'; aq_pricing_child_row('__INDEX__', []); echo '</template><hr><h3>Adult suplimentar</h3><div class="aq-info-fields">';
            aq_pricing_money_input('pricing[adult_amount]', 'Lei / adult suplimentar', $values['adult_amount']);
            aq_pricing_select('pricing[adult_unit]', 'Se aplică', $values['adult_unit'], ['night' => 'Pe noapte', 'stay' => 'O dată pe sejur']); echo '</div>';
        } elseif ($key === 'payment') {
            echo '<h3>Ocupare single</h3><p class="aq-info-help">Un adult fără copii. Reducerea procentuală se raportează la tariful standard.</p>';
            aq_pricing_select('pricing[single_mode]', 'Calcul single', $values['single_mode'], ['discount' => 'Reducere procentuală', 'fixed_price' => 'Preț fix / noapte']);
            echo '<div data-pricing-condition="single_mode" data-value="discount">'; aq_pricing_input('pricing[single_percent]', 'Reducere single (%)', $values['single_percent'], 'number', 'min="0" max="100" step="1"'); echo '</div>';
            echo '<div data-pricing-condition="single_mode" data-value="fixed_price">'; aq_pricing_money_input('pricing[single_amount]', 'Preț single (lei / noapte)', $values['single_amount']); echo '</div><hr><h3>Avans</h3>';
            aq_pricing_select('pricing[deposit_mode]', 'Mod de calcul avans', $values['deposit_mode'], ['first_night' => 'Prima noapte', 'percent' => 'Procent din total', 'fixed' => 'Sumă fixă / cameră', 'none' => 'Fără avans']);
            echo '<div data-pricing-condition="deposit_mode" data-value="percent">'; aq_pricing_input('pricing[deposit_percent]', 'Avans (%)', $values['deposit_percent'], 'number', 'min="0" max="100" step="1"'); echo '</div>';
            echo '<div data-pricing-condition="deposit_mode" data-value="fixed">'; aq_pricing_money_input('pricing[deposit_amount]', 'Avans fix (lei / cameră)', $values['deposit_amount']); echo '</div><p class="aq-info-help">Schimbarea regulii păstrează valorile introduse în opțiunile inactive. Salvarea nu încasează bani și nu trimite rezervări.</p>';
        } elseif ($key === 'taxes') {
            echo '<h3>Taxă de stațiune</h3><div class="aq-info-fields">';
            aq_pricing_money_input('pricing[resort_tax_cents]', 'Valoare taxă (lei)', $values['resort_tax_cents']);
            aq_pricing_select('pricing[resort_tax_mode]', 'Mod de calcul taxă', $values['resort_tax_mode'], ['person_night' => 'Pe persoană / noapte', 'person_stay' => 'Pe persoană / sejur', 'stay' => 'Pe rezervare / sejur']);
            aq_pricing_select('pricing[resort_tax_children]', 'Taxa se aplică și copiilor', $values['resort_tax_children'], ['0' => 'Nu', '1' => 'Da']);
            aq_pricing_select('pricing[resort_tax_included]', 'Taxa este inclusă în tariful camerei', $values['resort_tax_included'], ['0' => 'Nu — se achită separat', '1' => 'Da']);
            echo '</div><hr><h3>Fidelitate</h3><div class="aq-info-fields">';
            aq_pricing_input('pricing[loyalty_percent]', 'Reducere fidelitate (%)', $values['loyalty_percent'], 'number', 'min="0" max="100" step="1"');
            echo '</div><hr><h3>Pătuț bebeluș</h3>';
            echo '<p class="aq-info-help">Tariful pătuțului intră în totalul online după verificarea disponibilității. Introdu 0 pentru gratuitate.</p><div class="aq-info-fields">';
            aq_pricing_input('pricing[cot_inventory]', 'Număr de pătuțuri (gol: 2, 0: dezactivat)', $values['cot_inventory'], 'number', 'min="0" max="20" step="1" placeholder="2"');
            aq_pricing_money_input('pricing[cot_amount]', 'Tarif (lei / pătuț)', $values['cot_amount']);
            aq_pricing_select('pricing[cot_unit]', 'Tarif aplicat', $values['cot_unit'], ['night' => 'Pe noapte', 'stay' => 'O dată pe sejur']);
            echo '</div>';
        } else {
            echo '<div class="aq-info-fields">';
            aq_pricing_input('pricing[checkin_time]', 'Check-in după', $values['checkin_time'], 'time', 'step="60"');
            aq_pricing_input('pricing[checkout_time]', 'Check-out până la', $values['checkout_time'], 'time', 'step="60"'); echo '</div>';
        }
        echo '</section>';
    }
    echo '</div></div><p id="aq-pricing-live" role="status" aria-live="polite"></p></form></div>';
}
