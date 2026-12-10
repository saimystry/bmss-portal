<?php
declare(strict_types=1);
require_once __DIR__ . '/app/page-guard.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Reconcile Payments | Benchmark School System</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge"><link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/planners.css?v=<?=filemtime(__DIR__.'/assets/css/planners.css')?>">
    <link rel="stylesheet" href="assets/css/student-details.css?v=<?=filemtime(__DIR__.'/assets/css/student-details.css')?>">
    <link rel="stylesheet" href="assets/css/school-office.css?v=<?=filemtime(__DIR__.'/assets/css/school-office.css')?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/office-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/office-workspace.css')?>">
</head>
<body class="portal-workspace office-workspace" data-portal-role="campus">
<div id="sidebar-component"></div><div class="main-wrapper"><main class="planner-main">
    <header class="office-hero"><div><p>Accounts</p><h1>Reconcile Payments</h1><p>Match 1Bill statement entries to issued vouchers, then verify the matches you reviewed.</p></div>
        <button id="reconcile-template" class="planner-button" type="button"><i class="fa-solid fa-download" aria-hidden="true"></i> CSV template</button>
    </header>
    <?php require __DIR__.'/components/office-navigation.php'; ?>
    <section class="planner-panel" aria-labelledby="upload-title">
        <h2 id="upload-title" class="font-heading text-xl font-bold">Upload statement CSV</h2>
        <form id="reconcile-form" class="planner-form">
            <label for="reconcile-file" class="text-sm font-semibold">1Bill payment statement</label>
            <input id="reconcile-file" type="file" accept=".csv,text/csv" aria-describedby="reconcile-help" required>
            <p id="reconcile-help" class="text-sm text-bmjs-muted">Use the CSV template to map the transaction reference, payment date, amount, and either the BMSS voucher number or 1Bill invoice number. Up to 500 payments per file.</p>
            <button id="reconcile-preview" type="submit" class="planner-button">Preview matches</button>
        </form>
        <p id="reconcile-status" class="mt-3 text-sm text-bmjs-muted" role="status"></p>
    </section>
    <section id="reconcile-review" class="planner-panel" aria-labelledby="review-title" hidden>
        <h2 id="review-title" class="font-heading text-xl font-bold">Review statement matches</h2>
        <div class="office-filters">
            <label><input id="reconcile-all" type="checkbox"> Select all matches</label>
            <label><input id="reconcile-exceptions" type="checkbox"> Show only exceptions</label>
        </div>
        <div class="student-details-table"><table><thead><tr><th scope="col">Verify</th><th scope="col">Reference</th><th scope="col">Paid on</th><th scope="col">Amount</th><th scope="col">Student and voucher</th><th scope="col">Match status</th></tr></thead><tbody id="reconcile-rows"></tbody></table></div>
        <div class="flex flex-wrap items-center gap-3">
            <button id="reconcile-confirm" type="button" class="planner-button" disabled>Post verified payments</button>
            <p id="reconcile-selection" class="text-sm text-bmjs-muted" aria-live="polite"></p>
        </div>
        <p id="reconcile-result" class="mt-3 text-sm text-bmjs-muted" role="status"></p>
        <ul id="reconcile-skipped" class="mt-2 text-sm"></ul>
    </section>
</main><div id="footer-component"></div></div>
<script src="components/components-loader.js?v=<?=filemtime(__DIR__.'/components/components-loader.js')?>"></script>
<script src="components/accounts-reconciliation.js?v=<?=filemtime(__DIR__.'/components/accounts-reconciliation.js')?>"></script>
</body></html>
