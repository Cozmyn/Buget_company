<?php
namespace Database\Factories;
use App\Models\{IncomeCategory};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class IncomeCategoryFactory extends Factory
{
    protected $model=IncomeCategory::class;
    public function definition(): array {
        return ['name'=>'Venit '.fake()->unique()->words(2,true),'parent_id'=>null,'active'=>true];
    }
}
