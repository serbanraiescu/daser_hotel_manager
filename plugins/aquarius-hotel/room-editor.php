<?php
defined('ABSPATH') || exit;

function aq_editor_type(string $type): bool { return in_array($type, ['aq_room_type', 'aq_physical_room'], true); }
function aq_editor_url(int $id = 0, string $type = 'aq_room_type'): string {
    return add_query_arg($id ? ['page' => 'aq-room-editor', 'post' => $id] : ['page' => 'aq-room-editor', 'aq_type' => $type], admin_url('admin.php'));
}
add_action('admin_menu', static function (): void {
    // A standalone hidden admin page has a stable admin_page_* hook even when
    // WordPress rewrites the hotel menu parent to its first post-type submenu.
    add_submenu_page('', 'Editor camere Aquarius', 'Editor camere', 'edit_posts', 'aq-room-editor', 'aq_editor_page');
}, 50);
add_action('admin_init', static function (): void {
    // Normalize bookmarked 1.3.0 creation links before WordPress dispatches them.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || ($_GET['page'] ?? '') !== 'aq-room-editor' || !isset($_GET['post_type']) || !is_string($_GET['post_type']) || !aq_editor_type($_GET['post_type'])) return;
    $url = aq_editor_url(absint($_GET['post'] ?? 0), $_GET['post_type']);
    wp_safe_redirect($url); exit;
});
add_filter('parent_file', static fn($parent) => ($_GET['page'] ?? '') === 'aq-room-editor' ? 'aquarius-hotel' : $parent);
add_filter('submenu_file', static function ($submenu) {
    if (($_GET['page'] ?? '') !== 'aq-room-editor') return $submenu;
    $post = get_post(absint($_GET['post'] ?? 0));
    $type = $post ? $post->post_type : sanitize_key($_GET['aq_type'] ?? 'aq_room_type');
    return aq_editor_type($type) ? 'edit.php?post_type=' . $type : $submenu;
});
add_filter('get_edit_post_link', static function ($url, $id, $context) {
    $post = get_post($id);
    return $post && aq_editor_type($post->post_type) ? aq_editor_url((int) $id) : $url;
}, 10, 3);
add_action('load-post.php', static function (): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || ($_GET['action'] ?? 'edit') !== 'edit') return;
    $post = get_post(absint($_GET['post'] ?? 0));
    if ($post && aq_editor_type($post->post_type) && current_user_can('edit_post', $post->ID)) {
        wp_safe_redirect(aq_editor_url($post->ID)); exit;
    }
});
add_action('load-post-new.php', static function (): void {
    $type = sanitize_key($_GET['post_type'] ?? '');
    if (aq_editor_type($type) && current_user_can(get_post_type_object($type)->cap->create_posts)) { wp_safe_redirect(aq_editor_url(0, $type)); exit; }
});
add_action('admin_enqueue_scripts', static function (): void {
    if (($_GET['page'] ?? '') !== 'aq-room-editor') return;
    wp_enqueue_media();
    wp_enqueue_style('aq-hotel-admin', plugins_url('admin.css', __FILE__), [], filemtime(__DIR__ . '/admin.css'));
    wp_enqueue_style('aq-room-editor', plugins_url('room-editor.css', __FILE__), [], filemtime(__DIR__ . '/room-editor.css'));
    wp_enqueue_script('aq-admin', plugins_url('admin.js', __FILE__), ['jquery', 'jquery-ui-sortable'], filemtime(__DIR__ . '/admin.js'), true);
    wp_enqueue_script('aq-room-editor', plugins_url('room-editor.js', __FILE__), ['aq-admin'], filemtime(__DIR__ . '/room-editor.js'), true);
});

