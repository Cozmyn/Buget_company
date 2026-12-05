<?php
namespace Tests\Unit;
use App\Domain\Expenses\{InvoiceMath,NetAllocation};
use PHPUnit\Framework\TestCase;

final class NetAllocationTest extends TestCase {
    public function test_net_allocation_preserves_exact_sum_in_large_amounts_and_rounding(): void {
        $gross=InvoiceMath::MAX_AMOUNT;
        $rows=[['year'=>2026,'month'=>2,'amount_minor'=>intdiv($gross,2)],['year'=>2026,'month'=>1,'amount_minor'=>$gross-intdiv($gross,2)]];
        $net=intdiv($gross*80,100);
        $result=NetAllocation::apply($rows,$net);
        self::assertSame($net,array_sum(array_column($result,'net_amount_minor')));
        self::assertSame(1,$result[0]['month']);
        foreach($result as $r){self::assertGreaterThanOrEqual(0,$r['net_amount_minor']);self::assertLessThanOrEqual($r['amount_minor'],$r['net_amount_minor']);}
        $tiny=NetAllocation::apply(array_map(fn($m)=>['year'=>2026,'month'=>$m,'amount_minor'=>1],[3,1,2]),2);
        self::assertSame([1,0,1],array_column($tiny,'net_amount_minor'));
        self::assertSame([0],array_column(NetAllocation::apply([['year'=>2026,'month'=>1,'amount_minor'=>0]],0),'net_amount_minor'));
    }
}
