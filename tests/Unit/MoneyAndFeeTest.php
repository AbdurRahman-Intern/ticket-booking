<?php

namespace Tests\Unit;

use App\Support\FeeCalculator;
use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyAndFeeTest extends TestCase
{
    private function rule(array $o): array
    {
        return [...['id' => 1, 'kind' => 'booking', 'scope' => 'global', 'agency_id' => null, 'airline_code' => null, 'supplier_code' => null, 'type' => 'fixed', 'value' => 500, 'currency' => 'USD', 'per_passenger' => false, 'is_active' => true], ...$o];
    }

    private array $context = ['agency_id' => 7, 'airline_code' => 'X1', 'supplier_code' => 'mock', 'currency' => 'USD'];

    public function test_money_is_parsed_without_floats(): void
    {
        $this->assertSame(25000, Money::parse('250'));
        $this->assertSame(125050, Money::parse('1,250.5'));
        $this->assertSame(10, Money::parse('0.10'));
        $this->assertSame('1,250.50', Money::format(125050));
        $this->assertSame('-0.05', Money::format(-5));
    }

    public function test_invalid_amounts_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::parse('12.345');
    }

    public function test_percentage_rounds_half_up(): void
    {
        $this->assertSame(3, Money::percentage(100, 250)); // 2.5 -> 3
        $this->assertSame(1250, Money::percentage(25000, 500));
    }

    public function test_the_documented_example(): void
    {
        $fee = FeeCalculator::amount(FeeCalculator::pick([$this->rule([])], 'booking', $this->context), 25000, 1);

        $this->assertSame(25500, 25000 + $fee);
        $this->assertSame(474500, 500000 - 25500);
    }

    public function test_rule_priority_is_agency_airline_supplier_global(): void
    {
        $rules = [
            $this->rule(['id' => 1]),
            $this->rule(['id' => 2, 'scope' => 'supplier', 'supplier_code' => 'mock']),
            $this->rule(['id' => 3, 'scope' => 'airline', 'airline_code' => 'X1']),
            $this->rule(['id' => 4, 'scope' => 'agency', 'agency_id' => 7]),
        ];

        foreach ([4, 3, 2, 1] as $expected) {
            $this->assertSame($expected, FeeCalculator::pick($rules, 'booking', $this->context)['id']);
            array_pop($rules);
        }
    }

    public function test_per_passenger_and_currency_rules(): void
    {
        $this->assertSame(1500, FeeCalculator::amount($this->rule(['per_passenger' => true]), 100, 3));
        $this->assertNull(FeeCalculator::pick([$this->rule(['currency' => 'AFN'])], 'booking', $this->context));
        $this->assertNull(FeeCalculator::pick([$this->rule(['is_active' => false])], 'booking', $this->context));
    }
}
