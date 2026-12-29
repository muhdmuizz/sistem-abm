import assert from 'node:assert/strict';
import { chromium } from '@playwright/test';

const browser = await chromium.launch(process.env.ABM_CHROMIUM_PATH
    ? { executablePath: process.env.ABM_CHROMIUM_PATH, args: ['--no-sandbox'] }
    : {});
try {
    const page = await browser.newPage();
    const widths = [1440, 1024, 768, 740, 430, 390, 320];
    const geometry = () => page.locator('#user-results table').evaluate(table => {
        const region = table.parentElement;
        const left = table.getBoundingClientRect().left;
        const read = cell => {
            const rect = cell.getBoundingClientRect();
            return [rect.left - left, rect.width];
        };
        return {
            header: [...table.tHead.rows[0].cells].map(read),
            rows: [...table.tBodies[0].rows].map(row => [...row.cells].map(read)),
            tableWidth: table.getBoundingClientRect().width,
            region: [region.getBoundingClientRect().left, region.clientWidth, region.scrollWidth],
            overflow: document.documentElement.scrollWidth > innerWidth + 1,
        };
    });
    for (const width of widths) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('http://127.0.0.1:4173/users-long-scopes.html');
        await page.evaluate(() => document.fonts.ready);
        const rows = page.locator('#user-results tbody tr');
        const first = rows.filter({ hasText: 'Aminah Ujian' }).locator('details');
        const second = rows.filter({ hasText: 'Zainab Ujian' }).locator('details');
        const firstSummary = first.locator('summary');
        const secondSummary = second.locator('summary');

        const initial = await geometry();
        assert.equal(initial.rows.length, 3);
        assert.ok(initial.rows.every(row => row.length === 5));
        assert.equal(initial.overflow, false, `${width}px initial page overflow`);
        if (width === 768) {
            assert.ok(initial.region[2] > initial.region[1], 'Desktop table must scroll within its region');
        }
        assert.equal(await first.locator('ul').isVisible(), false);
        assert.equal(await second.locator('ul').isVisible(), false);
        const stable = async (state) => {
            assert.deepEqual(await geometry(), initial, `${width}px horizontal geometry changed when ${state}`);
        };

        await firstSummary.press('Enter');
        assert.equal(await first.locator('ul').isVisible(), true);
        assert.equal(await first.locator('li').count(), 2);
        await stable('opening the first user');
        await secondSummary.click();
        assert.equal(await second.locator('ul').isVisible(), true);
        await stable('opening both users');
        assert.ok(await first.locator('ul').evaluate(list =>
            list.scrollWidth <= list.clientWidth + 1 && list.querySelector('li').getBoundingClientRect().height >
            parseFloat(getComputedStyle(list.querySelector('li')).lineHeight) * 2),
        `${width}px long scope text does not wrap inside its cell`);
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: `storage/app/ui-qa/user-scope-expanded-${width}.png`, fullPage: true });

        await firstSummary.press('Space');
        assert.equal(await first.locator('ul').isVisible(), false);
        assert.equal(await second.locator('ul').isVisible(), true);
        await stable('closing the first user');
        await secondSummary.click();
        assert.equal(await second.locator('ul').isVisible(), false);
        await stable('closing both users');
        if (width === 768) {
            const region = page.getByRole('region', { name: 'Senarai Pengguna', exact: true });
            await region.focus();
            assert.equal(await region.evaluate(node => node === document.activeElement), true);
            assert.ok(await region.evaluate(node => {
                node.scrollLeft = node.scrollWidth;
                return node.scrollLeft > 0;
            }), 'The table region must allow horizontal scrolling');
        }
        if (width === 1440) {
            console.log(`Peranan & Skop at 1440px: ${initial.header[3][1].toFixed(2)}px before and after disclosure.`);
        }
    }
    console.log('User scope table: all five cell boundaries stable across four disclosure transitions at seven widths.');
} finally {
    await browser.close();
}
