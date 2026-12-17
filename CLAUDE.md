# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Laravel 12 (PHP ^8.2) app for bookkeeping an LPG 3kg gas reseller ("Rekap Gas LPG"): monthly periods, supplier DOs, daily distributions to customers, cashflow, courier deposits/transfers, savings, external debt. UI text, comments and domain terms are in Indonesian. The same backend serves a server-rendered Blade web UI **and** a JSON API for a Flutter Android app.

## Commands

```bash
composer setup          # install, .env, key:generate, migrate, npm install/build
composer dev            # serve + queue:listen + pail + vite (concurrently)
composer test           # config:clear + php artisan test
php artisan test --filter=SomeTest            # single test / class
php artisan test tests/Feature/ExampleTest.php
vendor/bin/pint         # code style (laravel/pint)
php artisan migrate
```

Tests run on in-memory SQLite (see `phpunit.xml`); `.env.example` defaults to sqlite too, while the README describes MySQL/MariaDB for deployment. `tests/` currently only holds the default example tests.

## Architecture

- **Period is the root aggregate.** `App\Models\Period` (year/month, `status` open/closed, opening_stock/cash/penampung/external_debt/do_unpaid_qty) owns hasMany DOs, distributions, daily expenses, courier deposits, account transfers, external debts, contract payments and savings. `Period::current()` = latest open period; nearly every screen is scoped by `period_id`. Closing/creating periods carries balances forward (`PeriodController`).
- **Two parallel controller layers.** `app/Http/Controllers/*` back the web routes (`routes/web.php`, session auth, `auth` middleware, Blade in `resources/views`). `app/Http/Controllers/Api/*` back `routes/api.php` (Sanctum bearer tokens, responses `{success, data}` / `{success:false, error}`). The `api:` prefix is already applied in `bootstrap/app.php`, so don't add `prefix('api')` in the routes file. The base `Controller` provides `resolvePeriod()` (query/body `period_id`, falling back to the current period) and `ok()`/`error()` JSON helpers. When changing a business rule, update both the web and Api controller.
- **Shared calculation lives in `app/Services`.** `PeriodSummaryService` (summary dashboard numbers, `HPP_PER_TABUNG` = 16,000) and `CashflowSummaryService` exist so web and API use identical formulas — put new aggregate logic there rather than in a controller. Large controllers (`CashflowController`, `DistributionController`, `ExportController`) hold much of the remaining logic.
- **Carry-over convention.** DOs carried over from the prior month are identified by the string `Carry-over` in `delivery_orders.notes` (not a flag). They are unpaid receivables, not new stock, and must be excluded from stock-in (`notes IS NULL OR notes NOT LIKE '%Carry-over%'`) — see `Period::totalDoQty()` and `PeriodSummaryService`.
- **Money is integer rupiah.** Totals are computed as `qty * price_per_unit` in code or `selectRaw`; don't assume a stored `total_value` is reliable.
- **Special contracts:** `ContractDistribution` / `OutletContractPayment` (e.g. fixed monthly contracts for specific outlets) and `DistributionPrediction` (`distributions.generate-prediction` / `compare` routes) are separate from regular distributions.
- **Exports** use maatwebsite/excel classes in `app/Exports` (DO and savings reports) plus `ExportController`.
- `Controller copy.php` is a stray duplicate; ignore it. `graphify-out/` is generated tooling output.
