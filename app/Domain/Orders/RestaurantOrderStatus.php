<?php

namespace App\Domain\Orders;

enum RestaurantOrderStatus: string
{
    case Submitted = 'submitted';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Served = 'served';

    public function next(): ?self
    {
        return match ($this) {
            self::Submitted => self::Preparing,
            self::Preparing => self::Ready,
            self::Ready => self::Served,
            self::Served => null,
        };
    }
}
