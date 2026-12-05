<?php

namespace Database\Factories\Admin;

use App\Models\Admin\Admin;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<Admin> */
class AdminFactory extends Factory
{
    protected $model = Admin::class;

    public function definition(): array
    {
        return [
            'full_name' => 'Demo Reviewer',
            'username' => fake()->unique()->bothify('review_########'),
            'email' => fake()->unique()->bothify('review########@example.test'),
            'password' => Hash::make(Str::random(48)),
            'role' => 'admin',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
