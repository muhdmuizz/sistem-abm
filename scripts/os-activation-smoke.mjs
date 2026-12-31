const { chromium } = await import(process.env.ABM_PLAYWRIGHT_MODULE || '@playwright/test');
import assert from 'node:assert/strict';
const base = process.env.ABM_UI_BASE || 'http://127.0.0.1:4173';
const browser = await chromium.launch(process.env.ABM_CHROMIUM_PATH ? {executablePath:process.env.ABM_CHROMIUM_PATH} : {});
let cases=0;
try {
    for(const javascriptEnabled of [true,false]) {
        const page=await browser.newPage({javascriptEnabled});
        const errors=[];
        page.on('pageerror', error=>errors.push(error.message));
        await page.route('https://fonts.googleapis.com/**', route=>route.abort());
        await page.route('https://fonts.gstatic.com/**', route=>route.abort());
        const clickDirect=async (form, next) => {
            assert.equal(await form.getAttribute('method'),'post');
            const action=await form.getAttribute('action');
            const button=form.locator('button.positive-action[type=submit]');
            assert.equal(await button.count(),1);
            assert.equal(await button.isVisible(),true);
            const payload=Object.fromEntries(await form.locator('input[type=hidden]').evaluateAll(inputs=>inputs.map(i=>[i.name,i.value])));
            assert.ok(payload._token); assert.ok(/^\d+$/.test(payload.semakan)); assert.match(payload.activation_context,/^os\/\d+\/\d+$/);
            assert.equal(await page.locator('a[href="'+action+'"]').count(),0,'Ordinary card must not launch legacy form');
            assert.equal(await button.evaluate(el=>{const s=getComputedStyle(el),b=el.getBoundingClientRect();return s.borderTopWidth==='1px'&&s.borderRadius==='4px'&&b.height>=(innerWidth<768?44:36)&&el.querySelectorAll('svg').length===1;}),true);
            let posts=0;
            await page.route(action, async route=>{
                assert.equal(route.request().method(),'POST');
                const actual=new URLSearchParams(route.request().postData());
                for(const key of ['_token','semakan','activation_context']) assert.equal(actual.get(key),payload[key]);
                posts++;
                await route.fulfill({status:303,headers:{location:base+'/'+next+'.html'}});
            });
            await button.click();
            await page.waitForURL(base+'/'+next+'.html');
            await page.unroute(action);
            assert.equal(posts,1);
            return Number(payload.semakan);
        };
        for(const width of [320,390,1440]) {
            await page.setViewportSize({width,height:900});
            for(const [fixture,success,heading,copy] of [
                ['os-activation-direct','os-activation-success','Bayaran Lebih Masa',null],
                ['os-activation-payroll-direct','os-activation-payroll-success','Gaji & Emolumen','Ketiga-tiga OS akan diaktifkan bersama'],
                ['mystep-card-never-activated','mystep-card-active','MySTEP',null],
                ['os-activation-fotostat-direct','fotostat-activation','Sewaan Mesin Fotostat dan Riso','Bacaan Meter akan diaktifkan bersama'],
            ]) {
                await page.goto(base+'/'+fixture+'.html');
                if(javascriptEnabled)await page.evaluate(()=>document.fonts.ready.then(()=>true));
                const card=page.locator('.bid-card').filter({has:page.getByRole('heading',{name:heading,exact:true})});
                assert.equal(await card.count(),1);
                assert.equal(await card.locator('.status-pill').innerText(),'Belum Aktif');
                if(copy)assert.ok(await card.getByText(copy,{exact:false}).isVisible());
                const form=card.locator('form[data-os-activate]');
                assert.equal(await form.count(),1);
                assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
                if(javascriptEnabled&&[390,1440].includes(width))await card.screenshot({path:'storage/app/ui-qa/batch215-'+fixture+'-'+width+'.png'});
                await clickDirect(form,success);
                const active=page.locator('.bid-card').filter({has:page.getByRole('heading',{name:heading,exact:true})});
                assert.equal(await active.locator('.status-pill').innerText(),'Diaktifkan');
                assert.equal(await active.locator('form[data-os-activate]').count(),0);
                if(fixture.includes('fotostat')) {
                    const meter=page.locator('.bid-card').filter({has:page.getByRole('heading',{name:'Bacaan Meter Mesin Fotostat',exact:true})});
                    assert.equal(await meter.locator('.status-pill').innerText(),'Diaktifkan');
                }
                cases++;
            }
            await page.goto(base+'/os-activation-multi-initial.html');
            assert.equal(await page.locator('form[data-os-activate]').count(),2);
            const firstRevision=await clickDirect(page.locator('form[data-os-activate]').first(),'os-activation-multi-next');
            assert.equal(await page.locator('form[data-os-activate]').count(),1);
            const secondRevision=await clickDirect(page.locator('form[data-os-activate]'),'os-activation-multi-complete');
            assert.equal(secondRevision,firstRevision+1);
            assert.equal(await page.locator('form[data-os-activate]').count(),0);
            assert.equal(await page.locator('.bid-card .status-pill').filter({hasText:'Diaktifkan'}).count(),2);
            cases++;
            await page.goto(base+'/os-activation-override.html');
            assert.equal(await page.locator('form[data-os-activate]').count(),0);
            const overrideCard=page.locator('.bid-card').filter({has:page.getByRole('heading',{name:'Bayaran Lebih Masa',exact:true})});
            const override=overrideCard.locator('a.positive-action');
            assert.equal(await override.count(),1);
            const href=await override.getAttribute('href');
            let gets=0;
            await page.route(href, async route=>{
                assert.equal(route.request().method(),'GET');gets++;
                await route.fulfill({status:302,headers:{location:base+'/os-activation-reason.html'}});
            });
            await override.click();await page.waitForURL(base+'/os-activation-reason.html');await page.unroute(href);
            assert.equal(gets,1);
            const reason=page.locator('[name=reason]');
            assert.equal(await reason.count(),1);
            assert.equal(await reason.getAttribute('required'),'');
            cases++;
        }
        assert.deepEqual(errors,[]);
        await page.close();
    }
    console.log('Batch 215: '+cases+' ordinary, payroll, MySTEP, paired Fotostat, sequential and reason-only browser/viewport/JS cases passed.');
} finally {await browser.close();}