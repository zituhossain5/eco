{{-- One platform setting: $key like "pay_to.bkash", $type, $fields, $values --}}
@php [$group, $item] = explode('.', $key); $id = "{$group}_{$item}"; @endphp
<div class="mb-3">
    <label class="form-label" for="{{ $id }}">{{ $fields[$key] }}</label>
    @if($type === 'textarea')
    <textarea name="{{ $group }}[{{ $item }}]" id="{{ $id }}" rows="4" maxlength="1000" @class(['form-control', 'is-invalid' => $errors->has($key)])>{{ old($key, $values[$key]) }}</textarea>
    @else
    <input type="{{ $type }}" name="{{ $group }}[{{ $item }}]" id="{{ $id }}" value="{{ old($key, $values[$key]) }}" maxlength="191" @class(['form-control', 'is-invalid' => $errors->has($key)])>
    @endif
    @error($key)<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
