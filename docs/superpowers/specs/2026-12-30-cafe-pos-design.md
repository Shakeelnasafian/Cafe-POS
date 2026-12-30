# Cafe POS – Design

**Status:** approved in conversation, 2026-12-30.

## Intent
An internal management system for one fast food cafe (pizza, rolls, burgers, chicken), in PKR, on desktop
and Android. Every sale deducts its exact recipe ingredients once, and that drives cost, profit and reports.

Later, on the same backend: an Android/iOS staff app (straight after the web app), then customer ordering.

**Not in this phase:** the packaged mobile app, multiple branches, tax.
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

## Addition, 2026-12-30: online ordering
The owner widened the scope: customers order from a public page. Cash on delivery first; Easypaisa, JazzCash and card later.

- **Addresses.** Customers use `/`; staff use `/staff`.
- **Delivery charge.** Rs 50 per km. Free only within 2 km, before 6 pm, for orders of Rs 800 or more; smaller orders are taken and
  pay. All four numbers are settings. The customer's phone shares its
  location and our server measures the distance to the cafe: a straight line plus 30% for roads, with no paid service. The location is kept on the
  order for the rider's map. Customers who do not share it choose an area from a list, each with a distance. Exact road distance could
  come later from OSRM on the same VPS, replacing `Delivery::kmFromShop` only.
- **Flow.** new -> accepted -> on the way (or ready, for pickup) -> completed. Also rejected, and cancelled after acceptance.
- **Stock** is deducted on acceptance. The sale is `pending` until completed, and reports count completed sales only, so cash on
  delivery is not income until it arrives. Refusal at the door is a normal cancelled sale (Admin/Manager), recorded as wastage.
- **Prices** are always worked out by the server when ordering, then kept as agreed.
- **Abuse.** Limits per connection, at most 3 unanswered orders per phone number, staff confirm before anything is cooked.
- **Off by default** until areas, hours and charges are entered. Staff can pause it with one tap.

### The printed menu
- **Deal flavours.** A deal item can list options ("Large Pizza"); the buyer picks one per piece and that recipe leaves the stock.
- **Toppings priced by size** are one extra per size (`for_size`).
- **Price 0** means sold only inside deals. Single wings and the single Bihari roll are like this.
- **Ingredient costs** from the seeder are market estimates (`cost_is_estimate`). A correction or the first purchase replaces them.
- **Recipes** from the seeder are typical amounts flagged `recipe_is_estimate` until someone saves them.
