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
    /**
     * Le mot de passe d'essai, calculé une seule fois.
     */
    protected static ?string $password;

    /**
     * Un utilisateur inventé, pour les tests.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Compte ordinaire : actif, mot de passe déjà personnalisé. Les tests
            // qui vérifient un compte inactif ou un mot de passe temporaire le
            // précisent explicitement (S-01, S-04).
            'is_active' => true,
            'must_change_password' => false,
        ];
    }

    /**
     * Le même, avec une adresse e-mail pas encore vérifiée.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
