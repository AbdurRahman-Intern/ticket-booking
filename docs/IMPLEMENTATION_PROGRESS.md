# ATAFlights: implementation progress

Phase 1 audit of the existing project against the "AtaFlight" specification.
Based on the file and route list of the repository plus what was built earlier. Nothing here has
been run with Laravel by the author (see "Verified" at the bottom).

Legend: DONE = code exists, PARTIAL = exists but incomplete, MISSING = not built, BLOCKED = needs something from you.

## Public website

| Item                                                    | Status  | Note                                                                                                  |
| ------------------------------------------------------- | ------- | ----------------------------------------------------------------------------------------------------- |
| Home, hero, search form, benefits, how it works, footer | DONE    | red premium design                                                                                    |
| Flight search + results, filters, sorting               | DONE    | one-way, round trip, multi-city, passengers, cabin                                                    |
| Airport autocomplete                                    | DONE    | reads the `airports` table; seed more airports for real use                                           |
| Privacy, Terms                                          | DONE    | editable in admin settings                                                                            |
| About, Partners, FAQ, Contact, Refund Policy pages      | PARTIAL | partners and contact form are sections on the home page; no separate About, FAQ or Refund Policy page |
| Flight Details page (public)                            | MISSING | booking page exists but only for signed-in agencies                                                   |
| Login required to book, no public registration          | DONE    |                                                                                                       |
| Testimonials                                            | MISSING | deliberately not fabricated                                                                           |

## Administration

| Item                                                         | Status  | Note                                                                          |
| ------------------------------------------------------------ | ------- | ----------------------------------------------------------------------------- |
| Dashboard with real figures, charts, API health              | DONE    |                                                                               |
| Agencies (create, edit, status, wallet adjust)               | DONE    | Pending/Active/Suspended/Inactive: check statuses                             |
| Agency documents, logo, license fields, WhatsApp             | MISSING |                                                                               |
| Deposits approve/reject, receipts                            | DONE    |                                                                               |
| Wallets, transactions, ledger, supplier accounts, accounting | DONE    |                                                                               |
| Roles and permissions (Spatie)                               | PARTIAL | roles listed; the owner cannot yet create roles or edit permissions in the UI |
| Users, audit logs, settings, inquiries                       | DONE    |                                                                               |
| Airlines, airports, API suppliers, fee rules                 | DONE    |                                                                               |
| API request logs page                                        | MISSING | logs are stored (redacted) but no page lists them                             |
| Invoices                                                     | MISSING | deposit receipts exist, booking invoices do not                               |
| Expenses                                                     | MISSING | profit and loss exists without recorded expenses                              |
| Commission rules by route and cabin                          | MISSING | rules exist per agency, airline, supplier, global                             |
| Exchange rates / multi-currency conversion                   | MISSING | no conversion by design; USD, AFN and AUD wallets only                        |

## Agency portal

| Item                                                                                                                                           | Status  | Note |
| ---------------------------------------------------------------------------------------------------------------------------------------------- | ------- | ---- |
| Dashboard, bookings, tickets, passengers, wallet, deposits, transactions, refund requests, reports, employees, profile, support, notifications | DONE    |      |
| Invoices page                                                                                                                                  | MISSING |      |

## Booking, tickets, refunds

| Item                                                                         | Status  | Note                                                                    |
| ---------------------------------------------------------------------------- | ------- | ----------------------------------------------------------------------- |
| Server-side pricing, revalidation, wallet reserve, one-time issue, reconcile | DONE    | not yet proven against Duffel                                           |
| Idempotency, no double deduction                                             | DONE    | covered by tests that have not been run                                 |
| Booking statuses                                                             | PARTIAL | fewer states than the spec list (no Draft, Expired, Partially Refunded) |
| Printable ticket, email ticket                                               | DONE    | demo tickets are labelled                                               |
| PDF ticket / PDF invoice                                                     | MISSING | print-to-PDF from the browser only                                      |
| Refund request, approve, settle, duplicate protection                        | DONE    |                                                                         |
| Cancellation quote shown before confirm (Duffel)                             | MISSING | cancellation is one step at present                                     |

## Integrations

| Item                                        | Status  | Note                                                               |
| ------------------------------------------- | ------- | ------------------------------------------------------------------ |
| Provider interface, registry, mock provider | DONE    |                                                                    |
| Duffel adapter                              | PARTIAL | written from docs, search works in sandbox; booking not yet tested |
| Test-mode banner, live-token guard          | MISSING |                                                                    |
| Passport details sent to Duffel             | MISSING |                                                                    |
| Kam Air, Ariana and other airlines          | BLOCKED | needs their API documentation and agreement                        |
| Partner API (clients, keys, scopes, docs)   | MISSING |                                                                    |
| Webhooks                                    | PARTIAL | receiver exists; Duffel events not mapped                          |

## Security

Fortify, email verification, 2FA, passkeys, rate limits, agency isolation, encrypted credentials,
audit log, redacted logs: DONE in code. Database backups, HTTPS config and monitoring (Phase 10): MISSING.

## Conflicts with earlier decisions

- The spec lists a blue colour palette; the project was redesigned in red at your request. Tell me which to keep.
- The spec says MySQL; tests and CI use SQLite. Both work with the code written so far.

## Suggested order

1. Finish proving Duffel (book a sandbox ticket as an AUD agency, failure routes, refund).
2. Test-mode banner + live-token guard + cancellation quote.
3. Missing public pages (About, FAQ, Refund Policy, Flight Details).
4. Invoices and expenses, then API request log page.
5. Role editor, agency documents.
6. Partner API, PDF export, deployment guide.

## Verified

Only `php -l`, TypeScript check, lint, build, 8 framework-free unit tests and a stub run of the
Duffel mapper. The Laravel feature tests exist but have not been run by the author.
