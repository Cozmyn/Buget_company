<?php
namespace App\Domain\Expenses;

use App\Domain\Documents\PrivateDocuments;
use App\Models\{Company,Department,CostCenter,ExpenseCategory,Supplier,Invoice,InvoiceLine,InvoiceLineAllocation,InvoicePayment,InvoiceAttachment,Expense};
use App\Support\{CompanyContext,MinorMoney,Period};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Gate,Storage,Validator};
use Illuminate\Validation\ValidationException;

final class FinancialWriter
{
    private function fail(string $message): never {throw ValidationException::withMessages(['finance'=>$message]);}
    private function transaction(callable $fn): mixed {
        Gate::authorize('record-finance');
        $paths=[];
        try {
            return DB::transaction(function() use($fn,&$paths){
                Company::whereKey(app(CompanyContext::class)->requireId())->lockForUpdate()->firstOrFail();
                Gate::authorize('record-finance');
                return $fn($paths);
            });
        } catch(\Throwable $e) {
            foreach($paths as $path) {
                try {Storage::disk(PrivateDocuments::DISK)->delete($path);}catch(\Throwable $cleanup){report($cleanup);}
            }
            throw $e;
        }
    }
    private function store(?UploadedFile $file,array &$paths): ?string {
        if(!$file) return null;
        $path=app(PrivateDocuments::class)->store($file);$paths[]=$path;return $path;
    }
    private function scopedInvoice(int $id): Invoice {
        $record=Invoice::find($id);abort_unless($record,404);Gate::authorize('update',$record);return $record;
    }
    private function supplier(mixed $id): Supplier {
        $supplier=Supplier::where('active',true)->find($id);
        if(!$supplier) $this->fail('Alege un furnizor activ din companie.');
        return $supplier;
    }
    public function dimensions(array $data): array {
        $d=Department::where('active',true)->find($data['department_id']??null);
        $c=CostCenter::where('active',true)->where('department_id',$d?->id)->find($data['cost_center_id']??null);
        $cat=ExpenseCategory::where('active',true)->find($data['expense_category_id']??null);
        if(!$d||!$c||!$cat||ExpenseCategory::where('parent_id',$cat->id)->exists()||($cat->parent_id&&!ExpenseCategory::where('active',true)->whereKey($cat->parent_id)->exists())) $this->fail('Selectează o categorie finală și dimensiuni active din companie.');
        return ['department_id'=>$d->id,'cost_center_id'=>$c->id,'expense_category_id'=>$cat->id];
    }
    public function header(array $input): array {
        $d=Validator::make($input,[
            'supplier_id'=>'required|integer|min:1','supplier_tax_id'=>'nullable|string|max:30','number'=>'required|string|max:100',
            'invoice_date'=>'required|date_format:Y-m-d','due_date'=>'nullable|date_format:Y-m-d|after_or_equal:invoice_date',
            'currency'=>'required|in:RON,EUR,USD,GBP,CHF','rate'=>'required','document_type'=>'required|in:normal,storno',
            'original_invoice_id'=>'nullable|integer|min:1','status'=>'required|in:draft,finalized',
        ])->validate();
        $supplier=$this->supplier($d['supplier_id']);
        $rate=InvoiceMath::rate($d['currency'],$d['rate']);
        $original=null;
        if($d['document_type']==='storno'){
            $original=Invoice::query()->where('document_type','normal')->whereIn('status',['finalized','partially_paid','paid'])->find($d['original_invoice_id']??null);
            if(!$original||(int)$original->supplier_id!==(int)$supplier->id||$original->currency!==$d['currency']||$original->exchange_rate_micros!==$rate) $this->fail('Storno trebuie să refere o factură finalizată a aceluiași furnizor, cu aceeași monedă și același curs.');
        }
        return ['supplier_id'=>$supplier->id,'supplier_tax_id'=>trim($d['supplier_tax_id']??'')?:$supplier->tax_id,
            'number'=>trim($d['number']),'invoice_date'=>$d['invoice_date'],'due_date'=>($d['due_date']??null)?:null,'currency'=>$d['currency'],
            'exchange_rate_micros'=>$rate,'document_type'=>$d['document_type'],'original_invoice_id'=>$original?->id,'status'=>$d['status']];
    }
    public function prepare(array $header,array $lines,bool $withAllocation=true): array {
        $h=$this->header($header);
        if(!$lines||count($lines)>100) $this->fail('Adaugă între 1 și 100 linii.');
        $result=[];$subtotal=0;$tax=0;$total=0;$ron=0;
        foreach($lines as $line){
            if(!is_array($line)) $this->fail('Linie invalidă.');
            $v=Validator::make($line,['description'=>'required|string|max:255','department_id'=>'required|integer','cost_center_id'=>'required|integer','expense_category_id'=>'required|integer'])->validate();
            $math=InvoiceMath::line($line,$h['exchange_rate_micros']);
            $net=InvoiceMath::ron($math['subtotal_minor'],$h['exchange_rate_micros']);
            $alloc=$withAllocation?NetAllocation::apply(InvoiceMath::allocation($math['ron_minor'],$line['allocations']??[]),$net):[];
            $result[]=['data'=>['description'=>trim($v['description']),...$this->dimensions($v),...collect($math)->except('ron_minor')->all()],'ron'=>$math['ron_minor'],'net_ron'=>$net,'allocations'=>$alloc];
            $subtotal+=$math['subtotal_minor'];$tax+=$math['tax_minor'];$total+=$math['total_minor'];$ron+=$math['ron_minor'];
            if($total>InvoiceMath::MAX_AMOUNT||$ron>InvoiceMath::MAX_AMOUNT) $this->fail('Factura depășește limita monetară.');
        }
        if($total<=0) $this->fail('Totalul facturii trebuie să fie pozitiv.');
        return ['header'=>[...$h,'subtotal_minor'=>$subtotal,'tax_minor'=>$tax,'total_minor'=>$total],'lines'=>$result,'ron'=>$ron];
    }
    public function saveInvoice(?int $id,array $header,array $lines,?UploadedFile $file=null): Invoice {
        return $this->transaction(function(array &$paths) use($id,$header,$lines,$file){
            $existing=$id!==null?$this->scopedInvoice($id):null;
            if($existing&&$existing->status!=='draft') $this->fail('Doar facturile draft pot fi editate. Folosește storno pentru corecții.');
            $prepared=$this->prepare($header,$lines);$h=$prepared['header'];
            if(Invoice::withTrashed()->where('supplier_id',$h['supplier_id'])->where('number',$h['number'])->when($id!==null,fn($q)=>$q->where('id','<>',$id))->exists()) $this->fail('Există deja o factură cu acest număr la furnizor.');
            $invoice=$existing??new Invoice;
            $invoice->fill($h)->save();
            if($existing) foreach(InvoiceLine::where('invoice_id',$invoice->id)->get() as $old){
                foreach(InvoiceLineAllocation::where('invoice_line_id',$old->id)->get() as $allocation) $allocation->delete();
                $old->delete();
            }
            foreach($prepared['lines'] as $entry){
                $line=InvoiceLine::create(['invoice_id'=>$invoice->id,...$entry['data']]);
                foreach($entry['allocations'] as $allocation) InvoiceLineAllocation::create(['invoice_line_id'=>$line->id,...$allocation]);
            }
            if($file){
                $path=$this->store($file,$paths);
                InvoiceAttachment::create(['invoice_id'=>$invoice->id,'path'=>$path,'original_name'=>mb_substr(basename($file->getClientOriginalName()),0,255),'mime_type'=>$file->getMimeType(),'size_bytes'=>$file->getSize()]);
            }
            if($invoice->status==='finalized'&&$invoice->original_invoice_id){
                $original=$this->scopedInvoice($invoice->original_invoice_id);
                if($this->credited($original)>$original->total_minor) $this->fail('Stornările cumulate depășesc totalul facturii originale.');
                // Corrections may occur in another month, but cannot move the original expense to a different category/center.
                $source=InvoiceLine::where('invoice_id',$original->id)->get()->groupBy(fn($l)=>implode(':',[$l->department_id,$l->cost_center_id,$l->expense_category_id]));
                $creditIds=Invoice::where('original_invoice_id',$original->id)->where('document_type','storno')->whereIn('status',['finalized','partially_paid','paid'])->select('id');
                $corrected=InvoiceLine::whereIn('invoice_id',$creditIds)->get()->groupBy(fn($l)=>implode(':',[$l->department_id,$l->cost_center_id,$l->expense_category_id]));
                // The same constraint is necessary in budget currency: per-line
                // rounding can make two foreign-currency credits exceed a single
                // original allocation even when their foreign gross totals match.
                $sourceAllocations=InvoiceLineAllocation::whereIn('invoice_line_id',$source->flatten(1)->pluck('id'))->get()->groupBy('invoice_line_id');
                $creditAllocations=InvoiceLineAllocation::whereIn('invoice_line_id',$corrected->flatten(1)->pluck('id'))->get()->groupBy('invoice_line_id');
                $ronTotal=static function($lines,$allocations,string $column='amount_minor'): int {
                    $total=0;
                    foreach($lines as $l) foreach($allocations->get($l->id,collect()) as $a) $total=MinorMoney::signedTotal($total+$a->{$column});
                    return $total;
                };
                foreach($corrected as $key=>$items) {
                    if(!$source->has($key)||$items->sum('total_minor')>$source[$key]->sum('total_minor')) $this->fail('Stornarea depășește valoarea originală pentru una dintre combinațiile categorie/centru de cost.');
                    foreach(['subtotal_minor','tax_minor'] as $column) if($items->sum($column)>$source[$key]->sum($column)) $this->fail('Stornările depășesc subtotalul sau TVA original pe categorie.');
                    if($ronTotal($items,$creditAllocations,'net_amount_minor')>$ronTotal($source[$key],$sourceAllocations,'net_amount_minor')) $this->fail('Stornările depășesc alocarea netă originală în RON.');
                    if($ronTotal($items,$creditAllocations)>$ronTotal($source[$key],$sourceAllocations)) $this->fail('Stornările depășesc alocarea originală în RON din cauza rotunjirii valutare. Verifică repartizarea liniilor.');
                }
                $this->refreshStatus($original);
            }
            return $invoice->fresh();
        });
    }
    public function credited(Invoice $invoice): int {
        Gate::authorize('view',$invoice);
        return MinorMoney::total(Invoice::where('original_invoice_id',$invoice->id)->where('document_type','storno')->whereIn('status',['finalized','paid','partially_paid'])->sum('total_minor'));
    }
    public function balance(Invoice $invoice): array {
        Gate::authorize('view',$invoice);
        $paid=MinorMoney::total(InvoicePayment::where('invoice_id',$invoice->id)->sum('amount_minor'));
        $credited=$invoice->document_type==='normal'?$this->credited($invoice):0;
        $net=$invoice->total_minor-$credited-$paid;
        return ['paid'=>$paid,'credited'=>$credited,'remaining'=>$invoice->document_type==='storno'||in_array($invoice->status,['draft','cancelled'],true)?0:max(0,$net),'credit_balance'=>max(0,-$net)];
    }
    private function refreshStatus(Invoice $invoice): void {
        if($invoice->document_type!=='normal'||in_array($invoice->status,['draft','cancelled'],true)) return;
        $balance=$this->balance($invoice);
        $status=$balance['paid']===0 && $balance['credited']===$invoice->total_minor?'fully_credited'
            :($balance['remaining']===0?'paid':($balance['paid']>0?'partially_paid':'finalized'));
        $invoice->update(['status'=>$status]);
    }
    public function payment(int $invoiceId,array $input,?UploadedFile $file=null): InvoicePayment {
        return $this->transaction(function(array &$paths) use($invoiceId,$input,$file){
            $invoice=$this->scopedInvoice($invoiceId);
            if($invoice->document_type!=='normal'||!in_array($invoice->status,['finalized','partially_paid'],true)) $this->fail('Factura nu acceptă plăți.');
            $v=Validator::make($input,['date'=>'required|date_format:Y-m-d','amount'=>'required','method'=>'required|in:transfer,cash,card,other','account'=>'required|string|max:120','note'=>'nullable|string|max:2000'])->validate();
            $amount=InvoiceMath::money($v['amount']);
            if($amount<=0||$amount>$this->balance($invoice)['remaining']) $this->fail('Plata trebuie să fie pozitivă și cel mult egală cu restul de plată.');
            $record=InvoicePayment::create(['invoice_id'=>$invoice->id,'date'=>$v['date'],'amount_minor'=>$amount,'method'=>$v['method'],'account'=>$v['account'],'note'=>$v['note']??null,'attachment_path'=>$this->store($file,$paths)]);
            $this->refreshStatus($invoice);
            return $record;
        });
    }
    public function removePayment(int $invoiceId,int $paymentId): void {
        $this->transaction(function(array &$paths) use($invoiceId,$paymentId){
            $invoice=$this->scopedInvoice($invoiceId);
            $payment=InvoicePayment::where('invoice_id',$invoice->id)->find($paymentId);
            abort_unless($payment,404);Gate::authorize('delete',$payment);
            $payment->delete();$this->refreshStatus($invoice);
        });
    }
    public function cancelInvoice(int $id): void {
        $this->transaction(function(array &$paths) use($id){
            $invoice=$this->scopedInvoice($id);
            if($invoice->status==='cancelled') return;
            if(InvoicePayment::where('invoice_id',$id)->exists()||$this->credited($invoice)>0) $this->fail('Corectează mai întâi plățile sau stornările asociate.');
            $invoice->update(['status'=>'cancelled']);
            if($invoice->original_invoice_id) $this->refreshStatus($this->scopedInvoice($invoice->original_invoice_id));
        });
    }
    public function saveExpense(?int $id,array $input,?UploadedFile $file=null): Expense {
        return $this->transaction(function(array &$paths) use($id,$input,$file){
            $record=$id!==null?Expense::find($id):new Expense;abort_unless($record,404);
            if($id!==null){Gate::authorize('update',$record);if($record->status!=='draft') $this->fail('Doar cheltuielile draft pot fi editate.');}
            $v=Validator::make($input,['date'=>'required|date_format:Y-m-d','period'=>['required','regex:/^(20[0-9]{2}|2100)-(0[1-9]|1[0-2])$/'],'description'=>'required|string|max:255',
                'supplier_id'=>'nullable|integer|min:1','amount'=>'required','tax'=>'nullable','status'=>'required|in:draft,finalized','document_type'=>'required|in:normal,storno','original_expense_id'=>'nullable|integer|min:1',
                'department_id'=>'required|integer','cost_center_id'=>'required|integer','expense_category_id'=>'required|integer'])->validate();
            $dims=$this->dimensions($v);$amount=InvoiceMath::money($v['amount']);$tax=InvoiceMath::money($v['tax']??'0');
            if($amount<=0||$tax>$amount) $this->fail('Totalul brut trebuie să fie pozitiv, iar TVA să nu depășească totalul.');
            $supplier=empty($v['supplier_id'])?null:$this->supplier($v['supplier_id'])->id;
            $original=null;
            if($v['document_type']==='storno'){
                $original=Expense::where('status','finalized')->where('document_type','normal')->find($v['original_expense_id']??null);
                if(!$original||$original->supplier_id!=$supplier||$original->expense_category_id!=$dims['expense_category_id']||$original->department_id!=$dims['department_id']||$original->cost_center_id!=$dims['cost_center_id']) $this->fail('Storno trebuie să refere o cheltuială finalizată cu aceleași dimensiuni și furnizor.');
                $already=MinorMoney::total(Expense::where('original_expense_id',$original->id)->where('status','finalized')->when($id!==null,fn($q)=>$q->where('id','<>',$id))->sum('amount_minor'));
                $creditTax=MinorMoney::total(Expense::where('original_expense_id',$original->id)->where('status','finalized')->when($id!==null,fn($q)=>$q->where('id','<>',$id))->sum('tax_minor'));
                if($v['status']==='finalized'&&($already+$amount>$original->amount_minor||$creditTax+$tax>$original->tax_minor||$already-$creditTax+$amount-$tax>$original->amount_minor-$original->tax_minor)) $this->fail('Stornările depășesc totalul, TVA sau valoarea netă a cheltuielii originale.');
            }
            [$year,$month]=array_map('intval',explode('-',$v['period']));new Period($year,$month);
            $path=$file?$this->store($file,$paths):$record->attachment_path;
            $record->fill([...$dims,'supplier_id'=>$supplier,'date'=>$v['date'],'year'=>$year,'month'=>$month,'description'=>trim($v['description']),
                'amount_minor'=>$amount,'tax_minor'=>$tax,'status'=>$v['status'],'document_type'=>$v['document_type'],'original_expense_id'=>$original?->id,'attachment_path'=>$path])->save();
            return $record;
        });
    }
    public function cancelExpense(int $id): void {
        $this->transaction(function(array &$paths) use($id){
            $expense=Expense::find($id);abort_unless($expense,404);Gate::authorize('update',$expense);
            if(Expense::where('original_expense_id',$id)->where('status','finalized')->exists()) $this->fail('Anulează mai întâi stornările asociate.');
            $expense->update(['status'=>'cancelled']);
        });
    }
}
