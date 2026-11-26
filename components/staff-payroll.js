(() => {
    const byId = id => document.getElementById("payroll-" + id);
    const role = document.body.dataset.payrollRole;
    const user = Number(document.body.dataset.payrollUser);
    const accounts = role === "accounts";
    const dialog = byId("dialog");
    const detail = byId("detail");
    const message = byId("message");
    const status = byId("status");
    const today = new Intl.DateTimeFormat("sv-SE", { timeZone: "Asia/Karachi", dateStyle: "short" }).format(new Date());
    const pkr = new Intl.NumberFormat("en-PK", { style: "currency", currency: "PKR" });
    const amount = minor => pkr.format(Number(minor || 0) / 100);
    const state = text => text[0].toUpperCase() + text.slice(1);
    const adjustments = { allowance: "Allowances", deduction: "Deductions", tax: "Tax withheld", advance: "Salary advances", attendance: "Attendance / leave deduction" };
    const node = (tag, text = "", className = "") => {
        const result = document.createElement(tag);
        result.textContent = text;
        result.className = className;
        return result;
    };
    const button = (text, primary = false) => {
        const result = node("button", text, primary ? "planner-button" : "planner-button planner-button-secondary");
        result.type = "button";
        return result;
    };
    const field = (text, type, value = "") => {
        const label = node("label", text);
        const input = node("input");
        input.type = type;
        input.value = value;
        label.append(input);
        return { label, input };
    };
    const api = async (path = "", body) => {
        const headers = {};
        if (body !== undefined) {
            headers["Content-Type"] = "application/json";
            headers["X-CSRF-Token"] = (await (await fetch("api.php?path=auth/csrf")).json()).csrf_token;
        }
        const response = await fetch("api.php?path=payroll" + path, {
            cache:"no-store", headers, ...(body !== undefined ? { method:"POST", body:JSON.stringify(body) } : {})
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || "Payroll request failed.");
        return data;
    };
    const run = async (control, feed, action) => {
        if (control.disabled) return;
        control.disabled = true;
        feed.textContent = "Working…";
        try { feed.textContent = await action(); }
        catch (error) { feed.textContent = error.message; }
        finally { control.disabled = false; }
    };
    const loadList = async () => {
        const { batches } = await api();
        const table = byId("sheets");
        table.replaceChildren();
        for (const batch of batches) {
            const row = table.insertRow();
            for (const value of [batch.period.slice(0,7), state(batch.state), batch.reviewer_name, batch.employees,
                amount(batch.net_minor), `${batch.paid_count} / ${batch.employees}`]) row.insertCell().textContent = value;
            const open = button("Open sheet");
            open.addEventListener("click", () => openBatch(batch.id));
            row.insertCell().append(open);
        }
        if (!batches.length) {
            const cell = table.insertRow().insertCell();
            cell.colSpan = 7;
            cell.textContent = "No salary sheets available.";
        }
    };
    const printPayslip = (batch, entry) => {
        const frame = node("iframe");
        frame.title = "Printable employee payslip";
        frame.style.cssText = "position:fixed;width:1px;height:1px;bottom:0;border:0";
        document.body.append(frame);
        const doc = frame.contentDocument;
        doc.title = "Payslip " + batch.period.slice(0, 7);
        const style = doc.createElement("style");
        style.textContent = "body{font:15px Arial;margin:2rem}table{width:100%;max-width:40rem;border-collapse:collapse}td{padding:.55rem;border-bottom:1px solid #ddd}td+td{text-align:right}";
        doc.head.append(style);
        const write = (tag, text) => { const item=doc.createElement(tag); item.textContent=text; doc.body.append(item); };
        write("h1","Benchmark School System · Staff Payslip");
        write("p", `${entry.employee_name} · ${entry.employee_number || "Employee profile"} · ${batch.period.slice(0,7)}`);
        const table = doc.createElement("table");
        for (const [label, value] of [["Base salary",entry.base_minor],
            ...Object.entries(adjustments).map(([key,label]) => [label,entry[key+"_minor"]]),["Net salary",entry.net_minor]]) {
            const row = table.insertRow();
            row.insertCell().textContent = label;
            row.insertCell().textContent = amount(value);
        }
        doc.body.append(table);
        write("p", entry.paid_on ? "Paid on " + entry.paid_on : "Approved · Payment pending");
        frame.contentWindow.addEventListener("afterprint", () => frame.remove(), { once:true });
        frame.contentWindow.focus();
        frame.contentWindow.print();
    };
    let sequence = 0;
    const mutate = (control, id, action, payload, success) => run(control, message, async () => {
        await api(`/${id}/${action}`, payload);
        await Promise.all([loadBatch(id), loadList()]);
        return success;
    });
    const renderEntry = (batch, row, container) => {
        container.replaceChildren();
        const edit = accounts && ["draft","returned"].includes(batch.state);
        const canPay = accounts && batch.state === "approved" && !row.paid_on;
        const box = node("section", "", "office-block");
        box.append(node("h3", row.employee_name), node("p", `Base ${amount(row.base_minor)} · Net ${amount(row.net_minor)}`, "office-note"));
        if (edit) {
            const grid = node("div", "", "office-form-grid");
            const controls = {};
            for (const [key, label] of Object.entries(adjustments)) {
                const item = field(label + " (PKR)", "number", (Number(row[key+"_minor"])/100).toFixed(2));
                item.input.min = "0"; item.input.step = ".01";
                controls[key] = item.input;
                grid.append(item.label);
            }
            const save = button("Save adjustments", true);
            save.addEventListener("click", () => mutate(save, batch.id, "entry", {
                entry_id:row.id, ...Object.fromEntries(Object.entries(controls).map(([key,input]) => [key,input.value]))
            }, "Adjustments saved."));
            box.append(grid, save);
        }
        if (canPay) {
            const grid = node("div", "", "office-form-grid");
            const date = field("Payment date", "date", today);
            date.input.max = today;
            const reference = field("Payment reference", "text");
            reference.input.maxLength = 100;
            grid.append(date.label, reference.label);
            const save = button("Mark paid", true);
            save.addEventListener("click", () => mutate(save, batch.id, "paid", { entry_id:row.id,
                paid_on:date.input.value, reference:reference.input.value }, "Payment recorded."));
            box.append(grid, save);
        }
        if (row.paid_on) box.append(node("p", `Paid on ${row.paid_on}${accounts ? " · " + row.payment_reference : ""}`, "office-note"));
        if (accounts && batch.state === "approved") {
            const print = button("Print payslip");
            print.addEventListener("click", () => printPayslip(batch, row));
            box.append(print);
        }
        container.append(box);
    };
    const renderBatch = ({ batch, entries }) => {
        byId("title").textContent = "Salary sheet · " + batch.period.slice(0,7);
        byId("subtitle").textContent = `${state(batch.state)} · Reviewer ${batch.reviewer_name}`;
        if (batch.review_note) detail.append(node("p", "Reviewer note: " + batch.review_note, "office-note"));
        if (accounts && ["draft","returned"].includes(batch.state)) {
            const send = button("Submit for review", true);
            send.addEventListener("click", () => mutate(send, batch.id, "submit", {}, "Salary sheet submitted."));
            detail.append(send);
        }
        if (["hr","accounts"].includes(role) && batch.state === "submitted" && Number(batch.reviewer_id) === user) {
            const block = node("section", "", "office-block");
            const note = field("Review note or return instructions", "text");
            note.input.maxLength = 500;
            const accept = button("Approve", true);
            const returnSheet = button("Return for correction");
            accept.addEventListener("click", () => mutate(accept, batch.id, "review",{ decision:"approved", note:note.input.value },"Salary sheet approved."));
            returnSheet.addEventListener("click", () => mutate(returnSheet,batch.id,"review",{ decision:"returned",note:note.input.value },"Salary sheet returned."));
            block.append(note.label,accept,returnSheet);
            detail.append(block);
        }
        const wrapper = node("div", "", "student-details-table");
        const table = node("table");
        const headers = table.createTHead().insertRow();
        for (const label of ["Employee","Base","Allowances","Deductions","Tax","Advances","Attendance / leave","Net","Payment","Action"]) {
            const header = node("th",label);
            header.scope = "col";
            headers.append(header);
        }
        const body = table.createTBody();
        const editor = node("div");
        for (const entry of entries) {
            const row = body.insertRow();
            const values = [entry.employee_name,amount(entry.base_minor),...Object.keys(adjustments).map(key=>amount(entry[key+"_minor"])),
                amount(entry.net_minor),entry.paid_on ? "Paid" : "Pending"];
            for (const value of values) row.insertCell().textContent = value;
            const open = button("Details");
            open.addEventListener("click",()=>renderEntry(batch,entry,editor));
            row.insertCell().append(open);
        }
        wrapper.append(table);
        detail.append(wrapper, editor);
    };
    const loadBatch = async id => {
        const request = ++sequence;
        const data = await api("/" + id);
        if (request !== sequence || !dialog.open) return;
        detail.replaceChildren();
        renderBatch(data);
    };
    const openBatch = async id => {
        detail.replaceChildren();
        message.textContent = "Loading salary sheet…";
        byId("title").textContent = "Salary sheet";
        byId("subtitle").textContent = "";
        dialog.showModal();
        try { await loadBatch(id); message.textContent = ""; }
        catch (error) { message.textContent = error.message; }
    };
    dialog.addEventListener("close",()=>{sequence++;detail.replaceChildren();});
    if (accounts) {
        const salary = byId("salary");
        const reviewer = byId("reviewer");
        const generate = byId("generate");
        const recurring = byId("recurring");
        const schedule = byId("schedule");
        const recurringSubmit = recurring.querySelector("button");
        const loadHistory = async () => {
            const id = salary.elements.employee_id.value;
            const list = byId("history");
            list.replaceChildren();
            recurring.reset();
            recurringSubmit.disabled = true;
            if (!id) return;
            const [{ history }, { recurring: defaults }] = await Promise.all([api("/salary/" + id), api("/recurring/" + id)]);
            if (id !== salary.elements.employee_id.value) return;
            for (const key of ["allowance","deduction","tax"]) recurring.elements[key].value = defaults ? (Number(defaults[key+"_minor"])/100).toFixed(2) : "";
            recurringSubmit.disabled = false;
            for (const item of history) list.append(node("li",
                `${item.effective_month.slice(0,7)} · ${amount(item.salary_minor)}${item.note ? " · " + item.note : ""}`, "py-2 text-sm"));
            if (!history.length) list.append(node("li","No salary records yet.","office-note"));
        };
        salary.elements.employee_id.addEventListener("change",()=>loadHistory().catch(error=>{status.textContent=error.message;}));
        salary.addEventListener("submit",event=>{
            event.preventDefault();
            run(salary.querySelector("button"),status,async()=>{
                await api("/salary/"+salary.elements.employee_id.value,Object.fromEntries(new FormData(salary)));
                await loadHistory();
                return "Salary history updated.";
            });
        });
        reviewer.addEventListener("submit",event=>{
            event.preventDefault();
            run(reviewer.querySelector("button"),status,async()=>{
                await api("/setup",{reviewer_id:reviewer.elements.reviewer_id.value});
                return "Reviewer saved.";
            });
        });
        recurring.addEventListener("submit",event=>{
            event.preventDefault();
            const employee = salary.elements.employee_id.value;
            if (!employee) return;
            const values = Object.fromEntries(new FormData(recurring));
            run(recurringSubmit,status,async()=>{
                await api("/recurring/"+employee,values);
                return "Recurring payroll defaults saved.";
            });
        });
        schedule.addEventListener("submit",event=>{
            event.preventDefault();
            run(schedule.querySelector("button"),status,async()=>{
                await api("/schedule",{enabled:schedule.elements.enabled.checked,day:schedule.elements.day.value});
                return schedule.elements.enabled.checked ? "Automatic payroll draft schedule saved." : "Automatic payroll drafts disabled.";
            });
        });
        generate.addEventListener("submit",event=>{
            event.preventDefault();
            run(generate.querySelector("button"),status,async()=>{
                const result = await api("/generate",{month:generate.elements.month.value});
                await loadList();
                await openBatch(result.id);
                return result.missing_salaries ? `Salary sheet prepared. ${result.missing_salaries} active users have no salary for this period.` : "Salary sheet prepared.";
            });
        });
        api("/setup").then(data=>{
            salary.elements.employee_id.replaceChildren(new Option("Select staff member",""),...data.staff.map(item=>new Option(item.display_name,item.id)));
            reviewer.elements.reviewer_id.replaceChildren(new Option("Select reviewer",""),...data.reviewers
                .filter(item=>Number(item.id)!==user).map(item=>new Option(item.display_name,item.id)));
            reviewer.elements.reviewer_id.value=data.reviewer_id||"";
            schedule.elements.enabled.checked=Boolean(data.automation.auto_day);
            schedule.elements.day.value=Number(data.automation.auto_day)===31 || !data.automation.auto_day ? "last" : String(data.automation.auto_day);
            for(const form of [salary,reviewer,generate,schedule]) form.querySelector("button").disabled=false;
        }).catch(error=>{status.textContent=error.message;});
    }
    loadList().catch(error=>{status.textContent=error.message;});
})();
