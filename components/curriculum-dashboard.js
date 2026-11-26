(() => {
    const byId = id => document.getElementById("curriculum-" + id);
    const node = (tag, text, className) => {
        const element = document.createElement(tag);
        element.textContent = text;
        element.className = className;
        return element;
    };
    const get = async path => {
        const response = await fetch("api.php?path=" + path, { cache: "no-store" });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || "Could not load the curriculum dashboard.");
        return result;
    };
    const plannerCoverage = (offerings, planners) => {
        const activePlanners = planners.filter(planner => !planner.withdrawn_at);
        const coveredOfferings = new Set(activePlanners.flatMap(planner => planner.offering_ids).map(String));
        const coveredClasses = new Set(activePlanners.flatMap(planner => planner.class_ids).map(String));
        const groups = new Map();
        let totalCovered = 0;
        for (const offering of offerings) {
            const key = `${offering.class_id}:${offering.subject_id}`;
            if (!groups.has(key)) {
                groups.set(key, {
                    classId: String(offering.class_id), className: offering.class_name,
                    label: `${offering.class_name} · ${offering.subject_name}`, covered: [], missing: []
                });
            }
            const covered = coveredOfferings.has(String(offering.id)) || coveredClasses.has(String(offering.class_id));
            groups.get(key)[covered ? "covered" : "missing"].push(offering.section_name);
            if (covered) totalCovered++;
        }
        return { groups, totalCovered, total: offerings.length };
    };
    const renderCoverage = (offerings, planners) => {
        const { groups } = plannerCoverage(offerings, planners);
        const filter = byId("missing-only");
        const classes = byId("coverage-class");
        const classOptions = new Map([...groups.values()].map(group => [group.classId, group.className]));
        for (const [id, name] of classOptions) classes.add(new Option(name, id));
        filter.checked = new URLSearchParams(window.location.search).get("gaps") === "1";
        const update = () => {
            const table = byId("coverage");
            table.replaceChildren();
            let covered = 0;
            let missing = 0;
            for (const group of groups.values()) {
                if (classes.value && group.classId !== classes.value) continue;
                covered += group.covered.length;
                missing += group.missing.length;
                if (filter.checked && !group.missing.length) continue;
                const row = table.insertRow();
                const heading = node("th", group.label, "");
                heading.scope = "row";
                row.append(heading);
                for (const [type, names] of [["", group.covered], [" missing", group.missing]]) {
                    const cell = row.insertCell();
                    if (!names.length) {
                        cell.textContent = "—";
                        continue;
                    }
                    const chips = node("div", "", "curriculum-chips");
                    for (const name of names) chips.append(node("span", name, "curriculum-chip" + type));
                    cell.append(chips);
                }
            }
            byId("coverage-summary").textContent = covered + missing
                ? `${covered} of ${covered + missing} offerings covered · ${missing} missing` : "No active offerings.";
            if (!table.rows.length) {
                const cell = table.insertRow().insertCell();
                cell.colSpan = 3;
                cell.className = "curriculum-empty";
                cell.textContent = offerings.length ? "No coverage gaps for this selection." : "Set up subject offerings to track coverage.";
            }
        };
        filter.disabled = !offerings.length;
        classes.disabled = !offerings.length;
        filter.addEventListener("change", update);
        classes.addEventListener("change", update);
        update();
    };
    const renderRecent = (planners, limit = 5) => {
        const list = byId("recent");
        const latest = planners.slice(0, limit);
        if (!latest.length) list.append(node("li", "No planners have been shared this academic year.", "curriculum-empty"));
        for (const planner of latest) {
            const row = node("li", "", "curriculum-activity-row");
            const timestamp = new Date(planner.shared_at.replace(" ", "T") + "Z");
            const date = timestamp.toLocaleDateString(undefined, { dateStyle: "medium", timeZone: "Asia/Karachi" });
            const title = node("h3", "", "");
            const link = node("a", planner.title, "curriculum-link");
            link.href = "planners.php?q=" + encodeURIComponent(planner.title);
            title.append(link);
            const meta = node("div", "", "curriculum-activity-meta");
            const time = node("time", date, "");
            time.dateTime = timestamp.toISOString();
            meta.append(time);
            if (planner.withdrawn_at) meta.append(node("span", "Withdrawn", "curriculum-tag"));
            row.append(title, meta, node("p", planner.classes.join(" · ") || "No audience listed.", "text-sm text-bmjs-muted"));
            list.append(row);
        }
    };
    const questions = [
        ["usefulness", "Classroom usefulness"], ["clarity", "Clarity of instructions"],
        ["alignment", "Alignment with learning objectives"], ["timing", "Fit within lesson time"],
        ["materials", "Quality of activities and materials"]
    ];
    const colorMarker = color => {
        const marker = node("span", "", "feedback-rating-key");
        marker.style.backgroundColor = color;
        marker.setAttribute("aria-hidden", "true");
        return marker;
    };
    const scale = [
        [5, "Very satisfied", "#25654b"], [4, "Satisfied", "#4b806d"], [3, "Neutral", "#a68128"],
        [2, "Dissatisfied", "#c46b40"], [1, "Not satisfied at all", "#963652"]
    ];
    const ratingBreakdown = (responses, field) => {
        const counts = new Map(scale.map(([value]) => [value, 0]));
        let total = 0;
        for (const response of responses) {
            const value = Number(response[field]);
            if (!counts.has(value)) continue;
            counts.set(value, counts.get(value) + 1);
            total++;
        }
        return { total, ratings: scale.map(([value, label, color]) => ({
            label, color, count: counts.get(value), percent: total ? counts.get(value) / total * 100 : 0
        })) };
    };
    const percentLabel = percent => `${Math.round(percent)}%`;
    const renderBars = breakdowns => {
        const bars = byId("feedback-bars");
        bars.replaceChildren();
        for (const [field, label] of questions) {
            const { total, ratings } = breakdowns.get(field);
            const row = node("li", "", "feedback-bar-row");
            row.append(node("p", label, "text-sm font-semibold"));
            row.append(node("p", total ? `${total} ${total === 1 ? "answer" : "answers"}` : "No answers yet", "text-xs text-bmjs-muted"));
            if (total) {
                const track = node("div", "", "feedback-bar-track");
                const summary = ratings.map(rating => `${rating.label}: ${rating.count} (${percentLabel(rating.percent)})`).join(", ");
                track.setAttribute("role", "img");
                track.setAttribute("aria-label", summary);
                for (const rating of ratings.filter(item => item.count)) {
                    const segment = node("span", "", "");
                    segment.style.width = rating.percent + "%";
                    segment.style.backgroundColor = rating.color;
                    segment.title = `${rating.label}: ${rating.count} (${percentLabel(rating.percent)})`;
                    track.append(segment);
                }
                row.append(track);
            }
            bars.append(row);
        }
    };
    const renderPie = ({ total, ratings }) => {
        const target = byId("feedback-pie");
        target.replaceChildren();
        if (!total) {
            target.append(node("p", "No answers for this question yet.", "text-sm text-bmjs-muted"));
            return;
        }
        const chart = node("div", "", "feedback-pie-plot");
        chart.setAttribute("aria-hidden", "true");
        let start = 0;
        const stops = [];
        for (const rating of ratings.filter(item => item.count)) {
            const end = start + rating.percent;
            stops.push(`${rating.color} ${start}% ${end}%`);
            start = end;
        }
        chart.style.background = `conic-gradient(${stops.join(", ")})`;
        const legend = node("dl", "", "space-y-2 text-sm");
        for (const rating of ratings) {
            const row = node("div", "", "flex justify-between gap-3");
            const term = node("dt", "", "text-bmjs-muted");
            term.append(colorMarker(rating.color), rating.label);
            row.append(term, node("dd", `${rating.count} (${percentLabel(rating.percent)})`, "font-semibold"));
            legend.append(row);
        }
        target.append(chart, legend);
    };
    const renderFeedback = (planners, feedback) => {
        const select = byId("feedback-planner");
        const questionSelect = byId("feedback-question");
        for (const [field, label] of questions) questionSelect.add(new Option(label, field));
        for (const [, label, color] of scale) {
            const key = node("li", "", "");
            key.append(colorMarker(color), label);
            byId("feedback-key").append(key);
        }
        let breakdowns;
        const titles = new Map(planners.map(planner => [String(planner.id), planner.title]));
        for (const planner of planners) {
            select.add(new Option(planner.title + (planner.withdrawn_at ? " (withdrawn)" : ""), planner.id));
        }
        select.disabled = !planners.length;
        const update = () => {
            const responses = select.value ? feedback.filter(row => String(row.planner_id) === select.value) : feedback;
            const summary = byId("feedback-summary");
            const comments = responses.filter(row => row.comment);
            byId("feedback-charts").hidden = responses.length === 0;
            breakdowns = new Map(questions.map(([field]) => [field, ratingBreakdown(responses, field)]));
            summary.replaceChildren();
            if (responses.length) {
                const results = [...breakdowns.values()];
                const answers = results.reduce((sum, result) => sum + result.total, 0);
                const favorable = results.reduce((sum, result) => sum + result.ratings[0].count + result.ratings[1].count, 0);
                for (const [label, value] of [
                    ["Teacher responses", responses.length],
                    ["Satisfied or very satisfied answers", answers ? percentLabel(favorable / answers * 100) : "—"],
                    ["Written comments", comments.length]
                ]) {
                    const stat = node("div", label, "curriculum-feedback-stat");
                    stat.append(node("strong", value, ""));
                    summary.append(stat);
                }
            } else {
                summary.append(node("p", select.value ? "This planner has no responses yet." : "No teacher feedback has been submitted this academic year.", "curriculum-empty"));
            }
            renderBars(breakdowns);
            renderPie(breakdowns.get(questionSelect.value));
            const list = byId("feedback-comments");
            list.replaceChildren();
            if (!comments.length) list.append(node("li", "No written comments.", "curriculum-empty"));
            for (const response of comments) {
                const row = node("li", "", "curriculum-activity-row");
                const author = response.teacher_name || "Anonymous";
                const title = titles.get(String(response.planner_id));
                row.append(node("h3", title || "Planner", ""), node("span", author, "curriculum-activity-meta"),
                    node("p", response.comment, "whitespace-pre-wrap break-words text-sm"));
                list.append(row);
            }
        };
        select.addEventListener("change", update);
        questionSelect.addEventListener("change", () => renderPie(breakdowns.get(questionSelect.value)));
        update();
    };
    const view = document.body.dataset.curriculumView;
    Promise.all([get("planners"), view === "feedback" ? get("planners/feedback") : null]).then(([library, analysis]) => {
        byId("year").textContent = library.academic_year || "No active academic year.";
        if (view === "coverage") {
            renderCoverage(library.offerings, library.planners);
        } else if (view === "recent") {
            renderRecent(library.planners);
        } else if (view === "feedback") {
            renderFeedback(library.planners, analysis.feedback);
        } else {
            const { total, totalCovered } = plannerCoverage(library.offerings, library.planners);
            byId("overview-coverage").textContent = total ? percentLabel(totalCovered / total * 100) : "—";
            byId("overview-coverage-detail").textContent = total ? `${totalCovered} of ${total} offerings covered` : "No active subject offerings.";
            byId("overview-recent").textContent = library.planners.filter(planner => !planner.withdrawn_at).length;
            byId("overview-gaps").textContent = total - totalCovered;
            renderRecent(library.planners, 3);
        }
        byId("status").textContent = "";
    }).catch(error => {
        const status = byId("status");
        status.dataset.error = "";
        status.textContent = error.message;
        const retry = node("a", "Try again", "curriculum-link");
        retry.href = window.location.href;
        status.append(retry);
    });
})();
