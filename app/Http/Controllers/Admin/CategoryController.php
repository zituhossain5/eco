<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use App\Models\Category;
use Toastr;
use App\Support\CategoryImage;
use App\Support\SeoText;
use Illuminate\Support\Facades\Cache;

class CategoryController extends Controller
{
    function __construct()
    {
        $this->middleware('permission:category-list|category-create|category-edit|category-delete', ['only' => ['index','store']]);
        $this->middleware('permission:category-create', ['only' => ['create','store']]);
        $this->middleware('permission:category-edit', ['only' => ['edit','update']]);
        $this->middleware('permission:category-delete', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $data = Category::displayOrdered()->with('category')->get();
        return view('backEnd.category.index',compact('data'));
    }

    public function create()
    {
        $categories = Category::displayOrdered()->select('id','name')->get();
        return view('backEnd.category.create',compact('categories'));
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'name'   => 'required',
            'status' => 'required',
            'sort_order' => 'nullable|integer|min:0',
            'seo_h1' => 'nullable|string|max:255',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'full_description' => ['nullable', 'string', new \App\Rules\RichTextImagesHaveAlt],
            'image_alt' => 'required|string|max:255',
            'image' => ImageUpload::rules('category'),
            'icon' => ImageUpload::rules('icon'),
        ]);

        $input = $request->all();

        $input['slug'] = strtolower(preg_replace('/\s+/', '-', $request->name));
        $input['slug'] = str_replace('/', '', $input['slug']);

        $input['parent_id']  = $request->parent_id ? $request->parent_id : 0;
        $input['front_view'] = $request->front_view ? 1 : 0;
        $input['sort_order'] = $request->filled('sort_order') ? (int) $request->sort_order : 0;
        $input['seo_h1'] = SeoText::plain($request->seo_h1);
        $input['meta_title'] = SeoText::plain($request->meta_title);
        $input['meta_description'] = SeoText::plain($request->meta_description);
        CategoryImage::saveFor(new Category, $input, $request);
        $this->clearFrontendCategoryCache();

        Toastr::success('Success','Data insert successfully');
        return redirect()->route('categories.index');
    }

    public function edit($id)
    {
        $edit_data  = Category::find($id);
        $categories = Category::displayOrdered()->select('id','name')->get();
        return view('backEnd.category.edit',compact('edit_data','categories'));
    }

    public function update(Request $request)
    {
        $this->validate($request, [
            'name' => 'required',
            'sort_order' => 'nullable|integer|min:0',
            'seo_h1' => 'nullable|string|max:255',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'full_description' => ['nullable', 'string', new \App\Rules\RichTextImagesHaveAlt],
            'image_alt' => 'nullable|string|max:255',
            'image' => ImageUpload::rules('category'),
            'icon' => ImageUpload::rules('icon'),
        ]);

        // Fix: Use hidden_id instead of id (form may send hidden_id)
        $update_data = Category::find($request->hidden_id ?? $request->id);
        
        if (!$update_data) {
            Toastr::error('Error','Record not found');
            return redirect()->back();
        }
        
        $input       = $request->except('hidden_id');

        $input['slug'] = strtolower(preg_replace('/\s+/', '-', $request->name));
        $input['slug'] = str_replace('/', '', $input['slug']);

        $input['parent_id']  = $request->parent_id ? $request->parent_id : 0;
        $input['front_view'] = $request->front_view ? 1 : 0;
        $input['sort_order'] = $request->filled('sort_order') ? (int) $request->sort_order : 0;
        $input['seo_h1'] = SeoText::plain($request->seo_h1);
        $input['meta_title'] = SeoText::plain($request->meta_title);
        $input['meta_description'] = SeoText::plain($request->meta_description);
        $input['status']     = $request->status ? 1 : 0;

        CategoryImage::saveFor($update_data, $input, $request);
        $this->clearFrontendCategoryCache();

        Toastr::success('Success','Data update successfully');
        return redirect()->route('categories.index');
    }

    public function inactive(Request $request)
    {
        $inactive = Category::find($request->hidden_id);
        if (!$inactive) {
            Toastr::error('Error','Record not found');
            return redirect()->back();
        }
        $inactive->status = 0;
        $inactive->save();
        $this->clearFrontendCategoryCache();

        Toastr::success('Success','Data inactive successfully');
        return redirect()->back();
    }

    public function active(Request $request)
    {
        $active = Category::find($request->hidden_id);
        if (!$active) {
            Toastr::error('Error','Record not found');
            return redirect()->back();
        }
        $active->status = 1;
        $active->save();
        $this->clearFrontendCategoryCache();

        Toastr::success('Success','Data active successfully');
        return redirect()->back();
    }

    public function destroy(Request $request)
    {
        $request->validate(['hidden_id' => 'required']);
        $delete_data = Category::find($request->hidden_id);

        if (!$delete_data) {
            Toastr::error('Error', 'Category not found.');
            return redirect()->back();
        }

        // সাবক্যাটাগরি বা প্রোডাক্ট থাকলে ডিলিট না করে মেসেজ দিন
        $hasSubcategories = \App\Models\Subcategory::where('category_id', $delete_data->id)->exists();
        $hasProducts = \App\Models\Product::where('category_id', $delete_data->id)->exists();
        if ($hasSubcategories || $hasProducts) {
            Toastr::error('Cannot delete', 'Remove or reassign subcategories and products under this category first.');
            return redirect()->back();
        }

        $delete_data->delete();
        CategoryImage::remove('category', $delete_data->image, $delete_data->icon);
        $this->clearFrontendCategoryCache();

        Toastr::success('Success', 'Category deleted successfully.');
        return redirect()->back();
    }

    private function clearFrontendCategoryCache(): void
    {
        Cache::forget('frontend_homepage_v1');
        Cache::forget('frontend_homepage_v2');
        Cache::forget(\App\Models\Banner::HOMEPAGE_CACHE_KEY);
        Cache::forget('side_categories');
        Cache::forget('menu_categories');
        Cache::forget('common_menu');
    }
}
