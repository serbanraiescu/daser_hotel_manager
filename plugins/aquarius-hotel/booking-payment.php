<?php
defined('ABSPATH') || exit;

// Only the WordPress quote determines amounts. The external checkout decides the actual charge.
function aq_booking_payment_breakdown(array $stay, array $offer, string $choice, int $count, string $exclude = '') {
    if ($choice === 'full') return new WP_Error('aq_booking_full', 'Plata integrală nu este disponibilă momentan. 5starDesk generează avansul primei nopți.');
    if (!in_array($choice, ['deposit', 'full'], true)) return aq_booking_error('confirm');
    $option = $count ? (aq_booking_crib_options($stay, $exclude)[$count] ?? null) : null;
    if ($count && !$option) return new WP_Error('aq_booking_crib', 'Pătuțul de bebeluș nu mai este disponibil pentru întregul sejur. Reia căutarea.');
    $lines = [];
    foreach ($offer['rooms'] ?? [$offer] as $i => $room) {
        $extra = $option['amounts'][$i] ?? 0;
        $lines[] = ['price_cents' => $room['price_cents'] + $extra, 'crib_count' => $option['counts'][$i] ?? 0, 'crib_cents' => $extra];
    }
    $total = array_sum(array_column($lines, 'price_cents'));
    if ($total !== $offer['price_cents'] + ($option['total_cents'] ?? 0) || array_sum(array_column($lines, 'crib_count')) !== $count) return aq_booking_error('price_changed');
    if ($choice === 'full' && $total === 0) return new WP_Error('aq_booking_free', 'Pentru un sejur gratuit nu este necesară plata integrală.');
    return ['payment_choice' => $choice, 'crib_count' => $count, 'crib_cents' => $option['total_cents'] ?? 0, 'price_cents' => $total, 'lines' => $lines];
}

function aq_booking_payment_event(array $quote): array {
    $breakdown = $quote['payment'];
    return ['category' => $quote['offer']['category'], 'price_cents' => $breakdown['price_cents'], 'currency' => $quote['currency'],
        'payment_choice' => $breakdown['payment_choice'], 'crib_count' => $breakdown['crib_count']];
}

function aq_booking_payment_confirmations(array $quote, array $input) {
    if (empty($quote['payment'])) return aq_booking_error('expired');
    if ($quote['payment']['payment_choice'] === 'full') return new WP_Error('aq_booking_full', 'Solicitarea de plată integrală nu este disponibilă. Reia căutarea cu plata avansului.');
    if ($quote['payment']['payment_choice'] === 'full' && ($input['confirm_full'] ?? '') !== '1') {
        return new WP_Error('aq_booking_full', 'Confirmă testul de plată integrală și verifică suma afișată înainte de a plăti.');
    }
    if ($quote['payment']['crib_count'] && ($input['confirm_crib'] ?? '') !== '1') {
        return new WP_Error('aq_booking_crib_confirm', 'Confirmă cu recepția că pătuțurile de bebeluș sunt libere pentru fiecare noapte, inclusiv în rezervările din alte canale.');
    }
    return true;
}

