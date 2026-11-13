const assert = require('node:assert/strict');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');

(async () => {
    const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        for (const width of [1280, 390]) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto('https://strackot.com.br/?creatures', { waitUntil: 'networkidle' });
            const field = page.locator('#eclipse-creature-query');
            assert(await field.isVisible(), 'search must be visible');
            const tiles = page.locator('.ec-content-creature-grid > div > div');
            const total = await tiles.count();
            assert(total > 0, 'catalogue must contain creatures');
            await field.focus();
            assert(await field.evaluate(el => el === document.activeElement), 'keyboard focus');
            await field.fill('acid blob');
            const matches = await tiles.evaluateAll(nodes => nodes.filter(n => !n.hidden).map(n => n.textContent.trim().toLowerCase()));
            assert(matches.length > 0 && matches.every(n => n.includes('acid blob')), 'matching creatures only');
            await field.fill('zzzz-no-such-creature');
            assert.equal(await tiles.evaluateAll(nodes => nodes.filter(n => !n.hidden).length), 0);
            assert((await page.locator('[data-eclipse-creature-results]').innerText()).startsWith('0 de '));
            await field.fill('');
            assert.equal(await tiles.evaluateAll(nodes => nodes.filter(n => !n.hidden).length), total);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, 'horizontal overflow');
            assert.deepEqual(await page.locator('img').evaluateAll(nodes => nodes.filter(n => n.complete && !n.naturalWidth && n.getAttribute('src')).map(n => n.src)), [], 'broken images');
            await tiles.locator('a').first().click();
            await page.waitForLoadState('networkidle');
            assert(await page.locator('.ec-content-creature-detail').isVisible(), 'creature detail link');
            console.log(`PASS: ${width}px, ${total} creatures, search/missing/clear, keyboard, images and detail`);
        }
        assert.deepEqual(errors, [], 'JavaScript errors');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