function aq_editor_revision(WP_Post $post): string {
    $meta = [];
    foreach (array_keys(aq_fields($post->post_type)) as $key) $meta[$key] = get_post_meta($post->ID, '_aq_' . $key, true);
    return hash('sha256', wp_json_encode([$post->post_title, $post->post_content, $post->post_excerpt, $post->post_status, $post->post_modified_gmt, $meta, get_post_meta($post->ID, '_aq_gallery', true), get_post_thumbnail_id($post), get_post_meta($post->ID, '_aq_catalog_selected', true), get_post_meta($post->ID, '_aq_catalog_excluded', true)]));
}
function aq_editor_validate(WP_Post $post, array $request) {
    $fail = static fn($message, $tab = 'overview') => new WP_Error('aq_editor_validation', $message, ['tab' => $tab]);
    if (!is_array($request['aq'] ?? null) || (string) ($request['aq_gallery_present'] ?? '') !== '1') return $fail('Formularul este incomplet. Reîncarcă pagina înainte de salvare.');
    $title = $request['post_title'] ?? $post->post_title;
    if (!is_string($title) || trim(sanitize_text_field($title)) === '') return $fail('Completează denumirea.');
    $status = $request['post_status'] ?? $post->post_status;
    $allowed = ['draft', 'pending', 'publish', 'private'];
    if ($post->post_status === 'future') $allowed[] = 'future';
    if (!is_string($status) || !in_array($status, $allowed, true)) return $fail('Starea de publicare nu este validă.');
    if (in_array($status, ['publish', 'private', 'future'], true) && !current_user_can(get_post_type_object($post->post_type)->cap->publish_posts)) return $fail('Nu ai dreptul să publici această înregistrare.');
    $fields = [];
    foreach (aq_fields($post->post_type) as $key => $label) {
        $value = $request['aq'][$key] ?? get_post_meta($post->ID, '_aq_' . $key, true);
        if (in_array($key, ['amenities', 'features'], true) && get_option('aq_catalog_version') === '1') { $fields[$key] = get_post_meta($post->ID, '_aq_' . $key, true); continue; }
        if (!is_scalar($value)) return $fail('Valoare invalidă: ' . $label);
        $value = in_array($key, ['amenities', 'features'], true) ? sanitize_textarea_field($value) : sanitize_text_field($value);
        if (in_array($key, ['capacity', 'max_adults', 'max_children', 'type_id'], true) && $value !== '' && !ctype_digit($value)) return $fail('Introdu un număr întreg pentru ' . $label . '.', 'capacity');
        if ($key === 'area_m2' && $value !== '' && (!preg_match('/^\d+(?:\.\d+)?$/D', $value) || !preg_match('/[1-9]/', $value))) return $fail('Suprafața trebuie să fie un număr pozitiv.', 'capacity');
        $fields[$key] = $value;
    }
    $published = in_array($status, ['publish', 'private', 'future'], true);
    if ($post->post_type === 'aq_room_type') {
        $old = get_post_meta($post->ID, '_aq_stable_id', true);
        $stable = $fields['stable_id'];
        if (($stable !== '' && !preg_match('/^aq-room-0[1-6]$/D', $stable)) || ($old !== '' && $old !== $stable)) return $fail('Codul permanent Aquarius nu poate fi modificat.', 'seo');
        if ($published && $stable === '') return $fail('Completează codul permanent înainte de publicare.', 'seo');
        $key = 'stable_id'; $value = $stable;
    } else {
        $number = $fields['number'];
        if ($number !== '' && !preg_match('/^[0-9]{1,6}$/D', $number)) return $fail('Numărul camerei trebuie să conțină între una și șase cifre.');
        $parent = get_post((int) $fields['type_id']);
        if (($fields['type_id'] !== '' && (!$parent || $parent->post_type !== 'aq_room_type' || !current_user_can('read_post', $parent->ID))) || ($published && !$parent)) return $fail('Alege o categorie de cameră validă.');
        if ($published && $number === '') return $fail('Completează numărul camerei înainte de publicare.');
        $key = 'number'; $value = $number;
    }
    if ($value !== '' && get_posts(['post_type' => $post->post_type, 'post_status' => 'any', 'post__not_in' => [$post->ID], 'meta_key' => '_aq_' . $key, 'meta_value' => $value, 'fields' => 'ids', 'numberposts' => 1])) return $fail('Acest identificator este deja folosit de o altă înregistrare.', $key === 'stable_id' ? 'seo' : 'overview');
    $gallery = $request['aq_gallery'] ?? [];
    if (!is_array($gallery) || count($gallery) > 100) return $fail('Galeria este invalidă sau conține peste 100 de fotografii.', 'photos');
    $rows = [];
    foreach ($gallery as $row) {
        if (!is_array($row) || !is_scalar($row['id'] ?? null) || !is_scalar($row['alt'] ?? '') || !is_scalar($row['caption'] ?? '')) return $fail('Fotografie invalidă.', 'photos');
        $id = absint($row['id']);
        if (!$id || !wp_attachment_is_image($id) || !current_user_can('edit_post', $id)) return $fail('Alege fotografii valide din biblioteca Media.', 'photos');
        $alt = sanitize_text_field($row['alt'] ?? '');
        if (!empty($row['public']) && $alt === '') return $fail('Fiecare fotografie afișată în galerie necesită text alternativ.', 'photos');
        $rows[] = ['id' => $id, 'alt' => $alt, 'caption' => sanitize_text_field($row['caption'] ?? ''), 'public' => !empty($row['public'])];
    }
    if (!is_scalar($request['aq_cover'] ?? 0)) return $fail('Fotografia principală este invalidă.', 'photos');
    $cover = absint($request['aq_cover'] ?? get_post_thumbnail_id($post));
    if ($cover && (!wp_attachment_is_image($cover) || !current_user_can('edit_post', $cover) || (!in_array($cover, array_column($rows, 'id'), true) && $cover !== (int) get_post_thumbnail_id($post)))) return $fail('Alege fotografia principală din galeria acestei înregistrări.', 'photos');
    foreach (['content', 'excerpt'] as $name) if (isset($request[$name]) && !is_string($request[$name])) return $fail('Descriere invalidă.');
    $catalog = aq_catalog_room_input($post, $request);
    if (is_wp_error($catalog)) { $catalog->add_data(['tab' => 'amenities']); return $catalog; }
    return ['post_title' => sanitize_text_field($title), 'post_content' => wp_kses_post($request['content'] ?? $post->post_content), 'post_excerpt' => wp_kses_post($request['excerpt'] ?? $post->post_excerpt), 'post_status' => $status, 'fields' => $fields, 'gallery' => $rows, 'cover' => $cover, 'catalog' => $catalog];
}
function aq_editor_save(int $id, array $request) {
    $post = get_post($id);
    if (!$post || !aq_editor_type($post->post_type) || !current_user_can('edit_post', $id)) return new WP_Error('aq_editor_permission', 'Nu ai acces la această înregistrare.');
    $revision = $request['aq_editor_revision'] ?? '';
    if (!is_string($revision) || !hash_equals(aq_editor_revision($post), $revision)) return new WP_Error('aq_editor_conflict', 'Înregistrarea a fost modificată între timp. Reîncarcă pagina și verifică datele înainte să salvezi.');
    $data = aq_editor_validate($post, $request);
    if (is_wp_error($data)) return $data;
    global $wpdb;
    $wpdb->query('START TRANSACTION');
    try {
        $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $id));
        clean_post_cache($id);
        if (!hash_equals(aq_editor_revision(get_post($id)), $revision)) throw new RuntimeException('Înregistrarea a fost modificată între timp. Reîncarcă pagina.');
        $GLOBALS['aq_editor_context'] = ['id' => $id, 'fields' => $data['fields']];
        $postData = array_intersect_key($data, array_flip(['post_title', 'post_content', 'post_excerpt', 'post_status']));
        $postData['ID'] = $id;
        if ($post->post_type === 'aq_physical_room' && $data['fields']['number'] !== '') $postData['post_name'] = $data['fields']['number'];
        $updated = wp_update_post(wp_slash($postData), true);
        if (is_wp_error($updated) || get_post_status($id) !== $data['post_status']) throw new RuntimeException('Salvarea nu a putut fi finalizată. Verifică datele și încearcă din nou.');
        foreach ($data['fields'] as $key => $value) update_post_meta($id, '_aq_' . $key, wp_slash($value));
        update_post_meta($id, '_aq_gallery', wp_slash($data['gallery']));
        if ($data['catalog'] !== null) {
            update_post_meta($id, '_aq_catalog_selected', $data['catalog']['selected']);
            update_post_meta($id, '_aq_catalog_excluded', $data['catalog']['excluded']);
            if (get_post_meta($id, '_aq_catalog_selected', true) !== $data['catalog']['selected'] || get_post_meta($id, '_aq_catalog_excluded', true) !== $data['catalog']['excluded']) throw new RuntimeException('Selecția nu a fost salvată integral.');
        }
        if ($data['cover']) set_post_thumbnail($id, $data['cover']); else delete_post_thumbnail($id);
        foreach ($data['fields'] as $key => $value) if ((string) get_post_meta($id, '_aq_' . $key, true) !== $value) throw new RuntimeException('Metadatele nu au fost salvate integral.');
        if (get_post_meta($id, '_aq_gallery', true) !== $data['gallery'] || (int) get_post_thumbnail_id($id) !== $data['cover']) throw new RuntimeException('Galeria nu a fost salvată integral.');
        if ($wpdb->last_error) throw new RuntimeException('Baza de date nu a putut salva toate modificările.');
        $wpdb->query('COMMIT');
        clean_post_cache($id);
        return $id;
    } catch (Throwable $error) {
        $wpdb->query('ROLLBACK');
        clean_post_cache($id);
        return new WP_Error('aq_editor_save', 'Modificările nu au fost salvate. Reîncarcă pagina și verifică înregistrarea.');
    } finally { unset($GLOBALS['aq_editor_context']); }
}
function aq_editor_recover_input(WP_Post $post, array $request): array {
    $input = [];
    foreach (['post_title', 'content', 'excerpt', 'post_status'] as $key) if (is_string($request[$key] ?? null)) $input[$key] = $key === 'content' || $key === 'excerpt' ? wp_kses_post($request[$key]) : sanitize_text_field($request[$key]);
    foreach (array_keys(aq_fields($post->post_type)) as $key) if (is_scalar($request['aq'][$key] ?? null)) $input['aq'][$key] = in_array($key, ['amenities', 'features'], true) ? sanitize_textarea_field($request['aq'][$key]) : sanitize_text_field($request['aq'][$key]);
    if (($request['aq_gallery_present'] ?? '') === '1' || (isset($request['aq_gallery']) && is_array($request['aq_gallery']))) {
        $input['aq_gallery'] = [];
        foreach (array_slice(is_array($request['aq_gallery'] ?? null) ? $request['aq_gallery'] : [], 0, 100) as $row) {
            if (!is_array($row) || !is_scalar($row['id'] ?? null)) continue;
            $input['aq_gallery'][] = ['id' => absint($row['id']), 'alt' => is_scalar($row['alt'] ?? null) ? sanitize_text_field($row['alt']) : '', 'caption' => is_scalar($row['caption'] ?? null) ? sanitize_text_field($row['caption']) : '', 'public' => !empty($row['public'])];
        }
    }
    if (is_scalar($request['aq_cover'] ?? null)) $input['aq_cover'] = absint($request['aq_cover']);
    foreach (['aq_catalog_selected', 'aq_catalog_excluded', 'aq_catalog_inherited_selected'] as $key) if (($request['aq_catalog_present'] ?? '') === '1' || is_array($request[$key] ?? null)) $input[$key] = array_values(array_filter(array_slice(is_array($request[$key] ?? null) ? $request[$key] : [], 0, 500), 'is_string'));
    return $input;
}
add_action('admin_post_aq_room_editor_save', static function (): void {
    $id = absint($_POST['post_ID'] ?? 0);
    check_admin_referer('aq_room_editor_' . $id, 'aq_editor_nonce');
    $result = aq_editor_save($id, wp_unslash($_POST));
    if (is_wp_error($result)) {
        if (!current_user_can('edit_post', $id)) wp_die('Nu ai acces la această înregistrare.', '', ['response' => 403]);
        $input = aq_editor_recover_input(get_post($id), wp_unslash($_POST));
        set_transient('aq_editor_error_' . get_current_user_id() . '_' . $id, ['message' => $result->get_error_message(), 'tab' => $result->get_error_data()['tab'] ?? 'overview', 'input' => $input, 'conflict' => $result->get_error_code() === 'aq_editor_conflict'], 600);
        wp_safe_redirect(aq_editor_url($id)); exit;
    }
    wp_safe_redirect(add_query_arg('aq_saved', '1', aq_editor_url($id))); exit;
});

