<?php
declare(strict_types=1);
require_once __DIR__ . '/app/page-guard.php';
$accounts = $user['role'] === 'accounts';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Staff Payroll | Benchmark School System</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge"><link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/planners.css?v=<?=filemtime(__DIR__.'/assets/css/planners.css')?>">
    <link rel="stylesheet" href="assets/css/student-details.css?v=<?=filemtime(__DIR__.'/assets/css/student-details.css')?>">
    <link rel="stylesheet" href="assets/css/school-office.css?v=<?=filemtime(__DIR__.'/assets/css/school-office.css')?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/office-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/office-workspace.css')?>">
<link rel="stylesheet" href="assets/css/accounts-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/accounts-workspace.css')?>">
</head>
<body class="portal-workspace office-workspace<?= $accounts ? ' accounts-ui' : '' ?>" data-portal-role="campus" data-payroll-role="<?=htmlspecialchars($user['role'])?>" data-payroll-user="<?=(int)$user['id']?>">
<div id="sidebar-component"></div><div class="main-wrapper"><main class="planner-main">
    <header class="office-hero"><div><p><?= $accounts ? 'Accounts' : htmlspecialchars(Auth::ROLE_LABELS[$user['role']]) ?></p><h1>Staff Payroll</h1>
        <p><?= $accounts ? 'Maintain salary records, prepare monthly pay, and record payments after review.' : 'View monthly salary sheets shared with your workspace.' ?></p></div></header>
    <?php require __DIR__.'/components/office-navigation.php'; ?>
    <p id="payroll-status" class="my-3 text-sm text-bmjs-muted" role="status"></p>
    <?php if ($accounts): ?>
    <div class="office-columns">
        <section class="planner-panel" aria-labelledby="payroll-salary-title"><h2 id="payroll-salary-title" class="font-heading text-xl font-bold">Salary history</h2>
            <form id="payroll-salary" class="planner-form">
                <div class="office-form-grid"><label>Staff member<select name="employee_id" required></select></label>
                <label>Effective month<input type="month" name="month" value="<?=date('Y-m')?>" required></label>
                <label>Base salary (PKR)<input type="number" name="salary" min=".01" max="9999999.99" step=".01" required></label>
                <label>Change note<input name="note" maxlength="500"></label></div>
                <button class="planner-button" type="submit" disabled>Record salary</button>
            </form>
            <ul id="payroll-history" class="mt-3 divide-y divide-gray-100"></ul>
            <details class="office-block">
                <summary>Recurring payroll amounts</summary>
                <p class="office-note">Defaults apply when a new salary line is prepared. Adjust the draft for one-off advances, leave, and other changes.</p>
                <form id="payroll-recurring" class="planner-form">
                    <div class="office-form-grid">
                        <label>Allowance (PKR)<input name="allowance" type="number" min="0" step=".01"></label>
                        <label>Deduction (PKR)<input name="deduction" type="number" min="0" step=".01"></label>
                        <label>Tax withholding (PKR)<input name="tax" type="number" min="0" step=".01"></label>
                    </div>
                    <button class="planner-button planner-button-secondary" type="submit" disabled>Save defaults for selected staff member</button>
                </form>
            </details>
        </section>
        <section class="planner-panel" aria-labelledby="payroll-prepare-title"><h2 id="payroll-prepare-title" class="font-heading text-xl font-bold">Prepare payroll</h2>
            <form id="payroll-reviewer" class="planner-form">
                <label class="office-form-grid">Reviewer<select name="reviewer_id" required></select></label>
                <button class="planner-button planner-button-secondary" type="submit" disabled>Save reviewer</button>
            </form>
            <form id="payroll-generate" class="planner-form">
                <label class="office-form-grid">Salary month<input name="month" type="month" value="<?=date('Y-m')?>" required></label>
                <button class="planner-button" type="submit" disabled>Prepare or add missing staff</button>
            </form>
            <form id="payroll-schedule" class="planner-form office-block">
                <h3>Automatic payroll drafts</h3>
                <label class="flex items-center gap-2"><input name="enabled" type="checkbox"> Prepare a draft each month</label>
                <div class="office-form-grid"><label>Prepare on<select name="day">
                    <option value="last">Last day of the month</option>
                    <?php for ($day=20;$day<=28;$day++): ?><option value="<?=$day?>">Day <?=$day?></option><?php endfor; ?>
                </select></label></div>
                <p class="office-note">The scheduled task prepares a draft for review. Accounts still submits it and records payments after approval.</p>
                <button class="planner-button planner-button-secondary" type="submit" disabled>Save payroll schedule</button>
            </form>
        </section>
    </div>
    <?php endif; ?>
    <section class="planner-panel"><h2 class="font-heading text-xl font-bold">Monthly salary sheets</h2>
        <div class="student-details-table"><table><thead><tr><th scope="col">Month</th><th scope="col">Status</th><th scope="col">Reviewer</th><th scope="col">Employees</th><th scope="col">Net total</th><th scope="col">Paid</th><th scope="col">Action</th></tr></thead><tbody id="payroll-sheets"></tbody></table></div>
    </section>
</main><div id="footer-component"></div></div>
<dialog id="payroll-dialog" class="student-details-dialog office-dialog" aria-labelledby="payroll-title">
    <header class="student-details-header"><div><h2 id="payroll-title" class="font-heading text-xl font-bold">Salary sheet</h2><p id="payroll-subtitle" class="text-sm text-bmjs-muted"></p></div><form method="dialog"><button class="planner-button planner-button-secondary">Close</button></form></header>
    <div class="student-details-body"><p id="payroll-message" class="text-sm" role="status"></p><div id="payroll-detail"></div></div>
</dialog>
<script src="components/components-loader.js?v=<?=filemtime(__DIR__.'/components/components-loader.js')?>"></script>
<script src="components/staff-payroll.js?v=<?=filemtime(__DIR__.'/components/staff-payroll.js')?>"></script>
</body></html>

