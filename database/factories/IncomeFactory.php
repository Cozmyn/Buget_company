<?php
namespace Database\Factories;
use App\Models\{Income,Department,CostCenter,IncomeCategory,Customer};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class IncomeFactory extends Factory
{
    protected $model=Income::class;
    public function definition(): array {
        return ['department_id'=>fn()=>Department::factory()->create()->id,
            'cost_center_id'=>fn(array $attributes)=>CostCenter::factory()->create(['department_id'=>$attributes['department_id']])->id,
            'income_category_id'=>fn()=>IncomeCategory::factory()->create()->id,'customer_id'=>fn()=>Customer::factory()->create()->id,
            'source'=>'manual','date'=>now()->toDateString(),'year'=>now()->year,'month'=>now()->month,'description'=>'Venit demonstrativ',
            'amount_minor'=>175000,'tax_minor'=>0,'status'=>'finalized','recurring_monthly'=>false];
    }
}
