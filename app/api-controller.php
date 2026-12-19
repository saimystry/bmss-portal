<?php
declare(strict_types=1);
require_once __DIR__ . '/student-exceptions.php';
require_once __DIR__ . '/exception-controller.php';
require_once __DIR__ . '/operations-controller.php';
require_once __DIR__ . '/planner-controller.php';
require_once __DIR__ . '/personnel-controller.php';
require_once __DIR__ . '/admissions-dashboard.php';
require_once __DIR__ . '/admission-fees.php';
require_once __DIR__ . '/admission-applications.php';
require_once __DIR__ . '/payroll.php';
require_once __DIR__ . '/accounts-reconciliation.php';
require_once __DIR__ . '/accounts-automation.php';
require_once __DIR__ . '/fee-exports.php';
require_once __DIR__ . '/rate-limiter.php';
require_once __DIR__ . '/fee-structure.php';
require_once __DIR__ . '/student-fee-register.php';
require_once __DIR__ . '/fee-plans.php';
require_once __DIR__ . '/fee-arrangements.php';

final class ApiController
{
    use ExceptionController;
    use OperationsController;
    use PlannerController;
    use PersonnelController;
    use AdmissionsDashboard;
    use AdmissionFees;
    use AdmissionApplications;
    use Payroll;
    use AccountsReconciliation;
    use AccountsAutomation;
    use FeeExports;
    use FeeStructure;
    use StudentFeeRegister;
    use FeePlans;
    use FeeArrangements;
    private PDO $db;
    private StudentExceptions $exceptions;
    private RateLimiter $rateLimiter;
    private ?array $assessmentAvailability = null;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->exceptions = new StudentExceptions($db);
        $this->rateLimiter = new RateLimiter($db);
    }

    public function dispatch(string $method, string $path): void
    {
        $parts = array_values(array_filter(explode('/', trim($path, '/')), 'strlen'));

        if (($parts[0] ?? '') === 'auth') {
            $this->auth($method, $parts);
        }

        $user = Auth::refreshUser($this->db);
        if (!empty($user['must_change_password'])) {
            throw new HttpError(403, 'Change your temporary password before using the school portal.');
        }
        if ($method !== 'GET') {
            Auth::verifyCsrf();
        }

        // Rate limiting (skip for auth endpoints which have their own)
        $resource = $parts[0] ?? '';
        if ($resource !== 'auth') {
            // Loading a roster's photos must not exhaust its billing request budget.
            $feePhoto = $method === 'GET' && $parts === ['student-fees', 'photo'];
            $bucket = $feePhoto ? 'student-fee-photos' : $resource;
            $identifier = 'user:' . $user['id'] . ':' . $bucket;
            $this->rateLimiter->checkLimit($identifier, $feePhoto ? 300 : 100, 60);
        }
        match ($resource) {
            'student-fees' => $this->studentFeeRegister($method, $parts),
            'planners' => $this->planners($method, $parts),
            'bootstrap' => $this->bootstrap($method),
            'school' => $this->school($method, $parts),
            'students' => $this->students($method, $parts),
            'staff-profiles' => $this->staffProfiles($method, $parts),
            'fee-challans' => $this->admissionFeeChallans($method, $parts),
            'fee-structure' => $this->feeStructure($method, $parts),
            'fee-plans' => $this->feePlans($method, $parts),
            'applications' => $this->admissionApplications($method, $parts),
            'payroll' => $this->payroll($method, $parts),
            'accounts-reconciliation' => $this->accountsReconciliation($method, $parts),
            'accounts-dashboard' => $this->accountsDashboard($method),
            'fee-charge-periods' => $this->feeChargePeriods($method),
            'admin' => $this->admin($method, $parts),
            'teachers' => $this->teachers($method, $parts),
            'exams' => $this->exams($method, $parts),
            'results' => $this->results($method, $parts),
            'attendance' => $this->attendance($method, $parts),
            'report-cards' => $this->reportCards($method),
            'report-template' => $this->reportTemplate($method),
            'analytics' => $this->analytics($method),
            'preferences' => $this->preferences($method),
            'audit' => $this->audit($method),
            'teacher-events' => $this->teacherEvents(),
            'exceptional-cases' => $this->exceptionalCases($method,$parts),
            'backups' => $this->backups($method, $parts),
            'operations' => $this->operations($method, $parts),
            default => throw new HttpError(404, 'API endpoint was not found.'),
        };
        throw new HttpError(404, 'API endpoint was not found.');
    }

    private function backups(string $method, array $parts): void
    {
        $actor = Auth::requireRole('super_admin');
        $service = new DatabaseBackups($this->db);
        if (count($parts) === 1 && $method === 'GET') Http::json($service->listing());
        if (($parts[1] ?? '') === 'rehearse' && count($parts) === 2 && $method === 'POST') {
            $body=Http::body();$id=$body['backup_id']??null;if(!is_string($id))throw new HttpError(422,'Select a backup to rehearse.');
            $result=$service->rehearse($id);$this->writeAudit($actor,'backup_restore_rehearsed','backup',$id,$result);Http::json($result);
        }
        if (($parts[1] ?? '') === 'create' && count($parts) === 2 && $method === 'POST') {
            $backup = $service->daily('manual');
            $this->writeAudit($actor, 'database_backup_created', 'backup', $backup['id']);
            Http::json(['success' => true, 'backup' => ['id' => $backup['id'], 'created_at' => $backup['created_at']]]);
        }
        if (($parts[1] ?? '') === 'restore' && count($parts) === 2 && $method === 'POST') {
            $body = Http::body();
            if (($body['confirmation'] ?? '') !== 'RESTORE' || !is_string($body['backup_id'] ?? null) || !is_string($body['password'] ?? null)) throw new HttpError(422, 'Choose a backup, enter your current password and type RESTORE.');
            // Reuse the login throttling and password verification for this destructive action.
            Auth::verifyCurrentPassword($this->db, $actor, $body['password']);
            $service->restore($body['backup_id'], $actor);
            Auth::logout();
            Http::json(['success' => true, 'message' => 'Backup restored. Everyone must sign in again.']);
        }
        throw new HttpError(405, 'Backup operation is not supported.');
    }

    private function teacherEvents(): void
    {
        Http::requireMethod('GET');
        $teacher = Auth::requireRole('teacher');
        // A stream must never hold PHP's session lock: the teacher still needs
        // to save marks, navigate, and sign out while it is connected.
        $credentialStamp = (string)($_SESSION['credential_stamp'] ?? '');
        $restoreEpoch = (string)($_SESSION['restore_epoch'] ?? '');
        session_write_close();
        DatabaseBackups::releaseRequestLock();
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Accel-Buffering: no');
        while (ob_get_level() > 0) ob_end_flush();
        echo "retry: 1000\n:" . str_repeat(' ', 2048) . "\n\n";
        flush();
        $account = $this->db->prepare('SELECT role, is_active, must_change_password, password_hash FROM users WHERE id = ?');
        $results = $this->db->prepare('SELECT rs.id, rs.status, rs.review_note,
                (SELECT MAX(approval.id) FROM result_approvals approval WHERE approval.result_set_id = rs.id) AS review_event
            FROM result_sets rs JOIN subject_offerings so ON so.id = rs.offering_id
            JOIN academic_years ay ON ay.id = so.academic_year_id AND ay.status = "active"
            WHERE rs.teacher_id = ? ORDER BY rs.id');
        $assignments = $this->db->prepare('SELECT ta.offering_id, ta.is_active FROM teacher_assignments ta
            JOIN subject_offerings so ON so.id = ta.offering_id JOIN academic_years ay ON ay.id = so.academic_year_id
            WHERE ta.teacher_id = ? AND ay.status = "active" ORDER BY ta.offering_id');
        $exceptionEvents=$this->db->prepare('SELECT ec.id,ec.revoked_at FROM student_exception_cases ec JOIN student_enrollments e ON e.student_id=ec.student_id AND e.academic_year_id=ec.academic_year_id JOIN academic_years ay ON ay.id=ec.academic_year_id AND ay.status="active" WHERE EXISTS(SELECT 1 FROM teacher_assignments ta JOIN subject_offerings so ON so.id=ta.offering_id WHERE ta.teacher_id=? AND ta.is_active=1 AND so.section_id=e.section_id AND so.academic_year_id=ec.academic_year_id) ORDER BY ec.id');
        $previous = null;
        $until = microtime(true) + 20;
        do {
            if (connection_aborted()) break;
            try { DatabaseBackups::acquireRequestLock(); }
            catch (HttpError) { echo "event: access-ended\ndata: {}\n\n"; flush(); break; }
            try {
            $account->execute([$teacher['id']]);
            $current = $account->fetch();
            if (!$current || !$current['is_active'] || $current['role'] !== 'teacher'
                || $current['must_change_password'] || !hash_equals($credentialStamp, hash('sha256', $current['password_hash']))
                || !hash_equals($restoreEpoch, DatabaseBackups::sessionEpoch())) {
                echo "event: access-ended\ndata: {}\n\n"; flush(); break;
            }
            $results->execute([$teacher['id']]);
            $assignments->execute([$teacher['id']]);
            $exceptionEvents->execute([$teacher['id']]);
            $stamp = hash('sha256', json_encode([$results->fetchAll(), $assignments->fetchAll(),$exceptionEvents->fetchAll()], JSON_THROW_ON_ERROR));
            if ($stamp !== $previous) {
                echo 'event: teacher-state' . "\ndata: " . json_encode(['stamp' => $stamp], JSON_THROW_ON_ERROR) . "\n\n";
                $previous = $stamp;
            } else echo ": heartbeat\n\n";
            flush();
            } finally { DatabaseBackups::releaseRequestLock(); }
            usleep(1000000);
        } while (microtime(true) < $until);
        exit;
    }

    // Removing a stable key from the latest class/year structure disables every
    // version of that assessment. Keep the rows so restoring the key is lossless.
    private function assessmentAvailability(): array
    {
        if ($this->assessmentAvailability !== null) return $this->assessmentAvailability;
        $rows = $this->db->query('SELECT v.academic_year_id, v.class_id, v.version_number, a.id, a.stable_key FROM exam_structure_versions v LEFT JOIN assessments a ON a.structure_version_id = v.id ORDER BY v.version_number DESC')->fetchAll();
        $latest = []; $present = [];
        foreach ($rows as $row) {
            $scope = $row['academic_year_id'] . ':' . $row['class_id'];
            if (!isset($latest[$scope])) $latest[$scope] = (int)$row['version_number'];
            if ((int)$row['version_number'] === $latest[$scope] && $row['id'] !== null) $present[$scope][$row['stable_key']] = true;
        }
        $removed = [];
        foreach ($rows as $row) {
            if ($row['id'] !== null && !isset($present[$row['academic_year_id'] . ':' . $row['class_id']][$row['stable_key']])) $removed[(int)$row['id']] = true;
        }
        $blocked = $removed;
        $dependencies = $this->db->query('SELECT target_assessment_id AS target_id, source_assessment_id AS source_id FROM assessment_calculation_sources UNION SELECT target_assessment_id, source_assessment_id FROM assessment_overall_blend_sources UNION SELECT rs.assessment_id, input.source_assessment_id FROM result_calculation_inputs input JOIN result_revisions revision ON revision.id = input.result_revision_id JOIN result_sets rs ON rs.id = revision.result_set_id AND rs.current_revision = revision.revision_number UNION SELECT rs.assessment_id, input.source_assessment_id FROM result_overall_blend_inputs input JOIN result_revisions revision ON revision.id = input.result_revision_id JOIN result_sets rs ON rs.id = revision.result_set_id AND rs.current_revision = revision.revision_number')->fetchAll();
        do {
            $changed = false;
            foreach ($dependencies as $dependency) {
                $target = (int)$dependency['target_id'];
                if (isset($blocked[(int)$dependency['source_id']]) && !isset($blocked[$target])) { $blocked[$target] = true; $changed = true; }
            }
        } while ($changed);
        return $this->assessmentAvailability = ['removed' => $removed, 'blocked' => $blocked];
    }

    private function availableAssessmentRows(array $rows, string $column = 'assessment_id'): array
    {
        $availability = $this->assessmentAvailability();
        $modes = $this->db->query('SELECT so.id, sub.grading_mode FROM subject_offerings so JOIN subjects sub ON sub.id = so.subject_id')->fetchAll(PDO::FETCH_KEY_PAIR);
        return array_values(array_filter($rows, static function(array $row) use ($column, $availability, $modes): bool {
            $id = (int)$row[$column];
            $mode = $row['grading_mode'] ?? $modes[(int)($row['offering_id'] ?? 0)] ?? 'marks';
            return !isset($availability[$mode === 'grade' ? 'removed' : 'blocked'][$id]);
        }));
    }

    private function requireAvailableAssessment(int $assessmentId, bool $gradeOnly = false): void
    {
        if (isset($this->assessmentAvailability()[$gradeOnly ? 'removed' : 'blocked'][$assessmentId])) throw new HttpError(409, 'This assessment was removed or depends on a removed assessment. Restore it in System & Exam Settings before using its records.');
    }

    private function latestLogicalResultSql(): string
    {
        // rs/a are the outer result and assessment. A newer saved result
        // supersedes the old version even while it awaits approval.
        return 'NOT EXISTS (
            SELECT 1 FROM result_sets newer
            JOIN assessments newer_a ON newer_a.id = newer.assessment_id
            JOIN exam_structure_versions newer_v ON newer_v.id = newer_a.structure_version_id
            JOIN exam_structure_versions saved_v ON saved_v.id = a.structure_version_id
            WHERE newer.offering_id = rs.offering_id AND newer.academic_year_id = rs.academic_year_id
              AND newer_a.stable_key = a.stable_key
              AND newer_v.class_id = saved_v.class_id AND newer_v.academic_year_id = saved_v.academic_year_id
              AND newer_v.version_number > saved_v.version_number
        )';
    }

    private function auth(string $method, array $parts): void
    {
        $action = $parts[1] ?? '';
        if ($action === 'csrf' && $method === 'GET') {
            Http::json(['csrf_token' => Auth::csrfToken()]);
        }
        if ($action === 'me' && $method === 'GET') {
            $user = Auth::refreshUser($this->db);
            Http::json(['user' => $user, 'csrf_token' => Auth::csrfToken()]);
        }
        if ($action === 'workspace' && $method === 'POST') {
            Auth::verifyCsrf();
            $user = Auth::switchWorkspace($this->db, Http::body()['role'] ?? null);
            $this->writeAudit($user, 'workspace_switched', 'user', (string)$user['id'], ['role'=>$user['role']]);
            Http::json(['user'=>$user]);
        }
        if ($action === 'password-change' && $method === 'POST') {
            Auth::verifyCsrf();
            $user = Auth::refreshUser($this->db);
            $body = Http::body();
            $currentPassword = $body['current_password'] ?? null;
            $newPassword = $body['new_password'] ?? null;
            if (!is_string($currentPassword) || $currentPassword === '' || !is_string($newPassword)
                || mb_strlen($newPassword) < 4 || strlen($newPassword) > 4096) {
                throw new HttpError(422, 'Enter your current password and a new password of at least 4 characters.');
            }
            $query = $this->db->prepare('SELECT password_hash FROM users WHERE id = ? AND is_active = 1');
            $query->execute([$user['id']]);
            $passwordHash = $query->fetchColumn();
            if (!is_string($passwordHash) || !password_verify($currentPassword, $passwordHash)) {
                throw new HttpError(422, 'Current password is incorrect.');
            }
            if (password_verify($newPassword, $passwordHash)) {
                throw new HttpError(422, 'Choose a new password different from your current password.');
            }
            $this->db->beginTransaction();
            try {
                $update = $this->db->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?');
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $update->execute([$newHash, $user['id']]);
                $this->writeAudit($user, 'user_password_changed', 'user', (string)$user['id']);
                $this->db->commit();
                session_regenerate_id(true);
                $_SESSION['credential_stamp'] = hash('sha256', $newHash);
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $error;
            }
            $user = Auth::refreshUser($this->db);
            Http::json(['success' => true, 'user' => $user]);
        }
        if ($action === 'login' && $method === 'POST') {
            Auth::verifyCsrf();
            $body = Http::body();
            $user = Auth::login($this->db, (string)($body['username'] ?? ''), (string)($body['password'] ?? ''));
            $this->writeAudit($user, 'user_signed_in', 'user', (string)$user['id']);
            Http::json(['user' => $user, 'csrf_token' => Auth::csrfToken()]);
        }
        if ($action === 'logout' && $method === 'POST') {
            Auth::verifyCsrf();
            $user = Auth::requireUser();
            $this->writeAudit($user, 'user_signed_out', 'user', (string)$user['id']);
            Auth::logout();
            Http::json(['success' => true]);
        }
        throw new HttpError(404, 'Authentication endpoint was not found.');
    }

    private function bootstrap(string $method): void
    {
        Http::requireMethod('GET');
        $user = Auth::requireUser();
        $activeYear = $this->activeYear();
        $yearId = isset($_GET['academic_year_id'])
            ? $this->positiveId($_GET['academic_year_id'], 'Academic year')
            : (int)($activeYear['id'] ?? 0);
        $year = $activeYear;
        if ($yearId > 0) {
            $yearQuery = $this->db->prepare('SELECT id, name, starts_on, ends_on, status FROM academic_years WHERE id = ?');
            $yearQuery->execute([$yearId]);
            $year = $yearQuery->fetch();
            if (!$year) throw new HttpError(404, 'Academic year was not found.');
        }
        $historicalYear = $yearId > 0 && $yearId !== (int)($activeYear['id'] ?? 0);
        if ($historicalYear && $user['role'] === 'teacher') {
            $assignment = $this->db->prepare(
                'SELECT 1 FROM teacher_assignments ta JOIN subject_offerings so ON so.id = ta.offering_id
                 WHERE ta.teacher_id = ? AND so.academic_year_id = ?
                 UNION SELECT 1 FROM homeroom_assignments WHERE teacher_id = ? AND academic_year_id = ? LIMIT 1'
            );
            $assignment->execute([$user['id'], $yearId, $user['id'], $yearId]);
            if (!$assignment->fetch()) throw new HttpError(403, 'You are not assigned to this academic year.');
        }
        $catalogStatus = $historicalYear ? '' : ' WHERE is_active = 1';
        $classes = $this->db->query('SELECT id, name, sort_order FROM classes' . $catalogStatus . ' ORDER BY sort_order, name')->fetchAll();
        $sections = $this->db->query('SELECT id, class_id, name FROM sections' . $catalogStatus . ' ORDER BY class_id, name')->fetchAll();
        $subjects = $this->db->query('SELECT id, name, category, grading_mode FROM subjects' . $catalogStatus . ' ORDER BY name')->fetchAll();
        $gradeOptions = $this->db->query('SELECT subject_id, grade_value FROM subject_grade_options ORDER BY subject_id, sort_order')->fetchAll();
        $gradesBySubject = [];
        foreach ($gradeOptions as $option) $gradesBySubject[(int)$option['subject_id']][] = $option['grade_value'];
        foreach ($subjects as &$subject) $subject['grade_options'] = $gradesBySubject[(int)$subject['id']] ?? [];
        unset($subject);
        $gradingScale = $this->gradingScale();

        $assignments = [];
        $assignmentStatusFilter = $historicalYear ? '' : ' AND ta.is_active = 1 AND so.is_active = 1';
        if (in_array($user['role'], ['admin', 'super_admin'], true)) {
            $query = $this->db->prepare(
                'SELECT u.id AS teacher_id, u.display_name AS teacher_name, so.id AS offering_id, so.section_id, s.class_id, so.subject_id
                 FROM teacher_assignments ta
                 JOIN users u ON u.id = ta.teacher_id
                 JOIN subject_offerings so ON so.id = ta.offering_id
                 JOIN sections s ON s.id = so.section_id
                 WHERE so.academic_year_id = ?' . $assignmentStatusFilter . '
                 ORDER BY s.class_id, so.section_id, so.subject_id'
            );
            $query->execute([$year['id'] ?? 0]);
        } else {
            $query = $this->db->prepare(
                'SELECT u.id AS teacher_id, u.display_name AS teacher_name, so.id AS offering_id, so.section_id, s.class_id, so.subject_id
                 FROM teacher_assignments ta
                 JOIN users u ON u.id = ta.teacher_id
                 JOIN subject_offerings so ON so.id = ta.offering_id
                 JOIN sections s ON s.id = so.section_id
                 WHERE ta.teacher_id = ? AND so.academic_year_id = ?' . $assignmentStatusFilter . '
                 ORDER BY s.class_id, so.section_id, so.subject_id'
            );
            $query->execute([$user['id'], $year['id'] ?? 0]);
        }
        $assignments = $query->fetchAll();
        $homeroomSql =
            'SELECT ha.teacher_id, ha.section_id, sec.class_id, 0 AS is_temporary,
                    ha.starts_on, ha.ends_on
             FROM homeroom_assignments ha JOIN sections sec ON sec.id = ha.section_id
             WHERE ha.academic_year_id = ?'
            . ($user['role'] === 'teacher' ? ' AND ha.teacher_id = ?' : '')
            . ($historicalYear ? '' : ' AND ha.is_active = 1');
        $homeroomParams = $user['role'] === 'teacher' ? [$yearId, $user['id']] : [$yearId];
        if (!$historicalYear) {
            $homeroomSql .=
                ' UNION ALL
                 SELECT coverage.covering_teacher_id AS teacher_id, coverage.section_id, sec.class_id,
                        1 AS is_temporary, coverage.starts_on, coverage.ends_on
                 FROM temporary_homeroom_coverages coverage
                 JOIN sections sec ON sec.id = coverage.section_id
                 WHERE coverage.academic_year_id = ? AND coverage.cancelled_at IS NULL
                   AND coverage.starts_on <= CURDATE() AND coverage.ends_on >= CURDATE()'
                . ($user['role'] === 'teacher' ? ' AND coverage.covering_teacher_id = ?' : '');
            $homeroomParams[] = $yearId;
            if ($user['role'] === 'teacher') $homeroomParams[] = $user['id'];
        }
        $homeroom = $this->db->prepare($homeroomSql);
        $homeroom->execute($homeroomParams);
        Http::json([
            'user' => $user,
            'academic_year' => $year,
            'classes' => $classes,
            'sections' => $sections,
            'subjects' => $subjects,
            'grading_scale' => $gradingScale,
            'assignments' => $assignments,
            'homeroom_assignments' => $homeroom->fetchAll(),
        ]);
    }

    private function students(string $method, array $parts): void
    {
        $user = Auth::requireRole('admin', 'super_admin', 'teacher', 'admission_officer');
        if ($method === 'GET' && $parts === ['students', 'dashboard']) {
            Auth::requireRole('admission_officer', 'admin', 'super_admin');
            $this->admissionsDashboard();
        }
        if ($method === 'POST' && $parts === ['students', 'search']) {
            Auth::requireRole('admission_officer', 'admin', 'super_admin');
            $this->admissionsSearch(Http::body());
        }
        if ($method === 'GET' && $parts === ['students', 'setup']) {
            Auth::requireRole('admin', 'super_admin', 'admission_officer');
            $this->studentManagementSetup();
        }
        if ($method === 'GET' && count($parts) === 3 && $parts[2] === 'family') {
            Auth::requireRole('admin', 'super_admin', 'admission_officer');
            $this->studentFamily($this->positiveId($parts[1], 'Student'));
        }
        if ($method === 'GET' && count($parts) === 3 && $parts[2] === 'photo') {
            Auth::requireRole('admin', 'super_admin', 'admission_officer');
            $this->studentPhoto($this->positiveId($parts[1], 'Student'));
        }
        if ($method === 'GET' && count($parts) === 3 && $parts[2] === 'details') {
            Auth::requireRole('admin', 'super_admin', 'admission_officer');
            $this->studentRecordDetails($this->positiveId($parts[1], 'Student'));
        }
        if ($method === 'GET' && count($parts) === 1) {
            $year = $this->activeYear();
            $yearId = $year['id'] ?? 0;
            if (isset($_GET['academic_year_id'])) {
                $yearId = $this->positiveId($_GET['academic_year_id'], 'Academic year');
                if ($user['role'] === 'teacher' && $yearId !== (int)($year['id'] ?? 0)) {
                    throw new HttpError(403, 'Student rosters are available to teachers for the active year.');
                }
                $yearQuery = $this->db->prepare('SELECT id FROM academic_years WHERE id = ?');
                $yearQuery->execute([$yearId]);
                if (!$yearQuery->fetchColumn()) throw new HttpError(404, 'Academic year was not found.');
            }
            $params = [$yearId];
            $where = 'e.academic_year_id = ?';
            if ($user['role'] === 'teacher') {
                $where .= ' AND EXISTS (
                    SELECT 1 FROM teacher_assignments ta
                    JOIN subject_offerings so ON so.id = ta.offering_id
                    WHERE ta.teacher_id = ? AND ta.is_active = 1 AND so.is_active = 1
                      AND so.academic_year_id = e.academic_year_id AND so.section_id = e.section_id
                )';
                $params[] = $user['id'];
            }
            foreach (['class_id' => 's.class_id', 'section_id' => 'e.section_id', 'status' => 'e.status'] as $filter => $column) {
                if (isset($_GET[$filter]) && $_GET[$filter] !== '') {
                    $where .= " AND $column = ?";
                    $params[] = $_GET[$filter];
                }
            }
            $photoStatus = $user['role'] === 'teacher' ? ''
                : ', EXISTS(SELECT 1 FROM student_photos WHERE student_id = st.id) AS has_photo';
            $parentStatuses = $user['role'] === 'teacher' ? '' : ', st.father_status, st.mother_status';
            $query = $this->db->prepare(
                "SELECT st.id, st.admission_number, st.full_name, st.phone, st.date_of_birth, st.gender,
                        st.guardian_name, st.guardian_phone $parentStatuses, e.status, e.section_id, e.starts_on, e.ends_on, s.class_id,
                        c.name AS class_name, sec.name AS section_name $photoStatus
                 FROM student_enrollments e
                 JOIN students st ON st.id = e.student_id
                 JOIN sections sec ON sec.id = e.section_id
                 JOIN classes c ON c.id = sec.class_id
                 JOIN sections s ON s.id = e.section_id
                 WHERE $where ORDER BY c.sort_order, c.name, sec.name, st.full_name"
            );
            $query->execute($params);
            $students=$query->fetchAll();
            if ($user['role'] !== 'admission_officer' && isset($_GET['offering_id'],$_GET['assessment_id'])) {
                $offeringId=$this->positiveId($_GET['offering_id'],'Offering');
                $assessmentId=$this->positiveId($_GET['assessment_id'],'Assessment');
                $offering=$this->exceptions->offering($offeringId);
                if (!$offering || (int)$offering['academic_year_id']!==(int)($year['id']??0)) throw new HttpError(422,'Offering does not belong to the active academic year.');
                foreach ($students as &$student) {
                    if ((int)$student['section_id']!==(int)$offering['section_id']) continue;
                    $case=$this->exceptions->find((int)$student['id'],$offeringId,$assessmentId);
                    $student['exception_excluded']=$case!==null;
                    $student['exception_label']=$case?($case['case_type']==='subject_exemption'?'Subject exempt':'Assessment excluded'):null;
                }
                unset($student);
            }
            Http::json(['students' => $students]);
        }
        if ($method === 'POST' && count($parts) === 1 && $user['role'] !== 'teacher') {
            [$body, $photo, $removePhoto] = $this->studentProfileSubmission();
            $this->validateStudent($body);
            $year = $this->activeYear(true);
            $phone = $this->profilePhone($body['phone'] ?? null);
            $fatherStatus = $this->validateParentStatus($body['father_status'] ?? 'alive');
            $motherStatus = $this->validateParentStatus($body['mother_status'] ?? 'alive');
            $this->validateStudentFamilySubmission($body, $fatherStatus, $motherStatus);
            $family = is_array($body['family'] ?? null) ? $body['family'] : [];
            $gender = $this->nullableString($body['gender'] ?? null, 30);
            $this->db->beginTransaction();
            try {
                $studentQuery = $this->db->prepare('INSERT INTO students (admission_number, full_name, phone, date_of_birth, gender, father_status, mother_status, guardian_name, guardian_phone) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $studentQuery->execute([
                    trim($body['admission_number']), trim($body['full_name']),
                    $phone,
                    $this->nullableDate($body['date_of_birth'] ?? null),
                    $gender,
                    $fatherStatus,
                    $motherStatus,
                    $this->nullableString($family['guardian_name'] ?? $body['guardian_name'] ?? null, 180),
                    $this->profilePhone($family['guardian_phone'] ?? $body['guardian_phone'] ?? null),
                ]);
                $id = (int)$this->db->lastInsertId();
                $this->saveStudentFamily($id, $body);
                $this->saveStudentPhoto($id, $photo, $removePhoto);
                $this->db->prepare('INSERT INTO student_admission_number_history (admission_number, student_id) VALUES (?, ?)')->execute([trim($body['admission_number']), $id]);
                $status = $this->studentStatus($body['status'] ?? 'active');
                $startsOn = $this->nullableDate($body['starts_on'] ?? null);
                $endsOn = $status === 'sor'
                    ? ($this->nullableDate($body['sor_effective_on'] ?? null) ?? date('Y-m-d'))
                    : $this->nullableDate($body['ends_on'] ?? null);
                if ($startsOn !== null && $endsOn !== null && $endsOn < $startsOn) throw new HttpError(422, 'Enrollment end date cannot be earlier than its start date.');
                $enrollment = $this->db->prepare('INSERT INTO student_enrollments (student_id, academic_year_id, section_id, status, starts_on, ends_on) VALUES (?, ?, ?, ?, ?, ?)');
                $enrollment->execute([$id, $year['id'], $this->positiveId($body['section_id'] ?? null, 'Section'), $status, $startsOn, $endsOn]);
                $this->writeAudit($user, 'student_created', 'student', (string)$id, [
                    'admission_number' => trim($body['admission_number']),
                    'enrollment_status' => $status,
                    'section_id' => $this->positiveId($body['section_id'] ?? null, 'Section'),
                    'starts_on' => $startsOn,
                    'ends_on' => $endsOn,
                ]);
                $this->db->commit();
                Http::json(['id' => $id], 201);
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                if ($error instanceof PDOException && (string)$error->getCode() === '23000') throw new HttpError(409, 'Admission number is already in use and cannot be reused.');
                throw $error;
            }
        }
        if ($method === 'POST' && ($parts[1] ?? '') === 'bulk' && count($parts) === 2) {
            Auth::requireRole('admin', 'super_admin', 'admission_officer');
            $this->bulkCreateStudents($user, Http::body());
        }
        if ($method === 'POST' && $parts === ['students', 'move']) {
            Auth::requireRole('admin', 'super_admin', 'admission_officer');
            $this->moveStudents($user, Http::body());
        }
        $profileUpload = $method === 'POST' && count($parts) === 3 && $parts[2] === 'profile';
        if (($profileUpload || ($method === 'PUT' && count($parts) === 2)) && $user['role'] !== 'teacher') {
            $id = $this->positiveId($parts[1], 'Student');
            [$body, $photo, $removePhoto] = $this->studentProfileSubmission();
            $this->validateStudent($body);
            $year = $this->activeYear(true);
            $status = $this->studentStatus($body['status'] ?? 'active');
            $this->db->beginTransaction();
            try {
                $existingQuery = $this->db->prepare(
                    'SELECT st.admission_number, st.full_name, st.phone, st.date_of_birth, st.gender, st.father_status, st.mother_status,
                            st.guardian_name, st.guardian_phone,
                            e.id AS enrollment_id, e.section_id, e.status, e.starts_on, e.ends_on
                     FROM students st JOIN student_enrollments e ON e.student_id = st.id
                     WHERE st.id = ? AND e.academic_year_id = ? FOR UPDATE'
                );
                $existingQuery->execute([$id, $year['id']]);
                $existing = $existingQuery->fetch();
                if (!$existing) throw new HttpError(422, 'The student has no enrollment for the active academic year.');
                $fatherStatus = $this->validateParentStatus($body['father_status'] ?? $existing['father_status']);
                $motherStatus = $this->validateParentStatus($body['mother_status'] ?? $existing['mother_status']);
                $this->validateStudentFamilySubmission($body, $fatherStatus, $motherStatus);
                $family = is_array($body['family'] ?? null) ? $body['family'] : [];
                $newAdmissionNumber = trim($body['admission_number']);
                $admissionOwner = $this->db->prepare('SELECT student_id FROM student_admission_number_history WHERE admission_number = ?');
                $admissionOwner->execute([$newAdmissionNumber]);
                $reservedFor = $admissionOwner->fetchColumn();
                if ($reservedFor !== false && (int)$reservedFor !== $id) {
                    throw new HttpError(409, 'Admission number is already in use and cannot be reused.');
                }
                $newSectionId = $this->positiveId($body['section_id'] ?? null, 'Section');
                $startsOn = array_key_exists('starts_on', $body)
                    ? $this->nullableDate($body['starts_on'])
                    : $existing['starts_on'];
                $endsOn = $status === 'sor'
                    ? ($this->nullableDate($body['sor_effective_on'] ?? $body['ends_on'] ?? null) ?? date('Y-m-d'))
                    : (array_key_exists('ends_on', $body) ? $this->nullableDate($body['ends_on']) : $existing['ends_on']);
                if ($status === 'active' && $existing['status'] === 'sor' && !array_key_exists('ends_on', $body)) {
                    $endsOn = null;
                    if ($startsOn === null) $startsOn = date('Y-m-d');
                }
                if ($startsOn !== null && $endsOn !== null && $endsOn < $startsOn) {
                    throw new HttpError(422, 'Enrollment end date cannot be earlier than its start date.');
                }
                $reason = $this->nullableString($body['reason'] ?? null, 1000);
                $metadata = [];
                foreach (['phone' => 40, 'gender' => 30, 'guardian_name' => 180, 'guardian_phone' => 40] as $field => $length) {
                    $familyHasField = in_array($field, ['guardian_name', 'guardian_phone'], true)
                        && array_key_exists($field, $family);
                    $value = $familyHasField
                        ? $family[$field]
                        : (array_key_exists($field, $body) ? $body[$field] : $existing[$field]);
                    $metadata[$field] = in_array($field, ['phone', 'guardian_phone'], true)
                        ? $this->profilePhone($value)
                        : $this->nullableString($value, $length);
                }
                $metadata['date_of_birth'] = array_key_exists('date_of_birth', $body)
                    ? $this->nullableDate($body['date_of_birth']) : $existing['date_of_birth'];
                $this->db->prepare(
                    'UPDATE students SET admission_number = ?, full_name = ?, phone = ?, date_of_birth = ?, gender = ?,
                        father_status = ?, mother_status = ?, guardian_name = ?, guardian_phone = ? WHERE id = ?'
                )->execute([
                    $newAdmissionNumber, trim($body['full_name']), $metadata['phone'], $metadata['date_of_birth'],
                    $metadata['gender'], $fatherStatus, $motherStatus, $metadata['guardian_name'], $metadata['guardian_phone'], $id,
                ]);
                $this->saveStudentFamily($id, $body);
                $this->saveStudentPhoto($id, $photo, $removePhoto);
                if ($newAdmissionNumber !== $existing['admission_number'] && $reservedFor === false) {
                    $this->db->prepare('INSERT INTO student_admission_number_history (admission_number, student_id) VALUES (?, ?)')->execute([$newAdmissionNumber, $id]);
                }
                if ((int)$existing['section_id'] !== $newSectionId || $existing['status'] !== $status
                    || $existing['starts_on'] !== $startsOn || $existing['ends_on'] !== $endsOn) {
                    $this->db->prepare(
                        'INSERT INTO student_enrollment_history
                            (enrollment_id, student_id, academic_year_id, old_section_id, new_section_id,
                             old_status, new_status, old_starts_on, new_starts_on, old_ends_on, new_ends_on, reason, changed_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([
                        $existing['enrollment_id'], $id, $year['id'], $existing['section_id'], $newSectionId,
                        $existing['status'], $status, $existing['starts_on'], $startsOn, $existing['ends_on'], $endsOn,
                        $reason, $user['id'],
                    ]);
                    $this->db->prepare(
                        'UPDATE student_enrollments SET section_id = ?, status = ?, starts_on = ?, ends_on = ? WHERE id = ?'
                    )->execute([$newSectionId, $status, $startsOn, $endsOn, $existing['enrollment_id']]);
                }
                $this->writeAudit($user, 'student_updated', 'student', (string)$id, [
                    'before' => array_intersect_key($existing, $metadata) + [
                        'full_name' => $existing['full_name'],
                        'admission_number' => $existing['admission_number'],
                        'section_id' => (int)$existing['section_id'],
                        'status' => $existing['status'],
                        'starts_on' => $existing['starts_on'],
                        'ends_on' => $existing['ends_on'],
                    ],
                    'after' => $metadata + [
                        'full_name' => trim($body['full_name']),
                        'admission_number' => $newAdmissionNumber,
                        'section_id' => $newSectionId,
                        'status' => $status,
                        'starts_on' => $startsOn,
                        'ends_on' => $endsOn,
                    ],
                    'reason' => $reason,
                ]);
                $this->db->commit();
                Http::json(['success' => true]);
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                if ($error instanceof PDOException && (string)$error->getCode() === '23000') throw new HttpError(409, 'Admission number is already in use and cannot be reused.');
                throw $error;
            }
        }
        throw new HttpError(405, 'Student endpoint or method was not found.');
    }

    private function moveStudents(array $actor, array $body): void
    {
        $yearId = $this->positiveId($body['academic_year_id'] ?? null, 'Academic year');
        $classId = $this->positiveId($body['class_id'] ?? null, 'Class');
        $sectionId = $this->positiveId($body['section_id'] ?? null, 'Section');
        $reason = $this->nullableString($body['reason'] ?? null, 1000);
        $selection = $body['students'] ?? null;
        if (!is_array($selection) || !$selection || count($selection) > 1000) {
            throw new HttpError(422, 'Select between 1 and 1000 enrolled students.');
        }
        $expected = [];
        foreach ($selection as $student) {
            if (!is_array($student)) throw new HttpError(422, 'Invalid student selection.');
            $id = $this->positiveId($student['id'] ?? null, 'Student');
            if (isset($expected[$id])) throw new HttpError(422, 'Select each student only once.');
            $expected[$id] = $this->positiveId($student['section_id'] ?? null, 'Original section');
        }

        $this->db->beginTransaction();
        try {
            $year = $this->db->query('SELECT id FROM academic_years WHERE status = "active" FOR UPDATE')->fetchColumn();
            if ((int)$year !== $yearId) throw new HttpError(409, 'The active academic year changed. Reload Student Management.');
            $destination = $this->db->prepare('SELECT sec.id FROM sections sec JOIN classes c ON c.id = sec.class_id
                WHERE sec.id = ? AND c.id = ? AND sec.is_active = 1 AND c.is_active = 1 FOR UPDATE');
            $destination->execute([$sectionId, $classId]);
            if (!$destination->fetchColumn()) throw new HttpError(422, 'Choose an active section in the destination class.');
            $placeholders = implode(',', array_fill(0, count($expected), '?'));
            $query = $this->db->prepare("SELECT id, student_id, section_id, status, starts_on, ends_on
                FROM student_enrollments WHERE academic_year_id = ? AND student_id IN ($placeholders)
                ORDER BY student_id FOR UPDATE");
            $query->execute([$yearId, ...array_keys($expected)]);
            $rows = $query->fetchAll();
            if (count($rows) !== count($expected)) throw new HttpError(409, 'A selected enrollment changed. Reload and select the students again.');
            $history = $this->db->prepare('INSERT INTO student_enrollment_history
                (enrollment_id, student_id, academic_year_id, old_section_id, new_section_id, old_status, new_status,
                 old_starts_on, new_starts_on, old_ends_on, new_ends_on, reason, changed_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $update = $this->db->prepare('UPDATE student_enrollments SET section_id = ? WHERE id = ?');
            $moved = [];
            foreach ($rows as $row) {
                $studentId = (int)$row['student_id'];
                $original = (int)$row['section_id'];
                if ($row['status'] !== 'active' || $expected[$studentId] !== $original) {
                    throw new HttpError(409, 'A selected enrollment changed. Reload and select the students again.');
                }
                if ($original === $sectionId) continue;
                $history->execute([$row['id'], $studentId, $yearId, $original, $sectionId, $row['status'], $row['status'],
                    $row['starts_on'], $row['starts_on'], $row['ends_on'], $row['ends_on'], $reason, $actor['id']]);
                $update->execute([$sectionId, $row['id']]);
                $moved[] = $studentId;
            }
            if ($moved) {
                $this->writeAudit($actor, 'students_moved', 'academic_year', (string)$yearId,
                    ['student_ids' => $moved, 'section_id' => $sectionId, 'reason' => $reason]);
            }
            $this->db->commit();
            Http::json(['moved_count' => count($moved)]);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function school(string $method, array $parts): void
    {
        $action = $parts[1] ?? '';
        if ($action === 'years' && $method === 'POST') {
            $actor = Auth::requireRole('super_admin');
            $body = Http::body();
            $name = $this->nullableString($body['name'] ?? null, 40);
            if ($name === null) throw new HttpError(422, 'Enter an academic year name.');
            $start = $this->nullableDate($body['starts_on'] ?? null);
            $end = $this->nullableDate($body['ends_on'] ?? null);
            if ($start && $end && $start > $end) throw new HttpError(422, 'Academic year end must follow its start.');
            $this->db->beginTransaction();
            try {
                $query = $this->db->prepare('INSERT INTO academic_years (name, starts_on, ends_on, status) VALUES (?, ?, ?, "planned")');
                $query->execute([$name, $start, $end]);
                $id = (int)$this->db->lastInsertId();
                $this->writeAudit($actor, 'academic_year_planned', 'academic_year', (string)$id, ['name' => $name]);
                $this->db->commit();
                Http::json(['academic_year_id' => $id], 201);
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                if ($error instanceof PDOException && (string)$error->getCode() === '23000') {
                    throw new HttpError(409, 'That academic year already exists.');
                }
                throw $error;
            }
        }
        if ($action === 'rollover' && $method === 'GET') {
            Auth::requireRole('super_admin');
            $year = $this->activeYear(true);
            $query = $this->db->prepare('SELECT e.student_id, e.section_id, st.full_name, st.admission_number, c.name AS class_name, sec.name AS section_name FROM student_enrollments e JOIN students st ON st.id = e.student_id JOIN sections sec ON sec.id = e.section_id JOIN classes c ON c.id = sec.class_id WHERE e.academic_year_id = ? AND e.status = "active" ORDER BY c.sort_order, sec.name, st.full_name');
            $query->execute([$year['id']]);
            Http::json(['source_year' => $year, 'students' => $query->fetchAll()]);
        }
        if ($action === 'rollover' && $method === 'POST') {
            $this->rolloverYear(Auth::requireRole('super_admin'), Http::body());
        }
        if ($action === 'catalog' && $method === 'GET') {
            Auth::requireRole('admin', 'super_admin');
            $years = $this->db->query('SELECT id, name, starts_on, ends_on, status FROM academic_years ORDER BY id DESC')->fetchAll();
            $classes = $this->db->query('SELECT id, name, sort_order, is_active FROM classes ORDER BY sort_order, name')->fetchAll();
            foreach ($classes as &$class) {
                $sections = $this->db->prepare('SELECT id, name, is_active FROM sections WHERE class_id = ? ORDER BY name');
                $sections->execute([$class['id']]);
                $class['sections'] = $sections->fetchAll();
            }
            unset($class);
            $subjects = $this->db->query('SELECT id, name, category, grading_mode, is_active FROM subjects ORDER BY name')->fetchAll();
            $gradeOptions = $this->db->query('SELECT subject_id, grade_value FROM subject_grade_options ORDER BY subject_id, sort_order')->fetchAll();
            $gradesBySubject = [];
            foreach ($gradeOptions as $option) $gradesBySubject[(int)$option['subject_id']][] = $option['grade_value'];
            foreach ($subjects as &$subject) $subject['grade_options'] = $gradesBySubject[(int)$subject['id']] ?? [];
            unset($subject);
            $gradingScale = $this->gradingScale();
            $users = $this->db->query("SELECT id, username, display_name, role, is_active FROM users WHERE role IN ('teacher','admin','super_admin') ORDER BY display_name")->fetchAll();
            $year = $this->activeYear();
            $offerings = [];
            if ($year) {
                $query = $this->db->prepare(
                    'SELECT so.id, so.academic_year_id, so.section_id, sec.name AS section_name,
                            sec.class_id, c.name AS class_name, so.subject_id, sub.name AS subject_name, so.is_active
                     FROM subject_offerings so JOIN sections sec ON sec.id = so.section_id
                     JOIN classes c ON c.id = sec.class_id JOIN subjects sub ON sub.id = so.subject_id
                     WHERE so.academic_year_id = ? ORDER BY sec.class_id, so.section_id, so.subject_id'
                );
                $query->execute([$year['id']]);
                $offerings = $query->fetchAll();
            }
            Http::json(['academic_years' => $years, 'active_academic_year' => $year, 'classes' => $classes, 'subjects' => $subjects, 'grading_scale' => $gradingScale, 'users' => $users, 'offerings' => $offerings]);
        }
        if ($action === 'catalog' && $method === 'PUT') {
            $actor = Auth::requireRole('super_admin');
            $this->saveSchoolCatalog($actor, Http::body());
        }
        if ($action === 'grading-scale' && $method === 'GET') {
            Auth::requireUser();
            Http::json(['grading_scale' => $this->gradingScale()]);
        }
        if ($action === 'grading-scale' && $method === 'PUT') {
            $actor = Auth::requireRole('super_admin');
            $this->saveGradingScale($actor, Http::body());
        }
        throw new HttpError(404, 'School setup endpoint was not found.');
    }

    private function saveGradingScale(array $actor, array $body): void
    {
        $this->validateImpactPreview($actor, 'grading', $body);
        $bands = $body['bands'] ?? null;
        if (!is_array($bands) || count($bands) < 1 || count($bands) > 20) {
            throw new HttpError(422, 'Configure between 1 and 20 numeric grade bands.');
        }

        $normalized = [];
        $labels = [];
        $thresholds = [];
        foreach ($bands as $band) {
            if (!is_array($band)) throw new HttpError(422, 'A numeric grade band is invalid.');
            $label = $this->nullableString($band['grade_label'] ?? null, 30);
            $minimum = filter_var($band['minimum_percentage'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($label === null || $minimum === false || !is_finite((float)$minimum)
                || $minimum < 0 || $minimum > 100
                || abs((float)$minimum * 100 - round((float)$minimum * 100)) > 0.000001) {
                throw new HttpError(422, 'Each grade band needs a label and a threshold from 0 to 100 with at most two decimal places.');
            }
            $labelKey = mb_strtolower($label);
            $thresholdKey = number_format((float)$minimum, 2, '.', '');
            if (isset($labels[$labelKey]) || isset($thresholds[$thresholdKey])) {
                throw new HttpError(422, 'Grade labels and percentage thresholds must be unique.');
            }
            $labels[$labelKey] = true;
            $thresholds[$thresholdKey] = true;
            $normalized[] = [
                'grade_label' => $label,
                'minimum_percentage' => (float)$minimum,
                'is_passing' => $this->booleanValue($band['is_passing'] ?? null, 'Passing status'),
            ];
        }
        if (!isset($thresholds['0.00'])) throw new HttpError(422, 'The grading scale must include a grade starting at 0%.');
        usort($normalized, static fn(array $left, array $right): int =>
            $right['minimum_percentage'] <=> $left['minimum_percentage']
        );

        $before = $this->gradingScale();
        $this->db->beginTransaction();
        try {
            $this->db->exec('DELETE FROM numeric_grade_bands');
            $insert = $this->db->prepare(
                'INSERT INTO numeric_grade_bands (grade_label, minimum_percentage, is_passing) VALUES (?, ?, ?)'
            );
            foreach ($normalized as $band) {
                $insert->execute([
                    $band['grade_label'],
                    number_format($band['minimum_percentage'], 2, '.', ''),
                    $band['is_passing'] ? 1 : 0,
                ]);
            }
            $this->writeAudit($actor, 'numeric_grading_scale_updated', 'grading_scale', null, [
                'before' => $before,
                'after' => $normalized,
            ]);
            $this->db->commit();
            Http::json(['success' => true, 'grading_scale' => $normalized]);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function admin(string $method, array $parts): void
    {
        $user = Auth::requireRole('admin', 'super_admin');
        if ($parts === ['admin','replace-teacher'] && $method === 'POST') {
            Auth::requireRole('super_admin');
            Http::json($this->replaceTeacher(Http::body()));
        }
        if (($parts[1] ?? '') === 'team-leads' && $method === 'GET') {
            $year = $this->activeYear();
            if (!$year) Http::json(['academic_year' => null, 'assignments' => []]);
            $query = $this->db->prepare(
                'SELECT lead.academic_year_id, lead.class_id, c.name AS class_name,
                        lead.subject_id, sub.name AS subject_name, lead.lead_teacher_id,
                        u.display_name AS lead_name,
                        CASE WHEN u.is_active = 1 AND u.role = "teacher" THEN 1 ELSE 0 END AS lead_is_active,
                        lead.starts_on, lead.ends_on
                 FROM teacher_subject_leads lead
                 JOIN classes c ON c.id = lead.class_id
                 JOIN subjects sub ON sub.id = lead.subject_id
                 JOIN users u ON u.id = lead.lead_teacher_id
                 WHERE lead.academic_year_id = ? AND lead.is_active = 1
                 ORDER BY c.sort_order, c.name, sub.name, u.display_name'
            );
            $query->execute([$year['id']]);
            Http::json(['academic_year' => $year, 'assignments' => $query->fetchAll()]);
        }
        if (($parts[1] ?? '') === 'team-leads' && $method === 'POST') {
            $this->saveSubjectLead($user, Http::body());
        }
        if (($parts[1] ?? '') === 'attendance-tracker' && $method === 'GET') {
            $this->adminAttendanceTracker();
        }
        if (($parts[1] ?? '') === 'analytics' && $method === 'GET') {
            $this->adminAnalytics();
        }
        if (($parts[1] ?? '') === 'assignment-summary' && $method === 'GET') {
            $yearId = isset($_GET['academic_year_id'])
                ? $this->positiveId($_GET['academic_year_id'], 'Academic year')
                : (int)($this->activeYear()['id'] ?? 0);
            Http::json($this->assignmentSummary($yearId));
        }
        if (($parts[1] ?? '') === 'assignment-history' && $method === 'GET') {
            $this->assignmentHistory();
        }
        if (($parts[1] ?? '') === 'assignment-rollover' && in_array($method, ['GET', 'POST'], true)) {
            if ($method === 'GET') $this->assignmentRolloverPreview();
            $this->applyAssignmentRollover($user, Http::body());
        }
        if (($parts[1] ?? '') === 'assignment-import' && $method === 'POST') {
            $this->importAssignments($user, Http::body());
        }
        if (($parts[1] ?? '') === 'users' && count($parts) === 2 && $method === 'GET') {
            Auth::requireRole('super_admin');
            $rows = $this->db->query("SELECT id, username, role, display_name, employee_number, email, is_active, must_change_password, last_login_at FROM users ORDER BY role, display_name")->fetchAll();
            $additional = [];
            foreach ($this->db->query('SELECT user_id,role FROM user_workspace_roles ORDER BY role') as $grant) $additional[$grant['user_id']][] = $grant['role'];
            foreach ($rows as &$row) $row['additional_workspaces'] = $additional[$row['id']] ?? [];
            unset($row);
            Http::json(['users' => $rows]);
        }
        if (($parts[1] ?? '') === 'users' && isset($parts[2], $parts[3])
            && $parts[3] === 'teacher-duties' && $method === 'GET') {
            Auth::requireRole('super_admin');
            $teacherId = $this->positiveId($parts[2], 'Teacher');
            $teacher = $this->db->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher'");
            $teacher->execute([$teacherId]);
            if (!$teacher->fetch()) throw new HttpError(404, 'Teacher account was not found.');
            Http::json(['duties' => $this->teacherDutySnapshot($teacherId)]);
        }
        if (($parts[1] ?? '') === 'historical-results' && $method === 'GET') {
            Auth::requireRole('super_admin');
            $query = $this->db->query(
                "SELECT rs.id AS result_set_id, rs.status, rs.current_revision, rs.academic_year_id, ay.name AS academic_year,
                        (SELECT COALESCE(MAX(review_event.id), 0) FROM result_approvals review_event WHERE review_event.result_set_id = rs.id) AS review_event,
                        rs.offering_id, so.subject_id, sub.name AS subject_name, sub.grading_mode, so.section_id, sec.name AS section_name,
                        sec.class_id, c.name AS class_name, rs.assessment_id, a.name AS assessment_name, a.mode AS assessment_mode,
                        r.id AS revision_id, r.revision_number, r.change_note, r.created_at AS revision_created_at,
                        rr.student_id, st.admission_number, st.full_name, rr.formative_marks, rr.summative_marks, rr.grade,
                        rr.exam_attendance, rr.award_note,rr.eligible_maximum,
                        MAX(CASE WHEN ac.component = 'fa' AND ac.is_included = 1 THEN ac.maximum_marks ELSE 0 END) AS fa_maximum,
                        MAX(CASE WHEN ac.component = 'sa' AND ac.is_included = 1 THEN ac.maximum_marks ELSE 0 END) AS sa_maximum
                 FROM result_sets rs
                 JOIN academic_years ay ON ay.id = rs.academic_year_id
                 JOIN subject_offerings so ON so.id = rs.offering_id
                 JOIN subjects sub ON sub.id = so.subject_id
                 JOIN sections sec ON sec.id = so.section_id
                 JOIN classes c ON c.id = sec.class_id
                 JOIN assessments a ON a.id = rs.assessment_id
                 LEFT JOIN result_revisions r ON r.result_set_id = rs.id AND r.revision_number = rs.current_revision
                 LEFT JOIN student_result_rows rr ON rr.revision_id = r.id
                 LEFT JOIN students st ON st.id = rr.student_id
                 LEFT JOIN assessment_components ac ON ac.assessment_id = a.id
                 GROUP BY rs.id, rs.status, rs.current_revision, rs.academic_year_id, ay.name, rs.offering_id,
                          so.subject_id, sub.name, sub.grading_mode, so.section_id, sec.name, sec.class_id, c.name,
                          rs.assessment_id, a.name, a.mode, r.id, r.revision_number, r.change_note, r.created_at,
                          rr.student_id, st.admission_number, st.full_name, rr.formative_marks, rr.summative_marks,
                          rr.grade, rr.exam_attendance, rr.award_note,rr.eligible_maximum
                 ORDER BY ay.starts_on DESC, ay.id DESC, c.sort_order, sec.name, sub.name, a.sort_order, st.full_name"
            );
            $results = $this->availableAssessmentRows($query->fetchAll());
            $options = $this->db->query('SELECT subject_id, grade_value FROM subject_grade_options ORDER BY subject_id, sort_order')->fetchAll();
            $gradesBySubject = [];
            foreach ($options as $option) $gradesBySubject[(int)$option['subject_id']][] = $option['grade_value'];
            foreach ($results as &$result) $result['grade_options'] = $gradesBySubject[(int)$result['subject_id']] ?? [];
            unset($result);
            Http::json(['results' => $this->exceptions->rows($results)]);
        }
        if (($parts[1] ?? '') === 'users' && $method === 'POST' && !isset($parts[2])) {
            Auth::requireRole('super_admin');
            $body = Http::body();
            $this->createUser($user, $body);
        }
        if (($parts[1] ?? '') === 'users' && isset($parts[2]) && $method === 'PATCH') {
            Auth::requireRole('super_admin');
            $this->updateUser($user, $this->positiveId($parts[2], 'User'), Http::body());
        }
        if (($parts[1] ?? '') === 'review' && $method === 'GET') {
            $activeYearId = (int)($this->activeYear()['id'] ?? 0);
            Http::requireMethod('GET');
            $query = $this->db->prepare(
                "SELECT rs.id, rs.offering_id, sub.grading_mode, rs.status, rs.current_revision, rs.submitted_at, u.display_name AS teacher_name,
                        ay.name AS academic_year, c.name AS class_name, sec.name AS section_name,
                        sub.name AS subject_name, a.name AS assessment_name, a.id AS assessment_id
                 FROM result_sets rs
                 JOIN subject_offerings so ON so.id = rs.offering_id
                 JOIN sections sec ON sec.id = so.section_id
                 JOIN classes c ON c.id = sec.class_id
                 JOIN subjects sub ON sub.id = so.subject_id
                 JOIN assessments a ON a.id = rs.assessment_id
                 JOIN users u ON u.id = rs.teacher_id
                 JOIN academic_years ay ON ay.id = rs.academic_year_id
                 WHERE rs.status = 'submitted'
                   AND (rs.academic_year_id <> ? OR rs.team_approved_at IS NOT NULL
                        OR rs.team_review_bypassed_at IS NOT NULL OR EXISTS (
                       SELECT 1 FROM teacher_subject_leads lead
                       WHERE lead.academic_year_id = rs.academic_year_id
                         AND lead.class_id = sec.class_id AND lead.subject_id = so.subject_id
                         AND lead.lead_teacher_id = rs.teacher_id AND lead.is_active = 1
                   ))
                 ORDER BY rs.submitted_at"
            );
            $query->execute([$activeYearId]);
            Http::json(['submissions' => $this->availableAssessmentRows($query->fetchAll())]);
        }
        if (($parts[1] ?? '') === 'assignments' && $method === 'GET') {
            $query = $this->db->query(
                'SELECT ta.id, ta.teacher_id, u.display_name AS teacher_name, u.username AS teacher_username,
                        so.id AS offering_id, so.academic_year_id,
                        so.section_id, sec.name AS section_name, sec.class_id, c.name AS class_name, so.is_active AS offering_is_active,
                        so.subject_id, sub.name AS subject_name, ta.is_active, u.is_active AS teacher_is_active, u.role AS teacher_role
                 FROM teacher_assignments ta JOIN users u ON u.id = ta.teacher_id
                 JOIN subject_offerings so ON so.id = ta.offering_id JOIN sections sec ON sec.id = so.section_id
                 JOIN classes c ON c.id = sec.class_id JOIN subjects sub ON sub.id = so.subject_id
                 ORDER BY u.display_name, c.sort_order, sec.name, sub.name'
            );
            Http::json(['assignments' => $query->fetchAll()]);
        }
        if (($parts[1] ?? '') === 'assignments' && count($parts) === 2 && $method === 'POST') {
            $body = Http::body();
            $this->saveAssignment($user, $body);
        }
        throw new HttpError(404, 'Admin endpoint was not found.');
    }

    private function assignmentSummary(int $yearId): array
    {
        if ($yearId < 1) return ['academic_year' => null, 'teachers' => [], 'conflicts' => [], 'team_turnaround' => []];
        $year = $this->academicYearById($yearId);
        $historical = $year['status'] !== 'active';
        $teachers = $this->db->query(
            "SELECT id AS teacher_id, display_name AS teacher_name, is_active
             FROM users WHERE role = 'teacher' ORDER BY display_name"
        )->fetchAll();
        $byTeacher = [];
        $teacherClassIds = $teacherSectionIds = $teacherOfferingIds = [];
        foreach ($teachers as $teacher) {
            $teacherId = (int)$teacher['teacher_id'];
            $byTeacher[$teacherId] = [
                'teacher_id' => (int)$teacher['teacher_id'],
                'teacher_name' => $teacher['teacher_name'],
                'is_active' => (int)$teacher['is_active'],
                'subject_offerings' => 0, 'classes' => 0, 'sections' => 0,
                'hrt_duties' => 0, 'subject_leads' => 0,
            ];
            $teacherClassIds[$teacherId] = [];
            $teacherSectionIds[$teacherId] = [];
            $teacherOfferingIds[$teacherId] = [];
        }
        $dateCondition = $historical
            ? 'COALESCE(ta.starts_on, DATE(ta.created_at)) <= ? AND (ta.ends_on IS NULL OR ta.ends_on >= ?)'
            : 'ta.is_active = 1 AND so.is_active = 1';
        $subjectQuery = $this->db->prepare(
            "SELECT DISTINCT ta.teacher_id, so.id AS offering_id,
                    sec.class_id, so.section_id
             FROM teacher_assignments ta
             JOIN subject_offerings so ON so.id = ta.offering_id
             JOIN sections sec ON sec.id = so.section_id
             WHERE so.academic_year_id = ? AND $dateCondition"
        );
        $subjectParams = $historical
            ? [$yearId, $year['ends_on'] ?? '9999-12-31', $year['starts_on'] ?? '1000-01-01']
            : [$yearId];
        $subjectQuery->execute($subjectParams);
        foreach ($subjectQuery->fetchAll() as $row) {
            if (!isset($byTeacher[(int)$row['teacher_id']])) continue;
            $teacherId = (int)$row['teacher_id'];
            $teacherOfferingIds[$teacherId][(int)$row['offering_id']] = true;
            $teacherClassIds[$teacherId][(int)$row['class_id']] = true;
            $teacherSectionIds[$teacherId][(int)$row['section_id']] = true;
        }
        $hrtCondition = $historical
            ? '(ha.starts_on IS NULL OR ha.starts_on <= ?) AND (ha.ends_on IS NULL OR ha.ends_on >= ?)'
            : 'ha.is_active = 1';
        $hrtQuery = $this->db->prepare(
            "SELECT ha.teacher_id, ha.section_id, sec.class_id
             FROM homeroom_assignments ha
             JOIN sections sec ON sec.id = ha.section_id
             WHERE ha.academic_year_id = ? AND $hrtCondition"
        );
        $hrtQuery->execute($historical
            ? [$yearId, $year['ends_on'] ?? '9999-12-31', $year['starts_on'] ?? '1000-01-01']
            : [$yearId]);
        foreach ($hrtQuery->fetchAll() as $row) {
            $teacherId = (int)$row['teacher_id'];
            if (!isset($byTeacher[$teacherId])) continue;
            $byTeacher[$teacherId]['hrt_duties']++;
            $teacherClassIds[$teacherId][(int)$row['class_id']] = true;
            $teacherSectionIds[$teacherId][(int)$row['section_id']] = true;
        }
        $temporaryHrtCondition = $historical
            ? 'coverage.starts_on <= ? AND coverage.ends_on >= ?'
            : 'coverage.ends_on >= CURDATE()';
        $temporaryHrtQuery = $this->db->prepare(
            "SELECT coverage.covering_teacher_id AS teacher_id,
                    coverage.section_id, sec.class_id
             FROM temporary_homeroom_coverages coverage
             JOIN sections sec ON sec.id = coverage.section_id
             WHERE coverage.academic_year_id = ? AND coverage.cancelled_at IS NULL
               AND $temporaryHrtCondition"
        );
        $temporaryHrtQuery->execute($historical
            ? [$yearId, $year['ends_on'] ?? '9999-12-31', $year['starts_on'] ?? '1000-01-01']
            : [$yearId]);
        foreach ($temporaryHrtQuery->fetchAll() as $row) {
            if (isset($byTeacher[(int)$row['teacher_id']])) {
                $teacherId = (int)$row['teacher_id'];
                $byTeacher[$teacherId]['hrt_duties']++;
                $teacherClassIds[$teacherId][(int)$row['class_id']] = true;
                $teacherSectionIds[$teacherId][(int)$row['section_id']] = true;
            }
        }
        $leadCondition = $historical
            ? '(lead.starts_on IS NULL OR lead.starts_on <= ?) AND (lead.ends_on IS NULL OR lead.ends_on >= ?)'
            : 'lead.is_active = 1';
        $leadQuery = $this->db->prepare(
            "SELECT lead.lead_teacher_id AS teacher_id, COUNT(*) AS duty_count FROM teacher_subject_leads lead
             WHERE lead.academic_year_id = ? AND $leadCondition GROUP BY lead.lead_teacher_id"
        );
        $leadQuery->execute($historical
            ? [$yearId, $year['ends_on'] ?? '9999-12-31', $year['starts_on'] ?? '1000-01-01']
            : [$yearId]);
        foreach ($leadQuery->fetchAll() as $row) {
            if (isset($byTeacher[(int)$row['teacher_id']])) $byTeacher[(int)$row['teacher_id']]['subject_leads'] = (int)$row['duty_count'];
        }

        $conflicts = $hrtConflicts = [];
        if (!$historical) {
            $conflictQuery = $this->db->prepare(
                'SELECT so.id AS offering_id, c.name AS class_name, sec.name AS section_name,
                        sub.name AS subject_name, COUNT(DISTINCT ta.teacher_id) AS teacher_count,
                        GROUP_CONCAT(DISTINCT u.display_name ORDER BY u.display_name SEPARATOR ", ") AS teacher_names
                 FROM subject_offerings so
                 JOIN sections sec ON sec.id = so.section_id
                 JOIN classes c ON c.id = sec.class_id
                 JOIN subjects sub ON sub.id = so.subject_id
                 JOIN teacher_assignments ta ON ta.offering_id = so.id AND ta.is_active = 1
                 JOIN users u ON u.id = ta.teacher_id AND u.is_active = 1 AND u.role = "teacher"
                 WHERE so.academic_year_id = ? AND so.is_active = 1
                 GROUP BY so.id, c.name, sec.name, sub.name HAVING COUNT(DISTINCT ta.teacher_id) > 1'
            );
            $conflictQuery->execute([$yearId]);
            $conflicts = $conflictQuery->fetchAll();
            $hrtConflictQuery = $this->db->prepare(
                'SELECT "section" AS conflict_type, sec.name AS section_name, c.name AS class_name,
                        COUNT(DISTINCT ha.teacher_id) AS assignment_count,
                        GROUP_CONCAT(DISTINCT u.display_name ORDER BY u.display_name SEPARATOR ", ") AS teacher_names
                 FROM homeroom_assignments ha
                 JOIN sections sec ON sec.id = ha.section_id
                 JOIN classes c ON c.id = sec.class_id
                 JOIN users u ON u.id = ha.teacher_id AND u.is_active = 1 AND u.role = "teacher"
                 WHERE ha.academic_year_id = ? AND ha.is_active = 1
                 GROUP BY sec.id, sec.name, c.name HAVING COUNT(DISTINCT ha.teacher_id) > 1
                 UNION ALL
                 SELECT "teacher" AS conflict_type, GROUP_CONCAT(DISTINCT sec.name ORDER BY sec.name SEPARATOR ", ") AS section_name,
                        GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ", ") AS class_name,
                        COUNT(DISTINCT ha.section_id) AS assignment_count,
                        u.display_name AS teacher_names
                 FROM homeroom_assignments ha
                 JOIN sections sec ON sec.id = ha.section_id
                 JOIN classes c ON c.id = sec.class_id
                 JOIN users u ON u.id = ha.teacher_id AND u.is_active = 1 AND u.role = "teacher"
                 WHERE ha.academic_year_id = ? AND ha.is_active = 1
                 GROUP BY ha.teacher_id, u.display_name HAVING COUNT(DISTINCT ha.section_id) > 1'
            );
            $hrtConflictQuery->execute([$yearId, $yearId]);
            $hrtConflicts = $hrtConflictQuery->fetchAll();
        }
        $turnaroundQuery = $this->db->prepare(
            "SELECT approval.reviewer_id AS teacher_id, reviewer.display_name AS teacher_name,
                    COUNT(*) AS reviewed_count,
                    ROUND(AVG(TIMESTAMPDIFF(MINUTE, result.submitted_at, approval.created_at)), 1) AS average_minutes
             FROM result_approvals approval
             JOIN result_sets result ON result.id = approval.result_set_id
             JOIN users reviewer ON reviewer.id = approval.reviewer_id
             WHERE result.academic_year_id = ? AND approval.created_at >= result.submitted_at
               AND (approval.action = 'team_approved'
                    OR (approval.action = 'returned' AND reviewer.role = 'teacher'))
             GROUP BY approval.reviewer_id, reviewer.display_name
             ORDER BY reviewer.display_name"
        );
        $turnaroundQuery->execute([$yearId]);
        foreach ($byTeacher as $teacherId => &$teacher) {
            $teacher['subject_offerings'] = count($teacherOfferingIds[$teacherId]);
            $teacher['classes'] = count($teacherClassIds[$teacherId]);
            $teacher['sections'] = count($teacherSectionIds[$teacherId]);
        }
        unset($teacher);
        return [
            'academic_year' => $year,
            'teachers' => array_values($byTeacher),
            'conflicts' => $conflicts,
            'hrt_conflicts' => $hrtConflicts,
            'team_turnaround' => $turnaroundQuery->fetchAll(),
        ];
    }

    private function assignmentHistory(): void
    {
        $limit = max(1, min(200, (int)($_GET['limit'] ?? 50)));
        $where = [
            "ae.action IN ('teacher_assignment_changed','teacher_assignment_removed','teacher_assignments_imported','homeroom_assignment_changed','homeroom_assignment_removed','homeroom_assignment_transferred','homeroom_assignment_copied','temporary_homeroom_coverage_created','temporary_homeroom_coverage_cancelled','temporary_homeroom_coverage_transferred','subject_team_lead_assigned','subject_team_lead_removed','subject_team_lead_transferred','subject_team_lead_copied','teacher_duties_transferred','teacher_assignments_rolled_over','unfinished_result_handed_over')",
        ];
        $params = [];
        if (isset($_GET['before_id'])) {
            $where[] = 'ae.id < ?';
            $params[] = $this->positiveId($_GET['before_id'], 'History cursor');
        }
        $search = $this->nullableString($_GET['search'] ?? null, 200);
        if ($search !== null) {
            $where[] = '(LOWER(actor.display_name) LIKE ? OR LOWER(ae.action) LIKE ? OR LOWER(ae.details) LIKE ?)';
            $pattern = '%' . mb_strtolower($search) . '%';
            array_push($params, $pattern, $pattern, $pattern);
        }
        $query = $this->db->prepare(
            'SELECT ae.id, ae.action, ae.entity_type, ae.entity_id, ae.details, ae.created_at,
                    ae.actor_role, COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ae.details, \'$.actor_display_name\')), actor.display_name) AS actor_name
             FROM audit_events ae LEFT JOIN users actor ON actor.id = ae.actor_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY ae.id DESC LIMIT ?'
        );
        foreach ($params as $index => $value) $query->bindValue($index + 1, $value);
        $query->bindValue(count($params) + 1, $limit + 1, PDO::PARAM_INT);
        $query->execute();
        $events = $query->fetchAll();
        $more = count($events) > $limit;
        if ($more) array_pop($events);
        Http::json(['events' => $events, 'next_cursor' => $more && $events ? (int)$events[count($events) - 1]['id'] : null]);
    }

    private function importAssignments(array $actor, array $body): void
    {
        $rows = $body['assignments'] ?? null;
        if (!is_array($rows) || $rows === [] || count($rows) > 500) {
            throw new HttpError(422, 'Import between 1 and 500 subject assignment rows.');
        }
        $activeYearId = (int)($this->activeYear()['id'] ?? 0);
        if (!$activeYearId) throw new HttpError(422, 'An active academic year is required to import assignments.');
        $assignments = [];
        foreach ($rows as $row) {
            if (!is_array($row)) throw new HttpError(422, 'An assignment import row is invalid.');
            $offeringId = $this->positiveId($row['offering_id'] ?? null, 'Subject offering');
            $teacherId = $this->positiveId($row['teacher_id'] ?? null, 'Teacher');
            if (isset($assignments[$offeringId]) && $assignments[$offeringId] !== $teacherId) {
                throw new HttpError(422, 'The CSV assigns one offering to multiple teachers.');
            }
            $assignments[$offeringId] = $teacherId;
        }
        ksort($assignments, SORT_NUMERIC);
        $teacherIds = array_values(array_unique(array_values($assignments)));
        sort($teacherIds, SORT_NUMERIC);
        $this->db->beginTransaction();
        try {
            $yearLock = $this->db->prepare('SELECT id FROM academic_years WHERE id = ? AND status = "active" FOR UPDATE');
            $yearLock->execute([$activeYearId]);
            if (!$yearLock->fetchColumn()) throw new HttpError(409, 'The active academic year changed. Reload and retry.');
            $teacherLock = $this->db->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher' AND is_active = 1 FOR UPDATE");
            foreach ($teacherIds as $teacherId) {
                $teacherLock->execute([$teacherId]);
                if (!$teacherLock->fetchColumn()) throw new HttpError(422, 'Every imported teacher must have an active teacher account.');
            }
            $offeringLock = $this->db->prepare(
                'SELECT id FROM subject_offerings WHERE id = ? AND academic_year_id = ? AND is_active = 1 FOR UPDATE'
            );
            foreach ($assignments as $offeringId => $teacherId) {
                $offeringLock->execute([$offeringId, $activeYearId]);
                if (!$offeringLock->fetchColumn()) throw new HttpError(422, 'An imported subject offering is unavailable in the active academic year.');
                $this->writeTeacherAssignment($actor, (int)$offeringId, $teacherId, true);
            }
            $this->writeAudit($actor, 'teacher_assignments_imported', 'academic_year', (string)$activeYearId, [
                'assignment_count' => count($assignments), 'teacher_count' => count($teacherIds),
            ]);
            $this->db->commit();
            Http::json(['success' => true, 'assignment_count' => count($assignments)]);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function assignmentRolloverPlan(int $sourceYearId, int $targetYearId): array
    {
        if ($sourceYearId === $targetYearId) throw new HttpError(422, 'Choose a different source academic year.');
        $source = $this->academicYearById($sourceYearId);
        $target = $this->academicYearById($targetYearId);
        if ($target['status'] !== 'active') throw new HttpError(409, 'Assignments can only be copied into the active academic year.');
        $plan = ['subject' => [], 'homeroom' => [], 'lead' => [], 'skipped' => [
            'inactive_teacher' => 0, 'missing_offering' => 0, 'existing_assignment' => 0, 'hrt_conflict' => 0, 'existing_lead' => 0,
        ]];
        $subjectRows = $this->db->prepare(
            'SELECT source.teacher_id, source_offering.id AS source_offering_id,
                    target_offering.id AS target_offering_id, teacher.display_name
             FROM teacher_assignments source
             JOIN subject_offerings source_offering ON source_offering.id = source.offering_id
             JOIN sections source_section ON source_section.id = source_offering.section_id
             JOIN users teacher ON teacher.id = source.teacher_id
             LEFT JOIN subject_offerings target_offering
               ON target_offering.academic_year_id = ? AND target_offering.section_id = source_offering.section_id
              AND target_offering.subject_id = source_offering.subject_id AND target_offering.is_active = 1
             WHERE source_offering.academic_year_id = ? AND source.is_active = 1
             ORDER BY source_offering.id'
        );
        $subjectRows->execute([$targetYearId, $sourceYearId]);
        foreach ($subjectRows->fetchAll() as $row) {
            if ($row['target_offering_id'] === null) {
                $plan['skipped']['missing_offering']++;
                continue;
            }
            if ($row['teacher_id'] && !$this->isActiveTeacher((int)$row['teacher_id'])) {
                $plan['skipped']['inactive_teacher']++;
                continue;
            }
            $assigned = $this->db->prepare('SELECT 1 FROM teacher_assignments WHERE offering_id = ? AND is_active = 1 LIMIT 1');
            $assigned->execute([$row['target_offering_id']]);
            if ($assigned->fetchColumn()) {
                $plan['skipped']['existing_assignment']++;
                continue;
            }
            $plan['subject'][] = ['offering_id' => (int)$row['target_offering_id'], 'teacher_id' => (int)$row['teacher_id']];
        }

        $targetHrtTeachers = [];
        $targetHrtSections = [];
        $targetHrtQuery = $this->db->prepare('SELECT section_id, teacher_id FROM homeroom_assignments WHERE academic_year_id = ? AND is_active = 1');
        $targetHrtQuery->execute([$targetYearId]);
        foreach ($targetHrtQuery->fetchAll() as $row) {
            $targetHrtSections[(int)$row['section_id']] = true;
            $targetHrtTeachers[(int)$row['teacher_id']] = true;
        }
        $sourceHrt = $this->db->prepare(
            'SELECT teacher_id, section_id FROM homeroom_assignments WHERE academic_year_id = ? AND is_active = 1 ORDER BY section_id'
        );
        $sourceHrt->execute([$sourceYearId]);
        foreach ($sourceHrt->fetchAll() as $row) {
            $teacherId = (int)$row['teacher_id'];
            $sectionId = (int)$row['section_id'];
            if (!$this->isActiveTeacher($teacherId)) {
                $plan['skipped']['inactive_teacher']++;
            } elseif (isset($targetHrtSections[$sectionId]) || isset($targetHrtTeachers[$teacherId])) {
                $plan['skipped']['hrt_conflict']++;
            } else {
                $plan['homeroom'][] = ['section_id' => $sectionId, 'teacher_id' => $teacherId];
                $targetHrtSections[$sectionId] = true;
                $targetHrtTeachers[$teacherId] = true;
            }
        }

        $targetLeads = $this->db->prepare(
            'SELECT class_id, subject_id FROM teacher_subject_leads WHERE academic_year_id = ? AND is_active = 1'
        );
        $targetLeads->execute([$targetYearId]);
        $targetLeadKeys = [];
        foreach ($targetLeads->fetchAll() as $row) $targetLeadKeys[$row['class_id'] . ':' . $row['subject_id']] = true;
        $targetOfferings = $this->db->prepare(
            'SELECT DISTINCT sec.class_id, offering.subject_id
             FROM subject_offerings offering
             JOIN sections sec ON sec.id = offering.section_id
             WHERE offering.academic_year_id = ? AND offering.is_active = 1'
        );
        $targetOfferings->execute([$targetYearId]);
        $targetOfferingKeys = [];
        foreach ($targetOfferings->fetchAll() as $row) $targetOfferingKeys[$row['class_id'] . ':' . $row['subject_id']] = true;
        $sourceLeads = $this->db->prepare(
            'SELECT lead_teacher_id, class_id, subject_id FROM teacher_subject_leads
             WHERE academic_year_id = ? AND is_active = 1 ORDER BY class_id, subject_id'
        );
        $sourceLeads->execute([$sourceYearId]);
        foreach ($sourceLeads->fetchAll() as $row) {
            $key = $row['class_id'] . ':' . $row['subject_id'];
            if (!$this->isActiveTeacher((int)$row['lead_teacher_id'])) {
                $plan['skipped']['inactive_teacher']++;
            } elseif (!isset($targetOfferingKeys[$key])) {
                $plan['skipped']['missing_offering']++;
            } elseif (isset($targetLeadKeys[$key])) {
                $plan['skipped']['existing_lead']++;
            } else {
                $plan['lead'][] = [
                    'lead_teacher_id' => (int)$row['lead_teacher_id'],
                    'class_id' => (int)$row['class_id'], 'subject_id' => (int)$row['subject_id'],
                ];
                $targetLeadKeys[$key] = true;
            }
        }
        $plan['source_year'] = $source;
        $plan['target_year'] = $target;
        $plan['counts'] = [
            'subject' => count($plan['subject']), 'homeroom' => count($plan['homeroom']), 'lead' => count($plan['lead']),
        ];
        return $plan;
    }

    private function isActiveTeacher(int $teacherId): bool
    {
        $query = $this->db->prepare("SELECT 1 FROM users WHERE id = ? AND role = 'teacher' AND is_active = 1");
        $query->execute([$teacherId]);
        return (bool)$query->fetchColumn();
    }

    private function assignmentRolloverPreview(): void
    {
        $target = $this->activeYear();
        $years = $this->db->query(
            'SELECT id, name, starts_on, ends_on, status FROM academic_years ORDER BY starts_on DESC, id DESC'
        )->fetchAll();
        $preview = null;
        if (isset($_GET['source_year_id']) && $_GET['source_year_id'] !== '') {
            if (!$target) throw new HttpError(409, 'Create and activate an academic year before copying assignments.');
            $plan = $this->assignmentRolloverPlan(
                $this->positiveId($_GET['source_year_id'], 'Source academic year'),
                (int)$target['id']
            );
            $preview = [
                'source_year' => $plan['source_year'],
                'target_year' => $plan['target_year'],
                'counts' => $plan['counts'],
                'skipped' => $plan['skipped'],
            ];
        }
        Http::json(['target_year' => $target, 'academic_years' => $years, 'preview' => $preview]);
    }

    private function applyAssignmentRollover(array $actor, array $body): void
    {
        $sourceYearId = $this->positiveId($body['source_year_id'] ?? null, 'Source academic year');
        $target = $this->activeYear(true);
        $targetYearId = (int)$target['id'];
        $this->db->beginTransaction();
        try {
            $yearLock = $this->db->prepare('SELECT id, status FROM academic_years WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
            $yearLock->execute([$sourceYearId, $targetYearId]);
            if (count($yearLock->fetchAll()) !== 2) throw new HttpError(404, 'One of the selected academic years no longer exists.');
            $plan = $this->assignmentRolloverPlan($sourceYearId, $targetYearId);
            foreach ($plan['subject'] as $row) $this->writeTeacherAssignment($actor, $row['offering_id'], $row['teacher_id'], true);
            foreach ($plan['homeroom'] as $row) {
                $this->db->prepare(
                    'INSERT INTO homeroom_assignments (academic_year_id, section_id, teacher_id, is_active, starts_on)
                     VALUES (?, ?, ?, 1, CURDATE())'
                )->execute([$targetYearId, $row['section_id'], $row['teacher_id']]);
                $this->writeAudit($actor, 'homeroom_assignment_copied', 'homeroom_assignment',
                    $targetYearId . ':' . $row['section_id'], ['source_year_id' => $sourceYearId, 'teacher_id' => $row['teacher_id']]);
            }
            foreach ($plan['lead'] as $row) {
                $this->db->prepare(
                    'INSERT INTO teacher_subject_leads
                        (academic_year_id, class_id, subject_id, lead_teacher_id, is_active, starts_on, assigned_by, updated_by)
                     VALUES (?, ?, ?, ?, 1, CURDATE(), ?, ?)'
                )->execute([$targetYearId, $row['class_id'], $row['subject_id'], $row['lead_teacher_id'], $actor['id'], $actor['id']]);
                $this->writeAudit($actor, 'subject_team_lead_copied', 'teacher_subject_lead',
                    $targetYearId . ':' . $row['class_id'] . ':' . $row['subject_id'], [
                        'source_year_id' => $sourceYearId, 'lead_teacher_id' => $row['lead_teacher_id'],
                    ]);
            }
            $this->writeAudit($actor, 'teacher_assignments_rolled_over', 'academic_year', (string)$targetYearId, [
                'source_year_id' => $sourceYearId, 'copied' => $plan['counts'], 'skipped' => $plan['skipped'],
            ]);
            $this->db->commit();
            Http::json(['success' => true, 'copied' => $plan['counts'], 'skipped' => $plan['skipped']]);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function adminAttendanceTracker(): void
    {
        $year = $this->activeYear();
        if (!$year) Http::json(['academic_year' => null, 'sections' => []]);

        $query = $this->db->prepare(
            'SELECT c.name AS class_name, sec.id AS section_id, sec.name AS section_name,
                    teacher.display_name AS hrt_name, a.id AS assessment_id, a.name AS assessment_name,
                    COALESCE(roster.student_count, 0) AS student_count,
                    saved.id AS attendance_id,
                    saver.display_name AS saved_by,
                    (SELECT COUNT(*) FROM assessment_attendance_rows ar
                     JOIN student_enrollments e ON e.student_id = ar.student_id
                         AND e.academic_year_id = y.id AND e.section_id = sec.id AND e.status = "active"
                     WHERE ar.attendance_id = saved.id) AS students_saved
             FROM academic_years y
             JOIN classes c ON c.is_active = 1
             JOIN sections sec ON sec.class_id = c.id AND sec.is_active = 1
             LEFT JOIN users teacher ON teacher.id = COALESCE(
                 (SELECT cover.covering_teacher_id FROM temporary_homeroom_coverages cover
                  JOIN users substitute ON substitute.id = cover.covering_teacher_id
                      AND substitute.is_active = 1 AND substitute.role = "teacher"
                  WHERE cover.academic_year_id = y.id AND cover.section_id = sec.id
                    AND cover.cancelled_at IS NULL AND cover.starts_on <= CURDATE() AND cover.ends_on >= CURDATE()
                  ORDER BY cover.id DESC LIMIT 1),
                 (SELECT h.teacher_id FROM homeroom_assignments h
                  JOIN users u ON u.id = h.teacher_id AND u.is_active = 1 AND u.role = "teacher"
                  WHERE h.academic_year_id = y.id AND h.section_id = sec.id AND h.is_active = 1
                  ORDER BY h.id DESC LIMIT 1)
             )
             LEFT JOIN (
                 SELECT academic_year_id, section_id, COUNT(*) AS student_count
                 FROM student_enrollments WHERE academic_year_id = ? AND status = "active"
                 GROUP BY academic_year_id, section_id
             ) roster ON roster.academic_year_id = y.id AND roster.section_id = sec.id
             LEFT JOIN exam_structure_versions v ON v.id = (
                 SELECT latest.id FROM exam_structure_versions latest
                 WHERE latest.academic_year_id = y.id AND latest.class_id = c.id
                 ORDER BY latest.version_number DESC LIMIT 1
             )
             LEFT JOIN assessments a ON a.structure_version_id = v.id
             LEFT JOIN assessment_attendance saved ON saved.id = (
                 SELECT aa.id FROM assessment_attendance aa
                 JOIN assessments prior ON prior.id = aa.assessment_id AND prior.stable_key = a.stable_key
                 JOIN exam_structure_versions pv ON pv.id = prior.structure_version_id
                     AND pv.academic_year_id = y.id AND pv.class_id = c.id
                 WHERE aa.academic_year_id = y.id AND aa.section_id = sec.id
                 ORDER BY (aa.assessment_id = a.id) DESC, aa.updated_at DESC, aa.id DESC LIMIT 1
             )
             LEFT JOIN users saver ON saver.id = saved.updated_by
             WHERE y.id = ?
             ORDER BY c.sort_order, c.name, sec.name, a.sort_order, a.id'
        );
        $query->execute([$year['id'], $year['id']]);
        Http::json(['academic_year' => $year['name'], 'sections' => $query->fetchAll()]);
    }

    private function adminAnalytics(): void
    {
        Http::requireMethod('GET');
        Auth::requireRole('admin', 'super_admin');

        $years = $this->db->query('SELECT id, name, starts_on, ends_on, status FROM academic_years ORDER BY id DESC')->fetchAll();
        $activeYear = $this->activeYear();
        $defaultYearId = (int)($activeYear['id'] ?? ($years[0]['id'] ?? 0));
        if ($defaultYearId < 1) {
            Http::json([
                'academic_years' => [],
                'active_academic_year' => null,
                'classes' => [],
                'sections' => [],
                'teachers' => [],
                'students' => [],
                'results' => [],
                'grading_scale' => $this->gradingScale(),
            ]);
        }

        $yearId = isset($_GET['academic_year_id'])
            ? $this->positiveId($_GET['academic_year_id'], 'Academic year')
            : $defaultYearId;
        $year = $this->academicYearById($yearId);
        $classId = isset($_GET['class_id']) && $_GET['class_id'] !== ''
            ? $this->positiveId($_GET['class_id'], 'Class')
            : null;
        $sectionId = isset($_GET['section_id']) && $_GET['section_id'] !== ''
            ? $this->positiveId($_GET['section_id'], 'Section')
            : null;
        if ($sectionId !== null && $classId !== null) {
            $section = $this->db->prepare('SELECT 1 FROM sections WHERE id = ? AND class_id = ?');
            $section->execute([$sectionId, $classId]);
            if (!$section->fetchColumn()) throw new HttpError(422, 'The selected section does not belong to the selected class.');
        }

        $classes = $this->db->query('SELECT id, name, sort_order FROM classes ORDER BY sort_order, name')->fetchAll();
        $sections = $this->db->query('SELECT id, class_id, name FROM sections ORDER BY class_id, name')->fetchAll();
        $assignmentFilters = 'so.academic_year_id = ?';
        $assignmentActivity = $yearId === (int)($activeYear['id'] ?? 0)
            ? ' AND ta.is_active = 1' : '';
        if ($assignmentActivity !== '') $assignmentFilters .= ' AND so.is_active = 1';
        $assignmentParams = [$yearId];
        if ($sectionId !== null) {
            $assignmentFilters .= ' AND so.section_id = ?';
            $assignmentParams[] = $sectionId;
        }
        $sectionFilter = $classId !== null ? ' AND sec.class_id = ?' : '';
        if ($classId !== null) $assignmentParams[] = $classId;
        $teacherQuery = $this->db->prepare(
            "SELECT u.id, u.display_name, u.username, u.employee_number, u.is_active,
                    COUNT(DISTINCT CASE WHEN sec.id IS NOT NULL THEN so.id END) AS assignment_count
             FROM users u
             LEFT JOIN teacher_assignments ta ON ta.teacher_id = u.id$assignmentActivity
             LEFT JOIN subject_offerings so ON so.id = ta.offering_id AND $assignmentFilters
             LEFT JOIN sections sec ON sec.id = so.section_id$sectionFilter
             WHERE u.role = 'teacher'
             GROUP BY u.id, u.display_name, u.username, u.employee_number, u.is_active
             ORDER BY u.display_name"
        );
        $teacherQuery->execute($assignmentParams);
        $teachers = $teacherQuery->fetchAll();

        $studentWhere = 'e.academic_year_id = ?';
        $studentParams = [$yearId];
        if ($classId !== null) {
            $studentWhere .= ' AND sec.class_id = ?';
            $studentParams[] = $classId;
        }
        if ($sectionId !== null) {
            $studentWhere .= ' AND e.section_id = ?';
            $studentParams[] = $sectionId;
        }
        $studentQuery = $this->db->prepare(
            "SELECT st.id, st.admission_number, st.full_name, e.status AS enrollment_status,
                    e.section_id, sec.name AS section_name, c.id AS class_id, c.name AS class_name
             FROM student_enrollments e
             JOIN students st ON st.id = e.student_id
             JOIN sections sec ON sec.id = e.section_id
             JOIN classes c ON c.id = sec.class_id
             WHERE $studentWhere
             ORDER BY c.sort_order, sec.name, st.full_name"
        );
        $studentQuery->execute($studentParams);
        $students = $studentQuery->fetchAll();

        $outcomes = $this->approvedAnalyticsRows($yearId, $classId, $sectionId);
        Http::json([
            'academic_years' => $years,
            'active_academic_year' => $activeYear,
            'selected_academic_year' => $year,
            'classes' => $classes,
            'sections' => $sections,
            'teachers' => $teachers,
            'students' => $students,
            'results' => $outcomes['numeric'],
            'grade_results' => $outcomes['grades'],
            'grading_scale' => $this->gradingScale(),
        ]);
    }

    private function approvedAnalyticsRows(?int $yearId, ?int $classId, ?int $sectionId, ?int $studentId = null): array
    {
        $resultWhere = "rs.status = 'approved'";
        $resultParams = [];
        if ($yearId !== null) {
            $resultWhere .= ' AND rs.academic_year_id = ?';
            $resultParams[] = $yearId;
        }
        if ($studentId === null) {
            $resultWhere .= " AND rr.exam_attendance <> 'new_student'";
        } else {
            $resultWhere .= ' AND rr.student_id = ?';
            $resultParams[] = $studentId;
        }
        if ($classId !== null) {
            $resultWhere .= ' AND c.id = ?';
            $resultParams[] = $classId;
        }
        if ($sectionId !== null) {
            $resultWhere .= ' AND so.section_id = ?';
            $resultParams[] = $sectionId;
        }
        $resultWhere .= ' AND ' . $this->latestLogicalResultSql();
        $detailColumns = $studentId === null ? '' : ', rs.academic_year_id, y.name AS academic_year, sub.grading_mode, rr.teacher_comment';
        $resultQuery = $this->db->prepare(
            "SELECT rs.id AS result_set_id,rs.offering_id, rs.teacher_id, teacher.display_name AS teacher_name,
                    c.id AS class_id, c.name AS class_name, so.section_id, sec.name AS section_name,
                    so.subject_id, sub.name AS subject_name, a.id AS assessment_id, a.stable_key AS assessment_key, a.name AS assessment_name,
                    a.type AS assessment_type, a.mode AS assessment_mode, a.sort_order AS assessment_order,
                    version.version_number AS structure_version_number, c.sort_order AS class_order, rs.approved_at $detailColumns,
                    st.id AS student_id, st.admission_number, st.full_name,
                    rr.formative_marks, rr.summative_marks, rr.grade, rr.effective_percentage, rr.eligible_maximum,
                    rr.exam_attendance, enrollment.status AS enrollment_status,
                    component_max.formative_maximum, component_max.summative_maximum
             FROM result_sets rs
             JOIN subject_offerings so ON so.id = rs.offering_id
             JOIN sections sec ON sec.id = so.section_id
             JOIN classes c ON c.id = sec.class_id
             JOIN subjects sub ON sub.id = so.subject_id AND sub.grading_mode = 'marks'
             JOIN assessments a ON a.id = rs.assessment_id
             JOIN exam_structure_versions version ON version.id = a.structure_version_id
             JOIN academic_years y ON y.id = rs.academic_year_id
             JOIN users teacher ON teacher.id = rs.teacher_id
             JOIN result_revisions r ON r.result_set_id = rs.id AND r.revision_number = rs.current_revision
             JOIN student_result_rows rr ON rr.revision_id = r.id
             JOIN students st ON st.id = rr.student_id
             LEFT JOIN student_enrollments enrollment
               ON enrollment.student_id = st.id AND enrollment.academic_year_id = rs.academic_year_id
              AND enrollment.section_id = so.section_id
             LEFT JOIN (
                 SELECT assessment_id,
                        MAX(CASE WHEN component = 'fa' AND is_included = 1 THEN maximum_marks ELSE 0 END) AS formative_maximum,
                        MAX(CASE WHEN component = 'sa' AND is_included = 1 THEN maximum_marks ELSE 0 END) AS summative_maximum
                 FROM assessment_components
                 GROUP BY assessment_id
             ) component_max ON component_max.assessment_id = a.id
             WHERE $resultWhere
             ORDER BY c.sort_order, sec.name, sub.name, a.sort_order, st.full_name"
        );
        $resultQuery->execute($resultParams);
        $numericRows = $resultQuery->fetchAll();
        $gradeQuery = $this->db->prepare(str_replace("sub.grading_mode = 'marks'", "sub.grading_mode = 'grade'", $resultQuery->queryString));
        $gradeQuery->execute($resultParams);
        $numericRows = $this->availableAssessmentRows($numericRows);
        $gradeRows = $this->availableAssessmentRows($gradeQuery->fetchAll());
        return $studentId === null
            ? ['numeric' => $this->scoredExceptionRows($numericRows), 'grades' => $this->scoredExceptionRows($gradeRows)]
            : ['numeric' => $this->exceptions->rows($numericRows), 'grades' => $this->exceptions->rows($gradeRows)];
    }

    private function teachers(string $method, array $parts): void
    {
        if (($parts[1] ?? '') === 'homeroom-coverages' && $method === 'GET') {
            $user = Auth::requireRole('teacher', 'admin', 'super_admin');
            $year = $this->activeYear();
            if (!$year) Http::json(['academic_year' => null, 'coverages' => []]);
            $teacherFilter = '';
            $params = [$year['id']];
            if ($user['role'] === 'teacher') {
                $teacherFilter = ' AND (coverage.covering_teacher_id = ? OR coverage.regular_teacher_id = ?)';
                $params[] = $user['id'];
                $params[] = $user['id'];
            }
            $query = $this->db->prepare(
                'SELECT coverage.id, coverage.academic_year_id, coverage.section_id, sec.class_id,
                        c.name AS class_name, sec.name AS section_name,
                        coverage.regular_teacher_id, regular.display_name AS regular_teacher_name,
                        coverage.covering_teacher_id, covering.display_name AS covering_teacher_name,
                        coverage.starts_on, coverage.ends_on, coverage.reason
                 FROM temporary_homeroom_coverages coverage
                 JOIN academic_years year ON year.id = coverage.academic_year_id AND year.status = "active"
                 JOIN sections sec ON sec.id = coverage.section_id
                 JOIN classes c ON c.id = sec.class_id
                 JOIN users regular ON regular.id = coverage.regular_teacher_id
                 JOIN users covering ON covering.id = coverage.covering_teacher_id
                 WHERE coverage.academic_year_id = ? AND coverage.cancelled_at IS NULL' . $teacherFilter . '
                 ORDER BY coverage.starts_on, c.sort_order, sec.name'
            );
            $query->execute($params);
            Http::json(['academic_year' => $year, 'coverages' => $query->fetchAll()]);
        }
        if (($parts[1] ?? '') === 'team-review' && $method === 'GET') {
            $teacher = Auth::requireRole('teacher');
            $year = $this->activeYear();
            if (!$year) Http::json(['is_team_lead' => false, 'academic_year' => null, 'submissions' => []]);
            $leadCheck = $this->db->prepare(
                'SELECT 1 FROM teacher_subject_leads
                 WHERE academic_year_id = ? AND lead_teacher_id = ? AND is_active = 1 LIMIT 1'
            );
            $leadCheck->execute([$year['id'], $teacher['id']]);
            if (!$leadCheck->fetchColumn()) {
                Http::json(['is_team_lead' => false, 'academic_year' => $year, 'submissions' => []]);
            }
            $logicalResultSql = $this->latestLogicalResultSql();
            $query = $this->db->prepare(
                "SELECT rs.id, rs.status, rs.current_revision, rs.submitted_at, rs.team_approved_at,
                        rs.team_review_bypassed_at,
                        (SELECT COALESCE(MAX(approval.id), 0) FROM result_approvals approval WHERE approval.result_set_id = rs.id) AS review_event,
                        rs.teacher_id, u.display_name AS teacher_name, rs.offering_id,
                        so.subject_id, sub.name AS subject_name, so.section_id, sec.name AS section_name,
                        sec.class_id, c.name AS class_name, rs.assessment_id,
                        a.stable_key AS assessment_stable_key, a.name AS assessment_name,
                        a.mode AS assessment_mode, a.teacher_comments AS saved_teacher_comments,
                        CASE WHEN fa.is_included = 1 THEN fa.maximum_marks ELSE 0 END AS fa_maximum,
                        CASE WHEN sa.is_included = 1 THEN sa.maximum_marks ELSE 0 END AS sa_maximum,
                        r.id AS revision_id, r.revision_number, st.id AS student_id,
                        st.admission_number, st.full_name, rr.formative_marks, rr.summative_marks,
                        rr.exam_attendance, rr.grade, rr.effective_percentage, rr.eligible_maximum,
                        rr.award_note, rr.teacher_comment, sub.grading_mode
                 FROM result_sets rs
                 JOIN subject_offerings so ON so.id = rs.offering_id
                 JOIN sections sec ON sec.id = so.section_id
                 JOIN teacher_subject_leads lead ON lead.academic_year_id = rs.academic_year_id
                    AND lead.class_id = sec.class_id
                    AND lead.subject_id = so.subject_id AND lead.lead_teacher_id = ? AND lead.is_active = 1
                 JOIN classes c ON c.id = sec.class_id
                 JOIN subjects sub ON sub.id = so.subject_id
                 JOIN users u ON u.id = rs.teacher_id
                 JOIN assessments a ON a.id = rs.assessment_id
                 LEFT JOIN assessment_components fa ON fa.assessment_id = a.id AND fa.component = 'fa'
                 LEFT JOIN assessment_components sa ON sa.assessment_id = a.id AND sa.component = 'sa'
                 LEFT JOIN result_revisions r ON r.result_set_id = rs.id AND r.revision_number = rs.current_revision
                 LEFT JOIN student_result_rows rr ON rr.revision_id = r.id
                 LEFT JOIN students st ON st.id = rr.student_id
                 WHERE rs.academic_year_id = ? AND rs.status = 'submitted' AND rs.team_approved_at IS NULL
                   AND rs.team_review_bypassed_at IS NULL
                   AND rs.teacher_id <> ? AND ($logicalResultSql)
                 ORDER BY c.sort_order, sec.name, sub.name, a.sort_order, u.display_name, st.full_name"
            );
            $query->execute([$teacher['id'], $year['id'], $teacher['id']]);
            $rows = $this->exceptions->rows($this->availableAssessmentRows($query->fetchAll()));
            foreach ($rows as &$row) {
                $row['review_due_at'] = $this->teamReviewDueAt((string)$row['submitted_at']);
            }
            unset($row);
            Http::json(['is_team_lead' => true, 'academic_year' => $year, 'submissions' => $rows]);
        }
        if (($parts[1] ?? '') === 'years' && $method === 'GET') {
            $user = Auth::requireRole('teacher', 'admin', 'super_admin');
            $params = [];
            $teacherFilter = '';
            if ($user['role'] === 'teacher') {
                $teacherFilter = ' WHERE ta.teacher_id = ? OR ha.teacher_id = ?
                    OR EXISTS (SELECT 1 FROM temporary_homeroom_coverages coverage
                        WHERE coverage.academic_year_id = ay.id AND coverage.covering_teacher_id = ?
                          AND ay.status = "active"
                          AND coverage.cancelled_at IS NULL
                          AND coverage.starts_on <= CURDATE() AND coverage.ends_on >= CURDATE())';
                $params[] = $user['id'];
                $params[] = $user['id'];
                $params[] = $user['id'];
            }
            $query = $this->db->prepare(
                'SELECT DISTINCT ay.id, ay.name, ay.starts_on, ay.ends_on, ay.status
                 FROM academic_years ay
                 LEFT JOIN subject_offerings so ON so.academic_year_id = ay.id
                 LEFT JOIN teacher_assignments ta ON ta.offering_id = so.id
                 LEFT JOIN homeroom_assignments ha ON ha.academic_year_id = ay.id' . $teacherFilter . '
                 ORDER BY (ay.status = "active") DESC, ay.starts_on DESC, ay.id DESC'
            );
            $query->execute($params);
            Http::json(['academic_years' => $query->fetchAll()]);
        }
        if (($parts[1] ?? '') === 'assignments' && $method === 'GET') {
            $user = Auth::requireRole('teacher', 'admin', 'super_admin');
            $activeYear = $this->activeYear();
            $yearId = isset($_GET['academic_year_id'])
                ? $this->positiveId($_GET['academic_year_id'], 'Academic year')
                : (int)($activeYear['id'] ?? 0);
            $yearQuery = $this->db->prepare('SELECT id, name, starts_on, ends_on, status FROM academic_years WHERE id = ?');
            $yearQuery->execute([$yearId]);
            $year = $yearQuery->fetch();
            if (!$year) throw new HttpError(404, 'Academic year was not found.');
            $params = [$year['id'] ?? 0];
            $teacherFilter = '';
            if ($user['role'] === 'teacher') {
                $teacherFilter = ' AND ta.teacher_id = ?';
                $params[] = $user['id'];
            }
            $activeAssignmentFilter = (int)$year['id'] === (int)($activeYear['id'] ?? 0)
                ? ' AND ta.is_active = 1 AND so.is_active = 1'
                : '';
            $query = $this->db->prepare(
                'SELECT ta.teacher_id, u.display_name AS teacher_name, so.academic_year_id,
                        so.id AS offering_id, so.section_id, sec.name AS section_name,
                        sec.class_id, c.name AS class_name, so.subject_id, sub.name AS subject_name, sub.grading_mode
                 FROM teacher_assignments ta JOIN users u ON u.id = ta.teacher_id
                 JOIN subject_offerings so ON so.id = ta.offering_id
                 JOIN sections sec ON sec.id = so.section_id
                 JOIN classes c ON c.id = sec.class_id
                 JOIN subjects sub ON sub.id = so.subject_id
                 WHERE so.academic_year_id = ?' . $activeAssignmentFilter . $teacherFilter . '
                 ORDER BY c.sort_order, sec.name, sub.name'
            );
            $query->execute($params);
            Http::json(['academic_year' => $year, 'assignments' => $query->fetchAll()]);
        }
        if (($parts[1] ?? '') === 'homeroom' && $method === 'GET') {
            $user = Auth::requireRole('teacher', 'admin', 'super_admin');
            $params = [];
            $teacherFilter = '';
            if ($user['role'] === 'teacher') {
                $teacherFilter = ' AND ha.teacher_id = ?';
                $params[] = $user['id'];
            }
            $query = $this->db->prepare(
                'SELECT ha.id, ha.academic_year_id, ha.section_id, sec.class_id, ha.teacher_id, ha.is_active,
                        u.display_name AS teacher_name, sec.name AS section_name, c.name AS class_name
                 FROM homeroom_assignments ha JOIN users u ON u.id = ha.teacher_id
                 JOIN sections sec ON sec.id = ha.section_id JOIN classes c ON c.id = sec.class_id
                 JOIN academic_years ay ON ay.id = ha.academic_year_id
                 WHERE ha.is_active = 1 AND ay.status = "active" AND u.is_active = 1 AND u.role = "teacher"' . $teacherFilter . ' ORDER BY c.sort_order, sec.name'
            );
            $query->execute($params);
            Http::json(['homeroom_assignments' => $query->fetchAll()]);
        }
        Auth::requireRole('admin', 'super_admin');
        if (($parts[1] ?? '') === 'homeroom-coverages' && $method === 'POST') {
            $this->saveTemporaryHomeroomCoverage(Auth::requireRole('admin', 'super_admin'), Http::body());
        }
        if (($parts[1] ?? '') === 'homeroom' && $method === 'POST') {
            $actor = Auth::requireRole('admin', 'super_admin');
            $body = Http::body();
            $teacherId = $this->positiveId($body['teacher_id'] ?? null, 'Teacher');
            $sectionId = $this->positiveId($body['section_id'] ?? null, 'Section');
            $yearId = $this->positiveId($body['academic_year_id'] ?? $this->activeYear()['id'] ?? null, 'Academic year');
            $active = array_key_exists('is_active', $body)
                ? $this->booleanValue($body['is_active'], 'Assignment status')
                : true;
            $teacher = $this->db->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher' AND (? = 0 OR is_active = 1)");
            $teacher->execute([$teacherId, $active ? 1 : 0]);
            if (!$teacher->fetch()) throw new HttpError(422, $active ? 'Select an active teacher.' : 'Select an existing teacher account.');
            $section = $this->db->prepare('SELECT id FROM sections WHERE id = ? AND is_active = 1');
            $section->execute([$sectionId]);
            if (!$section->fetch()) throw new HttpError(422, 'Select an active section.');
            $year = $this->db->prepare('SELECT id FROM academic_years WHERE id = ?');
            $year->execute([$yearId]);
            if (!$year->fetch()) throw new HttpError(422, 'Select an existing academic year.');
            $this->db->beginTransaction();
            try {
                $yearLock = $this->db->prepare('SELECT id FROM academic_years WHERE id = ? FOR UPDATE');
                $yearLock->execute([$yearId]);
                $beforeAssignments = $this->db->prepare('SELECT section_id, teacher_id, is_active FROM homeroom_assignments WHERE academic_year_id = ? AND (section_id = ? OR teacher_id = ?)');
                $beforeAssignments->execute([$yearId, $sectionId, $teacherId]);
                $homeroomBefore = $beforeAssignments->fetchAll();
                if ($active) {
                    $removeSection = $this->db->prepare('UPDATE homeroom_assignments SET is_active = 0, ends_on = CURDATE() WHERE academic_year_id = ? AND section_id = ? AND is_active = 1');
                    $removeSection->execute([$yearId, $sectionId]);
                    $removeTeacher = $this->db->prepare('UPDATE homeroom_assignments SET is_active = 0, ends_on = CURDATE() WHERE academic_year_id = ? AND teacher_id = ? AND is_active = 1');
                    $removeTeacher->execute([$yearId, $teacherId]);
                }
                $save = $this->db->prepare(
                    'INSERT INTO homeroom_assignments (academic_year_id, section_id, teacher_id, is_active, starts_on, ends_on)
                     VALUES (?, ?, ?, ?, IF(? = 1, CURDATE(), NULL), IF(? = 1, NULL, CURDATE()))
                     ON DUPLICATE KEY UPDATE is_active = VALUES(is_active), starts_on = VALUES(starts_on), ends_on = VALUES(ends_on)'
                );
                $save->execute([$yearId, $sectionId, $teacherId, $active ? 1 : 0, $active ? 1 : 0, $active ? 1 : 0]);
                $find = $this->db->prepare('SELECT id FROM homeroom_assignments WHERE academic_year_id = ? AND section_id = ? AND teacher_id = ?');
                $find->execute([$yearId, $sectionId, $teacherId]);
                $assignmentId = (string)$find->fetchColumn();
                $this->writeAudit($actor, $active ? 'homeroom_assignment_changed' : 'homeroom_assignment_removed', 'homeroom_assignment', $assignmentId, [
                    'before' => $homeroomBefore, 'after' => ['academic_year_id' => $yearId, 'section_id' => $sectionId, 'teacher_id' => $teacherId, 'is_active' => $active],
                ]);
                $this->db->commit();
                Http::json(['success' => true], $active ? 201 : 200);
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $error;
            }
        }
        throw new HttpError(404, 'Teacher endpoint was not found.');
    }

    private function exams(string $method, array $parts): void
    {
        if ($method === 'GET') {
            $user = Auth::requireUser();
            $yearId = isset($_GET['academic_year_id']) ? $this->positiveId($_GET['academic_year_id'], 'Academic year') : (int)($this->activeYear()['id'] ?? 0);
            $activeYearId = (int)($this->activeYear()['id'] ?? 0);
            $classId = isset($_GET['class_id']) ? $this->positiveId($_GET['class_id'], 'Class') : null;
            $params = [$yearId];
            $where = 'v.academic_year_id = ?';
            if ($classId !== null) { $where .= ' AND v.class_id = ?'; $params[] = $classId; }
            if ($user['role'] === 'teacher') {
                $assignmentActiveFilter = $yearId === $activeYearId ? ' AND ta.is_active = 1 AND so.is_active = 1' : '';
                $homeroomActiveFilter = $yearId === $activeYearId ? ' AND ha.is_active = 1' : '';
                $where .= ' AND (
                    EXISTS (
                        SELECT 1 FROM subject_offerings so
                        JOIN teacher_assignments ta ON ta.offering_id = so.id
                        WHERE so.academic_year_id = v.academic_year_id
                          AND so.section_id IN (SELECT id FROM sections WHERE class_id = v.class_id)
                          AND ta.teacher_id = ?' . $assignmentActiveFilter . '
                    )
                    OR EXISTS (
                        SELECT 1 FROM homeroom_assignments ha
                        JOIN sections homeroom_section ON homeroom_section.id = ha.section_id
                        WHERE ha.academic_year_id = v.academic_year_id
                          AND homeroom_section.class_id = v.class_id
                          AND ha.teacher_id = ?' . $homeroomActiveFilter . '
                    )
                    OR EXISTS (
                        SELECT 1 FROM temporary_homeroom_coverages coverage
                        JOIN sections cover_section ON cover_section.id = coverage.section_id
                        JOIN academic_years cover_year ON cover_year.id = coverage.academic_year_id AND cover_year.status = "active"
                        WHERE coverage.academic_year_id = v.academic_year_id
                          AND cover_section.class_id = v.class_id
                          AND coverage.covering_teacher_id = ?
                          AND coverage.cancelled_at IS NULL
                          AND coverage.starts_on <= CURDATE() AND coverage.ends_on >= CURDATE()
                    )
                )';
                $params[] = $user['id'];
                $params[] = $user['id'];
                $params[] = $user['id'];
            } else {
                Auth::requireRole('admin', 'super_admin');
            }
            $query = $this->db->prepare(
                "SELECT v.id AS structure_version_id, v.academic_year_id, v.class_id, v.version_number,
                        a.id AS assessment_id, a.stable_key, a.type, a.name, a.sort_order, a.mode, a.is_active, a.teacher_comments, a.entry_deadline,
                        ac.component, ac.is_included, ac.maximum_marks,
                        src.source_assessment_id, src.component AS source_component, src.method, src.weight_percent,
                        source_a.stable_key AS source_stable_key, source_a.type AS source_type,
                        source_a.name AS source_name, source_v.version_number AS source_version_number
                 FROM exam_structure_versions v JOIN assessments a ON a.structure_version_id = v.id
                 LEFT JOIN assessment_components ac ON ac.assessment_id = a.id
                 LEFT JOIN assessment_calculation_sources src ON src.target_assessment_id = a.id AND src.component = ac.component
                 LEFT JOIN assessments source_a ON source_a.id = src.source_assessment_id
                 LEFT JOIN exam_structure_versions source_v ON source_v.id = source_a.structure_version_id
                 WHERE $where ORDER BY v.class_id, v.version_number DESC, a.sort_order, ac.component, src.sort_order"
            );
            $query->execute($params);
            $structures = $query->fetchAll();
            $assessmentIds = array_values(array_unique(array_map(
                static fn(array $row): int => (int)$row['assessment_id'],
                $structures
            )));
            if ($assessmentIds !== []) {
                $placeholders = implode(', ', array_fill(0, count($assessmentIds), '?'));
                $blendSources = $this->db->prepare(
                    "SELECT source.target_assessment_id, source.source_assessment_id,
                            source.weight_percent, source_assessment.stable_key AS source_stable_key,
                            source_assessment.name AS source_name
                     FROM assessment_overall_blend_sources source
                     JOIN assessments source_assessment ON source_assessment.id = source.source_assessment_id
                     WHERE source.target_assessment_id IN ($placeholders)
                     ORDER BY source.target_assessment_id, source.sort_order"
                );
                $blendSources->execute($assessmentIds);
                $blendByAssessment = [];
                foreach ($blendSources->fetchAll() as $source) {
                    $blendByAssessment[(int)$source['target_assessment_id']][] = $source;
                }
                $assignedBlendSources = [];
                foreach ($structures as &$structureRow) {
                    $assessmentId = (int)$structureRow['assessment_id'];
                    $structureRow['overall_blend_sources'] = [];
                    if (isset($assignedBlendSources[$assessmentId])) continue;
                    $structureRow['overall_blend_sources'] = $blendByAssessment[$assessmentId] ?? [];
                    $assignedBlendSources[$assessmentId] = true;
                }
                unset($structureRow);
            }
            $completedQuery = $this->db->prepare(
                "SELECT DISTINCT a.id AS assessment_id, a.stable_key, a.type, a.name, a.sort_order,
                        v.id AS structure_version_id, v.version_number,
                        MAX(CASE WHEN ac.component = 'fa' THEN ac.maximum_marks END) AS fa_maximum_marks,
                        MAX(CASE WHEN ac.component = 'sa' THEN ac.maximum_marks END) AS sa_maximum_marks,
                        MAX(CASE WHEN ac.component = 'fa' THEN ac.is_included END) AS fa_included,
                        MAX(CASE WHEN ac.component = 'sa' THEN ac.is_included END) AS sa_included,
                        COUNT(DISTINCT CASE WHEN rs.status = 'approved' THEN rs.offering_id END) AS approved_offerings
                 FROM assessments a
                 JOIN exam_structure_versions v ON v.id = a.structure_version_id
                 JOIN assessment_components ac ON ac.assessment_id = a.id
                 JOIN result_sets rs ON rs.assessment_id = a.id
                 JOIN (
                     SELECT so.academic_year_id, sec.class_id, COUNT(*) AS total_offerings
                     FROM subject_offerings so
                     JOIN sections sec ON sec.id = so.section_id
                     WHERE so.is_active = 1
                     GROUP BY so.academic_year_id, sec.class_id
                 ) offering_counts ON offering_counts.academic_year_id = v.academic_year_id
                     AND offering_counts.class_id = v.class_id
                 WHERE v.academic_year_id = ? AND v.class_id = ? AND rs.status = 'approved'
                 GROUP BY a.id, a.stable_key, a.type, a.name, a.sort_order, v.id, v.version_number
                 HAVING COUNT(DISTINCT CASE WHEN rs.status = 'approved' THEN rs.offering_id END) = MAX(offering_counts.total_offerings)
                     AND COUNT(DISTINCT CASE WHEN rs.status = 'approved' THEN rs.offering_id END) > 0
                 ORDER BY v.version_number, a.sort_order"
            );
            $completed = [];
            if ($classId !== null) {
                $completedQuery->execute([$yearId, $classId]);
                $completed = $completedQuery->fetchAll();
            }
            $availability = $this->assessmentAvailability();
            $includeRemoved = ($_GET['include_removed'] ?? '') === '1';
            if ($includeRemoved) Auth::requireRole('super_admin');
            foreach ($structures as &$row) {
                $row['is_removed'] = isset($availability['removed'][(int)$row['assessment_id']]);
                $row['is_disabled'] = isset($availability['blocked'][(int)$row['assessment_id']]);
                $row['numeric_disabled'] = $row['is_disabled'];
            }
            unset($row);
            foreach ($completed as &$row) $row['is_disabled'] = isset($availability['blocked'][(int)$row['assessment_id']]);
            unset($row);
            if (!$includeRemoved) {
                $structures = array_values(array_filter($structures, static fn(array $row): bool => !$row['is_removed']));
                $completed = $this->availableAssessmentRows($completed);
            }
            $latestVersion = $this->db->prepare('SELECT COALESCE(MAX(version_number), 0) FROM exam_structure_versions WHERE academic_year_id = ? AND class_id = ?');
            $latestVersion->execute([$yearId, $classId]);
            Http::json(['assessment_structure' => $structures, 'completed_assessments' => $completed, 'latest_version_number' => (int)$latestVersion->fetchColumn()]);
        }
        if (($parts[2] ?? '') === 'deadline' && count($parts) === 3 && $method === 'PATCH') {
            $actor = Auth::requireRole('admin', 'super_admin');
            $id = $this->positiveId($parts[1], 'Assessment');
            $body = Http::body();
            if (!array_key_exists('entry_deadline', $body)) throw new HttpError(422, 'An entry deadline or null is required.');
            $deadline = $this->nullableDateTime($body['entry_deadline']);
            $this->db->beginTransaction();
            try {
                $this->requireAvailableAssessment($id);
                $query = $this->db->prepare(
                    'SELECT a.entry_deadline FROM assessments a
                     JOIN exam_structure_versions v ON v.id = a.structure_version_id
                     JOIN academic_years ay ON ay.id = v.academic_year_id
                     WHERE a.id = ? AND ay.status = "active"
                       AND v.version_number = (SELECT MAX(latest.version_number) FROM exam_structure_versions latest
                           WHERE latest.academic_year_id = v.academic_year_id AND latest.class_id = v.class_id)
                     FOR UPDATE'
                );
                $query->execute([$id]);
                $assessment = $query->fetch();
                if (!$assessment) throw new HttpError(409, 'Deadlines may only be changed for the current assessment structure in the active academic year.');
                $this->db->prepare('UPDATE assessments SET entry_deadline = ? WHERE id = ?')->execute([$deadline, $id]);
                $this->writeAudit($actor, 'assessment_deadline_updated', 'assessment', (string)$id, [
                    'before' => ['entry_deadline' => $assessment['entry_deadline']], 'after' => ['entry_deadline' => $deadline],
                ]);
                $this->db->commit();
                Http::json(['success' => true, 'entry_deadline' => $deadline]);
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $error;
            }
        }
        if (($parts[1] ?? '') === 'structure' && $method === 'PUT') {
            $actor = Auth::requireRole('super_admin');
            $this->saveStructure($actor, Http::body());
        }
        throw new HttpError(404, 'Assessment endpoint was not found.');
    }

    private function results(string $method, array $parts): void
    {
        if ($method === 'GET' && count($parts) === 1) {
            $user = Auth::requireUser();
            $activeYear = $this->activeYear();
            $yearId = isset($_GET['academic_year_id'])
                ? $this->positiveId($_GET['academic_year_id'], 'Academic year')
                : (int)($activeYear['id'] ?? 0);
            if ($yearId > 0) {
                $yearQuery = $this->db->prepare('SELECT id FROM academic_years WHERE id = ?');
                $yearQuery->execute([$yearId]);
                if (!$yearQuery->fetch()) throw new HttpError(404, 'Academic year was not found.');
            }
            $where = 'rs.academic_year_id = ?';
            $params = [$yearId];
            if ($user['role'] === 'teacher') {
                $assignmentActivity = $yearId === (int)($activeYear['id'] ?? 0)
                    ? ' AND assigned.is_active = 1 AND assigned_offering.is_active = 1' : '';
                $where .= ' AND EXISTS (
                    SELECT 1
                    FROM teacher_assignments assigned
                    JOIN subject_offerings assigned_offering ON assigned_offering.id = assigned.offering_id
                    WHERE assigned.teacher_id = ? AND assigned_offering.section_id = so.section_id
                      AND assigned_offering.academic_year_id = rs.academic_year_id' . $assignmentActivity . '
                ) AND (rs.teacher_id = ? OR rs.status = "approved")';
                $params[] = $user['id'];
                $params[] = $user['id'];
                if ($yearId !== (int)($activeYear['id'] ?? 0)) {
                    $assignment = $this->db->prepare(
                        'SELECT 1 FROM teacher_assignments ta JOIN subject_offerings so ON so.id = ta.offering_id
                         WHERE ta.teacher_id = ? AND so.academic_year_id = ? LIMIT 1'
                    );
                    $assignment->execute([$user['id'], $yearId]);
                    if (!$assignment->fetch()) throw new HttpError(403, 'You are not assigned to this academic year.');
                }
            } else {
                Auth::requireRole('admin', 'super_admin');
                if (($user['role'] ?? '') === 'admin') $where .= " AND rs.status IN ('submitted', 'returned', 'approved')";
            }
            $logicalResultSql = $this->latestLogicalResultSql();
            if (($_GET['view'] ?? '') === 'tracker') {
                Auth::requireRole('admin','super_admin');
                // Select the newest saved structure before considering review status.
                $summary = $this->db->prepare(
                    "SELECT rs.id, rs.status, rs.submitted_at, rs.offering_id, rs.assessment_id,
                            a.stable_key AS assessment_stable_key, teacher.display_name AS teacher_name,
                            rs.team_approved_at, rs.team_review_bypassed_at,
                            EXISTS (SELECT 1 FROM teacher_subject_leads tl WHERE tl.academic_year_id=rs.academic_year_id
                                AND tl.class_id=sec.class_id AND tl.subject_id=so.subject_id
                                AND tl.lead_teacher_id=rs.teacher_id AND tl.is_active=1) AS teacher_is_subject_lead,
                            CASE WHEN rs.status = 'submitted' THEN
                                (SELECT COUNT(*) FROM student_result_rows sr WHERE sr.revision_id = r.id AND sr.exam_attendance = 'new_student')
                                ELSE 0 END AS new_student_count
                     FROM result_sets rs JOIN assessments a ON a.id = rs.assessment_id
                     JOIN users teacher ON teacher.id = rs.teacher_id
                     JOIN subject_offerings so ON so.id=rs.offering_id
                     JOIN sections sec ON sec.id=so.section_id
                     JOIN result_revisions r ON r.result_set_id = rs.id AND r.revision_number = rs.current_revision
                     WHERE $where AND $logicalResultSql"
                );
                $summary->execute($params);
                Http::json(['results'=>$this->availableAssessmentRows($summary->fetchAll())]);
            }
            if (isset($_GET['review_id'])) {
                Auth::requireRole('admin','super_admin');
                $where .= " AND rs.id = ? AND $logicalResultSql";
                $params[] = $this->positiveId($_GET['review_id'], 'Result');
            }
            $query = $this->db->prepare(
                "SELECT rs.id, rs.status, rs.current_revision, rs.submitted_at, rs.team_approved_at,
                rs.team_review_bypassed_at,
                        rs.approved_at, rs.updated_at, rs.review_note,
                        (SELECT COALESCE(MAX(review_event.id), 0) FROM result_approvals review_event WHERE review_event.result_set_id = rs.id) AS review_event,
                        ($logicalResultSql) AS is_current_logical_result,
                        rs.teacher_id, teacher.display_name AS teacher_name, approver.display_name AS approved_by,
                        EXISTS (SELECT 1 FROM teacher_subject_leads own_lead
                            WHERE own_lead.academic_year_id = rs.academic_year_id
                              AND own_lead.class_id = sec.class_id AND own_lead.subject_id = so.subject_id
                              AND own_lead.lead_teacher_id = rs.teacher_id AND own_lead.is_active = 1) AS teacher_is_subject_lead,
                        (SELECT MAX(return_event.id) FROM result_approvals return_event WHERE return_event.result_set_id = rs.id AND return_event.action = 'returned') AS return_event_id,
                        rs.offering_id, so.subject_id, sub.name AS subject_name, so.section_id, sec.class_id,
                        rs.assessment_id, a.stable_key AS assessment_stable_key, a.name AS assessment_name, a.mode AS assessment_mode,
                        a.teacher_comments AS saved_teacher_comments,
                        CASE WHEN saved_fa.is_included = 1 THEN saved_fa.maximum_marks ELSE 0 END AS fa_maximum,
                        CASE WHEN saved_sa.is_included = 1 THEN saved_sa.maximum_marks ELSE 0 END AS sa_maximum,
                        r.id AS revision_id, r.revision_number,
                        r.source, r.change_note, st.id AS student_id, st.admission_number, st.full_name,
                        rr.formative_marks, rr.summative_marks, rr.exam_attendance, rr.grade, rr.effective_percentage, rr.eligible_maximum, rr.award_note, rr.teacher_comment,
                        sub.grading_mode, structure_conflict.status AS structure_conflict_status,
                        structure_conflict.reason AS structure_conflict_reason
                 FROM result_sets rs JOIN users teacher ON teacher.id = rs.teacher_id
                 JOIN subject_offerings so ON so.id = rs.offering_id
                 JOIN sections sec ON sec.id = so.section_id
                 JOIN subjects sub ON sub.id = so.subject_id
                 JOIN assessments a ON a.id = rs.assessment_id
                 LEFT JOIN assessment_components saved_fa ON saved_fa.assessment_id = a.id AND saved_fa.component = 'fa'
                 LEFT JOIN assessment_components saved_sa ON saved_sa.assessment_id = a.id AND saved_sa.component = 'sa'
                 LEFT JOIN result_revisions r ON r.result_set_id = rs.id AND r.revision_number = rs.current_revision
                 LEFT JOIN student_result_rows rr ON rr.revision_id = r.id
                 LEFT JOIN students st ON st.id = rr.student_id
                 LEFT JOIN users approver ON approver.id = rs.approved_by
                 LEFT JOIN result_structure_conflicts structure_conflict ON structure_conflict.result_set_id = rs.id
                 WHERE $where ORDER BY rs.id, st.full_name"
            );
            $query->execute($params);
            Http::json(['results' => $this->exceptions->rows($this->availableAssessmentRows($query->fetchAll()))]);
        }
        if (isset($parts[1]) && ($parts[2] ?? '') === 'resolve-structure' && $method === 'POST') {
            $actor = Auth::requireRole('teacher');
            $resultId = $this->positiveId($parts[1], 'Result');
            $body = Http::body();
            $note = $this->nullableString($body['note'] ?? null, 1000);
            $this->db->beginTransaction();
            try {
                $conflict = $this->db->prepare(
                    "SELECT conflict.id FROM result_structure_conflicts conflict
                     JOIN result_sets rs ON rs.id = conflict.result_set_id
                     WHERE rs.id = ? AND rs.teacher_id = ? AND conflict.status = 'pending'
                     FOR UPDATE"
                );
                $conflict->execute([$resultId, $actor['id']]);
                $conflictId = $conflict->fetchColumn();
                if (!$conflictId) throw new HttpError(404, 'Pending structure conflict was not found for this teacher.');
                $this->db->prepare(
                    "UPDATE result_structure_conflicts
                     SET status = 'resolved', resolution_note = ?, resolved_by = ?, resolved_at = UTC_TIMESTAMP()
                     WHERE id = ?"
                )->execute([$note, $actor['id'], $conflictId]);
                $this->writeAudit($actor, 'result_structure_conflict_resolved', 'result_set', (string)$resultId, [
                    'resolution' => 'old_revision_preserved_new_structure_selected',
                    'note' => $note,
                ]);
                $this->db->commit();
                Http::json(['success' => true]);
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $error;
            }
        }
        if (($parts[1] ?? '') === 'drafts' && $method === 'PUT') {
            $actor = Auth::requireRole('teacher');
            $this->saveDraft($actor, Http::body());
        }
        if (isset($parts[1]) && isset($parts[2]) && $parts[2] === 'submit' && $method === 'POST') {
            $actor = Auth::requireRole('teacher');
            $this->submitResult($actor, $this->positiveId($parts[1], 'Result'), Http::body());
        }
        if (isset($parts[1]) && isset($parts[2]) && $parts[1] === 'admin' && $method === 'POST') {
            $actor = Auth::requireRole('admin', 'super_admin');
            $id = $this->positiveId($parts[2], 'Result');
            $this->reviewResult($actor, $id, Http::body());
        }
        if (isset($parts[1]) && ($parts[2] ?? '') === 'team-review' && $method === 'POST') {
            $actor = Auth::requireRole('teacher');
            $this->reviewResult($actor, $this->positiveId($parts[1], 'Result'), Http::body(), true);
        }
        if (($parts[1] ?? '') === 'attendance-cases' && $method === 'GET') {
            Auth::requireRole('admin', 'super_admin');
            $status = $_GET['status'] ?? 'pending';
            if (!in_array($status, ['pending', 'resolved', 'all'], true)) throw new HttpError(422, 'Case status filter is invalid.');
            $where = $status === 'all' ? '' : 'WHERE ec.status = ?';
            $query = $this->db->prepare(
                "SELECT ec.id, ec.result_set_id, ec.revision_id, ec.student_id, ec.attendance_status, ec.status,
                        ec.awarded_fa, ec.awarded_sa, ec.awarded_grade, ec.decision_note, ec.created_at, rs.assessment_id, st.full_name, st.admission_number,
                        c.name AS class_name, sec.name AS section_name, so.subject_id, sub.name AS subject_name, sub.grading_mode,
                        a.name AS assessment_name, u.display_name AS teacher_name,
                        (SELECT maximum_marks FROM assessment_components WHERE assessment_id = a.id AND component = 'fa' AND is_included = 1) AS fa_maximum,
                        (SELECT maximum_marks FROM assessment_components WHERE assessment_id = a.id AND component = 'sa' AND is_included = 1) AS sa_maximum
                 FROM exam_attendance_cases ec JOIN students st ON st.id = ec.student_id
                 JOIN result_sets rs ON rs.id = ec.result_set_id JOIN subject_offerings so ON so.id = rs.offering_id
                 JOIN sections sec ON sec.id = so.section_id JOIN classes c ON c.id = sec.class_id
                 JOIN subjects sub ON sub.id = so.subject_id JOIN assessments a ON a.id = rs.assessment_id
                 JOIN users u ON u.id = rs.teacher_id
                 $where ORDER BY ec.status, ec.created_at DESC"
            );
            $query->execute($status === 'all' ? [] : [$status]);
            $cases = $this->availableAssessmentRows($query->fetchAll());
            $grades = $this->db->query('SELECT subject_id, grade_value FROM subject_grade_options ORDER BY subject_id, sort_order')->fetchAll();
            $gradesBySubject = [];
            foreach ($grades as $grade) $gradesBySubject[(int)$grade['subject_id']][] = $grade['grade_value'];
            foreach ($cases as &$case) {
                $case['grade_options'] = $gradesBySubject[(int)$case['subject_id']] ?? [];
            }
            unset($case);
            Http::json(['cases' => $cases]);
        }
        if (isset($parts[1]) && $parts[1] === 'attendance-cases' && isset($parts[2]) && $method === 'POST') {
            $actor = Auth::requireRole('admin', 'super_admin');
            $this->resolveAttendanceCase($actor, $this->positiveId($parts[2], 'Attendance case'), Http::body());
        }
        throw new HttpError(404, 'Result endpoint was not found.');
    }

    private function attendance(string $method, array $parts): void
    {
        if ($method === 'GET' && ($parts[1] ?? '') === 'assessment') {
            $user = Auth::requireRole('teacher', 'admin', 'super_admin');
            $activeYear = $this->activeYear();
            $yearId = isset($_GET['academic_year_id'])
                ? $this->positiveId($_GET['academic_year_id'], 'Academic year')
                : (int)($activeYear['id'] ?? 0);
            $this->academicYearById($yearId);
            $historicalYear = $yearId !== (int)($activeYear['id'] ?? 0);
            $sectionId = $this->positiveId($_GET['section_id'] ?? null, 'Section');
            $assessmentId = $this->positiveId($_GET['assessment_id'] ?? null, 'Assessment');
            if ($user['role'] === 'teacher') {
                $this->requireAttendanceReadAccess($user, $sectionId, $yearId, $historicalYear);
            }
            $this->requireAssessmentForSection($assessmentId, $sectionId, $yearId);
            $assessment = $this->db->prepare(
                'SELECT a.stable_key
                 FROM assessments a
                 JOIN exam_structure_versions v ON v.id = a.structure_version_id
                 WHERE a.id = ? AND v.academic_year_id = ?'
            );
            $assessment->execute([$assessmentId, $yearId]);
            $stableKey = $assessment->fetchColumn();
            $summary = $this->db->prepare(
                'SELECT aa.id, aa.total_days
                 FROM assessment_attendance aa
                 JOIN assessments saved_assessment ON saved_assessment.id = aa.assessment_id
                 JOIN exam_structure_versions saved_version ON saved_version.id = saved_assessment.structure_version_id
                 WHERE aa.academic_year_id = ? AND aa.section_id = ?
                   AND saved_version.academic_year_id = aa.academic_year_id
                   AND saved_assessment.stable_key = ?
                 ORDER BY (aa.assessment_id = ?) DESC, aa.updated_at DESC, aa.id DESC
                 LIMIT 1'
            );
            $summary->execute([$yearId, $sectionId, $stableKey, $assessmentId]);
            $header = $summary->fetch() ?: null;
            $query = $this->db->prepare(
                'SELECT st.id AS student_id, st.admission_number, st.full_name, aar.days_attended
                 FROM students st LEFT JOIN student_enrollments e ON e.student_id = st.id AND e.academic_year_id = ?
                 LEFT JOIN assessment_attendance_rows aar ON aar.attendance_id = ? AND aar.student_id = st.id
                 WHERE (e.section_id = ? AND e.status IN ("active", "sor")) OR aar.student_id IS NOT NULL
                 ORDER BY st.full_name'
            );
            $query->execute([$yearId, (int)($header['id'] ?? 0), $sectionId]);
            $attendanceRows=$query->fetchAll();
            foreach ($attendanceRows as &$attendanceRow) {
                $eligible=$this->exceptions->attendanceDays((int)$attendanceRow['student_id'],$sectionId,$assessmentId,$yearId);
                $attendanceRow['eligible_days']=$eligible;
                $attendanceRow['total_days']=$eligible??($header===null?null:(int)$header['total_days']);
            }
            unset($attendanceRow);
            Http::json([
                'assessment_id' => $assessmentId,
                'total_days' => $header === null ? null : (int)$header['total_days'],
                'attendance' => $attendanceRows,
            ]);
        }
        if ($method === 'PUT' && ($parts[1] ?? '') === 'assessment') {
            $this->saveAssessmentAttendance(Auth::requireRole('teacher'), Http::body());
        }
        throw new HttpError(404, 'Attendance endpoint was not found.');
    }

    private function requireAssessmentForSection(int $assessmentId, int $sectionId, int $yearId): void
    {
        $query = $this->db->prepare(
            'SELECT 1 FROM assessments a
             JOIN exam_structure_versions v ON v.id = a.structure_version_id
             JOIN sections s ON s.class_id = v.class_id
             WHERE a.id = ? AND s.id = ? AND v.academic_year_id = ?
             LIMIT 1'
        );
        $query->execute([$assessmentId, $sectionId, $yearId]);
        if (!$query->fetchColumn()) {
            throw new HttpError(422, 'The selected assessment does not belong to this section and academic year.');
        }
        $this->requireAvailableAssessment($assessmentId, true);
    }

    private function saveAssessmentAttendance(array $teacher, array $body): void
    {
        $yearId = $this->positiveId($body['academic_year_id'] ?? null, 'Academic year');
        $activeYear = $this->activeYear(true);
        if ($yearId !== (int)($activeYear['id'] ?? 0)) {
            throw new HttpError(409, 'Attendance can only be entered for the active academic year.');
        }
        $sectionId = $this->positiveId($body['section_id'] ?? null, 'Section');
        $assessmentId = $this->positiveId($body['assessment_id'] ?? null, 'Assessment');
        $this->requireHomeroom($teacher, $sectionId, $yearId);
        $this->requireAssessmentForSection($assessmentId, $sectionId, $yearId);
        $totalDays = filter_var($body['total_days'] ?? null, FILTER_VALIDATE_INT);
        if ($totalDays === false || $totalDays < 0 || $totalDays > 366) {
            throw new HttpError(422, 'Total school days must be a whole number from 0 to 366.');
        }
        $records = $body['records'] ?? null;
        if (!is_array($records)) throw new HttpError(422, 'Attendance records must be a list.');

        $this->db->beginTransaction();
        try {
        $yearLock = $this->db->prepare('SELECT id FROM academic_years WHERE id = ? AND status = "active" FOR UPDATE');
        $yearLock->execute([$yearId]);
        if (!$yearLock->fetch()) throw new HttpError(409, 'The academic year changed. Reload attendance before saving.');
        $sectionLock = $this->db->prepare('SELECT id FROM sections WHERE id = ? FOR UPDATE');
        $sectionLock->execute([$sectionId]);
        $rosterQuery = $this->db->prepare(
            'SELECT student_id, status FROM student_enrollments
             WHERE academic_year_id = ? AND section_id = ? AND status IN ("active", "sor")
             ORDER BY student_id'
        );
        $rosterQuery->execute([$yearId, $sectionId]);
        $enrollments = $rosterQuery->fetchAll(PDO::FETCH_KEY_PAIR);
        $roster = array_map('intval', array_keys(array_filter($enrollments, static fn(string $status): bool => $status === 'active')));
        $savedHeader = $this->db->prepare(
            'SELECT aa.id, aa.assessment_id, aa.total_days FROM assessment_attendance aa
             JOIN assessments saved ON saved.id = aa.assessment_id
             JOIN assessments selected ON selected.id = ?
             WHERE aa.academic_year_id = ? AND aa.section_id = ? AND saved.stable_key = selected.stable_key
             ORDER BY (aa.assessment_id = ?) DESC, aa.updated_at DESC, aa.id DESC LIMIT 1'
        );
        $savedHeader->execute([$assessmentId, $yearId, $sectionId, $assessmentId]);
        $previousAttendance = $savedHeader->fetch() ?: null;
        $savedRows = $this->db->prepare('SELECT student_id, days_attended FROM assessment_attendance_rows WHERE attendance_id = ?');
        $savedRows->execute([(int)($previousAttendance['id'] ?? 0)]);
        $saved = $savedRows->fetchAll(PDO::FETCH_KEY_PAIR);
        $allowed = $enrollments + $saved;
        $received = [];
        foreach ($records as $record) {
            if (!is_array($record)) throw new HttpError(422, 'Each attendance record must be an object.');
            $studentId = $this->positiveId($record['student_id'] ?? null, 'Student');
            if (!array_key_exists($studentId, $allowed)) throw new HttpError(422, 'Attendance contains a student outside this section or its saved assessment roster.');
            $days = filter_var($record['days_attended'] ?? null, FILTER_VALIDATE_INT);
            $eligibleDays=$this->exceptions->attendanceDays($studentId,$sectionId,$assessmentId,$yearId);
            $maximumDays=$eligibleDays??$totalDays;
            if ($maximumDays>$totalDays) throw new HttpError(422, 'Total school days cannot be less than a student eligible school days. Ask an administrator to review the attendance exception first.');
            if ($days === false || $days < 0 || $days > $maximumDays) {
                throw new HttpError(422, 'Days attended must be a whole number between 0 and the student eligible school days ('.$maximumDays.').');
            }
            if (isset($received[$studentId])) throw new HttpError(422, 'Attendance contains a duplicate student.');
            $received[$studentId] = $days;
        }
        $receivedIds = array_keys($received);
        sort($roster);
        sort($receivedIds);
        if (array_diff($roster, $receivedIds) !== []) {
            throw new HttpError(422, 'Attendance must include every active student in the assigned section exactly once.');
        }
        $received += $saved;
        foreach ($received as $studentId=>$days) {
            $maximumDays=$this->exceptions->attendanceDays((int)$studentId,$sectionId,$assessmentId,$yearId)??$totalDays;
            if ($maximumDays>$totalDays || (int)$days > $maximumDays) throw new HttpError(422, 'School days cannot be less than preserved student attendance or eligibility. Correct that student attendance or ask an administrator to review the attendance exception first.');
        }

            $upsert = $this->db->prepare(
                'INSERT INTO assessment_attendance (academic_year_id, section_id, assessment_id, total_days, updated_by)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE total_days = VALUES(total_days), updated_by = VALUES(updated_by)'
            );
            $upsert->execute([$yearId, $sectionId, $assessmentId, $totalDays, $teacher['id']]);
            $headerQuery = $this->db->prepare(
                'SELECT id FROM assessment_attendance
                 WHERE academic_year_id = ? AND section_id = ? AND assessment_id = ?'
            );
            $headerQuery->execute([$yearId, $sectionId, $assessmentId]);
            $attendanceId = (int)$headerQuery->fetchColumn();
            $insert = $this->db->prepare(
                'INSERT INTO assessment_attendance_rows (attendance_id, student_id, days_attended) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE days_attended = VALUES(days_attended)'
            );
            foreach ($received as $studentId => $days) $insert->execute([$attendanceId, $studentId, $days]);
            $this->writeAudit($teacher, 'assessment_attendance_saved', 'assessment_attendance', (string)$attendanceId, [
                'assessment_id' => $assessmentId,
                'section_id' => $sectionId,
                'total_days' => $totalDays,
                'student_count' => count($received),
                'before' => ['assessment_id' => $previousAttendance['assessment_id'] ?? null, 'total_days' => $previousAttendance['total_days'] ?? null, 'records' => $saved],
                'after' => ['assessment_id' => $assessmentId, 'total_days' => $totalDays, 'records' => $received],
            ]);
            $this->db->commit();
            Http::json(['success' => true, 'assessment_id' => $assessmentId, 'total_days' => $totalDays]);
        } catch (PDOException $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function reportCards(string $method): void
    {
        Http::requireMethod('GET');
        $user = Auth::requireRole('teacher', 'admin', 'super_admin');
        Http::json($this->reportCardPayload($user, $_GET));
    }

    private function reportCardPayload(array $user, array $params): array
    {
        $activeYear = $this->activeYear();
        $year = isset( $params['academic_year_id'])
            ? $this->positiveId( $params['academic_year_id'], 'Academic year')
            : (int)($activeYear['id'] ?? 0);
        $yearQuery = $this->db->prepare('SELECT id FROM academic_years WHERE id = ?');
        $yearQuery->execute([$year]);
        if (!$yearQuery->fetch()) throw new HttpError(404, 'Academic year was not found.');
        $historicalYear = $year !== (int)($activeYear['id'] ?? 0);
        $sectionId = $this->positiveId( $params['section_id'] ?? null, 'Section');
        $assessmentId = $this->positiveId( $params['assessment_id'] ?? null, 'Assessment');
        $this->requireAssessmentForSection($assessmentId, $sectionId, $year);
        $assessmentQuery = $this->db->prepare(
            'SELECT a.stable_key, a.teacher_comments, v.class_id FROM assessments a
             JOIN exam_structure_versions v ON v.id = a.structure_version_id
             WHERE a.id = ?'
        );
        $assessmentQuery->execute([$assessmentId]);
        $assessmentIdentity = $assessmentQuery->fetch();
        if (!$assessmentIdentity) throw new HttpError(404, 'Assessment was not found.');
        if ($user['role'] === 'teacher') {
            $this->requireAttendanceReadAccess($user, $sectionId, $year, $historicalYear);
        }
        $offeringStatusFilter = $historicalYear ? '' : ' AND so.is_active = 1';
        $offeringQuery = $this->db->prepare(
            'SELECT so.id, so.subject_id, sub.name AS subject_name, sub.grading_mode FROM subject_offerings so
             JOIN subjects sub ON sub.id = so.subject_id
             WHERE so.academic_year_id = ? AND so.section_id = ?' . $offeringStatusFilter . '
             ORDER BY sub.name'
        );
        $offeringQuery->execute([$year, $sectionId]);
        $offerings = $offeringQuery->fetchAll();
        foreach ($offerings as $offering) {
            $this->requireAvailableAssessment($assessmentId, $offering['grading_mode'] === 'grade');
        }
        // Submitted/approved result rows are the assessment's saved roster.
        // Later admissions, SOR or placement changes must not rewrite that cohort.
        $rowsByOffering = [];
        if ($offerings !== []) {
            $offeringIds = array_map(static fn(array $offering): int => (int)$offering['id'], $offerings);
            $placeholders = implode(', ', array_fill(0, count($offeringIds), '?'));
            $resultQuery = $this->db->prepare(
                "SELECT rs.offering_id, rs.id, rs.assessment_id, rs.updated_at, rs.status, rs.approved_at,
                        approver.display_name AS approved_by, rs.current_revision, r.id AS revision_id,
                        rr.student_id, rr.formative_marks, rr.summative_marks, rr.grade, rr.effective_percentage, rr.eligible_maximum, rr.exam_attendance, rr.teacher_comment
                 FROM result_sets rs LEFT JOIN result_revisions r
                   ON r.result_set_id = rs.id AND r.revision_number = rs.current_revision
                 LEFT JOIN student_result_rows rr ON rr.revision_id = r.id
                 LEFT JOIN users approver ON approver.id = rs.approved_by
                 JOIN assessments a ON a.id = rs.assessment_id
                 JOIN exam_structure_versions result_version ON result_version.id = a.structure_version_id
                 WHERE rs.offering_id IN ($placeholders) AND a.stable_key = ?
                   AND result_version.academic_year_id = ? AND result_version.class_id = ? AND " . $this->latestLogicalResultSql()
            );
            $resultQuery->execute([
                ...$offeringIds,
                $assessmentIdentity['stable_key'],
                $year,
                $assessmentIdentity['class_id'],
            ]);
            foreach ($this->availableAssessmentRows($resultQuery->fetchAll()) as $row) {
                $rowsByOffering[(int)$row['offering_id']][(int)$row['id']][] = $row;
            }
        }
        $results = [];
        $excludedResults = [];
        $exceptionLabels=[];
        $chosen=[]; $cohort=[];
        foreach ($offerings as $offering) {
            $sets=array_values($rowsByOffering[(int)$offering['id']]??[]);
            usort($sets,static function(array $a,array $b) use($assessmentId):int {
                $exact=((int)$b[0]['assessment_id']===$assessmentId)<=>((int)$a[0]['assessment_id']===$assessmentId);
                return $exact?:strcmp((string)$b[0]['updated_at'],(string)$a[0]['updated_at'])?:((int)$b[0]['id']<=>(int)$a[0]['id']);
            });
            $chosen[(int)$offering['id']]=$sets[0]??[];
            foreach ($sets[0]??[] as $row) if ($row['student_id']!==null) $cohort[(int)$row['student_id']]=true;
        }
        if (!$cohort && $offerings) {
            $q=$this->db->prepare('SELECT student_id FROM student_enrollments WHERE academic_year_id=? AND section_id=? AND status="active"'); $q->execute([$year,$sectionId]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $studentId) $cohort[(int)$studentId]=true;
        }
        // A withdrawn student may have been omitted from a later submission.
        // Preserve complete historical cards. Never fill missing marks from an old revision.
        $sor = $this->db->prepare("SELECT student_id FROM student_enrollments
            WHERE academic_year_id=? AND section_id=? AND status='sor'");
        $sor->execute([$year, $sectionId]);
        $withdrawn = array_fill_keys($sor->fetchAll(PDO::FETCH_COLUMN), true);
        $withheld = [];
        $mismatch = null;
        foreach ($offerings as $offering) {
            $rows = $chosen[(int)$offering['id']];
            $allExempt=$cohort!==[];
            foreach ($cohort as $studentId=>$_) if (!$this->exceptions->find($studentId,(int)$offering['id'],$assessmentId)) { $allExempt=false; break; }
            if ((!$rows || $rows[0]['status'] !== 'approved') && !$allExempt) {
                return ['finalized' => false, 'comments_enabled' => (bool)$assessmentIdentity['teacher_comments'], 'pending_subject' => $offering['subject_name'], 'report_cards' => []];
            }
            $byStudent = [];
            $newStudents = [];
            foreach ($this->exceptions->rows($rows) as $row) {
                if ($row['student_id'] === null) continue;
                if (in_array($row['exam_attendance'],['new_student','exempt'],true)) {
                    $newStudents[(int)$row['student_id']] = true;
                    $exceptionLabels[$offering['subject_name']][(int)$row['student_id']]=$row['exception_label']??($row['exam_attendance']==='exempt'?'No eligible assessments':'New student');
                    continue;
                }
                $byStudent[(int)$row['student_id']] = $row;
            }
            foreach ($cohort as $studentId=>$_) {
                $case=$this->exceptions->find($studentId,(int)$offering['id'],$assessmentId);
                if ($case) {
                    unset($byStudent[$studentId]); $newStudents[$studentId]=true;
                    $exceptionLabels[$offering['subject_name']][$studentId]=$case['case_type']==='subject_exemption'?'Subject exempt':'Assessment excluded';
                }
            }
            foreach (array_diff_key($cohort, $byStudent, $newStudents) as $missingId => $_) {
                if (isset($withdrawn[$missingId])) $withheld[$missingId] = true;
                else $mismatch ??= $offering['subject_name'];
            }
            $savedMaxima = $this->componentMaxima((int)($rows[0]['assessment_id']??$assessmentId));
            foreach ($byStudent as &$studentResult) {
                $studentResult['fa_maximum'] = $savedMaxima['fa'];
                $studentResult['sa_maximum'] = $savedMaxima['sa'];
            }
            unset($studentResult);
            $results[$offering['subject_name']] = $byStudent;
            $excludedResults[$offering['subject_name']] = $newStudents;
        }
        if ($mismatch !== null) return ['finalized'=>false, 'comments_enabled'=>(bool)$assessmentIdentity['teacher_comments'],
            'pending_subject'=>$mismatch, 'pending_reason'=>'roster_mismatch', 'report_cards'=>[]];
        $reportRosterIds = array_keys(array_diff_key($cohort, $withheld));
        if (!$reportRosterIds) return ['finalized' => false, 'comments_enabled' => (bool)$assessmentIdentity['teacher_comments'], 'report_cards' => []];
        $rosterQuery = $this->db->prepare('SELECT id, admission_number, full_name FROM students WHERE id IN (' . implode(',', array_fill(0, count($reportRosterIds), '?')) . ') ORDER BY full_name');
        $rosterQuery->execute($reportRosterIds);
        $roster = $rosterQuery->fetchAll();
        $cards = [];
        foreach ($roster as $student) {
            $studentId = (int)$student['id'];
            $cards[] = [
                'student' => $student,
                'subjects' => array_map(static fn(array $offering): array => [
                    'subject_id' => (int)$offering['subject_id'],
                    'subject_name' => $offering['subject_name'],
                    'grading_mode' => $offering['grading_mode'],
                    'fa_maximum' => $results[$offering['subject_name']][$studentId]['fa_maximum'] ?? 0,
                    'sa_maximum' => $results[$offering['subject_name']][$studentId]['sa_maximum'] ?? 0,
                    'teacher_comment' => $results[$offering['subject_name']][$studentId]['teacher_comment'] ?? null,
                    'excluded' => isset($excludedResults[$offering['subject_name']][$studentId]),
                    'exception_label' => $exceptionLabels[$offering['subject_name']][$studentId]??null,
                    'eligible_maximum' => $results[$offering['subject_name']][$studentId]['eligible_maximum']??null,
                    'result' => $results[$offering['subject_name']][$studentId] ?? null,
                ], $offerings),
            ];
        }
        return ['finalized' => true, 'withheld_count'=>count($withheld), 'comments_enabled' => (bool)$assessmentIdentity['teacher_comments'], 'report_cards' => $cards];
    }

    private function reportTemplate(string $method): void
    {
        if ($method === 'GET') {
            $type = (string)($_GET['template_type'] ?? 'standard');
            if (!in_array($type, ['standard', 'comments'], true)) throw new HttpError(422, 'Report-template type is invalid.');
            Auth::requireRole('admin', 'super_admin');
            $table = $type === 'comments' ? 'report_card_comment_templates' : 'report_card_templates';
            $row = $this->db->query("SELECT id, version_number, html_content, created_at FROM $table ORDER BY version_number DESC LIMIT 1")->fetch();
            $copiedFromStandard = false;
            if (!$row && $type === 'comments') {
                $row = $this->db->query('SELECT id, version_number, html_content, created_at FROM report_card_templates ORDER BY version_number DESC LIMIT 1')->fetch();
                $copiedFromStandard = (bool)$row;
            }
            Http::json(['template' => $row ?: null, 'template_type' => $type, 'copied_from_standard' => $copiedFromStandard]);
        }
        if ($method === 'PUT') {
            $actor = Auth::requireRole('super_admin');
            $body = Http::body();
            $type = (string)($body['template_type'] ?? 'standard');
            if (!in_array($type, ['standard', 'comments'], true)) throw new HttpError(422, 'Report-template type is invalid.');
            $html = $body['html_content'] ?? null;
            if (!is_string($html) || trim($html) === '' || strlen($html) > 100000 || !str_contains($html, '{{subject_results_table}}')) {
                throw new HttpError(422, 'Template must contain valid HTML and the {{subject_results_table}} placeholder and be at most 100,000 bytes.');
            }
            $this->db->beginTransaction();
            try {
                $table = $type === 'comments' ? 'report_card_comment_templates' : 'report_card_templates';
                $version = (int)$this->db->query("SELECT COALESCE(MAX(version_number), 0) + 1 FROM $table FOR UPDATE")->fetchColumn();
                $insert = $this->db->prepare("INSERT INTO $table (version_number, html_content, created_by) VALUES (?, ?, ?)");
                $insert->execute([$version, $html, $actor['id']]);
                $this->writeAudit($actor, 'report_card_template_updated', 'report_card_template', $type . ':' . $version, ['template_type' => $type]);
                $this->db->commit();
                Http::json(['version_number' => $version, 'template_type' => $type], 201);
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $error;
            }
        }
        throw new HttpError(405, 'Report-template method is not supported.');
    }

    private function analytics(string $method): void
    {
        Http::requireMethod('GET');
        $user = Auth::requireUser();
        $activeYear = $this->activeYear();
        $yearId = isset($_GET['academic_year_id'])
            ? $this->positiveId($_GET['academic_year_id'], 'Academic year')
            : (int)($activeYear['id'] ?? 0);
        $yearQuery = $this->db->prepare('SELECT id FROM academic_years WHERE id = ?');
        $yearQuery->execute([$yearId]);
        if (!$yearQuery->fetch()) throw new HttpError(404, 'Academic year was not found.');
        $where = 'rs.academic_year_id = ? AND rs.status = "approved" AND rr.exam_attendance <> "new_student"';
        $params = [$yearId];
        if ($user['role'] === 'teacher') {
            $where .= ' AND rs.teacher_id = ?';
            $params[] = $user['id'];
            $assignment = $this->db->prepare(
                'SELECT 1 FROM teacher_assignments ta
                 JOIN subject_offerings so ON so.id = ta.offering_id
                 WHERE ta.teacher_id = ? AND so.academic_year_id = ? LIMIT 1'
            );
            $assignment->execute([$user['id'], $yearId]);
            if (!$assignment->fetch()) throw new HttpError(403, 'You are not assigned to this academic year.');
        } else {
            Auth::requireRole('admin', 'super_admin');
        }
        $where .= ' AND ' . $this->latestLogicalResultSql();
        $query = $this->db->prepare(
            "SELECT rs.id AS result_set_id, c.id AS class_id, c.name AS class_name,
                    sec.id AS section_id, sec.name AS section_name, so.subject_id,
                    sub.name AS subject_name, a.id AS assessment_id, a.stable_key AS assessment_key, a.name AS assessment_name,
                    rs.approved_at, approver.display_name AS approved_by,
                    component_max.formative_maximum, component_max.summative_maximum,
                    st.id AS student_id, st.admission_number, st.full_name,
                    rs.offering_id, a.id AS assessment_id, rr.formative_marks, rr.summative_marks, rr.grade, rr.effective_percentage, rr.eligible_maximum
             FROM result_sets rs JOIN subject_offerings so ON so.id = rs.offering_id
             JOIN sections sec ON sec.id = so.section_id JOIN classes c ON c.id = sec.class_id
             JOIN subjects sub ON sub.id = so.subject_id JOIN assessments a ON a.id = rs.assessment_id
             LEFT JOIN users approver ON approver.id = rs.approved_by
             LEFT JOIN (
                 SELECT assessment_id,
                        MAX(CASE WHEN component = 'fa' AND is_included = 1 THEN maximum_marks END) AS formative_maximum,
                        MAX(CASE WHEN component = 'sa' AND is_included = 1 THEN maximum_marks END) AS summative_maximum
                 FROM assessment_components GROUP BY assessment_id
             ) component_max ON component_max.assessment_id = a.id
             JOIN result_revisions r ON r.result_set_id = rs.id AND r.revision_number = rs.current_revision
             JOIN student_result_rows rr ON rr.revision_id = r.id JOIN students st ON st.id = rr.student_id
             WHERE $where AND sub.grading_mode = 'marks'
             ORDER BY c.sort_order, sec.name, sub.name, a.sort_order, st.full_name"
        );
        $query->execute($params);
        Http::json(['results' => $this->scoredExceptionRows($this->availableAssessmentRows($query->fetchAll())), 'grading_scale' => $this->gradingScale()]);
    }

    private function preferences(string $method): void
    {
        $user = Auth::requireUser();
        if ($method === 'GET') {
            $query = $this->db->prepare('SELECT preference_key, preference_value FROM user_preferences WHERE user_id = ?');
            $query->execute([$user['id']]);
            Http::json(['preferences' => $query->fetchAll()]);
        }
        if ($method === 'PUT') {
            $body = Http::body();
            $preferences = $body['preferences'] ?? null;
            if (!is_array($preferences) || count($preferences) > 30) throw new HttpError(422, 'Preferences payload is invalid.');
            $upsert = $this->db->prepare(
                'INSERT INTO user_preferences (user_id, preference_key, preference_value) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE preference_value = VALUES(preference_value)'
            );
            $this->db->beginTransaction();
            try {
                foreach ($preferences as $key => $value) {
                    if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_.-]{0,79}$/', $key) || (!is_string($value) && !is_numeric($value) && !is_bool($value))) {
                        throw new HttpError(422, 'A preference key or value is invalid.');
                    }
                    $encoded = is_bool($value) ? ($value ? 'true' : 'false') : (string)$value;
                    if (strlen($encoded) > 500) throw new HttpError(422, 'A preference value is too long.');
                    $upsert->execute([$user['id'], $key, $encoded]);
                }
                $this->db->commit();
                Http::json(['success' => true]);
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $error;
            }
        }
        throw new HttpError(405, 'Preference method is not supported.');
    }

    private function audit(string $method): void
    {
        Http::requireMethod('GET');
        Auth::requireRole('admin', 'super_admin');
        $limit = max(1, min(500, (int)($_GET['limit'] ?? 100)));
        $where = ['1 = 1']; $params = [];
        if (isset($_GET['before_id'])) {
            $where[] = 'ae.id < ?'; $params[] = $this->positiveId($_GET['before_id'], 'Audit cursor');
        }
        $search = $this->nullableString($_GET['search'] ?? null, 200);
        if ($search !== null) {
            $fields = ['u.display_name', 'ae.actor_role', 'ae.action', 'ae.entity_type', 'ae.entity_id', 'ae.details'];
            $where[] = '(' . implode(' OR ', array_map(static fn(string $field): string => "LOWER($field) LIKE ? ESCAPE '!'", $fields)) . ')';
            $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';
            foreach ($fields as $_) $params[] = $pattern;
        }
        $filter = implode(' AND ', $where);
        $query = $this->db->prepare(
            "SELECT ae.id, ae.actor_id, ae.actor_role, ae.action, ae.entity_type, ae.entity_id, ae.details, ae.created_at,
                    COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ae.details, '$.actor_display_name')), u.display_name) AS actor_name
             FROM audit_events ae LEFT JOIN users u ON u.id = ae.actor_id
             WHERE $filter ORDER BY ae.id DESC LIMIT ?"
        );
        foreach ($params as $index => $value) $query->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $query->bindValue(count($params) + 1, $limit + 1, PDO::PARAM_INT);
        $query->execute();
        $events = $query->fetchAll(); $more = count($events) > $limit;
        if ($more) array_pop($events);
        Http::json(['events' => $events, 'next_cursor' => $more ? (int)$events[count($events) - 1]['id'] : null]);
    }

    private function createUser(array $actor, array $body): void
    {
        $role = Auth::validateRole($body['role'] ?? null);
        $name = trim((string)($body['display_name'] ?? ''));
        $username = trim((string)($body['username'] ?? ''));
        $password = (string)($body['password'] ?? '');
        if ($role === 'super_admin') Auth::requireRole('super_admin');
        if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/', $username) || $name === '' || mb_strlen($name) > 150 || mb_strlen($password) < 4 || strlen($password) > 4096) {
            throw new HttpError(422, 'Username, display name, or password does not meet the account requirements.');
        }
        $this->finishCreateUser($actor, $role, $username, $name, $password, $body);
    }

    private function saveSchoolCatalog(array $actor, array $body): void
    {
        $this->validateImpactPreview($actor, 'catalog', $body);
            $yearData = $body['academic_year'] ?? null;
            $classes = $body['classes'] ?? null;
            $subjects = $body['subjects'] ?? null;
            if (!is_array($yearData) || !is_array($classes) || !is_array($subjects) || count($classes) > 100 || count($subjects) > 300) {
                throw new HttpError(422, 'Academic year, class, and subject catalog data are required.');
            }
            $yearName = trim((string)($yearData['name'] ?? ''));
            if ($yearName === '' || mb_strlen($yearName) > 40) throw new HttpError(422, 'Academic year name is required.');
            $yearStatus = (string)($yearData['status'] ?? 'active');
            if (!in_array($yearStatus, ['planned', 'active', 'archived'], true)) throw new HttpError(422, 'Academic year status is invalid.');
            $normalizedClasses = [];
            $classNames = [];
            foreach ($classes as $class) {
                if (!is_array($class)) throw new HttpError(422, 'Class information is invalid.');
                $name = trim((string)($class['name'] ?? ''));
                if ($name === '' || mb_strlen($name) > 80 || isset($classNames[mb_strtolower($name)])) throw new HttpError(422, 'Class names must be unique and between 1 and 80 characters.');
                $classNames[mb_strtolower($name)] = true;
                $sections = $class['sections'] ?? [];
                if (!is_array($sections) || count($sections) < 1 || count($sections) > 100) throw new HttpError(422, 'Each class must contain at least one section.');
                $sectionNames = [];
                foreach ($sections as $section) {
                    $sectionName = trim((string)(is_array($section) ? ($section['name'] ?? '') : $section));
                    if ($sectionName === '' || mb_strlen($sectionName) > 80 || isset($sectionNames[mb_strtolower($sectionName)])) throw new HttpError(422, 'Section names must be unique within their class.');
                    $sectionNames[mb_strtolower($sectionName)] = [
                        'name' => $sectionName,
                        'id' => is_array($section) && isset($section['id']) ? $this->positiveId($section['id'], 'Section') : null,
                    ];
                }
                $sortOrder = filter_var($class['sort_order'] ?? count($normalizedClasses), FILTER_VALIDATE_INT);
                if ($sortOrder === false || $sortOrder < 0 || $sortOrder > 65535) throw new HttpError(422, 'Class ordering must be a whole number from 0 to 65535.');
                $normalizedClasses[] = ['id' => isset($class['id']) ? $this->positiveId($class['id'], 'Class') : null, 'name' => $name, 'sort_order' => $sortOrder, 'sections' => array_values($sectionNames)];
            }
            if (count($normalizedClasses) === 0) throw new HttpError(422, 'Add at least one class before saving the school catalog.');
            $explicitClassIds = array_column(array_filter($normalizedClasses, static fn(array $item): bool => $item['id'] !== null), 'id');
            if (count(array_unique($explicitClassIds)) !== count($explicitClassIds)) throw new HttpError(422, 'Each class ID must appear only once.');
            $normalizedSubjects = [];
            $subjectNames = [];
            foreach ($subjects as $subject) {
                if (!is_array($subject)) throw new HttpError(422, 'Subject information is invalid.');
                $name = trim((string)($subject['name'] ?? ''));
                if ($name === '' || mb_strlen($name) > 120 || isset($subjectNames[mb_strtolower($name)])) throw new HttpError(422, 'Subject names must be unique and between 1 and 120 characters.');
                $subjectNames[mb_strtolower($name)] = true;
                $gradingMode = (string)($subject['grading_mode'] ?? 'marks');
                if (!in_array($gradingMode, ['marks', 'grade'], true)) throw new HttpError(422, 'Subject grading mode must be marks or grade.');
                $gradeOptions = $subject['grade_options'] ?? [];
                if (!is_array($gradeOptions) || count($gradeOptions) > 50) throw new HttpError(422, 'A subject may have at most 50 grade options.');
                $normalizedOptions = [];
                foreach ($gradeOptions as $gradeOption) {
                    $gradeOption = trim((string)$gradeOption);
                    if ($gradeOption === '' || mb_strlen($gradeOption) > 30) throw new HttpError(422, 'Grade options must contain 1 to 30 characters.');
                    $normalizedKey = mb_strtolower($gradeOption);
                    if (isset($normalizedOptions[$normalizedKey])) throw new HttpError(422, 'Grade options must be unique for each subject.');
                    $normalizedOptions[$normalizedKey] = $gradeOption;
                }
                if ($gradingMode === 'grade' && $normalizedOptions === []) throw new HttpError(422, "$name is grade-only and needs at least one grade option.");
                if ($gradingMode === 'marks' && $normalizedOptions !== []) throw new HttpError(422, "$name uses numeric marks and cannot have grade-only options.");
                $normalizedSubjects[] = [
                    'id' => isset($subject['id']) ? $this->positiveId($subject['id'], 'Subject') : null,
                    'name' => $name,
                    'category' => $this->nullableString($subject['category'] ?? null, 80),
                    'grading_mode' => $gradingMode,
                    'grade_options' => array_values($normalizedOptions),
                ];
            }
            if (count($normalizedSubjects) === 0) throw new HttpError(422, 'Add at least one subject before saving the school catalog.');
            $explicitSubjectIds = array_column(array_filter($normalizedSubjects, static fn(array $item): bool => $item['id'] !== null), 'id');
            if (count(array_unique($explicitSubjectIds)) !== count($explicitSubjectIds)) throw new HttpError(422, 'Each subject ID must appear only once.');

            $this->db->beginTransaction();
            try {
                $beforeCatalog = $this->catalogAuditSnapshot();
                if ($yearStatus === 'active') $this->db->exec("UPDATE academic_years SET status = 'archived' WHERE status = 'active'");
                $yearId = $this->upsertYear($yearData, $yearName, $yearStatus);
                $classIds = [];
                $upsertClass = $this->db->prepare('INSERT INTO classes (name, sort_order, is_active) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE sort_order = VALUES(sort_order), is_active = 1');
                foreach ($normalizedClasses as $class) {
                    if ($class['id'] !== null) {
                        $upsertClassById = $this->db->prepare('UPDATE classes SET name = ?, sort_order = ?, is_active = 1 WHERE id = ?');
                        $upsertClassById->execute([$class['name'], $class['sort_order'], $class['id']]);
                        if ($upsertClassById->rowCount() === 0) {
                            $check = $this->db->prepare('SELECT id FROM classes WHERE id = ?');
                            $check->execute([$class['id']]);
                            if (!$check->fetch()) throw new HttpError(422, 'A selected class no longer exists.');
                            $classId = $class['id'];
                        } else $classId = $class['id'];
                    } else {
                        $upsertClass->execute([$class['name'], $class['sort_order']]);
                        $classId = (int)$this->db->lastInsertId();
                        if ($classId < 1) {
                            $find = $this->db->prepare('SELECT id FROM classes WHERE name = ?');
                            $find->execute([$class['name']]);
                            $classId = (int)$find->fetchColumn();
                        }
                    }
                    $classIds[$classId] = [];
                    $upsertSection = $this->db->prepare('INSERT INTO sections (class_id, name, is_active) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE is_active = 1');
                    $findSection = $this->db->prepare('SELECT id FROM sections WHERE class_id = ? AND name = ?');
                    $renameSection = $this->db->prepare('UPDATE sections SET name = ?, is_active = 1 WHERE id = ? AND class_id = ?');
                    $explicitSectionIds = array_column(array_filter($class['sections'], static fn(array $section): bool => $section['id'] !== null), 'id');
                    if (count(array_unique($explicitSectionIds)) !== count($explicitSectionIds)) {
                        throw new HttpError(422, 'Each section ID must appear only once.');
                    }
                    foreach ($class['sections'] as $section) {
                        if ($section['id'] !== null) {
                            $renameSection->execute([$section['name'], $section['id'], $classId]);
                            if (!$renameSection->rowCount()) throw new HttpError(422, 'A section ID must belong to its class.');
                            $sectionId = $section['id'];
                        } else {
                            $upsertSection->execute([$classId, $section['name']]);
                            $findSection->execute([$classId, $section['name']]);
                            $sectionId = (int)$findSection->fetchColumn();
                        }
                        if (in_array($sectionId, $classIds[$classId], true)) throw new HttpError(422, 'Each section must appear only once.');
                        $classIds[$classId][] = $sectionId;
                    }
                    $deactivateSections = $this->db->prepare(
                        'UPDATE sections SET is_active = 0 WHERE class_id = ? AND id NOT IN (' .
                        implode(', ', array_fill(0, count($classIds[$classId]), '?')) . ')'
                    );
                    $deactivateSections->execute(array_merge([$classId], $classIds[$classId]));
                }
                $activeClassIds = array_keys($classIds);
                $this->db->prepare('UPDATE classes SET is_active = 0 WHERE id NOT IN (' . implode(',', array_fill(0, count($activeClassIds), '?')) . ')')->execute($activeClassIds);
                $this->db->exec('UPDATE sections sec JOIN classes c ON c.id = sec.class_id SET sec.is_active = 0 WHERE c.is_active = 0');
                $this->db->prepare('UPDATE subject_offerings so JOIN sections sec ON sec.id = so.section_id SET so.is_active = 0 WHERE so.academic_year_id = ? AND sec.is_active = 0')->execute([$yearId]);
                $subjectIds = [];
                $upsertSubject = $this->db->prepare('INSERT INTO subjects (name, category, grading_mode, is_active) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE category = VALUES(category), grading_mode = VALUES(grading_mode), is_active = 1');
                foreach ($normalizedSubjects as $subject) {
                    if ($subject['id'] === null) {
                        $identity=$this->db->prepare('SELECT id FROM subjects WHERE name=? FOR UPDATE');
                        $identity->execute([$subject['name']]);
                        $existingId=$identity->fetchColumn();
                        if ($existingId!==false) $subject['id']=(int)$existingId;
                    }
                    if ($subject['id'] !== null) {
                        $existingMode = $this->db->prepare('SELECT grading_mode FROM subjects WHERE id = ?');
                        $existingMode->execute([$subject['id']]);
                        $oldMode = $existingMode->fetchColumn();
                        if ($oldMode === false) throw new HttpError(422, 'A selected subject no longer exists.');
                        if ($oldMode !== $subject['grading_mode']) {
                            $hasResults = $this->db->prepare('SELECT COUNT(*) FROM result_sets rs JOIN subject_offerings so ON so.id = rs.offering_id WHERE so.subject_id = ?');
                            $hasResults->execute([$subject['id']]);
                            if ((int)$hasResults->fetchColumn() > 0) throw new HttpError(409, 'A subject grading mode cannot change after results have been recorded.');
                        }
                        if ($subject['grading_mode'] === 'grade') {
                            $usedGrades = $this->db->prepare('SELECT DISTINCT rr.grade FROM result_sets rs JOIN subject_offerings so ON so.id = rs.offering_id JOIN result_revisions r ON r.result_set_id = rs.id JOIN student_result_rows rr ON rr.revision_id = r.id WHERE so.subject_id = ? AND rr.grade IS NOT NULL');
                            $usedGrades->execute([$subject['id']]);
                            $configured = array_fill_keys($subject['grade_options'], true);
                            foreach ($usedGrades->fetchAll(PDO::FETCH_COLUMN) as $usedGrade) {
                                if (!isset($configured[(string)$usedGrade])) {
                                    throw new HttpError(409, "Existing result grades must remain in this subject's allowed grade options.");
                                }
                            }
                        }
                        $updateSubject = $this->db->prepare('UPDATE subjects SET name = ?, category = ?, grading_mode = ?, is_active = 1 WHERE id = ?');
                        $updateSubject->execute([$subject['name'], $subject['category'], $subject['grading_mode'], $subject['id']]);
                        $findSubject = $this->db->prepare('SELECT id FROM subjects WHERE id = ?');
                        $findSubject->execute([$subject['id']]);
                        $subjectId = $findSubject->fetchColumn();
                        if ($subjectId === false) throw new HttpError(422, 'A selected subject no longer exists.');
                    } else {
                        $upsertSubject->execute([$subject['name'], $subject['category'], $subject['grading_mode']]);
                        $findSubject = $this->db->prepare('SELECT id FROM subjects WHERE name = ?');
                        $findSubject->execute([$subject['name']]);
                        $subjectId = $findSubject->fetchColumn();
                    }
                    $subjectId = (int)$subjectId;
                    $subjectIds[] = $subjectId;
                    $this->db->prepare('DELETE FROM subject_grade_options WHERE subject_id = ?')->execute([$subjectId]);
                    $insertGrade = $this->db->prepare('INSERT INTO subject_grade_options (subject_id, grade_value, sort_order) VALUES (?, ?, ?)');
                    foreach ($subject['grade_options'] as $gradeIndex => $gradeOption) $insertGrade->execute([$subjectId, $gradeOption, $gradeIndex]);
                }
                $activeSubjectPlaceholders = implode(', ', array_fill(0, count($subjectIds), '?'));
                $this->db->prepare('UPDATE subjects SET is_active = 0 WHERE is_active = 1 AND id NOT IN (' . $activeSubjectPlaceholders . ')')
                    ->execute($subjectIds);
                $this->db->prepare(
                    'UPDATE subject_offerings SET is_active = 0 WHERE academic_year_id = ? AND subject_id NOT IN (' .
                    $activeSubjectPlaceholders . ')'
                )->execute(array_merge([$yearId], $subjectIds));
                $createOffering = $this->db->prepare('INSERT INTO subject_offerings (academic_year_id, section_id, subject_id, is_active) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE is_active = 1');
                $allowedOfferingKeys = [];
                foreach ($classIds as $sectionIds) foreach ($sectionIds as $sectionId) foreach ($subjectIds as $subjectId) {
                    $allowedOfferingKeys[$sectionId . ':' . $subjectId] = true;
                }
                $offerings = $body['offerings'] ?? [];
                if (!is_array($offerings)) throw new HttpError(422, 'Subject offerings must be an array.');
                if (array_key_exists('offerings', $body)) {
                    $this->db->prepare('UPDATE subject_offerings SET is_active = 0 WHERE academic_year_id = ?')->execute([$yearId]);
                    foreach ($offerings as $offering) {
                        if (!is_array($offering)) throw new HttpError(422, 'Subject offering is invalid.');
                        $sectionId = $this->positiveId($offering['section_id'] ?? null, 'Section');
                        $subjectId = $this->positiveId($offering['subject_id'] ?? null, 'Subject');
                        if (!isset($allowedOfferingKeys[$sectionId . ':' . $subjectId])) throw new HttpError(422, 'Offerings must refer to a section and subject in the saved school catalog.');
                        $createOffering->execute([$yearId, $sectionId, $subjectId]);
                    }
                }
                $this->writeAudit($actor, 'school_catalog_updated', 'academic_year', (string)$yearId, ['classes' => count($normalizedClasses), 'subjects' => count($normalizedSubjects), 'before' => $beforeCatalog, 'after' => $this->catalogAuditSnapshot()]);
                $this->db->commit();
                Http::json(['success' => true, 'academic_year_id' => $yearId], 200);
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $error;
            }
    }

    private function upsertYear(array $yearData, string $yearName, string $yearStatus): int
    {
            $start = $this->nullableDate($yearData['starts_on'] ?? null);
            $end = $this->nullableDate($yearData['ends_on'] ?? null);
            if ($start !== null && $end !== null && $start > $end) throw new HttpError(422, 'Academic year end date must not precede its start date.');
            if (isset($yearData['id'])) {
                $id = $this->positiveId($yearData['id'], 'Academic year');
                $update = $this->db->prepare('UPDATE academic_years SET name = ?, starts_on = ?, ends_on = ?, status = ? WHERE id = ?');
                $update->execute([$yearName, $start, $end, $yearStatus, $id]);
                if ($update->rowCount() > 0) return $id;
                $check = $this->db->prepare('SELECT id FROM academic_years WHERE id = ?');
                $check->execute([$id]);
                if ($check->fetch()) return $id;
            }
            $upsert = $this->db->prepare('INSERT INTO academic_years (name, starts_on, ends_on, status) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE starts_on = VALUES(starts_on), ends_on = VALUES(ends_on), status = VALUES(status)');
            $upsert->execute([$yearName, $start, $end, $yearStatus]);
            $find = $this->db->prepare('SELECT id FROM academic_years WHERE name = ?');
            $find->execute([$yearName]);
            return (int)$find->fetchColumn();
    }

    private function catalogAuditSnapshot(): array
    {
        return [
            'academic_years' => $this->db->query('SELECT id, name, starts_on, ends_on, status FROM academic_years ORDER BY id')->fetchAll(),
            'classes' => $this->db->query('SELECT id, name, sort_order, is_active FROM classes ORDER BY id')->fetchAll(),
            'sections' => $this->db->query('SELECT id, class_id, name, is_active FROM sections ORDER BY id')->fetchAll(),
            'subjects' => $this->db->query('SELECT id, name, category, grading_mode, is_active FROM subjects ORDER BY id')->fetchAll(),
            'grade_options' => $this->db->query('SELECT subject_id, grade_value, sort_order FROM subject_grade_options ORDER BY subject_id, sort_order')->fetchAll(),
            'offerings' => $this->db->query('SELECT id, academic_year_id, section_id, subject_id, is_active FROM subject_offerings ORDER BY id')->fetchAll(),
        ];
    }

    private function rolloverYear(array $actor, array $body): void
    {
        $sourceId = $this->positiveId($body['source_year_id'] ?? null, 'Source academic year');
        $targetYearId = isset($body['target_year_id']) ? $this->positiveId($body['target_year_id'], 'Destination academic year') : null;
        $name = trim((string)($body['name'] ?? ''));
        if ($targetYearId === null && ($name === '' || mb_strlen($name) > 40)) throw new HttpError(422, 'Enter a new academic year name.');
        $start = $this->nullableDate($body['starts_on'] ?? null);
        $end = $this->nullableDate($body['ends_on'] ?? null);
        if ($start !== null && $end !== null && $start > $end) throw new HttpError(422, 'Academic year end must follow its start.');
        $mappings = $body['sections'] ?? null;
        if (!is_array($mappings)) throw new HttpError(422, 'Review the section promotion choices first.');
        $this->db->beginTransaction();
        try {
            $sourceQuery = $this->db->query('SELECT id, name FROM academic_years WHERE status = "active" FOR UPDATE');
            $source = $sourceQuery->fetch();
            if (!$source || (int)$source['id'] !== $sourceId) throw new HttpError(409, 'The active year changed. Reload the rollover plan.');
            if ($targetYearId !== null) {
                $planned = $this->db->prepare('SELECT name, starts_on FROM academic_years WHERE id = ? AND status = "planned" FOR UPDATE');
                $planned->execute([$targetYearId]);
                $destinationYear = $planned->fetch();
                if (!$destinationYear) throw new HttpError(409, 'Choose a planned academic year.');
                $name = $destinationYear['name'];
                $start = $destinationYear['starts_on'];
            } else {
                $duplicate = $this->db->prepare('SELECT id FROM academic_years WHERE name = ?');
                $duplicate->execute([$name]);
                if ($duplicate->fetch()) throw new HttpError(409, 'That academic year already exists. Use a new year name.');
            }
            $query = $this->db->prepare('SELECT student_id, section_id FROM student_enrollments WHERE academic_year_id = ? AND status = "active" ORDER BY student_id FOR UPDATE');
            $query->execute([$sourceId]);
            $cohorts = [];
            foreach ($query->fetchAll() as $row) $cohorts[(int)$row['section_id']][] = (int)$row['student_id'];
            $destinations = []; $seen = [];
            $targetQuery = $this->db->prepare('SELECT sec.class_id FROM sections sec JOIN classes c ON c.id = sec.class_id WHERE sec.id = ? AND sec.is_active = 1 AND c.is_active = 1');
            foreach ($mappings as $mapping) {
                if (!is_array($mapping)) throw new HttpError(422, 'Section promotion choice is invalid.');
                $sectionId = $this->positiveId($mapping['source_section_id'] ?? null, 'Source section');
                if (isset($seen[$sectionId]) || !isset($cohorts[$sectionId])) throw new HttpError(422, 'Promotion choices must cover each occupied source section once.');
                $seen[$sectionId] = true;
                $ids = $mapping['student_ids'] ?? null;
                if (!is_array($ids)) throw new HttpError(422, 'A reviewed student roster is required.');
                $ids = array_map(fn($id): int => $this->positiveId($id, 'Student'), $ids); sort($ids);
                if ($ids !== $cohorts[$sectionId]) throw new HttpError(409, 'The student roster changed. Reload and review the rollover plan.');
                if (!array_key_exists('target_section_id', $mapping)) throw new HttpError(422, 'Choose a destination or graduate/leave for every section.');
                $target = $mapping['target_section_id'] === null ? null : $this->positiveId($mapping['target_section_id'], 'Destination section');
                if ($target !== null) {
                    $targetQuery->execute([$target]);
                    $targetClass = $targetQuery->fetchColumn();
                    if (!$targetClass || (isset($mapping['target_class_id'])
                        && (int)$targetClass !== $this->positiveId($mapping['target_class_id'], 'Destination class'))) {
                        throw new HttpError(422, 'Choose an active section in the destination class.');
                    }
                }
                $destinations[$sectionId] = $target;
            }
            if (count($seen) !== count($cohorts)) throw new HttpError(422, 'Choose a destination for every occupied source section.');
            $this->db->prepare('UPDATE academic_years SET status = "archived" WHERE id = ?')->execute([$sourceId]);
            if ($targetYearId !== null) {
                $yearId = $targetYearId;
                $this->db->prepare('UPDATE academic_years SET status = "active" WHERE id = ?')->execute([$yearId]);
            } else {
                $this->db->prepare('INSERT INTO academic_years (name, starts_on, ends_on, status) VALUES (?, ?, ?, "active")')->execute([$name, $start, $end]);
                $yearId = (int)$this->db->lastInsertId();
            }
            $insert = $this->db->prepare('INSERT INTO student_enrollments (student_id, academic_year_id, section_id, status, starts_on) VALUES (?, ?, ?, "active", ?)');
            $promoted = 0;
            foreach ($cohorts as $sectionId => $ids) {
                if ($destinations[$sectionId] === null) continue;
                foreach ($ids as $id) { $insert->execute([$id, $yearId, $destinations[$sectionId], $start]); $promoted++; }
            }
            // Carry the offering setup, but require fresh staffing and exams for the new year.
            $this->db->prepare('INSERT INTO subject_offerings (academic_year_id, section_id, subject_id, is_active) SELECT ?, so.section_id, so.subject_id, 1 FROM subject_offerings so JOIN sections sec ON sec.id = so.section_id JOIN classes c ON c.id = sec.class_id JOIN subjects sub ON sub.id = so.subject_id WHERE so.academic_year_id = ? AND so.is_active = 1 AND sec.is_active = 1 AND c.is_active = 1 AND sub.is_active = 1')->execute([$yearId, $sourceId]);
            $this->writeAudit($actor, 'academic_year_rolled_over', 'academic_year', (string)$yearId, ['source_year_id' => $sourceId, 'source_year_name' => $source['name'], 'new_year_name' => $name, 'sections' => $mappings, 'enrolled_students' => $promoted]);
            $this->db->commit();
            Http::json(['success' => true, 'academic_year_id' => $yearId, 'enrolled_students' => $promoted], 201);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($error instanceof PDOException && (string)$error->getCode() === '23000') throw new HttpError(409, 'The academic year or enrollment already exists. Reload the rollover plan.');
            throw $error;
        }
    }

    private function finishCreateUser(array $actor, string $role, string $username, string $name, string $password, array $body): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO users (username, password_hash, role, display_name, employee_number, email, is_active, must_change_password)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $this->db->beginTransaction();
        try {
            $statement->execute([
                $username, password_hash($password, PASSWORD_DEFAULT), $role, $name,
                $this->nullableString($body['employee_number'] ?? null, 80),
                $this->nullableString($body['email'] ?? null, 254),
                (array_key_exists('is_active', $body) ? $this->booleanValue($body['is_active'], 'User status') : false) ? 1 : 0,
                1,
            ]);
            $id = (int)$this->db->lastInsertId();
            if ($role === 'teacher') $this->db->prepare('INSERT INTO teacher_profiles (user_id) VALUES (?)')->execute([$id]);
            $this->saveWorkspaceGrants($id, $role, $body);
            $this->writeAudit($actor, 'administrative_user_created', 'user', (string)$id, ['role' => $role]);
            $this->db->commit();
        } catch (PDOException $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ((string)$error->getCode() === '23000') throw new HttpError(409, 'Username or employee number is already in use.');
            throw $error;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
        Http::json(['id' => $id], 201);
    }

    private function updateUser(array $actor, int $id, array $body): void
    {
        $query = $this->db->prepare('SELECT id, username, display_name, role, is_active, must_change_password FROM users WHERE id = ?');
        $query->execute([$id]);
        $existing = $query->fetch();
        if (!$existing) throw new HttpError(404, 'User was not found.');
        $username = array_key_exists('username', $body) ? trim((string)$body['username']) : $existing['username'];
        if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/', $username)) throw new HttpError(422, 'Username must contain 3 to 80 letters, numbers, dots, underscores or hyphens.');
        $name = trim((string)($body['display_name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) throw new HttpError(422, 'Display name must be between 1 and 150 characters.');
        $active = array_key_exists('is_active', $body)
            ? (int)$this->booleanValue($body['is_active'], 'User status')
            : (int)$existing['is_active'];
        $mustChangePassword = array_key_exists('must_change_password', $body)
            ? (int)$this->booleanValue($body['must_change_password'], 'Password-change status')
            : (int)$existing['must_change_password'];
        if ($id === (int)$actor['id'] && !$active) throw new HttpError(422, 'You cannot deactivate your own user profile.');
        $role = array_key_exists('role', $body) ? Auth::validateRole($body['role']) : $existing['role'];
        if ($role === 'super_admin') Auth::requireRole('super_admin');
        if ($existing['role'] === 'super_admin' && ($active === 0 || $role !== 'super_admin')) {
            $count = (int)$this->db->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND is_active = 1")->fetchColumn();
            if ($count <= 1) throw new HttpError(422, 'At least one active Super Admin user must remain.');
        }
        $password = $body['password'] ?? null;
        if ($password !== null && (!is_string($password) || mb_strlen($password) < 4 || strlen($password) > 4096)) {
            throw new HttpError(422, 'Temporary password must be at least 4 characters and no more than 4096 bytes.');
        }
        if ($password !== null && $id === (int)$actor['id']) {
            throw new HttpError(422, 'Use the password-change page to change your own password.');
        }
        $leavingTeacher = $existing['role'] === 'teacher'
            && ((!$active && (int)$existing['is_active'] === 1) || $role !== 'teacher');
        $this->db->beginTransaction();
        try {
            if ($leavingTeacher) {
                $this->db->query(
                    'SELECT id FROM academic_years WHERE status = "active" ORDER BY id DESC LIMIT 1 FOR UPDATE'
                )->fetchColumn();
            }
            $lockUser = $this->db->prepare('SELECT role, is_active FROM users WHERE id = ? FOR UPDATE');
            $lockUser->execute([$id]);
            $lockedUser = $lockUser->fetch();
            if (!$lockedUser || $lockedUser['role'] !== $existing['role']
                || (int)$lockedUser['is_active'] !== (int)$existing['is_active']) {
                throw new HttpError(409, 'This account changed while you were editing it. Reload and try again.');
            }
            $transferSummary = null;
            if ($leavingTeacher) {
                $transferSummary = $this->transferTeacherDuties($actor, $id, $body['duty_transfers'] ?? null);
            }
            $this->db->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([$username, $id]);
            if ($password !== null) {
                $statement = $this->db->prepare('UPDATE users SET display_name = ?, role = ?, is_active = ?, must_change_password = 1, password_hash = ? WHERE id = ?');
                $statement->execute([$name, $role, $active, password_hash($password, PASSWORD_DEFAULT), $id]);
            } else {
                $statement = $this->db->prepare('UPDATE users SET display_name = ?, role = ?, is_active = ?, must_change_password = ? WHERE id = ?');
                $statement->execute([$name, $role, $active, $mustChangePassword, $id]);
            }
            if ($role === 'teacher') {
                $this->db->prepare('INSERT INTO teacher_profiles (user_id) VALUES (?) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)')->execute([$id]);
            }
            $this->saveWorkspaceGrants($id, $role, $body);
            if ((!$active || $role !== 'teacher') && !$leavingTeacher) {
                $this->db->prepare('UPDATE teacher_assignments ta JOIN subject_offerings so ON so.id = ta.offering_id JOIN academic_years ay ON ay.id = so.academic_year_id SET ta.is_active = 0, ta.ends_on = CURDATE() WHERE ta.teacher_id = ? AND ay.status = "active" AND ta.is_active = 1')->execute([$id]);
                $this->db->prepare('UPDATE homeroom_assignments ha JOIN academic_years ay ON ay.id = ha.academic_year_id SET ha.is_active = 0 WHERE ha.teacher_id = ? AND ay.status = "active"')->execute([$id]);
            }
            if ($transferSummary !== null) {
                $this->writeAudit($actor, 'teacher_duties_transferred', 'user', (string)$id, $transferSummary);
            }
            $this->writeAudit($actor, $password === null ? 'administrative_user_updated' : 'administrative_user_password_reset', 'user', (string)$id, [
                'before' => $existing,
                'after' => ['id' => $id, 'username' => $username, 'display_name' => $name, 'role' => $role, 'is_active' => $active, 'must_change_password' => $password !== null ? 1 : $mustChangePassword],
            ]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($error instanceof PDOException && (string)$error->getCode() === '23000') throw new HttpError(409, 'Username is already in use.');
            throw $error;
        }
        Http::json(['success' => true]);
    }

    private function replaceTeacher(array $body): array
    {
        $actor = Auth::requireRole('super_admin');
        $from = $this->positiveId($body['from'] ?? null, 'Outgoing teacher');
        $to = $this->positiveId($body['to'] ?? null, 'Incoming teacher');
        if ($from === $to) throw new HttpError(422, 'Choose two different teachers.');
        $apply = $this->booleanValue($body['apply'] ?? false, 'Confirmation');
        $deactivate = $this->booleanValue($body['deactivate'] ?? false, 'Deactivate account');
        $selected = [];
        foreach (['subjects','homeroom','leads'] as $key) {
            $selected[$key] = $this->booleanValue($body[$key] ?? false, $key);
        }
        $this->db->beginTransaction();
        try {
            $year = $this->db->query("SELECT id, name, CURDATE() effective_date FROM academic_years
                WHERE status='active' ORDER BY id DESC LIMIT 1 FOR UPDATE")->fetch();
            if (!$year) throw new HttpError(409, 'An active academic year is required.');
            $q = $this->db->prepare("SELECT id, display_name, username FROM users WHERE id IN (?,?)
                AND role='teacher' AND is_active=1 ORDER BY id FOR UPDATE");
            $q->execute([$from,$to]);
            $people = array_column($q->fetchAll(), null, 'id');
            if (count($people) !== 2) throw new HttpError(409, 'Both teachers must still have active teacher accounts.');
            $snapshot = $this->teacherDutySnapshot($from);
            $groups = ['subjects'=>['subject_assignments'], 'homeroom'=>['homeroom_assignments','temporary_homeroom_coverages'], 'leads'=>['subject_leads']];
            foreach ($groups as $key=>$fields) {
                if ($selected[$key]) continue;
                foreach ($fields as $field) {
                    if ($deactivate && $snapshot[$field]) throw new HttpError(422, 'Transfer all active duties before deactivating this teacher.');
                    $snapshot[$field] = [];
                }
            }
            $snapshot['counts'] = [
                'subject_assignments'=>count($snapshot['subject_assignments']),
                'homeroom_assignments'=>count($snapshot['homeroom_assignments']) + count($snapshot['temporary_homeroom_coverages']),
                'subject_leads'=>count($snapshot['subject_leads']),
            ];
            if (!array_sum($snapshot['counts'])) throw new HttpError(422, 'No selected duties to transfer. Check the outgoing teacher and selections.');
            if ($snapshot['homeroom_assignments']) {
                $hrt = $this->db->prepare('SELECT id FROM homeroom_assignments
                    WHERE academic_year_id=? AND teacher_id=? AND is_active=1 FOR UPDATE');
                $hrt->execute([$year['id'], $to]);
                if ($hrt->fetchColumn()) throw new HttpError(409, 'The incoming teacher already has an HRT assignment.');
            }
            $results = [];
            $ids = array_column($snapshot['subject_assignments'], 'offering_id');
            if ($ids) {
                $slots = implode(',', array_fill(0,count($ids),'?'));
                $lock = $this->db->prepare("SELECT id FROM subject_offerings WHERE id IN ($slots) ORDER BY id FOR UPDATE");
                $lock->execute($ids);
                $lock->fetchAll();
                $q = $this->db->prepare("SELECT rs.id, rs.status, rs.current_revision, rs.teacher_id, rs.offering_id,
                    a.id assessment_id FROM result_sets rs JOIN assessments a ON a.id=rs.assessment_id
                    WHERE rs.offering_id IN ($slots) AND ".$this->latestLogicalResultSql()." ORDER BY rs.id FOR UPDATE");
                $q->execute($ids);
                $results = $this->availableAssessmentRows($q->fetchAll());
            }
            $counts = array_count_values(array_column($results, 'status'));
            $token = hash('sha256', json_encode([$year,$people,$from,$to,$deactivate,$selected,$snapshot,$results], JSON_THROW_ON_ERROR));
            if ($apply && !hash_equals($token, (string)($body['preview'] ?? ''))) {
                throw new HttpError(409, 'These duties or results changed. Preview the replacement again.');
            }
            $plan = ['from'=>$people[$from], 'to'=>$people[$to], 'year'=>$year, 'deactivate'=>$deactivate,
                'duties'=>$snapshot, 'results'=>$counts, 'preview'=>$token];
            if ($apply) {
                $transfer = $this->transferTeacherDuties($actor, $from, [
                    'subject_teacher_id'=>$to, 'homeroom_teacher_id'=>$to, 'subject_lead_teacher_id'=>$to
                ], $snapshot);
                if ($deactivate) {
                    $this->db->prepare("UPDATE users SET is_active=0 WHERE id=? AND role='teacher'")->execute([$from]);
                }
                $this->writeAudit($actor, 'teacher_duties_transferred', 'user', (string)$from,
                    $transfer + ['outgoing'=>$people[$from], 'incoming'=>$people[$to], 'deactivated'=>$deactivate,
                    'effective_date'=>$year['effective_date'], 'result_counts'=>$counts]);
            }
            $this->db->commit();
            return $plan + ['applied'=>$apply];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function teacherDutySnapshot(int $teacherId): array
    {
        $year = $this->activeYear();
        $subjectAssignments = $homeroomAssignments = $temporaryCoverages = $subjectLeads = [];
        if ($year) {
            $subjectQuery = $this->db->prepare(
                'SELECT ta.offering_id, so.section_id, sec.class_id, c.name AS class_name,
                        sec.name AS section_name, sub.id AS subject_id, sub.name AS subject_name
                 FROM teacher_assignments ta
                 JOIN subject_offerings so ON so.id = ta.offering_id
                 JOIN sections sec ON sec.id = so.section_id
                 JOIN classes c ON c.id = sec.class_id
                 JOIN subjects sub ON sub.id = so.subject_id
                 WHERE ta.teacher_id = ? AND ta.is_active = 1 AND so.academic_year_id = ?
                 ORDER BY ta.offering_id'
            );
            $subjectQuery->execute([$teacherId, $year['id']]);
            $subjectAssignments = $subjectQuery->fetchAll();
            $homeroomQuery = $this->db->prepare(
                'SELECT ha.id, ha.section_id, sec.class_id, c.name AS class_name, sec.name AS section_name
                 FROM homeroom_assignments ha
                 JOIN sections sec ON sec.id = ha.section_id
                 JOIN classes c ON c.id = sec.class_id
                 WHERE ha.teacher_id = ? AND ha.academic_year_id = ? AND ha.is_active = 1
                 ORDER BY ha.section_id'
            );
            $homeroomQuery->execute([$teacherId, $year['id']]);
            $homeroomAssignments = $homeroomQuery->fetchAll();
            $temporaryQuery = $this->db->prepare(
                'SELECT id, section_id, regular_teacher_id, covering_teacher_id, starts_on, ends_on
                 FROM temporary_homeroom_coverages
                 WHERE academic_year_id = ? AND cancelled_at IS NULL AND ends_on >= CURDATE()
                   AND (regular_teacher_id = ? OR covering_teacher_id = ?)
                 ORDER BY section_id, starts_on'
            );
            $temporaryQuery->execute([$year['id'], $teacherId, $teacherId]);
            $temporaryCoverages = $temporaryQuery->fetchAll();
            $leadQuery = $this->db->prepare(
                'SELECT lead.class_id, c.name AS class_name, lead.subject_id, sub.name AS subject_name
                 FROM teacher_subject_leads lead
                 JOIN classes c ON c.id = lead.class_id
                 JOIN subjects sub ON sub.id = lead.subject_id
                 WHERE lead.lead_teacher_id = ? AND lead.academic_year_id = ? AND lead.is_active = 1
                 ORDER BY lead.class_id, lead.subject_id'
            );
            $leadQuery->execute([$teacherId, $year['id']]);
            $subjectLeads = $leadQuery->fetchAll();
        }
        return [
            'academic_year' => $year,
            'subject_assignments' => $subjectAssignments,
            'homeroom_assignments' => $homeroomAssignments,
            'temporary_homeroom_coverages' => $temporaryCoverages,
            'subject_leads' => $subjectLeads,
            'counts' => [
                'subject_assignments' => count($subjectAssignments),
                'homeroom_assignments' => count($homeroomAssignments) + count($temporaryCoverages),
                'subject_leads' => count($subjectLeads),
            ],
        ];
    }

    private function transferTeacherDuties(array $actor, int $teacherId, mixed $dutyTransfers, ?array $snapshot = null): array
    {
        $snapshot ??= $this->teacherDutySnapshot($teacherId);
        $counts = $snapshot['counts'];
        $total = array_sum($counts);
        if ($total === 0) return ['academic_year_id' => $snapshot['academic_year']['id'] ?? null, 'transferred' => []];
        if (!is_array($dutyTransfers)) {
            throw new HttpError(422, 'Choose replacement teacher(s) for this teacher’s active duties before deactivating the account.');
        }

        $replacements = [
            'subject_assignments' => $counts['subject_assignments']
                ? $this->positiveId($dutyTransfers['subject_teacher_id'] ?? null, 'Subject assignment replacement') : null,
            'homeroom_assignments' => $counts['homeroom_assignments']
                ? $this->positiveId($dutyTransfers['homeroom_teacher_id'] ?? null, 'HRT replacement') : null,
            'subject_leads' => $counts['subject_leads']
                ? $this->positiveId($dutyTransfers['subject_lead_teacher_id'] ?? null, 'Subject-lead replacement') : null,
        ];
        $replacementIds = array_values(array_unique(array_filter($replacements, static fn(?int $id): bool => $id !== null)));
        if (in_array($teacherId, $replacementIds, true)) {
            throw new HttpError(422, 'A teacher cannot be selected as their own replacement.');
        }
        sort($replacementIds, SORT_NUMERIC);
        $lockTeacher = $this->db->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher' AND is_active = 1 FOR UPDATE");
        foreach ($replacementIds as $replacementId) {
            $lockTeacher->execute([$replacementId]);
            if (!$lockTeacher->fetchColumn()) throw new HttpError(422, 'Each replacement must be an active teacher.');
        }

        $yearId = (int)$snapshot['academic_year']['id'];
        $subjectRows = $snapshot['subject_assignments'];
        $homeroomRows = $snapshot['homeroom_assignments'];
        $temporaryCoverages = $snapshot['temporary_homeroom_coverages'];
        $leadRows = $snapshot['subject_leads'];
        if ($subjectRows) {
            $lock = $this->db->prepare('SELECT id FROM teacher_assignments WHERE offering_id = ? AND teacher_id = ? AND is_active = 1 FOR UPDATE');
            foreach ($subjectRows as $row) {
                $lock->execute([$row['offering_id'], $teacherId]);
                if (!$lock->fetchColumn()) throw new HttpError(409, 'Subject assignments changed during the transfer. Reload and retry.');
            }
        }
        if ($homeroomRows) {
            $homeroomLock = $this->db->prepare(
                'SELECT section_id FROM homeroom_assignments WHERE academic_year_id = ? AND teacher_id = ? AND is_active = 1 FOR UPDATE'
            );
            $homeroomLock->execute([$yearId, $teacherId]);
            if (count($homeroomLock->fetchAll(PDO::FETCH_COLUMN)) !== count($homeroomRows)) {
                throw new HttpError(409, 'HRT assignments changed during the transfer. Reload and retry.');
            }
            $targetSections = $this->db->prepare(
                'SELECT section_id FROM homeroom_assignments WHERE academic_year_id = ? AND teacher_id = ? AND is_active = 1 FOR UPDATE'
            );
            $targetSections->execute([$yearId, $replacements['homeroom_assignments']]);
            $outgoingSections = array_map(static fn(array $row): int => (int)$row['section_id'], $homeroomRows);
            foreach ($targetSections->fetchAll(PDO::FETCH_COLUMN) as $sectionId) {
                if (!in_array((int)$sectionId, $outgoingSections, true)) {
                    throw new HttpError(409, 'The selected HRT replacement already has another active HRT assignment. Choose a teacher without an HRT conflict.');
                }
            }
        }
        foreach ($temporaryCoverages as $coverage) {
            $regularId = (int)$coverage['regular_teacher_id'];
            $coverId = (int)$coverage['covering_teacher_id'];
            if (($regularId === $teacherId && (int)$replacements['homeroom_assignments'] === $coverId)
                || ($coverId === $teacherId && (int)$replacements['homeroom_assignments'] === $regularId)) {
                throw new HttpError(409, 'The replacement cannot already be the other teacher in a temporary HRT coverage. Choose another teacher or cancel that coverage first.');
            }
        }

        $transferred = ['subject_assignments' => 0, 'homeroom_assignments' => 0, 'subject_leads' => 0];
        foreach ($subjectRows as $row) {
            $this->writeTeacherAssignment($actor, (int)$row['offering_id'], (int)$replacements['subject_assignments'], true);
            $transferred['subject_assignments']++;
        }
        foreach ($homeroomRows as $row) {
            $sectionId = (int)$row['section_id'];
            $replacementId = (int)$replacements['homeroom_assignments'];
            $this->db->prepare(
                'UPDATE homeroom_assignments SET is_active = 0, ends_on = CURDATE()
                 WHERE academic_year_id = ? AND section_id = ? AND teacher_id = ? AND is_active = 1'
            )->execute([$yearId, $sectionId, $teacherId]);
            $existingReplacement = $this->db->prepare(
                'SELECT id FROM homeroom_assignments WHERE academic_year_id = ? AND section_id = ? AND teacher_id = ? FOR UPDATE'
            );
            $existingReplacement->execute([$yearId, $sectionId, $replacementId]);
            $assignmentId = $existingReplacement->fetchColumn();
            if ($assignmentId !== false) {
                $this->db->prepare(
                    'UPDATE homeroom_assignments SET is_active = 1, starts_on = CURDATE(), ends_on = NULL WHERE id = ?'
                )->execute([$assignmentId]);
            } else {
                $this->db->prepare(
                    'INSERT INTO homeroom_assignments (academic_year_id, section_id, teacher_id, is_active, starts_on)
                     VALUES (?, ?, ?, 1, CURDATE())'
                )->execute([$yearId, $sectionId, $replacementId]);
                $assignmentId = $this->db->lastInsertId();
            }
            $this->writeAudit($actor, 'homeroom_assignment_transferred', 'homeroom_assignment', (string)$assignmentId, [
                'before' => ['teacher_id' => $teacherId],
                'after' => ['teacher_id' => $replacementId, 'section_id' => $sectionId, 'academic_year_id' => $yearId],
            ]);
            $transferred['homeroom_assignments']++;
        }
        foreach ($temporaryCoverages as $coverage) {
            $replacementId = (int)$replacements['homeroom_assignments'];
            $updateCoverage = $this->db->prepare(
                'UPDATE temporary_homeroom_coverages
                 SET regular_teacher_id = CASE WHEN regular_teacher_id = ? THEN ? ELSE regular_teacher_id END,
                     covering_teacher_id = CASE WHEN covering_teacher_id = ? THEN ? ELSE covering_teacher_id END
                 WHERE id = ? AND cancelled_at IS NULL'
            );
            $updateCoverage->execute([
                $teacherId, $replacementId, $teacherId, $replacementId, $coverage['id'],
            ]);
            if ($updateCoverage->rowCount() !== 1) {
                throw new HttpError(409, 'Temporary HRT coverage changed during the transfer. Reload and retry.');
            }
            $this->writeAudit($actor, 'temporary_homeroom_coverage_transferred', 'temporary_homeroom_coverage',
                (string)$coverage['id'], [
                    'before' => [
                        'regular_teacher_id' => (int)$coverage['regular_teacher_id'],
                        'covering_teacher_id' => (int)$coverage['covering_teacher_id'],
                    ],
                    'after' => [
                        'regular_teacher_id' => (int)$coverage['regular_teacher_id'] === $teacherId
                            ? $replacementId : (int)$coverage['regular_teacher_id'],
                        'covering_teacher_id' => (int)$coverage['covering_teacher_id'] === $teacherId
                            ? $replacementId : (int)$coverage['covering_teacher_id'],
                    ],
                ]);
            $transferred['homeroom_assignments']++;
        }
        foreach ($leadRows as $row) {
            $replacementId = (int)$replacements['subject_leads'];
            $this->db->prepare(
                'UPDATE result_sets result
                 JOIN subject_offerings offering ON offering.id = result.offering_id
                 JOIN sections section ON section.id = offering.section_id
                 SET result.team_review_bypassed_at = COALESCE(result.team_review_bypassed_at, UTC_TIMESTAMP()),
                     result.team_review_bypassed_by = COALESCE(result.team_review_bypassed_by, ?)
                 WHERE result.academic_year_id = ? AND result.teacher_id = ?
                   AND section.class_id = ? AND offering.subject_id = ?
                   AND result.status = "submitted" AND result.team_approved_at IS NULL'
            )->execute([$teacherId, $yearId, $teacherId, $row['class_id'], $row['subject_id']]);
            $updateLead = $this->db->prepare(
                'UPDATE teacher_subject_leads
                 SET lead_teacher_id = ?, starts_on = CURDATE(), ends_on = NULL, updated_by = ?
                 WHERE academic_year_id = ? AND class_id = ? AND subject_id = ? AND lead_teacher_id = ? AND is_active = 1'
            );
            $updateLead->execute([$replacementId, $actor['id'], $yearId, $row['class_id'], $row['subject_id'], $teacherId]);
            if ($updateLead->rowCount() !== 1) {
                throw new HttpError(409, 'Subject-lead assignment could not be transferred. Reload and retry.');
            }
            $this->db->prepare(
                'UPDATE result_sets result
                 JOIN subject_offerings offering ON offering.id = result.offering_id
                 JOIN sections section ON section.id = offering.section_id
                 SET result.team_approved_at = NULL, result.team_approved_by = NULL
                 WHERE result.academic_year_id = ? AND section.class_id = ? AND offering.subject_id = ?
                   AND result.status = "submitted" AND result.team_approved_at IS NOT NULL'
            )->execute([$yearId, $row['class_id'], $row['subject_id']]);
            $this->writeAudit($actor, 'subject_team_lead_transferred', 'teacher_subject_lead',
                $yearId . ':' . $row['class_id'] . ':' . $row['subject_id'], [
                    'before' => ['lead_teacher_id' => $teacherId],
                    'after' => ['lead_teacher_id' => $replacementId],
                ]);
            $transferred['subject_leads']++;
        }
        return [
            'academic_year_id' => $yearId,
            'transferred' => $transferred,
            'replacements' => $replacements,
        ];
    }

    private function saveWorkspaceGrants(int $id, string $primary, array $body): void
    {
        if (!array_key_exists('additional_workspaces', $body) && in_array($primary, Auth::SWITCHABLE_ROLES, true)) return;
        $roles = $body['additional_workspaces'] ?? [];
        if (!is_array($roles) || count($roles) > 3) throw new HttpError(422, 'Choose valid extra workspaces.');
        foreach ($roles as $role) {
            if (!in_array($role, Auth::SWITCHABLE_ROLES, true) || !in_array($primary, Auth::SWITCHABLE_ROLES, true)) {
                throw new HttpError(422, 'Additional workspaces are available to Admissions, Accounts and HR users.');
            }
        }
        $this->db->prepare('DELETE FROM user_workspace_roles WHERE user_id=?')->execute([$id]);
        $insert = $this->db->prepare('INSERT INTO user_workspace_roles (user_id,role) VALUES (?,?)');
        foreach (array_unique($roles) as $role) if ($role !== $primary) $insert->execute([$id, $role]);
    }

    private function saveSubjectLead(array $actor, array $body): void
    {
        $year = $this->activeYear();
        if (!$year) throw new HttpError(409, 'Set an active academic year before assigning subject leads.');
        $yearId = (int)$year['id'];
        $classId = $this->positiveId($body['class_id'] ?? null, 'Class');
        $subjectId = $this->positiveId($body['subject_id'] ?? null, 'Subject');
        $active = array_key_exists('is_active', $body)
            ? $this->booleanValue($body['is_active'], 'Assignment status')
            : true;
        $leadId = $active ? $this->positiveId($body['lead_teacher_id'] ?? null, 'Lead teacher') : null;

        $this->db->beginTransaction();
        try {
            $yearLock = $this->db->prepare('SELECT id FROM academic_years WHERE id = ? AND status = "active" FOR UPDATE');
            $yearLock->execute([$yearId]);
            if (!$yearLock->fetch()) throw new HttpError(409, 'The active academic year changed. Reload the page and try again.');

            if ($active) {
                $teacher = $this->db->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher' AND is_active = 1 FOR UPDATE");
                $teacher->execute([$leadId]);
                if (!$teacher->fetch()) throw new HttpError(422, 'Select an active teacher as the subject lead.');
                $offering = $this->db->prepare(
                    'SELECT 1 FROM subject_offerings so
                     JOIN sections sec ON sec.id = so.section_id AND sec.class_id = ?
                     JOIN classes c ON c.id = sec.class_id AND c.is_active = 1
                     JOIN subjects sub ON sub.id = so.subject_id AND sub.is_active = 1
                     WHERE so.academic_year_id = ? AND so.subject_id = ?
                       AND so.is_active = 1 AND sec.is_active = 1 LIMIT 1'
                );
                $offering->execute([$classId, $yearId, $subjectId]);
                if (!$offering->fetch()) throw new HttpError(422, 'Choose a subject offered in an active section of this class for the current academic year.');
            }

            $beforeQuery = $this->db->prepare(
                'SELECT lead_teacher_id, is_active FROM teacher_subject_leads
                 WHERE academic_year_id = ? AND class_id = ? AND subject_id = ? FOR UPDATE'
            );
            $beforeQuery->execute([$yearId, $classId, $subjectId]);
            $before = $beforeQuery->fetch() ?: null;
            $changed = $active
                ? !$before || !(int)$before['is_active'] || (int)$before['lead_teacher_id'] !== $leadId
                : $before && (int)$before['is_active'] === 1;

            if ($active) {
                if ($before) {
                    $save = $this->db->prepare(
                        'UPDATE teacher_subject_leads
                         SET starts_on = IF(is_active = 0 OR lead_teacher_id <> ?, CURDATE(), starts_on), ends_on = NULL,
                             lead_teacher_id = ?, is_active = 1, updated_by = ?
                         WHERE academic_year_id = ? AND class_id = ? AND subject_id = ?'
                    );
                    $save->execute([$leadId, $leadId, $actor['id'], $yearId, $classId, $subjectId]);
                } else {
                    $save = $this->db->prepare(
                        'INSERT INTO teacher_subject_leads
                            (academic_year_id, class_id, subject_id, lead_teacher_id, is_active, starts_on, assigned_by, updated_by)
                         VALUES (?, ?, ?, ?, 1, CURDATE(), ?, ?)'
                    );
                    $save->execute([$yearId, $classId, $subjectId, $leadId, $actor['id'], $actor['id']]);
                }
            } elseif ($before && (int)$before['is_active'] === 1) {
                $this->db->prepare(
                    'UPDATE teacher_subject_leads SET is_active = 0, ends_on = CURDATE(), updated_by = ?
                     WHERE academic_year_id = ? AND class_id = ? AND subject_id = ?'
                )->execute([$actor['id'], $yearId, $classId, $subjectId]);
            }

            if ($changed) {
                if ($before && (int)$before['is_active'] === 1
                    && (!$active || (int)$before['lead_teacher_id'] !== $leadId)) {
                    $this->db->prepare(
                        'UPDATE result_sets result
                         JOIN subject_offerings offering ON offering.id = result.offering_id
                         JOIN sections section ON section.id = offering.section_id
                         SET result.team_approved_at = NULL, result.team_approved_by = NULL
                         WHERE result.academic_year_id = ? AND section.class_id = ?
                           AND offering.subject_id = ? AND result.status = "submitted"
                           AND result.team_approved_at IS NOT NULL'
                    )->execute([$yearId, $classId, $subjectId]);
                }
                $this->writeAudit($actor, $active ? 'subject_team_lead_assigned' : 'subject_team_lead_removed',
                    'teacher_subject_lead', $yearId . ':' . $classId . ':' . $subjectId, [
                        'before' => $before,
                        'after' => ['academic_year_id' => $yearId, 'class_id' => $classId, 'subject_id' => $subjectId,
                            'lead_teacher_id' => $leadId, 'is_active' => $active],
                    ]);
            }
            $this->db->commit();
            Http::json(['success' => true], $active ? ($changed ? 201 : 200) : 200);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function saveTemporaryHomeroomCoverage(array $actor, array $body): void
    {
        if (isset($body['cancel_id'])) {
            $coverageId = $this->positiveId($body['cancel_id'], 'Temporary coverage');
            $this->db->beginTransaction();
            try {
                $query = $this->db->prepare(
                    'SELECT academic_year_id, section_id, covering_teacher_id, starts_on, ends_on
                     FROM temporary_homeroom_coverages WHERE id = ? AND cancelled_at IS NULL FOR UPDATE'
                );
                $query->execute([$coverageId]);
                $coverage = $query->fetch();
                if (!$coverage) throw new HttpError(404, 'Temporary coverage was not found or was already cancelled.');
                $this->db->prepare(
                    'UPDATE temporary_homeroom_coverages SET cancelled_by = ?, cancelled_at = UTC_TIMESTAMP()
                     WHERE id = ?'
                )->execute([$actor['id'], $coverageId]);
                $this->writeAudit($actor, 'temporary_homeroom_coverage_cancelled', 'temporary_homeroom_coverage', (string)$coverageId, [
                    'before' => $coverage, 'after' => ['cancelled' => true],
                ]);
                $this->db->commit();
                Http::json(['success' => true]);
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $error;
            }
        }

        $yearId = $this->positiveId($body['academic_year_id'] ?? $this->activeYear()['id'] ?? null, 'Academic year');
        $sectionId = $this->positiveId($body['section_id'] ?? null, 'Section');
        $coveringTeacherId = $this->positiveId($body['covering_teacher_id'] ?? null, 'Covering teacher');
        $startsOn = $this->nullableDate($body['starts_on'] ?? null);
        $endsOn = $this->nullableDate($body['ends_on'] ?? null);
        $reason = $this->nullableString($body['reason'] ?? null, 500);
        if ($startsOn === null || $endsOn === null || $startsOn > $endsOn || $reason === null) {
            throw new HttpError(422, 'Provide a valid date range and a reason for temporary HRT coverage.');
        }

        $this->db->beginTransaction();
        try {
            $yearQuery = $this->db->prepare(
                'SELECT id, starts_on, ends_on FROM academic_years WHERE id = ? AND status = "active" FOR UPDATE'
            );
            $yearQuery->execute([$yearId]);
            $year = $yearQuery->fetch();
            if (!$year) throw new HttpError(409, 'Temporary HRT coverage can only be scheduled in the active academic year.');
            if (($year['starts_on'] !== null && $startsOn < $year['starts_on'])
                || ($year['ends_on'] !== null && $endsOn > $year['ends_on'])) {
                throw new HttpError(422, 'The coverage dates must fall within the academic year.');
            }
            $sectionQuery = $this->db->prepare(
                'SELECT ha.teacher_id, regular.display_name
                 FROM homeroom_assignments ha
                 JOIN users regular ON regular.id = ha.teacher_id AND regular.role = "teacher" AND regular.is_active = 1
                 JOIN sections sec ON sec.id = ha.section_id AND sec.is_active = 1
                 WHERE ha.academic_year_id = ? AND ha.section_id = ? AND ha.is_active = 1
                 FOR UPDATE'
            );
            $sectionQuery->execute([$yearId, $sectionId]);
            $regular = $sectionQuery->fetch();
            if (!$regular) throw new HttpError(422, 'Choose a section with an active regular HRT assignment.');
            if ((int)$regular['teacher_id'] === $coveringTeacherId) {
                throw new HttpError(422, 'The regular HRT cannot be selected as their own temporary cover.');
            }
            $coverTeacher = $this->db->prepare(
                "SELECT id FROM users WHERE id = ? AND role = 'teacher' AND is_active = 1 FOR UPDATE"
            );
            $coverTeacher->execute([$coveringTeacherId]);
            if (!$coverTeacher->fetchColumn()) throw new HttpError(422, 'Select an active teacher as the temporary cover.');
            $overlap = $this->db->prepare(
                'SELECT id FROM temporary_homeroom_coverages
                 WHERE academic_year_id = ? AND section_id = ? AND cancelled_at IS NULL
                   AND starts_on <= ? AND ends_on >= ? LIMIT 1 FOR UPDATE'
            );
            $overlap->execute([$yearId, $sectionId, $endsOn, $startsOn]);
            if ($overlap->fetchColumn()) {
                throw new HttpError(409, 'Another temporary HRT cover overlaps these dates for this section.');
            }
            $insert = $this->db->prepare(
                'INSERT INTO temporary_homeroom_coverages
                    (academic_year_id, section_id, regular_teacher_id, covering_teacher_id, starts_on, ends_on, reason, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([$yearId, $sectionId, $regular['teacher_id'], $coveringTeacherId, $startsOn, $endsOn, $reason, $actor['id']]);
            $coverageId = (int)$this->db->lastInsertId();
            $this->writeAudit($actor, 'temporary_homeroom_coverage_created', 'temporary_homeroom_coverage', (string)$coverageId, [
                'academic_year_id' => $yearId, 'section_id' => $sectionId,
                'regular_teacher_id' => (int)$regular['teacher_id'], 'covering_teacher_id' => $coveringTeacherId,
                'starts_on' => $startsOn, 'ends_on' => $endsOn, 'reason' => $reason,
            ]);
            $this->db->commit();
            Http::json(['success' => true, 'id' => $coverageId], 201);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function saveAssignment(array $actor, array $body): void
    {
        $teacherId = $this->positiveId($body['teacher_id'] ?? null, 'Teacher');
        $selection = array_key_exists('offering_ids', $body) ? $body['offering_ids'] : [$body['offering_id'] ?? null];
        if (!is_array($selection) || !$selection || count($selection) > 500) {
            throw new HttpError(422, 'Select between 1 and 500 subject offerings.');
        }
        $offeringIds = array_unique(array_map(fn($id): int => $this->positiveId($id, 'Subject offering'), $selection));
        sort($offeringIds, SORT_NUMERIC);
        $active = array_key_exists('is_active', $body)
            ? $this->booleanValue($body['is_active'], 'Assignment status')
            : true;
        $this->db->beginTransaction();
        try {
            $teacher = $this->db->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher' AND (? = 0 OR is_active = 1) FOR UPDATE");
            $teacher->execute([$teacherId, $active ? 1 : 0]);
            if (!$teacher->fetch()) throw new HttpError(422, $active ? 'Select an active teacher.' : 'Select an existing teacher account.');
            $lock = $this->db->prepare('SELECT id, academic_year_id, is_active FROM subject_offerings WHERE id = ? FOR UPDATE');
            $offerings = [];
            foreach ($offeringIds as $offeringId) {
                $lock->execute([$offeringId]);
                $offerings[] = $lock->fetch();
            }
            $activeYearId = $active ? (int)($this->activeYear()['id'] ?? 0) : 0;
            foreach ($offerings as $offering) {
                if (!$offering || ($active && (!(int)$offering['is_active']
                    || (int)$offering['academic_year_id'] !== $activeYearId))) {
                    throw new HttpError(422, $active ? 'Select active offerings in the current academic year.' : 'The subject offering was not found.');
                }
            }
            foreach ($offeringIds as $offeringId) {
                $this->writeTeacherAssignment($actor, $offeringId, $teacherId, $active);
            }
            $this->db->commit();
            Http::json(['success' => true, 'assignment_count' => count($offeringIds)], $active ? 201 : 200);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function writeTeacherAssignment(array $actor, int $offeringId, int $teacherId, bool $active): void
    {
        $beforeQuery = $this->db->prepare('SELECT teacher_id, is_active FROM teacher_assignments WHERE offering_id = ?');
        $beforeQuery->execute([$offeringId]);
        $before = $beforeQuery->fetchAll();
        if ($active) {
            $this->db->prepare('UPDATE teacher_assignments SET is_active = 0, ends_on = CURDATE() WHERE offering_id = ? AND teacher_id <> ? AND is_active = 1')->execute([$offeringId, $teacherId]);
        }
        $query = $this->db->prepare('INSERT INTO teacher_assignments (offering_id, teacher_id, is_active, starts_on, ends_on) VALUES (?, ?, ?, IF(?=1,CURDATE(),NULL), IF(?=0,CURDATE(),NULL)) ON DUPLICATE KEY UPDATE starts_on=IF(is_active=0 AND VALUES(is_active)=1,CURDATE(),starts_on), ends_on=VALUES(ends_on), is_active=VALUES(is_active)');
        $query->execute([$offeringId, $teacherId, (int)$active, (int)$active, (int)$active]);
        $find = $this->db->prepare('SELECT id FROM teacher_assignments WHERE offering_id = ? AND teacher_id = ?');
        $find->execute([$offeringId, $teacherId]);
        $assignmentId = (string)$find->fetchColumn();
        $handovers = $active ? $this->handoverEditableResults($actor, $offeringId, $teacherId) : [];
        $this->writeAudit($actor, $active ? 'teacher_assignment_changed' : 'teacher_assignment_removed', 'teacher_assignment', $assignmentId, [
            'before' => $before, 'after' => ['offering_id' => $offeringId, 'teacher_id' => $teacherId, 'is_active' => $active], 'draft_handovers' => $handovers,
        ]);
    }

    private function handoverEditableResults(array $actor, int $offeringId, int $teacherId): array
    {
        // Never rewrite a superseded draft or a removed assessment during a handover.
        $query = $this->db->prepare("SELECT rs.* FROM result_sets rs JOIN assessments a ON a.id=rs.assessment_id
            WHERE rs.offering_id=? AND rs.teacher_id<>? AND rs.status IN ('draft','returned')
            AND ".$this->latestLogicalResultSql()." ORDER BY rs.id FOR UPDATE");
        $query->execute([$offeringId, $teacherId]);
        $handovers = [];
        foreach ($this->availableAssessmentRows($query->fetchAll()) as $result) {
            $revisionNumber = (int)$result['current_revision'];
            $previousRevisionId = $revisionNumber > 0 ? $this->currentRevisionId((int)$result['id'], $revisionNumber) : null;
            $revisionId = null;
            if ($previousRevisionId !== null) {
                // Copy exactly: handover changes responsibility, never marks, grades,
                // awards, comments, saved maxima or calculation provenance.
                $copyRevision = $this->db->prepare("INSERT INTO result_revisions (result_set_id, revision_number, structure_version_id, changed_by, source, change_note, is_submitted) SELECT result_set_id, ?, structure_version_id, ?, ?, 'Unfinished result handed over after teacher assignment change.', is_submitted FROM result_revisions WHERE id = ?");
                $copyRevision->execute([$revisionNumber + 1, $actor['id'], $actor['role'], $previousRevisionId]);
                $revisionId = (int)$this->db->lastInsertId();
                $this->db->prepare('INSERT INTO student_result_rows (revision_id, student_id, formative_marks, summative_marks, exam_attendance, grade, effective_percentage,eligible_maximum,eligible_fa_maximum,eligible_sa_maximum, award_note, teacher_comment) SELECT ?, student_id, formative_marks, summative_marks, exam_attendance, grade, effective_percentage,eligible_maximum,eligible_fa_maximum,eligible_sa_maximum, award_note, teacher_comment FROM student_result_rows WHERE revision_id = ?')->execute([$revisionId, $previousRevisionId]);
                $this->db->prepare('INSERT INTO result_calculation_inputs (result_revision_id, source_revision_id, source_assessment_id, component, method, weight_percent, source_maximum, target_maximum) SELECT ?, source_revision_id, source_assessment_id, component, method, weight_percent, source_maximum, target_maximum FROM result_calculation_inputs WHERE result_revision_id = ?')->execute([$revisionId, $previousRevisionId]);
                $this->db->prepare('INSERT INTO result_overall_blend_inputs (result_revision_id, source_revision_id, source_assessment_id, weight_percent) SELECT ?, source_revision_id, source_assessment_id, weight_percent FROM result_overall_blend_inputs WHERE result_revision_id = ?')->execute([$revisionId, $previousRevisionId]);
                $this->db->prepare('UPDATE exam_attendance_cases SET revision_id = ? WHERE result_set_id = ? AND status = "pending"')->execute([$revisionId, $result['id']]);
                $revisionNumber++;
            }
            $this->db->prepare('UPDATE result_sets SET teacher_id = ?, current_revision = ? WHERE id = ?')->execute([$teacherId, $revisionNumber, $result['id']]);
            $details = ['before' => ['teacher_id' => (int)$result['teacher_id'], 'revision_id' => $previousRevisionId], 'after' => ['teacher_id' => $teacherId, 'revision_id' => $revisionId], 'status' => $result['status']];
            $this->writeAudit($actor, 'unfinished_result_handed_over', 'result_set', (string)$result['id'], $details);
            $handovers[] = (int)$result['id'];
        }
        return $handovers;
    }

    private function saveStructure(array $actor, array $body): void
    {
        $this->validateImpactPreview($actor, 'structure', $body);
        $yearId = $this->positiveId($body['academic_year_id'] ?? null, 'Academic year');
        $classId = $this->positiveId($body['class_id'] ?? null, 'Class');
        $assessments = $body['assessments'] ?? null;
        if (!is_array($assessments) || count($assessments) > 50) throw new HttpError(422, 'Assessment list must contain at most 50 items.');
        $class = $this->db->prepare('SELECT id FROM classes WHERE id = ? AND is_active = 1');
        $class->execute([$classId]);
        if (!$class->fetch()) throw new HttpError(404, 'Class was not found.');

        $latest = $this->db->prepare('SELECT id, version_number FROM exam_structure_versions WHERE academic_year_id = ? AND class_id = ? ORDER BY version_number DESC LIMIT 1');
        $latest->execute([$yearId, $classId]);
        $prior = $latest->fetch() ?: null;
        $previousKeys = [];
        if ($prior) {
            $previous = $this->db->prepare('SELECT stable_key FROM assessments WHERE structure_version_id = ?');
            $previous->execute([$prior['id']]);
            $previousKeys = $previous->fetchAll(PDO::FETCH_COLUMN);
        }
        $knownKeysQuery = $this->db->prepare('SELECT DISTINCT a.stable_key FROM assessments a JOIN exam_structure_versions v ON v.id = a.structure_version_id WHERE v.academic_year_id = ? AND v.class_id = ?');
        $knownKeysQuery->execute([$yearId, $classId]);
        $knownKeys = $knownKeysQuery->fetchAll(PDO::FETCH_COLUMN);
        $normalized = [];
        $keys = [];
        foreach ($assessments as $index => $assessment) {
            if (!is_array($assessment)) throw new HttpError(422, 'Assessment item is invalid.');
            $key = trim((string)($assessment['stable_key'] ?? ''));
            $type = (string)($assessment['type'] ?? '');
            $mode = (string)($assessment['mode'] ?? 'standalone');
            $name = trim((string)($assessment['name'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9._-]{1,100}$/', $key) || isset($keys[$key])) throw new HttpError(422, 'Assessment stable keys must be valid and unique.');
            if (!in_array($type, ['checkpoint', 'mid_term', 'final_term'], true)
                || !in_array($mode, ['standalone', 'calculated', 'overall_blend'], true)
                || ($type === 'checkpoint' && $mode !== 'standalone')) {
                throw new HttpError(422, 'Assessment type or calculation mode is invalid.');
            }
            if ($name === '' || mb_strlen($name) > 140) throw new HttpError(422, 'Assessment name must be between 1 and 140 characters.');
            if ($mode === 'calculated' && $type === 'checkpoint') throw new HttpError(422, 'Checkpoints cannot be calculated terms.');
            if ($type === 'mid_term' || $type === 'final_term') {
                foreach ($normalized as $existing) {
                    if ($existing['type'] === $type) {
                        throw new HttpError(422, $type === 'mid_term'
                            ? 'A class structure can include only one Mid-Term.'
                            : 'A class structure can include only one Final Term.');
                    }
                }
            }
            $keys[$key] = $index;
            $normalized[] = ['key' => $key, 'type' => $type, 'mode' => $mode, 'method' => (string)($assessment['method'] ?? 'sum'), 'name' => $name, 'active' => !empty($assessment['is_active']), 'teacher_comments' => !empty($assessment['teacher_comments']), 'deadline' => $this->nullableDateTime($assessment['entry_deadline'] ?? null), 'components' => $assessment['components'] ?? [], 'sources' => $assessment['sources'] ?? [], 'overall_sources' => $assessment['overall_sources'] ?? []];
        }
        $sourceReferences = [];
        $overallBlendReferences = [];
        foreach ($normalized as $index => $assessment) {
            foreach (['fa', 'sa'] as $component) {
                $settings = $assessment['components'][$component] ?? null;
                if (!is_array($settings) || !array_key_exists('included', $settings)) throw new HttpError(422, 'Every assessment must configure F.A. and S.A.');
                $maximum = filter_var($settings['maximum_marks'] ?? $settings['max'] ?? null, FILTER_VALIDATE_FLOAT);
                $included = (bool)$settings['included'];
                if ($included && ($maximum === false || !is_finite((float)$maximum) || $maximum < 0.01 || $maximum > 100000
                    || abs((float)$maximum*100-round((float)$maximum*100))>0.000001)) throw new HttpError(422, 'Included component maxima must be between 0.01 and 100000 with at most two decimal places.');
                $sources = $assessment['sources'][$component] ?? [];
                if ($assessment['mode'] === 'calculated' && $included) {
                    if (!is_array($sources) || count($sources) === 0) throw new HttpError(422, 'Select at least one earlier assessment for each included calculated component.');
                    $weights = 0.0;
                    $sourceReferences[$index][$component] = [];
                    $seenSources = [];
                    foreach ($sources as $source) {
                        if (!is_array($source)) throw new HttpError(422, 'A selected calculation source is invalid.');
                        $sourceKey = (string)($source['assessment_key'] ?? '');
                        $sourceId = null;
                        if ($sourceKey !== '' && isset($keys[$sourceKey]) && $keys[$sourceKey] < $index) {
                            $sourceIndex = $keys[$sourceKey];
                            if (empty($normalized[$sourceIndex]['components'][$component]['included'])) throw new HttpError(422, 'A source assessment must include the selected component.');
                            $sourceKey = $normalized[$sourceIndex]['key'];
                        } else {
                            $rawSourceId = $source['assessment_id'] ?? null;
                            if ($rawSourceId === null && ctype_digit($sourceKey)) $rawSourceId = $sourceKey;
                            $sourceId = $this->positiveId($rawSourceId, 'Source assessment');
                            $validSource = $this->db->prepare(
                                "SELECT a.id, a.type FROM assessments a
                                 JOIN exam_structure_versions v ON v.id = a.structure_version_id
                                 JOIN assessment_components ac ON ac.assessment_id = a.id AND ac.component = ? AND ac.is_included = 1
                                 WHERE a.id = ? AND v.academic_year_id = ? AND v.class_id = ?
                                   AND ((EXISTS (SELECT 1 FROM result_sets rs WHERE rs.assessment_id = a.id AND rs.status = 'approved')
                                   AND (SELECT COUNT(*) FROM subject_offerings so JOIN sections sec ON sec.id = so.section_id
                                        WHERE so.academic_year_id = v.academic_year_id AND sec.class_id = v.class_id AND so.is_active = 1) > 0
                                   AND (SELECT COUNT(DISTINCT rs.offering_id) FROM result_sets rs
                                        WHERE rs.assessment_id = a.id AND rs.status = 'approved') = (
                                        SELECT COUNT(*) FROM subject_offerings so JOIN sections sec ON sec.id = so.section_id
                                        WHERE so.academic_year_id = v.academic_year_id AND sec.class_id = v.class_id AND so.is_active = 1
                                   )) OR EXISTS (
                                       SELECT 1 FROM assessment_calculation_sources retained_source
                                       JOIN assessments retained_target ON retained_target.id = retained_source.target_assessment_id
                                       JOIN exam_structure_versions retained_version ON retained_version.id = retained_target.structure_version_id
                                       WHERE retained_source.source_assessment_id = a.id AND retained_source.component = ?
                                         AND retained_target.stable_key = ? AND retained_version.academic_year_id = ? AND retained_version.class_id = ?
                                   ))
                                 LIMIT 1"
                            );
                            $validSource->execute([$component, $sourceId, $yearId, $classId, $component, $assessment['key'], $yearId, $classId]);
                            $sourceAssessment = $validSource->fetch();
                            if (!$sourceAssessment) throw new HttpError(422, 'Select an earlier fully approved assessment in the same class, year, and component.');
                            $sourceTypeRank = ['checkpoint' => 1, 'mid_term' => 2, 'final_term' => 3];
                            if (($sourceTypeRank[$sourceAssessment['type']] ?? 0) >= ($sourceTypeRank[$assessment['type']] ?? 0)) {
                                throw new HttpError(422, 'A calculated assessment can only use earlier assessment types as sources.');
                            }
                        }
                        $sourceIdentity = $sourceId === null ? 'key:' . $sourceKey : 'id:' . $sourceId;
                        if (isset($seenSources[$sourceIdentity])) throw new HttpError(422, 'A source assessment cannot be selected more than once for a component.');
                        $seenSources[$sourceIdentity] = true;
                        $weight = filter_var($source['weight_percent'] ?? $source['weight'] ?? 0, FILTER_VALIDATE_FLOAT);
                        if ($weight === false || $weight < 0 || $weight > 100) throw new HttpError(422, 'Source weight must be from 0 to 100 percent.');
                        $weights += $weight;
                        $sourceReferences[$index][$component][] = [
                            'assessment_key' => $sourceId === null ? $sourceKey : null,
                            'assessment_id' => $sourceId,
                            'weight_percent' => (float)$weight,
                        ];
                    }
                    $method = $assessment['method'];
                    if (!in_array($method, ['sum', 'weighted'], true)) throw new HttpError(422, 'Calculation method is invalid.');
                    if ($method === 'weighted' && abs($weights - 100) > 0.0001) throw new HttpError(422, 'Weights for each calculated component must total exactly 100%.');
                }
            }
            if ($assessment['mode'] === 'overall_blend') {
                $sources = $assessment['overall_sources'];
                if (!is_array($sources) || $sources === []) {
                    throw new HttpError(422, 'Select at least one earlier numeric assessment for the overall blend.');
                }
                $overallBlendReferences[$index] = [];
                $seenSources = [];
                $weights = 0.0;
                $typeRanks = ['checkpoint' => 1, 'mid_term' => 2, 'final_term' => 3];
                foreach ($sources as $source) {
                    if (!is_array($source)) throw new HttpError(422, 'An overall blend source is invalid.');
                    $sourceKey = (string)($source['assessment_key'] ?? '');
                    $sourceId = null;
                    if ($sourceKey !== '' && isset($keys[$sourceKey]) && $keys[$sourceKey] < $index) {
                        $sourceIndex = $keys[$sourceKey];
                        if (!$this->structureAssessmentHasNumericMarks($normalized[$sourceIndex])) {
                            throw new HttpError(422, 'Overall blend sources must include numeric F.A. or S.A. marks.');
                        }
                        if (($typeRanks[$normalized[$sourceIndex]['type']] ?? 0) >= ($typeRanks[$assessment['type']] ?? 0)) {
                            throw new HttpError(422, 'Overall blend sources must be earlier assessment types in the same class structure.');
                        }
                        $sourceKey = $normalized[$sourceIndex]['key'];
                    } else {
                        $rawSourceId = $source['assessment_id'] ?? null;
                        if ($rawSourceId === null && ctype_digit($sourceKey)) $rawSourceId = $sourceKey;
                        $sourceId = $this->positiveId($rawSourceId, 'Source assessment');
                        $validSource = $this->db->prepare(
                            "SELECT a.type
                             FROM assessments a
                             JOIN exam_structure_versions v ON v.id = a.structure_version_id
                             WHERE a.id = ? AND v.academic_year_id = ? AND v.class_id = ?
                               AND EXISTS (
                                   SELECT 1 FROM assessment_components component
                                   WHERE component.assessment_id = a.id AND component.is_included = 1
                                     AND component.maximum_marks > 0
                               )
                             LIMIT 1"
                        );
                        $validSource->execute([$sourceId, $yearId, $classId]);
                        $sourceAssessment = $validSource->fetch();
                        if (!$sourceAssessment || ($typeRanks[$sourceAssessment['type']] ?? 0) >= ($typeRanks[$assessment['type']] ?? 0)) {
                            throw new HttpError(422, 'Overall blend sources must be earlier numeric assessments in the same class and academic year.');
                        }
                    }
                    $sourceIdentity = $sourceId === null ? 'key:' . $sourceKey : 'id:' . $sourceId;
                    if (isset($seenSources[$sourceIdentity])) throw new HttpError(422, 'An assessment cannot be selected more than once for the overall blend.');
                    $seenSources[$sourceIdentity] = true;
                    $weight = filter_var($source['weight_percent'] ?? $source['weight'] ?? null, FILTER_VALIDATE_FLOAT);
                    if ($weight === false || $weight < 0 || $weight > 100) throw new HttpError(422, 'Overall blend weights must be from 0 to 100 percent.');
                    $weights += (float)$weight;
                    $overallBlendReferences[$index][] = [
                        'assessment_key' => $sourceId === null ? $sourceKey : null,
                        'assessment_id' => $sourceId,
                        'weight_percent' => (float)$weight,
                    ];
                }
                if ($weights <= 0 || $weights >= 100) {
                    throw new HttpError(422, 'Earlier assessment weights must total more than 0% and less than 100%, leaving a share for current-term marks.');
                }
            }
        }

        $this->db->beginTransaction();
        try {
            $structureLock = $this->db->prepare('SELECT id FROM classes WHERE id = ? FOR UPDATE');
            $structureLock->execute([$classId]);
            $currentVersion = $this->db->prepare('SELECT COALESCE(MAX(version_number), 0) FROM exam_structure_versions WHERE academic_year_id = ? AND class_id = ?');
            $currentVersion->execute([$yearId, $classId]);
            $currentVersionNumber = (int)$currentVersion->fetchColumn();
            if ($currentVersionNumber !== (int)($prior['version_number'] ?? 0)
                || (array_key_exists('expected_version_number', $body) && (string)$body['expected_version_number'] !== (string)$currentVersionNumber)) {
                throw new HttpError(409, 'The assessment structure changed while you were editing. Reload the class before removing, restoring or saving exams.');
            }
            $version = $this->db->prepare('INSERT INTO exam_structure_versions (academic_year_id, class_id, version_number, created_by) VALUES (?, ?, ?, ?)');
            $version->execute([$yearId, $classId, (int)($prior['version_number'] ?? 0) + 1, $actor['id']]);
            $versionId = (int)$this->db->lastInsertId();
            $insertAssessment = $this->db->prepare('INSERT INTO assessments (structure_version_id, stable_key, type, name, sort_order, mode, is_active, teacher_comments, entry_deadline) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insertComponent = $this->db->prepare('INSERT INTO assessment_components (assessment_id, component, is_included, maximum_marks) VALUES (?, ?, ?, ?)');
            $insertSource = $this->db->prepare('INSERT INTO assessment_calculation_sources (target_assessment_id, source_assessment_id, component, method, weight_percent, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
            $insertBlendSource = $this->db->prepare('INSERT INTO assessment_overall_blend_sources (target_assessment_id, source_assessment_id, weight_percent, sort_order) VALUES (?, ?, ?, ?)');
            $assessmentIds = [];
            foreach ($normalized as $index => $assessment) {
                $insertAssessment->execute([$versionId, $assessment['key'], $assessment['type'], $assessment['name'], $index + 1, $assessment['mode'], $assessment['active'] ? 1 : 0, $assessment['teacher_comments'] ? 1 : 0, $assessment['deadline']]);
                $assessmentId = (int)$this->db->lastInsertId();
                $assessmentIds[$assessment['key']] = $assessmentId;
                foreach (['fa', 'sa'] as $component) {
                    $settings = $assessment['components'][$component];
                    $included = (bool)$settings['included'];
                    $maximum = (float)($settings['maximum_marks'] ?? $settings['max'] ?? 0);
                    $insertComponent->execute([$assessmentId, $component, $included ? 1 : 0, $included ? $maximum : 0]);
                }
            }
            foreach ($normalized as $assessment) {
                $assessmentIndex = $keys[$assessment['key']];
                if ($assessment['mode'] === 'calculated') {
                    foreach (['fa', 'sa'] as $component) {
                        $method = $assessment['method'];
                        foreach (($sourceReferences[$assessmentIndex][$component] ?? []) as $sourceOrder => $source) {
                            $sourceAssessmentId = $source['assessment_id'] ?? $assessmentIds[$source['assessment_key']];
                            $insertSource->execute([$assessmentIds[$assessment['key']], $sourceAssessmentId, $component, $method, $source['weight_percent'], $sourceOrder + 1]);
                        }
                    }
                }
                if ($assessment['mode'] === 'overall_blend') {
                    foreach (($overallBlendReferences[$assessmentIndex] ?? []) as $sourceOrder => $source) {
                        $insertBlendSource->execute([
                            $assessmentIds[$assessment['key']],
                            $source['assessment_id'] ?? $assessmentIds[$source['assessment_key']],
                            $source['weight_percent'],
                            $sourceOrder + 1,
                        ]);
                    }
                }
            }
            $this->assessmentAvailability = null;
            $draftChanges = ['carried_forward' => 0, 'conflicts' => 0];
            if ($prior) {
                $draftChanges = $this->carryForwardStructureDrafts($yearId, $classId, $versionId, $assessmentIds, $actor);
                $deactivate = $this->db->prepare(
                    'UPDATE assessments a JOIN exam_structure_versions v ON v.id = a.structure_version_id
                     SET a.is_active = 0 WHERE v.academic_year_id = ? AND v.class_id = ? AND v.id <> ?'
                );
                $deactivate->execute([$yearId, $classId, $versionId]);
            }
            $readySources = $this->db->prepare(
                'SELECT DISTINCT rs.assessment_id, rs.offering_id FROM result_sets rs
                 JOIN assessment_calculation_sources source ON source.source_assessment_id = rs.assessment_id
                 JOIN assessments target ON target.id = source.target_assessment_id
                 WHERE target.structure_version_id = ? AND rs.status = "approved" ORDER BY rs.offering_id, rs.assessment_id'
            );
            $readySources->execute([$versionId]);
            foreach ($readySources->fetchAll() as $source) {
                $this->recalculateDependentResults($actor, (int)$source['assessment_id'], (int)$source['offering_id'], $versionId);
            }
            $this->writeAudit($actor, 'exam_structure_version_created', 'exam_structure_version', (string)$versionId, [
                'version' => (int)($prior['version_number'] ?? 0) + 1,
                'drafts_carried_forward' => $draftChanges['carried_forward'],
                'draft_conflicts' => $draftChanges['conflicts'],
                'removed_assessments' => array_values(array_diff($previousKeys, array_keys($assessmentIds))),
                'restored_assessments' => array_values(array_intersect(array_diff(array_keys($assessmentIds), $previousKeys), $knownKeys)),
            ]);
            $this->db->commit();
            Http::json([
                'structure_version_id' => $versionId,
                'version_number' => (int)($prior['version_number'] ?? 0) + 1,
                'drafts_carried_forward' => $draftChanges['carried_forward'],
                'draft_conflicts' => $draftChanges['conflicts'],
            ], 201);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function carryForwardStructureDrafts(int $yearId, int $classId, int $versionId, array $assessmentIds, array $actor, ?int $onlyResultId = null): array
    {
        $targets = [];
        foreach ($assessmentIds as $stableKey => $assessmentId) {
            $query = $this->db->prepare(
                'SELECT a.id, a.stable_key, a.type, a.mode, a.is_active, a.teacher_comments
                 FROM assessments a WHERE a.id = ?'
            );
            $query->execute([$assessmentId]);
            $targets[$stableKey] = $query->fetch();
        }
        $draftQuery = $this->db->prepare(
            "SELECT rs.id, rs.offering_id, rs.teacher_id, rs.current_revision, rs.status, rs.review_note,
                    rs.assessment_id, a.stable_key, a.type, a.mode, revision.id AS revision_id
             FROM result_sets rs
             JOIN subject_offerings so ON so.id = rs.offering_id
             JOIN sections sec ON sec.id = so.section_id
             JOIN assessments a ON a.id = rs.assessment_id
             JOIN exam_structure_versions old_version ON old_version.id = a.structure_version_id
             JOIN result_revisions revision
               ON revision.result_set_id = rs.id AND revision.revision_number = rs.current_revision
             WHERE so.academic_year_id = ? AND sec.class_id = ?
               AND old_version.version_number < (
                   SELECT version_number FROM exam_structure_versions WHERE id = ?
               )
               AND rs.status IN ('draft', 'returned') AND rs.current_revision > 0
               AND (? IS NULL OR rs.id = ?)
               AND NOT EXISTS (
                   SELECT 1 FROM result_sets newer
                   JOIN assessments newer_assessment ON newer_assessment.id = newer.assessment_id
                   JOIN exam_structure_versions newer_version ON newer_version.id = newer_assessment.structure_version_id
                   WHERE newer.offering_id = rs.offering_id AND newer_assessment.stable_key = a.stable_key
                     AND newer_version.academic_year_id = old_version.academic_year_id
                     AND newer_version.class_id = old_version.class_id
                     AND newer_version.version_number > old_version.version_number
               )
             ORDER BY rs.id"
        );
        $draftQuery->execute([$yearId, $classId, $versionId, $onlyResultId, $onlyResultId]);
        $drafts = $draftQuery->fetchAll();
        $rowsQuery = $this->db->prepare(
            'SELECT student_id, formative_marks, summative_marks, exam_attendance, grade, award_note, teacher_comment
             FROM student_result_rows WHERE revision_id = ?'
        );
        $insertConflict = $this->db->prepare(
            "INSERT INTO result_structure_conflicts
                (result_set_id, source_revision_id, target_assessment_id, reason)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE target_assessment_id = VALUES(target_assessment_id),
                 reason = VALUES(reason), status = 'pending', resolution_note = NULL,
                 resolved_by = NULL, resolved_at = NULL"
        );
        $createResult = $this->db->prepare(
            "INSERT INTO result_sets (academic_year_id, offering_id, assessment_id, teacher_id, status, review_note)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $advanceResult = $this->db->prepare('UPDATE result_sets SET current_revision = 1 WHERE id = ?');
        $counts = ['carried_forward' => 0, 'conflicts' => 0];

        foreach ($drafts as $draft) {
            $target = $targets[$draft['stable_key']] ?? null;
            $rowsQuery->execute([$draft['revision_id']]);
            $records = $rowsQuery->fetchAll();
            $reason = null;
            if (!$target) {
                $reason = 'The assessment was removed from the new structure.';
            } elseif ($draft['type'] !== $target['type'] || $draft['mode'] !== $target['mode']) {
                $reason = 'The assessment type or grading mode changed.';
            } elseif (!(bool)$target['is_active'] && $draft['status'] !== 'returned') {
                $reason = 'The corresponding assessment is not open in the new structure.';
            }

            if ($reason === null) {
                $oldAssessmentId = (int)$draft['assessment_id'];
                $oldMaxima = $oldAssessmentId > 0 ? $this->componentMaxima($oldAssessmentId) : ['fa' => 0.0, 'sa' => 0.0];
                $newMaxima = $this->componentMaxima((int)$target['id']);
                foreach ($records as $record) {
                    foreach (['fa' => 'formative_marks', 'sa' => 'summative_marks'] as $component => $field) {
                        if ($record[$field] !== null && (
                            $newMaxima[$component] <= 0
                            || (float)$record[$field] > $newMaxima[$component]
                            || $oldMaxima[$component] <= 0
                        )) {
                            $reason = 'Saved marks are excluded by or exceed a component maximum in the new structure.';
                            break 2;
                        }
                    }
                }
            }

            if ($reason !== null) {
                $insertConflict->execute([$draft['id'], $draft['revision_id'], $target['id'] ?? null, $reason]);
                $counts['conflicts']++;
                continue;
            }

            if ((int)$target['teacher_comments'] !== 1) {
                foreach ($records as &$record) $record['teacher_comment'] = null;
                unset($record);
            }
            $createResult->execute([$yearId, $draft['offering_id'], $target['id'], $draft['teacher_id'], $draft['status'], $draft['review_note']]);
            $newResultId = (int)$this->db->lastInsertId();
            $newResult = [
                'id' => $newResultId,
                'offering_id' => (int)$draft['offering_id'],
                'current_revision' => 0,
            ];
            $newRevisionId = $this->writeRevision(
                $newResult,
                ['id' => (int)$target['id'], 'structure_version_id' => $versionId, 'teacher_comments' => (int)$target['teacher_comments'] === 1],
                $actor,
                $records,
                'admin',
                'Draft carried forward to a new assessment structure.',
                false,
                true,
                [],
                true
            );
            $advanceResult->execute([$newResultId]);
            if ($draft['status'] === 'returned') {
                $this->writeApproval($newResultId, $newRevisionId, $actor, 'returned', $draft['review_note']);
            }
            $this->db->prepare(
                'INSERT INTO exam_attendance_cases
                    (result_set_id, revision_id, student_id, attendance_status, status, awarded_fa, awarded_sa, awarded_grade, decision_note, decided_by, decided_at)
                 SELECT ?, ?, ec.student_id, ec.attendance_status, ec.status, ec.awarded_fa, ec.awarded_sa, ec.awarded_grade, ec.decision_note, ec.decided_by, ec.decided_at
                 FROM exam_attendance_cases ec
                 JOIN student_result_rows rr ON rr.revision_id = ? AND rr.student_id = ec.student_id
                 WHERE ec.result_set_id = ? AND ec.status = "resolved"
                   AND ec.attendance_status = rr.exam_attendance
                   AND rr.award_note = COALESCE(ec.decision_note, "Marks awarded by administrator.")
                   AND (ec.awarded_fa <=> rr.formative_marks) AND (ec.awarded_sa <=> rr.summative_marks)
                   AND (ec.awarded_grade IS NULL OR ec.awarded_grade = rr.grade)
                   AND ec.id = (SELECT MAX(latest.id) FROM exam_attendance_cases latest
                                WHERE latest.result_set_id = ec.result_set_id AND latest.student_id = ec.student_id AND latest.status = "resolved")'
            )->execute([$newResultId, $newRevisionId, $newRevisionId, $draft['id']]);
            $this->syncAttendanceCases($newResultId, $newRevisionId, $records);
            $this->writeAudit($actor, 'marks_draft_carried_forward', 'result_set', (string)$newResultId, [
                'previous_result_set_id' => (int)$draft['id'],
                'previous_revision_id' => (int)$draft['revision_id'],
            ]);
            $counts['carried_forward']++;
        }
        return $counts;
    }

    private function assertCalculationSourcesApproved(int $assessmentId, int $offeringId, int $revisionId): void
    {
        $this->requireAvailableAssessment($assessmentId);
        $q=$this->db->prepare('SELECT source.source_assessment_id,source.component,rs.status,r.id AS source_revision_id,
            EXISTS(SELECT 1 FROM result_calculation_inputs input WHERE input.result_revision_id=? AND input.source_assessment_id=source.source_assessment_id AND input.component=source.component AND input.source_revision_id=r.id) AS fresh
            FROM assessment_calculation_sources source LEFT JOIN result_sets rs ON rs.assessment_id=source.source_assessment_id AND rs.offering_id=? LEFT JOIN result_revisions r ON r.result_set_id=rs.id AND r.revision_number=rs.current_revision WHERE source.target_assessment_id=?');
        $q->execute([$revisionId,$offeringId,$assessmentId]);
        foreach ($q->fetchAll() as $source) {
            if ($this->sourceExcludedForRoster($assessmentId,$offeringId,(int)$source['source_assessment_id'],$revisionId)) continue;
            if ($source['status']!=='approved') throw new HttpError(409, 'Every eligible source assessment must be approved before this calculated result can be approved.');
            if (!(bool)$source['fresh']) throw new HttpError(409, 'Calculated marks do not match the latest source revisions. Recalculate matching source rosters before approving this result.');
        }
    }

    private function overallBlendSourcesApproved(int $assessmentId, int $offeringId): bool
    {
        if (isset($this->assessmentAvailability()['blocked'][$assessmentId])) return false;
        $q=$this->db->prepare('SELECT source.source_assessment_id,rs.status FROM assessment_overall_blend_sources source LEFT JOIN result_sets rs ON rs.assessment_id=source.source_assessment_id AND rs.offering_id=? WHERE source.target_assessment_id=?');
        $q->execute([$offeringId,$assessmentId]);
        foreach ($q->fetchAll() as $source) if ($source['status']!=='approved' && !$this->sourceExcludedForRoster($assessmentId,$offeringId,(int)$source['source_assessment_id'])) return false;
        return true;
    }

    private function calculateOverallBlendRevision(int $assessmentId, int $offeringId, int $revisionId): void
    {
        $grading = $this->subjectGradingForOffering($offeringId);
        if ($grading['mode'] !== 'marks') return;
        if (!$this->overallBlendSourcesApproved($assessmentId, $offeringId)) {
            throw new HttpError(409, 'Every earlier assessment selected for the overall blend must be approved for this subject first.');
        }
        $sourcesQuery = $this->db->prepare(
            'SELECT source.source_assessment_id, source.weight_percent,
                    result.current_revision, revision.id AS source_revision_id,
                    component_fa.is_included AS fa_included, component_fa.maximum_marks AS fa_maximum,
                    component_sa.is_included AS sa_included, component_sa.maximum_marks AS sa_maximum
             FROM assessment_overall_blend_sources source
             LEFT JOIN result_sets result ON result.assessment_id = source.source_assessment_id
                AND result.offering_id = ? AND result.status = "approved"
             LEFT JOIN result_revisions revision ON revision.result_set_id = result.id
                AND revision.revision_number = result.current_revision
             LEFT JOIN assessment_components component_fa
                ON component_fa.assessment_id = source.source_assessment_id AND component_fa.component = "fa"
             LEFT JOIN assessment_components component_sa
                ON component_sa.assessment_id = source.source_assessment_id AND component_sa.component = "sa"
             WHERE source.target_assessment_id = ? ORDER BY source.sort_order'
        );
        $sourcesQuery->execute([$offeringId, $assessmentId]);
        $definitions = $sourcesQuery->fetchAll();
        if ($definitions === []) throw new HttpError(409, 'No earlier assessment sources are configured for the overall blend.');

        // Recalculation may have already populated this pending revision. Rebuild
        // its provenance before approval; approved revisions are never retried here.
        $this->db->prepare('DELETE FROM result_overall_blend_inputs WHERE result_revision_id = ?')->execute([$revisionId]);
        $sourcePercents = [];
        $sourceFractions=[];
        $weightTotal = 0.0;
        $insertInput = $this->db->prepare(
            'INSERT INTO result_overall_blend_inputs
                (result_revision_id, source_revision_id, source_assessment_id, weight_percent)
             VALUES (?, ?, ?, ?)'
        );
        foreach ($definitions as $definition) {
            $sourceMaximum = ((bool)$definition['fa_included'] ? (float)$definition['fa_maximum'] : 0.0)
                + ((bool)$definition['sa_included'] ? (float)$definition['sa_maximum'] : 0.0);
            if ($sourceMaximum <= 0) throw new HttpError(409, 'An overall blend source has no included numeric marks.');
            $rowsQuery = $this->db->prepare(
                'SELECT student_id, formative_marks, summative_marks, exam_attendance, effective_percentage,eligible_maximum
                 FROM student_result_rows WHERE revision_id = ?'
            );
            $rowsQuery->execute([$definition['source_revision_id']]);
            $percentages = [];
            $fractions=[];
            foreach ($rowsQuery->fetchAll() as $sourceRow) {
                $studentId = (int)$sourceRow['student_id'];
                $fractions[$studentId]=$sourceRow['exam_attendance']==='exempt'?0:($sourceRow['eligible_maximum']!==null?min(1,(float)$sourceRow['eligible_maximum']/$sourceMaximum):1);
                if (in_array($sourceRow['exam_attendance'],['new_student','exempt'],true)) {
                    $percentages[$studentId] = null;
                } elseif ($sourceRow['effective_percentage'] !== null) {
                    $percentages[$studentId] = (float)$sourceRow['effective_percentage'];
                } else {
                    $fa = (bool)$definition['fa_included'] ? $sourceRow['formative_marks'] : 0;
                    $sa = (bool)$definition['sa_included'] ? $sourceRow['summative_marks'] : 0;
                    if (((bool)$definition['fa_included'] && $fa === null)
                        || ((bool)$definition['sa_included'] && $sa === null)) {
                        throw new HttpError(409, 'An earlier assessment has incomplete marks and cannot be used in this overall blend.');
                    }
                    $percentages[$studentId] = (((float)$fa + (float)$sa) / $sourceMaximum) * 100;
                }
            }
            $sourcePercents[(int)$definition['source_assessment_id']] = $percentages;
            $sourceFractions[(int)$definition['source_assessment_id']]=$fractions;
            $weight = (float)$definition['weight_percent'];
            $weightTotal += $weight;
            if ($definition['source_revision_id']!==null) $insertInput->execute([
                $revisionId,
                $definition['source_revision_id'],
                $definition['source_assessment_id'],
                $weight,
            ]);
        }
        if ($weightTotal <= 0 || $weightTotal >= 100) {
            throw new HttpError(409, 'The configured overall blend must leave a positive share for current-term marks.');
        }
        $maxima = $this->componentMaxima($assessmentId);
        $targetMaximum = $maxima['fa'] + $maxima['sa'];
        if ($targetMaximum <= 0) throw new HttpError(409, 'The overall blend assessment has no included numeric marks.');
        $gradingScale = $this->gradingScale();
        $targetRows = $this->db->prepare(
            'SELECT student_id, formative_marks, summative_marks, exam_attendance
             FROM student_result_rows WHERE revision_id = ?'
        );
        $targetRows->execute([$revisionId]);
        $update = $this->db->prepare('UPDATE student_result_rows SET effective_percentage = ?, grade = ?,eligible_maximum=? WHERE revision_id = ? AND student_id = ?');
        foreach ($targetRows->fetchAll() as $targetRow) {
            $studentId = (int)$targetRow['student_id'];
            if (in_array($targetRow['exam_attendance'],['new_student','exempt'],true) || $this->exceptions->find($studentId,$offeringId,$assessmentId)) {
                $update->execute([null, null, 0,$revisionId, $studentId]);
                continue;
            }
            $fa = $maxima['fa'] > 0 ? $targetRow['formative_marks'] : 0;
            $sa = $maxima['sa'] > 0 ? $targetRow['summative_marks'] : 0;
            if (($maxima['fa'] > 0 && $fa === null) || ($maxima['sa'] > 0 && $sa === null)) {
                throw new HttpError(422, 'Current-term F.A. and S.A. marks are required to calculate the overall blend.');
            }
            $effective = 0.0;
            $appliedSourceWeight = 0.0;
            $excludedWeight=0.0;
            foreach ($definitions as $definition) {
                $sourceId = (int)$definition['source_assessment_id'];
                if ($this->exceptions->find($studentId,$offeringId,$sourceId)) {
                    $excludedWeight+=(float)$definition['weight_percent'];
                    continue;
                }
                if (!array_key_exists($studentId, $sourcePercents[$sourceId])) {
                    throw new HttpError(409, 'An earlier assessment is missing a student required by the overall blend.');
                }
                $sourcePercent = $sourcePercents[$sourceId][$studentId];
                $fraction=$sourceFractions[$sourceId][$studentId]??1;
                if ($fraction<=0) { $excludedWeight+=(float)$definition['weight_percent']; continue; }
                if ($sourcePercent === null) continue;
                $weight = (float)$definition['weight_percent']*$fraction;
                $excludedWeight+=(float)$definition['weight_percent']-$weight;
                $effective += $sourcePercent * $weight / 100;
                $appliedSourceWeight += $weight;
            }
            $currentTermWeight = 100 - $appliedSourceWeight - $excludedWeight;
            $currentTermPercentage = (((float)$fa + (float)$sa) / $targetMaximum) * 100;
            $effective += $currentTermPercentage * $currentTermWeight / 100;
            // Eligible maximum is the target maximum scaled by the included weight percentage
            // Protect against division by zero when excludedWeight >= 100 (should not happen with valid config)
            $includedWeight = max(0.01, 100 - $excludedWeight);
            $eligibleMaximum = $targetMaximum * $includedWeight / 100;
            $effective = $includedWeight > 0 ? round($effective / $includedWeight * 100, 4) : 0;
            $update->execute([
                $effective,
                $this->gradeForPercentage($effective, $gradingScale),
                $eligibleMaximum,
                $revisionId,
                $studentId,
            ]);
        }
    }

    private function recalculateOverallBlendTarget(array $actor, int $assessmentId, int $offeringId, int $changedSourceAssessmentId): void
    {
        $resultQuery = $this->db->prepare(
            'SELECT rs.id, rs.teacher_id, rs.current_revision, rs.status, rs.offering_id,
                    assessment.structure_version_id, assessment.teacher_comments
             FROM result_sets rs JOIN assessments assessment ON assessment.id = rs.assessment_id
             WHERE rs.offering_id = ? AND rs.assessment_id = ? FOR UPDATE'
        );
        $resultQuery->execute([$offeringId, $assessmentId]);
        $result = $resultQuery->fetch();
        if (!$result || (int)$result['current_revision'] < 1
            || !in_array($result['status'], ['approved', 'submitted'], true)) return;
        if (!$this->overallBlendSourcesApproved($assessmentId, $offeringId)) {
            if ($result['status'] === 'approved') {
                $this->db->prepare(
                    "UPDATE result_sets SET status = 'submitted', approved_at = NULL, approved_by = NULL,
                        review_note = 'An earlier assessment changed; the blended result requires recalculation and re-approval.'
                     WHERE id = ?"
                )->execute([$result['id']]);
                $this->writeAudit($actor, 'overall_blend_result_invalidated', 'result_set', (string)$result['id'], [
                    'source_assessment_changed' => $changedSourceAssessmentId,
                ]);
            }
            return;
        }
        $previousRevisionId = $this->currentRevisionId((int)$result['id'], (int)$result['current_revision']);
        $rowsQuery = $this->db->prepare(
            'SELECT student_id, formative_marks, summative_marks, exam_attendance, grade, award_note, teacher_comment
             FROM student_result_rows WHERE revision_id = ?'
        );
        $rowsQuery->execute([$previousRevisionId]);
        $records = [];
        foreach ($rowsQuery->fetchAll() as $row) {
            $records[] = [
                'student_id' => (int)$row['student_id'],
                'formative' => $row['formative_marks'],
                'summative' => $row['summative_marks'],
                'attendance' => $row['exam_attendance'],
                'grade' => $row['grade'],
                'award_note' => $row['award_note'],
                'teacher_comment' => $row['teacher_comment'],
            ];
        }
        if ($records === []) return;
        $revisionId = $this->writeRevision(
            [
                'id' => (int)$result['id'],
                'offering_id' => $offeringId,
                'current_revision' => (int)$result['current_revision'],
            ],
            [
                'id' => $assessmentId,
                'structure_version_id' => (int)$result['structure_version_id'],
                'teacher_comments' => (int)$result['teacher_comments'] === 1,
            ],
            $actor,
            $records,
            'calculation',
            'Recalculated after an earlier assessment changed; administrator approval is required.',
            false,
            true
        );
        $this->calculateOverallBlendRevision($assessmentId, $offeringId, $revisionId);
        $this->db->prepare(
            "UPDATE result_sets
             SET current_revision = current_revision + 1, status = 'submitted',
                 approved_at = NULL, approved_by = NULL,
                 review_note = 'Blended results were refreshed; administrator approval is required.'
             WHERE id = ?"
        )->execute([$result['id']]);
        $this->writeAudit($actor, 'overall_blend_result_recalculated', 'result_set', (string)$result['id'], [
            'revision_id' => $revisionId,
            'source_assessment_changed' => $changedSourceAssessmentId,
        ]);
    }

    private function recalculateDependentResults(array $actor, int $sourceAssessmentId, int $sourceOfferingId, ?int $initialVersionId = null): void
    {
        if (isset($this->assessmentAvailability()['blocked'][$sourceAssessmentId])) return;
        $offeringQuery = $this->db->prepare(
            'SELECT so.academic_year_id, so.section_id, so.subject_id, sec.class_id
             FROM subject_offerings so JOIN sections sec ON sec.id = so.section_id
             WHERE so.id = ?'
        );
        $offeringQuery->execute([$sourceOfferingId]);
        $offering = $offeringQuery->fetch();
        if (!$offering || $this->subjectGradingMode((int)$offering['subject_id']) !== 'marks') return;

        $queue = [$sourceAssessmentId];
        $processed = [];
        while ($queue !== []) {
            $changedAssessmentId = array_shift($queue);
            if (isset($processed[$changedAssessmentId])) continue;
            $processed[$changedAssessmentId] = true;
            $targetsQuery = $this->db->prepare(
                "SELECT DISTINCT target.id, target.structure_version_id, target.mode, target.teacher_comments
                 FROM assessment_calculation_sources source
                 JOIN assessments target ON target.id = source.target_assessment_id
                 JOIN exam_structure_versions version ON version.id = target.structure_version_id
                 WHERE source.source_assessment_id = ? AND version.academic_year_id = ? AND version.class_id = ?
                 UNION
                 SELECT DISTINCT target.id, target.structure_version_id, target.mode, target.teacher_comments
                 FROM assessment_overall_blend_sources source
                 JOIN assessments target ON target.id = source.target_assessment_id
                 JOIN exam_structure_versions version ON version.id = target.structure_version_id
                 WHERE source.source_assessment_id = ? AND version.academic_year_id = ? AND version.class_id = ?
                 ORDER BY id"
            );
            $targetsQuery->execute([
                $changedAssessmentId, $offering['academic_year_id'], $offering['class_id'],
                $changedAssessmentId, $offering['academic_year_id'], $offering['class_id'],
            ]);
            foreach ($targetsQuery->fetchAll() as $target) {
                $targetAssessmentId = (int)$target['id'];
                if ($initialVersionId !== null) {
                    if ((int)$target['structure_version_id'] !== $initialVersionId) continue;
                    $existingLogical = $this->db->prepare('SELECT 1 FROM result_sets rs JOIN assessments saved ON saved.id = rs.assessment_id JOIN assessments target ON target.id = ? WHERE rs.offering_id = ? AND saved.stable_key = target.stable_key LIMIT 1');
                    $existingLogical->execute([$targetAssessmentId, $sourceOfferingId]);
                    if ($existingLogical->fetchColumn()) continue;
                }
                if (isset($this->assessmentAvailability()['blocked'][$targetAssessmentId])) continue;
                if ($target['mode'] === 'overall_blend') {
                    $this->recalculateOverallBlendTarget($actor, $targetAssessmentId, $sourceOfferingId, $changedAssessmentId);
                    $queue[] = $targetAssessmentId;
                    continue;
                }
                $sourceQuery = $this->db->prepare(
                    'SELECT source.source_assessment_id, source.component, source.method, source.weight_percent,
                            assessment.structure_version_id,
                            component_data.is_included, component_data.maximum_marks
                     FROM assessment_calculation_sources source
                     JOIN assessments assessment ON assessment.id = source.source_assessment_id
                     JOIN assessment_components component_data
                       ON component_data.assessment_id = assessment.id AND component_data.component = source.component
                     WHERE source.target_assessment_id = ? ORDER BY source.component, source.sort_order'
                );
                $sourceQuery->execute([$targetAssessmentId]);
                $sourceDefinitions = $sourceQuery->fetchAll();
                $sourcesByComponent = ['fa' => [], 'sa' => []];
                foreach ($sourceDefinitions as $definition) {
                    $sourcesByComponent[$definition['component']][] = $definition;
                }

                $componentQuery = $this->db->prepare(
                    'SELECT component, is_included, maximum_marks
                     FROM assessment_components WHERE assessment_id = ?'
                );
                $componentQuery->execute([$targetAssessmentId]);
                $targetMaxima = ['fa' => 0.0, 'sa' => 0.0];
                foreach ($componentQuery->fetchAll() as $component) {
                    if ((bool)$component['is_included']) $targetMaxima[$component['component']] = (float)$component['maximum_marks'];
                }

                $valuesByStudent = [];
                $excludedStudents = [];
                $calculationInputs = [];
                $ready = true;
                foreach (['fa', 'sa'] as $component) {
                    if ($targetMaxima[$component] <= 0) continue;
                    $definitions = $sourcesByComponent[$component];
                    if ($definitions === []) {
                        $ready = false;
                        break;
                    }
                    $sourceRows = [];
                    foreach ($definitions as $definition) {
                        $sourceId = (int)$definition['source_assessment_id'];
                        $resultQuery = $this->db->prepare(
                            "SELECT rs.id, rs.status, rs.teacher_id, rs.current_revision,
                                    revision.id AS revision_id
                             FROM result_sets rs
                             JOIN result_revisions revision
                               ON revision.result_set_id = rs.id AND revision.revision_number = rs.current_revision
                             WHERE rs.offering_id = ? AND rs.assessment_id = ?"
                        );
                        $resultQuery->execute([$sourceOfferingId, $sourceId]);
                        $sourceResult = $resultQuery->fetch();
                        $sourceIsCurrent = $sourceId === $changedAssessmentId;
                        if (!$sourceResult || ($sourceResult['status'] !== 'approved'
                            && !($sourceIsCurrent && $sourceResult['status'] === 'submitted'))) {
                            $ready = false;
                            break 2;
                        }
                        $calculationInputs[] = [
                            'source_revision_id' => (int)$sourceResult['revision_id'],
                            'source_assessment_id' => $sourceId,
                            'component' => $component,
                            'method' => $definition['method'],
                            'weight_percent' => (float)$definition['weight_percent'],
                            'source_maximum' => (float)$definition['maximum_marks'],
                            'target_maximum' => $targetMaxima[$component],
                        ];
                        $rowsQuery = $this->db->prepare(
                            'SELECT student_id, formative_marks, summative_marks, exam_attendance
                             FROM student_result_rows WHERE revision_id = ?'
                        );
                        $rowsQuery->execute([$sourceResult['revision_id']]);
                        $marksByStudent = [];
                        foreach ($rowsQuery->fetchAll() as $row) {
                            if ($row['exam_attendance'] === 'new_student') {
                                $excludedStudents[(int)$row['student_id']] = true;
                                continue;
                            }
                            $field = $component === 'fa' ? 'formative_marks' : 'summative_marks';
                            if ($row[$field] === null) {
                                $ready = false;
                                break 2;
                            }
                            $marksByStudent[(int)$row['student_id']] = (float)$row[$field];
                        }
                        $sourceRows[] = [
                            'definition' => $definition,
                            'maximum' => (float)$definition['maximum_marks'],
                            'marks' => $marksByStudent,
                            'teacher_id' => (int)$sourceResult['teacher_id'],
                        ];
                    }
                    if (!$ready) break;
                    foreach ($sourceRows as &$sourceRow) {
                        $sourceRow['marks'] = array_diff_key($sourceRow['marks'], $excludedStudents);
                    }
                    unset($sourceRow);
                    $studentIds = array_keys($sourceRows[0]['marks']);
                    foreach (array_slice($sourceRows, 1) as $sourceRow) {
                        $sourceStudentIds = array_keys($sourceRow['marks']);
                        sort($studentIds);
                        sort($sourceStudentIds);
                        if ($studentIds !== $sourceStudentIds) {
                            $ready = false;
                            break 2;
                        }
                    }
                    foreach ($studentIds as $studentId) {
                        $calculated = 0.0;
                        foreach ($sourceRows as $sourceRow) {
                            $mark = $sourceRow['marks'][$studentId];
                            if ($sourceRow['definition']['method'] === 'weighted') {
                                if ($sourceRow['maximum'] <= 0) {
                                    $ready = false;
                                    break 2;
                                }
                                $calculated += ($mark / $sourceRow['maximum'])
                                    * ((float)$sourceRow['definition']['weight_percent'] / 100)
                                    * $targetMaxima[$component];
                            } else {
                                $calculated += $mark;
                            }
                        }
                        if ($calculated > $targetMaxima[$component] + 0.0001) {
                            throw new HttpError(409, 'Calculated raw-sum marks exceed the configured target maximum. Update the assessment structure before recalculation.');
                        }
                        $valuesByStudent[$studentId][$component] = round($calculated, 2);
                    }
                }

                $valuesByStudent = array_diff_key($valuesByStudent, $excludedStudents);
                $resultQuery = $this->db->prepare(
                    'SELECT id, teacher_id, current_revision, status
                     FROM result_sets WHERE offering_id = ? AND assessment_id = ? FOR UPDATE'
                );
                $resultQuery->execute([$sourceOfferingId, $targetAssessmentId]);
                $targetResult = $resultQuery->fetch();
                if ($targetResult && (int)$targetResult['current_revision'] > 0 && ($targetResult['status'] === 'approved' || $this->resultWasApproved((int)$targetResult['id']))) {
                    $expectedStudentsQuery = $this->db->prepare('SELECT student_id FROM student_result_rows WHERE revision_id = ?');
                    $expectedStudentsQuery->execute([$this->currentRevisionId((int)$targetResult['id'], (int)$targetResult['current_revision'])]);
                } else {
                    $expectedStudentsQuery = $this->db->prepare(
                        'SELECT e.student_id FROM student_enrollments e
                         JOIN subject_offerings so ON so.section_id = e.section_id
                         WHERE so.id = ? AND e.academic_year_id = so.academic_year_id AND e.status = "active"'
                    );
                    $expectedStudentsQuery->execute([$sourceOfferingId]);
                }
                $expectedStudentIds = array_map('intval', $expectedStudentsQuery->fetchAll(PDO::FETCH_COLUMN));
                $fullExpectedStudentIds=$expectedStudentIds;
                $excludedRosterIds = array_values(array_intersect($expectedStudentIds, array_map('intval', array_keys($excludedStudents))));
                $expectedStudentIds = array_values(array_diff($expectedStudentIds, $excludedRosterIds));
                $actualStudentIds = array_map('intval', array_keys($valuesByStudent));
                sort($expectedStudentIds);
                sort($actualStudentIds);
                if ($expectedStudentIds !== $actualStudentIds) $ready = false;
                $exceptionCalculation=null;
                if ($this->exceptions->cases((int)$offering['academic_year_id'])!==[]) {
                    $exceptionCalculation=$this->exceptionalCalculation($targetAssessmentId,$sourceOfferingId,$fullExpectedStudentIds,$targetMaxima,$changedAssessmentId);
                    $ready=$exceptionCalculation['ready'];
                    if ($ready) {
                        $valuesByStudent=$exceptionCalculation['values'];
                        $excludedRosterIds=array_keys($exceptionCalculation['excluded']);
                        $calculationInputs=$exceptionCalculation['inputs'];
                    }
                }

                if (!$ready) {
                    if ($targetResult && $targetResult['status'] === 'approved') {
                        $this->db->prepare(
                            "UPDATE result_sets SET status = 'submitted', approved_at = NULL, approved_by = NULL,
                                review_note = 'A source result changed; this calculated result requires recalculation and re-approval.'
                             WHERE id = ?"
                        )->execute([$targetResult['id']]);
                        $this->writeAudit($actor, 'calculated_result_invalidated', 'result_set', (string)$targetResult['id'], [
                            'source_assessment_id' => $changedAssessmentId,
                        ]);
                    }
                    $queue[] = $targetAssessmentId;
                    continue;
                }

                $records = [];
                foreach ($valuesByStudent as $studentId => $values) {
                    $records[] = [
                        'student_id' => $studentId,
                        'formative' => $targetMaxima['fa'] > 0 ? ($values['fa'] ?? null) : null,
                        'summative' => $targetMaxima['sa'] > 0 ? ($values['sa'] ?? null) : null,
                        'attendance' => 'present',
                    ];
                }
                foreach ($excludedRosterIds as $studentId) {
                    $records[] = [
                        'student_id' => $studentId,
                        'formative' => null,
                        'summative' => null,
                        'attendance' => $exceptionCalculation['excluded'][$studentId]??'new_student',
                    ];
                }
                if ($records === []) {
                    $queue[] = $targetAssessmentId;
                    continue;
                }
                if (!$targetResult) {
                    $teacherQuery = $this->db->prepare(
                        'SELECT teacher_id FROM teacher_assignments
                         WHERE offering_id = ? ORDER BY is_active DESC, id LIMIT 1'
                    );
                    $teacherQuery->execute([$sourceOfferingId]);
                    $ownerId = (int)$teacherQuery->fetchColumn();
                    $targetResult = [
                        'id' => 0,
                        'teacher_id' => $ownerId > 0 ? $ownerId : (int)$actor['id'],
                        'current_revision' => 0,
                    ];
                    $this->db->prepare(
                        "INSERT INTO result_sets (academic_year_id, offering_id, assessment_id, teacher_id, status)
                         VALUES (?, ?, ?, ?, 'submitted')"
                    )->execute([
                        $offering['academic_year_id'],
                        $sourceOfferingId,
                        $targetAssessmentId,
                        $targetResult['teacher_id'],
                    ]);
                    $targetResult['id'] = (int)$this->db->lastInsertId();
                } elseif ($targetResult['status'] === 'approved' || $targetResult['status'] === 'submitted') {
                    $this->db->prepare(
                        "UPDATE result_sets SET status = 'submitted', approved_at = NULL, approved_by = NULL
                         WHERE id = ?"
                    )->execute([$targetResult['id']]);
                }
                $resultId = (int)$targetResult['id'];
                $revisionId = $this->writeRevision(
                    [
                        'id' => $resultId,
                        'offering_id' => $sourceOfferingId,
                        'current_revision' => (int)$targetResult['current_revision'],
                    ],
                    ['id' => $targetAssessmentId, 'structure_version_id' => (int)$target['structure_version_id'], 'teacher_comments' => (bool)$target['teacher_comments']],
                    $actor,
                    $records,
                    'calculation',
                    'Recalculated after a source result changed; administrator approval is required.',
                    false,
                    true
                );
                if ($exceptionCalculation!==null && $ready) {
                    $setMaximum=$this->db->prepare('UPDATE student_result_rows SET eligible_maximum=?,eligible_fa_maximum=?,eligible_sa_maximum=?,effective_percentage=?,grade=? WHERE revision_id=? AND student_id=?');
                    foreach ($fullExpectedStudentIds as $studentId) {
                        $max=$exceptionCalculation['possible'][$studentId]??['fa'=>0,'sa'=>0];
                        $total=$max['fa']+$max['sa'];
                        $values=$valuesByStudent[$studentId]??['fa'=>null,'sa'=>null];
                        $percentage=$total>0 && !isset($exceptionCalculation['excluded'][$studentId])?round((($values['fa']??0)+($values['sa']??0))/$total*100,4):null;
                        $setMaximum->execute([$total,$max['fa'],$max['sa'],$percentage,$percentage===null?null:$this->gradeForPercentage($percentage,$this->gradingScale()),$revisionId,$studentId]);
                    }
                }
                $this->db->prepare(
                    "UPDATE result_sets
                     SET current_revision = current_revision + 1, status = 'submitted',
                         approved_at = NULL, approved_by = NULL,
                         review_note = 'Calculated results were refreshed; administrator approval is required.'
                     WHERE id = ?"
                )->execute([$resultId]);
                if ((bool)$target['teacher_comments']) {
                    $missingComments = $this->db->prepare("SELECT COUNT(*) FROM student_result_rows WHERE revision_id = ? AND (teacher_comment IS NULL OR TRIM(teacher_comment) = '')");
                    $missingComments->execute([$revisionId]);
                    if ((int)$missingComments->fetchColumn() > 0) {
                        $this->db->prepare("UPDATE result_sets SET status = 'draft', review_note = 'Calculated marks are ready. Enter teacher comments and submit for review.' WHERE id = ?")->execute([$resultId]);
                    }
                }
                $insertInput = $this->db->prepare(
                    'INSERT INTO result_calculation_inputs
                        (result_revision_id, source_revision_id, source_assessment_id, component,
                         method, weight_percent, source_maximum, target_maximum)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                foreach ($calculationInputs as $input) {
                    $insertInput->execute([
                        $revisionId,
                        $input['source_revision_id'],
                        $input['source_assessment_id'],
                        $input['component'],
                        $input['method'],
                        $input['weight_percent'],
                        $input['source_maximum'],
                        $input['target_maximum'],
                    ]);
                }
                $this->writeAudit($actor, 'calculated_result_recalculated', 'result_set', (string)$resultId, [
                    'source_assessment_id' => $changedAssessmentId,
                    'revision_id' => $revisionId,
                ]);
                $queue[] = $targetAssessmentId;
            }
        }
    }

    private function saveDraft(array $actor, array $body): void
    {
        $offeringId = $this->positiveId($body['offering_id'] ?? null, 'Subject offering');
        $assessmentId = $this->positiveId($body['assessment_id'] ?? null, 'Assessment');
        $records = $body['records'] ?? null;
        if (!is_array($records)) throw new HttpError(422, 'Student marks are missing.');
        $this->db->beginTransaction();
        try {
            $offering = $this->teacherOffering($actor, $offeringId);
            $conflicts = $this->db->prepare('SELECT 1 FROM result_structure_conflicts conflict JOIN result_sets rs ON rs.id = conflict.result_set_id WHERE rs.offering_id = ? AND conflict.target_assessment_id = ? AND conflict.status = "pending" LIMIT 1');
            $conflicts->execute([$offeringId, $assessmentId]);
            if ($conflicts->fetch()) throw new HttpError(409, 'Acknowledge the preserved draft structure conflict before entering marks in the new structure.');
            $lookup = $this->db->prepare('SELECT id, offering_id, teacher_id, status, current_revision FROM result_sets WHERE offering_id = ? AND assessment_id = ? FOR UPDATE');
            $lookup->execute([$offeringId, $assessmentId]);
            $result = $lookup->fetch();
            $assessment = $this->activeAssessment($assessmentId, (int)$offering['class_id'], (int)$offering['subject_id'], (int)$offering['academic_year_id'], ($result['status'] ?? '') === 'returned');
            if ($result && (int)$result['teacher_id'] !== (int)$actor['id']) throw new HttpError(403, 'Only the owner of this draft may edit it. Contact an administrator about the changed assignment.');
            if ($result && in_array($result['status'], ['submitted', 'approved'], true)) throw new HttpError(409, 'Submitted results are locked. Ask an administrator to return the result before editing.');
            $this->requireExpectedRevision($body, (int)($result['current_revision'] ?? 0));
            $calculatedComments = $assessment['mode'] === 'calculated' && $this->subjectGradingMode((int)$offering['subject_id']) === 'marks';
            if ($calculatedComments && !$result) throw new HttpError(409, 'Approve all source assessments before entering comments on calculated marks.');
            if (!$result) {
                $create = $this->db->prepare('INSERT INTO result_sets (academic_year_id, offering_id, assessment_id, teacher_id, status) VALUES (?, ?, ?, ?, "draft")');
                $create->execute([$offering['academic_year_id'], $offeringId, $assessmentId, $actor['id']]);
                $result = ['id' => (int)$this->db->lastInsertId(), 'offering_id' => $offeringId, 'status' => 'draft', 'current_revision' => 0];
            }
            $preservedAwards = $this->resolvedAttendanceAwards((int)$result['id'], (int)$result['current_revision']);
            $revisionId = $calculatedComments
                ? $this->writeCalculatedComments($result, $assessment, $actor, $records)
                : $this->writeRevision($result, $assessment, $actor, $records, 'teacher', null, false, false, $preservedAwards);
            $this->db->prepare('UPDATE result_sets SET status = ?, current_revision = current_revision + 1, teacher_id = ? WHERE id = ?')->execute([$result['status'] === 'returned' ? 'returned' : 'draft', $actor['id'], $result['id']]);
            $this->syncAttendanceCases((int)$result['id'], $revisionId, $records);
            $this->writeAudit($actor, 'marks_draft_saved', 'result_set', (string)$result['id']);
            $this->db->commit();
            Http::json(['result_id' => (int)$result['id'], 'revision_id' => $revisionId, 'current_revision' => (int)$result['current_revision'] + 1]);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function writeCalculatedComments(array $result, array $assessment, array $actor, array $records): int
    {
        $oldRevision = $this->currentRevisionId((int)$result['id'], (int)$result['current_revision']);
        $query = $this->db->prepare('SELECT * FROM student_result_rows WHERE revision_id = ?');
        $query->execute([$oldRevision]);
        $saved = [];
        foreach ($query->fetchAll() as $row) $saved[(int)$row['student_id']] = $row;
        $comments = [];
        foreach ($records as $record) {
            if (!is_array($record)) throw new HttpError(422, 'Student result row is invalid.');
            $id = $this->positiveId($record['student_id'] ?? null, 'Student');
            if (!isset($saved[$id]) || array_key_exists($id, $comments)) throw new HttpError(422, 'Comments must match the calculated roster exactly.');
            if ($this->exceptions->find($id,(int)$result['offering_id'],(int)$assessment['id'])) { $comments[$id]=null; continue; }
            $row = $saved[$id];
            foreach (['formative' => 'formative_marks', 'summative' => 'summative_marks'] as $input => $field) {
                if ($this->nullableNumber($record[$input] ?? $record[$field] ?? null, $input) !== ($row[$field] === null ? null : (float)$row[$field])) {
                    throw new HttpError(422, 'Calculated marks are read-only. Only teacher comments may change.');
                }
            }
            if (($record['attendance'] ?? $record['exam_attendance'] ?? 'present') !== $row['exam_attendance']
                || ($record['grade'] ?? null) !== $row['grade'] || ($record['award_note'] ?? null) !== $row['award_note']) {
                throw new HttpError(422, 'Calculated grades and attendance are read-only.');
            }
            $comments[$id] = $this->nullableString($record['teacher_comment'] ?? null, 1000);
        }
        if (count($comments) !== count($saved)) throw new HttpError(422, 'Comments must match the calculated roster exactly.');
        $revision = $this->db->prepare("INSERT INTO result_revisions (result_set_id, revision_number, structure_version_id, changed_by, source, change_note, is_submitted) VALUES (?, ?, ?, ?, 'teacher', 'Teacher comments on calculated marks.', 0)");
        $revision->execute([$result['id'], (int)$result['current_revision'] + 1, $assessment['structure_version_id'], $actor['id']]);
        $revisionId = (int)$this->db->lastInsertId();
        $copy = $this->db->prepare('INSERT INTO student_result_rows (revision_id, student_id, formative_marks, summative_marks, exam_attendance, grade, effective_percentage,eligible_maximum,eligible_fa_maximum,eligible_sa_maximum, award_note, teacher_comment) SELECT ?, student_id, formative_marks, summative_marks, exam_attendance, grade, effective_percentage,eligible_maximum,eligible_fa_maximum,eligible_sa_maximum, award_note, ? FROM student_result_rows WHERE revision_id = ? AND student_id = ?');
        foreach ($comments as $id => $comment) $copy->execute([$revisionId, $comment, $oldRevision, $id]);
        $this->db->prepare('INSERT INTO result_calculation_inputs (result_revision_id, source_revision_id, source_assessment_id, component, method, weight_percent, source_maximum, target_maximum) SELECT ?, source_revision_id, source_assessment_id, component, method, weight_percent, source_maximum, target_maximum FROM result_calculation_inputs WHERE result_revision_id = ?')->execute([$revisionId, $oldRevision]);
        return $revisionId;
    }

    private function resultOfferingId(int $resultId): int
    {
        $query = $this->db->prepare('SELECT offering_id FROM result_sets WHERE id = ?');
        $query->execute([$resultId]);
        $offeringId = $query->fetchColumn();
        if ($offeringId === false) throw new HttpError(404, 'Result set was not found.');
        return (int)$offeringId;
    }

    private function lockResultOffering(int $resultId, ?int $offeringId = null): void
    {
        $offeringId ??= $this->resultOfferingId($resultId);
        $lock = $this->db->prepare('SELECT id FROM subject_offerings WHERE id = ? FOR UPDATE');
        $lock->execute([$offeringId]);
    }

    private function requireExpectedRevision(array $body, int $currentRevision): void
    {
        if (!array_key_exists('expected_revision', $body)) {
            throw new HttpError(428, 'Refresh the page before saving or reviewing results. A result revision is required.');
        }
        $revision = $body['expected_revision'];
        if (!is_int($revision) || $revision < 0) throw new HttpError(422, 'Expected result revision must be a non-negative whole number.');
        if ($revision !== $currentRevision) {
            throw new HttpError(409, 'This result changed in another tab, device, or administrator session. Your changes were not saved. Reload the latest saved marks before continuing.');
        }
    }

    private function submitResult(array $actor, int $resultId, array $body): void
    {
        $this->db->beginTransaction();
        try {
            $this->lockResultOffering($resultId);
            $query = $this->db->prepare(
                'SELECT rs.*, so.academic_year_id AS offering_year, so.section_id, so.id AS offering_id,
                        so.subject_id, sec.class_id, a.is_active, a.mode, a.teacher_comments
                 FROM result_sets rs JOIN subject_offerings so ON so.id = rs.offering_id
                 JOIN sections sec ON sec.id = so.section_id JOIN assessments a ON a.id = rs.assessment_id
                 WHERE rs.id = ? FOR UPDATE'
            );
            $query->execute([$resultId]);
            $result = $query->fetch();
            if (!$result || (int)$result['teacher_id'] !== (int)$actor['id']) throw new HttpError(404, 'Result set was not found for this teacher.');
            $this->teacherOffering($actor, (int)$result['offering_id']);
            if ($result['status'] === 'submitted' || $result['status'] === 'approved') throw new HttpError(409, 'This result has already been submitted.');
            $this->requireExpectedRevision($body, (int)$result['current_revision']);
            $assessment = $this->activeAssessment((int)$result['assessment_id'], (int)$result['class_id'], (int)$result['subject_id'], (int)$result['offering_year'], $result['status'] === 'returned');
            $revisionQuery = $this->db->prepare('SELECT id FROM result_revisions WHERE result_set_id = ? AND revision_number = ?');
            $revisionQuery->execute([$resultId, $result['current_revision']]);
            $revisionId = (int)$revisionQuery->fetchColumn();
            $this->validateCompleteRevision($result, $assessment, $revisionId);
            $this->db->prepare('UPDATE result_revisions SET is_submitted = 1 WHERE id = ?')->execute([$revisionId]);
            $leadAssignment = $this->db->prepare(
                'SELECT 1 FROM teacher_subject_leads
                 WHERE academic_year_id = ? AND class_id = ? AND subject_id = ?
                   AND lead_teacher_id = ? AND is_active = 1 LIMIT 1'
            );
            $leadAssignment->execute([
                $result['offering_year'], $result['class_id'], $result['subject_id'], $actor['id'],
            ]);
            $leadSubmitsOwnMarks = (bool)$leadAssignment->fetchColumn();
            $this->db->prepare(
                'UPDATE result_sets SET status = "submitted", submitted_at = UTC_TIMESTAMP(),
                    team_approved_at = NULL, team_approved_by = NULL,
                    team_review_bypassed_at = CASE WHEN ? = 1 THEN UTC_TIMESTAMP() ELSE NULL END,
                    team_review_bypassed_by = CASE WHEN ? = 1 THEN ? ELSE NULL END
                 WHERE id = ?'
            )->execute([
                $leadSubmitsOwnMarks ? 1 : 0, $leadSubmitsOwnMarks ? 1 : 0,
                $leadSubmitsOwnMarks ? $actor['id'] : null, $resultId,
            ]);
            $this->writeAudit($actor, 'marks_submitted', 'result_set', (string)$resultId);
            $this->db->commit();
            Http::json(['success' => true]);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function requireExpectedReviewEvent(array $body, int $resultId, bool $approvalRetry): void
    {
        if (!array_key_exists('expected_review_event', $body)) {
            throw new HttpError(428, 'Reload the result before reviewing it. The latest review decision is required.');
        }
        $expected = $body['expected_review_event'];
        if (!is_int($expected) || $expected < 0) {
            throw new HttpError(422, 'Expected review event must be a non-negative whole number.');
        }
        // Review starts its read snapshot only after taking the offering/result
        // locks. Decisions cannot change under those locks; no approval-table
        // gap lock is needed for an offering that has never been reviewed.
        $query = $this->db->prepare('SELECT id FROM result_approvals WHERE result_set_id = ? ORDER BY id DESC LIMIT 1');
        $query->execute([$resultId]);
        $current = (int)($query->fetchColumn() ?: 0);
        if ($expected !== $current && !$approvalRetry) {
            throw new HttpError(409, 'Another reviewer changed this result. Your changes were not saved. Reload the latest result before reviewing it again.');
        }
    }

    private function reviewResult(array $actor, int $resultId, array $body, bool $teamLeadReview = false): void
    {
        $action = $body['action'] ?? '';
        if (!in_array($action, ['approve', 'return', 'edit'], true)) throw new HttpError(422, 'Review action is invalid.');
        $note = $this->nullableString($body['note'] ?? null, 1000);
        // Resolve the immutable offering before BEGIN so a waiting transaction
        // cannot establish a stale consistent-read snapshot before its locks.
        $offeringId = $this->resultOfferingId($resultId);
        $this->db->beginTransaction();
        try {
            // Assignment replacement takes this lock before locking results too.
            $this->lockResultOffering($resultId, $offeringId);
            $query = $this->db->prepare(
                'SELECT rs.*, so.section_id, so.subject_id, so.academic_year_id, sec.class_id,
                        a.id AS target_assessment_id, a.structure_version_id, a.mode AS assessment_mode,
                        a.teacher_comments
                 FROM result_sets rs JOIN subject_offerings so ON so.id = rs.offering_id
                 JOIN sections sec ON sec.id = so.section_id JOIN assessments a ON a.id = rs.assessment_id
                 WHERE rs.id = ? FOR UPDATE'
            );
            $query->execute([$resultId]);
            $result = $query->fetch();
            if (!$result) throw new HttpError(404, 'Result set was not found.');
            $this->requireAvailableAssessment((int)$result['assessment_id'], $this->subjectGradingForOffering((int)$result['offering_id'])['mode'] === 'grade');
            $activeYearId = (int)($this->activeYear()['id'] ?? 0);
            if ($teamLeadReview) {
                if (!in_array($action, ['approve', 'return'], true)) {
                    throw new HttpError(403, 'Team leads may only approve or return a submitted result.');
                }
                if ($result['status'] !== 'submitted' || $result['team_approved_at'] !== null
                    || $result['team_review_bypassed_at'] !== null) {
                    throw new HttpError(409, 'This result is no longer waiting for team-lead review.');
                }
                if ((int)$result['academic_year_id'] !== $activeYearId
                    || (int)$result['teacher_id'] === (int)$actor['id']) {
                    throw new HttpError(403, 'Team leads can only review another teacher’s submission in the active academic year.');
                }
                $teamAssignment = $this->db->prepare(
                    'SELECT 1 FROM teacher_subject_leads
                     WHERE academic_year_id = ? AND class_id = ? AND subject_id = ?
                       AND lead_teacher_id = ? AND is_active = 1 FOR UPDATE'
                );
                $teamAssignment->execute([$result['academic_year_id'], $result['class_id'], $result['subject_id'], $actor['id']]);
                if (!$teamAssignment->fetchColumn()) {
                    throw new HttpError(403, 'You are not the active lead for this class and subject.');
                }
            } elseif (in_array($actor['role'], ['admin', 'super_admin'], true)
                && (int)$result['academic_year_id'] === $activeYearId
                && $result['status'] === 'submitted') {
                $selfLead = $this->db->prepare(
                    'SELECT 1 FROM teacher_subject_leads
                     WHERE academic_year_id = ? AND class_id = ? AND subject_id = ?
                       AND lead_teacher_id = ? AND is_active = 1 LIMIT 1 FOR UPDATE'
                );
                $selfLead->execute([$result['academic_year_id'], $result['class_id'], $result['subject_id'], $result['teacher_id']]);
                if ($result['team_approved_at'] === null
                    && $result['team_review_bypassed_at'] === null
                    && !$selfLead->fetchColumn()) {
                    throw new HttpError(409, 'This result must be approved by its assigned subject lead before Admin review.');
                }
            }
            if ($actor['role'] === 'admin'
                && (int)$result['academic_year_id'] !== (int)($this->activeYear()['id'] ?? 0)) {
                throw new HttpError(403, 'Only Super Admin may change historical results.');
            }
            $this->requireExpectedRevision($body, (int)$result['current_revision']);
            $this->requireExpectedReviewEvent($body, $resultId, $action === 'approve' && $result['status'] === 'approved');
            if ($teamLeadReview && $action === 'approve') {
                if ($this->unresolvedAttendanceRows($resultId, $this->currentRevisionId($resultId, (int)$result['current_revision'])) !== []) {
                    throw new HttpError(409, 'Resolve attendance exceptions through an administrator before team approval.');
                }
                $revisionId = $this->currentRevisionId($resultId, (int)$result['current_revision']);
                $pendingCases = $this->db->prepare(
                    'SELECT COUNT(*) FROM exam_attendance_cases
                     WHERE result_set_id = ? AND revision_id = ? AND status = "pending"'
                );
                $pendingCases->execute([$resultId, $revisionId]);
                if ((int)$pendingCases->fetchColumn() > 0) {
                    throw new HttpError(409, 'Resolve pending attendance cases through an administrator before team approval.');
                }
                $assessment = [
                    'id' => (int)$result['assessment_id'],
                    'structure_version_id' => (int)$result['structure_version_id'],
                    'teacher_comments' => (int)$result['teacher_comments'] === 1,
                ];
                $this->validateCompleteRevision($result + ['preserve_roster' => true], $assessment, $revisionId);
                $teamApproval = $this->db->prepare(
                    'UPDATE result_sets SET team_approved_at = UTC_TIMESTAMP(), team_approved_by = ?
                     WHERE id = ? AND status = "submitted" AND team_approved_at IS NULL'
                );
                $teamApproval->execute([$actor['id'], $resultId]);
                if ($teamApproval->rowCount() !== 1) throw new HttpError(409, 'Another reviewer changed this result. Reload the review queue.');
                $this->writeApproval($resultId, $revisionId, $actor, 'team_approved', $note);
                $this->writeAudit($actor, 'team_result_approved', 'result_set', (string)$resultId, [
                    'revision_id' => $revisionId, 'stage' => 'team',
                ]);
                $this->db->commit();
                Http::json(['success' => true, 'action' => 'team_approved']);
            }
            if ($action === 'approve' && $result['status'] === 'approved') {
                if ($this->unresolvedAttendanceRows($resultId, $this->currentRevisionId($resultId, (int)$result['current_revision'])) !== []) {
                    throw new HttpError(409, 'Resolve all attendance exceptions before approving this result.');
                }
                // Re-approval: validate current data and log audit
                $revisionId = $this->currentRevisionId($resultId, (int)$result['current_revision']);
                $this->validateCompleteRevision($result, ['id' => (int)$result['assessment_id'], 'structure_version_id' => (int)$result['structure_version_id'], 'teacher_comments' => (int)$result['teacher_comments'] === 1], $revisionId);
                $this->writeAudit($actor, 'result_reapproved', 'result_set', (string)$resultId, ['revision_id' => $revisionId, 'note' => $note]);
                $this->writeApproval($resultId, $revisionId, $actor, 'reapproved', $note);
                $this->db->commit();
                Http::json(['success' => true, 'action' => 'reapproved']);
            }
            if ($actor['role'] === 'admin' && !in_array($result['status'], ['submitted', 'approved'], true)) {
                throw new HttpError(403, 'The teacher must resubmit returned results before Admin review.');
            }
            if (!in_array($result['status'], ['submitted', 'returned', 'approved'], true)) throw new HttpError(409, 'Only a submitted result can be reviewed.');
            $revisionId = $this->currentRevisionId($resultId, (int)$result['current_revision']);
            $beforeRevisionId = $revisionId;
            $numericSubject = $this->subjectGradingForOffering((int)$result['offering_id'])['mode'] === 'marks';
            if ($action === 'edit') {
                if ($result['assessment_mode'] === 'calculated' && $numericSubject) throw new HttpError(409, 'Calculated results are generated from approved source assessments and cannot be edited directly.');
                $records = $body['records'] ?? null;
                if (!is_array($records)) throw new HttpError(422, 'Edited marks are required.');
                $assessment = ['id' => (int)$result['target_assessment_id'], 'structure_version_id' => (int)$result['structure_version_id'], 'teacher_comments' => (int)$result['teacher_comments'] === 1];
                $revisionId = $this->writeRevision($result, $assessment, $actor, $records, $actor['role'], $note, false, true);
                $this->validateCompleteRevision($result + ['preserve_roster' => true], $assessment, $revisionId);
                $this->syncAttendanceCases($resultId, $revisionId, $records);
                $keepApproved = $actor['role'] === 'super_admin' && $result['status'] === 'approved'
                    && $this->unresolvedAttendanceRows($resultId, $revisionId) === [];
                if ($keepApproved && $result['assessment_mode'] === 'overall_blend' && $numericSubject) {
                    $this->calculateOverallBlendRevision((int)$result['assessment_id'], (int)$result['offering_id'], $revisionId);
                }
                $this->db->prepare('UPDATE result_sets SET current_revision = current_revision + 1 WHERE id = ?')->execute([$resultId]);
                if ($keepApproved) {
                    $this->db->prepare('UPDATE result_sets SET status = "approved", approved_at = UTC_TIMESTAMP(), approved_by = ?, review_note = ? WHERE id = ?')->execute([$actor['id'], $note, $resultId]);
                    $this->writeApproval($resultId, $revisionId, $actor, 'approved', $note);
                } else {
                    $this->db->prepare(
                        'UPDATE result_sets SET status = "submitted", approved_at = NULL, approved_by = NULL,
                            team_approved_at = NULL, team_approved_by = NULL WHERE id = ?'
                    )->execute([$resultId]);
                    $this->writeApproval($resultId, $revisionId, $actor, 'returned', 'Admin edited marks; approval is required again.');
                }
                $this->db->prepare('UPDATE exam_attendance_cases SET revision_id = ? WHERE result_set_id = ? AND status = "pending"')
                    ->execute([$revisionId, $resultId]);
                $this->writeAudit($actor, 'admin_result_edited', 'result_set', (string)$resultId, [
                    'before' => ['revision_id' => $beforeRevisionId, 'status' => $result['status']],
                    'after' => ['revision_id' => $revisionId, 'status' => $keepApproved ? 'approved' : 'submitted'], 'note' => $note,
                ]);
                $this->recalculateDependentResults($actor, (int)$result['assessment_id'], (int)$result['offering_id']);
            } elseif ($action === 'return') {
                if ($note === null) throw new HttpError(422, 'A reason is required when returning marks to a teacher.');
                $this->db->prepare(
                    'UPDATE result_sets SET status = "returned", approved_at = NULL, approved_by = NULL,
                        team_approved_at = NULL, team_approved_by = NULL, review_note = ? WHERE id = ?'
                )->execute([$note, $resultId]);
                $this->writeApproval($resultId, $revisionId, $actor, 'returned', $note);
                $this->writeAudit($actor, $teamLeadReview ? 'team_result_returned_to_teacher' : 'result_returned_to_teacher', 'result_set', (string)$resultId, [
                    'before' => ['status' => $result['status'], 'revision_id' => $revisionId],
                    'after' => ['status' => 'returned', 'revision_id' => $revisionId], 'note' => $note,
                ]);
                $assignee = $this->db->prepare('SELECT teacher_id FROM teacher_assignments WHERE offering_id = ? AND is_active = 1 FOR UPDATE');
                $assignee->execute([$result['offering_id']]);
                $currentTeacherId = $assignee->fetchColumn();
                if ($currentTeacherId !== false) $this->handoverEditableResults($actor, (int)$result['offering_id'], (int)$currentTeacherId);
                // A result can be returned after a newer structure was saved.
                // Move compatible corrections into that structure immediately.
                if ($result['assessment_mode'] !== 'calculated' || !$numericSubject) {
                    $latest = $this->db->prepare('SELECT id FROM exam_structure_versions WHERE academic_year_id = ? AND class_id = ? ORDER BY version_number DESC LIMIT 1');
                    $latest->execute([$result['academic_year_id'], $result['class_id']]);
                    $latestVersionId = (int)$latest->fetchColumn();
                    if ($latestVersionId !== (int)$result['structure_version_id']) {
                        $targets = $this->db->prepare('SELECT stable_key, id FROM assessments WHERE structure_version_id = ?');
                        $targets->execute([$latestVersionId]);
                        $this->carryForwardStructureDrafts((int)$result['academic_year_id'], (int)$result['class_id'], $latestVersionId, $targets->fetchAll(PDO::FETCH_KEY_PAIR), $actor, $resultId);
                    }
                }
                $this->recalculateDependentResults($actor, (int)$result['assessment_id'], (int)$result['offering_id']);
            } else {
                if ($result['status'] === 'returned') throw new HttpError(409, 'The teacher must resubmit a returned result before approval.');
                if ($this->unresolvedAttendanceRows($resultId, $revisionId) !== []) {
                    throw new HttpError(409, 'Resolve all attendance exceptions through an administrator attendance decision before approving this result.');
                }
                $pendingCases = $this->db->prepare('SELECT COUNT(*) FROM exam_attendance_cases WHERE result_set_id = ? AND revision_id = ? AND status = "pending"');
                $pendingCases->execute([$resultId, $revisionId]);
                if ((int)$pendingCases->fetchColumn() > 0) throw new HttpError(409, 'Resolve all pending attendance cases before approving this result.');
                $this->validateCompleteRevision($result + ['preserve_roster' => true], ['id' => (int)$result['target_assessment_id']], $revisionId);
                if ($result['assessment_mode'] === 'calculated' && $numericSubject) {
                    $this->assertCalculationSourcesApproved((int)$result['assessment_id'], (int)$result['offering_id'], $revisionId);
                } elseif ($result['assessment_mode'] === 'overall_blend') {
                    $this->calculateOverallBlendRevision((int)$result['assessment_id'], (int)$result['offering_id'], $revisionId);
                }
                $this->db->prepare('UPDATE result_sets SET status = "approved", approved_at = UTC_TIMESTAMP(), approved_by = ?, review_note = ? WHERE id = ?')->execute([$actor['id'], $note, $resultId]);
                $this->writeApproval($resultId, $revisionId, $actor, 'approved', $note);
                $this->writeAudit($actor, 'result_approved', 'result_set', (string)$resultId, [
                    'before' => ['status' => $result['status'], 'revision_id' => $revisionId],
                    'after' => ['status' => 'approved', 'revision_id' => $revisionId], 'note' => $note,
                ]);
                $this->recalculateDependentResults($actor, (int)$result['assessment_id'], (int)$result['offering_id']);
            }
            $this->db->commit();
            Http::json(['success' => true, 'action' => $action]);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function resolveAttendanceCase(array $actor, int $caseId, array $body): void
    {
        $fa = $this->nullableNumber($body['awarded_fa'] ?? null, 'F.A. marks');
        $sa = $this->nullableNumber($body['awarded_sa'] ?? null, 'S.A. marks');
        $grade = $this->nullableString($body['awarded_grade'] ?? null, 30);
        $note = $this->nullableString($body['decision_note'] ?? null, 1000);
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT ec.*, rs.academic_year_id, rs.assessment_id, rs.offering_id, rs.status AS result_status, a.structure_version_id, a.teacher_comments
                 FROM exam_attendance_cases ec JOIN result_sets rs ON rs.id = ec.result_set_id
                 JOIN assessments a ON a.id = rs.assessment_id WHERE ec.id = ? FOR UPDATE'
            );
            $query->execute([$caseId]);
            $case = $query->fetch();
            if ($case && $actor['role'] === 'admin' && (int)$case['academic_year_id'] !== (int)($this->activeYear()['id'] ?? 0)) {
                throw new HttpError(403, 'Only Super Admin may change historical attendance awards.');
            }
            if (!$case) throw new HttpError(404, 'Attendance case was not found.');
            $this->requireAvailableAssessment((int)$case['assessment_id'], $this->subjectGradingForOffering((int)$case['offering_id'])['mode'] === 'grade');
            if ($case['status'] !== 'pending') throw new HttpError(409, 'This attendance case has already been resolved.');
            $grading = $this->subjectGradingForOffering((int)$case['offering_id']);
            $maxima = $this->componentMaxima((int)$case['assessment_id']);
            if ($grading['mode'] === 'grade') {
                if ($note === null) throw new HttpError(422, 'A decision note is required for a grade-only attendance award.');
                if ($fa !== null || $sa !== null || $grade === null || !in_array($grade, $grading['options'], true)) throw new HttpError(422, 'Choose one configured grade for this grade-only subject attendance case.');
            } else {
                if (($maxima['fa'] > 0 && ($fa === null || $fa > $maxima['fa'])) || ($maxima['sa'] > 0 && ($sa === null || $sa > $maxima['sa']))) {
                    throw new HttpError(422, 'Awarded marks must be provided for included components and cannot exceed their maxima.');
                }
                if ($maxima['fa'] === 0 && $fa !== null || $maxima['sa'] === 0 && $sa !== null || $grade !== null) throw new HttpError(422, 'Marks cannot be awarded for an excluded component.');
            }
            $currentRevisionId = $this->currentRevisionId((int)$case['result_set_id'], $this->currentRevisionNumber((int)$case['result_set_id']));
            $sourceQuery = $this->db->prepare('SELECT student_id, formative_marks, summative_marks, exam_attendance, grade, award_note FROM student_result_rows WHERE revision_id = ?');
            $sourceQuery->execute([$currentRevisionId]);
            $records = $sourceQuery->fetchAll();
            foreach ($records as &$record) {
                if ((int)$record['student_id'] === (int)$case['student_id']) {
                    $record['formative'] = $maxima['fa'] > 0 ? $fa : null;
                    $record['summative'] = $maxima['sa'] > 0 ? $sa : null;
                    $record['grade'] = $grade;
                    $record['attendance'] = $record['exam_attendance'];
                    $record['award_note'] = $note ?? 'Marks awarded by administrator.';
                } else {
                    $record['formative'] = $record['formative_marks'];
                    $record['summative'] = $record['summative_marks'];
                    $record['attendance'] = $record['exam_attendance'];
                }
            }
            unset($record);
            $result = ['id' => (int)$case['result_set_id'], 'offering_id' => (int)$case['offering_id'], 'current_revision' => $this->currentRevisionNumber((int)$case['result_set_id'])];
            $assessment = ['id' => (int)$case['assessment_id'], 'structure_version_id' => (int)$case['structure_version_id'], 'teacher_comments' => (int)$case['teacher_comments'] === 1];
            $wasSubmitted = $case['result_status'] === 'submitted';
            $revisionId = $this->writeRevision($result, $assessment, $actor, $records, $actor['role'], $note, $wasSubmitted, true);
            $nextStatus = $wasSubmitted ? 'submitted' : 'draft';
            $this->db->prepare('UPDATE result_sets SET current_revision = current_revision + 1, status = ?, approved_at = NULL, approved_by = NULL WHERE id = ?')->execute([$nextStatus, $case['result_set_id']]);
            $this->db->prepare('UPDATE exam_attendance_cases SET revision_id = ? WHERE result_set_id = ? AND status = "pending" AND id <> ?')
                ->execute([$revisionId, $case['result_set_id'], $caseId]);
            $this->db->prepare('UPDATE exam_attendance_cases SET status = "resolved", awarded_fa = ?, awarded_sa = ?, awarded_grade = ?, decision_note = ?, decided_by = ?, decided_at = UTC_TIMESTAMP(), revision_id = ? WHERE id = ?')
                ->execute([$fa, $sa, $grade, $note, $actor['id'], $revisionId, $caseId]);
            $this->writeAudit($actor, 'exam_attendance_case_resolved', 'exam_attendance_case', (string)$caseId, [
                'before' => ['status' => $case['status'], 'revision_id' => $currentRevisionId],
                'after' => ['status' => 'resolved', 'revision_id' => $revisionId, 'awarded_fa' => $fa, 'awarded_sa' => $sa, 'awarded_grade' => $grade],
                'decision_note' => $note,
            ]);
            $this->db->commit();
            Http::json(['success' => true, 'revision_id' => $revisionId]);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function writeRevision(array $result, array $assessment, array $actor, array $records, string $source, ?string $note, bool $submitted, bool $adminEdit = false, array $preservedAwards = [], bool $copyTeacherComments = false): int
    {
        $resultId = (int)$result['id'];
        $offeringId = $this->positiveId($result['offering_id'] ?? null, 'Subject offering');
        $grading = $this->subjectGradingForOffering($offeringId);
        $revisionNumber = (int)($result['current_revision'] ?? 0) + 1;
        $structureVersionId = (int)$assessment['structure_version_id'];
        $revision = $this->db->prepare('INSERT INTO result_revisions (result_set_id, revision_number, structure_version_id, changed_by, source, change_note, is_submitted) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $revision->execute([$resultId, $revisionNumber, $structureVersionId, $actor['id'], in_array($source, ['teacher','admin','super_admin','calculation'], true) ? $source : 'admin', $note, $submitted ? 1 : 0]);
        $revisionId = (int)$this->db->lastInsertId();
        $maxima = $this->componentMaxima((int)$assessment['id']);
        $gradingScale = $grading['mode'] === 'marks' ? $this->gradingScale() : [];
        $previousComments = [];
        if ($adminEdit && (int)($result['current_revision'] ?? 0) > 0) {
            $previousRevisionId = $this->currentRevisionId($resultId, (int)$result['current_revision']);
            $previousRows = $this->db->prepare('SELECT student_id, teacher_comment FROM student_result_rows WHERE revision_id = ?');
            $previousRows->execute([$previousRevisionId]);
            foreach ($previousRows->fetchAll() as $previousRow) {
                $previousComments[(int)$previousRow['student_id']] = $previousRow['teacher_comment'];
            }
        }
        $teacherCommentsEnabled = !empty($assessment['teacher_comments']);
        $allowedStudents = null;
        if ($source === 'teacher') {
            $roster = $this->db->prepare('SELECT e.student_id FROM student_enrollments e JOIN subject_offerings so ON so.section_id = e.section_id AND so.academic_year_id = e.academic_year_id WHERE so.id = ? AND e.status = "active"');
            $roster->execute([$offeringId]);
            $allowedStudents = array_fill_keys(array_map('intval', $roster->fetchAll(PDO::FETCH_COLUMN)), true);
            $preservedAwards = array_intersect_key($preservedAwards, $allowedStudents);
        }
        $insert = $this->db->prepare('INSERT INTO student_result_rows (revision_id, student_id, formative_marks, summative_marks, exam_attendance, grade, effective_percentage, award_note, teacher_comment) VALUES (?, ?, ?, ?, ?, ?, NULL, ?, ?)');
        $seen = [];
        if ($allowedStudents!==null) {
            $received=[];
            foreach ($records as $record) {
                if (!is_array($record)) throw new HttpError(422, 'Student result row is invalid.');
                $received[(int)($record['student_id']??0)]=true;
            }
            foreach ($allowedStudents as $studentId=>$_) if (!isset($received[$studentId]) && $this->exceptions->find((int)$studentId,$offeringId,(int)$assessment['id'])) {
                $records[]=['student_id'=>$studentId,'attendance'=>'exempt'];
            }
        }
        foreach ($records as $record) {
            if (!is_array($record)) throw new HttpError(422, 'Student result row is invalid.');
            $studentId = $this->positiveId($record['student_id'] ?? null, 'Student');
            if ($allowedStudents !== null && !isset($allowedStudents[$studentId])) throw new HttpError(403, 'Marks may only be saved for active students in this teaching assignment.');
            if (isset($seen[$studentId])) throw new HttpError(422, 'Each student may only appear once per result submission.');
            $seen[$studentId] = true;
            $case=$this->exceptions->find($studentId,$offeringId,(int)$assessment['id']);
            if ($case) {
                if ($source==='teacher' && (($record['formative']??$record['formative_marks']??null)!==null || ($record['summative']??$record['summative_marks']??null)!==null || ($record['grade']??null)!==null)) throw new HttpError(422,'This student has an administrator exception. Excluded marks and grades are read-only.');
                $insert->execute([$revisionId,$studentId,null,null,'exempt',null,null,null]);
                unset($preservedAwards[$studentId]);
                continue;
            }
            $attendance = strtolower((string)($record['attendance'] ?? $record['exam_attendance'] ?? 'present'));
            if ($attendance==='exempt' && $source==='calculation') {
                $insert->execute([$revisionId,$studentId,null,null,'exempt',null,null,null]);
                continue;
            }
            $attendance = match ($attendance) {
                'present' => 'present',
                'absent' => 'absent',
                'late' => 'late',
                'excused' => 'excused',
                'new_student' => 'new_student',
                default => throw new HttpError(422, 'Exam attendance status is invalid.'),
            };
            $fa = $this->nullableNumber($record['formative'] ?? $record['formative_marks'] ?? null, 'F.A. marks');
            $sa = $this->nullableNumber($record['summative'] ?? $record['summative_marks'] ?? null, 'S.A. marks');
            if ($source === 'teacher' && !isset($preservedAwards[$studentId]) && (($fa !== null && abs($fa * 4 - round($fa * 4)) > 0.0000001)
                || ($sa !== null && abs($sa * 4 - round($sa * 4)) > 0.0000001))) {
                throw new HttpError(422, 'Marks must be in 0.25 increments, such as 8, 8.25, 8.5, or 8.75.');
            }
            $grade = $this->nullableString($record['grade'] ?? null, 30);
            $awardNote = $this->nullableString($record['award_note'] ?? null, 1000);
            if ($source === 'teacher' && isset($preservedAwards[$studentId])) {
                $award = $preservedAwards[$studentId];
                if ($attendance !== $award['exam_attendance']
                    || $fa !== ($award['formative_marks'] === null ? null : (float)$award['formative_marks'])
                    || $sa !== ($award['summative_marks'] === null ? null : (float)$award['summative_marks'])
                    || $grade !== $award['grade'] || $awardNote !== $award['award_note']) {
                    throw new HttpError(422, 'Administrator attendance awards and their attendance status are read-only.');
                }
            }
            $teacherComment = $source === 'teacher' || $copyTeacherComments
                ? $this->nullableString($record['teacher_comment'] ?? null, 1000)
                : ($previousComments[$studentId] ?? null);
            if (!$teacherCommentsEnabled && $teacherComment !== null) {
                throw new HttpError(422, 'Teacher comments are not enabled for this assessment.');
            }
            if ($grading['mode'] === 'grade') {
                if ($fa !== null || $sa !== null) throw new HttpError(422, 'Grade-only subjects do not accept F.A. or S.A. marks.');
                if ($grade !== null && !in_array($grade, $grading['options'], true)) throw new HttpError(422, 'The selected grade is not configured for this subject.');
            } else {
                $maximum = $maxima['fa'] + $maxima['sa'];
                $grade = $source === 'teacher' && isset($preservedAwards[$studentId])
                    ? $preservedAwards[$studentId]['grade']
                    : ($maximum > 0 && ($fa !== null || $sa !== null)
                    ? $this->gradeForPercentage((($fa ?? 0) + ($sa ?? 0)) / $maximum * 100, $gradingScale)
                    : null);
            }
            if (!$adminEdit && ($fa !== null || $sa !== null || $grade !== null || $awardNote !== null)
                && ($attendance !== 'present' || $awardNote !== null)) {
                $preserved = $preservedAwards[$studentId] ?? null;
                $matchesAward = $attendance !== 'present' && $preserved !== null
                    && $attendance === $preserved['exam_attendance']
                    && $fa === ($preserved['formative_marks'] === null ? null : (float)$preserved['formative_marks'])
                    && $sa === ($preserved['summative_marks'] === null ? null : (float)$preserved['summative_marks'])
                    && $grade === $preserved['grade']
                    && $awardNote === $preserved['award_note'];
                if (!$matchesAward) throw new HttpError(422, 'Teacher-entered marks or grades are not allowed when exam attendance is not Present.');
            }
            if ($source === 'teacher' && $attendance === 'new_student'
                && ($fa !== null || $sa !== null || $grade !== null)) {
                throw new HttpError(422, 'New students must not have marks or grades for this assessment.');
            }
            if ($fa !== null && ($maxima['fa'] <= 0 || $fa > $maxima['fa'])) throw new HttpError(422, 'F.A. marks exceed the configured assessment maximum.');
            if ($sa !== null && ($maxima['sa'] <= 0 || $sa > $maxima['sa'])) throw new HttpError(422, 'S.A. marks exceed the configured assessment maximum.');
            $insert->execute([$revisionId, $studentId, $fa, $sa, $attendance, $grade, $awardNote, $teacherComment]);
        }
        if ($source === 'teacher' && array_diff_key($preservedAwards, $seen) !== []) {
            throw new HttpError(422, 'A saved administrator attendance award cannot be removed from the draft.');
        }
        return $revisionId;
    }

    private function resolvedAttendanceAwards(int $resultId, int $revisionNumber): array
    {
        if ($revisionNumber < 1) return [];
        $revisionId = $this->currentRevisionId($resultId, $revisionNumber);
        $query = $this->db->prepare('SELECT student_id, formative_marks, summative_marks, exam_attendance, grade, award_note FROM student_result_rows WHERE revision_id = ? AND award_note IS NOT NULL');
        $query->execute([$revisionId]);
        $awards = [];
        foreach ($query->fetchAll() as $row) $awards[(int)$row['student_id']] = $row;
        return $awards;
    }

    private function validateCompleteRevision(array $result, array $assessment, int $revisionId): void
    {
        if (!empty($result['preserve_roster'])) {
            $roster = $this->db->prepare('SELECT student_id FROM student_result_rows WHERE revision_id = ?');
            $roster->execute([$this->currentRevisionId((int)$result['id'], (int)$result['current_revision'])]);
        } else {
            $roster = $this->db->prepare('SELECT e.student_id FROM student_enrollments e JOIN subject_offerings so ON so.section_id = e.section_id WHERE so.id = ? AND e.academic_year_id = so.academic_year_id AND e.status = "active"');
            $roster->execute([$result['offering_id']]);
        }
        $expected = array_map('intval', $roster->fetchAll(PDO::FETCH_COLUMN));
        $rows = $this->db->prepare('SELECT student_id, formative_marks, summative_marks, exam_attendance, grade, award_note, teacher_comment,effective_percentage,eligible_maximum FROM student_result_rows WHERE revision_id = ?');
        $rows->execute([$revisionId]);
        $records = $rows->fetchAll();
        $sourceQuery = $this->db->prepare('SELECT source FROM result_revisions WHERE id = ?');
        $sourceQuery->execute([$revisionId]);
        $adminRevision = in_array($sourceQuery->fetchColumn(), ['admin', 'super_admin'], true);
        $actual = array_map(static fn(array $record): int => (int)$record['student_id'], $records);
        sort($expected);
        sort($actual);
        if ($expected !== $actual || $expected === []) throw new HttpError(422, 'A result submission must contain each active student in the subject offering exactly once.');
        $grading = $this->subjectGradingForOffering((int)$result['offering_id']);
        $maxima = $this->componentMaxima((int)$assessment['id']);
        $commentsRequired = (int)($assessment['teacher_comments'] ?? $result['teacher_comments'] ?? 0) === 1;
        foreach ($records as $record) {
            if ($this->exceptions->find((int)$record['student_id'],(int)$result['offering_id'],(int)$assessment['id'])) continue;
            if ($record['exam_attendance']==='exempt') {
                $definition=$this->exceptions->assessment((int)$assessment['id']);
                // For calculated assessments, marks are computed from source assessments
                // Null marks are expected - the computed effective_percentage will be used
                if (($definition['mode']??'')==='calculated') {
                    if ($record['effective_percentage']!==null || $record['eligible_maximum']!==null) continue;
                }
                throw new HttpError(422,'An exceptional case was revoked. Enter eligible marks before approval.');
            }
            if ($commentsRequired && trim((string)($record['teacher_comment'] ?? '')) === '') {
                throw new HttpError(422, 'Every student needs a teacher comment before the result can be submitted.');
            }
            if ($record['eligible_maximum']!==null && (float)$record['eligible_maximum']>0 && $record['effective_percentage']!==null
                && ($this->exceptions->assessment((int)$assessment['id'])['mode']??'')==='calculated') continue;
            if ($record['exam_attendance'] === 'new_student') {
                $hasAward = $record['formative_marks'] !== null
                    || $record['summative_marks'] !== null
                    || $record['grade'] !== null;
                if ($hasAward && !$adminRevision) {
                    throw new HttpError(422, 'Only an administrator can enter marks or a grade for a new-student case.');
                }
                if ($hasAward && $grading['mode'] === 'grade') {
                    if ($record['formative_marks'] !== null || $record['summative_marks'] !== null
                        || !in_array($record['grade'], $grading['options'], true)) {
                        throw new HttpError(422, 'New-student cases in grade-only subjects require a configured grade and no numeric marks.');
                    }
                } elseif ($hasAward) {
                    if (($record['formative_marks'] !== null && ($maxima['fa'] <= 0 || (float)$record['formative_marks'] > $maxima['fa']))
                        || ($record['summative_marks'] !== null && ($maxima['sa'] <= 0 || (float)$record['summative_marks'] > $maxima['sa']))) {
                        throw new HttpError(422, 'Administrator-entered new-student marks must fit the configured assessment components.');
                    }
                }
                continue;
            }
            if ($record['exam_attendance'] !== 'present' && $record['award_note'] === null) continue;
            if ($grading['mode'] === 'grade') {
                if ($record['formative_marks'] !== null || $record['summative_marks'] !== null) throw new HttpError(422, 'Grade-only subjects cannot contain F.A. or S.A. marks.');
                if ($record['grade'] === null || !in_array($record['grade'], $grading['options'], true)) throw new HttpError(422, 'Every student needs a configured grade for this subject.');
                continue;
            }
            if ($maxima['fa'] > 0 && $record['formative_marks'] === null || $maxima['sa'] > 0 && $record['summative_marks'] === null) throw new HttpError(422, 'Every included assessment component needs marks or a resolved attendance award.');
            if ($maxima['fa'] === 0 && $record['formative_marks'] !== null || $maxima['sa'] === 0 && $record['summative_marks'] !== null) throw new HttpError(422, 'Marks exist for an excluded assessment component.');
        }
    }

    private function syncAttendanceCases(int $resultId, int $revisionId, array $records): void
    {
        $this->db->prepare('DELETE FROM exam_attendance_cases WHERE result_set_id = ? AND status = "pending"')->execute([$resultId]);
        $insert = $this->db->prepare('INSERT INTO exam_attendance_cases (result_set_id, revision_id, student_id, attendance_status) VALUES (?, ?, ?, ?)');
        foreach ($this->unresolvedAttendanceRows($resultId, $revisionId) as $record) {
            $insert->execute([$resultId, $revisionId, $record['student_id'], $record['exam_attendance']]);
        }
    }

    private function unresolvedAttendanceRows(int $resultId, int $revisionId): array
    {
        // Match a saved administrator decision to the actual current award;
        // a client-supplied note alone is not an attendance decision.
        $query = $this->db->prepare(
            'SELECT rr.student_id, rr.exam_attendance FROM student_result_rows rr
             WHERE rr.revision_id = ? AND rr.exam_attendance NOT IN ("present", "new_student", "exempt")
               AND NOT EXISTS (
                   SELECT 1 FROM exam_attendance_cases ec
                   WHERE ec.result_set_id = ? AND ec.student_id = rr.student_id AND ec.status = "resolved"
                     AND ec.attendance_status = rr.exam_attendance
                     AND rr.award_note IS NOT NULL
                     AND rr.award_note = COALESCE(ec.decision_note, "Marks awarded by administrator.")
                     AND (ec.awarded_fa <=> rr.formative_marks) AND (ec.awarded_sa <=> rr.summative_marks)
                     AND (ec.awarded_grade IS NULL OR ec.awarded_grade = rr.grade)
               )'
        );
        $query->execute([$revisionId, $resultId]);
        $rows=$query->fetchAll();
        $offering=$this->db->prepare('SELECT offering_id,assessment_id FROM result_sets WHERE id=?'); $offering->execute([$resultId]); $identity=$offering->fetch();
        return array_values(array_filter($rows,fn(array $row):bool=>!$this->exceptions->find((int)$row['student_id'],(int)$identity['offering_id'],(int)$identity['assessment_id'])));
    }

    private function activeAssessment(int $assessmentId, int $classId, ?int $subjectId = null, ?int $yearId = null, bool $returnedCorrection = false): array
    {
        $query = $this->db->prepare(
            'SELECT a.id, a.structure_version_id, a.is_active, a.mode, a.teacher_comments, a.entry_deadline, v.class_id
             FROM assessments a JOIN exam_structure_versions v ON v.id = a.structure_version_id
             WHERE a.id = ? AND v.class_id = ? AND v.academic_year_id = ?
               AND (? = 1 OR v.version_number = (
                   SELECT MAX(latest.version_number) FROM exam_structure_versions latest
                   WHERE latest.academic_year_id = v.academic_year_id AND latest.class_id = v.class_id
               ))'
        );
        $query->execute([$assessmentId, $classId, $yearId ?? (int)$this->activeYear(true)['id'], $returnedCorrection ? 1 : 0]);
        $assessment = $query->fetch();
        if (!$assessment) throw new HttpError(404, 'Assessment was not found for this class.');
        $this->requireAvailableAssessment($assessmentId, $subjectId !== null && $this->subjectGradingMode($subjectId) === 'grade');
        if (!(bool)$assessment['is_active'] && !$returnedCorrection) throw new HttpError(409, 'This assessment is not open for teacher marks entry.');
        if ($assessment['entry_deadline'] !== null && !$returnedCorrection) {
            $deadline = $this->db->prepare('SELECT UTC_TIMESTAMP() > ?');
            $deadline->execute([$assessment['entry_deadline']]);
            if ((bool)$deadline->fetchColumn()) throw new HttpError(409, 'The entry deadline has passed for this assessment.');
        }
        if ($assessment['mode'] === 'calculated' && !(bool)$assessment['teacher_comments'] && ($subjectId === null || $this->subjectGradingMode($subjectId) !== 'grade')) {
            throw new HttpError(409, 'This assessment is not open for teacher marks entry.');
        }
        return $assessment;
    }

    private function teacherOffering(array $actor, int $offeringId): array
    {
        $query = $this->db->prepare(
            'SELECT so.id, so.academic_year_id, so.section_id, so.subject_id, sec.class_id
             FROM subject_offerings so JOIN sections sec ON sec.id = so.section_id
             JOIN academic_years ay ON ay.id = so.academic_year_id AND ay.status = "active"
             JOIN teacher_assignments ta ON ta.offering_id = so.id AND ta.teacher_id = ?
             WHERE so.id = ? AND so.is_active = 1 AND ta.is_active = 1 FOR UPDATE'
        );
        $query->execute([$actor['id'], $offeringId]);
        $offering = $query->fetch();
        if (!$offering) throw new HttpError(403, 'This teaching assignment is not available to your account.');
        return $offering;
    }

    private function componentMaxima(int $assessmentId): array
    {
        $query = $this->db->prepare('SELECT component, is_included, maximum_marks FROM assessment_components WHERE assessment_id = ?');
        $query->execute([$assessmentId]);
        $result = ['fa' => 0.0, 'sa' => 0.0];
        foreach ($query->fetchAll() as $row) if ((bool)$row['is_included']) $result[$row['component']] = (float)$row['maximum_marks'];
        return $result;
    }

    private function structureAssessmentHasNumericMarks(array $assessment): bool
    {
        foreach (['fa', 'sa'] as $component) {
            $settings = $assessment['components'][$component] ?? [];
            if (empty($settings['included'])) continue;
            $maximum = filter_var($settings['maximum_marks'] ?? $settings['max'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($maximum !== false && $maximum > 0) return true;
        }
        return false;
    }

    private function subjectGradingMode(int $subjectId): string
    {
        $query = $this->db->prepare('SELECT grading_mode FROM subjects WHERE id = ?');
        $query->execute([$subjectId]);
        $mode = $query->fetchColumn();
        if ($mode === false) throw new HttpError(404, 'Subject was not found.');
        return (string)$mode;
    }

    private function subjectGradingForOffering(int $offeringId): array
    {
        $query = $this->db->prepare('SELECT subject_id FROM subject_offerings WHERE id = ?');
        $query->execute([$offeringId]);
        $subjectId = $query->fetchColumn();
        if ($subjectId === false) throw new HttpError(404, 'Subject offering was not found.');
        $subjectId = (int)$subjectId;
        $mode = $this->subjectGradingMode($subjectId);
        $options = [];
        if ($mode === 'grade') {
            $grades = $this->db->prepare('SELECT grade_value FROM subject_grade_options WHERE subject_id = ? ORDER BY sort_order');
            $grades->execute([$subjectId]);
            $options = $grades->fetchAll(PDO::FETCH_COLUMN);
            if ($options === []) throw new HttpError(409, 'This grade-only subject has no configured grade options.');
        }
        return ['mode' => $mode, 'options' => $options];
    }

    private function saveAttendanceCase(array $actor, int $caseId, array $body): void
    {
        $this->resolveAttendanceCase($actor, $caseId, $body);
    }

    private function writeApproval(int $resultId, int $revisionId, array $actor, string $action, ?string $note): void
    {
        $action = $action === 'approved' && $this->resultWasApproved($resultId) ? 'reapproved' : $action;
        $insert = $this->db->prepare('INSERT INTO result_approvals (result_set_id, revision_id, reviewer_id, action, note) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$resultId, $revisionId, $actor['id'], $action, $note]);
    }

    private function resultWasApproved(int $resultId): bool
    {
        $query = $this->db->prepare('SELECT COUNT(*) FROM result_approvals WHERE result_set_id = ? AND action IN ("approved", "reapproved")');
        $query->execute([$resultId]);
        return (int)$query->fetchColumn() > 0;
    }

    private function currentRevisionId(int $resultId, int $revision): int
    {
        $query = $this->db->prepare('SELECT id FROM result_revisions WHERE result_set_id = ? AND revision_number = ?');
        $query->execute([$resultId, $revision]);
        $id = $query->fetchColumn();
        if ($id === false) throw new HttpError(404, 'Current result revision was not found.');
        return (int)$id;
    }

    private function currentRevisionNumber(int $resultId): int
    {
        $query = $this->db->prepare('SELECT current_revision FROM result_sets WHERE id = ?');
        $query->execute([$resultId]);
        $revision = $query->fetchColumn();
        if ($revision === false) throw new HttpError(404, 'Result set was not found.');
        return (int)$revision;
    }

    private function gradingScale(): array
    {
        $rows = $this->db->query(
            'SELECT grade_label, minimum_percentage, is_passing
             FROM numeric_grade_bands ORDER BY minimum_percentage DESC'
        )->fetchAll();
        if ($rows === []) throw new HttpError(503, 'No numeric grading scale is configured. Ask a Super Admin to configure it.');
        return array_map(static fn(array $row): array => [
            'grade_label' => (string)$row['grade_label'],
            'minimum_percentage' => (float)$row['minimum_percentage'],
            'is_passing' => (bool)$row['is_passing'],
        ], $rows);
    }

    private function gradeForPercentage(float $percentage, array $gradingScale): ?string
    {
        foreach ($gradingScale as $band) {
            if ($percentage >= (float)$band['minimum_percentage']) return (string)$band['grade_label'];
        }
        return null;
    }

    private function activeYear(bool $required = false): ?array
    {
        $year = $this->db->query("SELECT id, name, starts_on, ends_on, status FROM academic_years WHERE status = 'active' ORDER BY id DESC LIMIT 1")->fetch();
        if (!$year && $required) throw new HttpError(422, 'Create and activate an academic year before managing school records.');
        return $year ?: null;
    }

    private function academicYearById(int $yearId): array
    {
        $query = $this->db->prepare('SELECT id, name, starts_on, ends_on, status FROM academic_years WHERE id = ?');
        $query->execute([$yearId]);
        $year = $query->fetch();
        if (!$year) throw new HttpError(404, 'Academic year was not found.');
        return $year;
    }

    private function teamReviewDueAt(string $submittedAt): string
    {
        $schoolTimeZone = new DateTimeZone('Asia/Karachi');
        $due = (new DateTimeImmutable($submittedAt, new DateTimeZone('UTC')))->setTimezone($schoolTimeZone);
        $businessDays = 0;
        while ($businessDays < 2) {
            $due = $due->modify('+1 day');
            if ((int)$due->format('N') < 6) $businessDays++;
        }
        return $due->format(DateTimeInterface::ATOM);
    }

    private function requireHomeroom(array $user, int $sectionId, int $yearId): void
    {
        $query = $this->db->prepare(
            'SELECT id FROM homeroom_assignments
             WHERE teacher_id = ? AND section_id = ? AND academic_year_id = ? AND is_active = 1
             UNION
             SELECT id FROM temporary_homeroom_coverages
             WHERE covering_teacher_id = ? AND section_id = ? AND academic_year_id = ?
               AND cancelled_at IS NULL AND starts_on <= CURDATE() AND ends_on >= CURDATE()
               AND EXISTS (SELECT 1 FROM academic_years WHERE id = temporary_homeroom_coverages.academic_year_id AND status = "active")
             LIMIT 1'
        );
        $query->execute([$user['id'], $sectionId, $yearId, $user['id'], $sectionId, $yearId]);
        if (!$query->fetch()) throw new HttpError(403, 'Only the HRT assigned to this section can edit assessment attendance.');
    }

    private function requireAttendanceReadAccess(array $user, int $sectionId, int $yearId, bool $historical = false): void
    {
        $homeroomActiveFilter = $historical ? '' : ' AND is_active = 1';
        $assignmentActiveFilter = $historical ? '' : ' AND ta.is_active = 1 AND so.is_active = 1';
        $query = $this->db->prepare(
            'SELECT 1 FROM homeroom_assignments
             WHERE teacher_id = ? AND section_id = ? AND academic_year_id = ?' . $homeroomActiveFilter . '
             UNION
             SELECT 1 FROM teacher_assignments ta
             JOIN subject_offerings so ON so.id = ta.offering_id
             WHERE ta.teacher_id = ? AND so.section_id = ? AND so.academic_year_id = ?
               ' . $assignmentActiveFilter . '
             UNION
             SELECT 1 FROM temporary_homeroom_coverages coverage
             WHERE coverage.covering_teacher_id = ? AND coverage.section_id = ? AND coverage.academic_year_id = ?
               AND ? = 0 AND coverage.cancelled_at IS NULL
               AND coverage.starts_on <= CURDATE() AND coverage.ends_on >= CURDATE()
               AND EXISTS (SELECT 1 FROM academic_years WHERE id = coverage.academic_year_id AND status = "active")
             LIMIT 1'
        );
        $query->execute([
            $user['id'], $sectionId, $yearId, $user['id'], $sectionId, $yearId,
            $user['id'], $sectionId, $yearId, $historical ? 1 : 0,
        ]);
        if (!$query->fetch()) throw new HttpError(403, 'Attendance is available only for a section assigned to this teacher.');
    }

    private function bulkCreateStudents(array $actor, array $body): void
    {
        $rows = $body['rows'] ?? null;
        if (!is_array($rows) || $rows === [] || count($rows) > 1000) {
            throw new HttpError(422, 'Upload between 1 and 1000 student rows.');
        }
        $year = $this->activeYear(true);
        $findSection = $this->db->prepare(
            'SELECT sec.id FROM sections sec
             JOIN classes c ON c.id = sec.class_id
             WHERE LOWER(c.name) = LOWER(?) AND LOWER(sec.name) = LOWER(?)
               AND sec.is_active = 1 AND c.is_active = 1'
        );
        $findAdmission = $this->db->prepare('SELECT student_id FROM student_admission_number_history WHERE admission_number = ?');
        $normalized = [];
        $seenAdmissions = [];

        foreach ($rows as $index => $row) {
            $rowNumber = is_array($row) && isset($row['row_number']) && is_numeric($row['row_number'])
                ? (int)$row['row_number']
                : $index + 2;
            try {
                if (!is_array($row)) throw new HttpError(422, 'Student row is invalid.');
                foreach (['admission_number', 'full_name', 'class_name', 'section_name'] as $field) {
                    if (!isset($row[$field]) || !is_string($row[$field]) || trim($row[$field]) === '') {
                        throw new HttpError(422, 'Admission Number, Full Name, Class, and Section are required.');
                    }
                }
                $admissionNumber = trim($row['admission_number']);
                $fullName = trim($row['full_name']);
                $className = trim($row['class_name']);
                $sectionName = trim($row['section_name']);
                $findSection->execute([$className, $sectionName]);
                $sectionId = $findSection->fetchColumn();
                if ($sectionId === false) throw new HttpError(422, 'The class and section do not match an active school section.');
                $this->validateStudent([
                    'admission_number' => $admissionNumber,
                    'full_name' => $fullName,
                    'section_id' => (int)$sectionId,
                ]);
                $status = $this->studentStatus($row['status'] ?? 'active');
                $fatherStatus = $this->validateParentStatus($row['father_status'] ?? 'alive');
                $motherStatus = $this->validateParentStatus($row['mother_status'] ?? 'alive');
                $phone = $this->profilePhone($row['phone'] ?? null);
                $guardianName = $this->nullableString($row['guardian_name'] ?? null, 180);
                $guardianPhone = $this->profilePhone($row['guardian_phone'] ?? null);
                $guardianRelationship = $this->nullableString($row['guardian_relationship'] ?? null, 80);
                $guardianCourtOrder = $this->nullableString($row['guardian_court_order'] ?? null, 255);
                $dateOfBirth = $this->nullableDate($row['date_of_birth'] ?? null);
                $gender = $this->nullableString($row['gender'] ?? null, 30);
                if ($gender !== null && !in_array($gender, ['Male', 'Female'], true)) {
                    throw new HttpError(422, 'Gender must be Male or Female.');
                }
                $startsOn = $this->nullableDate($row['starts_on'] ?? null);
                $endsOn = $status === 'sor'
                    ? ($this->nullableDate($row['ends_on'] ?? null) ?? date('Y-m-d'))
                    : $this->nullableDate($row['ends_on'] ?? null);

                // Family fields
                $fatherName = $this->nullableString($row['father_name'] ?? null, 180);
                $fatherCnic = $this->profileCnic($row['father_cnic'] ?? null);
                $fatherPhone = $this->profilePhone($row['father_phone'] ?? null);
                $fatherOccupation = $this->nullableString($row['father_occupation'] ?? null, 150);
                $fatherEmail = $this->profileEmail($row['father_email'] ?? null);
                $motherName = $this->nullableString($row['mother_name'] ?? null, 180);
                $motherCnic = $this->profileCnic($row['mother_cnic'] ?? null);
                $motherPhone = $this->profilePhone($row['mother_phone'] ?? null);
                $motherOccupation = $this->nullableString($row['mother_occupation'] ?? null, 150);
                $motherEmail = $this->profileEmail($row['mother_email'] ?? null);
                $emergencyName = $this->nullableString($row['emergency_name_1'] ?? null, 180);
                $emergencyCnic = $this->profileCnic($row['emergency_cnic_1'] ?? null);
                $emergencyRelationship = $this->nullableString($row['emergency_relationship_1'] ?? null, 80);
                $emergencyPhone = $this->profilePhone($row['emergency_phone_1'] ?? null);
                $guardianCnic = $this->profileCnic($row['guardian_cnic'] ?? null);
                if ($emergencyName === null || $emergencyRelationship === null || $emergencyPhone === null) {
                    throw new HttpError(422, 'Emergency contact name, relationship, and phone are required.');
                }
                if (($fatherStatus === 'alive' && ($fatherName === null || $fatherPhone === null))
                    || ($motherStatus === 'alive' && ($motherName === null || $motherPhone === null))) {
                    throw new HttpError(422, 'Name and phone are required for each parent marked alive.');
                }
                if (($fatherStatus !== 'alive' || $motherStatus !== 'alive')
                    && ($guardianName === null || $guardianPhone === null || $guardianRelationship === null)) {
                    throw new HttpError(422, 'Guardian name, phone, and relationship are required when either parent is unavailable.');
                }
                $homeAddress = $this->nullableString($row['home_address'] ?? null, 300);

                $admissionKey = mb_strtolower($admissionNumber);
                if (isset($seenAdmissions[$admissionKey])) {
                    throw new HttpError(422, 'Admission number is duplicated in this spreadsheet.');
                }
                $seenAdmissions[$admissionKey] = true;
                $findAdmission->execute([$admissionNumber]);
                if ($findAdmission->fetchColumn() !== false) {
                    throw new HttpError(409, 'Admission number is already in use and cannot be reused.');
                }
                $normalized[] = [
                    'row_number' => $rowNumber,
                    'admission_number' => $admissionNumber,
                    'full_name' => $fullName,
                    'phone' => $phone,
                    'guardian_name' => $guardianName,
                    'guardian_phone' => $guardianPhone,
                    'guardian_relationship' => $guardianRelationship,
                    'guardian_court_order' => $guardianCourtOrder,
                    'date_of_birth' => $dateOfBirth,
                    'gender' => $gender,
                    'section_id' => (int)$sectionId,
                    'status' => $status,
                    'father_status' => $fatherStatus,
                    'mother_status' => $motherStatus,
                    'starts_on' => $startsOn,
                    'ends_on' => $endsOn,
                    'father_name' => $fatherName,
                    'father_cnic' => $fatherCnic,
                    'father_phone' => $fatherPhone,
                    'father_occupation' => $fatherOccupation,
                    'father_email' => $fatherEmail,
                    'mother_name' => $motherName,
                    'mother_cnic' => $motherCnic,
                    'mother_phone' => $motherPhone,
                    'mother_occupation' => $motherOccupation,
                    'mother_email' => $motherEmail,
                    'emergency_name_1' => $emergencyName,
                    'emergency_cnic_1' => $emergencyCnic,
                    'emergency_relationship_1' => $emergencyRelationship,
                    'emergency_phone_1' => $emergencyPhone,
                    'home_address' => $homeAddress,
                    'guardian_cnic' => $guardianCnic,
                ];
            } catch (HttpError $error) {
                throw new HttpError($error->status, "Row $rowNumber: " . $error->getMessage());
            }
        }

        $this->db->beginTransaction();
        try {
            $insertStudent = $this->db->prepare('INSERT INTO students
                (admission_number, full_name, phone, date_of_birth, gender, father_status, mother_status, guardian_name, guardian_phone)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insertAdmission = $this->db->prepare('INSERT INTO student_admission_number_history (admission_number, student_id) VALUES (?, ?)');
            $insertEnrollment = $this->db->prepare('INSERT INTO student_enrollments (student_id, academic_year_id, section_id, status, starts_on, ends_on) VALUES (?, ?, ?, ?, ?, ?)');
            $insertFamily = $this->db->prepare('
                INSERT INTO student_family_profiles
                    (student_id, father_name, father_cnic, father_phone, father_occupation, father_email, mother_name,
                     mother_cnic, mother_phone, mother_occupation, mother_email, emergency_name_1, emergency_cnic_1,
                     emergency_relationship_1, emergency_phone_1, home_address, guardian_name, guardian_cnic,
                     guardian_phone, guardian_relationship, guardian_court_order)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            foreach ($normalized as $student) {
                $insertStudent->execute([
                    $student['admission_number'],
                    $student['full_name'],
                    $student['phone'],
                    $student['date_of_birth'],
                    $student['gender'],
                    $student['father_status'],
                    $student['mother_status'],
                    $student['guardian_name'],
                    $student['guardian_phone'],
                ]);
                $studentId = (int)$this->db->lastInsertId();
                $insertAdmission->execute([$student['admission_number'], $studentId]);
                $insertEnrollment->execute([
                    $studentId,
                    $year['id'],
                    $student['section_id'],
                    $student['status'],
                    $student['starts_on'],
                    $student['ends_on'],
                ]);
                $insertFamily->execute([
                    $studentId,
                    $student['father_name'],
                    $student['father_cnic'],
                    $student['father_phone'],
                    $student['father_occupation'],
                    $student['father_email'],
                    $student['mother_name'],
                    $student['mother_cnic'],
                    $student['mother_phone'],
                    $student['mother_occupation'],
                    $student['mother_email'],
                    $student['emergency_name_1'],
                    $student['emergency_cnic_1'],
                    $student['emergency_relationship_1'],
                    $student['emergency_phone_1'],
                    $student['home_address'],
                    $student['guardian_name'],
                    $student['guardian_cnic'],
                    $student['guardian_phone'],
                    $student['guardian_relationship'],
                    $student['guardian_court_order'],
                ]);
                $this->writeAudit($actor, 'student_created', 'student', (string)$studentId, [
                    'admission_number' => $student['admission_number'],
                    'enrollment_status' => $student['status'],
                    'section_id' => $student['section_id'],
                    'bulk_import' => true,
                ]);
            }
            $this->db->commit();
            Http::json(['created_count' => count($normalized)], 201);
        } catch (PDOException $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ((string)$error->getCode() === '23000') {
                throw new HttpError(409, 'An admission number is already in use. No students from this spreadsheet were added.');
            }
            throw $error;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function validateStudent(array $body): void
    {
        $number = trim((string)($body['admission_number'] ?? ''));
        $name = trim((string)($body['full_name'] ?? ''));
        if ($number === '' || mb_strlen($number) > 80 || $name === '' || mb_strlen($name) > 180) throw new HttpError(422, 'Admission number and student name are required and must fit the allowed lengths.');
        if (!preg_match('/^BES-[0-9]{2}-[0-9]{4}$/D', $number)) {
            throw new HttpError(422, 'Admission number must use BES-##-#### (for example, BES-24-0213).');
        }
        $sectionId = $this->positiveId($body['section_id'] ?? null, 'Section');
        $section = $this->db->prepare(
            'SELECT sec.id FROM sections sec
             JOIN classes c ON c.id = sec.class_id
             WHERE sec.id = ? AND sec.is_active = 1 AND c.is_active = 1'
        );
        $section->execute([$sectionId]);
        if (!$section->fetch()) throw new HttpError(422, 'Select an active section in an active class.');
    }

    private function validateParentStatus(mixed $status): string
    {
        $status = strtolower(trim((string)($status ?? 'alive')));
        if (!in_array($status, ['alive', 'deceased', 'absent', 'unknown'], true)) {
            throw new HttpError(422, 'Parent status must be alive, deceased, absent, or unknown.');
        }
        return $status;
    }

    private function studentStatus(mixed $status): string
    {
        if ($status === 'withdrawn') return 'sor';
        if (!is_string($status) || !in_array($status, ['active','inactive','sor','transferred','graduated'], true)) throw new HttpError(422, 'Student enrollment status is invalid.');
        return $status;
    }

    private function positiveId(mixed $value, string $label): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) throw new HttpError(422, "$label identifier is invalid.");
        return $id;
    }

    private function voucherPeriod(mixed $input): string
    {
        if (!is_string($input) || !preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D', $input)) {
            throw new HttpError(422, 'Choose a valid fee month.');
        }
        return $input . '-01';
    }

    private function voucherChargeSettings(string $period): array
    {
        $query = $this->db->prepare('SELECT ict,lms,arrears,adjustment,fine FROM voucher_charge_periods WHERE period=?');
        $query->execute([$period]);
        return $query->fetch() ?: ['ict'=>0,'lms'=>0,'arrears'=>0,'adjustment'=>0,'fine'=>0];
    }

    private function monthlyMinor(mixed $input, bool $signed = false): int
    {
        if ($input === '' || $input === null || $input === '0' || $input === '0.0' || $input === '0.00') return 0;
        if ($signed && is_string($input) && str_starts_with($input, '-')) return -$this->monthlyMinor(substr($input, 1));
        return $this->feeMinor($input);
    }

    private function feeChargePeriods(string $method): void
    {
        $actor = Auth::requireRole('super_admin', 'accounts');
        if ($method === 'GET') {
            Http::requireMethod('GET');
            Http::json(['charges' => $this->voucherChargeSettings($this->voucherPeriod($_GET['month'] ?? date('Y-m')))]);
        }
        Auth::requireRole('super_admin');
        Http::requireMethod('POST');
        $body = Http::body();
        $from = $this->voucherPeriod($body['from'] ?? null);
        $to = $this->voucherPeriod($body['to'] ?? null);
        $start = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);
        if ($end < $start || $end > $start->modify('+119 months')) {
            throw new HttpError(422, 'Choose a period of up to 120 months.');
        }
        $keys = ['ict','lms','arrears','adjustment','fine'];
        $values = array_map(fn($key) => (int)$this->booleanValue($body[$key] ?? false, $key), $keys);
        $this->db->beginTransaction();
        try {
            $save = $this->db->prepare('INSERT INTO voucher_charge_periods (period,ict,lms,arrears,adjustment,fine,updated_by) VALUES (?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE ict=VALUES(ict),lms=VALUES(lms),arrears=VALUES(arrears),adjustment=VALUES(adjustment),fine=VALUES(fine),updated_by=VALUES(updated_by)');
            for ($month = $start; $month <= $end; $month = $month->modify('+1 month')) {
                $save->execute([$month->format('Y-m-d'), ...$values, $actor['id']]);
            }
            $this->writeAudit($actor, 'fee_charge_periods_saved', 'fee_period', $from, ['to'=>$to,'charges'=>array_combine($keys,$values)]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
        Http::json(['success'=>true]);
    }

    private function booleanValue(mixed $value, string $label): bool
    {
        if (is_bool($value)) return $value;
        if ($value === 1 || $value === '1') return true;
        if ($value === 0 || $value === '0') return false;
        throw new HttpError(422, "$label must be true or false.");
    }

    private function nullableNumber(mixed $value, string $label): ?float
    {
        if ($value === null || $value === '') return null;
        $number = filter_var($value, FILTER_VALIDATE_FLOAT);
        if ($number === false || !is_finite((float)$number) || $number < 0) throw new HttpError(422, "$label must be a non-negative number.");
        return (float)$number;
    }

    private function nullableString(mixed $value, int $maxLength): ?string
    {
        if ($value === null) return null;
        if (!is_string($value)) throw new HttpError(422, 'A text field contains invalid data.');
        $value = trim($value);
        if ($value === '') return null;
        if (mb_strlen($value) > $maxLength) throw new HttpError(422, 'A text field exceeds its allowed length.');
        return $value;
    }

    private function nullableDate(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || !checkdate((int)substr($value, 5, 2), (int)substr($value, 8, 2), (int)substr($value, 0, 4))) throw new HttpError(422, 'Date is invalid.');
        return $value;
    }

    private function nullableDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value) || strtotime($value) === false) throw new HttpError(422, 'Assessment deadline is invalid.');
        return gmdate('Y-m-d H:i:s', strtotime($value));
    }

    private function writeAudit(array $actor, string $action, string $entityType, ?string $entityId = null, array $details = []): void
    {
        $query = $this->db->prepare(
            'INSERT INTO audit_events (actor_id, actor_role, action, entity_type, entity_id, details, request_id, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $actorName = $actor['name'] ?? $actor['display_name'] ?? null;
        if ($actorName !== null) $details['actor_display_name'] = $actorName;
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $packedIp = is_string($ip) ? @inet_pton($ip) : false;
        $query->execute([
            $actor['id'] ?? null, $actor['role'] ?? null, $action, $entityType, $entityId,
            $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            Http::requestId(), $packedIp === false ? null : $packedIp,
        ]);
    }
}
