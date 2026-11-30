<?php

namespace App\Filament\Pages;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class RequestRestaurantPasswordReset extends RequestPasswordReset
{
    #[Exposed]
    public function request(): void
    {
        $canonicalOrigin = Request::create(config('app.url'))->getSchemeAndHttpHost();
        abort_unless(request()->getSchemeAndHttpHost() === $canonicalOrigin, 403);

        parent::request();
    }

    protected function getFailureNotification(string $status): ?Notification
    {
        if ($status === Password::INVALID_USER) {
            return $this->getSentNotification(Password::RESET_LINK_SENT);
        }

        return parent::getFailureNotification($status);
    }
}
