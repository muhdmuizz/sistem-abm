// ABM-PDF-01: real captured role-scoped page layout, explicit preference request and
// local download lifecycle. The intercepted PDF is the actual synthetic server output.
import { chromium } from '@playwright/test';
import fs from 'node:fs';
const browser=await chromium.launch();
const page=await browser.newPage({acceptDownloads:true});
try {
    for(const width of [1920,1440,768,600,390,320]) {
        await page.setViewportSize({width,height:900});
        for(const fixture of ['jana-analisis','jana-rumusan','excel-export']) {
            await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
            await page.getByRole('heading',{name:'Jana Laporan',exact:true}).waitFor();
            if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Jana Laporan overflow '+fixture+' '+width);
            if(await page.locator('.report-tabs [aria-current="page"]').count()!==1)throw Error('Selected report tab missing');
            if(fixture!=='excel-export') {
                if(await page.locator('[data-report-context-submit]').isVisible())throw Error('Filter fallback visible');
                if(!await page.locator('[data-pdf-submit]').isVisible())throw Error('PDF action unavailable');
                if(fixture==='jana-analisis'&&await page.locator('#report-compare').inputValue()!=='2026')throw Error('Latest comparison default incorrect');
                if(fixture==='jana-rumusan'){
                    await page.locator('[data-report-picker] summary').click();
                    const picker=page.locator('[data-report-picker]');
                    const check=picker.locator('input[name="os_ids[]"]').first();
                    const rect=await check.boundingBox();
                    if(!rect||rect.width>21||rect.height>21)throw Error('OS picker checkbox sizing');
                    await picker.locator('[data-report-all]').check();
                    if(await picker.locator('[data-report-count]').textContent()!=='1 dipilih')throw Error('OS selection count');
                    await picker.locator('[data-report-clear]').click();
                    if(await check.isChecked())throw Error('OS clear selection failed');
                    await picker.locator('[data-report-search]').fill('tiada padanan sintetik');
                    if(await check.isVisible())throw Error('OS search did not filter');
                    await picker.locator('[data-report-search]').fill('');
                    await check.check();
                }
            } else {
                if(!await page.locator('[data-export-form]').isVisible())throw Error('Existing Excel form lost');
                await page.locator('input[name="skop"][value="program"]').check();
                const bids=page.locator('[data-export-selection="bidaan"]');
                if(!await bids.isVisible()||await page.locator('[data-export-selection="os"]').isVisible())throw Error('Programme-only scope must select Bidaan');
                if(await page.locator('#export-reason').isVisible())throw Error('Programme-only scope must not require payroll reason');
                await bids.locator('summary').click();
                await bids.locator('input[name="bidaan_ids[]"]').first().check();
                const payload=await page.locator('[data-export-form]').evaluate(form=>Array.from(new FormData(form).keys()));
                if(payload.includes('os_ids[]')||payload.includes('alasan')||!payload.includes('bidaan_ids[]'))throw Error('Programme-only form payload');
                if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Programme-only picker overflow '+width);
            }
            await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-169-'+width+'.png',fullPage:true});
        }
    }
    await page.setViewportSize({width:1440,height:900});
    await page.goto('http://127.0.0.1:4173/jana-analisis.html');
    let preference=null;
    await page.route('**/tahun-perbandingan',async route=>{preference=route.request().postDataJSON();await route.fulfill({status:204});});
    await page.locator('[data-report-context]').evaluate(form=>form.addEventListener('submit',e=>{e.preventDefault();form.dataset.saved='yes';}));
    await page.locator('#report-compare').selectOption('2025');
    await page.waitForFunction(()=>document.querySelector('[data-report-context]').dataset.saved==='yes');
    if(Number(preference?.banding)!==2025)throw Error('Explicit comparison preference not sent');
    await page.unroute('**/tahun-perbandingan');
    await page.goto('http://127.0.0.1:4173/jana-analisis.html');
    await page.route('**/tahun-perbandingan',route=>route.fulfill({status:503,json:{message:'Unsuccessful'}}));
    await page.locator('#report-compare').selectOption('2025');
    await page.locator('[data-comparison-error]').waitFor();
    if(await page.locator('#report-compare').inputValue()!=='2026')throw Error('Failed preference should retain the displayed report context');
    await page.unroute('**/tahun-perbandingan');
    await page.goto('http://127.0.0.1:4173/jana-analisis.html');
    const pdf=fs.readFileSync('storage/app/ui-qa/jana-analisis.pdf');
    let requests=0;
    await page.route('**/jana-laporan/pdf',async route=>{
        requests++;
        await new Promise(resolve=>setTimeout(resolve,180));
        await route.fulfill({status:200,contentType:'application/pdf',headers:{'Content-Disposition':'attachment; filename="ABM-2028-analisis-semasa.pdf"'},body:pdf});
    });
    const download=page.waitForEvent('download');
    await page.locator('[data-pdf-submit]').click();
    await page.locator('[data-pdf-submit]').waitFor({state:'visible'});
    await page.locator('[data-pdf-submit]').evaluate(b=>b.click());
    if((await download).suggestedFilename()!=='ABM-2028-analisis-semasa.pdf')throw Error('PDF download filename');
    await page.waitForFunction(()=>!document.querySelector('[data-pdf-submit]').disabled);
    if(requests!==1)throw Error('Duplicate PDF request');
    await page.unroute('**/jana-laporan/pdf');
    await page.route('**/jana-laporan/pdf',route=>route.fulfill({status:422,json:{errors:{jenis:['Cuba lagi.']}}}));
    await page.locator('[data-pdf-submit]').click();
    await page.locator('[data-pdf-error]').waitFor();
    if(!await page.locator('[data-pdf-submit]').isEnabled())throw Error('PDF retry not recovered');
    console.log('Jana Laporan: six widths, explicit preference, scoped OS picker, duplicate download and retry passed.');
} finally {await browser.close();}
