<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Student Performance</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>:root{--sidebar-width-expanded:280px;--sidebar-width-collapsed:88px;--sidebar-transition:.4s cubic-bezier(.2,.8,.2,1)}body{background:#f6f5fa;color:#28223a}.main-wrapper{margin-left:var(--sidebar-width-expanded);transition:margin-left var(--sidebar-transition);min-height:100vh;display:flex;flex-direction:column}body.sidebar-collapsed .main-wrapper{margin-left:var(--sidebar-width-collapsed)}@media(max-width:767px){.main-wrapper,body.sidebar-collapsed .main-wrapper{margin-left:0}}</style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge"><link rel="stylesheet" href="assets/css/operations.css?v=<?=filemtime(__DIR__ . "/assets/css/operations.css")?>">
</head>
<body class="antialiased" data-portal-role="admin" data-analytics-kind="student">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8">
            <div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Admin workspace</p><p class="font-semibold">Student Performance</p></div>
            <span id="year-badge" class="rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-bmjs-maroon">Academic year</span>
        </header>
        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-6">
                <h1 class="font-heading text-3xl font-bold tracking-tight">Student Performance</h1>
                <p class="mt-1 max-w-3xl text-sm text-bmjs-muted">Review school-wide student outcomes, then narrow the view by academic year, class, section, or student.</p>
            </section>
            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
            <section class="mb-5 rounded-2xl border border-bmjs-border bg-white p-4 shadow-premium sm:p-5">
                <div class="mb-4 flex items-center gap-3">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-bmjs-maroon/5 text-bmjs-maroon"><i class="fa-solid fa-filter" aria-hidden="true"></i></span>
                    <div><h2 class="font-heading font-bold">Filter performance data</h2><p class="text-xs text-bmjs-muted">The initial view combines all available results for the active academic year.</p></div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Academic year<select id="academic-year-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal"></select></label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Class<select id="class-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal"></select></label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Section<select id="section-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal"></select></label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Assessment<select id="assessment-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal"></select></label>
                </div>
                <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center"><div class="w-full"><p class="mb-2 text-xs font-bold text-bmjs-muted">Search students</p><label class="relative w-full"><span class="sr-only">Search students</span><i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-400" aria-hidden="true"></i><input id="student-search" type="search" placeholder="Search name or admission number" class="w-full rounded-xl border border-gray-200 bg-white py-2.5 pl-9 pr-3 text-sm outline-none focus:border-bmjs-maroon"></label></div><button id="clear-person-filter" type="button" class="rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-semibold" style="white-space:nowrap">Clear person filter</button></div>
            </section>
            <div class="ops-actions mb-5"><button id="export-analytics" type="button" class="ops-button">Export analysis to Excel</button><button id="print-analytics" type="button" class="ops-button">Print / Save PDF</button></div>
            <div id="loading-status" class="mb-5 rounded-2xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900" role="status" aria-live="polite">Loading approved performance data...</div>
            <section id="analytics-page" class="hidden">
                <p id="data-note" class="mb-5 rounded-xl border border-gray-200 bg-white p-4 text-xs leading-relaxed text-bmjs-muted"></p>
                <section id="students-panel">
                    <div class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Students in scope</p><p id="student-scope-count" class="mt-2 font-heading text-3xl font-bold">0</p></article>
                        <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Approved numeric results</p><p id="student-result-count" class="mt-2 font-heading text-3xl font-bold">0</p></article>
                        <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Average result</p><p id="student-average" class="mt-2 font-heading text-3xl font-bold">-</p></article>
                        <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Pass rate</p><p id="student-pass-rate" class="mt-2 font-heading text-3xl font-bold">-</p></article>
                    </div>
                    <?php require __DIR__ . "/components/checkpoint-trend.php"; require __DIR__ . "/components/subject-progress.php"; ?>
                    <div class="mb-5 grid grid-cols-1 gap-5 xl:grid-cols-2">
                        <section class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium"><h2 class="font-heading text-lg font-bold">Score distribution</h2><p class="mt-1 text-xs text-bmjs-muted">Approved subject-assessment outcomes grouped by configured grade bands.</p><div id="student-score-distribution" class="mt-5 space-y-4"></div></section>
                        <section class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium"><h2 class="font-heading text-lg font-bold">Average by subject</h2><p class="mt-1 text-xs text-bmjs-muted">Each approved student result contributes equally to its subject average.</p><div id="student-subject-summary" class="mt-5 space-y-4"></div></section>
                    </div>
                    <section class="mb-5 overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                        <div class="flex flex-col gap-3 border-b border-gray-100 bg-gray-50/70 p-4 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="font-heading text-lg font-bold">Student performance</h2><p id="student-table-meta" class="mt-1 text-xs text-bmjs-muted"></p></div><p class="text-xs text-bmjs-muted">Click a name to select that person. Checkpoint change compares their first and latest available checkpoints.</p></div>
                        <div class="overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm"><thead class="bg-white text-xs uppercase tracking-wider text-bmjs-muted"><tr class="border-b border-gray-100"><th class="px-5 py-4">Admission number</th><th class="px-5 py-4">Student</th><th class="px-5 py-4">Class / section</th><th class="px-5 py-4 text-center">Results</th><th class="px-5 py-4 text-center">Average</th><th class="px-5 py-4 text-center">Pass rate</th><th class="px-5 py-4 text-center">Checkpoint change</th></tr></thead><tbody id="student-rows" class="divide-y divide-gray-100"></tbody></table></div>
                        <p id="no-students" class="hidden px-5 py-8 text-center text-sm text-bmjs-muted">No students match this filter.</p>
                    </section>
                    <section id="student-detail" class="hidden mb-5 overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                        <div class="border-b border-gray-100 bg-gray-50/70 p-5"><h2 id="student-detail-title" class="font-heading text-lg font-bold">Student assessment history</h2><p id="student-detail-meta" class="mt-1 text-xs text-bmjs-muted"></p></div>
                        <div class="overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm"><thead class="bg-white text-xs uppercase tracking-wider text-bmjs-muted"><tr class="border-b border-gray-100"><th class="px-5 py-4">Assessment</th><th class="px-5 py-4">Subject</th><th class="px-5 py-4">Teacher</th><th class="px-5 py-4 text-center">Score</th><th class="px-5 py-4 text-center">Percentage</th><th class="px-5 py-4 text-center">Grade</th></tr></thead><tbody id="student-detail-rows" class="divide-y divide-gray-100"></tbody></table></div>
                    </section>
                </section>
            </section>
        </main>
        <div id="footer-component"></div>
    </div>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script src="assets/js/exceljs.min.js"></script>
    <script src="components/academic-result-metrics.js?v=<?= filemtime(__DIR__ . "/components/academic-result-metrics.js") ?>"></script>
    <script src="components/admin-analytics.js?v=<?= filemtime(__DIR__ . "/components/admin-analytics.js") ?>"></script>
</body>
</html>
