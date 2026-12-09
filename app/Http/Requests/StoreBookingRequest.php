<?php

namespace App\Http\Requests;

use App\Services\FlightSearchService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('bookings.create');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $name = 'regex:/^[A-Za-z][A-Za-z \'\-]*$/';

        return [
            'offer_id' => ['required', 'string', 'max:80'],
            'idempotency_key' => ['required', 'uuid'],
            'expected_total' => ['required', 'integer', 'min:0'],
            'issue_now' => ['boolean'],
            'contact_email' => ['required', 'email'],
            'contact_phone' => ['required', 'string', 'max:40'],
            'passengers' => ['required', 'array', 'min:1', 'max:13'],
            'passengers.*.type' => ['required', 'in:adult,child,infant'],
            'passengers.*.title' => ['required', 'in:Mr,Mrs,Ms,Mstr,Miss'],
            'passengers.*.first_name' => ['required', 'max:60', $name],
            'passengers.*.middle_name' => ['nullable', 'max:60', $name],
            'passengers.*.last_name' => ['required', 'max:60', $name],
            'passengers.*.gender' => ['required', 'in:male,female'],
            'passengers.*.date_of_birth' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'passengers.*.nationality' => ['required', 'string', 'max:60'],
            'passengers.*.passport_number' => ['required', 'alpha_num', 'between:5,20'],
            'passengers.*.passport_country' => ['required', 'string', 'max:60'],
            'passengers.*.passport_expiry' => ['required', 'date_format:Y-m-d', 'after:today'],
        ];
    }

    /** Age and passport checks that depend on the travel date. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $cached = app(FlightSearchService::class)->find((string) $this->input('offer_id'));

            if (! $cached || $validator->errors()->isNotEmpty()) {
                return;
            }

            $slices = $cached['offer']->slices;
            $departure = Carbon::parse($slices[0]['departAt']);
            $lastArrival = Carbon::parse(end($slices)['arriveAt']);

            foreach ($this->input('passengers') as $i => $p) {
                $age = (int) Carbon::parse($p['date_of_birth'])->diffInYears($departure);
                $ok = match ($p['type']) {
                    'adult' => $age >= 12,
                    'child' => $age >= 2 && $age < 12,
                    default => $age < 2,
                };

                if (! $ok) {
                    $validator->errors()->add("passengers.$i.date_of_birth", "This date of birth does not fit a {$p['type']} fare.");
                }

                if (Carbon::parse($p['passport_expiry'])->lte($lastArrival)) {
                    $validator->errors()->add("passengers.$i.passport_expiry", 'The passport expires before the trip ends.');
                }
            }
        }];
    }
}
