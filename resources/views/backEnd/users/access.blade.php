{{-- What one person may do: starts with the ticks of the role. $roles, $offered, $checked --}}
@php
    $byRole = $roles->mapWithKeys(fn ($role) => [$role->name => $role->permissions->pluck('name')->intersect($offered)->values()]);
@endphp
<details data-personal-access @if($errors->has('permissions.*')) open @endif>
    <summary class="form-label">What this person can open and do</summary>
    <input type="hidden" name="permissions_sent" value="1">
    @error('permissions.*')<div class="alert alert-danger mt-2">{{ $message }}</div>@enderror
    <p class="text-muted mt-2 mb-0" data-by-role>Choosing a role ticks what that role can do. Untick what this person may not do: the menu item disappears, and the page, Save and Delete are refused. Tick more to give this person something extra. The role itself does not change.</p>
    <p class="mt-2 mb-0" data-is-owner hidden>The role Admin is a store owner, who can always do everything.</p>
    <div class="mt-3"><x-admin.permission-checklist name="permissions" :offered="$offered" :checked="$checked" /></div>
</details>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var byRole = @json($byRole);
        var area = document.querySelector('[data-personal-access]');
        var select = area.closest('form').querySelector('select[name="roles[]"]');
        var chosen = function () { return Array.from(select.selectedOptions).map(function (option) { return option.value; }); };
        var rights = function (roles) { return new Set(roles.flatMap(function (role) { return byRole[role] || []; })); };
        var before = chosen();

        var isOwner = function () {
            var owner = before.some(function (role) { return role.toLowerCase() === 'admin'; });
            area.querySelector('[data-is-owner]').hidden = ! owner;
            area.querySelector('[data-by-role]').hidden = owner;
            area.querySelector('[data-permission-checklist]').hidden = owner;
        };
        // Another role: tick what it adds, untick what only the old one had. Other ticks stay.
        var follow = function () {
            var had = rights(before), has = rights(chosen());
            before = chosen();
            var items = area.querySelectorAll('[data-check-item]');
            items.forEach(function (item) {
                if (has.has(item.value) !== had.has(item.value)) item.checked = has.has(item.value);
            });
            if (items.length) items[0].dispatchEvent(new Event('change', { bubbles: true }));
            isOwner();
        };
        // The role field is a select2 box, which tells only jQuery about a change.
        window.jQuery ? window.jQuery(select).on('change', follow) : select.addEventListener('change', follow);
        isOwner();
    });
</script>
