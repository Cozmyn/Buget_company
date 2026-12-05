<?php
namespace App\Domain\Budget;

use App\Support\MinorMoney;
use Illuminate\Validation\ValidationException;

final class BudgetAmounts
{
    // An explicit bound also keeps browser integer totals precise for a full grid.
    public const MAX_CELL=999999999999; // 9,999,999,999.99 RON
    public static function parse(mixed $value,int $maximum=self::MAX_CELL): int {
        if($value===null) return 0;
        if(!is_string($value) && !is_int($value)) throw ValidationException::withMessages(['budget'=>'Suma nu este validă.']);
        $value=trim((string)$value);
        if($value==='') return 0;
        // Accept Romanian grouped numbers only when the decimal comma is explicit.
        if(preg_match('/\A[0-9]{1,3}(?:\.[0-9]{3})+,[0-9]+\z/',$value)) $value=str_replace('.','',$value);
        try { $amount=MinorMoney::fromDecimal($value); }
        catch(\InvalidArgumentException|\OverflowException) { throw ValidationException::withMessages(['budget'=>'Introdu sume pozitive în lei, de exemplu 1250,50.']); }
        if($amount>$maximum) throw ValidationException::withMessages(['budget'=>'Suma depășește limita permisă.']);
        return $amount;
    }
    public static function input(int $amount): string {
        return $amount===0?'':str_replace('.','',str_replace(' lei','',MinorMoney::format($amount)));
    }
    public static function spread(int $annual,array $fixed): array {
        $fixedTotal=0;
        foreach($fixed as $month=>$amount) {
            if((int)$month<1 || (int)$month>12 || $amount<0) throw new \InvalidArgumentException('Lună închisă invalidă.');
            $fixedTotal=MinorMoney::signedTotal($fixedTotal+$amount);
        }
        $open=array_values(array_diff(range(1,12),array_map('intval',array_keys($fixed))));
        $remaining=$annual-$fixedTotal;
        if(!$open) throw ValidationException::withMessages(['budget'=>'Toate cele 12 luni sunt închise. Redeschide cel puțin o lună pentru distribuire.']);
        if($remaining<0) throw ValidationException::withMessages(['budget'=>'Totalul anual nu acoperă lunile închise sau toate lunile sunt închise.']);
        $result=$fixed;
        if($open){
            $part=intdiv($remaining,count($open)); $remainder=$remaining%count($open);
            foreach($open as $i=>$month) $result[$month]=$part+($i<$remainder?1:0);
        }
        ksort($result);
        foreach($result as $amount) if($amount>self::MAX_CELL) throw ValidationException::withMessages(['budget'=>'Distribuția depășește limita unei celule.']);
        return $result;
    }
}
