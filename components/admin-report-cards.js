(() => {
    const $ = id => document.getElementById(id);
    const state = { catalog: null, structures: [], cards: [], template: null, templateType: "standard", commentsEnabled: false, attendance: [], homeroomAssignments: [], previewGeneration: 0, previewCard: null, reportRequest: 0, structureRequest: 0, templateRequest: 0, context: null };
    const invalidateReports = () => {
        ++state.reportRequest; ++state.previewGeneration;
        state.cards = []; state.context = null; state.previewCard = null;
        $("reports-panel").classList.add("hidden"); $("download-section").disabled = true;
        $("report-dialog").close();
    };
    const request = async (path, method = "GET", body = null) => {
        const headers = { Accept: "application/json" };
        if (body !== null) {
            const csrfResponse = await fetch("api.php?path=auth/csrf", { credentials: "same-origin", headers });
            const csrf = await csrfResponse.json();
            if (!csrfResponse.ok) throw new Error(csrf.error || "Unable to start a secure request.");
            headers["Content-Type"] = "application/json";
            headers["X-CSRF-Token"] = csrf.csrf_token;
        }
        const response = await fetch(`api.php?path=${path}`, {
            method, credentials: "same-origin", headers,
            ...(body === null ? {} : { body: JSON.stringify(body) })
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || `Report-card data could not be loaded (${response.status}).`);
        return data;
    };
    const showError = message => {
        $("page-error").textContent = message;
        $("page-error").classList.remove("hidden");
    };
    const gradeMarkup = label => {
        const colors = {
            "A*": ["#ecfdf5", "#047857"],
            "A": ["#ecfdf5", "#047857"],
            "B": ["#fefce8", "#854d0e"],
            "C": ["#ffedd5", "#9a3412"],
            "D": ["#fee2e2", "#b91c1c"],
            "U": ["#a16207", "#ffffff"]
        };
        const value = String(label || "—");
        const [background, color] = colors[value.trim().toUpperCase()] || ["#f3f4f6", "#374151"];
        const circle = value.trim().toUpperCase() === "U";
        const shape = circle
            ? "min-width:20px;height:20px;padding:0;line-height:20px;text-align:center;"
            : "min-width:20px;min-height:20px;padding:2px 9px;line-height:16px;text-align:center;";
        return `<span style="display:inline-block;box-sizing:border-box;border-radius:9999px;${shape}font-size:0.8em;font-weight:700;background-color:${background};color:${color}">${esc(value)}</span>`;
    };
    const esc = value => String(value ?? "").replace(/[&<>"']/g, char => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;"
    })[char]);
    const selectedClass = () => state.catalog.classes.find(item => String(item.id) === $("class-select").value);
    const selectedSection = () => selectedClass()?.sections.find(item => String(item.id) === $("section-select").value);
    const currentAssessment = () => state.structures.find(item =>
        String(item.assessment_id) === $("assessment-select").value
    );
    const renderReadiness = (ready, title, detail = "") => {
        $("readiness").className = `mb-5 rounded-2xl border p-5 ${ready ? "border-emerald-200 bg-emerald-50" : "border-amber-200 bg-amber-50"}`;
        const heading = document.createElement("h2");
        heading.className = "font-heading font-bold";
        heading.textContent = title;
        const message = document.createElement("p");
        message.className = "mt-1 text-sm";
        message.textContent = detail;
        $("readiness").replaceChildren(heading, message);
    };
    const reportSubjectRank = subject => {
        if (subject.grading_mode === "grade") return 1000;
        const name = String(subject.subject_name || "").toLowerCase().replace(/[^a-z0-9]/g, "");
        return ({ englishlanguage: 0, englishlang: 0, englishliterature: 1, englishlit: 1,
            urdulanguage: 2, urdulang: 2, urduliterature: 3, urdulit: 3,
            mathematics: 4, maths: 4, math: 4 })[name] ?? 100;
    };
    const reportSubjects = card => card.subjects.filter(subject =>
        !(subject.excluded && subject.exception_label === "Subject exempt")
    ).sort((left, right) => reportSubjectRank(left) - reportSubjectRank(right));
    const subjectTable = card => {
        const context = card.reportContext || state.context;
        let earned = 0;
        let possible = 0;
        const cell = value => `<td style="height:29.9px;padding:0 4px;line-height:1.2;text-align:center!important;vertical-align:middle!important;">${value}</td>`;
        const commentRow = subject => {
            if (context.templateType !== "comments" || !context.commentsEnabled) return "";
            const comment = String(subject.result?.teacher_comment || "").trim() || "-";
            const urdu = window.BMJSUrduComments.arabic.test(comment);
            const text = urdu ? `<div class="report-urdu-comment" lang="ur" dir="auto">${esc(comment)}</div>` : esc(comment);
            return `<tr class="subject-comment-row"><td style="padding:4px 7px;text-align:left;vertical-align:middle;font-size:12px;font-weight:700;">Teacher Comment</td><td colspan="4" style="padding:4px 7px;text-align:left;vertical-align:middle;font-size:12px;white-space:pre-wrap;">${text}</td></tr>`;
        };
        const rows = reportSubjects(card).map(subject => {
            const result = subject.result || {};
            if (subject.excluded) return `<tr>${cell(esc(subject.subject_name))}${cell("—")}${cell("—")}${cell("—")}${cell(esc(subject.exception_label || "Excluded"))}</tr>`;
            if (subject.grading_mode === "grade") {
                return `<tr>${cell(esc(subject.subject_name))}${cell("-")}${cell("-")}${cell("-")}${cell(gradeMarkup(result.grade || "-"))}</tr>${commentRow(subject)}`;
            }
            if (subject.excluded) return `<tr>${cell(esc(subject.subject_name))}${cell("-")}${cell("-")}${cell("-")}${cell("-")}</tr>${commentRow(subject)}`;
            const faMaximum = Number(subject.fa_maximum || 0);
            const saMaximum = Number(subject.sa_maximum || 0);
            const maximum = subject.eligible_maximum != null ? Number(subject.eligible_maximum) : result.eligible_maximum != null ? Number(result.eligible_maximum) : faMaximum + saMaximum;
            const fa = result.formative_marks == null ? null : Number(result.formative_marks);
            const sa = result.summative_marks == null ? null : Number(result.summative_marks);
            const total = result.effective_percentage == null
                ? (fa || 0) + (sa || 0)
                : maximum * Number(result.effective_percentage) / 100;
            earned += total;
            possible += maximum;
            const percentageValue = result.effective_percentage == null
                ? maximum > 0 ? total / maximum * 100 : null
                : Number(result.effective_percentage);
            const percentage = percentageValue === null ? "-" : `${Math.round(percentageValue)}%`;
            const displayedTotal = result.effective_percentage == null ? total : total.toFixed(2);
            return `<tr>${cell(esc(subject.subject_name))}${cell(maximum || "-")}${cell(maximum > 0 ? displayedTotal : "-")}${cell(percentage)}${cell(gradeMarkup(result.grade || "-"))}</tr>${commentRow(subject)}`;
        }).join("");
        const overallPercentage = possible > 0 ? Math.round(earned / possible * 100) : null;
        const overallGrade = overallPercentage === null
            ? "-"
            : (context.gradingScale || []).find(band => overallPercentage >= Number(band.minimum_percentage))?.grade_label || "-";
        const overall = overallPercentage === null ? "-" : `${overallPercentage}%`;
        const overallCell = value => `<td style="height:31.7px;padding:0 4px;line-height:1.2;text-align:center!important;vertical-align:middle!important;background:#f2f2f2;font-weight:700;">${value}</td>`;
        return `<table><colgroup><col style="width:44%"><col style="width:15%"><col style="width:18%"><col style="width:11%"><col style="width:12%"></colgroup><thead><tr><th>Subject</th><th>Total Marks</th><th>Obtained Marks</th><th>%</th><th>Grade</th></tr></thead><tbody>${rows}</tbody><tfoot><tr>${overallCell("Overall")}${overallCell(possible || "-")}${overallCell(possible ? earned : "-")}${overallCell(overall)}${overallCell(gradeMarkup(overallGrade))}</tr></tfoot></table>`;
    };
    const template = context => context.template?.html_content ||
        `<article><header><img src="img/logo.png?v=bmss-westridge" alt="" width="76"><strong>Benchmark School System · Westridge Campus</strong></header><h1>Student Report Card</h1><p>{{assessment.name}} · {{academic_year}}</p><p>{{student.name}} · {{student.admission_number}} · {{class.name}} · {{section}}</p>{{subject_results_table}}<p>Attendance: {{attendance.days_attended}} / {{attendance.total_days}} days ({{attendance.days_absent}} absent)</p><p>Approved: {{approved_at}}</p></article>`;
    const gradingScaleTable = context => {
        const bands = [...(context.gradingScale || [])].sort((a, b) => Number(b.minimum_percentage) - Number(a.minimum_percentage));
        const rows = bands.map((band, index) => {
            const minimum = Number(band.minimum_percentage);
            const range = index === 0 ? `${minimum}% - 100%` : `${minimum}% to below ${Number(bands[index - 1].minimum_percentage)}%`;
            return `<tr><td>${esc(range)}</td><td>${esc(band.grade_label)}</td></tr>`;
        }).join("");
        return `<table class="grading"><colgroup><col style="width:78%"><col style="width:22%"></colgroup><tr><th colspan="2">Grading Scale</th></tr>${rows}</table>`;
    };
    const securedDocument = (html, title = "Student Report Card") => {
        const policy = '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src \'self\' data:; font-src \'self\'; object-src \'none\'; base-uri \'none\'; form-action \'none\';">';
        const doc = /<html[\s>]/i.test(html) ? html : `<!doctype html><html><head><meta charset="utf-8"></head><body>${html}</body></html>`;
        const withHead = /<head[\s>]/i.test(doc) ? doc :
            doc.replace(/<html([^>]*)>/i, `<html$1><head></head>`);
        const titleMarkup = `<title>${esc(title)} - Report Card</title>`;
        const withTitle = /<title[\s>]/i.test(withHead)
            ? withHead.replace(/<title[\s\S]*?<\/title>/i, titleMarkup)
            : withHead.replace(/<head([^>]*)>/i, `<head$1>${titleMarkup}`);
        const fontUrl = new URL("assets/fonts/jameel-noori-nastaleeq.ttf", window.location.href).href;
        const commentStyles = html.includes('class="report-urdu-comment"') ? `<style>
            @font-face { font-family: "Jameel Noori Nastaleeq"; src: url("${fontUrl}") format("truetype");
                unicode-range: U+0600-06FF, U+0750-077F, U+0870-089F, U+08A0-08FF, U+FB50-FDFF, U+FE70-FEFF; }
            .report-urdu-comment { font: 400 18px/1.9 "Jameel Noori Nastaleeq", sans-serif;
                text-align: start; white-space: pre-wrap; overflow-wrap: anywhere; }
        </style>` : "";
        return withTitle.replace(/<head([^>]*)>/i, `<head$1>${policy}${commentStyles}`);
    };
    const attendanceFor = studentId => state.attendance.find(item => String(item.student_id) === String(studentId));
    const reportHtml = card => {
        const context = card.reportContext || state.context;
        if (!context) throw new Error("Reload this report before previewing or exporting it.");
        const student = card.student;
        const attendance = context.attendance.find(item => String(item.student_id) === String(student.id));
        const approvals = card.subjects.map(subject => subject.result?.approved_at)
            .filter(Boolean).sort();
        const values = {
            "student.name": student.full_name,
            "student.admission_number": student.admission_number,
            "class.name": context.className,
            section: context.sectionName,
            academic_year: context.yearName,
            "assessment.name": context.assessmentName,
            "assessment.term": context.assessmentType,
            "class_teacher.name": context.homeroomName,
            "deputy_directress.name": "",
            approved_at: approvals.length ? new Date(approvals[approvals.length - 1]).toLocaleDateString() : "—",
            "attendance.total_days": attendance?.total_days ?? "-",
            "attendance.days_attended": attendance?.days_attended ?? "-",
            "attendance.days_absent": attendance?.days_attended === null || attendance?.days_attended === undefined
                ? "-" : Number(attendance.total_days) - Number(attendance.days_attended)
        };
        const html = template(context).replace(/{{\s*([a-zA-Z0-9_.]+)\s*}}/g, (token, key) =>
            key === "subject_results_table" ? subjectTable(card) : key === "grading_scale_table" ? gradingScaleTable(context) : esc(values[key] ?? token)
        ).replace(/((?:src|href)\s*=\s*)(["'])img\/([^"']+)\2/gi, (_, prefix, quote, asset) =>
            `${prefix}${quote}${new URL(`img/${asset}`, window.location.href).href}${quote}`
        );
        return securedDocument(html, student.full_name);
    };
    const fitReportLayout = frame => {
        const doc = frame.contentDocument;
        const page = doc?.querySelector(".page");
        const content = page?.querySelector(".content");
        if (!page || !content) return;
        const footerHeight = Math.max(0, ...[...page.querySelectorAll(".sig")].map(item => item.scrollHeight));
        const contentBottom = content.getBoundingClientRect().top - page.getBoundingClientRect().top
            + Math.max(content.scrollHeight, content.getBoundingClientRect().height);
        page.style.minHeight = `${Math.max(1123, Math.ceil(contentBottom + Math.max(180, footerHeight + 110)))}px`;
    };
    const openReport = card => {
        const student = card.student;
        state.previewCard = card;
        $("dialog-title").textContent = `${student.full_name} · Report Card`;
        const context = card.reportContext || state.context;
        $("dialog-meta").textContent = `${context.className} · ${context.sectionName} · ${context.assessmentName}`;
        const generation = ++state.previewGeneration;
        const oldPreview = $("report-preview");
        const preview = document.createElement("iframe");
        preview.id = "report-preview";
        preview.title = "Finalized student report card";
        preview.className = oldPreview.className;
        preview.setAttribute("sandbox", "allow-modals allow-same-origin");
        preview.addEventListener("load", () => {
            fitReportLayout(preview);
            if (generation === state.previewGeneration && !$("report-dialog").open) $("report-dialog").showModal();
        }, { once: true });
        preview.srcdoc = reportHtml(card);
        oldPreview.replaceWith(preview);
    };
    const safeFileName = value => String(value || "Student")
        .normalize("NFKD")
        .replace(/[<>:"/\\|?*\u0000-\u001f]/g, "")
        .replace(/\s+/g, " ")
        .trim()
        .replace(/[. ]+$/g, "") || "Student";
    const pause = () => new Promise(resolve => window.setTimeout(resolve, 0));
    const renderReportCanvas = async (frame, card) => {
        await new Promise((resolve, reject) => {
            frame.addEventListener("load", resolve, { once: true });
            frame.addEventListener("error", () => reject(new Error(`Could not render ${card.student.full_name}'s report.`)), { once: true });
            frame.srcdoc = reportHtml(card);
        });
        const document = frame.contentDocument;
        if (!document?.body) throw new Error(`Could not read ${card.student.full_name}'s report for PDF export.`);
        const body = document.body;
        body.style.width = "794px";
        body.style.minHeight = "1123px";
        body.style.margin = "0";
        body.style.display = "flow-root";
        const urdu = document.querySelector(".report-urdu-comment");
        if (urdu) {
            const font = `18px ${window.BMJSUrduComments.font}`;
            const faces = await document.fonts.load(font, urdu.textContent);
            if (!faces.length) throw new Error("The Urdu comment font could not be loaded.");
            await window.document.fonts.load(font, urdu.textContent);
        }
        await document.fonts.ready;
        fitReportLayout(frame);
        const height = Math.max(1123, body.scrollHeight, document.documentElement.scrollHeight);
        frame.style.height = `${height}px`;
        await pause();
        // html2canvas measures fonts in the portal document. Tailwind's block
        // image reset otherwise shifts the measured text baseline in PDF tables.
        const metricsStyle = window.document.createElement("style");
        metricsStyle.textContent = 'body > div[style*="visibility: hidden"] { line-height: normal !important; } body > div[style*="visibility: hidden"] img { display: inline-block !important; max-width: none !important; }';
        window.document.head.append(metricsStyle);
        try {
            const canvas = await window.html2canvas(body, {
            backgroundColor: "#ffffff",
            scale: 2,
            logging: false,
            useCORS: false,
            width: 794,
            height,
            windowWidth: 794,
            windowHeight: height,
            scrollX: 0,
            scrollY: 0
            });
            const origin = body.getBoundingClientRect().top;
            canvas.bmjsPageBreaks = [...body.querySelectorAll(".results tbody tr:not(.subject-comment-row), .lower, .sig")]
                .map(item => Math.round((item.getBoundingClientRect().top - origin) * canvas.width / 794))
                .sort((a, b) => a - b);
            return canvas;
        } finally { metricsStyle.remove(); }
    };
    const pdfFromCanvas = (canvas, filename) => {
        const { jsPDF } = window.jspdf || {};
        if (!jsPDF) throw new Error("PDF export is unavailable. Refresh the page and try again.");
        const pdf = new jsPDF({ orientation: "portrait", unit: "pt", format: "a4", compress: true });
        const pageWidth = pdf.internal.pageSize.getWidth();
        const pageHeight = pdf.internal.pageSize.getHeight();
        const scale = pageWidth / canvas.width;
        // Round up so the sub-pixel A4 ratio does not add a blank trailing page.
        const pagePixels = Math.ceil(pageHeight / scale);
        let top = 0;
        while (top < canvas.height) {
            const margin = top > 0 ? 24 : 0;
            const availableHeight = pageHeight - margin * 2;
            const limit = top > 0 ? Math.floor(availableHeight / scale) : pagePixels;
            let sliceHeight = Math.min(limit, canvas.height - top);
            if (canvas.height - top > limit) {
                const breaks = (canvas.bmjsPageBreaks || []).filter(point => point > top + limit / 4 && point <= top + limit);
                if (breaks.length) sliceHeight = breaks[breaks.length - 1] - top;
            }
            const slice = document.createElement("canvas");
            slice.width = canvas.width;
            slice.height = sliceHeight;
            slice.getContext("2d").drawImage(canvas, 0, top, canvas.width, sliceHeight, 0, 0, canvas.width, sliceHeight);
            if (top > 0) pdf.addPage();
            pdf.addImage(slice.toDataURL("image/jpeg", 0.92), "JPEG", 0, margin, pageWidth, Math.min(availableHeight, sliceHeight * scale), undefined, "FAST");
            top += sliceHeight;
        }
        return pdf.output("blob", { filename });
    };
    const downloadPdfPage = async card => {
        if (!window.html2canvas || !window.jspdf?.jsPDF) {
            showError("PDF download tools did not load. Refresh the page and try again.");
            return;
        }
        const downloadPage = window.open("", "_blank");
        if (!downloadPage) {
            showError("Your browser blocked the report download page. Allow pop-ups for this site and try again.");
            return;
        }
        const frame = document.createElement("iframe");
        frame.setAttribute("sandbox", "allow-same-origin");
        frame.setAttribute("aria-hidden", "true");
        frame.style.cssText = "position:fixed;left:-10000px;top:0;width:794px;border:0;pointer-events:none";
        document.body.append(frame);
        const filename = `${safeFileName(card.student.full_name)}.pdf`;
        try {
            downloadPage.document.title = `${card.student.full_name} - Report Card`;
            downloadPage.document.body.textContent = "Preparing the student report PDF…";
            const canvas = await renderReportCanvas(frame, card);
            const blob = pdfFromCanvas(canvas, filename);
            canvas.width = 1;
            canvas.height = 1;
            const url = URL.createObjectURL(blob);
            const doc = downloadPage.document;
            doc.body.replaceChildren();
            doc.body.style.cssText = "margin:0;background:#f3f4f6;font:15px Arial,sans-serif;color:#1f2937";
            const header = doc.createElement("header");
            header.style.cssText = "position:sticky;top:0;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 20px;background:white;border-bottom:1px solid #e5e7eb;z-index:1";
            const title = doc.createElement("strong");
            title.textContent = `${card.student.full_name} · Report Card`;
            const download = doc.createElement("a");
            download.href = url;
            download.download = filename;
            download.textContent = "Download PDF";
            download.style.cssText = "padding:10px 16px;background:#49346b;color:white;text-decoration:none;border-radius:8px;font-weight:bold";
            header.append(title, download);
            const viewer = doc.createElement("iframe");
            viewer.src = url;
            viewer.title = `${card.student.full_name} report PDF`;
            viewer.style.cssText = "display:block;width:100%;height:calc(100vh - 62px);border:0";
            doc.body.append(header, viewer);
            download.click();
        } catch (error) {
            downloadPage.document.body.textContent = error instanceof Error
                ? error.message : "The student report PDF could not be created.";
            showError(error instanceof Error ? error.message : "The student report PDF could not be created.");
        } finally {
            frame.remove();
        }
    };
    const downloadSection = async () => {
        const button = $("download-section");
        if (!state.cards.length) return;
        const cards = [...state.cards]; const context = state.context;
        if (!window.JSZip || !window.html2canvas || !window.jspdf?.jsPDF) {
            showError("PDF download tools did not load. Refresh the page and try again.");
            return;
        }
        button.disabled = true;
        $("page-error").classList.add("hidden");
        const originalLabel = button.innerHTML;
        const frame = document.createElement("iframe");
        frame.setAttribute("sandbox", "allow-same-origin");
        frame.setAttribute("aria-hidden", "true");
        frame.style.cssText = "position:fixed;left:-10000px;top:0;width:794px;border:0;pointer-events:none";
        document.body.append(frame);
        const zip = new window.JSZip();
        const usedNames = Object.create(null);
        try {
            for (let index = 0; index < cards.length; index++) {
                const card = cards[index];
                button.textContent = `Preparing ${index + 1} of ${cards.length}…`;
                const canvas = await renderReportCanvas(frame, card);
                const baseName = safeFileName(card.student.full_name);
                const normalizedName = baseName.toLocaleLowerCase();
                const count = (usedNames[normalizedName] || 0) + 1;
                usedNames[normalizedName] = count;
                const filename = `${baseName}${count > 1 ? ` (${count})` : ""}.pdf`;
                zip.file(filename, pdfFromCanvas(canvas, filename));
                canvas.width = 1;
                canvas.height = 1;
            }
            button.textContent = "Creating ZIP…";
            const blob = await zip.generateAsync({ type: "blob", compression: "DEFLATE" });
            const url = URL.createObjectURL(blob);
            const link = document.createElement("a");
            const className = safeFileName(context.className);
            const sectionName = safeFileName(context.sectionName);
            const assessmentName = safeFileName(context.assessmentName);
            link.href = url;
            link.download = `${className} ${sectionName} ${assessmentName} Report Cards.zip`;
            document.body.append(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        } catch (error) {
            showError(error instanceof Error ? error.message : "The report-card download could not be created.");
        } finally {
            frame.remove();
            button.disabled = false;
            button.innerHTML = originalLabel;
        }
    };
    const renderCards = () => {
        const query = $("student-search").value.trim().toLocaleLowerCase();
        $("report-rows").replaceChildren();
        const visible = state.cards.filter(card =>
            `${card.student.full_name} ${card.student.admission_number}`.toLocaleLowerCase().includes(query)
        );
        visible.forEach(card => {
            const row = document.createElement("tr");
            [card.student.admission_number, card.student.full_name, `${card.subjects.length} approved`].forEach((value, index) => {
                const cell = document.createElement("td");
                cell.className = `px-5 py-4 ${index === 1 ? "font-semibold" : ""}`;
                cell.textContent = value;
                row.append(cell);
            });
            const actionCell = document.createElement("td");
            actionCell.className = "px-5 py-3 text-right";
            const button = document.createElement("button");
            button.type = "button";
            button.className = "rounded-lg bg-bmjs-maroon px-3 py-2 text-xs font-bold text-white hover:bg-bmjs-accent";
            button.textContent = "View report";
            button.addEventListener("click", () => openReport(card));
            actionCell.append(button);
            row.append(actionCell);
            $("report-rows").append(row);
        });
        $("empty-state").classList.toggle("hidden", visible.length > 0);
    };
    const loadCards = async () => {
        invalidateReports();
        const requestId = state.reportRequest;
        const className = selectedClass()?.name || "", sectionName = selectedSection()?.name || "";
        $("reports-panel").classList.add("hidden");
        $("page-error").classList.add("hidden");
        $("download-section").disabled = true;
        state.cards = [];
        const classId = $("class-select").value;
        const sectionId = $("section-select").value;
        const assessment = currentAssessment();
        if (!classId || !sectionId || !assessment) {
            renderReadiness(false, "Select a class, section, and checkpoint or term.");
            return;
        }
        try {
            state.attendance = [];
            state.commentsEnabled = false;
            $("report-template-select").querySelector('option[value="standard"]').disabled = false;
            const [data, attendanceData] = await Promise.all([
                request(`report-cards&section_id=${encodeURIComponent(sectionId)}&assessment_id=${encodeURIComponent(assessment.assessment_id)}`),
                request(`attendance/assessment&academic_year_id=${encodeURIComponent(state.catalog.active_academic_year.id)}&section_id=${encodeURIComponent(sectionId)}&assessment_id=${encodeURIComponent(assessment.assessment_id)}`)
            ]);
            if (requestId !== state.reportRequest) return;
            if (!Array.isArray(attendanceData.attendance)) throw new Error("The attendance API returned invalid data.");
            state.commentsEnabled = data.comments_enabled === true;
            const templateSelect = $("report-template-select");
            templateSelect.querySelector('option[value="standard"]').disabled = state.commentsEnabled;
            if (state.commentsEnabled && templateSelect.value !== "comments") {
                templateSelect.value = "comments";
                await loadTemplate();
                if (requestId !== state.reportRequest) return;
            }
            if (state.templateType !== templateSelect.value) {
                await loadTemplate();
                if (requestId !== state.reportRequest) return;
                if (state.templateType !== templateSelect.value) throw new Error("The selected template could not be loaded. Try again.");
            }
            if (data.finalized !== true || !Array.isArray(data.report_cards)) {
                renderReadiness(false, "Report cards are not available yet.", data.pending_reason === "roster_mismatch"
                    ? data.pending_subject + " is approved but its student list differs. Check the saved roster." : data.pending_subject
                    ? `${data.pending_subject} still needs complete, approved results.` : "There are no complete approved results for this selection.");
                return;
            }
            state.attendance = attendanceData.attendance.map(row => ({
                ...row,
                total_days: row.total_days ?? attendanceData.total_days
            }));
            state.context = { className, sectionName, yearName: state.catalog.active_academic_year.name,
                assessmentName: assessment.name, assessmentType: assessment.type,
                homeroomName: state.homeroomAssignments.find(item => String(item.section_id) === String(sectionId))?.teacher_name || "-",
                attendance: state.attendance, gradingScale: state.catalog.grading_scale,
                template: state.template, templateType: state.templateType, commentsEnabled: state.commentsEnabled };
            state.cards = data.report_cards.map(card => ({ ...card, reportContext: state.context }));
            if (!state.cards.length) {
                renderReadiness(false, "No enrolled students are available in this section.");
                return;
            }
            renderReadiness(true, "Approved · Report cards available",
                `${assessment.name} results are finalized for ${state.cards.length} students.` + (data.withheld_count ? " Incomplete SOR reports withheld: " + data.withheld_count + "." : ""));
            $("reports-title").textContent = `${className} · ${sectionName} · ${assessment.name}`;
            $("reports-meta").textContent = `All ${state.cards[0].subjects.length} offered subjects are approved for ${state.cards.length} students.`;
            $("reports-panel").classList.remove("hidden");
            $("download-section").disabled = false;
            renderCards();
        } catch (error) {
            if (requestId === state.reportRequest) showError(error.message || "Report cards could not be loaded.");
        }
    };
    const populateAssessments = async () => {
        const requestId = ++state.structureRequest;
        invalidateReports(); state.structures = [];
        const classId = $("class-select").value;
        const previous = $("assessment-select").value;
        $("assessment-select").replaceChildren();
        if (!classId) return;
        try {
            const data = await request(`exams&class_id=${encodeURIComponent(classId)}`);
            if (requestId !== state.structureRequest) return;
            const byId = new Map();
            [...(data.assessment_structure || [])].sort((a, b) => Number(b.version_number) - Number(a.version_number)).forEach(item => {
                if (!byId.has(item.stable_key)) byId.set(item.stable_key, {
                    assessment_id: String(item.assessment_id), name: item.name, type: item.type
                });
            });
            state.structures = [...byId.values()];
            state.structures.forEach(item => $("assessment-select").add(new Option(item.name, item.assessment_id)));
            if (state.structures.some(item => item.assessment_id === previous)) $("assessment-select").value = previous;
            await loadCards();
        } catch (error) {
            if (requestId === state.structureRequest) showError(error.message || "Assessment options could not be loaded.");
        }
    };
    const populateSections = () => {
        const previous = $("section-select").value;
        const cls = selectedClass();
        $("section-select").replaceChildren();
        (cls?.sections || []).filter(item => Number(item.is_active)).forEach(item =>
            $("section-select").add(new Option(item.name, String(item.id)))
        );
        if ([...$("section-select").options].some(item => item.value === previous)) $("section-select").value = previous;
        populateAssessments();
    };
    const load = async () => {
        try {
            const [catalog, homeroomData] = await Promise.all([
                request("school/catalog"),
                request("teachers/homeroom")
            ]);
            if (!Array.isArray(catalog.classes) || !Array.isArray(catalog.academic_years)) throw new Error("The school catalog API returned invalid data.");
            state.catalog = catalog;
            state.homeroomAssignments = Array.isArray(homeroomData.homeroom_assignments)
                ? homeroomData.homeroom_assignments : [];
            $("year-badge").textContent = catalog.active_academic_year?.name || "No active academic year";
            catalog.classes.filter(item => Number(item.is_active)).forEach(item =>
                $("class-select").add(new Option(item.name, String(item.id)))
            );
            await loadTemplate();
            populateSections();
        } catch (error) {
            showError(error.message || "Report cards could not be loaded.");
        }
    };
    const loadTemplate = async () => {
        const requestId = ++state.templateRequest;
        const reportId = state.reportRequest;
        const type = $("report-template-select").value;
        try {
            const data = await request(`report-template&template_type=${encodeURIComponent(type)}`);
            if (requestId !== state.templateRequest || reportId !== state.reportRequest) return;
            state.template = data.template;
            state.templateType = type;
            if (state.context) {
                state.context = { ...state.context, template: state.template, templateType: type };
                state.cards = state.cards.map(card => ({ ...card, reportContext: state.context }));
                if (state.previewCard) state.previewCard = { ...state.previewCard, reportContext: state.context };
            }
            if (state.previewCard && $("report-dialog").open) {
                $("report-preview").srcdoc = reportHtml(state.previewCard);
            }
        } catch (error) {
            if (requestId === state.templateRequest && reportId === state.reportRequest) showError(error.message || "The selected report template could not be loaded.");
        }
    };
    $("class-select").addEventListener("change", populateSections);
    $("section-select").addEventListener("change", populateAssessments);
    $("assessment-select").addEventListener("change", loadCards);
    $("report-template-select").addEventListener("change", () => {
        if (state.commentsEnabled && $("report-template-select").value !== "comments") {
            $("report-template-select").value = "comments";
            return;
        }
        loadTemplate();
    });
    $("student-search").addEventListener("input", renderCards);
    $("close-report").addEventListener("click", () => $("report-dialog").close());
    $("print-report").addEventListener("click", () => {
        if (!state.previewCard) {
            showError("Open a student report before downloading it.");
            return;
        }
        downloadPdfPage(state.previewCard);
    });
    $("download-section").addEventListener("click", () => downloadSection());
    $("report-dialog").addEventListener("click", event => { if (event.target === event.currentTarget) event.currentTarget.close(); });
    load();
})();
