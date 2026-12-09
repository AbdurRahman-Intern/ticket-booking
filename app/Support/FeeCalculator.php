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
    private const RANK = ['agency' => 4, 'airline' => 3, 'supplier' => 2, 'global' => 1];

    /**
     * @param  list<array<string, mixed>>  $rules  rows of the fee_rules table
     * @param  array{agency_id: ?int, airline_code: string, supplier_code: string, currency: string}  $context
     * @return array<string, mixed>|null
     */
    public static function pick(array $rules, string $kind, array $context): ?array
    {
        $matches = array_filter($rules, function (array $rule) use ($kind, $context) {
            if ($rule['kind'] !== $kind || ! $rule['is_active']) {
                return false;
            }

            // A fixed amount only makes sense in its own currency.
            if ($rule['type'] === 'fixed' && $rule['currency'] !== $context['currency']) {
                return false;
            }

            return match ($rule['scope']) {
                'agency' => $context['agency_id'] !== null && (int) $rule['agency_id'] === $context['agency_id'],
                'airline' => $rule['airline_code'] === $context['airline_code'],
                'supplier' => $rule['supplier_code'] === $context['supplier_code'],
                default => true,
            };
        });

        usort($matches, fn ($a, $b) => [self::RANK[$b['scope']], $b['id']] <=> [self::RANK[$a['scope']], $a['id']]);

        return $matches[0] ?? null;
    }

    /**
     * Fixed rules store `value` in minor units; percentage rules store basis points.
     *
     * @param  array<string, mixed>|null  $rule
     */
    public static function amount(?array $rule, int $baseMinor, int $passengers): int
    {
        if ($rule === null) {
            return 0;
        }

        if ($rule['type'] === 'percentage') {
            return Money::percentage($baseMinor, (int) $rule['value']);
        }

        return (int) $rule['value'] * ($rule['per_passenger'] ? max(1, $passengers) : 1);
    }
}
