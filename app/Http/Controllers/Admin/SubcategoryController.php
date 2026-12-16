<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use Brian2694\Toastr\Facades\Toastr;
use App\Models\Category;
use App\Models\Subcategory;
use App\Support\CategoryImage;
use App\Support\SeoText;
use Illuminate\Support\Facades\Cache;
use DB;

class SubcategoryController extends Controller
{
    public function getCategory(Request $request){
        $category = DB::table("categories")
        ->where("service_category", $request->service_category)
        ->pluck('name', 'id');
        return response()->json($category);
    }        

    function __construct()
    {
        $this->middleware('permission:subcategory-list|subcategory-create|subcategory-edit|subcategory-delete', ['only' => ['index','store']]);
        $this->middleware('permission:subcategory-create', ['only' => ['create','store']]);
        $this->middleware('permission:subcategory-edit', ['only' => ['edit','update']]);
        $this->middleware('permission:subcategory-delete', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $data = Subcategory::displayOrdered()->with('category')->get();
        return view('backEnd.subcategory.index',compact('data'));
    }
    public function create()
    {
        $categories = Category::displayOrdered()->get();
        return view('backEnd.subcategory.create', compact('categories'));
    }
    public function store(Request $request)
    {
        $this->validate($request, [
            'category_id' => 'required',
            'subcategoryName' => 'required',
            'status' => 'required|in:0,1',
            'show_on_homepage' => 'required|in:0,1',
            'sort_order' => 'nullable|integer|min:0',
            'seo_h1' => 'nullable|string|max:255',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'seo_intro' => 'nullable|string|max:2000',
            'full_description' => ['nullable', 'string', new \App\Rules\RichTextImagesHaveAlt],
            'image_alt' => 'nullable|string|max:255',
            'image' => ImageUpload::rules('category'),
        ]);
        $input = $request->all();

        $input['slug'] = strtolower(preg_replace('/\s+/', '-', $request->subcategoryName));
        $input['slug'] = str_replace('/', '', $input['slug']);

        $input['status'] = (int) $request->input('status');
        $input['show_on_homepage'] = (int) $request->input('show_on_homepage');
        $input['sort_order'] = $request->filled('sort_order') ? (int) $request->sort_order : 0;
        $input['seo_h1'] = SeoText::plain($request->seo_h1);
        $input['meta_title'] = SeoText::plain($request->meta_title);
        $input['meta_description'] = SeoText::plain($request->meta_description);
        $input['seo_intro'] = SeoText::plainParagraphs($request->seo_intro);
        CategoryImage::saveFor(new Subcategory, $input, $request);
        $this->clearFrontendCategoryCache();
        Toastr::success('Success','Data insert successfully');
        return redirect()->route('subcategories.index');
    }
    
    public function edit($id)
    {
        $edit_data = Subcategory::find($id);
        $categories = Category::displayOrdered()->select('id','name')->get();
        return view('backEnd.subcategory.edit',compact('edit_data','categories'));
    }
    
    public function update(Request $request)
    {
        $this->validate($request, [
            'category_id' => 'required',
            'subcategoryName' => 'required',
            'status' => 'required|in:0,1',
            'show_on_homepage' => 'required|in:0,1',
            'sort_order' => 'nullable|integer|min:0',
            'seo_h1' => 'nullable|string|max:255',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'seo_intro' => 'nullable|string|max:2000',
            'full_description' => ['nullable', 'string', new \App\Rules\RichTextImagesHaveAlt],
            'image_alt' => 'nullable|string|max:255',
            'image' => ImageUpload::rules('category'),
        ]);
        $update_data = Subcategory::findOrFail($request->id);
        $input = $request->all();

        $input['slug'] = strtolower(preg_replace('/\s+/', '-', $request->subcategoryName));
        $input['slug'] = str_replace('/', '', $input['slug']);
        $input['status'] = (int) $request->input('status');
        $input['show_on_homepage'] = (int) $request->input('show_on_homepage');
        $input['sort_order'] = $request->filled('sort_order') ? (int) $request->sort_order : 0;
        $input['seo_h1'] = SeoText::plain($request->seo_h1);
        $input['meta_title'] = SeoText::plain($request->meta_title);
        $input['meta_description'] = SeoText::plain($request->meta_description);
        $input['seo_intro'] = SeoText::plainParagraphs($request->seo_intro);
        
        CategoryImage::saveFor($update_data, $input, $request);
        $this->clearFrontendCategoryCache();

        Toastr::success('Success','Data update successfully');
        return redirect()->route('subcategories.index');
    }
 
    public function inactive(Request $request)
    {
        $inactive = Subcategory::find($request->hidden_id);
        $inactive->status = 0;
        $inactive->save();
        $this->clearFrontendCategoryCache();
        Toastr::success('Success','Data inactive successfully');
        return redirect()->back();
    }
    public function active(Request $request)
    {
        $active = Subcategory::find($request->hidden_id);
        $active->status = 1;
        $active->save();
        $this->clearFrontendCategoryCache();
        Toastr::success('Success','Data active successfully');
        return redirect()->back();
    }
    public function destroy(Request $request)
{
    try {
        $id = $request->id ?? $request->hidden_id;

        if (!$id) {
            Toastr::error('Error', 'Invalid subcategory ID!');
            return redirect()->back();
        }

        $subcategory = Subcategory::find($id);

        if (!$subcategory) {
            Toastr::error('Error', 'Subcategory not found!');
            return redirect()->back();
        }

        $subcategory->delete();
        CategoryImage::remove('subcategory', $subcategory->image);
        $this->clearFrontendCategoryCache();
        Toastr::success('Success', 'Subcategory deleted successfully');
        return redirect()->back();

    } catch (\Exception $e) {
        Toastr::error('Error', $e->getMessage());
        return redirect()->back();
    }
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

