<?php

namespace Database\Factories;

use App\Models\Menu;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Menu> */
class MenuFactory extends Factory
{
    /** @return array{name: string, slug: string} */
    public function definition(): array
    {
        return [
            'name' => 'Lunch menu',
            'slug' => 'lunch-'.Str::lower(Str::random(10)),
        ];
    }
}
