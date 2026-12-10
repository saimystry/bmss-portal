<?php
declare(strict_types=1);
require_once __DIR__.'/app/page-guard.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Fee Structure | Benchmark School System</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/planners.css?v=<?=filemtime(__DIR__.'/assets/css/planners.css')?>">
    <link rel="stylesheet" href="assets/css/school-office.css?v=<?=filemtime(__DIR__.'/assets/css/school-office.css')?>">
    <link rel="stylesheet" href="assets/css/office-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/office-workspace.css')?>">
    <link rel="stylesheet" href="assets/css/fee-structure.css?v=<?=filemtime(__DIR__.'/assets/css/fee-structure.css')?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="assets/css/accounts-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/accounts-workspace.css')?>">
</head>
<body class="portal-workspace office-workspace accounts-ui" data-portal-role="campus">
<div id="sidebar-component"></div><div class="main-wrapper"><main class="planner-main">
    <header class="office-hero"><div><p>Accounts</p><h1>Fee Structure</h1><p>Set every fee component by month, class, and section.</p></div><a href="accounts-reconciliation.php" class="planner-button">Apply fees to students</a></header>
    <?php require __DIR__.'/components/office-navigation.php'; ?>
    <p id="structure-status" role="status" aria-live="polite">Loading fee structures…</p>
    <section class="planner-panel" aria-labelledby="structure-scope-title">
        <div class="office-panel-heading"><div><h2 id="structure-scope-title">Choose a month, class, and section</h2><p>Defaults carry forward automatically. Monthly exceptions apply only to the selected month.</p></div></div>
        <div class="structure-selectors">
            <label>Academic year<select id="structure-year" disabled></select></label>
            <label>Billing month<input id="structure-month" type="month" min="2000-01" max="2099-12" required disabled></label>
            <label>Class<select id="structure-class" disabled></select></label>
            <label>Section<select id="structure-section" disabled><option value="">All sections · class default</option></select></label>
        </div>
    </section>
    <form id="structure-form" class="planner-panel" aria-labelledby="structure-title">
        <div class="office-panel-heading"><div><h2 id="structure-title">Fee components</h2><p id="structure-source">Choose a class to edit its fees.</p></div><span id="structure-mode" class="office-badge">Class default</span></div>
        <p class="office-note">Enter amounts in PKR. Use 0 for charges that do not apply. A negative adjustment gives a credit.</p>
        <fieldset id="structure-fields" disabled>
            <div id="structure-components" class="structure-components"></div>
            <div class="structure-total"><div><span>Total of all components</span><p>This is the sum of the structure, not a monthly bill.</p></div><output id="structure-total" aria-live="polite">PKR 0.00</output></div>
            <div class="structure-actions"><button id="structure-reset" class="planner-button planner-button-secondary" type="button" hidden>Remove monthly exception</button><button id="structure-save" class="planner-button" type="submit">Save fee structure</button></div>
        </fieldset>
        <p class="office-note">When you save, choose whether to update the default or change this month only. Saving a structure does not charge students or generate vouchers.</p>
    </form>
    <section class="planner-panel" aria-labelledby="structure-sections-title"><div class="office-panel-heading"><div><h2 id="structure-sections-title">Section overview</h2><p>Review which sections use the class default and which have their own fees.</p></div></div><div id="structure-overview" class="structure-overview"></div></section>
</main><div id="footer-component"></div></div>
<dialog id="structure-save-dialog" class="structure-save-dialog" aria-labelledby="structure-save-title" aria-describedby="structure-save-description">
    <div class="structure-save-body"><h2 id="structure-save-title">How should these fees apply?</h2><p id="structure-save-description"></p>
        <button id="structure-month-only" type="button" class="structure-save-choice" autofocus><strong>This month only</strong><span>Save an exception for this month. Future months keep using the default.</span></button>
        <button id="structure-update-default" type="button" class="structure-save-choice"><strong>Update the default</strong><span>Use these fees from the selected month onward. Earlier months, saved monthly exceptions, and later default changes are kept.</span></button>
        <form method="dialog"><button type="submit" class="planner-button planner-button-secondary">Cancel</button></form>
    </div>
</dialog>
<script src="components/components-loader.js?v=<?=filemtime(__DIR__.'/components/components-loader.js')?>"></script>
<script src="components/fee-structure.js?v=<?=filemtime(__DIR__.'/components/fee-structure.js')?>"></script>
</body></html>

