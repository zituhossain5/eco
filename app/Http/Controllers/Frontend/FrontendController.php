<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Brian2694\Toastr\Facades\Toastr;
use App\Models\Category;
use App\Models\Subcategory;
use App\Models\Childcategory;
use App\Models\Product;
use App\Models\ProductVariantPrice;
use App\Models\Size;
use App\Models\Color;
use App\Models\District;
use App\Models\CreatePage;
use App\Models\Campaign;
use App\Models\Banner;
use App\Models\BannerCategory;
use App\Services\HeroBannerService;
use App\Models\ShippingCharge;
use App\Models\DeliveryThana;
use App\Models\Productcolor;
use App\Models\Productsize;
use App\Models\Customer;
use App\Models\OrderDetails;
use App\Models\Payment;
use App\Models\Order;
use App\Models\Review;
use App\Models\Contact;
use App\Models\GeneralSetting;
use App\Models\IncompleteOrder;
use Session;
use Cart;
use Auth;
use Illuminate\Support\Facades\DB;
use App\Mail\ContactMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use App\Helpers\OrderHelper;
use App\Models\Brand;
use App\Models\ProductWeight;
use App\Models\ProductLifeStage;
use App\Models\ProductFlavor;
use App\Models\Blog;
use App\Models\Vendor;
use App\Models\Testimonial;
use App\Models\KittenPack;
use App\Models\KittenPackAddon;
use App\Helpers\KittenPackCart;
use App\Models\SearchMiss;
use App\Services\ProductSearchService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;


