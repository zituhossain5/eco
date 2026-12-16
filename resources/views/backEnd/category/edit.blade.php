@extends('backEnd.layouts.master')
@section('title','Edit Category')

@section('css')
<link href="{{asset('public/backEnd')}}/assets/libs/select2/css/select2.min.css" rel="stylesheet" type="text/css" />
<link href="{{asset('public/backEnd')}}/assets/libs/summernote/summernote-lite.min.css" rel="stylesheet" type="text/css" />

<style>
    /* Premium Card Design */
    .card {
        border: none;
        box-shadow: 0 0 20px rgba(18, 38, 63, 0.03);
        border-radius: 10px;
        background: var(--spice-surface);
    }
    .card-header {
        background: var(--spice-surface);
        border-bottom: 1px solid var(--spice-section);
        padding: 15px 20px;
    }
    .card-title {
        font-size: 16px;
        font-weight: 700;
        color: var(--spice-text);
        margin: 0;
        display: flex;
        align-items: center;
    }
    .card-title i {
        margin-right: 8px;
        color: var(--spice-primary);
        background: rgba(114, 124, 245, 0.1);
        padding: 6px;
        border-radius: 5px;
        font-size: 14px;
    }

    /* Form Inputs */
    .form-label {
        font-weight: 600;
        font-size: 13px;
        color: var(--spice-muted);
        margin-bottom: 8px;
    }
    .form-control {
        border: 1px solid var(--spice-section);
        padding: 10px 15px;
        border-radius: 6px;
        font-size: 14px;
        color: var(--spice-text);
        transition: all 0.3s;
    }
    .form-control:focus {
        border-color: var(--spice-primary);
        box-shadow: 0 0 0 0.2rem rgba(114, 124, 245, 0.15);
    }

    /* Custom Image Upload Box */
    .image-upload-box {
        border: 2px dashed var(--spice-section);
        border-radius: 10px;
        padding: 20px;
        text-align: center;
        cursor: pointer;
        position: relative;
        transition: 0.3s;
        background: var(--spice-page);
        min-height: 150px;
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
    }
    .image-upload-box:hover {
        border-color: var(--spice-primary);
        background: var(--spice-surface);
    }
    .preview-img {
        max-width: 100%;
        max-height: 120px;
        border-radius: 6px;
        box-shadow: 0 4px 10px rgba(0,0,0,0.05);
    }
    .upload-placeholder {
        display: flex;
        flex-direction: column;
        align-items: center;
    }
    .upload-icon {
        font-size: 24px;
        color: var(--spice-muted);
        margin-bottom: 8px;
    }
    .upload-text {
        font-size: 12px;
        color: var(--spice-muted);
    }

    /* Toggle Switch */
    .switch { position: relative; display: inline-block; width: 42px; height: 22px; }
    .switch input { opacity: 0; width: 0; height: 0; }
    .slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: var(--spice-section); transition: .4s; border-radius: 34px; border: 1px solid var(--spice-border); }
    .slider:before { position: absolute; content: ""; height: 16px; width: 16px; left: 2px; bottom: 2px; background-color: white; transition: .4s; border-radius: 50%; box-shadow: 0 1px 2px rgba(0,0,0,0.2); }
    input:checked + .slider { background-color: #0acf97; border-color: #0acf97; }
    input:checked + .slider:before { transform: translateX(20px); }
</style>
@endsection

@section('content')
<div class="container-fluid">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-flex align-items-center justify-content-between py-3">
                <h4 class="page-title mb-0 text-dark font-weight-bold">Edit Category: {{ $edit_data->name }}</h4>
                <div class="page-title-right">
                    <a href="{{route('categories.index')}}" class="btn btn-light rounded-pill border shadow-sm">
                        <i class="fe-arrow-left me-1"></i> Back to List
                    </a>
                </div>
            </div>
        </div>
    </div>

    <form action="{{route('categories.update')}}" method="POST" enctype="multipart/form-data" data-parsley-validate>
        @csrf
        <input type="hidden" value="{{$edit_data->id}}" name="id">
        
        <div class="row">
            
            <div class="col-lg-8">
                
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title"><i class="fe-file-text"></i> General Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="form-group mb-3">
                            <label for="name" class="form-label">Category Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror" 
                                   name="name" value="{{ $edit_data->name }}" id="name" required>
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="form-group mb-0">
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

                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title"><i class="fe-search"></i> SEO Configuration</h5>
                    </div>
                    <div class="card-body">
                        <div class="form-group mb-3">
                            <label for="meta_title" class="form-label">Meta Title</label>
                            <input type="text" class="form-control @error('meta_title') is-invalid @enderror" 
                                   name="meta_title" value="{{ old('meta_title', $edit_data->meta_title) }}" id="meta_title">
                            <small class="text-muted">Used in browser title / Google title.</small>
                            @error('meta_title')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="form-group mb-3">
                            <label for="seo_h1" class="form-label">SEO H1</label>
                            <input type="text" class="form-control @error('seo_h1') is-invalid @enderror"
                                   name="seo_h1" value="{{ old('seo_h1', $edit_data->seo_h1) }}" id="seo_h1"
                                   placeholder="e.g. Cat Food in Bangladesh">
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
                        <div class="form-group mb-0">
                            <label for="full_description" class="form-label">Full Description / SEO Content</label>
                            <textarea class="summernote form-control @error('full_description') is-invalid @enderror"
                                      name="full_description" id="full_description">{!! old('full_description', $edit_data->full_description) !!}</textarea>
                            <small class="text-muted">Long useful category content shown in accordion below the product grid.</small>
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
                        <h5 class="card-title"><i class="fe-settings"></i> Visibility</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3 p-2 bg-light rounded">
                            <div>
                                <label class="form-label mb-0">Publish Status</label>
                                <small class="d-block text-muted">Show in store</small>
                            </div>
                            <label class="switch">
                                <input type="checkbox" name="status" value="1" {{ $edit_data->status == 1 ? 'checked' : '' }}>
                                <span class="slider round"></span>
                            </label>
                        </div>

                        <div class="d-flex justify-content-between align-items-center p-2 bg-light rounded">
                            <div>
                                <label class="form-label mb-0">Front View</label>
                                <small class="d-block text-muted">Show on homepage</small>
                            </div>
                            <label class="switch">
                                <input type="checkbox" name="front_view" value="1" {{ $edit_data->front_view == 1 ? 'checked' : '' }}>
                                <span class="slider round"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title"><i class="fe-image"></i> Media</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-4">
                            <label class="form-label">Main Image</label>
                            <div class="image-upload-box" onclick="document.getElementById('image').click()">
                                @php($mainImage = \App\Support\CategoryImage::source($edit_data->image))
                                <input type="file" data-image-purpose="category" name="image" id="image" class="d-none" accept="image/jpeg,image/png,image/webp" data-image-preview="preview_main" data-image-empty="placeholder_main">
                                <img id="preview_main" class="preview-img" @if($mainImage) src="{{ asset($mainImage) }}" @endif
                                     alt="" style="{{ $mainImage ? 'display:block;' : 'display:none;' }}">
                                <div id="placeholder_main" class="upload-placeholder"
                                     style="{{ $mainImage ? 'display:none;' : 'display:flex;' }}">
                                    <i class="fe-upload-cloud upload-icon"></i>
                                    <p class="upload-text mb-0">Click to change image</p>
                                </div>
                            </div>
                            @error('image')
                                <span class="text-danger small">{{ $message }}</span>
                            @enderror
                            @include('backEnd.partials.image-alt-field', ['altField' => ['name' => 'image_alt', 'value' => $edit_data->image_alt]])
                        </div>

                        <div class="mb-0">
                            <label class="form-label">Category Icon</label>
                            <div class="image-upload-box" onclick="document.getElementById('icon').click()">
                                @php($categoryIcon = \App\Support\CategoryImage::source($edit_data->icon))
                                <input type="file" data-image-purpose="icon" name="icon" id="icon" class="d-none" accept="image/jpeg,image/png,image/webp" data-image-preview="preview_icon" data-image-empty="placeholder_icon">
                                <img id="preview_icon" class="preview-img" @if($categoryIcon) src="{{ asset($categoryIcon) }}" @endif
                                     alt="" style="max-height:60px; {{ $categoryIcon ? 'display:block;' : 'display:none;' }}">
                                <div id="placeholder_icon" class="upload-placeholder"
                                     style="{{ $categoryIcon ? 'display:none;' : 'display:flex;' }}">
                                    <i class="fe-image upload-icon"></i>
                                    <p class="upload-text mb-0">Click to change icon</p>
                                </div>
                            </div>
                            @error('icon')
                                <span class="text-danger small">{{ $message }}</span>
                            @enderror
                            @error('icon')
                                <span class="text-danger small">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-success w-100 rounded-pill shadow-lg py-2 fw-bold">
                    <i class="fe-check-circle me-1"></i> Update Category
                </button>

            </div>
        </div>
    </form>
</div>
@endsection

@section('script')
<script src="{{asset('public/backEnd/')}}/assets/libs/parsleyjs/parsley.min.js"></script>
<script src="{{asset('public/backEnd/')}}/assets/js/pages/form-validation.init.js"></script>
<script src="{{asset('public/backEnd/')}}/assets/libs/select2/js/select2.min.js"></script>
<script src="{{asset('public/backEnd/')}}/assets/libs/summernote/summernote-lite.min.js"></script>
@include('backEnd.partials.summernote-image-alt')

<script>
    $(document).ready(function(){
        // Initialize Summernote
        $(".summernote").summernote({
            placeholder: "Enter SEO description...",
            height: 120,
            toolbar: [
                ['style', ['bold', 'italic', 'underline', 'clear']],
                ['para', ['ul', 'ol']],
                ['misc', ['fullscreen', 'codeview']]
            ]
        });
        
        $(".select2").select2();
    });

    // Smart Image Preview Function
</script>
@endsection
