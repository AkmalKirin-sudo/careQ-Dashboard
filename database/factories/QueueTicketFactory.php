<?php

namespace Database\Factories;

use App\Enums\TicketState;
use App\Models\Clinic;
use App\Models\QueueTicket;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<QueueTicket> */
class QueueTicketFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sequence = $this->faker->unique()->numberBetween(1, 9999);

        return [
            'uuid' => Str::uuid()->toString(),
            'clinic_id' => Clinic::factory(),
            'queue_date' => now()->toDateString(),
            'sequence_number' => $sequence,
            'ticket_number' => sprintf('A-%03d', $sequence),
            'patient_name' => $this->faker->name(),
            'patient_phone' => null,
            'state' => TicketState::Scheduled,
            'outer_geofence_verified' => false,
            'inner_geofence_verified' => false,
            'scheduled_at' => now(),
        ];
    }

    public function waiting(): static
    {
        return $this->state(fn (array $attributes) => [
            'state' => TicketState::Waiting,
            'checked_in_at' => now()->subMinutes(30),
        ]);
    }
}
