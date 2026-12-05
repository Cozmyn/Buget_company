<?php
namespace Database\Factories;
use App\Models\{CostCenter,Department};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class CostCenterFactory extends Factory
{
    protected $model=CostCenter::class;
    public function definition(): array {
        return ['name'=>'Centru '.fake()->unique()->word(),'department_id'=>fn()=>Department::factory()->create()->id,'active'=>true];
    }
}
