// Batch 190: real Blade fixtures, with no requests to live local applications.
import { chromium } from '@playwright/test';
const browser = await chromium.launch(process.env.ABM_CHROMIUM_PATH ? {executablePath:process.env.ABM_CHROMIUM_PATH,args:['--no-sandbox']} : {});
const root = 'http://127.0.0.1:4173/';
const widths = [320,390,430,768,1000,1440,1920];
const roles = ['superadmin','ketua_bidaan','penyelia_bidaan','penyedia_bidaan','penolong_penyedia_bidaan','penyedia_anggaran','pemantau_bidaan'];
let checks = 0;

// Batch 202: verify the real rendered header line breaks and the shared,
// non-interactive value field rather than relying on CSS class names alone.
const fixedGeometry = field => field.evaluate(dl => {
    const dt=dl.querySelector('dt'), dd=dl.querySelector('dd'), style=getComputedStyle(dd);
    const label=dt.getBoundingClientRect(), value=dd.getBoundingClientRect();
    return {
        label:dt.textContent.trim(), value:dd.textContent.trim(), gap:value.top-label.bottom,
        height:value.height, top:value.top, bottom:value.bottom,
        paddingInline:parseFloat(style.paddingLeft), paddingBlock:parseFloat(style.paddingTop),
        borderWidth:parseFloat(style.borderLeftWidth), borderStyle:style.borderLeftStyle,
        background:style.backgroundColor,
        interactive:!!dl.querySelector('input,select,textarea,button,a,[tabindex],[role=combobox]') || dl.hasAttribute('tabindex')
    };
});
const assertFixedGeometry = (geometry, width, description) => {
    if (!geometry.value || Math.abs(geometry.gap-8)>1 || geometry.height<(width<768?43:39)
        || geometry.paddingInline!==12 || geometry.paddingBlock!==8 || geometry.borderWidth!==1
        || geometry.borderStyle!=='solid' || geometry.background==='rgba(0, 0, 0, 0)'
        || geometry.background==='rgb(255, 255, 255)' || geometry.interactive) {
        throw Error(description+' is not a quiet aligned fixed-value field at '+width+' '+JSON.stringify(geometry));
    }
};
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
    const fixedField=await fixedGeometry(fixed);
    assertFixedGeometry(fixedField,width,'Bida Peruntukan PTJ');
    if(await fixed.evaluate(dl=>new FormData(dl.closest('form')).has('ptj_id')))throw Error('Fixed PTJ became a posted control');
    const cycleBox=await page.locator('#bid-cycle').boundingBox();
    if(width>=768 && Math.abs(fixedField.bottom-cycleBox.y-cycleBox.height)>2)throw Error('Fixed PTJ detached from Kitaran baseline at '+width);
    if(width<768 && fixedField.top<=cycleBox.y+cycleBox.height)throw Error('Mobile fixed PTJ overlaps Kitaran at '+width);
    if(width<768){
        const field=await page.locator('#bid-cycle').boundingBox(),reset=await page.locator('.filter-reset').boundingBox();
        if(Math.abs(field.y+field.height-reset.y-reset.height)>2 || reset.height<43)throw Error('Mobile reset detached or undersized '+width);
    }
    await page.screenshot({path:'storage/app/ui-qa/batch190-fixed-ptj-'+width+'.png',fullPage:true});
    await load('bid-context');
    if(await page.locator('#bid-ptj').count()!==1||!await page.locator('#bid-cycle').inputValue())throw Error('Superadmin context missing selector or closest year');
    if(await page.locator('.bid-fixed-ptj').count())throw Error('Fixed context replaced the Superadmin picker');
    await load('registration-requester-list');
    const headerGeometry=await page.locator('.abm-page-heading').evaluate(header=>{
        const copy=header.querySelector('.page-heading-copy'), intro=copy.querySelector('.intro');
        const action=header.querySelector(':scope > a.button');
        // Measure the actual unwrapped sentence in its inherited font, then
        // count the real text lines after removing this invisible test probe.
        const probe=document.createElement('span');
        probe.style.cssText='position:absolute;visibility:hidden;display:inline-block;white-space:nowrap;width:max-content;max-width:none;padding:0;margin:0';
        probe.textContent=intro.textContent; intro.append(probe);
        const intrinsic=probe.getBoundingClientRect().width; probe.remove();
        const range=document.createRange(); range.selectNodeContents(intro);
        const lines=new Set([...range.getClientRects()].map(rect=>Math.round(rect.top))).size;
        const area=intro.getBoundingClientRect(), c=copy.getBoundingClientRect(), h=header.getBoundingClientRect(), a=action.getBoundingClientRect();
        return {naturalWidth:intrinsic,width:area.width,lines,copyRight:c.right,copyBottom:c.bottom,
            actionLeft:a.left,actionRight:a.right,actionTop:a.top,headerRight:h.right,headerLeft:h.left,copyLeft:c.left};
    });
    if((headerGeometry.naturalWidth<=headerGeometry.width+1&&headerGeometry.lines!==1)
        ||(headerGeometry.naturalWidth>headerGeometry.width+2&&headerGeometry.lines<2)
        ||(width>=1440&&(headerGeometry.lines!==1||Math.abs(headerGeometry.actionRight-headerGeometry.headerRight)>2||headerGeometry.copyRight>headerGeometry.actionLeft+1))
        ||(width<768&&(headerGeometry.actionTop<headerGeometry.copyBottom-1||headerGeometry.copyRight<headerGeometry.headerRight-2))) {
        throw Error('Intro did not use natural header width at '+width+' '+JSON.stringify(headerGeometry));
    }
    await page.screenshot({path:'storage/app/ui-qa/batch202-registration-header-'+width+'.png',fullPage:true});
    await load('registration-form');
    const registrationFacts=page.locator('.form-grid > .abm-fixed-field');
    if(await registrationFacts.count()!==2)throw Error('Registration fixed PTJ and Peranan not displayed');
    const ptj=await fixedGeometry(registrationFacts.nth(0)), peranan=await fixedGeometry(registrationFacts.nth(1));
    if(ptj.label!=='PTJ'||ptj.value!=='JPNT'||peranan.label!=='Peranan'||peranan.value!=='Penyedia Anggaran')throw Error('Registration predetermined context changed');
    assertFixedGeometry(ptj,width,'Registration PTJ');
    assertFixedGeometry(peranan,width,'Registration Peranan');
    if(await registrationFacts.first().evaluate(dl=>{const data=new FormData(dl.closest('form'));return data.has('ptj_id')||data.has('peranan');}))throw Error('Registration fixed context became editable POST data');
    if(width===390||width===1440){
        await page.screenshot({path:'storage/app/ui-qa/batch202-registration-fixed-'+width+'.png',fullPage:true});
        await load('program-edit');
        const workplace=page.locator('.program-choice .abm-fixed-field');
        if(await workplace.count()!==1)throw Error('Program/Aktiviti fixed workplace presentation missing');
        assertFixedGeometry(await fixedGeometry(workplace),width,'Program/Aktiviti Tempat Bertugas');
        const identity=page.locator('.program-choice input[type=hidden][name=tempat_bertugas_id]');
        if(await identity.count()!==1||!await identity.inputValue())throw Error('Program fixed workplace lost its existing hidden identity');
    }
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
 console.log('Batches 190/202: '+checks+' fixture/viewport checks, all passed.');
}finally{await browser.close();}
