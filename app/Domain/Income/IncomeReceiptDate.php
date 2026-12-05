<?php
namespace App\Domain\Income;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Calendar dates in the configured company application timezone. */
final class IncomeReceiptDate
{
    public static function validate(string $document,?string $receipt): void {
        if($receipt===null||$receipt==='')return;
        Validator::make(['received_date'=>$receipt],['received_date'=>['required','date_format:Y-m-d']],[
            'received_date.date_format'=>'Data încasării/regularizării trebuie să fie o dată calendaristică validă.',
        ])->validate();
        if((int)substr($receipt,0,4)<2000||(int)substr($receipt,0,4)>2100)throw ValidationException::withMessages(['received_date'=>'Data trebuie să fie între anii 2000 și 2100.']);
        if($receipt<$document)throw ValidationException::withMessages(['received_date'=>'Data încasării/regularizării nu poate fi anterioară datei documentului.']);
        if($receipt>now()->toDateString())throw ValidationException::withMessages(['received_date'=>'Data încasării/regularizării nu poate fi în viitor.']);
    }
}
