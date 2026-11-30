@if (session('registration_completed'))
    <p role="status">Your email is verified. Sign in to your restaurant workspace.</p>
@endif

<x-filament::link :href="route('restaurant.registration.create')">
    Register a restaurant
</x-filament::link>
