# Verification report — Sendian pharma store

Date of the run recorded here: 2026-11-30. Environment: Linux container, PHP 8.3.6, PostgreSQL 16.15, Node 22.23, Chromium via Playwright 1.63.
Everything below was actually executed in that environment unless it is marked **not verified** or **blocked**.

## 1. Summary

| Check | Command | Outcome |
| --- | --- | --- |
| Clean database setup + migrations | `php artisan migrate:fresh` | 7 migrations ran, no errors |
| Deterministic development seed | `php artisan migrate:fresh --seed`, twice | Identical products, batches, orders and totals on both runs (same checksum) |
| Code formatting | `vendor/bin/pint --test` | Passed |
| Static analysis | PHPStan + Larastan, level 5, over `app config database routes` | **0 errors** (see blocked item B1 for how it was run) |
| Unit + integration tests against PostgreSQL | `php artisan test` | **68 tests, 1,182 assertions, all passed** (≈17 s) |
| Production asset build | `npm run build` | Built, no warnings |
| Browser tests | `npx playwright test` (Chromium) | **16 tests, all passed** (≈1 min) |
| Production caches | `config:cache`, `route:cache`, `view:cache`, `event:cache` | All exit 0 |
| Queue worker | status change → `queue:work --once` | Queued notification processed, 0 failed jobs |
| Scheduler | `schedule:run`, `schedule:list` | Heartbeat ran; 4 tasks listed |
| Local dev command | `composer dev` | App, worker, scheduler and Vite all started; `/up` returned 200 |
| Server log after the browser run | `storage/logs/laravel.log` | 0 error-level entries |
| Browser console during the browser run | asserted inside the tests | No console errors, no page errors, no HTTP 5xx |

## 2. Implemented workflows

- **Public**: landing page, pharmacy registration (email, password, phone, pharmacy name, delivery/contact details, logo, four separately labelled document uploads), sign-in, email verification, password recovery, language switch.
- **Pharmacy portal**: application status with requested corrections and replacement upload, profile and delivery details, catalog (exact barcode search, name search, filters by category / manufacturer / agent / availability, quantity steppers), product detail with gallery, persistent database cart, checkout, order detail with timeline, bank payment instructions with copy controls, transfer reference + private receipt upload, purchase history, invoices (printable), account statement.
- **Staff portal**: dashboard with counters linking to filtered queues, in-app notifications, pharmacy review queue and account detail (documents with version history, internal notes, state changes), products and product images, categories / manufacturers / agents, Excel import (template, preview, mapping, confirm, error report), stock batches / receipts / counts / quarantine / movements / batch trace, order fulfilment and returns, transfer review, COD collection, receivables with statements, credit notes, allocations, refunds, finance items, exports, payment settings, team, audit history, two-factor enrolment.
- **Arabic (default, RTL) and English (LTR)** for every screen; all interface strings are externalised (928 strings in `lang/ar.json`).

## 3. Acceptance criteria

| Scenario | Result | Evidence (test) |
| --- | --- | --- |
| **Registration and review** — four documents and logo persist; staff notification appears; correction upload available when requested; approved verified account can shop | **Passed** | `RegistrationReviewTest` (6 tests); browser: `04-onboarding` (2 tests) |
| **Account restrictions** — pending, changes-requested, suspended and blocked accounts cannot order, including during an existing session | **Passed** | `AccountRestrictionsTest` (7 tests, incl. Livewire actions refused after a mid-session suspension); browser: `02-shopping` (suspended account) |
| **Role and ownership rules** — two pharmacies isolated across records and files; staff without the permission cannot approve pharmacies, post payments or change inventory | **Passed** | `AccessControlTest` (5 tests: isolation of orders, invoices, documents, receipts, lists, statements; 5 roles × forbidden actions; 2FA; admin bootstrap; login lockout) |
| **Catalog and Excel** — multi-image ordering; barcode leading zeroes persist; invalid rows, duplicates, stale previews, failed writes and retry covered | **Passed** | `CatalogTest` (4 tests), `ImportTest` (11 tests) |
| **Inventory** — simultaneous orders compete for the last unit safely; FEFO excludes ineligible batches; cancellation, expiry, dispatch and returns adjust stock exactly once | **Passed** | `InventoryTest` (8 tests), `ConcurrencyTest` (3 tests using 4–6 real OS processes with separate PostgreSQL connections) |
| **Checkout and settings** — changed prices and stock surfaced before confirmation; repeated submission creates one order; disabled payment methods cannot be submitted; historical orders keep their bank settings | **Passed** | `CheckoutTest` (7 tests), `ConcurrencyTest::test_the_same_checkout_submitted_in_parallel_creates_one_order` |
| **Bank transfer** — receipt upload, verification, rejection and resubmission, partial payments, final settlement, duplicate approval, dispatch gate | **Passed** | `PaymentsTest` (4 bank-transfer tests), `ConcurrencyTest::test_parallel_approvals_of_one_transfer_post_one_payment`; browser: `03-bank-transfer` (2 tests) |
| **Cash on delivery** — unpaid order can dispatch; delivery and collection recorded independently; collection updates the correct balance | **Passed** | `PaymentsTest::test_cash_on_delivery_…`, `…reversed_not_deleted` |
| **Accounts receivable** — advances auto-allocate at invoicing; credits, refunds, statements, exports and rounding reconcile to the source records | **Passed** | `ReceivablesTest` (5 tests; every balance is compared with its source rows and the identity *outstanding − unapplied = invoiced − credited − paid + refunded*), `MoneyTest` (4 tests) |
| **Browser and accessibility** — core Arabic RTL and English LTR workflows; small mobile, tablet and desktop layouts; keyboard flow, focus, visible errors | **Passed in Chromium only.** Firefox and WebKit **not verified** (blocked, B2) | browser: `01-accessibility-responsive` (9 tests), `02`, `03`, `04` |

