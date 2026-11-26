(() => {
    const id = name => document.getElementById("reconcile-" + name);
    const form = id("form");
    const file = id("file");
    const confirm = id("confirm");
    const money = new Intl.NumberFormat("en-PK", { style:"currency", currency:"PKR" });
    let csv = "";
    let lines = [];
    let requestNumber = 0;
    let recording = false;
    const selected = new Set();
    const api = async (action, body) => {
        const token = await fetch("api.php?path=auth/csrf", { cache:"no-store" });
        const response = await fetch("api.php?path=accounts-reconciliation/" + action, { cache:"no-store", method:"POST",
            headers:{ "Content-Type":"application/json","X-CSRF-Token":(await token.json()).csrf_token }, body:JSON.stringify(body) });
        const data = await response.json().catch(() => { throw new Error("The statement request could not be processed."); });
        if (!response.ok) throw new Error(data.error || "The reconciliation request failed.");
        return data;
    };
    const updateSelection = () => {
        const matched = lines.filter(row => row.status === "matched");
        const selectedRows = matched.filter(row => selected.has(row.line));
        const total = selectedRows.reduce((sum,row) => sum + row.amount_minor, 0);
        id("selection").textContent = `${selectedRows.length} selected · ${money.format(total/100)}`;
        id("all").disabled = recording || !matched.length;
        id("all").checked = Boolean(matched.length && matched.length === selectedRows.length);
        id("all").indeterminate = Boolean(selectedRows.length && !id("all").checked);
        confirm.disabled = recording || selectedRows.length === 0;
    };
    const render = () => {
        const rows = id("rows");
        rows.replaceChildren();
        for (const payment of lines.filter(row => !id("exceptions").checked || row.status !== "matched")) {
            const row = rows.insertRow();
            const picker = row.insertCell();
            if (payment.status === "matched") {
                const check = document.createElement("input");
                check.type = "checkbox";
                check.disabled = recording;
                check.checked = selected.has(payment.line);
                check.setAttribute("aria-label", "Verify " + payment.reference);
                check.addEventListener("change", () => {
                    if (check.checked) selected.add(payment.line);
                    else selected.delete(payment.line);
                    updateSelection();
                });
                picker.append(check);
            } else picker.textContent = "—";
            for (const text of [payment.reference || "—", payment.paid_on || "—",
                payment.amount_minor ? money.format(payment.amount_minor/100) : payment.amount || "—",
                [payment.student_name,payment.voucher_number || payment.bill_number].filter(Boolean).join(" · ") || "—",
                payment.message]) row.insertCell().textContent = text;
        }
        if (!rows.rows.length) {
            const cell = rows.insertRow().insertCell();
            cell.colSpan = 6;
            cell.textContent = "No exceptions in this statement.";
        }
        updateSelection();
    };
    const preview = async () => {
        const sequence = ++requestNumber;
        const data = await api("preview", { csv });
        if (sequence !== requestNumber) return;
        lines = data.rows;
        selected.clear();
        const matched = lines.filter(row => row.status === "matched").length;
        id("review").hidden = false;
        id("status").textContent = `${matched} matched · ${lines.length - matched} need review or were already recorded`;
        render();
    };
    form.addEventListener("submit", async event => {
        event.preventDefault();
        if (!file.files.length) return;
        const input = file.files[0];
        if (input.size > 1000000) { id("status").textContent = "The CSV must be 1 MB or smaller."; return; }
        file.disabled = id("preview").disabled = true;
        id("review").hidden = true;
        id("result").textContent = "";
        id("skipped").replaceChildren();
        id("status").textContent = "Matching statement rows…";
        try { csv = await input.text(); await preview(); }
        catch (error) { id("status").textContent = error.message; }
        finally { file.disabled = id("preview").disabled = false; }
    });
    file.addEventListener("change", () => {
        requestNumber++;
        id("review").hidden = true;
        id("status").textContent = "";
    });
    id("all").addEventListener("change", event => {
        selected.clear();
        if (event.target.checked) for (const row of lines) if (row.status === "matched") selected.add(row.line);
        render();
    });
    id("exceptions").addEventListener("change", render);
    confirm.addEventListener("click", async () => {
        if (!selected.size || recording) return;
        // Only previously previewed matches can be submitted for verification.
        const matches = lines.filter(row => selected.has(row.line)).map(({line,type,id:voucher}) => ({line,type,id:voucher}));
        recording = file.disabled = id("preview").disabled = true;
        render();
        id("result").textContent = "Posting verified payments…";
        try {
            const result = await api("confirm", { csv, selected: matches });
            id("result").textContent = `${result.recorded.length} recorded · ${result.skipped.length} skipped.`;
            const list = id("skipped");
            list.replaceChildren();
            for (const row of result.skipped) {
                const item = document.createElement("li");
                item.textContent = `Row ${row.line || "?"}: ${row.message}`;
                list.append(item);
            }
            selected.clear();
            try { await preview(); }
            catch { id("status").textContent = "Payment processing finished. Preview again to refresh the statement."; }
        } catch (error) { id("result").textContent = error.message; }
        finally { recording = file.disabled = id("preview").disabled = false; render(); }
    });
    id("template").addEventListener("click", () => {
        const url = URL.createObjectURL(new Blob(["reference,paid_on,amount,voucher_number,bill_number\r\n"], {type:"text/csv"}));
        const link = document.createElement("a");
        link.href = url;
        link.download = "bmss-1bill-statement-template.csv";
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
})();
