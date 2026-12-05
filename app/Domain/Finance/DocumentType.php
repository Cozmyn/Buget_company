<?php
namespace App\Domain\Finance;
enum DocumentType: string
{
    case Normal='normal';
    case Storno='storno';
    public function sign(): int { return $this===self::Storno?-1:1; }
    public static function signedAmountSql(string $amount,string $type,?string $tax=null): string {
        // Only static, developer-owned column names may be supplied. Decimal cast avoids
        // MySQL unsigned subtraction errors and preserves integral amounts on SQLite.
        foreach(array_filter([$amount,$type,$tax]) as $column) {
            if(!preg_match('/\A[a-z_]+\.[a-z_]+\z/',$column)) throw new \InvalidArgumentException('Invalid SQL column.');
        }
        $value="CAST($amount AS DECIMAL(20,0))";
        if($tax!==null) $value="($value - CAST($tax AS DECIMAL(20,0)))";
        return "CASE WHEN $type = 'storno' THEN -($value) ELSE $value END";
    }
}
