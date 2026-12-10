<?php
declare(strict_types=1);
require_once __DIR__ . '/app/page-guard.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Applications | Benchmark School System</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/planners.css?v=<?=filemtime(__DIR__.'/assets/css/planners.css')?>">
    <link rel="stylesheet" href="assets/css/student-details.css?v=<?=filemtime(__DIR__.'/assets/css/student-details.css')?>">
    <link rel="stylesheet" href="assets/css/school-office.css?v=<?=filemtime(__DIR__.'/assets/css/school-office.css')?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/office-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/office-workspace.css')?>">
</head>
<body class="portal-workspace office-workspace" data-portal-role="campus">
<div id="sidebar-component"></div><div class="main-wrapper"><main class="planner-main">
    <header class="office-hero"><div><p>Admissions</p><h1>Applications</h1><p>Review applicants, verify documents and coordinate the first challan.</p></div><button id="app-new" class="planner-button" type="button">New application</button></header>
    <?php require __DIR__.'/components/office-navigation.php'; ?>
    <div id="app-metrics" class="office-metrics" aria-label="Application pipeline"></div>
    <section class="planner-panel" aria-labelledby="app-list-title">
        <h2 id="app-list-title" class="font-heading text-xl font-bold">Application register</h2>
        <div class="office-filters">
            <label>Search applications<input id="app-search" type="search" placeholder="Name, application number, or contact"></label>
            <label>Status<select id="app-filter"><option value="">All statuses</option></select></label>
        </div>
        <p id="app-list-status" role="status" class="text-sm text-bmjs-muted">Loading applications…</p>
        <div class="student-details-table"><table><thead><tr><th scope="col">Applicant</th><th scope="col">Class and year</th><th scope="col">Status</th><th scope="col">Required documents</th><th scope="col">First challan</th><th scope="col">Action</th></tr></thead><tbody id="app-rows"></tbody></table></div>
    </section>
</main><div id="footer-component"></div></div>
<dialog id="app-dialog" class="student-details-dialog office-dialog" aria-labelledby="app-title">
    <header class="student-details-header"><div><h2 id="app-title" class="font-heading text-xl font-bold">New application</h2><p id="app-subtitle" class="text-sm text-bmjs-muted"></p></div><form method="dialog"><button class="planner-button planner-button-secondary">Close</button></form></header>
    <nav class="student-details-nav" aria-label="Application sections"><button type="button" data-app-tab="intake">Applicant</button><button type="button" data-app-tab="documents">Documents</button><button type="button" data-app-tab="handoff">Fees and enrollment</button></nav>
    <div class="student-details-body">
        <p id="app-message" role="status" class="mb-3 text-sm"></p>
        <form id="app-form">
            <section id="app-intake">
                <div class="office-form-grid">
                    <?php foreach (['full_name'=>['Student name','text',180],'contact_name'=>['Primary contact','text',180],'contact_phone'=>['Contact phone','tel',40],'date_of_birth'=>['Date of birth','date',null],'gender'=>['Gender','text',30],'phone'=>['Student phone','tel',40]] as $key=>[$label,$type,$max]): ?>
                    <label><?= $label ?><input name="<?= $key ?>" type="<?= $type ?>" <?= $max ? "maxlength=\"$max\"" : '' ?> <?= $key==='full_name'?'required':'' ?>></label>
                    <?php endforeach; ?>
                    <label>Placement<select name="section_id"><option value="">Select later</option></select></label>
                    <label>Application status<select name="status"></select></label>
                </div>
                <details class="office-block"><summary>Family and emergency contacts</summary><div class="office-form-grid">
                    <?php foreach ([
                        'father_name'=>['Father’s name','text',180],'father_phone'=>['Father’s phone','tel',40],
                        'father_occupation'=>['Father’s occupation','text',150],'father_email'=>['Father’s email','email',254],
                        'mother_name'=>['Mother’s name','text',180],'mother_phone'=>['Mother’s phone','tel',40],
                        'mother_occupation'=>['Mother’s occupation','text',150],'mother_email'=>['Mother’s email','email',254],
                        'home_address'=>['Home address','text',300],'emergency_name'=>['Emergency contact','text',180],
                        'emergency_relationship'=>['Relationship','text',80],'emergency_phone'=>['Emergency phone','tel',40],
                    ] as $key=>[$label,$type,$max]): ?>
                    <label><?= $label ?><input name="<?= $key ?>" type="<?= $type ?>" maxlength="<?= $max ?>" data-family></label>
                    <?php endforeach; ?>
                </div></details>
                <fieldset class="office-block"><legend>Registration</legend><div class="office-form-grid">
                    <label>Collection method<select name="registration_method"><option value="">Not recorded</option><option value="office">Received at school</option><option value="bank_transfer">Bank transfer</option><option value="on_challan">Include on first challan</option></select></label>
                    <label>Total registration fee (PKR)<input name="registration_amount" type="number" min=".01" max="9999999.99" step=".01"></label>
                    <label>Amount collected (PKR)<input name="registration_collected" type="number" min=".01" max="9999999.99" step=".01"></label>
                    <label>Receipt or transfer reference<input name="registration_reference" maxlength="100"></label>
                </div><p id="app-registration-balance" class="office-note" role="status"></p></fieldset>
            </section>
            <section id="app-documents" hidden>
                <p class="mb-2 text-sm text-bmjs-muted">Mark the documents required for this applicant and record which have been verified.</p>
                <div id="app-checklist"></div>
                <button id="app-add-doc" type="button" class="planner-button planner-button-secondary mt-2">Add checklist item</button>
            </section>
            <div id="app-save-row" class="mt-4 flex justify-end"><button id="app-save" class="planner-button" type="submit">Save application</button></div>
        </form>
        <section id="app-handoff" hidden></section>
    </div>
</dialog>
<script src="components/components-loader.js?v=<?= filemtime(__DIR__.'/components/components-loader.js') ?>"></script>
<script src="components/fee-challans-common.js?v=<?= filemtime(__DIR__.'/components/fee-challans-common.js') ?>"></script>
<script src="components/admission-applications.js?v=<?= filemtime(__DIR__.'/components/admission-applications.js') ?>"></script>
</body></html>
