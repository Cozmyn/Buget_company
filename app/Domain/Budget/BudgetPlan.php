<?php
namespace App\Domain\Budget;

use App\Models\{BudgetLine,BudgetYear,BudgetMonthLock,Company};
use App\Support\{CompanyContext,Period};
use Illuminate\Support\Facades\{DB,Gate};
use Illuminate\Validation\ValidationException;

final class BudgetPlan
{
    private function scoped(BudgetScope $scope,BudgetYear $year) {
        return BudgetLine::withTrashed()->where('budget_year_id',$year->id)
            ->where('department_id',$scope->departmentId)->where('cost_center_id',$scope->centerId)
            ->whereNotNull($scope->column());
    }
    public function snapshot(BudgetScope $scope): array {
        $scope->dimensions();
        $year=BudgetYear::withTrashed()->where('year',$scope->year)->first();
        $archived=$year?->trashed()??false;
        $records=$year?$this->scoped($scope,$year)->orderBy('id')->get():collect();
        $locks=$year?BudgetMonthLock::where('budget_year_id',$year->id)->orderBy('month')->get():collect();
        $closed=$locks->filter(fn($l)=>$l->closed)->pluck('month')->map(fn($m)=>(int)$m)->all();
        $model=$scope->categoryModel();
        $categories=$model::orderBy('name')->orderBy('id')->get();
        $previous=$scope->year>2000?BudgetYear::where('year',$scope->year-1)->first():null;
        $previousIds=$previous?$this->scoped($scope,$previous)->whereNull('deleted_at')->pluck($scope->column())->map(fn($id)=>(int)$id)->all():[];
        $currentIds=$records->pluck($scope->column())->map(fn($id)=>(int)$id)->all();
        $used=array_flip([...$currentIds,...$previousIds]);
        $groups=[]; $editable=[]; $cells=[];
        foreach($categories as $category) {
            $id=(int)$category->id;
            $parent=$category->parent_id===null?null:$categories->firstWhere('id',$category->parent_id);
            $hasChildren=$categories->contains(fn($c)=>(int)$c->parent_id===$id);
            if($hasChildren && !isset($used[$id])) continue;
            $active=(bool)$category->active && (!$parent || (bool)$parent->active);
            if(!$active && !isset($used[$id])) continue;
            $group=$parent??($hasChildren?$category:null);
            $key=$group?'g'.$group->id:'ungrouped';
            if(!isset($groups[$key])) $groups[$key]=['id'=>$key,'name'=>$group?->name??'Categorii fără grup','rows'=>[]];
            $rowKey='c'.$id;
            $groups[$key]['rows'][]=['id'=>$id,'key'=>$rowKey,'name'=>$hasChildren?$category->name.' (direct)':$category->name,'active'=>$active];
            $editable[$rowKey]=$active;
            $cells[$rowKey]=array_fill(1,12,'');
        }
        if(!$archived) foreach($records as $record) {
            $key='c'.$record->{$scope->column()};
            if(!$record->trashed() && isset($cells[$key])) $cells[$key][(int)$record->month]=BudgetAmounts::input($record->amount_minor);
        }
        uasort($groups,fn($a,$b)=>strcmp($a['name'],$b['name']));
        $revision=hash('sha256',json_encode([
            $scope->year,$scope->kind,$scope->departmentId,$scope->centerId,$year?->id,$archived,$closed,
            app(\App\Domain\Finance\StatisticalBasis::class)->mode(),
            $categories->map(fn($c)=>[$c->id,$c->parent_id,$c->active,$c->name])->all(),
            $records->map(fn($r)=>[$r->id,$r->{$scope->column()},$r->month,$r->amount_minor,$r->deleted_at?->toDateTimeString()])->all(),
        ],JSON_THROW_ON_ERROR));
        return ['groups'=>array_values($groups),'cells'=>$cells,'editable'=>$editable,'closed'=>$closed,'revision'=>$revision,'archived'=>$archived,'exists'=>$year!==null&&!$archived];
    }
    public function assertFresh(BudgetScope $scope,string $revision): array {
        $snapshot=$this->snapshot($scope);
        if($snapshot['archived']) throw ValidationException::withMessages(['budget'=>'Anul bugetar este arhivat. Nu poate fi modificat.']);
        if(!hash_equals($snapshot['revision'],$revision)) throw ValidationException::withMessages(['budget'=>'Bugetul a fost modificat între timp. Reîncarcă grila înainte de salvare.']);
        return $snapshot;
    }
    public function validateDraft(array $snapshot,array $cells): array {
        if(count($cells)>count($snapshot['cells'])) throw ValidationException::withMessages(['budget'=>'Grila conține categorii nepermise.']);
        $changes=[];
        foreach($cells as $key=>$months) {
            if(!isset($snapshot['cells'][$key]) || !is_array($months) || count($months)>12) throw ValidationException::withMessages(['budget'=>'Grila conține categorii sau luni nepermise.']);
            foreach($months as $month=>$value) {
                if(!is_int($month) || $month<1 || $month>12) throw ValidationException::withMessages(['budget'=>'Lună nevalidă în grilă.']);
                $amount=BudgetAmounts::parse($value);
                $old=BudgetAmounts::parse($snapshot['cells'][$key][$month]);
                if($amount===$old) continue;
                if(!$snapshot['editable'][$key] || in_array($month,$snapshot['closed'],true)) throw ValidationException::withMessages(['budget'=>'O categorie inactivă sau o lună închisă nu poate fi modificată.']);
                $changes[]=['category'=>(int)substr($key,1),'month'=>$month,'amount'=>$amount];
            }
        }
        return $changes;
    }
    public function save(BudgetScope $scope,string $revision,array $cells): int {
        Gate::authorize('manage-budget');
        return DB::transaction(function() use($scope,$revision,$cells){
            Company::whereKey(app(CompanyContext::class)->requireId())->lockForUpdate()->firstOrFail();
            app(\App\Domain\Finance\CompanyFinanceRules::class)->forget(app(CompanyContext::class)->requireId());
            Gate::authorize('manage-budget');
            $scope->dimensions(true);
            $snapshot=$this->assertFresh($scope,$revision);
            $changes=$this->validateDraft($snapshot,$cells);
            if(!$changes) return 0;
            $year=BudgetYear::firstOrCreate(['year'=>$scope->year]);
            foreach($changes as $change) {
                $key=['budget_year_id'=>$year->id,'month'=>$change['month'],'department_id'=>$scope->departmentId,
                    'cost_center_id'=>$scope->centerId,$scope->column()=>$change['category']];
                $line=BudgetLine::withTrashed()->where($key)->first();
                if($line) {
                    if($line->trashed()) $line->restore();
                    $line->update(['amount_minor'=>$change['amount']]);
                } elseif($change['amount']!==0) BudgetLine::create([...$key,'amount_minor'=>$change['amount']]);
            }
            return count($changes);
        });
    }
    public function previous(BudgetScope $scope,string $revision,array $draft): array {
        Gate::authorize('manage-budget'); $scope->dimensions(true);
        $snapshot=$this->assertFresh($scope,$revision);
        $this->validateDraft($snapshot,$draft);
        if($scope->year===2000) throw ValidationException::withMessages(['budget'=>'Anul precedent nu este disponibil.']);
        $year=BudgetYear::where('year',$scope->year-1)->first();
        if(!$year) throw ValidationException::withMessages(['budget'=>'Nu există buget pentru anul precedent.']);
        $source=$this->scoped($scope,$year)->whereNull('deleted_at')->get();
        if($source->isEmpty()) throw ValidationException::withMessages(['budget'=>'Nu există linii pentru selecția din anul precedent.']);
        // Copy only categories with a source row. Missing months in those rows become zero;
        // months already closed and inactive categories stay untouched.
        foreach($source->groupBy($scope->column()) as $category=>$lines) {
            $key='c'.$category;
            if(!($snapshot['editable'][$key]??false)) continue;
            $amounts=$lines->keyBy('month');
            foreach(range(1,12) as $month) if(!in_array($month,$snapshot['closed'],true)) {
                $draft[$key][$month]=BudgetAmounts::input($amounts->get($month)?->amount_minor??0);
            }
        }
        return $draft;
    }
    public function closeMonth(int $year,int $month,bool $closed): void {
        Gate::authorize('manage-budget'); new Period($year,$month);
        DB::transaction(function() use($year,$month,$closed){
            Company::whereKey(app(CompanyContext::class)->requireId())->lockForUpdate()->firstOrFail();
            app(\App\Domain\Finance\CompanyFinanceRules::class)->forget(app(CompanyContext::class)->requireId());
            Gate::authorize('manage-budget');
            $budget=BudgetYear::withTrashed()->where('year',$year)->first();
            if($budget?->trashed()) throw ValidationException::withMessages(['budget'=>'Anul bugetar este arhivat.']);
            $budget??=BudgetYear::create(['year'=>$year]);
            BudgetMonthLock::updateOrCreate(['budget_year_id'=>$budget->id,'month'=>$month],['closed'=>$closed]);
        });
    }
}
