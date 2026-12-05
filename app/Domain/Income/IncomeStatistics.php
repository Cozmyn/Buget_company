<?php
namespace App\Domain\Income;

use App\Domain\Budget\BudgetComparison;
use App\Domain\Finance\StatisticalBasis;
use App\Models\BudgetLine;
use App\Support\{MinorMoney,Period};
use Illuminate\Support\Facades\DB;

final class IncomeStatistics
{
    private function planned(Period $period,?int $department,?int $center,?int $category){
        return BudgetLine::query()->join('budget_years',function($j){
            $j->on('budget_lines.budget_year_id','=','budget_years.id')->on('budget_lines.company_id','=','budget_years.company_id');
        })->whereNull('budget_years.deleted_at')->where('budget_years.year',$period->year)
        ->whereIn('budget_lines.month',$period->months())->whereNotNull('budget_lines.income_category_id')
        ->when($department!==null,fn($q)=>$q->where('budget_lines.department_id',$department))
        ->when($center!==null,fn($q)=>$q->where('budget_lines.cost_center_id',$center))
        ->when($category!==null,fn($q)=>$q->where('budget_lines.income_category_id',$category));
    }
    public function actualQuery(Period $period,?int $department=null,?int $center=null,?int $category=null){
        return app(IncomeRecognition::class)->realized($period)
        ->when($department!==null,fn($q)=>$q->where('incomes.department_id',$department))
        ->when($center!==null,fn($q)=>$q->where('incomes.cost_center_id',$center))
        ->when($category!==null,fn($q)=>$q->where('incomes.income_category_id',$category));
    }
    public function forPeriod(Period $period,?int $department=null,?int $center=null,?int $category=null): array {
        $signed=app(StatisticalBasis::class)->signedSql('incomes');
        return BudgetComparison::metrics('income',MinorMoney::total($this->planned($period,$department,$center,$category)->sum('budget_lines.amount_minor')),
            MinorMoney::signedTotal($this->actualQuery($period,$department,$center,$category)->sum(DB::raw($signed))));
    }
    public function byCategory(Period $period,?int $department=null,?int $center=null): array {
        $p=$this->planned($period,$department,$center,null)->selectRaw('budget_lines.income_category_id as category,SUM(budget_lines.amount_minor) as amount')
            ->groupBy('budget_lines.income_category_id')->toBase()->get();
        $a=$this->actualQuery($period,$department,$center)->selectRaw('incomes.income_category_id as category,SUM('.app(StatisticalBasis::class)->signedSql('incomes').') as amount')
            ->groupBy('incomes.income_category_id')->toBase()->get();
        $planned=[];$actual=[];
        foreach($p as $r)$planned[(int)$r->category]=MinorMoney::total($r->amount);
        foreach($a as $r)$actual[(int)$r->category]=MinorMoney::signedTotal($r->amount);
        return compact('planned','actual');
    }
    public function grouped(Period $period,string $dimension,?int $department=null,?int $center=null,?int $category=null): array {
        app(\App\Support\CompanyContext::class)->requireId();
        [$planKey,$actualKey]=match($dimension){
            'category'=>['budget_lines.income_category_id','incomes.income_category_id'],
            'department'=>['budget_lines.department_id','incomes.department_id'],
            'center'=>['budget_lines.cost_center_id','incomes.cost_center_id'],
            default=>throw new \InvalidArgumentException('Dimensiune raport invalidă.'),
        };
        $planned=[];$actual=[];
        foreach($this->planned($period,$department,$center,$category)->selectRaw("$planKey as dimension_id,SUM(budget_lines.amount_minor) as amount")->groupBy($planKey)->toBase()->get() as $r)
            $planned[(int)$r->dimension_id]=MinorMoney::total($r->amount);
        foreach($this->actualQuery($period,$department,$center,$category)->selectRaw("$actualKey as dimension_id,SUM(".app(StatisticalBasis::class)->signedSql('incomes').") as amount")->groupBy($actualKey)->toBase()->get() as $r)
            $actual[(int)$r->dimension_id]=MinorMoney::signedTotal($r->amount);
        return ['planned'=>$planned,'actual'=>$actual,'planComparable'=>true];
    }
    public function monthly(int $year,?int $department=null,?int $center=null,?int $category=null): array {
        $period=new Period($year);
        $p=$this->planned($period,$department,$center,$category)->selectRaw('budget_lines.month as m,SUM(budget_lines.amount_minor) as amount')->groupBy('budget_lines.month')->pluck('amount','m');
        $column='incomes.'.app(IncomeRecognition::class)->dateColumn();
        $month=DB::getDriverName()==='sqlite'?"CAST(strftime('%m',$column) AS INTEGER)":"MONTH($column)";
        $a=$this->actualQuery($period,$department,$center,$category)->selectRaw($month.' as m,SUM('.app(StatisticalBasis::class)->signedSql('incomes').') as amount')->groupByRaw($month)->toBase()->get()->keyBy('m');
        return array_map(fn($m)=>BudgetComparison::metrics('income',MinorMoney::total($p->get($m,0)),MinorMoney::signedTotal($a->get($m)?->amount??0)),range(1,12));
    }
}
