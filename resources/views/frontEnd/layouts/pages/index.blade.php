@extends('frontEnd.layouts.master')

@php
    $siteName = filled(optional($generalsetting)->name) ? $generalsetting->name : 'Bilai Ghor';
    $homeTitle = filled($seo->meta_title ?? null) ? trim($seo->meta_title) : $siteName . ' | Cat Food, Litter & Accessories in Bangladesh';
    $homeDescription = filled($seo->meta_description ?? null)
        ? trim($seo->meta_description)
        : 'Buy cat food, cat litter, accessories and care products online in Bangladesh from ' . $siteName . '.';
    $homeUrl = rtrim(route('home'), '/') . '/';

    // Phone as +880 international format; settings first, then the known shop number.
    $phone = preg_replace('/\D+/', '', (string) (optional($contact)->hotline ?: optional($contact)->phone ?: '01997900505'));
    $phone = str_starts_with($phone, '880') ? '+' . $phone : (str_starts_with($phone, '0') ? '+88' . $phone : '+' . $phone);
    $organizationSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        '@id' => $homeUrl . '#organization',
        'name' => $siteName,
        'url' => $homeUrl,
        'logo' => \App\Support\JsonLd::fileUrl(optional($generalsetting)->white_logo ?: optional($generalsetting)->dark_logo),
        'contactPoint' => [
            '@type' => 'ContactPoint',
            'telephone' => $phone,
            'email' => filled(optional($contact)->email) ? $contact->email : 'info@bilaighor.bd',
            'contactType' => 'customer service',
            'areaServed' => 'BD',
            'availableLanguage' => ['Bengali', 'English'],
        ],
        'hasMerchantReturnPolicy' => [
            '@type' => 'MerchantReturnPolicy',
            'merchantReturnLink' => 'https://bilaighor.bd/return-refund-policy',
        ],
        // Only real profile URLs (the WhatsApp entry in settings is a phone number).
        'sameAs' => collect($socialicons ?? [])->pluck('link')
            ->filter(fn ($link) => is_string($link) && preg_match('#^https?://#i', $link))->values()->all(),
    ];
    $websiteSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        '@id' => $homeUrl . '#website',
        'name' => $siteName,
        'url' => $homeUrl,
        'inLanguage' => 'bn',
        'publisher' => ['@id' => $homeUrl . '#organization'],
        'potentialAction' => [
            '@type' => 'SearchAction',
            'target' => ['@type' => 'EntryPoint', 'urlTemplate' => route('search') . '?keyword={search_term_string}'],
            'query-input' => 'required name=search_term_string',
        ],
    ];
@endphp
@section('title', $homeTitle)
@section('canonical', $homeUrl)

@push('css')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
@endpush

@push('css_after')
<style>
    .bilai-home .bilai-hero-section { padding-block: 0; }
    .bilai-home .bilai-hero-image { height: auto; min-height: 0; border-radius: 0; }
    .bilai-home .bilai-hero-image a { display: block; }
    .bilai-home .bilai-hero-image img {
        display: block;
        width: 100%;
        height: auto;
        max-height: none;
        aspect-ratio: auto var(--hero-image-ratio);
        object-fit: contain;
    }
    .bilai-home .bilai-hero-owl .owl-dots { display: flex; justify-content: center; }
    .bilai-home .bilai-hero-owl .owl-dot { width: 24px; height: 24px; }
    .bilai-home .bilai-hero-owl .owl-dot span {
        display: block;
        width: 8px;
        height: 8px;
        margin: auto;
        border-radius: 50%;
        background: var(--spice-control-border);
    }
    .bilai-home .bilai-hero-owl .owl-dot.active span { background: var(--spice-primary-ink); }
    @media (max-width: 768px) {
        .bilai-home .bilai-hero-owl :is(.owl-prev, .owl-next) { width: 32px; height: 32px; font-size: 16px; }
        .bilai-home :is(.floating-cart-widget, .chat-widget) { translate: 0 var(--hero-widget-offset, 0px); }
        .bilai-home .floating-cart-widget { transition-property: background-color, color, width; }
        .bilai-home .hero-widget-obscured { visibility: hidden; }
    }
</style>
@endpush

@if($sliders->isNotEmpty())
@push('script')
<script>
    (() => {
        const hero = document.querySelector('.bilai-hero-section');
        const navigation = document.querySelector('.mobile_bottom_nav');
        const widgets = document.querySelectorAll('.floating-cart-widget, .chat-widget');
        const mobile = matchMedia('(max-width: 768px)');
        let frame = 0;

        const adjust = () => {
            frame = 0;
            const area = hero.getBoundingClientRect();
            const limit = innerHeight - navigation.offsetHeight;

            widgets.forEach(widget => {
                const bounds = widget.getBoundingClientRect();
                const previousOffset = mobile.matches ? parseFloat(widget.style.getPropertyValue('--hero-widget-offset')) || 0 : 0;
                const top = bounds.top - previousOffset;
                const bottom = bounds.bottom - previousOffset;
                const overlaps = mobile.matches && bounds.width > 0 && area.top < bottom && area.bottom > top
                    && area.left < bounds.right && area.right > bounds.left;
                const offset = overlaps ? area.bottom + 8 - top : 0;
                const obscured = overlaps && bottom + offset > limit;

                widget.style.setProperty('--hero-widget-offset', `${obscured ? 0 : offset}px`);
                widget.classList.toggle('hero-widget-obscured', obscured);
            });
        };
        const schedule = () => {
            if (!frame) frame = requestAnimationFrame(adjust);
        };

        window.addEventListener('scroll', schedule, { passive: true });
        window.addEventListener('resize', schedule);
        if ('ResizeObserver' in window) {
            const observer = new ResizeObserver(schedule);
            observer.observe(hero);
            widgets.forEach(widget => observer.observe(widget));
        }
        schedule();
    })();
</script>
@endpush
@endif

