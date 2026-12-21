<?php
defined('ABSPATH') || exit;

function aq_admin_labels(string $type, string $name): array {
    [$singular, $search] = [
        'aq_room_type' => ['Categorie de cameră', 'Caută categorii'],
        'aq_physical_room' => ['Cameră fizică', 'Caută camere'],
        'aq_equipment' => ['Dotare cameră', 'Caută dotări'],
        'aq_service' => ['Serviciu', 'Caută servicii'],
    ][$type];
    return ['name' => $name, 'singular_name' => $singular, 'all_items' => $name, 'add_new' => 'Adaugă', 'add_new_item' => 'Adaugă: ' . $singular, 'edit_item' => 'Editează: ' . $singular, 'view_item' => 'Vezi: ' . $singular, 'search_items' => $search, 'not_found' => 'Nu există înregistrări pentru această selecție.', 'not_found_in_trash' => 'Coșul nu conține astfel de înregistrări.'];
}

function aq_admin_room_screen(): bool {
    $screen = get_current_screen();
    return $screen && in_array($screen->post_type, ['aq_room_type', 'aq_physical_room'], true) && in_array($screen->base, ['edit', 'post'], true);
}
add_action('admin_enqueue_scripts', static function (): void {
    if (aq_admin_room_screen()) wp_enqueue_style('aq-hotel-admin', plugins_url('admin.css', __FILE__), [], filemtime(__DIR__ . '/admin.css'));
});
function aq_admin_gallery_summary(int $id): array {
    $rows = get_post_meta($id, '_aq_gallery', true);
    $total = 0; $public = 0;
    foreach (is_array($rows) ? $rows : [] as $row) {
        if (!is_array($row) || empty($row['id']) || !wp_attachment_is_image((int) $row['id'])) continue;
        $total++;
        if (!empty($row['public']) && trim((string) ($row['alt'] ?? '')) !== '') $public++;
    }
    return ['total' => $total, 'public' => $public];
}
function aq_admin_physical_rooms(int $typeId): array {
    static $grouped = null;
    if ($grouped === null) {
        $grouped = [];
        foreach (get_posts(['post_type' => 'aq_physical_room', 'post_status' => ['publish', 'draft', 'pending', 'private', 'future'], 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $room) {
            $parent = (int) get_post_meta($room->ID, '_aq_type_id', true);
            $number = (string) get_post_meta($room->ID, '_aq_number', true);
            if ($parent && $number !== '') $grouped[$parent][] = ['number' => $number, 'status' => $room->post_status];
        }
        foreach ($grouped as &$list) usort($list, static fn($a, $b) => strnatcmp($a['number'], $b['number']));
        unset($list);
    }
    return $grouped[$typeId] ?? [];
}
function aq_admin_room_columns(array $columns): array {
    return ['cb' => $columns['cb'] ?? '<input type="checkbox">', 'aq_photo' => 'Fotografie', 'title' => 'Categorie de cameră', 'aq_capacity' => 'Capacitate maximă', 'aq_units' => 'Camere fizice', 'aq_gallery' => 'Galerie', 'aq_status' => 'Stare'];
}
add_filter('manage_aq_room_type_posts_columns', 'aq_admin_room_columns');
add_filter('manage_aq_physical_room_posts_columns', static function (array $columns): array {
    $columns = aq_admin_room_columns($columns);
    $columns['title'] = 'Cameră'; $columns['aq_capacity'] = 'Categorie'; $columns['aq_units'] = 'Suprafață';
    return $columns;
});
function aq_admin_room_column(string $column, int $id): void {
    $post = get_post($id);
    if (!$post) return;
    $physical = $post->post_type === 'aq_physical_room';
    if ($column === 'aq_photo') {
        $image = get_post_thumbnail_id($id);
        if (!$image) {
            $rows = get_post_meta($id, '_aq_gallery', true);
            foreach (is_array($rows) ? $rows : [] as $row) {
                if (!empty($row['public']) && !empty($row['id']) && wp_attachment_is_image((int) $row['id'])) { $image = (int) $row['id']; break; }
            }
        }
        if ($image) echo '<a class="aq-admin-thumb" href="' . esc_url(get_edit_post_link($id)) . '" aria-label="' . esc_attr('Editează ' . get_the_title($id)) . '">' . wp_get_attachment_image($image, 'thumbnail', false, ['alt' => '']) . '</a>';
        else echo '<span class="aq-no-photo"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><span>Fără foto</span></span>';
    } elseif ($column === 'aq_capacity') {
        if ($physical) {
            $parent = get_post((int) get_post_meta($id, '_aq_type_id', true));
            if ($parent && $parent->post_type === 'aq_room_type') echo '<a href="' . esc_url(get_edit_post_link($parent->ID)) . '">' . esc_html($parent->post_title) . '</a>';
            else echo '<span class="aq-status aq-status-warning">De asociat</span>';
        } else {
            $capacity = get_post_meta($id, '_aq_capacity', true);
            echo $capacity !== '' ? '<strong>' . esc_html($capacity) . ' persoane</strong>' : '<span class="aq-muted">De completat</span>';
            $limits = [];
            foreach (['max_adults' => 'adulți', 'max_children' => 'copii'] as $key => $label) {
                $value = get_post_meta($id, '_aq_' . $key, true);
                if ($value !== '') $limits[] = $value . ' ' . $label;
            }
            if ($limits) echo '<span class="aq-cell-detail">Max. ' . esc_html(implode(' · ', $limits)) . '</span>';
        }
    } elseif ($column === 'aq_units') {
        if ($physical) {
            $area = get_post_meta($id, '_aq_area_m2', true);
            echo $area !== '' ? esc_html($area) . ' m²' : '<span class="aq-muted">Neconfirmată</span>';
        } else {
            $rooms = aq_admin_physical_rooms($id);
            if (!$rooms) { echo '<span class="aq-muted">Nicio cameră asociată</span>'; return; }
            echo '<strong>' . count($rooms) . ' ' . (count($rooms) === 1 ? 'cameră' : 'camere') . '</strong><span class="aq-cell-detail">' . esc_html(implode(', ', array_column($rooms, 'number'))) . '</span>';
            $drafts = count(array_filter($rooms, static fn($room) => $room['status'] !== 'publish'));
            if ($drafts) echo '<span class="aq-cell-detail">' . $drafts . ' nepublicate</span>';
        }
    } elseif ($column === 'aq_gallery') {
        $gallery = aq_admin_gallery_summary($id);
        echo '<strong>' . $gallery['total'] . ' fotografii</strong><span class="aq-cell-detail">' . $gallery['public'] . ' vizibile în galerie</span>';
        if (!$gallery['total']) echo '<span class="aq-status aq-status-warning">De completat</span>';
    } elseif ($column === 'aq_status') {
        $status = get_post_status_object($post->post_status);
        $label = ['publish' => 'Publicată', 'draft' => 'Ciornă', 'pending' => 'În verificare', 'private' => 'Privată', 'future' => 'Programată', 'trash' => 'În coș'][$post->post_status] ?? ($status->label ?? $post->post_status);
        echo '<span class="aq-status ' . ($post->post_status === 'publish' ? 'aq-status-success' : 'aq-status-neutral') . '">' . esc_html($label) . '</span>';
    }
}
foreach (['aq_room_type', 'aq_physical_room'] as $type) add_action('manage_' . $type . '_posts_custom_column', 'aq_admin_room_column', 10, 2);
add_filter('disable_months_dropdown', static fn($disabled, $type) => in_array($type, ['aq_room_type', 'aq_physical_room'], true) ? true : $disabled, 10, 2);
add_action('all_admin_notices', static function (): void {
    if (!aq_admin_room_screen() || get_current_screen()->base !== 'edit') return;
    $physical = get_current_screen()->post_type === 'aq_physical_room';
    echo '<div class="aq-admin-intro"><div><span class="aq-admin-kicker">AQUARIUS HOTEL</span><h2>' . ($physical ? 'Fiecare cameră, cu identitatea ei.' : 'Categoriile tale, dintr-o privire.') . '</h2><p>' . ($physical ? 'Asocieri, fotografii proprii și starea fiecărei camere. O ciornă nu este afișată pe website.' : 'Verifică fotografiile, capacitățile și camerele asociate. Deschide o categorie pentru a o edita.') . '</p></div><a class="button" href="' . esc_url(admin_url('edit.php?post_type=' . ($physical ? 'aq_room_type' : 'aq_physical_room'))) . '">' . ($physical ? 'Vezi categoriile' : 'Vezi camerele fizice') . '</a></div>';
});
function aq_admin_room_field($post, string $key, string $label, string $help = ''): void {
    $value = get_post_meta($post->ID, '_aq_' . $key, true);
    echo '<label class="aq-room-field" for="aq-' . esc_attr($key) . '"><span>' . esc_html($label) . '</span>';
    if ($key === 'type_id') {
        echo '<select id="aq-type_id" name="aq[type_id]"><option value="">Alege categoria</option>';
        foreach (get_posts(['post_type' => 'aq_room_type', 'post_status' => ['publish', 'draft', 'pending', 'private'], 'numberposts' => -1]) as $type) echo '<option value="' . esc_attr($type->ID) . '" ' . selected($value, $type->ID, false) . '>' . esc_html($type->post_title) . '</option>';
        echo '</select>';
    } elseif (in_array($key, ['amenities', 'features', 'seo_description'], true)) {
        echo '<textarea id="aq-' . esc_attr($key) . '" name="aq[' . esc_attr($key) . ']" rows="3">' . esc_textarea($value) . '</textarea>';
    } else {
        $number = in_array($key, ['capacity', 'max_adults', 'max_children', 'area_m2'], true);
        $attributes = $number ? 'type="number" min="' . ($key === 'max_children' ? '0' : ($key === 'area_m2' ? '0.01' : '1')) . '" step="' . ($key === 'area_m2' ? '0.01' : '1') . '"' : 'type="text"';
        if ($key === 'number') $attributes .= ' inputmode="numeric" pattern="[0-9]{1,6}"';
        if ($key === 'stable_id' && $value !== '') $attributes .= ' readonly';
        echo '<input id="aq-' . esc_attr($key) . '" name="aq[' . esc_attr($key) . ']" ' . $attributes . ' value="' . esc_attr($value) . '">';
    }
    if ($help) echo '<small>' . esc_html($help) . '</small>';
    echo '</label>';
}
function aq_admin_room_form($post): void {
    wp_nonce_field('aq_save_room', 'aq_nonce');
    $physical = $post->post_type === 'aq_physical_room';
    echo '<div class="aq-room-form"><p class="aq-form-note">Completează numai informațiile confirmate. Câmpurile necunoscute pot rămâne goale când salvezi o ciornă.</p><h3>' . ($physical ? 'Identitatea camerei' : 'Oaspeți și spațiu') . '</h3><div class="aq-room-fields">';
    if ($physical) {
        aq_admin_room_field($post, 'number', 'Număr cameră', 'Numărul unic al camerei fizice.');
        aq_admin_room_field($post, 'type_id', 'Categoria camerei');
    } else {
        aq_admin_room_field($post, 'capacity', 'Maximum persoane în total');
        aq_admin_room_field($post, 'max_adults', 'Maximum adulți');
        aq_admin_room_field($post, 'max_children', 'Maximum copii');
    }
    aq_admin_room_field($post, 'area_m2', 'Suprafață (m²)', 'Lasă gol dacă suprafața nu este confirmată.');
    echo '</div><h3>' . ($physical ? 'Particularități ale acestei camere' : 'Dotări confirmate') . '</h3>';
    aq_admin_room_field($post, $physical ? 'features' : 'amenities', $physical ? 'Ce o diferențiază' : 'Dotări', 'Scrie câte o dotare pe rând.');
    echo '<details class="aq-advanced"><summary>SEO și identificatori tehnici</summary><div class="aq-room-fields">';
    if (!$physical) aq_admin_room_field($post, 'stable_id', 'Cod permanent Aquarius', 'Codul existent nu se modifică.');
    aq_admin_room_field($post, 'external_id', 'Identificator 5starDesk', 'Opțional. Acest formular nu trimite modificări către PMS.');
    aq_admin_room_field($post, 'seo_title', 'Titlu SEO');
    aq_admin_room_field($post, 'seo_description', 'Descriere SEO');
    echo '</div></details><p class="aq-form-note">Fotografia principală se alege la „Imagine reprezentativă”. Galeria de mai jos aparține exclusiv acestei ' . ($physical ? 'camere.' : 'categorii.') . '</p></div>';
}
