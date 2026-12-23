<?php
defined('ABSPATH') || exit;

function aq_catalog_seed_manifest() {
    $data = json_decode((string) file_get_contents(__DIR__ . '/data/facilities-aquarius.json'), true);
    if (!is_array($data) || ($data['schema_version'] ?? null) !== 1 || !is_array($data['items'] ?? null)) return new WP_Error('aq_seed_manifest', 'Lista facilităților nu a putut fi citită.');
    return $data;
}
function aq_catalog_seed_name(string $name): string { return sanitize_title(remove_accents(mb_strtolower(trim($name)))); }
function aq_catalog_seed_match(array $input, array $items): string {
    $names = array_map('aq_catalog_seed_name', array_merge([$input['name']], $input['aliases'] ?? []));
    // Reuse existing records, including inactive records. Never reactivate an owner's choice.
    uasort($items, static fn($a, $b) => ($b['active'] <=> $a['active']) ?: ($a['post_id'] <=> $b['post_id']));
    foreach ($items as $uid => $item) {
        if (get_post_meta($item['post_id'], '_aqc_seed_key', true) === $input['key']) return $uid;
        $candidates = [$item['name']];
        $source = get_post((int) get_post_meta($item['post_id'], '_aqc_source_id', true));
        if ($source && in_array($source->post_type, ['aq_equipment', 'aq_service'], true)) $candidates[] = $source->post_title;
        foreach ($candidates as $name) if (in_array(aq_catalog_seed_name($name), $names, true)) return $uid;
    }
    return '';
}
function aq_catalog_seed() {
    if (!current_user_can('manage_options')) return new WP_Error('aq_seed_access', 'Acces interzis.');
    if (get_option('aq_catalog_version') !== '1') return new WP_Error('aq_seed_migration', 'Finalizează mai întâi migrarea catalogului.');
    $saved = get_option('aq_facilities_seed_state', []);
    if (is_array($saved) && ($saved['version'] ?? 0) === 1) return $saved;
    $manifest = aq_catalog_seed_manifest();
    if (is_wp_error($manifest)) return $manifest;
    global $wpdb;
    $lock = 'aqc_' . substr(hash('sha256', DB_NAME . $wpdb->prefix), 0, 40);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) return new WP_Error('aq_seed_busy', 'Catalogul este actualizat în altă fereastră. Reîncarcă pagina.');
    $wpdb->query('START TRANSACTION');
    try {
        // Check again under the same lock used by migration and the central editor.
        wp_cache_delete('aq_facilities_seed_state', 'options');
        wp_cache_delete('notoptions', 'options');
        $saved = get_option('aq_facilities_seed_state', []);
        if (is_array($saved) && ($saved['version'] ?? 0) === 1) { $wpdb->query('COMMIT'); return $saved; }
        $items = aq_catalog_records();
        $report = ['version' => 1, 'added' => 0, 'reused' => 0, 'review' => 0, 'map' => []];
        foreach ($manifest['items'] as $input) {
            if (!is_array($input) || !is_string($input['key'] ?? null) || !preg_match('/^[a-z0-9-]{1,80}$/D', $input['key']) || isset($report['map'][$input['key']])) throw new RuntimeException('Invalid seed key');
            $uid = aq_catalog_seed_match($input, $items);
            if ($uid !== '') {
                $report['map'][$input['key']] = $uid; $report['reused']++;
                continue;
            }
            $data = aq_catalog_validate_item($input);
            if (is_wp_error($data)) throw new RuntimeException('Invalid seed record');
            $id = aq_catalog_store($data);
            if (is_wp_error($id)) throw new RuntimeException('Seed storage failed');
            $provenance = $input['provenance'];
            update_post_meta($id, '_aqc_seed_key', $input['key']);
            update_post_meta($id, '_aqc_seed_provenance', wp_slash($provenance));
            if (get_post_meta($id, '_aqc_seed_key', true) !== $input['key'] || get_post_meta($id, '_aqc_seed_provenance', true) !== $provenance) throw new RuntimeException('Seed provenance failed');
            $uid = $data['uid']; $items[$uid] = $data + ['post_id' => $id];
            $report['map'][$input['key']] = $uid; $report['added']++;
            if (!$data['active']) $report['review']++;
        }
        update_option('aq_facilities_seed_state', $report, false);
        if (get_option('aq_facilities_seed_state') !== $report || $wpdb->last_error) throw new RuntimeException('Seed state failed');
        $wpdb->query('COMMIT');
        aq_cache_invalidate();
        return $report;
    } catch (Throwable $error) {
        $wpdb->query('ROLLBACK'); wp_cache_flush();
        return new WP_Error('aq_seed_save', 'Facilitățile nu au fost completate. Datele existente sunt păstrate; reîncarcă pagina pentru a reîncerca.');
    } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
}
function aq_catalog_seed_admin(): void {
    if (!current_user_can('manage_options') || get_option('aq_catalog_version') !== '1' || (get_option('aq_facilities_seed_state', [])['version'] ?? 0) === 1) return;
    // On fresh installations, let the initial inventory/service import run first.
    if (!get_posts(['post_type' => 'aq_room_type', 'post_status' => ['publish', 'draft', 'private', 'pending', 'future'], 'numberposts' => 1, 'fields' => 'ids'])) return;
    $result = aq_catalog_seed();
    add_action('admin_notices', static function () use ($result): void {
        if (is_wp_error($result)) echo '<div class="notice notice-error"><p>' . esc_html($result->get_error_message()) . '</p></div>';
        else echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf('Catalog Aquarius completat: %d elemente adăugate, %d existente păstrate. %d elemente din arhivă sunt inactive, pentru revizuire. Piscina exterioară este marcată doar pentru sezonul de vară.', $result['added'], $result['reused'], $result['review'])) . ' <a href="' . esc_url(aq_info_url('facilities')) . '">Deschide Informații hotel</a>.</p></div>';
    });
}
add_action('admin_init', 'aq_catalog_seed_admin', 20);
