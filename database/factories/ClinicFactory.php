<?php

namespace Database\Factories;

use App\Models\Clinic;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Clinic> */
class ClinicFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Klinik Kesihatan '.$this->faker->city(),
            'code' => strtoupper($this->faker->unique()->lexify('????')),
            'latitude' => 2.3100,
            'longitude' => 102.4300,
            'outer_radius_m' => 5000,
            'inner_radius_m' => 100,
            'moh_wait_target_mins' => 60,
        ];
    }
}
