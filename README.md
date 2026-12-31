# Cafe POS

Internal management system for a fast food cafe: selling, recipes, automatic stock deduction, chicken stock, deals,
purchases, suppliers, expenses, reports, users and backups. Works on desktop and Android, and keeps selling without internet.

- **Design and decisions:** `docs/superpowers/specs/2026-12-30-cafe-pos-design.md`
- **Install on a VPS:** `docs/DEPLOY.md`

## Run it locally

Needs PHP 8.3, Composer, Node 22 and MySQL or MariaDB.

```bash
composer install && npm install && cp .env.example .env    # then set DB_* in .env
php artisan key:generate && php artisan storage:link
php artisan migrate:fresh --seeder=DemoSeeder              # sample cafe; erases that database
npm run build && php artisan serve
```

For Watan Cafe's real menu instead: `php artisan migrate:fresh --seeder=WatanMenuSeeder`, then `php artisan app:admin owner`.

Customers order at `/`, staff sign in at `/staff`. Demo logins: `admin`, `manager`, `cashier`, `store`, all with password `demo1234`.

## How it is built

| Where | What |
|---|---|
| `routes/api.php`, `config/permissions.php` | The API and what each role may do |
| `app/Services/StockService.php` | The only code that changes stock; every change leaves a movement |
| `app/Services/SaleService.php` | Selling and cancelling, one transaction, each sale uuid accepted once |
| `app/Services/OnlineOrderService.php` | Customer orders; accepting one creates an unpaid sale, delivering it completes the sale |
| `resources/js/shop` | The customers' page |
| `app/Services/ReportService.php` | All reports; screen, PDF and Excel share one result |
| `resources/js/stores/queue.js` | Sales saved on the device and sent later |
| `resources/js/lib/offline.js`, `public/sw.js` | Keep the app itself on the device |

The mobile app will reuse `resources/js` with `VITE_API_URL` set to the server address.

## Tests

```bash
php artisan test
npm run build && node tests/browser/till.cjs       # sells the whole menu; needs Playwright
node tests/browser/offline.cjs                     # needs Playwright and a demo database
node tests/browser/shop.cjs http://127.0.0.1:8000  # setup is described in the file
```

GitHub runs the first three on every pull request (`.github/workflows/tests.yml`).
