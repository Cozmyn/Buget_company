<?php
namespace Database\Factories;
use App\Models\{BudgetYear};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class BudgetYearFactory extends Factory
{
    protected $model=BudgetYear::class;
    public function definition(): array {
        return ['year'=>now()->year];
    }
}
