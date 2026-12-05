<?php
namespace App\Livewire\Pages;

use App\Domain\Budget\{BudgetAmounts,BudgetComparison,BudgetCsv,BudgetPlan,BudgetScope,CompanyBudgetTransfer};
use App\Livewire\Workspace;
use App\Models\{Department,CostCenter};
use App\Support\MinorMoney;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\{Locked,On};
use Livewire\WithFileUploads;

final class BudgetGrid extends Workspace
{
    use WithFileUploads;
    protected const SECTION='buget';
    protected const VIEW='livewire.pages.budget-grid';

    #[Locked] public string $mode='edit';
    #[Locked] public string $kind='expense';
    #[Locked] public int $departmentId=0;
    #[Locked] public int $centerId=0;
    public string $filterDepartment='0';
    public string $filterCenter='0';
    #[Locked] public int $loadedYear=0;
    #[Locked] public string $revision='';
    #[Locked] public string $initialHash='';
    #[Locked] public array $groups=[];
    #[Locked] public array $closed=[];
    #[Locked] public bool $archived=false;
    public array $cells=[];
    public $csvFile=null;
    public bool $importOpen=false;
    public bool $distributionOpen=false;
    public bool $transferOpen=false;
    public string $transferOperation='copy';
    public $companyCsv=null;
    #[Locked] public int $transferYear=0;
    #[Locked] public array $transferPreview=[];
    public string $distributionCategory='';
    public string $annualAmount='';
    #[Locked] public ?int $detailCategory=null;
    #[Locked] public int $drawerPage=1;

    public function mount(): void {
        parent::mount();
        $this->mode=Gate::allows('manage-budget')?'edit':'compare';
        if($this->mode==='edit') $this->defaultDimensions();
        $this->syncFilters();
        $this->loadEditor();
    }

    private function defaultDimensions(): void {
        $department=Department::where('active',true)->whereIn('id',CostCenter::where('active',true)->select('department_id'))->orderBy('name')->orderBy('id')->first();
        $this->departmentId=(int)($department?->id??0);
        $this->centerId=$department?(int)(CostCenter::where('active',true)->where('department_id',$department->id)->orderBy('name')->value('id')??0):0;
    }
    private function syncFilters(): void { $this->filterDepartment=(string)$this->departmentId; $this->filterCenter=(string)$this->centerId; }
    private function scope(): BudgetScope { return new BudgetScope($this->loadedYear,$this->kind,$this->departmentId,$this->centerId); }
    private function hashDraft(): string { return hash('sha256',json_encode($this->cells,JSON_THROW_ON_ERROR)); }
    public function dirty(): bool { return $this->mode==='edit' && $this->revision!=='' && $this->hashDraft()!==$this->initialHash; }
    private function cleanRequired(): void {
        if($this->dirty()) throw ValidationException::withMessages(['budget'=>'Salvează sau renunță la modificările nesalvate înainte de a schimba selecția.']);
    }
    private function loadEditor(): void {
        $this->resetValidation(); $this->loadedYear=$this->period()->year;
        $this->groups=[]; $this->closed=[]; $this->cells=[]; $this->revision=''; $this->archived=false;
        if($this->mode==='edit' && $this->departmentId>0 && $this->centerId>0){
            $snapshot=app(BudgetPlan::class)->snapshot($this->scope());
            $this->groups=$snapshot['groups']; $this->closed=$snapshot['closed']; $this->cells=$snapshot['cells'];
            $this->revision=$snapshot['revision']; $this->archived=$snapshot['archived'];
        }
        $this->initialHash=$this->hashDraft();
        $this->dispatch('budget-grid-refresh');
        $this->detailCategory=null; $this->drawerPage=1;
    }

    #[On('period-changed')]
    public function refreshPeriod(): void {
        $this->detailCategory=null;
        if($this->loadedYear===$this->period()->year) return;
        if($this->dirty()){
            $this->addError('budget','Anul global s-a schimbat. Revino la anul grilei pentru salvare sau renunță la modificări.');
            return;
        }
        $this->loadEditor();
    }