@push('seo')
@if($sliders->isNotEmpty())
<link rel="preload" as="image" href="{{ $sliders->first()['image']->url() }}" fetchpriority="high">
@endif
<meta name="app-url" content="{{ $homeUrl }}" />
<meta name="robots" content="index, follow" />

<meta name="description" content="{{ $homeDescription }}" />
@if(filled($seo->meta_tags ?? null))
<meta name="keywords" content="{{ $seo->meta_tags }}" />
@endif

<!-- Open Graph data -->
<meta property="og:title" content="{{ $homeTitle }}" />
<meta property="og:type" content="website" />
<meta property="og:url" content="{{ $homeUrl }}" />
<meta property="og:site_name" content="{{ $siteName }}" />
<meta property="og:image" content="{{ asset($generalsetting->og_baner ?? 'public/logo.png') }}" />
<meta property="og:image:alt" content="{{ optional($generalsetting)->og_baner_alt ?: $homeTitle }}" />
<meta property="og:description" content="{{ $homeDescription }}" />
<script type="application/ld+json">{!! \App\Support\JsonLd::encode($organizationSchema) !!}</script>
<script type="application/ld+json">{!! \App\Support\JsonLd::encode($websiteSchema) !!}</script>
@endpush

@section('content')
{{-- Page title for screen readers and search engines (the hero slides are images); not shown. --}}
<h1 class="visually-hidden">{{ filled($seo->meta_title ?? null) ? $seo->meta_title : $siteName }}</h1>
@if($heroTopBanner)
    @include('frontEnd.layouts.partials.hero-promo-banner', ['banner' => $heroTopBanner, 'placement' => 'top'])
@endif
@if($sliders->isNotEmpty())
<section class="bilai-hero-section">
    <div @class(['main_slider owl-carousel bilai-hero-owl' => $sliders->count() > 1])>
        @foreach ($sliders as ['banner' => $banner, 'image' => $image])
            <div class="slider-item">
                <div class="bilai-hero-image">
                    @php
                        $link = $banner->destination();
                    @endphp
                    @if($link)<a href="{{ $link }}">@endif
                    <img src="{{ $image->url() }}"
                         alt="{{ $banner->image_alt ?: ($banner->title ?: 'Hero Slide') }}"
                         width="{{ $image->width }}" height="{{ $image->height }}"
                         style="--hero-image-ratio: {{ $image->width }} / {{ $image->height }}"
                         loading="{{ $loop->first ? 'eager' : 'lazy' }}"
                         @if($loop->first) fetchpriority="high" @endif
                         decoding="async">
                    @if($link)</a>@endif
                </div>
            </div>
        @endforeach
    </div>
</section>
@endif

@if($heroBottomBanner)
    @include('frontEnd.layouts.partials.hero-promo-banner', ['banner' => $heroBottomBanner, 'placement' => 'bottom'])
@endif
{{-- PROMO STRIP --}}
<section class="bilai-promo-strip">
    <div class="container">
        <div class="bilai-promo-grid">
            <div class="bilai-promo-item">
                <span class="bilai-promo-icon">
                    <img src="{{ asset('public/frontEnd/images/truck.svg') }}" alt="Free Delivery Icon" width="42" height="42">
                </span>
                <span class="bilai-promo-text">পুরান ঢাকার নির্দিষ্ট এলাকায় ফ্রী ডেলিভারি</span>
            </div>
            <div class="bilai-promo-item">
                <span class="bilai-promo-icon">
                    <img src="{{ asset('public/frontEnd/images/redeem.svg') }}" alt="Reedem Icon" width="42" height="42">                </span>
                <span class="bilai-promo-text">প্রতি অর্ডারে রিডিম পয়েন্ট জিতুন</span>
            </div>
            <div class="bilai-promo-item">
                <span class="bilai-promo-icon">
                    <img src="{{ asset('public/frontEnd/images/return.svg') }}" alt="Return" width="42" height="42">                </span>
                <span class="bilai-promo-text">সহজ রিটার্ন  (শর্ত প্রযোজ্য)</span>
            </div>
        </div>
    </div>
</section>

{{-- BOTTOM SLIDER ADS --}}
<section class="bottoads_area">
    <div class="container">
        <div class="row">
            <div class="col-sm-12">
                <div class="bottoads_inner">
                    @foreach ($sliderbottomads as $value)
                        @php
                            $image = $value->media();
                        @endphp
                        @continue($image === null)
                        <div class="ads_item">
                            <a href="{{ $value->link }}">
                                <img src="{{ $image->url() }}" alt="{{ $value->image_alt ?: ($value->title ?: (optional($generalsetting)->name ?? 'Bilai Ghor') . ' offer') }}" class="img-fluid" width="{{ $image->width }}" height="{{ $image->height }}" loading="lazy" decoding="async">
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>



{{-- CATEGORY GRID SECTION --}}
<section class="bilai-cat-section">
    <div class="container">
        <div class="bilai-cat-header">
            <h2 class="bilai-cat-title">Shop by Category</h2>
        </div>
        <div class="bilai-cat-grid-home">
            @foreach ($homeSubcategories as $value)
            @php
                $subcategoryImage = \App\Support\CategoryImage::source($value->image)
                    ?? \App\Support\CategoryImage::source($value->category?->image)
                    ?? \App\Support\CategoryImage::PLACEHOLDER;
            @endphp
            <a href="{{ route('subcategory', $value->slug) }}" class="bilai-cat-card">
                <div class="bilai-cat-img">
                    <x-picture :src="$subcategoryImage"
                         alt=""
                         width="300" height="300" decoding="async"
                         loading="lazy" />
                </div>
                <span class="bilai-cat-name">{{ $value->subcategoryName }}</span>
            </a>
            @endforeach
        </div>
    </div>
</section>

