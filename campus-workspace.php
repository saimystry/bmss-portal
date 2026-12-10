<?php
declare(strict_types=1);
require_once __DIR__ . '/app/page-guard.php';

$roleLabel = Auth::CAMPUS_STAFF_ROLES[$user['role']];
$isCurriculum = $user['role'] === 'curriculum_team';
$isAdmissions = $user['role'] === 'admission_officer';
$isAccounts = $user['role'] === 'accounts';
$isOffice = in_array($user['role'], ['accounts', 'admission_officer', 'hr'], true);
$curriculumPages = [
    'overview' => 'Curriculum Overview',
    'coverage' => 'Planner Coverage',
    'recent' => 'Recently Shared',
    'feedback' => 'Teacher Feedback',
];
$requestedView = $_GET['view'] ?? '';
$curriculumView = is_string($requestedView) && isset($curriculumPages[$requestedView]) ? $requestedView : 'overview';
$pageTitle = $isCurriculum ? $curriculumPages[$curriculumView] : ($isAdmissions ? 'Admissions Dashboard' : ($isAccounts ? 'Accounts Dashboard' : $roleLabel));
$descriptions = [
    'overview' => 'See where planners are reaching classrooms and what teachers want improved.',
    'coverage' => 'Find which class sections have an active planner and where one is still needed.',
    'recent' => 'Review the latest planner releases and the classes and subjects they reached.',
    'feedback' => 'See how teachers rated the planners and read what they would change.',
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?> | Benchmark School System, Westridge Campus</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/planners.css?v=<?= filemtime(__DIR__ . '/assets/css/planners.css') ?>">
    <?php if ($isAccounts): ?><link rel="stylesheet" href="assets/css/school-office.css?v=<?=filemtime(__DIR__.'/assets/css/school-office.css')?>"><?php endif; ?>
    <?php if ($isCurriculum): ?>
        <link rel="stylesheet" href="assets/css/curriculum.css?v=<?= filemtime(__DIR__ . '/assets/css/curriculum.css') ?>">
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@500;600;700&display=swap">
    <?php endif; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <?php if ($isOffice): ?><link rel="stylesheet" href="assets/css/office-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/office-workspace.css')?>"><?php endif; ?>
<link rel="stylesheet" href="assets/css/accounts-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/accounts-workspace.css')?>">
<link rel="stylesheet" href="assets/css/admissions-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/admissions-workspace.css')?>">
</head>
<body class="portal-workspace<?= $isAdmissions ? ' admissions-ui' : '' ?><?= $isAccounts ? ' accounts-ui' : '' ?><?= $isCurriculum ? ' curriculum-workspace' : '' ?><?= $isOffice ? ' office-workspace' : '' ?>" data-accounts-ui="<?= $isAccounts ? 'true' : 'false' ?>" data-portal-role="campus"<?= $isCurriculum ? ' data-curriculum-view="' . $curriculumView . '"' : '' ?>>
<div id="sidebar-component"></div>
<div class="main-wrapper">

    <main class="planner-main">
        <?php if ($isCurriculum): ?>
            <header class="curriculum-hero">
                <div>
                    <p class="curriculum-context">Westridge Campus <span aria-hidden="true">/</span> Curriculum Team</p>
                    <h1><?= htmlspecialchars($pageTitle) ?></h1>
                    <p><?= htmlspecialchars($descriptions[$curriculumView]) ?></p>
                </div>
                <div class="curriculum-hero-actions">
                    <span class="curriculum-year"><i class="fa-regular fa-calendar" aria-hidden="true"></i><span id="curriculum-year">Academic year</span></span>
                    <?php if ($curriculumView === 'overview' || $curriculumView === 'coverage'): ?>
                        <a class="planner-button" href="planners.php?share=1"><i class="fa-solid fa-plus" aria-hidden="true"></i> Share a planner</a>
                    <?php elseif ($curriculumView === 'recent'): ?>
                        <a class="planner-button planner-button-secondary" href="planners.php">Open planner library</a>
                    <?php endif; ?>
                </div>
            </header>
            <p id="curriculum-status" class="curriculum-status" role="status">Loading workspace…</p>
            <?php if ($curriculumView === 'overview'): ?>
            <div class="curriculum-metrics">
                <a class="curriculum-metric" href="campus-workspace.php?view=coverage">
                    <span><i class="fa-solid fa-list-check" aria-hidden="true"></i> Planner coverage</span><strong id="curriculum-overview-coverage">—</strong><small id="curriculum-overview-coverage-detail">Active class, section, and subject offerings</small>
                </a>
                <a class="curriculum-metric" href="planners.php">
                    <span><i class="fa-solid fa-book-open" aria-hidden="true"></i> Active planners</span><strong id="curriculum-overview-recent">—</strong><small>Open the planner library</small>
                </a>
                <a class="curriculum-metric" href="campus-workspace.php?view=coverage&amp;gaps=1">
                    <span><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> Coverage gaps</span><strong id="curriculum-overview-gaps">—</strong><small>Show offerings that still need a planner</small>
                </a>
            </div>
            <div class="curriculum-overview-detail">
            <section class="planner-panel curriculum-panel" aria-labelledby="recent-title">
                <div class="curriculum-panel-heading"><h2 id="recent-title">Recently shared</h2><a class="curriculum-link" href="campus-workspace.php?view=recent">View recent planners <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
                <ul id="curriculum-recent" class="curriculum-activity"></ul>
            </section>
            <section class="planner-panel curriculum-panel curriculum-review" aria-labelledby="review-title">
                <i class="fa-regular fa-comments" aria-hidden="true"></i>
                <h2 id="review-title">Teacher feedback</h2>
                <p>Compare satisfaction ratings and read comments before planning the next release.</p>
                <a class="curriculum-link" href="campus-workspace.php?view=feedback">Open feedback analysis <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </section>
            </div>
            <?php elseif ($curriculumView === 'coverage'): ?>
            <section class="planner-panel curriculum-panel" aria-labelledby="coverage-title">
                <div class="curriculum-panel-heading"><h2 id="coverage-title">Coverage by class and subject</h2><p id="curriculum-coverage-summary" class="curriculum-summary" aria-live="polite"></p></div>
                <div class="curriculum-toolbar">
                    <label>Class <select id="curriculum-coverage-class" data-option-search="Search classes" disabled><option value="">All classes</option></select></label>
                    <label class="curriculum-toggle"><input id="curriculum-missing-only" type="checkbox" disabled> Show only gaps</label>
                </div>
                <div class="curriculum-table-wrap">
                    <table class="curriculum-table">
                        <thead><tr><th scope="col">Class and subject</th><th scope="col">Covered sections</th><th scope="col">Missing sections</th></tr></thead>
                        <tbody id="curriculum-coverage"></tbody>
                    </table>
                </div>
            </section>
            <?php elseif ($curriculumView === 'recent'): ?>
            <section class="planner-panel curriculum-panel" aria-labelledby="recent-title">
                <div class="curriculum-panel-heading"><h2 id="recent-title">Latest five planners</h2></div>
                <ul id="curriculum-recent" class="curriculum-activity"></ul>
            </section>
            <?php elseif ($curriculumView === 'feedback'): ?>
            <section class="planner-panel curriculum-panel" aria-labelledby="feedback-title">
                <div class="curriculum-panel-heading"><h2 id="feedback-title">Feedback analysis</h2></div>
                <div class="curriculum-toolbar"><label>Planner
                    <select id="curriculum-feedback-planner" data-option-search="Search planners" disabled>
                        <option value="">All planners</option>
                    </select>
                </label>
                <a class="curriculum-link" href="planners.php">Open planner library <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
                <div id="curriculum-feedback-summary" class="curriculum-feedback-summary" aria-live="polite"></div>
                <div id="curriculum-feedback-charts" class="feedback-charts" hidden>
                    <section class="feedback-chart-panel" aria-labelledby="feedback-comparison-title">
                        <h3 id="feedback-comparison-title" class="font-semibold">Satisfaction by question</h3>
                        <p class="mt-1 text-sm text-bmjs-muted">Each bar shows the share of answers for that question.</p>
                        <ul id="curriculum-feedback-key" class="mt-3 flex flex-wrap gap-3 text-xs text-bmjs-muted" aria-label="Rating colors"></ul>
                        <ul id="curriculum-feedback-bars" class="mt-3"></ul>
                    </section>
                    <section class="feedback-chart-panel" aria-labelledby="feedback-breakdown-title">
                        <h3 id="feedback-breakdown-title" class="font-semibold">Rating breakdown</h3>
                        <label class="mt-3 block text-sm font-semibold">Question
                            <select id="curriculum-feedback-question" data-option-search="Search questions" class="mt-1 block w-full rounded-xl border border-gray-200 bg-white px-3 py-2"></select>
                        </label>
                        <div id="curriculum-feedback-pie" class="mt-3"></div>
                    </section>
                </div>
                <h3 class="curriculum-comments-heading">Written feedback</h3>
                <ul id="curriculum-feedback-comments" class="curriculum-activity"></ul>
            </section>
            <?php endif; ?>
        <?php elseif ($isAdmissions): ?>
            <header class="planner-heading">
                <div class="planner-heading-icon"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i></div>
                <div><p class="text-sm font-semibold text-bmjs-muted">Westridge Campus</p><h1 class="font-heading text-3xl font-bold">Admissions Dashboard</h1><p id="admissions-year" class="text-sm text-bmjs-muted"></p></div>
                <a href="admin-students.php" class="planner-button ml-auto">Open student records</a>
            </header>
            <?php require __DIR__.'/components/office-navigation.php'; ?>
            <section class="admissions-summary" aria-label="Admissions summary">
                <div class="admissions-section-title"><h2>This month at a glance</h2><p id="admissions-period" class="text-sm text-bmjs-muted"></p></div>
                    <dl class="office-stats">
                        <div class="office-stat"><dt>New records this month</dt><dd id="admissions-new">—</dd></div>
                        <div class="office-stat"><dt>Currently enrolled</dt><dd id="admissions-enrolled">—</dd></div>
                        <div class="office-stat"><dt>Transfers or SOR this month</dt><dd id="admissions-departures">—</dd></div>
                    </dl>
            </section>
            <section class="planner-panel admissions-search-panel" aria-labelledby="admissions-search-title">
                <h2 id="admissions-search-title" class="font-heading text-xl font-bold">Find a student or application</h2>
                <form id="admissions-search-form" class="office-search-bar" role="search">
                    <label class="block min-w-0 flex-1 text-sm font-semibold"><span class="sr-only">Find a student or application</span>
                        <input id="admissions-search" type="search" minlength="2" maxlength="100" autocomplete="off" required placeholder="Name, admission or application number, or phone" class="mt-1 block w-full rounded-xl border border-gray-200 px-3 py-2.5 font-normal">
                    </label>
                    <button type="submit" class="planner-button">Search</button>
                </form>
                <p id="admissions-search-status" class="mt-3 text-sm text-bmjs-muted" role="status"></p>
                <ul id="admissions-search-results" class="divide-y divide-gray-100"></ul>
            </section>
            <p id="admissions-dashboard-status" class="mt-3 text-sm text-bmjs-muted" role="status">Loading admissions activity…</p>
            <div class="office-columns">
                <section class="planner-panel" aria-labelledby="admissions-snapshot-title">
                    <h2 id="admissions-snapshot-title" class="font-heading text-xl font-bold">Enrollment by class</h2><p class="admissions-description">Current placement and new records in the active academic year.</p>



                    <p id="admissions-class-empty" class="mt-2 text-sm text-bmjs-muted"></p>
                    <div id="admissions-class-table" class="mt-2 overflow-x-auto" hidden>
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-50"><tr><th scope="col" class="p-2">Class</th><th scope="col" class="p-2">New this month</th><th scope="col" class="p-2">Enrolled now</th></tr></thead>
                            <tbody id="admissions-classes" class="divide-y divide-gray-100"></tbody>
                        </table>
                    </div>
                </section>
                <section class="planner-panel admissions-activity" aria-labelledby="admissions-recent-title">
                    <h2 id="admissions-recent-title" class="font-heading text-xl font-bold">Recent changes</h2>
                    <p id="admissions-recent-empty" class="mt-2 text-sm text-bmjs-muted"></p>
                    <ul id="admissions-recent" class="mt-2 divide-y divide-gray-100"></ul>
                    <div class="admissions-queue-links"><a href="fee-challans.php?status=awaiting_accounts">Awaiting Accounts <span aria-hidden="true">→</span></a><a href="fee-challans.php?status=ready">Ready to enroll <span aria-hidden="true">→</span></a></div>
                </section>
            </div>
        <?php elseif ($isAccounts): ?>
            <header class="office-hero">
                <div><p>Westridge Campus</p><h1>Accounts Dashboard</h1><p id="accounts-month">Fee collection, reconciliation, and payroll</p></div>
                <a class="planner-button" href="accounts-reconciliation.php"><i class="fa-solid fa-building-columns" aria-hidden="true"></i> Open fee register</a>
            </header>
            <?php require __DIR__.'/components/office-navigation.php'; ?>
            <p id="accounts-status" class="my-3 text-sm text-bmjs-muted" role="status">Loading accounts activity…</p>
            <div class="accounts-metrics">
                <a href="fee-challans.php?status=awaiting_accounts"><span>Admission challans awaiting issue</span><strong id="accounts-awaiting">—</strong></a>
                <a href="fee-challans.php?status=outstanding"><span>Admission challans outstanding</span><strong id="accounts-admission-outstanding">—</strong></a>
                <a href="fee-challans.php?status=paid"><span>Admission challans paid</span><strong id="accounts-admission-paid">—</strong></a>
            </div>
            <div class="office-columns">
                <section class="planner-panel" aria-labelledby="collection-title">
                    <h2 id="collection-title" class="font-heading text-xl font-bold">Fees</h2>
                    <dl class="accounts-job-list">
                        <div><dt>Admission challans with a balance</dt><dd id="accounts-admission-balance">—</dd></div>
                    </dl>
                    <div class="mt-4 flex flex-wrap gap-2"><a class="planner-button planner-button-secondary" href="fee-challans.php">Admission challans</a></div>
                </section>
                <section class="planner-panel" aria-labelledby="payroll-title">
                    <h2 id="payroll-title" class="font-heading text-xl font-bold">Payroll</h2>
                    <dl class="accounts-job-list"><div><dt>This month’s salary sheet</dt><dd id="accounts-payroll">—</dd></div><div><dt>Employees paid</dt><dd id="accounts-payroll-paid">—</dd></div></dl>
                    <a class="planner-button planner-button-secondary mt-4" href="staff-payroll.php">Open payroll</a>
                </section>
            </div>
            <section class="planner-panel" aria-labelledby="automation-title">
                <h2 id="automation-title" class="font-heading text-xl font-bold">Automation status</h2>
                <div class="accounts-schedule-grid">
                    <article class="office-block"><h3>Payroll drafts <span id="accounts-payroll-mode" class="office-badge"></span></h3><p id="accounts-payroll-job" class="office-note"></p><a class="text-sm font-semibold text-bmjs-maroon underline" href="staff-payroll.php#payroll-schedule">Payroll schedule</a></article>
                </div>
            </section>
        <?php elseif ($user['role'] === 'hr'): ?>
            <header class="office-hero"><div><p>Westridge Campus · Human Resources</p><h1>HR Overview</h1><p>Keep staff information current and review monthly salary sheets.</p></div><a class="planner-button" href="hr-staff.php"><i class="fa-solid fa-address-card" aria-hidden="true"></i> Open staff directory</a></header>
            <?php require __DIR__.'/components/office-navigation.php'; ?>
            <div class="office-quick-grid">
                <a class="office-quick-card" href="hr-staff.php"><span class="office-quick-icon"><i class="fa-solid fa-users" aria-hidden="true"></i></span><div><h2>Staff profiles</h2><p>Find staff members and update contact information, qualifications, experience, and profile pictures.</p><span>Manage staff profiles <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></div></a>
                <a class="office-quick-card" href="staff-payroll.php"><span class="office-quick-icon"><i class="fa-solid fa-money-check-dollar" aria-hidden="true"></i></span><div><h2>Monthly payroll</h2><p>View salary sheets shared with HR, including review status, salary breakdowns, and payment progress.</p><span>View salary sheets <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></div></a>
            </div>
            <p class="office-intro"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Salary preparation and payment recording are managed by Accounts. HR can view the salary sheets shared with this workspace.</p>
        <?php else: ?>
            <img src="img/logo.png?v=bmss-westridge" width="64" alt="">
            <p class="mt-4 text-sm text-bmjs-muted">Benchmark School System · Westridge Campus</p>
            <h1 class="mt-2 font-heading text-2xl font-bold"><?= htmlspecialchars($pageTitle) ?></h1>
            <p class="mt-2">Signed in as <?= htmlspecialchars($user['name']) ?>.</p>
            <?php if ($user['role'] === 'hr'): ?>
                <p class="mt-4"><a class="planner-button" href="hr-staff.php">Open staff profiles</a></p>
            <?php else: ?>
                <p class="mt-2 text-sm text-bmjs-muted">Modules for this role will appear here when available.</p>
            <?php endif; ?>
        <?php endif; ?>
    </main>
    <div id="footer-component"></div>
</div>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . '/components/components-loader.js') ?>"></script>
    <?php if ($isCurriculum): ?>
        <script src="components/curriculum-option-search.js?v=<?= filemtime(__DIR__ . '/components/curriculum-option-search.js') ?>"></script>
        <script src="components/curriculum-dashboard.js?v=<?= filemtime(__DIR__ . '/components/curriculum-dashboard.js') ?>"></script>
    <?php elseif ($isAdmissions): ?>
        <script src="components/admissions-dashboard.js?v=<?= filemtime(__DIR__ . '/components/admissions-dashboard.js') ?>"></script>
    <?php elseif ($isAccounts): ?>
        <script src="components/accounts-dashboard.js?v=<?=filemtime(__DIR__.'/components/accounts-dashboard.js')?>"></script>
    <?php endif; ?>
</body>
</html>
