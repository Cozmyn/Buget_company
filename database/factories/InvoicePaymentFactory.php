<?php
namespace Database\Factories;
use App\Models\{InvoicePayment,Invoice};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class InvoicePaymentFactory extends Factory
{
    protected $model=InvoicePayment::class;
    public function definition(): array {
        return ['invoice_id'=>fn()=>Invoice::factory()->create()->id,'date'=>now()->toDateString(),'amount_minor'=>125000,'method'=>'transfer','account'=>'Cont de test'];
    }
}
