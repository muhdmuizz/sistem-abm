window.abmRememberComparison = async (select, cycle) => {
    const endpoint=select.dataset.comparisonPreference;
    if(!endpoint||!select.value||!cycle)return true;
    const csrf=document.querySelector('meta[name="csrf-token"]')?.content;
    const prior=[...select.options].find(option=>option.defaultSelected)?.value;
    const existing=select.form?.querySelector('[data-comparison-error]');
    if(existing)existing.remove();
    select.disabled=true;
    try {
        if(!csrf)throw new Error('csrf');
        const response=await fetch(endpoint,{method:'POST',credentials:'same-origin',
            headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},
            body:JSON.stringify({kitaran_id:cycle,banding:select.value})});
        if(!response.ok)throw new Error('preference');
        return true;
    } catch(_) {
        if(prior!==undefined)select.value=prior;
        const warning=document.createElement('p');warning.className='notice error';warning.dataset.comparisonError='';
        warning.setAttribute('role','alert');warning.textContent='Pilihan tahun tidak dapat disimpan. Cuba semula.';
        select.form?.prepend(warning);
        return false;
    } finally {select.disabled=false;}
};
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

    // Keep disclosure preferences separate for the desktop sidebar and mobile drawer.
    // The compact desktop rail always exposes every authorised leaf.
    const groups = Array.from(document.querySelectorAll('details[data-nav-group]')).map(group => {
        const desktop = !!group.closest('.sidebar');
        const key = 'abm.nav-group.' + (desktop ? 'desktop.' : 'mobile.') + group.dataset.navGroup;
        let preferred = true;
        try { preferred = localStorage.getItem(key) !== 'closed'; } catch (_) {}
        if (group.hasAttribute('data-active-group')) preferred = true;
        const state = {group, desktop, preferred};
        group.querySelector('summary')?.addEventListener('click', event => {
            event.preventDefault();
            state.preferred = !group.open;
            group.open = state.preferred;
            try { localStorage.setItem(key, state.preferred ? 'open' : 'closed'); } catch (_) {}
        });
        return state;
    });
    const applyGroups = collapsed => {
        for (const state of groups) state.group.open = (state.desktop && collapsed) || state.preferred;
    };
    const toggle = document.getElementById('sidebar-toggle');
    const apply = (collapsed) => {
        document.body.classList.toggle('sidebar-collapsed', collapsed);
        applyGroups(collapsed);
        toggle?.setAttribute('aria-expanded', String(!collapsed));
        toggle?.setAttribute('aria-label', collapsed ? 'Kembangkan navigasi' : 'Runtuhkan navigasi');
        toggle?.setAttribute('title', collapsed ? 'Kembangkan navigasi' : 'Runtuhkan navigasi');
    };
    try { apply(localStorage.getItem('abm.sidebar.collapsed') === 'yes'); } catch (_) { apply(document.body.classList.contains('sidebar-collapsed')); }
    toggle?.addEventListener('click', () => {
        const collapsed = !document.body.classList.contains('sidebar-collapsed');
        apply(collapsed);
        try { localStorage.setItem('abm.sidebar.collapsed', collapsed ? 'yes' : 'no'); } catch (_) {}
    });
    const navigation = document.getElementById('mobile-navigation');
    document.getElementById('mobile-open')?.addEventListener('click', () => navigation.showModal());
    document.getElementById('mobile-close')?.addEventListener('click', () => navigation.close());
    const activeAssignment = select => {
        const row = select.closest('[data-assignment-row]');
        return !row || (!!row.closest('.role-group')?.querySelector('.role-enabled')?.checked
            && !!row.querySelector('input[name$="[selected]"]')?.checked);
    };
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
            identityWorkplace.dataset.pickerValidation = identityWorkplace.selectedOptions[0]?.disabled
                ? 'Pilih semula Tempat Bertugas daripada PTJ pengguna.' : '';
            window.abmRefreshPtjPicker?.(identityWorkplace);
        }
        document.querySelectorAll('[data-own-workplace]').forEach(select => {
            let selectedInvalid = false;
            for (const option of select.options) {
                const scopePtj = select.closest('[data-assignment-row]').querySelector('select[name$="[ptj_id]"]')?.value;
                const invalid = !!option.value && (option.value !== identityWorkplace?.value || option.dataset.parent !== scopePtj);
                if (invalid && option.selected) selectedInvalid = true;
                option.hidden = invalid && !option.selected;
                option.disabled = invalid && !option.selected;
                // Preserve the stale selected ID for review, but do not offer it as an eligible choice.
                if (invalid) option.dataset.pickerIneligible = 'true';
                else delete option.dataset.pickerIneligible;
            }
            // Never turn a withdrawn own-workplace restriction into an all-workplaces grant.
            select.dataset.pickerValidation = selectedInvalid ? 'Pilih semula skop Tempat Bertugas selepas perubahan organisasi.' : '';
            if (!select.hidden) select.setCustomValidity(activeAssignment(select) ? select.dataset.pickerValidation : '');
            window.abmRefreshPtjPicker?.(select);
        });
        document.querySelectorAll('.role-group').forEach(group => {
            const enabled = group.querySelector('.role-enabled').checked;
            const count = group.querySelectorAll('[data-assignment-row] input[type=checkbox]:checked').length;
            group.querySelector('.assignment-count').textContent = enabled ? (group.dataset.role === 'superadmin' ? 'Seluruh sistem' : count + ' dipilih') : 'Tidak diberi';
        });
        document.querySelectorAll('[data-assignment-row] select[name$="[ptj_id]"]').forEach(select => window.abmRefreshPtjPicker?.(select));
    };
    let nextRow = 100000;
    document.addEventListener('click', event => {
        const add = event.target.closest('.add-assignment');
        if (add) {
            const group = add.closest('.role-group');
            const html = group.querySelector('template').innerHTML.replaceAll('NEWROW', String(nextRow++));
            const rows = group.querySelector('.assignment-rows');
            rows.insertAdjacentHTML('beforeend', html);
            refreshSelectors();
            window.abmEnhancePtjPickers?.(rows);
        }
        const remove = event.target.closest('.remove-assignment');
        if (remove) {
            remove.closest('[data-assignment-row]').remove();
            refreshSelectors();
        }
    });
    document.addEventListener('change', event => {
        // A search field blur is not a committed organisational change.
        // Only the native select's explicit selection refreshes dependent scopes.
        if (event.target.matches('[data-picker-preserve-selection] input[role=combobox]')) return;
        if (event.target.matches('#identity-ptj, #identity-workplace, select[name$="[ptj_id]"]')) refreshSelectors(true);
        else refreshSelectors();
    });

    refreshSelectors();
    const registrationActivity = document.getElementById('registration-activity');
    const registrationPlace = document.getElementById('registration-place');
    if (registrationActivity && registrationPlace) {
        const updatePlaces = () => {
            const restricted = registrationActivity.selectedOptions[0]?.dataset.restrictedPlace;
            for (const option of registrationPlace.options) {
                const invalid = !!option.value && !!restricted && option.value !== restricted;
                option.hidden = invalid;
                option.disabled = invalid;
            }
            if (registrationPlace.selectedOptions[0]?.disabled) registrationPlace.value = '';
            registrationPlace.dispatchEvent(new Event('change',{bubbles:true}));
        };
        registrationActivity.addEventListener('change',updatePlaces);
        updatePlaces();
    }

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
        // Export owns its attachment lifecycle; the native fallback must also remain reusable.
        // Keep the shared persistent save guard out of this server-rate-limited form.
        if (form.matches('[data-export-form],[data-pdf-form]')) { dirtyForms.delete(form); return; }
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
            form.querySelectorAll('button[type=submit]').forEach(button => {
                if(!button.matches('[data-analysis-expand-all],[data-analysis-collapse-all]'))button.disabled = false;
                button.removeAttribute('aria-busy');
            });
        });
    });
    // Progressive enhancement: the scoped native select remains usable without JavaScript.
    const pickerClosers = new WeakMap();
    const pickerRefreshers = new WeakMap();
    window.abmRefreshPtjPicker = select => pickerRefreshers.get(select.closest('[data-ptj-combobox]'))?.();
    window.abmEnhancePtjPickers = (container = document) => container.querySelectorAll('[data-ptj-combobox]').forEach(root => {
        if (pickerClosers.has(root)) return;
        const select = root.querySelector('select');
        if (!select || !select.options.length) return;
        const fieldLabel = root.dataset.ptjCombobox || 'PTJ';
        const preserveSelection = root.hasAttribute('data-picker-preserve-selection');
        const includeEmpty = root.hasAttribute('data-picker-empty-option');
        const choices = () => [...select.options].filter(option => (option.value || includeEmpty) && !option.disabled && !option.hidden && !option.dataset.pickerIneligible)
            .map(option => ({ value: option.value, label: option.text }));
        const shell = document.createElement('div'); shell.className = 'ptj-picker';
        const input = document.createElement('input'); input.id = select.id + '-search'; input.type = 'text'; input.autocomplete = 'off'; input.placeholder = 'Pilih atau cari ' + fieldLabel; input.required = select.required;
        for (const attribute of ['aria-describedby','aria-invalid']) if (select.hasAttribute(attribute)) input.setAttribute(attribute,select.getAttribute(attribute));
        let serverInvalid = select.getAttribute('aria-invalid') === 'true';
        input.setAttribute('role', 'combobox'); input.setAttribute('aria-autocomplete', 'list'); input.setAttribute('aria-expanded', 'false'); input.setAttribute('aria-haspopup', 'listbox');
        const button = document.createElement('button'); button.type = 'button'; button.className = 'ptj-picker-toggle'; button.setAttribute('aria-label', 'Buka senarai ' + fieldLabel); button.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
        const list = document.createElement('ul'); list.id = select.id + '-options'; list.className = 'ptj-options'; list.setAttribute('role', 'listbox'); list.setAttribute('aria-label', 'Pilihan ' + fieldLabel); list.hidden = true; input.setAttribute('aria-controls', list.id);
        const status = document.createElement('span'); status.className = 'sr-only'; status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
        shell.append(input, button, list, status); root.append(shell);
        const label = document.querySelector('label[for="' + select.id + '"]'); if (label) label.htmlFor = input.id;
        let filtered = choices(), active = -1, query = '';
        function selectedLabel() {
            if (preserveSelection) return (select.value || includeEmpty) ? (select.selectedOptions[0]?.text || '') : '';
            return choices().find(choice => choice.value === select.value)?.label || '';
        }
        function validateInput(message = '') {
            const active = !preserveSelection || activeAssignment(select);
            input.setCustomValidity(active ? message : '');
            if (active && (message || serverInvalid)) input.setAttribute('aria-invalid','true'); else input.removeAttribute('aria-invalid');
        }
        if (preserveSelection) input.addEventListener('invalid', () => {
            // A selected, invalid scope must remain blocking even if its group was collapsed.
            const group = select.closest('.role-group');
            if (group && activeAssignment(select)) group.open = true;
        });
        input.value = selectedLabel(); select.hidden = true; select.required = false;
        // The visible proxy must own validation; an invalid hidden select cannot receive focus.
        if (preserveSelection) { select.setCustomValidity(''); validateInput(select.dataset.pickerValidation || ''); }
        function close() { list.hidden = true; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); active = -1; }
        function highlight(index) {
            active = index;
            [...list.querySelectorAll('[role=option]')].forEach((option, i) => { option.classList.toggle('is-active', i === active); });
            const option = list.querySelectorAll('[role=option]')[active];
            if (option) { input.setAttribute('aria-activedescendant', option.id); option.scrollIntoView({ block: 'nearest' }); }
            else input.removeAttribute('aria-activedescendant');
        }
        function choose(choice) {
            if (!choices().some(item => item.value === choice.value)) { close(); return; }
            select.value = choice.value; input.value = choice.label; query = '';
            serverInvalid = false; validateInput(''); close();
            select.dispatchEvent(new Event('change', { bubbles: true })); input.focus({ preventScroll: true }); close();
        }
        function draw() {
            filtered = choices().filter(choice => choice.label.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()));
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
        input.addEventListener('input', () => {
            query = input.value;
            // Scope/account search is not a selection. In particular, typing or
            // clearing a query must never implicitly widen a workplace restriction.
            if (!preserveSelection) select.value = '';
            validateInput(preserveSelection || query ? 'Pilih ' + fieldLabel + ' daripada senarai.' : '');
            draw();
        });
        input.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); if (list.hidden) draw(); highlight(filtered.length ? (active < 0 ? (event.key === 'ArrowDown' ? 0 : filtered.length - 1) : (active + (event.key === 'ArrowDown' ? 1 : -1) + filtered.length) % filtered.length) : -1); }
            else if (event.key === 'Enter' && !list.hidden) { event.preventDefault(); if (active >= 0) choose(filtered[active]); }
            else if (event.key === 'Escape') { event.preventDefault(); if (preserveSelection) syncCommitted(); else close(); }
            else if (event.key === 'Tab') close();
        });
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => { if (!list.hidden) close(); else { input.focus(); query = ''; draw(); } });
        root.addEventListener('focusout', event => { if (!root.contains(event.relatedTarget)) close(); });
        function syncCommitted() {
            query = ''; input.value = selectedLabel();
            validateInput(preserveSelection ? (select.dataset.pickerValidation || '') : '');
            close();
        }
        pickerClosers.set(root, close);
        pickerRefreshers.set(root, syncCommitted);
        select.addEventListener('change', syncCommitted);
    });

    window.abmEnhancePtjPickers();
    document.addEventListener('pointerdown', event => {
        document.querySelectorAll('[data-ptj-combobox]').forEach(root => {
            if (!root.contains(event.target)) pickerClosers.get(root)?.();
        });
    });

    const reviewBulk = document.getElementById('review-bulk');
    if (reviewBulk) {
        const selections = Array.from(reviewBulk.elements).filter(field => field.name === 'pilihan[]');
        const button = reviewBulk.querySelector('button[type=submit]');
        const status = reviewBulk.querySelector('[data-review-selection-count]');
        const total = reviewBulk.querySelector('[data-review-selection-total]');
        const clear = reviewBulk.querySelector('[data-review-selection-clear]');
        const syncSelection = () => {
            const checked = selections.filter(field => field.checked);
            const count = checked.length;
            const cents = checked.reduce((sum, field) => sum + BigInt(field.dataset.reviewAmountCents || '0'), 0n);
            const digits = (cents < 0n ? -cents : cents).toString().padStart(3, '0');
            status.textContent = count + ' dipilih';
            total.textContent = 'RM ' + (cents < 0n ? '-' : '') + digits.slice(0, -2).replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + digits.slice(-2);
            button.disabled = count === 0;
            clear.disabled = count === 0;
            reviewBulk.hidden = count === 0;
        };
        clear.addEventListener('click', () => {
            const first = selections.find(field => field.checked);
            for (const field of selections) {
                field.checked = false;
                field.dispatchEvent(new Event('change', {bubbles: true}));
            }
            syncSelection();
            first?.focus();
        });
        selections.forEach(field => field.addEventListener('change', syncSelection));
        window.addEventListener('pageshow', syncSelection);
        syncSelection();
    }

    for (const form of document.querySelectorAll('form[data-review-validation]')) {
        const fields = [...form.querySelectorAll('[data-review-required]')];
        const updateMessage = field => {
            const error = document.getElementById(field.getAttribute('aria-describedby'));
            field.setCustomValidity('');
            const missing = field.validity.valueMissing;
            const long = field.validity.tooLong;
            const message = missing ? field.dataset.reviewRequired :
                (long ? 'Kandungan melebihi panjang yang dibenarkan.' : '');
            if (message) field.setCustomValidity(message);
            if (error) {
                error.textContent = message;
                error.hidden = !message;
            }
            field.toggleAttribute('aria-invalid', !!message);
            if (message) field.setAttribute('aria-invalid', 'true');
            return !message;
        };
        for (const field of fields) {
            field.addEventListener('input', () => updateMessage(field));
            field.addEventListener('change', () => updateMessage(field));
        }
        form.addEventListener('invalid', event => {
            if (!fields.includes(event.target)) return;
            event.preventDefault(); // Browser language is not necessarily Malay.
            updateMessage(event.target);
            const first = fields.find(field => !field.validity.valid);
            if (first === event.target) first.focus();
        }, true);
    }

    // The shared row action tooltip keeps normal names and uses the viewport's
    // coordinates to avoid being clipped by a horizontally scrolling table.
    let reviewTip = null;
    let reviewTipTimer;
    const reviewAction = target => target.closest?.('.review-summary-table .reference-action, .review-financial-table .reference-action');
    function showReviewTip(wrapper) {
        if (!wrapper) return;
        clearTimeout(reviewTipTimer);
        if (reviewTip?.wrapper === wrapper) return;
        const tip = wrapper.querySelector('.reference-action-tip');
        const control = wrapper.querySelector('a,button');
        if (!tip || !control) return;
        hideReviewTip();
        tip.dataset.reviewTipVisible = 'true';
        reviewTip = {wrapper, tip, control};
        positionReviewTip();
    }
    function positionReviewTip() {
        if (!reviewTip) return;
        const {control, tip} = reviewTip;
        const bounds = control.getBoundingClientRect(), size = tip.getBoundingClientRect();
        if (bounds.bottom <= 0 || bounds.top >= innerHeight || bounds.right <= 0 || bounds.left >= innerWidth) {
            hideReviewTip();
            return;
        }
        tip.style.left = Math.max(4, Math.min(innerWidth - size.width - 4, bounds.left + (bounds.width - size.width) / 2)) + 'px';
        tip.style.top = (bounds.top - size.height - 8 >= 0 ? bounds.top - size.height - 8 : Math.max(4, Math.min(innerHeight - size.height - 4, bounds.bottom + 8))) + 'px';
    }
    function hideReviewTip() {
        clearTimeout(reviewTipTimer);
        if (reviewTip) delete reviewTip.tip.dataset.reviewTipVisible;
        reviewTip = null;
    }
    document.addEventListener('pointerover', event => {
        const wrapper = reviewAction(event.target);
        if (event.pointerType !== 'touch' && wrapper) showReviewTip(wrapper);
    });
    document.addEventListener('pointerout', event => {
        const wrapper = reviewAction(event.target);
        if (wrapper && !wrapper.contains(event.relatedTarget) && !wrapper.contains(document.activeElement)) reviewTipTimer = setTimeout(hideReviewTip, 180);
    });
    document.addEventListener('focusin', event => { const wrapper = reviewAction(event.target); if (wrapper) showReviewTip(wrapper); });
    document.addEventListener('focusout', event => {
        const wrapper = reviewAction(event.target);
        if (wrapper && !wrapper.contains(event.relatedTarget)) hideReviewTip();
    });
    window.addEventListener('scroll', () => {
        // Keep a keyboard-focused action's tooltip in view during focus scrolling.
        if (reviewTip?.wrapper.contains(document.activeElement)) positionReviewTip();
        else hideReviewTip();
    }, true);
    window.addEventListener('resize', hideReviewTip);
    document.addEventListener('keydown', event => { if (event.key === 'Escape') hideReviewTip(); });

    // Non-modal contextual panel on desktop; full-screen modal reading surface
    // on mobile, with explicit labelled navigation back to the invoking action.
    const reviewPanel = document.querySelector('[data-review-panel]');
    if (reviewPanel) {
        const close = reviewPanel.querySelector('[data-review-panel-close]');
        const viewport = matchMedia('(max-width: 767px)');
        const background = [...document.querySelectorAll('#content > *, .sidebar, .app-header, .workspace-footer, .skip-link')]
            .filter(el => el !== reviewPanel && !el.contains(reviewPanel) && !el.inert);
        const syncModal = () => {
            if (viewport.matches) {
                reviewPanel.setAttribute('role', 'dialog');
                reviewPanel.setAttribute('aria-modal', 'true');
                background.forEach(el => { el.inert = true; });
            } else {
                reviewPanel.removeAttribute('role');
                reviewPanel.removeAttribute('aria-modal');
                background.forEach(el => { el.inert = false; });
            }
        };
        syncModal();
        viewport.addEventListener('change', syncModal);
        reviewPanel.querySelector('#thread-heading')?.focus({preventScroll: true});
        document.addEventListener('keydown', event => {
            if (document.querySelector('dialog[open]')) return;
            if (event.key === 'Escape' && (viewport.matches || reviewPanel.contains(document.activeElement))) {
                event.preventDefault();
                close?.click();
            }
            if (event.key === 'Tab' && viewport.matches) {
                const focusable = [...reviewPanel.querySelectorAll('a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled])')].filter(el => el.getClientRects().length);
                if (!focusable.length) return;
                if (event.shiftKey && (document.activeElement === focusable[0] || !focusable.includes(document.activeElement))) {
                    event.preventDefault(); focusable.at(-1).focus();
                } else if (!event.shiftKey && document.activeElement === focusable.at(-1)) {
                    event.preventDefault(); focusable[0].focus();
                }
            }
        });
    } else if (location.hash.startsWith('#review-thread-')) {
        (document.getElementById(location.hash.slice(1)) || document.getElementById('review-amounts'))?.focus();
    }

    // Server remains authoritative. Only trusted foreground interaction renews
    // the idle lease; autosave, polling and visibility changes never renew it.
    let deadline = Number(document.body.dataset.deadline) * 1000;
    const warning = document.getElementById('session-warning');
    const sessionForm = warning?.querySelector('form');
    if (deadline > 0 && sessionForm) {
        const action = sessionForm.querySelector('button[type="submit"]');
        const description = document.getElementById('session-description');
        const limit = document.getElementById('session-limit');
        const token = sessionForm.querySelector('[name="_token"]').value;
        const statusUrl = document.body.dataset.sessionStatusUrl;
        const loginUrl = document.body.dataset.sessionLoginUrl;
        const title = document.getElementById('session-title');
        const normalTitle = title.textContent;
        const normalDescription = description.textContent;
        const normalLimit = limit.textContent;
        const normalAction = action.innerHTML;
        let timer, pending = false, expired = false, unverified = false, warnedDeadline = 0;
        let lastRenewal = Date.now();
        let resumeCheck = false;

        function showWarning() {
            warnedDeadline = deadline;
            if (!warning.open) warning.showModal();
        }

        function expire(denied = false) {
            if (expired) return;
            expired = true;
            warning.dataset.sessionLocked = 'true';
            clearTimeout(timer);
            title.textContent = denied ? 'Akses Tidak Dibenarkan' : 'Sesi Telah Tamat';
            description.textContent = 'Sesi tidak lagi boleh digunakan untuk menyimpan perubahan. Log masuk semula untuk membuka draf terakhir yang berjaya disimpan.';
            limit.textContent = 'Perubahan yang belum disimpan mungkin hilang apabila meninggalkan halaman.';
            action.textContent = 'Log masuk semula';
            if (!warning.open) warning.showModal();
            // Lock interaction, but do not silently navigate away from
            // potentially unsaved spreadsheet work. Reauthentication is explicit.
        }

        function lockUnverified(message) {
            unverified = true;
            warning.dataset.sessionLocked = 'true';
            clearTimeout(timer);
            title.textContent = 'Sesi Tidak Dapat Disahkan';
            description.textContent = message;
            limit.textContent = 'Semak sesi semula sebelum meneruskan kerja. Perubahan belum disimpan masih berada pada halaman ini.';
            action.textContent = 'Semak sesi semula';
            if (!warning.open) warning.showModal();
        }

        function resetWarning() {
            unverified = false;
            delete warning.dataset.sessionLocked;
            title.textContent = normalTitle;
            description.textContent = normalDescription;
            limit.textContent = normalLimit;
            action.innerHTML = normalAction;
        }

        function schedule() {
            clearTimeout(timer);
            if (expired || unverified) return;
            const next = warnedDeadline === deadline ? deadline : deadline - 300000;
            timer = setTimeout(checkDeadline, Math.max(0, next - Date.now()));
        }

        async function requestSession(renew = false) {
            const response = await fetch(renew ? sessionForm.action : statusUrl, {
                method: renew ? 'POST' : 'GET',
                headers: {Accept: 'application/json', ...(renew ? {'X-CSRF-TOKEN': token} : {})},
                credentials: 'same-origin', cache: 'no-store', redirect: 'manual',
                signal: AbortSignal.timeout(10000),
            });
            if (response.type === 'opaqueredirect' || response.redirected || [401, 419].includes(response.status)) {
                expire();
                return false;
            }
            if (response.status === 403) {
                expire(true);
                return false;
            }
            if (response.status === 429) throw new Error('throttled');
            if (!response.ok) throw new Error('unavailable');
            const result = await response.json();
            if (!Number.isSafeInteger(result.deadline) || result.deadline <= 0) throw new Error('Invalid session deadline');
            deadline = result.deadline * 1000;
            return true;
        }

        async function checkDeadline() {
            if (expired) return;
            if (pending) {
                resumeCheck = true;
                return;
            }
            pending = true;
            let verified = false, message = 'Sambungan tidak tersedia. Semak sesi semula apabila sambungan pulih.';
            if (unverified) action.disabled = true;
            try {
                // A different tab may have legitimately renewed this same
                // session. Check the server before warning or leaving.
                verified = await requestSession();
                if (verified) resetWarning();
            } catch (error) {
                if (error.message === 'throttled') message = 'Terlalu banyak permintaan. Tunggu sebentar sebelum menyemak sesi semula.';
                // Never assume a failed status request extended the session.
            } finally {
                pending = false;
                action.disabled = false;
            }
            if (expired) return;
            if (Date.now() >= deadline) {
                if (verified) expire();
                else lockUnverified(message);
                return;
            }
            if (Date.now() >= deadline - 300000) showWarning();
            else if (warning.open) warning.close();
            resumeCheck = false;
            schedule();
        }

        async function renewSession(explicit = false) {
            if (expired || pending) return;
            pending = true;
            lastRenewal = Date.now();
            if (explicit) action.disabled = true;
            try {
                if (await requestSession(true)) {
                    resetWarning();
                    if (explicit) {
                        warning.close();
                        // At the absolute limit, renewal cannot move the
                        // deadline. Let the user work until that deadline.
                        warnedDeadline = deadline - Date.now() <= 300000 ? deadline : 0;
                    } else if (deadline - Date.now() > 300000 && warning.open) {
                        warning.close();
                    }
                }
            } catch (error) {
                if (explicit) description.textContent = error.message === 'throttled'
                    ? 'Terlalu banyak permintaan. Tunggu sebentar sebelum mencuba lagi.'
                    : 'Sesi tidak dapat diteruskan. Cuba semula sebelum sesi tamat.';
            } finally {
                pending = false;
                action.disabled = false;
                if (!expired && (resumeCheck || Date.now() >= deadline)) {
                    resumeCheck = false;
                    void checkDeadline();
                } else schedule();
            }
        }

        const genuineActivity = event => {
            if (!event.isTrusted || document.hidden || warning.open || expired || unverified || pending) return;
            if (Date.now() - lastRenewal < 60000) return;
            void renewSession();
        };
        for (const type of ['pointerdown', 'keydown', 'input', 'wheel']) {
            document.addEventListener(type, genuineActivity, {capture: true, passive: true});
        }
        sessionForm.addEventListener('submit', event => {
            event.preventDefault();
            if (expired) window.location.assign(loginUrl);
            else if (unverified) void checkDeadline();
            else void renewSession(true);
        });
        warning.addEventListener('cancel', event => {
            if (expired || unverified) event.preventDefault();
        });
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && !expired && !unverified && deadline - Date.now() <= 300000) void checkDeadline();
        });
        schedule();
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
        const reviewSearch = form.hasAttribute('data-review-search');
        const query = form.querySelector('[data-review-query]');
        const clearQuery = form.querySelector('[data-review-clear]');
        const feedback = reviewSearch ? document.getElementById('review-financial-feedback') : null;
        const updateClear = () => { if (clearQuery) clearQuery.hidden = !query.value; };
        updateClear();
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
            if (feedback) feedback.hidden = true;
            updateClear();
            clearTimeout(timer);
            timer = setTimeout(submit, reviewSearch ? 180 : 300);
        };
        clearQuery?.addEventListener('click', () => {
            query.value = '';
            updateClear();
            query.focus();
            submit();
        });
        feedback?.querySelector('[data-review-retry]')?.addEventListener('click', () => { query?.focus(); submit(); });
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
            if (feedback) feedback.hidden = true;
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
                if (!request.signal.aborted) {
                    if (feedback) {
                        results.removeAttribute('aria-busy');
                        feedback.hidden = false;
                        status.textContent = 'Carian gagal. Cuba semula.';
                    } else {
                        window.location.assign(url);
                    }
                }
            }
        });
        manual.hidden = true;
    }
})();


