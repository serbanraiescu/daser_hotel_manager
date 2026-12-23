<?php
defined('ABSPATH') || exit;
function aq_channel_field(string $name, string $label, $value, string $form, string $type = 'text', string $extra = ''): void {
    echo '<label class="aq-info-field"><span>' . esc_html($label) . '</span><input type="' . esc_attr($type) . '" form="' . esc_attr($form) . '" name="' . esc_attr($name) . '" value="' . esc_attr(aq_pricing_scalar($value)) . '" ' . $extra . '></label>';
}
function aq_channel_proposed_units(array $inventory): array {
    $defaults = aq_channel_defaults(); $rows = [];
    foreach ($inventory['units'] as $id => $unit) {
        $suggestion = $defaults[$unit['number']] ?? [];
        $type = $unit['type'] ?: (isset($inventory['types'][$suggestion['type'] ?? '']) ? $suggestion['type'] : '');
        $rows[$id] = ['type' => $type, 'external_id' => $unit['external_id'] ?: (($suggestion['type'] ?? '') === $type ? ($suggestion['external_id'] ?? '') : '')];
    }
    return $rows;
}
function aq_channel_recover_mapping(array $request): array {
    $clean = ['units' => [], 'types' => []];
    foreach (is_array($request['units'] ?? null) ? array_slice($request['units'], 0, 100, true) : [] as $id => $row) {
        if (!ctype_digit((string) $id) || !is_array($row)) continue;
        if (is_string($row['type'] ?? null) && ($row['type'] === '' || preg_match('/^aq-room-0[1-6]$/D', $row['type']))) $clean['units'][$id]['type'] = $row['type'];
        if (is_string($row['external_id'] ?? null) && !is_wp_error(aq_channel_id($row['external_id']))) $clean['units'][$id]['external_id'] = $row['external_id'];
    }
    foreach (is_array($request['types'] ?? null) ? array_slice($request['types'], 0, 6, true) : [] as $stable => $row) {
        if (!is_string($stable) || !preg_match('/^aq-room-0[1-6]$/D', $stable) || !is_array($row)) continue;
        foreach (['representative_id', 'rate_id'] as $field) if (is_string($row[$field] ?? null) && !is_wp_error(aq_channel_id($row[$field]))) $clean['types'][$stable][$field] = $row[$field];
        if (is_string($row['calendar_name'] ?? null)) $clean['types'][$stable]['calendar_name'] = sanitize_text_field(substr($row['calendar_name'], 0, 512));
        $clean['types'][$stable]['confirmed'] = !empty($row['confirmed']);
        if (is_string($row['offer_selection'] ?? null) && preg_match('/^[0-9]{1,20}:[0-9]{1,20}$/D', $row['offer_selection'])) $clean['types'][$stable]['offer_selection'] = $row['offer_selection'];
    }
    $keys = aq_channel_keys();
    if (!is_wp_error($keys)) array_walk_recursive($clean, static function (&$value) use ($keys): void { if (is_string($value)) foreach ($keys as $secret) if (is_string($secret) && $secret !== '') $value = str_replace($secret, '[REDACTED]', $value); });
    return $clean;
}
function aq_channel_report_html(array $inventory): void {
    $report = get_option('aq_channel_report', []);
    if (!is_array($report) || !$report) { echo '<p>Nu a fost efectuată încă o verificare.</p>'; return; }
    $stale = !hash_equals(aq_channel_revision(), (string) ($report['revision'] ?? ''));
    echo '<h3>Ultima verificare</h3><p>' . esc_html($report['at'] ?? '') . ' · ' . esc_html(($report['stay']['checkin'] ?? '') . ' — ' . ($report['stay']['checkout'] ?? '')) . '</p>';
    $ages = is_array($report['stay']['ages'] ?? null) ? $report['stay']['ages'] : [];
    echo '<p>Scenariu transmis: ' . esc_html((string) ($report['stay']['adults'] ?? '')) . ' adulți, ' . esc_html((string) count($ages)) . ' copii' . ($ages ? ' · vârste: ' . esc_html(implode(', ', $ages)) : '') . '.</p>';
    if ($stale) echo '<p class="aq-info-help">Configurația s-a schimbat după această verificare. Rezultatele de mai jos sunt istorice; repetă verificarea.</p>';
    echo '<p>Calendar: <strong>' . esc_html(($report['calendar_status'] ?? '') === 'success' ? 'Citit cu succes' : 'Necitit / eroare') . '</strong>. Oferte: <strong>' . esc_html(($report['offers_status'] ?? '') === 'success' ? 'Citite cu succes' : (($report['offers_status'] ?? '') === 'not_requested' ? 'Nu au fost solicitate' : 'Necitite / eroare')) . '</strong>.</p>';
    foreach (['calendar' => 'Calendar', 'offers' => 'Oferte'] as $field => $label) if (!in_array($report[$field . '_status'] ?? '', ['success', 'not_requested'], true)) {
        echo '<div class="notice notice-warning inline"><p><strong>' . esc_html($label) . ':</strong> ' . esc_html(aq_channel_error_summary((string) ($report[$field . '_status'] ?? ''))) . '</p>';
        if (is_string($report[$field . '_detail'] ?? null) && $report[$field . '_detail'] !== '') echo '<p><strong>Explicație 5starDesk (redactată):</strong> ' . esc_html($report[$field . '_detail']) . '</p>';
        $public = aq_channel_public_notice(new WP_Error((string) ($report[$field . '_status'] ?? ''), '', ['provider_detail' => is_string($report[$field . '_detail'] ?? null) ? $report[$field . '_detail'] : '']));
        echo '<p><strong>Mesaj pentru client (previzualizare):</strong> ' . esc_html($public['message']) . '</p></div>';
    }
    $currency = $report['calendar']['currency'] ?? 'monedă neconfirmată';
    $local = []; foreach ($inventory['units'] as $unit) if ($unit['external_id'] !== '') {
        if (isset($local[$unit['external_id']])) { $local[$unit['external_id']]['number'] .= ' / ' . $unit['number']; $local[$unit['external_id']]['ambiguous'] = true; }
        else $local[$unit['external_id']] = $unit;
    }
    $seen = [];
    if (($report['offers_status'] ?? '') === 'success') {
    echo '<div class="aq-info-table-wrap" tabindex="0" role="region" aria-label="Oferte observate în 5starDesk"><table class="widefat striped aq-channel-table"><caption class="screen-reader-text">Oferte observate în 5starDesk</caption><thead><tr><th>Ofertă 5starDesk</th><th>ID / plan</th><th>Cameră din asocierea locală</th><th>Total sejur</th><th>Stoc returnat</th></tr></thead><tbody>';
    foreach ($report['offers'] ?? [] as $offer) {
        $seen[] = $offer['id']; $unit = $local[$offer['id']] ?? null;
        echo '<tr><td>' . esc_html($offer['name']) . '<small>' . esc_html($offer['rate_name']) . '</small></td><td>' . esc_html($offer['id'] . ' / ' . $offer['rate_id']) . '</td><td>' . esc_html($unit ? $unit['number'] . (!empty($unit['ambiguous']) ? ' — asociere ambiguă' : '') : 'ID neasociat') . '</td><td>' . esc_html(aq_pricing_decimal($offer['price_cents']) . ' ' . $currency) . '</td><td>' . esc_html((string) $offer['count']) . (!empty($offer['grouped']) ? ' · grupat' : '') . '</td></tr>';
    }
    if (empty($report['offers'])) echo '<tr><td colspan="5">Nicio ofertă observată pentru acest scenariu.</td></tr>';
    echo '</tbody></table></div><p class="aq-info-help">Totalul sejurului nu este tarif pe noapte sau avans. Stocurile returnate sub ID-uri reprezentative nu se însumează între planuri sau camere. Numărul local provine din configurația existentă, nu din identificarea fizică returnată de API. ID-ul observat nu garantează atribuirea acelui număr fizic.</p>';
    $missing = []; foreach ($local as $id => $unit) if (!in_array((string) $id, $seen, true)) $missing[] = $unit['number'];
    if ($missing) echo '<p>Camere neobservate în această interogare: ' . esc_html(implode(', ', $missing)) . '. Absența unei oferte nu invalidează asocierea.</p>';
    } elseif (($report['offers_status'] ?? '') === 'not_requested') {
        echo '<p class="aq-info-help">Ai verificat doar conexiunea. Pentru disponibilitate și planuri tarifare, apasă „Citește calendarul și ofertele”.</p>';
    }
    if (!empty($report['calendar']['days'])) {
        echo '<h3>Calendarul returnat</h3><div class="aq-info-table-wrap" tabindex="0" role="region" aria-label="Calendar 5starDesk"><table class="widefat striped aq-channel-table"><thead><tr><th>Nume calendar</th><th>Dată</th><th>Disponibilitate</th><th>Preț de la</th></tr></thead><tbody>';
        foreach (array_slice($report['calendar']['days'], 0, 60) as $day) echo '<tr><td>' . esc_html($day['name']) . '</td><td>' . esc_html($day['date']) . '</td><td>' . esc_html((string) $day['available']) . '</td><td>' . esc_html($day['from_cents'] === null ? 'Neconfirmat' : aq_pricing_decimal($day['from_cents']) . ' ' . $currency) . '</td></tr>';
        echo '</tbody></table></div><p class="aq-info-help">Afișare limitată la primele 60 de rânduri. Calendarul provine exclusiv din get_calendar.</p>';
    }
}
function aq_channel_page(): void {
    if (!current_user_can('manage_options')) wp_die('Acces interzis.', '', ['response' => 403]);
    $inventory = aq_channel_inventory();
    if (is_wp_error($inventory)) { echo '<div class="wrap"><h1>Channel manager</h1><p>' . esc_html($inventory->get_error_message()) . '</p></div>'; return; }
    $tab = is_string($_GET['tab'] ?? null) && isset(aq_channel_tabs()[$_GET['tab']]) ? $_GET['tab'] : 'connection';
    $notice = get_transient('aq_channel_notice_' . get_current_user_id()); delete_transient('aq_channel_notice_' . get_current_user_id());
    $proposed = aq_channel_proposed_units($inventory); $mappings = (array) get_option('aq_channel_mappings', []); $effective = aq_channel_effective_mappings(); $report = get_option('aq_channel_report', []); $discovery = aq_channel_discovery();
    foreach ($notice['mapping']['units'] ?? [] as $id => $row) if (isset($proposed[$id]) && is_array($row)) $proposed[$id] = array_replace($proposed[$id], $row);
    foreach ($notice['mapping']['types'] ?? [] as $stable => $row) if (isset($inventory['types'][$stable]) && is_array($row)) $mappings[$stable] = array_replace(is_array($mappings[$stable] ?? null) ? $mappings[$stable] : [], $row);
    $keys = aq_channel_keys(); $configured = !is_wp_error($keys) && is_string($keys['t'] ?? null) && is_string($keys['t1'] ?? null) && $keys['t'] !== '' && $keys['t1'] !== '';
    $zone = new DateTimeZone('Europe/Bucharest'); $today = new DateTimeImmutable('today', $zone);
    $read = ['checkin' => $today->format('Y-m-d'), 'checkout' => $today->modify('+1 day')->format('Y-m-d'), 'adults' => '2', 'ages' => ''];
    if (is_array($report['stay'] ?? null)) {
        $previous = ['checkin' => $report['stay']['checkin'] ?? '', 'checkout' => $report['stay']['checkout'] ?? '', 'adults' => (string) ($report['stay']['adults'] ?? ''), 'ages' => is_array($report['stay']['ages'] ?? null) ? implode(',', $report['stay']['ages']) : ''];
        if (!is_wp_error(aq_channel_stay($previous))) $read = $previous;
    }
    echo '<div class="wrap aq-info aq-channel"><header class="aq-info-heading"><div><p>Aquarius Hotel · 5starDesk</p><h1>Channel manager</h1><p>Conexiune, asocieri și verificări de disponibilitate în mod de citire.</p></div></header>';
    if (is_array($notice)) echo '<div class="notice ' . (!empty($notice['error']) ? 'notice-error' : 'notice-success') . '" role="status"><p>' . esc_html($notice['message']) . '</p></div>';
    echo '<p class="aq-info-help">Salvează separat conexiunea și asocierile. Verificarea citește datele deja salvate; nu transmite rezervări, plăți sau modificări de tarife. Fotografiile și conținutul camerelor rămân independente.</p><div class="aq-info-layout"><nav class="aq-info-tabs" role="tablist" aria-label="Channel manager" aria-orientation="vertical">';
    foreach (aq_channel_tabs() as $key => $label) echo '<button type="button" role="tab" id="aq-channel-tab-' . $key . '" aria-controls="aq-channel-panel-' . $key . '" aria-selected="' . ($key === $tab ? 'true' : 'false') . '" tabindex="' . ($key === $tab ? '0' : '-1') . '" data-channel-tab="' . $key . '">' . esc_html($label) . '</button>';
    echo '</nav><div class="aq-info-panels">';
    foreach (aq_channel_tabs() as $key => $label) {
        echo '<section role="tabpanel" id="aq-channel-panel-' . $key . '" aria-labelledby="aq-channel-tab-' . $key . '"' . ($tab !== $key ? ' hidden' : '') . '><h2>' . esc_html($label) . '</h2>';
        if ($key === 'connection') {
            echo '<p>Chei API: <strong>' . ($configured ? 'Configurate' : 'Neconfigurate / necesită verificare') . '</strong>.</p><div class="aq-info-fields">';
            foreach (['t' => 'Cheie API (t)', 't1' => 'Token API (t1)'] as $field => $text) aq_channel_field($field, $text, '', 'aq-channel-connection-form', 'password', 'autocomplete="new-password"' . (defined($field === 't' ? 'DASER_AQUARIUS_5STAR_T' : 'DASER_AQUARIUS_5STAR_T1') ? ' disabled' : ''));
            echo '</div><p class="aq-info-help">Lasă cheile goale pentru a le păstra. Cheile salvate nu sunt afișate. Dacă sunt configurate pe server, se gestionează în configurația privată.</p><label class="aq-info-field"><span>Verificări 5starDesk</span><select form="aq-channel-connection-form" name="read_enabled"><option value="0">Dezactivate</option><option value="1" ' . selected(!empty(get_option('aq_channel_connection', [])['read_enabled']), true, false) . '>Permise — numai citire</option></select></label><button form="aq-channel-connection-form" type="submit" class="button button-primary">Salvează conexiunea</button> <button form="aq-channel-read-form" type="submit" name="kind" value="connection" class="button">Testează conexiunea</button>';
        } elseif ($key === 'physical') {
            echo '<p class="aq-info-help">ID-urile propuse provin din asocierile confirmate anterior în proiect. Nu se aplică până la confirmarea și salvarea de mai jos. Poți continua încărcarea fotografiilor în editorul fiecărei camere.</p><div class="aq-info-table-wrap" tabindex="0" role="region" aria-label="Asocieri camere fizice"><table class="widefat striped aq-channel-table"><caption class="screen-reader-text">Asocierea camerelor fizice</caption><thead><tr><th>Cameră</th><th>Categorie locală</th><th>ID fizic 5starDesk</th><th>Stare</th></tr></thead><tbody>';
            foreach ($inventory['units'] as $id => $unit) {
                $row = $proposed[$id];
                echo '<tr><th><a href="' . esc_url(aq_editor_url($id)) . '">Camera ' . esc_html($unit['number']) . '</a></th><td><label class="aq-info-field"><span>Categorie cameră ' . esc_html($unit['number']) . '</span><select form="aq-channel-mapping-form" name="units[' . esc_attr($id) . '][type]"><option value="">Neasociată</option>';
                foreach ($inventory['types'] as $stable => $type) echo '<option value="' . esc_attr($stable) . '" ' . selected($row['type'], $stable, false) . '>' . esc_html($type['name']) . '</option>';
                echo '</select></label></td><td>'; aq_channel_field('units[' . $id . '][external_id]', 'ID cameră ' . $unit['number'], $row['external_id'], 'aq-channel-mapping-form', 'text', 'inputmode="numeric" pattern="[0-9]{1,20}" maxlength="20"'); echo '</td><td>' . ($unit['external_id'] !== '' ? 'Salvat' : ($row['external_id'] !== '' ? 'Propus — nesalvat' : 'Neconfigurat')) . '</td></tr>';
            }
            echo '</tbody></table></div>';
        } elseif ($key === 'categories') {
            echo '<p class="aq-info-help">Alege oferta și planul returnate de 5starDesk pentru fiecare categorie. Lista depinde de perioada și ocuparea citite; camerele ocupate, restricționate sau grupate pot lipsi. Salvarea din această filă păstrează asocierile camerelor fizice. Selecția nu atribuie ID-ul unei camere fizice și nu confirmă disponibilitatea pentru o rezervare.</p>';
            echo '<p><button form="aq-channel-read-form" type="submit" name="kind" value="inventory" class="button">Citește din 5starDesk</button> <button type="button" class="button-link" data-channel-open="check">Schimbă perioada și persoanele</button></p><p class="aq-info-help">Perioadă de citire: ' . esc_html($read['checkin'] . ' — ' . $read['checkout']) . ' · ' . esc_html((string) $read['adults']) . ' adulți · vârste copii: ' . esc_html($read['ages'] ?: 'fără copii') . '.</p>';
            echo '<p class="aq-info-help">' . ($discovery['offers'] ? 'Oferte observate la ' . esc_html($discovery['at']) . '. Selectează explicit oferta; nu asociem automat după nume sau ordinea rândurilor.' : 'Nu există o listă de oferte utilizabilă pentru conexiunea curentă. Citește din 5starDesk; asocierile salvate rămân păstrate.') . '</p>';
            echo '<input type="hidden" form="aq-channel-mapping-form" name="discovery_revision" value="' . esc_attr($discovery['revision']) . '">';
            foreach ($inventory['types'] as $stable => $type) {
                $row = is_array($mappings[$stable] ?? null) ? $mappings[$stable] : [];
                echo '<section class="aq-item-editor" data-channel-category><h3>' . esc_html($type['name']) . '</h3><p>Camere: ' . esc_html(implode(', ', $type['numbers'])) . ' · ' . (!empty($effective[$stable]['effective_confirmed']) ? 'Asociere confirmată manual' : 'Asociere neconfirmată / de verificat') . '</p>';
                $savedId = $row['representative_id'] ?? $type['external_id']; $savedRate = $row['rate_id'] ?? '';
                echo '<p class="aq-info-help">Asociere păstrată: ' . esc_html(($row['offer_name'] ?? '') . ' / ' . ($row['rate_name'] ?? '') . ' · ID ' . ($savedId ?: '—') . ' / plan ' . ($savedRate ?: '—')) . '.</p><label class="aq-info-field"><span>Ofertă și plan 5starDesk pentru ' . esc_html($type['name']) . '</span><select form="aq-channel-mapping-form" name="types[' . esc_attr($stable) . '][offer_selection]" data-channel-offer><option value="">Păstrează asocierea existentă / fără selecție nouă</option>';
                foreach ($discovery['offers'] as $choiceKey => $choice) echo '<option value="' . esc_attr($choiceKey) . '" ' . selected($row['offer_selection'] ?? '', $choiceKey, false) . ' data-offer-id="' . esc_attr($choice['id']) . '" data-rate-id="' . esc_attr($choice['rate_id']) . '">' . esc_html($choice['name'] . ' — ' . $choice['rate_name'] . ' — ID ' . $choice['id'] . ' / plan ' . $choice['rate_id']) . '</option>';
                echo '</select></label><div class="aq-info-fields">';
                aq_channel_field('types[' . $stable . '][representative_id]', 'ID ofertă 5starDesk (detalii / asociere manuală)', $row['representative_id'] ?? $type['external_id'], 'aq-channel-mapping-form', 'text', 'inputmode="numeric" pattern="[0-9]{1,20}" maxlength="20"');
                $calendarName = $row['calendar_name'] ?? '';
                echo '<label class="aq-info-field"><span>Nume din calendar pentru ' . esc_html($type['name']) . '</span><select form="aq-channel-mapping-form" name="types[' . esc_attr($stable) . '][calendar_name]"><option value="">Alege numele din calendar</option>';
                $calendarNames = $discovery['names']; if ($calendarName !== '' && !in_array($calendarName, $calendarNames, true)) $calendarNames[] = $calendarName;
                foreach ($calendarNames as $name) echo '<option value="' . esc_attr($name) . '" ' . selected($calendarName, $name, false) . '>' . esc_html($name) . '</option>';
                echo '</select></label>';
                aq_channel_field('types[' . $stable . '][rate_id]', 'ID plan tarifar', $row['rate_id'] ?? '', 'aq-channel-mapping-form', 'text', 'list="aq-channel-rate-ids" inputmode="numeric" pattern="[0-9]{1,20}" maxlength="20"');
                echo '</div><label><input form="aq-channel-mapping-form" type="checkbox" name="types[' . esc_attr($stable) . '][confirmed]" value="1" ' . checked(!empty($row['confirmed']), true, false) . '> Confirm oferta, planul și numele de calendar pentru această categorie</label></section>';
            }
        } else {
            echo '<p class="aq-info-help">Scenariu de citire, fără date de client. Folosește o perioadă în care există tarife în 5starDesk. Camerele pot lipsi din răspuns dacă sunt ocupate, restricționate sau grupate sub alt reprezentant.</p><div class="aq-info-fields">';
            aq_channel_field('read[checkin]', 'Check-in de verificare', $read['checkin'], 'aq-channel-read-form', 'date', 'required');
            aq_channel_field('read[checkout]', 'Check-out de verificare', $read['checkout'], 'aq-channel-read-form', 'date', 'required');
            aq_channel_field('read[adults]', 'Adulți în scenariul de verificare', $read['adults'], 'aq-channel-read-form', 'number', 'min="1" max="20" step="1" required');
            aq_channel_field('read[ages]', 'Vârste copii, separate prin virgulă (opțional)', $read['ages'], 'aq-channel-read-form');
            echo '</div><button form="aq-channel-read-form" type="submit" name="kind" value="inventory" class="button button-primary">Citește calendarul și ofertele</button><hr>';
            aq_channel_report_html($inventory);
            echo '<hr><h3>Jurnal tehnic</h3><div class="aq-info-table-wrap" tabindex="0" role="region" aria-label="Jurnal tehnic"><table class="widefat striped"><thead><tr><th>Dată</th><th>Metodă</th><th>Etapă</th><th>Rezultat</th><th>Durată (ms)</th></tr></thead><tbody>';
            foreach (array_reverse((array) get_option('aq_channel_log', [])) as $row) echo '<tr><td>' . esc_html($row['at']) . '</td><td>' . esc_html($row['method']) . '</td><td>' . (($row['phase'] ?? 'http') === 'validation' ? 'Interpretare' : (($row['phase'] ?? '') === 'provider' ? '5starDesk' : 'HTTP')) . '</td><td>' . esc_html($row['code']) . '</td><td>' . esc_html((string) $row['duration_ms']) . '</td></tr>';
            echo '</tbody></table></div>';
        }
        echo '</section>';
    }
    echo '</div></div><div class="aq-channel-mapping-footer"' . (!in_array($tab, ['categories', 'physical'], true) ? ' hidden' : '') . '><label><input form="aq-channel-mapping-form" type="checkbox" name="confirm_mapping" value="1" required> Am verificat asocierile categoriilor și camerelor fizice de mai sus.</label><button form="aq-channel-mapping-form" type="submit" class="button button-primary">Salvează asocierile</button></div><datalist id="aq-channel-calendar-names">';
    foreach ($report['calendar']['names'] ?? [] as $name) echo '<option value="' . esc_attr($name) . '"></option>';
    echo '</datalist><datalist id="aq-channel-rate-ids">';
    $rates = []; foreach ($report['offers'] ?? [] as $offer) $rates[$offer['rate_id']] = $offer['rate_name'];
    foreach ($rates as $id => $name) echo '<option value="' . esc_attr((string) $id) . '">' . esc_html($name) . '</option>'; echo '</datalist>';
    foreach (['connection', 'mapping', 'read'] as $form) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="aq-channel-' . $form . '-form">';
        wp_nonce_field('aq_channel_' . $form, 'aq_channel_' . $form . '_nonce', false);
        echo '<input type="hidden" name="action" value="aq_channel_' . $form . '">';
        if ($form === 'mapping') echo '<input type="hidden" name="mapping_scope" value="' . ($tab === 'physical' ? 'physical' : 'categories') . '">';
        if ($form !== 'read') echo '<input type="hidden" name="revision" value="' . esc_attr($form === 'connection' ? aq_channel_connection_revision() : aq_channel_mapping_revision()) . '"><input type="hidden" name="' . $form . '_present" value="1">';
        echo '</form>';
    }
    echo '</div>';
}
foreach (['connection', 'mapping', 'read'] as $operation) add_action('admin_post_aq_channel_' . $operation, static function () use ($operation): void {
    if (!current_user_can('manage_options')) wp_die('Acces interzis.', '', ['response' => 403]);
    check_admin_referer('aq_channel_' . $operation, 'aq_channel_' . $operation . '_nonce'); $request = wp_unslash($_POST);
    if ($operation === 'connection') $result = aq_channel_save_connection($request);
    elseif ($operation === 'mapping') $result = aq_channel_save_mapping($request);
    else $result = aq_channel_diagnose(is_array($request['read'] ?? null) ? $request['read'] : [], ($request['kind'] ?? '') !== 'connection');
    $failedRead = $operation === 'read' && is_array($result) && ($result['calendar_status'] !== 'success' || ($result['offers_status'] !== 'success' && $result['offers_status'] !== 'not_requested'));
    $notice = ['error' => is_wp_error($result) || $failedRead, 'message' => is_wp_error($result) ? $result->get_error_message() : ($failedRead ? 'Verificarea este incompletă. Consultă starea din fila Verificare.' : ($operation === 'read' ? 'Verificare de citire finalizată. Nu au fost trimise rezervări sau plăți.' : 'Configurația a fost salvată.'))];
    if ($operation === 'mapping' && is_wp_error($result) && $result->get_error_code() !== 'aq_channel_conflict') $notice['mapping'] = aq_channel_recover_mapping($request);
    set_transient('aq_channel_notice_' . get_current_user_id(), $notice, 600);
    wp_safe_redirect(aq_channel_url($operation === 'read' ? 'check' : ($operation === 'mapping' ? 'physical' : 'connection'))); exit;
});
add_action('admin_enqueue_scripts', static function (): void {
    if (($_GET['page'] ?? '') !== 'aq-channel') return;
    wp_enqueue_style('aq-hotel-info', plugins_url('hotel-info.css', __FILE__), [], filemtime(__DIR__ . '/hotel-info.css'));
    wp_enqueue_style('aq-channel', plugins_url('channel.css', __FILE__), ['aq-hotel-info'], filemtime(__DIR__ . '/channel.css'));
    wp_enqueue_script('aq-channel', plugins_url('channel.js', __FILE__), [], filemtime(__DIR__ . '/channel.js'), true);
});
