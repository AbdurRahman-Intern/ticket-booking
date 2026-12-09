<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Refund;
use App\Services\FlightPricingService;
use App\Services\RefundService;
use App\Support\Money;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RefundController extends Controller
{
    public function index(Request $request, FlightPricingService $pricing): Response
    {
        $isAdmin = $request->user()->isSuperAdmin();
        $query = Refund::with(['booking', 'agency:id,name'])->latest('id')->when($request->query('status'), fn ($q, $v) => $q->where('status', $v));

        return Inertia::render('shared/list', [
            'title' => $isAdmin ? 'Refunds' : 'Refund Requests',
            'description' => 'Request a refund from the page of a ticketed booking. The service fee is not refunded.',
            'columns' => [
                Ui::column('reference', 'Reference'), Ui::column('agency', 'Agency'), Ui::column('booking', 'Booking'), Ui::column('reason', 'Reason'),
                Ui::column('credit', 'Wallet credit', 'money'), Ui::column('status', 'Status', 'status'),
            ],
            'rows' => Ui::paginate($query, function (Refund $r) use ($isAdmin, $pricing) {
                $actions = [];

                if ($isAdmin && in_array($r->status, ['requested', 'processing'], true)) {
                    $amounts = [
                        Ui::field('supplier_refund', "Refunded by supplier ({$r->currency})", 'text', ['required' => true, 'default' => str_replace(',', '', Money::format($r->supplier_refund_minor ?: $r->booking->supplierTotal()))]),
                        Ui::field('fee', 'Cancellation fee kept', 'text', ['required' => true, 'default' => str_replace(',', '', Money::format($r->cancellation_fee_minor ?: $pricing->cancellationFee($r->booking)))]),
                    ];
                    $actions = $r->status === 'requested'
                        ? [
                            Ui::action('Approve', "/admin/refunds/{$r->id}/approve", 'post', 'default', fields: $amounts),
                            Ui::action('Reject', "/admin/refunds/{$r->id}/reject", 'post', 'destructive', fields: [Ui::field('note', 'Reason', 'textarea', ['required' => true])]),
                        ]
                        : [Ui::action('Confirm with supplier', "/admin/refunds/{$r->id}/settle", 'post', 'default', fields: $amounts)];
                }

                return [
                    'id' => $r->id,
                    'href' => "/bookings/{$r->booking_id}",
                    'actions' => $actions,
                    'cells' => [
                        'reference' => $r->reference, 'agency' => $r->agency->name, 'booking' => $r->booking->reference, 'reason' => $r->reason,
                        'credit' => Ui::money($r->status === 'approved' ? $r->supplier_refund_minor - $r->cancellation_fee_minor : 0, $r->currency), 'status' => $r->status,
                    ],
                ];
            }),
            'filters' => [Ui::field('status', 'Status', 'select', ['options' => Ui::choices('requested', 'processing', 'approved', 'rejected')])],
            'values' => $request->query(),
        ]);
    }

    public function store(Request $request, Booking $booking, RefundService $refunds): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $refunds->request($booking, $request->user(), $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Refund request sent.']);

        return back();
    }

    public function approve(Request $request, Refund $refund, RefundService $refunds): RedirectResponse
    {
        $refunds->approve($refund, $request->user(), ...$this->amounts($request));

        return back();
    }

    public function settle(Request $request, Refund $refund, RefundService $refunds): RedirectResponse
    {
        $refunds->settle($refund, $request->user(), ...$this->amounts($request));

        return back();
    }

    public function reject(Request $request, Refund $refund, RefundService $refunds): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $refunds->reject($refund, $request->user(), $data['note']);

        return back();
    }

    /** @return array{0: int, 1: int} */
    private function amounts(Request $request): array
    {
        $rule = ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];
        $data = $request->validate(['supplier_refund' => $rule, 'fee' => $rule]);

        return [Money::parse($data['supplier_refund']), Money::parse($data['fee'])];
    }
}
