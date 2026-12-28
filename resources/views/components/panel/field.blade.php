{{--
    Label, input and its error message.
    Usage: <x-panel.field name="reason" label="Reason" required maxlength="500" help="Kept in the history." />
    With options (value => text) it is a select. "id" is only needed when a name is used twice on a page.
--}}
@props(['name', 'label', 'value' => null, 'type' => 'text', 'options' => null, 'help' => null, 'id' => null, 'group' => 'mb-3'])
@php
    $id ??= $name;
    $current = old($name, $value);
    $control = $attributes->class(['form-control' => $options === null && $type !== 'textarea' || $type === 'textarea', 'form-select' => $options !== null, 'is-invalid' => $errors->has($name)])
        ->merge(['name' => $name, 'id' => $id] + ($help ? ['aria-describedby' => $id.'-help'] : []));
@endphp
<div class="{{ $group }}">
    <label class="form-label" for="{{ $id }}">{{ $label }}</label>
    @if($options !== null)
    <select {{ $control }}>
        @foreach($options as $option => $text)
        <option value="{{ $option }}" @selected((string) $current === (string) $option)>{{ $text }}</option>
        @endforeach
    </select>
    @elseif($type === 'textarea')
    <textarea {{ $control }}>{{ $current }}</textarea>
    @else
    <input type="{{ $type }}" value="{{ $current }}" {{ $control }}>
    @endif
    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
    @if($help)<div class="form-text" id="{{ $id }}-help">{{ $help }}</div>@endif
</div>
