<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Team Lead Review</title>
    <link rel="stylesheet" href="assets/css/app.css?v=3">
    <link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--sidebar-width-expanded:280px;--sidebar-width-collapsed:88px;--sidebar-transition:.4s cubic-bezier(.2,.8,.2,1)}
        body{background:#f6f5fa;overflow-x:hidden;color:#28223a}
        .main-wrapper{margin-left:var(--sidebar-width-expanded);transition:margin-left var(--sidebar-transition);min-height:100vh;display:flex;flex-direction:column}
        body.sidebar-collapsed .main-wrapper{margin-left:var(--sidebar-width-collapsed)}
        @media(max-width:1023px){.main-wrapper,body.sidebar-collapsed .main-wrapper{margin-left:0}}
    </style>
</head>
<body class="antialiased">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-5 backdrop-blur-md lg:px-8">
            <div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Teacher workspace</p><p class="font-semibold">Team Lead Review</p></div>
            <a href="dashboard.php" class="text-sm font-bold text-bmjs-maroon hover:underline">Dashboard</a>
        </header>
        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h1 class="font-heading text-3xl font-bold tracking-tight">Team Lead Review</h1>
                    <p class="mt-1 text-sm text-bmjs-muted">Review submitted results for your assigned class-subjects. Your approval sends them to Admin for final approval.</p>
                </div>
                <span id="team-review-year" class="rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-bmjs-maroon">Loading academic year…</span>
            </section>
            <div id="team-review-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
            <section class="rounded-2xl border border-bmjs-border bg-white shadow-premium">
                <header class="flex flex-col gap-3 border-b border-gray-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div><h2 class="font-heading text-xl font-bold">Submissions awaiting your review</h2><p id="team-review-summary" class="mt-1 text-sm text-bmjs-muted" role="status">Loading submissions…</p></div>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                        <label><span class="sr-only">Search submissions</span><input id="team-review-search" type="search" autocomplete="off" placeholder="Search teacher or assessment" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"></label>
                        <label><span class="sr-only">Filter by class</span><select id="team-review-class" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"><option value="">All classes</option></select></label>
                        <label><span class="sr-only">Filter by subject</span><select id="team-review-subject" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"><option value="">All subjects</option></select></label>
                        <label><span class="sr-only">Filter by due status</span><select id="team-review-due-filter" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"><option value="">All due statuses</option><option value="overdue">Overdue</option><option value="due_today">Due today</option><option value="due_soon">Due within one business day</option><option value="on_time">On time</option></select></label>
                    </div>
                </header>
                <div id="team-review-list" class="grid gap-3 p-5 lg:grid-cols-2"></div>
                <p id="team-review-empty" class="hidden px-5 pb-6 text-center text-sm text-bmjs-muted"></p>
            </section>
        </main>
        <div id="footer-component"></div>
    </div>
    <dialog id="team-review-dialog" aria-labelledby="team-review-dialog-title" class="w-[calc(100%-2rem)] max-w-4xl rounded-2xl p-0 shadow-2xl backdrop:bg-slate-950/50">
        <div class="p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Stage 1 · Team lead</p><h2 id="team-review-dialog-title" class="mt-1 font-heading text-xl font-bold"></h2><p id="team-review-dialog-meta" class="mt-1 text-sm text-bmjs-muted"></p></div>
                <button id="team-review-close" type="button" class="rounded-lg p-2 text-gray-500 hover:bg-gray-100" aria-label="Close review"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
            <div class="mt-4 max-h-[52vh] overflow-auto rounded-xl border border-gray-100">
                <table class="w-full min-w-[680px] text-left text-sm">
                    <thead class="sticky top-0 bg-gray-50 text-xs uppercase tracking-wide text-bmjs-muted"><tr>
                        <th scope="col" class="px-4 py-3">Student</th><th scope="col" class="px-4 py-3 text-center">Attendance</th>
                        <th scope="col" class="px-4 py-3 text-center">Formative</th><th scope="col" class="px-4 py-3 text-center">Summative</th>
                        <th scope="col" class="px-4 py-3 text-center">Grade</th>
                    </tr></thead>
                    <tbody id="team-review-dialog-rows" class="divide-y divide-gray-100"></tbody>
                </table>
            </div>
            <label class="mt-4 block text-xs font-bold uppercase tracking-wide text-bmjs-muted">Review note / return reason
                <textarea id="team-review-note" rows="2" maxlength="1000" placeholder="A reason is required when returning a result." class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text"></textarea>
            </label>
            <p id="team-review-dialog-error" class="mt-3 hidden text-sm text-red-700" role="alert"></p>
            <div class="mt-5 flex flex-wrap justify-end gap-2">
                <button id="team-review-cancel" type="button" class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-bold text-gray-700 hover:bg-gray-50">Close</button>
                <button id="team-review-return" type="button" class="rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-amber-700">Return to teacher</button>
                <button id="team-review-approve" type="button" class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Approve for Admin review</button>
            </div>
        </div>
    </dialog>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . '/components/components-loader.js') ?>"></script>
    <script src="components/team-lead-review.js?v=<?= filemtime(__DIR__ . '/components/team-lead-review.js') ?>"></script>
</body>
</html>
