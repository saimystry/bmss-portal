(() => {
    const form = document.getElementById("password-form");
    const errorBox = document.getElementById("page-error");
    form.addEventListener("submit", async event => {
        event.preventDefault();
        errorBox.classList.add("hidden");
        const newPassword = document.getElementById("new-password").value;
        if (newPassword !== document.getElementById("confirm-password").value) {
            errorBox.textContent = "The new password and confirmation do not match.";
            errorBox.classList.remove("hidden");
            return;
        }
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        try {
            const tokenResponse = await fetch("api.php?path=auth/csrf", {
                credentials: "same-origin",
                headers: { Accept: "application/json" }
            });
            const token = await tokenResponse.json();
            if (!tokenResponse.ok) throw new Error(token.error || "Unable to start a secure request.");
            const response = await fetch("api.php?path=auth/password-change", {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-CSRF-Token": token.csrf_token
                },
                body: JSON.stringify({
                    current_password: document.getElementById("current-password").value,
                    new_password: newPassword
                })
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || `Password could not be changed (${response.status}).`);
            const destination = {
                teacher: "dashboard.php",
                admin: "admin-dashboard.php",
                super_admin: "superadmin-dashboard.php",
                principal: "campus-workspace.php",
                curriculum_team: "campus-workspace.php",
                accounts: "campus-workspace.php",
                hr: "hr-staff.php",
                admission_officer: "campus-workspace.php"
            }[data.user?.role];
            if (!destination) throw new Error("Password changed, but the account role is invalid. Contact the system administrator.");
            window.location.assign(destination);
        } catch (error) {
            errorBox.textContent = error.message || "Password could not be changed.";
            errorBox.classList.remove("hidden");
        } finally {
            button.disabled = false;
        }
    });
})();
