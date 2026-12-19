<script>
window.BgOrderTotals = (function () {
    function money(amount) {
        return (amount < 0 ? '−' : '') + '৳' + Math.abs(amount).toFixed(2);
    }

    function line(price, quantity, discount) {
        var subtotal = price * quantity;
        var applied = Math.max(0, Math.min(discount, subtotal));
        return { subtotal: subtotal, discount: applied, total: subtotal - applied };
    }

    function deliveryCharge(followAreaRate, onChange, followAfterReset = false) {
        var input = document.getElementById('delivery_charge');
        var hint = document.getElementById('delivery_charge_hint');
        var label = document.getElementById('delivery_charge_suggested');
        var rate = null;

        input.addEventListener('input', function () {
            followAreaRate = false;
            onChange();
        });
        document.getElementById('delivery_charge_reset').addEventListener('click', function () {
            if (rate === null) return;
            input.value = rate;
            followAreaRate = followAfterReset;
            onChange();
        });

        return {
            selectArea: function (option) {
                rate = option && option.value && option.dataset.charge !== undefined
                    ? Math.round(Number(option.dataset.charge) || 0) : null;
                hint.hidden = rate === null;
                label.textContent = rate === null ? '' : money(rate);
                if (followAreaRate && rate !== null) input.value = rate;
                onChange();
            },
            value: function () { return Number(input.value) || 0; }
        };
    }

    function render(subtotal, itemDiscount, orderDiscount, delivery, paid, rewardDiscount = 0, roundTotal = false) {
        var total = Math.max(0, subtotal - itemDiscount - orderDiscount - rewardDiscount + delivery);
        if (roundTotal) total = Math.round(total);
        var amounts = {
            subtotal: subtotal,
            'item-discount': -itemDiscount,
            'order-discount': -orderDiscount,
            'reward-discount': -rewardDiscount,
            delivery: delivery,
            total: total,
            paid: paid,
            due: Math.max(0, total - paid)
        };
        Object.keys(amounts).forEach(function (key) {
            var output = document.getElementById('sum-' + key);
            if (output) output.textContent = money(amounts[key]);
        });
        return total;
    }

    return { money: money, line: line, deliveryCharge: deliveryCharge, render: render };
}());
</script>
