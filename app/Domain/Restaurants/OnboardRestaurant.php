<?php

namespace App\Domain\Restaurants;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OnboardRestaurant
{
    public function __invoke(array $data): Restaurant
    {
        return DB::transaction(function () use ($data) {
            $owner = User::create([
                'name' => $data['owner_name'],
                'email' => $data['owner_email'],
                'password' => $data['password'],
            ]);
            $restaurant = Restaurant::create([
                'name' => $data['name'],
                'slug' => $data['slug'],
            ]);
            $restaurant->users()->attach($owner);

            return $restaurant;
        });
    }
}
