/*
 * Hides buttons, links and forms the logged-in staff member cannot use. The layout prints
 * the list of dashboard routes (App\Access\AccessControl::routeList) for everyone except
 * the store owner, and during "Log in as merchant". This is only for show: the server checks every request itself.
 */
(function () {
    'use strict';

    const patterns = new Map();

    function pattern(uri) {
        if (!patterns.has(uri)) {
            const source = uri.split('/').map(part => {
                if (/^\{[^}]+\?\}$/.test(part)) return '(?:/[^/]+)?';
                return '/' + part.split(/(\{[^}]+\})/).map(piece =>
                    piece.startsWith('{') ? '[^/]+' : piece.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('');
            }).join('');
            patterns.set(uri, new RegExp('^' + source + '/?$'));
        }
        return patterns.get(uri);
    }

    /** 'open', 'closed', or null for a page that is not on the list. Without a method (boxes saved by a script), a POST route counts first. */
    function state(list, base, method, path) {
        if (base && path !== base && !path.startsWith(base + '/')) return null;
        const local = path.slice(base.length) || '/';
        const matches = list.filter(([, uri]) => pattern(uri).test(local));
        const match = matches.find(([methods]) => methods.includes(method || 'POST')) || matches[0];
        if (!match) return null;
        return match[2] ? 'open' : 'closed';
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { state };
        return;
    }

    const data = document.getElementById('admin-access');
    if (!data) return;
    const { base, list } = JSON.parse(data.textContent);
    const DONE = 'accessChecked';

    function closed(url, method) {
        if (!url || url.startsWith('#') || /^(javascript|tel|mailto):/i.test(url)) return false;
        let target;
        try { target = new URL(url, location.href); } catch { return false; }
        return target.host === location.host && state(list, base, method, decodeURI(target.pathname)) === 'closed';
    }

    const hide = element => element.style.setProperty('display', 'none', 'important');
    const SUBMITS = 'button:not([type]), button[type="submit"], input[type="submit"], input[type="image"]';
    const FIELDS = 'input:not([type="hidden"]):not([type="submit"]):not([type="image"]):not([type="button"]), select, textarea';

    function checkLink(link) {
        if (!closed(link.getAttribute('href'), 'GET')) return;
        const looksLikeButton = /btn|button|dropdown-item|\baction/i.test(link.className) || link.textContent.trim() === '';
        if (looksLikeButton && !link.querySelector('img')) {
            hide(link);
        } else {
            link.removeAttribute('href'); // the name or number stays readable
        }
    }

    function checkForm(form) {
        const override = form.querySelector('input[name="_method"]');
        const method = (override ? override.value : form.getAttribute('method') || 'GET').toUpperCase();
        if (!closed(form.getAttribute('action'), method)) return;

        form.dataset.accessClosed = '1';
        const fields = [...form.querySelectorAll(FIELDS)];
        if (!fields.length && !form.querySelector('table')) {
            hide(form);
            return;
        }
        form.querySelectorAll(SUBMITS).forEach(button => button.hasAttribute('formaction') || hide(button));
        if (!form.querySelector('table')) fields.forEach(field => { field.disabled = true; });
    }

    /** Buttons and boxes whose own script sends to data-url / data-update-url. */
    function checkDataUrl(element) {
        if (!closed(element.dataset.url || element.dataset.updateUrl, null)) return;
        if (element.matches('select, input, textarea')) {
            element.disabled = true;
        } else if (element.matches('a, button')) {
            hide(element);
        } else {
            element.querySelectorAll('button').forEach(hide);
            element.querySelectorAll(FIELDS).forEach(field => { field.disabled = true; });
        }
    }

    /** A button that only opens a window whose every form is closed. */
    function checkModalButton(button) {
        const selector = button.dataset.bsTarget || button.dataset.target || button.getAttribute('href') || '';
        const modal = /^#[\w-]+$/.test(selector) ? document.getElementById(selector.slice(1)) : null;
        const forms = modal ? [...modal.querySelectorAll('form[action]')] : [];
        if (forms.length && forms.every(form => form.dataset.accessClosed)) hide(button);
    }

    function each(selector, check) {
        document.querySelectorAll(selector).forEach(element => {
            const seen = element[DONE] || (element[DONE] = new Set());
            if (seen.has(check)) return;
            seen.add(check);
            check(element);
        });
    }

    function run() {
        each('form[action]', checkForm);
        each('a[href]', checkLink);
        each('button[formaction], input[formaction]', button => {
            if (closed(button.getAttribute('formaction'), (button.getAttribute('formmethod') || button.form?.getAttribute('method') || 'GET').toUpperCase())) hide(button);
        });
        each('[data-url], [data-update-url]', checkDataUrl);
        document.querySelectorAll('[data-bs-toggle="modal"], [data-toggle="modal"]').forEach(checkModalButton);
    }

    let waiting = false;
    function soon() {
        if (waiting) return;
        waiting = true;
        requestAnimationFrame(() => { waiting = false; run(); });
    }

    run();
    document.addEventListener('DOMContentLoaded', run);
    // Lists and windows loaded later (order quick view, tables). Only added elements are watched, so run() cannot wake itself.
    new MutationObserver(soon).observe(document.body, { childList: true, subtree: true });
})();
