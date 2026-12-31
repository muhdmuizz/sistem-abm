const { chromium } = await import(process.env.ABM_PLAYWRIGHT_MODULE || '@playwright/test');
import assert from 'node:assert/strict';
const base = process.env.ABM_UI_BASE || 'http://127.0.0.1:4173';
const browser = await chromium.launch(process.env.ABM_CHROMIUM_PATH ? {executablePath: process.env.ABM_CHROMIUM_PATH} : {});
try {
    for (const javascriptEnabled of [true, false]) {
        const page = await browser.newPage({ javaScriptEnabled: javascriptEnabled });
        // Geometry compares two synthetic pages under a single, deterministic font policy.
        // Remote Google Fonts may resolve for only one page (or swap while measuring).
        // Test the real declared system fallback on both pages, rather than depend on CI network.
        await page.route('https://fonts.googleapis.com/**', route => route.abort());
        await page.route('https://fonts.gstatic.com/**', route => route.abort());
        const settleLayout = async () => {
            // In a scripting-disabled context the browser may suppress page-scheduled
            // callbacks, so poll FontFaceSet.status and force synchronous layout instead.
            if (javascriptEnabled) await page.evaluate(() => document.fonts.ready.then(() => true));
            let previous;
            for (let attempt = 0; attempt < 40; attempt++) {
                const state = await page.evaluate(() => {
                    const card = document.querySelector('.bid-card').getBoundingClientRect();
                    const action = document.querySelector('.bid-card .button').getBoundingClientRect();
                    return { fonts: document.fonts.status, card: [card.x,card.y,card.width,card.height],
                        action: [action.x,action.y,action.width,action.height] };
                });
                const current = JSON.stringify(state);
                if (state.fonts === 'loaded' && current === previous) return;
                previous = current;
                await new Promise(resolve => setTimeout(resolve, 50));
            }
            throw Error('Activation card layout did not settle with loaded fonts');
        };
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        for (const width of [320, 390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto(base + '/btn-01-preparer-2028.html', {waitUntil: 'load'});
            await settleLayout();
            const form = page.locator('form[data-bid-activate]');
            const action = form.getByRole('button', { name: 'Aktifkan Bidaan' });
            const target = await form.getAttribute('action');
            assert.equal(await form.getAttribute('method'), 'post');
            const context = await form.locator('[name=activation_context]').inputValue();
            const revision = await form.locator('[name=semakan]').inputValue();
            const token = await form.locator('[name=_token]').inputValue();
            assert.equal(revision, '0');
            assert.ok(token);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false);
            assert.equal(await action.isVisible(), true);
            const metrics = el => {
                const box = el.getBoundingClientRect(), card = el.closest('.bid-card').getBoundingClientRect();
                const style = getComputedStyle(el);
                return { width: box.width, height: box.height, x: box.left-card.left, y: box.top-card.top,
                    background: style.backgroundColor, radius: style.borderRadius, border: style.borderTopWidth };
            };
            const directMetrics = await action.evaluate(metrics);
            if (javascriptEnabled) {
                await page.screenshot({ path: 'storage/app/ui-qa/bid-direct-' + width + '.png', fullPage: true });
            }
            let posts = 0;
            await page.route(target, async route => {
                assert.equal(route.request().method(), 'POST');
                const payload = new URLSearchParams(route.request().postData());
                assert.equal(payload.get('activation_context'), context);
                assert.equal(payload.get('semakan'), revision);
                assert.equal(payload.get('_token'), token);
                posts++;
                await route.fulfill({ status: 303, headers: { location: base + '/bid-os.html' } });
            });
            await action.click();
            await page.waitForURL(base + '/bid-os.html');
            assert.equal(posts, 1);
            await page.unroute(target);
            await page.goto(base + '/btn-01-admin-2028.html', {waitUntil: 'load'});
            await settleLayout();
            assert.equal(await page.locator('form[data-bid-activate]').count(), 0);
            const override = page.getByRole('link', { name: 'Aktifkan Bidaan' });
            assert.equal(await override.count(), 1);
            assert.deepEqual(await override.evaluate(metrics), directMetrics);
        }
        assert.deepEqual(errors, []);
        await page.close();
    }
    console.log('One click: POST, context/revision/CSRF, redirect; 6 viewport/JS combinations and override link passed.');
} finally {
    await browser.close();
}
