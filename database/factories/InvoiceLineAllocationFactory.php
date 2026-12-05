<?php
namespace Database\Factories;
use App\Models\{InvoiceLineAllocation,InvoiceLine};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class InvoiceLineAllocationFactory extends Factory
{
    protected $model=InvoiceLineAllocation::class;
    public function definition(): array {
        return ['invoice_line_id'=>fn()=>InvoiceLine::factory()->create()->id,'year'=>now()->year,'month'=>1,'amount_minor'=>125000];
    }
}
