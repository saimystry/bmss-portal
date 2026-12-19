<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Admin Dashboard</title>
    <link rel="stylesheet" href="assets/css/app.css?v=2">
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
            <div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Admin workspace</p><p class="font-semibold">Admin Dashboard</p></div>
            <span id="year-badge" class="rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-bmjs-maroon">Academic year</span>
        </header>
        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div><h1 class="font-heading text-3xl font-bold tracking-tight">Admin Dashboard</h1><p class="mt-1 text-sm text-bmjs-muted">Monitor student records, teacher assignments, and assessment submissions.</p></div>
                <span class="inline-flex items-center gap-2 self-start rounded-full border border-emerald-100 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-800 sm:self-auto"><i class="fa-solid fa-database" aria-hidden="true"></i> Live overview</span>
            </section>
            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>

<div class="workspace-tabs" role="tablist" aria-label="Admin dashboard sections" data-workspace-tabs>
<button type="button" role="tab" id="tab-dashboard-overview" aria-controls="dashboard-overview" aria-selected="true" tabindex="0">Overview</button>
<button type="button" role="tab" id="tab-result-review" aria-controls="result-review" aria-selected="false" tabindex="-1">Results to review</button>
<button type="button" role="tab" id="tab-hrt-attendance-tracker" aria-controls="hrt-attendance-tracker" aria-selected="false" tabindex="-1">HRT attendance tracker</button>
<button type="button" role="tab" id="tab-submission-tracking" aria-controls="submission-tracking" aria-selected="false" tabindex="-1">Assessment submissions</button>
<button type="button" role="tab" id="tab-result-activity" aria-controls="result-activity" aria-selected="false" tabindex="-1">Admin activity</button>
</div>
<div id="dashboard-overview" role="tabpanel" aria-labelledby="tab-dashboard-overview">
            <section id="overview" class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Overview">
                <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                    <div class="flex items-center justify-between"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Students</p><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-blue-50 text-blue-700"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i></span></div>
                    <p id="student-total" class="mt-3 font-heading text-3xl font-bold">-</p><a href="admin-students.php" class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-bmjs-maroon hover:underline">Manage students <i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i></a>
                </article>
                <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                    <div class="flex items-center justify-between"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Teacher assignments</p><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-violet-50 text-violet-700"><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i></span></div>
                    <p id="assignment-total" class="mt-3 font-heading text-3xl font-bold">-</p><a href="admin-teachers.php" class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-bmjs-maroon hover:underline">Manage assignments <i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i></a>
                </article>
                <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                    <div class="flex items-center justify-between"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Awaiting review</p><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 text-amber-700"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i></span></div>
                    <p id="review-total" class="mt-3 font-heading text-3xl font-bold">-</p><a href="#result-review" class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-bmjs-maroon hover:underline">Review queue <i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i></a>
                </article>
                <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                    <div class="flex items-center justify-between"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Overdue submissions</p><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-red-50 text-red-700"><i class="fa-solid fa-clock" aria-hidden="true"></i></span></div>
                    <p id="overdue-total" class="mt-3 font-heading text-3xl font-bold">-</p><a href="#submission-tracking" class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-bmjs-maroon hover:underline">Submission tracker <i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i></a>
                </article>
            </section>

            <section class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-bmjs-border bg-white p-4 shadow-premium">
                <div><h2 class="font-heading font-bold">Finalized report cards</h2><p class="mt-1 text-sm text-bmjs-muted">View combined checkpoint and term reports after every subject result is approved.</p></div>
                <a href="admin-report-cards.php" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent">Open report cards</a>
            </section>

            <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">
                <section id="students" class="scroll-mt-24 rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium sm:p-6">
                    <div class="flex items-start justify-between gap-3">
                        <div><h2 class="font-heading text-xl font-bold">Student management</h2><p class="mt-1 text-sm text-bmjs-muted">Enrollment snapshot for the school.</p></div>
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-blue-50 text-blue-700"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
                    </div>
                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <div class="rounded-xl bg-gray-50 p-4"><p class="text-xs font-semibold text-bmjs-muted">Total students</p><p id="student-snapshot-total" class="mt-1 font-heading text-2xl font-bold">-</p></div>
                        <div class="rounded-xl bg-gray-50 p-4"><p class="text-xs font-semibold text-bmjs-muted">Currently enrolled</p><p id="student-snapshot-enrolled" class="mt-1 font-heading text-2xl font-bold text-emerald-700">-</p></div>
                    </div>
                    <p class="mt-4 text-xs text-bmjs-muted">Student additions, placement changes, and record editing will be managed in the Student Management page.</p>
                </section>
                <section id="teacher-assignments" class="scroll-mt-24 rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium sm:p-6">
                    <div class="flex items-start justify-between gap-3">
                        <div><h2 class="font-heading text-xl font-bold">Teacher assignment overview</h2><p class="mt-1 text-sm text-bmjs-muted">Teaching assignments summarized by teacher.</p></div>
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-violet-50 text-violet-700"><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i></span>
                    </div>
                    <div id="teacher-assignment-list" class="mt-4 divide-y divide-gray-100"></div>
                    <p class="mt-4 text-xs text-bmjs-muted">Assignment changes will be managed in the Teacher Assignments page.</p>
                </section>
            </div>

