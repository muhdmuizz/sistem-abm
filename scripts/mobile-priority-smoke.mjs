// Batch 181: rendered mobile priority invariants; no live data or requests.
const { chromium } = await import(process.env.ABM_PLAYWRIGHT_MODULE || '@playwright/test');
import fs from 'node:fs';
const dir='storage/app/ui-qa';
const all=fs.readdirSync(dir).filter(name=>name.endsWith('.html'));
const reference=all.find(name=>/^os-inset-audit-source-12000-\d+-elaun\.html$/.test(name));
if(!reference) throw Error('Missing Markdown source fixture');
const roles=['superadmin','ketua_bidaan','penyelia_bidaan','penyedia_bidaan','penolong_penyedia_bidaan','penyedia_anggaran','pemantau_bidaan'];
const headerCases={
    'header-empty-utama.html':['Tiada Kitaran Aktif','Tiada Kitaran Aktif'],
    'header-empty-bids.html':['Tiada Kitaran Aktif','Bida Peruntukan'],
    'header-empty-review.html':['Tiada Kitaran Aktif','Semua Kitaran'],
    'header-active-utama.html':['Kitaran ABM 2028','Kitaran ABM 2028'],
    'header-active-bids.html':['Kitaran ABM 2028','Kitaran ABM 2027'],
    'header-active-review.html':['Kitaran ABM 2028','Semua Kitaran'],
    'header-history-bids.html':['Kitaran ABM 2028','Kitaran ABM 2027'],
    'header-inactive-utama.html':['Tiada Kitaran Aktif','Tiada Kitaran Aktif'],
};
const avatarCases={'header-avatar-0.html':'MM','header-avatar-1.html':'AB','header-avatar-2.html':'R','header-avatar-3.html':'É李'};
const sample=[...Object.keys(headerCases),...Object.keys(avatarCases),'cycles-empty.html','phase-form.html','bid-list.html','ptj.html','program-list.html','cadangan-review-list.html',
    'submitted-overtime-review.html','analysis-all-collapsed.html','payroll-permanent.html','security-events-populated.html',
    'fotostat-link-review.html','mystep-navigation-active.html','mystep-navigation-normal.html','mystep-navigation-mixed.html','mystep-family-summary-inactive.html','uniform-jik-empty.html','uniform-jik-ready.html',reference,...roles.map(role=>'utama-'+role+'-home.html')];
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
                    const headerShell=document.querySelector('.app-header');
                    if(headerShell){
                        const desktop=headerShell.querySelector(':scope > .cycle'), identity=headerShell.querySelector(':scope > .mobile-header-identity');
                        const cycle=identity?.querySelector('.mobile-cycle'), name=identity?.querySelector('.system-name');
                        const menu=headerShell.querySelector('.mobile-menu'),account=headerShell.querySelector('.account');
                        if(!visible(cycle)||visible(desktop))errors.push('incorrect mobile header context visibility');
                        if(cycle&&!/^(Kitaran ABM \d{4}|Tiada Kitaran Aktif|Semak Kitaran ABM)$/.test(cycle.textContent.trim()))errors.push('noncanonical mobile cycle label');
                        if(cycle&&name&&(Math.abs(r(cycle).top-r(name).bottom-4)>1||Math.abs(r(cycle).left-r(name).left)>1))errors.push('mobile header not a compact identity group');
                        const mid=e=>(r(e).top+r(e).bottom)/2;
                        if(identity&&menu&&account&&(Math.abs(mid(identity)-mid(menu))>1||Math.abs(mid(identity)-mid(account))>1))errors.push('mobile header actions not centred');
                        if(cycle&&cycle.scrollWidth>cycle.clientWidth+1)errors.push('mobile cycle clipped');
                        const avatar=account?.querySelector('.account-avatar'), fullName=account?.querySelector('.account-name'), logout=account?.querySelector('button');
                        if(!visible(avatar)||visible(fullName))errors.push('mobile account identity visibility');
                        if(avatar&&fullName&&logout) {
                            const av=r(avatar),out=r(logout);
                            if(Math.abs(av.width-36)>1||Math.abs(av.height-36)>1||getComputedStyle(avatar).borderRadius!=='50%')errors.push('avatar not circular');
                            if(avatar.getAttribute('aria-label')!==fullName.textContent||avatar.title!==fullName.title)errors.push('avatar accessible name mismatch');
                            if(av.right>out.left-4||Math.abs(mid(avatar)-mid(logout))>1||r(identity).right>av.left+1)errors.push('avatar header alignment');
                        }

                    }
                    for(const b of main.querySelectorAll('.gaji-drag-handle,.gaji-remove-workplace'))if(visible(b)&&(r(b).width<43||r(b).height<43))errors.push('undersized payroll control');
                    for(const region of main.querySelectorAll('.reference-source-table-scroll')){
                        const table=region.querySelector('table'),head=table?.querySelector('thead');
                        if(!head||!visible(head)||r(head).height<12||getComputedStyle(head).clip==='rect(0px, 0px, 0px, 0px)')errors.push('hidden source table headers');
                        if(region.scrollWidth<=region.clientWidth&&w<=430)errors.push('missing contained source overflow');
                        if(region.tabIndex<0||!region.getAttribute('aria-label'))errors.push('unnamed source scroll region');
                    }
                }
                if(w>=768){
                    const account=document.querySelector('.app-header .account');
                    if(account&&(!visible(account.querySelector('.account-name'))||visible(account.querySelector('.account-avatar'))))errors.push('desktop account identity changed');
                }
                return errors;
            },width);
            if(errors.length)throw Error(width+' '+fixture+': '+errors.join('; '));
            if(headerCases[fixture]){
                const [mobileText,desktopText]=headerCases[fixture];
                const mobile=page.locator('.app-header .mobile-cycle'),desktop=page.locator('.app-header > .cycle');
                if((await mobile.textContent()).trim()!==mobileText||(await desktop.textContent()).trim()!==desktopText
                    ||await mobile.isVisible()!==(width<768)||await desktop.isVisible()!==(width>=768))
                    throw Error(width+' '+fixture+': current-cycle or desktop historical context changed');
                if(fixture==='header-history-bids.html'&&await page.locator('#bid-cycle option:checked').textContent()!=='2027')
                    throw Error('Historical selection lost');
            }
            if(avatarCases[fixture]&&(await page.locator('.account-avatar').textContent()).trim()!==avatarCases[fixture])throw Error('Incorrect initials '+fixture);
            if(/^(mystep-navigation-|mystep-family-summary-inactive|uniform-jik-)/.test(fixture)){
                const nav=page.locator('main nav[aria-label="Navigasi OS"]');
                const labels=await page.locator('main .estimate-context-facts dt').allTextContents();
                if(JSON.stringify(labels)!==JSON.stringify(['Kitaran ABM','PTJ','Aktiviti Kewangan','Status Bidaan']))throw Error(fixture+' context labels');
                if(!await nav.getByLabel('Anggaran (OS)').isVisible())throw Error(fixture+' OS selector missing');
                const chosen=(await nav.locator('option:checked').textContent()).trim();
                const family=await nav.locator('option').filter({hasText:/^OS29000 - MySTEP(?: \(Belum Aktif\))?$/}).allTextContents();
                if(fixture.startsWith('mystep-')&&family.length!==1)throw Error(fixture+' duplicate or missing family option');
                if(fixture==='mystep-family-summary-inactive.html'&&!chosen.includes('(Belum Aktif)'))throw Error(fixture+' inactive state');
                if(['mystep-navigation-active.html','mystep-navigation-mixed.html'].includes(fixture)&&chosen!=='OS29000 - MySTEP')throw Error(fixture+' incorrect family selection');
                if(fixture==='mystep-navigation-normal.html'&&(!chosen.includes('Pakej')||await nav.locator('[rel=prev]').count()!==1))throw Error(fixture+' previous family destination');
                if(fixture.startsWith('uniform-')&&!chosen.includes('Pakaian Seragam'))throw Error(fixture+' uniform selection');
                const links=await page.locator('.sidebar a[aria-label="Bida Peruntukan"], #mobile-navigation a[aria-label="Bida Peruntukan"]').all();
                // These estimate/OS routes are nested destinations, not the Bida Peruntukan index.
                if(links.length!==2)throw Error(fixture+' missing desktop/mobile sidebar');
                for(const link of links) {
                    if(await link.getAttribute('aria-current')!=='location' || !await link.evaluate(el=>el.classList.contains('selected') && !!el.closest('[data-nav-group="work"][data-active-group="true"]')))
                        throw Error(fixture+' incorrect sidebar parent or active group');
                }
                if(await page.locator('main').getByText('Status Kategori MySTEP',{exact:true}).count())throw Error(fixture+' duplicate status returned');
                if(width===390||width===1440)await page.screenshot({path:dir+'/'+fixture.replace('.html','-batch187-'+width+'.png'),fullPage:true});
            }
            checks++;
        }
        // Real mobile drawer interactions and automatic cycle label, all seven roles.
        if(width<768)for(const role of roles) {
            await page.goto('http://127.0.0.1:4173/utama-'+role+'-home.html');
            const cycle=page.locator('.app-header .mobile-cycle');
            if(!(await cycle.isVisible())||(await cycle.innerText()).trim()!=='Kitaran ABM 2028'||(await page.locator('.app-header > .cycle').textContent()).trim()!=='Kitaran ABM 2028')throw Error(role+' mobile cycle context');
            await page.locator('#mobile-open').tap();
            const drawer=page.locator('#mobile-navigation');
            if(!await drawer.evaluate(el=>el.open&&[...el.querySelectorAll('.nav-link')].every(a=>a.getBoundingClientRect().height>=43)))throw Error(role+' mobile drawer targets');
            if((await drawer.locator('.mobile-navigation-identity > span').innerText()).trim()!==(await page.locator('.account-name').textContent()).trim())throw Error(role+' full account name not available');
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
    console.log('Batch 183 mobile avatar, header and priority checks: '+checks+' rendered geometry states, six-role drawer and touch targets, desktop guard.');
} finally { await browser.close(); }
