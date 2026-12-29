<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ImageUpload;
use App\Support\StoreFiles;
use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\CampaignReview;
use App\Models\Campaign;
use Toastr;
use Str;
use Illuminate\Support\Facades\DB;

class CampaignController extends Controller
{
    public function index(Request $request)
    {
        $show_data = Campaign::orderBy('id','DESC')->get();
        return view('backEnd.campaign.index',compact('show_data'));
    }
    public function create()
    {
        $products = Product::where(['status'=>1])->select('id','name','status')->get();
        return view('backEnd.campaign.create',compact('products'));
    }
    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required',
            'short_description' => ['nullable', new \App\Rules\RichTextImagesHaveAlt],
            'description' => ['nullable', new \App\Rules\RichTextImagesHaveAlt],
            'banner' => ImageUpload::rules('campaign'),
            'image_one' => ImageUpload::rules('campaign'),
            'image_two' => ImageUpload::rules('campaign'),
            'image_three' => ImageUpload::rules('campaign'),
            'product_id' => 'required|array|min:1|exists:products,id',
            'image.*' => ImageUpload::rules('campaign'),
            'review' => 'required',
            'deadline' => 'nullable|date|after:now', // Ensure deadline is a future date
            'top_title_1' => 'nullable|string|max:255',
            'top_title_2' => 'nullable|string|max:255',
            'heading_1' => 'nullable|string|max:255',
            'feature_1' => 'nullable|string|max:255',
            'feature_2' => 'nullable|string|max:255',
            'heading_2' => 'nullable|string|max:255',
            'heading_3' => 'nullable|string|max:255',
            'heading_4' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:255',
            'billing_details' => 'nullable|string|max:255',
            // Banner and Image One are required on the form, so their alt text is too.
            'banner_alt' => 'required|string|max:255',
            'image_one_alt' => 'required|string|max:255',
            'image_two_alt' => 'nullable|string|max:255',
            'image_three_alt' => 'nullable|string|max:255',
            'image_alt' => 'nullable|array',
            'image_alt.*' => 'nullable|string|max:255',
        ]);
        $this->requireReviewImageAlts($request);

        // Prepare the input data (review-image alts belong to campaign_reviews, not campaigns)
        $input = $request->except('image', 'product_id', 'image_alt');
        $input['status'] = true; // Set status to true if not checked
    
        // Handle the first selected product ID
        $firstProductId = $request->product_id[0];
        $input['product_id'] = $firstProductId;
    
        foreach (['banner', 'image_one', 'image_two', 'image_three'] as $field) {
            if ($request->hasFile($field)) {
                $input[$field] = 'public/'.ImageUpload::store($request->file($field), 'uploads/campaign', $field);
            }
        }

        // Create slug
        $input['slug'] = strtolower(Str::slug($request->name));
        $input['video'] = $this->getYouTubeVideoId($request->video);
    
        // Create a new campaign
        $campaign = Campaign::create($input);
        // Attach remaining selected products to the pivot table
        $remainingProductIds = array_slice($request->product_id, 1);
        if (!empty($remainingProductIds)) {
            $campaign->products()->attach($remainingProductIds);
        }
    
        // Handle additional images (review images)
        if ($request->hasFile('image')) {
            foreach ($request->file('image') as $key => $image) {
                if (!$image) {
                    continue; // empty row
                }
                $imageUrl = 'public/'.ImageUpload::store($image, 'uploads/campaign', "image.$key");

                $pimage = new CampaignReview();
                $pimage->campaign_id = $campaign->id;
                $pimage->image = $imageUrl;
                $pimage->image_alt = $request->input("image_alt.$key");
                $pimage->save();
            }
        }
    
        Toastr::success('Success', 'Campaign created successfully');
        return redirect()->route('campaign.index');
    }

    
    
    public function edit($id)
    {
        // Fetch the campaign with its related images and products
        $edit_data = Campaign::with('images')->findOrFail($id);
    
     
        $select_products = DB::select('
            SELECT products.id, products.name, products.status 
            FROM products
            INNER JOIN campaign_product ON products.id = campaign_product.product_id
            WHERE campaign_product.campaign_id = ?
        ', [$id]);

    
        // Fetch all available products
        $products = Product::where('status', 1)->select('id', 'name', 'status')->get();
    
        return view('backEnd.campaign.edit', compact('edit_data', 'products','select_products'));
    }

    
    public function update(Request $request)
    { 
         $this->validate($request, [
            'name' => 'required',
            'short_description' => ['nullable', new \App\Rules\RichTextImagesHaveAlt],
            'description' => ['nullable', new \App\Rules\RichTextImagesHaveAlt],
            'banner' => ImageUpload::rules('campaign'),
            'image_one' => ImageUpload::rules('campaign'),
            'image_two' => ImageUpload::rules('campaign'),
            'image_three' => ImageUpload::rules('campaign'),
            'product_id' => 'required|array|min:1|exists:products,id',
            'image.*' => ImageUpload::rules('campaign'),
            'review' => 'required',
            'deadline' => 'nullable|date',
            'top_title_1' => 'nullable|string|max:255',
            'top_title_2' => 'nullable|string|max:255',
            'heading_1' => 'nullable|string|max:255',
            'feature_1' => 'nullable|string|max:255',
            'feature_2' => 'nullable|string|max:255',
            'heading_2' => 'nullable|string|max:255',
            'heading_3' => 'nullable|string|max:255',
            'heading_4' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:255',
            'billing_details' => 'nullable|string|max:255',
            'banner_alt' => 'nullable|string|max:255',
            'image_one_alt' => 'nullable|string|max:255',
            'image_two_alt' => 'nullable|string|max:255',
            'image_three_alt' => 'nullable|string|max:255',
            'image_alt' => 'nullable|array',
            'image_alt.*' => 'nullable|string|max:255',
            'review_alt' => 'nullable|array',
            'review_alt.*' => 'nullable|string|max:255',
        ]);
        // image one
        $update_data = Campaign::find($request->hidden_id);
        // Review-image alts belong to campaign_reviews, not campaigns.
        $input = $request->except('hidden_id','product_ids','files','image','image_alt','review_alt');
        $input['status'] = $request->has('status') ? 1 : 0;
        $input['video'] = $this->getYouTubeVideoId($request->video);
        $input['product_id'] = $request->product_id[0];
        
        foreach (['banner', 'image_one', 'image_two', 'image_three'] as $field) {
            if ($request->hasFile($field)) {
                $input[$field] = 'public/'.ImageUpload::store($request->file($field), 'uploads/campaign', $field);
            }
        }

        // image four
        $input['slug'] = strtolower(Str::slug($request->name));
        $input['video'] = $this->getYouTubeVideoId($request->video);
        $update_data = Campaign::find($request->hidden_id);
        $update_data->update($input);
        
        // Sync remaining selected products to the pivot table
        $remainingProductIds = array_slice($request->product_id, 1);
        $update_data->products()->sync($remainingProductIds);

        // Alt text of review images already on this landing page.
        foreach ((array) $request->input('review_alt', []) as $reviewId => $alt) {
            CampaignReview::where('id', $reviewId)
                ->where('campaign_id', $update_data->id)
                ->update(['image_alt' => $alt !== null && trim($alt) !== '' ? $alt : null]);
        }

        $images = $request->file('image');
        if($images){
            foreach ($images as $key => $image) {
                if (!$image) {
                    continue; // empty row
                }
                $imageUrl = 'public/'.ImageUpload::store($image, 'uploads/campaign', "image.$key");

                $pimage             = new CampaignReview();
                $pimage->campaign_id = $update_data->id;
                $pimage->image      = $imageUrl;
                $pimage->image_alt  = $request->input("image_alt.$key");
                $pimage->save();
            }
        }

        Toastr::success('Success','Data update successfully');
        return redirect()->route('campaign.index');
    }
 
    public function inactive(Request $request)
    {
        $inactive = Campaign::find($request->hidden_id);
        $inactive->status = 0;
        $inactive->save();
        Toastr::success('Success','Data inactive successfully');
        return redirect()->back();
    }
    public function active(Request $request)
    {
        $active = Campaign::find($request->hidden_id);
        $active->status = 1;
        $active->save();
        Toastr::success('Success','Data active successfully');
        return redirect()->back();
    }
    public function destroy(Request $request)
    {
       
        $delete_data = Campaign::find($request->hidden_id);
        $delete_data->delete();
        
        $campaign = Product::whereNotNull('campaign_id')->get();
        foreach($campaign as $key=>$value){
            $product = Product::find($value->id);
            $product->campaign_id = null;
            $product->save();
        }
        Toastr::success('Success','Data delete successfully');
        return redirect()->back();
    }
    public function imgdestroy(Request $request)
    { 
        $delete_data = CampaignReview::find($request->id);
        StoreFiles::delete($delete_data->image);
        $delete_data->delete();
        Toastr::success('Success','Data delete successfully');
        return redirect()->back();
    }

    /** Review images are required when creating a landing page, so each uploaded one needs alt text. */
    private function requireReviewImageAlts(Request $request): void
    {
        foreach ((array) $request->file('image') as $key => $image) {
            if ($image && trim((string) $request->input("image_alt.$key")) === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'image_alt' => 'Please add alt text for each review image.',
                ]);
            }
        }
    }

    public function getYouTubeVideoId($input)
    {
        // Check if the input is a valid YouTube video ID (11 characters long)
        if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $input)) {
            return $input; // Return the ID directly if it's valid
        }
    
        // Regular expression to match YouTube video URLs
        $pattern = '/(?:https?:\/\/)?(?:www\.)?(?:youtube\.com\/(?:[^\/\n\s]+\/\S+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([a-zA-Z0-9_-]{11})/';
        
        // Execute the regex pattern
        preg_match($pattern, $input, $matches);
        
        // Check if a match was found and return the video ID or null
        return isset($matches[1]) ? $matches[1] : null;
    }

}
