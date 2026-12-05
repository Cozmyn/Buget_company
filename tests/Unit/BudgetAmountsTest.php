<?php
namespace Tests\Unit;
use App\Domain\Budget\BudgetAmounts;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;
final class BudgetAmountsTest extends TestCase
{
    public function test_decimal_values_and_even_distribution_preserve_bani(): void {
        self::assertSame(1250050,BudgetAmounts::parse('12.500,50'));
        self::assertSame(1,BudgetAmounts::parse('0,005'));
        self::assertSame(0,BudgetAmounts::parse(null));
        self::assertSame('12500,50',BudgetAmounts::input(1250050));
        $r=BudgetAmounts::spread(120001,[]);
        self::assertSame(120001,array_sum($r));
        self::assertSame(10001,$r[1]);
        self::assertSame(10000,$r[12]);
    }
    public function test_maximum_annual_row_fits_signed_bigint(): void {
        $max=BudgetAmounts::MAX_CELL;
        self::assertIsInt($max*12);
        self::assertLessThan(PHP_INT_MAX,$max*12);
        self::assertSame($max*12,array_sum(BudgetAmounts::spread($max*12,[])));
    }
}
