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
<?php if ($isAdmissions): ?><link rel="stylesheet" href="assets/css/office-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/office-workspace.css')?>"><?php endif; ?>
<link rel="stylesheet" href="assets/css/accounts-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/accounts-workspace.css')?>">
<link rel="stylesheet" href="assets/css/admissions-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/admissions-workspace.css')?>">
</head>
<body class="antialiased<?= $isAdmissions ? ' office-workspace office-students admissions-ui' : '' ?>" data-portal-role="<?= $isAdmissions ? 'campus' : 'admin' ?>"<?= $isAdmissions ? ' data-student-admissions="true"' : '' ?>>
    <div id="sidebar-component"></div><div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8"><div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted"><?= $isAdmissions ? 'Admissions workspace' : 'Admin workspace' ?></p><p class="font-semibold">Student Management</p></div><a href="<?= $isAdmissions ? 'campus-workspace.php' : 'admin-dashboard.php' ?>" class="text-sm font-bold text-bmjs-maroon hover:underline">Dashboard</a></header>
        <main class="<?= $isAdmissions ? 'office-main' : 'mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8' ?>">
            <section class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"><div><h1 class="font-heading text-3xl font-bold tracking-tight">Student Management</h1><p class="mt-1 text-sm text-bmjs-muted">Find, add, and update student records and enrollment status.</p></div><div class="flex flex-wrap gap-2"><button id="download-student-template" type="button" class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-bold text-bmjs-maroon hover:bg-gray-50"><i class="fa-solid fa-download mr-2" aria-hidden="true"></i>Excel template</button><label id="import-students" for="student-import-file" class="cursor-pointer rounded-xl border border-bmjs-maroon px-4 py-2.5 text-sm font-bold text-bmjs-maroon hover:bg-red-50"><i class="fa-solid fa-file-import mr-2" aria-hidden="true"></i>Import students<input id="student-import-file" type="file" accept=".xlsx" class="sr-only" aria-label="Choose student Excel workbook"></label><button id="add-student" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent"><i class="fa-solid fa-plus mr-2" aria-hidden="true"></i>Add student</button></div></section>
            <?php if ($isAdmissions) require __DIR__.'/components/office-navigation.php'; ?>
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
    <dialog id="student-dialog" aria-labelledby="form-title" class="student-details-dialog student-form-dialog">
        <form id="student-form">
            <header class="student-form-header">
                <div>
                    <p class="student-form-eyebrow">Student record</p>
                    <h2 id="form-title" class="font-heading text-xl font-bold">Add student</h2>
                    <p class="mt-1 text-sm text-bmjs-muted">Enter the student’s profile, placement, and contact details.</p>
                </div>
                <button id="close-dialog" type="button" class="student-form-close" aria-label="Close form"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </header>
            <div class="student-form-content">
                <input id="record-id" type="hidden">
                <section class="student-form-section" aria-labelledby="student-profile-heading">
                    <div class="student-form-section-heading"><h3 id="student-profile-heading">Student profile</h3><p>Basic details used to identify this student.</p></div>
                    <div class="student-form-grid">
                        <label class="student-form-label">Full name <span class="required-mark">*</span><input id="full-name" required maxlength="180" autocomplete="name"></label>
                        <label class="student-form-label">Admission number <span class="required-mark">*</span><input id="admission-number" required maxlength="11" pattern="BES-[0-9]{2}-[0-9]{4}" placeholder="BES-24-0213" title="BES means Benchmark Education System. Use BES-##-####, for example BES-24-0213."></label>
                        <label class="student-form-label">Student phone <span class="optional-mark">Optional</span><input id="student-phone" type="tel" inputmode="numeric" maxlength="11" pattern="03[0-9]{9}" autocomplete="tel" placeholder="03001234567" title="Enter exactly 11 digits beginning with 03."></label>
                        <label class="student-form-label">Date of birth<input id="student-birth-date" type="date"></label>
                        <label class="student-form-label">Gender<select id="student-gender"><option value="">Select</option><option value="Male">Male</option><option value="Female">Female</option></select></label>
                    </div>
                    <fieldset class="student-photo-field">
                        <legend>Profile picture <span class="optional-mark">Optional</span></legend>
                        <img id="student-photo-preview" width="80" height="80" alt="Current student profile picture" hidden>
                        <div>
                            <input id="student-photo-file" type="file" accept="image/jpeg,image/png,image/webp" aria-label="Choose a student profile picture" aria-describedby="student-photo-help">
                            <p id="student-photo-help" class="mt-1 text-xs text-bmjs-muted">JPEG, PNG, or WebP up to 30 MB and 24 megapixels. Photos are saved at 200 KB or less.</p>
                            <label id="student-photo-remove" class="mt-2 text-sm" hidden><input id="student-remove-photo" type="checkbox"> Remove current picture</label>
                        </div>
                    </fieldset>
                </section>

                <section class="student-form-section" aria-labelledby="student-enrollment-heading">
                    <div class="student-form-section-heading"><h3 id="student-enrollment-heading">Placement and enrollment</h3><p>Choose the student’s current class, section, and enrollment status.</p></div>
                    <div class="student-form-grid">
                        <label class="student-form-label">Class <span class="required-mark">*</span><select id="student-class" required></select></label>
                        <label class="student-form-label">Section <span class="required-mark">*</span><select id="student-section" required></select></label>
                        <label class="student-form-label">Enrollment status<select id="student-status"><option value="active">Enrolled</option><option value="inactive">Inactive</option><option value="sor">SOR (Struck Off Register)</option><option value="transferred">Transferred</option><option value="graduated">Graduated</option></select></label>
                        <label class="student-form-label">SOR effective date<input id="student-status-date" type="date"></label>
                        <label class="student-form-label student-form-span">Correction / status reason <span class="optional-mark">Optional</span><input id="student-reason" maxlength="1000" placeholder="Add a note if this is a correction"></label>
                    </div>
                </section>

                <section class="student-form-section" aria-labelledby="student-family-heading">
                    <div class="student-form-section-heading"><h3 id="student-family-heading">Family and emergency contacts</h3><p>Parent details are only shown when that parent’s status is Alive. Phone numbers must be 11 digits starting with 03. CNICs are optional; enter 13 digits with or without hyphens.</p></div>
                    <div class="student-form-grid">
                        <label class="student-form-label">Father status<select id="father-status"><option value="alive">Alive</option><option value="deceased">Deceased</option><option value="absent">Absent</option><option value="unknown">Unknown</option></select></label>
                        <label class="student-form-label">Mother status<select id="mother-status"><option value="alive">Alive</option><option value="deceased">Deceased</option><option value="absent">Absent</option><option value="unknown">Unknown</option></select></label>
                    </div>
                    <div class="student-form-grid student-parent-grid">
                        <fieldset class="student-parent-fieldset" id="father-fieldset">
                            <legend>Father details</legend>
                            <label class="student-form-label">Name <span class="required-mark">*</span><input data-family-field="father_name" maxlength="180"></label>
                            <label class="student-form-label">CNIC <span class="optional-mark">Optional</span><input data-family-field="father_cnic" type="text" inputmode="numeric" pattern="(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])" maxlength="15" placeholder="12345-1234567-1" title="Enter 13 digits, with or without the standard hyphens." autocomplete="off"></label>
                            <label class="student-form-label">Phone <span class="required-mark">*</span><input type="tel" inputmode="numeric" data-family-field="father_phone" maxlength="11" pattern="03[0-9]{9}" placeholder="03001234567" title="Enter exactly 11 digits beginning with 03."></label>
                            <label class="student-form-label">Occupation <span class="optional-mark">Optional</span><input data-family-field="father_occupation" maxlength="150"></label>
                            <label class="student-form-label">Email <span class="optional-mark">Optional</span><input type="email" data-family-field="father_email" maxlength="254"></label>
                        </fieldset>
                        <fieldset class="student-parent-fieldset" id="mother-fieldset">
                            <legend>Mother details</legend>
                            <label class="student-form-label">Name <span class="required-mark">*</span><input data-family-field="mother_name" maxlength="180"></label>
                            <label class="student-form-label">CNIC <span class="optional-mark">Optional</span><input data-family-field="mother_cnic" type="text" inputmode="numeric" pattern="(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])" maxlength="15" placeholder="12345-1234567-1" title="Enter 13 digits, with or without the standard hyphens." autocomplete="off"></label>
                            <label class="student-form-label">Phone <span class="required-mark">*</span><input type="tel" inputmode="numeric" data-family-field="mother_phone" maxlength="11" pattern="03[0-9]{9}" placeholder="03001234567" title="Enter exactly 11 digits beginning with 03."></label>
                            <label class="student-form-label">Occupation <span class="optional-mark">Optional</span><input data-family-field="mother_occupation" maxlength="150"></label>
                            <label class="student-form-label">Email <span class="optional-mark">Optional</span><input type="email" data-family-field="mother_email" maxlength="254"></label>
                        </fieldset>
                    </div>
                    <fieldset class="student-parent-fieldset student-guardian-fieldset" id="guardian-fieldset" hidden>
                        <legend>Legal guardian <span class="required-mark">Required when either parent is unavailable</span></legend>
                        <div class="student-form-grid student-form-grid-four">
                            <label class="student-form-label">Name <span class="required-mark">*</span><input data-family-field="guardian_name" maxlength="180"></label>
                            <label class="student-form-label">CNIC <span class="optional-mark">Optional</span><input data-family-field="guardian_cnic" type="text" inputmode="numeric" pattern="(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])" maxlength="15" placeholder="12345-1234567-1" title="Enter 13 digits, with or without the standard hyphens." autocomplete="off"></label>
                            <label class="student-form-label">Phone <span class="required-mark">*</span><input type="tel" inputmode="numeric" data-family-field="guardian_phone" maxlength="11" pattern="03[0-9]{9}" placeholder="03001234567" title="Enter exactly 11 digits beginning with 03."></label>
                            <label class="student-form-label">Relationship <span class="required-mark">*</span><input data-family-field="guardian_relationship" maxlength="80" placeholder="e.g. grandparent, aunt"></label>
                            <label class="student-form-label">Court order reference <span class="optional-mark">Optional</span><input data-family-field="guardian_court_order" maxlength="255"></label>
                        </div>
                    </fieldset>
                    <fieldset class="student-parent-fieldset student-emergency-fieldset">
                        <legend>Emergency contact <span class="required-mark">Required</span></legend>
                        <div class="student-form-grid">
                            <label class="student-form-label">Name <span class="required-mark">*</span><input data-family-field="emergency_name_1" maxlength="180" required></label>
                            <label class="student-form-label">CNIC <span class="optional-mark">Optional</span><input data-family-field="emergency_cnic_1" type="text" inputmode="numeric" pattern="(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])" maxlength="15" placeholder="12345-1234567-1" title="Enter 13 digits, with or without the standard hyphens." autocomplete="off"></label>
                            <label class="student-form-label">Relationship <span class="required-mark">*</span><input data-family-field="emergency_relationship_1" maxlength="80" required placeholder="e.g. grandparent, aunt, family friend"></label>
                            <label class="student-form-label">Phone <span class="required-mark">*</span><input type="tel" inputmode="numeric" data-family-field="emergency_phone_1" maxlength="11" pattern="03[0-9]{9}" placeholder="03001234567" title="Enter exactly 11 digits beginning with 03." required></label>
                        </div>
                    </fieldset>
                    <label class="student-form-label student-address-field">Home address <span class="optional-mark">Optional</span><input data-family-field="home_address" maxlength="300" autocomplete="street-address"></label>
                </section>
                <p id="family-load-status" class="text-sm text-bmjs-muted" role="status"></p>
                <p id="form-error" class="hidden text-sm text-red-700" role="alert"></p>
            </div>
            <footer class="student-form-footer">
                <button id="cancel-edit" type="button" class="student-form-cancel">Cancel</button>
                <button class="student-form-save" type="submit">Save student</button>
            </footer>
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