class FrontendController extends Controller
{
    public function index()
    {
        // ✅ Homepage cache (5 min) - reduces DB load on high traffic
        $cacheKey = Banner::HOMEPAGE_CACHE_KEY;
        $cacheMinutes = 5;
        $data = Cache::remember($cacheKey, $cacheMinutes * 60, function () {
            return $this->getHomepageData();
        });
        $data['sliders'] = Banner::where(['status' => 1, 'category_id' => BannerCategory::SLIDER])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'image', 'link', 'title', 'image_alt'])
            ->map(function (Banner $banner) {
                $image = $banner->media();
                if ($image !== null) {
                    return ['banner' => $banner, 'image' => $image];
                }

                $key = 'missing-slider:'.sha1($banner->id.'|'.$banner->image);
                if (Cache::add($key, true, now()->addHour())) {
                    Log::warning('Active slider image is unavailable.', ['banner_id' => $banner->id, 'image' => $banner->image]);
                }

                return null;
            })
            ->filter()
            ->values();

        return view('frontEnd.layouts.pages.index', $data);
    }

    /**
     * Homepage data (used for cache)
     */
    protected function getHomepageData()
    {
        // General setting
        $generalsetting = GeneralSetting::current();

        // SEO setting
        $seo = DB::table('seo_settings')->first();

        // Main menu categories (for header/sidebar)
        $menucategories = Category::where('status', 1)
            ->where('parent_id', 0)
            ->select('id', 'name', 'slug', 'icon', 'image', 'image_alt')
            ->with(['subcategories.childcategories'])
            ->displayOrdered()
            ->get();

        // Front categories (যদি অন্য কোথাও ব্যবহার হয়)
        $frontcategory = Category::where(['status' => 1])
            ->select('id', 'name', 'image', 'image_alt', 'icon', 'slug', 'status')
            ->displayOrdered()
            ->get();

        $homeSubcategories = Subcategory::where('status', 1)
            ->where('show_on_homepage', 1)
            ->select('id', 'subcategoryName', 'slug', 'image', 'image_alt', 'category_id')
            ->with(['category:id,name,slug,status,image'])
            ->displayOrdered()
            ->get();

        // Banners
        $heroBanners = app(HeroBannerService::class);
        $heroTopBanner = $heroBanners->active(BannerCategory::HERO_TOP);
        $heroBottomBanner = $heroBanners->active(BannerCategory::HERO_BOTTOM);
$brands = Brand::where('status', 1)
    ->select('id', 'name', 'slug', 'image', 'image_alt')
	 ->limit(12)
    ->get();
    $blogs = Blog::where('status', 1)
        ->withCount('approvedComments')
        ->latest()
        ->limit(3)
        ->get();
        $campaognads = Banner::where(['status' => 1, 'category_id' => 7])
            ->select('id', 'image', 'image_alt', 'title', 'link')
            ->limit(1)
            ->get();

        $sliderbottomads = Banner::where(['status' => 1, 'category_id' => 5])
            ->select('id', 'image', 'image_alt', 'title', 'link')
            ->limit(3)
            ->get();

        $footertopads = Banner::where(['status' => 1, 'category_id' => 6])
            ->select('id', 'image', 'image_alt', 'title', 'link')
            ->limit(3)
            ->get();

        $homepageads = Banner::where(['status' => 1, 'category_id' => 10])
            ->select('id', 'image', 'image_alt', 'title', 'link')
            ->limit(1)
            ->get();

        $homepageads2 = Banner::where(['status' => 1, 'category_id' => 11])
            ->select('id', 'image', 'image_alt', 'title', 'link')
            ->limit(1)
            ->get();

        $hitdealsbaner = Banner::where(['status' => 1, 'category_id' => 9])
            ->select('id', 'image', 'image_alt', 'title', 'link')
            ->limit(1)
            ->get();

        // Flash sale – image + reviews eager load
        $flas_sales = Product::where(['status' => 1, 'approval_status' => 'approved', 'flashsale' => 1])
            ->orderBy('id', 'DESC')
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'sold', 'stock')
            ->with(['prosizes', 'procolors', 'image', 'reviews'])
            ->limit(12)
            ->get();

        // Hot deal top – image + reviews eager load
        $hotdeal_top = Product::where(['status' => 1, 'approval_status' => 'approved', 'topsale' => 1])
            ->orderBy('id', 'DESC')
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'stock', 'category_id')
            ->with(['prosizes', 'procolors', 'image', 'reviews', 'category'])
            ->limit(12)
            ->get();

        $hotdeal_bottom = Product::where(['status' => 1, 'approval_status' => 'approved', 'topsale' => 1])
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'stock')
            ->with('image')
            ->skip(12)
            ->limit(12)
            ->get();

        // Best Sellers
        $best_seller_top = Product::where(['status' => 1, 'approval_status' => 'approved', 'best_seller' => 1])
            ->orderBy('id', 'DESC')
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'best_seller_sold_count', 'stock', 'category_id')
            ->with(['prosizes', 'procolors', 'image', 'reviews', 'category'])
            ->limit(8)
            ->get();

        // New Arrivals
        $new_arrival_products = Product::where(['status' => 1, 'approval_status' => 'approved', 'new_arrival' => 1])
            ->orderBy('id', 'DESC')
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'stock', 'category_id', 'sold')
            ->with(['prosizes', 'procolors', 'image', 'reviews', 'category'])
            ->limit(6)
            ->get();

        // Category wise home products – products এর image + reviews eager load
        if ($generalsetting && $generalsetting->show_category_wise_products) {
            $homeproducts = Category::where(['front_view' => 1, 'status' => 1])
                ->displayOrdered()
                ->with([
                    'products' => function ($q) {
                        $q->select('id', 'name', 'slug', 'new_price', 'old_price', 'category_id')
                            ->where('status', 1)
                            ->where('approval_status', 'approved')
                            ->with(['image', 'prosizes', 'procolors', 'reviews']);
                    }
                ])
                ->get()
                ->map(function ($query) {
                    // প্রতি ক্যাটাগরিতে ১২টা প্রোডাক্ট দেখাবো
                    $query->setRelation('products', $query->products->take(12));
                    return $query;
                });
        } else {
            $homeproducts = null;
        }

        $reviews = Banner::where(['status' => 1, 'category_id' => 8])
            ->select('id', 'image', 'image_alt', 'title', 'link')
            ->limit(3)
            ->get();

        // All products – image + reviews eager load (যদি হোমে দরকার হয়)
        if ($generalsetting && $generalsetting->show_all_products) {
            $all_products = Product::where(['status' => 1, 'approval_status' => 'approved'])
                ->inRandomOrder()
                ->select('id', 'name', 'slug', 'new_price', 'old_price', 'sold', 'stock')
                ->with(['prosizes', 'procolors', 'image', 'reviews'])
                ->limit(12)
                ->get();
        } else {
            $all_products = null;
        }

        // Testimonials for homepage
        $testimonials = Testimonial::active()
            ->ordered()
            ->get();

        // Active Vendors with shop info - for shop cards display
        $vendors = Vendor::where('status', 1)
            ->where('verification_status', 'approved')
            ->select('id', 'shop_name', 'slug', 'logo', 'banner', 'status')
            ->withCount(['products' => function($query) {
                $query->where('status', 1)->where('approval_status', 'approved');
            }])
            ->having('products_count', '>', 0) // Only show vendors with at least one approved product
            ->orderBy('id', 'DESC')
            ->limit(12)
            ->get();

        // ✅ Performance: Single query instead of N+1 for vendor review stats
        $vendorIds = $vendors->pluck('id')->toArray();
        $vendorReviewStats = DB::table('reviews')
            ->join('products', 'reviews.product_id', '=', 'products.id')
            ->whereIn('products.vendor_id', $vendorIds)
            ->where('products.status', 1)
            ->where('products.approval_status', 'approved')
            ->where('reviews.status', 'active')
            ->selectRaw('products.vendor_id, COUNT(*) as total_reviews, AVG(reviews.ratting) as avg_rating')
            ->groupBy('products.vendor_id')
            ->get()
            ->keyBy('vendor_id');

        foreach ($vendors as $vendor) {
            $stats = $vendorReviewStats->get($vendor->id);
            $vendor->total_reviews = $stats ? (int) $stats->total_reviews : 0;
            $vendor->average_rating = $stats && $stats->total_reviews > 0 ? round((float) $stats->avg_rating, 1) : 0;
        }

        return compact(
            'seo',
            'generalsetting',
            'menucategories',
            'heroTopBanner',
            'heroBottomBanner',
            'brands',
            'blogs',
            'frontcategory',
            'homeSubcategories',
            'hotdeal_top',
            'hotdeal_bottom',
            'best_seller_top',
            'new_arrival_products',
            'homeproducts',
            'sliderbottomads',
            'footertopads',
            'homepageads2',
            'hitdealsbaner',
            'homepageads',
            'flas_sales',
            'campaognads',
            'reviews',
            'all_products',
            'vendors',
            'testimonials'
        );
    }

    // ===========================
    // Cart page
    // ===========================
    public function cart()
    {
        $recommendedProducts = Product::where(['status' => 1, 'approval_status' => 'approved'])
            ->with(['image', 'category', 'reviews', 'prosizes', 'procolors'])
            ->latest('id')
            ->take(4)
            ->get();

        return view('frontEnd.layouts.pages.cart', compact('recommendedProducts'));
    }

    // ===========================
    // Add to cart with variant + stock check
    // ===========================
    public function cartStore(Request $request)
    {
        $request->validate([
            'id'            => 'required|integer',
            'qty'           => 'nullable|integer|min:1',
            'product_color' => 'nullable|integer',
            'product_size'  => 'nullable|integer',
        ]);

        // =========================================================
        // [START] এডমিন প্যানেল থেকে সেট করা ডাইনামিক লিমিট লজিক
        // =========================================================

        // ১. ডাটাবেস থেকে সেটিং লোড করা
        $setting = GeneralSetting::select('order_limit_time', 'order_limit_qty')->first();

        // যদি সেটিং না পায় বা ভ্যালু না থাকে, তবে ডিফল্ট হিসেবে ৪৮ ঘন্টা এবং ২ বার ধরবে
        $limitHours = $setting->order_limit_time ?? 48;
        $limitQty   = $setting->order_limit_qty ?? 2;

        $productId = $request->id;
        // ডাইনামিক সময় ক্যালকুলেশন
        $timeLimit = Carbon::now()->subHours($limitHours);
        $currentIp = $request->ip();

        // কুয়েরি তৈরি
        $query = DB::table('orders')
            ->join('order_details', 'orders.id', '=', 'order_details.order_id')
            ->where('order_details.product_id', $productId)
            ->where('orders.created_at', '>=', $timeLimit);

        // ইউজার বা আইপি চেক
        if (Auth::guard('customer')->check()) {
            $customerId = Auth::guard('customer')->user()->id;
            $query->where('orders.customer_id', $customerId);
        } else {
            // [সতর্কতা] আপনার ডাটাবেসে কলামের নাম 'ip_address' না 'ip' সেটা নিশ্চিত হয়ে নিবেন
            $query->where('orders.ip_address', $currentIp);
        }

        // মোট কতবার অর্ডার করেছে তা গণনা
        $orderCount = $query->count();

        // যদি লিমিটের সমান বা বেশি হয়, তবে আটকাবে
        if ($orderCount >= $limitQty) {
           if ($request->ajax() || $request->wantsJson()) {
               return response()->json(['success' => false, 'message' => 'Order limit exceeded']);
           }
           return redirect()->back()->with('show_order_limit_modal', true);
        }

        // =========================================================
        // [END] লজিক শেষ
        // =========================================================

        $product = Product::with(['image', 'wholesalePrices'])->findOrFail($request->id);

        // Buy Now uses SET semantics (replace qty); Add to Cart uses ADD semantics (accumulate)
        $isBuyNow = $request->has('order_now');

        // 1) প্রোডাক্টের স্টক বের করি
        $availableStock = $this->getAvailableStock($product);
        $requestedQty   = max(1, (int)($request->qty ?? 1));

        // যদি স্টকের কোন কলামই না থাকে (stock/qty/quantity নেই), তখন স্টক চেক স্কিপ করবে
        if ($availableStock !== null) {

            // স্টক ০ বা কম হলে সরাসরি ব্লক
            if ($availableStock <= 0) {
                Toastr::error('এই পণ্যটি বর্তমানে স্টক আউট, অর্ডার করা যাবে না।', 'স্টক আউট!');
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'স্টক আউট']);
                }
                return redirect()->back()->withInput();
            }

            // কার্টে আগে থেকে একই প্রোডাক্ট (একই ভ্যারিয়েন্ট) কত qty আছে, সেটা বের করি
            // For Buy Now we replace the qty, so do not count existing cart qty toward stock limit
            $alreadyInCart = $isBuyNow ? 0 : Cart::instance('shopping')
                ->search(function ($cartItem, $rowId) use ($product, $request) {
                    if ($cartItem->id != $product->id) {
                        return false;
                    }

                    $colorId = $request->product_color ?? null;
                    $sizeId  = $request->product_size ?? null;

                    return ($cartItem->options->color_id ?? null) == $colorId
                        && ($cartItem->options->size_id ?? null) == $sizeId;
                })
                ->sum('qty');

            $totalRequested = $alreadyInCart + $requestedQty;

            // স্টকের চেয়ে বেশি চাইলে error
            if ($totalRequested > $availableStock) {
                Toastr::error(
                    'স্টকে যত আছে তার বেশি অর্ডার করা যাবে না। সর্বোচ্চ ' . $availableStock . ' টি নিতে পারবেন।',
                    'স্টক সীমা!'
                );
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'স্টক সীমা']);
                }
                return redirect()->back()->withInput();
            }
        }

        $colorId = $request->filled('product_color') ? (int) $request->product_color : null;
        $sizeId  = $request->filled('product_size') ? (int) $request->product_size : null;

        $finalPrice = $product->resolveSalePrice($requestedQty, $colorId, $sizeId);
        if ($finalPrice <= 0) {
            $finalPrice = (float) ($product->new_price ?? $product->old_price ?? 1);
        }

        $variantPrice = null;
        if ($colorId || $sizeId) {
            $vq = ProductVariantPrice::where('product_id', $product->id);
            if ($colorId && $sizeId) {
                $variantPrice = (clone $vq)->where('color_id', $colorId)->where('size_id', $sizeId)->first();
            } elseif ($colorId) {
                $variantPrice = (clone $vq)->where('color_id', $colorId)->whereNull('size_id')->first();
            } else {
                $variantPrice = (clone $vq)->where('size_id', $sizeId)->whereNull('color_id')->first();
            }
        }

        // সাইজ ও কালারের নাম (চেকআউট ও অর্ডার ডিসপ্লে এর জন্য)
        $sizeName = null;
        $colorName = null;
        if ($request->product_size) {
            $size = Size::find($request->product_size);
            $sizeName = $size ? ($size->sizeName ?? $size->size_name ?? null) : null;
        }
        if ($request->product_color) {
            $color = Color::find($request->product_color);
            $colorName = $color ? ($color->getDisplayName() ?? $color->colorName ?? $color->color_name ?? null) : null;
        }

        $existingRow = Cart::instance('shopping')->content()->first(function ($cartItem) use ($product, $colorId, $sizeId) {
            if ((int) $cartItem->id !== (int) $product->id) {
                return false;
            }
            $cartColor = $cartItem->options->color_id ?? null;
            $cartSize  = $cartItem->options->size_id ?? null;
            return (string) $cartColor === (string) ($colorId ?? '') && (string) $cartSize === (string) ($sizeId ?? '');
        });

        if ($existingRow) {
            // Buy Now or wholesale: set the qty to what was requested (do not accumulate)
            $cartQty = ($isBuyNow || $product->is_wholesale)
                ? $requestedQty
                : ((int) $existingRow->qty + $requestedQty);
            $finalPrice = $product->resolveSalePrice($cartQty, $colorId, $sizeId);
            if ($finalPrice <= 0) {
                $finalPrice = (float) ($existingRow->price ?? $product->new_price ?? 1);
            }
            Cart::instance('shopping')->update($existingRow->rowId, [
                'qty'   => $cartQty,
                'price' => $finalPrice,
            ]);
        } else {
            Cart::instance('shopping')->add([
                'id'    => $product->id,
                'name'  => $product->name,
                'qty'   => $requestedQty,
                'price' => $finalPrice,
                'options' => [
                    'color_id'         => $colorId,
                    'size_id'          => $sizeId,
                    'product_size'     => $sizeName,
                    'product_color'    => $colorName,
                    'variant_price_id' => $variantPrice->id ?? null,
                    'image'            => optional($product->image)->image,
                    'slug'             => $product->slug,
                    'purchase_price'   => $product->purchase_price ?? null,
                    'is_wholesale'     => (int) ($product->is_wholesale ?? 0),
                ],
            ]);
        }

        \App\Http\Controllers\Frontend\ShoppingController::refreshCartWholesalePrices();

        Toastr::success('Product added to cart successfully', 'Success!');

        // AJAX এর জন্য JSON রিটার্ন
        if ($request->ajax() || $request->wantsJson()) {
            $line = $existingRow
                ? Cart::instance('shopping')->get($existingRow->rowId)
                : Cart::instance('shopping')->content()->last();
            return response()->json([
                'success' => true,
                'qty'     => $line ? (int) $line->qty : $requestedQty,
                'price'   => $line ? (float) $line->price : $finalPrice,
            ]);
        }

        // order_now থাকলে checkout এ পাঠাও
        if ($request->has('order_now')) {
            return redirect()->route('customer.checkout');
        }

        return redirect()->back();
    }

    // ===========================
    // Rest of original controller methods
    // ===========================





    /** All active brands that have at least one product on sale (/brands). */
    public function brands()
    {
        $brands = Brand::where('status', 1)
            ->withCount(['products as products_count' => fn ($q) => $q->where('status', 1)->where('approval_status', 'approved')])
            ->orderBy('name')
            ->get()
            ->filter(fn ($brand) => $brand->products_count > 0)
            ->values();

        return view('frontEnd.layouts.pages.brands', compact('brands'));
    }

    /** One brand's products, with the same listing (filters, sort, cards) as the category pages. */
    public function brand($slug, Request $request)
    {
        $brand = Brand::where('slug', $slug)
            ->where('status', 1)
            ->firstOrFail();

        $brandBase = ['status' => 1, 'approval_status' => 'approved', 'brand_id' => $brand->id];

        // Sidebar attribute counts (from all of this brand's products, before filters)
        $weightCountMap = Product::where($brandBase)->whereNotNull('weight_id')
            ->select('weight_id', DB::raw('count(*) as cnt'))->groupBy('weight_id')->pluck('cnt', 'weight_id');
        $weights = ProductWeight::whereIn('id', $weightCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $lifeStageCountMap = Product::where($brandBase)->whereNotNull('life_stage_id')
            ->select('life_stage_id', DB::raw('count(*) as cnt'))->groupBy('life_stage_id')->pluck('cnt', 'life_stage_id');
        $lifeStages = ProductLifeStage::whereIn('id', $lifeStageCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $flavorCountMap = Product::where($brandBase)->whereNotNull('flavor_id')
            ->select('flavor_id', DB::raw('count(*) as cnt'))->groupBy('flavor_id')->pluck('cnt', 'flavor_id');
        $flavors = ProductFlavor::whereIn('id', $flavorCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $productCount = Product::where($brandBase)->count();
        $inStockCount = Product::where($brandBase)->where(fn ($q) => $q->where('stock', '>', 0)->orWhere('is_digital', 1))->count();

        $products = Product::where($brandBase)
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'category_id', 'subcategory_id', 'sold', 'stock', 'is_digital', 'brand_id', 'weight_id', 'life_stage_id', 'flavor_id', 'product_badge')
            ->with(['image', 'reviews', 'prosizes', 'procolors', 'category', 'subcategory', 'brand']);

        // sorting (same as category/shop)
        if ($request->sort == 1) {
            $products = $products->orderBy('created_at', 'desc');
        } elseif ($request->sort == 2) {
            $products = $products->orderBy('created_at', 'asc');
        } elseif ($request->sort == 3) {
            $products = $products->orderBy('new_price', 'desc');
        } elseif ($request->sort == 4) {
            $products = $products->orderBy('new_price', 'asc');
        } elseif ($request->sort == 5) {
            $products = $products->orderBy('name', 'asc');
        } elseif ($request->sort == 6) {
            $products = $products->orderBy('name', 'desc');
        } else {
            $products = $products->latest();
        }

        $min_price = $products->min('new_price');
        $max_price = $products->max('new_price');
        if ($request->min_price && $request->max_price) {
            $products = $products->where('new_price', '>=', $request->min_price);
            $products = $products->where('new_price', '<=', $request->max_price);
        }

        $selectedWeights = $request->input('weight', []);
        $products = $products->when($selectedWeights, fn ($q) => $q->whereIn('weight_id', $selectedWeights));

        $selectedLifeStages = $request->input('life_stage', []);
        $products = $products->when($selectedLifeStages, fn ($q) => $q->whereIn('life_stage_id', $selectedLifeStages));

        $selectedFlavors = $request->input('flavor', []);
        $products = $products->when($selectedFlavors, fn ($q) => $q->whereIn('flavor_id', $selectedFlavors));

        $products = $products->paginate(24)->withQueryString();

        // The sidebar's brand filter is pointless on a brand page
        $brands = collect();
        $brandCountMap = collect();
        $activeBrandId = null;
        $activeSubcatSlug = null;

        return view('frontEnd.layouts.pages.brand', compact(
            'brand', 'products', 'min_price', 'max_price', 'productCount', 'inStockCount',
            'brands', 'brandCountMap', 'activeBrandId', 'activeSubcatSlug',
            'weights', 'weightCountMap', 'selectedWeights',
            'lifeStages', 'lifeStageCountMap', 'selectedLifeStages',
            'flavors', 'flavorCountMap', 'selectedFlavors'
        ));
    }

    public function vendorShop($slug, Request $request)
    {
        $vendor = Vendor::where('slug', $slug)
            ->where('status', 1)
            ->where('verification_status', 'approved')
            ->firstOrFail();

        // Get vendor products
        $products = Product::where('vendor_id', $vendor->id)
            ->where('status', 1)
            ->where('approval_status', 'approved')
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'stock', 'sold')
            ->with(['image', 'reviews', 'prosizes', 'procolors']);

        // Sorting
        if ($request->sort == 1) {
            $products = $products->orderBy('created_at', 'desc');
        } elseif ($request->sort == 2) {
            $products = $products->orderBy('created_at', 'asc');
        } elseif ($request->sort == 3) {
            $products = $products->orderBy('new_price', 'desc');
        } elseif ($request->sort == 4) {
            $products = $products->orderBy('new_price', 'asc');
        } else {
            $products = $products->latest();
        }

        $products = $products->paginate(24);

        // Calculate vendor stats
        $vendorProducts = Product::where('vendor_id', $vendor->id)
            ->where('status', 1)
            ->where('approval_status', 'approved')
            ->pluck('id');

        $reviews = Review::whereIn('product_id', $vendorProducts)
            ->where('status', 'active')
            ->get();

        $vendor->total_reviews = $reviews->count();
        $vendor->average_rating = $reviews->count() > 0
            ? round($reviews->avg('ratting'), 1)
            : 0;
        $vendor->total_products = $vendorProducts->count();

        // General setting
        $generalsetting = GeneralSetting::where('status', 1)->limit(1)->first();
        $seo = DB::table('seo_settings')->first();

        return view('frontEnd.layouts.pages.vendor-shop', compact(
            'vendor',
            'products',
            'generalsetting',
            'seo'
        ));
    }

    public function storeIncompleteOrder(Request $request)
    {
        try {
            if (\Cart::instance('shopping')->count() <= 0) {
                return response()->json([
                    'status'  => 'ignore',
                    'message' => 'Empty cart',
                ]);
            }

            $validated = $request->validate([
                'name'           => 'nullable|string|max:255',
                'phone'          => 'nullable|string|max:55',
                'address'        => 'nullable|string|max:1000',
                'checkout_meta'  => 'nullable|array',
                'checkout_meta.order_note'     => 'nullable|string|max:1000',
                'checkout_meta.post_code'      => 'nullable|string|max:20',
                'checkout_meta.location_label' => 'nullable|string|max:255',
            ]);

            $phone = \App\Support\IncompleteOrderPayload::normalizePhone($validated['phone'] ?? '');
            if (strlen($phone) < 11) {
                return response()->json([
                    'status'  => 'ignore',
                    'message' => 'Phone incomplete',
                ]);
            }

            // Products, prices and discount come from the server's cart; staff turn this record into an order.
            ShoppingController::refreshCartWholesalePrices();
            $lineItems = \App\Support\IncompleteOrderPayload::fromCart();
            $input = is_array($request->input('checkout_meta')) ? $request->input('checkout_meta') : [];
            $thanaId = (int) (is_scalar($input['thana_id'] ?? null) ? $input['thana_id'] : 0);
            $subtotal = \App\Support\IncompleteOrderPayload::subtotalFromLineItems($lineItems);
            $meta = [
                'subtotal'        => $subtotal,
                'discount'        => (float) \Illuminate\Support\Facades\Session::get('discount', 0),
                'shipping_charge' => \App\Helpers\KittenPackCart::hasAllFreeDelivery() ? 0.0 : \App\Support\DeliveryLocation::chargeForThanaId($thanaId),
                'order_note'      => $input['order_note'] ?? null,
                'district_id'     => is_scalar($input['district_id'] ?? null) ? (int) $input['district_id'] : null,
                'thana_id'        => $thanaId ?: null,
                'post_code'       => $input['post_code'] ?? null,
                'location_label'  => $input['location_label'] ?? null,
            ];
            $total = $subtotal + $meta['shipping_charge'] - $meta['discount'];

            $first = $lineItems[0] ?? [];

            $incomplete = IncompleteOrder::updateOrCreate(
                ['phone' => $phone],
                [
                    'name'          => $validated['name'] ?? null,
                    'address'       => $validated['address'] ?? null,
                    'items'         => \App\Support\IncompleteOrderPayload::pack($lineItems, $meta),
                    'product_image' => $first['image'] ?? null,
                    'product_link'  => $first['link'] ?? null,
                    'total_amount'  => max(0, $total),
                ]
            );

            return response()->json([
                'status'  => 'success',
                'message' => 'Incomplete order saved.',
                'data'    => ['id' => $incomplete->id],
            ]);
        } catch (\Throwable $e) {
            \Log::error('Incomplete order save failed: '.$e->getMessage());

            return response()->json([
                'status'  => 'error',
                'message' => 'Failed to save incomplete order: '.$e->getMessage(),
            ], 500);
        }
    }

    public function hotdeals(Request $request)
    {
        $hotDealBase = ['status' => 1, 'approval_status' => 'approved', 'topsale' => 1];

        // Keep sidebar options and counts scoped to Hot Deals products.
        $brandCountMap = Product::where($hotDealBase)->whereNotNull('brand_id')
            ->select('brand_id', DB::raw('count(*) as cnt'))->groupBy('brand_id')->pluck('cnt', 'brand_id');
        $brands = Brand::whereIn('id', $brandCountMap->keys())->orderBy('name')->get();

        $weightCountMap = Product::where($hotDealBase)->whereNotNull('weight_id')
            ->select('weight_id', DB::raw('count(*) as cnt'))->groupBy('weight_id')->pluck('cnt', 'weight_id');
        $weights = ProductWeight::whereIn('id', $weightCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $lifeStageCountMap = Product::where($hotDealBase)->whereNotNull('life_stage_id')
            ->select('life_stage_id', DB::raw('count(*) as cnt'))->groupBy('life_stage_id')->pluck('cnt', 'life_stage_id');
        $lifeStages = ProductLifeStage::whereIn('id', $lifeStageCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $flavorCountMap = Product::where($hotDealBase)->whereNotNull('flavor_id')
            ->select('flavor_id', DB::raw('count(*) as cnt'))->groupBy('flavor_id')->pluck('cnt', 'flavor_id');
        $flavors = ProductFlavor::whereIn('id', $flavorCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $products = Product::where($hotDealBase)
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'category_id', 'sold', 'stock', 'brand_id', 'weight_id', 'life_stage_id', 'flavor_id', 'product_badge')
            ->with(['image', 'reviews', 'prosizes', 'procolors', 'category', 'brand']);

        if ($request->sort == 1) {
            $products = $products->orderBy('created_at', 'desc');
        } elseif ($request->sort == 2) {
            $products = $products->orderBy('created_at', 'asc');
        } elseif ($request->sort == 3) {
            $products = $products->orderBy('new_price', 'desc');
        } elseif ($request->sort == 4) {
            $products = $products->orderBy('new_price', 'asc');
        } elseif ($request->sort == 5) {
            $products = $products->orderBy('name', 'asc');
        } elseif ($request->sort == 6) {
            $products = $products->orderBy('name', 'desc');
        } else {
            $products = $products->latest();
        }

        $min_price = $products->min('new_price');
        $max_price = $products->max('new_price');
        if ($request->min_price && $request->max_price) {
            $products = $products->where('new_price', '>=', $request->min_price);
            $products = $products->where('new_price', '<=', $request->max_price);
        }

        $activeBrandId = $request->input('brand');
        if ($activeBrandId) {
            $products = $products->where('brand_id', $activeBrandId);
        }

        $selectedWeights = $request->input('weight', []);
        $products = $products->when($selectedWeights, fn($q) => $q->whereIn('weight_id', $selectedWeights));

        $selectedLifeStages = $request->input('life_stage', []);
        $products = $products->when($selectedLifeStages, fn($q) => $q->whereIn('life_stage_id', $selectedLifeStages));

        $selectedFlavors = $request->input('flavor', []);
        $products = $products->when($selectedFlavors, fn($q) => $q->whereIn('flavor_id', $selectedFlavors));

        $products = $products->paginate(24)->withQueryString();

        return view('frontEnd.layouts.pages.shop', compact(
            'products', 'min_price', 'max_price',
            'brands', 'brandCountMap', 'activeBrandId',
            'weights', 'weightCountMap', 'selectedWeights',
            'lifeStages', 'lifeStageCountMap', 'selectedLifeStages',
            'flavors', 'flavorCountMap', 'selectedFlavors'
        ))->with([
            'listingPageTitle' => 'Hot Deals',
            'listingMetaDescription' => 'Browse the latest hot deals and discounted products.',
            'listingBreadcrumb' => 'Hot Deals',
            'filterBaseUrl' => route('hotdeals'),
            'listingAnalyticsName' => 'Hot Deals',
            'listingAnalyticsSlug' => 'hot-deals',
            'listingFacebookEvent' => 'ViewHotDeals',
        ]);
    }

    public function sellers(Request $request)
    {
        $generalSetting = GeneralSetting::where('status', 1)->first();
        if (!$generalSetting || ($generalSetting->vendor_enabled ?? 1) != 1) {
            abort(404);
        }

        // Get all active and verified vendors
        $vendors = Vendor::where('status', 1)
            ->where('verification_status', 'approved')
            ->select('id', 'shop_name', 'slug', 'logo', 'banner', 'status', 'verification_status')
            ->withCount(['products' => function($query) {
                $query->where('status', 1)->where('approval_status', 'approved');
            }])
            ->having('products_count', '>', 0) // Only show vendors with at least one approved product
            ->orderBy('id', 'DESC');

        // Search functionality
        if ($request->keyword) {
            $vendors->where('shop_name', 'like', '%' . $request->keyword . '%');
        }

        $vendors = $vendors->paginate(24);

        // Calculate average rating for each vendor
        foreach ($vendors as $vendor) {
            $vendorProducts = Product::where('vendor_id', $vendor->id)
                ->where('status', 1)
                ->where('approval_status', 'approved')
                ->pluck('id');

            $reviews = Review::whereIn('product_id', $vendorProducts)
                ->where('status', 'active')
                ->get();

            $vendor->total_reviews = $reviews->count();
            $vendor->average_rating = $reviews->count() > 0
                ? round($reviews->avg('ratting'), 1)
                : 0;
        }

        // General setting
        $generalsetting = GeneralSetting::where('status', 1)->limit(1)->first();
        $seo = DB::table('seo_settings')->first();

        return view('frontEnd.layouts.pages.sellers', compact(
            'vendors',
            'generalsetting',
            'seo'
        ));
    }

    public function shop(Request $request)
    {
        // Same listing implementation as category(), minus the category scope.
        $shopBase = ['status' => 1, 'approval_status' => 'approved'];

        // Attribute counts for sidebar (all active products, before other filters)
        $brandCountMap = Product::where($shopBase)->whereNotNull('brand_id')
            ->select('brand_id', DB::raw('count(*) as cnt'))->groupBy('brand_id')->pluck('cnt', 'brand_id');
        $brands = Brand::whereIn('id', $brandCountMap->keys())->orderBy('name')->get();

        $weightCountMap = Product::where($shopBase)->whereNotNull('weight_id')
            ->select('weight_id', DB::raw('count(*) as cnt'))->groupBy('weight_id')->pluck('cnt', 'weight_id');
        $weights = ProductWeight::whereIn('id', $weightCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $lifeStageCountMap = Product::where($shopBase)->whereNotNull('life_stage_id')
            ->select('life_stage_id', DB::raw('count(*) as cnt'))->groupBy('life_stage_id')->pluck('cnt', 'life_stage_id');
        $lifeStages = ProductLifeStage::whereIn('id', $lifeStageCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $flavorCountMap = Product::where($shopBase)->whereNotNull('flavor_id')
            ->select('flavor_id', DB::raw('count(*) as cnt'))->groupBy('flavor_id')->pluck('cnt', 'flavor_id');
        $flavors = ProductFlavor::whereIn('id', $flavorCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $products = Product::where($shopBase)
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'category_id', 'sold', 'stock', 'is_digital', 'brand_id', 'weight_id', 'life_stage_id', 'flavor_id', 'product_badge')
            ->with(['image', 'reviews', 'prosizes', 'procolors', 'category', 'brand']);

        if ($request->sort == 1) {
            $products = $products->orderBy('created_at', 'desc');
        } elseif ($request->sort == 2) {
            $products = $products->orderBy('created_at', 'asc');
        } elseif ($request->sort == 3) {
            $products = $products->orderBy('new_price', 'desc');
        } elseif ($request->sort == 4) {
            $products = $products->orderBy('new_price', 'asc');
        } elseif ($request->sort == 5) {
            $products = $products->orderBy('name', 'asc');
        } elseif ($request->sort == 6) {
            $products = $products->orderBy('name', 'desc');
        } else {
            $products = $products->latest();
        }

        $min_price = $products->min('new_price');
        $max_price = $products->max('new_price');
        if ($request->min_price && $request->max_price) {
            $products = $products->where('new_price', '>=', $request->min_price);
            $products = $products->where('new_price', '<=', $request->max_price);
        }

        // Brand filter (link-based, single ID)
        $activeBrandId = $request->input('brand');
        if ($activeBrandId) {
            $products = $products->where('brand_id', $activeBrandId);
        }

        // Attribute filters (checkboxes)
        $selectedWeights = $request->input('weight', []);
        $products = $products->when($selectedWeights, fn($q) => $q->whereIn('weight_id', $selectedWeights));

        $selectedLifeStages = $request->input('life_stage', []);
        $products = $products->when($selectedLifeStages, fn($q) => $q->whereIn('life_stage_id', $selectedLifeStages));

        $selectedFlavors = $request->input('flavor', []);
        $products = $products->when($selectedFlavors, fn($q) => $q->whereIn('flavor_id', $selectedFlavors));

        $products = $products->paginate(24)->withQueryString();
        return view('frontEnd.layouts.pages.shop', compact(
            'products', 'min_price', 'max_price',
            'brands', 'brandCountMap', 'activeBrandId',
            'weights', 'weightCountMap', 'selectedWeights',
            'lifeStages', 'lifeStageCountMap', 'selectedLifeStages',
            'flavors', 'flavorCountMap', 'selectedFlavors'
        ));
    }




    public function flashsales(Request $request)
    {
        $products = Product::where(['status' => 1, 'approval_status' => 'approved', 'flashsale' => 1])
            ->select('id', 'name', 'slug', 'new_price', 'old_price','stock');

        if ($request->sort == 1) {
            $products = $products->orderBy('created_at', 'desc');
        } elseif ($request->sort == 2) {
            $products = $products->orderBy('created_at', 'asc');
        } elseif ($request->sort == 3) {
            $products = $products->orderBy('new_price', 'desc');
        } elseif ($request->sort == 4) {
            $products = $products->orderBy('new_price', 'asc');
        } elseif ($request->sort == 5) {
            $products = $products->orderBy('name', 'asc');
        } elseif ($request->sort == 6) {
            $products = $products->orderBy('name', 'desc');
        } else {
            $products = $products->latest();
        }

        $min_price = $products->min('new_price');
        $max_price = $products->max('new_price');
        if($request->min_price && $request->max_price){
            $products = $products->where('new_price','>=',$request->min_price);
            $products = $products->where('new_price','<=',$request->max_price);
        }
        $products = $products->paginate(36);
        return view('frontEnd.layouts.pages.flashsales', compact('products'));
    }

    public function category($slug, Request $request)
    {
        $soldShow = $request->sold == 'show' ? true : false;
        $category = Category::where(['slug' => $slug, 'status' => 1])->firstOrFail();

        $subcategories = Subcategory::where('category_id', $category->id)
            ->where('status', 1)
            ->displayOrdered()
            ->get();

        // Attribute counts for sidebar (all from current category, before other filters)
        $catBase = ['status' => 1, 'approval_status' => 'approved', 'category_id' => $category->id];

        $brandCountMap = Product::where($catBase)->whereNotNull('brand_id')
            ->select('brand_id', DB::raw('count(*) as cnt'))->groupBy('brand_id')->pluck('cnt', 'brand_id');
        $brands = Brand::whereIn('id', $brandCountMap->keys())->orderBy('name')->get();

        $weightCountMap = Product::where($catBase)->whereNotNull('weight_id')
            ->select('weight_id', DB::raw('count(*) as cnt'))->groupBy('weight_id')->pluck('cnt', 'weight_id');
        $weights = ProductWeight::whereIn('id', $weightCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $lifeStageCountMap = Product::where($catBase)->whereNotNull('life_stage_id')
            ->select('life_stage_id', DB::raw('count(*) as cnt'))->groupBy('life_stage_id')->pluck('cnt', 'life_stage_id');
        $lifeStages = ProductLifeStage::whereIn('id', $lifeStageCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $flavorCountMap = Product::where($catBase)->whereNotNull('flavor_id')
            ->select('flavor_id', DB::raw('count(*) as cnt'))->groupBy('flavor_id')->pluck('cnt', 'flavor_id');
        $flavors = ProductFlavor::whereIn('id', $flavorCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $products = Product::where($catBase)
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'category_id', 'subcategory_id', 'sold', 'stock', 'is_digital', 'brand_id', 'weight_id', 'life_stage_id', 'flavor_id', 'product_badge')
            ->with(['image', 'reviews', 'prosizes', 'procolors', 'category', 'subcategory', 'brand']);

        if ($request->sort == 1) {
            $products = $products->orderBy('created_at', 'desc');
        } elseif ($request->sort == 2) {
            $products = $products->orderBy('created_at', 'asc');
        } elseif ($request->sort == 3) {
            $products = $products->orderBy('new_price', 'desc');
        } elseif ($request->sort == 4) {
            $products = $products->orderBy('new_price', 'asc');
        } elseif ($request->sort == 5) {
            $products = $products->orderBy('name', 'asc');
        } elseif ($request->sort == 6) {
            $products = $products->orderBy('name', 'desc');
        } else {
            $products = $products->latest();
        }

        $min_price = $products->min('new_price');
        $max_price = $products->max('new_price');
        if ($request->min_price && $request->max_price) {
            $products = $products->where('new_price', '>=', $request->min_price);
            $products = $products->where('new_price', '<=', $request->max_price);
        }

        // Subcategory filter via single slug from top cards
        $activeSubcatSlug = $request->input('subcategory');
        if ($activeSubcatSlug) {
            $activeSubcat = $subcategories->firstWhere('slug', $activeSubcatSlug);
            if ($activeSubcat) {
                $products = $products->where('subcategory_id', $activeSubcat->id);
            }
        }

        // Brand filter (link-based, single ID)
        $activeBrandId = $request->input('brand');
        if ($activeBrandId) {
            $products = $products->where('brand_id', $activeBrandId);
        }

        // Attribute filters (checkboxes)
        $selectedWeights = $request->input('weight', []);
        $products = $products->when($selectedWeights, fn($q) => $q->whereIn('weight_id', $selectedWeights));

        $selectedLifeStages = $request->input('life_stage', []);
        $products = $products->when($selectedLifeStages, fn($q) => $q->whereIn('life_stage_id', $selectedLifeStages));

        $selectedFlavors = $request->input('flavor', []);
        $products = $products->when($selectedFlavors, fn($q) => $q->whereIn('flavor_id', $selectedFlavors));

        $products = $products->paginate(24)->withQueryString();
        return view('frontEnd.layouts.pages.category', compact(
            'category', 'products', 'subcategories', 'min_price', 'max_price', 'soldShow',
            'brands', 'brandCountMap', 'activeSubcatSlug', 'activeBrandId',
            'weights', 'weightCountMap', 'selectedWeights',
            'lifeStages', 'lifeStageCountMap', 'selectedLifeStages',
            'flavors', 'flavorCountMap', 'selectedFlavors'
        ));
    }

    public function subcategory($slug, Request $request)
    {
        $soldShow    = $request->sold == 'show' ? true : false;
        $subcategory = Subcategory::where(['slug' => $slug, 'status' => 1])->firstOrFail();
        $category    = Category::find($subcategory->category_id);

        // Sibling subcategories (same parent, excluding current) for top cards
        $siblings = Subcategory::where('category_id', $subcategory->category_id)
            ->where('status', 1)
            ->displayOrdered()
            ->get();

        // Base scope: products in this subcategory only
        $subBase = ['status' => 1, 'approval_status' => 'approved', 'subcategory_id' => $subcategory->id];

        // Filter counts (computed from base scope, before filters)
        $brandCountMap = Product::where($subBase)->whereNotNull('brand_id')
            ->select('brand_id', DB::raw('count(*) as cnt'))->groupBy('brand_id')->pluck('cnt', 'brand_id');
        $brands = Brand::whereIn('id', $brandCountMap->keys())->orderBy('name')->get();

        $weightCountMap = Product::where($subBase)->whereNotNull('weight_id')
            ->select('weight_id', DB::raw('count(*) as cnt'))->groupBy('weight_id')->pluck('cnt', 'weight_id');
        $weights = ProductWeight::whereIn('id', $weightCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $lifeStageCountMap = Product::where($subBase)->whereNotNull('life_stage_id')
            ->select('life_stage_id', DB::raw('count(*) as cnt'))->groupBy('life_stage_id')->pluck('cnt', 'life_stage_id');
        $lifeStages = ProductLifeStage::whereIn('id', $lifeStageCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        $flavorCountMap = Product::where($subBase)->whereNotNull('flavor_id')
            ->select('flavor_id', DB::raw('count(*) as cnt'))->groupBy('flavor_id')->pluck('cnt', 'flavor_id');
        $flavors = ProductFlavor::whereIn('id', $flavorCountMap->keys())->orderBy('sort_order')->orderBy('name')->get();

        // Build product query
        $products = Product::where($subBase)
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'category_id', 'subcategory_id',
                     'sold', 'stock', 'is_digital', 'brand_id', 'weight_id', 'life_stage_id', 'flavor_id', 'product_badge')
            ->with(['image', 'reviews', 'prosizes', 'procolors', 'category', 'subcategory', 'brand']);

        // Sort
        if ($request->sort == 2) {
            $products = $products->orderBy('created_at', 'asc');
        } elseif ($request->sort == 3) {
            $products = $products->orderBy('new_price', 'desc');
        } elseif ($request->sort == 4) {
            $products = $products->orderBy('new_price', 'asc');
        } elseif ($request->sort == 5) {
            $products = $products->orderBy('name', 'asc');
        } elseif ($request->sort == 6) {
            $products = $products->orderBy('name', 'desc');
        } else {
            $products = $products->latest();
        }

        $min_price = $products->min('new_price');
        $max_price = $products->max('new_price');
        if ($request->min_price && $request->max_price) {
            $products = $products->where('new_price', '>=', $request->min_price)
                                 ->where('new_price', '<=', $request->max_price);
        }

        // Brand filter (single link-based)
        $activeBrandId = $request->input('brand');
        if ($activeBrandId) $products = $products->where('brand_id', $activeBrandId);

        // Checkbox filters
        $selectedWeights = $request->input('weight', []);
        $products = $products->when($selectedWeights, fn($q) => $q->whereIn('weight_id', $selectedWeights));

        $selectedLifeStages = $request->input('life_stage', []);
        $products = $products->when($selectedLifeStages, fn($q) => $q->whereIn('life_stage_id', $selectedLifeStages));

        $selectedFlavors = $request->input('flavor', []);
        $products = $products->when($selectedFlavors, fn($q) => $q->whereIn('flavor_id', $selectedFlavors));

        $products = $products->paginate(24)->withQueryString();

        return view('frontEnd.layouts.pages.subcategory', compact(
            'subcategory', 'category', 'siblings', 'products',
            'min_price', 'max_price', 'soldShow',
            'brands', 'brandCountMap', 'activeBrandId',
            'weights', 'weightCountMap', 'selectedWeights',
            'lifeStages', 'lifeStageCountMap', 'selectedLifeStages',
            'flavors', 'flavorCountMap', 'selectedFlavors'
        ));
    }

    public function products($slug, Request $request)
    {
        $soldShow = $request->sold=='show'?true:false;
        $childcategory = Childcategory::where(['slug' => $slug, 'status' => 1])->firstOrFail();
        $childcategories = Childcategory::where('subcategory_id', $childcategory->subcategory_id)->get();
        $products = Product::where(['status' => 1, 'approval_status' => 'approved', 'childcategory_id' => $childcategory->id])->with('category')
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'category_id', 'subcategory_id', 'childcategory_id','sold','stock');

        if ($request->sort == 1) {
            $products = $products->orderBy('created_at', 'desc');
        } elseif ($request->sort == 2) {
            $products = $products->orderBy('created_at', 'asc');
        } elseif ($request->sort == 3) {
            $products = $products->orderBy('new_price', 'desc');
        } elseif ($request->sort == 4) {
            $products = $products->orderBy('new_price', 'asc');
        } elseif ($request->sort == 5) {
            $products = $products->orderBy('name', 'asc');
        } elseif ($request->sort == 6) {
            $products = $products->orderBy('name', 'desc');
        } else {
            $products = $products->latest();
        }

        $min_price = $products->min('new_price');
        $max_price = $products->max('new_price');
        if($request->min_price && $request->max_price){
            $products = $products->where('new_price','>=',$request->min_price);
            $products = $products->where('new_price','<=',$request->max_price);
        }

        $products = $products->paginate(24)->withQueryString();
        $impproducts = Product::where(['status' => 1, 'approval_status' => 'approved', 'topsale' => 1])
            ->with('image')
            ->limit(6)
            ->select('id', 'name', 'slug','stock')
            ->get();

        return view('frontEnd.layouts.pages.childcategory', compact('childcategory', 'products', 'impproducts', 'min_price', 'max_price', 'childcategories','soldShow'));
    }

    public function details($slug)
    {
        // An old slug (renamed / cleaned product) answers with a 301 to the current URL.
        if (!Product::where('slug', $slug)->exists()) {
            $moved = rescue(fn () => \App\Models\ProductSlugRedirect::where('old_slug', $slug)->with('product:id,slug')->first(), null, false);
            if ($moved && $moved->product && $moved->product->slug !== $slug) {
                return redirect()->route('product', $moved->product->slug, 301);
            }
        }

        $cacheKey = 'product_details_' . $slug;
        $details = Cache::remember($cacheKey, 600, function () use ($slug) {
            return Product::where(['slug' => $slug, 'status' => 1, 'approval_status' => 'approved'])
                ->with([
                    'image',
                    'images',
                    'category',
                    'subcategory',
                    'childcategory',
                    'brand',
                    'variantPrices.color',
                    'variantPrices.size',
                    'wholesalePrices',
                    'weight'
                ])
                ->firstOrFail();
        });

        // Related products: limit 12, exclude current, eager load to avoid N+1
        $products = Product::where('category_id', $details->category_id)
            ->where('id', '!=', $details->id)
            ->where(['status' => 1, 'approval_status' => 'approved'])
            ->with(['image', 'category', 'brand', 'reviews', 'prosizes', 'procolors'])
            ->select('id', 'name', 'slug', 'new_price', 'old_price', 'stock', 'category_id', 'brand_id', 'pro_unit', 'product_badge')
            ->limit(12)
            ->get();

        $shippingcharge = Cache::remember('shipping_charges_active', 300, fn() => ShippingCharge::where('status', 1)->get());
        $reviews = Review::where('product_id', $details->id)
            ->where('status', 'active')
            ->latest()
            ->limit(50)
            ->get();

        return view('frontEnd.layouts.pages.details', compact(
            'details',
            'products',
            'shippingcharge',
            'reviews'
        ));
    }

    public function quickview(Request $request)
    {
        $data['data'] = Product::where(['id' => $request->id, 'status' => 1, 'approval_status' => 'approved'])
            ->with('images')
            ->withCount('reviews')
            ->first();

        $data = view('frontEnd.layouts.ajax.quickview', $data)->render();
        if ($data != '') {
            echo $data;
        }
    }

    /** Header search-as-you-type dropdown: the best few products and packs. */
    public function livesearch(Request $request, ProductSearchService $search)
    {
        $keyword = trim((string) $request->keyword);
        $products = [];
        $packs = collect();

        if ($keyword !== '') {
            $result = $search->search($keyword, $request->integer('category') ?: null, 8);
            $packs = $result['packs']->take(3);
            $products = Product::select('id', 'name', 'slug', 'new_price', 'old_price', 'stock', 'is_digital')
                ->whereIn('id', $result['product_ids'])
                ->with('image')
                ->get()
                ->sortBy(fn ($product) => array_search($product->id, $result['product_ids']))
                ->values();
        }

        return view('frontEnd.layouts.ajax.search', compact('products', 'packs', 'keyword'));
    }

    public function search(Request $request, ProductSearchService $search)
    {
        $keyword = trim((string) $request->keyword);
        $categoryId = $request->integer('category') ?: null;
        $packs = collect();

        $products = Product::select(
                'id', 'name', 'slug', 'new_price', 'old_price', 'category_id', 'subcategory_id',
                'sold', 'stock', 'is_digital', 'product_badge'
            )
            ->where('status', 1)
            ->where('approval_status', 'approved')
            ->with(['image', 'reviews', 'prosizes', 'procolors', 'category', 'subcategory']);

        if ($keyword !== '') {
            $result = $search->search($keyword, $categoryId);
            $ids = $result['product_ids'];
            $packs = $result['packs'];
            $products->whereIn('id', $ids);

            // Default order is relevance; the sort dropdown still overrides it.
            if (!in_array((int) $request->sort, [1, 2, 3, 4, 5, 6], true)) {
                $page = LengthAwarePaginator::resolveCurrentPage();
                $pageIds = array_slice($ids, ($page - 1) * 24, 24);
                $items = (clone $products)->whereIn('id', $pageIds)->get()
                    ->sortBy(fn ($product) => array_search($product->id, $pageIds))
                    ->values();

                $products = (new LengthAwarePaginator($items, count($ids), 24, $page, [
                    'path' => $request->url(),
                ]))->withQueryString();

                return $this->searchResults($request, $search, $products, $packs, $keyword);
            }
        } elseif ($categoryId) {
            $products->where('category_id', $categoryId);
        }

        if ($request->sort == 2) {
            $products->orderBy('created_at', 'asc');
        } elseif ($request->sort == 3) {
            $products->orderBy('new_price', 'desc');
        } elseif ($request->sort == 4) {
            $products->orderBy('new_price', 'asc');
        } elseif ($request->sort == 5) {
            $products->orderBy('name', 'asc');
        } elseif ($request->sort == 6) {
            $products->orderBy('name', 'desc');
        } else {
            $products->latest();
        }

        $products = $products->paginate(24)->withQueryString();

        return $this->searchResults($request, $search, $products, $packs, $keyword);
    }

    /**
     * Render the search page. A keyword that found nothing is logged for admins and gets
     * a "did you mean" plus popular categories instead of a bare empty page.
     */
    private function searchResults(Request $request, ProductSearchService $search, $products, $packs, string $keyword)
    {
        $suggestion = null;
        $popularCategories = collect();

        if ($keyword !== '' && $products->total() === 0 && $packs->isEmpty()) {
            if ($products->currentPage() === 1) {
                SearchMiss::record($keyword);
            }
            $suggestion = $search->suggest($keyword);
            $popularCategories = Category::select('id', 'name', 'slug')
                ->where('status', 1)
                ->where('parent_id', 0)
                ->withCount(['homeproducts as active_products_count' => fn ($query) => $query
                    ->where('status', 1)
                    ->where('approval_status', 'approved')])
                ->having('active_products_count', '>', 0)
                ->orderByDesc('active_products_count')
                ->limit(6)
                ->get();
        }

        // Packs link to their own page, so they are only shown alongside the first page of products.
        if ($products->currentPage() > 1) {
            $packs = collect();
        }

        return view('frontEnd.layouts.pages.search', compact('products', 'packs', 'keyword', 'suggestion', 'popularCategories'));
    }

    public function shipping_charge(Request $request)
    {
        $hasAllFreeDelivery = \App\Helpers\KittenPackCart::hasAllFreeDelivery();

        if ($hasAllFreeDelivery || $request->id == 'free_delivery') {
            Session::put('shipping', 0);
            Session::put('shipping_thana_id', null);

            return $request->boolean('campaign')
                ? view('frontEnd.layouts.ajax.campaign-cart-table')
                : view('frontEnd.layouts.ajax.cart');
        }

        $thana = DeliveryThana::query()->whereKey($request->id)->where('status', 1)->first();
        if ($thana) {
            Session::put('shipping', (float) $thana->delivery_charge);
            Session::put('shipping_thana_id', $thana->id);
        } else {
            Session::put('shipping', 0);
            Session::put('shipping_thana_id', null);
        }

        return $request->boolean('campaign')
            ? view('frontEnd.layouts.ajax.campaign-cart-table')
            : view('frontEnd.layouts.ajax.cart');
    }

    public function contact()
    {
        $contact = Contact::where('status', 1)->first();
        $cmnmenu = CreatePage::where('status', 1)->get();

        return view('frontEnd.layouts.pages.contact', compact('contact', 'cmnmenu'));
    }

    public function contactStore(Request $request)
    {
        $request->validate([
            'name'    => 'required|string|max:255',
            'phone'   => 'required|numeric',
            'email'   => 'required|email|max:255',
            'subject' => 'required|string|max:255',
            'message' => 'required|string',
        ]);

        \App\Models\Contact::create([
            'name'    => $request->name,
            'mobile'  => $request->phone,
            'email'   => $request->email,
            'subject' => $request->subject,
            'message' => $request->message,
        ]);

        $adminEmail = 'admin@example.com';
        try {
            \Mail::to($adminEmail)->send(new \App\Mail\ContactMail($request->all()));
        } catch (\Exception $e) {
            \Log::error('Email send failed: ' . $e->getMessage());
        }

        Toastr::success('✅ আপনার বার্তাটি সফলভাবে পাঠানো হয়েছে!', 'Success');
        return back();
    }

    public function page($slug)
    {
        $page = CreatePage::where('slug', $slug)->firstOrFail();
        $cmnmenu = CreatePage::where('status', 1)->get();

        return view('frontEnd.layouts.pages.page', compact('page', 'cmnmenu'));
    }

    public function districts(Request $request)
    {
        $areas = District::where(['district' => $request->id])->pluck('area_name', 'id');
        return response()->json($areas);
    }

    public function campaign($slug)
    {
        $campaign_data = Campaign::where('slug', $slug)->with('images')->firstOrFail();

        $products = Product::query()
            ->where(function ($q) use ($campaign_data) {
                $q->whereIn('id', function ($query) use ($campaign_data) {
                    $query->select('product_id')
                        ->from('campaign_product')
                        ->where('campaign_id', $campaign_data->id);
                })->orWhere('id', $campaign_data->product_id);
            })
            ->where('status', 1)
            ->where('approval_status', 'approved')
            ->with(['image', 'colors', 'sizes', 'variantPrices.color', 'variantPrices.size', 'wholesalePrices'])
            ->get();

        foreach ($products as $p) {
            if (!$p->relationLoaded('variantPrices') || $p->variantPrices->isEmpty()) {
                $p->load(['variantPrices.color', 'variantPrices.size']);
            }
        }

        // প্রোডাক্ট ডিটেইলস পেজের মতোই variantPrices থেকে কালার/সাইজ (ল্যান্ডিং পেজ JS)
        $campaignVariants = [];
        foreach ($products as $p) {
            $productColors = $p->variantPrices->pluck('color')->unique('id')->filter()->values();
            $productSizes  = $p->variantPrices->pluck('size')->unique('id')->filter()->values();

            if ($productColors->isEmpty() && $productSizes->isEmpty()) {
                $productColors = $p->colors;
                $productSizes  = $p->sizes;
            }

            $campaignVariants[(string) $p->id] = [
                'colors' => $productColors->map(function ($c) {
                    $label = $c->getDisplayName() ?? $c->colorName ?? $c->color_name ?? null;
                    if (empty($label) && !empty($c->color)) {
                        $label = $c->color;
                    }
                    return [
                        'id'   => (int) $c->id,
                        'name' => $label ?: ('Color #' . $c->id),
                        'hex'  => $c->color ?? null,
                    ];
                })->filter(fn ($item) => !empty($item['id']))->values()->all(),
                'sizes' => $productSizes->map(function ($s) {
                    $label = $s->sizeName ?? $s->size_name ?? $s->name ?? null;
                    return [
                        'id'   => (int) $s->id,
                        'name' => $label ?: ('Size #' . $s->id),
                    ];
                })->filter(fn ($item) => !empty($item['id']))->values()->all(),
            ];
        }

        Cart::instance('shopping')->destroy();
        $product = $products->first();
        if ($product) {
            ShoppingController::setCampaignCartProduct($product, null, null);
        }

        $shippingcharge = ShippingCharge::where('status', 1)->get();
        $select_charge  = ShippingCharge::where('status', 1)->first();
        if ($select_charge) {
            Session::put('shipping', $select_charge->amount);
        }

        // Facebook CAPI ViewContent — server-side, event_id দিয়ে Pixel-এর সাথে deduplicate হবে
        $fb_view_content_event_id = 'vc_camp' . $campaign_data->id . '_' . time();
        try {
            $capiUserData = [
                'client_ip_address' => request()->ip(),
                'client_user_agent' => request()->userAgent(),
            ];
            if (isset($_COOKIE['_fbp'])) $capiUserData['fbp'] = $_COOKIE['_fbp'];
            if (isset($_COOKIE['_fbc'])) $capiUserData['fbc'] = $_COOKIE['_fbc'];
            app(\App\Services\FacebookCapiService::class)->sendViewContent([
                'content_name' => strip_tags($campaign_data->name),
                'content_ids'  => $products->pluck('id')->map(function($id) { return (string)$id; })->values()->toArray(),
                'content_type' => 'product',
                'value'        => (float) (optional($products->first())->new_price ?? 0),
                'currency'     => 'BDT',
                'num_items'    => $products->count(),
            ], $capiUserData, [
                'event_id'        => $fb_view_content_event_id,
                'event_source_url' => request()->fullUrl(),
            ]);
        } catch (\Throwable $e) {
            // Silently fail — page load block করবে না
        }

        // Page builder দিয়ে ডিজাইন করা থাকলে আলাদা ভিউ
        if (!empty($campaign_data->page_html)) {
            return view('frontEnd.layouts.pages.campaign.campaign-builder', compact('campaign_data', 'products', 'shippingcharge', 'fb_view_content_event_id', 'campaignVariants'));
        }

        return view('frontEnd.layouts.pages.campaign.campaign', compact('campaign_data', 'products', 'shippingcharge', 'fb_view_content_event_id', 'campaignVariants'));
    }



    public function offers()
    {
        return view('frontEnd.layouts.pages.offers');
    }

    // ===========================
    // Kitten Packs landing page
    // ===========================
    public function kittenPacks()
    {
        $packs = KittenPack::active()
            ->ordered()
            ->with(['items.product'])
            ->get();

        // Curated add-ons first; if none have been picked yet, fall back to recent
        // active products so the "Add to Your Kit" row is not empty on a fresh install.
        $addonIds = KittenPackAddon::orderBy('sort_order')->orderBy('id')->pluck('product_id');

        $addonQuery = Product::where('status', 1)
            ->where('approval_status', 'approved')
            ->with(['prosizes', 'procolors', 'image', 'reviews', 'category', 'subcategory']);

        if ($addonIds->isNotEmpty()) {
            $addons = $addonQuery->whereIn('id', $addonIds)
                ->get()
                ->sortBy(fn ($product) => $addonIds->search($product->id))
                ->values();
        } else {
            $addons = $addonQuery->latest('id')->limit(4)->get();
        }

        return view('frontEnd.layouts.pages.kitten-packs', compact('packs', 'addons'));
    }

    /**
     * Add a kitten pack to the cart as ONE line (pack name + pack price) — the pack
     * counterpart of cartStore(): same order limit, stock messages, JSON for the AJAX
     * cart button and order_now → checkout. Stock itself is reserved at order placement.
     */
    public function kittenPackCart(Request $request, $id)
    {
        $request->validate(['qty' => 'nullable|integer|min:1']);

        $pack = KittenPack::active()->with('items.product')->findOrFail($id);
        $wantsJson = $request->ajax() || $request->wantsJson();

        // Same dynamic order limit as cartStore(), counted per pack.
        $setting    = GeneralSetting::select('order_limit_time', 'order_limit_qty')->first();
        $limitHours = $setting->order_limit_time ?? 48;
        $limitQty   = $setting->order_limit_qty ?? 2;

        $orderCount = DB::table('orders')
            ->join('order_details', 'orders.id', '=', 'order_details.order_id')
            ->where('order_details.kitten_pack_id', $pack->id)
            ->where('orders.created_at', '>=', Carbon::now()->subHours($limitHours))
            ->when(
                Auth::guard('customer')->check(),
                fn ($q) => $q->where('orders.customer_id', Auth::guard('customer')->id()),
                fn ($q) => $q->where('orders.ip_address', $request->ip())
            )
            ->count();

        if ($orderCount >= $limitQty) {
            if ($wantsJson) {
                return response()->json(['success' => false, 'message' => 'Order limit exceeded']);
            }
            return redirect()->back()->with('show_order_limit_modal', true);
        }

        $isBuyNow     = $request->has('order_now');
        $requestedQty = max(1, (int) ($request->qty ?? 1));
        $available    = $pack->available_stock;

        if ($available <= 0) {
            Toastr::error('এই প্যাকটি বর্তমানে স্টক আউট, অর্ডার করা যাবে না।', 'স্টক আউট!');
            if ($wantsJson) {
                return response()->json(['success' => false, 'message' => 'স্টক আউট']);
            }
            return redirect()->back();
        }

        // Buy Now replaces the qty, so what is already in the cart does not count.
        $existing = KittenPackCart::findRow($pack);
        $totalRequested = ($isBuyNow || !$existing ? 0 : (int) $existing->qty) + $requestedQty;

        if ($totalRequested > $available) {
            Toastr::error(
                'স্টকে যত আছে তার বেশি অর্ডার করা যাবে না। সর্বোচ্চ ' . $available . ' টি নিতে পারবেন।',
                'স্টক সীমা!'
            );
            if ($wantsJson) {
                return response()->json(['success' => false, 'message' => 'স্টক সীমা']);
            }
            return redirect()->back();
        }

        $line = KittenPackCart::put($pack, $requestedQty, $isBuyNow);

        Toastr::success('Product added to cart successfully', 'Success!');

        if ($wantsJson) {
            return response()->json([
                'success' => true,
                'qty'     => (int) $line->qty,
                'price'   => (float) $line->price,
            ]);
        }

        if ($isBuyNow) {
            return redirect()->route('customer.checkout');
        }

        return redirect()->back();
    }

    /**
     * Helper: প্রোডাক্টের stock কলাম থেকে available স্টক বের করবে
     * products টেবিলে stock / qty / quantity – যেটা আছে সেটাই ব্যবহার করবে
     */
    protected function getAvailableStock(Product $product)
    {
        if (isset($product->stock)) {
            return (int) $product->stock;
        }

        if (isset($product->qty)) {
            return (int) $product->qty;
        }

        if (isset($product->quantity)) {
            return (int) $product->quantity;
        }

        // কোনো stock-সংক্রান্ত কলাম না থাকলে null রিটার্ন করবে
        return null;
    }

    // Wholesale Products Page
    public function wholesaleProducts(Request $request)
    {
        $query = Product::where('status', 1)
            ->where('approval_status', 'approved')
            ->where('is_wholesale', 1)
            ->with(['image', 'category', 'brand', 'reviews']);

        // Search
        if ($request->keyword) {
            $query->where('name', 'like', '%' . $request->keyword . '%');
        }

        // Category filter
        if ($request->category) {
            $query->where('category_id', $request->category);
        }

        // Sort
        switch ($request->sort) {
            case '2':
                $query->orderBy('id', 'ASC');
                break;
            case '3':
                $query->orderBy('wholesale_price', 'DESC');
                break;
            case '4':
                $query->orderBy('wholesale_price', 'ASC');
                break;
            case '5':
                $query->orderBy('name', 'ASC');
                break;
            case '6':
                $query->orderBy('name', 'DESC');
                break;
            default:
                $query->orderBy('id', 'DESC');
        }

        $products = $query->paginate(24);
        $categories = Category::where('status', 1)->where('parent_id', 0)->displayOrdered()->get();

        return view('frontEnd.layouts.pages.wholesale_products', compact('products', 'categories'));
    }
}
