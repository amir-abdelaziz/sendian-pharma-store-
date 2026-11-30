# Sendian pharma store

B2B wholesale ordering platform: approved pharmacies order from a single pharmaceutical warehouse.
One deployable Laravel application with a persistent PostgreSQL database, a pharmacy storefront and a staff administration portal.

> **العربية** — منصة طلبات جملة للصيدليات المعتمدة من مستودع أدوية واحد. الواجهة عربية افتراضياً (RTL) مع ترجمة إنجليزية كاملة.
> للتشغيل السريع: `composer setup` ثم `php artisan db:seed` ثم `composer dev`، وافتح `http://localhost:8000`.

- What was built and how it was verified: [`docs/VERIFICATION.md`](docs/VERIFICATION.md)
- All data in development seeds is fictional. The demo currency is `XTS` (the ISO test code).

## Contents

1. [Stack and architecture](#1-stack-and-architecture)
2. [Clean setup](#2-clean-setup)
3. [First administrator and staff permissions](#3-first-administrator-and-staff-permissions)
4. [Business configuration](#4-business-configuration)
5. [Payment configuration](#5-payment-configuration)
6. [Order and payment states](#6-order-and-payment-states)
7. [Stock, FEFO and reservation expiry](#7-stock-fefo-and-reservation-expiry)
8. [Excel import](#8-excel-import)
9. [Invoices, payments and balances](#9-invoices-payments-and-balances)
10. [Local email](#10-local-email)
11. [Private uploads and catalog images](#11-private-uploads-and-catalog-images)
12. [Queues and scheduling](#12-queues-and-scheduling)
13. [Tests](#13-tests)
14. [Backup and restore](#14-backup-and-restore)
15. [Production deployment](#15-production-deployment)
16. [Monitoring and troubleshooting](#16-monitoring-and-troubleshooting)
17. [Production settings awaiting the owner](#17-production-settings-awaiting-the-owner)

---

## 1. Stack and architecture

| Layer | Choice |
| --- | --- |
| Framework | Laravel 13 (PHP 8.3+) |
| Database | PostgreSQL 14+ (built and tested on 16) |
| UI | Blade + Livewire 4 (catalog, cart, checkout) + Tailwind CSS 4, built with Vite |
| Excel | PhpSpreadsheet |
| Images | Intervention Image (GD) — responsive WebP derivatives |
| Two-factor | TOTP (`pragmarx/google2fa`) + QR (`bacon/bacon-qr-code`) |
| Tests | PHPUnit against PostgreSQL, Playwright for browsers, Pint, Larastan (PHPStan level 5) |

Code is organised around the business areas. Business rules live in server-side services; controllers and Livewire components only validate input, authorise and call a service.

```
app/Services/OnboardingService.php   registration, document versions, account states
app/Services/CatalogService.php      products, reference records, product images
app/Services/ImportService.php       Excel preview / confirm
app/Services/InventoryService.php    batches, FEFO reservation, dispatch, returns (every stock change)
app/Services/CartService.php         database cart per pharmacy
app/Services/CheckoutService.php     server-side totals, change detection, retry-safe order placement
app/Services/OrderService.php        fulfilment state machine, cancellation, reservation expiry, returns
app/Services/PaymentService.php      transfer submissions, verification, COD collection, reversal
app/Services/ReceivablesService.php  invoices, allocations, credit notes, refunds, balances, statements
app/Policies/OwnershipPolicy.php     record ownership; app/Enums/StaffRole.php: role → permissions
config/sendian.php                   business configuration (country, currency, tax, delivery, limits)
```

Critical invariants are also enforced by PostgreSQL itself: foreign keys with `RESTRICT`, unique barcode / order reference / invoice number / idempotency keys, `CHECK` constraints on statuses, on totals adding up, on `0 ≤ reserved ≤ on hand`, one primary image per product, and one posted payment per bank reference.

## 2. Clean setup

Requirements: PHP 8.3+ with `pdo_pgsql`, `gd`, `intl`, `zip`, `mbstring`; Composer; Node 20+; PostgreSQL 14+.

```bash
# 1. database
sudo -u postgres psql -c "CREATE ROLE sendian LOGIN PASSWORD 'choose-one' CREATEDB" \
                      -c "CREATE DATABASE sendian OWNER sendian" \
                      -c "CREATE DATABASE sendian_test OWNER sendian"

# 2. application (installs PHP + JS dependencies, creates .env and APP_KEY, migrates, links storage, builds assets)
cp .env.example .env            # then set DB_PASSWORD (and review the SENDIAN_* values)
composer setup

# 3. optional: fictional demo data (refuses to run when APP_ENV=production)
php artisan db:seed

# 4. run everything locally: web server + queue worker + scheduler + Vite
composer dev                     # http://localhost:8000
```

`composer dev` starts four processes: `php artisan serve`, `php artisan queue:work`, `php artisan schedule:work` and `npm run dev`.
To reset to a clean state at any time: `php artisan migrate:fresh --seed`.

### Demo accounts (development seed only)

Password for every demo account: `Sendian-Demo-2026`

| Email | Who |
| --- | --- |
| `admin@sendian.test` | Administrator |
| `reviewer@sendian.test` | Pharmacy reviewer |
| `inventory@sendian.test` | Inventory operator |
| `orders@sendian.test` | Order operator |
| `finance@sendian.test` | Finance operator |
| `nakheel@pharmacy.test`, `waha@pharmacy.test` | Active pharmacies (with orders) |
| `amal@pharmacy.test` | Pending review |
| `shifa@pharmacy.test` | Changes requested (one document to replace) |
| `rabie@pharmacy.test` | Suspended |
| `madina@pharmacy.test` | Blocked, email not verified |

The seed is deterministic: running it twice produces identical products, batches, orders and totals.

## 3. First administrator and staff permissions

Production starts with **no accounts and no default password**. Create the first administrator from the server:

```bash
php artisan sendian:create-admin owner@example.com --name="Full Name"
# prompts for a password (min 10 characters, letters and numbers).
# Non-interactive: SENDIAN_ADMIN_PASSWORD='…' php artisan sendian:create-admin owner@example.com
```

The administrator signs in, is sent to **My security** to set up two-factor authentication (authenticator app + one-time recovery codes), and then creates the other staff accounts under **Team**. Two-factor is mandatory for staff when `APP_ENV=production` (`SENDIAN_STAFF_REQUIRE_2FA`, default follows the environment). An administrator can reset another member's two-factor from **Team**; `--role=` on the command creates other roles.

| Permission | Administrator | Pharmacy reviewer | Inventory operator | Order operator | Finance operator |
| --- | :-: | :-: | :-: | :-: | :-: |
| View pharmacy accounts | ✓ | ✓ | | ✓ | ✓ |
| Review applications, view documents, change account state | ✓ | ✓ | | | |
| Products, images, categories, manufacturers, agents, Excel import | ✓ | | ✓ | | |
| Stock batches, receipts, counts, quarantine | ✓ | | ✓ | | |
| View orders | ✓ | | | ✓ | ✓ |
| Fulfil / cancel orders, record inspected returns | ✓ | | | ✓ | |
| View transfers, receipts, receivables | ✓ | | | | ✓ |
| Verify transfers, record cash, credit notes, allocations, refunds | ✓ | | | | ✓ |
| Finance exports | ✓ | | | | ✓ |
| Payment settings, team, audit history | ✓ | | | | |

Permissions and record ownership are checked on the server for every view, mutation, download and export (route middleware + gates). A pharmacy user only ever reaches its own cart, documents, orders, invoices, receipts and balances.

Pharmacy account states: **Pending review → Active**, **Pending review ⇄ Changes requested**, **Active ⇄ Suspended**, any → **Blocked**, **Blocked → Active** (reinstate). Every change records previous state, new state, actor, customer-visible reason, internal note and time. Internal notes are never shown to the pharmacy. Trade prices, cart and checkout need an **Active** pharmacy **and** a verified email; this is re-evaluated on every request, so a suspension takes effect inside an open session.

## 4. Business configuration

Everything is environment-driven (`config/sendian.php`); nothing is hard-coded to a country.

| Variable | Meaning | Dev default |
| --- | --- | --- |
| `SENDIAN_COMPANY_NAME` | Seller name on invoices | Sendian pharma store |
| `SENDIAN_COUNTRY` | ISO 3166-1 alpha-2 | `XX` |
| `SENDIAN_TIMEZONE` | Business timezone for document dates and expiry | `UTC` |
| `SENDIAN_CURRENCY`, `SENDIAN_CURRENCY_DECIMALS`, `SENDIAN_CURRENCY_SYMBOL` | Single operating currency, stored on every order, invoice, payment, credit note and refund | `XTS`, `2`, `XTS` |
| `SENDIAN_TAX_ENABLED`, `SENDIAN_TAX_RATE_BP`, `SENDIAN_TAX_LABEL`, `SENDIAN_TAX_REGISTRATION_NUMBER`, `SENDIAN_TAX_ON_DELIVERY` | Tax; rate in basis points (1500 = 15 %) | on, 1500, VAT |
| `SENDIAN_DELIVERY_FEE_MINOR`, `SENDIAN_DELIVERY_FREE_FROM_MINOR` | Flat delivery charge and optional free-delivery threshold (minor units; empty = no threshold) | 2500, empty |
| `SENDIAN_DOCUMENT_MAX_KB`, `SENDIAN_LOGO_MAX_KB`, `SENDIAN_RECEIPT_MAX_KB`, `SENDIAN_PRODUCT_IMAGE_MAX_KB` | Upload limits | 5120 / 2048 / 5120 / 4096 |
| `SENDIAN_IMPORT_MAX_KB`, `SENDIAN_IMPORT_MAX_ROWS` | Excel limits | 2048 / 5000 |
| `SENDIAN_RESERVATION_MINUTES` | Stock reservation window for unpaid bank-transfer orders | 2880 (48 h) |
| `SENDIAN_LOW_STOCK_THRESHOLD`, `SENDIAN_EXPIRY_WARNING_DAYS` | Warehouse view thresholds | 20 / 90 |

**Money and rounding.** All amounts are integers in the currency's minor unit; no floating-point arithmetic touches money. Prices are tax-exclusive. `line total = unit price × quantity`; `subtotal = Σ line totals`; `tax = round_half_up((subtotal + delivery fee if taxed) × rate)` computed **once per order** on the total base, to the minor unit; `total = subtotal + delivery + adjustment + tax`. The same figures are copied to the invoice, so invoices, statements and exports reconcile exactly.

## 5. Payment configuration

**Staff → Payment settings** (administrator only):

- Show or hide **Bank transfer** and **Cash on delivery** independently. A hidden method is refused by the server for new orders, including from a checkout tab that was already open. If both are hidden the cart is kept and checkout explains why it is unavailable.
- Bank details: beneficiary name, bank name, account number, optional IBAN and SWIFT/BIC, payment instructions. Bank transfer cannot be enabled until the three required fields are filled.
- Each accepted order stores a snapshot of its payment method and of the bank details it was shown; later changes never alter existing orders.
- Every change is written to the audit history with before/after values.
- **Catalog display**: whether the staff-visible original price is shown to pharmacies as a reference price (off by default). Acquisition cost is never shown to pharmacies.

## 6. Order and payment states

Fulfilment and payment are separate.

```
Fulfilment:  placed → confirmed → preparing → dispatched → delivered
             placed | confirmed | preparing → cancelled
Returns:     none → partial → full            (tracked separately, after dispatch)
Payment:     awaiting payment → under review → partially paid → paid → partially refunded / refunded
```

| Action | Who | Effect |
| --- | --- | --- |
| Place | Active, verified pharmacy | Order + lines + stock reservation commit in one transaction; retry-safe (idempotency key) |
| Confirm, start preparing | Order operator | State change, timeline entry |
| Dispatch | Order operator | Reservation consumed, invoice issued, advances applied. **Bank transfer: only when verified payments cover the total. COD: allowed unpaid.** |
| Mark delivered | Order operator | Delivery recorded; for COD this does **not** mark the order paid |
| Cancel | Order operator (any open state); pharmacy only while *placed*, unpaid and with no transfer under review | Reserved stock released exactly once; verified money becomes a finance item |
| Record inspected return | Order operator | Per line: back to saleable stock, into quarantine, or discarded |
| Submit transfer details / receipt | Pharmacy (own order) | Payment → under review |
| Accept / reject transfer | Finance | Accept posts the amount **actually received**; reject shows an explanation and allows resubmission |
| Record cash collected | Finance | COD payment; paid only when the full amount is recorded |
| Credit note, allocation, refund, reversal | Finance | New traceable rows; posted documents are never edited |

The pharmacy sees a customer-safe timeline; internal events stay internal.

## 7. Stock, FEFO and reservation expiry

- Stock is tracked per product **batch**: batch number, expiry date, on-hand quantity, reserved quantity, optional location. *Available* = on hand − reserved on batches that are neither expired nor quarantined.
- Every change is an attributed **movement** (receipt, count/adjustment, reservation, release, dispatch, quarantine, release from quarantine, inspected return).
- Allocation is **first expiry, first out**, tie-broken by batch id. Batches are always locked in the same order (`SELECT … FOR UPDATE`), so concurrent buyers cannot reserve the same last unit.
- At dispatch a reservation on a batch that has since expired or been quarantined is replaced from other saleable stock in the same transaction; if that is impossible the dispatch is refused and the order is flagged **Needs attention**.
- Warehouse views: all batches, low stock, approaching expiry, expired, quarantined; a batch page traces it to the orders and pharmacies it went to.

**Reservation expiry (bank transfer).** An unpaid bank-transfer order keeps its reservation for `SENDIAN_RESERVATION_MINUTES` (default 48 hours). The scheduled command `sendian:expire-reservations` (every 5 minutes) then:

- cancels orders with **no** verified payment and **no** transfer under review, releasing their stock;
- never cancels an order with a receipt under review or a partial payment — it flags it for staff and raises one notification;
- is safe to run repeatedly (a second run changes nothing).

Run it by hand with `php artisan sendian:expire-reservations`. COD orders have no payment window.

## 8. Excel import

**Staff → Excel import → Download XLSX template.** The template has an Instructions sheet, example rows and these stable headers:

```text
Products: name | barcode | manufacturer | agent | original_price | sale_price | category | unit | is_active
Batches:  barcode | batch_number | expiry_date | quantity
```

- **Barcode cells must be Text** (the template column already is) so leading zeroes are kept; a numeric barcode cell is rejected rather than silently losing zeroes.
- Prices are in major units with up to the currency's decimals (`12.50`). Booleans: `TRUE/FALSE`, `1/0`, `yes/no`, `نعم/لا`. Batch expiry: `YYYY-MM-DD`.
- Required when creating: `name, barcode, manufacturer, sale_price, category, unit`. Optional: `agent`, `original_price` (defaults to the sale price), `is_active` (defaults to not published).
- **Blank cells on update keep the current value.** A product import never changes photos or stock.
- Formula cells are rejected. Files are capped by size, row count and decompressed size.

Flow: upload → **dry-run preview** (nothing is written) with per-row, per-column errors and a downloadable CSV error report → new manufacturers / agents / categories are listed so you can confirm creating them or map them to an existing record → proposed changes to existing products are shown field by field → **Confirm**.

- Modes: **Create only** (existing barcodes are errors) and **Create or update by barcode**.
- **Opening stock** is a separate, audited import action: each row creates a batch and an inventory movement; a batch that already exists (or appears twice) is reported as a duplicate.
- Confirmation is bound to the previewed file, the staff member who previewed it and the catalog state it was validated against. It re-validates, applies everything in one transaction and runs only once (a repeated confirm does nothing). If the catalog changed since the preview, the preview is rejected as out of date. A failure rolls everything back; the outcome, actor, mode and counts are recorded.

## 9. Invoices, payments and balances

- A unique sales invoice is issued **at dispatch**; it is printable and can be saved as PDF from the browser.
- Verified transfers received before dispatch are recorded as **advances** and applied to the invoice automatically when it is posted. Payments are applied through explicit **allocations**; a payment cannot be allocated twice or beyond its usable balance.
- Approved returns are credited with a **credit note** (partial or full). A cash **refund** is a separate, traceable event and can only be paid out of unapplied money.
- A paid order cancelled before dispatch, and transfers that arrive for a cancelled order, create a **finance item** for resolution.
- **Invoiced, paid, outstanding and unapplied credit** are shown separately. The pharmacy statement, the staff receivables screen, the dashboard and the period exports (XLSX / CSV, with pharmacy, payment-status and date filters) are all computed from the same tables. Exports neutralise formula-like text.
- Scope: sales, collections and receivables with the two payment methods above. A customer credit facility is a separate business decision and is not implemented.

## 10. Local email

`MAIL_MAILER=log` by default: every email (verification link, password reset, account status change) is written to `storage/logs/laravel.log`. To see rendered emails locally, run [Mailpit](https://mailpit.axllent.org/) and set `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`. In production configure a real SMTP/API mailer and `MAIL_FROM_ADDRESS`. Status-change emails are queued — a worker must be running.

## 11. Private uploads and catalog images

- **Registration documents, pharmacy logos, transfer receipts and import files** are stored on the private disk (`SENDIAN_PRIVATE_DISK`, default `storage/app/private`), never under the web root. Storage keys are generated; content type is detected from the file contents (PDF, JPG, PNG only) and size-limited. Files are served only through authorised controller actions with `nosniff`, a sandboxing CSP and `no-store`. Replaced documents are kept as versions for review.
- **Catalog images** are on a separate public disk (`SENDIAN_CATALOG_DISK`), re-encoded to WebP in three widths.
- Bank references, licences, receipt contents and secrets are not written to application logs.
- With more than one application server, point both disks at S3-compatible storage (private bucket for the first, public/CDN for the second).

## 12. Queues and scheduling

- Queue: `QUEUE_CONNECTION=database`. Run `php artisan queue:work --tries=3` under a process supervisor.
- Scheduler: one cron entry — `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1` (or `php artisan schedule:work` locally).

| Task | When |
| --- | --- |
| `sendian:expire-reservations` | every 5 minutes |
| scheduler heartbeat (read by `/health`) | every minute |
| `queue:prune-failed --hours=720`, `auth:clear-resets` | daily |

## 13. Tests

```bash
composer test          # PHPUnit: unit + integration against PostgreSQL (database: sendian_test)
composer lint          # Pint (code style)
composer analyse       # Larastan / PHPStan level 5
npm run build          # production asset build
npm run test:e2e       # Playwright (rebuilds assets, resets the dev database with the demo seed, starts a server)
```

- The integration suite includes real multi-process races (separate PostgreSQL connections) for the last unit of stock, a double-submitted checkout and a double-approved transfer.
- Browser tests need Chromium (`npx playwright install chromium`). To run all three engines: `npx playwright install firefox webkit` then `E2E_ALL_BROWSERS=1 npm run test:e2e`.
- `npm run test:e2e` **wipes the development database** (`migrate:fresh --seed`).

## 14. Backup and restore

Two things hold state: the PostgreSQL database and the uploaded files. Back them up together.

```bash
# backup
pg_dump --format=custom --no-owner --file=sendian-$(date +%F).dump "$DATABASE_URL"
tar -czf sendian-files-$(date +%F).tar.gz -C storage/app private public     # skip if both disks are object storage (enable bucket versioning instead)

# restore (into an empty database)
createdb sendian_restore
pg_restore --no-owner --dbname=sendian_restore sendian-YYYY-MM-DD.dump
tar -xzf sendian-files-YYYY-MM-DD.tar.gz -C storage/app
php artisan storage:link && php artisan migrate --force && php artisan optimize
```

Keep `APP_KEY` safe and unchanged: it encrypts staff two-factor secrets; without it staff must re-enrol. Take backups at least daily with point-in-time recovery for the database, store them off-site and encrypted (they contain licences and receipts), and rehearse a restore. The backup and restore commands above are documented, standard procedures; they were not executed as part of the automated verification.

## 15. Production deployment

Work was done and verified locally; deployment is a documented procedure, not something that has been performed.

**Railway / Docker:** the repository ships a `Dockerfile` (web server, queue worker and scheduler in one container), `railway.json` and a step-by-step guide in Arabic: [`docs/DEPLOY-RAILWAY.md`](docs/DEPLOY-RAILWAY.md). The steps below are the equivalent for a classic server.

1. Provision PHP 8.3+ (FPM) behind Nginx/Apache with HTTPS, PostgreSQL 14+, and a process supervisor.
2. Environment: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, a fresh `APP_KEY`, database credentials, `SESSION_SECURE_COOKIE=true`, a real mailer, `TRUSTED_PROXIES` if behind a load balancer, and every `SENDIAN_*` value from section 17. Keep secrets in the platform's secret store, never in the repository. In production the app forces HTTPS URLs, sends HSTS and requires staff two-factor.
3. Build and release:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   php artisan migrate --force
   php artisan storage:link
   php artisan optimize            # config, routes, views, events
   php artisan sendian:create-admin owner@example.com   # first release only
   ```
4. Run `php artisan queue:work --tries=3 --max-time=3600` under the supervisor (restart it on each release with `php artisan queue:restart`) and add the scheduler cron line.
5. Point the web root at `public/`. Serve `storage/app/private` from nowhere.
6. Do **not** run `php artisan db:seed` (the demo seeder refuses to run in production) and leave `SENDIAN_DEMO=false`.

## 16. Monitoring and troubleshooting

`GET /health` returns JSON and HTTP 503 when the database or private storage is unreachable; it also reports whether the scheduler ran in the last 10 minutes and the pending / failed job counts. `GET /up` is the framework liveness probe.

Monitor: `/health` status; `checks.scheduler = stale`; growth of `pending_jobs` and any `failed_jobs`; error-level lines in `storage/logs/laravel.log`; database connections and disk space on the private disk; the staff dashboard counters *Orders needing attention* and *Finance items to resolve*.

| Symptom | Check |
| --- | --- |
| Emails are not sent | Is the queue worker running? `php artisan queue:failed`; mailer settings |
| Unpaid orders are not cancelled | Is the scheduler cron installed? `php artisan schedule:list`; run `php artisan sendian:expire-reservations` |
| Catalog images are broken | `php artisan storage:link`; `SENDIAN_CATALOG_URL` |
| Checkout says no payment method | Staff → Payment settings: enable a method; bank transfer needs complete bank details |
| A pharmacy cannot order | Account must be Active **and** its email verified |
| Staff cannot leave the security page | Two-factor is required: finish enrolment, or an administrator resets it under Team |
| "Too many sign-in attempts" | Five failed attempts per email + address lock sign-in for one minute |
| After changing `.env` | `php artisan optimize:clear` (or `php artisan optimize` in production) |

## 17. Production settings awaiting the owner

These need the company's decision or local, jurisdiction-specific input before going live. The development values are placeholders.

| Setting | Why it needs a decision |
| --- | --- |
| Country, timezone, currency code, decimals and symbol | Operating jurisdiction |
| Tax: whether it applies, the rate, the label, the tax registration number, whether delivery is taxed, and the legally required invoice wording / numbering format | Local tax rules — have an accountant confirm the invoice layout |
| Delivery charge and free-delivery threshold | Commercial policy |
| Reservation window for unpaid bank-transfer orders | Commercial policy |
| Low-stock threshold and expiry-warning days | Warehouse policy |
| Company bank details and payment instructions; which payment methods are offered | Entered in Staff → Payment settings |
| Company legal name on invoices | `SENDIAN_COMPANY_NAME` |
| Sender email address and mail provider | Deliverability |
| Upload size limits; document retention period for licences and receipts | Local data-protection and pharmacy regulations |
| Hosting region, backup schedule and retention | Data-residency requirements |
| Review of the Arabic interface text by a native-speaking pharmacist / operator | The Arabic translation was produced with AI assistance and should be proof-read before launch |
