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
 */
class DuffelProvider extends AbstractHttpProvider
{
    private const DEFAULT_URL = 'https://api.duffel.com';

    /** Duffel's own limit is 60 results per page of offers we show; keep the list light. */
    private const MAX_OFFERS = 80;

    private const TITLES = ['Mr' => 'mr', 'Mstr' => 'mr', 'Mrs' => 'mrs', 'Ms' => 'ms', 'Miss' => 'miss'];

    public function __construct(Supplier $supplier)
    {
        parent::__construct($supplier);

        // In memory only: an empty base URL means "the real Duffel API".
        if (! $this->supplier->base_url) {
            $this->supplier->base_url = self::DEFAULT_URL;
        }
    }

    public function capabilities(): array
    {
        return ['search', 'revalidate', 'fare_rules', 'reserve', 'ticket', 'cancel', 'refund', 'status'];
    }

    protected function authenticate(PendingRequest $request): PendingRequest
    {
        $token = $this->token();

        if ($token === '') {
            throw new RuntimeException('The Duffel access token is not configured.');
        }

        return $request->withToken($token)->withHeaders(['Duffel-Version' => 'v2']);
    }

    // ------------------------------------------------------------------ search

    public function search(FlightSearchRequest $request): array
    {
        $passengers = [
            ...array_fill(0, $request->adults, ['type' => 'adult']),
            ...array_fill(0, $request->children, ['type' => 'child']),
            ...array_fill(0, $request->infants, ['type' => 'infant_without_seat']),
        ];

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

        $response = $this->send('search', 'POST', '/air/offer_requests?return_offers=true&supplier_timeout=15000', $body, safeToRetry: true);

        if (! $response->successful()) {
            throw new RuntimeException('Duffel search failed: '.$this->describe($response));
        }

        $offers = [];
        $received = 0;
        $unreadable = 0;
        $otherCurrencies = [];

        foreach ((array) $response->json('data.offers', []) as $raw) {
            $received++;

            try {
                $offer = $this->mapOffer((array) $raw, $request->passengerCount(), $request->cabin);
            } catch (Throwable) {
                $unreadable++; // One odd offer must not break the whole search.

                continue;
            }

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
        if ($offers === [] && $received > 0) {
            $why = $otherCurrencies !== []
                ? 'Duffel prices these fares in '.implode(', ', array_keys($otherCurrencies))." but the wallet currency is {$request->currency}. Currency conversion is not supported."
                : "{$unreadable} offers could not be read.";

            Log::warning('Duffel search returned no usable offers', ['received' => $received, 'unreadable' => $unreadable, 'currencies' => array_keys($otherCurrencies)]);

            throw new ProviderRejectedException("Duffel found {$received} fares, but none can be shown. {$why}");
        }

        usort($offers, fn (FlightOffer $a, FlightOffer $b) => $a->supplierTotal() <=> $b->supplierTotal());

        return array_slice($offers, 0, self::MAX_OFFERS);
    }

    public function revalidate(FlightOffer $offer): ?FlightOffer
    {
        $response = $this->send('revalidate', 'GET', '/air/offers/'.rawurlencode($offer->id), safeToRetry: true);

        if ($response->status() === 404 || $this->errorCode($response) === 'offer_no_longer_available' || $this->errorCode($response) === 'offer_expired') {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException('Duffel offer check failed: '.$this->describe($response));
        }

        $fresh = $this->mapOffer((array) $response->json('data'), $offer->passengers, $offer->cabin);

        // Keep our own copy of the display data, take Duffel's current price and expiry.
        return $fresh !== null && $fresh->currency === $offer->currency ? $fresh : null;
    }

    public function fareRules(FlightOffer $offer): string
    {
        return $offer->fareConditions;
    }

    // --------------------------------------------------------------- reservation

    public function createReservation(BookingRequest $request): BookingResult
    {
        // Nothing is booked at Duffel yet: the order is created at ticketing time.
        // The offer is re-checked by BookingService::book() just before this call.
        return new BookingResult(BookingResult::RESERVED, pnr: null, supplierReference: $request->offer->id);
    }

    public function issueTicket(BookingRequest $request, string $pnr): BookingResult
    {
        // 1. Read the offer again: current price and the passenger ids Duffel expects.
        $offerResponse = $this->send('offer', 'GET', '/air/offers/'.rawurlencode($request->offer->id), safeToRetry: true);

        if (! $offerResponse->successful()) {
            // Nothing was ordered yet, so this is a definite failure and money can be released.
            return BookingResult::failed($this->friendly($offerResponse, 'The airline fare is no longer available.'));
        }

        $offer = (array) $offerResponse->json('data');
        $currency = (string) ($offer['total_currency'] ?? '');

        try {
            $total = Money::parse((string) ($offer['total_amount'] ?? ''));
        } catch (Throwable) {
            return BookingResult::failed('The supplier returned an unreadable price.');
        }

        if ($currency !== $request->offer->currency || $total !== $request->offer->supplierTotal()) {
            return BookingResult::failed('The airline changed the price. Please search again.');
        }

        // 2. Build the order. Any problem here is found BEFORE contacting the airline.
        try {
            $passengers = $this->orderPassengers($request, (array) ($offer['passengers'] ?? []));
        } catch (RuntimeException $exception) {
            return BookingResult::failed($exception->getMessage());
        }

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
        $response = $this->send('issue_ticket', 'POST', '/air/orders', $body, safeToRetry: false);

        if (! $response->successful()) {
            return $this->orderFailure($response);
        }

        return $this->orderResult((array) $response->json('data'), $request);
    }

    public function bookingStatus(BookingRequest $request, ?string $pnr, ?string $supplierReference = null): BookingResult
    {
        if (! $this->isOrderId($supplierReference)) {
            return BookingResult::uncertain('No Duffel order id is saved for this booking. Look it up in the Duffel dashboard.');
        }

        $response = $this->send('status', 'GET', '/air/orders/'.rawurlencode((string) $supplierReference), safeToRetry: true);

        if ($response->status() === 404) {
            return BookingResult::failed('Duffel has no such order.');
        }

        if (! $response->successful()) {
            return BookingResult::uncertain('Duffel did not answer the status request.');
        }

        return $this->orderResult((array) $response->json('data'), $request);
    }

    // ------------------------------------------------------- cancellation / refund

    public function cancelReservation(string $pnr, ?string $supplierReference = null): BookingResult
    {
        // No order exists for a plain reservation, so there is nothing to cancel at Duffel.
        if (! $this->isOrderId($supplierReference)) {
            return new BookingResult(BookingResult::CANCELLED, $pnr !== '' ? $pnr : null, $supplierReference);
        }

        return $this->cancelOrder((string) $supplierReference, $pnr);
    }

    public function requestRefund(string $pnr, ?string $supplierReference = null): BookingResult
    {
        if (! $this->isOrderId($supplierReference)) {
            return BookingResult::failed('This booking has no Duffel order, so Duffel cannot refund it.');
        }

        return $this->cancelOrder((string) $supplierReference, $pnr);
    }

    public function testConnection(): void
    {
        $response = $this->send('test_connection', 'GET', '/air/airlines?limit=1', safeToRetry: true);

        if (! $response->successful()) {
            throw new RuntimeException('Duffel connection failed: '.$this->describe($response));
        }
    }

    // -------------------------------------------------------------------- helpers

    /** Creates AND confirms a cancellation. The owner still enters refund amounts manually. */
    private function cancelOrder(string $orderId, string $pnr): BookingResult
    {
        $create = $this->send('cancel_quote', 'POST', '/air/order_cancellations', ['data' => ['order_id' => $orderId]]);

        if (! $create->successful()) {
            return $this->isDefinite($create)
                ? BookingResult::failed($this->friendly($create, 'Duffel refused the cancellation.'))
                : BookingResult::uncertain('Duffel did not answer the cancellation request.');
        }

        $id = (string) $create->json('data.id', '');
        $amount = $create->json('data.refund_amount');
        $currency = (string) $create->json('data.refund_currency', '');
        $to = (string) $create->json('data.refund_to', 'unknown');

        if ($id === '') {
            return BookingResult::uncertain('Duffel returned an unreadable cancellation.');
        }

        $confirm = $this->send('cancel_confirm', 'POST', '/air/order_cancellations/'.rawurlencode($id).'/actions/confirm');

        if (! $confirm->successful()) {
            return BookingResult::uncertain('The cancellation was created at Duffel but not confirmed. Check it in the Duffel dashboard.');
        }

        $note = 'Duffel cancelled the order. Quoted refund: '.($amount === null ? 'none' : "{$currency} {$amount}")." to {$to}. Enter the real amounts below.";

        return new BookingResult(BookingResult::CANCELLED, $pnr !== '' ? $pnr : null, $orderId, message: $note);
    }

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
     * @param  array<string, mixed>  $order
     */
    private function orderResult(array $order, BookingRequest $request): BookingResult
    {
        $orderId = (string) ($order['id'] ?? '');

        if ($orderId === '') {
            return BookingResult::uncertain('Duffel returned an unreadable order.');
        }

        $reference = isset($order['booking_reference']) ? (string) $order['booking_reference'] : null;
        $tickets = $this->ticketNumbers($order, $request->passengers);

        if (count($tickets) !== count($request->passengers)) {
            return new BookingResult(BookingResult::UNCERTAIN, $reference, $orderId, message: 'Duffel created the order, but the ticket numbers are not available yet. Check again later.');
        }

        return new BookingResult(BookingResult::TICKETED, $reference, $orderId, $tickets);
    }

    /**
     * @param  array<string, mixed>  $order
     * @param  list<array<string, mixed>>  $ours  our passengers in booking order
     * @return list<string>  one ticket number per passenger, or [] if they cannot be matched
     */
    private function ticketNumbers(array $order, array $ours): array
    {
        $documents = array_values(array_filter((array) ($order['documents'] ?? []), fn ($d) => ($d['type'] ?? null) === 'electronic_ticket' && ! empty($d['unique_identifier'])));
        $people = array_values((array) ($order['passengers'] ?? []));

        if ($documents === [] || count($documents) < count($ours)) {
            return [];
        }

        $mapped = [];
        $used = [];

        foreach ($ours as $passenger) {
            $found = null;

            foreach ($people as $i => $person) {
                if (isset($used[$i])) {
                    continue;
                }

                if ($this->same((string) ($person['given_name'] ?? ''), (string) $passenger['first_name']) && $this->same((string) ($person['family_name'] ?? ''), (string) $passenger['last_name'])) {
                    $found = $i;
                    break;
                }
            }

            if ($found === null) {
                $mapped = [];
                break;
            }

            $used[$found] = true;
            $id = $people[$found]['id'] ?? null;

            foreach ($documents as $document) {
                if (in_array($id, (array) ($document['passenger_ids'] ?? []), true)) {
                    $mapped[] = (string) $document['unique_identifier'];
                    continue 2;
                }
            }

            $mapped = [];
            break;
        }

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
     * @param  list<array<string, mixed>>  $duffelPassengers
     * @return list<array<string, mixed>>
     */
    private function orderPassengers(BookingRequest $request, array $duffelPassengers): array
    {
        $slots = ['adult' => [], 'child' => [], 'infant' => []];

        foreach ($duffelPassengers as $slot) {
            $type = match ($slot['type'] ?? 'adult') {
                'child' => 'child',
                'infant_without_seat', 'infant' => 'infant',
                default => 'adult',
            };
            $slots[$type][] = (string) $slot['id'];
        }

        $phone = preg_replace('/[\s\-()]/', '', $request->contactPhone) ?? '';

        if (! preg_match('/^\+[1-9]\d{6,14}$/', $phone)) {
            throw new RuntimeException('The airline needs the phone number in international format, for example +93700123456.');
        }

        $adults = [];
        $out = [];

        foreach ($request->passengers as $passenger) {
            $type = (string) $passenger['type'];
            $id = array_shift($slots[$type]) ?? throw new RuntimeException('The passengers do not match the fare. Please search again.');

            $gender = strtolower(substr((string) ($passenger['gender'] ?? ''), 0, 1));
            $born = substr((string) ($passenger['date_of_birth'] ?? ''), 0, 10);

            if (! in_array($gender, ['m', 'f'], true) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $born)) {
                throw new RuntimeException('The airline needs gender and date of birth for every passenger.');
            }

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
     * @param  array<string, mixed>  $raw
     */
    private function mapOffer(array $raw, int $passengerCount, string $fallbackCabin): ?FlightOffer
    {
        $total = Money::parse((string) $raw['total_amount']);
        $tax = isset($raw['tax_amount']) ? Money::parse((string) $raw['tax_amount']) : 0;

        if ($tax > $total) {
            return null;
        }

        $slices = array_map(fn ($slice) => $this->mapSlice((array) $slice), (array) $raw['slices']);
        $owner = (array) ($raw['owner'] ?? []);
        $conditions = (array) ($raw['conditions'] ?? []);
        $refund = (array) ($conditions['refund_before_departure'] ?? []);
        $change = (array) ($conditions['change_before_departure'] ?? []);
        $firstSegment = (array) ($raw['slices'][0]['segments'][0] ?? []);
        $firstPassenger = (array) ($firstSegment['passengers'][0] ?? []);

        return new FlightOffer(
            id: (string) $raw['id'],
            supplier: $this->code(),
            airlineCode: (string) ($owner['iata_code'] ?? ''),
            airlineName: (string) ($owner['name'] ?? 'Airline'),
            cabin: (string) ($firstPassenger['cabin_class'] ?? $fallbackCabin),
            currency: (string) $raw['total_currency'],
            fareMinor: $total - $tax,
            taxesMinor: $tax,
            supplierFeesMinor: 0,
            baggage: $this->baggageText($firstPassenger),
            refundable: ($refund['allowed'] ?? false) === true,
            fareConditions: $this->conditionsText($refund, $change),
            slices: $slices,
            passengers: $passengerCount,
            expiresAt: (int) strtotime((string) ($raw['expires_at'] ?? '')),
            isDemo: $this->isTestMode(),
        );
    }

    /**
     * @param  array<string, mixed>  $slice
     * @return array<string, mixed>
     */
    private function mapSlice(array $slice): array
    {
        $segments = [];
        $previousArrival = null;

        foreach ((array) $slice['segments'] as $segment) {
            $segment = (array) $segment;
            $depart = $this->moment((string) $segment['departing_at'], $segment['origin']['time_zone'] ?? null);
            $arrive = $this->moment((string) $segment['arriving_at'], $segment['destination']['time_zone'] ?? null);

            $segments[] = [
                'flightNumber' => ($segment['marketing_carrier']['iata_code'] ?? '').($segment['marketing_carrier_flight_number'] ?? ''),
                'origin' => (string) $segment['origin']['iata_code'],
                'destination' => (string) $segment['destination']['iata_code'],
                'departAt' => substr((string) $segment['departing_at'], 0, 16),
                'arriveAt' => substr((string) $segment['arriving_at'], 0, 16),
                'durationMinutes' => $this->minutes($segment['duration'] ?? null) ?? max(0, intdiv($arrive->getTimestamp() - $depart->getTimestamp(), 60)),
                'layoverMinutes' => $previousArrival ? max(0, intdiv($depart->getTimestamp() - $previousArrival->getTimestamp(), 60)) : 0,
            ];
            $previousArrival = $arrive;
        }

        // The layover of a segment is the wait BEFORE it; the app shows the wait AFTER a segment.
        $count = count($segments);
        for ($i = 0; $i < $count; $i++) {
            $segments[$i]['layoverMinutes'] = $segments[$i + 1]['layoverMinutes'] ?? 0;
        }

        $first = (array) $slice['segments'][0];
        $last = (array) $slice['segments'][$count - 1];
        $start = $this->moment((string) $first['departing_at'], $first['origin']['time_zone'] ?? null);
        $end = $this->moment((string) $last['arriving_at'], $last['destination']['time_zone'] ?? null);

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

    /** @param array<string, mixed> $passenger */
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
     * @param  array<string, mixed>  $refund
     * @param  array<string, mixed>  $change
     */
    private function conditionsText(array $refund, array $change): string
    {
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

    private function moment(string $local, ?string $zone): DateTimeImmutable
    {
        try {
            $timezone = new DateTimeZone($zone ?: 'UTC');
        } catch (Throwable) {
            $timezone = new DateTimeZone('UTC');
        }

        return new DateTimeImmutable($local, $timezone);
    }

    /** ISO 8601 duration such as PT2H26M or P1DT3H -> minutes. */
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

    private function same(string $a, string $b): bool
    {
        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    /** A "definite" answer means the airline did NOT process the request. */
    private function isDefinite(Response $response): bool
    {
        $status = $response->status();

        return $status >= 400 && $status < 500 && ! in_array($status, [408, 429], true);
    }

    private function errorCode(Response $response): ?string
    {
        $code = $response->json('errors.0.code');

        return is_string($code) ? $code : null;
    }

    /** Short, safe text for logs and exceptions (no request data). */
    private function describe(Response $response): string
    {
        return 'HTTP '.$response->status().($this->errorCode($response) ? ' '.$this->errorCode($response) : '');
    }

    /** Message that may be shown to an agency. Only known codes are translated. */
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

    private function isOrderId(?string $reference): bool
    {
        return $reference !== null && str_starts_with($reference, 'ord_');
    }

    private function token(): string
    {
        return trim((string) (($this->supplier->credentials ?? [])['client_secret'] ?? ''));
    }

    /** Duffel test tokens are "duffel_test_...": everything they produce is demo data. */
    private function isTestMode(): bool
    {
        return str_starts_with($this->token(), 'duffel_test_');
    }

    private function paymentType(): string
    {
        $type = ($this->supplier->credentials ?? [])['payment_type'] ?? 'balance';

        return in_array($type, ['balance', 'arc_bsp_cash'], true) ? $type : 'balance';
    }
}
