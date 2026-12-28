import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import {pathToFileURL} from 'node:url';
const {chromium} = process.env.ABM_PLAYWRIGHT_MODULE
    ? await import(pathToFileURL(process.env.ABM_PLAYWRIGHT_MODULE).href)
    : await import('@playwright/test');
const fixtureDir = process.env.ABM_UI_FIXTURE_DIR || path.resolve('storage/app/ui-qa');
const publicDir = path.resolve('public');
const origin = 'http://127.0.0.1:4173';
const types = {'.html':'text/html; charset=utf-8','.css':'text/css','.js':'text/javascript','.png':'image/png','.svg':'image/svg+xml','.woff2':'font/woff2','.ico':'image/x-icon'};
const browser = await chromium.launch();
const page = await browser.newPage({viewport:{width:1440,height:900}});
let failing = false;
let requested = [];
const fixture = name => path.join(fixtureDir,name+'.html');
const route = async r => {
    const u = new URL(r.request().url());
    if(u.origin!==origin || r.request().method()!=='GET') return r.abort();
    let name = path.basename(u.pathname);
    if(u.pathname==='/pentadbiran/aktiviti-kewangan'){
        const query = u.searchParams.get('q') || '';
        requested.push(query);
        if(failing) return r.fulfill({status:503,body:'Synthetic search failure'});
        if(query==='slow') {await new Promise(resolve=>setTimeout(resolve,500));}
        name = query ? (query.includes('IPG') ? 'permissions-search-ipg.html':'permissions-empty.html') : 'permissions-index-full.html';
    }
    const file=[path.join(fixtureDir,name),path.join(publicDir,name)].find(f=>fs.existsSync(f)&&fs.statSync(f).isFile());
    if(!file) return r.fulfill({status:404,body:'Fixture resource unavailable'});
    return r.fulfill({path:file,contentType:types[path.extname(file)]||'application/octet-stream'}).catch(()=>{});
};
const widths=[1600,1440,1280,768,640,390,320];
const fixtures=['permissions','permissions-hierarchy','permissions-category','permissions-ptj','permissions-ptj-with-places','permissions-workplace','permissions-index-full','permissions-search-ipg','permissions-empty','permissions-ipg','permissions-conflict'];
const measurements=[];
try {
    await page.route('**/*',route);
    for(const f of fixtures){
        assert(fs.existsSync(fixture(f)),'Expected fixture '+f);
        for(const width of widths){
            await page.setViewportSize({width,height:900});
            await page.goto(origin+'/'+f+'.html');
            const group=page.locator('[data-permission-activity]').first();
            if(await group.count() && !(await group.evaluate(e=>e.open))) await group.locator(':scope > summary').click();
            const tree=page.locator('.permission-tree').first();
            if(await tree.count() && !(await tree.evaluate(e=>e.open))) await tree.locator('summary').click();
            const places=page.locator('#permission-workplaces details');
            if(await places.count() && !(await places.evaluate(e=>e.open)))await places.locator('summary').click();
            const measure=await page.evaluate(()=>{
                const rect=e=>e.getBoundingClientRect();
                const visible=e=>e.getClientRects().length>0 && getComputedStyle(e).visibility!=='hidden';
                const tables=[...document.querySelectorAll('.permission-category table')];
                const columns=tables.map(t=>[...t.querySelectorAll('thead th')].map(e=>rect(e).x));
                const badTargets=[...document.querySelectorAll('.permission-index .button,.permission-editor .button,.permission-choice')]
                    .filter(visible).filter(e=>rect(e).height<(innerWidth<768?43.5:39.5)).length;
                const rows=[...document.querySelectorAll('.permission-ptj-group')].filter(t=>t.querySelector('.permission-tree[open]'));
                const childDelta=rows.map(t=>{
                    const parent=t.querySelector('.permission-ptj-row .abm-action-cell .button'), child=t.querySelector('.permission-child-action .button');
                    if(!parent||!child)return 0;
                    const p=rect(parent),c=rect(child);return Math.abs(p.x+p.width/2-c.x-c.width/2);
                });
                const os=document.querySelector('details.permission-activity[open] .permission-os-row');
                const osGap=os?rect(os.querySelector('select')).x-rect(os.querySelector('.permission-os-title span:last-child')).right:null;
                const form=document.querySelector('details.permission-activity[open] form');
                const save=form?.querySelector('.permission-save button[type=submit]');
                return {overflow:document.documentElement.scrollWidth-innerWidth,columns,childDelta,badTargets,osGap,formHeight:form?rect(form).height:null,saveText:save?.innerText.trim()};
            });
            assert(measure.overflow<=1, f+' '+width+' overflow '+measure.overflow);
            assert.equal(measure.badTargets,0,f+' '+width+' touch/control dimensions');
            if(width>=768){
                for(const c of measure.columns) if(measure.columns.length>1)c.forEach((x,i)=>assert(Math.abs(x-measure.columns[0][i])<=1,f+' '+width+' drifting columns'));
                assert(measure.childDelta.every(d=>d<=1),f+' '+width+' child action drift '+measure.childDelta);
                if(measure.osGap!==null&&width>=1280)assert(measure.osGap<600,f+' OS separation');
            }
            if(f==='permissions-category'&&width===390){assert(measure.formHeight<4500,'25-OS form not compacted');assert.equal(measure.saveText,'Simpan Tetapan');}
            if(f==='permissions-ipg')assert.equal(await page.locator('[data-permission-activity]').count(),1,'IPG scope shape');
            if(f==='permissions-empty')assert.equal(await page.locator('.pagination').count(),0,'Empty pagination');
            measurements.push({f,width,...measure});
            if([1440,390].includes(width)&&['permissions-index-full','permissions-category','permissions-ipg','permissions-conflict','permissions-empty'].includes(f))
                await page.screenshot({path:path.join(fixtureDir,'batch208-'+f+'-'+width+'.png'),fullPage:false});
        }
    }
    await page.setViewportSize({width:1440,height:900});
    await page.goto(origin+'/permissions-category.html');
    const group=page.locator('[data-permission-activity]').first();
    await group.locator('summary').click();
    const parent=group.locator('[data-parent-setting="yes"] .permission-choice');
    await parent.selectOption('allow');
    await group.locator('[data-permission-choice-all="allow"]').click();
    assert((await group.locator('.permission-preview').innerText()).includes('25 OS dibenarkan'),'Bulk preview');
    assert((await group.locator('[data-permission-summary]').innerText()).includes('25 / 25'),'Draft summary not updated');
    await group.locator('summary').click();
    assert(await group.locator('[data-permission-draft]').isVisible(),'Collapsed draft marker');
    await group.locator('summary').click();
    await parent.selectOption('deny');
    assert((await group.locator('[data-permission-summary]').innerText()).includes('0 / 25'),'Parent masking');
    assert((await group.locator('[data-parent-setting="no"] select').evaluateAll(nodes=>nodes.map(n=>n.value))).every(v=>v==='allow'),'Parent erased OS selection');
    await group.locator('[data-permission-review]').click();
    assert(await group.locator('textarea').evaluate(n=>n===document.activeElement),'Save link did not focus reason');
    await group.locator('textarea').fill('Synthetic reason');
    await group.locator('button[type=submit]').click();
    assert(await page.locator('#action-confirmation').evaluate(n=>n.open));
    assert.equal(await page.locator('#action-confirmation').evaluate(()=>document.activeElement.textContent.trim()),'Batal');
    await page.keyboard.press('Escape');
    assert(await group.locator('button[type=submit]').evaluate(n=>n===document.activeElement),'Focus not restored');
    await page.goto(origin+'/permissions-category.html');
    const reasonGroup=page.locator('[data-permission-activity]').first();
    await reasonGroup.locator('summary').click();await reasonGroup.locator('textarea').fill('Reason only');
    await reasonGroup.locator('summary').click();
    assert(await reasonGroup.locator('[data-permission-draft]').isVisible(),'Reason-only change not surfaced');
    await page.goto(origin+'/permissions-conflict.html');
    const conflict=page.locator('[data-permission-conflict="yes"]');
    assert.equal(await conflict.count(),1);assert.equal(await conflict.locator('button[type=submit]').count(),0,'Stale submit still actionable');
    assert(await conflict.locator('textarea').inputValue(),'Conflict draft lost');
    await page.goto(origin+'/permissions-ptj-with-places.html');
    await page.locator('#permission-workplaces details > summary').click();
    const local=page.locator('#permission-place-search');
    await local.fill('Sekolah Ujian B');
    assert.equal(await page.locator('[data-permission-place]:visible').count(),1);
    assert.equal(await page.locator('[data-permission-place]:visible mark').count(),1);
    await local.fill('not-a-place');
    assert(await page.locator('[data-permission-place-empty]').isVisible());
    assert((await page.locator('[data-permission-place-count]').innerText()).includes('0 tempat'));
    await local.locator('..').locator('[data-review-clear]').click();
    assert.equal(await page.locator('[data-permission-place]:visible').count(),2);
    assert(await local.evaluate(n=>n===document.activeElement));
    await page.goto(origin+'/permissions-index-full.html');
    const q=page.locator('#permission-search');
    assert(!(await page.locator('[data-permission-search-submit]').isVisible()),'Enhanced search left redundant submit visible');
    await q.fill('slow');await page.waitForFunction(()=>document.querySelector('[data-permission-search-progress]').hidden===false);
    await q.fill('IPG Kampus');
    await page.waitForFunction(()=>document.querySelector('#permission-results mark')?.textContent.includes('IPG Kampus'));
    await page.waitForTimeout(500);
    assert((await page.locator('#permission-results').innerText()).includes('IPG Kampus'),'Stale result replaced newer query');
    assert(await q.evaluate(n=>n===document.activeElement));
    assert(requested.includes('slow')&&requested.includes('IPG Kampus'));
    failing=true;await q.fill('error');
    await page.waitForFunction(()=>!document.querySelector('[data-permission-search-error]').hidden);
    assert((await page.locator('#permission-results').innerText()).includes('IPG Kampus'),'Failure erased previous results');
    failing=false;await page.locator('[data-permission-search-retry]').click();
    await page.waitForFunction(()=>document.querySelector('#permission-results').innerText.includes('Tiada PTJ atau Tempat Bertugas ditemui.'));
    assert.equal(await page.locator('.pagination').count(),0);
    await q.locator('..').locator('[data-review-clear]').click();
    await page.waitForFunction(()=>document.querySelector('#permission-results').innerText.includes('69 PTJ'));
    assert(await q.evaluate(n=>n===document.activeElement));
    // Keyboard tooltip uses the existing shared pattern.
    const btn=page.locator('.permission-ptj-row .reference-action .button').first();
    await btn.focus();await page.keyboard.press('Shift+Tab');await page.keyboard.press('Tab');
    assert(await btn.evaluate(n=>n.matches(':focus-visible')),'Keyboard focus missing');
    assert(await btn.locator('..').locator('.reference-action-tip').isVisible(),'Focus tooltip missing');
    const noJS=await browser.newPage({javaScriptEnabled:false,viewport:{width:390,height:900}});
    await noJS.route('**/*',route);await noJS.goto(origin+'/permissions-index-full.html');
    assert(await noJS.locator('[data-permission-search-submit]').isVisible(),'No-JS GET fallback gone');
    await noJS.goto(origin+'/permissions-category.html');await noJS.locator('[data-permission-activity] summary').first().click();
    assert(await noJS.locator('.permission-save button[type=submit]').first().isVisible(),'No-JS native save gone');
    await noJS.close();
    fs.writeFileSync(path.join(fixtureDir,'batch208-geometry.json'),JSON.stringify(measurements,null,2));
    console.log('Batch 208: '+measurements.length+' responsive measurements, draft/parent masking, reachable save, stale revision, search match/stale/error/retry, local clear and tooltip checks passed.');
}finally{await browser.close();}
