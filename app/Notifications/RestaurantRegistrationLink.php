<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RestaurantRegistrationLink extends Notification
{
    public function __construct(public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Complete your Tableleaf registration')
            ->line('Confirm your email address and choose a password to create your restaurant workspace.')
            ->action('Verify email address', $this->url)
            ->line('This link expires in 30 minutes. If you did not request it, you can ignore this message.');
    }
}
