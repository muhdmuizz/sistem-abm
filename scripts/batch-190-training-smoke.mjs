// Batch 190: real Blade fixtures, with no requests to live local applications.
import { chromium } from '@playwright/test';
const browser = await chromium.launch(process.env.ABM_CHROMIUM_PATH ? {executablePath:process.env.ABM_CHROMIUM_PATH,args:['--no-sandbox']} : {});
const root = 'http://127.0.0.1:4173/';
const widths = [320,390,430,768,1000,1440,1920];
const roles = ['superadmin','ketua_bidaan','penyelia_bidaan','penyedia_bidaan','penolong_penyedia_bidaan','penyedia_anggaran','pemantau_bidaan'];
let checks = 0;
try {
 for (const width of widths) {
    const context = await browser.newContext({viewport:{width,height:900},hasTouch:width<768,isMobile:width<768});
    const page = await context.newPage();
    const errors=[];page.on('pageerror',e=>errors.push(e.message));
    const load=async fixture=>{
        await page.goto(root+fixture+'.html');
        await page.evaluate(()=>document.fonts.ready);
        if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error(fixture+' overflow at '+width);
        checks++;
    };
    await load('phase-action');
    const range = await page.locator('.phase-date-range').evaluate(el=>{
        const text=document.createRange();text.selectNodeContents(el);
        const lines=[...text.getClientRects()];const container=el.closest('.form-section').getBoundingClientRect();
        return {lines:lines.length,left:lines[0].left,right:lines[0].right,containerLeft:container.left,containerRight:container.right,nowrap:getComputedStyle(el).whiteSpace};
    });
    if(range.lines!==1||range.nowrap!=='nowrap'||range.left<range.containerLeft||range.right>range.containerRight)throw Error('Phase date range wrapped or clipped '+width+' '+JSON.stringify(range));
    await page.screenshot({path:'storage/app/ui-qa/batch190-phase-'+width+'.png',fullPage:true});
    await load('btn-01-bid-blocked');
    const blocked = page.getByRole('button',{name:'Nyahaktifkan Bidaan'});
    if(!await blocked.isDisabled())throw Error('Missing disabled action');
    const geometry = await blocked.evaluate(button=>{
        const hint=document.getElementById(button.getAttribute('aria-describedby'));
        const b=button.getBoundingClientRect(),h=hint.getBoundingClientRect(),card=button.closest('.bid-card').getBoundingClientRect();
        return {attached:hint.parentElement===button.parentElement,dy:h.top-b.bottom,dx:h.left-b.left,right:h.right,cardRight:card.right,icon:!!hint.querySelector('svg'),rowGap:b.top-button.closest('.bid-card-actions').querySelector('a.button.primary').getBoundingClientRect().top};
    });
    if(!geometry.attached||!geometry.icon||Math.abs(geometry.dy-8)>1||Math.abs(geometry.dx)>1||geometry.right>geometry.cardRight||(width<768&&Math.abs(geometry.rowGap)>1))throw Error('Detached deactivation helper at '+width+' '+JSON.stringify(geometry));
    await page.screenshot({path:'storage/app/ui-qa/batch190-blocked-'+width+'.png',fullPage:true});
    await load('btn-01-bid-active');
    if(await page.locator('.bid-deactivation-hint').count())throw Error('Unblocked action retains explanation');
    await load('bid-fixed-context');
    const fixed=page.locator('.bid-fixed-ptj');
    if(await fixed.locator('dd').innerText()!=='JPNT'||await page.locator('[name=ptj_id]').count()||!await page.locator('#bid-cycle').inputValue())throw Error('Ordinary fixed PTJ or default cycle missing');
    if(width<768){
        const field=await page.locator('#bid-cycle').boundingBox(),reset=await page.locator('.filter-reset').boundingBox();
        if(Math.abs(field.y+field.height-reset.y-reset.height)>2 || reset.height<43)throw Error('Mobile reset detached or undersized '+width);
    }
    await page.screenshot({path:'storage/app/ui-qa/batch190-fixed-ptj-'+width+'.png',fullPage:true});
    await load('bid-context');
    if(await page.locator('#bid-ptj').count()!==1||!await page.locator('#bid-cycle').inputValue())throw Error('Superadmin context missing selector or closest year');
    for(const role of roles){
        await load('utama-'+role+'-home');
        if(width<768)await page.locator('.mobile-menu').click();
        const nav=page.locator(width<768?'#mobile-navigation nav':'.sidebar nav');
        const analysis=role!=='penyedia_anggaran',reports=analysis&&role!=='pemantau_bidaan';
        if(await nav.locator('a[aria-label="Analisis Bidaan"]').count()!==Number(analysis)||await nav.locator('a[aria-label="Jana Laporan"]').count()!==Number(reports))throw Error('Role navigation mismatch '+role+' '+width);
        if(width===390||width===1440)await page.screenshot({path:'storage/app/ui-qa/batch190-role-'+role+'-'+width+'.png',fullPage:true});
    }
    if(errors.length)throw Error('JavaScript errors at '+width+': '+errors.join('; '));
    await context.close();
 }
 console.log('Batch 190: '+checks+' fixture/viewport checks, all passed.');
}finally{await browser.close();}
