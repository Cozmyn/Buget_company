<?php
namespace Tests\Unit;
use App\Domain\Expenses\InvoiceMath;
use PHPUnit\Framework\TestCase;
final class InvoiceMathTest extends TestCase
{
    public function test_exact_rounding_and_distribution(): void {
        $line=InvoiceMath::line(['quantity'=>'1,25','unit_price'=>'10,01','vat'=>'19'],4166000);
        self::assertSame(1251,$line['subtotal_minor']);self::assertSame(238,$line['tax_minor']);
        self::assertSame(1489,$line['total_minor']);self::assertSame(6203,$line['ron_minor']);
        $spread=InvoiceMath::spread(10001,'2026-12',3);
        self::assertSame(['2026-12','2027-01','2027-02'],array_column($spread,'period'));
        self::assertSame(10001,array_sum(array_column(InvoiceMath::allocation(10001,$spread),'amount_minor')));
    }
}
