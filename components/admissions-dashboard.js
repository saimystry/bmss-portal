(() => {
    const byId = id => document.getElementById("admissions-" + id);
    const node = (tag, text, className = "") => {
        const element = document.createElement(tag);
        element.textContent = text;
        element.className = className;
        return element;
    };
    const request = async (path, options = {}) => {
        const response = await fetch("api.php?path=" + path, { cache: "no-store", ...options });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || "Admissions information could not be loaded.");
        return data;
    };
    const recordLink = student => {
        const link = node("a", student.full_name, "font-bold text-bmjs-maroon hover:underline");
        const params = new URLSearchParams({ year: student.academic_year_id, student: student.student_id });
        link.href = "admin-students.php?" + params;
        return link;
    };
    const statusLabel = status => ({
        active: "Enrolled", inactive: "Inactive", transferred: "Transferred", graduated: "Graduated",
        sor: "Struck off register", withdrawn: "Withdrawn"
    })[status] || status;
    const number = new Intl.NumberFormat();
    const dateTime = new Intl.DateTimeFormat(undefined, {
        dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Karachi"
    });

    const renderDashboard = data => {
        byId("year").textContent = data.academic_year ? "Academic year " + data.academic_year : "No active academic year";
        byId("period").textContent = data.month + (data.academic_year ? " · Active academic year" : "");
        byId("new").textContent = data.academic_year ? number.format(data.snapshot.new_students) : "—";
        byId("enrolled").textContent = data.academic_year ? number.format(data.snapshot.enrolled) : "—";
        byId("departures").textContent = data.academic_year ? number.format(data.snapshot.departures) : "—";
        byId("class-table").hidden = data.snapshot.classes.length === 0;
        byId("class-empty").textContent = data.snapshot.classes.length ? "" : "No student enrollments in the active academic year.";
        for (const group of data.snapshot.classes) {
            const row = byId("classes").insertRow();
            const heading = node("th", group.class_name, "p-2 font-semibold");
            heading.scope = "row";
            row.append(heading, node("td", number.format(group.new_students), "p-2"),
                node("td", number.format(group.enrolled), "p-2"));
        }
        byId("recent-empty").textContent = data.recent.length ? "" : "No student changes have been recorded.";
        for (const event of data.recent) {
            const row = node("li", "", "py-3");
            row.append(node("p", event.label, "text-sm font-bold"));
            if (event.full_name) {
                const identity = node("p", "", "mt-1 text-sm");
                identity.append(event.academic_year_id ? recordLink(event) : node("span", event.full_name),
                    " · " + event.admission_number);
                row.append(identity);
            }
            const meta = node("p", "", "mt-1 text-xs text-bmjs-muted");
            if (event.actor_name) meta.append(event.actor_name + " · ");
            const time = node("time", dateTime.format(new Date(event.happened_at)));
            time.dateTime = event.happened_at;
            meta.append(time);
            row.append(meta);
            byId("recent").append(row);
        }
        byId("dashboard-status").textContent = "";
    };

    const form = byId("search-form");
    const search = byId("search");
    const searchStatus = byId("search-status");
    const results = byId("search-results");
    let searchRequest = null;
    search.addEventListener("input", () => {
        searchRequest?.abort();
        results.replaceChildren();
        searchStatus.textContent = "";
    });
    form.addEventListener("submit", async event => {
        event.preventDefault();
        searchRequest?.abort();
        const term = search.value.trim();
        if (term.length < 2) {
            searchStatus.textContent = "Enter at least two characters.";
            return;
        }
        const controller = new AbortController();
        searchRequest = controller;
        results.replaceChildren();
        searchStatus.textContent = "Searching…";
        try {
            const { csrf_token } = await request("auth/csrf", { signal: controller.signal });
            const data = await request("students/search", {
                method: "POST",
                headers: { "Content-Type": "application/json", "X-CSRF-Token": csrf_token },
                body: JSON.stringify({ query: term }),
                signal: controller.signal
            });
            if (controller.signal.aborted) return;
            const total = data.students.length + data.applications.length;
            searchStatus.textContent = data.has_more ? "Showing up to 20 students and 20 applications. Narrow your search for more precise results."
                : total ? `${total} ${total === 1 ? "match" : "matches"} found.` : "No students or applications match this search.";
            for (const student of data.students) {
                const row = node("li", "", "py-3 text-sm");
                row.append(recordLink(student),
                    node("p", [student.admission_number, `${student.class_name} · ${student.section_name}`,
                        student.academic_year, statusLabel(student.status)].join(" / "), "mt-1 text-xs text-bmjs-muted"));
                results.append(row);
            }
            for (const app of data.applications) {
                const row = node("li", "", "py-3 text-sm");
                const link = node("a", app.full_name, "font-bold text-bmjs-maroon hover:underline");
                link.href = "admission-applications.php?id=" + encodeURIComponent(app.id);
                const states = { inquiry: "Inquiry", applied: "Applied", review: "Under review", accepted: "Accepted", waitlisted: "Waitlisted", closed: "Closed" };
                const placement = [app.class_name, app.section_name].filter(Boolean).join(" · ");
                row.append(link, node("p", [app.application_number, placement, app.academic_year, states[app.status]].filter(Boolean).join(" / "),
                    "mt-1 text-xs text-bmjs-muted"));
                results.append(row);
            }
        } catch (error) {
            if (!controller.signal.aborted) searchStatus.textContent = error.message;
        }
    });
    request("students/dashboard").then(renderDashboard).catch(error => {
        byId("dashboard-status").textContent = error.message;
    });
})();
