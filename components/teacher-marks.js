(() => {
    const byId = id => document.getElementById(id);
    const setActiveTab = name => {
        const entryActive = name === "entry";
        const entryTab = byId("entry-tab");
        const previousTab = byId("previous-tab");
        byId("entry-view").classList.toggle("hidden", !entryActive);
        byId("previous-view").classList.toggle("hidden", entryActive);
        entryTab.setAttribute("aria-selected", String(entryActive));
        previousTab.setAttribute("aria-selected", String(!entryActive));
        entryTab.tabIndex = entryActive ? 0 : -1;
        previousTab.tabIndex = entryActive ? -1 : 0;
        entryTab.className = entryActive
            ? "whitespace-nowrap rounded-lg bg-bmjs-maroon px-4 py-2 text-sm font-semibold text-white"
            : "whitespace-nowrap rounded-lg px-4 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50";
        previousTab.className = entryActive
            ? "whitespace-nowrap rounded-lg px-4 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50"
            : "whitespace-nowrap rounded-lg bg-bmjs-maroon px-4 py-2 text-sm font-semibold text-white";
        if (!entryActive) renderPrevious();
    };
    const refs = {
        classSelect: byId("class-select"),
        sectionSelect: byId("section-select"),
        subjectSelect: byId("subject-select"),
        assessmentSelect: byId("assessment-select"),
        rows: byId("marks-rows"),
        search: byId("student-search"),
        status: byId("mark-status-filter"),
        error: byId("page-error"),
        notice: byId("notice")
    };
    const state = { bootstrap: null, structures: new Map(), students: [], results: [], resultId: null, saveTimer: null, savePromise: null, pending: new Map(), rosterRequest: 0, leaving: false, allowUnload: false, workflow: "edit" };

    const api = async (path, method = "GET", body = null) => {
        const headers = { Accept: "application/json" };
        if (body !== null) {
            const csrfResponse = await fetch("api.php?path=auth/csrf", { credentials: "same-origin", headers });
            const csrf = await csrfResponse.json();
            if (!csrfResponse.ok) throw new Error(csrf.error || "Unable to start a secure request.");
            headers["Content-Type"] = "application/json";
            headers["X-CSRF-Token"] = csrf.csrf_token;
        }
        const response = await fetch(`api.php?path=${path}`, {
            method, credentials: "same-origin", headers,
            ...(body === null ? {} : { body: JSON.stringify(body) })
        });
        const data = await response.json();
        if (!response.ok) {
            const error = new Error(data.error || `Request failed (${response.status}).`);
            error.status = response.status;
            throw error;
        }
        return data;
    };
    const showError = message => {
        refs.error.textContent = message;
        refs.error.classList.remove("hidden");
        refs.notice.classList.add("hidden");
    };
    const showNotice = (message, type = "info") => {
        refs.notice.className = `mb-5 rounded-xl border px-4 py-3 text-sm ${
            type === "error" ? "border-red-200 bg-red-50 text-red-800" :
            type === "success" ? "border-emerald-200 bg-emerald-50 text-emerald-800" :
            "border-blue-200 bg-blue-50 text-blue-800"
        }`;
        refs.notice.textContent = message;
        refs.notice.classList.remove("hidden");
    };
    const currentAssignment = () => state.bootstrap.assignments.find(item =>
        String(item.class_id) === refs.classSelect.value &&
        String(item.section_id) === refs.sectionSelect.value &&
        String(item.subject_id) === refs.subjectSelect.value
    ) || null;
    const currentSubject = () => state.bootstrap.subjects.find(item => String(item.id) === refs.subjectSelect.value) || null;
    const currentAssessment = () => (state.structures.get(refs.classSelect.value) || [])
        .find(item => String(item.id) === refs.assessmentSelect.value) || null;
    const keyFor = (offeringId, assessmentId) => `${offeringId}:${assessmentId}`;
    const exactResultFor = (offeringId, assessmentId) => state.results.find(item =>
        String(item.offering_id) === String(offeringId) && String(item.assessment_id) === String(assessmentId)
    ) || null;
    const resultFor = (offeringId, assessmentId) => {
        const exact = exactResultFor(offeringId, assessmentId);
        if (exact) return exact;
        const assessment = (state.structures.get(refs.classSelect.value) || [])
            .find(item => String(item.id) === String(assessmentId));
        if (!assessment?.stable_key) return null;
        return [...state.results].sort((a, b) => Number(b.id) - Number(a.id)).find(item =>
            String(item.offering_id) === String(offeringId) &&
            item.assessment_stable_key === assessment.stable_key
        ) || null;
    };
    const displayAssessment = (assessment, result) => result && ["submitted", "approved"].includes(result.status)
        ? { ...assessment, mode: result.assessment_mode || assessment.mode,
            fa_max: result.fa_maximum ?? assessment.fa_max, sa_max: result.sa_maximum ?? assessment.sa_max }
        : assessment;
    const resultPriority = assignment => {
        const assessment = currentAssessment();
        if (!assessment) return 0;
        const result = resultFor(assignment.offering_id, assessment.id);
        if (!result) return 0;
        if (["draft", "returned"].includes(result.status)) return 1;
        if (result.status === "submitted") return 2;
        if (result.status === "approved") return 3;
        return 1;
    };
    const prioritizeSubjects = (selectFirst = false) => {
        const assignments = state.bootstrap.assignments.filter(item =>
            String(item.class_id) === refs.classSelect.value &&
            String(item.section_id) === refs.sectionSelect.value
        );
        const assignmentBySubject = new Map(assignments.map(item => [String(item.subject_id), item]));
        const selectedSubject = refs.subjectSelect.value;
        const options = [...refs.subjectSelect.options].sort((left, right) => {
            const priority = resultPriority(assignmentBySubject.get(left.value)) -
                resultPriority(assignmentBySubject.get(right.value));
            return priority || left.text.localeCompare(right.text);
        });
        refs.subjectSelect.replaceChildren(...options);
        if (selectFirst && options.length) refs.subjectSelect.value = options[0].value;
        else if (options.some(option => option.value === selectedSubject)) refs.subjectSelect.value = selectedSubject;
        return refs.subjectSelect.value !== selectedSubject;
    };
    const currentRecords = () => {
        const assignment = currentAssignment();
        const assessment = currentAssessment();
        if (!assignment || !assessment) return {};
        return resultFor(assignment.offering_id, assessment.id)?.records || {};
    };
    const complete = (record, subject, assessment) => {
        if (!assessment) return false;
        if (record.exam_attendance === "exempt") return true;
        if (assessment.teacher_comments && !String(record.teacher_comment || "").trim()) return false;
        if (record.exam_attendance !== "present") return true;
        if (subject?.grading_mode === "grade") {
            return Boolean(record.grade);
        }
        return (assessment.fa_max <= 0 || record.formative_marks !== null) &&
            (assessment.sa_max <= 0 || record.summative_marks !== null);
    };
    const isQuarterMark = value => Math.abs(value * 4 - Math.round(value * 4)) < 0.0000001;
    const bindMarkInput = (input, maximum) => {
        let previous = String(input.value);
        let committed = previous;
        const message = `Enter 0 to ${maximum}, using whole marks or .25, .50, .75 only.`;
        const editable = text => /^(?:\d+(?:\.(?:[0257]?|00|25|50|75))?|\.(?:[0257]?|00|25|50|75))?$/.test(text)
            && (text === "" || text === "." || Number(text) <= maximum);
        const complete = text => text === "" || (text !== "." && Number.isFinite(Number(text))
            && Number(text) >= 0 && Number(text) <= maximum && isQuarterMark(Number(text)));
        const reject = () => showNotice(`Mark not entered. ${message} The previous accepted mark has been kept.`, "error");
        input.addEventListener("beforeinput", event => {
            if (event.isComposing || !event.inputType?.startsWith("insert") || event.data === null) return;
            const start = input.selectionStart, end = input.selectionEnd;
            if (start === null || end === null) return;
            const proposed = input.value.slice(0, start) + event.data + input.value.slice(end);
            if (!editable(proposed)) { event.preventDefault(); reject(); }
        });
        input.addEventListener("blur", () => {
            if (!complete(input.value)) {
                input.value = committed;
                previous = committed;
                reject();
            }
            input.setCustomValidity("");
            input.setAttribute("aria-invalid", "false");
        });
        return {
            capture() {
                // Paste, drop, autofill and browsers without beforeinput still take this path.
                if (!editable(input.value)) {
                    input.value = previous;
                    input.setCustomValidity("");
                    reject();
                    return false;
                }
                previous = input.value;
                input.setCustomValidity("");
                input.setAttribute("aria-invalid", String(!complete(input.value)));
                if (!complete(input.value)) return false; // e.g. 8.2 while completing 8.25
                committed = input.value;
                return true;
            },
            validate() {
                if (!complete(input.value)) {
                    input.setCustomValidity(message);
                    input.setAttribute("aria-invalid", "true");
                    input.reportValidity();
                    return false;
                }
                input.setCustomValidity("");
                input.setAttribute("aria-invalid", "false");
                return true;
            }
        };
    };
    const numericGrade = percentage => state.bootstrap.grading_scale.find(band =>
        percentage >= Number(band.minimum_percentage)
    ) || null;
    const gradeBadgeClass = label => ({
        "A*": "bg-emerald-50 text-emerald-700",
        "A": "bg-emerald-50 text-emerald-700",
        "B": "bg-yellow-50 text-yellow-800",
        "C": "bg-orange-100 text-orange-800",
        "D": "bg-red-100 text-red-800",
        "U": "bg-yellow-600 text-white"
    })[String(label || "").trim().toUpperCase()] || "bg-gray-100 text-gray-700";
    const styleGradeBadge = (badge, label) => {
        if (String(label || "").trim().toUpperCase() !== "U") return;
        badge.style.cssText = "display:inline-flex;width:26px;height:26px;padding:0;border-radius:50%;align-items:center;justify-content:center;background-color:#a16207;color:#fff;font-size:12px;font-weight:700;line-height:1";
    };
    const selectedRows = () => state.students.map(student => {
        const record = currentRecords()[String(student.id)] || {};
        const excluded = student.exception_excluded || record.exam_attendance === "exempt";
        return {
            student,
            record: {
                formative_marks: excluded ? null : record.formative_marks ?? null,
                summative_marks: excluded ? null : record.summative_marks ?? null,
                effective_percentage: record.effective_percentage ?? null,
                eligible_maximum: excluded ? 0 : record.eligible_maximum ?? null,
                exception_label: student.exception_label || record.exception_label || "Excluded",
                exam_attendance: excluded ? "exempt" : record.exam_attendance || "present",
                grade: excluded ? null : record.grade ?? null,
                award_note: excluded ? null : record.award_note ?? null,
                teacher_comment: excluded ? "" : record.teacher_comment ?? ""
            }
        };
    });
    const toPayloadRecords = () => selectedRows().map(({ student, record }) => ({
        student_id: Number(student.id),
        formative: record.formative_marks === "" ? null : record.formative_marks,
        summative: record.summative_marks === "" ? null : record.summative_marks,
        attendance: record.exam_attendance,
        grade: record.grade,
        award_note: record.award_note,
        teacher_comment: record.teacher_comment || null
    }));
    const renderAssessmentOptions = () => {
        const current = refs.assessmentSelect.value;
        const subject = currentSubject();
        const options = (state.structures.get(refs.classSelect.value) || []).filter(item =>
            (item.active || resultFor(currentAssignment()?.offering_id, item.id)?.status === "returned")
            && (!item.numeric_disabled || subject?.grading_mode === "grade") && (item.mode === "standalone" || item.mode === "overall_blend" || subject?.grading_mode === "grade" || item.teacher_comments)
        );
        refs.assessmentSelect.replaceChildren();
        options.forEach(item => {
            const option = document.createElement("option");
            option.value = String(item.id);
            option.textContent = item.name;
            refs.assessmentSelect.append(option);
        });
        if (options.some(item => String(item.id) === current)) refs.assessmentSelect.value = current;
        if (!options.length) {
            const option = document.createElement("option");
            option.value = "";
            option.textContent = "No active assessments";
            refs.assessmentSelect.append(option);
        }
        refs.assessmentSelect.disabled = options.length === 0;
        renderRoster();
    };
    const fillSelect = (select, items, value, label, emptyLabel) => {
        select.replaceChildren();
        items.forEach(item => {
            const option = document.createElement("option");
            option.value = String(item[value]);
            option.textContent = label(item);
            select.append(option);
        });
        if (items.length === 0) {
            const option = document.createElement("option");
            option.value = "";
            option.textContent = emptyLabel;
            select.append(option);
        }
    };
    const loadStudents = async () => {
        const requestId = ++state.rosterRequest;
        const assignment = currentAssignment();
        state.students = [];
        renderRoster();
        if (!assignment) {
            state.students = [];
            renderRoster();
            return;
        }
        const assessment = currentAssessment();
        const data = await api(`students&class_id=${encodeURIComponent(assignment.class_id)}&section_id=${encodeURIComponent(assignment.section_id)}&status=active` + (assessment ? `&offering_id=${assignment.offering_id}&assessment_id=${assessment.id}` : ""));
        if (requestId !== state.rosterRequest) return;
        state.students = data.students || [];
        renderRoster();
    };
    const applyResults = (data, render = true) => {
        const grouped = new Map();
        for (const row of data.results || []) {
            if (String(row.teacher_id) !== String(state.bootstrap.user.id)) continue;
            const id = String(row.id);
            let item = grouped.get(id);
            if (!item) {
                item = {
                    id: Number(row.id), current_revision: Number(row.current_revision), status: row.status, offering_id: Number(row.offering_id),
                    assessment_id: Number(row.assessment_id), assessment_stable_key: row.assessment_stable_key,
                    assessment_name: row.assessment_name, records: {},
                    review_note: row.review_note,
                    is_current_logical_result: row.is_current_logical_result,
                    assessment_mode: row.assessment_mode,
                    teacher_comments: Boolean(Number(row.saved_teacher_comments)),
                    fa_maximum: Number(row.fa_maximum), sa_maximum: Number(row.sa_maximum),
                    structure_conflict_status: row.structure_conflict_status || null,
                    structure_conflict_reason: row.structure_conflict_reason || null
                };
                grouped.set(id, item);
            }
            if (row.student_id !== null && row.student_id !== undefined) {
                item.records[String(row.student_id)] = {
                    formative_marks: row.formative_marks === null ? null : Number(row.formative_marks),
                    summative_marks: row.summative_marks === null ? null : Number(row.summative_marks),
                    effective_percentage: row.effective_percentage === null ? null : Number(row.effective_percentage),
                    eligible_maximum: row.eligible_maximum == null ? null : Number(row.eligible_maximum),
                    exception_label: row.exception_label,
                    exam_attendance: row.exam_attendance,
                    grade: row.grade,
                    award_note: row.award_note,
                    teacher_comment: row.teacher_comment
                };
            }
        }
        // Do not let a background read replace edits waiting to be saved.
        for (const pending of state.pending.values()) {
            for (const [id, loaded] of grouped) {
                if (Number(loaded.offering_id) === pending.offeringId && Number(loaded.assessment_id) === pending.assessmentId) grouped.delete(id);
            }
            grouped.set(String(pending.result.id || `local:${pending.key}`), pending.result);
        }
        state.results = [...new Set(grouped.values())];
        // Calculated comments can be returned on their saved structure. Keep
        // that exact assessment selectable so its source provenance stays intact.
        for (const result of state.results) {
            if (result.status !== "returned" || result.assessment_mode !== "calculated"
                || Number(result.is_current_logical_result) === 0) continue;
            const assignment = state.bootstrap.assignments.find(item => Number(item.offering_id) === result.offering_id);
            if (!assignment) continue;
            const assessments = state.structures.get(String(assignment.class_id)) || [];
            if (!assessments.some(item => Number(item.id) === result.assessment_id)) {
                assessments.push({ id: result.assessment_id, stable_key: result.assessment_stable_key,
                    name: `${result.assessment_name} · Returned correction`, mode: result.assessment_mode,
                    active: false, teacher_comments: result.teacher_comments,
                    fa_max: result.fa_maximum, sa_max: result.sa_maximum });
                state.structures.set(String(assignment.class_id), assessments);
            }
        }
        if (render) {
            renderRoster();
            renderPrevious();
        }
    };
    const loadResults = async () => applyResults(await api("results"));
    const saveDraft = async () => {
        window.clearTimeout(state.saveTimer);
        if (state.savePromise) return state.savePromise;
        if (!state.pending.size) return;
        const promise = (async () => {
            try {
                while (state.pending.size) {
                    const pending = state.pending.values().next().value;
                    if (pending.blocked) throw pending.blocked;
                    const generation = pending.generation;
                    // Snapshot this assignment's queued payload before awaiting any network call.
                    const records = pending.records;
                    let saved;
                    try {
                        saved = await api("results/drafts", "PUT", {
                            offering_id: pending.offeringId,
                            assessment_id: pending.assessmentId,
                            expected_revision: Number(pending.result.current_revision || 0),
                            records
                        });
                    } catch (error) {
                        if ([409, 428].includes(error.status)) pending.blocked = error;
                        throw error;
                    }
                    pending.result.id = Number(saved.result_id);
                    pending.result.current_revision = Number(saved.current_revision);
                    // Local records may have changed during this request. Never replace them
                    // with its older snapshot; drain the newer generation in the next iteration.
                    if (pending.generation === generation) state.pending.delete(pending.key);
                }
                byId("autosave-label").textContent = `Draft saved · ${new Date().toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })}`;
                refs.error.classList.add("hidden");
                byId("draft-recovery").classList.add("hidden");
            } catch (error) {
                byId("autosave-label").textContent = "Changes not saved";
                byId("draft-recovery").classList.remove("hidden");
                showError(error.message);
                throw error;
            }
        })();
        state.savePromise = promise;
        try {
            await promise;
        } finally {
            if (state.savePromise === promise) state.savePromise = null;
            if (refreshQueued && !hasUnsavedChanges() && !rosterHasFocus()) void refreshTeacherState();
        }
    };
    const scheduleSave = () => {
        const assignment = currentAssignment();
        const assessment = currentAssessment();
        if (!assignment || !assessment) return;
        const result = exactResultFor(assignment.offering_id, assessment.id);
        if (!result || ["submitted", "approved"].includes(result.status)) return;
        const key = keyFor(assignment.offering_id, assessment.id);
        let pending = state.pending.get(key);
        if (!pending) {
            pending = { key, result, offeringId: Number(assignment.offering_id), assessmentId: Number(assessment.id), generation: 0 };
            state.pending.set(key, pending);
        }
        pending.generation++;
        pending.records = toPayloadRecords();
        byId("autosave-label").textContent = "Saving draft…";
        window.clearTimeout(state.saveTimer);
        state.saveTimer = window.setTimeout(() => saveDraft().catch(() => {}), 600);
    };
    const updateRecord = (studentId, field, value, render = true) => {
        if (state.leaving) return;
        if (state.students.find(student => Number(student.id) === Number(studentId))?.exception_excluded
            || currentRecords()[String(studentId)]?.exam_attendance === "exempt") return;
        const assignment = currentAssignment();
        const assessment = currentAssessment();
        if (!assignment || !assessment) return;
        if (["formative_marks", "summative_marks"].includes(field) && value !== null) {
            const maximum = assessment[field === "formative_marks" ? "fa_max" : "sa_max"];
            if (typeof value !== "number" || !Number.isFinite(value) || value < 0 || !isQuarterMark(value)
                || (maximum != null && value > Number(maximum))) {
                showNotice("Invalid mark was not saved. Enter a mark within the component maximum in 0.25 increments.", "error");
                return;
            }
        }
        let result = exactResultFor(assignment.offering_id, assessment.id);
        if (!result) {
            const previous = resultFor(assignment.offering_id, assessment.id);
            if (previous && ["submitted", "approved"].includes(previous.status)) return;
            result = {
                id: null, current_revision: 0, status: "draft", offering_id: Number(assignment.offering_id),
                assessment_id: Number(assessment.id), assessment_stable_key: assessment.stable_key,
                assessment_name: assessment.name, records: previous ? JSON.parse(JSON.stringify(previous.records)) : {}
            };
            state.results.push(result);
        }
        if (["submitted", "approved"].includes(result.status)) return;
        if (!result.records[String(studentId)]) result.records[String(studentId)] = {
            formative_marks: null, summative_marks: null, exam_attendance: "present", grade: null, award_note: null, teacher_comment: ""
        };
        if (result.records[String(studentId)][field] === value) {
            if (render) renderRoster();
            return;
        }
        result.records[String(studentId)][field] = value;
        if (["formative_marks", "summative_marks", "exam_attendance"].includes(field)) {
            result.records[String(studentId)].effective_percentage = null;
            result.records[String(studentId)].eligible_maximum = null;
        }
        if (field === "exam_attendance" && value !== "present") {
            result.records[String(studentId)].formative_marks = null;
            result.records[String(studentId)].summative_marks = null;
            result.records[String(studentId)].grade = null;
        }
        if (render) renderRoster();
        scheduleSave();
    };
    const renderRoster = () => {
        if (!state.bootstrap) return;
        const assignment = currentAssignment();
        const subject = currentSubject();
        const selectedAssessment = currentAssessment();
        const result = assignment && selectedAssessment ? resultFor(assignment.offering_id, selectedAssessment.id) : null;
        const assessment = displayAssessment(selectedAssessment, result);
        const gradeOnly = subject?.grading_mode === "grade";
        const calculated = assessment?.mode === "calculated" && !gradeOnly;
        const locked = result && ["submitted", "approved"].includes(result.status) || calculated && !result;
        const students = selectedRows().filter(({ student, record }) => {
            const query = refs.search.value.trim().toLowerCase();
            const matches = `${student.full_name} ${student.admission_number || ""}`.toLowerCase().includes(query);
            const done = assessment && complete(record, subject, assessment);
            const maximum = assessment ? assessment.fa_max + assessment.sa_max : 0;
            const total = (record.formative_marks || 0) + (record.summative_marks || 0);
            const low = subject?.grading_mode !== "grade" && done && maximum > 0 && (record.effective_percentage ?? total / maximum * 100) < 50;
            return matches && (refs.status.value === "all" || (refs.status.value === "complete" ? done : refs.status.value === "incomplete" ? !done : refs.status.value === "low" ? low : true));
        });
        refs.rows.replaceChildren();
        byId("roster-title").textContent = assignment
            ? `${assignment.class_name} · ${assignment.section_name} · ${subject?.name || ""}` : "Class roster";
        byId("roster-subtitle").textContent = assessment
            ? `${state.bootstrap.academic_year?.name || ""} · ${assessment.name} · ${state.students.length} students${assessment.mode === "overall_blend" ? ` · Overall blend: ${assessment.blend_source_summary || "earlier assessments"} plus ${assessment.current_term_weight}% current-term F.A./S.A. Shown %/grade is this term until an administrator approves the blend.` : ""}`
            : assignment
                ? `No active assessments are configured for ${assignment.class_name}. Ask the Super Admin to configure the assessment structure.`
                : "Choose an assignment with an active assessment.";
        if (calculated) byId("roster-subtitle").textContent += result
            ? " · Calculated marks are read-only. Complete the teacher comments and submit for review."
            : " · Waiting for approved source assessments before comments can be entered.";
        byId("year-badge").textContent = state.bootstrap.academic_year?.name || "No active academic year";
        byId("formative-heading").classList.remove("hidden");
        byId("formative-heading").textContent = gradeOnly ? "Grade" : `F.A. / ${assessment?.fa_max ?? "—"}`;
        byId("summative-heading").classList.toggle("hidden", gradeOnly);
        byId("total-heading").classList.toggle("hidden", gradeOnly);
        byId("computed-grade-heading").classList.toggle("hidden", gradeOnly);
        byId("percentage-heading").classList.toggle("hidden", gradeOnly);
        byId("teacher-comment-heading").classList.toggle("hidden", !assessment?.teacher_comments);
        byId("teacher-comment-heading").textContent = `Teacher comment${assessment?.teacher_comments ? " (required)" : ""}`;
        byId("summative-heading").textContent = `S.A. / ${assessment?.sa_max ?? "—"}`;
        const open = Boolean(assessment && !locked);
        byId("review-button").disabled = !open || !state.students.length;
        byId("submit-button").disabled = !open || !state.students.length;
        byId("workflow-badge").textContent = locked
            ? result ? `${result.status} · Read only` : "Waiting for approved sources"
            : state.workflow === "review" ? "Review" : "Draft";
        byId("workflow-badge").className = locked
            ? "rounded-full bg-gray-100 px-2.5 py-1 text-xs font-bold text-gray-700"
            : "rounded-full bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-800";
        byId("progress-panel").classList.toggle("hidden", locked);
        byId("empty-state").classList.toggle("hidden", students.length !== 0);
        if (!students.length) {
            byId("empty-title").textContent = !assessment
                ? "No active assessment"
                : state.students.length ? "No students match this filter" : "No students to show";
            byId("empty-message").textContent = !assessment
                ? "Ask the Super Admin to configure an active assessment structure for this class."
                : "Choose an assignment with active enrolled students.";
        }
        const addCell = (row, text, className = "px-4 py-3 text-center") => {
            const cell = document.createElement("td");
            cell.className = className;
            cell.textContent = text;
            row.append(cell);
            return cell;
        };
        students.forEach(({ student, record }, index) => {
            const row = document.createElement("tr");
            row.className = "hover:bg-gray-50/80";
            addCell(row, String(index + 1).padStart(2, "0"), "px-4 py-3 font-semibold text-gray-400");
            const studentCell = addCell(row, "");
            const name = document.createElement("p");
            name.className = "font-semibold";
            name.textContent = student.full_name;
            const admission = document.createElement("p");
            admission.className = "mt-0.5 text-xs text-gray-500";
            admission.textContent = student.admission_number || String(student.id);
            studentCell.append(name, admission);
            const attendanceCell = addCell(row, "");
            const attendance = document.createElement("select");
            attendance.className = "rounded-lg border border-gray-200 bg-white px-2 py-2 text-xs font-semibold";
            attendance.setAttribute("aria-label", `${student.full_name} exam attendance`);
            [["present", "Present"], ["absent", "Absent"], ["late", "Late"], ["excused", "Excused"], ["new_student", "New student"]].forEach(([value, label]) => {
                const option = document.createElement("option");
                option.value = value;
                option.textContent = label;
                attendance.append(option);
            });
            attendance.value = record.exam_attendance;
            if (record.exam_attendance === "exempt") {
                const option = document.createElement("option"); option.value="exempt"; option.textContent=record.exception_label; attendance.append(option); attendance.value="exempt";
            }
            attendance.disabled = Boolean(locked) || calculated || Boolean(record.award_note) || record.exam_attendance === "exempt";
            attendance.addEventListener("change", () => updateRecord(student.id, "exam_attendance", attendance.value));
            attendanceCell.append(attendance);
            if (gradeOnly) {
                const gradeCell = addCell(row, "");
                const select = document.createElement("select");
                select.className = "rounded-lg border border-gray-200 bg-white px-2 py-2 text-xs font-semibold";
                select.setAttribute("aria-label", `${student.full_name} grade`);
                const placeholder = document.createElement("option");
                placeholder.value = "";
                placeholder.textContent = "Select grade";
                select.append(placeholder);
                (subject.grade_options || []).forEach(grade => {
                    const option = document.createElement("option");
                    option.value = grade;
                    option.textContent = grade;
                    select.append(option);
                });
                select.value = record.grade || "";
                select.disabled = Boolean(locked) || record.exam_attendance !== "present" || Boolean(record.award_note);
                select.addEventListener("change", () => updateRecord(student.id, "grade", select.value || null));
                gradeCell.append(select);
                gradeCell.dataset.gradeOnlyColumn = "";
                for (let i = 0; i < 4; i++) {
                    const cell = document.createElement("td");
                    cell.className = "hidden";
                    if (i === 0) cell.dataset.gradeOnlyColumn = "";
                    row.append(cell);
                }
                const status = complete(record, subject, assessment);
                addCell(row, record.exam_attendance === "exempt" ? record.exception_label : record.exam_attendance === "new_student" ? "New student · excluded" : status ? "Complete" : "Missing", "px-4 py-3 text-center font-semibold");
            } else {
                [["formative_marks", assessment?.fa_max || 0], ["summative_marks", assessment?.sa_max || 0]].forEach(([field, maximum]) => {
                    const cell = addCell(row, "");
                    const input = document.createElement("input");
                    input.type = "text";
                    input.inputMode = "decimal";
                    input.autocomplete = "off";
                    input.min = "0";
                    input.max = String(maximum);
                    input.step = "0.25";
                    input.className = "score-input";
                    input.value = record[field] ?? "";
                    input.disabled = Boolean(locked) || calculated || record.exam_attendance !== "present" || maximum <= 0;
                    input.dataset.markField = `${student.id}:${field}`;
                    input.setAttribute("aria-label", `${student.full_name} ${field === "formative_marks" ? "F.A." : "S.A."} mark`);
                    const markInput = bindMarkInput(input, maximum);
                    const validateMark = () => markInput.validate();
                    input.addEventListener("change", () => {
                        if (validateMark()) updateRecord(student.id, field, input.value === "" ? null : Number(input.value));
                    });
                    input.addEventListener("keydown", event => {
                        if (event.key === "Tab" && !validateMark()) { event.preventDefault(); return; }
                        if (event.key !== "Enter" || event.isComposing) return;
                        event.preventDefault();
                        if (event.repeat || !validateMark()) return;
                        const editableMarks = () => [...refs.rows.querySelectorAll(".score-input:not(:disabled)")];
                        const fields = editableMarks();
                        const next = fields.slice(fields.indexOf(input) + 1);
                        if (!next.length) return;
                        // Leaving the field can rebuild the roster. Restore focus by field identity.
                        input.blur();
                        const currentFields = new Map(editableMarks().map(mark => [mark.dataset.markField, mark]));
                        const target = next.map(mark => currentFields.get(mark.dataset.markField)).find(Boolean);
                        (target || currentFields.get(input.dataset.markField))?.focus();
                    });
                    input.addEventListener("input", () => {
                        if (!markInput.capture()) return;
                        // Capture keystrokes as edits, including while the field remains
                        // focused. Waiting for blur would miss tab close/reload/logout.
                        updateRecord(student.id, field, input.value === "" ? null : Number(input.value), false);
                        const row = input.closest("tr");
                        const percentageCell = row?.querySelector("[data-percentage-cell]");
                        if (!percentageCell) return;
                        const inputs = [...row.querySelectorAll(".score-input")];
                        const entered = inputs.some(markInput => markInput.value !== "");
                        const enteredTotal = inputs.reduce((sum, markInput) =>
                            sum + (markInput.value === "" ? 0 : Number(markInput.value)), 0);
                        percentageCell.textContent = entered && maximumTotal > 0
                            ? `${((enteredTotal / maximumTotal) * 100).toFixed(2)}%`
                            : "—";
                    });
                    cell.append(input);
                });
                const hasTotal = (record.exam_attendance === "present" || Boolean(record.award_note))
                    && complete(record, subject, assessment);
                const enteredTotal = (record.formative_marks || 0) + (record.summative_marks || 0);
                const maximumTotal = record.eligible_maximum ?? Number(assessment?.fa_max || 0) + Number(assessment?.sa_max || 0);
                const total = record.effective_percentage != null && maximumTotal > 0
                    ? maximumTotal * record.effective_percentage / 100
                    : enteredTotal;
                addCell(row, hasTotal ? `${Number(total.toFixed(2))}${record.eligible_maximum != null ? ` / ${record.eligible_maximum}` : ""}` : "—");
                const gradeCell = addCell(row, "—");
                gradeCell.dataset.gradeOnlyColumn = "";
                const gradeBand = locked && record.grade ? { grade_label: record.grade } : hasTotal && maximumTotal > 0
                    ? record.effective_percentage != null
                        ? numericGrade(record.effective_percentage)
                        : numericGrade(enteredTotal / maximumTotal * 100)
                    : null;
                if (gradeBand) {
                    const grade = document.createElement("span");
                    grade.className = String(gradeBand.grade_label).trim().toUpperCase() === "U"
                        ? "rounded-full"
                        : `rounded-full px-2.5 py-1 text-xs font-bold ${gradeBadgeClass(gradeBand.grade_label)}`;
                    grade.textContent = gradeBand.grade_label;
                    styleGradeBadge(grade, gradeBand.grade_label);
                    gradeCell.replaceChildren(grade);
                }
                const hasEnteredMarks = (record.exam_attendance === "present" || Boolean(record.award_note))
                    && (record.formative_marks !== null || record.summative_marks !== null);
                addCell(row, hasEnteredMarks && maximumTotal > 0
                    ? `${(record.effective_percentage != null ? record.effective_percentage : enteredTotal / maximumTotal * 100).toFixed(2)}%`
                    : "—").dataset.percentageCell = "";
                const isDone = complete(record, subject, assessment);
                addCell(row, record.exam_attendance === "exempt" ? record.exception_label : record.exam_attendance === "new_student" ? "New student · excluded" : isDone ? "Complete" : record.exam_attendance !== "present" ? "Awaiting Admin" : "Missing", "px-4 py-3 text-center font-semibold");
            }
            if (assessment?.teacher_comments) {
                const commentCell = document.createElement("td");
                commentCell.className = "px-3 py-2";
                const comment = document.createElement("textarea");
                comment.rows = 2;
                comment.maxLength = 1000;
                comment.className = "w-64 min-w-48 rounded-lg border border-gray-200 px-2 py-1.5 text-xs";
                comment.setAttribute("aria-label", `${student.full_name} teacher comment`);
                comment.placeholder = "Required comment";
                comment.required = record.exam_attendance !== "exempt";
                comment.setAttribute("aria-required", String(comment.required));
                comment.value = record.teacher_comment || "";
                window.BMJSUrduComments.apply(comment, comment.value);
                comment.disabled = Boolean(locked) || record.exam_attendance === "exempt";
                comment.addEventListener("input", () => {
                    window.BMJSUrduComments.apply(comment, comment.value);
                    updateRecord(student.id, "teacher_comment", comment.value || null, false);
                });
                comment.addEventListener("change", renderRoster);
                commentCell.append(comment);
                row.append(commentCell);
            }
            refs.rows.append(row);
        });
        const countedRows = selectedRows().filter(({ record }) =>
            record.exam_attendance !== "new_student" || Boolean(assessment?.teacher_comments)
        );
        const completeCount = countedRows.filter(({ record }) => assessment && complete(record, subject, assessment)).length;
        const commentsComplete = !assessment?.teacher_comments || selectedRows().every(({ record }) =>
            record.exam_attendance === "exempt" || String(record.teacher_comment || "").trim() !== ""
        );
        byId("progress-label").textContent = `${completeCount} of ${countedRows.length} students complete`;
        byId("progress-bar").style.width = countedRows.length ? `${completeCount / countedRows.length * 100}%` : "0%";
        byId("table-count").textContent = `${students.length} students`;
        if (state.workflow === "review") {
            const completedRows = countedRows.filter(({ record }) => record.exam_attendance === "present" && assessment && complete(record, subject, assessment));
            const max = assessment ? assessment.fa_max + assessment.sa_max : 0;
            const average = !gradeOnly && completedRows.length && max > 0
                ? completedRows.reduce((sum, { record }) => sum + (record.effective_percentage ?? ((record.formative_marks || 0) + (record.summative_marks || 0)) / max * 100), 0) / completedRows.length
                : null;
            byId("review-student-count").textContent = String(countedRows.length);
            byId("review-completed-count").textContent = String(completeCount);
            byId("review-incomplete-count").textContent = String(countedRows.length - completeCount);
            byId("review-average").textContent = average === null ? "—" : `${average.toFixed(2)}%`;
        }
        byId("review-button").disabled = !open || !state.students.length;
        byId("submit-button").disabled = !open || completeCount !== countedRows.length || !commentsComplete;
    };
    const resetWorkflow = () => {
        state.workflow = "edit";
        byId("review-summary").classList.add("hidden");
        byId("review-summary").classList.remove("grid");
        byId("back-to-edit").classList.add("hidden");
        byId("submit-button").classList.add("hidden");
        byId("review-button").classList.remove("hidden");
    };
    const renderPrevious = () => {
        const container = byId("previous-list");
        container.replaceChildren();
        const items = state.results.filter(item =>
            ["submitted", "approved", "returned"].includes(item.status) || item.structure_conflict_status
        );
        byId("previous-count").textContent = String(items.length);
        byId("previous-empty").classList.toggle("hidden", items.length > 0);
        items.forEach(item => {
            const assignment = state.bootstrap.assignments.find(value => String(value.offering_id) === String(item.offering_id));
            const assessment = (state.structures.get(String(assignment?.class_id)) || []).find(value =>
                String(value.id) === String(item.assessment_id) || value.stable_key === item.assessment_stable_key
            );
            const subject = state.bootstrap.subjects.find(value => String(value.id) === String(assignment?.subject_id));
            const card = document.createElement("article");
            card.className = "rounded-2xl border border-gray-200 bg-white p-5";
            const heading = document.createElement("h3");
            heading.className = "font-heading text-lg font-bold";
            heading.textContent = `${assignment?.class_name || "Class"} · ${assignment?.section_name || "Section"} · ${subject?.name || "Subject"}`;
            const summary = document.createElement("p");
            summary.className = "mt-1 text-sm text-bmjs-muted";
            summary.textContent = item.structure_conflict_status
                ? `${assessment?.name || "Assessment"} · Structure conflict ${item.structure_conflict_status} · ${item.structure_conflict_reason || "Old revision is preserved."}`
                : `${item.assessment_name || assessment?.name || "Assessment"} · ${item.status} · ${Object.keys(item.records).length} student records`;
            card.append(heading, summary);
            if (item.status === "returned" && Number(item.is_current_logical_result) !== 0 && item.structure_conflict_status !== "pending") {
                const note = document.createElement("p");
                note.className = "mt-2 whitespace-pre-wrap text-sm text-amber-900";
                note.textContent = item.review_note || "The administrator returned this result for correction.";
                const edit = document.createElement("button");
                edit.type = "button";
                edit.className = "mt-3 rounded-xl bg-bmjs-maroon px-4 py-2 text-sm font-bold text-white";
                edit.textContent = "Correct and resubmit";
                edit.addEventListener("click", () => openReturnedResult(item).catch(error => showError(error.message)));
                card.append(note, edit);
            }
            if (item.structure_conflict_status === "pending") {
                const resolve = document.createElement("button");
                resolve.type = "button";
                resolve.className = "mt-4 rounded-xl bg-bmjs-maroon px-4 py-2 text-sm font-bold text-white hover:opacity-90";
                resolve.textContent = "Acknowledge and continue with the new structure";
                resolve.addEventListener("click", async () => {
                    if (!window.confirm("The old draft revision will remain preserved. You will continue entry under the new assessment structure. Resolve this conflict?")) return;
                    try {
                        await api(`results/${item.id}/resolve-structure`, "POST", {
                            note: "Teacher acknowledged the updated assessment structure and preserved the old draft."
                        });
                        item.structure_conflict_status = "resolved";
                        renderPrevious();
                        showNotice("The old revision is preserved. Select the current assessment to continue.", "success");
                    } catch (error) {
                        showError(error.message);
                    }
                });
                card.append(resolve);
            }
            container.append(card);
        });
    };
    const populateClasses = () => {
        const classes = [...new Map(state.bootstrap.assignments.map(item => [String(item.class_id), item])).values()];
        fillSelect(refs.classSelect, classes, "class_id", item => item.class_name, "No assignments available");
        populateSections();
    };
    const populateSections = () => {
        const sections = [...new Map(state.bootstrap.assignments
            .filter(item => String(item.class_id) === refs.classSelect.value)
            .map(item => [String(item.section_id), item])).values()];
        fillSelect(refs.sectionSelect, sections, "section_id", item => item.section_name, "No sections assigned");
        populateSubjects();
    };
    const populateSubjects = () => {
        const assignments = state.bootstrap.assignments.filter(item =>
            String(item.class_id) === refs.classSelect.value && String(item.section_id) === refs.sectionSelect.value
        );
        const subjects = assignments.map(item => state.bootstrap.subjects.find(subject => String(subject.id) === String(item.subject_id))).filter(Boolean);
        fillSelect(refs.subjectSelect, subjects, "id", item => item.name, "No subjects assigned");
        prioritizeSubjects(true);
        renderAssessmentOptions();
        loadStudents().catch(error => showError(error.message));
    };
    const loadStructure = async classId => {
        const data = await api(`exams/structure&class_id=${encodeURIComponent(classId)}`);
        const rows = data.assessment_structure || [];
        const latestVersion = Math.max(0, ...rows.map(row => Number(row.version_number)));
        const assessments = new Map();
        rows.filter(row => Number(row.version_number) === latestVersion).forEach(row => {
            const id = String(row.assessment_id);
            if (!assessments.has(id)) assessments.set(id, {
                id: Number(row.assessment_id), name: row.name, stable_key: row.stable_key,
                mode: row.mode, active: Boolean(Number(row.is_active)),
                numeric_disabled: Boolean(row.numeric_disabled),
                teacher_comments: Boolean(Number(row.teacher_comments)),
                fa_max: 0, sa_max: 0, overall_blend_sources: [],
                blend_source_summary: "", current_term_weight: 100, componentsSeen: new Set()
            });
            const item = assessments.get(id);
            if (Array.isArray(row.overall_blend_sources) && row.overall_blend_sources.length) {
                item.overall_blend_sources = row.overall_blend_sources.map(source => ({
                    name: source.source_name,
                    weight_percent: Number(source.weight_percent)
                }));
                const earlierWeight = item.overall_blend_sources.reduce((sum, source) => sum + source.weight_percent, 0);
                item.current_term_weight = 100 - earlierWeight;
                item.blend_source_summary = item.overall_blend_sources
                    .map(source => `${source.name} ${source.weight_percent}%`).join(", ");
            }
            if (row.component && !item.componentsSeen.has(row.component)) {
                item.componentsSeen.add(row.component);
                if (Number(row.is_included)) item[`${row.component}_max`] = Number(row.maximum_marks);
            }
        });
        state.structures.set(String(classId), [...assessments.values()]);
    };
    const review = () => {
        const assessment = currentAssessment();
        const subject = currentSubject();
        if (!assessment) return;
        const missing = selectedRows().filter(({ record }) => !complete(record, subject, assessment));
        if (missing.length) {
            const missingComments = selectedRows().some(({ record }) =>
                assessment.teacher_comments && !String(record.teacher_comment || "").trim()
            );
            showNotice(missingComments
                ? "Enter a teacher comment for every student before reviewing these marks."
                : `${missing.length} student record${missing.length === 1 ? "" : "s"} need${missing.length === 1 ? "s" : ""} a grade or required marks before review.`, "error");
            return;
        }
        state.workflow = "review";
        byId("workflow-badge").textContent = "Review";
        if (subject?.grading_mode !== "grade") {
            byId("review-summary").classList.remove("hidden");
            byId("review-summary").classList.add("grid");
        }
        byId("back-to-edit").classList.remove("hidden");
        byId("review-button").classList.add("hidden");
        byId("submit-button").classList.remove("hidden");
        renderRoster();
        renderReviewDialog();
        byId("submit-dialog").showModal();
    };
    const renderReviewDialog = () => {
        const assignment = currentAssignment();
        const subject = currentSubject();
        const selectedAssessment = currentAssessment();
        const result = assignment && selectedAssessment ? resultFor(assignment.offering_id, selectedAssessment.id) : null;
        const assessment = displayAssessment(selectedAssessment, result);
        if (!assignment || !subject || !assessment) return;
        byId("submit-context").textContent =
            `${assignment.class_name} · ${assignment.section_name} · ${subject.name} · ${assessment.name}`;
        const records = selectedRows();
        const accountedCount = records.filter(({ record }) =>
            record.exam_attendance === "new_student" && !assessment.teacher_comments ||
            complete(record, subject, assessment)
        ).length;
        byId("submit-count").textContent =
            `${accountedCount} of ${records.length} student records are complete. New students are excluded from results.`;
        const preview = byId("review-preview-rows");
        preview.replaceChildren();
        const maximum = Number(assessment.fa_max || 0) + Number(assessment.sa_max || 0);
        const attendanceLabels = {
            present: "Present",
            absent: "Absent",
            late: "Late",
            excused: "Excused",
            new_student: "New student"
        };
        records.forEach(({ student, record }, index) => {
            const rowMaximum = record.eligible_maximum ?? maximum;
            const row = document.createElement("tr");
            row.className = "border-t border-gray-100";
            const enteredTotal = Number(record.formative_marks || 0) + Number(record.summative_marks || 0);
            const total = record.effective_percentage != null && rowMaximum > 0
                ? rowMaximum * record.effective_percentage / 100 : enteredTotal;
            const hasScore = (record.exam_attendance === "present" || Boolean(record.award_note)) &&
                complete(record, subject, assessment);
            const grade = subject.grading_mode === "grade" || result && ["submitted", "approved"].includes(result.status)
                ? record.grade
                : hasScore && maximum > 0
                    ? numericGrade(total / maximum * 100)?.grade_label || ""
                    : "";
            const values = [
                String(index + 1),
                student.full_name,
                student.admission_number || String(student.id),
                attendanceLabels[record.exam_attendance] || record.exam_attendance,
                subject.grading_mode === "grade" ? "—" : record.formative_marks ?? "—",
                subject.grading_mode === "grade" ? "—" : record.summative_marks ?? "—",
                subject.grading_mode === "grade" ? "—" : record.exam_attendance === "new_student"
                    ? "Excluded"
                    : hasScore ? `${Number(total.toFixed(2))} / ${Number(rowMaximum.toFixed(2))}`
                        : complete(record, subject, assessment) ? "Awaiting Admin" : "Incomplete",
                subject.grading_mode === "grade" || record.exam_attendance === "new_student" ||
                    !hasScore || maximum <= 0
                    ? "—" : `${(total / rowMaximum * 100).toFixed(2)}%`
            ];
            values.forEach((value, cellIndex) => {
                const cell = document.createElement("td");
                cell.className = `px-3 py-2 ${cellIndex < 3 ? "" : "text-center"}`;
                cell.textContent = String(value);
                if (cellIndex === 1) cell.classList.add("font-semibold");
                if (cellIndex === 2) cell.classList.add("text-xs", "text-gray-500");
                row.append(cell);
            });
            const gradeCell = document.createElement("td");
            gradeCell.className = "px-3 py-2 text-center";
            if (grade) {
                const badge = document.createElement("span");
                badge.className = String(grade).trim().toUpperCase() === "U"
                    ? "rounded-full"
                    : `rounded-full px-2 py-1 text-xs font-bold ${gradeBadgeClass(grade)}`;
                badge.textContent = grade;
                styleGradeBadge(badge, grade);
                gradeCell.append(badge);
            } else {
                gradeCell.textContent = "—";
            }
            row.append(gradeCell);
            const statusCell = document.createElement("td");
            statusCell.className = "px-3 py-2 text-center font-semibold";
            statusCell.textContent = record.exam_attendance === "new_student" ? "Excluded"
                : record.exam_attendance !== "present" && !record.award_note ? "Awaiting Admin"
                    : complete(record, subject, assessment) ? "Complete" : "Incomplete";
            row.append(statusCell);
            preview.append(row);
        });
    };
    const submit = async () => {
        const assignment = currentAssignment();
        const assessment = currentAssessment();
        if (!assignment || !assessment) return;
        window.clearTimeout(state.saveTimer);
        await saveDraft();
        const result = resultFor(assignment.offering_id, assessment.id);
        if (!result?.id) throw new Error("The draft has not been saved yet. Try again.");
        await api(`results/${result.id}/submit`, "POST", { expected_revision: Number(result.current_revision) });
        result.status = "submitted";
        showNotice("Result submitted successfully and is now read-only.", "success");
        state.workflow = "edit";
        await loadResults();
        renderRoster();
    };
    const hasUnsavedChanges = () => state.pending.size > 0 || Boolean(state.savePromise);
    const openReturnedResult = async result => {
        await saveDraft();
        const assignment = state.bootstrap.assignments.find(item => Number(item.offering_id) === Number(result.offering_id));
        if (!assignment) throw new Error("This result is no longer assigned to you. Reload your assignments.");
        refs.classSelect.value = String(assignment.class_id);
        populateSections();
        refs.sectionSelect.value = String(assignment.section_id);
        populateSubjects();
        refs.subjectSelect.value = String(assignment.subject_id);
        renderAssessmentOptions();
        const assessments = state.structures.get(String(assignment.class_id)) || [];
        const assessment = assessments.find(item => Number(item.id) === Number(result.assessment_id))
            || assessments.find(item => item.stable_key === result.assessment_stable_key);
        if (!assessment) throw new Error("This assessment changed. Review its preserved structure conflict in Previous Results.");
        refs.assessmentSelect.value = String(assessment.id);
        resetWorkflow();
        await loadStudents();
        setActiveTab("entry");
        showNotice(result.review_note || "Correct the returned marks, review them, and submit again.");
    };
    let refreshingResults = false;
    let refreshQueued = false;
    const rosterHasFocus = () => Boolean(document.activeElement && refs.rows.contains(document.activeElement));
    const selectedScope = () => [refs.classSelect.value, refs.sectionSelect.value, refs.subjectSelect.value, refs.assessmentSelect.value].join(":");
    const rosterSnapshot = () => {
        const assignment = currentAssignment();
        const assessment = currentAssessment();
        const result = assignment && assessment ? resultFor(assignment.offering_id, assessment.id) : null;
        // Revision/id updates alone do not change anything visible in the entry table.
        const { id, current_revision, ...visibleResult } = result || {};
        return JSON.stringify([selectedScope(), state.students, assessment, visibleResult]);
    };
    const refreshTeacherState = async () => {
        if (!state.bootstrap || state.leaving) return;
        if (refreshingResults) { refreshQueued = true; return; }
        if (hasUnsavedChanges() || rosterHasFocus()) {
            refreshQueued = true;
            return;
        }
        refreshingResults = true;
        refreshQueued = false;
        const scope = selectedScope();
        const rosterRequest = state.rosterRequest;
        const assignment = currentAssignment();
        const assessment = currentAssessment();
        try {
            // Fetch in the background without clearing the visible roster. Commit
            // both snapshots together only if the teacher has not started editing.
            const [results, students] = await Promise.all([
                api("results"),
                assignment ? api(`students&class_id=${encodeURIComponent(assignment.class_id)}&section_id=${encodeURIComponent(assignment.section_id)}&status=active` + (assessment ? `&offering_id=${assignment.offering_id}&assessment_id=${assessment.id}` : "")) : Promise.resolve({ students: [] })
            ]);
            if (state.leaving || scope !== selectedScope() || rosterRequest !== state.rosterRequest) return;
            if (hasUnsavedChanges() || rosterHasFocus()) { refreshQueued = true; return; }
            const before = rosterSnapshot();
            const previousResults = JSON.stringify(state.results);
            applyResults(results, false);
            state.students = students.students || [];
            if (before !== rosterSnapshot()) renderAssessmentOptions();
            if (previousResults !== JSON.stringify(state.results)) renderPrevious();
        } catch (error) { showError(error.message); }
        finally {
            refreshingResults = false;
            if (refreshQueued && !state.leaving && !hasUnsavedChanges() && !rosterHasFocus()) void refreshTeacherState();
        }
    };
    window.addEventListener("bmjs:teacher-state-changed", refreshTeacherState);
    document.addEventListener("focusout", () => {
        if (!refreshQueued) return;
        // Tab/click may move directly into another marks field. Wait until the
        // browser has established the next focus before applying a live update.
        window.setTimeout(() => {
            if (refreshQueued && !rosterHasFocus() && !hasUnsavedChanges()) void refreshTeacherState();
        }, 0);
    });
    const cancelLeaving = () => {
        state.leaving = false;
        byId("entry-view").inert = false;
    };
    const prepareToLeave = async () => {
        state.leaving = true;
        byId("entry-view").inert = true;
        try {
            await saveDraft();
        } catch (error) {
            cancelLeaving();
            throw error;
        }
    };
    window.BmjsDrafts = { flush: saveDraft, prepareToLeave, cancelLeaving };
    window.addEventListener("beforeunload", event => {
        if (!state.allowUnload && hasUnsavedChanges()) {
            event.preventDefault();
            event.returnValue = "";
        }
    });
    document.addEventListener("visibilitychange", () => {
        if (document.visibilityState === "hidden" && state.pending.size) saveDraft().catch(() => {});
    });
    document.addEventListener("click", event => {
        const link = event.target.closest?.("a[href]");
        if (!link || !hasUnsavedChanges() || state.leaving || event.defaultPrevented || event.button !== 0
            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.hasAttribute("download")
            || (link.target && link.target !== "_self")) return;
        const destination = new URL(link.href, window.location.href);
        if (!["http:", "https:"].includes(destination.protocol)
            || (destination.origin === window.location.origin && destination.pathname === window.location.pathname && destination.search === window.location.search)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        prepareToLeave().then(() => window.location.assign(destination.href)).catch(() => {});
    }, true);
    byId("retry-drafts").addEventListener("click", () => saveDraft().catch(() => {}));
    byId("download-unsaved-drafts").addEventListener("click", () => {
        const drafts = [...state.pending.values()].map(pending => ({
            offering_id: pending.offeringId, assessment_id: pending.assessmentId,
            expected_revision: Number(pending.result.current_revision || 0), records: pending.records
        }));
        const blob = new Blob([JSON.stringify({ saved_at: new Date().toISOString(), drafts }, null, 2)], { type: "application/json" });
        const url = URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.href = url;
        link.download = "bmjs-unsaved-marks.json";
        document.body.append(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    byId("reload-saved-marks").addEventListener("click", () => {
        if (hasUnsavedChanges() && !window.confirm("Reload saved marks? Unsaved edits on this page will be discarded. Download them first if you want to keep a copy.")) return;
        state.allowUnload = true;
        window.location.reload();
    });
    const initialize = async () => {
        try {
            state.bootstrap = await api("bootstrap");
            if (state.bootstrap.user?.role !== "teacher") throw new Error("This marks page is available to teacher accounts only.");
            const classNames = new Map(state.bootstrap.classes.map(item => [String(item.id), item.name]));
            const sectionNames = new Map(state.bootstrap.sections.map(item => [String(item.id), item.name]));
            state.bootstrap.assignments = state.bootstrap.assignments.map(item => ({
                ...item,
                class_name: classNames.get(String(item.class_id)) || `Class ${item.class_id}`,
                section_name: sectionNames.get(String(item.section_id)) || `Section ${item.section_id}`
            }));
            if (!state.bootstrap.assignments.length) {
                byId("empty-title").textContent = "No assignments available";
                byId("empty-message").textContent = "An administrator must assign classes, sections, and subjects to your account.";
                byId("empty-state").classList.remove("hidden");
            }
            populateClasses();
            const classIds = [...new Set(state.bootstrap.assignments.map(item => String(item.class_id)))];
            await Promise.all(classIds.map(loadStructure));
            renderAssessmentOptions();
            await loadStudents();
            await loadResults();
            prioritizeSubjects(true);
            renderAssessmentOptions();
            const requestedResultId = new URLSearchParams(window.location.search).get("result_id");
            if (requestedResultId) {
                const target = state.results.find(item => String(item.id) === requestedResultId);
                if (target?.status === "returned") await openReturnedResult(target);
                else showNotice("The selected result has changed. Check Previous Results for its latest status.");
            }
            refs.classSelect.addEventListener("change", async () => {
                const request = state.classRequest = (state.classRequest || 0) + 1;
                const classId = refs.classSelect.value;
                ++state.rosterRequest; state.students = []; renderRoster();
                refs.sectionSelect.disabled = refs.subjectSelect.disabled = refs.assessmentSelect.disabled = true;
                resetWorkflow();
                try {
                    await loadStructure(classId);
                    if (request !== state.classRequest) return;
                    populateSections();
                } catch (error) {
                    if (request === state.classRequest) showError(error.message);
                } finally {
                    if (request === state.classRequest) refs.sectionSelect.disabled = refs.subjectSelect.disabled = false;
                }
            });
            refs.sectionSelect.addEventListener("change", () => {
                resetWorkflow();
                populateSubjects();
            });
            refs.subjectSelect.addEventListener("change", () => {
                resetWorkflow();
                renderAssessmentOptions();
                loadStudents().catch(error => showError(error.message));
            });
            refs.assessmentSelect.addEventListener("change", () => {
                resetWorkflow();
                prioritizeSubjects(true);
                renderAssessmentOptions();
                renderRoster();
                loadStudents().catch(error => showError(error.message));
            });
            refs.search.addEventListener("input", renderRoster);
            refs.status.addEventListener("change", renderRoster);
            byId("review-button").addEventListener("click", review);
            byId("back-to-edit").addEventListener("click", () => {
                state.workflow = "edit";
                byId("review-summary").classList.add("hidden");
                byId("review-summary").classList.remove("grid");
                byId("back-to-edit").classList.add("hidden");
                byId("submit-button").classList.add("hidden");
                byId("review-button").classList.remove("hidden");
                renderRoster();
            });
            byId("submit-button").addEventListener("click", () => {
                renderReviewDialog();
                byId("submit-dialog").showModal();
            });
            byId("cancel-submit").addEventListener("click", () => {
                byId("submit-dialog").close();
                resetWorkflow();
                renderRoster();
            });
            byId("confirm-submit").addEventListener("click", async () => {
                const button = byId("confirm-submit");
                button.disabled = true;
                try {
                    await submit();
                    byId("submit-dialog").close();
                    setActiveTab("previous");
                } catch (error) {
                    showError(error.message);
                } finally {
                    button.disabled = false;
                }
            });
            byId("entry-tab").addEventListener("click", () => {
                setActiveTab("entry");
            });
            byId("previous-tab").addEventListener("click", () => {
                setActiveTab("previous");
            });
            [byId("entry-tab"), byId("previous-tab")].forEach((tab, index, tabs) => {
                tab.addEventListener("keydown", event => {
                    if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return;
                    event.preventDefault();
                    const nextIndex = (index + (event.key === "ArrowRight" ? 1 : tabs.length - 1)) % tabs.length;
                    tabs[nextIndex].focus();
                    tabs[nextIndex].click();
                });
            });
        } catch (error) {
            showError(error.message);
        }
    };
    initialize();
})();
