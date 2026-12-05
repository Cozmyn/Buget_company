<?php
namespace App\Livewire\Pages;

use App\Domain\Expenses\{BudgetImpact,ExpenseLedger,FinancialWriter,InvoiceMath};
use App\Models\{Department,CostCenter,ExpenseCategory,Supplier,Invoice,InvoiceLine,InvoiceLineAllocation,InvoicePayment,InvoiceAttachment,Expense};
use App\Livewire\Workspace;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\{Locked,On};
use Livewire\WithPagination;
use Livewire\WithFileUploads;

final class InvoiceList extends Workspace
{
    use WithPagination,WithFileUploads;
    protected const SECTION='cheltuieli';
    protected const VIEW='livewire.pages.invoice-list';

    #[Locked] public string $type='invoices';
    public array $filters=['search'=>'','supplier'=>'','category'=>'','department'=>'','center'=>'','status'=>''];
    #[Locked] public string $sort='date';
    #[Locked] public string $direction='desc';
    #[Locked] public string $panel='';
    #[Locked] public int $step=1;
    #[Locked] public ?int $editingId=null;
    #[Locked] public ?int $detailId=null;
    public array $header=[];
    public array $lines=[];
    public array $manual=[];
    public array $payment=[];
    public array $removeAttachments=[];
    public string $replaceAttachment='';
    public bool $removeManualAttachment=false;
    public $attachment=null;
    public $paymentAttachment=null;

