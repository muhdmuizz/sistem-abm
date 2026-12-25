// Synthetic server-rendered SEC-24 fixtures; no operational data or browser session.
import { chromium } from '@playwright/test';
const browser=await chromium.launch();
const page=await browser.newPage();
try {
    for(const width of [1920,1440,1024,768,600,390,320]) {
        await page.setViewportSize({width,height:900});
        for(const fixture of ['security-events-empty','security-events-populated','security-events-users']) {
            await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
            if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)) throw Error('Security Events document overflow '+fixture+' '+width);
            if(fixture==='security-events-users') {
                await page.getByRole('link',{name:'Peristiwa Keselamatan',exact:true}).waitFor();
                await page.getByRole('link',{name:'Tambah Pengguna',exact:true}).waitFor();
            } else {
                await page.getByRole('heading',{name:'Peristiwa Keselamatan',exact:true}).waitFor();
                if(await page.locator('.sidebar [aria-current="page"]').count()!==1) throw Error('Parent navigation state');
                if(await page.getByRole('button',{name:'Tapis',exact:true}).isVisible()) throw Error('Live filter exposed redundant submit');
                if(fixture==='security-events-empty') await page.getByText('Tiada peristiwa keselamatan.',{exact:true}).waitFor();
                else {
                    await page.getByText('Peranan Superadmin diberikan',{exact:true}).waitFor();
                    await page.locator('.data-table').getByText('Perlu Perhatian',{exact:true}).first().waitFor();
                    if(await page.locator('.data-table thead th').count()!==7) throw Error('Missing security event fields');
                }
            }
            await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'.png',fullPage:true});
        }
    }
    await page.setViewportSize({width:1440,height:900});
    await page.goto('http://127.0.0.1:4173/security-events-empty.html');
    const target=url=>url.pathname==='/pentadbiran/peristiwa-keselamatan'&&url.searchParams.get('paparan')==='perhatian';
    await page.route(target,route=>route.fulfill({path:'storage/app/ui-qa/security-events-populated.html',contentType:'text/html'}));
    await page.getByLabel('Paparan',{exact:true}).selectOption('perhatian');
    await page.locator('#security-results').getByText('Peranan Superadmin diberikan',{exact:true}).waitFor();
    await page.unroute(target);
    console.log('Security Events: empty, populated, attention filter and entry action verified at seven widths.');
} finally {await browser.close();}
