(() => {
    const byId = id => document.getElementById(id);
    const request = async path => {
        const response = await fetch(`api.php?path=${path}`, {
            credentials: "same-origin",
            headers: { Accept: "application/json" }
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || `Dashboard data could not be loaded (${response.status}).`);
        return data;
    };
    const showError = message => {
        byId("page-error").textContent = message;
        byId("page-error").classList.remove("hidden");
    };
    const load = async () => {
        try {
            const [catalog, exams, users, cases] = await Promise.all([
                request("school/catalog"),
                request("exams"),
                request("admin/users"),
                request("results/attendance-cases&status=pending")
            ]);
            if (!Array.isArray(catalog.classes) || !Array.isArray(exams.assessment_structure) ||
                !Array.isArray(users.users) || !Array.isArray(cases.cases)) {
                throw new Error("The dashboard APIs returned an invalid response.");
            }
            byId("year-badge").textContent = catalog.active_academic_year?.name || "No active academic year";
            byId("class-count").textContent = String(catalog.classes.filter(item => Number(item.is_active)).length);
            byId("assessment-count").textContent = String(new Set(
                exams.assessment_structure.filter(item => Number(item.is_active)).map(item => String(item.assessment_id))
            ).size);
            byId("admin-count").textContent = String(users.users.filter(item => item.role === "admin" && Number(item.is_active)).length);
            byId("case-count").textContent = String(cases.cases.length);
        } catch (error) {
            showError(error.message || "Dashboard data could not be loaded.");
        }
    };
    load();
})();
