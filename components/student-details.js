(() => {
    const byId = id => document.getElementById("student-details-" + id);
    const dialog = byId("dialog");
    const content = byId("content");
    const photo = byId("photo");
    const year = byId("year");
    const panels = [...dialog.querySelectorAll("[data-student-panel]")];
    const { request: feeRequest, amount, status: feeStatus } = window.BmssFees;
    const canRequestFees = document.body.dataset.studentAdmissions === "true";
    let detailRequest;
    let details;
    let feeSequence = 0;

    const element = (tag, text = "", className = "") => {
        const node = document.createElement(tag);
        node.textContent = text;
        node.className = className;
        return node;
    };
    const value = input => input == null || input === "" ? "—" : String(input);
    const formatCnic = input => {
        const digits = String(input ?? "").replace(/\D/g, "");
        return digits.length === 13
            ? `${digits.slice(0, 5)}-${digits.slice(5, 12)}-${digits.slice(12)}`
            : value(input);
    };
    const formatNumber = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });
    const formatPercent = input => input === null ? "—" : input.toFixed(1) + "%";
    const statusLabel = status => ({
        active: "Enrolled", inactive: "Inactive", transferred: "Transferred", graduated: "Graduated",
        sor: "Struck off register", withdrawn: "Withdrawn",
        present: "Present", absent: "Absent", late: "Late", excused: "Excused", other: "Other",
        exempt: "Exempt", new_student: "New student"
    })[status] || value(status);
    const placement = record => [record.class_name, record.section_name].filter(Boolean).join(" · ");

    const group = (heading, fields) => {
        const section = element("section", "", "student-details-group");
        const list = element("dl");
        for (const [label, data] of fields) list.append(element("dt", label), element("dd", value(data)));
        section.append(element("h3", heading), list);
        return section;
    };
    const table = (headers, rows) => {
        const wrapper = element("div", "", "student-details-table");
        const result = element("table");
        const heading = result.createTHead().insertRow();
        for (const label of headers) {
            const cell = element("th", label);
            cell.scope = "col";
            heading.append(cell);
        }
        const body = result.createTBody();
        for (const values of rows) {
            const row = body.insertRow();
            for (const input of values) row.insertCell().textContent = value(input);
        }
        wrapper.append(result);
        return wrapper;
    };
    const message = text => element("p", text, "mt-2 text-sm text-bmjs-muted");

    const renderProfile = ({ student, family, previous_admission_numbers: numbers }) => {
        const groups = element("div", "", "student-details-groups");
        const parent = (label, prefix) => group(label, [
            ["Name", family[prefix + "_name"]], ["CNIC", formatCnic(family[prefix + "_cnic"])],
            ["Phone", family[prefix + "_phone"]],
            ["Occupation", family[prefix + "_occupation"]], ["Email", family[prefix + "_email"]]
        ]);
        groups.append(
            group("Student information", [
                ["Admission number", student.admission_number], ["Previous numbers", numbers.join(", ")],
                ["Date of birth", student.date_of_birth], ["Gender", student.gender], ["Phone", student.phone],
                ["Father status", student.father_status], ["Mother status", student.mother_status],
                ["Home address", family.home_address], ["Record created", student.created_at?.slice(0, 10)],
                ["Notes", student.notes]
            ]),
            group("Guardian and emergency contact", [
                ["Guardian", student.guardian_name], ["Guardian phone", student.guardian_phone],
                ["Guardian CNIC", formatCnic(family.guardian_cnic)],
                ["Guardian relationship", family.guardian_relationship],
                ["Emergency contact", family.emergency_name_1], ["Emergency contact CNIC", formatCnic(family.emergency_cnic_1)],
                ["Relationship", family.emergency_relationship_1],
                ["Emergency phone", family.emergency_phone_1]
            ]),
            parent("Father", "father"), parent("Mother", "mother")
        );
        byId("profile").replaceChildren(groups);
    };
    const renderEnrollments = ({ enrollments, enrollment_changes: changes }) => {
        const section = byId("enrollments");
        section.replaceChildren(element("h3", "Enrollment by year"));
        section.append(enrollments.length ? table(
            ["Academic year", "Class and section", "Status", "Starts", "Ends"],
            enrollments.map(row => [row.academic_year, placement(row), statusLabel(row.status), row.starts_on, row.ends_on])
        ) : message("No enrollments recorded."));
        section.append(element("h3", "Enrollment changes"), changes.length ? table(
            ["Date", "Academic year", "Previous placement and status", "New placement and status"],
            changes.map(row => [row.changed_at.slice(0, 16), row.academic_year,
                row.old_placement + " / " + statusLabel(row.old_status), row.new_placement + " / " + statusLabel(row.new_status)])
        ) : message("No changes recorded."));
    };

    const renderPerformance = () => {
        const { results, grading_scale: scale } = details;
        const rows = results.filter(row => !year.value || String(row.academic_year_id) === year.value)
            .sort((a, b) => Number(b.academic_year_id) - Number(a.academic_year_id)
                || Number(a.assessment_order) - Number(b.assessment_order) || a.subject_name.localeCompare(b.subject_name));
        const scored = rows.map(row => ({
            row, outcome: row.grading_mode === "marks" ? window.BmssAcademicResults.numericOutcome(row, scale) : null
        }));
        const numeric = scored.map(entry => entry.outcome).filter(Boolean);
        const average = list => list.length ? list.reduce((sum, row) => sum + row.percentage, 0) / list.length : null;
        const performance = byId("performance");
        const stats = element("dl", "", "student-results-metrics");
        for (const [label, data] of [
            ["Approved results", rows.length], ["Numeric average", formatPercent(average(numeric))],
            ["Numeric pass rate", formatPercent(numeric.length ? numeric.filter(row => row.passing).length / numeric.length * 100 : null)]
        ]) {
            const item = element("div");
            item.append(element("dt", label), element("dd", data));
            stats.append(item);
        }
        performance.replaceChildren(stats);
        if (!rows.length) {
            performance.append(message("No approved results for this selection."));
            return;
        }
        if (numeric.length) {
            const subjects = new Map();
            for (const row of numeric) {
                if (!subjects.has(row.subject_name)) subjects.set(row.subject_name, []);
                subjects.get(row.subject_name).push(row);
            }
            const chart = element("section", "", "student-result-subjects");
            chart.append(element("h3", "Numeric average by subject"));
            for (const [name, outcomes] of [...subjects].sort(([a], [b]) => a.localeCompare(b))) {
                const percent = average(outcomes);
                const item = element("div", "", "student-result-subject");
                const meter = element("progress");
                meter.max = 100;
                meter.value = percent;
                meter.setAttribute("aria-label", name + " average");
                item.append(element("span", name), meter, element("span", formatPercent(percent)));
                chart.append(item);
            }
            performance.append(chart);
        }
        performance.append(element("h3", "Approved assessment history"), table(
            ["Year", "Assessment", "Subject", "Class / section", "Teacher", "Score", "%", "Grade", "Attendance", "Comment"],
            scored.map(({ row, outcome }) => {
                const excluded = ["exempt", "new_student"].includes(row.exam_attendance);
                return [row.academic_year, row.assessment_name, row.subject_name, placement(row), row.teacher_name,
                    outcome ? formatNumber.format(outcome.score) + " / " + formatNumber.format(outcome.maximum) : null,
                    outcome ? formatPercent(outcome.percentage) : null, excluded ? null : outcome?.grade || row.grade,
                    row.exception_label || statusLabel(row.exam_attendance), excluded ? null : row.teacher_comment];
            })
        ));
    };

    const loadStudent = async (id, signal) => {
        const response = await fetch(`api.php?path=students/${id}/details`, { signal, cache: "no-store" });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || "Student details could not be loaded.");
        return data;
    };
    const feeButtonClass = "rounded-xl bg-bmjs-maroon px-3 py-2 text-sm font-semibold text-white disabled:opacity-50";
    const feeForm = (label, placeholders, submit, required = false) => {
        const form = element("form", "", "mt-3 flex flex-wrap items-end gap-2");
        const control = element("label", label, "block text-sm font-semibold");
        const note = element("input", "", "mt-1 block rounded-xl border border-gray-200 px-3 py-2 font-normal");
        note.maxLength = 500;
        note.placeholder = placeholders;
        note.required = required;
        control.append(note);
        const button = element("button", submit, feeButtonClass);
        button.type = "submit";
        form.append(control, button);
        return { form, note, button };
    };
    const mutateFee = async (path, data, button, enrollmentChanged = false) => {
        const current = details?.student.id;
        button.disabled = true;
        byId("fee-status").textContent = "Saving…";
        try {
            await feeRequest(path, data);
            if (enrollmentChanged) document.getElementById("student-rows").dispatchEvent(new Event("admission-enrolled"));
            if (!dialog.open || current !== details?.student.id) return;
            if (enrollmentChanged) {
                details = await loadStudent(current, detailRequest.signal);
                renderEnrollments(details);
            }
            await renderFees(enrollmentChanged ? "Enrollment confirmed." : "Challan request sent to Accounts.");
        } catch (error) {
            if (dialog.open && current === details?.student.id) byId("fee-status").textContent = error.message;
        } finally {
            button.disabled = false;
        }
    };
    const renderFees = async (message = "") => {
        const current = details?.student.id;
        if (!current) return;
        const sequence = ++feeSequence;
        const feedback = byId("fee-status");
        const list = byId("fee-list");
        list.replaceChildren();
        feedback.textContent = "Loading fee challans…";
        try {
            const { challans } = await feeRequest("/student/" + current);
            if (!dialog.open || sequence !== feeSequence) return;
            const existing = new Set(challans.map(challan => String(challan.enrollment_id)));
            for (const challan of challans) {
                const card = element("section", "", "student-details-group");
                card.append(element("h3", `${challan.challan_number || "Admission challan request"} · ${challan.academic_year}`),
                    element("p", feeStatus(challan), "text-sm font-semibold"),
                    element("p", `${placement(challan)} · ${statusLabel(challan.enrollment_status)}`, "mt-1 text-sm text-bmjs-muted"));
                if (challan.issued_at) card.append(element("p",
                    `Due ${challan.due_on} · Total ${amount(challan.total_minor)} · Paid ${amount(challan.paid_minor)} · Balance ${amount(challan.balance_minor)}`,
                    "mt-1 text-sm"));
                if (canRequestFees && challan.state === "issued" && Number(challan.paid_minor) === 0) {
                    const { form, note, button } = feeForm("Correction needed", "Tell Accounts what to correct", "Request revision", true);
                    form.addEventListener("submit", event => {
                        event.preventDefault();
                        mutateFee(`/${challan.id}/revise`, { note: note.value }, button);
                    });
                    card.append(form);
                }
                if (canRequestFees && challan.state === "paid" && challan.enrollment_status === "inactive" && challan.year_status === "active") {
                    const confirm = element("button", "Confirm enrollment", "mt-3 " + feeButtonClass);
                    confirm.type = "button";
                    confirm.addEventListener("click", () => mutateFee(`/${challan.id}/enroll`, {}, confirm, true));
                    card.append(confirm);
                }
                list.append(card);
            }
            const enrollment = details.enrollments.find(row =>
                row.year_status === "active" && ["active", "inactive"].includes(row.status) && !existing.has(String(row.enrollment_id)));
            if (canRequestFees && enrollment) {
                const card = element("section", "", "student-details-group");
                card.append(element("h3", "Request admission challan"), element("p",
                    `${placement(enrollment)} · ${enrollment.academic_year}`, "text-sm text-bmjs-muted"));
                const { form, note, button } = feeForm("Note to Accounts (optional)", "Any instructions for Accounts", "Request challan");
                form.addEventListener("submit", event => {
                    event.preventDefault();
                    mutateFee("", { enrollment_id: enrollment.enrollment_id, note: note.value }, button);
                });
                card.append(form);
                list.append(card);
            }
            feedback.textContent = message || (challans.length ? "" : "No admission challans have been requested for this student.");
        } catch (error) {
            if (dialog.open && sequence === feeSequence) feedback.textContent = error.message;
        }
    };

    const showPanel = name => {
        for (const button of panels) {
            const selected = button.dataset.studentPanel === name;
            button.setAttribute("aria-pressed", String(selected));
            byId(button.dataset.studentPanel).hidden = !selected;
        }
        if (name === "fees") renderFees();
    };
    for (const button of panels) button.addEventListener("click", () => showPanel(button.dataset.studentPanel));
    year.addEventListener("change", renderPerformance);
    photo.addEventListener("error", () => { photo.hidden = true; });
    dialog.addEventListener("close", () => {
        detailRequest?.abort();
        feeSequence++;
        photo.removeAttribute("src");
        details = null;
        for (const id of ["profile", "enrollments", "performance", "fee-list"]) byId(id).replaceChildren();
    });
    document.getElementById("student-rows").addEventListener("click", async event => {
        const trigger = event.target.closest("button[data-student-details]");
        if (!trigger || dialog.open) return;
        const id = trigger.dataset.studentDetails;
        const controller = new AbortController();
        detailRequest = controller;
        content.hidden = true;
        photo.hidden = true;
        byId("title").textContent = "Student details";
        byId("subtitle").textContent = "";
        byId("status").textContent = "Loading student details…";
        dialog.showModal();
        try {
            const data = await loadStudent(id, controller.signal);
            if (controller.signal.aborted) return;
            details = data;
            byId("title").textContent = data.student.full_name;
            byId("subtitle").textContent = data.student.admission_number;
            if (data.has_photo) {
                photo.src = `api.php?path=students/${id}/photo`;
                photo.hidden = false;
            }
            const years = new Map(data.enrollments.map(row => [Number(row.academic_year_id), row.academic_year]));
            for (const row of data.results) years.set(Number(row.academic_year_id), row.academic_year);
            year.replaceChildren(new Option("All years", ""), ...[...years].sort(([a], [b]) => b - a)
                .map(([key, name]) => new Option(name, key)));
            renderProfile(data);
            renderEnrollments(data);
            renderPerformance();
            showPanel("profile");
            content.hidden = false;
            byId("status").textContent = "";
        } catch (error) {
            if (!controller.signal.aborted) byId("status").textContent = error.message;
        }
    });
})();
