<?php
namespace App\Domain\Reports;

use App\Domain\Budget\ExpenseVarianceQuery;
use App\Domain\Income\IncomeStatistics;
use App\Domain\Expenses\InvoiceBalanceQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use App\Models\Invoice;
use App\Support\{MinorMoney,Period};

final class DashboardData
{
    public function build(Period $period,string $mode): array {
        $e=app(ExpenseVarianceQuery::class);$i=app(IncomeStatistics::class);$engine=app(ReportEngine::class);
        $expense=$e->forPeriod($period);$income=$i->forPeriod($period);
        $expenses=$engine->monthly($period,'expense');$incomes=$engine->monthly($period,'income');
        $cumulative=[];$profit=0;
        foreach(range(0,11) as $m){
            $profit=MinorMoney::signedTotal($profit+MinorMoney::subtract($incomes[$m]['actual'],$expenses[$m]['actual']));
            $cumulative[]=$profit;
        }
        $series=[];$colors=[];
        if($mode!=='income'){
            $series[]=['name'=>'Buget cheltuieli','type'=>'column','data'=>array_column($expenses,'planned')];$colors[]='#CBD5E1';
            $series[]=['name'=>'Cheltuieli realizate','type'=>'column','data'=>array_column($expenses,'actual')];$colors[]=$mode==='both'?'#EA580C':'#1E3A8A';
        }
        if($mode!=='expense'){
            $series[]=['name'=>'Buget venituri','type'=>'column','data'=>array_column($incomes,'planned')];$colors[]='#CBD5E1';
            $series[]=['name'=>'Venituri realizate','type'=>'column','data'=>array_column($incomes,'actual')];$colors[]='#16A34A';
        }
        $series[]=['name'=>'Profit cumulat','type'=>'line','data'=>$cumulative];$colors[]='#1E3A8A';
        $chart=['type'=>'line','categories'=>ReportEngine::MONTHS,'series'=>$series,'colors'=>$colors,'month'=>$period->month,'cumulativeAxis'=>true];
        $categoryRows=$engine->expenseCategories($period);
        $top=ReportEngine::topSix(array_values(array_filter($categoryRows,fn($r)=>$r['actual']!==0)));
        $overruns=array_values(array_filter($categoryRows,fn($r)=>$r['difference']>0));
        usort($overruns,fn($a,$b)=>$b['difference']<=>$a['difference']);
        $overTop=array_slice($overruns,0,5);
        $categoryChart=['type'=>'bar','categories'=>array_column($top,'name'),'series'=>[['name'=>'Cheltuieli','data'=>array_column($top,'actual')]],'colors'=>['#EA580C'],'horizontal'=>true];
        $overrunChart=['type'=>'bar','categories'=>array_column($overTop,'name'),'series'=>[['name'=>'Depășire','data'=>array_column($overTop,'difference')]],'colors'=>['#DC2626'],'horizontal'=>true];
        $monthlyBreaches=array_filter($e->categoryMonths($period),fn($r)=>$r['actual']>$r['planned']);
        $overMonths=array_values(array_filter($period->months(),fn($m)=>$expenses[$m-1]['difference']>0));
        $due=$this->dueInvoices();
        return ['variance'=>$expense,'income'=>$income,'profit'=>MinorMoney::subtract($income['actual'],$expense->actual),'plannedProfit'=>MinorMoney::subtract($income['planned'],$expense->planned),
            'chart'=>$chart,'hasChartData'=>count(array_filter([...$expenses,...$incomes],fn($r)=>$r['planned']>0||$r['actual']!==0))>0,
            'categoryChart'=>$categoryChart,'overrunChart'=>$overrunChart,'overrunCount'=>count($overruns),'monthlyBreachCount'=>count($monthlyBreaches),'overMonths'=>$overMonths,'due'=>$due,
            'hasOverrun'=>$expense->status()==='overrun'||count($overruns)>0||count($monthlyBreaches)>0||count($overMonths)>0];
    }
    private function dueInvoices(): array {
        $today=now()->toDateString();$end=now()->addDays(14)->toDateString();
        $balances=app(InvoiceBalanceQuery::class);
        $query=Invoice::query()->select(['invoices.id','invoices.number','invoices.due_date','invoices.total_minor','invoices.currency'])
            ->addSelect(['supplier'=>$balances->supplier(),...$balances->columns()])
            ->where('document_type','normal')->whereIn('status',['finalized','partially_paid'])
            ->whereBetween('due_date',[$today,$end]);
        // Eloquent scopes are applied before constructing the derived table.
        // Filter nonpositive balances before LIMIT, not after fetching candidates.
        $rows=DB::query()->fromSub($query->toBase(),'due_invoices')
            ->whereRaw('total_minor > paid_minor + credited_minor')
            ->orderBy('due_date')->orderBy('id')->limit(5)->get();
        return $rows->map(fn($r)=>[
            'number'=>$r->number,'supplier'=>$r->supplier??'—',
            'due'=>Carbon::parse($r->due_date)->format('d.m.Y'),
            'remaining'=>MinorMoney::total($r->total_minor)-MinorMoney::total($r->paid_minor)-MinorMoney::total($r->credited_minor),
            'currency'=>$r->currency,
        ])->all();
    }
}
