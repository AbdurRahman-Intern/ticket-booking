<?php

namespace App\Http\Controllers\Admin;

use App\Integrations\FlightProviders\ProviderRegistry;
use App\Models\Supplier;
use App\Services\AuditLogger;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

/** Credentials are write-only: they can be replaced but are never sent back to a browser. */
class SupplierController extends CrudController
{
    protected function model(): string
    {
        return Supplier::class;
    }

    protected function title(): string
    {
        return 'API Suppliers';
    }

    protected function description(): string
    {
        return 'Installed drivers: the demonstration provider and Duffel. For Duffel, paste the access token into "Client secret" (a duffel_test_ token keeps every ticket marked as demo).';
    }

    protected function path(): string
    {
        return '/admin/suppliers';
    }

    protected function columns(): array
    {
        return [
            Ui::column('name', 'Supplier'), Ui::column('driver', 'Driver'), Ui::column('environment', 'Environment'), Ui::column('capabilities', 'Capabilities'),
            Ui::column('connection', 'Connection', 'status'), Ui::column('last', 'Last success'), Ui::column('latency', 'Avg. response'),
            Ui::column('errors', 'Error rate'), Ui::column('active', 'Active', 'bool'),
        ];
    }

    protected function cells(Model $r): array
    {
        $capabilities = '';

        try {
            $capabilities = implode(', ', app(ProviderRegistry::class)->for($r->code)->capabilities());
        } catch (Throwable) {
            $capabilities = 'No adapter installed';
        }

        return [
            'name' => $r->name, 'driver' => $r->driver, 'environment' => $r->environment, 'capabilities' => $capabilities,
            'connection' => $r->connection_status, 'last' => $r->last_success_at?->diffForHumans() ?? 'Never',
            'latency' => $r->request_count ? intdiv($r->total_response_ms, $r->request_count).' ms' : '-',
            'errors' => $r->request_count ? round($r->error_count * 100 / $r->request_count, 1).'%' : '-', 'active' => $r->is_active,
        ];
    }

    protected function fields(?Model $r): array
    {
        return [
            Ui::field('name', 'Supplier name', 'text', ['required' => true, 'default' => $r?->name]),
            Ui::field('code', 'Short code', 'text', ['required' => true, 'default' => $r?->code, 'help' => 'Do not change it once bookings exist.']),
            Ui::field('driver', 'Provider type', 'select', ['required' => true, 'default' => $r?->driver ?? 'mock', 'options' => Ui::choices(...array_keys(ProviderRegistry::DRIVERS))]),
            Ui::field('base_url', 'API base URL (from the supplier documentation)', 'text', ['default' => $r?->base_url]),
            Ui::field('auth_method', 'Authentication method', 'select', ['default' => $r?->auth_method, 'options' => Ui::choices('api_key', 'oauth2', 'basic')]),
            Ui::field('environment', 'Environment', 'select', ['required' => true, 'default' => $r?->environment ?? 'sandbox', 'options' => Ui::choices('sandbox', 'production')]),
            Ui::field('client_id', 'Client ID / key', 'password', ['help' => 'Blank keeps the stored value.']),
            Ui::field('client_secret', 'Client secret', 'password'),
            Ui::field('webhook_secret', 'Webhook signing secret', 'password'),
            Ui::field('payment_type', 'Duffel payment type', 'select', ['default' => $r?->credentials['payment_type'] ?? 'balance', 'options' => Ui::choices('balance', 'arc_bsp_cash'), 'help' => 'Only used by the Duffel driver.']),
            Ui::field('is_active', 'Active', 'checkbox', ['default' => $r?->is_active ?? false]),
        ];
    }

    protected function rules(?Model $r): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'alpha_dash', 'max:40', Rule::unique('suppliers')->ignore($r)],
            'driver' => ['required', Rule::in(array_keys(ProviderRegistry::DRIVERS))],
            'base_url' => ['nullable', 'url:https'],
            'auth_method' => ['nullable', 'in:api_key,oauth2,basic'],
            'environment' => ['required', 'in:sandbox,production'],
            'client_id' => ['nullable', 'string', 'max:500'],
            'client_secret' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:500'],
            'payment_type' => ['nullable', 'in:balance,arc_bsp_cash'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepare(array $data, Request $request, ?Model $record): array
    {
        $secrets = ['client_id', 'client_secret', 'webhook_secret', 'payment_type'];
        $new = array_filter(array_intersect_key($data, array_flip($secrets)));
        $data = array_diff_key($data, array_flip($secrets));

        if ($new !== []) {
            $data['credentials'] = [...($record?->credentials ?? []), ...$new];
        }

        return $data;
    }

    protected function rowActions(Model $record): array
    {
        return [Ui::action('Test connection', "/admin/suppliers/{$record->id}/test")];
    }

    public function test(Supplier $supplier, ProviderRegistry $providers): RedirectResponse
    {
        $started = microtime(true);

        try {
            $providers->for($supplier->code)->testConnection();
            $supplier->update(['connection_status' => 'connected']);
            $supplier->recordCall(true, (int) ((microtime(true) - $started) * 1000));
            Inertia::flash('toast', ['type' => 'success', 'message' => $supplier->driver === 'mock' ? 'Demo provider is available (it runs locally).' : 'Connection successful.']);
        } catch (Throwable $exception) {
            report($exception);
            $supplier->update(['connection_status' => 'failed']);
            $supplier->recordCall(false, (int) ((microtime(true) - $started) * 1000));
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Connection failed. See the application log.']);
        }

        AuditLogger::log('supplier.tested', $supplier->code);

        return back();
    }
}
