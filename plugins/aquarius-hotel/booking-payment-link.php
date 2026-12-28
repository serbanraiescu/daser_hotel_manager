<?php
defined('ABSPATH') || exit;

function aq_booking_payment_url(mixed $raw): string {
    // Restrict the authority before decoding anything. No ports, credentials or fragments.
    if (!is_string($raw) || strlen($raw) > 8192 ||
        !preg_match('~\Ahttps://([a-z0-9.-]+)([/?][a-z0-9._\~!$&()*+,;=:@%/?-]*)?\z~i', $raw, $parts) ||
        preg_match('/%(?![0-9a-f]{2})/i', $raw)) return '';

    // Cross-check WordPress parsing locally. wp_http_validate_url() would perform DNS lookups.
    $host = strtolower($parts[1]);
    if (wp_parse_url($raw, PHP_URL_HOST) !== $parts[1] || strcasecmp(esc_url_raw($raw, ['https']), $raw) !== 0 ||
        wp_sanitize_redirect($raw) !== $raw) return '';
    $trusted = ['5stardesk.com', 'www.5stardesk.com', 'euplatesc.ro', 'www.euplatesc.ro', 'secure.euplatesc.ro'];
    if (!in_array($host, $trusted, true)) return '';

    // Inspect encoded destinations without rewriting the payment provider's signed URL.
    $tail = $parts[2] ?? '';
    for ($depth = 0; $depth < 4; $depth++) {
        if (preg_match('~[\x00-\x1f\x7f\\\\]|//|(?<![a-z0-9+.-])[a-z][a-z0-9+.-]*:|/\.{1,2}(?:/|[?]|$)~i', $tail) ||
            preg_match('~[?&;](?:redirect(?:_?ur[il]|_?to)?|return(?:_?ur[il]|_?to)?|next|destination|url|continue)=~i', $tail)) return '';
        $decoded = rawurldecode($tail);
        if ($tail === $decoded) return $raw;
        $tail = $decoded;
    }
    return '';
}

function aq_booking_seal_link(string $reference, string $url): string {
    if (!aq_booking_uuid($reference) || !aq_booking_payment_url($url) || !function_exists('openssl_encrypt')) return '';
    try {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($url, 'aes-256-gcm', aq_channel_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag,
            'aquarius:booking-payment-link:v1:' . $reference, 16);
        if ($cipher === false || strlen($tag) !== 16) return '';
        return 'v1:' . base64_encode($iv . $tag . $cipher);
    } catch (Throwable $e) {
        return '';
    }
}

function aq_booking_open_link(string $reference, string $cipher): string {
    if (!aq_booking_uuid($reference) || !function_exists('openssl_decrypt') ||
        !str_starts_with($cipher, 'v1:') || strlen($cipher) > 11000) return '';
    $encoded = substr($cipher, 3);
    $bytes = base64_decode($encoded, true);
    if ($bytes === false || strlen($bytes) <= 28 || base64_encode($bytes) !== $encoded) return '';
    try {
        $url = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', aq_channel_crypto_key(), OPENSSL_RAW_DATA,
            substr($bytes, 0, 12), substr($bytes, 12, 16), 'aquarius:booking-payment-link:v1:' . $reference);
        // Check the current allowlist even for previously saved destinations.
        return aq_booking_payment_url($url);
    } catch (Throwable $e) {
        return '';
    }
}