// AD-010: filter changes obtain a fresh authorised report; expansion only
// reveals the already-rendered rows from the current read snapshot.
(() => {
    const form=document.querySelector('[data-analysis-filters]');
    if(!form) return;
    const manual=form.querySelector('[data-analysis-submit]');
    const expansion=form.querySelector('input[name="butiran"]');
    const rows=[...form.querySelectorAll('[data-analysis-os]')].map(row=>({
        row,code:row.dataset.analysisOs,toggle:row.querySelector('.analysis-expand'),
        details:form.querySelector('[data-analysis-detail="'+row.dataset.analysisOs+'"]'),
    })).filter(r=>r.toggle&&r.details);
    const expand=form.querySelector('[data-analysis-expand-all]'),collapse=form.querySelector('[data-analysis-collapse-all]');
    const reset={kitaran_id:['fasa_id','aktiviti_kewangan_id','ptj_id','os','banding'],fasa_id:['aktiviti_kewangan_id','ptj_id','os'],aktiviti_kewangan_id:['ptj_id','os'],ptj_id:['os']};
    form.addEventListener('change',async event=>{
        if(!(event.target instanceof HTMLSelectElement)) return;
        for(const name of reset[event.target.name]??[]) {
            const field=form.elements.namedItem(name);
            if(field instanceof HTMLSelectElement) { field.value=''; if(name==='banding') field.disabled=true; }
        }
        if(expansion) expansion.disabled=!['paparan','banding'].includes(event.target.name);
        if(event.target.name==='banding'&&!(await window.abmRememberComparison(event.target,form.elements.namedItem('kitaran_id').value)))return;
        form.requestSubmit();
    });
    const state=()=>rows.filter(r=>!r.details.hidden).map(r=>r.code);
    const urlFor=open=>{
        const url=new URL(form.action,location.href);
        for(const field of form.querySelectorAll('select[name]')) if(!field.disabled&&field.name&&field.value) url.searchParams.set(field.name,field.value);
        if(open.length)url.searchParams.set('butiran',open.length===rows.length?'semua':open.join(','));
        url.hash='analysis-results';
        return url;
    };
    if(expansion&&expand&&collapse&&rows.length){
        const setOpen=(r,open)=>{
            r.details.hidden=!open;
            r.row.classList.toggle('analysis-row-expanded',open);
            r.toggle.setAttribute('aria-expanded',String(open));
            r.toggle.setAttribute('aria-label',(open?'Tutup':'Lihat')+' butiran OS'+r.code);
        };
        const syncButtons=()=>{
            const count=state().length;
            expand.disabled=count===rows.length;
            collapse.disabled=count===0;
        };
        const sync=()=>{
            const open=state();
            expansion.value=open.join(',');expansion.disabled=true;
            syncButtons();
            // Keep the native GET href valid for modified clicks and no-script reloads.
            for(const r of rows) r.toggle.href=urlFor(open.includes(r.code)?open.filter(c=>c!==r.code):[...open,r.code]).href;
            history.replaceState(history.state,'',urlFor(open));
        };
        form.addEventListener('click',event=>{
            const control=event.target.closest('[data-analysis-expand-all],[data-analysis-collapse-all],a.analysis-expand');
            if(!control||!form.contains(control)||event.defaultPrevented||event.button!==0) return;
            if(control.matches('a')&&(event.ctrlKey||event.metaKey||event.shiftKey||event.altKey))return;
            if(control.disabled) return;
            event.preventDefault();
            const hadFocus=document.activeElement===control;
            if(control===expand||control===collapse){
                const open=control===expand;
                for(const r of rows)if(r.details.hidden===open)setOpen(r,open);
            }else{
                const r=rows.find(r=>r.toggle===control);
                if(!r)return;
                setOpen(r,r.details.hidden);
            }
            sync();
            if(hadFocus&&control.disabled)(control===expand?collapse:expand).focus({preventScroll:true});
        });
        // The shared form guard resets submit buttons on pageshow (including back/forward).
        // Restore the specific no-op states from the current rendered detail groups.
        syncButtons();
        window.addEventListener('pageshow',syncButtons);
        // Do not rewrite location until the user actually toggles a row.
    }
    if(manual) manual.hidden=true;
})();

