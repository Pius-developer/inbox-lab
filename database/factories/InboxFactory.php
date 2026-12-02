<?php

namespace Database\Factories;

use App\Models\Inbox;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Inbox> */
class InboxFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->words(2, true), 'retention_days' => 7];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Inbox $inbox) {
            $inbox->user_id ??= User::factory()->create()->id;
            $inbox->rotateToken();
        });
    }
}
