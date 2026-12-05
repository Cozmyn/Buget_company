<?php
namespace Database\Factories;
use App\Models\{Expense,Department,CostCenter,ExpenseCategory,Supplier};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class ExpenseFactory extends Factory
{
    protected $model=Expense::class;
    public function definition(): array {
        return ['department_id'=>fn()=>Department::factory()->create()->id,
            'cost_center_id'=>fn(array $attributes)=>CostCenter::factory()->create(['department_id'=>$attributes['department_id']])->id,
            'expense_category_id'=>fn()=>ExpenseCategory::factory()->create()->id,'supplier_id'=>fn()=>Supplier::factory()->create()->id,
            'date'=>now()->toDateString(),'year'=>now()->year,'month'=>now()->month,'description'=>'Cheltuială demonstrativă',
            'amount_minor'=>17500,'tax_minor'=>0,'status'=>'finalized'];
    }
}
