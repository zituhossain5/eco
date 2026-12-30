{{--
    Label, input and its error message.
    Usage: <x-panel.field name="reason" label="Reason" required maxlength="500" help="Kept in the history." />
    With options (value => text) it is a select. "id" is only needed when a name is used twice on a page.
    :again="false" when another form with the same names was sent: no old input and no error here.
--}}
@props(['name', 'label', 'value' => null, 'type' => 'text', 'options' => null, 'help' => null, 'id' => null, 'group' => 'mb-3', 'again' => true])
@php
    $id ??= $name;
    $current = $again ? old($name, $value) : $value;
    $wrong = $again && $errors->has($name);
    $control = $attributes->class(['form-control' => $options === null && $type !== 'textarea' || $type === 'textarea', 'form-select' => $options !== null, 'is-invalid' => $wrong])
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
    @if($wrong)<div class="invalid-feedback">{{ $errors->first($name) }}</div>@endif
    @if($help)<div class="form-text" id="{{ $id }}-help">{{ $help }}</div>@endif
</div>
