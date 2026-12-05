<?php
namespace Database\Factories;
use App\Models\{BudgetLine,BudgetYear,Department,CostCenter,ExpenseCategory};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class BudgetLineFactory extends Factory
{
    protected $model=BudgetLine::class;
    public function definition(): array {
        return ['budget_year_id'=>fn()=>BudgetYear::firstOrCreate(['year'=>now()->year])->id,'month'=>1,
            'department_id'=>fn()=>Department::factory()->create()->id,
            'cost_center_id'=>fn(array $attributes)=>CostCenter::factory()->create(['department_id'=>$attributes['department_id']])->id,
            'expense_category_id'=>fn()=>ExpenseCategory::factory()->create()->id,'income_category_id'=>null,'amount_minor'=>125000];
    }
}
