import './money-check.mjs';
import './gaji-calculation.test.mjs';
import { chromium } from '@playwright/test';
import * as layoutFs from 'node:fs';
import { join as joinLayoutPath } from 'node:path';
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
for (const width of [1440, 390]) {
    await page.setViewportSize({width, height: 900});
    await page.goto('http://127.0.0.1:4173/cadangan-item-form.html');
    const form = page.locator('form[aria-describedby="cadangan-use"]');
    await form.getByLabel('Kadar/ Harga Seunit Dicadangkan (RM)', {exact:true}).waitFor();
    await form.getByLabel('Justifikasi Cadangan Item Baharu', {exact:true}).waitFor();
    await page.getByRole('heading', {name:'Maklumat Anggaran',exact:true}).waitFor();
    await page.getByRole('heading', {name:'Maklumat Item',exact:true}).waitFor();
    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Cadangan Item Baharu form overflows');
    await page.screenshot({path:'storage/app/ui-qa/cadangan-item-form-'+width+'.png',fullPage:true});
    await page.goto('http://127.0.0.1:4173/cadangan-item-raw-form.html');
    const category = page.locator('[data-proposal-examples] [name=kategori]');
    const name = page.getByLabel('Nama Item', {exact:true});
    const price = page.getByLabel('Kadar/ Harga Seunit Dicadangkan (RM)', {exact:true});
    const nameExample = page.locator('#cadangan-nama-example');
    if (await nameExample.isVisible() || await page.locator('[data-proposal-examples] [name=unit]').count()) {
        throw Error('Proposal must start with no examples or editable Unit');
    }
    await category.selectOption('Alat Ganti Elektrik');
    if (!(await nameExample.innerText()).includes('Alat Ganti Kipas') || await name.inputValue() || await price.inputValue()) {
        throw Error('Proposal examples did not respect empty input');
    }
    await name.fill('Item ujian');
    await price.fill('15.00');
    await category.selectOption('Alat Ganti Kenderaan');
    if (!(await nameExample.innerText()).includes('AdBlue')
        || (await name.inputValue()) !== 'Item ujian' || (await price.inputValue()) !== '15.00') {
        throw Error('Switching proposal examples lost context or typed values');
    }
    const nameBox = await name.boundingBox(), priceBox = await price.boundingBox();
    if (width === 1440 ? Math.abs(nameBox.y - priceBox.y) > 2 : priceBox.y <= nameBox.y) {
        throw Error('Proposal fields did not use the expected responsive columns');
    }
    if (!await page.evaluate(() => !dispatchEvent(new Event('beforeunload',{cancelable:true})))) {
        throw Error('Proposal edits are not protected before leaving');
    }
    await page.goto('http://127.0.0.1:4173/cadangan-item-history.html');
    const history = page.getByRole('region', {name:'Senarai Cadangan Saya'});
    if (await history.getByRole('columnheader').count() !== 7 || !await history.getByText('Menunggu Semakan').isVisible()
        || !await history.getByRole('button', {name:'Padam Penutup Suis Cadangan'}).isVisible()
        || await page.locator('[data-proposal-examples]').count()
        || await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) {
        throw Error('Cadangan Saya table lost columns, status or mobile containment');
    }
    await history.getByRole('button', {name:'Padam Penutup Suis Cadangan'}).click();
    const confirmation = page.getByRole('dialog');
    await confirmation.getByText(/Padam cadangan ini/).waitFor();
    await confirmation.getByRole('button', {name:'Batal'}).click();
    await page.screenshot({path:'storage/app/ui-qa/cadangan-item-history-'+width+'.png',fullPage:true});
    await page.goto('http://127.0.0.1:4173/cadangan-item-history-in-use.html');
    const inUse = page.getByRole('row').filter({hasText:'Penutup Suis Cadangan'});
    if (!await inUse.getByText('Digunakan dalam Anggaran').isVisible() || await inUse.getByRole('button', {name:/Padam/}).count()) {
        throw Error('A proposal saved in Anggaran still offers withdrawal');
    }
    await page.goto('http://127.0.0.1:4173/cadangan-item-invalid.html');
    if (await page.locator('#cadangan-kadar[aria-invalid=true]').count()!==1) throw Error('Proposal form does not identify the invalid rate');
    await page.screenshot({path:'storage/app/ui-qa/cadangan-item-invalid-'+width+'.png',fullPage:true});
    await page.goto('http://127.0.0.1:4173/cadangan-history-decisions.html');
    const approved = page.getByRole('row').filter({hasText:'Toner Cadangan'});
    await approved.locator('summary').click();
    if (!await approved.getByText('RM 17.25').isVisible() || !await approved.getByText('Kadar disahkan.', {exact:true}).isVisible()) {
        throw Error('Proposal tracking does not show the approved rate and remarks');
    }
    await page.screenshot({path:'storage/app/ui-qa/cadangan-history-decisions-'+width+'.png',fullPage:true});
}
await page.setViewportSize({width: 1440, height: 1000});
for (const width of [1440, 390]) {
    await page.setViewportSize({width, height:900});
    await page.goto('http://127.0.0.1:4173/cadangan-review-list.html');
    const review = page.getByRole('link', {name:'Semak Toner Cadangan', exact:true});
    await review.waitFor();
    const headers = await page.locator('.proposal-list thead th').allTextContents();
    const filters = page.locator('form[data-live-filter="proposal-results"]');
    if ((await filters.locator('label').allTextContents()).join('|') !== 'OS|Kategori|Subkategori|PTJ Pencadang|Status'
        || await filters.getByRole('searchbox').count() || await filters.getByRole('button', {name:'Tapis'}).isVisible()) {
        throw Error('Proposal review controls do not use the five live dropdowns');
    }
    const filterRows = await filters.locator('select').evaluateAll(selects =>
        new Set(selects.map(select => Math.round(select.getBoundingClientRect().top))).size);
    if (filterRows !== (width === 1440 ? 1 : 5)) throw Error('Proposal filters do not fit their responsive layout');
    if (headers.join('|') !== 'Bil.|OS|Subkategori|Nama Item|Harga Seunit|PTJ Pencadang|Tarikh Cadangan|Status|Tindakan'
        || !await page.getByRole('cell', {name:'JPNT Penyedia Anggaran'}).first().isVisible()) throw Error('Review listing lost the approved columns or real proposer');
    if (await page.getByRole('button', {name:'Luluskan', exact:true}).count()
        || await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) {
        throw Error('Proposal list exposes decisions or overflows the page');
    }
    await page.screenshot({path:'storage/app/ui-qa/cadangan-review-list-'+width+'.png',fullPage:true});
    const isReviewFilter = url => url.pathname === '/pentadbiran/cadangan-item' && url.searchParams.get('os') === '27000';
    await page.route(isReviewFilter, route =>
        route.fulfill({path:'storage/app/ui-qa/cadangan-review-list.html', contentType:'text/html'}));
    await filters.getByLabel('OS', {exact:true}).selectOption('27000');
    await page.waitForURL(isReviewFilter);
    await page.unroute(isReviewFilter);
    await page.route('**/pentadbiran/cadangan-item/*', route =>
        route.fulfill({path:'storage/app/ui-qa/cadangan-review-detail.html', contentType:'text/html'}));
    await review.click();
    await page.getByRole('region',{name:'Maklumat Cadangan'}).getByRole('article',{name:'Justifikasi Cadangan'}).getByText('Bekalan tambahan diperlukan.', {exact:true}).waitFor();
    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Proposal detail overflows');
    await page.screenshot({path:'storage/app/ui-qa/cadangan-review-detail-'+width+'.png',fullPage:true});
    await page.unroute('**/pentadbiran/cadangan-item/*');
    await page.goto('http://127.0.0.1:4173/cadangan-review-complete.html');
    if (await page.getByRole('button', {name:'Luluskan',exact:true}).count()
        || !await page.getByRole('article', {name:'Catatan Keputusan'}).isVisible()) throw Error('Completed proposal is not read-only');
    await page.screenshot({path:'storage/app/ui-qa/cadangan-review-complete-'+width+'.png',fullPage:true});
}
for (const [label, status] of [['Luluskan', 'diluluskan'], ['Tolak', 'ditolak']]) {
    await page.goto('http://127.0.0.1:4173/cadangan-review-detail.html');
    await page.getByLabel('Catatan Keputusan', {exact:true}).fill('Catatan keputusan ujian');
    await page.route('**/pentadbiran/cadangan-item/*', route => route.fulfill({body:'Keputusan diterima'}));
    const [request] = await Promise.all([
        page.waitForRequest(request => request.method() === 'POST' && request.url().includes('/pentadbiran/cadangan-item/')),
        page.getByRole('button', {name:label, exact:true}).click(),
    ]);
    if (new URLSearchParams(request.postData()).get('status') !== status
        || new URL(request.url()).searchParams.get('status') !== 'menunggu') throw Error('Proposal decision was not separated from the status filter');
    await page.unroute('**/pentadbiran/cadangan-item/*');
}
await page.setViewportSize({width: 1440, height: 1000});
await page.goto('http://127.0.0.1:4173/ptj.html');
for (const width of [1440, 390]) {
    await page.setViewportSize({width, height: 900});
    for (const name of ['references-filtered', 'references-no-results']) {
        await page.goto(`http://127.0.0.1:4173/${name}.html`);
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error(`${name} search overflow at ${width}`);
        if (!await page.getByRole('searchbox', {name:'Cari PTJ'}).isVisible()) throw Error('Reference search unavailable');
        if (name === 'references-no-results' && !await page.getByText('Tiada rekod sepadan. Cuba carian atau penapis lain.').isVisible()) throw Error('Filtered empty state missing');
    }
}
await page.setViewportSize({width:1440,height:1000});
await page.goto('http://127.0.0.1:4173/references-filtered.html');
{
    const search = page.getByRole('searchbox',{name:'Cari PTJ'});
    const ptjFilterPath = '/pentadbiran/rujukan/ptj';
    const isReferenceFilter = url => url.pathname === ptjFilterPath && url.searchParams.has('q');
    const queries = [];
    await page.route(isReferenceFilter, route => {
        queries.push(new URL(route.request().url()).searchParams.get('q'));
        return route.fulfill({path:'storage/app/ui-qa/references-no-results.html',contentType:'text/html'});
    });
    await search.focus();
    await search.fill('sem');
    await search.fill('semakan terkini');
    await page.getByText('Tiada rekod sepadan. Cuba carian atau penapis lain.',{exact:true}).waitFor();
    if (queries.join('|')!=='semakan terkini' || !await search.evaluate(el=>el===document.activeElement) ||
        new URL(page.url()).pathname !== ptjFilterPath ||
        new URL(page.url()).searchParams.get('q') !== 'semakan terkini') throw Error('Shared live reference search lost its debounce, focus or URL');
    await page.unroute(isReferenceFilter);
}
// Newly managed reference lists use the same automatic filter, not a visible Tapis button.
for (const [fixture, emptyFixture, resultsId, contextName, contextValue, emptyText] of [
    ['rpm-live-strategi', 'rpm-live-empty', 'rpm-list-results', 'jenis', 'strategi', 'Tiada rujukan sepadan.'],
    ['os-option-live-list', 'os-option-live-empty', 'os-option-list-results', 'kumpulan', 'utility-pukal', 'Tiada rujukan sepadan.'],
    ['structure-live-list', 'structure-live-empty', 'structure-list-results', null, null, 'Tiada pemetaan sepadan.'],
]) {
    await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
    const form=page.locator('form[data-live-filter="'+resultsId+'"]'), search=form.locator('input[type=search]');
    if (!await form.locator('[data-live-filter-submit]').isHidden()) throw Error('Manual Tapis is visible: '+fixture);
    const path=new URL(await form.getAttribute('action')).pathname;
    const filter=url=>url.pathname===path && url.searchParams.has('q');
    const requests=[];
    await page.route(filter, route=>{
        requests.push(new URL(route.request().url()));
        return route.fulfill({path:'storage/app/ui-qa/'+emptyFixture+'.html',contentType:'text/html'});
    });
    await search.focus();
    await search.fill('Tiada padanan');
    await search.fill('Tiada padanan 987654');
    await page.locator('#'+resultsId).getByText(emptyText,{exact:true}).waitFor();
    if (requests.length!==1 || requests[0].searchParams.get('q')!=='Tiada padanan 987654' ||
        (contextName&&requests[0].searchParams.get(contextName)!==contextValue) ||
        !await search.evaluate(el=>el===document.activeElement) ||
        new URL(page.url()).searchParams.get('q')!=='Tiada padanan 987654') throw Error('Automatic reference filter lost context, debounce or focus: '+fixture);
    await page.unroute(filter);
}
await page.goto('http://127.0.0.1:4173/rpm-live-teras.html');
{
    const form=page.locator('form[data-live-filter="rpm-list-results"]'), path=new URL(await form.getAttribute('action')).pathname;
    const kind=url=>url.pathname===path && url.searchParams.get('jenis')==='strategi';
    await page.route(kind, route=>route.fulfill({path:'storage/app/ui-qa/rpm-live-strategi.html',contentType:'text/html'}));
    await form.locator('select[name=jenis]').selectOption('strategi');
    await page.waitForURL(url=>url.pathname===path && url.searchParams.get('jenis')==='strategi');
    await page.locator('[data-live-filter-submit]').waitFor({state:'hidden'});
    if(await page.locator('#rpm-level').inputValue()!=='strategi') throw Error('RPM context change did not refresh automatically');
    await page.unroute(kind);
}
await page.goto('http://127.0.0.1:4173/ptj.html');
if (await page.locator('.sidebar .nav-link').count() !== await page.locator('.sidebar .nav-link > svg').count()) throw Error('Sidebar navigation icon missing');
const hoverNav = page.locator('.sidebar .nav-link:not(.selected)').first();
const navBeforeHover = await hoverNav.evaluate(el => getComputedStyle(el).backgroundColor);
await hoverNav.hover();
if (await hoverNav.evaluate(el => getComputedStyle(el).backgroundColor) === navBeforeHover) throw Error('Sidebar navigation needs visible hover feedback');
if (!await page.locator('.sidebar .brand-logo').evaluate(el => el.complete && el.naturalWidth > 0)) throw Error('Sidebar Jata Negara image missing');
if (await page.locator('#sidebar-toggle').getAttribute('aria-label') !== 'Runtuhkan navigasi') throw Error('Expanded sidebar toggle label incorrect');
const toggleStyle = await page.locator('#sidebar-toggle').evaluate(el => ({border: getComputedStyle(el).borderTopWidth, separator: getComputedStyle(el.parentElement).borderTopStyle}));
if (toggleStyle.border !== '0px' || toggleStyle.separator !== 'solid') throw Error('Sidebar toggle should be borderless with a separator');
await page.screenshot({ path: 'storage/app/ui-qa/desktop.png', fullPage: true });
await page.locator('#sidebar-toggle').click();
if (await page.locator('#sidebar-toggle').getAttribute('aria-label') !== 'Kembangkan navigasi') throw Error('Collapsed sidebar toggle label incorrect');
await page.reload();
if (!(await page.locator(".sidebar").getByRole("link", { name: "Utama", exact: true }).count())) throw Error("Collapsed navigation has no accessible name");
if (!(await page.locator('body').evaluate(el => el.classList.contains('sidebar-collapsed')))) throw Error('Sidebar preference lost');
await page.route('**/abm.js', route => route.abort());
await page.reload();
if (!(await page.locator('body').evaluate(el => el.classList.contains('sidebar-collapsed')))) throw Error('Collapsed sidebar must be restored before deferred script');
await page.unroute('**/abm.js');
await page.goto('http://127.0.0.1:4173/home.html');
const selectedNav = page.locator('.sidebar .nav-link.selected').first();
if (await selectedNav.evaluate(el => getComputedStyle(el).boxShadow !== 'none' || getComputedStyle(el).fontWeight !== '600')) {
    throw Error('Current navigation must use semibold text without an inset stripe');
}
const panels = page.locator('.home-panel');
if (!await panels.count() || await panels.evaluateAll(items => items.some(el => {
    const style = getComputedStyle(el);
    return style.borderWidth !== '1px' || style.borderRadius !== '6px' || style.borderColor !== style.borderTopColor;
}))) throw Error('Home panels must use a uniform neutral border');
const confirmForm = page.locator('form[data-confirm]').first();
await page.locator('.home-session > summary').click();
const confirmSubmit = confirmForm.locator('button[type=submit]');
const confirmation = page.locator('#action-confirmation');
await confirmSubmit.click();
if (!await confirmation.evaluate(el => el.open)) throw Error('In-system confirmation did not open');
if (!(await confirmation.locator('#action-confirmation-message').innerText()).includes('Log keluar semua peranti')) throw Error('Confirmation message changed');
await confirmation.locator('[data-confirm-cancel]').click();
if (await confirmation.evaluate(el => el.open) || await confirmSubmit.isDisabled()) throw Error('Cancelled confirmation left form unavailable');
let confirmedPosts = 0;
await page.route(await confirmForm.getAttribute('action'), route => { confirmedPosts++; return route.fulfill({status:200, contentType:'text/html', body:'Confirmation test complete'}); });
await confirmSubmit.click();
await confirmation.locator('[data-confirm-accept]').click();
await page.waitForURL('**/sesi/**');
if (confirmedPosts !== 1) throw Error('Confirmation should submit exactly once');
await page.goto('http://127.0.0.1:4173/ptj.html');
await page.setViewportSize({ width: 390, height: 844 });
await page.reload();
await page.locator('#mobile-open').click();
if (!(await page.locator('#mobile-navigation').evaluate(el => el.open))) throw Error('Drawer did not open');
await page.keyboard.press('Escape');
if (await page.locator('#mobile-navigation').evaluate(el => el.open)) throw Error('Drawer did not close');
if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Mobile overflow');
await page.screenshot({ path: 'storage/app/ui-qa/mobile.png', fullPage: true });
await page.goto('http://127.0.0.1:4173/login.html');
await page.screenshot({ path: 'storage/app/ui-qa/login.png', fullPage: true });

await page.setViewportSize({ width: 1440, height: 1000 });
await page.goto('http://127.0.0.1:4173/user-form.html');
if (await page.locator('body').evaluate(el => el.classList.contains('sidebar-collapsed'))) await page.locator('#sidebar-toggle').click();
await page.locator('#name').fill('Pegawai Rujukan');
await page.locator('#email').fill('rujukan@example.test');
const chooseUserOption = async (select, value) => {
    const label = await select.locator('option').evaluateAll((options,id)=>options.find(o=>o.value===id)?.textContent,value);
    if (!label) throw Error('Missing user selector option');
    const root = select.locator('..');
    const input = root.getByRole('combobox');
    await input.fill(label);
    await root.getByRole('option',{name:label,exact:true}).click();
    if(await select.inputValue()!==value)throw Error('User selector lost committed ID');
};
const identityPtj = page.locator('#identity-ptj');
const jpntId = await identityPtj.locator('option').evaluateAll(options=>options.find(o=>o.textContent==='JPNT')?.value);
await chooseUserOption(identityPtj,jpntId);
const workplace = page.locator('#identity-workplace');
const ownId = await workplace.locator('option').evaluateAll(options => options.find(o => o.textContent.includes('Sektor Pengurusan') && !o.disabled)?.value);
if (!ownId) throw Error('Real Sektor option missing');
await chooseUserOption(workplace,ownId);
const group = page.locator('[data-role="penyedia_anggaran"]');
await group.locator('summary').click();
await group.locator('.role-enabled').check();
await group.locator('.add-assignment').click();
await group.locator('.add-assignment').click();
if (await group.locator('[data-assignment-row]').count() !== 2) throw Error('Assignment rows not added');
const ids = await group.locator('[data-assignment-row] [id]').evaluateAll(nodes => nodes.map(n => n.id));
if (new Set(ids).size !== ids.length || ids.some(id => id.includes('NEWROW'))) throw Error('Dynamic row identity collision');
await chooseUserOption(group.locator('[data-assignment-row]').first().locator('select[name$="[ptj_id]"]'),jpntId);
await group.locator('[data-assignment-row]').first().locator('select[name$="[aktiviti_kewangan_id]"]').selectOption({ index: 1 });
await chooseUserOption(group.locator('[data-own-workplace]').first(),ownId);
if (await group.locator('[data-own-workplace]').first().locator('option:not([disabled])').count() !== 2) throw Error('Own workplace selector leaks other workplaces');
const otherId = await workplace.locator('option').evaluateAll(options => options.find(o => o.value && !o.disabled && !o.selected)?.value);
await chooseUserOption(workplace,otherId);
if (await group.locator('[data-own-workplace]').first().inputValue() !== ownId) throw Error('Workplace restriction silently broadened');
if (await group.locator('[data-own-workplace]').first().locator('..').getByRole('combobox').evaluate(el => el.checkValidity())) throw Error('Invalid own-workplace scope not flagged');
await chooseUserOption(workplace,ownId);
await group.locator('[data-assignment-row]').last().locator('.remove-assignment').click();
if (await group.locator('[data-assignment-row]').count() !== 1) throw Error('Assignment removal failed');
await page.evaluate(() => window.scrollTo(0, 0));
await page.screenshot({ path: 'storage/app/ui-qa/user-form-desktop.png', fullPage: true });
await page.setViewportSize({ width: 390, height: 844 });
if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Mobile user form overflow');
await page.evaluate(() => window.scrollTo(0, 0));
await page.screenshot({ path: 'storage/app/ui-qa/user-form-mobile.png', fullPage: true });
page.on('dialog', dialog => dialog.accept());
await page.goto('http://127.0.0.1:4173/users.html');
if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Mobile users list overflow');
await page.screenshot({ path: 'storage/app/ui-qa/users-mobile.png', fullPage: true });
await page.setViewportSize({ width: 1440, height: 1000 });
await page.screenshot({ path: 'storage/app/ui-qa/users-desktop.png', fullPage: true });

await page.goto('http://127.0.0.1:4173/permissions-category.html');
page.removeAllListeners('dialog');
page.on('dialog', dialog => dialog.accept());
const permissionGroups = page.locator('[data-permission-activity]').filter({ has: page.locator('.permission-os-row') });
const permissionGroup = permissionGroups.first();
await permissionGroup.locator('summary').click();
const parentChoice = permissionGroup.locator('[data-parent-setting="yes"] .permission-choice');
const firstOs = permissionGroup.locator('[data-parent-setting="no"]').first();
const osChoice = firstOs.locator('.permission-choice');
if(await osChoice.inputValue()!=='unset')throw Error('Unset OS is not explicit');
await osChoice.selectOption('allow');
await parentChoice.selectOption('deny');
if(await osChoice.inputValue()!=='allow')throw Error('Disabling activity erased an OS selection');
if(!(await permissionGroup.locator('.permission-preview').textContent()).includes('0 OS'))throw Error('Parent masking preview wrong');
await parentChoice.selectOption('allow');
if(!(await permissionGroup.locator('.permission-preview').textContent()).includes('1 OS'))throw Error('Parent restore preview wrong');
const permissionOsChoices=permissionGroup.locator('[data-parent-setting="no"] .permission-choice');
if(await permissionOsChoices.evaluateAll(nodes=>nodes.filter(n=>n.value==='allow').length)!==1)throw Error('Parent toggle granted all OS');
await permissionGroup.locator('[data-permission-choice-all="allow"]').click();
if(await permissionOsChoices.evaluateAll(nodes=>nodes.some(n=>n.value!=='allow')))throw Error('Bulk allow failed');
await parentChoice.selectOption('deny');
if(!(await permissionGroup.locator('.permission-preview').textContent()).includes('0 OS'))throw Error('Bulk values override parent');
await parentChoice.selectOption('allow');
await permissionGroup.locator('[data-permission-choice-all="deny"]').click();
if(await permissionOsChoices.evaluateAll(nodes=>nodes.some(n=>n.value!=='deny')))throw Error('Bulk block failed');
await permissionGroup.locator('[data-permission-choice-all="unset"]').click();
if(await permissionOsChoices.evaluateAll(nodes=>nodes.some(n=>n.value!=='unset')))throw Error('Bulk category reset failed');
const otherGroup = permissionGroups.nth(1);
await otherGroup.locator('summary').click();
const otherParent = otherGroup.locator('[data-parent-setting="yes"] .permission-choice');
await otherParent.selectOption(await otherParent.inputValue()==='allow'?'deny':'allow');
await permissionGroup.locator('textarea[name=reason]').fill('QA draft only');
await permissionGroup.locator('button[type=submit]').click();
if (!(await page.locator('#action-confirmation-message').innerText()).includes('perubahan lain')) throw Error('Other unsaved activity changes were not protected');
await page.locator('#action-confirmation [data-confirm-cancel]').click();
if (await permissionGroup.locator('button[type=submit]').isDisabled()) throw Error('Cancelled save left button disabled');
await permissionGroup.locator('button[type=submit]').click();
await page.locator('#action-confirmation [data-confirm-accept]').click();
await page.waitForFunction(() => document.querySelector('#action-confirmation')?.open && document.querySelector('#action-confirmation-message')?.textContent.includes('Simpan tetapan'));
await page.locator('#action-confirmation [data-confirm-cancel]').click();
if (await permissionGroup.locator('button[type=submit]').isDisabled()) throw Error('Cancelled action confirmation left button disabled');
await otherGroup.locator('summary').click();
await page.evaluate(() => scrollTo(0, 0));
await page.screenshot({ path: 'storage/app/ui-qa/permissions-desktop.png', fullPage: true });
await page.setViewportSize({ width: 390, height: 844 });
await page.evaluate(() => scrollTo(0, 0));
if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Mobile permission editor overflow');
await page.screenshot({ path: 'storage/app/ui-qa/permissions-mobile.png', fullPage: true });
await permissionGroup.locator('form').evaluate(form => {
    form.addEventListener('submit', event => {
        if (form.dataset.confirmed === 'yes') {
            event.preventDefault();
            window.confirmedPermissionSubmissions = (window.confirmedPermissionSubmissions || 0) + 1;
        }
    });
});
await permissionGroup.locator('button[type=submit]').click();
await page.locator('#action-confirmation [data-confirm-accept]').click();
await page.waitForFunction(() => document.querySelector('#action-confirmation')?.open && document.querySelector('#action-confirmation-message')?.textContent.includes('Simpan tetapan'));
await page.locator('#action-confirmation [data-confirm-accept]').click();
await page.waitForFunction(() => window.confirmedPermissionSubmissions === 1);
page.removeAllListeners('dialog');
page.on('dialog', dialog => dialog.accept());
await page.goto('http://127.0.0.1:4173/permissions-ptj.html');
const ptjGroup = page.locator('[data-permission-activity]').first();
await ptjGroup.locator('summary').click();
const ptjParent = ptjGroup.locator('[data-parent-setting="yes"] .permission-choice');
if(await ptjParent.inputValue()!=='inherit')throw Error('Inherited activity is not distinguished');
await ptjParent.selectOption('deny');
await ptjParent.selectOption('inherit');
if(await ptjParent.inputValue()!=='inherit')throw Error('Reset to category inheritance failed');
for(const width of [1440,390]){
    await page.setViewportSize({width,height:900});
    await page.goto('http://127.0.0.1:4173/permissions-ptj-with-places.html');
    const places=page.locator('details.scope-details').filter({hasText:'Tetapan Tempat Bertugas'});
    await places.locator('summary').click();
    await page.locator('#permission-place-search').fill('Sekolah Ujian B');
    if(await page.locator('[data-permission-place]:visible').count()!==1)throw Error('Workplace search did not find exact school');
    await page.locator('#permission-place-search').fill('not-a-place');
    if(!await page.locator('[data-permission-place-empty]').isVisible())throw Error('Workplace search empty state missing');
    await page.locator('#permission-place-search').fill('');
    if(await page.locator('[data-permission-place]:visible').count()!==2)throw Error('Workplace search reset failed');
    if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Workplace list overflow '+width);
}
// Optional workplace restrictions share the same native controls and never raise the PTJ ceiling.
for(const width of [1440,768,390,320]){
    await page.setViewportSize({width,height:900});
    await page.goto('http://127.0.0.1:4173/permissions-workplace.html');
    const group=page.locator('[data-permission-activity]').filter({hasText:'Pengurusan Pentadbiran Negeri'}).first();
    await group.locator(':scope > summary').click();
    const unavailable=group.locator('[data-parent-setting="no"][data-inheritance-ceiling="yes"]:not([data-inherited="yes"])').first();
    const countBefore=(await group.locator('.permission-preview').textContent()).split(' · ')[0];
    await unavailable.locator('.permission-choice').selectOption('allow');
    if((await group.locator('.permission-preview').textContent()).split(' · ')[0]!==countBefore)throw Error('Workplace allows blocked PTJ OS');
    if(!(await unavailable.locator('[data-permission-effective]').textContent()).includes('PTJ tidak membenarkan'))throw Error('Blocked PTJ status not displayed');
    await unavailable.locator('.permission-choice').selectOption('inherit');
    await group.locator('[data-permission-choice-all="allow"]').click();
    if(await unavailable.locator('.permission-choice').inputValue()!=='inherit')throw Error('Bulk workplace allow changed a PTJ-blocked OS');
    await group.locator('[data-permission-choice-all="inherit"]').click();
    if(await group.locator('[data-parent-setting="no"] .permission-choice').evaluateAll(nodes=>nodes.some(n=>n.value!=='inherit')))throw Error('Workplace inheritance reset failed');
    if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Workplace settings overflow '+width);
    if([1440,390].includes(width))await page.screenshot({path:'storage/app/ui-qa/permissions-workplace-'+width+'.png',fullPage:true});
}
for(const width of [1440,390,320]){
    await page.setViewportSize({width,height:900});
    await page.goto('http://127.0.0.1:4173/permissions-hierarchy.html');
    const groups=await page.locator('[data-permission-category]').evaluateAll(nodes=>nodes.map(node=>node.dataset.permissionCategory));
    if(groups.join(',')!=='jpnt,ppd,smk-ptj,ipg')throw Error('Permission hierarchy category order changed');
    const tree=page.locator('.permission-tree').filter({hasText:'Sektor Ujian A'}).first();
    await tree.locator('summary').click();
    if(!await tree.getByText('Sekolah Ujian B',{exact:true}).isVisible())throw Error('School is not nested under parent PPD');
    if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Permission hierarchy overflows '+width);
    if([1440,390].includes(width))await page.screenshot({path:'storage/app/ui-qa/permissions-hierarchy-'+width+'.png',fullPage:true});
}
await page.setViewportSize({width:390,height:844});
await page.goto('http://127.0.0.1:4173/permissions.html');
if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Mobile PTJ permission list overflow');
await page.screenshot({ path: 'storage/app/ui-qa/permissions-list-mobile.png', fullPage: true });

await page.goto('http://127.0.0.1:4173/cycles.html');
await page.setViewportSize({ width: 1440, height: 1000 });
const cycleDetails = page.locator('.cycle-record').first();
if (!(await cycleDetails.evaluate(el => el.open))) await cycleDetails.locator(':scope > summary').click();
if (!(await page.getByText('Bidaan Awal', { exact: true }).count())) throw Error('Cycle expansion missing phase record');
await page.evaluate(() => scrollTo(0, 0));
await page.screenshot({ path: 'storage/app/ui-qa/cycles-desktop.png', fullPage: true });
await page.setViewportSize({ width: 390, height: 844 });
if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Mobile cycle list overflow');
await page.screenshot({ path: 'storage/app/ui-qa/cycles-mobile.png', fullPage: true });
await page.goto('http://127.0.0.1:4173/phase-form.html');
await page.setViewportSize({ width: 1440, height: 1000 });
await page.locator('#phase-kind').selectOption('pindaan');
await page.locator('#phase-start').fill('2028-05-01');
await page.locator('#phase-end').fill('2028-05-31');
await page.locator('#phase-scope').selectOption('ptj');
const ptjPanel = page.locator('[data-scope-mode="ptj"]');
const renderedPtjs = (await ptjPanel.locator('label.check-label').allTextContents()).map(text=>text.trim());
const lastPpd = renderedPtjs.findLastIndex(text=>text.startsWith('PPD '));
const firstSmk = renderedPtjs.findIndex(text=>text.startsWith('SMK'));
const ipgIndex = renderedPtjs.findIndex(text=>text.startsWith('IPG '));
if (renderedPtjs[0] !== 'JPNT' || lastPpd < 1 || firstSmk <= lastPpd || ipgIndex <= firstSmk) throw Error('PTJ hierarchy order is not JPNT, PPD, SMK PTJ, IPG');
await page.locator('[data-filter-checklist]').fill('JPNT');
const jpntCheck = ptjPanel.locator('label.check-label').filter({hasText: /^\s*JPNT\s*$/}).locator('input[type=checkbox]');
const ipgCheck = ptjPanel.locator('label.check-label').filter({hasText: /^\s*IPG Kampus Dato/}).locator('input[type=checkbox]');
if (await ipgCheck.count() !== 1 || await ipgCheck.isVisible()) throw Error('PTJ search must hide the new nonmatching IPG entry');
await jpntCheck.check();
await page.locator('#phase-scope').selectOption('gabungan');
if (!(await jpntCheck.isDisabled())) throw Error('Inactive scope fields still submitted');
await page.locator('.add-pair').click();
const pairRows = page.locator('[data-pair-row]');
if (await pairRows.count() !== 2) throw Error('Pair entry not added');
const pairIds = await pairRows.locator('[id]').evaluateAll(nodes => nodes.map(node => node.id));
if (new Set(pairIds).size !== pairIds.length) throw Error('Pair control IDs repeated');
await pairRows.first().getByRole('combobox',{name:'PTJ',exact:true}).fill('JPNT');
await pairRows.first().getByRole('option',{name:'JPNT',exact:true}).click();
await pairRows.first().locator('select[name$="[aktiviti_kewangan_id]"]').selectOption({ index: 1 });
await pairRows.last().locator('.remove-pair').click();
if (!(await page.locator('#pair-count').textContent()).includes('1 kombinasi lengkap')) throw Error('Pair selection count incorrect');
await page.evaluate(() => scrollTo(0, 0));
await page.screenshot({ path: 'storage/app/ui-qa/phase-form-desktop.png', fullPage: true });
await page.setViewportSize({ width: 390, height: 844 });
await page.evaluate(() => scrollTo(0, 0));
if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Mobile phase form overflow');
await page.screenshot({ path: 'storage/app/ui-qa/phase-form-mobile.png', fullPage: true });

