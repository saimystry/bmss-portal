<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'bootstrap.php';

$user = Auth::user();
if ($user === null) {
    header('Location: login_page.php', true, 302);
    exit;
}
try {
    DatabaseBackups::acquireRequestLock();
    $user = Auth::refreshUser(Database::connection());
} catch (HttpError $error) {
    if ($error->status === 401) {
        header('Location: login_page.php', true, 302);
        exit;
    }
    throw $error;
} catch (Throwable $error) {
    error_log('[BMJS page guard] ' . $error->__toString());
    http_response_code(503);
    exit('The school portal is temporarily unavailable. Contact the system administrator.');
}

$page = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
$allowedRoles = match ($page) {
    'admin-accounts.php',
    'superadmin-audit.php',
    'superadmin-backups.php',
    'superadmin-dashboard.php',
    'superadmin-report-template.php',
    'superadmin-voucher-template.php',
    'superadmin-results.php',
    'system-settings.php' => ['super_admin'],
    'admin-dashboard.php',
    'admin-exam-attendance.php',
    'admin-exceptional-cases.php',
    'admin-analytics.php',
    'admin-student-analytics.php',
    'admin-report-cards.php',
    'admin-operations.php',
    'admin-teachers.php' => ['admin', 'super_admin'],
    'admin-students.php' => ['admin', 'super_admin', 'admission_officer'],
    'hr-staff.php' => ['hr'],
    'admission-applications.php' => ['admission_officer'],
    'accounts-reconciliation.php' => ['accounts'],
    'fee-structure.php' => ['accounts'],
    'staff-payroll.php' => ['accounts', 'hr', 'principal'],
    'fee-challans.php' => ['accounts', 'admission_officer', 'admin', 'super_admin'],
    'analytics.php' => ['teacher', 'admin', 'super_admin'],
    'staff-centre.php' => ['teacher','admin','super_admin'],
    'password-change.php' => array_keys(Auth::ROLE_LABELS),
    'planners.php' => ['teacher', 'curriculum_team', 'admin', 'super_admin'],
    'campus-workspace.php' => array_keys(Auth::CAMPUS_STAFF_ROLES),
    'attendance.php',
    'classes.php',
    'dashboard.php',
    'mark_entry.php',
    'report-cards.php',
    'team-lead-review.php',
    'settings.php',
    'students.php' => ['teacher'],
    default => [],
};

if ($allowedRoles === []) {
    http_response_code(404);
    exit('Page was not found.');
}
if (!empty($user['must_change_password']) && $page !== 'password-change.php') {
    header('Location: password-change.php', true, 302);
    exit;
}
if (!in_array($user['role'], $allowedRoles, true)) {
    http_response_code(403);
    exit('You do not have permission to view this page.');
}
