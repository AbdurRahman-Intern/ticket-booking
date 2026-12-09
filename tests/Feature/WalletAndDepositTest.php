<?php

namespace Tests\Feature;

use App\Exceptions\BusinessException;
use App\Models\FinancialTransaction;
use App\Models\LedgerEntry;
use App\Services\DepositService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class WalletAndDepositTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlatform();
        Storage::fake('local');
    }

    private function register(array $overrides = [])
    {
        return $this->post('/deposits', [
            'amount' => '5000', 'method' => 'Bank transfer', 'transaction_reference' => 'TRX-1',
            'payment_date' => now()->toDateString(), 'receipt' => UploadedFile::fake()->create('r.pdf', 10, 'application/pdf'),
            ...$overrides,
        ]);
    }

    public function test_pending_deposit_does_not_change_the_balance(): void
    {
        $agency = $this->makeAgency();
        $this->actingAs($this->makeAgencyUser($agency));

        $this->register()->assertRedirect();

        $this->assertDatabaseHas('deposit_requests', ['agency_id' => $agency->id, 'amount_minor' => 500000, 'status' => 'pending']);
        $this->assertSame(0, $agency->wallet->fresh()->available_minor);
    }

    public function test_deposit_is_approved_only_once(): void
    {
        $agency = $this->makeAgency();
        $this->actingAs($this->makeAgencyUser($agency));
        $this->register();
        $deposit = \App\Models\DepositRequest::firstOrFail();
        $owner = $this->makeOwner();
        $this->actingAs($owner);

        $this->post("/admin/deposits/{$deposit->id}/approve");
        $this->post("/admin/deposits/{$deposit->id}/approve");

        $this->assertSame(500000, $agency->wallet->fresh()->available_minor);
        $this->assertSame(1, FinancialTransaction::where('type', 'deposit')->count());
        $this->expectException(BusinessException::class);
        app(DepositService::class)->approve($deposit->fresh(), $owner);
    }

    public function test_agency_cannot_approve_its_own_deposit(): void
    {
        $agency = $this->makeAgency();
        $this->actingAs($this->makeAgencyUser($agency));
        $this->register();

        $this->post('/admin/deposits/'.\App\Models\DepositRequest::value('id').'/approve')->assertForbidden();
    }

    public function test_balance_never_goes_negative_and_ledger_balances(): void
    {
        $agency = $this->makeAgency(10000);

        try {
            app(WalletService::class)->adjust($agency, -10001, 'too much', 'k1');
            $this->fail('Expected an insufficient balance error.');
        } catch (BusinessException) {
            $this->assertSame(10000, $agency->wallet->fresh()->available_minor);
        }

        $this->assertSame(
            (int) LedgerEntry::where('direction', 'debit')->sum('amount_minor'),
            (int) LedgerEntry::where('direction', 'credit')->sum('amount_minor'),
        );
    }

    public function test_same_idempotency_key_posts_once(): void
    {
        $agency = $this->makeAgency();
        $wallets = app(WalletService::class);
        $wallets->deposit($agency, 100, 'same', 'a');
        $wallets->deposit($agency, 100, 'same', 'a');

        $this->assertSame(100, $agency->wallet->fresh()->available_minor);
    }

    public function test_financial_records_cannot_be_edited(): void
    {
        $this->makeAgency(100);
        $this->expectException(LogicException::class);
        FinancialTransaction::first()->update(['amount_minor' => 1]);
    }
}
