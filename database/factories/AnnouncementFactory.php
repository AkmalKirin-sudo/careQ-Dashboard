<?php

namespace Database\Factories;

use App\Models\Announcement;
use App\Models\Clinic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Announcement>
 */
class AnnouncementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'clinic_id' => Clinic::factory(),
            'created_by_user_id' => User::factory(),
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(2),
            'severity' => 'info',
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => null,
        ];
    }

    public function urgent(): static
    {
        return $this->state(fn (array $attributes) => [
            'severity' => 'urgent',
        ]);
    }

    public function warning(): static
    {
        return $this->state(fn (array $attributes) => [
            'severity' => 'warning',
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => true,
            'starts_at' => now()->addHours(2),
            'ends_at' => now()->addDays(2),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => true,
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subHour(),
        ]);
    }
}
