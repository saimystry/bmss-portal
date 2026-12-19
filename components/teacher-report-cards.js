(() => {
    const ids = [
        "academic-year-select", "class-select", "section-select", "assessment-select", "page-error",
        "approval-status", "approved-results", "student-rows", "no-students"
    ];
    const refs = Object.fromEntries(ids.map(id => [id, document.getElementById(id)]));
    const state = {
        bootstrap: null,
        yearId: "",
        structures: new Map(),
        cards: [],
        subjects: [],
        attendance: [],
        commentsEnabled: false,
        reportContext: null,
        assessmentName: "",
        selectionRequest: 0
    };
    const request = async path => {
        const response = await fetch(`api.php?path=${path}`, {
            credentials: "same-origin",
            headers: { Accept: "application/json" }
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || `Report cards could not be loaded (${response.status}).`);
        return data;
    };
    const option = (select, value, label) => select.add(new Option(label, String(value)));
    const clearSelect = select => select.replaceChildren();
    const gradeBadgeClass = label => ({
        "A*": "bg-emerald-50 text-emerald-700",
        "A": "bg-emerald-50 text-emerald-700",
        "A+": "bg-emerald-50 text-emerald-700",
        "B": "bg-yellow-50 text-yellow-800",
        "C": "bg-orange-100 text-orange-800",
        "D": "bg-red-100 text-red-800",
        "U": "bg-yellow-600 text-white"
    })[String(label || "").trim().toUpperCase()] || "bg-gray-100 text-gray-700";
    const gradeBadge = label => {
        const badge = document.createElement("span");
        const grade = String(label || "").trim();
        badge.className = grade.toUpperCase() === "U"
            ? "inline-flex rounded-full"
            : `inline-flex rounded-full px-2.5 py-1 text-xs font-bold ${gradeBadgeClass(grade)}`;
        badge.textContent = grade;
        if (grade.toUpperCase() === "U") {
            badge.style.cssText = "width:26px;height:26px;align-items:center;justify-content:center;background-color:#a16207;color:#fff;font-size:12px;font-weight:700;line-height:1";
        }
        return badge;
    };
    const assessmentFor = (classId, assessmentId) =>
        state.structures.get(String(classId))?.get(String(assessmentId)) || null;
    const activeAssignments = () => [...state.bootstrap.assignments, ...(state.bootstrap.homeroom_assignments || [])];
    const showReadiness = (headingText, message, approved = false) => {
        refs["approval-status"].className = `mb-5 rounded-2xl border p-5 ${approved ? "border-emerald-200 bg-emerald-50" : "border-gray-200 bg-white"}`;
        const heading = document.createElement("h2");
        heading.className = "font-heading font-bold";
        heading.textContent = headingText;
        const detail = document.createElement("p");
        detail.className = "mt-1 text-sm";
        detail.textContent = message;
        refs["approval-status"].replaceChildren(heading, detail);
    };
    const populateSections = () => {
        const classId = refs["class-select"].value;
        const sections = [...new Map(activeAssignments()
            .filter(item => String(item.class_id) === classId)
            .map(item => [String(item.section_id), item])).values()];
        clearSelect(refs["section-select"]);
        sections.forEach(item => option(refs["section-select"], item.section_id, item.section_name));
        populateAssessments();
    };
    const populateAssessments = () => {
        state.selectionRequest++;
        const classId = refs["class-select"].value;
        const selected = refs["assessment-select"].value;
        const structure = [...(state.structures.get(String(classId))?.values() || [])]
            .sort((a, b) => a.sortOrder - b.sortOrder || a.name.localeCompare(b.name));
        clearSelect(refs["assessment-select"]);
        structure.forEach(item => option(refs["assessment-select"], item.id, item.name));
        if (structure.some(item => item.id === selected)) refs["assessment-select"].value = selected;
        refs["assessment-select"].disabled = structure.length === 0;
        if (structure.length) loadSelectedReport();
        else {
            refs["approved-results"].classList.add("hidden");
            showReadiness("No assessments available", "There are no configured assessments for this class and academic year.");
        }
    };
    const selectedSection = () => state.bootstrap.sections.find(item =>
        String(item.id) === refs["section-select"].value
    );
    const loadSelectedReport = async () => {
        const requestId = ++state.selectionRequest;
        const classId = refs["class-select"].value;
        const sectionId = refs["section-select"].value;
        const assessmentId = refs["assessment-select"].value;
        refs["approved-results"].classList.add("hidden");
        refs["page-error"].classList.add("hidden");
        refs["student-rows"].replaceChildren();
        if (!classId || !sectionId || !assessmentId) {
            showReadiness("Choose a class report", "Select a class, section, and assessment to view the full report.");
            return;
        }
        const assessment = assessmentFor(classId, assessmentId);
        state.assessmentName = assessment?.name || "Assessment";
        showReadiness("Loading complete report", "Checking approval status across all subjects…");
        try {
            const [report, attendance] = await Promise.all([
                request(`report-cards&academic_year_id=${encodeURIComponent(state.yearId)}&section_id=${encodeURIComponent(sectionId)}&assessment_id=${encodeURIComponent(assessmentId)}`),
                request(`attendance/assessment&academic_year_id=${encodeURIComponent(state.yearId)}&section_id=${encodeURIComponent(sectionId)}&assessment_id=${encodeURIComponent(assessmentId)}`)
            ]);
            if (requestId !== state.selectionRequest) return;
            if (!Array.isArray(report.report_cards) || !Array.isArray(attendance.attendance)) {
                throw new Error("The report-card APIs returned invalid data.");
            }
            state.reportContext = report.context || null;
            state.attendance = report.context?.attendance || attendance.attendance.map(row => ({ ...row, total_days: row.total_days ?? attendance.total_days }));
            if (!report.finalized) {
                state.cards = [];
                state.subjects = [];
                state.commentsEnabled = false;
                const pending = report.pending_reason === "roster_mismatch" ? " " + report.pending_subject + " is approved but its student list differs. Contact the administrator." : report.pending_subject ? ` ${report.pending_subject} is not approved or has incomplete student results.` : "";
                showReadiness("Complete report not available", `The complete assessment report appears only after every subject is approved and complete.${pending}`);
                return;
            }
            state.cards = report.report_cards;
            state.subjects = state.cards[0]?.subjects || [];
            state.commentsEnabled = report.comments_enabled === true;
            if (!state.cards.length) {
                showReadiness("No students found", "There are no enrolled students for this class and section.");
                return;
            }
            renderReport(classId, sectionId, assessmentId, report.withheld_count);
        } catch (error) {
            if (requestId !== state.selectionRequest) return;
            refs["page-error"].textContent = error.message || "The complete report could not be loaded.";
            refs["page-error"].classList.remove("hidden");
            showReadiness("Report unavailable", "Correct the issue above and try again.");
        }
    };
    const subjectMaximum = subject => subject.eligible_maximum != null ? Number(subject.eligible_maximum) : subject.result?.eligible_maximum != null ? Number(subject.result.eligible_maximum) : Number(subject.fa_maximum || 0) + Number(subject.sa_maximum || 0);
    const subjectScore = subject => subject.result?.effective_percentage != null
        ? subjectMaximum(subject) * Number(subject.result.effective_percentage) / 100
        : Number(subject.result?.formative_marks || 0) + Number(subject.result?.summative_marks || 0);
    const subjectPercent = subject => subjectMaximum(subject) > 0
        ? subject.result?.effective_percentage != null
            ? Number(subject.result.effective_percentage)
            : subjectScore(subject) / subjectMaximum(subject) * 100
        : null;
    const studentNumericSummary = card => {
        let total = 0;
        let maximum = 0;
        for (const subject of card.subjects) {
            if (subject.grading_mode !== "marks" || subject.excluded || !subject.result) continue;
            total += subjectScore(subject);
            maximum += subjectMaximum(subject);
        }
        return maximum > 0 ? { total, maximum, percentage: total / maximum * 100 } : null;
    };
    const renderReport = (classId, sectionId, assessmentId, withheldCount) => {
        const assessment = assessmentFor(classId, assessmentId);
        const section = selectedSection();
        const numeric = state.cards.map(studentNumericSummary).filter(Boolean);
        const average = numeric.length ? numeric.reduce((sum, item) => sum + item.percentage, 0) / numeric.length : null;
        const highest = numeric.length ? Math.max(...numeric.map(item => item.percentage)) : null;
        document.getElementById("year-badge").textContent = state.bootstrap.academic_year?.name || "Academic year";
        document.getElementById("results-title").textContent =
            `${state.bootstrap.classes.find(item => String(item.id) === classId)?.name || "Class"} · ${section?.name || "Section"} · ${state.assessmentName}`;
        document.getElementById("approval-meta").textContent =
            `Complete assessment report · ${state.subjects.length} subjects · ${state.cards.length} students`;
        document.getElementById("student-count").textContent = String(state.cards.length);
        document.getElementById("class-average").textContent = average === null ? "Grade-only" : `${average.toFixed(2)}%`;
        document.getElementById("highest-score").textContent = highest === null ? "Grade-only" : `${highest.toFixed(2)}%`;
        const approvals = [...new Set(state.cards.flatMap(card => card.subjects
            .map(subject => subject.result?.approved_by).filter(Boolean)))];
        showReadiness("Approved · Complete assessment report available",
            `All ${state.subjects.length} subjects are approved${approvals.length ? ` by ${approvals.join(", ")}` : ""}.` + (withheldCount ? " Incomplete SOR reports withheld: " + withheldCount + "." : ""), true);
        refs["approved-results"].classList.remove("hidden");
        renderRows();
    };
    const appendGrade = (cell, grade) => {
        if (grade) cell.append(gradeBadge(grade));
        else cell.textContent = "—";
    };
    const reportSubjectRank = subject => {
        if (subject.grading_mode === "grade") return 1000;
        const name = String(subject.subject_name || "").toLowerCase().replace(/[^a-z0-9]/g, "");
        return ({ englishlanguage: 0, englishlang: 0, englishliterature: 1, englishlit: 1,
            urdulanguage: 2, urdulang: 2, urduliterature: 3, urdulit: 3,
            mathematics: 4, maths: 4, math: 4 })[name] ?? 100;
    };
    const reportSubjects = card => card.subjects.filter(subject =>
        !(subject.excluded && subject.exception_label === "Subject exempt")
    ).sort((left, right) => reportSubjectRank(left) - reportSubjectRank(right));
    const subjectTile = subject => {
        const cell = document.createElement("div");
        cell.className = "min-w-0 rounded-xl border border-gray-100 bg-white p-3 text-center";
        const appendTeacherComment = () => {
            const commentText = String(subject.result?.teacher_comment || "").trim();
            if (!state.commentsEnabled || !commentText) return;
            const comment = document.createElement("p");
            comment.className = "mt-2 whitespace-pre-wrap break-words border-t border-gray-100 pt-2 text-left text-xs text-bmjs-muted";
            const text = document.createElement("span");
            text.textContent = commentText;
            window.BMJSUrduComments.apply(text, commentText);
            comment.append("Teacher comment: ", text);
            cell.append(comment);
        };
        const name = document.createElement("p");
        name.className = "mb-2 min-h-8 text-xs font-bold text-bmjs-text";
        name.textContent = subject.subject_name;
        cell.append(name);
        if (subject.excluded) {
            const excluded = document.createElement("p");
            excluded.className = "text-xs text-bmjs-muted";
            excluded.textContent = subject.exception_label || "Excluded";
            cell.append(excluded);
            appendTeacherComment();
            return cell;
        }
        if (!subject.result) {
            const missing = document.createElement("p");
            missing.className = "text-sm text-bmjs-muted";
            missing.textContent = "—";
            cell.append(missing);
            appendTeacherComment();
            return cell;
        }
        if (subject.grading_mode === "grade") {
            const grade = document.createElement("div");
            grade.className = "flex justify-center";
            appendGrade(grade, subject.result.grade);
            cell.append(grade);
            appendTeacherComment();
            return cell;
        }
        const maximum = subjectMaximum(subject);
        const total = subjectScore(subject);
        const summary = document.createElement("span");
        summary.className = "block whitespace-nowrap text-xs font-semibold";
        summary.textContent = `${total} / ${maximum}`;
        const percentage = document.createElement("span");
        percentage.className = "mt-1 block text-xs text-bmjs-muted";
        percentage.textContent = subjectPercent(subject) === null ? "—" : `${Math.round(subjectPercent(subject))}%`;
        cell.append(summary, percentage);
        if (subject.result.grade) {
            const grade = document.createElement("div");
            grade.className = "mt-1 flex justify-center";
            grade.append(gradeBadge(subject.result.grade));
            cell.append(grade);
        }
        appendTeacherComment();
        return cell;
    };
    const summaryGrade = summary => {
        if (!summary) return "—";
        const band = (state.reportContext?.gradingScale || state.bootstrap.grading_scale || [])
            .find(item => Math.round(summary.percentage) >= Number(item.minimum_percentage));
        return band?.grade_label || "—";
    };
    const renderRows = () => {
        const visible = state.cards;
        refs["student-rows"].replaceChildren();
        visible.forEach(card => {
            const studentCard = document.createElement("article");
            studentCard.className = "overflow-hidden rounded-xl border border-gray-100 bg-gray-50/40";
            const heading = document.createElement("div");
            heading.className = "flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 bg-white px-4 py-3";
            const identity = document.createElement("div");
            const name = document.createElement("h3");
            name.className = "font-heading font-bold";
            name.textContent = card.student.full_name;
            const admission = document.createElement("p");
            admission.className = "mt-0.5 text-xs text-bmjs-muted";
            admission.textContent = `Admission # ${card.student.admission_number}`;
            identity.append(name, admission);
            const action = document.createElement("button");
            action.type = "button";
            action.className = "rounded-lg border border-gray-200 px-3 py-2 text-xs font-bold text-bmjs-maroon hover:bg-gray-50";
            action.textContent = "View report";
            action.addEventListener("click", () => openReport(card));
            heading.append(identity, action);
            studentCard.append(heading);

            const summary = studentNumericSummary(card);
            const summaryGrid = document.createElement("dl");
            summaryGrid.className = "grid grid-cols-2 gap-2 p-3 sm:gap-3 sm:p-4";
            const summaryItems = [
                ["Total marks", summary ? summary.maximum : "—"],
                ["Obtained marks", summary ? summary.total : "—"],
                ["Overall %", summary ? `${Math.round(summary.percentage)}%` : "—"],
                ["Overall grade", summaryGrade(summary)]
            ];
            summaryItems.forEach(([label, value]) => {
                const item = document.createElement("div");
                item.className = "rounded-lg border border-gray-100 bg-white px-3 py-2";
                const term = document.createElement("dt");
                term.className = "text-[10px] font-bold uppercase tracking-wide text-bmjs-muted";
                term.textContent = label;
                const detail = document.createElement("dd");
                detail.className = "mt-1 text-sm font-bold text-bmjs-text";
                detail.textContent = String(value);
                item.append(term, detail);
                summaryGrid.append(item);
            });
            studentCard.append(summaryGrid);

            const attendance = state.attendance.find(item => String(item.student_id) === String(card.student.id));
            const absent = attendance?.days_attended === null || attendance?.days_attended === undefined ||
                attendance?.total_days === null || attendance?.total_days === undefined
                ? "—" : Number(attendance.total_days) - Number(attendance.days_attended);
            const attendanceLine = document.createElement("p");
            attendanceLine.className = "px-4 pb-3 text-xs text-bmjs-muted";
            attendanceLine.textContent = `Attendance · School days: ${attendance?.total_days ?? "—"} · Attended: ${attendance?.days_attended ?? "—"} · Absent: ${absent}`;
            studentCard.append(attendanceLine);

            const subjectGrid = document.createElement("div");
            subjectGrid.className = "grid grid-cols-2 gap-2 border-t border-gray-100 p-3 sm:grid-cols-3 sm:gap-3 sm:p-4 lg:grid-cols-4 xl:grid-cols-5";
            reportSubjects(card).forEach(subject => subjectGrid.append(subjectTile(subject)));
            studentCard.append(subjectGrid);
            refs["student-rows"].append(studentCard);
        });
        refs["no-students"].classList.toggle("hidden", visible.length > 0);
        document.getElementById("result-count").textContent = `${visible.length} of ${state.cards.length} students`;
    };
    const openReport = card => {
        document.getElementById("dialog-student-name").textContent = card.student.full_name;
        document.getElementById("dialog-student-admission").textContent = card.student.admission_number;
        const className = state.bootstrap.classes.find(item => String(item.id) === refs["class-select"].value)?.name || "Class";
        const section = selectedSection();
        document.getElementById("dialog-class-subject").textContent = `${className} · Section ${section?.name || ""}`;
        document.getElementById("dialog-assessment").textContent = `${state.assessmentName} · Complete subject results`;
        const attendance = state.attendance.find(item => String(item.student_id) === String(card.student.id));
        document.getElementById("dialog-total-days").textContent = String(attendance?.total_days ?? "—");
        document.getElementById("dialog-days-attended").textContent = String(attendance?.days_attended ?? "—");
        const absent = attendance?.days_attended === null || attendance?.days_attended === undefined ||
            attendance?.total_days === null || attendance?.total_days === undefined
            ? "—" : Number(attendance.total_days) - Number(attendance.days_attended);
        document.getElementById("dialog-days-absent").textContent = String(absent);
        document.getElementById("dialog-attendance-status").textContent =
            attendance?.total_days === null || attendance?.total_days === undefined
                ? `No HRT attendance has been entered for ${state.assessmentName}.`
                : `Attendance recorded for ${state.assessmentName}.`;
        const rows = document.getElementById("dialog-subject-rows");
        rows.replaceChildren();
        reportSubjects(card).forEach(subject => {
            const row = document.createElement("tr");
            const name = document.createElement("td");
            name.className = "px-4 py-3 font-semibold";
            name.textContent = subject.subject_name;
            row.append(name);
            const fa = document.createElement("td");
            fa.className = "px-4 py-3 text-center";
            const sa = document.createElement("td");
            sa.className = "px-4 py-3 text-center";
            const total = document.createElement("td");
            total.className = "px-4 py-3 text-center";
            const grade = document.createElement("td");
            grade.className = "px-4 py-3 text-center";
            if (subject.excluded) {
                fa.textContent = subject.exception_label || "Excluded";
                sa.textContent = "—";
                total.textContent = "Excluded";
                grade.textContent = "—";
            } else if (subject.grading_mode === "grade") {
                fa.textContent = "—";
                sa.textContent = "—";
                total.textContent = "Grade-only";
                appendGrade(grade, subject.result?.grade);
            } else {
                const faMax = Number(subject.fa_maximum || 0);
                const saMax = Number(subject.sa_maximum || 0);
                const marks = subjectScore(subject);
                const maximum = subjectMaximum(subject);
                fa.textContent = `${subject.result?.formative_marks ?? "—"} / ${faMax}`;
                sa.textContent = `${subject.result?.summative_marks ?? "—"} / ${saMax}`;
                total.textContent = maximum > 0
                    ? `${subject.result?.effective_percentage != null ? marks.toFixed(2) : marks} / ${maximum} (${subjectPercent(subject).toFixed(2)}%)`
                    : "—";
                appendGrade(grade, subject.result?.grade);
            }
            row.append(fa, sa, total, grade);
            rows.append(row);
            const commentText = String(subject.result?.teacher_comment || "").trim();
            if (state.commentsEnabled && commentText) {
                const commentRow = document.createElement("tr");
                const commentCell = document.createElement("td");
                commentCell.colSpan = 5;
                commentCell.className = "whitespace-pre-wrap break-words bg-gray-50 px-4 py-3 text-left text-sm";
                const label = document.createElement("span");
                label.className = "font-semibold";
                label.textContent = "Teacher comment: ";
                const text = document.createElement("span");
                text.textContent = commentText;
                window.BMJSUrduComments.apply(text, commentText);
                commentCell.append(label, text);
                commentRow.append(commentCell);
                rows.append(commentRow);
            }
        });
        const approvers = [...new Set(card.subjects.map(subject => subject.result?.approved_by).filter(Boolean))];
        const approvals = [...new Set(card.subjects.map(subject => subject.result?.approved_at).filter(Boolean))];
        document.getElementById("dialog-approval").textContent =
            `Approved${approvers.length ? ` by ${approvers.join(", ")}` : ""}${approvals.length ? ` on ${[...new Set(approvals.map(value => new Date(value).toLocaleDateString()))].join(", ")}` : ""}.`;
        document.getElementById("report-dialog").showModal();
    };
    const load = async (requestedYearId = "") => {
        const loadId = state.loadRequest = (state.loadRequest || 0) + 1;
        state.selectionRequest++;
        ["class-select", "section-select", "assessment-select"].forEach(id => { refs[id].disabled = true; });
        document.getElementById("report-dialog").close();
        try {
            refs["page-error"].classList.add("hidden");
            refs["approved-results"].classList.add("hidden");
            state.structures.clear();
            state.cards = [];
            state.subjects = [];
            state.attendance = [];
            state.commentsEnabled = false;
            const yearsData = await request("teachers/years");
            if (loadId !== state.loadRequest) return;
            if (!Array.isArray(yearsData.academic_years)) throw new Error("The academic-year API returned invalid data.");
            refs["academic-year-select"].replaceChildren(...yearsData.academic_years.map(year => new Option(year.name, String(year.id))));
            state.yearId = String(requestedYearId || yearsData.academic_years[0]?.id || "");
            refs["academic-year-select"].value = state.yearId;
            if (!state.yearId) throw new Error("No academic year is available for your teaching assignments.");
            const yearQuery = `&academic_year_id=${encodeURIComponent(state.yearId)}`;
            const bootstrap = await request(`bootstrap${yearQuery}`);
            if (loadId !== state.loadRequest) return;
            if (bootstrap.user?.role !== "teacher" || !Array.isArray(bootstrap.assignments)) {
                throw new Error("The report-card API returned invalid assignment data.");
            }
            state.bootstrap = bootstrap;
            const classNames = new Map(bootstrap.classes.map(item => [String(item.id), item.name]));
            const sectionNames = new Map(bootstrap.sections.map(item => [String(item.id), item.name]));
            state.bootstrap.assignments = bootstrap.assignments.map(item => ({
                ...item,
                class_name: classNames.get(String(item.class_id)) || `Class ${item.class_id}`,
                section_name: sectionNames.get(String(item.section_id)) || `Section ${item.section_id}`
            }));
            state.bootstrap.homeroom_assignments = (bootstrap.homeroom_assignments || []).map(item => ({
                ...item,
                class_name: classNames.get(String(item.class_id)) || `Class ${item.class_id}`,
                section_name: sectionNames.get(String(item.section_id)) || `Section ${item.section_id}`
            }));
            const classes = [...new Map(activeAssignments().map(item => [String(item.class_id), item])).values()];
            clearSelect(refs["class-select"]);
            classes.forEach(item => option(refs["class-select"], item.class_id, item.class_name));
            const structureResponses = await Promise.all(classes.map(item =>
                request(`exams&class_id=${encodeURIComponent(item.class_id)}${yearQuery}`)
            ));
            if (loadId !== state.loadRequest) return;
            classes.forEach((classItem, index) => {
                const rows = structureResponses[index].assessment_structure;
                if (!Array.isArray(rows)) throw new Error("The assessment API returned invalid data.");
                const assessments = new Map();
                const latestByKey = new Map();
                rows.forEach(row => {
                    const version = latestByKey.get(row.stable_key);
                    if (version === undefined || Number(row.version_number) > version) latestByKey.set(row.stable_key, Number(row.version_number));
                });
                rows.filter(row => Number(row.version_number) === latestByKey.get(row.stable_key))
                    .forEach(row => {
                        const key = String(row.assessment_id);
                        let assessment = assessments.get(key);
                        if (!assessment) {
                            assessment = {
                                id: key, name: row.name, active: Number(row.is_active) === 1,
                                sortOrder: Number(row.sort_order) || 0, faMaximum: 0, saMaximum: 0
                            };
                            assessments.set(key, assessment);
                        }
                        if (Number(row.is_included) !== 1) return;
                        if (row.component === "fa") assessment.faMaximum = Number(row.maximum_marks || 0);
                        if (row.component === "sa") assessment.saMaximum = Number(row.maximum_marks || 0);
                    });
                state.structures.set(String(classItem.class_id), assessments);
            });
            if (!classes.length) throw new Error("No class or subject assignments are configured for this teacher.");
            document.getElementById("year-badge").textContent = bootstrap.academic_year?.name || "Academic year";
            populateSections();
        } catch (error) {
            if (loadId !== state.loadRequest) return;
            refs["page-error"].textContent = error.message || "Report cards could not be loaded.";
            refs["page-error"].classList.remove("hidden");
        } finally {
            if (loadId === state.loadRequest) ["class-select", "section-select", "assessment-select"].forEach(id => { refs[id].disabled = refs[id].options.length === 0; });
        }
    };
    refs["academic-year-select"].addEventListener("change", () => load(refs["academic-year-select"].value));
    refs["class-select"].addEventListener("change", populateSections);
    refs["section-select"].addEventListener("change", populateAssessments);
    refs["assessment-select"].addEventListener("change", loadSelectedReport);
    document.getElementById("close-report").addEventListener("click", () => document.getElementById("report-dialog").close());
    load();
})();
