# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Laravel 12 (PHP ^8.2) app for bookkeeping an LPG 3kg gas reseller ("Rekap Gas LPG"): monthly periods, supplier DOs, daily distributions to customers, cashflow, courier deposits/transfers, savings. UI text, comments and domain terms are in Indonesian. It is a server-rendered Blade web app only; the JSON API for the old Flutter app has been removed.

The README is in Indonesian and useful for the business workflow and contract rules, but its install steps and "Laravel 11" heading are outdated.

## Commands

```bash
composer setup          # install, .env, key:generate, migrate, no Node needed
composer dev            # php artisan serve
composer test           # config:clear + php artisan test
php artisan test --filter=SomeTest            # single test / class
php artisan test tests/Feature/ExampleTest.php
vendor/bin/pint         # code style
php artisan migrate
```

## Database

The app targets MySQL/MariaDB (the local `.env` uses `mysql`), but `phpunit.xml` runs tests on in-memory SQLite and `.env.example` defaults to SQLite. Cashflow queries use MySQL-only `DAY()`; tests that reach them register it on SQLite first (see `MoneyFormulaTest::setUp`). `MoneyFormulaTest` pins balances, profit, DO allocation and customer debt to hand-calculated numbers: run it after touching any formula, and don't adjust its expectations to match new output.

`total_value` (delivery_orders, distributions) and `courier_deposits.net_amount` (`amount - admin_fee`) are stored generated columns: never write to them.

"Backup Database" in the avatar menu (`POST /backup`, `App\Services\DatabaseBackup`) opens `layouts/partials/backup-modal`, which reads per-table progress as streamed JSON lines and then downloads the whole database as `.sql.gz`; nothing is kept on disk and there is no schedule (owner's choice). It dumps through PDO, not `mysqldump`, because the server is MariaDB 10.4 and the local client is MySQL 9; generated columns are left out of the inserts.

`DatabaseSeeder` only creates a test user; it does not seed the outlets, customers or courier the README describes. Login is by `username`, not email.

## Architecture

- **Period is the root aggregate.** `App\Models\Period` (year/month, `status` open/closed, `opening_*` balances) owns DOs, distributions, expenses, courier deposits, account transfers, contract payments and savings. `Period::current()` is the latest open period, and most screens are scoped by `period_id`. Opening balances of a new period are entered in the create form (`PeriodController`, which suggests stock and lists unpaid DOs from the previous month). Deleting is allowed only for the latest period and removes children explicitly.
- **Period lookup and dates.** Pages get their period from `Period::resolve($request->period_id)` (requested, else open, else latest, else redirect to `/periods`). Validate every transaction date with `Period::dateRules($periodId)`, which keeps it inside the period's month; carry-over DOs are the only exception.
- **Writes.** Every store/update/delete runs in `DB::transaction` and validates with upper limits (`MAX_AMOUNT`, `MAX_QTY` in the base `Controller`); keep both in new endpoints. Payments and transfers lock their row first. Validation messages are Indonesian (`lang/id/validation.php`); add new field names to its `attributes`. A customer `paid_amount` above the bill is allowed (old debt), so don't cap it on distribution forms.
- **Web only.** All routes are in `routes/web.php` (session auth, Blade), with one controller per feature in `app/Http/Controllers`.
- **Calculations are only partly shared, so one figure can have several implementations.**
  - The Ringkasan (`/summary`) and Kontrak (`/contract-distributions`) menus were removed, including their controllers and views. The `contract_distributions` table remains (old data kept, unused).
  - `/distributions/compare` shows only payable DOs, monthly profit/loss (`rumah` and `tabungan` expenses are personal withdrawals, not losses; "Sisa" also subtracts `savings` entries of type `in`; `gaji_kurir`, `ruko` and `kontrak_pangkalan` dated day 1–10 count toward the previous month) and expenses by category. The profit row comes from `App\Services\ProfitReport`, shared with the dashboard (`/`). The web `CashflowController` computes its own numbers.
  - The cost price per tabung (HPP) is `periods.cost_price`, entered in the period form and copied from the previous period. Never hardcode 16.000; margin and profit must use the cost price of the period they belong to.
  - Penampung (holding account) balance is `opening_penampung + deposit amount - transfers` (`Period::penampungBalance()`). The courier pays `admin_fee` on top of `amount`, so it reduces cash but not the penampung, and surplus is already part of the transfer amount. Daily running balances are still computed separately in several places.
- **Styling.** All CSS lives in `public/css/app.css` (tokens, shared components, then `u-*` utility classes), loaded by `layouts/partials/stylesheet`; no Vite/Tailwind. Don't add `<style>` blocks or static `style=""` in Blade. Pass dynamic values as custom properties (`style="--v-w:40%"` with class `v-w`). Numbers are formatted Indonesian style: `number_format($x, 0, ',', '.')`.
- **Carry-over convention.** DOs carried over from the prior month are identified only by the string `Carry-over` in `delivery_orders.notes`. They are unpaid debts, not new stock, so exclude them from stock-in (`notes IS NULL OR notes NOT LIKE '%Carry-over%'`; see `Period::totalDoQty()`). Which DOs can still be paid, and in what order, comes from `DeliveryOrder::payableFor()`: it drops older DOs of an outlet that has a later carry-over.
- **Money and transfers.** Money is integer rupiah. The flow is courier sales → penampung (courier deposit) → main account (account transfer) → DO payment. A transfer is allocated to DOs through the `account_transfer_do` pivot, which drives their `payment_status`/`paid_amount`; any `surplus` counts as savings in the main account.
- **Customer debt.** `App\Services\CustomerDebt` is the only cross-month debt figure (`/customers`, dashboard). An overpayment settles older rows only; any excess paid debts from before the app and must never hide newer debt. `Distribution::isBillable()` excludes Rumah, Bocor and Sukmedi up to August 2026.
- **Selling price.** `Customer::defaultPrice()` prefills new distributions: 18.500, 18.000 for customers linked to an outlet (`outlet_id`), and the period's cost price for Rumah/Bocor/Sopir. It is only a default; the entered price is stored.
- **Customer picker.** Distribution forms use `distributions/_customer-picker` (search, plus inline registration via `POST /distributions/customers`) and `_customer-picker-script`, which reloads the list from `GET /distributions/customers` whenever it opens.
- **Outlet contracts.** `outlets.contract_type` is `flat_monthly`, `per_do` or `none`. `OutletContractPayment` tracks the monthly amount owed per outlet. No screen edits it; only the Excel export reads it.
- The delivery-prediction feature was removed; only its `distribution_predictions` table remains (old data kept, unused).
- The Piutang External feature was removed; the `external_debts` table and `periods.opening_external_debt` remain unused (April 2026 still holds an opening value of 1.353.000).

## Known issues the owner chose to ignore

Decided 2026-12-22. Don't fix these or keep suggesting them unless the user asks:

- Closed periods are not fully locked on the server: edit/delete/payment of distributions, edit/delete of DOs and expenses, and delete of deposits, transfers and savings don't check `status`. `PeriodController::destroy` also doesn't recalculate older DOs that were paid by the deleted period's transfers.
- `OutletContractPayment` records are never marked paid (contracts are actually recorded as `kontrak_pangkalan` expenses), so the "7. Kontrak Pangkalan" export sheet always shows "Belum Lunas". Don't use it as a reference.
- Customer debt payments have no payment date or history: they only change `distributions.paid_amount`, and the "Bayar" button is hidden once the period is closed.
