@extends('backEnd.layouts.master')
@section('title','General Settings Configuration')

@section('css')
<link href="{{asset('public/backEnd')}}/assets/libs/select2/css/select2.min.css" rel="stylesheet" type="text/css" />
<link href="{{asset('public/backEnd')}}/assets/libs/summernote/summernote-lite.min.css" rel="stylesheet" type="text/css" />
<style>
    /* 1. PROFESSIONAL CARD DESIGN */
    .settings-card {
        background: var(--spice-surface);
        border-radius: 16px;
        box-shadow: 0 5px 25px rgba(0,0,0,0.05);
        border: 1px solid var(--spice-border);
        margin-bottom: 30px;
    }
    
    .section-title-pro {
        font-size: 16px;
        font-weight: 700;
        color: var(--spice-text);
        padding: 15px 25px;
        background: var(--spice-page);
        border-bottom: 1px solid var(--spice-border);
        display: flex;
        align-items: center;
        gap: 10px;
    }

    /* 2. LOGO PREVIEW STYLING */
    .logo-preview-box {
        background: var(--spice-section);
        border-radius: 12px;
        padding: 15px;
        text-align: center;
        border: 1px dashed var(--spice-border);
        margin-top: 10px;
    }
    .edit-image-pro {
        max-height: 60px;
        width: auto;
        border-radius: 6px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    }

    /* 3. INPUT REFINEMENT */
    .form-label-pro {
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        color: var(--spice-muted);
        letter-spacing: 0.5px;
    }
    .custom-input {
        background: var(--spice-page);
        border: 1px solid var(--spice-border);
        border-radius: 8px;
        padding: 10px 15px;
        transition: all 0.2s;
    }
    .custom-input:focus {
        background: var(--spice-surface);
        border-color: #3b82f6;
        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    }

    /* 4. COLOR PICKER WRAPPER */
    .color-box-pro {
        background: var(--spice-surface);
        border: 1px solid var(--spice-border);
        border-radius: 10px;
        padding: 10px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    /* 5. ACTION BUTTON */
    .btn-save-pro {
        background: var(--spice-footer);
        color: #fff;
        padding: 12px 35px;
        border-radius: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        border: none;
        transition: 0.3s;
    }
    .btn-save-pro:hover {
        background: var(--spice-footer);
        transform: translateY(-2px);
        box-shadow: 0 10px 15px rgba(0,0,0,0.1);
        color: #fff;
    }
</style>
@endsection

@section('content')
<div class="container-fluid py-4">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold m-0 text-dark">General Settings</h4>
            <span class="text-muted small">Update site identity, appearance and business rules</span>
        </div>
    </div>

    <form action="{{ route($edit_data->exists ? 'settings.update' : 'settings.store') }}" method="POST" data-parsley-validate="" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="id" value="{{$edit_data->id}}">
        @unless($edit_data->exists)
            <input type="hidden" name="status" value="1">
        @endunless

        <div class="row">
            <div class="col-lg-8">
                <div class="settings-card">
                    <div class="section-title-pro">
                        <i class="mdi mdi-web text-primary"></i> Basic Information
                    </div>
                    <div class="p-4 row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label-pro">Site Name *</label>
                            <input type="text" name="name" class="form-control custom-input" value="{{ $edit_data->name }}" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label-pro">FB Page Username</label>
                            <input type="text" name="facebook_page_username" class="form-control custom-input" value="{{ $edit_data->facebook_page_username }}" required>
                        </div>
                        @unless($edit_data->exists)
                            <div class="col-md-6 mb-3">
                                <label class="form-label-pro" for="settings-fraud-key">Fraud API Key</label>
                                <input type="password" name="fraud_api_key" id="settings-fraud-key" class="form-control custom-input" required>
                            </div>
                        @endunless
                        <div class="col-12 mb-3">
                            <label class="form-label-pro">Top Headline / Scrolling News</label>
                            <textarea name="top_headline" class="form-control custom-input" rows="2">{{ $edit_data->top_headline }}</textarea>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label-pro">Footer About Text</label>
                            <textarea name="footer_about_text" class="form-control custom-input" rows="3" placeholder="আপনার ব্যবসার ডিজিটাল পার্টনার। আমরা বিশ্বাস করি গুণগত মান এবং গ্রাহক সন্তুষ্টিতে। প্রযুক্তির সাথে এগিয়ে চলুন আমাদের সাথে।">{{ $edit_data->footer_about_text ?? '' }}</textarea>
                            <small class="text-muted">This text appears in the footer about section on the frontend</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label-pro">Google Play App Link</label>
                            <input type="url" name="google_play_link" class="form-control custom-input" value="{{ $edit_data->google_play_link ?? '' }}" placeholder="https://play.google.com/store/apps/...">
                            <small class="text-muted">Footer - Google Play download button</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label-pro">App Store Link</label>
                            <input type="url" name="app_store_link" class="form-control custom-input" value="{{ $edit_data->app_store_link ?? '' }}" placeholder="https://apps.apple.com/...">
                            <small class="text-muted">Footer - App Store download button</small>
                        </div>
                    </div>
                </div>

                <div class="settings-card">
                    <div class="section-title-pro">
                        <i class="mdi mdi-palette text-success"></i> Theme Appearance
                    </div>
                    <div class="p-4">
                        <h5 class="mb-3">Brand Colors</h5>
                        <div class="row g-3">
                            @foreach(\App\Support\StorefrontColors::SETTINGS as $key => [, $label, $default])
                            @php
                                $color = \App\Support\StorefrontColors::normalize(old($key, $edit_data->$key)) ?? $default;
                            @endphp
                            <div class="col-md-6 col-xl-3">
                                <label class="form-label-pro" for="{{ $key }}_cp">{{ $label }}</label>
                                <div class="color-box-pro">
                                    <input type="color" id="{{ $key }}_cp" aria-label="Choose {{ $label }}"
                                           value="{{ $color }}"
                                           class="form-control-color border-0 bg-transparent" 
                                           oninput="document.getElementById('{{ $key }}_txt').value=this.value;">
                                    <input type="text" name="{{ $key }}" id="{{ $key }}_txt" value="{{ $color }}" aria-label="{{ $label }} hex value"
                                           required pattern="#[0-9A-Fa-f]{3}(?:[0-9A-Fa-f]{3})?" maxlength="7"
                                           class="form-control border-0 p-0 small text-uppercase fw-bold" 
                                           style="font-size: 11px;"
                                           oninput="if (this.value.length === 7 && this.validity.valid) document.getElementById('{{ $key }}_cp').value = this.value;">
                                </div>
                                @error($key)
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>
                            @endforeach
                        </div>

                        @include('backEnd.settings.button-appearance')

                        <h5 class="mt-4 mb-3">Brand Logos</h5>
                        <div class="row g-3">
                            @php
                                $logos = [
                                    'white_logo' => 'White Logo (For Dark Bg)',
                                    'dark_logo' => 'Dark Logo (For Light Bg)',
                                    'footer_logo' => 'Footer Logo',
                                    'favicon' => 'Favicon Icon',
                                    'og_baner' => 'Social Banner (OG)'
                                ];
                            @endphp
                            @foreach($logos as $slug => $label)
                            @if($slug === 'favicon')
                                </div>
                                <h5 class="mt-4 mb-3">Website Icons and Social Assets</h5>
                                <div class="row g-3">
                            @endif
                            <div class="col-md-6">
                                <label class="form-label-pro" for="setting-{{ $slug }}">{{ $label }}</label>
                                <input type="file"
                                       id="setting-{{ $slug }}"
                                       name="{{ $slug }}"
                                       data-image-purpose="{{ ['favicon' => 'favicon', 'og_baner' => 'social'][$slug] ?? 'logo' }}"
                                       data-image-preview="setting-preview-{{ $slug }}"
                                       @required(!$edit_data->exists && $slug !== 'footer_logo')
                                       accept="image/jpeg,image/png,image/webp"
                                       class="form-control custom-input mb-2 @error($slug) is-invalid @enderror">
                                @if($slug === 'footer_logo')
                                    <small class="text-muted d-block mb-2">Used only in the storefront footer.</small>
                                @endif
                                @php
                                    $preview = $slug === 'footer_logo' ? \App\Support\SettingImage::footerUrl($edit_data) : \App\Support\SettingImage::url($edit_data->{$slug});
                                @endphp
                                <div class="logo-preview-box" @if($slug === 'footer_logo') id="footer-logo-preview" style="background-color: {{ \App\Support\StorefrontColors::tokens($edit_data)['footer'] }}" @endif>
                                    <img id="setting-preview-{{ $slug }}" @if($preview) src="{{ $preview }}" @else hidden @endif class="edit-image-pro" alt="{{ $label }} preview">
                                </div>
                                @if($slug === 'og_baner')
                                    {{-- Shown by Facebook/WhatsApp as og:image:alt; logos use the site name. --}}
                                    @include('backEnd.partials.image-alt-field', ['altField' => [
                                        'name'         => 'og_baner_alt',
                                        'value'        => $edit_data->og_baner_alt,
                                        'labelClass'   => 'form-label-pro',
                                        'class'        => 'custom-input',
                                        'wrapperClass' => 'mt-2',
                                    ]])
                                @endif
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="settings-card">
                    <div class="section-title-pro">
                        <i class="mdi mdi-shield-check text-danger"></i> Business Logic
                    </div>
                    <div class="p-4">
                        <div class="mb-4">
                            <label class="form-label-pro">Hot Deal End Date</label>
                            <input type="date" name="hot_deal_end_date" class="form-control custom-input" value="{{ $edit_data->hot_deal_end_date }}">
                        </div>
                        <div class="mb-4">
                            <label class="form-label-pro">Flash Sale End Date</label>
                            <input type="date" name="flash_sale_end_date" class="form-control custom-input" value="{{ $edit_data->flash_sale_end_date }}">
                        </div>
                        <div class="mb-4">
                            <label class="form-label-pro">Visibility Controls</label>
                            <div class="d-grid gap-2">
                                <select class="form-select custom-input" name="show_all_products">
                                    <option value="1" @if($edit_data->show_all_products==1) selected @endif>Home: Show All Products</option>
                                    <option value="0" @if($edit_data->show_all_products==0) selected @endif>Home: Hide All Products</option>
                                </select>
                                <select class="form-select custom-input" name="show_category_wise_products">
                                    <option value="1" @if($edit_data->show_category_wise_products==1) selected @endif>Home: Category Wise On</option>
                                    <option value="0" @if($edit_data->show_category_wise_products==0) selected @endif>Home: Category Wise Off</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label-pro">System Modules</label>
                            <div class="d-grid gap-2">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="checkout_otp_enabled" value="1" id="checkoutOtpEnabled" {{ ($edit_data->checkout_otp_enabled ?? 0) == 1 ? 'checked' : '' }}>
                                    <label class="form-check-label" for="checkoutOtpEnabled">
                                        <strong>Checkout OTP (SMS)</strong> — চেকআউট জমার সময় কাস্টমারের মোবাইলে OTP পাঠিয়ে ভেরিফাই করুন। বন্ধ থাকলে আগের মতো সরাসরি অর্ডার হবে।
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label-pro" for="receiptDenseAfter">Printed Receipt (manual orders)</label>
                            <div class="d-grid gap-2">
                                <div>
                                    <div class="input-group">
                                        <span class="input-group-text">Compact rows above</span>
                                        <input type="number" min="1" max="200" name="receipt_dense_after" id="receiptDenseAfter" class="form-control custom-input" value="{{ old('receipt_dense_after', $edit_data->receipt_dense_after ?? 12) }}">
                                        <span class="input-group-text">items</span>
                                    </div>
                                    <small class="text-muted">Receipts with more items than this use a smaller font and tighter rows.</small>
                                </div>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="receipt_comma_list" value="1" id="receiptCommaList" {{ ($edit_data->receipt_comma_list ?? 0) == 1 ? 'checked' : '' }}>
                                    <label class="form-check-label" for="receiptCommaList">
                                        <strong>Comma list instead of a table</strong> — items print as one paragraph ("Nekko Kitten ×5, Whiskas Ocean Fish ×1"), followed by the totals. Uses the least paper, but <strong>no per-item prices</strong> are shown, so the customer can't check each line.
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="settings-card">
                    <div class="section-title-pro">
                        <i class="mdi mdi-text-box-outline text-info"></i> Policies & Notes
                    </div>
                    <div class="p-4">
                        <div class="mb-4">
                            <label class="form-label-pro">Checkout Note</label>
                            <textarea class="summernote" name="checkout_note">{{ $edit_data->checkout_note }}</textarea>
                        </div>
                        <div class="mb-4">
                            <label class="form-label-pro">Order Policy</label>
                            <textarea class="summernote" name="order_policy">{{ $edit_data->order_policy }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 text-center mb-5">
                <button type="submit" class="btn-save-pro">
                    <i class="mdi mdi-content-save-all me-2"></i> Update Global Settings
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
<script src="{{asset('public/backEnd/')}}/assets/js/pages/form-advanced.init.js"></script>
<script src="{{asset('public/backEnd/')}}/assets/libs/summernote/summernote-lite.min.js"></script>
<script>
    $(document).ready(function() {
        $('.summernote').summernote({
            placeholder: 'Type your policy or notes here...',
            height: 200,
            toolbar: [
                ['style', ['style']],
                ['font', ['bold', 'underline', 'clear']],
                ['color', ['color']],
                ['para', ['ul', 'ol', 'paragraph']],
                ['table', ['table']],
                ['insert', ['link', 'picture']],
                ['view', ['fullscreen', 'codeview']]
            ]
        });
    });
</script>
@endsection
