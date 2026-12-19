@php
    $totalRows = [
        'subtotal' => 'Subtotal',
        'item-discount' => 'Item Discount',
        'order-discount' => 'Order Discount',
        'reward-discount' => 'Reward Discount',
        'delivery' => 'Delivery',
        'total' => 'Grand Total',
        'paid' => 'Paid',
        'due' => 'Due',
    ];
@endphp
@foreach($totalRows as $key => $label)
    @continue($key === 'reward-discount' && empty($rewardDiscount))
    <div class="{{ $summaryRowClass }}{{ $key === 'total' ? ' ' . $grandTotalClass : '' }}">
        <span>{{ $label }}</span><strong id="sum-{{ $key }}">&#2547;0.00</strong>
    </div>
@endforeach
