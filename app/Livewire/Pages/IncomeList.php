<?php
namespace App\Livewire\Pages;

use App\Domain\Budget\{BudgetComparison,ClosedBudgetMonths};
use App\Domain\Income\{IncomeWriter,IncomeRecognition,IncomeStatistics,IncomeLedger};
use App\Domain\Finance\StatisticalBasis;
use App\Domain\Expenses\InvoiceMath;
use App\Models\{Income,IncomeCategory,Department,CostCenter,Customer};
use App\Support\{MinorMoney,Period};
use App\Livewire\Workspace;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\{Locked,On};
use Livewire\WithPagination;
use Livewire\WithFileUploads;

final class IncomeList extends Workspace
{
    use WithPagination,WithFileUploads;
    protected const SECTION='venituri';
    protected const VIEW='livewire.pages.income-list';
    public array $filters=['search'=>'','source'=>'','customer'=>'','category'=>'','department'=>'','center'=>'','status'=>'','recurring'=>''];
    #[Locked] public string $sort='date';
    #[Locked] public string $direction='desc';
    #[Locked] public string $panel='';
    #[Locked] public ?int $editingId=null;
    #[Locked] public ?int $detailId=null;
    public array $form=[];
    public $attachment=null;
    public bool $removeAttachment=false;
    public string $receiptDate='';
    public string $recurrenceMonth='';

