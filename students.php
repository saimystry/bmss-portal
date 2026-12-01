<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Student Records</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-width-expanded: 280px;
            --sidebar-width-collapsed: 88px;
            --sidebar-transition: 0.4s cubic-bezier(0.2, 0.8, 0.2, 1);
        }
        body { background-color: #f6f5fa; overflow-x: hidden; }
        .main-wrapper {
            margin-left: var(--sidebar-width-expanded);
            transition: margin-left var(--sidebar-transition);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        body.sidebar-collapsed .main-wrapper { margin-left: var(--sidebar-width-collapsed); }
        @media (max-width: 1023px) {
            .main-wrapper { margin-left: 0; }
            body.sidebar-collapsed .main-wrapper { margin-left: 0; }
        }
    </style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
</head>
<body class="text-bmjs-text antialiased">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="h-[88px] px-6 lg:px-8 flex items-center justify-between bg-bmjs-bg/80 backdrop-blur-md sticky top-0 z-40 border-b border-gray-200/60">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Teacher workspace</p>
                <p class="font-semibold text-bmjs-text">Student Records</p>
            </div>
            <span class="inline-flex items-center gap-2 rounded-full border border-blue-100 bg-blue-50 px-3 py-1.5 text-xs font-bold text-blue-700">
                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                Read only
            </span>
        </header>

        <main class="flex-1 p-5 lg:p-8">
            <section class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h1 class="font-heading text-3xl font-bold tracking-tight text-bmjs-text">Student Records</h1>
                    <p class="mt-1 text-sm text-bmjs-muted">View admission numbers, class placement, and enrollment status.</p>
                </div>
                <div class="inline-flex max-w-xl items-start gap-3 rounded-xl border border-blue-100 bg-blue-50 px-4 py-3 text-sm text-blue-900">
                    <i class="fa-solid fa-lock mt-0.5 text-blue-700" aria-hidden="true"></i>
                    <p>Student records are read-only for teachers. Changes are managed by an administrator.</p>
                </div>
            </section>

            <section class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                    <p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Students in this list</p>
                    <p id="student-count" class="mt-2 font-heading text-3xl font-bold text-bmjs-text" aria-live="polite">-</p>
                </div>
                <div class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                    <p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Currently enrolled</p>
                    <p id="enrolled-count" class="mt-2 font-heading text-3xl font-bold text-emerald-700" aria-live="polite">-</p>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                <div class="flex flex-col gap-3 border-b border-gray-100 bg-gray-50/70 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="relative w-full sm:max-w-sm">
                        <label for="student-search" class="sr-only">Search students</label>
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-400" aria-hidden="true"></i>
                        <input id="student-search" type="search" autocomplete="off" placeholder="Search name or admission number"
                            class="w-full rounded-xl border border-gray-200 bg-white py-2.5 pl-9 pr-3 text-sm outline-none transition focus:border-bmjs-maroon focus:ring-2 focus:ring-bmjs-maroon/10">
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <label class="sr-only" for="class-filter">Filter by class</label>
                        <select id="class-filter" class="rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-bmjs-maroon">
                            <option value="">All classes</option>
                        </select>
                        <label class="sr-only" for="section-filter">Filter by section</label>
                        <select id="section-filter" class="rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-bmjs-maroon">
                            <option value="">All sections</option>
                        </select>
                        <label class="sr-only" for="subject-filter">Filter by subject</label>
                        <select id="subject-filter" class="rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-bmjs-maroon">
                            <option value="">All subjects</option>
                        </select>
                        <label class="sr-only" for="status-filter">Filter by enrollment status</label>
                        <select id="status-filter" class="rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-bmjs-maroon">
                            <option value="">All statuses</option>
                        </select>
                    </div>
                </div>

                <div id="load-error" class="hidden m-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[720px] text-left">
                        <thead>
                            <tr class="border-b border-gray-100 bg-white text-xs uppercase tracking-wider text-bmjs-muted">
                                <th scope="col" class="px-5 py-4 font-bold">Admission number</th>
                                <th scope="col" class="px-5 py-4 font-bold">Student name</th>
                                <th scope="col" class="px-5 py-4 font-bold">Class</th>
                                <th scope="col" class="px-5 py-4 font-bold">Section</th>
                                <th scope="col" class="px-5 py-4 font-bold">Enrollment status</th>
                            </tr>
                        </thead>
                        <tbody id="student-rows" class="divide-y divide-gray-100 text-sm"></tbody>
                    </table>
                </div>
                <div id="empty-state" class="hidden px-5 py-12 text-center">
                    <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-gray-400">
                        <i class="fa-solid fa-user-slash" aria-hidden="true"></i>
                    </div>
                    <p class="font-semibold text-bmjs-text">No students found</p>
                    <p class="mt-1 text-sm text-bmjs-muted">Try a different name, admission number, or status.</p>
                </div>
                <div class="flex flex-col gap-1 border-t border-gray-100 bg-gray-50/70 px-5 py-3 text-xs text-bmjs-muted sm:flex-row sm:items-center sm:justify-between">
                    <span id="result-count" aria-live="polite">Loading records...</span>
                    <span>School database records</span>
                </div>
            </section>
        </main>
        <div id="footer-component"></div>
    </div>

    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script src="components/student-records.js?v=2"></script>
</body>
</html>
