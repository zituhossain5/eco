<style>
    .admin-image-help { min-width: 0; color: var(--spice-muted); font-size: .8rem; }
    .admin-image-help p { margin: .25rem 0; overflow-wrap: anywhere; }
    .admin-image-help img { display: block; max-width: 120px; max-height: 80px; object-fit: contain; margin-block: .35rem; }
    .admin-image-help [hidden] { display: none; }
    .admin-image-help .image-error { color: var(--spice-danger); }
    .admin-image-help .image-warning { color: var(--spice-warning); }
    .admin-image-hidden { display: none !important; }
</style>
<script>
(() => {
    const profiles = @json(\App\Support\ImageUpload::PROFILES);
    const errors = @json(isset($errors) ? $errors->getMessages() : []);
    const maxEdge = @json(\App\Support\ImageUpload::MAX_EDGE);
    const maxPixels = @json(\App\Support\ImageUpload::MAX_PIXELS);
    const inputs = new WeakMap();
    const selector = 'input[type="file"][data-image-purpose]';
    let nextId = 0;

    function register(input) {
        if (inputs.has(input)) return;
        const panel = document.createElement('div');
        panel.className = 'admin-image-help';
        panel.id = `admin-image-help-${++nextId}`;
        panel.innerHTML = '<p></p><p role="status"></p><div></div><button type="button" class="btn btn-sm btn-outline-secondary" hidden>Clear selection</button>';
        const [hint, status, previews, clear] = panel.children;
        const slot = input.dataset.imageHint && document.getElementById(input.dataset.imageHint);
        input.nextElementSibling?.matches('.admin-image-help') && input.nextElementSibling.remove();
        if (slot) slot.append(panel);
        else input.after(panel);
        input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), panel.id].filter(Boolean).join(' '));

        const target = input.dataset.imagePreview && document.getElementById(input.dataset.imagePreview);
        const placeholders = (input.dataset.imageEmpty || '').split(/\s+/).map(id => document.getElementById(id)).filter(Boolean);
        const initialSource = target?.getAttribute('src');
        const saved = initialSource === '#' ? null : initialSource;
        const selectedProfile = () => input.dataset.imagePurpose === 'banner'
            ? input.form?.querySelector('[name="category_id"]:checked')?.dataset.imageCategory || 'banner'
            : input.dataset.imagePurpose;
        const allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (input.hasAttribute('data-image-gif')) allowed.push('image/gif');
        input.accept = allowed.join(',');
        const errorKey = input.name.replace(/\[([^\]]+)\]/g, '.$1').replace(/\[\]$/, '');
        const sizeLabel = limit => limit < 1024 ? `${limit} KB` : `${limit / 1024} MB`;
        let urls = [];
        let revision = 0;

        function restorePreview() {
            if (target) {
                if (saved) target.src = saved;
                else target.removeAttribute('src');
                target.hidden = !saved;
                target.style.display = saved ? 'block' : 'none';
            }
            placeholders.forEach(element => element.classList.toggle('admin-image-hidden', !!saved));
        }

        function refreshHint() {
            const [width, height, limit, notes] = profiles[selectedProfile()];
            const ratio = width && height ? `${(width / height).toFixed(2)}:1 aspect ratio. ` : '';
            const dimensions = width && height ? `Recommended ${width} × ${height} px. ` : '';
            const formats = input.hasAttribute('data-image-gif') ? 'JPG, PNG, WebP or GIF' : 'JPG, PNG or WebP';
            hint.textContent = `${dimensions}${ratio}Up to ${sizeLabel(limit)} per image. ${formats}. ${notes}`;
        }

        async function inspect() {
            refreshHint();
            const run = ++revision;
            const [width, height, limit] = profiles[selectedProfile()];
            urls.forEach(url => URL.revokeObjectURL(url));
            urls = [];
            previews.replaceChildren();
            status.className = '';
            const files = [...input.files];
            clear.hidden = !files.length;
            if (!files.length) {
                input.setCustomValidity('');
                status.textContent = '';
                restorePreview();
                return;
            }

            input.setCustomValidity('Wait for the image check to finish.');
            status.textContent = 'Checking image…';
            const messages = [];
            let warning = false;
            let problem = '';
            for (const file of files) {
                if (file.size > limit * 1024) { problem = `${file.name} exceeds ${sizeLabel(limit)}. Compress it and try again.`; break; }
                if (file.type && !allowed.includes(file.type)) { problem = `${file.name} is not a supported image format.`; break; }
                const url = URL.createObjectURL(file);
                urls.push(url);
                const preview = new Image();
                preview.src = url;
                try { await preview.decode(); }
                catch {
                    if (run !== revision) return;
                    problem = `${file.name} cannot be opened as an image.`;
                    break;
                }
                if (run !== revision) return;
                const w = preview.naturalWidth;
                const h = preview.naturalHeight;
                if (Math.min(w, h) < 16 || Math.max(w, h) > maxEdge || w * h > maxPixels) {
                    problem = `${file.name} is ${w} × ${h} px. Use sides between 16 and 6000 px and at most 20 megapixels.`;
                    break;
                }
                messages.push(`${file.name} · ${w} × ${h} px · ${Math.ceil(file.size / 1024)} KB${file.type ? ' · ' + file.type.replace('image/', '').toUpperCase() : ''}`);
                warning ||= !!(width && height && Math.abs((w / h) / (width / height) - 1) > .08);
                if (target) {
                    target.src = url;
                    target.hidden = false;
                    target.style.display = 'block';
                    placeholders.forEach(element => element.classList.add('admin-image-hidden'));
                } else if (!input.hasAttribute('onchange')) {
                    preview.alt = 'Selected image preview';
                    previews.append(preview);
                }
            }
            input.setCustomValidity(problem);
            if (problem) restorePreview();
            status.className = problem ? 'image-error' : warning ? 'image-warning' : '';
            status.textContent = problem || messages.join(' | ') + (warning ? ' · Aspect ratio differs from the recommendation. Review the preview.' : ' · Ready to upload.');
        }

        refreshHint();
        const group = input.name.endsWith('[]');
        const row = [...(input.form?.elements || [])].filter(element => element.name === input.name).indexOf(input);
        const error = errors[errorKey]?.[0] || (group && errors[`${errorKey}.${row}`]?.[0]);
        if (error) {
            status.className = 'image-error';
            status.textContent = error;
        }
        inputs.set(input, inspect);
        input.addEventListener('change', inspect);
        clear.addEventListener('click', event => {
            event.stopPropagation();
            input.value = '';
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }

    document.querySelectorAll(selector).forEach(register);
    document.addEventListener('change', event => {
        if (event.target.matches('[data-image-category]')) {
            event.target.form?.querySelectorAll(selector).forEach(input => inputs.get(input)?.());
        }
    });
    new MutationObserver(records => {
        for (const record of records) {
            for (const node of record.addedNodes) {
                if (node.nodeType !== Node.ELEMENT_NODE) continue;
                if (node.matches(selector)) register(node);
                node.querySelectorAll(selector).forEach(register);
            }
        }
    }).observe(document.body, { childList: true, subtree: true });
})();
</script>
