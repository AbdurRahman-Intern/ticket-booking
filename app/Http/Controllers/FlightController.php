<?php

namespace App\Http\Controllers;

use App\DTOs\FlightSearchRequest;
use App\Enums\Permission;
use App\Http\Requests\SearchFlightsRequest;
use App\Integrations\FlightProviders\ProviderRegistry;
use App\Models\Airport;
use App\Services\FlightPricingService;
use App\Services\FlightSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class FlightController extends Controller
{
    /**
     * The search page. Without query parameters it only shows the search form.
     *
     * RULE: a visitor who is not signed in may type a search on the public website,
     * but is never shown flights or prices. They are sent to the login page instead,
     * and after signing in they land back on this same search (Laravel remembers the URL).
     */
    public function index(Request $request, ProviderRegistry $providers): Response|RedirectResponse
    {
        // A search was submitted (the form always sends trip_type) by someone who is not signed in.
        if ($request->user() === null && $request->has('trip_type')) {
            // guest() stores the wanted URL in the session as the "intended" page,
            // then redirects to the login page with a short explanation.
            return redirect()->guest(route('login'))
                ->with('status', 'Please sign in with your agency account to see flights and prices.');
        }

        // Signed-in users still need the permission to search.
        $this->authorizeSearch($request);

        $criteria = $request->has('trip_type') ? app(SearchFlightsRequest::class)->validated() : null;
        $codes = collect($criteria['legs'] ?? [])->flatMap(fn ($l) => [$l['origin'], $l['destination']])
            ->merge([$criteria['origin'] ?? null, $criteria['destination'] ?? null])->filter()->unique();

        return Inertia::render('flights/results', [
            'criteria' => $criteria,
            'airports' => Airport::whereIn('iata_code', $codes)->get(['iata_code', 'name', 'city', 'country'])->keyBy('iata_code'),
            'providers' => collect($providers->active())->map(fn ($p) => ['code' => $p->code(), 'name' => $p->name()])->values(),
            'canBook' => $request->user()?->agency_id !== null && $request->user()->can(Permission::CreateBookings->value),
        ]);
    }

    /**
     * JSON results of ONE provider; the page requests all providers in parallel.
     *
     * This is the endpoint that actually returns fares, so the "no flights for guests"
     * rule is enforced HERE on the server too. Hiding the page alone would not be enough,
     * because anyone could call this URL directly.
     */
    public function offers(SearchFlightsRequest $request, FlightSearchService $search): JsonResponse
    {
        // 401 = "not signed in". The browser never receives a single fare or price.
        abort_if($request->user() === null, 401, 'Sign in to see flights.');

        $this->authorizeSearch($request);
        $user = $request->user();
        $currency = $user?->agency?->wallet?->currency ?? 'USD';

        return response()->json($search->search(
            (string) $request->query('provider'),
            FlightSearchRequest::fromArray($request->validated(), $currency),
            $user?->agency_id,
        ));
    }

    /** Passenger details and review step for a selected offer. */
    public function book(Request $request, string $offer, FlightSearchService $search, FlightPricingService $pricing, ProviderRegistry $providers): Response|RedirectResponse
    {
        $cached = $search->find($offer);

        if (! $cached) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'This fare has expired. Please search again.']);

            return to_route('flights.index');
        }

        $user = $request->user();
        $provider = $providers->for($cached['offer']->supplier);
        $wallet = $user->agency->wallet;

        return Inertia::render('bookings/create', [
            'offer' => $cached['offer']->toArray(),
            'price' => $pricing->breakdown($cached['offer'], $user->agency_id),
            'travellers' => $cached['travellers'],
            'fareRules' => $provider->supports('fare_rules') ? $provider->fareRules($cached['offer']) : $cached['offer']->fareConditions,
            'wallet' => ['available' => $wallet->available_minor, 'currency' => $wallet->currency],
            'canIssue' => $user->can(Permission::IssueTickets->value),
            // Sent back with the form so a double submit creates only one booking.
            'idempotencyKey' => (string) Str::uuid(),
            'contact' => ['email' => $user->agency->email, 'phone' => $user->agency->phone],
        ]);
    }

    /**
     * Who may use the search page. Only signed-in users with the "search flights"
     * permission. Guests may only see the empty search form (no results, no prices).
     */
    private function authorizeSearch(Request $request): void
    {
        $user = $request->user();

        // A guest viewing the empty form is allowed; results are blocked elsewhere.
        if ($user === null) {
            return;
        }

        // Signed-in users must hold the permission; Laravel answers 403 otherwise.
        abort_unless($user->can(Permission::SearchFlights->value), 403);
    }
}
