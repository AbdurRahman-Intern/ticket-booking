<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\DepositRequest;
use App\Models\FinancialTransaction;
use App\Models\LedgerEntry;
use App\Models\Refund;
use App\Support\Ui;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reports are always for ONE currency, so different currencies are never added.
 * Agency users are limited automatically by the BelongsToAgency scope.
 *
 * Grouping is done in PHP to behave the same on PostgreSQL, MySQL and SQLite.
 * For very large data sets, move the grouping into SQL.
 */
class ReportService
{
    /** Report types an agency user may run. */
    public const AGENCY_TYPES = ['sales', 'airlines', 'deposits', 'transactions', 'refunds'];

    /** Report types a platform admin may run (includes platform-wide revenue and profit). */
    public const ADMIN_TYPES = ['sales', 'agencies', 'airlines', 'deposits', 'transactions', 'revenue', 'refunds', 'supplier_payments', 'profit_and_loss'];

    /**
     * Build one report: its table columns and its rows.
     *
     * Picks the right private method for the report type. Amounts are formatted for display here
     * but are calculated from integer minor units.
     *
     * @param  array{type: string, from: string, to: string, currency: string, group: string, agency: ?int, airline: ?string, status: ?string}  $f
     * @return array{columns: list<array<string, string>>, rows: list<array<string, mixed>>}
     */
    public function build(array $f): array
    {
        // Whole days: from 00:00:00 of the first day to 23:59:59 of the last day.
        $range = [Carbon::parse($f['from'])->startOfDay(), Carbon::parse($f['to'])->endOfDay()];

        // Choose the report by type. Anything unknown falls back to the sales report grouped by period.
        return match ($f['type']) {
            'agencies' => $this->salesBy($f, $range, 'Agency', fn (Booking $b) => $b->agency->name),
            'airlines' => $this->salesBy($f, $range, 'Airline', fn (Booking $b) => $b->airline_name),
            'deposits' => $this->deposits($f, $range),
            'transactions', 'supplier_payments' => $this->transactions($f, $range),
            'refunds' => $this->refunds($f, $range),
            'revenue' => $this->revenue($f, $range),
            'profit_and_loss' => $this->profitAndLoss($f, $range),
            default => $this->salesBy($f, $range, 'Period', fn (Booking $b) => $this->period($b->ticketed_at, $f['group']), sortByLabel: true),
        };
    }

    /**
     * Turn a date into the label of its reporting period (day, week, month or year).
     *
     * @param  Carbon|\DateTimeInterface  $date  the date to label
     * @param  string  $group  'week', 'month', 'year' or anything else for day
     * @return string the label, e.g. "2026-03"
     */
    private function period(Carbon|\DateTimeInterface $date, string $group): string
    {
        // Each group is just a different date format; 'o-\WW' is the ISO year and week number.
        return $date->format(match ($group) {
            'week' => 'o-\WW',
            'month' => 'Y-m',
            'year' => 'Y',
            default => 'Y-m-d',
        });
    }

