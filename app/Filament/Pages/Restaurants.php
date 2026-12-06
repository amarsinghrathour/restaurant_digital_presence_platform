<?php

namespace App\Filament\Pages;

use App\Domain\Restaurants\OnboardRestaurant;
use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\Restaurant;
use App\Models\User;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Restaurants extends Page
{
    protected static ?string $slug = '/';

    protected string $view = 'filament.restaurants';

    public string $name = '';

    public string $slugInput = '';

    public string $ownerName = '';

    public string $ownerEmail = '';

    public string $password = '';

    public function onboard(OnboardRestaurant $onboard, RecordRestaurantAudit $recordAudit): void
    {
        $admin = $this->requirePlatformAdmin();

        $this->slugInput = Str::slug($this->slugInput ?: $this->name);
        $this->ownerEmail = Str::lower(trim($this->ownerEmail));
        try {
            $data = $this->validate([
                'name' => 'required|string|max:255',
                'slugInput' => 'required|max:100|unique:restaurants,slug',
                'ownerName' => 'required|string|max:255',
                'ownerEmail' => 'required|email|max:255|unique:users,email',
                'password' => 'required|string|min:12|max:72',
            ]);
        } finally {
            $this->reset('password');
        }

        DB::transaction(function () use ($onboard, $recordAudit, $admin, $data): void {
            $restaurant = $onboard([
                'name' => $data['name'],
                'slug' => $data['slugInput'],
                'owner_name' => $data['ownerName'],
                'owner_email' => $data['ownerEmail'],
                'password' => $data['password'],
            ]);
            $recordAudit($restaurant, $admin, 'restaurant.onboarded');
        });
        $this->reset('name', 'slugInput', 'ownerName', 'ownerEmail');
        session()->flash('status', 'Restaurant and owner account created.');
    }

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'restaurants';
    }

    protected function getViewData(): array
    {
        $this->requirePlatformAdmin();

        return ['restaurants' => Restaurant::with('users')->latest()->limit(100)->get()];
    }

    private function requirePlatformAdmin(): User
    {
        $user = auth('platform')->user();
        abort_unless(
            $user instanceof User
                && $user->is_platform_admin
                && (! config('platform.mfa_required') || filled($user->getAppAuthenticationSecret())),
            403,
        );

        return $user;
    }
}
