document.querySelectorAll('[data-travel-delete]').forEach(button => {
    const reason = document.getElementById(button.getAttribute('aria-controls'));
    const disclosure = reason.querySelector('details');
    const syncExpanded = () => button.setAttribute('aria-expanded', String(disclosure.open));
    disclosure.querySelector('summary').hidden = true;
    disclosure.addEventListener('toggle', syncExpanded);
    button.addEventListener('click', () => {
        disclosure.open = !disclosure.open;
        syncExpanded();
        if (disclosure.open) reason.querySelector('textarea').focus();
    });
    syncExpanded();
    button.hidden = false;
});

document.querySelectorAll('[data-travel-claim]').forEach(form => {
    const choices = JSON.parse(form.dataset.choices);
    const groups = JSON.parse(form.dataset.groups);
    const rates = JSON.parse(form.dataset.rates);
    const field = key => form.elements.namedItem(`claim[${key}]`);
    const available = JSON.parse(form.dataset.available);
    const claims = field('claim');
    const locations = field('lokasi');
    const displayRate = form.querySelector('[data-travel-rate]');
    const preview = form.querySelector('[data-travel-preview]');
    const singlePreview = form.querySelector('[data-travel-single-preview]');
    const bulkPanel = form.querySelector('[data-travel-bulk-preview]');
    const bulkRows = form.querySelector('[data-travel-bulk-rows]');
    const bulkStatus = form.querySelector('[data-travel-bulk-status]');
    const submit = form.querySelector('button[type="submit"]');
    let restoredRates = JSON.parse(form.dataset.groupRates);
    let bulkSelection = '';
    let bulkEntries = [];

    const eligible = field('eligible');
    const eligibleError = form.querySelector('[data-eligible-error]');

    function amount(rate, factors) {
        if (rate == null || form.dataset.days === '' || factors.some(value => !/^\d+(?:\.\d+)?$/.test(value))) return '—';
        return AbmMoney.format(factors.reduce(AbmMoney.multiply, rate));
    }

    function bulkPreview(claim, factors) {
        bulkPanel.hidden = !claim;
        const location = locations.value;
        const selection = claim ? JSON.stringify([claim, location]) : '';
        if (bulkSelection !== selection) {
            bulkSelection = selection;
            bulkRows.replaceChildren();
            bulkEntries = claim ? Object.entries(groups)
                .filter(([key]) => available[key]?.includes(claim))
                .map(([key, group]) => {
                    const reference = rates[group.grade]?.[claim]?.[location];
                    const row = bulkRows.insertRow();
                    const label = `${group.label} · Gred ${group.grade}`;
                    const labels = ['Kumpulan', 'Bilangan Peserta Layak', 'Kadar (RM)', 'Anggaran (RM)'];
                    const [labelCell, countCell, rateCell, amountCell] = labels.map(label => {
                        const cell = row.insertCell();
                        cell.dataset.label = label;
                        return cell;
                    });
                    labelCell.textContent = label;
                    countCell.textContent = group.count;
                    let input;
                    if (reference?.manual) {
                        input = document.createElement('input');
                        input.name = `claim[group_rates][${key}]`;
                        input.inputMode = 'decimal';
                        input.maxLength = 128;
                        input.value = restoredRates[key] ?? '';
                        input.setAttribute('aria-label', `Kadar (RM) · ${label}`);
                        rateCell.append(input);
                    } else {
                        rateCell.textContent = reference ? AbmMoney.format(reference.value) : '—';
                    }
                    return {group, reference, input, amountCell};
                }) : [];
            restoredRates = {};
        }
        if (!claim) return;

        const missingReference = bulkEntries.some(({reference}) => !reference);
        bulkStatus.textContent = !location
            ? 'Pilih lokasi untuk menyemak kadar setiap kumpulan.'
            : missingReference
                ? 'Tiada kadar rujukan bagi sekurang-kurangnya satu kumpulan. Semak lokasi atau pilih kumpulan secara berasingan.'
                : 'Bilangan mengikut Seksyen D. Tuntutan yang sudah disimpan tidak disenaraikan.';
        submit.disabled = !location || missingReference || !bulkEntries.length;
        for (const {group, reference, input, amountCell} of bulkEntries) {
            const rate = input ? AbmMoney.normalise(input.value) : reference?.value;
            amountCell.textContent = amount(rate, [String(group.count), ...factors]);
        }
    }

    function filterClaims() {
        const allowed = available[field('group').value] ?? [];
        const previous = claims.value;
        claims.disabled = !allowed.length;
        claims.replaceChildren(new Option(claims.disabled ? 'Pilih kumpulan dahulu' : 'Pilih tuntutan', ''));
        const categories = new Map();
        for (const key of allowed) {
            const category = choices[key].category;
            if (!categories.has(category)) {
                const group = document.createElement('optgroup');
                group.label = category;
                categories.set(category, group);
                claims.append(group);
            }
            categories.get(category).append(new Option(choices[key].label, key));
        }
        claims.value = allowed.includes(previous) ? previous : '';
        if (!claims.value) {
            for (const key of ['lokasi', 'quantity', 'jarak', 'kadar']) field(key).value = '';
        }
    }

    function update(resetCount = false) {
        const claim = claims.value;
        const bulk = field('group').value === form.dataset.allGroups;
        locations.disabled = !claim;
        locations.required = bulk;
        submit.disabled = !claim;
        const choice = choices[claim];
        const group = groups[field('group').value];
        for (const option of locations.options) {
            option.disabled = option.value !== '' && !choice?.locations.includes(option.value);
            if (option.value !== '') option.textContent = choice?.locationLabels?.[option.value] ?? option.value;
        }
        if (locations.selectedOptions[0]?.disabled) locations.value = '';

        const reference = rates[group?.grade]?.[claim]?.[locations.value];
        const kind = choice?.kind;
        const byDay = kind === 'meal' || kind === 'hotel';
        const fields = {
            eligible: Boolean(kind && group),
            quantity: byDay,
            jarak: kind === 'vehicle',
            kadar: reference?.manual === true,
        };
        for (const [key, active] of Object.entries(fields)) {
            field(key).disabled = !active;
            field(key).closest('[data-travel-field]').hidden = !active;
        }
        const mileage = kind === 'vehicle';
        eligible.readOnly = mileage;
        // A disabled field is excluded from submission. The server derives mileage independently.
        eligible.disabled = mileage || !kind || !group;
        if (group) eligible.max = group.count;
        else eligible.removeAttribute('max');
        if (mileage || resetCount || !group) eligible.value = group?.count ?? '';
        form.querySelector('[data-eligible-help]').textContent = mileage
            ? 'Bilangan mengikut kumpulan dalam Seksyen D.'
            : 'Bilangan mengikut Seksyen D. Kurangkan jika hanya sebahagian layak.';

        form.querySelector('[data-quantity-label]').textContent = kind === 'hotel' ? 'Bilangan Malam' : 'Bilangan Hari';
        const days = form.dataset.days;
        form.querySelector('[data-quantity-help]').textContent = byDay && days !== ''
            ? `Jika dikosongkan, kuantiti mengikut tarikh program (${Number(days) - (kind === 'hotel' ? 1 : 0)}).` : '';
        displayRate.textContent = reference
            ? (reference.manual ? 'Masukkan kadar tambang seorang.' : `Kadar rujukan RM ${AbmMoney.format(reference.value)}.`)
            : (choice && group && locations.value ? 'Tiada kadar rujukan bagi padanan ini.' : '');

        const defaultQuantity = days === '' ? '' : String(Number(days) - (kind === 'hotel' ? 1 : 0));
        const factors = mileage ? [field('jarak').value] : byDay ? [field('quantity').value || defaultQuantity] : [];
        singlePreview.hidden = bulk;
        bulkPreview(bulk ? claim : '', factors);
        const eligibilityError = eligible.disabled ? '' : eligible.validity.rangeOverflow
            ? 'Bilangan peserta layak tidak boleh melebihi bilangan dalam Seksyen D.'
            : eligible.validity.rangeUnderflow || eligible.validity.stepMismatch || eligible.validity.badInput
                ? 'Masukkan bilangan peserta layak sebagai nombor bulat tidak negatif.'
                : '';
        eligibleError.textContent = eligibilityError;
        eligibleError.hidden = !eligibilityError;
        if (eligibilityError) eligible.setAttribute('aria-invalid', 'true');
        else eligible.removeAttribute('aria-invalid');
        if (bulk) return;
        if (eligibilityError) {
            preview.value = '-';
            submit.disabled = true;
            return;
        }

        const rate = reference?.manual ? AbmMoney.normalise(field('kadar').value) : reference?.value;
        preview.value = amount(rate, [eligible.value || String(group?.count ?? ''), ...factors]);
    }

    form.addEventListener('input', event => { if (event.target.tagName === 'INPUT') update(); });
    field('group').addEventListener('change', () => {
        filterClaims();
        field('kadar').value = '';
        update(true);
    });
    for (const key of ['claim', 'lokasi']) {
        field(key).addEventListener('change', () => {
            field('kadar').value = '';
            if (key === 'claim') {
                for (const factor of ['quantity', 'jarak']) field(factor).value = '';
            }
            update(key === 'claim');
        });
    }
    function restoreChoices() {
        filterClaims();
        update(eligible.value === '');
    }
    // Reapply availability after browser form restoration and shared button resets.
    window.addEventListener('pageshow', restoreChoices);
    restoreChoices();
});