function aq_editor_field(array $values, string $key, string $label, string $type = 'text', string $help = ''): void {
    $value = $values[$key] ?? '';
    $value = is_scalar($value) ? (string) $value : '';
    echo '<label class="aq-room-field"><span>' . esc_html($label) . '</span>';
    if ($type === 'textarea') echo '<textarea name="aq[' . esc_attr($key) . ']" rows="4">' . esc_textarea($value) . '</textarea>';
    elseif ($key === 'type_id') {
        echo '<select name="aq[type_id]"><option value="">Alege categoria</option>';
        foreach (get_posts(['post_type' => 'aq_room_type', 'post_status' => ['publish', 'draft', 'pending', 'private'], 'numberposts' => -1]) as $category) if (current_user_can('read_post', $category->ID)) echo '<option value="' . esc_attr($category->ID) . '" ' . selected($value, $category->ID, false) . '>' . esc_html($category->post_title) . '</option>';
        echo '</select>';
    } else echo '<input type="' . esc_attr($type) . '" name="aq[' . esc_attr($key) . ']" value="' . esc_attr($value) . '"' . ($type === 'number' ? ' min="0" step="' . ($key === 'area_m2' ? 'any' : '1') . '"' : '') . ($key === 'stable_id' && $value !== '' ? ' readonly' : '') . '>';
    if ($help) echo '<small>' . esc_html($help) . '</small>';
    echo '</label>';
}
function aq_editor_preview_room(WP_Post $post): array {
    $images = [];
    foreach ((array) get_post_meta($post->ID, '_aq_gallery', true) as $row) {
        if (!is_array($row) || empty($row['public']) || empty($row['id']) || empty($row['alt'])) continue;
        $src = wp_get_attachment_image_url((int) $row['id'], 'large');
        if ($src) $images[] = ['id' => (int) $row['id'], 'src' => $src, 'alt' => (string) $row['alt']];
    }
    return ['id' => $post->ID, 'label' => $post->post_type === 'aq_physical_room' ? 'Camera ' . get_post_meta($post->ID, '_aq_number', true) : 'Galeria categoriei', 'images' => $images];
}
function aq_editor_page(): void {
    $id = absint($_GET['post'] ?? 0);
    $post = $id ? get_post($id) : null;
    if (!$id) {
        $type = sanitize_key($_GET['aq_type'] ?? 'aq_room_type');
        if (!aq_editor_type($type) || !current_user_can(get_post_type_object($type)->cap->create_posts)) wp_die('Nu ai acces.', '', ['response' => 403]);
        require_once ABSPATH . 'wp-admin/includes/post.php';
        $post = get_default_post_to_edit($type, true);
    }
    if (!$post || !aq_editor_type($post->post_type) || !current_user_can('edit_post', $post->ID)) wp_die('Înregistrare indisponibilă.', '', ['response' => 404]);
    $errorKey = 'aq_editor_error_' . get_current_user_id() . '_' . $post->ID;
    $error = get_transient($errorKey); delete_transient($errorKey);
    $input = is_array($error) && empty($error['conflict']) ? ($error['input'] ?? []) : [];
    aq_editor_render($post, $input, is_array($error) ? $error : []);
}
function aq_editor_render(WP_Post $post, array $input = [], array $error = []): void {
    $physical = $post->post_type === 'aq_physical_room';
    $values = [];
    foreach (array_keys(aq_fields($post->post_type)) as $key) $values[$key] = get_post_meta($post->ID, '_aq_' . $key, true);
    if (is_array($input['aq'] ?? null)) $values = array_replace($values, $input['aq']);
    $rows = $input['aq_gallery'] ?? get_post_meta($post->ID, '_aq_gallery', true);
    $rows = is_array($rows) ? $rows : [];
    $cover = absint($input['aq_cover'] ?? get_post_thumbnail_id($post));
    $title = is_string($input['post_title'] ?? null) ? $input['post_title'] : ($post->post_status === 'auto-draft' ? '' : $post->post_title);
    $status = is_string($input['post_status'] ?? null) ? $input['post_status'] : ($post->post_status === 'auto-draft' ? 'draft' : $post->post_status);
    $tabs = ['overview' => ['Prezentare', 'edit-page'], 'photos' => ['Fotografii', 'format-gallery'], 'amenities' => ['Dotări', 'screenoptions'], 'capacity' => ['Capacitate', 'groups']];
    if (!$physical) $tabs['rooms'] = ['Camere asociate', 'building'];
    $tabs['seo'] = ['SEO', 'search'];
    $active = isset($tabs[$error['tab'] ?? '']) ? $error['tab'] : 'overview';
    echo '<div class="wrap aq-editor"><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="aq-room-editor-form">';
    wp_nonce_field('aq_room_editor_' . $post->ID, 'aq_editor_nonce');
    echo '<input type="hidden" name="action" value="aq_room_editor_save"><input type="hidden" name="post_ID" value="' . esc_attr($post->ID) . '"><input type="hidden" name="aq_editor_revision" value="' . esc_attr(aq_editor_revision($post)) . '"><input type="hidden" name="aq_gallery_present" value="1"><input type="hidden" name="aq_cover" id="aq-editor-cover" value="' . esc_attr($cover) . '">';
    echo '<header class="aq-editor-heading"><div><a href="' . esc_url(admin_url('edit.php?post_type=' . $post->post_type)) . '">Aquarius Hotel / ' . ($physical ? 'Camere fizice' : 'Tipuri de camere') . '</a><h1>' . esc_html($title ?: ($physical ? 'Cameră fizică nouă' : 'Categorie nouă')) . '</h1><p>' . ($physical ? 'Fotografii și particularități proprii, separate de categoria comercială.' : 'Conținutul comun pentru camerele din această categorie.') . '</p></div><button type="button" class="button aq-open-preview">Previzualizează</button></header>';
    if ($error) echo '<div class="notice notice-error" role="alert"><p>' . esc_html($error['message']) . '</p></div>';
    if (isset($_GET['aq_saved'])) echo '<div class="notice notice-success"><p>Modificările au fost salvate.</p></div>';
    echo '<div class="aq-editor-layout"><section class="aq-editor-box"><h2>' . ($physical ? 'Datele camerei fizice' : 'Datele categoriei') . '</h2><div class="aq-editor-data"><div class="aq-editor-tabs" role="tablist" aria-label="Secțiuni editor">';
    foreach ($tabs as $key => [$label, $icon]) echo '<button type="button" role="tab" id="aq-tab-' . $key . '" aria-controls="aq-panel-' . $key . '" aria-selected="' . ($active === $key ? 'true' : 'false') . '" tabindex="' . ($active === $key ? '0' : '-1') . '" data-aq-tab="' . $key . '"><span class="dashicons dashicons-' . $icon . '" aria-hidden="true"></span>' . esc_html($label) . '</button>';
    echo '</div><div class="aq-editor-panels">';
    foreach ($tabs as $key => [$label]) {
        echo '<section id="aq-panel-' . $key . '" class="aq-editor-panel" role="tabpanel" aria-labelledby="aq-tab-' . $key . '"' . ($active !== $key ? ' hidden' : '') . '><h3>' . esc_html($label) . '</h3>';
        if ($key === 'overview') {
            echo '<label class="aq-room-field"><span>' . ($physical ? 'Denumire cameră' : 'Denumirea categoriei') . '</span><input name="post_title" required value="' . esc_attr(is_scalar($title) ? $title : '') . '"></label>';
            if ($physical) { echo '<div class="aq-room-fields">'; aq_editor_field($values, 'number', 'Număr cameră'); aq_editor_field($values, 'type_id', 'Categoria camerei'); echo '</div>'; }
            echo '<label class="aq-room-field"><span>Descriere scurtă</span><textarea name="excerpt" rows="3">' . esc_textarea(is_string($input['excerpt'] ?? null) ? $input['excerpt'] : $post->post_excerpt) . '</textarea></label><label class="aq-room-field"><span>' . ($physical ? 'Particularități ale camerei' : 'Descriere completă') . '</span><textarea name="content" rows="8">' . esc_textarea(is_string($input['content'] ?? null) ? $input['content'] : $post->post_content) . '</textarea><small>Conținutul HTML existent se păstrează. Poți folosi paragrafe și formatare HTML simplă.</small></label>';
        } elseif ($key === 'photos') {
            echo '<p class="aq-editor-help">' . ($physical ? 'Doar fotografiile acestei camere. Galeria categoriei nu se copiază aici.' : 'Fotografii reprezentative. Camerele fizice au galerii proprii.') . '</p><div id="aq-gallery-rows">';
            foreach ($rows as $i => $row) if (is_array($row)) aq_gallery_row($i, $row, true);
            echo '</div><button type="button" class="button" id="aq-add-photo">Adaugă fotografii din biblioteca Media</button><template id="aq-photo-template">'; aq_gallery_row('__INDEX__', [], true); echo '</template><p class="aq-editor-help">Fotografia principală este afișată când înregistrarea e publicată, chiar dacă nu este bifată în galerie. Eliminarea din galerie nu șterge fișierul Media. Nu încărca documente confidențiale.</p>';
        } elseif ($key === 'amenities') {
            if (get_option('aq_catalog_version') === '1') {
                $legacyKey = $physical ? 'features' : 'amenities';
                echo '<textarea hidden name="aq[' . $legacyKey . ']">' . esc_textarea(get_post_meta($post->ID, '_aq_' . $legacyKey, true)) . '</textarea>';
                aq_catalog_room_selector($post, $input);
            } else {
                echo '<p class="aq-editor-help">Catalogul este în curs de migrare. Datele originale sunt păstrate.</p>';
                aq_editor_field($values, $physical ? 'features' : 'amenities', 'Dotări existente', 'textarea');
            }
        } elseif ($key === 'capacity') {
            if (!$physical) { echo '<div class="aq-room-fields">'; aq_editor_field($values, 'capacity', 'Maximum persoane în total', 'number'); aq_editor_field($values, 'max_adults', 'Maximum adulți', 'number'); aq_editor_field($values, 'max_children', 'Maximum copii', 'number'); echo '</div>'; }
            else { $parent = get_post((int) $values['type_id']); if ($parent && $parent->post_type === 'aq_room_type') echo '<p class="aq-editor-help">Capacitatea comercială este gestionată la categorie.</p><a href="' . esc_url(aq_editor_url($parent->ID)) . '">Editează capacitatea categoriei ' . esc_html($parent->post_title) . '</a>'; }
            aq_editor_field($values, 'area_m2', 'Suprafață (m²)', 'number', 'Lasă gol dacă nu este confirmată.');
        } elseif ($key === 'rooms') {
            $associated = get_posts(['post_type' => 'aq_physical_room', 'post_status' => ['publish', 'draft', 'pending', 'private', 'future'], 'meta_key' => '_aq_type_id', 'meta_value' => $post->ID, 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC']);
            if (!$associated) echo '<p>Nu există camere fizice asociate.</p>';
            foreach ($associated as $room) {
                if (!current_user_can('edit_post', $room->ID)) continue;
                $gallery = aq_admin_gallery_summary($room->ID);
                echo '<div class="aq-editor-unit"><div>' . (get_the_post_thumbnail($room, 'thumbnail') ?: '<span class="dashicons dashicons-format-image" aria-hidden="true"></span>') . '</div><div><strong>' . esc_html($room->post_title) . '</strong><p>' . $gallery['total'] . ' fotografii proprii · ' . esc_html(get_post_status_object($room->post_status)->label) . '</p></div><a class="button" href="' . esc_url(aq_editor_url($room->ID)) . '">Editează camera</a></div>';
            }
        } else {
            aq_editor_field($values, 'seo_title', 'Titlu SEO'); aq_editor_field($values, 'seo_description', 'Descriere SEO', 'textarea');
            echo '<details class="aq-advanced"><summary>Identificatori tehnici</summary><div class="aq-editor-advanced">';
            if (!$physical) aq_editor_field($values, 'stable_id', 'Cod permanent Aquarius', 'text', 'Codul existent nu se modifică.');
            aq_editor_field($values, 'external_id', 'Identificator 5starDesk', 'text', 'Opțional. Salvarea nu transmite modificări către PMS.');
            echo '</div></details>';
        }
        echo '</section>';
    }
    echo '</div></div></section><aside class="aq-editor-sidebar"><section class="aq-editor-box"><h2>Salvare</h2><div class="aq-editor-side-content"><label class="aq-room-field"><span>Stare</span><select name="post_status">';
    $statuses = ['draft' => 'Ciornă', 'pending' => 'În verificare'];
    if (current_user_can(get_post_type_object($post->post_type)->cap->publish_posts)) $statuses += ['publish' => 'Publicată', 'private' => 'Privată'];
    if ($post->post_status === 'future') $statuses['future'] = 'Programată (data existentă)';
    foreach ($statuses as $value => $label) echo '<option value="' . esc_attr($value) . '" ' . selected($status, $value, false) . '>' . esc_html($label) . '</option>';
    echo '</select></label><button type="submit" class="button button-primary aq-editor-save">Salvează modificările</button><p class="aq-editor-help">' . ($physical ? 'Publicarea camerei nu garantează atribuirea ei la rezervare.' : 'Landingul provizoriu rămâne activ cât timp modulul său este activat.') . '</p></div></section><section class="aq-editor-box"><h2>Fotografie principală</h2><div class="aq-editor-side-content"><div id="aq-editor-cover-preview">' . ($cover ? wp_get_attachment_image($cover, 'medium') : '<p class="aq-editor-help">Alege o fotografie din galeria proprie.</p>') . '</div><button type="button" class="button aq-go-photos">Alege din galerie</button><button type="button" class="button-link aq-clear-cover">Elimină fotografia principală</button></div></section></aside></div><p id="aq-editor-live" role="status" aria-live="polite"></p></form>';
    $preview = [aq_editor_preview_room($post)];
    $category = $physical ? get_post((int) get_post_meta($post->ID, '_aq_type_id', true)) : $post;
    if ($category && $category->post_type === 'aq_room_type') foreach (get_posts(['post_type' => 'aq_physical_room', 'post_status' => ['publish', 'draft', 'pending', 'private', 'future'], 'meta_key' => '_aq_type_id', 'meta_value' => $category->ID, 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $room) if ($room->ID !== $post->ID && current_user_can('edit_post', $room->ID)) $preview[] = aq_editor_preview_room($room);
    echo '<script type="application/json" id="aq-editor-preview-data">' . wp_json_encode(['current' => $post->ID, 'physical' => $physical, 'categoryId' => $category ? $category->ID : 0, 'title' => $category ? $category->post_title : $post->post_title, 'rooms' => $preview], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script><dialog id="aq-editor-preview" aria-labelledby="aq-preview-title"><button type="button" class="button aq-close-preview">Înapoi la editor</button><p class="aq-editor-help">Previzualizare internă · fără publicare</p><h2 id="aq-preview-title">' . esc_html($category ? $category->post_title : $post->post_title) . '</h2><label class="aq-room-field"><span>Galeria prezentată</span><select id="aq-preview-room"></select></label><div id="aq-preview-images"></div><div class="aq-preview-footer"><p>Camera prezentată este orientativă. Repartizarea se face în funcție de disponibilitate.</p><button type="button" class="button button-primary" disabled>Rezervă</button></div></dialog></div>';
}
