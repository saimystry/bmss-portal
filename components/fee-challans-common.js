(() => {
    const labels = {
        requested: "Awaiting Accounts", revision_requested: "Revision requested", issued: "Issued",
        partially_paid: "Partially paid", paid: "Paid"
    };
    const money = new Intl.NumberFormat("en-PK", { style: "currency", currency: "PKR" });
    const amount = minor => money.format(Number(minor) / 100);
    const status = challan => (labels[challan.payment_status] || challan.payment_status)
        + (challan.overdue ? " · Overdue" : "");
    const request = async (path, body) => {
        const headers = {};
        if (body !== undefined) {
            const response = await fetch("api.php?path=auth/csrf", { cache: "no-store" });
            if (!response.ok) throw new Error("Sign in again to update the challan.");
            headers["X-CSRF-Token"] = (await response.json()).csrf_token;
            headers["Content-Type"] = "application/json";
        }
        const response = await fetch("api.php?path=fee-challans" + path, {
            headers, cache: "no-store", ...(body !== undefined ? { method: "POST", body: JSON.stringify(body) } : {})
        });
        const data = await response.json().catch(() => {
            throw new Error(`The server could not process this challan request (HTTP ${response.status}).`);
        });
        if (!response.ok) throw new Error(data.error || "The challan request failed.");
        return data;
    };
    window.BmssFees = { amount, status, request };
})();
