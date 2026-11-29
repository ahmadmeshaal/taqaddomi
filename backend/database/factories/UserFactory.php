<?php

namespace Database\Factories;

use App\Models\Account\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),

            'username' => fake()->unique()->bothify('user_##########'),

            'email' => fake()->unique()->safeEmail(),

            'password' => static::$password ??= Hash::make('password'),

            'date_of_birth' => fake()
                ->dateTimeBetween('-40 years', '-18 years')
                ->format('Y-m-d'),

            'email_verified_at' => now(),

            'account_status' => 'active',

            'account_visibility' => 'private',

            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
