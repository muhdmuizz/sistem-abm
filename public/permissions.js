(() => {
    const choice = setting => setting.querySelector('.permission-choice').value;
    const ceiling = setting => setting.dataset.inheritanceCeiling === 'yes' && setting.dataset.inherited !== 'yes';
    const effective = setting => !ceiling(setting)
        && (choice(setting) === 'allow' || (choice(setting) === 'inherit' && setting.dataset.inherited === 'yes'));

    const update = (group, dirty = false) => {
        if (dirty) group.dataset.permissionDirty = 'yes';
        const parent = group.querySelector('[data-parent-setting="yes"]');
        const enabled = effective(parent);
        const rows = [...group.querySelectorAll('[data-parent-setting="no"]')];
        const show = (setting, parentBlocked) => {
            const state = setting.querySelector('[data-permission-effective]');
            const allowed = !parentBlocked && effective(setting);
            state.dataset.permissionActive = allowed ? 'yes' : 'no';
            state.textContent = parentBlocked ? 'Tidak tersedia: Aktiviti disekat'
                : ceiling(setting) ? 'Tidak tersedia: Tetapan PTJ tidak membenarkan'
                : allowed ? 'Akses dibenarkan'
                : choice(setting) === 'unset' || (choice(setting) === 'inherit' && setting.dataset.inherited === 'unset')
                    ? 'Belum ditetapkan: tiada akses' : 'Akses disekat';
            return allowed;
        };
        show(parent, false);
        const selected = rows.filter(setting => show(setting, !enabled)).length;
        const unsaved = group.dataset.permissionDirty === 'yes';
        group.querySelector('.permission-preview').textContent = selected + ' OS dibenarkan daripada ' + rows.length
            + (unsaved ? ' · Belum disimpan' : '');
        const summary = group.querySelector('[data-permission-summary]');
        summary.textContent = (unsaved ? 'Draf: ' : '') + (enabled ? 'Aktiviti dibenarkan' : 'Aktiviti disekat')
            + ' · ' + selected + ' / ' + rows.length + ' OS';
        group.querySelector('[data-permission-draft]').hidden = !unsaved;
    };

    document.querySelectorAll('[data-permission-activity]').forEach(group => {
        update(group);
        const form = group.querySelector('form');
        // Recovered server-side input is unsaved, including on a conflict response.
        if (group.dataset.permissionDirty === 'yes') form.dispatchEvent(new Event('input', {bubbles:true}));
        group.addEventListener('change', event => {
            if (event.target.matches('.permission-choice') || event.target === form) update(group, true);
        });
        group.addEventListener('input', event => {
            if (event.target.matches('textarea[name="reason"]')) update(group, true);
        });
        if(group.dataset.permissionConflict === 'yes') {
            // A stale payload may be inspected, but cannot be submitted again.
            form.addEventListener('submit', event => {event.preventDefault();event.stopImmediatePropagation();}, true);
        }
        group.querySelector('[data-permission-review]')?.addEventListener('click', event => {
            const reason = form.querySelector('textarea[name="reason"]');
            if (!reason) return;
            event.preventDefault();
            reason.focus();
        });
        const bulk = group.querySelector('[data-permission-bulk]');
        if (bulk) {
            bulk.hidden = false;
            bulk.addEventListener('click', event => {
                const button = event.target.closest('[data-permission-choice-all]');
                if (!button) return;
                const selected = button.dataset.permissionChoiceAll;
                let changed = false;
                group.querySelectorAll('[data-parent-setting="no"]').forEach(setting => {
                    const select = setting.querySelector('.permission-choice');
                    if ((selected === 'allow' && ceiling(setting)) || ![...select.options].some(option => option.value === selected)) return;
                    if (select.value !== selected) { select.value = selected; changed = true; }
                });
                if (changed) form.dispatchEvent(new Event('change', {bubbles: true}));
            });
        }
    });

    // Highlight real text only: never parse a query as HTML or invent matches in hidden fields.
    const highlight = (root, query) => {
        const needle = query.trim().toLocaleLowerCase('ms');
        root.querySelectorAll('[data-permission-match]').forEach(el => {
            const value = el.textContent;
            const folded = value.toLocaleLowerCase('ms');
            if (!needle || !folded.includes(needle) || folded.length !== value.length) {
                el.textContent = value;
                return;
            }
            const parts = document.createDocumentFragment();
            let offset = 0;
            for (let at = folded.indexOf(needle); at !== -1; at = folded.indexOf(needle, offset)) {
                parts.append(document.createTextNode(value.slice(offset, at)));
                const mark = document.createElement('mark');
                mark.textContent = value.slice(at, at + needle.length);
                parts.append(mark);
                offset = at + needle.length;
            }
            parts.append(document.createTextNode(value.slice(offset)));
            el.replaceChildren(parts);
        });
    };
    const searchForm = document.querySelector('[data-permission-search]');
    if (searchForm) {
        const query = searchForm.querySelector('#permission-search');
        const clear = searchForm.querySelector('[data-review-clear]');
        const manual = searchForm.querySelector('[data-permission-search-submit]');
        const progress = document.querySelector('[data-permission-search-progress]');
        const feedback = document.querySelector('[data-permission-search-error]');
        const status = document.querySelector('[data-permission-search-status]');
        let results = document.querySelector('#permission-results');
        let timer, pending, version = 0;
        let composing = false;
        const updateClear = () => { clear.hidden = !query.value; };
        const stopPending = () => {
            clearTimeout(timer);
            pending?.abort();
            ++version;
            results.removeAttribute('aria-busy');
            progress.hidden = true;
        };
        const perform = async (url = null) => {
            stopPending();
            const requestVersion = version;
            if (!searchForm.checkValidity()) return;
            const request = pending = new AbortController();
            if (!url) {
                url = new URL(searchForm.action);
                const text = query.value.trim();
                if(text) url.searchParams.set('q', text);
            }
            if(url.origin !== location.origin) return;
            results.setAttribute('aria-busy','true');
            progress.hidden = false;
            feedback.hidden = true;
            status.textContent = '';
            try {
                const response = await fetch(url,{signal:request.signal,credentials:'same-origin'});
                if(!response.ok || response.redirected) throw Error('Search unavailable');
                const html = await response.text();
                if(request.signal.aborted || version !== requestVersion) return;
                const replacement = new DOMParser().parseFromString(html,'text/html').getElementById('permission-results');
                if(!replacement) throw Error('Results missing');
                results.replaceWith(replacement);
                results = replacement;
                highlight(results, query.value);
                status.textContent = results.querySelector('[data-live-filter-count]')?.textContent.trim() || 'Senarai dikemas kini.';
                // Pagination remains ordinary links; search resets to page one.
                history.replaceState(history.state,'',url);
            } catch {
                if(!request.signal.aborted && version === requestVersion) {
                    feedback.hidden = false;
                    status.textContent = 'Carian gagal. Cuba semula.';
                }
            } finally {
                if(version === requestVersion) {
                    results.removeAttribute('aria-busy');
                    progress.hidden = true;
                }
            }
        };
        const schedule = event => {
            if(event?.isComposing || composing) return;
            updateClear();
            stopPending();
            feedback.hidden = true;
            timer = setTimeout(perform,180);
        };
        query.addEventListener('input',schedule);
        query.addEventListener('compositionstart',()=>{composing=true;stopPending();});
        query.addEventListener('compositionend',()=>{composing=false;schedule();});
        clear.addEventListener('click',()=>{query.value='';updateClear();query.focus();perform();});
        feedback.querySelector('[data-permission-search-retry]').addEventListener('click',()=>{query.focus();perform();});
        searchForm.addEventListener('submit',event=>{
            event.preventDefault();
            event.stopImmediatePropagation();
            perform();
        },true);
        // Existing GET button and native search are retained when script is unavailable.
        manual.hidden = true;
        updateClear();
        highlight(results,query.value);
        window.addEventListener('pagehide',stopPending);
    }

    const search = document.querySelector('#permission-place-search');
    if (search) {
        const rows = [...document.querySelectorAll('[data-permission-place]')];
        const empty = document.querySelector('[data-permission-place-empty]');
        const count = document.querySelector('[data-permission-place-count]');
        const clear = search.parentElement.querySelector('[data-review-clear]');
        const filter = () => {
            const value = search.value.trim().toLocaleLowerCase('ms');
            let visible = 0;
            rows.forEach(row => {
                row.hidden = !row.querySelector('[data-permission-match]').textContent.toLocaleLowerCase('ms').includes(value);
                if (!row.hidden) { visible++; highlight(row,search.value); }
            });
            empty.hidden = visible > 0;
            count.textContent = visible + ' tempat bertugas ditemui';
            clear.hidden = !search.value;
        };
        search.addEventListener('input', event => {if(!event.isComposing)filter();});
        search.addEventListener('compositionend',filter);
        clear.addEventListener('click',()=>{search.value='';filter();search.focus();});
        filter();
    }
})();
