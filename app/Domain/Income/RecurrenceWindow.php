<?php
namespace App\Domain\Income;

use App\Support\Period;
use App\Models\Income;
use Illuminate\Validation\ValidationException;

final class RecurrenceWindow
{
    public const FUTURE_MONTHS=2;
    public function min(): string {return now()->startOfMonth()->format('Y-m');}
    public function max(): string {return now()->startOfMonth()->addMonthsNoOverflow(self::FUTURE_MONTHS)->format('Y-m');}
    public function firstFor(Income $income): string {
        return max($this->min(),$income->date->copy()->startOfMonth()->addMonthNoOverflow()->format('Y-m'));
    }
    public function validate(Income $source,Period $period): void {
        if($period->month===null)throw ValidationException::withMessages(['recurrenceMonth'=>'Selectează o lună pentru generare.']);
        $month=$period->start()->format('Y-m');
        if($month<$this->min()||$month>$this->max())
            throw ValidationException::withMessages(['recurrenceMonth'=>'Poți genera numai luna curentă și următoarele două luni ('.$this->min().' – '.$this->max().').']);
        if($month<$this->firstFor($source))
            throw ValidationException::withMessages(['recurrenceMonth'=>'Luna recurentă trebuie să fie ulterioară documentului sursă.']);
    }
}
