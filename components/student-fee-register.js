(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const money = minor => 'PKR ' + (Number(minor) / 100).toLocaleString('en-PK', {minimumFractionDigits:2,maximumFractionDigits:2});
    const labels = {not_applied:'Fees not applied',paid:'Paid',partial:'Partially paid',unpaid:'Unpaid'};
    const dialog = $('register-dialog');
    let data, busy = false, confirmAction;
    const today = new Intl.DateTimeFormat('en-CA', {timeZone:'Asia/Karachi',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
    $('register-month').value = today.slice(0,7);
    $('register-due').value = today.slice(0,7) + '-10';
    const node = (parent, tag, text = '', className = '') => {
        const element = document.createElement(tag);
        element.textContent = text; element.className = className; parent.append(element); return element;
    };
    async function api(path = '', body) {
        const headers = {Accept:'application/json'};
        if (body) {
            const response = await fetch('api.php?path=auth/csrf', {credentials:'same-origin'});
            const token = await response.json();
            headers['X-CSRF-Token'] = token.csrf_token; headers['Content-Type'] = 'application/json';
        }
        const response = await fetch('api.php?path=student-fees' + path, {
            credentials:'same-origin',cache:'no-store',headers,
            ...(body ? {method:'POST',body:JSON.stringify(body)} : {})
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || !result) throw new Error(result?.error || 'The fee request failed. Refresh and try again.');
        return result;
    }
    const scope = () => ({academic_year_id:Number($('register-year').value) || undefined,month:$('register-month').value,class_id:$('register-class').value || null,section_id:$('register-section').value || null});
    async function load() {
        const values = scope();
        const params = new URLSearchParams(Object.entries(values).filter(([,v]) => v != null));
        data = await api('&' + params);
        $('register-year').replaceChildren(...data.academic_years.map(year => new Option(year.name,year.id)));
        $('register-year').value = String(data.academic_year_id);
        const section = $('register-section').value;
        const selectedClass=$('register-class').value;
        const classes=[...new Map(data.sections.map(item=>[String(item.class_id),item.class_name])).entries()];
        $('register-class').replaceChildren(new Option('All classes',''),...classes.map(([id,name])=>new Option(name,id)));
        $('register-class').value=selectedClass;
        $('register-section').replaceChildren(new Option('All sections',''), ...data.sections.filter(item=>!selectedClass||String(item.class_id)===selectedClass).map(item => new Option(item.class_name + ' · ' + item.name,item.id)));
        $('register-section').value = section;
        render();
    }
    const button = (parent,text,action) => {
        const element = node(parent,'button',text,'planner-button planner-button-secondary');element.type='button';
        element.addEventListener('click',() => run(action));return element;
    };
    async function run(action) {
        if (busy) return;
        busy=true; $('register-error').textContent=''; $('register-dialog-error').textContent='';
        document.querySelectorAll('#register-filter button,#register-apply,#register-dialog-confirm').forEach(button => button.disabled=true);
        try { await action(); }
        catch(error) { (dialog.open ? $('register-dialog-error') : $('register-error')).textContent=error.message; }
        finally {busy=false;document.querySelectorAll('#register-filter button,#register-apply,#register-dialog-confirm').forEach(button => button.disabled=false);}
    }
    function render() {
        const search=$('register-search').value.trim().toLowerCase();
        const status=$('register-status').value;
        const students=data.students.filter(student => (!status || student.status===status) && (student.full_name+' '+student.admission_number).toLowerCase().includes(search));
        $('register-rows').replaceChildren();
        $('register-metrics').replaceChildren();
        for(const [label,value] of [
            ['Students',students.length.toLocaleString()],
            ['Charges this month',money(students.reduce((sum,row)=>sum+row.charges_minor,0))],
            ['Previous balance',money(students.reduce((sum,row)=>sum+row.arrears_minor,0))],
            ['Outstanding',money(students.reduce((sum,row)=>sum+row.balance_minor,0))]
        ]){
            const card=node($('register-metrics'),'div','','accounts-stat');node(card,'span',label);node(card,'strong',value);
        }
        let outstanding=0;
        for (const student of students) {
            outstanding+=student.balance_minor;
            const row=node($('register-rows'),'tr');
            const identity=node(row,'td');
            const profile=node(identity,'div','','fee-student');
            const avatar=node(profile,'div','','fee-student-photo');
            const initials=node(avatar,'span',student.full_name.split(/\s+/).map(part=>part[0]).slice(0,2).join(''),'font-bold');
            if(Number(student.has_photo)){
                const photo=document.createElement('img');photo.alt='';photo.width=40;photo.height=40;photo.loading='lazy';
                photo.style.cssText='width:40px;height:40px;border-radius:50%;object-fit:cover';
                photo.addEventListener('load',()=>initials.remove(),{once:true});
                photo.addEventListener('error',()=>photo.remove(),{once:true});
                photo.src='api.php?path=student-fees/photo&student_id='+student.id;avatar.append(photo);
            }
            const details=node(profile,'div');
            node(details,'strong',student.full_name);node(details,'p',student.admission_number);
            node(details,'small',student.class_name+' · '+student.section_name);
            node(details,'p',student.fee_plan_code ? 'Assigned: '+student.fee_plan_code+' · '+student.fee_plan_name : 'No fee structure assigned','text-xs text-bmjs-muted');
            for (const amount of [student.charges_minor,student.arrears_minor,student.received_minor,student.balance_minor]) node(row,'td',money(amount).replace(/^PKR /,''));
            const badge=node(node(row,'td'),'span',labels[student.status]);
            badge.style.cssText='font-weight:600;color:'+({paid:'#166534',partial:'#a16207',unpaid:'#b91c1c',not_applied:'#655c76'}[student.status]);
            const actions=node(row,'td');
            if(student.balance_minor>0){
                button(actions,'Mark paid',()=>payment(student));
                button(actions,'Partial',()=>payment(student,true));
            }
            button(actions,'History',()=>history(student));
        }
        if(!students.length)node(node($('register-rows'),'tr'),'td','No students match the selected filters.').colSpan=7;
        $('register-summary').textContent=students.length+' students · Outstanding '+money(outstanding);
    }
    function open(title, confirmLabel, action) {
        $('register-dialog-title').textContent=title;$('register-dialog-body').replaceChildren();$('register-dialog-error').textContent='';
        $('register-dialog-confirm').hidden=!action;$('register-dialog-confirm').textContent=confirmLabel || 'Confirm';
        confirmAction=action;if(!dialog.open)dialog.showModal();
        return $('register-dialog-body');
    }
    function field(parent,label,type,value = '') {
        const wrapper=node(parent,'label',label,'block mt-3');
        const input=node(wrapper,'input','','block w-full rounded-xl border px-3 py-2');
        input.type=type;input.value=value;return input;
    }
    async function preview() {
        const proposal={...scope(),due_on:$('register-due').value};
        const result=await api('/preview',proposal);
        const eligible=result.rows.filter(row=>row.eligible);
        const body=open('Apply fees · '+proposal.month,'Apply fees to '+eligible.length+' students',async()=>{
            const applied=await api('/apply',{...proposal,revision:result.revision});dialog.close();
            await load();$('register-message').textContent='Fees applied to '+applied.applied+' students.';
        });
        node(body,'p',eligible.length+' new bills · Total '+money(eligible.reduce((sum,row)=>sum+row.total_minor,0)),'font-bold');
        const box=node(body,'div');box.style.cssText='max-height:55vh;overflow:auto';
        for(const row of result.rows){
            const card=node(box,'article','','border-b py-3');node(card,'strong',row.full_name+' · '+row.admission_number);
            node(card,'p',row.fee_plan_code ? row.fee_plan_code+' · '+row.fee_plan_name : 'No fee structure assigned');
            node(card,'p',row.existing_bill?'Already applied — skipped':row.missing_rate?'Assign a fee structure with rates for this month — skipped':row.billing_issue || (!row.eligible?'No new charges — skipped':money(row.total_minor)));
            for(const item of row.items){
                const discount=item.discount_minor ? ' (original '+money(item.gross_minor)+', discount '+money(item.discount_minor)+')' : '';
                node(card,'p',item.label+' · '+money(item.amount_minor)+discount,'text-sm');
            }
            for(const text of row.excluded)node(card,'p',text,'text-sm text-bmjs-muted');
        }
        if(!eligible.length)$('register-dialog-confirm').hidden=true;
    }
    function payment(student, partial = false) {
        const paymentScope={academic_year_id:data.academic_year_id,month:data.month};
        let quotedDate='',quotedBalance=student.balance_minor,quoteRequest=0,chargeRevision,allocationInputs=[];
        const key=Array.from(crypto.getRandomValues(new Uint8Array(16)),value=>value.toString(16).padStart(2,'0')).join('');
        let form,amount,paidOn,method,reference,proof,summary;
        const body=open((partial ? 'Partial payment · ' : 'Payment · ')+student.full_name,'Confirm payment',async()=>{
            if(!form.reportValidity())return;
            if(!proof.files[0])throw new Error('Attach payment proof.');
            const file=proof.files[0];if(file.size>3*1024*1024)throw new Error('Choose proof up to 3 MB.');
            const encoded=await new Promise((resolve,reject)=>{const reader=new FileReader();reader.onload=()=>resolve(reader.result.split(',')[1]);reader.onerror=()=>reject(new Error('Could not read proof.'));reader.readAsDataURL(file);});
            if (paidOn.value!==quotedDate) throw new Error('Wait for the balance for the selected payment date.');
            const chargeAllocations=allocationMode.value==='selected'?allocationInputs.filter(({input})=>Number(input.value)>0)
                .map(({line,input})=>({bill_id:line.bill_id,key:line.key,amount:input.value})):undefined;
            const result=await api('/pay',{...paymentScope,student_id:Number(student.id),amount:amount.value,paid_on:paidOn.value,method:method.value,reference:reference.value,
                request_key:key,expected_balance_minor:quotedBalance,evidence:encoded,charge_allocations:chargeAllocations,charge_revision:chargeRevision});
            dialog.close();await load();$('register-message').textContent='Receipt #'+result.receipt_id+' recorded. Remaining '+money(result.remaining_minor ?? 0)+'.';
        });
        node(body,'p',student.admission_number+' · '+student.class_name+' '+student.section_name);
        const outstanding=node(body,'p','Outstanding '+money(quotedBalance),'font-bold');
        form=node(body,'form');form.addEventListener('submit',event=>{event.preventDefault();run(confirmAction);});
        amount=field(form,'Amount received (PKR)','number',partial?'':(student.balance_minor/100).toFixed(2));Object.assign(amount,{min:'0.01',max:(student.balance_minor/100).toFixed(2),step:'0.01',required:true});
        paidOn=field(form,'Payment date','date',today);paidOn.required=true;paidOn.max=today;
        const allocationMode=node(node(form,'label','Apply payment to','block mt-3'),'select');
        allocationMode.add(new Option('Oldest outstanding fees first','auto'));
        allocationMode.add(new Option('Specific fee lines','selected'));
        const allocationArea=node(form,'fieldset','','office-block');allocationArea.hidden=true;
        const allocationHelp=node(allocationArea,'p','','office-note');
        const allocationRows=node(allocationArea,'div','','office-form-grid');
        function updateAllocationTotal(){
            const total=allocationInputs.reduce((sum,{input})=>sum+Math.round(Number(input.value)*100),0);
            allocationHelp.textContent=allocationInputs.length?'Enter amounts for the fees being paid. Allocated: '+money(total):'No outstanding fee lines for this date.';
        }
        allocationMode.addEventListener('change',()=>{allocationArea.hidden=allocationMode.value!=='selected';updateAllocationTotal();});
        function renderAllocations(lines){
            allocationRows.replaceChildren();
            allocationInputs=lines.map(line=>{
                const input=field(allocationRows,line.period.slice(0,7)+' · '+line.label+' · due '+money(line.balance_minor),'number');
                Object.assign(input,{min:'0',step:'0.01',max:(line.balance_minor/100).toFixed(2)});
                input.addEventListener('input',updateAllocationTotal);return {line,input};
            });
            updateAllocationTotal();
        }
        const label=node(form,'label','Payment method','block mt-3');method=node(label,'select','','block w-full rounded-xl border px-3 py-2');
        for(const [value,name] of [['cash','Cash'],['bank_transfer','Bank transfer'],['cheque','Cheque'],['one_bill','1Bill']])method.add(new Option(name,value));
        reference=field(form,'Reference / receipt number','text');reference.maxLength=150;
        method.addEventListener('change',()=>{reference.maxLength=method.value==='one_bill'?100:150;});
        method.addEventListener('change',()=>reference.required=method.value!=='cash');
        proof=field(form,'Payment proof (required, JPG / PNG / PDF, up to 3 MB)','file');proof.required=true;proof.accept='image/jpeg,image/png,application/pdf';
        const proofArea=node(form,'div','','fee-proof-area');
        proofArea.tabIndex=0;proofArea.setAttribute('role','group');proofArea.setAttribute('aria-label','Payment proof preview. Paste a copied screenshot with Control V.');
        const proofHint=node(proofArea,'p','Choose a file above or paste a screenshot here with Ctrl + V.','fee-proof-hint');
        const proofPreview=node(proofArea,'div','','fee-proof-preview');proofPreview.hidden=true;
        const proofDetails=node(proofArea,'p','','fee-proof-details');proofDetails.setAttribute('role','status');
        const removeProof=node(proofArea,'button','Remove proof','planner-button planner-button-secondary');removeProof.type='button';removeProof.hidden=true;
        let proofUrl=null;
        function clearPreview(){
            if(proofUrl){URL.revokeObjectURL(proofUrl);proofUrl=null;}
            proofPreview.replaceChildren();proofPreview.hidden=true;proofDetails.textContent='';removeProof.hidden=true;proofHint.hidden=false;
        }
        function previewProof(){
            clearPreview();proof.setCustomValidity('');
            const file=proof.files[0];if(!file)return;
            if(!['image/png','image/jpeg','application/pdf'].includes(file.type)||file.size>3*1024*1024||!file.size){
                proof.value='';$('register-dialog-error').textContent='Choose a JPG, PNG or PDF up to 3 MB.';return;
            }
            $('register-dialog-error').textContent='';proofUrl=URL.createObjectURL(file);
            proofHint.hidden=true;proofPreview.hidden=false;removeProof.hidden=false;
            proofDetails.textContent=file.name+' · '+Math.max(1,Math.ceil(file.size/1024))+' KB attached';
            if(file.type==='application/pdf'){
                const frame=node(proofPreview,'iframe');frame.src=proofUrl;frame.title='Payment proof PDF preview';
            }else{
                const image=node(proofPreview,'img');image.src=proofUrl;image.alt='Attached payment proof';
            }
        }
        function pasteProof(event){
            const item=[...(event.clipboardData?.items || [])].find(item=>item.kind==='file'&&item.type.startsWith('image/'));
            if(!item)return;
            const file=item.getAsFile();if(!file)return;
            event.preventDefault();
            if(!['image/png','image/jpeg'].includes(file.type)||file.size>3*1024*1024){
                $('register-dialog-error').textContent='Paste a JPG or PNG screenshot up to 3 MB.';return;
            }
            const transfer=new DataTransfer();
            transfer.items.add(new File([file],'payment-proof-'+today+(file.type==='image/png'?'.png':'.jpg'),{type:file.type}));
            proof.files=transfer.files;previewProof();
        }
        proof.addEventListener('change',previewProof);
        removeProof.addEventListener('click',()=>{proof.value='';clearPreview();proof.focus();});
        dialog.addEventListener('paste',pasteProof);
        dialog.addEventListener('close',()=>{dialog.removeEventListener('paste',pasteProof);clearPreview();},{once:true});
        summary=node(form,'p','','mt-4 font-bold');
        const update=()=>{const remaining=quotedBalance-Math.round(Number(amount.value)*100);summary.textContent=paidOn.value!==quotedDate?'Checking balance for this payment date…':remaining===0?'This clears the quoted balance.':remaining>0?'Remaining on the payment date: '+money(remaining):'Amount exceeds outstanding balance.';};
        async function refreshQuote(){
            const sequence=++quoteRequest,date=paidOn.value,previous=quotedBalance;quotedDate='';update();
            if(!paidOn.validity.valid)return;
            try {
                const params=new URLSearchParams({...paymentScope,student_id:student.id,paid_on:date});
                const result=await api('/payment-quote&'+params);
                if(sequence!==quoteRequest||!dialog.open)return;
                quotedDate=date;quotedBalance=result.balance_minor;amount.max=(quotedBalance/100).toFixed(2);
                chargeRevision=result.revision;renderAllocations(result.lines);
                if(!partial&&Math.round(Number(amount.value)*100)===previous)amount.value=amount.max;
                outstanding.textContent='Outstanding on payment date '+money(quotedBalance);update();
            } catch(error) { if(sequence===quoteRequest)summary.textContent=error.message; }
        }
        paidOn.addEventListener('change',refreshQuote);
        amount.addEventListener('input',update);refreshQuote();
    }
    async function history(student) {
        const result=await api('/history&student_id='+student.id);
        const body=open('Fee history · '+student.full_name,null,null);
        for(const bill of result.bills){
            const card=node(body,'article','','border-b py-3');
            node(card,'strong',bill.period.slice(0,7)+' · Bill #'+bill.id+' · Due '+bill.due_on);
            if(bill.fee_plan_code)node(card,'p',bill.fee_plan_code+' · '+bill.fee_plan_name);
            for(const line of bill.charge_lines){
                const discount=line.discount_minor ? ' · discount '+money(line.discount_minor) : '';
                node(card,'p',line.label+' · charged '+money(line.amount_minor)+discount+' · paid '+money(line.paid_minor)+' · due '+money(line.balance_minor));
                if(line.rescheduled_minor)node(card,'p',money(line.rescheduled_minor)+' moved to installments.','office-note');
                const eligible=/^(registration|admission|security|annual:\d+|(?:tuition|ict|lms):\d{4}-\d{2}-\d{2})$/.test(line.key);
                if(eligible&&line.balance_minor>0&&!line.rescheduled_minor){
                    button(card,'Split outstanding '+line.label,()=>openBalanceSchedule(student,bill,line));
                }
            }
            if(bill.charge_lines[0]?.key==='legacy-balance')for(const item of bill.items)node(card,'p',item.label+' · originally charged '+money(item.amount_minor),'office-note');
            for(const item of bill.items.filter(item=>item.amount_minor<0))node(card,'p',item.label+' · '+money(item.amount_minor),'office-note');
            node(card,'p','Outstanding '+money(bill.balance_minor));
        }
        if(result.rescheduled.length){
            node(body,'h3','Rescheduled balances','mt-4 font-bold');
            for(const schedule of result.rescheduled){
                const card=node(body,'article','','office-block');
                node(card,'strong','Original bill #'+schedule.origin_bill_id+' · '+schedule.component);
                for(const part of schedule.installments)node(card,'p',part.period.slice(0,7)+' · '+money(part.amount_minor));
            }
        }
        node(body,'h3','Payments','mt-4 font-bold');
        if(!result.receipts.length)node(body,'p','No payments recorded.');
        for(const receipt of result.receipts){
            const card=node(body,'article','','border-b py-3');
            node(card,'strong','Receipt #'+receipt.id+' · '+money(receipt.amount_minor));
            node(card,'p',receipt.paid_on+' · '+receipt.method.replaceAll('_',' ')+' · '+receipt.recorded_by);
            if(receipt.reference)node(card,'p',receipt.reference);
            for(const part of JSON.parse(receipt.allocations))if(part.label)node(card,'p',part.period.slice(0,7)+' · '+part.label+' · '+money(part.amount_minor),'office-note');
            const link=node(card,'a','View proof','underline');link.href='api.php?path=student-fees/proof&id='+receipt.id;link.target='_blank';link.rel='noopener';
            if(receipt.reversed_at)node(card,'p','Reversed · '+receipt.reversal_reason,'text-red-700');
            else button(card,'Reverse payment',()=>{
                let reason;
                const panel=open('Reverse receipt #'+receipt.id,'Confirm reversal',async()=>{
                    if(!reason.value.trim())throw new Error('Enter a reversal reason.');
                    await api('/reverse',{...scope(),student_id:Number(student.id),receipt_id:Number(receipt.id),reason:reason.value.trim()});dialog.close();await load();
                });
                node(panel,'p','This restores '+money(receipt.amount_minor)+' to the student balance. The original proof and receipt remain in history.');
                reason=field(panel,'Reason','text');reason.maxLength=1000;
            });
        }
    }
    function openBalanceSchedule(student,bill,line){
        let form,reason,inputs=[];
        const body=open('Split outstanding '+line.label,'Save installment schedule',async()=>{
            if(!form.reportValidity()||!inputs.length)return;
            const installments=inputs.map(({month,amount})=>({month:month.value,amount:amount.value}));
            const result=await api('/reschedule-balance',{...scope(),month:installments[0].month,student_id:student.id,
                bill_id:bill.id,key:line.key,expected_balance_minor:line.balance_minor,reason:reason.value,installments});
            dialog.close();await load();$('register-message').textContent='Installment schedule #'+result.schedule_id+' saved.';
        });
        node(body,'p',student.full_name+' · '+bill.period.slice(0,7)+' · Outstanding '+money(line.balance_minor));
        node(body,'p','The first installment can go on an existing unpaid bill. Use unbilled months for later installments. Recorded payments and any accrued late fee stay with the original bill.','office-note');
        form=node(body,'form');form.addEventListener('submit',event=>{event.preventDefault();run(confirmAction);});
        const [sourceYear,sourceMonth]=bill.period.split('-').map(Number);
        const firstAfterBill=new Date(Date.UTC(sourceYear,sourceMonth,1)).toISOString().slice(0,7);
        const earliest=[firstAfterBill,today.slice(0,7)].sort().at(-1);
        const start=field(form,'First installment month','month',earliest);start.min=earliest;start.required=true;
        const count=field(form,'Number of installments','number','2');Object.assign(count,{min:'2',max:'24',step:'1',required:true});
        reason=field(form,'Reason','text');reason.required=true;reason.maxLength=500;
        const grid=node(form,'div','','office-form-grid');
        function build(){
            const n=Number(count.value);if(!start.validity.valid||!count.validity.valid||!Number.isInteger(n))return;
            grid.replaceChildren();inputs=[];
            const [year,month]=start.value.split('-').map(Number);
            for(let index=0;index<n;index++){
                const row=node(grid,'div');
                const due=field(row,'Installment '+(index+1)+' month','month',new Date(Date.UTC(year,month-1+index,1)).toISOString().slice(0,7));
                due.min=earliest;due.required=true;
                const share=Math.floor(line.balance_minor/n)+(index<line.balance_minor%n?1:0);
                const amount=field(row,'Amount (PKR)','number',(share/100).toFixed(2));
                Object.assign(amount,{min:'0.01',step:'0.01',required:true});inputs.push({month:due,amount});
            }
        }
        start.addEventListener('change',build);count.addEventListener('change',build);build();
    }
    $('register-filter').addEventListener('submit',event=>{event.preventDefault();run(load);});
    $('register-apply').addEventListener('click',()=>run(preview));
    $('register-dialog-confirm').addEventListener('click',()=>run(confirmAction));
    $('register-dialog-cancel').addEventListener('click',()=>{if(!busy)dialog.close();});
    dialog.addEventListener('cancel',event=>{if(busy)event.preventDefault();});
    for(const id of ['register-search','register-status'])$(id).addEventListener('input',()=>{if(data)render();});
    for(const id of ['register-year','register-section','register-month'])$(id).addEventListener('change',()=>run(load));
    $('register-class').addEventListener('change',()=>{$('register-section').value='';run(load);});
    run(load);
})();