    public function setMode(string $mode): void {
        abort_unless(in_array($mode,['edit','compare'],true),404);
        if($mode===$this->mode) return;
        if($mode==='edit') Gate::authorize('manage-budget');
        $this->cleanRequired();
        $this->mode=$mode;
        if($mode==='edit' && ($this->departmentId===0 || $this->centerId===0)) $this->defaultDimensions();
        $this->syncFilters(); $this->loadEditor();
    }
    public function setKind(string $kind): void {
        abort_unless(in_array($kind,['income','expense'],true),404);
        if($kind===$this->kind) return;
        $this->cleanRequired();
        $this->kind=$kind; $this->loadEditor();
    }
    public function updatedFilterDepartment(): void {
        $this->filterCenter='0';
    }
    public function applyFilters(): void {
        $this->cleanRequired();
        $this->validate(['filterDepartment'=>'required|integer|min:0','filterCenter'=>'required|integer|min:0']);
        $department=(int)$this->filterDepartment; $center=(int)$this->filterCenter;
        app(BudgetComparison::class)->checkDimensions($department?:null,$center?:null);
        if($this->mode==='edit'){
            Gate::authorize('manage-budget');
            if($department===0 || $center===0) throw ValidationException::withMessages(['budget'=>'Selectează departamentul și centrul de cost pentru editarea planului.']);
        }
        $this->departmentId=$department; $this->centerId=$center;
        $this->loadEditor();
    }
    private function requireEditor(): array {
        Gate::authorize('manage-budget');
        if($this->mode!=='edit' || $this->revision==='' || $this->loadedYear!==$this->period()->year) {
            throw ValidationException::withMessages(['budget'=>'Selectează contextul de editare și anul grilei.']);
        }
        $this->scope()->dimensions(true);
        return app(BudgetPlan::class)->assertFresh($this->scope(),$this->revision);
    }
    public function save(): void {
        $this->requireEditor();
        $count=app(BudgetPlan::class)->save($this->scope(),$this->revision,$this->cells);
        $this->loadEditor();
        $this->dispatch('toast',message:$count?'Bugetul a fost salvat ('.$count.' celule).':'Nu există modificări de salvat.');
    }
    public function discard(): void { $this->syncFilters(); $this->loadEditor(); }
    public function copyPrevious(): void {
        $this->requireEditor();
        $this->cells=app(BudgetPlan::class)->previous($this->scope(),$this->revision,$this->cells);
        $this->dispatch('budget-grid-refresh');
        $this->dispatch('toast',message:'Anul precedent a fost copiat în grilă. Apasă Salvează.');
    }
    public function openImport(): void { $this->requireEditor(); $this->importOpen=true; $this->csvFile=null; }
    public function closeImport(): void { $this->importOpen=false; $this->csvFile=null; }
    public function importCsv(): void {
        $snapshot=$this->requireEditor();
        $this->validate(['csvFile'=>'required|file|max:1024']);
        $service=app(BudgetPlan::class);
        $service->validateDraft($snapshot,$this->cells);
        $this->cells=app(BudgetCsv::class)->import($this->csvFile->get(),$snapshot,$this->cells);
        $this->closeImport(); $this->dispatch('budget-grid-refresh'); $this->dispatch('toast',message:'CSV importat în grilă. Verifică sumele și salvează.');
    }
    public function csvTemplate() {
        $snapshot=$this->requireEditor();
        app(BudgetPlan::class)->validateDraft($snapshot,$this->cells);
        $csv=app(BudgetCsv::class)->template($snapshot,$this->cells);
        return response()->streamDownload(static fn()=>print($csv),'buget-'.$this->loadedYear.'-'.$this->kind.'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    private function transferContext(): void {
        Gate::authorize('manage-budget');$this->cleanRequired();
        if(!$this->transferOpen||$this->mode!=='edit'||$this->transferYear!==$this->period()->year)
            throw ValidationException::withMessages(['budget'=>'Redeschide operațiunea pentru anul global curent.']);
    }
    public function openTransfer(): void {
        Gate::authorize('manage-budget');$this->cleanRequired();
        abort_unless($this->mode==='edit',403);
        $this->transferOpen=true;$this->transferOperation='copy';$this->transferYear=$this->period()->year;$this->transferPreview=[];$this->companyCsv=null;
    }
    public function closeTransfer(): void {$this->transferOpen=false;$this->transferPreview=[];$this->companyCsv=null;$this->resetValidation();}
    public function updatedTransferOperation(): void {$this->transferPreview=[];$this->resetValidation();}
    public function updatedCompanyCsv(): void {$this->transferPreview=[];$this->resetValidation();}
    private function transferContent(): ?string {
        $this->validate(['transferOperation'=>'required|in:copy,import']);
        if($this->transferOperation!=='import')return null;
        $this->validate(['companyCsv'=>'required|file|max:1024']);
        return $this->companyCsv->get();
    }
    public function previewTransfer(): void {
        $this->transferContext();
        $this->transferPreview=app(CompanyBudgetTransfer::class)->preview($this->transferYear,$this->transferOperation,$this->transferContent());
    }
    public function applyTransfer(): void {
        $this->transferContext();
        if(empty($this->transferPreview['token']))throw ValidationException::withMessages(['budget'=>'Previzualizează înainte de confirmare.']);
        $count=app(CompanyBudgetTransfer::class)->apply($this->transferYear,$this->transferOperation,$this->transferContent(),$this->transferPreview['token']);
        $this->closeTransfer();$this->loadEditor();$this->dispatch('toast',message:'Operațiune consolidată: '.$count.' celule salvate.');
    }
    public function companyCsvTemplate() {
        $this->transferContext();$csv=app(CompanyBudgetTransfer::class)->template($this->transferYear);
        return response()->streamDownload(static fn()=>print($csv),'model-companie-'.$this->transferYear.'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    public function openDistribution(): void {
        $snapshot=$this->requireEditor();
        $this->distributionCategory=''; $this->annualAmount=''; $this->distributionOpen=true;
    }
    public function closeDistribution(): void { $this->distributionOpen=false; }
    public function distribute(): void {
        $snapshot=$this->requireEditor();
        app(BudgetPlan::class)->validateDraft($snapshot,$this->cells);
        $key=$this->distributionCategory;
        if(!($snapshot['editable'][$key]??false) || trim($this->annualAmount)==='') throw ValidationException::withMessages(['budget'=>'Alege o categorie activă și introdu totalul anual.']);
        $fixed=[];
        foreach($snapshot['closed'] as $month) $fixed[$month]=BudgetAmounts::parse($snapshot['cells'][$key][$month]);
        $amount=BudgetAmounts::parse($this->annualAmount,BudgetAmounts::MAX_CELL*12);
        foreach(BudgetAmounts::spread($amount,$fixed) as $month=>$value) $this->cells[$key][$month]=BudgetAmounts::input($value);
        $this->closeDistribution();
        $this->dispatch('budget-grid-refresh');
        $this->dispatch('toast',message:'Totalul anual a fost distribuit în lunile deschise.');
    }
    public function changeMonthLock(bool $closed): void {
        $this->requireEditor(); $this->cleanRequired();
        $period=$this->period();
        if($period->month===null) throw ValidationException::withMessages(['budget'=>'Selectează o lună în bara de sus.']);
        app(BudgetPlan::class)->closeMonth($period->year,$period->month,$closed);
        $this->loadEditor(); $this->dispatch('toast',message:$closed?'Luna a fost închisă pentru toate centrele de cost.':'Luna a fost redeschisă.');
    }
    public function showDetails(int $category): void {
        abort_unless($this->mode==='compare',404);
        app(BudgetComparison::class)->details($this->period(),$this->kind,$category,$this->departmentId?:null,$this->centerId?:null);
        $this->detailCategory=$category; $this->drawerPage=1;
    }
    public function closeDetails(): void { $this->detailCategory=null; $this->drawerPage=1; }
    public function pageDetails(int $page): void { if($this->detailCategory!==null) $this->drawerPage=max(1,min(100000,$page)); }

    protected function pageData(): array {
        $admin=Gate::allows('manage-budget');
        $departments=Department::orderBy('name')->get();
        $centers=CostCenter::when((int)$this->filterDepartment>0,fn($q)=>$q->where('department_id',(int)$this->filterDepartment))->orderBy('name')->get();
        $comparison=$this->mode==='compare'?app(BudgetComparison::class)->forPeriod($this->period(),$this->kind,$this->departmentId?:null,$this->centerId?:null):null;
        $details=$this->mode==='compare'&&$this->detailCategory!==null?app(BudgetComparison::class)->details($this->period(),$this->kind,$this->detailCategory,$this->departmentId?:null,$this->centerId?:null,$this->drawerPage):null;
        $editable=$admin&&$this->mode==='edit'&&!$this->archived&&$this->revision!==''&&$this->loadedYear===$this->period()->year
            &&(bool)$departments->firstWhere('id',$this->departmentId)?->active
            &&CostCenter::whereKey($this->centerId)->where('active',true)->exists();
        return compact('admin','departments','centers','comparison','details','editable')+[
            'departmentName'=>$departments->firstWhere('id',$this->departmentId)?->name,
            'centerName'=>CostCenter::find($this->centerId)?->name,
            'isDirty'=>$this->dirty(),
            'months'=>['Ian','Feb','Mar','Apr','Mai','Iun','Iul','Aug','Sep','Oct','Noi','Dec'],
        ];
    }
}
