<?php

namespace Database\Factories;

use App\Models\Clinic;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ConsultationRoom> */
class ConsultationRoomFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'clinic_id' => Clinic::factory(),
            'room_number' => 'Room '.$this->faker->unique()->numberBetween(1, 20),
            'status' => 'available',
        ];
    }
}
