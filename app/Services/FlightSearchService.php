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
    public function __construct(private ProviderRegistry $providers, private FlightPricingService $pricing) {}

    /** @return array{offers: list<array<string, mixed>>, error: ?string} */
    public function search(string $providerCode, FlightSearchRequest $request, ?int $agencyId): array
    {
        $provider = $this->providers->active()[$providerCode] ?? null;

        if (! $provider || ! $provider->supports('search')) {
            return ['offers' => [], 'error' => 'This provider is not available.'];
        }

        try {
            $offers = $provider->search($request);
        } catch (ProviderRejectedException $exception) {
            // A readable explanation written by the adapter (never raw supplier data).
            return ['offers' => [], 'error' => $exception->getMessage()];
        } catch (Throwable $exception) {
            report($exception);

            return ['offers' => [], 'error' => "{$provider->name()} did not respond. Other results are still shown."];
        }

        return [
            'error' => null,
            'offers' => array_map(function (FlightOffer $offer) use ($request, $agencyId) {
                $this->remember($offer, $request);

                return [...$offer->toArray(), 'price' => $this->pricing->breakdown($offer, $agencyId)];
            }, $offers),
        ];
    }

    /** Offers are kept on the SERVER, so a browser can never change a price. */
    public function remember(FlightOffer $offer, FlightSearchRequest $request): void
    {
        $ttl = max(1, $offer->expiresAt - time());

        Cache::put("offer:{$offer->id}", [
            'offer' => $offer->toArray(),
            'travellers' => ['adult' => $request->adults, 'child' => $request->children, 'infant' => $request->infants],
        ], $ttl);
    }

    /** @return array{offer: FlightOffer, travellers: array<string, int>}|null null when expired */
    public function find(string $offerId): ?array
    {
        $cached = Cache::get("offer:{$offerId}");

        if (! $cached || $cached['offer']['expiresAt'] <= time()) {
            return null;
        }

        return ['offer' => FlightOffer::fromArray($cached['offer']), 'travellers' => $cached['travellers']];
    }
}
