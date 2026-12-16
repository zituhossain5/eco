<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GeneralSetting;
use App\Support\ImageUpload;
use App\Support\SettingImage;
use App\Support\StorefrontColors;
use File;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Image;
use Toastr;

class GeneralSettingController extends Controller
{
    private const IMAGES = ['white_logo' => 'logo', 'dark_logo' => 'logo', 'footer_logo' => 'logo', 'favicon' => 'favicon', 'og_baner' => 'social'];

    public function __construct()
    {
        $this->middleware('permission:setting-list|setting-create|setting-edit|setting-delete', ['only' => ['index', 'store']]);
        $this->middleware('permission:setting-create', ['only' => ['create', 'store']]);
        $this->middleware('permission:setting-edit', ['only' => ['edit', 'update']]);
        $this->middleware('permission:setting-delete', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        // ✅ Single record pattern: redirect directly to edit/create without listing/loop
        $setting = GeneralSetting::orderBy('id', 'desc')->first();

        if ($setting) {
            return redirect()->route('settings.edit', $setting->id);
        }

        return redirect()->route('settings.create');
    }

    public function create()
    {
        return view('backEnd.settings.edit', ['edit_data' => new GeneralSetting]);
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required',
            'fraud_api_key' => 'required',
            ...$this->colorRules(),
            'facebook_page_username' => 'required',
            ...$this->imageRules(true),
            'og_baner_alt' => 'nullable|string|max:255',
            'status' => 'required',
        ]);

        $input = $request->except(['_token', 'id', ...array_keys(self::IMAGES)]);

        $input['vendor_enabled'] = 0;
        $input['reseller_enabled'] = 0;
        $input['checkout_otp_enabled'] = $request->has('checkout_otp_enabled') ? 1 : 0;

        $this->saveSettings($request, $input);

        // APP_NAME sync
        if (! empty($input['name'])) {
            $this->updateEnvAppName($input['name']);
        }

        Toastr::success('Success', 'Data insert successfully');

