<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use App\Models\BannerCategory;
use App\Models\Banner;
use App\Support\BannerImage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Toastr;
class BannerController extends Controller
{
    function __construct()
    {
         $this->middleware('permission:banner-list|banner-create|banner-edit|banner-delete', ['only' => ['index','store']]);
         $this->middleware('permission:banner-create', ['only' => ['create','store']]);
         $this->middleware('permission:banner-edit', ['only' => ['edit','update','active','inactive']]);
         $this->middleware('permission:banner-delete', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $data = Banner::orderBy('id','DESC')->with('category')->get();
        return view('backEnd.banner.index',compact('data'));
    }
    public function create()
    {
        $categories = BannerCategory::orderBy('id','DESC')->get();
        return view('backEnd.banner.create',compact('categories'));
    }
    public function store(Request $request)
    {
        $input = $this->validatedBanner($request, true);
        $input['image'] = BannerImage::store($request->file('image'));

        try {
            DB::transaction(function () use ($input) {
                $this->assertPlacementAvailable((int) $input['category_id'], $input['status']);
                if (! Banner::create($input)->exists) {
                    throw new \RuntimeException('Banner creation was cancelled.');
                }
                $this->afterSave();
            });
        } catch (\Throwable $exception) {
            BannerImage::discard($input['image']);
            throw $exception;
        }

        Toastr::success('Banner created successfully.', 'Success');
        return redirect()->route('banners.index');
    }
    
    public function edit($id)
    {
        $edit_data = Banner::findOrFail($id);
        $categories = BannerCategory::all();
        return view('backEnd.banner.edit',compact('edit_data','categories'));
    }
    
    public function update(Request $request)
    {
        $input = $this->validatedBanner($request, false);
        $id = (int) $request->validate(['id' => 'required|integer|exists:banners,id'])['id'];
        if ($request->hasFile('image')) {
            $input['image'] = BannerImage::store($request->file('image'));
        }

        try {
            DB::transaction(function () use ($id, $input) {
                $this->assertPlacementAvailable((int) $input['category_id'], $input['status'], $id);
                $banner = Banner::lockForUpdate()->findOrFail($id);
                $previousImage = $banner->image;
                if (! $banner->update($input)) {
                    throw new \RuntimeException('Banner update was cancelled.');
                }
                $this->afterSave(isset($input['image']) ? $previousImage : null);
            });
        } catch (\Throwable $exception) {
            if (isset($input['image'])) {
                BannerImage::discard($input['image']);
            }
            throw $exception;
        }

        Toastr::success('Banner updated successfully.', 'Success');
        return redirect()->route('banners.index');
    }
 
    public function inactive(Request $request)
    {
        $inactive = Banner::findOrFail($request->hidden_id);
        $inactive->status = 0;
        $inactive->save();
        Toastr::success('Success','Data inactive successfully');
        return redirect()->back();
    }
    public function active(Request $request)
    {
        DB::transaction(function () use ($request) {
            $active = Banner::findOrFail($request->hidden_id);
            $this->assertPlacementAvailable((int) $active->category_id, 1, $active->id);
            $active->status = 1;
            $active->save();
            $this->afterSave();
        });
        Toastr::success('Success','Data active successfully');
        return redirect()->back();
    }
    public function destroy(Request $request)
    {
        $delete_data = Banner::findOrFail($request->hidden_id);
        $delete_data->delete();
        Toastr::success('Success','Data delete successfully');
        return redirect()->back();
    }

    private function validatedBanner(Request $request, bool $creating): array
    {
        $category = BannerCategory::find($request->integer('category_id'));
        $profile = ImageUpload::bannerProfile($category?->id, $category?->placement_key);
        $input = $request->validate([
            'category_id' => 'required|integer|exists:banner_categories,id',
            'link' => 'required|string|max:255',
            'image_alt' => ($creating ? 'required' : 'nullable').'|string|max:255',
            'image' => ImageUpload::rules($profile, $creating, gif: true),
            'status' => 'sometimes|boolean',
            'title' => 'nullable|string|max:255',
            'highlight_text' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'button_text' => 'nullable|string|max:255',
            'button_link' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
        ], [
            'image.dimensions' => 'The banner must be no larger than 6000 × 6000 pixels.',
            'image.uploaded' => 'The server did not receive the full image. Check the file size and try again.',
        ]);
        $link = trim($input['link']);
        $this->validateDestination($link, 'link');
        if (filled($input['button_link'] ?? null)) {
            $this->validateDestination(trim($input['button_link']), 'button_link');
        }
        unset($input['image']);
        $input['link'] = $link;
        $input['status'] = $request->boolean('status') ? 1 : 0;
        return $input;
    }

    private function validateDestination(string $link, string $field): void
    {
        if (! Banner::allowsDestination($link)) {
            throw ValidationException::withMessages([$field => 'Enter a safe website URL or local path.']);
        }
    }

    private function assertPlacementAvailable(int $categoryId, int $status, ?int $exceptId = null): void
    {
        $category = BannerCategory::query()->whereKey($categoryId)->lockForUpdate()->firstOrFail();
        if (! $status || ! in_array($category->placement_key, [BannerCategory::HERO_TOP, BannerCategory::HERO_BOTTOM], true)) {
            return;
        }
        if (Banner::query()->where('category_id', $categoryId)->where('status', 1)
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))->exists()) {
            throw ValidationException::withMessages([
                'category_id' => 'Another active banner already exists for this placement.',
            ]);
        }
    }

    private function afterSave(?string $previousImage = null): void
    {
        DB::afterCommit(function () use ($previousImage) {
            try {
                Cache::forget(Banner::HOMEPAGE_CACHE_KEY);
                if ($previousImage !== null) {
                    BannerImage::removeUnused($previousImage);
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        });
    }
}
