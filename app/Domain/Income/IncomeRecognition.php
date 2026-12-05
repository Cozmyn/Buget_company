<?php
namespace App\Domain\Income;

use App\Models\{Company,Income};
use App\Support\{CompanyContext,Period};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use LogicException;

/** The selected company rule is the single source of truth for all income periods. */
final class IncomeRecognition
{
    public const REALIZED_STATUSES=['finalized','partially_paid','paid','received'];
    public function dateColumn(): string {
        return match(app(\App\Domain\Finance\CompanyFinanceRules::class)->current()['recognition']) {
            'invoice_date'=>'date',
            'received_date'=>'received_date',
            default=>throw new LogicException('Regulă de recunoaștere a veniturilor invalidă.'),
        };
    }

    public function periodFor(Income $income): ?Period {
        Gate::authorize('view',$income);
        $date=$income->getAttribute($this->dateColumn());
        return $date===null?null:new Period((int)$date->format('Y'),(int)$date->format('n'));
    }

    /** Status and own date, never the date of the original document. */
    public function explanation(Income $income): string {
        Gate::authorize('view',$income);
        if(!in_array($income->status,self::REALIZED_STATUSES,true))return 'Drafturile și documentele anulate nu intră în realizat.';
        $cash=$this->dateColumn()==='received_date';$credit=$income->document_type==='storno';
        if($cash&&$credit){
            if(!$income->received_date)return 'Storno fără regularizare: nu reduce realizatul până la data restituirii sau compensării efective. Data originalului nu se preia automat.';
            return 'Storno recunoscut negativ la propria dată de restituire sau compensare efectivă, independent de perioada originalului.';
        }
        if($cash&&!$income->received_date)return 'Document neîncasat: nu intră în realizat până la înregistrarea încasării efective.';
        return $credit?'Storno recunoscut negativ la propria dată a documentului.':'Venit recunoscut la '.($cash?'data încasării efective.':'data documentului.');
    }

    public function realized(Period $period): Builder {return $this->query($period)->whereIn('incomes.status',self::REALIZED_STATUSES);}

    public function query(Period $period): Builder {
        $column=$this->dateColumn();
        return Income::query()->where($column,'>=',$period->start()->format('Y-m-d'))
            ->where($column,'<',$period->endExclusive()->format('Y-m-d'));
    }
}