await page.setViewportSize({ width: 1440, height: 1000 });
for (const width of [1440, 390]) {
    await page.setViewportSize({width, height: 900});
    for (const fixture of ['os', 'ptj', 'workplace-references']) {
        await page.goto('http://127.0.0.1:4173/' + fixture + '.html');
        const alignment = await page.locator('#reference-results').evaluate((results, viewport) => {
            const heading = results.querySelector('.reference-action-heading');
            const firstAction = results.querySelector('.reference-action-cell :is(a, button)');
            const actionCell = firstAction?.closest('.reference-action-cell');
            if (!heading || !firstAction || !actionCell) return {error:'missing action heading or cell'};
            const bounds = actionCell.getBoundingClientRect();
            const anchor = bounds.left + parseFloat(getComputedStyle(actionCell).paddingLeft);
            if (viewport < 768 && Math.abs(firstAction.getBoundingClientRect().left - anchor) > 1) return {error:'mobile anchor'};
            if (viewport >= 768 && (firstAction.getBoundingClientRect().left < bounds.left || firstAction.getBoundingClientRect().right > bounds.right)) return {error:'action beyond cell'};
            const left = element => ['left', 'start'].includes(getComputedStyle(element).textAlign);
            const right = element => ['right', 'end'].includes(getComputedStyle(element).textAlign);
            const code = results.querySelector('td[data-label="Kod Objek"],td[data-label="Kod PTJ"]');
            if (code && !left(code)) return {error:'code alignment'};
            const count = results.querySelector('td.os-mapping-count');
            if (count && !right(count)) return {error:'count alignment'};
            if (viewport >= 768) {
                const countHeading = results.querySelector('th.os-mapping-count');
                if (getComputedStyle(heading).textAlign !== 'center' || getComputedStyle(actionCell).textAlign !== 'center' || (countHeading && !right(countHeading))) return {error:'heading, cell or count style'};
                const label = document.createRange();
                label.selectNodeContents(heading);
                const labelBounds=label.getBoundingClientRect(), headBounds=heading.getBoundingClientRect();
                if (Math.abs((labelBounds.left+labelBounds.right)/2 - (headBounds.left+headBounds.right)/2)>1) return {error:'heading center offset'};
                const group=actionCell.querySelector('.reference-lifecycle-actions,.os-row-actions');
                if (group && getComputedStyle(group).justifyContent!=='center') return {error:'action group alignment'};
            } else if (getComputedStyle(actionCell, '::before').display !== 'block') return {error:'mobile label'};
            return document.documentElement.scrollWidth <= innerWidth + 1 ? {} : {error:'document overflow'};
        }, width);
        if (alignment.error) throw Error('Reference column alignment differs at ' + width + ': ' + fixture + ' / ' + alignment.error);
        const filterLabels = {ptj: ['Kategori', 'Daerah'], 'workplace-references': ['Jenis', 'PTJ']};
        for (const label of filterLabels[fixture] ?? []) {
            const input = page.getByRole('combobox', {name: label, exact: true});
            if (!await input.isVisible() || await input.locator('option').count() < 2) {
                throw Error('Reference filter options missing at ' + width + ': ' + fixture + '/' + label);
            }
        }
        const actionName = fixture === 'os' ? /^Lihat Rujukan / : /^Pinda /;
        const rowAction = page.getByRole('link', {name: actionName}).first();
        if (!await rowAction.locator('svg').isVisible() || (await rowAction.innerText()).trim() !== '') {
            throw Error('Reference row action is not an accessible icon: ' + fixture);
        }
        await rowAction.focus();
        if (!await rowAction.locator('xpath=following-sibling::*').isVisible()) {
            throw Error('Reference row action tooltip is missing on keyboard focus: ' + fixture);
        }
    }
    await page.goto('http://127.0.0.1:4173/reference-lifecycle.html');
    const lifecycleMenu = page.getByRole('button', {name: 'Tindakan lain PPD Dungun', exact:true});
    await lifecycleMenu.focus();
    await page.keyboard.press('Enter');
    const activeMenu = page.getByRole('group', {name:'Tindakan lain PPD Dungun', exact:true});
    if (!await activeMenu.getByRole('link', {name:'Nyahaktifkan', exact:true}).isVisible() ||
        await activeMenu.getByRole('link', {name:/Padam|Aktifkan Semula/}).count()) {
        throw Error('Invalid organisational reference actions at ' + width);
    }
    await page.keyboard.press('Escape');
    if (await activeMenu.isVisible() || !await lifecycleMenu.evaluate(button=>button===document.activeElement) ||
        await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) {
        throw Error('Organisational reference menu focus or containment failed at ' + width);
    }
    await page.goto('http://127.0.0.1:4173/os-source-browser.html');
    const source = page.getByRole('region', {name: 'Kategori dan Kadar', exact: true});
    if (!(await source.getByRole('table').isVisible()) ||
        !(await page.getByRole('link', {name:'Kembali ke OS',exact:true}).isVisible()) ||
        !(await page.getByRole('link', {name:'Seterusnya',exact:true}).isVisible()) ||
        await page.getByRole('button', {name:/terbitkan/i}).count() ||
        await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) {
        throw Error('OS source viewer is inaccessible, writable or overflows at ' + width);
    }
    const sourceSearch = page.getByRole('searchbox', {name: 'Cari dalam sumber'});
    if (!(await sourceSearch.isVisible()) || !(await page.locator('.reference-search-control svg').isVisible())) {
        throw Error('Source search affordance is missing at ' + width);
    }
    await page.screenshot({path:'storage/app/ui-qa/os-source-browser-'+width+'.png', fullPage:true});
    for (const [section, label] of [['ptj', 'Nama PTJ'], ['aktiviti','Nama Aktiviti Kewangan'], ['tempat-bertugas','Nama Tempat Bertugas']]) {
        await page.goto('http://127.0.0.1:4173/org-edit-'+section+'.html');
        const name = page.getByRole('textbox', {name:label,exact:true});
        const reason = page.getByRole('textbox', {name:'Alasan pindaan',exact:true});
        if (!(await name.isEditable()) || !(await reason.isEditable()) ||
            !(await page.getByRole('button', {name:'Simpan Pindaan',exact:true}).isVisible()) ||
            await page.getByRole('textbox', {name:/Kod PTJ|^PTJ$|^Jenis$/}).count() ||
            await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) {
            throw Error('Organisational reference form lost safe edit controls at ' + width + ': ' + section);
        }
        const alignment = await page.locator('.reference-edit-form').evaluate(form => {
            const reasons = form.querySelector('#org-reason');
            const fields = [...form.querySelectorAll('.reference-edit-grid input:not([type=hidden])')];
            const labelGap = fields.every(input => {
                const label = input.labels[0].getBoundingClientRect();
                const box = input.getBoundingClientRect();
                return Math.abs(label.left - box.left) <= 1 && Math.abs(box.top - label.bottom - 8) <= 1;
            });
            const locksAligned = [...form.querySelectorAll('.reference-locked')].every(block => {
                const term = block.querySelector('dt').getBoundingClientRect();
                const value = block.querySelector('dd').getBoundingClientRect();
                return Math.abs(term.left - value.left) <= 1 && Math.abs(value.top - term.bottom - 8) <= 1;
            });
            const grid = form.querySelector('.reference-edit-grid').getBoundingClientRect();
            const reason = reasons.getBoundingClientRect();
            return labelGap && locksAligned && Math.abs(grid.left - reason.left) <= 1
                && Math.abs(grid.right - reason.right) <= 1;
        });
        if (!alignment) throw Error('Reference labels or reason lost their alignment at ' + width + ': ' + section);
        await page.screenshot({path:'storage/app/ui-qa/org-edit-'+section+'-'+width+'.png', fullPage:true});
    }
}
// Owner-requested JDS reference spacing, standard filters, grouped navigation and compact actions.
for (const width of [1440, 390]) {
    await page.setViewportSize({width, height:900});
    await page.goto('http://127.0.0.1:4173/structure-mapping-form.html');
    const gaps = await page.locator('.reference-locked').evaluate(dl => {
        const [term, value, nextTerm, nextValue] = [...dl.children].map(node => node.getBoundingClientRect());
        return [value.top-term.bottom, nextTerm.top-value.bottom, nextValue.top-nextTerm.bottom];
    });
    if (gaps.some((gap,i)=>Math.abs(gap-[8,24,8][i])>1)) throw Error('JDS locked reference spacing failed at '+width+': '+gaps);
    const impact = page.getByRole('button', {name:'Semak Impak', exact:true});
    const cancel = page.getByRole('link', {name:'Batal', exact:true});
    const action = await impact.evaluate(el=>{const b=el.getBoundingClientRect(),label=el.querySelector('.action-label').getBoundingClientRect();return {w:b.width,h:b.height,label:label.width,icon:el.querySelector('svg').innerHTML};});
    if(!await impact.locator('svg').isVisible() || !await cancel.locator('svg').isVisible() ||
       action.icon===await cancel.locator('svg').evaluate(el=>el.innerHTML) ||
       (width<768 ? (Math.abs(action.w-44)>1 || Math.abs(action.h-44)>1 || action.label>1) : action.label<20)) throw Error('Responsive semantic action failed at '+width);
    if(width===1440) {
        const groups=await page.locator('.sidebar .nav-section').evaluateAll(nodes=>nodes.map(n=>({name:n.getAttribute('aria-label'),border:getComputedStyle(n.querySelector('.nav-children')).borderInlineStartWidth})));
        if(groups.slice(0,4).map(g=>g.name).join(',')!=='Ruang Kerja,Analisis & Laporan,Pentadbiran,Rujukan' || groups.some(g=>g.border!=='1px')) throw Error('Sidebar grouping or separators missing');
        const icons=await page.locator('.sidebar .nav-link svg').evaluateAll(nodes=>nodes.map(n=>n.innerHTML));
        if(new Set(icons).size!==icons.length) throw Error('Sidebar route icons are not distinct');
    }
    await page.screenshot({path:'storage/app/ui-qa/structure-mapping-form-'+width+'.png',fullPage:true});
    await page.goto('http://127.0.0.1:4173/reference-rate-form.html');
    const rateGaps=await page.locator('.proposal-facts').evaluate(dl=>{
        const value=dl.lastElementChild.querySelector('dd').getBoundingClientRect(), first=dl.nextElementSibling.querySelector('label').getBoundingClientRect();
        return [value.top-dl.lastElementChild.querySelector('dt').getBoundingClientRect().bottom, first.top-dl.getBoundingClientRect().bottom];
    });
    if(rateGaps.some((gap,i)=>Math.abs(gap-[8,24][i])>1)) throw Error('JDS rate facts/form spacing failed at '+width+': '+rateGaps);
    await page.screenshot({path:'storage/app/ui-qa/reference-rate-form-'+width+'.png',fullPage:true});
    for (const fixture of ['ptj','workplace-references','reference-rate-list']) {
        await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
        const filters=await page.locator('.review-filter-toolbar label').evaluateAll(labels=>labels.map(label=>{
            const control=label.querySelector('input,select'), box=control.getBoundingClientRect();
            return {width:box.width,full:label.getBoundingClientRect().width,height:box.height,root:parseFloat(getComputedStyle(document.documentElement).fontSize)};
        }));
        if(!filters.length || filters.some(f=>Math.abs(f.width-(width>=768?16*f.root:f.full))>1 || f.height<(width>=768?40:44))) throw Error('Standard filter widths failed: '+fixture+' at '+width+' '+JSON.stringify(filters));
    }
    await page.goto('http://127.0.0.1:4173/bid-context.html');
    const picker=page.locator('.ptj-picker-toggle').first();
    const style=await picker.evaluate(el=>{const b=el.getBoundingClientRect(),s=getComputedStyle(el);return [s.borderTopWidth,s.backgroundColor,b.width,b.height];});
    if(style[0]!=='0px'||style[1]!=='rgba(0, 0, 0, 0)'||style[2]<(width<768?44:40)||style[3]<(width<768?44:40)) throw Error('PTJ picker trigger not borderless/transparent or too small: '+style);
}
await page.setViewportSize({width:1440,height:1000});
for (const name of ['bid-context','bid-list','bid-os','bid-empty','bid-no-results','bid-os-empty','bid-activation','bid-validation']) {
    await page.goto('http://127.0.0.1:4173/' + name + '.html');
    if (await page.locator('body').evaluate(el => el.classList.contains('sidebar-collapsed'))) await page.locator('#sidebar-toggle').click();
    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error(name + ' desktop overflow');
    await page.screenshot({ path: 'storage/app/ui-qa/' + name + '-desktop.png', fullPage: true });
    if (name === 'bid-context') {
        await page.locator('#bid-cycle').selectOption('');
        await page.getByRole('combobox',{name:'PTJ',exact:false}).fill('JPNT');
        await page.getByRole('option',{name:'JPNT',exact:true}).click();
        if (!(await page.locator('#bid-ptj option').evaluateAll(nodes => nodes.some(n => n.textContent === 'JPNT' && !n.hidden)))) throw Error('Scoped PTJ search failed');
    }
    if (name === 'bid-activation') {
        const reason = page.locator('#activation-reason');
        if (!(await reason.getAttribute('required') !== null)) throw Error('Override reason is not required');
        if (await reason.isVisible()) throw Error('Override should start collapsed');
        await reason.evaluate(field => field.reportValidity());
        if (!await reason.isVisible()) throw Error('Required override did not expand');
        await reason.fill('Pintasan pentadbiran yang diluluskan.');
        if (!(await reason.inputValue()).includes('Pintasan')) throw Error('Reason entry failed');
    }
    if (name === 'bid-validation' && !(await page.locator('#activation-reason[aria-invalid="true"]').count())) throw Error('Reason validation not exposed');
    for (const empty of await page.locator('.empty-state').all()) {
        const insets = await empty.evaluate(el => { const s = getComputedStyle(el); return [s.paddingLeft,s.paddingRight,s.paddingTop,s.paddingBottom].map(parseFloat); });
        if (insets.some(n => n < 16)) throw Error(name + ' empty-state padding too small');
    }
    await page.setViewportSize({ width: 390, height: 844 });
    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error(name + ' mobile overflow');
    await page.screenshot({ path: 'storage/app/ui-qa/' + name + '-mobile.png', fullPage: true });
    await page.setViewportSize({ width: 1440, height: 1000 });
}


// ABM-BTN-01: actual server-rendered role/cycle fixtures, not synthetic template markup.
for (const width of [1440, 390, 320]) {
    await page.setViewportSize({width, height: 900});
    const dimensions = [];
    for (const name of ['btn-01-preparer-2028', 'btn-01-admin-2028', 'btn-01-admin-2029']) {
        await page.goto('http://127.0.0.1:4173/' + name + '.html');
        const action = page.locator('.bid-card-actions > .button').first();
        const size = await action.evaluate(el => {
            const box = el.getBoundingClientRect(), card = el.closest('.bid-card').getBoundingClientRect();
            const style = getComputedStyle(el);
            return {width:box.width,height:box.height,x:box.left-card.left,y:box.top-card.top,bg:style.backgroundColor,radius:style.borderRadius,border:style.borderTopWidth,icons:el.querySelectorAll('svg').length,compact:box.width < card.width};
        });
        if (size.icons !== 1 || !size.compact || size.bg !== 'rgb(226, 238, 229)' || size.radius !== '4px' || size.border !== '1px') throw Error('Incorrect Aktifkan Bidaan at '+name);
        dimensions.push(size);
    }
    if (JSON.stringify(dimensions[0]) !== JSON.stringify(dimensions[1]) || JSON.stringify(dimensions[1]) !== JSON.stringify(dimensions[2])) throw Error('Bidaan activation card differs across role or cycle at '+width);
    await page.goto('http://127.0.0.1:4173/btn-01-bid-active.html');
    const open = page.locator('.bid-card-actions > a.button.primary').first();
    const off = page.locator('.bid-card-actions > a.button.caution').first();
    const measured = await Promise.all([open,off].map(node=>node.evaluate(el=>{const s=getComputedStyle(el),b=el.getBoundingClientRect();return {background:s.backgroundColor,width:b.width,y:b.y,right:b.right,left:b.left};})));
    if (measured[0].background !== 'rgb(228, 237, 246)' || measured[1].background !== 'rgb(241, 213, 210)' || (width===1440 && (Math.abs(measured[0].y-measured[1].y)>1 || measured[1].left<measured[0].right))) throw Error('Enabled bid action row not aligned/semantic');
    await page.goto('http://127.0.0.1:4173/btn-01-bid-blocked.html');
    if (!await page.getByRole('button',{name:'Nyahaktifkan Bidaan'}).isDisabled() || !await page.getByText('Nyahaktifkan semua Anggaran (OS) terlebih dahulu.').isVisible()) throw Error('Blocked bid action not explained');
    if (await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)) throw Error('ABM-BTN-01 mobile overflow');
    if(width===1440){const sidebar=page.locator('#sidebar-toggle');if(await sidebar.evaluate(el=>getComputedStyle(el).borderTopWidth)!=='0px')throw Error('Sidebar collapse must remain borderless');}
    await page.goto('http://127.0.0.1:4173/program-list-delete.html');
    const launcher = page.locator('a.button.danger').first();
    if (await launcher.evaluate(el=>getComputedStyle(el).backgroundColor) !== 'rgb(251, 237, 237)') throw Error('Routine Padam launcher is not pale red');
    await page.goto('http://127.0.0.1:4173/program-delete.html');
    const finalConfirm = page.locator('button.button.danger[data-destructive-confirm]');
    if (await finalConfirm.evaluate(el=>getComputedStyle(el).backgroundColor) !== 'rgb(120, 37, 31)') throw Error('Final destructive confirmation is not deep red');
}
await page.setViewportSize({width:1440,height:1000});

for (const name of ['estimate-empty','estimate-populated','estimate-workplace','estimate-readonly','estimate-closed','estimate-validation']) {
    await page.goto('http://127.0.0.1:4173/' + name + '.html');
    if (await page.locator('body').evaluate(el => el.classList.contains('sidebar-collapsed'))) await page.locator('#sidebar-toggle').click();
    if (!(await page.locator('.sidebar a[aria-label="Bida Peruntukan"][aria-current="location"]').count())) throw Error('Anggaran lost parent navigation context');
    if (!(await page.getByRole('navigation', { name: 'Navigasi OS' }).count())) throw Error('OS navigation missing');
    if (!(await page.locator('#estimate-os').inputValue())) throw Error('Current OS not selected');
    if (await page.locator('textarea[name=data_sumber],input[name=data_sumber]').count()) throw Error('Opaque source editor exposed');
    if (name === 'estimate-validation' && !(await page.getByRole('alert').count())) throw Error('OS validation summary missing');
    for (const width of [1440,390]) {
        await page.setViewportSize({ width, height: width === 1440 ? 1000 : 844 });
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error(name + ' overflow at ' + width);
        for (const empty of await page.locator('.empty-state').all()) {
            const insets = await empty.evaluate(el => { const s = getComputedStyle(el); return [s.paddingLeft,s.paddingRight,s.paddingTop,s.paddingBottom].map(parseFloat); });
            if (insets.some(n => n < 16)) throw Error(name + ' empty-state padding too small');
        }
        if (width === 390 && name === 'estimate-populated') {
            if (await page.locator('.estimate-sources tr').first().evaluate(el => getComputedStyle(el).display) !== 'block') throw Error('Butiran records not adapted to mobile');
        }
        await page.screenshot({ path: 'storage/app/ui-qa/' + name + '-' + (width === 1440 ? 'desktop' : 'mobile') + '.png', fullPage: true });
    }
    await page.setViewportSize({ width:1440,height:1000 });
}


for (const name of ['history-empty','history-populated','history-duplicated','history-workplace','history-page','history-readonly','history-validation']) {
    await page.goto('http://127.0.0.1:4173/' + name + '.html');
    if (await page.locator('body').evaluate(el => el.classList.contains('sidebar-collapsed'))) await page.locator('#sidebar-toggle').click();
    const history = page.locator('#estimate-history');
    if (await page.content().then(html => html.includes('INTERNAL_REASON_NOT_FOR_DISPLAY') || html.includes('RAW_SNAPSHOT_SECRET'))) throw Error('Raw audit information exposed');
    for (const width of [1440,390]) {
        await page.setViewportSize({ width, height: width === 1440 ? 1000 : 844 });
        if (name === 'history-empty' || name === 'history-populated') {
            await history.evaluate(el => { el.open = false; });
            await page.screenshot({ path: 'storage/app/ui-qa/' + name + '-collapsed-' + width + '.png', fullPage:true });
        }
        if (!(await history.evaluate(el => el.open))) {
            await history.locator(':scope > summary').focus();
            await page.keyboard.press('Enter');
        }
        if (!(await history.evaluate(el => el.open))) throw Error('History keyboard expansion failed');
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error(name + ' overflow at ' + width);
        for (const empty of await history.locator('.empty-state').all()) {
            const padding = await empty.evaluate(el => { const s=getComputedStyle(el);return [s.paddingLeft,s.paddingRight,s.paddingTop,s.paddingBottom].map(parseFloat); });
            if (padding.some(n => n < 16)) throw Error('Audit empty state padding too small');
        }
        if (width === 390 && name === 'history-populated' && await history.locator('tbody tr').first().evaluate(el => getComputedStyle(el).display) !== 'block') throw Error('Audit records did not become mobile cards');
        await page.screenshot({ path: 'storage/app/ui-qa/' + name + '-expanded-' + width + '.png', fullPage:true });
    }
}

{
// Batch 021: real Blade fixtures; HTTP persistence/authorisation is verified by PHPUnit.
page.removeAllListeners('dialog');
page.on('dialog', dialog => dialog.accept());
for (const name of ['program-package','program-empty','program-create','program-list','program-list-budget','program-list-filtered-empty','program-edit','program-validation','program-conflict','program-linked-os-blocked','program-readonly','program-override','program-restricted','program-professional-invitees']) {
    for (const width of [1440,390]) {
        await page.setViewportSize({width,height:1000});
        await page.goto('http://127.0.0.1:4173/'+name+'.html');
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error(name+' overflow at '+width);
        for (const empty of await page.locator('.empty-state').all()) {
            if (await empty.evaluate(el => ['paddingLeft','paddingRight','paddingTop','paddingBottom'].some(k=>parseFloat(getComputedStyle(el)[k])<16))) throw Error('Programme empty state padding');
        }
        if (name==='program-restricted') {
            const panel = page.locator('[data-os-override]');
            const option = page.locator('[data-restricted-os]').first();
            const reason = panel.locator('textarea');
            if (await panel.isVisible() || await reason.isEnabled()) throw Error('Unexpected programme exception');
            await option.check();
            if (!await panel.isVisible() || await reason.isVisible()) throw Error('Expected collapsed exception');
            await panel.locator('summary').click();
            await reason.fill('Ujian');
            await option.uncheck();
            if (await panel.isVisible() || await reason.isEnabled() || await reason.inputValue()) throw Error('Stale override');
        }
        if (name==='program-linked-os-blocked' && !(await page.locator('[data-program-errors]').textContent()).includes('Padam Butiran Anggaran berkaitan sebelum mengeluarkan OS.')) throw Error('Linked OS conflict feedback missing');
        if (name==='program-readonly' && await page.getByRole('button',{name:'Simpan Draf'}).count()) throw Error('Read-only programme has save action');
        if (name==='program-validation' && !(await page.locator('[aria-invalid=true]').count())) throw Error('Programme field error not associated');
        if (name==='program-list-budget') {
            const headings = await page.locator('.program-list th').allTextContents();
            if (headings.join('|')!=='Program/ Aktiviti|Sektor|Tarikh|OS Terlibat|Anggaran Kos (RM)|Tindakan') throw Error('Programme list headings');
            if (await page.getByRole('form',{name:'Tapis Program/ Aktiviti'}).locator('select').count()!==4 ||
                await page.locator('.programme-os-pills a.status-pill[href*="program="]').count()!==2 ||
                !(await page.locator('[data-label="Anggaran Kos (RM)"]').textContent()).includes('690.00')) throw Error('Programme filters, pills or exact cost');
        }
        if (name==='program-list-filtered-empty' && !(await page.getByText('Tiada Program/ Aktiviti sepadan dengan penapis.', {exact:true}).count())) throw Error('Programme filtered empty state');
        if (name==='program-professional-invitees') {
            if (!(await page.locator('[data-service-headcount=Penceramah]').textContent()).includes('2 orang') ||
                !(await page.locator('[data-service-headcount=Fasilitator]').textContent()).includes('1 orang')) {
                throw Error('Section E professional service headcounts');
            }
            if (await page.locator('input[value="Bayaran Penceramah"], input[value="Bayaran Fasilitator"]').evaluateAll(choices=>choices.some(choice=>choice.checked))) {
                throw Error('A Section D role selected a payment automatically');
            }
        }
        await page.screenshot({path:'storage/app/ui-qa/'+name+'-'+width+'.png',fullPage:true});
    }
}
await page.setViewportSize({width:1440,height:1000});
await page.goto('http://127.0.0.1:4173/program-list-budget.html');
{
    const filter = page.locator('[data-live-filter="programme-results"]');
    const type = filter.locator('[name=jenis]');
    const endpoint = new URL(await filter.getAttribute('action')).pathname;
    const isFilterRequest = url => url.pathname === endpoint && url.searchParams.has('jenis');
    await page.route(isFilterRequest, route => route.fulfill({
        contentType:'text/html',
        path:new URL(route.request().url()).searchParams.get('jenis')==='Sukan'
            ? 'storage/app/ui-qa/program-list-filtered-empty.html'
            : 'storage/app/ui-qa/program-list-budget.html',
    }));
    const started = await page.evaluate(() => performance.timeOrigin);
    if (await filter.getByRole('button',{name:'Tapis',exact:true}).count()) throw Error('Manual programme filter shown with JavaScript');
    await type.focus();
    await type.selectOption('Sukan');
    await page.getByText('Tiada Program/ Aktiviti sepadan dengan penapis.',{exact:true}).waitFor();
    if (!await type.evaluate(select => select === document.activeElement) || new URL(page.url()).searchParams.get('jenis')!=='Sukan') {
        throw Error('Instant programme filter lost focus or URL');
    }
    await type.selectOption('Umum');
    await page.locator('#programme-results .program-list').waitFor();
    if (await page.evaluate(() => performance.timeOrigin)!==started || !await filter.getByRole('link',{name:'Set Semula'}).isVisible()) {
        throw Error('Programme filter reloaded the page or hid reset');
    }
    await page.unroute(isFilterRequest);
}
for (const width of [320, 390, 1440]) {
    await page.setViewportSize({width, height: 844});
    await page.goto('http://127.0.0.1:4173/program-travel-budget.html');
    const budget = page.locator('#program-budget');
    const row = budget.locator('.program-os-row').filter({hasText:'Perjalanan Sara Hidup (Umum)'});
    const open = row.getByRole('link', {name:'Buka OS21000 Perjalanan Sara Hidup (Umum)'});
    await open.waitFor();
    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Programme budget page overflows');
    if (width < 768) {
        const save = page.getByRole('button', {name:'Simpan Draf', exact:true});
        await page.locator('#program-objectives').evaluate(section => section.scrollIntoView());
        const earlySave = await save.boundingBox();
        if (earlySave.y < 0 || earlySave.y + earlySave.height > 844) throw Error('Programme save leaves earlier sections');
        await budget.evaluate(section => section.scrollIntoView());
        const rowBounds = await row.boundingBox();
        const labelBounds = await row.locator('.program-os-name').boundingBox();
        const saveBounds = await save.boundingBox();
        if (labelBounds.width < rowBounds.width * 0.65) throw Error('Programme mobile labels are compressed');
        if (saveBounds.height < 44 || saveBounds.y + saveBounds.height > 844) throw Error('Programme mobile save is out of reach');
        await open.focus();
        const actionBounds = await open.boundingBox();
        const dockBounds = await page.locator('.program-save-dock').boundingBox();
        if (actionBounds.height < 44 || actionBounds.y + actionBounds.height > dockBounds.y) throw Error('Programme mobile action is too small or covered by save');
    } else if (await row.evaluate(item => getComputedStyle(item).display) !== 'table-row') {
        throw Error('Programme desktop budget lost its table layout');
    }
    await budget.evaluate(section => section.scrollIntoView());
    await page.screenshot({path: `storage/app/ui-qa/program-travel-budget-${width}.png`});
}
await page.setViewportSize({width:1440,height:1000});
await page.goto('http://127.0.0.1:4173/program-edit.html');
const form = page.locator('[data-program-form]');
const ts=page.locator('#program-teras'), strategy=page.locator('#program-strategy'), initiative=page.locator('#program-initiative');
const anotherTs=await ts.locator('option').evaluateAll(options=>options.find(o=>o.value&&!o.selected).value);
await ts.selectOption(anotherTs);
if (await strategy.inputValue() || await initiative.inputValue()) throw Error('Objectives did not clear');
if (!(await initiative.isDisabled())) throw Error('Child objective enabled without parent');
const strategyId=await strategy.locator('option').evaluateAll(options=>options.find(o=>o.value&&!o.disabled).value);
await strategy.selectOption(strategyId);
if (await initiative.isDisabled()) throw Error('Prakarsa not enabled');
const initiativeId=await initiative.locator('option').evaluateAll(options=>options.find(o=>o.value&&!o.disabled).value);
await initiative.selectOption(initiativeId);
const mode=page.locator('[data-os-component="pakej"]');
await mode.check();
await page.getByLabel('Penginapan',{exact:true}).check();
if (!(await page.locator('[data-program-package]').isVisible())) throw Error('Package not revealed');
await mode.uncheck();
if (await page.getByLabel('Penginapan',{exact:true}).isChecked()) throw Error('Package not explicitly cleared');
if (await page.locator('[data-program-package]').isVisible()) throw Error('Package not hidden');
const group=page.locator('[data-person-group="peserta"]');
const originalCount=await group.locator('[data-person-row]').count();
await group.locator('[data-add-person]').click();
let row=group.locator('[data-person-row]').last();
await row.locator('[data-person-category]').selectOption('Lain-lain');
if (!(await row.locator('[data-person-class]').isDisabled())) throw Error('Lain-lain classification still submitted');
await row.locator('[data-person-note]').fill('Wakil komuniti');
await row.locator('[data-person-count]').fill('9007199254740993');
if ((await group.locator('[data-person-total]').textContent())!=='9007199254741020') throw Error('Headcount lost integer precision');
await row.locator('[data-person-category]').selectOption('Murid Rendah');
if (await row.locator('[data-person-class]').getAttribute('max')!=='6') throw Error('Murid class range incorrect');
await row.locator('[data-person-class]').fill('2');
await row.locator('[data-person-count]').fill('3');
await group.locator('[data-person-row]').first().locator('[data-remove-person]').click();
const indexes=await group.locator('[data-person-row] [data-person-count]').evaluateAll(inputs=>inputs.map(i=>i.name));
if (indexes.some((name,i)=>name!==`maklumat[peserta][${i}][bilangan]`)) throw Error('Removed programme rows left sparse indexes');
if (await group.locator('[data-person-row]').count()!==originalCount) throw Error('Programme row count mismatch');
const ids=await form.locator('[id]').evaluateAll(nodes=>nodes.map(n=>n.id));
if (new Set(ids).size!==ids.length) throw Error('Programme form duplicate IDs');
if (!(await page.locator('[data-program-save-status]').textContent()).includes('belum disimpan')) throw Error('Unsaved programme status absent');
await page.locator('#program-tarikh_mula').fill('2026-11-14');
if (await page.locator('#program-tarikh_mula').evaluate(el=>el.checkValidity())) throw Error('Date outside Kitaran accepted in browser');
await page.locator('#program-tarikh_mula').fill('2028-02-01');
await page.setViewportSize({width:390,height:844});
if (await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth)) throw Error('Dynamic programme form mobile overflow');
await page.screenshot({path:'storage/app/ui-qa/program-dynamic-390.png',fullPage:true});

}

{
// Batch 022: shared layouts, compact sign-in and independently scrolling navigation.
page.removeAllListeners('dialog');
page.on('dialog', dialog => dialog.accept());
for (const name of ['login-ready','login','login-error','login-status']) {
    for (const [width,height] of [[1366,768],[1280,720],[390,844],[320,568]]) {
        await page.setViewportSize({width,height});
        await page.goto('http://127.0.0.1:4173/'+name+'.html');
        if (await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth)) throw Error(name+' login horizontal overflow');
        if (width>=1280 && await page.evaluate(()=>document.documentElement.scrollHeight>innerHeight)) throw Error(name+' login does not fit a standard laptop display');
        await page.getByRole('heading', {name:'Log masuk', exact:true}).waitFor();
        await page.getByText('Kali pertama?', {exact:true}).waitFor();
        if (!await page.locator('.login-identity .brand-logo').evaluate(el => el.complete && el.naturalWidth > 0)) throw Error('Login Jata Negara image missing');
        const mark = await page.locator('.google-sign-in').evaluate(el => {
            const style = getComputedStyle(el, '::before');
            return [style.width, style.height, style.backgroundImage.includes('google-mark.svg'), style.backgroundColor];
        });
        if (mark[0] !== '20px' || mark[1] !== '20px' || !mark[2] || mark[3] !== 'rgba(0, 0, 0, 0)') throw Error('Transparent Google sign-in mark is missing');
        if (name === 'login-ready') {
            await page.getByRole('link', {name:'Log masuk dengan Google'}).waitFor();
        }
        if (name === 'login' && !await page.getByRole('button', {name:'Log masuk dengan Google'}).isDisabled()) {
            throw Error('Unavailable Google sign-in must be disabled');
        }
        if (name === 'login-error') await page.getByRole('alert').waitFor();
        if (name === 'login-status') await page.getByRole('status').waitFor();
        const panel=page.locator('.login-panel');
        const minimumInset = width < 360 ? 16 : 24;
        if (await panel.evaluate(el=>parseFloat(getComputedStyle(el).paddingLeft)) < minimumInset) throw Error('Login insets crowded');
        const footer = page.locator('.login-footer');
        if (await footer.evaluate(el => getComputedStyle(el).textAlign) !== 'center') throw Error('Login footer must be centred');
        if (await footer.locator('.abm-footer-credit > span').count() !== 3) throw Error('Login footer must have three credit lines');
        if (!(await footer.innerText()).includes('© 2026 Jabatan Pendidikan Negeri Terengganu') ||
            !(await footer.innerText()).includes('Pembangunan & pengurusan sistem oleh') ||
            !(await footer.innerText()).includes('Unit Kewangan, Sektor Pengurusan')) throw Error('Login footer credit missing');
        if (await footer.evaluate(el => el.scrollWidth > el.clientWidth)) throw Error('Login footer content overflows');
        await page.screenshot({path:'storage/app/ui-qa/refined-'+name+'-'+width+'.png',fullPage:true});
    }
}
await page.setViewportSize({width:1366,height:480});
await page.goto('http://127.0.0.1:4173/ptj.html');
if (await page.locator('body').evaluate(el=>el.classList.contains('sidebar-collapsed'))) await page.locator('#sidebar-toggle').click();
const nav=page.locator('.sidebar>nav');
for(const collapsed of [false,true]) {
    if ((await page.locator('body').evaluate(el=>el.classList.contains('sidebar-collapsed')))!==collapsed) await page.locator('#sidebar-toggle').click();
    await nav.evaluate(el=>el.scrollTop=0);
    if (!(await nav.evaluate(el=>el.scrollHeight>el.clientHeight))) throw Error('Short sidebar test has no overflow');
    await nav.hover(); await page.mouse.wheel(0,600);
    await page.waitForFunction(()=>document.querySelector('.sidebar>nav').scrollTop>0);
    await nav.evaluate(el=>el.scrollTop=0); await nav.focus(); await page.keyboard.press('End');
    await page.waitForFunction(()=>document.querySelector('.sidebar>nav').scrollTop>0);
    const toggle=await page.locator('#sidebar-toggle').boundingBox();
    if (!toggle || toggle.y+toggle.height>480) throw Error('Sidebar toggle clipped');
    await page.screenshot({path:'storage/app/ui-qa/sidebar-short-'+(collapsed?'collapsed':'expanded')+'.png',fullPage:true});
}
await page.reload();
if (!(await page.locator('body').evaluate(el=>el.classList.contains('sidebar-collapsed')))) throw Error('Refinement lost collapse preference');
await page.setViewportSize({width:390,height:420});
await page.locator('#mobile-open').click();
const drawer=page.locator('#mobile-navigation');
const mobileNav=drawer.locator('nav');
if (await drawer.evaluate(el=>el.getBoundingClientRect().height)>420) throw Error('Drawer exceeds short viewport');
await mobileNav.focus(); await page.keyboard.press('End');
await page.waitForFunction(()=>document.querySelector('#mobile-navigation>nav').scrollTop>0);
await page.screenshot({path:'storage/app/ui-qa/sidebar-mobile-short.png',fullPage:true});
await page.keyboard.press('Escape');
if (await drawer.evaluate(el=>el.open)) throw Error('Mobile drawer did not close');
for (const name of ['cycles-empty','users-empty']) {
    for (const width of [1366,390]) {
        await page.setViewportSize({width,height:768});
        await page.goto('http://127.0.0.1:4173/'+name+'.html');
        const cell=page.locator('td.table-empty');
        if (!(await cell.count())) throw Error(name+' empty cell missing');
        if (await cell.evaluate(el=>['paddingLeft','paddingRight','paddingTop','paddingBottom'].some(k=>parseFloat(getComputedStyle(el)[k])<16))) throw Error(name+' empty-state padding regressed');
        if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth)) throw Error(name+' overflow');
        await page.screenshot({path:'storage/app/ui-qa/refined-'+name+'-'+width+'.png',fullPage:true});
    }
}
await page.goto('http://127.0.0.1:4173/program-readonly.html');
if (!(await page.locator('.sidebar a[aria-label="Bida Peruntukan"][aria-current="location"]').count())) throw Error('Programme active parent missing');
if (await page.locator('[data-remove-person]:visible').count()) throw Error('Read-only programme displays row removal controls');
if (await page.locator('[data-person-count]').first().evaluate(el=>getComputedStyle(el).backgroundColor)!=='rgb(243, 245, 247)') throw Error('Read-only numerical input styling inconsistent');
await page.goto('http://127.0.0.1:4173/program-edit.html');
if (await page.locator('.program-form').evaluate(el=>getComputedStyle(el).maxWidth)!=='1120px') throw Error('Programme form width constraint invalid');
await page.locator('[data-program-form]').evaluate(el=>el.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));
if (!(await page.locator('button[aria-busy=true]:disabled').count())) throw Error('Saving state not disabled/announced');
for (const width of [1366,390]) {
    await page.setViewportSize({width,height:768});
    await page.screenshot({path:'storage/app/ui-qa/refined-saving-'+width+'.png',fullPage:true});
}
}

{
// Shared spreadsheet source editor. Real saves/permissions are exercised through HTTP in PostgreSQL tests.
page.removeAllListeners('dialog');page.on('dialog',dialog=>dialog.accept());
for(const name of ['grid-empty','grid-populated','grid-legacy','grid-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+name+'.html');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error(name+' outer overflow');
  if(width===390&&!(await page.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollWidth>el.clientWidth)))throw Error('Mobile spreadsheet lost tabular horizontal scrolling');
  if(name==='grid-readonly'&&await page.getByRole('button',{name:'Simpan Draf',exact:true}).count())throw Error('Read-only grid exposes save');
  if(name==='grid-legacy'&&await page.content().then(s=>s.includes('SECRET_LEGACY')))throw Error('Opaque source exposed');
  await page.screenshot({path:'storage/app/ui-qa/'+name+'-'+width+'.png',fullPage:true});
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/grid-empty.html');
const grid=page.locator('[data-anggaran-grid]');
await page.locator('[data-grid-add-count]').fill('5');await page.locator('[data-grid-add]').click();
if(await page.locator('[data-grid-body] tr').count()!==5)throw Error('Bulk rows not added');
const first=page.locator('[data-grid-body] tr').first();
await first.locator('[data-field=kategori1]').selectOption('Gula-gula');await first.locator('[data-field=bil_unit]').fill('2.625');
if(await first.locator('[data-output=unit]').textContent()!=='Balang/ Paket')throw Error('Reference compound unit split');
if(await first.locator('[data-output=preview]').getAttribute('data-exact')!=='39.375')throw Error('Preview was rounded or lost precision');
await first.locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();
if(await page.locator('[data-grid-body] tr').count()!==6)throw Error('Local row duplication failed');
if(await page.locator('[data-grid-body] tr').last().locator('[data-field=bil_unit]').inputValue()!=='2.625')throw Error('Copy dropped current inputs');
const place=await grid.evaluate(el=>JSON.parse(el.dataset.places)[0].nama);
await first.locator('[data-field=tempat_bertugas_id]').evaluate((el,text)=>{
 const transfer=new DataTransfer();transfer.setData('text/plain',text);el.dispatchEvent(new ClipboardEvent('paste',{clipboardData:transfer,bubbles:true,cancelable:true}));
},place+'\tAir Minuman\t9007199254740993\n'+place+'\tBiskut\t3');
if(await page.locator('[data-grid-body] tr').first().locator('[data-output=preview]').getAttribute('data-exact')!=='135107988821114895')throw Error('Clipboard quantity precision lost');
const second=page.locator('[data-grid-body] tr').nth(1);await second.locator('[data-field=kategori1]').focus();await page.keyboard.press('Tab');
if(!(await second.locator('[data-field=bil_unit]').evaluate(el=>document.activeElement===el)))throw Error('Tab between inline inputs failed');
let lastPayload;
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{lastPayload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.bil_unit':['Semak Bil. Unit.']}})});});
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForSelector('[aria-invalid=true]');
if(lastPayload.rekod.some(r=>'kadar'in r||'unit'in r||'data_sumber'in r))throw Error('Client submits derived/opaque fields');
if(lastPayload.rekod[0].bil_unit!=='9007199254740993')throw Error('Save payload decimal coerced');
if(await page.locator('[data-grid-body] tr').first().locator('[data-field=bil_unit]').inputValue()!=='9007199254740993')throw Error('Validation lost user inputs');
await page.screenshot({path:'storage/app/ui-qa/grid-validation-1440.png',fullPage:true});
await page.setViewportSize({width:390,height:844});await page.screenshot({path:'storage/app/ui-qa/grid-validation-390.png',fullPage:true});
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.fulfill({status:409,contentType:'application/json',body:'{}'}));
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));
await page.screenshot({path:'storage/app/ui-qa/grid-conflict-390.png',fullPage:true});
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.abort());
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Sambungan gagal'));
if(await page.getByRole('button',{name:'Simpan Draf',exact:true}).isDisabled())throw Error('Failed save cannot retry');
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
await page.goto('http://127.0.0.1:4173/grid-populated.html');
const persisted=page.locator('[data-grid-body] tr').first();await persisted.locator('[data-row-select]').check();await page.locator('[data-grid-remove]').click();
if(!(await page.locator('[data-grid-undo]').isVisible()))throw Error('Persisted delete cannot be undone');
await page.locator('[data-grid-undo]').click();
if(await page.locator('[data-grid-body] tr').count()!==2)throw Error('Undo deletion lost rows');
const ids=await page.locator('[data-grid-body] [id]').evaluateAll(nodes=>nodes.map(n=>n.id));if(new Set(ids).size!==ids.length)throw Error('Grid control ID collision');
await page.locator('[data-grid-body] tr').first().locator('[data-row-select]').check();await page.locator('[data-grid-remove]').click();
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{lastPayload=route.request().postDataJSON();await route.fulfill({status:409,contentType:'application/json',body:'{}'});});
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));
if(lastPayload.padam.length!==1||!lastPayload.padam[0].butiran_id)throw Error('Deletion lacks stable identity/revision');
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
}


