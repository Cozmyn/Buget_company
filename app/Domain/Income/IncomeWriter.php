<?php
namespace App\Domain\Income;

use App\Domain\Audit\AuditTrail;
use App\Domain\Documents\{PrivateDocuments,OrphanDocuments};
use App\Domain\Expenses\InvoiceMath;
use App\Models\{Company,Income,Department,CostCenter,IncomeCategory,Customer};
use App\Support\{CompanyContext,MinorMoney,Period};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Gate,Storage,Validator};
use Illuminate\Validation\ValidationException;

final class IncomeWriter
{
    private function fail(string $message): never {throw ValidationException::withMessages(['income'=>$message]);}
    private function transaction(callable $fn): mixed {
        Gate::authorize('record-finance');$paths=[];
        try {
            return DB::transaction(function()use($fn,&$paths){
                Company::whereKey(app(CompanyContext::class)->requireId())->lockForUpdate()->firstOrFail();
                Gate::authorize('record-finance');return $fn($paths);
            });
        }catch(\Throwable $e){
            foreach($paths as $path)try{Storage::disk(PrivateDocuments::DISK)->delete($path);}catch(\Throwable $cleanup){report($cleanup);}
            throw $e;
        }
    }
    private function scoped(int $id): Income {
        $record=Income::find($id);abort_unless($record,404);Gate::authorize('update',$record);return $record;
    }
    private function dimensions(array $v): array {
        $d=Department::where('active',true)->find($v['department_id']??null);
        $c=CostCenter::where('active',true)->where('department_id',$d?->id)->find($v['cost_center_id']??null);
        $cat=IncomeCategory::where('active',true)->find($v['income_category_id']??null);
        if(!$d||!$c||!$cat||IncomeCategory::where('parent_id',$cat->id)->exists()||($cat->parent_id&&!IncomeCategory::where('active',true)->whereKey($cat->parent_id)->exists()))
            $this->fail('Alege o categorie de venit finală, un departament și un centru activ din companie.');
        return ['department_id'=>$d->id,'cost_center_id'=>$c->id,'income_category_id'=>$cat->id];
    }
    public function prepare(array $input): array {
        $v=Validator::make($input,[
            'source'=>'required|in:manual,invoice','invoice_number'=>'nullable|string|max:100',
            'date'=>'required|date_format:Y-m-d','received_date'=>'nullable|date_format:Y-m-d',
            'description'=>'required|string|max:255','customer_id'=>'nullable|integer|min:1',
            'department_id'=>'required|integer|min:1','cost_center_id'=>'required|integer|min:1','income_category_id'=>'required|integer|min:1',
            'amount'=>'required','tax'=>'nullable','status'=>'required|in:draft,finalized,received',
            'document_type'=>'required|in:normal,storno','original_income_id'=>'nullable|integer|min:1','recurring_monthly'=>'required|boolean',
        ])->validate();
        foreach(['date','received_date'] as $field) if(!empty($v[$field])&&((int)substr($v[$field],0,4)<2000||(int)substr($v[$field],0,4)>2100))$this->fail('Data trebuie să fie între anii 2000 și 2100.');
        $received=$v['received_date']??null;
        if($v['status']==='received'&&!$received)$this->fail('Completează data încasării.');
        if($v['status']==='draft'&&$received)$this->fail('Un draft nu poate avea o încasare. Finalizează documentul.');
        $number=$v['source']==='invoice'?trim($v['invoice_number']??''):null;
        if($v['source']==='invoice'&&$v['status']!=='draft'&&$number==='')$this->fail('Numărul facturii de vânzare este obligatoriu la finalizare.');
        $customer=null;
        if(!empty($v['customer_id'])){
            $customer=Customer::where('active',true)->find($v['customer_id']);
            if(!$customer)$this->fail('Alege un client activ din companie.');
        }
        $amount=InvoiceMath::money($v['amount']);$tax=InvoiceMath::money(($v['tax']??'')?:'0');
        if($amount<=0||$tax>$amount)$this->fail('Suma brută trebuie să fie pozitivă, iar TVA cel mult egală cu aceasta.');
        if($v['document_type']==='storno'&&$v['recurring_monthly'])$this->fail('O stornare nu poate fi recurentă.');
        return [...$this->dimensions($v),'customer_id'=>$customer?->id,'source'=>$v['source'],'invoice_number'=>$number?:null,
            'date'=>$v['date'],'received_date'=>$received?:null,'description'=>trim($v['description']),'amount_minor'=>$amount,'tax_minor'=>$tax,
            'status'=>$v['status']==='draft'?'draft':($received?'received':'finalized'),'document_type'=>$v['document_type'],
            'original_income_id'=>$v['document_type']==='storno'?($v['original_income_id']??null):null,'recurring_monthly'=>(bool)$v['recurring_monthly']];
    }
    public function save(?int $id,array $input,?UploadedFile $file=null,bool $removeAttachment=false): Income {
        return $this->transaction(function(array &$paths)use($id,$input,$file,$removeAttachment){
            $record=$id!==null?$this->scoped($id):new Income;
            if($id!==null&&$record->status!=='draft')$this->fail('Numai drafturile sunt editabile. Corectează venitul finalizat prin storno.');
            $data=$this->prepare($input);
            if($data['invoice_number']!==null&&Income::withTrashed()->where('source','invoice')->where('invoice_number',$data['invoice_number'])->when($id!==null,fn($q)=>$q->where('id','<>',$id))->exists())
                $this->fail('Numărul facturii de vânzare există deja în companie.');
            if($record->recurrence_source_id){
                if($data['recurring_monthly']||$data['document_type']!=='normal')$this->fail('Un draft generat nu poate deveni o sursă recurentă sau storno.');
                if(substr($data['date'],0,7)!==$record->recurrence_month->format('Y-m'))$this->fail('Data documentului generat trebuie să rămână în luna apariției.');
            }
            if($data['document_type']==='storno'){
                $original=Income::where('document_type','normal')->whereIn('status',IncomeRecognition::REALIZED_STATUSES)->find($data['original_income_id']);
                if(!$original||$original->id===$id)$this->fail('Alege un venit normal, finalizat, din companie.');
                foreach(['source','customer_id','department_id','cost_center_id','income_category_id'] as $key)
                    if($original->{$key}!=$data[$key])$this->fail('Storno trebuie să aibă același client, tip și dimensiuni ca originalul.');
                if($data['status']!=='draft'){
                    $credits=Income::where('original_income_id',$original->id)->whereIn('status',IncomeRecognition::REALIZED_STATUSES);
                    $gross=MinorMoney::total((clone $credits)->sum('amount_minor'))+$data['amount_minor'];
                    $tax=MinorMoney::total((clone $credits)->sum('tax_minor'))+$data['tax_minor'];
                    if($gross>$original->amount_minor||$tax>$original->tax_minor||$gross-$tax>$original->amount_minor-$original->tax_minor)
                        $this->fail('Stornările cumulate depășesc totalul brut, TVA sau netul original.');
                }
            }
            if($file&&$removeAttachment)$this->fail('Alege eliminarea sau înlocuirea documentului.');
            $old=$record->attachment_path;
            $path=$removeAttachment?null:$old;
            if($file){$path=app(PrivateDocuments::class)->store($file);$paths[]=$path;}
            $record->fill([...$data,'attachment_path'=>$path])->save();
            if($old!==$path){
                app(AuditTrail::class)->record('incomes',$record->id,'updated',['attachment'=>$old?'Document existent':null],['attachment'=>$path?($old?'Document înlocuit':'Document adăugat'):null]);
                app(OrphanDocuments::class)->afterCommit((int)$record->company_id,$old);
            }
            return $record->fresh();
        });
    }
    public function receive(int $id,string $date): void {
        $this->transaction(function(array &$paths)use($id,$date){
            $record=$this->scoped($id);
            if(!in_array($record->status,IncomeRecognition::REALIZED_STATUSES,true))$this->fail('Doar documentele finalizate pot fi marcate încasate.');
            Validator::make(['date'=>$date],['date'=>'required|date_format:Y-m-d'])->validate();
            if((int)substr($date,0,4)<2000||(int)substr($date,0,4)>2100)$this->fail('Data trebuie să fie între anii 2000 și 2100.');
            $record->update(['received_date'=>$date,'status'=>'received']);
        });
    }
    public function clearReceipt(int $id): void {
        $this->transaction(function(array &$paths)use($id){
            $record=$this->scoped($id);
            if(!in_array($record->status,IncomeRecognition::REALIZED_STATUSES,true)||!$record->received_date)$this->fail('Documentul nu are o dată de încasare.');
            $record->update(['received_date'=>null,'status'=>'finalized']);
        });
    }
    public function cancel(int $id): void {
        $this->transaction(function(array &$paths)use($id){
            $r=$this->scoped($id);
            if($r->status==='cancelled')return;
            if($r->status==='draft')$this->fail('Folosește Șterge draftul.');
            if(Income::where('original_income_id',$id)->whereIn('status',IncomeRecognition::REALIZED_STATUSES)->exists())$this->fail('Anulează mai întâi stornările asociate.');
            $r->update(['status'=>'cancelled','recurring_monthly'=>false]);
        });
    }
    public function discard(int $id): void {
        $this->transaction(function(array &$paths)use($id){
            $r=$this->scoped($id);
            if($r->status!=='draft')$this->fail('Numai drafturile pot fi șterse fizic.');
            if(Income::withTrashed()->where(fn($q)=>$q->where('original_income_id',$id)->orWhere('recurrence_source_id',$id))->exists())$this->fail('Draftul are referințe și nu poate fi eliminat.');
            app(AuditTrail::class)->record('incomes',$id,'deleted',['discarded_draft'=>$r->only(['description','source','invoice_number','amount_minor','tax_minor','date','recurrence_source_id','recurrence_month'])],[]);
            $path=$r->attachment_path;$company=(int)$r->company_id;$r->forceDelete();
            app(OrphanDocuments::class)->afterCommit($company,$path);
        });
    }
    public function stopRecurrence(int $id): void {
        $this->transaction(function(array &$paths)use($id){$r=$this->scoped($id);if(!$r->recurring_monthly)$this->fail('Venitul nu are o recurență activă.');$r->update(['recurring_monthly'=>false]);});
    }
    /** Explicit generation: never create realized income, invented invoice numbers or receipts. */
    public function generate(int $id,Period $period): Income {
        return $this->transaction(function(array &$paths)use($id,$period){
            $source=$this->scoped($id);
            if(!$source->recurring_monthly||$source->recurrence_source_id||$source->document_type!=='normal'||!in_array($source->status,IncomeRecognition::REALIZED_STATUSES,true))
                $this->fail('Alege un venit normal, finalizat, cu recurență activă.');
            if($period->month===null)$this->fail('Selectează o lună pentru generare.');
            $month=$period->start()->format('Y-m-d');
            if($month<=$source->date->format('Y-m-01'))$this->fail('Luna recurentă trebuie să fie ulterioară documentului sursă.');
            $existing=Income::withTrashed()->where('recurrence_source_id',$id)->whereDate('recurrence_month',$month)->first();
            if($existing){
                if($existing->trashed())$this->fail('Apariția lunară există în istoric.');
                return $existing;
            }
            $this->dimensions($source->getAttributes());
            if($source->customer_id&&!Customer::where('active',true)->whereKey($source->customer_id)->exists())$this->fail('Clientul sursă nu mai este activ.');
            $date=$period->start()->modify('+'.(min((int)$source->date->format('j'),(int)$period->start()->format('t'))-1).' days')->format('Y-m-d');
            return Income::create([...$source->only(['source','customer_id','department_id','cost_center_id','income_category_id','description','amount_minor','tax_minor']),
                'date'=>$date,'received_date'=>null,'invoice_number'=>null,'status'=>'draft','document_type'=>'normal','recurring_monthly'=>false,
                'recurrence_source_id'=>$source->id,'recurrence_month'=>$month]);
        });
    }
}
