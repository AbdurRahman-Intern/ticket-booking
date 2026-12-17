# Adding a real flight provider

Do this only after you have a commercial agreement and the supplier's official
documentation. Nothing here invents endpoints.

1. Create `app/Integrations/FlightProviders/<Name>/<Name>Provider.php`
   extending `AbstractHttpProvider`.
2. Implement `authenticate()` using `$this->supplier->credentials` (encrypted at rest).
3. Convert every response into `FlightOffer` / `BookingResult`. Amounts are integer minor units.
4. List only the operations the supplier really supports in `capabilities()`.
5. Return `BookingResult::FAILED` only when the supplier clearly refused.
   Timeouts and 5xx errors are `UNCERTAIN`.
6. Register the class in `ProviderRegistry::DRIVERS`, then create the supplier in
   the admin panel with that driver name, sandbox credentials first.
7. Add tests using `Http::fake()` with the supplier's documented sample responses.

The frontend, booking flow and wallet need no changes.

---

# Duffel adapter

`Duffel/DuffelProvider.php` was written from Duffel's public documentation. **It has not been run
against Duffel.** Treat it as a first draft that must pass the sandbox checklist below.

## Connect it (sandbox first)

1. Create a free Duffel account and copy a **test** access token (`duffel_test_...`).
2. Admin → API Suppliers → open **Duffel** (seeded inactive, with no credentials).
3. Paste the token into **Client secret** (leave Client ID empty), keep Environment = sandbox,
   leave the base URL as `https://api.duffel.com`, and keep payment type = `balance`.
4. Click **Test connection**, then tick **Active** and save.

Never commit a token. A `duffel_test_` token makes every offer and ticket a DEMO, so a test
order can never look like a real airline ticket.

## How the platform flow maps to Duffel

| Platform step              | Duffel call                                                                  |
| -------------------------- | ---------------------------------------------------------------------------- |
| Search                     | `POST /air/offer_requests?return_offers=true`                                |
| Price check before booking | `GET /air/offers/{id}`                                                       |
| Reserve                    | nothing at Duffel. The money is held in our wallet; the offer id is stored   |
| Issue ticket               | `GET /air/offers/{id}` (price + passenger ids), then `POST /air/orders` once |
| Cancel / refund            | `POST /air/order_cancellations`, then `.../actions/confirm`                  |
| Reconcile                  | `GET /air/orders/{id}` (needs the saved `ord_` id)                           |

Safety rules built in: the order is never retried; 4xx refusals release the held money; timeouts,
5xx and rate limits become "needs reconciliation" and keep the money held; a changed price stops
the order before it is created; offers in another currency than the wallet are hidden (no FX).

## Sandbox checklist (do all of these before real money)

Duffel's test routes (one-way, adult, economy): `LHR→DXB` connecting, `DXB→AMS` one stop,
`BTS→MRU` no baggage, `LGW→LHR` offer no longer available, `LHR→STN` price change,
`PVD→RAI` no offers, `STN→LHR` search timeout, `LHR→LGW` order creation error,
`LGW→STN` insufficient balance, `LTN→SYD` refund as airline credit.

- [ ] Search returns offers; times, layovers and baggage look right.
- [ ] Book + issue a ticket with adult only; ticket number is saved.
- [ ] Book with a child and with an infant. **Unverified:** the passenger `type` values
      `child` and `infant_without_seat`.
- [ ] Each failure route above ends in the expected state and releases or holds the money.
- [ ] Cancel/refund works and the order id is saved on the booking.

## Known gaps

- Passport / identity documents are **not** sent (our country field is free text, Duffel needs ISO codes).
- Hold orders, seat/bag purchases, reissue / changes and webhooks are not built.
- No idempotency key or metadata is sent because they are not confirmed in the docs I read.
- The refund amount entered by the owner is still manual; the adapter only cancels at Duffel.
- Titles are mapped to `mr/mrs/ms/miss`; `Mstr` is sent as `mr`.
- Date of birth is taken from the stored date; keep the app timezone at UTC.
