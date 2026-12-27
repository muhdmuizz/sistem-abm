import {chromium} from '@playwright/test';
const browser=await chromium.launch(process.env.ABM_CHROMIUM_PATH?{executablePath:process.env.ABM_CHROMIUM_PATH}:{});
const page=await browser.newPage();
page.on('dialog',dialog=>dialog.accept());
const fixture='http://127.0.0.1:4173/draft-concurrent-grid.html';
try{
    for(const width of [1920,1440,768,390,320]){
        await page.setViewportSize({width,height:900});
        await page.goto(fixture);
        const form=page.locator('[data-anggaran-grid]'), rows=form.locator('[data-grid-body] tr');
        await rows.first().waitFor();
        if(await rows.count()!==2)throw Error('Expected two persisted synthetic rows');
        const oldId=await rows.first().getAttribute('data-key');
        const rate=rows.first().locator('[data-field=kadar]');
        await rate.focus();await rate.fill('180');
        let first, retry, attempt=0;
        await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{
            const posted=route.request().postDataJSON();
            if(attempt++===0){
                first=posted;
                const row=posted.rekod[0];
                return route.fulfill({status:409,contentType:'application/json',body:JSON.stringify({
                    message:'Butiran yang sama telah berubah. Perubahan anda belum disimpan.',
                    conflicts:[{butiran_id:row.butiran_id,semakan_butiran:row.semakan_butiran+1,
                        tempat_bertugas_id:row.tempat_bertugas_id,tempat_bertugas:'Sektor A',
                        saved:{kategori1:'Pukal',kategori2:'Air',kadar:'150'}}]
                })});
            }
            retry=posted;
            return route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({message:'Draf tidak disimpan; cuba lagi.'})});
        });
        await form.getByRole('button',{name:'Simpan Draf',exact:true}).click();
        const panel=form.locator('[data-draft-conflicts]');
        await panel.getByRole('heading',{name:'Semak konflik Butiran'}).waitFor();
        if(first.rekod.length!==1||first.rekod[0].kadar!=='180'||first.padam.length||!first.draft_context||!first.operation_id)throw Error('Ordinary editor resends unrelated rows');
        if(!await panel.getByText('150',{exact:true}).isVisible()||!await panel.getByText('180',{exact:true}).isVisible())throw Error('Conflict comparison missing stored or unsaved value');
        if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Conflict panel overflows at '+width);
        if(await panel.locator('.draft-conflict-scroll').evaluate(el=>el.scrollWidth>el.clientWidth+1))throw Error('Conflict comparison hides a column at '+width);
        if(await page.locator('.notice.success[role=status]').isVisible())throw Error('Previous save success incorrectly remains visible after conflict');
        if(await rows.first().getAttribute('data-key')!==oldId)throw Error('Conflict lost the pending draft');
        if(width===1440||width===390)await page.screenshot({path:'storage/app/ui-qa/concurrent-draft-conflict-'+width+'.png',fullPage:true});
        await panel.getByRole('button',{name:'Kekalkan pindaan saya'}).click();
        await form.getByRole('button',{name:'Simpan Draf',exact:true}).click();
        await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Draf tidak disimpan'));
        if(retry.rekod.length!==1||Number(retry.rekod[0].semakan_butiran)!==Number(first.rekod[0].semakan_butiran)+1
            ||retry.rekod[0].kadar!=='180'||retry.operation_id!==first.operation_id)throw Error('Explicit resolution did not preserve the row, updated revision and retry identity');
        await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
        // An ambiguous response must keep the same operation identity on a retry.
        let responses=[];
        await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>{
            responses.push(route.request().postDataJSON());
            return route.fulfill({status:503,json:{message:'Draf tidak disimpan; cuba lagi.'}});
        });
        await form.getByRole('button',{name:'Simpan Draf',exact:true}).click();
        await page.waitForFunction(()=>document.querySelector('[data-grid-status]').textContent.includes('Gagal'));
        if(responses[0].operation_id!==retry.operation_id||JSON.stringify(responses[0])!==JSON.stringify(retry))throw Error('Retry lost exact mutation identity/payload');
        await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
    }
    console.log('Draft conflict browser: five widths, changed-only payload, latest/unsaved values, explicit version choice, stable retry ID.');
} finally {await browser.close();}
