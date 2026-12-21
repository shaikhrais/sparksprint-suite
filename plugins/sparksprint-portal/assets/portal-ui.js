(function () {
    'use strict';
    const workspace = document.querySelector('.ss-portal__workspace-layout');
    if (!workspace) return;
    const menu = workspace.querySelector('.ss-portal__menu');
    if (menu) {
        const small = window.matchMedia('(max-width:800px)');
        function fit() { menu.open = !small.matches; }
        fit();
        if (small.addEventListener) small.addEventListener('change', fit);
        const links = [...menu.querySelectorAll('.ss-portal__side-nav a')];
        function active() {
            const hash = location.hash;
            links.forEach(a => {
                const selected = (hash && a.getAttribute('href') === hash) || a.dataset.ssWorkspaceCurrent === '1';
                if (selected) a.setAttribute('aria-current', 'page');
                else a.removeAttribute('aria-current');
            });
        }
        links.forEach(a => a.addEventListener('click', () => {
            if (small.matches && a.getAttribute('href').startsWith('#')) menu.open = false;
        }));
        window.addEventListener('hashchange', active);
        active();
        const searchBox = menu.querySelector('.ss-portal__nav-search');
        const search = searchBox?.querySelector('input[type="search"]');
        if (searchBox && search) {
            searchBox.hidden = false;
            const groups = [...menu.querySelectorAll('.ss-portal__nav-group')];
            search.addEventListener('input', () => {
                const term = search.value.trim().toLocaleLowerCase();
                groups.forEach(group => {
                    const groupText = group.querySelector('h2')?.textContent.toLocaleLowerCase() || '';
                    const items = [...group.querySelectorAll('[data-ss-nav-item]')];
                    let visible = 0;
                    items.forEach(item => {
                        const show = !term || groupText.includes(term) || item.textContent.toLocaleLowerCase().includes(term);
                        item.hidden = !show;
                        if (show) visible++;
                    });
                    group.hidden = visible === 0;
                });
            });
        }
    }

    // A changed choice is a fresh review: clear the confirmation so the
    // customer acknowledges the exact selected creative again. This is only
    // a visual/native-form convenience; the content plugin validates the
    // chosen variant, current revision and approval on every server request.
    const artwork = workspace.querySelector('#ss-portal-content-approval');
    if (artwork) {
        artwork.addEventListener('change', event => {
            const radio = event.target;
            if (!(radio instanceof HTMLInputElement) || radio.type !== 'radio' || radio.name !== 'variant' || !radio.checked) return;
            const form = radio.form;
            const action = form?.querySelector('input[type="hidden"][name="action"]');
            if (!form || action?.value !== 'ss_customer_artwork_decision' || !['1','2','3'].includes(radio.value)) return;
            const confirmation = form.querySelector('input[type="checkbox"][name="confirm"]');
            if (confirmation) confirmation.checked = false;
            const card = form.closest('.ss-customer-content > article');
            card?.querySelectorAll('.ss-creative-option[data-ss-variant]').forEach(option => {
                option.classList.toggle('ss-creative-option--choosing', option.dataset.ssVariant === radio.value);
            });
        });
    }

    const managedActions = new Set([
        'ss_sales_assign', 'ss_sales_update', 'ss_sales_log', 'ssrd_create_user',
        'ssrd_billing_share', 'ssrd_submit_request', 'ssrd_delivery_log', 'ssrd_delivery_update'
    ]);
    const busyForms = new Map();

    function eligible(form, submitter) {
        if (!(form instanceof HTMLFormElement) || !workspace.contains(form)) return false;
        const action = form.querySelector('input[type="hidden"][name="action"]');
        if (!action || !managedActions.has(action.value)) return false;
        // Preserve the native request and named submitter. No AJAX interception.
        // HTMLFormElement named controls shadow IDL properties (notably our
        // required hidden name="action"). Read literal attributes instead of
        // form.action/method/target so real WordPress POSTs remain eligible.
        const method = (submitter?.getAttribute('formmethod') ?? form.getAttribute('method') ?? 'get').toLowerCase();
        const target = submitter?.getAttribute('formtarget') ?? form.getAttribute('target') ?? '';
        if (method !== 'post' || (target && target !== '_self')) return false;
        try {
            const url = new URL(submitter?.getAttribute('formaction') ?? form.getAttribute('action') ?? location.href, location.href);
            return url.origin === location.origin && url.pathname.endsWith('/wp-admin/admin-post.php');
        } catch (_) { return false; }
    }

    function clearBusy(form) {
        const previous = busyForms.get(form);
        if (!previous) return;
        previous.flag.remove();
        previous.spinner.remove();
        form.classList.remove('ss-portal__form-busy');
        if (previous.ariaBusy === null) form.removeAttribute('aria-busy');
        else form.setAttribute('aria-busy', previous.ariaBusy);
        busyForms.delete(form);
    }

    // Submit (not button click) respects browser constraint validation, keyboard
    // submission and native handling. Prevent only a duplicate of an active form.
    workspace.addEventListener('submit', event => {
        const form = event.target;
        if (busyForms.has(form)) {
            event.preventDefault();
            return;
        }
        if (event.defaultPrevented || !eligible(form, event.submitter)) return;
        const flag = document.createElement('input');
        flag.type = 'hidden';
        flag.name = 'ss_portal_feedback';
        flag.value = '1';
        const spinner = document.createElement('span');
        spinner.className = 'ss-portal__saving';
        spinner.setAttribute('role', 'status');
        spinner.textContent = 'Saving…';
        const ariaBusy = form.getAttribute('aria-busy');
        busyForms.set(form, { flag, spinner, ariaBusy });
        form.append(flag, spinner);
        form.setAttribute('aria-busy', 'true');
        form.classList.add('ss-portal__form-busy');
        // A later listener may cancel the submit (or handle it itself). In that
        // case, remove our UI/marker and leave the other handler in control.
        queueMicrotask(() => { if (event.defaultPrevented) clearBusy(form); });
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        for (const form of busyForms.keys()) clearBusy(form);
        workspace.querySelectorAll('.ss-portal__toast').forEach(toast => toast.remove());
        workspace.querySelectorAll('.ss-portal__saved-section').forEach(section => section.classList.remove('ss-portal__saved-section'));
    });

    // Signal that the form handler is active. This is not an operation result.
    workspace.dataset.ssFeedbackReady = '1';

    // No toast from query strings, submitted forms, previews, KPIs, or invented
    // events. The marker is emitted only after consuming a server-side receipt.
    const proof = workspace.querySelector('[data-ss-feedback]');
    if (!proof) return;
    const kind = proof.dataset.ssFeedback;
    const message = proof.textContent.trim();
    proof.remove();
    if (!['success', 'error', 'info'].includes(kind) || !message) return;
    const toast = document.createElement('aside');
    toast.className = 'ss-portal__toast ss-portal__toast--' + kind;
    const heading = document.createElement('strong');
    heading.textContent = { success: 'Saved', error: 'Not saved', info: 'Please note' }[kind];
    const text = document.createElement('div');
    text.className = 'ss-portal__toast-text';
    text.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    text.setAttribute('aria-live', kind === 'error' ? 'assertive' : 'polite');
    text.setAttribute('aria-atomic', 'true');
    const detail = document.createElement('p');
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'ss-portal__toast-close';
    close.setAttribute('aria-label', 'Dismiss message');
    close.textContent = '×';
    close.addEventListener('click', () => {
        toast.remove();
        // The persistent inline status is still visible and available.
        workspace.querySelector('#ss-portal-content')?.focus({preventScroll:true});
    });
    text.append(heading, detail);
    toast.append(text, close);
    workspace.append(toast);
    // Populate the already-mounted live region for assistive technologies.
    requestAnimationFrame(() => { detail.textContent = message; });
    // Clear only the opaque one-time receipt (preserve form result and anchor).
    const url = new URL(location.href);
    url.searchParams.delete('ss_portal_feedback');
    if (url.href !== location.href) history.replaceState(history.state, '', url);
    const target = document.getElementById(location.hash.slice(1));
    if (kind === 'success' && target) target.classList.add('ss-portal__saved-section');
})();
