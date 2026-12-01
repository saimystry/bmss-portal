<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Marks Entry</title>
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
        .score-input { width: 100%; max-width: 100px; border: 1px solid #e5e7eb; border-radius: 9px; padding: 9px 10px; text-align: center; font-weight: 600; outline: none; }
        .score-input:focus { border-color: #49346b; box-shadow: 0 0 0 3px rgba(73, 52, 107, .1); }
        .score-input:disabled { border-color: transparent; background: transparent; color: #374151; opacity: 1; }
        @media print {
            .bmjs-sidebar, header, .no-print, #footer-component { display: none !important; }
            .main-wrapper { margin: 0 !important; }
            body { background: white; }
            .print-card { border: 0 !important; box-shadow: none !important; }
        }
    </style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/urdu-comments.css">
</head>
<body class="antialiased">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-[80px] items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8 no-print">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Teacher workspace</p>
                <p class="font-semibold text-bmjs-text">Marks Entry</p>
            </div>
            <span id="year-badge" class="rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-bmjs-maroon">Academic year</span>
        </header>

        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h1 class="font-heading text-3xl font-bold tracking-tight text-bmjs-text">Marks Entry</h1>
                    <p class="mt-1 text-sm text-bmjs-muted">Enter, review, and submit marks for your assigned classes only.</p>
                </div>
                <div class="inline-flex max-w-full gap-1 rounded-xl border border-gray-200 bg-white p-1" role="tablist" aria-label="Marks workspace">
                    <button id="entry-tab" type="button" role="tab" aria-controls="entry-view" aria-selected="true" tabindex="0" class="whitespace-nowrap rounded-lg bg-bmjs-maroon px-4 py-2 text-sm font-semibold text-white">Enter marks</button>
                    <button id="previous-tab" type="button" role="tab" aria-controls="previous-view" aria-selected="false" tabindex="-1" class="whitespace-nowrap rounded-lg px-4 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50">Previous entries <span id="previous-count" class="ml-1 rounded-full bg-gray-100 px-1.5 py-0.5 text-xs">0</span></button>
                </div>
            </section>

            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
            <div id="draft-recovery" class="mb-5 hidden rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                <p>Your unsaved changes are still on this page. If another session changed the result, download your edits before reloading and comparing them with the saved marks.</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button id="retry-drafts" type="button" class="rounded-lg border border-amber-300 bg-white px-3 py-2 font-semibold">Retry saving</button>
                    <button id="download-unsaved-drafts" type="button" class="rounded-lg border border-amber-300 bg-white px-3 py-2 font-semibold">Download unsaved changes</button>
                    <button id="reload-saved-marks" type="button" class="rounded-lg border border-amber-300 bg-white px-3 py-2 font-semibold">Reload saved marks</button>
                </div>
            </div>
            <div id="notice" class="mb-5 hidden rounded-xl px-4 py-3 text-sm" role="status" aria-live="polite"></div>

            <section id="entry-view" role="tabpanel" aria-labelledby="entry-tab" tabindex="0">
                <section class="mb-5 rounded-2xl border border-bmjs-border bg-white p-4 shadow-premium sm:p-5">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-bmjs-maroon/5 text-bmjs-maroon"><i class="fa-solid fa-sliders" aria-hidden="true"></i></span>
                        <div>
                            <h2 class="font-heading font-bold">Choose what you teach</h2>
                            <p class="text-xs text-bmjs-muted">Only your assigned class, section, and subject combinations are available.</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Class
                            <select id="class-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select>
                        </label>
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Section
                            <select id="section-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select>
                        </label>
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Subject
                            <select id="subject-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select>
                        </label>
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Assessment
                            <select id="assessment-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select>
                        </label>
                    </div>
                </section>

                <section class="overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium print-card">
                    <div class="flex flex-col gap-4 border-b border-gray-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 id="roster-title" class="font-heading text-xl font-bold">Class roster</h2>
                                <span id="workflow-badge" class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-800">Draft</span>
                            </div>
                            <p id="roster-subtitle" class="mt-1 text-sm text-bmjs-muted">Choose an assignment to load students.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 no-print">
                            <label class="sr-only" for="student-search">Filter students</label>
                            <input id="student-search" type="search" placeholder="Filter by name or ID" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm outline-none focus:border-bmjs-maroon sm:w-52">
                            <label class="sr-only" for="mark-status-filter">Filter by mark status</label>
                            <select id="mark-status-filter" class="rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm outline-none focus:border-bmjs-maroon">
                                <option value="all">All students</option>
                                <option value="complete">Complete</option>
                                <option value="incomplete">Incomplete</option>
                                <option value="low">Below 50%</option>
                            </select>
                        </div>
                    </div>

                    <div id="progress-panel" class="border-b border-gray-100 bg-gray-50/60 px-4 py-3 sm:px-5">
                        <div class="mb-2 flex justify-between text-xs">
                            <span id="progress-label" class="font-semibold text-gray-700">0 of 0 students complete</span>
                            <span id="autosave-label" class="text-gray-500">Changes autosave to the school database</span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-gray-200">
                            <div id="progress-bar" class="h-full rounded-full bg-bmjs-maroon transition-all" style="width:0%"></div>
                        </div>
                    </div>

                    <div id="review-summary" class="hidden grid-cols-2 gap-3 border-b border-gray-100 bg-bmjs-bg/50 p-4 sm:grid-cols-4">
                        <div class="rounded-xl bg-white p-3"><p class="text-xs text-bmjs-muted">Students</p><p id="review-student-count" class="mt-1 font-bold">0</p></div>
                        <div class="rounded-xl bg-white p-3"><p class="text-xs text-bmjs-muted">Completed</p><p id="review-completed-count" class="mt-1 font-bold text-emerald-700">0</p></div>
                        <div class="rounded-xl bg-white p-3"><p class="text-xs text-bmjs-muted">Need attention</p><p id="review-incomplete-count" class="mt-1 font-bold text-amber-700">0</p></div>
                        <div class="rounded-xl bg-white p-3"><p class="text-xs text-bmjs-muted">Class average</p><p id="review-average" class="mt-1 font-bold">-</p></div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[780px] text-left">
                            <thead class="bg-gray-50 text-xs uppercase tracking-wider text-bmjs-muted">
                                <tr>
                                    <th scope="col" class="px-4 py-3 font-bold sm:px-5">#</th>
                                    <th scope="col" class="px-4 py-3 font-bold">Student</th>
                                    <th scope="col" class="px-4 py-3 text-center font-bold">Exam attendance</th>
                                    <th scope="col" id="formative-heading" class="px-4 py-3 text-center font-bold">Formative</th>
                                    <th scope="col" id="summative-heading" class="px-4 py-3 text-center font-bold">Summative</th>
                                    <th scope="col" id="total-heading" class="px-4 py-3 text-center font-bold">Total</th>
                                    <th scope="col" id="computed-grade-heading" class="px-4 py-3 text-center font-bold">Grade</th>
                                    <th scope="col" id="percentage-heading" data-grade-only-column class="px-4 py-3 text-center font-bold">Percentage</th>
                                    <th scope="col" class="px-4 py-3 text-center font-bold">Status</th>
                                    <th scope="col" id="teacher-comment-heading" class="hidden px-4 py-3 text-center font-bold">Teacher comment</th>
                                </tr>
                            </thead>
                            <tbody id="marks-rows" class="divide-y divide-gray-100 text-sm"></tbody>
                        </table>
                    </div>

                    <div id="empty-state" class="hidden px-5 py-12 text-center">
                        <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-gray-400"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i></div>
                        <p id="empty-title" class="font-semibold">No students to show</p>
                        <p id="empty-message" class="mt-1 text-sm text-bmjs-muted">Choose one of your assigned classes and subjects.</p>
                    </div>

                    <div class="flex flex-col gap-3 border-t border-gray-100 bg-gray-50/60 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <p id="table-count" class="text-xs text-bmjs-muted" aria-live="polite"></p>
                        <div class="flex flex-wrap justify-end gap-2 no-print">
                            <p id="pending-exception-note" class="hidden self-center text-right text-xs font-semibold text-amber-800" role="status"></p>
                            <button id="back-to-edit" type="button" class="hidden rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Back to editing</button>
                            <button id="review-button" type="button" class="rounded-xl border border-bmjs-maroon px-4 py-2.5 text-sm font-bold text-bmjs-maroon hover:bg-bmjs-maroon/5">Review marks</button>
                            <button id="submit-button" type="button" class="hidden rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Submit marks</button>
                        </div>
                    </div>
                </section>
                <p class="mt-3 text-xs text-bmjs-muted">Drafts and submissions are saved to the school database and validated by the server.</p>
            </section>

            <section id="previous-view" class="hidden" role="tabpanel" aria-labelledby="previous-tab" tabindex="0">
                <div class="mb-5">
                    <h2 class="font-heading text-2xl font-bold">Previous Entries</h2>
                    <p class="mt-1 text-sm text-bmjs-muted">Submitted and approved marks are available here as read-only records.</p>
                </div>
                <div id="previous-empty" class="hidden rounded-2xl border border-dashed border-gray-300 bg-white px-5 py-14 text-center">
                    <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-gray-400"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></div>
                    <p class="font-semibold">No submitted entries yet</p>
                    <p class="mt-1 text-sm text-bmjs-muted">After you submit a class set, it will appear here as read-only.</p>
                </div>
                <div id="previous-list" class="space-y-3"></div>
            </section>
        </main>
        <div id="footer-component"></div>
    </div>

    <dialog id="submit-dialog" aria-labelledby="final-review-title" class="max-h-[calc(100vh-2rem)] w-[calc(100%-1rem)] max-w-6xl overflow-y-auto rounded-2xl p-0 shadow-2xl backdrop:bg-slate-950/50">
        <div class="space-y-5 p-4 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="final-review-title" class="font-heading text-xl font-bold">Final marks review</h2>
                    <p class="mt-2 text-sm leading-6 text-bmjs-muted">This is a read-only review. Marks cannot be changed in this window.</p>
                </div>
                <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-800">Review only</span>
            </div>
            <div class="rounded-xl bg-gray-50 p-4 text-sm">
                <p id="submit-context" class="font-semibold"></p>
                <p id="submit-count" class="mt-1 text-bmjs-muted"></p>
            </div>
            <div id="final-review-warning" class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-bold text-amber-950" role="alert">
                Recheck marks clearly before submitting.
            </div>
            <div class="max-h-[55vh] overflow-auto rounded-xl border border-gray-200">
                <table class="w-full min-w-[920px] text-left text-sm">
                    <thead class="sticky top-0 bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                        <tr>
                            <th class="px-3 py-3">#</th>
                            <th class="px-3 py-3">Student</th>
                            <th class="px-3 py-3">ID</th>
                            <th class="px-3 py-3 text-center">Attendance</th>
                            <th class="px-3 py-3 text-center">F.A.</th>
                            <th class="px-3 py-3 text-center">S.A.</th>
                            <th class="px-3 py-3 text-center">Total</th>
                            <th class="px-3 py-3 text-center">Percentage</th>
                            <th class="px-3 py-3 text-center">Grade</th>
                            <th class="px-3 py-3 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody id="review-preview-rows" class="divide-y divide-gray-100"></tbody>
                </table>
            </div>
            <div class="flex flex-wrap justify-end gap-2">
                <button id="cancel-submit" type="button" class="rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Back to editing</button>
                <button id="confirm-submit" type="button" class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Submit marks</button>
            </div>
        </div>
    </dialog>

    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    
    <script src="components/urdu-comments.js"></script>
    <script src="components/teacher-marks.js?v=<?= filemtime(__DIR__ . '/components/teacher-marks.js') ?>"></script>
</body>
</html>