{{-- WEEKLY DEALS SECTION --}}
<section class="bilai-weekly-deals">
    <div class="container">
        <div class="bilai-deal-header">
            <div class="bilai-deal-header-left">
                <h2 class="bilai-deal-title">Weekly Deals</h2>
                <div class="bilai-deal-timer" id="simple_timer"></div>
            </div>
            <a href="{{ route('hotdeals') }}" class="bilai-deal-view-all">View All Deals</a>
        </div>

        <div class="product_slider owl-carousel">
            @foreach ($hotdeal_top as $key => $value)
            <div class="bilai-product-card">
                <div class="bilai-product-top">
                    <span class="bilai-stock-badge">Limited Stock</span>
                    <button class="bilai-wishlist-btn" type="button" data-product-id="{{ $value->id }}" aria-label="Toggle wishlist" aria-pressed="false">
                        <i class="far fa-heart"></i>
                    </button>
                </div>

                <div class="bilai-product-image">
                    <a href="{{ route('product', $value->slug) }}">
                        <x-picture product card :src="$value->image ? $value->image->image : ''"
                             alt="{{ optional($value->image)->image_alt ?: $value->name }}"
                             decoding="async"
                             loading="{{ $key === 0 ? 'eager' : 'lazy' }}" />
                    </a>
                </div>

                <div class="bilai-product-meta">
                    <h3 class="bilai-product-title">
                        <a href="{{ route('product', $value->slug) }}">{{ Str::limit($value->name, 55) }}</a>
                    </h3>

                    <div class="bilai-product-cat-rating">
                        @if($value->category)
                        <p class="bilai-product-category">{{ $value->category->name }}</p>
                        @endif
                        @php
                            $averageRating = $value->reviews->avg('ratting');
                            $filledStars   = floor($averageRating);
                            $hasHalfStar   = $averageRating - $filledStars >= 0.5;
                            $emptyStars    = 5 - $filledStars - ($hasHalfStar ? 1 : 0);
                        @endphp
                        <div class="bilai-product-rating">
                            @for ($i = 0; $i < $filledStars; $i++)
                                <i class="fas fa-star"></i>
                            @endfor
                            @if ($hasHalfStar)
                                <i class="fas fa-star-half-alt"></i>
                            @endif
                            @for ($i = 0; $i < $emptyStars; $i++)
                                <i class="far fa-star"></i>
                            @endfor
                        </div>
                    </div>

                    <div class="bilai-product-price">
                        <div class="bilai-price-row">
                            <span class="bilai-price-new">৳ {{ $value->new_price }}</span>
                            @if($value->old_price > $value->new_price)
                            <del class="bilai-price-old">৳ {{ $value->old_price }}</del>
                            @endif
                        </div>
                        @if($value->old_price > $value->new_price)
                        @php $discount = round((($value->old_price - $value->new_price) * 100) / $value->old_price); @endphp
                        <span class="bilai-discount-badge">{{ $discount }}% OFF</span>
                        @endif
                    </div>
                </div>

                <div class="bilai-product-actions">
                    @if (!$value->prosizes->isEmpty() || !$value->procolors->isEmpty())
                        <a href="{{ route('product', $value->slug) }}" class="bilai-cart-btn" aria-label="Choose options for {{ $value->name }}">
                            <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                        </a>
                        <a href="{{ route('product', $value->slug) }}" class="bilai-buy-btn">Buy Now</a>
                    @else
                        <form action="{{ route('cart.store') }}" method="POST">
                            @csrf
                            <input type="hidden" name="id" value="{{ $value->id }}" />
                            <input type="hidden" name="qty" value="1" />
                            <button type="submit" class="bilai-cart-btn cart_store" data-id="{{ $value->id }}" aria-label="Add {{ $value->name }} to cart">
                                <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                            </button>
                        </form>
                        <form action="{{ route('cart.store') }}" method="POST">
                            @csrf
                            <input type="hidden" name="id" value="{{ $value->id }}" />
                            <input type="hidden" name="qty" value="1" />
                            <input type="hidden" name="order_now" value="1">
                            <button type="submit" class="bilai-buy-btn">Buy Now</button>
                        </form>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
    </div>
</section>

{{-- BEST SELLERS SECTION --}}
@if($best_seller_top->isNotEmpty())
<section class="bilai-best-sellers">
    <div class="container">
        <div class="bilai-section-header">
             <h2 class="bilai-deal-title">Best Sellers</h2>
            <a href="{{ route('hotdeals') }}" class="bilai-section-view-all">View More</a>
        </div>

        <div class="product_slider owl-carousel">
            @foreach ($best_seller_top as $key => $value)
            <div class="bilai-product-card">
                <div class="bilai-product-top">
                    <span class="bilai-stock-badge">Best Seller</span>
                    <button class="bilai-wishlist-btn" type="button" data-product-id="{{ $value->id }}" aria-label="Toggle wishlist" aria-pressed="false">
                        <i class="far fa-heart"></i>
                    </button>
                </div>

                <div class="bilai-product-image">
                    <a href="{{ route('product', $value->slug) }}">
                        <x-picture product card :src="$value->image ? $value->image->image : ''"
                             alt="{{ optional($value->image)->image_alt ?: $value->name }}"
                             decoding="async"
                             loading="{{ $key === 0 ? 'eager' : 'lazy' }}" />
                    </a>
                </div>

                <div class="bilai-product-meta">
                    @if($value->best_seller_sold_count > 0)
                    <span class="bilai-cat-sold-pill">{{ $value->best_seller_sold_count }} Sold</span>
                    @endif
                    <h3 class="bilai-product-title">
                        <a href="{{ route('product', $value->slug) }}">{{ Str::limit($value->name, 55) }}</a>
                    </h3>

                    <div class="bilai-product-cat-rating">
                        @if($value->category)
                        <p class="bilai-product-category">{{ $value->category->name }}</p>
                        @endif
                        @php
                            $averageRating = $value->reviews->avg('ratting');
                            $filledStars   = floor($averageRating);
                            $hasHalfStar   = $averageRating - $filledStars >= 0.5;
                            $emptyStars    = 5 - $filledStars - ($hasHalfStar ? 1 : 0);
                        @endphp
                        <div class="bilai-product-rating">
                            @for ($i = 0; $i < $filledStars; $i++)
                                <i class="fas fa-star"></i>
                            @endfor
                            @if ($hasHalfStar)
                                <i class="fas fa-star-half-alt"></i>
                            @endif
                            @for ($i = 0; $i < $emptyStars; $i++)
                                <i class="far fa-star"></i>
                            @endfor
                        </div>
                    </div>

                    <div class="bilai-product-price">
                        <div class="bilai-price-row">
                            <span class="bilai-price-new">৳ {{ $value->new_price }}</span>
                            @if($value->old_price > $value->new_price)
                            <del class="bilai-price-old">৳ {{ $value->old_price }}</del>
                            @endif
                        </div>
                        @if($value->old_price > $value->new_price)
                        @php $discount = round((($value->old_price - $value->new_price) * 100) / $value->old_price); @endphp
                        <span class="bilai-discount-badge">{{ $discount }}% OFF</span>
                        @endif
                    </div>
                </div>

                <div class="bilai-product-actions">
                    @if (!$value->prosizes->isEmpty() || !$value->procolors->isEmpty())
                        <a href="{{ route('product', $value->slug) }}" class="bilai-cart-btn" aria-label="Choose options for {{ $value->name }}">
                            <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                        </a>
                        <a href="{{ route('product', $value->slug) }}" class="bilai-buy-btn">Buy Now</a>
                    @else
                        <form action="{{ route('cart.store') }}" method="POST">
                            @csrf
                            <input type="hidden" name="id" value="{{ $value->id }}" />
                            <input type="hidden" name="qty" value="1" />
                            <button type="submit" class="bilai-cart-btn cart_store" data-id="{{ $value->id }}" aria-label="Add {{ $value->name }} to cart">
                                <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                            </button>
                        </form>
                        <form action="{{ route('cart.store') }}" method="POST">
                            @csrf
                            <input type="hidden" name="id" value="{{ $value->id }}" />
                            <input type="hidden" name="qty" value="1" />
                            <input type="hidden" name="order_now" value="1">
                            <button type="submit" class="bilai-buy-btn">Buy Now</button>
                        </form>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- HOMEPAGE ADS --}}
