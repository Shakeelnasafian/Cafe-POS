# Cafe POS Web Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkboxes.

**Goal:** The complete staff web app and API, able to sell offline.
**Architecture:** Laravel JSON API under `/api/v1` (token auth); business rules in `app/Services`; Vue SPA in
`resources/js` with an IndexedDB sale queue and a service worker.
**Tech Stack:** PHP 8.3, Laravel, Sanctum, MySQL/MariaDB, dompdf, openspout, Vue 3, Pinia, Tailwind 4, Vite.
**Spec:** `docs/superpowers/specs/2026-12-30-cafe-pos-design.md`

## Global Constraints
- Stock quantities are base units, 3 decimals. Money is PKR, 2 decimals. Timezone Asia/Karachi.
- Only `StockService` writes `inventory_items.stock`. Only `SaleService` writes sales.
- Every endpoint checks an ability from `config/permissions.php`. Cashiers never receive cost data.

## Review Focus (each has a test in the task named)
1. Response lost after the server saved the sale, then resent: one sale, one deduction (T3).
2. Offline sale of an item since archived or repriced: accepted at the price paid, flagged (T3).
3. Same ingredient in several lines of one bill: summed, one movement (T3).
4. Cancelling twice, or receiving a purchase twice: second attempt rejected, stock unchanged (T3, T4).
5. Sale at 1 am: counted on the previous business day (T5).

## Tasks
- [ ] **T1 Foundation:** schema, models, permissions, login, users, activity log, settings. Tests: role matrix, inactive user refused.
- [ ] **T2 Catalogue and stock:** `StockService::move(InventoryItem,$type,$qty,...)`, `Units::toBase/fromBase`, products, variants,
  extras, recipes, deals, images. Tests: unit conversion, average cost, recipe cost, deal cost and profit.
- [ ] **T3 Selling:** `SaleService::create(array $data, User $by): Sale`, `cancel(Sale,User,string $reason,bool $foodMade)`.
  Tests: Zinger Deal takes bottles 10 -> 9 and each ingredient exactly; Review Focus 1-4; discounts; blocking setting.
- [ ] **T4 Buying and spending:** `PurchaseService::receive`, suppliers, payments, expenses, wastage. Test: receive twice.
- [ ] **T5 Reports:** dashboard, all listed reports, PDF and Excel. Tests: profit formula, business day.
- [ ] **T6 Backup:** create, list, download, restore. Verified against a real MariaDB.
- [ ] **T7 Staff app:** all screens; POS usable at 360 px.
- [ ] **T8 Offline:** queue, sync, service worker. Browser test: load, go offline, sell, reload, reconnect, one sale on server.
- [ ] **T9 Release:** demo data, README, VPS deployment guide.
