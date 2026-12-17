<?php

namespace App\Http\Controllers\Admin;

use App\Models\Agency;
use App\Models\Airline;
use App\Models\FeeRule;
use App\Models\Supplier;
use App\Support\Money;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class FeeRuleController extends CrudController
{
    protected function model(): string
    {
        return FeeRule::class;
    }

    protected function title(): string
    {
        return 'Service Fees';
    }

    protected function description(): string
    {
        return 'One rule applies per booking: agency beats airline, airline beats supplier, supplier beats global. The newest rule wins a tie. Past bookings keep their original fee.';
    }

    protected function path(): string
    {
        return '/admin/fees';
    }

    protected function columns(): array
    {
        return [Ui::column('name', 'Rule'), Ui::column('kind', 'Applies to'), Ui::column('scope', 'Scope'), Ui::column('value', 'Fee'), Ui::column('per', 'Per passenger', 'bool'), Ui::column('active', 'Active', 'bool')];
    }

    protected function cells(Model $r): array
    {
        $target = match ($r->scope) {
            'agency' => $r->agency?->name,
            'airline' => $r->airline_code,
            'supplier' => $r->supplier_code,
            default => null,
        };

        return [
            'name' => $r->name, 'kind' => $r->kind, 'scope' => ucfirst($r->scope).($target ? ": {$target}" : ''),
            'value' => $r->type === 'percentage' ? Money::format((int) $r->value).'%' : Money::format((int) $r->value, $r->currency),
            'per' => $r->per_passenger, 'active' => $r->is_active,
        ];
    }

    protected function fields(?Model $r): array
    {
        return [
            Ui::field('name', 'Rule name', 'text', ['required' => true, 'default' => $r?->name]),
            Ui::field('kind', 'Applies to', 'select', ['required' => true, 'default' => $r?->kind ?? 'booking', 'options' => Ui::choices('booking', 'cancellation', 'modification'), 'help' => 'Modification fees are stored for later: ticket changes are not built yet.']),
            Ui::field('scope', 'Scope', 'select', ['required' => true, 'default' => $r?->scope ?? 'global', 'options' => Ui::choices('global', 'agency', 'airline', 'supplier')]),
            Ui::field('agency_id', 'Agency (agency scope)', 'select', ['default' => $r?->agency_id, 'options' => Ui::options(Agency::orderBy('name')->pluck('name', 'id')->all())]),
            Ui::field('airline_code', 'Airline (airline scope)', 'select', ['default' => $r?->airline_code, 'options' => Ui::options(Airline::orderBy('name')->pluck('name', 'iata_code')->all())]),
            Ui::field('supplier_code', 'Supplier (supplier scope)', 'select', ['default' => $r?->supplier_code, 'options' => Ui::options(Supplier::pluck('name', 'code')->all())]),
            Ui::field('type', 'Type', 'select', ['required' => true, 'default' => $r?->type ?? 'fixed', 'options' => Ui::choices('fixed', 'percentage')]),
            Ui::field('amount', 'Amount or percent', 'text', ['required' => true, 'default' => $r ? str_replace(',', '', Money::format((int) $r->value)) : null]),
            Ui::field('currency', 'Currency (fixed fees)', 'select', ['required' => true, 'default' => $r?->currency ?? 'USD', 'options' => Ui::options(['USD' => 'USD', 'AFN' => 'AFN', 'AUD' => 'AUD'])]),
            Ui::field('per_passenger', 'Charge per passenger', 'checkbox', ['default' => $r?->per_passenger ?? false]),
            Ui::field('is_active', 'Active', 'checkbox', ['default' => $r?->is_active ?? true]),
        ];
    }

    protected function rules(?Model $r): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', 'in:booking,cancellation,modification'],
            'scope' => ['required', 'in:global,agency,airline,supplier'],
            'agency_id' => ['nullable', 'required_if:scope,agency', 'exists:agencies,id'],
            'airline_code' => ['nullable', 'required_if:scope,airline', 'string', 'max:3'],
            'supplier_code' => ['nullable', 'required_if:scope,supplier', 'exists:suppliers,code'],
            'type' => ['required', 'in:fixed,percentage'],
            'amount' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'currency' => ['required', 'in:USD,AFN,AUD'],
            'per_passenger' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepare(array $data, Request $request, ?Model $record): array
    {
        // "2.50" becomes 250: cents for fixed fees, basis points for percentages.
        $data['value'] = Money::parse($data['amount']);
        unset($data['amount']);

        return $data;
    }
}
