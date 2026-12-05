<?php
namespace App\Domain\Expenses;

use App\Domain\Documents\PrivateDocuments;
use App\Domain\Documents\OrphanDocuments;
use App\Domain\Audit\AuditTrail;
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
            if($math['ron_minor']>InvoiceMath::MAX_AMOUNT) $this->fail('Valoarea liniei în RON depășește limita documentului.');
            $net=InvoiceMath::ron($math['subtotal_minor'],$h['exchange_rate_micros']);
            $alloc=$withAllocation?NetAllocation::apply(InvoiceMath::allocation($math['ron_minor'],$line['allocations']??[]),$net):[];
            $result[]=['id'=>$line['id']??null,'data'=>['description'=>trim($v['description']),...$this->dimensions($v),...collect($math)->except('ron_minor')->all()],'ron'=>$math['ron_minor'],'net_ron'=>$net,'allocations'=>$alloc];
            $subtotal+=$math['subtotal_minor'];$tax+=$math['tax_minor'];$total+=$math['total_minor'];$ron+=$math['ron_minor'];
            if($total>InvoiceMath::MAX_AMOUNT||$ron>InvoiceMath::MAX_AMOUNT) $this->fail('Factura depășește limita monetară.');
        }
        if($total<=0) $this->fail('Totalul facturii trebuie să fie pozitiv.');
        return ['header'=>[...$h,'subtotal_minor'=>$subtotal,'tax_minor'=>$tax,'total_minor'=>$total],'lines'=>$result,'ron'=>$ron];
    }
    public function saveInvoice(?int $id,array $header,array $lines,?UploadedFile $file=null,array $removeAttachments=[],?int $replaceAttachment=null): Invoice {
        return $this->transaction(function(array &$paths) use($id,$header,$lines,$file,$removeAttachments,$replaceAttachment){
            $existing=$id!==null?$this->scopedInvoice($id):null;
            if($existing&&$existing->status!=='draft') $this->fail('Doar facturile draft pot fi editate. Folosește storno pentru corecții.');
            $prepared=$this->prepare($header,$lines);$h=$prepared['header'];
            if(Invoice::withTrashed()->where('supplier_id',$h['supplier_id'])->where('number',$h['number'])->when($id!==null,fn($q)=>$q->where('id','<>',$id))->exists()) $this->fail('Există deja o factură cu acest număr la furnizor.');
            $invoice=$existing??new Invoice;
            $targetStatus=$h['status'];
            // Keep the parent in draft while applying the diff, including finalization.
            $invoice->fill([...$h,'status'=>'draft'])->save();
            $this->syncDraftLines($invoice,$prepared['lines']);
            $this->syncDraftAttachments($invoice,$file,$paths,$removeAttachments,$replaceAttachment);
            $invoice->update(['status'=>$targetStatus]);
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
                if($this->credited($original)===$original->total_minor) foreach($source as $key=>$items){
                    foreach(['amount_minor','net_amount_minor'] as $column) if($ronTotal($items,$sourceAllocations,$column)!==$ronTotal($corrected->get($key,collect()),$creditAllocations,$column)) $this->fail('Stornarea integrală trebuie să compenseze exact alocările brute și nete în RON.');
                }
                $this->refreshStatus($original);
            }
            return $invoice->fresh();
        });
    }
    /** Existing line IDs are stable; allocations are identified by their unique year/month. */
    private function syncDraftLines(Invoice $invoice,array $entries): void {
        $existing=InvoiceLine::where('invoice_id',$invoice->id)->get()->keyBy('id');
        $seen=[];
        foreach($entries as $entry){
            $id=$entry['id'];
            if($id!==null && $id!==''){
                if(!is_int($id)&&(!is_string($id)||!ctype_digit($id))) $this->fail('Identificator linie invalid.');
                $id=(int)$id;
                if(!$existing->has($id)||isset($seen[$id])) $this->fail('Linie duplicată sau din altă factură.');
                $line=$existing->get($id);$seen[$id]=true;
                $line->fill($entry['data']);if($line->isDirty())$line->save();
            }else{
                $line=InvoiceLine::create(['invoice_id'=>$invoice->id,...$entry['data']]);
            }
            $old=InvoiceLineAllocation::withTrashed()->where('invoice_line_id',$line->id)->get()->keyBy(fn($a)=>$a->year.'-'.$a->month);
            $kept=[];
            foreach($entry['allocations'] as $data){
                $key=$data['year'].'-'.$data['month'];$kept[$key]=true;
                $allocation=$old->get($key);
                if($allocation){
                    if($allocation->trashed())$allocation->restore();
                    $allocation->fill($data);if($allocation->isDirty())$allocation->save();
                }else InvoiceLineAllocation::create(['invoice_line_id'=>$line->id,...$data]);
            }
            foreach($old as $key=>$allocation) if(!isset($kept[$key])) $this->deleteDraftChild($invoice,$allocation,'allocation');
        }
        foreach($existing as $id=>$line) if(!isset($seen[$id])){
            foreach(InvoiceLineAllocation::withTrashed()->where('invoice_line_id',$line->id)->get() as $a) $this->deleteDraftChild($invoice,$a,'allocation');
            $this->deleteDraftChild($invoice,$line,'line');
        }
        // Remove previously soft-deleted draft descendants from older implementations.
        foreach(InvoiceLine::onlyTrashed()->where('invoice_id',$invoice->id)->get() as $line){
            foreach(InvoiceLineAllocation::withTrashed()->where('invoice_line_id',$line->id)->get() as $a)$this->deleteDraftChild($invoice,$a,'allocation');
            $this->deleteDraftChild($invoice,$line,'line');
        }
    }
    private function deleteDraftChild(Invoice $invoice,\Illuminate\Database\Eloquent\Model $record,string $kind): void {
        if($invoice->status!=='draft') $this->fail('Documentul nu mai este draft.');
        $data=$record->getAttributes();
        foreach(['company_id','path','attachment_path','created_at','updated_at','deleted_at'] as $key)unset($data[$key]);
        // Anchor the snapshot to the invoice, not the soon-to-be-deleted child.
        app(AuditTrail::class)->record('invoices',$invoice->id,'deleted',['draft_'.$kind.'_'.$record->id=>$data],[]);
        $record->forceDelete();
    }
    private function syncDraftAttachments(Invoice $invoice,?UploadedFile $file,array &$paths,array $remove,?int $replace): void {
        $existing=InvoiceAttachment::where('invoice_id',$invoice->id)->get()->keyBy('id');
        if($replace!==null && (!$file||!$existing->has($replace)||in_array($replace,$remove))) $this->fail('Alege un atașament existent și un fișier nou pentru înlocuire.');
        foreach($remove as $id){
            if((!is_int($id)&&(!is_string($id)||!ctype_digit($id)))||!$existing->has((int)$id)) $this->fail('Atașament din alt document sau invalid.');
        }
        foreach(array_unique(array_map('intval',$remove)) as $id){
            $a=$existing->get($id);$old=$a->path;
            $this->deleteDraftChild($invoice,$a,'attachment');
            app(OrphanDocuments::class)->afterCommit((int)$invoice->company_id,$old);
        }
        if($file){
            $data=['path'=>$this->store($file,$paths),'original_name'=>mb_substr(basename($file->getClientOriginalName()),0,255),'mime_type'=>$file->getMimeType(),'size_bytes'=>$file->getSize()];
            if($replace!==null){
                $a=$existing->get($replace);$old=$a->path;
                app(AuditTrail::class)->record('invoices',$invoice->id,'updated',['attachment_replaced_'.$a->id=>$a->original_name],['attachment_replaced_'.$a->id=>$data['original_name'].' (fișier nou)']);
                $a->fill($data)->save();
                app(OrphanDocuments::class)->afterCommit((int)$invoice->company_id,$old);
            }else InvoiceAttachment::create(['invoice_id'=>$invoice->id,...$data]);
        }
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
    public function discardInvoice(int $id): void {
        $this->transaction(function(array &$paths) use($id){
            $invoice=$this->scopedInvoice($id);
            if($invoice->status!=='draft') $this->fail('Doar drafturile pot fi șterse fizic.');
            if(InvoicePayment::withTrashed()->where('invoice_id',$id)->exists()||Invoice::withTrashed()->where('original_invoice_id',$id)->exists()) $this->fail('Draftul are referințe financiare și nu poate fi șters.');
            foreach(InvoiceLine::withTrashed()->where('invoice_id',$id)->get() as $line){
                foreach(InvoiceLineAllocation::withTrashed()->where('invoice_line_id',$line->id)->get() as $a)$this->deleteDraftChild($invoice,$a,'allocation');
                $this->deleteDraftChild($invoice,$line,'line');
            }
            foreach(InvoiceAttachment::withTrashed()->where('invoice_id',$id)->get() as $a){
                $path=$a->path;$this->deleteDraftChild($invoice,$a,'attachment');
                app(OrphanDocuments::class)->afterCommit((int)$invoice->company_id,$path);
            }
            app(AuditTrail::class)->record('invoices',$id,'deleted',['discarded_draft'=>$invoice->only(['number','status','currency','total_minor','supplier_id'])],[]);
            $invoice->forceDelete();
        });
    }
    public function discardExpense(int $id): void {
        $this->transaction(function(array &$paths) use($id){
            $record=Expense::find($id);abort_unless($record,404);Gate::authorize('update',$record);
            if($record->status!=='draft') $this->fail('Doar drafturile pot fi șterse fizic.');
            if(Expense::withTrashed()->where('original_expense_id',$id)->exists()) $this->fail('Draftul are referințe financiare și nu poate fi șters.');
            app(AuditTrail::class)->record('expenses',$id,'deleted',['discarded_draft'=>$record->only(['description','status','amount_minor','tax_minor','year','month']),'attachment'=>$record->attachment_path?'Document existent':null],[]);
            $path=$record->attachment_path;$company=(int)$record->company_id;$record->forceDelete();
            app(OrphanDocuments::class)->afterCommit($company,$path);
        });
    }
    public function cancelInvoice(int $id): void {
        $this->transaction(function(array &$paths) use($id){
            $invoice=$this->scopedInvoice($id);
            if($invoice->status==='cancelled') return;
            if($invoice->status==='draft') $this->fail('Folosește Șterge draftul pentru documente nefinalizate.');
            if(InvoicePayment::where('invoice_id',$id)->exists()||$this->credited($invoice)>0) $this->fail('Corectează mai întâi plățile sau stornările asociate.');
            $invoice->update(['status'=>'cancelled']);
            if($invoice->original_invoice_id) $this->refreshStatus($this->scopedInvoice($invoice->original_invoice_id));
        });
    }
    public function saveExpense(?int $id,array $input,?UploadedFile $file=null,bool $removeAttachment=false): Expense {
        return $this->transaction(function(array &$paths) use($id,$input,$file,$removeAttachment){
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
            $oldPath=$record->attachment_path;
            if($removeAttachment&&$file) $this->fail('Alege eliminarea sau înlocuirea documentului, nu ambele.');
            $path=$file?$this->store($file,$paths):($removeAttachment?null:$oldPath);
            $record->fill([...$dims,'supplier_id'=>$supplier,'date'=>$v['date'],'year'=>$year,'month'=>$month,'description'=>trim($v['description']),
                'amount_minor'=>$amount,'tax_minor'=>$tax,'status'=>$v['status'],'document_type'=>$v['document_type'],'original_expense_id'=>$original?->id,'attachment_path'=>$path])->save();
            if($path!==$oldPath){
                app(AuditTrail::class)->record('expenses',$record->id,'updated',['attachment'=>$oldPath?'Document existent':null],['attachment'=>$path?($oldPath?'Document înlocuit':'Document adăugat'):null]);
                app(OrphanDocuments::class)->afterCommit((int)$record->company_id,$oldPath);
            }
            return $record;
        });
    }
    public function cancelExpense(int $id): void {
        $this->transaction(function(array &$paths) use($id){
            $expense=Expense::find($id);abort_unless($expense,404);Gate::authorize('update',$expense);
            if($expense->status==='draft') $this->fail('Folosește Șterge draftul pentru documente nefinalizate.');
            if(Expense::where('original_expense_id',$id)->where('status','finalized')->exists()) $this->fail('Anulează mai întâi stornările asociate.');
            $expense->update(['status'=>'cancelled']);
        });
    }
}
