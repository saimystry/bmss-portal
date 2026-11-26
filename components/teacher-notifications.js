(() => {
    const readSet = key => {
        try {
            const value = JSON.parse(localStorage.getItem(key) || "[]");
            return new Set(Array.isArray(value) ? value.filter(item => typeof item === "string") : []);
        } catch (error) {
            console.error("Unable to read teacher notification state.", error);
            return new Set();
        }
    };
    const saveSet = (key, value) => {
        try {
            localStorage.setItem(key, JSON.stringify([...value]));
        } catch (error) {
            console.error("Unable to save teacher notification state.", error);
        }
    };
    const request = async path => {
        const response = await fetch(`api.php?path=${path}`, {
            credentials: "same-origin",
            headers: { Accept: "application/json" }
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || `Request failed (${response.status}).`);
        return data;
    };
    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const daysLabel = milliseconds => {
        const days = Math.ceil(Math.abs(milliseconds) / 86400000);
        return days === 1 ? "1 day" : `${days} days`;
    };
    const notificationDescription = item => {
        if (item.type === "returned") return item.note || "The Admin returned this submission for correction.";
        const remaining = item.deadline - Date.now();
        const deadline = new Date(item.deadline);
        const today = new Date();
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        const time = deadline.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
        if (remaining < 0) return `Overdue. The deadline was ${deadline.toLocaleString()}. Submit your marks as soon as possible.`;
        if (deadline.toDateString() === today.toDateString()) return `Due today at ${time}. Submit your marks before the deadline.`;
        if (deadline.toDateString() === tomorrow.toDateString()) return `Due tomorrow at ${time}. Submit your marks before the deadline.`;
        return `Due in ${daysLabel(remaining)}. Submit your marks before the deadline.`;
    };

    const initialize = async teacherId => {
        const header = document.querySelector(".main-wrapper header");
        if (!header) {
            console.error("Teacher notifications could not find the portal header.");
            return;
        }
        const storageKey = `bmss_teacher_notifications_v1_${teacherId}`;
        const seenKey = `${storageKey}_popup_seen`;
        const readIds = readSet(`${storageKey}_read`);
        const popupSeen = readSet(seenKey);
        let notifications = [];
        let refreshError = "";
        let refreshing = null;
        let refreshQueued = false;
        const persistRead = async () => {
            if (!globalThis.BMJS_PERSISTENT_NOTICES) return;
            try {
                const available = await request("operations/notices");
                const keys = (available.notices || []).filter(item => readIds.has(item.key)).map(item => item.key);
                if (!keys.length) return;
                const csrf = await request("auth/csrf");
                const response = await fetch("api.php?path=operations/notices", { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json", "X-CSRF-Token": csrf.csrf_token }, body: JSON.stringify({ keys, action: "read" }) });
                if (!response.ok) throw new Error("Read states could not be synchronized.");
            } catch (error) { console.warn("Notification read state is saved locally; server synchronization will retry on refresh."); }
        };

        const button = element("button", "relative inline-flex min-h-10 items-center gap-2 rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm font-semibold text-bmjs-text hover:border-bmjs-maroon focus:outline-none focus:ring-2 focus:ring-bmjs-maroon", "Notifications");
        button.type = "button";
        button.setAttribute("aria-label", "Notifications");
        const icon = element("i", "fa-regular fa-bell");
        icon.setAttribute("aria-hidden", "true");
        button.prepend(icon);
        const countBadge = element("span", "hidden min-w-5 rounded-full bg-bmjs-maroon px-1.5 py-0.5 text-center text-xs font-bold text-white", "0");
        countBadge.setAttribute("aria-live", "polite");
        button.append(countBadge);
        header.append(button);

        const dialog = element("dialog", "w-[min(42rem,calc(100%-2rem))] max-h-[85vh] overflow-hidden rounded-2xl border border-gray-200 bg-white p-0 text-bmjs-text shadow-2xl backdrop:bg-black/40");
        dialog.setAttribute("aria-labelledby", "teacher-notifications-title");
        const panel = element("div", "flex max-h-[85vh] flex-col");
        const panelHeader = element("div", "flex items-start justify-between gap-4 border-b border-gray-100 p-5");
        const headingGroup = element("div");
        headingGroup.append(
            element("h2", "font-heading text-xl font-bold", "Notifications"),
            element("p", "mt-1 text-sm text-bmjs-muted", "Returned marks and assessment submission reminders.")
        );
        headingGroup.firstChild.id = "teacher-notifications-title";
        const closeButton = element("button", "rounded-lg px-3 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-100", "Close");
        closeButton.type = "button";
        closeButton.addEventListener("click", () => dialog.close());
        panelHeader.append(headingGroup, closeButton);
        const errorBox = element("p", "hidden mx-5 mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800");
        errorBox.setAttribute("role", "alert");
        const list = element("div", "min-h-24 flex-1 space-y-3 overflow-y-auto p-5");
        const panelFooter = element("div", "flex justify-end border-t border-gray-100 p-4");
        const markReadButton = element("button", "rounded-xl bg-bmjs-maroon px-4 py-2 text-sm font-semibold text-white hover:bg-bmjs-maroon/90", "Mark all as read");
        markReadButton.type = "button";
        markReadButton.addEventListener("click", () => {
            notifications.forEach(item => readIds.add(item.id));
            saveSet(`${storageKey}_read`, readIds);
            persistRead();
            render();
        });
        panelFooter.append(markReadButton);
        panel.append(panelHeader, errorBox, list, panelFooter);
        dialog.append(panel);
        document.body.append(dialog);

        const render = () => {
            const unreadCount = notifications.filter(item => !readIds.has(item.id)).length;
            countBadge.textContent = String(unreadCount);
            countBadge.classList.toggle("hidden", unreadCount === 0);
            list.replaceChildren();
            errorBox.textContent = refreshError;
            errorBox.classList.toggle("hidden", !refreshError);
            if (!notifications.length) {
                list.append(element("p", "py-8 text-center text-sm text-bmjs-muted", "You have no notifications."));
                markReadButton.disabled = true;
                markReadButton.classList.add("opacity-50");
                return;
            }
            markReadButton.disabled = unreadCount === 0;
            markReadButton.classList.toggle("opacity-50", unreadCount === 0);
            notifications.forEach(item => {
                const card = element("article", `rounded-xl border p-4 ${readIds.has(item.id) ? "border-gray-100 bg-gray-50" : "border-amber-200 bg-amber-50/60"}`);
                const titleRow = element("div", "flex flex-wrap items-center justify-between gap-2");
                titleRow.append(
                    element("h3", "font-semibold", item.title),
                    element("span", "text-xs font-semibold text-bmjs-muted", item.context)
                );
                card.append(titleRow, element("p", "mt-2 text-sm leading-6 text-gray-700", notificationDescription(item)));
                if (item.type === "returned") {
                    card.append(element("p", "mt-3 text-xs font-bold uppercase tracking-wide text-bmjs-muted", "Admin’s message"));
                    card.append(element("p", "mt-1 whitespace-pre-wrap text-sm leading-6 text-gray-800", item.note || "The Admin returned this submission for correction."));
                }
                const openLink = element("a", "mt-3 inline-flex text-sm font-bold text-bmjs-maroon hover:underline", "Open marks entry");
                openLink.href = item.href;
                card.append(openLink);
                list.append(card);
            });
        };

        const refresh = async (showReturnedPopup = true) => {
            try {
                const bootstrap = await request("bootstrap");
                if (!bootstrap.academic_year?.id || !Array.isArray(bootstrap.assignments)) {
                    throw new Error("The teacher notification data is incomplete.");
                }
                const classesById = new Map((bootstrap.classes || []).map(item => [String(item.id), item.name]));
                const sectionsById = new Map((bootstrap.sections || []).map(item => [String(item.id), item.name]));
                const subjectsById = new Map((bootstrap.subjects || []).map(item => [String(item.id), item.name]));
                const gradingModes = new Map((bootstrap.subjects || []).map(item => [String(item.id), item.grading_mode]));
                const assignments = bootstrap.assignments.map(item => ({
                    ...item,
                    class_name: classesById.get(String(item.class_id)) || `Class ${item.class_id}`,
                    section_name: sectionsById.get(String(item.section_id)) || `Section ${item.section_id}`,
                    subject_name: subjectsById.get(String(item.subject_id)) || `Subject ${item.subject_id}`
                }));
                const classIds = [...new Set(assignments.map(item => String(item.class_id)))];
                const [resultData, examData] = await Promise.all([
                    request("results"),
                    Promise.all(classIds.map(classId => request(
                        `exams&academic_year_id=${encodeURIComponent(bootstrap.academic_year.id)}&class_id=${encodeURIComponent(classId)}`
                    )))
                ]);
                if (!Array.isArray(resultData.results) || examData.some(data => !Array.isArray(data.assessment_structure))) {
                    throw new Error("The results or assessment API returned invalid notification data.");
                }
                const latestVersion = new Map();
                const structures = examData.flatMap(data => data.assessment_structure);
                structures.forEach(item => {
                    const classId = String(item.class_id);
                    const version = Number(item.version_number);
                    if (!latestVersion.has(classId) || version > latestVersion.get(classId)) latestVersion.set(classId, version);
                });
                const results = new Map();
                resultData.results.forEach(row => {
                    const current = results.get(String(row.id));
                    if (!current || Number(row.current_revision) > Number(current.current_revision)) {
                        results.set(String(row.id), {
                            id: String(row.id),
                            offering_id: String(row.offering_id),
                            assessment_id: String(row.assessment_id),
                            assessment_stable_key: row.assessment_stable_key,
                            assessment_name: row.assessment_name,
                            status: row.status,
                            current_revision: String(row.current_revision),
                            return_event_id: row.return_event_id,
                            teacher_id: String(row.teacher_id),
                            is_current_logical_result: row.is_current_logical_result,
                            updated_at: row.updated_at,
                            review_note: row.review_note
                        });
                    }
                });
                const activeStructures = [...new Map(structures.filter(item =>
                    Number(item.is_active) === 1 &&
                    Number(item.version_number) === latestVersion.get(String(item.class_id))
                ).map(item => [String(item.assessment_id), item])).values()];
                const resultFor = (offeringId, assessment) => {
                    const matching = [...results.values()].filter(item =>
                        item.offering_id === String(offeringId)
                    );
                    return matching.find(item => item.assessment_id === String(assessment.assessment_id)) ||
                        matching.find(item => item.assessment_stable_key === assessment.stable_key) ||
                        null;
                };
                const next = [];
                results.forEach(result => {
                    if (result.status !== "returned" || result.teacher_id !== String(teacherId)
                        || Number(result.is_current_logical_result) === 0) return;
                    const assignment = assignments.find(item => String(item.offering_id) === result.offering_id);
                    if (!assignment) return;
                    const title = `Marks returned · ${assignment.subject_name}`;
                    next.push({
                        id: `returned:${result.id}:${result.return_event_id || result.current_revision}`,
                        type: "returned",
                        title,
                        context: `${assignment.class_name} · ${assignment.section_name} · ${result.assessment_name || "Assessment"}`,
                        note: result.review_note || "",
                        href: `mark_entry.php?result_id=${encodeURIComponent(result.id)}`
                    });
                });
                assignments.forEach(assignment => {
                    activeStructures
                        .filter(item => String(item.class_id) === String(assignment.class_id) && item.entry_deadline
                            && (item.mode !== "calculated" || Number(item.teacher_comments) === 1 || gradingModes.get(String(assignment.subject_id)) === "grade"))
                        .forEach(assessment => {
                            const result = resultFor(assignment.offering_id, assessment);
                            if (result && ["submitted", "approved", "returned"].includes(result.status)) return;
                            const deadline = new Date(String(assessment.entry_deadline).replace(" ", "T")).getTime();
                            if (!Number.isFinite(deadline) || Date.now() < deadline - 3 * 86400000) return;
                            next.push({
                                id: `missing:${assignment.offering_id}:${assessment.stable_key}:${assessment.entry_deadline}`,
                                type: "missing",
                                title: `Submission needed · ${assignment.subject_name}`,
                                context: `${assignment.class_name} · ${assignment.section_name} · ${assessment.name}`,
                                deadline,
                                href: "mark_entry.php"
                            });
                        });
                });
                notifications = next.sort((left, right) =>
                    (left.type === "returned" ? 0 : 1) - (right.type === "returned" ? 0 : 1) ||
                    (left.deadline || 0) - (right.deadline || 0) ||
                    left.title.localeCompare(right.title)
                );
                refreshError = "";
                if (globalThis.BMJS_PERSISTENT_NOTICES) {
                    try {
                        const server = await request("operations/notices");
                        (server.notices || []).filter(item => item.read_at || item.acknowledged_at).forEach(item => { readIds.add(item.key); popupSeen.add(item.key); });
                        saveSet(`${storageKey}_read`, readIds); saveSet(seenKey, popupSeen);
                    } catch (error) { /* Existing instant return notifications remain usable during a temporary centre outage. */ }
                }
                render();
                const unseenReturns = notifications.filter(item => item.type === "returned" && !popupSeen.has(item.id));
                if (showReturnedPopup && unseenReturns.length && !dialog.open) {
                    unseenReturns.forEach(item => popupSeen.add(item.id));
                    saveSet(seenKey, popupSeen);
                    dialog.showModal();
                }
            } catch (error) {
                refreshError = error instanceof Error ? error.message : "Unable to load teacher notifications.";
                console.error("Unable to refresh teacher notifications.", error);
                render();
            }
        };

        button.addEventListener("click", () => {
            render();
            if (!dialog.open) dialog.showModal();
            notifications.forEach(item => readIds.add(item.id));
            saveSet(`${storageKey}_read`, readIds);
            persistRead();
            render();
        });
        const refreshOnce = () => {
            if (refreshing) { refreshQueued = true; return refreshing; }
            refreshing = refresh().finally(() => {
                refreshing = null;
                if (refreshQueued) { refreshQueued = false; refreshOnce(); }
            });
            return refreshing;
        };
        await refreshOnce();
        let stream = null;
        let lastStamp = null;
        let connected = false;
        const connect = () => {
            if (stream || !window.EventSource || document.visibilityState === "hidden") return;
            stream = new window.EventSource("api.php?path=teacher-events");
            stream.addEventListener("teacher-state", event => {
                connected = true;
                const { stamp } = JSON.parse(event.data);
                if (stamp === lastStamp) return;
                lastStamp = stamp;
                // Reload an open Marks Entry view as soon as a return is observed.
                window.dispatchEvent(new CustomEvent("bmjs:teacher-state-changed"));
                refreshOnce();
            });
            stream.addEventListener("access-ended", () => {
                connected = false; stream.close(); stream = null;
                window.location.assign("login_page.php");
            });
            stream.onerror = () => { connected = false; };
        };
        connect();
        window.addEventListener("focus", () => { refreshOnce(); connect(); });
        document.addEventListener("visibilitychange", () => {
            if (document.visibilityState === "hidden") {
                stream?.close(); stream = null; connected = false;
            } else {
                window.dispatchEvent(new CustomEvent("bmjs:teacher-state-changed"));
                refreshOnce(); connect();
            }
        });
        window.addEventListener("pagehide", () => stream?.close());
        // Fallback for servers/browsers that cannot deliver an event stream.
        window.setInterval(() => {
            if (document.visibilityState === "visible" && !connected) {
                window.dispatchEvent(new CustomEvent("bmjs:teacher-state-changed"));
                refreshOnce();
            }
        }, 2000);
        window.setInterval(() => {
            if (document.visibilityState === "visible") refreshOnce();
        }, 60000);
    };

    window.BmjsTeacherNotifications = { initialize };
})();
