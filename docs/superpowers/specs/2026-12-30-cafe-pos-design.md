# Cafe POS – Design

**Status:** approved in conversation, 2026-12-30.

## Intent
An internal management system for one fast food cafe (pizza, rolls, burgers, chicken), in PKR, on desktop
and Android. Every sale deducts its exact recipe ingredients once, and that drives cost, profit and reports.

Later, on the same backend: an Android/iOS staff app (straight after the web app), then customer ordering.

**Not in this phase:** customer ordering, the packaged mobile app, multiple branches, tax.
**Failure looks like:** stock deducted twice, a lost offline sale, or a report that changes after the fact.

## Approaches considered
1. **Central REST API + offline-capable web app (chosen).** The mobile app and customer ordering reuse the API,
   and the mobile app can wrap the same screens and offline store.
2. Server-rendered pages. Less code, but cannot sell offline and needs an API added later anyway.
3. Separate native Android app for offline. Two codebases holding the same selling rules.

Technology: Laravel + MySQL, Vue, on the owner's VPS.

## Decisions
**Catalogue.** Product -> one or more variants (each has price, fallback purchase price, recipe). Extras are shared
between products and have their own price and recipe. Deals contain variants with quantities. No hard-coded menu or
ingredient list. Things that have been sold are archived, never erased.

**Stock.** Kept in base units (g, ml, pcs). KG/Litre are entry and display units. Every change is an append-only
movement with the balance after it. Cost is a weighted average of purchase prices. The four chicken items are
created on install and have their own screen and report; more can be added.

**Selling.** Each sale gets a UUID on the device before it is sent. The server accepts a UUID once; a repeat returns
the original sale. Sale, items and stock movements commit in one transaction with stock rows locked.
Prices, names and costs are copied to the sale so history never changes.

**Short stock.** Warn and allow by default; a setting switches to blocking. Never blocks a synced offline sale.

**Offline.** The device caches the app, menu and signed-in user. Every sale is written to device storage before it is
sent, and removed only when the server confirms it. Offline bills print a device reference, searchable later; the
invoice number is assigned on sync. Synced sales keep the price the customer paid; differences from current
prices are flagged. Rejected sales stay on the device and are shown, never dropped. Everything except selling
needs a connection.

**Cancelling.** Admin/Manager. "Was the food made?" No: stock is restored. Yes: stock is restored and then written off
as wastage, so the net change is zero and the wastage report shows it. A sale can be cancelled once.

**Money.** Net profit = sales - ingredient cost of sales - wastage - stock count losses - expenses. Stock purchases are not
expenses; they become cost when used.

**Business day.** A setting for the hour the day starts (default 5 am), so sales after midnight count to the right day.

**Roles.** Admin: everything. Manager: everything except users, backups, creating sales. Cashier: sell, view and
reprint sales; never sees costs. Inventory Manager: stock, recipes, purchases, suppliers, stock reports.
Enforced by the server.

**Bills.** 58 mm, 80 mm, A6, A5, A4 through the device's own print dialog, so any installed printer works, plus PDF.
Android Bluetooth printers without a print service need a helper app such as RawBT.

**Backup.** Daily and on demand; download and restore by Admin. A safety backup is taken before every restore.
