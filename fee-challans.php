<?php
declare(strict_types=1);
require_once __DIR__ . '/app/page-guard.php';
$isAccounts = $user['role'] === 'accounts';
$isAdmissions = $user['role'] === 'admission_officer';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admission Fee Challans | Benchmark School System</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/planners.css?v=<?= filemtime(__DIR__ . '/assets/css/planners.css') ?>">
    <link rel="stylesheet" href="assets/css/student-details.css?v=<?= filemtime(__DIR__ . '/assets/css/student-details.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/school-office.css?v=<?=filemtime(__DIR__.'/assets/css/school-office.css')?>">
    <link rel="stylesheet" href="assets/css/office-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/office-workspace.css')?>">
<link rel="stylesheet" href="assets/css/accounts-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/accounts-workspace.css')?>">
<link rel="stylesheet" href="assets/css/admissions-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/admissions-workspace.css')?>">
</head>
<body class="portal-workspace office-workspace<?= $isAccounts ? ' accounts-ui' : ($isAdmissions ? ' admissions-ui' : '') ?>" data-portal-role="<?= $isAccounts || $isAdmissions ? 'campus' : 'admin' ?>" data-fee-role="<?= htmlspecialchars($user['role']) ?>">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <main class="planner-main">
            <header class="planner-heading">
                <div class="planner-heading-icon"><i class="fa-solid fa-receipt" aria-hidden="true"></i></div>
                <div>
                    <p class="text-sm font-semibold text-bmjs-muted"><?= $isAccounts ? 'Accounts' : 'Admissions' ?></p>
                    <h1 class="font-heading text-3xl font-bold">Admission Fee Challans</h1>
                    <p class="mt-1 text-sm text-bmjs-muted"><?= $isAccounts ? 'Issue requested challans and verify payments.' : 'Track requests, issued challans, and fee clearance.' ?></p>
                </div>
                <?php if (!$isAccounts): ?><a class="planner-button planner-button-secondary" href="admin-students.php">Open student records</a><?php endif; ?>
            </header>
            <?php require __DIR__.'/components/office-navigation.php'; ?>
            <section class="planner-panel" aria-labelledby="fee-queue-title">
                <div class="office-panel-heading"><div><h2 id="fee-queue-title">Challan queue</h2><p>Find a challan to review its balance and payment history.</p></div>
                <button id="fee-export" class="planner-button planner-button-secondary" type="button"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Export CSV</button></div>
                <form id="fee-search-form" class="office-search-bar">
                    <label class="block text-sm font-semibold">Status
                        <select id="fee-filter" class="mt-1 block rounded-xl border border-gray-200 bg-white px-3 py-2 font-normal">
                            <option value="">All statuses</option><option value="awaiting_accounts">Awaiting Accounts</option>
                            <option value="outstanding">Outstanding</option><option value="paid">Paid</option>
                            <option value="ready">Ready to enroll</option>
                        </select>
                    </label>
                    <label class="block text-sm font-semibold">Search
                        <input id="fee-search" type="search" maxlength="100" placeholder="Student or challan number" class="mt-1 block w-full rounded-xl border border-gray-200 px-3 py-2 font-normal">
                    </label>
                    <button class="planner-button planner-button-secondary" type="submit">Search</button>
                </form>
                <p id="fee-status" class="mt-3 text-sm text-bmjs-muted" role="status">Loading challans…</p>
                <div class="student-details-table">
                    <table><thead><tr><th scope="col">Student</th><th scope="col">Class and year</th><th scope="col">Challan</th><th scope="col">Status</th><th scope="col">Balance</th><th scope="col">Action</th></tr></thead><tbody id="fee-rows"></tbody></table>
                </div>
            </section>
        </main>
        <div id="footer-component"></div>
    </div>
    <dialog id="fee-dialog" class="student-details-dialog" aria-labelledby="fee-dialog-title">
        <header class="student-details-header">
            <div><h2 id="fee-dialog-title" class="font-heading text-xl font-bold">Challan details</h2><p id="fee-dialog-subtitle" class="text-sm text-bmjs-muted"></p></div>
            <form method="dialog"><button class="planner-button planner-button-secondary" autofocus>Close</button></form>
        </header>
        <div class="student-details-body">
            <p id="fee-dialog-message" class="text-sm" role="status"></p>
            <div id="fee-dialog-content"></div>
        </div>
    </dialog>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . '/components/components-loader.js') ?>"></script>
    <script src="components/fee-challans-common.js?v=<?= filemtime(__DIR__ . '/components/fee-challans-common.js') ?>"></script>
    <script src="components/payment-evidence.js?v=<?=filemtime(__DIR__.'/components/payment-evidence.js')?>"></script>
    <script src="components/csv-download.js?v=<?=filemtime(__DIR__.'/components/csv-download.js')?>"></script>
    <script src="components/fee-challans.js?v=<?= filemtime(__DIR__ . '/components/fee-challans.js') ?>"></script>
</body>
</html>
