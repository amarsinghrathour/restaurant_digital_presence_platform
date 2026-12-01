<?php

namespace Database\Factories;

use App\Domain\Themes\MenuTheme;
use App\Models\ThemePublication;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ThemePublication> */
class ThemePublicationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'revision' => 1,
            'configuration' => MenuTheme::normalize(['preset' => 'modern']),
            'description' => fake()->sentence(),
        ];
    }
}
