// Batch 181: rendered mobile priority invariants; no live data or requests.
import { chromium } from '@playwright/test';
import fs from 'node:fs';
const dir='storage/app/ui-qa';
const all=fs.readdirSync(dir).filter(name=>name.endsWith('.html'));
const reference=all.find(name=>/^os-inset-audit-source-12000-\d+-elaun\.html$/.test(name));
if(!reference) throw Error('Missing Markdown source fixture');
const roles=['superadmin','ketua_bidaan','penyelia_bidaan','penyedia_bidaan','penyedia_anggaran','pemantau_bidaan'];
const sample=['cycles-empty.html','phase-form.html','bid-list.html','ptj.html','program-list.html','cadangan-review-list.html',
    'submitted-overtime-review.html','analysis-all-collapsed.html','payroll-permanent.html','security-events-populated.html',
    'fotostat-link-review.html',reference,...roles.map(role=>'utama-'+role+'-home.html')];
const browser=await chromium.launch(process.env.ABM_CHROMIUM_PATH?{executablePath:process.env.ABM_CHROMIUM_PATH,args:['--no-sandbox']}:{});
let checks=0;
try {
    for(const width of [320,390,430,600,740,1440]) {
        const context=await browser.newContext({viewport:{width,height:900},hasTouch:width<768,isMobile:width<768});
        const page=await context.newPage();
        for(const fixture of width===390?all:sample) {
            if(!all.includes(fixture)) throw Error('Missing fixture '+fixture);
            await page.goto('http://127.0.0.1:4173/'+fixture,{waitUntil:'load'});
            const errors=await page.evaluate(w=>{
                const errors=[],r=e=>e.getBoundingClientRect(),visible=e=>!!(e?.getClientRects().length&&getComputedStyle(e).visibility!=='hidden');
                const main=document.querySelector('main'); if(!main)return ['Missing main'];
                if(document.documentElement.scrollWidth>innerWidth+1)errors.push('page width overflow');
                const header=main.querySelector('.abm-page-heading'),heading=header?.querySelector('.page-heading-copy');
                const back=header&&[...header.querySelectorAll('a.return-action')].find(el=>/^Kembali(?:\b|$)/.test(el.textContent.trim()));
                if(back&&!back.closest('.abm-page-navigation'))errors.push('Kembali outside navigation slot');
                if(back&&heading&&visible(back)) {
                    if(w<768 && r(back).bottom>r(heading).top+1)errors.push('Kembali does not precede heading');
                    if(w>=768 && r(back).left<r(heading).left)errors.push('desktop return position changed');
                    if(w>=1440 && !back.closest('.abm-paired-navigation') && Math.abs(r(back).top-r(header).top-4)>1)errors.push('desktop return top inset changed');
                }
                if(w<768){
                    for(const reset of main.querySelectorAll('.filter-reset')){
                        if(!visible(reset))continue;
                        const group=reset.closest('.analysis-cascade,.gaji-detail-toolbar')||reset.closest('form');
                        if(!group)continue;
                        const fields=[...group.querySelectorAll('select,input:not([type=hidden]):not([type=checkbox]):not([type=radio]),[role=combobox]')]
                            .filter(e=>visible(e)&&r(e).width>20&&(e.compareDocumentPosition(reset)&Node.DOCUMENT_POSITION_FOLLOWING));
                        const field=fields.at(-1);
                        if(field&&Math.abs(r(field).bottom-r(reset).bottom)>2)errors.push('Reset not attached to last field: '+field.name+' '+Math.round(r(field).bottom)+'/'+Math.round(r(reset).bottom));
                        if(r(reset).width<43||r(reset).height<43)errors.push('reset touch target');
                    }
                    const cycle=document.querySelector('.app-header > .cycle');
                    if(cycle&&!visible(cycle))errors.push('hidden cycle context');
                    for(const b of main.querySelectorAll('.gaji-drag-handle,.gaji-remove-workplace'))if(visible(b)&&(r(b).width<43||r(b).height<43))errors.push('undersized payroll control');
                    for(const region of main.querySelectorAll('.reference-source-table-scroll')){
                        const table=region.querySelector('table'),head=table?.querySelector('thead');
                        if(!head||!visible(head)||r(head).height<12||getComputedStyle(head).clip==='rect(0px, 0px, 0px, 0px)')errors.push('hidden source table headers');
                        if(region.scrollWidth<=region.clientWidth&&w<=430)errors.push('missing contained source overflow');
                        if(region.tabIndex<0||!region.getAttribute('aria-label'))errors.push('unnamed source scroll region');
                    }
                }
                return errors;
            },width);
            if(errors.length)throw Error(width+' '+fixture+': '+errors.join('; '));
            checks++;
        }
        // Real mobile drawer interactions and automatic cycle label, all six roles.
        if(width<768)for(const role of roles) {
            await page.goto('http://127.0.0.1:4173/utama-'+role+'-home.html');
            const cycle=page.locator('.app-header > .cycle');
            if(!(await cycle.isVisible())||(await cycle.innerText()).trim()!=='Kitaran ABM 2028')throw Error(role+' mobile cycle context');
            await page.locator('#mobile-open').tap();
            const drawer=page.locator('#mobile-navigation');
            if(!await drawer.evaluate(el=>el.open&&[...el.querySelectorAll('.nav-link')].every(a=>a.getBoundingClientRect().height>=43)))throw Error(role+' mobile drawer targets');
            if((await drawer.locator('.mobile-navigation-identity > span').innerText()).trim()!==(await page.locator('.account > span').innerText()).trim())throw Error(role+' full account name not available');
            await page.locator('#mobile-close').tap();
        }
        await context.close();
    }
    // With JavaScript unavailable, both the manual submit and reset still fit
    // together with the final field. The server-side fallback is unchanged.
    const fallback=await browser.newContext({viewport:{width:320,height:900},javaScriptEnabled:false,hasTouch:true,isMobile:true});
    const fallbackPage=await fallback.newPage();
    for(const fixture of ['cycles-empty.html','ptj.html','bid-list.html','cadangan-review-list.html','submitted-overtime-review.html']){
        await fallbackPage.goto('http://127.0.0.1:4173/'+fixture,{waitUntil:'load'});
        const result=await fallbackPage.locator('main .filter-reset').first().evaluate(reset=>{
            const form=reset.closest('form'),submit=form.querySelector('[data-live-filter-submit]');
            const fields=[...form.querySelectorAll('select,input:not([type=hidden]):not([type=checkbox]):not([type=radio])')].filter(e=>e.getClientRects().length);
            const field=fields.at(-1),r=e=>e.getBoundingClientRect();
            return !!(field&&submit&&submit.getClientRects().length&&Math.abs(r(field).bottom-r(reset).bottom)<=2&&Math.abs(r(submit).bottom-r(reset).bottom)<=2&&document.documentElement.scrollWidth<=innerWidth+1);
        });
        if(!result)throw Error('Native fallback filter placement '+fixture);
    }
    await fallback.close();
    console.log('Batch 181 mobile priority checks: '+checks+' rendered geometry states, six-role drawer and touch targets, desktop guard.');
} finally { await browser.close(); }
