{{--
    Permission checkboxes grouped by menu, with "Select all" for the page and for each menu.
    :offered  names this person may give (AccessControl::grantableBy)
    :checked  names already ticked
    name      form field, sent as a list of permission names
--}}
@props(['offered', 'checked' => [], 'name' => 'permission'])

@php
    $groups = [];
    foreach (\App\Access\PermissionCatalog::modules() as $module => $definition) {
        $actions = [];
        foreach ($definition['actions'] as $action => [$label]) {
            if (in_array("{$module}.{$action}", $offered, true)) {
                $actions["{$module}.{$action}"] = $label;
            }
        }
        if ($actions !== []) {
            $groups[$definition['group']][$module] = [$definition['label'], $actions];
        }
    }
@endphp

<div class="permission-checklist" data-permission-checklist>
    @if($groups === [])
        <p class="text-muted mb-0">You have no permissions that you can give to others.</p>
    @else
        <div class="form-check mb-3">
            <input type="checkbox" class="form-check-input" id="{{ $name }}-all" data-check-all>
            <label class="form-check-label fw-bold" for="{{ $name }}-all">Select all</label>
        </div>
        @foreach($groups as $group => $modules)
            <h6 class="text-uppercase text-muted mt-4 mb-2">{{ $group }}</h6>
            <div class="row g-3">
                @foreach($modules as $module => [$label, $actions])
                    <div class="col-xl-3 col-lg-4 col-sm-6">
                        <fieldset class="border rounded p-3 h-100" data-check-group>
                            <legend class="float-none w-auto fs-6 mb-2 px-1">
                                <span class="form-check mb-0">
                                    <input type="checkbox" class="form-check-input" id="{{ $name }}-{{ $module }}" data-check-module>
                                    <label class="form-check-label fw-bold" for="{{ $name }}-{{ $module }}">{{ $label }}</label>
                                </span>
                            </legend>
                            @foreach($actions as $permission => $text)
                                <div class="form-check">
                                    <input type="checkbox" class="form-check-input" name="{{ $name }}[]" value="{{ $permission }}"
                                           id="{{ $name }}-{{ str_replace('.', '-', $permission) }}" data-check-item @checked(in_array($permission, $checked, true))>
                                    <label class="form-check-label" for="{{ $name }}-{{ str_replace('.', '-', $permission) }}">{{ $text }}</label>
                                </div>
                            @endforeach
                        </fieldset>
                    </div>
                @endforeach
            </div>
        @endforeach
    @endif
</div>

@once
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('[data-permission-checklist]').forEach(function (list) {
                var items = function (scope) { return Array.from(scope.querySelectorAll('[data-check-item]')); };
                var show = function (box, boxes) {
                    var on = boxes.filter(function (item) { return item.checked; }).length;
                    box.checked = on > 0 && on === boxes.length;
                    box.indeterminate = on > 0 && on < boxes.length;
                };
                var refresh = function () {
                    list.querySelectorAll('[data-check-group]').forEach(function (group) { show(group.querySelector('[data-check-module]'), items(group)); });
                    var all = list.querySelector('[data-check-all]');
                    if (all) show(all, items(list));
                };
                list.addEventListener('change', function (event) {
                    var box = event.target;
                    var scope = box.matches('[data-check-all]') ? list : (box.matches('[data-check-module]') ? box.closest('[data-check-group]') : null);
                    if (scope) items(scope).forEach(function (item) { item.checked = box.checked; });
                    refresh();
                });
                refresh();
            });
        });
    </script>
@endonce
