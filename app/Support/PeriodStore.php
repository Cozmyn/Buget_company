<?php
namespace App\Support;
final class PeriodStore
{
    public function current(): Period {
        $year=session('period.year',now()->year);
        $month=session('period.month');
        try {
            return new Period((int)$year, $month===null || $month==='all'?null:(int)$month);
        } catch (\InvalidArgumentException) {
            return new Period(now()->year);
        }
    }
    public function save(Period $period): void {
        session(['period.year'=>$period->year,'period.month'=>$period->month]);
    }
}
