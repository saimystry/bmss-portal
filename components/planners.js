(() => {
    const byId = id => document.getElementById(id);
    const form = byId("planner-upload");
    const search = byId("planner-search");
    const statusFilter = byId("planner-status-filter");
    const dialog = byId("planner-viewer");
    const feedbackDialog = byId("planner-feedback");
    const feedbackForm = byId("planner-feedback-form");
    const image = byId("planner-image");
    const message = byId("planner-message");
    const pageStatus = byId("planner-page-status");
    const previous = byId("planner-prev");
    const next = byId("planner-next");
    let library = [];
    let active = null;
    let requestId = 0;
    let imageUrl = "";
    let pageRequest;
    let canManage = false;
    let feedbackPlannerId;

    const request = async (path, body) => {
        const headers = {};
        if (body) {
            const token = await fetch("api.php?path=auth/csrf");
            if (!token.ok) throw new Error("Could not start the request. Sign in and try again.");
            headers["X-CSRF-Token"] = (await token.json()).csrf_token;
        }
        const response = await fetch("api.php?path=" + path, {
            headers, cache: "no-store", ...(body ? { method: "POST", body } : {})
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || "Planner request failed.");
        return data;
    };

    const clearImage = () => {
        image.removeAttribute("src");
        if (imageUrl) URL.revokeObjectURL(imageUrl);
        imageUrl = "";
    };
    const openFeedback = item => {
        feedbackPlannerId = item.id;
        feedbackForm.reset();
        const { comment, is_anonymous } = feedbackForm.elements;
        for (const question of feedbackForm.querySelectorAll("select")) {
            question.value = item.feedback?.[question.name] ?? "";
        }
        comment.value = item.feedback?.comment ?? "";
        is_anonymous.checked = Number(item.feedback?.is_anonymous) === 1;
        byId("planner-feedback-title").textContent = item.title;
        byId("planner-feedback-error").textContent = "";
        feedbackDialog.showModal();
    };

    const showPage = async page => {
        const id = ++requestId;
        pageRequest?.abort();
        pageRequest = new AbortController();
        clearImage();
        previous.disabled = next.disabled = true;
        pageStatus.textContent = "Loading page " + page + "…";
        try {
            const response = await fetch("api.php?path=planners/" + active.id + "/page/" + page, {
                cache: "no-store", signal: pageRequest.signal
            });
            if (!response.ok || !response.headers.get("Content-Type")?.startsWith("image/jpeg")) {
                throw new Error("Page unavailable. Refresh the library to check access.");
            }
            const blob = await response.blob();
            if (id !== requestId || !dialog.open) return;
            imageUrl = URL.createObjectURL(blob);
            image.alt = active.title + ", page " + page;
            image.src = imageUrl;
            active.page = page;
            pageStatus.textContent = "Page " + page + " of " + active.page_count;
            previous.disabled = page <= 1;
            next.disabled = page >= active.page_count;
        } catch (error) {
            if (id === requestId && dialog.open) {
                pageStatus.textContent = error.message;
                previous.disabled = active.page <= 1;
                next.disabled = active.page >= active.page_count;
            }
        }
    };

    const render = () => {
        const query = search.value.trim().toLowerCase();
        const list = byId("planner-list");
        list.replaceChildren();
        const status = statusFilter?.value || "";
        const matches = library.filter(item => (!status || status === (item.withdrawn_at ? "withdrawn" : "active"))
            && [item.title, ...item.classes].join(" ").toLowerCase().includes(query));
        byId("planner-count").textContent = matches.length === 1 ? "1 planner" : matches.length + " planners";
        if (!matches.length) {
            const empty = document.createElement("p");
            empty.className = "planner-empty";
            empty.textContent = query || status ? "No planners match these filters." : "There are no planners to show for this academic year.";
            list.append(empty);
        }
        for (const item of matches) {
            const card = document.createElement("article");
            card.className = "planner-card";
            const info = document.createElement("div");
            info.className = "planner-card-info";
            const title = document.createElement("h3");
            title.className = "font-semibold";
            title.textContent = item.title;
            const summary = document.createElement("p");
            summary.className = "text-sm text-bmjs-muted";
            const pageCount = item.page_count + (Number(item.page_count) === 1 ? " page" : " pages");
            if (statusFilter) {
                const date = new Date(item.shared_at.replace(" ", "T") + "Z").toLocaleDateString(undefined, { dateStyle: "medium", timeZone: "Asia/Karachi" });
                summary.textContent = [date, pageCount, item.withdrawn_at ? "Withdrawn" : "Active"].join(" · ");
                const audience = document.createElement("p");
                audience.className = "mt-1 text-sm text-bmjs-muted";
                audience.textContent = item.classes.join(" · ");
                info.append(title, summary, audience);
            } else {
                summary.textContent = [...item.classes, pageCount, ...(item.withdrawn_at ? ["Withdrawn"] : [])].join(" · ");
                info.append(title, summary);
            }
            card.append(info);
            if (!item.withdrawn_at) {
                const actions = document.createElement("div");
                actions.className = "flex flex-wrap gap-2";
                const open = document.createElement("button");
                open.type = "button";
                open.className = "planner-button";
                open.textContent = "View planner";
                open.addEventListener("click", async () => {
                    if (!canManage) {
                        open.disabled = true;
                        try {
                            const data = await request("planners/" + item.id + "/launch", new FormData());
                            const api = new URL("planner-viewer-api.php", window.location.href).href;
                            window.location.href = "plannervault://open?token=" + encodeURIComponent(data.token) + "&api=" + encodeURIComponent(api);
                            message.textContent = "Open PlannerVault Viewer when your browser asks. Install the viewer if it does not open.";
                        } catch (error) { message.textContent = error.message; }
                        finally { open.disabled = false; }
                        return;
                    }
                    active = { ...item, page: 1 };
                    byId("planner-view-title").textContent = item.title;
                    dialog.showModal();
                    showPage(1);
                });
                actions.append(open);
                if (feedbackDialog) {
                    const feedback = document.createElement("button");
                    feedback.type = "button";
                    feedback.className = "planner-button planner-button-secondary";
                    feedback.textContent = item.feedback ? "Edit feedback" : "Give feedback";
                    feedback.addEventListener("click", () => openFeedback(item));
                    actions.append(feedback);
                }
                if (canManage) {
                    const withdraw = document.createElement("button");
                    withdraw.type = "button";
                    withdraw.className = "planner-button planner-button-secondary";
                    withdraw.textContent = "Withdraw";
                    withdraw.addEventListener("click", async () => {
                        if (!window.confirm("Withdraw " + item.title + " from teachers?")) return;
                        withdraw.disabled = true;
                        try {
                            await request("planners/" + item.id + "/withdraw", new FormData());
                            message.textContent = "Planner withdrawn.";
                            await load();
                        } catch (error) {
                            message.textContent = error.message;
                        } finally { withdraw.disabled = false; }
                    });
                    actions.append(withdraw);
                }
                card.append(actions);
            }
            list.append(card);
        }
    };

    const classSelect = byId("planner-class");
    const sectionSelect = byId("planner-section");
    const subjectSelect = byId("planner-subject");
    const addTarget = byId("planner-add-target");
    const selected = new Map();
    let offerings = [];
    const fill = (select, entries, placeholder) => {
        const value = select.value;
        select.replaceChildren(new Option(placeholder, ""), ...[...entries].map(([id, name]) => new Option(name, id)));
        select.value = entries.has(value) ? value : "";
        select.disabled = entries.size === 0;
    };
    const options = (rows, field) => new Map(rows.map(row => [String(row[field + "_id"]), row[field + "_name"]]));
    const audienceLabel = row => [row.class_name, row.section_name, row.subject_name].join(" / ");
    const currentTarget = () => offerings.find(row => String(row.class_id) === classSelect.value
        && String(row.section_id) === sectionSelect.value && String(row.subject_id) === subjectSelect.value);
    const renderTargets = () => {
        const target = currentTarget();
        addTarget.disabled = !target || selected.has(String(target.id));
        form.querySelector("button[type=submit]").disabled = selected.size === 0;
        const list = byId("planner-targets");
        list.replaceChildren();
        const summary = byId("planner-audience-summary");
        if (summary) summary.textContent = selected.size
            ? `${selected.size} ${selected.size === 1 ? "offering" : "offerings"} selected.`
            : "Add at least one class, section, and subject.";
        for (const [id, row] of selected) {
            const chip = document.createElement("button");
            chip.type = "button";
            chip.className = "planner-class";
            chip.textContent = audienceLabel(row) + " ×";
            chip.setAttribute("aria-label", "Remove " + audienceLabel(row));
            chip.addEventListener("click", () => { selected.delete(id); renderTargets(); });
            list.append(chip);
        }
    };
    const updateChoices = () => {
        const sections = offerings.filter(row => String(row.class_id) === classSelect.value);
        fill(sectionSelect, options(sections, "section"), "Choose section");
        const subjects = sections.filter(row => String(row.section_id) === sectionSelect.value);
        fill(subjectSelect, options(subjects, "subject"), "Choose subject");
        renderTargets();
    };
    if (form) {
        classSelect.addEventListener("change", updateChoices);
        sectionSelect.addEventListener("change", updateChoices);
        subjectSelect.addEventListener("change", renderTargets);
        addTarget.addEventListener("click", () => {
            const target = currentTarget();
            if (!target) return;
            selected.set(String(target.id), target);
            renderTargets();
        });
    }
    const load = async () => {
        const data = await request("planners");
        library = data.planners;
        canManage = data.can_manage;
        byId("planner-year").textContent = data.academic_year || "No active academic year.";
        if (form) {
            offerings = data.offerings;
            fill(classSelect, options(offerings, "class"), offerings.length ? "Choose class" : "No active subject offerings");
            updateChoices();
        }
        if (search) render();
    };

    byId("planner-feedback-cancel")?.addEventListener("click", () => feedbackDialog.close());
    feedbackForm?.addEventListener("submit", async event => {
        event.preventDefault();
        const button = feedbackForm.querySelector("button[type=submit]");
        const errorMessage = byId("planner-feedback-error");
        const plannerId = feedbackPlannerId;
        const body = new FormData(feedbackForm);
        button.disabled = true;
        errorMessage.textContent = "";
        try {
            await request("planners/" + plannerId + "/feedback", body);
            const item = library.find(planner => planner.id === plannerId);
            if (item) item.feedback = Object.fromEntries(body);
            if (feedbackPlannerId === plannerId) feedbackDialog.close();
            message.textContent = "Feedback saved.";
            render();
        } catch (error) {
            if (feedbackPlannerId === plannerId) errorMessage.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });
    form?.addEventListener("submit", async event => {
        event.preventDefault();
        const button = form.querySelector("button[type=submit]");
        button.disabled = true;
        message.textContent = "Checking and sharing PDF…";
        try {
            const body = new FormData(form);
            for (const id of selected.keys()) body.append("offering_ids[]", id);
            await request("planners", body);
            selected.clear();
            form.reset();
            message.textContent = "Planner shared.";
            await load();
        } catch (error) {
            message.textContent = error.message;
        } finally { renderTargets(); }
    });
    if (statusFilter) search.value = new URLSearchParams(window.location.search).get("q") || "";
    search?.addEventListener("input", render);
    statusFilter?.addEventListener("change", render);
    previous?.addEventListener("click", () => showPage(active.page - 1));
    next?.addEventListener("click", () => showPage(active.page + 1));
    dialog?.addEventListener("close", () => { ++requestId; pageRequest?.abort(); clearImage(); });
    load().catch(error => { message.textContent = error.message; });
})();
