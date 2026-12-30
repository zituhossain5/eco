{{--
    Input for a stored secret (API key, password, token). The saved value is never
    printed; with one saved, the field is empty with a "leave blank to keep" hint.
    Usage: <x-admin.secret-input name="api_key" :saved="filled($row->api_key)" class="form-control" required />
--}}
@props(['name', 'saved' => false, 'type' => 'password'])
@php
    $attributes = $saved
        ? $attributes->except(['placeholder', 'required', 'value'])->merge(['placeholder' => \App\Support\SecretInput::PLACEHOLDER])
        : $attributes->except(['value']);
@endphp
<input type="{{ $type }}" name="{{ $name }}" value="" autocomplete="new-password" {{ $attributes }}>
