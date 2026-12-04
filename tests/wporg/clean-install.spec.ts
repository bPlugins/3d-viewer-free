import { test, expect, type BrowserContext, type Page } from '@playwright/test';
import { existsSync, readFileSync } from 'node:fs';

/**
 * What wp.org checks on a clean install with WP_DEBUG on (closure notices, Dec 2026):
 * activation is silent and leaves other plugins alone, nothing contacts another server
 * without consent, and the viewer's decoders load from the site itself.
 */

const OUT = process.env.WPORG_OUT || `${__dirname}/out`;
// WordPress core itself loads avatars and emoji from these; nothing else may be contacted.
const CORE_HOSTS = ['secure.gravatar.com', 's.w.org'];

type Problem = { where: string; what: string };

const watch = (context: BrowserContext, base: string, problems: Problem[], where: () => string) => {
    const origin = new URL(base).origin;
    context.on('request', (request) => {
        const url = request.url();
        if (/^(data|blob|about):/.test(url) || url.startsWith(origin)) return;
        const host = new URL(url).hostname;
        if (host === 'localhost' || host === '127.0.0.1' || CORE_HOSTS.includes(host)) return;
        problems.push({ where: where(), what: `request to another host: ${url.slice(0, 160)}` });
    });
    context.on('page', (page) => {
        page.on('pageerror', (error) => problems.push({ where: where(), what: `JS error: ${error.message}` }));
    });
};

const phpOutput = async (page: Page) => {
    const text = await page.locator('body').innerText().catch(() => '');
    return (text.match(/(Fatal error|Parse error|Warning|Notice|Deprecated): .{0,160}/g) || []).slice(0, 3);
};

test('clean install: silent activation, no remote requests, local decoders', async ({ browser, baseURL }) => {
    const problems: Problem[] = [];
    let step = 'login';

    const admin = await browser.newContext();
    watch(admin, baseURL!, problems, () => step);
    const page = await admin.newPage();

    await page.goto('/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', 'password');
    await page.click('#wp-submit');
    await page.waitForURL(/wp-admin/);

    step = 'activate';
    await page.goto('/wp-admin/plugins.php', { waitUntil: 'load' });
    const row = page.locator('tr[data-plugin="3d-viewer/3d-viewer.php"]');
    await expect(row, '3D Viewer is listed on Plugins').toHaveCount(1);
    await row.locator('.activate a').click();
    await page.waitForLoadState('load');

    const notices = await page.locator('#wpbody-content').innerText().catch(() => '');
    expect(notices, 'activation printed output').not.toMatch(/unexpected output/i);
    expect(await phpOutput(page), 'PHP errors after activation').toEqual([]);

    await page.goto('/wp-admin/plugins.php', { waitUntil: 'load' });
    await expect(page.locator('tr[data-plugin="3d-viewer/3d-viewer.php"]'), '3D Viewer is active').toHaveClass(/\bactive\b/);
    await expect(page.locator('tr[data-plugin="hello.php"]'), 'another plugin stays active').toHaveClass(/\bactive\b/);

    // Freemius asks to opt in first; skipping must not send anything either.
    step = 'opt-in';
    await page.goto('/wp-admin/edit.php?post_type=bp3d-model-viewer&page=3d-viewer', { waitUntil: 'load' });
    const skip = page.locator('#skip_activation').first();
    if (await skip.isVisible().catch(() => false)) {
        await skip.click();
        await page.waitForLoadState('load');
    }

    const screens: Record<string, string> = {
        dashboard: '/wp-admin/edit.php?post_type=bp3d-model-viewer&page=3d-viewer',
        settings: '/wp-admin/edit.php?post_type=bp3d-model-viewer&page=3dviewer-settings',
        'viewer list': '/wp-admin/edit.php?post_type=bp3d-model-viewer',
        'new viewer': '/wp-admin/post-new.php?post_type=bp3d-model-viewer',
        'block editor': '/wp-admin/post-new.php?post_type=page',
        'WordPress dashboard': '/wp-admin/index.php',
    };
    for (const [name, path] of Object.entries(screens)) {
        step = name;
        const response = await page.goto(path, { waitUntil: 'load' });
        expect(response?.status(), `${name} loads`).toBeLessThan(400);
        await page.waitForTimeout(2_000);
        expect(await phpOutput(page), `PHP errors on ${name}`).toEqual([]);
    }

    // A visitor opens a page with a viewer: the model loads, decoders point at this site.
    step = 'front end';
    const guest = await browser.newContext();
    watch(guest, baseURL!, problems, () => step);
    const front = await guest.newPage();
    await front.goto('/viewer/', { waitUntil: 'load' });
    const viewer = front.locator('model-viewer').first();
    await expect(viewer, 'viewer is on the page').toHaveCount(1);
    await expect
        .poll(() => viewer.evaluate((el: any) => el.loaded === true), { timeout: 30_000, message: 'model loads' })
        .toBe(true);

    const decoders = await front.evaluate(async () => {
        const MV: any = customElements.get('model-viewer');
        const locations = { draco: MV.dracoDecoderLocation, ktx2: MV.ktx2TranscoderLocation };
        const files = [`${locations.draco}draco_wasm_wrapper.js`, `${locations.draco}draco_decoder.wasm`, `${locations.ktx2}basis_transcoder.js`, `${locations.ktx2}basis_transcoder.wasm`];
        const status = await Promise.all(files.map((f) => fetch(f).then((r) => r.status, () => 0)));
        return { origin: location.origin, locations, status };
    });
    expect(decoders.locations.draco, 'Draco decoder is local').toMatch(new RegExp(`^${decoders.origin}/`));
    expect(decoders.locations.ktx2, 'KTX2 transcoder is local').toMatch(new RegExp(`^${decoders.origin}/`));
    expect(decoders.status, 'decoder files are shipped').toEqual([200, 200, 200, 200]);
    expect(await phpOutput(front), 'PHP errors on the front end').toEqual([]);

    // Notices from the plugin are written to the debug log (WP_DEBUG_DISPLAY is off).
    const log = existsSync(`${OUT}/debug.log`) ? readFileSync(`${OUT}/debug.log`, 'utf8') : '';
    const ours = log.split('\n').filter((line) => /plugins\/3d-viewer\//.test(line));
    expect(ours, 'PHP notices from the plugin in debug.log').toEqual([]);

    expect(problems, 'remote requests or JS errors').toEqual([]);

    await guest.close();
    await admin.close();
});
