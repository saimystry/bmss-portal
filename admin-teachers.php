<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';

$assignmentViews = [
    'assign-teacher' => 'Assign a teacher',
    'assign-hrt' => 'Assign an HRT',
    'team-lead' => 'Team Lead',
    'coverage' => 'Coverage gaps',
    'all-teachers' => 'All teachers',
    'workload-history' => 'Workload & history',
];
if ($user['role'] === 'super_admin') $assignmentViews['replace-teacher'] = 'Replace teacher';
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
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <button id="assignment-template" type="button" class="rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold">Download CSV template</button>
                        <button id="assignment-export" type="button" class="rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold">Export assignments</button>
                        <label class="cursor-pointer rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold">Import CSV
                            <input id="assignment-import-file" type="file" accept=".csv,text/csv" class="sr-only">
                        </label>
                        <span id="assignment-import-status" class="text-xs text-bmjs-muted" role="status"></span>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                        <p id="assignment-selection-status" class="text-sm text-bmjs-muted" role="status"></p>
                        <button id="add-assignment" type="button" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent"><i class="fa-solid fa-plus mr-2" aria-hidden="true"></i>Assign selected offerings</button>
                    </div>
                    <p id="assignment-workload-preview" class="mt-2 text-sm text-bmjs-muted" role="status"></p>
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
                <div class="mt-5 border-t border-gray-100 pt-4">
                    <h3 class="text-sm font-bold">Temporary HRT coverage</h3>
                    <p class="mt-1 text-xs text-bmjs-muted">Temporary cover adds dated HRT access without removing the regular assignment. Overlapping cover dates for one section are blocked.</p>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Class<select id="temp-cover-class" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"></select></label>
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Section<select id="temp-cover-section" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"></select></label>
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Covering teacher<select id="temp-cover-teacher" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"></select></label>
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Starts on<input id="temp-cover-start" type="date" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"></label>
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Ends on<input id="temp-cover-end" type="date" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"></label>
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Reason<input id="temp-cover-reason" maxlength="500" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text" placeholder="Leave, training, or other cover reason"></label>
                    </div>
                    <div id="temp-cover-error" class="mt-3 hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"></div>
                    <button id="add-temp-cover" type="button" class="mt-3 rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent">Add temporary cover</button>
                    <div id="temp-cover-list" class="mt-3 grid gap-2 sm:grid-cols-2"></div>
                </div>
                </div>
            </section>
            <section id="assignment-team-lead" role="tabpanel" <?= $assignmentView === 'team-lead' ? '' : 'hidden' ?> aria-labelledby="tab-assignment-team-lead" class="mb-6 rounded-2xl border border-bmjs-border bg-white shadow-premium">
                <header class="border-b border-gray-100 px-5 py-4">
                    <h2 id="team-lead-heading" class="font-heading text-xl font-bold">Team Lead</h2>
                    <p class="mt-1 text-sm text-bmjs-muted">Assign one lead per class and subject. Submitted results go to that lead first, then to Admin for final approval. A lead’s own results go directly to Admin.</p>
                </header>
                <div class="p-5">
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_auto] lg:items-end">
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Class
                            <select id="team-lead-class" disabled class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"><option value="">Loading classes…</option></select>
                        </label>
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Subject
                            <select id="team-lead-subject" disabled class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"><option value="">Choose a class first</option></select>
                        </label>
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Lead teacher
                            <select id="team-lead-select" disabled class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"><option value="">Loading teachers…</option></select>
                        </label>
                        <button id="save-team-lead" type="button" disabled class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent">Save lead</button>
                    </div>
                    <div id="team-lead-error" class="mt-3 hidden rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"></div>
                    <p id="team-lead-status" class="mt-2 text-sm text-bmjs-muted" role="status"></p>
                    <div class="mt-5 border-t border-gray-100 pt-4">
                        <h3 class="text-sm font-bold">Subject lead coverage gaps <span id="team-lead-gap-count" class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900">0</span></h3>
                        <div id="team-lead-gaps" class="mt-2 flex flex-wrap gap-2"></div>
                    </div>
                    <div class="mt-5 border-t border-gray-100 pt-4"><h3 class="text-sm font-bold">Subject lead assignments</h3><div id="team-lead-assignment-list" class="mt-2 grid gap-2 sm:grid-cols-2"></div></div>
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
                <div class="border-t border-amber-200 px-5 py-4">
                    <h3 class="text-sm font-bold text-amber-950">HRT coverage gaps <span id="hrt-gap-count" class="ml-1 rounded-full bg-white px-2 py-0.5 text-xs">0</span></h3>
                    <div id="hrt-coverage-gaps" class="mt-2 flex flex-wrap gap-2"></div>
                </div>
            </section>
            <section id="assignment-all-teachers" role="tabpanel" <?= $assignmentView === 'all-teachers' ? '' : 'hidden' ?> aria-labelledby="tab-assignment-all-teachers">
                <header class="mb-4 flex flex-col gap-3 rounded-xl border border-bmjs-border bg-white px-5 py-4 sm:flex-row sm:items-center sm:justify-between"><h2 id="all-teachers-heading" class="font-heading text-xl font-bold">All teachers</h2><label><span class="sr-only">Filter teachers</span><input id="teacher-filter" type="search" autocomplete="off" placeholder="Search all teachers" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm sm:w-64"></label></header>
                <div id="teacher-list-filters"></div><div id="teacher-cards" class="grid gap-4 lg:grid-cols-2"></div>
                <p class="mt-5 text-xs text-bmjs-muted">Use Replace teacher for staff changes. Manage individual accounts from Accounts.</p>
            </section>
            <section id="assignment-workload-history" role="tabpanel" <?= $assignmentView === 'workload-history' ? '' : 'hidden' ?> aria-labelledby="tab-assignment-workload-history" class="mb-6 grid gap-6">
                <section class="rounded-2xl border border-bmjs-border bg-white shadow-premium">
                    <header class="flex flex-wrap items-end justify-between gap-3 border-b border-gray-100 px-5 py-4">
                        <div><h2 class="font-heading text-xl font-bold">Teacher workload summary</h2><p class="mt-1 text-sm text-bmjs-muted">Counts are shown as assignments, classes, sections, HRT duties, and subject-lead duties; no arbitrary workload cap is assumed.</p></div>
                        <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Academic year<select id="workload-year" class="mt-1 block rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-normal text-bmjs-text"></select></label>
                    </header>
                    <div id="workload-error" class="hidden p-4 text-sm text-red-800" role="alert"></div>
                    <div id="workload-conflicts" class="hidden border-b border-amber-100 bg-amber-50 p-4 text-sm text-amber-900"></div>
                    <div class="overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm"><thead class="bg-gray-50 text-xs uppercase tracking-wide text-bmjs-muted"><tr><th class="px-5 py-3">Teacher</th><th class="px-5 py-3">Subject offerings</th><th class="px-5 py-3">Classes</th><th class="px-5 py-3">Sections</th><th class="px-5 py-3">HRT duties</th><th class="px-5 py-3">Lead duties</th></tr></thead><tbody id="workload-rows" class="divide-y divide-gray-100"></tbody></table></div>
                    <div class="border-t border-gray-100 p-5"><h3 class="text-sm font-bold">Team Lead turnaround</h3><p class="mt-1 text-xs text-bmjs-muted">Completed review duration is measured from the latest teacher submission to the lead’s approval or return.</p><div id="team-turnaround" class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3"></div></div>
                </section>
                <section class="rounded-2xl border border-bmjs-border bg-white shadow-premium">
                    <header class="border-b border-gray-100 px-5 py-4"><h2 class="font-heading text-xl font-bold">Assignment change history</h2><p class="mt-1 text-sm text-bmjs-muted">Changes, transfers, removals, and unfinished-result handovers are recorded in the audit log.</p></header>
                    <div class="p-5"><label class="sr-only" for="assignment-history-search">Search assignment history</label><input id="assignment-history-search" type="search" placeholder="Search actor, action, or event details" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm"><div id="assignment-history-list" class="mt-3 grid gap-2"></div><button id="assignment-history-more" type="button" class="mt-3 hidden rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold">Load more</button></div>
                </section>
                <section class="rounded-2xl border border-blue-200 bg-blue-50 p-5">
                    <h2 class="font-heading text-xl font-bold text-blue-950">Copy assignments into the active academic year</h2>
                    <p class="mt-1 text-sm text-blue-900">Copies matching subject, HRT, and subject-lead assignments only into empty slots. Existing target assignments are never overwritten.</p>
                    <div class="mt-3 flex flex-wrap items-end gap-3"><label class="text-xs font-bold uppercase tracking-wide text-blue-950">Source academic year<select id="rollover-source-year" class="mt-1 block min-w-56 rounded-xl border border-blue-200 bg-white px-3 py-2.5 text-sm font-normal"></select></label><button id="preview-rollover" type="button" class="rounded-xl border border-blue-300 bg-white px-4 py-2.5 text-sm font-bold text-blue-950">Preview</button><button id="apply-rollover" type="button" disabled class="rounded-xl bg-blue-900 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-50">Copy empty assignments</button></div>
                    <p id="rollover-status" class="mt-3 text-sm text-blue-950" role="status"></p>
                </section>
            </section>
            <?php if ($user['role'] === 'super_admin'): ?>
            <section id="assignment-replace-teacher" role="tabpanel" <?= $assignmentView === 'replace-teacher' ? '' : 'hidden' ?> aria-labelledby="tab-assignment-replace-teacher">
                <form id="replace-form" class="rounded-2xl border border-bmjs-border bg-white p-6 shadow-premium">
                    <h2 class="font-heading text-xl font-bold">Replace teacher</h2>
                    <p class="mt-1 text-sm text-bmjs-muted">Use a separate account for the incoming teacher. Changes take effect immediately in the active academic year.</p>
                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <label class="text-sm font-semibold">Outgoing teacher<select required id="replace-from" class="mt-1 block w-full rounded-xl border border-gray-200 px-3 py-2.5"></select></label>
                        <label class="text-sm font-semibold">Incoming teacher<select required id="replace-to" class="mt-1 block w-full rounded-xl border border-gray-200 px-3 py-2.5"></select></label>
                    </div>
                    <fieldset class="mt-5 grid gap-3 text-sm">
                        <legend class="mb-2 font-semibold">Duties to transfer</legend>
                        <label><input type="checkbox" id="replace-subjects" checked> Subject assignments and unfinished results</label>
                        <label><input type="checkbox" id="replace-homeroom" checked> Homeroom and temporary HRT cover</label>
                        <label><input type="checkbox" id="replace-leads" checked> Subject team leadership</label>
                    </fieldset>
                    <label class="mt-5 block border-t border-gray-200 pt-4 text-sm font-semibold"><input type="checkbox" id="replace-deactivate"> Deactivate outgoing account after all duties transfer</label>
                    <p class="mt-2 text-sm text-bmjs-muted">Approved and submitted results keep their original teacher. A new team lead must review pending team approvals again.</p>
                    <div id="replace-preview" class="mt-4 hidden rounded-xl border border-bmjs-border p-4 text-sm"></div>
                    <p id="replace-message" role="status" class="mt-3 text-sm font-semibold"></p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <button id="replace-check" class="rounded-xl border border-bmjs-border px-4 py-2.5 text-sm font-bold" type="submit">Preview transfer</button>
                        <button id="replace-apply" hidden class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white" type="button">Confirm transfer</button>
                    </div>
                </form>
            </section>
            <?php endif; ?>
        </main>
    </div>
    <script src="components/admin-workspace.js?v=<?= filemtime(__DIR__ . '/components/admin-workspace.js') ?>"></script>
<script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script src="components/admin-teachers.js?v=<?= filemtime(__DIR__ . '/components/admin-teachers.js') ?>"></script>
</body></html>
