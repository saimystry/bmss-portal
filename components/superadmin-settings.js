(() => {
    const byId = id => document.getElementById(id);
    const confirmAssessmentAction = (title, message, buttonText) => new Promise(resolve => {
        const dialog = byId("assessment-action-dialog");
        byId("assessment-action-title").textContent = title;
        byId("assessment-action-message").textContent = message;
        byId("confirm-assessment-action").textContent = buttonText;
        dialog.returnValue = "";
        dialog.addEventListener("close", () => resolve(dialog.returnValue === "confirm"), { once: true });
        dialog.showModal();
    });
    const state = {
        catalog: null,
        year: null,
        classes: [],
        subjects: [],
        subjectConfigs: {},
        offerings: [],
        current: null,
        completed: [],
        history: [],
        removed: [],
        saving: false,
        version: 0
    };
    const escapeHtml = value => String(value).replace(/[&<>"']/g, character => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        "\"": "&quot;",
        "'": "&#39;"
    })[character]);
    const showError = message => {
        byId("page-error").textContent = message;
        byId("page-error").classList.remove("hidden");
        byId("notice").classList.add("hidden");
    };
    const showSuccess = message => {
        byId("page-error").classList.add("hidden");
        byId("notice").textContent = message;
        byId("notice").classList.remove("hidden");
    };
    const api = async (path, method = "GET", body = null) => {
        const headers = { Accept: "application/json" };
        if (body !== null) {
            const csrfResponse = await fetch("api.php?path=auth/csrf", {
                credentials: "same-origin",
                headers
            });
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
    const normalizedName = value => value.trim().toLocaleLowerCase();
    const catalogEntry = text => {
        const match = text.trim().match(/^#([0-9]+)\s+(.+)$/);
        return match ? { id: Number(match[1]), name: match[2].trim() } : { name: text.trim() };
    };
    const saveSubjectEditorState = () => {
        byId("subject-grading-config").querySelectorAll("[data-subject-config]").forEach(card => {
            const key = normalizedName(card.dataset.subjectName);
            state.subjectConfigs[key] = {
                grading_mode: card.querySelector("[data-grading-mode]").value,
                grade_options: card.querySelector("[data-grade-options]").value.split(/\r?\n|,/).map(value => value.trim()).filter(Boolean)
            };
        });
    };
    const renderSubjectConfigs = () => {
        saveSubjectEditorState();
        const container = byId("subject-grading-config");
        container.replaceChildren();
        const entries = byId("subject-catalog").value.split(/\r?\n/).map(name => name.trim()).filter(Boolean).map(catalogEntry);
        entries.forEach(({ id, name }) => {
            const existing = state.subjects.find(item => Number(item.id) === id);
            const config = state.subjectConfigs[normalizedName(name)] || state.subjectConfigs[normalizedName(existing?.name || "")] || { grading_mode: "marks", grade_options: [] };
            const card = document.createElement("fieldset");
            card.dataset.subjectConfig = "";
            card.dataset.subjectName = name;
            card.className = "rounded-xl border border-gray-200 p-4";
            const legend = document.createElement("legend");
            legend.className = "px-2 text-sm font-bold";
            legend.textContent = name;
            const modeLabel = document.createElement("label");
            modeLabel.className = "block text-xs font-semibold text-bmjs-muted";
            modeLabel.textContent = "Entry type";
            const mode = document.createElement("select");
            mode.dataset.gradingMode = "";
            mode.className = "mt-1 w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-normal text-bmjs-text";
            [["marks", "Numeric F.A. / S.A. marks"], ["grade", "Grade only"]].forEach(([value, label]) => {
                const option = document.createElement("option");
                option.value = value;
                option.textContent = label;
                mode.append(option);
            });
            mode.value = config.grading_mode;
            modeLabel.append(mode);
            const gradeLabel = document.createElement("label");
            gradeLabel.className = "mt-3 block text-xs font-semibold text-bmjs-muted";
            gradeLabel.textContent = "Allowed grades (one per line)";
            const grades = document.createElement("textarea");
            grades.rows = 3;
            grades.dataset.gradeOptions = "";
            grades.value = config.grade_options.join("\n");
            grades.placeholder = "Excellent\nGood\nSatisfactory\nNeeds Improvement";
            grades.className = "mt-1 w-full rounded-lg border border-gray-200 px-3 py-2 font-mono text-xs font-normal text-bmjs-text";
            gradeLabel.append(grades);
            const updateVisibility = () => {
                gradeLabel.classList.toggle("hidden", mode.value !== "grade");
                state.subjectConfigs[normalizedName(name)] = {
                    grading_mode: mode.value,
                    grade_options: grades.value.split(/\r?\n|,/).map(value => value.trim()).filter(Boolean)
                };
            };
            mode.addEventListener("change", updateVisibility);
            grades.addEventListener("input", updateVisibility);
            card.append(legend, modeLabel, gradeLabel);
            container.append(card);
            updateVisibility();
        });
    };

    const parseCatalogEditors = () => {
        saveSubjectEditorState();
        const oldClasses = state.classes;
        const classes = byId("class-catalog").value.split(/\r?\n/).map(line => line.trim()).filter(Boolean).map((line, index) => {
            const [rawName, rawSections = ""] = line.split("|");
            const entry = catalogEntry(rawName);
            const name = entry.name;
            const sections = rawSections.split(",").map(section => section.trim()).filter(Boolean).map(catalogEntry);
            if (!name) throw new Error(`Class row ${index + 1} needs a name.`);
            if (!sections.length) throw new Error(`${name} must include at least one section.`);
            if (new Set(sections.map(section => normalizedName(section.name))).size !== sections.length) throw new Error(`${name} contains a duplicate section.`);
            const existing = oldClasses.find(item => entry.id ? Number(item.id) === entry.id : normalizedName(item.name) === normalizedName(name));
            if (entry.id && !existing) throw new Error(`Unknown class ID #${entry.id}.`);
            return {
                ...(existing ? { id: Number(existing.id) } : {}),
                name,
                sort_order: index,
                sections
            };
        });
        if (new Set(classes.map(item => normalizedName(item.name))).size !== classes.length) {
            throw new Error("Class names must be unique.");
        }
        const entries = byId("subject-catalog").value.split(/\r?\n/).map(name => name.trim()).filter(Boolean).map(catalogEntry);
        const names = entries.map(entry => entry.name);
        if (new Set(names.map(normalizedName)).size !== names.length) throw new Error("Subject names must be unique.");
        const subjects = entries.map(({ id, name }) => {
            const existing = state.subjects.find(item => id ? Number(item.id) === id : normalizedName(item.name) === normalizedName(name));
            if (id && !existing) throw new Error(`Unknown subject ID #${id}.`);
            const config = state.subjectConfigs[normalizedName(name)] || state.subjectConfigs[normalizedName(existing?.name || "")] || {
                grading_mode: existing?.grading_mode || "marks",
                grade_options: existing?.grade_options || []
            };
            const gradeOptions = config.grade_options;
            if (config.grading_mode === "grade" && gradeOptions.length === 0) {
                throw new Error(`${name} is grade-only; add at least one allowed grade.`);
            }
            if (config.grading_mode === "marks" && gradeOptions.length) {
                throw new Error(`${name} uses numeric marks and cannot have grade-only options.`);
            }
            return {
                ...(existing ? { id: Number(existing.id) } : {}),
                name,
                category: existing?.category || "Core",
                grading_mode: config.grading_mode,
                grade_options: gradeOptions
            };
        });
        if (!classes.length) throw new Error("Add at least one class and section.");
        if (!subjects.length) throw new Error("Add at least one subject.");
        return { classes, subjects };
    };
    const catalogPayload = ({ classes, subjects }) => ({
        academic_year: {
            ...(state.year ? { id: Number(state.year.id) } : {}),
            name: byId("academic-year").value.trim(),
            status: "active",
            starts_on: state.year?.starts_on || null,
            ends_on: state.year?.ends_on || null
        },
        classes,
        subjects
    });
    const renderCatalog = () => {
        const target = byId("rollover-target");
        const previousTarget = target.value;
        const planned = state.catalog.academic_years.filter(year => year.status === "planned");
        target.replaceChildren(new Option("Choose a planned year", ""), ...planned.map(year => new Option(year.name, String(year.id))));
        if (planned.some(year => String(year.id) === previousTarget)) target.value = previousTarget;
        byId("academic-year").value = state.year?.name || "";
        byId("academic-year").readOnly = Boolean(state.year);
        byId("year-badge").textContent = state.year?.name || "No active academic year";
        byId("class-catalog").value = state.classes
            .filter(item => Number(item.is_active))
            .map(item => `#${item.id} ${item.name} | ${item.sections.filter(section => Number(section.is_active)).map(section => "#" + section.id + " " + section.name).join(", ")}`)
            .join("\n");
        byId("subject-catalog").value = state.subjects
            .filter(item => Number(item.is_active))
            .map(item => `#${item.id} ${item.name}`)
            .join("\n");
        const selector = byId("class-select");
        selector.replaceChildren();
        state.classes.filter(item => Number(item.is_active)).forEach(item => {
            const option = document.createElement("option");
            option.value = String(item.id);
            option.textContent = item.name;
            selector.append(option);
        });
    };
    const renderGradingScale = bands => {
        if (!Array.isArray(bands) || bands.length === 0) throw new Error("The numeric grading scale is missing.");
        byId("numeric-grading-scale").value = bands.map(band =>
            `${band.minimum_percentage} | ${band.grade_label} | ${band.is_passing ? "pass" : "fail"}`
        ).join("\n");
    };
    const reloadCatalog = async () => {
        const data = await api("school/catalog");
        if (!Array.isArray(data.grading_scale)) throw new Error("The numeric grading scale API returned invalid data.");
        state.catalog = data;
        state.year = data.active_academic_year;
        state.classes = data.classes || [];
        state.subjects = data.subjects || [];
        state.subjectConfigs = Object.fromEntries(state.subjects.map(subject => [
            normalizedName(subject.name),
            { grading_mode: subject.grading_mode || "marks", grade_options: subject.grade_options || [] }
        ]));
        state.offerings = data.offerings || [];
        renderCatalog();
        renderGradingScale(data.grading_scale);
        renderSubjectConfigs();
        renderOfferings();
        await loadStructure();
    };

    const renderOfferings = () => {
        const container = byId("offering-matrix");
        container.replaceChildren();
        const classes = state.classes.filter(item => Number(item.is_active));
        const subjects = state.subjects.filter(item => Number(item.is_active));
        if (!classes.length || !subjects.length) {
            const empty = document.createElement("p");
            empty.className = "rounded-xl bg-gray-50 p-4 text-sm text-bmjs-muted md:col-span-2";
            empty.textContent = "Save at least one class, section, and subject before selecting offerings.";
            container.append(empty);
            return;
        }
        const selected = new Set(state.offerings.filter(item => Number(item.is_active)).map(item => `${item.section_id}:${item.subject_id}`));
        classes.forEach(classItem => classItem.sections.filter(section => Number(section.is_active)).forEach(section => {
            const card = document.createElement("fieldset");
            card.className = "rounded-xl border border-gray-200 p-4";
            const legend = document.createElement("legend");
            legend.className = "px-2 font-bold";
            legend.textContent = `${classItem.name} · ${section.name}`;
            card.append(legend);
            const list = document.createElement("div");
            list.className = "mt-2 grid gap-2 sm:grid-cols-2";
            subjects.forEach(subject => {
                const label = document.createElement("label");
                label.className = "flex items-center gap-2 rounded-lg bg-gray-50 px-3 py-2 text-sm";
                const checkbox = document.createElement("input");
                checkbox.type = "checkbox";
                checkbox.dataset.sectionId = String(section.id);
                checkbox.dataset.subjectId = String(subject.id);
                checkbox.checked = selected.has(`${section.id}:${subject.id}`);
                const text = document.createElement("span");
                text.textContent = subject.name;
                label.append(checkbox, text);
                list.append(label);
            });
            card.append(list);
            container.append(card);
        }));
    };
    const saveCatalog = async () => {
        const button = byId("save-catalog");
        button.disabled = true;
        try {
            const parsed = parseCatalogEditors();
            const payload = catalogPayload(parsed);
            if (!payload.academic_year.name) throw new Error("Academic year/session is required.");
            const reviewed = globalThis.BMJSImpact ? await globalThis.BMJSImpact.review("catalog", payload) : payload;
            if (!reviewed) return;
            await api("school/catalog", "PUT", reviewed);
            await reloadCatalog();
            showSuccess("School catalog saved. Removed sections are hidden from new setup and retained in history. Select the offered subjects for each class and section below.");
        } catch (error) {
            showError(error instanceof Error ? error.message : "School catalog could not be saved.");
        } finally {
            button.disabled = false;
        }
    };
    const saveOfferings = async () => {
        const button = byId("save-offerings");
        button.disabled = true;
        try {
            if (!state.year) throw new Error("Save an active academic year before configuring subject offerings.");
            const payload = catalogPayload({
                classes: state.classes.filter(item => Number(item.is_active)).map(item => ({
                    ...item,
                    sections: item.sections.filter(section => Number(section.is_active))
                })),
                subjects: state.subjects.filter(item => Number(item.is_active))
            });
            payload.offerings = [...byId("offering-matrix").querySelectorAll("input[type=checkbox]:checked")].map(input => ({
                section_id: Number(input.dataset.sectionId),
                subject_id: Number(input.dataset.subjectId)
            }));
            const reviewed = globalThis.BMJSImpact ? await globalThis.BMJSImpact.review("catalog", payload) : payload;
            if (!reviewed) return;
            await api("school/catalog", "PUT", reviewed);
            await reloadCatalog();
            showSuccess("Subject offerings saved.");
        } catch (error) {
            showError(error instanceof Error ? error.message : "Subject offerings could not be saved.");
        } finally {
            button.disabled = false;
        }
    };
    const saveGradingScale = async () => {
        const button = byId("save-grading-scale");
        button.disabled = true;
        try {
            if (!state.catalog) throw new Error("Load the school catalog before saving the grade scale.");
            const bands = byId("numeric-grading-scale").value.split(/\r?\n/)
                .map(line => line.trim())
                .filter(Boolean)
                .map((line, index) => {
                    const fields = line.split("|").map(value => value.trim());
                    if (fields.length !== 3) throw new Error(`Grade row ${index + 1} must have: minimum percentage | grade label | pass or fail.`);
                    const minimum = Number(fields[0]);
                    const passing = fields[2].toLocaleLowerCase();
                    if (!Number.isFinite(minimum) || !fields[1] || !["pass", "fail"].includes(passing)) {
                        throw new Error(`Grade row ${index + 1} has an invalid threshold, label, or pass/fail value.`);
                    }
                    return {
                        minimum_percentage: minimum,
                        grade_label: fields[1],
                        is_passing: passing === "pass"
                    };
                });
            if (!bands.length) throw new Error("Add at least one numeric grade band.");
            const reviewed = globalThis.BMJSImpact ? await globalThis.BMJSImpact.review("grading", { bands }) : { bands };
            if (!reviewed) return;
            const data = await api("school/grading-scale", "PUT", reviewed);
            if (!Array.isArray(data.grading_scale)) throw new Error("The saved grading scale response is invalid.");
            state.catalog.grading_scale = data.grading_scale;
            renderGradingScale(data.grading_scale);
            showSuccess("Numeric grade scale saved. Existing results are unchanged.");
        } catch (error) {
            showError(error instanceof Error ? error.message : "Numeric grade scale could not be saved.");
        } finally {
            button.disabled = false;
        }
    };

    const assessmentRank = type => ({ checkpoint: 1, mid_term: 2, final_term: 3 }[type] || 0);
    const assessmentTemplate = (stableKey, type, name, order) => ({
        id: null,
        stable_key: stableKey,
        type,
        name,
        order,
        mode: "standalone",
        method: "sum",
        is_active: false,
        deadline: "",
        teacher_comments: false,
        components: {
            fa: { included: true, maximum_marks: 10 },
            sa: { included: true, maximum_marks: 15 }
        },
        sources: { fa: [], sa: [] },
        overall_sources: []
    });
    const loadStructure = async () => {
        const requestId = state.structureRequest = (state.structureRequest || 0) + 1;
        const classId = Number(byId("class-select").value);
        const yearId = Number(state.year?.id || 0);
        state.loadedStructureContext = null;
        byId("save-structure").disabled = true;
        const list = byId("assessment-list");
        list.replaceChildren();
        byId("structure-summary").textContent = "";
        state.current = null;
        state.completed = [];
        state.version = 0;
        if (!state.year || !classId) {
            state.current = [];
            list.innerHTML = '<p class="rounded-xl bg-gray-50 p-4 text-sm text-bmjs-muted">Save the academic year and school catalog to configure assessments.</p>';
            return;
        }
        const data = await api(`exams&academic_year_id=${Number(state.year.id)}&class_id=${classId}&include_removed=1`);
        if (requestId !== state.structureRequest || classId !== Number(byId("class-select").value) || yearId !== Number(state.year?.id)) return;
        state.loadedStructureContext = `${yearId}:${classId}`;
        byId("save-structure").disabled = false;
        state.completed = data.completed_assessments || [];
        const rows = data.assessment_structure || [];
        state.version = Number(data.latest_version_number) || rows.reduce((maximum, row) => Math.max(maximum, Number(row.version_number)), 0);
        const assessments = new Map();
        rows.forEach(row => {
            let item = assessments.get(String(row.assessment_id));
            if (!item) {
                item = assessmentTemplate(row.stable_key, row.type, row.name, Number(row.sort_order));
                item.id = Number(row.assessment_id);
                item.version = Number(row.version_number);
                item.is_removed = Boolean(row.is_removed);
                item.is_disabled = Boolean(row.is_disabled);
                item.mode = row.mode;
                item.is_active = Number(row.is_active) === 1;
                item.deadline = row.entry_deadline || "";
                item.teacher_comments = Number(row.teacher_comments) === 1;
                assessments.set(String(row.assessment_id), item);
            }
            if (row.component) {
                item.components[row.component] = {
                    included: Number(row.is_included) === 1,
                    maximum_marks: Number(row.maximum_marks)
                };
                if (row.source_assessment_id) {
                    item.method = row.method || item.method;
                    item.sources[row.component].push({
                        assessment_id: Number(row.source_assessment_id),
                        weight_percent: Number(row.weight_percent)
                    });
                }
            }
            (row.overall_blend_sources || []).forEach(source => item.overall_sources.push({
                assessment_id: Number(source.source_assessment_id),
                weight_percent: Number(source.weight_percent)
            }));
        });
        state.history = [...assessments.values()];
        state.current = state.history.filter(item => item.version === state.version);
        const removed = new Map();
        state.history.filter(item => item.is_removed).sort((a, b) => b.version - a.version).forEach(item => {
            if (!removed.has(item.stable_key)) removed.set(item.stable_key, item);
        });
        state.removed = [...removed.values()];
        state.current.sort((a, b) => a.order - b.order);
        state.current.forEach((item, index) => { item.order = index + 1; });
        renderStructure();
        renderRemovedAssessments();
    };

    const renderRemovedAssessments = () => {
        const list = byId("removed-assessment-list");
        list.replaceChildren();
        byId("removed-assessments").classList.toggle("hidden", state.removed.length === 0);
        state.removed.forEach(assessment => {
            const row = document.createElement("div");
            row.className = "flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4";
            const text = document.createElement("p");
            text.className = "text-sm text-amber-950";
            text.textContent = `${assessment.name} · Removed. Marks, reports and performance are excluded.`;
            const restore = document.createElement("button");
            restore.type = "button";
            restore.dataset.assessmentAction = "restore";
            restore.disabled = state.saving;
            restore.className = "rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-semibold text-bmjs-maroon";
            restore.textContent = "Restore";
            restore.setAttribute("aria-label", `Restore ${assessment.name}`);
            restore.addEventListener("click", async () => {
                if (state.saving) return;
                if (!await confirmAssessmentAction("Restore assessment?", `Restore ${assessment.name}? Its saved records will count again. Dependent exams become available when all their removed sources are restored. This also saves other pending structure edits.`, "Restore exam")) return;
                syncStructure();
                if (assessment.type !== "checkpoint" && state.current.some(item => item.type === assessment.type)) {
                    showError(`Remove the current ${assessment.type.replace("_", " ")} before restoring another one.`);
                    return;
                }
                const before = structuredClone(state.current);
                const restored = structuredClone(assessment);
                restored.is_active = false;
                state.current.push(restored);
                state.current.sort((a, b) => assessmentRank(a.type) - assessmentRank(b.type) || a.order - b.order);
                state.current.forEach((item, index) => { item.order = index + 1; });
                renderStructure();
                if (!await saveStructure(`${assessment.name} restored. Saved records are eligible again; enable Active for entry if needed.`)) {
                    state.current = before;
                    renderStructure();
                }
            });
            row.append(text, restore);
            list.append(row);
        });
    };

    const appendSavedSources = (options, sources) => {
        sources.forEach(source => {
            const ref = sourceRefFor(source);
            if (options.some(item => item.ref === ref)) return;
            const saved = state.history.find(item => item.id === Number(source.assessment_id));
            if (!saved) return;
            options.push({ ref, assessment_id: saved.id, componentIncluded: true,
                label: `${saved.name} · ${saved.is_disabled ? "removed source; results disabled" : "saved source"}` });
        });
        return options;
    };

    const completedForCurrentClass = () => state.completed;
    const getSourceOptions = (target, component) => {
        const options = [];
        completedForCurrentClass().forEach(source => {
            if (source.is_disabled) return;
            if (assessmentRank(source.type) < assessmentRank(target.type) && Number(source[`${component}_included`]) === 1) {
                options.push({
                    ref: `db:${source.assessment_id}`,
                    label: `${source.name} · completed`,
                    assessment_id: Number(source.assessment_id),
                    componentIncluded: true
                });
            }
        });
        state.current.filter(source => source !== target && source.order < target.order && assessmentRank(source.type) < assessmentRank(target.type) && source.components[component].included).forEach(source => {
            if (options.some(option => option.assessment_key === source.stable_key)) return;
            options.push({
                ref: `key:${source.stable_key}`,
                label: source.name,
                assessment_key: source.stable_key,
                componentIncluded: true
            });
        });
        return appendSavedSources(options, target.sources[component] || []);
    };
    const currentNumericMaximum = source =>
        (source.components.fa.included ? Number(source.components.fa.maximum_marks || 0) : 0)
        + (source.components.sa.included ? Number(source.components.sa.maximum_marks || 0) : 0);
    const completedNumericMaximum = source =>
        (Number(source.fa_included) === 1 ? Number(source.fa_maximum_marks || 0) : 0)
        + (Number(source.sa_included) === 1 ? Number(source.sa_maximum_marks || 0) : 0);
    const getOverallBlendSourceOptions = target => {
        const options = [];
        const seenKeys = new Set();
        state.current.filter(source => source !== target
            && source.order < target.order
            && assessmentRank(source.type) < assessmentRank(target.type)
            && currentNumericMaximum(source) > 0).forEach(source => {
            seenKeys.add(source.stable_key);
            options.push({
                ref: `key:${source.stable_key}`,
                label: source.name,
                assessment_key: source.stable_key
            });
        });
        completedForCurrentClass().forEach(source => {
            if (source.is_disabled) return;
            if (assessmentRank(source.type) >= assessmentRank(target.type) || completedNumericMaximum(source) <= 0) return;
            if (seenKeys.has(source.stable_key)) return;
            options.push({
                ref: `db:${source.assessment_id}`,
                label: `${source.name} · completed`,
                assessment_id: Number(source.assessment_id)
            });
        });
        return appendSavedSources(options, target.overall_sources || []);
    };
    const sourceRefFor = source => {
        if (!source.assessment_id) return `key:${source.assessment_key || ""}`;
        const currentAssessment = state.current?.find(item => Number(item.id) === Number(source.assessment_id));
        return currentAssessment
            ? `key:${currentAssessment.stable_key}`
            : `db:${source.assessment_id}`;
    };
    const syncStructure = () => {
        const structure = state.current;
        if (!structure) return;
        byId("assessment-list").querySelectorAll("article[data-assessment-index]").forEach(card => {
            const item = structure[Number(card.dataset.assessmentIndex)];
            if (!item) return;
            const name = card.querySelector('[data-field="name"]').value.trim();
            if (name) item.name = name;
            item.is_active = card.querySelector('[data-field="active"]').checked;
            item.teacher_comments = card.querySelector('[data-field="teacher-comments"]').checked;
            const modeControl = card.querySelector('[data-field="mode"]');
            if (modeControl) item.mode = modeControl.value;
            const methodControl = card.querySelector('[data-field="method"]');
            if (methodControl) item.method = methodControl.value;
            item.deadline = card.querySelector('[data-field="deadline"]').value;
            ["fa", "sa"].forEach(component => {
                const enabled = card.querySelector(`[data-component="${component}"][data-field="included"]`);
                const maximum = card.querySelector(`[data-component="${component}"][data-field="maximum"]`);
                item.components[component] = {
                    included: enabled.checked,
                    maximum_marks: Number(maximum.value)
                };
                const selected = [];
                card.querySelectorAll(`[data-source-component="${component}"]:checked`).forEach(input => {
                    const ref = input.dataset.sourceRef;
                    const weight = card.querySelector(`[data-weight-component="${component}"][data-weight-ref="${CSS.escape(ref)}"]`);
                    const existing = item.sources[component].find(source => sourceRefFor(source) === ref);
                    const weightPercent = weight ? Number(weight.value || 0) : Number(existing?.weight_percent || 0);
                    selected.push(ref.startsWith("db:")
                        ? { assessment_id: Number(ref.slice(3)), weight_percent: weightPercent }
                        : { assessment_key: ref.slice(4), weight_percent: weightPercent });
                });
                item.sources[component] = selected;
            });
            item.overall_sources = [];
            card.querySelectorAll("[data-blend-source]:checked").forEach(input => {
                const ref = input.dataset.blendSource;
                const weight = card.querySelector(`[data-blend-weight="${CSS.escape(ref)}"]`);
                const weightPercent = Number(weight?.value || 0);
                item.overall_sources.push(ref.startsWith("db:")
                    ? { assessment_id: Number(ref.slice(3)), weight_percent: weightPercent }
                    : { assessment_key: ref.slice(4), weight_percent: weightPercent });
            });
        });
    };
    const renderStructure = () => {
        const classId = Number(byId("class-select").value);
        const classItem = state.classes.find(item => Number(item.id) === classId);
        const list = byId("assessment-list");
        list.replaceChildren();
        if (!state.current) return;
        const completeIds = new Set(state.completed.map(item => Number(item.assessment_id)));
        byId("structure-summary").textContent = `${state.year.name} · ${classItem?.name || ""} · Structure version ${state.version || 0}. ${state.current.filter(item => item.is_active).length} assessment(s) active; calculated assessments accept grade-only entry.`;
        state.current.forEach((assessment, index) => {
            const card = document.createElement("article");
            card.className = "rounded-xl border border-gray-200 p-4";
            card.dataset.assessmentIndex = String(index);
            const top = document.createElement("div");
            top.className = "flex flex-wrap items-start justify-between gap-3";
            const title = document.createElement("div");
            const heading = document.createElement("h3");
            heading.className = "font-heading font-bold";
            heading.textContent = assessment.name;
            const detail = document.createElement("p");
            detail.className = "mt-1 text-xs text-bmjs-muted";
            detail.textContent = assessment.is_disabled
                ? `${assessment.type.replace("_", " ")} · Results disabled: a contributing assessment was removed.`
                : `${assessment.type.replace("_", " ")}${assessment.id && completeIds.size ? " · prior results retained" : ""}`;
            title.append(heading, detail);
            const controls = document.createElement("div");
            controls.className = "flex flex-wrap items-center gap-3";
            const activeLabel = document.createElement("label");
            activeLabel.className = "flex items-center gap-2 text-sm font-semibold";
            const active = document.createElement("input");
            active.type = "checkbox";
            active.dataset.field = "active";
            active.checked = assessment.is_active;
            activeLabel.append(active, document.createTextNode("Active for entry"));
            controls.append(activeLabel);
            const commentsLabel = document.createElement("label");
            commentsLabel.className = "flex items-center gap-2 text-sm font-semibold";
            const comments = document.createElement("input");
            comments.type = "checkbox";
            comments.dataset.field = "teacher-comments";
            comments.checked = assessment.teacher_comments;
            commentsLabel.append(comments, document.createTextNode("Allow teacher comments"));
            controls.append(commentsLabel);
            if (assessment.type !== "checkpoint") {
                const mode = document.createElement("select");
                mode.dataset.field = "mode";
                mode.className = "rounded-lg border border-gray-200 bg-white px-2 py-1.5 text-xs";
                [["standalone", "Standalone exam"], ["calculated", "Calculated from earlier exams"], ["overall_blend", "Overall blend with earlier exams"]].forEach(([value, label]) => {
                    const option = document.createElement("option");
                    option.value = value;
                    option.textContent = label;
                    mode.append(option);
                });
                mode.value = assessment.mode;
                controls.append(mode);
            }
            const remove = document.createElement("button");
            remove.type = "button";
            remove.dataset.assessmentAction = "remove";
            remove.disabled = state.saving;
            remove.className = "rounded-lg border border-red-100 px-3 py-1.5 text-xs font-semibold text-red-700";
            remove.textContent = "Remove";
            remove.setAttribute("aria-label", `Remove ${assessment.name}`);
            remove.addEventListener("click", async () => {
                if (state.saving) return;
                if (!await confirmAssessmentAction("Remove assessment?", `Are you sure you want to remove ${assessment.name}? All marks and records for this exam will be disabled and excluded from reports, performance metrics and dependent calculations. Records are kept only so you can restore this exam from Removed assessments. This also saves other pending structure edits.`, "Remove exam")) return;
                syncStructure();
                const before = structuredClone(state.current);
                if (assessment.id) state.current.forEach(item => {
                    const preserveReference = source => source.assessment_key === assessment.stable_key
                        ? { assessment_id: assessment.id, weight_percent: source.weight_percent } : source;
                    ["fa", "sa"].forEach(component => { item.sources[component] = item.sources[component].map(preserveReference); });
                    item.overall_sources = item.overall_sources.map(preserveReference);
                });
                state.current.splice(index, 1);
                state.current.forEach((item, itemIndex) => { item.order = itemIndex + 1; });
                renderStructure();
                if (assessment.id && !await saveStructure(`${assessment.name} removed. Its marks and dependent results no longer count. Use Removed assessments to restore it.`)) {
                    state.current = before;
                    renderStructure();
                }
            });
            controls.append(remove);
            top.append(title, controls);
            card.append(top);
            const nameLabel = document.createElement("label");
            nameLabel.className = "mt-3 block text-xs font-semibold text-bmjs-muted";
            nameLabel.textContent = "Assessment name";
            const name = document.createElement("input");
            name.value = assessment.name;
            name.dataset.field = "name";
            name.className = "mt-1 w-full max-w-md rounded-lg border border-gray-200 px-3 py-2 text-sm font-normal";
            nameLabel.append(name);
            card.append(nameLabel);
            const components = document.createElement("div");
            components.className = "mt-4 grid gap-3 sm:grid-cols-2";
            [["fa", "F.A.", 10], ["sa", "S.A.", 15]].forEach(([componentKey, label, defaultMaximum]) => {
                const component = document.createElement("div");
                component.className = "rounded-lg bg-gray-50 p-3";
                const header = document.createElement("div");
                header.className = "flex items-center justify-between gap-2";
                const includedLabel = document.createElement("label");
                includedLabel.className = "flex items-center gap-2 text-sm font-bold";
                const included = document.createElement("input");
                included.type = "checkbox";
                included.dataset.component = componentKey;
                included.dataset.field = "included";
                included.checked = assessment.components[componentKey].included;
                includedLabel.append(included, document.createTextNode(`${label} included`));
                const maximumLabel = document.createElement("label");
                maximumLabel.className = "text-xs font-semibold text-bmjs-muted";
                maximumLabel.textContent = "Max ";
                const maximum = document.createElement("input");
                maximum.type = "number";
                maximum.min = "1";
                maximum.step = "any";
                maximum.dataset.component = componentKey;
                maximum.dataset.field = "maximum";
                maximum.value = assessment.components[componentKey].maximum_marks || defaultMaximum;
                maximum.className = "ml-1 w-20 rounded border border-gray-200 bg-white px-2 py-1 text-sm text-bmjs-text";
                maximumLabel.append(maximum);
                header.append(includedLabel, maximumLabel);
                component.append(header);
                if (assessment.mode === "calculated" && assessment.type !== "checkpoint") {
                    const sourceTitle = document.createElement("p");
                    sourceTitle.className = "mt-3 text-xs font-semibold";
                    sourceTitle.textContent = `${label} contributing assessments${assessment.method === "weighted" ? " (weights total 100%)" : ""}`;
                    component.append(sourceTitle);
                    const sourceList = document.createElement("div");
                    sourceList.className = "mt-2 space-y-2";
                    const selectedRefs = new Set(assessment.sources[componentKey].map(sourceRefFor));
                    getSourceOptions(assessment, componentKey).forEach(source => {
                        const row = document.createElement("label");
                        row.className = "flex items-center justify-between gap-2 text-xs";
                        const left = document.createElement("span");
                        left.className = "flex items-center gap-2";
                        const checkbox = document.createElement("input");
                        checkbox.type = "checkbox";
                        checkbox.dataset.sourceComponent = componentKey;
                        checkbox.dataset.sourceRef = source.ref;
                        checkbox.checked = selectedRefs.has(source.ref);
                        left.append(checkbox, document.createTextNode(source.label));
                        row.append(left);
                        if (assessment.method === "weighted") {
                            const weight = document.createElement("input");
                            weight.type = "number";
                            weight.min = "0";
                            weight.max = "100";
                            weight.step = "any";
                            weight.value = assessment.sources[componentKey].find(item => sourceRefFor(item) === source.ref)?.weight_percent ?? 0;
                            weight.dataset.weightComponent = componentKey;
                            weight.dataset.weightRef = source.ref;
                            weight.className = "w-20 rounded border border-gray-200 px-2 py-1";
                            weight.setAttribute("aria-label", `${source.label} ${label} weight percent`);
                            row.append(weight);
                        }
                        sourceList.append(row);
                    });
                    component.append(sourceList);
                    if (assessment.method === "weighted") {
                        const total = assessment.sources[componentKey].reduce((sum, source) => sum + Number(source.weight_percent || 0), 0);
                        const summary = document.createElement("p");
                        summary.className = "mt-2 text-xs text-bmjs-muted";
                        summary.textContent = `Configured weight: ${total}% (must total 100%).`;
                        component.append(summary);
                    }
                }
                components.append(component);
            });
            card.append(components);
            if (assessment.mode === "overall_blend" && assessment.type !== "checkpoint") {
                const blendPanel = document.createElement("div");
                blendPanel.className = "mt-4 rounded-lg border border-indigo-100 bg-indigo-50/50 p-3";
                const blendTitle = document.createElement("p");
                blendTitle.className = "text-sm font-bold";
                blendTitle.textContent = "Earlier assessment contributions";
                const blendHelp = document.createElement("p");
                blendHelp.className = "mt-1 text-xs text-bmjs-muted";
                blendHelp.textContent = "Enter the percentage each earlier assessment contributes to the final overall percentage. Those sources must be approved before this blended result can be approved. The remaining percentage is calculated from this term's entered F.A. and S.A.";
                blendPanel.append(blendTitle, blendHelp);
                const selectedRefs = new Set(assessment.overall_sources.map(sourceRefFor));
                const sourceList = document.createElement("div");
                sourceList.className = "mt-3 space-y-2";
                getOverallBlendSourceOptions(assessment).forEach(source => {
                    const row = document.createElement("label");
                    row.className = "flex items-center justify-between gap-2 text-xs";
                    const sourceLabel = document.createElement("span");
                    sourceLabel.className = "flex items-center gap-2";
                    const checkbox = document.createElement("input");
                    checkbox.type = "checkbox";
                    checkbox.dataset.blendSource = source.ref;
                    checkbox.checked = selectedRefs.has(source.ref);
                    sourceLabel.append(checkbox, document.createTextNode(source.label));
                    const weight = document.createElement("input");
                    weight.type = "number";
                    weight.min = "0";
                    weight.max = "100";
                    weight.step = "any";
                    weight.value = assessment.overall_sources.find(item => sourceRefFor(item) === source.ref)?.weight_percent ?? 0;
                    weight.dataset.blendWeight = source.ref;
                    weight.className = "w-20 rounded border border-gray-200 px-2 py-1";
                    weight.setAttribute("aria-label", `${source.label} overall blend weight percent`);
                    row.append(sourceLabel, weight);
                    sourceList.append(row);
                });
                if (!sourceList.childElementCount) {
                    const empty = document.createElement("p");
                    empty.className = "mt-3 text-xs text-amber-800";
                    empty.textContent = "No earlier numeric assessment is available to blend. Add a checkpoint or Mid-Term first.";
                    blendPanel.append(empty);
                }
                blendPanel.append(sourceList);
                const sourceWeight = assessment.overall_sources.reduce((sum, source) => sum + Number(source.weight_percent || 0), 0);
                const currentWeight = 100 - sourceWeight;
                const summary = document.createElement("p");
                summary.className = "mt-2 text-xs font-semibold text-bmjs-muted";
                summary.textContent = `Earlier assessment share: ${sourceWeight}% · Current-term F.A./S.A. share: ${currentWeight}% (earlier share must be greater than 0% and less than 100%).`;
                blendPanel.append(summary);
                card.append(blendPanel);
            }
            if (assessment.mode === "calculated" && assessment.type !== "checkpoint") {
                const methodLabel = document.createElement("label");
                methodLabel.className = "mt-4 block text-sm font-semibold";
                methodLabel.append(document.createTextNode("Calculation method "));
                const method = document.createElement("select");
                method.dataset.field = "method";
                method.className = "ml-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-normal";
                [["sum", "Raw sum"], ["weighted", "Weighted percentage scaled to this assessment's component maximum"]].forEach(([value, label]) => {
                    const option = document.createElement("option");
                    option.value = value;
                    option.textContent = label;
                    method.append(option);
                });
                method.value = assessment.method;
                methodLabel.append(method);
                card.append(methodLabel);
            }
            const deadlineLabel = document.createElement("label");
            deadlineLabel.className = "mt-3 block text-xs font-semibold text-bmjs-muted";
            deadlineLabel.textContent = "Entry deadline (optional)";
            const deadline = document.createElement("input");
            deadline.type = "datetime-local";
            deadline.dataset.field = "deadline";
            if (assessment.deadline) {
                const date = new Date(assessment.deadline);
                deadline.value = new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
            }
            deadline.className = "mt-1 block rounded-lg border border-gray-200 px-3 py-2 text-sm font-normal";
            deadlineLabel.append(deadline);
            card.append(deadlineLabel);
            list.append(card);
        });
        if (!state.current.length) {
            list.innerHTML = '<p class="rounded-xl bg-gray-50 p-4 text-sm text-bmjs-muted">No completed assessments or structure items exist for this class. Use Templates to add the first assessment.</p>';
        }
    };
    const addAssessment = type => {
        if (!state.year || !byId("class-select").value) throw new Error("Save the academic year and school catalog before adding assessments.");
        syncStructure();
        const current = state.current || (state.current = []);
        if (type !== "checkpoint" && current.some(item => item.type === type)) {
            throw new Error(`A ${type.replace("_", " ")} is already in this structure.`);
        }
        const checkpointNumber = current.filter(item => item.type === "checkpoint").length + 1;
        const stableKey = type === "checkpoint"
            ? `checkpoint-${Date.now()}`
            : type === "mid_term" ? "mid-term" : "final-term";
        const name = type === "checkpoint" ? `Checkpoint ${checkpointNumber}` : type === "mid_term" ? "Mid-Term" : "Final Term";
        const assessment = assessmentTemplate(stableKey, type, name, current.length + 1);
        const insertionIndex = current.findIndex(item => assessmentRank(item.type) > assessmentRank(type));
        current.splice(insertionIndex < 0 ? current.length : insertionIndex, 0, assessment);
        current.forEach((item, index) => { item.order = index + 1; });
        renderStructure();
    };
    const renderTemplates = () => {
        const container = byId("template-options");
        container.replaceChildren();
        const choices = [
            ["checkpoint", "Checkpoint", "fa-list-check", "Add a checkpoint assessment."],
            ["mid_term", "Mid-Term", "fa-file-circle-check", "Add a Mid-Term assessment."],
            ["final_term", "Final Term", "fa-flag-checkered", "Add a Final Term assessment."]
        ].filter(([type]) => type === "checkpoint" || !state.current.some(item => item.type === type));
        choices.forEach(([type, title, icon, description]) => {
            const button = document.createElement("button");
            button.type = "button";
            button.className = "rounded-xl border border-gray-200 p-4 text-left transition hover:border-bmjs-maroon hover:bg-gray-50";
            button.innerHTML = `<i class="fa-solid ${icon} text-bmjs-maroon" aria-hidden="true"></i><span class="ml-2 font-bold">${escapeHtml(title)}</span><p class="mt-2 text-xs text-bmjs-muted">${escapeHtml(description)}</p>`;
            button.addEventListener("click", () => {
                try {
                    addAssessment(type);
                    byId("assessment-templates").close();
                } catch (error) {
                    showError(error instanceof Error ? error.message : "Assessment could not be added.");
                }
            });
            container.append(button);
        });
        if (!choices.length) {
            const empty = document.createElement("p");
            empty.className = "rounded-xl bg-gray-50 p-4 text-sm text-bmjs-muted sm:col-span-3";
            empty.textContent = "A Mid-Term and Final Term are already configured. You can still add more checkpoints.";
            container.append(empty);
        }
    };
    const saveStructure = async (message) => {
        if (state.saving) return false;
        state.saving = true;
        const button = byId("save-structure");
        button.disabled = true;
        byId("class-select").disabled = true;
        document.querySelectorAll('[data-assessment-action]').forEach(action => { action.disabled = true; });
        try {
            if (!state.year) throw new Error("Save an active academic year before configuring assessments.");
            if (state.loadedStructureContext !== `${Number(state.year.id)}:${Number(byId("class-select").value)}`) throw new Error("Wait for the selected class structure to finish loading before saving.");
            syncStructure();
            const assessments = state.current || [];
            assessments.forEach(item => {
                if (!item.name.trim()) throw new Error("Every assessment needs a name.");

                if (!item.components.fa.included && !item.components.sa.included) throw new Error(`${item.name}: include at least one of F.A. or S.A.`);
                if (item.mode === "overall_blend") {
                    if (!item.overall_sources.length) throw new Error(`${item.name}: select at least one earlier numeric assessment for the overall blend.`);
                    const earlierWeight = item.overall_sources.reduce((sum, source) => sum + Number(source.weight_percent || 0), 0);
                    if (earlierWeight <= 0 || earlierWeight >= 100) throw new Error(`${item.name}: earlier assessment weights must total more than 0% and less than 100%, leaving a share for this term's F.A. and S.A.`);
                }
                ["fa", "sa"].forEach(component => {
                    if (item.components[component].included && (!Number.isFinite(item.components[component].maximum_marks) || item.components[component].maximum_marks <= 0)) {
                        throw new Error(`${item.name}: included ${component.toUpperCase()} needs a positive maximum.`);
                    }
                    const sources = item.sources[component] || [];
                    if (item.mode === "calculated" && item.components[component].included && !sources.length) {
                        throw new Error(`${item.name}: select at least one ${component.toUpperCase()} source.`);
                    }
                    if (item.mode === "calculated" && item.method === "weighted" && item.components[component].included) {
                        const total = sources.reduce((sum, source) => sum + Number(source.weight_percent || 0), 0);
                        if (Math.abs(total - 100) > 0.0001) throw new Error(`${item.name}: ${component.toUpperCase()} weights must total 100%.`);
                    }
                });
            });
            const payload = {
                academic_year_id: Number(state.year.id),
                class_id: Number(byId("class-select").value),
                expected_version_number: state.version,
                assessments: assessments.map(item => ({
                    stable_key: item.stable_key,
                    type: item.type,
                    name: item.name,
                    mode: item.mode,
                    is_active: item.is_active,
                    teacher_comments: item.teacher_comments,
                    entry_deadline: item.deadline ? new Date(item.deadline).toISOString() : null,
                    method: item.method,
                    components: {
                        fa: { included: item.components.fa.included, maximum_marks: item.components.fa.maximum_marks },
                        sa: { included: item.components.sa.included, maximum_marks: item.components.sa.maximum_marks }
                    },
                    sources: {
                        fa: item.sources.fa.map(source => source.assessment_id
                            ? { assessment_id: source.assessment_id, weight_percent: source.weight_percent }
                            : { assessment_key: source.assessment_key, weight_percent: source.weight_percent }),
                        sa: item.sources.sa.map(source => source.assessment_id
                            ? { assessment_id: source.assessment_id, weight_percent: source.weight_percent }
                            : { assessment_key: source.assessment_key, weight_percent: source.weight_percent })
                    },
                    overall_sources: item.overall_sources.map(source => source.assessment_id
                        ? { assessment_id: source.assessment_id, weight_percent: source.weight_percent }
                        : { assessment_key: source.assessment_key, weight_percent: source.weight_percent })
                }))
            };
            const reviewed = globalThis.BMJSImpact ? await globalThis.BMJSImpact.review("structure", payload) : payload;
            if (!reviewed) return false;
            await api("exams/structure", "PUT", reviewed);
            await loadStructure();
            showSuccess(typeof message === "string" ? message : "Assessment structure saved. Removed exams and their dependent results do not count; use Removed assessments to restore them.");
            return true;
        } catch (error) {
            showError(error instanceof Error ? error.message : "Assessment structure could not be saved.");
            return false;
        } finally {
            state.saving = false;
            button.disabled = false;
            byId("class-select").disabled = false;
            document.querySelectorAll('[data-assessment-action]').forEach(action => { action.disabled = false; });
        }
    };

    let rolloverPlan = null;
    byId("save-planned-year").addEventListener("click", async () => {
        const button = byId("save-planned-year");
        button.disabled = true;
        try {
            const name = byId("rollover-name").value.trim();
            if (!name) throw new Error("Enter a new academic year name.");
            const result = await api("school/years", "POST", {
                name,
                starts_on: byId("rollover-start").value || null,
                ends_on: byId("rollover-end").value || null
            });
            await reloadCatalog();
            byId("rollover-target").value = String(result.academic_year_id);
            for (const id of ["rollover-name", "rollover-start", "rollover-end"]) byId(id).value = "";
            showSuccess("Planned year added. Choose it when you are ready to promote students.");
        } catch (error) { showError(error.message); }
        finally { button.disabled = false; }
    });
    byId("review-rollover").addEventListener("click", async () => {
        try {
            rolloverPlan = null;
            byId("start-rollover").disabled = true;
            const plan = await api("school/rollover");
            const groups = new Map();
            plan.students.forEach(student => {
                const key = String(student.section_id);
                if (!groups.has(key)) groups.set(key, []);
                groups.get(key).push(student);
            });
            const container = byId("rollover-plan"); container.replaceChildren();
            const classes = state.classes.filter(item => Number(item.is_active));
            const choices = [];
            const classDefaults = new Map();
            groups.forEach((students, key) => {
                const field = document.createElement("fieldset"); field.className = "rounded-xl border border-gray-200 p-4";
                const legend = document.createElement("legend"); legend.textContent = `${students[0].class_name} · ${students[0].section_name} (${students.length} students)`;
                const details = document.createElement("details");
                const summary = document.createElement("summary"); summary.textContent = "Review students";
                const names = document.createElement("p"); names.className = "mt-2 text-sm";
                names.textContent = students.map(student => `${student.full_name} (${student.admission_number})`).join("; "); details.append(summary, names);
                const sourceClass = students[0].class_name;
                if (!classDefaults.has(sourceClass)) {
                    const label = document.createElement("label");
                    label.className = "block text-sm font-semibold";
                    label.textContent = "Set destination class for " + sourceClass;
                    const select = document.createElement("select");
                    select.className = "mt-1 w-full rounded-xl border border-gray-200 px-3 py-2";
                    select.append(new Option("Choose a class", ""), new Option("Graduate / leave", "graduate"),
                        ...classes.map(item => new Option(item.name, String(item.id))));
                    select.addEventListener("change", () => {
                        for (const choice of classDefaults.get(sourceClass)) {
                            choice.value = select.value;
                            choice.dispatchEvent(new Event("change"));
                        }
                    });
                    label.append(select);
                    container.append(label);
                    classDefaults.set(sourceClass, []);
                }
                const classLabel = document.createElement("label");
                classLabel.className = "mt-3 block text-sm";
                classLabel.textContent = "Destination class";
                const targetClass = document.createElement("select");
                targetClass.className = "mt-1 w-full rounded-xl border border-gray-200 px-3 py-2";
                targetClass.append(new Option("Choose a class", ""), new Option("Graduate / leave", "graduate"),
                    ...classes.map(item => new Option(item.name, String(item.id))));
                classLabel.append(targetClass);
                const sectionLabel = document.createElement("label");
                sectionLabel.className = "mt-3 block text-sm";
                sectionLabel.textContent = "Destination section";
                const targetSection = document.createElement("select");
                targetSection.className = targetClass.className;
                sectionLabel.append(targetSection);
                const updateSections = () => {
                    const destination = classes.find(item => String(item.id) === targetClass.value);
                    const sections = destination?.sections.filter(section => Number(section.is_active)) || [];
                    targetSection.replaceChildren(new Option("Choose a section", ""),
                        ...sections.map(section => new Option(section.name, String(section.id))));
                    targetSection.disabled = !destination;
                };
                targetClass.addEventListener("change", updateSections);
                classDefaults.get(sourceClass).push(targetClass);
                updateSections();
                field.append(legend, details, classLabel, sectionLabel);
                container.append(field);
                choices.push({ source_section_id: Number(key), student_ids: students.map(student => Number(student.student_id)), targetClass, targetSection });
            });
            rolloverPlan = { source: plan.source_year, choices };
            byId("start-rollover").disabled = false;
        } catch (error) { showError(error.message); }
    });
    byId("start-rollover").addEventListener("click", async () => {
        const button = byId("start-rollover");
        try {
            if (!rolloverPlan) throw new Error("Review the rollover plan first.");
            const target = byId("rollover-target");
            const targetYearId = Number(target.value);
            if (!targetYearId) throw new Error("Add and select a planned academic year.");
            const name = target.selectedOptions[0].textContent;
            const sections = rolloverPlan.choices.map(choice => {
                const graduate = choice.targetClass.value === "graduate";
                if (!graduate && (!choice.targetClass.value || !choice.targetSection.value)) {
                    throw new Error("Choose a class and section or graduate/leave for every group.");
                }
                return { source_section_id: choice.source_section_id, student_ids: choice.student_ids,
                    target_class_id: graduate ? null : Number(choice.targetClass.value),
                    target_section_id: graduate ? null : Number(choice.targetSection.value) };
            });
            const enrolled = sections.filter(section => section.target_section_id !== null).reduce((sum, section) => sum + section.student_ids.length, 0);
            if (!await confirmAssessmentAction("Start new academic year?", `Archive ${rolloverPlan.source.name}, activate ${name}, and enroll ${enrolled} students using the reviewed choices? Existing marks and enrollments stay in the previous year.`, "Start new year")) return;
            button.disabled = true;
            const result = await api("school/rollover", "POST", { source_year_id: Number(rolloverPlan.source.id), target_year_id: targetYearId, sections });
            rolloverPlan = null; byId("rollover-plan").replaceChildren();
            await reloadCatalog();
            showSuccess(`Started ${name}; enrolled ${result.enrolled_students} students. Assign teachers/HRTs and configure the new year's exams.`);
        } catch (error) { showError(error.message); button.disabled = !rolloverPlan; }
    });
    byId("save-catalog").addEventListener("click", saveCatalog);
    byId("save-offerings").addEventListener("click", saveOfferings);
    byId("save-grading-scale").addEventListener("click", saveGradingScale);
    byId("add-class").addEventListener("click", () => {
        const field = byId("class-catalog");
        field.value += `${field.value ? "\n" : ""}New Class | A, B`;
        field.focus();
    });
    byId("add-subject").addEventListener("click", () => {
        const field = byId("subject-catalog");
        field.value += `${field.value ? "\n" : ""}New Subject`;
        renderSubjectConfigs();
        field.focus();
    });
    byId("subject-catalog").addEventListener("input", renderSubjectConfigs);
    byId("class-select").addEventListener("change", () => loadStructure().catch(error => showError(error.message)));
    byId("assessment-list").addEventListener("change", () => {
        syncStructure();
        renderStructure();
    });
    byId("assessment-list").addEventListener("input", event => {
        if (event.target.matches('[data-field="name"], [data-field="deadline"], [data-field="maximum"], [data-weight-ref], [data-blend-weight]')) {
            syncStructure();
        }
    });
    const openTemplates = () => {
        renderTemplates();
        byId("assessment-templates").showModal();
    };
    byId("open-templates").addEventListener("click", openTemplates);
    byId("add-assessment").addEventListener("click", openTemplates);
    byId("close-templates").addEventListener("click", () => byId("assessment-templates").close());
    byId("assessment-templates").addEventListener("click", event => {
        if (event.target === event.currentTarget) event.currentTarget.close();
    });
    byId("save-structure").addEventListener("click", saveStructure);

    api("auth/me")
        .then(({ user }) => {
            if (user?.role !== "super_admin") throw new Error("Super Admin access is required.");
            return reloadCatalog();
        })
        .catch(error => showError(error instanceof Error ? error.message : "System settings could not be loaded."));
})();
