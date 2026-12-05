<?php
namespace App\Domain\Catalogs;

use App\Models\{Company,CompanyRecord,Department,CostCenter,IncomeCategory,ExpenseCategory,Supplier,Customer};
use App\Support\CompanyContext;
use Illuminate\Support\Facades\{DB,Gate,Validator};
use Illuminate\Validation\ValidationException;

final class CatalogService
{
    public const CATALOGS=[
        'expenses'=>[ExpenseCategory::class,'Categorii cheltuieli','tags'],
        'incomes'=>[IncomeCategory::class,'Categorii venituri','tags'],
        'departments'=>[Department::class,'Departamente','building-2'],
        'centers'=>[CostCenter::class,'Centre de cost','layers'],
        'suppliers'=>[Supplier::class,'Furnizori','truck'],
        'customers'=>[Customer::class,'Clienți','users'],
    ];

    public function model(string $type): string {
        abort_unless(isset(self::CATALOGS[$type]),404);
        return self::CATALOGS[$type][0];
    }
    public function rows(string $type,string $search,string $status) {
        $model=$this->model($type);
        $query=$model::query();
        if($search!=='') $query->where('name','like','%'.$search.'%');
        if($status!=='all') $query->where('active',$status==='active');
        return $query->orderBy('name')->orderBy('id');
    }
    public function save(string $type,?int $id,array $input): CompanyRecord {
        Gate::authorize('manage-company');
        $company=app(CompanyContext::class)->requireId();
        $model=$this->model($type);
        foreach(['parent_id','department_id','tax_id'] as $field) if(($input[$field]??null)==='') $input[$field]=null;
        $validated=Validator::make($input,[
            'name'=>'required|string|max:255',
            'active'=>'required|boolean',
            'parent_id'=>'nullable|integer|min:1',
            'department_id'=>'nullable|integer|min:1',
            'tax_id'=>'nullable|string|max:30',
        ])->validate();
        return DB::transaction(function() use ($company,$model,$id,$type,$validated){
            // Serialize catalog mutations inside one company; scoped duplicate checks are race-safe.
            Company::whereKey($company)->lockForUpdate()->firstOrFail();
            Gate::authorize('manage-company');
            $record=$id===null?new $model:$model::query()->find($id);
            abort_unless($record,404);
            if($record->exists) Gate::authorize('update',$record);
            $name=trim($validated['name']);
            if($name==='') throw ValidationException::withMessages(['form.name'=>'Denumirea este obligatorie.']);
            $active=(bool)$validated['active'];
            $data=['name'=>$name,'active'=>$active];
            $same=$model::query()->where('name',$name);
            if($id!==null) $same->where('id','<>',$id);
            if(in_array($type,['expenses','incomes'],true)) {
                $parentId=$validated['parent_id']??null;
                if($parentId!==null) {
                    $parent=$model::query()->find($parentId);
                    if(!$parent || $parent->parent_id!==null || (int)$parent->id===$id || ($active&&!$parent->active)) {
                        throw ValidationException::withMessages(['form.parent_id'=>'Alege o categorie principală validă și activă.']);
                    }
                }
                $children=$id!==null?$model::query()->where('parent_id',$id):null;
                if($children && $parentId!==null && $children->exists()) {
                    throw ValidationException::withMessages(['form.parent_id'=>'O categorie care are subcategorii trebuie să rămână categorie principală.']);
                }
                if($children && !$active && $children->where('active',true)->exists()) {
                    throw ValidationException::withMessages(['form.active'=>'Dezactivează mai întâi subcategoriile active.']);
                }
                $data['parent_id']=$parentId;
                $same->where('parent_id',$parentId);
            }
            if($type==='centers') {
                $department=Department::find($validated['department_id']??null);
                if(!$department || ($active&&!$department->active)) {
                    throw ValidationException::withMessages(['form.department_id'=>'Selectează un departament activ din companie.']);
                }
                if($record->exists && (int)$record->department_id!==(int)$department->id) {
                    throw ValidationException::withMessages(['form.department_id'=>'Departamentul unui centru existent nu se schimbă, pentru a păstra istoricul financiar.']);
                }
                $data['department_id']=$department->id;
                $same->where('department_id',$department->id);
            }
            if($type==='departments' && $id!==null && !$active && CostCenter::where('department_id',$id)->where('active',true)->exists()) {
                throw ValidationException::withMessages(['form.active'=>'Dezactivează întâi centrele de cost active.']);
            }
            if(in_array($type,['suppliers','customers'],true)) $data['tax_id']=trim($validated['tax_id']??'')?:null;
            if($same->exists()) throw ValidationException::withMessages(['form.name'=>'Există deja o înregistrare cu această denumire în grupul selectat.']);
            $record->fill($data)->save();
            return $record;
        });
    }
}
