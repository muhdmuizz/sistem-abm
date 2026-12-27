/* Scoped manual-save protocol. Never store financial drafts in localStorage. */
(() => {
    const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
    const format = (value, labels) => {
        if (value === null || value === undefined || value === '') return '—';
        if (Array.isArray(value)) return value.map((item, i) => (i + 1) + '. ' + format(item, labels)).join('\n');
        if (typeof value === 'object') return Object.entries(value).filter(([k]) => k !== 'id')
            .map(([k, v]) => (labels[k] || k) + ': ' + format(v, labels)).join('\n');
        return String(value);
    };
    const create = (form, rows, payloadRow, columns, changed) => {
        const context = form.dataset.draftContext;
        const enabled = !!context;
        const originals = new Map();
        const forgotten = new Set();
        // One identifier for this unacknowledged page mutation. It must never
        // change merely because a response was lost or a user edits the draft.
        const operation = enabled ? crypto.randomUUID() : null;
        const panel = form.querySelector('[data-draft-conflicts]');
        const labels = Object.fromEntries(columns.map(c => [c.key, c.label]));
        Object.assign(labels, {komponen:'Komponen',tempat_bertugas_id:'Tempat Bertugas',tujuan:'Tujuan',tarikh_mula:'Tarikh Mula',tarikh_tamat:'Tarikh Tamat'});
        const snapshot = () => {
            for (const r of rows) if (r.butiran_id) originals.set(String(r.butiran_id), JSON.stringify(payloadRow(r)));
        };
        const include = r => !forgotten.has(r) && (!enabled || !r.butiran_id ||
            originals.get(String(r.butiran_id)) !== JSON.stringify(payloadRow(r)));
        const envelope = payload => {
            // A previous successful-save flash must not look like confirmation of this attempt.
            document.querySelector('.notice.success[role=status]')?.setAttribute('hidden','');
            return enabled ? {...payload, draft_context:context, operation_id:operation} : payload;
        };
        const clear = () => { if (panel) {panel.hidden=true;panel.replaceChildren();} };
        const node = (tag, text, cls) => {
            const el = document.createElement(tag);
            if (text !== undefined) el.textContent = text;
            if (cls) el.className = cls;
            return el;
        };
        const button = (label, icon) => {
            const b = node('button', undefined, 'button '+(icon==='cancel'?'caution':'info-action'));
            b.type = 'button';
            const svg = document.querySelector('#draft-conflict-icons')?.content.querySelector('[data-draft-icon="'+icon+'"]');
            if (svg) b.append(svg.cloneNode(true));
            b.append(node('span',label));
            return b;
        };
        const conflicts = items => {
            if (!enabled || !panel || !Array.isArray(items) || !items.length) return;
            panel.replaceChildren(); panel.hidden=false;
            panel.append(node('h2','Semak konflik Butiran'),node('p','Tiada perubahan daripada percubaan ini disimpan. Bandingkan nilai dalam sistem dan pindaan anda. Sahkan pilihan bagi setiap Butiran sebelum menyimpan semula.'));
            for (const conflict of items) {
                const row = rows.find(r => String(r.butiran_id) === String(conflict.butiran_id));
                if (!row) continue;
                const section=node('section',undefined,'draft-conflict-entry');
                section.append(node('h3','Butiran #'+conflict.butiran_id));
                if (conflict.unavailable) {
                    section.append(node('p','Butiran tidak lagi tersedia dalam skop semasa. Pindaan anda masih dikekalkan di sini.'));
                }
                const mine=payloadRow(row);
                const saved=conflict.saved||{};
                const fields=Object.keys(mine).filter(k=>!['butiran_id','semakan_butiran','program_choice'].includes(k));
                const wrap=node('div',undefined,'draft-conflict-scroll');
                const table=node('table',undefined,'draft-conflict-table');
                const head=node('thead'), tr=node('tr');
                for (const label of ['Medan', 'Nilai tersimpan', 'Pindaan anda']) {const th=node('th',label); th.scope='col';tr.append(th);}
                head.append(tr); const body=node('tbody');
                for (const k of fields) {
                    const current=k==='tempat_bertugas_id' ? conflict.tempat_bertugas ?? conflict.tempat_bertugas_id : saved[k];
                    const proposed=k==='tempat_bertugas_id' ? row.tempat_bertugas ?? mine[k] : mine[k];
                    if (!conflict.unavailable && (same(current,proposed) || ((current===null || typeof current!=='object') && (proposed===null || typeof proposed!=='object') && String(current??'')===String(proposed??'')))) continue;
                    const line=node('tr'),h=node('th',labels[k]||k);h.scope='row';line.append(h,node('td',conflict.unavailable?'—':format(current,labels)),node('td',format(proposed,labels)));body.append(line);
                }
                table.append(head,body);wrap.append(table);section.append(wrap);
                if (row.deleted) section.append(node('p','Tindakan anda: padam Butiran ini.'));
                const actions=node('div',undefined,'grid-save');
                const skip=button('Abaikan pindaan Butiran ini','cancel');
                skip.addEventListener('click',()=>{
                    if(!window.confirm('Abaikan pindaan pada Butiran ini? Butiran lain kekal dalam draf anda.'))return;
                    forgotten.add(row);row.deleted=false;
                    // Avoid allowing a discarded stale row to be modified invisibly
                    // during the next submission; it is refreshed on successful save.
                    row.editable=false;section.remove();changed();
                    if(!panel.querySelector('.draft-conflict-entry'))clear();
                });
                actions.append(skip);
                if (!conflict.unavailable) {
                    const use=button('Kekalkan pindaan saya','accept');
                    use.addEventListener('click',()=>{
                        if(!window.confirm('Gunakan pindaan anda menggantikan nilai tersimpan yang dipaparkan? Simpan Draf masih diperlukan.'))return;
                        row.semakan_butiran=conflict.semakan_butiran;
                        section.remove();changed();
                        if(!panel.querySelector('.draft-conflict-entry'))clear();
                    });
                    actions.append(use);
                }
                section.append(actions); panel.append(section);
            }
            // Focus the first actionable group without losing unsaved inputs.
            panel.tabIndex=-1;panel.focus();
        };
        const unresolved = () => !!panel?.querySelector('.draft-conflict-entry');
        return {enabled,snapshot,include,envelope,conflicts,clear,unresolved};
    };
    globalThis.AbmDraft = {create};
})();
