<?php
namespace Database\Factories;
use App\Models\{ExpenseCategory};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class ExpenseCategoryFactory extends Factory
{
    protected $model=ExpenseCategory::class;
    public function definition(): array {
        return ['name'=>'Cost '.fake()->unique()->words(2,true),'parent_id'=>null,'active'=>true];
    }
}
