import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

const [base, username, password, report] = JSON.parse(readFileSync(0, 'utf8'));
const browser = await chromium.launch();
try {
    const context = await browser.newContext({ locale: 'en' });
    context.setDefaultTimeout(20_000);
    await context.addInitScript(() => {
        window.print = () => {
            document.documentElement.dataset.printRequested = 'yes';
        };
    });
    const page = await context.newPage();
    await page.goto(new URL('login.php', base).href);
    await page.locator('#loginform input[name=username]').fill(username);
    await page.locator('#loginform input[name=password]').fill(password);
    await page.locator('#loginform input[type=submit]').click();
    await page.locator('#HomePanelContainer').waitFor();
    await page.goto(new URL(`pages/team/team_analytics_edit.php?ref=${report}`, base).href);
    const [printPage] = await Promise.all([
        page.waitForEvent('popup'),
        page.getByRole('link', { name: 'Print report' }).click(),
    ]);
    await printPage.emulateMedia({ media: 'print' });
    await printPage.locator('html[data-print-requested=yes]').waitFor({ state: 'attached' });
    const metrics = printPage.locator('.ReportSheet .ReportSummary .ReportMetric');
    await metrics.first().waitFor();
    assert.deepEqual((await metrics.allTextContents()).map(value => value.trim()), ['37', '18.5']);
    for (const selector of ['#ReportForm', '#ReportHeader', 'a[href*="print=true"]']) {
        assert.equal(await printPage.locator(selector).count(), 1);
        assert.equal(await printPage.locator(selector).isHidden(), true);
    }

    const pdf = await printPage.pdf({ format: 'A4', printBackground: true });
    assert.equal(pdf.subarray(0, 5).toString(), '%PDF-');
    const extracted = spawnSync('pdftotext', ['-layout', '-', '-'], { input: pdf, encoding: 'utf8', timeout: 20_000 });
    if (extracted.error) throw extracted.error;
    assert.equal(extracted.status, 0, extracted.stderr);
    const pages = extracted.stdout.split('\f');
    if (pages.at(-1).trim() === '') pages.pop();
    assert.equal(pages.length, 1, 'Unexpected report pages: ' + JSON.stringify(pages.map(text => text.trim())));
    assert.match(pages[0], /Total\s+37\b/);
    assert.match(pages[0], /Daily average\s+18\.5\b/);
    assert.doesNotMatch(pages[0], /Report name|Print report|Save report/i);
} finally {
    await browser.close();
}
