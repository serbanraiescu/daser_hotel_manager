<?php
// Synthetic payment URLs only.
(static function (): void {
    foreach (['5stardesk.com', 'www.5stardesk.com', 'euplatesc.ro', 'www.euplatesc.ro', 'secure.euplatesc.ro'] as $allowed) {
        $url = 'https://' . $allowed . '/pay?id=test%2Bsecure%2Fvalue%3D&lang=ro';
        aeq(aq_booking_payment_url($url) === $url, 'Accepted payment addresses retain their exact query and signature');
    }
    foreach ([null, [], false, '', ' https://5stardesk.com/pay', 'http://www.5stardesk.com/pay', '//euplatesc.ro/pay',
              'https://secure.euplatesc.ro:8443/pay', 'https://secure.euplatesc.ro@other.example.org/pay',
              'https://guest:pass@secure.euplatesc.ro/pay', 'https://www.5stardesk.com.example.org/pay',
              'https://pay.5stardesk.com/pay', 'https://pay.euplatesc.ro/pay', 'https://secure.euplatesc.ro./pay',
              'https://secure.euplatesc%2ero/pay', 'https://other.example.org\\@5stardesk.com/pay',
              'https://5stardesk.com//other.example.org', 'https://euplatesc.ro/%2Fother.example.org',
              'https://5stardesk.com/%2e%2e/pay', 'https://5stardesk.com/pay#other', "https://5stardesk.com/pay\n",
              'https://5stardesk.com/pay?bad=%0d%0a', 'https://5stardesk.com/pay?bad=%2500',
              'https://5stardesk.com/pay?next=other.example.org', 'https://5stardesk.com/pay?%75rl=other.example.org',
              'https://5stardesk.com/pay?value=https%253A%252F%252Fother.example.org',
              'https://5stardesk.com/pay?go=%5C%5Cother.example.org', 'https://5stardesk.com/pay?bad=%ZZ',
              'https://5stardesk.com/' . str_repeat('a', 8192)] as $invalid) {
        aeq(aq_booking_payment_url($invalid) === '', 'Unsafe, ambiguous or non-allowlisted payment address refused');
    }

    $reference = wp_generate_uuid4();
    aeq(aq_booking_seal_link($reference, 'https://pay.example.org/pay?id=synthetic-token') === '', 'Unapproved hosts are not encrypted for storage');
    $url = 'https://secure.euplatesc.ro/pay?id=synthetic-token';
    $cipher = aq_booking_seal_link($reference, $url);
    aeq($cipher !== '' && !str_contains($cipher, 'synthetic-token') && $cipher !== aq_booking_seal_link($reference, $url), 'Separate authenticated encryption uses fresh random IVs');
    aeq(aq_booking_open_link($reference, $cipher) === $url, 'Payment URL survives encryption intact');
    aeq(aq_booking_open_link(wp_generate_uuid4(), $cipher) === '', 'A stored payment link belongs to only one request');
    aeq(aq_booking_seal_link('', $url) === '', 'Payment links require a valid booking reference');
    $changed = $cipher;
    $changed[21] = $changed[21] === 'A' ? 'B' : 'A';
    foreach ([$url, '', $changed, 'v2:' . substr($cipher, 3), substr($cipher, 0, -4), $cipher . ' '] as $invalid) {
        aeq(aq_booking_open_link($reference, $invalid) === '', 'Malformed, modified and plaintext storage fail closed');
    }
})();
