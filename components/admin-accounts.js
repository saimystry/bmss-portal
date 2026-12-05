(() => {
    const byId = id => document.getElementById(id);
    const state = { accounts: [], actor: null, editing: null, teacherDuties: null, dutiesRequest: 0 };
    const report = (message, isError = false) => {
        const target = byId(isError ? "page-error" : "notice");
        target.textContent = message;
        target.classList.remove("hidden");
    };
    const request = async (path, method = "GET", body = null) => {
        const headers = { Accept: "application/json" };
        if (body !== null) {
            const tokenResponse = await fetch("api.php?path=auth/csrf", {
                credentials: "same-origin",
                headers
            });
            const tokenData = await tokenResponse.json();
            if (!tokenResponse.ok) throw new Error(tokenData.error || "Unable to start a secure request.");
            headers["Content-Type"] = "application/json";
            headers["X-CSRF-Token"] = tokenData.csrf_token;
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
    const roleLabels = new Map([...byId("account-role").options].map(option => [option.value, option.textContent]));
    const workspaceControls = [...byId("account-workspaces").querySelectorAll("input")];
    const updateWorkspaces = () => {
        const role = byId("account-role").value;
        const allowed = workspaceControls.some(control => control.value === role) && !byId("account-role").disabled;
        byId("account-workspaces").hidden = !allowed;
        for (const control of workspaceControls) {
            const isPrimary = control.value === role;
            control.closest("label").hidden = isPrimary;
            control.disabled = !allowed || isPrimary;
        }
    };
    const isTeacherLeaving = () => state.editing?.role === "teacher" &&
        ((Number(state.editing.is_active) === 1 && !byId("account-active").checked) ||
            byId("account-role").value !== "teacher");
    const renderReplacementOptions = () => {
        const previous = new Map([
            ["transfer-shared-teacher", byId("transfer-shared-teacher").value],
            ["transfer-subject-teacher", byId("transfer-subject-teacher").value],
            ["transfer-hrt-teacher", byId("transfer-hrt-teacher").value],
            ["transfer-lead-teacher", byId("transfer-lead-teacher").value]
        ]);
        const replacements = state.accounts.filter(account =>
            account.role === "teacher" && Number(account.is_active) === 1 &&
            String(account.id) !== String(state.editing?.id)
        ).sort((left, right) => left.display_name.localeCompare(right.display_name));
        for (const id of previous.keys()) {
            const select = byId(id);
            select.replaceChildren(new Option(replacements.length ? "Select replacement" : "No active replacement teachers", ""));
            replacements.forEach(account => select.add(new Option(
                `${account.display_name} (${account.username})`, String(account.id)
            )));
            if (replacements.some(account => String(account.id) === previous.get(id))) {
                select.value = previous.get(id);
            }
        }
    };
    const refreshTeacherExit = async () => {
        const fieldset = byId("teacher-exit-transfer");
        const requestId = ++state.dutiesRequest;
        if (!isTeacherLeaving()) {
            fieldset.hidden = true;
            state.teacherDuties = null;
            return;
        }
        fieldset.hidden = false;
        state.teacherDuties = null;
        byId("teacher-duty-summary").textContent = "Loading current subject, HRT, and subject-lead duties…";
        renderReplacementOptions();
        try {
            const data = await request(`admin/users/${encodeURIComponent(state.editing.id)}/teacher-duties`);
            if (requestId !== state.dutiesRequest || !isTeacherLeaving()) return;
            state.teacherDuties = data.duties;
            const counts = data.duties.counts;
            const total = counts.subject_assignments + counts.homeroom_assignments + counts.subject_leads;
            byId("teacher-duty-summary").textContent = total
                ? `${counts.subject_assignments} subject assignment(s), ${counts.homeroom_assignments} HRT assignment(s), and ${counts.subject_leads} subject-lead assignment(s) will transfer. Draft and returned marks move to the replacement; submitted/approved marks retain their audit ownership.`
                : "This teacher has no active duties in the current academic year. No replacement is required.";
        } catch (error) {
            if (requestId !== state.dutiesRequest) return;
            byId("teacher-duty-summary").textContent = error.message || "Current teacher duties could not be loaded.";
        }
    };
    const replacementPayload = () => {
        if (!isTeacherLeaving() || !state.teacherDuties) return null;
        const counts = state.teacherDuties.counts;
        if (!counts.subject_assignments && !counts.homeroom_assignments && !counts.subject_leads) return null;
        const one = byId("transfer-one-teacher").checked;
        const value = id => byId(id).value;
        return {
            subject_teacher_id: counts.subject_assignments
                ? Number(one ? value("transfer-shared-teacher") : value("transfer-subject-teacher")) || null : null,
            homeroom_teacher_id: counts.homeroom_assignments
                ? Number(one ? value("transfer-shared-teacher") : value("transfer-hrt-teacher")) || null : null,
            subject_lead_teacher_id: counts.subject_leads
                ? Number(one ? value("transfer-shared-teacher") : value("transfer-lead-teacher")) || null : null
        };
    };
    const render = () => {
        const query = byId("account-search").value.trim().toLowerCase();
        const selectedRole = byId("account-role-filter").value;
        const accounts = state.accounts.filter(account =>
            (!selectedRole || account.role === selectedRole) &&
            [account.display_name, account.username].some(value => String(value ?? "").toLowerCase().includes(query))
        );
        const rows = byId("account-rows");
        rows.replaceChildren();
        accounts.forEach(account => {
            const row = document.createElement("tr");
            const identity = document.createElement("td");
            identity.className = "px-5 py-4";
            const name = document.createElement("p");
            name.className = "font-semibold";
            name.textContent = account.display_name;
            const username = document.createElement("p");
            username.className = "mt-1 text-xs text-bmjs-muted";
            username.textContent = account.username;
            identity.append(name, username);
            const role = document.createElement("td");
            role.className = "px-5 py-4";
            role.textContent = roleLabels.get(account.role) ?? account.role;
            const status = document.createElement("td");
            status.className = `px-5 py-4 ${Number(account.is_active) ? "font-semibold text-emerald-700" : "text-gray-500"}`;
            status.textContent = Number(account.is_active) ? "Active" : "Inactive";
            const access = document.createElement("td");
            access.className = "px-5 py-4 text-xs";
            access.textContent = Number(account.must_change_password) ? "Password reset required" : "Normal";
            const actions = document.createElement("td");
            actions.className = "px-5 py-4 text-right";
            const edit = document.createElement("button");
            edit.type = "button";
            edit.className = "mr-2 rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold";
            edit.textContent = "Edit";
            edit.addEventListener("click", () => open(account));
            const reset = document.createElement("button");
            reset.type = "button";
            reset.className = "rounded-lg border border-amber-200 px-3 py-2 text-xs font-semibold text-amber-900";
            reset.textContent = "Reset password";
            if (String(account.id) === String(state.actor?.id)) {
                reset.disabled = true;
                reset.title = "Use the password-change page to change your own password.";
            }
            reset.addEventListener("click", () => open(account, true));
            actions.append(edit, reset);
            row.append(identity, role, status, access, actions);
            rows.append(row);
        });
        const empty = byId("empty-state");
        empty.textContent = state.accounts.length ? "No users match your search and role filter." : "No users found.";
        empty.classList.toggle("hidden", accounts.length > 0);
        byId("account-count").textContent = `${accounts.length} of ${state.accounts.length} users`;
    };
    const open = (account = null, resetOnly = false) => {
        const form = byId("account-form");
        form.reset();
        byId("form-error").classList.add("hidden");
        state.editing = account;
        state.teacherDuties = null;
        state.dutiesRequest++;
        byId("teacher-exit-transfer").hidden = true;
        byId("transfer-shared-group").hidden = !byId("transfer-one-teacher").checked;
        byId("transfer-per-duty").hidden = byId("transfer-one-teacher").checked;
        byId("account-id").value = account ? String(account.id) : "";
        byId("dialog-title").textContent = resetOnly ? "Reset user password" : (account ? "Edit user" : "Add user");
        byId("password-help").textContent = resetOnly
            ? "Set a temporary password. The user should replace it through a secure process."
            : "Set a temporary password for a new user; the user should replace it through a secure process.";
        byId("password-hint").textContent = resetOnly
            ? "Required. The new password is stored as a one-way hash."
            : "Required for a new user. Leave blank when editing unless resetting the password.";
        byId("account-name").value = account?.display_name || "";
        byId("account-username").value = account?.username || "";
        byId("account-role").value = account?.role || "teacher";
        byId("account-active").checked = account ? Number(account.is_active) === 1 : true;
        byId("account-password").required = !account || resetOnly;
        ["account-name", "account-username", "account-role", "account-active"].forEach(id => {
            byId(id).disabled = resetOnly;
        });
        form.dataset.resetOnly = String(resetOnly);
        for (const control of workspaceControls) control.checked = (account?.additional_workspaces || []).includes(control.value);
        updateWorkspaces();
        byId("account-dialog").showModal();
        refreshTeacherExit();
        if (resetOnly) byId("account-password").focus();
    };
    const load = async () => {
        try {
            const [data, current] = await Promise.all([request("admin/users"), request("auth/me")]);
            if (!Array.isArray(data.users)) throw new Error("The server returned an invalid user list.");
            state.accounts = data.users;
            state.actor = current.user;
            render();
        } catch (error) {
            report(error.message || "Users could not be loaded.", true);
        }
    };
    byId("account-search").addEventListener("input", render);
    byId("account-role-filter").addEventListener("change", render);
    byId("account-role").addEventListener("change", updateWorkspaces);
    byId("account-role").addEventListener("change", refreshTeacherExit);
    byId("account-active").addEventListener("change", refreshTeacherExit);
    byId("transfer-one-teacher").addEventListener("change", () => {
        const one = byId("transfer-one-teacher").checked;
        byId("transfer-shared-group").hidden = !one;
        byId("transfer-per-duty").hidden = one;
        if (!one) {
            const shared = byId("transfer-shared-teacher").value;
            ["transfer-subject-teacher", "transfer-hrt-teacher", "transfer-lead-teacher"].forEach(id => {
                if (!byId(id).value) byId(id).value = shared;
            });
        }
    });
    byId("add-account").addEventListener("click", () => open());
    byId("cancel-dialog").addEventListener("click", () => byId("account-dialog").close());
    byId("account-form").addEventListener("submit", async event => {
        event.preventDefault();
        const form = event.currentTarget;
        const id = byId("account-id").value;
        const resetOnly = form.dataset.resetOnly === "true";
        const password = byId("account-password").value;
        const submit = form.querySelector('button[type="submit"]');
        const payload = resetOnly
            ? { display_name: state.accounts.find(account => String(account.id) === id)?.display_name, password }
            : {
                display_name: byId("account-name").value.trim(),
                username: byId("account-username").value.trim(),
                role: byId("account-role").value,
                additional_workspaces: workspaceControls.filter(control => !control.disabled && control.checked).map(control => control.value),
                is_active: byId("account-active").checked
            };
        if (password) {
            payload.password = password;
            payload.must_change_password = true;
        }
        byId("form-error").classList.add("hidden");
        submit.disabled = true;
        try {
            if (isTeacherLeaving() && !state.teacherDuties) {
                throw new Error("Wait for the teacher’s current duties to load before saving.");
            }
            const dutyTransfers = replacementPayload();
            if (dutyTransfers) {
                if (Object.values(dutyTransfers).some(value => value === null)) {
                    throw new Error("Select an active replacement for every duty being transferred.");
                }
                payload.duty_transfers = dutyTransfers;
            }
            if (isTeacherLeaving() && !window.confirm(
                `Save the replacement assignments and then ${byId("account-name").value.trim()}’s teacher account will become unavailable?`
            )) return;
            if (id) {
                await request(`admin/users/${encodeURIComponent(id)}`, "PATCH", payload);
            } else {
                payload.username = byId("account-username").value.trim();
                if (!password) throw new Error("A temporary password is required for a new user.");
                await request("admin/users", "POST", payload);
            }
            byId("account-dialog").close();
            byId("page-error").classList.add("hidden");
            byId("notice").classList.add("hidden");
            report(resetOnly ? "The password was reset. Deliver the temporary password through a trusted channel." : "User changes were saved.");
            await load();
        } catch (error) {
            byId("form-error").textContent = error.message || "User changes could not be saved.";
            byId("form-error").classList.remove("hidden");
        } finally {
            submit.disabled = false;
        }
    });
    load();
})();
