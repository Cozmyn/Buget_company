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
        $company=Company::findOrFail(app(CompanyContext::class)->requireId());
        return match($company->income_recognition) {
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

    public function realized(Period $period): Builder {return $this->query($period)->whereIn('incomes.status',self::REALIZED_STATUSES);}

    public function query(Period $period): Builder {
        $column=$this->dateColumn();
        return Income::query()->where($column,'>=',$period->start()->format('Y-m-d'))
            ->where($column,'<',$period->endExclusive()->format('Y-m-d'));
    }
}
