(() => {
    const byId = id => document.getElementById(id);
    const state = { submissions: [], selected: null };
    const request = async (path, method = "GET", body = null) => {
        const headers = { Accept: "application/json" };
        if (body !== null) {
            const tokenResponse = await fetch("api.php?path=auth/csrf", {
                credentials: "same-origin", headers
            });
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
    const groupSubmissions = rows => {
        const grouped = new Map();
        for (const row of rows) {
            const id = String(row.id);
            if (!grouped.has(id)) grouped.set(id, {
                id: Number(row.id),
                current_revision: Number(row.current_revision),
                review_event: Number(row.review_event || 0),
                teacher_id: Number(row.teacher_id),
                teacher_name: row.teacher_name,
                class_name: row.class_name,
                class_id: Number(row.class_id),
                section_name: row.section_name,
                subject_id: Number(row.subject_id),
                subject_name: row.subject_name,
                assessment_name: row.assessment_name,
                submitted_at: row.submitted_at,
                review_due_at: row.review_due_at,
                grading_mode: row.grading_mode,
                fa_maximum: Number(row.fa_maximum || 0),
                sa_maximum: Number(row.sa_maximum || 0),
                records: []
            });
            if (row.student_id !== null && row.student_id !== undefined) {
                grouped.get(id).records.push({
                    full_name: row.full_name,
                    admission_number: row.admission_number,
                    formative_marks: row.formative_marks,
                    summative_marks: row.summative_marks,
                    grade: row.grade,
                    exam_attendance: row.exam_attendance,
                    exception_label: row.exception_label
                });
            }
        }
        return [...grouped.values()];
    };
    const showError = message => {
        byId("team-review-error").textContent = message;
        byId("team-review-error").classList.remove("hidden");
    };
    const dueStatus = item => {
        const due = Date.parse(item.review_due_at || "");
        if (!Number.isFinite(due)) return "on_time";
        if (Date.now() > due) return "overdue";
        const dueDate = new Date(due);
        if (dueDate.toDateString() === new Date().toDateString()) return "due_today";
        const reminder = new Date(dueDate);
        let businessDays = 0;
        while (businessDays < 1) {
            reminder.setDate(reminder.getDate() - 1);
            if (reminder.getDay() !== 0 && reminder.getDay() !== 6) businessDays++;
        }
        return Date.now() >= reminder.getTime() ? "due_soon" : "on_time";
    };
    const populateFilter = (id, items, placeholder) => {
        const select = byId(id);
        const previous = select.value;
        select.replaceChildren(new Option(placeholder, ""));
        items.forEach(item => select.add(new Option(item.name, String(item.id))));
        if (items.some(item => String(item.id) === previous)) select.value = previous;
    };
    const refreshFilters = () => {
        const classes = new Map(state.submissions.map(item => [String(item.class_id), item.class_name]));
        const subjects = new Map(state.submissions.map(item => [String(item.subject_id), item.subject_name]));
        populateFilter("team-review-class", [...classes].map(([id, name]) => ({ id, name })), "All classes");
        populateFilter("team-review-subject", [...subjects].map(([id, name]) => ({ id, name })), "All subjects");
    };
    const render = () => {
        refreshFilters();
        const query = byId("team-review-search").value.trim().toLocaleLowerCase();
        const visible = state.submissions.filter(item =>
            `${item.teacher_name} ${item.class_name} ${item.section_name} ${item.subject_name} ${item.assessment_name}`
                .toLocaleLowerCase().includes(query) &&
            (!byId("team-review-class").value || String(item.class_id) === byId("team-review-class").value) &&
            (!byId("team-review-subject").value || String(item.subject_id) === byId("team-review-subject").value) &&
            (!byId("team-review-due-filter").value || dueStatus(item) === byId("team-review-due-filter").value)
        ).sort((left, right) =>
            ({ overdue: 0, due_today: 1, due_soon: 2, on_time: 3 }[dueStatus(left)] ?? 4) -
            ({ overdue: 0, due_today: 1, due_soon: 2, on_time: 3 }[dueStatus(right)] ?? 4) ||
            Date.parse(left.review_due_at || "9999-12-31") - Date.parse(right.review_due_at || "9999-12-31")
        );
        const list = byId("team-review-list");
        list.replaceChildren();
        visible.forEach(item => {
            const card = document.createElement("article");
            card.className = "flex flex-col justify-between gap-4 rounded-xl border border-amber-100 bg-amber-50/50 p-4 sm:flex-row sm:items-center";
            const details = document.createElement("div");
            const title = document.createElement("h3");
            title.className = "font-semibold";
            title.textContent = `${item.class_name} · ${item.section_name} · ${item.subject_name}`;
            const meta = document.createElement("p");
            meta.className = "mt-1 text-sm text-bmjs-muted";
            meta.textContent = `${item.teacher_name} · ${item.assessment_name} · ${item.records.length} student(s)`;
            const date = document.createElement("p");
            date.className = "mt-1 text-xs text-bmjs-muted";
            date.textContent = `Submitted ${item.submitted_at ? new Date(String(item.submitted_at).replace(" ", "T")).toLocaleString() : "date unavailable"}`;
            const due = document.createElement("p");
            const status = dueStatus(item);
            const dueDate = new Date(item.review_due_at);
            due.className = `mt-1 text-xs font-bold ${status === "overdue" ? "text-red-700" : status === "on_time" ? "text-emerald-700" : "text-amber-700"}`;
            due.textContent = status === "overdue"
                ? `Overdue · due ${dueDate.toLocaleString()}`
                : `${status === "due_today" ? "Due today" : status === "due_soon" ? "Due within one business day" : "Due"} · ${dueDate.toLocaleString()}`;
            details.append(title, meta, date, due);
            const button = document.createElement("button");
            button.type = "button";
            button.className = "shrink-0 rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent";
            button.textContent = "Review submission";
            button.addEventListener("click", () => openReview(item));
            card.append(details, button);
            list.append(card);
        });
        const empty = byId("team-review-empty");
        const noSearchMatches = state.submissions.length > 0;
        empty.textContent = noSearchMatches
            ? "No submissions match your search."
            : "No submissions are waiting for your review.";
        empty.classList.toggle("hidden", visible.length > 0);
        const overdue = visible.filter(item => dueStatus(item) === "overdue").length;
        byId("team-review-summary").textContent = `${visible.length} of ${state.submissions.length} shown · ${overdue} overdue; two-business-day review target.`;
    };
    const openReview = item => {
        state.selected = item;
        byId("team-review-dialog-title").textContent = `${item.class_name} · ${item.section_name} · ${item.subject_name}`;
        byId("team-review-dialog-meta").textContent = `${item.assessment_name} · Submitted by ${item.teacher_name}`;
        byId("team-review-note").value = "";
        byId("team-review-dialog-error").classList.add("hidden");
        const rows = byId("team-review-dialog-rows");
        rows.replaceChildren();
        item.records.forEach(record => {
            const row = document.createElement("tr");
            const addCell = (value, className = "px-4 py-3") => {
                const cell = document.createElement("td");
                cell.className = className;
                cell.textContent = String(value ?? "—");
                row.append(cell);
            };
            addCell(record.full_name || record.admission_number || "Student", "px-4 py-3 font-semibold");
            addCell(record.exception_label || record.exam_attendance || "—", "px-4 py-3 text-center");
            addCell(item.grading_mode === "grade" ? "—" : record.formative_marks ?? "—", "px-4 py-3 text-center");
            addCell(item.grading_mode === "grade" ? "—" : record.summative_marks ?? "—", "px-4 py-3 text-center");
            addCell(record.grade || "—", "px-4 py-3 text-center");
            rows.append(row);
        });
        byId("team-review-dialog").showModal();
    };
    const saveReview = async action => {
        const result = state.selected;
        if (!result) return;
        const note = byId("team-review-note").value.trim();
        if (action === "return" && !note) {
            byId("team-review-dialog-error").textContent = "Enter a reason before returning this result.";
            byId("team-review-dialog-error").classList.remove("hidden");
            return;
        }
        if (action === "approve" && !window.confirm("Approve this result for final Admin review?")) return;
        const buttons = ["team-review-return", "team-review-approve"];
        buttons.forEach(id => { byId(id).disabled = true; });
        byId("team-review-dialog-error").classList.add("hidden");
        try {
            await request(`results/${result.id}/team-review`, "POST", {
                action,
                note,
                expected_revision: result.current_revision,
                expected_review_event: result.review_event
            });
            byId("team-review-dialog").close();
            state.selected = null;
            byId("team-review-error").classList.add("hidden");
            await load();
        } catch (failure) {
            byId("team-review-dialog-error").textContent = failure.message || "The review could not be saved.";
            byId("team-review-dialog-error").classList.remove("hidden");
        } finally {
            buttons.forEach(id => { byId(id).disabled = false; });
        }
    };
    const load = async () => {
        byId("team-review-error").classList.add("hidden");
        try {
            const data = await request("teachers/team-review");
            byId("team-review-year").textContent = data.academic_year?.name || "No active academic year";
            state.submissions = groupSubmissions(data.submissions || []);
            byId("team-review-list").classList.toggle("hidden", !data.is_team_lead);
            byId("team-review-search").disabled = !data.is_team_lead;
            ["team-review-class", "team-review-subject", "team-review-due-filter"].forEach(id => {
                byId(id).disabled = !data.is_team_lead;
            });
            if (!data.is_team_lead) {
                byId("team-review-summary").textContent = "Your account has no subject-lead assignments for the active academic year.";
                byId("team-review-empty").textContent = "Ask an administrator to assign you as a subject lead.";
                byId("team-review-empty").classList.remove("hidden");
                return;
            }
            render();
        } catch (failure) {
            showError(failure.message || "Team lead submissions could not be loaded.");
            byId("team-review-summary").textContent = "Unable to load submissions.";
        }
    };
    byId("team-review-search").addEventListener("input", render);
    ["team-review-class", "team-review-subject", "team-review-due-filter"].forEach(id =>
        byId(id).addEventListener("change", render));
    byId("team-review-close").addEventListener("click", () => byId("team-review-dialog").close());
    byId("team-review-cancel").addEventListener("click", () => byId("team-review-dialog").close());
    byId("team-review-approve").addEventListener("click", () => saveReview("approve"));
    byId("team-review-return").addEventListener("click", () => saveReview("return"));
    load();
})();
