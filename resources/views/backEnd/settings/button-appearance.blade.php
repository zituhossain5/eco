<h5 class="mt-4 mb-2">Button Appearance</h5>
<p class="text-muted small mb-3">A blank background follows Brand Colors. A blank text color selects the more readable black or white.</p>
<div class="row g-3" id="storefront-button-settings">
    @foreach(\App\Support\StorefrontColors::BUTTON_SETTINGS as $key => $label)
        @php
            [$kind, $field] = explode('_button_', $key);
            [$background, $text] = \App\Support\StorefrontColors::buttonColors($edit_data, $kind);
            $stored = old($key, $edit_data->{$key});
            $picker = \App\Support\StorefrontColors::normalize($stored) ?? ($field === 'bg' ? $background : $text);
        @endphp
        <div class="col-md-6 col-xl-3">
            <label class="form-label-pro" for="{{ $key }}">{{ $label }}</label>
            <div class="color-box-pro">
                <input type="color" id="{{ $key }}-swatch" aria-label="Choose {{ $label }}" value="{{ $picker }}" class="form-control-color border-0 bg-transparent">
                <input type="text" name="{{ $key }}" id="{{ $key }}" value="{{ is_string($stored) ? $stored : '' }}"
                       placeholder="{{ $picker }}" pattern="#[0-9A-Fa-f]{3}(?:[0-9A-Fa-f]{3})?" maxlength="7" class="form-control border-0 p-0 small text-uppercase fw-bold">
            </div>
            @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
    @endforeach
    @foreach(['primary' => 'Buy Now', 'secondary' => 'Explore Products'] as $kind => $example)
        <div class="col-md-6">
            <span class="d-inline-block rounded fw-semibold px-3 py-2" id="{{ $kind }}-button-preview">{{ $example }}</span>
            <small class="d-block mt-2" id="{{ $kind }}-button-contrast" role="status"></small>
        </div>
    @endforeach
</div>
<script>
(() => {
    const container = document.getElementById('storefront-button-settings');
    const brands = @json(\App\Support\StorefrontColors::SETTINGS);
    const expand = value => {
        if (/^#[0-9a-f]{6}$/i.test(value)) return value.toLowerCase();
        if (/^#[0-9a-f]{3}$/i.test(value)) return '#' + [...value.slice(1)].map(x => x + x).join('').toLowerCase();
        return null;
    };
    const luminance = color => color.slice(1).match(/../g).reduce((sum, channel, i) => {
        const value = parseInt(channel, 16) / 255;
        return sum + [.2126, .7152, .0722][i] * (value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4);
    }, 0);

    function update() {
        for (const [kind, brand] of [['primary', 'primary_color'], ['secondary', 'secodery_color']]) {
            const backgroundField = document.getElementById(`${kind}_button_bg`);
            const textField = document.getElementById(`${kind}_button_text`);
            const brandColor = expand(document.getElementById(`${brand}_txt`).value) || brands[brand][2];
            const background = expand(backgroundField.value) || brandColor;
            const bgLight = luminance(background);
            const text = expand(textField.value) || (bgLight <= .179 ? '#ffffff' : '#000000');
            const txtLight = luminance(text);
            const ratio = (Math.max(bgLight, txtLight) + .05) / (Math.min(bgLight, txtLight) + .05);
            const preview = document.getElementById(`${kind}-button-preview`);
            const feedback = document.getElementById(`${kind}-button-contrast`);
            document.getElementById(`${backgroundField.id}-swatch`).value = background;
            document.getElementById(`${textField.id}-swatch`).value = text;
            backgroundField.placeholder = background;
            textField.placeholder = text;
            preview.style.backgroundColor = background;
            preview.style.color = text;
            feedback.className = `d-block mt-2 ${ratio < 4.5 ? 'text-danger' : 'text-muted'}`;
            feedback.textContent = ratio < 4.5
                ? `${ratio.toFixed(2)}:1 contrast. Choose a lighter or darker text color to reach 4.5:1.`
                : `${ratio.toFixed(2)}:1 contrast`;
            textField.setCustomValidity(ratio < 4.5 ? 'Choose colors with at least 4.5:1 contrast.' : '');
        }

        const footer = document.getElementById('footer-logo-preview');
        if (footer) footer.style.backgroundColor = expand(document.getElementById('footer_color_txt').value) || brands.footer_color[2];
    }

    container.addEventListener('input', event => {
        if (event.target.type === 'color') document.getElementById(event.target.id.replace('-swatch', '')).value = event.target.value;
        update();
    });
    document.addEventListener('input', event => {
        if (/^(primary_color|secodery_color|footer_color)_(txt|cp)$/.test(event.target.id)) update();
    });
    document.addEventListener('DOMContentLoaded', update);
})();
</script>
