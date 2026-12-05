<?php
namespace App\Domain\Budget;

use App\Domain\Finance\DocumentType;
use Illuminate\Support\Facades\DB;
use App\Models\BudgetLine;
use App\Models\Expense;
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

    private function actual(Period $period, ?int $department, ?int $center, ?int $category,?int $supplier=null,?string $status=null) {
        $q=InvoiceLineAllocation::query()
          ->join('invoice_lines',function(JoinClause $join){
              $join->on('invoice_line_allocations.invoice_line_id','=','invoice_lines.id')->on('invoice_line_allocations.company_id','=','invoice_lines.company_id');
          })->join('invoices',function(JoinClause $join){
              $join->on('invoice_lines.invoice_id','=','invoices.id')->on('invoice_lines.company_id','=','invoices.company_id');
          })->whereNull('invoice_lines.deleted_at')->whereNull('invoices.deleted_at')
          ->whereIn('invoices.status',['finalized','partially_paid','paid','fully_credited'])
          ->where('invoice_line_allocations.year',$period->year)->whereIn('invoice_line_allocations.month',$period->months());
        foreach(['department_id'=>$department,'cost_center_id'=>$center,'expense_category_id'=>$category] as $column=>$value) {
            if ($value!==null) $q->where('invoice_lines.'.$column,$value);
        }
        return $q->when($supplier!==null,fn($q)=>$q->where('invoices.supplier_id',$supplier))->when($status!==null,fn($q)=>$q->where('invoices.status',$status));
    }

    private function signedAllocation(): string {
        return DocumentType::signedAmountSql('invoice_line_allocations.'.app(\App\Domain\Finance\StatisticalBasis::class)->allocationColumn(),'invoices.document_type');
    }

    private function manual(Period $period,?int $department,?int $center,?int $category,?int $supplier=null,?string $status=null) {
        return Expense::query()->where('expenses.status','finalized')->where('expenses.year',$period->year)
            ->whereIn('expenses.month',$period->months())
            ->when($department!==null,fn($q)=>$q->where('expenses.department_id',$department))
            ->when($center!==null,fn($q)=>$q->where('expenses.cost_center_id',$center))
            ->when($category!==null,fn($q)=>$q->where('expenses.expense_category_id',$category))
            ->when($supplier!==null,fn($q)=>$q->where('expenses.supplier_id',$supplier))->when($status!==null,fn($q)=>$q->where('expenses.status',$status));
    }
    private function signedManual(): string {return app(\App\Domain\Finance\StatisticalBasis::class)->signedSql('expenses');}
    private function add(int $a,int $b): int {return MinorMoney::signedTotal($a+$b);}

    /** Invoice allocations and manual expenses, independently aggregated. */
    public function byCategory(Period $period,?int $department=null,?int $center=null): array {
        app(CompanyContext::class)->requireId();
        $rows=$this->actual($period,$department,$center,null)
            ->selectRaw('invoice_lines.expense_category_id as category_id, SUM('.$this->signedAllocation().') as amount')
            ->groupBy('invoice_lines.expense_category_id')->toBase()->get();
        $result=[];
        foreach($rows as $row) $result[(int)$row->category_id]=MinorMoney::signedTotal($row->amount);
        $manual=$this->manual($period,$department,$center,null)
            ->selectRaw('expenses.expense_category_id as category_id, SUM('.$this->signedManual().') as amount')
            ->groupBy('expenses.expense_category_id')->toBase()->get();
        foreach($manual as $r) $result[(int)$r->category_id]=$this->add($result[(int)$r->category_id]??0,MinorMoney::signedTotal($r->amount));
        return $result;
    }

    public function invoiceDetails(Period $period,int $category,?int $department=null,?int $center=null,int $page=1) {
        app(CompanyContext::class)->requireId();
        $invoices=$this->actual($period,$department,$center,$category)
            ->join('suppliers',function(JoinClause $join){
                $join->on('invoices.supplier_id','=','suppliers.id')->on('invoices.company_id','=','suppliers.company_id');
            })->selectRaw('invoices.id as id, invoices.number as number, invoices.invoice_date as date, invoices.status as status, invoices.document_type as document_type, suppliers.name as partner, SUM('.$this->signedAllocation().') as amount, ? as source, invoices.number as description',['invoice'])
            ->groupBy('invoices.id','invoices.number','invoices.invoice_date','invoices.status','invoices.document_type','suppliers.name')
            ->toBase();
        $manual=$this->manual($period,$department,$center,$category)->leftJoin('suppliers',function(JoinClause $join){
            $join->on('expenses.supplier_id','=','suppliers.id')->on('expenses.company_id','=','suppliers.company_id');
        })->selectRaw('expenses.id as id, NULL as number, expenses.date as date, expenses.status as status, expenses.document_type as document_type, suppliers.name as partner, '.$this->signedManual().' as amount, ? as source, expenses.description as description',['manual'])->toBase();
        return DB::query()->fromSub($invoices->unionAll($manual),'documents')->orderByDesc('date')->orderByDesc('id')->paginate(25,['*'],'drawerPage',$page);
    }


    /** Approved grouping keys only. Read-only SQL scoped by the same models as budget variance. */
    public function grouped(Period $period,string $dimension,?int $department=null,?int $center=null,?int $category=null,?int $supplier=null,?string $status=null): array {
        app(CompanyContext::class)->requireId();
        [$planKey,$invoiceKey,$manualKey]=match($dimension){
            'month'=>['budget_lines.month','invoice_line_allocations.month','expenses.month'],
            'category'=>['budget_lines.expense_category_id','invoice_lines.expense_category_id','expenses.expense_category_id'],
            'department'=>['budget_lines.department_id','invoice_lines.department_id','expenses.department_id'],
            'center'=>['budget_lines.cost_center_id','invoice_lines.cost_center_id','expenses.cost_center_id'],
            'supplier'=>[null,'invoices.supplier_id','expenses.supplier_id'],
            default=>throw new \InvalidArgumentException('Dimensiune raport invalidă.'),
        };
        $planComparable=$planKey!==null&&$supplier===null&&$status===null;
        $planned=[];$actual=[];
        if($planComparable){
            $rows=$this->planned($period,$department,$center,$category)->selectRaw("$planKey as dimension_id,SUM(budget_lines.amount_minor) as amount")->groupBy($planKey)->toBase()->get();
            foreach($rows as $r)$planned[(int)$r->dimension_id]=MinorMoney::total($r->amount);
        }
        foreach([
            [$this->actual($period,$department,$center,$category,$supplier,$status),$invoiceKey,$this->signedAllocation()],
            [$this->manual($period,$department,$center,$category,$supplier,$status),$manualKey,$this->signedManual()],
        ] as [$query,$key,$signed]){
            foreach($query->selectRaw("$key as dimension_id,SUM($signed) as amount")->groupBy($key)->toBase()->get() as $r){
                $id=(int)$r->dimension_id;$actual[$id]=$this->add($actual[$id]??0,MinorMoney::signedTotal($r->amount));
            }
        }
        return compact('planned','actual','planComparable');
    }

    /** The finest grain needed by exports, document drill-downs and category/month alerts. */
    public function categoryMonths(Period $period): array {
        app(CompanyContext::class)->requireId();$result=[];
        foreach([
            [$this->planned($period,null,null,null),'budget_lines.month','budget_lines.expense_category_id','budget_lines.amount_minor','planned'],
            [$this->actual($period,null,null,null),'invoice_line_allocations.month','invoice_lines.expense_category_id',$this->signedAllocation(),'actual'],
            [$this->manual($period,null,null,null),'expenses.month','expenses.expense_category_id',$this->signedManual(),'actual'],
        ] as [$query,$month,$cat,$amount,$field]){
            foreach($query->selectRaw("$month as m,$cat as c,SUM($amount) as amount")->groupBy($month,$cat)->toBase()->get() as $row){
                $key=$row->m.':'.$row->c;
                $result[$key]??=['month'=>(int)$row->m,'category'=>(int)$row->c,'planned'=>0,'actual'=>0];
                $result[$key][$field]=$this->add($result[$key][$field],MinorMoney::signedTotal($row->amount));
            }
        }
        return array_values($result);
    }

    /** Allocations, not full invoice amounts. One row per invoice/month/category/center. */
    public function documentRows(Period $period,?int $department=null,?int $center=null,?int $category=null,?int $supplier=null,?string $status=null): \Illuminate\Database\Query\Builder {
        app(CompanyContext::class)->requireId();
        $invoice=$this->actual($period,$department,$center,$category,$supplier,$status)
            ->leftJoin('suppliers',fn($j)=>$j->on('suppliers.id','=','invoices.supplier_id')->on('suppliers.company_id','=','invoices.company_id'))
            ->selectRaw("invoices.id as id,invoices.number as number,invoices.invoice_date as date, suppliers.name as partner,invoices.status as status,invoices.document_type as document_type,invoice_line_allocations.month as month,invoice_lines.expense_category_id as category_id,invoice_lines.department_id as department_id,invoice_lines.cost_center_id as center_id,SUM(".$this->signedAllocation().") as amount, 'invoice' as source")
            ->groupBy('invoices.id','invoices.number','invoices.invoice_date','suppliers.name','invoices.status','invoices.document_type','invoice_line_allocations.month','invoice_lines.expense_category_id','invoice_lines.department_id','invoice_lines.cost_center_id')->toBase();
        $manual=$this->manual($period,$department,$center,$category,$supplier,$status)
            ->leftJoin('suppliers',fn($j)=>$j->on('suppliers.id','=','expenses.supplier_id')->on('suppliers.company_id','=','expenses.company_id'))
            ->selectRaw("expenses.id as id,expenses.description as number,expenses.date as date,suppliers.name as partner,expenses.status as status,expenses.document_type as document_type,expenses.month as month,expenses.expense_category_id as category_id,expenses.department_id as department_id,expenses.cost_center_id as center_id,".$this->signedManual()." as amount,'manual' as source")->toBase();
        return DB::query()->fromSub($invoice->unionAll($manual),'report_documents')->orderBy('month')->orderBy('date')->orderBy('source')->orderBy('id')->orderBy('category_id')->orderBy('department_id')->orderBy('center_id');
    }

    public function forPeriod(Period $period, ?int $department=null, ?int $center=null, ?int $category=null): ExpenseVariance {
        app(CompanyContext::class)->requireId();
        // Sum the two sources separately to avoid join fan-out and double counting.
        return new ExpenseVariance(
            MinorMoney::total($this->planned($period,$department,$center,$category)->sum('budget_lines.amount_minor')),
            $this->add(MinorMoney::signedTotal($this->actual($period,$department,$center,$category)->sum(DB::raw($this->signedAllocation()))),MinorMoney::signedTotal($this->manual($period,$department,$center,$category)->sum(DB::raw($this->signedManual()))))
        );
    }

    /** Three grouped queries for all twelve months, without invoice/payment fan-out. */
    public function monthly(int $year): array {
        app(CompanyContext::class)->requireId();
        $period=new Period($year);
        $planned=$this->planned($period,null,null,null)->selectRaw('budget_lines.month as period_month, SUM(budget_lines.amount_minor) as amount')->groupBy('budget_lines.month')->pluck('amount','period_month');
        $actual=$this->actual($period,null,null,null)->selectRaw('invoice_line_allocations.month as period_month, SUM('.$this->signedAllocation().') as amount')->groupBy('invoice_line_allocations.month')->pluck('amount','period_month');
        $manual=$this->manual($period,null,null,null)->selectRaw('expenses.month as period_month, SUM('.$this->signedManual().') as amount')->groupBy('expenses.month')->pluck('amount','period_month');
        return array_map(fn(int $month)=>new ExpenseVariance(MinorMoney::total($planned->get($month,0)),$this->add(MinorMoney::signedTotal($actual->get($month,0)),MinorMoney::signedTotal($manual->get($month,0)))),range(1,12));
    }
}
