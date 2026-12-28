import { existsSync } from 'node:fs';
import { basename, join } from 'node:path';
import { pathToFileURL } from 'node:url';

// Run against PHPUnit's scoped synthetic HTML captures, not a running ABM database.
const { chromium } = await import(process.env.ABM_PLAYWRIGHT_MODULE
    ? pathToFileURL(process.env.ABM_PLAYWRIGHT_MODULE).href : '@playwright/test');
const root = 'storage/app/ui-qa';
const browser = await chromium.launch(process.env.ABM_CHROMIUM_PATH ? {executablePath:process.env.ABM_CHROMIUM_PATH} : {});
const page = await browser.newPage({viewport:{width:1920,height:1080}});
const violations = [];
try {
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        const target = join(root, basename(url.pathname));
        if (url.origin !== 'http://127.0.0.1:4173' || !existsSync(target)) {
            await route.abort();
            return;
        }
        await route.fulfill({path:target});
    });
    for (const width of [1920,1440,1024,768,600,390,320]) {
        await page.setViewportSize({width,height:1000});
        await page.goto('http://127.0.0.1:4173/program-list-budget.html');
        const filter = page.getByRole('form', {name:'Tapis Program/ Aktiviti'});
        const selectors = filter.locator('select');
        await filter.getByRole('link',{name:'Set Semula'}).waitFor();
        const reset = await filter.getByRole('link',{name:'Set Semula'}).boundingBox();
        const boxes = await selectors.evaluateAll(nodes=>nodes.map(node=>{
            const {x,y,width,height}=node.getBoundingClientRect();
            return {x,y,width,height};
        }));
        if (boxes.length !== 4) violations.push(`Missing authorised filter controls at ${width}`);
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) violations.push(`List overflows at ${width}`);
        for (let i = 0; i < boxes.length - 1; i++) {
            const a=boxes[i], b=boxes[i+1];
            if (Math.abs(a.y - b.y) < 3 && (b.x-(a.x+a.width)>16 || b.x-(a.x+a.width)<7)) {
                violations.push(`Awkward adjacent filter gap at ${width}: ${b.x-(a.x+a.width)}px`);
            }
        }
        const last = boxes.at(-1);
        if (!reset || Math.abs(last.y+last.height-reset.y-reset.height)>3 || reset.x-(last.x+last.width)<7 || reset.x-(last.x+last.width)>16) {
            violations.push(`Reset does not share final field baseline at ${width}`);
        }
        if (!(await page.getByRole('link',{name:'Takwim',exact:true}).getAttribute('href')).includes('paparan=takwim')) {
            violations.push(`Takwim tab missing at ${width}`);
        }
        await page.screenshot({path:join(root,`programme-filters-b194-${width}.png`),fullPage:true});
        await page.goto('http://127.0.0.1:4173/program-calendar.html');
        await page.getByRole('heading',{name:'Februari 2028'}).waitFor();
        // JDS: month heading uses the left edge, paired controls the right edge,
        // with the compact mobile button labels retained at every width.
        const nav=await page.locator('.programme-calendar-nav').boundingBox();
        const controls=await page.locator('.programme-calendar-controls').boundingBox();
        const heading=await page.getByRole('heading',{name:'Februari 2028'}).boundingBox();
        if (!nav || !controls || !heading || Math.abs(nav.x+nav.width-controls.x-controls.width)>2 ||
            Math.abs(heading.x-controls.x)>2) violations.push(`Calendar month controls not right-aligned at ${width}`);
        const weekdays = page.locator('.programme-calendar-weekday');
        if ((await weekdays.allTextContents()).join('|') !== 'Ahad|Isnin|Selasa|Rabu|Khamis|Jumaat|Sabtu') {
            violations.push('Calendar weekday order must begin on Sunday');
        }
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) violations.push(`Calendar overflows at ${width}`);
        const spanEntries = page.locator('[data-calendar-program]').filter({hasText:'Program Rentas Bulan'});
        if (await spanEntries.count() !== 2) violations.push(`Month-overlap programme not on both days at ${width}`);
        if (!(await spanEntries.first().getAttribute('href')).includes('/program')) violations.push('Calendar programme missing link');
        if (!(await page.getByRole('link',{name:'Bulan Seterusnya'}).getAttribute('href')).includes('bulan=3')) violations.push('Calendar next-month navigation broken');
        if (width >= 768) {
            if (!(await weekdays.first().isVisible())) violations.push(`Calendar weekday headings hidden at ${width}`);
            const tuesday=await weekdays.nth(2).boundingBox();
            const feb1=await page.locator('[data-calendar-date="2028-02-01"]').boundingBox();
            if (!tuesday || !feb1 || Math.abs(tuesday.x-feb1.x)>1) violations.push(`First date not under Tuesday at ${width}`);
        } else {
            if (await weekdays.first().isVisible() || await page.locator('[data-calendar-date="2028-02-03"]').isVisible()) {
                violations.push(`Mobile calendar does not use a compact dated agenda at ${width}`);
            }
            if (!(await page.locator('[data-calendar-date="2028-02-01"] .programme-calendar-day-label').isVisible())) violations.push('Mobile programme date missing');
        }
        await page.screenshot({path:join(root,`programme-calendar-b194-${width}.png`),fullPage:true});
        await page.goto('http://127.0.0.1:4173/program-calendar-crowded.html');
        const crowded = page.locator('[data-calendar-date="2028-02-29"]');
        const normal = page.locator('[data-calendar-date="2028-02-01"]');
        if (await crowded.locator('[data-calendar-program]').count() !== 3) violations.push(`Expected three visible entries at ${width}`);
        const more = crowded.locator('[data-calendar-overflow="18"]');
        if (!(await more.isVisible()) || !(await more.getAttribute('href')).includes('hari=29') ||
            !(await more.getAttribute('title')).includes('Program Tambahan 4')) violations.push(`Overflow navigation or preview broken at ${width}`);
        const a = await crowded.boundingBox(), b = await normal.boundingBox(), m = await more.boundingBox();
        if (!a || !b || !m || Math.abs(a.height-b.height)>1 || m.y+m.height>a.y+a.height+1) violations.push(`A crowded cell changes height or clips overflow at ${width}`);
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) violations.push(`Crowded calendar overflows at ${width}`);
        await page.screenshot({path:join(root,`programme-calendar-crowded-${width}.png`),fullPage:true});
        await page.goto('http://127.0.0.1:4173/program-calendar-day.html');
        if (await page.locator('[data-day-program]').count() !== 21) violations.push(`Daily view lost programmes at ${width}`);
        const back = page.getByRole('link',{name:'Kembali ke Takwim'});
        if (!(await back.getAttribute('href')).includes('bulan=2') || !(await back.getAttribute('href')).includes('jenis=Umum')) violations.push(`Daily view lost filter/month context at ${width}`);
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) violations.push(`Daily view overflows at ${width}`);
    }
} finally {
    await browser.close();
}
if (violations.length) throw Error(violations.join('\n'));
console.log('Programme filter alignment, Sunday-start calendar, month overlap and mobile agenda checks passed at 7 widths.');
