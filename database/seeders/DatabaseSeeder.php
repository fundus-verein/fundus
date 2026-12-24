<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Testdaten für die lokale Entwicklung (php artisan db:seed).
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Testkonto',
            'email' => 'test@example.org',
        ]);
    }
}
