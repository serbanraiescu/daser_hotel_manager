<?php
defined('ABSPATH') || exit;
function aq_booking_url(array $args = []): string {
    $url = get_option('permalink_structure')
        ? add_query_arg($args, home_url('/rezervare/'))
        : add_query_arg(['aq_booking' => '1'] + $args, home_url('/'));
    if (isset($args['request'])) return $url . '#cerere';
    if (isset($args['aq_search_ref']) || isset($args['search'])) return $url . '#oferte-rezervare';
    return $url;
}
// Older Aquarius themes call this name while the suite updates component by component.
function aq_booking_preview_url(array $args = []): string {
    return aq_booking_url($args);
}
function aq_booking_is_route(string $request, array $query): bool {
    return trim($request, '/') === 'rezervare' || ($query['aq_booking'] ?? '') === '1';
}
function aq_booking_message(WP_Error $error): string {
    return str_starts_with($error->get_error_code(), 'aq_booking_') ? $error->get_error_message() : aq_channel_public_notice($error)['message'];
}
function aq_booking_form_start(string $operation): void {
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="aq_booking_' . esc_attr($operation) . '">';
    echo '<input type="hidden" name="aq_booking_nonce" value="' . esc_attr(wp_create_nonce('aq_booking_' . $operation)) . '">';
}
function aq_booking_input(string $name, string $label, string $value = '', string $type = 'text', string $attributes = ''): void {
    echo '<label class="aq-booking-field"><span>' . esc_html($label) . '</span><input type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" ' . $attributes . '></label>';
}
function aq_booking_excluded_html(array $offers, bool $open): void {
    if (!$offers) return;
    echo '<details' . ($open ? ' open' : '') . '><summary>De ce unele oferte nu pot fi selectate</summary><ul>';
    foreach (array_slice($offers, 0, 50) as $offer) {
        $limit = (string) ($offer['limit'] ?? '');
        $reason = match ($offer['reason']) {
            'stock' => '5starDesk a raportat stoc zero.',
            'mapping' => 'Categoria returnată de 5starDesk nu a putut fi legată de o categorie Aquarius.',
            'pms_max_adults' => 'Limita maximă de adulți din 5starDesk este ' . $limit . '.',
            'pms_max_total' => 'Limita totală de persoane din 5starDesk este ' . $limit . '.',
            'local_capacity' => 'Capacitatea totală din categoria Aquarius nu permite selecția.',
            'local_max_adults' => 'Limita de adulți din categoria Aquarius nu permite selecția.',
            'local_max_children' => 'Limita de copii din categoria Aquarius nu permite selecția.',
            'pms_ambiguous' => '5starDesk a returnat mai multe planuri eligibile, fără un plan Standard identificabil univoc.',
            'group_inventory' => 'Categoria nu are camere fizice disponibile în inventarul WordPress.',
            'aq_booking_rate_missing' => 'Lipsește tariful acestei categorii în WordPress.',
            'aq_booking_rate_period' => 'Perioada tarifului WordPress nu acoperă toate nopțile sejurului.',
            'aq_booking_child_rule' => 'Verifică regulile WordPress pentru vârstele copiilor din selecție.',
            'aq_booking_adult_rule' => 'Verifică regula WordPress pentru adulții suplimentari.',
            'aq_booking_single_rule' => 'Verifică regula WordPress pentru ocuparea single.',
            'aq_booking_rate_invalid' => 'Verifică tariful din Prețuri și reguli.',
            default => 'Oferta nu a trecut verificarea de eligibilitate.',
        };
        $label = $offer['name'] . ' / ' . $offer['rate_name'] . ' (ID ' . $offer['pms_id'] . ', plan ' . $offer['rate_id'] . ')';
        echo '<li><strong>' . esc_html($label) . '</strong> — ' . esc_html($reason) . '</li>';
    }
    echo '</ul>';
    if (in_array('mapping', array_column($offers, 'reason'), true)) {
        echo '<p><a href="' . esc_url(aq_channel_url('categories')) . '">Asociază categoriile în Channel manager</a></p>';
    }
    foreach ($offers as $offer) {
        if (str_starts_with($offer['reason'], 'aq_booking_')) {
            echo '<p><a href="' . esc_url(aq_pricing_url()) . '">Verifică prețurile și regulile din WordPress</a></p>';
            break;
        }
    }
    if (count($offers) > 50) echo '<p>Sunt afișate primele 50 de oferte excluse.</p>';
    echo '</details>';
}
function aq_booking_page_html(): void {
    if (!current_user_can('manage_options')) return;
    $notice = get_transient('aq_booking_notice_' . get_current_user_id()); delete_transient('aq_booking_notice_' . get_current_user_id());
    echo '<main id="continut" class="aq-booking-test" aria-labelledby="aq-booking-title"><span class="eyebrow">Aquarius Boutique Hotel</span><h1 id="aq-booking-title" class="aq-booking-title">Rezervă sejurul</h1>';
    echo '<p class="aq-control"><a href="' . esc_url(admin_url('admin.php?page=aq-bookings')) . '">Istoric și control trimitere</a> · Trimitere în 5starDesk <strong>' . (aq_booking_live_enabled() ? 'activă' : 'oprită') . '</strong></p>';
    $message = is_array($notice) ? ($notice['message'] ?? '') : $notice;
    if (is_string($message) && $message !== '') echo '<p class="aq-booking-notice" role="status">' . esc_html($message) . '</p>';
    $searchRef = $_GET['aq_search_ref'] ?? $_GET['search'] ?? (isset($_GET['request']) ? '' : ($notice['search_ref'] ?? ''));
    $search = is_string($searchRef) ? aq_booking_event_row($searchRef) : null;
    if (($search['event_type'] ?? '') !== 'search') $search = null;
    $data = $search ? json_decode($search['payload'], true) : [];
    $requestRef = is_string($_GET['request'] ?? null) ? $_GET['request'] : '';
    $row = aq_booking_request_row($requestRef);
    $savedQuote = $row ? json_decode($row['quote'], true) : [];
    $stay = $data['stay'] ?? $savedQuote['stay'] ?? (is_array($notice) ? ($notice['stay'] ?? []) : []);
    echo '<section><h2>Perioadă și persoane</h2>';
    aq_booking_search_form($stay);
    echo '</section>';
    if ($search) {
        $quote = aq_booking_quote($searchRef);
        echo '<section id="oferte-rezervare"><h2>' . (isset($stay['rooms']) ? 'Rezervare de grup' : 'Oferte pentru sejur') . '</h2>';
        if ($search['status'] === 'no_offers') {
            $observed = (int) ($data['observed_count'] ?? 0);
            $emptyText = isset($stay['rooms']) ? 'Nu am găsit o combinație disponibilă pentru toate camerele. Încearcă altă repartizare sau alte date.' :
                ($observed ? 'Nu am găsit o ofertă eligibilă pentru această selecție.' : 'Nu am găsit camere disponibile pentru perioada și persoanele selectate.');
            echo '<p>' . esc_html($emptyText) . '</p>';
            if (!isset($stay['rooms']) && $stay['adults'] >= 2) {
                aq_booking_form_start('search');
                foreach (aq_booking_stay_fields($stay) + ['preferred_rooms' => 2] as $name => $value) {
                    echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '">';
                }
                echo '<button type="submit">Verifică o rezervare de grup în 2 camere</button></form>';
            }
            echo '<p>Oferte primite: ' . esc_html((string) $observed) . ' · selectabile: 0.</p>';
        }
        elseif (is_wp_error($quote)) echo '<p>' . esc_html(aq_booking_message($quote)) . '</p>';
        else {
            aq_booking_checkout_form($searchRef, $quote);
        }
        aq_booking_excluded_html($data['excluded'] ?? [], $search['status'] === 'no_offers');
        echo '</section>';
    } elseif (is_string($searchRef) && $searchRef !== '') {
        echo '<p role="status">Rezultatul acestei căutări nu este disponibil în sesiunea curentă. Repetă verificarea.</p>';
    }
    if ($row) {
        $quote = $savedQuote;
        $statusLabel = match ($row['status']) {
            'local_request' => 'Cerere locală',
            'pms_confirmed' => 'Confirmată în 5starDesk',
            'pms_rejected' => 'Refuzată de 5starDesk',
            'sending', 'needs_reconciliation' => 'Necesită verificare în 5starDesk',
            default => $row['status'],
        };
        echo '<section id="cerere"><h2>Cererea salvată</h2><p><strong>' . esc_html($quote['offer']['name']) . '</strong></p>';
        aq_booking_room_lines($quote['offer']);
        echo '<p>' . esc_html($quote['stay']['checkin'] . ' — ' . $quote['stay']['checkout'] . ' · ' . $quote['stay']['adults'] . ' adulți · ' . count($quote['stay']['ages']) . ' copii') . '</p>';
        echo '<p>Stare: <strong>' . esc_html($statusLabel) . '</strong> · total ' . esc_html(aq_pricing_decimal($quote['payment']['price_cents'] ?? $quote['offer']['price_cents']) . ' ' . $quote['currency']) . '.</p><p>Referință: <code>' . esc_html($row['reference']) . '</code></p>';
        if ($row['pms_id'] !== '') echo '<p>Rezervare confirmată de PMS: ' . esc_html($row['pms_id']) . '. Plata nu este verificată de acest modul.</p>';
        if ($row['status'] === 'sending' || $row['status'] === 'needs_reconciliation') echo '<p role="alert">Rezultatul necesită verificare manuală în 5starDesk. Nu retrimite și nu crea o copie înainte de reconciliere.</p>';
        aq_booking_payment_controls($row, $quote);
        echo '</section>';
    }
    echo '</main>';
}
function aq_booking_settings_revision(): string { return hash('sha256', wp_json_encode(get_option('aq_booking_settings', []))); }
function aq_booking_save_settings(array $input) {
    if (!current_user_can('manage_options')) return aq_booking_error('access');
    global $wpdb;
    $lock = 'aqbooking_settings_' . substr(hash('sha256', $wpdb->prefix), 0, 32);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) return aq_booking_error('busy');
    try {
        wp_cache_delete('aq_booking_settings', 'options');
        if (!is_string($input['revision'] ?? null) || !hash_equals(aq_booking_settings_revision(), $input['revision']) || !in_array($input['enabled'] ?? '', ['0', '1'], true)) return aq_booking_error('conflict');
        $enabled = $input['enabled'] === '1';
        if ($enabled && ($input['confirm_enable'] ?? '') !== '1') return aq_booking_error('confirm');
        if (!$enabled) {
            update_option('aq_booking_settings', ['allow_live_send' => false], false);
            if (aq_booking_live_enabled()) return aq_booking_error('storage');
            $event = aq_booking_event('sending_disabled', 'disabled');
            return is_wp_error($event) ? $event : true;
        }
        $result = aq_booking_atomic(static function () {
            update_option('aq_booking_settings', ['allow_live_send' => true], false);
            if (!aq_booking_live_enabled()) return aq_booking_error('storage');
            return aq_booking_event('sending_enabled', 'enabled');
        });
        if (is_wp_error($result)) { wp_cache_delete('aq_booking_settings', 'options'); update_option('aq_booking_settings', ['allow_live_send' => false], false); return $result; }
        return true;
    } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
}
function aq_booking_admin_page(): void {
    if (!current_user_can('manage_options')) return;
    if (get_option('aq_booking_schema') !== '2') { echo '<div class="wrap"><h1>Rezervări și istoric</h1><p role="alert">Tabelele de istoric nu sunt pregătite. Verifică drepturile bazei de date și reîncarcă administrarea. Trimiterea rămâne blocată.</p></div>'; return; }
    $label = 'Deschide pagina de rezervare';
    echo '<div class="wrap aq-booking-test"><h1>Rezervări și istoric</h1><p><a class="button button-primary" href="' . esc_url(aq_booking_url()) . '">' . esc_html($label) . '</a></p>';
    $notice = get_transient('aq_booking_notice_' . get_current_user_id()); delete_transient('aq_booking_notice_' . get_current_user_id());
    if (is_string($notice)) echo '<p role="status">' . esc_html($notice) . '</p>';
    echo '<section><h2>Control trimitere 5starDesk</h2><p>Stare: <strong>' . (aq_booking_live_enabled() ? 'ACTIVATĂ' : 'DEZACTIVATĂ') . '</strong>. Activarea permite rezervări reale, chiar dacă landingul este activ. Fiecare trimitere necesită confirmare separată. Dezactivarea nu anulează o cerere deja în curs.</p>';
    aq_booking_form_start('settings'); echo '<input type="hidden" name="revision" value="' . esc_attr(aq_booking_settings_revision()) . '"><label><input type="checkbox" name="confirm_enable" value="1"> Înțeleg că activarea permite crearea rezervărilor reale de test.</label><p><button type="submit" name="enabled" value="1">Activează trimiterea</button> <button type="submit" name="enabled" value="0">Dezactivează trimiterea</button></p></form></section>';
    echo '<section><h2>Plată online prin 5starDesk</h2><p>Butonul „Rezervă acum” deschide linkul de plată dacă 5starDesk îl returnează odată cu numărul rezervării. Verifică în proformă dacă solicitarea de plată integrală a fost acceptată.</p>';
    echo '<p>Dacă furnizorul permite configurarea revenirii după plată, adresa este <code>' . esc_html(aq_booking_url(['aq_payment_return' => '1'])) . '</code>.</p><p>Revenirea deschide rezervarea în aceeași sesiune de administrator. Verifică încasarea separat în 5starDesk.</p></section>';
    echo '<section><h2>Istoric recent</h2><p>Toate evenimentele din această etapă sunt marcate <code>is_test=true</code>. „pms_confirmed” înseamnă rezervare creată în PMS; nu înseamnă plată confirmată. „sending” sau „needs_reconciliation” necesită verificare manuală. Nu există ștergere automată a istoricului.</p>';
    global $wpdb;
    $popular = $wpdb->get_results('SELECT checkin,checkout,COUNT(*) AS searches,SUM(status = \'available\') AS available,SUM(status = \'no_offers\') AS no_offers FROM ' . aq_booking_table('events') . " WHERE event_type = 'search' AND checkin IS NOT NULL GROUP BY checkin,checkout ORDER BY searches DESC,checkin ASC LIMIT 10", ARRAY_A);
    echo '<h3>Perioade căutate frecvent — teste administrator</h3><div class="aq-booking-table" tabindex="0" role="region" aria-label="Perioade căutate frecvent"><table class="widefat striped"><thead><tr><th>Check-in</th><th>Check-out</th><th>Căutări</th><th>Cu oferte eligibile</th><th>Fără oferte</th></tr></thead><tbody>';
    foreach ($popular as $period) echo '<tr><td>' . esc_html($period['checkin']) . '</td><td>' . esc_html($period['checkout']) . '</td><td>' . esc_html($period['searches']) . '</td><td>' . esc_html($period['available']) . '</td><td>' . esc_html($period['no_offers']) . '</td></tr>';
    echo '</tbody></table></div>';
    $rows = $wpdb->get_results('SELECT id,reference,created_at,event_type,status,checkin,checkout,adults,children,reservation_ref,payload FROM ' . aq_booking_table('events') . ' ORDER BY id DESC LIMIT 50', ARRAY_A);
    echo '<div class="aq-booking-table" tabindex="0" role="region" aria-label="Istoric rezervări"><table class="widefat striped"><thead><tr><th>ID / UTC</th><th>Eveniment</th><th>Stare</th><th>Sejur</th><th>Camere</th><th>Persoane</th><th>Cerere</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $roomCount = $row['checkin'] ? (int) (json_decode($row['payload'], true)['room_count'] ?? 1) : '—';
        echo '<tr><td>' . esc_html($row['id'] . ' · ' . $row['created_at']) . '</td><td>' . esc_html($row['event_type']) . '</td><td>' . esc_html($row['status']) . '</td><td>' . esc_html(($row['checkin'] ?? '') . ' — ' . ($row['checkout'] ?? '')) . '</td><td>' . esc_html((string) $roomCount) . '</td><td>' . esc_html($row['adults'] . ' adulți / ' . $row['children'] . ' copii') . '</td><td>' . ($row['reservation_ref'] !== '' ? '<a href="' . esc_url(aq_booking_url(['request' => $row['reservation_ref']])) . '">' . esc_html($row['reservation_ref']) . '</a>' : '—') . '</td></tr>';
    }
    echo '</tbody></table></div></section><section><h2>Rapoarte n8n — numai citire</h2><p>Endpoint: <code>' . esc_html(rest_url('aquarius/v1/booking-history')) . '</code></p><p>Folosește un utilizator separat cu rolul „Aquarius rapoarte — numai citire” și o parolă de aplicație WordPress prin HTTPS. Paginare: <code>after_id=0&amp;limit=100</code>; salvează <code>next_after_id</code> numai după procesarea paginii. Sunt disponibile filtrele UTC <code>from</code>, <code>to</code> și <code>is_test</code>. Exportul nu include contactele, vârstele copiilor, cheile sau răspunsurile brute. Fluxul n8n nu este configurat automat.</p></section></div>';
}
add_action('admin_menu', static function (): void { add_submenu_page('aquarius-hotel', 'Rezervări și istoric', 'Rezervări și istoric', 'manage_options', 'aq-bookings', 'aq_booking_admin_page'); }, 20);
foreach (['search', 'submit', 'create', 'send', 'payment', 'settings'] as $operation) add_action('admin_post_aq_booking_' . $operation, static function () use ($operation): void {
    if (!current_user_can('manage_options')) wp_die('Acces interzis.', '', ['response' => 403]);
    check_admin_referer('aq_booking_' . $operation, 'aq_booking_nonce');
    $input = wp_unslash($_POST); $args = [];
    if ($operation === 'search') { $result = aq_booking_search($input); if (!is_wp_error($result)) $args['aq_search_ref'] = $result['reference']; }
    elseif ($operation === 'submit') {
        $result = aq_booking_submit($input);
        if (!is_wp_error($result)) {
            $args['request'] = $result;
            aq_booking_redirect_payment($result);
        } else {
            $ref = $result->get_error_data()['reference'] ?? '';
            if (aq_booking_uuid($ref)) $args['request'] = $ref;
            elseif (aq_booking_uuid($input['search_ref'] ?? null)) $args['aq_search_ref'] = $input['search_ref'];
        }
    }
    elseif ($operation === 'create') {
        $result = aq_booking_create($input);
        if (!is_wp_error($result)) $args['request'] = $result;
        elseif (aq_booking_uuid($input['search_ref'] ?? null)) $args['aq_search_ref'] = $input['search_ref'];
    }
    elseif ($operation === 'settings') $result = aq_booking_save_settings($input);
    else {
        $reference = is_string($input['reference'] ?? null) ? $input['reference'] : '';
        if ($operation === 'payment') {
            aq_booking_redirect_payment($reference);
            $result = new WP_Error('aq_booking_payment_link', 'Linkul de plată nu este disponibil. Verifică mesajul hotelului sau contactează recepția.');
        } else {
            $result = aq_booking_send($reference, ($input['confirm_real'] ?? '') === '1', $input);
            if (!is_wp_error($result)) aq_booking_redirect_payment($reference);
        }
        if (aq_booking_uuid($reference)) $args['request'] = $reference;
        $row = aq_booking_request_row($reference);
        if ($operation === 'send' && is_wp_error($result) && $row) { $quote = json_decode($row['quote'], true); aq_booking_event('send_not_completed', $row['status'], $quote['stay'], $row['search_ref'], $reference, ['public_code' => $result->get_error_code()]); }
    }
    $message = is_wp_error($result) ? aq_booking_message($result) : match ($operation) {
        'search' => isset($result['stay']['rooms'])
            ? sprintf('Rezervare de grup pentru %d camere. Variante disponibile pentru întregul grup: %d.', count($result['stay']['rooms']), $result['offer_count'])
            : sprintf('Oferte primite de la 5starDesk: %d. Oferte selectabile: %d.', $result['observed_count'], $result['offer_count']),
        'create' => 'Cererea locală a fost salvată.',
        'send' => '5starDesk a confirmat crearea rezervării.',
        'submit' => '5starDesk a confirmat crearea rezervării.',
        default => 'Setarea de trimitere a fost salvată.',
    };
    $notice = isset($args['aq_search_ref']) ? ['message' => $message, 'search_ref' => $args['aq_search_ref']] : $message;
    if ($operation === 'search' && is_wp_error($result)) {
        $stay = aq_booking_stay($input);
        if (!is_wp_error($stay)) $notice = ['message' => $message, 'stay' => $stay];
    }
    set_transient('aq_booking_notice_' . get_current_user_id(), $notice, 600);
    wp_safe_redirect($operation === 'settings' ? admin_url('admin.php?page=aq-bookings') : aq_booking_url($args)); exit;
});
function aq_booking_search_assets(): void {
    wp_enqueue_style('aq-booking-search', plugins_url('booking-search.css', __FILE__), [], filemtime(__DIR__ . '/booking-search.css'));
    wp_enqueue_script('aq-booking-search', plugins_url('booking-search.js', __FILE__), [], filemtime(__DIR__ . '/booking-search.js'), true);
}
function aq_booking_route(): void {
    global $wp, $wp_query;
    $legacy = ($_GET['aq_booking_preview'] ?? '') === '1';
    if (!$legacy && !aq_booking_is_route($wp->request, $_GET)) return;
    if (!current_user_can('manage_options')) {
        nocache_headers();
        wp_die('Pagina de rezervare este disponibilă administratorilor autentificați.', '', ['response' => 403]);
    }
    nocache_headers();
    header('X-Robots-Tag: noindex, nofollow', true);
    header('Vary: Cookie', false);
    if (($_GET['aq_payment_return'] ?? '') === '1') {
        $ref = aq_booking_payment_return_ref();
        if ($ref !== '') delete_transient(aq_booking_payment_return_key());
        $message = $ref !== ''
            ? 'Ai revenit la rezervare. Verifică încasarea în 5starDesk înainte de a relua plata.'
            : 'Deschide cererea din istoricul rezervărilor și verifică încasarea în 5starDesk înainte de a relua plata.';
        set_transient('aq_booking_notice_' . get_current_user_id(), $message, 600);
        wp_safe_redirect(aq_booking_url($ref !== '' ? ['request' => $ref] : []), 303);
        exit;
    }
    if ($legacy) {
        $args = [];
        foreach (['aq_search_ref', 'search', 'request'] as $key) {
            if (aq_booking_uuid($_GET[$key] ?? null)) $args[$key] = $_GET[$key];
        }
        wp_safe_redirect(aq_booking_url($args), 302);
        exit;
    }

    $wp_query->is_404 = false;
    $wp_query->is_home = false;
    status_header(200);
    remove_action('template_redirect', 'redirect_canonical');
    add_filter('document_title_parts', static function (array $parts): array {
        $parts['title'] = 'Rezervare';
        return $parts;
    });
    wp_enqueue_style('aq-booking-test', plugins_url('booking.css', __FILE__), [], filemtime(__DIR__ . '/booking.css'));
    aq_booking_search_assets();
    wp_enqueue_script('aq-booking-checkout', plugins_url('booking-checkout.js', __FILE__), ['aq-booking-search'], filemtime(__DIR__ . '/booking-checkout.js'), true);
    add_filter('template_include', static function (string $template): string {
        return locate_template('reservation.php') ?: __DIR__ . '/booking-template.php';
    }, 99);
}
add_action('template_redirect', 'aq_booking_route', 1);
add_action('admin_enqueue_scripts', static function (): void {
    if (($_GET['page'] ?? '') === 'aq-bookings') wp_enqueue_style('aq-booking-test', plugins_url('booking.css', __FILE__), [], filemtime(__DIR__ . '/booking.css'));
});
