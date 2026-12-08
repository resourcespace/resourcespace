import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

const [base, username, password, resource] = JSON.parse(readFileSync(0, 'utf8'));
const browser = await chromium.launch();
try {
    const page = await browser.newPage({ colorScheme: 'light', locale: 'en' });
    page.setDefaultTimeout(6000);
    await page.goto(new URL('login.php', base).href);
    await page.locator('#loginform input[name=username]').fill(username);
    await page.locator('#loginform input[name=password]').fill(password);
    await page.locator('#loginform input[type=submit]').click();
    await page.locator('#HomePanelContainer').waitFor();

    const devtools = await page.context().newCDPSession(page);
    const { url, data, manifest, errors } = await devtools.send('Page.getAppManifest');
    assert.equal(new URL(url).pathname, '/manifest.json');
    assert.deepEqual(errors, []);
    assert.equal(JSON.parse(data).display, 'standalone');
    assert.deepEqual(manifest.shortcuts.map(shortcut => new URL(shortcut.url, url).pathname), [
        '/pages/search.php', '/pages/search_advanced.php',
    ]);

    await page.goto(new URL('pages/user/user_preferences.php?section=UserPreferenceUserInterfaceSection', base).href);
    const control = page.locator('select[name=user_pref_appearance]');
    const selectAppearance = async value => {
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
            control.selectOption(value),
        ]);
        assert.equal(await control.inputValue(), value);
    };
    const checkSurface = async scheme => {
        await page.waitForFunction(value => {
            const style = getComputedStyle(document.documentElement);
            const surface = style.getPropertyValue('--colour-surface-50').trim();
            const neutral = value === 'dark' ? '--colour-neutral-1000' : '--colour-neutral-50';
            return surface !== '' && surface === style.getPropertyValue(neutral).trim();
        }, scheme);
    };
    await selectAppearance('dark');
    await checkSurface('dark');
    await page.emulateMedia({ colorScheme: 'dark' });
    await selectAppearance('light');
    await checkSurface('light');
    await selectAppearance('device');
    await checkSurface('dark');
    const documentStart = await page.evaluate(() => performance.timeOrigin);
    for (const scheme of ['light', 'dark']) {
        await page.emulateMedia({ colorScheme: scheme });
        await checkSurface(scheme);
        assert.equal(await page.evaluate(() => performance.timeOrigin), documentStart);
    }
    const screens = [
        ['pages/home.php', '#HomePanelContainer', '#header-container #SearchBox input[name=search]'],
        [`pages/search.php?search=!list${resource}&display=list`, `#ResourceShell${resource}`, '#SearchResultFound'],
        ['pages/upload_batch.php', '#UploadLogSectionHead', '#upload_instructions p'],
        [`pages/edit.php?ref=${resource}`, '#editresource', '#CentralSpace label[for=access]'],
    ];
    for (const [path, ready, sample] of screens) {
        await page.goto(new URL(path, base).href, { waitUntil: 'domcontentloaded' });
        await page.locator(ready).first().waitFor();
        await checkSurface('dark');
        const label = page.locator(sample).first();
        await label.waitFor();
        const ratio = await label.evaluate(element => {
            const rgb = value => value.match(/[\d.]+/g).map(Number);
            const luminance = channels => {
                const [r, g, b] = channels.slice(0, 3).map(channel => {
                    const c = channel / 255;
                    return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
                });
                return 0.2126 * r + 0.7152 * g + 0.0722 * b;
            };
            const layers = [];
            for (let node = element; node; node = node.parentElement) {
                const style = getComputedStyle(node);
                const colour = rgb(style.backgroundColor);
                if (style.backgroundImage !== 'none') throw new Error('Sample overlaps a background image');
                if (colour[3] !== 0) layers.push(colour);
                if ((colour[3] ?? 1) === 1) break;
            }
            const over = (below, above) => above.slice(0, 3)
                .map((channel, i) => channel * (above[3] ?? 1) + below[i] * (1 - (above[3] ?? 1)));
            const background = layers.reverse().reduce(over, [255, 255, 255]);
            const foreground = over(background, rgb(getComputedStyle(element).color));
            const [dark, light] = [luminance(background), luminance(foreground)].sort((a, b) => a - b);
            return (light + 0.05) / (dark + 0.05);
        });
        assert.ok(ratio >= 4.5, `${path} ${sample}: contrast ratio ${ratio.toFixed(2)}`);
    }
} finally {
    await browser.close();
}
