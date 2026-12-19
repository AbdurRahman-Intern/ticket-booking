<?php

namespace App\Services;

use App\DTOs\FlightOffer;
use App\DTOs\FlightSearchRequest;
use App\Exceptions\ProviderRejectedException;
use App\Integrations\FlightProviders\ProviderRegistry;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Searches ONE provider per call. The browser calls all providers in parallel, so
 * fast results appear first and one broken supplier cannot break the page.
 */
class FlightSearchService
{
    /**
     * @param  ProviderRegistry  $providers  the list of supplier connectors
     * @param  FlightPricingService  $pricing  adds our service fee to each offer
     */
    public function __construct(private ProviderRegistry $providers, private FlightPricingService $pricing) {}

    /**
     * Search one supplier and return its priced offers (the first step of the booking flow).
     *
     * Never throws for supplier problems: errors come back as a message so the page keeps working.
     *
     * @param  string  $providerCode  which supplier to ask
     * @param  FlightSearchRequest  $request  route, dates and passenger counts
     * @param  int|null  $agencyId  agency searching (affects the fee rule used for pricing)
     * @return array{offers: list<array<string, mixed>>, error: ?string} offers with prices, or an error text
     */
    public function search(string $providerCode, FlightSearchRequest $request, ?int $agencyId): array
    {
        // Only suppliers that are switched on can be searched; unknown codes give null.
        $provider = $this->providers->active()[$providerCode] ?? null;

        // Unknown, disabled or search-incapable supplier: answer politely instead of failing.
        if (! $provider || ! $provider->supports('search')) {
            return ['offers' => [], 'error' => 'This provider is not available.'];
        }

        // Call the supplier. Any failure is caught so one broken supplier cannot break the page.
        try {
            $offers = $provider->search($request);
        } catch (ProviderRejectedException $exception) {
            // A readable explanation written by the adapter (never raw supplier data).
            return ['offers' => [], 'error' => $exception->getMessage()];
        } catch (Throwable $exception) {
            // Unexpected failure: log it for developers, show the user a generic message.
            report($exception);

            return ['offers' => [], 'error' => "{$provider->name()} did not respond. Other results are still shown."];
        }

        // Success: price each offer and remember it on the server for the later booking step.
        return [
            'error' => null,
            'offers' => array_map(function (FlightOffer $offer) use ($request, $agencyId) {
                // Save the offer in the cache so booking can find it by id.
                $this->remember($offer, $request);

                // Send the offer plus our server-calculated price to the browser.
                return [...$offer->toArray(), 'price' => $this->pricing->breakdown($offer, $agencyId)];
            }, $offers),
        ];
    }

    /**
     * Offers are kept on the SERVER, so a browser can never change a price.
     *
     * Stores the offer and the searched passenger counts until the fare expires.
     *
     * @param  FlightOffer  $offer  the offer to store
     * @param  FlightSearchRequest  $request  the search it came from (used for passenger counts)
     */
    public function remember(FlightOffer $offer, FlightSearchRequest $request): void
    {
        // Keep it only until the fare expires (at least 1 second so the cache accepts the value).
        $ttl = max(1, $offer->expiresAt - time());

        // Passenger counts are saved too, so BookingService can check the booking matches the search.
        Cache::put("offer:{$offer->id}", [
            'offer' => $offer->toArray(),
            'travellers' => ['adult' => $request->adults, 'child' => $request->children, 'infant' => $request->infants],
        ], $ttl);
    }

    /**
     * Get a saved offer back by its id.
     *
     * @param  string  $offerId  the id of the offer from search results
     * @return array{offer: FlightOffer, travellers: array<string, int>}|null null when missing or expired
     */
    public function find(string $offerId): ?array
    {
        // Look the offer up in the server cache.
        $cached = Cache::get("offer:{$offerId}");

        // Missing, or past its expiry time: treat as gone so a stale price is never sold.
        if (! $cached || $cached['offer']['expiresAt'] <= time()) {
            return null;
        }

        // Rebuild the offer object from the stored array.
        return ['offer' => FlightOffer::fromArray($cached['offer']), 'travellers' => $cached['travellers']];
    }
}
