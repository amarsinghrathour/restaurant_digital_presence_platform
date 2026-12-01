@php
    $profileErrors = $errors->getBag('profile');
    $profileValue = static function (string $name, mixed $saved = null) use ($profileErrors): string {
        $value = $profileErrors->any() ? old($name, $saved) : $saved;

        return is_scalar($value) ? (string) $value : '';
    };
@endphp
<section class="editor-card">
    <h2>Restaurant profile</h2>
    @if ($profileErrors->any())
        <ul role="alert">
            @foreach ($profileErrors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    <form method="post" action="{{ route('website.profile', $restaurant->slug) }}" class="editor-grid">
        @csrf
        @method('PUT')
        <label class="editor-wide">Introduction <textarea name="intro" maxlength="2400" rows="4">{{ $profileValue('intro', $profile?->intro) }}</textarea></label>
        <label class="editor-wide">Address <textarea name="address" maxlength="1000" rows="3" autocomplete="street-address">{{ $profileValue('address', $profile?->address) }}</textarea></label>
        <label>Phone <input name="phone" type="tel" maxlength="32" autocomplete="tel" value="{{ $profileValue('phone', $profile?->phone) }}"></label>
        <label>WhatsApp number <input name="whatsapp" type="tel" maxlength="32" value="{{ $profileValue('whatsapp', $profile?->whatsapp) }}"></label>
        <label>Email <input name="email" type="email" maxlength="255" autocomplete="email" value="{{ $profileValue('email', $profile?->email) }}"></label>
        <label>Directions URL <input name="map_url" type="url" maxlength="2048" value="{{ $profileValue('map_url', $profile?->map_url) }}"></label>
        <label>Reservation URL <input name="reservation_url" type="url" maxlength="2048" value="{{ $profileValue('reservation_url', $profile?->reservation_url) }}"></label>
        <label>Cuisines <small>Separate entries with commas.</small><input name="cuisines" maxlength="400" value="{{ $profileValue('cuisines', implode(', ', $profile?->cuisines ?? [])) }}"></label>
        <label>Amenities <small>Separate entries with commas.</small><input name="amenities" maxlength="400" value="{{ $profileValue('amenities', implode(', ', $profile?->amenities ?? [])) }}"></label>
        <label>Payment methods <small>Separate entries with commas.</small><input name="payment_methods" maxlength="400" value="{{ $profileValue('payment_methods', implode(', ', $profile?->payment_methods ?? [])) }}"></label>
        <fieldset class="editor-grid editor-wide">
            <legend>Social links</legend>
            @foreach ($socialNetworks as $network)
                <label>{{ ucfirst($network) }}
                    <input name="social_links[{{ $network }}]" type="url" maxlength="2048" value="{{ $profileValue('social_links.'.$network, $profile?->social_links[$network] ?? null) }}">
                </label>
            @endforeach
        </fieldset>
        <fieldset class="editor-wide">
            <legend>Opening hours</legend>
            <p>Use local time. Leave both fields blank for a closed day. If the closing time is earlier, the restaurant closes the next day.</p>
            <div class="editor-grid">
                @foreach ($days as $day)
                    <fieldset>
                        <legend>{{ ucfirst($day) }}</legend>
                        <label>Opens <input name="opening_hours[{{ $day }}][opens]" type="time" value="{{ $profileValue('opening_hours.'.$day.'.opens', $profile?->opening_hours[$day]['opens'] ?? null) }}"></label>
                        <label>Closes <input name="opening_hours[{{ $day }}][closes]" type="time" value="{{ $profileValue('opening_hours.'.$day.'.closes', $profile?->opening_hours[$day]['closes'] ?? null) }}"></label>
                    </fieldset>
                @endforeach
            </div>
        </fieldset>
        <div class="editor-wide"><button type="submit">Save restaurant profile</button></div>
    </form>
</section>
