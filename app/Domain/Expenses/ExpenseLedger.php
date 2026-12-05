<?php
namespace App\Domain\Expenses;

use App\Models\{Invoice,InvoiceLine,InvoiceLineAllocation,InvoicePayment,Expense,ExpenseCategory,Supplier,Department,CostCenter,AuditLog,User};
use App\Support\{CompanyContext,Period,MinorMoney};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class ExpenseLedger
{
    public const STATUSES=['draft'=>'Draft','finalized'=>'Finalizată','partially_paid'=>'Plătită parțial','paid'=>'Plătită integral','fully_credited'=>'Stornată integral','cancelled'=>'Anulată'];
    public function query(Period $period,string $type,array $filters): Builder {
        app(CompanyContext::class)->requireId();
        $invoice=$type==='invoices';$model=$invoice?Invoice::class:Expense::class;$table=$invoice?'invoices':'expenses';
        $query=$model::query()->select($table.'.*')->addSelect(['partner'=>Supplier::select('name')->whereColumn('suppliers.id',$table.'.supplier_id')->limit(1)]);
        if($invoice){
            $query->whereIn('invoices.id',InvoiceLine::query()->select('invoice_id')->whereIn('id',InvoiceLineAllocation::query()->select('invoice_line_id')
                ->where('year',$period->year)->whereIn('month',$period->months()))
                ->when(!empty($filters['category']),fn($q)=>$q->where('expense_category_id',(int)$filters['category']))
                ->when(!empty($filters['department']),fn($q)=>$q->where('department_id',(int)$filters['department']))
                ->when(!empty($filters['center']),fn($q)=>$q->where('cost_center_id',(int)$filters['center'])));
            $query->addSelect([
                'paid_minor'=>InvoicePayment::query()->selectRaw('COALESCE(SUM(amount_minor),0)')->whereColumn('invoice_payments.invoice_id','invoices.id'),
                'credited_minor'=>DB::table('invoices as credits')->selectRaw('COALESCE(SUM(credits.total_minor),0)')
                    ->whereColumn('credits.original_invoice_id','invoices.id')->whereColumn('credits.company_id','invoices.company_id')
                    ->whereNull('credits.deleted_at')->where('credits.document_type','storno')->whereIn('credits.status',['finalized','paid','partially_paid']),
                'allocated_minor'=>InvoiceLineAllocation::query()->selectRaw('COALESCE(SUM(invoice_line_allocations.amount_minor),0)')
                    ->join('invoice_lines',function($join){$join->on('invoice_lines.id','=','invoice_line_allocations.invoice_line_id')->on('invoice_lines.company_id','=','invoice_line_allocations.company_id');})
                    ->whereNull('invoice_lines.deleted_at')->whereColumn('invoice_lines.invoice_id','invoices.id'),
            ]);
        }else{
            $query->where('year',$period->year)->whereIn('month',$period->months());
            foreach(['category'=>'expense_category_id','department'=>'department_id','center'=>'cost_center_id'] as $key=>$column)
                if(!empty($filters[$key])) $query->where($column,(int)$filters[$key]);
        }
        if(!empty($filters['supplier'])) $query->where($table.'.supplier_id',(int)$filters['supplier']);
        if(!empty($filters['status'])) $query->where($table.'.status',$filters['status']);
        if(($search=trim((string)($filters['search']??'')))!==''){
            $search=mb_substr($search,0,100);
            $query->where(function($q)use($invoice,$table,$search){
                $q->where($table.'.'.($invoice?'number':'description'),'like','%'.$search.'%')
                    ->orWhereIn($table.'.supplier_id',Supplier::where('name','like','%'.$search.'%')->select('id'));
            });
        }
        return $query;
    }
    public function data(Period $period,string $type,array $filters,string $sort,string $direction) : array {
        $invoice=$type==='invoices';$query=$this->query($period,$type,$filters);
        $totals=['billed'=>0,'paid'=>0,'remaining'=>0];
        // Totals concern entire documents matching the period/filter, not their partial allocations.
        // Draft/cancelled are visible but excluded; storno reduces billed, never paid.
        foreach((clone $query)->whereIn($invoice?'invoices.status':'expenses.status',['finalized','partially_paid','paid','fully_credited'])->cursor() as $row){
            $sign=$row->document_type==='storno'?-1:1;
            if($invoice){
                $paid=MinorMoney::total($row->paid_minor);
                $credited=MinorMoney::total($row->credited_minor);
                $totals['billed']=MinorMoney::signedTotal($totals['billed']+$sign*MinorMoney::total($row->allocated_minor));
                $totals['paid']=MinorMoney::signedTotal($totals['paid']+InvoiceMath::ron($paid,$row->exchange_rate_micros));
                if($sign>0) $totals['remaining']=MinorMoney::signedTotal($totals['remaining']+InvoiceMath::ron(max(0,$row->total_minor-$credited-$paid),$row->exchange_rate_micros));
            }else{
                $totals['billed']=MinorMoney::signedTotal($totals['billed']+$sign*$row->amount_minor);
                $totals['paid']=MinorMoney::signedTotal($totals['paid']+$sign*$row->tax_minor);
                $totals['remaining']=MinorMoney::signedTotal($totals['remaining']+$sign*($row->amount_minor-$row->tax_minor));
            }
        }
        $columns=['date'=>$invoice?'invoice_date':'date','partner'=>'partner','number'=>$invoice?'number':'description','total'=>$invoice?'allocated_minor':'amount_minor','paid'=>$invoice?'paid_minor':'tax_minor','status'=>'status'];
        $records=$query->orderBy($columns[$sort]??$columns['date'],$direction==='asc'?'asc':'desc')->orderByDesc($invoice?'invoices.id':'expenses.id')->paginate(25);
        $categories=ExpenseCategory::pluck('name','id');
        $categoryNames=[];
        if($invoice){
            foreach(InvoiceLine::whereIn('invoice_id',$records->pluck('id'))->get(['invoice_id','expense_category_id'])->groupBy('invoice_id') as $id=>$lines) {
                $categoryNames[$id]=$lines->pluck('expense_category_id')->unique()->map(fn($cat)=>$categories[$cat]??'—')->implode(', ');
            }
        }else foreach($records as $row)$categoryNames[$row->id]=$categories[$row->expense_category_id]??'—';
        return compact('records','totals','categoryNames');
    }
    public function history(string $type,int $id) {
        $model=$type==='invoices'?Invoice::class:Expense::class;
        $record=$model::find($id);abort_unless($record,404);
        \Illuminate\Support\Facades\Gate::authorize('view',$record);
        $deleted=['line'=>[],'allocation'=>[],'attachment'=>[]];
        if($type==='invoices') foreach(AuditLog::where('entity','invoices')->where('entity_id',$id)->where('event','deleted')->pluck('field') as $field){
            if(preg_match('/\Adraft_(line|allocation|attachment)_([0-9]+)\z/',$field,$m)) $deleted[$m[1]][]=(int)$m[2];
        }
        $query=AuditLog::query()->where(function($q)use($type,$id,$deleted){
            $q->where(fn($a)=>$a->where('entity',$type==='invoices'?'invoices':'expenses')->where('entity_id',$id));
            if($type==='invoices'){
                foreach(['line'=>'invoice_lines','allocation'=>'invoice_line_allocations','attachment'=>'invoice_attachments'] as $kind=>$entity)
                    if($deleted[$kind]) $q->orWhere(fn($a)=>$a->where('entity',$entity)->whereIn('entity_id',$deleted[$kind]));
                $lines=InvoiceLine::withTrashed()->where('invoice_id',$id)->select('id');
                $q->orWhere(fn($a)=>$a->where('entity','invoice_lines')->whereIn('entity_id',clone $lines))
                    ->orWhere(fn($a)=>$a->where('entity','invoice_line_allocations')->whereIn('entity_id',InvoiceLineAllocation::withTrashed()->whereIn('invoice_line_id',clone $lines)->select('id')))
                    ->orWhere(fn($a)=>$a->where('entity','invoice_payments')->whereIn('entity_id',InvoicePayment::withTrashed()->where('invoice_id',$id)->select('id')))
                    ->orWhere(fn($a)=>$a->where('entity','invoice_attachments')->whereIn('entity_id',\App\Models\InvoiceAttachment::withTrashed()->where('invoice_id',$id)->select('id')));
            }
        });
        return $query->addSelect(['actor'=>User::select('name')->whereColumn('users.id','audit_logs.user_id')->limit(1)])->latest('id')->paginate(25,['*'],'historyPage');
    }
}
