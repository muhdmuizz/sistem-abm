import { chromium } from '@playwright/test';
const browser=await chromium.launch(process.env.ABM_CHROMIUM_PATH?{executablePath:process.env.ABM_CHROMIUM_PATH}:{});
const page=await browser.newPage();
try {
    for (const width of [1920,1440,1024,768,600,390,320]) {
        await page.setViewportSize({width,height:900});
        for (const f of ['registration-form','registration-requester-list','registration-requester-detail','registration-admin-list','registration-admin-detail']) {
            await page.goto('http://127.0.0.1:4173/'+f+'.html');
            await page.locator('main h1').waitFor();
            if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error(f+' page overflow at '+width);
            if (f==='registration-form') {
                if (await page.locator('main [name="ptj_id"]').count())throw Error('PTJ selection must not appear');
                if (await page.locator('main input[required], main select[required]').count()!==4)throw Error('Missing required registration fields');
            }
            if (f.startsWith('registration-requester') && await page.locator('main [value="diluluskan"]').count())throw Error('Requester approval control');
            if (f==='registration-admin-list') {
                const geometry=await page.locator('.registration-filter .inline-controls').evaluate(el=>{
                    const rect=[...el.children].map(x=>x.getBoundingClientRect());
                    return {bottoms:rect.map(x=>x.bottom),heights:rect.map(x=>x.height)};
                });
                if (Math.max(...geometry.bottoms)-Math.min(...geometry.bottoms)>2 || Math.max(...geometry.heights)-Math.min(...geometry.heights)>2)
                    throw Error('Filter controls misaligned at '+width);
            }
            if (f==='registration-admin-detail' && await page.locator('main [value="diluluskan"]').count()!==1)throw Error('Missing approval action');
            if (width===1440||width===320)await page.screenshot({path:'storage/app/ui-qa/'+f+'-'+width+'.png',fullPage:true});
        }
    }
    console.log('Registration: 35 fixture/viewport checks; role-safe actions, fixed PTJ, required fields and no page overflow.');
} finally { await browser.close(); }
