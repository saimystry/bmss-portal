(() => {
    const search = document.getElementById("student-search");
    const status = document.getElementById("status-filter");
    const classFilter = document.getElementById("class-filter");
    const sectionFilter = document.getElementById("section-filter");
    const subjectFilter = document.getElementById("subject-filter");
    const rows = document.getElementById("student-rows");
    const empty = document.getElementById("empty-state");
    const error = document.getElementById("load-error");
    const count = document.getElementById("result-count");
    const total = document.getElementById("student-count");
    const enrolled = document.getElementById("enrolled-count");
    let records = [];
    let assignmentContexts = [];
    let classNames = new Map();
    let sectionNames = new Map();
    let subjectNames = new Map();

    const statusNames = {
        active: "Enrolled",
        inactive: "Inactive",
        sor: "SOR (Struck Off Register)",
        withdrawn: "SOR (Struck Off Register)",
        transferred: "Transferred",
        graduated: "Graduated"
    };
    const showError = message => {
        error.textContent = message;
        error.classList.remove("hidden");
    };
    const render = () => {
        const term = search.value.trim().toLocaleLowerCase();
        const selectedStatus = status.value;
        const selectedClass = classFilter.value;
        const selectedSection = sectionFilter.value;
        const selectedSubject = subjectFilter.value;
        const subjectSections = selectedSubject
            ? new Set(assignmentContexts
                .filter(item => String(item.subject_id) === selectedSubject)
                .filter(item => !selectedClass || String(item.class_id) === selectedClass)
                .filter(item => !selectedSection || String(item.section_id) === selectedSection)
                .map(item => String(item.section_id)))
            : null;
        const filtered = records.filter(record =>
            (!term || `${record.full_name} ${record.admission_number}`.toLocaleLowerCase().includes(term)) &&
            (!selectedStatus || record.status === selectedStatus) &&
            (!selectedClass || String(record.class_id) === selectedClass) &&
            (!selectedSection || String(record.section_id) === selectedSection) &&
            (!subjectSections || subjectSections.has(String(record.section_id)))
        );
        rows.replaceChildren();
        filtered.forEach(record => {
            const row = document.createElement("tr");
            row.className = "transition-colors hover:bg-gray-50/80";
            [
                [record.admission_number, "font-semibold text-bmjs-maroon"],
                [record.full_name, "font-semibold text-bmjs-text"],
                [record.class_name, "text-gray-600"],
                [record.section_name, "text-gray-600"],
                [statusNames[record.status] || record.status, "text-gray-600"]
            ].forEach(([value, style]) => {
                const cell = document.createElement("td");
                cell.className = `px-5 py-4 ${style}`;
                cell.textContent = String(value ?? "");
                row.append(cell);
            });
            rows.append(row);
        });
        empty.classList.toggle("hidden", filtered.length > 0);
        count.textContent = `Showing ${filtered.length} of ${records.length} students`;
        total.textContent = String(filtered.length);
        enrolled.textContent = String(filtered.filter(record => record.status === "active").length);
    };

    const populateSections = () => {
        const previous = sectionFilter.value;
        const sections = [...new Map(assignmentContexts
            .filter(item => !classFilter.value || String(item.class_id) === classFilter.value)
            .map(item => [String(item.section_id), {
                id: String(item.section_id),
                name: sectionNames.get(String(item.section_id)) || `Section ${item.section_id}`
            }])).values()].sort((a, b) => a.name.localeCompare(b.name));
        sectionFilter.replaceChildren(new Option("All sections", ""));
        sections.forEach(item => sectionFilter.add(new Option(item.name, item.id)));
        if (sections.some(item => item.id === previous)) sectionFilter.value = previous;
        populateSubjects();
    };
    const populateSubjects = () => {
        const previous = subjectFilter.value;
        const subjects = [...new Map(assignmentContexts
            .filter(item => !classFilter.value || String(item.class_id) === classFilter.value)
            .filter(item => !sectionFilter.value || String(item.section_id) === sectionFilter.value)
            .map(item => [String(item.subject_id), {
                id: String(item.subject_id),
                name: subjectNames.get(String(item.subject_id)) || `Subject ${item.subject_id}`
            }])).values()].sort((a, b) => a.name.localeCompare(b.name));
        subjectFilter.replaceChildren(new Option("All subjects", ""));
        subjects.forEach(item => subjectFilter.add(new Option(item.name, item.id)));
        if (subjects.some(item => item.id === previous)) subjectFilter.value = previous;
    };
    const load = async () => {
        try {
            const [studentsResponse, bootstrapResponse] = await Promise.all([
                fetch("api.php?path=students", {
                    credentials: "same-origin",
                    cache: "no-store",
                    headers: { Accept: "application/json" }
                }),
                fetch("api.php?path=bootstrap", {
                    credentials: "same-origin",
                    cache: "no-store",
                    headers: { Accept: "application/json" }
                })
            ]);
            const [data, bootstrap] = await Promise.all([studentsResponse.json(), bootstrapResponse.json()]);
            if (!studentsResponse.ok) throw new Error(data.error || `Student records could not be loaded (${studentsResponse.status}).`);
            if (!bootstrapResponse.ok) throw new Error(bootstrap.error || `Teacher assignments could not be loaded (${bootstrapResponse.status}).`);
            if (!Array.isArray(data.students) || !Array.isArray(bootstrap.assignments) ||
                !Array.isArray(bootstrap.classes) || !Array.isArray(bootstrap.sections) ||
                !Array.isArray(bootstrap.subjects)) {
                throw new Error("The student or assignment API returned invalid data.");
            }
            if (bootstrap.user?.role !== "teacher") {
                throw new Error("Student records are available to teacher accounts only.");
            }
            assignmentContexts = bootstrap.assignments.filter(item =>
                String(item.teacher_id) === String(bootstrap.user.id)
            );
            const assignedSections = new Set(assignmentContexts.map(item => String(item.section_id)));
            records = data.students.filter(record => assignedSections.has(String(record.section_id)));
            classNames = new Map(bootstrap.classes.map(item => [String(item.id), item.name]));
            sectionNames = new Map(bootstrap.sections.map(item => [String(item.id), item.name]));
            subjectNames = new Map(bootstrap.subjects.map(item => [String(item.id), item.name]));
            const classes = [...new Map(assignmentContexts.map(item => [String(item.class_id), {
                id: String(item.class_id),
                name: classNames.get(String(item.class_id)) || `Class ${item.class_id}`
            }])).values()].sort((a, b) => a.name.localeCompare(b.name));
            if (!classes.length) classFilter.options[0].textContent = "No assigned classes";
            classes.forEach(item => classFilter.add(new Option(item.name, item.id)));
            populateSections();
            [...new Set(records.map(record => record.status))].sort().forEach(value => {
                status.add(new Option(statusNames[value] || value, value));
            });
            render();
        } catch (failure) {
            showError(failure.message || "Student records could not be loaded.");
            count.textContent = "Records unavailable";
            total.textContent = "—";
            enrolled.textContent = "—";
        }
    };

    search.addEventListener("input", render);
    status.addEventListener("change", render);
    classFilter.addEventListener("change", () => {
        sectionFilter.value = "";
        populateSections();
        render();
    });
    sectionFilter.addEventListener("change", () => {
        subjectFilter.value = "";
        populateSubjects();
        render();
    });
    subjectFilter.addEventListener("change", render);
    load();
})();
