(() => {
    const byId = id => document.getElementById(id);
    const state = { events: [], cursor: null, generation: 0, timer: null, search: "" };
    const showError = message => {
        byId("page-error").textContent = message;
        byId("page-error").classList.remove("hidden");
    };
    const detailText = value => {
        if (!value) return "";
        if (typeof value !== "string") return JSON.stringify(value);
        try {
            return JSON.stringify(JSON.parse(value));
        } catch {
            return value;
        }
    };
    const render = () => {
        const events = state.events;
        const list = byId("event-list");
        list.replaceChildren();
        events.forEach(event => {
            const row = document.createElement("li");
            row.className = "flex flex-col gap-2 py-4 sm:flex-row sm:items-start sm:justify-between";
            const content = document.createElement("div");
            const heading = document.createElement("p");
            heading.className = "font-semibold";
            heading.textContent = `${String(event.action || "activity").replaceAll("_", " ")} · ${event.actor_name || "System"} `;
            const detail = document.createElement("p");
            detail.className = "mt-1 text-sm text-bmjs-muted";
            detail.textContent = [event.entity_type, event.entity_id, detailText(event.details)].filter(Boolean).join(" · ");
            const role = document.createElement("p");
            role.className = "mt-1 text-xs text-gray-400";
            role.textContent = event.actor_role || "Unknown role";
            content.append(heading, detail, role);
            const time = document.createElement("time");
            time.className = "shrink-0 text-xs text-bmjs-muted";
            time.dateTime = event.created_at || "";
            const date = event.created_at ? new Date(event.created_at) : null;
            time.textContent = date && !Number.isNaN(date.getTime()) ? date.toLocaleString() : (event.created_at || "Time unavailable");
            row.append(content, time);
            list.append(row);
        });
        byId("event-count").textContent = `${events.length} matching events loaded${state.cursor ? " · More available" : ""}`;
        byId("load-more").classList.toggle("hidden", !state.cursor);
        byId("empty-state").classList.toggle("hidden", events.length > 0);
    };
    const load = async (more = false) => {
        const generation = ++state.generation;
        if (!more) { state.events = []; state.cursor = null; state.search = byId("search").value.trim(); render(); }
        byId("load-more").disabled = true;
        try {
            const params = new URLSearchParams({ search: state.search, limit: "100" });
            if (more && state.cursor) params.set("before_id", String(state.cursor));
            const response = await fetch(`api.php?path=audit&${params}`, {
                credentials: "same-origin",
                headers: { Accept: "application/json" }
            });
            const data = await response.json();
            if (generation !== state.generation) return;
            if (!response.ok) throw new Error(data.error || `Audit events could not be loaded (${response.status}).`);
            if (!Array.isArray(data.events)) throw new Error("The audit API returned an invalid event list.");
            state.events = more ? [...state.events, ...data.events] : data.events;
            state.cursor = data.next_cursor;
            byId("page-error").classList.add("hidden");
            render();
        } catch (error) {
            if (generation === state.generation) showError(error.message || "Audit events could not be loaded.");
        } finally {
            if (generation === state.generation) byId("load-more").disabled = false;
        }
    };
    byId("search").addEventListener("input", () => {
        ++state.generation;
        byId("load-more").disabled = true;
        clearTimeout(state.timer); state.timer = setTimeout(() => load(), 250);
    });
    byId("load-more").addEventListener("click", () => load(true));
    load();
})();
