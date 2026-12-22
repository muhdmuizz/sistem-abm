import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from '@playwright/test';

const browser = await chromium.launch(process.env.ABM_CHROMIUM_PATH ? {executablePath: process.env.ABM_CHROMIUM_PATH} : {});
const css = await readFile(new URL('../public/abm.css', import.meta.url), 'utf8');
const js = await readFile(new URL('../public/abm.js', import.meta.url), 'utf8');
const markup = `<!doctype html><html lang="ms"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body class="app-body"><main id="content">
  <form data-track-unsaved><label>Catatan <input id="draft"></label></form>
  <form data-confirm="Uji tindakan.">
    <button class="button primary" type="submit" id="primary">Simpan</button>
    <button class="button" type="button" id="secondary">Batal</button>
    <button class="button subtle" type="button" id="tertiary">Tindakan lain</button>
    <button class="button positive-action" type="submit" id="positive">Aktifkan Semula</button>
    <button class="button caution" type="submit" id="caution">Nyahaktifkan</button>
    <button class="button danger" type="submit" id="destructive">Padam</button>
    <button class="button danger subtle" type="button" id="destructive-menu">Padam melalui menu</button>
    <button class="button primary" aria-busy="true" type="button" id="processing">Menyimpan</button>
    <button class="button" type="button" disabled id="disabled">Tidak tersedia</button>
  </form>
<article class="bid-card">
    <div class="bid-card-actions"><a class="button bid-activation-action primary" id="activate-normal" href="#normal">
      <svg class="icon" width="18" height="18" aria-hidden="true" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>Aktifkan Bidaan</a></div>
    <div class="bid-card-actions"><a class="button bid-activation-action primary" id="activate-override" href="#override">
      <svg class="icon" width="18" height="18" aria-hidden="true" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>Aktifkan Bidaan</a></div>
  </article>
</main>
<dialog id="action-confirmation" aria-labelledby="action-confirmation-title" aria-describedby="action-confirmation-message">
  <h2 id="action-confirmation-title">Pengesahan tindakan</h2><p id="action-confirmation-message"></p>
  <div class="confirmation-actions"><button class="button" type="button" data-confirm-cancel autofocus>Batal</button>
  <button class="button primary" type="button" data-confirm-accept>Teruskan</button></div>
</dialog></body></html>`;

