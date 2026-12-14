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
    <header class="office-hero"><div><p>Accounts</p><h1>Fee Structures</h1><p>Create reusable structures and assign the right one to each student.</p></div><a href="accounts-reconciliation.php" class="planner-button">Apply fees to students</a></header>
    <?php require __DIR__.'/components/office-navigation.php'; ?>
    <p id="plan-status" role="status" aria-live="polite">Loading fee structures…</p>
    <section class="planner-panel" aria-label="Fee structure period"><div class="office-form-grid">
        <label>Academic year<select id="plan-year" disabled></select></label>
        <label>Effective / billing month<input id="plan-month" type="month" min="2000-01" max="2099-12" required disabled></label>
    </div><p class="office-note">Default fees and student assignments apply from this month onward. Monthly exceptions apply only to this month. Already generated bills keep their original amounts.</p></section>
    <div class="plan-tabs" role="tablist" aria-label="Fee management">
        <button id="plan-edit-tab" type="button" role="tab" aria-selected="true" aria-controls="plan-editor">Fee structures</button>
        <button id="plan-students-tab" type="button" role="tab" aria-selected="false" aria-controls="plan-students" tabindex="-1">Student assignments</button>
    </div>
    <section id="plan-editor" role="tabpanel" aria-labelledby="plan-edit-tab">
        <form id="plan-form" class="planner-panel">
            <div class="office-panel-heading"><h2>Fee structure</h2><button id="plan-new" class="planner-button planner-button-secondary" type="button" disabled>New structure</button></div>
            <label class="plan-label">Choose a structure<select id="plan-select" disabled><option value="">Create new structure</option></select></label>
            <p id="plan-source" class="plan-identity"></p>
            <div class="office-form-grid">
                <label class="plan-label">Structure ID<input id="plan-code" maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9_.\-]{0,39}" required placeholder="e.g. STD-2026" aria-describedby="plan-code-help" disabled><small id="plan-code-help">Unique across all structures. Use letters, numbers, hyphens, underscores, or periods.</small></label>
                <label class="plan-label">Structure name<input id="plan-name" maxlength="180" required placeholder="For example: Standard or Continuing students" disabled></label>
            </div>
            <fieldset id="plan-fields" disabled><div id="plan-components" class="structure-components"></div>
                <div class="structure-total"><div><span>Total of all components</span><p>The fee preview checks which charges are due or already charged.</p></div><output id="plan-total" aria-live="polite">PKR 0.00</output></div>
                <div class="structure-actions"><button id="plan-reset" class="planner-button planner-button-secondary" type="button" hidden>Remove monthly exception</button><button id="plan-save" class="planner-button" type="submit">Save fee structure</button></div>
            </fieldset><p class="office-note">Use 0 for charges that do not apply. Negative adjustments give a credit. Unpaid balances are carried forward from bills. The fine is added only after the deadline.</p>
        </form>
    </section>
    <section id="plan-students" role="tabpanel" aria-labelledby="plan-students-tab" hidden><div class="planner-panel">
        <div class="office-panel-heading"><div><h2>Assign fee structures</h2><p>Select one student or several. Students in the same class can use different structures.</p></div></div>
        <div class="plan-roster-filters">
            <label>Search students<input id="plan-search" type="search" placeholder="Name or admission number"></label>
            <label>Class<select id="plan-class"><option value="">All classes</option></select></label>
            <label>Section<select id="plan-section"><option value="">All sections</option></select></label>
            <label class="plan-unassigned"><input id="plan-unassigned" type="checkbox"> Only unassigned</label>
        </div>
        <div class="plan-assign-bar"><label>Structure to assign<select id="plan-target" disabled><option value="">Choose a fee structure</option></select></label><button id="plan-assign" class="planner-button" type="button" disabled>Assign to selected students</button></div>
        <p id="plan-selection" class="office-note" role="status"></p>
        <div class="student-details-table"><table><thead><tr><th><input id="plan-all" type="checkbox" aria-label="Select all visible students"></th><th>Student</th><th>Class / section</th><th>Assigned structure</th><th>Effective from</th><th>Fee arrangements</th></tr></thead><tbody id="plan-rows"></tbody></table></div>
        <p class="office-note">Unassigned students are skipped when fees are applied. No structure is chosen automatically from a student's admission year.</p>
    </div></section>
</main><div id="footer-component"></div></div>
<dialog id="plan-save-dialog" class="structure-save-dialog" aria-labelledby="plan-save-title" aria-describedby="plan-save-description">
    <div class="structure-save-body"><h2 id="plan-save-title">How should these fees apply?</h2><p id="plan-save-description"></p>
        <button id="plan-month-only" type="button" class="structure-save-choice" autofocus><strong>This month only</strong><span>Save a monthly exception for students assigned to this structure.</span></button>
        <button id="plan-update-default" type="button" class="structure-save-choice"><strong>Update the default</strong><span>Use these fees from the selected month onward. Earlier months, saved monthly exceptions, and later default changes are kept.</span></button>
        <form method="dialog"><button type="submit" class="planner-button planner-button-secondary">Cancel</button></form>
    </div>
</dialog>
<dialog id="fee-arrangements-dialog" aria-labelledby="fee-arrangements-title" style="width:min(720px,calc(100% - 24px))">
    <div class="structure-save-body"><h2 id="fee-arrangements-title">Student fee arrangements</h2><p id="fee-arrangements-context"></p>
        <p id="fee-arrangements-message" role="status"></p><div id="fee-arrangements-body"></div>
        <form method="dialog"><button class="planner-button planner-button-secondary">Close</button></form>
    </div>
</dialog>
<script src="components/components-loader.js?v=<?=filemtime(__DIR__.'/components/components-loader.js')?>"></script>
<script src="components/fee-arrangements.js?v=<?=filemtime(__DIR__.'/components/fee-arrangements.js')?>"></script>
<script src="components/fee-plans.js?v=<?=filemtime(__DIR__.'/components/fee-plans.js')?>"></script>
</body></html>

