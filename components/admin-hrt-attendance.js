(() => {
    const byId = id => document.getElementById("hrt-tracker-" + id);
    const assessment = byId("assessment");
    const filter = byId("filter");
    const summary = byId("summary");
    const table = byId("rows");
    let sections = [];
    let year = "";
    const filters = window.BmjsFilters("hrt-filters", [["hrt_name", "Teachers"], ["class_name", "Classes"], ["section_name", "Sections"]], () => render(), {
        onReset: () => { assessment.value = ""; filter.value = "all"; }
    });

    const status = row => {
        if (!row.assessment_id) return ["No assessment configured", "unavailable"];
        if (row.attendance_id && Number(row.students_saved) >= Number(row.student_count)) return ["Saved", "saved"];
        if (row.attendance_id) return ["Incomplete roster", "pending"];
        if (!Number(row.student_count)) return ["No enrolled students", "unavailable"];
        return ["Not saved", "pending"];
    };

    const render = () => {
        const scoped = sections.filter(row => (!assessment.value || row.assessment_name === assessment.value) && filters.matches(row));
        const noHrt = new Set(scoped.filter(row => !row.hrt_name).map(row => row.section_id));
        const pending = new Set(scoped.filter(row => row.hrt_name && status(row)[1] === "pending").map(row => row.section_id));
        const shown = new Set();
        const rows = scoped.filter(row => {
            if (filter.value === "unassigned") {
                if (row.hrt_name || shown.has(row.section_id)) return false;
                shown.add(row.section_id);
                return true;
            }
            if (filter.value === "pending") return row.hrt_name && status(row)[1] === "pending";
            return filter.value === "all" || status(row)[1] === "saved";
        });
        summary.textContent = year
            ? year + " · " + noHrt.size + " section(s) without an HRT · " + pending.size + " section(s) with HRT attendance outstanding"
            : "No active academic year.";
        filters.count(rows.length, sections.length);
        table.replaceChildren();
        for (const row of rows) {
            const tr = document.createElement("tr");
            const label = row.class_name + " / " + row.section_name;
            const [attendance, state] = status(row);
            const showAssignmentOnly = filter.value === "unassigned";
            const coverage = state === "pending" && row.attendance_id
                ? attendance + " (" + row.students_saved + "/" + row.student_count + ")" : attendance;
            const values = [label, row.hrt_name || "No HRT assigned", showAssignmentOnly ? "—" : row.assessment_name || "—",
                showAssignmentOnly ? "—" : coverage, !showAssignmentOnly && row.attendance_id ? row.saved_by || "Unknown" : "—"];
            for (const [index, value] of values.entries()) {
                const cell = document.createElement(index === 0 ? "th" : "td");
                if (index === 0) cell.scope = "row";
                cell.className = "px-4 py-3";
                if ((index === 1 && !row.hrt_name) || (index === 3 && !showAssignmentOnly && state === "pending")) {
                    cell.classList.add("font-semibold", "text-amber-800");
                }
                cell.textContent = value;
                tr.append(cell);
            }
            table.append(tr);
        }
        byId("empty").hidden = rows.length > 0;
    };

    const refresh = async () => {
        const button = byId("refresh");
        button.disabled = true;
        try {
            const response = await fetch("api.php?path=admin/attendance-tracker", {
                headers: { Accept: "application/json" }, cache: "no-store"
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || "Could not load attendance status.");
            sections = data.sections;
            year = data.academic_year;
            filters.populate(sections);
            const previous = assessment.value;
            const names = [...new Set(sections.map(row => row.assessment_name).filter(Boolean))];
            assessment.replaceChildren(new Option("All assessments", ""), ...names.map(name => new Option(name, name)));
            if (names.includes(previous)) assessment.value = previous;
            render();
        } catch (error) {
            summary.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    };

    assessment.addEventListener("change", render);
    filter.addEventListener("change", render);
    byId("refresh").addEventListener("click", refresh);
    refresh();
})();
