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
    <button class="button return-action cancel-action" type="button" id="secondary">Batal</button>
    <button class="button info-action" type="button" id="info">Pinda</button>
    <button class="button subtle" type="button" id="tertiary">Tindakan lain</button>
    <button class="button positive-action" type="submit" id="positive">Aktifkan Semula</button>
    <button class="button caution" type="submit" id="caution">Nyahaktifkan</button>
    <button class="button danger" type="submit" id="destructive">Padam</button>
    <button class="button danger subtle" type="button" id="destructive-menu">Padam melalui menu</button>
    <button class="button danger" data-destructive-confirm type="button" id="destructive-final">Sahkan Padam</button>
    <button class="button primary" aria-busy="true" type="button" id="processing">Menyimpan</button>
    <button class="button" type="button" disabled id="disabled">Tidak tersedia</button>
  </form>
  <div class="form-actions" id="red-pair"><button class="button danger" type="button">Padam</button><button class="button return-action cancel-action" type="button" id="red-cancel">Batal</button></div>
  <div class="form-actions"><button class="button caution" type="button">Nyahaktifkan</button><button class="button return-action cancel-action" type="button" id="caution-cancel">Batal</button></div>
  <div class="form-actions"><button class="button primary" type="button">Simpan</button><button class="button return-action cancel-action" type="button" id="blue-cancel">Batal</button></div>
  <div class="form-actions"><button class="button positive-action" type="button">Aktifkan</button><button class="button return-action cancel-action" type="button" id="green-cancel">Batal</button></div>
  <div class="form-actions"><button class="button danger" disabled type="button">Padam</button><button class="button return-action cancel-action" type="button" id="disabled-cancel">Batal</button></div>
  <div class="form-actions"><button class="button danger" type="button">Padam</button><button class="button return-action" type="button" id="return-control">Kembali</button><button class="button positive-action" type="button" id="undo-control">Batal Padam</button></div>
