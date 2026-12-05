<?php
namespace Database\Factories;
use App\Models\{User};
use Illuminate\Database\Eloquent\Factories\Factory;

/** Fixtures are scoped to the authenticated test company. */
final class UserFactory extends Factory
{
    protected $model=User::class;
    public function definition(): array {
        return ['name'=>fake()->name(),'email'=>fake()->unique()->safeEmail(),'password'=>'Test-Local-2026!','remember_token'=>null];
    }
}
