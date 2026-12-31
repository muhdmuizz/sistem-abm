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
const checkTree = async (nav, label) => {
    const geometry = await nav.locator('.nav-children').evaluateAll(groups => groups.map(group => {
        const style = getComputedStyle(group);
        const links = [...group.querySelectorAll('.nav-link')];
        return {
            gutter: style.borderInlineStartWidth, clearGutter: style.borderInlineStartColor === 'rgba(0, 0, 0, 0)',
            contained: group.scrollWidth <= group.clientWidth + 1,
            segments: links.map(link => {
                const rect = link.getBoundingClientRect();
                const branch = getComputedStyle(link, '::before'), stem = getComputedStyle(link, '::after');
                return { label: link.getAttribute('aria-label'), top: rect.top, height: rect.height,
                    branch: rect.top + parseFloat(branch.top),
                    stemStart: rect.top + parseFloat(stem.top),
                    stemEnd: rect.bottom - parseFloat(stem.bottom),
                    sameX: branch.left === stem.left, branchWidth: branch.borderBlockStartWidth,
                    stemWidth: stem.borderInlineStartWidth, colour: branch.borderBlockStartColor === stem.borderInlineStartColor && stem.borderInlineStartColor === 'rgb(195, 208, 220)',
                    visible: branch.display !== 'none' && stem.display !== 'none' };
            })
        };
    }));
    const near = (a,b) => Math.abs(a-b) <= 0.5;
    for (const group of geometry) {
        assert(group.gutter==='1px' && group.clearGutter && group.contained && group.segments.length>0, 'Tree gutter '+label);
        group.segments.forEach((segment,index,segments) => {
            const first=index===0,last=index===segments.length-1;
            assert(segment.visible && segment.sameX && segment.branchWidth==='1px' && segment.stemWidth==='1px' && segment.colour, 'Tree segment paint '+label+' '+segment.label);
            assert(near(segment.branch,segment.top+segment.height/2), 'Horizontal branch not at leaf centre '+label+' '+segment.label);
            assert(first ? near(segment.stemStart,segment.top) : segment.stemStart<=segments[index-1].stemEnd+0.5, 'Broken incoming stem '+label+' '+segment.label);
            assert(last ? near(segment.stemEnd,segment.branch) : segment.stemEnd>segment.branch+8, 'Expected L terminal / T continuation '+label+' '+segment.label);
        });
    }
    return geometry;
};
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
            await checkTree(nav,role+' '+width);
            assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1), 'Page overflow '+role+' '+width);
            if (role==='superadmin' && [390,1440].includes(width)) await page.screenshot({path:'storage/app/ui-qa/batch213-'+width+'.png',fullPage:true});
            if (width<768) await page.locator('#mobile-close').click();
            checks++;
        }
    }
    // Exercise the training-only single-child group and a genuinely wrapped
    // last reference link without changing the product's layout or text.
    for (const width of [390,1440]) {
        await page.setViewportSize({width,height:1032});
        await page.goto(home('superadmin-training'));
        if (width<768) await page.locator('#mobile-open').click();
        const nav=width<768?drawer:sidebar;
        const tree=await checkTree(nav,'training '+width);
        assert(tree.some(group=>group.segments.length===1 && group.segments[0].label==='Uji sebagai Peranan'), 'Single-child training group');
        const lastReference=nav.locator('[data-nav-group="references"] .nav-link').last();
        const originalHeight=await lastReference.evaluate(link=>link.getBoundingClientRect().height);
        await lastReference.locator('.nav-label').evaluate(label=>{label.style.maxInlineSize='75px';label.style.overflowWrap='anywhere';});
        assert(await lastReference.evaluate(link=>link.getBoundingClientRect().height)>originalHeight+5, 'Wrapped terminal fixture '+width);
        await checkTree(nav,'wrapped '+width);
        await lastReference.scrollIntoViewIfNeeded();
        await page.screenshot({path:'storage/app/ui-qa/batch214-tree-wrapped-'+width+'.png',fullPage:true});
        await lastReference.locator('.nav-label').evaluate(label=>{label.style.removeProperty('max-inline-size');label.style.removeProperty('overflow-wrap');});
        await nav.locator('nav').evaluate(el=>el.scrollTop=0);
        await page.screenshot({path:'storage/app/ui-qa/batch214-tree-'+width+'.png',fullPage:true});
        const single=nav.locator('[data-nav-group="test-tools"] .nav-link');
        await single.scrollIntoViewIfNeeded();
        await page.screenshot({path:'storage/app/ui-qa/batch214-tree-single-'+width+'.png',fullPage:true});
        if (width<768) await page.locator('#mobile-close').click();
    }
    // Batch 214: every rendered, nonempty group retains a visible separator
    // in the compact rail, including combined roles and Alat Ujian.
    let railChecks = 0;
    for (const viewport of [{width:768,height:480},{width:1440,height:1032}]) {
        await page.setViewportSize(viewport);
        for (const role of [...roles,'combined-ppd','combined-smk','superadmin-training']) {
            await page.goto(home(role));
            const expectedGroups = await structure(sidebar);
            const leavesBefore = await sidebar.locator('.nav-link').evaluateAll(links=>links.map(link=>[link.getAttribute('aria-label'),link.getAttribute('href'),link.getAttribute('aria-current')]));
            assert(expectedGroups.every(g=>g[1].length>0) && JSON.stringify(expectedGroups.map(g=>g[0]))===JSON.stringify(ordered.filter(name=>expectedGroups.some(g=>g[0]===name))), 'Nonempty ordered groups '+role);
            assert(expectedGroups.some(g=>g[0]==='Alat Ujian')===(role==='superadmin-training'), 'Training-only separator scope '+role);
            await page.locator('#sidebar-toggle').click();
            const railGeometry = await sidebar.evaluate(rail => {
                const box = el => el.getBoundingClientRect();
                const groups = [...rail.querySelectorAll('details[data-nav-group]')];
                return {
                    width: box(rail).width,
                    controls: box(rail.querySelector('#sidebar-toggle')).bottom,
                    leaves: [...rail.querySelectorAll('.nav-link')].map(link=>[link.getAttribute('aria-label'),link.getAttribute('href'),link.getAttribute('aria-current')]),
                    groups: groups.map(group => {
                        const previous = group.previousElementSibling;
                        const prevLeaf = previous.matches('details') ? [...previous.querySelectorAll('.nav-link')].at(-1) : previous;
                        const links = [...group.querySelectorAll('.nav-link')];
                        const first = links[0], style = getComputedStyle(group);
                        return {
                            key: group.dataset.navGroup, open: group.open,
                            headingsHidden: getComputedStyle(group.querySelector('summary')).display==='none',
                            border: style.borderBlockStartWidth, borderStyle: style.borderBlockStartStyle, color: style.borderBlockStartColor,
                            before: box(group).top-box(prevLeaf).bottom, after: box(first).top-box(group).top,
                            intra: links.slice(1).map((link,index)=>box(link).top-box(links[index]).bottom),
                            reachable: links.every(link=>box(link).width>0 && box(link).height>=36 && link.querySelectorAll('svg').length===1 && getComputedStyle(link,'::before').display==='none' && getComputedStyle(link,'::after').display==='none')
                        };
                    })
                };
            });
            assert(railGeometry.width===80 && railGeometry.controls<=viewport.height, 'Rail width or fixed controls '+role);
            assert(JSON.stringify(railGeometry.leaves)===JSON.stringify(leavesBefore), 'Rail leaf identities/active state changed '+role);
            assert(railGeometry.groups.length===expectedGroups.length && railGeometry.groups.every(g=>g.open && g.headingsHidden && g.border==='1px' && g.borderStyle==='solid' && g.color==='rgb(170, 185, 200)' && g.before>=8 && g.after>=9 && g.intra.every(gap=>gap<g.before+g.after) && g.reachable), 'Rail separators/gaps '+role+' '+JSON.stringify(railGeometry.groups));
            const last = sidebar.locator('.nav-link').last();
            await last.scrollIntoViewIfNeeded();
            await last.focus();
            assert(await last.evaluate(link=>document.activeElement===link), 'Bottom leaf keyboard reachable '+role);
            if (role==='superadmin-training' && viewport.width===1440) {
                await page.screenshot({path:'storage/app/ui-qa/batch214-rail-training-bottom.png',fullPage:true});
                await sidebar.locator('nav').evaluate(nav=>nav.scrollTop=0);
                await page.screenshot({path:'storage/app/ui-qa/batch214-rail-training-top.png',fullPage:true});
            }
            await page.locator('#sidebar-toggle').click();
            assert(await allGroups(sidebar).evaluateAll(groups=>groups.every(group=>group.open)), 'Expanded preferences intact '+role);
            railChecks++;
        }
    }
    console.log('Batch 214: '+railChecks+' compact rail role/viewport states with measured separators, gaps, active state, keyboard and all links passed.');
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