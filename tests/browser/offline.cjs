/**
 * Sells while the server is really stopped, reloads the app, starts the server again and checks
 * that every sale arrived once. Uses the database in .env, so run it on a demo database only.
 *   npm run build && node tests/browser/offline.cjs
 */
const { spawn } = require('node:child_process');
const assert = require('node:assert');
const path = require('node:path');
const { chromium } = require('playwright');

const root = path.join(__dirname, '../..');
const url = 'http://127.0.0.1:8123';
let server;
const start = async () => {
    server = spawn('php', ['-S', '127.0.0.1:8123', '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], { cwd: `${root}/public`, stdio: 'ignore' });
    for (let i = 0; i < 50; i++) {
        if (await fetch(`${url}/up`).then((r) => r.ok, () => false)) return;
        await new Promise((r) => setTimeout(r, 100));
    }
    throw new Error('Server did not start');
};
const stop = () => new Promise((done) => { server.once('exit', done); server.kill('SIGKILL'); });
const api = async (token, p) => (await fetch(`${url}/api/v1/${p}`, { headers: { Accept: 'application/json', Authorization: `Bearer ${token}` } })).json();

(async () => {
    await start();
    const browser = await chromium.launch();
    try {
        const page = await (await browser.newContext({ viewport: { width: 1280, height: 800 } })).newPage();
        page.setDefaultTimeout(10000);
        await page.goto(`${url}/staff`);
        await page.getByLabel('Username').fill('cashier');
        await page.getByLabel('Password').fill('demo1234');
        await page.getByRole('button', { name: 'Sign in' }).click();
        const deal = page.getByRole('button', { name: /^Zinger Deal/ });
        await deal.waitFor();
        await page.waitForFunction(async () => (await (await caches.open('app')).match('/staff')) && navigator.serviceWorker.controller);

        const token = await page.evaluate(() => localStorage.getItem('token'));
        const before = (await api(token, 'sales')).total;
        const sell = async () => {
            await deal.click();
            await page.getByRole('button', { name: /Take payment/ }).click();
            await page.getByRole('button', { name: /Complete sale/ }).click();
            await page.getByRole('button', { name: 'New bill' }).waitFor();
        };
        const sellChoice = async () => {
            await page.getByRole('button', { name: /^Pick a Pizza Deal/ }).click();
            await page.getByRole('group', { name: 'Large Pizza' }).getByRole('button').first().click();
            await page.getByRole('button', { name: /Add to bill/ }).click();
            await sell();
        };
        const next = () => page.getByRole('button', { name: 'New bill' }).click();

        await sell();
        assert.match(await page.getByRole('dialog').innerText(), /INV-\d+/);
        await next();

        // A deal with a flavour to choose, together with a fixed one.
        await sellChoice();
        assert.match(await page.getByRole('dialog').innerText(), /INV-\d+/);
        await next();

        // Storage on the device fails: the cashier reads plain words, the bill stays, nothing is recorded.
        await page.evaluate(() => { const put = IDBObjectStore.prototype.put; IDBObjectStore.prototype.put = () => { IDBObjectStore.prototype.put = put; throw new DOMException('raw browser words'); }; });
        await deal.click();
        await page.getByRole('button', { name: /Take payment/ }).click();
        await page.getByRole('button', { name: /Complete sale/ }).click();
        await page.getByText(/This sale was NOT saved.*The bill is still here/).waitFor();
        assert.strictEqual(await page.getByText('raw browser words').count(), 0);
        await page.getByRole('button', { name: /Complete sale/ }).click();
        await page.getByRole('button', { name: 'New bill' }).waitFor();
        await next();

        // The sale reaches the server but the answer is lost, then the server stops.
        await page.route('**/api/v1/sales', async (route) => { await route.fetch(); await route.abort(); }, { times: 1 });
        await sell();
        assert.match(await page.getByRole('dialog').innerText(), /Saved on this device/);
        await stop();
        await next();

        await page.reload();
        await deal.waitFor();
        await sell();
        assert.match(await page.getByRole('dialog').innerText(), /Bill \w{4}-\d{4}/);
        await next();
        await sellChoice();
        await next();
        await page.getByText(/3 sales saved on this device/).waitFor();

        await start();
        await page.reload();
        await page.getByText(/saved on this device/).waitFor({ state: 'detached', timeout: 15000 });
        const after = await api(token, 'sales');
        assert.strictEqual(after.total - before, 6, 'six sales were made, so six must be recorded');
        assert.strictEqual(after.data.filter((s) => s.offline_ref).length >= 2, true);
        console.log('Offline selling: passed');
    } finally {
        await browser.close();
        await stop();
    }
})().catch((e) => { console.error(e); process.exitCode = 1; });
