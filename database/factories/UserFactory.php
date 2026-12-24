<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\Kontextpflicht;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Einmal berechneter Kennwort-Hash, damit Tests nicht jedes Mal neu hashen.
     */
    protected static ?string $password;

    /**
     * Standardwerte für ein erzeugtes Testkonto.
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
        ];
    }

    /**
     * Konten aus der Fabrik sind Testaufbau. Im Betrieb legt sie die Benutzerverwaltung mit eigenem Vorgang an;
     * hier steht „Testaufbau“ im Änderungsprotokoll, damit die Kontextpflicht der Tests greift (E-07).
     *
     * @param  (callable(): array<string, mixed>)|array<string, mixed>  $attributes
     * @return User|Collection<int, User>
     */
    public function create($attributes = [], ?Model $parent = null)
    {
        return Kontextpflicht::testaufbau(fn () => parent::create($attributes, $parent));
    }

    /**
     * Variante: E-Mail-Adresse noch nicht bestätigt.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
