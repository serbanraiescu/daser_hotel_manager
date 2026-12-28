<?php
defined('ABSPATH') || exit;
function aq_booking_terms_install(): void {
    if (!current_user_can('manage_options') || get_option('aq_booking_terms_page')) return;
    $existing = get_page_by_path('termeni-rezervare');
    if ($existing) { update_option('aq_booking_terms_page', $existing->ID, false); return; }
    $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'draft', 'post_name' => 'termeni-rezervare',
        'post_title' => 'Termeni și condiții de rezervare și anulare',
        'post_content' => '<h2>Schiță pentru verificarea hotelului</h2><p>Document în pregătire. Condițiile comerciale trebuie completate și aprobate înainte de publicare.</p><h2>Rezervarea și confirmarea</h2><p>De completat de hotel cu momentul confirmării, atribuirea camerelor și condițiile rezervărilor de grup.</p><h2>Tarife și plată</h2><p>De completat cu serviciile incluse, taxele, avansul, termenele de plată și opțiunile acceptate.</p><h2>Modificare, anulare și neprezentare</h2><p>De completat cu termenele, penalitățile, condițiile de rambursare și modalitatea de solicitare.</p><h2>Copii și pătuțuri</h2><p>De completat cu vârstele, tarifele și condițiile de disponibilitate.</p><h2>Sosire, plecare și contact</h2><p>De completat cu programul, datele operatorului și contactul pentru solicitări.</p>'], true);
    if (!is_wp_error($id) && $id) update_option('aq_booking_terms_page', $id, false);
}
add_action('admin_init', 'aq_booking_terms_install');
function aq_booking_terms(): array {
    $id = (int) get_option('aq_booking_terms_page');
    if (!$id) return [];
    $post = get_post($id);
    if (!$post || $post->post_type !== 'page' || !in_array($post->post_status, ['draft', 'publish'], true)) return [];
    return ['id' => $id, 'revision' => hash('sha256', $post->post_content . $post->post_title . $post->post_status),
        'draft' => $post->post_status !== 'publish',
        'url' => $post->post_status === 'publish' ? get_permalink($id) : get_preview_post_link($id)];
}
function aq_booking_submit(array $input) {
    if (!current_user_can('manage_options')) return aq_booking_error('access');
    if (!is_scalar($input['cots'] ?? '0')) return aq_booking_error('confirm');
    $terms = aq_booking_terms();
    if (!$terms || ($input['reviewed'] ?? '') !== '1' || !is_string($input['terms_revision'] ?? null) ||
        !hash_equals($terms['revision'], $input['terms_revision'])) return new WP_Error('aq_booking_terms', 'Consultă și acceptă termenii actuali înainte de rezervare.');
    if (!aq_booking_live_enabled()) return aq_booking_error('disabled');
    if (($input['confirm_real'] ?? '') !== '1') return aq_booking_error('confirm');
    if (($input['pay_full'] ?? '') === '1') return new WP_Error('aq_booking_full', 'Plata integrală nu este disponibilă momentan. Alege plata avansului.');
    if ((int) ($input['cots'] ?? 0) > 0 && ($input['confirm_crib'] ?? '') !== '1') return new WP_Error('aq_booking_crib_confirm', 'Confirmă disponibilitatea pătuțurilor cu recepția.');
    $ref = aq_booking_create($input);
    if (is_wp_error($ref)) return $ref;
    $row = aq_booking_request_row($ref);
    if ($row['status'] === 'pms_confirmed') return $ref;
    $sent = aq_booking_send($ref, true, $input);
    if (is_wp_error($sent)) $sent->add_data(['reference' => $ref]);
    return $sent;
}
function aq_booking_nightly(int $total, array $stay): string {
    $nights = max(1, (int) (new DateTimeImmutable($stay['checkin']))->diff(new DateTimeImmutable($stay['checkout']))->days);
    $average = intdiv($total, $nights);
    if (($total % $nights) * 2 >= $nights) $average++;
    return aq_pricing_decimal($average) . ' RON / noapte în medie · ' . $nights . ($nights === 1 ? ' noapte' : ' nopți');
}
