<?php

namespace App\Http\Controllers;

use App\Models\DepositRequest;
use App\Models\Setting;
use App\Services\DepositService;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DepositController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $status = $request->query('status');
        $query = DepositRequest::with('agency:id,name')->latest('id')->when($status, fn ($q) => $q->where('status', $status));
        Ui::search($query, $request->query('search'), ['reference', 'transaction_reference']);

        $register = $user->agency_id && $user->can('deposits.create') ? [Ui::action('Register Payment', '/deposits', 'post', 'default', fields: [
            Ui::field('amount', "Amount ({$user->agency->wallet->currency})", 'text', ['required' => true]),
            Ui::field('method', 'Payment method', 'select', ['required' => true, 'options' => array_map(fn ($m) => ['value' => $m, 'label' => $m], Setting::paymentMethods())]),
            Ui::field('bank', 'Bank or institution'),
            Ui::field('transaction_reference', 'Transaction reference', 'text', ['required' => true]),
            Ui::field('payment_date', 'Payment date', 'date', ['required' => true]),
            Ui::field('receipt', 'Receipt (JPG, PNG or PDF, max 5 MB)', 'file', ['required' => true]),
            Ui::field('notes', 'Notes', 'textarea'),
        ])] : [];

        return Inertia::render('shared/list', [
            'title' => $user->isSuperAdmin() ? 'Deposit Requests' : 'Payments & Deposits',
            'description' => 'Pending payments are not part of the available balance until the platform owner approves them.',
            'actions' => $register,
            'tabs' => collect(['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'])
                ->map(fn ($label, $value) => ['label' => $label, 'url' => '/deposits'.($value ? "?status={$value}" : ''), 'active' => (string) $status === $value])->values(),
            'columns' => [
                Ui::column('reference', 'Reference'), Ui::column('agency', 'Agency'), Ui::column('amount', 'Amount', 'money'),
                Ui::column('method', 'Method'), Ui::column('date', 'Paid on', 'date'), Ui::column('status', 'Status', 'status'),
            ],
            'rows' => Ui::paginate($query, fn (DepositRequest $d) => [
                'id' => $d->id,
                'href' => "/deposits/{$d->id}",
                'cells' => [
                    'reference' => $d->reference, 'agency' => $d->agency->name, 'amount' => Ui::money($d->amount_minor, $d->currency),
                    'method' => $d->method, 'date' => $d->payment_date->toDateString(), 'status' => $d->status,
                ],
            ]),
            'filters' => [Ui::field('search', 'Reference')],
            'values' => $request->query(),
        ]);
    }

    public function store(Request $request, DepositService $deposits): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'method' => ['required', 'in:'.implode(',', Setting::paymentMethods())],
            'bank' => ['nullable', 'string', 'max:120'],
            'transaction_reference' => ['required', 'string', 'max:100'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            // "mimes" checks the real file content, not only the extension.
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $deposit = $deposits->register($request->user(), $data, $request->file('receipt'));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$deposit->reference} is waiting for approval."]);

        return back();
    }

    public function show(Request $request, DepositRequest $deposit): Response
    {
        $actions = [];

        if ($request->user()->isSuperAdmin() && $deposit->status === 'pending') {
            $actions = [
                Ui::action('Approve', "/admin/deposits/{$deposit->id}/approve", 'post', 'default', 'Approve this deposit and credit the agency wallet? Check the receipt and your bank statement first.'),
                Ui::action('Reject', "/admin/deposits/{$deposit->id}/reject", 'post', 'destructive', fields: [Ui::field('reason', 'Reason for rejection', 'textarea', ['required' => true])]),
            ];
        }

        return Inertia::render('shared/detail', [
            'title' => $deposit->reference,
            'status' => $deposit->status,
            'actions' => $actions,
            'sections' => [['title' => 'Payment details', 'items' => [
                ['label' => 'Agency', 'value' => $deposit->agency->name],
                ['label' => 'Amount', 'value' => Ui::money($deposit->amount_minor, $deposit->currency), 'type' => 'money'],
                ['label' => 'Method', 'value' => $deposit->method],
                ['label' => 'Bank', 'value' => $deposit->bank],
                ['label' => 'Transaction reference', 'value' => $deposit->transaction_reference],
                ['label' => 'Payment date', 'value' => $deposit->payment_date->toDateString()],
                ['label' => 'Registered by', 'value' => $deposit->creator->name],
                ['label' => 'Notes', 'value' => $deposit->notes],
                ['label' => 'Reviewed by', 'value' => $deposit->reviewer?->name],
                ['label' => 'Rejection reason', 'value' => $deposit->rejection_reason],
            ]]],
            'attachment' => ['url' => "/deposits/{$deposit->id}/receipt", 'label' => 'Payment receipt', 'isImage' => ! str_ends_with($deposit->receipt_path, '.pdf')],
        ]);
    }

    /** Receipts are private; route binding already limits them to the owning agency. */
    public function receipt(DepositRequest $deposit): StreamedResponse
    {
        return Storage::disk('local')->response($deposit->receipt_path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }

    public function approve(Request $request, DepositRequest $deposit, DepositService $deposits): RedirectResponse
    {
        $deposits->approve($deposit, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deposit approved and wallet credited.']);

        return back();
    }

    public function reject(Request $request, DepositRequest $deposit, DepositService $deposits): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $deposits->reject($deposit, $request->user(), $data['reason']);

        return back();
    }
}
