<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use App\Models\Popup;
use App\Support\SafeUpload;
use App\Support\StoreFiles;
use Illuminate\Support\Facades\File; 
use Toastr;

class PopupController extends Controller
{
    public function index()
    {
        $popups = Popup::latest()->get();
        return view('backEnd.popup.index', compact('popups'));
    }

    public function store(Request $request)
    {
        // ভ্যালিডেশন - শুধু ইমেজ বাধ্যতামূলক
        $request->validate([
            'image' => ImageUpload::rules('popup', true, gif: true),
            'image_alt' => 'required|string|max:255',
        ]);

        try {
            $popup = new Popup();

            // ইমেজ আপলোড
            if ($request->hasFile('image')) {
                $popup->image = $this->storeImage($request);
            }

            $popup->image_alt = $request->image_alt;
            $popup->title = $request->title ?: 'Promo Popup';
            $popup->description = $request->description;
            $popup->btn_text = $request->btn_text;
            $popup->offer_end_text = $request->offer_end_text;
            $popup->link = $request->link;
            $popup->status = $request->has('status') ? 1 : 0;
            $popup->save();

            if(function_exists('toastr')){
                \Toastr::success('Popup Created Successfully');
            }
            return redirect()->back()->with('success', 'Popup Created Successfully');

        } catch (\Exception $e) {
            // যদি কোনো ইন্টারনাল এরর হয়
            return redirect()->back()->with('error', 'Error: ' . $e->getMessage());
        }
    }

    public function edit($id)
    {
        $edit = Popup::find($id);
        return view('backEnd.popup.edit', compact('edit'));
    }

    public function update(Request $request)
    {
        $request->validate([
            'hidden_id' => 'required|integer|exists:popups,id',
            'image'     => ImageUpload::rules('popup', gif: true),
            'image_alt' => 'nullable|string|max:255',
        ]);

        $popup = Popup::findOrFail($request->hidden_id);

        $previous = $popup->image;
        if ($request->hasFile('image')) {
            $popup->image = $this->storeImage($request);
        }

        $popup->image_alt = $request->image_alt;
        $popup->title = $request->title ?: 'Promo Popup';
        $popup->description = $request->description;
            $popup->btn_text = $request->btn_text;
            $popup->offer_end_text = $request->offer_end_text;
            $popup->link = $request->link;
            $popup->status = $request->has('status') ? 1 : 0;
        $popup->save();
        if ($previous !== $popup->image && preg_match('~^uploads/popup/[^/\\\\]+$~D', StoreFiles::common($previous))
            && ! Popup::where('image', $previous)->exists()) {
            StoreFiles::delete($previous);
        }

        if(function_exists('toastr')){
            \Toastr::success('Popup Updated Successfully');
        }
        return redirect()->route('admin.popup.index');
    }

    public function status($id)
    {
        $popup = Popup::find($id);
        $popup->status = $popup->status == 1 ? 0 : 1;
        $popup->save();
        
        if(function_exists('toastr')){
            \Toastr::success('Status Changed');
        }
        return redirect()->back();
    }

    public function destroy($id)
    {
        $popup = Popup::find($id);
        StoreFiles::delete($popup->image);
        $popup->delete();
        
        if(function_exists('toastr')){
            \Toastr::success('Popup Deleted');
        }
        return redirect()->back();
    }

    private function storeImage(Request $request): string
    {
        $folder = StoreFiles::folder('uploads/popup');

        return $folder.'/'.SafeUpload::move($request->file('image'), public_path($folder), '', SafeUpload::IMAGES, 'image');
    }
}
