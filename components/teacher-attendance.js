(() => {
    const $ = id => document.getElementById(id);
    const state = { assignments: [], assessments: [], rows: [], academicYearId: "", rosterRequest: 0, structureRequest: 0, loadedContext: null };
    const contextKey = () => `${state.academicYearId}:${$("class-section").value}:${$("assessment-select").value}`;
    const setError = message => {
        $("page-error").textContent = message;
        $("page-error").classList.remove("hidden");
    };
    const request = async (path, method = "GET", body = null) => {
        const headers = { Accept: "application/json" };
        if (body !== null) {
            const csrfResponse = await fetch("api.php?path=auth/csrf", { credentials: "same-origin", headers });
            const csrf = await csrfResponse.json();
            if (!csrfResponse.ok) throw new Error(csrf.error || "Unable to start a secure request.");
            headers["Content-Type"] = "application/json";
            headers["X-CSRF-Token"] = csrf.csrf_token;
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
    const assignment = () => state.assignments.find(item =>
        String(item.section_id) === $("class-section").value
    );
    const selectedAssessment = () => state.assessments.find(item =>
        String(item.id) === $("assessment-select").value
    );
    const updateAbsent = input => {
        const totalValue = $("total-days").value;
        const classTotal = totalValue === "" ? NaN : Number(totalValue);
        const total = input.dataset.eligibleDays === undefined ? classTotal : Number(input.dataset.eligibleDays);
        input.max = String(Number.isInteger(total) ? total : 366);
        input.closest("tr").querySelector("[data-eligible]").textContent = Number.isInteger(total) ? `${total}${input.dataset.eligibleDays === undefined ? "" : " · Adjusted"}` : "—";
        const attended = input.value === "" ? NaN : Number(input.value);
        const absent = Number.isInteger(total) && total >= 0 && Number.isInteger(attended) &&
            total <= classTotal && attended >= 0 && attended <= total ? String(total - attended) : "—";
        input.closest("tr").querySelector("[data-absent]").textContent = absent;
    };
    const render = () => {
        $("student-rows").replaceChildren();
        state.rows.forEach((student, index) => {
            const tr = document.createElement("tr");
            tr.className = "hover:bg-gray-50/70";
            const number = document.createElement("td");
            number.className = "px-5 py-4 text-bmjs-muted";
            number.textContent = String(index + 1);
            const admission = document.createElement("td");
            admission.className = "px-5 py-4 font-mono text-xs";
            admission.textContent = student.admission_number;
            const name = document.createElement("td");
            name.className = "px-5 py-4 font-semibold";
            name.textContent = student.full_name;
            const eligible = document.createElement("td");
            eligible.className = "px-5 py-3 text-center text-sm";
            eligible.dataset.eligible = "";
            const rowTotal = student.eligible_days ?? ($("total-days").value === "" ? null : Number($("total-days").value));
            eligible.textContent = rowTotal === null ? "—" : `${rowTotal}${student.eligible_days == null ? "" : " · Adjusted"}`;
            const attendedCell = document.createElement("td");
            attendedCell.className = "px-5 py-3 text-center";
            const input = document.createElement("input");
            input.type = "number";
            input.min = "0";
            input.max = String(rowTotal ?? 366);
            input.step = "1";
            input.value = student.days_attended === null ? "" : String(student.days_attended);
            input.dataset.studentId = String(student.student_id);
            if (student.eligible_days != null) input.dataset.eligibleDays = String(student.eligible_days);
            input.className = "w-24 rounded-lg border border-gray-200 bg-white px-2 py-2 text-center text-sm font-semibold";
            input.setAttribute("aria-label", `${student.full_name} days attended`);
            input.addEventListener("input", () => updateAbsent(input));
            attendedCell.append(input);
            const absent = document.createElement("td");
            absent.className = "px-5 py-3 text-center font-semibold";
            absent.dataset.absent = "";
            absent.textContent = student.days_attended === null || $("total-days").value === ""
                ? "—" : String(Number(rowTotal) - Number(student.days_attended));
            tr.append(number, admission, name, eligible, attendedCell, absent);
            $("student-rows").append(tr);
        });
        const current = assignment();
        $("roster-title").textContent = current
            ? `${current.class_name} · Section ${current.section_name}` : "Student attendance";
        $("empty-roster").classList.toggle("hidden", state.rows.length > 0);
    };
    const loadRoster = async () => {
        const requestId = ++state.rosterRequest;
        const context = contextKey();
        state.loadedContext = null; state.rows = [];
        $("save-attendance").disabled = true; $("total-days").value = ""; render();
        const current = assignment();
        const assessment = selectedAssessment();
        if (!current || !assessment) {
            state.rows = [];
            $("total-days").value = "";
            $("save-attendance").disabled = true;
            render();
            return;
        }
        try {
        const data = await request(
            `attendance/assessment&academic_year_id=${encodeURIComponent(state.academicYearId)}` +
            `&section_id=${encodeURIComponent(current.section_id)}&assessment_id=${encodeURIComponent(assessment.id)}`
        );
        if (requestId !== state.rosterRequest || context !== contextKey()) return;
        if (!Array.isArray(data.attendance)) throw new Error("The attendance API returned an invalid roster.");
        state.rows = data.attendance;
        state.loadedContext = context;
        $("total-days").value = data.total_days === null ? "" : String(data.total_days);
        render();
        $("save-status").textContent = data.total_days !== null
            ? `Existing attendance for “${assessment.name}” is loaded. Saving updates this assessment's attendance.`
            : `New attendance entry for “${assessment.name}”.`;
        $("save-attendance").disabled = false;
        } catch (error) {
            if (requestId === state.rosterRequest && context === contextKey()) setError(error.message || "Attendance could not be loaded.");
        }
    };
    const save = async () => {
        const context = contextKey();
        if (state.loadedContext !== context) throw new Error("Wait for the selected attendance roster to load before saving.");
        const current = assignment();
        const assessment = selectedAssessment();
        const total = $("total-days").value === "" ? NaN : Number($("total-days").value);
        if (!current || !assessment) throw new Error("Choose an HRT class and a configured checkpoint or term.");
        if (!Number.isInteger(total) || total < 0 || total > 366) {
            throw new Error("Total school days must be a whole number from 0 to 366.");
        }
        const inputs = [...document.querySelectorAll("#student-rows input[data-student-id]")];
        const records = inputs.map(input => {
            const days = input.value === "" ? NaN : Number(input.value);
            const maximum = input.dataset.eligibleDays === undefined ? total : Number(input.dataset.eligibleDays);
            if (maximum > total) throw new Error("The class total is below a student’s eligible school days. Ask an administrator to review the attendance exception.");
            if (!Number.isInteger(days) || days < 0 || days > maximum) {
                input.focus();
                throw new Error(`Enter attended days from 0 to ${maximum} for this student.`);
            }
            return { student_id: Number(input.dataset.studentId), days_attended: days };
        });
        await request("attendance/assessment", "PUT", {
            academic_year_id: Number(state.academicYearId),
            section_id: Number(current.section_id),
            assessment_id: Number(assessment.id),
            total_days: total,
            records
        });
        if (context !== contextKey()) return;
        $("page-error").classList.add("hidden");
        $("save-status").textContent = `Saved ${assessment.name} attendance to the school database.`;
        $("attendance-saved-message").textContent = `Attendance for ${assessment.name} was saved successfully.`;
        $("attendance-saved-dialog").showModal();
        await loadRoster();
    };
    const loadAssessments = async () => {
        const requestId = ++state.structureRequest;
        ++state.rosterRequest; state.loadedContext = null; state.assessments = [];
        const current = assignment();
        const select = $("assessment-select");
        const previous = select.value;
        select.replaceChildren(new Option("Loading assessments…", ""));
        select.disabled = true;
        $("save-attendance").disabled = true;
        state.rows = [];
        render();
        if (!current) {
            select.replaceChildren(new Option("Choose class-section", ""));
            render();
            return;
        }
        try {
        const data = await request(
            `exams&class_id=${encodeURIComponent(current.class_id)}` +
            `&academic_year_id=${encodeURIComponent(state.academicYearId)}`
        );
        if (requestId !== state.structureRequest) return;
        if (!Array.isArray(data.assessment_structure)) throw new Error("The assessment list API returned invalid data.");
        const latestVersionId = data.assessment_structure[0]?.structure_version_id;
        const byId = new Map();
        data.assessment_structure
            .filter(item => String(item.structure_version_id) === String(latestVersionId))
            .forEach(item => {
                if (!byId.has(String(item.assessment_id))) {
                    byId.set(String(item.assessment_id), {
                        id: String(item.assessment_id),
                        name: item.name,
                        type: item.type
                    });
                }
            });
        state.assessments = [...byId.values()];
        select.disabled = false;
        select.replaceChildren(new Option(
            state.assessments.length ? "Choose checkpoint or term" : "No assessments configured",
            ""
        ));
        state.assessments.forEach(item => select.add(new Option(item.name, item.id)));
        if (state.assessments.some(item => item.id === previous)) select.value = previous;
        $("assessment-note").textContent = selectedAssessment()
            ? `${selectedAssessment().type.replaceAll("_", " ")} attendance is recorded separately for each assessment.`
            : "";
        await loadRoster();
        } catch (error) {
            if (requestId === state.structureRequest) setError(error.message || "Assessments could not be loaded.");
        }
    };
    const load = async () => {
        try {
            const data = await request("teachers/homeroom");
            if (!Array.isArray(data.homeroom_assignments)) throw new Error("The HRT assignments API returned invalid data.");
            state.assignments = data.homeroom_assignments;
            if (!state.assignments.length) {
                $("no-hrt").classList.remove("hidden");
                return;
            }
            state.academicYearId = String(state.assignments[0].academic_year_id || "");
            if (!state.academicYearId) throw new Error("There is no active academic year for attendance entry.");
            state.assignments.forEach(item => $("class-section").add(new Option(
                `${item.class_name} · Section ${item.section_name}`, String(item.section_id)
            )));
            $("attendance-workspace").classList.remove("hidden");
            await loadAssessments();
        } catch (error) {
            setError(error.message || "Attendance could not be loaded.");
        }
    };
    $("class-section").addEventListener("change", () =>
        loadAssessments().catch(error => setError(error.message || "Assessments could not be loaded."))
    );
    $("assessment-select").addEventListener("change", () => {
        const assessment = selectedAssessment();
        $("assessment-note").textContent = assessment
            ? `${assessment.type.replaceAll("_", " ")} attendance is recorded separately for each assessment.`
            : "";
        loadRoster().catch(error => setError(error.message || "Attendance could not be loaded."));
    });
    $("total-days").addEventListener("input", () =>
        document.querySelectorAll("#student-rows input[data-student-id]").forEach(updateAbsent)
    );
    $("save-attendance").addEventListener("click", async () => {
        const button = $("save-attendance");
        button.disabled = true;
        try {
            await save();
        } catch (error) {
            setError(error.message || "Attendance could not be saved.");
        } finally {
            button.disabled = state.loadedContext !== contextKey();
        }
    });
    load();
})();