        return redirect()->route('settings.index');
    }

    public function edit($id)
    {
        $edit_data = GeneralSetting::findOrFail($id);

        return view('backEnd.settings.edit', compact('edit_data'));
    }

    public function update(Request $request)
    {
        $this->validate($request, [
            'name' => 'required',
            ...$this->colorRules(partial: true),
            ...$this->imageRules(),
            'og_baner_alt' => 'nullable|string|max:255',
            'receipt_dense_after' => 'nullable|integer|min:1|max:200',
        ]);
        $input = $request->except(['_token', 'id', ...array_keys(self::IMAGES)]);
        $input['status'] = 1;

        $input['vendor_enabled'] = 0;
        $input['reseller_enabled'] = 0;
        $input['checkout_otp_enabled'] = $request->has('checkout_otp_enabled') ? 1 : 0;
        $input['receipt_dense_after'] = (int) ($request->input('receipt_dense_after') ?: 12);
        $input['receipt_comma_list'] = $request->has('receipt_comma_list') ? 1 : 0;

        $update_data = $this->saveSettings($request, $input, (int) $request->id);

        // APP_NAME sync: site title পরিবর্তন হলে .env আপডেট করো
        if ($update_data->wasChanged('name')) {
            $this->updateEnvAppName($input['name']);
        }

        Toastr::success('Settings updated successfully!', 'Success');

        return redirect()->route('settings.edit', ['id' => $update_data->id]);
    }

    public function inactive(Request $request)
    {
        $inactive = GeneralSetting::find($request->hidden_id);
        $inactive->status = 0;
        $inactive->save();
        Toastr::success('Success', 'Data inactive successfully');

        return redirect()->back();
    }

    public function active(Request $request)
    {
        $active = GeneralSetting::find($request->hidden_id);
        $active->status = 1;
        $active->save();
        Toastr::success('Success', 'Data active successfully');

        return redirect()->back();
    }

    public function destroy(Request $request)
    {
        $delete_data = GeneralSetting::find($request->hidden_id);
        File::delete($delete_data->image);
        $delete_data->delete();
        Toastr::success('Success', 'Data delete successfully');

        return redirect()->back();
    }

    private function colorRules(bool $partial = false): array
    {
        $rules = ['required', 'string', StorefrontColors::RULE];

        return array_fill_keys(array_keys(StorefrontColors::SETTINGS), $partial ? ['sometimes', ...$rules] : $rules)
            + array_fill_keys(array_keys(StorefrontColors::BUTTON_SETTINGS), ['sometimes', 'nullable', 'string', StorefrontColors::RULE]);
    }

    private function imageRules(bool $creating = false): array
    {
        $rules = [];
        foreach (self::IMAGES as $field => $profile) {
            $rules[$field] = ImageUpload::rules($profile, $creating && $field !== 'footer_logo');
        }

        return $rules;
    }

    private function saveSettings(Request $request, array $input, ?int $id = null): GeneralSetting
    {
        $staged = [];
        try {
            return DB::transaction(function () use ($request, $input, $id, &$staged) {
                $settings = $id === null ? new GeneralSetting : GeneralSetting::lockForUpdate()->findOrFail($id);
                $before = $settings->getAttributes();
                foreach (array_keys(StorefrontColors::BUTTON_SETTINGS) as $field) {
                    if (array_key_exists($field, $input)) {
                        $input[$field] = StorefrontColors::normalize($input[$field]);
                    }
                }

                $candidate = (object) array_replace($before, $input);
                foreach (['primary', 'secondary'] as $kind) {
                    [$background, $text] = StorefrontColors::buttonColors($candidate, $kind);
                    if (StorefrontColors::contrast($background, $text) < 4.5) {
                        throw ValidationException::withMessages([
                            $kind.'_button_text' => 'Choose a button text and background combination with at least 4.5:1 contrast, or leave the text color blank for an automatic choice.',
                        ]);
                    }
                }

                foreach (self::IMAGES as $field => $profile) {
                    if (! $request->hasFile($field)) {
                        continue;
                    }
                    $file = $request->file($field);
                    $staged[$field] = match ($field) {
                        'footer_logo' => 'public/'.ImageUpload::store($file, SettingImage::DIRECTORY, $field, 1200),
                        'favicon' => $this->storeSettingImage($file, $field, $id === null ? 'png' : 'webp', 32, 32),
                        default => $this->storeSettingImage($file, $field),
                    };
                }

                if (! $settings->fill(array_replace($input, $staged))->save()) {
                    throw new \RuntimeException('Settings were not saved.');
                }

                DB::afterCommit(function () use ($before, $staged) {
                    try {
                        Cache::forget('general_setting');
                        if (isset($staged['footer_logo'])) {
                            $this->removeUnusedFooterLogo($before['footer_logo'] ?? null);
                        }
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                });

                return $settings;
            });
        } catch (\Throwable $exception) {
            foreach ($staged as $reference) {
                File::delete(public_path(SettingImage::DIRECTORY.'/'.basename($reference)));
            }
            throw $exception;
        }
    }

    private function removeUnusedFooterLogo(?string $reference): void
    {
        $name = SettingImage::name($reference);
        if (! $name || ! Str::isUuid(pathinfo($name, PATHINFO_FILENAME))) {
            return;
        }

        foreach (GeneralSetting::get(array_keys(self::IMAGES)) as $settings) {
            foreach (self::IMAGES as $field => $profile) {
                if (SettingImage::name($settings->{$field}) === $name) {
                    return;
                }
            }
        }
        File::delete(public_path(SettingImage::DIRECTORY.'/'.$name));
    }

    private function storeSettingImage(
        UploadedFile $file,
        string $field,
        string $format = 'webp',
        ?int $width = null,
        ?int $height = null
    ): string {
        $directory = public_path('uploads/settings');

        try {
            if (! File::isDirectory($directory)) {
                File::makeDirectory($directory, 0755, true, true);
            }
        } catch (\Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                $field => 'The settings upload directory could not be created.',
            ]);
        }

        if (! is_writable($directory)) {
            throw ValidationException::withMessages([
                $field => 'The settings upload directory is not writable.',
            ]);
        }

        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeName = Str::slug($originalName) ?: 'settings-image';
        $filename = now()->format('YmdHis').'-'.Str::lower(Str::random(8)).'-'.$safeName.'.'.$format;
        $absolutePath = $directory.DIRECTORY_SEPARATOR.$filename;

        try {
            $image = Image::make($file->getRealPath());
            if ($image->mime() === 'image/jpeg' && function_exists('exif_read_data')) {
                $image->orientate();
            }

            if ($width !== null || $height !== null) {
                $image->resize($width, $height);
            }

            $image->save($absolutePath, 90, $format);
        } catch (\Throwable $exception) {
            File::delete($absolutePath);
            report($exception);

            throw ValidationException::withMessages([
                $field => 'The image could not be saved. Please try another valid image.',
            ]);
        }

        return 'public/uploads/settings/'.$filename;
    }

    private function updateEnvAppName(string $name): void
    {
        $envPath = base_path('.env');
        if (! is_file($envPath) || ! is_writable($envPath)) {
            return;
        }

        $content = file_get_contents($envPath);
        $escapedName = str_contains($name, ' ') ? '"'.addslashes($name).'"' : $name;

        if (preg_match('/^APP_NAME=.*/m', $content)) {
            $content = preg_replace('/^APP_NAME=.*/m', 'APP_NAME='.$escapedName, $content);
        } else {
            $content .= "\nAPP_NAME=".$escapedName;
        }

        file_put_contents($envPath, $content);

        // OPcache & config cache clear
        if (function_exists('opcache_reset')) {
            opcache_reset();
        }
        try {
            \Artisan::call('config:clear');
        } catch (\Throwable $e) {
            // silent
        }
    }
}
