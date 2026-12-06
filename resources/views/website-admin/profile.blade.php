@php
    $profileErrors = $errors->getBag('profile');
    $profileValue = static function (string $name, mixed $saved = null) use ($profileErrors): string {
        $value = $profileErrors->any() ? old($name, $saved) : $saved;

        return is_scalar($value) ? (string) $value : '';
    };
@endphp
<x-admin.card title="Restaurant profile">
    @if ($profileErrors->any())
        <ul role="alert">
            @foreach ($profileErrors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    <form method="post" action="{{ route('website.profile', $restaurant->slug) }}" class="tableleaf-form-grid">
        @csrf
        @method('PUT')
        <label class="form-label tableleaf-form-wide">Introduction <textarea class="form-control" name="intro" maxlength="2400" rows="4">{{ $profileValue('intro', $profile?->intro) }}</textarea></label>
        <label class="form-label tableleaf-form-wide">Address <textarea class="form-control" name="address" maxlength="1000" rows="3" autocomplete="street-address">{{ $profileValue('address', $profile?->address) }}</textarea></label>
        <label class="form-label">Phone <input class="form-control" name="phone" type="tel" maxlength="32" autocomplete="tel" value="{{ $profileValue('phone', $profile?->phone) }}"></label>
        <label class="form-label">WhatsApp number <input class="form-control" name="whatsapp" type="tel" maxlength="32" value="{{ $profileValue('whatsapp', $profile?->whatsapp) }}"></label>
        <label class="form-label">Email <input class="form-control" name="email" type="email" maxlength="255" autocomplete="email" value="{{ $profileValue('email', $profile?->email) }}"></label>
        <label class="form-label">Directions URL <input class="form-control" name="map_url" type="url" maxlength="2048" value="{{ $profileValue('map_url', $profile?->map_url) }}"></label>
        <label class="form-label">Reservation URL <input class="form-control" name="reservation_url" type="url" maxlength="2048" value="{{ $profileValue('reservation_url', $profile?->reservation_url) }}"></label>
        <label class="form-label">Cuisines <small>Separate entries with commas.</small><input class="form-control" name="cuisines" maxlength="400" value="{{ $profileValue('cuisines', implode(', ', $profile?->cuisines ?? [])) }}"></label>
        <label class="form-label">Amenities <small>Separate entries with commas.</small><input class="form-control" name="amenities" maxlength="400" value="{{ $profileValue('amenities', implode(', ', $profile?->amenities ?? [])) }}"></label>
        <label class="form-label">Payment methods <small>Separate entries with commas.</small><input class="form-control" name="payment_methods" maxlength="400" value="{{ $profileValue('payment_methods', implode(', ', $profile?->payment_methods ?? [])) }}"></label>
        <fieldset class="tableleaf-form-grid tableleaf-form-wide">
            <legend>Social links</legend>
            @foreach ($socialNetworks as $network)
                <label class="form-label">{{ ucfirst($network) }}
                    <input class="form-control" name="social_links[{{ $network }}]" type="url" maxlength="2048" value="{{ $profileValue('social_links.'.$network, $profile?->social_links[$network] ?? null) }}">
                </label>
            @endforeach
        </fieldset>
        <fieldset class="tableleaf-form-wide">
            <legend>Opening hours</legend>
            <p>Use local time. Leave both fields blank for a closed day. If the closing time is earlier, the restaurant closes the next day.</p>
            <div class="tableleaf-form-grid">
                @foreach ($days as $day)
                    <fieldset>
                        <legend>{{ ucfirst($day) }}</legend>
                        <label class="form-label">Opens <input class="form-control" name="opening_hours[{{ $day }}][opens]" type="time" value="{{ $profileValue('opening_hours.'.$day.'.opens', $profile?->opening_hours[$day]['opens'] ?? null) }}"></label>
                        <label class="form-label">Closes <input class="form-control" name="opening_hours[{{ $day }}][closes]" type="time" value="{{ $profileValue('opening_hours.'.$day.'.closes', $profile?->opening_hours[$day]['closes'] ?? null) }}"></label>
                    </fieldset>
                @endforeach
            </div>
        </fieldset>
        <div class="tableleaf-form-wide"><button type="submit">Save restaurant profile</button></div>
    </form>
</x-admin.card>
