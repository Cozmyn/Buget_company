<?php
namespace App\Domain\Expenses;

use App\Domain\Budget\ExpenseVarianceQuery;
use App\Support\{Period,MinorMoney};
use Illuminate\Support\Facades\Gate;
final class BudgetImpact
{
    public function preview(array $prepared,?int $invoiceId=null): array {
        Gate::authorize('record-finance');
        $basis=app(\App\Domain\Finance\StatisticalBasis::class)->allocationColumn();
        $sign=$prepared['header']['document_type']==='storno'?-1:1;
        $groups=[];
        foreach($prepared['lines'] as $line) foreach($line['allocations'] as $allocation){
            $d=$line['data'];$key=implode(':',[$allocation['year'],$allocation['month'],$d['department_id'],$d['cost_center_id'],$d['expense_category_id']]);
            if(!isset($groups[$key]))$groups[$key]=['year'=>$allocation['year'],'month'=>$allocation['month'],'department_id'=>$d['department_id'],'cost_center_id'=>$d['cost_center_id'],'category_id'=>$d['expense_category_id'],'amount'=>0];
            $groups[$key]['amount']=MinorMoney::signedTotal($groups[$key]['amount']+$sign*$allocation[$basis]);
        }
        $result=[];
        foreach(array_slice($groups,0,50) as $entry){
            $v=app(ExpenseVarianceQuery::class)->forPeriod(new Period($entry['year'],$entry['month']),$entry['department_id'],$entry['cost_center_id'],$entry['category_id']);
            $after=MinorMoney::signedTotal($v->actual+$entry['amount']);
            $result[]=[...$entry,'planned'=>$v->planned,'actual'=>$v->actual,'after'=>$after,'overrun'=>max(0,MinorMoney::subtract($after,$v->planned)),
                'incremental_overrun'=>max(0,MinorMoney::subtract($after,$v->planned))-max(0,$v->difference())];
        }
        return ['rows'=>$result,'omitted'=>max(0,count($groups)-50)];
    }
}
