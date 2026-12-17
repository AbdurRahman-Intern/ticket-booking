<?php

namespace Tests\Feature;

use App\DTOs\BookingRequest;
use App\DTOs\BookingResult;
use App\DTOs\FlightOffer;
use App\DTOs\FlightSearchRequest;
use App\Integrations\FlightProviders\Duffel\DuffelProvider;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * These tests use sample responses written from Duffel's public documentation.
 * They prove OUR mapping and safety rules. They do not prove Duffel behaves the same:
 * run the sandbox checklist in app/Integrations/FlightProviders/README.md for that.
 */
class DuffelProviderTest extends TestCase
{
    use RefreshDatabase;

    private function provider(string $token = 'duffel_test_abc'): DuffelProvider
    {
        RateLimiter::clear('supplier:duffel');

        $supplier = Supplier::create([
            'code' => 'duffel', 'name' => 'Duffel', 'driver' => 'duffel', 'environment' => 'sandbox', 'is_active' => true,
            'credentials' => ['client_secret' => $token],
        ]);

        return new DuffelProvider($supplier);
    }

    /** @return array<string, mixed> */
    private function rawOffer(string $total = '120.00', string $tax = '20.00'): array
    {
        return [
            'id' => 'off_1', 'total_amount' => $total, 'total_currency' => 'USD', 'base_amount' => '100.00', 'tax_amount' => $tax,
            'expires_at' => gmdate('c', time() + 1500), 'owner' => ['name' => 'Duffel Airways', 'iata_code' => 'ZZ'],
            'conditions' => ['refund_before_departure' => ['allowed' => true, 'penalty_amount' => '15.00', 'penalty_currency' => 'USD'], 'change_before_departure' => ['allowed' => false]],
            'passengers' => [['id' => 'pas_1', 'type' => 'adult'], ['id' => 'pas_2', 'type' => 'infant_without_seat']],
            'slices' => [[
                'duration' => 'PT5H00M',
                'segments' => [
                    ['origin' => ['iata_code' => 'LHR', 'time_zone' => 'Europe/London'], 'destination' => ['iata_code' => 'IST', 'time_zone' => 'Europe/Istanbul'],
                        'departing_at' => '2027-03-01T08:00:00', 'arriving_at' => '2027-03-01T13:30:00', 'duration' => 'PT3H30M',
                        'marketing_carrier' => ['iata_code' => 'ZZ'], 'marketing_carrier_flight_number' => '101',
                        'passengers' => [['cabin_class' => 'economy', 'baggages' => [['type' => 'checked', 'quantity' => 1]]]]],
                    ['origin' => ['iata_code' => 'IST', 'time_zone' => 'Europe/Istanbul'], 'destination' => ['iata_code' => 'KBL', 'time_zone' => 'Asia/Kabul'],
                        'departing_at' => '2027-03-01T15:00:00', 'arriving_at' => '2027-03-01T20:00:00', 'duration' => 'PT4H00M',
                        'marketing_carrier' => ['iata_code' => 'ZZ'], 'marketing_carrier_flight_number' => '202', 'passengers' => []],
                ],
            ]],
        ];
    }

    private function offer(): FlightOffer
    {
        return new FlightOffer('off_1', 'duffel', 'ZZ', 'Duffel Airways', 'economy', 'USD', 10000, 2000, 0, '1 checked bag', true, '', [], 2, time() + 900, true);
    }

    private function bookingRequest(string $phone = '+93700123456'): BookingRequest
    {
        $adult = ['type' => 'adult', 'title' => 'Mr', 'first_name' => 'Ali', 'last_name' => 'Ahmadi', 'gender' => 'male', 'date_of_birth' => '1990-05-04'];
        $infant = ['type' => 'infant', 'title' => 'Mstr', 'first_name' => 'Omar', 'last_name' => 'Ahmadi', 'gender' => 'male', 'date_of_birth' => '2026-06-01'];

        return new BookingRequest('BKG-1', $this->offer(), [$adult, $infant], 'agency@example.com', $phone);
    }

