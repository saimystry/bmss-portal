<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Teacher Dashboard</title>
    <link rel="stylesheet" href="assets/css/app.css?v=3">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--sidebar-width-expanded:280px;--sidebar-width-collapsed:88px;--sidebar-transition:.4s cubic-bezier(.2,.8,.2,1)}
        body{background:#f6f5fa;overflow-x:hidden}
        .main-wrapper{margin-left:var(--sidebar-width-expanded);transition:margin-left var(--sidebar-transition);min-height:100vh;display:flex;flex-direction:column}
        body.sidebar-collapsed .main-wrapper{margin-left:var(--sidebar-width-collapsed)}
        @media(max-width:1023px){.main-wrapper,body.sidebar-collapsed .main-wrapper{margin-left:0}}
        .dashboard-bar{height:10px;border-radius:9999px;background:#49346b}
    </style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
</head>
<body class="text-bmjs-text antialiased">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-5 backdrop-blur-md lg:px-8">
            <div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Teacher workspace</p><p class="font-semibold">Dashboard Overview</p></div>
            <span id="academic-year" class="rounded-full border border-gray-200 bg-white px-3 py-1.5 text-xs font-bold text-bmjs-maroon">Loading academic year…</span>
        </header>
        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-6">
                <h1 class="font-heading text-3xl font-bold tracking-tight">Dashboard Overview</h1>
                <p id="welcome-message" class="mt-1 text-sm text-bmjs-muted">Loading your teaching data…</p>
            </section>
            <div id="dashboard-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
            <div id="dashboard-content" class="hidden">
                <section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                        <p class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Active students</p>
                        <p id="student-count" class="mt-2 font-heading text-3xl font-bold">—</p>
                        <p class="mt-1 text-xs text-bmjs-muted">Across your assigned sections</p>
                    </article>
                    <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                        <p class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Teaching assignments</p>
                        <p id="assignment-count" class="mt-2 font-heading text-3xl font-bold">—</p>
                        <p class="mt-1 text-xs text-bmjs-muted">Active class, section, and subject combinations</p>
                    </article>
                    <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                        <p class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Approved class average</p>
                        <p id="class-average" class="mt-2 font-heading text-3xl font-bold">—</p>
                        <p class="mt-1 text-xs text-bmjs-muted">From approved numeric marks</p>
                    </article>
                    <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                        <p class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Results needing attention</p>
                        <p id="pending-count" class="mt-2 font-heading text-3xl font-bold">—</p>
                        <p class="mt-1 text-xs text-bmjs-muted">Draft, returned, or not yet entered</p>
                    </article>
                </section>

                <section class="grid gap-6 xl:grid-cols-3">
                    <div class="space-y-6 xl:col-span-2">
                        <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium sm:p-6">
                            <div class="mb-5">
                                <h2 class="font-heading text-lg font-bold">Class performance</h2>
                                <p class="mt-1 text-xs text-bmjs-muted">Average percentage from approved results, grouped by subject</p>
                            </div>
                            <div id="performance-chart" class="space-y-4" aria-live="polite"></div>
                        </article>
                        <article class="overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                            <div class="flex items-center justify-between gap-3 border-b border-gray-100 p-5">
                                <div><h2 class="font-heading text-lg font-bold">Recent marks activity</h2><p class="mt-1 text-xs text-bmjs-muted">Your latest saved result sets</p></div>
                                <a href="mark_entry.php" class="text-sm font-bold text-bmjs-maroon hover:underline">Open marks entry</a>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[650px] text-left text-sm">
                                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-bmjs-muted"><tr><th class="px-5 py-3">Subject / Class</th><th class="px-5 py-3">Assessment</th><th class="px-5 py-3">Last activity</th><th class="px-5 py-3">Status</th></tr></thead>
                                    <tbody id="recent-results" class="divide-y divide-gray-100"></tbody>
                                </table>
                            </div>
                            <p id="recent-empty" class="hidden p-6 text-center text-sm text-bmjs-muted">No marks activity is recorded for your current assignments yet.</p>
                        </article>
                    </div>
                    <div class="space-y-6">
                        <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                            <h2 class="font-heading text-lg font-bold"><i class="fa-regular fa-calendar-xmark mr-2 text-bmjs-accent" aria-hidden="true"></i>Upcoming deadlines</h2>
                            <div id="upcoming-deadlines" class="mt-4 space-y-3"></div>
                            <p id="deadlines-empty" class="hidden mt-4 text-sm text-bmjs-muted">No upcoming assessment deadlines are configured.</p>
                        </article>
                        <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                            <h2 class="font-heading text-lg font-bold">Teaching assignments</h2>
                            <div id="teaching-assignments" class="mt-4 space-y-3"></div>
                            <p id="assignments-empty" class="hidden mt-4 text-sm text-bmjs-muted">No active subject assignments are configured.</p>
                        </article>
                    </div>
                </section>
            </div>
        </main>
        <div id="footer-component"></div>
    </div>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script src="components/teacher-dashboard.js?v=4"></script>
</body>
</html>
