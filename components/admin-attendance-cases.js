(() => {
    const byId = id => document.getElementById(id);
    const state = { cases: [] };
    const filters = window.BmjsFilters("case-filters", [
        ["assessment_name", "Assessments"], ["teacher_name", "Teachers"], ["subject_name", "Subjects"],
        ["class_name", "Classes"], ["section_name", "Sections"], ["attendance_status", "Attendance types"]
    ], () => render(), { placeholder: "Student name or admission number", onReset: () => { byId("case-filter").value = "all"; } });
    const escapeHtml = value => String(value ?? "").replace(/[&<>"']/g, char => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;"
    })[char]);
    const api = async (path, method = "GET", body = null) => {
        const headers = { Accept: "application/json" };
        if (body !== null) {
            const tokenResponse = await fetch("api.php?path=auth/csrf", { credentials: "same-origin", headers });
            const token = await tokenResponse.json();
            if (!tokenResponse.ok) throw new Error(token.error || "Unable to start a secure request.");
            headers["Content-Type"] = "application/json";
            headers["X-CSRF-Token"] = token.csrf_token;
        }
        const response = await fetch(`api.php?path=${path}`, {
            method, credentials: "same-origin", headers,
            ...(body === null ? {} : { body: JSON.stringify(body) })
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || `Request failed (${response.status}).`);
        return data;
    };
    const showError = message => {
        byId("page-error").textContent = message;
        byId("page-error").classList.remove("hidden");
    };
    const render = () => {
        const filter = byId("case-filter").value;
        const cases = state.cases.filter(item => (filter === "all" || item.status === filter) && filters.matches(item));
        filters.count(cases.length, state.cases.length);
        byId("case-total").textContent = String(state.cases.length);
        byId("pending-total").textContent = String(state.cases.filter(item => item.status === "pending").length);
        byId("resolved-total").textContent = String(state.cases.filter(item => item.status === "resolved").length);
        const list = byId("case-list");
        list.replaceChildren();
        byId("case-empty").classList.toggle("hidden", cases.length > 0);
        cases.forEach(item => {
            const card = document.createElement("article");
            card.className = "grid gap-5 p-5 lg:grid-cols-[minmax(0,1fr)_minmax(320px,0.8fr)] lg:p-6";
            const details = document.createElement("div");
            const title = document.createElement("h3");
            title.className = "font-heading text-lg font-bold";
            title.textContent = item.full_name;
            details.append(title);
            const sub = document.createElement("p");
            sub.className = "mt-1 text-sm text-bmjs-muted";
            sub.textContent = `${item.admission_number || ""} · ${item.class_name} · Section ${item.section_name} · ${item.subject_name}`;
            details.append(sub);
            const assessment = document.createElement("p");
            assessment.className = "mt-1 text-sm text-bmjs-muted";
            assessment.textContent = `${item.assessment_name} · Teacher: ${item.teacher_name} · ${item.attendance_status}`;
            details.append(assessment);
            const decision = document.createElement("div");
            decision.className = item.status === "resolved" ? "rounded-xl bg-emerald-50/70 p-4" : "rounded-xl border border-gray-100 bg-gray-50/70 p-4";
            if (item.status === "resolved") {
                const badge = document.createElement("p");
                badge.className = "text-xs font-bold uppercase tracking-wide text-emerald-800";
                badge.textContent = "Resolved · Final decision";
                const award = document.createElement("p");
                award.className = "mt-2 text-sm font-semibold";
                award.textContent = item.grading_mode === "grade"
                    ? `Awarded grade: ${item.awarded_grade || "—"}`
                    : `F.A. ${item.awarded_fa ?? "—"} / ${item.fa_maximum ?? "—"} · S.A. ${item.awarded_sa ?? "—"} / ${item.sa_maximum ?? "—"}`;
                decision.append(badge, award);
                if (item.decision_note) {
                    const note = document.createElement("p");
                    note.className = "mt-2 text-sm text-bmjs-muted";
                    note.textContent = `Decision note: ${item.decision_note}`;
                    decision.append(note);
                }
            } else {
                const caption = document.createElement("p");
                caption.className = "mb-3 text-xs font-bold uppercase tracking-wide text-amber-800";
                caption.textContent = "Awaiting Admin decision";
                decision.append(caption);
                const form = document.createElement("form");
                form.className = "space-y-3";
                if (item.grading_mode === "grade") {
                    const label = document.createElement("label");
                    label.className = "block text-xs font-semibold text-bmjs-muted";
                    label.textContent = "Awarded grade";
                    const select = document.createElement("select");
                    select.name = "awarded_grade";
                    select.required = true;
                    select.className = "mt-1 w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm";
                    const blank = document.createElement("option");
                    blank.value = "";
                    blank.textContent = "Select configured grade";
                    select.append(blank);
                    (item.grade_options || []).forEach(value => {
                        const option = document.createElement("option");
                        option.value = value;
                        option.textContent = value;
                        select.append(option);
                    });
                    label.append(select);
                    form.append(label);
                } else {
                    const fields = document.createElement("div");
                    fields.className = "grid grid-cols-2 gap-3";
                    [["awarded_fa", "Formative", item.fa_maximum], ["awarded_sa", "Summative", item.sa_maximum]].forEach(([name, labelText, max]) => {
                        if (max === null || max === undefined) return;
                        const label = document.createElement("label");
                        label.className = "text-xs font-semibold text-bmjs-muted";
                        label.textContent = `${labelText} / ${max}`;
                        const input = document.createElement("input");
                        input.name = name;
                        input.type = "number";
                        input.min = "0";
                        input.max = String(max);
                        input.step = "any";
                        input.required = true;
                        input.className = "mt-1 w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm";
                        label.append(input);
                        fields.append(label);
                    });
                    form.append(fields);
                }
                const noteLabel = document.createElement("label");
                noteLabel.className = "block text-xs font-semibold text-bmjs-muted";
                noteLabel.textContent = item.grading_mode === "grade" ? "Decision note (required)" : "Decision note (optional)";
                const note = document.createElement("textarea");
                note.name = "decision_note";
                note.required = item.grading_mode === "grade";
                note.maxLength = 1000;
                note.rows = 2;
                note.className = "mt-1 w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm";
                noteLabel.append(note);
                form.append(noteLabel);
                const save = document.createElement("button");
                save.type = "submit";
                save.className = "rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent";
                save.textContent = item.grading_mode === "grade" ? "Save final grade" : "Save final marks";
                form.append(save);
                form.addEventListener("submit", async event => {
                    event.preventDefault();
                    save.disabled = true;
                    const body = Object.fromEntries(new FormData(form).entries());
                    ["awarded_fa", "awarded_sa"].forEach(key => {
                        if (body[key] !== undefined) body[key] = Number(body[key]);
                    });
                    try {
                        await api(`results/attendance-cases/${item.id}`, "POST", body);
                        window.dispatchEvent(new CustomEvent("bmjs:attendance-cases-updated"));
                        await reload();
                    } catch (error) {
                        showError(error.message);
                        save.disabled = false;
                    }
                });
                decision.append(form);
            }
            card.append(details, decision);
            list.append(card);
        });
    };
    const reload = async () => {
        byId("page-error").classList.add("hidden");
        const [bootstrap, response] = await Promise.all([
            api("bootstrap"),
            api("results/attendance-cases&status=all")
        ]);
        byId("year-badge").textContent = bootstrap.academic_year?.name || "No active academic year";
        state.cases = response.cases || [];
        filters.populate(state.cases);
        render();
    };
    byId("case-filter").addEventListener("change", render);
    reload().catch(error => showError(error.message));
})();
