@if($image = $banner->media())
<section class="bilai-hero-promo bilai-hero-promo--{{ $placement }}" aria-label="{{ $placement === 'top' ? 'Promotion above hero' : 'Promotion below hero' }}">
    <div class="bilai-container">
        <img src="{{ $image->url() }}" alt="{{ $banner->image_alt ?: ($banner->title ?: (optional($generalsetting)->name ?: config('app.name')) . ' promotion') }}"
            width="{{ $image->width }}" height="{{ $image->height }}"
            loading="{{ $placement === 'top' ? 'eager' : 'lazy' }}" decoding="async">
    </div>
</section>
@endif
