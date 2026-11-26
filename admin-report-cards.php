<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Finalized Report Cards</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>:root{--sidebar-width-expanded:280px;--sidebar-width-collapsed:88px;--sidebar-transition:.4s cubic-bezier(.2,.8,.2,1)}body{background:#f6f5fa;color:#28223a}.main-wrapper{margin-left:var(--sidebar-width-expanded);transition:margin-left var(--sidebar-transition);min-height:100vh;display:flex;flex-direction:column}body.sidebar-collapsed .main-wrapper{margin-left:var(--sidebar-width-collapsed)}@media(max-width:767px){.main-wrapper,body.sidebar-collapsed .main-wrapper{margin-left:0}}</style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/urdu-comments.css">
</head>
<body class="antialiased" data-portal-role="admin">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8"><div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Admin workspace</p><p class="font-semibold">Finalized Report Cards</p></div><span id="year-badge" class="rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-bmjs-maroon">Academic year</span></header>
        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-6"><h1 class="font-heading text-3xl font-bold">Finalized Report Cards</h1><p class="mt-1 max-w-3xl text-sm text-bmjs-muted">Combined student reports become available after every subject result for the selected class, section, and checkpoint or term is complete and approved. Attendance is linked to that same assessment.</p></section>
            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
            <section class="mb-5 rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Class<select id="class-select" class="mt-1 block w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal"></select></label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Section<select id="section-select" class="mt-1 block w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal"></select></label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Checkpoint / Term<select id="assessment-select" class="mt-1 block w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal"></select></label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Report template<select id="report-template-select" class="mt-1 block w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal"><option value="standard">Standard report</option><option value="comments">Teacher comments</option></select></label>
                </div>
            </section>
            <section id="readiness" class="mb-5 rounded-2xl border p-5" role="status" aria-live="polite"></section>
            <section id="reports-panel" class="hidden overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 bg-gray-50/70 p-5"><div><h2 id="reports-title" class="font-heading text-lg font-bold">Approved student report cards</h2><p id="reports-meta" class="mt-1 text-xs text-bmjs-muted"></p><p class="mt-1 text-xs text-bmjs-muted">Download all reports as individual student-named PDFs in a ZIP file.</p></div><div class="flex flex-wrap items-center gap-2"><button id="download-section" type="button" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent disabled:cursor-wait disabled:opacity-60"><i class="fa-solid fa-download mr-2" aria-hidden="true"></i>Download all PDFs (.zip)</button><input id="student-search" type="search" placeholder="Search student" class="rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"></div></div>
                <div class="overflow-x-auto"><table class="w-full min-w-[620px] text-left text-sm"><thead class="bg-gray-50 text-xs uppercase tracking-wide text-bmjs-muted"><tr><th class="px-5 py-3">Admission No.</th><th class="px-5 py-3">Student</th><th class="px-5 py-3">Subjects</th><th class="px-5 py-3 text-right">Report</th></tr></thead><tbody id="report-rows" class="divide-y divide-gray-100"></tbody></table></div>
                <div id="empty-state" class="hidden p-8 text-center text-sm text-bmjs-muted">No students match your search.</div>
            </section>
        </main>
        <div id="footer-component"></div>
    </div>
    <dialog id="report-dialog" class="h-[92vh] w-[calc(100%-2rem)] max-w-5xl rounded-2xl p-0 shadow-2xl backdrop:bg-slate-950/50">
        <div class="flex h-full flex-col"><div class="flex items-center justify-between gap-3 border-b border-gray-100 p-4"><div><h2 id="dialog-title" class="font-heading font-bold">Student report card</h2><p id="dialog-meta" class="text-xs text-bmjs-muted"></p></div><div class="flex gap-2"><button id="print-report" type="button" class="rounded-lg bg-bmjs-maroon px-3 py-2 text-sm font-bold text-white"><i class="fa-solid fa-print mr-1" aria-hidden="true"></i>Print</button><button id="close-report" type="button" class="rounded-lg border border-gray-200 px-3 py-2 text-sm font-semibold">Close</button></div></div><p class="bmjs-preview-hint">The preview keeps its print layout. Swipe sideways to see the full report.</p><iframe id="report-preview" title="Finalized student report card" sandbox="allow-modals allow-same-origin" class="min-h-0 flex-1 bg-white"></iframe></div>
    </dialog>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script src="assets/js/jszip.min.js"></script>
    <script src="assets/js/jspdf.umd.min.js"></script>
    <script src="assets/js/html2canvas.min.js"></script>
    <script src="components/urdu-comments.js"></script>
    <script src="components/admin-report-cards.js?v=<?= filemtime(__DIR__ . "/components/admin-report-cards.js") ?>"></script>
</body>
</html>
