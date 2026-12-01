<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Exam Attendance Cases</title>
    <link rel="stylesheet" href="assets/css/app.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --sidebar-width-expanded: 280px; --sidebar-width-collapsed: 88px; --sidebar-transition: 0.4s cubic-bezier(0.2, 0.8, 0.2, 1); }
        body { background-color: #f6f5fa; overflow-x: hidden; color: #28223a; }
        .main-wrapper { margin-left: var(--sidebar-width-expanded); transition: margin-left var(--sidebar-transition); min-height: 100vh; display: flex; flex-direction: column; }
        body.sidebar-collapsed .main-wrapper { margin-left: var(--sidebar-width-collapsed); }
        @media (max-width: 1023px) { .main-wrapper, body.sidebar-collapsed .main-wrapper { margin-left: 0; } }
    </style>
<link rel="stylesheet" href="assets/css/responsive.css?v=1">
<link rel="stylesheet" href="assets/css/admin-workspace.css?v=<?= filemtime(__DIR__ . '/assets/css/admin-workspace.css') ?>">
</head>
<body class="antialiased" data-portal-role="admin">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-[80px] items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8">
            <div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Admin workspace</p><p class="font-semibold">Exam Attendance Cases</p></div>
            <span id="year-badge" class="rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-bmjs-maroon">Academic year</span>
        </header>
        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-6">
                <h1 class="font-heading text-3xl font-bold tracking-tight">Exam Attendance Cases</h1>
                <p class="mt-1 max-w-3xl text-sm text-bmjs-muted">Review students marked Absent, Late, or Excused. Assign component marks or a configured grade within the subject's assessment rules.</p>
            </section>
            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
            <section class="mb-5 grid gap-4 sm:grid-cols-3" aria-label="Attendance case totals">
                <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Total cases</p><p id="case-total" class="mt-2 font-heading text-3xl font-bold">-</p></article>
                <article class="rounded-2xl border border-amber-100 bg-white p-5 shadow-premium"><p class="text-xs font-bold uppercase tracking-wider text-amber-800">Awaiting decision</p><p id="pending-total" class="mt-2 font-heading text-3xl font-bold text-amber-800">-</p></article>
                <article class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-premium"><p class="text-xs font-bold uppercase tracking-wider text-emerald-800">Resolved</p><p id="resolved-total" class="mt-2 font-heading text-3xl font-bold text-emerald-800">-</p></article>
            </section>
            <section class="overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                <div class="flex flex-col gap-3 border-b border-gray-100 bg-gray-50/60 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div><h2 class="font-heading text-xl font-bold">Student exceptions</h2><p class="mt-1 text-sm text-bmjs-muted">Unresolved cases block teacher submission of the result set.</p></div>
                    <label class="text-sm font-semibold">Show
                        <select id="case-filter" class="ml-2 rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm font-medium">
                            <option value="pending">Awaiting decision</option>
                            <option value="all">All cases</option>
                            <option value="resolved">Resolved</option>
                        </select>
                    </label>
                </div>
                <div id="case-filters" class="p-5"></div>
                <div id="case-list" class="divide-y divide-gray-100"></div>
                <div id="case-empty" class="hidden px-5 py-14 text-center text-sm text-bmjs-muted">There are no exam attendance cases for this filter.</div>
            </section>
            <p class="mt-4 text-xs text-bmjs-muted">Admin decisions are validated and stored in the school database.</p>
        </main>
        <div id="footer-component"></div>
    </div>
    <script src="components/admin-workspace.js?v=<?= filemtime(__DIR__ . '/components/admin-workspace.js') ?>"></script>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script src="components/admin-attendance-cases.js?v=<?= filemtime(__DIR__ . '/components/admin-attendance-cases.js') ?>"></script>
</body>
</html>
