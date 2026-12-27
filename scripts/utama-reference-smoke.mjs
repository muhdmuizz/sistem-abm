// Batch 180: actual server-rendered, synthetic role fixtures; no new layout tokens.
import { chromium } from '@playwright/test';
const browser = await chromium.launch(process.env.ABM_CHROMIUM_PATH ? {executablePath:process.env.ABM_CHROMIUM_PATH} : {});
const page=await browser.newPage();
const roles=['superadmin','ketua_bidaan','penyelia_bidaan','penyedia_bidaan','penolong_penyedia_bidaan','penyedia_anggaran','pemantau_bidaan'];
try {
    for(const width of [1920,1440,1024,768,600,390,320]) {
        await page.setViewportSize({width,height:900});
        for (const role of roles) {
            const admin=role==='superadmin';
            await page.goto('http://127.0.0.1:4173/utama-'+role+'-home.html');
            await page.locator('#home-references-heading').waitFor();
            if (role === 'penolong_penyedia_bidaan') {
                const work = page.locator('.home-work');
                if (await work.locator('a[title="Buka Analisis Bidaan"]').count() !== 1 ||
                    await work.locator('a[title="Buka Jana Laporan"]').count() !== 1 ||
                    await work.locator('article').count() !== 2)
                    throw Error('Penolong reporting-only shortcuts missing at '+width);
            }
            const geometry=await page.evaluate(()=>{
                const box=el=>el.getBoundingClientRect();
                const ref=document.querySelector('[aria-labelledby="home-references-heading"]');
                const group=ref.parentElement, work=document.querySelector('.home-work');
                const admin=document.querySelector('[aria-labelledby="home-admin-heading"]');
                return {overflow:document.documentElement.scrollWidth-innerWidth, slots:group.children.length,
                    x:box(group).left, refX:box(ref).left, workX:box(work).left,
                    gap:box(group).top-box(work).bottom, refWidth:box(ref).width, groupWidth:box(group).width,
                    adminRight:admin?box(admin).right:0, adminBottom:admin?box(admin).bottom:0, refTop:box(ref).top,
                    label:document.querySelector('.cycle')?.textContent.trim(),
                    sectionGap:parseFloat(getComputedStyle(document.querySelector('.home-workspace')).rowGap)};
            });
            if(geometry.overflow>1||geometry.slots!==(admin?2:1)||geometry.label!=='Kitaran ABM 2028'
                ||Math.abs(geometry.x-geometry.workX)>1||Math.abs(geometry.gap-geometry.sectionGap)>1
                ||Math.abs(geometry.sectionGap-24)>1||(!admin&&(Math.abs(geometry.refX-geometry.x)>1
                    ||Math.abs(geometry.refWidth-geometry.groupWidth)>1)))
                throw Error(role+' home geometry '+width+' '+JSON.stringify(geometry));
            if(admin && geometry.refX!==geometry.x && geometry.refX<geometry.adminRight)
                throw Error('Panels overlap at '+width);
            await page.screenshot({path:'storage/app/ui-qa/utama-'+role+'-home-'+width+'.png',fullPage:true});
            for (const fixture of ['directory','rpm']) {
                await page.goto('http://127.0.0.1:4173/utama-'+role+'-'+fixture+'.html');
                if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)) throw Error(role+' '+fixture+' overflow '+width);
                if((await page.locator('.reference-action-heading').count() > 0)!==admin) throw Error(role+' unexpected management column');
                if (!admin && await page.locator('main a[title^="Tambah"]').count()) throw Error(role+' unexpected management link');
            }
        }
    }
    console.log('Utama: all seven roles at seven widths; header, panel geometry, 24px separation, scoped reference actions passed.');
} finally { await browser.close(); }
