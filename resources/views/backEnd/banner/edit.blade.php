@extends('backEnd.layouts.master')
@section('title','Edit Banner')

@section('css')
<style>
    /* 1. PROFESSIONAL CARD CONTAINER */
    .studio-card {
        background: var(--spice-surface);
        border-radius: 12px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        border: 1px solid var(--spice-border);
        overflow: hidden;
    }

    /* 2. REAL VIEW IMAGE CANVAS (FIXED) */
    .image-canvas-wrapper {
        background-color: var(--spice-section);
        /* Checkerboard pattern for transparency */
        background-image:
            linear-gradient(45deg, var(--spice-border) 25%, transparent 25%),
            linear-gradient(-45deg, #e2e8f0 25%, transparent 25%),
            linear-gradient(45deg, transparent 75%, #e2e8f0 75%),
            linear-gradient(-45deg, transparent 75%, #e2e8f0 75%);
        background-size: 20px 20px;
        background-position: 0 0, 0 10px, 10px -10px, -10px 0px;
        
        /* Removed padding to let image fill area */
        padding: 0; 
        
        position: relative;
        text-align: center;
        border-bottom: 1px solid var(--spice-border);
        /* Changed from min-height to allow content to dictate height, 
           but keeping a flexible display */
        display: flex;
        justify-content: center;
        align-items: center;
        width: 100%;
        overflow: hidden; /* Ensures no spillover */
    }

    .real-view-image {
        width: 100%; /* Forces image to take full width */
        height: auto; /* Maintains aspect ratio */
        display: block;
        /* Removed max-height restriction to allow full viewing of large banners, 
           or you can set it if you want to limit vertical scrolling */
    }
    .real-view-image[hidden], .banner-preview-empty[hidden] { display: none; }
    .banner-preview-empty { padding: 40px 16px 75px; color: var(--spice-muted); }
    
    /* Upload Button Overlay */
    .upload-overlay-btn {
        position: absolute;
        bottom: 20px;
        right: 20px;
        background: rgba(255, 255, 255, 0.95);
        color: var(--spice-text);
        padding: 10px 24px;
        border-radius: 50px; /* Pill shape for modern look */
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        cursor: pointer;
        font-weight: 600;
        font-size: 13px;
        transition: all 0.2s;
        border: 1px solid var(--spice-border);
        z-index: 10;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .upload-overlay-btn:hover {
        background: var(--spice-surface);
        transform: translateY(-2px);
        box-shadow: 0 6px 15px rgba(0,0,0,0.2);
    }

    /* 3. MODERN CATEGORY TAGS */
    .category-label {
        font-size: 11px;
        text-transform: uppercase;
        color: var(--spice-muted);
        letter-spacing: 0.8px;
        font-weight: 700;
        margin-bottom: 12px;
        display: block;
    }
    
    .radio-tile-group {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
    }
    .radio-input {
        display: none;
    }
    .radio-tile {
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 10px 20px;
        background-color: var(--spice-surface);
        border: 1px solid var(--spice-border);
        border-radius: 6px;
        cursor: pointer;
        transition: all 0.2s ease;
        color: var(--spice-muted);
        font-weight: 600;
        font-size: 13px;
    }
    .radio-tile:hover {
        border-color: var(--spice-muted);
        background-color: var(--spice-page);
    }
    /* Active State */
    .radio-input:checked + .radio-tile {
        background-color: #2563eb;
        border-color: #2563eb;
        color: white;
        box-shadow: 0 4px 10px rgba(37, 99, 235, 0.2);
    }

    /* 4. SETTINGS AREA */
    .settings-area {
        padding: 30px;
    }
    .input-clean {
        background: var(--spice-page);
        border: 1px solid var(--spice-border);
        padding: 12px 15px;
        border-radius: 8px;
        font-size: 14px;
        color: var(--spice-text);
        transition: all 0.2s;
    }
    .input-clean:focus {
        background: var(--spice-surface);
        border-color: #2563eb;
        box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
    }
</style>
@endsection

@section('content')
<div class="container-fluid py-4">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold m-0 text-dark">Edit Banner</h4>
            <span class="text-muted small">Update visual content & links</span>
        </div>
        <div class="d-flex gap-2">
            <a href="{{route('banners.index')}}" class="btn btn-light border fw-bold text-secondary px-3">
                Cancel
            </a>
            <button type="submit" form="bannerForm" class="btn btn-primary fw-bold px-4 shadow-sm">
                <i class="fe-save me-1"></i> Save Changes
            </button>
        </div>
    </div>

    <form action="{{route('banners.update')}}" method="POST" id="bannerForm" enctype="multipart/form-data">
        @csrf
        <input type="hidden" value="{{$edit_data->id}}" name="id">

        <div class="row justify-content-center">
            <div class="col-xl-9 col-lg-10">
                
                <div class="studio-card">
                    
                    <div class="image-canvas-wrapper">
                        @php
                            $image = $edit_data->media();
                        @endphp
                        <div id="emptyState" class="banner-preview-empty" @if($image) hidden @endif>
                            The current image is unavailable. Choose a replacement to update this banner.
                        </div>
                        <img id="realPreview" @if($image) src="{{ $image->url() }}" @else hidden @endif class="real-view-image"
                             alt="{{ $edit_data->image_alt ?: 'Banner Preview' }}"
                             onload="this.hidden = false; document.getElementById('emptyState').hidden = true;"
                             onerror="this.hidden = true; document.getElementById('emptyState').hidden = false;">
                        
                        <label class="upload-overlay-btn" for="imageUpload">
                            <i class="fe-camera"></i> <span>Change Image</span>
                        </label>
                        <input type="file" data-image-purpose="banner" data-image-gif data-image-hint="banner-image-feedback" data-image-preview="realPreview" data-image-empty="emptyState" name="image" id="imageUpload" class="d-none" accept="image/jpeg,image/png,image/webp,image/gif">
                    </div>
                    <div id="banner-image-feedback" class="px-3 py-2"></div>
                    @error('image')
                        <div class="text-center bg-soft-danger text-danger p-2 small fw-bold" role="alert">{{ $message }}</div>
                    @enderror

                    <div class="settings-area">
                        {{-- Every banner type (hero slide or ad) has its own alt text. --}}
                        @include('backEnd.partials.image-alt-field', ['altField' => [
                            'name'         => 'image_alt',
                            'value'        => $edit_data->image_alt,
                            'labelClass'   => 'category-label',
                            'class'        => 'input-clean',
                            'wrapperClass' => 'mb-4',
                        ]])
                        <div class="row g-4">

                            <div class="col-lg-7">
                                <label class="category-label">Select Placement Category</label>
                                <div class="radio-tile-group">
                                    @foreach($categories as $cat)
                                        <label>
                                            <input type="radio" 
                                                   name="category_id" data-image-category="{{ \App\Support\ImageUpload::bannerProfile((int) $cat->id, $cat->placement_key) }}"
                                                   class="radio-input" 
                                                   value="{{$cat->id}}"
                                                   @if(old('category_id', $edit_data->category_id) == $cat->id) checked @endif>
                                            <span class="radio-tile">
                                                {{$cat->name}}
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('category_id') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                                <small class="text-muted d-block mt-2">Hero Top Banner and Hero Bottom Banner appear beside the homepage hero. Use a wide strip image, around 1600 × 220 pixels.</small>
                            </div>

                            <div class="col-lg-5 ps-lg-4 border-start-lg">
                                <div class="mb-4">
                                    <label class="category-label">Destination URL</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="fe-link"></i></span>
                                        <input type="text" class="form-control input-clean border-start-0" name="link" value="{{$edit_data->link}}" placeholder="https://example.com/offer">
                                    </div>
                                    @error('link') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                </div>

                                <div>
                                    <label class="category-label">Publication Status</label>
                                    <div class="d-flex align-items-center justify-content-between p-3 rounded border bg-light">
                                        <div>
                                            <span class="fw-bold text-dark d-block" style="font-size: 14px;">Active Mode</span>
                                            <small class="text-muted" style="font-size: 12px;">Visible on website</small>
                                        </div>
                                        <div class="form-check form-switch">
                                            <input type="hidden" name="status" value="0">
                                            <input class="form-check-input" type="checkbox" name="status" value="1" @checked(old('status', $edit_data->status)==1) style="width: 3em; height: 1.5em; cursor:pointer;">
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>

                        {{-- SLIDER CONTENT FIELDS --}}
                        <div id="sliderContentFields" class="row g-3 mt-3" @if($edit_data->category_id != 1) style="display:none!important;" @endif>
                            <div class="col-12">
                                <hr>
                                <p class="category-label mb-3" style="font-size:12px;color:#2563eb;">Hero Slider Content (optional)</p>
                            </div>
                            <div class="col-md-6">
                                <label class="category-label">Title</label>
                                <input type="text" class="form-control input-clean" name="title" value="{{ old('title', $edit_data->title) }}" placeholder="Premium Cat Food &amp; Accessories">
                            </div>
                            <div class="col-md-6">
                                <label class="category-label">Highlight Text (orange)</label>
                                <input type="text" class="form-control input-clean" name="highlight_text" value="{{ old('highlight_text', $edit_data->highlight_text) }}" placeholder="in Bangladesh">
                            </div>
                            <div class="col-md-12">
                                <label class="category-label">Description</label>
                                <textarea class="form-control input-clean" name="description" rows="2" placeholder="Short description shown below the title">{{ old('description', $edit_data->description) }}</textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="category-label">Button Text</label>
                                <input type="text" class="form-control input-clean" name="button_text" value="{{ old('button_text', $edit_data->button_text) }}" placeholder="Shop Now">
                            </div>
                            <div class="col-md-5">
                                <label class="category-label">Button URL (leave blank to use Destination URL)</label>
                                <input type="text" class="form-control input-clean" name="button_link" value="{{ old('button_link', $edit_data->button_link) }}" placeholder="https://...">
                            </div>
                            <div class="col-md-3">
                                <label class="category-label">Sort Order</label>
                                <input type="number" class="form-control input-clean" name="sort_order" value="{{ old('sort_order', $edit_data->sort_order ?? 0) }}" min="0">
                            </div>
                        </div>

                    </div>
                    </div>
            </div>
        </div>
    </form>
</div>
@endsection

@section('script')
<script>
    var SLIDER_CATEGORY_ID = @json((string) \App\Models\BannerCategory::SLIDER);
    function toggleSliderFields() {
        var selected = document.querySelector('input[name="category_id"]:checked');
        var fields = document.getElementById('sliderContentFields');
        if (selected && selected.value === SLIDER_CATEGORY_ID) {
            fields.style.removeProperty('display');
            fields.style.display = 'flex';
            fields.style.flexWrap = 'wrap';
        } else {
            fields.style.display = 'none';
        }
    }
    document.querySelectorAll('input[name="category_id"]').forEach(function(radio) {
        radio.addEventListener('change', toggleSliderFields);
    });
    toggleSliderFields();
</script>
@endsection
