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

    const eligible = field('eligible');

    function filterClaims() {
        const allowed = available[field('group').value] ?? [];
        const previous = claims.value;
        claims.disabled = !allowed.length;
        claims.replaceChildren(new Option(claims.disabled ? 'Pilih kumpulan dahulu' : 'Pilih tuntutan', ''));
        for (const key of allowed) claims.add(new Option(choices[key].label, key));
        claims.value = allowed.includes(previous) ? previous : '';
        if (!claims.value) {
            for (const key of ['lokasi', 'quantity', 'jarak', 'kadar']) field(key).value = '';
        }
    }

    function update(resetCount = false) {
        const claim = claims.value;
        locations.disabled = !claim;
        form.querySelector('button[type="submit"]').disabled = !claim;
        const choice = choices[claim];
        const group = groups[field('group').value];
        for (const option of locations.options) {
            option.disabled = option.value !== '' && !choice?.locations.includes(option.value);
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
        const count = String(group?.count ?? '');
        const factors = mileage
            ? [count, field('jarak').value]
            : [eligible.value || count, ...(byDay ? [field('quantity').value || defaultQuantity] : [])];
        const rate = reference?.manual ? AbmMoney.normalise(field('kadar').value) : reference?.value;
        const exact = rate == null || days === '' || factors.some(value => !/^\d+(?:\.\d+)?$/.test(value))
            ? '—'
            : factors.reduce(AbmMoney.multiply, rate);
        preview.value = AbmMoney.format(exact);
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
