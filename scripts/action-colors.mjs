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
    primary: ['rgb(49, 95, 141)', 'rgb(255, 255, 255)'],
    secondary: ['rgb(255, 255, 255)', 'rgb(51, 68, 90)'],
    tertiary: ['rgba(0, 0, 0, 0)', 'rgb(82, 97, 117)'],
    positive: ['rgb(212, 237, 221)', 'rgb(22, 74, 44)'],
    caution: ['rgb(255, 235, 185)', 'rgb(101, 64, 0)'],
    destructive: ['rgb(251, 222, 219)', 'rgb(131, 39, 31)'],
    'destructive-menu': ['rgba(0, 0, 0, 0)', 'rgb(131, 39, 31)'],
    processing: ['rgb(228, 234, 240)', 'rgb(98, 112, 132)'],
    disabled: ['rgb(228, 234, 240)', 'rgb(98, 112, 132)'],
};
try {
    const page = await browser.newPage();
    const appearance = node => node.evaluate(el => {
        const s = getComputedStyle(el);
        return [s.backgroundColor, s.color, s.borderTopColor, el.getBoundingClientRect().height, s.outlineStyle];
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
            const [background, ink, border, height] = await appearance(button);
            assert.deepEqual([background, ink], expected, variant + ' at ' + width);
            if (!['processing', 'disabled'].includes(variant)) {
                assert.ok(contrast(ink, background) >= 4.5, variant + ' text contrast');
                assert.ok(height >= (width === 390 ? 44 : 38), variant + ' target size');
                if (variant === 'secondary') assert.ok(contrast(border, background) >= 3, 'secondary boundary contrast');
                if (['positive', 'caution', 'destructive'].includes(variant)) assert.ok(contrast(border, 'rgb(255, 255, 255)') >= 3, variant + ' boundary contrast against white');
            }
        }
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
        assert.equal((await appearance(accept))[0], themes.caution[0], 'unsaved-change prompt is caution, not red');
        await accept.click();
        await dialog.getByText('Uji tindakan.').waitFor();
        assert.equal(await accept.textContent(), 'Sahkan Padam');
        assert.equal((await appearance(accept))[0], themes.destructive[0], 'final destruction inherits red');
        await cancel.click();
        await dialog.waitFor({state: 'hidden'});

        await page.locator('#primary').click();
        await dialog.waitFor();
        await accept.click();
        await dialog.getByText('Uji tindakan.').waitFor();
        assert.equal(await accept.textContent(), 'Teruskan', 'later confirmation must not retain the delete label');
        assert.equal((await appearance(accept))[0], themes.primary[0], 'standard confirmation returns to blue');
        await cancel.click();
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'action controls overflow at ' + width);
    }
    console.log('Shared action hierarchy: desktop/mobile palette, contrast, focus, target sizes, disabled states and confirmation intent passed.');
} finally {
    await browser.close();
}