// Serialise all crib claims across requests. The persisted sending status holds inventory
// before the PMS call. Ambiguous writes keep it held until reception reconciles them.
function aq_booking_claim_inventory(string $reference, array $quote, callable $claim) {
    global $wpdb;
    $payment = $quote['payment'];
    $lock = 'aqcribs_' . substr(hash('sha256', $wpdb->prefix), 0, 40);
    $needsLock = $payment['crib_count'] > 0;
    if ($needsLock && (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) return aq_booking_error('busy');
    try {
        $fresh = aq_booking_payment_breakdown($quote['stay'], $quote['offer'], $payment['payment_choice'], $payment['crib_count'], $reference);
        if (is_wp_error($fresh)) return $fresh;
        if ($fresh !== $payment) return aq_booking_error('price_changed');
        if (time() >= $quote['expires_at'] || !hash_equals(aq_booking_current_revision(), $quote['revision'])) return aq_booking_error('expired');
        return aq_booking_atomic($claim);
    } finally {
        if ($needsLock) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function aq_booking_payment_destination(string $reference): string {
    if (!current_user_can('manage_options')) return '';
    $row = aq_booking_request_row($reference);
    if (!$row || $row['status'] !== 'pms_confirmed' || !$row['pms_id']) return '';
    return aq_booking_open_link($reference, (string) ($row['payment_ciphertext'] ?? ''));
}

function aq_booking_payment_return_key(): string {
    return 'aq_payment_' . hash('sha256', get_current_user_id() . '|' . wp_get_session_token());
}

// This pointer restores the receipt only. No return URL parameter proves payment.
function aq_booking_remember_payment(string $reference): void {
    $key = aq_booking_payment_return_key();
    $refs = (array) get_transient($key);
    $refs[$reference] = time() + HOUR_IN_SECONDS;
    set_transient($key, array_filter($refs, static fn($until) => $until > time()), HOUR_IN_SECONDS);
}

function aq_booking_payment_return_ref(): string {
    if (!current_user_can('manage_options')) return '';
    $refs = array_filter((array) get_transient(aq_booking_payment_return_key()), static fn($until) => $until > time());
    if (count($refs) !== 1) return '';
    $ref = (string) array_key_first($refs);
    $row = aq_booking_request_row($ref);
    return ($row['status'] ?? '') === 'pms_confirmed' ? $ref : '';
}

function aq_booking_redirect_payment(string $reference): void {
    $url = aq_booking_payment_destination($reference);
    if ($url === '' || wp_sanitize_redirect($url) !== $url) return;
    aq_booking_remember_payment($reference);
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    // Redirect only to a validated, exact host from an authenticated PMS response.
    if (wp_redirect($url, 303, 'Aquarius')) exit;
}

function aq_booking_payment_controls(array $row, array $quote): void {
    $payment = $quote['payment'] ?? null;
    $confirmed = $row['status'] === 'pms_confirmed';
    if ($payment) {
        echo '<div class="aq-payment-box">';
        if ($payment['crib_count']) {
            echo '<p>Pătuț bebeluș × ' . (int) $payment['crib_count'] . ' · ' . esc_html(aq_pricing_decimal($payment['crib_cents'])) . ' RON inclus în total.</p>';
        }
        echo '<p>Opțiune aleasă · <strong>' . ($payment['payment_choice'] === 'full' ? 'Plată integrală' : 'Avans conform proformei 5starDesk') . '</strong></p>';
        echo '<p>Totalul include cazarea și pătuțurile selectate. Verifică suma pe pagina de plată înainte de a autoriza tranzacția.</p></div>';
    }
    if ($confirmed) {
        if (!empty($row['payment_ciphertext']) && aq_booking_payment_destination($row['reference'])) {
            aq_booking_form_start('payment');
            echo '<input type="hidden" name="reference" value="' . esc_attr($row['reference']) . '"><button type="submit">Deschide pagina de plată</button></form>';
            echo '<p>Dacă ai plătit deja, nu repeta plata. Confirmarea încasării se verifică în 5starDesk.</p>';
        } else {
            echo '<p role="status">Rezervarea există deja. Nu avem un link de plată verificabil. Verifică mesajul de la hotel sau contactează recepția. Nu crea o altă rezervare.</p>';
        }
        return;
    }
    if ($row['status'] !== 'local_request') return;
    if (!$payment || ($quote['expires_at'] ?? 0) <= time()) {
        echo '<p>Oferta a expirat. Verifică din nou disponibilitatea.</p>';
        return;
    }
    aq_booking_form_start('send');
    echo '<input type="hidden" name="reference" value="' . esc_attr($row['reference']) . '">';
    if ($payment['crib_count']) {
        echo '<label class="aq-check"><input type="checkbox" name="confirm_crib" value="1" required>Am verificat cu recepția și sunt disponibile toate pătuțurile pentru întregul sejur, inclusiv după verificarea celorlalte canale.</label>';
    }
    if ($payment['payment_choice'] === 'full') {
        echo '<label class="aq-check"><input type="checkbox" name="confirm_full" value="1" required>Confirm testarea solicitării integrale. 5starDesk poate emite în continuare o proformă de avans. Dacă suma diferă de total, opresc plata.</label>';
    }
    echo '<label class="aq-check"><input type="checkbox" name="confirm_real" value="1" required>Confirm crearea unei rezervări reale în 5starDesk și deschiderea paginii de plată, dacă există un link valid.</label>';
    echo '<button type="submit"' . (!aq_booking_live_enabled() ? ' disabled' : '') . '>Rezervă acum</button></form>';
    if (!aq_booking_live_enabled()) echo '<p>Trimiterea este oprită în Rezervări și istoric.</p>';
}
