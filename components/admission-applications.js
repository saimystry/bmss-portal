(() => {
    const byId = name => document.getElementById("app-" + name);
    const dialog = byId("dialog");
    const form = byId("form");
    const { request: fees, amount, status: feeStatus } = window.BmssFees;
    const states = { inquiry: "Inquiry", applied: "Applied", review: "Under review", accepted: "Accepted",
        waitlisted: "Waitlisted", closed: "Closed", enrolled: "Enrolled" };
    let rows = [];
    let classes = [];
    let activeYear;
    let detail;
    let busy = false;
    let sequence = 0;
    const node = (tag, text = "", className = "") => {
        const element = document.createElement(tag);
        element.textContent = text;
        element.className = className;
        return element;
    };
    const button = (text, primary = false) => {
        const control = node("button", text, "planner-button" + (primary ? "" : " planner-button-secondary"));
        control.type = "button";
        return control;
    };
    const link = (label, href) => {
        const control = node("a", label, "planner-button planner-button-secondary");
        control.href = href;
        return control;
    };
    const field = (title, type = "text") => {
        const label = node("label", title);
        const input = node("input");
        input.type = type;
        label.append(input);
        return { label, input };
    };
    const api = async (path, method = "GET", body) => {
        const headers = {};
        if (body !== undefined) {
            const token = await fetch("api.php?path=auth/csrf");
            headers["X-CSRF-Token"] = (await token.json()).csrf_token;
            headers["Content-Type"] = "application/json";
        }
        const response = await fetch("api.php?path=" + path, { cache: "no-store", method, headers,
            ...(body !== undefined ? { body: JSON.stringify(body) } : {}) });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || "The application request failed.");
        return data;
    };
    const value = name => form.elements.namedItem(name).value;
    const set = (name, input) => { form.elements.namedItem(name).value = input ?? ""; };
    const submit = async (action, success) => {
        if (busy) return;
        busy = true;
        byId("save").disabled = true;
        byId("message").textContent = "Saving…";
        try {
            await action();
            byId("message").textContent = success;
            await loadList();
        } catch (error) {
            byId("message").textContent = error.message;
        } finally {
            busy = false;
            byId("save").disabled = false;
        }
    };
    const renderList = () => {
        const filter = byId("filter").value;
        const search = byId("search").value.toLocaleLowerCase().trim();
        const counts = new Map(Object.keys(states).map(key => [key, 0]));
        for (const row of rows) counts.set(row.status, counts.get(row.status) + 1);
        const metrics = byId("metrics");
        metrics.replaceChildren();
        for (const [key, label] of Object.entries(states)) {
            const tile = button(label);
            tile.className = "";
            tile.append(node("strong", counts.get(key)));
            tile.setAttribute("aria-pressed", String(filter === key));
            tile.addEventListener("click", () => {
                byId("filter").value = filter === key ? "" : key;
                renderList();
                byId("filter").focus();
            });
            metrics.append(tile);
        }
        const matches = rows.filter(row => (!filter || filter === row.status) &&
            [row.full_name, row.application_number, row.contact_name, row.contact_phone].join(" ").toLocaleLowerCase().includes(search));
        byId("rows").replaceChildren();
        if (!matches.length) {
            const empty = byId("rows").insertRow().insertCell();
            empty.colSpan = 6;
            empty.textContent = rows.length ? "No applications match. Try another name or status." : "No applications yet. Select New application to get started.";
        }
        for (const row of matches) {
            const tr = byId("rows").insertRow();
            tr.insertCell().append(node("strong", row.full_name), node("p", row.application_number, "text-xs text-bmjs-muted"));
            tr.insertCell().textContent = [row.class_name, row.section_name, row.academic_year].filter(Boolean).join(" · ");
            tr.insertCell().append(node("span", states[row.status], "office-badge"));
            tr.insertCell().textContent = Number(row.missing_documents) ? `${row.missing_documents} awaiting verification` : "None pending";
            tr.insertCell().textContent = row.fee_state ? feeStatus({ payment_status: row.fee_state }) : "—";
            const open = button("Open");
            open.setAttribute("aria-label", "Open application for " + row.full_name);
            open.addEventListener("click", () => openRecord(row.id));
            tr.insertCell().append(open);
        }
        byId("list-status").textContent = matches.length ? `${matches.length} of ${rows.length} applications` : "No applications match.";
    };
    const loadList = async () => {
        const { applications, active_year } = await api("applications");
        rows = applications;
        activeYear = active_year;
        byId("new").disabled = !activeYear;
        renderList();
    };
    const switchTab = tab => {
        for (const control of dialog.querySelectorAll("[data-app-tab]")) {
            const current = control.dataset.appTab === tab;
            control.setAttribute("aria-pressed", String(current));
            byId(control.dataset.appTab).hidden = !current;
        }
        form.hidden = tab === "handoff";
        byId("save-row").hidden = detail?.application.status === "enrolled" ? tab !== "documents"
            : Boolean(detail && detail.application.year_status !== "active");
    };
    const addDocument = (record = {}) => {
        const row = node("div", "", "office-doc-row office-block");
        const title = field("Document");
        title.input.value = record.title || "";
        title.input.maxLength = 120;
        const status = node("label", "Status");
        const state = node("select");
        for (const option of ["missing", "received", "verified"]) state.add(new Option(option[0].toUpperCase() + option.slice(1), option));
        state.value = record.state || "missing";
        status.append(state);
        const required = field("Required", "checkbox");
        required.input.checked = Boolean(Number(record.is_required));
        const remove = button("Remove");
        remove.addEventListener("click", () => row.remove());
        row.append(title.label, status, required.label, remove);
        if (record.verified_by_name) row.append(node("small", "Verified by " + record.verified_by_name, "text-bmjs-muted"));
        byId("checklist").append(row);
    };
    const buildHandoff = () => {
        const target = byId("handoff");
        target.replaceChildren();
        const app = detail?.application;
        const challan = detail?.challan;
        if (!app || app.status !== "accepted" && app.status !== "enrolled") {
            target.append(node("p", "Save the application as Accepted and select a placement to request its first challan.", "office-note"));
            return;
        }
        const block = node("section", "", "office-block");
        block.append(node("h3", "First challan"));
        target.append(block);
        if (!challan) {
            const { label, input } = field("Note to Accounts (optional)");
            input.maxLength = 500;
            const send = button("Request first challan", true);
            send.disabled = app.year_status !== "active";
            send.addEventListener("click", () => submit(async () => {
                await fees("", { application_id: app.id, note: input.value });
                await refreshDetail(app.id, "handoff");
            }, "Challan request sent to Accounts."));
            block.append(label, send);
            return;
        }
        block.append(node("p", feeStatus(challan), "office-note"));
        if (challan.challan_number) block.append(node("p",
            `${challan.challan_number} · Total ${amount(challan.total_minor)} · Balance ${amount(challan.balance_minor)}`, "office-note"));
        if (challan.state === "issued" && Number(challan.paid_minor) === 0) {
            const revise = field("Correction for Accounts");
            revise.input.maxLength = 500;
            const send = button("Request revision");
            send.addEventListener("click", () => submit(async () => {
                await fees(`/${challan.id}/revise`, { note: revise.input.value });
                await refreshDetail(app.id, "handoff");
            }, "Revision requested."));
            block.append(revise.label, send);
        }
        if (app.student_id) {
            if (app.provisional_until) target.append(node("p", `Provisional until ${app.provisional_until} · ${app.provisional_reason}`, "office-note"));
            target.append(link("Open student record", "admin-students.php?" + new URLSearchParams({ year: app.academic_year_id, student: app.student_id })));
        } else if (challan.state === "paid" && app.year_status === "active") {
            const enrollment = node("section", "", "office-block");
            const number = field("Admission number");
            number.input.maxLength = 80;
            const deadline = field("Provisional deadline (optional)", "date");
            const reason = field("Provisional reason (optional)");
            reason.input.maxLength = 500;
            const confirm = button("Confirm enrollment", true);
            confirm.addEventListener("click", () => submit(async () => {
                await api(`applications/${app.id}/enroll`, "POST", { admission_number: number.input.value,
                    provisional_until: deadline.input.value || null, provisional_reason: reason.input.value || null });
                await refreshDetail(app.id, "handoff");
            }, "Student enrolled. The first challan is linked to the student record."));
            enrollment.append(node("h3", "Confirm enrollment"), node("p", "Enter a provisional deadline and reason if required documents are still pending.", "office-note"),
                number.label, deadline.label, reason.label, confirm);
            target.append(enrollment);
        }
    };
    const registrationInputs = () => {
        const method = value("registration_method");
        for (const [name, allowed] of [["registration_amount", Boolean(method)], ["registration_collected", ["office","bank_transfer"].includes(method)], ["registration_reference", ["office","bank_transfer"].includes(method)]]) {
            const input = form.elements.namedItem(name);
            input.closest("label").hidden = !allowed;
        }
        const total = Number(value("registration_amount"));
        const collected = method === "on_challan" ? 0 : Number(value("registration_collected"));
        byId("registration-balance").textContent = method && total > 0 && collected >= 0 && collected <= total
            ? `Registration balance for first challan: ${amount(Math.round((total - collected) * 100))}` : "";
    };
    const populate = (record, tab = "intake") => {
        detail = record;
        const app = record?.application;
        const readOnly = app && (app.status === "enrolled" || app.year_status !== "active");
        form.reset();
        byId("title").textContent = app?.full_name || "New application";
        byId("subtitle").textContent = app ? `${app.application_number} · ${app.academic_year}` : activeYear?.name || "";
        const placement = form.elements.namedItem("section_id");
        placement.replaceChildren(new Option("Select later", ""));
        for (const item of classes) for (const section of item.sections) {
            if ((Number(item.is_active) && Number(section.is_active)) || String(section.id) === String(app?.section_id)) {
                placement.add(new Option(`${item.name} · ${section.name}`, section.id));
            }
        }
        const statuses = form.elements.namedItem("status");
        statuses.replaceChildren(...Object.entries(states).filter(([key]) => key !== "enrolled" || app?.status === key)
            .map(([key, label]) => new Option(label, key)));
        for (const name of ["full_name","contact_name","contact_phone","section_id","registration_method","registration_reference"]) set(name, app?.[name]);
        for (const name of ["date_of_birth","gender","phone"]) set(name, app?.profile[name]);
        for (const input of form.querySelectorAll("[data-family]")) input.value = app?.profile.family[input.name] || "";
        set("status", app?.status || "inquiry");
        set("registration_amount", app?.registration_amount_minor ? (Number(app.registration_amount_minor) / 100).toFixed(2) : "");
        const collected = app?.registration_collected_minor ?? (["office", "bank_transfer"].includes(app?.registration_method) ? app?.registration_amount_minor : null);
        set("registration_collected", collected != null ? (Number(collected) / 100).toFixed(2) : "");
        registrationInputs();
        for (const input of byId("intake").querySelectorAll("input, select")) input.disabled = Boolean(readOnly);
        for (const name of ["status", "section_id", "registration_method", "registration_amount", "registration_collected"]) {
            if (record?.challan) form.elements.namedItem(name).disabled = true;
        }
        byId("checklist").replaceChildren();
        const starter = ["Birth certificate or B-Form", "Parent or guardian identification", "Previous report card", "Student photo"];
        for (const doc of record ? record.documents : starter.map(title => ({ title }))) addDocument(doc);
        const docsLocked = app && app.year_status !== "active" && app.status !== "enrolled";
        for (const control of byId("documents").querySelectorAll("input, select, button")) control.disabled = Boolean(docsLocked);
        byId("save").textContent = app?.status === "enrolled" ? "Save checklist" : "Save application";
        buildHandoff();
        switchTab(tab);
    };
    const refreshDetail = async (id, tab) => {
        const current = ++sequence;
        const record = await api("applications/" + id);
        if (current === sequence && dialog.open) populate(record, tab);
    };
    const openRecord = async id => {
        if (dialog.open) return;
        byId("message").textContent = "";
        populate(null);
        dialog.showModal();
        if (!id) return;
        form.hidden = true;
        byId("message").textContent = "Loading application…";
        try {
            await refreshDetail(id, "intake");
            byId("message").textContent = "";
        } catch (error) { byId("message").textContent = error.message; }
    };
    form.noValidate = true;
    form.addEventListener("submit", event => {
        event.preventDefault();
        const app = detail?.application;
        const documents = [...byId("checklist").children].map(row => ({
            title: row.querySelector("input[type=text]").value,
            state: row.querySelector("select").value,
            is_required: row.querySelector("input[type=checkbox]").checked
        }));
        if (app?.status === "enrolled") {
            submit(async () => {
                await api(`applications/${app.id}/documents`, "PUT", { documents });
                await refreshDetail(app.id, "documents");
            }, "Checklist saved.");
            return;
        }
        const values = {};
        for (const name of ["full_name","contact_name","contact_phone","date_of_birth","status","section_id","gender","phone",
            "registration_method","registration_amount","registration_collected","registration_reference"]) values[name] = value(name);
        values.family = Object.fromEntries([...form.querySelectorAll("[data-family]")].map(input => [input.name, input.value]));
        values.documents = documents;
        submit(async () => {
            const saved = await api(app ? "applications/" + app.id : "applications", app ? "PUT" : "POST", values);
            await refreshDetail(saved.id, "intake");
        }, "Application saved.");
    });
    for (const control of dialog.querySelectorAll("[data-app-tab]")) control.addEventListener("click", () => switchTab(control.dataset.appTab));
    dialog.addEventListener("close", () => { sequence++; });
    dialog.addEventListener("cancel", event => { if (busy) event.preventDefault(); });
    dialog.querySelector("form[method=dialog]").addEventListener("submit", event => { if (busy) event.preventDefault(); });
    form.elements.namedItem("registration_method").addEventListener("change", registrationInputs);
    for (const name of ["registration_amount", "registration_collected"]) form.elements.namedItem(name).addEventListener("input", registrationInputs);
    byId("filter").append(...Object.entries(states).map(([key, label]) => new Option(label, key)));
    byId("filter").addEventListener("change", renderList);
    byId("search").addEventListener("input", renderList);
    byId("new").disabled = true;
    byId("new").addEventListener("click", () => openRecord(null));
    byId("add-doc").addEventListener("click", () => { if (byId("checklist").children.length < 30) addDocument(); });
    Promise.all([api("students/setup"), loadList()]).then(([setup]) => {
        classes = setup.classes;
        const requested = new URLSearchParams(window.location.search).get("id");
        if (/^\d+$/.test(requested || "")) openRecord(requested);
    }).catch(error => { byId("list-status").textContent = error.message; });
})();
