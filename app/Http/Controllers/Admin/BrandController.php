<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ImageUpload;
use App\Support\StoreFiles;
use Illuminate\Http\Request;
use App\Models\Brand;
use Toastr;
class BrandController extends Controller
{
    
    public function index(Request $request)
    {
        $data = Brand::orderBy('id','DESC')->get();
        return view('backEnd.brand.index',compact('data'));
    }
    public function create()
    {
        return view('backEnd.brand.create');
    }
    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required',
            'image' => ImageUpload::rules('brand'),
            'status' => 'required',
            'image_alt' => 'nullable|string|max:255',
            'seo_title' => 'nullable|string|max:255',
            'seo_h1' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:500',
            'seo_content' => 'nullable|string',
        ]);
        $imageUrl = $request->hasFile('image')
            ? 'public/'.ImageUpload::store($request->file('image'), 'uploads/brand', 'image', 600)
            : null;

        $input = $request->all();
        $input['slug'] = strtolower(preg_replace('/\s+/u', '-', trim($request->name)));
        $input['image'] = $imageUrl;
        Brand::create($input);
        Toastr::success('Success','Data insert successfully');
        return redirect()->route('brands.index');
    }
    
    public function edit($id)
    {
        $edit_data = Brand::find($id);
        return view('backEnd.brand.edit',compact('edit_data'));
    }
    
    public function update(Request $request)
    {
        $this->validate($request, [
            'name' => 'required',
            'image' => ImageUpload::rules('brand'),
            'image_alt' => 'nullable|string|max:255',
            'seo_title' => 'nullable|string|max:255',
            'seo_h1' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:500',
            'seo_content' => 'nullable|string',
        ]);
        $update_data = Brand::find($request->id);
        $input = $request->all();
        $previous = $update_data->image;
        $input['image'] = $request->hasFile('image')
            ? 'public/'.ImageUpload::store($request->file('image'), 'uploads/brand', 'image', 600)
            : $previous;
        $input['status'] = $request->status?1:0;
        $update_data->update($input);
        if ($previous !== $update_data->image && preg_match('~^public/uploads/brand/[^/\\\\]+$~D', StoreFiles::common($previous))
            && ! Brand::where('image', $previous)->exists()) {
            StoreFiles::delete($previous);
        }

        Toastr::success('Success','Data update successfully');
        return redirect()->route('brands.index');
    }
 
    public function inactive(Request $request)
    {
        $inactive = Brand::find($request->hidden_id);
        $inactive->status = 0;
        $inactive->save();
        Toastr::success('Success','Data inactive successfully');
        return redirect()->back();
    }
    public function active(Request $request)
    {
        $active = Brand::find($request->hidden_id);
        $active->status = 1;
        $active->save();
        Toastr::success('Success','Data active successfully');
        return redirect()->back();
    }
    public function destroy(Request $request)
    {
        $delete_data = Brand::find($request->hidden_id);
        $delete_data->delete();
        Toastr::success('Success','Data delete successfully');
        return redirect()->back();
    }
}
