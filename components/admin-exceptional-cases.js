(() => {
    const $=id=>document.getElementById(id);
    const state={data:null,generation:0,revoking:null,saving:false};
    const message=(text,error=false)=>{const node=$(error?'exception-error':'exception-message');node.textContent=text;node.classList.remove('hidden');};
    const request=async(path,method='GET',body=null)=>{
        const headers={Accept:'application/json'};
        if(body!==null){const r=await fetch('api.php?path=auth/csrf',{credentials:'same-origin'});const token=await r.json();if(!r.ok)throw new Error(token.error||'Security token could not be loaded.');headers['X-CSRF-Token']=token.csrf_token;headers['Content-Type']='application/json';}
        const response=await fetch(`api.php?path=${path}`,{method,headers,credentials:'same-origin',...(body===null?{}:{body:JSON.stringify(body)})});
        const data=await response.json();if(!response.ok)throw new Error(data.error||'The request failed.');return data;
    };
    const option=(text,value)=>new Option(text,String(value));
    const selectedStudent=()=>state.data?.students.find(row=>String(row.id)===$('exception-student').value);
    const renderScopes=()=>{
        const student=selectedStudent();const assessmentCase=$('exception-type').value==='assessment_exclusion';
        const attendanceCase=$('exception-type').value==='attendance_adjustment',needsAssessment=assessmentCase||attendanceCase;
        const subject=$('exception-subject'),previous=subject.value;subject.replaceChildren(option(assessmentCase?'All offered subjects':'Choose subject',''));
        const subjects=new Map((state.data?.offerings||[]).filter(row=>String(row.section_id)===String(student?.section_id)).map(row=>[String(row.subject_id),row.subject_name]));
        subjects.forEach((name,id)=>subject.add(option(name,id)));if(subjects.has(previous))subject.value=previous;
        subject.required=!needsAssessment;subject.disabled=attendanceCase;
        $('exception-subject-field').classList.toggle('hidden',attendanceCase);
        $('exception-days-field').classList.toggle('hidden',!attendanceCase);$('exception-days').required=attendanceCase;$('exception-days').disabled=!attendanceCase;
        $('exception-assessment-field').classList.toggle('hidden',!needsAssessment);$('exception-assessment').required=needsAssessment;
        const old=$('exception-assessment').value;$('exception-assessment').replaceChildren(option(attendanceCase?'Choose assessment':'Choose excluded assessment',''));
        (state.data?.assessments||[]).filter(row=>String(row.class_id)===String(student?.class_id)).forEach(row=>$('exception-assessment').add(option(row.name,row.id)));
        if([...$('exception-assessment').options].some(item=>item.value===old))$('exception-assessment').value=old;
        $('exception-impact').textContent=attendanceCase?'Set the school days this student was eligible to attend for this assessment. For example, 20 eligible days and 20 attended means zero absences, even if the class had 50 school days. Marks eligibility is unchanged.':assessmentCase?'This assessment contributes no marks, possible marks or weight for this student. Other assessments retain their original contributions.':'This subject is marked exempt for this student throughout the selected academic year. Its marks and maximum are excluded from totals and averages.';
        $('exception-review-note').textContent=attendanceCase?'Eligible days cannot exceed the class total or be lower than saved days attended. The HRT must correct recorded attendance first if necessary. Reports use the adjustment immediately.':'Saved results affected by this change will need administrator review again. Original mark revisions are retained.';
    };
    const renderStudents=()=>{
        const previous=$('exception-student').value;const query=$('exception-student-search').value.trim().toLocaleLowerCase();
        $('exception-student').replaceChildren(option('Choose student',''));
        (state.data?.students||[]).filter(row=>`${row.full_name} ${row.admission_number}`.toLocaleLowerCase().includes(query)).forEach(row=>$('exception-student').add(option(`${row.full_name} · ${row.admission_number} · ${row.class_name} ${row.section_name}`,row.id)));
        if([...$('exception-student').options].some(item=>item.value===previous))$('exception-student').value=previous;renderScopes();
    };
    const renderCases=()=>{
        const query=$('exception-search').value.trim().toLocaleLowerCase(),filter=$('exception-status').value;
        const rows=(state.data?.cases||[]).filter(row=>(filter==='all'||(filter==='revoked')===Boolean(row.revoked_at))&&`${row.full_name} ${row.admission_number} ${row.subject_name||''} ${row.reason}`.toLocaleLowerCase().includes(query));
        $('exception-cases').replaceChildren();$('exception-count').textContent=String(rows.length);$('exception-empty').classList.toggle('hidden',rows.length>0);
        rows.forEach(row=>{
            const card=document.createElement('article');card.className='exception-card';
            const name=document.createElement('h3');name.className='font-semibold';name.textContent=`${row.full_name} · ${row.admission_number}`;
            const assessmentName=state.data.assessments.find(item=>item.stable_key===row.assessment_key&&String(item.class_id)===String(row.class_id))?.name||row.assessment_key;
            const scope=document.createElement('p');scope.className='exception-meta';scope.textContent=row.case_type==='attendance_adjustment'?`${assessmentName} · Attendance: ${row.eligible_days} eligible school days · ${row.class_name||''} ${row.section_name||''}`:row.case_type==='subject_exemption'?`${row.subject_name} · Subject exempt`:`${assessmentName} · ${row.subject_name||'All subjects'} · Assessment excluded`;
            const reason=document.createElement('p');reason.className='mt-2 whitespace-pre-wrap text-sm';reason.textContent=row.reason;
            const audit=document.createElement('p');audit.className='exception-meta';audit.textContent=`Recorded by ${row.created_by_name||'Administrator'}${row.revoked_at?` · Revoked by ${row.revoked_by_name||'Administrator'}: ${row.revoke_reason}`:''}`;
            const badge=document.createElement('span');badge.className=`exception-tag ${row.revoked_at?'exception-revoked':''}`;badge.textContent=row.revoked_at?'Revoked':'Active';
            card.append(name,scope,reason,audit,badge);
            if(!row.revoked_at&&state.data.can_write){const revoke=document.createElement('button');revoke.type='button';revoke.className='exception-revoke block';revoke.textContent='Revoke case';revoke.disabled=state.saving;revoke.addEventListener('click',()=>{state.revoking=row;$('exception-revoke-reason').value='';$('exception-revoke-impact').textContent=row.case_type==='attendance_adjustment'?'Reports will use the class school-day total again. Recorded days attended and marks stay unchanged.':'This restores eligibility. Results may need missing marks and administrator review before they can be published again.';$('exception-revoke-dialog').showModal();});card.append(revoke);}
            $('exception-cases').append(card);
        });
    };
    const load=async()=>{
        const generation=++state.generation;state.data=null;$('exception-save').disabled=true;$('exception-cases').replaceChildren();
        const year=$('exception-year').value;
        try{const data=await request(`exceptional-cases${year?`&academic_year_id=${encodeURIComponent(year)}`:''}`);if(generation!==state.generation)return;
            state.data=data;$('exception-year').replaceChildren(...data.academic_years.map(row=>option(row.name,row.id)));$('exception-year').value=String(data.academic_year_id);
            $('exception-access').textContent=data.can_write?'Admin and Super Admin can add and revoke cases.':'Historical year: only Super Admin can change cases.';
            $('exception-save').disabled=!data.can_write;renderStudents();renderCases();
        }catch(error){if(generation===state.generation)message(error.message,true);}
    };
    $('exception-form').addEventListener('submit',async event=>{
        event.preventDefault();if(!state.data?.can_write||state.saving)return;const year=state.data.academic_year_id;
        const body={academic_year_id:Number(year),student_id:Number($('exception-student').value),case_type:$('exception-type').value,subject_id:$('exception-type').value==='attendance_adjustment'?null:($('exception-subject').value?Number($('exception-subject').value):null),reason:$('exception-reason').value.trim()};
        if(body.case_type!=='subject_exemption')body.assessment_id=Number($('exception-assessment').value);
        if(body.case_type==='attendance_adjustment')body.eligible_days=$('exception-days').value===''?null:Number($('exception-days').value);
        state.saving=true;$('exception-save').disabled=true;$('exception-year').disabled=true;$('exception-error').classList.add('hidden');
        try{const reviewed=globalThis.BMJSImpact?await globalThis.BMJSImpact.review('exception',body):body;if(!reviewed)return;const saved=await request('exceptional-cases','POST',reviewed);$('exception-reason').value='';await load();message(body.case_type==='attendance_adjustment'?saved.message:`${saved.message} ${saved.review_required_results.length} saved result(s) affected.`);}catch(error){message(error.message,true);}
        finally{state.saving=false;$('exception-year').disabled=false;$('exception-save').disabled=!state.data?.can_write;renderCases();}
    });
    $('exception-revoke-form').addEventListener('submit',async event=>{
        event.preventDefault();if(!state.revoking||state.saving)return;state.saving=true;$('exception-revoke-save').disabled=true;$('exception-year').disabled=true;
        try{const result=await request(`exceptional-cases/${state.revoking.id}/revoke`,'POST',{reason:$('exception-revoke-reason').value.trim()});$('exception-revoke-dialog').close();state.revoking=null;await load();message(result.message);}catch(error){$('exception-revoke-dialog').close();message(error.message,true);}finally{state.saving=false;$('exception-revoke-save').disabled=false;$('exception-year').disabled=false;renderCases();}
    });
    $('exception-revoke-cancel').addEventListener('click',()=>$('exception-revoke-dialog').close());
    $('exception-year').addEventListener('change',load);$('exception-student-search').addEventListener('input',renderStudents);
    $('exception-student').addEventListener('change',renderScopes);$('exception-type').addEventListener('change',renderScopes);
    $('exception-search').addEventListener('input',renderCases);$('exception-status').addEventListener('change',renderCases);
    load();
})();