</div>
            <section role="tabpanel" aria-labelledby="tab-result-review" hidden id="result-review" class="mb-5 scroll-mt-24 rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium sm:p-6">
                <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div><h2 class="font-heading text-xl font-bold">Results to review</h2><p class="mt-1 text-sm text-bmjs-muted">Submitted results waiting for an administrator cross-check.</p></div>
                    <span id="review-queue-badge" class="rounded-full bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-800">- pending</span>
                </div>
                <div id="review-filters"></div>
                <div id="review-queue" class="grid grid-cols-1 gap-3 lg:grid-cols-2"></div>
                <div id="review-queue-empty" class="hidden rounded-xl border border-dashed border-gray-200 px-4 py-8 text-center text-sm text-bmjs-muted">No submitted results match your filters.</div>
            </section>

            <section role="tabpanel" aria-labelledby="tab-hrt-attendance-tracker" hidden id="hrt-attendance-tracker" class="mb-5 overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                <div class="flex flex-wrap items-center justify-between gap-4 p-5">
                    <div><h2 class="font-heading text-xl font-bold">HRT attendance tracker</h2><p id="hrt-tracker-summary" class="mt-1 text-sm text-bmjs-muted" aria-live="polite">Loading attendance status…</p></div>
                    <a href="admin-teachers.php#hrt-class" class="text-sm font-bold text-bmjs-maroon hover:underline">Manage HRT assignments</a>
                </div>
                <div class="flex flex-wrap gap-3 px-5 pb-4">
                    <label class="text-sm">Assessment <select id="hrt-tracker-assessment" class="rounded-lg border border-gray-200 p-2"><option value="">All assessments</option></select></label>
                    <label class="text-sm">Show <select id="hrt-tracker-filter" class="rounded-lg border border-gray-200 p-2"><option value="all">All sections</option><option value="unassigned">No HRT assigned</option><option value="pending">HRT attendance outstanding</option><option value="saved">Attendance saved</option></select></label>
                    <button id="hrt-tracker-refresh" type="button" class="rounded-lg border border-gray-200 px-3 py-2 text-sm font-bold">Refresh</button>
                </div>
                <div id="hrt-filters" class="px-5"></div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50"><tr><th scope="col" class="px-4 py-3">Class / section</th><th scope="col" class="px-4 py-3">Assigned HRT</th><th scope="col" class="px-4 py-3">Assessment</th><th scope="col" class="px-4 py-3">Attendance</th><th scope="col" class="px-4 py-3">Last saved by</th></tr></thead>
                        <tbody id="hrt-tracker-rows" class="divide-y divide-gray-100"></tbody>
                    </table>
                </div>
                <p id="hrt-tracker-empty" class="px-5 py-4 text-sm text-bmjs-muted" hidden>No sections match these filters.</p>
            </section>
            <section role="tabpanel" aria-labelledby="tab-submission-tracking" hidden id="submission-tracking" class="mb-5 scroll-mt-24 overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                <div class="flex flex-col gap-4 border-b border-gray-100 bg-gray-50/60 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div><h2 class="font-heading text-xl font-bold">Assessment submission tracker</h2><p class="mt-1 text-sm text-bmjs-muted">Check what each teacher has submitted and what is still outstanding.</p></div>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <label><span class="sr-only">Filter submission status</span><select id="status-filter" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm sm:w-auto">
                            <option value="all">All statuses</option><option value="awaiting_team_review">Submitted - Awaiting team lead</option><option value="submitted_for_review">Submitted - Awaiting Admin</option><option value="approved">Approved</option><option value="returned">Returned to teacher</option><option value="draft">Draft</option><option value="not_submitted">Not submitted</option><option value="overdue">Overdue</option>
                        </select></label>
                        <label class="relative"><span class="sr-only">Search tracker</span><i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-400" aria-hidden="true"></i><input id="tracker-search" type="search" placeholder="Search teacher or class" class="w-full rounded-xl border border-gray-200 bg-white py-2.5 pl-9 pr-3 text-sm sm:w-56"></label>
                    </div>
                </div>
                <div id="submission-filters" class="px-5"></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1050px] text-left">
                        <thead class="bg-white text-xs uppercase tracking-wider text-bmjs-muted"><tr class="border-b border-gray-100">
                            <th scope="col" class="px-5 py-4 font-bold">Class / Section</th><th scope="col" class="px-5 py-4 font-bold">Subject</th><th scope="col" class="px-5 py-4 font-bold">Teacher</th><th scope="col" class="px-5 py-4 font-bold">Assessment</th><th scope="col" class="px-5 py-4 font-bold">Due date</th><th scope="col" class="px-5 py-4 font-bold">Status</th><th scope="col" class="px-5 py-4 text-right font-bold">Details</th>
                        </tr></thead>
                        <tbody id="tracker-rows" class="divide-y divide-gray-100 text-sm"></tbody>
                    </table>
                </div>
                <div id="tracker-empty" class="hidden px-5 py-10 text-center text-sm text-bmjs-muted">No result sets match your filters.</div>
                <div class="border-t border-gray-100 bg-gray-50/60 px-5 py-3 text-xs text-bmjs-muted"><span id="tracker-count" aria-live="polite"></span><span class="ml-2">Overdue status is calculated from the assessment deadline.</span></div>
            </section>

