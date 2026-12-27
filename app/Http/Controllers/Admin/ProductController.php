<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Product;
use App\Models\Productimage;
use App\Support\SafeUpload;
use App\Support\ProductVideo;
use App\Support\ShortName;
use App\Models\Productcolor;
use App\Models\Productsize;
use App\Models\ProductVariantPrice;
use App\Models\ProductWholesalePrice;
use App\Models\Category;
use App\Models\Subcategory;
use App\Models\Childcategory;
use App\Models\Brand;
use App\Models\Color;
use App\Models\Size;
use App\Models\ProductWeight;
use App\Models\ProductLifeStage;
use App\Models\ProductFlavor;
use Toastr;
use File;
use Illuminate\Support\Str;
use DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;

class ProductController extends Controller
{
    /** Columns only staff with "products.edit_price" may change. */
    private const PRICE_COLUMNS = ['new_price', 'old_price', 'purchase_price', 'advance_amount', 'reseller_price',
        'is_wholesale', 'wholesale_price', 'min_wholesale_quantity'];

    // ================================
    // AJAX: SUBCATEGORY
    // ================================
    public function getSubcategory(Request $request)
    {
        $sub = DB::table("subcategories")
            ->where("category_id", $request->category_id)
            ->pluck('subcategoryName', 'id');

        return response()->json($sub);
    }

    // ================================
    // AJAX: CHILDCATEGORY
    // ================================
    public function getChildcategory(Request $request)
    {
        $child = DB::table("childcategories")
            ->where("subcategory_id", $request->subcategory_id)
            ->pluck('childcategoryName', 'id');

        return response()->json($child);
    }

    // ================================
    // INDEX
    // ================================
    public function index(Request $request)
    {
        // The vendor-products list was removed (Phase 1b); every product is an in-house product.
        return redirect()->route('inhouse.products.index', $request->only('keyword'));
    }

    // ================================
    // WHOLESALE PRODUCTS
    // ================================
    public function wholesale(Request $request)
    {
        // Show only wholesale products (is_wholesale = 1)
        $query = Product::where('is_wholesale', 1)
            ->orderBy('id','DESC')
            ->with('image','category','wholesalePrices');

        if ($request->keyword) {
            $query->where('name', 'LIKE', '%' . $request->keyword . "%");
        }

        if ($request->category_id) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->status !== null) {
            $query->where('status', $request->status);
        }

        $data = $query->paginate(20);
        $categories = Category::where('parent_id', 0)->where('status', 1)->select('id', 'name')->get();
        
