{{--
    <img> with a WebP source when an up-to-date .webp copy exists (php artisan images:optimize,
    or created on upload), else the plain <img> exactly as before.
    `src`  : the path the views already pass to asset().
    `size` : optional [width, height] for the width/height attributes (e.g. ImageSize::of(...)).
    `card` : keep full-size product photos on high-density screens when the WebP is smaller.
    Every other attribute (alt, class, loading, fetchpriority, ...) goes onto the <img>; null
    values are left out. The <picture> is display:contents (bilai-header-footer.css), so the
    layout is unchanged.
--}}
@props(['src', 'size' => null, 'product' => false, 'card' => false])
@php
    if ($product) {
        $fallback = asset(\App\Support\CategoryImage::PLACEHOLDER);
        $src = $src ?: \App\Support\CategoryImage::PLACEHOLDER;
        $attributes = $attributes->merge(['onerror' => 'const source=this.parentElement.tagName==="PICTURE"&&this.parentElement.querySelector("source"); if(source){source.remove();return;} this.onerror=null; this.src='.json_encode($fallback).';']);
    }
    $webp = \App\Support\WebpVariant::src($src);
    $webpMedia = null;
    if ($card && $webp) {
        $originalSize = \App\Support\ImageSize::of($src);
        $variantSize = \App\Support\ImageSize::of($webp);
        if (!$originalSize || !$variantSize || max($variantSize) < min(max($originalSize), \App\Support\WebpVariant::MAX_WIDTH)) {
            $webp = null;
        } elseif (max($variantSize) < max($originalSize)) {
            $webpMedia = '(max-resolution: 1dppx)';
        }
    }
    // srcset splits on whitespace and commas, so those must be percent-encoded (e.g. "Herro Banner.png").
    $webpUrl = $webp ? str_replace([' ', ','], ['%20', '%2C'], asset($webp)) : null;
    if ($size) {
        $attributes = $attributes->merge(['width' => $size[0], 'height' => $size[1]]);
    }
@endphp
@if($webp)
<picture class="bilai-picture"><source type="image/webp" srcset="{{ $webpUrl }}" @if($webpMedia) media="{{ $webpMedia }}" @endif><img src="{{ asset($src) }}" {{ $attributes }}></picture>
@else
<img src="{{ asset($src) }}" {{ $attributes }}>
@endif
