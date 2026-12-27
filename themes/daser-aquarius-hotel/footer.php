<?php
defined('ABSPATH') || exit;
echo aq_theme_html(file_get_contents(__DIR__ . '/footer.html'));
if (function_exists('aq_hotel_legal')) aq_hotel_legal();

$aq_reserve_url = home_url('/contact/');
if (current_user_can('manage_options') && function_exists('aq_booking_url')) {
    $aq_on_search_page = is_front_page() || (
        function_exists('aq_booking_is_route') && aq_booking_is_route($GLOBALS['wp']->request ?? '', $_GET)
    );
    // Keep an in-progress stay intact. The plugin and theme can update separately.
    $aq_reserve_url = $aq_on_search_page && function_exists('aq_booking_search_form')
        ? '#aq-stay-search' : aq_booking_url();
}
?>
<nav class="aq-mobile-booking" aria-label="Rezervări">
    <a class="button" href="<?php echo esc_url($aq_reserve_url); ?>">
        <svg aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="5" width="18" height="16" rx="2"/>
            <path d="M7 3v4m10-4v4M3 10h18m-12 5 2 2 4-4"/>
        </svg>
        Rezervă acum
    </a>
</nav>
<?php wp_footer(); ?>
</body></html>
