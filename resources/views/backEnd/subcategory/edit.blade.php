@extends('backEnd.layouts.master')
@section('title','Edit Subcategory')

@section('css')
<link href="{{asset('public/backEnd')}}/assets/libs/select2/css/select2.min.css" rel="stylesheet" type="text/css" />
<link href="{{asset('public/backEnd')}}/assets/libs/summernote/summernote-lite.min.css" rel="stylesheet" type="text/css" />

<style>
    /* Premium Card Design */
    .card {
        border: none;
        box-shadow: 0 0 20px rgba(18, 38, 63, 0.03);
        border-radius: 12px;
        background: var(--spice-surface);
    }
    .card-header {
        background: var(--spice-surface);
        border-bottom: 1px solid var(--spice-section);
        padding: 20px 25px;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .card-title {
        font-size: 16px;
        font-weight: 700;
        color: var(--spice-text);
        margin: 0;
    }
    .header-icon {
        width: 35px;
        height: 35px;
        background: rgba(114, 124, 245, 0.1);
        color: var(--spice-primary);
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
    }

    /* Form Styles */
    .form-label {
        font-weight: 600;
        font-size: 13px;
        color: var(--spice-muted);
        margin-bottom: 8px;
    }
    .form-control, .form-select {
        background-color: var(--spice-page);
        border: 1px solid var(--spice-section);
        padding: 12px 15px;
        border-radius: 8px;
        font-size: 14px;
        color: var(--spice-text);
        transition: all 0.3s;
    }
    .form-control:focus {
        background-color: var(--spice-surface);
        border-color: var(--spice-primary);
        box-shadow: 0 0 0 4px rgba(114, 124, 245, 0.1);
    }

    /* Select2 Customization */
    .select2-container--default .select2-selection--single {
        background-color: var(--spice-page);
        border: 1px solid var(--spice-section);
        border-radius: 8px;
        height: 46px;
        display: flex;
        align-items: center;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        padding-left: 15px;
        color: var(--spice-text);
        font-size: 14px;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 44px;
        right: 10px;
    }

    /* Toggle Switch */
    .switch { position: relative; display: inline-block; width: 46px; height: 24px; }
    .switch input { opacity: 0; width: 0; height: 0; }
    .slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: var(--spice-section); transition: .4s; border-radius: 34px; border: 1px solid var(--spice-border); }
    .slider:before { position: absolute; content: ""; height: 18px; width: 18px; left: 2px; bottom: 2px; background-color: white; transition: .4s; border-radius: 50%; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    input:checked + .slider { background-color: #0acf97; border-color: #0acf97; }
    input:checked + .slider:before { transform: translateX(22px); }

    /* Button Style */
    .btn-submit {
        background: linear-gradient(45deg, #0acf97, #06b6d4);
        border: none;
        color: white;
        padding: 12px;
        font-weight: 600;
        letter-spacing: 0.5px;
        box-shadow: 0 4px 15px rgba(10, 207, 151, 0.3);
        transition: 0.3s;
    }
    .btn-submit:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(10, 207, 151, 0.4);
    }
</style>
@endsection

@section('content')
<div class="container-fluid">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-flex align-items-center justify-content-between py-4">
                <div>
                    <h4 class="page-title mb-1 text-dark fw-bold">Edit Subcategory: {{ $edit_data->subcategoryName }}</h4>
                    <p class="text-muted font-size-13 mb-0">Update subcategory details and configuration.</p>
                </div>
                <div class="page-title-right">
                    <a href="{{route('subcategories.index')}}" class="btn btn-light rounded-pill border shadow-sm px-4">
                        <i class="fe-arrow-left me-1"></i> Back to List
                    </a>
                </div>
            </div>
        </div>
    </div>

    <form action="{{route('subcategories.update')}}" method="POST" name="editForm" enctype="multipart/form-data" data-parsley-validate>
        @csrf
        <input type="hidden" value="{{$edit_data->id}}" name="id">

        <div class="row">
            
            <div class="col-lg-8">
                
                <div class="card mb-4">
                    <div class="card-header">
                        <div class="header-icon"><i class="fe-edit"></i></div>
                        <h5 class="card-title">Basic Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group mb-4">
                                    <label for="category_id" class="form-label">Parent Category <span class="text-danger">*</span></label>
                                    <select class="form-control select2 @error('category_id') is-invalid @enderror" 
                                            id="category_id" name="category_id" required>
                                        <option value="">Select Category</option>
                                        @foreach($categories as $category)
                                            <option value="{{ $category->id }}" {{ $edit_data->category_id == $category->id ? 'selected' : '' }}>
                                                {{ $category->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('category_id')
                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group mb-4">
                                    <label for="subcategoryName" class="form-label">Subcategory Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control @error('subcategoryName') is-invalid @enderror" 
                                           name="subcategoryName" value="{{ $edit_data->subcategoryName }}" 
                                           id="subcategoryName" required>
                                    @error('subcategoryName')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group mb-4">
                                    <label for="sort_order" class="form-label">Display Order</label>
                                    <input type="number" min="0" step="1" class="form-control @error('sort_order') is-invalid @enderror"
                                           name="sort_order" value="{{ old('sort_order', $edit_data->sort_order ?? 0) }}" id="sort_order">
                                    <small class="text-muted">Lower numbers appear first. Duplicate values are allowed.</small>
                                    @error('sort_order')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header">
                        <div class="header-icon"><i class="fe-search"></i></div>
                        <h5 class="card-title">SEO Configuration</h5>
                    </div>
                    <div class="card-body">
                        <div class="form-group mb-4">
                            <label for="meta_title" class="form-label">Meta Title</label>
                            <input type="text" class="form-control @error('meta_title') is-invalid @enderror" 
                                   name="meta_title" value="{{ old('meta_title', $edit_data->meta_title) }}" id="meta_title">
                            <small class="text-muted">Used in browser title / Google title.</small>
                            @error('meta_title')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="form-group mb-4">
                            <label for="seo_h1" class="form-label">SEO H1</label>
                            <input type="text" class="form-control @error('seo_h1') is-invalid @enderror"
                                   name="seo_h1" value="{{ old('seo_h1', $edit_data->seo_h1) }}" id="seo_h1"
                                   placeholder="e.g. Dry Cat Food in Bangladesh">
                            <small class="text-muted">Visible main heading used for search-focused page topic.</small>
                            @error('seo_h1')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="form-group mb-3">
                            <label for="meta_description" class="form-label">Meta Description</label>
                            <textarea class="form-control @error('meta_description') is-invalid @enderror"
                                      name="meta_description" id="meta_description" rows="3"
                                      placeholder="Short search-result description.">{{ old('meta_description', \App\Support\SeoText::plain($edit_data->meta_description)) }}</textarea>
                            <small class="text-muted">Short search-result description. Plain text only.</small>
                            @error('meta_description')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="form-group mb-4">
                            <label for="seo_intro" class="form-label">Short Listing Introduction</label>
                            <textarea class="form-control @error('seo_intro') is-invalid @enderror"
                                      name="seo_intro" id="seo_intro" rows="4"
                                      placeholder="Short customer-focused introduction shown above products.">{{ old('seo_intro', $edit_data->seo_intro) }}</textarea>
                            <small class="text-muted">Plain text shown above products. Separate paragraphs with a blank line.</small>
                            @error('seo_intro')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="form-group mb-0">
                            <label for="full_description" class="form-label">Full Description / SEO Content</label>
                            <textarea class="summernote form-control @error('full_description') is-invalid @enderror"
                                      name="full_description" id="full_description">{!! old('full_description', $edit_data->full_description) !!}</textarea>
                            <small class="text-muted">Long useful subcategory content shown in accordion below the product grid.</small>
                            @error('full_description')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                
                <div class="card mb-4">
                    <div class="card-header">
                        <div class="header-icon"><i class="fe-image"></i></div>
                        <h5 class="card-title">Subcategory Image</h5>
                    </div>
                    <div class="card-body">
                        @php($currentImage = \App\Support\CategoryImage::source($edit_data->image))
                        @if($currentImage)
                        <div class="mb-3 text-center">
                            <img src="{{ asset($currentImage) }}" alt="Current image"
                                 style="width:80px;height:80px;object-fit:contain;border-radius:10px;background:#f5ede0;padding:6px;">
                            <p class="text-muted font-size-12 mt-1 mb-0">Current image</p>
                        </div>
                        @endif
                        <label class="form-label">Replace Image <small class="text-muted">(Square, ~300×300px)</small></label>
                        <input type="file" data-image-purpose="category" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                        @error('image')
                            <div class="text-danger small">{{ $message }}</div>
                        @enderror
                        <small class="text-muted d-block mt-1">Leave blank to keep current image.</small>
                        @include('backEnd.partials.image-alt-field', ['altField' => ['name' => 'image_alt', 'value' => $edit_data->image_alt]])
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <div class="header-icon"><i class="fe-settings"></i></div>
                        <h5 class="card-title">Visibility</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-4 p-3 bg-light rounded border border-light">
                            <div>
                                <h6 class="mb-1 text-dark fw-bold">Status</h6>
                                <p class="text-muted font-size-12 mb-0">Enable or disable subcategory</p>
                            </div>
                            <label class="switch">
                                <input type="hidden" name="status" value="0">
                                <input type="checkbox" name="status" value="1" {{ old('status', $edit_data->status) == 1 ? 'checked' : '' }}>
                                <span class="slider round"></span>
                            </label>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-4 p-3 bg-light rounded border border-light">
                            <div class="me-3">
                                <h6 class="mb-1 text-dark fw-bold">Show in &quot;Shop by Category&quot;</h6>
                                <p class="text-muted font-size-12 mb-0">Controls whether this subcategory appears in the homepage &quot;Shop by Category&quot; section. It does not affect the navigation menu.</p>
                            </div>
                            <label class="switch flex-shrink-0">
                                <input type="hidden" name="show_on_homepage" value="0">
                                <input type="checkbox" name="show_on_homepage" value="1" aria-label="Show in Shop by Category" {{ old('show_on_homepage', $edit_data->show_on_homepage) == 1 ? 'checked' : '' }}>
                                <span class="slider round"></span>
                            </label>
                        </div>

                        <button type="submit" class="btn btn-submit w-100 rounded-pill">
                            <i class="fe-save me-1"></i> Update Changes
                        </button>
                    </div>
                </div>

                <div class="card bg-soft-info border-0 mt-4">
                    <div class="card-body">
                        <div class="d-flex align-items-start">
                            <i class="fe-info font-size-18 me-2 text-info"></i>
                            <p class="mb-0 font-size-13 text-info">
                                changing parent category will affect the product hierarchy and search results.
                            </p>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </form>
</div>
@endsection

@section('script')
<script src="{{asset('public/backEnd/')}}/assets/libs/parsleyjs/parsley.min.js"></script>
<script src="{{asset('public/backEnd/')}}/assets/libs/select2/js/select2.min.js"></script>
<script src="{{asset('public/backEnd/')}}/assets/libs/summernote/summernote-lite.min.js"></script>
@include('backEnd.partials.summernote-image-alt')

<script>
    $(document).ready(function(){
        $('form[data-parsley-validate]').parsley();
        // Summernote Setup
        $(".summernote").summernote({
            placeholder: "Enter SEO description...",
            height: 120,
            toolbar: [
                ['style', ['bold', 'italic', 'underline', 'clear']],
                ['para', ['ul', 'ol']],
                ['misc', ['fullscreen', 'codeview']]
            ]
        });

        // Select2 Setup
        $(".select2").select2({
            width: '100%'
        });
    });
</script>
@endsection
