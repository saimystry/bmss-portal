(() => {
    const byId = key => document.getElementById("voucher-" + key);
    const view = document.body.dataset.accountsView;
    const status = byId("status");
    const money = new Intl.NumberFormat("en-PK", { style: "currency", currency: "PKR" });
    const amount = minor => money.format(Number(minor || 0) / 100);
    const decimal = minor => minor == null ? "" : (Number(minor) / 100).toFixed(2);
    const today = new Intl.DateTimeFormat("sv-SE", { timeZone: "Asia/Karachi", dateStyle: "short" }).format(new Date());
    const charges = { tuition: "Tuition fee", annual: "Annual resource fee", ict: "ICT fee", lms: "LMS charges",
        arrears: "Arrears", adjustment: "Adjustment" };
    const paymentMethods = { one_bill: "1Bill bank statement", bank_receipt: "Bank-stamped receipt", bank_transfer: "Transfer receipt" };
    const node = (tag, text = "", className = "") => {
        const element = document.createElement(tag);
        element.textContent = text;
        element.className = className;
        return element;
    };
    const button = (text, type = "button") => {
        const control = node("button", text, type === "submit" ? "planner-button" : "planner-button planner-button-secondary");
        control.type = type;
        return control;
    };
    const field = (title, type, inputValue = "") => {
        const label = node("label", title);
        const input = node("input");
        input.type = type;
        input.value = inputValue;
        if (type === "number") input.step = ".01";
        label.append(input);
        return { label, input };
    };
    const req = async (path = "", body) => {
        const headers = {};
        if (body !== undefined) {
            const token = await fetch("api.php?path=auth/csrf", { cache: "no-store" });
            headers["X-CSRF-Token"] = (await token.json()).csrf_token;
            headers["Content-Type"] = "application/json";
        }
        const response = await fetch("api.php?path=monthly-vouchers" + path, {
            cache: "no-store", headers, ...(body !== undefined ? { method: "POST", body: JSON.stringify(body) } : {})
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || "The voucher request failed.");
        return data;
    };
    const run = async (control, output, action) => {
        if (control.disabled) return;
        control.disabled = true;
        output.textContent = "Working…";
        try { output.textContent = await action(); }
        catch (error) { output.textContent = error.message; }
        finally { control.disabled = false; }
    };

    if (view === "rates") {
        const rateFields = ["tuition","annual","ict","lms","admission","security"];
        const settings = byId("settings");
        const rate = byId("rate");
        let data;
        const fillRate = () => {
            const classRow = data.classes.find(item => String(item.id) === rate.elements.class_id.value);
            const sectionRow = data.sections.find(item => String(item.id) === rate.elements.section_id.value);
            for (const key of rateFields) {
                const isClassOnly = ["ict", "lms"].includes(key);
                rate.elements[key].disabled = Boolean(sectionRow) && isClassOnly;
                rate.elements[key].value = decimal((!isClassOnly && sectionRow?.[key + "_minor"] != null ? sectionRow : classRow)?.[key + "_minor"]);
            }
        };
        const fillSections = () => {
            const selected = rate.elements.section_id.value;
            const sections = data.sections.filter(item => String(item.class_id) === rate.elements.class_id.value);
            rate.elements.section_id.replaceChildren(new Option("All sections (class default)", ""), ...sections.map(item => new Option(item.name, item.id)));
            rate.elements.section_id.value = sections.some(item => String(item.id) === selected) ? selected : "";
            fillRate();
        };
        const load = async () => {
            data = await req("/setup");
            settings.elements.due_day.value = data.settings.due_day;
            settings.elements.annual_charge_month.value = data.settings.annual_charge_month || "";
            settings.elements.auto_generate.checked = Boolean(Number(data.settings.auto_generate));
            const selected = rate.elements.class_id.value;
            rate.elements.class_id.replaceChildren(new Option("Select class",""), ...data.classes.map(item => new Option(item.name, item.id)));
            rate.elements.class_id.value = selected;
            rate.querySelector("button[type=submit]").disabled = !data.year;
            byId("rate-year").textContent = data.year ? "Academic year " + data.year.name : "No active academic year.";
            fillSections();
            const table = byId("rate-rows");
            table.replaceChildren();
            for (const item of data.classes) {
                const row = table.insertRow();
                row.insertCell().textContent = item.name;
                for (const key of rateFields) {
                    row.insertCell().textContent = item[key + "_minor"] == null ? "—" : amount(item[key + "_minor"]);
                }
            }
            for (const item of data.sections.filter(section => section.tuition_minor != null)) {
                const row = table.insertRow();
                const parent = data.classes.find(entry => String(entry.id) === String(item.class_id));
                row.insertCell().textContent = `${parent?.name || ""} · ${item.name}`;
                for (const key of rateFields) row.insertCell().textContent = item[key + "_minor"] == null ? "Class rate" : amount(item[key + "_minor"]);
            }
        };
        settings.addEventListener("submit", event => {
            event.preventDefault();
            run(settings.querySelector("button"), status, async () => {
                await req("/settings", { due_day: settings.elements.due_day.value,
                    annual_charge_month: settings.elements.annual_charge_month.value, auto_generate: settings.elements.auto_generate.checked });
                return "Monthly schedule saved.";
            });
        });
        rate.elements.class_id.addEventListener("change", fillSections);
        rate.elements.section_id.addEventListener("change", fillRate);
        rate.addEventListener("submit", event => {
            event.preventDefault();
            run(rate.querySelector("button"), status, async () => {
                if (!data?.year) throw new Error("An active academic year is required.");
                await req("/rate", { academic_year_id: data.year.id, ...Object.fromEntries(new FormData(rate)) });
                await load();
                return "Fee rate saved.";
            });
        });
        load().catch(error => { status.textContent = error.message; });
        return;
    }

    let vouchers = [];
    let listSequence = 0;
    let detailSequence = 0;
    const dialog = byId("dialog");
    const detail = byId("detail");
    const message = byId("message");
    const changeDetail = (control, id, action, payload) => {
        run(control, message, async () => {
            await req(`/${id}/${action}`, typeof payload === "function" ? await payload() : payload);
            await Promise.all([loadRegister(), loadDetail(id)]);
            return action === "payment" ? "Payment verified." : "Voucher updated.";
        });
    };
    const renderDetail = ({ voucher, payments }) => {
        byId("title").textContent = voucher.voucher_number;
        byId("subtitle").textContent = `${voucher.student_name} · ${voucher.admission_number} · ${voucher.period.slice(0,7)}`;
        detail.append(node("p", `${voucher.status}${voucher.overdue ? " · Overdue" : ""} · Due ${voucher.due_on} · Total ${amount(voucher.total_minor)} · Balance ${amount(voucher.balance_minor)}`, "office-note"));
        if (Number(voucher.paid_minor) === 0) {
            const edit = node("details", "", "office-block");
            edit.append(node("summary", "Edit charges or bank payment codes"));
            const form = node("form", "", "planner-form");
            const grid = node("div", "", "office-form-grid");
            const controls = {};
            for (const [key, label] of Object.entries(charges)) {
                const item = field(label + " (PKR)", "number", decimal(voucher[key + "_minor"]));
                if (key !== "adjustment") item.input.min = "0";
                if (["ict", "lms", "arrears", "adjustment"].includes(key) && !Number(voucher.charge_permissions[key])) {
                    item.input.readOnly = true;
                    item.label.append(node("span", " · Not enabled for this month", "text-xs text-bmjs-muted"));
                }
                grid.append(item.label);
                controls[key] = item.input;
            }
            for (const [key, label, type, max] of [["due_on","Due date","date",0],["consumer_number","HBL consumer number","text",80],["bill_number","1Bill invoice number","text",100]]) {
                const item = field(label, type, voucher[key] || "");
                if (max) item.input.maxLength = max;
                grid.append(item.label);
                controls[key] = item.input;
            }
            const save = button("Save voucher changes", "submit");
            form.append(grid, save);
            form.addEventListener("submit", event => {
                event.preventDefault();
                changeDetail(save, voucher.id, "adjust", Object.fromEntries(Object.entries(controls).map(([key, input]) => [key, input.value])));
            });
            edit.append(form);
            detail.append(edit);
        }
        if (Number(voucher.balance_minor) > 0) {
            const form = node("form", "", "office-block planner-form");
            const grid = node("div", "", "office-form-grid");
            const date = field("Payment date", "date", today);
            date.input.max = today;
            date.input.required = true;
            const payment = field("Payment amount (PKR)", "number");
            payment.input.min = ".01";
            payment.input.required = true;
            const summary = node("p", "", "office-note");
            const suggest = () => {
                const fineDue = date.input.value > voucher.due_on && !Number(voucher.fine_minor) ? Number(voucher.late_fine_minor) : 0;
                payment.input.value = decimal(Number(voucher.balance_minor) + fineDue);
                summary.textContent = fineDue ? `The ${amount(fineDue)} late fine will be added once when this payment is verified.` : "";
            };
            date.input.addEventListener("change", suggest);
            suggest();
            const reference = field("Receipt, statement or transfer reference", "text");
            reference.input.maxLength = 100;
            reference.input.required = true;
            const methodLabel = node("label", "Verification source");
            const method = node("select");
            for (const [key, label] of Object.entries(paymentMethods)) method.add(new Option(label, key));
            methodLabel.append(method);
            grid.append(date.label, payment.label, methodLabel, reference.label);
            const evidence = window.BmssReceipt.createField();
            const verify = button("Verify payment", "submit");
            form.append(node("h3", "Record bank payment"), grid, evidence.label, summary, verify);
            form.addEventListener("submit", event => {
                event.preventDefault();
                changeDetail(verify, voucher.id, "payment", async () => ({ amount: payment.input.value, paid_on: date.input.value,
                    reference: reference.input.value, method: method.value, evidence:await evidence.encode() }));
            });
            detail.append(form);
        }
        if (payments.length) {
            const ledger = node("ul", "", "space-y-2 text-sm");
            for (const payment of payments) {
                const item = node("li",`${payment.paid_on} · ${amount(payment.amount_minor)} · ${paymentMethods[payment.method]} · ${payment.reference} · ${payment.verified_by}`);
                if (Number(payment.has_evidence)) item.append(window.BmssReceipt.link("monthly-vouchers",voucher.id,payment.id));
                ledger.append(item);
            }
            const section = node("section", "", "office-block");
            section.append(node("h3", "Verified payments"), ledger);
            detail.append(section);
        }
    };
    const loadDetail = async id => {
        const current = ++detailSequence;
        const data = await req("/" + id);
        if (current !== detailSequence || !dialog.open) return;
        detail.replaceChildren();
        renderDetail(data);
    };
    const renderRegister = () => {
        const term = byId("search").value.toLowerCase().trim();
        const filter = byId("filter").value;
        const rows = byId("rows");
        const metrics = byId("metrics");
        rows.replaceChildren();
        metrics.replaceChildren();
        for (const [key, label, count] of [
            ["","Vouchers",vouchers.length],["Paid","Paid",vouchers.filter(row => row.status === "Paid").length],
            ["Partially paid","Partially paid",vouchers.filter(row => row.status === "Partially paid").length],
            ["Overdue","Overdue",vouchers.filter(row => row.overdue).length]
        ]) {
            const tile = button(label);
            tile.className = "";
            tile.append(node("strong", count));
            tile.setAttribute("aria-pressed", String(filter === key));
            tile.addEventListener("click", () => { byId("filter").value = key; renderRegister(); byId("filter").focus(); });
            metrics.append(tile);
        }
        const matches = vouchers.filter(row => (!filter || (filter === "Overdue" ? row.overdue : row.status === filter))
            && [row.student_name,row.admission_number,row.class_name,row.voucher_number].join(" ").toLowerCase().includes(term));
        for (const voucher of matches) {
            const row = rows.insertRow();
            row.insertCell().append(node("strong", voucher.student_name), node("p",
                `${voucher.admission_number} · ${voucher.class_name} · ${voucher.section_name}`, "text-xs text-bmjs-muted"));
            for (const label of [voucher.voucher_number, voucher.due_on, voucher.status + (voucher.overdue ? " · Overdue" : ""),
                amount(voucher.total_minor), amount(voucher.balance_minor)]) row.insertCell().textContent = label;
            const edit = button("Open");
            edit.setAttribute("aria-label", "Open voucher for " + voucher.student_name);
            edit.addEventListener("click", async () => {
                byId("title").textContent = "Monthly voucher";
                byId("subtitle").textContent = "";
                detail.replaceChildren();
                message.textContent = "Loading…";
                dialog.showModal();
                try { await loadDetail(voucher.id); message.textContent = ""; }
                catch (error) { message.textContent = error.message; }
            });
            row.insertCell().append(edit);
        }
        byId("empty").textContent = matches.length ? `${matches.length} of ${vouchers.length} vouchers` : "No vouchers match this month and filter.";
    };
    const loadRegister = async () => {
        if (!byId("month").reportValidity()) return;
        const sequence = ++listSequence;
        const { vouchers: data } = await req("&month=" + encodeURIComponent(byId("month").value));
        if (sequence !== listSequence) return;
        vouchers = data;
        renderRegister();
    };
    const load = () => loadRegister().catch(error => { status.textContent = error.message; });
    dialog.addEventListener("close", () => { detailSequence++; });
    byId("month").addEventListener("change", load);
    byId("filter").addEventListener("change", renderRegister);
    const selectedStatus = new URLSearchParams(window.location.search).get("status");
    if ([...byId("filter").options].some(option => option.value === selectedStatus)) byId("filter").value = selectedStatus;
    byId("search").addEventListener("input", renderRegister);
    byId("export").addEventListener("click", () => run(byId("export"), status, async () => {
        await window.BmssCsv.download('monthly-vouchers', { month: byId("month").value, status: byId("filter").value, q: byId("search").value.trim() });
        return "CSV exported for the selected month and filters.";
    }));
    byId("batch").addEventListener("submit", event => {
        event.preventDefault();
        run(byId("generate"), status, async () => {
            const month = byId("month").value;
            const result = await req("/generate", { month });
            await loadRegister();
            return `${month}: ${result.created} generated · ${result.existing} already exist · ${result.missing_rates} missing class rates · ${result.zero_total} zero total.`;
        });
    });
    load();
})();
