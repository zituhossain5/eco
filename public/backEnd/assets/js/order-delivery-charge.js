(function (window) {
    'use strict';

    // The selected area's rate is a suggestion. A saved or typed charge stays put
    // until the admin explicitly chooses to follow the area rate.
    window.BgOrderDeliveryCharge = function (options) {
        var input = options.input;
        var suggested = null;
        var manual = !!options.manual;

        function hint() {
            if (suggested !== null) {
                options.suggested.textContent = '৳' + suggested.toFixed(2);
            }
            options.hint.hidden = suggested === null
                || Math.abs((parseFloat(input.value) || 0) - suggested) <= 0.001;
        }

        input.addEventListener('input', function () {
            manual = true;
            hint();
            options.onChange();
        });

        options.reset.addEventListener('click', function (event) {
            event.preventDefault();
            if (suggested === null) return;
            input.value = suggested;
            manual = false;
            hint();
            options.onChange();
        });

        return {
            setSuggested: function (rate) {
                suggested = rate === null || rate === undefined || rate === '' ? null : Number(rate);
                if (suggested !== null && !Number.isFinite(suggested)) suggested = null;
                if (suggested !== null && !manual) input.value = suggested;
                hint();
                options.onChange();
            },
            refreshHint: hint
        };
    };
}(window));