{
// SBK reuses the same grid controls; HTTP tests cover real persistence and activity boundaries.
for(const name of ['sbk-empty','sbk-populated','sbk-menengah','sbk-partial','sbk-legacy','sbk-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+name+'.html');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error(name+' outer overflow');
  if(width===390&&!(await page.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollWidth>el.clientWidth)))throw Error('SBK mobile table containment failed');
  if(name==='sbk-readonly'){
    const rateIndex=await page.getByRole('columnheader',{name:'Kadar Bulanan (RM)',exact:true}).evaluate(el=>el.cellIndex);
    const rateCell=page.locator('[data-grid-body] tr').first().locator('td').nth(rateIndex);
    if(!(await rateCell.evaluate(el=>getComputedStyle(el).textAlign==='right')))throw Error('Read-only monthly rate alignment');
  }
  if(name==='sbk-readonly'&&await page.getByRole('button',{name:'Simpan Draf',exact:true}).count())throw Error('SBK read-only save exposed');
  if(name==='sbk-legacy'&&(await page.content()).includes('SECRET_LEGACY'))throw Error('SBK legacy payload exposed');
  await page.screenshot({path:'storage/app/ui-qa/'+name+'-'+width+'.png',fullPage:true});
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/sbk-empty.html');
await page.locator('[data-grid-add-count]').fill('2');await page.locator('[data-grid-add]').click();
const first=page.locator('[data-grid-body] tr').first();
if((await first.locator('[data-field=kategori2] option').allTextContents()).length!==5)throw Error('SBK utility choices are not four plus placeholder');
if(!(await first.locator('[data-field=kadar]').evaluate(el=>getComputedStyle(el).textAlign==='right')))throw Error('Monthly rate input alignment');
if(await first.locator('[data-field=kadar]').inputValue()!=='')throw Error('SBK manual rate was fabricated');
await first.locator('[data-field=kategori2]').selectOption('Air');await first.locator('[data-field=kadar]').fill('123.4567');
if(await first.locator('[data-output=kategori1]').textContent()!=='Pukal')throw Error('SBK fixed Pukal missing');
if(await first.locator('[data-output=bil_bulan]').textContent()!=='12')throw Error('SBK fixed months missing');
if(await first.locator('[data-output=preview]').getAttribute('data-exact')!=='1481.4804')throw Error('SBK monthly calculation rounded');
await first.locator('[data-field=kategori2]').focus();await page.keyboard.press('Tab');
if(!(await first.locator('[data-field=kadar]').evaluate(el=>document.activeElement===el)))throw Error('SBK Tab does not reach manual rate');
await first.locator('[data-field=kategori2]').evaluate(el=>{
 const transfer=new DataTransfer();transfer.setData('text/plain','Telefon/ Faks\t9007199254740993\nElektrik\t0.001');
 el.dispatchEvent(new ClipboardEvent('paste',{clipboardData:transfer,bubbles:true,cancelable:true}));
});
if(await page.locator('[data-grid-body] tr').first().locator('[data-output=preview]').getAttribute('data-exact')!=='108086391056891916')throw Error('SBK pasted rate lost precision');
if(await page.locator('[data-grid-body] tr').nth(1).locator('[data-output=preview]').getAttribute('data-exact')!=='0.012')throw Error('SBK fractional rate lost precision');
await page.locator('[data-grid-body] tr').first().locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();
if(await page.locator('[data-grid-body] tr').count()!==3)throw Error('SBK local duplication failed');
let payload;
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{
 payload=route.request().postDataJSON();
 await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.kadar':['Semak KADAR bulanan.']}})});
});
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForSelector('[aria-invalid=true]');
if(payload.rekod.some(row=>'kategori1'in row||'bil_bulan'in row||'preview'in row||'bil_unit'in row))throw Error('SBK fixed/other-definition fields submitted');
if(payload.rekod[0].kadar!=='9007199254740993'||payload.rekod[0].kategori2!=='Telefon/ Faks')throw Error('SBK save payload lost pasted values');
for(const width of [1440,390]){
 await page.setViewportSize({width,height:900});await page.screenshot({path:'storage/app/ui-qa/sbk-validation-'+width+'.png',fullPage:true});
}
await page.locator('[data-grid-body] tr').first().locator('[data-field=kadar]').focus();
if(await page.locator('[data-grid-body] tr').first().locator('[data-field=kadar]').inputValue()!=='9007199254740993')throw Error('SBK validation lost edits');
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
}


{
for(const name of ['taska-empty','taska-populated','taska-partial','taska-legacy','taska-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+name+'.html');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error(name+' outer overflow');
  if(width===390&&!(await page.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollWidth>el.clientWidth)))throw Error('TASKA mobile grid containment');
  if(name==='taska-readonly'&&await page.getByRole('button',{name:'Simpan Draf',exact:true}).count())throw Error('TASKA read-only save exposed');
  if(name==='taska-legacy'&&(await page.content()).includes('SECRET_LEGACY'))throw Error('TASKA opaque source exposed');
  await page.screenshot({path:'storage/app/ui-qa/'+name+'-'+width+'.png',fullPage:true});
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/taska-empty.html');
await page.locator('[data-grid-add-count]').fill('2');await page.locator('[data-grid-add]').click();
const first=page.locator('[data-grid-body] tr').first();
if(await first.locator('[data-field=nama]').getAttribute('type')!=='text')throw Error('TASKA name is not a text input');
if(await first.locator('[data-field=bil_unit]').inputValue()!==''||await first.locator('[data-field=bil_bulan]').inputValue()!=='')throw Error('TASKA quantities fabricated');
if(await first.locator('[data-output=unit]').textContent()!=='Anak'||await first.locator('[data-output=kadar]').textContent()!=='180.00')throw Error('TASKA fixed reference/unit changed');
await first.locator('[data-field=nama]').fill('Ibu Contoh');await page.keyboard.press('Tab');
if(!(await first.locator('[data-field=bil_unit]').evaluate(el=>document.activeElement===el)))throw Error('TASKA Tab text to quantity');
await first.locator('[data-field=bil_unit]').fill('2');await first.locator('[data-field=bil_bulan]').fill('12');
if(await first.locator('[data-output=preview]').getAttribute('data-exact')!=='4320')throw Error('TASKA multi-child formula');
await first.locator('[data-field=bil_bulan]').fill('-0.5');
if(await first.locator('[data-output=preview]').getAttribute('data-exact')!=='-180')throw Error('TASKA signed draft factor preview differs from server');
const pastedName='Bapa <script>window.TASKA_XSS=1</script>';
await first.locator('[data-field=nama]').focus();
await first.locator('[data-field=nama]').evaluate((el,name)=>{
 const transfer=new DataTransfer();transfer.setData('text/plain',name+'\t9007199254740993\t12\nIbu Contoh\t3\t10');
 el.dispatchEvent(new ClipboardEvent('paste',{clipboardData:transfer,bubbles:true,cancelable:true}));
},pastedName);
if(await page.evaluate(()=>window.TASKA_XSS!==undefined))throw Error('TASKA name executed HTML');
if(await page.locator('[data-grid-body] tr').first().locator('[data-field=nama]').inputValue()!==pastedName)throw Error('TASKA paste lost parent name');
if(await page.locator('[data-grid-body] tr').first().locator('[data-output=preview]').getAttribute('data-exact')!=='19455550390240544880')throw Error('TASKA exact preview lost digits: '+await page.locator('[data-grid-body] tr').first().innerText());
if(await page.locator('[data-grid-body] tr').nth(1).locator('[data-output=preview]').getAttribute('data-exact')!=='5400')throw Error('TASKA second row formula');
await page.locator('[data-grid-body] tr').nth(1).locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();
if(await page.locator('[data-grid-body] tr').count()!==3||await page.locator('[data-grid-body] tr').last().locator('[data-field=nama]').inputValue()!=='Ibu Contoh')throw Error('TASKA duplicate current name/quantities');
let payload;
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{
 payload=route.request().postDataJSON();
 await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.nama':['Semak Nama Ibu/ Bapa.']}})});
});
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForSelector('[aria-invalid=true]');
if(payload.rekod.some(row=>'kadar'in row||'unit'in row||'preview'in row||'kategori1'in row||'kategori2'in row))throw Error('TASKA derived/other-definition fields submitted');
if(payload.rekod[0].nama!==pastedName||payload.rekod[0].bil_unit!=='9007199254740993'||payload.rekod[0].bil_bulan!=='12')throw Error('TASKA save payload lost source values');
for(const width of [1440,390]){
 await page.setViewportSize({width,height:900});await page.screenshot({path:'storage/app/ui-qa/taska-validation-'+width+'.png',fullPage:true});
}
if(await page.locator('[data-grid-body] tr').first().locator('[data-field=nama]').inputValue()!==pastedName)throw Error('TASKA validation lost name');
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
}


{
// Shared monetary contract on existing definitions.
for(const [fixture,expected] of [['grid-populated','39.38'],['sbk-populated','1,481.48'],['taska-populated','4,320.00']]){
 await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
 const row=page.locator('[data-grid-body] tr').first(),out=row.locator('[data-output=preview]');
 if(await out.textContent()!==expected)throw Error(fixture+' monetary presentation');
 if(!(await out.evaluate(el=>getComputedStyle(el).fontVariantNumeric.includes('tabular-nums'))))throw Error('Money is not tabular');
 if(fixture==='grid-populated'){
  await row.locator('.money-exact summary').first().click();
  if(!(await row.locator('.money-exact').first().textContent()).includes('39.375'))throw Error('Exact preview inaccessible');
 }
 await page.screenshot({path:'storage/app/ui-qa/money-'+fixture+'-1440.png',fullPage:true});
}
await page.goto('http://127.0.0.1:4173/sbk-populated.html');
const rate=page.locator('[data-grid-body] tr').first().locator('[data-field=kadar]');
if(await rate.inputValue()!=='123.46')throw Error('Idle manual money not formatted');
await rate.focus();if(await rate.inputValue()!=='123.4567')throw Error('Focus destroyed source precision');
await rate.fill('4,320.001');await page.locator('[data-grid-add-count]').focus();
if(await rate.inputValue()!=='4,320.00')throw Error('Blur money format incorrect');
await rate.focus();if(await rate.inputValue()!=='4320.001')throw Error('Grouped input round-trip precision lost');
await page.locator('[data-grid-body] tr').first().locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();
let moneyPayload;
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{moneyPayload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.kadar':['Semak KADAR.']}})});});
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForSelector('[aria-invalid=true]');
if(moneyPayload.rekod[0].kadar!=='4320.001'||moneyPayload.rekod.at(-1).kadar!=='4320.001')throw Error('Money save/copy used rounded display');
await page.locator('[data-grid-body] tr').first().locator('[data-field=kadar]').focus();
if(await page.locator('[data-grid-body] tr').first().locator('[data-field=kadar]').inputValue()!=='4320.001')throw Error('Validation destroyed precise money');
await page.screenshot({path:'storage/app/ui-qa/money-validation-1440.png',fullPage:true});
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');

for(const fixture of ['maintenance-empty','maintenance-populated','maintenance-partial','maintenance-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error(fixture+' outer overflow');
  if(!(await page.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollWidth>el.clientWidth)))throw Error('Maintenance detailed grid lost scrolling');
  if(fixture==='maintenance-readonly'&&await page.getByRole('button',{name:'Simpan Draf',exact:true}).count())throw Error('Maintenance read-only save exposed');
  for(const edge of ['left','right']){
   await page.locator('.anggaran-grid-scroll').evaluate((el,edge)=>el.scrollLeft=edge==='left'?0:el.scrollWidth,edge);
   await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+edge+'.png',fullPage:true});
  }
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/maintenance-empty.html');
await page.locator('[data-grid-add-count]').fill('1');await page.locator('[data-grid-add]').click();
const first=page.locator('[data-grid-body] tr').first();
await first.locator('[data-field=tujuan]').fill('Penyelenggaraan aset');
await first.locator('[data-field=kategori1]').selectOption('Penyelenggaraan Alat Pemadam Api');
await first.locator('[data-field=kategori2]').selectOption('Alat Pemadam Api');
if(!(await first.locator('[data-field=kadar]').evaluate(el=>el.readOnly))||await first.locator('[data-field=kadar]').inputValue()!=='100.00')throw Error('Fixed extinguisher rate editable/wrong');
await first.locator('[data-field=bil_unit]').fill('3');await first.locator('[data-field=kekerapan]').fill('1');await first.locator('[data-field=bil_bulan]').fill('12');
if(await first.locator('[data-output=preview]').textContent()!=='3,600.00')throw Error('Maintenance fixed formula');
await first.locator('[data-field=kategori2]').selectOption('Sistem Pencegahan Kebakaran');
if(!(await first.locator('[data-field=kadar]').isEditable())||await first.locator('[data-field=kadar]').inputValue()!=='')throw Error('Manual rate fabricated or locked');
await first.locator('[data-field=kadar]').fill('1,234.5678');await first.locator('[data-field=tujuan]').focus();
if(await first.locator('[data-field=kadar]').inputValue()!=='1,234.57'||await first.locator('[data-output=preview]').textContent()!=='44,444.44')throw Error('Maintenance grouped manual rate/formula');
await first.locator('[data-field=kategori1]').selectOption('Tebang Pokok');
if(!(await first.locator('[data-field=kategori2]').isDisabled()))throw Error('Tree cutting fabricated child selector');
if(await first.locator('[data-field=kadar]').inputValue()!=='1,500.00'||!(await first.locator('[data-field=kadar]').evaluate(el=>el.readOnly)))throw Error('Tree fixed rate');
if(await first.locator('[data-output=preview]').textContent()!=='54,000.00')throw Error('Tree formula');
for(const width of [1440,390]){
 await page.setViewportSize({width,height:900});
 for(const edge of ['left','right']){
  await page.locator('.anggaran-grid-scroll').evaluate((el,edge)=>el.scrollLeft=edge==='left'?0:el.scrollWidth,edge);
  await page.screenshot({path:'storage/app/ui-qa/maintenance-dynamic-'+width+'-'+edge+'.png',fullPage:true});
 }
}
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{moneyPayload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.tujuan':['Semak tujuan.']}})});});
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForSelector('[aria-invalid=true]');
if(moneyPayload.rekod[0].kategori2!==null||moneyPayload.rekod[0].kadar!==null)throw Error('Fixed reference or fake child submitted');
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
}


{
// Header casing is checked on the actual shared table and accessible input labels.
for(const [fixture,labels] of [
 ['grid-populated',['Unit','Kadar (RM)']],['sbk-populated',['Kadar Bulanan (RM)']],
 ['taska-populated',['Bil. Anak','Unit','Kadar Bulanan (RM/ Anak)']],
 ['maintenance-populated',['Kadar (RM)']],['uniform-populated',['Jawatan','Bil. Pengisian','Bil. Pasang','Unit','Kadar (RM)']]
]){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
  const headers=await page.locator('.anggaran-grid th').allTextContents();
  for(const label of labels)if(!headers.includes(label))throw Error(fixture+' missing title-case header '+label);
  if(headers.some(label=>/(^|\W)(UNIT|KADAR|BIL\.)(?=\W|$)/.test(label)))throw Error(fixture+' uppercase header remains');
  const columns=await page.locator('[data-anggaran-grid]').evaluate(el=>JSON.parse(el.dataset.columns));
  for(const column of columns.filter(c=>c.type!=='output')){
   const input=page.locator('[data-grid-body] tr').first().locator('[data-field='+column.key+']');
   if(await input.count()&&!(await input.getAttribute('aria-label')).startsWith(column.label+' '))throw Error('Header/accessibility casing mismatch');
  }
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error(fixture+' header overflow');
  await page.screenshot({path:'storage/app/ui-qa/headers-'+fixture+'-'+width+'.png',fullPage:true});
 }
}
for(const fixture of ['uniform-empty','uniform-populated','uniform-partial','uniform-unpriced','uniform-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error(fixture+' outer overflow');
  if(fixture==='uniform-readonly'&&await page.getByRole('button',{name:'Simpan Draf',exact:true}).count())throw Error('Uniform read-only save exposed');
  for(const edge of ['left','right']){
   await page.locator('.anggaran-grid-scroll').evaluate((el,edge)=>el.scrollLeft=edge==='left'?0:el.scrollWidth,edge);
   await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+edge+'.png',fullPage:true});
  }
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/uniform-empty.html');
await page.locator('[data-grid-add-count]').fill('1');await page.locator('[data-grid-add]').click();
const first=page.locator('[data-grid-body] tr').first();
if(await first.locator('[data-field=kategori2]').count()||await first.locator('[data-field=gred]').count())throw Error('Uniform introduced category/grade personnel hierarchy');
const jobs=await first.locator('[data-field=jawatan] option').evaluateAll(options=>options.map(o=>o.value));
if(JSON.stringify(jobs)!==JSON.stringify(['','PEMBANTU KHIDMAT AM','PEMBANTU MAKMAL']))throw Error('Uniform must offer only the two applicable shared jobs');
await first.locator('[data-field=jawatan]').evaluate(el=>{const transfer=new DataTransfer();transfer.setData('text/plain','AKAUNTAN\t5');el.dispatchEvent(new ClipboardEvent('paste',{clipboardData:transfer,bubbles:true,cancelable:true}));});
if(await first.locator('[data-field=jawatan]').inputValue()!==''||!await page.getByText('Pilih Jawatan yang terpakai daripada senarai.',{exact:true}).count())throw Error('Uniform unsupported paste accepted');

await first.locator('[data-field=jawatan]').selectOption('PEMBANTU KHIDMAT AM');
await first.locator('[data-field=kategori1]').selectOption('Pakaian Seragam');
if(await first.locator('[data-field=jawatan]').inputValue()!=='PEMBANTU KHIDMAT AM')throw Error('Category reset independent Jawatan');
if(await first.locator('[data-output=kadar]').textContent()!=='230.00'||await first.locator('[data-output=unit]').textContent()!=='Pasang')throw Error('Uniform prescribed rate/unit');
await first.locator('[data-field=bil_unit]').fill('5');
if(await first.locator('[data-field=kekerapan]').count()||await first.locator('[data-output=kekerapan]').textContent()!=='2')throw Error('Bil. Pasang must be fixed at two');
if(await first.locator('[data-output=preview]').textContent()!=='2,300.00')throw Error('Uniform formula/accounting display');
await first.locator('[data-field=kategori1]').selectOption('Kasut');
if(await first.locator('[data-field=jawatan]').inputValue()!=='PEMBANTU KHIDMAT AM'||await first.locator('[data-output=kadar]').textContent()!=='150.00')throw Error('Shoe Khidmat Am lookup');
await first.locator('[data-field=jawatan]').selectOption('PEMBANTU MAKMAL');
if(await first.locator('[data-output=kadar]').textContent()!=='250.00'||await first.locator('[data-output=unit]').textContent()!=='Pasang')throw Error('Shoe Makmal lookup');
await first.locator('[data-field=jawatan]').selectOption('PEMBANTU MAKMAL');
await page.keyboard.press('Tab');if(!(await first.locator('[data-field=bil_unit]').evaluate(el=>el===document.activeElement)))throw Error('Uniform Jawatan keyboard flow');
await first.locator('[data-field=kategori1]').focus();
await first.locator('[data-field=kategori1]').evaluate(el=>{
 const transfer=new DataTransfer();transfer.setData('text/plain','Pakaian Seragam\tPEMBANTU KHIDMAT AM\t5');
 el.dispatchEvent(new ClipboardEvent('paste',{clipboardData:transfer,bubbles:true,cancelable:true}));
});
if(await first.locator('[data-output=preview]').textContent()!=='2,300.00')throw Error('Uniform paste formula');
await first.locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();
if(await page.locator('[data-grid-body] tr').count()!==2||await page.locator('[data-grid-body] tr').last().locator('[data-field=jawatan]').inputValue()!=='PEMBANTU KHIDMAT AM')throw Error('Uniform copied source lost job');
let uniformPayload;
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{uniformPayload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.bil_unit':['Semak Bil. Pengisian.']}})});});
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForSelector('[aria-invalid=true]');
if(uniformPayload.rekod.some(row=>'kadar'in row||'unit'in row||'gred'in row||'kategori2'in row||'kekerapan'in row))throw Error('Uniform submits derived/unapproved fields');
if(uniformPayload.rekod[0].jawatan!=='PEMBANTU KHIDMAT AM'||uniformPayload.rekod[0].bil_unit!=='5')throw Error('Uniform save payload source lost');
for(const width of [1440,390]){
 await page.setViewportSize({width,height:900});await page.evaluate(()=>window.scrollTo(0,0));
 await page.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollLeft=el.scrollWidth);
 await page.screenshot({path:'storage/app/ui-qa/uniform-validation-'+width+'.png',fullPage:true});
}
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
}

{
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/uniform-unpriced.html');
const job=page.locator('[data-field=jawatan]').first();
if(JSON.stringify(await job.locator('option').evaluateAll(options=>options.map(o=>o.value)))!==JSON.stringify(['','PEMBANTU KHIDMAT AM','PEMBANTU MAKMAL']))throw Error('Old uniform draft reoffered an unrelated job');
if(await job.inputValue()!==''||!await page.getByText('Jawatan asal tidak terpakai.',{exact:false}).count())throw Error('Old uniform draft missing repair notice');
await job.selectOption('PEMBANTU KHIDMAT AM');
if(await page.getByText('Jawatan asal tidak terpakai.',{exact:false}).count()||await page.locator('[data-output=preview]').first().textContent()!=='2,300.00')throw Error('Uniform replacement did not repair preview/notice');
for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.screenshot({path:'storage/app/ui-qa/uniform-repaired-'+width+'.png',fullPage:true});}
}

// Monthly Touch ’n Go source adapter and locked uniform multiplier.
for(const fixture of ['touchngo-empty','touchngo-populated','touchngo-partial','touchngo-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Touch n Go outer overflow');
  if(await page.locator('[data-field=kekerapan],[data-field=kategori1],[data-output=unit]').count())throw Error('Touch n Go inactive field exposed');
  if(fixture==='touchngo-readonly'&&await page.getByRole('button',{name:'Simpan Draf',exact:true}).count())throw Error('Touch n Go readonly save');
  await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-left.png',fullPage:true});
  await page.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollLeft=el.scrollWidth);
  await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-right.png',fullPage:true});
 }
}
{
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/touchngo-empty.html');
await page.locator('[data-grid-add-count]').fill('1');await page.locator('[data-grid-add]').click();
const first=page.locator('[data-grid-body] tr').first();
await first.locator('[data-field=tujuan]').fill('Van JPNT');await first.locator('[data-field=bil_unit]').fill('3');
await first.locator('[data-field=kadar]').fill('2,000.125');await first.locator('[data-field=bil_bulan]').fill('12');
if(await first.locator('[data-output=preview]').textContent()!=='72,004.50')throw Error('Touch n Go exact monthly preview');
await first.locator('[data-field=kadar]').focus();if(await first.locator('[data-field=kadar]').inputValue()!=='2000.125')throw Error('Touch n Go exact edit');
await first.locator('[data-field=tujuan]').focus();
await first.locator('[data-field=tujuan]').evaluate(el=>{const transfer=new DataTransfer();transfer.setData('text/plain','Bas JPNT\t200\t3\t12');el.dispatchEvent(new ClipboardEvent('paste',{clipboardData:transfer,bubbles:true,cancelable:true}));});
if(await first.locator('[data-output=preview]').textContent()!=='7,200.00')throw Error('Touch n Go paste');
await first.locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();
if(await page.locator('[data-grid-body] tr').count()!==2)throw Error('Touch n Go duplicate');
let payload;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.kadar':['Semak Kadar Bulanan.']}})});});
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForSelector('[aria-invalid=true]');
if(payload.rekod.some(row=>'kekerapan'in row||'kategori1'in row||'unit'in row||'preview'in row))throw Error('Touch n Go derived payload');
if(payload.rekod[0].kadar!=='200'||payload.rekod[0].tujuan!=='Bas JPNT')throw Error('Touch n Go source lost');
for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.evaluate(()=>window.scrollTo(0,0));await page.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollLeft=el.scrollWidth);await page.screenshot({path:'storage/app/ui-qa/touchngo-validation-'+width+'.png',fullPage:true});}
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
}

// Seven utility choices, conditional months and accounting-style money.
for(const fixture of ['utilities-empty','utilities-populated','utilities-partial','utilities-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Utility outer overflow');
  if(await page.locator('[data-field=bil_unit],[data-field=kekerapan]').count())throw Error('Utility inactive input exposed');
  if(fixture==='utilities-readonly'&&await page.getByRole('button',{name:'Simpan Draf',exact:true}).count())throw Error('Utility readonly save');
  for(const edge of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluate((el,edge)=>el.scrollLeft=edge==='left'?0:el.scrollWidth,edge);await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+edge+'.png',fullPage:true});}
 }
}
{
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/utilities-empty.html');
await page.locator('[data-grid-add-count]').fill('1');await page.locator('[data-grid-add]').click();
const first=page.locator('[data-grid-body] tr').first();
await first.locator('[data-field=kategori1]').selectOption('Pukal');
if(await first.locator('[data-field=kategori2] option').count()!==5)throw Error('Utility Pukal choices');
await first.locator('[data-field=kategori2]').selectOption('Air');await first.locator('[data-field=kadar]').fill('1,234.567');
const months=first.locator('[data-field=bil_bulan]');
if(await first.locator('[data-output=preview]').textContent()!=='14,814.80'||await months.inputValue()!=='12'||!await months.evaluate(el=>el.readOnly))throw Error('Utility exact preview/fixed months');
await first.locator('[data-field=kategori1]').selectOption('Bukan Pukal');
if(await first.locator('[data-field=kategori2]').inputValue()!==''||await first.locator('[data-field=kategori2] option').count()!==4)throw Error('Utility dependent reset');
await first.locator('[data-field=kategori2]').selectOption('Bil Telefon');await first.locator('[data-field=kadar]').fill('360');
if(await months.inputValue()!==''||await first.locator('[data-output=preview]').textContent()!=='—')throw Error('Utility manual months inherited a value');
await first.locator('[data-field=kategori1]').focus();await first.locator('[data-field=kategori1]').evaluate(el=>{const transfer=new DataTransfer();transfer.setData('text/plain','Bukan Pukal\tBil Telefon\t360\t6');el.dispatchEvent(new ClipboardEvent('paste',{clipboardData:transfer,bubbles:true,cancelable:true}));});
if(await first.locator('[data-output=preview]').textContent()!=='2,160.00')throw Error('Utility paste monthly formula');
await first.locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();if(await page.locator('[data-grid-body] tr').count()!==2)throw Error('Utility duplicate');
let payload;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.kadar':['Semak Kadar Bulanan.']}})});});
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForSelector('[aria-invalid=true]');
if(payload.rekod.some(row=>'preview'in row||'bil_unit'in row||'kekerapan'in row))throw Error('Utility derived payload');
if(payload.rekod[0].kategori2!=='Bil Telefon'||payload.rekod[0].kadar!=='360'||payload.rekod[0].bil_bulan!=='6')throw Error('Utility source lost');
for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.evaluate(()=>window.scrollTo(0,0));await page.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollLeft=el.scrollWidth);await page.screenshot({path:'storage/app/ui-qa/utilities-validation-'+width+'.png',fullPage:true});}
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
}

// Single searchable PTJ control: native fallback, explicit selection and scoped values.
for(const width of [1440,390]){
 await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/combobox-context.html');
 const input=page.getByRole('combobox',{name:'PTJ',exact:false});
 const cycle=page.locator('#bid-cycle');
 await cycle.selectOption('');
 if(await page.locator('[data-search-select="bid-ptj"]').count()||await input.count()!==1)throw Error('PTJ retains separate search/select UI');
 await input.focus();
 if(await input.getAttribute('aria-expanded')!=='true'||await page.getByRole('listbox',{name:'Pilihan PTJ'}).getByRole('option').count()<8)throw Error('PTJ dropdown did not expose scoped choices');
 if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('PTJ combobox outer overflow');
 await page.screenshot({path:'storage/app/ui-qa/ptj-combobox-open-'+width+'.png',fullPage:true});
 await input.fill('nErUs');if(await page.getByRole('listbox',{name:'Pilihan PTJ'}).getByRole('option').count()!==1)throw Error('PTJ case-insensitive filtering');
 await page.screenshot({path:'storage/app/ui-qa/ptj-combobox-filtered-'+width+'.png',fullPage:true});
 await input.press('ArrowDown');await input.press('Enter');
 if(await input.inputValue()!=='PPD Kuala Nerus'||await input.getAttribute('aria-expanded')!=='false')throw Error('PTJ keyboard choice/close');
 const choice=await page.locator('#bid-ptj').inputValue();
 if(!choice||await page.locator('form.workspace-context').evaluate(form=>new FormData(form).get('ptj_id'))!==choice)throw Error('PTJ selected identity lost');
 await input.fill('No such PTJ');if(await page.locator('#bid-ptj').inputValue()!==''||!await page.getByRole('listbox',{name:'Pilihan PTJ'}).getByText('Tiada PTJ sepadan.',{exact:true}).isVisible())throw Error('PTJ arbitrary text retained selection');
 if(await input.evaluate(el=>el.checkValidity()))throw Error('PTJ free text passes validation');
 await page.screenshot({path:'storage/app/ui-qa/ptj-combobox-no-results-'+width+'.png',fullPage:true});
 await input.press('Escape');if(await input.getAttribute('aria-expanded')!=='false')throw Error('PTJ Escape');
 await input.fill('JPNT');await page.getByRole('option',{name:'JPNT',exact:true}).click();
 if(!await input.evaluate(el=>el.checkValidity()))throw Error('PTJ valid selection rejected');
 await page.screenshot({path:'storage/app/ui-qa/ptj-combobox-selected-'+width+'.png',fullPage:true});
 const destination=new URL(await page.locator('form.workspace-context').getAttribute('action')).pathname;
 const matchesBidContext=url=>url.pathname===destination&&url.searchParams.has('kitaran_id')&&url.searchParams.has('ptj_id');
 await page.route(matchesBidContext,route=>route.fulfill({path:'storage/app/ui-qa/bid-list.html',contentType:'text/html'}));
 await Promise.all([page.waitForURL(matchesBidContext),cycle.selectOption({index:1})]);
 await page.unroute(matchesBidContext);
}
{
 const context=await browser.newContext({javaScriptEnabled:false,viewport:{width:1440,height:900}});const fallback=await context.newPage();
 await fallback.goto('http://127.0.0.1:4173/combobox-context.html');
 if(!await fallback.locator('#bid-ptj').isVisible())throw Error('Native PTJ fallback missing');
 await fallback.selectOption('#bid-ptj',{label:'PPD Kuala Nerus'});
 await fallback.screenshot({path:'storage/app/ui-qa/ptj-combobox-no-js.png',fullPage:true});await context.close();
}
for(const width of [1440,390]){
 await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/utility-clean-card.html');
 if(await page.locator('.os-reference').filter({hasText:/^OS23000$/}).count()!==1||await page.getByText('Rekod sedia ada',{exact:true}).count())throw Error('Obsolete utility preservation UI remains');
 await page.screenshot({path:'storage/app/ui-qa/utility-clean-card-'+width+'.png',fullPage:true});
}
for (const [fixture, total] of [
 ['rumusan-sewaan-umum','2,040.00'],['rumusan-fotostat','4,320.00'],['rumusan-meter','360.00'],['rumusan-meter-empty',null],
]) {
 for (const width of [1440,390]) {
  await page.setViewportSize({width,height:900});
  await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
  const summary=page.getByRole('region',{name:'Rumusan Anggaran',exact:true});
  if(await summary.count()!==1||await page.getByRole('heading',{name:'Senarai Butiran Anggaran'}).count())throw Error('Rental summary heading drift');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Rental summary overflow');
  if(total){
   if(!(await summary.getByRole('row').last().textContent()).includes(total))throw Error('Rental summary total mismatch: '+fixture);
   if(await summary.getByRole('columnheader',{name:'Bil. Butiran',exact:true}).count())throw Error('Generic record count shown: '+fixture);
   if(await summary.getByRole('columnheader',{name:'Subtotal (RM)'}).evaluate(el=>getComputedStyle(el).textAlign)!=='right')throw Error('Rental summary numeric alignment');
  }else if(!await summary.getByText('1 butiran belum lengkap',{exact:false}).count())throw Error('Missing meter incomplete label');
  await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'.png',fullPage:true});
 }
}
for (const [fixture, expected] of [
 ['rumusan-lebih-masa','144'],['rumusan-utiliti','6,480.00'],['rumusan-pakej','7,200.00'],['rumusan-perjalanan','1,350.00'],
]) {
 for (const width of [1440,390]) {
  await page.setViewportSize({width,height:900});
  await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
  const summary=page.getByRole('region',{name:'Rumusan Anggaran',exact:true});
  if(await summary.count()!==1||!(await summary.textContent()).includes(expected))throw Error('Rumusan missing expected total: '+fixture);
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Rumusan overflow: '+fixture);
  if(fixture==='rumusan-lebih-masa'){
   const figures=await summary.textContent();
   if(await summary.getByRole('table').count()||!['Bil. Pegawai','Bil. Jam','Jumlah Anggaran (RM)','4,609.84'].every(value=>figures.includes(value)))throw Error('Overtime summary measures or amount changed');
  }else{
   if(await summary.getByRole('columnheader',{name:'Bil. Butiran',exact:true}).count())throw Error('Generic record count shown: '+fixture);
   if(fixture==='rumusan-pakej' && await summary.getByRole('columnheader',{name:'Bil. Komponen',exact:true}).count()!==1)throw Error('Pakej component count should be retained');
  }
  await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'.png',fullPage:true});
 }
}
for (const width of [1440, 390, 320]) {
    await page.setViewportSize({width, height: 900});
    await page.goto('http://127.0.0.1:4173/bid-os-catalogue-layout.html');
    const catalogue = page.locator('.os-catalogue');
    const mystep = catalogue.locator('#os-mystep');
    const pakej = catalogue.getByRole('article').filter({has: page.getByRole('heading', {name: 'Pakej (Mesyuarat/ Bengkel/ Kursus)', exact: true})});
    const measureGap = (card) => card.evaluate((element) => {
        const helper = element.querySelector(':scope > p.small');
        const open = element.querySelector(':scope > .bid-card-actions > a.button');
        return open.getBoundingClientRect().top - helper.getBoundingClientRect().bottom;
    });
    const gaps = await Promise.all([measureGap(mystep), measureGap(pakej)]);
    if (gaps.some(gap => Math.abs(gap - 16) > 0.5)) throw Error('Bida Peruntukan helper-to-Buka gaps at ' + width + ': ' + gaps);
    const phase = await page.locator('.bid-phase-window').first().evaluate(element => {
        const label = element.querySelector('.bid-phase-label').getBoundingClientRect();
        const dates = element.querySelector('.bid-phase-dates').getBoundingClientRect();
        const times = [...element.querySelectorAll('time')].map(time => time.getBoundingClientRect().top);
        return {labelY: label.top, datesY: dates.top, labelRight: label.right, datesLeft: dates.left, times};
    });
    if (width === 1440 && (Math.abs(phase.labelY - phase.datesY) > 1 || Math.abs(phase.datesLeft - phase.labelRight - 8) > 0.5)) {
        throw Error('Bida Peruntukan phase dates did not stay inline with 8px gap on desktop');
    }
    if (phase.times.length !== 2 || Math.abs(phase.times[0] - phase.times[1]) > 0.5 ||
        await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) {
        throw Error('Bida Peruntukan dates split or the page overflowed at ' + width);
    }
    console.log('Bida Peruntukan JDS geometry at ' + width + 'px: helper-to-Buka gaps ' + gaps.join('/') +
        'px, phase dates ' + (Math.abs(phase.labelY - phase.datesY) <= 1 ? 'inline' : 'wrapped together'));
    await page.screenshot({path: 'storage/app/ui-qa/bid-os-catalogue-layout-' + width + '.png', fullPage: true});
}
for (const fixture of ['mystep-summary-empty', 'mystep-summary-populated']) {
 for (const width of [1440,390]) {
  await page.setViewportSize({width,height:900});
  await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
  const summary = page.getByRole('region',{name:'Rumusan Anggaran',exact:true});
  if(await summary.count()!==1||await page.getByRole('heading',{name:'Senarai Butiran Anggaran'}).count())throw Error('MySTEP overview heading drift');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('MySTEP summary outer overflow');
  if(fixture.endsWith('populated')){
   if(await summary.getByRole('row').count()!==4||!(await summary.getByRole('row').last().textContent()).includes('23,286.15'))throw Error('MySTEP grouped summary reconciliation');
   if(!await summary.getByText('1 butiran belum lengkap',{exact:false}).count())throw Error('Incomplete MySTEP figures are not explained');
   if(await summary.getByRole('columnheader',{name:'Subtotal (RM)'}).evaluate(el=>getComputedStyle(el).textAlign)!=='right')throw Error('MySTEP summary money alignment');
  }else if(!await summary.getByText('Tiada butiran lengkap untuk dirumuskan.').count())throw Error('MySTEP summary empty state');
  await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'.png',fullPage:true});
 }
}
{
 await page.setViewportSize({width:1440,height:900});
 await page.goto('http://127.0.0.1:4173/mystep-unified-editor.html');
 if(await page.getByRole('heading',{name:'OS29000 — MySTEP',exact:true}).count()!==1)throw Error('Unified MySTEP title missing');
 await page.locator('[data-grid-add-count]').fill('1');
 await page.locator('[data-grid-add]').click();
 const options=await page.locator('[data-field=kategori1] option').allTextContents();
 if(!options.includes('Guru Ganti')||!options.includes('Pembantu Pengurusan Murid')||options.includes('Pengurusan'))throw Error('Unified MySTEP category routes drift');
 await page.locator('[data-field=kategori1]').selectOption('Pembantu Pengurusan Murid');
 if(!String(await page.locator('form[data-anggaran-grid]').getAttribute('action')).endsWith('/mystep/jadual'))throw Error('Unified MySTEP save endpoint missing');
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Unified MySTEP editor outer overflow');
  await page.screenshot({path:'storage/app/ui-qa/mystep-unified-editor-'+width+'.png',fullPage:true});
 }
}
for(const fixture of ['mystep-empty','mystep-populated','mystep-partial','mystep-readonly','mystep-legacy']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('MySTEP outer overflow');
  if(await page.locator('[data-field=nama],[data-field=jawatan],[data-field=gred],[data-field=kadar],[data-field=bil_bulan]').count())throw Error('MySTEP inactive/derived inputs exposed');
  if(fixture==='mystep-readonly'&&await page.getByRole('button',{name:'Simpan Draf',exact:true}).count())throw Error('MySTEP readonly save');
  for(const edge of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluate((el,edge)=>el.scrollLeft=edge==='left'?0:el.scrollWidth,edge);await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+edge+'.png',fullPage:true});}
 }
}
{
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/mystep-empty.html');
await page.locator('[data-grid-add-count]').fill('1');await page.locator('[data-grid-add]').click();const first=page.locator('[data-grid-body] tr').first();
if(await first.locator('[data-field=kategori1] option').count()!==4||await first.locator('[data-field=tujuan] option').count()!==7||await first.locator('[data-field=kategori2] option').count()!==5)throw Error('MySTEP reference options');
await first.locator('[data-field=kategori1]').selectOption('Guru Ganti');await first.locator('[data-field=tujuan]').selectOption('Projek/ Program/ Ad Hoc/ Tugas Bermusim (Seasonal)');
await first.locator('[data-field=kategori1]').selectOption('Pengurusan');if(await first.locator('[data-field=tujuan]').inputValue()!=='Projek/ Program/ Ad Hoc/ Tugas Bermusim (Seasonal)')throw Error('MySTEP inferred purpose filtering');
await first.locator('[data-field=kategori2]').selectOption('Setaraf Ijazah Sarjana Muda');await first.locator('[data-field=bil_unit]').fill('1');
const start=first.locator('[data-field=tarikh_mula]'),end=first.locator('[data-field=tarikh_tamat]');
const period=first.locator('[data-output=tempoh]'),estimate=first.locator('[data-output=preview]');
let payload,writes=0;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{writes++;payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.bil_unit':['Semak Bil. Unit.']}})});});
await start.fill('2028-01-15');await end.fill('2028-03-31');
if(await estimate.textContent()!=='—'||!(await period.textContent()).includes('bulan kalendar penuh'))throw Error('Partial MySTEP preview produced an amount');
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();
if(writes!==0||await start.getAttribute('aria-invalid')!=='true')throw Error('Partial MySTEP was not blocked');
await start.fill('2028-01-01');
if(await first.locator('[data-output=kadar]').textContent()!=='2,638.35'||await estimate.textContent()!=='7,915.05'||await period.textContent()!=='3 bulan')throw Error('MySTEP whole-month amount');
await end.fill('2028-12-31');
if(await period.textContent()!=='12 bulan'||await estimate.textContent()!=='31,660.20'||await first.locator('[data-field=bil_bulan]').count())throw Error('MySTEP month derivation drift');
if(await start.getAttribute('min')!=='2028-01-01'||await end.getAttribute('max')!=='2028-12-31')throw Error('MySTEP date year bounds');
await first.locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();if(await page.locator('[data-grid-body] tr').count()!==2)throw Error('MySTEP duplicate');
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Semak Bil.'));
if(payload.rekod.some(row=>'kadar'in row||'unit'in row||'tempoh'in row||'bil_bulan'in row||'nama'in row||'jawatan'in row||'gred'in row))throw Error('MySTEP derived payload');
if(payload.rekod[0].bil_unit!=='1'||payload.rekod[0].tarikh_mula!=='2028-01-01'||payload.rekod[0].tarikh_tamat!=='2028-12-31')throw Error('MySTEP source lost');
for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.evaluate(()=>window.scrollTo(0,0));await page.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollLeft=el.scrollWidth);await page.screenshot({path:'storage/app/ui-qa/mystep-validation-'+width+'.png',fullPage:true});}
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
await page.goto('http://127.0.0.1:4173/mystep-legacy.html');
if(await period.textContent()!=='Kiraan tersimpan: 5 bulan'||await estimate.textContent()!=='26,383.50')throw Error('Legacy MySTEP was silently re-priced');
}

