(() => {
    const byId = id => document.getElementById(id);
    const request = async path => {
        const response = await fetch(`api.php?path=${path}`, {
            credentials: "same-origin",
            headers: { Accept: "application/json" }
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || `Dashboard data could not be loaded (${response.status}).`);
        return data;
    };
    const escapeHtml = value => String(value ?? "").replace(/[&<>"']/g, char => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
    })[char]);
    const dateLabel = value => {
        if (!value) return "Not recorded";
        const date = new Date(String(value).replace(" ", "T"));
        return Number.isNaN(date.getTime()) ? "Not recorded" : date.toLocaleDateString(undefined, {
            year: "numeric", month: "short", day: "numeric"
        });
    };
    const setEmpty = (id, visible) => byId(id).classList.toggle("hidden", !visible);

    const load = async () => {
        const [assignmentData, studentData, resultData] = await Promise.all([
            request("teachers/assignments"),
            request("students&status=active"),
            request("results")
        ]);
        if (!Array.isArray(assignmentData.assignments) || !Array.isArray(studentData.students) ||
            !Array.isArray(resultData.results)) {
            throw new Error("The dashboard APIs returned an invalid response.");
        }
        const assignments = assignmentData.assignments;
        const yearId = Number(assignmentData.academic_year?.id);
        if (!Number.isInteger(yearId) || yearId < 1) {
            throw new Error("There is no active academic year configured for your dashboard.");
        }
        const classIds = [...new Set(assignments.map(item => Number(item.class_id)).filter(Number.isInteger))];
        const examData = await Promise.all(classIds.map(classId =>
            request(`exams&academic_year_id=${encodeURIComponent(yearId)}&class_id=${encodeURIComponent(classId)}`)
        ));
        for (const data of examData) {
            if (!Array.isArray(data.assessment_structure)) {
                throw new Error("The assessment API returned an invalid response.");
            }
        }
        render({
            assignments,
            students: studentData.students,
            results: resultData.results,
            structures: examData.flatMap(data => data.assessment_structure),
            academicYear: assignmentData.academic_year
        });
    };

    const render = ({ assignments, students, results, structures, academicYear }) => {
        byId("academic-year").textContent = academicYear.name || "Active academic year";
        const teacherName = assignments.find(item => item.teacher_name)?.teacher_name;
        byId("welcome-message").textContent = teacherName
            ? `Welcome, ${teacherName}. Here is the latest data for your assigned classes.`
            : "Here is the latest data for your assigned classes.";

        const offeringById = new Map(assignments.map(item => [String(item.offering_id), item]));
        const resultSets = new Map();
        for (const row of results) {
            const key = String(row.id);
            if (!resultSets.has(key)) resultSets.set(key, { ...row, rows: [] });
            if (row.student_id !== null && row.student_id !== undefined) resultSets.get(key).rows.push(row);
        }
        const resultList = [...resultSets.values()].filter(item => offeringById.has(String(item.offering_id)) && Number(item.is_current_logical_result) === 1);
        const latestVersionByClass = new Map();
        for (const assessment of structures) {
            const classId = String(assessment.class_id);
            latestVersionByClass.set(classId, Math.max(
                latestVersionByClass.get(classId) || 0,
                Number(assessment.version_number) || 0
            ));
        }
        const assessmentMap = new Map();
        for (const assessment of structures) {
            const key = String(assessment.assessment_id);
            if (!assessmentMap.has(key)) {
                assessmentMap.set(key, {
                    id: key, stableKey: assessment.stable_key, classId: String(assessment.class_id), name: assessment.name,
                    isActive: Number(assessment.is_active) === 1, deadline: assessment.entry_deadline,
                    numericDisabled: Boolean(assessment.numeric_disabled),
                    isCurrent: Number(assessment.version_number) === latestVersionByClass.get(String(assessment.class_id)),
                    components: {}
                });
            }
            const entry = assessmentMap.get(key);
            if (assessment.component && Number(assessment.is_included) === 1) {
                entry.components[assessment.component] = Number(assessment.maximum_marks) || 0;
            }
        }
        for (const assessment of assessmentMap.values()) {
            assessment.maximum = Object.values(assessment.components).reduce((total, maximum) => total + maximum, 0);
        }
        const resultByOfferingAssessment = new Map();
        const resultByOfferingStableAssessment = new Map();
        for (const result of resultList) {
            resultByOfferingAssessment.set(`${result.offering_id}:${result.assessment_id}`, result);
            if (result.assessment_stable_key) {
                resultByOfferingStableAssessment.set(`${result.offering_id}:${result.assessment_stable_key}`, result);
            }
        }
        const resultForAssessment = (assignment, assessment) =>
            resultByOfferingAssessment.get(`${assignment.offering_id}:${assessment.id}`) ||
            resultByOfferingStableAssessment.get(`${assignment.offering_id}:${assessment.stableKey}`) ||
            null;
        const activeAssignments = assignments.filter(item => Number(item.offering_is_active ?? 1) === 1);
        const activeStudents = students.filter(student => String(student.status).toLowerCase() === "active");
        const studentCount = new Set(activeStudents.map(student => String(student.id))).size;
        byId("student-count").textContent = String(studentCount);
        byId("assignment-count").textContent = String(activeAssignments.length);

        let pendingCount = 0;
        for (const assignment of activeAssignments) {
            for (const assessment of assessmentMap.values()) {
                if (assessment.classId !== String(assignment.class_id) || !assessment.isActive || !assessment.isCurrent) continue;
                if (assessment.numericDisabled && assignment.grading_mode !== "grade") continue;
                if (resultForAssessment(assignment, assessment)?.status !== "approved") pendingCount++;
            }
        }
        byId("pending-count").textContent = String(pendingCount);

        const scoredRows = [];
        for (const result of resultList) {
            if (result.status !== "approved" || result.grading_mode !== "marks") continue;
            const assessment = assessmentMap.get(String(result.assessment_id)) ||
                [...assessmentMap.values()].find(item => item.stableKey === result.assessment_stable_key);
            if (!assessment || assessment.maximum <= 0) continue;
            for (const row of result.rows) {
                if (["new_student","exempt"].includes(row.exam_attendance)) continue;
                const formative = Number(row.formative_marks);
                const summative = Number(row.summative_marks);
                const hasMarks = (row.formative_marks !== null && row.formative_marks !== "") ||
                    (row.summative_marks !== null && row.summative_marks !== "");
                if (!hasMarks) continue;
                const score = (assessment.components.fa ? (Number.isFinite(formative) ? formative : 0) : 0) +
                    (assessment.components.sa ? (Number.isFinite(summative) ? summative : 0) : 0);
                const denominator = Number(row.eligible_maximum ?? assessment.maximum);
                const percentage = row.effective_percentage !== null && row.effective_percentage !== undefined
                    ? Math.max(0, Math.min(100, Number(row.effective_percentage)))
                    : (denominator > 0 ? Math.max(0, Math.min(100, score / denominator * 100)) : 0);
                scoredRows.push({ subject: row.subject_name, percentage });
            }
        }
        const overallAverage = scoredRows.length
            ? scoredRows.reduce((total, row) => total + row.percentage, 0) / scoredRows.length
            : null;
        byId("class-average").textContent = overallAverage === null ? "—" : `${overallAverage.toFixed(2)}%`;
        renderPerformance(scoredRows);
        renderRecent(resultList, offeringById, assessmentMap);
        renderDeadlines(activeAssignments, assessmentMap, resultForAssessment);
        renderAssignments(activeAssignments);
        byId("dashboard-content").classList.remove("hidden");
    };

    const renderPerformance = rows => {
        const container = byId("performance-chart");
        const groups = new Map();
        for (const row of rows) {
            if (!row.subject) continue;
            const group = groups.get(row.subject) || { total: 0, count: 0 };
            group.total += row.percentage;
            group.count++;
            groups.set(row.subject, group);
        }
        const data = [...groups.entries()]
            .map(([subject, group]) => ({ subject, average: group.total / group.count }))
            .sort((a, b) => a.subject.localeCompare(b.subject));
        container.innerHTML = data.length ? data.map(item => `
            <div>
                <div class="mb-1.5 flex items-center justify-between gap-3 text-sm">
                    <span class="font-semibold">${escapeHtml(item.subject)}</span>
                    <span class="font-bold tabular-nums">${item.average.toFixed(2)}%</span>
                </div>
                <div class="h-2.5 overflow-hidden rounded-full bg-gray-100" role="img" aria-label="${escapeHtml(item.subject)} average ${item.average.toFixed(2)} percent">
                    <div class="dashboard-bar h-full" style="width:${item.average.toFixed(2)}%"></div>
                </div>
            </div>`).join("") : '<p class="text-sm text-bmjs-muted">Approved numeric results will appear here when available.</p>';
    };

    const renderRecent = (results, offerings, assessments) => {
        const body = byId("recent-results");
        const recent = [...results].sort((a, b) => {
            const aDate = new Date(a.updated_at || a.approved_at || a.submitted_at || 0).getTime();
            const bDate = new Date(b.updated_at || b.approved_at || b.submitted_at || 0).getTime();
            return bDate - aDate;
        }).slice(0, 6);
        setEmpty("recent-empty", recent.length === 0);
        body.innerHTML = recent.map(result => {
            const assignment = offerings.get(String(result.offering_id));
            const assessment = assessments.get(String(result.assessment_id)) ||
                [...assessments.values()].find(item => item.stableKey === result.assessment_stable_key);
            const status = String(result.status || "unknown");
            const statusClass = {
                approved: "bg-green-100 text-green-800",
                submitted: "bg-blue-100 text-blue-800",
                returned: "bg-amber-100 text-amber-800",
                draft: "bg-gray-100 text-gray-700"
            }[status] || "bg-gray-100 text-gray-700";
            return `<tr>
                <td class="px-5 py-3"><span class="font-semibold">${escapeHtml(assignment?.subject_name || "Subject")}</span><span class="block text-xs text-bmjs-muted">${escapeHtml(assignment?.class_name || "")} ${escapeHtml(assignment?.section_name || "")}</span></td>
                <td class="px-5 py-3">${escapeHtml(assessment?.name || "Assessment")}</td>
                <td class="px-5 py-3">${escapeHtml(dateLabel(result.updated_at || result.approved_at || result.submitted_at))}</td>
                <td class="px-5 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-bold ${statusClass}">${escapeHtml(status.charAt(0).toUpperCase() + status.slice(1))}</span></td>
            </tr>`;
        }).join("");
    };

    const renderDeadlines = (assignments, assessments, resultForAssessment) => {
        const container = byId("upcoming-deadlines");
        const now = Date.now();
        const items = [];
        for (const assignment of assignments) {
            for (const assessment of assessments.values()) {
                if (assessment.classId !== String(assignment.class_id) || !assessment.isActive ||
                    !assessment.isCurrent || !assessment.deadline) continue;
                if (assessment.numericDisabled && assignment.grading_mode !== "grade") continue;
                const deadlineTime = new Date(String(assessment.deadline).replace(" ", "T")).getTime();
                if (!Number.isFinite(deadlineTime) || deadlineTime < now) continue;
                const result = resultForAssessment(assignment, assessment);
                if (result?.status === "approved") continue;
                items.push({ assignment, assessment, deadlineTime });
            }
        }
        items.sort((a, b) => a.deadlineTime - b.deadlineTime);
        setEmpty("deadlines-empty", items.length === 0);
        container.innerHTML = items.slice(0, 5).map(item => `
            <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                <p class="font-semibold">${escapeHtml(item.assessment.name)}</p>
                <p class="mt-1 text-xs text-bmjs-muted">${escapeHtml(item.assignment.subject_name)} · ${escapeHtml(item.assignment.class_name)} ${escapeHtml(item.assignment.section_name)}</p>
                <p class="mt-2 text-xs font-bold text-bmjs-maroon">Due ${escapeHtml(dateLabel(item.assessment.deadline))}</p>
            </div>`).join("");
    };

    const renderAssignments = assignments => {
        const container = byId("teaching-assignments");
        setEmpty("assignments-empty", assignments.length === 0);
        container.innerHTML = assignments.slice(0, 8).map(item => `
            <div class="flex items-center justify-between gap-3 rounded-xl border border-gray-100 p-3">
                <div><p class="font-semibold">${escapeHtml(item.subject_name)}</p><p class="mt-1 text-xs text-bmjs-muted">${escapeHtml(item.class_name)} · ${escapeHtml(item.section_name)}</p></div>
                <i class="fa-solid fa-book-open text-bmjs-maroon" aria-hidden="true"></i>
            </div>`).join("");
    };

    load().catch(error => {
        byId("dashboard-error").textContent = error.message || "Dashboard data could not be loaded.";
        byId("dashboard-error").classList.remove("hidden");
        byId("welcome-message").textContent = "Your dashboard data could not be loaded.";
    });
})();
