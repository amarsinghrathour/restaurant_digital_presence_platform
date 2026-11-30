<?php

namespace Database\Factories;

use App\Models\AvailabilityWindow;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AvailabilityWindow> */
class AvailabilityWindowFactory extends Factory
{
    public function definition(): array
    {
        return [
            'iso_weekday' => 1,
            'starts_at_minute' => 9 * 60,
            'ends_at_minute' => 17 * 60,
        ];
    }
}