<section class="bilai-home-banner">
    <div class="bilai-home-banner__inner">
        <div class="bilai-home-banner__items">
            @foreach($homepageads as $homeads)
            @php
                $image = $homeads->media();
            @endphp
            @continue($image === null)
            <div class="bilai-home-banner__item">
                <a href="{{ $homeads->link }}?sold=show">
                    <img src="{{ $image->url() }}" alt="{{ $homeads->image_alt ?: ($homeads->title ?: (optional($generalsetting)->name ?? 'Bilai Ghor') . ' offer') }}" class="img-fluid w-100" width="{{ $image->width }}" height="{{ $image->height }}" loading="lazy" decoding="async">
                </a>
            </div>
            @endforeach
        </div>
    </div>
</section>

{{-- NEW ARRIVALS SECTION --}}
@if(isset($new_arrival_products) && $new_arrival_products->isNotEmpty())
<section class="bilai-new-arrivals-section">
    <div class="container">
        <div class="bilai-na-header">
            <h2 class="bilai-na-title">New Arrivals</h2>
            <a href="{{ route('shop') }}" class="bilai-na-more-btn">View More</a>
        </div>
        <div class="bilai-na-grid">
            @foreach($new_arrival_products as $value)
            @php
                $reviewCount = $value->reviews->count();
                $avgRating   = $reviewCount > 0 ? $value->reviews->avg('rating') : 0;
                $fullStars   = floor($avgRating);
                $halfStar    = ($avgRating - $fullStars) >= 0.5;
                $emptyStars  = 5 - $fullStars - ($halfStar ? 1 : 0);
                $discount    = ($value->old_price > 0 && $value->new_price > 0 && $value->old_price > $value->new_price)
                                ? round((($value->old_price - $value->new_price) / $value->old_price) * 100)
                                : 0;
                $hasVariants = $value->prosizes->isNotEmpty() || $value->procolors->isNotEmpty();
            @endphp
            <div class="bilai-na-card">
                {{-- NEW badge — replace src with your SVG/PNG when ready --}}
                <img src="{{ asset('public/frontEnd/images/NewIcon.svg') }}" class="bilai-na-badge" alt="New" width="64" height="64">

                {{-- Product image and wishlist overlay --}}
                <div class="bilai-na-left">
                    <button class="bilai-na-wishlist" type="button" data-product-id="{{ $value->id }}" aria-label="Toggle wishlist" aria-pressed="false">
                        <i class="far fa-heart"></i>
                    </button>
                    <a href="{{ route('product', $value->slug) }}" class="bilai-na-img-wrap">
                        <x-picture product card :src="$value->image?->image" alt="{{ optional($value->image)->image_alt ?: $value->name }}" decoding="async" loading="lazy" />
                    </a>
                </div>

                {{-- Product information --}}
                <div class="bilai-na-info">
                    @if($value->sold && $value->sold > 0)
                    <span class="bilai-na-sold">{{ $value->sold }} Sold</span>
                    @endif

                    {{-- Product name --}}
                    <h3 class="bilai-na-name">
                        <a href="{{ route('product', $value->slug) }}">{{ Str::limit($value->name, 55) }}</a>
                    </h3>

                    {{-- Category left | Stars right --}}
                    <div class="bilai-na-cat-rating">
                        @if($value->category)
                        <p class="bilai-na-category">{{ $value->category->name }}</p>
                        @else
                        <p class="bilai-na-category"></p>
                        @endif
                        <div class="bilai-na-stars">
                            @for($i = 0; $i < $fullStars; $i++)<i class="fas fa-star"></i>@endfor
                            @if($halfStar)<i class="fas fa-star-half-alt"></i>@endif
                            @for($i = 0; $i < $emptyStars; $i++)<i class="far fa-star"></i>@endfor
                        </div>
                    </div>

                    {{-- Price left | Discount badge right --}}
                    <div class="bilai-na-price-row">
                        <div class="bilai-na-price-left">
                            <span class="bilai-na-price">৳ {{ $value->new_price }}</span>
                            @if($value->old_price > 0)
                            <del class="bilai-na-old-price">৳ {{ $value->old_price }}</del>
                            @endif
                        </div>
                        @if($discount > 0)
                        <span class="bilai-na-discount">{{ $discount }}% OFF</span>
                        @endif
                    </div>

                    {{-- Actions: cart + buy now --}}
                    <div class="bilai-na-actions">
                        @if($hasVariants)
                        <a href="{{ route('product', $value->slug) }}" class="bilai-na-cart-btn" title="Add to Cart">
                            <i class="fas fa-shopping-cart"></i>
                        </a>
                        <a href="{{ route('product', $value->slug) }}" class="bilai-na-buy-btn">Buy Now</a>
                        @else
                        <form action="{{ route('cart.store') }}" method="POST" class="bilai-na-cart-form">
                            @csrf
                            <input type="hidden" name="id" value="{{ $value->id }}">
                            <input type="hidden" name="name" value="{{ $value->name }}">
                            <input type="hidden" name="price" value="{{ $value->new_price }}">
                            <input type="hidden" name="quantity" value="1">
                            <button type="submit" class="bilai-na-cart-btn" title="Add to Cart">
                                <i class="fas fa-shopping-cart"></i>
                            </button>
                        </form>
                        <a href="{{ route('product', $value->slug) }}" class="bilai-na-buy-btn">Buy Now</a>
                        @endif
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- HOW IS YOUR CAT DOING SECTION --}}
<!-- <section class="bilai-cat-situation-section">
    <div class="container">
        <div class="bilai-cat-situation-header">
            <h2 class="bilai-deal-title">How is Your Cat Doing?</h2>
            <p class="bilai-cat-situation-subtitle">Tell us your cat's situation, we will find you the right product.</p>
        </div>
        <div class="bilai-cat-situation-grid">
            <a href="{{ route('kitten.packs') }}" class="bilai-situation-card">
                <div class="bilai-situation-icon">
                    <img src="{{ asset('public/frontEnd/images/catDoingIcon1.svg') }}" alt="New Kitten" width="56" height="56" loading="lazy">
                </div>
                <div class="bilai-situation-body">
                    <h3 class="bilai-situation-title">I Just Got New Kitten</h3>
                    <p class="bilai-situation-desc">Bringing home a new kitten? You'll get a starter kit, food, and litter box — all in one package.</p>
                    <span class="bilai-situation-btn">View Starter Kit &rarr;</span>
                </div>
            </a>
            <a href="#" class="bilai-situation-card">
                <div class="bilai-situation-icon">
                    <img src="{{ asset('public/frontEnd/images/catDoingIcon2.svg') }}" alt="Cat Not Eating" width="56" height="56" loading="lazy">
                </div>
                <div class="bilai-situation-body">
                    <h3 class="bilai-situation-title">My Cat is Not Eating</h3>
                    <p class="bilai-situation-desc">Is your cat not eating? Check out wet food and appetite-boosting treats.</p>
                    <span class="bilai-situation-btn">Find the Solution &rarr;</span>
                </div>
            </a> -->
            <!-- <a href="#" class="bilai-situation-card">
                <div class="bilai-situation-icon">
                    <img src="{{ asset('public/frontEnd/images/catDoingIcon3.svg') }}" alt="Bored Cat" width="56" height="56" loading="lazy">
                </div>
                <div class="bilai-situation-body">
                    <h3 class="bilai-situation-title">My Bilai is Getting Bored</h3>
                    <p class="bilai-situation-desc">Does you bilai stay alone and do nothing? Check out interactive toys and enrichment packs.</p>
                    <span class="bilai-situation-btn">See Toys &rarr;</span>
                </div>
            </a>
            <a href="#" class="bilai-situation-card">
                <div class="bilai-situation-icon">
                    <img src="{{ asset('public/frontEnd/images/catDoingIcon4.svg') }}" alt="Grooming" width="56" height="56" loading="lazy">
                </div>
                <div class="bilai-situation-body">
                    <h3 class="bilai-situation-title">I Want to Keep the House Clean</h3>
                    <p class="bilai-situation-desc">Grooming brushes, shampoo, everything you need to keep your bilai clean.</p>
                    <span class="bilai-situation-btn">See Grooming Kits &rarr;</span>
                </div>
            </a> -->
        </div>
    </div>
