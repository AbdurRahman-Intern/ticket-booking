<?php

namespace App\Integrations\FlightProviders\Duffel;

use App\DTOs\BookingRequest;
use App\DTOs\BookingResult;
use App\DTOs\FlightOffer;
use App\DTOs\FlightSearchRequest;
use App\Exceptions\ProviderRejectedException;
use App\Integrations\FlightProviders\AbstractHttpProvider;
use App\Models\Supplier;
use App\Support\Money;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Duffel (https://duffel.com) adapter, written from Duffel's public documentation.
 *
 * It has NOT been run against Duffel yet. Test it with a Duffel TEST token
 * ("duffel_test_...") before anything else. See README.md in this folder's parent.
 *
 * How the platform's flow maps onto Duffel:
 *  - search        -> POST /air/offer_requests (offers returned immediately)
 *  - revalidate    -> GET  /air/offers/{id}
 *  - reserve       -> nothing is created at Duffel. The agency's money is held in OUR wallet;
 *                     the offer id is kept as the supplier reference.
 *  - issue ticket  -> POST /air/orders (this is the moment Duffel is paid)
 *  - cancel/refund -> POST /air/order_cancellations, then .../actions/confirm
 *
 * The access token is stored in the supplier's "Client secret" credential. It is never logged,
 * returned by an API or sent to the browser.
 *
 * How it fits in the platform: ProviderRegistry creates this class for suppliers whose driver is
 * "duffel". Booking code only sees FlightProviderInterface, so Duffel behaves like any supplier.
 *
 * Plain-English Duffel words used in this file:
 *  - Offer request: our "search" sent to Duffel (from/to, dates, passengers).
 *  - Offer: one priced flight option Duffel returns. It has an id (off_...) and an expiry time,
 *    after which the price is no longer guaranteed.
 *  - Order: the real booking at Duffel (id starting "ord_"). Creating an order spends money.
 *  - Passenger ids: with each offer Duffel creates one "slot" per traveller, each with its own
 *    id (pas_...). When ordering, our passenger details must be sent against those ids, and
 *    tickets come back linked to the same ids.
 *  - Cancellation quote / confirm: cancelling takes two steps. First we ask Duffel to create a
 *    cancellation (it answers with a quote: the refund it would give). Nothing is final until
 *    we call "confirm".
 *
 * Money: Duffel sends amounts as text such as "123.45". Money::parse() turns them into whole
 * integers in minor units (cents), so no floating point numbers are ever used.
 */
class DuffelProvider extends AbstractHttpProvider
{
    /** Used when the supplier record has no base URL of its own. */
    private const DEFAULT_URL = 'https://api.duffel.com';

    /** Duffel's own limit is 60 results per page of offers we show; keep the list light. */
    private const MAX_OFFERS = 80;

    /** Maps our passenger titles to the lowercase titles Duffel accepts. "Mstr" (a boy) becomes "mr". */
    private const TITLES = ['Mr' => 'mr', 'Mstr' => 'mr', 'Mrs' => 'mrs', 'Ms' => 'ms', 'Miss' => 'miss'];

    /**
     * Create the adapter for one supplier record.
     *
     * @param  Supplier  $supplier  the supplier row (credentials, base URL)
     */
    public function __construct(Supplier $supplier)
    {
        parent::__construct($supplier);

        // In memory only: an empty base URL means "the real Duffel API".
        // (Nothing is saved to the database here, the record is only changed for this request.)
        if (! $this->supplier->base_url) {
            $this->supplier->base_url = self::DEFAULT_URL;
        }
    }

    /**
     * The operations Duffel supports. Callers check these with supports() before using an operation.
     *
     * @return list<string>
     */
    public function capabilities(): array
    {
        return ['search', 'revalidate', 'fare_rules', 'reserve', 'ticket', 'cancel', 'refund', 'status'];
    }

    /**
     * Add the Duffel access token to every request.
     *
     * @param  PendingRequest  $request  the HTTP request being prepared
     * @return PendingRequest the request with the token and API version header
     *
     * @throws RuntimeException when no token has been saved for this supplier
     */
    protected function authenticate(PendingRequest $request): PendingRequest
    {
        // The token is read from the supplier credentials (see token()). It is never logged.
        $token = $this->token();

        // Refuse to call Duffel at all without a token, rather than sending a request that will fail.
        if ($token === '') {
            throw new RuntimeException('The Duffel access token is not configured.');
        }

        // "Bearer" token login, plus the header that tells Duffel which version of its API we speak.
        return $request->withToken($token)->withHeaders(['Duffel-Version' => 'v2']);
    }

    // ------------------------------------------------------------------ search

    /**
     * Ask Duffel for flights (an "offer request") and convert the results to our FlightOffer objects.
     *
     * @param  FlightSearchRequest  $request  the validated search
     * @return list<FlightOffer> the cheapest usable offers, cheapest first
     *
     * @throws RuntimeException when Duffel answers with an error
     * @throws ProviderRejectedException when Duffel found fares but none can be shown to the agency
     */
    public function search(FlightSearchRequest $request): array
    {
        // Duffel wants one entry per traveller, not a count. array_fill repeats the entry N times.
        // Infants are searched as "infant_without_seat" (they sit on an adult's lap).
        $passengers = [
            ...array_fill(0, $request->adults, ['type' => 'adult']),
            ...array_fill(0, $request->children, ['type' => 'child']),
            ...array_fill(0, $request->infants, ['type' => 'infant_without_seat']),
        ];

        // Build the offer request body: each leg becomes a "slice" (one direction of travel).
        $body = ['data' => [
            'slices' => array_map(fn (array $leg) => [
                'origin' => $leg['origin'],
                'destination' => $leg['destination'],
                'departure_date' => $leg['date'],
            ], $request->legs),
            'passengers' => $passengers,
            'cabin_class' => $request->cabin,
            'max_connections' => 2,
        ]];

        // return_offers=true makes Duffel send the offers straight back in this response.
        // supplier_timeout=15000 tells Duffel to wait at most 15 seconds for the airlines.
        // A search only reads data, so it is safe to retry (safeToRetry: true).
        $response = $this->send('search', 'POST', '/air/offer_requests?return_offers=true&supplier_timeout=15000', $body, safeToRetry: true);

        // Any non-2xx answer is an error. describe() gives only a short safe text (no request data).
        if (! $response->successful()) {
            throw new RuntimeException('Duffel search failed: '.$this->describe($response));
        }

        // Counters used below to explain an empty result to the user.
        $offers = [];
        $received = 0;
        $unreadable = 0;
        $otherCurrencies = [];

        // Look at every raw offer Duffel returned. "data.offers" may be missing, so default to [].
        foreach ((array) $response->json('data.offers', []) as $raw) {
            $received++;

            // Convert Duffel's format into our FlightOffer.
            try {
                $offer = $this->mapOffer((array) $raw, $request->passengerCount(), $request->cabin);
            } catch (Throwable) {
                $unreadable++; // One odd offer must not break the whole search.

                continue;
            }

            // mapOffer() returns null for offers it considers invalid (for example tax bigger than total).
            // We never convert currencies: only show fares we can charge as they are.
            if ($offer === null) {
                $unreadable++;
            } elseif ($offer->currency !== $request->currency) {
                $otherCurrencies[$offer->currency] = true;
            } else {
                $offers[] = $offer;
            }
        }
// Duffel answered with offers but we could show none: say WHY instead of "no flights".

        // Duffel answered with offers but we could show none: say WHY instead of "no flights".
        if ($offers === [] && $received > 0) {
            // Either the offers were in another currency than the wallet, or they could not be read.
            $why = $otherCurrencies !== []
                ? 'Duffel prices these fares in '.implode(', ', array_keys($otherCurrencies))." but the wallet currency is {$request->currency}. Currency conversion is not supported."
                : "{$unreadable} offers could not be read.";

            // Write a log line for developers (counts and currencies only, no passenger data).
            Log::warning('Duffel search returned no usable offers', ['received' => $received, 'unreadable' => $unreadable, 'currencies' => array_keys($otherCurrencies)]);

            throw new ProviderRejectedException("Duffel found {$received} fares, but none can be shown. {$why}");
        }

        // Sort by what we pay the supplier, cheapest first.
        usort($offers, fn (FlightOffer $a, FlightOffer $b) => $a->supplierTotal() <=> $b->supplierTotal());

        // Keep only the first MAX_OFFERS results so the page stays light.
        return array_slice($offers, 0, self::MAX_OFFERS);
    }

    /**
     * Check that an offer still exists and get its latest price (offers expire and prices change).
     *
     * @param  FlightOffer  $offer  the offer the customer picked
     * @return FlightOffer|null the fresh offer, or null when it is gone or changed currency
     *
     * @throws RuntimeException when Duffel answers with an unexpected error
     */
    public function revalidate(FlightOffer $offer): ?FlightOffer
    {
        // GET one offer by id. rawurlencode keeps odd characters from breaking the URL. Read-only, so retry is safe.
        $response = $this->send('revalidate', 'GET', '/air/offers/'.rawurlencode($offer->id), safeToRetry: true);

        // "Not found" or a Duffel "expired / no longer available" error means the fare is gone: return null
        // (a normal, expected result) rather than throwing.
        if ($response->status() === 404 || $this->errorCode($response) === 'offer_no_longer_available' || $this->errorCode($response) === 'offer_expired') {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException('Duffel offer check failed: '.$this->describe($response));
        }

        // Convert the fresh Duffel data again so we get the current price and expiry time.
        $fresh = $this->mapOffer((array) $response->json('data'), $offer->passengers, $offer->cabin);

        // Keep our own copy of the display data, take Duffel's current price and expiry.
        // If the currency changed we treat the offer as gone, because we never convert currencies.
        return $fresh !== null && $fresh->currency === $offer->currency ? $fresh : null;
    }

    /**
     * Fare rules are already stored inside the offer as text (see conditionsText()), so no call is needed.
     *
     * @param  FlightOffer  $offer  the offer
     * @return string the refund/change conditions text
     */
    public function fareRules(FlightOffer $offer): string
    {
        return $offer->fareConditions;
    }

    // --------------------------------------------------------------- reservation

    /**
     * "Reserve" step. Duffel has no separate hold, so nothing is created there.
     *
     * @param  BookingRequest  $request  the booking details
     * @return BookingResult status RESERVED, with the offer id saved as the supplier reference
     */
    public function createReservation(BookingRequest $request): BookingResult
    {
        // Nothing is booked at Duffel yet: the order is created at ticketing time.
        // The offer is re-checked by BookingService::book() just before this call.
        return new BookingResult(BookingResult::RESERVED, pnr: null, supplierReference: $request->offer->id);
    }

    /**
     * Buy the ticket: this creates a Duffel ORDER and spends money. It is called only once per booking.
     *
     * Steps: (1) re-read the offer to get the current price and passenger ids, (2) check the
     * price did not change, (3) build the order, (4) send it exactly once.
     *
     * @param  BookingRequest  $request  the booking details
     * @param  string  $pnr  airline booking code (not used by Duffel, which has its own order id)
     * @return BookingResult TICKETED, FAILED (definitely not booked) or UNCERTAIN (may be booked)
     */
    public function issueTicket(BookingRequest $request, string $pnr): BookingResult
    {
        // 1. Read the offer again: current price and the passenger ids Duffel expects.
        // A read-only call, so it may be retried.
        $offerResponse = $this->send('offer', 'GET', '/air/offers/'.rawurlencode($request->offer->id), safeToRetry: true);

        if (! $offerResponse->successful()) {
            // Nothing was ordered yet, so this is a definite failure and money can be released.
            return BookingResult::failed($this->friendly($offerResponse, 'The airline fare is no longer available.'));
        }

        $offer = (array) $offerResponse->json('data');
        // Duffel's total is text such as "250.00" with a currency code.
        $currency = (string) ($offer['total_currency'] ?? '');

        try {
            // Money::parse turns the text into integer minor units (no floats).
            $total = Money::parse((string) ($offer['total_amount'] ?? ''));
        } catch (Throwable) {
            return BookingResult::failed('The supplier returned an unreadable price.');
        }

        // Price safety check: if the currency or total differs from what the agency was shown,
        // stop. We never buy at a price the customer did not agree to.
        if ($currency !== $request->offer->currency || $total !== $request->offer->supplierTotal()) {
            return BookingResult::failed('The airline changed the price. Please search again.');
        }

        // 2. Build the order. Any problem here is found BEFORE contacting the airline.
        try {
            $passengers = $this->orderPassengers($request, (array) ($offer['passengers'] ?? []));
        } catch (RuntimeException $exception) {
            return BookingResult::failed($exception->getMessage());
        }

        // The order: buy the selected offer and pay exactly the total we just read, using the configured
        // Duffel payment type (see paymentType()). Passengers are attached by Duffel passenger id.
        $body = ['data' => [
            'selected_offers' => [$request->offer->id],
            'payments' => [[
                'type' => $this->paymentType(),
                'currency' => $currency,
                'amount' => (string) $offer['total_amount'],
            ]],
            'passengers' => $passengers,
        ]];

        // 3. Create the order ONCE. Never retried: if the answer is lost, an admin reconciles.
        // (Retrying could buy the ticket twice and charge Duffel twice.)
        $response = $this->send('issue_ticket', 'POST', '/air/orders', $body, safeToRetry: false);

        // Any error: decide if it is a definite failure or "we do not know" (see orderFailure()).
        if (! $response->successful()) {
            return $this->orderFailure($response);
        }

        // Success: read the order and extract the ticket numbers.
        return $this->orderResult((array) $response->json('data'), $request);
    }

    /**
     * Ask Duffel what really happened to an order. Used for reconciliation after an unclear answer.
     *
     * @param  BookingRequest  $request  the booking details (used to match tickets to passengers)
     * @param  string|null  $pnr  airline booking code (not used here)
     * @param  string|null  $supplierReference  the saved Duffel order id ("ord_...")
     * @return BookingResult the current state of the order
     */
    public function bookingStatus(BookingRequest $request, ?string $pnr, ?string $supplierReference = null): BookingResult
    {
        // Without an order id we cannot look anything up, so we honestly say "uncertain".
        if (! $this->isOrderId($supplierReference)) {
            return BookingResult::uncertain('No Duffel order id is saved for this booking. Look it up in the Duffel dashboard.');
        }

        // Read-only, so retries are safe.
        $response = $this->send('status', 'GET', '/air/orders/'.rawurlencode((string) $supplierReference), safeToRetry: true);

        // 404 = Duffel has no such order, so it was definitely never created.
        if ($response->status() === 404) {
            return BookingResult::failed('Duffel has no such order.');
        }

        // Any other error: we still do not know the state.
        if (! $response->successful()) {
            return BookingResult::uncertain('Duffel did not answer the status request.');
        }

        return $this->orderResult((array) $response->json('data'), $request);
    }

    // ------------------------------------------------------- cancellation / refund

    /**
     * Cancel a booking that has not been refunded yet.
     *
     * @param  string  $pnr  airline booking code
     * @param  string|null  $supplierReference  saved Duffel order id, or the offer id for plain reservations
     */
    public function cancelReservation(string $pnr, ?string $supplierReference = null): BookingResult
    {
        // No order exists for a plain reservation, so there is nothing to cancel at Duffel.
        if (! $this->isOrderId($supplierReference)) {
            return new BookingResult(BookingResult::CANCELLED, $pnr !== '' ? $pnr : null, $supplierReference);
        }

        return $this->cancelOrder((string) $supplierReference, $pnr);
    }

    /**
     * Cancel a ticketed booking at Duffel to get a refund.
     *
     * @param  string  $pnr  airline booking code
     * @param  string|null  $supplierReference  saved Duffel order id (required)
     */
    public function requestRefund(string $pnr, ?string $supplierReference = null): BookingResult
    {
        // Only real orders ("ord_...") can be refunded.
        if (! $this->isOrderId($supplierReference)) {
            return BookingResult::failed('This booking has no Duffel order, so Duffel cannot refund it.');
        }

        return $this->cancelOrder((string) $supplierReference, $pnr);
    }

    /**
     * Check that the saved token works, using a tiny harmless call (list 1 airline).
     *
     * @throws RuntimeException when Duffel does not accept the request
     */
    public function testConnection(): void
    {
        $response = $this->send('test_connection', 'GET', '/air/airlines?limit=1', safeToRetry: true);

        if (! $response->successful()) {
            throw new RuntimeException('Duffel connection failed: '.$this->describe($response));
        }
    }

    // -------------------------------------------------------------------- helpers

    /**
     * Creates AND confirms a cancellation. The owner still enters refund amounts manually.
     *
     * @param  string  $orderId  Duffel order id ("ord_...")
     * @param  string  $pnr  airline booking code, copied into the result when present
     * @return BookingResult CANCELLED, FAILED or UNCERTAIN
     */
    private function cancelOrder(string $orderId, string $pnr): BookingResult
    {
        // Step 1: ask Duffel for a cancellation. Duffel answers with a QUOTE (the refund it would give).
        // Not retried (default safeToRetry is false): it changes data at Duffel.
        $create = $this->send('cancel_quote', 'POST', '/air/order_cancellations', ['data' => ['order_id' => $orderId]]);

        // A 4xx answer means Duffel refused (definite). Anything else (timeout, 5xx) means we do not know.
        if (! $create->successful()) {
            return $this->isDefinite($create)
                ? BookingResult::failed($this->friendly($create, 'Duffel refused the cancellation.'))
                : BookingResult::uncertain('Duffel did not answer the cancellation request.');
        }

        // Read the quote: its id (needed to confirm), refund amount, currency and where the refund goes.
        $id = (string) $create->json('data.id', '');
        $amount = $create->json('data.refund_amount');
        $currency = (string) $create->json('data.refund_currency', '');
        $to = (string) $create->json('data.refund_to', 'unknown');

        // Without a cancellation id we cannot confirm it, so we do not know the state.
        if ($id === '') {
            return BookingResult::uncertain('Duffel returned an unreadable cancellation.');
        }

        // Step 2: confirm the quote. Only now is the order really cancelled at Duffel.
        $confirm = $this->send('cancel_confirm', 'POST', '/air/order_cancellations/'.rawurlencode($id).'/actions/confirm');

        // Created but not confirmed: the order is NOT cancelled yet, so a human must check.
        if (! $confirm->successful()) {
            return BookingResult::uncertain('The cancellation was created at Duffel but not confirmed. Check it in the Duffel dashboard.');
        }

        // The quoted refund is only a note for the owner. Real refund amounts are typed in manually.
        $note = 'Duffel cancelled the order. Quoted refund: '.($amount === null ? 'none' : "{$currency} {$amount}")." to {$to}. Enter the real amounts below.";

        return new BookingResult(BookingResult::CANCELLED, $pnr !== '' ? $pnr : null, $orderId, message: $note);
    }

    /**
     * Turn a failed "create order" response into a result.
     *
     * @param  Response  $response  Duffel's error response
     */
    private function orderFailure(Response $response): BookingResult
    {
        if (! $this->isDefinite($response)) {
            // Timeout / airline error / rate limit: the order MAY exist. Do not retry.
            return BookingResult::uncertain('The airline did not give a clear answer. Check the Duffel dashboard before trying again.');
        }

        return BookingResult::failed($this->friendly($response, 'The airline refused the booking.'));
    }

    /**
     * Read an order and turn it into a result. Tickets are matched to OUR passengers; if they
     * cannot be matched exactly we say "uncertain" but keep the order id so money is never lost.
     *
     * @param  array<string, mixed>  $order  the "data" part of Duffel's response
     * @param  BookingRequest  $request  our booking, used to match passengers
     * @return BookingResult TICKETED with ticket numbers, or UNCERTAIN
    /**
     * Read an order and turn it into a result. Tickets are matched to OUR passengers; if they
     * cannot be matched exactly we say "uncertain" but keep the order id so money is never lost.
     *
     * @param  array<string, mixed>  $order  the "data" part of Duffel's response
     * @param  BookingRequest  $request  our booking, used to match passengers
     * @return BookingResult TICKETED with ticket numbers, or UNCERTAIN
     */
    private function orderResult(array $order, BookingRequest $request): BookingResult
    {
        $orderId = (string) ($order['id'] ?? '');

        // An order without an id is unusable.
        if ($orderId === '') {
            return BookingResult::uncertain('Duffel returned an unreadable order.');
        }

        // booking_reference is the airline's booking code (PNR).
        $reference = isset($order['booking_reference']) ? (string) $order['booking_reference'] : null;
        $tickets = $this->ticketNumbers($order, $request->passengers);

        // Every passenger must have exactly one ticket number, otherwise we cannot say "ticketed".
        // (Airlines sometimes issue tickets a few minutes after the order is created.)
        if (count($tickets) !== count($request->passengers)) {
            return new BookingResult(BookingResult::UNCERTAIN, $reference, $orderId, message: 'Duffel created the order, but the ticket numbers are not available yet. Check again later.');
        }

        return new BookingResult(BookingResult::TICKETED, $reference, $orderId, $tickets);
    }

    /**
     * Match the e-ticket numbers in a Duffel order to our passengers.
     *
     * Duffel lists passengers (with ids) and documents (tickets, each pointing to passenger ids).
     * We find each of our passengers by name, take their Duffel id, then find the ticket for that id.
     *
     * @param  array<string, mixed>  $order  Duffel order data
     * @param  list<array<string, mixed>>  $ours  our passengers in booking order
     * @return list<string>  one ticket number per passenger, or [] if they cannot be matched
     */
    private function ticketNumbers(array $order, array $ours): array
    {
        // Keep only real electronic tickets that have a ticket number.
        $documents = array_values(array_filter((array) ($order['documents'] ?? []), fn ($d) => ($d['type'] ?? null) === 'electronic_ticket' && ! empty($d['unique_identifier'])));
        $people = array_values((array) ($order['passengers'] ?? []));

        // Fewer tickets than travellers: not ready yet.
        if ($documents === [] || count($documents) < count($ours)) {
            return [];
        }

        // $used remembers which Duffel passenger was already taken, so two people with the same name
        // are not matched to the same slot.
        $mapped = [];
        $used = [];

        foreach ($ours as $passenger) {
            $found = null;

            // Find the Duffel passenger with the same first and last name (ignoring case and spaces).
            foreach ($people as $i => $person) {
                if (isset($used[$i])) {
                    continue;
                }

                if ($this->same((string) ($person['given_name'] ?? ''), (string) $passenger['first_name']) && $this->same((string) ($person['family_name'] ?? ''), (string) $passenger['last_name'])) {
                    $found = $i;
                    break;
                }
            }

            // Name not found: matching failed, so give up on this strategy.
            if ($found === null) {
                $mapped = [];
                break;
            }

            $used[$found] = true;
            $id = $people[$found]['id'] ?? null;

            // Find the ticket that belongs to this passenger id.
            foreach ($documents as $document) {
                if (in_array($id, (array) ($document['passenger_ids'] ?? []), true)) {
                    $mapped[] = (string) $document['unique_identifier'];
                    continue 2;
                }
            }

            // No ticket for this passenger: matching failed.
            $mapped = [];
            break;
        }

        // Success only if every passenger got a ticket and no ticket number was used twice.
        if (count($mapped) === count($ours) && count(array_unique($mapped)) === count($mapped)) {
            return $mapped;
        }

        // Last resort: documents without passenger ids, exactly one per passenger, same order.
        $withoutIds = array_filter($documents, fn ($d) => empty($d['passenger_ids']));

        if (count($documents) === count($ours) && count($withoutIds) === count($documents)) {
            return array_map(fn ($d) => (string) $d['unique_identifier'], $documents);
        }

        return [];
    }

    /**
     * Match our passengers to the passenger ids Duffel created for this offer.
     *
     * Duffel gave one id per traveller slot when we read the offer. We hand those ids out in
     * order, by type (adult, child, infant), and add the personal details Duffel requires.
     *
     * @param  BookingRequest  $request  our booking with passengers and contact details
     * @param  list<array<string, mixed>>  $duffelPassengers  the passenger slots from the Duffel offer
     * @return list<array<string, mixed>> passengers in the shape Duffel expects for an order
     *
     * @throws RuntimeException with a message that may be shown to the agency when data is missing
     */
    private function orderPassengers(BookingRequest $request, array $duffelPassengers): array
    {
        // Sort Duffel's passenger ids into lists by type, so each of our passengers can take one of the right type.
        $slots = ['adult' => [], 'child' => [], 'infant' => []];

        foreach ($duffelPassengers as $slot) {
            $type = match ($slot['type'] ?? 'adult') {
                'child' => 'child',
                'infant_without_seat', 'infant' => 'infant',
                default => 'adult',
            };
            $slots[$type][] = (string) $slot['id'];
        }

        // Phone: remove spaces, dashes and brackets, then require international format (+ country code, 7-15 digits).
        $phone = preg_replace('/[\s\-()]/', '', $request->contactPhone) ?? '';

        if (! preg_match('/^\+[1-9]\d{6,14}$/', $phone)) {
            throw new RuntimeException('The airline needs the phone number in international format, for example +93700123456.');
        }

        // $adults remembers the positions of adults in $out, to pair infants with them later.
        $adults = [];
        $out = [];

        foreach ($request->passengers as $passenger) {
            // Take the next free id of the right type. If none is left, our passengers do not match the fare.
            $type = (string) $passenger['type'];
            $id = array_shift($slots[$type]) ?? throw new RuntimeException('The passengers do not match the fare. Please search again.');

            // Gender (first letter, m or f) and date of birth (YYYY-MM-DD) are mandatory for airline tickets.
            $gender = strtolower(substr((string) ($passenger['gender'] ?? ''), 0, 1));
            $born = substr((string) ($passenger['date_of_birth'] ?? ''), 0, 10);

            if (! in_array($gender, ['m', 'f'], true) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $born)) {
                throw new RuntimeException('The airline needs gender and date of birth for every passenger.');
            }

            // Use our title if Duffel knows it, otherwise guess from the gender.
            $row = [
                'id' => $id,
                'title' => self::TITLES[$passenger['title'] ?? ''] ?? ($gender === 'f' ? 'ms' : 'mr'),
                'given_name' => (string) $passenger['first_name'],
                'family_name' => (string) $passenger['last_name'],
                'gender' => $gender,
                'born_on' => $born,
                'email' => $request->contactEmail,
                'phone_number' => $phone,
            ];

            $out[] = $row;
            if ($type === 'adult') {
                $adults[] = count($out) - 1;
            }
        }

        // Infants travel on an adult's lap: Duffel wants the pairing on the adult.
        // Each infant is paired with the next unused adult, in order.
        foreach ($out as $i => $row) {
            if ($request->passengers[$i]['type'] !== 'infant') {
                continue;
            }

            $adult = array_shift($adults);

            if ($adult === null || isset($out[$adult]['infant_passenger_id'])) {
                throw new RuntimeException('Each infant needs its own adult.');
            }

            $out[$adult]['infant_passenger_id'] = $row['id'];
        }

        return $out;
    }

    /**
     * Convert one raw Duffel offer into our FlightOffer.
     *
     * @param  array<string, mixed>  $raw  the offer as sent by Duffel
     * @param  int  $passengerCount  number of travellers searched for
     * @param  string  $fallbackCabin  cabin to show if Duffel does not say
     * @return FlightOffer|null null when the offer looks invalid (tax larger than total)
     */
    private function mapOffer(array $raw, int $passengerCount, string $fallbackCabin): ?FlightOffer
    {
        // Money: parse Duffel's text amounts into integer minor units (no floats).
        $total = Money::parse((string) $raw['total_amount']);
        $tax = isset($raw['tax_amount']) ? Money::parse((string) $raw['tax_amount']) : 0;

        // Tax can never exceed the total; if it does the data is broken, so skip the offer.
        if ($tax > $total) {
            return null;
        }

        // Convert each leg, then pull out the pieces we need. "(array) ... ?? []" avoids errors if a part is missing.
        $slices = array_map(fn ($slice) => $this->mapSlice((array) $slice), (array) $raw['slices']);
        $owner = (array) ($raw['owner'] ?? []);
        $conditions = (array) ($raw['conditions'] ?? []);
        $refund = (array) ($conditions['refund_before_departure'] ?? []);
        $change = (array) ($conditions['change_before_departure'] ?? []);
        // Baggage and cabin are listed per passenger per segment; we show the first passenger's on the first segment.
        $firstSegment = (array) ($raw['slices'][0]['segments'][0] ?? []);
        $firstPassenger = (array) ($firstSegment['passengers'][0] ?? []);

        return new FlightOffer(
            id: (string) $raw['id'],
            supplier: $this->code(),
            airlineCode: (string) ($owner['iata_code'] ?? ''),
            airlineName: (string) ($owner['name'] ?? 'Airline'),
            cabin: (string) ($firstPassenger['cabin_class'] ?? $fallbackCabin),
            currency: (string) $raw['total_currency'],
            // "fare" = total minus tax. Duffel does not give separate supplier fees, so that is 0.
            fareMinor: $total - $tax,
            taxesMinor: $tax,
            supplierFeesMinor: 0,
            baggage: $this->baggageText($firstPassenger),
            refundable: ($refund['allowed'] ?? false) === true,
            fareConditions: $this->conditionsText($refund, $change),
            slices: $slices,
            passengers: $passengerCount,
            // expires_at is converted to a Unix timestamp (seconds). An empty value becomes 0, which is already in the past.
            expiresAt: (int) strtotime((string) ($raw['expires_at'] ?? '')),
            // Offers created with a Duffel test token are marked as demo.
            isDemo: $this->isTestMode(),
        );
    }

    /**
     * Convert one Duffel slice (one direction of the trip) into our slice array.
     *
     * @param  array<string, mixed>  $slice  Duffel slice data
     * @return array<string, mixed> origin, destination, times, duration, stops and segments
     */
    private function mapSlice(array $slice): array
    {
        $segments = [];
        $previousArrival = null;

        foreach ((array) $slice['segments'] as $segment) {
            $segment = (array) $segment;
            // Times from Duffel are LOCAL to the airport, so we attach the airport's time zone before comparing.
            $depart = $this->moment((string) $segment['departing_at'], $segment['origin']['time_zone'] ?? null);
            $arrive = $this->moment((string) $segment['arriving_at'], $segment['destination']['time_zone'] ?? null);

            // Duration comes from Duffel when given; otherwise we calculate it from the two times.
            $segments[] = [
                'flightNumber' => ($segment['marketing_carrier']['iata_code'] ?? '').($segment['marketing_carrier_flight_number'] ?? ''),
                'origin' => (string) $segment['origin']['iata_code'],
                'destination' => (string) $segment['destination']['iata_code'],
                'departAt' => substr((string) $segment['departing_at'], 0, 16),
                'arriveAt' => substr((string) $segment['arriving_at'], 0, 16),
                'durationMinutes' => $this->minutes($segment['duration'] ?? null) ?? max(0, intdiv($arrive->getTimestamp() - $depart->getTimestamp(), 60)),
                // Layover = waiting time since the previous segment landed (0 for the first segment).
                'layoverMinutes' => $previousArrival ? max(0, intdiv($depart->getTimestamp() - $previousArrival->getTimestamp(), 60)) : 0,
            ];
            $previousArrival = $arrive;
        }

        // The layover of a segment is the wait BEFORE it; the app shows the wait AFTER a segment.
        $count = count($segments);
        for ($i = 0; $i < $count; $i++) {
            $segments[$i]['layoverMinutes'] = $segments[$i + 1]['layoverMinutes'] ?? 0;
        }

        // Totals for the whole slice: from the first take-off to the last landing.
        $first = (array) $slice['segments'][0];
        $last = (array) $slice['segments'][$count - 1];
        $start = $this->moment((string) $first['departing_at'], $first['origin']['time_zone'] ?? null);
        $end = $this->moment((string) $last['arriving_at'], $last['destination']['time_zone'] ?? null);

        // 'stops' is the number of segments minus one.
        return [
            'origin' => (string) $first['origin']['iata_code'],
            'destination' => (string) $last['destination']['iata_code'],
            'departAt' => $segments[0]['departAt'],
            'arriveAt' => $segments[$count - 1]['arriveAt'],
            'durationMinutes' => $this->minutes($slice['duration'] ?? null) ?? max(0, intdiv($end->getTimestamp() - $start->getTimestamp(), 60)),
            'stops' => $count - 1,
            'segments' => $segments,
        ];
    }

    /**
     * Make a short baggage description such as "1 checked bag + carry-on".
     *
     * @param  array<string, mixed>  $passenger  the first passenger's data from the first segment
     */
    /**
     * Make a short baggage description such as "1 checked bag + carry-on".
     *
     * @param  array<string, mixed>  $passenger  the first passenger's data from the first segment
     */
    private function baggageText(array $passenger): string
    {
        $checked = 0;
        $carryOn = 0;

        foreach ((array) ($passenger['baggages'] ?? []) as $bag) {
            if (($bag['type'] ?? '') === 'checked') {
                $checked += (int) ($bag['quantity'] ?? 0);
            } elseif (($bag['type'] ?? '') === 'carry_on') {
                $carryOn += (int) ($bag['quantity'] ?? 0);
            }
        }

        $text = $checked === 0 ? 'No checked bag' : "{$checked} checked bag".($checked > 1 ? 's' : '');

        return $carryOn > 0 ? "{$text} + carry-on" : $text;
    }

    /**
     * Describe the refund and change rules as one readable sentence.
     *
     * @param  array<string, mixed>  $refund  Duffel's refund_before_departure rule
     * @param  array<string, mixed>  $change  Duffel's change_before_departure rule
     * @return string for example "Refund before departure: allowed. Penalty USD 50.00. Change ..."
     */
    private function conditionsText(array $refund, array $change): string
    {
        // Small helper: 'allowed' missing = unknown, not true = not allowed, true = allowed (with optional penalty).
        $describe = function (string $what, array $rule): string {
            if (! array_key_exists('allowed', $rule)) {
                return "{$what}: ask the supplier.";
            }

            if ($rule['allowed'] !== true) {
                return "{$what}: not allowed.";
            }

            $penalty = isset($rule['penalty_amount']) ? " Penalty {$rule['penalty_currency']} {$rule['penalty_amount']}." : '';

            return "{$what}: allowed.{$penalty}";
        };

        return $describe('Refund before departure', $refund).' '.$describe('Change before departure', $change);
    }

    /**
     * Build a date-time from a local time string and a time zone name.
     *
     * @param  string  $local  local time such as "2026-05-01T10:30:00"
     * @param  string|null  $zone  time zone name such as "Asia/Kabul"; UTC is used if missing or invalid
     */
    private function moment(string $local, ?string $zone): DateTimeImmutable
    {
        try {
            $timezone = new DateTimeZone($zone ?: 'UTC');
        // A bad zone name throws, so we fall back to UTC instead of failing the whole search.
        } catch (Throwable) {
            $timezone = new DateTimeZone('UTC');
        }

        return new DateTimeImmutable($local, $timezone);
    }

    /**
     * ISO 8601 duration such as PT2H26M or P1DT3H -> minutes.
     *
     * @param  mixed  $duration  Duffel's duration text
     * @return int|null whole minutes, or null when missing or unreadable
     */
    private function minutes(mixed $duration): ?int
    {
        if (! is_string($duration) || $duration === '') {
            return null;
        }

        try {
            $interval = new DateInterval($duration);
        } catch (Throwable) {
            return null;
        }

        return $interval->d * 1440 + $interval->h * 60 + $interval->i;
    }

    /** Compare two names ignoring upper/lower case and spaces around them. */
    private function same(string $a, string $b): bool
    {
        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    /**
     * A "definite" answer means the airline did NOT process the request.
     * 4xx errors are definite, except 408 (timeout) and 429 (rate limit), where the request may have
     * been processed. 5xx errors are never definite.
     */
    private function isDefinite(Response $response): bool
    {
        $status = $response->status();

        return $status >= 400 && $status < 500 && ! in_array($status, [408, 429], true);
    }

    /** Read Duffel's first error code (for example "offer_expired"), or null when there is none. */
    private function errorCode(Response $response): ?string
    {
        $code = $response->json('errors.0.code');

        return is_string($code) ? $code : null;
    }

    /**
     * Short, safe text for logs and exceptions: only the HTTP status and Duffel's error code.
     * Never the request body or token.
     */
    private function describe(Response $response): string
    {
        return 'HTTP '.$response->status().($this->errorCode($response) ? ' '.$this->errorCode($response) : '');
    }

    /**
     * Message that may be shown to an agency. Only known Duffel error codes are translated; unknown
     * supplier text is never passed on, so raw supplier messages or secrets cannot reach the screen.
     */
    private function friendly(Response $response, string $default): string
    {
        return match ($this->errorCode($response)) {
            'offer_no_longer_available', 'offer_expired' => 'This fare is no longer available. Please search again.',
            'price_changed' => 'The airline changed the price. Please search again.',
            'insufficient_balance' => 'The supplier account has insufficient balance. Please contact support.',
            'validation_error' => 'The airline rejected the passenger details. Please check names, dates of birth and phone number.',
            default => in_array($response->status(), [401, 403], true) ? 'The supplier rejected the platform credentials. Please contact support.' : $default,
        };
    }

    /** Duffel order ids start with "ord_". Anything else (such as an offer id) is not an order. */
    private function isOrderId(?string $reference): bool
    {
        return $reference !== null && str_starts_with($reference, 'ord_');
    }

    /** The Duffel access token from the supplier credentials ("client_secret"). Keep it secret. */
    private function token(): string
    {
        return trim((string) (($this->supplier->credentials ?? [])['client_secret'] ?? ''));
    }

    /** Duffel test tokens are "duffel_test_...": everything they produce is demo data. */
    private function isTestMode(): bool
    {
        return str_starts_with($this->token(), 'duffel_test_');
    }

    /** The payment method for orders: "balance" (Duffel account balance) unless set to arc_bsp_cash. */
    private function paymentType(): string
    {
        $type = ($this->supplier->credentials ?? [])['payment_type'] ?? 'balance';

        return in_array($type, ['balance', 'arc_bsp_cash'], true) ? $type : 'balance';
    }
}
