<label for="delivery_charge">Delivery Charge</label>
<input type="number" step="1" min="0" max="2147483647" name="delivery_charge" id="delivery_charge"
       value="{{ old('delivery_charge', $deliveryCharge) }}" class="form-control @error('delivery_charge') is-invalid @enderror"
       aria-describedby="delivery_charge_hint" @required($deliveryRequired ?? false)>
@error('delivery_charge')<div class="invalid-feedback">{{ $message }}</div>@enderror
<small id="delivery_charge_hint" class="text-muted mt-1" hidden>
    Area rate: <span id="delivery_charge_suggested"></span> ·
    <button type="button" id="delivery_charge_reset" class="btn btn-link p-0 border-0 align-baseline" style="font-size: inherit">Use area rate</button>
</small>
