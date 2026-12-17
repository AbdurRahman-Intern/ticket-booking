# ATAFlights

B2B flight booking platform for Afghan Travel Agency and its partner agencies.
Laravel 13, React + TypeScript, Inertia 3, Tailwind 4, Fortify, Spatie Permission.

## Status: read this first

This code was written in an environment where Composer packages could not be downloaded,
so **Laravel has never run**.

| Checked                                                         | Not checked                                 |
| --------------------------------------------------------------- | ------------------------------------------- |
| TypeScript type check, lint and production build                | Installing Composer packages                |
| Main screens in a browser, desktop and mobile, with sample data | Migrations and seeders                      |
| PHP syntax of all files                                         | Feature tests, routes, login, 2FA, passkeys |
| 8 unit tests (money, fees, mock provider)                       | Any real request between React and Laravel  |

Expect to fix some errors on the first run. Do not use it with real money or real
passengers until all tests pass and the booking and wallet flows have been reviewed.

All flights are **demonstration data**. No airline is connected and no real ticket is issued.

## 1. Install

You need PHP 8.3+, Composer, Node 22+ and MySQL.

```bash
composer install --no-dev
npm install
php artisan migrate             # Create an empty database and migrations
cp .env.example .env            # then set DB_PASSWORD and DEMO_PASSWORD in .env
php artisan generate:key
php artisan db:seed             # reference data and demo accounts
```

Run it in two terminals:

```bash
php artisan serve               # the Laravel application, http://localhost:8000
npm run dev                     # rebuilds the React screens while you edit
```

### Demo accounts (never created when `APP_ENV=production`)

| Email            | Role                                             |
| ---------------- | ------------------------------------------------ |
| owner@aet.test   | Platform owner (Super Admin)                     |
| admin@kabul.test | Agency administrator                             |
| staff@kabul.test | Agency employee with limited permissions         |
| admin@herat.test | Second agency, to check that data stays separate |

The password is `DEMO_PASSWORD` from `.env`. If it is empty, the seeder prints a random one.

To try problem cases, use the passenger surname `REJECT` (supplier refuses) or
`UNCERTAIN` (ticketing times out and needs reconciliation).

## 2. Test

```bash
composer test                   # all PHP tests (SQLite in memory)
npm run check                   # lint and formatting
npm run types:check             # TypeScript
php artisan route:list          # compare passkey URLs with resources/js/auth-routes/
```

## 3. How the project is organised

```
app/Http/Controllers   receive a request, check input, call a service, return a page
app/Services           business rules (wallet, booking, ticketing, refunds, reports)
app/Integrations       one adapter per flight supplier; only the mock exists
app/Models             database tables
database/migrations    table definitions
routes/web.php         every address and who may use it
resources/js/pages     one React file per screen
resources/js/components/aet   reusable parts (tables, forms, flight cards, charts)
resources/css/app.css  brand colours for light and dark mode
```

Many admin screens share `pages/shared/list.tsx`, `detail.tsx` and `reports.tsx`.
The controller describes columns, filters and buttons, so a new list needs no React.

### How a booking flows

1. `FlightSearchService` asks each active provider and caches the offers on the server.
2. `BookingService` takes the price from that cache, never from the browser, and holds
   the money in the wallet.
3. The provider reserves the seat. `TicketingService` issues the ticket and takes the money.
4. A clear failure releases the money. An unclear answer keeps it held for the owner to
   reconcile; the request is never repeated automatically.

### Main database relationships

- An **agency** has users, one wallet, passengers, bookings and deposit requests.
- A **booking** has booking passengers; each may have one ticket. It can have refunds.
- Every money movement is a **financial transaction** with balanced **ledger entries**.

## 4. Security and money rules

- Amounts are integers in minor units (cents), never floating point.
- Wallet changes lock the row, run in a database transaction and use a unique key,
  so the same charge cannot happen twice.
- Agency users are limited to their own rows by `BelongsToAgency`. When you add a
  model that belongs to an agency, add this trait, and add a test for it.
- Permissions are checked on the server. Hidden menu items are only convenience.
- Public registration is disabled. Accounts are created by the owner or agency administrator.
- Passport numbers and supplier credentials are encrypted with `APP_KEY`.

## 5. Going to production

1. Set `APP_ENV=production`, `APP_DEBUG=false`, an `https` `APP_URL`, real mail settings
   and `SESSION_ENCRYPT=true`.
2. `composer install --no-dev --optimize-autoloader && npm ci && npm run build`
3. `php artisan migrate --force && php artisan db:seed --force` (reference data only)
4. `php artisan aet:create-admin`, then turn on two-factor authentication for that account.
5. `php artisan storage:link && php artisan optimize`
6. Add the scheduler to cron: `* * * * * cd /path && php artisan schedule:run`
7. With `QUEUE_CONNECTION=redis` or `database`, keep `php artisan queue:work` running
   (use Supervisor).
8. **The seeder also adds the demo supplier. Deactivate it before taking real bookings.**
9. Replace the draft privacy policy and terms with text reviewed by a lawyer.

### Backups

Back up the database daily (`pg_dump`), plus `storage/app` (payment receipts and logos).
Keep a copy of `APP_KEY` somewhere safe and separate: without it, encrypted data is lost.
Practise a restore before you need it.

### Continuous integration

`.github/workflows/tests.yml` runs setup, frontend checks and tests on GitHub.
Pushing the project there is an easy way to get the first full test run.

## 6. Adding a real airline or supplier

See `app/Integrations/FlightProviders/README.md`.

## 7. Not built yet

- Real flight suppliers (needs commercial agreements and their documentation)
- Ticket reissue and booking changes
- Horizon and Reverb (live updates)
- Server-generated PDF and native Excel files (use browser "Save as PDF" and CSV export)
- Editing roles on screen (the roles page is read-only)
- Exchange rates (AFN wallets see demo fares in AFN); owner dashboard totals are USD only
- Operating expenses in the profit and loss report
- Dari and Pashto (English only, as requested)

## Duffel (real airline fares)

A Duffel adapter is included and **untested against Duffel**. It is installed but inactive, with no credentials. See `app/Integrations/FlightProviders/README.md` for how to connect a Duffel test token and the sandbox checklist.
