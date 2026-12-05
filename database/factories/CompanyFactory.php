<?php
namespace Database\Factories;
use App\Models\{Company};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class CompanyFactory extends Factory
{
    protected $model=Company::class;
    public function definition(): array {
        return ['name'=>fake()->company(),'tax_id'=>null,'income_recognition'=>'invoice_date'];
    }
}
