<?php

namespace App\Filament\Pages;

use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Support\Components\Attributes\Unexposed;

class PanelLogin extends Login
{
    #[Unexposed]
    public function mount(): void
    {
        if (Filament::auth()->check()) {
            $dashboardUrl = Filament::getUrl();
            $user = Filament::auth()->user();

            if (Filament::getCurrentPanel()->getId() === 'restaurant' && $user instanceof User) {
                $restaurantSlug = $user->restaurants()->orderBy('name')->value('restaurants.slug');
                if (filled($restaurantSlug)) {
                    $dashboardUrl = route('workspace.overview', ['restaurant' => $restaurantSlug]);
                }
            }

            $this->redirectIntended($dashboardUrl);

            return;
        }

        parent::mount();
    }
}