for(const fixture of ['pakej-empty','pakej-populated','pakej-partial','pakej-readonly','pakej-grouped-empty','pakej-grouped-populated','pakej-grouped-partial','pakej-grouped-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');await page.waitForSelector('[data-pakej-grid]');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Pakej page overflow '+fixture);
  if(fixture.endsWith('readonly')&&await page.locator('[data-add-activity]').count())throw Error('Pakej readonly edit action');
  for(const edge of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluateAll((elements,edge)=>elements.forEach(el=>el.scrollLeft=edge==='left'?0:el.scrollWidth),edge);await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+edge+'.png',fullPage:true});}
  if(fixture==='pakej-grouped-populated'){await page.locator('.pakej-activity>summary').first().click();await page.screenshot({path:'storage/app/ui-qa/pakej-collapsed-'+width+'.png',fullPage:true});}
 }
}
{
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/pakej-grouped-empty.html');
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();if(!await page.getByRole('button',{name:'Simpan Draf',exact:true}).isEnabled())throw Error('Empty Pakej save left busy button');
const programmeLink=page.locator('[data-create-programme]');
const programmeDestination=new URL(await programmeLink.getAttribute('href'),page.url());
if(!programmeDestination.pathname.endsWith('/program/tambah') || programmeDestination.searchParams.get('pakej')!=='1' || !programmeDestination.searchParams.has('asal_anggaran'))throw Error('Pakej programme entry lost context');
await page.goto('http://127.0.0.1:4173/pakej-grouped-populated.html');const group=page.locator('.pakej-activity').first();
if(await group.locator('[data-calendar-days]').textContent()!=='3 hari')throw Error('Pakej calendar duration');
if(await group.locator('[data-subtotal]').textContent()!=='7,200.00')throw Error('Grouped Pakej subtotal');
const first=group.locator('tbody tr').first();if(!(await first.locator('[data-field=bil_hari]').getAttribute('aria-label')).startsWith('Bil. Malam')||await first.locator('[data-basis]').textContent()!=='RM sebilik semalam')throw Error('Pakej night basis');
await group.locator('[data-shared=tarikh_tamat]').fill('2028-12-31');if(await first.locator('[data-field=bil_hari]').inputValue()!=='2'||await group.locator('[data-subtotal]').textContent()!=='7,200.00')throw Error('Dates overwrote charged duration');
await group.getByRole('button',{name:/^Salin Aktiviti — /}).click();if(await page.locator('.pakej-activity').count()!==2)throw Error('Pakej copy activity');
const other=page.locator('.pakej-activity').nth(1);await other.locator('tbody tr').first().locator('[data-field=bil_unit]').fill('99');if(await first.locator('[data-field=bil_unit]').inputValue()!=='10')throw Error('Pakej activity copy shares state');
await other.getByRole('button',{name:'Padam Aktiviti',exact:true}).click();await page.locator('[data-undo-activity]').click();if(await page.locator('.pakej-activity').count()!==2)throw Error('Pakej undo activity');
await page.locator('.pakej-activity').nth(1).getByRole('button',{name:'Padam Aktiviti',exact:true}).click();
await first.locator('[data-component-select]').check();await group.getByRole('button',{name:/^Salin Komponen Dipilih — /}).click();if(await group.locator('tbody tr').count()!==4)throw Error('Pakej copy component');
await group.locator('tbody tr').last().locator('[data-component-select]').check();await group.getByRole('button',{name:'Padam Komponen Dipilih',exact:true}).click();await group.getByRole('button',{name:'Batal Padam Komponen',exact:true}).click();if(await group.locator('tbody tr').count()!==4)throw Error('Pakej undo component');
await group.locator('tbody tr').last().locator('[data-component-select]').check();await group.getByRole('button',{name:'Padam Komponen Dipilih',exact:true}).click();
await first.locator('[data-field=kadar]').focus();await first.locator('[data-field=kadar]').fill('1,234.567');await first.locator('[data-field=bil_unit]').focus();
if(await group.locator('[data-subtotal]').getAttribute('data-exact')!=='28291.34')throw Error('Pakej exact subtotal');
await first.locator('.money-exact summary').first().click();await page.screenshot({path:'storage/app/ui-qa/pakej-exact-expanded.png',fullPage:true});
let payload;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.komponen.1.kadar':['Semak kadar komponen.']}})});});
await group.locator('summary').first().click();await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForSelector('[aria-invalid=true]');
if(!await group.evaluate(el=>el.open))throw Error('Pakej nested error stayed collapsed');
if(payload.rekod.length!==1||payload.rekod[0].komponen.length!==3||payload.rekod[0].komponen[0].kadar!=='1234.567'||'preview'in payload.rekod[0]||'unit'in payload.rekod[0].komponen[0])throw Error('Pakej grouped source payload');
const ids=payload.rekod[0].komponen.map(c=>c.id);if(new Set(ids).size!==3)throw Error('Pakej duplicate component IDs');
for(const width of [1440,390]){await page.setViewportSize({width,height:900});await group.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollLeft=el.scrollWidth);await page.screenshot({path:'storage/app/ui-qa/pakej-grouped-validation-'+width+'.png',fullPage:true});}
await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.fulfill({status:409,contentType:'application/json',body:'{}'}));await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-pakej-error]').textContent.includes('telah berubah'));if(await first.locator('[data-field=kadar]').inputValue()!=='1,234.57')throw Error('Pakej stale save lost exact source display');await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.abort());await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-pakej-error]').textContent.includes('Sambungan gagal'));await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
let release;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>new Promise(resolve=>{release=()=>route.fulfill({status:503,contentType:'application/json',body:'{}'}).then(resolve);}));
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-pakej-grid]').hasAttribute('data-submitting'));
if(!await first.locator('[data-field=kadar]').isDisabled())throw Error('Pakej permits edits during pending save');
for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.screenshot({path:'storage/app/ui-qa/pakej-grouped-saving-'+width+'.png',fullPage:true});}
await release();await page.waitForFunction(()=>!document.querySelector('[data-pakej-grid]').hasAttribute('data-submitting'));if(await first.locator('[data-field=kadar]').isDisabled())throw Error('Pakej controls not restored after save failure');await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
await first.locator('[data-field=kategori1]').evaluate(el=>el.dispatchEvent(new ClipboardEvent('paste',{bubbles:true,cancelable:true,clipboardData:new DataTransfer()})));
await first.locator('[data-field=kategori1]').evaluate(el=>{const data=new DataTransfer();data.setData('text/plain','Penginapan\t180\t2\t2\nMakan Minum\t35\t20\t3');el.dispatchEvent(new ClipboardEvent('paste',{bubbles:true,cancelable:true,clipboardData:data}));});
if(await group.locator('tbody tr').nth(0).locator('[data-component-amount]').textContent()!=='720.00'||await group.locator('tbody tr').nth(1).locator('[data-component-amount]').textContent()!=='2,100.00')throw Error('Pakej component paste');
}
for(const width of [1440,390]){
 await page.setViewportSize({width,height:900});
 await page.goto('http://127.0.0.1:4173/pakej-programme-meals.html');
 const group=page.locator('.pakej-activity').first();
 const meal=group.locator('tbody tr').filter({has:page.locator('[data-programme-meal-quantity]')});
 if(await meal.locator('[data-programme-meal-quantity]').textContent()!=='35'
    || await meal.locator('[data-field=bil_unit]').count()
    || await meal.locator('[data-component-amount]').textContent()!=='1,312.50'
    || await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Programme Pakej inherited meal quantity');
 const mealIndex=await meal.evaluate(row=>row.sectionRowIndex);
 const component=group.locator('tbody tr').nth(mealIndex);
 await component.locator('[data-field=kategori1]').selectOption('Sewaan Dewan');
 if(await component.locator('[data-field=bil_unit]').inputValue()!=='')throw Error('Pakej meal quantity reused outside meals');
 await component.locator('[data-field=kategori1]').selectOption('Makan Minum');
 if(await component.locator('[data-programme-meal-quantity]').textContent()!=='35')throw Error('Pakej meal headcount not restored');
 await page.screenshot({path:'storage/app/ui-qa/pakej-programme-meals-'+width+'.png',fullPage:true});
}
for(const fixture of ['umum-empty','umum-populated','umum-partial','umum-readonly','umum-grouped-empty','umum-grouped-populated','umum-grouped-partial','umum-grouped-readonly']){
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');await page.waitForSelector(fixture==='umum-partial'||fixture==='umum-readonly'?'[data-anggaran-grid]':'[data-pakej-grid]');if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Umum page overflow');
 if(fixture.endsWith('readonly')&&await page.locator('[data-add-activity]').count())throw Error('Grouped Umum readonly editor');
 for(const edge of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluateAll((elements,edge)=>elements.forEach(el=>el.scrollLeft=edge==='left'?0:el.scrollWidth),edge);await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+edge+'.png',fullPage:true});}
 if(fixture==='umum-grouped-populated'){await page.locator('.pakej-activity>summary').first().click();await page.screenshot({path:'storage/app/ui-qa/umum-grouped-collapsed-'+width+'.png',fullPage:true});}}
}
{
await page.setViewportSize({width:1440,height:900});
await page.goto('http://127.0.0.1:4173/umum-grouped-empty.html');
await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();
if(!await page.getByRole('button',{name:'Simpan Draf',exact:true}).isEnabled()
   || await page.locator('[data-add-activity]').count()
   || !(await page.getByRole('link',{name:'Butiran Bebas',exact:true}).getAttribute('href')).endsWith('?bebas=1'))throw Error('Umum empty grouped navigation');
await page.goto('http://127.0.0.1:4173/umum-grouped-populated.html');
const group=page.locator('.pakej-activity').first(),first=group.locator('tbody tr').first(),second=group.locator('tbody tr').nth(1),manual=group.locator('tbody tr').nth(2);
if(await first.locator('[data-field=nama]').count()||await first.locator('[data-field=gred] option:checked').textContent()!=='14'||await first.locator('[data-component-amount]').textContent()!=='600.00'||await first.locator('[data-field=gred] + [data-reference-hint]').textContent()!=='Kumpulan P&P Gred 14'||!await first.locator('[data-field=kadar]').evaluate(el=>el.readOnly))throw Error('Grouped Umum speaker rate');
if(await second.locator('[data-field=nama]').count()||await second.locator('[data-component-amount]').textContent()!=='160.00'||await group.getByRole('button',{name:'Tambah Komponen',exact:true}).count()||await group.getByRole('button',{name:/^Salin Aktiviti — /}).count())throw Error('Legacy Umum controls');
await group.locator('[data-shared=tarikh_tamat]').fill('2028-12-31');if(await group.locator('[data-calendar-days]').textContent()!=='10 bulan, 4 hari'||await group.locator('[data-subtotal]').getAttribute('data-exact')!=='3229.134')throw Error('Grouped Umum date/quantity independence');
await first.locator('[data-field=jawatan]').selectOption('PENGARAH PENDIDIKAN NEGERI');if(await first.locator('[data-field=gred]').inputValue()!=='VU7'||await group.locator('[data-subtotal]').getAttribute('data-exact')!=='3529.134')throw Error('Grouped Umum unique grade not selected');
if(await first.locator('[data-field=gred] + [data-reference-hint]').textContent()!=='Kumpulan Pengurusan Tertinggi'||await group.locator('[data-subtotal]').getAttribute('data-exact')!=='3529.134')throw Error('Grouped VU7 rate');
await first.locator('[data-field=jawatan]').selectOption('JURUTERA');if(await first.locator('[data-field=gred]').inputValue()!=='')throw Error('Ambiguous speaker grade guessed');await first.locator('[data-field=gred]').selectOption('J14');
await first.locator('[data-field=jawatan]').selectOption('PEGAWAI PERKHIDMATAN PENDIDIKAN');if(await first.locator('[data-field=gred]').inputValue()!=='DG14'||await first.locator('[data-field=gred] option:checked').textContent()!=='14')throw Error('Speaker numeric grade not mapped to matching Jawatan');
await first.locator('[data-field=jawatan]').selectOption('JURUTERA');if(await first.locator('[data-field=gred]').inputValue()!=='J14')throw Error('Speaker equivalent grade not retained');
await manual.locator('[data-component-select]').check();await group.getByRole('button',{name:'Padam Komponen Dipilih',exact:true}).click();
if(await group.locator('[data-subtotal]').textContent()!=='760.00')throw Error('Legacy Umum remove component');
await group.getByRole('button',{name:'Batal Padam Komponen',exact:true}).click();
if(await group.locator('[data-subtotal]').getAttribute('data-exact')!=='3229.134'||await group.locator('[data-subtotal]').textContent()!=='3,229.13')throw Error('Legacy Umum exact subtotal');
await manual.locator('.money-exact summary').first().click();await page.screenshot({path:'storage/app/ui-qa/umum-grouped-exact-expanded.png',fullPage:true});
let payload;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.komponen.0.gred':['Semak gred komponen.']}})});});await group.locator('summary').first().click();await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForSelector('[aria-invalid=true]');
if(!await group.evaluate(el=>el.open)||!await page.getByRole('button',{name:'Simpan Draf',exact:true}).isEnabled()||!await first.locator('[data-field=gred][aria-invalid=true]').evaluate(el=>document.activeElement===el))throw Error('Umum nested error/recovery');if(payload.rekod.length!==1||payload.rekod[0].komponen.length!==3||payload.rekod[0].komponen[0].kadar!==null||payload.rekod[0].komponen[0].nama!=='AHMAD'||payload.rekod[0].komponen[0].gred!=='J14'||payload.rekod[0].komponen[1].nama!==null||payload.rekod[0].komponen[2].kadar!=='1234.567'||payload.rekod[0].komponen.some(c=>'tujuan'in c||'payment_grade'in c||'unit'in c))throw Error('Umum grouped source payload');
for(const width of [1440,390]){await page.setViewportSize({width,height:900});await group.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollLeft=el.scrollWidth/2);await page.screenshot({path:'storage/app/ui-qa/umum-grouped-validation-'+width+'.png',fullPage:true});}await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.fulfill({status:409,contentType:'application/json',body:'{}'}));await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-pakej-error]').textContent.includes('telah berubah'));await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.abort());await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-pakej-error]').textContent.includes('Sambungan gagal'));await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
let release;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>new Promise(resolve=>{release=()=>route.fulfill({status:503,contentType:'application/json',body:'{}'}).then(resolve);}));await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-pakej-grid]').hasAttribute('data-submitting'));if(!await first.locator('[data-field=bil_unit]').isDisabled())throw Error('Umum pending edits not locked');for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.screenshot({path:'storage/app/ui-qa/umum-grouped-saving-'+width+'.png',fullPage:true});}await release();await page.waitForFunction(()=>!document.querySelector('[data-pakej-grid]').hasAttribute('data-submitting'));await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
}

for(const width of [1440,390]){
 await page.setViewportSize({width,height:900});
 await page.goto('http://127.0.0.1:4173/umum-standalone-empty.html');
 const grid=page.locator('[data-anggaran-grid]');
 await grid.locator('[data-grid-add-count]').fill('1');
 await grid.locator('[data-grid-add]').click();
 const row=grid.locator('[data-grid-body] tr').first();
 await row.locator('[data-field=tujuan]').fill('Percetakan untuk mesyuarat');
 await row.locator('[data-field=kategori1]').selectOption('Keraian, Hospitaliti, Honorarium dll.');
 await row.locator('[data-field=kategori2]').selectOption('Percetakan (Banner)');
 await row.locator('[data-field=bil_unit]').fill('2');
 if(await row.locator('[data-field=tarikh_mula], [data-field=tarikh_tamat]').count()
    || await row.locator('[data-field=kategori2] option[value="Makan Minum (Program)"]').count()
    || !await row.locator('[data-field=kategori2] option[value=Dobi]').count()
    || await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Umum standalone fields or layout');
 await page.screenshot({path:'storage/app/ui-qa/umum-standalone-'+width+'.png',fullPage:true});
}

for(const width of [1440,390]){
 await page.setViewportSize({width,height:900});
 await page.goto('http://127.0.0.1:4173/umum-speaker-no-name.html');
 const row=page.locator('.pakej-activity tbody tr').first(),field=name=>row.locator('[data-field='+name+']');
 if(await field('nama').count()||await row.locator('[data-component-amount]').textContent()!=='600.00')throw Error('Unnamed speaker incomplete');
 await field('jawatan').selectOption('');
 if(!await field('gred').isDisabled()||await field('gred').locator('option[value=""]').textContent()!=='Pilih Jawatan dahulu')throw Error('Speaker grade placeholder');
 await field('jawatan').selectOption('JURUTERA');
 if(await field('gred').inputValue()!==''||!await field('gred').locator('option[value="J14"]').count())throw Error('Speaker ambiguous grade');
 await field('gred').selectOption('J14');
 if(await field('gred').locator('option:checked').textContent()!=='14'||await row.locator('[data-component-amount]').textContent()!=='600.00'||await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Unnamed speaker calculation or layout');
 await row.locator('[data-field=gred]').scrollIntoViewIfNeeded();
 await page.screenshot({path:'storage/app/ui-qa/umum-speaker-no-name-'+width+'.png',fullPage:true});
}
for(const fixture of ['meter-empty','meter-populated','meter-partial','meter-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');await page.locator('[data-anggaran-grid]').waitFor();
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Meter page overflow '+fixture);
  for(const side of ['left','right']){
   await page.locator('.anggaran-grid-scroll').evaluate((el,side)=>el.scrollLeft=side==='left'?0:el.scrollWidth,side);
   await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+side+'.png',fullPage:true});
  }
  if(fixture==='meter-readonly'&&await page.getByRole('button',{name:'Simpan Draf',exact:true}).count())throw Error('Meter readonly save');
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/meter-empty.html');
if(await page.locator('[data-grid-add], [data-grid-copy]').count())throw Error('Meter permits direct row generation');
await page.goto('http://127.0.0.1:4173/meter-populated.html');
{
 const row=page.locator('[data-grid-body] tr').first(),field=key=>row.locator('[data-field="'+key+'"]');
 await field('tempat_bertugas_id').selectOption({index:1});await field('kategori1').selectOption('Berwarna');
 await field('tarikh_mula').fill('2028-01-01');await field('tarikh_tamat').fill('2028-12-31');
 await field('tarikh_mula_kontrak').fill('2026-02-01');await field('tarikh_tamat_kontrak').fill('2030-01-31');
 await field('bil_unit').fill('12000');await field('kadar').focus();await field('kadar').fill('0.03');if(await field('bil_bulan').count()||await row.locator('[data-output=bil_bulan]').textContent()!=='12')throw Error('Meter months not derived output');
 if(await row.locator('[data-output=tempoh]').textContent()!=='1 tahun'||await row.locator('[data-output=tempoh_kontrak]').textContent()!=='4 tahun')throw Error('Meter contract duration mismatch');
 if(await row.locator('[data-output=preview]').textContent()!=='4,320.00')throw Error('Meter monthly copy formula');
 for(const [start,end,expected] of [
 ['2028-02-29','2028-02-29','1 hari'],
 ['2028-02-01','2028-02-29','1 bulan'],
 ['2028-01-31','2028-02-28','1 bulan'],
 ['2028-01-31','2028-02-29','1 bulan, 1 hari'],
 ['2028-02-29','2029-02-28','1 tahun, 1 hari'],
 ['9999-12-31','9999-12-31','1 hari']
 ]){
  await field('tarikh_mula_kontrak').fill(start);await field('tarikh_tamat_kontrak').fill(end);
  if(await row.locator('[data-output=tempoh_kontrak]').textContent()!==expected)throw Error('Meter calendar boundary '+start+' / '+end);
  if(await row.locator('[data-output=bil_bulan]').textContent()!=='12'||await row.locator('[data-output=preview]').textContent()!=='4,320.00')throw Error('Overall meter contract changed chargeable months');
 }
 await field('tarikh_mula_kontrak').fill('2026-02-01');await field('tarikh_tamat_kontrak').fill('2030-01-31');
 await field('kategori1').selectOption('Hitam dan Putih');if(await field('kadar').inputValue()!=='0.03')throw Error('Meter user rate lost across type change');
 await field('kadar').focus();await field('kadar').fill('0.012345');await field('bil_unit').fill('12345.6');await field('tarikh_tamat').fill('2028-07-31');if(await row.locator('[data-output=bil_bulan]').textContent()!=='7')throw Error('Meter current contract months stale');
 if(await row.locator('[data-output=preview]').getAttribute('data-exact')!=='1066.845024'||await row.locator('[data-output=preview]').textContent()!=='1,066.85')throw Error('Meter exact precision');
 await field('kadar').focus();if(await field('kadar').inputValue()!=='0.012345')throw Error('Meter exact edit value lost');await field('lokasi').fill('Bilik Cetak');
 if(await page.locator('[data-grid-add], [data-grid-copy]').count())throw Error('Legacy meter editing permits direct row generation');
 let payload;
 await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.kadar':['Semak kadar sesalinan.']}})});});
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Semak kadar'));
 if(payload.rekod[0].kadar!=='0.012345'||'bil_bulan' in payload.rekod[0]||payload.rekod.length!==1||'tempoh' in payload.rekod[0]||'tempoh_kontrak' in payload.rekod[0]||'preview' in payload.rekod[0])throw Error('Meter source payload drift');
 if(await field('kadar').getAttribute('aria-invalid')!=='true')throw Error('Meter nested field error missing');
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.evaluate(()=>window.scrollTo(0,0));await page.locator('.anggaran-grid-scroll').evaluate(el=>el.scrollLeft=el.scrollWidth);
  await page.screenshot({path:'storage/app/ui-qa/meter-validation-'+width+'.png',fullPage:true});
 }
 await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
 await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.fulfill({status:409,contentType:'application/json',body:'{}'}));
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));
 if(await field('kadar').inputValue()!=='0.01')throw Error('Meter retry lost formatted input');
 await field('kadar').focus();if(await field('kadar').inputValue()!=='0.012345')throw Error('Meter retry lost exact input');
 await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
 await field('kadar').fill('');await field('bil_unit').focus();if(await row.locator('[data-output=preview]').textContent()!=='—')throw Error('Meter missing rate assumed');
}


for(const fixture of ['rental-empty','rental-populated','rental-partial','rental-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');await page.locator('[data-anggaran-grid]').waitFor();
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Rental page overflow '+fixture);
  for(const side of ['left','right']){
   await page.locator('.anggaran-grid-scroll').evaluate((el,side)=>el.scrollLeft=side==='left'?0:el.scrollWidth,side);
   await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+side+'.png',fullPage:true});
  }
  if(fixture==='rental-readonly'&&await page.getByRole('button',{name:'Simpan Draf',exact:true}).count())throw Error('Rental readonly save');
 }
}
for (const [fixture, count] of [['rental-empty', 1], ['rental-populated', 1], ['rental-populated', 5]]) {
    for (const width of [1440, 390]) {
        const focusPage = await browser.newPage({viewport: {width, height: 900}});
        try {
            const writes = [];
            focusPage.on('request', request => {
                if (!['GET', 'HEAD'].includes(request.method())) writes.push(request.method());
            });
            await focusPage.goto('http://127.0.0.1:4173/' + fixture + '.html');
            const gridRows = focusPage.locator('[data-grid-body] tr');
            const snapshot = () => gridRows.evaluateAll(rows => rows.map(row => ({
                key: row.dataset.key,
                fields: Array.from(row.querySelectorAll('[data-field]'), field => [field.dataset.field, field.value]),
            })));
            const existing = await snapshot();
            await focusPage.locator('[data-grid-add-count]').fill(String(count));
            await focusPage.locator('[data-grid-add]').press('Enter');
            const added = await snapshot();
            const context = fixture + ' at ' + width + 'px with ' + count + ' new row(s)';
            if (added.length !== existing.length + count) throw Error('Tambah Baris row count changed: ' + context);
            if (JSON.stringify(added.slice(0, existing.length)) !== JSON.stringify(existing)) {
                throw Error('Tambah Baris changed existing draft rows: ' + context);
            }
            const firstInput = gridRows.nth(existing.length).locator('[data-field]:not(:disabled):not([readonly])').first();
            if (!await firstInput.evaluate(field => field === document.activeElement)) {
                throw Error('Tambah Baris did not focus the first editable field of the first new row: ' + context);
            }
            await focusPage.reload();
            if (writes.length || JSON.stringify(await snapshot()) !== JSON.stringify(existing)) {
                throw Error('Tambah Baris persisted changes without Simpan Draf: ' + context);
            }
        } finally {
            await focusPage.close();
        }
    }
}
for (const width of [1440,390]) {
 await page.setViewportSize({width,height:900});
 await page.goto('http://127.0.0.1:4173/rental-empty.html');
 await page.locator('[data-grid-add-count]').fill('1');
 await page.locator('[data-grid-add]').click();
 const row=page.locator('[data-grid-body] tr').first(),field=key=>row.locator('[data-field='+key+']');
 const amount=row.locator('[data-output=preview]'),duration=row.locator('[data-output=tempoh]');
 async function assertRentalRowAlignment(contracted) {
  const layout=await row.evaluate(tr=>{
   const controls=[...tr.querySelectorAll('[data-field]')].filter(field=>field.getClientRects().length);
   return {
    tops: controls.map(field=>field.getBoundingClientRect().top),
    notes: [...tr.querySelectorAll('.grid-field-context')].map(note=>({
     field:note.previousElementSibling?.dataset.field,
     below:note.previousElementSibling && note.getBoundingClientRect().top>=note.previousElementSibling.getBoundingClientRect().bottom
    }))
   };
  });
  if(layout.tops.length<4||Math.max(...layout.tops)-Math.min(...layout.tops)>1)
   throw Error('Sewaan Umum input row is not top-aligned at '+width+'px');
  if(contracted ? layout.notes.map(note=>note.field).join(',')!=='tarikh_mula,tarikh_tamat,kadar'||layout.notes.some(note=>!note.below) : layout.notes.length!==0)
   throw Error('Sewaan Umum contextual notes are misplaced at '+width+'px');
 }
 await field('tempat_bertugas_id').selectOption({index:1});
 await field('tujuan').fill('Sewaan Dewan Mesyuarat');
 await field('kategori1').selectOption('Berkontrak');
 await field('kategori2').selectOption('Pelbagai');
 await field('kategori3').selectOption('Dewan (Venue)');
 await field('tarikh_mula').fill('2028-01-01');
 await field('tarikh_tamat').fill('2028-08-31');
 await field('bil_unit').fill('2');
 await field('kadar').focus();
 await field('kadar').fill('100');
 if(await amount.textContent()!=='1,600.00'||await duration.textContent()!=='8 bulan'||await field('bil_bulan').count())
  throw Error('Sewaan Umum monthly calculation');
 if(!(await field('tarikh_mula').getAttribute('aria-label')).startsWith('Tarikh Mula Kontrak')
    ||!(await field('kadar').getAttribute('aria-label')).startsWith('Kadar Bulanan'))throw Error('Monthly labels missing');
 await assertRentalRowAlignment(true);
 await field('tarikh_tamat').fill('2028-09-05');
 const action='**/bida-peruntukan/**/anggaran/**/jadual';
 let writes=0,payload;
 await page.route(action,async route=>{
  writes++;
  payload=route.request().postDataJSON();
  await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.kategori3':['Semak Jenis Peralatan.']}})});
 });
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();
 if(writes!==0||await field('tarikh_tamat').getAttribute('aria-invalid')!=='true'||await amount.textContent()!=='—')
  throw Error('Partial contract accepted by browser');
 await assertRentalRowAlignment(true);
 await field('kategori1').selectOption('Tidak Berkontrak');
 if(await field('kategori2').inputValue()!==''||await field('kategori3').inputValue()!==''
    ||!(await field('tarikh_mula').getAttribute('aria-label')).startsWith('Tarikh Mula baris'))
  throw Error('Rental category switch lost relevant dates or kept old equipment');
 await field('kategori2').selectOption('Tanah');
 if(await field('kategori3').count())throw Error('Rental invented land type');
 for(const [end,length] of [['2028-01-03','3 hari'],['2028-01-05','5 hari']]){
  await field('tarikh_tamat').fill(end);
  if(await amount.textContent()!=='200.00'||await duration.textContent()!==length)throw Error('Quote changed with rental duration');
  await assertRentalRowAlignment(false);
 }
 await field('kategori2').selectOption('Alat Kelengkapan Penyiaran');
 await field('kategori3').selectOption('Alat Kelengkapan Penyiaran');
 await field('kategori1').selectOption('Berkontrak');
 const choices=await field('kategori2').locator('option').allTextContents();
 if(!choices.includes('Sewa Alat Kelengkapan Penyiaran')||choices.includes('Alat Kelengkapan Penyiaran'))
  throw Error('Rental broadcast labels merged');
 await field('kategori2').selectOption('Sewa Alat Kelengkapan Penyiaran');
 await field('kategori3').selectOption('Alat Kelengkapan Penyiaran');
 await field('tarikh_tamat').fill('2028-03-31');
 await field('kadar').focus();
 await field('kadar').fill('1234.567');
 if(await amount.getAttribute('data-exact')!=='7407.402'||await amount.textContent()!=='7,407.40')
  throw Error('Rental exact amount lost');
 await row.locator('[data-row-select]').check();
 await page.locator('[data-grid-copy]').click();
 const copy=page.locator('[data-grid-body] tr').nth(1);
 await copy.locator('[data-field=tarikh_tamat]').fill('2028-05-31');
 if(await field('tarikh_tamat').inputValue()!=='2028-03-31')throw Error('Rental copy altered original dates');
 await copy.locator('[data-row-select]').check();
 await page.locator('[data-grid-remove]').click();
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();
 await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Semak Jenis'));
 if(writes!==1||payload.rekod[0].kadar!=='1234.567'||'bil_bulan' in payload.rekod[0]||
    'tempoh' in payload.rekod[0]||await field('kategori3').getAttribute('aria-invalid')!=='true')
  throw Error('Rental source or error association drift');
 await page.unroute(action);
 await amount.evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));
 await page.screenshot({path:'storage/app/ui-qa/rental-exact-'+width+'.png',fullPage:true});
 await page.goto('http://127.0.0.1:4173/rental-history.html');
 if(await amount.textContent()!=='1,200.00'||!(await duration.textContent()).includes('Kiraan tersimpan: 6 bulan'))
  throw Error('Historical rental was silently repriced');
 await field('tujuan').fill('Tajuk baharu sahaja');
 if(await amount.textContent()!=='1,200.00')throw Error('Historical rental metadata edit repriced row');
 await page.goto('http://127.0.0.1:4173/rental-programme-mixed.html');
 await page.locator('[data-grid-add-count]').fill('1');
 await page.locator('[data-grid-add]').click();
 const blankRental=page.locator('[data-grid-body] tr').nth(1);
 const chooser=blankRental.getByRole('combobox',{name:'Pilih Program/ Aktiviti',exact:true});
 const manualPurpose=blankRental.locator('[data-field=tujuan]');
 await manualPurpose.fill('Tujuan ujian manual');
 if(await manualPurpose.inputValue()!=='Tujuan ujian manual')throw Error('Manual rental purpose lost');
 const geometry=await row.evaluate(tr=>{
  const contentBox=el=>{
   const r=el.getBoundingClientRect(),s=getComputedStyle(el);
   return {
    left:r.left+parseFloat(s.paddingLeft)+parseFloat(s.borderLeftWidth),
    inset:r.top-el.closest('td').getBoundingClientRect().top+parseFloat(s.paddingTop)+parseFloat(s.borderTopWidth)
   };
  };
  const blank=tr.nextElementSibling,origins=['tempat_bertugas_id','tujuan'].map(key=>[
   contentBox(tr.querySelector('[data-linked-field='+key+']')),contentBox(blank.querySelector('[data-field='+key+']'))
  ]);
  const box=(parent,selector)=>parent.querySelector(selector).getBoundingClientRect();
  const start=box(tr,'[data-field=tarikh_mula]'),end=box(tr,'[data-field=tarikh_tamat]');
  return {origins,dates:[start.top,end.top],
   purpose:box(blank,'[data-field=tujuan]').top,peer:box(blank,'[data-field=tempat_bertugas_id]').top,
   chooser:box(blank,'.grid-programme-picker').top,purposeBottom:box(blank,'[data-field=tujuan]').bottom};
 });
 if(geometry.origins.some(([linked,input])=>Math.abs(linked.left-input.left)>1||Math.abs(linked.inset-input.inset)>1)
    ||Math.abs(geometry.dates[0]-geometry.dates[1])>1
    ||Math.abs(geometry.purpose-geometry.peer)>1||geometry.chooser<=geometry.purposeBottom)
  throw Error('Programme-linked rental alignment at '+width+'px: '+JSON.stringify(geometry));
 await chooser.selectOption({label:'Program Ujian Sewaan'});
 if(await blankRental.locator('[data-linked-field=tujuan]').textContent()!=='Program Ujian Sewaan'
    ||await blankRental.locator('[data-field=tujuan]').count()||await blankRental.locator('[data-field=tempat_bertugas_id]').count()
    ||await blankRental.locator('[data-linked-field=kategori1]').textContent()!=='Tidak Berkontrak'
    ||await blankRental.locator('[data-field=kategori1]').count()
    ||await blankRental.locator('[data-field=tarikh_mula]').inputValue()!=='2028-02-28'
    ||await blankRental.locator('[data-field=tarikh_tamat]').inputValue()!=='2028-03-01')
  throw Error('Programme selection did not initialise a locked non-contract rental');
 await page.goto('http://127.0.0.1:4173/rental-programme.html');
 if(await row.locator('[data-linked-field=kategori1]').textContent()!=='Tidak Berkontrak'
    ||await field('tarikh_mula').inputValue()!=='2028-02-28'||await field('tarikh_tamat').inputValue()!=='2028-03-01'
    ||await row.getByRole('button',{name:'Guna Tarikh Program'}).count())
  throw Error('Generated programme rental does not show the non-contract default and editable dates');
 await field('tarikh_tamat').fill('2028-03-02');
 if(await field('tarikh_tamat').inputValue()!=='2028-03-02')throw Error('Programme rental dates became read-only');
}

