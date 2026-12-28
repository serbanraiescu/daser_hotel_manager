<?php
defined('ABSPATH') || exit;

function aq_booking_stay_fields(array $stay): array {
    $fields = ['checkin' => $stay['checkin'], 'checkout' => $stay['checkout'], 'adults' => $stay['adults'], 'ages' => implode(',', $stay['ages'])];
    if (!isset($stay['rooms'])) return $fields;
    $fields['preferred_rooms'] = count($stay['rooms']);
    $fields['room_adults'] = array_column($stay['rooms'], 'adults');
    $assigned = [];
    foreach ($stay['rooms'] as $i => $room) {
        foreach ($room['ages'] as $age) $assigned[$age][] = $i + 1;
    }
    foreach ($stay['ages'] as $age) $fields['child_room'][] = array_shift($assigned[$age]);
    return $fields;
}

function aq_booking_services(): array {
    $items = [];
    foreach (aq_catalog_export() as $item) {
        if ($item['kind'] !== 'service' || $item['mode'] === 'unconfirmed') continue;
        $items[$item['uid']] = $item['name'] . ' · ' . aq_catalog_modes()[$item['mode']];
    }
    return $items;
}

// Only the encrypted contact record contains billing details, free text and requests.
function aq_booking_details(array $input, array $stay) {
    $contact = [];
    foreach (['name' => 150, 'email' => 254, 'phone' => 25, 'city' => 150, 'street' => 250, 'country' => 100,
              'billing_name' => 200, 'tax_id' => 40, 'notes' => 1500] as $field => $max) {
        $value = $input[$field] ?? '';
        if (!is_string($value) || mb_strlen($value) > $max) return aq_booking_error('contact');
        $contact[$field] = $field === 'notes' ? sanitize_textarea_field($value) : sanitize_text_field($value);
    }
    if (mb_strlen($contact['name']) < 3 || !is_email($contact['email']) ||
        !preg_match('/^\+?[0-9 ()-]{7,25}$/D', $contact['phone']) || strlen(preg_replace('/\D/', '', $contact['phone'])) < 7) return aq_booking_error('contact');

    $type = $input['billing_type'] ?? '';
    if (!in_array($type, ['company', 'person'], true) || !$contact['country'] || !$contact['city'] || !$contact['street'] ||
        ($type === 'company' && (!$contact['billing_name'] || !$contact['tax_id']))) {
        return new WP_Error('aq_booking_billing', 'Completează adresa de facturare și, pentru o firmă, denumirea și codul fiscal.');
    }
    $contact['billing_type'] = $type;
    if ($type === 'person') {
        $contact['tax_id'] = '';
        if ($contact['billing_name'] === '') $contact['billing_name'] = $contact['name'];
    }
    $cots = aq_pricing_integer($input['cots'] ?? '0', 20);
    $services = $input['services'] ?? [];
    $available = aq_booking_services();
    $invalid = new WP_Error('aq_booking_services', 'Verifică serviciile și numărul de pătuțuri pentru bebeluși.');
    if (!is_int($cots) || !is_array($services) || !array_is_list($services) || count($services) > count($available)) return $invalid;
    $contact['cots'] = $cots;
    $contact['services'] = [];
    foreach ($services as $id) {
        if (!is_string($id) || !isset($available[$id]) || isset($contact['services'][$id])) return $invalid;
        $contact['services'][$id] = $available[$id];
    }
    if (($input['reviewed'] ?? '') !== '1') return new WP_Error('aq_booking_review', 'Confirmă că ai verificat datele sejurului înainte de salvare.');
    return $contact;
}

function aq_booking_pms_contact(array $contact): array {
    $payload = array_intersect_key($contact, array_flip(['name', 'email', 'phone', 'city', 'street']));
    $lines = [];
    if (!empty($contact['billing_type'])) {
        $company = $contact['billing_type'] === 'company';
        $lines[] = 'Facturare ' . ($company ? 'firmă' : 'persoană fizică') . ' · ' . $contact['billing_name']
            . ($company ? ' · CUI/CIF ' . $contact['tax_id'] : '') . ' · ' . $contact['country'] . ', ' . $contact['city'] . ', ' . $contact['street'];
    }
    if (!empty($contact['services'])) $lines[] = 'Servicii de confirmat la recepție · ' . implode(', ', $contact['services']);
    if (!empty($contact['notes'])) $lines[] = 'Observații oaspete · ' . $contact['notes'];
    if ($lines) $payload['notes'] = implode("\n", $lines);
    return $payload;
}

