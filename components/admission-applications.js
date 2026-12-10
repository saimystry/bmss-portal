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
    let contactRole = "father";
    const contactDrafts = new Map();
    let proofUrl = null;
    const proofInput = () => byId("proof-file");
    const proofBytes = async () => {
        const file = proofInput().files[0];
        if (!file) return null;
        if (file.size > 3*1024*1024 || !["image/jpeg","image/png","application/pdf"].includes(file.type)) throw new Error("Choose a JPG, PNG or PDF up to 3 MB.");
        return new Promise((resolve,reject) => { const reader=new FileReader();reader.onload=()=>resolve(reader.result.split(",")[1]);reader.onerror=()=>reject(new Error("Could not read payment proof."));reader.readAsDataURL(file); });
    };
    const proofState = () => {
        const method = value("registration_method");
        const hasPayment = ["office","bank_transfer"].includes(method);
        byId("proof-area").hidden = !hasPayment;
        const app = detail?.application;
        const current = app?.registration_proof && method === app.registration_method &&
            Math.round(Number(value("registration_amount"))*100) === Number(app.registration_amount_minor) &&
            Math.round(Number(value("registration_collected"))*100) === Number(app.registration_collected_minor) && value("registration_reference").trim() === (app.registration_reference || "");
        byId("proof-rule").textContent = method === "office" ? "Optional for cash · follow-up required" : "Required for bank transfer";
        const selected = Boolean(proofInput().files[0]);
        byId("proof-status").textContent = selected ? "Proof selected. Save to attach it to this payment." : current ? "Payment proof saved." : method === "office" ? "Payment proof missing. You can save now and attach the cash receipt later." : "Attach payment proof before saving this bank transfer.";
        byId("proof-status").className = !selected && !current ? "admissions-proof-missing" : "admissions-proof-ready";
        byId("proof-saved").hidden = !current;
        if (current) byId("proof-saved").href = "api.php?path=applications/" + app.id + "/registration-proof";
        byId("proof-save").hidden = !selected || !app;
        byId("proof-save").disabled = Boolean(app && (method !== app.registration_method ||
            Math.round(Number(value("registration_amount"))*100) !== Number(app.registration_amount_minor) ||
            Math.round(Number(value("registration_collected"))*100) !== Number(app.registration_collected_minor) || value("registration_reference").trim() !== (app.registration_reference || "")));
    };
    const clearProof = () => {
        if (proofUrl) URL.revokeObjectURL(proofUrl);
        proofUrl = null;proofInput().value="";byId("proof-preview").replaceChildren();byId("proof-preview").hidden=true;byId("proof-remove").hidden=true;
    };
    const previewProof = () => {
        if (proofUrl) URL.revokeObjectURL(proofUrl);
        proofUrl = null;byId("proof-preview").replaceChildren();byId("proof-preview").hidden=true;
        const file=proofInput().files[0];
        if (file && (file.size > 3*1024*1024 || !["image/jpeg","image/png","application/pdf"].includes(file.type))) {
            clearProof();byId("message").textContent="Choose a JPG, PNG or PDF up to 3 MB.";proofState();return;
        }
        if(file){proofUrl=URL.createObjectURL(file);const preview=node(file.type==="application/pdf"?"iframe":"img");preview.src=proofUrl;preview.title="Registration payment proof preview";preview.alt="Registration payment proof";byId("proof-preview").append(preview);byId("proof-preview").hidden=false;}
        byId("proof-remove").hidden=!file;proofState();
    };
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
    const intakeFields = ["visited_on", "contact_type", "contact_relationship", "father_status", "mother_status", "age_at_visit", "previous_school", "residence", "test_on", "test_time", "test_status", "test_result", "intake_notes"];
    const localToday = () => new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Karachi", year: "numeric", month: "2-digit", day: "2-digit" }).format(new Date());
    const contactInputs = () => {
        const type = value("contact_type");
        const unavailable = value("father_status") !== "alive" || value("mother_status") !== "alive";
        const guardianNeeded = unavailable || type === "legal_guardian";
        byId("contact-name-label").textContent = type === "mother" ? "Mother’s name" : type === "legal_guardian" ? "Legal guardian’s name" : "Father’s name";
        byId("contact-relation").hidden = type !== "legal_guardian";
        form.elements.namedItem("contact_relationship").required = type === "legal_guardian";
        for (const input of form.querySelectorAll("[data-family]")) {
            const parent = input.name.match(/^(father|mother)_/)?.[1];
            if (parent) {
                const available = value(parent + "_status") === "alive";
                input.closest("label").hidden = !available || (type === "legal_guardian" && !unavailable);
                input.required = unavailable && available && [parent + "_name", parent + "_phone"].includes(input.name);
            }
            if (input.name.startsWith("guardian_")) {
                input.closest("label").hidden = !guardianNeeded;
                input.required = guardianNeeded && ["guardian_name", "guardian_phone", "guardian_relationship"].includes(input.name);
            }
        }
        for (const group of form.querySelectorAll("[data-family-group]")) {
            group.hidden = [...group.querySelectorAll("[data-family]")].every(input => input.closest("label").hidden);
        }
        for (const option of form.elements.namedItem("contact_type").options) {
            if (["father", "mother"].includes(option.value)) option.disabled = value(option.value + "_status") !== "alive";
        }
        byId("parent-status-note").hidden = !unavailable;
        byId("parent-status-note").textContent = unavailable ? "Record the available parent’s details and an additional guardian’s name, phone and relationship in Family and emergency contacts. Unavailable parents cannot be the primary contact." : "";
        contactRole = type;
        syncPrimaryContact();
    };
    const syncPrimaryContact = () => {
        const prefix = value("contact_type") === "legal_guardian" ? "guardian" : value("contact_type");
        set(prefix + "_name", value("contact_name"));
        set(prefix + "_phone", value("contact_phone"));
        if (prefix === "guardian") set("guardian_relationship", value("contact_relationship"));
    };
    const ageInput = () => {
        const dob = value("date_of_birth"), visit = value("visited_on");
        const input = form.elements.namedItem("age_at_visit");
        input.readOnly = Boolean(dob);
        if (dob && visit && dob <= visit) {
            const birth = new Date(dob + "T00:00:00Z"), at = new Date(visit + "T00:00:00Z");
            let months = (at.getUTCFullYear() - birth.getUTCFullYear()) * 12 + at.getUTCMonth() - birth.getUTCMonth();
            if (at.getUTCDate() < birth.getUTCDate()) months--;
            input.value = (months / 12).toFixed(1);
        } else if (dob) input.value = "";
    };
    const testInputs = () => {
        const awaiting = value("test_status") !== "done";
        if (awaiting) set("test_result", "awaiting");
        form.elements.namedItem("test_result").disabled = awaiting || Boolean(detail && (detail.application.status === "enrolled" || detail.application.year_status !== "active"));
    };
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
            [row.full_name, row.application_number, row.contact_name, row.contact_phone, row.intake?.previous_school].join(" ").toLocaleLowerCase().includes(search));
        byId("rows").replaceChildren();
        if (!matches.length) {
            const empty = byId("rows").insertRow().insertCell();
            empty.colSpan = 8;
            empty.textContent = rows.length ? "No applications match. Try another name or status." : "No applications yet. Select New application to get started.";
        }
        for (const row of matches) {
            const tr = byId("rows").insertRow();
            const missingProof = ["office","bank_transfer"].includes(row.registration_method) && !Number(row.has_registration_proof);
            tr.classList.toggle("admissions-proof-pending-row", missingProof);
            tr.insertCell().append(node("strong", row.full_name), node("p", row.application_number, "text-xs text-bmjs-muted"));
            if (missingProof) tr.cells[0].append(node("span", "Payment proof missing", "admissions-proof-badge"));
            const intake = row.intake || {};
            const visit = tr.insertCell();
            visit.append(node("span", intake.visited_on || "—"), node("p", [row.contact_name, row.contact_phone].filter(Boolean).join(" · "), "text-xs text-bmjs-muted"));
            if (intake.previous_school) tr.cells[0].append(node("p", intake.previous_school, "text-xs text-bmjs-muted"));
            tr.insertCell().textContent = [row.class_name, row.section_name, row.academic_year].filter(Boolean).join(" · ");
            const test = tr.insertCell();
            test.append(node("span", intake.test_status === "done" ? "Done" : "Awaiting"), node("p", [intake.test_on, intake.test_time].filter(Boolean).join(" · ") || "Not scheduled", "text-xs text-bmjs-muted"));
            test.append(node("p", "Result: " + ({ passed: "Passed", failed: "Failed", awaiting: "Awaiting" }[intake.test_result] || "Awaiting"), "text-xs text-bmjs-muted"));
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
    const documentProgress = () => {
        const items = [...byId("checklist").children];
        const required = items.filter(row => row.querySelector("input[type=checkbox]").checked);
        const verified = required.filter(row => row.querySelector("select").value === "verified").length;
        byId("doc-progress").textContent = required.length ? `${verified} / ${required.length} required verified` : "No required documents";
        byId("doc-progress").classList.toggle("is-complete", required.length > 0 && verified === required.length);
    };
    const addDocument = (record = {}) => {
        const row = node("div", "", "admissions-doc-row");
        const title = field("Document");
        title.label.className = "admissions-doc-name";
        title.label.firstChild.textContent = "";
        title.input.setAttribute("aria-label", "Document name");
        title.input.placeholder = "Document name";
        title.input.value = record.title || "";
        title.input.maxLength = 120;
        const status = node("label", "Status");
        status.className = "admissions-doc-status";
        const state = node("select");
        for (const option of ["missing", "received", "verified"]) state.add(new Option(option[0].toUpperCase() + option.slice(1), option));
        state.value = record.state || "missing";
        state.setAttribute("aria-label", "Collection status for " + (record.title || "document"));
        row.dataset.state = state.value;
        state.addEventListener("change", () => { row.dataset.state = state.value; documentProgress(); });
        status.append(state);
        const required = field("Required", "checkbox");
        required.label.className = "admissions-doc-required";
        required.input.setAttribute("aria-label", "Required document: " + (record.title || "new document"));
        required.input.checked = Boolean(Number(record.is_required));
        required.input.addEventListener("change", documentProgress);
        const remove = button("×");
        remove.className = "admissions-doc-remove";
        remove.title = "Remove document";
        remove.setAttribute("aria-label", "Remove " + (record.title || "document"));
        remove.addEventListener("click", () => { row.remove(); documentProgress(); });
        row.append(title.label, status, required.label, remove);
        if (record.verified_by_name) row.append(node("small", "Verified by " + record.verified_by_name, "text-bmjs-muted"));
        byId("checklist").append(row);
        documentProgress();
    };
    const buildHandoff = () => {
        const target = byId("handoff");
        target.replaceChildren();
        const app = detail?.application;
        const challan = detail?.challan;
        if (!app || app.status !== "accepted" && app.status !== "enrolled") {
            const decision = node("section", "", "office-block admissions-decision-panel");
            decision.append(node("h3", "Application decision"));
            decision.append(node("p", "In Applicant → Visit and placement, set Application status to Accepted, choose the expected class and section, then Save application. Once saved, return here to request the first challan.", "office-note"));
            const review = button("Go to application decision", true);
            review.addEventListener("click", () => {
                switchTab("intake");
                const status = form.elements.namedItem("status");
                status.closest("fieldset").scrollIntoView({ block: "center", behavior: "smooth" });
                status.focus({ preventScroll: true });
            });
            decision.append(review);
            target.append(decision);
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
        proofState();
    };
    const populate = (record, tab = "intake") => {
        detail = record;
        for (const control of dialog.querySelectorAll("[data-app-tab]")) control.disabled = false;
        const app = record?.application;
        const readOnly = app && (app.status === "enrolled" || app.year_status !== "active");
        form.reset();
        clearProof();
        contactDrafts.clear();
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
        for (const name of intakeFields) set(name, app?.profile.intake?.[name]);
        set("visited_on", app?.profile.intake?.visited_on || app?.created_at?.slice(0, 10) || localToday());
        set("contact_type", app?.profile.intake?.contact_type || "father");
        set("father_status", app?.profile.father_status || "alive");
        set("mother_status", app?.profile.mother_status || "alive");
        set("test_status", app?.profile.intake?.test_status || "awaiting");
        set("test_result", app?.profile.intake?.test_result || "awaiting");
        set("residence", app?.profile.intake?.residence || app?.profile.family.home_address || "");
        for (const input of form.querySelectorAll("[data-family]")) input.value = app?.profile.family[input.name] || "";
        set("status", app?.status || "inquiry");
        set("registration_amount", app?.registration_amount_minor ? (Number(app.registration_amount_minor) / 100).toFixed(2) : "");
        const collected = app?.registration_collected_minor ?? (["office", "bank_transfer"].includes(app?.registration_method) ? app?.registration_amount_minor : null);
        set("registration_collected", collected != null ? (Number(collected) / 100).toFixed(2) : "");
        registrationInputs();
        for (const input of byId("intake").querySelectorAll("input, select")) input.disabled = Boolean(readOnly);
        for (const input of byId("intake").querySelectorAll("textarea")) input.disabled = Boolean(readOnly);
        proofInput().disabled = false;
        contactInputs();
        ageInput();
        testInputs();
        for (const name of ["status", "section_id", "registration_method", "registration_amount", "registration_collected"]) {
            if (record?.challan) form.elements.namedItem(name).disabled = true;
        }
        byId("checklist").replaceChildren();
        const starter = ["School leaving certificate", "Recent result sheet", "B-Form — attested copy", "Father’s CNIC — attested copy", "Mother’s CNIC — attested copy", "Passport-size photographs"];
        for (const doc of record ? record.documents : starter.map(title => ({ title, is_required: true }))) addDocument(doc);
        documentProgress();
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
        for (const tab of dialog.querySelectorAll("[data-app-tab]")) tab.disabled = true;
        byId("message").textContent = "Loading application…";
        try {
            await refreshDetail(id, "intake");
            byId("message").textContent = "";
            for (const tab of dialog.querySelectorAll("[data-app-tab]")) tab.disabled = false;
        } catch (error) {
            byId("message").textContent = error.message + " Close and reopen the application to retry.";
            form.hidden = true;
            byId("handoff").hidden = true;
        }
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
                if (proofInput().files[0]) await api(`applications/${app.id}/registration-proof`, "PUT", { evidence: await proofBytes() });
                await api(`applications/${app.id}/documents`, "PUT", { documents });
                await refreshDetail(app.id, "documents");
            }, "Checklist saved.");
            return;
        }
        const values = {};
        for (const name of intakeFields) values[name] = value(name);
        for (const name of ["full_name","contact_name","contact_phone","date_of_birth","status","section_id","gender","phone",
            "registration_method","registration_amount","registration_collected","registration_reference"]) values[name] = value(name);
        values.family = Object.fromEntries([...form.querySelectorAll("[data-family]")].map(input => [input.name, input.value]));
        values.documents = documents;
        submit(async () => {
            const evidence = await proofBytes();
            if (evidence) values.evidence = evidence;
            const saved = await api(app ? "applications/" + app.id : "applications", app ? "PUT" : "POST", values);
            await refreshDetail(saved.id, "intake");
        }, "Application saved.");
    });
    for (const control of dialog.querySelectorAll("[data-app-tab]")) control.addEventListener("click", () => switchTab(control.dataset.appTab));
    dialog.addEventListener("close", () => { sequence++; clearProof(); });
    dialog.addEventListener("cancel", event => { if (busy) event.preventDefault(); });
    dialog.querySelector("form[method=dialog]").addEventListener("submit", event => { if (busy) event.preventDefault(); });
    form.elements.namedItem("registration_method").addEventListener("change", registrationInputs);
    proofInput().addEventListener("change", previewProof);
    byId("proof-remove").addEventListener("click", () => { clearProof();proofState(); });
    byId("proof-save").addEventListener("click", () => submit(async () => {
        const evidence=await proofBytes();if(!evidence)throw new Error("Choose payment proof first.");
        await api(`applications/${detail.application.id}/registration-proof`, "PUT", { evidence });
        await refreshDetail(detail.application.id, "intake");
    }, "Registration payment proof saved."));
    dialog.addEventListener("paste", event => {
        if (byId("proof-area").hidden || byId("intake").hidden) return;
        const file=[...(event.clipboardData?.items || [])].find(item=>["image/png","image/jpeg"].includes(item.type))?.getAsFile();
        if(!file)return;event.preventDefault();const transfer=new DataTransfer();transfer.items.add(new File([file],"registration-proof."+(file.type==="image/png"?"png":"jpg"),{type:file.type}));proofInput().files=transfer.files;previewProof();
    });
    for(const name of ["registration_reference","registration_amount","registration_collected"]) form.elements.namedItem(name).addEventListener("input",proofState);
    form.elements.namedItem("contact_type").addEventListener("change", () => {
        contactDrafts.set(contactRole, { name: value("contact_name"), phone: value("contact_phone"), relationship: value("contact_relationship") });
        const next = value("contact_type");
        const prefix = next === "legal_guardian" ? "guardian" : next;
        const draft = contactDrafts.get(next);
        set("contact_name", draft?.name ?? form.elements.namedItem(prefix + "_name")?.value ?? "");
        set("contact_phone", draft?.phone ?? form.elements.namedItem(prefix + "_phone")?.value ?? "");
        set("contact_relationship", draft?.relationship ?? form.elements.namedItem(prefix + "_relationship")?.value ?? "");
        contactInputs();
    });
    for (const parent of ["father", "mother"]) form.elements.namedItem(parent + "_status").addEventListener("change", () => {
        const current = value("contact_type");
        if (["father", "mother"].includes(current) && value(current + "_status") !== "alive") {
            const next = ["mother", "father"].find(role => value(role + "_status") === "alive") || "legal_guardian";
            set("contact_type", next);
            form.elements.namedItem("contact_type").dispatchEvent(new Event("change"));
        } else contactInputs();
    });
    for (const name of ["contact_name", "contact_phone", "contact_relationship"]) {
        form.elements.namedItem(name).addEventListener("input", syncPrimaryContact);
    }
    for (const input of form.querySelectorAll("[data-family]")) input.addEventListener("input", () => {
        const prefix = value("contact_type") === "legal_guardian" ? "guardian" : value("contact_type");
        const primary = { [prefix + "_name"]: "contact_name", [prefix + "_phone"]: "contact_phone", guardian_relationship: "contact_relationship" }[input.name];
        if (primary && (input.name !== "guardian_relationship" || prefix === "guardian")) set(primary, input.value);
    });
    form.elements.namedItem("test_status").addEventListener("change", testInputs);
    for (const name of ["date_of_birth", "visited_on"]) form.elements.namedItem(name).addEventListener("change", ageInput);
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