Also covered: every screen renders in both languages against the demo data (`PagesRenderTest`, 54 URLs × 2 locales) and the health endpoint.

## 4. Browsers, viewports and devices

| | What was exercised |
| --- | --- |
| Browser engines **run** | Chromium (Playwright 1.63, headless) |
| Browser engines **not run** | Firefox, WebKit — not installed in the build environment (B2) |
| Emulated viewports | 320 × 640 (small mobile), 768 × 1024 (tablet), 1280 × 800 (desktop), plus Playwright's default 1280 × 720 for the workflow tests. Each of the three sizes was checked on 29 pages + an order detail, in Arabic and in English, for page-level horizontal overflow |
| Real devices | **None.** No physical phone, tablet or touch screen was used |
| Assistive technology | **None.** No screen reader was used |

Problems the browser tests found and that were fixed: visually-hidden labels inside tables widened the page; grid/flex children did not shrink so wide tables pushed the layout; the demo banner sat beside the staff sidebar instead of above it; quantity buttons were 28 px tall (now 44 px); the sign-in field stole focus from the skip link.

## 5. Blocked checks

| # | Check | Failing command / dependency | Observed impact |
| --- | --- | --- | --- |
| B1 | Standard `composer install` of the static analyser | `composer require --dev larastan/larastan` → "Could not authenticate against github.com" (archive downloads from GitHub are denied by the environment's network policy; `phpstan/phpstan` has no source fallback) | Larastan is declared in `composer.json`/`composer.lock`, but here the three packages were fetched with `git clone` and PHPStan was run from its phar with a small local autoload shim. The analysis itself ran and is clean. **Not verified:** that `composer install` followed by `composer analyse` works unmodified on a normal network |
| B2 | Firefox and WebKit browser runs | The engines are not installed and installing browsers is not permitted in this environment | The Playwright config has the two projects ready (`E2E_ALL_BROWSERS=1`). **Not verified** on those engines |
| B3 | A fully clean `composer setup` from a fresh clone | Same network restriction as B1 (all PHP packages had to be installed from source) | Each step of the script was run individually here (install, key, migrate, storage link, npm install, build); the script as one command on a fresh machine is **not verified** |

| B4 | Building the production Docker image | `docker build .` → `deb.debian.org` is denied by the environment's network policy (HTTP 403 from the proxy); GitHub archive downloads are denied too | The image was **not built**. Tested instead: the Apache and PHP configuration inside the real `php:8.3-apache` base image, every start-script step against a fresh database, HTTPS URL generation behind a proxy, and `npm ci` against the lockfile. The zero-configuration demo path (embedded PostgreSQL, generated key, demo seed, restart keeps key and data) was run end to end on the build host with PostgreSQL 16. **Not verified here:** the `apt-get` / PHP-extension build step, `composer install --no-dev` inside the build, and the embedded database inside the built image |

## 6. Known gaps and limits

Not implemented, or deliberately simplified:

- **WCAG 2.2 AA is a target, not an audited result.** Semantic HTML, labels, keyboard operation, visible focus, native dialogs, text status labels and error association are implemented and partly tested, but no automated accessibility scanner, contrast measurement or screen-reader pass was run.
- **Arabic text was produced with AI assistance** and has not been proof-read by a native-speaking operator. Arabic plurals use a simplified form (one wording for 2 and above).
- **Invoices are HTML pages** that print or save as PDF from the browser; there is no server-generated PDF file.
- **Email was verified only through the log mailer.** No SMTP provider was used. Staff are notified in-app only (no staff emails).
- **One login per pharmacy.** There are no multiple users or sub-roles inside a pharmacy.
- **Orders ship in one dispatch**; partial dispatch / back-orders are not supported.
- **Order adjustments (discounts)**: the amount field exists on orders and invoices and is included in totals, but there is no screen to set one, so it is always zero.
- **Refunds are records** of money paid back by finance; there is no bank integration.
- **Uploaded files are type- and size-checked but not virus-scanned.**
- **No data-retention or deletion tooling** for licences and receipts.
- **Performance and load were not tested.** Lists are paginated server-side and lazy loading is forbidden outside production (the suite runs with that on), but no volume benchmark was run; an import is capped at 5,000 rows.
- **Backup and restore commands are documented, not executed.**
- **Production deployment was not performed.** HTTPS enforcement, HSTS, secure cookies and S3-compatible storage are configured by environment but were not exercised on a real host. Staff two-factor enforcement was tested by switching the same configuration flag production uses.
- **A customer credit facility is out of scope** (checkout offers bank transfer and cash on delivery only).

## 7. Production settings awaiting the owner

See README section 17: country, timezone, currency, tax rules and invoice wording, delivery charges, reservation window, stock thresholds, bank details and enabled payment methods, legal company name, mail provider and sender, upload limits and retention, hosting region and backups, and a native review of the Arabic text.
