{{-- Shows only the date fields that belong to the chosen "ends" --}}
@once
<script>
    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-period-fields]').forEach(box => {
        const choice = box.querySelector('[name="ends"]');
        const show = () => box.querySelectorAll('[data-ends]').forEach(part => { part.hidden = part.dataset.ends !== choice.value; });
        choice.addEventListener('change', show);
        show();
    }));
</script>
@endonce