for(const fixture of ['fotostat-empty','fotostat-populated','fotostat-linked-meter','fotostat-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');await page.locator('[data-anggaran-grid]').waitFor();
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Fotostat overflow '+fixture);
  for(const side of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluate((el,side)=>el.scrollLeft=side==='left'?0:el.scrollWidth,side);await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+side+'.png',fullPage:true});}
 }
}
for(const fixture of ['fotostat-activation','fotostat-links-empty','fotostat-deactivate','fotostat-link-review']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Fotostat review overflow '+fixture);
  await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'.png',fullPage:true});
 }
}

for (const width of [1440, 390]) {
 await page.setViewportSize({width,height:900});
 await page.goto('http://127.0.0.1:4173/fotostat-populated.html');
 const row=page.locator('[data-grid-body] tr').first(),field=key=>row.locator('[data-field='+key+']');
 const duration=row.locator('[data-output=tempoh]'),preview=row.locator('[data-output=preview]');
 if(await field('bil_bulan').count())throw Error('Rental still exposes editable months');
 await field('kadar').focus();
 await field('kadar').fill('100');
 await field('tarikh_tamat').fill('2028-08-31');
 if(await duration.textContent()!=='8 bulan'||await preview.textContent()!=='1,600.00')throw Error('Rental whole-month preview');
 await field('tarikh_tamat_kontrak').fill('2031-01-31');
 if(await preview.textContent()!=='1,600.00')throw Error('Overall contract changed rental amount');
 await field('tarikh_tamat').fill('2028-09-05');
 if(!(await duration.textContent()).includes('Kontrak Semasa mesti meliputi bulan kalendar penuh.')||await preview.textContent()!=='—')
  throw Error('Partial rental period still has a preview');
 await page.goto('http://127.0.0.1:4173/fotostat-historical.html');
 if(await preview.textContent()!=='1,400.00'||!(await duration.textContent()).includes('Kiraan tersimpan: 7 bulan'))
  throw Error('Historical rental was silently recalculated');
 await page.locator('[data-grid-add-count]').fill('1');
 await page.locator('[data-grid-add]').click();
 await page.locator('[data-grid-body] tr').nth(1).locator('[data-field=kategori1]').selectOption('Berwarna');
 let payload;
 const route='**/bida-peruntukan/**/anggaran/**/jadual';
 await page.route(route, async request=>{
  payload=request.request().postDataJSON();
  await request.fulfill({status:409,contentType:'application/json',body:'{}'});
 });
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();
 await page.locator('[data-grid-error]').waitFor();
 await page.unroute(route);
 if(payload?.rekod.length!==1||'butiran_id' in payload.rekod[0]||'bil_bulan' in payload.rekod[0])
  throw Error('Adding another rental attempts to overwrite the historical rental');
}

await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/fotostat-linked-meter.html');
{
 const row=page.locator('[data-grid-body] tr').first();
 for(const key of ['tempat_bertugas_id','kategori1','nama','lokasi','tarikh_mula','tarikh_tamat','tarikh_mula_kontrak','tarikh_tamat_kontrak'])if(await row.locator('[data-field='+key+']').count())throw Error('Linked meter shared input editable '+key);
 if(!await row.getByText('Pembekal Contoh Sdn. Bhd.',{exact:true}).count())throw Error('Linked meter company name is missing');
 if(await row.locator('[data-row-select]').count())throw Error('Linked meter independently selectable');
 if(await row.locator('[data-output=preview]').textContent()!=='2,160.00'||await row.locator('[data-output=bil_bulan]').textContent()!=='6'||await row.locator('[data-field=bil_bulan]').count())throw Error('Linked meter financial preview');
 await row.locator('[data-field=kadar]').focus();await row.locator('[data-field=kadar]').fill('0.012345');
 if(await row.locator('[data-output=preview]').getAttribute('data-exact')!=='888.84')throw Error('Linked meter exact rate independent');
}
await page.goto('http://127.0.0.1:4173/fotostat-populated.html');
{
 const row=page.locator('[data-grid-body] tr').first();await row.locator('[data-row-select]').check();await page.locator('[data-grid-remove]').click();
 let message='',payload;page.removeAllListeners('dialog');page.once('dialog',async d=>{message=d.message();await d.accept();});
 await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:409,contentType:'application/json',body:'{}'});});
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));
 if(!message.includes('Bacaan Meter #')||!message.includes('12000')||!message.includes('0.03'))throw Error('Paired deletion does not disclose meter values');
 if(!payload.padam[0].sahkan_meter||!Number.isInteger(payload.padam[0].semakan_meter))throw Error('Paired deletion revision missing');
 await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
}

// Pertukaran uses the shared grid with source-only component/reference selection.
for(const fixture of ['pertukaran-empty','pertukaran-populated','pertukaran-partial','pertukaran-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');await page.locator('[data-anggaran-grid]').waitFor();
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Pertukaran page overflow '+fixture);
  for(const side of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluate((el,side)=>el.scrollLeft=side==='left'?0:el.scrollWidth,side);await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+side+'.png',fullPage:true});}
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/pertukaran-populated.html');
{
 const row=()=>page.locator('[data-grid-body] tr').first(),field=k=>row().locator('[data-field='+k+']');
 if(await row().locator('[data-output=preview]').textContent()!=='4,320.00')throw Error('Pertukaran mileage preview');
 if(await field('kadar').getAttribute('readonly')===null)throw Error('Pertukaran fixed rate editable');
 await field('komponen').selectOption('Tambang Pengangkutan Awam');await field('padanan').selectOption('Semenanjung/ Sabah/ Sarawak/ WP Labuan');
 if(await row().locator('[data-output=preview]').textContent()!=='1.00'||await field('jarak').count())throw Error('Pertukaran public fare multiplier');
 await field('kategori1').selectOption('Berpindah Rumah');await field('kategori2').selectOption('Bujang');await field('kategori3').selectOption('Tambang Perjalanan');
 await field('komponen').selectOption('Bayaran Kapal Terbang');await field('padanan').selectOption('Semenanjung/ Sabah/ Sarawak/ WP Labuan');
 if(await row().locator('[data-output=preview]').textContent()!=='—')throw Error('Pertukaran blank rate assumed zero');
 await field('kadar').focus();await field('kadar').fill('4320.12345');await field('nama').focus();
 if(await row().locator('[data-output=preview]').textContent()!=='4,320.12'||await row().locator('[data-output=preview]').getAttribute('data-exact')!=='4320.12345')throw Error('Pertukaran manual precision');
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await row().locator('[data-output=preview]').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await row().locator('[data-output=preview]').locator('..').locator('details').evaluate(el=>el.open=true);
  await page.screenshot({path:'storage/app/ui-qa/pertukaran-exact-'+width+'.png',fullPage:true});
 }
 await field('komponen').selectOption('Bayaran Tambang Kereta Api');await field('padanan').selectOption('Semenanjung/ Sabah/ Sarawak/ WP Labuan');
 if(await field('kadar').inputValue()!==''||await row().locator('[data-output=preview]').textContent()!=='—')throw Error('Pertukaran stale rate after component change');
 await field('kadar').focus();await field('kadar').fill('1234.567');await field('nama').focus();
 let payload;
 await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.kadar':['Semak kadar tuntutan.']}})});});
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Semak kadar tuntutan'));
 if(payload.rekod[0].kadar!=='1234.567'||payload.rekod[0].jarak!==null||'tujuan' in payload.rekod[0]||'preview' in payload.rekod[0]||'lokasi' in payload.rekod[0])throw Error('Pertukaran source payload');
 if(await field('kadar').getAttribute('aria-invalid')!=='true')throw Error('Pertukaran rate validation missing');
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await field('kadar').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await page.screenshot({path:'storage/app/ui-qa/pertukaran-validation-'+width+'.png',fullPage:true});
 }
 await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
 await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.fulfill({status:409,contentType:'application/json',body:'{}'}));
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));
 await field('kadar').focus();if(await field('kadar').inputValue()!=='1234.567')throw Error('Pertukaran stale recovery lost source');
 await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
 await row().locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();
 if(await page.locator('[data-grid-body] tr').count()!==4)throw Error('Pertukaran copy missing');
 const copy=page.locator('[data-grid-body] tr').last();await copy.locator('[data-field=kadar]').focus();await copy.locator('[data-field=kadar]').fill('99');if(await field('kadar').inputValue()==='99')throw Error('Pertukaran copy shares financial values');
 await copy.locator('[data-row-select]').check();await page.locator('[data-grid-remove]').click();if(await page.locator('[data-grid-body] tr').count()!==3)throw Error('Pertukaran remove copy');
}
for(const fixture of ['pengangkutan-empty','pengangkutan-populated','pengangkutan-partial','pengangkutan-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');await page.locator('[data-anggaran-grid]').waitFor();
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('OS22000 page overflow '+fixture);
  for(const side of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluate((el,side)=>el.scrollLeft=side==='left'?0:el.scrollWidth,side);await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+side+'.png',fullPage:true});}
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/pengangkutan-populated.html');
if ((await page.locator('.anggaran-grid thead th').allTextContents()).map(text=>text.trim()).join('|').includes('|Kategori|Tujuan|') === false) throw Error('OS22000 category and purpose order');
{
 const row=()=>page.locator('[data-grid-body] tr').first(),field=k=>row().locator('[data-field='+k+']');
 if(await row().locator('[data-output=preview]').textContent()!=='350.00'||await field('kadar').getAttribute('readonly')===null)throw Error('OS22000 fixed lookup');
 await field('kategori1').selectOption('Pengangkutan Barang');
 for(const key of ['nama','jawatan','gred','kategori2','kategori3','lokasi'])if(await field(key).count())throw Error('OS22000 inactive goods field '+key);
 if(await row().locator('[data-output=preview]').textContent()!=='—')throw Error('OS22000 invented blank amount');
 await field('kadar').focus();await field('kadar').fill('4320.12345');await field('tujuan').focus();
 if(await row().locator('[data-output=preview]').textContent()!=='—')throw Error('OS22000 missing purpose preview');
 await field('tujuan').fill('Pengangkutan Bahan Pejabat');
 if(await row().locator('[data-output=preview]').getAttribute('data-exact')!=='4320.12345'||await row().locator('[data-output=preview]').textContent()!=='4,320.12')throw Error('OS22000 exact manual amount');
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await row().locator('[data-output=preview]').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await row().locator('[data-output=preview]').locator('..').locator('details').evaluate(el=>el.open=true);
  await page.screenshot({path:'storage/app/ui-qa/pengangkutan-exact-'+width+'.png',fullPage:true});
 }
 let payload;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.kadar':['Semak kadar pengangkutan.']}})});});
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Semak kadar pengangkutan'));
 if(payload.rekod[0].kadar!=='4320.12345'||payload.rekod[0].nama!==null||payload.rekod[0].lokasi!==null||payload.rekod[0].kategori2!==null||'jarak' in payload.rekod[0]||'preview' in payload.rekod[0])throw Error('OS22000 inactive payload leakage');
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await field('kadar').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await page.screenshot({path:'storage/app/ui-qa/pengangkutan-validation-'+width+'.png',fullPage:true});
 }
 await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.fulfill({status:409,contentType:'application/json',body:'{}'}));
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));await field('kadar').focus();if(await field('kadar').inputValue()!=='4320.12345')throw Error('OS22000 stale error loses source');await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
 await field('kategori1').selectOption('Pertukaran/ Penempatan');if(await field('tujuan').count())throw Error('OS22000 goods purpose resurrected');
 const metadata=JSON.parse(await page.locator('[data-anggaran-grid]').getAttribute('data-columns'));const jobs=metadata.find(c=>c.key==='gred').valuesByParent;const job=Object.keys(jobs).find(j=>jobs[j].includes('DG9'));
 await field('jawatan').selectOption(job);await field('gred').selectOption('DG9');await field('nama').fill('Pegawai Baharu');await field('kategori2').selectOption('Keluarga');await field('kategori3').selectOption('Elaun Berpindah');await field('lokasi').selectOption('Sabah/ Sarawak/ WP Labuan');
 if(await row().locator('[data-output=preview]').textContent()!=='1,444.00')throw Error('OS22000 dependent fixed amount');
 if(await field('gred').locator('option[value=DG11]').count())throw Error('OS22000 invented personnel grade');
 const vuJob=Object.keys(jobs).find(j=>jobs[j].includes('VU7'));await field('jawatan').selectOption(vuJob);await field('gred').selectOption('VU7');if(await field('kadar').count()||await row().locator('[data-output=preview]').textContent()!=='—')throw Error('OS22000 fabricated special grade match');
 await field('jawatan').selectOption(job);await field('gred').selectOption('DG9');await field('kategori3').selectOption('Tambang Pengangkutan Barang');
 if(await field('lokasi').locator('option').count()!==2)throw Error('OS22000 fabricated Sabah freight reference');
 await field('lokasi').selectOption('Semenanjung');await field('kadar').focus();await field('kadar').fill('125.123');await field('nama').focus();if(await row().locator('[data-output=preview]').getAttribute('data-exact')!=='125.123')throw Error('OS22000 blank matched reference mode');
 await row().locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();const copy=page.locator('[data-grid-body] tr').last();await copy.locator('[data-field=kadar]').focus();await copy.locator('[data-field=kadar]').fill('99');if(await field('kadar').inputValue()==='99')throw Error('OS22000 copied source shared');const beforeRemove=await page.locator('[data-grid-body] tr').count();await copy.locator('[data-row-select]').check();await page.locator('[data-grid-remove]').click();if(await page.locator('[data-grid-body] tr').count()!==beforeRemove-1)throw Error('Travel copied row not removed');
}
for(const fixture of ['raw-empty','raw-populated','raw-partial','raw-readonly','raw-bulk-empty','raw-bulk-populated','raw-bulk-partial','raw-bulk-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');await page.locator('[data-anggaran-grid]').waitFor();
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Raw material overflow '+fixture);
  for(const side of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluate((el,side)=>el.scrollLeft=side==='left'?0:el.scrollWidth,side);await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+side+'.png',fullPage:true});}
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/raw-bulk-populated.html');
{
 const row=()=>page.locator('[data-grid-body] tr').first(),field=k=>row().locator('[data-field='+k+']');
 if(await row().locator('[data-output=preview]').textContent()!=='4,320.00'||await row().locator('[data-output=unit]').textContent()!=='Liter'||await field('bil_unit').getAttribute('aria-label').then(t=>!t.startsWith('Bil. Liter')))throw Error('Pukal reference/unit/formula');
 if(await field('kategori1').locator('option').count()!==3||await field('kadar').count())throw Error('Unified Pukal reference boundary');
 await field('bil_unit').fill('1.23456789');if(await row().locator('[data-output=preview]').getAttribute('data-exact')!=='177.77777616')throw Error('Pukal exact four-factor amount');
 await field('bil_bulan').fill('');if(await row().locator('[data-output=preview]').textContent()!=='—')throw Error('Pukal missing months assumed');
 await field('bil_bulan').fill('12');await field('kategori2').selectOption('Diesel');if(await field('kategori3').inputValue()!=='')throw Error('Pukal dependent choice not cleared');await field('kategori3').selectOption('Bas');if(await row().locator('[data-output=kadar]').textContent()!=='5.00')throw Error('Pukal planning diesel rate');
}
await page.goto('http://127.0.0.1:4173/raw-populated.html');
if (await page.getByRole('columnheader', {name:'Asas Kadar', exact:true}).count()
    || await page.locator('[data-field=tujuan]').count()) throw Error('OS26000 hidden columns rendered');
{
 const row=()=>page.locator('[data-grid-body] tr').first(),field=k=>row().locator('[data-field='+k+']');
 if(await row().locator('[data-output=preview]').textContent()!=='30.00'||await field('kekerapan').count()||await field('bil_bulan').count()||await field('kadar').count())throw Error('Bukan Pukal two-factor boundary');
 await field('kategori2').selectOption('Alat Ganti Kenderaan');await field('kategori3').selectOption('Tyre Wax');await field('bil_unit').fill('288.00823');
 if(await row().locator('[data-output=unit]').textContent()!=='Botol'||!(await field('bil_unit').getAttribute('aria-label')).startsWith('Bil. Botol')||await row().locator('[data-output=preview]').getAttribute('data-exact')!=='4320.12345')throw Error('Bukan Pukal contextual quantity/exact amount');
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await row().locator('[data-output=preview]').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await row().locator('[data-output=preview]').locator('..').locator('details').evaluate(el=>el.open=true);await page.screenshot({path:'storage/app/ui-qa/raw-exact-'+width+'.png',fullPage:true});}
 let payload;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.bil_unit':['Semak kuantiti bekalan.']}})});});
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Semak kuantiti'));
 if(payload.rekod[0].tujuan!=='Bekalan Bengkel'||payload.rekod[0].bil_unit!=='288.00823'||payload.rekod[0].kekerapan!==null||payload.rekod[0].bil_bulan!==null||'kadar' in payload.rekod[0]||'unit' in payload.rekod[0]||'preview' in payload.rekod[0])throw Error('Raw source payload separation');
 if(await field('bil_unit').getAttribute('aria-invalid')!=='true')throw Error('Raw quantity cell error missing');
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await field('bil_unit').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await page.screenshot({path:'storage/app/ui-qa/raw-validation-'+width+'.png',fullPage:true});}
 await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.fulfill({status:409,contentType:'application/json',body:'{}'}));await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));if(await field('bil_unit').inputValue()!=='288.00823')throw Error('Raw stale response loses exact quantity');await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
 await row().locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();const copy=page.locator('[data-grid-body] tr').last();await copy.locator('[data-field=bil_unit]').fill('1');if(await field('bil_unit').inputValue()!=='288.00823')throw Error('Raw copy shares quantity');await copy.locator('[data-row-select]').check();await page.locator('[data-grid-remove]').click();
}
// Both paths live in the same editor; switching clears dependent categories and inactive multipliers.
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/raw-bulk-populated.html');
{
 const row=()=>page.locator('[data-grid-body] tr').first(),field=k=>row().locator('[data-field='+k+']');
 await field('kategori1').selectOption('Bukan Pukal');
 if(await field('kategori2').inputValue()!==''||await field('kategori3').inputValue()!==''||await field('kekerapan').count()||await field('bil_bulan').count())throw Error('OS26000 path switch leaks dependent values');
 await field('kategori2').selectOption('Alat Ganti Elektrik');await field('kategori3').selectOption('Lampu Kalimantang (LED)');
 if(await row().locator('[data-output=preview]').getAttribute('data-exact')!=='450')throw Error('OS26000 switch retains Pukal factors');
 await field('kategori1').selectOption('Pukal');await field('kategori2').selectOption('Petrol (RON95)');await field('kategori3').selectOption('Kereta');
 if(await field('kekerapan').inputValue()!==''||await field('bil_bulan').inputValue()!==''||await row().locator('[data-output=preview]').textContent()!=='—')throw Error('OS26000 inactive multipliers resurrected');
 let payload;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:409,contentType:'application/json',body:'{}'});});
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));
 if(payload.rekod[0].kekerapan!==null||payload.rekod[0].bil_bulan!==null)throw Error('OS26000 path switch payload contains stale multipliers');await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
}
for(const width of [1440,390]){
 await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/raw-one-card.html');
 if((await page.locator('body').textContent()).includes('Bahan Mentah Pukal'))throw Error('Obsolete OS26000 card visible');
 await page.screenshot({path:'storage/app/ui-qa/raw-one-card-'+width+'.png',fullPage:true});
 await page.goto('http://127.0.0.1:4173/raw-mixed.html');
 if(await page.locator('[data-grid-body] tr').count()!==2)throw Error('OS26000 mixed rows absent');
 for(const side of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluate((el,side)=>el.scrollLeft=side==='left'?0:el.scrollWidth,side);await page.screenshot({path:'storage/app/ui-qa/raw-mixed-'+width+'-'+side+'.png',fullPage:true});}
}

for(const fixture of ['office-empty','office-populated','office-partial','office-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');await page.locator('[data-anggaran-grid]').waitFor();
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Office supplies overflow '+fixture);
  for(const k of ['tarikh_mula','tarikh_tamat','kategori3','unit','kekerapan','bil_bulan','kadar'])if(await page.locator('[data-field='+k+']').count())throw Error('Office inactive/derived input '+k);
  for(const side of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluate((el,side)=>el.scrollLeft=side==='left'?0:el.scrollWidth,side);await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+side+'.png',fullPage:true});}
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/office-populated.html');
{
 const row=()=>page.locator('[data-grid-body] tr').first(),field=k=>row().locator('[data-field='+k+']');
 if(await field('tujuan').inputValue()!=='Operasi Pejabat')throw Error('Office standalone purpose default');
 if(await row().locator('[data-output=preview]').textContent()!=='280.00'||await field('kategori1').locator('option').count()!==5)throw Error('Office category/reference formula');
 await field('kategori1').selectOption('Alat Tulis Pejabat');if(await field('kategori2').inputValue()!==''||await row().locator('[data-output=preview]').textContent()!=='—')throw Error('Office dependent reset');
 await field('kategori2').selectOption('Klip Kertas Segitiga Saiz 31MM');if(await row().locator('[data-output=kadar]').textContent()!=='1.20')throw Error('Office approved clip duplicate rate');
 await field('bil_unit').fill('3600.102875');if(await row().locator('[data-output=preview]').getAttribute('data-exact')!=='4320.12345'||await row().locator('[data-output=preview]').textContent()!=='4,320.12')throw Error('Office exact quantity/reference amount');
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await row().locator('[data-output=preview]').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await row().locator('[data-output=preview]').locator('..').locator('details').evaluate(el=>el.open=true);await page.screenshot({path:'storage/app/ui-qa/office-exact-'+width+'.png',fullPage:true});}
 await field('kategori2').selectOption('Tali Pengikat Rafia Saiz 100 Meter');if(await row().locator('[data-output=kadar]').textContent()!=='36.00')throw Error('Office approved rafia duplicate rate');
 await field('kategori2').selectOption('Klip Kertas Segitiga Saiz 31MM');
 let payload;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.bil_unit':['Semak bilangan unit.']}})});});
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Semak bilangan'));
 if(payload.rekod[0].bil_unit!=='3600.102875'||payload.rekod[0].tujuan!=='Operasi Pejabat'||Object.keys(payload.rekod[0]).some(k=>['kadar','unit','tarikh_mula','tarikh_tamat','kategori3','kekerapan','bil_bulan','preview'].includes(k)))throw Error('Office source payload separation');
 if(await field('bil_unit').getAttribute('aria-invalid')!=='true')throw Error('Office validation field error');
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await field('bil_unit').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await page.screenshot({path:'storage/app/ui-qa/office-validation-'+width+'.png',fullPage:true});}
 await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.fulfill({status:409,contentType:'application/json',body:'{}'}));await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));if(await field('bil_unit').inputValue()!=='3600.102875')throw Error('Office stale response loses exact quantity');await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
 await row().locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();const copy=page.locator('[data-grid-body] tr').last();await copy.locator('[data-field=bil_unit]').fill('1');if(await field('bil_unit').inputValue()!=='3600.102875')throw Error('Office copy shares quantity');await copy.locator('[data-row-select]').check();await page.locator('[data-grid-remove]').click();
}


for(const fixture of ['medical-empty','medical-populated','medical-partial','medical-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');await page.locator('[data-anggaran-grid]').waitFor();
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Medical grid overflow '+fixture);
  if(await page.locator('[data-medical-contract-reference]').count())throw Error('Medical contract reference visible '+fixture);
  for(const side of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluate((el,side)=>el.scrollLeft=side==='left'?0:el.scrollWidth,side);await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+side+'.png',fullPage:true});}
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/medical-populated.html');
{
 const row=()=>page.locator('[data-grid-body] tr').first(),field=k=>row().locator('[data-field='+k+']');
 if(await row().locator('[data-output=preview]').textContent()!=='4,320.00'||await field('kategori1').locator('option').count()!==10)throw Error('Medical category/formula baseline');
 for(const k of ['tujuan','kategori2','kategori3','unit','tarikh_mula','tarikh_tamat','tarikh_mula_kontrak','tarikh_tamat_kontrak'])if(await row().locator('[data-field='+k+']').count())throw Error('Medical inactive field '+k);
 if(await row().locator('[data-output=tempoh]').count())throw Error('Medical duration remains in main grid');
 if(await page.locator('[data-medical-contract-reference]').count()||await page.getByText('Butiran Kontrak (Rujukan)',{exact:true}).count())throw Error('Unnecessary medical contract reference remains');
 await field('bil_bulan').fill('');if(await row().locator('[data-output=preview]').textContent()!=='—')throw Error('Medical missing factor assumed');
 await field('bil_bulan').fill('6');if(await row().locator('[data-output=preview]').textContent()!=='2,160.00')throw Error('Medical chargeable months are no longer independent');
 await field('bil_bulan').fill('12');
 await field('kategori1').selectOption('Pembekalan Ubat');if(await row().locator('[data-output=preview]').textContent()!=='4,320.00')throw Error('Medical category switch changed calculation');
 await field('kategori1').selectOption('Rawatan Penyakit Buah Pinggang');
 const original=await field('jawatan').inputValue();const other=await field('jawatan').locator('option').evaluateAll((opts,current)=>opts.map(o=>o.value).find(v=>v&&v!==current),original);await field('jawatan').selectOption(other);if(await field('gred').inputValue()!=='')throw Error('Medical grade not reset with Jawatan');await field('jawatan').selectOption(original);await field('gred').selectOption('DG9');
 await field('kadar').focus();await field('kadar').fill('120.12345');await field('nama').focus();if(await field('kadar').inputValue()!=='120.12'||await row().locator('[data-output=preview]').textContent()!=='4,324.44'||await row().locator('[data-output=preview]').getAttribute('data-exact')!=='4324.4442')throw Error('Medical precise manual rate/accounting amount');await field('kadar').focus();if(await field('kadar').inputValue()!=='120.12345')throw Error('Medical money precision lost');
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await row().locator('[data-output=preview]').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await row().locator('[data-output=preview]').locator('..').locator('details').evaluate(el=>el.open=true);await page.screenshot({path:'storage/app/ui-qa/medical-exact-'+width+'.png',fullPage:true});}
 let payload;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.kadar':['Semak kadar perubatan.']}})});});
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Semak kadar'));
 if(payload.rekod[0].kadar!=='120.12345'||payload.rekod[0].bil_bulan!=='12'||'tarikh_mula' in payload.rekod[0]||'tarikh_tamat' in payload.rekod[0]||'tempoh' in payload.rekod[0]||'preview' in payload.rekod[0])throw Error('Medical source payload precision/inactive leakage');
 if(await field('kadar').getAttribute('aria-invalid')!=='true')throw Error('Medical rate validation missing');
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await field('kadar').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await page.screenshot({path:'storage/app/ui-qa/medical-validation-'+width+'.png',fullPage:true});}
 await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.fulfill({status:409,contentType:'application/json',body:'{}'}));await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));await field('kadar').focus();if(await field('kadar').inputValue()!=='120.12345')throw Error('Medical stale response loses exact rate');await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
 await row().locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();const copy=page.locator('[data-grid-body] tr').last();await copy.locator('[data-field=bil_unit]').fill('9');if(await field('bil_unit').inputValue()!=='1')throw Error('Medical copied quantity shared');await copy.locator('[data-row-select]').check();await page.locator('[data-grid-remove]').click();
}


for(const fixture of ['benefits-empty','benefits-populated','benefits-partial','benefits-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');await page.locator('[data-anggaran-grid]').waitFor();
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Benefits overflow '+fixture);
  for(const side of ['left','right']){await page.locator('.anggaran-grid-scroll').evaluate((el,side)=>el.scrollLeft=side==='left'?0:el.scrollWidth,side);await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+side+'.png',fullPage:true});}
 }
}
await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/benefits-populated.html');
if (!(await page.locator('.anggaran-grid thead th').allTextContents()).map(text=>text.trim()).join('|').includes('|Jenis Kemudahan|Tujuan Yuran|')) throw Error('OS15000 facility and fee purpose order');
{
 const row=()=>page.locator('[data-grid-body] tr').first(),field=k=>row().locator('[data-field='+k+']');
 const originalJob=await field('jawatan').inputValue();
 if(await row().locator('[data-output=preview]').textContent()!=='500.00'||!(await field('kadar').evaluate(e=>e.readOnly))||await field('kategori1').locator('option').count()!==14)throw Error('Benefits prescribed rate boundary');
 for(const k of ['bil_unit','kekerapan','bil_bulan','unit','tarikh_mula','tarikh_tamat'])if(await field(k).count())throw Error('Benefits invented factor '+k);
 await field('kategori1').selectOption('Bayaran Pakaian Istiadat');if(await row().locator('[data-output=preview]').textContent()!=='3,500.00')throw Error('Benefits reference grade amount');
 await field('kategori1').selectOption('Hadiah Pengiktirafan Akademik (HPA)');if(await field('kategori2').count()!==1||await field('kategori3').count())throw Error('HPA conditional selectors');
 await field('kategori2').selectOption('Ijazah Sarjana (Master)');if(await row().locator('[data-output=preview]').textContent()!=='1,000.00'||!(await field('kadar').evaluate(e=>e.readOnly)))throw Error('HPA fixed rate');
 await field('kategori1').selectOption('Tambang Ziarah Wilayah');await field('kategori2').selectOption('Wilayah Asal');await field('kategori3').selectOption('Sabah');await field('kadar').focus();await field('kadar').fill('125.123456');await field('nama').focus();if(await row().locator('[data-output=preview]').getAttribute('data-exact')!=='125.123456')throw Error('Travel rate times one');
 await field('kategori3').selectOption('Sarawak');if(await field('kadar').inputValue()!==''||await row().locator('[data-output=preview]').textContent()!=='—')throw Error('Travel changed territory retains manual rate');
 await field('kategori1').selectOption('Bayaran Insentif Berasaskan Prestasi (BIPs)');if(await row().locator('[data-output=preview]').textContent()!=='225.00'||!(await field('kadar').evaluate(e=>e.readOnly)))throw Error('BIPs exact job grade fixed KGT');
 await field('jawatan').selectOption('PENGARAH PENDIDIKAN NEGERI');await field('gred').selectOption('VU7');if(await field('kadar').count()||await row().locator('[data-output=preview]').textContent()!=='—'||!(await row().locator('[data-output=basis]').textContent()).includes('KGT peratus belum tersedia'))throw Error('BIPs percentage KGT not withheld');
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await row().locator('[data-output=basis]').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await page.screenshot({path:'storage/app/ui-qa/benefits-unavailable-'+width+'.png',fullPage:true});}
 await field('kategori1').selectOption('Bantuan Baju Kot');if(await row().locator('[data-output=preview]').textContent()!=='—')throw Error('Legacy C implicitly mapped to VU7');
 await field('jawatan').selectOption(originalJob);await field('gred').selectOption('DG9');await field('kategori1').selectOption('Bayaran Balik Yuran');
 if(await field('kategori2').count()||await field('kategori3').count()||await field('tujuan').count()!==1)throw Error('Refund conditional purpose');
 await field('kadar').focus();await field('kadar').fill('4320.12345');await field('nama').focus();if(await row().locator('[data-output=preview]').textContent()!=='—')throw Error('Refund description not required');
 await field('tujuan').fill('Yuran profesional');if(await row().locator('[data-output=preview]').getAttribute('data-exact')!=='4320.12345'||await row().locator('[data-output=preview]').textContent()!=='4,320.12')throw Error('Refund exact manual amount');
 await field('nama').fill('   ');if(await row().locator('[data-output=preview]').textContent()!=='—')throw Error('Benefits unnamed recipient amount');await field('nama').fill('AHMAD UJIAN');
 await field('kadar').focus();if(await field('kadar').inputValue()!=='4320.12345')throw Error('Benefits precise money lost');
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await row().locator('[data-output=preview]').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await row().locator('[data-output=preview]').locator('..').locator('details').evaluate(el=>el.open=true);await page.screenshot({path:'storage/app/ui-qa/benefits-exact-'+width+'.png',fullPage:true});}
 let payload;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.kadar':['Semak kadar kemudahan.']}})});});
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Semak kadar'));
 if(payload.rekod[0].kadar!=='4320.12345'||payload.rekod[0].tujuan!=='Yuran profesional'||payload.rekod[0].kategori2!==null||payload.rekod[0].kategori3!==null||Object.keys(payload.rekod[0]).some(k=>['bil_unit','kekerapan','bil_bulan','preview','basis'].includes(k)))throw Error('Benefits source payload leakage');
 if(await field('kadar').getAttribute('aria-invalid')!=='true')throw Error('Benefits nested rate validation missing');
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await field('kadar').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await page.screenshot({path:'storage/app/ui-qa/benefits-validation-'+width+'.png',fullPage:true});}
 await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.fulfill({status:409,contentType:'application/json',body:'{}'}));await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));await field('kadar').focus();if(await field('kadar').inputValue()!=='4320.12345')throw Error('Benefits stale response loses exact money');await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
 await row().locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();const copy=page.locator('[data-grid-body] tr').last();await copy.locator('[data-field=kadar]').focus();await copy.locator('[data-field=kadar]').fill('99');if(await field('kadar').inputValue()==='99')throw Error('Benefits copy shares manual rate');await copy.locator('[data-row-select]').check();await page.locator('[data-grid-remove]').click();
}


