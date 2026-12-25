@php
    // Browser printing flows naturally so a receipt that fits stays on one sheet.
    $pages = ($pdf ?? false) ? $receipt['pages'] : [$receipt['lines']];
    $pageCount = count($pages);
    $money = fn ($amount) => number_format(abs($amount), !$manual && round(abs($amount), 2) != round(abs($amount)) ? 2 : 0);
@endphp
@foreach($pages as $pageRows)
<article class="mi-doc{{ $manual ? '' : ' mi-website' }}{{ $receipt['dense'] ? ' mi-dense' : '' }}{{ $loop->first ? '' : ' mi-doc-break' }}">
    @if($loop->first)
        <table class="mi-top" role="presentation">
            <tr>
                <td class="mi-logo">
                    @if($logoUrl)
                        <img src="{{ $logoUrl }}" alt="{{ $brandName }}">
                    @else
                        <strong>{{ $brandName }}</strong>
                    @endif
                </td>
                <td class="mi-title">
                    <h1>Receipt</h1>
                    <p><strong>{{ $manual ? $invoice : 'Invoice #' . ltrim($invoice, '#') }}</strong> · {{ $date }}</p>
                    @if(!$manual && $cancelled)<p>Cancelled</p>@endif
                    @if($pageCount > 1)<p class="mi-page-no">Page 1/{{ $pageCount }}</p>@endif
                </td>
            </tr>
        </table>

        <section class="mi-customer">
            <div class="mi-customer-line"><strong>{{ $customerName }}</strong>@if($customerPhone) · {{ $customerPhone }}@endif</div>
            @if($customerAddress)<div class="mi-address">{{ $customerAddress }}</div>@endif
        </section>
    @else
        <div class="mi-continued"><strong>{{ $invoice }}</strong> · Page {{ $loop->iteration }}/{{ $pageCount }}</div>
    @endif

    @if($receipt['commaList'])
        <p class="mi-comma-list">{{ $receipt['commaText'] }}</p>
    @else
        <table class="mi-table">
            <thead>
                <tr>
                    <th class="mi-item-col">Item</th>
                    <th class="mi-num mi-qty-col">Qty</th>
                    <th class="mi-num mi-price-col">Price</th>
                    <th class="mi-num mi-amount-col">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pageRows as $row)
                    <tr>
                        <td class="mi-item"><span class="mi-item-name">{{ $row['name'] }}</span>@if($row['variant'])<span class="mi-item-variant"> · {{ $row['variant'] }}</span>@endif</td>
                        <td class="mi-num">{{ $row['qty'] }}</td>
                        <td class="mi-num">{{ $money($row['price']) }}</td>
                        <td class="mi-num">{{ $money($row['amount']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($loop->last)
        <table class="mi-summary" role="presentation">
            <colgroup>
                <col class="mi-summary-label-col">
                <col class="mi-summary-value-col">
            </colgroup>
            @foreach($summary as $label => $amount)
                <tr><td class="mi-summary-label">{{ $label }}</td><td class="mi-summary-value">@if($amount < 0)&minus;@endif&#2547;{{ $money($amount) }}</td></tr>
            @endforeach
            <tr class="mi-total-row"><td class="mi-summary-label">TOTAL</td><td class="mi-summary-value">&#2547;{{ $money($total) }}</td></tr>
            @if($receipt['payment'])
                <tr class="mi-payment"><td colspan="2">{{ $receipt['payment'] }}</td></tr>
            @endif
            @if($payment)
                <tr><td class="mi-summary-label">Amount Paid</td><td class="mi-summary-value">&#2547;{{ $money($payment['paid']) }}</td></tr>
                <tr><td class="mi-summary-label">Due</td><td class="mi-summary-value">&#2547;{{ $money($payment['due']) }}</td></tr>
                @if($payment['method'])
                    <tr class="mi-payment"><td colspan="2">{{ $payment['method'] }}</td></tr>
                @endif
            @endif
        </table>

        <table class="mi-footer" role="presentation">
            <tr>
                <td class="mi-footer-text">
                    <div class="mi-thanks">Thank you for your purchase!</div>
                    @if($facebook)
                        <div class="mi-social-line"><span class="mi-social-icon"><img src="{{ $facebookIconUrl }}" alt="Facebook"></span><span>{{ $facebook }}</span></div>
                    @endif
                    @if($whatsapp)
                        <div class="mi-social-line"><span class="mi-social-icon"><img src="{{ $whatsappIconUrl }}" alt="WhatsApp"></span><span>{{ $whatsapp }}</span></div>
                    @endif
                </td>
                <td class="mi-qr">
                    @if($qrUrl)
                        <img src="{{ $qrUrl }}" alt="{{ $qrCaption }}">
                        <div class="mi-qr-caption">{{ $qrCaption }}</div>
                    @else
                        <a href="{{ $qrDestination }}">{{ $qrCaption === 'Scan to verify' ? 'Verify invoice' : 'Track order' }}</a>
                    @endif
                </td>
            </tr>
        </table>
    @endif
</article>
@endforeach
