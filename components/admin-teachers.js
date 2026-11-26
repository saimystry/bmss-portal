(() => {
    const byId = id => document.getElementById(id);
    const fields = [["teacher_name", "Teachers"], ["class_name", "Classes"], ["section_name", "Sections"], ["subject_name", "Subjects"]];
    const hrtFilters = window.BmjsFilters?.("hrt-assignment-filters", fields.slice(0, 3), () => renderHrt());
    const coverageFilters = window.BmjsFilters?.("coverage-filters", fields.slice(1), () => render());
    const teacherFilters = window.BmjsFilters?.("teacher-list-filters", [...fields, ["assignment_status", "Assignment statuses"]], () => render(), {
        search: false, onReset: () => { byId("teacher-filter").value = ""; }
    });
    const state = { catalog: null, teachers: [], assignments: [], homeroom: [] };
    const error = (id, message) => {
        byId(id).textContent = message;
        byId(id).classList.remove("hidden");
    };
    const api = async (path, method = "GET", body = null) => {
        const headers = { Accept: "application/json" };
        if (body !== null) {
            const tokenResponse = await fetch("api.php?path=auth/csrf", { credentials: "same-origin", headers });
            const token = await tokenResponse.json();
            if (!tokenResponse.ok) throw new Error(token.error || "Unable to start a secure request.");
            headers["Content-Type"] = "application/json";
            headers["X-CSRF-Token"] = token.csrf_token;
        }
        const response = await fetch(`api.php?path=${path}`, {
            method, credentials: "same-origin", headers,
            ...(body === null ? {} : { body: JSON.stringify(body) })
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || `Request failed (${response.status}).`);
        return data;
    };
    const activeYearId = () => String(state.catalog.active_academic_year?.id ?? "");
    const classes = () => state.catalog.classes.filter(item => Number(item.is_active));
    const teachers = () => state.teachers.filter(item => Number(item.is_active));
    const searchTerms = value => value.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);
    const matchesTeacher = (teacher, terms) => {
        const text = `${teacher.display_name} ${teacher.username}`.toLocaleLowerCase();
        return terms.every(term => text.includes(term));
    };
    const renderTeacherOptions = (searchId, selectId, statusId, placeholder) => {
        const terms = searchTerms(byId(searchId).value);
        const available = teachers();
        const matches = available.filter(teacher => matchesTeacher(teacher, terms))
            .sort((left, right) => left.display_name.localeCompare(right.display_name)
                || left.username.localeCompare(right.username));
        const select = byId(selectId);
        fill(select, matches, teacher => `${teacher.display_name} (${teacher.username})`, teacher => teacher.id,
            matches.length ? placeholder : available.length ? "No matching teachers" : "No active teachers");
        select.disabled = matches.length === 0;
        byId(statusId).textContent = available.length
            ? `${matches.length} of ${available.length} teachers${terms.length ? " match your search" : " available"}.`
            : "No active teachers available.";
    };
    const renderTeacherSearches = () => {
        renderTeacherOptions("teacher-search", "teacher-select", "teacher-search-status", "Select teacher");
        renderTeacherOptions("hrt-search", "hrt-teacher", "hrt-search-status", "Select HRT teacher");
    };
    const currentAssignments = () => state.assignments.filter(item =>
        Number(item.is_active) && Number(item.offering_is_active) && Number(item.teacher_is_active) && item.teacher_role === "teacher" && String(item.academic_year_id) === activeYearId()
    );
    const fill = (select, items, label, value, placeholder) => {
        const previous = select.value;
        select.replaceChildren(new Option(placeholder, ""));
        items.forEach(item => select.add(new Option(label(item), String(value(item)))));
        if (items.some(item => String(value(item)) === previous)) select.value = previous;
    };
    const selectedClassSections = (classId, selectId) => {
        const cls = classes().find(item => String(item.id) === String(classId));
        fill(byId(selectId), cls?.sections.filter(item => Number(item.is_active)) || [],
            item => item.name, item => item.id, "Select section");
    };
    const checkedIds = id => new Set([...byId(id).querySelectorAll("input:checked")].map(input => input.value));
    const renderChecks = (id, items, empty) => {
        const previous = checkedIds(id);
        const list = byId(id);
        list.replaceChildren();
        if (!items.length) list.textContent = empty;
        for (const item of items) {
            const label = document.createElement("label");
            label.className = "flex items-center gap-2 p-1 text-sm";
            const input = document.createElement("input");
            input.type = "checkbox";
            input.value = String(item.id);
            input.checked = previous.has(input.value);
            label.append(input, item.name);
            if (item.sectionNames?.length) {
                const sections = document.createElement("span");
                sections.className = "text-xs text-bmjs-muted";
                sections.textContent = `(${item.sectionNames.join(", ")})`;
                label.append(sections);
            }
            list.append(label);
        }
    };
    const renderTeamLeadMembers = () => {
        const leadId = byId("team-lead-select").value;
        const members = leadId ? teachers().filter(teacher => String(teacher.id) !== leadId)
            .sort((a, b) => a.display_name.localeCompare(b.display_name))
            .map(teacher => ({ id: teacher.id, name: `${teacher.display_name} (${teacher.username})` })) : [];
        const empty = leadId ? "No other active teachers available."
            : teachers().length ? "Choose a lead teacher first." : "No active teachers available.";
        renderChecks("team-lead-members", members, empty);
    };
    const renderTeamLead = () => {
        const lead = byId("team-lead-select");
        const available = teachers().sort((a, b) => a.display_name.localeCompare(b.display_name));
        fill(lead, available, teacher => `${teacher.display_name} (${teacher.username})`, teacher => teacher.id,
            available.length ? "Select lead teacher" : "No active teachers");
        lead.disabled = available.length === 0;
        renderTeamLeadMembers();
    };
    const offeringsForSelectedSections = () => {
        const sections = checkedIds("section-select");
        return (state.catalog?.offerings || []).filter(item =>
            Number(item.is_active) && String(item.academic_year_id) === activeYearId()
            && String(item.class_id) === byId("class-select").value && sections.has(String(item.section_id)));
    };
    const selectedOfferings = () => {
        const subjects = checkedIds("subject-select");
        return offeringsForSelectedSections().filter(item => subjects.has(String(item.subject_id)));
    };
    const updateSelectionStatus = () => {
        const available = selectedOfferings().length;
        const possible = checkedIds("section-select").size * checkedIds("subject-select").size;
        byId("assignment-selection-status").textContent = available + " offering(s) selected"
            + (available < possible ? " · " + (possible - available) + " combination(s) are unavailable" : "");
    };
    const updateSubjectOptions = () => {
        const sectionsBySubject = new Map();
        for (const offering of offeringsForSelectedSections()) {
            const subjectId = String(offering.subject_id);
            if (!sectionsBySubject.has(subjectId)) sectionsBySubject.set(subjectId, new Set());
            sectionsBySubject.get(subjectId).add(offering.section_name);
        }
        const subjects = (state.catalog?.subjects || [])
            .filter(item => Number(item.is_active) && sectionsBySubject.has(String(item.id)))
            .map(item => ({ ...item, sectionNames: [...sectionsBySubject.get(String(item.id))] }));
        renderChecks("subject-select", subjects, "Select sections with subject offerings.");
        updateSelectionStatus();
    };
    const updateAssignmentSections = () => {
        const cls = classes().find(item => String(item.id) === byId("class-select").value);
        renderChecks("section-select", cls?.sections.filter(item => Number(item.is_active)) || [], "Choose a class.");
        updateSubjectOptions();
    };
    const renderHrt = () => {
        const list = byId("hrt-list");
        const rows = state.homeroom.filter(item => !hrtFilters || hrtFilters.matches(item));
        hrtFilters?.count(rows.length, state.homeroom.length);
        list.replaceChildren();
        if (!rows.length) {
            const empty = document.createElement("p");
            empty.className = "text-sm text-bmjs-muted";
            empty.textContent = "No HRT assignments match your filters.";
            list.append(empty);
            return;
        }
        rows.forEach(item => {
            const row = document.createElement("div");
            row.className = "flex items-center justify-between gap-3 rounded-xl border border-gray-100 px-3 py-2.5";
            const info = document.createElement("p");
            info.className = "text-sm font-semibold";
            info.textContent = `${item.class_name} · ${item.section_name} — ${item.teacher_name}`;
            const remove = document.createElement("button");
            remove.type = "button";
            remove.className = "rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-50";
            remove.textContent = "Remove";
            remove.addEventListener("click", async () => {
                remove.disabled = true;
                try {
                    await api("teachers/homeroom", "POST", {
                        academic_year_id: Number(item.academic_year_id),
                        section_id: Number(item.section_id),
                        teacher_id: Number(item.teacher_id),
                        is_active: false
                    });
                    await load();
                } catch (failure) {
                    error("hrt-error", failure.message);
                    remove.disabled = false;
                }
            });
            row.append(info, remove);
            list.append(row);
        });
    };
    const teacherFilterRows = teacher => {
        const rows = [...currentAssignments(), ...state.homeroom].filter(row => String(row.teacher_id) === String(teacher.id));
        const shared = { teacher_name: teacher.display_name, assignment_status: rows.length ? "Assigned" : "Unassigned" };
        return rows.length ? rows.map(row => ({ ...row, ...shared })) : [shared];
    };
    const render = () => {
        if (!state.catalog) return;
        const filter = searchTerms(byId("teacher-filter").value);
        const assignments = currentAssignments();
        const offerings = (state.catalog.offerings || []).filter(item =>
            Number(item.is_active) && String(item.academic_year_id) === activeYearId()
        );
        const covered = new Set(assignments.map(item => `${item.section_id}|${item.subject_id}`));
        const gaps = offerings.filter(item => !covered.has(`${item.section_id}|${item.subject_id}`));
        byId("teacher-count").textContent = String(teachers().length);
        byId("assignment-count").textContent = String(assignments.length);
        byId("gap-count").textContent = String(gaps.length);
        const gapContainer = byId("coverage-gaps");
        const visibleGaps = gaps.filter(item => !coverageFilters || coverageFilters.matches(item));
        coverageFilters?.count(visibleGaps.length, gaps.length);
        gapContainer.replaceChildren();
        if (!visibleGaps.length) {
            const done = document.createElement("span");
            done.className = "text-sm font-semibold text-emerald-800";
            done.textContent = "No uncovered offerings match your filters.";
            gapContainer.append(done);
        }
        visibleGaps.forEach(item => {
            const tag = document.createElement("span");
            tag.className = "rounded-full border border-amber-200 bg-white px-3 py-1.5 text-xs font-semibold text-amber-950";
            tag.textContent = `${item.class_name} · ${item.section_name} · ${item.subject_name}`;
            gapContainer.append(tag);
        });
        const cards = byId("teacher-cards");
        cards.replaceChildren();
        const visibleTeachers = teachers().filter(item => matchesTeacher(item, filter) &&
            (!teacherFilters || teacherFilterRows(item).some(row => teacherFilters.matches(row))));
        teacherFilters?.count(visibleTeachers.length, teachers().length);
        if (!visibleTeachers.length) {
            const empty = document.createElement("p");
            empty.className = "text-sm text-bmjs-muted";
            empty.textContent = "No teachers match your search.";
            cards.append(empty);
        }
        visibleTeachers.forEach(teacher => {
            const own = assignments.filter(item => String(item.teacher_id) === String(teacher.id));
            const ownHrt = state.homeroom.filter(item => String(item.teacher_id) === String(teacher.id));
            const assigned = own.length > 0 || ownHrt.length > 0;
            const card = document.createElement("article");
            card.className = `rounded-2xl border bg-white p-5 shadow-premium ${assigned ? "border-bmjs-border" : "border-amber-300 ring-1 ring-amber-200"}`;
            const header = document.createElement("div");
            header.className = "flex items-start justify-between gap-3";
            const identity = document.createElement("div");
            const name = document.createElement("h3");
            name.className = "font-heading text-lg font-bold";
            name.textContent = teacher.display_name;
            const username = document.createElement("p");
            username.className = "mt-1 text-xs text-bmjs-muted";
            username.textContent = teacher.username;
            identity.append(name, username);
            const badge = document.createElement("span");
            badge.className = `shrink-0 rounded-full px-3 py-1 text-xs font-bold ${assigned ? "bg-violet-50 text-violet-800" : "bg-amber-100 text-amber-900"}`;
            badge.textContent = assigned ? `${own.length} subject · ${ownHrt.length} HRT` : "No class assignments";
            header.append(identity, badge);
            card.append(header);
            if (!assigned) {
                const warning = document.createElement("p");
                warning.className = "mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-900";
                warning.textContent = "This teacher has no subject or HRT assignments.";
                card.append(warning);
            }
            ownHrt.forEach(item => {
                const tag = document.createElement("p");
                tag.className = "mt-3 rounded-lg bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-900";
                tag.textContent = `HRT · ${item.class_name} · Section ${item.section_name}`;
                card.append(tag);
            });
            const list = document.createElement("ul");
            list.className = "mt-4 divide-y divide-gray-100";
            own.forEach(item => {
                const row = document.createElement("li");
                row.className = "flex items-center justify-between gap-3 py-3";
                const info = document.createElement("div");
                const place = document.createElement("p");
                place.className = "text-sm font-semibold";
                place.textContent = `${item.class_name} · Section ${item.section_name}`;
                const subject = document.createElement("p");
                subject.className = "mt-1 text-xs text-bmjs-muted";
                subject.textContent = item.subject_name;
                info.append(place, subject);
                const remove = document.createElement("button");
                remove.type = "button";
                remove.className = "rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-50";
                remove.textContent = "Remove";
                remove.addEventListener("click", async () => {
                    remove.disabled = true;
                    try {
                        await api("admin/assignments", "POST", {
                            teacher_id: Number(item.teacher_id),
                            offering_id: Number(item.offering_id),
                            is_active: false
                        });
                        await load();
                    } catch (failure) {
                        error("action-error", failure.message);
                        remove.disabled = false;
                    }
                });
                row.append(info, remove);
                list.append(row);
            });
            if (own.length) card.append(list);
            cards.append(card);
        });
    };
    const load = async () => {
        try {
            const [catalog, assignments, homeroom] = await Promise.all([
                api("school/catalog"), api("admin/assignments"), api("teachers/homeroom")
            ]);
            state.catalog = catalog;
            state.teachers = catalog.users.filter(item => item.role === "teacher");
            state.assignments = assignments.assignments || [];
            state.homeroom = homeroom.homeroom_assignments || [];
            const availableClasses = classes();
            fill(byId("class-select"), availableClasses, item => item.name, item => item.id, "Select class");
            fill(byId("hrt-class"), availableClasses, item => item.name, item => item.id, "Select class");
            const currentOfferings = (catalog.offerings || []).filter(item =>
                Number(item.is_active) && String(item.academic_year_id) === activeYearId()
            );
            renderTeacherSearches();
            renderTeamLead();
            updateAssignmentSections();
            selectedClassSections(byId("hrt-class").value, "hrt-section");
            if (!currentOfferings.length) {
                byId("action-error").textContent = "No active subject offerings exist for the current academic year.";
                byId("action-error").classList.remove("hidden");
            }
            hrtFilters?.populate(state.homeroom);
            const covered = new Set(currentAssignments().map(item => `${item.section_id}|${item.subject_id}`));
            coverageFilters?.populate(currentOfferings.filter(item => !covered.has(`${item.section_id}|${item.subject_id}`)));
            teacherFilters?.populate(teachers().flatMap(teacherFilterRows));
            renderHrt();
            render();
        } catch (failure) {
            error("page-error", failure.message || "Unable to load teacher assignments.");
        }
    };
    byId("class-select").addEventListener("change", updateAssignmentSections);
    byId("section-select").addEventListener("change", updateSubjectOptions);
    byId("subject-select").addEventListener("change", updateSelectionStatus);
    byId("hrt-class").addEventListener("change", () => selectedClassSections(byId("hrt-class").value, "hrt-section"));
    byId("team-lead-select").addEventListener("change", renderTeamLeadMembers);
    byId("teacher-filter").addEventListener("input", render);
    byId("teacher-search").addEventListener("input", () =>
        renderTeacherOptions("teacher-search", "teacher-select", "teacher-search-status", "Select teacher"));
    byId("hrt-search").addEventListener("input", () =>
        renderTeacherOptions("hrt-search", "hrt-teacher", "hrt-search-status", "Select HRT teacher"));
    byId("add-assignment").addEventListener("click", async () => {
        byId("action-error").classList.add("hidden");
        const teacherId = byId("teacher-select").value;
        const offerings = selectedOfferings();
        if (!teacherId || !offerings.length) {
            error("action-error", "Choose at least one offered section and subject, and select a teacher.");
            return;
        }
        const offeringIds = new Set(offerings.map(item => String(item.id)));
        const replacements = currentAssignments().filter(item =>
            offeringIds.has(String(item.offering_id)) && String(item.teacher_id) !== teacherId);
        if (replacements.length) {
            const details = replacements.map(item =>
                item.section_name + " · " + item.subject_name + " (" + item.teacher_name + ")");
            if (!window.confirm("Replace the current teachers for these offerings?\n\n" + details.join("\n"))) return;
        }
        const button = byId("add-assignment");
        button.disabled = true;
        try {
            const result = await api("admin/assignments", "POST", {
                teacher_id: Number(teacherId), offering_ids: offerings.map(item => Number(item.id))
            });
            await load();
            byId("assignment-selection-status").textContent = "Saved " + result.assignment_count + " assignment(s).";
        } catch (failure) {
            error("action-error", failure.message);
        } finally {
            button.disabled = false;
        }
    });
    byId("add-hrt").addEventListener("click", async () => {
        byId("hrt-error").classList.add("hidden");
        const sectionId = byId("hrt-section").value;
        const teacherId = byId("hrt-teacher").value;
        if (!sectionId || !teacherId || !activeYearId()) {
            error("hrt-error", "Choose a current academic year, class, section, and HRT teacher.");
            return;
        }
        try {
            await api("teachers/homeroom", "POST", {
                academic_year_id: Number(activeYearId()),
                section_id: Number(sectionId),
                teacher_id: Number(teacherId),
                is_active: true
            });
            await load();
        } catch (failure) {
            error("hrt-error", failure.message);
        }
    });
    load();
})();