</section>

{{-- CATEGORY WISE HOME PRODUCTS --}}
@if($homeproducts && $homeproducts->count() > 0)
    @foreach ($homeproducts as $homecat)
        <section class="homeproduct bilai-category-products">
            <div class="container">
                <div class="bilai-section-header">
                    <h2 class="bilai-deal-title">{{ $homecat->name }}</h2>
                    <a href="{{ route('category', $homecat->slug) }}" class="bilai-section-view-all">View More</a>
                </div>
                <div class="product_slider owl-carousel">
                    @foreach ($homecat->products as $key => $value)
                    @php
                        $averageRating = $value->reviews->avg('ratting');
                        $filledStars   = floor($averageRating);
                        $hasHalfStar   = $averageRating - $filledStars >= 0.5;
                        $emptyStars    = 5 - $filledStars - ($hasHalfStar ? 1 : 0);
                        $catDiscount   = ($value->old_price && $value->old_price > $value->new_price)
                                         ? round((($value->old_price - $value->new_price) * 100) / $value->old_price)
                                         : 0;
                    @endphp
                    <div class="bilai-product-card">
                        <div class="bilai-product-top">
                            @if($catDiscount > 0)
                            <span class="bilai-stock-badge">{{ $catDiscount }}% OFF</span>
                            @else
                            <span></span>
                            @endif
                            <button class="bilai-wishlist-btn" type="button" data-product-id="{{ $value->id }}" aria-label="Toggle wishlist" aria-pressed="false">
                                <i class="far fa-heart"></i>
                            </button>
                        </div>

                        <div class="bilai-product-image">
                            <a href="{{ route('product', $value->slug) }}">
                                <x-picture product card :src="$value->image ? $value->image->image : ''"
                                     alt="{{ optional($value->image)->image_alt ?: $value->name }}"
                                     decoding="async"
                                     loading="{{ $key === 0 ? 'eager' : 'lazy' }}" />
                            </a>
                        </div>

                        <div class="bilai-product-meta">
                            <h3 class="bilai-product-title">
                                <a href="{{ route('product', $value->slug) }}">{{ Str::limit($value->name, 55) }}</a>
                            </h3>
                            <div class="bilai-product-cat-rating">
                                @if($value->category)
                                <p class="bilai-product-category">{{ $value->category->name }}</p>
                                @endif
                                <div class="bilai-product-rating">
                                    @for ($i = 0; $i < $filledStars; $i++)<i class="fas fa-star"></i>@endfor
                                    @if ($hasHalfStar)<i class="fas fa-star-half-alt"></i>@endif
                                    @for ($i = 0; $i < $emptyStars; $i++)<i class="far fa-star"></i>@endfor
                                </div>
                            </div>
                            <div class="bilai-product-price">
                                <div class="bilai-price-row">
                                    <span class="bilai-price-new">&#2547; {{ $value->new_price }}</span>
                                    @if($value->old_price > $value->new_price)
                                    <del class="bilai-price-old">&#2547; {{ $value->old_price }}</del>
                                    @endif
                                </div>
                                @if($catDiscount > 0)
                                <span class="bilai-discount-badge">{{ $catDiscount }}% OFF</span>
                                @endif
                            </div>
                        </div>

                        <div class="bilai-product-actions">
                            @if (!$value->prosizes->isEmpty() || !$value->procolors->isEmpty())
                                <a href="{{ route('product', $value->slug) }}" class="bilai-cart-btn" aria-label="Choose options for {{ $value->name }}">
                                    <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                                </a>
                                <a href="{{ route('product', $value->slug) }}" class="bilai-buy-btn">Buy Now</a>
                            @else
                                <form action="{{ route('cart.store') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $value->id }}" />
                                    <input type="hidden" name="qty" value="1" />
                                    <button type="submit" class="bilai-cart-btn cart_store" data-id="{{ $value->id }}" aria-label="Add {{ $value->name }} to cart">
                                        <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                                    </button>
                                </form>
                                <form action="{{ route('cart.store') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $value->id }}" />
                                    <input type="hidden" name="qty" value="1" />
                                    <input type="hidden" name="order_now" value="1">
                                    <button type="submit" class="bilai-buy-btn">Buy Now</button>
                                </form>
                            @endif
                        </div>
                    </div><!-- end .bilai-product-card -->
                    @endforeach
                </div>{{-- product_slider --}}
            </div>{{-- container --}}
        </section>
    @endforeach
