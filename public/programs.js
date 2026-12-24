(() => {
    const form = document.querySelector('[data-program-form]');
    if (!form) return;
    const status = form.querySelector('[data-program-save-status]');
    const dirty = () => {
        if (status) status.textContent = 'Perubahan belum disimpan.';
        form.dispatchEvent(new Event('input', { bubbles: true }));
    };
    const teras = form.querySelector('#program-teras');
    const strategy = form.querySelector('#program-strategy');
    const initiative = form.querySelector('#program-initiative');
    function filter(select, parent, reset = false) {
        if (reset) select.value = '';
        for (const option of select.options) {
            const invalid = !!option.value && option.dataset.parent !== parent.value;
            option.hidden = invalid;
            option.disabled = invalid;
        }
        if (select.selectedOptions[0]?.disabled) select.value = '';
        select.disabled = !parent.value;
    }
    teras.addEventListener('change', () => { filter(strategy, teras, true); filter(initiative, strategy, true); });
    strategy.addEventListener('change', () => filter(initiative, strategy, true));
    filter(strategy, teras); filter(initiative, strategy);
    const showObjectiveDescriptions = () => {
        form.querySelectorAll('[data-objective-description]').forEach(description => {
            const select = document.getElementById(description.dataset.objectiveDescription);
            description.textContent = select.value ? select.selectedOptions[0].textContent : '';
        });
    };
    form.addEventListener('change', showObjectiveDescriptions);
    showObjectiveDescriptions();
    function syncOsDetails() {
        form.querySelectorAll('[data-os-component]').forEach(input => {
            const row = form.querySelector('[data-os-details="'+input.dataset.osComponent+'"]');
            row.hidden = !input.checked;
            row.querySelector('fieldset').disabled = !input.checked;
        });
        const output = form.querySelector('[data-derived-mode]');
        if (output) output.textContent = form.querySelector('[data-os-component="pakej"]')?.checked ? 'Pakej' : 'Bukan Pakej';
    }
    form.querySelectorAll('[data-os-component]').forEach(input => input.addEventListener('change', () => {
        const row = form.querySelector('[data-os-details="'+input.dataset.osComponent+'"]');
        if (!input.checked) row.querySelectorAll('input:checked').forEach(child => child.checked = false);
        syncOsDetails();
    }));
    syncOsDetails();
    const jenis = form.querySelector('#program-jenis');
    function syncTravel() {
        form.querySelectorAll('[data-travel-kind]').forEach(input => {
            input.checked = !!jenis?.value && input.dataset.travelKind === jenis.value;
            input.disabled = true;
            const row = input.closest('tr');
            row.classList.toggle('travel-unavailable', !input.checked);
            const action = row.lastElementChild?.querySelector('a');
            if (action) action.hidden = !input.checked;
        });
    }
    jenis?.addEventListener('change', syncTravel);
    syncTravel();

    // Travel is selected by programme type, even though its checkbox is disabled.
    const exception = form.querySelector('[data-os-override]');
    if (exception) {
        const reason = exception.querySelector('[name="reason"]');
        function syncException() {
            const needed = !!form.querySelector('[data-restricted-os]:checked');
            exception.hidden = !needed;
            reason.disabled = !needed;
            reason.required = needed;
            if (!needed) {
                reason.value = '';
                exception.querySelector('details').open = false;
            }
        }
        form.addEventListener('change', syncException);
        syncException();
    }
    const place = form.querySelector('#program-place');
    const placeInput = form.querySelector('#program-place-search');
    place?.addEventListener('change', dirty);
    let nextRow = 1000000;
    function classify(row) {
        const category = row.querySelector('[data-person-category]').value;
        const classification = row.querySelector('[data-person-class]');
        const note = row.querySelector('[data-person-note]');
        const other = category === 'Lain-lain';
        classification.disabled = other;
        classification.required = !other;
        classification.closest('label').hidden = other;
        note.disabled = !other; note.required = other;
        row.querySelector('[data-note-label]').hidden = !other;
        const gradeCategory = category.split(' — ').pop();
        const min = ['Pegawai', 'Guru'].includes(gradeCategory) ? 9 : 1;
        const max = gradeCategory === 'AKP' ? 8 : category.startsWith('Murid') ? 6 : null;
        classification.min = String(min);
        if (max) classification.max = String(max); else classification.removeAttribute('max');
        row.querySelector('[data-class-label]').textContent = category === 'Murid Rendah' ? 'Tahun' : category === 'Murid Menengah' ? 'Tingkatan' : 'Gred';
        row.querySelector('[data-class-help]').textContent = max ? `${min}–${max}` : `${min} dan ke atas`;
    }
    function refresh(group) {
        const rows = [...group.querySelectorAll('[data-person-row]')];
        let total = 0n, valid = true;
        rows.forEach((row, index) => {
            classify(row);
            for (const input of row.querySelectorAll('[name]')) {
                input.name = input.name.replace(/\[\d+\]/, `[${index}]`);
            }
            const value = row.querySelector('[data-person-count]').value;
            if (/^[1-9]\d*$/.test(value)) total += BigInt(value); else valid = false;
        });
        group.querySelector('[data-person-total]').textContent = valid ? total.toString() : 'Semak bilangan';
        group.querySelector('[data-no-person]').hidden = rows.length > 0;
        if (group.dataset.personGroup === 'jemputan') {
            for (const hint of form.querySelectorAll('[data-service-headcount]')) {
                let count = 0n;
                for (const row of rows) {
                    const value = row.querySelector('[data-person-count]').value;
                    if (row.querySelector('[data-person-category]').value === hint.dataset.serviceHeadcount && /^[1-9]\d*$/.test(value)) {
                        count += BigInt(value);
                    }
                }
                hint.hidden = count === 0n;
                hint.textContent = ` (${count} orang di Seksyen D)`;
            }
        }
    }
    form.querySelectorAll('[data-person-group]').forEach(group => {
        refresh(group);
        group.addEventListener('click', event => {
            if (event.target.closest('[data-add-person]')) {
                group.querySelector('[data-person-rows]').insertAdjacentHTML('beforeend', group.querySelector('template').innerHTML.replaceAll('NEWROW', String(nextRow++)));
                refresh(group); dirty();
                group.querySelector('[data-person-row]:last-child select').focus();
            }
            const remove = event.target.closest('[data-remove-person]');
            if (remove) {
                remove.closest('[data-person-row]').remove(); refresh(group); dirty();
                group.querySelector('[data-add-person]')?.focus();
            }
        });
        group.addEventListener('input', () => refresh(group));
        group.addEventListener('change', event => {
            if (event.target.matches('[data-person-category]')) {
                const row = event.target.closest('[data-person-row]');
                row.querySelector('[data-person-class]').value = '';
                row.querySelector('[data-person-note]').value = '';
            }
            refresh(group);
        });
    });
    // Keep native required/min/max/step validation, but localise its browser-supplied
    // message for this form. Never relax a constraint or supersede another component's custom error.
    const nativeMessages = new Map();
    const labels = {
        'program-place': 'Tempat Bertugas',
        'program-place-search': 'Tempat Bertugas',
        'program-teras': 'Teras Strategik',
        'program-strategy': 'Strategi',
        'program-initiative': 'Prakarsa',
        'program-name': 'Nama Program/ Aktiviti',
        'program-tarikh_mula': 'Tarikh Mula',
        'program-tarikh_tamat': 'Tarikh Tamat',
    };
    const fieldLabel = control => {
        if (control.matches('[data-person-category]')) return 'Kategori';
        if (control.matches('[data-person-class]')) return control.closest('label')?.querySelector('[data-class-label]')?.textContent || 'Klasifikasi';
        if (control.matches('[data-person-note]')) return 'Catatan';
        if (control.matches('[data-person-count]')) return 'Bilangan';
        if (control.name === 'reason') return 'Alasan pintasan Superadmin';
        return labels[control.id] || 'medan ini';
    };
    function clearNativeMessages() {
        for (const [control, message] of nativeMessages) {
            if (control.validity.customError && control.validationMessage === message) control.setCustomValidity('');
        }
        nativeMessages.clear();
    }
    form.addEventListener('invalid', event => {
        const control = event.target;
        if (!(control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement)
            || !control.willValidate || control.validity.customError) return;
        const v = control.validity, label = fieldLabel(control);
        let message;
        if (v.badInput) message = 'Masukkan nilai yang sah bagi '+label+'.';
        else if (v.valueMissing) message = (control instanceof HTMLSelectElement || control.id === 'program-place-search' ? 'Sila pilih ' : 'Sila isi ')+label+'.';
        else if (control.type === 'date' && (v.rangeUnderflow || v.rangeOverflow)) message = label+' mesti dalam tempoh Kitaran ABM.';
        else if (v.rangeUnderflow) message = label+' mesti sekurang-kurangnya '+control.min+'.';
        else if (v.rangeOverflow) message = label+' tidak boleh melebihi '+control.max+'.';
        else if (v.stepMismatch && control.type === 'number') message = 'Masukkan nombor bulat bagi '+label+'.';
        else message = 'Semak nilai bagi '+label+'.';
        control.setCustomValidity(message);
        nativeMessages.set(control,message);
    }, true);
    // A category change alters dependent constraints; clear our messages and let
    // the browser recompute native validity on the next submission/check.
    form.addEventListener('input', clearNativeMessages);
    form.addEventListener('change', clearNativeMessages);
    form.addEventListener('input', () => { if(status) status.textContent = 'Perubahan belum disimpan.'; });
    form.addEventListener('submit', event => { if (status && !event.defaultPrevented) status.textContent = 'Menyimpan draf…'; });
    const errors = document.querySelector('[data-program-errors]');
    if (errors) {
        if (status) dirty();
        const messages = JSON.parse(errors.dataset.messages || '{}');
        let number = 0;
        for (let [key, values] of Object.entries(messages)) {
            key = key.replace(/^rekod\./, '');
            const parts = key.split('.');
            const name = parts.shift() + parts.map(part => `[${part}]`).join('');
            const target = [...form.elements].find(input => input.name === name || input.name.startsWith(name + '['));
            if (!target) continue;
            const message = document.createElement('span');
            message.className = 'program-field-error'; message.id = `program-error-${number++}`;
            message.textContent = values.join(' ');
            const control = target === place && placeInput ? placeInput : target;
            control.setAttribute('aria-invalid', 'true'); control.setAttribute('aria-describedby', [control.getAttribute('aria-describedby'), message.id].filter(Boolean).join(' '));
            if (control === placeInput) placeInput.after(message);
            else control.closest('label')?.append(message);
        }
        errors.focus();
    }
})();