function aq_booking_party_text(array $party): string {
    $adults = $party['adults'];
    $children = count($party['ages']);
    $text = $adults . ($adults === 1 ? ' adult' : ' adulți');
    if ($children) $text .= ' · ' . $children . ($children === 1 ? ' copil' : ' copii') . ' (' . implode(', ', $party['ages']) . ' ani)';
    return $text;
}

function aq_booking_room_lines(array $offer): void {
    if (empty($offer['rooms'])) return;
    echo '<span class="aq-package">';
    foreach ($offer['rooms'] as $i => $room) {
        echo '<span><b>' . esc_html(($i + 1) . '. ' . $room['name']) . '</b><span>' . esc_html(aq_booking_party_text($room)) .
            '</span><span>' . esc_html(aq_pricing_decimal($room['price_cents'])) . ' RON</span></span>';
    }
    echo '</span>';
}

function aq_booking_checkout_form(string $searchRef, array $quote): void {
    $stay = $quote['stay'];
    $group = isset($stay['rooms']);
    $services = aq_booking_services();
    $cribOptions = aq_booking_crib_options($stay);
    $types = aq_pricing_types();
    $dates = implode(' – ', array_map(static fn($date) => (new DateTimeImmutable($date))->format('d.m.Y'), [$stay['checkin'], $stay['checkout']]));
    $summary = $dates . ' · ' . aq_booking_party_text($stay);
    $terms = aq_booking_terms();
    aq_booking_form_start('submit');
    ?>
    <input type="hidden" name="search_ref" value="<?php echo esc_attr($searchRef); ?>">
    <input type="hidden" name="idempotency_key" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
    <div data-aq-checkout>
        <p data-aq-stay><?php echo esc_html($summary); ?></p>
        <ol class="aq-checkout-steps" aria-label="Etapele rezervării">
            <li aria-current="step">01 Camere</li><li>02 Servicii</li><li>03 Facturare</li><li>04 Rezumat</li>
        </ol>
        <fieldset data-step>
            <legend><?php echo $group ? 'Alege o variantă pentru întregul grup' : 'Alege categoria camerei'; ?></legend>
            <p>Prețul acoperă tot sejurul. Recepția atribuie camerele din categoriile alese. Oferta este valabilă 15 minute.</p>
            <div class="aq-booking-offers">
            <?php foreach ($quote['offers'] as $key => $offer) :
                $photo = !$group && is_array($types) && isset($types[$offer['category']]) ? get_the_post_thumbnail($types[$offer['category']]['id'], 'medium_large', ['loading' => 'lazy', 'alt' => '']) : '';
                ?>
                <label class="aq-booking-offer">
                    <?php echo $photo; ?>
                    <span class="aq-offer-heading">
                        <input type="radio" name="offer_key" value="<?php echo esc_attr($key); ?>" data-cents="<?php echo esc_attr((string) $offer['price_cents']); ?>" required>
                        <strong><?php echo esc_html($offer['name'] . ($offer['is_draft'] ? ' [draft]' : '')); ?></strong>
                    </span>
                    <?php aq_booking_room_lines($offer); ?>
                    <span><?php echo esc_html(aq_booking_nightly($offer['price_cents'], $stay)); ?><?php if ($group) echo ' · întregul grup'; ?></span>
                    <span class="aq-offer-total">Total cazare <strong><?php echo esc_html(aq_pricing_decimal($offer['price_cents']) . ' ' . $quote['currency']); ?></strong></span>
                </label>
            <?php endforeach; ?>
            </div>
        </fieldset>
        <fieldset data-step>
            <legend>Solicitări pentru sejur</legend>
            <?php if ($services) : ?>
            <p>Poți solicita detalii despre serviciile hotelului. Recepția verifică ce se aplică fiecărei camere și confirmă eventualele costuri separat de totalul cazării.</p>
            <?php foreach ($services as $uid => $label) : ?>
                <label class="aq-check"><input type="checkbox" name="services[]" value="<?php echo esc_attr($uid); ?>"> <span><?php echo esc_html($label); ?></span></label>
            <?php endforeach; ?>
            <?php endif; ?>
            <?php if (count($cribOptions) > 1) : ?>
                <label class="aq-booking-field"><span>Pătuț bebeluș</span><select name="cots">
                <?php foreach ($cribOptions as $i => $option) echo '<option value="' . (int) $i . '" data-cents="' . (int) $option['total_cents'] . '">' . esc_html($option['label']) . '</option>'; ?>
                </select></label>
                <p>Prețul pentru întregul sejur se adaugă la total. Recepția verifică disponibilitatea înainte de trimiterea rezervării.</p>
            <?php elseif (array_filter($stay['ages'], static fn($age) => $age <= 2)) : ?>
                <p>Pătuțul de bebeluș nu este disponibil online pentru selecția ta. Poți întreba recepția în observații.</p>
            <?php endif; ?>
            <label class="aq-booking-field"><span>Observații pentru recepție (opțional)</span><textarea rows="3" name="notes" maxlength="1500" placeholder="De exemplu, camere apropiate"></textarea></label>
        </fieldset>
        <fieldset data-step>
            <legend>Date de contact și facturare</legend>
            <div class="aq-booking-fields">
                <?php aq_booking_input('name', 'Nume și prenume', '', 'text', 'autocomplete="name" minlength="3" maxlength="150" required');
                aq_booking_input('email', 'Email', '', 'email', 'autocomplete="email" maxlength="254" required');
                aq_booking_input('phone', 'Telefon', '', 'tel', 'autocomplete="tel" minlength="7" maxlength="25" required'); ?>
                <label class="aq-booking-field"><span>Facturare</span><select name="billing_type"><option value="person">Persoană fizică</option><option value="company">Firmă</option></select></label>
                <?php aq_booking_input('billing_name', 'Nume pe factură (opțional) sau denumirea firmei', '', 'text', 'autocomplete="billing name" maxlength="200"');
                aq_booking_input('tax_id', 'CUI / CIF (obligatoriu pentru firmă)', '', 'text', 'maxlength="40"');
                aq_booking_input('country', 'Țară', 'România', 'text', 'autocomplete="billing country-name" maxlength="100" required');
                aq_booking_input('city', 'Localitate', '', 'text', 'autocomplete="billing address-level2" maxlength="150" required');
                aq_booking_input('street', 'Adresă de facturare', '', 'text', 'autocomplete="billing street-address" maxlength="250" required'); ?>
            </div>
        </fieldset>
        <fieldset data-step>
            <legend>Verifică rezervarea</legend>
            <div data-aq-review></div>
            <noscript><style>[data-save]{display:none!important}</style><p>Activează JavaScript pentru a verifica rezumatul și totalul înainte de trimitere.</p></noscript>
            <div class="aq-payment-box">
                <label class="aq-check"><input type="checkbox" name="pay_full" value="1" disabled> <strong>Plată integrală — momentan indisponibilă</strong></label>
                <p>Totalul acoperă cazarea și pătuțurile selectate. Serviciile solicitate și eventualele taxe de achitat la hotel se verifică separat cu recepția.</p>
                <p data-payment-choice aria-live="polite">Implicit, 5starDesk generează proforma pentru avans. Dacă alegi plata integrală, verifică suma pe pagina de plată înainte de a continua.</p>
            </div>
            <p>„Rezervă acum” trimite rezervarea și deschide pagina de plată a avansului când 5starDesk returnează linkul.</p>
            <?php if ($terms) : ?>
            <input type="hidden" name="terms_revision" value="<?php echo esc_attr($terms['revision']); ?>">
            <label class="aq-check"><input type="checkbox" name="reviewed" value="1" required> <span>Am verificat camerele, oaspeții, tarifele și datele de facturare și sunt de acord cu <a href="<?php echo esc_url($terms['url']); ?>" target="_blank" rel="noopener">politicile de rezervare și anulare</a>.</span></label>
            <?php if ($terms['draft']) echo '<p>Test administrator · politicile sunt în pregătire. Consultă schița înainte de test. Documentul trebuie completat și publicat înainte de lansare.</p>'; ?>
            <?php endif; ?>
            <label class="aq-check"><input type="checkbox" name="confirm_real" value="1" required>Confirm trimiterea acestei rezervări reale de test în 5starDesk.</label>
            <?php if (count($cribOptions) > 1) : ?>
            <label class="aq-check"><input type="checkbox" name="confirm_crib" value="1">Am verificat cu recepția disponibilitatea pătuțurilor, inclusiv în celelalte canale (obligatoriu dacă solicit pătuț).</label>
            <?php endif; ?>
        </fieldset>
        <div class="aq-checkout-actions">
            <button type="button" data-prev hidden>Înapoi</button>
            <button type="button" data-next hidden>Continuă</button>
            <button type="submit" data-save<?php if (!$terms || !aq_booking_live_enabled()) echo ' disabled'; ?>>Rezervă acum</button>
        </div>
    </div>
    </form>
    <?php
}