<div id="result-activity" role="tabpanel" aria-labelledby="tab-result-activity" hidden>
            <section class="mb-5 rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium sm:p-6">
                <div class="mb-3 flex items-center justify-between"><div><h2 class="font-heading text-xl font-bold">Admin activity history</h2><p class="mt-1 text-sm text-bmjs-muted">Server-recorded review, return, and approval events.</p></div><span id="audit-count" class="rounded-full bg-gray-100 px-3 py-1.5 text-xs font-bold text-gray-700">0 actions</span></div>
                <div id="activity-filters"></div>
                <div id="audit-empty" class="rounded-xl border border-dashed border-gray-200 px-4 py-6 text-center text-sm text-bmjs-muted">No admin result actions have been recorded yet.</div>
                <ol id="audit-rows" class="divide-y divide-gray-100"></ol>
            </section>
</div>


            <p class="mt-5 text-xs text-bmjs-muted">Dashboard totals and review actions are loaded from the shared database and enforced by the server.</p>
        </main>
        <div id="footer-component"></div>
    </div>

    <dialog id="submission-dialog" aria-labelledby="dialog-title" class="w-[calc(100%-2rem)] max-w-3xl rounded-2xl p-0 shadow-2xl backdrop:bg-slate-950/50">
        <div class="p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Submitted result review</p><h2 id="dialog-title" class="mt-1 font-heading text-xl font-bold"></h2><p id="dialog-meta" class="mt-1 text-sm text-bmjs-muted"></p></div>
                <button id="close-submission" type="button" class="rounded-lg p-2 text-gray-500 hover:bg-gray-100" aria-label="Close submission details"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
            <div id="dialog-notice" class="mt-4 rounded-xl border border-gray-100 bg-gray-50 p-4 text-sm text-bmjs-muted"></div>
            <div class="mt-4 max-h-[50vh] overflow-auto rounded-xl border border-gray-100">
                <table class="w-full min-w-[680px] text-left text-sm">
                    <thead class="sticky top-0 bg-gray-50 text-xs uppercase tracking-wide text-bmjs-muted"><tr><th scope="col" class="px-4 py-3">Student</th><th scope="col" class="px-4 py-3 text-center">Exam attendance / review</th><th scope="col" class="px-4 py-3 text-center">Formative</th><th scope="col" class="px-4 py-3 text-center">Summative</th><th scope="col" class="px-4 py-3 text-center">Total</th><th scope="col" class="px-4 py-3 text-center">Grade</th></tr></thead>
                    <tbody id="dialog-rows" class="divide-y divide-gray-100"></tbody>
                </table>
            </div>
            <label id="review-note-label" class="mt-4 block text-xs font-bold uppercase tracking-wide text-bmjs-muted">Admin note / return reason
                <textarea id="review-note" rows="2" placeholder="Add a note when returning results or recording a correction (optional)" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></textarea>
            </label>
            <p id="review-error" class="mt-3 hidden text-sm text-red-700" role="alert"></p>
            <div id="review-actions" class="mt-5 flex flex-wrap justify-end gap-2">
                <button id="dialog-done" type="button" class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-bold text-gray-700 hover:bg-gray-50">Close</button>
                <button id="save-marks" type="button" class="rounded-xl border border-bmjs-maroon px-4 py-2.5 text-sm font-bold text-bmjs-maroon hover:bg-bmjs-maroon/5">Save mark edits</button>
                <button id="return-submission" type="button" class="rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-amber-700">Return to teacher</button>
                <button id="approve-submission" type="button" class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Approve results</button>
            </div>
        </div>
    </dialog>

    <dialog id="deadline-dialog" aria-labelledby="deadline-title" class="w-[calc(100%-2rem)] max-w-md rounded-2xl p-6 shadow-2xl backdrop:bg-slate-950/50">
        <form id="deadline-form">
            <h2 id="deadline-title" class="font-heading text-xl font-bold">Assessment deadline</h2>
            <p id="deadline-context" class="mt-2 text-sm text-bmjs-muted"></p>
            <label for="entry-deadline" class="mt-4 block text-sm font-semibold">Deadline (your local time)</label>
            <input id="entry-deadline" type="datetime-local" class="mt-2 w-full rounded-xl border border-gray-200 px-3 py-2">
            <p class="mt-2 text-xs text-bmjs-muted">Leave empty to remove the deadline. This applies to every subject and section in this class assessment.</p>
            <p id="deadline-error" class="mt-3 hidden text-sm text-red-700" role="alert"></p>
            <div class="mt-5 flex justify-end gap-2">
                <button id="cancel-deadline" type="button" class="rounded-xl border border-gray-200 px-4 py-2">Cancel</button>
                <button id="save-deadline" type="submit" class="rounded-xl bg-bmjs-maroon px-4 py-2 font-semibold text-white">Save deadline</button>
            </div>
        </form>
    </dialog>
    <script src="components/admin-workspace.js?v=<?= filemtime(__DIR__ . '/components/admin-workspace.js') ?>"></script>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script src="components/admin-hrt-attendance.js?v=<?= filemtime(__DIR__ . '/components/admin-hrt-attendance.js') ?>"></script>
    <script src="components/admin-dashboard-live.js?v=<?= filemtime(__DIR__ . '/components/admin-dashboard-live.js') ?>"></script>
</body>
</html>
