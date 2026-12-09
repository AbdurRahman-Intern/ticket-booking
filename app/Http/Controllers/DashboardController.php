<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\Agency;
use App\Models\Announcement;
use App\Models\Booking;
use App\Models\DepositRequest;
use App\Models\FinancialTransaction;
use App\Models\LedgerAccount;
use App\Models\Refund;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Wallet;
use App\Services\ReportService;
use App\Support\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ReportService $reports): Response
    {
        return $request->user()->isSuperAdmin() ? $this->admin($reports) : $this->agency($request->user());
    }

    /** Money figures on the owner dashboard are in USD; use Reports for AFN. */
    private function admin(ReportService $reports): Response
    {
        $currency = 'USD';
        $monthStart = now()->startOfMonth();
        $ticketed = Booking::where('currency', $currency)->whereNotNull('ticketed_at')
            ->where('ticketed_at', '>=', now()->subMonths(5)->startOfMonth())->with('agency:id,name')->get();
        $feeEntries = $reports->feeEntries($currency, [now()->subMonths(5)->startOfMonth(), now()]);
        $deposits = DepositRequest::where('currency', $currency)->where('status', 'approved')
            ->where('reviewed_at', '>=', now()->subMonths(5)->startOfMonth())->get();

        $balance = fn (string $like) => LedgerAccount::where('currency', $currency)->where('code', 'like', $like)->get()->sum->balance();
        $stat = fn (string $label, mixed $value, string $icon, ?string $hint = null) => compact('label', 'value', 'icon', 'hint');

        $months = collect(range(5, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        $days = collect(range(13, 0))->map(fn ($i) => now()->startOfDay()->subDays($i));
        $bookingDays = Booking::where('created_at', '>=', $days->first())->get(['created_at'])->countBy(fn ($b) => $b->created_at->toDateString());
        $ticketDays = Ticket::where('issued_at', '>=', $days->first())->get(['issued_at'])->countBy(fn ($t) => $t->issued_at->toDateString());
        $byMonth = fn (Collection $items, string $column, string $sum) => $items->groupBy(fn ($i) => $i->{$column}->format('Y-m'))->map->sum($sum);

        $salesByMonth = $byMonth($ticketed, 'ticketed_at', 'total_minor');
        $depositsByMonth = $byMonth($deposits, 'reviewed_at', 'amount_minor');
        $revenueByMonth = $feeEntries->groupBy(fn ($e) => $e->created_at->format('Y-m'))
            ->map(fn ($g) => $g->sum(fn ($e) => $e->direction === 'credit' ? $e->amount_minor : -$e->amount_minor));
        $monthly = fn (Collection $values) => $months->map(fn ($m) => ['label' => $m->format('M'), 'value' => (int) ($values[$m->format('Y-m')] ?? 0)])->all();
        $top = fn (string|callable $key) => $ticketed->groupBy($key)->map(fn ($g, $label) => ['label' => (string) $label, 'value' => (int) $g->sum('total_minor')])
            ->sortByDesc('value')->take(5)->values()->all();
        // Listed explicitly: compact() would not capture $currency inside an arrow function.
        $chart = fn (string $title, array $data, bool $money = true) => ['title' => $title, 'data' => $data, 'money' => $money, 'currency' => $currency];

        return Inertia::render('dashboard/admin', [
            'stats' => [
                $stat('Registered agencies', Agency::count(), 'building'),
                $stat('Active agencies', Agency::where('status', 'active')->count(), 'check'),
                $stat('Suspended agencies', Agency::where('status', 'suspended')->count(), 'ban'),
                $stat('Total users', User::count(), 'users'),
                $stat('Total bookings', Booking::count(), 'booking'),
                $stat('Tickets issued today', Ticket::whereDate('issued_at', today())->count(), 'ticket'),
                $stat('Pending deposit requests', DepositRequest::where('status', 'pending')->count(), 'clock'),
                $stat('Pending refunds', Refund::whereIn('status', ['requested', 'processing'])->count(), 'refund'),
            ],
            'money' => [
                $stat('Ticket sales this month', Ui::money((int) Booking::where('currency', $currency)->where('status', BookingStatus::Ticketed->value)->where('ticketed_at', '>=', $monthStart)->sum('total_minor'), $currency), 'sales', 'Volume sold, not our income'),
                $stat('Agency funds held', Ui::money((int) Wallet::where('currency', $currency)->get()->sum(fn ($w) => $w->available_minor + $w->reserved_minor), $currency), 'wallet', 'Liability to agencies'),
                $stat('Owed to suppliers', Ui::money((int) $balance('supplier:%'), $currency), 'plane', 'Liability to suppliers'),
                $stat('Platform fee revenue', Ui::money((int) $balance('platform:fee_revenue'), $currency), 'revenue', 'Actual platform income, all time'),
            ],
            'charts' => [
                $chart('Daily booking volume', $days->map(fn ($d) => ['label' => $d->format('d M'), 'value' => $bookingDays[$d->toDateString()] ?? 0])->all(), false),
                $chart('Ticket issuance trend', $days->map(fn ($d) => ['label' => $d->format('d M'), 'value' => $ticketDays[$d->toDateString()] ?? 0])->all(), false),
                $chart('Monthly ticket sales', $monthly($salesByMonth)),
                $chart('Platform revenue', $monthly($revenueByMonth)),
                $chart('Approved deposits', $monthly($depositsByMonth)),
                $chart('Top agencies by sales', $top(fn ($b) => $b->agency->name)),
                $chart('Top airlines by sales', $top('airline_name')),
            ],
            'activity' => \App\Models\AuditLog::with('user:id,name')->latest('id')->limit(8)->get()->map(fn ($a) => [
                'title' => str_replace(['.', '_'], ' ', $a->action), 'meta' => ($a->user?->name ?? 'System').' · '.$a->created_at->diffForHumans(), 'subject' => $a->subject,
            ]),
            'transactions' => $this->recentTransactions(),
        ]);
    }

    private function agency(User $user): Response
    {
        $agency = $user->agency ?? abort(403, 'This account has no role yet.');
        $wallet = $agency->wallet;
        $seesWallet = $user->can('wallet.view');
        $seesBookings = $user->can('bookings.view');
        $month = now()->startOfMonth();

        return Inertia::render('dashboard/agency', [
            'agency' => $agency->only(['name', 'code', 'logo_path']),
            'wallet' => $seesWallet ? [
                'available' => $wallet->available_minor, 'reserved' => $wallet->reserved_minor, 'currency' => $wallet->currency,
                'pendingDeposits' => (int) DepositRequest::where('status', 'pending')->sum('amount_minor'),
            ] : null,
            'stats' => $seesBookings ? [
                ['label' => "Today's bookings", 'value' => Booking::whereDate('created_at', today())->count(), 'icon' => 'booking'],
                ['label' => 'Bookings this month', 'value' => Booking::where('created_at', '>=', $month)->count(), 'icon' => 'booking'],
                ['label' => 'Tickets issued', 'value' => Ticket::count(), 'icon' => 'ticket'],
                ['label' => 'Pending issuance', 'value' => Booking::where('status', 'reserved')->count(), 'icon' => 'clock'],
                ['label' => 'Sales this month', 'value' => Ui::money((int) Booking::where('status', 'ticketed')->where('ticketed_at', '>=', $month)->sum('total_minor'), $wallet->currency), 'icon' => 'sales'],
            ] : [],
            'bookings' => $seesBookings ? Booking::latest('id')->limit(6)->get()->map(fn ($b) => [
                'id' => $b->id, 'reference' => $b->reference, 'route' => "{$b->origin} → {$b->destination}", 'status' => $b->status->value,
                'total' => Ui::money($b->total_minor, $b->currency),
            ]) : [],
            'transactions' => $seesWallet ? $this->recentTransactions() : [],
            'announcements' => Announcement::where('is_active', true)->latest('id')->limit(3)->get(['id', 'title', 'body']),
        ]);
    }

    private function recentTransactions(): Collection
    {
        return FinancialTransaction::latest('id')->limit(6)->get()->map(fn ($t) => [
            'reference' => $t->reference, 'type' => $t->type, 'description' => $t->description, 'amount' => Ui::money($t->amount_minor, $t->currency),
        ]);
    }
}
