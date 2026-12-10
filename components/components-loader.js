(() => {
    const preferencesKey = "bmss_teacher_portal_preferences_v1";
    const defaultPreferences = { theme: "light", fontSize: "standard", reduceMotion: false };
    const canonicalPage = page => page.replace(/\.html$/i, ".php");
    const configureResponsiveLayout = (sidebar, toggleButton) => {
        const wrapper = document.querySelector('.main-wrapper');
        let header = wrapper?.querySelector(':scope > header');
        if (!header && wrapper && document.body.classList.contains('office-workspace')) {
            header = document.createElement('header');
            header.className = 'office-topbar';
            const name = document.createElement('span');
            name.textContent = 'Benchmark School System · Westridge Campus';
            header.append(name);
            wrapper.prepend(header);
        }
        if (!header || !sidebar || !toggleButton) return;
        const mobile = window.matchMedia('(max-width: 1023px)');
        const menu = document.createElement('button');
        menu.type = 'button';
        menu.className = 'bmjs-mobile-menu';
        menu.setAttribute('aria-label', 'Open navigation');
        menu.setAttribute('aria-controls', sidebar.id);
        menu.innerHTML = '<i class="fa-solid fa-bars" aria-hidden="true"></i>';
        const backdrop = document.createElement('button');
        backdrop.type = 'button';
        backdrop.className = 'bmjs-nav-backdrop';
        backdrop.setAttribute('aria-label', 'Close navigation');
        backdrop.tabIndex = -1;
        header.prepend(menu);
        document.body.append(backdrop);
        const setOpen = (open, restoreFocus = false) => {
            open = mobile.matches && open;
            document.body.classList.toggle('bmjs-nav-open', open);
            menu.setAttribute('aria-expanded', String(open));
            sidebar.inert = mobile.matches && !open;
            sidebar.setAttribute('aria-hidden', String(mobile.matches && !open));
            wrapper.inert = open;
            toggleButton.setAttribute('aria-label', mobile.matches ? 'Close navigation' : 'Toggle Sidebar');
            if (open) toggleButton.focus();
            else if (restoreFocus) menu.focus();
        };
        menu.addEventListener('click', () => setOpen(true));
        backdrop.addEventListener('click', () => setOpen(false, true));
        toggleButton.addEventListener('click', event => {
            if (!mobile.matches) return;
            event.stopImmediatePropagation();
            setOpen(false, true);
        });
        sidebar.querySelectorAll('a').forEach(link => link.addEventListener('click', () => {
            if (mobile.matches) setOpen(false);
        }));
        document.addEventListener('keydown', event => {
            if (!document.body.classList.contains('bmjs-nav-open')) return;
            if (event.key === 'Escape') { event.preventDefault(); setOpen(false, true); }
            if (event.key === 'Tab') {
                const items = [...sidebar.querySelectorAll('a[href], button:not([disabled]), select:not([disabled])')].filter(item => item.getClientRects().length);
                const first = items[0], last = items[items.length - 1];
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        });
        mobile.addEventListener('change', () => setOpen(false));
        setOpen(false);

        const fitTables = () => {
            document.querySelectorAll('main table, dialog table').forEach(table => {
                if (table.parentElement.closest('.bmjs-table-scroll, .overflow-x-auto')) return;
                const region = document.createElement('div');
                region.className = 'bmjs-table-scroll';
                region.tabIndex = 0;
                region.setAttribute('role', 'region');
                region.setAttribute('aria-label', 'Scrollable table');
                table.before(region);
                region.append(table);
            });
        };
        let pending = false;
        const observer = new MutationObserver(() => {
            if (pending) return;
            pending = true;
            requestAnimationFrame(() => { pending = false; fitTables(); });
        });
        observer.observe(document.body, { childList: true, subtree: true });
        fitTables();
    };
    const readPreferences = () => {
        try {
            const saved = JSON.parse(localStorage.getItem(preferencesKey) || "{}");
            return {
                theme: saved.theme === "dark" ? "dark" : "light",
                fontSize: saved.fontSize === "large" ? "large" : "standard",
                reduceMotion: saved.reduceMotion === true
            };
        } catch (error) {
            console.error("Unable to read saved portal preferences.", error);
            return { ...defaultPreferences };
        }
    };
    const applyPreferences = preferences => {
        const normalized = {
            theme: preferences.theme === "dark" ? "dark" : "light",
            fontSize: preferences.fontSize === "large" ? "large" : "standard",
            reduceMotion: preferences.reduceMotion === true
        };
        document.documentElement.dataset.theme = normalized.theme;
        document.documentElement.dataset.fontSize = normalized.fontSize;
        document.documentElement.dataset.reduceMotion = String(normalized.reduceMotion);
        return normalized;
    };
    const preferenceStyles = document.createElement("style");
    preferenceStyles.id = "bmjs-global-preference-styles";
    preferenceStyles.textContent = `
        html[data-theme="dark"] { color-scheme: dark; }
        html[data-theme="dark"] body { background-color: #1b1725 !important; color: #ede9f4 !important; }
        html[data-theme="dark"] .bg-white,
        html[data-theme="dark"] .bg-white\\/95 { background-color: #282138 !important; }
        html[data-theme="dark"] .bg-gray-50,
        html[data-theme="dark"] .bg-gray-50\\/50,
        html[data-theme="dark"] .bg-gray-50\\/60,
        html[data-theme="dark"] .bg-gray-50\\/70,
        html[data-theme="dark"] .bg-gray-100 { background-color: #322944 !important; }
        html[data-theme="dark"] .bg-bmjs-bg,
        html[data-theme="dark"] .bg-bmjs-bg\\/80,
        html[data-theme="dark"] .bg-bmjs-bg\\/90 { background-color: #1b1725 !important; }
        html[data-theme="dark"] .text-bmjs-text,
        html[data-theme="dark"] .text-gray-900,
        html[data-theme="dark"] .text-gray-800,
        html[data-theme="dark"] .text-gray-700 { color: #ede9f4 !important; }
        html[data-theme="dark"] .text-gray-600,
        html[data-theme="dark"] .text-gray-500,
        html[data-theme="dark"] .text-gray-400,
        html[data-theme="dark"] .text-bmjs-muted { color: #cbc3da !important; }
        html[data-theme="dark"] .text-bmjs-maroon,
        html[data-theme="dark"] .text-bmjs-accent { color: #b7bcf3 !important; }
        html[data-theme="dark"] .border-gray-100,
        html[data-theme="dark"] .border-gray-200,
        html[data-theme="dark"] .border-bmjs-border { border-color: #493d5e !important; }
        html[data-theme="dark"] input:not([type="checkbox"]):not([type="radio"]),
        html[data-theme="dark"] select,
        html[data-theme="dark"] textarea { background-color: #241e32 !important; color: #f1eef6 !important; border-color: #5b506d !important; color-scheme: dark; }
        html[data-theme="dark"] input::placeholder,
        html[data-theme="dark"] textarea::placeholder { color: #b7adc9 !important; }
        html[data-theme="dark"] table thead { background-color: #241e32 !important; }
        html[data-theme="dark"] tbody tr:hover { background-color: #352c47 !important; }
        html[data-theme="dark"] dialog { background-color: #282138; color: #ede9f4; }
        html[data-theme="dark"] .shadow-premium { box-shadow: 0 10px 40px -10px rgba(0, 0, 0, .45), 0 4px 12px -4px rgba(0, 0, 0, .25); }
        html[data-font-size="large"] body { font-size: 18px !important; }
        html[data-font-size="large"] :is(.text-xs, .text-sm, .text-base) { font-size: 1.08em !important; }
        html[data-reduce-motion="true"] *,
        html[data-reduce-motion="true"] *::before,
        html[data-reduce-motion="true"] *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; scroll-behavior: auto !important; transition-duration: .01ms !important; }
        @media (prefers-reduced-motion: reduce) {
            html:not([data-reduce-motion="false"]) *,
            html:not([data-reduce-motion="false"]) *::before,
            html:not([data-reduce-motion="false"]) *::after { scroll-behavior: auto; }
        }
    `;
    document.head.append(preferenceStyles);
    window.BmjsPreferences = {
        read: readPreferences,
        apply: applyPreferences,
        save(preferences) {
            const normalized = {
                theme: preferences.theme === "dark" ? "dark" : "light",
                fontSize: preferences.fontSize === "large" ? "large" : "standard",
                reduceMotion: preferences.reduceMotion === true
            };
            localStorage.setItem(preferencesKey, JSON.stringify(normalized));
            return applyPreferences(normalized);
        },
        reset() {
            localStorage.removeItem(preferencesKey);
            return applyPreferences(defaultPreferences);
        }
    };
    applyPreferences(readPreferences());

    const loadComponent = async (name, target) => {
        const response = await fetch(`components/${name}.html?v=bmss-planners`, { cache: "no-cache" });
        if (!response.ok) {
            throw new Error(`Unable to load ${name} component: ${response.status} ${response.statusText}`);
        }

        target.innerHTML = await response.text();
    };

    const configureAdminSidebar = (nav, admin) => {
        if (!admin || !["admin", "super_admin"].includes(admin.role)) {
            throw new Error("The current server account does not have an administrator role.");
        }
        const overviewItems = admin.role === "super_admin"
            ? [{ label: "Super Admin Dashboard", href: "superadmin-dashboard.php", icon: "fa-solid fa-gauge-high" },
                { label: "Daily Backups", href: "superadmin-backups.php", icon: "fa-solid fa-database" }]
            : [{ label: "Admin Dashboard", href: "admin-dashboard.php", icon: "fa-solid fa-border-all" }];
        const groups = [
            {
                label: admin.role === "super_admin" ? "Super Admin" : "Overview",
                items: overviewItems
            },
            {
                label: "School Management",
                items: [
                    { label: "Student Management", href: "admin-students.php", icon: "fa-solid fa-user-graduate" },
                    { label: "Teacher Assignments", href: "admin-teachers.php", icon: "fa-solid fa-chalkboard-user" }
                ]
            },
            {
                label: "Results",
                items: [
                    { label: "Exceptional Cases", href: "admin-exceptional-cases.php", icon: "fa-solid fa-user-gear" },
                    { label: "Planners", href: "planners.php", icon: "fa-solid fa-book" },
                    { label: "Staff Centre", href: "staff-centre.php", icon: "fa-solid fa-bell" },
                    { label: "Teacher Performance", href: "admin-analytics.php", icon: "fa-solid fa-chalkboard-user" },
                    { label: "Student Performance", href: "admin-student-analytics.php", icon: "fa-solid fa-chart-line" },
                    { label: "Results", href: "admin-dashboard.php#dashboard-overview", icon: "fa-solid fa-clipboard-check" },
                    { label: "Exam Attendance Cases", href: "admin-exam-attendance.php", icon: "fa-solid fa-user-clock" },
                    { label: "Finalized Report Cards", href: "admin-report-cards.php", icon: "fa-solid fa-file-lines" }
                ]
            },
            {
                label: "Super Admin",
                roles: ["super_admin"],
                items: [
                    { label: "Users", href: "admin-accounts.php", icon: "fa-solid fa-user-shield", roles: ["super_admin"] },
                    { label: "System & Exam Settings", href: "system-settings.php", icon: "fa-solid fa-gear", roles: ["super_admin"] },
                    { label: "Report Card Template", href: "superadmin-report-template.php", icon: "fa-solid fa-code", roles: ["super_admin"] },
                    { label: "Fee Charge Settings", href: "superadmin-voucher-template.php", icon: "fa-solid fa-file-code", roles: ["super_admin"] },
                    { label: "Historical Results", href: "superadmin-results.php", icon: "fa-solid fa-clock-rotate-left", roles: ["super_admin"] },
                    { label: "Audit Log", href: "superadmin-audit.php", icon: "fa-solid fa-shield-halved", roles: ["super_admin"] }
                ]
            }
        ];

        nav.replaceChildren();
        groups.filter(group => !group.roles || group.roles.includes(admin.role)).forEach(group => {
            const label = document.createElement("div");
            label.className = "nav-label";
            label.textContent = group.label;
            nav.append(label);
            group.items.filter(item => !item.roles || item.roles.includes(admin.role)).forEach(item => {
                const link = document.createElement("a");
                link.href = item.href;
                link.className = "nav-item";
                link.dataset.tooltip = item.label;
                const icon = document.createElement("i");
                icon.className = item.icon;
                icon.setAttribute("aria-hidden", "true");
                const text = document.createElement("span");
                text.className = "nav-text";
                text.textContent = item.label;
                link.append(icon, text);
                if (item.href === "admin-exam-attendance.php") {
                    const count = document.createElement("span");
                    count.className = "ml-auto rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900";
                    count.setAttribute("aria-label", "Pending exam attendance cases");
                    count.hidden = true;
                    link.append(count);
                    const updateCount = async () => {
                        try {
                            const response = await fetch("api.php?path=results/attendance-cases", {
                                credentials: "same-origin",
                                headers: { Accept: "application/json" }
                            });
                            const data = await response.json();
                            if (!response.ok) throw new Error(data.error || "Unable to load pending exam attendance cases.");
                            const pending = (data.cases || []).filter(item => item.status === "pending").length;
                            count.textContent = String(pending);
                            count.hidden = pending === 0;
                        } catch (error) {
                            console.error("Unable to count pending exam attendance cases.", error);
                            count.hidden = true;
                        }
                    };
                    updateCount();
                    window.addEventListener("bmjs:attendance-cases-updated", updateCount);
                }
                nav.append(link);
            });
        });

        const profileName = document.querySelector("#bmjs-sidebar .user-details h4");
        const profileRole = document.querySelector("#bmjs-sidebar .user-details p");
        const avatar = document.querySelector("#bmjs-sidebar .avatar");
        const heading = document.querySelector("#bmjs-sidebar .brand-text span");
        if (profileName) profileName.textContent = admin.name;
        if (profileRole) profileRole.textContent = admin.role === "super_admin" ? "Super Admin" : "Admin";
        if (avatar) avatar.textContent = admin.name.split(/\s+/).map(part => part[0]).join("").slice(0, 2).toUpperCase();
        if (heading) heading.textContent = admin.role === "super_admin" ? "Super Admin Portal" : "Admin Portal";

        const page = canonicalPage(window.location.pathname.split("/").pop() || "admin-dashboard.php");
        const updateActiveLink = () => {
            const links = [...nav.querySelectorAll(".nav-item[href]")];
            const hasSpecificLink = links.some(link => {
                const [targetPage, targetHash = ""] = link.getAttribute("href").split("#");
                return canonicalPage(targetPage) === page && targetHash && window.location.hash === `#${targetHash}`;
            });
            links.forEach(link => {
            const [targetPage, targetHash = ""] = link.getAttribute("href").split("#");
            const isActive = canonicalPage(targetPage) === page &&
                (targetHash ? window.location.hash === `#${targetHash}` : !hasSpecificLink);
            link.classList.toggle("active", isActive);
            if (isActive) link.setAttribute("aria-current", "page");
            else link.removeAttribute("aria-current");
            });
        };
        updateActiveLink();
        window.addEventListener("hashchange", updateActiveLink);
        return admin;
    };

    const configureCampusSidebar = user => {
        const nav = document.querySelector("#bmjs-sidebar .sidebar-nav");
        if (!nav) return;
        const roles = {
            principal: "School Leadership", curriculum_team: "Curriculum Team", accounts: "Accounts", hr: "HR",
            admission_officer: "Admissions"
        };
        const label = roles[user.role];
        nav.replaceChildren();
        const links = user.role === "curriculum_team" ? [
            ["Overview", "campus-workspace.php", "fa-border-all"],
            ["Planner Coverage", "campus-workspace.php?view=coverage", "fa-list-check"],
            ["Recently Shared", "campus-workspace.php?view=recent", "fa-clock"],
            ["Teacher Feedback", "campus-workspace.php?view=feedback", "fa-comments"],
            ["Share a Planner", "planners.php?share=1", "fa-file-arrow-up"],
            ["Planner Library", "planners.php", "fa-book"]
        ] : [[["admission_officer","accounts"].includes(user.role) ? "Dashboard" : "Workspace", "campus-workspace.php", "fa-border-all"]];
        if (user.role === "hr") links.push(["Staff Profiles", "hr-staff.php", "fa-address-card"]);
        if (user.role === "admission_officer") links.push(["Applications", "admission-applications.php", "fa-folder-open"]);
        if (user.role === "admission_officer") links.push(["Student Records", "admin-students.php", "fa-user-graduate"]);
        if (["accounts", "admission_officer"].includes(user.role)) links.push(["Fee Challans", "fee-challans.php", "fa-receipt"]);
        if (user.role === "accounts") links.push(
            ["Fee Structure", "fee-structure.php", "fa-list-check"],
            ["Reconcile Payments", "accounts-reconciliation.php", "fa-building-columns"]
        );
        if (["accounts", "hr", "principal"].includes(user.role)) links.push(["Payroll", "staff-payroll.php", "fa-money-check-dollar"]);
        for (const [text, href, icon] of links) {
            const link = document.createElement("a");
            link.href = href;
            link.className = "nav-item";
            link.dataset.tooltip = text;
            const symbol = document.createElement("i");
            symbol.className = "fa-solid " + icon;
            symbol.setAttribute("aria-hidden", "true");
            const caption = document.createElement("span");
            caption.className = "nav-text";
            caption.textContent = text;
            link.append(symbol, caption);
            nav.append(link);
        }
        if (user.workspace_roles?.length > 1) {
            const wrapper = document.createElement("div");
            wrapper.className = "workspace-switch";
            const heading = document.createElement("div");
            heading.className = "workspace-switch-heading";
            heading.textContent = "Workspaces";
            const status = document.createElement("p");
            status.setAttribute("role", "status");
            wrapper.append(heading);
            const icons = { admission_officer: "fa-user-graduate", accounts: "fa-wallet", hr: "fa-users" };
            for (const role of user.workspace_roles) {
                const button = document.createElement("button");
                button.type = "button";
                button.className = "workspace-option";
                button.title = roles[role] || role;
                const icon = document.createElement("i");
                icon.className = "fa-solid " + (icons[role] || "fa-layer-group");
                icon.setAttribute("aria-hidden", "true");
                const caption = document.createElement("span");
                caption.textContent = roles[role] || role;
                button.append(icon, caption);
                if (role === user.role) {
                    button.classList.add("is-current");
                    button.setAttribute("aria-current", "true");
                    button.setAttribute("aria-label", caption.textContent + ", current workspace");
                } else {
                    button.setAttribute("aria-label", "Switch to " + caption.textContent);
                    button.addEventListener("click", async () => {
                        const buttons = wrapper.querySelectorAll("button");
                        // Prevent double-click race condition
                        if (wrapper.dataset.switching === "true") return;
                        wrapper.dataset.switching = "true";
                        buttons.forEach(item => item.disabled = true);
                        status.textContent = "";
                        try {
                            const token = await fetch("api.php?path=auth/csrf");
                            const result = await fetch("api.php?path=auth/workspace", { method: "POST",
                                headers: { "Content-Type": "application/json", "X-CSRF-Token": (await token.json()).csrf_token },
                                body: JSON.stringify({ role }) });
                            const data = await result.json();
                            if (!result.ok) throw new Error(data.error || "The workspace could not be changed.");
                            window.location.href = data.user.role === "hr" ? "hr-staff.php" : "campus-workspace.php";
                        } catch (error) {
                            status.textContent = error.message;
                        } finally {
                            wrapper.dataset.switching = "false";
                            buttons.forEach(item => item.disabled = false);
                        }
                    });
                }
                wrapper.append(button);
            }
            wrapper.append(status);
            nav.append(wrapper);
        }
        document.querySelector("#bmjs-sidebar .brand-text span").textContent = label;
        document.querySelector("#bmjs-sidebar .user-details p").textContent = label;
    };

    const configureFooter = user => {
        if (!user || user.role === "teacher") return;
        if (document.body.dataset.portalRole === "campus") {
            const targets = { dashboard: ["campus-workspace.php", "Workspace"], marks: ["planners.php", "Planners"] };
            document.querySelectorAll("[data-footer-link]").forEach(link => {
                const target = targets[link.dataset.footerLink];
                if (!target || (link.dataset.footerLink === "marks" && user.role !== "curriculum_team")) {
                    link.closest("li")?.remove();
                } else {
                    link.href = target[0];
                    link.querySelector("span").textContent = target[1];
                }
            });
            return;
        }
        const links = {
            dashboard: [user.role === "super_admin" ? "superadmin-dashboard.php" : "admin-dashboard.php", "Dashboard Overview"],
            marks: ["admin-dashboard.php#result-review", "Review Student Marks"],
            reports: ["admin-report-cards.php", "Finalized Report Cards"]
        };
        document.querySelectorAll('[data-footer-link]').forEach(link => {
            const target = links[link.dataset.footerLink];
            if (!target) return;
            link.href = target[0]; link.querySelector("span").textContent = target[1];
        });
    };
    const loadComponents = async () => {
        const sidebarTarget = document.getElementById("sidebar-component");
        const footerTarget = document.getElementById("footer-component");

        try {
            await Promise.all([
                sidebarTarget ? loadComponent("side_bar", sidebarTarget) : Promise.resolve(),
                footerTarget ? loadComponent("footer", footerTarget) : Promise.resolve()
            ]);

            let user = null;
            if (sidebarTarget) {
                const response = await fetch("api.php?path=auth/me", {
                    credentials: "same-origin",
                    headers: { Accept: "application/json" }
                });
                const data = await response.json();
                if (!response.ok) {
                    if (response.status === 401) {
                        window.location.assign("login_page.php");
                        return;
                    }
                    throw new Error(data.error || "Unable to verify the signed-in account.");
                }
                user = data.user;
            }

            if (document.body.dataset.portalRole === "admin") {
                const nav = document.querySelector("#bmjs-sidebar .sidebar-nav");
                if (!nav) throw new Error("The administrator sidebar navigation could not be initialized.");
                configureAdminSidebar(nav, user);
            } else if (document.body.dataset.portalRole === "campus") {
                configureCampusSidebar(user);
            }

            const profileName = document.querySelector("#bmjs-sidebar .user-details h4");
            const profileRole = document.querySelector("#bmjs-sidebar .user-details p");
            const avatar = document.querySelector("#bmjs-sidebar .avatar");
            if (profileName && user) profileName.textContent = user.name;
            if (profileRole && user && user.role === "teacher") profileRole.textContent = "Teacher";
            if (avatar && user) avatar.textContent = user.name.split(/\s+/).map(part => part[0]).join("").slice(0, 2).toUpperCase();

            const nav = document.querySelector("#bmjs-sidebar .sidebar-nav");
            if (nav && user) {
                const logout = async event => {
                    event.preventDefault();
                    const trigger = event.currentTarget;
                    trigger.setAttribute("aria-disabled", "true");
                    try {
                        await window.BmjsDrafts?.prepareToLeave();
                        const tokenResponse = await fetch("api.php?path=auth/csrf", {
                            credentials: "same-origin",
                            headers: { Accept: "application/json" }
                        });
                        const token = await tokenResponse.json();
                        if (!tokenResponse.ok) throw new Error(token.error || "Unable to start a secure sign-out.");
                        const response = await fetch("api.php?path=auth/logout", {
                            method: "POST",
                            credentials: "same-origin",
                            headers: { Accept: "application/json", "X-CSRF-Token": token.csrf_token }
                        });
                        const result = await response.json();
                        if (!response.ok) throw new Error(result.error || "Sign-out failed.");
                        window.location.assign("login_page.php");
                    } catch (error) {
                        window.BmjsDrafts?.cancelLeaving();
                        trigger.removeAttribute("aria-disabled");
                        console.error("Unable to sign out.", error);
                        window.alert(error instanceof Error ? error.message : "Sign-out failed.");
                    }
                };
                const signOut = document.createElement("a");
                signOut.href = "#sign-out";
                signOut.className = "nav-item";
                signOut.dataset.tooltip = "Sign out";
                const signOutIcon = document.createElement("i");
                signOutIcon.className = "fa-solid fa-arrow-right-from-bracket";
                signOutIcon.setAttribute("aria-hidden", "true");
                const signOutText = document.createElement("span");
                signOutText.className = "nav-text";
                signOutText.textContent = "Sign out";
                signOut.append(signOutIcon, signOutText);
                signOut.addEventListener("click", logout);
                nav.append(signOut);
                document.querySelector("#bmjs-sidebar .logout-btn")?.addEventListener("click", logout);
            }

            const currentPage = window.location.pathname.split("/").pop() || "index.html";
            if (!["admin", "super_admin"].includes(user?.role)) document.querySelectorAll("#bmjs-sidebar .nav-item[href]").forEach(link => {
                const [targetLocation, targetHash = ""] = link.getAttribute("href").split("#");
                const [targetPage, targetSearch = ""] = targetLocation.split("?");
                const normalizedCurrentPage = canonicalPage(currentPage);
                const curriculumView = document.body.dataset.curriculumView;
                const targetParams = new URLSearchParams(targetSearch);
                const targetView = targetParams.get("view") || "overview";
                const campusPlannerLink = document.body.dataset.portalRole === "campus" && targetPage === "planners.php";
                const shareView = new URLSearchParams(window.location.search).get("share") === "1";
                const isCurrentPage = canonicalPage(targetPage) === normalizedCurrentPage &&
                    (!curriculumView || targetPage !== "campus-workspace.php" || curriculumView === targetView) &&
                    (!campusPlannerLink || (targetParams.get("share") === "1") === shareView) &&
                    (targetHash ? window.location.hash === `#${targetHash}` : !window.location.hash);
                link.classList.toggle("active", isCurrentPage);
                if (isCurrentPage) {
                    link.setAttribute("aria-current", "page");
                } else {
                    link.removeAttribute("aria-current");
                }
            });

            document.querySelectorAll("[data-current-year]").forEach(year => {
                year.textContent = new Date().getFullYear();
            });

            const sidebar = document.getElementById("bmjs-sidebar");
            const toggleButton = document.getElementById("sidebar-toggle");
            const tooltip = document.getElementById("bmjs-tooltip");

            if (sidebar && toggleButton) {
                configureResponsiveLayout(sidebar, toggleButton);
                if (localStorage.getItem("bmss_sidebar_collapsed") === "true") {
                    sidebar.classList.add("collapsed");
                    document.body.classList.add("sidebar-collapsed");
                }

                toggleButton.addEventListener("click", () => {
                    sidebar.classList.toggle("collapsed");
                    document.body.classList.toggle("sidebar-collapsed");
                    tooltip?.classList.remove("show");
                    localStorage.setItem("bmss_sidebar_collapsed", sidebar.classList.contains("collapsed"));
                    setTimeout(() => window.dispatchEvent(new Event("resize")), 400);
                });

                let tooltipTimeout;
                document.querySelectorAll("#bmjs-sidebar [data-tooltip]").forEach(item => {
                    item.addEventListener("mouseenter", () => {
                        if (!sidebar.classList.contains("collapsed") || !tooltip) return;

                        const label = item.getAttribute("data-tooltip");
                        if (!label) return;

                        tooltip.textContent = label;
                        const rect = item.getBoundingClientRect();
                        tooltip.style.top = `${rect.top + rect.height / 2 - tooltip.offsetHeight / 2}px`;
                        tooltip.style.left = `${rect.right + 16}px`;
                        clearTimeout(tooltipTimeout);
                        tooltip.classList.add("show");
                    });
                    item.addEventListener("mouseleave", () => {
                        tooltipTimeout = setTimeout(() => tooltip?.classList.remove("show"), 100);
                    });
                    item.addEventListener("click", () => tooltip?.classList.remove("show"));
                });
            }

            configureFooter(user);
            if (user?.role === "super_admin") {
                try {
                    const response = await fetch("api.php?path=operations/notices", { credentials: "same-origin", headers: { Accept: "application/json" } });
                    if (response.ok) {
                        const data = await response.json(); const alerts = (data.notices || []).filter(item => item.type.startsWith("Backup"));
                        if (alerts.length) {
                            const banner = document.createElement("div"); banner.className = "mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"; banner.setAttribute("role", "alert");
                            const text = document.createElement("p"); text.textContent = alerts.map(item => item.title).join(" · ");
                            const link = document.createElement("a"); link.href = "superadmin-backups.php"; link.className = "font-bold underline"; link.textContent = "Review backup status"; banner.append(text, link); document.querySelector("main")?.prepend(banner);
                        }
                    }
                } catch (error) { /* The portal remains available if the status centre cannot be reached. */ }
            }
            document.dispatchEvent(new Event("bmjs:components-loaded"));
            if (user?.role === "teacher") {
                window.BMJS_PERSISTENT_NOTICES = true;
                const notificationsScript = document.createElement("script");
                notificationsScript.src = "components/teacher-notifications.js?v=20261029-persistent-notices";
                notificationsScript.onload = () => window.BmjsTeacherNotifications?.initialize(user.id);
                notificationsScript.onerror = () => {
                    console.error("Unable to load teacher notifications.");
                    window.alert("Teacher notifications could not be loaded. Please refresh the page.");
                };
                document.body.append(notificationsScript);
            }
        } catch (error) {
            console.error(error);
            [sidebarTarget, footerTarget].forEach(target => {
                if (target && !target.children.length) {
                    const message = document.createElement("p");
                    message.className = "component-load-error";
                    message.textContent = "A page component could not be loaded. Please refresh the page.";
                    target.append(message);
                }
            });
        }
    };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", loadComponents, { once: true });
    } else {
        loadComponents();
    }
})();