    public function test_search_maps_offers_and_marks_test_mode_as_demo(): void
    {
        Http::fake(['api.duffel.com/air/offer_requests*' => Http::response(['data' => ['offers' => [$this->rawOffer()]]], 201)]);

        $offers = $this->provider()->search(new FlightSearchRequest('one_way', [['origin' => 'LHR', 'destination' => 'KBL', 'date' => '2027-03-01']], 1, 0, 1, 'economy', 'USD'));

        $this->assertCount(1, $offers);
        $offer = $offers[0];
        $this->assertSame(12000, $offer->supplierTotal());
        $this->assertSame(10000, $offer->fareMinor);
        $this->assertSame(2000, $offer->taxesMinor);
        $this->assertTrue($offer->isDemo);
        $this->assertTrue($offer->refundable);
        $this->assertSame('1 checked bag', $offer->baggage);
        $this->assertSame(1, $offer->slices[0]['stops']);
        $this->assertSame('ZZ101', $offer->slices[0]['segments'][0]['flightNumber']);
        $this->assertSame(210, $offer->slices[0]['segments'][0]['durationMinutes']);
        // 13:30 Istanbul -> 15:00 Istanbul = 90 minutes wait after the first segment.
        $this->assertSame(90, $offer->slices[0]['segments'][0]['layoverMinutes']);
        $this->assertSame(0, $offer->slices[0]['segments'][1]['layoverMinutes']);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer duffel_test_abc')
            && $request->hasHeader('Duffel-Version', 'v2')
            && $request['data']['passengers'] === [['type' => 'adult'], ['type' => 'infant_without_seat']]);
    }

    public function test_live_token_is_not_marked_as_demo_and_other_currencies_are_hidden(): void
    {
        $other = [...$this->rawOffer(), 'id' => 'off_2', 'total_currency' => 'EUR'];
        Http::fake(['api.duffel.com/air/offer_requests*' => Http::response(['data' => ['offers' => [$this->rawOffer(), $other]]], 201)]);

        $offers = $this->provider('duffel_live_xyz')->search(new FlightSearchRequest('one_way', [['origin' => 'LHR', 'destination' => 'KBL', 'date' => '2027-03-01']], 1, 0, 0, 'economy', 'USD'));

        $this->assertCount(1, $offers);
        $this->assertFalse($offers[0]->isDemo);
    }

    public function test_reservation_creates_no_order_and_keeps_the_offer_id(): void
    {
        Http::fake();

        $result = $this->provider()->createReservation($this->bookingRequest());

        $this->assertSame(BookingResult::RESERVED, $result->status);
        $this->assertSame('off_1', $result->supplierReference);
        Http::assertNothingSent();
    }

    public function test_ticketing_creates_one_order_and_maps_tickets_to_passengers(): void
    {
        Http::fake([
            'api.duffel.com/air/offers/off_1' => Http::response(['data' => $this->rawOffer()], 200),
            'api.duffel.com/air/orders' => Http::response(['data' => [
                'id' => 'ord_9', 'booking_reference' => 'ABC123',
                'passengers' => [['id' => 'pas_1', 'given_name' => 'Ali', 'family_name' => 'Ahmadi'], ['id' => 'pas_2', 'given_name' => 'Omar', 'family_name' => 'Ahmadi']],
                'documents' => [
                    ['type' => 'electronic_ticket', 'unique_identifier' => '1234567890002', 'passenger_ids' => ['pas_2']],
                    ['type' => 'electronic_ticket', 'unique_identifier' => '1234567890001', 'passenger_ids' => ['pas_1']],
                ],
            ]], 201),
        ]);

        $result = $this->provider()->issueTicket($this->bookingRequest(), '');

        $this->assertSame(BookingResult::TICKETED, $result->status);
        $this->assertSame('ABC123', $result->pnr);
        $this->assertSame('ord_9', $result->supplierReference);
        $this->assertSame(['1234567890001', '1234567890002'], $result->ticketNumbers);

        Http::assertSent(function ($request) {
            if (! str_ends_with($request->url(), '/air/orders')) {
                return true;
            }

            $data = $request['data'];

            return $data['selected_offers'] === ['off_1']
                && $data['payments'] === [['type' => 'balance', 'currency' => 'USD', 'amount' => '120.00']]
                && $data['passengers'][0]['infant_passenger_id'] === 'pas_2'
                && $data['passengers'][0]['title'] === 'mr'
                && $data['passengers'][0]['gender'] === 'm'
                && $data['passengers'][0]['phone_number'] === '+93700123456';
        });
    }

    public function test_price_change_fails_before_any_order_is_created(): void
    {
        Http::fake(['api.duffel.com/air/offers/off_1' => Http::response(['data' => $this->rawOffer('130.00', '20.00')], 200)]);

        $result = $this->provider()->issueTicket($this->bookingRequest(), '');

        $this->assertSame(BookingResult::FAILED, $result->status);
        Http::assertSentCount(1);
    }

    public function test_bad_phone_number_fails_before_any_order_is_created(): void
    {
        Http::fake(['api.duffel.com/air/offers/off_1' => Http::response(['data' => $this->rawOffer()], 200)]);

        $result = $this->provider()->issueTicket($this->bookingRequest('0700123456'), '');

        $this->assertSame(BookingResult::FAILED, $result->status);
        Http::assertSentCount(1);
    }

    public function test_server_error_when_ordering_is_uncertain_and_never_retried(): void
    {
        Http::fake([
            'api.duffel.com/air/offers/off_1' => Http::response(['data' => $this->rawOffer()], 200),
            'api.duffel.com/air/orders' => Http::response(['errors' => [['type' => 'airline_error', 'code' => 'airline_internal']]], 502),
        ]);

        $result = $this->provider()->issueTicket($this->bookingRequest(), '');

        $this->assertSame(BookingResult::UNCERTAIN, $result->status);
        Http::assertSentCount(2);
    }

    public function test_airline_refusal_when_ordering_is_a_definite_failure(): void
    {
        Http::fake([
            'api.duffel.com/air/offers/off_1' => Http::response(['data' => $this->rawOffer()], 200),
            'api.duffel.com/air/orders' => Http::response(['errors' => [['type' => 'airline_error', 'code' => 'offer_no_longer_available']]], 422),
        ]);

        $result = $this->provider()->issueTicket($this->bookingRequest(), '');

        $this->assertSame(BookingResult::FAILED, $result->status);
        $this->assertStringContainsString('no longer available', (string) $result->message);
    }

    public function test_order_without_tickets_is_uncertain_but_keeps_the_order_id(): void
    {
        Http::fake([
            'api.duffel.com/air/offers/off_1' => Http::response(['data' => $this->rawOffer()], 200),
            'api.duffel.com/air/orders' => Http::response(['data' => ['id' => 'ord_9', 'booking_reference' => 'ABC123', 'passengers' => [], 'documents' => []]], 201),
        ]);

        $result = $this->provider()->issueTicket($this->bookingRequest(), '');

        $this->assertSame(BookingResult::UNCERTAIN, $result->status);
        $this->assertSame('ord_9', $result->supplierReference);
    }

    public function test_cancelling_a_plain_reservation_needs_no_supplier_call(): void
    {
        Http::fake();

        $result = $this->provider()->cancelReservation('', 'off_1');

        $this->assertSame(BookingResult::CANCELLED, $result->status);
        Http::assertNothingSent();
    }

    public function test_refund_cancels_and_confirms_the_order(): void
    {
        Http::fake([
            'api.duffel.com/air/order_cancellations' => Http::response(['data' => ['id' => 'ore_1', 'refund_amount' => '100.00', 'refund_currency' => 'USD', 'refund_to' => 'balance']], 201),
            'api.duffel.com/air/order_cancellations/ore_1/actions/confirm' => Http::response(['data' => ['id' => 'ore_1']], 200),
        ]);

        $result = $this->provider()->requestRefund('ABC123', 'ord_9');

        $this->assertSame(BookingResult::CANCELLED, $result->status);
        $this->assertStringContainsString('USD 100.00', (string) $result->message);
        Http::assertSentCount(2);
    }

    public function test_refund_without_an_order_is_refused(): void
    {
        Http::fake();

        $this->assertSame(BookingResult::FAILED, $this->provider()->requestRefund('', 'off_1')->status);
        Http::assertNothingSent();
    }

    public function test_connection_test_fails_on_bad_token(): void
    {
        Http::fake(['api.duffel.com/air/airlines*' => Http::response(['errors' => [['code' => 'access_token_not_found']]], 401)]);

        $this->expectException(\RuntimeException::class);
        $this->provider()->testConnection();
    }
}
