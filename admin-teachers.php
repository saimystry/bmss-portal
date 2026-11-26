<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';

$assignmentViews = [
    'assign-teacher' => 'Assign a teacher',
    'assign-hrt' => 'Assign an HRT',
    'team-lead' => 'Team Lead',
    'coverage' => 'Coverage gaps',
    'all-teachers' => 'All teachers',
];
$requestedView = $_GET['view'] ?? '';
$assignmentView = is_string($requestedView) && isset($assignmentViews[$requestedView])
    ? $requestedView : 'assign-teacher';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Teacher Assignments</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>:root{--sidebar-width-expanded:280px;--sidebar-width-collapsed:88px;--sidebar-transition:.4s cubic-bezier(.2,.8,.2,1)}body{background:#f6f5fa;color:#28223a;overflow-x:hidden}.main-wrapper{margin-left:var(--sidebar-width-expanded);transition:margin-left var(--sidebar-transition);min-height:100vh;display:flex;flex-direction:column}body.sidebar-collapsed .main-wrapper{margin-left:var(--sidebar-width-collapsed)}@media(max-width:767px){.main-wrapper,body.sidebar-collapsed .main-wrapper{margin-left:0}}</style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
<link rel="stylesheet" href="assets/css/admin-workspace.css?v=<?= filemtime(__DIR__ . '/assets/css/admin-workspace.css') ?>">
</head>
<body class="antialiased" data-portal-role="admin">
    <div id="sidebar-component"></div><div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8"><div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Admin workspace</p><p class="font-semibold">Teacher Assignments</p></div><a href="admin-dashboard.php" class="text-sm font-bold text-bmjs-maroon hover:underline">Dashboard</a></header>
        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <header class="mb-6">
                <h1 class="font-heading text-3xl font-bold tracking-tight">Teacher Assignments</h1>
                <nav class="workspace-tabs" role="tablist" aria-label="Teacher Assignments sections" data-workspace-tabs>
                    <?php foreach ($assignmentViews as $key => $label): ?>
                        <?php $current = $key === $assignmentView; ?>
                        <button type="button" role="tab" id="tab-assignment-<?= $key ?>" aria-controls="assignment-<?= $key ?>" aria-selected="<?= $current ? 'true' : 'false' ?>" tabindex="<?= $current ? '0' : '-1' ?>"><?= $label ?></button>
                    <?php endforeach; ?>
                </nav>
            </header>
            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
            <section id="assignment-assign-teacher" role="tabpanel" <?= $assignmentView === 'assign-teacher' ? '' : 'hidden' ?> aria-labelledby="tab-assignment-assign-teacher" class="mb-6 rounded-2xl border border-bmjs-border bg-white shadow-premium">
                <header class="border-b border-gray-100 px-5 py-4">
                    <h2 id="assign-teacher-heading" class="font-heading text-xl font-bold">Assign a teacher</h2>
                    <p class="mt-1 text-sm text-bmjs-muted">Choose a class, then select sections and subjects. Only combinations offered by the school can be assigned. Replacing a teacher hands unfinished drafts and returned work to the new teacher, preserving marks and history. Submitted and approved results keep their owner; returned work goes to the current teacher.</p>
                </header>
                <div class="p-5">
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"><label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Class<select id="class-select" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"></select></label><fieldset><legend class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Sections</legend><div id="section-select" class="mt-1 max-h-40 overflow-auto rounded-xl border border-gray-200 p-2"></div></fieldset><fieldset><legend class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Subjects</legend><div id="subject-select" class="mt-1 max-h-40 overflow-auto rounded-xl border border-gray-200 p-2"></div></fieldset><div><label for="teacher-search" class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Teacher</label><input id="teacher-search" type="search" autocomplete="off" placeholder="Search name or username" aria-label="Search subject teachers" aria-controls="teacher-select" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"><label for="teacher-select" class="sr-only">Select subject teacher</label><select id="teacher-select" aria-describedby="teacher-search-status" class="mt-2 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"></select><p id="teacher-search-status" role="status" aria-live="polite" class="mt-1 text-xs text-bmjs-muted"></p></div></div>
                    <div id="action-error" class="mt-4 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                        <p id="assignment-selection-status" class="text-sm text-bmjs-muted" role="status"></p>
                        <button id="add-assignment" type="button" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent"><i class="fa-solid fa-plus mr-2" aria-hidden="true"></i>Assign selected offerings</button>
                    </div>
                </div>
            </section>
            <section id="assignment-assign-hrt" role="tabpanel" <?= $assignmentView === 'assign-hrt' ? '' : 'hidden' ?> aria-labelledby="tab-assignment-assign-hrt" class="mb-6 rounded-2xl border border-bmjs-border bg-white shadow-premium">
                <header class="border-b border-gray-100 px-5 py-4"><h2 id="assign-hrt-heading" class="font-heading text-xl font-bold">Assign an HRT</h2><p class="mt-1 text-sm text-bmjs-muted">Each class-section has one HRT, and each teacher may hold only one HRT assignment. HRT and subject-teacher assignments are separate, so an HRT can still teach subjects in other classes.</p></header>
                <div class="p-5">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_auto] lg:items-end">
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Class<select id="hrt-class" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"></select></label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Section<select id="hrt-section" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"></select></label>
                    <div><label for="hrt-search" class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">HRT teacher</label><input id="hrt-search" type="search" autocomplete="off" placeholder="Search name or username" aria-label="Search HRT teachers" aria-controls="hrt-teacher" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"><label for="hrt-teacher" class="sr-only">Select HRT teacher</label><select id="hrt-teacher" aria-describedby="hrt-search-status" class="mt-2 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"></select><p id="hrt-search-status" role="status" aria-live="polite" class="mt-1 text-xs text-bmjs-muted"></p></div>
                    <button id="add-hrt" type="button" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent"><i class="fa-solid fa-plus mr-2" aria-hidden="true"></i>Assign HRT</button>
                </div>
                <div id="hrt-error" class="mt-3 hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"></div>
                <div class="mt-5 border-t border-gray-100 pt-4"><h3 class="text-sm font-bold">HRT class assignments</h3><div id="hrt-assignment-filters"></div><div id="hrt-list" class="mt-2 grid gap-2 sm:grid-cols-2"></div></div>
                </div>
            </section>
            <section id="assignment-team-lead" role="tabpanel" <?= $assignmentView === 'team-lead' ? '' : 'hidden' ?> aria-labelledby="tab-assignment-team-lead" class="mb-6 rounded-2xl border border-bmjs-border bg-white shadow-premium">
                <header class="border-b border-gray-100 px-5 py-4">
                    <h2 id="team-lead-heading" class="font-heading text-xl font-bold">Team Lead</h2>
                    <p class="mt-1 text-sm text-bmjs-muted">Choose a lead and the teachers whose submitted results they would review.</p>
                </header>
                <div class="p-5">
                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="text-sm font-semibold">Lead teacher
                            <select id="team-lead-select" disabled class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal">
                                <option value="">Loading teachers…</option>
                            </select>
                        </label>
                        <fieldset>
                            <legend class="text-sm font-semibold">Teachers to oversee</legend>
                            <div id="team-lead-members" class="mt-1 overflow-auto rounded-xl border border-gray-200 p-2 text-sm text-bmjs-muted" style="max-height: 12rem">Choose a lead teacher first.</div>
                        </fieldset>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4">
                        <p id="team-lead-status" class="text-sm text-bmjs-muted" role="status">Preview only. Saving is unavailable.</p>
                        <button type="button" disabled class="rounded-xl bg-gray-100 px-4 py-2.5 text-sm font-bold text-bmjs-muted">Assign team lead</button>
                    </div>
                </div>
            </section>
            <section id="assignment-coverage" role="tabpanel" <?= $assignmentView === 'coverage' ? '' : 'hidden' ?> aria-labelledby="tab-assignment-coverage" class="mb-6 rounded-2xl border border-amber-200 bg-amber-50">
                <header class="border-b border-amber-200 px-5 py-4">
                    <h2 id="coverage-heading" class="font-heading text-xl font-bold text-amber-950"><i class="fa-solid fa-triangle-exclamation mr-2 text-amber-700" aria-hidden="true"></i>Coverage gaps</h2>
                    <p class="mt-1 text-sm text-amber-900">Offered class-section-subject combinations without a teacher assignment are listed here.</p>
                </header>
                <div class="grid grid-cols-1 gap-3 px-5 pt-5 sm:grid-cols-3">
                    <article class="rounded-xl border border-bmjs-border bg-white p-4"><p class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Teachers</p><p id="teacher-count" class="mt-2 font-heading text-3xl font-bold">-</p></article>
                    <article class="rounded-xl border border-bmjs-border bg-white p-4"><p class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Assignments</p><p id="assignment-count" class="mt-2 font-heading text-3xl font-bold">-</p></article>
                    <article class="rounded-xl border border-amber-200 bg-white p-4"><p class="text-xs font-bold uppercase tracking-wide text-amber-800">Uncovered offerings</p><p id="gap-count" class="mt-2 font-heading text-3xl font-bold text-amber-900">-</p></article>
                </div>
                <div id="coverage-filters" class="px-5 pt-4"></div><div id="coverage-gaps" class="flex flex-wrap gap-2 p-5"></div>
            </section>
            <section id="assignment-all-teachers" role="tabpanel" <?= $assignmentView === 'all-teachers' ? '' : 'hidden' ?> aria-labelledby="tab-assignment-all-teachers">
                <header class="mb-4 flex flex-col gap-3 rounded-xl border border-bmjs-border bg-white px-5 py-4 sm:flex-row sm:items-center sm:justify-between"><h2 id="all-teachers-heading" class="font-heading text-xl font-bold">All teachers</h2><label><span class="sr-only">Filter teachers</span><input id="teacher-filter" type="search" autocomplete="off" placeholder="Search all teachers" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm sm:w-64"></label></header>
                <div id="teacher-list-filters"></div><div id="teacher-cards" class="grid gap-4 lg:grid-cols-2"></div>
                <p class="mt-5 text-xs text-bmjs-muted">Teaching and HRT assignments are managed in the school database.</p>
            </section>
        </main>
    </div>
    <script src="components/admin-workspace.js?v=<?= filemtime(__DIR__ . '/components/admin-workspace.js') ?>"></script>
<script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script src="components/admin-teachers.js?v=<?= filemtime(__DIR__ . '/components/admin-teachers.js') ?>"></script>
</body></html>
