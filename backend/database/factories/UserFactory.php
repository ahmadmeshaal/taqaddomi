<?php

namespace Database\Factories;

use App\Models\Account\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function configure(): static
    {
        return $this->afterMaking(function (User $user) {
            if (! $user->isAdult() || $user->email_verified_at === null) {
                $user->account_visibility = 'private';
            }
        });
    }

    public function definition(): array
    {
        return [
            'full_name' => 'Demo '.fake()->firstName(),
            'username' => fake()->unique()->bothify('demo_##########'),
            'email' => fake()->unique()->bothify('reader##########@example.test'),
            'password' => static::$password ??= Hash::make(Str::random(48)),
            'date_of_birth' => today()->subYears(25)->toDateString(),
            'email_verified_at' => now(),
            'account_status' => 'active',
            'account_visibility' => 'private',
        ];
    }

    public function verified(): static
    {
        return $this->state(fn () => ['email_verified_at' => now()]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function adult(): static
    {
        return $this->state(fn () => ['date_of_birth' => today()->subYears(28)]);
    }

    public function minor(): static
    {
        return $this->state(fn () => ['date_of_birth' => today()->subYears(16)]);
    }

    public function privateAccount(): static
    {
        return $this->state(fn () => ['account_visibility' => 'private']);
    }

    public function publicAccount(): static
    {
        return $this->state(fn () => ['account_visibility' => 'public']);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['account_status' => 'suspended']);
    }

    public function banned(): static
    {
        return $this->state(fn () => ['account_status' => 'banned']);
    }

    public function deactivated(): static
    {
        return $this->state(fn () => ['account_status' => 'deactivated', 'deactivated_at' => now()]);
    }

    public function pendingDeletion(): static
    {
        return $this->state(fn () => ['account_status' => 'pending_deletion', 'deletion_requested_at' => now()]);
    }
}
