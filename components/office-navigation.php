<?php
// Local module navigation, shared by all office screens. The page guard owns access.
$officeRole = $user['role'];
$officePage = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
$officeLinks = match ($officeRole) {
    'accounts' => [['Overview','campus-workspace.php','fa-chart-pie'],['Fee Structure','fee-structure.php','fa-list-check'],['Fee challans','fee-challans.php','fa-receipt'],['Reconciliation','accounts-reconciliation.php','fa-building-columns'],['Payroll','staff-payroll.php','fa-money-check-dollar']],
    'admission_officer' => [['Overview','campus-workspace.php','fa-chart-pie'],['Applications','admission-applications.php','fa-folder-open'],['Student records','admin-students.php','fa-user-graduate'],['Fee challans','fee-challans.php','fa-receipt']],
    'hr' => [['Overview','campus-workspace.php','fa-chart-pie'],['Staff profiles','hr-staff.php','fa-address-card'],['Payroll','staff-payroll.php','fa-money-check-dollar']],
    default => [],
};
?>
<?php if ($officeLinks): ?>
<nav class="office-navigation" aria-label="<?= htmlspecialchars(Auth::ROLE_LABELS[$officeRole]) ?> pages">
    <?php foreach ($officeLinks as [$officeLabel, $officeHref, $officeIcon]): ?>
    <a href="<?= $officeHref ?>"<?= $officePage === $officeHref ? ' aria-current="page"' : '' ?>><i class="fa-solid <?= $officeIcon ?>" aria-hidden="true"></i><?= $officeLabel ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