    /**
     * Ticketed sales volume and, separately, the platform's service fee.
     *
     * @param  array  $f  the report filters
     * @param  array  $range  [start, end] dates
     * @param  string  $heading  title of the first column (Agency, Airline, Period)
     * @param  callable  $key  function that returns the group each booking belongs to
     * @param  bool  $sortByLabel  true to sort by label (periods) instead of biggest sales first
     * @return array{columns: array, rows: array} the table
     */
    private function salesBy(array $f, array $range, string $heading, callable $key, bool $sortByLabel = false): array
    {
        // Load matching bookings: one currency only, ticketed by default, inside the date range, with
        // optional agency/airline filters. Agency users only see their own because of the global scope.
        $rows = Booking::with('agency:id,name')
            ->where('currency', $f['currency'])
            ->where('status', $f['status'] ?: BookingStatus::Ticketed->value)
            ->whereBetween('ticketed_at', $range)
            ->when($f['agency'], fn ($q, $v) => $q->where('agency_id', $v))
            ->when($f['airline'], fn ($q, $v) => $q->where('airline_code', $v))
            ->get()
            // Group in PHP, then count and add up the integer minor-unit totals of each group.
            ->groupBy($key)
            ->map(fn (Collection $group, $label) => [
                'label' => (string) $label,
                'count' => $group->count(),
                'sales' => Ui::money((int) $group->sum('total_minor'), $f['currency']),
                'fees' => Ui::money((int) $group->sum('service_fee_minor'), $f['currency']),
            ]);

        // Column definitions plus the rows (sorted as requested).
        return [
            'columns' => [
                Ui::column('label', $heading), Ui::column('count', 'Bookings'),
                Ui::column('sales', 'Ticket sales volume', 'money'), Ui::column('fees', 'Service fees', 'money'),
            ],
            'rows' => ($sortByLabel ? $rows->sortKeys() : $rows->sortByDesc('sales.amount'))->values()->all(),
        ];
    }

    /**
     * List of deposit requests in the period.
     *
     * @param  array  $f  the report filters
     * @param  array  $range  [start, end] dates
     * @return array{columns: array, rows: array} the table
     */
    private function deposits(array $f, array $range): array
    {
        // Newest first, optionally limited to one agency and/or status.
        $rows = DepositRequest::with('agency:id,name')->where('currency', $f['currency'])->whereBetween('created_at', $range)
            ->when($f['agency'], fn ($q, $v) => $q->where('agency_id', $v))
            ->when($f['status'], fn ($q, $v) => $q->where('status', $v))
            ->latest('id')->get()
            ->map(fn ($d) => [
                'label' => $d->reference, 'agency' => $d->agency->name, 'date' => $d->created_at->toDateString(),
                'status' => $d->status, 'amount' => Ui::money($d->amount_minor, $d->currency),
            ]);

        return [
            'columns' => [Ui::column('label', 'Reference'), Ui::column('agency', 'Agency'), Ui::column('date', 'Date', 'date'), Ui::column('status', 'Status', 'status'), Ui::column('amount', 'Amount', 'money')],
            'rows' => $rows->all(),
        ];
    }

    /**
     * Doubles as the agency financial statement (opening and closing balances).
     *
     * Also used for the supplier payments report, which only keeps the 'supplier_payment' type.
     *
     * @param  array  $f  the report filters
     * @param  array  $range  [start, end] dates
     * @return array{columns: array, rows: array} the table
     */
    private function transactions(array $f, array $range): array
    {
        // Oldest first so the opening/closing balances read like a statement.
        $rows = FinancialTransaction::with('agency:id,name')->where('currency', $f['currency'])->whereBetween('created_at', $range)
            ->when($f['agency'], fn ($q, $v) => $q->where('agency_id', $v))
            ->when($f['type'] === 'supplier_payments', fn ($q) => $q->where('type', 'supplier_payment'))
            ->orderBy('id')->get()
            ->map(fn ($t) => [
                'label' => $t->reference, 'date' => $t->created_at->format('Y-m-d H:i'), 'agency' => $t->agency?->name ?? 'Platform',
                'type' => $t->type, 'amount' => Ui::money($t->amount_minor, $t->currency),
                'opening' => Ui::money($t->available_before, $t->currency), 'closing' => Ui::money($t->available_after, $t->currency),
            ]);

        return [
            'columns' => [Ui::column('label', 'Reference'), Ui::column('date', 'Date'), Ui::column('agency', 'Agency'), Ui::column('type', 'Type', 'status'), Ui::column('amount', 'Amount', 'money'), Ui::column('opening', 'Opening', 'money'), Ui::column('closing', 'Closing', 'money')],
            'rows' => $rows->all(),
        ];
    }

