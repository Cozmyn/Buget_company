<?php
namespace Database\Factories;
use App\Models\{Customer};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class CustomerFactory extends Factory
{
    protected $model=Customer::class;
    public function definition(): array {
        return ['name'=>fake()->unique()->company(),'tax_id'=>null,'active'=>true];
    }
}
