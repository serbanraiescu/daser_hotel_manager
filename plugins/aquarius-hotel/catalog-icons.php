<?php
defined('ABSPATH') || exit;

function aq_icon_library(): array {
    static $lucide;
    if ($lucide === null) $lucide = json_decode(file_get_contents(__DIR__ . '/data/icons.json'), true) ?: [];
    return $lucide + (array) get_option('aq_custom_icons', []);
}
function aq_icon_sanitize(string $source) {
    if (strlen($source) > 131072 || preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $source)) return new WP_Error('aq_svg', 'SVG invalid: fișier prea mare sau declarații XML nesigure.');
    if (!class_exists('DOMDocument')) return new WP_Error('aq_svg', 'Extensia PHP DOM este necesară pentru SVG.');
    $previous = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    try { $loaded = $doc->loadXML($source, LIBXML_NONET | LIBXML_NOBLANKS); }
    finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    if (!$loaded || $doc->doctype || !$doc->documentElement || $doc->documentElement->localName !== 'svg' || $doc->documentElement->prefix) return new WP_Error('aq_svg', 'Fișierul nu este un SVG valid. Folosește elemente SVG fără prefix XML.');
    $tags = ['svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon'];
    $geometry = ['x', 'y', 'x1', 'x2', 'y1', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'width', 'height', 'stroke-width', 'stroke-miterlimit', 'stroke-dashoffset', 'opacity', 'fill-opacity', 'stroke-opacity'];
    $nodes = 0; $shapes = 0;
    $clean = static function (DOMElement $element, int $depth) use (&$clean, &$nodes, &$shapes, $tags, $geometry): void {
        if (++$nodes > 1000 || $depth > 32) throw new RuntimeException('SVG prea complex.');
        if ($element->prefix || !in_array($element->localName, $tags, true) || !in_array($element->namespaceURI, [null, '', 'http://www.w3.org/2000/svg'], true)) { $element->parentNode->removeChild($element); return; }
        if (!in_array($element->localName, ['svg', 'g'], true)) $shapes++;
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = $attribute->nodeName; $value = trim($attribute->value); $valid = false;
            if ($name === 'xmlns') $valid = $value === 'http://www.w3.org/2000/svg';
            elseif ($name === 'viewBox') $valid = (bool) preg_match('/^-?[0-9.]+(?:[ ,]+-?[0-9.]+){3}$/D', $value);
            elseif (in_array($name, $geometry, true)) $valid = (bool) preg_match('/^-?(?:\d+(?:\.\d+)?|\.\d+)$/D', $value);
            elseif (in_array($name, ['fill', 'stroke'], true)) $valid = (bool) preg_match('/^(none|currentColor|transparent|black|white|#[0-9a-f]{3,8})$/iD', $value);
            elseif ($name === 'd') $valid = (bool) preg_match('/^[MmZzLlHhVvCcSsQqTtAa0-9eE.,+\s-]+$/D', $value);
            elseif (in_array($name, ['points', 'stroke-dasharray'], true)) $valid = (bool) preg_match('/^[0-9eE.,+\s-]+$/D', $value);
            elseif ($name === 'transform') $valid = (bool) preg_match('/^(?:(?:matrix|translate|scale|rotate|skewX|skewY)\([0-9eE.,+\s-]+\)\s*)+$/D', $value);
            elseif ($name === 'stroke-linecap') $valid = in_array($value, ['butt', 'round', 'square'], true);
            elseif ($name === 'stroke-linejoin') $valid = in_array($value, ['miter', 'round', 'bevel'], true);
            elseif (in_array($name, ['fill-rule', 'clip-rule'], true)) $valid = in_array($value, ['evenodd', 'nonzero'], true);
            if (!$valid) $element->removeAttributeNode($attribute);
        }
        foreach (iterator_to_array($element->childNodes) as $child) {
            if ($child instanceof DOMElement) $clean($child, $depth + 1);
            else $element->removeChild($child);
        }
    };
    try { $clean($doc->documentElement, 0); } catch (Throwable $e) { return new WP_Error('aq_svg', 'SVG prea complex. Folosește forme vectoriale simple.'); }
    if (!$shapes) return new WP_Error('aq_svg', 'SVG fără forme vectoriale acceptate. Nu sunt acceptate imagini, scripturi, referințe externe sau gradiente.');
    $svg = $doc->documentElement;
    $svg->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
    if (!$svg->hasAttribute('viewBox')) $svg->setAttribute('viewBox', '0 0 24 24');
    $svg->setAttribute('width', '24'); $svg->setAttribute('height', '24');
    return $doc->saveXML($svg);
}
function aq_icon_svg(string $id, string $label = ''): string {
    $library = aq_icon_library();
    if (!$id || !isset($library[$id])) return '';
    $entry = $library[$id];
    if (isset($entry['svg'])) $source = $entry['svg'];
    else {
        if (!preg_match('/^[a-z0-9-]+\.svg$/D', $entry['file'] ?? '')) return '';
        $source = file_get_contents(__DIR__ . '/assets/lucide/' . $entry['file']);
    }
    $svg = aq_icon_sanitize($source);
    if (is_wp_error($svg)) return '';
    $attributes = $label !== '' ? ' role="img" aria-label="' . esc_attr($label) . '"' : ' aria-hidden="true"';
    return preg_replace('/<svg\b/', '<svg class="aq-catalog-icon" focusable="false"' . $attributes, $svg, 1);
}
function aq_icon_legacy(string $old): string {
    $map = ['wifi' => 'lucide-wifi', 'catalog-minibar' => 'lucide-refrigerator', 'minibar' => 'lucide-refrigerator', 'catalog-air-conditioning' => 'lucide-air-vent'];
    $candidate = $map[$old] ?? 'lucide-' . preg_replace('/^catalog-/', '', $old);
    return isset(aq_icon_library()[$candidate]) ? $candidate : '';
}
