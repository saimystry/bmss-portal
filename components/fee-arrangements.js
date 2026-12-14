(() => {
    'use strict';
    const byId=key=>document.getElementById('fee-arrangements-'+key);
    const dialog=byId('dialog'), body=byId('body');
    const node=(parent,tag,text='',className='')=>{
        const element=document.createElement(tag);
        element.textContent=text;element.className=className;parent.append(element);return element;
    };
    const rupees=minor=>'PKR '+(minor/100).toFixed(2);
    const field=(parent,label,type,value='')=>{
        const input=node(node(parent,'label',label),'input');input.type=type;input.value=value;return input;
    };
    const select=(parent,label,choices)=>{
        const input=node(node(parent,'label',label),'select');
        for(const [value,text] of choices) input.add(new Option(text,value));
        return input;
    };
    const button=(parent,text,primary=false)=>{
        const control=node(parent,'button',text,'planner-button'+(primary?'':' planner-button-secondary'));
        control.type='button';return control;
    };
    const decimal=input=>{input.min='0.01';input.step='0.01';input.required=true;return input;};
    async function request(scope,method='GET',body){
        const headers={};
        if(body){
            const csrf=await fetch('api.php?path=auth/csrf',{cache:'no-store'});
            if(!csrf.ok) throw new Error('Sign in again before saving.');
            headers['X-CSRF-Token']=(await csrf.json()).csrf_token;headers['Content-Type']='application/json';
        }
        const query=method==='GET'?'&'+new URLSearchParams(scope):'';
        const response=await fetch('api.php?path=fee-plans/arrangements'+query,{method,headers,cache:'no-store',...(body?{body:JSON.stringify({...scope,...body})}:{})});
        const result=await response.json();if(!response.ok)throw new Error(result.error||'Could not load the fee arrangements.');return result;
    }
    window.BmssFeeArrangements={open(student,context){
        const scope={student_id:student.id,academic_year_id:context.year,month:context.month};
        let busy=false;
        byId('context').textContent=student.full_name+' · '+student.admission_number+' · '+context.month;
        body.replaceChildren();byId('message').textContent='Loading…';dialog.showModal();
        dialog.oncancel=event=>{if(busy)event.preventDefault();};
        const run=async (action,success='')=>{
            if(busy)return;busy=true;byId('message').textContent='Working…';
            const controls=[...dialog.querySelectorAll('button,input,select')].filter(control=>!control.disabled);
            for(const control of controls) control.disabled=true;
            try{await action();byId('message').textContent=success;}
            catch(error){byId('message').textContent=error.message;}
            finally{busy=false;for(const control of controls)control.disabled=false;}
        };
        async function load(){
            const data=await request(scope);body.replaceChildren();
            const remove=(parent,kind,id)=>button(parent,'Remove').addEventListener('click',()=>{
                if(confirm('Remove this arrangement for future billing?'))run(async()=>{await request(scope,'DELETE',{arrangement:kind,id});await load();},'Arrangement removed.');
            });
            const discounts=node(body,'section','','office-block');node(discounts,'h3','Discounts');
            if(!data.discounts.length)node(discounts,'p','No discounts recorded.','office-note');
            for(const item of data.discounts){
                const card=node(discounts,'div','','office-block');
                const value=item.kind==='fixed'?rupees(item.value_minor):item.value_minor/100+'%';
                node(card,'strong',data.components[item.component]+' · '+value);
                node(card,'p',item.starts_on.slice(0,7)+' through '+(item.ends_on?.slice(0,7)||'end of year')+' · '+item.reason,'office-note');
                const update=item.bill_update;
                const actions=node(card,'div','','structure-actions');
                const apply=button(actions,'Apply to this month’s bill',true);
                apply.disabled=context.readonly||!update;
                if(apply.disabled){
                    let reason='This bill has no additional discount to apply for this fee.';
                    if(context.readonly) reason='This academic year is read-only.';
                    else if(!data.has_existing_bill) reason='There is no generated bill for '+context.month+'.';
                    else if(item.starts_on.slice(0,7)>context.month) reason='This discount starts in '+item.starts_on.slice(0,7)+', after the selected bill month.';
                    else if(item.ends_on&&item.ends_on.slice(0,7)<context.month) reason='This discount ended before the selected bill month.';
                    else if(data.existing_bill_has_payment) reason='This month’s bill already has a recorded payment.';
                    const hint=node(card,'p',reason,'office-note');
                    hint.id='fee-discount-reason-'+item.id;apply.setAttribute('aria-describedby',hint.id);
                }else{
                    node(card,'p',context.month+' bill · '+rupees(update.old_line_minor)+' → '+rupees(update.item.amount_minor)+' for this fee.','office-note');
                    apply.addEventListener('click',()=>{
                        if(!confirm('Reduce the '+context.month+' bill by '+rupees(update.reduction_minor)+'?'))return;
                        run(async()=>{await request(scope,'POST',{arrangement:'apply_discount',id:item.id,expected_reduction_minor:update.reduction_minor});await load();},'Discount applied to the '+context.month+' bill. Refresh the Fee Register to see the updated balance.');
                    });
                }
                if(!context.readonly)remove(actions,'discount',item.id);
            }
            const schedules=node(body,'section','','office-block');node(schedules,'h3','Installment schedules');
            if(!data.schedules.length)node(schedules,'p','No installments scheduled.','office-note');
            for(const item of data.schedules){
                const card=node(schedules,'div','','office-block');
                node(card,'strong',data.components[item.component]+' · '+rupees(item.gross_minor-item.discount_minor));
                node(card,'p','Charge month '+item.source_period.slice(0,7)+' · Discount '+rupees(item.discount_minor)+' · '+item.reason,'office-note');
                for(const part of item.installments)node(card,'p',part.period.slice(0,7)+' · '+rupees(part.amount_minor));
                if(Number(item.billed))node(card,'p','Locked because the source month or an installment has been billed.','office-note');
                else if(!context.readonly)remove(card,'installments',item.id);
            }
            if(context.readonly)return;
            const form=node(body,'form','','office-block');node(form,'h3','Add an arrangement or revise a bill');
            const grid=node(form,'div','','office-form-grid');
            const treatment=select(grid,'Apply to',[
                ['future','Selected month’s unbilled fees'],
                ['posted','Update this month’s unpaid bill'],
                ['next','Save for next month']
            ]);
            const [selectedYear,selectedMonth]=context.month.split('-').map(Number);
            const nextMonth=new Date(Date.UTC(selectedYear,selectedMonth,1)).toISOString().slice(0,7);
            let nextData, loadingNext=false;
            const effectiveMonth=()=>treatment.value==='next'?nextMonth:context.month;
            const billHint=node(form,'p','','office-note');
            const canRevise=Object.keys(data.revision_lines).length>0;
            treatment.options[1].disabled=!canRevise;
            if(data.has_existing_bill&&canRevise)treatment.value='posted';
            if(!canRevise)billHint.textContent=data.existing_bill_has_payment?'This month’s bill has a recorded payment.':data.has_existing_bill?'This bill has no standalone fee components to revise.':'No bill has been generated for this month.';
            const kind=select(grid,'Arrangement',[['discount','Discount'],['installments','Installments']]);
            const component=select(grid,'Fee component',Object.entries(data.components));
            const reason=field(grid,'Reason','text');reason.required=true;reason.maxLength=500;
            const details=node(form,'div','','office-block');
            let payload;
            function renderFields(){
                details.replaceChildren();
                const posted=treatment.value==='posted';
                const line=data.revision_lines[component.value];
                const targetMonth=effectiveMonth();
                if(treatment.value==='next'&&!nextData){
                    node(details,'p',loadingNext?'Loading fees for '+nextMonth+'…':'Next month’s fees could not be loaded. Select the option again to retry.','office-note');
                    payload=null;return;
                }
                if(treatment.value==='next'&&nextData.has_existing_bill){
                    node(details,'p','A bill already exists for '+nextMonth+'. To change it, select that month and use Update this month’s unpaid bill.','office-note');
                    payload=null;return;
                }
                if(kind.value==='discount'){
                    const fields=node(details,'div','','office-form-grid');
                    const type=select(fields,'Discount type',[['fixed','Fixed amount (PKR)'],['percent','Percentage (%)']]);
                    const value=decimal(field(fields,'Amount or percentage','number'));
                    if(posted){
                        value.min='0';
                        node(details,'p','Original charge '+rupees(line.gross_minor)+' · currently billed '+rupees(line.net_minor)+'. The amount you enter replaces this line’s discount for this bill only. Enter 0 to remove it.','office-note');
                        payload=()=>({type:type.value,value:value.value});
                        return;
                    }
                    const end=field(fields,'Through month (optional)','month');end.min=targetMonth;
                    if(treatment.value==='next')end.value=targetMonth;
                    node(details,'p','Starts in '+targetMonth+' and applies to unbilled charges in the selected academic year.','office-note');
                    payload=()=>({type:type.value,value:value.value,through_month:end.value});
                    return;
                }
                const available=treatment.value==='next'?nextData.available_minor:data.available_minor;
                const net=Number((posted?line.net_minor:available[component.value])||0);
                node(details,'p',net?'Amount to split after discounts: '+rupees(net):'No amount is available to split for this fee.','office-note');
                if(posted)node(details,'p','The first installment stays on this bill and keeps its due date. Later installments go on their own monthly bills.','office-note');
                const count=field(details,'Number of installments','number','2');count.min=2;count.max=24;count.required=true;
                const parts=node(details,'div');
                function build(){
                    const n=Number(count.value);if(!Number.isInteger(n)||n<2||n>24)return;
                    parts.replaceChildren();const values=[];
                    const [y,m]=targetMonth.split('-').map(Number);
                    for(let i=0;i<n;i++){
                        const row=node(parts,'div','','office-form-grid');
                        const month=new Date(Date.UTC(y,m-1+i,1)).toISOString().slice(0,7);
                        const due=field(row,'Installment '+(i+1)+' month','month',month);due.required=true;due.min=targetMonth;
                        if(posted&&i===0)due.readOnly=true;
                        const share=Math.floor(net/n)+(i<net%n?1:0);
                        const amount=decimal(field(row,'Amount (PKR)','number',share?(share/100).toFixed(2):''));
                        values.push({due,amount});
                    }
                    payload=()=>({installments:values.map(({due,amount})=>({month:due.value,amount:amount.value}))});
                }
                count.addEventListener('change',build);build();
            }
            function updateComponents(){
                const previous=component.value;
                const choices=Object.entries(data.components).filter(([key])=>treatment.value!=='posted'||data.revision_lines[key]);
                component.replaceChildren(...choices.map(([key,label])=>new Option(label,key)));
                if(choices.some(([key])=>key===previous))component.value=previous;
                renderFields();
            }
            treatment.addEventListener('change',async()=>{
                if(treatment.value==='next'&&!nextData){
                    loadingNext=true;updateComponents();
                    try{nextData=await request({...scope,month:nextMonth});}
                    catch(error){byId('message').textContent=error.message;}
                    finally{loadingNext=false;}
                }
                updateComponents();
            });
            kind.addEventListener('change',renderFields);component.addEventListener('change',renderFields);updateComponents();
            button(form,'Save arrangement',true).type='submit';
            form.addEventListener('submit',event=>{
                event.preventDefault();if(!payload||!form.reportValidity())return;
                const posted=treatment.value==='posted';
                const values=payload();
                if(posted){
                    const line=data.revision_lines[component.value];
                    const value=Math.round(Number(values.value)*100);
                    const newAmount=kind.value==='installments'?Math.round(Number(values.installments[0].amount)*100)
                        :line.gross_minor-(values.type==='percent'?Math.round(line.gross_minor*value/10000):value);
                    if(!confirm('Update the '+context.month+' bill’s '+data.components[component.value]+' line from '+rupees(line.net_minor)+' to '+rupees(newAmount)+'?'))return;
                }
                const arrangement=posted?'revise_'+kind.value:kind.value;
                run(async()=>{
                    await request(scope,'POST',{arrangement,month:effectiveMonth(),component:component.value,reason:reason.value,bill_revision:data.bill_revision,...values});
                    await load();
                },posted?'Bill updated. Refresh the Fee Register to see the revised amount.':'Arrangement saved for '+effectiveMonth()+'.');
            });
        }
        run(load);
    }};
})();
