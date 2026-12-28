<?php
defined('ABSPATH') || exit;
function aq_info_tabs(): array { return ['general' => 'General', 'facilities' => 'Facilități', 'services' => 'Servicii', 'spa' => 'SPA & Piscină', 'restaurant' => 'Restaurant', 'fitness' => 'Fitness', 'policies' => 'Politici', 'icons' => 'Bibliotecă iconițe']; }
function aq_info_item_tab(string $category): string { return in_array($category, ['room', 'hotel'], true) ? 'facilities' : $category; }
function aq_info_url(string $tab = 'general', string $item = ''): string { return add_query_arg(array_filter(['page' => 'aq-hotel-info', 'tab' => $tab, 'item' => $item]), admin_url('admin.php')); }
function aq_info_revision(): string { return hash('sha256', wp_json_encode([get_option('aq_general', []), get_option('aq_hotel_info', []), aq_info_payment_settings(), aq_catalog_records(), get_option('aq_custom_icons', [])])); }
function aq_info_favorites(): array {
    $value = get_user_meta(get_current_user_id(), '_aq_icon_favorites', true);
    return is_array($value) ? array_values(array_filter($value, static fn($id) => is_string($id) && isset(aq_icon_library()[$id]))) : [];
}
function aq_info_payments_catalog(): array {
    return ['visa'=>'Visa','mastercard'=>'Mastercard','amex'=>'American Express','euplatesc'=>'EuPlătesc',
        'edenred'=>'Edenred Vacanță','pluxee'=>'Pluxee Turist','up'=>'Up România Vacanță','bank_transfer'=>'Transfer bancar','cash'=>'Numerar'];
}
function aq_info_payment_settings(): array {
    $value = get_option('aq_payment_methods', []);
    return is_array($value) ? $value : [];
}
add_action('admin_init', static function (): void {
    if (!current_user_can('manage_options') || get_option('aq_footer_drafts_ready')) return;
    $pages = [
        'faq' => ['Întrebări frecvente', '<p>De completat cu informațiile confirmate de recepție despre sosire, plecare, parcare, copii, facilități și plată.</p>'],
    ];
    if (!(int) get_option('wp_page_for_privacy_policy')) {
        $pages['confidentialitate-cookies'] = ['Confidențialitate și cookies', '<p>Schiță pentru completare înainte de publicare.</p><h2>Date personale</h2><p>Documentează operatorul, datele colectate, scopurile, temeiurile, păstrarea datelor, destinatarii și exercitarea drepturilor.</p><h2>Cookie-uri</h2><p>Inventariază cookie-urile și serviciile folosite efectiv, scopul, durata și modul de gestionare a preferințelor.</p>'];
    }
    foreach ($pages as $slug => [$title, $content]) {
        if (get_page_by_path($slug)) continue;
        $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'draft', 'post_name' => $slug,
            'post_title' => $title, 'post_content' => $content], true);
        if (is_wp_error($id) || !$id) return;
    }
    update_option('aq_footer_drafts_ready', 1, false);
});
add_action('admin_menu', static function (): void {
    add_submenu_page('', 'Informații hotel', 'Informații hotel', 'manage_options', 'aquarius-settings', 'aq_info_page');
});
add_action('admin_enqueue_scripts', static function (): void {
    if (!in_array($_GET['page'] ?? '', ['aq-hotel-info', 'aquarius-settings', 'aq-room-editor'], true)) return;
    wp_enqueue_style('aq-hotel-info', plugins_url('hotel-info.css', __FILE__), [], filemtime(__DIR__ . '/hotel-info.css'));
    wp_enqueue_script('aq-hotel-info', plugins_url('hotel-info.js', __FILE__), [], filemtime(__DIR__ . '/hotel-info.js'), true);
});
function aq_info_validate(array $request) {
    if (!current_user_can('manage_options')) return new WP_Error('aq_info_access', 'Acces interzis.');
    if (!is_string($request['aq_info_revision'] ?? null) || !hash_equals(aq_info_revision(), $request['aq_info_revision'])) return new WP_Error('aq_info_conflict', 'Datele au fost modificate între timp. Reîncarcă pagina înainte de salvare.');
    $general = (array) get_option('aq_general', []);
    if (!is_array($request['general'] ?? null) || !is_array($request['sections'] ?? null)) return new WP_Error('aq_info', 'Formular incomplet.');
    $catalog = aq_info_payments_catalog();
    $paymentMethods = aq_info_payment_settings();
    if (($request['payment_settings_present'] ?? '') === '1') {
        $selection = $request['payment_methods'] ?? [];
        $custom = $request['payment_custom'] ?? [];
        $new = $request['payment_custom_label'] ?? '';
        if (!is_array($selection) || count($selection) > count($catalog) ||
            !is_array($custom) || !is_string($new)) return new WP_Error('aq_info_payments', 'Metode de plată invalide.');
        foreach ($selection as $id) if (!is_string($id) || !isset($catalog[$id])) return new WP_Error('aq_info_payments', 'Metodă necunoscută.');
        $methods = array_intersect_key($catalog, array_fill_keys($selection, true));
        foreach ($paymentMethods as $id => $method) {
            if (!is_array($method) || !str_starts_with((string) $id, 'custom_')) continue;
            $name = $custom[$id]['label'] ?? $method['label'];
            if (!is_string($name) || strlen($name) > 160) return new WP_Error('aq_info_payments', 'Nume de metodă invalid.');
            $name = sanitize_text_field($name);
            if ($name !== '') $methods[$id] = ['label' => $name, 'active' => ($custom[$id]['active'] ?? '') === '1'];
        }
        $new = sanitize_text_field($new);
        if ($new !== '') {
            if (strlen($new) > 160 || count($methods) >= 40) return new WP_Error('aq_info_payments', 'Numele este prea lung sau ai ajuns la limita metodelor.');
            $methods['custom_' . substr(hash('sha256', strtolower($new)), 0, 12)] = ['label' => $new, 'active' => true];
        }
        $paymentMethods = $methods;
    }
    foreach (aq_setting_fields() as $key => $label) {
        $value = $request['general'][$key] ?? ($general[$key] ?? '');
        if (!is_scalar($value)) return new WP_Error('aq_info', 'Valoare invalidă: ' . $label);
        $value = sanitize_text_field($value);
        if ($key === 'email' && $value && !is_email($value)) return new WP_Error('aq_info', 'Email invalid.');
        if (in_array($key, ['facebook', 'instagram', 'tiktok', 'youtube'], true) && $value && (!wp_http_validate_url($value) || wp_parse_url($value, PHP_URL_SCHEME) !== 'https')) return new WP_Error('aq_info', 'Linkurile sociale trebuie să fie HTTPS valide.');
        if ($key === 'company_vat_registered' && !in_array($value, ['', 'yes', 'no'], true)) return new WP_Error('aq_info', 'Alege statutul TVA.');
        $general[$key] = $value;
    }
    $sections = (array) get_option('aq_hotel_info', []);
    foreach (['spa', 'restaurant', 'fitness', 'policies'] as $key) {
        $input = $request['sections'][$key] ?? null;
        if (!is_array($input)) return new WP_Error('aq_info', 'Secțiune invalidă.');
        $section = $sections[$key] ?? [];
        foreach (['title', 'description', 'schedule', 'access'] as $field) {
            $value = $input[$field] ?? ($section[$field] ?? '');
            if (!is_string($value)) return new WP_Error('aq_info', 'Conținut invalid.');
            $section[$field] = $field === 'description' ? wp_kses_post($value) : sanitize_textarea_field($value);
        }
        $section['active'] = !empty($input['active']); $sections[$key] = $section;
    }
    $items = aq_catalog_records(); $item = null; $itemId = 0;
    $uid = $request['item_uid'] ?? '';
    if (!is_string($uid)) return new WP_Error('aq_info', 'Identificator invalid.');
    if ($uid !== '') {
        if ($uid !== 'new' && !isset($items[$uid])) return new WP_Error('aq_info', 'Element indisponibil.');
        if (!is_array($request['catalog_item'] ?? null)) return new WP_Error('aq_info', 'Formularul elementului este incomplet.');
        $existing = $items[$uid] ?? [];
        $item = aq_catalog_validate_item($request['catalog_item'], $existing);
        if (is_wp_error($item)) return $item;
        $itemId = $existing['post_id'] ?? 0;
    }
    $favorites = $request['icon_favorites'] ?? '[]';
    if (!is_string($favorites)) return new WP_Error('aq_info', 'Favorite invalide.');
    $favorites = json_decode($favorites, true);
    if (!is_array($favorites) || count($favorites) > 500) return new WP_Error('aq_info', 'Favorite invalide.');
    foreach ($favorites as $icon) if (!is_string($icon) || !isset(aq_icon_library()[$icon])) return new WP_Error('aq_info', 'Iconiță favorită necunoscută.');
    return compact('general', 'sections', 'item', 'itemId', 'favorites', 'paymentMethods');
}
function aq_info_save(array $request, ?array $upload = null) {
    $data = aq_info_validate($request);
    if (is_wp_error($data)) return $data;
    $custom = null;
    if ($upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($upload['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'] ?? '') || ($upload['size'] ?? 0) > 131072) return new WP_Error('aq_svg', 'Încărcarea SVG nu a reușit sau fișierul depășește 128 KB.');
        $svg = aq_icon_sanitize((string) file_get_contents($upload['tmp_name']));
        if (is_wp_error($svg)) return $svg;
        $name = $request['custom_icon_name'] ?? '';
        if (!is_string($name) || sanitize_text_field($name) === '') return new WP_Error('aq_svg', 'Completează numele iconiței proprii.');
        if (count((array) get_option('aq_custom_icons', [])) >= 100) return new WP_Error('aq_svg', 'Biblioteca poate conține maximum 100 de iconițe proprii.');
        $custom = ['name' => sanitize_text_field($name), 'label' => sanitize_text_field($name), 'keywords' => sanitize_text_field($name), 'group' => 'custom', 'svg' => $svg];
    }
    global $wpdb;
    $lock = 'aqc_' . substr(hash('sha256', DB_NAME . $wpdb->prefix), 0, 40);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) return new WP_Error('aq_info_busy', 'O altă salvare este în curs. Încearcă din nou.');
    $wpdb->query('START TRANSACTION');
    try {
        if (!hash_equals(aq_info_revision(), $request['aq_info_revision'])) throw new RuntimeException('Conflict');
        update_option('aq_general', $data['general'], false);
        update_option('aq_hotel_info', $data['sections'], false);
        update_option('aq_payment_methods', $data['paymentMethods'], false);
        if ($data['item']) { $stored = aq_catalog_store($data['item'], $data['itemId']); if (is_wp_error($stored)) throw new RuntimeException('Item save failed'); }
        if ($custom) { $icons = (array) get_option('aq_custom_icons', []); $icons['custom-' . wp_generate_uuid4()] = $custom; update_option('aq_custom_icons', $icons, false); if (get_option('aq_custom_icons') !== $icons) throw new RuntimeException('Icon storage failed'); }
        $favorites = array_values(array_unique($data['favorites']));
        update_user_meta(get_current_user_id(), '_aq_icon_favorites', $favorites);
        if ($wpdb->last_error || get_option('aq_general') !== $data['general'] || get_option('aq_hotel_info') !== $data['sections'] || get_option('aq_payment_methods') !== $data['paymentMethods'] || get_user_meta(get_current_user_id(), '_aq_icon_favorites', true) !== $favorites) throw new RuntimeException('Storage failed');
        $wpdb->query('COMMIT');
        aq_cache_invalidate();
        return $data['item']['uid'] ?? '';
    } catch (Throwable $e) { $wpdb->query('ROLLBACK'); wp_cache_flush(); return new WP_Error('aq_info_save', 'Modificările nu au fost salvate. Reîncarcă pagina și încearcă din nou.'); }
    finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
}
function aq_info_recover(array $request): array {
    $clean = [];
    foreach (['general', 'catalog_item'] as $group) {
        foreach (is_array($request[$group] ?? null) ? $request[$group] : [] as $key => $value) {
            if (is_string($key) && is_scalar($value)) $clean[$group][$key] = $key === 'description' ? wp_kses_post((string) $value) : sanitize_textarea_field((string) $value);
        }
    }
    if (isset($clean['catalog_item']['category']) && !isset(aq_catalog_categories()[$clean['catalog_item']['category']])) unset($clean['catalog_item']['category']);
    foreach (['spa', 'restaurant', 'fitness', 'policies'] as $section) {
        if (!is_array($request['sections'][$section] ?? null)) continue;
        foreach (['title', 'description', 'schedule', 'access'] as $key) if (is_string($request['sections'][$section][$key] ?? null)) $clean['sections'][$section][$key] = $key === 'description' ? wp_kses_post($request['sections'][$section][$key]) : sanitize_textarea_field($request['sections'][$section][$key]);
        $clean['sections'][$section]['active'] = !empty($request['sections'][$section]['active']);
    }
    foreach (['active', 'room_selectable', 'all_rooms'] as $key) $clean['catalog_item'][$key] = !empty($request['catalog_item'][$key]);
    if (is_string($request['icon_favorites'] ?? null)) {
        $favorites = json_decode($request['icon_favorites'], true);
        if (is_array($favorites)) $clean['favorites'] = array_values(array_filter(array_slice($favorites, 0, 500), static fn($id) => is_string($id) && isset(aq_icon_library()[$id])));
    }
    return $clean;
}
add_action('admin_post_aq_hotel_info_save', static function (): void {
    if (!current_user_can('manage_options')) wp_die('Acces interzis.', '', ['response' => 403]);
    check_admin_referer('aq_hotel_info_save', 'aq_info_nonce');
    $request = wp_unslash($_POST);
    $result = aq_info_save($request, $_FILES['custom_svg'] ?? null);
    $tab = is_string($request['active_tab'] ?? null) && isset(aq_info_tabs()[$request['active_tab']]) ? $request['active_tab'] : 'general';
    if (is_wp_error($result)) {
        set_transient('aq_info_error_' . get_current_user_id(), ['message' => $result->get_error_message(), 'input' => aq_info_recover($request), 'conflict' => $result->get_error_code() === 'aq_info_conflict'], 600);
        wp_safe_redirect(aq_info_url($tab, is_string($request['item_uid'] ?? null) ? $request['item_uid'] : '')); exit;
    }
    if ($result !== '' && $tab !== 'icons') $tab = aq_info_item_tab(aq_catalog_records()[$result]['category']);
    wp_safe_redirect(add_query_arg('saved', '1', aq_info_url($tab, $result))); exit;
});
function aq_info_input(string $name, string $label, $value, string $type = 'text'): void {
    $value = is_scalar($value) ? (string) $value : '';
    echo '<label class="aq-info-field"><span>' . esc_html($label) . '</span>';
    if ($type === 'textarea') echo '<textarea name="' . esc_attr($name) . '" rows="4">' . esc_textarea($value) . '</textarea>';
    else echo '<input type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '"' . ($type === 'number' ? ' min="0" step="1"' : '') . '>';
    echo '</label>';
}
function aq_info_catalog_table(string $tab): void {
    echo '<div class="aq-info-list-heading"><h3>Catalog reutilizabil</h3><a class="button" href="' . esc_url(aq_info_url($tab, 'new')) . '">Adaugă element</a></div><label class="aq-info-field"><span>Caută elemente</span><input type="search" class="aq-item-search" placeholder="Denumire, slug, subcategorie"></label><div class="aq-info-table-wrap"><table class="widefat striped aq-info-table"><thead><tr><th>Element</th><th>Regim</th><th>Stare</th><th>Acțiune</th></tr></thead><tbody>';
    $found = false;
    foreach (aq_catalog_records() as $item) {
        if (aq_info_item_tab($item['category']) !== $tab) continue;
        $found = true;
        echo '<tr data-catalog-search="' . esc_attr(remove_accents(mb_strtolower($item['name'] . ' ' . $item['slug'] . ' ' . $item['subcategory']))) . '"><td><div class="aq-item-name">' . aq_icon_svg($item['icon']) . '<span><strong>' . esc_html($item['name']) . '</strong><small>' . esc_html(aq_catalog_categories()[$item['category']] . ($item['subcategory'] ? ' · ' . $item['subcategory'] : '')) . '</small></span></div></td><td>' . esc_html(aq_catalog_modes()[$item['mode']] ?? 'De confirmat') . '</td><td>' . ($item['active'] ? 'Activ' : 'Inactiv') . '</td><td><a href="' . esc_url(aq_info_url($tab, $item['uid'])) . '">Editează</a></td></tr>';
    }
    if (!$found) echo '<tr><td colspan="4">Nu există elemente în această secțiune. Nu se activează automat facilități sau servicii.</td></tr>';
    echo '</tbody></table></div>';
}
function aq_info_icon_grid(): void {
    $favorites = aq_info_favorites();
    echo '<div class="aq-icon-filters"><label class="aq-info-field"><span>Căutare RO / EN</span><input type="search" class="aq-icon-search" placeholder="piscină, pool, Wi-Fi..."></label><label class="aq-info-field"><span>Categorie</span><select class="aq-icon-group"><option value="">Toate</option>';
    foreach (['camera' => 'Cameră', 'hotel' => 'Hotel', 'spa' => 'SPA & Piscină', 'restaurant' => 'Restaurant', 'fitness' => 'Fitness', 'transport' => 'Transport', 'acces' => 'Acces & reguli', 'custom' => 'Proprii'] as $key => $label) echo '<option value="' . $key . '">' . esc_html($label) . '</option>';
    echo '</select></label><label><input type="checkbox" class="aq-icon-favorites-only"> Doar favorite</label></div><div class="aq-icon-grid">';
    foreach (aq_icon_library() as $id => $icon) {
        echo '<div class="aq-icon-tile" data-icon-id="' . esc_attr($id) . '" data-icon-group="' . esc_attr($icon['group']) . '" data-icon-search="' . esc_attr(remove_accents(mb_strtolower($icon['keywords'] . ' ' . $icon['name']))) . '"><button type="button" class="aq-choose-icon" data-icon-label="' . esc_attr($icon['name']) . '">' . aq_icon_svg($id) . '<span>' . esc_html($icon['name']) . '</span></button><button type="button" class="aq-favorite-icon" aria-label="Favorit: ' . esc_attr($icon['name']) . '" aria-pressed="' . (in_array($id, $favorites, true) ? 'true' : 'false') . '">' . (in_array($id, $favorites, true) ? '★' : '☆') . '</button></div>';
    }
    echo '</div>';
}
function aq_info_item_form(array $item): void {
    echo '<section class="aq-item-editor"><h3>' . (empty($item['uid']) ? 'Element nou' : 'Editează elementul') . '</h3>';
    if (!empty($item['uid'])) echo '<p class="aq-info-help">ID permanent: <code>' . esc_html($item['uid']) . '</code></p>';
    echo '<div class="aq-info-fields">';
    aq_info_input('catalog_item[name]', 'Denumire', $item['name'] ?? ''); aq_info_input('catalog_item[slug]', 'Slug', $item['slug'] ?? '');
    echo '<label class="aq-info-field"><span>Categorie</span><select name="catalog_item[category]">';
    foreach (aq_catalog_categories() as $key => $label) echo '<option value="' . $key . '" ' . selected($item['category'] ?? 'room', $key, false) . '>' . esc_html($label) . '</option>';
    echo '</select></label>'; aq_info_input('catalog_item[subcategory]', 'Subcategorie', $item['subcategory'] ?? '');
    echo '<label class="aq-info-field"><span>Tip element</span><select name="catalog_item[kind]">';
    foreach (['facility' => 'Dotare / facilitate', 'service' => 'Serviciu', 'policy' => 'Politică'] as $value => $label) echo '<option value="' . $value . '" ' . selected($item['kind'] ?? ($item['category'] === 'services' ? 'service' : ($item['category'] === 'policies' ? 'policy' : 'facility')), $value, false) . '>' . esc_html($label) . '</option>';
    echo '</select></label>';
    echo '<label class="aq-info-field"><span>Regim</span><select name="catalog_item[mode]">';
    foreach (aq_catalog_modes() as $key => $label) echo '<option value="' . $key . '" ' . selected($item['mode'] ?? 'unconfirmed', $key, false) . '>' . esc_html($label) . '</option>';
    echo '</select></label>'; aq_info_input('catalog_item[order]', 'Ordine', $item['order'] ?? 0, 'number');
    echo '</div>'; aq_info_input('catalog_item[description]', 'Descriere', $item['description'] ?? '', 'textarea');
    echo '<div class="aq-info-fields">'; aq_info_input('catalog_item[schedule]', 'Program (unde se aplică)', $item['schedule'] ?? '', 'textarea'); aq_info_input('catalog_item[access]', 'Condiții de acces (unde se aplică)', $item['access'] ?? '', 'textarea'); echo '</div>';
    echo '<div class="aq-item-icon"><input type="hidden" name="catalog_item[icon]" value="' . esc_attr($item['icon'] ?? '') . '"><span id="aq-selected-icon">' . aq_icon_svg($item['icon'] ?? '') . '<span>' . esc_html($item['icon'] ?: 'Fără iconiță') . '</span></span><button type="button" class="button aq-pick-icon">Alege iconița</button><button type="button" class="button-link aq-remove-icon">Elimină iconița</button></div><div class="aq-info-checks">';
    foreach (['active' => 'Element activ', 'room_selectable' => 'Disponibil în selectorul camerelor', 'all_rooms' => 'Se aplică implicit tuturor categoriilor de camere'] as $key => $label) echo '<label><input type="checkbox" name="catalog_item[' . $key . ']" value="1" ' . checked(!empty($item[$key]), true, false) . '> ' . esc_html($label) . '</label>';
    echo '</div><p class="aq-info-help">Inactivarea păstrează elementul și asocierile. Nu configurează sau activează rezervări și plăți.</p></section>';
}
function aq_info_page(): void {
    if (!current_user_can('manage_options')) wp_die('Acces interzis.', '', ['response' => 403]);
    $tab = is_string($_GET['tab'] ?? null) && isset(aq_info_tabs()[$_GET['tab']]) ? $_GET['tab'] : 'general';
    $uid = is_string($_GET['item'] ?? null) ? $_GET['item'] : '';
    $items = aq_catalog_records();
    if ($uid !== '' && $uid !== 'new' && !isset($items[$uid])) wp_die('Element indisponibil.', '', ['response' => 404]);
    $error = get_transient('aq_info_error_' . get_current_user_id()); delete_transient('aq_info_error_' . get_current_user_id());
    $recovery = is_array($error) && empty($error['conflict']) && is_array($error['input'] ?? null) ? $error['input'] : [];
    $general = array_replace((array) get_option('aq_general', []), is_array($recovery['general'] ?? null) ? $recovery['general'] : []);
    $sections = array_replace((array) get_option('aq_hotel_info', []), is_array($recovery['sections'] ?? null) ? $recovery['sections'] : []);
    $favorites = $recovery['favorites'] ?? aq_info_favorites();
    $paymentMethods = aq_info_payment_settings();
    $item = $items[$uid] ?? ['category' => $tab === 'facilities' ? 'room' : (isset(aq_catalog_categories()[$tab]) ? $tab : 'room'), 'mode' => 'unconfirmed', 'active' => false, 'room_selectable' => $tab !== 'policies', 'all_rooms' => false, 'icon' => ''];
    if ($uid && is_array($recovery['catalog_item'] ?? null)) $item = array_replace($item, $recovery['catalog_item']);
    echo '<div class="wrap aq-info"><header class="aq-info-heading"><div><p>Aquarius Hotel</p><h1>Informații hotel</h1><p>Un singur catalog pentru hotel, camere și paginile publice.</p></div><button type="submit" form="aq-hotel-info-form" class="button button-primary">Salvează toate modificările</button></header>';
    if ($error) echo '<div class="notice notice-error" role="alert"><p>' . esc_html($error['message']) . '</p></div>';
    if (isset($_GET['saved'])) echo '<div class="notice notice-success"><p>Modificările au fost salvate.</p></div>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" enctype="multipart/form-data" id="aq-hotel-info-form" data-item-tab="' . esc_attr(aq_info_item_tab($item['category'])) . '">';
    wp_nonce_field('aq_hotel_info_save', 'aq_info_nonce');
    echo '<input type="hidden" name="action" value="aq_hotel_info_save"><input type="hidden" name="aq_info_revision" value="' . esc_attr(aq_info_revision()) . '"><input type="hidden" name="item_uid" value="' . esc_attr($uid) . '"><input type="hidden" name="active_tab" value="' . esc_attr($tab) . '"><input type="hidden" name="icon_favorites" value="' . esc_attr(wp_json_encode($favorites)) . '"><div class="aq-info-layout"><nav class="aq-info-tabs" role="tablist" aria-label="Informații hotel">';
    foreach (aq_info_tabs() as $key => $label) echo '<button type="button" role="tab" id="aq-info-tab-' . $key . '" aria-controls="aq-info-panel-' . $key . '" aria-selected="' . ($tab === $key ? 'true' : 'false') . '" tabindex="' . ($tab === $key ? '0' : '-1') . '" data-info-tab="' . $key . '">' . esc_html($label) . '</button>';
    echo '</nav><div class="aq-info-panels">';
    foreach (aq_info_tabs() as $key => $label) {
        echo '<section role="tabpanel" id="aq-info-panel-' . $key . '" aria-labelledby="aq-info-tab-' . $key . '"' . ($tab !== $key ? ' hidden' : '') . '><h2>' . esc_html($label) . '</h2>';
        if ($key === 'general') {
            echo '<div class="aq-info-fields">';
            foreach (aq_setting_fields() as $field => $fieldLabel) {
                if ($field === 'company_vat_registered') {
                    echo '<label class="aq-info-field"><span>Înregistrat în scopuri de TVA</span><select name="general[company_vat_registered]">';
                    foreach (['' => 'De confirmat', 'yes' => 'Da', 'no' => 'Nu'] as $value => $text) echo '<option value="' . esc_attr($value) . '" ' . selected($general[$field] ?? '', $value, false) . '>' . $text . '</option>';
                    echo '</select></label>';
                } else aq_info_input('general[' . $field . ']', $fieldLabel, $general[$field] ?? '', $field === 'email' ? 'email' : 'text');
            }
            echo '</div><p class="aq-info-help">Datele generale folosesc aceeași sursă ca footerul și pagina Contact. Datele fiscale nu sunt incluse în exportul public al catalogului.</p>';
            echo '<hr><h3>Metode de plată acceptate</h3><p class="aq-info-help">Selectează numai metodele pe care hotelul le poate încasa. Doar opțiunile active apar în footer.</p><div class="aq-info-payments">';
            echo '<input type="hidden" name="payment_settings_present" value="1"><div class="aq-info-checks">';
            foreach (aq_info_payments_catalog() as $id => $paymentLabel) echo '<label><input type="checkbox" name="payment_methods[]" value="' . esc_attr($id) . '" ' . checked(isset($paymentMethods[$id]), true, false) . '> ' . esc_html($paymentLabel) . '</label>';
            echo '</div>';
            foreach ($paymentMethods as $id => $method) {
                if (!str_starts_with((string) $id, 'custom_') || !is_array($method)) continue;
                $field = 'payment_custom[' . $id . ']';
                aq_info_input($field . '[label]', 'Denumire metodă proprie (lasă gol pentru eliminare)', $method['label'] ?? '');
                echo '<label><input type="checkbox" name="' . esc_attr($field . '[active]') . '" value="1" ' . checked(!empty($method['active']), true, false) . '> Afișează ' . esc_html($method['label'] ?? '') . '</label>';
            }
            echo '<label><span>Metodă nouă</span><input type="text" name="payment_custom_label" maxlength="80" placeholder="Ex. Plata în rate"></label></div>';
        } elseif ($key === 'icons') {
            aq_info_icon_grid();
            echo '<section class="aq-item-editor"><h3>Iconiță proprie SVG</h3><p class="aq-info-help">Maximum 128 KB. SVG-ul este verificat la salvare; scripturile, imaginile și referințele externe nu sunt acceptate.</p>';
            aq_info_input('custom_icon_name', 'Denumire iconiță', '');
            echo '<label class="aq-info-field"><span>Fișier SVG</span><input type="file" name="custom_svg" accept="image/svg+xml,.svg"></label></section>';
        } else {
            if (in_array($key, ['spa', 'restaurant', 'fitness', 'policies'], true)) {
                $section = is_array($sections[$key] ?? null) ? $sections[$key] : [];
                echo '<div class="aq-info-fields">'; aq_info_input('sections[' . $key . '][title]', 'Titlu', $section['title'] ?? ''); aq_info_input('sections[' . $key . '][schedule]', 'Program', $section['schedule'] ?? '', 'textarea'); echo '</div>';
                aq_info_input('sections[' . $key . '][description]', 'Descriere / politici', $section['description'] ?? '', 'textarea');
                aq_info_input('sections[' . $key . '][access]', 'Condiții de acces', $section['access'] ?? '', 'textarea');
                echo '<label><input type="checkbox" name="sections[' . $key . '][active]" value="1" ' . checked(!empty($section['active']), true, false) . '> Conținut confirmat, disponibil pentru afișare publică</label><hr>';
            }
            if ($uid && aq_info_item_tab($item['category']) === $key) aq_info_item_form($item);
            aq_info_catalog_table($key);
        }
        echo '</section>';
    }
    echo '</div></div><p id="aq-info-live" role="status" aria-live="polite"></p></form><dialog id="aq-icon-dialog" aria-labelledby="aq-icon-dialog-title"><h2 id="aq-icon-dialog-title">Alege o iconiță</h2><button type="button" class="button aq-close-icon-dialog">Închide</button>';
    aq_info_icon_grid(); echo '</dialog></div>';
}
