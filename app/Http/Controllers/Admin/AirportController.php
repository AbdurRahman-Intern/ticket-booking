<?php

namespace App\Http\Controllers\Admin;

use App\Models\Airport;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AirportController extends CrudController
{
    protected function model(): string
    {
        return Airport::class;
    }

    protected function title(): string
    {
        return 'Airports';
    }

    protected function path(): string
    {
        return '/admin/airports';
    }

    protected function columns(): array
    {
        return [Ui::column('iata', 'IATA'), Ui::column('name', 'Airport'), Ui::column('city', 'City'), Ui::column('country', 'Country')];
    }

    protected function cells(Model $r): array
    {
        return ['iata' => $r->iata_code, 'name' => $r->name, 'city' => $r->city, 'country' => $r->country];
    }

    protected function fields(?Model $r): array
    {
        return array_map(
            fn ($name, $label) => Ui::field($name, $label, 'text', ['required' => true, 'default' => $r?->{$name}]),
            ['iata_code', 'name', 'city', 'country'],
            ['IATA code', 'Airport name', 'City', 'Country'],
        );
    }

    protected function rules(?Model $r): array
    {
        // Codes are saved in upper case, so check uniqueness the same way.
        request()->merge(['iata_code' => strtoupper((string) request('iata_code'))]);

        return [
            'iata_code' => ['required', 'alpha', 'size:3', Rule::unique('airports')->ignore($r)],
            'name' => ['required', 'string', 'max:150'],
            'city' => ['required', 'string', 'max:80'],
            'country' => ['required', 'string', 'max:80'],
        ];
    }

    protected function prepare(array $data, Request $request, ?Model $record): array
    {
        return [...$data, 'iata_code' => strtoupper($data['iata_code'])];
    }
}