        return view('backEnd.product.wholesale', compact('data', 'categories'));
    }

    // ================================
    // CREATE
    // ================================
    public function create()
    {
        return view('backEnd.product.create', [
            'categories'  => Category::where('parent_id', 0)->where('status', 1)->select('id', 'name')->with('childrenCategories')->get(),
            'brands'      => Brand::where('status', 1)->select('id', 'name')->get(),
            'colors'      => Color::where('status', 1)->get(),
            'sizes'       => Size::where('status', 1)->get(),
            'weights'     => ProductWeight::where('status', 1)->orderBy('sort_order')->orderBy('name')->get(),
            'lifeStages'  => ProductLifeStage::where('status', 1)->orderBy('sort_order')->orderBy('name')->get(),
            'flavors'     => ProductFlavor::where('status', 1)->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    // ================================
    // STORE
    // ================================
    public function store(Request $request)
    {
        $this->validate($request, [
            'name'           => 'required',
            'short_name'     => 'nullable|string|max:' . ShortName::max(),
            'category_id'    => 'required',
            'new_price'      => 'nullable|numeric|min:0',
            'purchase_price' => 'nullable|numeric|min:0',
            'stock'          => 'nullable|integer|min:0',
            'description'    => ['required', new \App\Rules\RichTextImagesHaveAlt],
            'advance_amount' => 'nullable|numeric|min:0',

            'product_type'        => 'required|in:physical,digital',
            'digital_file'        => 'nullable|file|max:51200', // 50MB
            'pro_video_source'    => 'nullable|in:youtube,upload',
            'pro_video'           => 'nullable|string|max:512',
            'pro_video_file'      => 'nullable|file|mimetypes:video/mp4,video/webm,video/ogg,video/quicktime,video/x-m4v|max:51200',
            'video_poster_file'   => ImageUpload::rules('product'),
            'download_limit'      => 'nullable|integer|min:1',
            'download_expire_days'=> 'nullable|integer|min:1',
            
            // Wholesale fields
            'is_wholesale'        => 'nullable',
            'wholesale_price'    => 'nullable|array',
            'wholesale_price.*.min_quantity' => 'nullable|integer|min:1',
            'wholesale_price.*.max_quantity' => 'nullable|integer|min:1',
            'wholesale_price.*.wholesale_price' => 'nullable|numeric|min:0',
            'image' => 'nullable|array',
            'image.*' => ImageUpload::rules('product'),
            'variant_image.*.image' => ImageUpload::rules('product'),
            'meta_image' => ImageUpload::rules('social'),
            'meta_image_alt' => 'nullable|string|max:255',
            'image_alt' => 'nullable|array',
            'image_alt.*' => 'nullable|string|max:255',
            'gallery_alt' => 'nullable|array',
            'gallery_alt.*' => 'nullable|string|max:255',
            'variant_image.*.alt' => 'nullable|string|max:255',
        ]);
        $this->requireGalleryImageAlts($request);
        $uploadedImages = $this->stageProductImages($request);

        $last_id = Product::max('id') + 1;

        // proSize, proColor, image, meta_image, variant_price, variant_image, digital_file বাদ
        $input = $request->except([
            'image',
            'image_alt',   // per-image alts live on productimages
            'gallery_alt',
            'image_color',
            'image_size',
            'meta_image',
            'variant_price',
            'variant_image',
            'digital_file',
            'proSize',
            'proColor',
            'pro_video_source',
            'pro_video_file',
            'pro_video_remove',
            'video_poster_file',
            'video_poster_remove',
            'video_poster',
        ]);

        foreach ($input as $key => $val) {
            if (is_array($val)) {
                // নেস্টেড অ্যারে হলে implode করবেন না (Array to string conversion এড়াতে)
                $allScalar = !array_filter($val, 'is_array');
                if ($allScalar) {
                    $input[$key] = implode(',', $val);
                } else {
                    unset($input[$key]);
                }
            }
        }

        // PRODUCT TYPE
        $isDigital = $request->product_type === 'digital';
        $input['is_digital'] = $isDigital ? 1 : 0;

        if ($isDigital) {
            $input['advance_amount'] = 0; // ডিজিটাল হলে advance লাগবে না
        } else {
            $input['advance_amount'] = $request->advance_amount ?? 0;
        }

        // Slug
        $input['slug'] = \App\Support\ProductSlug::make($request->name, $last_id);

        // VIDEO — YouTube or local upload
        $this->handleVideoInput($request, $input, null);
        $this->handleVideoPosterInput($request, $input, null);

        // Price & stock optional – না দিলে ০ ধরা হবে
        $input['new_price']      = $request->filled('new_price') ? $request->new_price : 0;
        $input['purchase_price'] = $request->filled('purchase_price') ? $request->purchase_price : 0;
        $input['stock']          = $request->filled('stock') ? (int) $request->stock : 0;

        // Status flags
        $input['status']          = $request->status ? 1 : 0;
        $input['free_delivery']   = $request->free_delivery ? 1 : 0;
        $input['approval_status'] = 'approved'; // Admin created products are auto-approved
        $input['topsale']               = $request->topsale ? 1 : 0;
        $input['best_seller']           = $request->best_seller ? 1 : 0;
        $input['best_seller_sold_count'] = $request->best_seller ? (int) ($request->best_seller_sold_count ?? 0) : 0;
        $input['new_arrival']           = $request->new_arrival ? 1 : 0;
        $input['feature_product']       = $request->feature_product ? 1 : 0;
        $input['product_badge']         = $request->product_badge ?: null;
        $input['product_code']          = 'P' . str_pad($last_id, 4, '0', STR_PAD_LEFT);
        
        // Wholesale settings
        $input['is_wholesale'] = $request->is_wholesale ? 1 : 0;

        // SEO
        $input['meta_title']       = $request->meta_title ?? $request->name;
        $input['meta_description'] = $request->meta_description ?? Str::limit(strip_tags($request->description), 160);
        $input['meta_keywords']    = $request->meta_keywords ?? '';

        // META IMAGE UPLOAD
        if (isset($uploadedImages['meta_image'])) {
            $input['meta_image'] = $uploadedImages['meta_image'];
        }

        // DIGITAL FILE UPLOAD
        if ($isDigital) {
            $input['download_limit']       = $request->download_limit ?? 5;
            $input['download_expire_days'] = $request->download_expire_days ?? 7;

            if ($request->hasFile('digital_file')) {
                $file = $request->file('digital_file');
                // storage/app/private/digital-products/...
                $path = $file->store('digital-products', 'private');
                $input['digital_file'] = $path;
            } else {
                $input['digital_file'] = null;
            }
        } else {
            $input['digital_file']        = null;
            $input['download_limit']      = null;
            $input['download_expire_days']= null;
        }

        // CREATE PRODUCT
        $product = Product::create($input);

        // Start inventory tracking (opening_stock movement from the entered stock)
        \App\Services\InventoryService::seedProduct($product, null, 'Opening stock (product created)');

        // সাইজ ও কালার অপশনাল – দিলে attach, না দিলে কিছু করব না
        if ($request->proSize && is_array($request->proSize) && count($request->proSize) > 0) {
            $product->sizes()->attach($request->proSize);
        }
        if ($request->proColor && is_array($request->proColor) && count($request->proColor) > 0) {
            $product->colors()->attach($request->proColor);
        }

        // PRODUCT IMAGES (with optional color/size per image)
        if ($request->hasFile('image')) {
            $imageColors = $request->image_color ?? [];
            $imageSizes  = $request->image_size ?? [];
            foreach ($request->file('image') as $idx => $img) {

                $colorId = $imageColors[$idx] ?? null;
                $sizeId  = $imageSizes[$idx] ?? null;

                Productimage::create([
                    'product_id' => $product->id,
                    'image'      => $uploadedImages["image.$idx"],
                    'image_alt'  => $request->input("image_alt.$idx") ?: null,
                    'color_id'   => $colorId ?: null,
                    'size_id'    => $sizeId ?: null,
                ]);
            }

            // যদি meta_image সেট করা না থাকে, প্রথম ইমেজকে meta_image করো
            if (empty($product->meta_image) && $product->images()->first()) {
                $product->update(['meta_image' => $product->images()->first()->image]);
            }
        }

        // VARIANT PRICES
        if ($request->variant_price && is_array($request->variant_price)) {
            foreach ($request->variant_price as $variant) {
                // Skip if neither color nor size is selected
                if (empty($variant['color_id']) && empty($variant['size_id'])) {
                    continue;
                }
                
                ProductVariantPrice::create([
                    'product_id' => $product->id,
                    'color_id'   => $variant['color_id'] ?? null,
                    'size_id'    => $variant['size_id'] ?? null,
                    'price'      => $variant['price'] ?? 0,
                    'stock'      => $variant['stock'] ?? 0,
                ]);
            }
        }

        // VARIANT IMAGES (from Product Variants - variant_image[row_index][image], image_row links to row)
        if ($request->variant_price && is_array($request->variant_price)) {
            $doneKeys = [];
            foreach ($request->variant_price as $idx => $vp) {
                $imageRow = $vp['image_row'] ?? $idx;
                $colorId = $vp['color_id'] ?? null;
                $sizeId = $vp['size_id'] ?? null;
                if (!$colorId) continue;
                $file = $request->file("variant_image.{$imageRow}.image");
                if (!$file) continue;
                $key = $colorId . '_' . ($sizeId ?: '0');
                if (isset($doneKeys[$key])) continue;
                $doneKeys[$key] = true;
                Productimage::create([
                    'product_id' => $product->id,
                    'image'      => $uploadedImages["variant_image.$imageRow.image"],
                    'image_alt'  => $request->input("variant_image.{$imageRow}.alt") ?: null,
                    'color_id'   => $colorId,
                    'size_id'    => $sizeId ?: null,
                ]);
            }
        }

        // WHOLESALE PRICING TIERS
        if ($input['is_wholesale'] && $request->wholesale_price && is_array($request->wholesale_price)) {
            foreach ($request->wholesale_price as $tier) {
                if (!empty($tier['min_quantity']) && !empty($tier['wholesale_price'])) {
                    ProductWholesalePrice::create([
                        'product_id'      => $product->id,
                        'min_quantity'    => $tier['min_quantity'],
                        'max_quantity'    => $tier['max_quantity'] ?? null,
                        'wholesale_price' => $tier['wholesale_price'],
                        'stock'           => $tier['stock'] ?? 0,
                    ]);
                }
            }
        }

        Toastr::success('Product created successfully!');
        return redirect()->route('inhouse.products.index');
    }

    // ================================
    // SHOW
    // ================================
    public function show($id)
    {
        $product = Product::with([
            'image',
            'images',
            'category',
            'subcategory',
            'childcategory',
            'brand',
            'colors',
            'sizes',
            'variantPrices',
            'wholesalePrices'
        ])->findOrFail($id);
            
        return view('backEnd.product.show', compact('product'));
    }

    // ================================
    // EDIT
    // ================================
    public function edit($id)
    {
        $edit = Product::with(['images.color','images.size','variantPrices'])->findOrFail($id);

        return view('backEnd.product.edit', [
            'edit_data'     => $edit,
            'categories'    => Category::where('parent_id', 0)->where('status', 1)->with('childrenCategories')->get(),
            'subcategory'   => Subcategory::where('category_id', $edit->category_id)->get(),
            'childcategory' => Childcategory::where('subcategory_id', $edit->subcategory_id)->get(),
            'brands'        => Brand::where('status', 1)->get(),
            'totalsizes'    => Size::where('status', 1)->get(),
            'totalcolors'   => Color::where('status', 1)->get(),
            'weights'       => ProductWeight::where('status', 1)->orderBy('sort_order')->orderBy('name')->get(),
            'lifeStages'    => ProductLifeStage::where('status', 1)->orderBy('sort_order')->orderBy('name')->get(),
            'flavors'       => ProductFlavor::where('status', 1)->orderBy('sort_order')->orderBy('name')->get(),
            'selectcolors'  => Productcolor::where('product_id', $id)->get(),
            'selectsizes'   => Productsize::where('product_id', $id)->get(),
            'wholesalePrices' => \App\Models\ProductWholesalePrice::where('product_id', $id)->get(),
            'canEditPrice'  => Auth::guard('admin')->user()->can('products.edit_price'),
        ]);
    }

    // ================================
    // UPDATE
    // ================================
    public function update(Request $request)
    {
        $this->validate($request, [
            'name'           => 'required',
            'short_name'     => 'nullable|string|max:' . ShortName::max(),
            'category_id'    => 'required',
            'new_price'      => 'nullable|numeric|min:0',
            'purchase_price' => 'nullable|numeric|min:0',
            'stock'          => 'nullable|integer|min:0',
            'description'    => ['required', new \App\Rules\RichTextImagesHaveAlt],

            'product_type'        => 'required|in:physical,digital',
            'digital_file'        => 'nullable|file|max:51200',
            'pro_video_source'    => 'nullable|in:youtube,upload',
            'pro_video'           => 'nullable|string|max:512',
            'pro_video_file'      => 'nullable|file|mimetypes:video/mp4,video/webm,video/ogg,video/quicktime,video/x-m4v|max:51200',
            'pro_video_remove'    => 'nullable|boolean|prohibited_with:pro_video_file,video_poster_file',
            'video_poster_file'   => ImageUpload::rules('product'),
            'video_poster_remove' => 'nullable|boolean|prohibited_with:video_poster_file',
            'download_limit'      => 'nullable|integer|min:1',
            'download_expire_days'=> 'nullable|integer|min:1',
            
            // Wholesale fields
            'is_wholesale'        => 'nullable',
            'wholesale_price'    => 'nullable|array',
            'wholesale_price.*.min_quantity' => 'nullable|integer|min:1',
            'wholesale_price.*.max_quantity' => 'nullable|integer|min:1',
            'wholesale_price.*.wholesale_price' => 'nullable|numeric|min:0',
            'image' => 'nullable|array',
            'image.*' => ImageUpload::rules('product'),
            'variant_image.*.image' => ImageUpload::rules('product'),
            'meta_image' => ImageUpload::rules('social'),
            'meta_image_alt' => 'nullable|string|max:255',
            'image_alt' => 'nullable|array',
            'image_alt.*' => 'nullable|string|max:255',
            'gallery_alt' => 'nullable|array',
            'gallery_alt.*' => 'nullable|string|max:255',
            'variant_image.*.alt' => 'nullable|string|max:255',
        ]);

        $product = Product::findOrFail($request->id);
        $uploadedImages = $this->stageProductImages($request);

        $input = $request->except([
            'image',
            'image_alt',   // per-image alts live on productimages
            'gallery_alt',
            'image_color',
            'image_size',
            'meta_image',
            'variant_price',
            'variant_image',
            'wholesale_price',
            'digital_file',
            'proSize',
            'proColor',
            'pro_video_source',
            'pro_video_file',
            'pro_video_remove',
            'video_poster_file',
            'video_poster_remove',
            'video_poster',
        ]);

        foreach ($input as $key => $val) {
            if (is_array($val)) {
                $allScalar = !array_filter($val, 'is_array');
                if ($allScalar) {
                    $input[$key] = implode(',', $val);
                } else {
                    unset($input[$key]);
                }
            }
        }

        // PRODUCT TYPE
        $isDigital = $request->product_type === 'digital';
        $input['is_digital'] = $isDigital ? 1 : 0;

        if ($isDigital) {
            $input['advance_amount'] = 0;
        } else {
            $input['advance_amount'] = $request->advance_amount ?? 0;
        }

        // Price & stock optional – আপডেটে না দিলে ০ ধরা হবে
        $input['new_price']      = $request->filled('new_price') ? $request->new_price : 0;
        $input['purchase_price'] = $request->filled('purchase_price') ? $request->purchase_price : 0;
        $input['stock']          = $request->filled('stock') ? (int) $request->stock : 0;

        // Slug & flags
        $oldSlug                  = $product->slug;
        $input['slug']            = \App\Support\ProductSlug::make($request->name, $product->id);
        $input['status']          = $request->status ? 1 : 0;
        $input['topsale']               = $request->topsale ? 1 : 0;
        $input['best_seller']           = $request->best_seller ? 1 : 0;
        $input['best_seller_sold_count'] = $request->best_seller ? (int) ($request->best_seller_sold_count ?? 0) : 0;
        $input['new_arrival']           = $request->new_arrival ? 1 : 0;
        $input['free_delivery']         = $request->free_delivery ? 1 : 0;
        $input['feature_product']       = $request->feature_product ? 1 : 0;
        $input['product_badge']         = $request->product_badge ?: null;

        // VIDEO — YouTube or local upload
        $this->handleVideoInput($request, $input, $product);
        $this->handleVideoPosterInput($request, $input, $product);
        
        // Wholesale settings
        $input['is_wholesale'] = $request->is_wholesale ? 1 : 0;

        // SEO
        $input['meta_title']       = $request->meta_title ?? $request->name;
        $input['meta_description'] = $request->meta_description ?? $request->description;
        $input['meta_keywords']    = $request->meta_keywords ?? '';

        // META IMAGE UPDATE
        if (isset($uploadedImages['meta_image'])) {
            $input['meta_image'] = $uploadedImages['meta_image'];
        }

        // DIGITAL FILE UPDATE
        if ($isDigital) {
            $input['download_limit']       = $request->download_limit ?? $product->download_limit ?? 5;
            $input['download_expire_days'] = $request->download_expire_days ?? $product->download_expire_days ?? 7;

            if ($request->hasFile('digital_file')) {
                // পুরনো ফাইল ডিলিট
                if ($product->digital_file && Storage::disk('private')->exists($product->digital_file)) {
                    Storage::disk('private')->delete($product->digital_file);
                }

                $file = $request->file('digital_file');
                $path = $file->store('digital-products', 'private');
                $input['digital_file'] = $path;
            } // নতুন ফাইল না দিলে digital_file আগেরটাই থাকবে (update-এ key না পাঠালে unchanged)
        } else {
            // এখন যদি physical করে দাও, তাহলে digital ইনফো ডিলিট
            if ($product->digital_file && Storage::disk('private')->exists($product->digital_file)) {
                Storage::disk('private')->delete($product->digital_file);
            }
            $input['digital_file']        = null;
            $input['download_limit']      = null;
            $input['download_expire_days']= null;
        }

        // Stock edits go through the inventory ledger (no silent stock changes):
        // the field means "available", so the service corrects on_hand to match
        // and records a correction movement with the admin user.
        $targetStock = (int) ($input['stock'] ?? 0);
        unset($input['stock']);

        // Staff without the price permission save everything except the prices.
        $canEditPrice = Auth::guard('admin')->user()->can('products.edit_price');
        if (! $canEditPrice) {
            $input = array_diff_key($input, array_flip(self::PRICE_COLUMNS));
        }

        // PRODUCT UPDATE
        $oldVideoPath = $product->pro_video_path;
        $oldPosterPath = $product->video_poster;
        $product->update($input);
        \App\Services\InventoryService::applyProductStockEdit($product, $targetStock, Auth::id());
        // A renamed product keeps its old URL working (301 to the new one).
        \App\Support\ProductSlug::remember($product, $oldSlug, $product->slug);
        Cache::forget('product_details_' . $oldSlug);
        Cache::forget('product_details_' . $product->slug);

        // SIZE & COLOR
        $product->sizes()->sync($request->proSize ?? []);
        $product->colors()->sync($request->proColor ?? []);

        // Alt text of images already on this product.
        foreach ((array) $request->input('gallery_alt', []) as $imageId => $alt) {
            Productimage::where('id', $imageId)
                ->where('product_id', $product->id)
                ->update(['image_alt' => $alt !== null && trim($alt) !== '' ? $alt : null]);
        }

        // NEW IMAGES (with optional color/size per image)
        if ($request->hasFile('image')) {
            $imageColors = $request->image_color ?? [];
            $imageSizes  = $request->image_size ?? [];
            foreach ($request->file('image') as $idx => $img) {

                $colorId = $imageColors[$idx] ?? null;
                $sizeId  = $imageSizes[$idx] ?? null;

                Productimage::create([
                    'product_id' => $product->id,
                    'image'      => $uploadedImages["image.$idx"],
                    'image_alt'  => $request->input("image_alt.$idx") ?: null,
                    'color_id'   => $colorId ?: null,
                    'size_id'    => $sizeId ?: null,
                ]);
            }
        }

        // VARIANT IMAGES (from Product Variants - variant_image[row][image], image_row links to row)
        if ($request->variant_price && is_array($request->variant_price)) {
            $doneKeys = [];
            foreach ($request->variant_price as $idx => $vp) {
                $imageRow = $vp['image_row'] ?? $idx;
                $colorId = $vp['color_id'] ?? null;
                $sizeId = $vp['size_id'] ?? null;
                if (!$colorId) continue;
                $file = $request->file("variant_image.{$imageRow}.image");
                if (!$file) continue;
                $key = $colorId . '_' . ($sizeId ?: '0');
                if (isset($doneKeys[$key])) continue;
                $doneKeys[$key] = true;
                Productimage::create([
                    'product_id' => $product->id,
                    'image'      => $uploadedImages["variant_image.$imageRow.image"],
                    'image_alt'  => $request->input("variant_image.{$imageRow}.alt") ?: null,
                    'color_id'   => $colorId,
                    'size_id'    => $sizeId ?: null,
                ]);
            }
        }

        // VARIANTS UPDATE
        $savedVariantPrices = ProductVariantPrice::where('product_id', $product->id)->get()
            ->keyBy(fn ($v) => (int) $v->color_id . '_' . (int) $v->size_id);
        ProductVariantPrice::where('product_id', $product->id)->delete();

        if ($request->variant_price && is_array($request->variant_price)) {
            foreach ($request->variant_price as $variant) {
                if (empty($variant['color_id']) && empty($variant['size_id'])) continue;

                $price = $variant['price'] ?? 0;
                if (! $canEditPrice) {
                    $saved = $savedVariantPrices->get((int) ($variant['color_id'] ?? 0) . '_' . (int) ($variant['size_id'] ?? 0));
                    $price = $saved->price ?? $product->new_price;
                }

                ProductVariantPrice::create([
                    'product_id' => $product->id,
                    'color_id'   => $variant['color_id'] ?? null,
                    'size_id'    => $variant['size_id'] ?? null,
                    'price'      => $price,
                    'stock'      => $variant['stock'] ?? 0,
                ]);
            }
        }

        // WHOLESALE PRICING TIERS UPDATE
        if ($canEditPrice) {
            ProductWholesalePrice::where('product_id', $product->id)->delete();
        }

        if ($canEditPrice && $input['is_wholesale'] && $request->wholesale_price && is_array($request->wholesale_price)) {
            foreach ($request->wholesale_price as $tier) {
                if (!empty($tier['min_quantity']) && !empty($tier['wholesale_price'])) {
                    ProductWholesalePrice::create([
                        'product_id'      => $product->id,
                        'min_quantity'    => $tier['min_quantity'],
                        'max_quantity'    => $tier['max_quantity'] ?? null,
                        'wholesale_price' => $tier['wholesale_price'],
                        'stock'           => $tier['stock'] ?? 0,
                    ]);
                }
            }
        }

        if ($oldVideoPath !== $product->pro_video_path) {
            ProductVideo::deleteUnusedUpload($oldVideoPath);
        }
        if ($oldPosterPath !== $product->video_poster) {
            ProductVideo::deleteUnusedPoster($oldPosterPath);
        }

        Toastr::success('Product updated successfully!');
        return redirect()->route('inhouse.products.index');
    }

    private function stageProductImages(Request $request): array
    {
        $files = [];
        if ($request->hasFile('meta_image')) {
            $files['meta_image'] = $request->file('meta_image');
        }
        foreach ($request->file('image', []) as $index => $file) {
            if ($file) {
                $files["image.$index"] = $file;
            }
        }
        foreach ((array) $request->input('variant_price', []) as $index => $variant) {
            $row = $variant['image_row'] ?? $index;
            $key = "variant_image.$row.image";
            if (!empty($variant['color_id']) && $request->hasFile($key)) {
                $files[$key] = $request->file($key);
            }
        }

        $paths = [];
        try {
            foreach ($files as $field => $file) {
                $folder = $field === 'meta_image' ? 'uploads/product/meta' : 'uploads/product';
                $paths[$field] = ImageUpload::store($file, $folder, $field);
            }
        } catch (\Throwable $exception) {
            foreach ($paths as $path) {
                \Illuminate\Support\Facades\File::delete(public_path($path));
            }
            throw $exception;
        }

        return $paths;
    }

    /** The gallery is required when creating a product, so each uploaded image needs alt text. */
    private function requireGalleryImageAlts(Request $request): void
    {
        foreach ((array) $request->file('image') as $idx => $image) {
            if ($image && trim((string) $request->input("image_alt.$idx")) === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'image_alt' => 'Please add alt text for each gallery image.',
                ]);
            }
        }
    }

    // ================================
    // DELETE / IMAGE DELETE
    // ================================
    public function destroy(Request $request)
    {
        $product = Product::findOrFail($request->hidden_id);

        // A kitten pack ships this product — deleting it would leave the pack unsellable.
        $usedInPacks = \App\Models\KittenPack::whereHas('items', fn ($q) => $q->where('product_id', $product->id)->where('is_included', true))
            ->pluck('name');
        if ($usedInPacks->isNotEmpty()) {
            Toastr::error('Remove this product from kitten pack(s) first: ' . $usedInPacks->implode(', '), 'Cannot delete');
            return redirect()->back();
        }

        // digital ফাইল থাকলে ডিলিট
        if ($product->digital_file && Storage::disk('private')->exists($product->digital_file)) {
            Storage::disk('private')->delete($product->digital_file);
        }

        // uploaded video থাকলে ডিলিট
        $oldVideoPath = $product->pro_video_path;
        $oldPosterPath = $product->video_poster;
        $product->delete();
        ProductVideo::deleteUnusedUpload($oldVideoPath);
        ProductVideo::deleteUnusedPoster($oldPosterPath);
        Toastr::success('Product deleted successfully');
        return redirect()->back();
    }

    public function imgdestroy(Request $request)
    {
        $img = Productimage::findOrFail($request->id);
        $imagePath = $img->image;
        $productId = $img->product_id;

        // Delete all Productimage rows with same image path (variant images saved per size share same path)
        $allSame = Productimage::where('product_id', $productId)->where('image', $imagePath)->get();

        // Try delete from public disk if stored via storage/app/public/...
        $possiblePublicPath = str_replace('storage/', '', $imagePath); // if DB stores 'storage/uploads/...'
        if ($possiblePublicPath && Storage::disk('public')->exists($possiblePublicPath)) {
            Storage::disk('public')->delete($possiblePublicPath);
        } else {
            // fallback: if absolute or relative path present on filesystem
            if (file_exists(public_path($imagePath))) {
                @unlink(public_path($imagePath));
            } elseif (file_exists($imagePath)) {
                @unlink($imagePath);
            }
        }

        foreach ($allSame as $m) {
            $m->delete();
        }
        $product = Product::find($productId);
        if ($product) {
            Cache::forget('product_details_' . $product->slug);
        }

        Toastr::success('Image deleted successfully!');
        return redirect()->back();
    }

    // ================================
    // BULK ACTIONS (AJAX / POST)
    // ================================
    public function update_deals(Request $request)
    {
        $request->validate([
            'product_ids' => 'required|array',
            'status' => 'required|in:0,1',
        ]);

        Product::whereIn('id', $request->product_ids)->update(['topsale' => $request->status]);

        return response()->json(['status' => 'success', 'message' => 'Products updated successfully']);
    }

    public function update_status(Request $request)
    {
        $request->validate([
            'product_ids' => 'required|array',
            'status' => 'required|in:0,1',
        ]);

        Product::whereIn('id', $request->product_ids)->update(['status' => $request->status]);

        return response()->json(['status' => 'success', 'message' => 'Products status updated']);
    }

    /** Product list row buttons (form posts hidden_id). Saved through the model so the search index refreshes. */
    public function inactive(Request $request)
    {
        return $this->setStatus($request, 0, 'Product inactive successfully');
    }

    public function active(Request $request)
    {
        return $this->setStatus($request, 1, 'Product active successfully');
    }

    private function setStatus(Request $request, int $status, string $message)
    {
        $request->validate(['hidden_id' => 'required|integer']);

        $product = Product::findOrFail($request->hidden_id);
        $product->status = $status;
        $product->save();

        Toastr::success('Success', $message);

        return redirect()->back();
    }

    // ================================
    // PENDING PRODUCTS (FOR APPROVAL)
    // ================================
    public function pending(Request $request)
    {
        $query = Product::where('approval_status', 'pending')
            ->orderBy('id','DESC')
            ->with('image','category');

        if ($request->keyword) {
            $query->where('name', 'LIKE', '%' . $request->keyword . "%");
        }

        $data = $query->paginate(10);
        return view('backEnd.product.pending', compact('data'));
    }

    // ================================
    // APPROVE PRODUCT
    // ================================
    public function approve(Request $request)
    {
        $product = Product::findOrFail($request->id);
        $product->approval_status = 'approved';
        $product->save();

        Toastr::success('Product approved successfully!');
        return redirect()->back();
    }

    // ================================
    // REJECT PRODUCT
    // ================================
    public function reject(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:products,id',
            'rejection_reason' => 'nullable|string|max:500',
        ]);

        $product = Product::findOrFail($request->id);
        $product->approval_status = 'rejected';
        $product->save();

        // Store rejection reason if provided (you can add a rejection_reason column later)
        // $product->rejection_reason = $request->rejection_reason;
        // $product->save();

        Toastr::success('Product rejected successfully!');
        return redirect()->back();
    }

    // ================================
    // VIDEO HELPERS
    // ================================

    /**
     * Handle pro_video + pro_video_type + pro_video_path for store/update.
     * $product = null on create, Product instance on update.
     */
    private function handleVideoInput(Request $request, array &$input, $product): void
    {
        $videoType = $request->input('pro_video_source', 'youtube'); // 'youtube' or 'upload'

        if ($request->boolean('pro_video_remove')) {
            $input['pro_video'] = null;
            $input['pro_video_type'] = null;
            $input['pro_video_path'] = null;
            return;
        }

        if ($videoType === 'upload') {
            if ($request->hasFile('pro_video_file')) {
                // Image pattern অনুসরণ করে — CWD (htdocs) relative path; extension taken from the file's contents
                $dir       = 'public/uploads/product/videos/';
                $fileName  = SafeUpload::move($request->file('pro_video_file'), $dir, 'video-', SafeUpload::VIDEOS, 'pro_video_file');

                $input['pro_video']      = null;
                $input['pro_video_type'] = 'upload';
                $input['pro_video_path'] = $dir . $fileName;
            } else {
                // No new file — keep existing if update, else clear
                if ($product) {
                    unset($input['pro_video'], $input['pro_video_type'], $input['pro_video_path']);
                } else {
                    $input['pro_video']      = null;
                    $input['pro_video_type'] = null;
                    $input['pro_video_path'] = null;
                }
            }
        } else {
            // YouTube mode
            if (!$request->filled('pro_video') && $product) {
                unset($input['pro_video'], $input['pro_video_type'], $input['pro_video_path']);
                return;
            }
            $ytId = ProductVideo::youtubeId($request->input('pro_video'));
            if ($request->filled('pro_video') && !$ytId) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'pro_video' => 'Enter a valid YouTube URL or video ID.',
                ]);
            }

            $input['pro_video']      = $ytId;
            $input['pro_video_type'] = $ytId ? 'youtube' : null;
            $input['pro_video_path'] = null;
        }
    }

    private function handleVideoPosterInput(Request $request, array &$input, ?Product $product): void
    {
        $effectiveType = array_key_exists('pro_video_type', $input)
            ? $input['pro_video_type']
            : ($product?->pro_video_type ?? ($product?->pro_video ? 'youtube' : null));

        if ($effectiveType !== 'upload' && $request->hasFile('video_poster_file')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'video_poster_file' => 'Upload a product video before adding a video poster.',
            ]);
        }

        if ($effectiveType !== 'upload' || $request->boolean('video_poster_remove')) {
            if ($product || $effectiveType === 'upload') {
                $input['video_poster'] = null;
            }
            return;
        }

        if ($request->hasFile('video_poster_file')) {
            $directory = 'public/uploads/product/video-posters/';
            $filename = SafeUpload::move(
                $request->file('video_poster_file'),
                $directory,
                'poster-',
                ['jpg', 'png', 'webp'],
                'video_poster_file'
            );
            $input['video_poster'] = $directory.$filename;
        } elseif (!$product) {
            $input['video_poster'] = null;
        }
    }

}
