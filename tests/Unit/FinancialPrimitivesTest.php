<?php
namespace Tests\Unit;
use App\Domain\Budget\ExpenseVariance;
use App\Support\MinorMoney;
use App\Support\Period;
use PHPUnit\Framework\TestCase;
final class FinancialPrimitivesTest extends TestCase
{
    public function test_exact_rounding_and_format(): void {
        self::assertSame(1250000,MinorMoney::fromDecimal('12500,00'));
        self::assertSame(1,MinorMoney::fromDecimal('0.005'));
        self::assertSame(1235,MinorMoney::fromDecimal('12.345'));
        self::assertSame(1234,MinorMoney::fromDecimal('12.344'));
        self::assertSame('12.500,00 lei',MinorMoney::format(1250000));
        self::assertSame('-300,01 lei',MinorMoney::format(-30001));
    }
    public function test_status_thresholds_and_zero_budget(): void {
        foreach([[10000,7999,'within'],[10000,8000,'warning'],[10000,10000,'warning'],[10000,10001,'overrun'],[0,0,'no_budget'],[0,30000,'overrun']] as [$p,$a,$status]) self::assertSame($status,(new ExpenseVariance($p,$a))->status());
        $v=new ExpenseVariance(1000000,1030000);
        self::assertSame(30000,$v->difference());
        self::assertSame(-30000,$v->remaining());
        self::assertSame(103.0,$v->utilization());
        self::assertNull((new ExpenseVariance(0,100))->utilization());
    }
    public function test_signed_net_amount_and_overflow(): void {
        self::assertSame(-20000,MinorMoney::signedTotal('-20000'));
        $v=new ExpenseVariance(100000,-20000);
        self::assertSame(-120000,$v->difference());
        self::assertSame(120000,$v->remaining());
        self::assertSame(-20.0,$v->utilization());
        self::assertSame('within',$v->status());
        $this->expectException(\OverflowException::class);
        new ExpenseVariance(PHP_INT_MAX,-1);
    }
    public function test_period_boundaries(): void {
        $p=new Period(2024,2);
        self::assertSame('2024-02-01',$p->start()->format('Y-m-d'));
        self::assertSame('2024-03-01',$p->endExclusive()->format('Y-m-d'));
        self::assertSame(range(1,12),(new Period(2026))->months());
    }
    public function test_ambiguous_input_rejected(): void {
        $this->expectException(\InvalidArgumentException::class);
        MinorMoney::fromDecimal('12.500,00');
    }
    public function test_overflow_rejected(): void {
        $this->expectException(\OverflowException::class);
        MinorMoney::fromDecimal('9999999999999999999999999');
    }
}
