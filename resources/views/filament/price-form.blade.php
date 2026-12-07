<form method="post" action="{{ route('workspace.item', [$restaurant->slug, $item->id]) }}" class="editor-actions dish-form">
    @csrf
    <input type="hidden" name="return_to" value="pricing">
    <label>Price ({{ $restaurant->currency }})
        <input name="price" inputmode="decimal" pattern="[0-9]{1,7}(\.[0-9]{1,2})?" required value="{{ number_format($item->price_minor / 100, 2, '.', '') }}">
    </label>
    <x-filament::button type="submit">Save price</x-filament::button>
</form>
