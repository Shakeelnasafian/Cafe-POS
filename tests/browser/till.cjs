/**
 * Sells everything on the Watan menu once: every deal, and every size of every product, the first size with one of
 * each extra. Fails if any sale does not complete or is recorded with another total.
 * Makes its own temporary database and server, so it never touches the one in .env.
 * Then checks what the cashier reads when a sale is refused. Give a folder to save pictures of that.
 *   npm run build && node tests/browser/till.cjs [screenshot folder]
 */
const { execFileSync, spawn } = require('node:child_process');
const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { chromium } = require('playwright');

const shots = process.argv[2];
const root = path.join(__dirname, '../..');
const url = 'http://127.0.0.1:8124';
const folder = fs.mkdtempSync(path.join(os.tmpdir(), 'till-'));
const env = { ...process.env, APP_ENV: 'local', CACHE_STORE: 'array', DB_CONNECTION: 'sqlite', DB_DATABASE: path.join(folder, 'till.sqlite') };
const artisan = (...args) => execFileSync('php', ['artisan', ...args], { cwd: root, env });
const rupees = (text) => Number(text.match(/Rs ([\d,.]+)/)[1].replaceAll(',', ''));

(async () => {
    fs.writeFileSync(env.DB_DATABASE, '');
    artisan('migrate', '--force');
    artisan('db:seed', '--class=WatanMenuSeeder', '--force');
    artisan('tinker', '--execute', 'App\\Models\\User::create(["name" => "Cashier", "username" => "cashier", "password" => "demo1234", "role" => "cashier"]);');
    const server = spawn('php', ['-S', '127.0.0.1:8124', '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], { cwd: `${root}/public`, env, stdio: 'ignore' });
    let browser;
    try {
        for (let i = 0; !(await fetch(`${url}/up`).then((r) => r.ok, () => false)); i++) {
            assert(i < 50, 'Server did not start');
            await new Promise((r) => setTimeout(r, 100));
        }
        browser = await chromium.launch();
        const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
        page.setDefaultTimeout(8000);
        const button = (name) => page.getByRole('button', { name });
        const dialog = page.getByRole('dialog');
        await page.goto(`${url}/staff`);
        await page.getByLabel('Username').fill('cashier');
        await page.getByLabel('Password').fill('demo1234');
        await button('Sign in').click();
        await button(/^Deal 5/).waitFor();

        const get = (what) => page.evaluate(async (p) => (await fetch(`/api/v1/${p}`, { headers: { Accept: 'application/json', Authorization: `Bearer ${localStorage.getItem('token')}` } })).json(), what);
        const menu = await get('catalog');
        const expected = [];
        const tap = (item) => page.locator('section button').filter({ has: page.getByText(item.name, { exact: true }) }).filter({ hasText: 'Rs' }).first().click();
        const complete = async (name) => {
            await button(/Take payment/).click();
            const pay = button(/Complete sale/);
            const total = rupees(await pay.innerText());
            await pay.click();
            await button('New bill').waitFor({ timeout: 5000 }).catch(async () => {
                throw new Error(`${name} could not be sold. On screen: ${await page.getByRole('status').innerText()}`);
            });
            assert.match(await dialog.innerText(), /INV-\d+/, `${name} was not confirmed by the server`);
            expected.push(total);
            await button('New bill').click();
        };

        for (const deal of menu.deals) {
            await tap(deal);
            if (deal.choices?.length) {
                for (const question of await dialog.getByRole('group').all()) await question.getByRole('button').last().click();
                await button(/Add to bill/).click();
            }
            await complete(deal.name);
        }
        for (const product of menu.products) {
            for (const [i, size] of product.variants.entries()) {
                await tap(product);
                if (product.variants.length > 1 || product.extras.length) {
                    if (product.variants.length > 1) await dialog.getByRole('group', { name: 'Size' }).getByRole('button').nth(i).click();
                    if (i === 0) for (const more of await dialog.getByRole('group', { name: 'Extras' }).getByRole('button', { name: /^More/ }).all()) await more.click();
                    await button(/Add to bill/).click();
                }
                await complete(`${product.name} ${size.name}`);
            }
        }

        const recorded = [];
        for (let n = 1, last = 1; n <= last; n++) {
            const sales = await get(`sales?page=${n}`);
            last = sales.last_page;
            recorded.push(...sales.data.map((s) => Number(s.total)));
        }
        const sorted = (list) => [...list].sort((a, b) => a - b);
        assert.deepStrictEqual(sorted(recorded), sorted(expected), 'every sale must be recorded once with its own total');
        assert(menu.deals.some((d) => d.choices?.length) && menu.products.some((p) => p.extras.length), 'the menu must include choices and extras');

        // Refused for short stock: the reason stays in the payment window and nothing is recorded.
        const before = (await get('sales')).total;
        artisan('tinker', '--execute', 'App\\Models\\Setting::write(["block_short_stock" => true]); App\\Models\\InventoryItem::query()->update(["stock" => 0]);');
        await tap(menu.deals.find((d) => d.choices?.length));
        for (const question of await dialog.getByRole('group').all()) await question.getByRole('button').first().click();
        await button(/Add to bill/).click();
        await button(/Take payment/).click();
        await button(/Complete sale/).click();
        const reason = dialog.getByRole('alert');
        await reason.waitFor();
        assert.match(await reason.innerText(), /NOT saved[^]*Inventory[^]*Pizza Box: needs 1 pcs, record shows 0 pcs/);
        if (shots) await page.screenshot({ path: `${shots}/short-stock.png` });
        assert.strictEqual((await get('sales')).total, before);

        // A short message while a window is open must be lifted above it.
        await page.route('**/api/v1/sales', (route) => route.fulfill({ status: 409, json: { message: 'Prices changed' } }), { times: 1 });
        await button(/Complete sale/).click();
        await page.getByText(/Menu prices changed/).waitFor();
        await page.locator('[popover]:popover-open').getByText(/Menu prices changed/).waitFor();
        if (shots) await page.screenshot({ path: `${shots}/message-on-top.png` });

        console.log(`Selling the whole menu: passed (${expected.length} sales)`);
    } finally {
        await browser?.close();
        server.kill('SIGKILL');
        fs.rmSync(folder, { recursive: true });
    }
})().catch((e) => { console.error(e); process.exitCode = 1; });
