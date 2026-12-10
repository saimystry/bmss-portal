(() => {
    const byId = id => document.getElementById(id);
    const dialog = byId("staff-dialog");
    const form = byId("staff-profile-form");
    const photo = byId("staff-photo-preview");
    const removePhoto = form.elements.namedItem("remove_photo");
    const file = byId("staff-photo-file");
    const status = byId("staff-status");
    const error = byId("staff-profile-error");
    const submit = form.querySelector("button[type=submit]");
    const cancel = byId("staff-profile-cancel");
    const search = byId("staff-search");
    let directory = [];
    let roles = {};
    let staffId = null;
    let loadingProfile = false;

    const request = async (path, body = null) => {
        const options = { cache: "no-store" };
        if (body !== null) {
            const { csrf_token: token } = await request("auth/csrf");
            Object.assign(options, { method: "POST", body, headers: { "X-CSRF-Token": token } });
        }
        const response = await fetch("api.php?path=" + path, options);
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || "Could not complete the request.");
        return data;
    };

    const openProfile = async member => {
        if (loadingProfile) return;
        loadingProfile = true;
        status.textContent = "Loading profile…";
        try {
            const { profile } = await request(`staff-profiles/${member.id}`);
            staffId = member.id;
            form.reset();
            error.textContent = "";
            byId("staff-profile-title").textContent = profile.display_name;
            byId("staff-employee-number").textContent = profile.employee_number ? `Employee number ${profile.employee_number}` : "";
            for (const field of ["father_or_husband_name", "cnic", "phone", "email", "qualifications", "professional_history"]) {
                form.elements.namedItem(field).value = profile[field] ?? "";
            }
            const hasPhoto = Number(profile.has_photo) === 1;
            photo.hidden = !hasPhoto;
            byId("staff-photo-remove").hidden = !hasPhoto;
            if (hasPhoto) photo.src = `api.php?path=staff-profiles/${member.id}/photo`;
            else photo.removeAttribute("src");
            status.textContent = "";
            dialog.showModal();
        } catch (failure) {
            status.textContent = failure.message;
        } finally {
            loadingProfile = false;
        }
    };

    const renderDirectory = () => {
        const terms = search.value.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);
        const matches = directory.filter(member => {
            const label = [member.display_name, member.username, roles[member.role]].join(" ").toLocaleLowerCase();
            return terms.every(term => label.includes(term));
        });
        const rows = byId("staff-rows");
        rows.replaceChildren();
        for (const member of matches) {
            const row = rows.insertRow();
            const identity = row.insertCell();
            const name = document.createElement("strong");
            const username = document.createElement("div");
            name.textContent = member.display_name;
            username.className = "text-xs text-bmjs-muted";
            username.textContent = member.username;
            identity.append(name, username);
            row.insertCell().textContent = roles[member.role] ?? member.role;
            row.insertCell().textContent = Number(member.is_active) ? "Active" : "Inactive";
            const edit = document.createElement("button");
            edit.type = "button";
            edit.className = "planner-button planner-button-secondary";
            edit.textContent = "Edit profile";
            edit.setAttribute("aria-label", `Edit profile for ${member.display_name}`);
            edit.addEventListener("click", () => openProfile(member));
            row.insertCell().append(edit);
            for (const cell of row.cells) cell.className = "p-3";
        }
        if (!matches.length) {
            const empty = byId("staff-rows").insertRow().insertCell();
            empty.colSpan = 4;
            empty.textContent = "No staff members match. Try a different name, username, or role.";
        }
        status.textContent = matches.length ? `${matches.length} of ${directory.length} staff members` : "No staff members match this search.";
    };

    search.addEventListener("input", renderDirectory);
    cancel.addEventListener("click", () => dialog.close());
    dialog.addEventListener("cancel", event => {
        if (submit.disabled) event.preventDefault();
    });
    dialog.addEventListener("close", () => {
        form.reset();
        photo.removeAttribute("src");
    });
    file.addEventListener("change", () => {
        if (file.files.length) removePhoto.checked = false;
    });
    removePhoto.addEventListener("change", () => {
        if (removePhoto.checked) file.value = "";
    });
    form.addEventListener("submit", async event => {
        event.preventDefault();
        submit.disabled = cancel.disabled = true;
        error.textContent = "";
        try {
            await request(`staff-profiles/${staffId}`, new FormData(form));
            dialog.close();
            status.textContent = "Staff profile saved.";
        } catch (failure) {
            error.textContent = failure.message;
        } finally {
            submit.disabled = cancel.disabled = false;
        }
    });
    request("staff-profiles").then(data => {
        directory = data.staff;
        roles = data.roles;
        renderDirectory();
    }).catch(failure => {
        status.textContent = failure.message;
    });
})();
