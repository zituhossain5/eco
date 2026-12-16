<style>
    .spice-storefront {
        @foreach (\App\Support\StorefrontColors::tokens($generalsetting ?? null) as $token => $color)
            --spice-{{ $token }}: {{ $color }};
        @endforeach
    }
</style>