@endif

{{-- WHY CHOOSE BILAI GHOR SECTION --}}
<section class="bilai-why-section">
    <div class="container">
        <div class="bilai-why-card" style="background-image: url('{{ asset('public/frontEnd/images/sliderContent.png') }}');">
            <div class="bilai-why-header">
                <h2 class="bilai-why-main-title">Why Choose <span class="bilai-why-highlight">Eco Earth BD ?</span></h2>
                <p class="bilai-why-subtitle">we believe that good food starts with pure, natural, and authentic spices. We are committed to bringing quality spices and trusted food products to every home in Bangladesh. Your health, satisfaction, and trust are our priorities.</p>
            </div>
            <div class="bilai-why-grid">
                <div class="bilai-why-item">
                    <div class="bilai-why-icon">
                        <img src="{{ asset('public/frontEnd/images/whyBilaighorIcon1.svg') }}" alt="Only for Cats" width="36" height="36" loading="lazy">
                    </div>
                    <div class="bilai-why-body">
                        <h3 class="bilai-why-item-title">Pure & Natural Products</h3>
                        <p class="bilai-why-item-desc">We focus on providing pure, natural, and carefully selected spices. No unnecessary additives — just authentic ingredients to bring out the true taste and aroma of your cooking.</p>
                    </div>
                </div>
                <div class="bilai-why-item">
                    <div class="bilai-why-icon">
                        <img src="{{ asset('public/frontEnd/images/whyBilaighorIcon2.svg') }}" alt="Trusted and genuine product" width="36" height="36" loading="lazy">
                    </div>
                    <div class="bilai-why-body">
                        <h3 class="bilai-why-item-title">Trusted and genuine product</h3>
                        <p class="bilai-why-item-desc">Every product is sourced directly from an authorized distributor. There is no risk of counterfeit or expired products.</p>
                    </div>
                </div>
                <div class="bilai-why-item">
                    <div class="bilai-why-icon">
                        <img src="{{ asset('public/frontEnd/images/whyBilaighorIcon3.svg') }}" alt="Help in Bengali" width="36" height="36" loading="lazy">
                    </div>
                    <div class="bilai-why-body">
                        <h3 class="bilai-why-item-title">Help in Bengali</h3>
                        <p class="bilai-why-item-desc">Our customer support team speaks completely in Bengali. No English or complications — solve your problems in simple Bengali.</p>
                    </div>
                </div>
                <div class="bilai-why-item">
                    <div class="bilai-why-icon">
                        <img src="{{ asset('public/frontEnd/images/whyBilaighorIcon4.svg') }}" alt="Safe and fast delivery" width="36" height="36" loading="lazy">
                    </div>
                    <div class="bilai-why-body">
                        <h3 class="bilai-why-item-title">Safe and fast delivery</h3>
                        <p class="bilai-why-item-desc">Products are carefully packaging. Delivery within 2–3 days in Dhaka, 3–5 days throughout Bangladesh.</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="bilai-why-photos">
            <x-picture src="public/frontEnd/images/bottomBanner1.jpeg" alt="" width="700" height="463" decoding="async" loading="lazy" />
            <x-picture src="public/frontEnd/images/bottomBanner2.jpeg" alt="" width="700" height="463" decoding="async" loading="lazy" />
        </div>
        <!-- <div class="bilai-why-cta">
            <a href="#" class="bilai-why-btn">Visit Our Bilai Para &rarr;</a>
        </div> -->
    </div>
