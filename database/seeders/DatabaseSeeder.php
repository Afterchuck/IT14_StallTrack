<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the local demo administrator, collector, vendors, stalls, and related sample records.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo data seeding is disabled outside local/testing.');
        }
        $this->call(AdminSeeder::class);
        $this->call(CollectorSeeder::class);
        $this->call(VendorSeeder::class);
        $this->call(StallSeeder::class);
        if (! User::where('email', 'test@example.com')->exists()) {
            User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);
        }
    }
}
