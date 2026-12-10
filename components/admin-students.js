(() => {
    const byId = id => document.getElementById(id);
    const ids = [
        "search", "class-filter", "section-filter", "subject-filter", "teacher-filter",
        "status-filter", "student-rows", "empty-state", "result-count", "student-dialog",
        "student-form", "record-id", "full-name", "admission-number", "student-phone", "student-class",
        "student-section", "student-status", "student-status-date", "student-reason", "form-title", "form-error", "page-error"
    ];
    const refs = Object.fromEntries(ids.map(id => [id, document.getElementById(id)]));
    const admissions = document.body.dataset.studentAdmissions === "true";
    let dashboardLink = admissions ? new URLSearchParams(window.location.search) : null;
    const familyInputs = [...refs["student-form"].querySelectorAll("[data-family-field]")];
    const fatherStatus = byId("father-status");
    const motherStatus = byId("mother-status");
    const guardianFieldset = byId("guardian-fieldset");
    const fatherFieldset = byId("father-fieldset");
    const motherFieldset = byId("mother-fieldset");
    const saveStudent = refs["student-form"].querySelector('button[type="submit"]');
    const photoFile = byId("student-photo-file");
    const photoPreview = byId("student-photo-preview");
    const removePhoto = byId("student-remove-photo");
    const removePhotoLabel = byId("student-photo-remove");
    const state = { catalog: null, students: [], assignments: [], selected: new Map(), visible: [], loadedYear: null, linkedStudent: null };
    const activeYear = () => String(state.catalog?.active_academic_year?.id ?? "");
    const editingActiveYear = () => state.loadedYear !== null && state.loadedYear === activeYear()
        && state.loadedYear === byId("student-year").value;
    const filterClasses = () => editingActiveYear() ? classes() : state.catalog.classes;
    const updateSelection = () => {
        const count = state.selected.size;
        byId("bulk-actions").hidden = count === 0 || !editingActiveYear();
        byId("selection-count").textContent = count + " selected";
        const visible = state.visible.filter(student => student.status === "active");
        const checked = visible.filter(student => state.selected.has(student.id)).length;
        const all = byId("select-visible");
        all.disabled = !visible.length || !editingActiveYear();
        all.checked = visible.length > 0 && visible.length === checked;
        all.indeterminate = checked > 0 && checked < checked.length;
    };
    const showError = (target, message) => {
        target.textContent = message;
        target.classList.remove("hidden");
    };
    const formatCnic = value => {
        const digits = String(value || "").replace(/\D/g, "");
        return digits.length === 13
            ? `${digits.slice(0, 5)}-${digits.slice(5, 12)}-${digits.slice(12)}`
            : String(value || "");
    };
    const request = async (path, method = "GET", body = null) => {
        const headers = { Accept: "application/json" };
        if (body !== null) {
            const tokenResponse = await fetch("api.php?path=auth/csrf", {
                credentials: "same-origin", headers
            });
            const token = await tokenResponse.json();
            if (!tokenResponse.ok) throw new Error(token.error || "Unable to start a secure request.");
            if (!(body instanceof FormData)) headers["Content-Type"] = "application/json";
            headers["X-CSRF-Token"] = token.csrf_token;
        }
        const response = await fetch(`api.php?path=${path}`, {
            method, credentials: "same-origin", headers,
            ...(body === null ? {} : { body: body instanceof FormData ? body : JSON.stringify(body) })
        });
        const data = await response.json().catch(() => {
            throw new Error(`The server could not process this student request (HTTP ${response.status}). Please try again.`);
        });
        if (!response.ok) throw new Error(data.error || `Request failed (${response.status}).`);
        return data;
    };
    const fill = (select, items, placeholder) => {
        const previous = select.value;
        select.replaceChildren(new Option(placeholder, ""));
        items.forEach(item => select.add(new Option(item.label, String(item.value))));
        if (items.some(item => String(item.value) === previous)) select.value = previous;
    };
    const classes = () => state.catalog.classes.filter(item => Number(item.is_active));
    const sectionsForClass = classId => classes()
        .find(item => String(item.id) === String(classId))?.sections.filter(section => Number(section.is_active)) || [];
    const sections = classId => classes()
        .find(item => String(item.id) === String(classId))
        ?.sections.filter(section => Number(section.is_active))
        .map(section => ({ label: section.name, value: section.id })) || [];
    const statusLabel = status => ({
        active: "Enrolled", inactive: "Inactive", sor: "SOR (Struck Off Register)", withdrawn: "SOR (Struck Off Register)",
        transferred: "Transferred", graduated: "Graduated"
    })[status] || status;
    const activeAssignments = () => state.assignments.filter(item =>
        Number(item.is_active) && Number(item.offering_is_active) &&
        String(item.academic_year_id) === String(state.catalog.active_academic_year?.id)
    );
    const activeOfferings = () => (state.catalog.offerings || []).filter(item =>
        Number(item.is_active) &&
        String(item.academic_year_id) === String(state.catalog.active_academic_year?.id)
    );
    const render = () => {
        const query = refs.search.value.trim().toLocaleLowerCase();
        const classId = refs["class-filter"].value;
        const sectionId = refs["section-filter"].value;
        const subjectId = refs["subject-filter"].value;
        const teacherId = refs["teacher-filter"].value;
        const status = refs["status-filter"].value;
        const offeringAssignments = activeAssignments();
        const subjectOfferings = activeOfferings();
        const visible = state.students.filter(student => {
            const studentAssignments = offeringAssignments.filter(item =>
                String(item.class_id) === String(student.class_id) &&
                String(item.section_id) === String(student.section_id)
            );
            const subjectMatches = !subjectId || subjectOfferings.some(item =>
                String(item.section_id) === String(student.section_id) &&
                String(item.subject_id) === subjectId
            );
            const teacherMatches = !teacherId || studentAssignments.some(item =>
                String(item.teacher_id) === teacherId
            );
            const searchMatches = state.linkedStudent ? String(student.id) === state.linkedStudent
                : !query || `${student.full_name} ${student.admission_number}`.toLocaleLowerCase().includes(query);
            return searchMatches &&
                (!classId || String(student.class_id) === classId) &&
                (!sectionId || String(student.section_id) === sectionId) &&
                (!status || student.status === status) && subjectMatches && teacherMatches;
        });
        state.visible = visible;
        refs["student-rows"].replaceChildren();
        visible.forEach(student => {
            const row = document.createElement("tr");
            row.className = "hover:bg-gray-50/70";
            const name = document.createElement("td");
            name.className = "px-5 py-4 font-semibold";
            const identity = document.createElement("div");
            identity.className = "flex items-center gap-3";
            const avatar = document.createElement("span");
            avatar.className = "student-avatar";
            avatar.setAttribute("aria-hidden", "true");
            avatar.textContent = student.full_name.trim().split(/\s+/).slice(0, 2).map(word => word[0]).join("").toUpperCase();
            if (Number(student.has_photo)) {
                const photo = document.createElement("img");
                photo.alt = "";
                photo.loading = "lazy";
                photo.src = `api.php?path=students/${student.id}/photo`;
                photo.addEventListener("error", () => photo.remove());
                avatar.append(photo);
            }
            identity.append(avatar, student.full_name);
            name.append(identity);
            const admission = document.createElement("td");
            admission.className = "px-5 py-4 font-mono text-xs";
            admission.textContent = student.admission_number;
            const phone = document.createElement("td");
            phone.className = "px-5 py-4";
            phone.textContent = student.phone || "—";
            const placement = document.createElement("td");
            placement.className = "px-5 py-4";
            placement.textContent = `${student.class_name} · ${student.section_name}`;
            const status = document.createElement("td");
            status.className = "px-5 py-4";
            status.textContent = statusLabel(student.status);
            const action = document.createElement("td");
            action.className = "px-5 py-3 text-right";
            const button = document.createElement("button");
            button.type = "button";
            button.className = "rounded-lg border border-gray-200 px-3 py-2 text-xs font-bold text-bmjs-maroon hover:bg-gray-50";
            button.textContent = "Edit";
            button.addEventListener("click", () => openForm(student));
            const details = document.createElement("button");
            details.type = "button";
            details.className = button.className;
            details.textContent = "Details";
            details.dataset.studentDetails = String(student.id);
            details.setAttribute("aria-label", "Details for " + student.full_name);
            const actions = document.createElement("div");
            actions.className = "flex justify-end gap-2";
            actions.append(details);
            if (editingActiveYear()) actions.append(button);
            action.append(actions);
            const selection = document.createElement("td");
            selection.className = "px-4 py-4";
            if (editingActiveYear() && student.status === "active") {
                const checkbox = document.createElement("input");
                checkbox.type = "checkbox";
                checkbox.setAttribute("aria-label", "Select " + student.full_name);
                checkbox.checked = state.selected.has(student.id);
                checkbox.addEventListener("change", () => {
                    if (checkbox.checked) state.selected.set(student.id, student.section_id);
                    else state.selected.delete(student.id);
                    updateSelection();
                });
                selection.append(checkbox);
            }
            if (!editingActiveYear()) action.replaceChildren();
            row.append(selection, name, admission, phone, placement, status, action);
            refs["student-rows"].append(row);
        });
        refs["result-count"].textContent = `${visible.length} of ${state.students.length} students`;
        refs["empty-state"].classList.toggle("hidden", visible.length > 0);
        updateSelection();
    };
    const updateFilterSections = () => {
        const classId = refs["class-filter"].value;
        const choices = filterClasses().find(item => String(item.id) === classId)?.sections || [];
        fill(refs["section-filter"], choices.filter(section => !editingActiveYear() || Number(section.is_active))
            .map(section => ({ label: section.name, value: section.id })), classId ? "All sections" : "Select a class first");
        refs["section-filter"].disabled = !classId;
    };
    const updateFormSections = () => fill(refs["student-section"],
        sectionsForClass(refs["student-class"].value).map(section => ({ label: section.name, value: section.id })),
        refs["student-class"].value ? "Select section" : "Select a class first");
    let editRequest = 0;
    const openForm = async student => {
        if (!editingActiveYear()) return;
        const sequence = ++editRequest;
        const status = byId("family-load-status");
        refs["student-form"].reset();
        photoPreview.hidden = removePhotoLabel.hidden = true;
        photoPreview.removeAttribute("src");
        saveStudent.disabled = Boolean(student);
        for (const input of familyInputs) input.disabled = Boolean(student);
        status.textContent = student ? "Loading family details…" : "";
        refs["form-error"].classList.add("hidden");
        refs["record-id"].value = student ? String(student.id) : "";
        refs["form-title"].textContent = student ? "Edit student" : "Add student";
        if (student) {
            refs["full-name"].value = student.full_name;
            refs["admission-number"].value = student.admission_number;
            refs["student-phone"].value = student.phone || "";
            byId("student-birth-date").value = student.date_of_birth || "";
            byId("student-gender").value = student.gender || "";
            byId("father-status").value = student.father_status || "alive";
            byId("mother-status").value = student.mother_status || "alive";
            refs["student-class"].value = String(student.class_id);
            refs["student-status"].value = student.status;
            refs["student-status-date"].value = student.ends_on || "";
        } else {
            refs["student-status"].value = "active";
            byId("father-status").value = "alive";
            byId("mother-status").value = "alive";
        }
        updateFormSections();
        if (student) refs["student-section"].value = String(student.section_id);
        updateGuardianVisibility();
        refs["student-dialog"].showModal();
        if (!student) return;
        try {
            const { family, has_photo } = await request(`students/${student.id}/family`);
            if (sequence !== editRequest || !refs["student-dialog"].open) return;
            for (const input of familyInputs) {
                const value = family[input.dataset.familyField];
                input.value = input.dataset.familyField.includes("_cnic") ? formatCnic(value) : value || "";
                input.disabled = false;
            }
            byId("father-status").value = family.father_status || "alive";
            byId("mother-status").value = family.mother_status || "alive";
            updateGuardianVisibility();
            if (has_photo) {
                photoPreview.src = `api.php?path=students/${student.id}/photo`;
                photoPreview.hidden = removePhotoLabel.hidden = false;
            }
            saveStudent.disabled = false;
        } catch (error) {
            if (sequence === editRequest) showError(refs["form-error"], error.message);
        } finally {
            if (sequence === editRequest) status.textContent = "";
        }
    };
    const updateGuardianVisibility = () => {
        const fatherAlive = fatherStatus.value === "alive";
        const motherAlive = motherStatus.value === "alive";
        const showGuardian = !fatherAlive || !motherAlive;
        guardianFieldset.hidden = !showGuardian;
        const guardianInputs = guardianFieldset.querySelectorAll("input");
        guardianInputs.forEach(input => {
            const field = input.dataset.familyField;
            input.required = showGuardian && ["guardian_name", "guardian_phone", "guardian_relationship"].includes(field);
            input.disabled = !showGuardian;
        });
        const fatherInputs = fatherFieldset.querySelectorAll("input");
        const motherInputs = motherFieldset.querySelectorAll("input");
        fatherFieldset.hidden = !fatherAlive;
        motherFieldset.hidden = !motherAlive;
        fatherInputs.forEach(input => {
            const field = input.dataset.familyField;
            input.required = fatherAlive && (field === "father_name" || field === "father_phone");
            input.disabled = !fatherAlive;
        });
        motherInputs.forEach(input => {
            const field = input.dataset.familyField;
            input.required = motherAlive && (field === "mother_name" || field === "mother_phone");
            input.disabled = !motherAlive;
        });
    };
    // Listen for status changes
    fatherStatus.addEventListener("change", updateGuardianVisibility);
    motherStatus.addEventListener("change", updateGuardianVisibility);
    let rosterRequest = 0;
    const loadRoster = async () => {
        const sequence = ++rosterRequest;
        const year = byId("student-year").value;
        const rows = await request(year ? "students&academic_year_id=" + encodeURIComponent(year) : "students");
        if (sequence !== rosterRequest) return;
        state.loadedYear = year;
        state.students = rows.students || [];
        const active = editingActiveYear();
        byId("add-student").disabled = !active;
        byId("student-import-file").disabled = !active;
        for (const id of ["teacher-filter", "subject-filter"]) {
            refs[id].disabled = !active;
            if (!active) refs[id].value = "";
        }
        fill(refs["class-filter"], filterClasses().map(item => ({ label: item.name, value: item.id })), "All classes");
        updateFilterSections();
        render();
    };
    refs["student-rows"].addEventListener("admission-enrolled", () => {
        loadRoster().catch(error => showError(refs["page-error"], error.message));
    });
    const load = async () => {
        try {
            const [catalog, assignments] = await Promise.all([
                request(admissions ? "students/setup" : "school/catalog"),
                admissions ? { assignments: [] } : request("admin/assignments")
            ]);
            state.catalog = catalog;
            state.assignments = assignments.assignments || [];
            const year = byId("student-year");
            const previous = year.value;
            const years = catalog.academic_years.filter(item => item.status !== "planned");
            year.replaceChildren(...years.map(item => new Option(item.name, String(item.id))));
            const requestedYear = dashboardLink?.get("year") || previous;
            year.value = years.some(item => String(item.id) === requestedYear) ? requestedYear : activeYear();
            fill(byId("bulk-class"), classes().map(item => ({ label: item.name, value: item.id })), "Choose class");
            fill(refs["student-class"], classes().map(item => ({ label: item.name, value: item.id })), "Select class");
            fill(refs["subject-filter"], state.catalog.subjects.filter(item => Number(item.is_active))
                .map(item => ({ label: item.name, value: item.id })), "All subjects");
            fill(refs["teacher-filter"], state.catalog.users.filter(item => item.role === "teacher" && Number(item.is_active))
                .map(item => ({ label: item.display_name, value: item.id })), "All teachers");
            updateFormSections();
            await loadRoster();
            const studentId = dashboardLink?.get("student");
            dashboardLink = null;
            if (studentId) {
                const student = state.students.find(item => String(item.id) === studentId);
                if (student) {
                    state.linkedStudent = studentId;
                    refs.search.value = student.admission_number;
                    render();
                }
            }
        } catch (error) {
            showError(refs["page-error"], error.message || "Unable to load student records.");
        }
    };
    byId("student-year").addEventListener("change", async () => {
        state.selected.clear();
        state.students = [];
        state.loadedYear = null;
        byId("add-student").disabled = true;
        byId("student-import-file").disabled = true;
        render();
        try { await loadRoster(); }
        catch (error) { showError(refs["page-error"], error.message); }
    });
    byId("select-visible").addEventListener("change", event => {
        for (const student of state.visible.filter(item => item.status === "active")) {
            if (event.target.checked) state.selected.set(student.id, student.section_id);
            else state.selected.delete(student.id);
        }
        render();
    });
    byId("clear-selection").addEventListener("click", () => { state.selected.clear(); render(); });
    const bulkForm = byId("bulk-move-form");
    const bulkDialog = byId("bulk-move-dialog");
    const updateBulkSections = () => fill(byId("bulk-section"), sections(byId("bulk-class").value), "Choose section");
    byId("bulk-class").addEventListener("change", updateBulkSections);
    byId("cancel-bulk-move").addEventListener("click", () => bulkDialog.close());
    byId("open-bulk-move").addEventListener("click", () => {
        if (!editingActiveYear() || !state.selected.size) return;
        bulkForm.reset();
        updateBulkSections();
        byId("bulk-error").classList.add("hidden");
        byId("bulk-move-title").textContent = "Move " + state.selected.size + " selected student(s)";
        bulkDialog.showModal();
    });
    bulkForm.addEventListener("submit", async event => {
        event.preventDefault();
        if (!editingActiveYear()) return;
        const submit = bulkForm.querySelector('button[type="submit"]');
        submit.disabled = true;
        try {
            const result = await request("students/move", "POST", {
                academic_year_id: Number(state.loadedYear),
                class_id: Number(byId("bulk-class").value),
                section_id: Number(byId("bulk-section").value),
                reason: byId("bulk-reason").value.trim() || null,
                students: Array.from(state.selected, ([id, section_id]) => ({ id, section_id }))
            });
            state.selected.clear();
            bulkDialog.close();
            byId("import-status").textContent = "Moved " + result.moved_count + " student(s).";
            byId("import-status").classList.remove("hidden");
            try { await loadRoster(); }
            catch (error) { showError(refs["page-error"], error.message); }
        } catch (error) { showError(byId("bulk-error"), error.message); }
        finally { submit.disabled = false; }
    });
    refs["class-filter"].addEventListener("change", () => {
        updateFilterSections();
        render();
    });
    ["section-filter", "subject-filter", "teacher-filter", "status-filter"].forEach(id =>
        refs[id].addEventListener("change", render));
    refs.search.addEventListener("input", () => {
        state.linkedStudent = null;
        render();
    });
    refs["student-class"].addEventListener("change", updateFormSections);
    document.getElementById("add-student").addEventListener("click", () => openForm(null));
    document.getElementById("close-dialog").addEventListener("click", () => refs["student-dialog"].close());
    document.getElementById("cancel-edit").addEventListener("click", () => refs["student-dialog"].close());
    photoFile.addEventListener("change", () => {
        if (photoFile.files.length) removePhoto.checked = false;
    });
    removePhoto.addEventListener("change", () => {
        if (removePhoto.checked) photoFile.value = "";
    });
    refs["student-form"].addEventListener("submit", async event => {
        event.preventDefault();
        const submit = saveStudent;
        if (submit.disabled) return;
        const sectionId = refs["student-section"].value;
        const body = {
            admission_number: refs["admission-number"].value.trim(),
            full_name: refs["full-name"].value.trim(),
            phone: refs["student-phone"].value.trim() || null,
            date_of_birth: byId("student-birth-date").value || null,
            gender: byId("student-gender").value || null,
            father_status: fatherStatus.value,
            mother_status: motherStatus.value,
            family: Object.fromEntries(familyInputs.map(input => [input.dataset.familyField, input.value.trim() || null])),
            section_id: Number(sectionId),
            status: refs["student-status"].value,
            sor_effective_on: refs["student-status-date"].value || null,
            reason: refs["student-reason"].value.trim() || null
        };
        refs["form-error"].classList.add("hidden");
        submit.disabled = true;
        try {
            const studentId = refs["record-id"].value;
            const path = studentId ? `students/${encodeURIComponent(studentId)}` : "students";
            if (photoFile.files.length || removePhoto.checked) {
                const profile = new FormData();
                profile.append("student", JSON.stringify(body));
                if (photoFile.files.length) profile.append("photo", photoFile.files[0]);
                if (removePhoto.checked) profile.append("remove_photo", "1");
                await request(studentId ? path + "/profile" : path, "POST", profile);
            } else {
                await request(path, studentId ? "PUT" : "POST", body);
            }
            refs["student-dialog"].close();
            await load();
        } catch (error) {
            showError(refs["form-error"], error.message || "Student record could not be saved.");
        } finally {
            submit.disabled = false;
        }
    });

    const importStatus = byId("import-status");
    let excelJsPromise;
    const loadExcelJS = () => {
        if (window.ExcelJS) return Promise.resolve(window.ExcelJS);
        if (!excelJsPromise) {
            excelJsPromise = new Promise((resolve, reject) => {
                const script = document.createElement("script");
                script.src = "assets/js/exceljs.min.js?v=2";
                script.onload = () => window.ExcelJS
                    ? resolve(window.ExcelJS)
                    : reject(new Error("Excel import support did not initialize."));
                script.onerror = () => reject(new Error("Excel import support could not be loaded."));
                document.head.append(script);
            });
        }
        return excelJsPromise;
    };
    const normalizeHeader = value => String(value ?? "").toLowerCase().replace(/[^a-z0-9]/g, "");
    const excelCellText = (cell, rowNumber) => {
        const value = cell.value;
        if (value === null || value === undefined) return "";
        if (typeof value === "object") {
            if ("formula" in value || "sharedFormula" in value) {
                throw new Error(`Formulas are not supported (row ${rowNumber}). Enter values directly.`);
            }
            if (value instanceof Date && Number.isFinite(value.getTime())) {
                return `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, "0")}-${String(value.getDate()).padStart(2, "0")}`;
            }
            if ("richText" in value) return value.richText.map(part => part.text).join("").trim();
            if ("text" in value) return String(value.text).trim();
            throw new Error(`Unsupported cell value (row ${rowNumber}). Use plain text or numbers.`);
        }
        return String(value).trim();
    };
    const importRowsFromWorkbook = async file => {
        const ExcelJS = await loadExcelJS();
        if (!file.name.toLowerCase().endsWith(".xlsx")) throw new Error("Choose an .xlsx Excel workbook.");
        if (file.size > 5 * 1024 * 1024) throw new Error("The Excel workbook must be 5 MB or smaller.");
        const workbook = new window.ExcelJS.Workbook();
        try {
            await workbook.xlsx.load(await file.arrayBuffer());
        } catch {
            throw new Error("The workbook could not be read. Download a fresh template and save it as .xlsx.");
        }
        const sheet = workbook.getWorksheet("Students") || workbook.worksheets[0];
        if (!sheet) throw new Error("The workbook does not contain a worksheet.");
        const columnByField = new Map();
        const fieldsByHeader = {
            admissionnumber: "admission_number",
            fullname: "full_name",
            dateofbirth: "date_of_birth",
            dateofbirthyyyymmdd: "date_of_birth",
            gender: "gender",
            phone: "phone",
            guardianname: "guardian_name",
            legalguardianname: "guardian_name",
            guardianphone: "guardian_phone",
            fatherstatus: "father_status",
            class: "class_name",
            section: "section_name",
            status: "status",
            enrollmentstart: "starts_on",
            enrollmentstartyyyymmdd: "starts_on",
            enrollmentend: "ends_on",
            enrollmentendyyyymmdd: "ends_on",
            fathername: "father_name",
            fathercnic: "father_cnic",
            fatherphone: "father_phone",
            fatheroccupation: "father_occupation",
            fatheremail: "father_email",
            motherstatus: "mother_status",
            mothername: "mother_name",
            mothercnic: "mother_cnic",
            motherphone: "mother_phone",
            motheroccupation: "mother_occupation",
            motheremail: "mother_email",
            guardianrelationship: "guardian_relationship",
            guardiancnic: "guardian_cnic",
            guardiancourtorderref: "guardian_court_order",
            emergencycontact1name: "emergency_name_1",
            emergencycontact1cnic: "emergency_cnic_1",
            emergencycontact1relationship: "emergency_relationship_1",
            emergencycontact1phone: "emergency_phone_1",
            emergencycontactname: "emergency_name_1",
            emergencycontactcnic: "emergency_cnic_1",
            emergencycontactrelationship: "emergency_relationship_1",
            emergencycontactphone: "emergency_phone_1",
            emergencyrelationship: "emergency_relationship_1",
            emergencyphone: "emergency_phone_1",
            homeaddress: "home_address"
        };
        sheet.getRow(1).eachCell((cell, columnNumber) => {
            const field = fieldsByHeader[normalizeHeader(excelCellText(cell, 1))];
            if (field && !columnByField.has(field)) columnByField.set(field, columnNumber);
        });
        const required = ["admission_number", "full_name", "class_name", "section_name"];
        const missing = required.filter(field => !columnByField.has(field));
        if (missing.length) {
            throw new Error("Required columns are missing. Use the downloaded template and keep its header row.");
        }
        const rows = [];
        sheet.eachRow((row, rowNumber) => {
            if (rowNumber === 1) return;
            const record = {};
            columnByField.forEach((columnNumber, field) => {
                record[field] = excelCellText(row.getCell(columnNumber), rowNumber);
            });
            if (Object.values(record).every(value => !value)) return;
            if (rows.length >= 1000) throw new Error("Import up to 1000 student rows at a time.");
            rows.push({
                row_number: rowNumber,
                ...record,
                status: record.status || "active",
                father_status: record.father_status || "alive",
                mother_status: record.mother_status || "alive",
                phone: record.phone || null,
                guardian_phone: record.guardian_phone || null,
                date_of_birth: record.date_of_birth || null,
                gender: record.gender || null,
                guardian_name: record.guardian_name || null,
                guardian_relationship: record.guardian_relationship || null,
                guardian_cnic: record.guardian_cnic || null,
                guardian_court_order: record.guardian_court_order || null,
                starts_on: record.starts_on || null,
                ends_on: record.ends_on || null,
                father_name: record.father_name || null,
                father_cnic: record.father_cnic || null,
                father_phone: record.father_phone || null,
                father_occupation: record.father_occupation || null,
                father_email: record.father_email || null,
                mother_name: record.mother_name || null,
                mother_cnic: record.mother_cnic || null,
                mother_phone: record.mother_phone || null,
                mother_occupation: record.mother_occupation || null,
                mother_email: record.mother_email || null,
                emergency_name_1: record.emergency_name_1 || null,
                emergency_cnic_1: record.emergency_cnic_1 || null,
                emergency_relationship_1: record.emergency_relationship_1 || null,
                emergency_phone_1: record.emergency_phone_1 || null,
                home_address: record.home_address || null,
            });
        });
        if (!rows.length) throw new Error("The Students worksheet has no student rows to import.");
        return rows;
    };
    byId("download-student-template").addEventListener("click", async () => {
        try {
            const ExcelJS = await loadExcelJS();
            const workbook = new ExcelJS.Workbook();
            workbook.creator = "Benchmark School System, Westridge Campus Portal";
            workbook.subject = "Bulk student import template";
            const sheet = workbook.addWorksheet("Students");
            sheet.columns = [
                { header: "Admission Number", key: "admission_number", width: 24 },
                { header: "Full Name", key: "full_name", width: 30 },
                { header: "Date of Birth (YYYY-MM-DD)", key: "date_of_birth", width: 22 },
                { header: "Gender", key: "gender", width: 15 },
                { header: "Phone", key: "phone", width: 22 },
                { header: "Father Status", key: "father_status", width: 18 },
                { header: "Father Name", key: "father_name", width: 25 },
                { header: "Father CNIC", key: "father_cnic", width: 20 },
                { header: "Father Phone", key: "father_phone", width: 22 },
                { header: "Father Occupation", key: "father_occupation", width: 22 },
                { header: "Father Email", key: "father_email", width: 30 },
                { header: "Mother Status", key: "mother_status", width: 18 },
                { header: "Mother Name", key: "mother_name", width: 25 },
                { header: "Mother CNIC", key: "mother_cnic", width: 20 },
                { header: "Mother Phone", key: "mother_phone", width: 22 },
                { header: "Mother Occupation", key: "mother_occupation", width: 22 },
                { header: "Mother Email", key: "mother_email", width: 30 },
                { header: "Legal Guardian Name", key: "guardian_name", width: 25 },
                { header: "Guardian CNIC", key: "guardian_cnic", width: 20 },
                { header: "Guardian Phone", key: "guardian_phone", width: 22 },
                { header: "Guardian Relationship", key: "guardian_relationship", width: 22 },
                { header: "Guardian Court Order Ref", key: "guardian_court_order", width: 25 },
                { header: "Emergency Contact Name", key: "emergency_name_1", width: 25 },
                { header: "Emergency Contact CNIC", key: "emergency_cnic_1", width: 20 },
                { header: "Emergency Contact Relationship", key: "emergency_relationship_1", width: 22 },
                { header: "Emergency Contact Phone", key: "emergency_phone_1", width: 22 },
                { header: "Home Address", key: "home_address", width: 40 },
                { header: "Class", key: "class_name", width: 18 },
                { header: "Section", key: "section_name", width: 18 },
                { header: "Status", key: "status", width: 18 },
                { header: "Enrollment Start (YYYY-MM-DD)", key: "starts_on", width: 25 },
                { header: "Enrollment End (YYYY-MM-DD)", key: "ends_on", width: 25 },
            ];
            const listSheet = workbook.addWorksheet("Lists");
            listSheet.state = "hidden";
            listSheet.getCell("A1").value = "Active Classes";
            listSheet.getCell("B1").value = "Active Sections";
            const activeClasses = classes();
            const classNames = activeClasses.map(item => item.name);
            const sectionNames = [...new Set(activeClasses.flatMap(item =>
                item.sections.filter(section => Number(section.is_active)).map(section => section.name)
            ))];
            classNames.forEach((name, index) => { listSheet.getCell(index + 2, 1).value = name; });
            sectionNames.forEach((name, index) => { listSheet.getCell(index + 2, 2).value = name; });
            if (classNames.length) {
                workbook.definedNames.add(`'Lists'!$A$2:$A$${classNames.length + 1}`, "ActiveClasses");
            }
            if (sectionNames.length) {
                workbook.definedNames.add(`'Lists'!$B$2:$B$${sectionNames.length + 1}`, "ActiveSections");
            }
            sheet.views = [{ state: "frozen", ySplit: 1 }];
            sheet.autoFilter = "A1:AF1";
            sheet.getRow(1).font = { bold: true, color: { argb: "FFFFFFFF" } };
            sheet.getRow(1).fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF6B0B14" } };
            sheet.getColumn("admission_number").numFmt = "@";
            sheet.getColumn("phone").numFmt = "@";
            sheet.getColumn("guardian_phone").numFmt = "@";
            sheet.getColumn("father_phone").numFmt = "@";
            sheet.getColumn("mother_phone").numFmt = "@";
            sheet.getColumn("father_cnic").numFmt = "@";
            sheet.getColumn("mother_cnic").numFmt = "@";
            sheet.getColumn("guardian_cnic").numFmt = "@";
            sheet.getColumn("emergency_cnic_1").numFmt = "@";
            sheet.getColumn("emergency_phone_1").numFmt = "@";
            sheet.getColumn("father_email").numFmt = "@";
            sheet.getColumn("mother_email").numFmt = "@";
            sheet.getColumn("date_of_birth").numFmt = "YYYY-MM-DD";
            sheet.getColumn("starts_on").numFmt = "YYYY-MM-DD";
            sheet.getColumn("ends_on").numFmt = "YYYY-MM-DD";
            sheet.getColumn("father_status").numFmt = "@";
            sheet.getColumn("mother_status").numFmt = "@";
            const addCustomValidation = (formula, errorTitle, error, allowBlank = true, prompt) => ({
                type: "custom",
                allowBlank,
                formulae: [formula],
                showErrorMessage: true,
                ...(prompt ? { showInputMessage: true, promptTitle: errorTitle, prompt } : {}),
                errorTitle,
                error
            });
            const textValidation = (cell, maxLength, required, requiredWhen = null) => {
                const text = `TRIM(${cell.address}&"")`;
                const hasText = `AND(LEN(${text})>=1,LEN(${text})<=${maxLength})`;
                const optionalText = `OR(LEN(${text})=0,LEN(${text})<=${maxLength})`;
                const formula = requiredWhen
                    ? `IF(${requiredWhen},${hasText},${optionalText})`
                    : required ? hasText : optionalText;
                return addCustomValidation(
                    `IFERROR(${formula},FALSE)`,
                    "Invalid text",
                    required || requiredWhen
                        ? `Enter text up to ${maxLength} characters. This field is required when applicable.`
                        : `Enter no more than ${maxLength} characters.`,
                    !required && !requiredWhen
                );
            };
            const phoneValidation = (cell, requiredWhen = null, required = false) => {
                const address = cell.address;
                const validPhone = `IFERROR(AND(LEN(${address})=11,LEFT(${address},2)="03",TEXT(VALUE(${address}),"00000000000")=${address}),FALSE)`;
                const formula = requiredWhen
                    ? `IF(${requiredWhen},${validPhone},OR(${address}="",${validPhone}))`
                    : required ? validPhone : `OR(${address}="",${validPhone})`;
                return addCustomValidation(
                    formula,
                    "Invalid phone number",
                    "Enter exactly 11 digits beginning with 03, with no spaces or punctuation (for example, 03001234567).",
                    !required && !requiredWhen,
                    "Use the local Pakistan mobile format: 03 followed by 9 digits."
                );
            };
            const listValidation = (values, title, error, allowBlank = true) => ({
                type: "list",
                allowBlank,
                formulae: [values],
                showErrorMessage: true,
                errorTitle: title,
                error
            });
            const dateValidation = {
                type: "date",
                operator: "between",
                allowBlank: true,
                formulae: ["DATE(1900,1,1)", "DATE(9999,12,31)"],
                showErrorMessage: true,
                errorTitle: "Invalid date",
                error: "Enter a valid calendar date in YYYY-MM-DD format."
            };
            const validationRules = {
                admission_number: cell => {
                    const address = cell.address;
                    return addCustomValidation(
                        `IFERROR(AND(LEN(${address})=11,LEFT(${address},4)="BES-",MID(${address},7,1)="-",TEXT(VALUE(MID(${address},5,2)),"00")=MID(${address},5,2),TEXT(VALUE(RIGHT(${address},4)),"0000")=RIGHT(${address},4)),FALSE)`,
                        "Invalid admission number",
                        "Use BES-##-####, for example BES-24-0213.",
                        false,
                        "BES means Benchmark Education System. Format: BES-##-#### (two digits, then four digits)."
                    );
                },
                full_name: cell => textValidation(cell, 180, true),
                date_of_birth: () => dateValidation,
                gender: () => listValidation('"Male,Female"', "Invalid gender", "Choose Male or Female."),
                phone: cell => phoneValidation(cell),
                father_status: () => listValidation('"alive,deceased,absent,unknown"', "Invalid parent status", "Choose alive, deceased, absent, or unknown."),
                father_name: cell => textValidation(cell, 180, false, `OR($F${cell.row}="",$F${cell.row}="alive")`),
                father_cnic: cell => {
                    const address = cell.address;
                    const digits = `SUBSTITUTE(${address},"-","")`;
                    const plainDigits = `AND(LEN(${address})=13,TEXT(VALUE(${address}),"0000000000000")=${address})`;
                    const hyphenatedDigits = `AND(LEN(${address})=15,MID(${address},6,1)="-",MID(${address},14,1)="-",TEXT(VALUE(${digits}),"0000000000000")=${digits})`;
                    return addCustomValidation(
                        `OR(${address}="",IFERROR(${plainDigits},FALSE),IFERROR(${hyphenatedDigits},FALSE))`,
                        "Invalid CNIC",
                        "Enter exactly 13 digits, with or without the standard hyphens.",
                        true,
                        "Enter 13 digits, with or without the standard hyphens."
                    );
                },
                father_phone: cell => phoneValidation(cell, `OR($F${cell.row}="",$F${cell.row}="alive")`),
                father_occupation: cell => textValidation(cell, 150, false),
                father_email: cell => {
                    const address = cell.address;
                    const formula = `OR(${address}="",IFERROR(AND(LEN(${address})<=254,SEARCH("@",${address})>1,LEN(${address})-LEN(SUBSTITUTE(${address},"@",""))=1,ISNUMBER(SEARCH(".",${address},SEARCH("@",${address})+2)),LEN(${address})-SEARCH(".",${address},SEARCH("@",${address})+1)>=2,ISERROR(SEARCH(" ",${address})),ISERROR(SEARCH("..",${address})),LEFT(${address},1)<>".",MID(${address},SEARCH("@",${address})-1,1)<>".",RIGHT(${address},1)<> "."),FALSE))`;
                    return addCustomValidation(formula, "Invalid email", "Enter a valid email address up to 254 characters.");
                },
                mother_status: () => listValidation('"alive,deceased,absent,unknown"', "Invalid parent status", "Choose alive, deceased, absent, or unknown."),
                mother_name: cell => textValidation(cell, 180, false, `OR($L${cell.row}="",$L${cell.row}="alive")`),
                mother_cnic: cell => validationRules.father_cnic(cell),
                mother_phone: cell => phoneValidation(cell, `OR($L${cell.row}="",$L${cell.row}="alive")`),
                mother_occupation: cell => textValidation(cell, 150, false),
                mother_email: cell => validationRules.father_email(cell),
                guardian_name: cell => textValidation(cell, 180, false, `AND($F${cell.row}<>"",$F${cell.row}<>"alive",$L${cell.row}<>"",$L${cell.row}<>"alive")`),
                guardian_cnic: cell => validationRules.father_cnic(cell),
                guardian_phone: cell => phoneValidation(cell, `AND($F${cell.row}<>"",$F${cell.row}<>"alive",$L${cell.row}<>"",$L${cell.row}<>"alive")`),
                guardian_relationship: cell => textValidation(cell, 80, false, `AND($F${cell.row}<>"",$F${cell.row}<>"alive",$L${cell.row}<>"",$L${cell.row}<>"alive")`),
                guardian_court_order: cell => textValidation(cell, 255, false),
                emergency_name_1: cell => textValidation(cell, 180, true),
                emergency_cnic_1: cell => validationRules.father_cnic(cell),
                emergency_relationship_1: cell => textValidation(cell, 80, true),
                emergency_phone_1: cell => phoneValidation(cell, null, true),
                home_address: cell => textValidation(cell, 300, false),
                class_name: cell => classNames.length
                    ? listValidation("ActiveClasses", "Invalid class", "Choose an active class from the dropdown.", false)
                    : addCustomValidation("FALSE", "No active classes", "Add active classes before importing students.", false),
                section_name: cell => sectionNames.length
                    ? listValidation("ActiveSections", "Invalid section", "Choose an active section from the dropdown.", false)
                    : addCustomValidation("FALSE", "No active sections", "Add active sections before importing students.", false),
                status: () => listValidation('"active,inactive,sor,transferred,graduated"', "Invalid enrollment status", "Choose a valid enrollment status."),
                starts_on: () => dateValidation,
                ends_on: () => dateValidation
            };
            const missingRules = sheet.columns.map(column => column.key).filter(field => !validationRules[field]);
            if (missingRules.length) {
                throw new Error(`Excel validation is missing for: ${missingRules.join(", ")}.`);
            }
            for (let rowNumber = 2; rowNumber <= 1001; rowNumber++) {
                sheet.columns.forEach(column => {
                    const cell = sheet.getCell(rowNumber, column.number);
                    cell.dataValidation = validationRules[column.key](cell);
                });
            }
            const instructions = workbook.addWorksheet("Instructions");
            instructions.columns = [{ width: 112 }];
            [
                ["Bulk Student Import Template"],
                ["Enter one student per row on the Students worksheet. Keep the header row unchanged."],
                [""],
                ["REQUIRED FIELDS:"],
                ["• Admission Number - BES means Benchmark Education System; use BES-##-#### (for example, BES-24-0213); unique and cannot be reused once assigned"],
                ["• Full Name - student's full name"],
                ["• Class - must match an active class in the school catalog"],
                ["• Section - must match an active section for that class"],
                ["• Father Status - alive, deceased, absent, or unknown (defaults to alive)"],
                ["• Mother Status - alive, deceased, absent, or unknown (defaults to alive)"],
                ["• Emergency Contact Name - always required"],
                ["• Emergency Contact Relationship - e.g., grandparent, aunt, family friend"],
                ["• Emergency Contact Phone - exactly 11 digits starting with 03 (for example, 03001234567)"],
                [""],
                ["CONDITIONAL FIELDS:"],
                ["• Father Name/Phone - REQUIRED if Father Status = alive"],
                ["• Mother Name/Phone - REQUIRED if Mother Status = alive"],
                ["• Father, Mother, Guardian, and Emergency Contact CNIC - optional; enter exactly 13 digits, with or without standard hyphens"],
                ["• Legal Guardian Name/Phone/Relationship - REQUIRED only if BOTH Father and Mother Status ≠ alive"],
                ["• Guardian Court Order Ref - optional, for court-appointed guardians"],
                [""],
                ["OPTIONAL STUDENT FIELDS:"],
                ["• Date of Birth - format YYYY-MM-DD (e.g., 2019-03-15)"],
                ["• Gender - Male or Female"],
                ["• Student Phone - optional; exactly 11 digits starting with 03 (for example, 03001234567)"],
                ["• Father Occupation, Father Email"],
                ["• Mother Occupation, Mother Email"],
                ["• Home Address"],
                ["• Enrollment Start/End - format YYYY-MM-DD"],
                ["• Status - active, inactive, sor, transferred, or graduated (defaults to active)"],
                [""],
                ["DATA VALIDATION:"],
                ["• Every Students worksheet field has a validation across the 1000 import rows: admission number format, text lengths, dates, email, CNIC, required fields, and conditional parent/guardian fields"],
                ["• Father/Mother Status, Gender, Enrollment Status, Class, and Section have dropdowns"],
                ["• Phone, admission number, and CNIC columns are formatted as text to preserve leading zeros and digits"],
                ["• All phone numbers must contain exactly 11 digits and start with 03; do not enter spaces, hyphens, or a country code"],
                ["• CNIC fields accept exactly 13 digits, with or without the standard 5-7-1 hyphens"],
                ["• Pasting can bypass Excel's cell validation; the app revalidates imported rows before saving"],
                [""],
                ["NOTES:"],
                ["• The single emergency contact is always required"],
                ["• Legal guardian name, phone and relationship are required when either parent is unavailable"],
                ["• All phone/email fields stored as text to preserve formatting"],
                ["• Class and Section must match an active class/section in catalog"],
                ["• Admission numbers already used cannot be reused (even for deleted students)"],
                ["• Imports are all-or-nothing: if any row is invalid, none are imported"],
                ["• Import limit: 1000 students per workbook"],
                ["• Profile photos (pfp) are NOT included in this template - upload separately in the UI"],
            ].forEach(values => instructions.addRow(values));
            instructions.getRow(1).font = { bold: true, size: 16, color: { argb: "FF6B0B14" } };
            instructions.getColumn(1).alignment = { wrapText: true, vertical: "middle" };
            instructions.eachRow(row => { row.height = 28; });
            const content = await workbook.xlsx.writeBuffer();
            const url = URL.createObjectURL(new Blob([content], {
                type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
            }));
            const link = document.createElement("a");
            link.href = url;
            link.download = "bmjs-student-import-template.xlsx";
            document.body.append(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        } catch (error) {
            showError(refs["page-error"], error.message || "Could not create the Excel template.");
        }
    });
    byId("student-import-file").addEventListener("change", async event => {
        const file = event.target.files?.[0];
        if (!file) return;
        refs["page-error"].classList.add("hidden");
        importStatus.classList.add("hidden");
        byId("import-students").disabled = true;
        try {
            const rows = await importRowsFromWorkbook(file);
            if (!window.confirm(`Import ${rows.length} student(s)? If any row is invalid, none will be added.`)) return;
            const result = await request("students/bulk", "POST", { rows });
            importStatus.textContent = `Successfully imported ${result.created_count} student(s).`;
            importStatus.classList.remove("hidden");
            await load();
        } catch (error) {
            showError(refs["page-error"], error.message || "Students could not be imported.");
        } finally {
            event.target.value = "";
            byId("import-students").disabled = false;
        }
    });
    load();
})();
