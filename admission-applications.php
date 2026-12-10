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
<link rel="stylesheet" href="assets/css/accounts-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/accounts-workspace.css')?>">
<link rel="stylesheet" href="assets/css/admissions-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/admissions-workspace.css')?>">
</head>
<body class="portal-workspace office-workspace admissions-ui" data-portal-role="campus">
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
        <div class="student-details-table"><table><thead><tr><th scope="col">Applicant</th><th scope="col">Visit / contact</th><th scope="col">Expected placement</th><th scope="col">Admission test</th><th scope="col">Status</th><th scope="col">Required documents</th><th scope="col">First challan</th><th scope="col">Action</th></tr></thead><tbody id="app-rows"></tbody></table></div>
    </section>
</main><div id="footer-component"></div></div>
<dialog id="app-dialog" class="student-details-dialog office-dialog" aria-labelledby="app-title">
    <header class="student-details-header"><div><h2 id="app-title" class="font-heading text-xl font-bold">New application</h2><p id="app-subtitle" class="text-sm text-bmjs-muted"></p></div><form method="dialog"><button class="planner-button planner-button-secondary">Close</button></form></header>
    <nav class="student-details-nav" aria-label="Application sections"><button type="button" data-app-tab="intake">Applicant</button><button type="button" data-app-tab="documents">Documents</button><button type="button" data-app-tab="handoff">Fees and enrollment</button></nav>
    <div class="student-details-body">
        <p id="app-message" role="status" class="mb-3 text-sm"></p>
        <form id="app-form">
            <section id="app-intake">
<fieldset class="admissions-form-section"><legend>Student details</legend><p class="admissions-section-help">Basic information about the child.</p><div class="office-form-grid">
<label>Student name<input name="full_name" maxlength="180" required></label>
<label>Gender<select name="gender"><option value="">Select</option><option value="Male">Male</option><option value="Female">Female</option></select></label>
<label>Date of birth (if known)<input name="date_of_birth" type="date"></label>
<label>Age at visit (years)<input name="age_at_visit" type="number" min="0" max="25" step="0.1" placeholder="For example, 6.5"><small id="app-age-help" class="office-note">Calculated from date of birth, or enter an approximate age.</small></label>
<label>Previous school<input name="previous_school" maxlength="180" placeholder="Leave blank if first school"></label>
<label>Student phone (optional)<input name="phone" type="tel" maxlength="40"></label>
</div><div class="admissions-address"><label>Residence / address<input name="residence" maxlength="300"></label></div></fieldset><fieldset class="admissions-form-section"><legend>Initial family details</legend><p class="admissions-section-help">Parent availability and the main person handling this application.</p><div class="admissions-parent-status-row"><div class="office-form-grid">
<label>Father’s status<select name="father_status"><option value="alive">Alive / available</option><option value="deceased">Deceased</option><option value="absent">Missing / absent</option><option value="unknown">Unknown</option></select></label>
<label>Mother’s status<select name="mother_status"><option value="alive">Alive / available</option><option value="deceased">Deceased</option><option value="absent">Missing / absent</option><option value="unknown">Unknown</option></select></label>
</div></div><div class="office-form-grid">
<label>Primary contact<select name="contact_type" required><option value="father">Father</option><option value="mother">Mother</option><option value="legal_guardian">Legal guardian</option></select></label>
<label><span id="app-contact-name-label">Father’s name</span><input name="contact_name" maxlength="180" required></label>
<label>Contact phone<input name="contact_phone" type="tel" maxlength="40" required></label>
<label hidden id="app-contact-relation">Guardian’s relationship to child<input name="contact_relationship" maxlength="80" placeholder="For example, maternal uncle"></label>
</div><p id="app-parent-status-note" class="office-note" role="status" hidden></p></fieldset><fieldset class="admissions-form-section"><legend>Visit and placement</legend><p class="admissions-section-help">When the family visited and the placement being considered.</p><div class="office-form-grid">
<label>Date of visit<input name="visited_on" type="date" required></label>
<label>Application status<select name="status"></select></label>
<label>Expected placement<select name="section_id"><option value="">Select later</option></select></label>
</div></fieldset><fieldset class="office-block"><legend>Admission test</legend><div class="office-form-grid">
                    <label>Test date<input name="test_on" type="date"></label>
                    <label>Test time<input name="test_time" type="time"></label>
                    <label>Test status<select name="test_status"><option value="awaiting">Awaiting</option><option value="done">Done</option></select></label>
                    <label>Test result<select name="test_result"><option value="awaiting">Awaiting</option><option value="passed">Passed</option><option value="failed">Failed</option></select></label>
                    <label class="admissions-full-width">Notes<textarea name="intake_notes" maxlength="2000" rows="2" placeholder="Visit notes or test observations"></textarea></label>
                </div></fieldset><details class="admissions-family-details"><summary>Detailed family contacts <span>Parent and guardian information</span></summary>
