(() => {
    const id = name => document.getElementById("accounts-" + name);
    const money = new Intl.NumberFormat("en-PK", { style:"currency", currency:"PKR" });
    const count = new Intl.NumberFormat();
    const amount = minor => money.format(Number(minor)/100);
    fetch("api.php?path=accounts-dashboard", { cache:"no-store" }).then(async response => {
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || "Could not load the Accounts dashboard.");
        return data;
    }).then(data => {
        id("month").textContent = data.month + " · Fees and payroll";
        for (const [key, value] of [
            ["awaiting",count.format(data.admissions.awaiting_issue)],["issued",count.format(data.monthly.issued)],
            ["verified",amount(data.monthly.verified_minor)],["balance",amount(data.monthly.outstanding_minor)],
            ["overdue",count.format(data.monthly.overdue)],["admission-balance",count.format(data.admissions.outstanding)],
            ["payroll",data.payroll ? data.payroll.state[0].toUpperCase() + data.payroll.state.slice(1) : "Awaiting preparation"],
            ["payroll-paid",data.payroll ? `${data.payroll.paid_count} of ${data.payroll.employees}` : "—"]
        ]) id(key).textContent = value;
        for (const job of ["vouchers","payroll"]) {
            id(job+"-mode").textContent = data[job+"_enabled"] ? "Enabled" : "Manual";
            const entry = data.automation.find(row => row.job === job);
            id(job+"-job").textContent = entry ? `${entry.details} Last checked ${entry.checked_at}.` : "The scheduled job has not reported a check yet.";
        }
        id("status").textContent = "";
    }).catch(error => { id("status").textContent = error.message; });
})();
