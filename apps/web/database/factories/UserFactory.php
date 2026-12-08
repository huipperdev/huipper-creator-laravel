<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        $username = 'user_'.strtolower(Str::random(10));
        $email = $username.'@example.test';

        return [
            'public_id' => (string) Str::ulid(),
            'display_name' => fake()->name(),
            'username' => $username,
            'username_normalized' => strtolower($username),
            'email' => $email,
            'email_normalized' => strtolower($email),
            'email_verified_at' => now()->utc(),
            'password' => static::$password ??= Hash::make('StrongPass#2026!'),
            'primary_role' => 'fan',
            'is_staff_admin' => false,
            'is_owner_admin' => false,
            'account_state' => 'active',
            'creator_review_state' => 'not_applied',
            'theme_preference' => 'system',
            'locale' => 'en',
            'presence_visible' => true,
            'mfa_enabled' => false,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
            'account_state' => 'unverified',
        ]);
    }

    public function approvedCreator(): static
    {
        return $this->state(fn (array $attributes) => [
            'primary_role' => 'creator',
            'account_state' => 'active',
            'creator_review_state' => 'approved',
        ]);
    }

    public function ownerAdmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_staff_admin' => true,
            'is_owner_admin' => true,
            'account_state' => 'active',
        ]);
    }

    public function staffAdmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_staff_admin' => true,
            'is_owner_admin' => false,
            'account_state' => 'active',
        ]);
    }
}
