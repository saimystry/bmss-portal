(() => {
    const byId = id => document.getElementById(id);
    const fields = [["teacher_name", "Teachers"], ["class_name", "Classes"], ["section_name", "Sections"], ["subject_name", "Subjects"]];
    const hrtFilters = window.BmjsFilters?.("hrt-assignment-filters", fields.slice(0, 3), () => renderHrt());
    const coverageFilters = window.BmjsFilters?.("coverage-filters", fields.slice(1), () => render());
    const teacherFilters = window.BmjsFilters?.("teacher-list-filters", [...fields, ["assignment_status", "Assignment statuses"]], () => render(), {
        search: false, onReset: () => { byId("teacher-filter").value = ""; }
    });
    const state = {
        catalog: null, teachers: [], assignments: [], homeroom: [], teamLeads: [],
        temporaryHrt: [], history: [], historyCursor: null, workload: null, rolloverPreview: null
    };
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
    const teacherLoad = teacherId => currentAssignments().filter(item =>
        String(item.teacher_id) === String(teacherId)
    ).length + state.homeroom.filter(item => String(item.teacher_id) === String(teacherId)).length
        + state.temporaryHrt.filter(item => String(item.covering_teacher_id) === String(teacherId)).length
        + state.teamLeads.filter(item => Number(item.lead_is_active) && String(item.lead_teacher_id) === String(teacherId)).length;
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
        fill(select, matches, teacher => `${teacher.display_name} (${teacher.username}) · ${teacherLoad(teacher.id)} current duties`, teacher => teacher.id,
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
    const updateTeamLeadSubjects = () => {
        const classId = byId("team-lead-class").value;
        const offeredSubjectIds = new Set((state.catalog?.offerings || [])
            .filter(item => Number(item.is_active) && String(item.academic_year_id) === activeYearId()
                && String(item.class_id) === classId)
            .map(item => String(item.subject_id)));
        const subjects = (state.catalog?.subjects || []).filter(item =>
            Number(item.is_active) && offeredSubjectIds.has(String(item.id))
        );
        fill(byId("team-lead-subject"), subjects, item => item.name, item => item.id,
            classId ? subjects.length ? "Select subject" : "No offered subjects" : "Choose a class first");
        byId("team-lead-subject").disabled = !classId || subjects.length === 0;
        renderTeamLeadAssignments();
    };
    const renderTeamLeadAssignments = () => {
        const list = byId("team-lead-assignment-list");
        const rows = [...state.teamLeads].sort((a, b) =>
            a.class_name.localeCompare(b.class_name) || a.subject_name.localeCompare(b.subject_name)
        );
        const mappedSubjects = new Set(rows.filter(item => Number(item.lead_is_active))
            .map(item => `${item.class_id}|${item.subject_id}`));
        const offeredSubjects = new Map();
        (state.catalog?.offerings || []).filter(item =>
            Number(item.is_active) && String(item.academic_year_id) === activeYearId()
        ).forEach(item => {
            const key = `${item.class_id}|${item.subject_id}`;
            if (!offeredSubjects.has(key)) {
                offeredSubjects.set(key, {
                    class_id: item.class_id, class_name: item.class_name,
                    subject_id: item.subject_id, subject_name: item.subject_name
                });
            }
        });
        const gaps = [...offeredSubjects.values()].filter(item => !mappedSubjects.has(`${item.class_id}|${item.subject_id}`));
        byId("team-lead-gap-count").textContent = String(gaps.length);
        const gapList = byId("team-lead-gaps");
        gapList.replaceChildren();
        if (!gaps.length) {
            const covered = document.createElement("p");
            covered.className = "text-sm font-semibold text-emerald-800";
            covered.textContent = "Every active class-subject offering has a lead.";
            gapList.append(covered);
        }
        gaps.forEach(item => {
            const tag = document.createElement("span");
            tag.className = "rounded-full border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-950";
            tag.textContent = `${item.class_name} · ${item.subject_name}`;
            gapList.append(tag);
        });
        list.replaceChildren();
        if (!rows.length) {
            const empty = document.createElement("p");
            empty.className = "text-sm text-bmjs-muted";
            empty.textContent = "No subject leads are assigned for this academic year.";
            list.append(empty);
        }
        rows.forEach(item => {
            const row = document.createElement("article");
            row.className = "rounded-xl border border-gray-100 p-3";
            const header = document.createElement("div");
            header.className = "flex items-start justify-between gap-3";
            const details = document.createElement("div");
            const title = document.createElement("p");
            title.className = "text-sm font-semibold";
            title.textContent = `${item.class_name} · ${item.subject_name}`;
            const lead = document.createElement("p");
            lead.className = "mt-1 text-xs text-bmjs-muted";
            lead.textContent = `Lead: ${item.lead_name}${Number(item.lead_is_active) ? "" : " (inactive account — assign a replacement)"}`;
            const assignedTeachers = [...new Map(currentAssignments()
                .filter(assignment => String(assignment.class_id) === String(item.class_id)
                    && String(assignment.subject_id) === String(item.subject_id))
                .map(assignment => [String(assignment.teacher_id), assignment.teacher_name])).values()];
            const members = document.createElement("p");
            members.className = "mt-2 text-xs text-bmjs-muted";
            members.textContent = assignedTeachers.length
                ? `Reviewing: ${assignedTeachers.join(", ")}`
                : "No active teachers currently teach this class and subject.";
            const ownResults = document.createElement("p");
            ownResults.className = "mt-1 text-xs font-medium text-violet-800";
            ownResults.textContent = "The lead’s own results go directly to Admin.";
            details.append(title, lead, members, ownResults);
            const remove = document.createElement("button");
            remove.type = "button";
            remove.className = "shrink-0 rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-50";
            remove.textContent = "Remove";
            remove.setAttribute("aria-label", `Remove ${item.class_name} ${item.subject_name} lead`);
            remove.addEventListener("click", async () => {
                if (!window.confirm(`Remove ${item.lead_name} as lead for ${item.class_name} · ${item.subject_name}?`)) return;
                remove.disabled = true;
                try {
                    await api("admin/team-leads", "POST", {
                        class_id: Number(item.class_id),
                        subject_id: Number(item.subject_id),
                        is_active: false
                    });
                    byId("team-lead-status").textContent = "Subject lead assignment removed.";
                    await load();
                } catch (failure) {
                    error("team-lead-error", failure.message);
                    remove.disabled = false;
                }
            });
            header.append(details, remove);
            row.append(header);
            list.append(row);
        });
    };
    const renderTeamLead = () => {
        fill(byId("team-lead-class"), classes(), item => item.name, item => item.id,
            classes().length ? "Select class" : "No active classes");
        const lead = byId("team-lead-select");
        const available = teachers().sort((a, b) => a.display_name.localeCompare(b.display_name));
        fill(lead, available, teacher => `${teacher.display_name} (${teacher.username})`, teacher => teacher.id,
            available.length ? "Select lead teacher" : "No active teachers");
        lead.disabled = available.length === 0;
        byId("save-team-lead").disabled = available.length === 0 || classes().length === 0;
        updateTeamLeadSubjects();
        renderTeamLeadAssignments();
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
        updateWorkloadPreview();
    };
    const updateWorkloadPreview = () => {
        const teacherId = byId("teacher-select").value;
        const preview = byId("assignment-workload-preview");
        if (!teacherId) {
            preview.textContent = "Select a teacher to preview their current and projected workload.";
            return;
        }
        const current = teacherLoad(teacherId);
        const assignedOfferings = new Set(currentAssignments()
            .filter(item => String(item.teacher_id) === teacherId)
            .map(item => String(item.offering_id)));
        const newDuties = selectedOfferings().filter(item => !assignedOfferings.has(String(item.id))).length;
        const projected = current + newDuties;
        const replacementCount = selectedOfferings().filter(item =>
            currentAssignments().some(assignment =>
                String(assignment.offering_id) === String(item.id) && String(assignment.teacher_id) !== teacherId
            )
        ).length;
        preview.textContent = `${current} current duty/duties → ${projected} after this assignment; `
            + `${newDuties} new subject assignment(s)${replacementCount ? ` will replace ${replacementCount} existing teacher assignment(s)` : ""}.`;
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
                if (!window.confirm(`Remove ${item.teacher_name} as HRT for ${item.class_name} · ${item.section_name}?`)) return;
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
    const renderTemporaryHrt = () => {
        const list = byId("temp-cover-list");
        list.replaceChildren();
        if (!state.temporaryHrt.length) {
            const empty = document.createElement("p");
            empty.className = "text-sm text-bmjs-muted";
            empty.textContent = "No temporary HRT coverage is scheduled.";
            list.append(empty);
            return;
        }
        state.temporaryHrt.forEach(item => {
            const row = document.createElement("article");
            row.className = "flex items-start justify-between gap-3 rounded-xl border border-blue-100 bg-blue-50/50 p-3";
            const details = document.createElement("div");
            const title = document.createElement("p");
            title.className = "text-sm font-semibold";
            title.textContent = `${item.class_name} · ${item.section_name} — ${item.covering_teacher_name}`;
            const period = document.createElement("p");
            period.className = "mt-1 text-xs text-bmjs-muted";
            period.textContent = `${item.starts_on} to ${item.ends_on} · covering ${item.regular_teacher_name}`;
            const reason = document.createElement("p");
            reason.className = "mt-1 text-xs text-bmjs-muted";
            reason.textContent = item.reason;
            details.append(title, period, reason);
            const cancel = document.createElement("button");
            cancel.type = "button";
            cancel.className = "rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs font-semibold text-red-700";
            cancel.textContent = "Cancel";
            cancel.addEventListener("click", async () => {
                if (!window.confirm(`Cancel ${item.covering_teacher_name}'s temporary HRT coverage for ${item.class_name} · ${item.section_name}?`)) return;
                cancel.disabled = true;
                try {
                    await api("teachers/homeroom-coverages", "POST", { cancel_id: Number(item.id) });
                    await load();
                } catch (failure) {
                    error("temp-cover-error", failure.message);
                    cancel.disabled = false;
                }
            });
            row.append(details, cancel);
            list.append(row);
        });
    };
    const teacherFilterRows = teacher => {
        const rows = [
            ...currentAssignments().filter(row => String(row.teacher_id) === String(teacher.id)),
            ...state.homeroom.filter(row => String(row.teacher_id) === String(teacher.id)),
            ...state.temporaryHrt.filter(row => String(row.covering_teacher_id) === String(teacher.id)),
            ...state.teamLeads.filter(row => Number(row.lead_is_active) && String(row.lead_teacher_id) === String(teacher.id))
        ];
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
        const assignedHrtSections = new Set(state.homeroom.map(item => String(item.section_id)));
        const hrtGaps = classes().flatMap(item => item.sections
            .filter(section => Number(section.is_active) && !assignedHrtSections.has(String(section.id)))
            .map(section => ({ class_name: item.name, section_name: section.name })));
        byId("hrt-gap-count").textContent = String(hrtGaps.length);
        const hrtGapList = byId("hrt-coverage-gaps");
        hrtGapList.replaceChildren();
        if (!hrtGaps.length) {
            const coveredHrt = document.createElement("span");
            coveredHrt.className = "text-sm font-semibold text-emerald-800";
            coveredHrt.textContent = "Every active section has an HRT.";
            hrtGapList.append(coveredHrt);
        }
        hrtGaps.forEach(item => {
            const tag = document.createElement("span");
            tag.className = "rounded-full border border-amber-200 bg-white px-3 py-1.5 text-xs font-semibold text-amber-950";
            tag.textContent = `${item.class_name} · ${item.section_name}`;
            hrtGapList.append(tag);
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
            const ownCovers = state.temporaryHrt.filter(item => String(item.covering_teacher_id) === String(teacher.id));
            const ownLeads = state.teamLeads.filter(item =>
                Number(item.lead_is_active) && String(item.lead_teacher_id) === String(teacher.id)
            );
            const assigned = own.length > 0 || ownHrt.length > 0 || ownCovers.length > 0 || ownLeads.length > 0;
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
            badge.textContent = assigned
                ? `${own.length} subject · ${ownHrt.length} HRT · ${ownLeads.length} lead · ${ownCovers.length} cover`
                : "No duties";
            header.append(identity, badge);
            card.append(header);
            if (!assigned) {
                const warning = document.createElement("p");
                warning.className = "mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-900";
                warning.textContent = "This teacher has no subject, HRT, Team Lead, or temporary-cover duties.";
                card.append(warning);
            }
            ownHrt.forEach(item => {
                const tag = document.createElement("p");
                tag.className = "mt-3 rounded-lg bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-900";
                tag.textContent = `HRT · ${item.class_name} · Section ${item.section_name}`;
                card.append(tag);
            });
            ownCovers.forEach(item => {
                const tag = document.createElement("p");
                tag.className = "mt-3 rounded-lg bg-cyan-50 px-3 py-2 text-xs font-semibold text-cyan-900";
                tag.textContent = `Temporary HRT cover · ${item.class_name} · Section ${item.section_name} · through ${item.ends_on}`;
                card.append(tag);
            });
            ownLeads.forEach(item => {
                const tag = document.createElement("p");
                tag.className = "mt-3 rounded-lg bg-violet-50 px-3 py-2 text-xs font-semibold text-violet-900";
                tag.textContent = `Team Lead · ${item.class_name} · ${item.subject_name}`;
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
                    if (!window.confirm(`Remove ${item.teacher_name} from ${item.class_name} · ${item.section_name} · ${item.subject_name}?`)) return;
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
    const csvCell = value => {
        let text = String(value ?? "");
        if (/^[\s]*[=+\-@]/.test(text)) text = "'" + text;
        return `"${text.replace(/"/g, '""')}"`;
    };
    const downloadCsv = (filename, rows) => {
        const content = "\uFEFF" + rows.map(row => row.map(csvCell).join(",")).join("\r\n");
        const url = URL.createObjectURL(new Blob([content], { type: "text/csv;charset=utf-8" }));
        const link = document.createElement("a");
        link.href = url;
        link.download = filename;
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 0);
    };
    const parseCsv = text => {
        const rows = [];
        let row = [];
        let cell = "";
        let quoted = false;
        for (let index = 0; index < text.length; index++) {
            const char = text[index];
            if (quoted) {
                if (char === '"' && text[index + 1] === '"') {
                    cell += '"';
                    index++;
                } else if (char === '"') {
                    quoted = false;
                } else {
                    cell += char;
                }
            } else if (char === '"') {
                if (cell.length) throw new Error("CSV contains an unexpected quote.");
                quoted = true;
            } else if (char === ",") {
                row.push(cell);
                cell = "";
            } else if (char === "\n" || char === "\r") {
                if (char === "\r" && text[index + 1] === "\n") index++;
                row.push(cell);
                if (row.some(value => value.trim() !== "")) rows.push(row);
                row = [];
                cell = "";
            } else {
                cell += char;
            }
        }
        if (quoted) throw new Error("CSV has an unclosed quoted field.");
        if (cell.length || row.length) {
            row.push(cell);
            if (row.some(value => value.trim() !== "")) rows.push(row);
        }
        return rows;
    };
    const importAssignmentsCsv = async file => {
        byId("assignment-import-status").textContent = `Reading ${file.name}…`;
        const rows = parseCsv((await file.text()).replace(/^\uFEFF/, ""));
        const headers = rows.shift()?.map(value => value.trim().toLocaleLowerCase());
        const required = ["class_name", "section_name", "subject_name", "teacher_username"];
        if (!headers || required.some((header, index) => headers[index] !== header) || headers.length !== required.length) {
            throw new Error("CSV headers must be: class_name, section_name, subject_name, teacher_username.");
        }
        if (!rows.length || rows.length > 500) throw new Error("CSV must contain between 1 and 500 assignment rows.");
        const normalized = value => String(value).trim().toLocaleLowerCase();
        const activeOfferings = (state.catalog?.offerings || []).filter(item =>
            Number(item.is_active) && String(item.academic_year_id) === activeYearId());
        const assignments = [];
        const uniqueByOffering = new Map();
        const errors = [];
        rows.forEach((row, index) => {
            if (row.length !== required.length || row.some(value => !value.trim())) {
                errors.push(`Row ${index + 2}: all four columns are required.`);
                return;
            }
            const [className, sectionName, subjectName, username] = row.map(normalized);
            const offeringMatches = activeOfferings.filter(item =>
                normalized(item.class_name) === className && normalized(item.section_name) === sectionName &&
                normalized(item.subject_name) === subjectName);
            const teacher = teachers().find(item => normalized(item.username) === username);
            if (offeringMatches.length !== 1) {
                errors.push(`Row ${index + 2}: class, section, and subject must match one active offering.`);
                return;
            }
            if (!teacher) {
                errors.push(`Row ${index + 2}: teacher username is not an active teacher.`);
                return;
            }
            const offeringId = String(offeringMatches[0].id);
            if (uniqueByOffering.has(offeringId) && uniqueByOffering.get(offeringId) !== String(teacher.id)) {
                errors.push(`Row ${index + 2}: this offering is assigned to more than one teacher in the CSV.`);
                return;
            }
            if (uniqueByOffering.has(offeringId)) return;
            uniqueByOffering.set(offeringId, String(teacher.id));
            assignments.push({ offering_id: Number(offeringId), teacher_id: Number(teacher.id) });
        });
        if (errors.length) throw new Error(errors.slice(0, 8).join("\n") + (errors.length > 8 ? `\n…and ${errors.length - 8} more error(s).` : ""));
        const replacements = currentAssignments().filter(item =>
            uniqueByOffering.has(String(item.offering_id)) &&
            uniqueByOffering.get(String(item.offering_id)) !== String(item.teacher_id));
        if (replacements.length && !window.confirm(
            `This import replaces ${replacements.length} current assignment(s). Draft and returned results will be handed over with their history. Continue?`
        )) {
            byId("assignment-import-status").textContent = "Import cancelled.";
            return;
        }
        const result = await api("admin/assignment-import", "POST", { assignments });
        byId("assignment-import-status").textContent = `Imported ${result.assignment_count} assignment(s) atomically.`;
        await load();
    };
    const loadWorkload = async () => {
        byId("workload-error").classList.add("hidden");
        const yearId = byId("workload-year").value;
        if (!yearId) return;
        try {
            const data = await api(`admin/assignment-summary&academic_year_id=${encodeURIComponent(yearId)}`);
            state.workload = data;
            const rows = byId("workload-rows");
            rows.replaceChildren();
            if (!data.teachers.length) {
                const row = document.createElement("tr");
                const cell = document.createElement("td");
                cell.colSpan = 6;
                cell.className = "px-5 py-5 text-sm text-bmjs-muted";
                cell.textContent = "No teacher workload data is available for this academic year.";
                row.append(cell);
                rows.append(row);
            }
            data.teachers.forEach(item => {
                const row = document.createElement("tr");
                const values = [
                    `${item.teacher_name}${Number(item.is_active) ? "" : " (inactive)"}`,
                    item.subject_offerings, item.classes, item.sections, item.hrt_duties, item.subject_leads
                ];
                values.forEach((value, index) => {
                    const cell = document.createElement("td");
                    cell.className = `px-5 py-3 ${index ? "tabular-nums" : "font-semibold"}`;
                    cell.textContent = String(value);
                    row.append(cell);
                });
                rows.append(row);
            });
            const conflicts = byId("workload-conflicts");
            conflicts.replaceChildren();
            const conflictRows = [
                ...data.conflicts.map(item => ({ ...item, label: "Subject" })),
                ...(data.hrt_conflicts || []).map(item => ({ ...item, label: "HRT" }))
            ];
            conflicts.classList.toggle("hidden", conflictRows.length === 0);
            if (conflictRows.length) {
                const title = document.createElement("p");
                title.className = "font-bold";
                title.textContent = `${conflictRows.length} assignment conflict(s) need attention:`;
                const list = document.createElement("ul");
                list.className = "mt-2 list-disc pl-5";
                conflictRows.forEach(item => {
                    const line = document.createElement("li");
                    line.textContent = `${item.label} · ${item.class_name} · ${item.section_name}${item.subject_name ? ` · ${item.subject_name}` : ""}: ${item.teacher_names}`;
                    list.append(line);
                });
                conflicts.append(title, list);
            }
            const turnaround = byId("team-turnaround");
            turnaround.replaceChildren();
            if (!data.team_turnaround.length) {
                const empty = document.createElement("p");
                empty.className = "text-sm text-bmjs-muted";
                empty.textContent = "No completed Team Lead reviews are recorded for this academic year.";
                turnaround.append(empty);
            }
            data.team_turnaround.forEach(item => {
                const card = document.createElement("article");
                card.className = "rounded-xl border border-gray-100 p-3";
                const name = document.createElement("p");
                name.className = "text-sm font-semibold";
                name.textContent = item.teacher_name;
                const meta = document.createElement("p");
                meta.className = "mt-1 text-xs text-bmjs-muted";
                const minutes = Number(item.average_minutes || 0);
                const duration = minutes >= 60 ? `${(minutes / 60).toFixed(1)} hours` : `${Math.round(minutes)} minutes`;
                meta.textContent = `${item.reviewed_count} review(s) · average ${duration}`;
                card.append(name, meta);
                turnaround.append(card);
            });
        } catch (failure) {
            error("workload-error", failure.message || "Workload summary could not be loaded.");
            byId("workload-error").classList.remove("hidden");
        }
    };
    const renderHistory = () => {
        const list = byId("assignment-history-list");
        list.replaceChildren();
        if (!state.history.length) {
            const empty = document.createElement("p");
            empty.className = "text-sm text-bmjs-muted";
            empty.textContent = "No assignment changes match this search.";
            list.append(empty);
        }
        state.history.forEach(item => {
            const card = document.createElement("article");
            card.className = "rounded-xl border border-gray-100 p-3";
            const title = document.createElement("p");
            title.className = "text-sm font-semibold";
            title.textContent = `${item.action.replaceAll("_", " ")} · ${item.actor_name || item.actor_role}`;
            const date = document.createElement("p");
            date.className = "mt-1 text-xs text-bmjs-muted";
            date.textContent = item.created_at;
            const details = document.createElement("p");
            details.className = "mt-1 break-words text-xs text-bmjs-muted";
            details.textContent = typeof item.details === "string" ? item.details : JSON.stringify(item.details || {});
            card.append(title, date, details);
            list.append(card);
        });
        byId("assignment-history-more").classList.toggle("hidden", !state.historyCursor);
    };
    const loadHistory = async (append = false) => {
        if (!append) {
            state.history = [];
            state.historyCursor = null;
        }
        const params = new URLSearchParams({ limit: "50" });
        const search = byId("assignment-history-search").value.trim();
        if (search) params.set("search", search);
        if (append && state.historyCursor) params.set("before_id", String(state.historyCursor));
        try {
            const data = await api(`admin/assignment-history&${params.toString()}`);
            state.history = append ? [...state.history, ...data.events] : data.events;
            state.historyCursor = data.next_cursor;
            renderHistory();
        } catch (failure) {
            byId("assignment-history-list").textContent = failure.message || "Assignment history could not be loaded.";
        }
    };
    const previewRollover = async () => {
        const sourceId = byId("rollover-source-year").value;
        const status = byId("rollover-status");
        const apply = byId("apply-rollover");
        state.rolloverPreview = null;
        apply.disabled = true;
        if (!sourceId) {
            status.textContent = "Choose a source academic year.";
            return;
        }
        try {
            const data = await api(`admin/assignment-rollover&source_year_id=${encodeURIComponent(sourceId)}`);
            state.rolloverPreview = data.preview;
            const counts = data.preview.counts;
            const skipped = Object.entries(data.preview.skipped).filter(([, count]) => Number(count));
            status.textContent = `Preview: ${counts.subject} subject, ${counts.homeroom} HRT, and ${counts.lead} lead assignment(s) can be copied.`
                + (skipped.length ? ` Skipped: ${skipped.map(([reason, count]) => `${count} ${reason.replaceAll("_", " ")}`).join(", ")}.` : "");
            apply.disabled = counts.subject + counts.homeroom + counts.lead === 0;
        } catch (failure) {
            status.textContent = failure.message || "Assignment rollover preview failed.";
        }
    };

    const replacement = byId("replace-form");
    let replacementToken = null;
    const resetReplacement = () => {
        replacementToken = null;
        byId("replace-apply").hidden = true;
        byId("replace-preview").classList.add("hidden");
        byId("replace-message").textContent = "";
    };
    const fillReplacements = () => {
        if (!replacement) return;
        resetReplacement();
        const label = teacher => teacher.display_name + " (" + teacher.username + ")";
        fill(byId("replace-from"), teachers(), label, t => t.id, "Select outgoing teacher");
        fill(byId("replace-to"), teachers().filter(t => String(t.id) !== byId("replace-from").value),
            label, t => t.id, "Select incoming teacher");
    };
    const replaceTeacher = async apply => {
        if (apply && !replacementToken) return;
        const payload = {from: byId("replace-from").value, to: byId("replace-to").value, apply, preview: replacementToken};
        for (const field of ["subjects","homeroom","leads","deactivate"]) payload[field] = byId("replace-" + field).checked;
        const message = byId("replace-message");
        resetReplacement();
        for (const item of replacement.elements) item.disabled = true;
        message.textContent = apply ? "Transferring duties…" : "Checking duties…";
        try {
            const plan = await api("admin/replace-teacher", "POST", payload);
            const names = plan.from.display_name + " → " + plan.to.display_name;
            if (plan.applied) {
                replacement.reset();
                byId("replace-from").value = byId("replace-to").value = "";
                await load();
                message.textContent = names + " · Transfer complete." + (plan.deactivate ? " Outgoing account deactivated." : " Both accounts remain active.");
                return;
            }
            const preview = byId("replace-preview");
            preview.replaceChildren();
            const line = text => {
                const p = document.createElement("p");
                p.textContent = text;
                preview.append(p);
            };
            line(names + " · " + plan.year.name + " · Effective " + plan.year.effective_date);
            const duties = plan.duties;
            duties.subject_assignments.forEach(r => line(r.class_name + " · " + r.section_name + " · " + r.subject_name));
            duties.homeroom_assignments.forEach(r => line("HRT · " + r.class_name + " · " + r.section_name));
            duties.temporary_homeroom_coverages.forEach(r => line("Temporary HRT · Section #" + r.section_id + " · " + r.starts_on + " to " + r.ends_on));
            duties.subject_leads.forEach(r => line("Team lead · " + r.class_name + " · " + r.subject_name));
            const r = plan.results;
            line("Unfinished results to transfer · " + (r.draft || 0) + " draft, " + (r.returned || 0) + " returned");
            line("Original attribution preserved · " + (r.approved || 0) + " approved, " + (r.submitted || 0) + " submitted");
            line(plan.deactivate ? "The outgoing account will be deactivated." : "Both accounts will remain active.");
            preview.classList.remove("hidden");
            message.textContent = "";
            replacementToken = plan.preview;
            byId("replace-apply").hidden = false;
        } catch (failure) {
            message.textContent = failure.message || "Unable to process this transfer. Reload and check the assignments.";
        } finally {
            for (const item of replacement.elements) item.disabled = false;
        }
    };
    if (replacement) {
        replacement.addEventListener("change", fillReplacements);
        replacement.addEventListener("submit", event => { event.preventDefault(); replaceTeacher(false); });
        byId("replace-apply").addEventListener("click", () => replaceTeacher(true));
    }
    const load = async () => {
        try {
            const [catalog, assignments, homeroom, teamLeads, temporaryHrt] = await Promise.all([
                api("school/catalog"), api("admin/assignments"), api("teachers/homeroom"),
                api("admin/team-leads"), api("teachers/homeroom-coverages")
            ]);
            state.catalog = catalog;
            state.teachers = catalog.users.filter(item => item.role === "teacher");
            state.assignments = assignments.assignments || [];
            state.homeroom = homeroom.homeroom_assignments || [];
            state.teamLeads = teamLeads.assignments || [];
            state.temporaryHrt = temporaryHrt.coverages || [];
            const availableClasses = classes();
            fill(byId("class-select"), availableClasses, item => item.name, item => item.id, "Select class");
            fill(byId("hrt-class"), availableClasses, item => item.name, item => item.id, "Select class");
            fill(byId("temp-cover-class"), availableClasses, item => item.name, item => item.id, "Select class");
            const years = catalog.academic_years || [];
            fill(byId("workload-year"), years, item => `${item.name} (${item.status})`, item => item.id, "Select year");
            if (!byId("workload-year").value && catalog.active_academic_year?.id) {
                byId("workload-year").value = String(catalog.active_academic_year.id);
            }
            fill(byId("rollover-source-year"), years.filter(item => item.status !== "active"),
                item => `${item.name} (${item.status})`, item => item.id, "Select source year");
            byId("rollover-source-year").disabled = !catalog.active_academic_year ||
                !years.some(item => item.status !== "active");
            fill(byId("temp-cover-teacher"), teachers(),
                teacher => `${teacher.display_name} (${teacher.username})`, teacher => teacher.id, "Select covering teacher");
            const now = new Date();
            const today = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, "0"), String(now.getDate()).padStart(2, "0")].join("-");
            if (!byId("temp-cover-start").value) byId("temp-cover-start").value = today;
            if (!byId("temp-cover-end").value) byId("temp-cover-end").value = today;
            const currentOfferings = (catalog.offerings || []).filter(item =>
                Number(item.is_active) && String(item.academic_year_id) === activeYearId()
            );
            fillReplacements();
            renderTeacherSearches();
            renderTeamLead();
            updateAssignmentSections();
            selectedClassSections(byId("hrt-class").value, "hrt-section");
            selectedClassSections(byId("temp-cover-class").value, "temp-cover-section");
            if (!currentOfferings.length) {
                byId("action-error").textContent = "No active subject offerings exist for the current academic year.";
                byId("action-error").classList.remove("hidden");
            }
            hrtFilters?.populate(state.homeroom);
            const covered = new Set(currentAssignments().map(item => `${item.section_id}|${item.subject_id}`));
            coverageFilters?.populate(currentOfferings.filter(item => !covered.has(`${item.section_id}|${item.subject_id}`)));
            teacherFilters?.populate(teachers().flatMap(teacherFilterRows));
            renderHrt();
            renderTemporaryHrt();
            render();
            await Promise.all([loadWorkload(), loadHistory(false)]);
        } catch (failure) {
            error("page-error", failure.message || "Unable to load teacher assignments.");
        }
    };
    byId("class-select").addEventListener("change", updateAssignmentSections);
    byId("section-select").addEventListener("change", updateSubjectOptions);
    byId("subject-select").addEventListener("change", updateSelectionStatus);
    byId("hrt-class").addEventListener("change", () => selectedClassSections(byId("hrt-class").value, "hrt-section"));
    byId("temp-cover-class").addEventListener("change", () =>
        selectedClassSections(byId("temp-cover-class").value, "temp-cover-section"));
    byId("team-lead-class").addEventListener("change", updateTeamLeadSubjects);
    byId("workload-year").addEventListener("change", loadWorkload);
    byId("assignment-history-search").addEventListener("input", () => loadHistory(false));
    byId("assignment-history-more").addEventListener("click", () => loadHistory(true));
    byId("rollover-source-year").addEventListener("change", () => {
        byId("rollover-status").textContent = "";
        byId("apply-rollover").disabled = true;
        state.rolloverPreview = null;
    });
    byId("preview-rollover").addEventListener("click", previewRollover);
    byId("apply-rollover").addEventListener("click", async () => {
        if (!state.rolloverPreview) return;
        const sourceId = byId("rollover-source-year").value;
        if (!window.confirm("Copy the previewed assignments into empty slots in the active year? Existing assignments will not be overwritten.")) return;
        const button = byId("apply-rollover");
        button.disabled = true;
        try {
            const result = await api("admin/assignment-rollover", "POST", { source_year_id: Number(sourceId) });
            await load();
            byId("rollover-status").textContent = `Copied ${result.copied.subject} subject, ${result.copied.homeroom} HRT, and ${result.copied.lead} lead assignment(s).`;
            state.rolloverPreview = null;
        } catch (failure) {
            byId("rollover-status").textContent = failure.message || "Assignment rollover failed.";
            button.disabled = false;
        }
    });
    byId("teacher-filter").addEventListener("input", render);
    byId("teacher-select").addEventListener("change", updateWorkloadPreview);
    byId("teacher-search").addEventListener("input", () =>
        renderTeacherOptions("teacher-search", "teacher-select", "teacher-search-status", "Select teacher"));
    byId("hrt-search").addEventListener("input", () =>
        renderTeacherOptions("hrt-search", "hrt-teacher", "hrt-search-status", "Select HRT teacher"));
    byId("assignment-template").addEventListener("click", () => downloadCsv(
        "teacher-assignments-template.csv",
        [["class_name", "section_name", "subject_name", "teacher_username"]]
    ));
    byId("assignment-export").addEventListener("click", () => {
        const rows = [["class_name", "section_name", "subject_name", "teacher_username"]];
        currentAssignments().forEach(item => rows.push([
            item.class_name, item.section_name, item.subject_name, item.teacher_username || item.username || item.teacher_id
        ]));
        downloadCsv("teacher-assignments.csv", rows);
    });
    byId("assignment-import-file").addEventListener("change", async event => {
        const input = event.currentTarget;
        const file = input.files?.[0];
        if (!file) return;
        try {
            await importAssignmentsCsv(file);
        } catch (failure) {
            byId("assignment-import-status").textContent = failure.message || "Assignment CSV import failed.";
        } finally {
            input.value = "";
        }
    });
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
        const replacements = state.homeroom.filter(item =>
            Number(item.academic_year_id) === Number(activeYearId()) &&
            (String(item.section_id) === sectionId || String(item.teacher_id) === teacherId) &&
            (String(item.section_id) !== sectionId || String(item.teacher_id) !== teacherId)
        );
        if (replacements.length) {
            const details = replacements.map(item =>
                `${item.class_name} · ${item.section_name} — ${item.teacher_name}`
            );
            if (!window.confirm("This change replaces these existing HRT assignment(s):\n\n" + details.join("\n"))) return;
        }
        const button = byId("add-hrt");
        button.disabled = true;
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
        } finally {
            button.disabled = false;
        }
    });
    byId("add-temp-cover").addEventListener("click", async () => {
        byId("temp-cover-error").classList.add("hidden");
        const sectionId = byId("temp-cover-section").value;
        const teacherId = byId("temp-cover-teacher").value;
        const startsOn = byId("temp-cover-start").value;
        const endsOn = byId("temp-cover-end").value;
        const reason = byId("temp-cover-reason").value.trim();
        if (!sectionId || !teacherId || !startsOn || !endsOn || startsOn > endsOn || !reason) {
            error("temp-cover-error", "Select a section and covering teacher, enter a valid date range, and provide a reason.");
            return;
        }
        const button = byId("add-temp-cover");
        button.disabled = true;
        try {
            await api("teachers/homeroom-coverages", "POST", {
                academic_year_id: Number(activeYearId()), section_id: Number(sectionId),
                covering_teacher_id: Number(teacherId), starts_on: startsOn, ends_on: endsOn, reason
            });
            byId("temp-cover-reason").value = "";
            byId("temp-cover-error").classList.add("hidden");
            await load();
        } catch (failure) {
            error("temp-cover-error", failure.message);
        } finally {
            button.disabled = false;
        }
    });
    byId("save-team-lead").addEventListener("click", async () => {
        byId("team-lead-error").classList.add("hidden");
        byId("team-lead-status").textContent = "";
        const classId = byId("team-lead-class").value;
        const subjectId = byId("team-lead-subject").value;
        const leadId = byId("team-lead-select").value;
        if (!classId || !subjectId || !leadId) {
            error("team-lead-error", "Choose a class, subject, and lead teacher.");
            return;
        }
        const existing = state.teamLeads.find(item =>
            String(item.class_id) === classId && String(item.subject_id) === subjectId
        );
        if (existing && String(existing.lead_teacher_id) !== leadId &&
            !window.confirm(`Replace ${existing.lead_name} with the selected lead for this class and subject?`)) return;
        const button = byId("save-team-lead");
        button.disabled = true;
        try {
            await api("admin/team-leads", "POST", {
                class_id: Number(classId),
                subject_id: Number(subjectId),
                lead_teacher_id: Number(leadId),
                is_active: true
            });
            byId("team-lead-status").textContent = "Subject lead assignment saved.";
            await load();
        } catch (failure) {
            error("team-lead-error", failure.message);
        } finally {
            button.disabled = teachers().length === 0 || classes().length === 0;
        }
    });
    load();
})();