// AD-010: progressive enhancement of the three approved export scopes.
// Authorisation, reason requirement and workbook semantics stay on the server.
(() => {
    const context=document.querySelector('[data-export-context]');
    if(context){
        context.querySelector('[data-export-context-submit]').hidden=true;
        context.addEventListener('change',event=>{
            if(event.target instanceof HTMLSelectElement)context.requestSubmit();
        });
    }
    const form=document.querySelector('[data-export-form]');
    if(!form)return;
    const selections=[...form.querySelectorAll('[data-export-selection]')];
    const scope=form.querySelector('.export-scope-options');
    const reason=form.querySelector('[data-export-reason]');
    const reasonInput=reason?.querySelector('textarea');
    const reasonError=reason?.querySelector('.field-error');
    const button=form.querySelector('button[type="submit"]');
    const status=form.querySelector('[data-export-status]');
    const error=form.querySelector('[data-export-error]');
    const chosenScope=()=>form.querySelector('input[name="skop"]:checked')?.value;
    let busy=false,serverReason=reason?.hasAttribute('data-server-error')??false;
    const clearReasonError=()=>{
        if(!reasonInput)return;
        reasonError.hidden=true;reasonError.textContent='';
        reasonInput.removeAttribute('aria-invalid');
    };
    const toggleReason=()=>{
        if(!reasonInput)return;
        const selected=chosenScope();
        const required=selected!=='program'&&(serverReason||(selected==='keseluruhan'
            ? !!form.querySelector('[data-export-reason-required]')
            : !!form.querySelector('[data-export-selection="'+selected+'"] input[data-export-reason-required]:checked')));
        reason.hidden=!required;
        reasonInput.disabled=!required||busy;
        reasonInput.required=required;
        reason.querySelector('[data-export-required]').hidden=!required;
        reason.querySelector('[data-export-reason-condition]').textContent=' (Draf Gaji & Emolumen)';
        if(!required){reasonInput.setCustomValidity('');clearReasonError();}
    };
    const update=()=>{
        const selected=chosenScope();
        for(const fieldset of selections){
            const visible=fieldset.dataset.exportSelection===(selected==='program'?'bidaan':selected);
            fieldset.hidden=!visible;fieldset.disabled=!visible||busy;
            if(!visible)fieldset.querySelector('details').open=false;
        }
        scope.disabled=busy;
        context?.querySelectorAll('select').forEach(el=>el.disabled=busy);
        toggleReason();
    };
    const showChoiceError=(fieldset,message)=>{
        const fieldError=fieldset.querySelector('[data-export-selection-error]');
        const summary=fieldset.querySelector('summary');
        fieldError.textContent=message;fieldError.hidden=!message;
        if(message)summary.setAttribute('aria-invalid','true');else summary.removeAttribute('aria-invalid');
        if(message){fieldset.querySelector('details').open=true;summary.focus();}
    };
    for(const fieldset of selections){
        const picker=fieldset.querySelector('[data-export-picker]');
        const search=picker.querySelector('[data-export-search]');
        const clear=picker.querySelector('[data-export-clear]');
        const count=picker.querySelector('[data-export-count]');
        const empty=picker.querySelector('[data-export-no-results]');
        const choices=[...picker.querySelectorAll('.export-choice-list label')];
        const updateCount=()=>{
            const total=choices.filter(label=>label.querySelector('input').checked).length;
            count.textContent=total+' dipilih';
            clear.disabled=total===0;
        };
        const filter=()=>{
            const query=search.value.trim().toLocaleLowerCase('ms');
            let matches=0;
            for(const label of choices){
                label.hidden=!label.textContent.toLocaleLowerCase('ms').includes(query);
                if(!label.hidden)matches++;
            }
            empty.hidden=matches>0;
        };
        count.hidden=false;
        picker.querySelector('[data-export-enhancement]').hidden=false;
        search.addEventListener('input',filter);
        // Enter in a search must never submit a financial export.
        search.addEventListener('keydown',event=>{if(event.key==='Enter')event.preventDefault();});
        clear.addEventListener('click',()=>{
            for(const label of choices)label.querySelector('input').checked=false;
            search.value='';filter();updateCount();showChoiceError(fieldset,'');
            serverReason=false;toggleReason();search.focus();
        });
        picker.addEventListener('change',event=>{
            if(event.target.type==='checkbox'){
                updateCount();showChoiceError(fieldset,'');serverReason=false;toggleReason();
            }
        });
        picker.addEventListener('keydown',event=>{
            if(event.key==='Escape'&&picker.open){
                event.preventDefault();picker.open=false;picker.querySelector('summary').focus();
            }
        });
        picker.addEventListener('toggle',()=>{
            if(picker.open&&!fieldset.disabled)search.focus({preventScroll:true});
            if(!picker.open){search.value='';filter();}
        });
        // Close on completed click, not pointerdown: closing the inline disclosure
        // earlier moves controls before the pointer can activate them.
        document.addEventListener('click',event=>{
            if(picker.open&&!picker.contains(event.target))picker.open=false;
        });
        updateCount();filter();
    }
    form.addEventListener('change',event=>{
        if(event.target.name==='skop'){
            serverReason=false;error.hidden=true;status.textContent='';
            for(const fieldset of selections)showChoiceError(fieldset,'');
            update();
        }
    });
    reasonInput?.addEventListener('input',()=>{
        reasonInput.setCustomValidity('');clearReasonError();
    });
    reasonInput?.addEventListener('invalid',()=>{
        if(reasonInput.required&&!reasonInput.value.trim()){
            reasonInput.setCustomValidity('Nyatakan alasan akses Superadmin bagi ekstrak draf Gaji & Emolumen.');
            reasonInput.setAttribute('aria-invalid','true');
            reasonError.textContent=reasonInput.validationMessage;reasonError.hidden=false;
        }
    });
    const reportError=(message,focus=true)=>{
        error.textContent=message;error.hidden=false;status.textContent='';
        if(focus)error.focus();
    };
    const setBusy=value=>{
        busy=value;button.disabled=value;
        if(value)button.setAttribute('aria-busy','true');else button.removeAttribute('aria-busy');
        update();
    };
    update();
    // The original native form remains usable if download APIs are unavailable.
    if(!window.fetch||!window.AbortController||!window.URL?.createObjectURL)return;
    form.addEventListener('submit',async event=>{
        if(event.defaultPrevented)return;
        event.preventDefault();
        if(busy)return;
        error.hidden=true;status.textContent='';
        for(const fieldset of selections)showChoiceError(fieldset,'');
        clearReasonError();
        const selected=chosenScope();
        const selection=selected==='program'?'bidaan':selected;
        const fieldset=selections.find(field=>field.dataset.exportSelection===selection);
        if(fieldset&&!fieldset.querySelector('input:checked')){
            showChoiceError(fieldset,selected==='os'?'Pilih sekurang-kurangnya satu OS.':'Pilih sekurang-kurangnya satu Bidaan.');
            return;
        }
        if(reasonInput?.required&&!reasonInput.value.trim()){
            reasonInput.setAttribute('aria-invalid','true');
            reasonError.textContent='Nyatakan alasan akses Superadmin bagi ekstrak draf Gaji & Emolumen.';
            reasonError.hidden=false;reasonInput.focus();return;
        }
        const data=new FormData(form);
        setBusy(true);status.textContent='Menjana fail Excel…';
        const controller=new AbortController();
        // A bounded wait; do not automatically retry an expensive audited operation.
        const timer=setTimeout(()=>controller.abort(),180000);
        let focusTarget=null;
        try{
            const response=await fetch(form.action,{
                method:'POST',body:data,credentials:'same-origin',cache:'no-store',
                redirect:'manual',headers:{Accept:'application/json'},signal:controller.signal
            });
            if(response.status===422){
                const result=await response.json().catch(()=>({}));
                const errors=result.errors??{};
                if(errors.alasan&&reasonInput){
                    serverReason=true;reasonInput.setAttribute('aria-invalid','true');
                    reasonError.textContent=errors.alasan[0];reasonError.hidden=false;
                    focusTarget=()=>reasonInput.focus();
                }else if(fieldset&&errors[selection+'_ids']){
                    focusTarget=()=>showChoiceError(fieldset,errors[selection+'_ids'][0]);
                }else{
                    reportError(errors.skop?.[0]??'Pilihan tidak sah. Semak skop ekstrak dan cuba lagi.',false);
                    focusTarget=()=>error.focus();
                }
                status.textContent='';return;
            }
            if(response.type==='opaqueredirect'||[401,419].includes(response.status)){
                reportError('Sesi mungkin telah tamat. Muat semula halaman dan log masuk semula jika diperlukan.',false);
                focusTarget=()=>error.focus();return;
            }
            if(!response.ok){
                reportError(response.status===403?'Akses ekstrak tidak dibenarkan. Semak kebenaran atau muat semula halaman.':
                    response.status===429?'Terlalu banyak permintaan. Tunggu sebentar sebelum mencuba lagi.':
                    'Fail Excel tidak dapat dijana. Cuba lagi atau hubungi pentadbir.',false);
                focusTarget=()=>error.focus();return;
            }
            const disposition=response.headers.get('Content-Disposition')??'';
            const filename=disposition.match(/filename="?([A-Za-z0-9_.-]+\.xlsx)"?/i)?.[1];
            if(!/^attachment\b/i.test(disposition)||!filename)throw new Error('Unexpected attachment');
            const blob=await response.blob();
            const url=URL.createObjectURL(blob);
            const link=document.createElement('a');link.href=url;link.download=filename;
            document.body.append(link);link.click();link.remove();
            setTimeout(()=>URL.revokeObjectURL(url),30000);
            status.textContent='Fail Excel sedia dimuat turun.';
            focusTarget=()=>button.focus({preventScroll:true});
        }catch(e){
            reportError(e.name==='AbortError'?'Penjanaan mengambil masa terlalu lama. Semak muat turun sebelum mencuba lagi.':
                'Muat turun gagal. Semak sambungan dan cuba lagi.',false);
            focusTarget=()=>error.focus();
        }finally{
            clearTimeout(timer);setBusy(false);focusTarget?.();
        }
    });
})();

