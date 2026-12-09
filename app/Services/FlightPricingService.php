<?php

namespace App\Services;

use App\DTOs\FlightOffer;
use App\Models\Booking;
use App\Models\FeeRule;
use App\Support\FeeCalculator;

/** Adds the platform service fee. Prices are only ever calculated here, on the server. */
class FlightPricingService
{
    /** @return array{currency: string, fare: int, taxes: int, supplierFees: int, serviceFee: int, total: int, rule: ?array<string, mixed>} */
    public function breakdown(FlightOffer $offer, ?int $agencyId): array
    {
        $rule = FeeCalculator::pick($this->rules(), 'booking', [
            'agency_id' => $agencyId,
            'airline_code' => $offer->airlineCode,
            'supplier_code' => $offer->supplier,
            'currency' => $offer->currency,
        ]);
        $fee = FeeCalculator::amount($rule, $offer->supplierTotal(), $offer->passengers);

        return [
            'currency' => $offer->currency,
            'fare' => $offer->fareMinor,
            'taxes' => $offer->taxesMinor,
            'supplierFees' => $offer->supplierFeesMinor,
            'serviceFee' => $fee,
            'total' => $offer->supplierTotal() + $fee,
            'rule' => $rule ? array_intersect_key($rule, array_flip(['id', 'name', 'scope', 'type', 'value', 'per_passenger'])) : null,
        ];
    }

    /** Suggested fee when refunding or cancelling a booking. */
    public function cancellationFee(Booking $booking): int
    {
        $rule = FeeCalculator::pick($this->rules(), 'cancellation', [
            'agency_id' => $booking->agency_id,
            'airline_code' => $booking->airline_code,
            'supplier_code' => $booking->supplier_code,
            'currency' => $booking->currency,
        ]);

        return FeeCalculator::amount($rule, $booking->supplierTotal(), $booking->passengers()->count());
    }

    /** @return list<array<string, mixed>> */
    private function rules(): array
    {
        // once(): load the rules a single time per request, even for many offers.
        return once(fn () => FeeRule::where('is_active', true)->get()->map->attributesToArray()->all());
    }
}
