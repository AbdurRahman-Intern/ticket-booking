<?php

namespace App\Support;

/**
 * Pure fee logic (no database), so it is easy to read and test.
 *
 * PRIORITY when several active rules match: agency > airline > supplier > global.
 * Inside the same level the newest rule (highest id) wins. Exactly ONE rule applies.
 */
final class FeeCalculator
{
    /** Higher number = more specific rule = wins. */
    private const RANK = ['agency' => 4, 'airline' => 3, 'supplier' => 2, 'global' => 1];

    /**
     * Choose the single fee rule that applies to a booking or cancellation.
     *
     * @param  string  $kind  'booking' or 'cancellation'
     * @param  list<array<string, mixed>>  $rules  rows of the fee_rules table
     * @param  array{agency_id: ?int, airline_code: string, supplier_code: string, currency: string}  $context
     * @return array<string, mixed>|null
     */
    public static function pick(array $rules, string $kind, array $context): ?array
    {
        // Keep only the rules that fit this situation.
        $matches = array_filter($rules, function (array $rule) use ($kind, $context) {
            // Wrong kind of rule or switched off.
            if ($rule['kind'] !== $kind || ! $rule['is_active']) {
                return false;
            }

            // A fixed amount only makes sense in its own currency.
            if ($rule['type'] === 'fixed' && $rule['currency'] !== $context['currency']) {
                return false;
            }

            // Does the rule's scope match? Agency rules need the same agency, airline rules the same
            // airline, supplier rules the same supplier; a global rule matches everything.
            return match ($rule['scope']) {
                'agency' => $context['agency_id'] !== null && (int) $rule['agency_id'] === $context['agency_id'],
                'airline' => $rule['airline_code'] === $context['airline_code'],
                'supplier' => $rule['supplier_code'] === $context['supplier_code'],
                default => true,
            };
        });

        // Sort best first: highest scope rank, then highest id (newest). Comparing two arrays with <=>
        // checks the first item, then the second. $b is on the left so the order is descending.
        usort($matches, fn ($a, $b) => [self::RANK[$b['scope']], $b['id']] <=> [self::RANK[$a['scope']], $a['id']]);

        // The first one wins; null when nothing matched (then no fee is charged).
        return $matches[0] ?? null;
    }

    /**
     * Work out the fee in minor units for a chosen rule.
     *
     * Fixed rules store `value` in minor units; percentage rules store basis points.
     *
     * @param  int  $baseMinor  the amount a percentage is taken from (the supplier total)
     * @param  int  $passengers  number of passengers, used when the rule is per passenger
     * @param  array<string, mixed>|null  $rule
     */
    public static function amount(?array $rule, int $baseMinor, int $passengers): int
    {
        // No rule means no fee.
        if ($rule === null) {
            return 0;
        }

        // Percentage of the base amount (integer maths, rounded half-up).
        if ($rule['type'] === 'percentage') {
            return Money::percentage($baseMinor, (int) $rule['value']);
        }

        // Fixed fee, multiplied by the passenger count for per-passenger rules (at least 1).
        return (int) $rule['value'] * ($rule['per_passenger'] ? max(1, $passengers) : 1);
    }
}
