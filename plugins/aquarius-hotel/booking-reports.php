<?php
defined('ABSPATH') || exit;

function aq_booking_reports_allowed(): bool {
    return current_user_can('manage_options') || current_user_can('aq_read_booking_reports');
}
function aq_booking_history(array $query = []) {
    if (!aq_booking_reports_allowed()) return new WP_Error('aq_booking_access', 'Acces interzis.', ['status' => 403]);
    global $wpdb;
    $after = $query['after_id'] ?? '0'; $limit = $query['limit'] ?? '100';
    if (!is_string($after) || !preg_match('/^[0-9]{1,18}$/D', $after) || !is_string($limit) || !preg_match('/^[0-9]{1,3}$/D', $limit) || (int) $limit < 1 || (int) $limit > 200) return new WP_Error('aq_booking_query', 'Cursor sau limită invalidă.', ['status' => 400]);
    if (get_option('aq_booking_schema') !== '2') return aq_booking_error('storage');
    $where = 'id > %d'; $args = [(int) $after];
    foreach (['from' => '>=', 'to' => '<='] as $name => $comparison) {
        if (!isset($query[$name]) || $query[$name] === '') continue;
        $date = is_string($query[$name]) ? aq_channel_calendar_date($query[$name]) : new WP_Error('invalid');
        if (is_wp_error($date) || $date !== $query[$name]) return new WP_Error('aq_booking_query', 'Folosește date ISO pentru intervalul UTC.', ['status' => 400]);
        $where .= " AND created_at $comparison %s"; $args[] = $date . ($name === 'from' ? ' 00:00:00' : ' 23:59:59');
    }
    if (isset($query['is_test']) && $query['is_test'] !== '') {
        if (!in_array($query['is_test'], ['0', '1'], true)) return new WP_Error('aq_booking_query', 'Filtru test invalid.', ['status' => 400]);
        $where .= ' AND is_test = %d'; $args[] = (int) $query['is_test'];
    }
    $args[] = (int) $limit + 1;
    $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . aq_booking_table('events') . " WHERE $where ORDER BY id ASC LIMIT %d", ...$args), ARRAY_A);
    if ($wpdb->last_error) return aq_booking_error('storage');
    $more = count($rows) > (int) $limit; $rows = array_slice($rows, 0, (int) $limit); $items = [];
    foreach ($rows as $row) {
        $item = array_intersect_key($row, array_flip(['id', 'reference', 'event_type', 'status', 'search_ref', 'reservation_ref', 'checkin', 'checkout']));
        $item['occurred_at'] = str_replace(' ', 'T', $row['created_at']) . 'Z';
        $item['adults'] = (int) $row['adults']; $item['children'] = (int) $row['children']; $item['is_test'] = $row['is_test'] === '1';
        $payload = json_decode($row['payload'], true);
        if ($row['checkin'] !== null) $item['room_count'] = (int) ($payload['room_count'] ?? 1);
        if (is_array($payload)) foreach (['category', 'price_cents', 'currency', 'pms_id', 'payment_status', 'offer_count', 'observed_count', 'public_code'] as $key) if (isset($payload[$key]) && is_scalar($payload[$key])) $item[$key] = $payload[$key];
        if (isset($item['price_cents'])) $item['price_cents'] = (string) $item['price_cents'];
        if (in_array($payload['payment_choice'] ?? null, ['full','deposit'], true)) $item['payment_choice'] = $payload['payment_choice'];
        if (isset($payload['crib_count'])) $item['crib_count'] = (int) $payload['crib_count'];
        $items[] = $item;
    }
    return ['schema_version' => 1, 'timezone' => 'UTC', 'items' => $items, 'next_after_id' => $items ? (string) end($items)['id'] : $after, 'has_more' => $more];
}
add_action('rest_api_init', static function (): void {
    register_rest_route('aquarius/v1', '/booking-history', [
        'methods' => 'GET', 'permission_callback' => 'aq_booking_reports_allowed',
        'callback' => static function (WP_REST_Request $request) {
            $result = aq_booking_history($request->get_query_params());
            if (is_wp_error($result)) return $result;
            $response = new WP_REST_Response($result);
            $response->header('Cache-Control', 'private, no-store');
            $response->header('X-Robots-Tag', 'noindex, nofollow');
            return $response;
        },
    ]);
});
