<?php
declare(strict_types=1);
require_once __DIR__ . '/app/page-guard.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Student Fee Register | Benchmark School System</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge"><link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/planners.css?v=<?=filemtime(__DIR__.'/assets/css/planners.css')?>">
    <link rel="stylesheet" href="assets/css/student-details.css?v=<?=filemtime(__DIR__.'/assets/css/student-details.css')?>">
    <link rel="stylesheet" href="assets/css/school-office.css?v=<?=filemtime(__DIR__.'/assets/css/school-office.css')?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/office-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/office-workspace.css')?>">
<link rel="stylesheet" href="assets/css/accounts-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/accounts-workspace.css')?>">
</head>
<body class="portal-workspace office-workspace accounts-ui" data-portal-role="campus">
<div id="sidebar-component"></div><div class="main-wrapper"><main class="planner-main">
    <header class="office-hero"><div><p>Accounts</p><h1>Student Fee Register</h1><p>Apply monthly fees and record payments against each student's balance.</p></div></header>
    <?php require __DIR__.'/components/office-navigation.php'; ?>
    <p id="register-error" role="alert" class="text-red-700"></p>
    <p id="register-message" role="status" class="text-sm"></p>
    <div id="register-metrics" class="accounts-stat-grid" aria-label="Register totals"></div>
    <section class="planner-panel fee-control-panel" aria-label="Fee register filters">
        <form id="register-filter">
          <div class="fee-scope-fields">
            <label>Academic year<select id="register-year" required></select></label>
            <label>Month<input id="register-month" type="month" required></label>
            <label>Class<select id="register-class"><option value="">All classes</option></select></label>
            <label>Section<select id="register-section"><option value="">All sections</option></select></label>
          </div>
          <div class="fee-table-toolbar">
            <label class="fee-student-search">Find student<input id="register-search" type="search" placeholder="Search by name or admission number"></label>
            <label>Payment status<select id="register-status"><option value="">All statuses</option><option value="not_applied">Fees not applied</option><option value="unpaid">Unpaid</option><option value="partial">Partially paid</option><option value="paid">Paid</option></select></label>
            <button class="planner-button planner-button-secondary" type="submit"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i> Refresh</button>
          </div>
        </form>
        <div class="fee-apply-bar">
            <label>New charges due on<input id="register-due" type="date" required></label>
            <button id="register-apply" type="button" class="planner-button">Preview &amp; apply fees <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
            <a class="fee-structure-link" href="fee-structure.php">Manage fee structures <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
        </div>
        <p class="fee-policy-note">Unpaid balances carry forward automatically. New bills use the assigned structure’s late fee after the deadline. Older bills retain their original late fee policy.</p>
    </section>
    <section class="planner-panel">
        <p id="register-summary" role="status"></p>
        <div class="student-details-table"><table aria-label="Student balances in PKR"><thead><tr><th>Student</th><th>Charges</th><th>Previous due</th><th>Month paid</th><th>Outstanding</th><th>Status</th><th>Actions</th></tr></thead><tbody id="register-rows"></tbody></table></div>
    </section>
    <dialog id="register-dialog" aria-labelledby="register-dialog-title" style="width:min(760px,calc(100% - 24px));max-height:90vh;border:0;border-radius:16px;padding:24px">
        <h2 id="register-dialog-title" class="font-heading text-xl font-bold"></h2>
        <div id="register-dialog-body" class="mt-4"></div>
        <p id="register-dialog-error" role="alert" class="text-red-700 mt-3"></p>
        <div class="flex gap-3 mt-4"><button id="register-dialog-cancel" class="planner-button planner-button-secondary" type="button">Close</button><button id="register-dialog-confirm" class="planner-button" type="button">Confirm</button></div>
    </dialog>
</main><div id="footer-component"></div></div>
<script src="components/components-loader.js?v=<?=filemtime(__DIR__.'/components/components-loader.js')?>"></script>
<script src="components/student-fee-register.js?v=<?=filemtime(__DIR__.'/components/student-fee-register.js')?>"></script>
</body></html>


