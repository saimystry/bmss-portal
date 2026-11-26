(() => {
    const form = document.getElementById("charge-period-form");
    const status = document.getElementById("charge-period-status");
    const keys = ["ict", "lms", "arrears", "adjustment", "fine"];
    const current = new Intl.DateTimeFormat("sv-SE", { timeZone: "Asia/Karachi", year: "numeric", month: "2-digit" }).format(new Date());
    form.elements.from.value = form.elements.to.value = current;
    const load = async () => {
        const response = await fetch("api.php?path=monthly-vouchers/charge-periods&month=" + encodeURIComponent(form.elements.from.value), { cache: "no-store" });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || "Charge settings could not be loaded.");
        for (const key of keys) form.elements[key].checked = Boolean(Number(data.charges[key]));
        status.textContent = "Showing settings for the starting month.";
    };
    form.elements.from.addEventListener("change", () => load().catch(error => { status.textContent = error.message; }));
    form.addEventListener("submit", async event => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        try {
            const csrf = await fetch("api.php?path=auth/csrf", { cache: "no-store" });
            const body = { from: form.elements.from.value, to: form.elements.to.value };
            for (const key of keys) body[key] = form.elements[key].checked;
            const response = await fetch("api.php?path=monthly-vouchers/charge-periods", { method: "POST", headers: {
                "Content-Type": "application/json", "X-CSRF-Token": (await csrf.json()).csrf_token
            }, body: JSON.stringify(body) });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || "Charge settings could not be saved.");
            status.textContent = "Charge settings saved.";
        } catch (error) { status.textContent = error.message; }
        finally { button.disabled = false; }
    });
    load().catch(error => { status.textContent = error.message; });
})();
