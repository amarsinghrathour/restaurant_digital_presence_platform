<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RestaurantStaffInvitation extends Notification
{
    public function __construct(
        public readonly string $restaurantName,
        #[\SensitiveParameter] public readonly string $url,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('You have a restaurant staff invitation')
            ->line('You have been invited to join '.$this->restaurantName.' on Tableleaf.')
            ->action('Review invitation', $this->url)
            ->line('The invitation expires after 48 hours.');
    }
}