// ABM-PDF-01: cascading filters use a fresh scoped GET; selection changes alone
// save the account preference. The POST always re-authorises and rereads data.
(() => {
    const context=document.querySelector('[data-report-context]');
    if(context) {
        const submit=context.querySelector('[data-report-context-submit]');
        if(submit)submit.hidden=true;
        const resets={jenis:['fasa_id','aktiviti_kewangan_id','ptj_id','os','banding','bidaan_id'],kitaran_id:['fasa_id','aktiviti_kewangan_id','ptj_id','os','banding','bidaan_id'],fasa_id:['aktiviti_kewangan_id','ptj_id','os'],aktiviti_kewangan_id:['ptj_id','os'],ptj_id:['os'],paparan:['bidaan_id']};
        context.addEventListener('change',async event=>{
            const field=event.target;
            if(!(field instanceof HTMLSelectElement)&&!(field instanceof HTMLInputElement&&field.type==='radio'))return;
            document.querySelector('[data-pdf-submit]')?.setAttribute('disabled','');
            for(const name of resets[field.name]??[]) { const item=context.elements.namedItem(name);if(item instanceof HTMLSelectElement){item.value='';item.disabled=true;} }
            if(field.name==='banding'&&!(await window.abmRememberComparison(field,context.elements.namedItem('kitaran_id').value))){document.querySelector('[data-pdf-submit]')?.removeAttribute('disabled');return;}
            context.requestSubmit();
        });
    }
    const form=document.querySelector('[data-pdf-form]');
    if(!form)return;
    const button=form.querySelector('[data-pdf-submit]'),status=form.querySelector('[data-pdf-status]'),error=form.querySelector('[data-pdf-error]');
    if(!button)return;
    const picker=form.querySelector('[data-report-picker]');
    const checks=[...form.querySelectorAll('input[name="os_ids[]"]')];
    const reason=form.querySelector('[data-report-reason]');
    const refresh=()=>{
        const selected=checks.filter(c=>c.checked);
        const count=form.querySelector('[data-report-count]');
        if(count)count.textContent=selected.length+' dipilih';
        const all=form.querySelector('[data-report-all]');if(all){all.checked=selected.length===checks.length;all.indeterminate=selected.length>0&&selected.length<checks.length;}
        if(reason){const needed=selected.some(c=>c.hasAttribute('data-report-payroll'));reason.hidden=!needed;reason.querySelector('textarea').required=needed;}
    };
    if(picker) {
        picker.addEventListener('change',event=>{if(event.target.matches('[data-report-all]'))for(const check of checks)check.checked=event.target.checked;refresh();});
        picker.querySelector('[data-report-search]')?.addEventListener('input',event=>{
            const q=event.target.value.toLocaleLowerCase('ms');
            for(const check of checks)check.closest('label').hidden=!check.closest('label').textContent.toLocaleLowerCase('ms').includes(q);
        });
        picker.querySelector('[data-report-clear]')?.addEventListener('click',()=>{for(const check of checks)check.checked=false;refresh();});
        refresh();
    }
    let busy=false;
    form.addEventListener('submit',async event=>{
        event.preventDefault();
        if(busy)return;
        if(checks.length&&!checks.some(c=>c.checked)){error.textContent='Pilih sekurang-kurangnya satu OS.';error.hidden=false;picker.open=true;return;}
        if(!form.reportValidity())return;
        busy=true;button.disabled=true;error.hidden=true;status.textContent='Menjana PDF…';
        try {
            const response=await fetch(form.action,{method:'POST',credentials:'same-origin',body:new FormData(form),headers:{'Accept':'application/json, application/pdf','X-Requested-With':'XMLHttpRequest'}});
            if(!response.ok||!(response.headers.get('content-type')??'').startsWith('application/pdf')) {
                let message='PDF tidak dapat dijana. Cuba lagi.';
                try {const body=await response.json();message=Object.values(body.errors??{}).flat()[0]??body.message??message;}catch(_){}
                throw new Error(message);
            }
            const blob=await response.blob(),url=URL.createObjectURL(blob),anchor=document.createElement('a');
            const filename=(response.headers.get('content-disposition')??'').match(/filename="?(ABM-[a-z0-9-]+\.pdf)"?/i)?.[1]??'ABM-Laporan.pdf';
            anchor.href=url;anchor.download=filename;document.body.append(anchor);anchor.click();anchor.remove();window.setTimeout(()=>URL.revokeObjectURL(url),30000);
            status.textContent='PDF telah dijana.';
        } catch(exception) {error.textContent=exception.message||'PDF tidak dapat dijana. Cuba lagi.';error.hidden=false;status.textContent='';}
        finally{busy=false;button.disabled=false;}
    });
})();
