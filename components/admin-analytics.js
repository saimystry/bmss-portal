(() => {
    const byId = id => document.getElementById(id);
    const analyticsKind = document.body.dataset.analyticsKind;
    if (!["teacher", "student"].includes(analyticsKind)) {
        throw new Error("The analytics page type is not configured.");
    }
    const refs = {
        year: byId("academic-year-select"),
        class: byId("class-select"),
        section: byId("section-select"),
        assessment: byId("assessment-select"),
        status: byId("loading-status"),
        page: byId("analytics-page"),
        search: byId(analyticsKind === "teacher" ? "teacher-search" : "student-search")
    };
    let data;
    let loadSequence = 0;
    let selectedPersonId = null;
    const option = (value, label) => {
        const item = document.createElement("option");
        item.value = String(value);
        item.textContent = label;
        return item;
    };
    const addCell = (row, value, className = "px-5 py-4") => {
        const cell = document.createElement("td");
        cell.className = className;
        cell.textContent = String(value ?? "");
        row.append(cell);
        return cell;
    };
    const asNumber = value => {
        const number = Number(value);
        return Number.isFinite(number) ? number : 0;
    };
    const personKey = value => String(value ?? "");
    const assessmentKey = row => `${row.class_id}:${row.assessment_key}`;
    const showError = message => {
        const error = byId("page-error");
        error.textContent = message;
        error.classList.remove("hidden");
        refs.status.classList.add("hidden");
    };
    const statusMessage = (message, state = "loading") => {
        refs.status.textContent = message;
        refs.status.className = state === "loading"
            ? "mb-5 rounded-2xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900"
            : "mb-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900";
    };
    const request = async () => {
        const params = new URLSearchParams();
        if (refs.year.value) params.set("academic_year_id", refs.year.value);
        if (refs.class.value) params.set("class_id", refs.class.value);
        if (refs.section.value) params.set("section_id", refs.section.value);
        const response = await fetch(`api.php?path=admin/analytics&${params.toString()}`, {
            credentials: "same-origin",
            headers: { Accept: "application/json" }
        });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.error || `Analytics could not be loaded (${response.status}).`);
        if (!Array.isArray(payload.academic_years) || !Array.isArray(payload.classes) ||
            !Array.isArray(payload.sections) || !Array.isArray(payload.teachers) ||
            !Array.isArray(payload.students) || !Array.isArray(payload.results) ||
            !Array.isArray(payload.grading_scale)) {
            throw new Error("The analytics API returned invalid data.");
        }
        return payload;
    };
    const fillYears = payload => {
        const selected = refs.year.value || String(payload.selected_academic_year?.id || payload.active_academic_year?.id || "");
        refs.year.replaceChildren(option("", "Select an academic year"));
        payload.academic_years.forEach(year => refs.year.append(option(year.id, year.name)));
        if (selected) refs.year.value = selected;
    };
    const fillClasses = payload => {
        const selected = refs.class.value;
        refs.class.replaceChildren(option("", "All classes"));
        payload.classes.forEach(item => refs.class.append(option(item.id, item.name)));
        if (selected && [...refs.class.options].some(item => item.value === selected)) refs.class.value = selected;
    };
    const fillSections = payload => {
        const selected = refs.section.value;
        refs.section.replaceChildren(option("", "All sections"));
        payload.sections.filter(item => !refs.class.value || String(item.class_id) === refs.class.value)
            .forEach(item => refs.section.append(option(item.id, item.name)));
        if (selected && [...refs.section.options].some(item => item.value === selected)) refs.section.value = selected;
        else refs.section.value = "";
    };
    let normalizedPayload = null;
    let normalizedRows = [];
    const normalizedResults = () => {
        if (normalizedPayload !== data) {
            normalizedRows = data.results.map(row => window.BmssAcademicResults.numericOutcome(row, data.grading_scale)).filter(Boolean);
            normalizedPayload = data;
        }
        return normalizedRows;
    };
    const selectedOutcomes = () => {
        const assessmentId = refs.assessment.value;
        return normalizedResults().filter(row => !assessmentId || assessmentKey(row) === assessmentId);
    };
    const summarize = rows => ({
        resultCount: rows.length,
        average: rows.length ? rows.reduce((sum, row) => sum + row.percentage, 0) / rows.length : null,
        passRate: rows.length ? rows.filter(row => row.passing).length / rows.length * 100 : null,
        students: new Set(rows.map(row => personKey(row.student_id))).size,
        subjects: new Set(rows.map(row => personKey(row.subject_id))).size,
        classes: new Set(rows.map(row => personKey(row.class_id))).size
    });
    const formatPercent = value => value === null || !Number.isFinite(value) ? "-" : `${value.toFixed(1)}%`;
    const gradeFor = percentage => data.grading_scale.find(band => percentage >= asNumber(band.minimum_percentage))?.grade_label || "Ungraded";
    const setStat = (id, value) => { byId(id).textContent = value; };
    const personRows = (kind, outcomes) => {
        const search = refs.search.value.trim().toLocaleLowerCase();
        const source = kind === "teacher" ? data.teachers : data.students;
        const rowsByPerson = new Map();
        outcomes.forEach(row => {
            const id = personKey(kind === "teacher" ? row.teacher_id : row.student_id);
            if (!rowsByPerson.has(id)) rowsByPerson.set(id, []);
            rowsByPerson.get(id).push(row);
        });
        const merged = new Map(source.map(person => [personKey(person.id), {
            ...person,
            outcomes: rowsByPerson.get(personKey(person.id)) || []
        }]));
        outcomes.forEach(row => {
            const id = personKey(kind === "teacher" ? row.teacher_id : row.student_id);
            if (merged.has(id)) return;
            merged.set(id, {
                id,
                display_name: kind === "teacher" ? row.teacher_name : row.full_name,
                full_name: row.full_name,
                admission_number: row.admission_number,
                class_name: row.class_name,
                section_name: row.section_name,
                outcomes: rowsByPerson.get(id) || []
            });
        });
        let people = [...merged.values()];
        if (kind === "teacher" && (refs.class.value || refs.section.value)) {
            people = people.filter(person => asNumber(person.assignment_count) > 0 || person.outcomes.length > 0);
        }
        if (selectedPersonId !== null) people = people.filter(person => personKey(person.id) === selectedPersonId);
        if (search) {
            people = people.filter(person => {
                const label = kind === "teacher"
                    ? `${person.display_name || ""} ${person.username || ""} ${person.employee_number || ""}`
                    : `${person.full_name} ${person.admission_number}`;
                return search.split(/\s+/).every(term => String(label || "").toLocaleLowerCase().includes(term));
            });
        }
        return people.sort((a, b) => {
            const left = kind === "teacher" ? a.display_name : a.full_name;
            const right = kind === "teacher" ? b.display_name : b.full_name;
            return String(left || "").localeCompare(String(right || ""));
        });
    };
    const populateAssessments = () => {
        const previous = refs.assessment.value;
        const unique = new Map();
        normalizedResults().forEach(row => unique.set(assessmentKey(row), {
            id: assessmentKey(row),
            name: row.assessment_name,
            type: row.assessment_type,
            className: row.class_name,
            order: row.assessment_order
        }));
        const assessments = [...unique.values()].sort((a, b) =>
            String(a.className || "").localeCompare(String(b.className || ""), undefined, { numeric: true }) ||
            asNumber(a.order) - asNumber(b.order) || String(a.name).localeCompare(String(b.name), undefined, { numeric: true })
        );
        refs.assessment.replaceChildren(option("", "All assessments"));
        assessments.forEach(item => refs.assessment.append(option(item.id, `${item.name}${item.className ? ` · ${item.className}` : ""}`)));
        if (previous && [...refs.assessment.options].some(item => item.value === previous)) refs.assessment.value = previous;
    };
    const compareCheckpoints = (before, after) => {
        const index = rows => {
            const values = new Map();
            rows.forEach(row => {
                const key = JSON.stringify([row.class_id, row.subject_id, row.student_id,
                    ...(analyticsKind === "teacher" ? [row.section_id, row.teacher_id] : [])].map(personKey));
                // Ambiguous duplicate outcomes must not become a made-up comparison.
                values.set(key, values.has(key) ? null : row.percentage);
            });
            return values;
        };
        const previous = index(before), current = index(after);
        const changes = [];
        current.forEach((value, key) => {
            if (value !== null && previous.has(key) && previous.get(key) !== null) changes.push(value - previous.get(key));
        });
        return { count: changes.length, change: changes.length ? changes.reduce((sum, change) => sum + change, 0) / changes.length : null };
    };
    const checkpointSeries = rows => {
        const groups = new Map();
        rows.filter(row => row.assessment_type === "checkpoint").forEach(row => {
            const key = assessmentKey(row);
            if (!groups.has(key)) groups.set(key, { key, classId: row.class_id, className: row.class_name,
                classOrder: asNumber(row.class_order), name: row.assessment_name, order: asNumber(row.assessment_order),
                version: asNumber(row.structure_version_number), rows: [] });
            const group = groups.get(key);
            if (asNumber(row.structure_version_number) > group.version) {
                group.name = row.assessment_name; group.order = asNumber(row.assessment_order); group.version = asNumber(row.structure_version_number);
            }
            group.rows.push(row);
        });
        const points = [...groups.values()].sort((a, b) => a.classOrder - b.classOrder ||
            String(a.className).localeCompare(String(b.className), undefined, { numeric: true }) ||
            String(a.classId).localeCompare(String(b.classId), undefined, { numeric: true }) || a.order - b.order ||
            String(a.name).localeCompare(String(b.name), undefined, { numeric: true }));
        const previous = new Map();
        return points.map(point => {
            const prior = previous.get(personKey(point.classId));
            previous.set(personKey(point.classId), point);
            return { ...point, ...summarize(point.rows), previousName: prior?.name,
                comparison: prior ? compareCheckpoints(prior.rows, point.rows) : { count: 0, change: null } };
        });
    };
    const checkpointSummary = points => {
        const classes = new Map();
        points.forEach(point => {
            const key = personKey(point.classId);
            if (!classes.has(key)) classes.set(key, []);
            classes.get(key).push(point);
        });
        const first = [], latest = [];
        let count = 0, totalChange = 0;
        classes.forEach(items => {
            first.push(...items[0].rows); latest.push(...items[items.length - 1].rows);
            if (items.length < 2) return;
            const comparison = compareCheckpoints(items[0].rows, items[items.length - 1].rows);
            count += comparison.count; totalChange += (comparison.change || 0) * comparison.count;
        });
        return { first: summarize(first).average, latest: summarize(latest).average,
            count, change: count ? totalChange / count : null };
    };
    const formatChange = value => {
        if (value === null) return "—";
        const rounded = Math.abs(value) < 0.05 ? 0 : value;
        return `${rounded > 0 ? "+" : ""}${rounded.toFixed(1)} pp`;
    };
    const changeCell = (row, comparison) => {
        const cell = addCell(row, formatChange(comparison.change), "px-5 py-4 text-center font-bold");
        cell.title = comparison.count ? `${comparison.count} matching student/subject results; pp = percentage points.` : "At least two checkpoints with comparable results are needed.";
        return cell;
    };
    const renderCheckpointChart = points => {
        const container = byId("checkpoint-chart"); container.replaceChildren();
        const classes = new Map();
        points.forEach(point => {
            const key = personKey(point.classId);
            if (!classes.has(key)) classes.set(key, []);
            classes.get(key).push(point);
        });
        const ns = "http://www.w3.org/2000/svg";
        const svgElement = (tag, attributes, text) => {
            const node = document.createElementNS(ns, tag);
            Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, String(value)));
            if (text !== undefined) node.textContent = text;
            return node;
        };
        classes.forEach(items => {
            const title = document.createElement("h3"); title.className = "mb-2 mt-4 text-sm font-semibold";
            title.textContent = items[0].className; container.append(title);
            const scroll = document.createElement("div"); scroll.className = "overflow-x-auto";
            const width = Math.max(760, items.length * 125), height = 230;
            const chart = svgElement("svg", { viewBox: `0 0 ${width} ${height}`, role: "img", "aria-label": `${items[0].className} checkpoint average trend. Exact values are in the table below.` });
            chart.style.width = "100%"; chart.style.minWidth = `${width}px`;
            const x = index => items.length === 1 ? width / 2 : 85 + index * (width - 170) / (items.length - 1);
            const y = value => 175 - value * 1.5;
            [0, 25, 50, 75, 100].forEach(value => {
                chart.append(svgElement("line", { x1: 44, x2: width - 20, y1: y(value), y2: y(value), stroke: "#e7e5e4" }),
                    svgElement("text", { x: 37, y: y(value) + 4, "text-anchor": "end", "font-size": 11, fill: "#665f76" }, `${value}%`));
            });
            chart.append(svgElement("polyline", { points: items.map((point, index) => `${x(index)},${y(point.average)}`).join(" "), fill: "none", stroke: "#49346b", "stroke-width": 3 }));
            items.forEach((point, index) => {
                const dot = svgElement("circle", { cx: x(index), cy: y(point.average), r: 5, fill: "#49346b" });
                dot.append(svgElement("title", {}, `${point.name}: ${formatPercent(point.average)}; ${point.resultCount} approved results`));
                chart.append(dot, svgElement("text", { x: x(index), y: Math.max(12, y(point.average) - 11), "text-anchor": "middle", "font-size": 12, fill: "#49346b" }, formatPercent(point.average)),
                    svgElement("text", { x: x(index), y: 202, "text-anchor": "middle", "font-size": 11, fill: "#665f76" }, String(point.name).length > 19 ? `${String(point.name).slice(0, 18)}…` : point.name));
            });
            scroll.append(chart); container.append(scroll);
        });
    };
    const renderCheckpointTrend = people => {
        const points = checkpointSeries(people.flatMap(person => person.outcomes));
        const summary = checkpointSummary(points);
        byId("checkpoint-first").textContent = formatPercent(summary.first);
        byId("checkpoint-latest").textContent = formatPercent(summary.latest);
        byId("checkpoint-change").textContent = formatChange(summary.change);
        byId("checkpoint-pairs").textContent = String(summary.count);
        byId("checkpoint-empty").classList.toggle("hidden", points.length > 0);
        byId("checkpoint-content").classList.toggle("hidden", points.length === 0);
        byId("checkpoint-person").textContent = people.length === 1
            ? `${analyticsKind === "teacher" ? people[0].display_name : people[0].full_name} · checkpoint history`
            : refs.search.value.trim() ? `${people.length} matching ${analyticsKind === "teacher" ? "teachers" : "students"} · checkpoint history` : "Everyone in the selected class / section filters";
        const body = byId("checkpoint-rows"); body.replaceChildren();
        points.forEach(point => {
            const row = document.createElement("tr");
            addCell(row, point.className); addCell(row, point.name);
            addCell(row, point.resultCount, "px-5 py-4 text-center");
            addCell(row, formatPercent(point.average), "px-5 py-4 text-center font-bold");
            addCell(row, formatPercent(point.passRate), "px-5 py-4 text-center");
            const cell = changeCell(row, point.comparison);
            if (point.previousName) cell.title += ` Compared with ${point.previousName}.`;
            addCell(row, point.comparison.count, "px-5 py-4 text-center"); body.append(row);
        });
        renderCheckpointChart(points);
    };
    const additionalProgress = people => {
        const selected = new Set(people.map(person => personKey(person.id)));
        const belongs = row => selected.has(personKey(analyticsKind === "teacher" ? row.teacher_id : row.student_id));
        const rows = normalizedResults().filter(row => belongs(row) && row.assessment_type === "checkpoint");
        const groups = new Map();
        rows.forEach(row => { const key = `${row.class_id}:${row.subject_id}`; if (!groups.has(key)) groups.set(key, []); groups.get(key).push(row); });
        const summary = [...groups.values()].map(items => {
            const series = checkpointSeries(items), result = checkpointSummary(series);
            return { className: items[0].class_name, subject: items[0].subject_name, checkpoints: series.length,
                first: result.first, latest: result.latest, change: result.change, pairs: result.count };
        }).sort((a, b) => String(a.className).localeCompare(String(b.className), undefined, { numeric: true }) || String(a.subject).localeCompare(String(b.subject)));
        const grades = (data.grade_results || []).filter(row => belongs(row) && row.assessment_type === "checkpoint" && row.grade && !["new_student", "exempt"].includes(row.exam_attendance))
            .sort((a, b) => asNumber(a.class_order) - asNumber(b.class_order) || String(a.subject_name).localeCompare(String(b.subject_name)) || asNumber(a.assessment_order) - asNumber(b.assessment_order) || String(a.full_name).localeCompare(String(b.full_name)));
        const table = (id, headings, records) => {
            const container = byId(id); if (!container) return;
            container.replaceChildren();
            if (!records.length) { const empty = document.createElement("p"); empty.className = "ops-note"; empty.textContent = "No approved results match the selected people and filters."; container.append(empty); return; }
            const table = document.createElement("table"); table.className = "ops-table";
            const header = document.createElement("thead"), heading = document.createElement("tr");
            headings.forEach(label => { const cell = document.createElement("th"); cell.textContent = label; heading.append(cell); }); header.append(heading);
            const body = document.createElement("tbody"); records.forEach(values => { const row = document.createElement("tr"); values.forEach(value => addCell(row, value)); body.append(row); }); table.append(header, body); container.append(table);
        };
        table("subject-progress-rows", ["Class", "Subject", "Checkpoints", "First average", "Latest average", "Matched change", "Pairs"], summary.map(s => [s.className, s.subject, s.checkpoints, formatPercent(s.first), formatPercent(s.latest), formatChange(s.change), s.pairs]));
        table("grade-progress-rows", ["Student", "Admission", "Class / section", "Subject", "Checkpoint", "Grade"], grades.map(row => [row.full_name, row.admission_number, `${row.class_name} / ${row.section_name}`, row.subject_name, row.assessment_name, row.grade]));
        return { summary, grades };
    };
    const exportAnalytics = async () => {
        if (!data) return;
        if (!window.ExcelJS) throw new Error("Excel export is unavailable. Refresh the page.");
        const people = personRows(analyticsKind, selectedOutcomes());
        const historyPeople = personRows(analyticsKind, normalizedResults());
        const workbook = new ExcelJS.Workbook(); workbook.creator = "Benchmark School System, Westridge Campus"; workbook.created = new Date();
        const scope = workbook.addWorksheet("Filters");
        const label = select => select.options?.[select.selectedIndex]?.textContent || select.value || "All";
        scope.addRows([["Exported", new Date().toISOString()], ["Analysis", analyticsKind], ["Year", label(refs.year)], ["Class", label(refs.class)], ["Section", label(refs.section)], ["Snapshot assessment", label(refs.assessment)], ["Person search", refs.search.value], ["Trend scope", "All available checkpoints in year/class/section/person filters"], ["Change units", "Percentage points, matching student/subject results"]]);
        const overview = workbook.addWorksheet("People"); overview.addRow(["ID", "Name", "Admission or employee number", "Approved results", "Average %", "Pass rate %"]);
        people.forEach(person => { const sum = summarize(person.outcomes); overview.addRow([String(person.id), analyticsKind === "teacher" ? person.display_name : person.full_name, person.admission_number || person.employee_number || person.username || "", sum.resultCount, sum.average, sum.passRate]); });
        const checkpoints = workbook.addWorksheet("Checkpoints"); checkpoints.addRow(["Class", "Checkpoint", "Results", "Average %", "Pass rate %", "Matched change pp", "Matched pairs"]);
        checkpointSeries(historyPeople.flatMap(person => person.outcomes)).forEach(point => checkpoints.addRow([point.className, point.name, point.resultCount, point.average, point.passRate, point.comparison.change, point.comparison.count]));
        const progress = additionalProgress(historyPeople);
        const subjects = workbook.addWorksheet("Subject progress"); subjects.addRow(["Class", "Subject", "Checkpoints", "First average %", "Latest average %", "Matched change pp", "Pairs"]); progress.summary.forEach(s => subjects.addRow([s.className, s.subject, s.checkpoints, s.first, s.latest, s.change, s.pairs]));
        const grades = workbook.addWorksheet("Grade history"); grades.addRow(["Student ID", "Name", "Admission", "Class", "Section", "Subject", "Checkpoint", "Grade"]); progress.grades.forEach(row => grades.addRow([String(row.student_id), row.full_name, row.admission_number, row.class_name, row.section_name, row.subject_name, row.assessment_name, row.grade]));
        workbook.worksheets.forEach(sheet => { sheet.views = [{ state: "frozen", ySplit: 1 }]; sheet.getRow(1).font = { bold: true }; sheet.columns.forEach(column => { column.width = 24; }); });
        const bytes = await workbook.xlsx.writeBuffer(); const url = URL.createObjectURL(new Blob([bytes], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" })); const link = document.createElement("a"); link.href = url; link.download = `${analyticsKind}-performance-${new Date().toISOString().slice(0, 10)}.xlsx`; link.click(); setTimeout(() => URL.revokeObjectURL(url), 1000);
    };
    const renderDistribution = (containerId, rows) => {
        const container = byId(containerId);
        container.replaceChildren();
        if (!rows.length) {
            const empty = document.createElement("p");
            empty.className = "text-sm text-bmjs-muted";
            empty.textContent = "No approved numeric results are available for this selection.";
            container.append(empty);
            return;
        }
        const gradeCounts = new Map(data.grading_scale.map(band => [String(band.grade_label), 0]));
        rows.forEach(row => gradeCounts.set(row.grade, (gradeCounts.get(row.grade) || 0) + 1));
        [...gradeCounts].forEach(([grade, count]) => {
            const line = document.createElement("div");
            line.className = "grid grid-cols-[54px_1fr_44px] items-center gap-3 text-sm";
            const label = document.createElement("span");
            label.className = "text-xs font-semibold text-bmjs-muted";
            label.textContent = grade;
            const track = document.createElement("div");
            track.className = "h-2.5 overflow-hidden rounded-full bg-gray-100";
            const bar = document.createElement("div");
            bar.className = "h-full rounded-full bg-bmjs-maroon";
            bar.style.width = `${count / rows.length * 100}%`;
            track.append(bar);
            const value = document.createElement("span");
            value.className = "text-right text-xs font-bold";
            value.textContent = `${count} (${Math.round(count / rows.length * 100)}%)`;
            line.append(label, track, value);
            container.append(line);
        });
    };
    const groupBy = (rows, keyFn, labelFn) => {
        const groups = new Map();
        rows.forEach(row => {
            const key = keyFn(row);
            if (!groups.has(key)) groups.set(key, { label: labelFn(row), rows: [] });
            groups.get(key).rows.push(row);
        });
        return [...groups.values()].map(group => ({ ...group, ...summarize(group.rows) }))
            .sort((a, b) => String(a.label).localeCompare(String(b.label)));
    };
    const renderSubjects = (containerId, rows) => {
        const container = byId(containerId);
        container.replaceChildren();
        const groups = groupBy(rows, row => String(row.subject_id), row => row.subject_name);
        if (!groups.length) {
            const empty = document.createElement("p");
            empty.className = "text-sm text-bmjs-muted";
            empty.textContent = "No subject results are available.";
            container.append(empty);
            return;
        }
        groups.forEach(group => {
            const line = document.createElement("div");
            line.className = "space-y-1.5";
            const heading = document.createElement("div");
            heading.className = "flex items-center justify-between gap-3 text-sm";
            const name = document.createElement("span");
            name.className = "font-semibold";
            name.textContent = group.label || "Unnamed subject";
            const value = document.createElement("span");
            value.className = "text-xs font-bold text-bmjs-maroon";
            value.textContent = `${formatPercent(group.average)} · ${group.resultCount} results`;
            heading.append(name, value);
            const track = document.createElement("div");
            track.className = "h-2 overflow-hidden rounded-full bg-gray-100";
            const bar = document.createElement("div");
            bar.className = "h-full rounded-full bg-bmjs-maroon";
            bar.style.width = `${Math.max(0, Math.min(100, group.average || 0))}%`;
            track.append(bar);
            line.append(heading, track);
            container.append(line);
        });
    };
    const renderTeacherTable = (people, allTeachers, trends) => {
        const body = byId("teacher-rows");
        body.replaceChildren();
        byId("teacher-table-meta").textContent = `Showing ${people.length} of ${allTeachers} teachers`;
        byId("no-teachers").classList.toggle("hidden", people.length > 0);
        people.forEach(person => {
            const summary = summarize(person.outcomes);
            const row = document.createElement("tr");
            row.className = "hover:bg-gray-50/70";
            const name = addCell(row, "", "px-5 py-4 font-semibold");
            const button = document.createElement("button");
            button.type = "button";
            button.className = "text-left text-bmjs-maroon hover:underline";
            button.textContent = `${person.display_name || "Unknown teacher"}${Number(person.is_active) === 0 ? " (inactive)" : ""}`;
            button.addEventListener("click", () => {
                refs.search.value = person.display_name || "";
                selectedPersonId = personKey(person.id);
                render();
            });
            name.append(button);
            if (person.username || person.employee_number) {
                const identity = document.createElement("p"); identity.className = "mt-1 text-xs text-bmjs-muted";
                identity.textContent = [person.username, person.employee_number].filter(Boolean).join(" · "); name.append(identity);
            }
            addCell(row, person.assignment_count ?? 0, "px-5 py-4 text-center");
            addCell(row, summary.students, "px-5 py-4 text-center");
            addCell(row, summary.resultCount, "px-5 py-4 text-center");
            addCell(row, formatPercent(summary.average), "px-5 py-4 text-center font-bold");
            addCell(row, formatPercent(summary.passRate), "px-5 py-4 text-center font-bold");
            changeCell(row, trends.get(personKey(person.id)) || { count: 0, change: null });
            body.append(row);
        });
    };
    const renderStudentTable = (people, allStudents, trends) => {
        const body = byId("student-rows");
        body.replaceChildren();
        byId("student-table-meta").textContent = `Showing ${people.length} of ${allStudents} students`;
        byId("no-students").classList.toggle("hidden", people.length > 0);
        people.forEach(person => {
            const summary = summarize(person.outcomes);
            const row = document.createElement("tr");
            row.className = "hover:bg-gray-50/70";
            const admission = addCell(row, person.admission_number || "-", "px-5 py-4");
            admission.classList.add("text-xs", "text-bmjs-muted");
            const name = addCell(row, "", "px-5 py-4 font-semibold");
            const button = document.createElement("button");
            button.type = "button";
            button.className = "text-left text-bmjs-maroon hover:underline";
            button.textContent = person.full_name || "Unknown student";
            button.addEventListener("click", () => {
                refs.search.value = person.full_name || "";
                selectedPersonId = personKey(person.id);
                render();
            });
            name.append(button);
            addCell(row, `${person.class_name || "-"} / ${person.section_name || "-"}`);
            addCell(row, summary.resultCount, "px-5 py-4 text-center");
            addCell(row, formatPercent(summary.average), "px-5 py-4 text-center font-bold");
            addCell(row, formatPercent(summary.passRate), "px-5 py-4 text-center font-bold");
            changeCell(row, trends.get(personKey(person.id)) || { count: 0, change: null });
            body.append(row);
        });
    };
    const renderTeacherDetail = people => {
        const section = byId("teacher-detail");
        const search = refs.search.value.trim();
        const person = people.length === 1 && search ? people[0] : null;
        section.classList.toggle("hidden", !person);
        if (!person) return;
        byId("teacher-detail-title").textContent = `${person.display_name} · Class and subject breakdown`;
        byId("teacher-detail-meta").textContent = `${person.outcomes.length} approved numeric student results in the selected filters.`;
        const body = byId("teacher-detail-rows");
        body.replaceChildren();
        const groups = groupBy(
            person.outcomes,
            row => `${row.class_id}|${row.section_id}|${row.subject_id}`,
            row => `${row.class_name} / ${row.section_name} / ${row.subject_name}`
        );
        groups.forEach(group => {
            const row = document.createElement("tr");
            addCell(row, `${group.rows[0].class_name} / ${group.rows[0].section_name}`);
            addCell(row, group.rows[0].subject_name);
            addCell(row, group.resultCount, "px-5 py-4 text-center");
            addCell(row, formatPercent(group.average), "px-5 py-4 text-center font-bold");
            addCell(row, formatPercent(group.passRate), "px-5 py-4 text-center font-bold");
            body.append(row);
        });
    };
    const renderStudentDetail = people => {
        const section = byId("student-detail");
        const search = refs.search.value.trim();
        const person = people.length === 1 && search ? people[0] : null;
        section.classList.toggle("hidden", !person);
        if (!person) return;
        byId("student-detail-title").textContent = `${person.full_name} · Assessment history`;
        byId("student-detail-meta").textContent = `${person.outcomes.length} approved numeric results in the selected filters.`;
        const body = byId("student-detail-rows");
        body.replaceChildren();
        [...person.outcomes].sort((a, b) =>
            asNumber(a.assessment_order) - asNumber(b.assessment_order) ||
            String(a.assessment_name).localeCompare(String(b.assessment_name), undefined, { numeric: true }) ||
            String(a.subject_name).localeCompare(String(b.subject_name))
        ).forEach(result => {
            const row = document.createElement("tr");
            addCell(row, result.assessment_name);
            addCell(row, result.subject_name);
            addCell(row, result.teacher_name);
            addCell(row, `${Number(result.score).toFixed(1)} / ${Number(result.maximum).toFixed(1)}`, "px-5 py-4 text-center");
            addCell(row, formatPercent(result.percentage), "px-5 py-4 text-center font-bold");
            addCell(row, result.grade, "px-5 py-4 text-center");
            body.append(row);
        });
    };
    const render = () => {
        if (!data) return;
        const allOutcomes = normalizedResults();
        const outcomes = allOutcomes.filter(row => !refs.assessment.value || assessmentKey(row) === refs.assessment.value);
        const kind = analyticsKind;
        const people = personRows(kind, outcomes);
        const trendPeople = personRows(kind, allOutcomes);
        const trends = new Map(trendPeople.map(person => [personKey(person.id), checkpointSummary(checkpointSeries(person.outcomes))]));
        const summary = summarize(people.flatMap(person => person.outcomes));
        const prefix = kind === "teacher" ? "teacher" : "student";
        setStat(`${prefix}-scope-count`, String(people.length));
        setStat(`${prefix}-result-count`, String(summary.resultCount));
        setStat(`${prefix}-average`, formatPercent(summary.average));
        setStat(`${prefix}-pass-rate`, formatPercent(summary.passRate));
        renderDistribution(`${prefix}-score-distribution`, summary.resultCount ? people.flatMap(person => person.outcomes) : []);
        renderSubjects(`${prefix}-subject-summary`, people.flatMap(person => person.outcomes));
        renderCheckpointTrend(trendPeople);
        additionalProgress(trendPeople);
        byId("clear-person-filter").disabled = !refs.search.value && selectedPersonId === null;
        if (kind === "teacher") {
            renderTeacherTable(people, data.teachers.length, trends);
            renderTeacherDetail(people);
        } else {
            renderStudentTable(people, data.students.length, trends);
            renderStudentDetail(people);
        }
        const yearName = data.selected_academic_year?.name || "selected academic year";
        byId("year-badge").textContent = yearName;
        byId("data-note").textContent = "Only approved numeric subject results are included; grade-only subjects, exempt assessments and New student records are excluded. Averages treat each student/subject result equally and respect individual eligible marks. Checkpoint trends use all available checkpoints in the year/class/section/person filters, independently of the Assessment filter. Changes are observed student outcomes, not a measure of teacher causation.";
    };
    const load = async ({ resetSection = false } = {}) => {
        const sequence = ++loadSequence;
        byId("page-error").classList.add("hidden");
        refs.page.classList.add("hidden");
        statusMessage("Loading approved performance data...");
        try {
            if (resetSection) refs.section.value = "";
            const payload = await request();
            if (sequence !== loadSequence) return;
            if (!payload.academic_years.length) {
                data = null;
                normalizedPayload = null;
                normalizedRows = [];
                statusMessage("No academic years are configured yet.", "empty");
                return;
            }
            data = payload;
            fillYears(payload);
            fillClasses(payload);
            fillSections(payload);
            populateAssessments();
            const selectedYear = payload.academic_years.find(year => String(year.id) === refs.year.value);
            data.selected_academic_year = selectedYear || payload.selected_academic_year;
            refs.page.classList.remove("hidden");
            refs.status.classList.add("hidden");
            render();
        } catch (error) {
            if (sequence === loadSequence) {
                showError(error instanceof Error ? error.message : "Analytics could not be loaded. Please try again.");
            }
        }
    };
    refs.year.addEventListener("change", () => {
        refs.class.value = "";
        refs.section.value = "";
        refs.assessment.value = "";
        load();
    });
    refs.class.addEventListener("change", () => {
        if (!data) return;
        fillSections(data);
        refs.section.value = "";
        refs.assessment.value = "";
        load();
    });
    refs.section.addEventListener("change", () => {
        refs.assessment.value = "";
        load();
    });
    refs.assessment.addEventListener("change", render);
    refs.search.addEventListener("input", () => { selectedPersonId = null; render(); });
    byId("clear-person-filter").addEventListener("click", () => { selectedPersonId = null; refs.search.value = ""; render(); });
    if (byId("export-analytics")) byId("export-analytics").addEventListener("click", () => exportAnalytics().catch(error => showError(error.message)));
    if (byId("print-analytics")) byId("print-analytics").addEventListener("click", () => window.print());
    load();
})();
