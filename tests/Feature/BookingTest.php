<?php

namespace Tests\Feature;

use App\DTOs\FlightSearchRequest;
use App\Enums\BookingStatus;
use App\Models\Agency;
use App\Models\Booking;
use App\Models\FeeRule;
use App\Models\Refund;
use App\Models\Ticket;
use App\Models\User;
use App\Services\FlightSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlatform();
        $this->agency = $this->makeAgency(10_000_000);
        $this->user = $this->makeAgencyUser($this->agency);
        $this->actingAs($this->user);
    }

    /** Search the mock provider and build a valid booking form. */
    private function form(string $surname = 'Ahmadi', bool $issue = true): array
    {
        $date = now()->addMonth()->toDateString();
        $request = new FlightSearchRequest('one_way', [['origin' => 'KBL', 'destination' => 'DXB', 'date' => $date]], 1, 0, 0, 'economy');
        $offer = app(FlightSearchService::class)->search('mock', $request, $this->agency->id)['offers'][0];

        return [
            'offer_id' => $offer['id'], 'idempotency_key' => (string) Str::uuid(), 'expected_total' => $offer['price']['total'],
            'issue_now' => $issue, 'contact_email' => 'p@example.com', 'contact_phone' => '1',
            'passengers' => [[
                'type' => 'adult', 'title' => 'Mr', 'first_name' => 'Ali', 'last_name' => $surname, 'gender' => 'male',
                'date_of_birth' => '1990-01-01', 'nationality' => 'Afghan', 'passport_number' => 'P1234567',
                'passport_country' => 'Afghanistan', 'passport_expiry' => now()->addYears(3)->toDateString(),
            ]],
        ];
    }

    private function available(): int
    {
        return $this->agency->wallet->fresh()->available_minor;
    }

    public function test_ticketed_booking_is_charged_once_including_the_service_fee(): void
    {
        $form = $this->form();

        $this->post('/bookings', $form)->assertRedirect();
        $this->post('/bookings', $form)->assertRedirect(); // double submit

        $booking = Booking::sole();
        $this->assertSame(BookingStatus::Ticketed, $booking->status);
        $this->assertSame(500, $booking->service_fee_minor);
        $this->assertSame(10_000_000 - $booking->total_minor, $this->available());
        $this->assertSame(0, $this->agency->wallet->fresh()->reserved_minor);
        $this->assertSame(1, Ticket::count());
        $this->assertStringStartsWith('DEMO-', Ticket::sole()->ticket_number);
    }

    public function test_supplier_rejection_releases_the_funds(): void
    {
        $this->post('/bookings', $this->form('Reject'));

        $this->assertSame(BookingStatus::Failed, Booking::sole()->status);
        $this->assertSame(10_000_000, $this->available());
    }

    public function test_uncertain_result_keeps_funds_held_until_reconciled(): void
    {
        $this->post('/bookings', $this->form('Uncertain'));
        $booking = Booking::sole();
        $this->assertSame(BookingStatus::Reconciliation, $booking->status);
        $this->assertSame($booking->total_minor, $this->agency->wallet->fresh()->reserved_minor);

        $this->post("/bookings/{$booking->id}/issue"); // must not retry
        $this->assertSame(0, Ticket::count());

        $this->actingAs($this->makeOwner())->post("/admin/bookings/{$booking->id}/reconcile");
        $this->assertSame(BookingStatus::Ticketed, $booking->fresh()->status);
        $this->assertSame(0, $this->agency->wallet->fresh()->reserved_minor);
    }

    public function test_insufficient_balance_creates_nothing(): void
    {
        auth()->logout(); // create the second agency outside the first agency's data scope
        $this->agency = $this->makeAgency(100);
        $this->actingAs($this->makeAgencyUser($this->agency));

        $this->post('/bookings', $this->form());

        $this->assertSame(0, Booking::withoutGlobalScopes()->count());
        $this->assertSame(100, $this->available());
    }

    public function test_a_tampered_price_is_rejected(): void
    {
        $this->post('/bookings', [...$this->form(), 'expected_total' => 1]);

        $this->assertSame(0, Booking::count());
    }

    public function test_old_bookings_keep_their_fee(): void
    {
        $this->post('/bookings', $this->form());
        FeeRule::query()->update(['value' => 9900]);

        $this->assertSame(500, Booking::sole()->service_fee_minor);
    }

    public function test_refund_returns_fare_less_cancellation_fee_once(): void
    {
        $this->post('/bookings', $this->form());
        $booking = Booking::sole();
        $this->post("/bookings/{$booking->id}/refund", ['reason' => 'Trip cancelled']);
        $refund = Refund::sole();
        $before = $this->available();
        $supplier = number_format($booking->supplierTotal() / 100, 2, '.', '');

        $this->actingAs($this->makeOwner());
        $this->post("/admin/refunds/{$refund->id}/approve", ['supplier_refund' => $supplier, 'fee' => '10']);
        $this->post("/admin/refunds/{$refund->id}/approve", ['supplier_refund' => $supplier, 'fee' => '10']);

        $this->assertSame($before + $booking->supplierTotal() - 1000, $this->available());
        $this->assertSame(BookingStatus::Refunded, $booking->fresh()->status);
    }

    public function test_another_agency_cannot_see_the_booking(): void
    {
        $this->post('/bookings', $this->form());
        $booking = Booking::sole();
        $ticket = Ticket::sole();

        $this->actingAs($this->makeAgencyUser($this->makeAgency(0, 'Other')));

        $this->get("/bookings/{$booking->id}")->assertNotFound();
        $this->get("/tickets/{$ticket->id}")->assertNotFound();
        $this->post("/bookings/{$booking->id}/refund", ['reason' => 'x'])->assertNotFound();
    }
}
