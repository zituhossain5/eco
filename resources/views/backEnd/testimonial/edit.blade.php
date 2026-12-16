@extends('backEnd.layouts.master')
@section('title','Edit Testimonial')

@section('css')
<style>
    .card { border: none; box-shadow: 0 0 20px rgba(18,38,63,0.03); border-radius: 12px; background: var(--spice-surface); margin-bottom: 24px; }
    .card-header { background: var(--spice-surface); border-bottom: 1px solid var(--spice-section); padding: 20px 25px; display: flex; align-items: center; gap: 10px; }
    .card-title { font-size: 16px; font-weight: 700; color: var(--spice-text); margin: 0; }
    .header-icon { width: 35px; height: 35px; background: rgba(114,124,245,0.1); color: var(--spice-primary); border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 16px; }
    .form-label { font-weight: 600; font-size: 13px; color: var(--spice-muted); margin-bottom: 8px; }
    .form-control, .form-select { background-color: var(--spice-page); border: 1px solid var(--spice-section); padding: 10px 15px; border-radius: 8px; font-size: 14px; color: var(--spice-text); transition: all 0.3s; }
    .form-control:focus, .form-select:focus { background-color: var(--spice-surface); border-color: var(--spice-primary); box-shadow: 0 0 0 4px rgba(114,124,245,0.1); }
    .image-upload-box { border: 2px dashed var(--spice-section); border-radius: 10px; padding: 30px 20px; text-align: center; cursor: pointer; background: var(--spice-page); min-height: 220px; display: flex; flex-direction: column; justify-content: center; align-items: center; transition: 0.3s; }
    .image-upload-box:hover { border-color: var(--spice-primary); background: var(--spice-surface); }
    .upload-placeholder i { font-size: 34px; color: var(--spice-muted); margin-bottom: 10px; }
    .upload-placeholder p { font-size: 14px; color: var(--spice-muted); font-weight: 500; margin: 0; }
    .preview-img { max-width: 100%; max-height: 260px; object-fit: contain; border-radius: 8px; display: block; background: var(--spice-page); box-shadow: 0 4px 10px rgba(0,0,0,0.08); }
    .current-image-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; color: var(--spice-muted); margin-bottom: 10px; }
    .switch { position: relative; display: inline-block; width: 46px; height: 24px; }
    .switch input { opacity: 0; width: 0; height: 0; }
    .slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: var(--spice-section); transition: .4s; border-radius: 34px; border: 1px solid var(--spice-border); }
    .slider:before { position: absolute; content: ""; height: 18px; width: 18px; left: 2px; bottom: 2px; background-color: white; transition: .4s; border-radius: 50%; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    input:checked + .slider { background-color: #0acf97; border-color: #0acf97; }
    input:checked + .slider:before { transform: translateX(22px); }
    .btn-submit { background: linear-gradient(45deg,#0acf97,#06b6d4); border: none; color: white; padding: 12px; font-weight: 600; letter-spacing: 0.5px; box-shadow: 0 4px 15px rgba(10,207,151,0.3); transition: 0.3s; }
    .btn-submit:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(10,207,151,0.4); color: #fff; }
</style>
@endsection

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-flex align-items-center justify-content-between py-4">
                <div>
                    <h4 class="page-title mb-1 text-dark fw-bold">Edit Testimonial</h4>
                    <p class="text-muted font-size-13 mb-0">Update the testimonial image and its display settings.</p>
                </div>
                <div class="page-title-right">
                    <a href="{{ route('admin.testimonial.index') }}" class="btn btn-light rounded-pill border shadow-sm px-4">
                        <i class="fe-arrow-left me-1"></i> Back
                    </a>
                </div>
            </div>
        </div>
    </div>

    <form action="{{ route('admin.testimonial.update', $testimonial->id) }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="row">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <div class="header-icon"><i class="fe-image"></i></div>
                        <h5 class="card-title">Testimonial Image</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Image</label>
                            <div class="image-upload-box" onclick="document.getElementById('image').click()">
                                <input type="file" data-image-purpose="testimonial" name="image" id="image" class="d-none" accept="image/*" onchange="readURL(this)">

                                @if($testimonial->image)
                                    <div id="current_image">
                                        <p class="current-image-label">Current image</p>
                                        <img src="{{ asset('public/'.$testimonial->image) }}" class="preview-img" alt="Current testimonial image">
                                        <small class="text-muted d-block mt-2">Click to replace &mdash; JPG, JPEG, PNG, WEBP (Max 2MB)</small>
                                    </div>
                                @else
                                    <div id="upload_placeholder" class="upload-placeholder">
                                        <i class="fe-upload-cloud"></i>
                                        <p>Click to upload a review screenshot</p>
                                        <small class="text-muted d-block mt-1">JPG, JPEG, PNG, WEBP (Max 2MB)</small>
                                    </div>
                                @endif

                                <div id="new_preview" class="d-none">
                                    <p class="current-image-label">New image</p>
                                    <img id="preview_image" class="preview-img" src="#" alt="Preview">
                                </div>
                            </div>
                            @error('image')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                            @include('backEnd.partials.image-alt-field', ['altField' => ['name' => 'image_alt', 'value' => $testimonial->image_alt]])
                            <small class="text-muted d-block mt-2">Leave empty to keep the current image.</small>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-0">
                                <label class="form-label">Sort Order</label>
                                <input type="number" name="sort_order" class="form-control @error('sort_order') is-invalid @enderror"
                                       value="{{ old('sort_order', $testimonial->sort_order) }}" placeholder="0" min="0">
                                @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <small class="text-muted d-block mt-1">Lower numbers show first.</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <div class="header-icon"><i class="fe-settings"></i></div>
                        <h5 class="card-title">Publish</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-4 p-3 bg-light rounded border border-light">
                            <div>
                                <h6 class="mb-1 text-dark fw-bold">Active Status</h6>
                                <p class="text-muted font-size-12 mb-0">Show on homepage?</p>
                            </div>
                            <label class="switch">
                                <input type="checkbox" name="status" value="1" {{ old('status', $testimonial->status) ? 'checked' : '' }}>
                                <span class="slider round"></span>
                            </label>
                        </div>
                        <button type="submit" class="btn btn-submit w-100 rounded-pill">
                            <i class="fe-check-circle me-1"></i> Update Testimonial
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@section('script')
<script>
function readURL(input) {
    if (!input.files.length) {
        $('#new_preview').addClass('d-none');
        $('#current_image, #upload_placeholder').show();
        return;
    }
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            $('#preview_image').attr('src', e.target.result);
            $('#new_preview').removeClass('d-none');
            $('#current_image').hide();
            $('#upload_placeholder').hide();
        };
        reader.readAsDataURL(input.files[0]);
    }
}
</script>
@endsection
