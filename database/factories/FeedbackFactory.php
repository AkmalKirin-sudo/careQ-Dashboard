<?php

namespace Database\Factories;

use App\Enums\TicketState;
use App\Models\Feedback;
use App\Models\QueueTicket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Feedback>
 */
class FeedbackFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_id' => QueueTicket::factory()->state([
                'state' => TicketState::Completed,
                'completed_at' => now(),
            ]),
            'rating' => fake()->numberBetween(1, 5),
            'comment' => fake()->optional(0.75)->sentence(10),
        ];
    }
}
