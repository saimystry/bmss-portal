<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Report Cards</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-width-expanded: 280px;
            --sidebar-width-collapsed: 88px;
            --sidebar-transition: 0.4s cubic-bezier(0.2, 0.8, 0.2, 1);
        }
        body { background-color: #f6f5fa; overflow-x: hidden; color: #28223a; }
        .main-wrapper {
            margin-left: var(--sidebar-width-expanded);
            transition: margin-left var(--sidebar-transition);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        body.sidebar-collapsed .main-wrapper { margin-left: var(--sidebar-width-collapsed); }
        @media (max-width: 1023px) {
            .main-wrapper, body.sidebar-collapsed .main-wrapper { margin-left: 0; }
        }
    </style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/urdu-comments.css">
</head>
<body class="antialiased">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-[80px] items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Teacher workspace</p>
                <p class="font-semibold text-bmjs-text">Report Cards</p>
            </div>
            <span id="year-badge" class="rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-bmjs-maroon">Academic year</span>
        </header>

        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-6">
                <h1 class="font-heading text-3xl font-bold tracking-tight text-bmjs-text">Report Cards</h1>
                <p class="mt-1 text-sm text-bmjs-muted">View approved current or historical results from academic years in which you were assigned.</p>
            </section>

            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>

            <section class="mb-5 rounded-2xl border border-bmjs-border bg-white p-4 shadow-premium sm:p-5">
                <div class="mb-4 flex items-center gap-3">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-bmjs-maroon/5 text-bmjs-maroon"><i class="fa-solid fa-filter" aria-hidden="true"></i></span>
                    <div>
                        <h2 class="font-heading font-bold">Choose a class report</h2>
                        <p class="text-xs text-bmjs-muted">View the complete report for one assessment across every subject in your assigned class and section.</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Academic year
                        <select id="academic-year-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select>
                    </label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Class
                        <select id="class-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select>
                    </label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Section
                        <select id="section-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select>
                    </label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Assessment
                        <select id="assessment-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select>
                    </label>
                </div>
            </section>

            <div id="approval-status" class="mb-5 rounded-2xl border p-5" role="status" aria-live="polite"></div>

            <section id="approved-results" class="hidden">
                <div class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                        <p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Students with results</p>
                        <p id="student-count" class="mt-2 font-heading text-3xl font-bold">-</p>
                    </div>
                    <div class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                        <p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Class average</p>
                        <p id="class-average" class="mt-2 font-heading text-3xl font-bold">-</p>
                    </div>
                    <div class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                        <p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Highest score</p>
                        <p id="highest-score" class="mt-2 font-heading text-3xl font-bold">-</p>
                    </div>
                </div>

                <section class="overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                    <div class="flex flex-col gap-3 border-b border-gray-100 bg-gray-50/70 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 id="results-title" class="font-heading text-lg font-bold">Complete assessment report</h2>
                            <p id="approval-meta" class="mt-1 text-xs text-bmjs-muted"></p>
                        </div>
                    </div>
                    <div id="student-rows" class="grid gap-4 p-4"></div>
                    <div id="no-students" class="hidden px-5 py-10 text-center text-sm text-bmjs-muted">No student report rows are available.</div>
                    <div class="border-t border-gray-100 bg-gray-50/70 px-5 py-3 text-xs text-bmjs-muted">
                        <span id="result-count" aria-live="polite"></span>
                    </div>
                </section>
            </section>

            <p class="mt-5 text-xs text-bmjs-muted">Attendance totals are entered by the assigned HRT and shown alongside approved results from the school database.</p>
        </main>
        <div id="footer-component"></div>
    </div>

    <dialog id="report-dialog" aria-labelledby="dialog-student-name" class="w-[calc(100%-2rem)] max-w-4xl rounded-2xl p-0 shadow-2xl backdrop:bg-slate-950/50">
        <article class="p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Complete assessment report</p>
                    <h2 id="dialog-student-name" class="mt-1 font-heading text-2xl font-bold"></h2>
                    <p id="dialog-student-admission" class="mt-1 text-sm text-bmjs-muted"></p>
                </div>
                <button id="close-report" type="button" class="rounded-lg p-2 text-gray-500 hover:bg-gray-100" aria-label="Close report"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
            <div class="mt-5 rounded-xl border border-gray-100 bg-gray-50 p-4">
                <p id="dialog-class-subject" class="font-semibold"></p>
                <p id="dialog-assessment" class="mt-1 text-sm text-bmjs-muted"></p>
            </div>
            <section class="mt-4 rounded-xl border border-bmjs-border bg-white p-4">
                <h3 class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Attendance</h3>
                <dl class="mt-3 grid grid-cols-3 gap-3 text-sm">
                    <div><dt class="text-xs text-bmjs-muted">Total days</dt><dd id="dialog-total-days" class="mt-1 font-bold">-</dd></div>
                    <div><dt class="text-xs text-bmjs-muted">Days attended</dt><dd id="dialog-days-attended" class="mt-1 font-bold">-</dd></div>
                    <div><dt class="text-xs text-bmjs-muted">Absent days</dt><dd id="dialog-days-absent" class="mt-1 font-bold">-</dd></div>
                </dl>
                <p id="dialog-attendance-status" class="mt-3 text-xs text-bmjs-muted"></p>
            </section>
            <section class="mt-5 overflow-x-auto rounded-xl border border-gray-100">
                <table class="w-full min-w-[700px] text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-bmjs-muted"><tr><th class="px-4 py-3">Subject</th><th class="px-4 py-3 text-center">Formative</th><th class="px-4 py-3 text-center">Summative</th><th class="px-4 py-3 text-center">Total / %</th><th class="px-4 py-3 text-center">Grade</th></tr></thead>
                    <tbody id="dialog-subject-rows" class="divide-y divide-gray-100"></tbody>
                </table>
            </section>
            <p id="dialog-approval" class="mt-5 text-xs text-bmjs-muted"></p>
        </article>
    </dialog>

    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script src="components/urdu-comments.js"></script>
    <script src="components/teacher-report-cards.js?v=<?= filemtime(__DIR__ . "/components/teacher-report-cards.js") ?>"></script>
</body>
</html>