for(const fixture of ['overtime-empty','overtime-populated','overtime-partial','overtime-readonly']){
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
  for(const side of ['left','right']){
   await page.locator('.anggaran-grid-scroll').evaluate((el,side)=>el.scrollLeft=side==='left'?0:el.scrollWidth,side);
   await page.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'-'+side+'.png',fullPage:true});
  }
  if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Overtime document overflow');
 }
}
{
 await page.setViewportSize({width:1440,height:900});await page.goto('http://127.0.0.1:4173/overtime-populated.html');
 const row=()=>page.locator('[data-grid-body] tr').first(),field=k=>row().locator('[data-field='+k+']'),out=k=>row().locator('[data-output='+k+']');
 if(await out('preview').textContent()!=='2,304.92'||await out('kadar').textContent()!=='32.01')throw Error('Overtime initial rate/amount');
 if(await field('kadar').count())throw Error('Overtime derived rate editable');
 await field('jam').fill('0.1565');await field('kekerapan').fill('0.5');await field('bil_bulan').fill('1');
 if(await out('preview').getAttribute('data-exact')!=='2.51')throw Error('Overtime positive half-up tie');
 await field('jam').fill('-0.1565');if(await out('preview').getAttribute('data-exact')!=='-2.51')throw Error('Overtime negative half-up tie');
 await field('jam').fill('3');await field('kekerapan').fill('2');await field('bil_bulan').fill('12');
 if(await field('bil_hari').count()||await field('tarikh_mula').count()||await field('tarikh_tamat').count()||await out('preview').getAttribute('data-exact')!=='2304.92')throw Error('Overtime standalone fields or monthly-days calculation');
 await field('bil_bulan').fill('');if(await out('preview').textContent()!=='—')throw Error('Overtime partial preview');await field('bil_bulan').fill('12');
 await field('nama').fill('   ');if(await out('preview').textContent()!=='—')throw Error('Overtime blank name preview');await field('nama').fill('AHMAD UJIAN');
 await field('jam').fill('9007199254740993.12345');
 const exact=await out('preview').getAttribute('data-exact');if(!exact||exact==='—'||exact.includes('e'))throw Error('Overtime large exact amount');
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await out('preview').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await page.screenshot({path:'storage/app/ui-qa/overtime-exact-'+width+'.png',fullPage:true});}
 await field('jam').fill('3');await field('jawatan').selectOption('JURUTERA');await field('gred').selectOption('J10');if(await out('preview').getAttribute('data-exact')==='2304.92')throw Error('Overtime grade rate stale');await field('gred').selectOption('J9');
 let payload;await page.route('**/bida-peruntukan/**/anggaran/**/jadual',async route=>{payload=route.request().postDataJSON();await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.jam':['Semak jam lebih masa.']}})});});
 // Restoring every original value must not resend the persisted row.
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();
 await page.waitForFunction(()=>document.querySelector('[data-grid-status]').textContent.includes('Tiada perubahan untuk disimpan.'));
 if(payload)throw Error('Unchanged overtime row issued a write');
 // Exercise validation and stale-response handling with an actual changed input.
 await field('jam').focus();await field('jam').fill('4');
 await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('Semak jam'));
 if(payload.rekod.length!==1||['kadar','preview','tempoh','kategori1','bil_unit'].some(k=>k in payload.rekod[0])||payload.rekod[0].bil_bulan!=='12'||payload.rekod[0].jam!=='4')throw Error('Overtime changed-only payload or derived payload leakage');
 for(const width of [1440,390]){await page.setViewportSize({width,height:900});await field('jam').evaluate(el=>el.scrollIntoView({block:'nearest',inline:'center'}));await page.screenshot({path:'storage/app/ui-qa/overtime-validation-'+width+'.png',fullPage:true});}
 await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
 await page.route('**/bida-peruntukan/**/anggaran/**/jadual',route=>route.fulfill({status:409,contentType:'application/json',body:'{}'}));await page.getByRole('button',{name:'Simpan Draf',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-grid-error]').textContent.includes('telah berubah'));await page.unroute('**/bida-peruntukan/**/anggaran/**/jadual');
 await row().locator('[data-row-select]').check();await page.locator('[data-grid-copy]').click();const copy=page.locator('[data-grid-body] tr').last();await copy.locator('[data-field=jam]').fill('7');if(await field('jam').inputValue()!=='4')throw Error('Overtime copy source shared');await copy.locator('[data-row-select]').check();await page.locator('[data-grid-remove]').click();
}


for (const fixture of ['travel-empty', 'travel-programme', 'travel-copy', 'travel-edit']) {
    for (const width of [1440, 390, 320]) {
        await page.setViewportSize({width, height: 900});
        await page.goto('http://127.0.0.1:4173/' + fixture + '.html');
        const form = page.locator('[data-travel-claim]');
        const field = name => form.locator(`[name="claim[${name}]"]`);
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Travel group editor overflows');
        if (await form.locator('[name="claim[nama]"], [name="claim[jawatan]"], [name="claim[kekerapan]"], [name="claim[bil_bulan]"]').count()) {
            throw Error('Travel group editor exposes individual inputs or monthly multipliers');
        }
        if (fixture === 'travel-empty' && (!await field('claim').isDisabled() ||
            !await form.locator('button[type=submit]').isDisabled())) throw Error('Choose a group before a claim');
        const meal = 'Makanan dan Minuman|';
        const usedGroup = 'jemputan|Jemputan — Pegawai|9';
        const otherGroup = 'peserta|Pegawai|9';
        const options = () => field('claim').locator('option').evaluateAll(rows => rows.map(row => row.value).filter(Boolean));
        if (fixture === 'travel-programme') {
            const usedOption = field('group').locator('option[value="'+usedGroup+'"]');
            if (!await usedOption.evaluate(option => option.disabled) ||
                await page.getByRole('link', {name:'Salin Tuntutan', exact:true}).count()) {
                throw Error('Fully claimed group offered again at '+width+'px');
            }
            await field('group').selectOption(otherGroup);
            if ((await options()).length !== 7) throw Error('Unused group lost choices');
            continue;
        }
        if (fixture === 'travel-edit') {
            if (await field('claim').inputValue() !== meal || (await options()).length !== 1) throw Error('Editing must keep only the current used claim');
            continue;
        }
        if (fixture === 'travel-copy') {
            if ((await options()).includes(meal)) throw Error('Copy offered duplicate claim');
            await field('group').selectOption(otherGroup);
            await field('claim').selectOption(meal);
            await field('group').selectOption(usedGroup);
            if (await field('claim').inputValue() || !await form.locator('button[type=submit]').isDisabled()) throw Error('Stale duplicate retained');
        }
        if (fixture === 'travel-copy' && await field('group').inputValue() !== 'jemputan|Jemputan — Pegawai|9') throw Error('Travel copy lost its group');
        await field('group').selectOption('jemputan|Jemputan — Pegawai|9');
        await field('claim').selectOption('Penginapan|');
        await field('lokasi').selectOption('Semenanjung');
        if (!await field('eligible').isVisible() || await field('eligible').getAttribute('max') !== '40') throw Error('Travel eligible headcount is unbounded');
        if (!await field('quantity').isVisible() || await field('vehicles').count() || await field('kadar').isVisible()) throw Error('Travel hotel fields');
        if (!(await form.locator('[data-quantity-help]').textContent()).includes('(2)')) throw Error('Travel default nights');
        await field('claim').selectOption('Elaun Perjalanan, Bayaran Tambang Bas dan Teksi|Elaun Perjalanan Kenderaan');
        if (await field('vehicles').count() || !await field('jarak').isVisible() || !await field('eligible').isVisible()) throw Error('Travel mileage fields');
        await field('lokasi').selectOption('Semenanjung/ Sabah/ Sarawak/ WP Labuan');
        if (await field('eligible').inputValue() !== '40' || await field('eligible').isEnabled()) throw Error('Mileage count must come from Section D');
        await field('jarak').fill('150');
        if (await form.locator('[data-travel-preview]').textContent() !== '6,000.00') throw Error('Mileage total must include both Section D lines');
        await field('group').selectOption('peserta|Pegawai|9');
        if (await field('eligible').inputValue() !== '3') throw Error('Group change left stale eligibility');
        if (await form.locator('[data-travel-preview]').textContent() !== '450.00') throw Error('Travel mileage uses eligible headcount');
        await field('claim').selectOption('Bayaran Kapal Terbang|');
        await field('lokasi').selectOption('Semenanjung/ Sabah/ Sarawak/ WP Labuan');
        if (!await field('kadar').isVisible() || !await field('eligible').isVisible() || await field('jarak').isVisible()) throw Error('Travel fare fields');
        if (await field('eligible').inputValue() !== '3' || !await field('eligible').isEditable()) throw Error('Fare eligibility must default to Section D');
        await field('eligible').fill('2');
        await field('kadar').fill('180.12345');
        if (await form.locator('[data-travel-preview]').textContent() !== '360.25') throw Error('Travel fare calculation');
        const validation = form.locator('[data-eligible-error]');
        const save = form.locator('button[type=submit]');
        await field('eligible').fill('4');
        if (await form.locator('[data-travel-preview]').textContent() !== '-' || !await save.isDisabled() ||
            !await validation.isVisible() || !(await validation.textContent()).includes('tidak boleh melebihi') ||
            await field('eligible').getAttribute('aria-invalid') !== 'true') throw Error('Excess eligible count must withhold preview and explain');
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Travel validation overflows');
        await page.screenshot({path: `storage/app/ui-qa/${fixture}-invalid-eligible-${width}.png`, fullPage: true});
        for (const invalid of ['-1', '1.5']) {
            await field('eligible').fill(invalid);
            if (await form.locator('[data-travel-preview]').textContent() !== '-' || !await save.isDisabled() ||
                !await validation.isVisible()) throw Error('Invalid eligible integer still previews');
        }
        await field('eligible').fill('2');
        if (await form.locator('[data-travel-preview]').textContent() !== '360.25' || await save.isDisabled() ||
            await validation.isVisible() || await field('eligible').getAttribute('aria-invalid')) throw Error('Corrected eligibility must clear error');
        await page.screenshot({path: `storage/app/ui-qa/${fixture}-${width}.png`, fullPage: true});
    }
}

{
 const url = 'http://127.0.0.1:4173/payroll-permanent.html';
 const payrollPage = await browser.newPage({viewport:{width:1440,height:900}});
 const pageErrors = [];
 payrollPage.on('pageerror', error => pageErrors.push(error.message));
 const endpoint = '**/gaji-emolumen/draf';
 await payrollPage.setViewportSize({width:1440,height:900});
 const response = await payrollPage.goto(url);
 if (response?.status() !== 200) throw Error('Permanent payroll fixture HTTP '+response?.status());
 await payrollPage.locator('[data-editor-lock]').waitFor({state:'hidden'});
 const saveArea = payrollPage.locator('[data-save-area]');
 const saveRetry = payrollPage.getByRole('button', {name:'Cuba Simpan Semula'});
 const payrollTabs = payrollPage.getByRole('tablist', {name:'Gaji dan Emolumen'});
 const desktopTabs = await payrollTabs.boundingBox(), desktopSave = await saveArea.boundingBox();
 if (await saveArea.getAttribute('data-state') !== 'saved' || await saveRetry.isVisible()
     || desktopSave.x < desktopTabs.x + desktopTabs.width || Math.abs(desktopSave.y - desktopTabs.y) > 12) {
  throw Error('Saved payroll feedback must sit beside desktop tabs without a retry button');
 }
 const rows = payrollPage.locator('[data-summary-rows] [data-payroll-summary]');
 try {
  await payrollPage.waitForFunction(() => Array.from(document.querySelectorAll('[data-summary-rows] [data-summary-name]'), element => element.textContent).join('|') === 'Sekolah B|Sekolah A', { }, {timeout:5000});
 } catch {
  const names = await payrollPage.locator('[data-summary-rows] [data-summary-name]').allTextContents();
  throw Error('Permanent payroll order did not reopen: '+JSON.stringify({names,pageErrors}));
 }
 await payrollPage.screenshot({path:'storage/app/ui-qa/payroll-permanent-desktop.png',fullPage:true});
 await payrollPage.getByRole('tab',{name:'Terperinci'}).click();
 await payrollPage.locator('[data-gaji-workplace]').selectOption({label:'Sekolah A'});
 const visiblePayrollRows = payrollPage.locator('[data-wizard-rows] tr:visible');
 const filter = key => payrollPage.locator('[data-payroll-filter="'+key+'"]');
 if (await visiblePayrollRows.count() !== 2) throw Error('Payroll fixture must reopen both staffing statuses');
 await filter('position').selectOption('AKAUNTAN');
 await filter('grade').selectOption('WA9');
 await filter('status').selectOption('vacant');
 if (await visiblePayrollRows.count() !== 1 || await visiblePayrollRows.locator('select[aria-label="Gred SSPA"]').inputValue() !== 'WA9') throw Error('Payroll vacancy, position and grade filters must combine');
 const vacancyHousing = visiblePayrollRows.locator('[data-housing-allowance]');
 const vacancyLiving = visiblePayrollRows.locator('[data-living-allowance]');
 if (await vacancyHousing.inputValue() !== 'ITP' || !await vacancyHousing.isDisabled() ||
     await vacancyLiving.inputValue() !== 'BISH' || !await vacancyLiving.isDisabled()) {
  throw Error('Kosong rows must automatically use ITP and BISH');
 }
 await filter('tpg').selectOption('4');
 await payrollPage.locator('[data-payroll-filter-empty]').waitFor();
 if (await visiblePayrollRows.count() !== 0) throw Error('Payroll TPG filter included a vacancy');
 await payrollPage.getByRole('button',{name:'Set Semula',exact:true}).click();
 if (await visiblePayrollRows.count() !== 2) throw Error('Payroll reset did not restore both rows');
 await filter('tpg').selectOption('4');
 if (await visiblePayrollRows.count() !== 1 || await visiblePayrollRows.locator('select[aria-label="Gred SSPA"]').inputValue() !== 'WA10') throw Error('Payroll TPG filter did not match the filled row');
 await payrollPage.getByRole('tab',{name:'Rumusan'}).click();
 let payload;
 await payrollPage.route(endpoint, async route => {
  payload = route.request().postDataJSON();
  await route.fulfill({status:409,contentType:'application/json',body:'{}'});
 });
 await rows.first().locator('[data-exclude-workplace]').click();
 await payrollPage.locator('[data-save-status]').filter({hasText:'Draf telah berubah'}).waitFor();
 if (payload.revision !== 1 || payload.snapshot.included.length !== 1) throw Error('Permanent payroll autosave lost scope or revision');
 if (await rows.count() !== 1) throw Error('Permanent payroll conflict discarded edits');
 await payrollPage.setViewportSize({width:390,height:900});
 const mobileTabs = await payrollTabs.boundingBox(), mobileSave = await saveArea.boundingBox();
 if (await saveArea.getAttribute('data-state') !== 'conflict' || await saveRetry.isVisible()
     || mobileSave.y < mobileTabs.y + mobileTabs.height) {
  throw Error('Payroll conflict feedback must sit below mobile tabs without retrying a stale draft');
 }
 if (await payrollPage.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Permanent payroll mobile overflow');
 await payrollPage.screenshot({path:'storage/app/ui-qa/payroll-permanent-conflict-mobile.png',fullPage:true});
 await payrollPage.close();
}
{
    // Batch 202: synthetic No. Kad Pengenalan is persisted only in permanent payroll.
    const page = await browser.newPage({viewport:{width:1440,height:900}});
    const pageErrors = [];
    page.on('pageerror', error => pageErrors.push(error.message));
    await page.goto('http://127.0.0.1:4173/payroll-identity.html');
    await page.locator('[data-editor-lock]').waitFor({state:'hidden'});
    await page.getByRole('tab',{name:'Terperinci'}).click();
    const filled = page.locator('[data-wizard-rows] tr:not(.gaji-vacant)').first();
    const vacant = page.locator('[data-wizard-rows] tr.gaji-vacant').first();
    const field = filled.locator('[data-no-kp]');
    if (await field.inputValue() !== '000000-00-1234' || await field.getAttribute('type') !== 'text'
        || !await vacant.locator('[data-no-kp]').isDisabled() || await vacant.locator('[data-no-kp]').inputValue() !== '') {
        throw Error('Payroll No. Kad Pengenalan display/leading zero/vacancy');
    }
    if (await filled.locator('[data-officer-salary]').inputValue() !== '5000'
        || await filled.locator('select[aria-label="Gred SSPA"]').inputValue() !== 'WA9') {
        throw Error('No. Kad Pengenalan column shifted salary fields');
    }
    for (const width of [1920,1440,1280,1100,768,390,320]) {
        await page.setViewportSize({width,height:900});
        const geometry=await page.locator('.gaji-wizard-grid').evaluate(grid=>{
            const scroll=grid.closest('.anggaran-grid-scroll');
            const head=grid.querySelector('thead .gaji-frozen-no-kp');
            const cell=grid.querySelector('tbody .gaji-frozen-no-kp');
            return {
                contained:document.documentElement.scrollWidth<=innerWidth+1,
                internal:scroll.scrollWidth>scroll.clientWidth,
                preceding:head.previousElementSibling.textContent.trim(),
                following:head.nextElementSibling.textContent.trim(),
                headWidth:head.getBoundingClientRect().width,
                bodyWidth:cell.getBoundingClientRect().width,
                frozen:getComputedStyle(cell).position==='sticky'
            };
        });
        if(!geometry.contained||!geometry.internal||geometry.preceding!=='Nama Pegawai'||geometry.following!=='Gred'
            ||Math.abs(geometry.headWidth-geometry.bodyWidth)>1||(width>=1440)!==geometry.frozen) {
            throw Error('No. Kad Pengenalan column layout '+width+' '+JSON.stringify(geometry));
        }
        await page.screenshot({path:'storage/app/ui-qa/payroll-identity-'+width+'.png',fullPage:true});
    }
    const requests=[];
    await page.route('**/gaji-emolumen/draf',async route=>{
        requests.push(route.request().postDataJSON());
        await route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({revision:2+requests.length})});
    });
    await field.fill('000000-00-12');
    await page.locator('[data-save-status]').filter({hasText:'No. Kad Pengenalan belum lengkap'}).waitFor();
    if(requests.length!==0||await field.inputValue()!=='000000-00-12'||await field.getAttribute('aria-invalid')!=='true') {
        throw Error('Incomplete No. Kad Pengenalan transmitted or discarded');
    }
    await field.fill('000000008765');
    await page.waitForFunction(()=>document.querySelector('[data-save-area]').dataset.state==='saved');
    const sent=Object.values(requests[0]?.snapshot?.workplaces??{})[0]?.wizard;
    if(requests.length!==1||await field.inputValue()!=='000000-00-8765'||sent?.[0]?.no_kp!=='000000008765'
        ||sent[0].fields.length!==8||sent[0].fields[1]!=='5000'||Object.hasOwn(sent[1],'no_kp')) {
        throw Error('Permanent payroll identity save must preserve canonical fields and no vacant identity');
    }
    await field.fill('');
    await page.waitForFunction(()=>document.querySelector('[data-save-area]').dataset.state==='saved');
    if(requests.length!==2||Object.hasOwn(Object.values(requests[1].snapshot.workplaces)[0].wizard[0],'no_kp')) {
        throw Error('Blank No. Kad Pengenalan must omit optional metadata');
    }
    if(pageErrors.length)throw Error('Payroll identity runtime errors: '+pageErrors.join(' | '));
    await page.close();
}
{
    // Batch 203: the grouped payroll card uses the normal active OS rhythm.
    const page=await browser.newPage();
    for(const mode of ['summary','editor']) {
        for(const width of [1920,1440,768,390,320]) {
            await page.setViewportSize({width,height:900});
            await page.goto('http://127.0.0.1:4173/payroll-card-'+mode+'.html');
            const catalogue=page.locator('.os-catalogue');
            const payroll=catalogue.locator('.bid-card').filter({has:page.getByRole('heading',{name:'Gaji & Emolumen',exact:true})});
            const overtime=catalogue.locator('.bid-card').filter({has:page.getByRole('heading',{name:'Bayaran Lebih Masa',exact:true})});
            const measure=card=>card.evaluate(el=>{
                const heading=el.querySelector('.bid-card-heading').getBoundingClientRect();
                const helper=el.querySelector(':scope > p.small');
                const h=helper.getBoundingClientRect();
                const b=el.querySelector('.bid-card-actions a.button.primary').getBoundingClientRect();
                const c=el.getBoundingClientRect();
                return {helper:helper.textContent.trim(), headingGap:h.top-heading.bottom, actionGap:b.top-h.bottom, y:b.top,
                    cardY:c.top, contained:b.bottom<=c.bottom&&b.right<=c.right};
            });
            const [a,b]=await Promise.all([measure(payroll),measure(overtime)]);
            const expected=mode==='summary'?'Paparkan rumusan Gaji & Emolumen.':'Sediakan butiran melalui jadual draf.';
            if(a.helper!==expected||!a.contained||!b.contained||Math.abs(a.headingGap-16)>1||Math.abs(a.actionGap-16)>1
                ||Math.abs(b.headingGap-16)>1||Math.abs(b.actionGap-16)>1
                ||(width>=1440&&(Math.abs(a.cardY-b.cardY)>1||Math.abs(a.y-b.y)>1))) {
                throw Error('Payroll OS card action alignment '+mode+' '+width+' '+JSON.stringify([a,b]));
            }
        }
    }
    await page.close();
}
{
    // Batch 202: Penyedia Bidaan sees aggregate payroll, never the personnel editor.
    const page=await browser.newPage();
    for(const width of [1440,390]) {
        await page.setViewportSize({width,height:900});
        await page.goto('http://127.0.0.1:4173/payroll-summary.html');
        await page.getByRole('heading',{name:'Rumusan Gaji & Emolumen',exact:true}).waitFor();
        const region=page.getByRole('region',{name:'Rumusan OS Gaji dan Emolumen'});
        if(!await region.isVisible()||!await page.getByRole('link',{name:'Kembali ke Senarai Anggaran'}).isVisible()
            ||await page.locator('[data-gaji-preview],[data-draft],[data-no-kp]').count()
            ||await page.getByText('Pratonton',{exact:true}).count()
            ||await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)) {
            throw Error('Payroll aggregate view scope or layout '+width);
        }
        if(await region.locator('tbody tr').count()!==3
            ||await page.getByText('PAYROLL-PRIVATE-FIXTURE-NAME',{exact:true}).count()) {
            throw Error('Payroll aggregate must show exactly three OS and no private detail at '+width);
        }
        for(const [code,amount] of [['OS11000','RM 125.50'],['OS12000','RM 74.50'],['OS13000','RM 0.00']]) {
            const row=region.getByRole('row').filter({has:page.getByRole('rowheader',{name:code,exact:true})});
            if(await row.count()!==1||!await row.getByRole('cell',{name:amount,exact:true}).isVisible()
                ||!await row.getByRole('cell',{name:'Lengkap',exact:true}).isVisible()) {
                throw Error('Payroll aggregate row mismatch at '+width+': '+code+' / '+amount);
            }
        }
        const total=region.getByRole('row').filter({has:page.getByRole('rowheader',{name:'Jumlah Gaji & Emolumen',exact:true})});
        if(await total.count()!==1||!await total.getByRole('cell',{name:'RM 200.00',exact:true}).isVisible()) {
            throw Error('Payroll aggregate total mismatch at '+width);
        }
        await page.screenshot({path:'storage/app/ui-qa/payroll-summary-'+width+'.png',fullPage:true});
    }
    await page.close();
}
{
 const review = await browser.newPage();
 for (const width of [1440, 390]) {
  await review.setViewportSize({width, height:900});
  await review.goto('http://127.0.0.1:4173/submitted-overtime-review.html');
  const filter = review.getByRole('search', {name:'Tapis Butiran Anggaran'});
  const [searchBox, sortBox, resetBox] = await Promise.all([
   filter.getByRole('searchbox').boundingBox(),
   filter.getByRole('combobox').boundingBox(),
   filter.getByRole('link', {name:'Set Semula', exact:true}).boundingBox(),
  ]);
  if (!searchBox || !sortBox || !resetBox || await filter.getByRole('button', {name:'Tapis', exact:true}).count()
      || (width === 1440 && Math.abs(sortBox.y + sortBox.height - searchBox.y - searchBox.height) > 1)) {
   throw Error('Review filter controls have inconsistent height or alignment');
  }
  const table = review.locator('#butiran-anggaran table');
  const row = table.locator('tbody tr').first();
  await row.getByText('AHMAD UJIAN', {exact:true}).waitFor();
  await row.getByText('RM 2,304.92', {exact:true}).waitFor();
  const href = await row.getByRole('link', {name:/^Butiran #\d+$/}).getAttribute('href');
  if (!href?.includes('butiran=') || await review.locator('#butiran-terpilih').count()) {
   throw Error('Submitted review does not keep the table separate from selected detail');
  }
  if (width === 390 && !await table.locator('..').evaluate(el => el.scrollWidth > el.clientWidth)) {
   throw Error('Submitted review mobile table must scroll within its region');
  }
  if (await review.evaluate(() => document.documentElement.scrollWidth > innerWidth)) {
   throw Error('Submitted review document overflow');
  }
  await review.screenshot({path:'storage/app/ui-qa/submitted-overtime-review-'+width+'.png',fullPage:true});
 }
 await review.close();
}
{
 const page=await browser.newPage();
 await page.setViewportSize({width:1440,height:900});
 await page.goto('http://127.0.0.1:4173/submitted-overtime-review.html');
 const form=page.getByRole('search',{name:'Tapis Butiran Anggaran'});
 const search=form.getByRole('searchbox');
 const filterPath=await form.evaluate(el=>new URL(el.action).pathname);
 let fail=false;
 await page.route(url=>url.pathname===filterPath,route=>{
    const query=new URL(route.request().url()).searchParams.get('carian');
    if (fail) return route.fulfill({status:503,body:'unavailable'});
    const fixture=query==='ahmad'?'review-filter-match':query?'review-filter-empty':'submitted-overtime-review';
    return route.fulfill({path:'storage/app/ui-qa/'+fixture+'.html',contentType:'text/html'});
 });
 await form.getByRole('combobox').selectOption('amaun-tinggi');
 await search.fill('ahmad');
 await page.locator('#review-financial-results mark').first().waitFor({state:'visible'});
 if (await search.getAttribute('placeholder')===null || !await form.locator('.reference-search-control > svg').isVisible()) throw Error('Review search misses label or magnifier');
 await form.getByRole('button',{name:'Kosongkan carian'}).click();
 await page.waitForFunction(()=>!new URL(location.href).searchParams.has('carian'));
 if (await search.inputValue()!=='' || await form.getByRole('combobox').inputValue()!=='amaun-tinggi' || !await search.evaluate(el=>document.activeElement===el)) throw Error('Clear query disturbed sort or focus');
 fail=true;
 await search.fill('tiada-padan');
 await page.locator('#review-financial-feedback').waitFor({state:'visible'});
 fail=false;
 await page.getByRole('button',{name:'Cuba Semula'}).click();
 await page.getByText('Tiada rekod sepadan dengan carian.').waitFor();
 await page.screenshot({path:'storage/app/ui-qa/review-filter-empty-1440.png',fullPage:true});
 await page.unrouteAll();
 await page.goto('http://127.0.0.1:4173/review-discussion-workspace.html');
 const decision=page.locator('.bid-readiness-details').filter({hasText:'Kembalikan untuk Pembetulan'}).first();
 await decision.locator('summary').click();
 const reason=decision.locator('textarea[name=alasan]');
 await decision.locator('button[type=submit]').click();
 await decision.getByText('Nyatakan alasan tindakan.',{exact:true}).waitFor();
 if (await reason.getAttribute('aria-invalid')!=='true'||!await reason.evaluate(el=>el===document.activeElement)) throw Error('Malay review validation did not focus and describe the missing reason');
 await page.goto('http://127.0.0.1:4173/review-unavailable-queue.html');
 await page.getByText('Sebahagian rekod penghantaran tidak dapat disahkan.',{exact:false}).waitFor();
 await page.goto('http://127.0.0.1:4173/review-unavailable-detail.html');
 await page.getByRole('heading',{name:'Rekod penghantaran tidak dapat disahkan'}).waitFor();
 await page.setViewportSize({width:390,height:900});
 if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth)) throw Error('Review unavailable state overflows');
 await page.screenshot({path:'storage/app/ui-qa/review-unavailable-detail-390.png',fullPage:true});
 await page.close();
}
{
 const page = await browser.newPage();
 for (const width of [1440, 390, 600]) {
  await page.setViewportSize({width, height:900});
  await page.goto('http://127.0.0.1:4173/review-thread-panel.html');
  const version = page.locator('select[name=versi]');
  const versionBox = await version.boundingBox();
  if (!versionBox || versionBox.height < 40 || await page.getByRole('button', {name:'Lihat', exact:true}).count()) {
   throw Error('Version selector requires an extra action or has an undersized control');
  }
  if (width>=768) await page.getByRole('navigation', {name:'Ruang semakan'}).getByRole('link', {name:'Ulasan/ Kuiri',exact:true}).waitFor();
  const panel = page.locator('.review-thread-panel');
  await panel.getByText('Amaun akan dikemas kini.', {exact:true}).waitFor();
  const box = await panel.boundingBox();
  if (!box || (width < 768 && box.width < width - 2) || (width === 1440 && box.width >= width / 2)) {
   throw Error('Review thread panel width does not match the workspace layout');
  }
  if (width < 768 && await panel.getAttribute('aria-modal') !== 'true') throw Error('Mobile Kuiri panel is not modal');
   if (!await panel.locator('#thread-heading').evaluate(el=>el===document.activeElement)) throw Error('Kuiri panel lacks initial focus');
   await page.screenshot({path:'storage/app/ui-qa/review-thread-panel-'+width+'.png',fullPage:true});
  const closeAction = panel.getByRole('button', {name:'Tutup Ulasan/ Kuiri', exact:true});
  const actionUrl = await closeAction.evaluate(button => button.form.action);
  await page.route(actionUrl, route => route.fulfill({status:204}));
  const [submitted] = await Promise.all([
   page.waitForRequest(request => request.url() === actionUrl && request.method() === 'POST'),
   closeAction.click(),
  ]);
  if (new URLSearchParams(submitted.postData()).get('tindakan') !== 'tutup') {
   throw Error('Closing Ulasan/ Kuiri omitted the tindakan form value');
  }
  await page.unroute(actionUrl);
  const closePanel = panel.locator('[data-review-panel-close]');
   const closeURL = new URL(await closePanel.getAttribute('href'),page.url());
   const returnPath = url=>url.pathname===closeURL.pathname && !url.searchParams.has('thread');
   await page.route(returnPath, route=>route.fulfill({path:'storage/app/ui-qa/review-return-context.html',contentType:'text/html'}));
   const returned = page.waitForURL(url=>url.hash===closeURL.hash);
   await panel.locator('#thread-heading').focus();
   await page.keyboard.press('Escape');
   await returned;
   const restored = await page.evaluate(()=>document.activeElement?.id);
   if (restored!==closeURL.hash.slice(1)) throw Error('Closing contextual Kuiri lost focus: '+restored);
   await page.unroute(returnPath);
   const alternateVersion = await version.locator('option').evaluateAll(options=>options.find(option=>!option.selected).value);
  const versionPath = await version.evaluate(select=>new URL(select.form.action).pathname);
  const versionRequest = url=>url.pathname===versionPath && url.searchParams.get('versi')===alternateVersion;
  await page.route(versionRequest, route=>route.fulfill({path:'storage/app/ui-qa/review-thread-panel.html',contentType:'text/html'}));
  await Promise.all([page.waitForURL(versionRequest), version.selectOption(alternateVersion)]);
  await page.unroute(versionRequest);
 }
 await page.close();
}
{
 const page = await browser.newPage();
 for (const width of [1440, 390]) {
  await page.setViewportSize({width, height:900});
  await page.goto('http://127.0.0.1:4173/review-bid-list.html');
  const queue = page.locator('.review-queue .review-summary-table');
  await queue.focus();
  if (!await queue.evaluate(el => el.matches(':focus-visible') && getComputedStyle(el).outlineStyle === 'solid')) {
   throw Error('Senarai Bidaan scroll region lacks visible keyboard focus');
  }
  await queue.press('Tab');
  const selectAll = queue.locator('[data-select-all]');
  if (!await selectAll.evaluate(el => el === document.activeElement)) {
   throw Error('Keyboard navigation did not enter the review table');
  }
  await selectAll.press('Space');
  if (!await queue.getByRole('checkbox', {name:/Pilih JPNT/}).isChecked()) throw Error('Review master did not select eligible records');
  await selectAll.press('Space');
  if (await queue.getByRole('checkbox', {name:/Pilih JPNT/}).isChecked()) throw Error('Review master did not clear selection');
  const rowAction = queue.getByRole('link', {name:'Buka Semakan'}).first();
  if (!await rowAction.evaluate(el => document.getElementById(el.getAttribute('aria-describedby'))?.textContent.includes('JPNT'))) {
   throw Error('Buka Semakan lacks its row context');
  }
  if (width === 390 && !await queue.evaluate(el => {
   const bounds = el.getBoundingClientRect();
   return [...el.querySelectorAll('tbody td')].every(cell => {
    const rect = cell.getBoundingClientRect();
    return rect.width > 0 && rect.left >= bounds.left && rect.right <= bounds.right;
   }) && el.scrollWidth <= el.clientWidth;
  })) {
   throw Error('Mobile review records require horizontal scrolling');
  }
  if (width === 390 && await rowAction.evaluate(el => el.getBoundingClientRect().height < 44)) {
   throw Error('Mobile review action is shorter than 44px');
  }
  const action = page.locator('#review-bulk button[type=submit]');
  const row = page.getByRole('checkbox', {name:/Pilih JPNT/});
  if (!await action.isDisabled() || await page.locator('#review-bulk').isVisible()) throw Error('Bulk action enabled or visible with no selection');
  await row.check();
  if (!await action.isEnabled()) throw Error('Bulk action did not enable after selection');
  await page.getByText('1 dipilih', {exact:true}).waitFor();
   const cents=BigInt(await row.getAttribute('data-review-amount-cents'));
   const digits=cents.toString().padStart(3,'0');
   const expected='RM '+digits.slice(0,-2).replace(/\B(?=(\d{3})+(?!\d))/g,',')+'.'+digits.slice(-2);
   if (await page.locator('[data-review-selection-total]').textContent()!==expected) throw Error('Bulk selected total differs from displayed monetary value');
   await page.getByRole('button',{name:'Kosongkan Pilihan'}).click();
   if (await row.isChecked() || !await action.isDisabled() || await page.locator('#review-bulk').isVisible()) throw Error('Bulk clear did not restore empty selection');
   const actionBounds=await rowAction.boundingBox();
   if (Math.abs(actionBounds.width-actionBounds.height)>1) throw Error('Review row action is not square');
   await rowAction.focus();
   await rowAction.locator('..').locator('.reference-action-tip').waitFor({state:'visible'});
  if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) {
   throw Error('Senarai Bidaan document overflow');
  }
  await page.screenshot({path:'storage/app/ui-qa/review-bid-list-'+width+'.png',fullPage:true});
 }
 await page.close();
}
{
 const page = await browser.newPage();
 for (const width of [1440, 390]) {
  await page.setViewportSize({width, height:900});
  await page.goto('http://127.0.0.1:4173/review-discussion-workspace.html');
  const list = page.locator('.review-workspace-discussions > section').first();
  const conversation = page.getByRole('region', {name:'Perbualan Ulasan dan Kuiri'});
  await conversation.getByText('Amaun akan dikemas kini.', {exact:true}).waitFor();
  const [listBox, conversationBox] = await Promise.all([list.boundingBox(), conversation.boundingBox()]);
  if (!listBox || !conversationBox || (width === 1440 && conversationBox.x <= listBox.x)
      || (width === 390 && conversationBox.y < listBox.y + listBox.height)) {
   throw Error('Discussion list and conversation do not follow the preview layout');
  }
  const returnLink = await page.getByRole('navigation', {name:'Ruang semakan'})
   .getByRole('link', {name:'Butiran Anggaran'}).getAttribute('href');
  if (!returnLink?.includes('anggaran=') || !returnLink.endsWith('#butiran-anggaran')) {
   throw Error('Discussion navigation loses the selected OS');
  }
  await page.screenshot({path:'storage/app/ui-qa/review-discussion-workspace-'+width+'.png',fullPage:true});
 }
 await page.close();
}
{
 const page = await browser.newPage();
 for (const width of [1440, 390]) {
  await page.setViewportSize({width, height:900});
  await page.goto('http://127.0.0.1:4173/review-discussion-closed.html');
  const timeline = page.locator('.review-conversation');
  const second = timeline.locator('.review-conversation-item').nth(1);
  const event = timeline.locator('.review-conversation-event').first();
  await second.getByRole('article', {name:'Balasan'}).locator('.abm-authored-note-meta strong').waitFor();
  await second.locator('time[datetime]').waitFor();
  await event.getByText('Ulasan/ Kuiri ditutup', {exact:true}).waitFor();
  if (await second.locator('.abm-authored-note-meta').evaluate(el => getComputedStyle(el).columnGap) !== '8px') {
   throw Error('Authored note metadata lacks the shared horizontal gap');
  }
  if (await event.evaluate(el => getComputedStyle(el).columnGap) !== '12px'
      || await page.locator('.review-thread-actions').evaluate(el => getComputedStyle(el).columnGap) !== '12px') {
   throw Error('Review log or contextual actions lack the required spacing');
  }
  const version = page.locator('.review-workspace-facts').getByText(/^Versi \d+ - Tarikh Hantar \d{2}\/\d{2}\/\d{4}$/);
  await version.waitFor();
  const rail = await second.evaluate(el => getComputedStyle(el, '::before').borderInlineStartWidth);
  const eventRail = await event.evaluate(el => getComputedStyle(el, '::before').borderInlineStartWidth);
  if (rail !== '2px' || eventRail !== '0px' || await event.locator('.abm-authored-note').count()) {
   throw Error('The message connector and status event must be visually distinct');
  }
  await page.screenshot({path:'storage/app/ui-qa/review-discussion-closed-'+width+'.png',fullPage:true});
 }
 await page.close();
}
{
 const page = await browser.newPage();
 for (const width of [1440, 390]) {
  await page.setViewportSize({width, height:900});
  await page.goto('http://127.0.0.1:4173/role-test-profiles.html');
  const [setup, cards] = await Promise.all([
   page.locator('.role-test-setup').boundingBox(), page.locator('.role-test-grid').boundingBox(),
  ]);
  if (!setup || !cards || cards.y - (setup.y + setup.height) < 24) {
   throw Error('Role cards sit too close to the activity setup');
  }
  await page.screenshot({path:'storage/app/ui-qa/role-test-profiles-'+width+'.png',fullPage:true});
 }
 await page.close();
}
{
 const page = await browser.newPage();
 for (const width of [1440, 390]) {
  await page.setViewportSize({width, height:900});
  await page.goto('http://127.0.0.1:4173/bid-returned-handoff.html');
  await page.getByRole('article', {name:'Alasan Dikembalikan'}).waitFor();
  await page.getByRole('link', {name:'Lihat Ulasan/ Kuiri'}).waitFor();
  const reason = page.getByRole('textbox', {name:'Justifikasi penghantaran tanpa perubahan (wajib)'});
  const send = page.getByRole('button', {name:'Hantar Semula Bidaan'});
  const [reasonBox, sendBox] = await Promise.all([reason.boundingBox(), send.boundingBox()]);
  if (!reasonBox || !sendBox || sendBox.y - reasonBox.y - reasonBox.height < 16
      || sendBox.height !== (width === 390 ? 44 : 40)
      || !await reason.evaluate(el => el.required && el.validity.valueMissing)) {
   throw Error('Resubmission justification or button layout is incorrect');
  }
  await page.screenshot({path:'storage/app/ui-qa/bid-returned-handoff-'+width+'.png',fullPage:true});
 }
 await page.close();
}
{
 const page = await browser.newPage();
 for (const width of [1440, 390]) {
  await page.setViewportSize({width, height:900});
  await page.goto('http://127.0.0.1:4173/review-resubmission-note.html');
  const note = page.getByRole('article', {name:'Justifikasi Penghantaran Semula'});
  await note.getByText('Pindaan disemak dan amaun masih tepat.', {exact:true}).waitFor();
  await note.locator('time[datetime]').waitFor();
  if (await note.evaluate(el => getComputedStyle(el).borderInlineStartWidth) !== '1px') {
   throw Error('Resubmission justification lacks the shared authored note treatment');
  }
  await page.screenshot({path:'storage/app/ui-qa/review-resubmission-note-'+width+'.png',fullPage:true});
 }
 await page.close();
}
{
 const page = await browser.newPage();
 for (const width of [1366, 320]) {
  await page.setViewportSize({width, height:768});
  await page.goto('http://127.0.0.1:4173/ptj.html');
  const warning = page.getByRole('dialog', {name:'Sesi Hampir Tamat'});
  await page.locator('#session-warning').evaluate(el => el.showModal());
  await warning.getByRole('button', {name:'Teruskan Sesi'}).waitFor();
  if (!await warning.getByRole('button').evaluate(el => el === document.activeElement)
      || await warning.evaluate(el => el.scrollWidth > el.clientWidth)) {
   throw Error('Session expiry dialog focus or responsive size is incorrect');
  }
  await page.screenshot({path:'storage/app/ui-qa/session-warning-'+width+'.png'});
 }
 await page.close();
}
{
 const page = await browser.newPage();
 for (const width of [1366, 390, 320]) {
  await page.setViewportSize({width, height:900});
  await page.goto('http://127.0.0.1:4173/utama-returned.html');
  await page.getByRole('article', {name:'Alasan Dikembalikan'}).waitFor();
  await page.getByRole('link', {name:/^Buka Bidaan JPNT/}).waitFor();
  await page.getByRole('link', {name:'Buka Bida Peruntukan', exact:true}).waitFor();
  if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) {
   throw Error('Utama returned records cause page overflow');
  }
  await page.screenshot({path:'storage/app/ui-qa/utama-returned-'+width+'.png',fullPage:true});
 }
 await page.close();
}
// Check actual line positions after the page fonts settle.
{
    const typography = await browser.newPage();
    for (const [fixture, selector] of [
        ['login', '.login-system-name, .login-organisation'],
        ['program-create', 'h1, .program-section h2'],
        ['pertukaran-empty', 'h1, .intro'],
    ]) {
        await typography.goto('http://127.0.0.1:4173/' + fixture + '.html');
        for (const width of [320, 390, 768, 1280, 1440]) {
            await typography.setViewportSize({width, height: 900});
            const stranded = await typography.locator(selector).evaluateAll(async elements => {
                await document.fonts.ready;
                if (!elements.length) throw Error('Missing typography fixture');
                const range = document.createRange();
                return elements.filter(el => {
                    if (!el.checkVisibility() || el.childElementCount) return false;
                    const words = [...el.textContent.matchAll(/\S+/gu)];
                    if (words.length < 3) return false;
                    const top = word => {
                        range.setStart(el.firstChild, word.index);
                        range.setEnd(el.firstChild, word.index + word[0].length);
                        return range.getBoundingClientRect().top;
                    };
                    return top(words.at(-1)) > top(words.at(-2)) + 2;
                }).map(el => el.textContent);
            });
            if (stranded.length) throw Error(fixture + ' at ' + width + 'px stranded a word in ' + stranded.join(', '));
        }
    }
    await typography.close();
}

