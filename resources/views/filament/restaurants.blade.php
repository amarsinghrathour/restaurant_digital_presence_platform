<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    <x-filament::section heading="Onboard a restaurant">
        <form wire:submit="onboard" class="editor-grid">
            <label>Restaurant name<input wire:model="name" required maxlength="255"></label>
            <label>Public slug <small>(optional)</small><input wire:model="slugInput" maxlength="100" placeholder="Created from the name"></label>
            <label>Owner name<input wire:model="ownerName" required maxlength="255"></label>
            <label>Owner email<input wire:model="ownerEmail" type="email" required maxlength="255"></label>
            <label>Initial password<input wire:model="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
            @if ($errors->any())
                <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            @endif
            <div class="editor-wide"><x-filament::button type="submit">Create restaurant</x-filament::button></div>
        </form>
    </x-filament::section>
    <x-filament::section heading="Restaurants">
        <ul class="record-list">
            @forelse ($restaurants as $restaurant)
                <li><strong>{{ $restaurant->name }}</strong> <span>{{ $restaurant->users->pluck('email')->join(', ') }} · {{ $restaurant->published_at ? 'Published' : 'Draft' }}</span></li>
            @empty
                <li>No restaurants yet.</li>
            @endforelse
        </ul>
    </x-filament::section>
</x-filament-panels::page>
