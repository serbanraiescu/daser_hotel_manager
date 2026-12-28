<?php
defined('ABSPATH') || exit;
$aq_links = [];
$aq_terms_id = (int) get_option('aq_booking_terms_page');
$aq_privacy_id = (int) get_option('wp_page_for_privacy_policy');
if (!$aq_privacy_id) $aq_privacy_id = (int) (get_page_by_path('confidentialitate-cookies')->ID ?? 0);
$aq_faq_id = (int) (get_page_by_path('faq')->ID ?? 0);
foreach ([
    'Termeni și condiții' => $aq_terms_id,
    'Confidențialitate și cookies' => $aq_privacy_id,
    'Întrebări frecvente' => $aq_faq_id,
] as $aq_label => $aq_page_id) {
    if (!$aq_page_id) continue;
    $aq_status = get_post_status($aq_page_id);
    if ($aq_status === 'publish') $aq_links[$aq_label] = get_permalink($aq_page_id);
    elseif ($aq_status === 'draft' && current_user_can('edit_post', $aq_page_id)) {
        $aq_links[$aq_label . ' (schiță)'] = get_preview_post_link($aq_page_id);
    }
}
$aq_links['ANPC'] = 'https://anpc.ro/';
$aq_links['Soluționarea alternativă a litigiilor (SAL)'] = 'https://reclamatiisal.anpc.ro/';
$aq_general = (array) get_option('aq_general', []);
$aq_phone = (string) ($aq_general['phone'] ?? '');
$aq_phone_href = preg_replace('/[^0-9+]/', '', $aq_phone);
$aq_email = (string) ($aq_general['email'] ?? '');
$aq_address = implode(', ', array_filter(array_intersect_key(
    array_replace(['address' => '', 'locality' => '', 'region' => ''], $aq_general),
    array_flip(['address', 'locality', 'region'])
)));
ob_start();
?>
<div class="aq-footer-contact">
    <h2>Contact</h2>
    <address>
        <?php if ($aq_address !== '') : ?><div><?php echo esc_html($aq_address); ?></div><?php endif; ?>
        <?php if ($aq_phone_href !== '') : ?><a href="<?php echo esc_url('tel:' . $aq_phone_href); ?>"><?php echo esc_html($aq_phone); ?></a><?php endif; ?>
        <?php if (is_email($aq_email)) : ?><a href="<?php echo esc_url('mailto:' . $aq_email); ?>"><?php echo esc_html($aq_email); ?></a><?php endif; ?>
    </address>
    <a href="<?php echo esc_url(home_url('/contact/')); ?>">Pagina de contact</a>
</div>
<?php if (array_filter(array_intersect_key($aq_general, array_flip(['company_name', 'company_tax_id', 'company_registration_number', 'company_registered_office'])))) : ?>
    <div class="aq-footer-company">
        <h2>Informații legale</h2>
        <?php foreach (['company_name' => '', 'company_tax_id' => 'CUI ', 'company_registration_number' => 'Registrul Comerțului ', 'company_registered_office' => ''] as $aq_key => $aq_prefix) : ?>
            <?php if (!empty($aq_general[$aq_key])) : ?><div><?php echo esc_html($aq_prefix . $aq_general[$aq_key]); ?></div><?php endif; ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php
$aq_footer_contact = ob_get_clean();
ob_start();
?>
<nav class="aq-footer-useful" aria-labelledby="aq-footer-useful-title">
    <h2 id="aq-footer-useful-title">Informații utile</h2>
    <?php foreach ($aq_links as $aq_label => $aq_url) : ?>
        <a href="<?php echo esc_url($aq_url); ?>"><?php echo esc_html($aq_label); ?></a>
    <?php endforeach; ?>
</nav>
<?php
$aq_footer_useful = ob_get_clean();
ob_start();
$aq_payments = function_exists('aq_info_payment_settings') ? aq_info_payment_settings() : [];
$aq_vouchers = ['edenred' => ['Edenred Vacanță', 'edenred.png'], 'pluxee' => ['Pluxee Turist', 'pluxee.svg'], 'up' => ['Up România Vacanță', 'up.svg']];
$aq_other = [];
foreach ($aq_payments as $aq_id => $aq_value) {
    if ($aq_id === 'euplatesc' || isset($aq_vouchers[$aq_id])) continue;
    if (is_string($aq_value)) $aq_other[] = $aq_value;
    elseif (is_array($aq_value) && !empty($aq_value['active'])) $aq_other[] = $aq_value['label'];
}
$aq_vouchers = array_intersect_key($aq_vouchers, $aq_payments);
if (isset($aq_payments['euplatesc']) || $aq_vouchers || $aq_other) :
?>
<section class="aq-payment-logos" aria-labelledby="aq-footer-payments-title">
    <h2 id="aq-footer-payments-title">Metode de plată</h2>
    <?php if (isset($aq_payments['euplatesc'])) : ?>
        <img class="aq-payment-processor" src="<?php echo esc_url(get_theme_file_uri('assets/payments/euplatesc.svg')); ?>" alt="EuPlătesc" width="160" height="29" loading="lazy" decoding="async">
    <?php endif; ?>
    <?php if ($aq_vouchers) : ?>
        <ul class="aq-payment-row" aria-label="Carduri de vacanță">
            <?php foreach ($aq_vouchers as [$aq_label, $aq_file]) : ?>
                <li><img src="<?php echo esc_url(get_theme_file_uri('assets/payments/' . $aq_file)); ?>" alt="" width="90" height="26" loading="lazy" decoding="async"><span><?php echo esc_html($aq_label); ?></span></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($aq_other) : ?>
        <ul class="aq-payment-row">
            <?php foreach ($aq_other as $aq_label) : ?><li><?php echo esc_html($aq_label); ?></li><?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php
$aq_footer_payments = ob_get_clean();
echo strtr(aq_theme_html(file_get_contents(__DIR__ . '/footer.html')), [
    '<!--aq-footer-contact-->' => $aq_footer_contact,
    '<!--aq-footer-useful-->' => $aq_footer_useful,
    '<!--aq-footer-payments-->' => $aq_footer_payments,
]);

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
