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
            for (const file of ['hotel-info', 'hotel-item', 'category', 'room', 'pricing']) {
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
        console.log('15 responsive browser scenarios passed: tabs, catalog icons/search/room selector, editable pricing/child rows/conditional fields; no serious/critical axe violations.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
