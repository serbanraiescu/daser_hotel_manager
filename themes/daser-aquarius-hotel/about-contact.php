<?php
defined('ABSPATH') || exit;

$contact = get_queried_object();
$about = get_page_by_path('despre-hotel', OBJECT, ['page']);
$render_content = static function (WP_Post $page): void {
    if (!get_post_meta($page->ID, '_aq_imported_layout', true)) {
        echo apply_filters('the_content', get_the_content(null, false, $page));
        return;
    }

    $html = aq_theme_html($page->post_content);
    // Drop the imported page wrapper and title inside the unified page.
    $html = preg_replace(['~^\s*<main\b[^>]*>~i', '~</main>\s*$~i'], ['<div>', '</div>'], $html);
    $html = preg_replace('~<nav aria-label="Breadcrumb">.*?</nav>~is', '', $html, 1);
    echo preg_replace('~<h1\b[^>]*>.*?</h1>~is', '', $html, 1);
};
?>
<main id="continut">
    <article class="section">
        <div class="container">
            <h1>Despre noi și contact</h1>
        </div>
        <?php if (post_password_required($contact)) : ?>
            <div class="container"><?php echo get_the_password_form($contact); ?></div>
        <?php else : ?>
            <?php if ($about && $about->post_status === 'publish' && !post_password_required($about)) $render_content($about); ?>
            <?php
            // The original Contact import contains archival numbers. Show current hotel settings instead.
            $original_contact = 'e368f2948d944710f07019f16c3d4c89870b485c3d5a73517db97420b507152f';
            if ($contact instanceof WP_Post && trim($contact->post_content) !== '' &&
                hash('sha256', trim($contact->post_content)) !== $original_contact) {
                $render_content($contact);
            }
            ?>
            <?php aq_theme_contact(); ?>
        <?php endif; ?>
    </article>
</main>