    /**
     * List of refunds in the period with what the supplier returned and the fee we kept.
     *
     * @param  array  $f  the report filters
     * @param  array  $range  [start, end] dates
     * @return array{columns: array, rows: array} the table
     */
    private function refunds(array $f, array $range): array
    {
        $rows = Refund::with(['agency:id,name', 'booking:id,reference'])->where('currency', $f['currency'])->whereBetween('created_at', $range)
            ->when($f['agency'], fn ($q, $v) => $q->where('agency_id', $v))
            ->when($f['status'], fn ($q, $v) => $q->where('status', $v))
            ->get()
            ->map(fn ($r) => [
                'label' => $r->reference, 'agency' => $r->agency->name, 'booking' => $r->booking->reference, 'status' => $r->status,
                'supplier' => Ui::money($r->supplier_refund_minor, $r->currency), 'fee' => Ui::money($r->cancellation_fee_minor, $r->currency),
            ]);

        return [
            'columns' => [Ui::column('label', 'Reference'), Ui::column('agency', 'Agency'), Ui::column('booking', 'Booking'), Ui::column('status', 'Status', 'status'), Ui::column('supplier', 'Supplier refund', 'money'), Ui::column('fee', 'Fee kept', 'money')],
            'rows' => $rows->all(),
        ];
    }

    /**
     * Fee revenue comes from the ledger: the source of truth. Admin only.
     *
     * @param  string  $currency  the currency to report on
     * @param  array  $range  [start, end] dates
     * @return Collection ledger entries posted to the platform fee revenue account
     */
    public function feeEntries(string $currency, array $range): Collection
    {
        // Only entries of the fee-revenue account, so deposits or supplier money are never counted.
        return LedgerEntry::with('account')->whereBetween('created_at', $range)
            ->whereHas('account', fn ($q) => $q->where('code', 'platform:fee_revenue')->where('currency', $currency))
            ->get();
    }

    /**
     * Fee revenue per period (day, week, month or year).
     *
     * @param  array  $f  the report filters
     * @param  array  $range  [start, end] dates
     * @return array{columns: array, rows: array} the table
     */
    private function revenue(array $f, array $range): array
    {
        // Group the ledger entries by period, oldest first, and add up each group.
        $rows = $this->feeEntries($f['currency'], $range)
            ->groupBy(fn ($e) => $this->period($e->created_at, $f['group']))
            ->sortKeys()
            ->map(fn ($group, $label) => ['label' => (string) $label, 'revenue' => Ui::money($this->net($group), $f['currency'])]);

        return ['columns' => [Ui::column('label', 'Period'), Ui::column('revenue', 'Fee revenue', 'money')], 'rows' => $rows->values()->all()];
    }

    /**
     * A simple profit and loss: fee revenue only, because expenses are not tracked.
     *
     * @param  array  $f  the report filters
     * @param  array  $range  [start, end] dates
     * @return array{columns: array, rows: array} the table
     */
    private function profitAndLoss(array $f, array $range): array
    {
        $revenue = $this->net($this->feeEntries($f['currency'], $range));
        // Small helper that builds one display row.
        $line = fn (string $label, int $amount) => ['label' => $label, 'amount' => Ui::money($amount, $f['currency'])];

        return [
            'columns' => [Ui::column('label', 'Line'), Ui::column('amount', 'Amount', 'money')],
            'rows' => [
                $line('Service and cancellation fee revenue', $revenue),
                $line('Operating expenses (not tracked by this system)', 0),
                $line('Gross result before expenses', $revenue),
            ],
        ];
    }

    /**
     * Add up ledger entries: credits count as money earned, debits are subtracted.
     *
     * @param  Collection  $entries  ledger entries
     * @return int the net amount in minor units
     */
    private function net(Collection $entries): int
    {
        return (int) $entries->sum(fn ($e) => $e->direction === 'credit' ? $e->amount_minor : -$e->amount_minor);
    }
}