</section>

{{-- HOMEPAGE ADS 2 --}}
<section class="bilai-home-banner">
    <div class="bilai-home-banner__inner">
        <div class="bilai-home-banner__items">
            @foreach($homepageads2 as $homeads2)
            @php
                $image = $homeads2->media();
            @endphp
            @continue($image === null)
            <div class="bilai-home-banner__item">
                <a href="{{ $homeads2->link }}?sold=show">
                    <img src="{{ $image->url() }}" alt="Homepage Ads 2" class="img-fluid w-100" width="{{ $image->width }}" height="{{ $image->height }}" loading="lazy" decoding="async">
                </a>
            </div>
            @endforeach
        </div>
    </div>
</section>





{{-- BRAND SECTION --}}
<!-- @if(isset($brands) && $brands->count() > 0)
<section class="homeproduct brand-section">
    <div class="container">
        <div class="row">
            <div class="col-sm-12">
                <div class="sec_title">
                    <h3 class="section-title-header">
                        <span class="section-title-name">Brands</span>
                    </h3>
                </div>
            </div>

            <div class="col-sm-12">
                <div class="row brand-grid">

                    @foreach($brands as $brand)
                        <div class="col-lg-2 col-md-3 col-sm-4 col-6 mb-4">
                            <a href="{{ route('brand.products', $brand->slug) }}"
                               class="brand-item text-center">

                                <div class="brand-img">
                                    <x-picture :src="$brand->image"
                                         alt="{{ $brand->image_alt ?: $brand->name }}"
                                         class="img-fluid"
                                         :size="\App\Support\ImageSize::of($brand->image)" decoding="async"
                                         loading="lazy" />
                                </div>

                                <div class="brand-name">
                                    {{ $brand->name }}
                                </div>

                            </a>
                        </div>
                    @endforeach

                </div>
            </div>
        </div>
    </div>
</section>
@endif -->




@if(isset($blogs) && $blogs->count() > 0)
<section class="bilai-blog-section">
    <div class="container">
        <div class="bilai-blog-header">
            <h2 class="bilai-testimonial-title">What You Should Know As<br>A Masala Lover</h2>
            <a href="{{ route('blogs') }}" class="bilai-blog-more-btn">Read More Blogs</a>
        </div>
        <div class="bilai-blog-grid">
            @foreach($blogs->take(3) as $blog)
                <x-blog-card :blog="$blog" />
            @endforeach
        </div>
    </div>
</section>
@endif



{{-- TESTIMONIALS SECTION --}}
@if(isset($testimonials) && $testimonials->count() > 0)
<section class="bilai-testimonial-section">
    <div class="bilai-testimonial-bg" style="background-image: url('{{ asset('public/frontEnd/images/testiBg.png') }}');">
        <div class="container">
            <div class="bilai-testimonial-header">
                <h2 class="bilai-testimonial-title">What Happy Customer Says <br> About Us</h2>
            </div>
            @php
                // Fewer images than a full row: don't loop, centre them instead.
                $testimonialSlidesPerView = 3;
                $testimonialLoop = $testimonials->count() > $testimonialSlidesPerView;
            @endphp
            <div class="bilai-testimonial-slider owl-carousel owl-theme"
                 data-loop="{{ $testimonialLoop ? 'true' : 'false' }}"
                 data-count="{{ $testimonials->count() }}">
                @foreach($testimonials as $t)
                <div class="bilai-testimonial-slide">
                    <button type="button" class="bilai-testimonial-image-btn"
                            data-bs-toggle="modal"
                            data-bs-target="#bilaiTestimonialModal"
                            data-image="{{ asset('public/'.$t->image) }}"
                            aria-label="View customer review {{ $loop->iteration }} full size">
                        <x-picture :src="'public/'.$t->image"
                             alt="{{ $t->image_alt ?: 'Customer review of Bilai Ghor ' . $loop->iteration }}"
                             :size="\App\Support\ImageSize::of('public/'.$t->image) ?? [360, 340]" decoding="async"
                             loading="lazy" />
                    </button>
                </div>
                @endforeach
            </div>

        </div>
    </div>

    {{-- CTA Banner — hidden for now, remove the surrounding comment to bring it back.
        <div class="container">
            <div class="bilai-testimonial-cta">
                    <div class="bilai-testimonial-cta-left">
                        <h3 class="bilai-testimonial-cta-title">আপনার বিলাইর ছবি শেয়ার করুন</h3>
                        <p class="bilai-testimonial-cta-desc">যে কোন প্রজাতি বিলাই নিয়ে তোলা আপনার ছবি আমাদের ওয়েবসাইটে আপনার বিলাইর ছবি বিখ্যাত করার সুযোগ। (গর্ব প্রচার)</p>
                    </div>
                    <a href="#" class="bilai-testimonial-cta-btn">বিলাইগর প্যারেন্ট &rarr;</a>

            </div>
        </div>
    --}}
</section>

{{-- Lightbox for full-size review screenshots --}}
<div class="modal fade bilai-testimonial-modal" id="bilaiTestimonialModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <button type="button" class="btn-close bilai-testimonial-modal-close" data-bs-dismiss="modal" aria-label="Close"></button>
            <div class="modal-body">
                <img src="" alt="Customer review, full size" id="bilaiTestimonialModalImage">
            </div>
        </div>
    </div>
</div>
@endif









<style>
/* ===== CLEAR BRAND LOGO SECTION ===== */
.brand-section {
    background: var(--spice-surface);
}

/* brand card */
.brand-section .brand-item {
    display: block;
    background: var(--spice-surface);
    border-radius: 10px;
    padding: 20px 15px;
    text-decoration: none;
    border: 1px solid #eaeaea;
    transition: all 0.3s ease;
}

.brand-section .brand-item:hover {
    box-shadow: 0 10px 25px rgba(0,0,0,0.08);
    transform: translateY(-4px);
}

