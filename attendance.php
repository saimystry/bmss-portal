<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Assessment Attendance</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--sidebar-width-expanded:280px;--sidebar-width-collapsed:88px;--sidebar-transition:.4s cubic-bezier(.2,.8,.2,1)}
        body{background:#f6f5fa;color:#28223a;overflow-x:hidden}
        .main-wrapper{margin-left:var(--sidebar-width-expanded);transition:margin-left var(--sidebar-transition);min-height:100vh;display:flex;flex-direction:column}
        body.sidebar-collapsed .main-wrapper{margin-left:var(--sidebar-width-collapsed)}
        @media(max-width:1023px){.main-wrapper,body.sidebar-collapsed .main-wrapper{margin-left:0}}
    </style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
</head>
<body class="antialiased">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8">
            <div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Teacher workspace</p><p class="font-semibold">Assessment Attendance</p></div>
            <span class="rounded-full border border-blue-100 bg-blue-50 px-3 py-1.5 text-xs font-bold text-blue-800"><i class="fa-solid fa-user-shield mr-1" aria-hidden="true"></i>HRT only</span>
        </header>
        <main class="mx-auto w-full max-w-6xl flex-1 p-5 lg:p-8">
            <section class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div><h1 class="font-heading text-3xl font-bold tracking-tight">Assessment Attendance</h1><p class="mt-1 text-sm text-bmjs-muted">Enter each student's attendance for a checkpoint or term assessment.</p></div>
                <a href="dashboard.php" class="text-sm font-bold text-bmjs-maroon hover:underline"><i class="fa-solid fa-arrow-left mr-1" aria-hidden="true"></i>Teacher dashboard</a>
            </section>
            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
            <section id="no-hrt" class="hidden rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950">
                <h2 class="font-heading text-lg font-bold"><i class="fa-solid fa-circle-info mr-2" aria-hidden="true"></i>No HRT class assigned</h2>
                <p class="mt-1">Only the HRT assigned to a class-section can enter that class's report-card attendance. Ask an administrator to assign your HRT class.</p>
            </section>
            <div id="attendance-workspace" class="hidden">
                <section class="mb-5 grid gap-4 rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium md:grid-cols-2">
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Your HRT class
                        <select id="class-section" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-semibold normal-case tracking-normal text-bmjs-text"></select>
                    </label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Checkpoint / Term
                        <select id="assessment-select" required class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-semibold normal-case tracking-normal text-bmjs-text"></select>
                        <span id="assessment-note" class="mt-1 block text-xs font-normal normal-case tracking-normal text-bmjs-muted" aria-live="polite"></span>
                    </label>
                </section>
                <section class="mb-5 grid gap-4 rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium sm:grid-cols-[minmax(180px,260px)_1fr] sm:items-center">
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Total school days for this assessment
                        <input id="total-days" type="number" min="0" max="366" step="1" inputmode="numeric" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-lg font-bold text-bmjs-text">
                    </label>
                    <p class="text-sm text-bmjs-muted">Set the class school-day total for this assessment. Enter each student's days attended; absent days are calculated as <strong>eligible school days minus days attended</strong>. Admin attendance exceptions can give individual students a shorter eligible period.</p>
                </section>
                <section class="overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                    <div class="flex flex-col gap-3 border-b border-gray-100 bg-gray-50/70 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div><h2 id="roster-title" class="font-heading text-lg font-bold">Student attendance</h2><p id="save-status" class="mt-1 text-xs text-bmjs-muted" aria-live="polite">Attendance has not been saved for this assessment.</p></div>
                        <button id="save-attendance" type="button" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent"><i class="fa-solid fa-floppy-disk mr-2" aria-hidden="true"></i>Save assessment attendance</button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[760px] text-left text-sm">
                            <thead class="bg-white text-xs uppercase tracking-wide text-bmjs-muted"><tr><th scope="col" class="px-5 py-4">#</th><th scope="col" class="px-5 py-4">Admission number</th><th scope="col" class="px-5 py-4">Student name</th><th scope="col" class="px-5 py-4 text-center">Eligible school days</th><th scope="col" class="px-5 py-4 text-center">Days attended</th><th scope="col" class="px-5 py-4 text-center">Absent days</th></tr></thead>
                            <tbody id="student-rows" class="divide-y divide-gray-100"></tbody>
                        </table>
                    </div>
                    <div id="empty-roster" class="hidden px-5 py-10 text-center text-sm text-bmjs-muted">No enrolled students are listed in this HRT class.</div>
                </section>
                <p class="mt-4 text-xs text-bmjs-muted">Individual eligible school days are set by Admin or Super Admin in Exceptional Cases. Attendance is saved to the school database and is available to authorized report-card viewers.</p>
            </div>
        </main>
    </div>
    <dialog id="attendance-saved-dialog" aria-labelledby="attendance-saved-title" aria-describedby="attendance-saved-message" class="w-[min(90vw,420px)] rounded-2xl p-6 shadow-xl backdrop:bg-black/40">
        <h2 id="attendance-saved-title" class="font-heading text-xl font-bold">Attendance saved</h2>
        <p id="attendance-saved-message" class="mt-2 text-sm text-bmjs-muted"></p>
        <form method="dialog" class="mt-5 flex justify-end">
            <button type="submit" autofocus class="rounded-xl bg-bmjs-maroon px-4 py-2 text-sm font-bold text-white">OK</button>
        </form>
    </dialog>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script src="components/teacher-attendance.js?v=<?= filemtime(__DIR__ . "/components/teacher-attendance.js") ?>"></script>
</body>
</html>
