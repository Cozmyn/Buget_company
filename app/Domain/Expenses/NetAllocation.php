<?php
namespace App\Domain\Expenses;

/** Exact cumulative proportional distribution of net RON, preserving every ban.
 * Inputs are bounded by InvoiceMath::MAX_AMOUNT; no product of two monetary integers.
 */
final class NetAllocation
{
    private static function ratio(int $a,int $b,int $d): int {
        if($d===0) return 0;
        // Compute floor(a*b/d) and remainder by binary long multiplication.
        $q=0;$r=0;
        foreach(str_split(decbin($b)) as $bit) {
            $q*=2;$r*=2;
            if($bit==='1') $r+=$a;
            $q+=intdiv($r,$d);$r%=$d;
        }
        return $q+($r*2>=$d?1:0);
    }
    public static function apply(array $rows,int $net): array {
        usort($rows,fn($a,$b)=>[$a['year'],$a['month']]<=>[$b['year'],$b['month']]);
        $gross=array_sum(array_column($rows,'amount_minor'));
        if(!is_int($gross)||$gross>InvoiceMath::MAX_AMOUNT||$net<0||$net>$gross) throw new \InvalidArgumentException('Alocare netă invalidă.');
        $prefix=0;$previous=0;
        foreach($rows as &$row){
            $prefix+=$row['amount_minor'];$target=self::ratio($net,$prefix,$gross);
            $row['net_amount_minor']=$target-$previous;$previous=$target;
        }
        unset($row);
        return $rows;
    }
}