</main>
<dialog id="action-confirmation" aria-labelledby="action-confirmation-title" aria-describedby="action-confirmation-message">
  <h2 id="action-confirmation-title">Pengesahan tindakan</h2><p id="action-confirmation-message"></p>
  <div class="confirmation-actions"><button class="button return-action cancel-action" type="button" data-confirm-cancel autofocus>Batal</button>
  <button class="button primary" type="button" data-confirm-accept><svg class="icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" data-confirm-icon="continue"></svg><svg class="icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" data-confirm-icon="delete" hidden></svg><span class="action-label">Teruskan</span></button></div>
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
    primary: ['rgb(228, 237, 246)', 'rgb(36, 72, 104)'],
    secondary: ['rgb(251, 237, 237)', 'rgb(131, 39, 31)'],
    info: ['rgb(228, 237, 246)', 'rgb(49, 83, 111)'],
    tertiary: ['rgb(237, 240, 243)', 'rgb(67, 82, 102)'],
    positive: ['rgb(226, 238, 229)', 'rgb(40, 85, 59)'],
    caution: ['rgb(241, 213, 210)', 'rgb(118, 44, 38)'],
    destructive: ['rgb(251, 237, 237)', 'rgb(131, 39, 31)'],
    'destructive-menu': ['rgb(251, 237, 237)', 'rgb(131, 39, 31)'],
    'destructive-final': ['rgb(120, 37, 31)', 'rgb(255, 255, 255)'],
    processing: ['rgb(228, 234, 240)', 'rgb(82, 97, 117)'],
    disabled: ['rgb(228, 234, 240)', 'rgb(82, 97, 117)'],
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
            const edge = await button.evaluate(el => {
                const style = getComputedStyle(el);
                return [style.borderTopWidth, style.borderTopStyle, style.borderRadius];
            });
            assert.deepEqual(edge, ['1px','solid','4px'], variant + ' outlined square corners');
            if (!['processing', 'disabled'].includes(variant)) {
                assert.ok(contrast(ink, background) >= 4.5, variant + ' text contrast');
                assert.ok(height >= (width === 390 ? 44 : 38), variant + ' target size');
                if (variant !== 'destructive-final') assert.ok(contrast(border, background) >= 3, variant + ' boundary contrast against fill');
                assert.ok(contrast(border, 'rgb(255, 255, 255)') >= 3, variant + ' boundary contrast against white');
            }
        }
        // ABM-BTN-02: cancellation is quiet only in a stronger enabled red-family action group.
        for (const id of ['red-cancel', 'caution-cancel']) {
            const [background, ink, border, height] = await appearance(page.locator('#'+id));
            assert.equal(background, 'rgba(0, 0, 0, 0)', id+' transparent surface');
            assert.equal(border, 'rgba(0, 0, 0, 0)', id+' transparent outline');
            assert.equal(ink, themes.secondary[1], id+' semantic red text');
            assert.ok(height >= (width===390?44:38), id+' preserved target');
        }
        for (const id of ['blue-cancel','green-cancel','disabled-cancel','return-control']) {
            const [background,ink,border] = await appearance(page.locator('#'+id));
            assert.deepEqual([background,ink],themes.secondary,id+' retains return surface');
            assert.notEqual(border,'rgba(0, 0, 0, 0)',id+' retains outline');
        }
        assert.equal((await appearance(page.locator('#undo-control')))[0], themes.positive[0], 'Batal Padam remains distinct undo');
        await page.locator('#red-cancel').focus();
        await page.keyboard.press('Tab');
        await page.keyboard.press('Shift+Tab');
        assert.equal((await appearance(page.locator('#red-cancel')))[4], 'solid','borderless cancel keeps keyboard focus outline');
        const secondary = page.locator('#secondary'), tertiary = page.locator('#tertiary');
        await secondary.focus();
        await page.keyboard.press('Tab');
        await page.keyboard.press('Tab');
        assert.equal(await tertiary.evaluate(el => el === document.activeElement), true);
        assert.equal((await appearance(tertiary))[4], 'solid', 'visible keyboard focus');
        await secondary.hover();
        assert.equal((await appearance(secondary))[0], 'rgb(245, 222, 222)', 'return hover remains pale red');
        await tertiary.hover();
        assert.equal((await appearance(tertiary))[0], 'rgb(223, 229, 235)', 'tertiary hover stays slate');

        const dialog = page.getByRole('dialog');
        const accept = dialog.locator('[data-confirm-accept]');
        const cancel = dialog.locator('[data-confirm-cancel]');
        await page.locator('#draft').fill('Perubahan belum disimpan');
        await page.locator('#destructive').click();
        await dialog.waitFor();
        assert.equal((await appearance(accept))[0], themes.caution[0], 'unsaved-change prompt is a reversible red warning');
        assert.equal((await appearance(cancel))[2], 'rgba(0, 0, 0, 0)', 'red warning cancel is borderless');
        await accept.click();
        await dialog.getByText('Uji tindakan.').waitFor();
        await page.mouse.move(0, 0);
        assert.equal(await accept.textContent(), 'Sahkan Padam');
        assert.equal((await appearance(accept))[0], themes['destructive-final'][0], 'final destruction alone inherits deep red');
        assert.equal((await appearance(cancel))[0], 'rgba(0, 0, 0, 0)', 'final red cancel is visually quiet');
        await cancel.click();
        await dialog.waitFor({state: 'hidden'});

        await page.locator('#primary').click();
        await dialog.waitFor();
        await accept.click();
        await dialog.getByText('Uji tindakan.').waitFor();
        await page.mouse.move(0, 0);
        assert.equal(await accept.textContent(), 'Teruskan', 'later confirmation must not retain the delete label');
        assert.equal((await appearance(accept))[0], themes.primary[0], 'standard confirmation returns to blue');
        assert.equal((await appearance(cancel))[0], themes.secondary[0], 'blue confirmation retains outlined Batal');
        await cancel.click();
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'action controls overflow at ' + width);
    }
    console.log('Shared action hierarchy: desktop/mobile palette, contrast, focus, target sizes, disabled states and confirmation intent passed.');
} finally {
    await browser.close();
}
