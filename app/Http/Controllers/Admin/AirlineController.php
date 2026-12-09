<?php

namespace App\Http\Controllers\Admin;

use App\Models\Airline;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AirlineController extends CrudController
{
    protected function model(): string
    {
        return Airline::class;
    }

    protected function title(): string
    {
        return 'Airlines';
    }

    protected function path(): string
    {
        return '/admin/airlines';
    }

    protected function columns(): array
    {
        return [Ui::column('logo', '', 'image'), Ui::column('name', 'Airline'), Ui::column('iata', 'IATA'), Ui::column('icao', 'ICAO'), Ui::column('country', 'Country'), Ui::column('active', 'Active', 'bool')];
    }

    protected function cells(Model $r): array
    {
        return ['logo' => $r->logo_path, 'name' => $r->name, 'iata' => $r->iata_code, 'icao' => $r->icao_code, 'country' => $r->country, 'active' => $r->is_active];
    }

    protected function fields(?Model $r): array
    {
        return [
            Ui::field('name', 'Airline name', 'text', ['required' => true, 'default' => $r?->name]),
            Ui::field('iata_code', 'IATA code', 'text', ['required' => true, 'default' => $r?->iata_code]),
            Ui::field('icao_code', 'ICAO code', 'text', ['default' => $r?->icao_code]),
            Ui::field('country', 'Country', 'text', ['default' => $r?->country]),
            Ui::field('contact', 'Contact information', 'text', ['default' => $r?->contact]),
            Ui::field('logo', 'Logo', 'file'),
            Ui::field('is_active', 'Active', 'checkbox', ['default' => $r?->is_active ?? true]),
        ];
    }

    protected function rules(?Model $r): array
    {
        // Codes are saved in upper case, so check uniqueness the same way.
        request()->merge(['iata_code' => strtoupper((string) request('iata_code'))]);

        return [
            'name' => ['required', 'string', 'max:120'],
            'iata_code' => ['required', 'alpha_num', 'between:2,3', Rule::unique('airlines')->ignore($r)],
            'icao_code' => ['nullable', 'alpha_num', 'between:3,4'],
            'country' => ['nullable', 'string', 'max:80'],
            'contact' => ['nullable', 'string', 'max:200'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepare(array $data, Request $request, ?Model $record): array
    {
        unset($data['logo']);
        $data['iata_code'] = strtoupper($data['iata_code']);

        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store('logos', 'public');
        }

        return $data;
    }
}
