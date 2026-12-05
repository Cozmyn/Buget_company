<?php
namespace App\Domain\Income;

use App\Domain\Finance\StatisticalBasis;
use App\Models\{Income,IncomeCategory,Customer,AuditLog,User};
use App\Support\{CompanyContext,Period,MinorMoney};
use Illuminate\Support\Facades\DB;

final class IncomeLedger
{
    public const STATUSES=['draft'=>'Draft','finalized'=>'Finalizat','received'=>'Încasat','partially_paid'=>'Încasat parțial','paid'=>'Încasat integral','cancelled'=>'Anulat'];
    public function query(Period $period,array $filters) {
        app(CompanyContext::class)->requireId();
        $recognition=app(IncomeRecognition::class);
        $column=$recognition->dateColumn();
        // Keep outstanding/unrecognized documents discoverable by original date.
        // This fallback is for the register only, never for realized statistics.
        $q=Income::query()->select('incomes.*')->addSelect(['partner'=>Customer::select('name')->whereColumn('customers.id','incomes.customer_id')->limit(1)])
            ->where(function($q)use($period,$column){
                $start=$period->start()->format('Y-m-d');$end=$period->endExclusive()->format('Y-m-d');
                $q->where(fn($r)=>$r->where('incomes.'.$column,'>=',$start)->where('incomes.'.$column,'<',$end));
                if($column==='received_date')$q->orWhere(fn($r)=>$r->whereNull('incomes.received_date')->where('incomes.date','>=',$start)->where('incomes.date','<',$end));
            });
        foreach(['source'=>'source','customer'=>'customer_id','category'=>'income_category_id','department'=>'department_id','center'=>'cost_center_id','status'=>'status'] as $key=>$field)
            if(!empty($filters[$key]))$q->where('incomes.'.$field,$filters[$key]);
        if(($filters['recurring']??'')==='1')$q->where('recurring_monthly',true);
        if(($search=trim((string)($filters['search']??'')))!==''){
            $search=mb_substr($search,0,100);
            $q->where(fn($r)=>$r->where('description','like','%'.$search.'%')->orWhere('invoice_number','like','%'.$search.'%')->orWhereIn('customer_id',Customer::where('name','like','%'.$search.'%')->select('id')));
        }
        return $q;
    }
    public function data(Period $period,array $filters,string $sort,string $direction): array {
        $q=$this->query($period,$filters);$basis=app(StatisticalBasis::class);$recognition=app(IncomeRecognition::class);
        $column=$recognition->dateColumn();
        $signed=$basis->signedSql('incomes');
        $gross=\App\Domain\Finance\DocumentType::signedAmountSql('incomes.amount_minor','incomes.document_type');
        // One aggregate, using the same scoped register selection as pagination.
        // Remove the partner select before aggregation.
        $sums=(clone $q)->whereIn('incomes.status',IncomeRecognition::REALIZED_STATUSES)->select([])
            ->selectRaw("COALESCE(SUM(CASE WHEN incomes.$column IS NOT NULL THEN $signed ELSE 0 END),0) as actual")
            ->selectRaw("COALESCE(SUM(CASE WHEN incomes.received_date IS NOT NULL THEN $gross ELSE 0 END),0) as received")
            ->selectRaw("COALESCE(SUM(CASE WHEN incomes.received_date IS NULL THEN $gross ELSE 0 END),0) as outstanding")->toBase()->first();
        $totals=['actual'=>MinorMoney::signedTotal($sums->actual),'received'=>MinorMoney::signedTotal($sums->received),'outstanding'=>MinorMoney::signedTotal($sums->outstanding)];
        $columns=['date'=>'date','partner'=>'partner','number'=>'invoice_number','description'=>'description','amount'=>'amount_minor','status'=>'status'];
        $records=$q->orderBy($columns[$sort]??'date',$direction==='asc'?'asc':'desc')->orderByDesc('incomes.id')->paginate(25);
        $categoryNames=IncomeCategory::pluck('name','id');
        return compact('records','totals','categoryNames');
    }
    public function history(int $id){
        return AuditLog::query()->where('entity','incomes')->where('entity_id',$id)->addSelect(['actor'=>User::select('name')->whereColumn('users.id','audit_logs.user_id')->limit(1)])->latest('id')->paginate(25,['*'],'historyPage');
    }
}