/* ABM-LAYOUT-01: all authenticated page templates declare a shared layout.
   Future new screens must use the same header/variant instead of reimplementing it. */
function auditPageTemplates(directory) {
    for (const entry of layoutFs.readdirSync(directory,{withFileTypes:true})) {
        const path=joinLayoutPath(directory,entry.name);
        if (entry.isDirectory()) { auditPageTemplates(path); continue; }
        if (!path.endsWith('.blade.php')) continue;
        const source=layoutFs.readFileSync(path,'utf8');
        if (!source.includes("@extends('abm.layout')")) continue;
        if (!/@section\('page-variant', '(index|workspace|form)'\)/.test(source) ||
            !/(<x-abm-page-header[\s>]|@include\('abm\.(review\.workspace-header|estimates\.cadangan-context)')/.test(source)) {
            throw Error('Page does not declare the shared ABM layout: '+path);
        }
    }
}
auditPageTemplates('resources/views/abm');
{
    const layoutPage=await browser.newPage();
    const fixtures=[
        ['utama-returned','index'],['bid-context','index'],['bid-os','workspace'],
        ['review-bid-list','index'],['review-discussion-workspace','workspace'],
        ['submitted-overtime-review','workspace'],['structure-mapping-form','form'],
        ['reference-rate-list','index'],['cadangan-review-list','index'],
        ['cadangan-item-history','index'],['users','index'],['cycles','index'],
        ['permissions','index'],['rpm-live-teras','index'],['user-form','workspace'],
        ['ptj','index'],['aktiviti-references','index'],['workplace-references','index'],['os','index'],['org-edit-ptj','form'],
        ['bid-validation','form'],['role-test-profiles','workspace']
    ];
    let dividerRows=0;
    for (const width of [1440,390]) {
        await layoutPage.setViewportSize({width,height:900});
        for (const [fixture,variant] of fixtures) {
            await layoutPage.goto('http://127.0.0.1:4173/'+fixture+'.html');
            const found=await layoutPage.locator('main#content').evaluate((main,expected)=>{
                const header=main.querySelector(':scope > .abm-page-heading');
                if(!header) return {error:'missing shared header'};
                const copy=header.querySelector('.page-heading-copy');
                const h1=copy?.querySelector('h1'), eyebrow=copy?.querySelector('.eyebrow');
                const m=main.getBoundingClientRect(), h=header.getBoundingClientRect();
                const left=m.left+parseFloat(getComputedStyle(main).paddingLeft);
                const right=m.right-parseFloat(getComputedStyle(main).paddingRight);
                if(main.dataset.pageLayout!==expected) return {error:'variant '+main.dataset.pageLayout};
                if(main.querySelectorAll('h1').length!==1 || !h1 || !eyebrow || !eyebrow.innerText.trim()) return {error:'header hierarchy'};
                if(Math.abs(h.left-left)>1 || Math.abs(h.right-right)>1 || Math.abs(copy.getBoundingClientRect().left-h.left)>1) return {error:'workspace edges'};
                if(!main.nextElementSibling?.classList.contains('workspace-footer')) return {error:'footer position'};
                if(document.documentElement.scrollWidth>innerWidth) return {error:'document overflow'};
                return {};
            },variant);
            if(found.error)throw Error('ABM layout '+fixture+' at '+width+': '+found.error);
            if(width===1440) {
                const search=layoutPage.locator('#reference-search');
                if(await search.count()) {
                    const measurement=await search.evaluate(el=>{
                        const style=getComputedStyle(el), hint=getComputedStyle(el,'::placeholder');
                        const canvas=document.createElement('canvas'), context=canvas.getContext('2d');
                        context.font=hint.font || style.font;
                        return [context.measureText(el.placeholder).width, el.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight)];
                    });
                    if(measurement[0]>measurement[1]+1)throw Error('Clipped filter hint '+fixture+': '+measurement);
                }
                if(fixture==='users'||fixture==='permissions'){
                    const buttons=layoutPage.locator('td.abm-action-cell > .button, td.abm-action-cell > .reference-action > .button');
                    if(!await buttons.count())throw Error('Missing standardized action cells '+fixture);
                    const centered=await buttons.evaluateAll(nodes=>nodes.every(button=>{
                        const r=button.getBoundingClientRect(),c=button.closest('td').getBoundingClientRect();
                        return Math.abs((r.left+r.right)/2-(c.left+c.right)/2)<=1;
                    }));
                    if(!centered)throw Error('Action buttons not centered '+fixture);
                }
                if(fixture==='review-bid-list'||fixture==='submitted-overtime-review'){
                    const aligned=await layoutPage.locator('.review-summary-table tbody tr,.review-financial-table tbody tr').evaluateAll(rows=>rows.every(row=>{
                        const cells=[...row.children].filter(c=>c.matches('td,th[scope="row"]'));
                        return cells.every(c=>getComputedStyle(c).verticalAlign===getComputedStyle(cells[0]).verticalAlign);
                    }));
                    if(!aligned)throw Error('Review row header vertical alignment differs '+fixture);
                }
                if(fixture==='org-edit-ptj'){
                    const panel=layoutPage.locator('main .form-section').first(), notice=layoutPage.locator('main > .notice').first();
                    const [p,n]=await Promise.all([panel.boundingBox(),notice.boundingBox()]);
                    if(!p||!n||Math.abs(p.left-n.left)>1||Math.abs(p.right-n.right)>1)throw Error('Focused form notice width differs');
                }
            }

            if(width===1440) {
                const rows=await layoutPage.locator('main tbody tr').evaluateAll(rows=>rows.flatMap(row=>{
                    const cells=[...row.children].filter(c=>c.matches('td,th[scope="row"]'));
                    if(!cells.some(c=>c.matches('th[scope="row"]'))||!cells.some(c=>c.matches('td'))||
                        cells.some(c=>getComputedStyle(c).display!=='table-cell'||c.rowSpan>1))return [];
                    return [cells.map(cell=>{const s=getComputedStyle(cell);return {width:s.borderTopWidth,style:s.borderTopStyle,color:s.borderTopColor,top:cell.getBoundingClientRect().top};})];
                }));
                dividerRows+=rows.length;
                for(const cells of rows)if(cells.some(c=>c.width!=='1px'||c.style!=='solid'||c.color!==cells[0].color||Math.abs(c.top-cells[0].top)>1)){
                    throw Error('ABM discontinuous row divider '+fixture+': '+JSON.stringify(cells));
                }
            }
        }
        await layoutPage.goto('http://127.0.0.1:4173/structure-mapping-form.html');
        const groups=await layoutPage.locator('.sidebar .nav-section').evaluateAll(nodes=>nodes.map(node=>[node.getAttribute('aria-label'),[...node.querySelectorAll('a')].map(a=>a.getAttribute('aria-label'))]));
        const expected=[['Pentadbiran',['Kitaran ABM','Aktiviti Kewangan','Item Baharu','Pengguna & Peranan']],['Rujukan',['Objektif RPM','Aktiviti','OS','PTJ','Tempat Bertugas','Perbelanjaan Terdahulu']]];
        if(JSON.stringify(groups.slice(2,4))!==JSON.stringify(expected))throw Error('ABM sidebar order is incorrect '+JSON.stringify(groups));
        const mobile=await layoutPage.locator('#mobile-navigation .nav-section').evaluateAll(nodes=>nodes.map(node=>[node.getAttribute('aria-label'),[...node.querySelectorAll('a')].map(a=>a.getAttribute('aria-label'))]));
        if(JSON.stringify(mobile)!==JSON.stringify(groups))throw Error('Desktop/mobile navigation diverged');
        await layoutPage.screenshot({path:'storage/app/ui-qa/layout-sidebar-'+width+'.png',fullPage:true});
    }
    if(dividerRows<3)throw Error('Insufficient semantic table row divider coverage: '+dividerRows);
    await layoutPage.close();
}
console.log('ABM-LAYOUT-01 page metadata, rendered page edges, sidebar grouping and row-divider continuity passed.');
// AD-010: synthetic rendered import screens, with the approved sidebar order retained.
{
    const historyPage=await browser.newPage();
    for(const width of [1440,390,320]){
        await historyPage.setViewportSize({width,height:900});
        for(const fixture of ['historical-import','historical-preview','historical-invalid']){
            await historyPage.goto('http://127.0.0.1:4173/'+fixture+'.html');
            await historyPage.getByRole('heading',{level:1,name:/Perbelanjaan Terdahulu/}).waitFor();
            if(await historyPage.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Historical page overflows '+fixture+' '+width);
            const measured=await historyPage.locator('main#content').evaluate(main=>{
                const blocks=[...main.children].filter(e=>{const b=e.getBoundingClientRect(),s=getComputedStyle(e);return b.width>1&&b.height>1&&s.display!=='none'&&!['fixed','absolute'].includes(s.position);});
                return {stack:main.dataset.pageSpacing,gaps:blocks.slice(1).map((e,i)=>e.getBoundingClientRect().top-blocks[i].getBoundingClientRect().bottom)};
            });
            if(measured.stack!=='stack'||measured.gaps.some(g=>Math.abs(g-24)>1))throw Error('Historical section spacing '+fixture+' '+JSON.stringify(measured));
            if(fixture==='historical-import'){
                await historyPage.locator('input[name=fail][type=file]').waitFor();
                await historyPage.getByRole('button',{name:'Pratonton Import'}).waitFor();
            }else if(fixture==='historical-preview'){
                await historyPage.getByText('800.25',{exact:true}).first().waitFor();
                await historyPage.locator('input[name=lengkap][required]').waitFor();
                await historyPage.locator('button.positive-action').filter({hasText:'Sahkan'}).waitFor();
            }else{
                await historyPage.getByRole('heading',{name:/Ralat Import/}).waitFor();
                if(await historyPage.locator('input[name=lengkap]').count())throw Error('Invalid import offers verification');
            }
            await historyPage.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'.png',fullPage:true});
        }
    }
    await historyPage.close();
}

/* AD-010: approved design, financial cards, exact table layout and direct OS detail. */
{
    const analysisPage=await browser.newPage();
    for(const width of [1920,1440,1024,768,600,390,320]){
        await analysisPage.setViewportSize({width,height:900});
        for(const fixture of ['analysis-expanded','analysis-final','analysis-negative','analysis-no-history','analysis-all','analysis-all-final','analysis-all-collapsed','analysis-verified-mapping']){
            await analysisPage.goto('http://127.0.0.1:4173/'+fixture+'.html');
            await analysisPage.getByRole('heading',{name:'Analisis Bidaan',exact:true}).waitFor();
            if((await analysisPage.locator('[data-analysis-card]').count())!==2)throw Error('Analisis must have exactly two financial cards');
            if(await analysisPage.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Analisis document overflow '+width+' '+fixture);
            const names=await analysisPage.locator('[data-analysis-filters] select').evaluateAll(nodes=>nodes.map(n=>n.name));
            if(names.join('|')!=='kitaran_id|fasa_id|aktiviti_kewangan_id|ptj_id|os|paparan|banding')throw Error('Analisis filter chain changed '+names);
            if(await analysisPage.locator('[data-analysis-submit]').isVisible())throw Error('Analisis filter should update automatically');
            const geometry=await analysisPage.locator('[data-analysis-filters]').evaluate((form,w)=>{
                const r=e=>e.getBoundingClientRect(),s=e=>getComputedStyle(e);
                const cascade=form.querySelector('.analysis-cascade');
                const controls=[...cascade.querySelectorAll('select'),cascade.querySelector('a')].map(r);
                const head=form.querySelector('.analysis-header'),cards=form.querySelector('.analysis-cards');
                const compare=form.querySelector('.analysis-comparison'),region=form.querySelector('.analysis-scroll');
                const detail=form.querySelector('.analysis-detail-panel:not([hidden])');
                const expand=form.querySelector('[data-analysis-expand-all]'),collapse=form.querySelector('[data-analysis-collapse-all]');
                const fail=(reason,actual)=>({reason,actual});
                if(!head.contains(form.querySelector('#analysis-cycle'))||!head.contains(form.querySelector('#analysis-phase')))return fail('context not in header');
                if(!(r(cascade).bottom<=r(cards).top&&r(cards).bottom<=r(compare).top))return fail('incorrect control ordering');
                if(w>=1440&&Math.max(...controls.map(x=>x.bottom))-Math.min(...controls.map(x=>x.bottom))>1)return fail('cascade row bottom alignment',controls.map(x=>x.bottom));
                const compareControls=[...compare.querySelectorAll('select')].map(r);
                if(w>=1440&&Math.abs(compareControls[0].bottom-compareControls[1].bottom)>1)return fail('comparison controls must sit in one row');
                if(w>=1440&&[expand,collapse].some(b=>Math.abs(r(b).bottom-compareControls[0].bottom)>1))return fail('toolbar control bottoms misaligned');
                if(Math.abs(r(expand).top-r(collapse).top)>1)return fail('expansion controls split across rows');
                if(w<=767&&[expand,collapse].some(b=>Math.abs(r(b).width-44)>1||r(b).height<43))return fail('compact mobile expansion controls');
                if(w<=1200&&[expand,collapse].some(b=>Math.abs(r(b).width-r(b).height)>1))return fail('compact control not square');
                if(!expand.getAttribute('aria-label')||!collapse.getAttribute('aria-label')||!expand.title||!collapse.title)return fail('missing expansion action names');
                const opens=form.querySelectorAll('.analysis-expand[aria-expanded="true"]').length,total=form.querySelectorAll('.analysis-expand').length;
                if(expand.matches(':disabled')!==(opens===total)||collapse.matches(':disabled')!==(opens===0))return fail('inapplicable expansion commands enabled');
                if(w<768&&[...form.querySelectorAll('.analysis-object')].some(el=>el.scrollWidth>el.clientWidth+1))return fail('mobile OS identity text overflow');
                if(w<768&&controls.slice(0,3).some(x=>x.height<43))return fail('mobile touch target',controls.map(x=>x.height));
                if(s(head).backgroundImage==='none')return fail('header grid absent');
                if(s(cards.children[0]).borderInlineStartColor===s(cards.children[1]).borderInlineStartColor)return fail('financial perspective accents identical');
                for(const line of form.querySelectorAll('.analysis-detail-panel:not([hidden]) tr.analysis-detail-line')){
                    const header=[...form.querySelectorAll('.analysis-table thead th')];
                    const cells=[...line.cells];
                    if(cells.length!==header.length)return fail('detail column count',cells.length);
                    if(cells.some((c,i)=>Math.abs(r(c).left-r(header[i]).left)>1||Math.abs(r(c).right-r(header[i]).right)>1))return fail('detail financial columns misaligned');
                }
                if(detail&&w<768){
                    const scrollLeft=region.scrollLeft;region.scrollLeft=region.scrollWidth;
                    const rr=r(region),identity=r(form.querySelector('[data-analysis-os] th'));
                    const detailIdentity=r(detail.querySelector('.analysis-object'));
                    region.scrollLeft=scrollLeft;
                    if(detailIdentity.left<rr.left-1||detailIdentity.right>rr.right+1)return fail('sticky detail identity outside viewport');
                    if(identity.left<rr.left-1||identity.right>rr.right+1)return fail('sticky OS identity outside viewport');
                }
                return null;
            },width);
            if(geometry)throw Error('Analisis layout '+width+' '+fixture+' '+JSON.stringify(geometry));
            const table=analysisPage.locator('tr[data-analysis-os="23000"]');
            if(fixture==='analysis-expanded'){
                await table.getByText('1,200.00',{exact:true}).waitFor();
                await table.getByText('+100.0%',{exact:true}).waitFor();
                await analysisPage.getByRole('heading',{name:'Butiran Perbelanjaan OS23000'}).waitFor();
                if(await analysisPage.locator('.analysis-detail-panel:not([hidden])').count()!==1)throw Error('Direct detail expected');
                const hist=analysisPage.locator('#analysis-detail-23000 [data-analysis-detail-kind="history"]').first();
                const abm=analysisPage.locator('#analysis-detail-23000 [data-analysis-detail-kind="abm"]').first();
                if((await hist.locator('td').allTextContents()).join('|')!=='500.00|800.00|600.00|—|—|—')throw Error('History values not aligned to all year columns');
                if((await abm.locator('td').allTextContents()).join('|')!=='—|—|—|1,200.00|—|—')throw Error('ABM breakdown not aligned to selected perspective');
                if(!(await analysisPage.locator('thead th.analysis-reference').innerText()).includes('Belanja 2026'))throw Error('Comparison year not visibly highlighted');
                if((await table.locator('td.analysis-reference').innerText()).trim()!=='600.00')throw Error('Comparison amount not highlighted');
            }else if(fixture==='analysis-final'){
                await table.getByText('800.00',{exact:true}).last().waitFor();
                await table.getByText('+60.0%',{exact:true}).waitFor();
                if(!(await analysisPage.locator('thead th.analysis-reference').innerText()).includes('Belanja 2024'))throw Error('Comparison year not visibly highlighted');
            }else if(fixture==='analysis-negative'){
                await table.locator('.analysis-negative').filter({hasText:/^-100\.00$/}).waitFor();
                await table.locator('.analysis-negative').filter({hasText:/^-40\.0%$/}).waitFor();
            }else if(fixture==='analysis-all'||fixture==='analysis-all-final'){
                if(await analysisPage.locator('.analysis-detail-panel:not([hidden])').count()!==2||await analysisPage.locator('[data-analysis-os] [aria-expanded="true"]').count()!==2)throw Error('Expand all must open both scoped OS');
                const hist=analysisPage.locator('#analysis-detail-23000 [data-analysis-detail-kind="history"]').first();
                const abm=analysisPage.locator('#analysis-detail-23000 [data-analysis-detail-kind="abm"]').first();
                if((await hist.locator('td').allTextContents()).join('|')!=='500.00|800.00|600.00|—|—|—')throw Error('Expanded history changed');
                const expected=fixture==='analysis-all'?'1,200.00':'800.00';
                if((await abm.locator('td').allTextContents()).join('|')!=='—|—|—|'+expected+'|—|—')throw Error('Selected ABM detail perspective is wrong');
                const collapseValue=await analysisPage.locator('[data-analysis-collapse-all]').getAttribute('value');
                if(collapseValue!==''||!await analysisPage.locator('[data-analysis-expand-all]').isDisabled())throw Error('Bulk expansion states wrong');
                const one=await analysisPage.locator('[data-analysis-os="11000"] .analysis-expand').getAttribute('href');
                if(new URL(one).searchParams.get('butiran')!=='23000')throw Error('Individual collapse must preserve other expansion');
            }else if(fixture==='analysis-all-collapsed'){
                if(await analysisPage.locator('.analysis-detail-panel:not([hidden])').count()||!await analysisPage.locator('[data-analysis-collapse-all]').isDisabled())throw Error('Collapsed controls incorrect');
                const expandValue=await analysisPage.locator('[data-analysis-expand-all]').getAttribute('value');
                if(expandValue!=='semua'||await analysisPage.locator('.analysis-detail-panel[hidden]').count()!==2)throw Error('Preloaded details or native expand fallback missing');
            }else if(fixture==='analysis-verified-mapping'){
                const matched=analysisPage.locator('[data-analysis-detail-kind="matched"]');
                if(await matched.count()!==1||(await matched.locator('th').textContent()).trim()!=='010801 - Bayaran Lebih Masa')throw Error('Verified historical and ABM identity not aligned');
                if((await matched.locator('td').allTextContents()).join('|')!=='2,000.00|2,100.00|2,304.92|+304.92|+15.3%')throw Error('Mapped detail amounts or difference incorrect');
                if(await analysisPage.getByText('PEGAWAI SINTETIK',{exact:true}).count())throw Error('Personal detail exposed');
            }else{
                if(!(await analysisPage.locator('#analysis-compare').isDisabled())||await analysisPage.locator('thead th.analysis-reference').count())throw Error('Unverified year available');
                await analysisPage.locator('[data-analysis-detail-kind="abm"]').first().waitFor();
            }
            if(!await analysisPage.locator('.analysis-legend').getByText('— Tiada nilai atau tidak berkenaan. Beza (%) tidak dapat dikira jika belanja asas sifar atau tiada.',{exact:true}).isVisible()||
                !await analysisPage.locator('.analysis-legend').getByText('* Anggaran belum lengkap.',{exact:true}).isVisible())throw Error('Required legend missing');
            await analysisPage.screenshot({path:'storage/app/ui-qa/'+fixture+'-'+width+'.png',fullPage:true});
        }
    }
    await analysisPage.goto('http://127.0.0.1:4173/analysis-final.html');
    await analysisPage.locator('[data-analysis-filters]').evaluate(form=>form.addEventListener('submit',e=>{e.preventDefault();form.dataset.submitted='yes';}));
    await analysisPage.locator('#analysis-activity').selectOption({index:1});
    if(await analysisPage.locator('#analysis-ptj').inputValue()!==''||await analysisPage.locator('#analysis-os').inputValue()!==''||await analysisPage.locator('[data-analysis-filters]').getAttribute('data-submitted')!=='yes')throw Error('Analisis cascade did not reset dependent controls');
    await analysisPage.goto('http://127.0.0.1:4173/analysis-all.html');
    await analysisPage.locator('[data-analysis-filters]').evaluate(form=>form.addEventListener('submit',e=>{e.preventDefault();form.dataset.openScope=new FormData(form).get('butiran')??'';}));
    await analysisPage.route('**/tahun-perbandingan',route=>route.fulfill({status:204}));
    await analysisPage.locator('#analysis-compare').selectOption('2025');
    await analysisPage.waitForFunction(()=>document.querySelector('[data-analysis-filters]').dataset.openScope!==undefined);
    await analysisPage.unroute('**/tahun-perbandingan');
    if(await analysisPage.locator('[data-analysis-filters]').getAttribute('data-open-scope')!=='11000,23000')throw Error('Comparison year must preserve expanded OS');
    await analysisPage.locator('#analysis-activity').selectOption({index:1});
    if(await analysisPage.locator('[data-analysis-filters]').getAttribute('data-open-scope')!=='')throw Error('Changed scope must clear open OS');
    // Expansion is a synchronous visibility toggle: block any report request
    // and prove that the same table nodes, context, and authorized amounts remain.
    let expansionRequests=0;
    await analysisPage.route('**/analisis-bidaan?**',async route=>{expansionRequests++;await route.abort();});
    for(const width of [1440,390,320]){
        await analysisPage.setViewportSize({width,height:900});
        await analysisPage.goto('http://127.0.0.1:4173/analysis-all-collapsed.html');
        const immediate=await analysisPage.evaluate(()=>{
            const form=document.querySelector('[data-analysis-filters]'),table=form.querySelector('.analysis-table');
            const expand=form.querySelector('[data-analysis-expand-all]'),collapse=form.querySelector('[data-analysis-collapse-all]');
            const row=form.querySelector('[data-analysis-os="23000"] .analysis-expand');
            const region=form.querySelector('.analysis-scroll');region.scrollLeft=region.scrollWidth;const left=region.scrollLeft;
            const visible=()=>form.querySelectorAll('.analysis-detail-panel:not([hidden])').length;
            const samples=[];
            let start=performance.now();expand.click();samples.push(performance.now()-start);
            if(visible()!==2||!expand.disabled||collapse.disabled||form.querySelector('.analysis-table')!==table||region.scrollLeft!==left)throw Error('Expand all not immediate');
            start=performance.now();collapse.click();samples.push(performance.now()-start);
            if(visible()!==0||!collapse.disabled||expand.disabled)throw Error('Collapse all not immediate');
            start=performance.now();row.click();samples.push(performance.now()-start);
            if(visible()!==1||row.getAttribute('aria-expanded')!=='true'||!row.hasAttribute('aria-controls'))throw Error('Individual expansion not immediate');
            start=performance.now();row.click();samples.push(performance.now()-start);
            if(visible()!==0||row.getAttribute('aria-expanded')!=='false'||form.querySelector('.analysis-table')!==table)throw Error('Individual collapse not immediate');
            if(form.querySelector('#analysis-compare').value!=='2026'||new URL(location.href).searchParams.get('banding')!=='2026')throw Error('Comparison context changed');
            return samples;
        });
        console.log('Batch 162 synchronous expand/collapse at '+width+'px: '+immediate.map(t=>t.toFixed(2)+'ms').join(', '));
        if(expansionRequests!==0)throw Error('Expansion requested the server');
        await analysisPage.locator('[data-analysis-expand-all]').focus();
        await analysisPage.locator('[data-analysis-expand-all]').press('Enter');
        if(!await analysisPage.locator('[data-analysis-collapse-all]').evaluate(el=>document.activeElement===el))throw Error('Expand all focus not restored');
        await analysisPage.locator('[data-analysis-collapse-all]').press('Enter');
        if(!await analysisPage.locator('[data-analysis-expand-all]').evaluate(el=>document.activeElement===el))throw Error('Collapse all focus not restored');
    }
    if(expansionRequests!==0)throw Error('Expansion must make zero report requests');
    await analysisPage.unroute('**/analisis-bidaan?**');

    // Native HTML GET fallback works with JavaScript switched off.
    const native=await browser.newPage({javaScriptEnabled:false});
    let fallbackRequests=0;
    await native.route('**/analisis-bidaan?**',async route=>{
        const open=new URL(route.request().url()).searchParams.get('butiran')==='semua';
        fallbackRequests++;
        await route.fulfill({status:200,contentType:'text/html',body:layoutFs.readFileSync(joinLayoutPath('storage/app/ui-qa',open?'analysis-all.html':'analysis-all-collapsed.html'),'utf8')});
    });
    await native.goto('http://127.0.0.1:4173/analysis-all-collapsed.html');
    await native.locator('[data-analysis-expand-all]').click();
    await native.locator('[data-analysis-expand-all]:disabled').waitFor();
    if(await native.locator('.analysis-detail-panel:not([hidden])').count()!==2||fallbackRequests!==1)throw Error('Native expand GET fallback failed');
    await native.locator('[data-analysis-collapse-all]').click();
    await native.locator('[data-analysis-collapse-all]:disabled').waitFor();
    if(await native.locator('.analysis-detail-panel:not([hidden])').count()||fallbackRequests!==2)throw Error('Native collapse GET fallback failed');
    await native.close();
    // Batch 163: full long Malay labels and financial columns remain contained and stable.
    for(const width of [2560,1920,1440,1024,768,600,390,320]){
        await analysisPage.setViewportSize({width,height:900});
        await analysisPage.goto('http://127.0.0.1:4173/analysis-long-labels.html');
        const check=await analysisPage.evaluate(()=>{
            const table=document.querySelector('.analysis-table'), region=document.querySelector('.analysis-scroll');
            const header=()=>[...table.tHead.rows[0].cells].map(c=>({left:c.offsetLeft,width:c.offsetWidth}));
            const baseline=JSON.stringify(header());
            const toggle=table.querySelector('[data-analysis-os="22000"] .analysis-expand');
            const expand=document.querySelector('[data-analysis-expand-all]'), collapse=document.querySelector('[data-analysis-collapse-all]');
            const test=()=>{
                if(JSON.stringify(header())!==baseline)throw Error('Column movement');
                if(document.documentElement.scrollWidth>innerWidth+1)throw Error('Page overflow');
                for(const row of table.querySelectorAll('.analysis-detail-panel:not([hidden]) .analysis-detail-line')){
                    const cell=row.cells[0],rect=cell.getBoundingClientRect(), style=getComputedStyle(cell);
                    const range=document.createRange();range.selectNodeContents(cell);
                    if(style.whiteSpace==='nowrap'||[...range.getClientRects()].some(r=>r.right>rect.right-parseFloat(style.paddingRight)+1||r.left<rect.left+parseFloat(style.paddingLeft)-1))throw Error('Detail label crosses column: '+cell.textContent);
                    if([...row.cells].some(c=>c.scrollWidth>c.clientWidth+1))throw Error('Cell overflow');
                }
            };
            test();toggle.click();test();
            const label=table.querySelector('#analysis-detail-22000 .analysis-detail-line th');
            const range=document.createRange();range.selectNodeContents(label);
            if(range.getClientRects().length<2)throw Error('Long label did not wrap');
            expand.click();test();
            collapse.click();test();
            toggle.click();test();
            return {columns:header().map(c=>c.width),scrollWidth:region.scrollWidth,clientWidth:region.clientWidth};
        });
        console.log('Batch 163 widths '+width+'px: '+JSON.stringify(check));
        await analysisPage.screenshot({path:'storage/app/ui-qa/batch-163-long-labels-'+width+'.png',fullPage:true});
    }
    await analysisPage.close();
}
/* ABM-SPACING-01: measure rendered edge-to-edge spacing, not just outer
   workspace anchors. Do not flatten intended dense/mobile variants. */
{
 const page=await browser.newPage();
 const fixtures=['review-bid-list','submitted-overtime-review','review-filter-empty','review-discussion-workspace','review-resubmission-note','review-unavailable-detail'];
 for(const width of [1920,1440,768,600,390,320]){
  await page.setViewportSize({width,height:900});
  let resultTop=null;
  for(const fixture of fixtures){
   await page.goto('http://127.0.0.1:4173/'+fixture+'.html');
   const report=await page.locator('main#content').evaluate((main,w)=>{
    const r=e=>e.getBoundingClientRect(), s=e=>getComputedStyle(e);
    const near=(a,b)=>Math.abs(a-b)<=1;
    const visible=e=>{const b=r(e);return b.width>1&&b.height>1&&s(e).display!=='none'&&s(e).visibility!=='hidden'&&!e.hidden;};
    const fail=(reason,actual)=>({reason,actual});
    if(main.dataset.pageSpacing!=='stack')return fail('missing shared stack',main.dataset.pageSpacing);
    const blocks=[...main.children].filter(e=>visible(e)&&!['fixed','absolute'].includes(s(e).position));
    for(let i=1;i<blocks.length;i++){
      const actual=r(blocks[i]).top-r(blocks[i-1]).bottom;
      if(!near(actual,24))return fail('major section gap '+blocks[i].className,actual);
    }
    for(const h of main.querySelectorAll('.abm-section-heading')){
      const next=h.nextElementSibling;
      if(next&&visible(next)&&next.matches('.review-filter-toolbar,.review-summary-table')&&!near(r(next).top-r(h).bottom,12))return fail('heading/content gap',r(next).top-r(h).bottom);
    }
    for(const dt of main.querySelectorAll('.bid-context-facts dt')){
      if(dt.nextElementSibling&&visible(dt)&&!near(r(dt.nextElementSibling).top-r(dt).bottom,8))return fail('fact label/value gap',r(dt.nextElementSibling).top-r(dt).bottom);
    }
    let origin=null;
    const result=main.querySelector('.abm-result-region');
    if(result){
      const count=result.querySelector('.review-result-count'), surface=result.querySelector(':scope > .review-financial-table,:scope > .empty-state');
      if(!count||!surface||!near(r(surface).top-r(count).bottom,12))return fail('result surface gap',surface&&count?r(surface).top-r(count).bottom:null);
      origin=r(surface).top-r(result).top;
      const pagination=result.querySelector(':scope > .pagination');
      if(pagination&&!near(parseFloat(s(pagination).paddingTop),12))return fail('pagination top padding',s(pagination).paddingTop);
    }
    for(const table of main.querySelectorAll('.review-queue .review-summary-table,.review-os-summary-table')){
      const narrow=table.classList.contains('review-os-summary-table')&&table.clientWidth<=480;
      const cards=narrow||(table.closest('.review-queue')&&w<768);
      const bounds=r(table);
      if(!cards){
        const heading=table.querySelector('.review-action-heading');
        if(heading&&visible(heading)&&(!near(parseFloat(s(heading).paddingInlineStart),16)||!near(parseFloat(s(heading).paddingInlineEnd),16)))return fail('action heading symmetric padding',[s(heading).paddingInlineStart,s(heading).paddingInlineEnd]);
        const inner=table.querySelector('thead tr > :nth-child(2)');
        if(inner&&visible(inner)&&!near(parseFloat(s(inner).paddingInlineStart),12))return fail('ordinary interior padding',s(inner).paddingInlineStart);
      }
      for(const cell of table.querySelectorAll('tbody :is(.review-action-cell,.review-queue-action)')){
        const actions=[...cell.querySelectorAll('.button.icon-button')].filter(visible);
        if(!actions.length)continue;
        if(cards){
          if(table.scrollWidth>table.clientWidth+1||actions.some(a=>r(a).left<bounds.left-1||r(a).right>bounds.right+1||r(a).height<(w<768?43:39)))return fail('mobile action clipped or undersized',table.scrollWidth-table.clientWidth);
        }else{
          const c=r(cell), left=Math.min(...actions.map(a=>r(a).left)),right=Math.max(...actions.map(a=>r(a).right));
          if(!near((left+right)/2,(c.left+c.right)/2))return fail('action group physical center offset',(left+right-c.left-c.right)/2);
        }
      }
    }
    if(document.documentElement.scrollWidth>innerWidth+1)return fail('document overflow',document.documentElement.scrollWidth-innerWidth);
    return {origin};
   },width);
   if(report.reason)throw Error('ABM spacing '+fixture+' at '+width+': '+report.reason+' '+JSON.stringify(report.actual));
   if(fixture==='submitted-overtime-review')resultTop=report.origin;
   if(fixture==='review-filter-empty'&&Math.abs(report.origin-resultTop)>1)throw Error('ABM result state origin shifted at '+width+': '+report.origin+' vs '+resultTop);
   if([1440,390].includes(width))await page.screenshot({path:'storage/app/ui-qa/spacing-'+fixture+'-'+width+'.png',fullPage:true});
  }
 }
 // Confirm impacted shared peers, not just the Semakan component.
 await page.setViewportSize({width:1440,height:900});
 await page.goto('http://127.0.0.1:4173/program-create.html');
 const sectionGaps=await page.locator('.program-section').evaluateAll(nodes=>nodes.slice(1).flatMap((n,i)=>n.parentElement===nodes[i].parentElement?[n.getBoundingClientRect().top-nodes[i].getBoundingClientRect().bottom]:[]));
 if(!sectionGaps.length||sectionGaps.some(g=>Math.abs(g-24)>1))throw Error('Programme structural gaps differ '+JSON.stringify(sectionGaps));
 for(const permissionFixture of ['permissions-category','permissions-ptj','permissions-workplace']){
  await page.goto('http://127.0.0.1:4173/'+permissionFixture+'.html');
  const permissionGaps=await page.locator('[data-permission-activity]').evaluateAll(nodes=>nodes.slice(1).flatMap((n,i)=>n.parentElement===nodes[i].parentElement?[n.getBoundingClientRect().top-nodes[i].getBoundingClientRect().bottom]:[]));
  if(!permissionGaps.length||permissionGaps.some(g=>Math.abs(g-16)>1))throw Error('Permission accordion gaps differ in '+permissionFixture+': '+JSON.stringify(permissionGaps));
 }
 await page.close();
}
console.log('ABM-SPACING-01 rendered section gaps, heading proximity, fact spacing, state origins, table action centering and responsive action visibility passed.');



/* AD-010 Excel extraction: native radios, searchable scope and recoverable download lifecycle. */
{
    const exportPage=await browser.newPage();
    for(const width of [1920,1440,768,600,390,320]){
        await exportPage.setViewportSize({width,height:900});
        await exportPage.goto('http://127.0.0.1:4173/excel-export.html');
        await exportPage.getByRole('heading',{name:'Jana Laporan',exact:true}).waitFor();
        if(await exportPage.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Excel export document overflow '+width);
        if(width>=768&&(await exportPage.locator('.cycle').textContent()).trim()!=='Kitaran ABM 2028')throw Error('Reporting context header mismatch');
        if(await exportPage.locator('[data-export-context-submit]').isVisible())throw Error('Export context fallback visible with JS');
        const radios=exportPage.locator('input[name="skop"]');
        for(const radio of await radios.all()){
            const rect=await radio.boundingBox(),label=await radio.locator('..').boundingBox();
            if(!rect||rect.width>20||rect.height>20||label.height<(width<768?44:40)-1)throw Error('Native radio/target sizing '+width);
        }
        const reason=exportPage.locator('#export-reason');
        if(!await reason.isVisible()||await reason.getAttribute('required')===null)throw Error('Full scope active payroll reason must be required');
        if(await exportPage.locator('[data-export-selection="os"]').isVisible())throw Error('OS choices must be hidden for Keseluruhan Data');
        await exportPage.locator('input[name="skop"][value="os"]').check();
        const bidChoices=exportPage.locator('[data-export-selection="bidaan"]');
        const osChoices=exportPage.locator('[data-export-selection="os"]');
        if(!await osChoices.isVisible()||await bidChoices.isVisible())throw Error('Selected OS scope UI incorrect');
        const bidInput=bidChoices.locator('input[type="checkbox"]').first();
        const osInput=osChoices.locator('input[type="checkbox"]:not([data-export-reason-required])').first();
        if(!(await bidChoices.evaluate(el=>el.disabled)) || !(await bidInput.isDisabled()) || !(await osInput.isEnabled()))throw Error('Inactive scope inputs must be disabled');
        await osChoices.locator('summary').click();
        await osInput.check();
        if(await reason.isVisible())throw Error('Non-payroll OS should not require reason');
        if((await osChoices.locator('[data-export-count]').textContent()).trim()!=='1 dipilih')throw Error('OS selection count');
        const search=osChoices.locator('[data-export-search]');
        await search.fill('no-match-xyz');
        if(!await osChoices.locator('[data-export-no-results]').isVisible()||!await osInput.isChecked())throw Error('Search must retain hidden selected values');
        await search.press('Enter');
        await search.fill('23000');if(!await osInput.isVisible())throw Error('Search by OS code');
        await search.press('Escape');
        if(await osChoices.locator('details').getAttribute('open')!==null)throw Error('Escape did not close dropdown');
        await exportPage.locator('input[name="skop"][value="bidaan"]').check();
        if(!(await osInput.isDisabled()) || !(await bidInput.isEnabled()))throw Error('Scope change must disable and enable respective inputs');
        await bidChoices.locator('summary').click();await bidInput.check();
        const payload=await exportPage.locator('[data-export-form]').evaluate(form=>Array.from(new FormData(form).keys()));
        if(payload.includes('os_ids[]')||!payload.includes('bidaan_ids[]'))throw Error('Inactive OS selection must not be submitted');
        if(!await reason.isVisible())throw Error('Selected draft payroll Bid requires reason');
        await exportPage.locator('input[name="skop"][value="os"]').check();
        const osPayload=await exportPage.locator('[data-export-form]').evaluate(form=>Array.from(new FormData(form).keys()));
        if(osPayload.includes('bidaan_ids[]')||!osPayload.includes('os_ids[]')||osPayload.includes('alasan'))throw Error('Inactive Bid/reason must not submit');
        await osChoices.locator('summary').click();
        await osChoices.locator('[data-export-clear]').click();
        if(await osInput.isChecked()||(await osChoices.locator('[data-export-count]').textContent()).trim()!=='0 dipilih')throw Error('Clear selected');
        const downloadButton=exportPage.locator('[data-export-form] button[type="submit"]');
        const excelStyle=await downloadButton.evaluate(button=>{
            const s=getComputedStyle(button);
            const colours=[s.color,s.backgroundColor,s.borderTopColor];
            const luminance=rgb=>rgb.match(/\d+/g).slice(0,3).map(v=>{const x=Number(v)/255;return x<=.04045?x/12.92:((x+.055)/1.055)**2.4;}).reduce((v,x,i)=>v+x*[.2126,.7152,.0722][i],0);
            const contrast=(a,b)=>{const [x,y]=[luminance(a),luminance(b)].sort((x,y)=>y-x);return (x+.05)/(y+.05);};
            return {ink:colours[0],surface:colours[1],border:colours[2],textContrast:contrast(colours[0],colours[1]),borderContrast:contrast(colours[2],colours[1]),radius:s.borderRadius,icon:button.querySelector('svg path')?.getAttribute('d'),hiddenIcon:button.querySelector('svg')?.getAttribute('aria-hidden')};
        });
        if(excelStyle.ink!=='rgb(24, 92, 55)'||excelStyle.surface!=='rgb(228, 241, 233)'||excelStyle.border!=='rgb(16, 124, 65)'||excelStyle.textContrast<4.5||excelStyle.borderContrast<3||excelStyle.radius!=='4px'||!excelStyle.icon?.startsWith('M5 3h10l4 4v14H5z')||excelStyle.hiddenIcon!=='true')throw Error('Excel button design '+width+': '+JSON.stringify(excelStyle));
        if(await downloadButton.innerText()!=='Ekstrak Excel'||!await exportPage.getByRole('button',{name:'Ekstrak Excel',exact:true}).isVisible())throw Error('Excel accessible label');
        await downloadButton.hover();
        if(await downloadButton.evaluate(b=>getComputedStyle(b).backgroundColor)!=='rgb(210, 233, 218)')throw Error('Excel hover');
        console.log('Batch 164 Excel button '+width+'px: '+JSON.stringify(excelStyle));
        await downloadButton.click();
        if(!await osChoices.locator('[data-export-selection-error]').isVisible())throw Error('Missing selection validation');
        await osInput.check();
        await exportPage.screenshot({path:'storage/app/ui-qa/excel-export-'+width+'.png',fullPage:true});
        if(width===1440){
            const downloadUrl=await exportPage.locator('[data-export-form]').evaluate(form=>form.action);
            let requests=0;
            await exportPage.route(downloadUrl,async route=>{
                requests++;
                await new Promise(resolve=>setTimeout(resolve,300));
                await route.fulfill({status:200,headers:{'Content-Type':'application/octet-stream','Content-Disposition':'attachment; filename="abm-export-test.xlsx"'},body:'synthetic browser download fixture'});
            });
            for(let attempt=0;attempt<2;attempt++){
                const pending=exportPage.waitForEvent('download');
                await downloadButton.click();
                if(await downloadButton.getAttribute('aria-busy')!=='true'||await downloadButton.isEnabled())throw Error('Download in-flight guard');
                if(await downloadButton.evaluate(b=>getComputedStyle(b).backgroundColor)!=='rgb(228, 234, 240)')throw Error('Download busy neutral state');
                await exportPage.locator('[data-export-form]').evaluate(form=>form.requestSubmit());
                const download=await pending;
                if(await download.failure()!==null||!(await downloadButton.isEnabled())||await downloadButton.getAttribute('aria-busy')==='true')throw Error('Attachment must permit subsequent export');
                if(await downloadButton.evaluate(b=>getComputedStyle(b).borderTopColor)!=='rgb(16, 124, 65)')throw Error('Excel colour restored after download');
                if(requests!==attempt+1)throw Error('Duplicate download');
            }
            await exportPage.unroute(downloadUrl);
            await exportPage.route(downloadUrl,route=>route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{alasan:['Nyatakan alasan akses Superadmin.']}})}));
            await downloadButton.click();await exportPage.locator('#export-reason-error:visible').waitFor();
            if(!await reason.isVisible()||!await osInput.isChecked()||!await downloadButton.isEnabled())throw Error('Validation recovery/retained selection');
            await reason.fill('Ujian sintetik');await exportPage.unroute(downloadUrl);
            await exportPage.route(downloadUrl,route=>route.fulfill({status:503,body:'Unavailable'}));
            await downloadButton.click();await exportPage.locator('[data-export-error]:visible').waitFor();
            if(!await downloadButton.isEnabled()||!await osInput.isChecked())throw Error('Server failure recovery');
            await exportPage.screenshot({path:'storage/app/ui-qa/excel-export-error-'+width+'.png',fullPage:true});
            await exportPage.unroute(downloadUrl);
        }
    }
    await exportPage.close();
    const native=await browser.newContext({javaScriptEnabled:false});
    const fallback=await native.newPage();
    await fallback.goto('http://127.0.0.1:4173/excel-export.html');
    if(!await fallback.locator('[data-export-context-submit]').isVisible())throw Error('No JS context fallback');
    await fallback.locator('input[name="skop"][value="os"]').check();
    await fallback.locator('[data-export-selection="os"] summary').click();
    const nativeInput=fallback.locator('[data-export-selection="os"] input[type="checkbox"]').first();
    await nativeInput.check();
    if(!await nativeInput.isChecked())throw Error('Native checkbox fallback unavailable');
    await native.close();
}
console.log('Ekstrak Excel radio sizing, searchable disclosure, selected counts, validation, duplicate guard, repeat downloads, recovery and native fallback passed.');
/* Batch 156: exact OS25000 summary, numeric alignment, local paste feedback and Malay native validation. */
{
    const p=await browser.newPage();
    for(const width of [1440,390]){
        await p.setViewportSize({width,height:900});
        await p.goto('http://127.0.0.1:4173/rumusan-makanan-minuman.html');
        const summary=p.getByRole('region',{name:'Rumusan Anggaran',exact:true});
        for(const [category,amount] of [['Air Minuman','52.50'],['Biskut','75.00'],['Gula-gula','60.00'],['Kekacang','90.00']]){
            const row=summary.getByRole('row').filter({hasText:category});
            if(await row.count()!==1||!(await row.textContent()).includes(amount))throw Error('Food category summary '+category);
        }
        if(!(await summary.getByRole('row').last().textContent()).includes('277.50')
            ||!await summary.getByText('1 butiran belum lengkap',{exact:false}).count()
            ||await p.getByRole('heading',{name:'Senarai Butiran Anggaran',exact:true}).count()
            ||await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('OS25000 summary scope/total or layout');
        await p.screenshot({path:'storage/app/ui-qa/rumusan-makanan-minuman-'+width+'.png',fullPage:true});
        await p.goto('http://127.0.0.1:4173/rumusan-makanan-minuman-empty.html');
        const empty=p.getByRole('region',{name:'Rumusan Anggaran',exact:true});
        if(!await empty.getByText('Tiada butiran lengkap untuk dirumuskan.').count()||await empty.getByRole('table').count())throw Error('Empty food summary must not manufacture a total');
        await p.goto('http://127.0.0.1:4173/utilities-populated.html');
        const numbers=p.locator('input[data-field=bil_bulan],input[data-grid-add-count]');
        if(await numbers.count()<2||!(await numbers.evaluateAll(els=>els.every(el=>getComputedStyle(el).textAlign==='right'&&getComputedStyle(el).fontVariantNumeric.includes('tabular-nums')))))throw Error('Integer month and add-count alignment '+width);
        await p.goto('http://127.0.0.1:4173/rental-populated.html');
        const cell=p.locator('input[data-field=bil_unit]:not([readonly])').first();
        const serverError=p.locator('[data-grid-error]'),pasteError=p.locator('[data-grid-paste-error]');
        const paste=async (text)=>cell.evaluate((x,val)=>{const d=new DataTransfer();d.setData('text/plain',val);x.dispatchEvent(new ClipboardEvent('paste',{clipboardData:d,bubbles:true,cancelable:true}));},text);
        await paste(Array(20).fill('1').join('\t'));
        if(!await pasteError.isVisible()||await serverError.isVisible()||!(await pasteError.textContent()).includes('Tampal hanya lajur input'))throw Error('Rejected paste must use local alert only');
        await paste('2\n3');
        if(await pasteError.isVisible()||await cell.inputValue()!=='2'||await serverError.isVisible())throw Error('Accepted paste must clear only local warning');
        // Exercise real form response handling with a synthetic server error, not a persisted write.
        const url=await p.locator('[data-anggaran-grid]').evaluate(el=>el.action);
        await p.route(url,route=>route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{'rekod.0.bil_unit':['Semak kuantiti di pelayan.']}})}));
        await p.getByRole('button',{name:'Simpan Draf',exact:true}).click();
        await p.waitForFunction(()=>document.querySelector('[data-grid-error]')?.textContent.includes('Semak kuantiti di pelayan.'));
        await paste(Array(20).fill('1').join('\t'));await paste('4\n5');
        if(await pasteError.isVisible()||!await serverError.isVisible()||!(await serverError.textContent()).includes('Semak kuantiti di pelayan.')||await cell.inputValue()!=='4')throw Error('Paste must not erase unrelated server feedback');
        await p.unroute(url);
        await p.goto('http://127.0.0.1:4173/program-create.html');
        const back=p.getByRole('link',{name:'Kembali ke Senarai',exact:true});
        if(!await back.evaluate(el=>el.classList.contains('return-action')&&getComputedStyle(el).backgroundColor==='rgb(251, 237, 237)'))throw Error('Programme back action not muted red');
        const group=p.locator('[data-person-group=peserta]');
        await group.locator('[data-add-person]').click();
        const row=group.locator('[data-person-row]').last();
        const category=row.locator('[data-person-category]'),count=row.locator('[data-person-count]'),classification=row.locator('[data-person-class]');
        const validity=async locator=>locator.evaluate(el=>({valid:el.checkValidity(),message:el.validationMessage}));
        let result=await validity(category);
        if(result.valid||result.message!=='Sila pilih Kategori.')throw Error('Native required select not Malay');
        await category.evaluate(el=>el.setCustomValidity('Ralat komponen lain.'));
        await count.fill('2');
        if((await validity(category)).message!=='Ralat komponen lain.')throw Error('Localise only owned native messages');
        await category.evaluate(el=>el.setCustomValidity(''));
        await category.selectOption('AKP');
        if(!(await validity(category)).valid)throw Error('Corrected category stranded by custom validity');
        await count.fill('0');result=await validity(count);
        if(result.valid||result.message!=='Bilangan mesti sekurang-kurangnya 1.')throw Error('Native count minimum not Malay');
        await count.fill('1.5');result=await validity(count);
        if(result.valid||result.message!=='Masukkan nombor bulat bagi Bilangan.')throw Error('Native step validation not preserved in Malay');
        await count.fill('2');if(!(await validity(count)).valid)throw Error('Count correction not recovered');
        await classification.fill('9');result=await validity(classification);
        if(result.valid||result.message!=='Gred tidak boleh melebihi 8.')throw Error('Native classification maximum not Malay');
        await category.selectOption('Pegawai');await classification.fill('9');
        if(!(await validity(classification)).valid)throw Error('Dependent category constraints stuck');
        await p.evaluate(()=>scrollTo(0,0));
        await p.screenshot({path:'storage/app/ui-qa/batch-156-program-'+width+'.png',fullPage:true});
    }
    await p.close();
}
console.log('Batch 156 food summary, numeric alignment, paste recovery, Kembali and native Malay validation passed.');

