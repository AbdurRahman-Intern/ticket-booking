<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlatform();
        Notification::fake();
    }

    public function test_owner_registers_an_agency_with_wallet_and_invited_admin(): void
    {
        $this->actingAs($this->makeOwner())->post('/admin/agencies', [
            'name' => 'New Agency', 'contact_name' => 'C', 'email' => 'c@example.com', 'phone' => '1', 'country' => 'Afghanistan',
            'city' => 'Kabul', 'currency' => 'USD', 'admin_name' => 'Boss', 'admin_email' => 'boss@example.com', 'service_fee' => '7.50',
        ])->assertRedirect();

        $agency = Agency::where('name', 'New Agency')->firstOrFail();
        $admin = User::where('email', 'boss@example.com')->firstOrFail();
        $this->assertSame(0, $agency->wallet->available_minor);
        $this->assertTrue($admin->hasRole('agency_admin'));
        $this->assertDatabaseHas('fee_rules', ['agency_id' => $agency->id, 'value' => 750]);
        Notification::assertSentTo($admin, AccountInvitation::class);
    }

    public function test_agency_users_cannot_open_owner_pages(): void
    {
        $this->actingAs($this->makeAgencyUser($this->makeAgency()))->get('/admin/agencies')->assertForbidden();
    }

    public function test_employee_without_permission_is_blocked(): void
    {
        $this->actingAs($this->makeAgencyUser($this->makeAgency(), ['flights.search']));

        $this->get('/bookings')->assertForbidden();
        $this->get('/transactions')->assertForbidden();
        $this->get('/employees')->assertForbidden();
    }

    public function test_admin_cannot_manage_another_agencys_employee(): void
    {
        $victim = $this->makeAgencyUser($this->makeAgency(0, 'B'), ['flights.search']);
        $this->actingAs($this->makeAgencyUser($this->makeAgency(0, 'A')));

        $this->post("/employees/{$victim->id}/toggle")->assertNotFound();
        $this->assertTrue($victim->fresh()->is_active);
    }

    public function test_suspended_agency_users_are_signed_out(): void
    {
        $agency = $this->makeAgency();
        $user = $this->makeAgencyUser($agency);
        $agency->update(['status' => 'suspended']);

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    /** A valid search query string, built once so each test below stays short. */
    private function searchQuery(): string
    {
        return http_build_query([
            'provider' => 'mock', 'trip_type' => 'one_way', 'origin' => 'KBL', 'destination' => 'DXB',
            'depart_date' => now()->addWeek()->toDateString(), 'adults' => 1, 'cabin' => 'economy',
        ]);
    }

    public function test_guest_search_is_sent_to_login_and_sees_no_flights(): void
    {
        // The page redirects to the login page instead of showing results.
        $this->get('/flights?'.$this->searchQuery())->assertRedirect('/login');

        // The JSON endpoint that holds the fares refuses guests outright.
        $this->getJson('/flights/offers?'.$this->searchQuery())->assertUnauthorized();
    }

    public function test_signed_in_agency_search_validates_and_returns_demo_offers(): void
    {
        $this->actingAs($this->makeAgencyUser($this->makeAgency(), ['flights.search']));

        $this->getJson('/flights/offers?'.$this->searchQuery())->assertOk()->assertJsonPath('offers.0.isDemo', true);
        // Missing search fields are rejected by server-side validation.
        $this->getJson('/flights/offers?provider=mock')->assertStatus(422);
    }
}
