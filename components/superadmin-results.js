(() => {
    const byId = id => document.getElementById(id);
    const state = { results: [], current: null };
    const showError = (target, message) => {
        byId(target).textContent = message;
        byId(target).classList.remove("hidden");
    };
    const key = result => String(result.result_set_id);
    const groups = () => {
        const grouped = new Map();
        state.results.forEach(row => {
            const id = key(row);
            if (!grouped.has(id)) grouped.set(id, { ...row, records: [] });
            if (row.student_id !== null) grouped.get(id).records.push(row);
        });
        return [...grouped.values()];
    };
    const render = () => {
        const query = byId("search").value.trim().toLocaleLowerCase();
        const results = groups().filter(result =>
            `${result.academic_year} ${result.class_name} ${result.section_name} ${result.subject_name} ${result.assessment_name}`
                .toLocaleLowerCase().includes(query)
        );
        const body = byId("result-rows");
        body.replaceChildren();
        results.forEach(result => {
            const row = document.createElement("tr");
            const year = document.createElement("td");
            year.className = "px-5 py-4";
            year.textContent = `${result.academic_year} · ${result.class_name} · ${result.section_name}`;
            const subject = document.createElement("td");
            subject.className = "px-5 py-4";
            subject.textContent = `${result.subject_name} · ${result.assessment_name}`;
            const count = document.createElement("td");
            count.className = "px-5 py-4";
            count.textContent = String(result.records.length);
            const status = document.createElement("td");
            status.className = "px-5 py-4 capitalize";
            status.textContent = String(result.status || "unknown").replaceAll("_", " ");
            const action = document.createElement("td");
            action.className = "px-5 py-4 text-right";
            const button = document.createElement("button");
            button.type = "button";
            button.className = "rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-bmjs-maroon";
            button.textContent = result.assessment_mode === "calculated" && result.grading_mode !== "grade" ? "View · read only"
                : ["approved", "submitted", "returned"].includes(result.status) ? "View / edit" : "View";
            button.addEventListener("click", () => open(result));
            action.append(button);
            row.append(year, subject, count, status, action);
            body.append(row);
        });
        byId("empty-state").classList.toggle("hidden", results.length > 0);
    };
    const open = result => {
        state.current = result;
        const calculated = result.assessment_mode === "calculated" && result.grading_mode !== "grade";
        const editable = !calculated && ["approved", "submitted", "returned"].includes(result.status);
        byId("dialog-title").textContent = `${result.class_name} · ${result.section_name} · ${result.subject_name}`;
        byId("dialog-meta").textContent = `${result.academic_year} · ${result.assessment_name} · ${result.status} · revision ${result.current_revision}`;
        if (calculated) byId("dialog-meta").textContent += " · Calculated marks are read-only. Correct the source assessments and approve them to recalculate this result.";
        byId("edit-note").value = "";
        byId("dialog-error").classList.add("hidden");
        byId("save-result").classList.toggle("hidden", !editable);
        byId("edit-note").disabled = !editable;
        const container = byId("student-rows");
        container.replaceChildren();
        const table = document.createElement("table");
        table.className = "w-full min-w-[560px] text-left text-sm";
        const thead = document.createElement("thead");
        thead.className = "sticky top-0 bg-gray-50";
        const header = document.createElement("tr");
        const headers = result.grading_mode === "grade"
            ? ["Student", "Configured grade"]
            : ["Student", `F.A. / ${result.fa_maximum}`, `S.A. / ${result.sa_maximum}`];
        headers.forEach(text => {
            const th = document.createElement("th");
            th.className = "px-3 py-2";
            th.textContent = text;
            header.append(th);
        });
        thead.append(header);
        table.append(thead);
        const tbody = document.createElement("tbody");
        tbody.className = "divide-y divide-gray-100";
        result.records.forEach(record => {
            const row = document.createElement("tr");
            const identity = document.createElement("td");
            identity.className = "px-3 py-2 font-semibold";
            identity.textContent = `${record.full_name} (${record.admission_number})`;
            row.append(identity);
            if (result.grading_mode === "grade") {
                const cell = document.createElement("td");
                cell.className = "px-3 py-2";
                const select = document.createElement("select");
                select.className = "rounded-lg border border-gray-200 px-2 py-1.5";
                select.dataset.studentId = record.student_id;
                select.dataset.field = "grade";
                select.add(new Option("Select grade", ""));
                (result.grade_options || []).forEach(grade => select.add(new Option(grade, grade)));
                select.value = record.grade || "";
                select.disabled = !editable || record.exam_attendance === "exempt";
                cell.append(select);
                row.append(cell);
            } else {
                [["formative_marks", "formative", Number(result.fa_maximum)], ["summative_marks", "summative", Number(result.sa_maximum)]]
                    .forEach(([source, field, maximum]) => {
                        const cell = document.createElement("td");
                        cell.className = "px-3 py-2";
                        const input = document.createElement("input");
                        input.type = "number";
                        input.min = "0";
                        input.max = String(maximum);
                        input.step = "any";
                        input.value = record[source] ?? "";
                        input.disabled = !editable || maximum === 0 || record.exam_attendance === "exempt";
                        input.className = "w-24 rounded-lg border border-gray-200 px-2 py-1.5 text-center";
                        input.dataset.studentId = record.student_id;
                        input.dataset.field = field;
                        cell.append(input);
                        row.append(cell);
                    });
            }
            tbody.append(row);
        });
        table.append(tbody);
        container.append(table);
        byId("result-dialog").showModal();
    };
    const request = async (path, method = "GET", body = null) => {
        const headers = { Accept: "application/json" };
        if (body !== null) {
            const tokenResponse = await fetch("api.php?path=auth/csrf", {
                credentials: "same-origin",
                headers
            });
            const token = await tokenResponse.json();
            if (!tokenResponse.ok) throw new Error(token.error || "Unable to start a secure request.");
            headers["Content-Type"] = "application/json";
            headers["X-CSRF-Token"] = token.csrf_token;
        }
        const response = await fetch(`api.php?path=${path}`, {
            method,
            credentials: "same-origin",
            headers,
            ...(body === null ? {} : { body: JSON.stringify(body) })
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || `Request failed (${response.status}).`);
        return data;
    };
    const load = async () => {
        try {
            const data = await request("admin/historical-results");
            if (!Array.isArray(data.results)) throw new Error("The historical-results API returned an invalid result list.");
            state.results = data.results;
            render();
        } catch (error) {
            showError("page-error", error.message || "Historical results could not be loaded.");
        }
    };
    byId("search").addEventListener("input", render);
    byId("close-dialog").addEventListener("click", () => byId("result-dialog").close());
    byId("save-result").addEventListener("click", async () => {
        const current = state.current;
        if (!current) return;
        if (current.assessment_mode === "calculated" && current.grading_mode !== "grade") return;
        const note = byId("edit-note").value.trim();
        if (!note) {
            showError("dialog-error", "Enter a reason for this historical correction.");
            return;
        }
        const records = current.records.map(record => ({
            student_id: Number(record.student_id),
            formative: record.formative_marks === null ? null : Number(record.formative_marks),
            summative: record.summative_marks === null ? null : Number(record.summative_marks),
            grade: record.grade,
            attendance: record.exam_attendance,
            award_note: record.award_note
        }));
        const byStudent = new Map(records.map(record => [String(record.student_id), record]));
        try {
            document.querySelectorAll("#student-rows [data-student-id]").forEach(input => {
                const record = byStudent.get(input.dataset.studentId);
                if (!record) throw new Error("A student result row is missing.");
                if (record.attendance === "exempt") return;
                const field = input.dataset.field;
                if (field === "grade") {
                    if (!input.value) throw new Error("Every student must have a configured grade.");
                    record.grade = input.value;
                    return;
                }
                const value = input.value.trim() === "" ? null : Number(input.value);
                const maximum = Number(input.max);
                if (value !== null && (!Number.isFinite(value) || value < 0 || value > maximum)) {
                    throw new Error(`${field} must be between 0 and ${maximum}.`);
                }
                record[field] = value;
            });
            const button = byId("save-result");
            button.disabled = true;
            await request(`results/admin/${encodeURIComponent(current.result_set_id)}`, "POST", {
                action: "edit",
                expected_revision: Number(current.current_revision),
                expected_review_event: Number(current.review_event || 0),
                note,
                records
            });
            byId("result-dialog").close();
            byId("notice").textContent = current.status === "approved"
                ? "The approved correction was saved. Dependent term results require review again."
                : "A new audited revision was saved and returned to Admin review.";
            byId("notice").classList.remove("hidden");
            await load();
            button.disabled = false;
        } catch (error) {
            showError("dialog-error", error.message || "Historical correction could not be saved.");
            byId("save-result").disabled = false;
        }
    });
    load();
})();