    private function currentMonth(): string {
        $p=$this->period();return sprintf('%04d-%02d',$p->year,$p->month??(now()->year===$p->year?now()->month:1));
    }
    private function newLine(): array {
        return ['id'=>null,'client_key'=>(string)\Illuminate\Support\Str::uuid(),'description'=>'','department_id'=>'','cost_center_id'=>'','expense_category_id'=>'','quantity'=>'1','unit_price'=>'','vat'=>'0','start'=>$this->currentMonth(),'count'=>'1','allocations'=>[]];
    }
    private function defaults(): void {
        $this->header=['supplier_id'=>'','supplier_tax_id'=>'','number'=>'','invoice_date'=>now()->toDateString(),'due_date'=>'','currency'=>'RON','rate'=>'1','document_type'=>'normal','original_invoice_id'=>'','status'=>'finalized'];
        $this->lines=[$this->newLine()];
        $this->manual=['date'=>now()->toDateString(),'period'=>$this->currentMonth(),'description'=>'','supplier_id'=>'','department_id'=>'','cost_center_id'=>'','expense_category_id'=>'','amount'=>'','tax'=>'0','status'=>'finalized','document_type'=>'normal','original_expense_id'=>''];
        $this->payment=['date'=>now()->toDateString(),'amount'=>'','method'=>'transfer','account'=>'','note'=>''];
        $this->attachment=null;$this->paymentAttachment=null;$this->removeAttachments=[];$this->replaceAttachment='';$this->removeManualAttachment=false;
    }
    public function mount(): void {parent::mount();$this->defaults();}
    #[On('period-changed')]
    public function refreshPeriod(): void {$this->resetPage();}
    public function setType(string $type): void {
        abort_unless(in_array($type,['invoices','manual'],true),404);
        $this->type=$type;$this->clearFilters();$this->closePanel();
    }
    public function updatedFilters($value,$key): void {
        if($key==='department')$this->filters['center']='';
        $this->resetPage();
    }
    public function clearFilters(): void {$this->reset('filters');$this->resetPage();}
    public function sortBy(string $sort): void {
        abort_unless(in_array($sort,['date','partner','number','total','paid','status'],true),404);
        $this->direction=$this->sort===$sort&&$this->direction==='asc'?'desc':'asc';
        $this->sort=$sort;$this->resetPage();
    }
    public function closePanel(): void {
        $this->panel='';$this->editingId=null;$this->detailId=null;$this->step=1;$this->resetValidation();$this->defaults();$this->resetPage('historyPage');
    }
    public function newInvoice(): void {Gate::authorize('record-finance');$this->closePanel();$this->panel='invoice';}
    public function newExpense(): void {Gate::authorize('record-finance');$this->closePanel();$this->panel='manual';}
    public function updatedHeader($value,$key): void {
        if($key==='supplier_id'){
            $supplier=Supplier::find((int)$value);$this->header['supplier_tax_id']=$supplier?->tax_id??'';
            $this->header['original_invoice_id']='';
        }
        if($key==='currency'&&$value==='RON')$this->header['rate']='1';
        if($key==='document_type'&&$value==='normal')$this->header['original_invoice_id']='';
    }
    public function updatedLines($value,$key): void {
        if(preg_match('/^(\d+)\.department_id$/',$key,$m))$this->lines[(int)$m[1]]['cost_center_id']='';
    }
    public function updatedManual($value,$key): void {
        if($key==='department_id')$this->manual['cost_center_id']='';
        if($key==='document_type'&&$value==='normal')$this->manual['original_expense_id']='';
    }
    private function requirePanel(string $panel): void {Gate::authorize('record-finance');abort_unless($this->panel===$panel,404);}
    public function addLine(): void {
        $this->requirePanel('invoice');abort_unless($this->step===2,404);
        if(count($this->lines)>=100)throw ValidationException::withMessages(['finance'=>'Maximum 100 linii.']);
        $this->lines[]=$this->newLine();
    }
    public function removeLine(int $i): void {
        $this->requirePanel('invoice');abort_unless($this->step===2&&isset($this->lines[$i]),404);
        if(count($this->lines)>1){unset($this->lines[$i]);$this->lines=array_values($this->lines);}
    }
    public function nextStep(): void {
        $this->requirePanel('invoice');$this->resetValidation();
        $writer=app(FinancialWriter::class);
        if($this->step===1){$writer->header($this->header);$this->step=2;return;}
        if($this->step===2){
            $prepared=$writer->prepare($this->header,$this->lines,false);
            foreach($prepared['lines'] as $i=>$entry){
                if(!$this->lines[$i]['allocations'])$this->lines[$i]['allocations']=InvoiceMath::spread($entry['ron'],$this->lines[$i]['start'],1);
            }
            $this->step=3;
        }
    }
    public function previousStep(): void {$this->requirePanel('invoice');$this->step=max(1,$this->step-1);$this->resetValidation();}
    public function spreadLine(int $i): void {
        $this->requirePanel('invoice');abort_unless($this->step===3&&isset($this->lines[$i]),404);
        $h=app(FinancialWriter::class)->header($this->header);$line=$this->lines[$i];
        $this->lines[$i]['allocations']=InvoiceMath::spread(InvoiceMath::line($line,$h['exchange_rate_micros'])['ron_minor'],$line['start'],(int)$line['count']);
    }
    public function addAllocation(int $i): void {
        $this->requirePanel('invoice');abort_unless($this->step===3&&isset($this->lines[$i]),404);
        if(count($this->lines[$i]['allocations'])<60)$this->lines[$i]['allocations'][]=['period'=>$this->currentMonth(),'amount'=>'0'];
    }
    public function removeAllocation(int $i,int $j): void {
        $this->requirePanel('invoice');abort_unless($this->step===3&&isset($this->lines[$i]['allocations'][$j]),404);
        if(count($this->lines[$i]['allocations'])>1){unset($this->lines[$i]['allocations'][$j]);$this->lines[$i]['allocations']=array_values($this->lines[$i]['allocations']);}
    }
    public function saveInvoice(): void {
        $this->requirePanel('invoice');abort_unless($this->step===3,404);
        $record=app(FinancialWriter::class)->saveInvoice($this->editingId,$this->header,$this->lines,$this->attachment,$this->removeAttachments,$this->replaceAttachment===''?null:(int)$this->replaceAttachment);
        $this->type='invoices';$this->closePanel();$this->showDetail($record->id);$this->resetPage();
        $this->dispatch('toast',message:'Factura a fost salvată.');
    }
    public function saveExpense(): void {
        $this->requirePanel('manual');
        $record=app(FinancialWriter::class)->saveExpense($this->editingId,$this->manual,$this->attachment,$this->removeManualAttachment);
        $this->type='manual';$this->closePanel();$this->showDetail($record->id);$this->resetPage();$this->dispatch('toast',message:'Cheltuiala a fost salvată.');
    }
    public function showDetail(int $id): void {
        $model=$this->type==='invoices'?Invoice::class:Expense::class;
        $record=$model::find($id);abort_unless($record,404);Gate::authorize('view',$record);
        $this->closePanel();$this->detailId=$id;$this->panel='detail';
    }
    public function editDraft(): void {
        $this->requirePanel('detail');$id=$this->detailId;
        $model=$this->type==='invoices'?Invoice::class:Expense::class;$r=$model::find($id);abort_unless($r,404);Gate::authorize('update',$r);
        if($r->status!=='draft')throw ValidationException::withMessages(['finance'=>'Numai drafturile pot fi editate.']);
        $this->closePanel();$this->editingId=$id;
        if($this->type==='invoices'){
            $this->panel='invoice';
            $this->header=['supplier_id'=>(string)$r->supplier_id,'supplier_tax_id'=>$r->supplier_tax_id??'','number'=>$r->number,'invoice_date'=>$r->invoice_date->toDateString(),'due_date'=>$r->due_date?->toDateString()??'','currency'=>$r->currency,'rate'=>intdiv($r->exchange_rate_micros,1000000).'.'.str_pad((string)($r->exchange_rate_micros%1000000),6,'0',STR_PAD_LEFT),'document_type'=>$r->document_type,'original_invoice_id'=>(string)$r->original_invoice_id,'status'=>'draft'];
            $this->lines=[];
            foreach(InvoiceLine::where('invoice_id',$id)->orderBy('id')->get() as $line){
                $alloc=InvoiceLineAllocation::where('invoice_line_id',$line->id)->orderBy('year')->orderBy('month')->get()->map(fn($a)=>['period'=>sprintf('%04d-%02d',$a->year,$a->month),'amount'=>InvoiceMath::input($a->amount_minor)])->all();
                $this->lines[]=['id'=>$line->id,'description'=>$line->description,'department_id'=>(string)$line->department_id,'cost_center_id'=>(string)$line->cost_center_id,'expense_category_id'=>(string)$line->expense_category_id,
                    'quantity'=>(string)$line->quantity,'unit_price'=>InvoiceMath::input($line->unit_price_minor),'vat'=>InvoiceMath::input($line->vat_basis_points),'start'=>$alloc[0]['period']??$this->currentMonth(),'count'=>(string)max(1,count($alloc)),'allocations'=>$alloc];
            }
        }else{
            $this->panel='manual';
            $this->manual=['date'=>$r->date->toDateString(),'period'=>sprintf('%04d-%02d',$r->year,$r->month),'description'=>$r->description,'supplier_id'=>(string)$r->supplier_id,'department_id'=>(string)$r->department_id,'cost_center_id'=>(string)$r->cost_center_id,'expense_category_id'=>(string)$r->expense_category_id,'amount'=>InvoiceMath::input($r->amount_minor),'tax'=>InvoiceMath::input($r->tax_minor),'status'=>'draft','document_type'=>$r->document_type,'original_expense_id'=>(string)$r->original_expense_id];
        }
    }
    public function addPayment(): void {
        $this->requirePanel('detail');abort_unless($this->type==='invoices',404);
        app(FinancialWriter::class)->payment($this->detailId,$this->payment,$this->paymentAttachment);
        $this->payment=['date'=>now()->toDateString(),'amount'=>'','method'=>'transfer','account'=>'','note'=>''];$this->paymentAttachment=null;$this->resetValidation();
        $this->dispatch('toast',message:'Plata a fost înregistrată. Bugetul nu a fost modificat.');
    }
    public function removePayment(int $id): void {
        $this->requirePanel('detail');abort_unless($this->type==='invoices',404);
        app(FinancialWriter::class)->removePayment($this->detailId,$id);$this->dispatch('toast',message:'Înregistrarea plății a fost anulată.');
    }
    public function discardDraft(): void {
        $this->requirePanel('detail');
        $writer=app(FinancialWriter::class);
        if($this->type==='invoices')$writer->discardInvoice($this->detailId);else $writer->discardExpense($this->detailId);
        $this->closePanel();$this->resetPage();$this->dispatch('toast',message:'Draftul a fost șters definitiv. Istoricul de audit a fost păstrat.');
    }
    public function cancelRecord(): void {
        $this->requirePanel('detail');
        $writer=app(FinancialWriter::class);
        if($this->type==='invoices')$writer->cancelInvoice($this->detailId);else $writer->cancelExpense($this->detailId);
        $this->dispatch('toast',message:'Documentul a fost anulat.');
    }
    protected function pageData(): array {
        $ledger=app(ExpenseLedger::class);
        $filters=array_intersect_key($this->filters,array_flip(['search','supplier','category','department','center','status']));
        $filters=array_map(fn($v)=>is_scalar($v)?(string)$v:'',$filters);
        $data=$ledger->data($this->period(),$this->type,$filters,$this->sort,$this->direction);
        $suppliers=Supplier::orderBy('name')->get();$departments=Department::orderBy('name')->get();$centers=CostCenter::orderBy('name')->get();
        $categories=ExpenseCategory::orderBy('name')->get();
        $parentIds=$categories->pluck('parent_id')->filter()->unique()->all();
        $leafCategories=$categories->filter(fn($c)=>$c->active&&!in_array($c->id,$parentIds)&&(!$c->parent_id||$categories->firstWhere('id',$c->parent_id)?->active));
        $originalInvoices=$this->panel==='invoice'&&($this->header['document_type']??'')==='storno'?Invoice::where('supplier_id',(int)($this->header['supplier_id']??0))->where('document_type','normal')->whereIn('status',['finalized','partially_paid','paid'])->orderByDesc('invoice_date')->limit(200)->get():collect();
        $originalExpenses=$this->panel==='manual'&&($this->manual['document_type']??'')==='storno'?Expense::where('document_type','normal')->where('status','finalized')->latest('date')->limit(200)->get():collect();
        $draftAttachments=$this->panel==='invoice'&&$this->editingId?InvoiceAttachment::where('invoice_id',$this->editingId)->get():collect();
        $draftManualAttachment=$this->panel==='manual'&&$this->editingId?Expense::find($this->editingId)?->attachment_path:null;
        $periods=[];
        if($this->panel==='invoice'&&$this->step===3) foreach(array_slice($this->lines,0,100) as $line){
            if(!is_array($line)||!is_array($line['allocations']??null))continue;
            foreach(array_slice($line['allocations'],0,60) as $a) if(is_array($a))$periods[]=$a['period']??null;
        }
        if($this->panel==='manual')$periods[]=$this->manual['period']??null;
        $prepared=null;$impact=null;$previewError=null;
        if($this->panel==='invoice'&&$this->step>=2){
            try{
                $prepared=app(FinancialWriter::class)->prepare($this->header,$this->lines,$this->step===3);
                if($this->step===3)$impact=app(BudgetImpact::class)->preview($prepared,$this->editingId);
            }catch(ValidationException $e){$previewError=collect($e->errors())->flatten()->first();}
        }elseif($this->panel==='manual'){
            try{
                $dims=app(FinancialWriter::class)->dimensions($this->manual);
                $amount=InvoiceMath::money($this->manual['amount']??'');
                $tax=InvoiceMath::money($this->manual['tax']??'0');
                if($tax>$amount)throw new \InvalidArgumentException('TVA invalid.');
                if(!preg_match('/\A(20[0-9]{2}|2100)-(0[1-9]|1[0-2])\z/',(string)($this->manual['period']??''))) throw new \InvalidArgumentException('Perioadă invalidă.');
                [$y,$m]=array_map('intval',explode('-',$this->manual['period']));
                $impact=app(BudgetImpact::class)->preview(['header'=>['document_type'=>$this->manual['document_type']],'lines'=>[['data'=>$dims,'allocations'=>[['year'=>$y,'month'=>$m,'amount_minor'=>$amount,'net_amount_minor'=>$amount-$tax]]]]]);
            }catch(\InvalidArgumentException|ValidationException|\ErrorException|\TypeError $e){}
        }
        $detail=null;$detailLines=collect();$allocations=collect();$payments=collect();$attachments=collect();$balance=null;$history=null;
        if($this->panel==='detail'){
            $model=$this->type==='invoices'?Invoice::class:Expense::class;
            $detail=$model::find($this->detailId);abort_unless($detail,404);Gate::authorize('view',$detail);
            if($this->type==='invoices'){
                $detailLines=InvoiceLine::where('invoice_id',$detail->id)->orderBy('id')->get();
                $allocations=InvoiceLineAllocation::whereIn('invoice_line_id',$detailLines->pluck('id'))->orderBy('year')->orderBy('month')->get()->groupBy('invoice_line_id');
                $periods=$allocations->flatten(1)->map(fn($a)=>sprintf('%04d-%02d',$a->year,$a->month))->all();
                $payments=InvoicePayment::where('invoice_id',$detail->id)->orderByDesc('date')->get();
                $attachments=InvoiceAttachment::where('invoice_id',$detail->id)->get();
                $balance=app(FinancialWriter::class)->balance($detail);
            }
            if($this->type==='manual')$periods=[sprintf('%04d-%02d',$detail->year,$detail->month)];
            $history=$ledger->history($this->type,$detail->id);
        }
        $closedPeriods=app(\App\Domain\Budget\ClosedBudgetMonths::class)->matching($periods);
        return $data+compact('suppliers','departments','centers','categories','leafCategories','originalInvoices','originalExpenses','prepared','impact','previewError','draftAttachments','draftManualAttachment','closedPeriods','detail','detailLines','allocations','payments','attachments','balance','history')+['statuses'=>ExpenseLedger::STATUSES];
    }
}
