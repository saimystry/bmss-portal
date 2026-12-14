(() => {
    'use strict';
    const el = key => document.getElementById('plan-'+key);
    const money = value => new Intl.NumberFormat('en-PK',{style:'currency',currency:'PKR',minimumFractionDigits:2,maximumFractionDigits:2}).format(value/100);
    const make = (tag,text='',cls='') => { const n=document.createElement(tag);n.textContent=text;n.className=cls;return n; };
    let data, current='', dirty=false, busy=false, year='', month='';
    const chosen=new Set(), inputs={};
    const plan = () => data?.plans.find(row=>String(row.id)===current);
    const message = (text,error=false) => { el('status').textContent=text;el('status').dataset.error=String(error); };
    const discard = () => !dirty || confirm('Discard unsaved fee changes?');
    const total = () => {
        const values=Object.values(inputs).map(input=>{
            const m=/^(-?)(\d{1,7})(?:\.(\d{1,2}))?$/.exec(input.value);
            return m ? (Number(m[2])*100+Number((m[3]||'').padEnd(2,'0')))*(m[1]?-1:1) : null;
        });
        el('total').textContent=values.includes(null)?'Enter valid amounts':money(values.reduce((a,b)=>a+b,0));
    };
    async function api(method='GET',body,path='') {
        const headers={};
        if(body){
            const csrf=await fetch('api.php?path=auth/csrf',{cache:'no-store'});
            if(!csrf.ok)throw new Error('Sign in again before saving.');
            headers['X-CSRF-Token']=(await csrf.json()).csrf_token;headers['Content-Type']='application/json';
        }
        const query=method==='GET'? (year?'&academic_year_id='+encodeURIComponent(year):'')+(month?'&month='+encodeURIComponent(month):''):'';
        const response=await fetch('api.php?path=fee-plans'+path+query,{method,headers,cache:'no-store',...(body?{body:JSON.stringify(body)}:{})});
        const result=await response.json();
        if(!response.ok)throw new Error(result.error||'The fee structure request failed.');
        return result;
    }
    const readonly = () => data?.academic_years.find(row=>String(row.id)===year)?.status==='archived';
    function controls(){
        for(const key of ['year','month','select','new','target','class','section','search','unassigned','all']) el(key).disabled=busy||!data;
        el('fields').disabled=busy||!data||readonly();el('name').disabled=busy||!data||readonly();
        el('code').disabled=busy||!data||readonly();
        el('new').disabled=busy||!data||readonly();el('target').disabled=busy||!data||readonly();
        document.querySelectorAll('#plan-rows input').forEach(input=>input.disabled=busy||readonly());
        el('assign').disabled=busy||readonly()||!chosen.size||!el('target').value;
    }
    function editor(){
        const p=plan();el('select').value=current;el('name').value=p?.name||'';
        el('code').value=p?.code||'';
        el('source').textContent=!p?'New reusable fee structure':!p.fees?'No amounts configured for '+month:p.rate_kind==='month'?'Monthly exception · '+month:'Default effective from '+p.effective_from.slice(0,7);
        el('reset').hidden=!p?.monthly_revision||readonly();
        for(const [key,input] of Object.entries(inputs))input.value=(Number(p?.fees?.[key+'_minor']||0)/100).toFixed(2);
        dirty=false;total();controls();
    }
    function matches(){
        const q=el('search').value.trim().toLocaleLowerCase();
        return data.students.filter(row=>(!el('class').value||String(row.class_id)===el('class').value)&&(!el('section').value||String(row.section_id)===el('section').value)&&(!el('unassigned').checked||!row.plan_id)&&(!q||(row.full_name+' '+row.admission_number).toLocaleLowerCase().includes(q)));
    }
    function selection(){
        const visible=matches(), count=visible.filter(row=>chosen.has(String(row.id))).length;
        el('all').checked=visible.length>0&&count===visible.length;el('all').indeterminate=count>0&&count<visible.length;
        el('selection').textContent=chosen.size+' selected · '+visible.length+' of '+data.students.length+' students shown · effective '+month;
        controls();
    }
    function roster(){
        const rows=matches();el('rows').replaceChildren();
        for(const row of rows){
            const tr=document.createElement('tr'),cell=document.createElement('td'),check=document.createElement('input');
            check.type='checkbox';check.checked=chosen.has(String(row.id));check.setAttribute('aria-label','Select '+row.full_name);
            check.addEventListener('change',()=>{if(check.checked)chosen.add(String(row.id));else chosen.delete(String(row.id));selection();});cell.append(check);tr.append(cell);
            const identity=document.createElement('td');identity.append(make('strong',row.full_name),make('div',row.admission_number,'office-note'));tr.append(identity);
            tr.append(make('td',row.class_name+' · '+row.section_name));
            const assigned=document.createElement('td');assigned.append(make('strong',row.plan_code||'Unassigned'),make('div',row.plan_name||'Assign before applying fees','office-note'));
            if(row.plan_id&&!row.has_rates)assigned.append(make('div','Amounts not configured for this month','office-note'));
            tr.append(assigned,make('td',row.effective_from?.slice(0,7)||'—'));
            const actions=make('td'),arrangements=make('button','Manage','planner-button planner-button-secondary');
            arrangements.type='button';arrangements.setAttribute('aria-label','Manage fee arrangements for '+row.full_name);
            arrangements.addEventListener('click',()=>window.BmssFeeArrangements.open(row,{year,month,readonly:readonly()}));
            actions.append(arrangements);tr.append(actions);el('rows').append(tr);
        }
        if(!rows.length){const tr=document.createElement('tr'),td=make('td','No students match these filters.');td.colSpan=6;tr.append(td);el('rows').append(tr);}
        selection();
    }
    function sections(){
        const previous=el('section').value;
        const rows=data.students.filter(row=>!el('class').value||String(row.class_id)===el('class').value);
        const options=[...new Map(rows.map(row=>[String(row.section_id),row.class_name+' · '+row.section_name])).entries()];
        el('section').replaceChildren(new Option('All sections',''),...options.map(([id,name])=>new Option(name,id)));
        if(options.some(([id])=>id===previous))el('section').value=previous;
    }
    async function load(keepEditor=true){
        busy=true;controls();
        try{
            data=await api();year=String(data.academic_year_id);month=data.month;
            el('year').replaceChildren(...data.academic_years.map(row=>new Option(row.name+(row.status==='archived'?' · archived':''),row.id)));el('year').value=year;el('month').value=month;
            el('select').replaceChildren(new Option('Create new structure',''),...data.plans.map(row=>new Option(row.code+' · '+row.name,row.id)));
            if(!keepEditor||!data.plans.some(row=>String(row.id)===current))current=data.plans.length?String(data.plans[0].id):'';
            const target=el('target').value;
            el('target').replaceChildren(new Option('Choose a fee structure',''),...data.plans.map(row=>new Option(row.code+' · '+row.name,row.id)));el('target').value=target;
            const selectedClass=el('class').value;
            el('class').replaceChildren(new Option('All classes',''),...[...new Map(data.students.map(row=>[String(row.class_id),row.class_name])).entries()].map(([id,name])=>new Option(name,id)));el('class').value=selectedClass;
            sections();chosen.clear();busy=false;editor();roster();return true;
        }catch(error){message(error.message,true);busy=false;controls();return false;}
    }
    for(const [key,label] of Object.entries({registration:'Registration fee',security:'Security fee',annual:'Annual resource fee / charges',tuition:'Tuition fee',admission:'Admission fee',ict:'ICT fee',lms:'LMS charges',arrears:'Arrears',adjustment:'Adjustment',fine:'Fine'})){
        const wrapper=make('label',label+' (PKR)'),input=document.createElement('input');input.name=key;input.type='number';input.step='0.01';input.min=key==='adjustment'?'-9999999.99':'0';input.max='9999999.99';input.required=true;input.inputMode='decimal';input.value='0.00';
        if(key==='arrears'){input.readOnly=true;wrapper.append(input,make('small','Calculated from unpaid bills.'));}
        else wrapper.append(input);
        input.addEventListener('input',()=>{dirty=true;total();});inputs[key]=input;el('components').append(wrapper);
    }
    el('name').addEventListener('input',()=>{dirty=true;});
    el('code').addEventListener('input',()=>{dirty=true;});
    el('new').addEventListener('click',()=>{if(discard()){current='';editor();el('code').focus();message('');}});
    el('select').addEventListener('change',()=>{if(!discard()){el('select').value=current;return;}current=el('select').value;editor();message('');});
    for(const key of ['year','month'])el(key).addEventListener('change',async()=>{
        if((key==='month'&&!/^20\d{2}-(0[1-9]|1[0-2])$/.test(el(key).value))||!discard()){el(key).value=key==='year'?year:month;return;}
        const previous={year,month};
        if(key==='year')year=el(key).value;else month=el(key).value;
        if(await load())message('');
        else { ({year,month}=previous);el('year').value=year;el('month').value=month;controls(); }
    });
    el('form').addEventListener('submit',event=>{event.preventDefault();if(busy||!el('form').reportValidity())return;el('save-description').textContent=el('code').value.trim()+' · '+el('name').value.trim()+' · '+month;el('save-dialog').showModal();});
    async function save(mode,method='PUT'){
        if(busy)return;const p=plan();
        const body={academic_year_id:year,month,plan_id:current||null,code:el('code').value.trim(),name:el('name').value.trim(),save_mode:mode,expected_revision:p?.revision||'',expected_monthly_revision:p?.monthly_revision||'',expected_default_revision:p?.default_revision||'',fees:Object.fromEntries(Object.entries(inputs).map(([key,input])=>[key,input.value]))};
        el('save-dialog').close();busy=true;controls();message('Saving fee structure…');
        try{const result=await api(method,body);current=String(result.plan_id);dirty=false;if(await load())message(method==='DELETE'?'Monthly exception removed.':result.code+' saved'+(mode==='default'?' as the default from '+month+' onward.':' for '+month+' only.'));}
        catch(error){busy=false;controls();message(error.message,true);}
    }
    el('month-only').addEventListener('click',()=>save('month'));
    el('update-default').addEventListener('click',()=>save('default'));
    el('reset').addEventListener('click',()=>{if(discard()&&confirm('Remove this month’s exception and use the default?'))save('month','DELETE');});
    function tab(which){
        el('editor').hidden=which!=='edit';el('students').hidden=which!=='students';
        for(const key of ['edit','students']){el(key+'-tab').setAttribute('aria-selected',String(key===which));el(key+'-tab').tabIndex=key===which?0:-1;}
    }
    for(const key of ['edit','students']){
        el(key+'-tab').addEventListener('click',()=>tab(key));
        el(key+'-tab').addEventListener('keydown',event=>{if(['ArrowLeft','ArrowRight','Home','End'].includes(event.key)){event.preventDefault();const next=event.key==='Home'?'edit':event.key==='End'?'students':key==='edit'?'students':'edit';tab(next);el(next+'-tab').focus();}});
    }
    el('class').addEventListener('change',()=>{sections();roster();});
    for(const key of ['section','unassigned'])el(key).addEventListener('change',roster);
    el('search').addEventListener('input',roster);el('target').addEventListener('change',selection);
    el('all').addEventListener('change',()=>{for(const row of matches()){if(el('all').checked)chosen.add(String(row.id));else chosen.delete(String(row.id));}roster();});
    el('assign').addEventListener('click',async()=>{
        if(busy||!chosen.size||!el('target').value)return;
        const target=data.plans.find(row=>String(row.id)===el('target').value);
        if(!confirm('Assign '+target.code+' · '+target.name+' to '+chosen.size+' students from '+month+'? Existing bills will stay unchanged.'))return;
        const body={academic_year_id:year,month,plan_id:target.id,student_ids:[...chosen].map(Number),expected_assignments:Object.fromEntries(data.students.filter(row=>chosen.has(String(row.id))).map(row=>[row.id,row.assignment_revision]))};
        busy=true;controls();message('Assigning fee structure…');
        try{const result=await api('POST',body,'/assignments');if(await load())message('Assigned '+target.code+' to '+result.assigned+' students from '+month+'.'+(!target.fees?' Configure its fee amounts before applying fees.':''));}
        catch(error){busy=false;controls();message(error.message,true);}
    });
    window.addEventListener('beforeunload',event=>{if(dirty){event.preventDefault();event.returnValue='';}});
    load(false);
})();
