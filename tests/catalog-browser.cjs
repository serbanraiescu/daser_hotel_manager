// Run against synthetic HTML produced by editor-wordpress.php, never a live hotel.
const { chromium } = require('playwright');
const { default: AxeBuilder } = require('@axe-core/playwright');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
(async () => {
    const output = path.resolve(__dirname, '../../reports/catalog-tests');
    fs.mkdirSync(output, { recursive: true });
    const browser = await chromium.launch({ channel: 'msedge', headless: true });
    const context = await browser.newContext();
    const page = await context.newPage();
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    const results = [];
    try {
        for (const width of [1440, 768, 390]) {
            await page.setViewportSize({ width, height: 1000 });
            for (const file of ['hotel-info', 'hotel-item', 'category', 'room', 'pricing', 'channel', 'channel-error', 'channel-rejected', 'booking', 'booking-group', 'booking-cribs', 'booking-home', 'booking-admin']) {
                await page.goto('http://127.0.0.1:4340/' + file + '.html');
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false, file + ' horizontal overflow at ' + width);
                if (file.startsWith('hotel-')) {
                    for (const tab of ['facilities', 'services', 'spa', 'restaurant', 'fitness', 'policies', 'icons', 'general']) {
                        await page.locator('[data-info-tab="' + tab + '"]').click();
                        assert(await page.locator('#aq-info-panel-' + tab).isVisible());
                    }
                    if (file === 'hotel-item') {
                        await page.locator('[data-info-tab="facilities"]').click();
                        await page.locator('.aq-pick-icon').click();
                        const dialog = page.locator('#aq-icon-dialog');
                        assert(await dialog.isVisible());
                        await dialog.locator('.aq-icon-search').fill('pool');
                        assert.equal(await dialog.locator('.aq-icon-tile:visible').count(), 1);
                        await dialog.locator('.aq-favorite-icon:visible').click();
                        assert((await page.locator('[name="icon_favorites"]').inputValue()).includes('lucide-waves'));
                        await dialog.locator('.aq-choose-icon:visible').click();
                        assert.equal(await page.locator('[name="catalog_item[icon]"]').inputValue(), 'lucide-waves');
                        assert.equal(await dialog.isVisible(), false);
                        if (await dialog.locator('[data-icon-group="custom"]').count()) {
                            await page.locator('.aq-pick-icon').click();
                            await dialog.locator('.aq-icon-search').fill('TEST SVG propriu');
                            assert.equal(await dialog.locator('.aq-icon-tile:visible').count(), 1);
                            await dialog.locator('.aq-choose-icon:visible').click();
                            assert((await page.locator('[name="catalog_item[icon]"]').inputValue()).startsWith('custom-'));
                            assert.equal(await page.locator('#aq-selected-icon svg path').count(), 1);
                        }
                    }
                } else if (file === 'pricing') {
                    for (const tab of ['rates', 'occupancy', 'payment', 'taxes', 'stay']) {
                        await page.locator('[data-pricing-tab="' + tab + '"]').click();
                        assert(await page.locator('#aq-pricing-panel-' + tab).isVisible());
                    }
                    await page.locator('[data-pricing-tab="taxes"]').click();
                    assert.equal(await page.locator('[name="pricing[resort_tax_cents]"]').inputValue(), '2.37');
                    await page.locator('[data-pricing-tab="occupancy"]').click();
                    const count = await page.locator('.aq-child-rule').count();
                    await page.locator('#aq-add-child').click();
                    assert.equal(await page.locator('.aq-child-rule').count(), count + 1);
                    const row = page.locator('.aq-child-rule').last();
                    await row.locator('[name$="[min]"]').fill('14');
                    await row.locator('[name$="[max]"]').fill('17');
                    await row.locator('[name$="[amount]"]').fill('17,50');
                    await row.locator('select').selectOption('stay');
                    assert.equal(await row.locator('[name$="[amount]"]').inputValue(), '17,50');
                    await row.locator('.aq-remove-child').click();
                    assert.equal(await page.locator('.aq-child-rule').count(), count);
                    await page.locator('[data-pricing-tab="payment"]').click();
                    await page.locator('[name="pricing[deposit_mode]"]').selectOption('percent');
                    assert(await page.locator('[name="pricing[deposit_percent]"]').isVisible());
                    assert.equal(await page.locator('[name="pricing[deposit_amount]"]').isVisible(), false);
                    assert.equal(await page.locator('[name="pricing[deposit_amount]"]').isDisabled(), false);
                    assert.equal(await page.locator('[name="pricing[deposit_amount]"]').inputValue(), '0.00');
                    await page.locator('[name="pricing[deposit_percent]"]').fill('');
                    await page.locator('[data-pricing-tab="rates"]').click();
                    assert.equal(await page.evaluate(() => document.getElementById('aq-pricing-form').reportValidity()), false);
                    assert(await page.locator('#aq-pricing-panel-payment').isVisible());
                    await page.locator('[name="pricing[deposit_percent]"]').fill('25');
                    await page.locator('[data-pricing-tab="rates"]').click();
                } else if (file.startsWith('booking')) {
                    assert.equal((await page.content()).includes('fixture-read-token'), false);
                    assert.equal((await page.content()).includes('customer@example.invalid'), false);
                    if (file !== 'booking-admin') {
                        const search = page.locator('#aq-stay-search form');
                        assert.equal(await search.locator('[name="action"]').inputValue(), 'aq_booking_search');
                        const mobile = page.locator('.aq-mobile-booking a');
                        assert.equal(await mobile.isVisible(), width < 650);
                        if (width < 650) {
                            await mobile.click();
                            assert.equal(new URL(page.url()).hash, '#aq-stay-search');
                            assert.equal(await mobile.evaluate(el => getComputedStyle(el.parentNode).position), 'fixed');
                        }
                        if (file === 'booking-home') {
                            await page.locator('[data-stay-split]').click();
                            await search.locator('[name="adults"]').fill('4');
                            await search.locator('[data-stay-children]').fill('2');
                            await search.locator('[data-stay-age="0"]').selectOption('0');
                            assert.equal(await search.evaluate(f => f.checkValidity()), false);
                            await search.locator('[data-stay-age="1"]').selectOption('13');
                            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false);
                            await search.locator('[data-stay-done]').click();
                            assert.equal(await search.evaluate(f => f.checkValidity()), true);
                            const data = await search.evaluate(f => Array.from(new FormData(f)));
                            assert.equal(Object.fromEntries(data).ages, '0,13');
                            assert.equal(Object.fromEntries(data).preferred_rooms, '2');
                            assert.deepEqual(data.filter(([name]) => name === 'room_adults[]').map(([,value]) => value), ['2','2']);
                        } else {
                            const cribs = file === 'booking-cribs';
                            const group = cribs || file === 'booking-group';
                            const total = cribs ? '1350.70 RON' : group ? '1385.24 RON' : '734.99 RON';
                            assert.equal(await search.locator('[name="ages"]').inputValue(), cribs ? '0,1' : '12,13');
                            await search.locator('summary').click();
                            await search.locator('[data-stay-children]').fill('3');
                            assert.equal(await page.locator('#oferte-rezervare').isVisible(), false);
                            await search.locator('[data-stay-children]').fill('2');
                            await search.locator('[data-stay-done]').click();
                            if (group && !cribs) {
                                assert.deepEqual(await search.locator('[name="child_room[]"]').evaluateAll(fields => fields.map(f => f.value)), ['2', '2']);
                                await search.locator('summary').click();
                                await search.locator('[name="child_room[]"]').first().selectOption('1');
                                assert.equal(await page.locator('#oferte-rezervare').isVisible(), false);
                                await search.locator('[name="child_room[]"]').first().selectOption('2');
                                await search.locator('[data-stay-done]').click();
                            }
                            assert((await page.locator('.aq-booking-offers').innerText()).includes(cribs ? '1300.50 RON' : total));
                            const checkout = page.locator('[data-aq-checkout]');
                            const next = checkout.locator('[data-next]');
                            await next.click();
                            assert(await checkout.locator('[name="offer_key"]').first().isVisible());
                            await checkout.locator('.aq-booking-offer').first().click();
                            assert.equal(await checkout.locator('[name="offer_key"]:checked').getAttribute('data-cents'), cribs ? '130050' : group ? '138524' : '73499');
                            await next.click();
                            if (cribs) await checkout.locator('[name="cots"]').selectOption('2');
                            await checkout.locator('[name="notes"]').fill('<TEST> camere apropiate');
                            await next.click();
                            await checkout.locator('[name="name"]').fill('TEST Guest');
                            await checkout.locator('[name="email"]').fill('guest@example.invalid');
                            await checkout.locator('[name="phone"]').fill('0000000000');
                            await checkout.locator('[name="city"]').fill('TEST City');
                            await checkout.locator('[name="street"]').fill('TEST Address');
                            assert.equal(await checkout.locator('[name="tax_id"]').isVisible(), false);
                            if (group) {
                                await checkout.locator('[name="billing_type"]').selectOption('company');
                                await next.click();
                                assert(await checkout.locator('[name="tax_id"]').isVisible());
                                await checkout.locator('[name="billing_name"]').fill('TEST Company');
                                await checkout.locator('[name="tax_id"]').fill('TEST123');
                            }
                            await next.click();
                            const review = checkout.locator('[data-aq-review]');
                            const reviewed = checkout.locator('[name="reviewed"]');
                            const full = checkout.locator('[name="pay_full"]');
                            const choice = checkout.locator('[data-payment-choice]');
                            const paymentField = () => checkout.evaluate(el => new FormData(el.closest('form')).get('pay_full'));
                            const reviewTotal = () => review.locator('p').filter({ hasText: 'Total sejur' }).evaluate(row => row.lastChild.textContent.trim());
                            assert.equal(await reviewTotal(), total);
                            assert((await review.innerText()).includes('<TEST> camere apropiate'));
                            if (group) assert((await review.innerText()).includes('TEST123'));
                            assert(await full.isVisible() && await full.isEnabled());
                            assert.equal(await full.isChecked(), false);
                            assert.equal(await paymentField(), null);
                            assert.match(await choice.innerText(), /avans/i);
                            await reviewed.check();
                            await full.check();
                            assert.equal(await reviewed.isChecked(), false);
                            assert.equal(await checkout.evaluate(el => el.closest('form').checkValidity()), false);
                            assert.equal(await paymentField(), '1');
                            assert((await choice.innerText()).includes(total));
                            assert.equal(await reviewTotal(), total);
                            await reviewed.check();
                            await full.uncheck();
                            assert.equal(await reviewed.isChecked(), false);
                            assert.equal(await paymentField(), null);
                            assert.match(await choice.innerText(), /avans/i);
                            // Exercise both submitted choices without allowing any outgoing request.
                            if (group) await full.check();
                            await reviewed.check();
                            await checkout.locator('[data-prev]').click();
                            assert.equal(await checkout.locator('[name="name"]').inputValue(), 'TEST Guest');
                            await next.click();
                            assert.equal(await reviewTotal(), total);
                            assert.equal(await paymentField(), group ? '1' : null);
                            assert.equal(await reviewed.isChecked(), false);
                            assert.equal(await checkout.evaluate(el => el.closest('form').checkValidity()), false);
                            await reviewed.check();
                            assert.equal(await checkout.evaluate(el => el.closest('form').checkValidity()), true);
                            await checkout.evaluate(el => el.closest('form').addEventListener('submit', event => {
                                el.dataset.accepted = String(!event.defaultPrevented);
                                event.preventDefault();
                            }, { once: true }));
                            await checkout.locator('[data-save]').click();
                            assert.equal(await checkout.getAttribute('data-accepted'), 'true');
                            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false);
                            if (!group) assert((await page.locator('body').innerText()).includes('Confirmată în 5starDesk'));
                            assert.equal(await page.locator('[name="confirm_real"]').count(), cribs ? 1 : 0);
                            if (cribs) {
                                assert((await review.innerText()).includes('50.20 RON'));
                                const send = page.locator('#cerere form');
                                for (const field of ['confirm_crib', 'confirm_full', 'confirm_real']) {
                                    assert.equal(await send.evaluate(form => form.checkValidity()), false);
                                    await send.locator('[name="' + field + '"]').check();
                                }
                                assert.equal(await send.evaluate(form => form.checkValidity()), true);
                            }
                        }
                    } else {
                        assert((await page.locator('body').innerText()).includes('DEZACTIVATĂ'));
                        assert((await page.locator('body').innerText()).includes('Perioade căutate frecvent'));
                        const settings = page.locator('form:has(input[name="action"][value="aq_booking_settings"])');
                        assert.equal(await settings.count(), 1);
                        assert.equal(await settings.locator('[name="confirm_enable"]').isChecked(), false);
                        assert.equal(await settings.locator('button[name="enabled"][value="0"]').count(), 1);
                    }
                } else if (file.startsWith('channel')) {
                    for (const tab of ['connection', 'categories', 'physical', 'check']) {
                        await page.locator('[data-channel-tab="' + tab + '"]').click();
                        assert(await page.locator('#aq-channel-panel-' + tab).isVisible());
                    }
                    assert.equal(await page.locator('input[name="t"]').inputValue(), '');
                    assert.equal(await page.locator('input[name="t1"]').inputValue(), '');
                    const owners = await page.evaluate(() => {
                        const names = id => [...document.getElementById(id).elements].map(input => input.name);
                        return {
                            connection: names('aq-channel-connection-form'),
                            categories: names('aq-channel-categories-form'),
                            mapping: names('aq-channel-mapping-form'),
                            read: names('aq-channel-read-form'),
                        };
                    });
                    assert(owners.connection.includes('t') && !owners.categories.includes('t') && !owners.mapping.includes('t') && !owners.read.includes('t'));
                    assert(owners.mapping.some(name => name.startsWith('units[')) && !owners.read.some(name => name.startsWith('units[')));
                    assert(!owners.mapping.some(name => name.startsWith('types[')) && !owners.categories.some(name => name.startsWith('units[')));
                    await page.locator('[data-channel-tab="categories"]').click();
                    const categoryPanel = page.locator('#aq-channel-panel-categories');
                    assert.equal(await categoryPanel.locator('input[type="checkbox"]').count(), 0);
                    assert.equal(await categoryPanel.locator('[name$="[rate_id]"], [name$="[representative_id]"]').count(), 0);
                    const choice = categoryPanel.locator('[data-channel-calendar-category]').nth(1);
                    if (file === 'channel' || file === 'channel-rejected') {
                        await choice.selectOption('TEST calendar deluxe');
                        const payload = await page.evaluate(() => Object.fromEntries(new FormData(document.getElementById('aq-channel-categories-form'))));
                        assert.equal(payload['types[aq-room-02][calendar_name]'], 'TEST calendar deluxe');
                        assert(payload.discovery_revision && !payload.t && !payload.t1 && !payload.confirm_mapping);
                        assert(await page.evaluate(() => document.getElementById('aq-channel-categories-form').reportValidity()));
                        await choice.selectOption('');
                    } else {
                        assert.equal(await choice.locator('option').count(), 1);
                        assert((await categoryPanel.innerText()).includes('Citește calendarul'));
                    }
                    if (file === 'channel') {
                        assert(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Category dropdown must not overflow the page');
                        const categoryAudit = await new AxeBuilder({ page }).analyze();
                        assert.equal(categoryAudit.violations.filter(v => ['serious', 'critical'].includes(v.impact)).length, 0);
                        await page.screenshot({ path: path.join(output, 'channel-categories-' + width + '.png'), fullPage: true });
                    }
                    await page.locator('[data-channel-tab="physical"]').click();
                    assert.equal(await page.locator('[name="mapping_scope"]').inputValue(), 'physical');
                    assert.equal(await page.evaluate(() => document.getElementById('aq-channel-mapping-form').reportValidity()), false);
                    await page.locator('[name="confirm_mapping"]').check();
                    assert.equal(await page.evaluate(() => document.getElementById('aq-channel-mapping-form').reportValidity()), true);
                    await page.locator('[data-channel-tab="check"]').click();
                    const expected = file === 'channel' ? 'grupat' : (file === 'channel-error' ? 'o dată din calendar' : 'Explicație 5starDesk (redactată)');
                    assert((await page.locator('#aq-channel-panel-check').innerText()).includes(expected));
                    if (file !== 'channel') assert((await page.locator('#aq-channel-panel-check').innerText()).includes('Mesaj pentru client (previzualizare)'));
                    assert((await page.locator('#aq-channel-panel-check').innerText()).includes('Scenariu transmis:'));
                    assert.equal(await page.locator('[name="read[ages]"]').inputValue(), '5,9');
                    assert.equal((await page.content()).includes('fixture-read-token'), false);
                } else {
                    await page.locator('[role="tab"]').filter({ hasText: 'Dotări' }).click();
                    await page.locator('.aq-room-catalog-search').fill('NO SUCH TEST ELEMENT');
                    assert.equal(await page.locator('.aq-room-catalog-row:visible').count(), 0);
                    await page.locator('.aq-room-catalog-search').fill('');
                    assert((await page.locator('.aq-room-catalog-row:visible').count()) > 0);
                }
                const audit = await new AxeBuilder({ page }).analyze();
                results.push({ file, width, violations: audit.violations.map(v => ({ id: v.id, impact: v.impact, targets: v.nodes.map(n => n.target) })) });
                await page.screenshot({ path: path.join(output, file + '-' + width + '.png'), fullPage: true });
                const blockers = audit.violations.filter(v => ['serious', 'critical'].includes(v.impact));
                assert.equal(blockers.length, 0, JSON.stringify(results.at(-1)));
            }
        }
        assert.deepEqual(errors, []);
        fs.writeFileSync(path.join(output, 'browser-audit.json'), JSON.stringify({ errors, results }, null, 2));
        console.log(results.length + ' responsive browser scenarios passed including booking, groups and the mobile bar; no serious/critical axe violations.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
