<label>Price
    <input name="price" inputmode="decimal" required maxlength="10"
        value="{{ $regular === null ? '' : App\Domain\Pricing\Price::display($regular) }}">
</label>
<label>Discount price
    <input name="discount_price" inputmode="decimal" maxlength="10"
        value="{{ $discount === null ? '' : App\Domain\Pricing\Price::display($discount) }}">
</label>
