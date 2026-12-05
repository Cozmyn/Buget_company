<?php
namespace Database\Factories;
use App\Models\{InvoiceLine,Invoice,Department,CostCenter,ExpenseCategory};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class InvoiceLineFactory extends Factory
{
    protected $model=InvoiceLine::class;
    public function definition(): array {
        return ['invoice_id'=>fn()=>Invoice::factory()->create()->id,'description'=>'Servicii lunare',
            'department_id'=>fn()=>Department::factory()->create()->id,
            'cost_center_id'=>fn(array $attributes)=>CostCenter::factory()->create(['department_id'=>$attributes['department_id']])->id,
            'expense_category_id'=>fn()=>ExpenseCategory::factory()->create()->id,
            'quantity'=>'1.0000','unit_price_minor'=>125000,'subtotal_minor'=>125000,'tax_minor'=>0,'total_minor'=>125000];
    }
}
