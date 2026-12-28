(() => {
    const preview = document.querySelector('[data-gaji-preview]');
    if (!preview) return;

    const { parseMoney, annualise, os12000 } = AbmPayroll;
    const tabs = [...preview.querySelectorAll('[role="tab"]')];
    const panels = tabs.map(tab => document.getElementById(tab.getAttribute('aria-controls')));

    function selectTab(index, focus = false) {
        tabs.forEach((tab, position) => {
            const selected = position === index;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
            tab.classList.toggle('primary', selected);
            panels[position].hidden = !selected;
        });
        if (workplaceField) workplaceField.hidden = index === 0;
        if (index === 0) updateSummary();
        if (focus) tabs[index].focus();
    }

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => selectTab(index));
        tab.addEventListener('keydown', event => {
            const targets = { ArrowLeft: (index + tabs.length - 1) % tabs.length, ArrowRight: (index + 1) % tabs.length, Home: 0, End: tabs.length - 1 };
            if (!Object.hasOwn(targets, event.key)) return;
            event.preventDefault();
            selectTab(targets[event.key], true);
        });
    });

    const jik = preview.querySelector('[data-jik]');
    const jikRows = preview.querySelector('[data-jik-rows]');
    const wizardRows = preview.querySelector('[data-wizard-rows]');
    const ketua = preview.querySelector('[data-ketua]');
    const error = preview.querySelector('[data-jik-error]');
    const addButton = preview.querySelector('[data-jik-add]');
    const positions = new Set([...preview.querySelectorAll('#jik-jawatan-options option')].map(option => option.value));
    const rates = JSON.parse(preview.dataset.salaryRates);
    const vu7Policy = JSON.parse(preview.dataset.vu7Policy || 'null');
    const activePersonnel = preview.dataset.personnelActive ? JSON.parse(preview.dataset.personnelActive) : Object.fromEntries(Object.entries(rates).map(([job, grades])=>[job,Object.keys(grades)]));
    const personnelLabels = JSON.parse(preview.dataset.personnelLabels || '{}');
    // PP 9/1991 (Utama) and SPP 10/2008 (Khas), matched to the MOF grade codes.
    const district = preview.dataset.workplaceDistrict.trim();
    const lookupAllowance = AbmPayroll.allowanceLookup(JSON.parse(preview.dataset.allowanceRates), district);

    function money(cents) {
        const digits = cents.toString().padStart(3, '0');
        return AbmMoney.format(digits.slice(0, -2) + '.' + digits.slice(-2));
    }

    const workplace = preview.querySelector('[data-gaji-workplace]');
    const workplaceField = preview.querySelector('[data-gaji-workplace-field]');
    const summaryRows = preview.querySelector('[data-summary-rows]');
    const summaryTotal = preview.querySelector('[data-payroll-summary-total]');
    const drafts = new Map();
    const wizardDrafts = new WeakMap();
    const savedDraft = JSON.parse(preview.dataset.draft);
    const included = new Set(savedDraft?.included ?? []);
    let revision = Number(preview.dataset.draftRevision);
    const saveStatus = preview.querySelector('[data-save-status]');
    const saveArea = preview.querySelector('[data-save-area]');
    function showSaveStatus(state, message) {
        saveArea.dataset.state = state;
        saveStatus.textContent = message;
    }
    const saveRetry = preview.querySelector('[data-save-retry]');
    let pending = false;
    let saving = false;
    let conflict = false;
    let timer;
    let ownsEditorLock = false;
    let leaving = false;

    function normaliseNoKp(value) {
        const text = value.trim();
        if (text === '') return '';
        return /^(?:[0-9]{12}|[0-9]{6}-[0-9]{2}-[0-9]{4})$/.test(text) ? text.replaceAll('-', '') : null;
    }

    function formatNoKp(digits) {
        return digits.slice(0, 6) + '-' + digits.slice(6, 8) + '-' + digits.slice(8);
    }

    function captureDraft() {
        const workplaces = Object.fromEntries([...drafts, ...(current ? [[current, {
            jik: [...jikRows.rows], wizard: [...wizardRows.rows], ketua: ketua.value,
        }]] : [])].map(([id, draft]) => [id, {
            jik: draft.jik.map(row => {
                const values = [...row.querySelectorAll('input')].map(field => field.value);
                return [...values, row.dataset.jikId];
            }),
            wizard: draft.wizard.map(row => wizardDrafts.get(row)()),
            ketua: draft.ketua,
        }]));
        return JSON.stringify({ included: [...included], workplaces });
    }

    function restoreDraft(saved) {
        saved.jik.forEach(addJik);
        const groups = new Map();
        for (const row of jikRows.rows) {
            const [name, count] = row.querySelectorAll('input');
            const group = groups.get(name.value.trim()) ?? [];
            group.push({ id: row.dataset.jikId, remaining: count.valueAsNumber });
            groups.set(name.value.trim(), group);
        }
        for (const row of saved.wizard) {
            const candidates = groups.get(row.position) ?? [];
            const match = candidates.length === 1 ? candidates[0] : candidates.find(group => group.remaining > 0);
            if (match) match.remaining--;
            const jikId = Object.hasOwn(row, 'jikId') ? row.jikId : (match?.id ?? null);
            addPosition(row.position, row.vacant, row, jikId);
        }
        updateKetua();
        ketua.value = saved.ketua ?? '';
    }

    async function saveDraft() {
        if (!ownsEditorLock || leaving || document.hidden || saving || !pending || conflict) return;
        let snapshot, draftPayload;
        try {
            snapshot = captureDraft();
            draftPayload = JSON.parse(snapshot);
        } catch {
            saveRetry.hidden = false;
            showSaveStatus('failed', 'Draf belum disimpan. Cuba simpan semula.');
            return;
        }
        // Do not transmit a partly entered or malformed identifier. Keep the full local
        // draft (including other workplaces) pending until the user corrects or clears it.
        if (Object.values(draftPayload.workplaces).some(place => place.wizard.some(row => normaliseNoKp(row.no_kp ?? '') === null))) {
            saveRetry.hidden = true;
            showSaveStatus('failed', 'No. Kad Pengenalan belum lengkap atau tidak sah. Gunakan format 000000-00-0000.');
            return;
        }
        saving = true;
        pending = false;
        saveRetry.hidden = true;
        showSaveStatus('saving', 'Menyimpan draf…');
        let success = false;
        try {
            const payload = preview.dataset.permanentCombined === 'yes'
                ? { revision, snapshot: draftPayload }
                : { revision, tempat_bertugas_id: preview.dataset.permanentWorkplace || null, draft: draftPayload.workplaces.default };
            if (preview.dataset.payrollReason) payload.reason = preview.dataset.payrollReason;
            const response = await fetch(preview.dataset.saveUrl, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': preview.dataset.csrf },
                body: JSON.stringify(payload),
            });
            conflict = response.status === 409;
            if (!response.ok) throw new Error('Autosave failed');
            ({ revision } = await response.json());
            success = true;
            showSaveStatus(pending ? 'pending' : 'saved', pending ? 'Perubahan belum disimpan.' : 'Draf disimpan.');
        } catch {
            pending = true;
            showSaveStatus(conflict ? 'conflict' : 'failed', conflict
                ? 'Draf telah berubah di tab lain. Perubahan di tab ini belum disimpan.'
                : 'Draf belum disimpan. Cuba simpan semula.');
            saveRetry.hidden = conflict;
        } finally {
            saving = false;
            if (success && pending) queueSave();
        }
    }

    function queueSave() {
        pending = true;
        if (conflict) return;
        if (!saving) showSaveStatus('pending', 'Perubahan belum disimpan.');
        clearTimeout(timer);
        timer = setTimeout(saveDraft, 750);
    }
    const rowAmounts = new WeakMap();
    let current = workplace?.value ?? 'default';
    const jikEmpty = preview.querySelector('[data-jik-empty]');
    const wizardEmpty = preview.querySelector('[data-wizard-empty]');
    const totalCells = [...preview.querySelectorAll('[data-jik-total]')];
    const countFormat = new Intl.NumberFormat('en-MY');
    const incompletePanel = preview.querySelector('[data-incomplete-rows]');
    const incompleteCount = preview.querySelector('[data-incomplete-count]');
    const incompletePicker = preview.querySelector('[data-incomplete-picker]');
    const rowIssues = new WeakMap();

    const rowFilterValues = new WeakMap();
    const filters = [...preview.querySelectorAll('[data-payroll-filter]')];
    const filterEmpty = preview.querySelector('[data-payroll-filter-empty]');

    function filterWizardRows(refreshOptions = false) {
        const rows = [...wizardRows.rows];
        const values = rows.map(row => rowFilterValues.get(row)());

        if (refreshOptions) {
            for (const filter of filters.filter(input => ['position', 'grade'].includes(input.dataset.payrollFilter))) {
                const selected = filter.value;
                const options = new Set(values.map(row => row[filter.dataset.payrollFilter]).filter(Boolean));
                if (selected) options.add(selected);
                filter.replaceChildren(filter.options[0], ...[...options]
                    .sort((a, b) => a.localeCompare(b, 'ms', { numeric: true }))
                    .map(value => new Option(value, value)));
                filter.value = selected;
            }
        }

        let visible = 0;
        rows.forEach((row, index) => {
            row.hidden = filters.some(filter => filter.value && values[index][filter.dataset.payrollFilter] !== filter.value);
            if (!row.hidden) visible++;
        });
        filterEmpty.hidden = rows.length === 0 || visible > 0;
    }

    function resetWizardFilters() {
        filters.forEach(filter => { filter.value = ''; });
        filterWizardRows(true);
    }

    filters.forEach(filter => filter.addEventListener('change', () => filterWizardRows()));
    preview.querySelector('[data-payroll-filter-clear]').addEventListener('click', resetWizardFilters);
    wizardRows.addEventListener('change', event => {
        if (event.target.matches('[data-payroll-filter-field]')) filterWizardRows(true);
    });

    function updateIncompleteRows() {
        filterWizardRows(true);
        const options = [];
        for (const row of wizardRows.rows) {
            const missing = rowIssues.get(row);
            if (!missing) continue;
            const id = row.dataset.positionId;
            options.push(new Option('#' + id + ' · ' + missing, id));
        }
        incompleteCount.textContent = countFormat.format(options.length) + ' baris belum lengkap.';
        incompletePanel.hidden = options.length === 0;
        incompletePicker.replaceChildren(new Option('Pilih baris', ''), ...options);
    }

    incompletePicker.addEventListener('change', () => {
        const row = wizardRows.rows[Number(incompletePicker.value) - 1];
        if (row) {
            if (row.hidden) resetWizardFilters();
            const number = row.querySelector('[data-row-number]');
            number.tabIndex = -1;
            number.focus({ preventScroll: true });
            number.scrollIntoView({ block: 'center', inline: 'nearest' });
        }
        incompletePicker.value = '';
    });

    function jikCounts(row) {
        const [, establishment, occupancy] = row.querySelectorAll('input');
        const posts = Math.max(0, establishment.valueAsNumber || 0);
        const filled = Math.max(0, occupancy.valueAsNumber || 0);
        return [posts, filled, Math.max(0, posts - filled)];
    }

    function writeSummary(row, counts, amounts) {
        const total = amounts.reduce((sum, amount) => sum + amount, 0n);
        const values = [...counts.map(count => countFormat.format(count)), ...amounts.map(money), money(total)];
        row.querySelectorAll('[data-summary-value]').forEach((cell, index) => {
            cell.textContent = values[index];
        });
    }

    function updateSummary() {
        const grandCounts = [0, 0, 0];
        const grandAmounts = [0n, 0n, 0n];
        for (const summaryRow of summaryRows.rows) {
            const id = summaryRow.dataset.payrollSummary;
            const draft = id === current ? { jik: jikRows.rows, wizard: wizardRows.rows } : drafts.get(id);
            const counts = [0, 0, 0];
            const amounts = [0n, 0n, 0n];
            for (const row of draft?.jik ?? []) {
                jikCounts(row).forEach((count, index) => { counts[index] += count; });
            }
            for (const row of draft?.wizard ?? []) {
                const totals = rowAmounts.get(row);
                amounts[0] += totals.salary ?? 0n;
                amounts[1] += totals.allowances ?? 0n;
                amounts[2] += totals.contributions ?? 0n;
            }
            counts.forEach((count, index) => { grandCounts[index] += count; });
            amounts.forEach((amount, index) => { grandAmounts[index] += amount; });
            writeSummary(summaryRow, counts, amounts);
        }
        writeSummary(summaryTotal, grandCounts, grandAmounts);
    }

    function updateJikTotals() {
        jikEmpty.hidden = jikRows.rows.length > 0;
        const totals = { establishment: 0, filled: 0, vacant: 0 };
        for (const row of jikRows.rows) {
            const [, establishment, occupancy] = row.querySelectorAll('input');
            const [posts, filled, vacant] = jikCounts(row);
            occupancy.max = establishment.value;
            row.querySelector('output').value = String(vacant);
            totals.establishment += posts;
            totals.filled += filled;
            totals.vacant += vacant;
        }
        for (const cell of totalCells) {
            const value = countFormat.format(totals[cell.dataset.jikTotal]);
            if (cell.textContent !== value) cell.textContent = value;
        }
    }

    let nextSuggestionId = 0;

    function addJik(values = null) {
        const row = preview.querySelector('[data-jik-template]').content.firstElementChild.cloneNode(true);
        const input = row.querySelector('[role="combobox"]');
        const list = row.querySelector('[role="listbox"]');
        row.dataset.jikId = values?.[3] || crypto.randomUUID();
        list.id = 'jik-jawatan-suggestions-' + (++nextSuggestionId);
        input.setAttribute('aria-controls', list.id);
        let active = -1;

        function close() {
            list.hidden = true;
            active = -1;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        }

        function choose(option) {
            input.value = option.dataset.value || option.textContent;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            close();
            input.focus();
        }

        input.addEventListener('input', () => {
            close();
            const query = input.value.trim().toLocaleLowerCase();
            if (!query) return;

            const matches = [...positions].filter(title => activePersonnel[title] && (title.toLocaleLowerCase().includes(query) || (personnelLabels.jobs?.[title] || '').toLocaleLowerCase().includes(query)));
            list.replaceChildren(...matches.map((title, index) => {
                const option = document.createElement('li');
                option.id = list.id + '-' + index;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.dataset.value = title; option.textContent = personnelLabels.jobs?.[title] || title;
                return option;
            }));
            list.scrollTop = 0;
            list.hidden = matches.length === 0;
            input.setAttribute('aria-expanded', String(!list.hidden));
        });
        input.addEventListener('keydown', event => {
            if (list.hidden) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                close();
            } else if (event.key === 'Enter' && active >= 0) {
                event.preventDefault();
                choose(list.children[active]);
            } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                list.children[active]?.setAttribute('aria-selected', 'false');
                const last = list.children.length - 1;
                active = event.key === 'ArrowDown' ? Math.min(last, active + 1) : active <= 0 ? last : active - 1;
                const option = list.children[active];
                option.setAttribute('aria-selected', 'true');
                input.setAttribute('aria-activedescendant', option.id);
                option.scrollIntoView({ block: 'nearest' });
            }
        });
        input.addEventListener('blur', close);
        list.addEventListener('pointerdown', event => {
            if (event.target.closest('[role="option"]')) event.preventDefault();
        });
        list.addEventListener('click', event => {
            const option = event.target.closest('[role="option"]');
            if (option) choose(option);
        });
        if (values) row.querySelectorAll('input').forEach((field, index) => { field.value = values[index] ?? ''; });
        jikRows.append(row);
        updateJikTotals();
    }

    function updateKetua() {
        wizardEmpty.hidden = wizardRows.rows.length > 0;
        const selection = ketua.value;
        ketua.replaceChildren(new Option('Pilih pegawai', ''));
        for (const row of wizardRows.rows) {
            const officer = row.querySelector('input');
            if (officer.disabled || !officer.value.trim()) continue;
            const position = row.querySelector('[data-position]').textContent;
            ketua.add(new Option(officer.value.trim() + ' · ' + position, row.dataset.positionId));
        }
        ketua.value = selection;
        if (ketua.selectedIndex === -1) ketua.selectedIndex = 0;
    }

    function addPosition(position, vacant, saved = null, jikId = null) {
        const row = preview.querySelector('[data-wizard-template]').content.firstElementChild.cloneNode(true);
        const officer = row.querySelector('[data-officer-name]');
        const salary = row.querySelector('[data-officer-salary]');
        const noKp = row.querySelector('[data-no-kp]');

        function checkNoKp() {
            if (!noKp || vacant) return;
            const digits = normaliseNoKp(noKp.value);
            noKp.setAttribute('aria-invalid', String(digits === null));
            if (digits && noKp.value !== formatNoKp(digits)) noKp.value = formatNoKp(digits);
        }
        const [grade, tpg] = row.querySelectorAll('select');
        const jobRates = rates[position] ?? {};
        for (const code of Object.keys(jobRates)) {
            if (!(activePersonnel[position] || []).includes(code) && !(saved && (saved.fields[2] === code || (vacant && code === AbmPayroll.lowestGrade(Object.keys(jobRates)))))) continue;
            grade.add(new Option(personnelLabels.grades?.[position]?.[code] || code, code));
        }
        const allowances = [...row.querySelectorAll('[data-allowance-monthly]')];
        const [itjuMonthly, itkItkaMonthly, housingMonthly, livingMonthly] = allowances;
        const housingAllowance = row.querySelector('[data-housing-allowance]');
        const housingRate = row.querySelector('[data-housing-rate]');
        const livingAllowance = row.querySelector('[data-living-allowance]');
        const livingRate = row.querySelector('[data-living-rate]');
        const legacyLivingRate = saved?.fields[5] ?? '';
        if (legacyLivingRate && (saved.fields.length === 7 || saved.fields[7] === 'legacy')) {
            livingAllowance.add(new Option('Kadar draf terdahulu', 'legacy'));
        }
        livingMonthly.readOnly = true;
        housingAllowance.title = district ? 'Daerah Tempat Bertugas: ' + district : 'Daerah Tempat Bertugas belum tersedia.';
        livingAllowance.title = housingAllowance.title;
        housingMonthly.readOnly = true;
        housingMonthly.placeholder = '—';
        itjuMonthly.readOnly = true;
        itkItkaMonthly.readOnly = true;
        itkItkaMonthly.placeholder = '—';
        const annualCells = [...row.querySelectorAll('[data-annual]')];
        const allowanceTotal = row.querySelector('[data-allowance-total]');
        const os13000Monthly = row.querySelector('[data-os13000-monthly]');
        const os13000Annual = row.querySelector('[data-os13000-annual]');
        const payrollTotal = row.querySelector('[data-payroll-total]');
        const totals = { salary: null, allowances: null, contributions: null };
        rowAmounts.set(row, totals);

        function setTotal(key, amount) {
            totals[key] = amount;
            const available = Object.values(totals).filter(value => value !== null);
            payrollTotal.textContent = available.length ? money(available.reduce((sum, value) => sum + value, 0n)) : '—';
        }
        const otherItems = row.querySelector('[data-other-items]');
        const otherAdd = row.querySelector('[data-other-add]');
        const otherMonthTotal = row.querySelector('[data-other-month-total]');
        const otherYearTotal = row.querySelector('[data-other-year-total]');
        const cells = Object.fromEntries([...row.querySelectorAll('[data-value]')].map(cell => [cell.dataset.value, cell]));
        row.dataset.jikId = jikId ?? '';
        row.dataset.positionId = String(wizardRows.rows.length + 1);
        row.querySelector('[data-row-number]').textContent = row.dataset.positionId;
        row.querySelector('[data-position]').textContent = personnelLabels.jobs?.[position] || position;
        if (vacant) {
            row.classList.add('gaji-vacant');
            officer.disabled = true;
            officer.hidden = true;
            if (noKp) {
                noKp.disabled = true;
                noKp.value = '';
                noKp.placeholder = '—';
            }
            row.querySelector('[data-vacancy]').hidden = false;
            tpg.disabled = true;
            tpg.hidden = true;
            salary.readOnly = true;
            salary.placeholder = '—';
        }

        function recalculate() {
            const rate = jobRates[grade.value];
            const { asal, originalMonths, newMonths, kgt, baharu, first, second, total: salaryTotal } = AbmPayroll.os11000({
                vacant,
                grade: grade.value,
                tpg: tpg.value,
                salary: parseMoney(salary.value),
                median: parseMoney(rate?.median ?? ''),
                fixedIncrement: parseMoney(rate?.kgt ?? ''), vu7Policy,
            });
            if (vacant) salary.value = asal === null ? '' : money(asal);
            setTotal('salary', salaryTotal);
            const values = {
                'asal-months': originalMonths,
                'asal-subtotal': first === null ? null : money(first),
                kgt: !vacant && kgt !== null ? money(kgt) : null,
                baharu: baharu === null ? null : money(baharu),
                'baharu-months': vacant ? null : newMonths,
                'baharu-subtotal': second === null ? null : money(second),
                total: salaryTotal === null ? null : money(salaryTotal),
            };
            for (const [key, value] of Object.entries(values)) cells[key].textContent = value ?? '—';
        }
        function recalculateAllowances() {
            const { itjuEligible: eligibleForItju, itju, itkItka, housing, living } = lookupAllowance(
                grade.value, housingAllowance.value, livingAllowance.value,
            );
            itjuMonthly.disabled = !eligibleForItju;
            itjuMonthly.placeholder = '—';
            itjuMonthly.value = itju;
            itjuMonthly.title = eligibleForItju
                ? (itjuMonthly.value ? 'Kadar ITJU mengikut gred.' : 'Kadar ITJU belum tersedia untuk gred ini.')
                : 'ITJU hanya untuk Gred VU atau VK.';

            itkItkaMonthly.value = itkItka;
            housingMonthly.value = housing;
            livingMonthly.value = livingAllowance.value === 'legacy' ? legacyLivingRate : living;
            const livingCents = parseMoney(livingMonthly.value.trim());
            livingRate.textContent = livingCents === null ? '—' : money(livingCents);
            const housingCents = parseMoney(housingMonthly.value);
            housingRate.textContent = housingCents === null ? '—' : money(housingCents);
            itkItkaMonthly.title = itkItkaMonthly.value
                ? 'Kadar ITK/ ITKA mengikut gred (REF-08).'
                : 'Tiada kadar ITK/ ITKA yang boleh diisi secara automatik.';

            const values = allowances.map(input => input.value);
            let otherMonthly = null;
            let otherInvalid = false;
            for (const item of otherItems.children) {
                const name = item.querySelector('[data-other-name]');
                const monthly = item.querySelector('[data-other-monthly]');
                const started = Boolean(name.value.trim() || monthly.value.trim());
                const amount = parseMoney(monthly.value.trim());
                const valid = Boolean(name.value.trim()) && amount !== null;
                name.setAttribute('aria-invalid', String(started && !name.value.trim()));
                monthly.setAttribute('aria-invalid', String(started && amount === null));
                item.querySelector('[data-other-item-annual]').textContent = valid ? money(annualise(amount, vacant)) : '—';
                if (valid) otherMonthly = (otherMonthly ?? 0n) + amount;
                if (started && !valid) otherInvalid = true;
            }

            const { annual, otherYearly, total: annualTotal } = os12000(values, otherMonthly, otherInvalid, vacant);
            annual.forEach((amount, index) => {
                annualCells[index].textContent = amount === null ? '—' : money(amount);
                allowances[index].setAttribute('aria-invalid', String(Boolean(values[index].trim()) && amount === null));
            });

            otherMonthTotal.textContent = otherInvalid || otherMonthly === null ? '—' : money(otherMonthly);
            otherYearTotal.textContent = otherInvalid || otherYearly === null ? '—' : money(otherYearly);
            allowanceTotal.textContent = annualTotal === null ? '—' : money(annualTotal);
            setTotal('allowances', annualTotal);
        }

        function checkIncompleteRow() {
            const missing = [];
            if (!vacant && !officer.value.trim()) missing.push('Nama Pegawai');
            if (!grade.value) missing.push('Gred');
            if (!vacant && !tpg.value) missing.push('TPG');
            if (!vacant && (parseMoney(salary.value) ?? 0n) <= 0n) missing.push('Gaji Asal');
            for (const input of row.querySelectorAll('[aria-invalid="true"]')) {
                missing.push(input.getAttribute('aria-label') ?? 'Elaun-elaun Lain');
            }
            const issues = [...new Set(missing)].join(', ');
            const changed = issues !== rowIssues.get(row);
            rowIssues.set(row, issues);
            return changed;
        }

        function recalculateContributions() {
            const value = os13000Monthly.value.trim();
            const monthly = parseMoney(value);
            os13000Monthly.setAttribute('aria-invalid', String(Boolean(value) && monthly === null));
            const annual = annualise(monthly, vacant);
            os13000Annual.textContent = annual === null ? '—' : money(annual);
            setTotal('contributions', annual);
        }

        row.addEventListener('input', event => {
            if (event.target === noKp) {
                checkNoKp();
            } else if (event.target.matches('[data-allowance-monthly], [data-other-name], [data-other-monthly]')) {
                recalculateAllowances();
            } else if (event.target === os13000Monthly) {
                recalculateContributions();
            } else {
                recalculate();
            }
            if (checkIncompleteRow()) updateIncompleteRows();
        });
        function addOtherItem(values = ['', '']) {
            const item = preview.querySelector('[data-other-allowance-template]').content.firstElementChild.cloneNode(true);
            item.querySelectorAll('input').forEach((field, index) => { field.value = values[index] ?? ''; });
            otherItems.append(item);
            return item;
        }
        otherAdd.addEventListener('click', () => addOtherItem().querySelector('[data-other-name]').focus());
        otherItems.addEventListener('click', event => {
            const remove = event.target.closest('[data-other-remove]');
            if (!remove) return;
            remove.closest('[data-other-item]').remove();
            recalculateAllowances();
            if (checkIncompleteRow()) updateIncompleteRows();
            otherAdd.focus();
        });
        grade.addEventListener('change', recalculateAllowances);
        housingAllowance.addEventListener('change', recalculateAllowances);
        officer.addEventListener('input', updateKetua);
        livingAllowance.addEventListener('change', recalculateAllowances);
        const fields = [officer, salary, grade, tpg, housingAllowance, livingMonthly, os13000Monthly, livingAllowance];
        wizardDrafts.set(row, () => {
            const rawNoKp = !vacant && noKp ? noKp.value.trim() : '';
            return {
                position, vacant, jikId,
                fields: fields.map(field => (field === salary && vacant) || (field === livingMonthly && livingAllowance.value !== 'legacy') ? '' : field.value),
                other: [...otherItems.children].map(item => [...item.querySelectorAll('input')].map(field => field.value)),
                ...(rawNoKp === '' ? {} : { no_kp: normaliseNoKp(rawNoKp) ?? rawNoKp }),
            };
        });
        if (saved) {
            fields.forEach((field, index) => { field.value = saved.fields[index] ?? ''; });
            if (noKp && !vacant) {
                noKp.value = saved.no_kp ?? '';
                checkNoKp();
            }
            if (['Kuala Terengganu', 'Dungun', 'Kawasan lain'].includes(saved.fields[4])) housingAllowance.value = 'BIPW';
            if (['Kuala Terengganu', 'Dungun', 'Kemaman', 'Kawasan lain'].includes(saved.fields[7])) livingAllowance.value = 'BISH';
            if (saved.fields.length === 7 && legacyLivingRate) livingAllowance.value = 'legacy';
            saved.other.forEach(addOtherItem);
        }
        if (vacant) {
            grade.value = AbmPayroll.lowestGrade(Object.keys(jobRates));
            grade.disabled = true;
            housingAllowance.value = 'ITP';
            housingAllowance.disabled = true;
            livingAllowance.value = 'BISH';
            livingAllowance.disabled = true;
        }
        grade.dataset.payrollFilterField = '';
        tpg.dataset.payrollFilterField = '';
        rowFilterValues.set(row, () => ({
            position, grade: grade.value, tpg: vacant ? '' : tpg.value, status: vacant ? 'vacant' : 'filled',
        }));
        wizardRows.append(row);
        recalculateContributions();
        recalculate();
        recalculateAllowances();
        checkIncompleteRow();
    }

    function generate() {
        const entries = [...jikRows.rows].map(row => {
            const [name, establishment, occupancy] = row.querySelectorAll('input');
            return { name: name.value.trim(), total: establishment.valueAsNumber, filled: occupancy.valueAsNumber, jikId: row.dataset.jikId };
        });
        if (entries.some(entry => !positions.has(entry.name) || !activePersonnel[entry.name]?.length || entry.filled > entry.total || (entry.total > entry.filled && !activePersonnel[entry.name].includes(AbmPayroll.lowestGrade(Object.keys(rates[entry.name] || {})))))) {
            error.textContent = 'Pilih Jawatan dan Gred aktif. Pastikan Bil. Pengisian tidak melebihi Bil. Perjawatan; gred asas kekosongan mesti aktif.';
            error.hidden = false;
            return;
        }
        error.hidden = true;
        if (wizardRows.rows.length && !window.confirm('Jana semula dan ganti semua butiran sedia ada untuk tempat ini?')) return false;
        wizardRows.replaceChildren();
        for (const entry of entries) {
            for (let index = 0; index < entry.total; index++) {
                addPosition(entry.name, index >= entry.filled, null, entry.jikId);
            }
        }
        updateKetua();
        updateIncompleteRows();
        return true;
    }

    function moveTableRow(rows, row, target) {
        if (!target || row === target || row.parentNode !== rows || target.parentNode !== rows) return false;
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const firstIndex = Math.min(row.sectionRowIndex, target.sectionRowIndex);
        const lastIndex = Math.max(row.sectionRowIndex, target.sectionRowIndex);
        const movedRows = reduceMotion ? [] : [...rows.rows].slice(firstIndex, lastIndex + 1);
        const before = movedRows.map(item => item.getBoundingClientRect().top);
        for (const item of movedRows) {
            item.getAnimations().forEach(animation => animation.cancel());
        }
        if (row.sectionRowIndex < target.sectionRowIndex) target.after(row);
        else target.before(row);

        const offsets = movedRows.map((item, index) => before[index] - item.getBoundingClientRect().top);
        movedRows.forEach((item, index) => {
            if (!offsets[index]) return;
            item.animate([
                { transform: 'translateY(' + offsets[index] + 'px)' },
                { transform: 'translateY(0)' },
            ], { duration: 150, easing: 'ease-out' });
        });

        return true;
    }

    function moveJikRow(row, target) {
        if (!moveTableRow(jikRows, row, target)) return;
        const order = new Map([...jikRows.rows].map((jikRow, index) => [jikRow.dataset.jikId, index]));
        const details = [...wizardRows.rows];
        const selectedOfficer = details.find(detail => detail.dataset.positionId === ketua.value);
        details.sort((a, b) => (order.get(a.dataset.jikId) ?? order.size) - (order.get(b.dataset.jikId) ?? order.size));
        details.forEach((detail, index) => {
            detail.dataset.positionId = String(index + 1);
            detail.querySelector('[data-row-number]').textContent = detail.dataset.positionId;
        });
        wizardRows.append(...details);
        updateKetua();
        ketua.value = selectedOfficer?.dataset.positionId ?? '';
        updateIncompleteRows();
        checkForEdits();
    }

    function enableRowDragging(rows, moveRow) {
        let drag = null;
        let dropTarget = null;

        function updateDropTarget(x, y) {
            const target = document.elementFromPoint(x, y)?.closest('tr');
            const next = target?.parentNode === rows && target !== drag.row && target.querySelector('[data-gaji-drag]') ? target : null;
            if (next === dropTarget) return;
            dropTarget?.removeAttribute('data-gaji-drop-target');
            dropTarget = next;
            if (dropTarget) {
                dropTarget.setAttribute('data-gaji-drop-target', drag.row.sectionRowIndex < dropTarget.sectionRowIndex ? 'after' : 'before');
            }
        }

        rows.addEventListener('pointerdown', event => {
            const handle = event.target.closest('[data-gaji-drag]');
            if (!handle || !event.isPrimary || event.button !== 0 || drag) return;
            handle.setPointerCapture(event.pointerId);
            drag = { row: handle.closest('tr'), pointerId: event.pointerId, x: event.clientX, y: event.clientY, frame: 0 };
        });

        rows.addEventListener('pointermove', event => {
            if (!drag || event.pointerId !== drag.pointerId) return;
            const dx = event.clientX - drag.x;
            const dy = event.clientY - drag.y;
            if (!drag.preview) {
                if (Math.hypot(dx, dy) < 4) return;
                const bounds = drag.row.getBoundingClientRect();
                const widths = [...drag.row.cells].map(cell => cell.getBoundingClientRect().width);
                const copy = drag.row.cloneNode(true);
                copy.querySelector('[role="listbox"]')?.remove();
                const sourceInputs = drag.row.querySelectorAll('input');
                copy.querySelectorAll('input').forEach((input, index) => {
                    input.value = sourceInputs[index].value;
                });
                const table = document.createElement('table');
                table.className = 'anggaran-grid gaji-drag-preview';
                table.inert = true;
                table.setAttribute('aria-hidden', 'true');
                Object.assign(table.style, { left: bounds.left + 'px', top: bounds.top + 'px', width: bounds.width + 'px' });
                const columns = document.createElement('colgroup');
                for (const width of widths) {
                    const column = document.createElement('col');
                    column.style.width = width + 'px';
                    columns.append(column);
                }
                table.append(columns);
                table.createTBody().append(copy);
                document.body.append(table);
                drag.preview = table;
                drag.row.setAttribute('data-gaji-dragging', '');
            }
            drag.dx = dx;
            drag.dy = dy;
            if (!drag.frame) {
                drag.frame = requestAnimationFrame(() => {
                    drag.frame = 0;
                    drag.preview.style.transform = 'translate3d(' + drag.dx + 'px, ' + drag.dy + 'px, 0)';
                    updateDropTarget(drag.x + drag.dx, drag.y + drag.dy);
                });
            }
        });

        function finishJikDrag(event) {
            if (!drag || event.pointerId !== drag.pointerId) return;
            if (event.type === 'pointerup' && drag.preview) updateDropTarget(event.clientX, event.clientY);
            const { row, preview: floatingRow, frame } = drag;
            const target = dropTarget;
            drag = null;
            dropTarget = null;
            cancelAnimationFrame(frame);
            floatingRow?.remove();
            row.removeAttribute('data-gaji-dragging');
            target?.removeAttribute('data-gaji-drop-target');
            if (event.type === 'pointerup' && floatingRow) moveRow(row, target);
        }
        for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) {
            rows.addEventListener(type, finishJikDrag);
        }
        rows.addEventListener('keydown', event => {
            const handle = event.target.closest('[data-gaji-drag]');
            if (!handle || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
            event.preventDefault();
            const row = handle.closest('tr');
            const target = event.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling;
            if (target?.querySelector('[data-gaji-drag]')) moveRow(row, target);
            handle.focus();
        });
    }

    enableRowDragging(jikRows, moveJikRow);

    jik.addEventListener('input', updateJikTotals);
    jik.addEventListener('submit', event => {
        event.preventDefault();
        if ((!workplace || current) && generate()) selectTab(2, true);
    });
    jikRows.addEventListener('click', event => {
        const button = event.target.closest('[data-jik-remove]');
        if (!button) return;
        const row = button.closest('tr');
        const neighbor = row.nextElementSibling ?? row.previousElementSibling;
        row.remove();
        updateJikTotals();
        (neighbor?.querySelector('[data-jik-remove]') ?? addButton).focus();
    });
    addButton.addEventListener('click', () => {
        if (!workplace || current) addJik();
    });

    if (workplace) {
        const available = preview.querySelector('[data-available-workplace]');
        const include = preview.querySelector('[data-include-workplace]');
        const picker = preview.querySelector('[data-workplace-picker]');
        const pickerToggle = picker.querySelector('summary');
        const search = picker.querySelector('[data-workplace-search]');
        const empty = picker.querySelector('[data-workplace-empty]');
        const choices = picker.querySelector('[data-workplace-choices]');
        const selectAll = picker.querySelector('[data-workplace-select-all]');
        const selectAllLabel = picker.querySelector('[data-workplace-select-all-label]');
        let visibleWorkplaces = [];
        const candidates = [...available.querySelectorAll('input[type="checkbox"]')];
        const candidateById = new Map(candidates.map(option => [option.value, option]));
        const checkedWorkplaces = () => candidates.filter(choice => choice.checked && !included.has(choice.value));

        function updateWorkplaceSelection() {
            const count = checkedWorkplaces().length;
            const visibleChecked = visibleWorkplaces.filter(option => option.checked).length;
            selectAll.checked = visibleWorkplaces.length > 0 && visibleChecked === visibleWorkplaces.length;
            selectAll.indeterminate = visibleChecked > 0 && !selectAll.checked;
            include.disabled = count === 0;
            include.textContent = count ? 'Tambah ' + countFormat.format(count) + ' Tempat Bertugas' : 'Tambah Tempat Bertugas';
        }

        function filterWorkplaces() {
            const terms = search.value.trim().toLocaleLowerCase().split(/\s+/);
            visibleWorkplaces = [];
            for (const option of candidates) {
                const alreadyIncluded = included.has(option.value);
                option.disabled = alreadyIncluded;
                if (alreadyIncluded) option.checked = false;
                const name = option.dataset.workplaceName.toLocaleLowerCase();
                const matches = !alreadyIncluded && terms.every(term => name.includes(term));
                option.closest('label').hidden = !matches;
                if (matches) visibleWorkplaces.push(option);
            }

            choices.hidden = visibleWorkplaces.length === 0;
            empty.hidden = !choices.hidden;
            selectAllLabel.textContent = 'Pilih semua hasil carian (' + countFormat.format(visibleWorkplaces.length) + ')';
            if (choices.hidden) {
                empty.textContent = candidates.every(option => included.has(option.value))
                    ? 'Semua Tempat Bertugas yang tersedia telah ditambah.'
                    : 'Tiada Tempat Bertugas sepadan dengan carian.';
            }
            updateWorkplaceSelection();
        }
        const generateButton = jik.querySelector('button[type="submit"]');

        function switchWorkplace(next) {
            if (next !== current) {
                if (current) {
                    drafts.set(current, {
                        jik: [...jikRows.rows],
                        wizard: [...wizardRows.rows],
                        ketua: ketua.value,
                    });
                }
                current = next;
                const draft = drafts.get(current);
                drafts.delete(current);
                jikRows.replaceChildren(...(draft?.jik ?? []));
                wizardRows.replaceChildren(...(draft?.wizard ?? []));
                ketua.value = '';
                error.hidden = true;
                updateKetua();
                if (draft) ketua.value = draft.ketua;
                wizardRows.closest('.anggaran-grid-scroll').scrollLeft = 0;
            }
            updateJikTotals();
            updateKetua();
            updateIncompleteRows();
            addButton.disabled = !current;
            generateButton.disabled = !current;
        }

        function renderWorkplaces() {
            const ids = [...included].filter(id => id !== 'office');
            if (included.has('office')) ids.unshift('office');
            const selected = ids.map(id => candidateById.get(id)).filter(Boolean);
            const rows = selected.map((option, index) => {
                const row = preview.querySelector('[data-summary-workplace-template]').content.firstElementChild.cloneNode(true);
                row.dataset.payrollSummary = option.value;
                row.querySelector('[data-summary-number]').textContent = String(index + 1);
                row.querySelector('[data-summary-name]').textContent = option.dataset.workplaceName;
                const handle = row.querySelector('[data-gaji-drag]');
                if (option.value === 'office') handle.remove();
                else handle.setAttribute('aria-label', 'Susun ' + option.dataset.workplaceName);
                row.querySelector('[data-exclude-workplace]').setAttribute('aria-label', 'Keluarkan ' + option.dataset.workplaceName);
                return row;
            });
            summaryRows.replaceChildren(...rows);
            workplace.replaceChildren(...(selected.length
                ? selected.map(option => new Option(option.dataset.workplaceName, option.value))
                : [new Option('Tambah Tempat Bertugas di Rumusan', '')]));
            workplace.value = included.has(current) ? current : (selected[0]?.value ?? '');
            workplace.disabled = !selected.length;
            filterWorkplaces();
            switchWorkplace(workplace.value);
            updateSummary();
        }

        enableRowDragging(summaryRows, (row, target) => {
            if (!moveTableRow(summaryRows, row, target)) return;
            included.clear();
            [...summaryRows.rows].forEach((item, index) => {
                included.add(item.dataset.payrollSummary);
                item.querySelector('[data-summary-number]').textContent = String(index + 1);
            });
            const options = new Map([...workplace.options].map(option => [option.value, option]));
            workplace.replaceChildren(...[...included].map(id => options.get(id)));
            workplace.value = current;
            checkForEdits();
        });

        available.addEventListener('change', updateWorkplaceSelection);
        selectAll.addEventListener('change', () => {
            for (const option of visibleWorkplaces) option.checked = selectAll.checked;
            updateWorkplaceSelection();
        });
        search.addEventListener('input', filterWorkplaces);
        include.addEventListener('click', () => {
            const checked = checkedWorkplaces();
            if (!checked.length) return;

            checked.forEach(choice => included.add(choice.value));
            search.value = '';
            renderWorkplaces();
            picker.open = false;
            pickerToggle.focus();
        });
        summaryRows.addEventListener('click', event => {
            const button = event.target.closest('[data-exclude-workplace]');
            if (!button) return;
            const row = button.closest('[data-payroll-summary]');
            const id = row.dataset.payrollSummary;
            const hasEntries = id === current ? jikRows.rows.length || wizardRows.rows.length
                : drafts.get(id)?.jik.length || drafts.get(id)?.wizard.length;
            const removalMessage = 'Keluarkan tempat bertugas daripada Rumusan? Draf tempat bertugas kekal disimpan.';
            if (hasEntries && !window.confirm(removalMessage)) return;
            included.delete(id);
            renderWorkplaces();
            pickerToggle.focus();
        });
        workplace.addEventListener('change', () => switchWorkplace(workplace.value));
        renderWorkplaces();
        const first = current;
        for (const [id, saved] of Object.entries(savedDraft?.workplaces ?? {})) {
            switchWorkplace(id);
            restoreDraft(saved);
        }
        switchWorkplace(first);
    } else if (savedDraft?.workplaces.default) {
        restoreDraft(savedDraft.workplaces.default);
    } else {
        addJik();
    }
    updateIncompleteRows();
    updateSummary();

    let previousSnapshot = captureDraft();
    function checkForEdits() {
        if (!ownsEditorLock || leaving || document.hidden) return;
        const snapshot = captureDraft();
        if (snapshot === previousSnapshot) return;
        previousSnapshot = snapshot;
        queueSave();
    }
    for (const type of ['input', 'change', 'submit']) {
        preview.addEventListener(type, () => queueMicrotask(checkForEdits));
    }
    preview.addEventListener('click', event => {
        if (event.target.closest('[data-jik-add], [data-jik-remove], [data-other-add], [data-other-remove], [data-include-workplace], [data-exclude-workplace]')) {
            queueMicrotask(checkForEdits);
        }
    });
    showSaveStatus(revision ? 'saved' : 'empty', revision ? 'Draf disimpan.' : 'Tiada draf disimpan.');
    saveRetry.addEventListener('click', saveDraft);

    const lockNotice = preview.querySelector('[data-editor-lock]');
    const reloadButton = preview.querySelector('[data-editor-reload]');
    const editingSections = workplaceField ? [...panels, workplaceField] : panels;
    let releaseEditorLock;

    function setEditing(enabled) {
        for (const section of editingSections) section.inert = !enabled;
    }

    function showLocked(message, reload = false) {
        setEditing(false);
        lockNotice.hidden = false;
        lockNotice.textContent = message;
        reloadButton.hidden = !reload;
    }

    reloadButton.addEventListener('click', () => window.location.reload());

    async function openEditor() {
        if (!navigator.locks) {
            showLocked('Pelayar ini tidak menyokong penyuntingan draf yang selamat.');
            return;
        }

        const lockKey = 'abm-payroll-editor:' + preview.dataset.editorAccount + ':' + preview.dataset.saveUrl;
        try {
            await navigator.locks.request(lockKey, { ifAvailable: true }, async lock => {
                if (leaving) return;
                if (!lock) {
                    showLocked('Draf ini sedang disunting di tab lain. Tutup tab tersebut, kemudian muat semula untuk menyunting di sini.', true);
                    return;
                }

                ownsEditorLock = true;
                lockNotice.hidden = true;
                setEditing(!document.hidden);
                await new Promise(resolve => { releaseEditorLock = resolve; });
                ownsEditorLock = false;
            });
        } catch {
            showLocked('Akses penyuntingan tidak dapat disahkan. Muat semula untuk mencuba lagi.', true);
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (!ownsEditorLock || leaving) return;
        setEditing(!document.hidden);
        if (!document.hidden && pending) saveDraft();
    });

    window.addEventListener('pagehide', () => {
        leaving = true;
        setEditing(false);
        clearTimeout(timer);
        releaseEditorLock?.();
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) window.location.reload();
    });

    if (preview.dataset.initialTab === 'jik') selectTab(1);
    openEditor();
    window.addEventListener('beforeunload', event => {
        if (!pending && !saving) return;
        event.preventDefault();
        event.returnValue = '';
    });
})();
