<?php
namespace App\Livewire\Pages;

use App\Domain\Reports\{ReportEngine,ReportSelection};
use App\Livewire\Workspace;
use App\Models\{Department,CostCenter,ExpenseCategory,IncomeCategory,Supplier};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\{Locked,On};
use Livewire\WithPagination;

final class Reports extends Workspace
{
    use WithPagination;
    protected const SECTION='rapoarte';
    protected const VIEW='livewire.pages.reports';
    #[Locked] public string $report='';
    public array $filters=['kind'=>'expense','department'=>'','center'=>'','category'=>'','supplier'=>'','status'=>'','dimension'=>'department'];
    public function openReport(string $report): void {
        abort_unless(isset(ReportSelection::REPORTS[$report]),404);
        $this->report=$report;$this->reset('filters');$this->resetValidation();$this->resetPage();
    }
    public function closeReport(): void {$this->report='';$this->reset('filters');$this->resetValidation();$this->resetPage();}
    public function clearFilters(): void {$this->reset('filters');$this->resetValidation();$this->resetPage();}
    public function updatedFilters($value,$key): void {
        if($key==='department')$this->filters['center']='';
        if($key==='kind')$this->filters['category']='';
        $this->resetPage();$this->resetValidation();
    }
    #[On('period-changed')]
    public function refreshPeriod(): void {$this->resetPage();}
    protected function pageData(): array {
        $data=['cards'=>ReportSelection::REPORTS,'result'=>null,'documents'=>null,'documentRows'=>[],'exportQuery'=>[],'filterError'=>null,
            'departments'=>collect(),'centers'=>collect(),'categories'=>collect(),'suppliers'=>collect(),'statuses'=>ReportSelection::STATUSES];
        if($this->report==='')return $data;
        $data['departments']=Department::orderBy('name')->get();$data['centers']=CostCenter::orderBy('name')->get();
        $model=($this->filters['kind']??'expense')==='income'?IncomeCategory::class:ExpenseCategory::class;
        $data['categories']=$model::orderBy('name')->get();$data['suppliers']=Supplier::orderBy('name')->get();
        try{
            $selection=ReportSelection::from($this->report,$this->period(),$this->filters);
            $engine=app(ReportEngine::class);
            return DB::transaction(function()use($data,$selection,$engine){
                $data['result']=$engine->build($selection);
                if($data['result']['documentTable']){
                    $data['documents']=$engine->documentQuery($selection)->paginate(25);
                    $data['documentRows']=array_map($engine->documentMapper(),$data['documents']->items());
                }
                $data['exportQuery']=['report'=>$selection->report,'year'=>$selection->period->year,'month'=>$selection->period->month??'all',...$selection->filters()];
                return $data;
            });
        }catch(ValidationException $e){$data['filterError']=$e->validator->errors()->first();return $data;}
    }
}
