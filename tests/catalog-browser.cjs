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
            for (const file of ['hotel-info', 'hotel-item', 'category', 'room', 'pricing', 'channel', 'channel-error', 'channel-rejected', 'booking', 'booking-admin']) {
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
                } else if (file === 'booking' || file === 'booking-admin') {
                    assert.equal((await page.content()).includes('fixture-read-token'), false);
                    assert.equal((await page.content()).includes('customer@example.invalid'), false);
                    if (file === 'booking') {
                        const searchForm = page.locator('form').first();
                        assert.equal(await searchForm.locator('[name="action"]').inputValue(), 'aq_booking_search');
                        assert.equal(await page.locator('[name="ages"]').inputValue(), '12,13');
                        assert((await page.locator('[name="offer_key"]').innerText()).includes('1234.56 RON'));
                        assert((await page.locator('.aq-booking-offers').innerText()).includes('1234.56 RON'));
                        await page.locator('[name="offer_key"]').selectOption('aq-room-01:20001');
                        assert.equal(await page.locator('[name="email"]').inputValue(), '');
                        const localForm = page.locator('form').nth(1);
                        assert.equal(await localForm.evaluate(form => form.checkValidity()), false);
                        await page.locator('[name="name"]').fill('TEST Guest');
                        await page.locator('[name="email"]').fill('guest@example.invalid');
                        await page.locator('[name="phone"]').fill('0000000000');
                        assert.equal(await localForm.evaluate(form => form.checkValidity()), true);
                        assert((await page.locator('body').innerText()).includes('Confirmată în 5starDesk'));
                        assert.equal(await page.locator('[name="confirm_real"]').count(), 0);
                    } else {
                        assert((await page.locator('body').innerText()).includes('DEZACTIVATĂ'));
                        assert((await page.locator('body').innerText()).includes('Perioade căutate frecvent'));
                        assert.equal(await page.locator('[name="action"]').inputValue(), 'aq_booking_settings');
                        assert.equal(await page.locator('[name="confirm_enable"]').isChecked(), false);
                        assert.equal(await page.locator('button[value="0"]').count(), 1);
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
                        return { connection: names('aq-channel-connection-form'), mapping: names('aq-channel-mapping-form'), read: names('aq-channel-read-form') };
                    });
                    assert(owners.connection.includes('t') && !owners.mapping.includes('t') && !owners.read.includes('t'));
                    assert(owners.mapping.some(name => name.startsWith('units[')) && !owners.read.some(name => name.startsWith('units[')));
                    await page.locator('[data-channel-tab="categories"]').click();
                    assert.equal(await page.locator('[name="mapping_scope"]').inputValue(), 'categories');
                    const choice = page.locator('[data-channel-offer]').nth(1);
                    if (file === 'channel') {
                        assert.equal(await choice.locator('option[value="12379:20001"]').count(), 1);
                        const category = choice.locator('xpath=..').locator('xpath=..');
                        const id = category.locator('[name$="[representative_id]"]');
                        const rate = category.locator('[name$="[rate_id]"]');
                        const initial = await id.inputValue();
                        await category.locator('[name$="[confirmed]"]').check();
                        await page.locator('[name="confirm_mapping"]').check();
                        await choice.selectOption('12379:20001');
                        assert.equal(await id.inputValue(), '12379');
                        assert.equal(await rate.inputValue(), '20001');
                        assert(await id.evaluate(el => el.readOnly));
                        assert.equal(await category.locator('[name$="[confirmed]"]').isChecked(), false);
                        assert.equal(await page.locator('[name="confirm_mapping"]').isChecked(), false);
                        const payload = await page.evaluate(() => Object.fromEntries(new FormData(document.getElementById('aq-channel-mapping-form'))));
                        assert.equal(payload['types[aq-room-02][offer_selection]'], '12379:20001');
                        assert(payload.discovery_revision && !payload.t && !payload.t1);
                        await choice.selectOption('');
                        assert.equal(await id.inputValue(), initial);
                        assert(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Category dropdown must not overflow the page');
                        const categoryAudit = await new AxeBuilder({ page }).analyze();
                        assert.equal(categoryAudit.violations.filter(v => ['serious', 'critical'].includes(v.impact)).length, 0);
                        await page.screenshot({ path: path.join(output, 'channel-categories-' + width + '.png'), fullPage: true });
                        await page.locator('[data-channel-open="check"]').click();
                        assert(await page.locator('#aq-channel-panel-check').isVisible());
                    } else {
                        assert.equal(await choice.locator('option').count(), 1);
                        assert((await page.locator('#aq-channel-panel-categories').innerText()).includes('Nu există o listă'));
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
        console.log('30 responsive browser scenarios passed: catalog, rooms, pricing, channel forms/scenarios and safe provider refusals; no serious/critical axe violations.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
