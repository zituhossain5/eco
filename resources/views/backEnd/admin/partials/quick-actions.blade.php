<section aria-labelledby="dashboard-quick-actions">
    <h2 class="section-label" id="dashboard-quick-actions">Quick Actions</h2>
    <div class="qa-grid">
        @can('orders.create')
            <a href="{{ route('admin.manual_orders.create') }}" class="qa"><i data-feather="plus" aria-hidden="true"></i> Add Manual Order</a>
        @endcan
        @can('products.create')
            <a href="{{ route('products.create') }}" class="qa"><i data-feather="plus" aria-hidden="true"></i> Add Product</a>
        @endcan
        @can('orders.view')
            <a href="{{ route('admin.orders', ['slug' => 'all']) }}" class="qa"><i data-feather="list" aria-hidden="true"></i> View All Orders</a>
        @endcan
        @can('products.view')
            <a href="{{ route('inhouse.products.index') }}" class="qa"><i data-feather="package" aria-hidden="true"></i> View Products</a>
        @endcan
        @can('inventory.view')
            <a href="{{ route('admin.inventory.dashboard') }}" class="qa"><i data-feather="box" aria-hidden="true"></i> Inventory</a>
        @endcan
        @if(auth('admin')->user()->can('purchases.create') && auth('admin')->user()->can('purchases.view'))
            <a href="{{ route('purchases.index') }}#purchase-entry" class="qa"><i data-feather="plus" aria-hidden="true"></i> New Purchase</a>
        @endif
    </div>
</section>
