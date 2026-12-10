(() => {
    const el = name => document.getElementById('structure-' + name);
    const money = new Intl.NumberFormat('en-PK', { style: 'currency', currency: 'PKR' });
    const notes = { registration:'Registration amount',security:'Security amount',annual:'Annual resource fee / charges',tuition:'Tuition amount',admission:'Admission amount',ict:'ICT charges',lms:'Learning management system',arrears:'Arrears for this month',adjustment:'Positive charge or negative credit',fine:'Fine for this month' };
    let data, revision = '', dirty = false, busy = false;
    const selected = { year:'', month:'', class:'', section:'' };
    const inputs = {};
    const message = (text, error = false) => { el('status').textContent = text; el('status').dataset.error = String(error); };
    const node = (tag, text, cls) => { const n = document.createElement(tag); n.textContent = text; if (cls) n.className = cls; return n; };
    const amount = input => {
        const match = /^(-?)(\d{1,7})(?:\.(\d{1,2}))?$/.exec(input);
        return match ? (Number(match[2]) * 100 + Number((match[3] || '').padEnd(2,'0'))) * (match[1] ? -1 : 1) : null;
    };
    const total = row => Object.keys(data.components).reduce((sum,key) => sum + Number(row?.[key+'_minor'] || 0),0);
    const updateTotal = () => {
        const values = Object.values(inputs).map(input => amount(input.value));
        el('total').textContent = values.includes(null) ? 'Enter valid amounts' : money.format(values.reduce((sum,n)=>sum+n,0)/100);
    };
    const api = async (method = 'GET', body, action = '') => {
        const headers = {}, options = { method, cache:'no-store', headers };
        if (body) {
            const token = await fetch('api.php?path=auth/csrf',{cache:'no-store'});
            if (!token.ok) throw new Error('Sign in again before saving fee structures.');
            headers['X-CSRF-Token'] = (await token.json()).csrf_token;
            headers['Content-Type'] = 'application/json'; options.body = JSON.stringify(body);
        }
        const query = method === 'GET' ? (selected.year ? '&academic_year_id='+encodeURIComponent(selected.year) : '')+(selected.month ? '&month='+encodeURIComponent(selected.month) : '') : '';
        const response = await fetch('api.php?path=fee-structure'+action+query,options);
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Could not load fee structures.');
        return result;
    };
    const currentClass = () => data.classes.find(row => String(row.id) === selected.class);
    const classDefault = () => data.class_defaults.find(row => String(row.class_id) === selected.class);
    const sectionDefault = section => data.section_defaults.find(row => String(row.section_id) === section);
    const classRate = () => data.class_rates.find(row => String(row.class_id) === selected.class) || classDefault();
    const sectionRate = section => data.section_rates.find(row => String(row.section_id) === section) || sectionDefault(section);
    const monthlyRow = () => selected.section ? data.section_rates.find(row => String(row.section_id) === selected.section) : data.class_rates.find(row => String(row.class_id) === selected.class);
    const render = () => {
        const base = classRate(), override = selected.section ? sectionRate(selected.section) : null;
        const row = override || base;
        revision = monthlyRow()?.revision || '';
        const year = data.academic_years.find(row => String(row.id) === selected.year);
        const cls = currentClass();
        el('fields').disabled = busy || !cls || !Number(cls.is_active) || year?.status === 'archived';
        el('title').textContent = selected.section ? 'Section fee structure' : 'Class fee structure';
        const isMonthly = row && (override ? data.section_rates.includes(override) : data.class_rates.includes(base));
        el('mode').textContent = !row ? 'Not configured' : isMonthly ? 'Monthly exception' : override ? 'Section default' : 'Class default';
        el('source').textContent = !cls ? 'No classes available.' : year?.status === 'archived' ? 'Archived year · read-only' : selected.month+' · '+(!row ? 'No default or monthly structure saved yet.' : isMonthly ? 'These amounts apply to this month only.' : 'Using the default effective from '+row.period.slice(0,7)+'.');
        el('reset').hidden = !monthlyRow() || year?.status === 'archived';
        for (const [key,input] of Object.entries(inputs)) input.value = (Number(row?.[key+'_minor'] || 0)/100).toFixed(2);
        updateTotal(); dirty = false;
        el('overview').replaceChildren();
        const sections = data.sections.filter(row => String(row.class_id) === selected.class && Number(row.is_active));
        for (const section of sections) {
            const own = sectionRate(String(section.id)), button = node('button','','structure-section'); button.type='button';
            const info = node('div',''); info.append(node('strong',section.name),node('span',own ? data.section_rates.includes(own) ? 'Monthly section exception' : 'Uses section default' : base ? data.class_rates.includes(base) ? 'Uses class monthly exception' : 'Uses class default' : 'No default set'));
            button.append(info,node('b',money.format(total(own || base)/100)));
            button.addEventListener('click',()=>{ if (busy || !discard()) return; selected.section=String(section.id);el('section').value=selected.section;render();el('form').scrollIntoView({behavior:'auto',block:'start'}); });
            el('overview').append(button);
        }
        if (!sections.length) el('overview').append(node('p','No active sections in this class.','office-note'));
    };
    const sections = () => {
        el('section').replaceChildren(new Option('All sections · class default',''),...data.sections.filter(row=>String(row.class_id)===selected.class && Number(row.is_active)).map(row=>new Option(row.name,row.id)));
        selected.section='';el('section').value='';
    };
    const discard = () => !dirty || window.confirm('Discard your unsaved fee changes?');
    const lock = value => { busy=value; for (const key of ['year','month','class','section']) el(key).disabled=value;el('fields').disabled=value; };
    const load = async () => {
        lock(true);
        try {
            data = await api(); selected.year=String(data.academic_year_id);selected.month=data.month;el('month').value=selected.month;
            el('year').replaceChildren(...data.academic_years.map(row=>new Option(row.name+(row.status==='archived'?' · archived':''),row.id)));el('year').value=selected.year;
            el('class').replaceChildren(...data.classes.filter(row=>Number(row.is_active)).map(row=>new Option(row.name,row.id)));
            if (![...el('class').options].some(option=>option.value===selected.class)) selected.class=el('class').value;
            const previousSection=selected.section;
            el('class').value=selected.class;sections();
            if ([...el('section').options].some(option=>option.value===previousSection)) { selected.section=previousSection;el('section').value=previousSection; }
            message('');lock(false);render();
        } catch (error) { message(error.message,true); }
    };
    for (const key of ['year','month','class','section']) el(key).addEventListener('change',async()=>{
        if (key==='month' && !/^20\d{2}-(0[1-9]|1[0-2])$/.test(el(key).value)) { el(key).value=selected[key];return; }
        if (!discard()) { el(key).value=selected[key];return; }
        selected[key]=el(key).value;
        if (key==='year' || key==='month') { dirty=false;await load(); }
        else { if (key==='class') sections();render();message(''); }
    });
    const save = async (method, saveMode = 'month') => {
        if (busy) return;
        const scope = {...selected}, payload = { academic_year_id:scope.year,month:scope.month,class_id:scope.class,section_id:scope.section || null,expected_revision:revision,expected_default_revision:(selected.section ? sectionDefault(selected.section) : classDefault())?.revision || '',save_mode:saveMode };
        if (method==='PUT') {
            if (!el('form').reportValidity()) return;
            payload.fees=Object.fromEntries(Object.entries(inputs).map(([key,input])=>[key,input.value]));
        } else if (!window.confirm('Remove this month’s exception and return to the applicable default?')) return;
        if (el('save-dialog').open) el('save-dialog').close();
        lock(true);message('Saving fee structure…');
        try {
            await api(method,payload);dirty=false;data=await api();lock(false);render();
            message(method==='DELETE'?'Monthly exception removed for '+selected.month+'.':saveMode==='default'?'Default updated from '+selected.month+' onward.':'Exception saved for '+selected.month+' only.');
        } catch (error) { lock(false);el('fields').disabled=false;message(error.message,true); }
    };
    el('form').addEventListener('submit',event=>{
        event.preventDefault();if(busy || !el('form').reportValidity()) return;
        el('save-description').textContent = currentClass().name+(selected.section ? ' · '+data.sections.find(row=>String(row.id)===selected.section)?.name : ' · class fees')+' · '+selected.month;
        el('save-dialog').showModal();
    });
    el('month-only').addEventListener('click',()=>save('PUT','month'));
    el('update-default').addEventListener('click',()=>save('PUT','default'));
    el('reset').addEventListener('click',()=>save('DELETE'));
    window.addEventListener('beforeunload',event=>{if(dirty){event.preventDefault();event.returnValue='';}});
    // Build fields once so typing never replaces focused controls.
    for (const [key,label] of Object.entries({registration:'Registration fee',security:'Security fee',annual:'Annual resource fee / charges',tuition:'Tuition fee',admission:'Admission fee',ict:'ICT fee',lms:'LMS charges',arrears:'Arrears',adjustment:'Adjustment',fine:'Fine'})) {
        const wrapper=node('label',label+' (PKR)'),input=document.createElement('input');
        input.name=key;input.type='number';input.step='0.01';input.max='9999999.99';input.min=key==='adjustment'?'-9999999.99':'0';input.required=true;input.inputMode='decimal';input.value='0.00';
        input.addEventListener('input',()=>{dirty=true;updateTotal();});inputs[key]=input;
        wrapper.append(input,node('small',notes[key]));el('components').append(wrapper);
    }
    load();
})();
