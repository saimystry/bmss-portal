(() => {
    const id = name => document.getElementById("accounts-" + name);
    const count = new Intl.NumberFormat();
    fetch("api.php?path=accounts-dashboard", { cache:"no-store" }).then(async response => {
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || "Could not load the Accounts dashboard.");
        return data;
    }).then(data => {
        id("month").textContent = data.month + " · Fees and payroll";
        for (const [key, value] of [
            ["awaiting",count.format(data.admissions.awaiting_issue)],
            ["admission-outstanding",count.format(data.admissions.outstanding)],
            ["admission-balance",count.format(data.admissions.outstanding)],
            ["admission-paid",count.format(data.admissions.paid)],
            ["payroll",data.payroll ? data.payroll.state[0].toUpperCase() + data.payroll.state.slice(1) : "Awaiting preparation"],
            ["payroll-paid",data.payroll ? `${data.payroll.paid_count} of ${data.payroll.employees}` : "—"]
        ]) id(key).textContent = value;
        for (const job of ["payroll"]) {
            id(job+"-mode").textContent = data[job+"_enabled"] ? "Enabled" : "Manual";
            const entry = data.automation.find(row => row.job === job);
            id(job+"-job").textContent = entry ? `${entry.details} Last checked ${entry.checked_at}.` : "The scheduled job has not reported a check yet.";
        }
        id("status").textContent = "";
    }).catch(error => { id("status").textContent = error.message; });
})();
