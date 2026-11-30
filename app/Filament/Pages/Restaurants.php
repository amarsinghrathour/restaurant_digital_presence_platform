<?php

namespace App\Filament\Pages;

use App\Domain\Restaurants\OnboardRestaurant;
use App\Models\Restaurant;
use Filament\Pages\Page;
use Filament\Panel;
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

    public function onboard(OnboardRestaurant $onboard): void
    {
        abort_unless(auth()->user()?->is_platform_admin, 403);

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

        $onboard([
            'name' => $data['name'],
            'slug' => $data['slugInput'],
            'owner_name' => $data['ownerName'],
            'owner_email' => $data['ownerEmail'],
            'password' => $data['password'],
        ]);
        $this->reset('name', 'slugInput', 'ownerName', 'ownerEmail');
        session()->flash('status', 'Restaurant and owner account created.');
    }

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'restaurants';
    }

    protected function getViewData(): array
    {
        abort_unless(auth()->user()?->is_platform_admin, 403);

        return ['restaurants' => Restaurant::with('users')->latest()->limit(100)->get()];
    }
}
