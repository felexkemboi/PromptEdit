<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_from_dollars_handles_small_values(): void
    {
        $this->assertSame(1_000_000, Money::fromDollars('1.00'));
        $this->assertSame(1, Money::fromDollars('0.000001'));
        $this->assertSame(123_456, Money::fromDollars('0.123456'));
    }

    public function test_to_dollars_round_trips(): void
    {
        $this->assertSame('0.123456', Money::toDollars(123_456));
        $this->assertSame('1.000000', Money::toDollars(1_000_000));
    }

    public function test_markup_rounds_up(): void
    {
        // 25% of 7 micros = 1.75 → total 8.75 → ceil 9
        $this->assertSame(9, Money::applyMarkup(7, 25));
        // 25% of 4 = 1 → exactly 5
        $this->assertSame(5, Money::applyMarkup(4, 25));
        // Zero stays zero
        $this->assertSame(0, Money::applyMarkup(0, 25));
    }

    public function test_from_tokens_rounds_up(): void
    {
        // 1000 tokens at $0.001/1k = $0.001 = 1000 micros
        $this->assertSame(1000, Money::fromTokens(1000, '0.001'));
        // 1 token at $0.001/1k = $0.000001 = 1 micro exactly
        $this->assertSame(1, Money::fromTokens(1, '0.001'));
        // 1 token at $0.0001/1k = $0.0000001 = 0.1 micros → ceil 1
        $this->assertSame(1, Money::fromTokens(1, '0.0001'));
    }
}