    private function defaults(string $source='manual'): void {
        $p=$this->period();$date=$p->month?$p->start()->format('Y-m-d'):($p->year===now()->year?now()->toDateString():$p->start()->format('Y-m-d'));
        $this->form=['source'=>$source,'invoice_number'=>'','date'=>$date,'received_date'=>'','description'=>'','customer_id'=>'','department_id'=>'','cost_center_id'=>'','income_category_id'=>'','amount'=>'','tax'=>'0','status'=>'finalized','document_type'=>'normal','original_income_id'=>'','recurring_monthly'=>false];
        $this->attachment=null;$this->removeAttachment=false;$this->receiptDate=now()->toDateString();$this->recurrenceMonth=now()->format('Y-m');
    }
    public function mount(): void {parent::mount();$this->defaults();}
    #[On('period-changed')]
    public function refreshPeriod(): void {$this->resetPage();}
    public function updatedFilters($value,$key): void {
        if($key==='department')$this->filters['center']='';
        $this->resetPage();
    }
    public function updatedForm($value,$key): void {
        if($key==='department_id')$this->form['cost_center_id']='';
        if($key==='document_type'&&$value==='normal')$this->form['original_income_id']='';
        if($key==='document_type'&&$value==='storno')$this->form['recurring_monthly']=false;
        if($key==='source'&&$value==='manual')$this->form['invoice_number']='';
    }
    public function sortBy(string $sort): void {
        abort_unless(in_array($sort,['date','partner','number','description','amount','status'],true),404);
        $this->direction=$this->sort===$sort&&$this->direction==='asc'?'desc':'asc';$this->sort=$sort;$this->resetPage();
    }
    public function clearFilters(): void {$this->reset('filters');$this->resetPage();}
    public function closePanel(): void {$this->panel='';$this->editingId=null;$this->detailId=null;$this->resetValidation();$this->defaults();$this->resetPage('historyPage');}
    public function newIncome(string $source='manual'): void {
        Gate::authorize('record-finance');abort_unless(in_array($source,['manual','invoice'],true),404);
        $this->closePanel();$this->defaults($source);$this->panel='edit';
    }
    private function requirePanel(string $panel): void {Gate::authorize('record-finance');abort_unless($this->panel===$panel,404);}
    public function showDetail(int $id): void {
        $record=Income::find($id);abort_unless($record,404);Gate::authorize('view',$record);
        $this->closePanel();$this->panel='detail';$this->detailId=$record->id;
        $this->receiptDate=$record->received_date?->toDateString()??($record->date->toDateString()<=now()->toDateString()?now()->toDateString():'');
        $this->recurrenceMonth=app(\App\Domain\Income\RecurrenceWindow::class)->firstFor($record);
    }
    public function editDraft(): void {
        $this->requirePanel('detail');$r=Income::findOrFail($this->detailId);Gate::authorize('update',$r);
        abort_unless($r->status==='draft',403);$id=$r->id;
        $this->closePanel();$this->panel='edit';$this->editingId=$id;
        $this->form=['source'=>$r->source,'invoice_number'=>$r->invoice_number??'','date'=>$r->date->toDateString(),'received_date'=>$r->received_date?->toDateString()??'',
            'description'=>$r->description,'customer_id'=>(string)$r->customer_id,'department_id'=>(string)$r->department_id,'cost_center_id'=>(string)$r->cost_center_id,
            'income_category_id'=>(string)$r->income_category_id,'amount'=>InvoiceMath::input($r->amount_minor),'tax'=>InvoiceMath::input($r->tax_minor),'status'=>'draft',
            'document_type'=>$r->document_type,'original_income_id'=>(string)$r->original_income_id,'recurring_monthly'=>(bool)$r->recurring_monthly];
    }
    public function createCredit(): void {
        $this->requirePanel('detail');$r=Income::findOrFail($this->detailId);Gate::authorize('update',$r);
        abort_unless($r->document_type==='normal'&&in_array($r->status,IncomeRecognition::REALIZED_STATUSES,true),403);
        $this->newIncome($r->source);
        $this->form=[...$this->form,'document_type'=>'storno','original_income_id'=>(string)$r->id,'description'=>'Storno '.$r->description,'customer_id'=>(string)$r->customer_id,'department_id'=>(string)$r->department_id,'cost_center_id'=>(string)$r->cost_center_id,'income_category_id'=>(string)$r->income_category_id];
    }
    public function save(): void {
        $this->requirePanel('edit');
        $record=app(IncomeWriter::class)->save($this->editingId,$this->form,$this->attachment,$this->removeAttachment);
        $this->showDetail($record->id);$this->resetPage();$this->dispatch('toast',message:'Venitul a fost salvat.');
    }
    public function markReceived(): void {
        $this->requirePanel('detail');app(IncomeWriter::class)->receive($this->detailId,$this->receiptDate);$this->dispatch('toast',message:'Data încasării a fost salvată.');
    }
    public function clearReceipt(): void {$this->requirePanel('detail');app(IncomeWriter::class)->clearReceipt($this->detailId);$this->dispatch('toast',message:'Data încasării a fost eliminată.');}
    public function cancelRecord(): void {$this->requirePanel('detail');app(IncomeWriter::class)->cancel($this->detailId);$this->dispatch('toast',message:'Venitul a fost anulat.');}
    public function discardDraft(): void {$this->requirePanel('detail');app(IncomeWriter::class)->discard($this->detailId);$this->closePanel();$this->resetPage();$this->dispatch('toast',message:'Draftul a fost șters definitiv.');}
    public function stopRecurrence(): void {$this->requirePanel('detail');app(IncomeWriter::class)->stopRecurrence($this->detailId);$this->dispatch('toast',message:'Recurența a fost oprită.');}
    public function generateRecurring(): void {
        $this->requirePanel('detail');$this->validate(['recurrenceMonth'=>['required','regex:/^(20[0-9]{2}|2100)-(0[1-9]|1[0-2])$/']]);
        [$y,$m]=array_map('intval',explode('-',$this->recurrenceMonth));
        $record=app(IncomeWriter::class)->generate($this->detailId,new Period($y,$m));$this->showDetail($record->id);$this->dispatch('toast',message:'Apariția lunară este disponibilă. Nu devine realizat până la finalizare.');
    }
    protected function pageData(): array {
        $filters=array_map(fn($v)=>is_scalar($v)?(string)$v:'',array_intersect_key($this->filters,array_flip(['search','source','customer','category','department','center','status','recurring'])));
        $p=$this->period();$ledger=app(IncomeLedger::class);$basis=app(StatisticalBasis::class);$recognition=app(IncomeRecognition::class);$stats=app(IncomeStatistics::class);
        $data=$ledger->data($p,$filters,$this->sort,$this->direction);
        $departments=Department::orderBy('name')->get();$centers=CostCenter::orderBy('name')->get();$categories=IncomeCategory::orderBy('name')->get();$customers=Customer::orderBy('name')->get();
        $parentIds=$categories->pluck('parent_id')->filter()->unique()->all();
        $leafCategories=$categories->filter(fn($c)=>$c->active&&!in_array($c->id,$parentIds)&&(!$c->parent_id||$categories->firstWhere('id',$c->parent_id)?->active));
        $dept=isset($filters['department'])&&ctype_digit($filters['department'])?(int)$filters['department']:null;
        $center=isset($filters['center'])&&ctype_digit($filters['center'])?(int)$filters['center']:null;
        $cat=isset($filters['category'])&&ctype_digit($filters['category'])?(int)$filters['category']:null;
        $months=$stats->monthly($p->year,$dept?:null,$center?:null,$cat?:null);
        $metrics=$stats->forPeriod($p,$dept?:null,$center?:null,$cat?:null);
        $chart=['planned'=>array_column($months,'planned'),'actual'=>array_column($months,'actual'),'month'=>$p->month];
        $detail=null;$history=null;$draftAttachment=null;$preview=null;$periods=[];$originals=collect();
        if($this->panel==='detail'){
            $detail=Income::findOrFail($this->detailId);Gate::authorize('view',$detail);$history=$ledger->history($detail->id);
            $date=$recognition->periodFor($detail);if($date)$periods[]=sprintf('%04d-%02d',$date->year,$date->month);
            if($this->receiptDate&&$recognition->dateColumn()==='received_date')$periods[]=substr($this->receiptDate,0,7);
        }elseif($this->panel==='edit'){
            $draftAttachment=$this->editingId?Income::find($this->editingId)?->attachment_path:null;
            if(($this->form['document_type']??'')==='storno')$originals=Income::where('document_type','normal')->whereIn('status',IncomeRecognition::REALIZED_STATUSES)->where('source',$this->form['source'])->latest('date')->limit(200)->get();
            $field=$recognition->dateColumn();$date=$this->form[$field]??'';
            if(is_string($date)&&preg_match('/\A(20[0-9]{2}|2100)-(0[1-9]|1[0-2])-\d{2}\z/',$date))$periods[]=substr($date,0,7);
            try{
                $gross=InvoiceMath::money($this->form['amount']??'');$tax=InvoiceMath::money(($this->form['tax']??'')?:'0');
                $value=$basis->amount($gross,$tax)*($this->form['document_type']==='storno'?-1:1);
                $preview=['gross'=>$gross,'tax'=>$tax,'net'=>$gross-$tax,'amount'=>$value,'recognized'=>$date!==''&&$date!==null,'impact'=>null];
                if($periods&&$this->form['income_category_id']&&$this->form['department_id']&&$this->form['cost_center_id']){
                    [$y,$m]=array_map('intval',explode('-',$periods[0]));
                    $metricsPreview=$stats->forPeriod(new Period($y,$m),(int)$this->form['department_id'],(int)$this->form['cost_center_id'],(int)$this->form['income_category_id']);
                    $preview['impact']=[...$metricsPreview,'after'=>MinorMoney::signedTotal($metricsPreview['actual']+$value)];
                }
            }catch(ValidationException|\InvalidArgumentException|\TypeError $e){}
        }
        $closedPeriods=app(ClosedBudgetMonths::class)->matching($periods);
        return $data+compact('departments','centers','categories','customers','leafCategories','metrics','chart','detail','history','draftAttachment','preview','closedPeriods','originals')+
            ['basisLabel'=>$basis->label(),'recognitionLabel'=>$recognition->dateColumn()==='date'?'La data facturii / documentului':'La data încasării','recognitionColumn'=>$recognition->dateColumn(),'statuses'=>IncomeLedger::STATUSES];
    }
}
