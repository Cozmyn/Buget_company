<?php
namespace App\Domain\Expenses;

use App\Support\MinorMoney;
use Illuminate\Validation\ValidationException;

final class InvoiceMath
{
    public const CURRENCIES=['RON','EUR','USD','GBP','CHF'];
    public const MAX_AMOUNT=999999999999; // minor units, per document
    public static function money(mixed $value): int {
        if(!is_string($value)&&!is_int($value)) self::fail('Introdu o sumă validă.');
        $v=trim((string)$value);
        if(preg_match('/\A[0-9]{1,3}(?:\.[0-9]{3})+,[0-9]+\z/',$v)) $v=str_replace('.','',$v);
        try {$amount=MinorMoney::fromDecimal($v);} catch(\Throwable) {self::fail('Introdu o sumă pozitivă, de exemplu 1250,50.');}
        if($amount>self::MAX_AMOUNT) self::fail('Suma depășește limita documentului.');
        return $amount;
    }
    public static function scaled(mixed $value,int $digits,int $max): int {
        if(!is_string($value)&&!is_int($value)) self::fail('Număr invalid.');
        if(!preg_match('/\A([0-9]+)(?:[.,]([0-9]{1,'.$digits.'}))?\z/',trim((string)$value),$m)) self::fail('Număr invalid sau prea multe zecimale.');
        try {$n=MinorMoney::total(ltrim($m[1].str_pad($m[2]??'',$digits,'0'),'0')?:'0');}
        catch(\Throwable){self::fail('Număr prea mare.');}
        if($n>$max) self::fail('Număr prea mare.');
        return $n;
    }
    // Exact half-up with bounded integer multiplication; no floating-point money.
    public static function multiply(int $amount,int $factor,int $divisor): int {
        if($amount<0||$factor<0||$divisor<=0) self::fail('Calcul invalid.');
        $q=intdiv($amount,$divisor);$r=$amount%$divisor;
        if($factor && ($q>intdiv(PHP_INT_MAX,$factor) || $r>intdiv(PHP_INT_MAX-intdiv($divisor,2),$factor))) self::fail('Calculul depășește limita numerică.');
        $whole=$q*$factor;$fraction=intdiv($r*$factor+intdiv($divisor,2),$divisor);
        if($whole>PHP_INT_MAX-$fraction) self::fail('Calculul depășește limita numerică.');
        return $whole+$fraction;
    }
    public static function validateRate(string $currency,int $micros): void {
        if(!in_array($currency,self::CURRENCIES,true)||$micros<1||$micros>1000000000||($currency==='RON'&&$micros!==1000000)) self::fail('Monedă sau curs valutar invalid.');
    }
    public static function rate(string $currency,mixed $value): int {
        $rate=self::scaled($value,6,1000000000);
        self::validateRate($currency,$rate);
        return $rate;
    }
    public static function ron(int $minor,int $rate): int {return self::multiply($minor,$rate,1000000);}
    public static function line(array $input,int $rate): array {
        $quantity=self::scaled($input['quantity']??'',4,10000000000);
        if($quantity<1) self::fail('Cantitatea trebuie să fie pozitivă.');
        $unit=self::money($input['unit_price']??'');
        $vat=self::scaled($input['vat']??'',2,10000);
        $subtotal=self::multiply($unit,$quantity,10000);
        $tax=self::multiply($subtotal,$vat,10000);
        $total=$subtotal+$tax;
        if(!is_int($total)||$total>self::MAX_AMOUNT) self::fail('Totalul liniei depășește limita documentului.');
        $quantityText=intdiv($quantity,10000).'.'.str_pad((string)($quantity%10000),4,'0',STR_PAD_LEFT);
        return ['quantity'=>$quantityText,'unit_price_minor'=>$unit,'vat_basis_points'=>$vat,'subtotal_minor'=>$subtotal,'tax_minor'=>$tax,'total_minor'=>$total,'ron_minor'=>self::ron($total,$rate)];
    }
    public static function allocation(int $amount,array $rows): array {
        if(!$rows||count($rows)>60) self::fail('Adaugă între 1 și 60 alocări pentru fiecare linie.');
        $result=[];$seen=[];$sum=0;
        foreach($rows as $row){
            if(!is_array($row)||!preg_match('/\A(20[0-9]{2}|2100)-(0[1-9]|1[0-2])\z/',(string)($row['period']??''),$m)) self::fail('Luna alocării este invalidă.');
            $key=$m[1].'-'.$m[2];if(isset($seen[$key])) self::fail('O lună apare de mai multe ori pe aceeași linie.');
            $seen[$key]=true;$n=self::money($row['amount']??'');$sum+=$n;
            $result[]=['year'=>(int)$m[1],'month'=>(int)$m[2],'amount_minor'=>$n];
        }
        if($sum!==$amount) self::fail('Suma alocărilor trebuie să coincidă exact cu totalul liniei în RON.');
        return $result;
    }
    public static function spread(int $amount,string $start,int $count): array {
        if($count<1||$count>60||!preg_match('/\A(20[0-9]{2}|2100)-(0[1-9]|1[0-2])\z/',$start)) self::fail('Alege o perioadă validă și 1–60 luni.');
        $date=new \DateTimeImmutable($start.'-01');
        $rows=[];$part=intdiv($amount,$count);$remainder=$amount%$count;
        for($i=0;$i<$count;$i++){
            $period=$date->modify("+$i months")->format('Y-m');
            if((int)substr($period,0,4)>2100) self::fail('Perioada depășește anul 2100.');
            $rows[]=['period'=>$period,'amount'=>self::input($part+($i<$remainder?1:0))];
        }
        return $rows;
    }
    public static function input(int $n): string {return intdiv($n,100).','.str_pad((string)($n%100),2,'0',STR_PAD_LEFT);}
    private static function fail(string $message): never {throw ValidationException::withMessages(['finance'=>$message]);}
}
