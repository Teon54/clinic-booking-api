<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => Role::Patient,
            'phone' => fake()->numerify('09#########'),
        ];
    }

    public function admin(): static
    {
        return $this->state(['role' => Role::Admin]);
    }

    public function receptionist(): static
    {
        return $this->state(['role' => Role::Receptionist]);
    }

    public function patient(): static
    {
        return $this->state(['role' => Role::Patient]);
    }

    public function doctor(string $specialty = 'Dentist'): static
    {
        return $this->state(['role' => Role::Doctor])
            ->afterCreating(fn (User $user) => $user->doctorProfile()->create([
                'specialty' => $specialty,
                'bio' => fake()->sentence(),
            ]));
    }
}
