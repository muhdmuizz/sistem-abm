const { chromium } = await import(process.env.ABM_PLAYWRIGHT_MODULE || '@playwright/test');
import assert from 'node:assert/strict';
const base = process.env.ABM_UI_BASE || 'http://127.0.0.1:4173';
const browser = await chromium.launch(process.env.ABM_CHROMIUM_PATH ? {executablePath:process.env.ABM_CHROMIUM_PATH} : {});
try {
    const page = await browser.newPage();
    const errors=[];
    page.on('pageerror', error=>errors.push(error.message));
    for (const width of [320, 390, 1440, 1920]) {
        await page.setViewportSize({width,height:900});
        for (const [name, active, activation] of [
            ['never-activated',false,true], ['active',true,false], ['mixed',true,true], ['closed',false,false]
        ]) {
            await page.goto(base+'/mystep-card-'+name+'.html');
            const card=page.locator('#os-mystep');
            assert.equal(await card.count(),1);
            assert.equal(await card.locator('.status-pill').innerText(),active?'Diaktifkan':'Belum Aktif');
            assert.equal(await card.evaluate(el=>el.classList.contains('inactive')),!active);
            assert.equal(await card.locator('a.button.primary').count(),active?1:0);
            assert.equal(await card.locator('form[data-os-activate] > button.positive-action').count(),activation?1:0);
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
            assert.equal(await card.evaluate(el=>el.scrollWidth>el.clientWidth+1),false);
            if (width===390||width===1440) await card.screenshot({path:'storage/app/ui-qa/mystep-'+name+'-'+width+'.png'});
        }
    }
    assert.deepEqual(errors,[]);
    console.log('MySTEP: 16 card state/viewport checks passed.');
} finally {
    await browser.close();
}
