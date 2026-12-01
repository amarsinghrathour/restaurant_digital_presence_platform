<?php

namespace App\Domain\Restaurants;

enum RestaurantPageType: string
{
    case About = 'about';
    case Gallery = 'gallery';
    case Contact = 'contact';
    case Location = 'location';
    case Hours = 'hours';
    case Offers = 'offers';
    case Privacy = 'privacy';
    case Terms = 'terms';

    public function label(): string
    {
        return match ($this) {
            self::Hours => 'Opening hours',
            self::Privacy => 'Privacy policy',
            self::Terms => 'Terms',
            default => ucfirst($this->value),
        };
    }
}
