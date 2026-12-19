(() => {
    const $ = id => document.getElementById(id);
    const state = { catalog: null, assignments: [], assessments: new Map(), results: new Map(), tracker: [], audit: [], selected: null };
    const statuses = {
        draft: ["draft", "Draft"],
        awaiting_team_review: ["awaiting_team_review", "Submitted · Awaiting team lead"],
        submitted_for_review: ["submitted_for_review", "Submitted · Awaiting Admin"],
        returned: ["returned", "Returned to teacher"],
        approved: ["approved", "Approved"],
        overdue: ["overdue", "Overdue"],
        not_submitted: ["not_submitted", "Not submitted"]
    };
    const statusStyle = {
        awaiting_team_review: "bg-violet-50 text-violet-800",
        submitted_for_review: "bg-amber-50 text-amber-800",
        approved: "bg-emerald-50 text-emerald-800",
        returned: "bg-orange-50 text-orange-800",
        not_submitted: "bg-gray-100 text-gray-700",
        overdue: "bg-red-50 text-red-800"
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
            method, credentials: "same-origin", headers,
            ...(body === null ? {} : { body: JSON.stringify(body) })
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || `Request failed (${response.status}).`);
        return data;
    };
    const showError = message => {
        $("page-error").textContent = message;
        $("page-error").classList.remove("hidden");
    };
    const classById = id => state.catalog.classes.find(item => String(item.id) === String(id));
    const sectionById = id => state.catalog.classes.flatMap(item => item.sections || [])
        .find(item => String(item.id) === String(id));
    const subjectById = id => state.catalog.subjects.find(item => String(item.id) === String(id));
    const numericGrade = percentage => state.catalog.grading_scale.find(band =>
        percentage >= Number(band.minimum_percentage)
    )?.grade_label;
    const resultKey = item => String(item.offering_id) + "|" + item.assessment_stable_key;
    const resultFor = item => state.results.get(resultKey(item)) || null;
    const awaitingLead = result => result.status === "submitted" &&
        !result.team_approved_at && !result.team_review_bypassed_at && !Number(result.teacher_is_subject_lead);
    const resultStatus = item => {
        const result = resultFor(item);
        if (result) {
            if (result.status === "submitted") {
                return awaitingLead(result) ? "awaiting_team_review" : "submitted_for_review";
            }
            return result.status;
        }
        if (item.deadline && new Date(item.deadline).getTime() < Date.now()) return "overdue";
        return "not_submitted";
    };
    const assessmentFor = (item, result) => {
        return result ? {
            formative_maximum: result.fa_maximum,
            summative_maximum: result.sa_maximum,
            mode: result.assessment_mode
        } : state.assessments.get(`${item.class_id}|${item.assessment_id}`);
    };
    const makeBadge = status => {
        const badge = document.createElement("span");
        badge.className = `inline-flex rounded-full px-2.5 py-1 text-xs font-bold ${statusStyle[status] || statusStyle.not_submitted}`;
        badge.textContent = statuses[status]?.[1] || status;
        return badge;
    };
    const fields = [["assessment_name", "Assessments"], ["teacher_name", "Teachers"], ["subject_name", "Subjects"], ["class_name", "Classes"], ["section_name", "Sections"]];
    const filterRow = item => ({ ...item, teacher_name: state.assignments.find(row => String(row.offering_id) === String(item.offering_id))?.teacher_name || resultFor(item)?.teacher_name || "" });
    const reviewRow = item => ({ ...item, teacher_name: resultFor(item)?.teacher_name || filterRow(item).teacher_name });
    const reviewFilters = window.BmjsFilters?.("review-filters", fields, () => renderReviewQueue());
    const submissionFilters = window.BmjsFilters?.("submission-filters", fields, () => renderTracker(), {
        search: false, onReset: () => { $("status-filter").value = "all"; $("tracker-search").value = ""; }
    });
    const activityFilters = window.BmjsFilters?.("activity-filters", [["actor_name", "Administrators"], ["action", "Actions"]], () => renderAudit(state.audit));
    const trackerRows = () => {
        const query = $("tracker-search").value.trim().toLocaleLowerCase();
        const filter = $("status-filter").value;
        const order = { overdue: 0, awaiting_team_review: 1, submitted_for_review: 2, returned: 3, draft: 4, not_submitted: 5, approved: 6 };
        return state.tracker.filter(item => {
            const status = resultStatus(item);
            const teacher = state.assignments.find(assignment =>
                String(assignment.offering_id) === String(item.offering_id)
            )?.teacher_name || "";
            const text = `${item.class_name} ${item.section_name} ${item.subject_name} ${teacher} ${item.assessment_name}`.toLocaleLowerCase();
            return (!query || text.includes(query)) && (filter === "all" || status === filter) && (!submissionFilters || submissionFilters.matches(filterRow(item)));
        }).sort((left, right) => order[resultStatus(left)] - order[resultStatus(right)] ||
            String(left.deadline || "").localeCompare(String(right.deadline || "")));
    };
    let reviewRequest = 0;
    const openReview = async item => {
        const summary = resultFor(item);
        if (!summary) return;
        const token = ++reviewRequest;
        let result;
        try {
            const resultsData = await request("results&review_id=" + encodeURIComponent(summary.id));
            if (token !== reviewRequest || summary !== resultFor(item)) return;
            const grouped = new Map();
            resultsData.results.forEach(row => {
                const id = String(row.id);
                if (!grouped.has(id)) grouped.set(id, {
                    id: Number(row.id), current_revision: Number(row.current_revision), review_event: Number(row.review_event || 0), status: row.status, updated_at: row.updated_at, submitted_at: row.submitted_at,
                    team_approved_at: row.team_approved_at, team_review_bypassed_at: row.team_review_bypassed_at,
                    teacher_is_subject_lead: Number(row.teacher_is_subject_lead || 0),
                    approved_at: row.approved_at, approved_by: row.approved_by, teacher_id: row.teacher_id,
                    teacher_name: row.teacher_name, offering_id: row.offering_id,
                    class_id: String(row.class_id), section_id: String(row.section_id),
                    subject_id: String(row.subject_id), assessment_id: String(row.assessment_id),
                    assessment_stable_key: row.assessment_stable_key,
                    assessment_mode: row.assessment_mode,
                    fa_maximum: Number(row.fa_maximum || 0), sa_maximum: Number(row.sa_maximum || 0),
                    review_note: row.review_note, records: []
                });
                if (row.student_id !== null) grouped.get(id).records.push({
                    student_id: Number(row.student_id), admission_number: row.admission_number,
                    full_name: row.full_name, formative_marks: row.formative_marks === null ? null : Number(row.formative_marks),
                    summative_marks: row.summative_marks === null ? null : Number(row.summative_marks),
                    grade: row.grade, exam_attendance: row.exam_attendance, award_note: row.award_note
                    , exception_label: row.exception_label, eligible_maximum: row.eligible_maximum
                });
            });
            result = grouped.get(String(summary.id));
            if (!result || result.status !== summary.status || awaitingLead(result) !== awaitingLead(summary) || resultKey(result) !== resultKey(item)) {
                await load();
                showError("This result changed. The tracker has refreshed. Open the current result to review it.");
                return;
            }
        } catch (error) {
            showError(error.message || "Could not load this result.");
            return;
        }
        const readOnly = ["returned", "draft"].includes(result.status) || awaitingLead(result);
        state.selected = { item, result };
        const assessment = assessmentFor(item, result);
        const subject = subjectById(item.subject_id);
        const calculated = assessment?.mode === "calculated" && subject?.grading_mode !== "grade";
        $("dialog-title").textContent = `${item.class_name} · ${item.section_name} · ${item.subject_name}`;
        $("dialog-meta").textContent = `${item.assessment_name} · ${result.teacher_name} · ${result.status}`;
        const newStudentCount = result.records.filter(record => record.exam_attendance === "new_student").length;
        const reviewMessage = awaitingLead(result) ? "Awaiting subject lead approval."
            : result.status === "draft" ? "The teacher has not submitted this draft."
            : newStudentCount
            ? `${newStudentCount} new-student case${newStudentCount === 1 ? "" : "s"} remain pending until approval. New students are excluded by default; you may optionally enter marks here.`
            : "Review the complete submitted class result below.";
        $("dialog-notice").textContent = result.review_note
            ? `${result.review_note} ${reviewMessage}`
            : reviewMessage;
        $("review-note").value = "";
        $("review-error").classList.add("hidden");
        $("dialog-rows").replaceChildren();
        result.records.forEach(record => {
            const row = document.createElement("tr");
            const isNewStudent = record.exam_attendance === "new_student";
            if (isNewStudent && result.status !== "approved") row.className = "bg-amber-50/70";
            const cell = (text, cls = "px-4 py-3") => {
                const td = document.createElement("td");
                td.className = cls;
                td.textContent = String(text ?? "");
                row.append(td);
                return td;
            };
            cell(record.full_name || record.admission_number || `Student ${record.student_id}`, "px-4 py-3 font-semibold");
            const attendanceCell = cell("", "px-4 py-3 text-center");
            if (isNewStudent) {
                const badge = document.createElement("span");
                badge.className = result.status === "approved"
                    ? "inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-bold text-gray-700"
                    : "inline-flex rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-900";
                badge.textContent = result.status === "approved"
                    ? "New student · excluded"
                    : "New student · pending approval";
                attendanceCell.append(badge);
            } else {
                attendanceCell.textContent = ({
                    present: "Present",
                    absent: "Absent",
                    late: "Late",
                    excused: "Excused",
                    other: "Other"
                })[record.exam_attendance] || record.exception_label || record.exam_attendance || "—";
            }
            if (subject?.grading_mode === "grade") {
                cell("—", "px-4 py-3 text-center");
                cell("—", "px-4 py-3 text-center");
                cell("—", "px-4 py-3 text-center");
                const gradeCell = cell("");
                const grade = document.createElement("select");
                grade.dataset.gradeFor = String(record.student_id);
                grade.className = "rounded border border-gray-200 px-2 py-1";
                (subject.grade_options || []).forEach(value => grade.add(new Option(value, value)));
                grade.value = record.grade || "";
                grade.disabled = readOnly || record.exam_attendance === "exempt";
                gradeCell.append(grade);
            } else {
                const maxima = assessment || {};
                ["formative", "summative"].forEach(part => {
                    const inputCell = cell("");
                    const input = document.createElement("input");
                    input.type = "number";
                    input.min = "0";
                    input.max = String(maxima[`${part}_maximum`] || 0);
                    input.step = "any";
                    input.value = record[`${part}_marks`] ?? "";
                    input.dataset.part = part;
                    input.dataset.studentId = String(record.student_id);
                    input.className = "w-20 rounded border border-gray-200 px-2 py-1 text-center";
                    input.disabled = readOnly || calculated || Number(input.max) <= 0 || record.exam_attendance === "exempt";
                    inputCell.append(input);
                });
                cell(isNewStudent && record.formative_marks === null && record.summative_marks === null
                    ? "Excluded unless marks are entered"
                    : `${Number(record.formative_marks || 0) + Number(record.summative_marks || 0)}`,
                `px-4 py-3 text-center${isNewStudent ? " font-semibold text-amber-900" : ""}`);
                cell(record.grade || "—", "px-4 py-3 text-center");
            }
            $("dialog-rows").append(row);
        });
        $("review-note-label").classList.toggle("hidden", readOnly);
        $("save-marks").classList.toggle("hidden", readOnly || calculated);
        $("return-submission").classList.toggle("hidden", readOnly);
        $("approve-submission").classList.toggle("hidden", result.status !== "submitted" || readOnly);
        $("submission-dialog").showModal();
    };
    const renderReviewQueue = () => {
        const allPending = state.tracker.filter(item => resultStatus(item) === "submitted_for_review");
        const pending = allPending.filter(item => !reviewFilters || reviewFilters.matches(reviewRow(item)));
        reviewFilters?.count(pending.length, allPending.length);
        $("review-total").textContent = String(allPending.length);
        $("review-queue-badge").textContent = `${allPending.length} pending`;
        $("review-queue-empty").classList.toggle("hidden", pending.length > 0);
        $("review-queue").replaceChildren();
        pending.forEach(item => {
            const card = document.createElement("article");
            card.className = "flex flex-col gap-4 rounded-xl border border-amber-100 bg-amber-50/50 p-4 sm:flex-row sm:items-center sm:justify-between";
            const info = document.createElement("div");
            const title = document.createElement("h3");
            title.className = "font-semibold";
            title.textContent = `${item.class_name} · ${item.section_name} · ${item.subject_name}`;
            const details = document.createElement("p");
            details.className = "mt-1 text-sm text-bmjs-muted";
            const result = resultFor(item);
            const newStudentCount = Number(result.new_student_count || 0);
            const newStudentNotice = newStudentCount
                ? ` · ${newStudentCount} new-student review case${newStudentCount === 1 ? "" : "s"}`
                : "";
            details.textContent = `${result.teacher_name} · ${item.assessment_name} · submitted ${new Date(result.submitted_at).toLocaleString()}${newStudentNotice}`;
            info.append(title, details);
            const button = document.createElement("button");
            button.type = "button";
            button.className = "shrink-0 rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white";
            button.textContent = "Review submission";
            button.addEventListener("click", () => openReview(item));
            card.append(info, button);
            $("review-queue").append(card);
        });
    };
    const renderTracker = () => {
        const items = trackerRows();
        $("tracker-rows").replaceChildren();
        items.forEach(item => {
            const tr = document.createElement("tr");
            tr.className = "hover:bg-gray-50/70";
            const result = resultFor(item);
            const teacher = state.assignments.find(assignment =>
                String(assignment.offering_id) === String(item.offering_id)
            )?.teacher_name || "";
            [
                [`${item.class_name} · ${item.section_name}`, "font-semibold"],
                [item.subject_name, ""],
                [teacher, ""],
                [item.assessment_name, ""],
                [item.deadline ? new Date(item.deadline).toLocaleDateString() : "Not set", ""]
            ].forEach(([text, cls], index) => {
                const td = document.createElement("td");
                td.className = `px-5 py-4 ${cls}`;
                td.textContent = text;
                if (index === 4) {
                    const edit = document.createElement("button");
                    edit.type = "button";
                    edit.className = "mt-1 block text-xs font-semibold text-bmjs-maroon underline";
                    edit.textContent = "Edit deadline";
                    edit.addEventListener("click", () => {
                        $("deadline-form").dataset.assessmentId = String(item.assessment_id);
                        $("deadline-context").textContent = `${item.class_name} · ${item.assessment_name}`;
                        const date = item.deadline ? new Date(item.deadline) : null;
                        $("entry-deadline").value = date ? new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16) : "";
                        $("deadline-error").classList.add("hidden");
                        $("deadline-dialog").showModal();
                    });
                    td.append(edit);
                }
                tr.append(td);
            });
            const statusCell = document.createElement("td");
            statusCell.className = "px-5 py-4";
            statusCell.append(makeBadge(resultStatus(item)));
            tr.append(statusCell);
            const actionCell = document.createElement("td");
            actionCell.className = "px-5 py-3 text-right";
            const button = document.createElement("button");
            button.type = "button";
            button.className = "rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs font-semibold text-bmjs-maroon";
            button.textContent = result ? "Review / view" : "No result yet";
            button.disabled = !result;
            if (result) button.addEventListener("click", () => openReview(item));
            actionCell.append(button);
            tr.append(actionCell);
            $("tracker-rows").append(tr);
        });
        $("tracker-empty").classList.toggle("hidden", items.length > 0);
        submissionFilters?.count(items.length, state.tracker.length);
        $("tracker-count").textContent = `${items.length} of ${state.tracker.length} teacher result sets`;
        $("overdue-total").textContent = String(state.tracker.filter(item => resultStatus(item) === "overdue").length);
    };
    const renderSnapshots = students => {
        const activeStudents = students.filter(item => item.status === "active").length;
        $("student-total").textContent = String(students.length);
        $("student-snapshot-total").textContent = String(students.length);
        $("student-snapshot-enrolled").textContent = String(activeStudents);
        $("assignment-total").textContent = String(state.assignments.length);
        const counts = new Map();
        state.assignments.forEach(item => counts.set(item.teacher_name, (counts.get(item.teacher_name) || 0) + 1));
        $("teacher-assignment-list").replaceChildren();
        [...counts.entries()].sort(([a], [b]) => a.localeCompare(b)).forEach(([name, count]) => {
            const row = document.createElement("div");
            row.className = "flex items-center justify-between gap-3 py-3";
            const label = document.createElement("span");
            label.className = "text-sm font-semibold";
            label.textContent = name;
            const badge = document.createElement("span");
            badge.className = "rounded-full bg-gray-100 px-2.5 py-1 text-xs font-bold text-gray-700";
            badge.textContent = `${count} assignments`;
            row.append(label, badge);
            $("teacher-assignment-list").append(row);
        });
    };
    const renderAudit = events => {
        const total = events.length;
        events = events.filter(item => !activityFilters || activityFilters.matches(item));
        activityFilters?.count(events.length, total);
        $("audit-rows").replaceChildren();
        events.forEach(event => {
            const row = document.createElement("li");
            row.className = "flex flex-col gap-1 py-3 sm:flex-row sm:items-start sm:justify-between";
            const label = document.createElement("p");
            label.className = "text-sm font-semibold";
            label.textContent = `${event.actor_name || "System"} ${event.action.replaceAll("_", " ")} · ${event.entity_type} ${event.entity_id || ""}`;
            const time = document.createElement("time");
            time.className = "shrink-0 text-xs text-bmjs-muted";
            time.dateTime = event.created_at;
            time.textContent = new Date(event.created_at).toLocaleString();
            row.append(label, time);
            $("audit-rows").append(row);
        });
        $("audit-count").textContent = `${events.length} actions`;
        $("audit-empty").classList.toggle("hidden", events.length > 0);
    };
    const load = async () => {
        try {
            const [catalog, assignmentsData, studentsData, examsData, resultsData, auditData] = await Promise.all([
                request("school/catalog"), request("admin/assignments"), request("students"),
                request("exams"), request("results&view=tracker"), request("audit&limit=100")
            ]);
            if (![catalog.classes, catalog.subjects, assignmentsData.assignments, studentsData.students,
                examsData.assessment_structure, resultsData.results, auditData.events].every(Array.isArray)) {
                throw new Error("One or more dashboard APIs returned invalid data.");
            }
            state.catalog = catalog;
            $("year-badge").textContent = catalog.active_academic_year?.name || "No active academic year";
            const yearId = String(catalog.active_academic_year?.id || "");
            state.assignments = assignmentsData.assignments.filter(item =>
                Number(item.is_active) && Number(item.offering_is_active) && Number(item.teacher_is_active) && item.teacher_role === "teacher" && String(item.academic_year_id) === yearId
            );
            const latest = new Map();
            state.assessments.clear();
            examsData.assessment_structure.forEach(item => {
                const classId = String(item.class_id);
                latest.set(classId, Math.max(latest.get(classId) || 0, Number(item.version_number)));
            });
            examsData.assessment_structure.filter(item =>
                Number(item.version_number) === latest.get(String(item.class_id))
            ).forEach(item => {
                const classId = String(item.class_id);
                const assessmentId = String(item.assessment_id);
                const key = `${classId}|${assessmentId}`;
                if (!state.assessments.has(key)) state.assessments.set(key, {
                    id: assessmentId, class_id: classId, name: item.name, type: item.type,
                    stable_key: item.stable_key,
                    numeric_disabled: Boolean(item.numeric_disabled),
                    deadline: item.entry_deadline, formative_maximum: 0, summative_maximum: 0
                });
                const assessment = state.assessments.get(key);
                if (item.component === "fa" && Number(item.is_included)) assessment.formative_maximum = Number(item.maximum_marks);
                if (item.component === "sa" && Number(item.is_included)) assessment.summative_maximum = Number(item.maximum_marks);
            });
            state.results = new Map(resultsData.results.map(row => [resultKey(row), row]));
            const offers = new Map(state.assignments.map(item => [String(item.offering_id), item]));
            state.tracker = [];
            state.assignments.forEach(assignment => {
                const structure = [...state.assessments.values()].filter(item =>
                    item.class_id === String(assignment.class_id) && (!item.numeric_disabled || subjectById(assignment.subject_id)?.grading_mode === "grade")
                );
                structure.forEach(assessment => state.tracker.push({
                    offering_id: assignment.offering_id,
                    class_id: String(assignment.class_id),
                    class_name: assignment.class_name,
                    section_id: String(assignment.section_id),
                    section_name: assignment.section_name,
                    subject_id: String(assignment.subject_id),
                    subject_name: assignment.subject_name,
                    assessment_id: assessment.id,
                    assessment_stable_key: assessment.stable_key,
                    assessment_name: assessment.name,
                    deadline: assessment.deadline
                }));
            });
            state.tracker = state.tracker.filter(item => offers.has(String(item.offering_id)));
            state.audit = auditData.events;
            reviewFilters?.populate(state.tracker.filter(item => resultStatus(item) === "submitted_for_review").map(reviewRow));
            submissionFilters?.populate(state.tracker.map(filterRow));
            activityFilters?.populate(state.audit);
            renderSnapshots(studentsData.students);
            renderReviewQueue();
            renderTracker();
            renderAudit(auditData.events);
        } catch (error) {
            showError(error.message || "The administrator dashboard could not be loaded.");
        }
    };
    const saveReview = async action => {
        if (!state.selected) return;
        const { item, result } = state.selected;
        const body = { action, note: $("review-note").value.trim(), expected_revision: result.current_revision, expected_review_event: result.review_event };
        if (action === "edit") {
            const assessment = assessmentFor(item, result);
            const subject = subjectById(item.subject_id);
            body.records = result.records.map(record => {
                if (record.exam_attendance === "exempt") return { student_id:record.student_id,formative:null,summative:null,grade:null,attendance:"exempt" };
                if (record.exam_attendance === "new_student") {
                    const values = {};
                    document.querySelectorAll(`[data-student-id="${CSS.escape(String(record.student_id))}"][data-part]`).forEach(input => {
                        const value = input.value === "" ? null : Number(input.value);
                        const max = Number(assessment?.[`${input.dataset.part}_maximum`] || 0);
                        if (value !== null && (!Number.isFinite(value) || value < 0 || value > max)) {
                            throw new Error(`Enter a valid ${input.dataset.part} mark from 0 to ${max}.`);
                        }
                        values[input.dataset.part] = value;
                    });
                    const fa = assessment?.formative_maximum ? values.formative : null;
                    const sa = assessment?.summative_maximum ? values.summative : null;
                    const total = (fa || 0) + (sa || 0);
                    const maximum = Number(assessment?.formative_maximum || 0) + Number(assessment?.summative_maximum || 0);
                    const grade = subject?.grading_mode === "grade"
                        ? document.querySelector(`[data-grade-for="${CSS.escape(String(record.student_id))}"]`).value || null
                        : maximum > 0 && (fa !== null || sa !== null) ? numericGrade(total / maximum * 100) : null;
                    return {
                        student_id: record.student_id, formative: fa, summative: sa,
                        attendance: "new_student", grade, award_note: record.award_note
                    };
                }
                if (subject?.grading_mode === "grade") {
                    const grade = document.querySelector(`[data-grade-for="${CSS.escape(String(record.student_id))}"]`).value;
                    return {
                        student_id: record.student_id, formative: null, summative: null,
                        attendance: record.exam_attendance, grade, award_note: record.award_note
                    };
                }
                const values = {};
                document.querySelectorAll(`[data-student-id="${CSS.escape(String(record.student_id))}"][data-part]`).forEach(input => {
                    const max = Number(assessment?.[`${input.dataset.part}_maximum`] || 0);
                    if (max <= 0) { values[input.dataset.part] = null; return; }
                    const value = input.value === "" ? NaN : Number(input.value);
                    if (!Number.isFinite(value) || value < 0 || value > max) throw new Error(`Enter a valid ${input.dataset.part} mark from 0 to ${max}.`);
                    values[input.dataset.part] = value;
                });
                const fa = assessment?.formative_maximum ? values.formative : null;
                const sa = assessment?.summative_maximum ? values.summative : null;
                const total = (fa || 0) + (sa || 0);
                const maximum = Number(assessment?.formative_maximum || 0) + Number(assessment?.summative_maximum || 0);
                const pct = maximum ? total / maximum * 100 : 0;
                const grade = numericGrade(pct);
                if (!grade) throw new Error("The configured numeric grading scale does not cover this result.");
                return {
                    student_id: record.student_id, formative: fa, summative: sa,
                    attendance: record.exam_attendance, grade, award_note: record.award_note
                };
            });
        }
        if (action === "return" && !body.note) throw new Error("A reason is required when returning marks to a teacher.");
        await request(`results/admin/${result.id}`, "POST", body);
        $("submission-dialog").close();
        await load();
    };
    $("cancel-deadline").addEventListener("click", () => $("deadline-dialog").close());
    $("deadline-form").addEventListener("submit", async event => {
        event.preventDefault();
        $("save-deadline").disabled = true;
        try {
            const value = $("entry-deadline").value;
            await request(`exams/${$("deadline-form").dataset.assessmentId}/deadline`, "PATCH", {
                entry_deadline: value ? new Date(value).toISOString() : null
            });
            $("deadline-dialog").close();
            await load();
        } catch (error) {
            $("deadline-error").textContent = error.message;
            $("deadline-error").classList.remove("hidden");
        } finally { $("save-deadline").disabled = false; }
    });
    $("tracker-search").addEventListener("input", renderTracker);
    $("status-filter").addEventListener("change", renderTracker);
    ["close-submission", "dialog-done"].forEach(id => $(id).addEventListener("click", () => $("submission-dialog").close()));
    $("save-marks").addEventListener("click", () => saveReview("edit").catch(error => {
        $("review-error").textContent = error.message;
        $("review-error").classList.remove("hidden");
    }));
    $("return-submission").addEventListener("click", () => saveReview("return").catch(error => {
        $("review-error").textContent = error.message;
        $("review-error").classList.remove("hidden");
    }));
    $("approve-submission").addEventListener("click", () => saveReview("approve").catch(error => {
        $("review-error").textContent = error.message;
        $("review-error").classList.remove("hidden");
    }));
    load();
})();
