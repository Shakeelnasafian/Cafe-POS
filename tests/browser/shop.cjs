/**
 * A customer orders on a phone, the cashier takes the order, the customer sees it arrive.
 * Needs a running server on a TEST database with WatanMenuSeeder, a `cashier` login (demo1234),
 * online orders on, shop_location set to 34,71 and whatsapp_number to 03001234567:   node tests/browser/shop.cjs http://127.0.0.1:8000 [screenshot folder]
 */
const assert = require('node:assert');
const { chromium } = require('playwright');
const [url, shots] = process.argv.slice(2);

(async () => {
    const browser = await chromium.launch();
    const problems = [];
    const open = async (viewport, options = {}) => {
        const page = await (await browser.newContext({ viewport, ...options })).newPage();
        page.setDefaultTimeout(8000);
        page.on('console', (m) => m.type() === 'error' && problems.push(m.text()));
        page.on('pageerror', (e) => problems.push(e.message));
        return page;
    };
    const shot = async (page, name) => {
        const wide = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        if (wide > 0) problems.push(`${name} is ${wide}px too wide`);
        if (shots) await page.screenshot({ path: `${shots}/${name}.png` });
    };
    const button = (page, name) => page.getByRole('button', { name });
    try {
        const customer = await open({ width: 360, height: 740 }, { geolocation: { latitude: 34.02, longitude: 71, accuracy: 20 }, permissions: ['geolocation'] });
        // The map service itself is not part of this test.
        await customer.route('**/shop/place', (r) => r.fulfill({ json: { name: 'Mandani, Charsadda' } }));
        await customer.goto(url);
        await button(customer, /^Deal 8/).waitFor();
        // Phones have one way into the menu, and always a way to WhatsApp and to their orders.
        assert.equal(await customer.getByRole('navigation', { name: 'Menu' }).count(), 0);
        assert.match(await customer.getByRole('link', { name: 'Chat with us on WhatsApp' }).getAttribute('href'), /^https:\/\/wa\.me\/923/);
        const left = async (role, name) => (await customer.getByRole(role, { name, exact: true }).boundingBox()).x;
        const places = [await left('link', 'Watan Cafe'), await left('link', 'Cart, 0 items'), await left('link', 'Profile and orders'), await left('button', 'Menu')];
        assert.deepEqual(places, [...places].sort((a, b) => a - b));
        await shot(customer, 'shop-top');
        await customer.getByRole('link', { name: 'Profile and orders' }).click();
        await customer.getByText('No orders on this phone yet').waitFor();
        await shot(customer, 'shop-no-orders');
        await button(customer, 'See the menu').click();
        // The phone's back button closes the sheet and stays on the menu.
        await button(customer, /^Deal 8/).click();
        await customer.goBack();
        await customer.getByRole('dialog').waitFor({ state: 'detached' });
        assert.equal(new URL(customer.url()).pathname, '/');
        await button(customer, /^Deal 8/).click();
        assert(await button(customer, /Choose 3 more/).isDisabled());
        await customer.getByRole('group', { name: 'Medium Pizza 1 of 2' }).getByRole('button', { name: 'Chicken Tikka' }).click();
        await customer.getByRole('group', { name: 'Medium Pizza 2 of 2' }).getByRole('button', { name: 'Cheese Lover' }).click();
        await customer.getByRole('group', { name: 'Small Pizza' }).getByRole('button', { name: 'Hot & Spicy' }).click();
        await shot(customer, 'shop-deal');
        await customer.getByRole('dialog').getByRole('button', { name: /Add to cart/ }).click();
        await button(customer, 'Menu').click();
        await shot(customer, 'shop-menu');
        await customer.getByRole('region', { name: 'Full menu' }).getByRole('button', { name: 'Pizza', exact: true }).click();
        await button(customer, /^Fajita Pizza/).click();
        await button(customer, /^Large/).click();
        await button(customer, 'More Extra Topping').click();
        await shot(customer, 'shop-pizza');
        await button(customer, /Add to cart.*1,300/).click();
        await customer.reload();
        await button(customer, /View cart \(2\)/).click();
        await shot(customer, 'shop-cart');
        // Quantities and removing.
        await button(customer, /One more Fajita/).click();
        await button(customer, /Go to checkout.*4,900/).waitFor();
        await button(customer, /One less Fajita/).click();
        await button(customer, /Go to checkout.*3,600/).click();
        assert.equal(new URL(customer.url()).pathname, '/checkout');
        // The location is asked for without pressing anything, and gives the charge and the village.
        await customer.getByText('2.9 km from the cafe').waitFor();
        assert.equal(await customer.getByLabel('Village or town').inputValue(), 'Mandani, Charsadda');
        // The back button returns to the cart, and a missing detail is named instead of a dead button.
        await customer.goBack();
        await button(customer, /Go to checkout/).click();
        await button(customer, /Place order/).click();
        await customer.getByText('Enter your name.').waitFor();
        await customer.getByText('Enter your address so the rider can find you.').waitFor();
        await customer.waitForTimeout(400);
        await shot(customer, 'shop-missing');
        await customer.getByLabel('Name', { exact: true }).fill('Test Customer');
        await customer.getByLabel('Mobile number').fill('+92 300 1234567');
        await customer.getByText('2.9 km from the cafe').waitFor();
        await customer.getByLabel('House and street').fill('House 5, Shakoor Road');
        await customer.getByLabel(/^Nearest landmark/).fill('the mosque');
        await shot(customer, 'shop-details');
        // The order arrives but the answer is lost; pressing again must not order twice.
        await customer.route('**/shop/orders', async (r) => { await r.fetch(); await r.abort(); }, { times: 1 });
        await button(customer, /Place order/).click();
        await customer.getByText(/No connection/).first().waitFor();
        // Going back while the order is being sent must not hide the result.
        await customer.route('**/shop/orders', async (r) => { await new Promise((done) => setTimeout(done, 1000)); await r.continue(); }, { times: 1 });
        await button(customer, /Place order/).click();
        await customer.evaluate(() => history.back());
        await customer.getByText('Being prepared').waitFor();
        await shot(customer, 'shop-track');
        const number = (await customer.getByText(/^Order W-/).textContent()).trim().slice(6);
        // Another phone finds the order with its number and the mobile number, and keeps it.
        const other = await open({ width: 320, height: 640 });
        await other.goto(`${url}/orders`);
        await other.getByLabel('Order number').fill(number);
        await other.getByLabel('Mobile number you ordered with').fill('0300 1234567');
        await button(other, 'Find my order').click();
        await other.getByText('Being prepared').waitFor();
        await button(other, 'My orders').click();
        await other.getByRole('link', { name: /Track order/ }).waitFor();
        await shot(other, 'shop-found');
        // The menu shows the order that is in progress.
        await customer.getByRole('link', { name: 'Watan Cafe' }).click();
        await customer.getByRole('link', { name: /Track order/ }).waitFor();
        await shot(customer, 'shop-in-progress');

        const staff = await open({ width: 1280, height: 800 });
        await staff.goto(`${url}/staff`);
        await staff.getByLabel('Username').fill('cashier');
        await staff.getByLabel('Password').fill('demo1234');
        await button(staff, 'Sign in').click();
        await staff.getByText('1 new online order').waitFor();
        await shot(staff, 'staff-sell');
        await button(staff, /^Deal 1 /).click();
        await staff.getByRole('dialog').getByRole('button', { name: 'Chicken Tikka' }).click();
        await button(staff, /Add to bill/).click();
        await staff.getByText(/1 Chicken Tikka Pizza \(Small\)/).waitFor();
        await staff.getByText('1 new online order').click();
        await button(staff, 'Accept').waitFor();
        await staff.getByText('House 5, Shakoor Road, Mandani, Charsadda, near the mosque').waitFor();
        await shot(staff, 'staff-orders');
        await button(staff, 'Accept').click();
        assert.match(await staff.locator('a', { hasText: 'Map' }).getAttribute('href'), /destination=34.02,71$/);
        await staff.getByText('Collect in cash').first().waitFor();
        await shot(staff, 'staff-bill');
        await button(staff, 'Close').click();
        await button(staff, 'Sent with rider').click();
        await button(staff, /^Delivered/).click();
        await staff.getByText('No orders right now').waitFor();

        await customer.goto(`${url}/orders`);
        await customer.getByText('Previous orders').waitFor();
        await customer.getByRole('heading', { name: 'Test Customer' }).waitFor();
        await shot(customer, 'shop-orders');
        await customer.getByRole('link', { name: new RegExp(number) }).click();
        await customer.locator('[aria-current=step]', { hasText: 'Delivered' }).waitFor();
        await shot(customer, 'shop-delivered');
        const desktop = await open({ width: 1280, height: 800 });
        await desktop.goto(url);
        await button(desktop, /^Deal 8/).waitFor();
        await shot(desktop, 'shop-desktop');
        await button(desktop, 'Menu').click();
        await desktop.getByRole('region', { name: 'Full menu' }).getByRole('button', { name: 'Burgers', exact: true }).click();
        await shot(desktop, 'shop-desktop-menu');
        await button(desktop, /^Zinger Burger/).first().click();
        await desktop.getByRole('dialog').getByRole('button', { name: /Add to cart/ }).click();
        await desktop.getByRole('link', { name: 'Cart, 1 item' }).click();
        await shot(desktop, 'shop-desktop-cart');
        await button(desktop, 'Go to checkout').click();
        // This browser does not share its location, so the list opens and says why.
        await desktop.getByText(/We could not get your location/).waitFor();
        await desktop.getByLabel('Area').selectOption({ label: '3 km (Rs 150)' });
        await desktop.getByText('Rs 500').first().waitFor();
        await shot(desktop, 'shop-desktop-checkout');
        // A wrong number is named on leaving its box, and letters never get in.
        await desktop.getByLabel('Mobile number').pressSequentially('12ab');
        assert.equal(await desktop.getByLabel('Mobile number').inputValue(), '12');
        await desktop.getByLabel('Name', { exact: true }).focus();
        await desktop.getByText('Enter a mobile number, such as 0300 1234567.').waitFor();
        await button(desktop, 'Back to cart').click();
        await button(desktop, /^Remove/).click();
        await button(desktop, 'Undo').click();
        await button(desktop, /^Remove/).click();
        await desktop.getByText('Your cart is empty').waitFor();
        await desktop.getByRole('link', { name: 'Pizza', exact: true }).click();
        await desktop.waitForTimeout(900);
        // Extras move along to another size, also when an item is changed from the cart.
        await button(desktop, /^Watan Special Pizza/).click();
        await button(desktop, /^Medium/).click();
        await button(desktop, 'More Extra Topping').click();
        await button(desktop, /^Large/).click();
        await button(desktop, /Add to cart.*1,350/).click();
        await button(desktop, /View cart \(1\)/).click();
        await desktop.getByText('Extra Topping x1 (+Rs 150)').waitFor();
        await button(desktop, /^Change Watan/).click();
        await button(desktop, /^Small/).click();
        await button(desktop, /Save changes.*700/).click();
        await desktop.getByText('Watan Special Pizza (Small)').first().waitFor();
        assert.equal(await button(desktop, /^Remove/).count(), 1);
        await desktop.goBack();
        await desktop.waitForTimeout(500);
        assert(await button(desktop, /^Watan Special Pizza/).isVisible());
        await shot(desktop, 'shop-desktop-pizza');
        // No more of one item than the cafe takes, and a wrong order link says what to do.
        await desktop.goto(`${url}/cart`);
        for (let i = 0; i < 9; i++) await button(desktop, /^One more/).click();
        assert(await button(desktop, /^One more/).isDisabled());
        await desktop.goto(`${url}/order/${'a'.repeat(32)}`);
        await desktop.getByText('We cannot find this order.').waitFor();
        assert.deepStrictEqual(problems.filter((p) => !/ERR_FAILED|404/.test(p)), []);
        console.log('Online order: passed');
    } finally {
        await browser.close();
    }
})().catch((e) => { console.error(e); process.exitCode = 1; });
