const { chromium } = await import(process.env.ABM_PLAYWRIGHT_MODULE || '@playwright/test');
const browser = await chromium.launch(process.env.ABM_CHROMIUM_PATH ? {executablePath: process.env.ABM_CHROMIUM_PATH} : {});
const base = 'http://127.0.0.1:4173/';
const roles = ['superadmin','ketua_bidaan','penyelia_bidaan','penyedia_bidaan','penolong_penyedia_bidaan','penyedia_anggaran','pemantau_bidaan'];
const ordered = ['Ruang Kerja','Analisis & Laporan','Pentadbiran','Rujukan','Alat Ujian'];
const assert = (condition, label) => { if (!condition) throw Error(label); };
let checks = 0;
const page = await browser.newPage();
const errors = [];
page.on('pageerror', err => errors.push(err.message));
const allGroups = nav => nav.locator('details[data-nav-group]');
const structure = nav => allGroups(nav).evaluateAll(groups => groups.map(group => [group.getAttribute('aria-label'), [...group.querySelectorAll('a')].map(link => link.getAttribute('aria-label'))]));
const sidebar = page.locator('.sidebar');
const drawer = page.locator('#mobile-navigation');
const ref = sidebar.locator('[data-nav-group="references"]');
const mobileRef = drawer.locator('[data-nav-group="references"]');
const home = role => base+'utama-'+role+'-home.html';
const gradient = el => el.evaluate(node => getComputedStyle(node).backgroundImage);
const luminance = hex => {
    const rgb = hex.match(/../g).map(v => parseInt(v, 16)/255).map(v => v <= .04045 ? v/12.92 : ((v+.055)/1.055)**2.4);
    return rgb[0]*.2126 + rgb[1]*.7152 + rgb[2]*.0722;
};
try {
    for (const width of [320,390,768,1440]) {
        await page.setViewportSize({width,height:900});
        for (const role of roles) {
            await page.goto(home(role));
            if (width < 768) await page.locator('#mobile-open').click();
            const nav = width < 768 ? drawer : sidebar;
            const groups = await structure(nav);
            assert(JSON.stringify(groups)===JSON.stringify(await structure(width < 768 ? sidebar : drawer)), 'Desktop/mobile parity '+role);
            assert(groups.every(g=>g[1].length>0) && JSON.stringify(groups.map(g=>g[0]))===JSON.stringify(ordered.filter(g=>groups.some(row=>row[0]===g))), 'Group order/nonempty '+role);
            assert(await nav.locator('nav > a[aria-label="Utama"]').count()===1, 'Standalone Utama');
            assert(await allGroups(nav).evaluateAll(groups=>groups.every(g=>g.open)), 'Default open');
            assert(await nav.locator('.nav-link').evaluateAll(links=>links.every(link=>link.getBoundingClientRect().height>=(innerWidth<768?44:36))), 'Target size '+role);
            const icons = await nav.locator('.nav-link > svg').evaluateAll(nodes=>nodes.map(node=>node.innerHTML));
            assert(new Set(icons).size===icons.length, 'Distinct leaf icons '+role);
            assert(await nav.locator('.nav-children').evaluateAll(groups=>groups.every(g=>getComputedStyle(g).borderInlineStartWidth==='1px' && g.scrollWidth<=g.clientWidth+1)), 'Tree geometry '+role);
            assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1), 'Page overflow '+role+' '+width);
            if (role==='superadmin' && [390,1440].includes(width)) await page.screenshot({path:'storage/app/ui-qa/batch213-'+width+'.png',fullPage:true});
            if (width<768) await page.locator('#mobile-close').click();
            checks++;
        }
    }
    await page.setViewportSize({width:1440,height:900});
    await page.goto(home('superadmin'));
    const brand = await gradient(sidebar.locator('.sidebar-brand'));
    assert(brand.includes('linear-gradient') && (brand.includes('rgb(32, 62, 92)') || brand.includes('color(srgb 0.124902 0.242157 0.359412)')) && brand.includes('rgb(43, 77, 109)'), 'Exact sidebar gradient '+brand);
    assert(await gradient(ref.locator('summary'))==='none', 'Flat group heading');
    await ref.locator('summary').focus();
    await page.keyboard.press('Enter');
    assert(!await ref.evaluate(g=>g.open), 'Keyboard disclosure');
    await page.reload();
    assert(!await ref.evaluate(g=>g.open), 'Desktop preference persisted');
    await page.locator('#sidebar-toggle').click();
    assert(await allGroups(sidebar).evaluateAll(groups=>groups.every(g=>g.open)), 'Collapsed rail exposes all leaves');
    assert(await sidebar.locator('.nav-link').evaluateAll(links=>links.every(link=>link.getClientRects().length && link.getAttribute('aria-label'))), 'Collapsed accessible leaves');
    const ptj = sidebar.locator('a[aria-label="PTJ"]');
    await ptj.scrollIntoViewIfNeeded();
    await ptj.hover();
    assert(await page.locator('.sidebar-tooltip').textContent()==='PTJ' && await page.locator('.sidebar-tooltip').isVisible(), 'Rail tooltip');
    await page.screenshot({path:'storage/app/ui-qa/batch213-collapsed.png',fullPage:true});
    await page.locator('#sidebar-toggle').click();
    assert(!await ref.evaluate(g=>g.open), 'Restore expanded preference');
    await page.goto(base+'utama-superadmin-directory.html');
    assert(await ref.evaluate(g=>g.open), 'Active group automatically opens');
    assert(await ptj.getAttribute('aria-current')==='page', 'Reference exact current page');
    await page.goto(home('superadmin'));
    await page.setViewportSize({width:390,height:900});
    await page.locator('#mobile-open').click();
    assert(await mobileRef.evaluate(g=>g.open), 'Mobile independent preference');
    await mobileRef.locator('summary').click();
    assert(!await mobileRef.evaluate(g=>g.open), 'Mobile collapse');
    await page.reload();
    await page.locator('#mobile-open').click();
    assert(!await mobileRef.evaluate(g=>g.open), 'Mobile persisted preference');
    await page.locator('#mobile-close').click();
    await page.goto(base+'login.html');
    assert(await gradient(page.locator('.login-identity'))===brand, 'Same exact login identity gradient');
    assert(await gradient(page.locator('.google-sign-in'))==='none', 'Flat login button');
    for (const end of ['203e5c','2b4d6d']) {
        assert((luminance('ffffff')+.05)/(luminance(end)+.05)>4.5,'White WCAG AA');
        assert((luminance('e1eaf3')+.05)/(luminance(end)+.05)>4.5,'Organisation WCAG AA');
    }
    await page.screenshot({path:'storage/app/ui-qa/batch213-login.png',fullPage:true});
    assert(errors.length===0,'Page errors: '+errors.join('; '));
    const native = await browser.newPage({javaScriptEnabled:false,viewport:{width:1440,height:900}});
    await native.goto(home('superadmin'));
    const details=native.locator('.sidebar [data-nav-group="references"]');
    assert(await details.evaluate(g=>g.open),'No-JS default open');
    await details.locator('summary').click();
    assert(!await details.evaluate(g=>g.open),'No-JS native collapse');
    await details.locator('summary').click();
    assert(await details.evaluate(g=>g.open),'No-JS native expansion');
    await native.close();
    console.log('Batch 213: '+checks+' roles/viewport states plus desktop/mobile disclosure persistence, collapsed rail tooltip, current location, exact gradient, contrast and no-JS checks passed.');
} finally { await browser.close(); }