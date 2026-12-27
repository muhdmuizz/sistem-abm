(() => {
 const form=document.querySelector('[data-pakej-grid]');if(!form)return;
 const container=form.querySelector('[data-activities]'),error=form.querySelector('[data-pakej-error]'),status=form.querySelector('[data-pakej-status]');
 const groups=JSON.parse(form.dataset.records),places=JSON.parse(form.dataset.places),references=JSON.parse(form.dataset.references),editable=form.dataset.editable==='yes',money=globalThis.AbmMoney;
 const programs=JSON.parse(form.dataset.programChoices||'[]'),scopedProgram=form.dataset.programId;
 function applyProgram(g,id){const p=programs.find(x=>String(x.id)===String(id));if(!p)return;g.program_choice=p.id;g.tempat_bertugas_id=p.place;g.tempat_bertugas=places.find(x=>String(x.id)===String(p.place))?.nama;g.tujuan=p.tujuan;g.tarikh_mula=p.tarikh_mula;g.tarikh_tamat=p.tarikh_tamat;}
 const shared=['tempat_bertugas_id','tujuan','tarikh_mula','tarikh_tamat'],allColumns=JSON.parse(form.dataset.columns),selector=form.dataset.referenceSelector,childSelector=form.dataset.referenceChildSelector,kindLabel=form.dataset.groupLabel,totalLabel=form.dataset.totalLabel;
 const componentColumns=allColumns.filter(c=>!shared.includes(c.key)&&c.key!=='tempoh');
 const inputColumns=componentColumns.filter(c=>c.type!=='output'),fields=inputColumns.map(c=>c.key);
 const reference=c=>{const group=references[c[selector]],ref=childSelector?group?.[c[childSelector]]:group;if(!ref?.ratesByGrade)return ref;const grades=inputColumns.find(col=>col.key==='gred')?.valuesByParent?.[c.jawatan]||[];return {...ref,...(grades.includes(c.gred)?ref.ratesByGrade[c.gred]:{})};};
 const active=(c,col)=>!col.activeWhenReference||!!reference(c)?.[col.activeWhenReference],fixed=(c,col)=>col.mixed&&reference(c)?.mode==='FIXED_REFERENCE';
 let next=0,submitting=false;
 groups.forEach((g,i)=>{g.key=++next;g.open=i===0;g.removed=[];});
 const plain=v=>v===null||v===undefined?'':String(v),identity=g=>g.butiran_id?'#'+g.butiran_id:'Baharu '+g.key;
 const isMeal=c=>kindLabel==='Pakej'?c.kategori1==='Makan Minum':String(c.kategori2||'').startsWith('Makan Minum (');
 function setField(g,c,key,value){
  const inherited=kindLabel==='Pakej'&&g.program_choice&&key==='kategori1'&&isMeal(c);
  c[key]=value;
  if(inherited&&!isMeal(c))c.bil_unit=null;
 }
 const numericGrade=value=>plain(value)==='VU7'?'VU7':plain(value).match(/^[A-Z]+([1-9]|1[0-5])$/)?.[1]??plain(value);
 const preserveName=(c,col)=>col.key==='nama'&&reference(c)?.numericGrade;
 function chooseSpeakerGrade(c, previous=null){
  if(!reference(c)?.numericGrade)return;
  const column=inputColumns.find(col=>col.key==='gred');
  const choices=(column?.valuesByParent?.[c.jawatan]||[]).filter(g=>(!column.activeValuesByParent||column.activeValuesByParent[c.jawatan]?.includes(g))&&reference(c)?.ratesByGrade?.[g]);
  if(choices.includes(c.gred))return;
  const matching=previous?choices.filter(g=>numericGrade(g)===numericGrade(previous)):[];
  c.gred=matching.length===1?matching[0]:choices.length===1?choices[0]:null;
 }
 const blank=()=>({id:crypto.randomUUID(),...Object.fromEntries(fields.map(key=>[key,null]))});
 function dirty(){if(status)status.textContent='Perubahan belum disimpan.';form.dispatchEvent(new Event('input',{bubbles:true}));}
 function decimalParts(value){if(!/^-?\d+(\.\d+)?$/.test(plain(value)))return null;const [whole,fraction='']=value.split('.');return [BigInt(whole+fraction),fraction.length];}
 function decimalText(integer,scale){const negative=integer<0n;let text=(negative?-integer:integer).toString();if(scale){text=text.padStart(scale+1,'0');text=text.slice(0,-scale)+'.'+text.slice(-scale);text=text.replace(/0+$/,'').replace(/\.$/,'');}return (negative?'-':'')+text;}
 function amount(c){const ref=reference(c),formula=componentColumns.find(col=>col.key==='preview').formula;if(!ref)return null;
  if(formula.requiresPersonnel&&ref.personnel&&(!(ref.nameRequired===false?['jawatan','gred']:['nama','jawatan','gred']).every(key=>plain(c[key]).trim()!=='')||!(inputColumns.find(col=>col.key==='gred')?.valuesByParent?.[c.jawatan]||[]).includes(c.gred)))return null;
  const parts=formula.inputs.map(key=>decimalParts(key==='kadar'&&ref.mode==='FIXED_REFERENCE'?ref.kadar:c[key]));if(parts.some(p=>!p))return null;return decimalText(parts.reduce((a,p)=>a*p[0],1n),parts.reduce((a,p)=>a+p[1],0));}
 function subtotal(g){if(!g.komponen?.length)return null;const values=g.komponen.map(amount);if(values.some(v=>v===null))return null;const parts=values.map(decimalParts),scale=Math.max(...parts.map(p=>p[1]));return decimalText(parts.reduce((a,p)=>a+p[0]*10n**BigInt(scale-p[1]),0n),scale);}
 function exact(cell,value){cell.querySelector('.money-exact')?.remove();if(!money.precise(value))return;const detail=document.createElement('details');detail.className='money-exact';const summary=document.createElement('summary');summary.textContent='Nilai tepat';const text=document.createElement('span');text.textContent=value;detail.append(summary,text);cell.append(detail);}
 function output(el,value){el.dataset.exact=plain(value);el.textContent=money.format(value);exact(el.parentElement,value);}
 function summary(g,section){
  section.querySelector('[data-title]').textContent=g.tujuan||'Aktiviti Baharu';
  section.querySelector('[data-meta]').textContent=identity(g)+' · '+(g.komponen?.length||0)+' komponen';
  section.querySelector('[data-summary-total]').textContent='RM '+money.format(subtotal(g));
  const total=section.querySelector('[data-subtotal]');
  if(total)output(total,subtotal(g));
  const days=section.querySelector('[data-calendar-days]');
  if(days)days.textContent=globalThis.AbmCalendarDuration.format(globalThis.AbmCalendarDuration.parts(g.tarikh_mula,g.tarikh_tamat));
  for(const action of section.querySelectorAll('[data-copy-action]')){
   action.title=action.dataset.copyAction+' — '+(g.tujuan||identity(g));
   action.setAttribute('aria-label',action.title);
  }
 }
 function button(text,action,danger=false){
  const b=document.createElement('button');
  b.type='button';
  b.className='button'+(danger?' caution':(text==='Batal Padam Komponen'?' positive-action':' info-action'));
  const copyIcons={'Salin Aktiviti':'copy-activity','Salin Komponen Dipilih':'copy-component'};
  const key=danger?'delete':text.startsWith('Batal')?'undo':copyIcons[text]??'add';
  const icon=document.querySelector('#pakej-action-icons')?.content.querySelector('[data-action-icon="'+key+'"]');
  if(icon)b.append(icon.cloneNode(true));
  const label=document.createElement('span');
  label.className='action-label';
  label.textContent=text;
  if(key==='add'||copyIcons[text]){
   label.dataset.compact='';
   b.title=text;
   if(copyIcons[text])b.dataset.copyAction=text;
  }
  b.append(label);
  b.addEventListener('click',action);
  return b;
 }
 function render(){
  container.replaceChildren();
  for(const g of groups.filter(g=>!g.deleted)){
   const selectedProgram=programs.find(p=>String(p.id)===String(g.program_choice));
   if(selectedProgram)for(const c of g.komponen||[])if(isMeal(c))c.bil_unit=selectedProgram.meal_count;
   const section=document.createElement('details');section.className='pakej-activity';section.dataset.activity=g.key;section.open=!!g.open;
   section.innerHTML='<summary><span class="pakej-title"><span data-title></span><span class="small pakej-meta" data-meta></span></span><span class="pakej-total" data-summary-total></span></summary><div data-content></div>';
   section.addEventListener('toggle',()=>g.open=section.open);const content=section.querySelector('[data-content]');
   const canEdit=editable&&g.editable;
   if(!g.compatible){const p=document.createElement('p');p.className='notice';p.textContent='Rekod memerlukan penyesuaian sebelum dipinda.';content.append(p);summary(g,section);container.append(section);continue;}
   const sharedBox=document.createElement('div');sharedBox.className='pakej-shared';
   for(const [key,label,type] of [['tempat_bertugas_id','Tempat Bertugas','select'],['tujuan','Nama Program/ Aktiviti','text'],['tarikh_mula','Tarikh Mula','date'],['tarikh_tamat','Tarikh Tamat','date']]){
    const wrap=document.createElement('label');
    if(kindLabel==='Umum'){
     const heading=document.createElement('span');heading.className='pakej-metadata-label';heading.textContent=label;wrap.append(heading);
    }else wrap.textContent=label;
    let input;
    if(canEdit&&key==='tujuan'&&!g.butiran_id&&!g.program_choice&&programs.length){const pick=document.createElement('select');pick.setAttribute('aria-label','Pilih Program/ Aktiviti');for(const p of [{id:'',nama:'Tujuan biasa / pilih Program'},...programs]){const o=document.createElement('option');o.value=p.id;o.textContent=p.nama||('Program #'+p.id);pick.append(o);}pick.addEventListener('change',()=>{if(pick.value){applyProgram(g,pick.value);render();dirty();}});wrap.append(pick);}
    if(canEdit&&!g.program_choice){input=document.createElement(type==='select'?'select':'input');input.dataset.shared=key;input.setAttribute('aria-label',label+' '+identity(g));
     if(type==='select'){const choices=[{id:'',nama:'Pilih Tempat Bertugas'},...places];choices.forEach(p=>{const o=document.createElement('option');o.value=p.id;o.textContent=p.nama;input.append(o);});}
     else{input.type=type;if(type==='date'){input.min=form.dataset.year+'-01-01';input.max=form.dataset.year+'-12-31';}else input.maxLength=500;}
     input.value=plain(g[key]);input.addEventListener(type==='select'?'change':'input',()=>{g[key]=input.value;summary(g,section);dirty();});
    }else{input=document.createElement('span');input.className='pakej-metadata-value';input.textContent=key==='tempat_bertugas_id'?g.tempat_bertugas:type==='date'&&g[key]?g[key].split('-').reverse().join('/'):plain(g[key])||'—';}
    wrap.append(input);sharedBox.append(wrap);
   }
   const calendar=document.createElement('p');calendar.className='small pakej-date-duration';calendar.innerHTML=kindLabel==='Umum'
    ? '<span class="pakej-metadata-label">Tempoh Kalendar</span><output data-calendar-days></output>'
    : 'Tempoh Kalendar: <output data-calendar-days></output>';sharedBox.append(calendar);content.append(sharedBox);
   const componentBox=document.createElement('div');componentBox.className='pakej-components';
   componentBox.innerHTML='<div class="anggaran-grid-scroll" tabindex="0" role="region"><table class="anggaran-grid"><caption class="sr-only"></caption><colgroup></colgroup><thead><tr><th scope="col"><input type="checkbox" data-select-all="[data-component-select]" aria-label="Pilih semua komponen" disabled></th></tr></thead><tbody></tbody></table></div>';
   componentBox.querySelector('[role=region]').setAttribute('aria-label','Komponen '+kindLabel+' boleh ditatal mendatar');
   componentBox.querySelector('caption').textContent='Komponen aktiviti '+kindLabel;
   const table=componentBox.querySelector('table'),colgroup=table.querySelector('colgroup'),header=table.querySelector('thead tr');
   for(const width of [80,...componentColumns.map(c=>c.width)]){const col=document.createElement('col');col.style.width=width+'px';colgroup.append(col);}
   table.style.minWidth=(80+componentColumns.reduce((sum,c)=>sum+c.width,0))+'px';
   componentColumns.forEach(column=>{const th=document.createElement('th');th.textContent=column.key==='kategori1'&&!childSelector?'Komponen':column.label;if(column.numeric||column.type==='decimal')th.className='grid-numeric';header.append(th);});
   const tbody=componentBox.querySelector('tbody');
   const legacyUmum=kindLabel==='Umum'&&!g.program_choice;
   const canCopyComponent=c=>kindLabel!=='Umum'||!['Dobi','Bayaran Yuran'].includes(c.kategori2);
   g.komponen.forEach((c,index)=>{
    const tr=document.createElement('tr');tr.dataset.component=c.id;
    for(let i=0;i<componentColumns.length+1;i++)tr.append(document.createElement('td'));
    const cells=tr.children;
    if(canEdit){const check=document.createElement('input');check.type='checkbox';check.checked=!!c.selected;check.setAttribute('aria-label','Pilih komponen '+(index+1)+' '+identity(g));check.dataset.componentSelect='';check.addEventListener('input',event=>event.stopPropagation());check.addEventListener('change',()=>c.selected=check.checked);cells[0].append(check);}else cells[0].textContent='—';
    for(const column of componentColumns){
     const cell=cells[componentColumns.indexOf(column)+1],key=column.key,ref=reference(c);
     if(column.numeric||column.type==='decimal')cell.className='grid-numeric';
     if(column.type==='output'){const el=document.createElement('output');el.dataset.output=key;if(key==='preview')el.dataset.componentAmount='';cell.append(el);continue;}
     if(!active(c,column)){cell.textContent='Tidak berkenaan';continue;}
     const inheritedMeal=g.program_choice&&key==='bil_unit'&&isMeal(c);
     if(canEdit&&!(legacyUmum&&(key===selector||key===childSelector))&&!inheritedMeal){
      const input=document.createElement(column.type==='select'?'select':'input');input.dataset.field=key;input.setAttribute('aria-label',(ref?.[column.labelReference]||column.label)+' komponen '+(index+1)+' '+identity(g));
      if(column.type==='select'){
       const choices=column.valuesByParent?(column.valuesByParent[c[column.dependsOn]]||[]):column.dependsOn?Object.keys(references[c[column.dependsOn]]||{}).filter(v=>v!==''):column.options==='values'?column.values:Object.keys(references);
       const set=column.referenceOptionSets?.find(s=>Object.entries(s.parents).every(([name,value])=>plain(c[name])===value));
       for(const value of ['',...choices]){if(value&&set&&!set.active.includes(value)&&!(set.proposals&&value.startsWith('cadangan:'))&&!(g.butiran_id&&value===c[key]))continue;if(kindLabel==='Umum'&&(g.program_choice||scopedProgram)&&key===childSelector&&['Dobi','Bayaran Yuran'].includes(value)&&c[key]!==value)continue;if(value&&column.activeValues&&!column.activeValues.includes(value)&&value!==c[key])continue;if(value&&column.activeValuesByParent&&!(column.activeValuesByParent[c[column.dependsOn]]||[]).includes(value)&&value!==c[key])continue;const option=document.createElement('option');option.value=value;option.textContent=column.numericWhenReference&&ref?.[column.numericWhenReference]?(value?numericGrade(value):c.jawatan?'Pilih Gred':'Pilih Jawatan dahulu'):(set?.labels?.[value]||column.optionLabelsByParent?.[c[column.dependsOn]]?.[value]||column.optionLabels?.[value]||(key===childSelector?references[c[column.dependsOn]]?.[value]?.label:null)||value||'Pilih '+column.label);input.append(option);}
       input.disabled=!!column.dependsOn&&(!choices.length||(key==='gred'&&input.options.length<=1));
       if(plain(c[key])&&(!set||set.active.includes(c[key])||g.butiran_id)&&!Array.from(input.options).some(o=>o.value===plain(c[key]))){const option=document.createElement('option');option.value=c[key];option.textContent=column.numericWhenReference&&ref?.[column.numericWhenReference]?numericGrade(c[key]):c[key];input.append(option);}
      }else{input.type='text';if(column.type==='decimal')input.inputMode='decimal';input.maxLength=column.maxLength??(column.money?180:128);}
      const value=fixed(c,column)?ref.kadar:c[key];input.value=column.money?(plain(value)===''?'':money.format(value)):plain(value);
      if(fixed(c,column)){input.readOnly=true;input.dataset.fixedRate='';}
      if(column.money){input.addEventListener('focus',()=>{if(!input.readOnly)input.value=plain(c[key]);});input.addEventListener('blur',()=>{if(!input.readOnly){input.value=plain(c[key])===''?'':money.format(c[key]);exact(cell,c[key]);}});exact(cell,value);}
      input.addEventListener(column.type==='select'?'change':'input',()=>{
       if(!input.isConnected||input.readOnly)return;const previousGrade=c.gred;setField(g,c,key,column.money?(money.normalise(input.value)??input.value):input.value);
       if(column.type==='select'){
        for(const dependent of inputColumns)if(dependent.dependsOn===key)c[dependent.key]=null;
        if(key===selector||key===childSelector)inputColumns.filter(col=>col.mixed).forEach(col=>c[col.key]=null);
        inputColumns.filter(col=>!active(c,col)&&(!preserveName(c,col)||key===selector||key===childSelector)).forEach(col=>c[col.key]=null);if(key==='jawatan')chooseSpeakerGrade(c,previousGrade);g.open=section.open;render();dirty();
        container.querySelector('[data-activity="'+g.key+'"] [data-component="'+c.id+'"] [data-field="'+key+'"]')?.focus();
       }else{update();dirty();}
      });cell.prepend(input);
     }else{const value=fixed(c,column)?ref.kadar:c[key];const span=document.createElement('span');span.textContent=column.money?money.format(value):(column.numericWhenReference&&ref?.[column.numericWhenReference]?numericGrade(value):plain(value))||'—';if(inheritedMeal)span.dataset.programmeMealQuantity='';cell.append(span);if(column.money)exact(cell,value);}
     if(column.hintReference){const hint=document.createElement('p');hint.className='small';hint.textContent=plain(ref?.[column.hintReference]);hint.id='group-hint-'+g.key+'-'+c.id+'-'+key;hint.dataset.referenceHint='';if(key==='kadar')hint.dataset.basis='';if(key==='bil_hari')hint.dataset.chargeLabel='';cell.append(hint);cell.querySelector('[data-field]')?.setAttribute('aria-describedby',hint.id);}
    }
    function update(){const ref=reference(c);for(const column of componentColumns.filter(col=>col.type==='output')){const el=tr.querySelector('[data-output="'+column.key+'"]');const value=column.key==='preview'?amount(c):column.value??ref?.[column.reference];if(column.money)output(el,value);else el.textContent=value??'—';}summary(g,section);}
    tbody.append(tr);update();
   });
   if(!g.komponen.length){const tr=document.createElement('tr'),td=document.createElement('td');td.colSpan=componentColumns.length+1;td.textContent='Tiada komponen.';td.className='empty-state';tr.append(td);tbody.append(tr);}
   if(canEdit){
    const actions=document.createElement('div');actions.className='pakej-actions';
    if(!legacyUmum){
     actions.append(button('Tambah Komponen',()=>{g.komponen.push(blank());g.open=true;render();container.querySelector('[data-activity="'+g.key+'"] tbody tr:last-child select')?.focus();dirty();}));
     if(g.komponen.every(canCopyComponent))actions.append(button('Salin Komponen Dipilih',()=>{const copies=g.komponen.filter(c=>c.selected).map(c=>({...c,id:crypto.randomUUID(),selected:false}));g.komponen.forEach(c=>c.selected=false);g.komponen.push(...copies);render();if(copies.length)dirty();}));
    }
    actions.append(button('Padam Komponen Dipilih',()=>{g.removed.push(...g.komponen.map((c,i)=>({c,i})).filter(({c})=>c.selected));g.komponen=g.komponen.filter(c=>!c.selected);render();dirty();},true));
    if(g.removed.length)actions.append(button('Batal Padam Komponen',()=>{for(const {c,i} of [...g.removed].reverse()){c.selected=false;g.komponen.splice(i,0,c);}g.removed=[];render();dirty();}));componentBox.append(actions);
    const help=document.createElement('p');help.className='small pakej-component-help';help.textContent='Tampal lajur input: '+inputColumns.map(c=>c.label).join(', ')+'.'+(!childSelector?' Tarikh tidak menetapkan malam atau hari bercaj.':'');componentBox.append(help);
    if(!legacyUmum)tbody.addEventListener('paste',event=>{
     const input=event.target.closest('[data-field]'),text=event.clipboardData?.getData('text/plain');if(!input||!text||!/[\t\n]/.test(text))return;
     const data=text.trimEnd().split(/\r?\n/).map(line=>line.split('\t')),start=fields.indexOf(input.dataset.field),first=g.komponen.findIndex(c=>c.id===input.closest('tr').dataset.component);
     event.preventDefault();if(data.some(line=>line.length+start>fields.length)){error.hidden=false;error.textContent='Tampal lajur input komponen sahaja.';return;}
     data.forEach((line,i)=>{const c=g.komponen[first+i]||blank();if(!g.komponen[first+i])g.komponen.push(c);line.forEach((value,j)=>{const name=fields[start+j];setField(g,c,name,name==='kadar'?(money.normalise(value)??value):value);});inputColumns.filter(col=>fixed(c,col)||(!active(c,col)&&!preserveName(c,col))).forEach(col=>c[col.key]=null);chooseSpeakerGrade(c,c.gred);});render();dirty();
    });
   }
   const footer=document.createElement('div');footer.className='pakej-actions';
   if(canEdit){
    if(!legacyUmum&&g.komponen.every(canCopyComponent))footer.append(button('Salin Aktiviti',()=>{const copy={...g,key:++next,komponen:g.komponen.map(c=>({...c,id:crypto.randomUUID(),selected:false})),removed:[],open:true};delete copy.butiran_id;delete copy.semakan_butiran;delete copy.program_slot;groups.push(copy);render();dirty();}));
    footer.append(button('Padam Aktiviti',()=>{g.deleted=true;render();dirty();},true));
   }
   const total=document.createElement('div');total.className='pakej-total';const label=document.createElement('span');label.textContent=totalLabel+' ';const value=document.createElement('output');value.dataset.subtotal='';value.setAttribute('aria-live','polite');total.append(label,value);footer.append(total);componentBox.append(footer);content.append(componentBox);summary(g,section);container.append(section);
  }
  form.querySelector('[data-pakej-empty]').hidden=groups.some(g=>!g.deleted);const undo=form.querySelector('[data-undo-activity]');if(undo)undo.hidden=!groups.some(g=>g.deleted);
 }
 form.querySelector('[data-add-activity]')?.addEventListener('click',()=>{const g={key:++next,editable:true,compatible:true,open:true,komponen:[],removed:[],tujuan:null,tarikh_mula:null,tarikh_tamat:null,tempat_bertugas_id:places.length===1?places[0].id:null};if(scopedProgram)applyProgram(g,scopedProgram);groups.push(g);render();dirty();container.lastElementChild.querySelector('[data-shared=tujuan]')?.focus();});
 form.querySelector('[data-undo-activity]')?.addEventListener('click',()=>{groups.forEach(g=>g.deleted=false);render();dirty();});
 function resetSubmit(){delete form.dataset.submitting;form.querySelectorAll('button[type=submit]').forEach(b=>{b.disabled=false;b.removeAttribute('aria-busy');});}
 function hasInput(g){return shared.some(k=>k!=='tempat_bertugas_id'&&plain(g[k])!=='')||g.komponen.some(c=>fields.some(k=>plain(c[k])!==''));}
 const rowPayload=g=>({...g.program_choice?{program_choice:g.program_choice}:{},...g.butiran_id?{butiran_id:g.butiran_id,semakan_butiran:g.semakan_butiran}:{},...Object.fromEntries(shared.map(k=>[k,plain(g[k])===''?null:String(g[k])])),komponen:g.komponen.map(c=>({id:c.id,...Object.fromEntries(fields.map(k=>[k,(!active(c,inputColumns.find(col=>col.key===k))&&!preserveName(c,inputColumns.find(col=>col.key===k)))||fixed(c,inputColumns.find(col=>col.key===k))||plain(c[k])===''?null:String(c[k])]))}))});
 const draft=globalThis.AbmDraft.create(form,groups,rowPayload,allColumns,()=>{render();dirty();});
 form.addEventListener('submit',async event=>{
  event.preventDefault();if(submitting)return;
  if(draft.unresolved()){resetSubmit();dirty();return;}
  error.hidden=true;error.textContent='';form.querySelectorAll('.grid-cell-error').forEach(el=>el.remove());form.querySelectorAll('[aria-invalid]').forEach(el=>{el.removeAttribute('aria-invalid');const ids=(el.getAttribute('aria-describedby')||'').split(' ').filter(id=>id&&!id.startsWith('pakej-error-'));if(ids.length)el.setAttribute('aria-describedby',ids.join(' '));else el.removeAttribute('aria-describedby');});
  const retained=groups.filter(g=>g.editable&&!g.deleted&&draft.include(g)&&(g.butiran_id||g.program_choice||hasInput(g))),deleted=groups.filter(g=>g.deleted&&g.butiran_id&&g.editable);
  if(!retained.length&&!deleted.length){if(status)status.textContent='Tiada perubahan untuk disimpan.';resetSubmit();return;}
  if(deleted.length&&!window.confirm('Padam '+deleted.length+' aktiviti tersimpan bersama komponennya dan simpan perubahan lain?')){resetSubmit();dirty();return;}
  const payload={semakan_bidaan:form.dataset.bidRevision,semakan_anggaran:form.dataset.estimateRevision,reason:form.querySelector('[name=reason]')?.value||null,
   rekod:retained.map(rowPayload),padam:deleted.map(g=>({butiran_id:g.butiran_id,semakan_butiran:g.semakan_butiran}))};
  submitting=true;form.dataset.submitting='yes';const controls=Array.from(form.querySelectorAll('button,input,select,textarea'),el=>[el,el.matches('button[type=submit]')?false:el.disabled]);controls.forEach(([el])=>el.disabled=true);if(status)status.textContent='Menyimpan draf…';
  let firstInvalid;
  try{
   const response=await fetch(form.action,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':form.querySelector('[name=_token]').value},body:JSON.stringify(draft.envelope(payload))});const data=await response.json().catch(()=>({}));
   if(response.ok&&data.url){window.location.assign(data.url);return;}
   error.hidden=false;error.textContent=response.redirected?'Sesi mungkin tamat. Salin perubahan anda sebelum log masuk semula.':response.status===409?(data.message||'Bidaan, OS atau aktiviti telah berubah. Perubahan anda dikekalkan.'):response.status===403?'Penyediaan tidak dibenarkan untuk akses semasa. Perubahan dikekalkan.':Object.values(data.errors||{}).flat().join(' ')||(response.status<500 ? data.message : null)||'Draf tidak disimpan. Cuba lagi.';
   for(const [key,messages] of Object.entries(data.errors||{})){
    const match=key.match(/(?:^|\.)rekod\.(\d+)\.(?:(?:komponen)\.(\d+)\.)?(\w+)$/);
    let target;
    if(key==='reason'||key==='editor.reason')target=form.querySelector('[name=reason]');
    if(match){
     const g=retained[Number(match[1])];if(!g)continue;
     const section=container.querySelector('[data-activity="'+g.key+'"]');if(!section)continue;section.open=true;g.open=true;
     target=match[2]!==undefined?section.querySelector('[data-component="'+g.komponen[Number(match[2])]?.id+'"] [data-field="'+match[3]+'"]'):section.querySelector('[data-shared="'+match[3]+'"]');
    }
    if(!target)continue;
    const p=document.createElement('p');p.id='pakej-error-'+key.replaceAll('.','-');p.className='grid-cell-error';p.textContent=messages.join(' ');target.setAttribute('aria-invalid','true');target.setAttribute('aria-describedby',[(target.getAttribute('aria-describedby')||''),p.id].filter(Boolean).join(' '));target.parentElement.append(p);
    firstInvalid??=target;
   }
   if(!firstInvalid)error.focus();draft.conflicts(data.conflicts);
  }catch{error.hidden=false;error.textContent='Sambungan gagal. Perubahan anda dikekalkan; cuba lagi.';error.focus();}
  submitting=false;delete form.dataset.submitting;controls.forEach(([el,disabled])=>el.disabled=disabled);resetSubmit();dirty();if(status)status.textContent='Gagal disimpan. Perubahan dikekalkan.';
  if(firstInvalid?.name==='reason')firstInvalid.closest('details').open=true;
  if(firstInvalid&&!firstInvalid.disabled)firstInvalid.focus();else if(firstInvalid)error.focus();
 });
 render();draft.snapshot();
})();
