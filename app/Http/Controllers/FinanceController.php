<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\FinancialTransaction;
use App\Models\LedgerAccount;
use App\Models\Supplier;
use App\Models\Wallet;
use App\Services\AuditLogger;
use App\Services\WalletService;
use App\Support\Money;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Wallets, transaction history, supplier accounts and the ledger overview. */
class FinanceController extends Controller
{
    public function transactions(Request $request): Response
    {
        $user = $request->user();
        $wallet = $user->agency?->wallet;
        $query = FinancialTransaction::with(['agency:id,name', 'user:id,name'])->latest('id')
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('from'), fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->query('to'), fn ($q, $v) => $q->whereDate('created_at', '<=', $v));
        Ui::search($query, $request->query('search'), ['reference', 'description']);

        return Inertia::render('shared/list', [
            'title' => $wallet ? 'My Wallet' : 'Transactions',
            'description' => $wallet ? 'Every change to your shared agency wallet, and who made it.' : 'All money movements. Records are append-only.',
            'wallet' => $wallet ? ['available' => $wallet->available_minor, 'reserved' => $wallet->reserved_minor, 'currency' => $wallet->currency] : null,
            'actions' => $wallet && $user->can('deposits.create') ? [Ui::link('Register Payment', '/deposits', 'default')] : [],
            'columns' => [
                Ui::column('reference', 'Reference'), Ui::column('date', 'Date'), Ui::column('type', 'Type', 'status'),
                Ui::column('description', 'Description'), Ui::column('by', 'By'), Ui::column('amount', 'Amount', 'money'),
                Ui::column('before', 'Opening', 'money'), Ui::column('after', 'Closing', 'money'),
            ],
            'rows' => Ui::paginate($query, fn (FinancialTransaction $t) => [
                'id' => $t->id,
                'cells' => [
                    'reference' => $t->reference, 'date' => $t->created_at->format('Y-m-d H:i'), 'type' => $t->type,
                    'description' => $t->agency ? ($wallet ? $t->description : "{$t->agency->name}: {$t->description}") : $t->description,
                    'by' => $t->user?->name ?? 'System', 'amount' => Ui::money($t->amount_minor, $t->currency),
                    'before' => Ui::money($t->available_before, $t->currency), 'after' => Ui::money($t->available_after, $t->currency),
                ],
            ]),
            'filters' => [
                Ui::field('search', 'Reference or description'), Ui::field('from', 'From', 'date'), Ui::field('to', 'To', 'date'),
                Ui::field('type', 'Type', 'select', ['options' => Ui::choices('deposit', 'reserve', 'release', 'booking_payment', 'refund', 'adjustment', 'supplier_payment')]),
            ],
            'values' => $request->query(),
        ]);
    }

    public function wallets(): Response
    {
        return Inertia::render('shared/list', [
            'title' => 'Agency Wallets',
            'description' => 'Wallet balances are money held for agencies (a liability), not platform revenue.',
            'columns' => [Ui::column('agency', 'Agency'), Ui::column('available', 'Available', 'money'), Ui::column('reserved', 'Reserved', 'money')],
            'rows' => Ui::paginate(Wallet::with('agency:id,name')->orderBy('id'), fn (Wallet $w) => [
                'id' => $w->id,
                'href' => "/admin/agencies/{$w->agency_id}",
                'cells' => ['agency' => $w->agency->name, 'available' => Ui::money($w->available_minor, $w->currency), 'reserved' => Ui::money($w->reserved_minor, $w->currency)],
                'actions' => [Ui::action('Adjust', "/admin/agencies/{$w->agency_id}/adjust", 'post', 'outline', fields: [
                    Ui::field('direction', 'Direction', 'select', ['required' => true, 'options' => Ui::choices('credit', 'debit')]),
                    Ui::field('amount', "Amount ({$w->currency})", 'text', ['required' => true]),
                    Ui::field('reason', 'Reason (recorded permanently)', 'textarea', ['required' => true]),
                    // Generated per page load, so a double submit posts only once.
                    Ui::field('key', '', 'hidden', ['default' => (string) Str::uuid()]),
                ])],
            ]),
        ]);
    }

    public function adjust(Request $request, Agency $agency, WalletService $wallets): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:credit,debit'],
            'amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'max:200'],
            'key' => ['required', 'uuid'],
        ]);
        $amount = Money::parse($data['amount']) * ($data['direction'] === 'credit' ? 1 : -1);
        $wallets->adjust($agency, $amount, $data['reason'], $data['key']);
        AuditLogger::log('wallet.adjusted', $agency->code, ['amount_minor' => $amount, 'reason' => $data['reason']], $agency->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Adjustment recorded.']);

        return back();
    }

    public function supplierAccounts(): Response
    {
        $suppliers = Supplier::pluck('name', 'code');

        return Inertia::render('shared/list', [
            'title' => 'Supplier Accounts',
            'description' => 'What the platform still owes each supplier for ticketed bookings.',
            'columns' => [Ui::column('supplier', 'Supplier'), Ui::column('balance', 'Payable', 'money')],
            'rows' => Ui::paginate(LedgerAccount::where('code', 'like', 'supplier:%'), function (LedgerAccount $a) use ($suppliers) {
                $code = explode(':', $a->code)[1];

                return [
                    'id' => $a->id,
                    'cells' => ['supplier' => $suppliers[$code] ?? $code, 'balance' => Ui::money($a->balance(), $a->currency)],
                    'actions' => [Ui::action('Record payment', "/admin/supplier-accounts/{$a->id}/pay", fields: [
                        Ui::field('amount', "Amount ({$a->currency})", 'text', ['required' => true]),
                        Ui::field('note', 'Payment reference', 'text', ['required' => true]),
                        Ui::field('key', '', 'hidden', ['default' => (string) Str::uuid()]),
                    ])],
                ];
            }),
        ]);
    }

    public function paySupplier(Request $request, LedgerAccount $account, WalletService $wallets): RedirectResponse
    {
        abort_unless(str_starts_with($account->code, 'supplier:'), 404);
        $data = $request->validate(['amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'], 'note' => ['required', 'string', 'max:150'], 'key' => ['required', 'uuid']]);
        $wallets->paySupplier(explode(':', $account->code)[1], $account->currency, Money::parse($data['amount']), $data['note'], $data['key']);
        AuditLogger::log('supplier.paid', $account->code, ['amount' => $data['amount']]);

        return back();
    }

    public function accounting(): Response
    {
        return Inertia::render('shared/list', [
            'title' => 'Accounting',
            'description' => 'Ledger account balances calculated directly from ledger entries.',
            'columns' => [Ui::column('account', 'Account'), Ui::column('type', 'Type', 'status'), Ui::column('balance', 'Balance', 'money')],
            'rows' => Ui::paginate(LedgerAccount::orderBy('code'), fn (LedgerAccount $a) => [
                'id' => $a->id,
                'cells' => ['account' => $a->code, 'type' => $a->type, 'balance' => Ui::money($a->balance(), $a->currency)],
            ], 40),
        ]);
    }
}
