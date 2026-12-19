<?php

namespace App\Services;

use App\DTOs\FlightOffer;
use App\Models\Booking;
use App\Models\FeeRule;
use App\Support\FeeCalculator;

/**
 * Adds the platform service fee. Prices are only ever calculated here, on the server.
 *
 * Used when showing search results and again at booking time (BookingService), so the
 * price the agency pays is always the one recalculated by the server, never one from the browser.
 * All amounts are integers in minor units (e.g. cents).
 */
class FlightPricingService
{
    /**
     * Build the full price breakdown for an offer.
     *
     * @param  FlightOffer  $offer  the supplier's fare
     * @param  int|null  $agencyId  agency buying it (some fee rules apply to one agency only)
     * @return array{currency: string, fare: int, taxes: int, supplierFees: int, serviceFee: int, total: int, rule: ?array<string, mixed>}
     *         fare parts, our service fee, the grand total and the fee rule that was used
     */
    public function breakdown(FlightOffer $offer, ?int $agencyId): array
    {
        // Choose the most suitable active "booking" fee rule for this agency/airline/supplier/currency.
        $rule = FeeCalculator::pick($this->rules(), 'booking', [
            'agency_id' => $agencyId,
            'airline_code' => $offer->airlineCode,
            'supplier_code' => $offer->supplier,
            'currency' => $offer->currency,
        ]);
        // Turn the rule into a fee in minor units, based on what the supplier charges and how many passengers.
        $fee = FeeCalculator::amount($rule, $offer->supplierTotal(), $offer->passengers);

        // Total = what the supplier charges + our service fee. Both are integers, so no rounding errors.
        return [
            'currency' => $offer->currency,
            'fare' => $offer->fareMinor,
            'taxes' => $offer->taxesMinor,
            'supplierFees' => $offer->supplierFeesMinor,
            'serviceFee' => $fee,
            'total' => $offer->supplierTotal() + $fee,
            // Keep only a few safe fields of the rule as a snapshot stored on the booking.
            'rule' => $rule ? array_intersect_key($rule, array_flip(['id', 'name', 'scope', 'type', 'value', 'per_passenger'])) : null,
        ];
    }

    /**
     * Suggested fee when refunding or cancelling a booking.
     *
     * Used by the refund flow (RefundService) as a starting figure; staff can change it.
     *
     * @param  Booking  $booking  the booking being cancelled
     * @return int the fee in minor units (0 when no rule matches)
     */
    public function cancellationFee(Booking $booking): int
    {
        // Same idea as breakdown(), but looking for "cancellation" rules and using the booking's own data.
        $rule = FeeCalculator::pick($this->rules(), 'cancellation', [
            'agency_id' => $booking->agency_id,
            'airline_code' => $booking->airline_code,
            'supplier_code' => $booking->supplier_code,
            'currency' => $booking->currency,
        ]);

        // Passengers are counted from the database because the fee can be charged per passenger.
        return FeeCalculator::amount($rule, $booking->supplierTotal(), $booking->passengers()->count());
    }

    /**
     * Load all active fee rules as plain arrays.
     *
     * @return list<array<string, mixed>> the rules, each as an array of column values
     */
    private function rules(): array
    {
        // once(): load the rules a single time per request, even for many offers.
        return once(fn () => FeeRule::where('is_active', true)->get()->map->attributesToArray()->all());
    }
}
