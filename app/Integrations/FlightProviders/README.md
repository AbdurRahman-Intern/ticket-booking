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
