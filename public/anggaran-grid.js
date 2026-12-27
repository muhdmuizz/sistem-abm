(() => {
 const form=document.querySelector('[data-anggaran-grid]'); if(!form)return;
 const body=form.querySelector('[data-grid-body]'),error=form.querySelector('[data-grid-error]'),status=form.querySelector('[data-grid-status]'),pasteError=form.querySelector('[data-grid-paste-error]');
 const references=JSON.parse(form.dataset.references),places=JSON.parse(form.dataset.places),editable=form.dataset.editable==='yes';
 const programs=JSON.parse(form.dataset.programChoices||'[]'), scopedProgram=form.dataset.programId, headcountDriven=form.dataset.headcountDriven==='yes', fixedCount=headcountDriven&&!!scopedProgram;
 const lockedRow=r=>headcountDriven&&!!r.program_choice;
 const rows=JSON.parse(form.dataset.records); let next=0,submitting=false;
 rows.forEach(r=>r.key=++next);
 const allColumns=JSON.parse(form.dataset.columns);
 const columns=allColumns.filter(c=>!c.hidden);
 const savedColumns=allColumns.filter(c=>c.type!=='output');
 const inputColumns=columns.filter(c=>c.type!=='output'),fieldNames=inputColumns.map(c=>c.key);
 const mystepFamily=form.dataset.mystepFamily==='yes';
 const mystepFormula=columns.find(c=>c.formula?.operation==='mystepWholeMonths')?.formula;
 const mystepDates=row=>JSON.stringify([row.tarikh_mula??'',row.tarikh_tamat??'']);
 const legacyMystepDates=new Map(mystepFormula?rows.filter(row=>row.legacy_mystep_months).map(row=>[row.key,mystepDates(row)]):[]);
 const keepMystepMonths=row=>legacyMystepDates.get(row.key)===mystepDates(row);
 const mystepMonths=row=>{
  if(!row.tarikh_mula?.endsWith('-01'))return null;
  const limits=inputColumns.find(c=>c.key==='tarikh_mula');
  if(!row.tarikh_tamat||row.tarikh_mula<limits.min||row.tarikh_tamat>limits.max)return null;
  const period=calendar.parts(row.tarikh_mula,row.tarikh_tamat);
  return period&&period.days===0?String(period.years*12+period.months):null;
 };
 const invalidMystepPeriod=row=>!keepMystepMonths(row)&&row.tarikh_mula&&row.tarikh_tamat&&mystepMonths(row)===null;
 const rentalFormula=columns.find(c=>c.formula?.operation==='wholeCalendarMonths')?.formula;
 const meterFormula=columns.find(c=>c.formula?.operation==='meterWholeMonths')?.formula;
 const rentalDuration=!!rentalFormula||!!meterFormula,sewaanUmum=!!rentalFormula?.monthlyCategory;
 const monthly=row=>!sewaanUmum||row.kategori1===rentalFormula.monthlyCategory;
 const rentalPriceInputs=row=>JSON.stringify(['kategori1','tarikh_mula','tarikh_tamat','bil_unit','kadar'].map(key=>String(row[key]??'')));
 const originalRentalPrices=new Map(sewaanUmum?rows.filter(row=>row.legacy_rental_price).map(row=>[row.key,rentalPriceInputs(row)]):[]);
 function linkedRentalDefaults(row, programme){
  if(row.historical_linked_rental)return;
  const category='Tidak Berkontrak';
  if(row.kategori1&&row.kategori1!==category){
   row.kategori2=null;row.kategori3=null;row.kadar=null;
  }
  row.kategori1=category;
  row.readonly_fields=[...new Set([...(row.readonly_fields||[]),'kategori1'])];
  const start=programme?.tarikh_mula,end=programme?.tarikh_tamat;
  const limits=inputColumns.find(column=>column.key==='tarikh_mula');
  if(!row.tarikh_mula&&!row.tarikh_tamat&&start&&end&&start<=end&&start>=limits.min&&end<=limits.max){
   row.tarikh_mula=start;row.tarikh_tamat=end;
  }
 }
 if(sewaanUmum)for(const row of rows){
  if(!row.program_choice||row.historical_linked_rental)continue;
  if(!row.kategori1)linkedRentalDefaults(row,programs.find(p=>String(p.id)===String(row.program_choice)));
  else row.readonly_fields=[...new Set([...(row.readonly_fields||[]),'kategori1'])];
 }
 const rentalInputs=row=>JSON.stringify(savedColumns.map(({key})=>String(row[key]??'')));
 const originalRentalInputs=new Map(rentalDuration?rows.map(row=>[row.key,rentalInputs(row)]):[]);
 const preservesRentalPrice=row=>originalRentalPrices.get(row.key)===rentalPriceInputs(row);
 const rentalChanged=row=>originalRentalInputs.get(row.key)!==rentalInputs(row);
 function applyProgram(row,id){
  const p=programs.find(p=>String(p.id)===String(id));if(!p)return;
  row.program_choice=p.id;row.tempat_bertugas_id=p.place;row.tempat_bertugas=places.find(x=>String(x.id)===String(p.place))?.nama;
  if(fieldNames.includes('tujuan'))row.tujuan=p.tujuan;
  row.readonly_fields=['tempat_bertugas_id','tujuan'];
  if(sewaanUmum){linkedRentalDefaults(row,p);}
  else{
   for(const k of ['tarikh_mula','tarikh_tamat'])if(fieldNames.includes(k))row[k]=p[k];
   row.readonly_fields.push('tarikh_mula','tarikh_tamat');
  }
 }
 function gradeMatches(code,row){return row.program_grade==null|| (code!=='VU7'&&Number(code.match(/^[A-Z]+([1-9]|1[0-5])$/)?.[1])===Number(row.program_grade));}
 const selector=form.dataset.referenceSelector,childSelector=form.dataset.referenceChildSelector,money=globalThis.AbmMoney;
 const reference=row=>{const group=references[row[selector]];let ref=childSelector?group?.[plain(row[childSelector])]:group;for(const c of columns.filter(c=>c.referenceLeaf))ref=ref?.[plain(row[c.key])];if(!ref?.ratesByGrade&&!ref?.ratesByJob)return ref;const grades=columns.find(c=>c.key==='gred')?.valuesByParent?.[row.jawatan]||[];return {...ref,...(grades.includes(row.gred)?(ref.ratesByJob?.[row.jawatan]?.[row.gred]||ref.ratesByGrade?.[row.gred]||{}):{})};};
 const choiceReference=(row,column)=>column.dependsOn?(column.referenceParents||[column.dependsOn]).reduce((ref,key)=>ref?.[plain(row[key])],references)?.[plain(row[column.key])]:null;
 const referenceOptionSet=(column,row)=>column.referenceOptionSets?.find(set=>Object.entries(set.parents).every(([key,value])=>plain(row?.[key])===value));
 const validReferenceOption=(column,row,value)=>{const set=referenceOptionSet(column,row);return !set||set.active.includes(value)||(set.proposals&&String(value).startsWith('cadangan:'))||(row.butiran_id&&value===plain(row[column.key]));};
 const numericGrade=value=>plain(value)==='VU7'?'VU7':plain(value).match(/^[A-Z]+([1-9]|1[0-5])$/)?.[1]??plain(value);
 const choiceLabel=(column,value,choice,row)=>row&&column.numericWhenReference&&reference(row)?.[column.numericWhenReference]?numericGrade(value):referenceOptionSet(column,row)?.labels?.[value]??column.optionLabelsByParent?.[row?.[column.dependsOn]]?.[value]??(column.optionLabels&&Object.hasOwn(column.optionLabels,value)?column.optionLabels[value]:choice?.label??plain(value));
 const active=(row,column)=>(!column.activeWhen||(Array.isArray(column.activeWhen.values)?column.activeWhen.values.includes(row[column.activeWhen.field]):row[column.activeWhen.field]===column.activeWhen.value))&&(!column.inactiveWhen||row[column.inactiveWhen.field]!==column.inactiveWhen.value)&&(!column.activeWhenReference||!!reference(row)?.[column.activeWhenReference]);
 const preserveName=(row,column)=>column.key==='nama'&&reference(row)?.numericGrade;
 function chooseSpeakerGrade(row, previous=null){
  if(!reference(row)?.numericGrade)return;
  const column=columns.find(c=>c.key==='gred');
  const choices=(column?.valuesByParent?.[row.jawatan]||[]).filter(g=>(!column.activeValuesByParent||column.activeValuesByParent[row.jawatan]?.includes(g))&&reference(row)?.ratesByGrade?.[g]);
  if(choices.includes(row.gred))return;
  const matching=previous ? choices.filter(g=>numericGrade(g)===numericGrade(previous)) : [];
  row.gred=matching.length===1?matching[0]:choices.length===1?choices[0]:null;
 }
 const fixedValue=(row,column)=>{
  if(column.fixedWhen && row[column.fixedWhen.field]===column.fixedWhen.value)return column.fixedValue;
  const ref=column.mixed?reference(row):null;
  return ref?.mode==='FIXED_REFERENCE'?ref.kadar:null;
 };
 const fixed=(row,column)=>!!column.fixedWhen&&row[column.fixedWhen.field]===column.fixedWhen.value
    || column.mixed&&reference(row)?.mode==='FIXED_REFERENCE';
 const exactHelp=(cell,value)=>{cell.querySelector('.money-exact')?.remove();if(!money.precise(plain(value)))return;const detail=document.createElement('details');detail.className='money-exact';const summary=document.createElement('summary');summary.textContent='Nilai tepat';const text=document.createElement('span');text.textContent=value;detail.append(summary,text);cell.append(detail);};
 const notice=(cell,row,name)=>{const message=row.notices?.[name];if(typeof message!=='string')return;const p=document.createElement('p');p.className='small grid-cell-notice';p.textContent=message;cell.append(p);};
 const dirty=()=>{if(status)status.textContent='Perubahan belum disimpan.';form.dispatchEvent(new Event('input',{bubbles:true}));};
 const plain=value=>value===null||value===undefined?'':String(value);
 const decimalMultiply=money.multiply,calendar=globalThis.AbmCalendarDuration;
 function overtime(value,inputs){
  let product=value;for(const input of inputs)product=decimalMultiply(product,plain(input));if(product==='—'||!value)return '—';
  const negative=product.startsWith('-'),digits=product.replace('-','').replace('.',''),scale=product.split('.')[1]?.length||0;
  const n=BigInt(digits)*100n,d=2504n*10n**BigInt(scale);let cents=n/d;if((n%d)*2n>=d)cents++;
  const raw=cents.toString().padStart(3,'0');return (negative&&cents!==0n?'-':'')+raw.slice(0,-2)+'.'+raw.slice(-2);
 }
 function option(select,value,label,group){const o=document.createElement('option');o.value=plain(value);o.textContent=label;
  if(group){let parent=[...select.children].find(el=>el.tagName==='OPTGROUP'&&el.label===group);if(!parent){parent=document.createElement('optgroup');parent.label=group;select.append(parent);}parent.append(o);}
  else select.append(o);
 }
 function lookupMessage(row, ref) {
  if (!references || typeof references !== 'object') return 'Rujukan gagal dimuatkan. Muat semula halaman.';
  const required = columns.filter(column => column.key === selector || column.key === childSelector || column.referenceLeaf);
  const missing = required.some(column => {
   if (!active(row, column) || plain(row[column.key]).trim()) return false;
   return column.key !== childSelector || !Object.hasOwn(references[row[selector]] || {}, '');
  });
  if (missing || ((ref?.ratesByGrade || ref?.ratesByJob) && (!row.jawatan || !row.gred))) {
   return 'Lengkapkan pilihan rujukan dalam rekod ini.';
  }
  return 'Tiada kadar rujukan bagi gabungan ini.';
 }
 function output(row,tr){
  const ref=reference(row),values={...row};
  for(const column of inputColumns)if(fixed(row,column))values[column.key]=fixedValue(row,column);
  for(const column of inputColumns){
   if(!active(row,column))values[column.key]=null;
   if(column.integerRange){
    const value=plain(values[column.key]),[min,max]=column.integerRange;
    if(!/^\d+$/.test(value)||Number(value)<min||Number(value)>max)values[column.key]=null;
   }
  }
  for(const column of inputColumns.filter(c=>c.hintReference||c.labelReference)){
   const cell=tr.children[columns.indexOf(column)+2],field=cell.querySelector('[data-field]');
   if(field&&column.labelReference)field.setAttribute('aria-label',(ref?.[column.labelReference]||column.label)+' '+(row.butiran_id?'Butiran #'+row.butiran_id:'baris baharu '+row.key));
   let hint=cell.querySelector('[data-reference-hint]');const text=ref?.mode==='NO_MATCH' && column.hintReference==='basis' ? lookupMessage(row,ref) : plain(ref?.[column.hintReference]);
   const hintId='grid-hint-'+row.key+'-'+column.key;
   if(!text){hint?.remove();if(field){const ids=(field.getAttribute('aria-describedby')||'').split(' ').filter(id=>id&&id!==hintId);if(ids.length)field.setAttribute('aria-describedby',ids.join(' '));else field.removeAttribute('aria-describedby');}continue;}
   if(!hint){hint=document.createElement('p');hint.className='small';hint.dataset.referenceHint='';hint.id=hintId;cell.append(hint);}hint.textContent=text;
   if(field){const ids=(field.getAttribute('aria-describedby')||'').split(' ').filter(Boolean);if(!ids.includes(hintId))ids.push(hintId);field.setAttribute('aria-describedby',ids.join(' '));}
  }
  for(const column of columns.filter(c=>c.type==='output')){
   const columnReference=column.referenceKey ? references[column.referenceKey] : ref;
   let value=column.value??columnReference?.[column.reference];
   if(column.reference==='basis'&&columnReference?.mode==='NO_MATCH'
      &&(columnReference.ratesByGrade||columnReference.ratesByJob)&&(!row.jawatan||!row.gred)){
    value=lookupMessage(row,columnReference);
   }
   if(column.formula?.operation==='inclusiveDays'){
    const day=value=>{const match=plain(value).match(/^(\d{4})-(\d{2})-(\d{2})$/);if(!match)return null;const d=new Date(0);d.setUTCHours(0,0,0,0);d.setUTCFullYear(Number(match[1]),Number(match[2])-1,Number(match[3]));return d.getUTCFullYear()===Number(match[1])&&d.getUTCMonth()===Number(match[2])-1&&d.getUTCDate()===Number(match[3])?d.getTime():null;};
    const [start,end]=column.formula.inputs.map(key=>day(row[key]));value=start!==null&&end!==null&&end>=start?String((end-start)/86400000+1):'—';
   }
   if(column.formula?.operation==='inclusiveCalendar')value=calendar.format(calendar.parts(...column.formula.inputs.map(key=>row[key])));
   if(column.formula?.operation==='mystepWholeMonths'){
    const months=mystepMonths(row),keep=keepMystepMonths(row);
    const billed=keep?row.bil_bulan:months;
    values.bil_bulan=billed??'';
    value=keep&&billed!=null&&billed!==months?'Kiraan tersimpan: '+billed+' bulan':
      invalidMystepPeriod(row)?column.formula.partialMessage:billed!=null?billed+' bulan':'—';
   }
   if(column.formula?.operation==='wholeCalendarMonths'){
    const duration=calendar.parts(...column.formula.inputs.map(key=>row[key]));
    const monthFactor=monthly(row)?(duration&&duration.days===0?String(duration.years*12+duration.months):null):(duration?'1':null);
    const saved=!rentalChanged(row)||preservesRentalPrice(row);
    values.bil_bulan=saved?row.rental_months:monthFactor;
    value=monthly(row)&&duration?.days&&!saved?(column.formula.partialMessage??'Kontrak Semasa mesti meliputi bulan kalendar penuh.'):calendar.format(duration);
    if(saved&&row.rental_months!==null&&row.rental_months!==monthFactor&&(!sewaanUmum||row.legacy_rental_price)){
     value+=' · Kiraan tersimpan: '+row.rental_months+' bulan';
    }
   }
   if(column.formula?.operation==='meterWholeMonths'){
    const duration=calendar.parts(...column.formula.inputs.map(key=>row[key]));
    const derived=duration&&duration.days===0?String(duration.years*12+duration.months):null;
    const saved=row.butiran_id&&!rentalChanged(row);
    value=saved?row.stored_meter_months:derived;
    const cell=tr.querySelector('[data-output="'+column.key+'"]').parentElement;
    cell.querySelector('[data-legacy-meter-note]')?.remove();
    if(saved&&value!==derived){
     const note=document.createElement('p');note.className='small grid-cell-notice';note.dataset.legacyMeterNote='';note.textContent='Kiraan tersimpan; tempoh semasa akan digunakan apabila butiran dipinda.';cell.append(note);
    }
   }
   if(column.formula?.operation==='multiply'){
    const keys=[...(ref?.[column.formula.inputsReference]||column.formula.inputs)];if(column.formula.factorWhenReference&&ref?.[column.formula.factorWhenReference])keys.push(column.formula.factor);const inputs=keys.map(key=>plain(values[key]));
    value=(!column.formula.requiresReference||ref)&&(!column.formula.requiresMatched||ref?.matched)&&(!column.formula.requiresPurpose||!ref?.requires_purpose||plain(row.tujuan).trim()!=='')&&(!column.formula.requiresPersonnel||!ref?.personnel||((ref?.nameRequired===false?['jawatan','gred']:['nama','jawatan','gred']).every(k=>plain(row[k]).trim()!=='')&&(columns.find(c=>c.key==='gred')?.valuesByParent?.[row.jawatan]||[]).includes(row.gred)))&&inputs.every(v=>v!=='')?inputs.reduce((a,b)=>a==='—'?'—':decimalMultiply(a,b),'1'):'—';
   }
   if(column.formula?.operation==='overtimeRate')value=ref?.median?overtime(ref.median,['12']):'—';
   if(column.formula?.operation==='overtimeAmount')value=ref?.median&&plain(row.nama).trim()!==''&&(columns.find(c=>c.key==='gred')?.valuesByParent?.[row.jawatan]||[]).includes(row.gred)&&column.formula.inputs.every(k=>plain(row[k])!=='')?overtime(ref.median,['12',...column.formula.inputs.map(k=>row[k])]):'—';
   if(!active(row,column))value='Tidak berkenaan';
   values[column.key]=value??'';
   const el=tr.querySelector('[data-output="'+column.key+'"]');el.dataset.exact=plain(value);el.textContent=column.money?money.format(value):column.formula?.operation==='inclusiveDays'&&value!=='Tidak berkenaan'?
    calendar.format(calendar.parts(...column.formula.inputs.map(key=>row[key]))):value??'—';if(column.money)exactHelp(el.parentElement,value);
   if(ref?.provisional&&column.money&&['kadar','preview'].includes(column.key)&&value!==null&&value!==undefined&&value!=='—')el.textContent+=' (Sementara)';
   if(column.reference==='kadar'&&childSelector&&!column.mixed){el.parentElement.querySelector('.rate-missing')?.remove();if(columnReference?.kadar==null && active(row,column)){const note=document.createElement('p');note.className='small rate-missing';note.textContent=lookupMessage(row,columnReference);el.parentElement.append(note);}}
  }
 }
 function render(){
  body.replaceChildren();const fragment=document.createDocumentFragment();
  for(const row of rows.filter(r=>!r.deleted)){
   const tr=document.createElement('tr');tr.dataset.key=row.key;
   for(let i=0;i<columns.length+2;i++)tr.append(document.createElement('td'));
   const cells=tr.children;
   columns.forEach((column,index)=>{if(column.numeric||column.type==='decimal')cells[index+2].classList.add('grid-numeric');});
   if(row.editable&&editable&&row.selectable!==false&&!lockedRow(row)){
    const check=document.createElement('input');check.type='checkbox';check.dataset.rowSelect='';check.checked=!!row.selected;check.setAttribute('aria-label','Pilih '+(row.butiran_id?'Butiran #'+row.butiran_id:'baris baharu '+row.key));
    check.addEventListener('input',event=>event.stopPropagation());check.addEventListener('change',event=>{row.selected=check.checked;event.stopPropagation();});cells[0].append(check);
   }else cells[0].textContent='—';
   cells[1].textContent=row.butiran_id?'#'+row.butiran_id:'Baharu';if(row.program_grade!=null){const grade=document.createElement('div');grade.className='small';grade.textContent='Gred '+row.program_grade;cells[1].append(grade);}if(row.origin_url){const a=document.createElement('a');a.href=row.origin_url;a.textContent=row.origin_label;cells[1].append(document.createElement('br'),a);}
   if(!fieldNames.includes('tujuan')&&programs.length&&editable&&row.editable&&!row.butiran_id&&!row.program_choice&&!headcountDriven){
    const pick=document.createElement('select');pick.setAttribute('aria-label','Program/ Aktiviti');option(pick,'','Pilih Program');programs.forEach(p=>option(pick,p.id,p.nama||('Program #'+p.id)));pick.addEventListener('change',()=>{if(pick.value){applyProgram(row,pick.value);render();dirty();}});cells[1].append(pick);
   }
   if(row.program_choice&&!fieldNames.includes('tujuan')){const p=programs.find(p=>String(p.id)===String(row.program_choice));if(p){const label=document.createElement('div');label.textContent=p.nama||('Program #'+p.id);cells[1].append(label);}}
   if(!row.compatible&&row.butiran_id){
    tr.className='grid-quarantine';cells[2].textContent=row.tempat_bertugas;
    cells[3].colSpan=columns.length-1;cells[3].textContent='Rekod asal dikekalkan. Penyesuaian diperlukan sebelum dipinda.';
    for(let i=columns.length+1;i>=4;i--)cells[i].remove();fragment.append(tr);continue;
   }
   inputColumns.forEach((column,index)=>{
    const name=column.key;
    const cell=cells[columns.indexOf(column)+2];
    let programmePicker;
    if(name==='tujuan'&&column.options!=='programmePurpose'&&editable&&row.editable&&!row.butiran_id&&!row.program_choice&&programs.length&&!headcountDriven){
     const pick=document.createElement('select');pick.setAttribute('aria-label','Pilih Program/ Aktiviti');option(pick,'','Tujuan biasa / pilih Program');programs.forEach(p=>option(pick,p.id,p.nama||('Program #'+p.id)));pick.addEventListener('change',()=>{if(pick.value){applyProgram(row,pick.value);render();dirty();}});
     if(sewaanUmum){pick.className='grid-programme-picker';programmePicker=pick;}else cell.append(pick);
    }
    if(!active(row,column)){cell.textContent='Tidak berkenaan';return;}
    if(!editable||!row.editable||(row.readonly_fields?.includes(name)&&!(column.options==='programmePurpose'&&!row.butiran_id&&!scopedProgram))){
     const value=fixedValue(row,column)??row[name];
     const display=name==='tempat_bertugas_id'?row.tempat_bertugas:column.money?money.format(value):column.type==='date'&&/^\d{4}-\d{2}-\d{2}$/.test(plain(value))?plain(value).split('-').reverse().join('/'):choiceLabel(column,value,choiceReference(row,column),row);
     if(sewaanUmum&&row.program_choice&&['tempat_bertugas_id','tujuan','kategori1'].includes(name)){
      const linked=document.createElement('span');linked.className='grid-linked-value';linked.dataset.linkedField=name;
      linked.textContent=display;cell.append(linked);
     }else cell.textContent=display;
     if(row.historical_linked_rental&&name==='kategori1'){
      const help=document.createElement('p');help.className='small grid-cell-notice';
      help.textContent='Rekod Berkontrak lama berpaut pada Program/ Aktiviti. Semakan diperlukan.';cell.append(help);
     }
     if(column.money)exactHelp(cell,value);notice(cell,row,name);return;
    }
    const input=document.createElement(column.type==='select'?'select':'input');input.dataset.field=name;input.id='grid-'+row.key+'-'+name;
    const label=monthly(row)&&column.monthlyLabel ? column.monthlyLabel : column.label;
    input.setAttribute('aria-label',label+' '+(row.butiran_id?'Butiran #'+row.butiran_id:'baris baharu '+row.key));
    if(column.type==='decimal'||column.type==='text'||column.type==='date'){
     input.type=column.type==='date'?'date':'text';if(column.type==='date'){input.min=column.min;input.max=column.max;}if(column.type==='decimal')input.inputMode=column.integerRange?'numeric':'decimal';
     input.maxLength=column.maxLength??(column.money?180:128);
     const value=fixedValue(row,column)??row[name];input.value=column.money?money.format(value)==='—'?'':money.format(value):plain(value);
     if(column.money){exactHelp(cell,value);input.addEventListener('focus',()=>{if(!input.readOnly)input.value=column.options==='programmePurpose'&&row.program_choice?'program:'+row.program_choice:plain(row[name]);});input.addEventListener('blur',()=>{if(!input.readOnly){input.value=plain(row[name])===''?'':money.format(row[name]);exactHelp(cell,row[name]);}});}
     if(fixed(row,column)){input.readOnly=true;input.dataset.fixedRate='';}
    }
    else{
     option(input,'',row&&column.numericWhenReference&&reference(row)?.[column.numericWhenReference]&&!row.jawatan?'Pilih Jawatan dahulu':'Pilih '+column.label);
     if(column.options==='programmePurpose'){option(input,'Operasi Pejabat','Operasi Pejabat');if(!row.butiran_id)programs.forEach(p=>option(input,'program:'+p.id,p.nama||('Program #'+p.id)));}
     else if(column.dependsOn){const branch=(column.referenceParents||[column.dependsOn]).reduce((ref,key)=>ref?.[plain(row[key])],references);const choices=column.valuesByParent?(column.valuesByParent[row[column.dependsOn]]||[]):Object.keys(branch||{}).filter(v=>v!=='');choices.filter(v=>validReferenceOption(column,row,v)&&(name!=='gred'||gradeMatches(v,row))&&(!branch?.[v]?.rejected||v===plain(row[name]))&&(!column.activeValuesByParent||(column.activeValuesByParent[row[column.dependsOn]]||[]).includes(v)||(row.butiran_id&&v===plain(row[name])))).forEach(v=>option(input,v,choiceLabel(column,v,branch?.[v],row),column.optionGroups?.[v]));input.disabled=!choices.length;if(row[column.dependsOn]&&Object.hasOwn(branch||{},'')){input.options[0].textContent='Tidak berkenaan';}}
     else if(column.options==='values')column.values.filter(v=>(!column.activeValues||column.activeValues.includes(v)||(row.butiran_id&&v===plain(row[name])))&&(name!=='jawatan'||row.program_grade==null||(columns.find(c=>c.key==='gred')?.valuesByParent?.[v]||[]).some(g=>gradeMatches(g,row)))).forEach(v=>option(input,v,choiceLabel(column,v,null,row)));
     else if(column.options==='references')Object.keys(references).filter(v=>validReferenceOption(column,row,v)&&(!(headcountDriven&&name==='tujuan'&&!row.program_choice&&v.startsWith('Program #'))||v===plain(row[name]))&&(!column.activeValues||column.activeValues.includes(v)||(row.butiran_id&&v===plain(row[name])))).forEach(v=>option(input,v,choiceLabel(column,v,null,row)));else places.forEach(p=>option(input,p.id,p.nama));
     if(validReferenceOption(column,row,plain(row[name]))&&(!column.activeValuesByParent||row.butiran_id)&&(!column.activeValues||column.activeValues.includes(plain(row[name]))||row.butiran_id)&&!column.strictValues&&(name!=='gred'||gradeMatches(plain(row[name]),row))&&plain(row[name])&&!Array.from(input.options).some(o=>o.value===plain(row[name])))option(input,row[name],choiceLabel(column,row[name]));
     input.value=plain(row[name]);
    }
    input.addEventListener(column.type==='select'?'change':'input',()=>{
     if(!input.isConnected||input.readOnly)return;if(column.options==='programmePurpose'){if(input.value.startsWith('program:')){applyProgram(row,input.value.slice(8));render();dirty();return;}delete row.program_choice;row.readonly_fields=[];row[name]='Operasi Pejabat';render();dirty();return;}const previousGrade=row.gred;row[name]=column.money?(money.normalise(input.value)??input.value):input.value;if(row.notices){delete row.notices[name];cell.querySelector('.grid-cell-notice')?.remove();}
     if(column.type==='select'&&(childSelector||column.refreshOnSelect)){
      if(name===selector&&columns.some(c=>c.key===childSelector&&c.dependsOn===selector))row[childSelector]=null;
      for(const c of inputColumns)if(c.resetOn?.includes(name))row[c.key]=null;
      if(name===selector||name===childSelector)inputColumns.filter(c=>c.mixed).forEach(c=>row[c.key]=null);
      const invalidated=new Set([name]);for(const c of inputColumns){if(c.dependsOn&&invalidated.has(c.dependsOn)){row[c.key]=null;invalidated.add(c.key);}if(!active(row,c)&&(!preserveName(row,c)||name===selector||name===childSelector))row[c.key]=null;}
      if(name==='jawatan')chooseSpeakerGrade(row,previousGrade);
      const key=row.key;render();body.querySelector('tr[data-key="'+key+'"] [data-field="'+name+'"]')?.focus();dirty();
     }else output(row,tr);
    });
    cell.append(input);
    if(programmePicker)cell.append(programmePicker);
    if(monthly(row)&&column.monthlyLabel){
     const caption=document.createElement('span');caption.className='small grid-field-context';caption.textContent=label;
     caption.setAttribute('aria-hidden','true');cell.append(caption);
    }
    notice(cell,row,name);if(column.money)exactHelp(cell,fixedValue(row,column)??row[name]);
   });
   columns.forEach((column,index)=>{if(column.type!=='output')return;const el=document.createElement('output');el.dataset.output=column.key;cells[index+2].append(el);});
   output(row,tr);fragment.append(tr);
  }
  body.append(fragment);form.querySelector('[data-grid-empty]').hidden=rows.some(r=>!r.deleted);
  const removed=rows.filter(r=>r.deleted).length,undo=form.querySelector('[data-grid-undo]');if(undo){undo.hidden=!removed;undo.textContent='Batal Padam ('+removed+')';}
 }
 function add(){const r={key:++next,compatible:true,editable:true};fieldNames.forEach(key=>r[key]=key==='tempat_bertugas_id'&&places.length===1?places[0].id:null);if(columns.some(c=>c.options==='programmePurpose'))r.tujuan='Operasi Pejabat';if(scopedProgram)applyProgram(r,scopedProgram);rows.push(r);return r;}
 form.querySelector('[data-grid-add]')?.addEventListener('click',async()=>{
  if(fixedCount)return;
  const count=Number(form.querySelector('[data-grid-add-count]').value);
  if(!Number.isSafeInteger(count)||count<1){error.hidden=false;error.textContent='Masukkan bilangan baris bulat positif.';return;}
  const first=add();
  for(let i=1;i<count;i++){add();if(i%100===0)await new Promise(requestAnimationFrame);}
  render();dirty();
  const target=body.querySelector('tr[data-key="'+first.key+'"] [data-field]:not(:disabled):not([readonly])');
  if(target){target.focus({preventScroll:true});target.scrollIntoView({block:'nearest',inline:'nearest'});}
 });
 form.querySelector('[data-grid-copy]')?.addEventListener('click',()=>{
  const selected=rows.filter(r=>r.selected&&!r.deleted&&r.editable&&!lockedRow(r));
  for(const r of selected){const copy=add();savedColumns.forEach(({key})=>copy[key]=r[key]);if(mystepFamily&&!inputColumns.find(c=>c.key==='kategori1')?.values.includes(copy.kategori1))copy.kategori1=null;if(r.program_choice&&!headcountDriven)applyProgram(copy,r.program_choice);r.selected=false;}
  if(selected.length){render();dirty();}
 });
 form.querySelector('[data-grid-remove]')?.addEventListener('click',()=>{
  for(let i=rows.length-1;i>=0;i--){const r=rows[i];if(!r.selected||!r.editable||r.deleted||lockedRow(r))continue;r.selected=false;if(r.butiran_id)r.deleted=true;else rows.splice(i,1);}
  render();dirty();
 });
 form.querySelector('[data-grid-undo]')?.addEventListener('click',()=>{rows.forEach(r=>r.deleted=false);render();dirty();});
 form.addEventListener('input',event=>{if(status&&event.target!==form.querySelector('[data-grid-add-count]'))status.textContent='Perubahan belum disimpan.';});
 // Quoted TSV supports Excel/Sheets clipboard cells without interpreting HTML or formulas.
 function tsv(text){let data=[[]],cell='',quoted=false;for(let i=0;i<text.length;i++){const c=text[i];if(c==='"'){if(quoted&&text[i+1]==='"'){cell+='"';i++;}else quoted=!quoted;}else if(!quoted&&(c==='\t'||c==='\n')){data.at(-1).push(cell.replace(/\r$/,''));cell='';if(c==='\n')data.push([]);}else cell+=c;}data.at(-1).push(cell.replace(/\r$/,''));if(data.at(-1).length===1&&data.at(-1)[0]==='')data.pop();return data;}
 body.addEventListener('paste',event=>{
  const input=event.target.closest('[data-field]'),text=event.clipboardData?.getData('text/plain');
  if(!input||!text||!/[\t\n]/.test(text)||!editable)return;
  const data=tsv(text),start=fieldNames.indexOf(input.dataset.field),visible=rows.filter(r=>!r.deleted),first=visible.findIndex(r=>r.key===Number(input.closest('tr').dataset.key));
  if(fixedCount&&first+data.length>visible.length){event.preventDefault();pasteError.hidden=false;pasteError.textContent='Bilangan baris ditentukan oleh Seksyen D Program/ Aktiviti.';return;}
  if(data.some(line=>line.length+start>fieldNames.length)){pasteError.hidden=false;pasteError.textContent='Tampal hanya lajur input: '+inputColumns.map(c=>c.label).join(', ')+'.';event.preventDefault();return;}
  event.preventDefault();
  if(data.some(line=>line.some((value,j)=>{const c=inputColumns[start+j];return c.strictValues&&value!==''&&!(c.values||Object.keys(references)).includes(value);}))) {pasteError.hidden=false;pasteError.textContent='Pilih Jawatan yang terpakai daripada senarai.';return;}
  data.forEach((line,i)=>{const row=visible[first+i]||add();if(!row.editable)return;line.forEach((value,j)=>{const name=fieldNames[start+j];if((sewaanUmum&&row.program_choice&&name==='kategori1')||(mystepFamily&&row.readonly_fields?.includes(name)))return;if(row.notices)delete row.notices[name];if(name==='tempat_bertugas_id'){row[name]=(places.find(p=>String(p.id)===value||p.nama===value)?.id)??value;}else row[name]=columns.find(c=>c.key===name)?.money?(money.normalise(value)??value):value;});inputColumns.filter(c=>fixed(row,c)||(!active(row,c)&&!preserveName(row,c))).forEach(c=>row[c.key]=null);chooseSpeakerGrade(row,row.gred);});
  // Clear only the local clipboard warning, not an independent server validation error.
  pasteError.hidden=true;pasteError.textContent='';render();dirty();
 });
 function clearErrors(){pasteError.hidden=true;pasteError.textContent='';error.hidden=true;error.textContent='';form.querySelectorAll('.grid-cell-error').forEach(el=>el.remove());form.querySelectorAll('[aria-invalid]').forEach(el=>{el.removeAttribute('aria-invalid');const ids=(el.getAttribute('aria-describedby')||'').split(' ').filter(id=>id&&!id.startsWith('grid-error-'));if(ids.length)el.setAttribute('aria-describedby',ids.join(' '));else el.removeAttribute('aria-describedby');});}
 function markGridErrors(errors,retained){
   let firstInvalid;
   for(const [key,values] of Object.entries(errors)){
    const match=key.match(/(?:^|\.)rekod\.(\d+)\.(\w+)$/);
    const row=match&&retained[Number(match[1])];
    const field=key==='reason'||key==='editor.reason'?form.querySelector('[name=reason]'):
      row&&body.querySelector('tr[data-key="'+row.key+'"] [data-field="'+match[2]+'"]');
    if(!field)continue;
    const help=document.createElement('p');help.className='grid-cell-error';help.id='grid-error-'+key.replaceAll('.','-');help.textContent=values.join(' ');field.setAttribute('aria-invalid','true');field.setAttribute('aria-describedby',[(field.getAttribute('aria-describedby')||''),help.id].filter(Boolean).join(' '));field.parentElement.append(help);
    firstInvalid??=field;
   }
   if(firstInvalid?.name==='reason')firstInvalid.closest('details').open=true;
   (firstInvalid||error).focus();
 }
 const rowPayload=r=>({...r.program_choice?{program_choice:r.program_choice}:{},...r.butiran_id?{butiran_id:r.butiran_id,semakan_butiran:r.semakan_butiran}:{},...Object.fromEntries(savedColumns.map(column=>[column.key,((!active(r,column)&&!preserveName(r,column))||fixed(r,column)||plain(r[column.key])==='')?null:String(r[column.key])]))});
 const draft=globalThis.AbmDraft.create(form,rows,rowPayload,allColumns,()=>{render();dirty();});
 form.addEventListener('submit',async event=>{
  event.preventDefault();if(submitting)return;
  if(draft.unresolved()){delete form.dataset.submitting;form.querySelectorAll('button[type=submit]').forEach(b=>{b.disabled=false;b.removeAttribute('aria-busy');});form.dispatchEvent(new Event('input',{bubbles:true}));return;}
  clearErrors();
  const retained=rows.filter(r=>!r.deleted&&r.editable&&(!rentalDuration||rentalChanged(r)||draft.enabled)&&draft.include(r)&&(r.butiran_id||r.program_choice||fieldNames.some(key=>key!=='tempat_bertugas_id'&&plain(r[key])!=='')));
  const buttons=form.querySelectorAll('button[type=submit]');let controls=[];
  function restore(){delete form.dataset.submitting;controls.forEach(([el,disabled])=>el.disabled=disabled);buttons.forEach(b=>{b.disabled=false;b.removeAttribute('aria-busy');});submitting=false;}
  if(mystepFormula){
   const index=retained.findIndex(invalidMystepPeriod);
   if(index!==-1){
    const row=retained[index],field=row.tarikh_mula.endsWith('-01')?'tarikh_tamat':'tarikh_mula';
    error.hidden=false;error.textContent=mystepFormula.partialMessage;
    markGridErrors({['rekod.'+index+'.'+field]:[mystepFormula.partialMessage]},retained);
    dirty();restore();return;
   }
  }
  if(sewaanUmum||meterFormula){
   const index=retained.findIndex(row=>monthly(row)&&!preservesRentalPrice(row)&&calendar.parts(row.tarikh_mula,row.tarikh_tamat)?.days>0);
   if(index!==-1){
    const message=rentalFormula?.partialMessage??'Kontrak Semasa mesti meliputi bulan kalendar penuh. Semak Tarikh Mula dan Tarikh Tamat.';
    error.hidden=false;error.textContent=message;
    markGridErrors({['rekod.'+index+'.tarikh_tamat']:[message]},retained);
    dirty();restore();return;
   }
  }
  const deleted=rows.filter(r=>r.deleted&&r.butiran_id&&r.editable),payload={semakan_bidaan:form.dataset.bidRevision,semakan_anggaran:form.dataset.estimateRevision,reason:form.querySelector('[name=reason]')?.value||null,
   rekod:retained.map(rowPayload),
   padam:deleted.map(r=>({butiran_id:r.butiran_id,semakan_butiran:r.semakan_butiran,...r.linked_meter?{sahkan_meter:true,semakan_meter:r.linked_meter.revision}:{}}))};
  if(!retained.length&&!deleted.length){if(status)status.textContent='Tiada perubahan untuk disimpan.';restore();return;}
  if(deleted.length&&!window.confirm('Padam '+deleted.length+' Butiran tersimpan dan simpan perubahan lain?'+deleted.filter(r=>r.linked_meter).map(r=>'\nPadam juga '+r.linked_meter.summary).join(''))){dirty();restore();return;}
  submitting=true;form.dataset.submitting='yes';controls=Array.from(form.querySelectorAll('button,input,select,textarea'),el=>[el,el.matches('button[type=submit]')?false:el.disabled]);controls.forEach(([el])=>el.disabled=true);if(status)status.textContent='Menyimpan draf…';
  try{
   const response=await fetch(form.action,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':form.querySelector('[name=_token]').value},body:JSON.stringify(draft.envelope(payload))});
   const data=await response.json().catch(()=>({}));
   if(response.ok&&data.url){window.location.assign(data.url);return;}
   const messages=response.status===409?[data.message||'Bidaan, OS atau Butiran telah berubah. Perubahan anda dikekalkan.']:Object.values(data.errors||{}).flat();
   error.hidden=false;error.textContent=response.redirected?'Sesi mungkin tamat. Salin perubahan anda sebelum log masuk dan memuat semula halaman.':response.status===403?'Penyediaan tidak dibenarkan untuk akses semasa. Perubahan anda dikekalkan.':messages.join(' ')||(response.status<500 ? data.message : null)||'Draf tidak disimpan. Semak akses dan cuba lagi.';
   markGridErrors(data.errors||{},retained);draft.conflicts(data.conflicts);dirty();if(status)status.textContent='Gagal disimpan. Perubahan dikekalkan.';
  }catch{error.hidden=false;error.textContent='Sambungan gagal. Perubahan anda dikekalkan; cuba lagi.';error.focus();dirty();if(status)status.textContent='Gagal disimpan.';}
  restore();
 });
 render();draft.snapshot();
})();
