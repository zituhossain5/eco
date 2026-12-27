<div class="container-fluid order-index-shell order-index-page">

    <div class="oi-page-header">
        <h4>All Orders</h4>
        @can('orders.create')
        <div class="oi-header-actions">
            <a href="{{ route('admin.manual_orders.create') }}" class="btn btn-sm oi-btn-primary">
                <i class="fas fa-plus me-1" aria-hidden="true"></i> Add Manual Order
            </a>
        </div>
        @endcan
    </div>

    <div class="oi-card">
        <div class="oi-card-head">
            <h6><i class="fas fa-list-alt"></i> অর্ডার তালিকা</h6>
            @php $statusFilters = request()->only(['keyword', 'traffic_source']); @endphp
            <nav class="oi-status-nav" aria-label="Filter orders by status">
                @foreach($statusShortcuts as $shortcut)
                    <a @class(['oi-status-link', 'active' => $order_status->slug === $shortcut['slug']])
                        @if($order_status->slug === $shortcut['slug']) aria-current="page" @endif
                        href="{{ route('admin.orders', ['slug' => $shortcut['slug']] + $statusFilters) }}">
                        {{ $shortcut['name'] }} <span class="oi-status-count">{{ number_format($shortcut['count']) }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
        <div class="oi-card-body">
            <div class="oi-toolbar order-index-toolbar">
                <div class="oi-toolbar-actions order-index-toolbar-buttons flex-grow-1 min-w-0">
                    <ul class="oi-action-grid action2-btn action2-btn--wrap list-unstyled m-0">
                        <li><a data-bs-toggle="modal" data-bs-target="#asignUser" class="oi-btn-tool oi-btn-assign"><i class="fas fa-user-plus"></i> অ্যাসাইন</a></li>
                        <li><a data-bs-toggle="modal" data-bs-target="#changeStatus" class="oi-btn-tool oi-btn-status"><i class="fas fa-flag"></i> স্ট্যাটাস</a></li>
                        <li><a href="{{ route('admin.order.bulk_destroy') }}" class="oi-btn-tool oi-btn-delete order_delete"><i class="fas fa-trash-alt"></i> ডিলিট</a></li>
                        <li><a href="{{ route('admin.order.order_print') }}" class="oi-btn-tool oi-btn-print multi_order_print"><i class="fas fa-print"></i> প্রিন্ট</a></li>
                        <li><a href="{{ route('admin.order.order_print') }}" class="oi-btn-tool oi-btn-label multi_label_print"><i class="fas fa-tag"></i> লেবেল</a></li>
                        @if($steadfast)
                            <li><a href="{{ route('admin.bulk_courier', 'steadfast') }}?status=5" data-courier="steadfast" class="oi-btn-tool oi-btn-courier multi_order_courier"><i class="fas fa-truck"></i> Steadfast</a></li>
                        @endif
                        @if($pathao_info)
                            <li><a data-bs-toggle="modal" data-bs-target="#pathao" class="oi-btn-tool oi-btn-pathao"><i class="fas fa-truck"></i> Pathao</a></li>
                        @endif
                        @if(isset($redx_info) && $redx_info)
                            <li><a href="{{ route('admin.bulk_courier', 'redx') }}?status=5" class="oi-btn-tool oi-btn-redx multi_order_courier"><i class="fas fa-truck"></i> RedX</a></li>
                        @endif
                    </ul>
                </div>
                <div class="oi-toolbar-search order-index-toolbar-search w-100 w-lg-auto">
                    <form class="oi-search-form order-search-form mb-0" method="GET">
                        <div class="oi-search-inner order-search-inner">
                            <input type="text" name="keyword" value="{{ request('keyword') }}" placeholder="ইনভয়েস, ফোন খুঁজুন..." class="form-control">
                            <select name="traffic_source" class="form-select order-traffic-filter" aria-label="ট্র্যাফিক উৎস">
                                @foreach(isset($traffic_source_options) ? $traffic_source_options : ['' => 'সব ট্র্যাফিক'] as $tsVal => $tsLabel)
                                    <option value="{{ $tsVal }}" {{ (string) request('traffic_source', '') === (string) $tsVal ? 'selected' : '' }}>{{ $tsLabel }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn oi-btn-primary flex-shrink-0"><i class="fas fa-search me-1"></i> খুঁজুন</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="oi-selection-bar" id="oiSelectionBar" role="status" aria-live="polite" hidden>
                <span><strong id="oiSelCount">0</strong> টি অর্ডার সিলেক্ট করা হয়েছে</span>
                <span aria-hidden="true">·</span>
                <button type="button" class="btn btn-link p-0 oi-sel-clear" id="oiSelClear">সিলেকশন মুছুন</button>
            </div>

            <p class="d-lg-none oi-scroll-hint" role="note"><i class="fas fa-arrows-alt-h me-1"></i> বাকি কলাম দেখতে বাম–ডানে স্লাইড করুন</p>

            <div class="oi-table-rail order-table-rail table-responsive" role="region" aria-label="অর্ডার টেবিল">
                <table id="datatable-buttons" class="table oi-table order-index-table w-100 mb-0">
                    <thead>
                        <tr>
                            <th class="oi-select-cell"><input type="checkbox" class="form-check-input checkall" value="" autocomplete="off" aria-label="এই পেজের সব অর্ডার সিলেক্ট"></th>
                            <th>#</th>
                            <th>অ্যাকশন</th>
                            <th>ইনভয়েস</th>
                            <th>তারিখ</th>
                            <th>গ্রাহক</th>
                            <th>ট্র্যাফিক</th>
                            <th>পরিমাণ</th>
                            <th>স্ট্যাটাস</th>
                            <th>Payment</th>
                            <th>ফ্রড চেক</th>
                        </tr>
                    </thead>
