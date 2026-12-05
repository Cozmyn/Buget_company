<?php
namespace App\Domain\Budget;

use App\Domain\Finance\DocumentType;
use Illuminate\Support\Facades\DB;
use App\Models\BudgetLine;
use App\Models\InvoiceLineAllocation;
use App\Support\CompanyContext;
use App\Support\MinorMoney;
use App\Support\Period;
use Illuminate\Database\Query\JoinClause;

final class ExpenseVarianceQuery
{
    private function planned(Period $period, ?int $department, ?int $center, ?int $category) {
        $q=BudgetLine::query()->join('budget_years',function(JoinClause $join){
            $join->on('budget_lines.budget_year_id','=','budget_years.id')->on('budget_lines.company_id','=','budget_years.company_id');
        })->whereNull('budget_years.deleted_at')->where('budget_years.year',$period->year)
          ->whereNotNull('budget_lines.expense_category_id')->whereIn('budget_lines.month',$period->months());
        foreach(['department_id'=>$department,'cost_center_id'=>$center,'expense_category_id'=>$category] as $column=>$value) {
            if ($value!==null) $q->where('budget_lines.'.$column,$value);
        }
        return $q;
    }

    private function actual(Period $period, ?int $department, ?int $center, ?int $category) {
        $q=InvoiceLineAllocation::query()
          ->join('invoice_lines',function(JoinClause $join){
              $join->on('invoice_line_allocations.invoice_line_id','=','invoice_lines.id')->on('invoice_line_allocations.company_id','=','invoice_lines.company_id');
          })->join('invoices',function(JoinClause $join){
              $join->on('invoice_lines.invoice_id','=','invoices.id')->on('invoice_lines.company_id','=','invoices.company_id');
          })->whereNull('invoice_lines.deleted_at')->whereNull('invoices.deleted_at')
          ->whereIn('invoices.status',['finalized','partially_paid','paid'])
          ->where('invoice_line_allocations.year',$period->year)->whereIn('invoice_line_allocations.month',$period->months());
        foreach(['department_id'=>$department,'cost_center_id'=>$center,'expense_category_id'=>$category] as $column=>$value) {
            if ($value!==null) $q->where('invoice_lines.'.$column,$value);
        }
        return $q;
    }

    private function signedAllocation(): string {
        return DocumentType::signedAmountSql('invoice_line_allocations.amount_minor','invoices.document_type');
    }

    public function forPeriod(Period $period, ?int $department=null, ?int $center=null, ?int $category=null): ExpenseVariance {
        app(CompanyContext::class)->requireId();
        // Sum the two sources separately to avoid join fan-out and double counting.
        return new ExpenseVariance(
            MinorMoney::total($this->planned($period,$department,$center,$category)->sum('budget_lines.amount_minor')),
            MinorMoney::signedTotal($this->actual($period,$department,$center,$category)->sum(DB::raw($this->signedAllocation())))
        );
    }

    /** Two grouped queries for all twelve months, not 24 independent sums. */
    public function monthly(int $year): array {
        app(CompanyContext::class)->requireId();
        $period=new Period($year);
        $planned=$this->planned($period,null,null,null)->selectRaw('budget_lines.month as period_month, SUM(budget_lines.amount_minor) as amount')->groupBy('budget_lines.month')->pluck('amount','period_month');
        $actual=$this->actual($period,null,null,null)->selectRaw('invoice_line_allocations.month as period_month, SUM('.$this->signedAllocation().') as amount')->groupBy('invoice_line_allocations.month')->pluck('amount','period_month');
        return array_map(fn(int $month)=>new ExpenseVariance(MinorMoney::total($planned->get($month,0)),MinorMoney::signedTotal($actual->get($month,0))),range(1,12));
    }
}
