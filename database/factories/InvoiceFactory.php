<?php
namespace Database\Factories;
use App\Models\{Invoice,Supplier};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class InvoiceFactory extends Factory
{
    protected $model=Invoice::class;
    public function definition(): array {
        return ['supplier_id'=>fn()=>Supplier::factory()->create()->id,'number'=>fake()->unique()->bothify('TEST-####-??'),'invoice_date'=>now()->startOfMonth()->toDateString(),
            'due_date'=>now()->startOfMonth()->addDays(14)->toDateString(),'currency'=>'RON','subtotal_minor'=>125000,'tax_minor'=>0,'total_minor'=>125000,'status'=>'finalized'];
    }
}