<?php foreach ([
 'father'=>['Father’s details',['father_name'=>['Name','text',180],'father_phone'=>['Phone','tel',40],'father_occupation'=>['Occupation','text',150],'father_email'=>['Email','email',254]]],
 'mother'=>['Mother’s details',['mother_name'=>['Name','text',180],'mother_phone'=>['Phone','tel',40],'mother_occupation'=>['Occupation','text',150],'mother_email'=>['Email','email',254]]],
 'guardian'=>['Guardian’s details',['guardian_name'=>['Name','text',180],'guardian_phone'=>['Phone','tel',40],'guardian_relationship'=>['Relationship to child','text',80],'guardian_cnic'=>['CNIC','text',15]]],
] as $group=>[$heading,$fields]): ?>
<fieldset class="admissions-family-group" data-family-group="<?= $group ?>"><legend><?= $heading ?></legend><div class="office-form-grid">
<?php foreach ($fields as $key=>[$label,$type,$max]): ?>
<label><?= $label ?><input name="<?= $key ?>" type="<?= $type ?>" maxlength="<?= $max ?>" data-family></label>
<?php endforeach; ?>
</div></fieldset>
<?php endforeach; ?>
</details><fieldset class="admissions-form-section"><legend>Emergency contact</legend><p class="admissions-section-help">A separate person to contact in an emergency.</p><div class="office-form-grid"><label>Name<input name="emergency_name_1" maxlength="180" data-family></label><label>Relationship to child<input name="emergency_relationship_1" maxlength="80" data-family></label><label>Phone<input name="emergency_phone_1" type="tel" maxlength="40" data-family></label></div></fieldset><fieldset class="office-block"><legend>Registration</legend><div class="office-form-grid">
                    <label>Collection method<select name="registration_method"><option value="">Not recorded</option><option value="office">Received at school (Cash)</option><option value="bank_transfer">Bank transfer</option><option value="on_challan">Include on first challan</option></select></label>
                    <label>Total registration fee (PKR)<input name="registration_amount" type="number" min=".01" max="9999999.99" step=".01"></label>
                    <label>Amount deposited (PKR)<input name="registration_collected" type="number" min=".01" max="9999999.99" step=".01"></label>
                    <label>Receipt or transfer reference<input name="registration_reference" maxlength="100"></label>
                </div><p id="app-registration-balance" class="office-note" role="status"></p>
                <div id="app-proof-area" class="admissions-registration-proof" hidden tabindex="0" role="group" aria-label="Registration payment proof. Paste a screenshot with Control V.">
                    <div class="admissions-proof-heading"><label for="app-proof-file">Registration payment proof</label><span id="app-proof-rule"></span></div>
                    <input id="app-proof-file" type="file" accept="image/jpeg,image/png,application/pdf">
                    <p class="office-note">Choose a JPG, PNG or PDF up to 3 MB, or paste a screenshot with Ctrl + V.</p>
                    <p id="app-proof-status" role="status"></p>
                    <div id="app-proof-preview" hidden></div>
                    <div class="admissions-proof-actions"><button id="app-proof-remove" type="button" class="planner-button planner-button-secondary" hidden>Remove selected proof</button><a id="app-proof-saved" class="planner-button planner-button-secondary" target="_blank" rel="noopener" hidden>View saved proof</a><button id="app-proof-save" type="button" class="planner-button" hidden>Save proof</button></div>
                </div></fieldset>
            </section>
            <section id="app-documents" hidden>
                <div class="admissions-doc-heading"><div><h3>Document checklist</h3><p>Track collection and verification of admission documents.</p></div><span id="app-doc-progress" role="status"></span></div>
                <div class="admissions-doc-columns" aria-hidden="true"><span>Document</span><span>Collection status</span><span>Required</span><span></span></div>
                <div id="app-checklist" class="admissions-checklist"></div>
                <div class="admissions-doc-footer"><button id="app-add-doc" type="button" class="planner-button planner-button-secondary">+ Add document</button><p>Received documents still need verification.</p></div>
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
