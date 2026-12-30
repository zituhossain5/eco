{{--
    Admin sidebar menu, grouped into sections.

    To move an item to another section, cut its block (from its @can to its @endcan) and paste
    it inside another <x-admin.menu-group>. A section label only shows when the admin can see at
    least one of its items. Collapse state, badges on collapsed sections and "Search menu…" are
    handled by public/backEnd/assets/js/admin-sidebar.js; styles in admin-sidebar.css.

    $on(...routes) marks an item active on all of its pages (e.g. a product's edit page), not only
    on the exact link URLs the theme matches.
--}}
@php
    $on = fn (string ...$routes) => request()->routeIs(...$routes);
@endphp

<div id="sidebar-menu" data-admin-id="{{ \Illuminate\Support\Facades\Auth::guard('admin')->id() }}">
  <div class="bg-menu-search" role="search">
    <i class="fe-search" aria-hidden="true"></i>
    <input type="search" id="bg-menu-search" placeholder="Search menu…" autocomplete="off" spellcheck="false"
           aria-label="Search menu" aria-keyshortcuts="/">
    <kbd aria-hidden="true">/</kbd>
  </div>

  <ul id="side-menu">
@can('dashboard.view')
<li @class(['menuitem-active' => $on('admin.dashboard')])>
  <a href="{{ url('admin/dashboard') }}">
    <i data-feather="airplay"></i>
    <span> Dashboard </span>
  </a>
</li>
@endcan

{{-- ============================== SALES ============================== --}}
<x-admin.menu-group group="sales" label="Sales & Operations">

{{-- Orders --}}
@can('orders.view')
@php $act = $on('admin.orders', 'admin.orders.*', 'admin.order.edit', 'admin.order.invoice', 'admin.order.process', 'admin.manual_orders.*', 'admin.incomplete-orders.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-orders" data-bs-toggle="collapse" aria-expanded="{{ $act ? 'true' : 'false' }}" aria-controls="sidebar-orders">
    <i data-feather="shopping-cart"></i>
    <span> Orders </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-orders">
    <ul class="nav-second-level">
      <li><a @class(['active' => $on('admin.orders', 'admin.orders.index')]) href="{{ route('admin.orders', ['slug' => 'all']) }}"><i data-feather="file-plus"></i> All Orders</a></li>
      <li><a href="{{ route('admin.manual_orders.index') }}"><i data-feather="file-text"></i> Manual Orders</a></li>
      <li><a href="{{ route('admin.incomplete-orders.index') }}"><i data-feather="file-plus"></i> Incomplete Orders</a></li>
    </ul>
  </div>
</li>
@endcan

{{-- Refunds --}}
@canany(['refunds.view'])
@php $act = $on('admin.refunds.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-refunds" data-bs-toggle="collapse">
    <i data-feather="rotate-ccw"></i>
    <span> Refunds </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-refunds">
    <ul class="nav-second-level">
      <li><a href="{{ route('admin.refunds.index') }}"><i data-feather="list"></i> All Refunds</a></li>
      <li><a href="{{ route('admin.refunds.index', ['status' => 'pending']) }}"><i data-feather="clock"></i> Pending Refunds</a></li>
      <li><a href="{{ route('admin.refunds.index', ['status' => 'approved']) }}"><i data-feather="check-circle"></i> Approved Refunds</a></li>
      <li><a href="{{ route('admin.refunds.index', ['status' => 'processed']) }}"><i data-feather="check"></i> Processed Refunds</a></li>
    </ul>
  </div>
</li>
@endcanany

</x-admin.menu-group>

{{-- ============================== PRODUCTS & STOCK ============================== --}}
<x-admin.menu-group group="products" label="Products & Stock">

{{-- Products --}}
@canany(['products.view', 'products.create', 'products.import', 'categories.view', 'attributes.view'])
@php $act = $on('products.*', 'inhouse.products.*', 'admin.products.*', 'categories.*', 'subcategories.*', 'childcategories.*', 'brands.*', 'colors.*', 'sizes.*', 'weights.*', 'lifestages.*', 'flavors.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#siebar-product" data-bs-toggle="collapse" aria-expanded="{{ $act ? 'true' : 'false' }}" aria-controls="siebar-product">
    <i data-feather="database"></i>
    <span> Products </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="siebar-product">
    <ul class="nav-second-level">
      @can('products.view')
      <li><a href="{{ route('inhouse.products.index') }}"><i data-feather="package"></i> All Inhouse Products</a></li>
      @endcan
      @can('products.create')
      <li><a href="{{ route('products.create') }}"><i data-feather="plus-circle"></i> Add Product</a></li>
      @endcan
      @can('products.import')
      <li><a href="{{ route('products.import') }}"><i data-feather="upload"></i> Import Products</a></li>
      @endcan
      @can('categories.view')
      <li><a href="{{ route('categories.index') }}"><i data-feather="file-plus"></i> Categories</a></li>
      @endcan
      @can('categories.view')
      <li><a href="{{ route('subcategories.index') }}"><i data-feather="file-plus"></i> Subcategories</a></li>
      @endcan
      @can('categories.view')
      <li><a href="{{ route('childcategories.index') }}"><i data-feather="file-plus"></i> Child Categories</a></li>
      @endcan
      @canany(['attributes.view'])
      <li><a href="{{ route('brands.index') }}"><i data-feather="file-plus"></i> Brands</a></li>
      @endcanany
      @canany(['attributes.view'])
      <li><a href="{{ route('weights.index') }}"><i data-feather="file-plus"></i> Weights</a></li>
      <li><a href="{{ route('lifestages.index') }}"><i data-feather="file-plus"></i> Life Stages</a></li>
      <li><a href="{{ route('flavors.index') }}"><i data-feather="file-plus"></i> Flavors</a></li>
      @endcanany
    </ul>
  </div>
</li>
@endcanany

{{-- Kitten Packs --}}
@canany(['bundles.view', 'bundles.create'])
@php $act = $on('admin.kitten-pack.*'); @endphp
<li @class(['menuitem-active' => $act])>
    <a href="#sidebar-kitten-pack" data-bs-toggle="collapse">
        <i data-feather="package"></i>
        <span> Kitten Packs </span>
        <span class="menu-arrow"></span>
    </a>
    <div @class(['collapse', 'show' => $act]) id="sidebar-kitten-pack">
        <ul class="nav-second-level">
            @can('bundles.view')
            <li>
                <a href="{{ route('admin.kitten-pack.index') }}">
                    <i data-feather="list"></i>
                    All Packs
                </a>
            </li>
            @endcan
            @can('bundles.create')
            <li>
                <a href="{{ route('admin.kitten-pack.create') }}">
                    <i data-feather="plus-circle"></i>
                    Add New
                </a>
            </li>
            @endcan
        </ul>
    </div>
</li>
@endcanany

{{-- Inventory (badge: products at or below their low-stock threshold) --}}
@canany(['inventory.view', 'inventory.adjust', 'inventory.reports'])
@php
    $invLowCount = \App\Models\InventoryStock::whereRaw('(on_hand - reserved) <= low_stock_threshold')->count();
    $act = $on('admin.inventory.*');
@endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-inventory" data-bs-toggle="collapse">
    <i data-feather="box"></i>
    <span> Inventory </span>
    @if($invLowCount > 0)
      <span class="badge bg-danger rounded-pill float-end me-2">{{ $invLowCount }}</span>
    @endif
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-inventory">
    <ul class="nav-second-level">
      @can('inventory.view')
      <li><a href="{{ route('admin.inventory.dashboard') }}"><i data-feather="grid"></i> Dashboard</a></li>
            <li><a href="{{ route('admin.inventory.stock') }}"><i data-feather="layers"></i> Stock Overview</a></li>
            <li><a href="{{ route('admin.inventory.movements') }}"><i data-feather="list"></i> Stock Movements</a></li>
            <li><a href="{{ route('admin.inventory.low_stock') }}"><i data-feather="alert-triangle"></i> Low Stock</a></li>
      @endcan
      @can('inventory.adjust')
      <li><a href="{{ route('admin.inventory.adjust') }}"><i data-feather="sliders"></i> Stock Adjustments</a></li>
      @endcan
      @can('inventory.reports')
      <li><a href="{{ route('admin.inventory.reports') }}"><i data-feather="bar-chart-2"></i> Reports</a></li>
      @endcan
    </ul>
  </div>
</li>
@endcanany

{{-- Purchases --}}
@canany(['purchases.view'])
<li @class(['menuitem-active' => $on('purchases.*')])>
  <a href="{{ route('purchases.index') }}">
    <i data-feather="file-text"></i>
    <span>Purchases</span>
  </a>
</li>
@endcanany

{{-- Suppliers --}}
@canany(['suppliers.view'])
<li @class(['menuitem-active' => $on('admin.suppliers.*')])>
  <a href="{{ route('admin.suppliers.index') }}">
    <i data-feather="truck"></i>
    <span>Suppliers</span>
  </a>
</li>
@endcanany

</x-admin.menu-group>

{{-- ============================== CUSTOMERS ============================== --}}
<x-admin.menu-group group="customers" label="Customers">

{{-- Customers (was under Users) --}}
@canany(['customers.view'])
<li @class(['menuitem-active' => $on('customers.*') && !$on('customers.ip_block', 'customers.ipblock.*')])>
  <a href="{{ route('customers.index') }}">
    <i data-feather="user-check"></i>
    <span> Customers </span>
  </a>
</li>
@endcanany

{{-- Reviews --}}
@can('reviews.view')
@php
  $act = $on('reviews.*');
  $pending_reviews = \App\Models\Review::where('status', 'pending')->count();
@endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-product-review" data-bs-toggle="collapse">
    <i data-feather="star"></i>
    <span> Reviews </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-product-review">
    <ul class="nav-second-level">
      @can('reviews.view')
      <li><a href="{{ route('reviews.pending') }}"><i data-feather="file-plus"></i> Pending Reviews ({{ $pending_reviews }})</a></li>
      <li><a href="{{ route('reviews.index') }}"><i data-feather="file-plus"></i> All Reviews</a></li>
      @endcan
    </ul>
  </div>
</li>
@endcan

{{-- Complaints --}}
@canany(['complaints.view'])
<li @class(['menuitem-active' => $on('backEnd.complaints.*')])>
    <a href="{{ route('backEnd.complaints.index') }}">
        <i data-feather="alert-circle"></i>
        <span> Complaints </span>
    </a>
</li>
@endcanany

{{-- Contact Messages --}}
@can('messages.view')
<li @class(['menuitem-active' => $on('admin.contact.messages*')])>
    <a href="{{ route('admin.contact.messages') }}">
        <i data-feather="mail"></i>
        <span> Contact Messages </span>
    </a>
</li>
@endcan

{{-- Newsletter Subscribers --}}
@can('newsletter.view')
<li @class(['menuitem-active' => $on('admin.newsletter.subscribers*')])>
    <a href="{{ route('admin.newsletter.subscribers') }}">
        <i data-feather="mail"></i>
        <span> Newsletter Subscribers </span>
    </a>
</li>
@endcan

</x-admin.menu-group>

{{-- ============================== FRAUD & RISK ============================== --}}

<x-admin.menu-group group="fraud" label="Fraud & Risk">

{{-- Manual Fraud Check --}}
@can('fraud.check')
<li @class(['menuitem-active' => $on('manualFraud.*')])>
  <a href="{{ route('manualFraud.page') }}">
    <i data-feather="search"></i>
    <span>Manual Fraud Check</span>
  </a>
</li>
@endcan

</x-admin.menu-group>

{{-- ============================== FINANCE ============================== --}}

<x-admin.menu-group group="finance" label="Finance">

{{-- Fund / Account --}}
@canany(['funds.view'])
<li @class(['menuitem-active' => $on('admin.fund.*')])>
  <a href="{{ route('admin.fund.index') }}">
    <i data-feather="briefcase"></i>
    <span> Fund / Account</span>
  </a>
</li>
@endcanany

{{-- Expenses --}}
@canany(['expenses.view'])
<li @class(['menuitem-active' => $on('admin.expenses.*')])>
  <a href="{{ route('admin.expenses.index') }}">
    <i data-feather="credit-card"></i>
    <span>Expenses</span>
  </a>
</li>
@endcanany

{{-- Reports --}}
@canany(['reports.orders', 'reports.purchases', 'reports.expenses', 'reports.stock', 'reports.profit_loss', 'reports.search_misses'])
@php $act = $on('admin.reports.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-report" data-bs-toggle="collapse">
    <i data-feather="pie-chart"></i>
    <span> Reports </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-report">
    <ul class="nav-second-level">
      @canany(['reports.orders'])
      <li>
        <a href="{{ route('admin.reports.orders') }}">
          <i data-feather="file-text"></i> Order Report
        </a>
      </li>
      @endcanany

      @canany(['reports.purchases'])
      <li>
        <a href="{{ route('admin.reports.purchases') }}">
          <i data-feather="shopping-bag"></i> Purchase Report
        </a>
      </li>
      @endcanany

      @canany(['reports.expenses'])
      <li>
        <a href="{{ route('admin.reports.expenses') }}">
          <i data-feather="trending-down"></i> Expense Report
        </a>
      </li>
      @endcanany

      @canany(['reports.stock'])
      <li>
        <a href="{{ route('admin.reports.stock') }}">
          <i data-feather="archive"></i> Stock Report
        </a>
      </li>
      @endcanany

      @canany(['reports.profit_loss'])
      <li>
        <a href="{{ route('admin.reports.profit_loss') }}">
          <i data-feather="activity"></i> Profit & Loss
        </a>
      </li>
      @endcanany

      @can('reports.search_misses')
      <li>
        <a href="{{ route('admin.reports.search_misses') }}">
          <i data-feather="search"></i> Search Misses
        </a>
      </li>
      @endcan
    </ul>
  </div>
</li>
@endcanany

</x-admin.menu-group>

{{-- ============================== MARKETING & CONTENT ============================== --}}

<x-admin.menu-group group="marketing" label="Marketing & Content">

{{-- Blog --}}
@canany(['blog.view', 'blog.create', 'blog.comments'])
@php
    // rescue(): never let the menu badge break the admin panel (e.g. before the migration runs).
    $blogPendingComments = rescue(fn () => \App\Models\BlogComment::where('status', 'pending')->where('is_admin', false)->count(), 0, false);
    $act = $on('admin.blog.*', 'admin.blog_comments.*');
@endphp
<li @class(['menuitem-active' => $act])>
    <a href="#sidebar-blog" data-bs-toggle="collapse">
        <i data-feather="edit"></i>
        <span> Blog </span>
        @if($blogPendingComments > 0)
          <span class="badge bg-danger rounded-pill float-end me-2">{{ $blogPendingComments }}</span>
        @endif
        <span class="menu-arrow"></span>
    </a>

    <div @class(['collapse', 'show' => $act]) id="sidebar-blog">
        <ul class="nav-second-level">
            @can('blog.view')
            <li>
                <a href="{{ route('admin.blog.index') }}">
                    <i data-feather="list"></i>
                    All Blogs
                </a>
            </li>
            @endcan

            @can('blog.create')
            <li>
                <a href="{{ route('admin.blog.create') }}">
                    <i data-feather="plus-circle"></i>
                    Add New Blog
                </a>
            </li>
            @endcan

            @can('blog.comments')
            <li>
                <a href="{{ route('admin.blog_comments.index') }}">
                    <i data-feather="message-square"></i>
                    Blog Comments
                    @if($blogPendingComments > 0)
                      <span class="badge bg-danger rounded-pill float-end">{{ $blogPendingComments }}</span>
                    @endif
                </a>
            </li>
            @endcan
        </ul>
    </div>
</li>
@endcanany

{{-- Testimonials --}}
@canany(['testimonials.view', 'testimonials.create'])
@php $act = $on('admin.testimonial.*'); @endphp
<li @class(['menuitem-active' => $act])>
    <a href="#sidebar-testimonial" data-bs-toggle="collapse">
        <i data-feather="star"></i>
        <span> Testimonials </span>
        <span class="menu-arrow"></span>
    </a>
    <div @class(['collapse', 'show' => $act]) id="sidebar-testimonial">
        <ul class="nav-second-level">
            @can('testimonials.view')
            <li>
                <a href="{{ route('admin.testimonial.index') }}">
                    <i data-feather="list"></i>
                    All Testimonials
                </a>
            </li>
            @endcan
            @can('testimonials.create')
            <li>
                <a href="{{ route('admin.testimonial.create') }}">
                    <i data-feather="plus-circle"></i>
                    Add New
                </a>
            </li>
            @endcan
        </ul>
    </div>
</li>
@endcanany

{{-- Banner & Sliders --}}
@canany(['banners.view'])
<li @class(['menuitem-active' => $on('banners.*', 'banner_category.*')])>
    <a href="{{ route('banners.index') }}">
      <i data-feather="image"></i>
        <span> Banner & Sliders </span>
    </a>
</li>
@endcanany

{{-- Popup Offer --}}
@canany(['popups.view'])
<li @class(['menuitem-active' => $on('admin.popup.*')])>
    <a href="{{ route('admin.popup.index') }}">
        <i data-feather="message-square"></i>
        <span> Popup Offer </span>
    </a>
</li>
@endcanany

{{-- Landing Page --}}
@canany(['landing_pages.view', 'landing_pages.create'])
@php $act = $on('campaign.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-landing-page" data-bs-toggle="collapse">
    <i data-feather="airplay"></i>
    <span> Landing Page </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-landing-page">
    <ul class="nav-second-level">
      @can('landing_pages.view')
      <li><a href="{{ route('campaign.index') }}"><i data-feather="file-plus"></i> Campaign</a></li>
      @endcan
      @can('landing_pages.create')
      <li><a href="{{ route('campaign.create') }}"><i data-feather="file-plus"></i> Create</a></li>
      @endcan
    </ul>
  </div>
</li>
@endcanany

{{-- Facebook Page Post --}}
@canany(['social_posting.manage'])
<li @class(['menuitem-active' => $on('admin.facebook_page.*')])>
  <a href="{{ route('admin.facebook_page.settings') }}">
    <i data-feather="share-2"></i>
    <span> Facebook Page Post </span>
  </a>
</li>
@endcanany

{{-- Live Ads Result --}}
@canany(['ads.view'])
@php $act = $on('admin.ads_analytics.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-ads-analytics" data-bs-toggle="collapse">
    <i data-feather="trending-up"></i>
    <span> Live Ads Result </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-ads-analytics">
    <ul class="nav-second-level">
      <li><a href="{{ route('admin.ads_analytics.dashboard') }}"><i data-feather="layout"></i> Overview</a></li>
      <li><a href="{{ route('admin.ads_analytics.facebook') }}"><i data-feather="facebook"></i> Facebook Ads</a></li>
      <li><a href="{{ route('admin.ads_analytics.google') }}"><i data-feather="globe"></i> Google Ads</a></li>
      <li><a href="{{ route('admin.ads_analytics.tiktok') }}"><i data-feather="video"></i> TikTok Ads</a></li>
    </ul>
  </div>
</li>
@endcanany

{{-- Send Custom SMS --}}
@can('sms.send')
<li @class(['menuitem-active' => $on('admin.sms.*')])>
  <a href="{{ route('admin.sms.custom.page') }}">
    <i data-feather="send"></i>
    <span>Send Custom SMS</span>
  </a>
</li>
@endcan

{{-- Coupons --}}
@canany(['coupons.view', 'coupons.create'])
@php $act = $on('admin.coupons.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-coupon" data-bs-toggle="collapse">
    <i data-feather="gift"></i>
    <span> Coupons </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-coupon">
    <ul class="nav-second-level">
      @can('coupons.view')
      <li>
        <a href="{{ route('admin.coupons.index') }}">
          <i data-feather="list"></i> All Coupons
        </a>
      </li>
      @endcan

      @can('coupons.create')
      <li>
        <a href="{{ route('admin.coupons.create') }}">
          <i data-feather="plus-circle"></i> Add New
        </a>
      </li>
      @endcan
    </ul>
  </div>
</li>
@endcanany

{{-- Website Pages --}}
@canany(['pages.view'])
<li @class(['menuitem-active' => $on('pages.*')])>
    <a href="{{ route('pages.index') }}">
        <i data-feather="file"></i>
        <span>Website Pages</span>
    </a>
</li>
@endcanany

</x-admin.menu-group>

{{-- ============================== TEAM & ACCESS ============================== --}}
<x-admin.menu-group group="team" label="Team & Access">

{{-- My Subscription: the store owner's own page, also while the store is locked --}}
@if(auth('admin')->user() && app(\App\Access\AccessControl::class)->allowsRoute(auth('admin')->user(), 'admin.subscription.show'))
<li @class(['menuitem-active' => $on('admin.subscription.*')])>
  <a href="{{ route('admin.subscription.show') }}">
    <i data-feather="credit-card"></i>
    <span> My Subscription </span>
  </a>
</li>
@endif

{{-- Users (Customers moved to the Customers section) --}}
@canany(['staff.view', 'roles.view'])
@php $act = $on('users.*', 'roles.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-users" data-bs-toggle="collapse">
    <i data-feather="user"></i>
    <span> Users </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-users">
    <ul class="nav-second-level">
      @can('staff.view')
      <li><a href="{{ route('users.index') }}"><i data-feather="file-plus"></i> User</a></li>
      @endcan
      @can('roles.view')
      <li><a href="{{ route('roles.index') }}"><i data-feather="file-plus"></i> Roles</a></li>
      @endcan
    </ul>
  </div>
</li>
@endcanany

{{-- Activity log: the store owner's own page --}}
@if(auth('admin')->user() && app(\App\Access\AccessControl::class)->allowsRoute(auth('admin')->user(), 'admin.activity_log'))
<li @class(['menuitem-active' => $on('admin.activity_log')])>
  <a href="{{ route('admin.activity_log') }}">
    <i data-feather="list"></i>
    <span> Activity Log </span>
  </a>
</li>
@endif

{{-- CRM / HR --}}
@canany(['hr_employees.view', 'hr_attendance.view', 'hr_leaves.view', 'hr_salaries.view', 'hr_bonuses.view', 'hr_salary_payments.view'])
@php $act = $on('admin.employees.*', 'admin.attendances.*', 'admin.leaves.*', 'admin.salaries.*', 'admin.bonuses.*', 'admin.salary_payments.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-crm" data-bs-toggle="collapse">
    <i data-feather="users"></i>
    <span> CRM / HR </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-crm">
    <ul class="nav-second-level">
      @can('hr_employees.view')
      <li><a href="{{ route('admin.employees.index') }}"><i data-feather="user"></i> Employees</a></li>
      @endcan
      @can('hr_attendance.view')
      <li><a href="{{ route('admin.attendances.index') }}"><i data-feather="check-circle"></i> Attendance</a></li>
      @endcan
      @can('hr_leaves.view')
      <li><a href="{{ route('admin.leaves.index') }}"><i data-feather="calendar"></i> Leaves</a></li>
      @endcan
      @can('hr_salaries.view')
      <li><a href="{{ route('admin.salaries.index') }}"><i data-feather="dollar-sign"></i> Salaries</a></li>
      @endcan
      @can('hr_bonuses.view')
      <li><a href="{{ route('admin.bonuses.index') }}"><i data-feather="gift"></i> Bonuses</a></li>
      @endcan
      @can('hr_salary_payments.view')
      <li><a href="{{ route('admin.salary_payments.index') }}"><i data-feather="credit-card"></i> Salary Payments</a></li>
      @endcan
    </ul>
  </div>
</li>
@endcanany

</x-admin.menu-group>

{{-- ============================== SETTINGS (collapsed by default) ============================== --}}

<x-admin.menu-group group="settings" label="Settings" :collapsed="true">

{{-- Site Settings --}}
@canany(['settings.general', 'settings.social', 'settings.contact', 'system.backups'])
@php $act = $on('settings.*', 'socialmedias.*', 'contact.*', 'admin.backups.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#siebar-sitesetting" data-bs-toggle="collapse">
    <i data-feather="settings"></i>
    <span> Site Settings </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="siebar-sitesetting">
    <ul class="nav-second-level">
      @can('settings.general')
      <li><a href="{{ route('settings.index') }}"><i data-feather="file-plus"></i> General Setting</a></li>
      @endcan
      @can('system.backups')
      <li><a href="{{ route('admin.backups.index') }}"><i data-feather="database"></i> Backup Management</a></li>
      @endcan
      @can('settings.social')
      <li><a href="{{ route('socialmedias.index') }}"><i data-feather="file-plus"></i> Social Media</a></li>
      @endcan
      @can('settings.contact')
      <li><a href="{{ route('contact.index') }}"><i data-feather="file-plus"></i> Contact</a></li>
      @endcan
    </ul>
  </div>
</li>
@endcanany

{{-- SEO Settings --}}
@can('settings.seo')
<li @class(['menuitem-active' => $on('admin.seo_settings.*')])>
  <a href="{{ route('admin.seo_settings.index') }}">
    <i data-feather="globe"></i>
    <span>SEO Settings</span>
  </a>
</li>
@endcan

{{-- Sitemap Settings --}}
@can('settings.sitemap')
<li @class(['menuitem-active' => $on('admin.sitemap.*')])>
    <a href="{{ route('admin.sitemap.index') }}">
        <i data-feather="map"></i>
        <span> Sitemap Settings </span>
    </a>
</li>
@endcan

{{-- Email Settings --}}
@can('settings.email')
<li @class(['menuitem-active' => $on('email_setting', 'email_setting.*')])>
  <a href="{{ route('email_setting') }}">
    <i data-feather="mail"></i>
    <span>Email Settings</span>
  </a>
</li>
@endcan

{{-- Tracking & Pixels --}}
@canany(['settings.tracking'])
@php $act = $on('tagmanagers.*', 'pixels.*', 'tiktok.pixels.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-pixel-gtm" data-bs-toggle="collapse">
    <i data-feather="save"></i>
    <span> Tracking &amp; Pixels </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-pixel-gtm">
    <ul class="nav-second-level">
      <li><a href="{{ route('tagmanagers.index') }}"><i data-feather="file-plus"></i> Tag Manager</a></li>
      <li><a href="{{ route('pixels.index') }}"><i data-feather="file-plus"></i> Pixel Manage</a></li>
      <li><a href="{{ route('tiktok.pixels.index') }}"><i data-feather="film"></i> TikTok Pixel</a></li>
    </ul>
  </div>
</li>
@endcanany

{{-- API Integration --}}
@canany(['settings.payment_gateways', 'settings.sms_gateway', 'settings.courier', 'settings.facebook_capi'])
@php $act = $on('paymentgeteway.*', 'manual-payment-gateway.*', 'smsgeteway.*', 'courierapi.*', 'admin.steadfast.*', 'admin.facebook_capi.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-api-integration" data-bs-toggle="collapse">
    <i data-feather="save"></i>
    <span> API Integration </span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-api-integration">
    <ul class="nav-second-level">
      @can('settings.payment_gateways')
      <li><a href="{{ route('paymentgeteway.manage') }}"><i data-feather="file-plus"></i> Payment Gateway</a></li>
      <li><a href="{{ route('manual-payment-gateway.manage') }}"><i data-feather="credit-card"></i> Manual Payment</a></li>
      @endcan
      @can('settings.sms_gateway')
      <li><a href="{{ route('smsgeteway.manage') }}"><i data-feather="file-plus"></i> SMS Gateway</a></li>
      @endcan
      @can('settings.courier')
      <li><a href="{{ route('courierapi.manage') }}"><i data-feather="file-plus"></i> Courier API</a></li>
      <li><a href="{{ route('admin.steadfast.settings') }}"><i data-feather="truck"></i> Steadfast Settings</a></li>
      @endcan
      @can('settings.facebook_capi')
      <li><a href="{{ route('admin.facebook_capi.edit') }}"><i data-feather="facebook"></i> Facebook CAPI</a></li>
      @endcan
    </ul>
  </div>
</li>
@endcanany

{{-- Fraud API Settings --}}
@can('settings.fraud_api')
<li @class(['menuitem-active' => $on('admin.fraud.index', 'admin.fraud.update')])>
  <a href="{{ route('admin.fraud.index') }}">
    <i data-feather="shield"></i>
    <span>Fraud API Settings</span>
  </a>
</li>
@endcan

{{-- Order Restriction --}}
@canany(['settings.order_restriction'])
<li @class(['menuitem-active' => $on('admin.order.restriction.*')])>
  <a href="{{ route('admin.order.restriction.setting.index') }}">
    <i data-feather="clock"></i>
    <span> Order Restriction</span>
  </a>
</li>
@endcanany

{{-- Order and delivery configuration --}}
@can('settings.order_status')
<li @class(['menuitem-active' => $on('orderstatus.*')])>
  <a href="{{ route('orderstatus.index') }}">
    <i data-feather="flag"></i>
    <span>Order Status</span>
  </a>
</li>
@endcan

@can('settings.ip_block')
<li @class(['menuitem-active' => $on('customers.ip_block', 'customers.ipblock.*')])>
  <a href="{{ route('customers.ip_block') }}">
    <i data-feather="slash"></i>
    <span>IP Block</span>
  </a>
</li>
@endcan

@can('settings.delivery_locations')
<li @class(['menuitem-active' => $on('admin.delivery.*')])>
  <a href="{{ route('admin.delivery.divisions.index') }}">
    <i data-feather="map-pin"></i>
    <span>Delivery Locations</span>
  </a>
</li>
@endcan

{{-- Cron Job --}}
@canany(['system.cron'])
<li @class(['menuitem-active' => $on('admin.cron.*')])>
  <a href="{{ route('admin.cron.index') }}">
    <i data-feather="clock"></i>
    <span> Cron Job </span>
  </a>
</li>
@endcanany

{{-- Clear Cache --}}
@can('settings.clear_cache')
<li>
  <a href="{{ route('admin.clear.cache') }}"
     onclick="return confirm('Are you sure you want to clear all cache?')">
    <i data-feather="refresh-cw"></i>
    <span>Clear Cache</span>
  </a>
</li>
@endcan

{{-- Error Log --}}
@can('system.error_log')
<li @class(['menuitem-active' => $on('error-log.*')])>
  <a href="{{ route('error-log.index') }}">
    <i data-feather="file-text"></i>
    <span>Error Log</span>
  </a>
</li>
@endcan

</x-admin.menu-group>

{{-- ============================== TOOLS ============================== --}}
<x-admin.menu-group group="tools" label="Tools">
@can('orders.create')
<li @class(['menuitem-active' => $on('admin.order.create')])>
  <a href="{{ route('admin.order.create') }}">
    <i data-feather="cpu"></i>
    <span>POS System</span>
  </a>
</li>
@endcan

{{-- Delivery --}}
@canany(['riders.view', 'riders.withdrawals'])
@php $act = $on('admin.delivery-boys.*'); @endphp
<li @class(['menuitem-active' => $act])>
  <a href="#sidebar-delivery-module" data-bs-toggle="collapse">
    <i data-feather="truck"></i>
    <span>Delivery</span>
    <span class="menu-arrow"></span>
  </a>
  <div @class(['collapse', 'show' => $act]) id="sidebar-delivery-module">
    <ul class="nav-second-level">
      @can('riders.view')
      <li><a href="{{ route('admin.delivery-boys.index') }}"><i data-feather="users"></i> Delivery persons</a></li>
      @endcan
      @can('riders.withdrawals')
      <li><a href="{{ route('admin.delivery-boys.withdrawals') }}"><i data-feather="dollar-sign"></i> Rider withdrawals</a></li>
      @endcan
    </ul>
  </div>
</li>
@endcanany
</x-admin.menu-group>
  </ul>

  <p class="bg-menu-empty" hidden>No menu items match.</p>
</div>
