<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
$isAdmissions = $user['role'] === 'admission_officer';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Student Management</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>:root{--sidebar-width-expanded:280px;--sidebar-width-collapsed:88px;--sidebar-transition:.4s cubic-bezier(.2,.8,.2,1)}body{background:#f6f5fa;color:#28223a;overflow-x:hidden}.main-wrapper{margin-left:var(--sidebar-width-expanded);transition:margin-left var(--sidebar-transition);min-height:100vh;display:flex;flex-direction:column}body.sidebar-collapsed .main-wrapper{margin-left:var(--sidebar-width-collapsed)}@media(max-width:767px){.main-wrapper,body.sidebar-collapsed .main-wrapper{margin-left:0}}</style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
<link rel="stylesheet" href="assets/css/student-details.css?v=<?= filemtime(__DIR__ . '/assets/css/student-details.css') ?>">
</head>
<body class="antialiased" data-portal-role="<?= $isAdmissions ? 'campus' : 'admin' ?>"<?= $isAdmissions ? ' data-student-admissions="true"' : '' ?>>
    <div id="sidebar-component"></div><div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8"><div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted"><?= $isAdmissions ? 'Admissions workspace' : 'Admin workspace' ?></p><p class="font-semibold">Student Management</p></div><a href="<?= $isAdmissions ? 'campus-workspace.php' : 'admin-dashboard.php' ?>" class="text-sm font-bold text-bmjs-maroon hover:underline">Dashboard</a></header>
        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"><div><h1 class="font-heading text-3xl font-bold tracking-tight">Student Management</h1><p class="mt-1 text-sm text-bmjs-muted">Find, add, and update student records and enrollment status.</p></div><div class="flex flex-wrap gap-2"><button id="download-student-template" type="button" class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-bold text-bmjs-maroon hover:bg-gray-50"><i class="fa-solid fa-download mr-2" aria-hidden="true"></i>Excel template</button><label id="import-students" for="student-import-file" class="cursor-pointer rounded-xl border border-bmjs-maroon px-4 py-2.5 text-sm font-bold text-bmjs-maroon hover:bg-red-50"><i class="fa-solid fa-file-import mr-2" aria-hidden="true"></i>Import students<input id="student-import-file" type="file" accept=".xlsx" class="sr-only" aria-label="Choose student Excel workbook"></label><button id="add-student" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent"><i class="fa-solid fa-plus mr-2" aria-hidden="true"></i>Add student</button></div></section>
            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
            <p id="import-status" class="mb-5 hidden rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800" role="status"></p>
            <section class="mb-5 grid grid-cols-1 gap-3 rounded-2xl border border-bmjs-border bg-white p-4 shadow-premium sm:grid-cols-2 lg:grid-cols-6" aria-label="Student filters">
                <label><span class="sr-only">Academic year</span><select id="student-year" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"></select></label>
                <label class="lg:col-span-2"><span class="sr-only">Search students</span><input id="search" type="search" placeholder="Search name or admission number" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm"></label>
                <label><span class="sr-only">Class</span><select id="class-filter" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"><option value="">All classes</option></select></label>
                <label><span class="sr-only">Section</span><select id="section-filter" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"><option value="">All sections</option></select></label>
                <label <?= $isAdmissions ? 'hidden' : '' ?>><span class="sr-only">Subject</span><select id="subject-filter" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"><option value="">All subjects</option></select></label>
                <label <?= $isAdmissions ? 'hidden' : '' ?>><span class="sr-only">Teacher</span><select id="teacher-filter" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"><option value="">All teachers</option></select></label>
                <label class="lg:col-span-2"><span class="sr-only">Enrollment status</span><select id="status-filter" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"><option value="">All statuses</option><option value="active">Enrolled</option><option value="inactive">Inactive</option><option value="transferred">Transferred</option><option value="graduated">Graduated</option><option value="sor">SOR (Struck Off Register)</option></select></label>
                <p id="result-count" class="self-center text-sm font-semibold text-bmjs-muted sm:col-span-2 lg:col-span-4"></p>
            </section>
            <div id="bulk-actions" class="mb-4 flex flex-wrap items-center gap-3" hidden>
                <button id="open-bulk-move" type="button" class="rounded-xl bg-bmjs-maroon px-4 py-2 text-sm font-bold text-white">Move selected students</button>
                <button id="clear-selection" type="button" class="text-sm font-semibold text-bmjs-maroon">Clear selection</button>
                <span id="selection-count" class="text-sm" aria-live="polite"></span>
            </div>
            <section class="overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                <div class="overflow-x-auto"><table class="w-full min-w-[950px] text-left text-sm"><thead class="bg-gray-50 text-xs uppercase tracking-wide text-bmjs-muted"><tr><th class="px-4 py-4"><input id="select-visible" type="checkbox" aria-label="Select visible enrolled students"></th><th class="px-5 py-4">Student</th><th class="px-5 py-4">Admission number</th><th class="px-5 py-4">Phone</th><th class="px-5 py-4">Class / section</th><th class="px-5 py-4">Enrollment status</th><th class="px-5 py-4 text-right">Action</th></tr></thead><tbody id="student-rows" class="divide-y divide-gray-100"></tbody></table></div>
                <div id="empty-state" class="hidden px-5 py-12 text-center text-sm text-bmjs-muted">No students match these filters.</div>
            </section>
            <p class="mt-5 text-xs text-bmjs-muted">Student records and enrollment updates are saved to the school database.</p>
        </main>
    </div>
    <dialog id="bulk-move-dialog" class="w-[min(95vw,520px)] rounded-2xl p-0 shadow-2xl backdrop:bg-black/40">
        <form id="bulk-move-form" class="space-y-4 p-6">
            <h2 id="bulk-move-title" class="font-heading text-xl font-bold">Move students</h2>
            <p class="text-sm text-bmjs-muted">This changes their current placement. Saved marks stay with their original assessment and section.</p>
            <label class="block text-sm font-semibold">Destination class<select id="bulk-class" required class="mt-1 w-full rounded-xl border border-gray-200 p-2"></select></label>
            <label class="block text-sm font-semibold">Destination section<select id="bulk-section" required class="mt-1 w-full rounded-xl border border-gray-200 p-2"></select></label>
            <label class="block text-sm font-semibold">Reason (optional)<input id="bulk-reason" maxlength="1000" class="mt-1 w-full rounded-xl border border-gray-200 p-2"></label>
            <p id="bulk-error" class="hidden text-sm text-red-800" role="alert"></p>
            <div class="flex justify-end gap-3">
                <button id="cancel-bulk-move" type="button" class="rounded-xl border border-gray-200 px-4 py-2">Cancel</button>
                <button type="submit" class="rounded-xl bg-bmjs-maroon px-4 py-2 text-sm font-bold text-white">Confirm move</button>
            </div>
        </form>
    </dialog>
    <dialog id="student-dialog" aria-labelledby="form-title" class="w-[min(95vw,720px)] rounded-2xl p-0 shadow-2xl backdrop:bg-black/40">
        <form id="student-form" class="p-6"><div class="mb-5 flex items-center justify-between"><div><h2 id="form-title" class="font-heading text-xl font-bold">Add student</h2><p class="mt-1 text-sm text-bmjs-muted">Student, enrollment, and family details.</p></div><button id="close-dialog" type="button" class="rounded-lg p-2 text-gray-500 hover:bg-gray-100" aria-label="Close"><i class="fa-solid fa-xmark"></i></button></div>
            <input id="record-id" type="hidden">
            <fieldset class="mb-4 flex flex-wrap items-start gap-4 rounded-xl border border-gray-200 p-3">
                <legend class="px-1 text-sm font-semibold">Profile picture</legend>
                <img id="student-photo-preview" width="80" height="80" class="rounded-xl" style="width: 5rem; height: 5rem; object-fit: cover" alt="Current student profile picture" hidden>
                <div>
                    <input id="student-photo-file" type="file" accept="image/jpeg,image/png,image/webp" aria-label="Choose a student profile picture" aria-describedby="student-photo-help">
                    <p id="student-photo-help" class="mt-1 text-xs text-bmjs-muted">JPEG, PNG, or WebP up to 30 MB and 24 megapixels. Photos are saved at 200 KB or less.</p>
                    <label id="student-photo-remove" class="mt-2 text-sm" hidden><input id="student-remove-photo" type="checkbox"> Remove current picture</label>
                </div>
            </fieldset>
            <div class="grid gap-4 sm:grid-cols-2"><label class="sm:col-span-2 text-sm font-semibold">Full name<input id="full-name" required maxlength="100" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2.5 font-normal"></label><label class="sm:col-span-2 text-sm font-semibold">Admission number<input id="admission-number" required maxlength="80" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2.5 font-normal"></label><label class="sm:col-span-2 text-sm font-semibold">Student phone <span class="font-normal text-bmjs-muted">(optional)</span><input id="student-phone" type="tel" maxlength="40" autocomplete="tel" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2.5 font-normal" placeholder="e.g. 0300 1234567"></label><label class="text-sm font-semibold">Class<select id="student-class" required class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 font-normal"></select></label><label class="text-sm font-semibold">Section<select id="student-section" required class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 font-normal"></select></label><label class="sm:col-span-2 text-sm font-semibold">Enrollment status<select id="student-status" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 font-normal"><option value="active">Enrolled</option><option value="inactive">Inactive</option><option value="sor">SOR (Struck Off Register)</option><option value="transferred">Transferred</option><option value="graduated">Graduated</option></select></label><label class="text-sm font-semibold">SOR effective date<input id="student-status-date" type="date" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2.5 font-normal"></label><label class="text-sm font-semibold">Correction / status reason<input id="student-reason" maxlength="1000" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2.5 font-normal" placeholder="Optional"></label></div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-semibold">Date of birth<input id="student-birth-date" type="date" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2 font-normal"></label>
                <label class="text-sm font-semibold">Home address<input data-family-field="home_address" maxlength="300" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2 font-normal"></label>
            </div>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <?php foreach (['father' => 'Father', 'mother' => 'Mother'] as $prefix => $parent): ?>
                    <fieldset class="space-y-2 rounded-xl border border-gray-200 p-3">
                        <legend class="px-1 font-semibold"><?= $parent ?></legend>
                        <?php foreach (['name' => ['Name', 'text', 180], 'phone' => ['Phone', 'tel', 40], 'occupation' => ['Occupation', 'text', 150], 'email' => ['Email', 'email', 254]] as $field => [$label, $type, $length]): ?>
                            <label class="block text-sm font-semibold"><?= $label ?><input type="<?= $type ?>" data-family-field="<?= $prefix . '_' . $field ?>" maxlength="<?= $length ?>" class="mt-1 w-full rounded-lg border border-gray-200 px-3 py-2 font-normal"></label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>
            </div>
            <fieldset class="mt-4 grid gap-3 rounded-xl border border-gray-200 p-3 sm:grid-cols-2">
                <legend class="px-1 font-semibold">Emergency contact</legend>
                <label class="text-sm font-semibold">Name<input data-family-field="emergency_name" maxlength="180" class="mt-1 w-full rounded-lg border border-gray-200 px-3 py-2 font-normal"></label>
                <label class="text-sm font-semibold">Relationship<input data-family-field="emergency_relationship" maxlength="80" class="mt-1 w-full rounded-lg border border-gray-200 px-3 py-2 font-normal"></label>
                <label class="text-sm font-semibold">Phone<input type="tel" data-family-field="emergency_phone" maxlength="40" class="mt-1 w-full rounded-lg border border-gray-200 px-3 py-2 font-normal"></label>
            </fieldset>
            <p id="family-load-status" class="mt-3 text-sm text-bmjs-muted" role="status"></p>
            <p id="form-error" class="mt-3 hidden text-sm text-red-700" role="alert"></p><div class="mt-6 flex justify-end gap-2"><button id="cancel-edit" type="button" class="rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-bold">Cancel</button><button class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent disabled:opacity-50" type="submit">Save student</button></div>
        </form>
    </dialog>
    <dialog id="student-details-dialog" class="student-details-dialog" aria-labelledby="student-details-title">
        <header class="student-details-header">
            <span class="student-avatar student-avatar-large" aria-hidden="true"><i class="fa-regular fa-user"></i><img id="student-details-photo" alt="" hidden></span>
            <div><h2 id="student-details-title" class="font-heading text-xl font-bold">Student details</h2><p id="student-details-subtitle" class="text-sm text-bmjs-muted"></p></div>
            <form method="dialog"><button class="rounded-xl border border-gray-200 px-3 py-2 text-sm font-semibold" autofocus>Close</button></form>
        </header>
        <p id="student-details-status" class="student-details-status" role="status"></p>
        <div id="student-details-content" hidden>
            <nav class="student-details-nav" aria-label="Student details">
                <button type="button" data-student-panel="profile" aria-pressed="true">Profile</button>
                <button type="button" data-student-panel="enrollments" aria-pressed="false">Enrollments</button>
                <button type="button" data-student-panel="results" aria-pressed="false">Approved results</button>
                <button type="button" data-student-panel="fees" aria-pressed="false">Fee challans</button>
            </nav>
            <div class="student-details-body">
                <section id="student-details-profile" aria-label="Student profile"></section>
                <section id="student-details-enrollments" aria-label="Enrollment history" hidden></section>
                <section id="student-details-results" aria-label="Approved academic results" hidden>
                    <label class="block text-sm font-semibold">Academic year
                        <select id="student-details-year" class="mt-1 rounded-xl border border-gray-200 bg-white px-3 py-2 font-normal"></select>
                    </label>
                    <div id="student-details-performance"></div>
                </section>
                <section id="student-details-fees" aria-label="Admission fee challans" hidden>
                    <h3>Admission fee challans</h3>
                    <p id="student-details-fee-status" class="text-sm text-bmjs-muted" role="status"></p>
                    <div id="student-details-fee-list" class="space-y-3"></div>
                </section>
            </div>
        </div>
    </dialog>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script src="components/admin-students.js?v=<?= filemtime(__DIR__ . "/components/admin-students.js") ?>"></script>
    <script src="components/academic-result-metrics.js?v=<?= filemtime(__DIR__ . '/components/academic-result-metrics.js') ?>"></script>
    <script src="components/fee-challans-common.js?v=<?= filemtime(__DIR__ . '/components/fee-challans-common.js') ?>"></script>
    <script src="components/student-details.js?v=<?= filemtime(__DIR__ . '/components/student-details.js') ?>"></script>
</body>
</html>
