<?php
declare(strict_types=1);
require_once __DIR__ . '/app/page-guard.php';
$views = ['register'=>'Monthly Fee Vouchers','rates'=>'Fee Rates & Schedule'];
$requested = $_GET['view'] ?? 'register';
if (in_array($requested, ['template','print'], true)) { http_response_code(410); exit('Voucher printing and templates have been removed. Use the register CSV export.'); }
$view = is_string($requested) && isset($views[$requested]) ? $requested : 'register';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= $views[$view] ?> | Benchmark School System</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/planners.css?v=<?=filemtime(__DIR__.'/assets/css/planners.css')?>">
    <link rel="stylesheet" href="assets/css/student-details.css?v=<?=filemtime(__DIR__.'/assets/css/student-details.css')?>">
    <link rel="stylesheet" href="assets/css/school-office.css?v=<?=filemtime(__DIR__.'/assets/css/school-office.css')?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="portal-workspace" data-portal-role="campus" data-accounts-view="<?= $view ?>">
<div id="sidebar-component"></div><div class="main-wrapper">
<main class="planner-main">
    <header class="office-hero"><div><p>Accounts</p><h1><?= $views[$view] ?></h1><p><?= [
        'register'=>'Generate monthly vouchers and reconcile payments.',
        'rates'=>'Set class and section fees and decide when monthly batches are created.'
    ][$view] ?></p></div>
    <?php if ($view === 'register'): ?><a class="planner-button" href="accounts-vouchers.php?view=rates">Fee rates &amp; schedule</a><?php endif; ?></header>
    <p id="voucher-status" class="my-3 text-sm text-bmjs-muted" role="status"></p>
    <?php if ($view === 'register'): ?>
        <section class="planner-panel" aria-labelledby="batch-title">
            <h2 id="batch-title" class="font-heading text-xl font-bold">Monthly batch</h2>
            <form id="voucher-batch" class="office-filters">
                <label>Fee month<input id="voucher-month" type="month" value="<?= date('Y-m') ?>" required></label>
                <div class="flex flex-wrap items-end gap-2"><button id="voucher-generate" class="planner-button" type="submit">Generate missing vouchers</button></div>
            </form>
            <p class="office-note">Generation uses the active roster and saved rates. Existing vouchers are preserved.</p>
            <div id="voucher-metrics" class="office-metrics" aria-label="Monthly voucher summary"></div>
        </section>
        <section class="planner-panel" aria-labelledby="register-title">
            <h2 id="register-title" class="font-heading text-xl font-bold">Voucher register</h2>
            <div class="office-filters">
                <label>Search<input id="voucher-search" type="search" placeholder="Student, admission number, or voucher"></label>
                <button id="voucher-export" class="planner-button" type="button">Export CSV</button>
                <label>Payment status<select id="voucher-filter"><option value="">All statuses</option><option>Issued</option><option>Partially paid</option><option>Paid</option><option>Overdue</option></select></label>
            </div>
            <div class="student-details-table"><table><thead><tr><th scope="col">Student</th><th scope="col">Voucher</th><th scope="col">Due</th><th scope="col">Status</th><th scope="col">Total</th><th scope="col">Balance</th><th scope="col">Action</th></tr></thead><tbody id="voucher-rows"></tbody></table></div>
            <p id="voucher-empty" class="office-note"></p>
        </section>
        <dialog id="voucher-dialog" class="student-details-dialog office-dialog" aria-labelledby="voucher-title">
            <header class="student-details-header"><div><h2 id="voucher-title" class="font-heading text-xl font-bold">Monthly voucher</h2><p id="voucher-subtitle" class="text-sm text-bmjs-muted"></p></div><form method="dialog"><button class="planner-button planner-button-secondary">Close</button></form></header>
            <div class="student-details-body"><p id="voucher-message" role="status" class="text-sm"></p><div id="voucher-detail"></div></div>
        </dialog>
    <?php elseif ($view === 'rates'): ?>
        <section class="planner-panel"><h2 class="font-heading text-xl font-bold">Monthly schedule</h2><form id="voucher-settings" class="planner-form">
            <div class="office-form-grid">
                <label>Due day of the month<input name="due_day" type="number" min="1" max="28" required value="9"></label>
                <label>Annual charges month<select name="annual_charge_month"><option value="">Do not add automatically</option>
                    <?php for ($i=1;$i<=12;$i++): ?><option value="<?= $i ?>"><?= date('F', mktime(12,0,0,$i,1,2020)) ?></option><?php endfor; ?>
                </select></label>
            </div>
            <label class="flex items-center gap-2 text-sm font-semibold"><input name="auto_generate" type="checkbox"> Generate next month’s vouchers at month end</label>
            <button class="planner-button" type="submit">Save schedule</button>
        </form></section>
        <section class="planner-panel"><h2 class="font-heading text-xl font-bold">Class and section rates</h2><p id="voucher-rate-year" class="office-note"></p>
            <form id="voucher-rate" class="planner-form">
                <div class="office-form-grid"><label>Class<select name="class_id" required></select></label><label>Section<select name="section_id"><option value="">All sections (class default)</option></select></label>
                    <?php foreach (['tuition'=>'Monthly tuition','annual'=>'Annual resource charge','ict'=>'ICT fee','lms'=>'LMS charges','admission'=>'First admission fee','security'=>'Refundable security'] as $key=>$label): ?>
                    <label><?= $label ?> (PKR)<input name="<?= $key ?>" type="number" min="0" max="9999999.99" step=".01"></label>
                    <?php endforeach; ?>
                </div><p class="office-note">Section rates override tuition, annual, admission and security fees for that section. ICT and LMS use class rates.</p><button class="planner-button" type="submit">Save rate</button>
            </form>
            <div class="student-details-table"><table><thead><tr><th scope="col">Class / section</th><th scope="col">Tuition</th><th scope="col">Annual</th><th scope="col">ICT</th><th scope="col">LMS</th><th scope="col">Admission</th><th scope="col">Security</th></tr></thead><tbody id="voucher-rate-rows"></tbody></table></div>
        </section>
    <?php endif; ?>
</main>
<div id="footer-component"></div></div><script src="components/components-loader.js?v=<?=filemtime(__DIR__.'/components/components-loader.js')?>"></script>
<script src="components/payment-evidence.js?v=<?=filemtime(__DIR__.'/components/payment-evidence.js')?>"></script>
<script src="components/csv-download.js?v=<?=filemtime(__DIR__.'/components/csv-download.js')?>"></script>
<script src="components/accounts-vouchers.js?v=<?=filemtime(__DIR__.'/components/accounts-vouchers.js')?>"></script>
</body></html>
