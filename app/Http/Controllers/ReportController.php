<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Services\ReportService;
use App\Support\Money;
use App\Support\Ui;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $isAdmin = $request->user()->isSuperAdmin();

        return Inertia::render('shared/reports', [
            ...$this->reports->build($filters),
            'values' => $filters,
            'exportUrl' => '/reports/export?'.http_build_query(array_filter($filters)),
            'filters' => [
                Ui::field('type', 'Report', 'select', ['options' => Ui::choices(...$this->allowedTypes($request))]),
                Ui::field('from', 'From', 'date'), Ui::field('to', 'To', 'date'),
                Ui::field('group', 'Group by', 'select', ['options' => Ui::choices('day', 'week', 'month', 'year')]),
                Ui::field('currency', 'Currency', 'select', ['options' => Ui::options(['USD' => 'USD', 'AFN' => 'AFN', 'AUD' => 'AUD'])]),
                ...($isAdmin ? [Ui::field('agency', 'Agency', 'select', ['options' => Ui::options(Agency::orderBy('name')->pluck('name', 'id')->all())])] : []),
                Ui::field('airline', 'Airline code'),
                Ui::field('status', 'Status'),
            ],
        ]);
    }

    /** CSV export, which opens directly in Excel. */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $report = $this->reports->build($filters);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_column($report['columns'], 'label'), escape: '');

            foreach ($report['rows'] as $row) {
                fputcsv($out, array_map(function (array $column) use ($row) {
                    $value = $row[$column['key']] ?? '';

                    if (is_array($value)) {
                        return Money::format($value['amount'], $value['currency']);
                    }

                    // Stop spreadsheet formula injection from user-supplied text.
                    return preg_match('/^[=+\-@\t\r]/', (string) $value) ? "'".$value : $value;
                }, $report['columns']), escape: '');
            }

            fclose($out);
        }, "aet-{$filters['type']}-{$filters['from']}-{$filters['to']}.csv", ['Content-Type' => 'text/csv']);
    }

    /** @return list<string> report types this user may open */
    private function allowedTypes(Request $request): array
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return ReportService::ADMIN_TYPES;
        }

        // These two reports show wallet data, so they need the wallet permission too.
        return $user->can('wallet.view')
            ? ReportService::AGENCY_TYPES
            : array_values(array_diff(ReportService::AGENCY_TYPES, ['transactions', 'deposits']));
    }

    private function filters(Request $request): array
    {
        $isAdmin = $request->user()->isSuperAdmin();
        $data = $request->validate([
            'type' => ['nullable', 'in:'.implode(',', $this->allowedTypes($request))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'group' => ['nullable', 'in:day,week,month,year'],
            'currency' => ['nullable', 'in:USD,AFN,AUD'],
            'agency' => ['nullable', 'integer'],
            'airline' => ['nullable', 'string', 'max:3'],
            'status' => ['nullable', 'string', 'max:20'],
        ]);

        return [
            'type' => $data['type'] ?? 'sales',
            'from' => $data['from'] ?? now()->subDays(29)->toDateString(),
            'to' => $data['to'] ?? now()->toDateString(),
            'group' => $data['group'] ?? 'day',
            'currency' => $data['currency'] ?? $request->user()->agency?->wallet?->currency ?? 'USD',
            'agency' => $isAdmin && ! empty($data['agency']) ? (int) $data['agency'] : null,
            'airline' => isset($data['airline']) ? strtoupper($data['airline']) : null,
            'status' => $data['status'] ?? null,
        ];
    }
}