/* logo container */
.brand-section .brand-img {
    height: 95px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--spice-surface); /* white bg for clarity */
}

/* LOGO IMAGE – FULL CLEAR */
.brand-section .brand-img img {
    max-height: 80px;
    max-width: 100%;
    object-fit: contain;

    /* IMPORTANT FOR CLEAR LOGO */
    filter: none !important;
    opacity: 1 !important;
    image-rendering: -webkit-optimize-contrast;
    image-rendering: crisp-edges;
}

/* brand name */
.brand-section .brand-name {
    margin-top: 10px;
    font-size: 14px;
    font-weight: 600;
    color: #000;
    text-align: center;
}

/* mobile */
@media (max-width: 576px) {
    .brand-section .brand-img {
        height: 75px;
    }
    .brand-section .brand-img img {
        max-height: 55px;
    }
}

</style>


















<style>
.blog-home-card {
    background: var(--spice-surface);
    border-radius: 10px;
    overflow: hidden;
    border: 1px solid #eee;
    height: 100%;
    transition: all .3s ease;
}

.blog-home-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 12px 25px rgba(0,0,0,0.08);
}

.blog-home-img img {
    width: 100%;
    height: 220px;
    object-fit: cover;
}

.blog-home-content {
    padding: 16px;
}

.blog-home-meta {
    font-size: 13px;
    color: #777;
    margin-bottom: 6px;
}

.blog-home-title a {
    font-size: 17px;
    font-weight: 600;
    color: #222;
    text-decoration: none;
}

.blog-home-title a:hover {
    color: #0d6efd;
}

.read-more-link {
    display: inline-block;
    margin-top: 8px;
    font-size: 14px;
    font-weight: 600;
    color: #0d6efd;
    text-decoration: none;
}

.read-more-link:hover {
    text-decoration: underline;
}

/* ===== VENDOR SHOPS SECTION ===== */
.vendor-shops-section {
    background: var(--spice-surface);
}

.vendor-shop-item {
    display: block;
    position: relative;
    background: var(--spice-surface);
    border-radius: 10px;
    overflow: hidden;
    text-decoration: none;
    border: 1px solid #eaeaea;
    transition: all 0.3s ease;
    height: 100%;
}

.vendor-shop-item:hover {
    box-shadow: 0 10px 25px rgba(0,0,0,0.08);
    transform: translateY(-4px);
    text-decoration: none;
}

/* Background Banner */
.shop-banner-bg {
    position: relative;
    width: 100%;
    height: 100px;
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
}

/* Shop Content Wrapper */
.shop-content-wrapper {
    position: relative;
    padding: 15px;
    text-align: center;
    padding-top: 50px;
}

/* Logo Container */
.shop-logo-container {
    position: relative;
    margin-top: -50px;
    margin-bottom: 12px;
    display: flex;
    justify-content: center;
}

.shop-logo-circle {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: var(--spice-surface);
    border: 4px solid #ffffff;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    position: relative;
}

.shop-logo-circle img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.shop-logo-initial {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
    font-weight: bold;
    color: #fff;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}

/* Verified Badge */
.shop-verified-badge {
    position: absolute;
    bottom: 0;
    right: 0;
    width: 24px;
    height: 24px;
    background: #0d6efd;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 3px solid #ffffff;
    box-shadow: 0 2px 6px rgba(0,0,0,0.15);
}

.shop-verified-badge i {
    color: #ffffff;
    font-size: 12px;
}

/* Shop Details */
.shop-details {
    margin-bottom: 12px;
}

.shop-title {
    font-size: 15px;
    font-weight: 600;
    color: #222;
    margin: 0 0 4px 0;
    line-height: 1.3;
}

.shop-type {
    font-size: 11px;
    color: #666;
    margin: 0 0 8px 0;
}

.shop-rating-stars {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 2px;
    margin-bottom: 0;
}

.shop-rating-stars i {
    font-size: 11px;
    color: #ffc107;
}

.shop-rating-stars .far.fa-star {
    color: #ddd;
}

.shop-review-text {
    font-size: 10px;
    color: #777;
    margin-left: 4px;
}

/* Visit Store Button */
.shop-visit-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    padding: 8px 12px;
    background: #f0f0f0;
    border-radius: 20px;
    color: #333;
    font-size: 12px;
    font-weight: 600;
    transition: all 0.3s ease;
    margin-top: 8px;
}

.vendor-shop-item:hover .shop-visit-btn {
    background: #0d6efd;
    color: #ffffff;
}

.visit-btn-icon {
    width: 24px;
    height: 24px;
    background: var(--spice-surface);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s ease;
}

.visit-btn-icon i {
    font-size: 10px;
    color: #333;
    transition: all 0.3s ease;
}

.vendor-shop-item:hover .visit-btn-icon {
    background: rgba(255,255,255,0.2);
}

.vendor-shop-item:hover .visit-btn-icon i {
    color: #ffffff;
}

/* Responsive */
@media (max-width: 768px) {
    .shop-banner-bg {
        height: 80px;
    }
    
    .shop-logo-circle {
        width: 70px;
        height: 70px;
    }
    
    .shop-content-wrapper {
        padding-top: 40px;
    }
    
    .shop-title {
        font-size: 14px;
    }
    
    .shop-type {
        font-size: 10px;
    }
}

@media (max-width: 576px) {
    .shop-banner-bg {
        height: 70px;
    }
    
    .shop-logo-circle {
        width: 60px;
        height: 60px;
    }
    
    .shop-content-wrapper {
        padding: 12px;
        padding-top: 35px;
    }
    
    .shop-logo-initial {
        font-size: 28px;
    }
}
</style>








@endsection


@push('script')
<script src="{{ asset_v('public/frontEnd/js/jquery.syotimer.min.js') }}"></script>
<script>
    $("#simple_timer").syotimer({
        date: new Date(2015, 0, 1),
        layout: "dhms",
        doubleNumbers: true,
        effectType: "opacity",
        periodUnit: "d",
        periodic: true,
        periodInterval: 7,
    });
</script>
@endpush
