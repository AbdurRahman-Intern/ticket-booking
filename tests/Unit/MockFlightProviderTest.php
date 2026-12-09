<?php

namespace Tests\Unit;

use App\DTOs\BookingRequest;
use App\DTOs\BookingResult;
use App\DTOs\FlightOffer;
use App\DTOs\FlightSearchRequest;
use App\Integrations\FlightProviders\Mock\MockFlightProvider;
use PHPUnit\Framework\TestCase;

class MockFlightProviderTest extends TestCase
{
    private function search(): FlightSearchRequest
    {
        return FlightSearchRequest::fromArray([
            'trip_type' => 'round_trip', 'origin' => 'KBL', 'destination' => 'DXB', 'depart_date' => '2030-01-10',
            'return_date' => '2030-01-20', 'adults' => 2, 'children' => 1, 'infants' => 0, 'cabin' => 'economy',
        ]);
    }

    public function test_results_are_demo_consistent_and_repeatable(): void
    {
        $provider = new MockFlightProvider;
        $offers = $provider->search($this->search());

        $this->assertNotEmpty($offers);
        $this->assertSame($offers[0]->id, $provider->search($this->search())[0]->id);

        foreach ($offers as $offer) {
            $this->assertTrue($offer->isDemo);
            $this->assertCount(2, $offer->slices);
            $this->assertSame(3, $offer->passengers);
            $this->assertEquals($offer, FlightOffer::fromArray($offer->toArray()));

            foreach ($offer->slices as $slice) {
                $segments = $slice['segments'];
                $this->assertSame($slice['origin'], $segments[0]['origin']);
                $this->assertSame($slice['destination'], end($segments)['destination']);
                $this->assertCount($slice['stops'] + 1, $segments);
            }
        }
    }

    public function test_simulated_outcomes(): void
    {
        $provider = new MockFlightProvider;
        $offer = $provider->search($this->search())[0];
        $request = fn (string $name) => new BookingRequest('BKG-1', $offer, [['last_name' => $name]], 'a@b.c', '1');

        $this->assertSame(BookingResult::FAILED, $provider->createReservation($request('Reject'))->status);
        $this->assertSame(BookingResult::UNCERTAIN, $provider->issueTicket($request('Uncertain'), 'ABC123')->status);

        $ticket = $provider->issueTicket($request('Karimi'), 'ABC123');
        $this->assertSame(BookingResult::TICKETED, $ticket->status);
        $this->assertStringStartsWith('DEMO-', $ticket->ticketNumbers[0]);
    }
}
