<?php
namespace App\Domain\Budget;

use App\Domain\Finance\DocumentType;
use App\Domain\Income\IncomeRecognition;
use App\Models\{BudgetLine,Department,CostCenter,IncomeCategory,ExpenseCategory};
use App\Support\{CompanyContext,MinorMoney,Period};
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BudgetComparison
{
    private function categoryModel(string $kind): string {
        return match($kind){'income'=>IncomeCategory::class,'expense'=>ExpenseCategory::class,default=>throw new \InvalidArgumentException('Tip de buget invalid.')};
    }

    public function checkDimensions(?int $department,?int $center): void {
        app(CompanyContext::class)->requireId();
        if(($department!==null&&!Department::whereKey($department)->exists()) ||
           ($center!==null&&!CostCenter::whereKey($center)->when($department!==null,fn($q)=>$q->where('department_id',$department))->exists())) {
            throw ValidationException::withMessages(['budget'=>'Filtrul de departament sau centru de cost este invalid.']);
        }
    }

    private function incomeQuery(Period $period,?int $department,?int $center) {
        return app(IncomeRecognition::class)->query($period)->whereIn('incomes.status',['finalized','partially_paid','paid','received'])
            ->when($department!==null,fn($q)=>$q->where('incomes.department_id',$department))
            ->when($center!==null,fn($q)=>$q->where('incomes.cost_center_id',$center));
    }

    private function planned(Period $period,string $kind,?int $department,?int $center): array {
        $column=$kind.'_category_id';
        $rows=BudgetLine::query()->join('budget_years',function(JoinClause $join){
            $join->on('budget_lines.budget_year_id','=','budget_years.id')->on('budget_lines.company_id','=','budget_years.company_id');
        })->whereNull('budget_years.deleted_at')->where('budget_years.year',$period->year)
            ->whereIn('budget_lines.month',$period->months())->whereNotNull('budget_lines.'.$column)
            ->when($department!==null,fn($q)=>$q->where('budget_lines.department_id',$department))
            ->when($center!==null,fn($q)=>$q->where('budget_lines.cost_center_id',$center))
            ->selectRaw('budget_lines.'.$column.' as category_id, SUM(budget_lines.amount_minor) as amount')
            ->groupBy('budget_lines.'.$column)->toBase()->get();
        $map=[]; foreach($rows as $r) $map[(int)$r->category_id]=MinorMoney::total($r->amount);
        return $map;
    }

    private function incomeActual(Period $period,?int $department,?int $center): array {
        $signed=DocumentType::signedAmountSql('incomes.amount_minor','incomes.document_type');
        $rows=$this->incomeQuery($period,$department,$center)->selectRaw('incomes.income_category_id as category_id, SUM('.$signed.') as amount')
            ->groupBy('incomes.income_category_id')->toBase()->get();
        $map=[]; foreach($rows as $r) $map[(int)$r->category_id]=MinorMoney::signedTotal($r->amount);
        return $map;
    }

    public static function metrics(string $kind,int $planned,int $actual): array {
        $difference=MinorMoney::subtract($actual,$planned);
        $utilization=$planned===0?null:round($actual/$planned*100,2);
        $status=$kind==='expense'?(new ExpenseVariance($planned,$actual))->status()
            :($planned===0?($actual>0?'achieved':($actual<0?'shortfall':'no_budget')):($actual>=$planned?'achieved':'shortfall'));
        return ['planned'=>$planned,'actual'=>$actual,'difference'=>$difference,'percent'=>$planned===0?null:round($difference/$planned*100,2),
            'utilization'=>$utilization,'remaining'=>MinorMoney::subtract($planned,$actual),'status'=>$status];
    }

    public function forPeriod(Period $period,string $kind,?int $department=null,?int $center=null): array {
        $model=$this->categoryModel($kind);
        $this->checkDimensions($department,$center);
        $planned=$this->planned($period,$kind,$department,$center);
        $actual=$kind==='expense'?app(ExpenseVarianceQuery::class)->byCategory($period,$department,$center):$this->incomeActual($period,$department,$center);
        $categories=$model::orderBy('name')->get()->keyBy('id');
        $groups=[]; $totalPlan=0; $totalActual=0;
        foreach($categories as $id=>$category) {
            $p=$planned[$id]??0; $a=$actual[$id]??0;
            if($p===0 && $a===0 && !array_key_exists($id,$actual)) continue;
            $parent=$category->parent_id?$categories->get($category->parent_id):null;
            $hasChildren=$categories->contains(fn($c)=>(int)$c->parent_id===(int)$id);
            $group=$parent??($hasChildren?$category:null);
            $key=$group?'g'.$group->id:'ungrouped';
            if(!isset($groups[$key])) $groups[$key]=['id'=>$key,'name'=>$group?->name??'Categorii fără grup','rows'=>[],'planned'=>0,'actual'=>0];
            $groups[$key]['rows'][]=['id'=>(int)$id,'name'=>$hasChildren?$category->name.' (direct)':$category->name,'active'=>(bool)$category->active,...self::metrics($kind,$p,$a)];
            $groups[$key]['planned']=MinorMoney::signedTotal($groups[$key]['planned']+$p);
            $groups[$key]['actual']=MinorMoney::signedTotal($groups[$key]['actual']+$a);
            $totalPlan=MinorMoney::signedTotal($totalPlan+$p);
            $totalActual=MinorMoney::signedTotal($totalActual+$a);
        }
        foreach($groups as &$group) $group=[...$group,...self::metrics($kind,$group['planned'],$group['actual'])];
        unset($group);
        uasort($groups,fn($a,$b)=>strcmp($a['name'],$b['name']));
        return ['groups'=>array_values($groups),'total'=>self::metrics($kind,$totalPlan,$totalActual)];
    }

    public function details(Period $period,string $kind,int $category,?int $department,?int $center,int $page=1): array {
        $model=$this->categoryModel($kind);
        $this->checkDimensions($department,$center);
        $record=$model::find($category);
        abort_unless($record,404);
        if($kind==='expense'){
            $items=app(ExpenseVarianceQuery::class)->invoiceDetails($period,$category,$department,$center,$page);
        } else {
            $column=app(IncomeRecognition::class)->dateColumn();
            $signed=DocumentType::signedAmountSql('incomes.amount_minor','incomes.document_type');
            $items=$this->incomeQuery($period,$department,$center)
                ->where('incomes.income_category_id',$category)
                ->leftJoin('customers',function(JoinClause $join){
                    $join->on('incomes.customer_id','=','customers.id')->on('incomes.company_id','=','customers.company_id');
                })->selectRaw('incomes.id as id, incomes.invoice_number as number, incomes.'.$column.' as date, incomes.status as status, incomes.document_type as document_type, customers.name as partner, incomes.description as description, '.$signed.' as amount')
                ->orderByDesc('incomes.'.$column)->orderByDesc('incomes.id')->toBase()->paginate(25,['*'],'drawerPage',$page);
        }
        return ['category'=>$record,'items'=>$items];
    }
}
