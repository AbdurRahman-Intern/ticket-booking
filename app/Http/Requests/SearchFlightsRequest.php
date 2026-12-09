<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SearchFlightsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // public access is checked in the controller
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $airport = ['string', 'size:3', 'exists:airports,iata_code'];
        $date = ['date_format:Y-m-d', 'after_or_equal:today'];
        $multi = $this->input('trip_type') === 'multi_city';

        return [
            'trip_type' => ['required', 'in:one_way,round_trip,multi_city'],
            'origin' => [$multi ? 'nullable' : 'required', ...$airport],
            'destination' => [$multi ? 'nullable' : 'required', 'different:origin', ...$airport],
            'depart_date' => [$multi ? 'nullable' : 'required', ...$date],
            'return_date' => ['nullable', 'required_if:trip_type,round_trip', 'date_format:Y-m-d', 'after_or_equal:depart_date'],
            'legs' => [$multi ? 'required' : 'nullable', 'array', 'min:2', 'max:5'],
            'legs.*.origin' => ['required', ...$airport],
            'legs.*.destination' => ['required', ...$airport],
            'legs.*.date' => ['required', ...$date],
            'adults' => ['required', 'integer', 'between:1,9'],
            'children' => ['nullable', 'integer', 'between:0,8'],
            'infants' => ['nullable', 'integer', 'between:0,4'],
            'cabin' => ['required', 'in:economy,premium_economy,business,first'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ((int) $this->input('adults') + (int) $this->input('children') > 9) {
                $validator->errors()->add('adults', 'A maximum of 9 seated passengers per search.');
            }
            if ((int) $this->input('infants') > (int) $this->input('adults')) {
                $validator->errors()->add('infants', 'Each infant needs an accompanying adult.');
            }
        }];
    }
}
