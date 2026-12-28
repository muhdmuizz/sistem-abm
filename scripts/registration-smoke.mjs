import { chromium } from '@playwright/test';
const browser=await chromium.launch(process.env.ABM_CHROMIUM_PATH?{executablePath:process.env.ABM_CHROMIUM_PATH}:{});
const page=await browser.newPage();
try {
    for (const width of [1920,1440,1024,768,600,390,320]) {
        await page.setViewportSize({width,height:900});
        for (const f of ['registration-form','registration-requester-list','registration-requester-detail','registration-admin-list','registration-admin-detail','registration-admin-detail-coverage']) {
            await page.goto('http://127.0.0.1:4173/'+f+'.html');
            await page.locator('main h1').waitFor();
            if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error(f+' page overflow at '+width);
            if (f==='registration-form') {
                await page.locator('#registration-place-search').waitFor();
                if (await page.locator('main [name="ptj_id"]').count())throw Error('PTJ selection must not appear');
                if (await page.locator('main input[required], main select[required]').count()!==4)throw Error('Missing required registration fields');
            }
            if (f.startsWith('registration-requester') && await page.locator('.registration-decision-context').count())throw Error('Requester saw admin roster');
            if (f.startsWith('registration-requester') && await page.locator('main [value="diluluskan"]').count())throw Error('Requester approval control');
            if (f==='registration-admin-list') {
                await page.locator('.registration-filter [data-live-filter-submit]').waitFor({state:'hidden'});
                const geometry=await page.locator('.registration-filter .inline-controls').evaluate(el=>{
                    const rect=[...el.children].filter(x=>x.getClientRects().length).map(x=>x.getBoundingClientRect());
                    return {bottoms:rect.map(x=>x.bottom),heights:rect.map(x=>x.height)};
                });
                if(geometry.bottoms.length!==2)throw Error('Expected status and reset only at '+width);
                if (Math.max(...geometry.bottoms)-Math.min(...geometry.bottoms)>2 || Math.max(...geometry.heights)-Math.min(...geometry.heights)>2)
                    throw Error('Filter controls misaligned at '+width);
            }
            if (f.startsWith('registration-admin-detail') && await page.locator('main [value="diluluskan"]').count()!==1)throw Error('Missing approval action');
            if (f==='registration-admin-detail-coverage') {
                const counts=await page.locator('[data-registration-count]').allTextContents();
                if(counts.join(',')!=='4,2,2')throw Error('Coverage counts differ');
            }
            if(f==='registration-form') {
                const a=await page.locator('form .form-actions').evaluate(el=>[...el.children].map(x=>({text:x.textContent.trim(),x:x.getBoundingClientRect().x,y:x.getBoundingClientRect().y})));
                if(a[0].text!=='Batal'||a[1].text!=='Hantar Permohonan'||a[0].y>a[1].y+1||(Math.abs(a[0].y-a[1].y)<=2&&a[0].x>=a[1].x))throw Error('Cancel/submit order at '+width);
            }
            if (width===1440||width===320)await page.screenshot({path:'storage/app/ui-qa/'+f+'-'+width+'.png',fullPage:true});
        }
    }
    await page.setViewportSize({width:390,height:900});
    await page.goto('http://127.0.0.1:4173/registration-form-mixed.html');
    const activity=page.locator('#registration-activity'), native=page.locator('#registration-place');
    const input=page.locator('#registration-place-search'); await input.waitFor();
    if(await input.getAttribute('role')!=='combobox'||await native.isVisible()||await page.locator('[data-search-select="registration-place"]').count())throw Error('Registration picker not enhanced');
    const a=await activity.locator('option').evaluateAll(opts=>opts.filter(o=>o.value).map(o=>({id:o.value,place:o.dataset.restrictedPlace})));
    const normal=a.find(o=>!o.place), restricted=a.find(o=>o.place);
    await activity.selectOption(normal.id);
    const choices=await native.locator('option').evaluateAll(opts=>opts.filter(o=>o.value&&!o.disabled).map(o=>({id:o.value,label:o.text})));
    const pick=choices.find(o=>o.id!==restricted.place);
    await input.click(); await input.fill(pick.label);
    await page.getByRole('option',{name:pick.label,exact:true}).click();
    if(await native.inputValue()!==pick.id||await input.inputValue()!==pick.label)throw Error('Picker failed to select native identity');
    await activity.selectOption(restricted.id);
    if(await native.inputValue()||await input.inputValue())throw Error('Invalid workplace not cleared on dependency change');
    await input.click();
    const opts=page.locator('#registration-place-options [role=option]');
    if(await opts.count()!==1)throw Error('Restricted workplace list exposes other places');
    await input.press('ArrowDown'); await input.press('Enter');
    if(await native.inputValue()!==restricted.place)throw Error('Restricted workplace keyboard selection failed');
    await activity.selectOption(normal.id); await input.click();
    if(await opts.count()!==choices.length)throw Error('Workplace options not restored on unrestricted activity');
    await input.fill('NOT A WORKPLACE');
    if(await native.inputValue()||!await input.evaluate(el=>el.validity.customError))throw Error('Unchosen text accepted as an identity');
    // Use the actual rendered form and shared JS; intercept the synthetic fixture's server navigation.
    await page.route('**/pentadbiran/pengguna/permohonan?*',route=>route.fulfill({contentType:'text/html',body:'<h1>Filtered</h1>'}));
    for (const status of ['diluluskan','']) {
        await page.goto('http://127.0.0.1:4173/registration-admin-list.html');
        await page.locator('.registration-filter [data-live-filter-submit]').waitFor({state:'hidden'});
        const navigation=page.waitForURL(url=>url.pathname==='/pentadbiran/pengguna/permohonan'&&url.searchParams.has('status')&&url.searchParams.get('status')===status);
        await page.locator('#registration-status').selectOption(status);
        await navigation;
    }
    const fallback=await browser.newPage({javaScriptEnabled:false});
    await fallback.goto('http://127.0.0.1:4173/registration-admin-list.html');
    if(!await fallback.locator('.registration-filter [data-live-filter-submit]').isVisible())throw Error('Missing no-JS Tapis fallback');
    await fallback.close();
    console.log('Registration: 42 fixture/viewport checks, scoped roster, dependent picker, automatic status filtering and no-JS fallback.');
} finally { await browser.close(); }
