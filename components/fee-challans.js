(() => {
    const { request, amount, status } = window.BmssFees;
    const byId = id => document.getElementById("fee-" + id);
    const accounts = document.body.dataset.feeRole === "accounts";
    const methods = { one_bill:"1Bill bank statement", bank_receipt:"Bank-stamped voucher", bank_transfer:"Transfer receipt" };
    const dialog = byId("dialog");
    const content = byId("dialog-content");
    const message = byId("dialog-message");
    const today = new Intl.DateTimeFormat("sv-SE", { timeZone: "Asia/Karachi", dateStyle: "short" }).format(new Date());
    let listRequest = 0;
    let openRequest = 0;
    let currentId;
    let saving = false;
    const node = (tag, text = "", className = "") => {
        const item = document.createElement(tag);
        item.textContent = text;
        item.className = className;
        return item;
    };
    const button = (text, type = "button") => {
        const item = node("button", text, type === "submit" ? "planner-button" : "planner-button planner-button-secondary");
        item.type = type;
        return item;
    };
    const field = (text, type, name) => {
        const label = node("label", text, "block text-sm font-semibold");
        const input = node("input", "", "mt-1 block w-full rounded-xl border border-gray-200 px-3 py-2 font-normal");
        input.type = type;
        input.name = name;
        input.required = true;
        label.append(input);
        return { label, input };
    };
    const moneyField = text => {
        const control = field(text, "number", "amount");
        Object.assign(control.input, { min: ".01", max: "9999999.99", step: ".01", inputMode: "decimal" });
        return control;
    };
    const list = async () => {
        const sequence = ++listRequest;
        const params = new URLSearchParams({ status: byId("filter").value, q: byId("search").value.trim() });
        byId("status").textContent = "Loading challans…";
        try {
            const { challans, has_more } = await request("&" + params);
            if (sequence !== listRequest) return;
            const rows = byId("rows");
            rows.replaceChildren();
            if (!challans.length) {
                const empty = rows.insertRow().insertCell();
                empty.colSpan = 6;
                empty.textContent = "No challans match. Try another search or status filter.";
            }
            for (const challan of challans) {
                const row = rows.insertRow();
                for (const text of [
                    `${challan.full_name} · ${challan.admission_number || challan.application_number}`,
                    `${challan.class_name} · ${challan.section_name} / ${challan.academic_year}`,
                    challan.challan_number || "—", status(challan), challan.challan_number ? amount(challan.balance_minor) : "—"
                ]) row.insertCell().textContent = text;
                const control = button("Details");
                control.addEventListener("click", () => open(challan.id));
                row.insertCell().append(control);
            }
            byId("status").textContent = has_more ? "Showing the latest 100 matches. Refine the search to find older challans."
                : challans.length ? `${challans.length} ${challans.length === 1 ? "challan" : "challans"}` : "No challans match these filters.";
        } catch (error) {
            if (sequence === listRequest) byId("status").textContent = error.message;
        }
    };
    const mutate = async (action, payload, submit) => {
        if (saving) return;
        saving = submit.disabled = true;
        message.textContent = "Saving…";
        try {
            await request(`/${currentId}/${action}`, typeof payload === "function" ? await payload() : payload);
            await loadDialog("Saved.");
            await list();
        } catch (error) {
            message.textContent = error.message;
        } finally {
            saving = submit.disabled = false;
        }
    };
    const issueForm = (challan, suggestions) => {
        const form = node("form", "", "planner-form");
        const due = field("Due date", "date", "due_on");
        due.input.min = today;
        due.input.value = challan.due_on && challan.due_on >= today ? challan.due_on : today;
        const tuition = field("Tuition month (if charged)", "month", "tuition_month");
        tuition.input.required = false;
        tuition.input.value = challan.tuition_period?.slice(0,7) || "";
        const consumer = field("HBL consumer number (optional)", "text", "consumer_number");
        consumer.input.required = false;
        consumer.input.maxLength = 80;
        consumer.input.value = challan.consumer_number || "";
        const bill = field("1Bill invoice number (optional)", "text", "bill_number");
        bill.input.required = false;
        bill.input.maxLength = 100;
        bill.input.value = challan.bill_number || "";
        const items = node("div", "", "office-form-grid");
        const controls = {};
        const definitions = [["registration", "Registration fee balance"], ["admission", "Admission fee"],
            ["annual", "Annual fee"], ["tuition", "Tuition fee"], ["security", "Security fee"],
            ["ict", "ICT fee"], ["lms", "LMS charges"], ["arrears", "Arrears"], ["adjustment", "Adjustment"], ["fine", "Fine"]];
        const source = challan.line_items.length ? challan.line_items : suggestions;
        for (const [key, label] of definitions) {
            const charge = moneyField(label + " (PKR)");
            charge.input.min = "0";
            if (key === "adjustment") charge.input.removeAttribute("min");
            charge.input.required = false;
            const item = source.find(entry => new RegExp(`\\b${key === "annual" ? "(annual|resource)" : key}\\b`, "i").test(entry.label));
            charge.input.value = item ? (Number(item.amount_minor) / 100).toFixed(2) : "0.00";
            if (key === "registration" && challan.registration_method) {
                charge.input.value = (Number(challan.registration_balance_minor) / 100).toFixed(2);
                charge.input.readOnly = true;
            }
            controls[key] = { input: charge.input, label };
            items.append(charge.label);
        }
        const legacy = challan.line_items.filter(entry => !/\b(registration|admission|annual|resource|tuition|security|ict|lms|arrears|adjustment|fine)\b/i.test(entry.label));
        const optional = ["ict", "lms", "arrears", "adjustment", "fine"];
        const chargeStatus = node("p", "Loading optional charges…", "text-sm text-bmjs-muted");
        let periodRequest = 0;
        const loadPermissions = async () => {
            const sequence = ++periodRequest;
            for (const key of optional) controls[key].input.readOnly = true;
            try {
                const response = await fetch("api.php?path=fee-charge-periods&month=" + encodeURIComponent(due.input.value.slice(0, 7)), { cache: "no-store" });
                const data = await response.json();
                if (!response.ok) throw new Error(data.error || "Charge settings are unavailable.");
                if (sequence !== periodRequest) return;
                for (const key of optional) controls[key].input.readOnly = !Number(data.charges[key]);
                chargeStatus.textContent = "Optional charges are controlled by Super Admin for the due month.";
            } catch (error) { if (sequence === periodRequest) chargeStatus.textContent = error.message; }
        };
        due.input.addEventListener("change", loadPermissions);
        loadPermissions();
        const submit = button(challan.state === "revision_requested" ? "Issue revised challan" : "Issue challan", "submit");
        form.append(node("h3", "Fee breakdown"), due.label, tuition.label,
            node("p", "A tuition line covers the selected month. If left blank, BMSS uses the due-date month.", "text-sm text-bmjs-muted"),
            consumer.label, bill.label, items, chargeStatus);
        for (const item of legacy) form.append(node("p", `${item.label} · ${amount(item.amount_minor)} (carried forward)`, "text-sm text-bmjs-muted"));
        form.append(submit);
        if (challan.registration_amount_minor != null) {
            form.insertBefore(node("p", `Registration fee ${amount(challan.registration_amount_minor)} · Collected ${amount(challan.registration_collected_minor)} · Remaining ${amount(challan.registration_balance_minor)}`, "text-sm text-bmjs-muted"), due.label);
        }
        form.addEventListener("submit", event => {
            event.preventDefault();
            const charges = Object.values(controls).filter(control => control.input.value !== "" && Number(control.input.value) !== 0)
                .map(control => ({ label: control.label, amount: control.input.value }));
            mutate("issue", { due_on: due.input.value, tuition_month: tuition.input.value,
                consumer_number: consumer.input.value, bill_number: bill.input.value, items: charges }, submit);
        });
        return form;
    };
    const paymentForm = challan => {
        const form = node("form", "", "planner-form");
        const received = moneyField("Verified payment (PKR)");
        received.input.max = (Number(challan.balance_minor) / 100).toFixed(2);
        received.input.value = received.input.max;
        const reference = field("Receipt or transaction reference", "text", "reference");
        reference.input.maxLength = 100;
        const paid = field("Payment date", "date", "paid_on");
        paid.input.value = paid.input.max = today;
        const methodLabel = node("label", "Verification source", "block text-sm font-semibold");
        const method = node("select", "", "mt-1 block rounded-xl border border-gray-200 bg-white px-3 py-2 font-normal");
        for (const [key,label] of Object.entries(methods)) method.add(new Option(label,key));
        method.value = "bank_receipt";
        methodLabel.append(method);
        const evidence = window.BmssReceipt.createField();
        const submit = button("Record verified payment", "submit");
        form.append(node("h3", "Record verified payment"), received.label, methodLabel, reference.label, paid.label, evidence.label, submit);
        form.addEventListener("submit", event => {
            event.preventDefault();
            mutate("payment", async () => ({ amount: received.input.value, reference: reference.input.value, paid_on: paid.input.value,
                method:method.value, evidence:await evidence.encode() }), submit);
        });
        return form;
    };
    const render = (challan, payments, suggestions) => {
        byId("dialog-title").textContent = challan.challan_number || "Admission challan request";
        byId("dialog-subtitle").textContent = `${challan.full_name} · ${challan.admission_number || challan.application_number}`;
        content.append(node("p", status(challan), "font-bold text-bmjs-maroon"));
        if (challan.request_note) content.append(node("p", "Admissions note: " + challan.request_note, "mt-2 text-sm"));
        if (challan.revision_note) content.append(node("p", "Revision note: " + challan.revision_note, "mt-2 text-sm"));
        if (challan.challan_number) {
            content.append(node("p", `Due ${challan.due_on} · Total ${amount(challan.total_minor)} · Paid ${amount(challan.paid_minor)} · Balance ${amount(challan.balance_minor)}`, "mt-2 text-sm"));
            const lineItems = node("ul", "", "mt-2 text-sm");
            for (const item of challan.line_items) lineItems.append(node("li", item.label + " · " + amount(item.amount_minor)));
            content.append(lineItems);
        }
        const links = node("div", "", "mt-3 flex flex-wrap gap-2");
        if (!accounts && (challan.student_id || document.body.dataset.feeRole === "admission_officer")) {
            const record = node("a", challan.student_id ? "Open student record" : "Open application", "planner-button planner-button-secondary");
            record.href = challan.student_id ? "admin-students.php?" + new URLSearchParams({ year: challan.academic_year_id, student: challan.student_id })
                : "admission-applications.php?id=" + encodeURIComponent(challan.application_id);
            links.append(record);
        }
        content.append(links);
        if (payments.length) {
            const ledger = node("ul", "", "mt-3 space-y-2 text-sm");
            for (const payment of payments) {
                const item = node("li",[payment.paid_on,amount(payment.amount_minor),methods[payment.method],payment.payment_reference,payment.verified_by_name].filter(Boolean).join(" · "));
                if (Number(payment.has_evidence)) item.append(window.BmssReceipt.link("fee-challans",challan.id,payment.id));
                ledger.append(item);
            }
            const section = node("section", "", "mt-4");
            section.append(node("h3", "Verified payments"), ledger);
            content.append(section);
        }
        if (accounts && ["requested", "revision_requested"].includes(challan.state)) content.append(issueForm(challan,suggestions));
        if (accounts && challan.state === "issued") content.append(paymentForm(challan));
    };
    const loadDialog = async (success = "") => {
        const sequence = ++openRequest;
        content.replaceChildren();
        message.textContent = "Loading challan…";
        const { challan, payments, suggested_items } = await request("/" + currentId);
        if (sequence !== openRequest || !dialog.open) return;
        render(challan, payments, suggested_items);
        message.textContent = success;
    };
    const open = id => {
        currentId = id;
        byId("dialog-title").textContent = "Challan details";
        byId("dialog-subtitle").textContent = "";
        dialog.showModal();
        loadDialog().catch(error => { if (dialog.open) message.textContent = error.message; });
    };
    dialog.addEventListener("cancel", event => { if (saving) event.preventDefault(); });
    dialog.querySelector("form").addEventListener("submit", event => { if (saving) event.preventDefault(); });
    byId("search-form").addEventListener("submit", event => { event.preventDefault(); list(); });
    byId("filter").addEventListener("change", list);
    byId("export").addEventListener("click", async () => {
        const control = byId("export");
        control.disabled = true;
        try {
            await window.BmssCsv.download('fee-challans', { status: byId("filter").value, q: byId("search").value.trim() });
            byId("status").textContent = "CSV exported for the selected filters.";
        } catch (error) { byId("status").textContent = error.message; }
        finally { control.disabled = false; }
    });
    const requestedFilter = new URLSearchParams(window.location.search).get("status");
    if ([...byId("filter").options].some(option => option.value === requestedFilter)) byId("filter").value = requestedFilter;
    else if (accounts) byId("filter").value = "awaiting_accounts";
    list();
})();
