@foreach($cartinfo as $value)
@php
    $lineDiscountKey = $value->options->details_id ?? ('row_' . $value->rowId);
    $lineDiscountField = 'line_discount.' . $lineDiscountKey;
    $lineDiscountVal = old($lineDiscountField, $value->options->line_discount ?? 0);
    $lineDiscountVal = is_numeric($lineDiscountVal) ? $lineDiscountVal : '';
    $lineSubtotal = \App\Support\OrderTotals::lineSubtotal((float) $value->price, (int) $value->qty);

    $product = \App\Models\Product::find($value->id);
    $sizesList = collect();
    $colorsList = collect();
    if ($product) {
        $sizeIds = \App\Models\ProductVariantPrice::where('product_id', $product->id)->whereNotNull('size_id')->pluck('size_id')->unique()->filter();
        $colorIds = \App\Models\ProductVariantPrice::where('product_id', $product->id)->whereNotNull('color_id')->pluck('color_id')->unique()->filter();
        if ($sizeIds->isNotEmpty()) {
            $sizesList = \App\Models\Size::whereIn('id', $sizeIds)->get();
        }
        if ($colorIds->isNotEmpty()) {
            $colorsList = \App\Models\Color::whereIn('id', $colorIds)->get();
        }
        if ($sizesList->isEmpty() && $colorsList->isEmpty()) {
            $sizesList = $product->sizes ?? collect();
            $colorsList = $product->colors ?? collect();
        }
    }
    $hasSizes = $sizesList->isNotEmpty();
    $hasColors = $colorsList->isNotEmpty();
    $currentSizeId = $value->options->size_id ?? $value->options->product_size ?? '';
    $currentColorId = $value->options->color_id ?? $value->options->product_color ?? '';
@endphp
<tr data-price="{{ $value->price }}" data-quantity="{{ $value->qty }}">
    <td>
        <img class="oe-product-img" src="{{ asset($value->options->image) }}" alt="">
    </td>
    <td><strong>{{ $value->name }}</strong></td>
    <td>
        @if($hasColors)
            <select class="form-select form-select-sm cart-color-selector oe-variant-select" data-id="{{ $value->rowId }}" data-product-id="{{ $value->id }}">
                <option value="">রঙ নির্বাচন</option>
                @foreach($colorsList as $c)
                    <option value="{{ $c->id }}" {{ (string) $currentColorId === (string) $c->id ? 'selected' : '' }}>
                        {{ $c->colorName ?? $c->color_name ?? $c->name ?? 'N/A' }}
                    </option>
                @endforeach
            </select>
        @else
            <span class="text-muted small">{{ $value->options->product_color_name ?? 'N/A' }}</span>
        @endif
    </td>
    <td>
        @if($hasSizes)
            <select class="form-select form-select-sm cart-size-selector oe-variant-select" data-id="{{ $value->rowId }}" data-product-id="{{ $value->id }}">
                <option value="">সাইজ নির্বাচন</option>
                @foreach($sizesList as $s)
                    <option value="{{ $s->id }}" {{ (string) $currentSizeId === (string) $s->id ? 'selected' : '' }}>
                        {{ $s->sizeName ?? $s->size_name ?? $s->name ?? 'N/A' }}
                    </option>
                @endforeach
            </select>
        @else
            <span class="text-muted small">{{ $value->options->product_size_name ?? 'N/A' }}</span>
        @endif
    </td>
    <td class="text-center">
        <div class="oe-qty-control">
            <button type="button" class="oe-qty-btn cart_decrement" value="{{ $value->qty }}" data-id="{{ $value->rowId }}" aria-label="কমান">−</button>
            <input type="text" value="{{ $value->qty }}" readonly class="oe-qty-input" />
            <button type="button" class="oe-qty-btn cart_increment" value="{{ $value->qty }}" data-id="{{ $value->rowId }}" aria-label="বাড়ান">+</button>
        </div>
    </td>
    <td class="text-end">৳{{ number_format($value->price, 2) }}</td>
    <td class="text-center">
        <input type="number"
               class="line-discount-input @error($lineDiscountField) is-invalid @enderror"
               name="line_discount[{{ $lineDiscountKey }}]"
               value="{{ $lineDiscountVal }}"
               aria-label="Line discount for {{ $value->name }}"
               min="0"
               max="{{ $lineSubtotal }}"
               step="0.01">
        @error($lineDiscountField)<div class="text-danger small">{{ $message }}</div>@enderror
    </td>
    <td class="text-end fw-semibold" data-line-amount>৳{{ number_format(\App\Support\OrderTotals::lineTotal($lineSubtotal, (float) $lineDiscountVal), 2) }}</td>
    <td class="text-center">
        <button type="button" class="btn btn-outline-danger btn-sm btn-remove cart_remove" data-id="{{ $value->rowId }}" title="সরান">
            <i class="fa fa-times"></i>
        </button>
    </td>
</tr>
@endforeach
