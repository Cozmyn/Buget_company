<?php
namespace App\Domain\Budget;

use App\Models\BudgetMonthLock;
use App\Support\CompanyContext;

final class ClosedBudgetMonths
{
    /** A warning, not a financial posting prohibition: the lock protects only the plan. */
    public function matching(array $periods): array {
        app(CompanyContext::class)->requireId();
        $valid=[];
        foreach($periods as $period) if(is_string($period)&&preg_match('/\A(20[0-9]{2}|2100)-(0[1-9]|1[0-2])\z/',$period)) $valid[$period]=true;
        if(!$valid)return [];
        $years=array_unique(array_map(fn($v)=>(int)substr($v,0,4),array_keys($valid)));
        $closed=BudgetMonthLock::query()->join('budget_years',function($join){
            $join->on('budget_years.id','=','budget_month_locks.budget_year_id')->on('budget_years.company_id','=','budget_month_locks.company_id');
        })->whereNull('budget_years.deleted_at')->where('budget_month_locks.closed',true)->whereIn('budget_years.year',$years)
            ->select('budget_years.year','budget_month_locks.month')->toBase()->get()->map(fn($r)=>sprintf('%04d-%02d',$r->year,$r->month))->all();
        $result=array_values(array_intersect(array_keys($valid),$closed));sort($result);return $result;
    }
}
