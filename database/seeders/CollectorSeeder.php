<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class CollectorSeeder extends Seeder
{
    /**
     * Create or repair the local demo collector account without resetting an existing password.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo collector seeding is disabled outside local/testing.');
        }

        $email = 'collector@stalltrack.com';
        $password = config('security.demo_collector_password');

        if (! is_string($password) || trim($password) === '') {
            $password = 'collector123';
        }

        $collector = User::whereRaw('LOWER(email) = ?', [strtolower($email)])->first();

        if ($collector !== null && $collector->role === 'collector' && ! empty($collector->password)) {
            return;
        }

        if ($collector === null) {
            User::create([
                'email' => $email,
                'name' => 'Market Collector',
                'password' => Hash::make($password),
                'role' => 'collector',
                'email_verified_at' => now(),
            ]);

            return;
        }

        $collector->fill([
            'name' => $collector->name ?: 'Market Collector',
            'role' => 'collector',
            'email_verified_at' => $collector->email_verified_at ?? now(),
        ]);

        if (empty($collector->password)) {
            $collector->password = Hash::make($password);
        }

        $collector->save();
    }
}
