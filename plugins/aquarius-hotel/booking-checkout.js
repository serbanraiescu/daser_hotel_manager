document.addEventListener('DOMContentLoaded', () => {
    'use strict';
    const checkout = document.querySelector('[data-aq-checkout]');
    const search = document.querySelector('#aq-stay-search form');
    const results = document.querySelector('#oferte-rezervare');
    let refresh;
    if (search && results) {
        const original = JSON.stringify(Array.from(new FormData(search)));
        const stale = document.createElement('p');
        stale.className = 'aq-booking-notice';
        stale.role = 'status';
        stale.hidden = true;
        stale.textContent = 'Ai modificat sejurul. Verifică din nou disponibilitatea pentru a actualiza ofertele.';
        results.before(stale);
        refresh = () => {
            const changed = search.matches(':invalid') || original !== JSON.stringify(Array.from(new FormData(search)));
            results.hidden = changed;
            stale.hidden = !changed;
        };
        // The enhanced search repopulates hidden ages and allocation fields on change.
        for (const event of ['change', 'input', 'click']) search.addEventListener(event, () => queueMicrotask(refresh));
    }
    if (!checkout) return;
    const form = checkout.closest('form');
    const steps = Array.from(checkout.querySelectorAll('[data-step]'));
    const tabs = checkout.querySelectorAll('.aq-checkout-steps li');
    const next = checkout.querySelector('[data-next]');
    const prev = checkout.querySelector('[data-prev]');
    const save = checkout.querySelector('[data-save]');
    const review = checkout.querySelector('[data-aq-review]');
    const field = name => form.elements.namedItem(name);
    const full = field('pay_full');
    let total = 0n;
    const money = cents => (cents / 100n).toString() + '.' + (cents % 100n).toString().padStart(2, '0') + ' RON';
    function paymentChoice() {
        field('reviewed').checked = false;
        checkout.querySelector('[data-payment-choice]').textContent = full.checked
            ? 'Solicităm plata integrală de ' + money(total) + '. Dacă pagina de plată afișează altă sumă, oprește plata și contactează recepția.'
            : 'Vei primi proforma de avans conform regulilor 5starDesk. Verifică suma înainte de plată.';
    }
    full.addEventListener('change', paymentChoice);
    let active = 0;
    function billing() {
        const company = field('billing_type').value === 'company';
        field('tax_id').closest('label').hidden = !company;
        field('tax_id').disabled = !company;
        field('billing_name').required = field('tax_id').required = company;
        field('billing_name').closest('label').querySelector('span').textContent =
            company ? 'Denumirea firmei' : 'Nume pe factură (implicit, numele oaspetelui)';
    }
    function summary() {
        review.replaceChildren();
        const value = name => field(name)?.value.trim();
        function row(title, text) {
            if (!text) return;
            const p = document.createElement('p');
            const strong = document.createElement('strong');
            strong.textContent = title;
            p.append(strong, document.createTextNode(text));
            review.append(p);
        }
        const selected = checkout.querySelector('[name="offer_key"]:checked').closest('label');
        row('Sejur', checkout.querySelector('[data-aq-stay]').textContent);
        row('Camere', selected.querySelector('strong').textContent);
        const rooms = selected.querySelector('.aq-package');
        if (rooms) review.lastElementChild.append(rooms.cloneNode(true));
        const lodging = BigInt(selected.querySelector('[name="offer_key"]').dataset.cents);
        const cribs = BigInt(field('cots')?.selectedOptions[0]?.dataset.cents || '0');
        total = lodging + cribs;
        row('Cazare', money(lodging));
        if (Number(value('cots')) > 0) row('Pătuț bebeluș × ' + value('cots'), money(cribs));
        row('Total sejur', money(total));
        full.disabled = total === 0n;
        if (full.disabled) full.checked = false;
        paymentChoice();
        row('Contact', ['name', 'email', 'phone'].map(value).join(' · '));
        row('Facturare', [value('billing_name') || value('name'), value('billing_type') === 'company' && value('tax_id'),
            value('country'), value('city'), value('street')].filter(Boolean).join(' · '));
        row('Solicitări', Array.from(checkout.querySelectorAll('[name="services[]"]:checked'),
            input => input.closest('label').textContent.trim()).join(', '));
        row('Observații', value('notes'));
    }
    function show(i, focus = true) {
        active = i;
        steps.forEach((step, index) => {
            step.hidden = i !== index;
            if (i === index) tabs[index].setAttribute('aria-current', 'step');
            else tabs[index].removeAttribute('aria-current');
        });
        prev.hidden = i === 0;
        next.hidden = i === steps.length - 1;
        save.hidden = !next.hidden;
        next.textContent = ['Continuă la servicii', 'Continuă la facturare', 'Verifică rezumatul'][i] || '';
        field('reviewed').checked = false;
        if (next.hidden) summary();
        if (focus) {
            const title = steps[i].querySelector('legend');
            title.tabIndex = -1;
            title.focus({ preventScroll: true });
            checkout.scrollIntoView({ block: 'start' });
        }
    }
    function validate(index) {
        const invalid = steps[index].querySelector(':invalid');
        if (!invalid) return true;
        if (index !== active) show(index);
        invalid.reportValidity();
        return false;
    }
    function advance() {
        if (active < steps.length - 1 && validate(active)) show(active + 1);
    }
    billing();
    field('billing_type').addEventListener('change', billing);
    field('phone').addEventListener('input', () => {
        const phone = field('phone');
        phone.setCustomValidity(/^\+?[0-9 ()-]{7,25}$/.test(phone.value) && phone.value.replace(/\D/g,'').length >= 7 ? '' : 'Verifică numărul de telefon.');
    });
    next.addEventListener('click', advance);
    prev.addEventListener('click', () => show(active - 1));
    form.addEventListener('submit', event => {
        refresh?.();
        if (active !== steps.length - 1 || results?.hidden) {
            event.preventDefault();
            if (!results?.hidden) advance();
            return;
        }
        for (let i = 0; i < steps.length; i++) {
            if (!validate(i)) { event.preventDefault(); return; }
        }
    });
    form.noValidate = true;
    show(0, false);
}, { once: true });
