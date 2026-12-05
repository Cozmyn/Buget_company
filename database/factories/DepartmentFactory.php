<?php
namespace Database\Factories;
use App\Models\{Department};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class DepartmentFactory extends Factory
{
    protected $model=Department::class;
    public function definition(): array {
        return ['name'=>'Departament '.fake()->unique()->company(),'active'=>true];
    }
}
