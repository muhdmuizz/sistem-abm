(() => {

    function calendarDate(value) {
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value ?? '');
        if (!match || Number(match[1]) < 1) return null;
        const [, year, month, day] = match.map(Number);
        const date = new Date(0);
        date.setUTCFullYear(year, month - 1, day);
        return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 &&
            date.getUTCDate() === day ? date : null;
    }

    function shiftCalendarMonth(date, months) {
        const first = new Date(date);
        first.setUTCDate(1);
        first.setUTCMonth(first.getUTCMonth() + months);
        const last = new Date(first);
        last.setUTCMonth(last.getUTCMonth() + 1, 0);
        first.setUTCDate(Math.min(date.getUTCDate(), last.getUTCDate()));
        return first;
    }

    function calendarDuration(start, end) {
        const from = calendarDate(start);
        const limit = calendarDate(end);
        if (!from || !limit || limit < from) return null;
        limit.setUTCDate(limit.getUTCDate() + 1);
        let years = limit.getUTCFullYear() - from.getUTCFullYear();
        if (shiftCalendarMonth(from, years * 12) > limit) years--;
        const anchor = shiftCalendarMonth(from, years * 12);
        let months = (limit.getUTCFullYear() - anchor.getUTCFullYear()) * 12 +
            limit.getUTCMonth() - anchor.getUTCMonth();
        if (shiftCalendarMonth(anchor, months) > limit) months--;
        const days = (limit - shiftCalendarMonth(anchor, months)) / 86400000;
        return {years, months, days};
    }

    function formatCalendarDuration(duration) {
        if (!duration) return '—';
        return [[duration.years, 'tahun'], [duration.months, 'bulan'], [duration.days, 'hari']]
            .filter(([value]) => value !== 0).map(([value, unit]) => value + ' ' + unit).join(', ');
    }

    globalThis.AbmCalendarDuration = {parts: calendarDuration, format: formatCalendarDuration};

    // Reveal the required field before the browser moves focus to it.
    document.addEventListener('invalid', event => {
        const panel = event.target.closest('details.abm-override');
        if (panel) panel.open = true;
    }, true);

    const proposalForm = document.querySelector('[data-proposal-examples]');
    if (proposalForm) {
        const category = proposalForm.elements.namedItem('kategori');
        const hint = proposalForm.querySelector('#cadangan-nama-example');
        function showProposalExamples() {
            const examples = category.selectedOptions[0]?.dataset.exampleNames;
            hint.textContent = examples ? 'Contoh daripada rujukan: ' + examples : '';
            hint.hidden = !examples;
        }
        category.addEventListener('change', showProposalExamples);
        showProposalExamples();
    }

    const toggle = document.getElementById('sidebar-toggle');
    const apply = (collapsed) => {
        document.body.classList.toggle('sidebar-collapsed', collapsed);
        toggle?.setAttribute('aria-expanded', String(!collapsed));
        toggle?.setAttribute('aria-label', collapsed ? 'Kembangkan navigasi' : 'Runtuhkan navigasi');
        toggle?.setAttribute('title', collapsed ? 'Kembangkan navigasi' : 'Runtuhkan navigasi');
    };
    try { apply(localStorage.getItem('abm.sidebar.collapsed') === 'yes'); } catch (_) {}
    toggle?.addEventListener('click', () => {
        const collapsed = !document.body.classList.contains('sidebar-collapsed');
        apply(collapsed);
        try { localStorage.setItem('abm.sidebar.collapsed', collapsed ? 'yes' : 'no'); } catch (_) {}
    });
    const navigation = document.getElementById('mobile-navigation');
    document.getElementById('mobile-open')?.addEventListener('click', () => navigation.showModal());
    document.getElementById('mobile-close')?.addEventListener('click', () => navigation.close());
    const refreshSelectors = (clearInvalid = false) => {
        const identityPtj = document.getElementById('identity-ptj')?.value;
        const identityWorkplace = document.getElementById('identity-workplace');
        if (identityWorkplace) {
            for (const option of identityWorkplace.options) {
                const invalid = !!option.value && option.dataset.parent !== identityPtj;
                option.hidden = invalid;
                option.disabled = invalid;
            }
            if (clearInvalid && identityWorkplace.selectedOptions[0]?.disabled) identityWorkplace.value = '';
        }
        document.querySelectorAll('[data-own-workplace]').forEach(select => {
            let selectedInvalid = false;
            for (const option of select.options) {
                const scopePtj = select.closest('[data-assignment-row]').querySelector('select[name$="[ptj_id]"]')?.value;
                const invalid = !!option.value && (option.value !== identityWorkplace?.value || option.dataset.parent !== scopePtj);
                if (invalid && option.selected) selectedInvalid = true;
                option.hidden = invalid && !option.selected;
                option.disabled = invalid && !option.selected;
            }
            // Never turn a withdrawn own-workplace restriction into an all-workplaces grant.
            select.setCustomValidity(selectedInvalid ? 'Pilih semula skop Tempat Bertugas selepas perubahan organisasi.' : '');
        });
        document.querySelectorAll('.role-group').forEach(group => {
            const enabled = group.querySelector('.role-enabled').checked;
            const count = group.querySelectorAll('[data-assignment-row] input[type=checkbox]:checked').length;
            group.querySelector('.assignment-count').textContent = enabled ? (group.dataset.role === 'superadmin' ? 'Seluruh sistem' : count + ' dipilih') : 'Tidak diberi';
        });
    };
    let nextRow = 100000;
    document.addEventListener('click', event => {
        const add = event.target.closest('.add-assignment');
        if (add) {
            const group = add.closest('.role-group');
            const html = group.querySelector('template').innerHTML.replaceAll('NEWROW', String(nextRow++));
            group.querySelector('.assignment-rows').insertAdjacentHTML('beforeend', html);
            refreshSelectors();
        }
        const remove = event.target.closest('.remove-assignment');
        if (remove) {
            remove.closest('[data-assignment-row]').remove();
            refreshSelectors();
        }
    });
    document.addEventListener('change', event => {
        if (event.target.matches('#identity-ptj, #identity-workplace, select[name$="[ptj_id]"]')) refreshSelectors(true);
        else refreshSelectors();
    });
    document.addEventListener('input', event => {
        const id = event.target.dataset.searchSelect;
        if (!id) return;
        const select = document.getElementById(id);
        const query = event.target.value.toLocaleLowerCase();
        for (const option of select.options) {
            const invalidParent = id === 'identity-workplace' && !!option.value && option.dataset.parent !== document.getElementById('identity-ptj')?.value;
            option.hidden = invalidParent || (!!option.value && !option.selected && !option.text.toLocaleLowerCase().includes(query));
            option.disabled = invalidParent;
        }
    });
    refreshSelectors();

    const selectionHeader = '[data-select-all]';
    const selectableRows = master => [...master.closest('table').querySelectorAll(master.dataset.selectAll)]
        .filter(row => !row.matches(':disabled') && row.closest('table') === master.closest('table'));
    function syncSelection(master) {
        const rows = selectableRows(master);
        const selected = rows.filter(row => row.checked).length;
        master.disabled = rows.length === 0;
        master.checked = rows.length > 0 && selected === rows.length;
        master.indeterminate = selected > 0 && selected < rows.length;
    }
    function syncSelections(root = document) {
        root.querySelectorAll(selectionHeader).forEach(syncSelection);
    }
    document.addEventListener('change', event => {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'checkbox') return;
        const table = input.closest('table');
        if (!table) return;
        if (input.matches(selectionHeader)) {
            const checked = input.checked;
            for (const row of selectableRows(input)) {
                if (row.checked === checked) continue;
                row.checked = checked;
                row.dispatchEvent(new Event('change', {bubbles: true}));
            }
        }
        syncSelections(table);
    }, true);
    syncSelections();
    new MutationObserver(records => {
        for (const record of records) {
            const table = record.target.closest?.('table');
            if (table) syncSelections(table);
            for (const node of record.addedNodes) {
                if (node.matches?.(selectionHeader)) syncSelection(node);
                if (node.querySelector) syncSelections(node);
            }
        }
    }).observe(document.body, {childList: true, subtree: true});

    const sidebar = document.querySelector('.sidebar');
    if (sidebar) {
        const tooltip = document.createElement('span');
        tooltip.className = 'sidebar-tooltip';
        tooltip.hidden = true;
        tooltip.setAttribute('aria-hidden', 'true');
        document.body.append(tooltip);
        const hideTooltip = () => { tooltip.hidden = true; };
        const showTooltip = link => {
            if (!document.body.classList.contains('sidebar-collapsed') || !link.getClientRects().length) return;
            const bounds = link.getBoundingClientRect();
            tooltip.textContent = link.getAttribute('aria-label');
            tooltip.style.left = bounds.right + 8 + 'px';
            tooltip.hidden = false;
            const height = tooltip.offsetHeight;
            tooltip.style.top = Math.max(8, Math.min(bounds.top + (bounds.height - height) / 2, innerHeight - height - 8)) + 'px';
        };
        for (const link of sidebar.querySelectorAll('.nav-link')) {
            link.addEventListener('pointerenter', event => { if (event.pointerType === 'mouse') showTooltip(link); });
            link.addEventListener('pointerleave', hideTooltip);
            link.addEventListener('focus', () => { if (link.matches(':focus-visible')) showTooltip(link); });
            link.addEventListener('blur', hideTooltip);
        }
        document.addEventListener('keydown', event => { if (event.key === 'Escape') hideTooltip(); });
        document.addEventListener('scroll', hideTooltip, true);
        window.addEventListener('resize', hideTooltip);
        document.getElementById('sidebar-toggle')?.addEventListener('click', hideTooltip);
    }
    const dirtyForms = new Set();
    document.querySelectorAll('[data-track-unsaved]').forEach(form => {
        form.addEventListener('input', () => { dirtyForms.add(form); });
        form.addEventListener('change', () => { dirtyForms.add(form); });
        form.addEventListener('click', event => { if (event.target.closest('.add-assignment, .remove-assignment, .add-pair, .remove-pair')) dirtyForms.add(form); });
    });
    window.addEventListener('beforeunload', event => {
        if (dirtyForms.size) { event.preventDefault(); event.returnValue = ''; }
    });
    const confirmation = document.getElementById('action-confirmation');
    let pendingConfirmation = null;
    const showNextConfirmation = () => {
        const prompt = pendingConfirmation.messages.shift();
        confirmation.querySelector('#action-confirmation-message').textContent = prompt.text;
        const accept = confirmation.querySelector('[data-confirm-accept]');
        const variants = ['primary', 'positive-action', 'caution', 'danger'];
        const action = prompt.intent === 'discard' ? 'caution' :
            variants.slice(1).find(variant => pendingConfirmation.submitter?.classList.contains(variant)) || 'primary';
        accept.classList.remove(...variants);
        accept.classList.add(action);
        accept.querySelector('.action-label').textContent = action === 'danger' ? 'Sahkan Padam' : 'Teruskan';
        accept.querySelector('[data-confirm-icon=continue]').toggleAttribute('hidden', action === 'danger');
        accept.querySelector('[data-confirm-icon=delete]').toggleAttribute('hidden', action !== 'danger');
        confirmation.returnValue = 'cancel';
        confirmation.showModal();
    };
    confirmation?.querySelector('[data-confirm-cancel]')?.addEventListener('click', () => confirmation.close('cancel'));
    confirmation?.querySelector('[data-confirm-accept]')?.addEventListener('click', () => confirmation.close('accept'));
    confirmation?.addEventListener('close', () => {
        const pending = pendingConfirmation;
        if (!pending) return;
        if (confirmation.returnValue !== 'accept') { pendingConfirmation = null; return; }
        if (pending.messages.length) { showNextConfirmation(); return; }
        pendingConfirmation = null;
        pending.form.dataset.confirmed = 'yes';
        pending.form.requestSubmit(pending.submitter || undefined);
        delete pending.form.dataset.confirmed;
    });
    const liveFilters = new WeakMap();
    document.querySelectorAll('form').forEach(form => form.addEventListener('submit', event => {
        if (liveFilters.get(form)?.()) return;
        if (form.dataset.confirmed !== 'yes') {
            const messages = [];
            if ([...dirtyForms].some(other => other !== form)) messages.push({
                text: 'Terdapat perubahan lain yang belum disimpan. Teruskan tanpa menyimpan perubahan lain?', intent: 'discard',
            });
            if (form.dataset.confirm) messages.push({text: form.dataset.confirm, intent: 'submit'});
            if (messages.length) {
                event.preventDefault();
                if (!confirmation || pendingConfirmation) return;
                pendingConfirmation = {form, submitter: event.submitter, messages};
                showNextConfirmation();
                return;
            }
        }
        if (form.dataset.submitting === 'yes') { event.preventDefault(); return; }
        form.dataset.submitting = 'yes';
        dirtyForms.clear();
        form.querySelectorAll('button[type=submit]').forEach(button => {
            // A named submitter must stay enabled until the browser serialises its value.
            if (button !== event.submitter || !button.name) button.disabled = true;
            button.setAttribute('aria-busy', 'true');
        });
    }));
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('form').forEach(form => {
            delete form.dataset.submitting;
            form.querySelectorAll('button[type=submit]').forEach(button => { button.disabled = false; button.removeAttribute('aria-busy'); });
        });
    });
    // Progressive enhancement: the scoped native select remains usable without JavaScript.
    document.querySelectorAll('[data-ptj-combobox]').forEach(root => {
        const select = root.querySelector('select');
        if (!select || !select.options.length) return;
        const fieldLabel = root.dataset.ptjCombobox || 'PTJ';
        const choices = [...select.options].filter(option => option.value && !option.disabled).map(option => ({ value: option.value, label: option.text }));
        const shell = document.createElement('div'); shell.className = 'ptj-picker';
        const input = document.createElement('input'); input.id = select.id + '-search'; input.type = 'text'; input.autocomplete = 'off'; input.placeholder = 'Pilih atau cari ' + fieldLabel; input.required = select.required;
        input.setAttribute('role', 'combobox'); input.setAttribute('aria-autocomplete', 'list'); input.setAttribute('aria-expanded', 'false'); input.setAttribute('aria-haspopup', 'listbox');
        const button = document.createElement('button'); button.type = 'button'; button.className = 'ptj-picker-toggle'; button.setAttribute('aria-label', 'Buka senarai ' + fieldLabel); button.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
        const list = document.createElement('ul'); list.id = select.id + '-options'; list.className = 'ptj-options'; list.setAttribute('role', 'listbox'); list.setAttribute('aria-label', 'Pilihan ' + fieldLabel); list.hidden = true; input.setAttribute('aria-controls', list.id);
        const status = document.createElement('span'); status.className = 'sr-only'; status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
        shell.append(input, button, list, status); root.append(shell);
        const label = document.querySelector('label[for="' + select.id + '"]'); if (label) label.htmlFor = input.id;
        let filtered = choices, active = -1, query = '';
        function selectedLabel() { return choices.find(choice => choice.value === select.value)?.label || ''; }
        input.value = selectedLabel(); select.hidden = true; select.required = false;
        function close() { list.hidden = true; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); active = -1; }
        function highlight(index) {
            active = index;
            [...list.querySelectorAll('[role=option]')].forEach((option, i) => { option.classList.toggle('is-active', i === active); });
            const option = list.querySelectorAll('[role=option]')[active];
            if (option) { input.setAttribute('aria-activedescendant', option.id); option.scrollIntoView({ block: 'nearest' }); }
            else input.removeAttribute('aria-activedescendant');
        }
        function choose(choice) {
            select.value = choice.value; input.value = choice.label; query = ''; input.setCustomValidity(''); close();
            select.dispatchEvent(new Event('change', { bubbles: true })); input.focus({ preventScroll: true }); close();
        }
        function draw() {
            filtered = choices.filter(choice => choice.label.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()));
            list.replaceChildren(); active = -1; input.removeAttribute('aria-activedescendant');
            filtered.forEach((choice, i) => {
                const option = document.createElement('li'); option.id = list.id + '-' + i; option.setAttribute('role', 'option'); option.setAttribute('aria-selected', String(choice.value === select.value)); option.textContent = choice.label;
                option.addEventListener('mousedown', event => event.preventDefault()); option.addEventListener('click', () => choose(choice)); list.append(option);
            });
            if (!filtered.length) { const empty = document.createElement('li'); empty.className = 'ptj-no-results'; empty.textContent = 'Tiada ' + fieldLabel + ' sepadan.'; list.append(empty); }
            list.hidden = false; input.setAttribute('aria-expanded', 'true'); status.textContent = filtered.length ? filtered.length + ' ' + fieldLabel + ' ditemui.' : 'Tiada ' + fieldLabel + ' sepadan.';
        }
        input.addEventListener('focus', () => { query = ''; input.select(); draw(); });
        input.addEventListener('click', () => { if (list.hidden) { query = ''; draw(); } });
        input.addEventListener('input', () => { query = input.value; select.value = ''; input.setCustomValidity(query ? 'Pilih ' + fieldLabel + ' daripada senarai.' : ''); draw(); });
        input.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); if (list.hidden) draw(); highlight(filtered.length ? (active < 0 ? (event.key === 'ArrowDown' ? 0 : filtered.length - 1) : (active + (event.key === 'ArrowDown' ? 1 : -1) + filtered.length) % filtered.length) : -1); }
            else if (event.key === 'Enter' && !list.hidden) { event.preventDefault(); if (active >= 0) choose(filtered[active]); }
            else if (event.key === 'Escape') { event.preventDefault(); close(); }
            else if (event.key === 'Tab') close();
        });
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => { if (!list.hidden) close(); else { input.focus(); query = ''; draw(); } });
        root.addEventListener('focusout', event => { if (!root.contains(event.relatedTarget)) close(); });
        document.addEventListener('pointerdown', event => { if (!root.contains(event.target)) close(); });
        select.addEventListener('change', () => { input.value = selectedLabel(); input.setCustomValidity(''); });
    });

    const reviewBulk = document.getElementById('review-bulk');
    if (reviewBulk) {
        const selections = Array.from(reviewBulk.elements).filter(field => field.name === 'pilihan[]');
        const button = reviewBulk.querySelector('button[type=submit]');
        const status = reviewBulk.querySelector('[data-review-selection-count]');
        const syncSelection = () => {
            const count = selections.filter(field => field.checked).length;
            status.textContent = count + ' dipilih';
            button.disabled = count === 0;
        };
        selections.forEach(field => field.addEventListener('change', syncSelection));
        window.addEventListener('pageshow', syncSelection);
        syncSelection();
    }

    const deadline = Number(document.body.dataset.deadline) * 1000;
    if (deadline > 0) {
        const warning = document.getElementById('session-warning');
        setTimeout(() => { if (warning && !warning.open) warning.showModal(); }, Math.max(0, deadline - Date.now() - 300000));
        setTimeout(() => { window.location.assign('/login'); }, Math.max(0, deadline - Date.now()));
    }
    for (const form of document.querySelectorAll('form[data-live-filter]')) {
        const resultsId = form.dataset.liveFilter;
        let results = resultsId ? document.getElementById(resultsId) : null;
        const manual = form.querySelector('[data-live-filter-submit]');
        const context = form.querySelector('[data-live-filter-context]');
        const initialContext = context?.value;
        if (!manual || (resultsId && !results)) continue;
        const updatesResults = () => results && (!context || context.value === initialContext);
        liveFilters.set(form, updatesResults);

        const status = document.createElement('p');
        status.className = 'sr-only';
        status.setAttribute('role', 'status');
        form.after(status);
        let timer;
        let pending;
        const filterUrl = () => {
            const url = new URL(form.action);
            url.search = '';
            for (const [key, value] of new FormData(form)) {
                if (value !== '' && (key !== context?.name || context?.hasAttribute('data-live-filter-context-query'))) url.searchParams.append(key, value);
            }
            return url;
        };
        if (resultsId === 'reference-results' || resultsId === 'os-rate-results') {
            document.addEventListener('click', event => {
                const link = event.target.closest('[data-reference-page]');
                if (!link || !results?.contains(link) || event.defaultPrevented || event.metaKey ||
                    event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;

                clearTimeout(timer);
                pending?.abort();
                event.preventDefault();
                const url = filterUrl();
                url.searchParams.set('page', new URL(link.href).searchParams.get('page'));
                window.location.assign(url);
            });
        }
        const submit = () => {
            clearTimeout(timer);
            if (form.checkValidity()) form.requestSubmit();
        };
        const search = event => {
            if (event.isComposing || !event.target.matches('input[type=search], input[type=number], input[type=text]')) return;
            pending?.abort();
            results?.removeAttribute('aria-busy');
            status.textContent = '';
            clearTimeout(timer);
            timer = setTimeout(submit, 300);
        };
        form.addEventListener('input', search);
        form.addEventListener('compositionend', search);
        form.addEventListener('change', event => {
            if (event.target.matches('select, input[type=checkbox], input[type=radio]')) submit();
        });
        form.addEventListener('submit', async event => {
            clearTimeout(timer);
            pending?.abort();
            if (event.defaultPrevented || !updatesResults()) return;

            event.preventDefault();
            const request = pending = new AbortController();
            const url = filterUrl();
            results.setAttribute('aria-busy', 'true');
            status.textContent = 'Mengemas kini senarai…';

            try {
                const response = await fetch(url, { signal: request.signal });
                if (!response.ok || response.redirected) throw new Error('Filter results unavailable');
                const html = await response.text();
                if (request.signal.aborted) return;
                const page = new DOMParser().parseFromString(html, 'text/html');
                const replacement = page.getElementById(resultsId);
                if (!replacement) throw new Error('Filter results missing');

                results.replaceWith(replacement);
                results = replacement;
                status.textContent = results.querySelector('[data-live-filter-count]')?.textContent.trim() || 'Senarai dikemas kini.';
                history.replaceState(history.state, '', url);
            } catch {
                if (!request.signal.aborted) window.location.assign(url);
            }
        });
        manual.hidden = true;
    }
})();