/* Batch 157: reproduce and close five targeted technical UAT findings. */
{
    const p=await browser.newPage();
    for(const width of [1920,1440,390,320]){
        await p.setViewportSize({width,height:900});
        await p.goto('http://127.0.0.1:4173/batch-157-proposal-long.html');
        const facts=await p.locator('.proposal-origin').evaluate(el=>({
            overflow:document.documentElement.scrollWidth>innerWidth+1,
            values:[...el.querySelectorAll('dd')].map(dd=>{
                const range=document.createRange();range.selectNodeContents(dd);
                return {text:dd.textContent,lines:range.getClientRects().length,width:dd.clientWidth};
            })
        }));
        if(facts.overflow||!facts.values[2].text.includes('SMK Kompleks Mengabang Telipot')||!facts.values[3].text.includes('OS26000')
            ||(width>=1440&&(facts.values[2].lines!==1||facts.values[3].lines!==1)))throw Error('Long proposal context at '+width+': '+JSON.stringify(facts));
        await p.screenshot({path:'storage/app/ui-qa/batch-157-proposal-'+width+'.png',fullPage:true});
        await p.goto('http://127.0.0.1:4173/program-create.html');
        const table=p.locator('.program-os-list table'),master=table.locator('[data-select-all]'),rows=table.locator('[data-program-os-select]:not([data-travel-kind]):enabled');
        if(await rows.count()<2||await master.isDisabled())throw Error('Programme master fixture missing eligible OS');
        await rows.first().check();
        if(!await master.evaluate(e=>e.indeterminate))throw Error('Programme master did not indicate partial selection');
        await master.click();
        if(!await master.isChecked()||!await rows.evaluateAll(els=>els.every(e=>e.checked)))throw Error('Programme master cannot select all at '+width);
        await master.click();
        if(await master.isChecked()||!await rows.evaluateAll(els=>els.every(e=>!e.checked)))throw Error('Programme master cannot clear at '+width);
        if(width<768&&!await table.getByText('Pilih semua OS',{exact:true}).isVisible())throw Error('Mobile master needs visible label');
        await p.screenshot({path:'storage/app/ui-qa/batch-157-program-'+width+'.png',fullPage:true});
        await p.goto('http://127.0.0.1:4173/program-travel-budget.html');
        const travel=p.locator('[data-travel-kind]');
        if(!await travel.count()||!await travel.evaluateAll(els=>els.every(el=>el.disabled)))throw Error('Travel choice no longer derived');
        const eligible=p.locator('.program-os-list [data-select-all]');
        if(!await eligible.isDisabled())throw Error('Travel-only master should remain disabled');
        await p.goto('http://127.0.0.1:4173/batch-157-program-recovery.html');
        const reload=new URL(await p.getByRole('link',{name:'Muat semula halaman',exact:true}).getAttribute('href'));
        if(!reload.searchParams.get('asal_anggaran')||reload.searchParams.get('jenis')!=='Umum'||reload.searchParams.get('pakej')!=='1')
            throw Error('Programme error reload lost validated create context');
        await p.goto('http://127.0.0.1:4173/benefits-populated.html');
        const row=p.locator('[data-grid-body] tr').first(),field=key=>row.locator('[data-field='+key+']'),
            amount=row.locator('[data-output=preview]'),basis=row.locator('[data-output=basis]');
        const job=await field('jawatan').inputValue();
        if(await amount.textContent()!=='500.00')throw Error('Benefits fixed-rate fixture');
        await field('gred').selectOption('');
        if(await amount.textContent()!=='—'||await basis.textContent()!=='Lengkapkan pilihan rujukan dalam rekod ini.')throw Error('Incomplete grade confused with no matching rate');
        await field('gred').selectOption('DG9');
        if(await amount.textContent()!=='500.00'||!(await basis.textContent()).includes('Kadar rujukan mengikut gred'))throw Error('Benefits rate recovery');
        await field('jawatan').selectOption('PENGARAH PENDIDIKAN NEGERI');await field('gred').selectOption('VU7');
        if(await amount.textContent()!=='—'||!(await basis.textContent()).includes('Tiada padanan kadar'))throw Error('Unavailable grade rate falsely matched');
        await field('jawatan').selectOption(job);await field('gred').selectOption('DG9');await field('kategori1').selectOption('Bayaran Balik Yuran');
        if(await amount.textContent()!=='—'||await field('kadar').inputValue()!==''||!(await basis.textContent()).includes('Isi Tujuan Yuran dan Kadar'))throw Error('Manual rate incorrectly treated as missing reference');
    }
    await p.close();
}
console.log('Batch 157: nested validation, reference state, long context, mobile master, and recovery context passed.');

/* Batch 158: shared OS21000 classification must not activate unapproved paths. */
{
    const p=await browser.newPage();
    for(const width of [1440,390]){
        await p.setViewportSize({width,height:900});
        await p.goto('http://127.0.0.1:4173/travel-empty.html');
        const form=p.locator('[data-travel-claim]'),group=form.locator('[name="claim[group]"]'),claim=form.locator('[name="claim[claim]"]');
        const value=await group.locator('option').evaluateAll(els=>els.find(el=>el.value&&el.value!=='semua'&&!el.disabled)?.value);
        if(!value)throw Error('Travel fixture lacks eligible group');
        await group.selectOption(value);
        const groups=await claim.locator('optgroup').evaluateAll(els=>Object.fromEntries(els.map(el=>[el.label,[...el.querySelectorAll('option')].map(o=>o.value)])));
        if(Object.keys(groups).length!==4||groups['Tambang Pengangkutan Awam']?.length!==4||groups['Belanja Pelbagai']||
            Object.values(groups).flat().length!==7||Object.values(groups).flat().some(key=>key.includes('Tambang Gantian')))throw Error('Unexpected OS21000 claim eligibility '+JSON.stringify(groups));
        await claim.selectOption('Bayaran Tambang Kereta Api|');
        if(await claim.inputValue()!=='Bayaran Tambang Kereta Api|')throw Error('Existing stored travel claim identity changed');
        await p.goto('http://127.0.0.1:4173/pertukaran-populated.html');
        const rows=p.locator('[data-grid-body] tr');
        const first=rows.first().locator('[data-field=komponen]'),second=rows.nth(1).locator('[data-field=komponen]');
        const firstGroups=await first.locator('optgroup').evaluateAll(els=>els.map(el=>el.label));
        const secondGroups=await second.locator('optgroup').evaluateAll(els=>els.map(el=>el.label));
        if(!firstGroups.includes('Elaun Perjalanan Kenderaan')||!firstGroups.includes('Tambang Pengangkutan Awam')||
            secondGroups.length!==1||secondGroups[0]!=='Tambang Pengangkutan Awam'||await second.inputValue()!=='Bayaran Kapal Terbang')
            throw Error('Relocation permitted leaf classification or stored selection changed');
        if(await rows.first().locator('[data-output=preview]').textContent()!=='4,320.00'||
            await rows.nth(1).locator('[data-output=preview]').getAttribute('data-exact')!=='1234.567')throw Error('Relocation amount changed');
    }
    await p.close();
}
console.log('Batch 158: shared OS21000 category grouping, exact existing amounts, and permitted-path guard passed.');

/* Batch 159: 2026 preview display and scoped totals, with complete Excel export restricted. */
{
    const p=await browser.newPage();
    for(const width of [1920,1440,768,600,390,320]){
        await p.setViewportSize({width,height:900});
        await p.goto('http://127.0.0.1:4173/analysis-2026.html');
        const table=p.locator('.analysis-table'),total=table.locator('tfoot [data-analysis-total]');
        if(await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Analysis total causes page overflow '+width);
        if(await total.locator('th').textContent()!=='Jumlah Keseluruhan'||!(await table.locator('thead').textContent()).includes('Belanja 2026')||
            (await table.locator('thead').textContent()).includes('Sementara'))throw Error('Approved analysis label or total missing');
        if(await total.locator('[data-analysis-total-year="2026"]').textContent()!=='600.00'||await total.locator('[data-analysis-total-abm]').textContent()!=='1,200.00'||
            await total.locator('[data-analysis-total-difference]').textContent()!=='+600.00'||await total.locator('[data-analysis-total-percent]').textContent()!=='+100.0%')throw Error('Scoped total or comparison arithmetic mismatch');
        if(await total.locator('td').count()!==6||await p.locator('#analysis-compare').inputValue()!=='2026')throw Error('Total row must align with three years, ABM and both differences');
        await p.screenshot({path:'storage/app/ui-qa/batch-159-analysis-'+width+'.png',fullPage:true});
        await p.goto('http://127.0.0.1:4173/excel-export-nonadmin.html');
        const form=p.locator('[data-export-form]');
        if(await form.locator('input[name="skop"][value="keseluruhan"]').count()||await form.getByText('Keseluruhan Data',{exact:true}).count()||
            !await form.locator('input[name="skop"][value="bidaan"]').isChecked())throw Error('Non-Superadmin scope leaked or invalid default');
        if(!await form.locator('[data-export-selection="bidaan"]').isVisible()||await form.locator('[data-export-selection="os"]').isVisible())throw Error('Non-Superadmin bid selection not usable');
        await form.locator('input[name="skop"][value="os"]').check();
        if(!await form.locator('[data-export-selection="os"]').isVisible()||await form.locator('[data-export-selection="bidaan"]').isVisible())throw Error('Permitted OS selection not usable');
        if(await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Non-Superadmin export overflow');
        await p.screenshot({path:'storage/app/ui-qa/batch-159-export-'+width+'.png',fullPage:true});
    }
    await p.close();
}
console.log('Batch 159: 2026 display, exact filtered total, and non-Superadmin export permission passed.');

// Batch 165: global publication impact is one readable, responsive review.
for (const width of [1920,1440,768,390,320]) {
    await page.setViewportSize({width,height:900});
    await page.goto('http://127.0.0.1:4173/global-rate-preview.html');
    const impact=page.getByRole('region',{name:'Rumusan Impak Kitaran'});
    if (await impact.locator('tbody tr').count()!==3) throw Error('Missing global cycle impact at '+width);
    if (!(await impact.innerText()).includes('2,065.80')) throw Error('Global total not displayed at '+width);
    if (!(await impact.innerText()).includes('Akan Datang')) throw Error('Upcoming cycle missing at '+width);
    await page.getByRole('button',{name:'Sahkan dan Terbitkan Rujukan'}).waitFor();
    if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)) throw Error('Global rate preview overflows at '+width);
    await page.screenshot({path:'storage/app/ui-qa/global-rate-preview-'+width+'.png',fullPage:true});
}
// Batch 166: shared ordinary controls retain WCAG/JDS contrast; a downward
// global publication preview uses the existing negative semantic ink and sign.
{
    const p=await browser.newPage();
    const formFixtures={
        'user-form':['#name','#email','#identity-ptj-search','#identity-workplace-search'],
        'phase-form':['#phase-start','#phase-end','#phase-scope'],
        'reference-rate-form':['#revised-rate','#rate-reason']
    };
    for(const width of [1440,390,320]){
        await p.setViewportSize({width,height:900});
        for(const [fixture,selectors] of Object.entries(formFixtures)){
            await p.goto('http://127.0.0.1:4173/'+fixture+'.html');
            if(fixture==='user-form'){
                for(const id of ['identity-ptj','identity-workplace']){
                    const native=p.locator('#'+id),picker=p.locator('#'+id+'-search');
                    if(await native.isVisible()||await picker.count()!==1||await picker.getAttribute('role')!=='combobox')throw Error('User organisation picker not enhanced: '+id);
                }
            }
            for(const selector of selectors){
                const control=p.locator(selector);
                await control.waitFor({state:'visible'});
                const colors=await control.evaluate(el=>{
                    const lum=rgb=>rgb.slice(0,3).map(v=>v/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4).reduce((sum,v,i)=>sum+v*[.2126,.7152,.0722][i],0);
                    const rgb=value=>[...value.matchAll(/[\d.]+/g)].map(m=>Number(m[0]));
                    const contrast=(a,b)=>{const [x,y]=[lum(a),lum(b)].sort((m,n)=>n-m);return (x+.05)/(y+.05);};
                    const style=getComputedStyle(el), border=rgb(style.borderTopColor), fill=rgb(style.backgroundColor);
                    let exterior=[255,255,255];
                    for(let parent=el.parentElement; parent; parent=parent.parentElement){
                        const candidate=rgb(getComputedStyle(parent).backgroundColor);
                        if(candidate.length>=3&&(candidate.length===3||candidate[3]===1)){exterior=candidate;break;}
                    }
                    return {style:style.borderTopStyle,width:parseFloat(style.borderTopWidth),fill:contrast(border,fill),exterior:contrast(border,exterior)};
                });
                if(colors.style!=='solid'||colors.width<1||colors.fill<3||colors.exterior<3)throw Error('Ordinary control contrast '+fixture+' '+selector+' '+width+': '+JSON.stringify(colors));
            }
            if(await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Shared control form overflow '+fixture+' '+width);
            await p.screenshot({path:'storage/app/ui-qa/batch-166-'+fixture+'-'+width+'.png',fullPage:true});
        }
    }
    for(const width of [1920,1440,768,600,390,320]){
        await p.setViewportSize({width,height:900});
        await p.goto('http://127.0.0.1:4173/global-rate-decrease.html');
        const impact=p.getByRole('region',{name:'Rumusan Impak Kitaran'});
        const negative=impact.locator('[data-negative-amount]');
        if(await negative.count()!==3)throw Error('Incorrect number of decreases at '+width);
        if((await impact.locator('tbody [data-negative-amount]').allTextContents()).some(s=>s.trim()!=='RM -415.05')||
            (await impact.locator('tfoot [data-negative-amount]').textContent()).trim()!=='RM -830.10')throw Error('Exact negative financial presentation lost at '+width);
        for(const value of await negative.all()){
            if(await value.evaluate(el=>getComputedStyle(el).color)!=='rgb(131, 39, 31)')throw Error('Negative global impact lacks semantic ink at '+width);
        }
        const unchanged=impact.locator('tbody td[data-label="Beza (RM)"] span').last();
        if((await unchanged.textContent()).trim()!=='RM 0.00'||await unchanged.evaluate(el=>el.hasAttribute('data-negative-amount')||getComputedStyle(el).color==='rgb(131, 39, 31)'))throw Error('Zero impact wrongly presented as decrease at '+width);
        if(await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))throw Error('Negative rate impact causes overflow at '+width);
        if(width<768){
            const cards=await impact.locator('table').evaluate(table=>{
                const rect=el=>{const {left,right,width}=el.getBoundingClientRect();return {left,right,width};};
                return {rows:[...table.tBodies[0].rows].map(rect),footer:rect(table.tFoot.rows[0])};
            });
            if(cards.rows.some(row=>Math.abs(row.width-cards.footer.width)>2||
                Math.abs(row.left-cards.footer.left)>2||Math.abs(row.right-cards.footer.right)>2))
                throw Error('Global impact mobile footer card is not aligned at '+width+': '+JSON.stringify(cards));
        }
        await p.screenshot({path:'storage/app/ui-qa/batch-166-rate-decrease-'+width+'.png',fullPage:true});
    }
    await p.close();
}
console.log('Batch 166: shared control boundary contrast and signed global rate decreases passed.');
/* Batch 185: verify the reported numeric columns and canonical search controls. */
{
    const p=await browser.newPage({viewport:{width:1440,height:900}});
    const sourceFixture=layoutFs.readdirSync('storage/app/ui-qa').find(n=>/^os-inset-audit-source-12000-\d+-elaun\.html$/.test(n));
    if(!sourceFixture) throw Error('Missing OS12000 source fixture');
    const cases=[
        ['program-list-budget.html','.program-list thead .grid-numeric','.program-list tbody td.grid-numeric',1],
        ['program-edit.html','.program-os-list thead .grid-numeric','.program-os-list :is(tbody,tfoot) td.grid-numeric',1],
        ['payroll-permanent.html','.gaji-summary-grid thead .grid-numeric','.gaji-summary-grid :is(tbody,tfoot) td.grid-numeric',7],
        [sourceFixture,'.reference-source-article th[align="right"]','.reference-source-article td[align="right"]',1]
    ];
    for(const [fixture,heads,values,minimum] of cases){
        await p.goto('http://127.0.0.1:4173/'+fixture,{waitUntil:'load'});
        await p.evaluate(()=>document.fonts.ready);
        const result=await p.evaluate(({heads,values})=>{
            const read=sel=>[...document.querySelectorAll(sel)].map(el=>{
                const style=getComputedStyle(el);
                return {align:style.textAlign,padding:style.paddingRight};
            });
            return {head:read(heads),body:read(values)};
        },{heads,values});
        if(result.head.length<minimum||!result.body.length||
           [...result.head,...result.body].some(x=>!['right','end'].includes(x.align))||
           fixture==='payroll-permanent.html'&&[...result.head,...result.body].some(x=>x.padding!=='8px'))
            throw Error('Numeric alignment: '+fixture+' '+JSON.stringify(result));
    }
    for(const width of [1440,768,390]){
        await p.setViewportSize({width,height:900});
        for(const [fixture,id] of [['users.html','user-search'],['permissions.html','permission-search']]){
            await p.goto('http://127.0.0.1:4173/'+fixture,{waitUntil:'load'});
            const input=p.locator('#'+id);
            const icon=input.locator('..').locator(':scope > svg');
            if(!await input.isVisible()||!await icon.isVisible()||
                await input.getAttribute('name')!=='q'||await input.getAttribute('maxlength')!=='255'||
                await input.evaluate(el=>parseFloat(getComputedStyle(el).paddingInlineStart)<32)||
                await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))
                throw Error('Canonical search failed '+fixture+' at '+width);
            await input.focus();
            if(!await input.evaluate(el=>document.activeElement===el))throw Error('Search not keyboard focusable');
        }
    }
    await p.close();
}
console.log('Batch 185: JDS numeric alignment and canonical search checks passed.');
/* Batch 188: all embedded Markdown sources retain one page title and a nested outline. */
{
    const fixtures=layoutFs.readdirSync('storage/app/ui-qa').filter(n=>/^os-inset-audit-source-(12000-\d+-elaun|13000-\d+-caruman|22000-\d+-panduan|27000-\d+-panduan|29000-\d+-panduan|42000-\d+-panduan)\.html$/.test(n));
    if(fixtures.length!==6)throw Error('Missing article fixtures: '+fixtures.join(', '));
    const p=await browser.newPage();
    for(const width of [1440,768,390,320]){
        await p.setViewportSize({width,height:900});
        for(const fixture of fixtures){
            await p.goto('http://127.0.0.1:4173/'+fixture,{waitUntil:'load'});
            const result=await p.evaluate(()=>{
                const main=document.querySelector('main#content');
                const article=main.querySelector('.reference-source-article');
                const pageHeading=main.querySelector('h1');
                const sourceHeading=main.querySelector('h2');
                const headings=article?[...article.querySelectorAll('h1,h2,h3,h4,h5,h6')]:[];
                const size=el=>parseFloat(getComputedStyle(el).fontSize);
                return !!article&&main.querySelectorAll('h1').length===1&&
                    headings.length>0&&headings[0].tagName==='H3'&&
                    headings.every(h=>/^H[3-6]$/.test(h.tagName)&&size(h)<size(pageHeading)&&
                        size(h)<=size(sourceHeading)&&h.scrollWidth<=h.clientWidth+1)&&
                    headings.every((h,i)=>i===0||Number(h.tagName[1])<=Number(headings[i-1].tagName[1])+1);
            });
            if(!result)throw Error('Reference heading hierarchy: '+fixture+' at '+width);
        }
    }
    await p.close();
}
console.log('Batch 188: all six reference articles have consistent nested headings at four viewport widths.');

/* Batch 189: all affected reference form variants have visible required markers. */
{
    const fixtures=layoutFs.readdirSync('storage/app/ui-qa').filter(n=>/^required-markers-.*\.html$/.test(n));
    if(fixtures.length!==14)throw Error('Missing reference form fixtures: '+fixtures.join(', '));
    const p=await browser.newPage();
    for(const width of [1440,768,390,320]){
        await p.setViewportSize({width,height:900});
        for(const fixture of fixtures){
            await p.goto('http://127.0.0.1:4173/'+fixture,{waitUntil:'load'});
            const result=await p.evaluate(()=>{
                const main=document.querySelector('main#content');
                const inputs=[...main.querySelectorAll('form :is(input,select,textarea)[required]:not([disabled]):not([readonly])')];
                const marks=[...main.querySelectorAll('form label .required')];
                return inputs.length>0&&inputs.length===marks.length&&inputs.every(input=>{
                    const mark=input.labels?.[0]?.querySelector('.required');
                    return mark?.textContent.trim()==='*'&&mark.getAttribute('aria-hidden')==='true'&&mark.getBoundingClientRect().width>0&&
                        getComputedStyle(mark).color==='rgb(165, 56, 50)';
                })&&document.documentElement.scrollWidth<=innerWidth+1;
            });
            if(!result)throw Error('Mandatory marker mismatch: '+fixture+' at '+width);
        }
    }
    await p.close();
}
console.log('Batch 189: 14 reference form variants × four viewport widths, optional and locked fields unmarked.');

await browser.close();
