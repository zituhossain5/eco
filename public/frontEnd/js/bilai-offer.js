/* Each campaign card runs its own carousel. Single-image cards have no controls. */
$(function () {
    var forms = $('.bilai-offer-actions form');

    function resetButton(button) {
        button.prop('disabled', false).text(button.data('original-label'));
    }

    function submitOffer(form, token) {
        return fetch(form.action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token || ''
            },
            body: new FormData(form)
        });
    }

    forms.on('submit', async function (event) {
        event.preventDefault();
        var form = this;
        var button = $(form).find('button[type="submit"]');
        if (button.prop('disabled')) return;

        var feedback = $(form).closest('.bilai-offer-actions').next('.bilai-offer-feedback');
        button.data('original-label', button.text());
        button.prop('disabled', true).text(form.querySelector('[name="order_now"]') ? 'Please wait...' : 'Adding...');
        feedback.text('').removeClass('is-error is-success');

        try {
            var token = form.querySelector('[name="_token"]')?.value
                || document.querySelector('meta[name="csrf-token"]')?.content;
            var response = await submitOffer(form, token);
            if (response.status === 419) {
                // The page may have outlived its session. A fresh same-origin GET
                // sets the current session cookie and supplies a matching token.
                var refreshedPage = await fetch(window.location.pathname + window.location.search, {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { 'Accept': 'text/html' }
                });
                if (refreshedPage.ok) {
                    var html = new DOMParser().parseFromString(await refreshedPage.text(), 'text/html');
                    var freshToken = html.querySelector('meta[name="csrf-token"]')?.content;
                    if (freshToken) {
                        document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', freshToken);
                        forms.find('input[name="_token"]').val(freshToken);
                        response = await submitOffer(form, freshToken);
                    }
                }
            }
            var result = await response.json().catch(function () { return null; });
            if (!response.ok || !result?.success) {
                throw new Error(response.status === 419
                    ? 'Your session expired. Refresh this page and try again.'
                    : (result?.message || 'Could not add this offer to cart. Please try again.'));
            }
            if (result.redirect) {
                window.location.assign(result.redirect);
                return;
            }
            $('.mobilecart-qty').text(result.cart_count);
            $('#cart-qty').text(result.cart_count);
            if (typeof sidebarCartRefresh === 'function') sidebarCartRefresh();
            feedback.text(result.message || 'Offer added to cart.').addClass('is-success');
        } catch (error) {
            feedback.text(error.message || 'Could not add this offer to cart. Please try again.').addClass('is-error');
        } finally {
            resetButton(button);
        }
    });

    window.addEventListener('pageshow', function () {
        forms.find('button[type="submit"]').each(function () {
            var button = $(this);
            if (button.data('original-label')) resetButton(button);
        });
    });

    if (!$.fn.owlCarousel || typeof bilaiOwlWhenNear !== 'function') return;

    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    bilaiOwlWhenNear($('.bilai-offer-slider.owl-carousel'), {
        items: 1,
        loop: true,
        margin: 0,
        nav: false,
        dots: true,
        mouseDrag: true,
        touchDrag: true,
        autoplay: !reducedMotion,
        autoplayTimeout: 3000,
        autoplayHoverPause: true,
        smartSpeed: reducedMotion ? 0 : 450
    });
});
