<?php

namespace Database\Factories;

use App\Models\SupportMessage;
use App\Models\SupportRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportMessage>
 */
class SupportMessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'support_request_id' => SupportRequest::factory(),
            'user_id' => User::factory(),
            'sender_name' => fake()->name(),
            'sender_role' => 'vendor',
            'body' => fake()->paragraph(),
        ];
    }
}
