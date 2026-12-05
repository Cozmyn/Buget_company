<?php
namespace App\Domain\Reports;

use App\Models\{Department,CostCenter,ExpenseCategory,IncomeCategory,Supplier};
use App\Support\{CompanyContext,Period};
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class ReportSelection
{
    public const REPORTS=[
        'monthly'=>['Buget vs Realizat lunar','calendar-range','Comparație lunară și consolidat anual.'],
        'profit'=>['Venituri vs Cheltuieli','chart-no-axes-combined','Evoluție și profit operațional simplu.'],
        'categories'=>['Cheltuieli pe categorii','layers','Categorii și subcategorii, cu detaliul documentelor.'],
        'suppliers'=>['Cheltuieli pe furnizori','building-2','Clasament și alocări pe facturi.'],
        'departments'=>['Departamente și centre de cost','network','Execuție bugetară pe dimensiuni.'],
        'variance'=>['Explicația abaterii','chart-waterfall','Contribuțiile la diferența dintre plan și realizat.'],
    ];
    public const STATUSES=['finalized'=>'Finalizată','partially_paid'=>'Plătită parțial','paid'=>'Plătită integral','fully_credited'=>'Stornată integral'];
    public function __construct(public string $report,public Period $period,public string $kind,public ?int $department,public ?int $center,public ?int $category,public ?int $supplier,public ?string $status,public string $dimension){}
    public static function from(string $report,Period $period,array $filters): self {
        app(CompanyContext::class)->requireId();
        abort_unless(isset(self::REPORTS[$report]),404);
        $filters=array_map(fn($v)=>$v===''?null:$v,$filters);
        $v=Validator::make($filters,[
            'kind'=>'nullable|in:expense,income','department'=>'nullable|integer|min:1','center'=>'nullable|integer|min:1',
            'category'=>'nullable|integer|min:1','supplier'=>'nullable|integer|min:1','status'=>'nullable|in:'.implode(',',array_keys(self::STATUSES)),
            'dimension'=>'nullable|in:department,center',
        ])->validate();
        $kind=in_array($report,['monthly','departments','variance'],true)?($v['kind']??'expense'):'expense';
        $d=isset($v['department'])?(int)$v['department']:null;
        $c=isset($v['center'])?(int)$v['center']:null;
        $cat=$report==='profit'?null:(isset($v['category'])?(int)$v['category']:null);
        $supplier=in_array($report,['categories','suppliers'],true)&&isset($v['supplier'])?(int)$v['supplier']:null;
        $status=in_array($report,['categories','suppliers'],true)?($v['status']??null):null;
        $categoryModel=$kind==='income'?IncomeCategory::class:ExpenseCategory::class;
        if(($d&&!Department::whereKey($d)->exists())||($c&&!CostCenter::whereKey($c)->when($d,fn($q)=>$q->where('department_id',$d))->exists())||($cat&&!$categoryModel::whereKey($cat)->exists())||($supplier&&!Supplier::whereKey($supplier)->exists()))
            throw ValidationException::withMessages(['filters'=>'Selecția nu aparține companiei sau nu este validă.']);
        return new self($report,$period,$kind,$d,$c,$cat,$supplier,$status,$v['dimension']??'department');
    }
    public function filters(): array {
        return array_filter(['kind'=>$this->kind,'department'=>$this->department,'center'=>$this->center,'category'=>$this->category,'supplier'=>$this->supplier,'status'=>$this->status,'dimension'=>$this->dimension],fn($v)=>$v!==null);
    }
    public function description(): string {
        $parts=[$this->period->month?sprintf('%02d.%04d',$this->period->month,$this->period->year):'Tot anul '.$this->period->year];
        if(in_array($this->report,['monthly','departments','variance'],true))$parts[]=$this->kind==='income'?'Venituri':'Cheltuieli';
        if($this->department)$parts[]='Departament: '.Department::findOrFail($this->department)->name;
        if($this->center)$parts[]='Centru: '.CostCenter::findOrFail($this->center)->name;
        if($this->category){$model=$this->kind==='income'?IncomeCategory::class:ExpenseCategory::class;$parts[]='Categorie: '.$model::findOrFail($this->category)->name;}
        if($this->supplier)$parts[]='Furnizor: '.Supplier::findOrFail($this->supplier)->name;
        if($this->status)$parts[]='Stare: '.self::STATUSES[$this->status];
        if($this->report==='departments')$parts[]=$this->dimension==='center'?'Centre de cost':'Departamente';
        return implode(' · ',$parts);
    }
}
