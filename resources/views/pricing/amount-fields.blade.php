<div class="col-12 col-md-3">
    <label class="form-label" for="price-{{ $fieldPrefix }}">Price</label>
    <input class="form-control" id="price-{{ $fieldPrefix }}" name="price" inputmode="decimal" required maxlength="10"
        value="{{ $regular === null ? '' : App\Domain\Pricing\Price::display($regular) }}">
</div>
<div class="col-12 col-md-3">
    <label class="form-label" for="discount-price-{{ $fieldPrefix }}">Discount price</label>
    <input class="form-control" id="discount-price-{{ $fieldPrefix }}" name="discount_price" inputmode="decimal" maxlength="10"
        value="{{ $discount === null ? '' : App\Domain\Pricing\Price::display($discount) }}">
</div>
