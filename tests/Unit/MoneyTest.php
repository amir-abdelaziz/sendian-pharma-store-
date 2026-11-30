<?php

namespace Tests\Unit;

use App\Support\Money;
use App\Support\Text;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    public function test_parses_and_formats_without_floating_point_error(): void
    {
        $this->assertSame(1250, Money::parse('12.50'));
        $this->assertSame(1250, Money::parse('12,50'));
        $this->assertSame(1250, Money::parse('١٢٫٥'));
        $this->assertSame(123456789, Money::parse('1,234,567.89'));
        $this->assertSame(10, Money::parse('0.1'));
        $this->assertSame(1900, Money::parse('19'));
        $this->assertSame('12.50', Money::toDecimal(1250));
        $this->assertSame('0.05', Money::toDecimal(5));
        $this->assertSame('-0.05', Money::toDecimal(-5));
        $this->assertSame('1,234.50 XTS', Money::format(123450));
        foreach (['', 'abc', '1.234', '-5', '1e3', '12.5.0'] as $bad) {
            $this->assertNull(Money::tryParse($bad), "should reject [$bad]");
        }
    }

    public function test_tax_rounds_half_up_to_the_minor_unit(): void
    {
        $this->assertSame(150, Money::percentage(1000, 1500));
        $this->assertSame(2, Money::percentage(10, 1500));   // 1.5 → 2
        $this->assertSame(1, Money::percentage(9, 1500));    // 1.35 → 1
        $this->assertSame(0, Money::percentage(3, 1500));    // 0.45 → 0
        $this->assertSame(1, Money::percentage(4, 1250));    // 0.5 → 1
        $this->assertSame(0, Money::percentage(1234, 0));
    }

    public function test_zero_decimal_currencies_are_supported(): void
    {
        config(['sendian.currency_decimals' => 0]);
        $this->assertSame(1500, Money::parse('1500'));
        $this->assertSame('1500', Money::toDecimal(1500));
        $this->assertNull(Money::tryParse('15.5'));
    }

    public function test_reference_names_normalise_consistently_and_exports_are_formula_safe(): void
    {
        $this->assertSame(Text::normalize('  Example   PHARMA co '), Text::normalize('example pharma Co'));
        $this->assertSame(Text::normalize('أدوية الشِّفاء'), Text::normalize('ادويه الشفاء'));
        $this->assertSame("'=SUM(A1)", Text::spreadsheetSafe('=SUM(A1)'));
        $this->assertSame("'+966", Text::spreadsheetSafe('+966'));
        $this->assertSame("'@cmd", Text::spreadsheetSafe('@cmd'));
        $this->assertSame('Plain', Text::spreadsheetSafe('Plain'));
        $this->assertSame(15, Text::spreadsheetSafe(15));
    }
}