function rgb(cssColor) {
    const values = cssColor.match(/[.\d]+/g).map(Number);
    return values[3] === 0 ? [255, 255, 255] : values.slice(0, 3);
}
function luminance(c) {
    return c.map(x => x / 255).map(x => x <= .04045 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4)
        .reduce((sum, x, i) => sum + x * [.2126, .7152, .0722][i], 0);
}
function contrast(a, b) {
    const first = luminance(rgb(a)), second = luminance(rgb(b));
    return (Math.max(first, second) + .05) / (Math.min(first, second) + .05);
}
const themes = {
    primary: ['rgb(49, 95, 141)', 'rgb(255, 255, 255)', 'rgb(32, 74, 115)'],
    secondary: ['rgb(238, 242, 246)', 'rgb(51, 68, 90)', 'rgb(124, 141, 161)'],
    tertiary: ['rgb(248, 250, 251)', 'rgb(82, 97, 117)', 'rgb(132, 145, 160)'],
    positive: ['rgb(212, 237, 221)', 'rgb(22, 74, 44)', 'rgb(86, 134, 106)'],
    caution: ['rgb(252, 233, 230)', 'rgb(150, 61, 54)', 'rgb(166, 77, 68)'],
    destructive: ['rgb(251, 222, 219)', 'rgb(131, 39, 31)', 'rgb(131, 39, 31)'],
    'destructive-menu': ['rgb(251, 222, 219)', 'rgb(131, 39, 31)', 'rgb(131, 39, 31)'],
    processing: ['rgb(228, 234, 240)', 'rgb(98, 112, 132)', 'rgb(209, 219, 229)'],
    disabled: ['rgb(228, 234, 240)', 'rgb(98, 112, 132)', 'rgb(209, 219, 229)'],
};
try {
    const page = await browser.newPage();
    const appearance = node => node.evaluate(el => {
        const s = getComputedStyle(el);
        return [s.backgroundColor, s.color, s.borderTopColor, el.getBoundingClientRect().height, s.outlineStyle, s.borderRadius, s.fontSize, s.fontWeight, s.cursor, s.borderTopWidth];
    });
    for (const width of [1440, 390]) {
        await page.setViewportSize({width, height: 900});
        await page.setContent(markup);
        await page.addStyleTag({content: css});
        await page.addScriptTag({content: js});
        // abm.js initialises at DOMContentLoaded in a normal page load.
        await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
        for (const [variant, expected] of Object.entries(themes)) {
            const button = page.locator('#' + variant);
            const [background, ink, border, height, , radius, fontSize, fontWeight, cursor, borderWidth] = await appearance(button);
            assert.deepEqual([background, ink, border], expected, variant + ' at ' + width);
            assert.equal(radius, '4px', variant + ' nearly-square corner radius');
            assert.equal(fontSize, '13px', variant + ' label size');
            assert.equal(fontWeight, '600', variant + ' label weight');
            assert.ok(height >= (width === 390 ? 44 : 40), variant + ' target size');
            if (variant === 'processing') assert.equal(cursor, 'progress', 'processing state cursor');
            if (!['processing', 'disabled'].includes(variant)) {
                assert.ok(contrast(ink, background) >= 4.5, variant + ' text contrast');
                assert.ok(contrast(border, 'rgb(255, 255, 255)') >= 3, variant + ' outline contrast against surrounding light surface');
                assert.ok(parseFloat(borderWidth) >= 1, variant + ' visible outline');
                if (['primary', 'destructive'].includes(variant)) assert.equal(borderWidth, '2px', variant + ' emphasized outline');
            }
        }
        const activationSizes = [];
        for (const id of ['activate-normal','activate-override']) {
            const sizes = await page.locator('#' + id).evaluate(el => ({
                button: el.getBoundingClientRect().width,
                parent: el.parentElement.getBoundingClientRect().width,
                height: el.getBoundingClientRect().height,
                font: getComputedStyle(el).font,
                border: getComputedStyle(el).borderTopWidth,
                padding: getComputedStyle(el).padding,
                whiteSpace: getComputedStyle(el).whiteSpace,
                background: getComputedStyle(el).backgroundColor,
                color: getComputedStyle(el).color,
            }));
            assert.ok(sizes.button < 200 && sizes.button < sizes.parent, id + ' content-sized action');
            assert.ok(sizes.height >= (width === 390 ? 44 : 40), id + ' preserves target height');
            activationSizes.push(sizes);
        }
        console.log('Activation fixture geometry '+width+'px:', JSON.stringify(activationSizes));
        assert.ok(Math.abs(activationSizes[0].button - activationSizes[1].button) <= 1 && Math.abs(activationSizes[0].height - activationSizes[1].height) <= 1, 'normal and override activation have matching geometry at '+width+'px: '+JSON.stringify(activationSizes));
        assert.deepEqual([activationSizes[0].background, activationSizes[0].color], [activationSizes[1].background, activationSizes[1].color], 'activation launcher must have same fill and ink');
        const secondary = page.locator('#secondary'), tertiary = page.locator('#tertiary');
        await secondary.focus();
        await page.keyboard.press('Tab');
        assert.equal(await tertiary.evaluate(el => el === document.activeElement), true);
        assert.equal((await appearance(tertiary))[4], 'solid', 'visible keyboard focus');
        await secondary.hover();
        assert.equal((await appearance(secondary))[0], 'rgb(229, 239, 249)', 'secondary hover should be pale blue');
        await tertiary.hover();
        assert.equal((await appearance(tertiary))[0], 'rgb(229, 239, 249)', 'tertiary hover should be pale blue');

        const dialog = page.getByRole('dialog');
        const accept = dialog.locator('[data-confirm-accept]');
        const cancel = dialog.locator('[data-confirm-cancel]');
        await page.locator('#draft').fill('Perubahan belum disimpan');
        await page.locator('#destructive').click();
        await dialog.waitFor();
        assert.deepEqual((await appearance(accept)).slice(1, 3), themes.caution.slice(1, 3), 'unsaved-change prompt is red-toned caution, distinct from permanent deletion');
        await accept.click();
        await dialog.getByText('Uji tindakan.').waitFor();
        assert.equal(await accept.textContent(), 'Sahkan Padam');
        assert.deepEqual((await appearance(accept)).slice(1, 3), themes.destructive.slice(1, 3), 'final destruction inherits dark red outline');
        await cancel.click();
        await dialog.waitFor({state: 'hidden'});

        await page.locator('#primary').click();
        await dialog.waitFor();
        await accept.click();
        await dialog.getByText('Uji tindakan.').waitFor();
        assert.equal(await accept.textContent(), 'Teruskan', 'later confirmation must not retain the delete label');
        assert.deepEqual((await appearance(accept)).slice(1, 3), themes.primary.slice(1, 3), 'standard confirmation returns to blue outline');
        await cancel.click();
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'action controls overflow at ' + width);
    }
    console.log('Shared outline hierarchy: desktop/mobile palette, contrast, focus, compact activation, target sizes, disabled states and confirmation intent passed.');
} finally {
    await browser.close();
}
