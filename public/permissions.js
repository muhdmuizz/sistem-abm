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
        group.querySelector('.permission-preview').textContent = selected + ' OS dibenarkan daripada ' + rows.length
            + (group.dataset.permissionDirty === 'yes' ? ' · Belum disimpan' : '');
    };

    document.querySelectorAll('[data-permission-activity]').forEach(group => {
        update(group);
        group.addEventListener('change', event => {
            if (event.target.matches('.permission-choice') || event.target.matches('form')) update(group, true);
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
                // One tracked change, no request until the user saves the activity.
                if (changed) group.querySelector('form').dispatchEvent(new Event('change', {bubbles: true}));
            });
        }
    });
    const search = document.querySelector('#permission-place-search');
    if (search) {
        const rows = [...document.querySelectorAll('[data-permission-place]')];
        const empty = document.querySelector('[data-permission-place-empty]');
        search.addEventListener('input', () => {
            const value = search.value.trim().toLocaleLowerCase('ms');
            let visible = 0;
            rows.forEach(row => {
                row.hidden = !row.textContent.toLocaleLowerCase('ms').includes(value);
                if (!row.hidden) visible++;
            });
            if (empty) empty.hidden = visible > 0;
        });
    }
})();
