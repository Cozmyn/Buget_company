<?php
namespace App\Domain\Budget;

use App\Models\{Department,CostCenter,IncomeCategory,ExpenseCategory};
use App\Support\Period;
use Illuminate\Validation\ValidationException;

final readonly class BudgetScope
{
    public function __construct(public int $year,public string $kind,public int $departmentId,public int $centerId) {
        new Period($year);
        if(!in_array($kind,['expense','income'],true)) throw new \InvalidArgumentException('Tip de buget invalid.');
    }
    public function column(): string { return $this->kind.'_category_id'; }
    public function categoryModel(): string { return $this->kind==='income'?IncomeCategory::class:ExpenseCategory::class; }
    public function dimensions(bool $forWrite=false): array {
        $department=Department::find($this->departmentId);
        $center=CostCenter::where('department_id',$this->departmentId)->find($this->centerId);
        if(!$department || !$center || ($forWrite && (!$department->active || !$center->active))) {
            throw ValidationException::withMessages(['budget'=>'Selectează un departament și un centru de cost activ, din compania ta.']);
        }
        return [$department,$center];
    }
}
