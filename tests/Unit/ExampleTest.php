<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    public function test_money_is_formatted_in_hungarian_style(): void
    {
        $this->assertSame('1 234 567 Ft', Money::huf(1234567));
        $this->assertSame('0 Ft', Money::huf(null));
    }
}
