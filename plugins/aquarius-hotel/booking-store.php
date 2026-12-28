<?php
defined('ABSPATH') || exit;

function aq_booking_table(string $kind): string {
    global $wpdb;
    return $wpdb->prefix . ($kind === 'events' ? 'aq_booking_events' : 'aq_booking_requests');
}
function aq_booking_install(): void {
    if (!current_user_can('manage_options') || get_option('aq_booking_schema') === '2') return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $collation = $wpdb->get_charset_collate();
    $events = aq_booking_table('events'); $requests = aq_booking_table('requests');
    dbDelta("CREATE TABLE $events (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        reference varchar(36) NOT NULL,
        created_at datetime NOT NULL,
        actor_id bigint unsigned NOT NULL,
        event_type varchar(40) NOT NULL,
        status varchar(40) NOT NULL,
        search_ref varchar(36) NOT NULL DEFAULT '',
        reservation_ref varchar(36) NOT NULL DEFAULT '',
        checkin date DEFAULT NULL,
        checkout date DEFAULT NULL,
        adults smallint unsigned NOT NULL DEFAULT 0,
        children smallint unsigned NOT NULL DEFAULT 0,
        is_test tinyint unsigned NOT NULL DEFAULT 1,
        payload longtext NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY reference (reference),
        KEY search_ref (search_ref),
        KEY reservation_ref (reservation_ref),
        KEY searched_period (checkin,checkout),
        KEY created_at (created_at)
    ) ENGINE=InnoDB $collation;");
    dbDelta("CREATE TABLE $requests (
        reference varchar(36) NOT NULL,
        search_ref varchar(36) NOT NULL,
        idempotency_key varchar(36) NOT NULL,
        actor_id bigint unsigned NOT NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        status varchar(40) NOT NULL,
        attempted tinyint unsigned NOT NULL DEFAULT 0,
        dispatch_claimed tinyint unsigned NOT NULL DEFAULT 0,
        request_hash varchar(64) NOT NULL,
        quote longtext NOT NULL,
        contact_ciphertext longtext NOT NULL,
        payment_ciphertext longtext NULL,
        crib_count smallint unsigned NOT NULL DEFAULT 0,
        pms_id varchar(20) NOT NULL DEFAULT '',
        PRIMARY KEY  (reference),
        UNIQUE KEY search_ref (search_ref),
        UNIQUE KEY idempotency_key (idempotency_key),
        KEY actor_id (actor_id),
        KEY created_at (created_at)
    ) ENGINE=InnoDB $collation;");
    // Updates never erase history. Only mark ready after both InnoDB tables exist.
    $ready = true;
    foreach ([$events, $requests] as $table) {
        $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $table), ARRAY_A);
        if (!$status || strtoupper($status['Engine']) !== 'INNODB') $ready = false;
    }
    $columns = $wpdb->get_col("SHOW COLUMNS FROM $requests");
    if ($ready && !array_diff(['payment_ciphertext', 'crib_count'], $columns)) {
        update_option('aq_booking_schema', '2', false);
        add_role('aq_booking_reporter', 'Aquarius rapoarte — numai citire', ['read' => true, 'aq_read_booking_reports' => true]);
    }
}
add_action('admin_init', 'aq_booking_install');
function aq_booking_uuid($value): bool {
    return is_string($value) && (bool) preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $value);
}
function aq_booking_error(string $code): WP_Error {
    $messages = [
        'access' => 'Accesul este permis numai administratorilor autentificați.',
        'storage' => 'Istoricul nu a putut fi salvat. Nu continua trimiterea; verifică administrarea.',
        'busy' => 'O verificare este deja în curs. Așteaptă înainte să continui.',
        'expired' => 'Oferta a expirat sau configurația s-a schimbat. Repetă căutarea.',
        'unavailable' => 'Oferta nu mai este disponibilă pentru selecția ta. Repetă căutarea.',
        'price_changed' => 'Tariful din WordPress s-a schimbat. Repetă căutarea și confirmă noul total.',
        'currency' => '5starDesk folosește altă monedă decât tarifele RON din WordPress. Verifică moneda contului înainte de rezervare.',
        'contact' => 'Completează numele, adresa de email și numărul de telefon valide.',
        'confirm' => 'Confirmă explicit crearea rezervării reale de test în 5starDesk.',
        'disabled' => 'Trimiterea în 5starDesk este dezactivată. Cererea rămâne numai locală.',
        'attempted' => 'Această cerere a fost deja trimisă sau necesită reconciliere. Nu o retrimite; verifică în 5starDesk.',
        'conflict' => 'Există deja o cerere pentru această căutare, cu alte date. Reia căutarea.',
        'uncertain' => 'Rezultatul trimiterii este neconfirmat. Verifică manual în 5starDesk înainte de orice rezervare nouă.',
        'rejected' => '5starDesk a refuzat cererea. Verifică rezervarea și configurația în PMS; cererea nu este retrimisă automat.',
    ];
    return new WP_Error('aq_booking_' . $code, $messages[$code] ?? 'Operațiunea nu a putut fi finalizată.');
}
function aq_booking_event(string $type, string $status, array $stay = [], string $search = '', string $reservation = '', array $payload = []) {
    global $wpdb;
    if (get_option('aq_booking_schema') !== '2') return aq_booking_error('storage');
    $reference = wp_generate_uuid4();
    if ($type === 'search') $search = $reference;
    if ($stay) $payload['room_count'] = count($stay['rooms'] ?? [$stay]);
    $ok = $wpdb->insert(aq_booking_table('events'), ['reference' => $reference, 'created_at' => gmdate('Y-m-d H:i:s'), 'actor_id' => get_current_user_id(), 'event_type' => $type, 'status' => $status, 'search_ref' => $search, 'reservation_ref' => $reservation, 'checkin' => $stay['checkin'] ?? null, 'checkout' => $stay['checkout'] ?? null, 'adults' => $stay['adults'] ?? 0, 'children' => count($stay['ages'] ?? []), 'is_test' => 1, 'payload' => wp_json_encode($payload)]);
    return $ok === 1 ? $reference : aq_booking_error('storage');
}
function aq_booking_event_row(string $ref) {
    global $wpdb;
    if (!aq_booking_uuid($ref)) return null;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . aq_booking_table('events') . ' WHERE reference = %s AND actor_id = %d', $ref, get_current_user_id()), ARRAY_A);
}
function aq_booking_request_row(string $ref) {
    global $wpdb;
    if (!aq_booking_uuid($ref)) return null;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . aq_booking_table('requests') . ' WHERE reference = %s AND actor_id = %d', $ref, get_current_user_id()), ARRAY_A);
}
function aq_booking_atomic(callable $work) {
    global $wpdb;
    $wpdb->query('START TRANSACTION');
    try {
        $result = $work();
        if (is_wp_error($result) || $wpdb->last_error || $wpdb->query('COMMIT') === false) throw new RuntimeException('Storage');
        return $result;
    } catch (Throwable $e) { $wpdb->query('ROLLBACK'); return aq_booking_error('storage'); }
}
function aq_booking_contact_cipher(array $contact) {
    if (!function_exists('openssl_encrypt')) return aq_booking_error('storage');
    $iv = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt(wp_json_encode($contact), 'aes-256-gcm', aq_channel_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'aquarius:booking-contact:v1', 16);
    if ($cipher === false) return aq_booking_error('storage');
    return wp_json_encode(['v' => 1, 'iv' => base64_encode($iv), 'tag' => base64_encode($tag), 'data' => base64_encode($cipher)]);
}
function aq_booking_contact_plain(string $stored) {
    $data = json_decode($stored, true);
    if (!is_array($data) || ($data['v'] ?? 0) !== 1 || !function_exists('openssl_decrypt')) return aq_booking_error('storage');
    foreach (['iv', 'tag', 'data'] as $field) if (!is_string($data[$field] ?? null)) return aq_booking_error('storage');
    $iv = base64_decode($data['iv'], true); $tag = base64_decode($data['tag'], true); $cipher = base64_decode($data['data'], true);
    if ($iv === false || strlen($iv) !== 12 || $tag === false || strlen($tag) !== 16 || $cipher === false) return aq_booking_error('storage');
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', aq_channel_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'aquarius:booking-contact:v1');
    $contact = $plain === false ? null : json_decode($plain, true);
    return is_array($contact) ? $contact : aq_booking_error('storage');
}
