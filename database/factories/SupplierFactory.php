<?php
namespace Database\Factories;
use App\Models\{Supplier};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class SupplierFactory extends Factory
{
    protected $model=Supplier::class;
    public function definition(): array {
        return ['name'=>fake()->unique()->company(),'tax_id'=>null,'active'=>true];
    }
}
