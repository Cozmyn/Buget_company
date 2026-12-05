<?php
namespace App\Support;

use InvalidArgumentException;
use OverflowException;

/** Non-negative amounts, in integer bani. No float arithmetic on persisted money. */
final class MinorMoney
{
    public static function fromDecimal(string $value): int
    {
        if (!preg_match('/\A([0-9]+)(?:[.,]([0-9]+))?\z/', trim($value), $m)) {
            throw new InvalidArgumentException('Introdu o sumă pozitivă, fără separatori de mii.');
        }
        $fraction=$m[2]??'';
        $digits=ltrim($m[1].str_pad(substr($fraction,0,2),2,'0'),'0');
        $minor=self::total($digits===''?'0':$digits);
        if (isset($fraction[2]) && $fraction[2]>='5') {
            if ($minor===PHP_INT_MAX) throw new OverflowException('Suma este prea mare.');
            ++$minor;
        }
        return $minor;
    }

    /** MySQL SUM(BIGINT) may be a decimal string. Reject overflow or imprecise floats. */
    public static function total(mixed $value): int
    {
        if (is_int($value) && $value>=0) return $value;
        if (!is_string($value) || !preg_match('/\A[0-9]+\z/',$value)) {
            throw new InvalidArgumentException('Suma în bani nu este validă.');
        }
        $value=ltrim($value,'0')?:'0';
        $max=(string)PHP_INT_MAX;
        if (strlen($value)>strlen($max) || (strlen($value)===strlen($max) && strcmp($value,$max)>0)) {
            throw new OverflowException('Suma este prea mare.');
        }
        return (int)$value;
    }

    /** Signed aggregate, with a symmetric integer range to keep negation safe. */
    public static function signedTotal(mixed $value): int {
        if (is_int($value)) {
            if ($value===PHP_INT_MIN) throw new OverflowException('Suma este prea mare.');
            return $value;
        }
        if (!is_string($value) || !preg_match('/\\A-?[0-9]+\\z/',$value)) {
            throw new InvalidArgumentException('Suma în bani nu este validă.');
        }
        return str_starts_with($value,'-')?-self::total(substr($value,1)):self::total($value);
    }

    public static function subtract(int $left,int $right): int {
        $difference=$left-$right;
        if(!is_int($difference) || $difference===PHP_INT_MIN) throw new OverflowException('Diferența depășește limita numerică.');
        return $difference;
    }

    public static function format(int $minor): string
    {
        $raw=(string)$minor;
        $negative=str_starts_with($raw,'-');
        $digits=str_pad(ltrim($raw,'-'),3,'0',STR_PAD_LEFT);
        $whole=substr($digits,0,-2);
        $whole=preg_replace('/\B(?=(\d{3})+(?!\d))/','.',$whole);
        return ($negative?'-':'').$whole.','.substr($digits,-2).' lei';
    }
}
